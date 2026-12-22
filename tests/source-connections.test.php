<?php
/**
 * Connecting a Nextcloud or a WebDAV server: the connection, the sources made of it, their REST routes and command.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';

define( 'MONTH_IN_SECONDS', 2592000 );
define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array( '127.0.0.1' ) );

$GLOBALS['transients'] = array();
$GLOBALS['actor']      = 7;
$GLOBALS['routes']     = array();

function __( string $text, string $domain = '' ): string {
	return $text;
}
function set_transient( string $key, $value, int $ttl = 0 ): bool {
	$GLOBALS['transients'][ $key ] = $value;
	$then                          = $GLOBALS['on_keep'] ?? null;
	$GLOBALS['on_keep']            = null;
	if ( null !== $then ) {
		$then( $key );
	}
	return true;
}
function get_transient( string $key ) {
	return $GLOBALS['transients'][ $key ] ?? false;
}
function delete_transient( string $key ): bool {
	$held = isset( $GLOBALS['transients'][ $key ] );
	unset( $GLOBALS['transients'][ $key ] );
	return $held;
}
function get_temp_dir(): string {
	return sys_get_temp_dir();
}
function wp_json_encode( $value, int $flags = 0 ) {
	return json_encode( $value, $flags );
}
function get_current_user_id(): int {
	return $GLOBALS['actor'];
}
function is_user_logged_in(): bool {
	return true;
}
function user_can( int $user_id, string $capability ): bool {
	return 7 === $user_id || 8 === $user_id;
}
function current_user_can( string $capability ): bool {
	return user_can( get_current_user_id(), $capability );
}
function free_library_user_can_manage_sources( int $user_id = 0 ): bool {
	return true;
}
function register_rest_route( string $namespace, string $route, array $definitions ): void {
	$GLOBALS['routes'][ '/' . $namespace . $route ] = $definitions;
}

final class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
	const DELETABLE = 'DELETE';
}
class WP_REST_Controller {}
final class WP_REST_Response {
	public function __construct( public mixed $data = null, public int $status = 200 ) {}
	public function header( string $name, string $value ): void {}
}
final class WP_REST_Request implements ArrayAccess {
	public function __construct( private array $params ) {}
	public function get_param( string $key ): mixed {
		return $this->params[ $key ] ?? null;
	}
	public function offsetExists( mixed $offset ): bool {
		return isset( $this->params[ $offset ] );
	}
	public function offsetGet( mixed $offset ): mixed {
		return $this->params[ $offset ] ?? null;
	}
	public function offsetSet( mixed $offset, mixed $value ): void {}
	public function offsetUnset( mixed $offset ): void {}
}
final class Free_Library_REST_API {
	public static function instance(): self {
		return new self();
	}
	public function get_namespace(): string {
		return 'free-library/v1';
	}
}
final class WP_CLI {
	public static array $lines  = array();
	public static array $errors = array();
	public static function line( string $message ): void {
		self::$lines[] = $message;
	}
	public static function error( string $message ): void {
		self::$errors[] = $message;
	}
}
final class Free_Library_Durable_Job_Runner_Trigger {
	public static function source_schema_ready(): bool {
		return true;
	}
}

require_once __DIR__ . '/fixtures/source-service-fakes.php';
$includes = dirname( __DIR__ ) . '/free-library/includes/';
require_once $includes . 'core/class-free-library-source-egress.php';
require_once $includes . 'core/class-free-library-source-secret-key.php';
require_once $includes . 'rest-api/class-free-library-rest-sources-controller.php';
require_once $includes . 'class-free-library-sources-cli.php';

list( $port, $log ) = connector_server();
register_shutdown_function(
	static function () use ( $log ): void {
		array_map( 'unlink', glob( $log . '.*' ) );
	}
);
$origin    = 'http://127.0.0.1:' . $port;
$logged    = static fn(): int => substr_count( (string) file_get_contents( $log ), "\n" );
$grant     = static fn( string $password ) => file_put_contents( $log . '.grant', $password );
$revoked   = static fn( string $password ): bool => is_file( $log . '.revoked' ) && str_contains( (string) file_get_contents( $log . '.revoked' ), hash( 'sha256', $password ) );
$unrevoked = static function () use ( $log ): void {
	if ( is_file( $log . '.revoked' ) ) {
		unlink( $log . '.revoked' );
	}
};

$now   = 1000000;
$clock = static function () use ( &$now ): int {
	return $now;
};
// Names resolve nowhere, so that the test never asks DNS.
$ports       = array(
	'clock'  => $clock,
	'egress' => new Free_Library_Source_Egress( static fn( string $host ): array => array() ),
);
$code        = static fn( array $result ): string => $result['code'] ?? $result['state'];
$connections = new Free_Library_Source_Connections( $ports );

// Without a key nothing can be kept, and nothing is asked of any server.
connector_same( array( 'ready' => false, 'reason' => 'no_key' ), $connections->readiness(), 'No key.' );
connector_same( 'connection_no_key', $code( $connections->start( 7, $origin . '/nc' ) ), 'No key, no login.' );
connector_same( 'connection_no_key', $code( $connections->connect( 7, $origin . '/webdav', 'u', 'app-pass-one' ) ), 'No key, no password.' );
connector_same( 'invalid_key', ( new Free_Library_Source_Connections( array( 'key' => new Free_Library_Source_Secret_Key( 'short' ) ) ) )->readiness()['reason'], 'A key that is not one.' );
connector_same( 0, $logged(), 'Nothing was sent.' );
define( 'CARLINA_LIBRARY_SECRETS_KEY', Free_Library_Source_Secret_Key::generate() );
connector_same( array( 'ready' => true, 'reason' => null ), $connections->readiness(), 'Ready.' );

// Addresses that are not asked, each with its own code.
foreach ( array(
	'ftp://cloud.example.org'          => 'connection_address_invalid',
	'https://ann:secret@cloud.example' => 'connection_address_invalid',
	'http://93.184.216.34'             => 'connection_not_https',
	'https://10.0.0.1'                 => 'connection_private_address',
	'https://cloud.example.org'        => 'connection_no_answer',
) as $url => $expected ) {
	connector_same( $expected, $code( $connections->start( 7, $url ) ), 'Login at ' . $url );
	connector_same( $expected, $code( $connections->connect( 7, $url, 'u', 'app-pass-one' ) ), 'Password for ' . $url );
}
connector_assert( str_contains( Free_Library_Source_Connections::explain( 'connection_private_address' )['message'], 'CARLINA_LIBRARY_ALLOWED_HOSTS' ), 'The constant is named.' );
connector_same( 'connection_no_answer', $code( $connections->connect( 7, 'http://127.0.0.1:1/', 'u', 'app-pass-one' ) ), 'A closed port.' );
connector_same( 'connection_not_nextcloud', $code( $connections->start( 7, $origin . '/webdav' ) ), 'No login flow there.' );
connector_same( 'connection_not_nextcloud', $code( $connections->start( 7, $origin . '/plain' ) ), 'A web site is no Nextcloud.' );
connector_same( 'connection_other_address', $code( $connections->start( 7, $origin . '/nc/elsewhere' ) ), 'A login elsewhere.' );

// The password way.
connector_same( 'connection_credentials_invalid', $code( $connections->connect( 7, $origin . '/webdav', 'a:b', 'app-pass-one' ) ), 'A login with a colon.' );
connector_same( 'connection_login_refused', $code( $connections->connect( 7, $origin . '/webdav', 'u', 'wrong' ) ), 'A wrong password.' );
connector_same( 'connection_login_refused', $code( $connections->connect( 7, $origin . '/nc', 'u', 'wrong' ) ), 'A wrong password at a Nextcloud address.' );
connector_same( 'connection_not_webdav', $code( $connections->connect( 7, $origin . '/plain', 'u', 'app-pass-one' ) ), 'No WebDAV there.' );
file_put_contents( $log . '.no-ranges', '' );
connector_same( 'connection_no_ranges', $code( $connections->connect( 7, $origin . '/webdav', 'u', 'app-pass-one' ) ), 'A server that sends whole files.' );
connector_assert( ! $revoked( 'app-pass-one' ), 'A password made by hand is left alone.' );
unlink( $log . '.no-ranges' );
connector_same( array(), $GLOBALS['transients'], 'A refused connection keeps nothing.' );
$plain = $connections->connect( 7, $origin . '/webdav', 'ann', 'app-pass-one' )['connection'];
connector_same( array( 'connected', $origin . '/webdav', 'webdav' ), array( $plain['state'], $plain['server'], $plain['service'] ), 'Another server is connected.' );
connector_same( array( 'id', 'state', 'server', 'service' ), array_keys( $plain ), 'And only that is said.' );
connector_same( 1, preg_match( '/\A[0-9a-f]{32}\z/', $plain['id'] ), '128 random bits.' );
$found = $connections->connect( 7, $origin . '/nc', 'ann', 'app-pass-one' )['connection'];
connector_same( $origin . '/nc/remote.php/dav/files/ann/', $connections->account( 7, $found['id'] )['account']['root'], 'A Nextcloud address finds the folder of the account.' );
$connections->discard( 7, $found['id'] );
connector_assert( ! $revoked( 'app-pass-one' ) && 'expired' === $connections->status( 7, $found['id'] )['connection']['state'], 'Forgotten, and the hand-made password stays.' );

// Login Flow v2.
$waiting = $connections->start( 7, $origin . '/nc' )['connection'];
connector_same( array( 'id', 'state', 'login_url', 'expires_at' ), array_keys( $waiting ), 'Waiting.' );
connector_same( array( 'waiting', $origin . '/nc/login/v2/flow/abc', gmdate( 'Y-m-d\TH:i:s\Z', $now + 1200 ) ), array( $waiting['state'], $waiting['login_url'], $waiting['expires_at'] ), 'For twenty minutes.' );
$id = $waiting['id'];
connector_same( 'connection_waiting', $code( $connections->account( 7, $id ) ), 'Nothing to use yet.' );
$before = $logged();
connector_same( 'waiting', $connections->status( 7, $id )['connection']['state'], 'Not granted.' );
connector_same( 'waiting', $connections->status( 7, $id )['connection']['state'], 'Still not.' );
connector_same( $before + 1, $logged(), 'Two questions within two seconds reach the Nextcloud once.' );
$sealed = json_encode( $GLOBALS['transients'] );
connector_assert( ! str_contains( $sealed, 'poll-secret-token' ) && ! str_contains( $sealed, 'login/v2' ), 'The token is sealed.' );

// Another user sees nothing of it, and cannot use or end it.
connector_same( 'expired', $connections->status( 8, $id )['connection']['state'], 'Not theirs to see.' );
connector_same( 'connection_expired', $code( $connections->account( 8, $plain['id'] ) ), 'Nor to use.' );
$connections->discard( 8, $plain['id'] );
connector_same( 'connection_expired', $code( $connections->take( 8, $plain['id'] ) ), 'Nor to take.' );
connector_same( 'ok', $connections->account( 7, $plain['id'] )['state'], 'Nor to end.' );

// The grant is handed out once: a busy server must not lose it.
$grant( 'app-pass-two' );
file_put_contents( $log . '.busy', '' );
$now += 2;
connector_same( 'connection_busy', $code( $connections->status( 7, $id ) ), 'Busy just after the grant.' );
connector_assert( ! str_contains( json_encode( $GLOBALS['transients'] ), 'app-pass' ) && ! str_contains( json_encode( $GLOBALS['transients'] ), 'ann@example' ), 'Neither login nor password is kept in plain text.' );
connector_same( 'connection_waiting', $code( $connections->account( 7, $id ) ), 'Untried, so not usable.' );
unlink( $log . '.busy' );
$connected = $connections->status( 7, $id )['connection'];
connector_same( array( 'id' => $id, 'state' => 'connected', 'server' => $origin . '/nc', 'service' => 'nextcloud' ), $connected, 'Connected.' );
connector_same( $connected, $connections->status( 7, $id )['connection'], 'And it stays so.' );
$connections->discard( 7, $id );
connector_assert( $revoked( 'app-pass-two' ), 'Forgetting it withdraws the password the Nextcloud made.' );
$unrevoked();

// A Nextcloud that cannot send parts of a file loses the password again.
$id = $connections->start( 7, $origin . '/nc' )['connection']['id'];
$grant( 'app-pass-two' );
file_put_contents( $log . '.no-ranges', '' );
connector_same( 'connection_no_ranges', $code( $connections->status( 7, $id ) ), 'Refused.' );
unlink( $log . '.no-ranges' );
connector_assert( $revoked( 'app-pass-two' ) && 'expired' === $connections->status( 7, $id )['connection']['state'], 'And forgotten.' );
$unrevoked();

// Forgetting a waiting login collects a grant in order to withdraw it.
$id = $connections->start( 7, $origin . '/nc' )['connection']['id'];
$grant( 'app-pass-two' );
$connections->discard( 7, $id );
connector_assert( $revoked( 'app-pass-two' ), 'Withdrawn.' );
$unrevoked();

// Given up while the server is asked: the grant that arrives then belongs to nobody.
$id = $connections->start( 7, $origin . '/nc' )['connection']['id'];
$grant( 'app-pass-two' );
$GLOBALS['on_keep'] = static function ( string $key ): void {
	unset( $GLOBALS['transients'][ $key ] );
};
connector_same( 'expired', $connections->status( 7, $id )['connection']['state'], 'Not kept again.' );
connector_assert( $revoked( 'app-pass-two' ) && 'connection_expired' === $code( $connections->account( 7, $id ) ), 'And withdrawn.' );
$unrevoked();

// Taken once, by one source. Giving it up then withdraws nothing, unless it was put back.
$id = $connections->start( 7, $origin . '/nc' )['connection']['id'];
$grant( 'app-pass-two' );
$connections->status( 7, $id );
$taken = $connections->take( 7, $id );
connector_same( array( 'app-pass-two', 'connection_expired' ), array( $taken['account']['password'], $code( $connections->take( 7, $id ) ) ), 'Only once.' );
$connections->discard( 7, $id );
connector_assert( ! $revoked( 'app-pass-two' ), 'The source keeps its password.' );
$connections->give_back( 7, $id, $taken['account'] );
connector_same( $taken, $connections->account( 7, $id ), 'Put back as it was.' );
$connections->discard( 7, $id );
connector_assert( $revoked( 'app-pass-two' ), 'And given up as before.' );
$unrevoked();

// Twenty minutes.
$id   = $connections->start( 7, $origin . '/nc' )['connection']['id'];
$now += 1200;
connector_same( 'expired', $connections->status( 7, $id )['connection']['state'], 'Expired.' );
connector_same( 'connection_expired', $code( $connections->account( 7, $plain['id'] ) ), 'So has the earlier one.' );

// Sources, through the routes.
$registry = new Source_Fake_Registry();
$scans    = new Source_Fake_Scan_Store();
$jobs     = new Source_Fake_Job_Store();
$links    = new Source_Fake_Reconciliation_Store();
// Stands in for the files of a source until the scanning side is here.
$opener  = new class() {
	public ?string $refusal = null;
	public function open( array $source, array $configuration ): array {
		if ( null !== $this->refusal ) {
			return array( 'refusal' => $this->refusal );
		}
		$enumerator = new class() {
			public function traversal(): array {
				return array(
					'contract_version'   => 9,
					'policy_fingerprint' => 'policy',
					'initial_cursor'     => array( 'folder' => 'Books' ),
				);
			}
		};
		return array(
			'files' => new class( $enumerator ) {
				public function __construct( private object $enumerator ) {}
				public function enumerator( object $scan_store ): object {
					return $this->enumerator;
				}
			},
		);
	}
};
$service = new Free_Library_Source_Service(
	array(
		'connections'          => $connections,
		'source_opener'        => $opener,
		'source_registry'      => $registry,
		'scan_store'           => $scans,
		'job_store'            => $jobs,
		'analysis_store'       => new Source_Fake_Analysis_Store(),
		'proposal_store'       => new Source_Fake_Proposal_Store(),
		'reconciliation_store' => $links,
		'lock'                 => new Source_Fake_Lock(),
		'wake'                 => static function (): void {},
		'sleeper'              => static function (): void {},
		'schema_verify'        => static fn(): array => array( 'verified' => true ),
		'may'                  => static fn( int $actor ): bool => 7 === $actor || 8 === $actor,
	)
);
( new Free_Library_REST_Sources_Controller( $service, $connections ) )->register_routes();
$answers = array();
$call    = static function ( string $method, string $path, array $params = array() ) use ( &$answers ): array {
	$route = '/free-library/v1' . $path;
	foreach ( $GLOBALS['routes'] as $pattern => $definitions ) {
		foreach ( 1 === preg_match( '~^' . $pattern . '$~', $route, $matches ) ? $definitions : array() as $definition ) {
			if ( $definition['methods'] !== $method ) {
				continue;
			}
			$result    = $definition['callback']( new WP_REST_Request( $params + $matches ) );
			$answer    = $result instanceof WP_Error
				? array( $result->data['status'], array( 'code' => $result->code, 'message' => $result->get_error_message() ) )
				: array( $result->status, $result->data );
			$answers[] = $answer;
			return $answer;
		}
	}
	connector_assert( false, 'No route: ' . $method . ' ' . $path );
};

connector_same( array( 'ready' => true, 'reason' => null ), $call( 'GET', '/sources' )[1]['connect'], 'The screen learns that it can connect.' );
foreach ( array( array(), array( 'url' => $origin . '/webdav', 'login' => 'ann' ), array( 'url' => ' ' ), array( 'url' => $origin, 'password' => array( 'x' ) ) ) as $params ) {
	connector_same( 'source_connection_incomplete', $call( 'POST', '/sources/connections', $params )[1]['code'], 'Incomplete.' );
}
list( $status, $body ) = $call( 'POST', '/sources/connections', array( 'url' => 'https://10.0.0.1' ) );
connector_same( array( 409, 'source_connection_private_address' ), array( $status, $body['code'] ), 'A refusal over REST.' );

$id = $call( 'POST', '/sources/connections', array( 'url' => $origin . '/nc' ) )[1]['id'];
$grant( 'app-pass-one' );
connector_same( 'connected', $call( 'GET', '/sources/connections/' . $id )[1]['state'], 'Granted.' );
list( $status, $folders ) = $call( 'GET', "/sources/connections/{$id}/folders", array( 'folder' => '' ) );
connector_same( array( 'folder', 'blocked', 'parent', 'folders', 'more' ), array_keys( $folders ), 'As the folders of the server.' );
connector_same( array( 'Books', 'Books 2', 'books 10', 'Music' ), array_column( $folders['folders'], 'name' ), 'Folders only, in the order people read them.' );
connector_same( array( 'name' => 'Books', 'folder' => 'Books', 'blocked' => null ), $folders['folders'][0], 'A folder.' );
connector_same( 'source_connection_folder_missing', $call( 'GET', "/sources/connections/{$id}/folders", array( 'folder' => 'Gone' ) )[1]['code'], 'A folder that is not there.' );
connector_same( 'source_connection_expired', $call( 'GET', '/sources/connections/' . str_repeat( 'a', 32 ) . '/folders' )[1]['code'], 'An unknown connection.' );

connector_same( 'source_invalid_request', $call( 'POST', '/sources', array( 'label' => 'x' ) )[1]['code'], 'Neither a root nor a connection.' );
connector_same( 'source_invalid_request', $call( 'POST', '/sources', array( 'label' => 'x', 'alias' => 'a', 'connection' => $id ) )[1]['code'], 'Not both.' );
connector_same( 'source_connection_folder_missing', $call( 'POST', '/sources', array( 'connection' => $id, 'folder' => 'Books/novel.epub', 'label' => 'x' ) )[1]['code'], 'A file is no folder.' );
list( $status, $entry ) = $call( 'POST', '/sources', array( 'connection' => $id, 'folder' => 'Books', 'label' => 'Cloud books' ) );
$source = $entry['source_id'] ?? '';
connector_same(
	array( 200, 'webdav', array( 'server' => $origin . '/nc', 'account' => 'ann@example.org', 'folder' => 'Books' ), true, 'ready', 'nextcloud', true ),
	array( $status, $entry['kind'], $entry['place'], $entry['enabled'], $entry['answer'], $entry['service'], $entry['reachable'] ),
	'The source.'
);
connector_same( array( 'root' => $origin . '/nc/remote.php/dav/files/ann/', 'login' => 'ann@example.org', 'service' => 'nextcloud', 'folder' => 'Books' ), $registry->sources[ $source ]['configuration'], 'Its configuration holds no password.' );
connector_same( 'app-pass-one', $registry->credentials[ $source ], 'The password is its credential.' );
connector_assert( 'expired' === $connections->status( 7, $id )['connection']['state'] && ! $revoked( 'app-pass-one' ), 'The connection is gone and the password lives.' );

// What overlaps, by server and account.
$id = $connections->connect( 7, $origin . '/nc', 'ann', 'app-pass-one' )['connection']['id'];
$top = $call( 'GET', "/sources/connections/{$id}/folders" )[1];
connector_same( array( 'reason' => 'contains_source', 'label' => 'Cloud books' ), $top['blocked'], 'The root holds it.' );
connector_same( array( array( 'reason' => 'is_source', 'label' => 'Cloud books' ), null ), array( $top['folders'][0]['blocked'], $top['folders'][1]['blocked'] ), 'Books is taken, Books 2 is not.' );
$below = $call( 'GET', "/sources/connections/{$id}/folders", array( 'folder' => 'Books' ) )[1];
connector_same( array( 'inside_source', null ), array( $below['folders'][0]['blocked']['reason'], $below['parent'] ), 'Inside it.' );
foreach ( array( null, 'Books', 'Books/Shelf' ) as $folder ) {
	connector_same( 'source_overlap', $call( 'POST', '/sources', array( 'connection' => $id, 'folder' => $folder, 'label' => 'x' ) )[1]['code'], 'Overlap: ' . $folder );
}
$elsewhere = $connections->connect( 7, $origin . '/webdav', 'ann', 'app-pass-one' )['connection']['id'];
connector_same( null, $call( 'GET', "/sources/connections/{$elsewhere}/folders" )[1]['folders'][0]['blocked'], 'Another server is apart.' );
$call( 'DELETE', '/sources/connections/' . $elsewhere );
connector_same( 'expired', $connections->status( 7, $elsewhere )['connection']['state'], 'Forgotten over REST.' );

// Listing asks no server, and says how the last job found it.
$before = $logged();
foreach ( array( 'refused' => false, 'locked' => false, 'missing' => false, 'unreachable' => false, 'ready' => true ) as $answer => $reachable ) {
	Free_Library_Source_Composition::note_answer( $source, $answer );
	$listed = $service->sources()['sources'][0];
	connector_same( array( $answer, $reachable ), array( $listed['answer'], $listed['reachable'] ), 'Answer ' . $answer );
}
delete_transient( 'free_library_source_answer_' . $source );
connector_same( array( null, true ), array( $service->source( $source )['source']['answer'], $service->source( $source )['source']['reachable'] ), 'Nothing asked lately.' );
connector_same( array( $source => array( 'label' => 'Cloud books', 'folder' => 'Books' ) ), $service->places( array( $source ) ), 'Its place.' );

// Scan, cancel, pause, resume and confirm, none of which asks the server.
connector_same( 'scanning', $call( 'POST', "/sources/{$source}/scan" )[1]['activity']['state'], 'Scanning.' );
connector_same( array( 9, 'policy', array( 'folder' => 'Books' ) ), array( $scans->created[0]['traversal_contract_version'], $scans->created[0]['traversal_policy_fingerprint'], $scans->created[0]['initial_cursor'] ), 'As the enumerator says.' );
connector_same( 200, $call( 'POST', "/sources/{$source}/cancel" )[0], 'Cancelled.' );
connector_same( false, $call( 'POST', "/sources/{$source}/pause" )[1]['enabled'], 'Paused.' );
connector_same( true, $call( 'POST', "/sources/{$source}/resume" )[1]['enabled'], 'Resumed.' );
$completed = $scans->add( $source, 'completed' )['scan_ref'];
connector_same( 200, $call( 'POST', "/sources/{$source}/confirm-absent", array( 'scan_ref' => $completed ) )[0], 'Confirmed.' );
$opener->refusal = 'credential_missing';
list( $status, $body ) = $call( 'POST', "/sources/{$source}/scan" );
connector_same( array( 409, 'source_credential_missing' ), array( $status, $body['code'] ), 'No password, no scan.' );
$opener->refusal = null;
connector_same( $before, $logged(), 'Not one request.' );

// Reconnecting keeps the source. Links and items are keyed by source and locator, not by generation,
// so the same id and folder keep them.
$other = $connections->connect( 7, $origin . '/webdav', 'ann', 'app-pass-two' )['connection']['id'];
connector_same( 'source_connection_other_account', $call( 'POST', "/sources/{$source}/reconnect", array( 'connection' => $other ) )[1]['code'], 'Another server.' );
connector_same( 'app-pass-one', $registry->credentials[ $source ], 'Nothing changed.' );
connector_same( 'source_connection_expired', $call( 'POST', "/sources/{$source}/reconnect", array() )[1]['code'], 'No connection.' );
$again = static function () use ( $connections, $grant, $origin, &$now ): string {
	$id = $connections->start( 7, $origin . '/nc' )['connection']['id'];
	$now += 2;
	return $id;
};
$id = $again();
$grant( 'app-pass-one' );
$connections->status( 7, $id );
$unrevoked();
connector_same( 200, $call( 'POST', "/sources/{$source}/reconnect", array( 'connection' => $id ) )[0], 'The same password.' );
connector_assert( ! $revoked( 'app-pass-one' ), 'What is still in use is not withdrawn.' );
Free_Library_Source_Composition::note_answer( $source, 'refused' );
$id = $again();
$grant( 'app-pass-two' );
$connections->status( 7, $id );
$scans->add( $source, 'active' );
$configuration = $registry->sources[ $source ]['configuration'];
list( $status, $entry ) = $call( 'POST', "/sources/{$source}/reconnect", array( 'connection' => $id ) );
connector_same( array( 200, $source, 'ready' ), array( $status, $entry['source_id'], $entry['answer'] ), 'Reconnected.' );
connector_same( array( 'app-pass-two', $configuration, 1 ), array( $registry->credentials[ $source ], $registry->sources[ $source ]['configuration'], count( $registry->sources ) ), 'Only the password changed.' );
connector_assert( $revoked( 'app-pass-one' ) && ! $revoked( 'app-pass-two' ), 'The old password is withdrawn.' );
connector_assert( ! in_array( 'active', array_column( $scans->sessions, 'lifecycle_state' ), true ), 'A scan of the old password ends.' );
connector_same( 'expired', $connections->status( 7, $id )['connection']['state'], 'The connection is used up.' );

// A write that fails gives the connection back. A password that cannot be read any more is replaced like another.
$id = $again();
$grant( 'app-pass-one' );
$connections->status( 7, $id );
$registry->stale = true;
connector_same( 'source_update_failed', $call( 'POST', "/sources/{$source}/reconnect", array( 'connection' => $id ) )[1]['code'], 'Not written.' );
$registry->stale = false;
connector_same( array( 'app-pass-two', 'ok' ), array( $registry->credentials[ $source ], $connections->account( 7, $id )['state'] ), 'Nothing changed, and it can be tried again.' );
unset( $registry->credentials[ $source ] );
connector_same( 200, $call( 'POST', "/sources/{$source}/reconnect", array( 'connection' => $id ) )[0], 'Connected without the old password.' );
connector_same( 'app-pass-one', $registry->credentials[ $source ], 'With the new one.' );
$unrevoked();
$call( 'DELETE', '/sources/connections/' . $id );
connector_assert( ! $revoked( 'app-pass-one' ), 'A screen that never got the answer withdraws nothing.' );

// The command line reads the password from a file, never from an argument.
$file = $log . '.password';
file_put_contents( $file, "app-pass-one\n" );
$cli = new Free_Library_Sources_CLI( null, $registry, $scans, $jobs, null, null, null, new Source_Fake_Analysis_Store(), new Source_Fake_Lock(), new Source_Fake_Proposal_Store(), $links, $connections );
$cli->add_webdav( array(), array( 'address' => $origin . '/webdav', 'login' => 'ann', 'password' => 'app-pass-one', 'label' => 'x' ) );
connector_assert( 1 === count( WP_CLI::$errors ) && str_starts_with( WP_CLI::$errors[0], 'Usage:' ), 'A password argument is refused.' );
$cli->add_webdav( array(), array( 'address' => $origin . '/webdav', 'login' => 'ann', 'password-file' => $file . '-none', 'label' => 'x' ) );
connector_assert( str_contains( WP_CLI::$errors[1], '--password-file=-' ), 'No password, and what to do.' );
$cli->add_webdav( array(), array( 'address' => 'https://10.0.0.1', 'login' => 'ann', 'password-file' => $file, 'label' => 'x' ) );
connector_assert( str_contains( WP_CLI::$errors[2], 'CARLINA_LIBRARY_ALLOWED_HOSTS' ), 'The same sentences as the screen.' );
$cli->add_webdav( array(), array( 'address' => $origin . '/webdav', 'login' => 'ann', 'password-file' => $file, 'folder' => 'Music', 'label' => 'Music' ) );
connector_same( 2, count( $registry->sources ), 'Added.' );
$added = WP_CLI::$lines[0];
connector_same( 'app-pass-one', $registry->credentials[ $added ], 'With its password.' );
$cli->list( array(), array() );
$listing = json_decode( WP_CLI::$lines[1], true )['sources'];
connector_same( array( array( 'webdav', 'ready' ), array( 'webdav', 'ready' ) ), array_map( static fn( array $row ): array => array( $row['source_type'], $row['readiness']['state'] ), $listing ), 'list shows them.' );
connector_same( 'Music', $listing[1]['place']['folder'], 'With their place.' );
$cli->status( array( $added ), array() );
connector_same( $added, json_decode( WP_CLI::$lines[2], true )['source_id'], 'status too.' );
$transients = $GLOBALS['transients'];
$cli->add_webdav( array(), array( 'address' => $origin . '/webdav', 'login' => 'ann', 'password-file' => $file, 'folder' => 'Music', 'label' => 'Again' ) );
connector_assert( str_contains( WP_CLI::$errors[3], 'overlaps' ) && $transients === $GLOBALS['transients'], 'A refused add keeps no connection.' );

// No answer, message, output or stored value ever held a password or a token.
$said = json_encode( array( $answers, WP_CLI::$lines, WP_CLI::$errors, $GLOBALS['transients'] ) );
foreach ( array( 'app-pass', 'poll-secret-token', base64_encode( 'ann:app-pass-one' ) ) as $secret ) {
	connector_assert( ! str_contains( $said, $secret ), 'A secret was said.' );
}

echo "Source connection contract passed.\n";
