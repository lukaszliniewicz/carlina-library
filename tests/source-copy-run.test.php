<?php
/**
 * Copying a whole source: the job, what the screens are told and the route
 * that copies one file (ADR-0198).
 *
 * @package FreeLibraryTests
 */

// phpcs:disable Squiz.Commenting, Generic.Commenting, Universal.Files, Generic.Files -- Standalone contract test.

require_once __DIR__ . '/fixtures/source-copy-world.php';

class WP_REST_Controller {}
final class WP_REST_Server {
	const READABLE  = 'GET';
	const CREATABLE = 'POST';
}
final class WP_REST_Response {
	public array $headers = array();
	public function __construct( public mixed $data = null, public int $status = 200 ) {}
	public function header( string $name, string $value ): void {
		$this->headers[ $name ] = $value;
	}
}
final class Free_Library_REST_API {
	public static function instance(): self {
		return new self();
	}
	public function get_namespace(): string {
		return 'free-library/v1';
	}
}
function register_rest_route( string $namespace, string $route, array $definitions ): void {
	$GLOBALS['copy_routes'][ $route ] = $definitions;
}
function add_filter(): void {}
function is_user_logged_in(): bool {
	return 0 !== $GLOBALS['copy_user'];
}
function get_current_user_id(): int {
	return $GLOBALS['copy_user'];
}
function free_library_assert_item_library_writable( int $item ): bool|WP_Error {
	return $GLOBALS['copy_writable'] ? true : new WP_Error( 'library_read_only', 'read only', array( 'status' => 409 ) );
}
function free_library_get_item_for_permissions( $item ) { return (object) array( 'id' => $item ); }
/** Nobody is limited here (ADR-0220). */
final class Free_Library_Policy_Service {
	public static function conceals_item( $item, int $user = 0 ): bool { unset( $item, $user ); return false; }
}
function free_library_user_can_edit_item( int $item ): bool {
	return Copy_World::ACTOR === $GLOBALS['copy_user'];
}
$includes = dirname( __DIR__ ) . '/free-library/includes/';
require_once $includes . 'core/class-free-library-source-copy-job-handler.php';
require_once $includes . 'rest-api/class-free-library-rest-source-links-controller.php';

/** The durable jobs, as far as these rules use them. */
final class Copy_Jobs {
	/** @var list<array<string,mixed>> */
	public array $queued = array();
	public bool $down    = false;

	public function enqueue( array $command ): array {
		if ( $this->down ) {
			return array( 'state' => 'unavailable' );
		}
		$this->queued[] = $command;
		return array(
			'state'       => 'ok',
			'reason_code' => 'accepted',
		);
	}

	/** Called while the jobs are asked for. */
	public ?Closure $meanwhile = null;

	public function earliest_pending( array $request ): array {
		if ( null !== $this->meanwhile ) {
			( $this->meanwhile )();
		}
		copy_check( array( 'source_copy' ) === $request['kinds'], 'only copy jobs are asked for' );
		return $this->down ? array( 'state' => 'unavailable' ) : array(
			'state'        => 'ok',
			'available_at' => $this->queued ? '2026-01-01 00:00:00' : null,
		);
	}
}

/** One source with its files, its runs, the job and the rules over them. */
final class Copy_Run {
	public Copy_World $w;
	public Copy_Jobs $jobs;
	public Free_Library_Source_Copy_Runs $runs;
	public Free_Library_Source_Copying $copying;
	public bool $answers = true;
	public int $woken    = 0;
	public array $result = array();

	public function __construct( int $files = 3 ) {
		$this->w = new Copy_World();
		$this->w->source();
		for ( $file = 1; $file <= $files; $file++ ) {
			$this->w->file( $file );
		}
		$this->jobs    = new Copy_Jobs();
		$this->runs    = new Free_Library_Source_Copy_Runs();
		$this->copying = new Free_Library_Source_Copying(
			array(
				'store'      => $this->w->store,
				'runs'       => $this->runs,
				'job_store'  => $this->jobs,
				'file_store' => $this->w->files_kept,
				'copier'     => $this->w->copier(),
				'wake'       => function (): void {
					++$this->woken;
				},
			)
		);
	}

	public function handler(): Free_Library_Source_Copy_Job_Handler {
		return new Free_Library_Source_Copy_Job_Handler(
			$this->w,
			array(
				'store'   => $this->w->store,
				'runs'    => $this->runs,
				'copier'  => $this->w->copier(),
				'links'   => $this->w->links,
				'answers' => fn() => $this->answers,
				'lock'    => static fn() => static function (): void {},
			),
			fn( array $command ) => $this->jobs->enqueue( $command ),
			fn() => $this->w->now,
			static fn() => 1,
			1000000000
		);
	}

	/** Run the oldest job there is, as the runner does. */
	public function slice(): string {
		$command      = array_shift( $this->jobs->queued );
		$this->result = $this->handler()->handle( array( 'command' => $command ) );
		if ( 'retry' === $this->result['outcome'] ) {
			array_unshift( $this->jobs->queued, $command );
		}
		return $this->result['outcome'];
	}

	public function run_all(): void {
		for ( $slice = 0; $this->jobs->queued && $slice < 30; $slice++ ) {
			$this->slice();
		}
	}

	public function overview(): ?array {
		return $this->copying->overview( Copy_World::SOURCE );
	}

	public function field(): mixed {
		return $this->copying->field( Copy_World::SOURCE );
	}
}

// Before any run, nothing is on record and the field costs no query.
$r     = new Copy_Run();
$reads = $r->w->db->fail;
$r->w->db->fail = 'SELECT';
copy_check( null === $r->field() && 'SELECT' === $r->w->db->fail, 'a source without a run costs no query' );
$r->w->db->fail = $reads;
$size           = strlen( file_get_contents( $r->w->path( 1 ) ) ) * 3;
copy_check( array( 'idle', null, 3, $size, 0, 0, 0, 0, 'server', null, array() ) === array_values( $r->overview() ), 'what there is to copy' );
copy_check( array( 'state', 'reason', 'files', 'bytes', 'unsized', 'copied', 'left_out', 'waiting', 'to', 'free', 'failed' ) === array_keys( $r->overview() ), 'under these names' );

// A run from start to end.
copy_check( 'ok' === $r->copying->start( Copy_World::SOURCE, 7 ) && 1 === count( $r->jobs->queued ) && 1 === $r->woken, 'starting queues a job' );
copy_check( 'source_copy' === $r->jobs->queued[0]['kind'] && null === $r->jobs->queued[0]['source_id'], 'bound to no source' );
copy_check( 'ok' === $r->copying->start( Copy_World::SOURCE, 7 ) && 1 === count( $r->jobs->queued ), 'and does nothing new while a run goes on' );
copy_check( array( 'state' => 'copying', 'files' => 3, 'reason' => null ) === $r->field() && 'copying' === $r->overview()['state'], 'the source says it is copying' );
copy_check( 'complete' === $r->slice() && array() === $r->jobs->queued, 'one slice copies small files and ends' );
copy_check( 3 === count( $r->w->files_kept->kept ) && null === $r->field(), 'all copied: nothing to say' );
copy_check( 'idle' === $r->overview()['state'] && 3 === $r->overview()['copied'] && 0 === $r->overview()['files'], 'idle, with what was done' );
copy_check( 'ok' === $r->copying->start( Copy_World::SOURCE, 7 ) && array() === $r->jobs->queued && null === $r->field(), 'nothing to copy starts no run' );

// Slices: the time of one slice is up.
$r                  = new Copy_Run( 2 );
$r->w->files->piece = 10;
$r->copying->start( Copy_World::SOURCE, 7 );
$r->w->files->gives = 60;
copy_check( 'complete' === $r->slice() && 1 === count( $r->jobs->queued ) && 1 === count( $r->w->partials() ), 'a file that is not done is gone on with in the next slice' );
$r->w->files->gives = -1;
$r->run_all();
copy_check( 2 === count( $r->w->files_kept->kept ) && null === $r->field(), 'and finished' );

// A file that fails is noted and passed over; the run ends and says so; a new run tries it again.
$r = new Copy_Run();
unlink( $r->w->path( 2 ) );
$r->w->file( 4, array( 'state' => 'held' ) );
$r->copying->start( Copy_World::SOURCE, 7 );
$r->run_all();
copy_check( 2 === count( $r->w->files_kept->kept ) && array( 'copy_failed' ) === $r->w->events( 2 ), 'the others are copied' );
copy_check( array( 'state' => 'stopped', 'files' => 1, 'reason' => null ) === $r->field(), 'stopped with one left' );
$overview = $r->overview();
copy_check( 'stopped' === $overview['state'] && null === $overview['reason'] && 1 === $overview['waiting'] && array( array( 'reason' => Free_Library_Copy_Into_Library::sentence( 'missing' ), 'files' => 1 ) ) === $overview['failed'], 'with why' );
$r->w->write( 2, '%PDF-1.7 file 2 ' . str_repeat( 'x', 100 ) );
$GLOBALS['copy_transients'] = array();
$r->copying->start( Copy_World::SOURCE, 7 );
copy_check( array() === $r->overview()['failed'], 'a new run starts with no failures' );
$r->run_all();
copy_check( 3 === count( $r->w->files_kept->kept ) && null === $r->field(), 'and copies what had failed; a held file waits and does not keep the run open' );

// A run that was stopped and started again while it copied blames no file: the new one tries it itself.
$r = new Copy_Run( 1 );
$r->copying->start( Copy_World::SOURCE, 7 );
unlink( $r->w->path( 1 ) );
$r->w->files->meanwhile = static function () use ( $r ): void {
	$r->copying->stop( Copy_World::SOURCE );
	$r->copying->start( Copy_World::SOURCE, 7 );
	$r->w->write( 1, '%PDF-1.7 file 1 ' . str_repeat( 'x', 100 ) );
};
$r->run_all();
copy_check( array() === $r->overview()['failed'] && 1 === count( $r->w->files_kept->kept ), 'the failure of a run that was replaced is not noted' );

// Stop.
$r = new Copy_Run();
$r->copying->start( Copy_World::SOURCE, 7 );
$r->copying->stop( Copy_World::SOURCE );
copy_check( array( 'state' => 'stopped', 'files' => 3, 'reason' => null ) === $r->field(), 'stopped by a person' );
$r->run_all();
copy_check( array() === $r->w->files_kept->kept && 'complete' === $r->result['outcome'], 'the job does nothing more' );
$r->copying->start( Copy_World::SOURCE, 7 );
$r->run_all();
copy_check( 3 === count( $r->w->files_kept->kept ), 'and can be started again' );

// Once every file has been copied one by one, a stopped run has nothing to say.
$r = new Copy_Run( 1 );
$r->copying->start( Copy_World::SOURCE, 7 );
$r->copying->stop( Copy_World::SOURCE );
$r->w->copier()->copy( 1, 7, 2000.0 );
copy_check( null === $r->field() && 'idle' === $r->overview()['state'], 'nothing is left of a stopped run' );

// No room ends the run, before it starts or under way.
$r          = new Copy_Run();
$r->w->free = Free_Library_Copy_Into_Library::MARGIN + 10;
copy_check( 'no_space' === $r->copying->start( Copy_World::SOURCE, 7 ) && array() === $r->jobs->queued && null === $r->field(), 'what does not fit is refused' );
$r->w->files_kept->to = 'google_drive';
copy_check( null === $r->overview()['free'] && 'google_drive' === $r->overview()['to'], 'no free space is told for Drive' );
$r->w->files_kept->to = 'server';
$r->w->free           = null;
copy_check( 'ok' === $r->copying->start( Copy_World::SOURCE, 7 ), 'unknown room is no obstacle' );
$r->w->free = 100;
$r->slice();
copy_check( array() === $r->jobs->queued && array( 'state' => 'stopped', 'files' => 3, 'reason' => Free_Library_Copy_Into_Library::sentence( 'no_space' ) ) === $r->field(), 'the disk filling ends the run' );
copy_check( array() === $r->w->events( 1 ) && 100 === $r->overview()['free'], 'without blaming a file' );

// A source that does not answer is tried again, five times.
$r                  = new Copy_Run( 2 );
$r->w->files->gives = 0;
$r->answers         = false;
$r->copying->start( Copy_World::SOURCE, 7 );
for ( $try = 1; $try < 5; $try++ ) {
	copy_check( 'retry' === $r->slice() && $r->result['retry_delay_seconds'] >= 60 && 'copying' === $r->field()['state'], "try {$try} is put off" );
}
$r->slice();
copy_check( array() === $r->jobs->queued && Free_Library_Copy_Into_Library::sentence( 'unavailable' ) === $r->field()['reason'] && 'stopped' === $r->field()['state'], 'then the run ends' );
copy_check( array() === $r->w->events( 1 ), 'and no file is blamed' );
// The source answers: it is the file's own trouble.
$r                  = new Copy_Run( 1 );
$r->w->files->gives = 0;
$r->copying->start( Copy_World::SOURCE, 7 );
$r->run_all();
copy_check( array( 'copy_failed' ) === $r->w->events( 1 ) && array( 'state' => 'stopped', 'files' => 1, 'reason' => null ) === $r->field(), 'a file a source will not give is passed over' );

// Removal ends a run, a lost job is said, and unreadable is not nothing.
$r = new Copy_Run();
$r->copying->start( Copy_World::SOURCE, 7 );
$r->w->db->exec( "UPDATE wp_free_library_catalogue_sources SET readiness_state = 'quarantined'" );
$r->run_all();
copy_check( array() === $r->w->files_kept->kept && null === $r->runs->get( Copy_World::SOURCE ), 'a source marked for removal is not copied' );
$r = new Copy_Run();
$r->copying->start( Copy_World::SOURCE, 7 );
$r->jobs->queued = array();
copy_check( array( 'state' => 'stopped', 'files' => 3, 'reason' => Free_Library_Copy_Into_Library::sentence( 'interrupted' ) ) === $r->field(), 'a run without its job has stopped' );
copy_check( 'ok' === $r->copying->start( Copy_World::SOURCE, 7 ) && 1 === count( $r->jobs->queued ), 'and starting again queues one' );
$r->jobs->down = true;
copy_check( false === $r->field() && null === $r->overview(), 'jobs that cannot be read say nothing' );
$r->jobs->down = false;
$r->w->db->fail = 'FROM wp_free_library_source_links';
copy_check( 'retry' === $r->slice(), 'a slice that cannot read asks again' );
copy_check( 'fail' === $r->handler()->handle( array( 'command' => array( 'kind' => 'source_removal' ) ) )['outcome'], 'another job is refused' );

// The records are read before the jobs, so a run may end in between.
foreach ( array( 'field', 'overview' ) as $question ) {
	$ends = new Copy_Run( 1 );
	$ends->copying->start( Copy_World::SOURCE, 7 );
	$ends->jobs->meanwhile = static function () use ( $ends ): void {
		$ends->jobs->meanwhile = null;
		$ends->run_all();
	};
	$answer = $ends->$question();
	copy_check( 'field' === $question ? null === $answer : array( 'idle', 0, null ) === array( $answer['state'], $answer['files'], $answer['reason'] ), "a run that ends while it is asked about has not stopped unexpectedly ({$question})" );
}

// No job, no run.
$r             = new Copy_Run();
$r->jobs->down = true;
copy_check( 'failed' === $r->copying->start( Copy_World::SOURCE, 7 ) && null === $r->runs->get( Copy_World::SOURCE ), 'a run that cannot be queued is not begun' );

// A link that cannot be read says nothing of the file.
$r              = new Copy_Run( 1 );
$r->w->db->fail = 'WHERE item_version_id';
copy_check( 'busy' === $r->w->copier()->copy( 1, 7, 2000.0 )['state'], 'a database that does not answer is asked again' );

// A file being copied from its item's page is left to that call.
$r = new Copy_Run( 1 );
$r->copying->start( Copy_World::SOURCE, 7 );
$r->w->locked = true;
copy_check( 'retry' === $r->slice() && array() === $r->w->events( 1 ), 'a busy file is looked at again, not failed' );
$r->w->locked = false;
$r->run_all();
copy_check( 1 === count( $r->w->files_kept->kept ), 'and copied later' );

// The route that copies one file.
$w = new Copy_World();
$w->source();
$w->file( 1, array( 'status' => 'draft' ) );
$w->draft( 1, array( 1 ) );
$w->file( 2 );
$w->insert(
	'item_versions',
	array(
		'id'          => 3,
		'item_id'     => 2,
		'source_type' => 'local_file',
		'source_value' => 'protected-local://x',
		'readiness_status' => 'ready',
	)
);
$verified   = true;
$service    = new Free_Library_Source_Service(
	array(
		'source_registry'  => $w,
		'schema_verify'    => static function () use ( &$verified ): array {
			return array( 'verified' => $verified );
		},
		'schema_preflight' => static fn(): array => array( 'status' => 'not_applied' ),
	)
);
$controller = new Free_Library_REST_Source_Links_Controller(
	array(
		'service'    => $service,
		'link_store' => $w->links,
		'copy_store' => $w->store,
		'copier'     => $w->copier(),
		'read_item'  => static fn( int $item ) => array(
			'content_revision' => 4,
			'versions'         => array( array( 'id' => 1, 'seen' => 'edit' ), array( 'id' => 2 ) ),
		),
	)
);
$controller->register_routes();
$route = $GLOBALS['copy_routes']['/source-links/copy'][0];
final class Copy_Request extends ArrayObject {
	public function get_param( string $name ): mixed {
		return $this[ $name ] ?? null;
	}
}
$ask = static function ( int $user, mixed $version ) use ( $route ): array {
	$GLOBALS['copy_user'] = $user;
	$request              = new Copy_Request( array( 'version_id' => $version ) );
	$allowed              = $route['permission_callback']( $request );
	$answer               = true === $allowed ? $route['callback']( $request ) : $allowed;
	return $answer instanceof WP_Error ? array( $answer->data['status'], $answer->code ) : array( $answer->status, $answer->data );
};
$GLOBALS['copy_writable'] = true;
copy_check( 401 === $ask( 0, 1 )[0] && 403 === $ask( 8, 1 )[0], 'only whoever may edit the item' );
copy_check( 400 === $ask( 7, 'x' )[0] && 404 === $ask( 7, 99 )[0], 'for a version that is there' );
$GLOBALS['copy_writable'] = false;
copy_check( array( 409, 'library_read_only' ) === $ask( 7, 1 ), 'in a library that may be written' );
$GLOBALS['copy_writable'] = true;
copy_check( array( 409, 'source_not_linked' ) === $ask( 7, 3 ), 'and a file read from a source' );
$w->leaving = true;
copy_check( array( 409, 'source_being_removed' ) === $ask( 7, 1 ), 'whose source stays' );
$w->leaving = false;
$verified   = false;
copy_check( 503 === $ask( 7, 1 )[0], 'with its tables' );
$verified           = true;
$w->files->piece    = 10;
$w->files->gives    = 30;
$part               = $ask( 7, 1 );
copy_check( array( 200, array( 'state' => 'copying', 'reason' => null, 'content_revision' => 4, 'version' => null ) ) === $part, 'a part: ask again' );
$w->files->gives = -1;
copy_check( array( 200, array( 'state' => 'copied', 'reason' => null, 'content_revision' => 4, 'version' => array( 'id' => 1, 'seen' => 'edit' ) ) ) === $ask( 7, 1 ), 'copied, also for an untouched draft, with the version as the editor reads it' );
$w->leaving = true;
copy_check( 'copied' === $ask( 7, 1 )[1]['state'], 'a copied file answers copied' );
$w->leaving = false;
unlink( $w->path( 2 ) );
copy_check( array( 200, array( 'state' => 'failed', 'reason' => Free_Library_Copy_Into_Library::sentence( 'missing' ), 'content_revision' => 4, 'version' => null ) ) === $ask( 7, 2 ) && array() === $w->events( 2 ), 'a failure is a sentence' );

echo 'PASS: copying a source (' . $GLOBALS['copy_checks'] . " checks)\n";
