<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

function private_sqlite_state_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

$class_path = dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-private-sqlite-spool-state.php';

if ( in_array( '--missing-capability', $argv, true ) ) {
	require_once $class_path;
	$missing_capability = new Free_Library_Private_Sqlite_Spool_State( '/tmp/free-library-readiness-missing-root', 0, 1, 1 );
	$missing_result = $missing_capability->readiness();
	private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $missing_result ) && 'unavailable' === $missing_result['state'] && 'unsupported_environment' === $missing_result['reason_code'], 'A deployment without PDO SQLite/open-flag support must return the exact finite unavailable readiness envelope.' );
	fwrite( STDOUT, "Missing capability readiness test passed.\n" );
	exit( 0 );
}

if ( ! extension_loaded( 'pdo_sqlite' ) ) {
	fwrite( STDOUT, "SKIP: pdo_sqlite is unavailable.\n" );
	exit( 0 );
}

$source     = file_get_contents( $class_path );
private_sqlite_state_assert( false !== $source, 'The private SQLite spool state declaration must be readable.' );
private_sqlite_state_assert( false === strpos( $source, 'add_action(' ) && false === strpos( $source, 'add_filter(' ), 'The private SQLite spool state must not register runtime hooks.' );
private_sqlite_state_assert( false === strpos( $source, 'proc_open(' ) && false === strpos( $source, 'shell_exec(' ), 'The private SQLite spool state must not execute a process.' );
require_once $class_path;

// -n alone cannot remove PDO SQLite when it is compiled into the interpreter.
$capability_process = proc_open(
	array( PHP_BINARY, '-n', '-d', 'disable_classes=PDO', __FILE__, '--missing-capability' ),
	array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ),
	$capability_pipes
);
private_sqlite_state_assert( is_resource( $capability_process ), 'The missing-capability readiness child must start.' );
$capability_stdout = stream_get_contents( $capability_pipes[1] );
$capability_stderr = stream_get_contents( $capability_pipes[2] );
fclose( $capability_pipes[1] );
fclose( $capability_pipes[2] );
$capability_exit = proc_close( $capability_process );
private_sqlite_state_assert( 0 === $capability_exit && "Missing capability readiness test passed.\n" === $capability_stdout && '' === $capability_stderr, 'Missing PDO SQLite/open-flag capability must fail closed without diagnostic leakage.' );

$reflection = new ReflectionClass( 'Free_Library_Private_Sqlite_Spool_State' );
private_sqlite_state_assert( $reflection->isFinal(), 'The private SQLite spool state must remain final.' );
$state_names_method = $reflection->getMethod( 'state_names_match' );
$state_names_lines = array_slice( file( $class_path ), $state_names_method->getStartLine() - 1, $state_names_method->getEndLine() - $state_names_method->getStartLine() + 1 );
private_sqlite_state_assert( false === strpos( implode( '', $state_names_lines ), 'COUNT(*)' ), 'Ordinary load validation must not execute a full aggregate query after listing completion.' );
private_sqlite_state_assert( false === strpos( $source, 'SELECT COUNT(*) FROM names WHERE name <=' ), 'Private cursor validation must never use prefix-count rank queries.' );
private_sqlite_state_assert( false !== strpos( $source, 'WHERE name > :after ORDER BY name LIMIT 100' ) && false !== strpos( $source, 'SELECT 1 FROM names WHERE name > :name LIMIT 1' ), 'Resume checkpoints must use bounded successor/keyset queries.' );

$root = sys_get_temp_dir() . '/free-library-private-sqlite-state-' . bin2hex( random_bytes( 8 ) );
private_sqlite_state_assert( mkdir( $root, 0700 ), 'A dedicated private test root must be created.' );

$readiness_proof_calls    = 0;
$readiness_mutation_calls = 0;
$readiness_mutation       = static function ( mixed ...$arguments ) use ( &$readiness_mutation_calls ): bool {
	++$readiness_mutation_calls;
	return false;
};
$readiness_state = new Free_Library_Private_Sqlite_Spool_State(
	$root,
	posix_geteuid(),
	1000,
	10,
	64,
	null,
	static function ( string $path ) use ( &$readiness_proof_calls ): bool {
		++$readiness_proof_calls;
		return true;
	},
	array(
		'mkdir'           => $readiness_mutation,
		'chmod'           => $readiness_mutation,
		'fopen'           => $readiness_mutation,
		'fclose'          => $readiness_mutation,
		'fflush'          => $readiness_mutation,
		'fsync'           => $readiness_mutation,
		'unlink'          => $readiness_mutation,
		'rename'          => $readiness_mutation,
		'fsync_directory' => $readiness_mutation,
	)
);
private_sqlite_state_assert( 0 === $readiness_proof_calls && 0 === $readiness_mutation_calls, 'Constructing a readiness probe must remain pure.' );
$readiness = $readiness_state->readiness();
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $readiness ) && 'ready' === $readiness['state'] && 'accepted' === $readiness['reason_code'], 'A pre-existing owner-only local root with SQLite support must return the exact ready envelope.' );
private_sqlite_state_assert( $readiness_proof_calls > 0 && 0 === $readiness_mutation_calls, 'Readiness must prove the root without mkdir, write, file-open, or other filesystem mutation calls.' );
$readiness_entries = scandir( $root );
private_sqlite_state_assert( is_array( $readiness_entries ) && array( '.', '..' ) === $readiness_entries, 'Readiness must not create a child or database.' );

$public_readiness_root = $root . '-public';
$source_readiness_root = $root . '-source';
private_sqlite_state_assert( mkdir( $public_readiness_root, 0755 ) && mkdir( $source_readiness_root, 0750 ), 'Separate public and source readiness roots must be created.' );
$proofs_before_exclusions = $readiness_proof_calls;
$separate_readiness = $readiness_state->readiness( array( $public_readiness_root, $source_readiness_root ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $separate_readiness ) && 'ready' === $separate_readiness['state'] && 'accepted' === $separate_readiness['reason_code'], 'Separate public and source roots must be accepted as non-overlapping exclusions.' );
private_sqlite_state_assert( $readiness_proof_calls === $proofs_before_exclusions + 2 && 0 === $readiness_mutation_calls, 'Readiness must reprove the private root after proving exclusions without mutation.' );
rmdir( $public_readiness_root );
rmdir( $source_readiness_root );

$equal_readiness = $readiness_state->readiness( array( $root ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $equal_readiness ) && 'unavailable' === $equal_readiness['state'] && 'not_ready' === $equal_readiness['reason_code'], 'An exclusion equal to the private root must fail closed.' );

$nested_readiness_root = $root . '/readiness-nested';
private_sqlite_state_assert( mkdir( $nested_readiness_root, 0700 ), 'A nested readiness root fixture must be created.' );
$nested_readiness = $readiness_state->readiness( array( $nested_readiness_root ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $nested_readiness ) && 'unavailable' === $nested_readiness['state'] && 'not_ready' === $nested_readiness['reason_code'], 'An exclusion nested below the private root must fail closed.' );
rmdir( $nested_readiness_root );

$ancestor_readiness = $readiness_state->readiness( array( sys_get_temp_dir() ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $ancestor_readiness ) && 'unavailable' === $ancestor_readiness['state'] && 'not_ready' === $ancestor_readiness['reason_code'], 'An exclusion that contains the private root must fail closed.' );

$pair_readiness_root = $root . '-pair';
$pair_readiness_child = $pair_readiness_root . '/child';
private_sqlite_state_assert( mkdir( $pair_readiness_root, 0755 ) && mkdir( $pair_readiness_child, 0755 ), 'Overlapping exclusion roots must be created.' );
$pair_readiness = $readiness_state->readiness( array( $pair_readiness_root, $pair_readiness_child ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $pair_readiness ) && 'ready' === $pair_readiness['state'] && 'accepted' === $pair_readiness['reason_code'], 'Nested exclusions that are disjoint from the private root must be accepted.' );
rmdir( $pair_readiness_child );
rmdir( $pair_readiness_root );

$duplicate_readiness_root = $root . '-duplicate';
private_sqlite_state_assert( mkdir( $duplicate_readiness_root, 0755 ), 'A duplicate exclusion root fixture must be created.' );
$duplicate_readiness = $readiness_state->readiness( array( $duplicate_readiness_root, $duplicate_readiness_root ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $duplicate_readiness ) && 'ready' === $duplicate_readiness['state'] && 'accepted' === $duplicate_readiness['reason_code'], 'Duplicate exclusions that are disjoint from the private root must be accepted.' );
rmdir( $duplicate_readiness_root );

$malformed_stat_exclusion = $root . '-malformed-stat';
private_sqlite_state_assert( mkdir( $malformed_stat_exclusion, 0755 ), 'A malformed-stat exclusion root fixture must be created.' );
$malformed_stat_readiness = new Free_Library_Private_Sqlite_Spool_State(
	$root,
	posix_geteuid(),
	1000,
	10,
	64,
	null,
	static function ( string $path ): bool { return true; },
	array(
		'lstat' => static function ( string $path ) use ( $malformed_stat_exclusion ) {
			$stat = @lstat( $path );
			if ( $path === $malformed_stat_exclusion && is_array( $stat ) ) {
				$stat['mode'] = '040755';
			}
			return $stat;
		},
	)
);
$malformed_stat_result = $malformed_stat_readiness->readiness( array( $malformed_stat_exclusion ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $malformed_stat_result ) && 'unavailable' === $malformed_stat_result['state'] && 'not_ready' === $malformed_stat_result['reason_code'], 'An exclusion with a malformed stat mode must fail closed.' );
rmdir( $malformed_stat_exclusion );

$invalid_readiness = $readiness_state->readiness( array( 'relative/readiness-root' ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $invalid_readiness ) && 'unavailable' === $invalid_readiness['state'] && 'not_ready' === $invalid_readiness['reason_code'], 'A non-absolute exclusion must fail closed.' );

$missing_exclusion = $root . '-missing';
$missing_exclusion_result = $readiness_state->readiness( array( $missing_exclusion ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $missing_exclusion_result ) && 'unavailable' === $missing_exclusion_result['state'] && 'not_ready' === $missing_exclusion_result['reason_code'], 'A missing exclusion root must fail closed.' );

$malformed_exclusion = $root . '-file';
private_sqlite_state_assert( false !== file_put_contents( $malformed_exclusion, 'not a directory' ), 'A malformed exclusion root fixture must be created.' );
$malformed_exclusion_result = $readiness_state->readiness( array( $malformed_exclusion ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $malformed_exclusion_result ) && 'unavailable' === $malformed_exclusion_result['state'] && 'not_ready' === $malformed_exclusion_result['reason_code'], 'A non-directory exclusion root must fail closed.' );
unlink( $malformed_exclusion );

$symlink_exclusion_target = $root . '-symlink-target';
$symlink_exclusion = $root . '-symlink';
private_sqlite_state_assert( mkdir( $symlink_exclusion_target, 0755 ) && symlink( $symlink_exclusion_target, $symlink_exclusion ), 'A symlink exclusion root fixture must be created.' );
$symlink_exclusion_result = $readiness_state->readiness( array( $symlink_exclusion ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $symlink_exclusion_result ) && 'unavailable' === $symlink_exclusion_result['state'] && 'not_ready' === $symlink_exclusion_result['reason_code'], 'A symlink exclusion root must fail closed.' );
unlink( $symlink_exclusion );
rmdir( $symlink_exclusion_target );

$drift_exclusion = $root . '-drift';
private_sqlite_state_assert( mkdir( $drift_exclusion, 0755 ), 'A drifting exclusion root fixture must be created.' );
$drift_exclusion_lstat_calls = 0;
$drift_readiness = new Free_Library_Private_Sqlite_Spool_State(
	$root,
	posix_geteuid(),
	1000,
	10,
	64,
	null,
	static function ( string $path ): bool { return true; },
	array(
		'lstat' => static function ( string $path ) use ( $drift_exclusion, &$drift_exclusion_lstat_calls ) {
			$stat = @lstat( $path );
			if ( $path === $drift_exclusion && is_array( $stat ) ) {
				++$drift_exclusion_lstat_calls;
				if ( $drift_exclusion_lstat_calls >= 3 ) {
					$stat['ino'] = (int) $stat['ino'] + 1;
				}
			}
			return $stat;
		},
	)
);
$drift_exclusion_result = $drift_readiness->readiness( array( $drift_exclusion ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $drift_exclusion_result ) && 'unavailable' === $drift_exclusion_result['state'] && 'not_ready' === $drift_exclusion_result['reason_code'], 'An exclusion whose identity drifts during proof must fail closed.' );
rmdir( $drift_exclusion );

$too_many_exclusions = $readiness_state->readiness( array_fill( 0, 65, $root . '-not-created' ) );
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $too_many_exclusions ) && 'unavailable' === $too_many_exclusions['state'] && 'not_ready' === $too_many_exclusions['reason_code'], 'More than 64 exclusions must fail closed before any path proof.' );
private_sqlite_state_assert( 0 === $readiness_mutation_calls, 'All exclusion readiness paths must remain free of mutation calls.' );

$spool_ref = 'spool_v1_123e4567-e89b-42d3-a456-426614174000';
$absent_child = $root . '/' . substr( $spool_ref, 9 );
private_sqlite_state_assert( ! file_exists( $absent_child ) && ! is_dir( $absent_child ), 'The absent spool child must not exist before read-only inspection.' );
$absent_inspect = $readiness_state->inspect( $spool_ref );
private_sqlite_state_assert( array( 'state', 'reason_code', 'progress' ) === array_keys( $absent_inspect ) && 'failed' === $absent_inspect['state'] && 'not_found' === $absent_inspect['reason_code'] && null === $absent_inspect['progress'], 'Public inspection must distinguish an absent generated child with a finite not-found result.' );
$absent_precondition = array( 'spool_ref' => $spool_ref, 'revision' => 1, 'state_fingerprint' => str_repeat( 'a', 64 ), 'actor_id' => 7 );
$absent_producer_inspect = $readiness_state->inspect_for_producer( $absent_precondition );
private_sqlite_state_assert( array( 'state', 'reason_code', 'progress' ) === array_keys( $absent_producer_inspect ) && 'failed' === $absent_producer_inspect['state'] && 'not_found' === $absent_producer_inspect['reason_code'] && null === $absent_producer_inspect['progress'], 'Trusted producer inspection must distinguish an absent generated child without exposing private state.' );
private_sqlite_state_assert( 0 === $readiness_mutation_calls && ! file_exists( $absent_child ) && ! file_exists( $absent_child . '/lock' ) && ! file_exists( $absent_child . '/state.sqlite' ), 'Absent inspection must not create a child, lock, or database.' );

$missing_readiness_root = $root . '/readiness-missing';
$missing_readiness = new Free_Library_Private_Sqlite_Spool_State( $missing_readiness_root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; } );
$missing_readiness_result = $missing_readiness->readiness();
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $missing_readiness_result ) && 'unavailable' === $missing_readiness_result['state'] && 'not_ready' === $missing_readiness_result['reason_code'], 'A missing private root must fail closed with the finite not-ready envelope.' );

$malformed_readiness_root = $root . '/readiness-file';
private_sqlite_state_assert( false !== file_put_contents( $malformed_readiness_root, 'not a directory' ), 'A malformed readiness root fixture must be created.' );
$malformed_readiness = new Free_Library_Private_Sqlite_Spool_State( $malformed_readiness_root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; } );
$malformed_readiness_result = $malformed_readiness->readiness();
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $malformed_readiness_result ) && 'unavailable' === $malformed_readiness_result['state'] && 'not_ready' === $malformed_readiness_result['reason_code'], 'A non-directory private root must fail closed without details.' );
unlink( $malformed_readiness_root );

$symlink_target = $root . '/readiness-target';
$symlink_root   = $root . '/readiness-symlink';
private_sqlite_state_assert( mkdir( $symlink_target, 0700 ) && symlink( $symlink_target, $symlink_root ), 'A symlink readiness fixture must be created.' );
$symlink_readiness = new Free_Library_Private_Sqlite_Spool_State( $symlink_root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; } );
$symlink_readiness_result = $symlink_readiness->readiness();
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $symlink_readiness_result ) && 'unavailable' === $symlink_readiness_result['state'] && 'not_ready' === $symlink_readiness_result['reason_code'], 'A symlink private root must fail closed.' );
unlink( $symlink_root );
rmdir( $symlink_target );

$mode_readiness_root = $root . '/readiness-mode';
private_sqlite_state_assert( mkdir( $mode_readiness_root, 0700 ) && chmod( $mode_readiness_root, 0750 ), 'A mode-drift readiness fixture must be created.' );
$mode_readiness = new Free_Library_Private_Sqlite_Spool_State( $mode_readiness_root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; } );
$mode_readiness_result = $mode_readiness->readiness();
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $mode_readiness_result ) && 'unavailable' === $mode_readiness_result['state'] && 'not_ready' === $mode_readiness_result['reason_code'], 'A non-0700 private root must fail closed.' );
chmod( $mode_readiness_root, 0700 );
rmdir( $mode_readiness_root );

$owner_readiness_root = $root . '/readiness-owner';
private_sqlite_state_assert( mkdir( $owner_readiness_root, 0700 ), 'An owner-drift readiness fixture must be created.' );
$owner_readiness = new Free_Library_Private_Sqlite_Spool_State(
	$owner_readiness_root,
	posix_geteuid(),
	1000,
	10,
	64,
	null,
	static function ( string $path ): bool { return true; },
	array(
		'lstat' => static function ( string $path ) use ( $owner_readiness_root ) {
			$stat = @lstat( $path );
			if ( $path === $owner_readiness_root && is_array( $stat ) ) {
				$stat['uid'] = posix_geteuid() + 1;
			}
			return $stat;
		},
	)
);
$owner_readiness_result = $owner_readiness->readiness();
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $owner_readiness_result ) && 'unavailable' === $owner_readiness_result['state'] && 'not_ready' === $owner_readiness_result['reason_code'], 'A private root with the wrong service owner must fail closed.' );
rmdir( $owner_readiness_root );

$nonlocal_readiness = new Free_Library_Private_Sqlite_Spool_State( $root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return false; } );
$nonlocal_readiness_result = $nonlocal_readiness->readiness();
private_sqlite_state_assert( array( 'state', 'reason_code' ) === array_keys( $nonlocal_readiness_result ) && 'unavailable' === $nonlocal_readiness_result['state'] && 'not_ready' === $nonlocal_readiness_result['reason_code'], 'A root rejected by the local-filesystem proof must fail closed.' );

$identity  = array(
	'scan_ref'                       => 'scan_v1_abcdefgh',
	'spool_ref'                      => $spool_ref,
	'source_uuid'                    => '123e4567-e89b-42d3-a456-426614174000',
	'configuration_generation'       => 1,
	'directory_fingerprint'          => str_repeat( 'a', 64 ),
	'directory_identity_fingerprint' => str_repeat( 'b', 64 ),
	'actor_id'                       => 7,
	'entry_quota'                    => 10,
	'byte_quota'                     => 100,
	'spool_revision'                 => 1,
);
$state = new Free_Library_Private_Sqlite_Spool_State( $root, posix_geteuid(), 1000, 10, 64, static function (): string { return '2026-08-26 12:00:00'; }, static function ( string $path ): bool { return true; }, array( 'fsync_directory' => static function ( string $path ): bool { return true; } ) );

$created = $state->create( $identity );
private_sqlite_state_assert( 'ok' === $created['state'] && 'created' === $created['progress']['stage'], 'Creating a private operation must return redacted created progress.' );
private_sqlite_state_assert( ! array_key_exists( 'source_uuid', $created['progress'] ), 'Public progress must not expose immutable source identity.' );
$created_database = $root . '/' . substr( $spool_ref, 9 ) . '/state.sqlite';
$reopened = new PDO( 'sqlite:' . $created_database );
$reopened_user_version = $reopened->query( 'PRAGMA user_version' )->fetchColumn();
$reopened_max_page_count = $reopened->query( 'PRAGMA max_page_count' )->fetchColumn();
unset( $reopened );
private_sqlite_state_assert( 2 === $reopened_user_version, 'The private SQLite payload shape must reject c.2a scratch through user version 2.' );
private_sqlite_state_assert( is_int( $reopened_max_page_count ) && $reopened_max_page_count > 1000, 'The supported SQLite build resets max_page_count on a raw reopen; operational opens must reapply their bounded execution ceiling after schema proof.' );
$again = $state->create( $identity );
private_sqlite_state_assert( 'ok' === $again['state'] && $created['progress'] === $again['progress'], 'An identical create must replay current redacted progress.' );
$changed_identity = $identity;
$changed_identity['actor_id'] = 8;
private_sqlite_state_assert( 'conflict' === $state->create( $changed_identity )['state'], 'The actor must be immutable for a private producer operation.' );

$pre = array( 'spool_ref' => $spool_ref, 'revision' => $created['progress']['revision'], 'state_fingerprint' => $created['progress']['state_fingerprint'], 'actor_id' => 7 );
$created_private = $state->inspect_for_producer( $pre );
private_sqlite_state_assert( array( 'state', 'reason_code', 'private_state' ) === array_keys( $created_private ) && 'ok' === $created_private['state'] && 'accepted' === $created_private['reason_code'], 'Trusted producer inspection must return its exact three-key success envelope.' );
private_sqlite_state_assert( array( 'scan_ref', 'spool_ref', 'source_uuid', 'configuration_generation', 'directory_fingerprint', 'directory_identity_fingerprint', 'actor_id', 'entry_quota', 'byte_quota', 'spool_revision', 'stage', 'revision', 'entry_count', 'byte_count', 'next_ordinal', 'previous_revision', 'previous_state_fingerprint', 'sequence_cursor', 'ingestion_cursor', 'sequence_fingerprint', 'ingestion_sequence_fingerprint', 'manifest_fingerprint', 'created_at', 'updated_at', 'state_fingerprint' ) === array_keys( $created_private['private_state'] ), 'Trusted producer inspection must return the exact complete private state shape.' );
private_sqlite_state_assert( $identity['source_uuid'] === $created_private['private_state']['source_uuid'] && null === $created_private['private_state']['sequence_cursor'] && null === $created_private['private_state']['ingestion_cursor'] && null === $created_private['private_state']['sequence_fingerprint'] && null === $created_private['private_state']['ingestion_sequence_fingerprint'], 'Trusted producer inspection must expose immutable identity and initial private cursors only in-process.' );
private_sqlite_state_assert( ! array_key_exists( 'private_state', $state->inspect( $spool_ref ) ) && ! array_key_exists( 'source_uuid', $state->inspect( $spool_ref )['progress'] ), 'Public inspection must remain redacted.' );
$missing_precondition = $pre;
unset( $missing_precondition['actor_id'] );
private_sqlite_state_assert( 'invalid_request' === $state->inspect_for_producer( $missing_precondition )['reason_code'], 'Trusted producer inspection must require the exact precondition keys.' );
$stale_private = $pre;
$stale_private['state_fingerprint'] = str_repeat( 'd', 64 );
$stale_result = $state->inspect_for_producer( $stale_private );
private_sqlite_state_assert( 'conflict' === $stale_result['state'] && ! array_key_exists( 'private_state', $stale_result ), 'A stale trusted producer inspection must return only the redacted conflict envelope.' );
$wrong_actor_private = $pre;
$wrong_actor_private['actor_id'] = 8;
$wrong_actor_result = $state->inspect_for_producer( $wrong_actor_private );
private_sqlite_state_assert( 'conflict' === $wrong_actor_result['state'] && ! array_key_exists( 'private_state', $wrong_actor_result ), 'An actor-conflicting trusted producer inspection must not disclose private state.' );
$listing = $state->restart_listing( $pre );
private_sqlite_state_assert( 'listing' === $listing['progress']['stage'] && ! array_key_exists( 'private_state', $listing ), 'Listing must start from created state with a redacted mutation result.' );
$pre = array( 'spool_ref' => $spool_ref, 'revision' => $listing['progress']['revision'], 'state_fingerprint' => $listing['progress']['state_fingerprint'], 'actor_id' => 7 );
$names = array( "a", "a\x80", "a\xff", "b", "\xff", "\xff\xff" );
$append = $state->append_listing_names( $pre, $names );
private_sqlite_state_assert( 'ok' === $append['state'] && 6 === $append['progress']['entry_count'], 'A binary listing batch must be stored atomically.' );
$pre = array( 'spool_ref' => $spool_ref, 'revision' => $append['progress']['revision'], 'state_fingerprint' => $append['progress']['state_fingerprint'], 'actor_id' => 7 );
private_sqlite_state_assert( 'conflict' === $state->append_listing_names( $pre, array( 'a' ) )['state'], 'A duplicate binary name must roll back without changing listing state.' );
$listed = $state->complete_listing( $pre );
$lower_ceiling_state = new Free_Library_Private_Sqlite_Spool_State( $root, posix_geteuid(), 1000, 5, 64, null, static function ( string $path ): bool { return true; }, array( 'fsync_directory' => static function ( string $path ): bool { return true; } ) );
private_sqlite_state_assert( 'malformed_state' === $lower_ceiling_state->inspect( $spool_ref )['reason_code'], 'A resumed operation above the current deployment entry ceiling must fail closed.' );
$pre = array( 'spool_ref' => $spool_ref, 'revision' => $listed['progress']['revision'], 'state_fingerprint' => $listed['progress']['state_fingerprint'], 'actor_id' => 7 );
$sequence = $state->begin_sequencing( $pre, str_repeat( 'c', 64 ) );
$pre = array( 'spool_ref' => $spool_ref, 'revision' => $sequence['progress']['revision'], 'state_fingerprint' => $sequence['progress']['state_fingerprint'], 'actor_id' => 7 );
$sequence_started_private = $state->inspect_for_producer( $pre );
private_sqlite_state_assert( str_repeat( 'c', 64 ) === $sequence_started_private['private_state']['sequence_fingerprint'] && str_repeat( 'c', 64 ) === $sequence_started_private['private_state']['ingestion_sequence_fingerprint'], 'Beginning sequencing must seed both rolling fingerprints.' );
$page = $state->sequence_page( $pre );
private_sqlite_state_assert( 'ok' === $page['state'] && $names === $page['names'], 'SQLite BLOB keyset order must equal PHP bytewise order for high bytes and prefixes.' );
private_sqlite_state_assert( ! array_key_exists( 'names', $sequence ), 'Public progress never carries raw private names.' );
private_sqlite_state_assert( 'conflict' === $state->checkpoint_sequence( array( 'spool_ref' => $spool_ref, 'revision' => 1, 'state_fingerprint' => str_repeat( 'd', 64 ), 'actor_id' => 7 ), null, 1, str_repeat( 'c', 64 ) )['state'], 'A stale private CAS must conflict without mutation.' );
private_sqlite_state_assert( 'conflict' === $state->checkpoint_sequence( $pre, 'b', 7, str_repeat( 'c', 64 ) )['state'], 'A forged cursor ordinal must not skip private BLOB keys.' );

$bad_name = $state->append_listing_names( $pre, array( "nul\0name" ) );
private_sqlite_state_assert( 'failed' === $bad_name['state'] && 'invalid_request' === $bad_name['reason_code'], 'NUL names must be rejected before SQLite.' );

$small_root = sys_get_temp_dir() . '/free-library-private-sqlite-small-' . bin2hex( random_bytes( 8 ) );
private_sqlite_state_assert( mkdir( $small_root, 0700 ), 'A quota test root must be created.' );
$small = new Free_Library_Private_Sqlite_Spool_State( $small_root, posix_geteuid(), 8, 1, 4, null, static function ( string $path ): bool { return true; } );
$small_identity = $identity;
$small_identity['entry_quota'] = 1;
private_sqlite_state_assert( 'invalid_request' === $small->create( $identity )['reason_code'], 'Creation must reject a command quota above the active deployment entry ceiling.' );
$small_created = $small->create( $small_identity );
$small_pre = array( 'spool_ref' => $spool_ref, 'revision' => $small_created['progress']['revision'], 'state_fingerprint' => $small_created['progress']['state_fingerprint'], 'actor_id' => 7 );
$small_listing = $small->restart_listing( $small_pre );
$small_pre = array( 'spool_ref' => $spool_ref, 'revision' => $small_listing['progress']['revision'], 'state_fingerprint' => $small_listing['progress']['state_fingerprint'], 'actor_id' => 7 );
private_sqlite_state_assert( 'quota_exceeded' === $small->append_listing_names( $small_pre, array( 'one', 'two' ) )['reason_code'], 'Entry quotas must reject an atomic over-limit listing batch.' );
private_sqlite_state_assert( 'invalid_request' === $small->append_listing_names( $small_pre, array( '12345' ) )['reason_code'], 'Name-byte ceilings must reject before persistence.' );

$spool_dir = $root . '/' . substr( $spool_ref, 9 );
$lock = fopen( $spool_dir . '/lock', 'c+b' );
private_sqlite_state_assert( is_resource( $lock ) && flock( $lock, LOCK_EX | LOCK_NB ), 'The test must acquire the private lock.' );
private_sqlite_state_assert( 'busy' === $state->inspect( $spool_ref )['reason_code'], 'A second operation must fail closed on nonblocking lock contention.' );
flock( $lock, LOCK_UN ); fclose( $lock );

$released = $state->release( array( 'spool_ref' => $spool_ref, 'revision' => $sequence['progress']['revision'], 'state_fingerprint' => $sequence['progress']['state_fingerprint'], 'actor_id' => 7 ) );
private_sqlite_state_assert( 'conflict' === $released['state'], 'Release must be restricted to ready state.' );

$sequence_checkpoint = $state->checkpoint_sequence( $pre, "\xff\xff", 7, str_repeat( 'e', 64 ) );
private_sqlite_state_assert( 'ok' === $sequence_checkpoint['state'], 'A sequence cursor checkpoint must retain only redacted progress.' );
$pre = array( 'spool_ref' => $spool_ref, 'revision' => $sequence_checkpoint['progress']['revision'], 'state_fingerprint' => $sequence_checkpoint['progress']['state_fingerprint'], 'actor_id' => 7 );
$sequence_private = $state->inspect_for_producer( $pre );
private_sqlite_state_assert( 'ok' === $sequence_private['state'] && "\xff\xff" === $sequence_private['private_state']['sequence_cursor'] && str_repeat( 'e', 64 ) === $sequence_private['private_state']['sequence_fingerprint'] && str_repeat( 'c', 64 ) === $sequence_private['private_state']['ingestion_sequence_fingerprint'], 'Sequence checkpoints must retain the ingestion seed while advancing only the final sequence.' );
$manifest = $state->checkpoint_manifest( $pre, 2, str_repeat( 'f', 64 ) );
$pre = array( 'spool_ref' => $spool_ref, 'revision' => $manifest['progress']['revision'], 'state_fingerprint' => $manifest['progress']['state_fingerprint'], 'actor_id' => 7 );
$ingesting = $state->begin_ingestion( $pre );
$pre = array( 'spool_ref' => $spool_ref, 'revision' => $ingesting['progress']['revision'], 'state_fingerprint' => $ingesting['progress']['state_fingerprint'], 'actor_id' => 7 );
$ingestion_page = $state->ingestion_page( $pre );
private_sqlite_state_assert( $names === $ingestion_page['names'], 'Ingestion must start from the private BLOB keyset origin.' );
$ingestion_before_checkpoint = $state->inspect_for_producer( $pre );
private_sqlite_state_assert( str_repeat( 'e', 64 ) === $ingestion_before_checkpoint['private_state']['sequence_fingerprint'] && str_repeat( 'c', 64 ) === $ingestion_before_checkpoint['private_state']['ingestion_sequence_fingerprint'], 'Manifest declaration and ingestion start must retain both rolling fingerprints.' );
$invalid_ingestion_fingerprint = $state->checkpoint_ingestion( $pre, "\xff\xff", 7, 3, str_repeat( 'f', 63 ) );
private_sqlite_state_assert( 'invalid_request' === $invalid_ingestion_fingerprint['reason_code'], 'Ingestion checkpoint must require an exact fingerprint.' );
$reopened_for_replay = new Free_Library_Private_Sqlite_Spool_State( $root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; }, array( 'fsync_directory' => static function ( string $path ): bool { return true; } ) );
$replay_private = $reopened_for_replay->inspect_for_producer( $pre );
private_sqlite_state_assert( 'ok' === $replay_private['state'] && str_repeat( 'c', 64 ) === $replay_private['private_state']['ingestion_sequence_fingerprint'], 'A lost private checkpoint must preserve the prior ingestion rolling sequence for exact append replay after reopen.' );
$ingestion_checkpoint = $state->checkpoint_ingestion( $pre, "\xff\xff", 7, 3, str_repeat( 'e', 64 ) );
private_sqlite_state_assert( 'ok' === $ingestion_checkpoint['state'] && ! array_key_exists( 'private_state', $ingestion_checkpoint ), 'Ingestion checkpoint must atomically advance private state while retaining redacted public progress.' );
$pre = array( 'spool_ref' => $spool_ref, 'revision' => $ingestion_checkpoint['progress']['revision'], 'state_fingerprint' => $ingestion_checkpoint['progress']['state_fingerprint'], 'actor_id' => 7 );
$ingestion_after_checkpoint = $reopened_for_replay->inspect_for_producer( $pre );
private_sqlite_state_assert( 'ok' === $ingestion_after_checkpoint['state'] && str_repeat( 'e', 64 ) === $ingestion_after_checkpoint['private_state']['ingestion_sequence_fingerprint'], 'A successful ingestion checkpoint must persist the next rolling sequence with its cursor and revision.' );
$ready = $state->mark_ready( $pre, 4 );
$pre = array( 'spool_ref' => $spool_ref, 'revision' => $ready['progress']['revision'], 'state_fingerprint' => $ready['progress']['state_fingerprint'], 'actor_id' => 7 );
$release_receipt = $state->inspect_release_for_producer( $pre );
private_sqlite_state_assert( 'ok' === $release_receipt['state'] && 'accepted' === $release_receipt['reason_code'] && is_array( $release_receipt['release_receipt'] ?? null ), 'A ready private spool must expose an exact trusted release receipt.' );
private_sqlite_state_assert( array( 'schema_version', 'release_state', 'spool_ref', 'scan_ref', 'source_uuid', 'configuration_generation', 'directory_fingerprint', 'directory_identity_fingerprint', 'revision', 'state_fingerprint', 'actor_id', 'entry_quota', 'byte_quota', 'entry_count', 'byte_count', 'next_ordinal', 'spool_revision', 'manifest_fingerprint', 'sequence_fingerprint', 'ingestion_sequence_fingerprint', 'created_at', 'updated_at', 'tombstone_fingerprint' ) === array_keys( $release_receipt['release_receipt'] ), 'The trusted release receipt must have an exact finite binding shape.' );
private_sqlite_state_assert( 'ready' === $release_receipt['release_receipt']['release_state'] && 'scan_v1_abcdefgh' === $release_receipt['release_receipt']['scan_ref'] && '123e4567-e89b-42d3-a456-426614174000' === $release_receipt['release_receipt']['source_uuid'] && str_repeat( 'f', 64 ) === $release_receipt['release_receipt']['manifest_fingerprint'], 'The trusted ready receipt must retain source, configuration, and canonical manifest association.' );
$receipt_json = json_encode( $release_receipt, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR );
private_sqlite_state_assert( false === strpos( $receipt_json, 'sequence_cursor' ) && false === strpos( $receipt_json, 'ingestion_cursor' ) && false === strpos( $receipt_json, 'names' ) && false === strpos( $receipt_json, 'path' ), 'The trusted release receipt must not expose raw cursor, name, or path data.' );
$released = $state->release( $pre );
private_sqlite_state_assert( 'released' === $released['state'] && 'released' === $released['progress']['stage'], 'Release must write a redacted released tombstone after SQLite deletion.' );
$released_replay = $state->release( $pre );
private_sqlite_state_assert( 'released' === $released_replay['state'] && $released['progress'] === $released_replay['progress'], 'A released tombstone must replay without recreating SQLite state.' );
$released_receipt = $state->inspect_release_for_producer( $pre );
private_sqlite_state_assert( 'ok' === $released_receipt['state'] && 'released' === $released_receipt['release_receipt']['release_state'] && $release_receipt['release_receipt']['spool_ref'] === $released_receipt['release_receipt']['spool_ref'] && $release_receipt['release_receipt']['manifest_fingerprint'] === $released_receipt['release_receipt']['manifest_fingerprint'], 'A released tombstone must provide the same exact immutable trusted association.' );
$tombstone_path = $root . '/' . substr( $spool_ref, 9 ) . '/tombstone';
$prepared = json_decode( (string) file_get_contents( $tombstone_path ), true, 8, JSON_THROW_ON_ERROR );
private_sqlite_state_assert( 2 === $prepared['schema_version'] && 'scan_v1_abcdefgh' === $prepared['scan_ref'] && '123e4567-e89b-42d3-a456-426614174000' === $prepared['source_uuid'] && 1 === $prepared['configuration_generation'] && str_repeat( 'a', 64 ) === $prepared['directory_fingerprint'] && str_repeat( 'b', 64 ) === $prepared['directory_identity_fingerprint'] && 10 === $prepared['entry_quota'] && 100 === $prepared['byte_quota'] && str_repeat( 'f', 64 ) === $prepared['manifest_fingerprint'] && str_repeat( 'e', 64 ) === $prepared['sequence_fingerprint'] && str_repeat( 'e', 64 ) === $prepared['ingestion_sequence_fingerprint'], 'Release tombstones must retain the exact source, directory, quota, manifest, and matching final rolling fingerprints.' );
$prepared['state'] = 'prepared';
$tombstone_fingerprint = new ReflectionMethod( 'Free_Library_Private_Sqlite_Spool_State', 'tombstone_fingerprint' );
$prepared['tombstone_fingerprint'] = $tombstone_fingerprint->invoke( null, $prepared );
file_put_contents( $tombstone_path, json_encode( $prepared, JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR ) );
file_put_contents( $tombstone_path . '.next', 'stale generated receipt' );
chmod( $tombstone_path . '.next', 0600 );
$prepared_receipt = $state->inspect_release_for_producer( $pre );
private_sqlite_state_assert( 'ok' === $prepared_receipt['state'] && 'prepared' === $prepared_receipt['release_receipt']['release_state'], 'A prepared tombstone must remain an exact trusted association receipt for recoverable release.' );
private_sqlite_state_assert( 'released' === $state->release( $pre )['state'], 'A prepared tombstone with an already-deleted SQLite state must complete release replay without recreating a database.' );
private_sqlite_state_assert( 'conflict' === $state->create( $identity )['state'], 'A released tombstone must prevent private SQLite recreation on an initial retry.' );
$wrong_actor = $pre;
$wrong_actor['actor_id'] = 8;
private_sqlite_state_assert( 'conflict' === $state->release( $wrong_actor )['state'], 'Released tombstone replay must require the original immutable actor.' );

$small_db = $small_root . '/' . substr( $spool_ref, 9 ) . '/state.sqlite';
$corrupt = new PDO( 'sqlite:' . $small_db );
$corrupt->exec( "UPDATE producer_state SET payload = '{\"unexpected\":true}' WHERE singleton = 1" );
private_sqlite_state_assert( 'malformed_state' === $small->inspect( $spool_ref )['reason_code'], 'A corrupt existing SQLite state must be malformed, not silently reported absent or repaired.' );

$rejected_local = new Free_Library_Private_Sqlite_Spool_State( $small_root, posix_geteuid(), 8, 1, 4, null, static function ( string $path ): bool { return false; } );
private_sqlite_state_assert( 'not_ready' === $rejected_local->create( $small_identity )['reason_code'], 'An unproved local private filesystem must fail closed.' );

$handle_root = sys_get_temp_dir() . '/free-library-private-sqlite-handle-' . bin2hex( random_bytes( 8 ) );
private_sqlite_state_assert( mkdir( $handle_root, 0700 ), 'A handle-identity test root must be created.' );
$handle_state = new Free_Library_Private_Sqlite_Spool_State( $handle_root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; }, array( 'fstat' => static function ( $handle ) { return false; } ) );
private_sqlite_state_assert( 'busy' === $handle_state->create( $identity )['reason_code'], 'A lock handle whose identity cannot match its private path must fail closed.' );

$mode_root = sys_get_temp_dir() . '/free-library-private-sqlite-mode-' . bin2hex( random_bytes( 8 ) );
private_sqlite_state_assert( mkdir( $mode_root, 0700 ), 'A private-child mode-drift root must be created.' );
$mode_state = new Free_Library_Private_Sqlite_Spool_State( $mode_root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; } );
private_sqlite_state_assert( 'ok' === $mode_state->create( $identity )['state'], 'The mode-drift fixture must first create private state.' );
$mode_child = $mode_root . '/' . substr( $spool_ref, 9 );
chmod( $mode_child, 0755 );
private_sqlite_state_assert( 'not_ready' === $mode_state->inspect( $spool_ref )['reason_code'], 'A current UUID child with mode drift must fail private-root reproving.' );

private_sqlite_state_assert( ! is_dir( $root . '/not-created' ), 'The test must never create arbitrary private children.' );

$initializing_root = sys_get_temp_dir() . '/free-library-private-sqlite-initializing-' . bin2hex( random_bytes( 8 ) );
private_sqlite_state_assert( mkdir( $initializing_root, 0700 ), 'An initializing-recovery test root must be created.' );
$initializing_child = $initializing_root . '/' . substr( $spool_ref, 9 );
private_sqlite_state_assert( mkdir( $initializing_child, 0700 ), 'An initializing-recovery UUID child must be created.' );
$initializing_temp = $initializing_child . '/state.sqlite.initializing';
$initializing_handle = fopen( $initializing_temp, 'x+b' );
private_sqlite_state_assert( is_resource( $initializing_handle ), 'An incomplete generated SQLite initializing file must be created.' );
fclose( $initializing_handle );
chmod( $initializing_temp, 0600 );
$initializing_state = new Free_Library_Private_Sqlite_Spool_State( $initializing_root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; } );
private_sqlite_state_assert( 'ok' === $initializing_state->create( $identity )['state'], 'An exact private initializing temp must be removed and atomically republished on retry.' );
private_sqlite_state_assert( is_file( $initializing_child . '/state.sqlite' ) && ! file_exists( $initializing_temp ), 'Initializing retry must publish only the completed final SQLite file.' );

$created_rows_root = sys_get_temp_dir() . '/free-library-private-sqlite-created-rows-' . bin2hex( random_bytes( 8 ) );
private_sqlite_state_assert( mkdir( $created_rows_root, 0700 ), 'A created-row validation root must be created.' );
$created_rows_state = new Free_Library_Private_Sqlite_Spool_State( $created_rows_root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; } );
$created_rows_result = $created_rows_state->create( $identity );
$created_rows_database = $created_rows_root . '/' . substr( $spool_ref, 9 ) . '/state.sqlite';
$created_rows = new PDO( 'sqlite:' . $created_rows_database );
$created_rows->exec( "INSERT INTO names (name, byte_length) VALUES (X'61', 1)" );
unset( $created_rows );
private_sqlite_state_assert( 'malformed_state' === $created_rows_state->inspect( $spool_ref )['reason_code'], 'Created state with private rows must be rejected even when schema is exact.' );

$name_root = sys_get_temp_dir() . '/free-library-private-sqlite-name-' . bin2hex( random_bytes( 8 ) );
private_sqlite_state_assert( mkdir( $name_root, 0700 ), 'A name-storage validation root must be created.' );
$name_state = new Free_Library_Private_Sqlite_Spool_State( $name_root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; } );
$name_created = $name_state->create( $identity );
$name_pre = array( 'spool_ref' => $spool_ref, 'revision' => $name_created['progress']['revision'], 'state_fingerprint' => $name_created['progress']['state_fingerprint'], 'actor_id' => 7 );
$name_listing = $name_state->restart_listing( $name_pre );
$name_pre = array( 'spool_ref' => $spool_ref, 'revision' => $name_listing['progress']['revision'], 'state_fingerprint' => $name_listing['progress']['state_fingerprint'], 'actor_id' => 7 );
private_sqlite_state_assert( 'ok' === $name_state->append_listing_names( $name_pre, array( 'one' ) )['state'], 'The name-storage fixture must append one BLOB key.' );
$name_database = $name_root . '/' . substr( $spool_ref, 9 ) . '/state.sqlite';
$name_pdo = new PDO( 'sqlite:' . $name_database );
$name_pdo->exec( "UPDATE names SET name = 'one'" );
unset( $name_pdo );
private_sqlite_state_assert( 'conflict' === $name_state->complete_listing( $name_pre )['state'], 'A SQLite TEXT value in the private BLOB key column must fail the only full listing proof.' );
$name_pdo = new PDO( 'sqlite:' . $name_database );
$name_pdo->exec( "UPDATE names SET name = X'6f6e65', byte_length = 2" );
unset( $name_pdo );
private_sqlite_state_assert( 'conflict' === $name_state->complete_listing( $name_pre )['state'], 'A private BLOB key with a mismatched byte_length must fail the only full listing proof.' );

$foreign_root = sys_get_temp_dir() . '/free-library-private-sqlite-foreign-' . bin2hex( random_bytes( 8 ) );
private_sqlite_state_assert( mkdir( $foreign_root, 0700 ), 'A foreign-state test root must be created.' );
$foreign_child = $foreign_root . '/' . substr( $spool_ref, 9 );
private_sqlite_state_assert( mkdir( $foreign_child, 0700 ), 'A UUID private child must be created for the foreign-state test.' );
$foreign_database = $foreign_child . '/state.sqlite';
$foreign = new PDO( 'sqlite:' . $foreign_database );
$foreign->exec( 'CREATE TABLE unrelated (id INTEGER PRIMARY KEY)' );
unset( $foreign );
chmod( $foreign_database, 0600 );
$foreign_before = hash_file( 'sha256', $foreign_database );
$foreign_state = new Free_Library_Private_Sqlite_Spool_State( $foreign_root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; } );
private_sqlite_state_assert( 'malformed_state' === $foreign_state->create( $identity )['reason_code'], 'A foreign existing SQLite file must fail closed.' );
private_sqlite_state_assert( $foreign_before === hash_file( 'sha256', $foreign_database ), 'An existing foreign SQLite file must remain byte-identical after create rejects it.' );

$drift_root = sys_get_temp_dir() . '/free-library-private-sqlite-drift-' . bin2hex( random_bytes( 8 ) );
private_sqlite_state_assert( mkdir( $drift_root, 0700 ), 'A schema-drift test root must be created.' );
$drift_state = new Free_Library_Private_Sqlite_Spool_State( $drift_root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; } );
$drift_created = $drift_state->create( $identity );
$drift_database = $drift_root . '/' . substr( $spool_ref, 9 ) . '/state.sqlite';
$drift = new PDO( 'sqlite:' . $drift_database );
$drift->exec( 'ALTER TABLE names ADD COLUMN unexpected TEXT' );
unset( $drift );
$drift_before = hash_file( 'sha256', $drift_database );
private_sqlite_state_assert( 'malformed_state' === $drift_state->inspect( $spool_ref )['reason_code'], 'Exact private schema drift must fail closed.' );
private_sqlite_state_assert( $drift_before === hash_file( 'sha256', $drift_database ), 'Inspection must not repair or mutate a drifted existing schema.' );

$sync_root = sys_get_temp_dir() . '/free-library-private-sqlite-sync-' . bin2hex( random_bytes( 8 ) );
private_sqlite_state_assert( mkdir( $sync_root, 0700 ), 'A directory-sync test root must be created.' );
$directory_sync_calls = 0;
$sync_state = new Free_Library_Private_Sqlite_Spool_State(
	$sync_root,
	posix_geteuid(),
	1000,
	10,
	64,
	null,
	static function ( string $path ): bool { return true; },
	array(
		'fsync_directory' => static function ( string $path ) use ( &$directory_sync_calls ): bool {
			++$directory_sync_calls;
			return $directory_sync_calls < 3;
		},
	)
);
$sync_created = $sync_state->create( $identity );
$sync_pre = array( 'spool_ref' => $spool_ref, 'revision' => $sync_created['progress']['revision'], 'state_fingerprint' => $sync_created['progress']['state_fingerprint'], 'actor_id' => 7 );
$sync_listing = $sync_state->restart_listing( $sync_pre );
$sync_pre = array( 'spool_ref' => $spool_ref, 'revision' => $sync_listing['progress']['revision'], 'state_fingerprint' => $sync_listing['progress']['state_fingerprint'], 'actor_id' => 7 );
$sync_append = $sync_state->append_listing_names( $sync_pre, array( 'one' ) );
$sync_pre = array( 'spool_ref' => $spool_ref, 'revision' => $sync_append['progress']['revision'], 'state_fingerprint' => $sync_append['progress']['state_fingerprint'], 'actor_id' => 7 );
$sync_listed = $sync_state->complete_listing( $sync_pre );
$sync_pre = array( 'spool_ref' => $spool_ref, 'revision' => $sync_listed['progress']['revision'], 'state_fingerprint' => $sync_listed['progress']['state_fingerprint'], 'actor_id' => 7 );
$sync_sequence = $sync_state->begin_sequencing( $sync_pre, str_repeat( 'c', 64 ) );
$sync_pre = array( 'spool_ref' => $spool_ref, 'revision' => $sync_sequence['progress']['revision'], 'state_fingerprint' => $sync_sequence['progress']['state_fingerprint'], 'actor_id' => 7 );
$sync_checkpoint = $sync_state->checkpoint_sequence( $sync_pre, 'one', 2, str_repeat( 'd', 64 ) );
$sync_pre = array( 'spool_ref' => $spool_ref, 'revision' => $sync_checkpoint['progress']['revision'], 'state_fingerprint' => $sync_checkpoint['progress']['state_fingerprint'], 'actor_id' => 7 );
$sync_manifest = $sync_state->checkpoint_manifest( $sync_pre, 2, str_repeat( 'e', 64 ) );
$sync_pre = array( 'spool_ref' => $spool_ref, 'revision' => $sync_manifest['progress']['revision'], 'state_fingerprint' => $sync_manifest['progress']['state_fingerprint'], 'actor_id' => 7 );
$sync_ingesting = $sync_state->begin_ingestion( $sync_pre );
$sync_pre = array( 'spool_ref' => $spool_ref, 'revision' => $sync_ingesting['progress']['revision'], 'state_fingerprint' => $sync_ingesting['progress']['state_fingerprint'], 'actor_id' => 7 );
$sync_ingestion = $sync_state->checkpoint_ingestion( $sync_pre, 'one', 2, 3, str_repeat( 'd', 64 ) );
$sync_pre = array( 'spool_ref' => $spool_ref, 'revision' => $sync_ingestion['progress']['revision'], 'state_fingerprint' => $sync_ingestion['progress']['state_fingerprint'], 'actor_id' => 7 );
$sync_ready = $sync_state->mark_ready( $sync_pre, 4 );
$sync_pre = array( 'spool_ref' => $spool_ref, 'revision' => $sync_ready['progress']['revision'], 'state_fingerprint' => $sync_ready['progress']['state_fingerprint'], 'actor_id' => 7 );
private_sqlite_state_assert( 'transient_failure' === $sync_state->release( $sync_pre )['reason_code'], 'Release must remain prepared when post-unlink directory fsync fails.' );
$sync_prepared_receipt = $sync_state->inspect_release_for_producer( $sync_pre );
private_sqlite_state_assert( 'ok' === $sync_prepared_receipt['state'] && 'prepared' === $sync_prepared_receipt['release_receipt']['release_state'], 'A post-unlink prepared tombstone must retain its trusted association for producer retry.' );
$sync_replay = new Free_Library_Private_Sqlite_Spool_State( $sync_root, posix_geteuid(), 1000, 10, 64, null, static function ( string $path ): bool { return true; }, array( 'fsync_directory' => static function ( string $path ): bool { return true; } ) );
private_sqlite_state_assert( 'released' === $sync_replay->release( $sync_pre )['state'], 'Prepared replay after a deleted database must fsync the directory before releasing.' );

// Keep test cleanup explicit and restricted to the two UUID-addressed fixtures.
foreach ( array( $root, $small_root, $handle_root, $mode_root, $initializing_root, $created_rows_root, $name_root, $foreign_root, $drift_root, $sync_root ) as $test_root ) {
	$children = glob( $test_root . '/*' );
	foreach ( false === $children ? array() : $children as $child ) {
		foreach ( array( 'state.sqlite-journal', 'state.sqlite', 'state.sqlite.initializing', 'tombstone', 'tombstone.next', 'lock' ) as $file ) {
			if ( is_file( $child . '/' . $file ) ) { unlink( $child . '/' . $file ); }
		}
		rmdir( $child );
	}
	rmdir( $test_root );
}

fwrite( STDOUT, "Private SQLite spool state tests passed.\n" );
