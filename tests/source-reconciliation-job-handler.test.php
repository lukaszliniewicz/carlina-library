<?php
/**
 * The reconciliation job, its store and its presence check, over a real folder
 * and SQLite (ADR-0183). The model test covers histories; this one the rules.
 *
 * @package FreeLibrary
 */

require_once __DIR__ . '/fixtures/source-reconciliation-world.php';

/**
 * Stop at the first failed statement.
 *
 * @param bool   $condition What must hold.
 * @param string $message   What it is.
 */
function model_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		model_clean( $GLOBALS['job_temp'] );
		exit( 1 );
	}
}

$job_temp            = sys_get_temp_dir() . '/free-library-reconcile-' . bin2hex( random_bytes( 6 ) );
$GLOBALS['job_temp'] = $job_temp;
mkdir( $job_temp );

/**
 * A scanned folder `books/` holding the files named, each with content of its own.
 *
 * @param string[]|int $files Locators, or how many numbered files.
 */
$world = static function ( $files ) use ( $job_temp ): Model_World {
	$root = $job_temp . '/' . bin2hex( random_bytes( 4 ) );
	mkdir( $root );
	foreach ( is_int( $files ) ? array_map( static fn( int $n ): string => "books/{$n}.pdf", range( 1, $files ) ) : $files as $file ) {
		is_dir( dirname( "{$root}/{$file}" ) ) || mkdir( dirname( "{$root}/{$file}" ), 0700, true );
		file_put_contents( "{$root}/{$file}", "content of {$file}" );
	}
	$made = new Model_World( $root );
	$made->scan();
	return $made;
};
$links  = static fn( Model_World $w ): array => array_column( $w->all( 'SELECT l.item_id, l.link_state, o.locator_ref, l.accepted_full_hash, l.accepted_etag_fingerprint FROM wp_free_library_source_links l INNER JOIN wp_free_library_source_objects o ON o.id = l.source_object_id' ), null, 'item_id' );
$state  = static fn( Model_World $w, int $item ): string => $links( $w )[ $item ]['link_state'];
$gone   = static fn( Model_World $w ): int => (int) $w->all( "SELECT COUNT(*) AS n FROM wp_free_library_source_objects WHERE observation_state = 'missing'" )[0]['n'];
$counts = static fn( Model_World $w ): array => $w->store->summary( MODEL_SOURCE )['links'];
$delete = static function ( Model_World $w, int $from, int $to ): void {
	for ( $n = $from; $n <= $to; ++$n ) {
		unlink( "{$w->root}/books/{$n}.pdf" );
	}
};
$actors = static fn( Model_World $w, string $kind ): array => array_values( array_unique( array_column( $w->all( "SELECT actor_id FROM wp_free_library_source_link_events WHERE event_kind = '{$kind}'" ), 'actor_id' ) ) );

// The brake: up to five without a question.
$w    = $world( 10 );
$item = $w->link( 'books/1.pdf' );
$delete( $w, 1, 5 );
$w->scan();
model_assert(
	array(
		'gone'    => 0,
		'changed' => 0,
		'unseen'  => 5,
	) === $counts( $w ),
	'before the job, the files are unseen'
);
$w->reconcile( null );
model_assert( 5 === $gone( $w ) && 'missing' === $state( $w, $item ) && array( 7 ) === $actors( $w, 'marked_missing' ), 'five files of a small source are marked, in the name of who scanned' );

$w    = $world( 10 );
$item = $w->link( 'books/1.pdf' );
$delete( $w, 1, 6 );
$w->scan();
$w->reconcile( null );
model_assert( 0 === $gone( $w ) && 'current' === $state( $w, $item ) && 6 === $counts( $w )['unseen'], 'six of ten wait for a person' );
$w->reconcile( 8 );
model_assert( 6 === $gone( $w ) && 'missing' === $state( $w, $item ) && array( 8 ) === $actors( $w, 'marked_missing' ) && 0 === $counts( $w )['unseen'], 'a confirmation marks them in the name of who confirmed' );
$writes = $w->db->write_count;
$w->reconcile( null );
model_assert( $writes === $w->db->write_count, 'a second run writes nothing' );

// A fifth of a larger source, and never more than fifty.
foreach ( array(
	array( 40, 8, true ),
	array( 40, 9, false ),
	array( 300, 50, true ),
	array( 300, 51, false ),
	array( 300, 130, false ),
) as list( $size, $lost, $marked ) ) {
	$w = $world( $size );
	$delete( $w, 1, $lost );
	$w->scan();
	$w->reconcile( null );
	model_assert( ( $marked ? $lost : 0 ) === $gone( $w ), "{$lost} of {$size}" );
}
$w->reconcile( 8, true );
$w->reconcile( 8 );
model_assert( 130 === $gone( $w ), 'a confirmed run marks page by page, past the first page' );

$w = $world( 2 );
$delete( $w, 1, 2 );
$w->scan();
$w->reconcile( null );
model_assert( 0 === $gone( $w ) && 2 === $counts( $w )['unseen'], 'nothing left of a source marks nothing' );

// The brake is of what the source holds: a moved file does not count twice.
$w = $world( 20 );
mkdir( "{$w->root}/new" );
for ( $n = 7; $n <= 16; ++$n ) {
	rename( "{$w->root}/books/{$n}.pdf", "{$w->root}/new/{$n}.pdf" );
}
$delete( $w, 1, 6 );
$w->scan();
$w->reconcile( null );
model_assert( 10 === $gone( $w ) && 6 === $counts( $w )['unseen'], 'six of the twenty there were are beyond the brake: the ten moved are marked, the six wait' );

// Files that are gone do not hide those that moved after them.
$w    = $world( 300 );
$item = $w->link( 'books/255.pdf' );
mkdir( "{$w->root}/new" );
for ( $n = 251; $n <= 260; ++$n ) {
	rename( "{$w->root}/books/{$n}.pdf", "{$w->root}/new/{$n}.pdf" );
}
$delete( $w, 1, 250 );
$w->scan();
$w->reconcile( null );
model_assert( 10 === $gone( $w ) && 250 === $counts( $w )['unseen'] && 'current' === $state( $w, $item ) && 1 === count( $w->all( "SELECT id FROM wp_free_library_source_link_events WHERE event_kind = 'repointed'" ) ), 'beyond the brake moves are still followed' );

// Moved files are marked at once, however many, and their links follow.
$w    = $world( 10 );
$item = $w->link( 'books/1.pdf' );
$held = $w->link( 'books/2.pdf', array( 'status' => 'publish' ) );
mkdir( "{$w->root}/new" );
for ( $n = 1; $n <= 9; ++$n ) {
	rename( "{$w->root}/books/{$n}.pdf", "{$w->root}/new/{$n}.pdf" );
}
$w->scan();
$w->reconcile( null );
$now = $links( $w );
model_assert( 9 === $gone( $w ) && 'current' === $now[ $item ]['link_state'] && 'new/1.pdf' === $now[ $item ]['locator_ref'] && 'current' === $now[ $held ]['link_state'] && 'new/2.pdf' === $now[ $held ]['locator_ref'], 'moved files are followed' );
model_assert( array( 'full_hash' ) === array_values( array_unique( array_column( $w->all( "SELECT reason_code FROM wp_free_library_source_link_events WHERE event_kind = 'repointed'" ), 'reason_code' ) ) ), 'a move is recorded as found by the full hash' );

// The same name first, then the oldest; a file of another item is not taken.
$w    = $world( array( 'a/x.pdf', 'b/k.pdf', 'c/k.pdf', 'd/k.pdf' ) );
$item = $w->link( 'a/x.pdf' );
mkdir( "{$w->root}/z" );
file_put_contents( "{$w->root}/b/y.pdf", 'content of a/x.pdf' );
file_put_contents( "{$w->root}/z/x.pdf", 'content of a/x.pdf' );
$w->scan();
$w->reconcile( null );
unlink( "{$w->root}/a/x.pdf" );
$w->scan();
$w->reconcile( null );
model_assert( 'z/x.pdf' === $links( $w )[ $item ]['locator_ref'], 'the file of the same name is preferred to an older one' );
$other = $w->link( 'b/y.pdf' );
unlink( "{$w->root}/z/x.pdf" );
$w->scan();
$w->reconcile( null );
model_assert( 'missing' === $state( $w, $item ) && 'current' === $state( $w, $other ), 'a file that belongs to an item is not taken' );
file_put_contents( "{$w->root}/c/found.pdf", 'content of a/x.pdf' );
$w->scan();
$w->reconcile( null );
model_assert( 'current' === $state( $w, $item ) && 'c/found.pdf' === $links( $w )[ $item ]['locator_ref'], 'a missing link follows its content when it appears' );

// A second copy that belongs to an item does not excuse a loss from the brake.
$w = $world( 6 );
foreach ( range( 1, 6 ) as $n ) {
	mkdir( "{$w->root}/kept{$n}" );
	copy( "{$w->root}/books/{$n}.pdf", "{$w->root}/kept{$n}/k.pdf" );
}
$w->scan();
foreach ( range( 1, 6 ) as $n ) {
	$w->link( "kept{$n}/k.pdf" );
}
$delete( $w, 1, 6 );
$w->scan();
$w->reconcile( null );
model_assert( 0 === $gone( $w ), 'copies of claimed content count towards the brake' );

// An unreachable root, or a folder that cannot be read, marks nothing.
$w = $world( 10 );
$delete( $w, 1, 2 );
$w->scan();
rename( $w->root, $w->root . '-away' );
$w->reconcile( 8 );
model_assert( 0 === $gone( $w ), 'no mark without the root' );
rename( $w->root . '-away', $w->root );
if ( 0 !== posix_geteuid() ) {
	chmod( "{$w->root}/books", 0000 );
	$w->reconcile( 8 );
	chmod( "{$w->root}/books", 0100 );
	$w->reconcile( 8 );
	chmod( "{$w->root}/books", 0700 );
	model_assert( 0 === $gone( $w ), 'no mark in a folder that cannot be listed' );
}
file_put_contents( "{$w->root}/books/1.pdf", 'back' );
$w->reconcile( 8 );
model_assert( 1 === $gone( $w ) && 0 === $counts( $w )['unseen'], 'a file that is there after all counts as seen' );

// A newer scan leaves the absent files to its own run.
$w = $world( 10 );
$delete( $w, 1, 2 );
$w->scan();
$old = $w->scan;
$w->scan( true );
$w->reconcile( 8 );
model_assert( 0 === $gone( $w ), 'a cancelled scan after it supersedes a completed one' );
$w->scan();
$w->scan = $old;
$jobs    = array();
$enqueue = static function ( array $command ) use ( &$jobs ): array {
	$jobs[] = $command;
	return array(
		'state'       => 'ok',
		'reason_code' => 'accepted',
	);
};
$result  = $w->handler( $enqueue )->handle( array( 'command' => Free_Library_Source_Reconciliation_Job_Handler::build_command( MODEL_SOURCE, 1, $old, 8 ) ) );
model_assert( 'complete' === $result['outcome'] && 0 === $gone( $w ) && 'source_matching' === $jobs[0]['kind'], 'an older scan marks nothing and still hands over to matching' );
model_assert( 'superseded' === $w->store->mark_absent( $old, array( 1 ) )['reason_code'], 'the store refuses marks of a superseded scan' );

// A file the scan saw is not marked, whoever asks.
$w = $world( 3 );
$w->store->mark_absent( $w->scan, array( 1, 2, 3 ) );
model_assert( 0 === $gone( $w ), 'only unseen files can be marked' );

// Changed content: accepted for a draft and a private item, held for a published one (decision 7).
$w     = $world( 6 );
$draft = $w->link( 'books/1.pdf' );
$open  = $w->link( 'books/2.pdf', array( 'status' => 'publish' ) );
$own   = $w->link(
	'books/3.pdf',
	array(
		'status'     => 'publish',
		'visibility' => 'private',
	)
);
$epub  = $w->link( 'books/4.pdf', array( 'format' => 'epub' ) );
$copy  = $w->link(
	'books/5.pdf',
	array(
		'status' => 'publish',
		'mode'   => 'copied',
	)
);
$first = $links( $w );
for ( $n = 1; $n <= 5; ++$n ) {
	file_put_contents( "{$w->root}/books/{$n}.pdf", "new content {$n}" );
}
$w->scan();
$w->reconcile( null );
$now = $links( $w );
model_assert( 'current' === $now[ $draft ]['link_state'] && $first[ $draft ]['accepted_full_hash'] !== $now[ $draft ]['accepted_full_hash'], 'a draft accepts the change' );
model_assert( 'current' === $now[ $own ]['link_state'] && $first[ $own ]['accepted_full_hash'] !== $now[ $own ]['accepted_full_hash'], 'a private item accepts it' );
model_assert( 'held' === $now[ $open ]['link_state'] && $first[ $open ]['accepted_full_hash'] === $now[ $open ]['accepted_full_hash'], 'a published item holds it' );
model_assert( 'held' === $now[ $epub ]['link_state'], 'another format is held for a draft too' );
model_assert( 'current' === $now[ $copy ]['link_state'] && $first[ $copy ]['accepted_full_hash'] === $now[ $copy ]['accepted_full_hash'], 'a copied version is never held' );

// The list, a read and the counts.
$listed = $w->store->list_page(
	array(
		'source_uuid' => MODEL_SOURCE,
		'state'       => null,
		'page'        => 1,
		'per_page'    => 1,
	)
);
$next   = $w->store->list_page(
	array(
		'source_uuid' => null,
		'state'       => 'changed',
		'page'        => 2,
		'per_page'    => 1,
	)
);
model_assert(
	2 === $listed['total'] && 'held' === $listed['rows'][0]['state'] && $open === $listed['rows'][0]['item_id'] && $epub === $next['rows'][0]['item_id'] && 'format' === $next['rows'][0]['doubt'] && null === $listed['rows'][0]['doubt'] && 'books/2.pdf' === $listed['rows'][0]['locator'] && true === $listed['rows'][0]['analysed'],
	'the list is by title, a page at a time'
);
model_assert(
	array(
		'gone'    => 0,
		'changed' => 2,
	) === $listed['counts'],
	'the list counts its states'
);
model_assert( array( $open ) === array_column( $w->store->read( array( $listed['rows'][0]['link_uuid'], '00000000-0000-4000-8000-000000000000' ) )['rows'], 'item_id' ), 'a read gives the links that are there' );
model_assert( 'invalid_request' === $w->store->read( array() )['reason_code'] && 'not_found' === $w->store->summary( '00000000-0000-4000-8000-000000000000' )['reason_code'], 'the store refuses what it cannot answer' );

// A copy of a draft keeps what was accepted too.
$w    = $world( 3 );
$copy = $w->link( 'books/1.pdf', array( 'mode' => 'copied' ) );
$was  = $links( $w )[ $copy ]['accepted_full_hash'];
file_put_contents( "{$w->root}/books/1.pdf", 'newer' );
$w->scan();
$w->reconcile( null );
model_assert( $was === $links( $w )[ $copy ]['accepted_full_hash'] && 'current' === $state( $w, $copy ), 'a change at the source does not touch a copy' );

// A file that was only touched is accepted as it is, once, also for a published item.
$w    = $world( 3 );
$open = $w->link( 'books/1.pdf', array( 'status' => 'publish' ) );
$rest = $w->link( 'books/2.pdf', array( 'status' => 'publish' ) );
$was  = $links( $w );
touch( "{$w->root}/books/1.pdf", 1700000000 );
$w->scan();
$w->reconcile( null );
$now = $links( $w );
model_assert( 'current' === $now[ $open ]['link_state'] && $was[ $open ]['accepted_etag_fingerprint'] !== $now[ $open ]['accepted_etag_fingerprint'] && $was[ $open ]['accepted_full_hash'] === $now[ $open ]['accepted_full_hash'], 'a touched file has its new fingerprint' );
model_assert( $was[ $rest ] === $now[ $rest ], 'the others stay as they are' );
$w->scan();
$w->reconcile( null );
model_assert( $now === $links( $w ), 'and nothing is left to do' );

// Without a full hash of the file as it is now, its samples tell whether it changed.
$w    = $world( 3 );
$same = $w->link( 'books/1.pdf', array( 'status' => 'publish' ) );
$new  = $w->link( 'books/2.pdf', array( 'status' => 'publish' ) );
$was  = $links( $w );
file_put_contents( "{$w->root}/books/2.pdf", strrev( file_get_contents( "{$w->root}/books/2.pdf" ) ) );
touch( "{$w->root}/books/1.pdf", 1700000000 );
touch( "{$w->root}/books/2.pdf", 1700000000 );
$w->scan();
$w->db->exec( 'UPDATE wp_free_library_source_object_analyses SET full_hash = NULL' );
$w->reconcile( null );
model_assert( array( 'current', 'held' ) === array( $state( $w, $same ), $state( $w, $new ) ), 'other samples hold the file, the same ones do not' );
model_assert( $was[ $same ] === $links( $w )[ $same ], 'but they do not take the place of the accepted full hash' );

// A file that cannot be opened is held for a draft too, and decided again after the next scan.
$w     = $world( 3 );
$draft = $w->link( 'books/1.pdf' );
$open  = $w->link( 'books/2.pdf', array( 'status' => 'publish' ) );
$other = $w->link( 'books/3.pdf', array( 'status' => 'publish' ) );
$first = $links( $w );
$old   = file_get_contents( "{$w->root}/books/2.pdf" );
foreach ( array( 1, 2, 3 ) as $n ) {
	file_put_contents( "{$w->root}/books/{$n}.pdf", 'broken ' . $n );
}
$w->scan();
$w->reconcile( null );
model_assert( array( 'held', 'held', 'held' ) === array( $state( $w, $draft ), $state( $w, $open ), $state( $w, $other ) ), 'a file that cannot be opened is held for every item' );
$listed = $w->store->list_page(
	array(
		'source_uuid' => null,
		'state'       => 'changed',
		'page'        => 1,
		'per_page'    => 10,
	)
);
model_assert( array( 'broken', 'broken', 'broken' ) === array_column( $listed['rows'], 'doubt' ), 'the list says that it cannot be opened' );
file_put_contents( "{$w->root}/books/1.pdf", 'the whole copy' );
file_put_contents( "{$w->root}/books/2.pdf", $old );
file_put_contents( "{$w->root}/books/3.pdf", 'another edition' );
$w->scan();
$w->reconcile( null );
$now = $links( $w );
model_assert( 'current' === $now[ $draft ]['link_state'] && md5( 'the whole copy' ) === $now[ $draft ]['accepted_full_hash'], 'the finished copy is accepted for a draft' );
model_assert( 'current' === $now[ $open ]['link_state'] && $first[ $open ]['accepted_full_hash'] === $now[ $open ]['accepted_full_hash'], 'a published item has its file back' );
model_assert( 'held' === $now[ $other ]['link_state'] && $first[ $other ]['accepted_full_hash'] === $now[ $other ]['accepted_full_hash'], 'other content stays held for a published item' );
$writes = $w->db->write_count;
$w->reconcile( null );
model_assert( $writes === $w->db->write_count, 'a file that stays held is not written again' );

// A missing link whose file returns: unchanged it is current again, changed it is decided as above.
$w     = $world( 6 );
$same  = $w->link( 'books/1.pdf', array( 'status' => 'publish' ) );
$draft = $w->link( 'books/2.pdf' );
$open  = $w->link( 'books/3.pdf', array( 'status' => 'publish' ) );
rename( "{$w->root}/books", "{$w->root}-kept" );
mkdir( "{$w->root}/books" );
file_put_contents( "{$w->root}/books/4.pdf", 'content of books/4.pdf' );
$w->scan();
$w->reconcile( 8 );
model_assert( 'missing' === $state( $w, $same ), 'lost with the folder' );
rename( "{$w->root}-kept/1.pdf", "{$w->root}/books/1.pdf" );
file_put_contents( "{$w->root}/books/2.pdf", 'another' );
file_put_contents( "{$w->root}/books/3.pdf", 'yet another' );
$w->scan();
$w->reconcile( null );
model_assert( 'current' === $state( $w, $same ) && 'current' === $state( $w, $draft ) && 'held' === $state( $w, $open ), 'returned files' );

// Another command between the read and the write: the link is left for the next run.
$w    = $world( 3 );
$item = $w->link( 'books/1.pdf', array( 'status' => 'publish' ) );
file_put_contents( "{$w->root}/books/1.pdf", 'changed' );
$w->scan();
$busy    = new class( $w->links ) {
	public function __construct( private object $links ) {}
	public function repoint( array $command ): array {
		return $this->links->repoint( $command );
	}
	public function hold( array $command ): array {
		$command['expected_revision'] += 1;
		return $this->links->hold( $command );
	}
};
$jobs    = array();
$command = Free_Library_Source_Reconciliation_Job_Handler::build_command( MODEL_SOURCE, 1, $w->scan, null, true );
$result  = $w->handler( $enqueue, null, $busy )->handle( array( 'command' => $command ) );
model_assert( 'complete' === $result['outcome'] && 'current' === $state( $w, $item ) && 'source_matching' === $jobs[0]['kind'], 'a revision conflict skips the link' );

// Commands: one name for the run after analysis, a new one for every other.
$again = static fn(): array => Free_Library_Source_Reconciliation_Job_Handler::build_command( MODEL_SOURCE, 1, $w->scan, null, true );
$asked = static fn(): array => Free_Library_Source_Reconciliation_Job_Handler::build_command( MODEL_SOURCE, 1, $w->scan, 8 );
model_assert( $again()['idempotency_fingerprint'] === $command['idempotency_fingerprint'] && $asked()['idempotency_fingerprint'] !== $asked()['idempotency_fingerprint'] && 'user_8' === $asked()['payload']['confirmed_by'], 'a confirmed run is not taken for one already there' );
model_assert( null === Free_Library_Source_Reconciliation_Job_Handler::build_command( MODEL_SOURCE, 1, 'nope' ) && null === Free_Library_Source_Reconciliation_Job_Handler::build_command( MODEL_SOURCE, 1, $w->scan, 0 ), 'an invalid scan or person builds no command' );
$bad                            = $again();
$bad['payload']['confirmed_by'] = 'object_8';
model_assert( 'fail' === $w->handler( $enqueue )->handle( array( 'command' => $bad ) )['outcome'], 'a confirmation that names no user is refused' );
$refusing = static fn(): array => array(
	'state'       => 'unavailable',
	'reason_code' => 'transient_failure',
);
model_assert( 'retry' === $w->handler( $refusing )->handle( array( 'command' => $again() ) )['outcome'], 'a failed hand-over is a retry' );

// A slice out of budget goes on in a new job, which keeps who confirmed.
$w = $world( 250 );
$delete( $w, 1, 220 );
$w->scan();
$jobs = array();
$w->handler( $enqueue, static fn(): int => 2 )->handle( array( 'command' => $asked = Free_Library_Source_Reconciliation_Job_Handler::build_command( MODEL_SOURCE, 1, $w->scan, 8 ) ) );
model_assert( 100 === $gone( $w ) && 'source_reconciliation' === $jobs[0]['kind'] && 'user_8' === $jobs[0]['payload']['confirmed_by'] && $jobs[0]['idempotency_fingerprint'] !== $asked['idempotency_fingerprint'], 'one page, then the same work again' );

// A slice that could settle nothing goes on, since the next would only meet the same files again.
$chain = static function ( Model_World $w ) use ( &$jobs, $enqueue ): array {
	$jobs = array( Free_Library_Source_Reconciliation_Job_Handler::build_command( MODEL_SOURCE, 1, $w->scan ) );
	for ( $slice = 0; 'source_reconciliation' === $jobs[ $slice ]['kind']; ++$slice ) {
		model_assert( $slice < 20, 'a chain of slices ends' );
		$w->handler( $enqueue, static fn(): int => 2 )->handle( array( 'command' => $jobs[ $slice ] ) );
	}
	return $jobs[ $slice ];
};
$w     = $world( 250 );
$item  = $w->link( 'books/250.pdf' );
$delete( $w, 1, 120 );
mkdir( "{$w->root}/later" );
rename( "{$w->root}/books/250.pdf", "{$w->root}/later/250.pdf" );
$w->scan();
$chain( $w );
model_assert( 1 === $gone( $w ) && 'later/250.pdf' === $links( $w )[ $item ]['locator_ref'], 'a moved file is followed past a page of files that wait for a person' );
$w = $world( 103 );
for ( $n = 1; $n <= 102; ++$n ) {
	$w->link( "books/{$n}.pdf", array( 'status' => 'publish' ) );
}
$item = $w->link( 'books/103.pdf' );
for ( $n = 1; $n <= 103; ++$n ) {
	file_put_contents( "{$w->root}/books/{$n}.pdf", '%PDF-1.4 other content ' . $n );
}
$w->scan();
$chain( $w );
$chain( $w );
$found = array_count_values( array_column( $links( $w ), 'link_state' ) );
model_assert( 102 === $found['held'] && 'current' === $state( $w, $item ), 'and a changed draft past a page of held files' );

// Matching runs once after a scan, and once more after each confirmation.
$w = $world( 20 );
$delete( $w, 1, 10 );
$w->scan();
$first = $chain( $w );
model_assert( null === $first['payload']['run_id'] && $first['idempotency_fingerprint'] === $chain( $w )['idempotency_fingerprint'], 'a repeat finds the matching that is there' );
$jobs    = array();
$command = Free_Library_Source_Reconciliation_Job_Handler::build_command( MODEL_SOURCE, 1, $w->scan, 8 );
$w->handler( $enqueue )->handle( array( 'command' => $command ) );
model_assert( 10 === $gone( $w ) && 'source_matching' === $jobs[0]['kind'] && $command['payload']['run_id'] === $jobs[0]['payload']['run_id'] && $first['idempotency_fingerprint'] !== $jobs[0]['idempotency_fingerprint'], 'a confirmation has the works looked at again' );

// An item that is published while the job decides keeps its accepted content, and the next run holds the file.
$w    = $world( 3 );
$item = $w->link( 'books/1.pdf' );
$was  = $links( $w );
file_put_contents( "{$w->root}/books/1.pdf", file_get_contents( "{$w->root}/books/2.pdf" ) . ' ' );
$w->scan();
$busy = new class( $w ) {
	public function __construct( private Model_World $world ) {}
	public function repoint( array $command ): array {
		return $this->world->links->repoint( $command );
	}
	public function accept_unpublished( array $command ): array {
		$this->world->db->exec( "UPDATE wp_free_library_items SET status = 'publish'" );
		$refused = $this->world->links->accept_unpublished( $command );
		model_assert( 'conflict' === $refused['state'] && 'item_published' === $refused['reason_code'], 'the store says why not' );
		return $refused;
	}
};
$w->handler( $enqueue, null, $busy )->handle( array( 'command' => Free_Library_Source_Reconciliation_Job_Handler::build_command( MODEL_SOURCE, 1, $w->scan ) ) );
model_assert( $was === $links( $w ), 'nothing is accepted for an item that was just published' );
$w->reconcile( null );
model_assert( 'held' === $state( $w, $item ), 'its file is held after that' );

// A held file that moves is followed by the content it had last, and stays held.
$w    = $world( 3 );
$item = $w->link( 'books/1.pdf', array( 'status' => 'publish' ) );
$was  = $links( $w )[ $item ];
file_put_contents( "{$w->root}/books/1.pdf", file_get_contents( "{$w->root}/books/2.pdf" ) . ' ' );
$w->scan();
$w->reconcile( null );
model_assert( 'held' === $state( $w, $item ), 'the new content waits' );
rename( "{$w->root}/books/1.pdf", "{$w->root}/books/one.pdf" );
$w->scan();
$w->reconcile( null );
$now = $links( $w )[ $item ];
model_assert( 'held' === $now['link_state'] && 'books/one.pdf' === $now['locator_ref'] && $was['accepted_full_hash'] === $now['accepted_full_hash'], 'the link follows it and still waits' );

// Another configuration while files are looked for ends the marking.
$w = $world( 3 );
$delete( $w, 1, 1 );
$w->scan();
$late   = new Free_Library_Source_Reconciliation_Store(
	$w->db,
	'wp_',
	$w->verify,
	static function () use ( $w ): string {
		$w->db->exec( 'UPDATE wp_free_library_catalogue_sources SET configuration_generation = configuration_generation + 1' );
		return '2030-01-01 00:00:00';
	}
);
$object = (int) $w->all( "SELECT id FROM wp_free_library_source_objects WHERE locator_ref = 'books/1.pdf'" )[0]['id'];
model_assert( 'superseded' === $late->mark_absent( $w->scan, array( $object ) )['reason_code'] && 0 === $gone( $w ), 'a source set up anew has nothing marked by an old run' );

// What counts as there.
$w = $world( array( 'in/a/x.pdf', 'in/f.pdf' ) );
symlink( "{$w->root}/in/a", "{$w->root}/in/link" );
$roots    = new Free_Library_Source_Roots_Reader( array( 'books' => $w->root ), array( 'abspath' => ABSPATH ) );
$presence = new Free_Library_Source_File_Presence( new Free_Library_Local_Mount_Allowlist( $roots->accepted_roots() ), 'books', 'in' );
model_assert( $presence->answers(), 'the source folder answers' );
foreach ( array(
	'in/a/x.pdf'     => 'present',
	'in/a/y.pdf'     => 'absent',
	'in/b/y.pdf'     => 'absent',
	'in/f.pdf/y.pdf' => 'absent',
	'in/link/y.pdf'  => 'present',
	'in/link'        => 'present',
	'in/a'           => 'present',
	'elsewhere.pdf'  => 'present',
	'in/../x.pdf'    => 'unreachable',
) as $locator => $expected ) {
	$found = $presence->look( $locator );
	model_assert( $expected === $found, "{$locator} is {$expected}, not {$found}" );
}
rename( "{$w->root}/in", "{$w->root}/out" );
model_assert( ! $presence->answers(), 'a source folder that is gone does not answer' );

model_clean( $job_temp );
fwrite( STDOUT, "PASS: source reconciliation job handler\n" );
