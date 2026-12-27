<?php
/**
 * Check runs on a real WordPress and MariaDB. Run by run-source-checks-rehearsal.sh.
 *
 * Without arguments it is the rehearsal; with `install` it sets the site up, in a
 * process of its own because WordPress loads no plugins while it installs; with
 * `claim` or `submit` it is one of the processes that race, which waits for the
 * given moment and prints its answer.
 *
 * @package FreeLibrary
 */

$_SERVER['HTTP_HOST']       = 'checks-rehearsal.invalid';
$_SERVER['REQUEST_URI']     = '/';
$_SERVER['SERVER_PROTOCOL'] = 'HTTP/1.1';
$installing = 'install' === ( $argv[1] ?? '' );
if ( $installing ) {
	define( 'WP_INSTALLING', true );
} elseif ( ! isset( $argv[1] ) ) {
	passthru( PHP_BINARY . ' ' . escapeshellarg( __FILE__ ) . ' install', $installed );
	if ( 0 !== $installed ) {
		exit( 1 );
	}
}
require '/var/www/html/wp-load.php';

/** Stop with one message when a condition does not hold. */
function checks_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

/** Dispatch a request to the registered routes and give the status and data. */
function checks_call( string $method, string $route, array $params = array() ): array {
	$request = new WP_REST_Request( $method, '/free-library/v1' . $route );
	if ( 'GET' === $method ) {
		$request->set_query_params( $params );
	} else {
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body( (string) wp_json_encode( (object) $params ) );
	}
	$response = rest_do_request( $request );
	return array( $response->get_status(), $response->get_data() );
}

/** A request that has to succeed. */
function checks_ok( string $method, string $route, array $params = array() ): array {
	list( $status, $data ) = checks_call( $method, $route, $params );
	checks_assert( 200 === $status, "{$method} {$route}: {$status} " . wp_json_encode( $data ) );
	return $data;
}

if ( $installing ) {
	require_once ABSPATH . 'wp-admin/includes/upgrade.php';
	require_once ABSPATH . 'wp-admin/includes/plugin.php';
	wp_install( 'Check runs rehearsal', 'rehearsal_admin', 'admin@example.invalid', false, '', wp_generate_password( 32 ) );
	checks_assert( null === activate_plugin( 'free-library/free-library.php' ), 'the plugin is activated' );
	exit;
}

if ( isset( $argv[1] ) ) {
	list( , $step, $start, $payload ) = $argv;
	$payload = json_decode( $payload, true );
	wp_set_current_user( 1 );
	do_action( 'rest_api_init' );
	touch( "{$start}/ready-" . getmypid() );
	for ( $waited = 0; ! is_file( "{$start}/go" ); $waited += 5 ) {
		checks_assert( $waited < 60000, 'the others are ready within a minute' );
		usleep( 5000 );
		clearstatcache();
	}
	echo wp_json_encode( checks_call( 'POST', "/source-checks/{$payload['run']}/{$step}", $payload['body'] ) );
	exit;
}

/** Run the same step in several processes at once. */
function checks_race( string $step, array $payloads ): array {
	// Everybody loads WordPress first, and nobody begins before the last is ready.
	$start = sys_get_temp_dir() . '/checks-race-' . bin2hex( random_bytes( 6 ) );
	checks_assert( mkdir( $start, 0700 ), 'a place to meet' );
	$processes = array();
	foreach ( $payloads as $payload ) {
		$process = proc_open( array( PHP_BINARY, __FILE__, $step, $start, wp_json_encode( $payload ) ), array( 1 => array( 'pipe', 'w' ) ), $pipes );
		checks_assert( is_resource( $process ), 'a process starts' );
		$processes[] = array( $process, $pipes[1] );
	}
	for ( $waited = 0; count( (array) glob( "{$start}/ready-*" ) ) < count( $processes ); $waited += 5 ) {
		checks_assert( $waited < 60000, 'every process is ready within a minute' );
		usleep( 5000 );
	}
	touch( "{$start}/go" );
	$answers = array();
	foreach ( $processes as list( $process, $pipe ) ) {
		$answers[] = json_decode( (string) stream_get_contents( $pipe ), true );
		checks_assert( 0 === proc_close( $process ), 'a process ends well' );
	}
	array_map( 'unlink', (array) glob( "{$start}/*" ) );
	rmdir( $start );
	return $answers;
}

/** A small EPUB whose first pages name it. */
function checks_epub( string $path, string $title, int $number ): void {
	$zip = new ZipArchive();
	checks_assert( true === $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ), 'an EPUB is made' );
	$zip->addFromString( 'mimetype', 'application/epub+zip' );
	$zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE );
	$zip->addFromString( 'META-INF/container.xml', '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="book.opf" media-type="application/oebps-package+xml"/></rootfiles></container>' );
	$zip->addFromString( 'book.opf', '<?xml version="1.0"?><package xmlns="http://www.idpf.org/2007/opf" version="3.0" unique-identifier="id"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:identifier id="id">urn:uuid:' . $number . '</dc:identifier><dc:title>' . $title . '</dc:title><dc:creator>Ada Rehearsal</dc:creator><dc:language>en</dc:language></metadata><manifest><item id="a" href="a.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="a"/></spine></package>' );
	$zip->addFromString( 'a.xhtml', '<?xml version="1.0"?><html xmlns="http://www.w3.org/1999/xhtml"><head><title>x</title></head><body><h1>' . $title . '</h1><p>By Ada Rehearsal, printed for rehearsal number ' . $number . '.</p><p>Copyright © 2011 Invented Press</p></body></html>' );
	checks_assert( $zip->close(), 'the EPUB is written' );
}

wp_set_current_user( 1 );
do_action( 'rest_api_init' );
global $wpdb;
$runs  = "{$wpdb->prefix}free_library_check_runs";
$works = "{$wpdb->prefix}free_library_check_works";
checks_assert( $runs === $wpdb->get_var( "SHOW TABLES LIKE '{$runs}'" ) && $works === $wpdb->get_var( "SHOW TABLES LIKE '{$works}'" ), 'activation makes the two tables' );

// A real scan of real files.
list( $status, $data ) = checks_call( 'POST', '/sources/setup', array( 'confirm' => true ) );
if ( 200 !== $status ) {
	fwrite( STDERR, wp_json_encode( Free_Library_Source_Boundary_Migration::preflight() ) . "\n" . $wpdb->last_error . "\n" );
}
checks_assert( 200 === $status, "setup: " . wp_json_encode( $data ) );
for ( $i = 1; $i <= 30; $i++ ) {
	checks_epub( "/srv/books/book{$i}.epub", "Rehearsal Story {$i}", $i );
}
$source = checks_ok( 'POST', '/sources', array( 'alias' => 'books', 'label' => 'Books' ) )['source_id'];
checks_ok( 'POST', "/sources/{$source}/scan" );
for ( $turn = 0; $turn < 300; ++$turn ) {
	do_action( 'free_library_run_durable_jobs' );
	$list = checks_ok( 'GET', '/source-proposals', array( 'per_page' => 100 ) );
	if ( 30 === $list['total'] && 'idle' === checks_ok( 'GET', '/sources' )['sources'][0]['activity']['state'] ) {
		break;
	}
	usleep( 200000 );
}
checks_assert( 30 === $list['total'], "the scan proposes 30 works, not {$list['total']}" );
checks_assert( ! str_contains( wp_json_encode( $list ), 'Invented Press' ), 'the excerpt is not in the list' );
checks_assert( ! str_contains( implode( '', $wpdb->get_col( "SELECT payload FROM {$wpdb->prefix}free_library_source_proposals" ) ), 'Invented Press' ), 'nor in a proposal' );

// An existing site before and after the upgrade.
$wpdb->query( "DROP TABLE {$works}, {$runs}" );
list( $status, $data ) = checks_call( 'POST', '/source-checks' );
checks_assert( 503 === $status && 'source_checks_not_ready' === $data['code'], 'without the tables the tools say so' );
checks_assert( 30 === checks_ok( 'GET', '/source-proposals', array( 'filter' => 'all_open' ) )['total'], 'and the list works' );
checks_assert( 0 === checks_ok( 'GET', '/source-proposals', array( 'filter' => 'by_agent' ) )['total'], 'with an empty filter of checks' );
update_option( 'free_library_version', '1.7.0' );
delete_option( 'free_library_upgrade_retry_after' );
Free_Library::instance()->upgrade_now();
checks_assert( $works === $wpdb->get_var( "SHOW TABLES LIKE '{$works}'" ), 'the upgrade makes them' );
checks_assert( FREE_LIBRARY_VERSION === get_option( 'free_library_version' ), 'and finishes' );

// Two claims at once never get the same work.
$started = checks_ok( 'POST', '/source-checks', array( 'size' => 1 ) );
checks_assert( 30 === $started['total'], 'every work is taken' );
checks_assert( str_contains( $started['works'][0]['pages'], 'Invented Press' ), 'the excerpt of the file is in the packet' );
$run = $started['run'];
checks_ok( 'POST', "/source-checks/{$run}/release", array( 'token' => $started['token'] ) );
$claims = checks_race( 'claim', array_fill( 0, 4, array( 'run' => $run, 'body' => array( 'size' => 10 ) ) ) );
$handed = array();
foreach ( $claims as list( $status, $data ) ) {
	checks_assert( 200 === $status, 'a claim answers: ' . wp_json_encode( $data ) );
	array_push( $handed, ...array_column( $data['works'], 'id' ) );
}
checks_assert( 30 === count( $handed ) && 30 === count( array_unique( $handed ) ), 'thirty works, each handed out once' );
$packets = array_values( array_filter( array_column( $claims, 1 ), static fn( array $data ): bool => ! empty( $data['works'] ) ) );

// One submit sent twice at once is applied once.
$answers = static fn( array $packet, array $set ): array => array(
	'token'   => $packet['token'],
	'next'    => false,
	'answers' => array_map( static fn( array $work ): array => array( 'id' => $work['id'], 'set' => $set, 'why' => 'title page' ), $packet['works'] ),
);
$revisions = static fn(): int => (int) $wpdb->get_var( "SELECT SUM(revision) FROM {$wpdb->prefix}free_library_source_proposals" );
$before    = $revisions();
$twice     = checks_race( 'submit', array_fill( 0, 2, array( 'run' => $run, 'body' => $answers( $packets[0], array( 'series' => 'Lanterns', 'publisher' => 'Invented Press' ) ) ) ) );
checks_assert( 200 === $twice[0][0] && $twice[0][1] === $twice[1][1] && 10 === $twice[0][1]['changed'], 'both answers are the same: ' . wp_json_encode( $twice ) );
checks_assert( $revisions() === $before + 10, 'and each work is edited once' );

// A person's correction between claim and submit survives, also through undo.
$mine = $packets[1]['works'][0]['id'];
$row  = array_column( checks_ok( 'GET', '/source-proposals', array( 'per_page' => 100 ) )['rows'], null, 'id' )[ $mine ];
checks_ok( 'POST', "/source-proposals/{$mine}", array( 'revision' => $row['revision'], 'edits' => array( 'series' => 'By hand' ) ) );
$sent = checks_ok( 'POST', "/source-checks/{$run}/submit", $answers( $packets[1], array( 'series' => 'Lanterns' ) ) );
checks_assert( 9 === $sent['changed'] && 1 === $sent['left_as_edited'], 'the person wins: ' . wp_json_encode( $sent ) );

// A late submit is accepted while nobody else holds the works, and refused after.
$wpdb->query( "UPDATE {$works} SET out_until = '2000-01-01 00:00:00' WHERE state = 'out'" );
$late = checks_ok( 'POST', "/source-checks/{$run}/claim", array( 'size' => 10 ) );
list( $status, $data ) = checks_call( 'POST', "/source-checks/{$run}/submit", $answers( $packets[2], array( 'series' => 'Late' ) ) );
checks_assert( 409 === $status && 'source_stale_token' === $data['code'], 'handed out again, the old token is refused' );
checks_ok( 'POST', "/source-checks/{$run}/release", array( 'token' => $late['token'] ) );
$late = checks_ok( 'POST', "/source-checks/{$run}/claim", array( 'size' => 10 ) );
$wpdb->query( "UPDATE {$works} SET out_until = '2000-01-01 00:00:00' WHERE state = 'out'" );
$done = checks_ok( 'POST', "/source-checks/{$run}/submit", $answers( $late, array( 'series' => 'Late' ) ) );
checks_assert( 10 === $done['changed'] && 0 === $done['remaining'], 'late and not handed out is accepted' );
checks_assert( 'done' === checks_ok( 'GET', "/source-checks/{$run}" )['state'], 'the run is done' );
checks_assert( array( $run ) === array_column( checks_ok( 'GET', '/source-checks', array( 'source' => $source ) )['runs'], 'run' ), 'a run over every source is listed with each source' );
checks_assert( array() === checks_ok( 'GET', '/source-checks', array( 'source' => '30000000-0000-4000-8000-000000000000' ) )['runs'], 'and with no other' );
checks_assert( 29 === checks_ok( 'GET', '/source-proposals', array( 'filter' => 'by_agent' ) )['total'], 'the filter shows the corrected works, and not the one only a person corrected' );

// Undo takes back what still stands.
$row = array_column( checks_ok( 'GET', '/source-proposals', array( 'per_page' => 100 ) )['rows'], null, 'id' )[ $late['works'][0]['id'] ];
checks_ok( 'POST', "/source-proposals/{$row['id']}", array( 'revision' => $row['revision'], 'edits' => array( 'series' => 'Kept' ) ) );
$undone = checks_ok( 'POST', "/source-checks/{$run}/undo" );
checks_assert( false === $undone['more'] && 1 === $undone['left_as_edited'] && 28 === $undone['undone'], 'undo: ' . wp_json_encode( $undone ) );
$series = array_count_values( array_map( 'strval', array_column( checks_ok( 'GET', '/source-proposals', array( 'per_page' => 100 ) )['rows'], 'series' ) ) );
checks_assert( array( 'By hand' => 1, 'Kept' => 1 ) === array( 'By hand' => $series['By hand'] ?? 0, 'Kept' => $series['Kept'] ?? 0 ) && 28 === ( $series[''] ?? 0 ), 'what people typed stays: ' . wp_json_encode( $series ) );

// Two thousand works start in one request and go in packets.
$table = "{$wpdb->prefix}free_library_source_proposals";
$model = $wpdb->get_row( "SELECT * FROM {$table} ORDER BY id LIMIT 1", ARRAY_A );
unset( $model['id'] );
for ( $i = 1; $i <= 1970; $i++ ) {
	checks_assert( 1 === $wpdb->insert( $table, array_merge( $model, array( 'proposal_uuid' => sprintf( '20000000-0000-4000-8000-%012d', $i ) ) ) ), 'a work is added: ' . $wpdb->last_error );
}
$clock = microtime( true );
$many  = checks_ok( 'POST', '/source-checks', array( 'again' => true, 'filter' => 'all_open', 'size' => 20 ) );
$took  = microtime( true ) - $clock;
checks_assert( 2000 === $many['total'] && 20 === count( $many['works'] ), "two thousand works, {$many['total']} taken" );
$next = checks_ok( 'POST', "/source-checks/{$many['run']}/submit", array( 'token' => $many['token'], 'size' => 20, 'answers' => array_map( static fn( array $work ): array => array( 'id' => $work['id'], 'set' => array( 'series' => 'Many' ) ), $many['works'] ) ) );
checks_assert( 1980 === $next['remaining'] && 20 === count( $next['next']['works'] ), 'the next packet follows' );
printf( "2,000 works started in %.2f s.\n", $took );

// Removing the source takes its works and runs with it.
checks_ok( 'DELETE', "/sources/{$source}", array( 'stay' => 0 ) );
for ( $turn = 0; $turn < 600; ++$turn ) {
	do_action( 'free_library_run_durable_jobs' );
	if ( ! checks_ok( 'GET', '/sources' )['sources'] ) {
		break;
	}
	usleep( 100000 );
}
checks_assert( 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$works}" ), 'no works are left: ' . $wpdb->get_var( "SELECT COUNT(*) FROM {$works}" ) );
echo "Two claims, a double submit, a person's edit, a late submit, undo, removal: ok.\n";
