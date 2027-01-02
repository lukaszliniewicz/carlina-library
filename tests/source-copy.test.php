<?php
/**
 * Copying one file into the Library, the switch of its version and what the
 * rest of the source rules then make of it (ADR-0198).
 *
 * @package FreeLibraryTests
 */

// phpcs:disable Squiz.Commenting, Generic.Commenting, Universal.Files, Generic.Files -- Standalone contract test.

require_once __DIR__ . '/fixtures/source-copy-world.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-uploaded-folders.php';

$copied = array( 'state' => 'copied', 'reason' => null );
$more   = array( 'state' => 'copying', 'reason' => null );
function failed( string $reason ): array {
	return array( 'state' => 'failed', 'reason' => $reason );
}

// A copy in one go: the version keeps its row and names the Library's file.
$w = new Copy_World();
$w->source();
$id      = $w->file( 1 );
$content = file_get_contents( $w->path( 1 ) );
$before  = $w->version( 1 );
$old     = ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $before );
$w->insert(
	'version_tocs',
	array(
		'version_id'                   => 1,
		'draft_json'                   => '["draft"]',
		'draft_content_hash'           => hash( 'sha256', '["draft"]' ),
		'draft_source_fingerprint'     => $old,
		'published_json'               => '["published"]',
		'published_content_hash'       => hash( 'sha256', '["published"]' ),
		'published_source_fingerprint' => str_repeat( '0', 64 ),
	)
);
copy_check( $copied === $w->copier()->copy( 1, 7, 2000.0 ), 'a file is copied in one call' );
$after = $w->version( 1 );
copy_check( 'local_file' === $after['source_type'] && 'protected-local://copy-1' === $after['source_value'], 'the version names the stored file' );
copy_check( hash( 'sha256', 'local_file:protected-local://copy-1' ) === $after['source_hash'] && '1' === $after['provider_managed'] && '0' === $after['is_encrypted'], 'with its hash, encryption and ownership' );
$remembered = json_decode( (string) $after['source_metadata'], true );
copy_check( array( $old ) === $remembered['former_fingerprints']['was'] && ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $after ) === $remembered['former_fingerprints']['now'], 'the version remembers the fingerprint it had' );
unset( $remembered['former_fingerprints'] );
copy_check( (array) json_decode( (string) $before['source_metadata'], true ) === $remembered, 'and the rest of what it knew' );
foreach ( array( 'id', 'item_id', 'original_filename', 'version_role', 'language_code', 'file_type', 'readiness_status' ) as $kept ) {
	copy_check( $before[ $kept ] === $after[ $kept ], "{$kept} is kept" );
}
copy_check( $content === $w->files_kept->kept['protected-local://copy-1']['content'] && true === $w->files_kept->kept['protected-local://copy-1']['private'], 'the whole file is stored, for the Library alone' );
copy_check( 'copied' === $w->link( 1 )['link_mode'] && 'current' === $w->link( 1 )['link_state'] && array( 'copied' ) === $w->events( 1 ), 'the link says so' );
$toc = $w->db->get_row( 'SELECT * FROM wp_free_library_version_tocs', 'ARRAY_A' );
copy_check( ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $after ) === $toc['draft_source_fingerprint'], 'a table of contents made from the old file is bound to the new one' );
copy_check( str_repeat( '0', 64 ) === $toc['published_source_fingerprint'], 'one that was stale before stays stale' );
copy_check( 1 === $GLOBALS['copy_bumps'] && array() === $w->partials() && 0 === $w->item_locks, 'caches, working file and lock are put right' );
copy_check( '1' === $w->db->get_var( 'SELECT content_revision FROM wp_free_library_items WHERE id = 1' ), 'no editor has to start again: a save never writes where a file is' );
copy_check( $copied === $w->copier()->copy( 1, 7, 2000.0 ) && 1 === count( $w->files_kept->kept ), 'asked again, it is copied already' );

copy_check( array( $w->link( 1 )['link_uuid'] ) === $w->files->let_go && is_file( $w->path( 1 ) ), 'the file at the source is never touched' );

foreach ( array( true, false ) as $written ) {
	$w                      = new Copy_World();
	$w->files_kept->written = $written;
	$w->source();
	$w->file( 1 );
	copy_check( $copied === $w->copier()->copy( 1, 7, 2000.0 ) && $written === ( array() !== $w->files->let_go ), $written ? 'what is on the disk lets the original go' : 'what the disk does not confirm is copied, and the original stays' );
}

// Only the original of a folder that was uploaded goes, once nothing reads it there (ADR-0233).
foreach ( array( 'uploaded' => false, 'read twice' => true, 'another folder' => true ) as $case => $stays ) {
	$w       = new Copy_World();
	$folder  = str_repeat( 'another folder' === $case ? 'b' : 'a', 32 );
	$private = $w->base . '/private';
	mkdir( $private . '/uploaded-folders/' . str_repeat( 'a', 32 ), 0700, true );
	$w->place = array( 'mount_alias' => 'carlina-uploaded-folders', 'folder' => $folder );
	$w->source();
	$w->file( 1 );
	$w->db->query( "UPDATE wp_free_library_source_objects SET locator_ref = '" . str_repeat( 'a', 32 ) . "/book.pdf'" );
	if ( 'read twice' === $case ) {
		$w->file( 2 );
		$w->db->query( 'UPDATE wp_free_library_source_links SET source_object_id = (SELECT source_object_id FROM (SELECT source_object_id FROM wp_free_library_source_links WHERE item_version_id = 1) one)' );
	}
	$path = $private . '/uploaded-folders/' . str_repeat( 'a', 32 ) . '/book.pdf';
	copy( $w->path( 1 ), $path );
	$storage = new class( $private ) {
		public function __construct( private string $base ) {}
		public function protected_folder( string $name, bool $create ): ?string {
			return is_dir( $this->base . '/' . $name ) ? $this->base . '/' . $name . '/' : null;
		}
	};
	$files = new Free_Library_Linked_File_Service( array( 'link_store' => $w->links, 'source_registry' => $w, 'uploaded_folders' => new Free_Library_Uploaded_Folders( $storage ) ) );
	$link  = $w->links->read_by_version( array( 'item_version_id' => 1 ) )['link'];
	$files->let_go( $link );
	copy_check( is_file( $path ), "{$case}: a file that is not copied stays" );
	$w->db->query( "UPDATE wp_free_library_source_links SET link_mode = 'copied' WHERE item_version_id = 1" );
	$files->let_go( $link );
	copy_check( $stays === is_file( $path ), "{$case}: " . ( $stays ? 'it stays' : 'it goes' ) );
	copy_check( is_file( $w->path( 1 ) ), 'nothing else is deleted' );
}

// The files behind the first one of a recording are copied as well, and stay behind it.
$w = new Copy_World();
$w->source();
$w->file( 1 );
$w->db->query( "UPDATE wp_free_library_item_versions SET readiness_status = 'part' WHERE id = 1" );
copy_check( $copied === $w->copier()->copy( 1, 7, 2000.0 ) && 'local_file' === $w->version( 1 )['source_type'] && 'part' === $w->version( 1 )['readiness_status'], 'a further file of a recording is copied too' );

// In slices, going on at the length of the working file.
$w = new Copy_World();
$w->source();
$w->file( 1, array( 'content' => str_repeat( 'abcdefghij', 10 ) ) );
$w->files->piece = 40;
copy_check( $more === $w->copier()->copy( 1, 7, 999.0 ) && array( 0 ) === $w->files->from, 'the first slice stops at its time' );
copy_check( 1 === count( $w->partials() ) && 40 === filesize( $w->base . '/copying/' . $w->partials()[0] ), 'what was received stays' );
copy_check( $more === $w->copier()->copy( 1, 7, 999.0 ) && array( 0, 40 ) === $w->files->from, 'the next one goes on there' );
copy_check( $more === $w->copier()->copy( 1, 7, 999.0 ), 'the last piece leaves no time to store' );
copy_check( $copied === $w->copier()->copy( 1, 7, 2000.0 ) && 3 === $w->files->opened, 'and the call after it stores without reading again' );

// A file that changes between slices starts anew, under another name.
$w = new Copy_World();
$w->source();
$w->file( 1, array( 'content' => str_repeat( 'a', 100 ), 'status' => 'draft' ) );
$w->files->piece = 40;
$w->copier()->copy( 1, 7, 999.0 );
$first = $w->partials();
$w->write( 1, str_repeat( 'b', 100 ), 1700000500 );
// A draft serves changed content, and the link still knows the old hash.
copy_check( failed( 'changed' ) === $w->copier()->copy( 1, 7, 2000.0 ), 'content the Library has not accepted is not copied' );
copy_check( $first !== $w->partials() && array() === $w->partials() && 0 === end( $w->files->from ), 'and was read from the start' );
copy_check( 'source_object' === $w->version( 1 )['source_type'] && array() === $w->files_kept->kept, 'nothing is stored' );

// Changed while the last slice was read.
$w = new Copy_World();
$w->source();
$w->file( 1, array( 'content' => str_repeat( 'a', 100 ) ) );
$files = $w->files;
$clock = function () use ( $w ): float {
	$w->write( 1, str_repeat( 'b', 100 ), 1700000900 );
	return 0.0;
};
copy_check( failed( 'changed' ) === $w->copier( array( 'clock' => $clock ) )->copy( 1, 7, 2000.0 ), 'a file that changed under the copy of a published item waits for review' );
copy_check( array() === $w->partials() && array() === $w->files_kept->kept, 'and leaves nothing' );

// Only the key tells of a change the samples cannot see.
$w = new Copy_World();
$w->source();
$long = str_repeat( 'a', 400000 );
$w->file( 1, array( 'content' => $long, 'full_hash' => false, 'status' => 'draft' ) );
$clock = function () use ( $w, $long ): float {
	$w->write( 1, substr_replace( $long, 'b', 100000, 1 ), 1700000900 );
	return 0.0;
};
copy_check( failed( 'not_whole' ) === $w->copier( array( 'clock' => $clock ) )->copy( 1, 7, 2000.0 ) && array() === $w->partials() && array() === $w->files_kept->kept, 'a file written to while it was read is not kept' );

// A short answer: what came is kept; a source that gives nothing is not asked again in the same run.
$w = new Copy_World();
$w->source();
$w->file( 1, array( 'content' => str_repeat( 'a', 100 ) ) );
$w->files->gives = 30;
copy_check( $more === $w->copier()->copy( 1, 7, 2000.0 ), 'a source that gives part is asked for the rest' );
$w->files->gives = 0;
copy_check( failed( 'unavailable' ) === $w->copier()->copy( 1, 7, 2000.0 ) && 1 === count( $w->partials() ), 'one that gives nothing is unavailable, and what came is kept' );
$w->files->gives = -1;
copy_check( $copied === $w->copier()->copy( 1, 7, 2000.0 ) && 30 === end( $w->files->from ), 'the rest is read later' );

// What arrives is not the file.
foreach ( array( true, false, 'sample' ) as $full ) {
	$w = new Copy_World();
	$w->source();
	$w->file( 1, array( 'content' => str_repeat( 'a', 100 ), 'full_hash' => $full ) );
	$w->files->reads = str_repeat( 'a', 99 ) . 'b';
	copy_check( failed( 'not_whole' ) === $w->copier()->copy( 1, 7, 2000.0 ), true === $full ? 'a wrong full hash is refused' : 'wrong samples are refused' );
	copy_check( array() === $w->partials() && array() === $w->files_kept->kept && 'in_place' === $w->link( 1 )['link_mode'], 'and nothing is kept' );
	$w->files->reads = null;
	copy_check( $copied === $w->copier()->copy( 1, 7, 2000.0 ), 'the true file is copied' );
}

// No room.
$w = new Copy_World();
$w->source();
$w->file( 1, array( 'content' => str_repeat( 'a', 100 ) ) );
$w->free = Free_Library_Copy_Into_Library::MARGIN + 199;
copy_check( failed( 'no_space' ) === $w->copier()->copy( 1, 7, 2000.0 ) && 0 === $w->files->opened, 'a file needs room twice over on the server' );
$w->files_kept->to = 'google_drive';
copy_check( 'copied' === $w->copier()->copy( 1, 7, 2000.0 )['state'], 'once, when the final copy goes to Drive' );

// Drive: private, handed out by the Library only; encrypted or not.
copy_check( 'google_drive' === $w->version( 1 )['source_type'] && true === json_decode( $w->version( 1 )['source_metadata'], true )['library_private'] && true === json_decode( $w->version( 1 )['source_metadata'], true )['kept'], 'a Drive copy is marked, beside what was there' );
$w->free = null;
$w->file( 2, array( 'visibility' => 'private' ) );
copy_check( 'copied' === $w->copier()->copy( 2, 7, 2000.0 )['state'] && 'local_file' === $w->version( 2 )['source_type'], 'a private item does not get a plain file in Drive' );
$GLOBALS['copy_encrypt'] = true;
$w->file( 3, array( 'visibility' => 'private' ) );
copy_check( 'copied' === $w->copier()->copy( 3, 7, 2000.0 )['state'] && 'google_drive' === $w->version( 3 )['source_type'] && '1' === $w->version( 3 )['is_encrypted'], 'an encrypted one may' );

// Unknown room is no obstacle, and refusals of the store are named.
$w = new Copy_World();
$w->source();
$w->file( 1 );
foreach ( array(
	'unsupported_file_type'       => array( 'type_not_allowed', 0 ),
	'upload_encryption_too_large' => array( 'too_large', 0 ),
	'upload_failed'               => array( 'storage_failed', 1 ),
) as $code => list( $reason, $kept ) ) {
	$w->files_kept->refuse = new WP_Error( $code );
	copy_check( failed( $reason ) === $w->copier()->copy( 1, 7, 2000.0 ) && $kept === count( $w->partials() ), "{$code} is {$reason}" );
	copy_check( '' !== Free_Library_Copy_Into_Library::sentence( $reason ) && Free_Library_Copy_Into_Library::sentence( $reason ) !== $reason, "{$reason} has a sentence" );
}

// Gone, held and not linked at all.
$w = new Copy_World();
$w->source();
$w->file( 1 );
$w->file( 2, array( 'state' => 'held' ) );
unlink( $w->path( 1 ) );
copy_check( failed( 'missing' ) === $w->copier()->copy( 1, 7, 2000.0 ), 'a file that is gone' );
copy_check( failed( 'changed' ) === $w->copier()->copy( 2, 7, 2000.0 ), 'a held file' );
copy_check( 'unlinked' === $w->copier()->copy( 99, 7, 2000.0 )['state'], 'a version that is not there' );
$w->locked = true;
copy_check( 'busy' === $w->copier()->copy( 2, 7, 2000.0 )['state'], 'one call at a time for a version' );

// The switch against a version that was changed, trashed or copied meanwhile.
foreach ( array(
	'replaced' => "UPDATE wp_free_library_item_versions SET source_type = 'local_file', source_value = 'protected-local://other' WHERE id = 1",
	'retyped'  => "UPDATE wp_free_library_item_versions SET source_type = 'local_file' WHERE id = 1",
	'relinked' => "UPDATE wp_free_library_item_versions SET source_value = '00000000-0000-4000-8000-000000000099' WHERE id = 1",
	'trashed'  => "UPDATE wp_free_library_item_versions SET readiness_status = 'superseded' WHERE id = 1",
	'deleted'  => 'DELETE FROM wp_free_library_item_versions WHERE id = 1',
	'accepted' => 'UPDATE wp_free_library_source_links SET revision = revision + 1 WHERE item_version_id = 1',
	'held'     => "UPDATE wp_free_library_source_links SET link_state = 'held' WHERE item_version_id = 1",
) as $meanwhile => $sql ) {
	$w = new Copy_World();
	$w->source();
	$w->file( 1 );
	$w->files_kept->after_put = static function () use ( $w, $sql ): void {
		$w->db->exec( $sql );
	};
	$outcome                  = $w->copier()->copy( 1, 7, 2000.0 );
	copy_check( $more === $outcome, "a version {$meanwhile} meanwhile is read anew" );
	copy_check( array() === $w->files_kept->kept && 1 === $w->files_kept->discarded && 0 === $GLOBALS['copy_bumps'] && 0 === $w->item_locks, "and what was stored is removed ({$meanwhile})" );
	copy_check( 'deleted' === $meanwhile || in_array( $meanwhile, array( 'replaced', 'retyped' ), true ) === ( 'local_file' === $w->version( 1 )['source_type'] ), 'the version is left as the other change made it' );
}
$w = new Copy_World();
$w->source();
$w->file( 1 );
$w->files_kept->after_put = static function () use ( $w ): void {
	// Another call finished the same copy first.
	$w->db->exec( "UPDATE wp_free_library_source_links SET link_mode = 'copied', revision = 2 WHERE item_version_id = 1" );
};
copy_check( $more === $w->copier()->copy( 1, 7, 2000.0 ) && $copied === $w->copier()->copy( 1, 7, 2000.0 ) && array() === $w->files_kept->kept, 'copied meanwhile: the second file is removed' );
$w = new Copy_World();
$w->source();
$w->file( 1 );
$w->item_locked = true;
copy_check( $more === $w->copier()->copy( 1, 7, 2000.0 ) && array() === $w->files_kept->kept && 1 === count( $w->partials() ), 'an item being changed is left for later, with nothing stored' );
// Private since the copy went to Drive unencrypted.
$w = new Copy_World();
$w->source();
$w->file( 1 );
$w->files_kept->to        = 'google_drive';
$w->files_kept->after_put = static function () use ( $w ): void {
	$w->db->exec( "UPDATE wp_free_library_items SET visibility = 'private' WHERE id = 1" );
};
copy_check( $more === $w->copier()->copy( 1, 7, 2000.0 ) && array() === $w->files_kept->kept, 'an item made private meanwhile refuses the plain Drive file' );

// Stopped at any point between storing and the commit: nothing is lost and nothing is left.
foreach ( array( 'UPDATE wp_free_library_source_links', 'INSERT INTO wp_free_library_source_link_events', 'UPDATE wp_free_library_item_versions', 'UPDATE wp_free_library_version_tocs', 'FROM wp_free_library_version_tocs', 'FOR UPDATE', 'FROM wp_free_library_source_links', 'commit' ) as $point ) {
	$w = new Copy_World();
	$w->source();
	$w->file( 1 );
	$old = ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $w->version( 1 ) );
	$w->insert(
		'version_tocs',
		array(
			'version_id'               => 1,
			'draft_json'               => '[]',
			'draft_content_hash'       => hash( 'sha256', '[]' ),
			'draft_source_fingerprint' => $old,
		)
	);
	$w->files_kept->after_put = static function () use ( $w, $point ): void {
		if ( 'commit' === $point ) {
			$w->db->fail_commit = true;
		} else {
			$w->db->fail = $point;
		}
	};
	$outcome = $w->copier()->copy( 1, 7, 2000.0 );
	copy_check( 'copied' !== $outcome['state'], "stopped at {$point}" );
	copy_check( 'source_object' === $w->version( 1 )['source_type'] && 'in_place' === $w->link( 1 )['link_mode'] && array() === $w->events( 1 ), "the version and link are as before ({$point})" );
	copy_check( $old === $w->db->get_var( 'SELECT draft_source_fingerprint FROM wp_free_library_version_tocs' ), "and the table of contents ({$point})" );
	copy_check( array() === $w->files_kept->kept && 1 === count( $w->partials() ), "nothing stored is left, the download is ({$point})" );
	copy_check( $copied === $w->copier()->copy( 1, 7, 2000.0 ), "and the next call finishes ({$point})" );
}
$w = new Copy_World();
$w->source();
$w->file( 1 );
$w->files_kept->after_put = static function () use ( $w ): void {
	$w->db->lose_commit = true;
};
copy_check( $copied === $w->copier()->copy( 1, 7, 2000.0 ) && 1 === count( $w->files_kept->kept ), 'a commit whose answer was lost keeps the file the version names' );

$w = new Copy_World();
$w->source();
$w->file( 1 );
$w->files_kept->after_put = static function () use ( $w ): void {
	$w->db->reconnect = true;
};
copy_check( 'copied' !== $w->copier()->copy( 1, 7, 2000.0 )['state'] && 'source_object' === $w->version( 1 )['source_type'] && array() === $w->files_kept->kept, 'a commit that WordPress repeats on a new connection saves nothing and does not count' );
copy_check( $copied === $w->copier()->copy( 1, 7, 2000.0 ) && 1 === count( $w->files_kept->kept ), 'and the next call finishes' );

// A source is marked for removal and its password forgotten together, or neither, wherever the connection is lost.
foreach ( array( 'UPDATE wp_free_library_catalogue_sources', 'UPDATE wp_free_library_source_configurations', 'DELETE FROM wp_free_library_source_secrets' ) as $lost ) {
	$w = new Copy_World();
	foreach ( array( 'catalogue_sources', 'source_configurations', 'source_secrets' ) as $table ) {
		$w->db->exec( "DROP TABLE IF EXISTS wp_free_library_{$table}" );
	}
	$w->db->exec( 'CREATE TABLE wp_free_library_catalogue_sources (id INTEGER, source_uuid VARCHAR(36), configuration_ref VARCHAR(80), configuration_generation INTEGER, enabled INTEGER, readiness_state VARCHAR(40), readiness_code VARCHAR(40), revision INTEGER, updated_by INTEGER, updated_at VARCHAR(20))' );
	$w->db->exec( 'CREATE TABLE wp_free_library_source_configurations (source_uuid VARCHAR(36), configuration_ref VARCHAR(80), configuration_generation INTEGER)' );
	$w->db->exec( 'CREATE TABLE wp_free_library_source_secrets (source_uuid VARCHAR(36))' );
	$w->db->exec( "INSERT INTO wp_free_library_catalogue_sources VALUES (1, '" . Copy_World::SOURCE . "', 'ref', 1, 1, 'ready', 'ready', 1, 1, '')" );
	$w->db->exec( "INSERT INTO wp_free_library_source_configurations VALUES ('" . Copy_World::SOURCE . "', 'ref', 1)" );
	$w->db->exec( "INSERT INTO wp_free_library_source_secrets VALUES ('" . Copy_World::SOURCE . "')" );
	$holds           = static fn(): array => array_map(
		static fn( string $sql ): string => (string) current( (array) $w->db->get_row( $sql, ARRAY_A ) ),
		array( 'SELECT readiness_state FROM wp_free_library_catalogue_sources', 'SELECT configuration_generation FROM wp_free_library_source_configurations', 'SELECT COUNT(*) AS n FROM wp_free_library_source_secrets' )
	);
	$w->db->lose_at = $lost;
	copy_check( 'failed' === $w->removal->mark( Copy_World::SOURCE, 7 ) && '' === $w->db->lose_at && array( 'ready', '1', '1' ) === $holds(), "nothing of a removal is left when the connection is lost at: {$lost}" );
	copy_check( 'ok' === $w->removal->mark( Copy_World::SOURCE, 7 ) && array( 'quarantined', '2', '0' ) === $holds(), "and the next try does all of it: {$lost}" );
}

// When the way back fails too, nobody knows what the database holds.
$w = new Copy_World();
$w->source();
$w->file( 1 );
$w->files_kept->after_put = static function () use ( $w ): void {
	$w->db->fail          = 'UPDATE wp_free_library_item_versions';
	$w->db->fail_rollback = true;
};
copy_check( 'failed' === $w->copier()->copy( 1, 7, 2000.0 )['state'] && 1 === count( $w->files_kept->kept ), 'a way back that failed keeps the stored file' );

$w = new Copy_World();
$w->source();
$w->file( 1 );
$w->files_kept->after_put = static function () use ( $w ): void {
	$w->db->fail_commit   = true;
	$w->db->fail_rollback = true;
};
copy_check( 'failed' === $w->copier()->copy( 1, 7, 2000.0 )['state'] && 1 === count( $w->files_kept->kept ), 'a commit that failed and may still be open is not taken for one that was made' );

// Working files older than two days are swept.
$w = new Copy_World();
$w->source();
$w->file( 1 );
$w->copier()->copy( 1, 7, 2000.0 );
touch( $w->base . '/copying/9-old.part', 1000 - Free_Library_Copy_Into_Library::STALE_SECONDS - 10 );
touch( $w->base . '/copying/9-new.part', 1000 - 60 );
$w->locked = true;
$w->copier()->sweep();
copy_check( 2 === count( $w->partials() ), 'one that is being copied is not swept' );
$w->locked = false;
$w->copier()->sweep();
copy_check( array( '9-new.part' ) === $w->partials(), 'old working files are swept, newer ones stay' );

// The link store's operations.
$w = new Copy_World();
$w->source();
$w->file( 1 );
$w->file( 2, array( 'state' => 'held' ) );
$failure = $w->links->copy_failed( array( 'link_uuid' => $w->link( 1 )['link_uuid'], 'expected_revision' => 1, 'reason_code' => 'unavailable', 'actor' => 7 ) );
copy_check( 'ok' === $failure['state'] && 'in_place' === $w->link( 1 )['link_mode'] && 'current' === $w->link( 1 )['link_state'] && 2 === $w->link( 1 )['revision'], 'a failure leaves the link as it is' );
copy_check( 'unavailable' === $w->db->get_var( "SELECT reason_code FROM wp_free_library_source_link_events WHERE event_kind = 'copy_failed'" ), 'with its reason on the event' );
copy_check( 'failed' === $w->links->copy_failed( array( 'link_uuid' => $w->link( 1 )['link_uuid'], 'expected_revision' => 2, 'reason_code' => 'Not a code', 'actor' => 7 ) )['state'], 'a reason is a code' );
copy_check( 'conflict' === $w->links->mark_copied( array( 'link_uuid' => $w->link( 2 )['link_uuid'], 'expected_revision' => 1, 'actor' => 7 ) )['state'], 'a held link is not turned' );
copy_check( 'ok' === $w->links->mark_copied( array( 'link_uuid' => $w->link( 1 )['link_uuid'], 'expected_revision' => 2, 'actor' => 7 ) )['state'], 'outside a transaction it has its own' );
copy_check( 'conflict' === $w->links->mark_copied( array( 'link_uuid' => $w->link( 1 )['link_uuid'], 'expected_revision' => 3, 'actor' => 7 ) )['state'], 'a copy is not copied again' );
copy_check( true === $w->links->any_copied( array( 2, 1 ) ) && false === $w->links->any_copied( array( 2 ) ) && false === $w->links->any_copied( array() ), 'which versions were copied' );

// Reconciliation: a copied link follows a moved file and is otherwise left alone.
$w = new Copy_World();
$w->source();
foreach ( array( 1, 2, 3, 4, 5 ) as $file ) {
	$w->file( $file );
}
$w->copier()->copy( 1, 7, 2000.0 );
$w->copier()->copy( 2, 7, 2000.0 );
$w->copier()->copy( 3, 7, 2000.0 );
$reconcile = new Free_Library_Source_Reconciliation_Store( $w->db, 'wp_', $w->verify );
// 1 and 4 moved; 2 and 5 went; 3 changed.
foreach ( array( 1 => 11, 4 => 14 ) as $from => $to ) {
	$row = $w->db->get_row( "SELECT * FROM wp_free_library_source_objects WHERE id = {$from}", 'ARRAY_A' );
	$row = array_merge(
		$row,
		array(
			'id'                  => $to,
			'object_uuid'         => sprintf( '30000000-0000-4000-8000-%012d', $to ),
			'locator_ref'         => "shelf/moved-{$to}.pdf",
			'locator_fingerprint' => hash( 'sha256', "moved {$to}" ),
		),
		$w->db->server ? array( 'identity_fingerprint' => hash( 'sha256', "moved {$to}" ) ) : array()
	);
	$w->insert( 'source_objects', $row );
	$w->insert(
		'source_object_analyses',
		array(
			'source_object_id'     => $to,
			'source_id'            => 1,
			'observation_revision' => 1,
			'analyser_version'     => Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION,
			'state'                => 'done',
			'size_bytes'           => (int) $w->link( $from )['accepted_evidence']['size_bytes'],
			'sample_fingerprint'   => $w->link( $from )['accepted_evidence']['sample_fingerprint'],
			'full_hash'            => $w->link( $from )['accepted_evidence']['full_hash'],
		)
	);
}
$w->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'missing' WHERE id IN (1, 2, 4, 5)" );
$w->db->exec( "UPDATE wp_free_library_source_objects SET size_bytes = 7, etag_fingerprint = '" . str_repeat( 'f', 64 ) . "' WHERE id = 3" );
$w->insert(
	'source_scan_sessions',
	array(
		'source_id'       => 1,
		'lifecycle_state' => 'completed',
		'created_at'      => '2026-01-02 00:00:00',
		'completed_at'    => '2026-01-02 01:00:00',
	)
);
$lost = $reconcile->lost_links( Copy_World::SOURCE, 0, 100 );
copy_check( 'ok' === $lost['state'], 'lost links are read' );
$targets = array();
foreach ( $lost['links'] as $row ) {
	$targets[ $row['link_uuid'] ] = $row['target']['object_id'] ?? null;
}
ksort( $targets );
copy_check( array( 11, 14, null ) === array_values( $targets ) && array( $w->link( 1 )['link_uuid'], $w->link( 4 )['link_uuid'], $w->link( 5 )['link_uuid'] ) === array_keys( $targets ), 'a copy is followed where it moved, so that it is not offered again, and not marked missing' );
$changed = $reconcile->changed_links( Copy_World::SOURCE, 0, 100 );
copy_check( 'ok' === $changed['state'] && array() === $changed['links'], 'a changed source file says nothing of a copy' );
$w->db->exec( "UPDATE wp_free_library_source_links SET link_state = 'missing' WHERE item_version_id IN (2, 5)" );
$summary = $reconcile->summary( Copy_World::SOURCE );
copy_check( 'ok' === $summary['state'] && 1 === ( $summary['gone'] ?? $summary['links']['gone'] ?? null ), 'the summary of the source too' );
$page = $reconcile->list_page( array( 'source_uuid' => null, 'state' => null, 'page' => 1, 'per_page' => 50 ) );
copy_check( array( 'gone' => 1, 'changed' => 0 ) === $page['counts'], 'the counts of lost files leave copies out' );
copy_check( 'ok' === $page['state'] && 1 === $page['total'] && 5 === $page['rows'][0]['version_id'], 'and so do the lists' );
$read = $reconcile->read( array( $w->link( 2 )['link_uuid'], $w->link( 5 )['link_uuid'] ) );
copy_check( 'ok' === $read['state'] && 1 === count( $read['rows'] ), 'and nothing to accept' );

// Removal: copied items lose no file, and a draft with a copy is never taken back.
$w = new Copy_World();
$w->source();
$w->file( 1, array( 'status' => 'draft' ) );
$w->file( 2, array( 'status' => 'draft' ) );
$w->file( 3 );
$w->file( 4 );
$w->draft( 1, array( 1 ) );
$w->draft( 2, array( 2 ) );
$before = $w->removal->counts( Copy_World::SOURCE, false );
$w->copier()->copy( 1, 7, 2000.0 );
$w->copier()->copy( 3, 7, 2000.0 );
$after = $w->removal->counts( Copy_World::SOURCE, false );
copy_check( 2 === $before['drafts'] && 2 === $before['published'] && 1 === $after['drafts'] && 1 === $after['published'] && 0 === $after['others'], 'copied items are not counted as losing a file' );
copy_check( array( 2 => true ) === $w->removal->untouched_drafts( 1 ), 'a draft with a copied file counts as edited' );

// What a source has to copy.
$totals = $w->store->totals( 1 );
copy_check( 1 === $totals['files'] && 2 === $totals['copied'] && 1 === $totals['left_out'] && 0 === $totals['waiting'] && 0 === $totals['unsized'] && $totals['bytes'] === filesize( $w->path( 4 ) ), 'totals leave untouched drafts and copies out' );
$w->file( 5, array( 'state' => 'held' ) );
$w->file( 6 );
$w->db->exec( 'UPDATE wp_free_library_source_links SET accepted_size_bytes = NULL WHERE item_version_id = 6' );
$w->db->exec( 'UPDATE wp_free_library_source_objects SET size_bytes = NULL WHERE id = 6' );
$w->file( 7 );
$w->db->exec( "UPDATE wp_free_library_item_versions SET readiness_status = 'superseded' WHERE id = 7" );
$totals = $w->store->totals( 1 );
copy_check( 2 === $totals['files'] && 1 === $totals['waiting'] && 1 === $totals['unsized'] && $totals['bytes'] === filesize( $w->path( 4 ) ), 'held files wait, unknown sizes are said, superseded versions are no files' );
copy_check( array( 4 ) === $w->store->next_files( 1, 0, 1 ) && 4 === $w->store->next_files( 1, 0, 50 )[0], 'the next file is the oldest link that is left' );
$w->links->copy_failed( array( 'link_uuid' => $w->link( 4 )['link_uuid'], 'expected_revision' => 1, 'reason_code' => 'missing', 'actor' => 7 ) );
copy_check( array( 6 ) === $w->store->next_files( 1, 0, 1 ) && array( 4 ) === $w->store->next_files( 1, $w->store->last_event(), 1 ), 'a failed file is passed over until a new run' );
copy_check( array( 'missing' => 1 ) === $w->store->failures( 1, 0 ) && array() === $w->store->failures( 1, $w->store->last_event() ), 'failures are those of the run' );
$w->copier()->copy( 4, 7, 2000.0 );
copy_check( array() === $w->store->failures( 1, 0 ), 'a file that was copied after all is not a failure' );

// Two copies of the same content, and one file they could be found in: it is followed by one of them.
$w = new Copy_World();
$w->source();
$w->file( 1 );
$w->file( 2, array( 'content' => file_get_contents( $w->path( 1 ) ) ) );
$w->copier()->copy( 1, 7, 2000.0 );
$w->copier()->copy( 2, 7, 2000.0 );
$w->insert(
	'source_scan_sessions',
	array(
		'source_id'       => 1,
		'lifecycle_state' => 'completed',
		'created_at'      => '2026-01-02 00:00:00',
		'completed_at'    => '2026-01-02 01:00:00',
	)
);
$row = $w->db->get_row( 'SELECT * FROM wp_free_library_source_objects WHERE id = 1', 'ARRAY_A' );
$w->insert(
	'source_objects',
	array_merge(
		$row,
		array(
			'id'                  => 11,
			'object_uuid'         => '30000000-0000-4000-8000-000000000011',
			'locator_ref'         => 'shelf/moved.pdf',
			'locator_fingerprint' => hash( 'sha256', 'moved' ),
		),
		$w->db->server ? array( 'identity_fingerprint' => hash( 'sha256', 'moved' ) ) : array()
	)
);
$w->insert(
	'source_object_analyses',
	array(
		'source_object_id'     => 11,
		'source_id'            => 1,
		'observation_revision' => 1,
		'analyser_version'     => Free_Library_Source_Object_Analysis_Store::ANALYSER_VERSION,
		'state'                => 'done',
		'size_bytes'           => (int) $w->link( 1 )['accepted_evidence']['size_bytes'],
		'sample_fingerprint'   => $w->link( 1 )['accepted_evidence']['sample_fingerprint'],
		'full_hash'            => $w->link( 1 )['accepted_evidence']['full_hash'],
	)
);
$w->db->exec( "UPDATE wp_free_library_source_objects SET observation_state = 'missing' WHERE id IN (1, 2)" );
$lost = ( new Free_Library_Source_Reconciliation_Store( $w->db, 'wp_', $w->verify ) )->lost_links( Copy_World::SOURCE, 0, 100 );
copy_check( 1 === count( $lost['links'] ) && 11 === $lost['links'][0]['target']['object_id'], 'the other copy is not marked missing' );

copy_check( null === ( function () use ( $w ) { $w->db->fail = 'COUNT(*) AS files'; return $w->store->totals( 1 ); } )(), 'a failed read is not nothing' );

echo 'PASS: copying a file into the Library (' . $GLOBALS['copy_checks'] . " checks)\n";
