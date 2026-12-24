<?php
/**
 * The signer against Amazon's worked examples, and the S3 client against a server that misbehaves.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-source-http.php';
require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-s3-client.php';

// The examples of "Signature Calculations for the Authorization Header" in the S3 API reference.
$signature = static function ( string $path, array $query, array $headers ): string {
	$sent = Free_Library_S3_Signer::headers(
		'GET',
		'examplebucket.s3.amazonaws.com',
		Free_Library_S3_Signer::encode_path( $path ),
		Free_Library_S3_Signer::encode_query( $query ),
		$headers,
		'AKIAIOSFODNN7EXAMPLE',
		new SensitiveParameterValue( 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY' ),
		'us-east-1',
		gmmktime( 0, 0, 0, 5, 24, 2013 )
	);
	return substr( $sent['Authorization'], -64 );
};
connector_same( 'f0e8bdb87c964420e857bd35b5d6ed310bd44f0170aba48dd91039c6036bdb41', $signature( '/test.txt', array(), array( 'range' => 'bytes=0-9' ) ), 'GET Object.' );
connector_same( 'fea454ca298b7da1c68078a5d1bdbfbbe0d65c699e0f91ac7a200a0136783543', $signature( '/', array( 'lifecycle' => '' ), array() ), 'GET Bucket lifecycle.' );
connector_same( '34b48302e7b5fa45bde8084f4b7868a86f0a534bc59db6670ed5711ef69dc6f7', $signature( '/', array( 'prefix' => 'J', 'max-keys' => '2' ), array() ), 'GET Bucket, a list, with the query given out of order.' );

// "PUT Object" of the same examples: a body signs with its own SHA-256.
$sent = Free_Library_S3_Signer::headers(
	'PUT',
	'examplebucket.s3.amazonaws.com',
	Free_Library_S3_Signer::encode_path( '/test$file.text' ),
	'',
	array(
		'date'                => 'Fri, 24 May 2013 00:00:00 GMT',
		'x-amz-storage-class' => 'REDUCED_REDUNDANCY',
	),
	'AKIAIOSFODNN7EXAMPLE',
	new SensitiveParameterValue( 'wJalrXUtnFEMI/K7MDENG/bPxRfiCYEXAMPLEKEY' ),
	'us-east-1',
	gmmktime( 0, 0, 0, 5, 24, 2013 ),
	hash( 'sha256', 'Welcome to Amazon S3.' )
);
connector_same( '98ad721746da40c64f1a55b78f14c238d841ea1380cd77a1b5971af0ece108bd', substr( $sent['Authorization'], -64 ), 'PUT Object.' );

connector_same( '/b/a%20b%2Bc%2520~-._%C3%A9//d/', Free_Library_S3_Signer::encode_path( "/b/a b+c%20~-._\u{e9}//d/" ), 'A path is encoded once, `~` and `/` are kept and `//` is not collapsed.' );
connector_same( 'a%20b=%2F%2B%20&list-type=2', Free_Library_S3_Signer::encode_query( array( 'list-type' => '2', 'a b' => '/+ ' ) ), 'A query is encoded in full and sorted.' );

define( 'CARLINA_LIBRARY_ALLOWED_HOSTS', array( '127.0.0.1' ) );
list( $port, $log ) = connector_server( 's3-test-server.php' );
$http   = new Free_Library_Source_HTTP( new Free_Library_Source_Egress() );
$make   = static function ( array $with = array(), ?Free_Library_Source_HTTP_Port $transport = null, ?callable $clock = null ) use ( $port, $http ): Free_Library_S3_Client {
	$with += array(
		'endpoint'   => 'http://127.0.0.1:' . $port,
		'region'     => 'eu-test-1',
		'bucket'     => 'books',
		'addressing' => 'path',
		'access_key' => 'AKIDTEST',
		'secret'     => 'test+secret/key',
	);
	return new Free_Library_S3_Client( $with['endpoint'], $with['region'], $with['bucket'], $with['addressing'], $with['access_key'], $with['secret'], $transport ?? $http, $clock );
};
$client = $make();
$logged = static fn(): string => (string) file_get_contents( $log );
$folder = static function ( string $path, ?Free_Library_S3_Client $of = null ) use ( $client ): array {
	$entries = array();
	$result  = ( $of ?? $client )->list_folder(
		$path,
		static function ( array $entry ) use ( &$entries ): void {
			$entries[] = $entry;
		}
	);
	return array( $result, $entries );
};
$page = static function ( string $path, ?array $from = null, ?Free_Library_S3_Client $of = null ) use ( $client ): array {
	$entries = array();
	$result  = ( $of ?? $client )->list_page(
		$path,
		static function ( array $entry ) use ( &$entries ): void {
			$entries[] = $entry;
		},
		$from
	);
	return array( $result, $entries );
};
$read = static function ( string $path, int $offset = 0, int $length = 10, ?string $etag = '"file"', ?Free_Library_S3_Client $of = null ) use ( $client ): array {
	$bytes  = '';
	$result = ( $of ?? $client )->read_range(
		$path,
		$offset,
		$length,
		$etag,
		static function ( string $piece ) use ( &$bytes ): void {
			$bytes .= $piece;
		}
	);
	connector_assert( 'ok' === $result['state'] || '' === $bytes, 'A failed read passes no bytes.' );
	return array( $result, $bytes );
};

// Settings.
foreach ( array(
	'endpoint'   => array( 'ftp://host', 'https://host/path', 'https://user@host', 'https://host?x', 'host', 'https://host:70000', 'https://[zz]', 'https://host.', "https://host\n" ),
	'region'     => array( '', 'a/b', "a\n", 'a b' ),
	'bucket'     => array( 'ab', 'Books', 'a_b', '-ab', 'ab-', 'a..b', '10.0.0.1', 'xn--abc', str_repeat( 'a', 64 ), 'a/b' ),
	'addressing' => array( '', 'auto' ),
	'access_key' => array( '', 'a/b', 'a,b', 'a b' ),
	'secret'     => array( '', 'a b', "a\n" ),
) as $setting => $bad ) {
	foreach ( $bad as $value ) {
		try {
			$make( array( $setting => $value ) );
			connector_assert( false, "Accepted {$setting} " . var_export( $value, true ) );
		} catch ( InvalidArgumentException $error ) {
			connector_same( $setting, $error->getMessage(), 'The refused setting is named.' );
		}
	}
}
foreach ( array(
	array( 'https://s3.example.org', 'a.b', 'virtual' ),
	array( 'https://10.0.0.1', 'books', 'virtual' ),
	array( 'https://[::1]', 'books', 'virtual' ),
) as $bad ) {
	try {
		$make( array( 'endpoint' => $bad[0], 'bucket' => $bad[1], 'addressing' => $bad[2] ) );
		connector_assert( false, 'Accepted virtual-hosted ' . $bad[0] );
	} catch ( InvalidArgumentException $error ) {
		connector_same( 'addressing', $error->getMessage(), 'Virtual-hosted addressing needs a name it can extend.' );
	}
}

// What goes on the wire for each addressing and endpoint.
$spy = new class() implements Free_Library_Source_HTTP_Port {
	public array $sent = array();
	public function request( string $method, string $url, array $options = array() ): array {
		$this->sent = array( $url, $options['headers'] );
		return array( 'state' => 'failed', 'reason' => 'unreachable' );
	}
};
$make( array( 'endpoint' => 'HTTPS://S3.Example.org:443/', 'addressing' => 'virtual' ), $spy )->stat( 'a b' );
connector_same( 'https://books.s3.example.org/a%20b', $spy->sent[0], 'Virtual-hosted: the bucket is in the host, and a default port is left out.' );
$make( array( 'endpoint' => 'https://[0:0:0:0:0:0:0:1]:9000' ), $spy )->stat( 'a' );
connector_same( 'https://[::1]:9000/books/a', $spy->sent[0], 'An IPv6 address is signed as the transport writes it.' );

// Secrets.
$secret = 'test+secret/key';
ob_start();
var_dump( $client );
print_r( $client );
var_export( $client->stat( 'novel.bin' ) );
// var_export() warns of the loop inside the transport and leaves the rest whole.
@var_export( $client );
$dumps = ob_get_clean() . json_encode( $client ) . print_r( (array) $client, true );
connector_assert( ! str_contains( $dumps, $secret ), 'No dump shows the secret.' );
try {
	serialize( $client );
	connector_assert( false, 'A client with a secret is not stored.' );
} catch ( Exception $error ) {
	connector_assert( ! str_contains( $error->getMessage(), $secret ), 'Nor does the refusal to store it.' );
}
ini_set( 'zend.exception_ignore_args', '0' );
ini_set( 'zend.exception_string_param_max_len', '1000' );
try {
	new Free_Library_S3_Client( 'https://s3.example.org', 'eu-test-1', 'NO', 'path', 'AKIDTEST', $secret, $http );
} catch ( InvalidArgumentException $error ) {
	connector_assert( str_contains( (string) $error, "'NO'" ) && ! str_contains( (string) $error . print_r( $error->getTrace(), true ), $secret ), 'A trace shows the arguments, but not the secret.' );
}
$wrong = $make( array( 'secret' => 'not-the-secret' ) );
$all   = array( $wrong->stat( 'novel.bin' ), $wrong->stat( '' ), $read( 'novel.bin', 0, 1, null, $wrong )[0], $folder( '', $wrong )[0], $page( '', null, $wrong )[0], $wrong->probe() );
foreach ( $all as $answer ) {
	connector_same( array( 'state' => 'refused', 'reason' => 'signature' ), $answer, 'A wrong secret is refused, with nothing of what the server said.' );
}
connector_assert( ! str_contains( $logged(), 'secret' ), 'The secret is never sent.' );

// Account, region, clock and bucket.
connector_same( array( 'state' => 'refused', 'reason' => 'access_key' ), $make( array( 'access_key' => 'NOBODY' ) )->stat( '' ), 'An unknown key id is refused.' );
connector_same( array( 'state' => 'wrong_region', 'region' => 'eu-test-1' ), $folder( '', $make( array( 'region' => 'us-east-1' ) ) )[0], 'A wrong region names the right one.' );
connector_same( array( 'state' => 'wrong_region', 'region' => 'eu-test-1' ), $make( array( 'region' => 'us-east-1' ) )->stat( 'novel.bin' ), 'Also where HEAD cannot say it.' );
connector_same( array( 'state' => 'wrong_region', 'region' => 'ap-other-2' ), $folder( 'moved' )[0], 'A 301 names the region of its header.' );
connector_same( array( 'state' => 'wrong_region', 'region' => 'ap-other-2' ), $read( 'fault/moved' )[0], 'For a read too.' );
$late = $make( array(), null, static fn(): int => time() - 3600 );
connector_same( array( 'state' => 'clock_wrong' ), $folder( '', $late )[0], 'A clock that is off is told apart.' );
connector_same( array( 'state' => 'clock_wrong' ), $late->stat( 'novel.bin' ), 'Also after a HEAD.' );
$gone = $make( array( 'bucket' => 'no-such' ) );
foreach ( array( $folder( '', $gone )[0], $page( '', null, $gone )[0], $gone->stat( 'novel.bin' ), $gone->stat( '' ), $read( 'novel.bin', 0, 1, null, $gone )[0], $gone->probe() ) as $answer ) {
	connector_same( array( 'state' => 'no_bucket' ), $answer, 'A missing bucket never looks like a missing file.' );
}

// Listing: what must not end early or be taken for the whole.
foreach ( array(
	'cut'             => 'truncated',
	'unsorted'        => 'unordered',
	'unsaid'          => 'bad_listing',
	'keyless'         => 'bad_listing',
	'said-twice'      => 'bad_listing',
	'fewer-than-said' => 'bad_listing',
	'none-but-said'   => 'bad_listing',
	'entity'          => 'bad_listing',
	'broken'          => 'bad_listing',
	'html'            => 'bad_listing',
	'unclosed'        => 'bad_listing',
	'no-key'          => 'status_404',
	'other-xml'       => 'bad_listing',
	'outside'         => 'prefix_ignored',
	'redirect'        => 'status_302',
	'lost'            => 'status_404',
) as $path => $reason ) {
	foreach ( array( $page( $path ), $folder( $path ) ) as $answer ) {
		connector_same( array( 'state' => 'malformed', 'reason' => $reason ), $answer[0], 'Listing ' . $path );
		connector_same( array(), $answer[1], 'Nothing is passed of ' . $path );
	}
}
connector_assert( ! str_contains( $logged(), 'leaked' ), 'No entity was fetched.' );
connector_assert( ! str_contains( $logged(), 'elsewhere HTTP' ) && ! str_contains( $logged(), '/books/elsewhere ' ), 'The redirect target was not asked.' );
foreach ( array( $page( 'endless-body' ), $folder( 'endless-body' ) ) as $answer ) {
	connector_same( array( 'state' => 'malformed', 'reason' => 'too_large' ), $answer[0], 'A listing that never ends is cut off.' );
}
connector_same( array( 'state' => 'busy', 'retry_after' => 30 ), $page( 'busy' )[0], 'SlowDown waits as told.' );
connector_same( array( 'state' => 'no_bucket' ), $folder( 'gone' )[0], 'NoSuchBucket.' );
connector_same( 'bad_listing', $page( 'grouped' )[0]['reason'], 'Folders where none were asked for would hide files.' );
connector_same( 'bad_listing', $folder( 'bare-folder' )[0]['reason'], 'A folder without its slash.' );
connector_same( 'delimiter_ignored', $folder( 'flat' )[0]['reason'], 'And files of a deeper level where one level was asked for.' );
connector_same( 'truncated', $folder( 'no-token' )[0]['reason'], 'One level goes on only with a token.' );
$before = substr_count( $logged(), 'prefix=same-token' );
connector_same( 'endless', $folder( 'same-token' )[0]['reason'], 'The same token again.' );
connector_same( 2, substr_count( $logged(), 'prefix=same-token' ) - $before, 'Which ends it at once.' );
connector_same( 'endless', $folder( 'endless' )[0]['reason'], 'Pages without end.' );
connector_same( 'unordered', $folder( 'same-page' )[0]['reason'], 'A page that repeats.' );
$first = $page( 'same-page' );
connector_same( array( 'after' => 'same-page/a' ), $first[0]['next'], 'The last key is what the next page starts after.' );
connector_same( 'unordered', $page( 'same-page', $first[0]['next'] )[0]['reason'], 'A server that does not start there is found out.' );
$before = substr_count( $logged(), 'prefix=same-token' );
connector_same( 'truncated', $page( 'same-token' )[0]['reason'], 'No key and the same token: nothing to go on from.' );
connector_same( 2, substr_count( $logged(), 'prefix=same-token' ) - $before, 'Which is seen at once too.' );
foreach ( array( 'in-circles', 'endless' ) as $path ) {
	$before = substr_count( $logged(), 'prefix=' . $path );
	connector_same( 'endless', $page( $path )[0]['reason'], 'Empty pages that lead nowhere: ' . $path );
	connector_same( 21, substr_count( $logged(), 'prefix=' . $path ) - $before, 'After twenty of them: ' . $path );
}
$first = $page( 'no-token' );
connector_same( array( 'after' => 'no-token/a' ), $first[0]['next'], 'No token is needed where there is a key.' );
connector_same( array( 'no-token/b' ), array_column( $page( 'no-token', $first[0]['next'] )[1], 'path' ), 'And the list goes on.' );
foreach ( array( 'token-only', 'late' ) as $path ) {
	$first = $page( $path );
	connector_same( array( $path . '/a' ), array_column( $first[1], 'path' ), 'An empty page is passed over by its token: ' . $path );
	connector_same( null, $first[0]['next'], 'To the end of the list: ' . $path );
}
connector_same( array( 'prefixes-not-counted/a', 'prefixes-not-counted/sub' ), array_column( $folder( 'prefixes-not-counted' )[1], 'path' ), 'A server that counts only the files is believed.' );
connector_same( array( 'state' => 'malformed', 'reason' => 'truncated' ), $client->stat( 'cut' ), 'A list cut short before any key does not make a folder.' );
connector_same( array( 'unencoded/a+b%20' ), array_column( $page( 'unencoded' )[1], 'path' ), 'Keys are decoded only when the server says it encoded them.' );

// 2,500 keys in three pages.
$next  = null;
$found = array();
$pages = 0;
do {
	list( $result, $entries ) = $page( 'many', $next );
	connector_same( 'ok', $result['state'], 'A page of many.' );
	$found = array_merge( $found, array_column( $entries, 'path' ) );
	$next  = $result['next'];
	++$pages;
} while ( null !== $next );
connector_same( array( 3, 2500, 2500, 'many/00000', 'many/02499' ), array( $pages, count( $found ), count( array_unique( $found ) ), $found[0], $found[2499] ), 'Every key, once.' );
connector_assert( str_contains( $logged(), 'start-after=many%2F00999' ) && ! str_contains( $logged(), 'continuation-token=b' ), 'Resumed by key, not by token.' );
connector_same( 2500, $folder( 'many' )[0]['entries'], 'One level over several pages.' );

// Names, folders and entries.
$odd_names = array( 'odd/!"#$&\'()*,:;=?@[]^`{|}<>.txt', 'odd/100%/x', 'odd/a b+c%20~.pdf', "odd/\u{e9} e\u{301} \u{65e5}\u{672c}.pdf" );
list( $result, $entries ) = $page( 'odd' );
connector_same( $odd_names, array_column( $entries, 'path' ), 'Keys are kept byte for byte; folder markers are not files.' );
connector_same( array( 'state' => 'ok', 'entries' => 4, 'odd' => 7, 'next' => null ), $result, 'What cannot be a path is counted.' );
foreach ( $odd_names as $name ) {
	connector_same( $name, $client->stat( $name )['entry']['path'] ?? null, 'HEAD of ' . $name );
	connector_same( 'abc', $read( $name, 0, 3 )[1], 'GET of ' . $name );
}
connector_assert( str_contains( $logged(), 'GET /books/odd/a%20b%2Bc%2520~.pdf range=' ), 'The key is sent encoded once.' );

list( $result, $entries ) = $folder( '' );
connector_same( array( 'fault', 'many', 'marker-only', 'odd', 'shelf' ), array_column( array_values( array_filter( $entries, static fn( $entry ) => $entry['is_folder'] ) ), 'name' ), 'The folders of a level.' );
connector_same( array( 'state' => 'ok', 'entries' => 7, 'odd' => 0 ), $result, 'The bucket has two files and five folders.' );
list( $result, $entries ) = $folder( 'shelf' );
connector_same(
	array(
		array(
			'path'        => 'shelf/a.pdf',
			'name'        => 'a.pdf',
			'is_folder'   => false,
			'size'        => 12,
			'modified_at' => '2022-07-20 05:12:23',
			'etag'        => '"file"',
			'file_id'     => null,
			'mount_type'  => null,
		),
		array(
			'path'        => 'shelf/deep',
			'name'        => 'deep',
			'is_folder'   => true,
			'size'        => null,
			'modified_at' => null,
			'etag'        => null,
			'file_id'     => null,
			'mount_type'  => null,
		),
	),
	$entries,
	'Entries in the shape of the WebDAV client.'
);
connector_same( $entries[0], $client->stat( 'shelf/a.pdf' )['entry'], 'HEAD describes a file as its listing does.' );
connector_same( $entries[1], $client->stat( 'shelf/deep' )['entry'], 'And a folder.' );
connector_same( 7, $folder( 'odd' )[0]['odd'] + $folder( 'odd/full' )[0]['odd'], 'One level counts what cannot be a path too.' );
connector_same( array( 'state' => 'ok', 'entries' => 0, 'odd' => 0 ), $folder( 'marker-only' )[0], 'A folder made by hand is there and empty.' );
connector_same( true, $client->stat( 'marker-only' )['entry']['is_folder'], 'And can be read.' );
connector_same( array( 'state' => 'not_found' ), $folder( 'nothing' )[0], 'A folder without keys is not there.' );
connector_same( array( 'state' => 'not_found' ), $folder( 'novel.bin' )[0], 'A file is not a folder.' );
connector_same( array( 'state' => 'not_found' ), $client->stat( 'shelf/a' ), 'The start of a name is not a file or folder.' );
connector_same( true, $client->stat( '' )['entry']['is_folder'], 'The bucket can be read.' );
$before = strlen( $logged() );
foreach ( array( '..', 'a/../b', '/a', 'a/', 'a//b', '.', "a\n", "a\xff" ) as $path ) {
	foreach ( array( $client->stat( $path ), $folder( $path )[0], $page( $path )[0] ) as $answer ) {
		connector_same( 'invalid_path', $answer['reason'], 'Refused path.' );
	}
	connector_same( 'invalid_request', $read( $path )[0]['reason'], 'Refused read.' );
}
connector_same( $before, strlen( $logged() ), 'A refused path sends nothing.' );

// HEAD that is not 200.
foreach ( array(
	'fault/nothing'       => array( 'state' => 'not_found' ),
	'fault/denied'        => array( 'state' => 'unreadable', 'reason' => 'access_denied' ),
	'fault/slowdown'      => array( 'state' => 'busy', 'retry_after' => 30 ),
	'fault/temporary'     => array( 'state' => 'busy', 'retry_after' => 60 ),
	'fault/broken-server' => array( 'state' => 'unreachable', 'reason' => 'status_500' ),
	'fault/bad-request'   => array( 'state' => 'malformed', 'reason' => 'status_400' ),
) as $path => $expected ) {
	connector_same( $expected, $client->stat( $path ), 'stat of ' . $path );
}
$blind = $make( array( 'access_key' => 'NOLIST' ) );
connector_same( array( 'state' => 'refused', 'reason' => 'access_denied' ), $blind->stat( 'fault/denied' ), 'A 403 is never a missing file: without listing it is a refusal.' );
connector_same( array( 'state' => 'refused', 'reason' => 'access_denied' ), $read( 'fault/denied', 0, 1, null, $blind )[0], 'For a read too.' );

// Ranges.
foreach ( array(
	'fault/whole'         => array( 'state' => 'malformed', 'reason' => 'range_ignored' ),
	'fault/wrong-range'   => array( 'state' => 'malformed', 'reason' => 'bad_range' ),
	'fault/short'         => array( 'state' => 'malformed', 'reason' => 'bad_range' ),
	'fault/changing'      => array( 'state' => 'changed', 'reason' => 'etag' ),
	'fault/no-etag'       => array( 'state' => 'malformed', 'reason' => 'no_etag' ),
	'fault/unsatisfiable' => array( 'state' => 'changed', 'reason' => 'range' ),
	'fault/endless-body'  => array( 'state' => 'malformed', 'reason' => 'too_large' ),
	'fault/archived'      => array( 'state' => 'unreadable', 'reason' => 'archived' ),
	'fault/denied'        => array( 'state' => 'unreadable', 'reason' => 'access_denied' ),
	'fault/slowdown'      => array( 'state' => 'busy', 'retry_after' => 30 ),
	'fault/html-gone'     => array( 'state' => 'malformed', 'reason' => 'status_404' ),
	'fault/nothing'       => array( 'state' => 'not_found' ),
) as $path => $expected ) {
	connector_same( $expected, $read( $path )[0], 'Read of ' . $path );
}
connector_same( array( 'state' => 'changed', 'reason' => 'precondition' ), $read( 'novel.bin', 0, 10, '"old"' )[0], 'A 412 is a change.' );
connector_same( 'weak_etag', $read( 'fault/weak', 0, 10, null )[0]['reason'], 'A weak ETag learnt with the bytes does not count.' );
connector_same( 'ok', $read( 'fault/encoded' )[0]['state'], 'A stored encoding is the object\'s own.' );
$before = strlen( $logged() );
connector_same( 'weak_etag', $read( 'novel.bin', 0, 10, 'W/"file"' )[0]['reason'], 'A weak ETag conditions nothing.' );
connector_same( 'invalid_request', $read( 'novel.bin', 0, 0 )[0]['reason'], 'An empty range is not asked for.' );
connector_same( $before, strlen( $logged() ), 'Neither is sent.' );
connector_same( array( array( 'state' => 'ok', 'bytes' => 5, 'etag' => '"file"' ), 'bcdef' ), $read( 'novel.bin', 1, 5 ), 'A range is read.' );
connector_same( 'a', $read( 'novel.bin', 0, 1, null )[1], 'The first byte alone.' );
connector_same( 'a', $read( 'one-byte', 0, 1 )[1], 'A one-byte file.' );

// Probe.
$able = array(
	'state'        => 'ok',
	'file_ids'     => false,
	'folder_etags' => false,
	'mount_types'  => false,
	'ranges'       => true,
	'conditional'  => true,
);
connector_same( $able, $client->probe(), 'The probe lists, reads a range and tries If-Match.' );
connector_same( array( 'state' => 'refused', 'reason' => 'read_denied' ), $make( array( 'access_key' => 'LISTONLY' ) )->probe(), 'A key that reads nothing is no use.' );
connector_same( array( 'state' => 'refused', 'reason' => 'access_denied' ), $blind->probe(), 'Nor one that may not list.' );
$deaf = new class( $http ) implements Free_Library_Source_HTTP_Port {
	public function __construct( private Free_Library_Source_HTTP_Port $http ) {}
	public function request( string $method, string $url, array $options = array() ): array {
		// Signed as sent, then answered as by a server that does not look at it.
		$answer = $this->http->request( $method, $url, $options );
		if ( 412 === ( $answer['status'] ?? 0 ) ) {
			file_put_contents( $options['to_file'], 'ab' );
			$answer['status']  = 206;
			$answer['headers'] = array( 'etag' => '"file"', 'content-range' => 'bytes 0-1/4096' );
		}
		return $answer;
	}
};
connector_same( array_merge( $able, array( 'conditional' => false ) ), $make( array(), $deaf )->probe(), 'A server that ignores If-Match conditions nothing.' );
$same = new class( $http, $make ) implements Free_Library_Source_HTTP_Port {
	public array $conditions = array();
	public function __construct( private Free_Library_Source_HTTP_Port $http, private $make ) {}
	public function request( string $method, string $url, array $options = array() ): array {
		// A listing whose files carry the tag the probe would make up.
		if ( ! isset( $options['headers']['if-match'] ) ) {
			$answer = $this->http->request( $method, $url, $options );
			if ( isset( $answer['file'] ) && str_contains( $url, 'list-type' ) ) {
				file_put_contents( $answer['file'], str_replace( '&quot;file&quot;', '&quot;carlina-probe&quot;', (string) file_get_contents( $answer['file'] ) ) );
			}
			return $answer;
		}
		$this->conditions[] = $options['headers']['if-match'];
		file_put_contents( $options['to_file'], 'ab' );
		return 1 === count( $this->conditions )
			? array( 'state' => 'answered', 'status' => 206, 'headers' => array( 'etag' => '"carlina-probe"', 'content-range' => 'bytes 0-1/4096' ) )
			: array( 'state' => 'answered', 'status' => 412, 'headers' => array() );
	}
};
connector_same( $able, $make( array(), $same )->probe(), 'The probe with such a tag.' );
connector_same( array( '"carlina-probe"', '"carlina-probe-2"' ), $same->conditions, 'The made-up tag is never the file\'s own.' );

echo "S3 client contract passed.\n";
