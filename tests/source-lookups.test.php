<?php
/**
 * Online lookups of DOIs and ISBNs, from the rules to the whole chain of jobs.
 *
 * The stores, the grouper, the matcher, both jobs, the client and the book
 * metadata service are the real ones. The services' answers are recorded here,
 * made up after the shape the real ones have; nothing uses the network.
 *
 * @package FreeLibrary
 */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_VERSION', '9.9.9' );

/** As WordPress. */
final class WP_Error {
	/**
	 * Capture the error.
	 *
	 * @param string $code    Code.
	 * @param string $message Message.
	 * @param mixed  $data    Data.
	 */
	public function __construct( private string $code = '', private string $message = '', private $data = null ) {}
	/** As WordPress. */
	public function get_error_code(): string {
		return $this->code;
	}
	/** As WordPress. */
	public function get_error_data() {
		return $this->data;
	}
}

$GLOBALS['lookup_options']  = array();
$GLOBALS['lookup_books']    = array();
$GLOBALS['lookup_requests'] = array();

function __( $text ) {
	return $text;
}
function is_wp_error( $value ): bool {
	return $value instanceof WP_Error;
}
function get_option( $name, $fallback = false ) {
	return $GLOBALS['lookup_options'][ $name ] ?? $fallback;
}
function sanitize_text_field( $value ): string {
	return trim( strip_tags( (string) $value ) );
}
function wp_kses_post( $value ): string {
	return (string) $value;
}
function wp_strip_all_tags( $value ): string {
	return trim( strip_tags( (string) $value ) );
}
function wp_json_encode( $value, $flags = 0 ) {
	return json_encode( $value, $flags );
}
function wp_parse_url( $url ) {
	return parse_url( $url );
}
function wp_remote_retrieve_response_code( $response ): int {
	return (int) $response['code'];
}
function wp_remote_retrieve_body( $response ): string {
	return (string) $response['body'];
}
function wp_remote_retrieve_header( $response, $name ) {
	return $response['headers'][ $name ] ?? '';
}
/** Open Library and Google, answering from the list for each ISBN. */
function wp_safe_remote_get( $url, $args = array() ) {
	$GLOBALS['lookup_requests'][] = array( $url, $args );
	foreach ( $GLOBALS['lookup_books'] as $part => $response ) {
		if ( false !== strpos( $url, (string) $part ) ) {
			return $response;
		}
	}
	return array(
		'code'    => 200,
		'body'    => '{}',
		'headers' => array(),
	);
}

require_once __DIR__ . '/../free-library/includes/free-library-language-normalization.php';
require_once __DIR__ . '/../free-library/includes/services/class-free-library-book-metadata-service.php';
require_once __DIR__ . '/../free-library/includes/core/interface-free-library-source-http-port.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-proposal-store.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-matching-job-handler.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-enrichment-job-handler.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-lookup-store.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-lookup-client.php';
require_once __DIR__ . '/fixtures/source-store-fake-wpdb.php';
require_once __DIR__ . '/fixtures/source-proposal-world.php';

/**
 * Fail unless two values are the same.
 *
 * @param mixed  $expected Expected.
 * @param mixed  $actual   Actual.
 * @param string $message  What was checked.
 */
function proposal_store_same( $expected, $actual, string $message ): void {
	if ( $expected !== $actual ) {
		fwrite( STDERR, "FAIL: {$message} (expected " . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ")\n" );
		exit( 1 );
	}
}

/** doi.org and the agencies behind it: recorded answers by address. */
final class Lookup_HTTP implements Free_Library_Source_HTTP_Port {
	/** @var array<string,array<string,mixed>> */
	public array $answers = array();
	/** @var list<array{0:string,1:string,2:array<string,mixed>}> */
	public array $requests = array();

	public function request( string $method, string $url, array $options = array() ): array {
		$this->requests[] = array( $method, $url, $options );
		return $this->answers[ $url ] ?? array(
			'state'   => 'answered',
			'status'  => 404,
			'headers' => array(),
			'body'    => '',
		);
	}

	public static function answer( int $status, string $body = '', array $headers = array() ): array {
		return array(
			'state'   => 'answered',
			'status'  => $status,
			'headers' => $headers,
			'body'    => $body,
		);
	}
}

/** Two sources, both enabled. */
final class Lookup_Registry {
	public function read_configuration( array $command ): array {
		return array(
			'state'         => 'ok',
			'reason_code'   => 'accepted',
			'source'        => array(
				'source_type'              => 'local_mount',
				'label'                    => 'Books',
				'enabled'                  => true,
				'configuration_generation' => 1,
			),
			'configuration' => array( 'mount_alias' => 'books' ),
		);
	}
}

const LOOKUP_ONE  = '11111111-1111-4111-8111-111111111111';
const LOOKUP_TWO  = '22222222-2222-4222-8222-222222222222';
const LOOKUP_ISBN = '9780306406157';
const LOOKUP_DOI  = '10.5555/example.1';

/**
 * A recorded answer of Open Library's books API.
 *
 * @param string              $title Title.
 * @param array<string,mixed> $with  Other fields.
 */
function lookup_open_library( string $title, array $with = array(), string $isbn = LOOKUP_ISBN ): array {
	return array(
		'code'    => 200,
		'headers' => array(),
		'body'    => json_encode(
			array(
				'ISBN:' . $isbn => $with + array(
					'title'        => $title,
					'authors'      => array( array( 'name' => 'Ada Example' ) ),
					'publishers'   => array( array( 'name' => 'Sample Press' ) ),
					'publish_date' => '3 January 2017',
					'identifiers'  => array( 'isbn_13' => array( $isbn ) ),
					'key'          => '/books/OL1M',
				),
			)
		),
	);
}

/**
 * A recorded CSL JSON answer for a DOI.
 *
 * @param array<string,mixed> $with Fields that differ.
 */
function lookup_csl( array $with = array() ): string {
	return (string) json_encode(
		$with + array(
			'DOI'             => strtoupper( LOOKUP_DOI ),
			'type'            => 'journal-article',
			'title'           => 'A Study of <i>Examples</i>',
			'subtitle'        => array(),
			'author'          => array(
				array(
					'given'  => 'Ada',
					'family' => 'Example',
				),
				array( 'literal' => 'The Sample Group' ),
			),
			'issued'          => array( 'date-parts' => array( array( 2015, 5, 27 ) ) ),
			'publisher'       => 'Sample Press',
			'container-title' => 'Journal of Samples',
			'language'        => 'en',
		)
	);
}

/** The whole chain over one database. */
final class Lookup_World {
	public Proposal_Store_World $world;
	public Free_Library_Source_Lookup_Store $lookups;
	public Lookup_HTTP $http;
	/** @var list<array<string,mixed>> */
	public array $queue = array();
	/** @var list<string> */
	public array $kinds = array();
	/** @var array<string,int> */
	public array $waits = array();
	/** @var list<array<string,mixed>> */
	public array $results = array();
	public float $now = 1000000.0;
	/** Seconds that one request takes. */
	public float $request_seconds = 0.0;
	/** Seconds that pass with every look at the clock. */
	public float $tick = 0.0;
	/** @var list<float> */
	public array $slept = array();
	/** When the first answer came. */
	public ?float $answered = null;
	/** Run after each request. */
	public $meanwhile = null;

	public function __construct() {
		$this->world                = new Proposal_Store_World();
		$this->lookups              = new Free_Library_Source_Lookup_Store( $this->world->db, 'wp_' );
		$this->http                 = new Lookup_HTTP();
		$GLOBALS['lookup_books']    = array();
		$GLOBALS['lookup_requests'] = array();
		$GLOBALS['lookup_options']  = array();
	}

	public function requests(): int {
		return count( $this->http->requests ) + count( $GLOBALS['lookup_requests'] );
	}

	public function switch_on( string $source = LOOKUP_ONE, bool $on = true ): void {
		proposal_store_same( true, $this->lookups->set_lookups( $source, $on ), 'the switch turns' );
	}

	public function enqueue( array $command ): array {
		$this->queue[] = $command;
		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
		);
	}

	private function handlers(): array {
		$clock  = fn(): float => $this->now += $this->tick;
		$client = new Free_Library_Source_Lookup_Client(
			$this->http,
			new Free_Library_Book_Metadata_Service(),
			Free_Library_Source_Lookup_Client::pacer(
				$clock,
				function ( float $seconds ): void {
					$this->slept[] = $seconds;
					$this->now    += $seconds;
				}
			)
		);
		$spy    = new class( $client, $this ) {
			public function __construct( private object $client, private Lookup_World $owner ) {}
			public function lookup( string $kind, string $identifier ): array {
				$answer            = $this->client->lookup( $kind, $identifier );
				$this->owner->now += $this->owner->request_seconds;
				if ( null !== $this->owner->meanwhile ) {
					call_user_func( $this->owner->meanwhile );
				}
				return $answer;
			}
		};
		return array(
			'source_matching'   => new Free_Library_Source_Matching_Job_Handler(
				new Lookup_Registry(),
				$this->world->store,
				new Free_Library_Catalogue_Work_Matcher( $this->world->db, 'wp_' ),
				array( $this, 'enqueue' ),
				$clock,
				null,
				null,
				$this->lookups
			),
			'source_enrichment' => new Free_Library_Source_Enrichment_Job_Handler(
				new Lookup_Registry(),
				$this->lookups,
				$spy,
				array( $this, 'enqueue' ),
				$clock,
				null,
				null,
				fn( string $service ): int => $this->waits[ $service ] ?? 0,
				function ( string $service, int $until ): void {
					$this->waits[ $service ] = $until;
				}
			),
		);
	}

	/**
	 * Run the queue until it is empty; a retried job waits its delay and is claimed again, five times at most.
	 */
	public function drain(): void {
		$handlers = $this->handlers();
		$jobs     = 0;
		while ( $this->queue ) {
			$command = array_shift( $this->queue );
			for ( $attempt = 1; $attempt <= 5; $attempt++ ) {
				proposal_store_same( true, ++$jobs < 60, 'the jobs end' );
				$this->kinds[] = $command['kind'];
				$result        = $handlers[ $command['kind'] ]->handle(
					array(
						'command' => $command,
						'attempt' => $attempt,
					)
				);
				$this->results[] = $result;
				if ( 'retry' !== $result['outcome'] ) {
					proposal_store_same( 'complete', $result['outcome'], 'a slice completes' );
					break;
				}
				$this->now += $result['retry_delay_seconds'];
			}
		}
	}

	/** One matching run, as after a scan, and what it starts. */
	public function scan( string $scan = '', string $source = LOOKUP_ONE ): void {
		$this->enqueue( Free_Library_Source_Matching_Job_Handler::build_command( $source, 1, '' === $scan ? $this->world->scan : $scan, null, 20 ) );
		$this->drain();
	}

	/** A file whose own metadata is given; origins follow the values. */
	public function file( int $id, string $path, array $metadata, int $source = 1 ): void {
		$origins = array_fill_keys( array_keys( $metadata ), 'pdf_info' );
		$this->world->file(
			$id,
			$path,
			array(
				'source'   => $source,
				'metadata' => $metadata + array( 'origins' => $origins ),
			)
		);
	}

	public function payload( int $id = 1 ): array {
		return $this->world->proposal( $id )['payload'];
	}

	public function answers(): array {
		return $this->world->column( "SELECT identifier_kind || ' ' || identifier || ' ' || state || ' ' || attempts FROM wp_free_library_source_lookups ORDER BY id" );
	}
}

// Which identifiers are asked for.
proposal_store_same(
	array( array( 'doi', LOOKUP_DOI ), array( 'isbn', LOOKUP_ISBN ), array( 'isbn', '9783161484100' ), array( 'isbn', '9780262035613' ) ),
	Free_Library_Source_Lookup_Rules::identifiers(
		array(
			'isbn' => array( '0-306-40615-2', LOOKUP_ISBN, 'not one', '9783161484100', '9780262035613', '9781492078005' ),
			'doi'  => LOOKUP_DOI,
		)
	),
	'the DOI first, then three ISBNs at most, each once'
);
proposal_store_same( array(), Free_Library_Source_Lookup_Rules::identifiers( array( 'doi' => '10.5555/ärger' ) ), 'an identifier that the database could not match exactly is left alone' );

// When an answer counts.
$work   = static fn( string $title, string $origin, array $authors = array(), string $file = '' ): array => array(
	'fields'     => array(
		'title'   => $title,
		'authors' => array_map( static fn( $name ) => array( 'name' => $name ), $authors ),
	),
	'origins'    => array(
		'title'   => $origin,
		'authors' => 'epub',
	),
	'file_title' => '' === $file ? $title : $file,
);
$record = array(
	'title'    => 'The Art of Examples',
	'subtitle' => 'A Practical Guide',
	'authors'  => array( 'Ada Example' ),
);
$agrees = static fn( array $candidate, ?array $answer = null ) => Free_Library_Source_Lookup_Rules::agreement( $candidate, $answer ?? $record );
proposal_store_same( 'title', $agrees( $work( 'art of EXAMPLES, the', 'epub' ) ), 'words are folded, order free, and the subtitle may be missing here' );
proposal_store_same( 'title', $agrees( $work( 'The Art of Examples: A Practical Guide', 'epub' ) ), 'the whole title' );
proposal_store_same(
	'title',
	$agrees(
		$work( 'The Art of Examples: A Practical Guide', 'epub' ),
		array(
			'title'   => 'The art of examples',
			'authors' => array(),
		)
	),
	'the subtitle may be missing there'
);
proposal_store_same( null, $agrees( $work( 'The Art of Examples: A History', 'epub' ) ), 'two different subtitles are two books' );
proposal_store_same( 'title', $agrees( $work( 'Scan 0042', 'pdf_info', array(), 'The Art of Examples' ) ), 'the file name may agree' );
proposal_store_same( null, $agrees( $work( 'Other Matters', 'epub' ) ), 'another title' );
proposal_store_same( 'authors', $agrees( $work( 'chapter 3 draft', 'file_name', array( 'Example, Ada' ) ) ), 'authors agree in either order' );
proposal_store_same( 'authors', $agrees( $work( 'Examples at work', 'epub', array( 'A. Example' ) ) ), 'authors agree and the titles share a word' );
proposal_store_same( null, $agrees( $work( 'Other Matters', 'epub', array( 'Ada Example' ) ) ), 'the same person wrote another book' );
proposal_store_same( null, $agrees( $work( 'x', 'file_name', array( 'Bert Example' ) ) ), 'another first name' );
proposal_store_same(
	null,
	$agrees(
		array(
			'fields'  => array(
				'title'   => 'x',
				'authors' => array( array( 'name' => 'Ada Example' ) ),
			),
			'origins' => array(
				'title'   => 'file_name',
				'authors' => 'lookup',
			),
		)
	),
	'what an answer gave does not vouch for it'
);

// What it may change.
$found = static fn( array $with = array() ) => array(
	'isbn:' . LOOKUP_ISBN => array(
		'state'        => 'found',
		'try_again_at' => null,
		'record'       => $with + array(
			'title'     => 'The Art of Examples',
			'subtitle'  => 'A Practical Guide',
			'authors'   => array( 'Ada Example' ),
			'published' => '2017-01-03',
			'language'  => 'en',
			'publisher' => 'Sample Press',
		),
	),
);
$named = array(
	'fields'     => array(
		'title'   => 'the art of examples',
		'authors' => array( array( 'name' => 'A Example' ) ),
		'isbn'    => array( LOOKUP_ISBN ),
	),
	'origins'    => array(
		'title'   => 'file_name',
		'authors' => 'file_name',
		'isbn'    => 'pdf_text',
	),
	'file_title' => 'the art of examples',
);
$filled = Free_Library_Source_Lookup_Rules::apply( $named, $found() );
proposal_store_same(
	array( 'The Art of Examples: A Practical Guide', array( array( 'name' => 'Ada Example' ) ), '2017-01-03', 'en', 'Sample Press', array( LOOKUP_ISBN ) ),
	array( $filled['fields']['title'], $filled['fields']['authors'], $filled['fields']['published'], $filled['fields']['language'], $filled['fields']['publisher'], $filled['fields']['isbn'] ),
	'file-name values are replaced and empty ones filled'
);
proposal_store_same( array( 'lookup', 'lookup', 'pdf_text' ), array( $filled['origins']['title'], $filled['origins']['publisher'], $filled['origins']['isbn'] ), 'the origin says so' );

$own = array(
	'fields'     => array(
		'title'     => 'The art of examples',
		'authors'   => array( array( 'name' => 'A. Example' ) ),
		'language'  => 'de',
		'publisher' => 'Own Press',
		'published' => '1999',
		'isbn'      => array( LOOKUP_ISBN ),
	),
	'origins'    => array_fill_keys( array( 'title', 'authors', 'language', 'publisher', 'published', 'isbn' ), 'epub' ),
	'file_title' => 'x',
);
proposal_store_same( $own, Free_Library_Source_Lookup_Rules::apply( $own, $found() ), 'what the file says is never replaced, the year included' );
$only_authors = array(
	'fields'     => array(
		'title' => 'Zettelkasten notes 2',
		'isbn'  => array( LOOKUP_ISBN ),
		'authors' => array( array( 'name' => 'Ada Example' ) ),
	),
	'origins'    => array(
		'title'   => 'file_name',
		'isbn'    => 'pdf_text',
		'authors' => 'pdf_info',
	),
	'file_title' => 'Zettelkasten notes 2',
);
proposal_store_same( 'Zettelkasten notes 2', Free_Library_Source_Lookup_Rules::apply( $only_authors, $found() )['fields']['title'], 'authors alone do not take the title a file name has' );
$only_authors['fields']['title'] = '9780306406157 ada example';
proposal_store_same( 'The Art of Examples: A Practical Guide', Free_Library_Source_Lookup_Rules::apply( $only_authors, $found() )['fields']['title'], 'a name of numbers and authors holds no title' );
$edited                           = $work( 'The Art of Examples', 'opf' );
$edited['fields']['contributors'] = array( array( 'name' => 'Example, Ada', 'role' => 'editor' ) );
$edited['fields']['isbn']         = array( LOOKUP_ISBN );
proposal_store_same( array(), Free_Library_Source_Lookup_Rules::apply( $edited, $found() )['fields']['authors'], 'an editor is not added again as an author' );
proposal_store_same( array( array( 'name' => 'Carl Other' ) ), Free_Library_Source_Lookup_Rules::apply( $edited, $found( array( 'authors' => array( 'Ada Example', 'Carl Other' ) ) ) )['fields']['authors'], 'the others an answer names are taken' );
proposal_store_same( array( array( 'name' => 'Anna Example' ) ), Free_Library_Source_Lookup_Rules::apply( $edited, $found( array( 'authors' => array( 'A. Example', 'Ada Example', 'Anna Example' ) ) ) )['fields']['authors'], 'somebody else of that family is not taken for the editor' );
$suffixed                           = $edited;
$suffixed['fields']['contributors'] = array( array( 'name' => 'Example, Ada, Jr.', 'role' => 'editor' ) );
proposal_store_same( array( array( 'name' => 'Ada Sample Jr.' ) ), Free_Library_Source_Lookup_Rules::apply( $suffixed, $found( array( 'authors' => array( 'Ada Example Jr.', 'Ada Sample Jr.' ) ) ) )['fields']['authors'], 'two people do not share a family name because both are a Jr.' );
$edited['fields']['contributors'][0]['name'] = 'Example, Ann';
proposal_store_same( array( array( 'name' => 'Anna Example' ) ), Free_Library_Source_Lookup_Rules::apply( $edited, $found( array( 'authors' => array( 'Ann Example', 'Anna Example' ) ) ) )['fields']['authors'], 'nor is somebody whose name only begins alike' );
$edited['fields']['contributors'][0]['name'] = 'Example, Ada';
$renamed                           = $work( 'Examples at work', 'opf' );
$renamed['fields']['contributors'] = $edited['fields']['contributors'];
proposal_store_same( 'authors', $agrees( $renamed ), 'the editors vouch for an answer, as they did when they passed for authors' );
proposal_store_same( $named, Free_Library_Source_Lookup_Rules::apply( $named, $found( array( 'title' => 'Another Book', 'subtitle' => '', 'authors' => array( 'Carl Other' ) ) ) ), 'another book changes nothing' );

// The client and doi.org.
$http   = new Lookup_HTTP();
$client = new Free_Library_Source_Lookup_Client( $http, new Free_Library_Book_Metadata_Service(), static function (): void {} );
$url    = 'https://doi.org/' . LOOKUP_DOI;
$http->answers[ $url ]                                = Lookup_HTTP::answer( 302, '', array( 'location' => 'https://api.example.test/w/1' ) );
$http->answers['https://api.example.test/w/1']        = Lookup_HTTP::answer( 200, lookup_csl() );
$answer = $client->lookup( 'doi', LOOKUP_DOI );
proposal_store_same(
	array(
		'title'     => 'A Study of Examples',
		'subtitle'  => '',
		'authors'   => array( 'Ada Example', 'The Sample Group' ),
		'published' => '2015-05-27',
		'language'  => 'en',
		'publisher' => 'Sample Press',
		'container' => 'Journal of Samples',
		'type'      => 'journal-article',
	),
	$answer['record'],
	'found: a plain record from CSL JSON'
);
proposal_store_same( array( 'GET', $url, 'application/vnd.citationstyles.csl+json', true, true, false ), array( $http->requests[0][0], $http->requests[0][1], $http->requests[0][2]['headers']['Accept'], $http->requests[0][2]['max_bytes'] > 0, $http->requests[0][2]['timeout'] > 0, isset( $http->requests[0][2]['body'] ) ), 'only the DOI is sent, with a size and a time limit' );

$doi = static function ( array $response ) use ( $http, $client, $url ): array {
	$http->requests        = array();
	$http->answers[ $url ] = $response;
	$answer                = $client->lookup( 'doi', LOOKUP_DOI );
	return array( $answer['state'], $answer['wait'], count( $http->requests ) );
};
proposal_store_same( array( 'not_found', 0, 1 ), $doi( Lookup_HTTP::answer( 404 ) ), 'not found' );
proposal_store_same( array( 'busy', 120, 1 ), $doi( Lookup_HTTP::answer( 429, '', array( 'retry-after' => '120' ) ) ), '429 with Retry-After' );
$busy = $doi( Lookup_HTTP::answer( 503, '', array( 'retry-after' => gmdate( 'D, d M Y H:i:s', time() + 600 ) . ' GMT' ) ) );
proposal_store_same( array( 'busy', true ), array( $busy[0], $busy[1] > 590 && $busy[1] <= 600 ), '503 with a date' );
proposal_store_same( array( 'busy', 60, 1 ), $doi( Lookup_HTTP::answer( 429 ) ), '429 without a time' );
proposal_store_same( array( 'busy', 999999, 1 ), $doi( Lookup_HTTP::answer( 429, '', array( 'retry-after' => '999999' ) ) ), 'a long pause is kept whole' );
proposal_store_same( array( 'busy', 30 * 86400, 1 ), $doi( Lookup_HTTP::answer( 429, '', array( 'retry-after' => '99999999' ) ) ), 'up to a month' );
foreach ( array(
	'not JSON'       => '<html>',
	'a list'         => '[1,2]',
	'text for data'  => '"A title"',
	'another DOI'    => lookup_csl( array( 'DOI' => '10.5555/other' ) ),
	'no DOI'         => '{"title":"x"}',
	'no title'       => lookup_csl( array( 'title' => array() ) ),
	'title no text'  => lookup_csl( array( 'title' => array( array( 'x' ) ) ) ),
) as $case => $body ) {
	proposal_store_same( array( 'failed', 0, 1 ), $doi( Lookup_HTTP::answer( 200, $body ) ), "malformed: {$case}" );
}
$odd = lookup_csl(
	array(
		'author'    => 'nobody',
		'issued'    => array( 'date-parts' => 'soon' ),
		'publisher' => array( 'x' ),
		'language'  => array(),
	)
);
$http->answers[ $url ] = Lookup_HTTP::answer( 200, $odd );
$record                = $client->lookup( 'doi', LOOKUP_DOI )['record'];
proposal_store_same( array( array(), '', '', '' ), array( $record['authors'], $record['published'], $record['publisher'], $record['language'] ), 'values of another shape are left out' );
proposal_store_same(
	array( 'failed', 0, 1 ),
	$doi(
		array(
			'state'  => 'failed',
			'reason' => 'too_large',
		)
	),
	'oversized'
);
proposal_store_same( array( 'failed', 0, 1 ), $doi( Lookup_HTTP::answer( 302, '', array( 'location' => 'http://api.example.test/w/1' ) ) ), 'a redirect away from HTTPS is not followed' );
proposal_store_same( array( 'failed', 0, 1 ), $doi( Lookup_HTTP::answer( 302 ) ), 'a redirect to nowhere' );
proposal_store_same( array( 'failed', 0, 6 ), $doi( Lookup_HTTP::answer( 302, '', array( 'location' => $url ) ) ), 'redirects end' );

// The client and the book service.
$isbn = static function ( array $response ) use ( $client ): array {
	$GLOBALS['lookup_books']    = array( 'openlibrary.org' => $response );
	$GLOBALS['lookup_requests'] = array();
	$answer                     = $client->lookup( 'isbn', LOOKUP_ISBN );
	return array( $answer['state'], $answer['wait'], count( $GLOBALS['lookup_requests'] ), $answer['record'] );
};
$got = $isbn( lookup_open_library( 'The Art of Examples', array( 'subtitle' => 'A Practical Guide' ) ) );
proposal_store_same( array( 'found', 0, 1, 'The Art of Examples', 'A Practical Guide', '2017-01-03', 'Sample Press', array( 'Ada Example' ) ), array( $got[0], $got[1], $got[2], $got[3]['title'], $got[3]['subtitle'], $got[3]['published'], $got[3]['publisher'], $got[3]['authors'] ), 'one request, the subtitle apart' );
proposal_store_same( 'Carlina-Library/9.9.9', $GLOBALS['lookup_requests'][0][1]['user-agent'] ?? '', 'the User-Agent names the software only' );
proposal_store_same( true, false !== strpos( $GLOBALS['lookup_requests'][0][0], 'openlibrary.org/api/books?bibkeys=ISBN:' . LOOKUP_ISBN ), 'no cover and nothing else is fetched' );
proposal_store_same( array( 'not_found', 0, 1, null ), $isbn( array( 'code' => 200, 'headers' => array(), 'body' => '{}' ) ), 'an unknown ISBN' );
proposal_store_same( array( 'busy', 90, 1, null ), $isbn( array( 'code' => 429, 'headers' => array( 'retry-after' => '90' ), 'body' => '' ) ), '429 with Retry-After is not asked twice' );
proposal_store_same( array( 'busy', 60, 1, null ), $isbn( array( 'code' => 503, 'headers' => array(), 'body' => '' ) ), 'nor 503 without one' );
proposal_store_same( 'failed', $isbn( array( 'code' => 200, 'headers' => array(), 'body' => '<html>' ) )[0], 'malformed' );
// The other service, where there is a key for it, is asked only about a book that the first does not know.
$GLOBALS['lookup_options'] = array( 'free_library_google_api_key' => 'k' );
foreach ( array(
	array( 200, '{}', 2 ),
	array( 500, '', 2 ),
	array( 503, '', 1 ),
	array( 200, '<html>', 1 ),
) as list( $code, $body, $count ) ) {
	$isbn( array( 'code' => $code, 'headers' => array(), 'body' => $body ) );
	$hosts = array_map( static fn( array $request ): string => (string) parse_url( $request[0], PHP_URL_HOST ), $GLOBALS['lookup_requests'] );
	proposal_store_same( array( $count, 200 === $code && '{}' === $body ), array( count( $hosts ), in_array( 'www.googleapis.com', $hosts, true ) ), "Google after {$code} {$body}" );
}
$GLOBALS['lookup_options'] = array();
proposal_store_same( 'failed', $isbn( array( 'code' => 200, 'headers' => array(), 'body' => '{"ISBN:' . LOOKUP_ISBN . '":"x"}' ) )[0], 'another shape' );
proposal_store_same( 'failed', $isbn( array( 'code' => 200, 'headers' => array(), 'body' => substr( lookup_open_library( 'x' )['body'], 0, 40 ) ) )[0], 'cut off at the size limit' );
foreach ( array(
	'January 2017'    => '2017-01',
	'Jan 5, 2017'     => '2017-01-05',
	'c1988'           => '1988',
	'2001-02'         => '2001-02',
	'31 February 2001' => '2001-02',
	'1990, 1995'      => '',
) as $written => $read ) {
	proposal_store_same( $read, $isbn( lookup_open_library( 'x', array( 'publish_date' => $written ) ) )[3]['published'], "the date {$written}" );
}

// The switch off: nothing at all is sent, and no job is started.
$run = new Lookup_World();
$run->file( 1, 'books/art of examples.pdf', array( 'isbn' => array( LOOKUP_ISBN ) ) );
$GLOBALS['lookup_books'] = array( 'openlibrary.org' => lookup_open_library( 'Art of Examples' ) );
$run->scan();
proposal_store_same( array( 0, array( 'source_matching' ), array() ), array( $run->requests(), $run->kinds, $run->answers() ), 'off by default: nothing is sent' );
$run->enqueue( Free_Library_Source_Enrichment_Job_Handler::build_command( LOOKUP_ONE, 1, $run->world->scan, 'run_' . str_repeat( 'a', 32 ) ) );
$run->drain();
proposal_store_same( 0, $run->requests(), 'a job left over from before sends nothing either' );
proposal_store_same( 'file_name', $run->payload()['origins']['title'], 'nothing changes' );

// On: asked once, filled, and both jobs end.
$run->switch_on();
$run->kinds = array();
$run->scan();
proposal_store_same( array( 'source_matching', 'source_enrichment', 'source_matching' ), $run->kinds, 'matching, lookups, matching, and no more' );
proposal_store_same( array( 1, array( 'isbn ' . LOOKUP_ISBN . ' found 1' ) ), array( $run->requests(), $run->answers() ), 'one request' );
proposal_store_same( array( 'Art of Examples', 'lookup', 'Ada Example', 'Sample Press' ), array( $run->payload()['fields']['title'], $run->payload()['origins']['title'], $run->payload()['fields']['authors'][0]['name'], $run->payload()['fields']['publisher'] ), 'the proposal is filled' );
$run->kinds = array();
$changes    = $run->world->changes();
$run->scan();
proposal_store_same( array( array( 'source_matching' ), 1, $changes ), array( $run->kinds, $run->requests(), $run->world->changes() ), 'a second scan sends and writes nothing' );

// A file that changes is grouped again from the kept answer.
$run->world->db->exec( "UPDATE wp_free_library_source_object_analyses SET needs_grouping = 1" );
$run->scan();
proposal_store_same( array( 1, 'lookup' ), array( $run->requests(), $run->payload()['origins']['title'] ), 'a regrouped folder keeps what was looked up' );

// Two sources with the same ISBN ask once.
$run = new Lookup_World();
$run->file( 1, 'books/art of examples.pdf', array( 'isbn' => array( LOOKUP_ISBN ) ) );
$run->world->file(
	2,
	'books/art of examples.epub',
	array(
		'source'   => 2,
		'metadata' => array(
			'isbn'    => array( LOOKUP_ISBN ),
			'origins' => array( 'isbn' => 'opf' ),
		),
	)
);
$second = $run->world->db->add_scan( 2, 'completed', 2 );
$run->switch_on( LOOKUP_ONE );
$run->switch_on( LOOKUP_TWO );
$GLOBALS['lookup_books'] = array( 'openlibrary.org' => lookup_open_library( 'Art of Examples' ) );
$run->scan();
$run->scan( $second, LOOKUP_TWO );
proposal_store_same( array( 1, 'lookup', 'lookup' ), array( $run->requests(), $run->payload( 1 )['origins']['title'], $run->payload( 2 )['origins']['title'] ), 'one answer serves both' );

// An answer another source got after this one was grouped reaches it at its next scan.
$run = new Lookup_World();
$run->file( 1, 'books/art of examples.pdf', array( 'isbn' => array( LOOKUP_ISBN ) ) );
$run->scan();
$run->switch_on();
proposal_store_same( true, $run->lookups->keep( array( 'isbn', LOOKUP_ISBN ), 'found', array( 'title' => 'Art of Examples', 'subtitle' => '', 'authors' => array( 'Ada Example' ) ), 'openlibrary', 1, (int) $run->now, null ), 'an answer is kept' );
$run->scan();
proposal_store_same( array( 0, 'lookup' ), array( $run->requests(), $run->payload()['origins']['title'] ), 'the kept answer is used without asking' );

// Another book: nothing changes, it is not asked again, and the jobs end.
$run = new Lookup_World();
$run->file(
	1,
	'books/notes.pdf',
	array(
		'title' => 'Field Notes',
		'isbn'  => array( LOOKUP_ISBN ),
	)
);
$run->switch_on();
$GLOBALS['lookup_books'] = array( 'openlibrary.org' => lookup_open_library( 'The Art of Examples' ) );
$run->scan();
$run->scan();
proposal_store_same( array( 1, 'Field Notes', false, false ), array( $run->requests(), $run->payload()['fields']['title'], isset( $run->payload()['fields']['publisher'] ), in_array( 'lookup', $run->payload()['origins'], true ) ), 'a wrong book is not believed' );
proposal_store_same( array( 'source_matching', 'source_enrichment', 'source_matching' ), $run->kinds, 'and starts nothing' );

// A DOI that is not known is followed by the ISBN; not found is not asked again.
$run = new Lookup_World();
$run->file(
	1,
	'books/art of examples.pdf',
	array(
		'doi'  => LOOKUP_DOI,
		'isbn' => array( LOOKUP_ISBN ),
	)
);
$run->switch_on();
$run->scan();
$run->scan();
proposal_store_same( array( array( 'doi ' . LOOKUP_DOI . ' not_found 1', 'isbn ' . LOOKUP_ISBN . ' not_found 1' ), 2 ), array( $run->answers(), $run->requests() ), 'each asked once' );
proposal_store_same( 'file_name', $run->payload()['origins']['title'], 'nothing changes' );

// 429: the job is put off as long as asked, and the service is left alone until then.
$run = new Lookup_World();
$run->file( 1, 'books/a.pdf', array( 'doi' => LOOKUP_DOI ) );
$run->file( 2, 'books/b.pdf', array( 'doi' => '10.5555/example.2' ) );
$run->switch_on();
$url                       = 'https://doi.org/' . LOOKUP_DOI;
$run->http->answers[ $url ] = Lookup_HTTP::answer( 429, '', array( 'retry-after' => '900' ) );
$started                    = $run->now;
$run->meanwhile             = static function () use ( $run, $url ): void {
	$run->http->answers[ $url ] = Lookup_HTTP::answer( 200, lookup_csl() );
	$run->meanwhile             = null;
};
$run->scan();
$retries = array_values( array_filter( $run->results, static fn( $result ) => 'retry' === $result['outcome'] ) );
proposal_store_same( array( 1, 900 ), array( count( $retries ), $retries[0]['retry_delay_seconds'] ), 'the job is put off by Retry-After' );
proposal_store_same( true, $run->now - $started >= 900, 'and waits' );
proposal_store_same( array( 'doi ' . LOOKUP_DOI . ' found 2', 'doi 10.5555/example.2 not_found 1' ), $run->answers(), 'then goes on' );

// The pause counts from the answer. One longer than a day is not slept through: a later scan asks again.
$run = new Lookup_World();
$run->file( 1, 'books/a.pdf', array( 'doi' => LOOKUP_DOI ) );
$run->switch_on();
$run->request_seconds       = 9.0;
$run->http->answers[ $url ] = Lookup_HTTP::answer( 429, '', array( 'retry-after' => '200000' ) );
$run->meanwhile             = static function () use ( $run ): void {
	$run->answered ??= $run->now;
	$run->http->answers = array();
};
$run->scan();
proposal_store_same( (int) $run->answered + 200000, $run->waits['doi'], 'from the answer on' );
proposal_store_same( array( 86400 ), array_values( array_filter( array_column( $run->results, 'retry_delay_seconds' ) ) ), 'a day at most' );
$run->now = $run->waits['doi'] - 1;
$run->scan();
proposal_store_same( 1, $run->requests(), 'not before the time' );
$run->now = $run->waits['doi'] + 1;
$run->scan();
proposal_store_same( 2, $run->requests(), 'and then again' );

// While one service is busy, a job does not ask it at all.
$run = new Lookup_World();
$run->file( 1, 'books/a.pdf', array( 'doi' => LOOKUP_DOI ) );
$run->switch_on();
$run->waits['doi'] = (int) $run->now + 300;
$run->scan();
proposal_store_same( array( 1, true ), array( $run->requests(), in_array( 300, array_column( $run->results, 'retry_delay_seconds' ), true ) ), 'asked only once the time has passed' );

// A service that stays busy: five tries in all, ever.
$run = new Lookup_World();
$run->file( 1, 'books/a.pdf', array( 'doi' => LOOKUP_DOI ) );
$run->switch_on();
$run->http->answers[ 'https://doi.org/' . LOOKUP_DOI ] = Lookup_HTTP::answer( 503 );
$run->scan();
$run->scan();
proposal_store_same( array( 5, array( 'doi ' . LOOKUP_DOI . ' failed 5' ) ), array( $run->requests(), $run->answers() ), 'it gives up and the jobs end' );

// A failure is tried again, later each time.
$run = new Lookup_World();
$run->file( 1, 'books/a.pdf', array( 'doi' => LOOKUP_DOI ) );
$run->switch_on();
$run->http->answers[ 'https://doi.org/' . LOOKUP_DOI ] = Lookup_HTTP::answer( 500 );
$run->scan();
$run->scan();
proposal_store_same( 1, $run->requests(), 'not again the same day' );
$run->now += 86400;
$run->scan();
$run->now += 86400;
$run->scan();
proposal_store_same( 2, $run->requests(), 'the next day once, then two days' );

// Requests to one service are a second apart, and a long list goes in slices.
$run = new Lookup_World();
$run->file( 1, 'books/a.pdf', array( 'doi' => LOOKUP_DOI ) );
$run->file( 2, 'books/b.pdf', array( 'doi' => '10.5555/example.2' ) );
$run->file( 3, 'books/c.pdf', array( 'doi' => '10.5555/example.3' ) );
$run->switch_on();
$run->scan();
proposal_store_same( array( 1.0, 1.0, 1.0 ), $run->slept, 'a second before each request, the first of a slice too' );
$run->queue              = array();
$run->kinds              = array();
$run->request_seconds    = 20.0;
$run->world->db->exec( 'DELETE FROM wp_free_library_source_lookups' );
$run->scan();
proposal_store_same( array( 'source_matching', 'source_enrichment', 'source_enrichment', 'source_enrichment', 'source_enrichment' ), $run->kinds, 'one slow request a slice, and an end' );
proposal_store_same( 6, $run->requests(), 'none is asked twice' );

// Works whose answers are there already take time too: they are gone through in slices, and asked for nothing.
$run->queue           = array();
$run->kinds           = array();
$run->request_seconds = 0.0;
$run->tick            = 20.0;
$run->enqueue( Free_Library_Source_Enrichment_Job_Handler::build_command( LOOKUP_ONE, 1, $run->world->scan, 'run_' . str_repeat( 'a', 32 ) ) );
$run->drain();
proposal_store_same( array_fill( 0, 4, 'source_enrichment' ), $run->kinds, 'one work a slice, and an end' );
proposal_store_same( 6, $run->requests(), 'without a request' );

// A slow first work with several identifiers does not stop its own slice from moving on.
$run = new Lookup_World();
$run->file(
	1,
	'books/a.pdf',
	array(
		'doi'  => LOOKUP_DOI,
		'isbn' => array( LOOKUP_ISBN, '9783161484100' ),
	)
);
$run->switch_on();
$run->request_seconds = 20.0;
$run->scan();
proposal_store_same( array( 3, 3 ), array( $run->requests(), count( $run->answers() ) ), 'all three are asked, once' );

// Turned off while a job runs: it stops asking.
$run = new Lookup_World();
$run->file( 1, 'books/a.pdf', array( 'doi' => LOOKUP_DOI ) );
$run->file( 2, 'books/b.pdf', array( 'doi' => '10.5555/example.2' ) );
$run->switch_on();
$run->meanwhile = static function () use ( $run ): void {
	$run->switch_on( LOOKUP_ONE, false );
};
$run->scan();
proposal_store_same( 1, $run->requests(), 'nothing is sent after the switch is off' );

// A person's edits win, an accepted work is not touched, and a work set aside is not looked up.
$run = new Lookup_World();
$run->file( 1, 'books/art of examples.pdf', array( 'isbn' => array( LOOKUP_ISBN ) ) );
$run->file( 2, 'books/accepted.pdf', array( 'isbn' => array( '9783161484100' ) ) );
$run->file( 3, 'books/aside.pdf', array( 'isbn' => array( '9780262035613' ) ) );
$run->scan();
$of              = static fn( int $file ): int => (int) $run->world->column( "SELECT proposal_id FROM wp_free_library_source_proposal_objects WHERE source_object_id = {$file}" )[0];
$edited          = $run->payload( $of( 1 ) );
$edited['edits'] = array( 'title' => 'My own title' );
$aside           = array_merge( $run->payload( $of( 3 ) ), array( 'ignored' => true ) );
foreach ( array(
	$of( 1 ) => $edited,
	$of( 3 ) => $aside,
) as $id => $payload ) {
	$run->world->db->exec( "UPDATE wp_free_library_source_proposals SET payload = '" . SQLite3::escapeString( json_encode( $payload ) ) . "' WHERE id = {$id}" );
}
$run->world->db->exec( "UPDATE wp_free_library_source_proposals SET proposal_state = 'accepted' WHERE id = " . $of( 2 ) );
$run->world->ignore( 'books/aside.pdf' );
$accepted = $run->payload( $of( 2 ) );
$run->switch_on();
$GLOBALS['lookup_books'] = array( 'openlibrary.org' => lookup_open_library( 'Art of Examples' ) );
$run->scan();
proposal_store_same( array( 'isbn ' . LOOKUP_ISBN . ' found 1' ), $run->answers(), 'only the open work is looked up' );
$after = $run->payload( $of( 1 ) );
proposal_store_same( array( array( 'title' => 'My own title' ), 'lookup' ), array( $after['edits'] ?? null, $after['origins']['title'] ), 'the edit stays over the looked-up value' );
proposal_store_same( $accepted, $run->payload( $of( 2 ) ), 'an accepted work is not touched' );

// Merging and splitting by hand takes the answers too.
$enriched = $run->lookups->enrich( 1, array( $named ) );
proposal_store_same( 'lookup', $enriched[0]['origins']['publisher'] ?? null, 'an arrangement is filled' );
$run->switch_on( LOOKUP_ONE, false );
proposal_store_same( array( $named ), $run->lookups->enrich( 1, array( $named ) ), 'not with the switch off' );

echo "PASS: source lookups\n";
