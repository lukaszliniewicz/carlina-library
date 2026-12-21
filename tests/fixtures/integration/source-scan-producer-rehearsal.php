<?php
/**
 * Disposable real-process producer rehearsal. Raw mount paths and names are
 * intentionally never printed; failures carry only finite labels.
 */

if ( ! defined( 'ABSPATH' ) ) {
	require_once '/var/www/html/wp-load.php';
}

function fl_producer_require( bool $condition, string $message ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Test-only finite assertion label; never rendered.
		throw new RuntimeException( $message );
	}
}

function fl_producer_ok( array $result, string $message ): void {
	fl_producer_require( 'ok' === ( $result['state'] ?? null ) && 'accepted' === ( $result['reason_code'] ?? null ), $message );
}

function fl_producer_mountinfo_decode( string $value ): ?string {
	$decoded = '';
	$length  = strlen( $value );
	for ( $index = 0; $index < $length; ++$index ) {
		if ( '\\' !== $value[ $index ] ) {
			$decoded .= $value[ $index ];
			continue;
		}
		if ( $index + 3 >= $length ) {
			return null;
		}
		$octal = substr( $value, $index + 1, 3 );
		if ( 1 !== preg_match( '/^[0-7]{3}$/D', $octal ) ) {
			return null;
		}
		$decoded .= chr( octdec( $octal ) );
		$index += 3;
	}
	return $decoded;
}

function fl_producer_readonly_mount( string $mountpoint ): bool {
	$handle = @fopen( '/proc/self/mountinfo', 'rb' );
	if ( false === $handle ) {
		return false;
	}
	while ( false !== ( $line = fgets( $handle ) ) ) {
		$separator = strpos( $line, ' - ' );
		if ( false === $separator ) {
			continue;
		}
		$before = explode( ' ', substr( $line, 0, $separator ), 6 );
		$after  = explode( ' ', trim( substr( $line, $separator + 3 ) ), 3 );
		if ( count( $before ) < 6 || count( $after ) < 3 ) {
			continue;
		}
		$decoded = fl_producer_mountinfo_decode( $before[4] );
		if ( $mountpoint !== $decoded ) {
			continue;
		}
		$mount_options = explode( ',', $before[5] );
		$super_options = explode( ',', $after[2] );
		if ( in_array( 'ro', $mount_options, true ) || in_array( 'ro', $super_options, true ) ) {
			fclose( $handle );
			return true;
		}
	}
	fclose( $handle );
	return false;
}

/** @return array<int,array{path:string,dev:int,ino:int,uid:int,mode:int}> */
function fl_producer_components( string $path ): array {
	$components = array();
	$current = '';
	foreach ( array_merge( array( '/' ), explode( '/', ltrim( $path, '/' ) ) ) as $part ) {
		$current = '/' === $part ? '/' : ( '/' === $current ? $current . $part : $current . '/' . $part );
		$stat = lstat( $current );
		fl_producer_require( is_array( $stat ), 'Producer executable component proof failed.' );
		$components[] = array( 'path' => $current, 'dev' => $stat['dev'], 'ino' => $stat['ino'], 'uid' => $stat['uid'], 'mode' => $stat['mode'] );
	}
	return $components;
}

/** @return array<string,mixed> */
function fl_producer_resume( array $result, string $scan_ref, ?string $locator, int $entries, int $bytes, int $actor ): array {
	fl_producer_require( is_array( $result['spool'] ?? null ) && is_array( $result['progress'] ?? null ), 'Producer result was not resumable.' );
	return array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'spool_ref' => $result['spool']['spool_ref'], 'producer_revision' => $result['progress']['revision'], 'producer_fingerprint' => $result['progress']['state_fingerprint'], 'directory_locator' => $locator, 'entry_quota' => $entries, 'byte_quota' => $bytes, 'step_limit' => 10, 'actor_id' => $actor );
}

final class FL_Producer_Counting_Runner {
	public int $batches = 0;
	/** @var array<int,int> */
	public array $batch_sizes = array();
	public function __construct( private Free_Library_Gnu_Find_Listing_Runner $inner ) {}
	public function run( string $find_path, string $directory, callable $consumer ): array {
		$result = $this->inner->run( $find_path, $directory, function ( array $names ) use ( $consumer ): void {
			++$this->batches;
			$this->batch_sizes[] = count( $names );
			$consumer( $names );
		} );
		return $result;
	}
}

final class FL_Producer_Snapshot_Private {
	public bool $restore_after_checkpoint = false;
	private ?string $snapshot = null;
	public function __construct( private Free_Library_Private_Sqlite_Spool_State $inner, private string $private_root ) {}
	public function readiness( array $roots = array() ): array { return $this->inner->readiness( $roots ); }
	public function create( array $value ): array { return $this->inner->create( $value ); }
	public function inspect( string $value ): array { return $this->inner->inspect( $value ); }
	public function inspect_for_producer( array $value ): array { return $this->inner->inspect_for_producer( $value ); }
	public function inspect_release_for_producer( array $value ): array { return $this->inner->inspect_release_for_producer( $value ); }
	public function restart_listing( array $value ): array { return $this->inner->restart_listing( $value ); }
	public function append_listing_names( array $value, array $names ): array { return $this->inner->append_listing_names( $value, $names ); }
	public function complete_listing( array $value ): array { return $this->inner->complete_listing( $value ); }
	public function begin_sequencing( array $value, string $sequence ): array { return $this->inner->begin_sequencing( $value, $sequence ); }
	public function sequence_page( array $value ): array { return $this->inner->sequence_page( $value ); }
	public function checkpoint_sequence( array $value, ?string $name, int $ordinal, string $sequence ): array { return $this->inner->checkpoint_sequence( $value, $name, $ordinal, $sequence ); }
	public function checkpoint_manifest( array $value, int $revision, string $fingerprint ): array { return $this->inner->checkpoint_manifest( $value, $revision, $fingerprint ); }
	public function begin_ingestion( array $value ): array { return $this->inner->begin_ingestion( $value ); }
	public function ingestion_page( array $value ): array { return $this->inner->ingestion_page( $value ); }
	public function checkpoint_ingestion( array $value, ?string $name, int $ordinal, int $revision, string $sequence ): array {
		if ( $this->restore_after_checkpoint ) {
			$path = $this->private_root . '/' . substr( $value['spool_ref'], 9 ) . '/state.sqlite';
			fl_producer_require( is_file( $path ) && is_string( $this->snapshot ), 'Lost-checkpoint snapshot was unavailable.' );
			$result = $this->inner->checkpoint_ingestion( $value, $name, $ordinal, $revision, $sequence );
			fl_producer_require( 'ok' === ( $result['state'] ?? null ) && @copy( $this->snapshot, $path ), 'Lost-checkpoint restore failed.' );
			$this->restore_after_checkpoint = false;
			return array( 'state' => 'unavailable', 'reason_code' => 'transient_failure' );
		}
		return $this->inner->checkpoint_ingestion( $value, $name, $ordinal, $revision, $sequence );
	}
	public function mark_ready( array $value, int $revision ): array { return $this->inner->mark_ready( $value, $revision ); }
	public function release( array $value ): array { return $this->inner->release( $value ); }
	public function snapshot( string $spool_ref ): void {
		$path = $this->private_root . '/' . substr( $spool_ref, 9 ) . '/state.sqlite';
		$this->snapshot = $path . '.preappend';
		fl_producer_require( is_file( $path ) && @copy( $path, $this->snapshot ), 'Could not snapshot private producer state.' );
	}
}

final class FL_Producer_Trace_Scan_Store {
	private $inner;
	public $trace = array();
	public bool $lose_next_apply_response = false;
	public function __construct( $inner ) { $this->inner = $inner; }
	private function record( string $operation, array $result ): array {
		$this->trace[] = $operation . ':' . ( $result['state'] ?? 'missing' ) . '/' . ( $result['reason_code'] ?? 'missing' );
		return $result;
	}
	public function inspect_session( array $request ): array { return $this->record( 'inspect', $this->inner->inspect_session( $request ) ); }
	public function apply_ready_spool_discovery_page( array $request ): array {
		$result = $this->inner->apply_ready_spool_discovery_page( $request );
		if ( $this->lose_next_apply_response && 'ok' === ( $result['state'] ?? null ) ) {
			$this->lose_next_apply_response = false;
			return $this->record( 'apply', array( 'schema_version' => 1, 'state' => 'unavailable', 'session' => null, 'reason_code' => 'transient_failure' ) );
		}
		return $this->record( 'apply', $result );
	}
}

final class FL_Producer_Trace_Spool_Store {
	private $inner;
	public $trace = array();
	public function __construct( $inner ) { $this->inner = $inner; }
	public function load_page( array $request ): array {
		$result = $this->inner->load_page( $request );
		$this->trace[] = 'page:' . ( $result['state'] ?? 'missing' ) . '/' . ( $result['reason_code'] ?? 'missing' );
		return $result;
	}
}

global $wpdb;
$tables = Free_Library_Source_Boundary_Storage::table_names();
fl_producer_require( is_array( $tables ) && 28 === count( $tables ), 'Producer fixture requires all twenty-eight schema-v12 tables.' );
$schema = Free_Library_Source_Boundary_Migration::verify();
fl_producer_require( true === ( $schema['verified'] ?? false ) && 12 === ( $schema['schema_version'] ?? 0 ), 'Producer fixture requires verified schema-v12.' );
fl_producer_require( str_ends_with( $tables['source_import_applications'], '_free_library_source_import_application' ) && 0 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM {$tables['source_import_applications']}" ), 'Producer fixture requires the singular, empty application table.' ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Disposable table name comes from the validated descriptor.
fl_producer_require( 33 === posix_geteuid() && 33 === posix_getegid(), 'Producer fixture must execute as www-data.' );
fl_producer_require( false === is_writable( '/fixtures/producer-source' ), 'Producer source must be a read-only bind mount.' );
fl_producer_require( fl_producer_readonly_mount( '/fixtures/producer-source' ), 'Producer source mount was not authoritative read-only.' );
fl_producer_require( 'unavailable' === ( new Free_Library_Private_Sqlite_Spool_State( '/tmp', 33, 2048, 250, 255 ) )->readiness()['state'], 'Tmpfs/private-root negative readiness was accepted.' );

$actor = 9;
$source_uuid = '77777777-7777-4777-8777-777777777771';
$source_inserted = $wpdb->insert( $tables['catalogue_sources'], array( 'source_uuid' => $source_uuid, 'source_type' => 'local_mount', 'label' => 'Disposable producer source', 'enabled' => 1, 'configuration_ref' => 'cfg_v1_producer_rehearsal', 'credential_ref' => null, 'configuration_generation' => 1, 'readiness_state' => 'ready', 'readiness_code' => null, 'cursor_ref' => null, 'cursor_fingerprint' => null, 'revision' => 1, 'created_by' => $actor, 'updated_by' => $actor, 'created_at' => '2026-08-26 12:00:00', 'updated_at' => '2026-08-26 12:00:00' ) );
fl_producer_require( 1 === $source_inserted, 'Could not seed producer source authority.' );

$scan_store = new Free_Library_Source_Scan_Store( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ) );
$legacy_cursor = array( 'schema_version' => 1, 'ordering' => 'bytewise-v1', 'frames' => array( array( 'directory' => null, 'after_name_b64url' => null ) ) );
$legacy_policy = hash( 'sha256', 'producer-rehearsal-policy' );
$scan_contracts = array(
	'scan_v1_producer_books'   => array( 'version' => 3, 'policy' => Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator::traversal_policy_fingerprint(), 'cursor' => Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator::initial_cursor( 'books' ) ),
	'scan_v1_producer_failure' => array( 'version' => 1, 'policy' => $legacy_policy, 'cursor' => $legacy_cursor ),
	'scan_v1_producer_lost'    => array( 'version' => 1, 'policy' => $legacy_policy, 'cursor' => $legacy_cursor ),
);
foreach ( $scan_contracts as $scan_ref => $contract ) {
	$created = $scan_store->create_session( array( 'schema_version' => 1, 'scan_ref' => $scan_ref, 'source_uuid' => $source_uuid, 'source_configuration_generation' => 1, 'traversal_contract_version' => $contract['version'], 'traversal_policy_fingerprint' => $contract['policy'], 'initial_cursor' => $contract['cursor'], 'actor' => $actor ) );
	fl_producer_ok( $created, 'Could not seed producer scan session.' );
}

$find = '/usr/bin/find';
$config = array( 'source_uuid' => $source_uuid, 'configuration_generation' => 1, 'mount_alias' => 'library', 'find_path' => $find, 'find_sha256' => '91b75e72c495e68dd6aab198c2fd6c458fd51a2dc361045ee31f8e657417de26', 'find_path_components' => fl_producer_components( $find ), 'service_uid' => 33, 'max_entries' => 250, 'max_bytes' => 100000, 'max_name_bytes' => 255, 'public_roots' => array( '/var/www/html' ) );
$allowlist = new Free_Library_Local_Mount_Allowlist( array( 'library' => '/fixtures/producer-source' ) );
$private_inner = new Free_Library_Private_Sqlite_Spool_State( '/var/lib/free-library-producer', 33, 2048, 250, 255 );
fl_producer_require( 'ready' === $private_inner->readiness( array( '/var/www/html', '/fixtures/producer-source' ) )['state'], 'Private state was not ready.' );
fl_producer_require( 'unavailable' === ( new Free_Library_Private_Sqlite_Spool_State( '/var/lib/free-library-producer/wrong-owner', 33, 2048, 250, 255 ) )->readiness()['state'], 'Private root owner drift was accepted.' );
$mode_before = fileperms( '/var/lib/free-library-producer' );
chmod( '/var/lib/free-library-producer', 0750 );
fl_producer_require( 'unavailable' === $private_inner->readiness()['state'], 'Private root mode drift was accepted.' );
chmod( '/var/lib/free-library-producer', 0700 );
fl_producer_require( ( $mode_before & 0777 ) === 0700, 'Private root did not begin owner-only.' );
$counting_runner = new FL_Producer_Counting_Runner( new Free_Library_Gnu_Find_Listing_Runner( array( 'max_entries' => 250, 'max_total_name_bytes' => 100000, 'max_name_bytes' => 255, 'max_stdout_bytes' => 100000, 'max_stderr_bytes' => 100000 ) ) );
$private = new FL_Producer_Snapshot_Private( $private_inner, '/var/lib/free-library-producer' );
$uuids = array( '77777777-7777-4777-8777-777777777772', '77777777-7777-4777-8777-777777777773', '77777777-7777-4777-8777-777777777774' );
$spool_store = new Free_Library_Source_Scan_Spool_Store( $wpdb, $wpdb->prefix, array( 'Free_Library_Source_Boundary_Migration', 'verify' ), static function () use ( &$uuids ): string { return (string) array_shift( $uuids ); } );
$producer = new Free_Library_Linux_Sqlite_Find_Producer( $config, $allowlist, $spool_store, $scan_store, $private, $counting_runner );
fl_producer_require( 'ready' === $producer->readiness()['state'], 'Producer capability readiness failed.' );
$failing_find = '/var/lib/free-library-find/failing-find';
$failing_stat = lstat( $failing_find );
fl_producer_require( is_array( $failing_stat ) && 0 === (int) $failing_stat['uid'] && 0555 === ( (int) $failing_stat['mode'] & 0777 ) && false === is_writable( $failing_find ) && is_executable( $failing_find ), 'Failure executable ownership or mode was not exact.' );
$failing_config                   = $config;
$failing_config['find_path']      = $failing_find;
$failing_config['find_sha256']    = hash_file( 'sha256', $failing_find );
$failing_config['find_path_components'] = fl_producer_components( $failing_find );
$failing_runner                   = new Free_Library_Gnu_Find_Listing_Runner( array( 'max_entries' => 10, 'max_total_name_bytes' => 1000, 'max_name_bytes' => 255, 'max_stdout_bytes' => 1000, 'max_stderr_bytes' => 1000 ) );
$failing_producer                 = new Free_Library_Linux_Sqlite_Find_Producer( $failing_config, $allowlist, $spool_store, $scan_store, $private, $failing_runner );
fl_producer_require( 'ready' === $failing_producer->readiness()['state'], 'Failure executable attestation was not accepted.' );
$bad_config = $config;
$bad_config['find_sha256'] = str_repeat( '0', 64 );
$bad_producer = new Free_Library_Linux_Sqlite_Find_Producer( $bad_config, $allowlist, $spool_store, $scan_store, $private, $counting_runner );
fl_producer_require( 'unavailable' === $bad_producer->readiness()['state'], 'Find attestation drift was accepted.' );

$initial = array( 'schema_version' => 1, 'scan_ref' => 'scan_v1_producer_books', 'spool_ref' => null, 'producer_revision' => null, 'producer_fingerprint' => null, 'directory_locator' => 'books', 'entry_quota' => 250, 'byte_quota' => 100000, 'step_limit' => 10, 'actor_id' => $actor );
$result = $producer->advance( $initial );
for ( $attempt = 0; $attempt < 24 && 'ready' !== ( $result['state'] ?? null ); ++$attempt ) {
	$result = $producer->advance( fl_producer_resume( $result, 'scan_v1_producer_books', 'books', 250, 100000, $actor ) );
}
fl_producer_require( 'ready' === ( $result['state'] ?? null ) && array( 100, 100, 5 ) === $counting_runner->batch_sizes, 'Producer did not complete three exact real listing batches.' );
$ready = $result;
$spool = $spool_store->inspect( array( 'schema_version' => 1, 'spool_ref' => $ready['spool']['spool_ref'] ) );
fl_producer_ok( $spool, 'Ready producer spool did not reread.' );
fl_producer_require( 'ready' === $spool['spool']['lifecycle_state'] && 205 === $spool['spool']['persisted_entry_count'] && 205 === $spool['spool']['expected_entry_count'] && is_string( $spool['spool']['manifest_fingerprint'] ) && is_string( $spool['spool']['sequence_fingerprint'] ), 'Ready spool totals or fingerprints were not exact.' );
$spool_uuid = substr( $ready['spool']['spool_ref'], 9 );
$spool_row  = $wpdb->get_row( $wpdb->prepare( "SELECT scan_id FROM {$tables['source_scan_spools']} WHERE spool_uuid = %s", $spool_uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- validated disposable descriptor.
fl_producer_require( is_array( $spool_row ) && is_numeric( $spool_row['scan_id'] ?? null ), 'Canonical spool relation was not readable.' );
$expected_names = array();
$directory_handle = @opendir( '/fixtures/producer-source/books' );
fl_producer_require( false !== $directory_handle, 'Canonical source directory could not be read.' );
while ( false !== ( $name = readdir( $directory_handle ) ) ) {
	if ( '.' !== $name && '..' !== $name ) {
		$expected_names[] = $name;
	}
}
closedir( $directory_handle );
usort( $expected_names, static function ( string $left, string $right ): int { return strcmp( $left, $right ); } );
fl_producer_require( 205 === count( $expected_names ), 'Canonical source vector did not contain 205 entries.' );
$expected_bytes = array_sum( array_map( 'strlen', $expected_names ) );
$manifest_base = array( 'domain' => Free_Library_Source_Scan_Spool_Store::MANIFEST_DOMAIN, 'spool_uuid' => $spool_uuid, 'scan_id' => (int) $spool_row['scan_id'], 'directory_fingerprint' => $ready['spool']['directory_fingerprint'], 'directory_identity_fingerprint' => $ready['spool']['directory_identity_fingerprint'], 'producer_kind' => Free_Library_Linux_Sqlite_Find_Producer::KIND, 'producer_contract_version' => 1, 'entry_quota' => 250, 'byte_quota' => 100000, 'expected_entry_count' => 205, 'expected_byte_count' => $expected_bytes );
$encoded_base = Free_Library_Source_Canonical_JSON::encode( $manifest_base );
fl_producer_require( 'accepted' === ( $encoded_base['state'] ?? null ) && is_string( $encoded_base['fingerprint'] ?? null ), 'Canonical manifest base could not be fingerprinted.' );
$expected_sequence = hash( 'sha256', Free_Library_Source_Scan_Spool_Store::INITIAL_SEQUENCE_DOMAIN . "\0" . $encoded_base['fingerprint'] );
$expected_rows = array();
foreach ( $expected_names as $index => $name ) {
	$ordinal      = $index + 1;
	$entry_hash   = hash( 'sha256', Free_Library_Source_Scan_Spool_Store::ENTRY_DOMAIN . "\0" . $spool_uuid . "\0" . strlen( $name ) . "\0" . $name );
	$expected_sequence = hash( 'sha256', Free_Library_Source_Scan_Spool_Store::SEQUENCE_DOMAIN . "\0" . $ordinal . "\0" . $expected_sequence . "\0" . $entry_hash );
	$expected_rows[] = array( 'ordinal' => $ordinal, 'entry_name' => $name, 'entry_fingerprint' => $entry_hash );
}
$manifest_base['final_sequence_fingerprint'] = $expected_sequence;
$encoded_manifest = Free_Library_Source_Canonical_JSON::encode( $manifest_base );
fl_producer_require( 'accepted' === ( $encoded_manifest['state'] ?? null ) && is_string( $encoded_manifest['fingerprint'] ?? null ), 'Canonical manifest could not be fingerprinted.' );
$entry_rows = $wpdb->get_results( $wpdb->prepare( "SELECT ordinal, entry_name, entry_fingerprint FROM {$tables['source_scan_spool_entries']} WHERE spool_id = (SELECT id FROM {$tables['source_scan_spools']} WHERE spool_uuid = %s) ORDER BY ordinal ASC", $spool_uuid ), ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- validated disposable descriptor.
$actual_rows = is_array( $entry_rows ) ? array_map( static function ( array $row ): array { return array( 'ordinal' => (int) $row['ordinal'], 'entry_name' => (string) $row['entry_name'], 'entry_fingerprint' => (string) $row['entry_fingerprint'] ); }, $entry_rows ) : array();
fl_producer_require( $expected_rows === $actual_rows && $expected_sequence === $spool['spool']['sequence_fingerprint'] && $encoded_manifest['fingerprint'] === $spool['spool']['manifest_fingerprint'] && $expected_bytes === $spool['spool']['expected_byte_count'] && $expected_bytes === $spool['spool']['persisted_byte_count'], 'Canonical 205-row vector or final associations were not exact.' );

$traced_scan_store = new FL_Producer_Trace_Scan_Store( $scan_store );
$traced_spool_store = new FL_Producer_Trace_Spool_Store( $spool_store );
$enumerator = new Free_Library_Local_Mount_Ready_Spool_Scan_Enumerator( $source_uuid, 1, 'library', $allowlist, $traced_scan_store, $traced_spool_store );
$scan = $scan_store->inspect_session( array( 'schema_version' => 1, 'scan_ref' => 'scan_v1_producer_books' ) );
fl_producer_ok( $scan, 'Cursor-v3 producer scan did not reread.' );
$premature_terminal = $spool_store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $ready['spool']['spool_ref'], 'revision' => $ready['spool']['revision'], 'actor_id' => $actor ) );
fl_producer_require( 'conflict' === ( $premature_terminal['state'] ?? null ) && 'conflict' === ( $premature_terminal['reason_code'] ?? null ), 'An unbound prepared cursor-v3 session did not pin its ready spool.' );
$enumeration_pages = 0;
while ( 3 > $enumeration_pages ) {
	$cursor = $scan_store->load_cursor( array( 'schema_version' => 1, 'scan_ref' => 'scan_v1_producer_books', 'revision' => $scan['session']['revision'], 'cursor_fingerprint' => $scan['session']['cursor_fingerprint'] ) );
	fl_producer_require( 'ok' === ( $cursor['state'] ?? null ) && is_array( $cursor['cursor'] ?? null ), 'Cursor-v3 private expected cursor did not load.' );
	$enumeration_request = array(
		'schema_version'              => 1,
		'scan_ref'                    => 'scan_v1_producer_books',
		'expected_revision'           => $scan['session']['revision'],
		'expected_cursor_fingerprint' => $scan['session']['cursor_fingerprint'],
		'expected_counts'             => $scan['session']['counts'],
		'expected_cursor'             => $cursor['cursor'],
		'spool_ref'                    => $spool['spool']['spool_ref'],
		'spool_revision'               => $spool['spool']['revision'],
		'manifest_fingerprint'         => $spool['spool']['manifest_fingerprint'],
		'expected_entry_count'         => $spool['spool']['expected_entry_count'],
		'expected_byte_count'          => $spool['spool']['expected_byte_count'],
		'actor'                       => $actor,
		'limit'                       => 100,
	);
	if ( 0 === $enumeration_pages ) {
		$traced_scan_store->lose_next_apply_response = true;
	}
	$enumerated = $enumerator->enumerate_page( $enumeration_request );
	if ( 0 === $enumeration_pages ) {
		fl_producer_require( 'unavailable' === ( $enumerated['state'] ?? null ) && 'transient_failure' === ( $enumerated['reason_code'] ?? null ), 'Cursor-v3 lost response was not surfaced after the real page commit.' );
		$committed = $scan_store->inspect_session( array( 'schema_version' => 1, 'scan_ref' => 'scan_v1_producer_books' ) );
		fl_producer_require( 'ok' === ( $committed['state'] ?? null ) && 2 === ( $committed['session']['revision'] ?? null ) && 100 === ( $committed['session']['counts']['examined_count'] ?? null ), 'Cursor-v3 lost response did not retain exactly one real page commit.' );
		$enumerated = $enumerator->enumerate_page( $enumeration_request );
		fl_producer_require( 2 === ( $enumerated['session']['revision'] ?? null ) && 100 === ( $enumerated['session']['counts']['examined_count'] ?? null ), 'Cursor-v3 identical retry duplicated or changed the real page commit.' );
	}
	fl_producer_ok(
		$enumerated,
		'Cursor-v3 did not consume an exact ready-spool page (' . ( $enumerated['state'] ?? 'missing' ) . '/' . ( $enumerated['reason_code'] ?? 'missing' ) . '; ' . implode( ',', array_merge( $traced_scan_store->trace, $traced_spool_store->trace ) ) . ').'
	);
	$scan = $enumerated;
	++$enumeration_pages;
}
fl_producer_require( 3 === $enumeration_pages && 4 === $scan['session']['revision'] && 205 === $scan['session']['counts']['examined_count'] && 204 === $scan['session']['counts']['observed_count'] && 1 === $scan['session']['counts']['finding_count'], 'Cursor-v3 did not commit the exact 205-entry mixed-page totals.' );
$enumerated_cursor = $scan_store->load_cursor( array( 'schema_version' => 1, 'scan_ref' => 'scan_v1_producer_books', 'revision' => $scan['session']['revision'], 'cursor_fingerprint' => $scan['session']['cursor_fingerprint'] ) );
fl_producer_require( 'ok' === ( $enumerated_cursor['state'] ?? null ) && true === ( $enumerated_cursor['cursor']['complete'] ?? null ) && 205 === ( $enumerated_cursor['cursor']['after_ordinal'] ?? null ) && $spool['spool']['spool_ref'] === ( $enumerated_cursor['cursor']['spool_ref'] ?? null ), 'Cursor-v3 did not retain its exact completed spool binding.' );
$complete_cursor_terminal = $spool_store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $ready['spool']['spool_ref'], 'revision' => $ready['spool']['revision'], 'actor_id' => $actor ) );
fl_producer_require( 'conflict' === ( $complete_cursor_terminal['state'] ?? null ) && 'conflict' === ( $complete_cursor_terminal['reason_code'] ?? null ), 'A complete cursor released its ready spool before separate session completion.' );
$completed_scan = $scan_store->complete_session( array( 'schema_version' => 1, 'scan_ref' => 'scan_v1_producer_books', 'expected_revision' => $scan['session']['revision'], 'expected_cursor_fingerprint' => $scan['session']['cursor_fingerprint'], 'actor' => $actor ) );
fl_producer_ok( $completed_scan, 'Cursor-v3 session did not complete separately.' );
$reviewed_scan = $scan_store->review_status( array( 'schema_version' => 1, 'scan_ref' => 'scan_v1_producer_books' ) );
fl_producer_require( 'ok' === ( $reviewed_scan['state'] ?? null ) && 'current' === ( $reviewed_scan['review_status'] ?? null ), 'Cursor-v3 completed review was not current.' );
$scan_entry_count = $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$tables['source_scan_entries']} e INNER JOIN {$tables['source_scan_sessions']} s ON s.id = e.scan_id WHERE s.scan_ref = %s", 'scan_v1_producer_books' ) ); // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- validated disposable descriptor.
fl_producer_require( is_numeric( $scan_entry_count ) && 205 === (int) $scan_entry_count, 'Cursor-v3 exact memberships were not durable.' );

$release = array( 'schema_version' => 1, 'spool_ref' => $ready['spool']['spool_ref'], 'producer_revision' => $ready['progress']['revision'], 'producer_fingerprint' => $ready['progress']['state_fingerprint'], 'actor_id' => $actor );
$released = $producer->release( $release );
fl_producer_require( 'released' === ( $released['state'] ?? null ) && $released === $producer->release( $release ), 'Released private receipt was not exact-replayable.' );
$terminal = $spool_store->terminalize( array( 'schema_version' => 1, 'spool_ref' => $ready['spool']['spool_ref'], 'revision' => $ready['spool']['revision'], 'actor_id' => $actor ) );
fl_producer_ok( $terminal, 'Could not prepare canonical spool purge.' );
$purging = $terminal['spool'];
for ( $i = 0; $i < 3; ++$i ) {
	$prepared = $spool_store->prepare_cleanup( array( 'schema_version' => 1, 'spool_ref' => $ready['spool']['spool_ref'], 'revision' => $purging['revision'], 'limit' => 100 ) );
	fl_producer_ok( $prepared, 'Could not prepare canonical purge page.' );
	$cleaned = $spool_store->cleanup( array( 'schema_version' => 1, 'spool_ref' => $ready['spool']['spool_ref'], 'revision' => $purging['revision'], 'cleanup_plan' => $prepared['page'], 'actor_id' => $actor ) );
	fl_producer_ok( $cleaned, 'Could not apply canonical purge page.' );
	$purging = $cleaned['spool'];
}
fl_producer_require( 'purged' === $purging['lifecycle_state'] && 0 === $purging['persisted_entry_count'] && 'released' === ( $producer->release( $release )['state'] ?? null ), 'Released receipt was not associated with canonical purged header.' );

$failure_initial = array( 'schema_version' => 1, 'scan_ref' => 'scan_v1_producer_failure', 'spool_ref' => null, 'producer_revision' => null, 'producer_fingerprint' => null, 'directory_locator' => 'failure', 'entry_quota' => 10, 'byte_quota' => 1000, 'step_limit' => 10, 'actor_id' => $actor );
$failed = $failing_producer->advance( $failure_initial );
fl_producer_require( 'failed' === ( $failed['state'] ?? null ) && 'process_failed' === ( $failed['reason_code'] ?? null ), 'Nonzero-find process failure was not surfaced.' );
$after_failure = $private_inner->inspect( $failed['spool']['spool_ref'] );
fl_producer_require( 'ok' === ( $after_failure['state'] ?? null ) && 'listing' === ( $after_failure['progress']['stage'] ?? null ) && 0 === $after_failure['progress']['entry_count'], 'Failed listing retained partial private names.' );
$failure_result = $producer->advance( $failure_initial );
for ( $attempt = 0; $attempt < 12 && 'ready' !== ( $failure_result['state'] ?? null ); ++$attempt ) {
	$failure_result = $producer->advance( fl_producer_resume( $failure_result, 'scan_v1_producer_failure', 'failure', 10, 1000, $actor ) );
}
fl_producer_require( 'ready' === ( $failure_result['state'] ?? null ), 'Restart after forced find failure did not succeed.' );

$lost_initial = array( 'schema_version' => 1, 'scan_ref' => 'scan_v1_producer_lost', 'spool_ref' => null, 'producer_revision' => null, 'producer_fingerprint' => null, 'directory_locator' => 'books', 'entry_quota' => 250, 'byte_quota' => 100000, 'step_limit' => 10, 'actor_id' => $actor );
$lost = $producer->advance( $lost_initial );
for ( $attempt = 0; $attempt < 16 && ( 'ingesting' !== ( $lost['progress']['stage'] ?? null ) || 1 !== ( $lost['progress']['next_ordinal'] ?? null ) ); ++$attempt ) {
	$lost = $producer->advance( fl_producer_resume( $lost, 'scan_v1_producer_lost', 'books', 250, 100000, $actor ) );
}
fl_producer_require( 'ingesting' === ( $lost['progress']['stage'] ?? null ) && 1 === ( $lost['progress']['next_ordinal'] ?? null ), 'Could not reach pre-append lost-checkpoint state.' );
$private->snapshot( $lost['spool']['spool_ref'] );
$private->restore_after_checkpoint = true;
$lost_failure = $producer->advance( fl_producer_resume( $lost, 'scan_v1_producer_lost', 'books', 250, 100000, $actor ) );
fl_producer_require( 'failed' === ( $lost_failure['state'] ?? null ) && 'transient_failure' === ( $lost_failure['reason_code'] ?? null ), 'Lost private append checkpoint was not surfaced.' );
$after_lost_append = $spool_store->inspect( array( 'schema_version' => 1, 'spool_ref' => $lost['spool']['spool_ref'] ) );
fl_producer_ok( $after_lost_append, 'Lost-checkpoint spool did not reread.' );
fl_producer_require( 100 === $after_lost_append['spool']['persisted_entry_count'], 'Lost private checkpoint did not follow a committed canonical append.' );
$lost_replayed = $producer->advance( fl_producer_resume( $lost, 'scan_v1_producer_lost', 'books', 250, 100000, $actor ) );
$after_lost_replay = $spool_store->inspect( array( 'schema_version' => 1, 'spool_ref' => $lost['spool']['spool_ref'] ) );
fl_producer_ok( $after_lost_replay, 'Lost-checkpoint replay spool did not reread.' );
fl_producer_require( 'progress' === ( $lost_replayed['state'] ?? null ) && 101 === ( $lost_replayed['progress']['next_ordinal'] ?? null ) && $after_lost_append['spool'] === $after_lost_replay['spool'], 'Lost private checkpoint replay changed canonical state or duplicated an append.' );
for ( $attempt = 0; $attempt < 12 && 'ready' !== ( $lost_replayed['state'] ?? null ); ++$attempt ) {
	$lost_replayed = $producer->advance( fl_producer_resume( $lost_replayed, 'scan_v1_producer_lost', 'books', 250, 100000, $actor ) );
}
fl_producer_require( 'ready' === ( $lost_replayed['state'] ?? null ), 'Lost private checkpoint replay did not resume to ready.' );

printf( "producer-real-store: ok\n" );
