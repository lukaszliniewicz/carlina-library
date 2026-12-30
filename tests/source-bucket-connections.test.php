<?php
/**
 * Connecting a bucket (ADR-0189): the addresses people paste, the region and the
 * addressing that are found out, what each failure says, and the sources made of
 * a connection, through the REST routes and the command.
 *
 * @package FreeLibrary
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require __DIR__ . '/fixtures/source-connections-world.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-http.php';

/** Names that resolve to this machine here, and nowhere else. */
const BUCKET_HOSTS = array( 'storage.test', 'tree.storage.test', 's3.storage.test', 'tree.s3.storage.test', 's3.eu-test-1.wasabisys.com', 's3.amazonaws.com', 's3.eu-test-1.amazonaws.com' );
define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array_merge( array( '127.0.0.1' ), BUCKET_HOSTS ) );
define( 'CARLINA_LIBRARY_SECRETS_KEY', Free_Library_Source_Secret_Key::generate() );

list( $port, $log ) = connector_server( 's3-test-server.php' );
$tree               = $log . '.tree';
mkdir( $tree, 0700 );
register_shutdown_function(
	static function () use ( $log, $tree ): void {
		array_map( 'unlink', glob( $tree . '/*' ) );
		rmdir( $tree );
		array_map( 'unlink', glob( $log . '.*' ) );
	}
);
$put    = static function ( string $key, string $content = 'some bytes' ) use ( $tree ): void {
	file_put_contents( $tree . '/' . rawurlencode( $key ), $content );
};
$faults = static function ( array $set = array() ) use ( $log ): void {
	file_put_contents( $log . '.faults', json_encode( (object) $set ) );
};
$logged = static fn(): int => substr_count( (string) file_get_contents( $log ), "\n" );

$egress      = new Free_Library_Source_Egress( static fn( string $host ): array => in_array( $host, BUCKET_HOSTS, true ) ? array( '127.0.0.1' ) : array() );
$http        = new Free_Library_Source_HTTP( $egress );
$connections = new Free_Library_Source_Connections(
	array(
		'egress' => $egress,
		'http'   => $http,
	)
);
$code        = static fn( array $result ): string => $result['code'] ?? $result['state'];
$at          = static fn( string $host = '127.0.0.1' ): string => "http://{$host}:{$port}";
$connect     = static function ( array $with = array() ) use ( $connections, $at ): array {
	$with += array(
		'url'    => $at(),
		'bucket' => 'tree',
		'key'    => 'AKIDTEST',
		'secret' => 'test+secret/key',
		'region' => 'eu-test-1',
	);
	return $connections->connect_bucket( 7, $with['url'], $with['bucket'], $with['key'], $with['secret'], $with['region'] );
};
$held        = static fn( array $result ): array => $connections->account( 7, $result['connection']['id'] )['account'];

// An empty bucket has no file to try and is accepted.
$made = $connect();
connector_same( array( 'id', 'state', 'server', 'service', 'bucket' ), array_keys( $made['connection'] ?? $made ), 'Connected.' );
connector_same( array( 'connected', '127.0.0.1:' . $port, 's3', 'tree' ), array( $made['connection']['state'], 'http://' === substr( $made['connection']['server'], 0, 7 ) ? substr( $made['connection']['server'], 7 ) : $made['connection']['server'], $made['connection']['service'], $made['connection']['bucket'] ), 'With what a screen may know.' );

$put( 'Books/novel.epub' );
$put( 'Books/Shelf/poems.epub' );
$put( 'Books 2/x.pdf' );
$put( 'books 10/x.pdf' );
$put( 'Music/x.mp3' );
$put( 'top.pdf' );

// What is typed, and what is refused before anything is asked.
$before = $logged();
foreach ( array(
	'connection_bucket_address_invalid' => array(
		array( 'url' => '' ),
		array( 'url' => 'ftp://127.0.0.1' ),
		array( 'url' => 's3://tree' ),
		array( 'url' => 'https://ann:x@storage.test' ),
		array( 'url' => $at() . '/other' ),
		array( 'url' => $at() . '/tree/Books' ),
		array( 'url' => $at() . '/tree?x=1' ),
		array( 'url' => $at() . '#x' ),
	),
	'connection_bucket_name_invalid'    => array( array( 'bucket' => '' ), array( 'bucket' => 'No' ), array( 'bucket' => 'a/b' ) ),
	'connection_keys_invalid'           => array( array( 'key' => 'a:b' ), array( 'secret' => 'a b' ), array( 'key' => '' ) ),
	'connection_region_invalid'         => array( array( 'region' => 'eu test' ) ),
	'connection_not_https'              => array( array( 'url' => 'http://93.184.216.34' ) ),
	'connection_private_address'        => array( array( 'url' => 'https://10.0.0.1' ) ),
	'connection_no_answer'              => array( array( 'url' => 'https://unknown.example' ) ),
) as $expected => $cases ) {
	foreach ( $cases as $case ) {
		connector_same( $expected, $code( $connect( $case ) ), 'Refused: ' . json_encode( $case ) );
		connector_assert( null !== Free_Library_Source_Connections::explain( $expected ), 'With a sentence.' );
	}
}
connector_same( $before, $logged(), 'Nothing was asked.' );
connector_same( 'connection_no_answer', $code( $connect( array( 'url' => 'http://127.0.0.1:1' ) ) ), 'A closed port.' );
foreach ( array( $at() . '/tree', $at() . '/tree/', "127.0.0.1:{$port}" ) as $url ) {
	$result = $connect( array( 'url' => $url ) );
	// Without a scheme it is https, which this server does not speak.
	connector_same( str_starts_with( $url, 'http' ) ? 'ok' : 'connection_no_answer', $code( $result ), "Taken: {$url}" );
}
$result = $connect( array( 'url' => $at( 'tree.s3.storage.test' ) ) );
connector_same( array( $at( 's3.storage.test' ), 'path' ), array( $held( $result )['endpoint'], $held( $result )['addressing'] ), 'The bucket in front of the host is taken off.' );
$result = $connect( array( 'url' => $at( 'tree.s3.storage.test' ) . '/tree' ) );
connector_same( array( $at( 'tree.s3.storage.test' ), 'path' ), array( $held( $result )['endpoint'], $held( $result )['addressing'] ), 'A storage whose name begins like the bucket, with the bucket in the path.' );

// Each failure has its sentence.
foreach ( array(
	'connection_key_unknown'      => array( array( 'key' => 'AKIDNOPE' ), array() ),
	'connection_secret_wrong'     => array( array( 'secret' => 'wrong' ), array() ),
	'connection_list_denied'      => array( array( 'key' => 'NOLIST' ), array() ),
	'connection_read_denied'      => array( array( 'key' => 'LISTONLY' ), array() ),
	'connection_no_bucket'        => array( array( 'bucket' => 'nothing' ), array() ),
	'connection_wrong_region'     => array( array(), array( '*' => '400 AuthorizationHeaderMalformed' ) ),
	'connection_clock_wrong'      => array( array(), array( '*' => '403 RequestTimeTooSkewed' ) ),
	'connection_key_refused'      => array( array(), array( '*' => '403 SomethingElse' ) ),
	'connection_not_s3'           => array( array(), array( '*' => '302 Found' ) ),
	'connection_busy'             => array( array(), array( '*' => '503 SlowDown' ) ),
	'connection_bucket_no_ranges' => array( array(), array( 'ranges' => true ) ),
) as $expected => list( $with, $fault ) ) {
	$faults( $fault );
	connector_same( $expected, $code( $connect( $with ) ), $expected );
	connector_assert( null !== Free_Library_Source_Connections::explain( $expected ), "A sentence for {$expected}." );
}
$faults( array( 'if-match' => true ) );
connector_same( 'connection_bucket_no_ranges', $code( $connect() ), 'A condition that is not looked at.' );

// Books that all lie deep are found too, or the bucket would pass untried.
$shallow = glob( $tree . '/*' );
$aside   = array_combine( $shallow, array_map( 'file_get_contents', $shallow ) );
array_map( 'unlink', $shallow );
$put( 'By author/A/One.pdf' );
connector_same( 'connection_bucket_no_ranges', $code( $connect() ), 'The one file is two folders down.' );
unlink( $tree . '/' . rawurlencode( 'By author/A/One.pdf' ) );
connector_same( 'connected', $connect()['connection']['state'] ?? '', 'A bucket without a file cannot be tried.' );
array_map( 'file_put_contents', array_keys( $aside ), $aside );
$faults();

// A wrong key is asked once, where nothing else could cure it.
foreach ( array( array( 'key' => 'AKIDNOPE' ), array( 'secret' => 'wrong' ) ) as $with ) {
	$before = $logged();
	$connect( $with + array( 'url' => $at( 'storage.test' ) ) );
	connector_same( $before + 1, $logged(), 'One request.' );
}

// The region: said by the server, or by the name of the host.
$before = $logged();
$connect();
$asked  = $logged() - $before;
$before = $logged();
$result = $connect( array( 'region' => '' ) );
connector_same( array( 'eu-test-1', $asked + 1 ), array( $held( $result )['region'], $logged() - $before ), 'Named by the answer, and tried once more.' );
$result = $connect( array( 'region' => 'ap-wrong-1' ) );
connector_same( 'eu-test-1', $held( $result )['region'], 'Also where one was given.' );
$before = $logged();
$result = $connect( array( 'url' => $at( 's3.eu-test-1.wasabisys.com' ), 'region' => '' ) );
connector_same( array( 'eu-test-1', $asked ), array( $held( $result )['region'] ?? $code( $result ), $logged() - $before ), 'Read from the host.' );
$result = $connect( array( 'url' => $at( 's3.amazonaws.com' ), 'region' => '' ) );
connector_same( array( $at( 's3.eu-test-1.amazonaws.com' ), 'eu-test-1' ), array( $held( $result )['endpoint'], $held( $result )['region'] ), 'Amazon\'s address follows the region.' );

// The addressing: virtual-hosted where the bucket in the path is not taken.
foreach ( array( '403 SecondLevelDomainForbidden', '403 PathStyleDomainForbidden', '403 AccessDenied' ) as $fault ) {
	$faults( array( 'path' => $fault ) );
	$result = $connect( array( 'url' => $at( 'storage.test' ) ) );
	connector_same( array( 'virtual', $at( 'storage.test' ) ), array( $held( $result )['addressing'] ?? $code( $result ), $held( $result )['endpoint'] ), "After {$fault}." );
}
connector_same( 'connection_key_unknown', $code( $connect( array( 'url' => $at( 'storage.test' ), 'key' => 'AKIDNOPE' ) ) ), 'The answer to the second way, where the first only asked for it.' );
$faults( array( 'path' => '403 PathStyleDomainForbidden' ) );
connector_same( 'connection_key_refused', $code( $connect() ), 'An address cannot carry a bucket in front.' );
$faults();

// ---- Sources, through the routes. ----
$registry = new Source_Fake_Registry();
$scans    = new Source_Fake_Scan_Store();
$service  = new Free_Library_Source_Service(
	array(
		'connections'          => $connections,
		'source_registry'      => $registry,
		'scan_store'           => $scans,
		'job_store'            => new Source_Fake_Job_Store(),
		'analysis_store'       => new Source_Fake_Analysis_Store(),
		'proposal_store'       => new Source_Fake_Proposal_Store(),
		'reconciliation_store' => new Source_Fake_Reconciliation_Store(),
		'lock'                 => new Source_Fake_Lock(),
		'wake'                 => static function (): void {},
		'sleeper'              => static function (): void {},
		'schema_verify'        => static fn(): array => array( 'verified' => true ),
		'may'                  => static fn( int $actor ): bool => 7 === $actor,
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
$body    = array(
	'url'        => $at( 'storage.test' ),
	'bucket'     => 'tree',
	'access_key' => ' AKIDTEST ',
	'secret'     => 'test+secret/key',
);
foreach ( array( 'url', 'bucket', 'access_key', 'secret' ) as $missing ) {
	connector_same( 'source_connection_bucket_incomplete', $call( 'POST', '/sources/connections', array_diff_key( $body, array( $missing => 1 ) ) )[1]['code'], "Without {$missing}." );
}
list( $status, $connection ) = $call( 'POST', '/sources/connections', $body );
connector_same( array( 200, 'connected', 'storage.test:' . $port, 's3', 'tree' ), array( $status, $connection['state'], preg_replace( '~\Ahttp://~', '', $connection['server'] ), $connection['service'], $connection['bucket'] ), 'Connected over REST.' );
$id = $connection['id'];

list( $status, $folders ) = $call( 'GET', "/sources/connections/{$id}/folders" );
connector_same( array( 'Books', 'Books 2', 'books 10', 'Music' ), array_column( $folders['folders'], 'name' ), 'Folders only, in the order people read them.' );
connector_same( false, $folders['more'], 'All of them.' );
connector_same( array( 'Books/Shelf' ), array_column( $call( 'GET', "/sources/connections/{$id}/folders", array( 'folder' => 'Books' ) )[1]['folders'], 'folder' ), 'A level down.' );
connector_same( 'source_connection_folder_missing', $call( 'GET', "/sources/connections/{$id}/folders", array( 'folder' => 'Gone' ) )[1]['code'], 'A folder without a key.' );
connector_same( 'source_connection_folder_missing', $call( 'POST', '/sources', array( 'connection' => $id, 'folder' => 'top.pdf', 'label' => 'x' ) )[1]['code'], 'A file is no folder.' );

list( $status, $entry ) = $call( 'POST', '/sources', array( 'connection' => $id, 'folder' => 'Books', 'label' => 'Bucket books' ) );
$source = $entry['source_id'] ?? '';
connector_same(
	array( 200, 's3', array( 'server' => $entry['place']['server'], 'bucket' => 'tree', 'folder' => 'Books' ), 'ready', 's3', true ),
	array( $status, $entry['kind'], $entry['place'], $entry['answer'], $entry['service'], $entry['reachable'] ),
	'The source.'
);
$configuration = $registry->sources[ $source ]['configuration'];
connector_same( array( 'endpoint', 'region', 'bucket', 'addressing', 'folder' ), array_keys( $configuration ), 'Its configuration holds no key.' );
connector_assert( Free_Library_S3_Configuration_Handler::valid( $configuration ), 'And is a valid one.' );
connector_same( 'AKIDTEST:test+secret/key', $registry->credentials[ $source ], 'Both are its credential.' );
connector_same( 'expired', $connections->status( 7, $id )['connection']['state'], 'The connection is used up.' );
$client = Free_Library_Source_Composition::bucket_client( $configuration, $registry->credentials[ $source ] );
connector_assert( null !== $client, 'A client is made of both.' );
connector_same( null, Free_Library_Source_Composition::bucket_client( $configuration, 'no-secret' ), 'A credential that is no pair makes none.' );

// Overlap: the same endpoint and bucket, however they are asked.
$faults( array( 'path' => '403 AccessDenied' ) );
$id = $call( 'POST', '/sources/connections', $body )[1]['id'];
connector_same( 'virtual', $connections->account( 7, $id )['account']['addressing'], 'Asked the other way.' );
$top = $call( 'GET', "/sources/connections/{$id}/folders" )[1];
connector_same( array( 'reason' => 'contains_source', 'label' => 'Bucket books' ), $top['blocked'], 'The bucket holds it.' );
connector_same( array( array( 'reason' => 'is_source', 'label' => 'Bucket books' ), null ), array( $top['folders'][0]['blocked'], $top['folders'][1]['blocked'] ), 'Books is taken, Books 2 is not.' );
foreach ( array( null, 'Books', 'Books/Shelf' ) as $folder ) {
	connector_same( 'source_overlap', $call( 'POST', '/sources', array( 'connection' => $id, 'folder' => $folder, 'label' => 'x' ) )[1]['code'], 'Overlap: ' . $folder );
}
$faults();
$other = $connections->connect_bucket( 7, $at(), 'tree', 'AKIDTEST', 'test+secret/key', 'eu-test-1' )['connection']['id'];
connector_same( null, $call( 'GET', "/sources/connections/{$other}/folders" )[1]['folders'][0]['blocked'], 'Another endpoint is apart.' );
connector_same( 'source_connection_other_bucket', $call( 'POST', "/sources/{$source}/reconnect", array( 'connection' => $other ) )[1]['code'], 'Reconnecting takes the same storage.' );

// A rotated key: the same configuration, another credential.
$scans->add( $source, 'active' );
$id = $call( 'POST', '/sources/connections', array( 'access_key' => 'AKIDNEW' ) + $body )[1]['id'];
list( $status, $entry ) = $call( 'POST', "/sources/{$source}/reconnect", array( 'connection' => $id ) );
connector_same( array( 200, $source, 'ready' ), array( $status, $entry['source_id'], $entry['answer'] ), 'Reconnected.' );
connector_same( array( 'AKIDNEW:test+secret/key', $configuration ), array( $registry->credentials[ $source ], $registry->sources[ $source ]['configuration'] ), 'Only the key changed.' );
connector_assert( ! in_array( 'active', array_column( $scans->sessions, 'lifecycle_state' ), true ), 'A scan of the old key ends.' );

// The server cannot be asked: the source says so without asking.
$before = $logged();
Free_Library_Source_Composition::note_answer( $source, 'refused' );
connector_same( array( 'refused', false ), array( $service->source( $source )['source']['answer'], $service->source( $source )['source']['reachable'] ), 'As the last job found it.' );
connector_same( $before, $logged(), 'Not one request.' );

// Many files in one level do not hold up the screen.
for ( $n = 0; $n <= 5000; ++$n ) {
	$put( sprintf( 'Music/%05d', $n ), 'x' );
}
$faults();
$id = $call( 'POST', '/sources/connections', $body )[1]['id'];
$before                   = $logged();
list( $status, $folders ) = $call( 'GET', "/sources/connections/{$id}/folders", array( 'folder' => 'Music' ) );
connector_same( array( 200, true, Free_Library_Source_Connections::FOLDER_PAGES ), array( $status, $folders['more'], $logged() - $before ), 'A few pages, and more is said.' );
$call( 'DELETE', '/sources/connections/' . $id );

// ---- The command. ----
$file = $log . '.secret';
file_put_contents( $file, "test+secret/key\n" );
$cli  = new Free_Library_Sources_CLI( null, $registry, $scans, new Source_Fake_Job_Store(), null, null, null, new Source_Fake_Analysis_Store(), new Source_Fake_Lock(), new Source_Fake_Proposal_Store(), new Source_Fake_Reconciliation_Store(), $connections );
$args = array(
	'address'     => $at(),
	'bucket'      => 'tree',
	'access-key'  => 'AKIDTEST',
	'secret-file' => $file,
	'folder'      => 'Music',
	'label'       => 'Music',
);
$cli->add_bucket( array(), $args + array( 'secret' => 'test+secret/key' ) );
connector_assert( 1 === count( WP_CLI::$errors ) && str_starts_with( WP_CLI::$errors[0], 'Usage:' ), 'A secret argument is refused.' );
$cli->add_bucket( array(), array( 'secret-file' => $file . '-none' ) + $args );
connector_assert( str_contains( WP_CLI::$errors[1], '--secret-file=-' ), 'No secret, and what to do.' );
$cli->add_bucket( array(), array( 'bucket' => 'nothing' ) + $args );
connector_assert( str_contains( WP_CLI::$errors[2], 'no bucket of this name' ), 'The same sentences as the screen.' );
$cli->add_bucket( array(), $args );
connector_same( array( 2, 'AKIDTEST:test+secret/key' ), array( count( $registry->sources ), $registry->credentials[ WP_CLI::$lines[0] ?? '' ] ?? null ), 'Added.' );
$cli->list( array(), array() );
connector_same( array( 's3', 's3' ), array_column( json_decode( WP_CLI::$lines[1], true )['sources'], 'source_type' ), 'list shows them.' );

// A bucket source may belong to an account that may keep books of its own.
$GLOBALS['options']['free_library_own_works'] = 'on';
$cli->add_bucket( array(), array( 'folder' => 'Books 2', 'label' => 'Owner bucket', 'owner' => 'user8' ) + $args );
$owned_id = WP_CLI::$lines[2] ?? '';
connector_assert( 1 === preg_match( '/\A[0-9a-f-]{36}\z/', $owned_id ) && 8 === ( $GLOBALS['options']['free_library_source_owners'][ $owned_id ] ?? null ), 'add-bucket --owner names the account whose books lie there.' );
$GLOBALS['options'] = array();

// No answer, message, output or stored value ever held a key or a secret.
$said = json_encode( array( $answers, WP_CLI::$lines, WP_CLI::$errors, $GLOBALS['transients'] ), JSON_UNESCAPED_SLASHES );
foreach ( array( 'test+secret/key', 'AKIDTEST', 'AKIDNEW' ) as $secret ) {
	connector_assert( ! str_contains( $said, $secret ), 'A secret was said.' );
}

fwrite( STDOUT, "PASS: connecting a bucket\n" );
