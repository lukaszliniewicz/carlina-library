<?php
/** Focused contract tests for the detached local-private managed-blob store. */

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );
define( 'ARRAY_A', 'ARRAY_A' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/interface-free-library-blob-store.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-local-private-blob-store.php';

function local_private_blob_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

final class Local_Private_Blob_Fake_DB {
	public $last_error = '';
	public $rows = array();
	public $writes = 0;
	public $queries = 0;
	public $query_shapes = array();
	public $fail_updates = false;
	private $prepared = array();
	private $sequence = 0;

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$key = '__blob_' . ++$this->sequence;
		$this->prepared[ $key ] = array( $query, $args );
		return $key;
	}

	public function query( $prepared ) {
		++$this->queries;
		$entry = $this->prepared[ $prepared ] ?? null;
		$this->last_error = '';
		if ( ! is_array( $entry ) ) {
			$this->last_error = 'unexpected query';
			return false;
		}
		$query = $entry[0];
		$args  = $entry[1];
		$this->query_shapes[] = $query;
		if ( 0 === strpos( $query, 'INSERT INTO ' ) ) {
			foreach ( $this->rows as $existing ) {
				if ( $existing['store_ref_fingerprint'] === $args[3] && $existing['object_ref_fingerprint'] === $args[5] ) {
					$this->last_error = 'Duplicate entry for store_object';
					return false;
				}
			}
			$null_media = false !== strpos( $query, '%d, NULL, \'pending\'' );
			$time_offset = $null_media ? 8 : 9;
			$this->rows[] = array(
				'id'                       => count( $this->rows ) + 1,
				'blob_uuid'               => $args[0],
				'store_kind'              => $args[1],
				'store_ref'               => $args[2],
				'store_ref_fingerprint'   => $args[3],
				'object_ref'              => $args[4],
				'object_ref_fingerprint'  => $args[5],
				'integrity_algorithm'     => 'sha256',
				'integrity_fingerprint'   => $args[6],
				'size_bytes'              => $args[7],
				'media_type'              => $null_media ? null : $args[8],
				'lifecycle_state'         => 'pending',
				'revision'                => 1,
				'created_by'              => null,
				'updated_by'              => null,
				'created_at'              => $args[ $time_offset ],
				'updated_at'              => $args[ $time_offset + 1 ],
			);
			++$this->writes;
			return 1;
		}
		if ( 0 === strpos( $query, 'UPDATE ' ) ) {
			if ( $this->fail_updates ) {
				return 0;
			}
			foreach ( $this->rows as &$row ) {
				if ( $row['blob_uuid'] === $args[2] && 'pending' === $row['lifecycle_state'] && $row['revision'] === (int) $args[3] ) {
					$row['lifecycle_state'] = $args[0];
					++$row['revision'];
					$row['updated_at'] = $args[1];
					++$this->writes;
					unset( $row );
					return 1;
				}
			}
			unset( $row );
			return 0;
		}
		$this->last_error = 'unexpected query';
		return false;
	}

	public function get_row( $prepared, $format = 'ARRAY_A' ) {
		$entry = $this->prepared[ $prepared ] ?? null;
		if ( ! is_array( $entry ) ) {
			$this->last_error = 'unexpected read';
			return null;
		}
		$args = $entry[1];
		if ( false !== strpos( $entry[0], 'WHERE blob_uuid = %s' ) ) {
			foreach ( $this->rows as $row ) {
				if ( $row['blob_uuid'] === $args[0] ) {
					return $row;
				}
			}
			return null;
		}
		foreach ( $this->rows as $row ) {
			if ( $row['store_ref_fingerprint'] === $args[0] && $row['object_ref_fingerprint'] === $args[1] ) {
				return $row;
			}
		}
		return null;
	}
}

function local_private_blob_schema_report( bool $verified = true ): array {
	return array(
		'verified'            => $verified,
		'phase'               => 'verify',
		'schema_version'      => 12,
		'target_schema_version' => 12,
		'status'              => 'verified',
		'phase_state'         => 'verified',
		'schema_state'        => 'ready',
		'marker_state'        => 'valid',
		'marker_status'       => 'ready',
		'marker_schema_version' => 12,
		'writes'              => array( 'tables' => array(), 'options' => array() ),
		'errors'              => array(),
	);
}

function local_private_blob_factory( string $private, string $public, Local_Private_Blob_Fake_DB $db, $schema = null, array $filesystem = array() ): Free_Library_Local_Private_Blob_Store {
	$uuid_counter = 0;
	$uuid = static function () use ( &$uuid_counter ): string { ++$uuid_counter; return sprintf( '11111111-1111-4111-8111-%012d', $uuid_counter ); };
	$clock = static function (): string { return '2026-08-25 12:00:00'; };
	$token = static function (): string { return 'aaaaaaaaaaaaaaaaaaaaaaaaaaaaaaaa'; };
	$schema = null === $schema ? static function (): array { return local_private_blob_schema_report(); } : $schema;
	return new Free_Library_Local_Private_Blob_Store( $db, 'wp_', $schema, 'library', 'Private Library', $private, array( $public ), 1048576, $uuid, $clock, $token, $filesystem );
}

$root = sys_get_temp_dir() . '/free-library-private-blob-' . getmypid();
$private = $root . '/private';
$public  = $root . '/public';
mkdir( $private, 0700, true );
mkdir( $public, 0700, true );
chmod( $private, 0700 );
chmod( $public, 0700 );

$construction_calls = 0;
$construction_schema = static function () use ( &$construction_calls ): array { ++$construction_calls; return local_private_blob_schema_report(); };
$construction_db = new Local_Private_Blob_Fake_DB();
$construction = new Free_Library_Local_Private_Blob_Store( $construction_db, 'wp_', $construction_schema, 'library', 'Private Library', $root . '/not-created', array( $public ), 1048576 );
local_private_blob_assert( 0 === $construction_calls && 0 === $construction_db->queries && 0 === $construction_db->writes, 'Construction must perform no schema or filesystem I/O.' );

$db = new Local_Private_Blob_Fake_DB();
$store = local_private_blob_factory( $private, $public, $db );
$descriptor = $store->descriptor();
local_private_blob_assert( array( 'put', 'stat', 'read' ) === $descriptor['capabilities']['values'], 'Descriptor must advertise exactly put/stat/read.' );
local_private_blob_assert( false === strpos( serialize( $descriptor ), $private ) && false === strpos( serialize( $descriptor ), $public ), 'Descriptor must not expose configured paths.' );

$content = 'private managed bytes';
$integrity = hash( 'sha256', $content );
$idempotency = hash( 'sha256', 'command-one' );
$handle = fopen( 'php://temp', 'w+b' );
fwrite( $handle, $content );
rewind( $handle );
$request = array( 'schema_version' => 1, 'content_handle' => $handle, 'media_type' => 'application/pdf', 'size_bytes' => strlen( $content ), 'integrity' => $integrity, 'idempotency_fingerprint' => $idempotency );
$put = $store->put( $request );
local_private_blob_assert( 'ok' === $put['state'] && 'accepted' === $put['reason_code'] && 'available' === $put['managed_blob_ref']['lifecycle_state'], 'A valid stream must publish and become available.' );
local_private_blob_assert( is_resource( $handle ), 'The caller-owned stream must remain open.' );
$writes_after_put = $db->writes;

$retry_handle = fopen( 'php://temp', 'w+b' );
fwrite( $retry_handle, $content );
rewind( $retry_handle );
$retry_request = $request;
$retry_request['content_handle'] = $retry_handle;
$retry = $store->put( $retry_request );
local_private_blob_assert( 'ok' === $retry['state'] && $retry['managed_blob_ref'] === $put['managed_blob_ref'], 'An exact retry must be idempotent.' );
local_private_blob_assert( $db->writes === $writes_after_put, 'An exact available retry must not write the database.' );

$null_content = 'private bytes without a media claim';
$null_private = $root . '/null-private';
$null_public = $root . '/null-public';
mkdir( $null_private, 0700 );
mkdir( $null_public, 0700 );
$null_db = new Local_Private_Blob_Fake_DB();
$null_store = local_private_blob_factory( $null_private, $null_public, $null_db );
$null_handle = fopen( 'php://temp', 'w+b' );
fwrite( $null_handle, $null_content );
rewind( $null_handle );
$null_request = array( 'schema_version' => 1, 'content_handle' => $null_handle, 'media_type' => null, 'size_bytes' => strlen( $null_content ), 'integrity' => hash( 'sha256', $null_content ), 'idempotency_fingerprint' => hash( 'sha256', 'command-null-media' ) );
$null_put = $null_store->put( $null_request );
local_private_blob_assert( 'ok' === $null_put['state'] && null === $null_db->rows[0]['media_type'], 'A null media type must remain SQL NULL through exact publication readback.' );
$null_insert_sql = null;
foreach ( $null_db->query_shapes as $shape ) {
	if ( 0 === strpos( $shape, 'INSERT INTO ' ) ) { $null_insert_sql = $shape; break; }
}
local_private_blob_assert( is_string( $null_insert_sql ) && false !== strpos( $null_insert_sql, '%d, NULL, \'pending\'' ), 'A null media type is emitted as SQL NULL rather than a string placeholder.' );

$conflicting = $retry_request;
$conflicting['size_bytes'] = strlen( $content ) + 1;
$conflict = $store->put( $conflicting );
local_private_blob_assert( 'conflict' === $conflict['state'] && 'conflict' === $conflict['reason_code'], 'Different intent reusing a key must conflict.' );

$stat = $store->stat( $put['managed_blob_ref'] );
local_private_blob_assert( 'ok' === $stat['state'] && 'accepted' === $stat['reason_code'], 'Stat must verify the available private object.' );
$target = $private . '/objects/' . substr( $idempotency, 0, 2 ) . '/' . substr( $idempotency, 2, 2 ) . '/' . $idempotency . '.blob';
$stored_row = $db->rows[0];
$db->rows[0]['store_ref'] = 'other-store';
$db->rows[0]['store_ref_fingerprint'] = hash( 'sha256', 'other-store' );
local_private_blob_assert( 'unavailable' === $store->stat( $put['managed_blob_ref'] )['state'], 'A row owned by another local-private store must not be accepted by UUID and integrity alone.' );
$db->rows[0] = $stored_row;
$writes_before_corruption = $db->writes;
file_put_contents( $target, str_repeat( 'x', strlen( $content ) ) );
chmod( $target, 0600 );
$corrupt_stat = $store->stat( $put['managed_blob_ref'] );
local_private_blob_assert( 'unavailable' === $corrupt_stat['state'] && $writes_before_corruption === $db->writes, 'Stat must detect corrupt physical bytes without repairing database state.' );
file_put_contents( $target, $content );
chmod( $target, 0600 );
$context = array(
	'schema_version' => 1,
	'operation' => 'content.read',
	'subject_kind' => 'item',
	'subject_id' => 7,
	'asset_binding_fingerprint' => hash( 'sha256', 'binding' ),
	'source_configuration_generation' => null,
	'authorization_decision_fingerprint' => hash( 'sha256', 'decision' ),
	'request_id' => 'request-aaaaaaaaaaaa',
	'range' => null,
	'issued_at' => '2026-08-25 12:00:00',
);
$read = $store->open_read( $put['managed_blob_ref'], $context );
local_private_blob_assert( 'ok' === $read['state'] && is_resource( $read['read_handle'] ) && strlen( stream_get_contents( $read['read_handle'] ) ) === strlen( $content ), 'Open read must return a verified, rewound handle.' );
fclose( $read['read_handle'] );
$bad_context = $context;
$bad_context['source_configuration_generation'] = 1;
$bad_read = $store->open_read( $put['managed_blob_ref'], $bad_context );
local_private_blob_assert( 'failed' === $bad_read['state'] && 'invalid_request' === $bad_read['reason_code'], 'A non-null source generation must be rejected.' );

$delete_before = $db->writes;
$audit = array( 'schema_version' => 1, 'audit_id' => 'audit-aaaaaaaaaaaa', 'asset_fingerprint' => hash( 'sha256', 'asset' ), 'reference_count' => 0, 'checked_at' => '2026-08-25 12:00:00', 'expires_at' => '2026-08-25 13:00:00' );
$delete = $store->request_delete( $put['managed_blob_ref'], $audit );
local_private_blob_assert( 'unavailable' === $delete['state'] && 'not_ready' === $delete['reason_code'] && $db->writes === $delete_before, 'Deletion must remain a validated no-write stub.' );

$bad_handle = fopen( 'php://temp', 'w+b' );
fwrite( $bad_handle, 'wrong' );
rewind( $bad_handle );
$bad_request = $request;
$bad_request['content_handle'] = $bad_handle;
$bad_request['size_bytes'] = 5;
$bad_request['idempotency_fingerprint'] = hash( 'sha256', 'command-two' );
$bad = $store->put( $bad_request );
local_private_blob_assert( 'failed' === $bad['state'] && 'invalid_request' === $bad['reason_code'], 'Digest/size mismatch must fail without publication.' );
$bad_target = $private . '/objects/' . substr( $bad_request['idempotency_fingerprint'], 0, 2 ) . '/' . substr( $bad_request['idempotency_fingerprint'], 2, 2 ) . '/' . $bad_request['idempotency_fingerprint'] . '.blob';
file_put_contents( $bad_target, 'other' );
chmod( $bad_target, 0600 );
rewind( $bad_handle );
$quarantined = $store->put( $bad_request );
local_private_blob_assert( 'conflict' === $quarantined['state'] && 'quarantined' === $quarantined['reason_code'] && 'quarantined' === $quarantined['managed_blob_ref']['lifecycle_state'] && 2 === $db->rows[1]['revision'], 'A conflicting physical target must report quarantine only after the exact lifecycle CAS/readback.' );

$oversized_content = str_repeat( 'z', 20000 );
$oversized_handle = fopen( 'php://temp', 'w+b' );
fwrite( $oversized_handle, $oversized_content );
rewind( $oversized_handle );
$oversized_request = array( 'schema_version' => 1, 'content_handle' => $oversized_handle, 'media_type' => null, 'size_bytes' => 1, 'integrity' => hash( 'sha256', 'z' ), 'idempotency_fingerprint' => hash( 'sha256', 'command-three' ) );
$oversized = $store->put( $oversized_request );
local_private_blob_assert( 'failed' === $oversized['state'] && 'invalid_request' === $oversized['reason_code'] && ftell( $oversized_handle ) <= 8192, 'Declared-size overflow must stop in the first bounded chunk instead of consuming toward the global ceiling.' );
$oversized_target = $private . '/objects/' . substr( $oversized_request['idempotency_fingerprint'], 0, 2 ) . '/' . substr( $oversized_request['idempotency_fingerprint'], 2, 2 ) . '/' . $oversized_request['idempotency_fingerprint'] . '.blob';
file_put_contents( $oversized_target, 'x' );
chmod( $oversized_target, 0600 );
rewind( $oversized_handle );
$db->fail_updates = true;
$failed_quarantine = $store->put( $oversized_request );
$db->fail_updates = false;
local_private_blob_assert( 'unavailable' === $failed_quarantine['state'] && 'pending' === $failed_quarantine['managed_blob_ref']['lifecycle_state'] && 'pending' === $db->rows[2]['lifecycle_state'], 'A failed quarantine CAS must remain pending and must never fabricate a quarantined reference.' );

$race_private = $root . '/race-private';
$race_public = $root . '/race-public';
mkdir( $race_private, 0700 );
mkdir( $race_public, 0700 );
$race_content = 'race-safe-bytes';
$race_fingerprint = hash( 'sha256', 'command-race' );
$race_public_shard = $race_public . '/' . substr( $race_fingerprint, 0, 2 ) . '/' . substr( $race_fingerprint, 2, 2 );
mkdir( $race_public_shard, 0700, true );
$race_swapped = false;
$race_filesystem = array(
	'fread' => static function ( $stream, int $length ) use ( &$race_swapped, $race_private, $race_public ) {
		if ( ! $race_swapped ) {
			$race_swapped = true;
			rename( $race_private . '/objects', $race_private . '/objects-safe' );
			symlink( $race_public, $race_private . '/objects' );
		}
		return fread( $stream, $length );
	},
);
$race_db = new Local_Private_Blob_Fake_DB();
$race_store = local_private_blob_factory( $race_private, $race_public, $race_db, null, $race_filesystem );
$race_handle = fopen( 'php://temp', 'w+b' );
fwrite( $race_handle, $race_content );
rewind( $race_handle );
$race_request = array( 'schema_version' => 1, 'content_handle' => $race_handle, 'media_type' => null, 'size_bytes' => strlen( $race_content ), 'integrity' => hash( 'sha256', $race_content ), 'idempotency_fingerprint' => $race_fingerprint );
$race_result = $race_store->put( $race_request );
$race_public_target = $race_public_shard . '/' . $race_fingerprint . '.blob';
local_private_blob_assert( $race_swapped && 'unavailable' === $race_result['state'] && ! file_exists( $race_public_target ), 'A post-layout intermediate symlink swap must fail before private bytes can be linked into the public tree.' );
unlink( $race_private . '/objects' );
rename( $race_private . '/objects-safe', $race_private . '/objects' );

$overlap_store = local_private_blob_factory( $private, $private, new Local_Private_Blob_Fake_DB() );
$overlap = $overlap_store->readiness();
local_private_blob_assert( 'incompatible' === $overlap['state'] && 'conflict' === $overlap['reason_code'], 'Private/public root overlap must be incompatible.' );
$root_public_store = local_private_blob_factory( $private, '/', new Local_Private_Blob_Fake_DB() );
local_private_blob_assert( 'incompatible' === $root_public_store->readiness()['state'], 'The filesystem root as a public root must overlap every private root.' );

chmod( $private, 0770 );
local_private_blob_assert( 'unavailable' === $store->readiness()['state'], 'A group-writable private root must be unavailable.' );
chmod( $private, 0700 );
$symlink_target = $root . '/symlink-target';
$symlink_root = $root . '/symlink-root';
mkdir( $symlink_target, 0700 );
symlink( $symlink_target, $symlink_root );
$symlink_store = local_private_blob_factory( $symlink_root, $public, new Local_Private_Blob_Fake_DB() );
local_private_blob_assert( 'unavailable' === $symlink_store->readiness()['state'], 'A symlinked private root must fail closed.' );

$schema_unavailable = local_private_blob_factory( $private, $public, new Local_Private_Blob_Fake_DB(), static function (): array { return local_private_blob_schema_report( false ); } );
$schema_result = $schema_unavailable->readiness();
local_private_blob_assert( 'unavailable' === $schema_result['state'], 'An unavailable schema must fail readiness closed.' );

fclose( $handle );
fclose( $retry_handle );
fclose( $bad_handle );
fclose( $oversized_handle );
fclose( $race_handle );
unlink( $symlink_root );
$files = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
foreach ( $files as $file ) {
	if ( $file->isDir() ) {
		rmdir( $file->getPathname() );
	} else {
		unlink( $file->getPathname() );
	}
}
rmdir( $root );
fwrite( STDOUT, "PASS: local private blob store\n" );
