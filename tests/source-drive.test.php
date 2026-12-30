<?php
/**
 * A folder of Google Drive as a source (ADR-0229): the connection, the source made of it, its REST routes and command.
 */

require __DIR__ . '/fixtures/source-connector-bootstrap.php';
require __DIR__ . '/fixtures/source-connections-world.php';
require __DIR__ . '/fixtures/drive-in-memory.php';
define( 'CARLINA_LIBRARY_SECRETS_KEY', Free_Library_Source_Secret_Key::generate() );
defined( 'HOUR_IN_SECONDS' ) || define( 'HOUR_IN_SECONDS', 3600 );

/** The library's connection to Google. */
final class Free_Library_Google_Drive_API {
	/** @var string|null */
	public static $token = null;
	public static function instance(): self {
		return new self();
	}
	public function get_access_token(): ?string {
		return self::$token;
	}
	public static function own_folders(): array {
		return array( 'folder-of-the-uploads-0000' );
	}
}

$drive = new Drive_In_Memory();
$drive->add( 'root-of-the-drive', 'My Drive', 'nobody', null );
$drive->add( 'folder-of-the-books-00000', 'Books', 'root-of-the-drive', null );
$drive->add( 'folder-of-new-books-000000', 'New', 'folder-of-the-books-00000', null );
$drive->add( 'folder-of-the-music-00000', 'Music', 'root-of-the-drive', null );
$drive->add( 'folder-of-the-uploads-0000', 'Uploads', 'root-of-the-drive', null );
$drive->add( 'id-of-a-book-0000000000000', 'Emma.pdf', 'folder-of-the-books-00000', 'Emma' );

$connections = new Free_Library_Source_Connections( array( 'http' => $drive ) );
$registry    = new Source_Fake_Registry();
$scans       = new Source_Fake_Scan_Store();
$jobs        = new Source_Fake_Job_Store();
$links       = new Source_Fake_Reconciliation_Store();
$service = new Free_Library_Source_Service(
	array(
		'connections'          => $connections,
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
$drive_on = static function ( ?string $token ): void { Free_Library_Google_Drive_API::$token = $token; };

// Without the connection there is a sentence that says where it is made.
$refused = $call( 'POST', '/sources/connections', array( 'service' => 'gdrive' ) );
connector_same( array( 409, 'source_connection_drive_off' ), array( $refused[0], $refused[1]['code'] ), 'The library is not connected.' );
connector_assert( str_contains( $refused[1]['message'], 'Google account' ), 'The place in the settings is named.' );
connector_same( array(), $drive->asked, 'And Google is not asked.' );
$drive_on( 'a-token' );
$drive->faults = array( 'about' => $drive->error( 403, 'accessNotConfigured' ) );
connector_same( 'source_connection_drive_refused', $call( 'POST', '/sources/connections', array( 'service' => 'gdrive' ) )[1]['code'], 'Drive is switched off in the Google project.' );
$drive->faults = array( 'about' => $drive->error( 503, 'backendError' ) );
connector_same( 'source_connection_busy', $call( 'POST', '/sources/connections', array( 'service' => 'gdrive' ) )[1]['code'], 'Google is busy.' );
$drive->faults = array();
connector_same( array(), $GLOBALS['transients'], 'Nothing is kept of a refusal.' );

// The connection, its folders, and what cannot be chosen.
list( $status, $made ) = $call( 'POST', '/sources/connections', array( 'service' => 'gdrive' ) );
$id = $made['id'];
connector_same( array( 200, array( 'id' => $id, 'state' => 'connected', 'server' => 'drive.google.com', 'service' => 'gdrive', 'account' => 'reader@example.org' ) ), array( $status, $made ), 'Connected at once.' );
connector_same( $made, $call( 'GET', '/sources/connections/' . $id )[1], 'And it stays so.' );
$folders = $call( 'GET', "/sources/connections/{$id}/folders", array( 'folder' => '' ) )[1];
connector_same( array( 'reason' => 'whole_drive', 'label' => '' ), $folders['blocked'], 'The whole Drive cannot be chosen.' );
connector_same( array( 'Books', 'Music' ), array_column( $folders['folders'], 'name' ), 'The library’s own folder is not offered.' );
connector_same( 'source_whole_drive', $call( 'POST', '/sources', array( 'connection' => $id, 'label' => 'All' ) )[1]['code'], 'Nor be added.' );
connector_same( 'source_connection_folder_missing', $call( 'POST', '/sources', array( 'connection' => $id, 'folder' => 'Uploads', 'label' => 'x' ) )[1]['code'], 'Nor its own folder.' );
connector_same( 'source_connection_folder_missing', $call( 'POST', '/sources', array( 'connection' => $id, 'folder' => 'Books/Emma.pdf', 'label' => 'x' ) )[1]['code'], 'A file is no folder.' );

// The source.
list( $status, $entry ) = $call( 'POST', '/sources', array( 'connection' => $id, 'folder' => 'Books', 'label' => 'My books' ) );
$source = $entry['source_id'] ?? '';
connector_same(
	array( 200, 'gdrive', array( 'server' => 'drive.google.com', 'account' => 'reader@example.org', 'folder' => 'Books' ), true, 'ready', 'gdrive', true ),
	array( $status, $entry['kind'], $entry['place'], $entry['enabled'], $entry['answer'], $entry['service'], $entry['reachable'] ),
	'The source.'
);
$configuration = $registry->sources[ $source ]['configuration'];
ksort( $configuration );
connector_same( array( 'account' => 'reader@example.org', 'folder' => 'Books', 'root' => 'root-of-the-drive' ), $configuration, 'Its configuration.' );
connector_assert( ! isset( $registry->credentials[ $source ] ), 'It has no credential.' );
connector_same( 'expired', $call( 'GET', '/sources/connections/' . $id )[1]['state'], 'The connection is used up.' );

// A folder belongs to one source.
$id      = $call( 'POST', '/sources/connections', array( 'service' => 'gdrive' ) )[1]['id'];
$folders = $call( 'GET', "/sources/connections/{$id}/folders", array( 'folder' => '' ) )[1]['folders'];
connector_same( array( array( 'reason' => 'is_source', 'label' => 'My books' ), null ), array_column( $folders, 'blocked' ), 'It is said which folder is taken.' );
connector_same( 'source_overlap', $call( 'POST', '/sources', array( 'connection' => $id, 'folder' => 'Books/New', 'label' => 'New' ) )[1]['code'], 'And one inside it is refused.' );
connector_same( 'source_unsupported_type', $call( 'POST', "/sources/{$source}/reconnect", array( 'connection' => $id ) )[1]['code'], 'Drive is connected again in the settings, not here.' );
$drive_on( null );
connector_same( 'source_connection_drive_off', $call( 'GET', "/sources/connections/{$id}/folders", array( 'folder' => '' ) )[1]['code'], 'The connection to Google ended meanwhile.' );
$drive_on( 'a-token' );
connector_same( 200, $call( 'DELETE', '/sources/connections/' . $id )[0], 'Given up.' );
connector_same( 'expired', $call( 'GET', '/sources/connections/' . $id )[1]['state'], 'And gone.' );

// The command line.
$cli = new Free_Library_Sources_CLI( null, $registry, $scans, $jobs, null, null, null, new Source_Fake_Analysis_Store(), new Source_Fake_Lock(), new Source_Fake_Proposal_Store(), $links, $connections );
$cli->add_drive( array(), array( 'label' => 'x' ) );
connector_assert( str_starts_with( WP_CLI::$errors[0] ?? '', 'Usage:' ), 'A folder has to be named.' );
$cli->add_drive( array(), array( 'folder' => 'Music', 'label' => 'Music' ) );
$added = WP_CLI::$lines[0] ?? '';
connector_same( 'Music', $registry->sources[ $added ]['configuration']['folder'] ?? null, 'Added.' );
$cli->add_drive( array(), array( 'folder' => 'Music', 'label' => 'Again' ) );
connector_assert( str_contains( WP_CLI::$errors[1] ?? '', 'overlaps' ), 'Once.' );
$cli->list( array(), array() );
connector_same( array( 'gdrive', 'gdrive' ), array_column( json_decode( WP_CLI::$lines[1], true )['sources'], 'source_type' ), 'list shows them.' );

connector_assert( ! str_contains( json_encode( array( $answers, WP_CLI::$lines, WP_CLI::$errors, $GLOBALS['transients'] ) ), 'a-token' ), 'The token is said nowhere.' );
echo "Drive source contract passed.\n";
