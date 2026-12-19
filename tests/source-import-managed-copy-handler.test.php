<?php
/**
 * Focused characterization for the require-only managed-copy composition.
 *
 * The fakes below deliberately model the protected, exact envelopes used by
 * the production journal, reader, and managed-blob store. They also retain a
 * shared event log so this test can prove that no database transaction is
 * held across source or blob I/O.
 */
define( 'ABSPATH', __DIR__ . '/' );
require_once __DIR__ . '/../free-library/includes/core/class-free-library-source-import-managed-copy-handler.php';

function managed_copy_assert( $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

function managed_copy_assert_same( $expected, $actual, string $message ): void {
	managed_copy_assert( $expected === $actual, $message . ' (expected ' . var_export( $expected, true ) . ', got ' . var_export( $actual, true ) . ')' );
}

function managed_copy_uuid( string $last_octet ): string {
	return '11111111-1111-4111-8111-11111111111' . $last_octet;
}

function managed_copy_application_ref(): string {
	return 'import_application_v1_00000000-0000-4000-8000-000000000000';
}

function managed_copy_scan_ref(): string {
	return 'scan_v1_00000000-0000-4000-8000-000000000000';
}

function managed_copy_fingerprint( string $letter ): string {
	return str_repeat( $letter, 64 );
}

function managed_copy_descriptor( string $state, int $revision ): array {
	$created = '2026-08-28 10:00:00';
	$updated = $created;
	$blob    = null;
	$applied = null;
	if ( 'copying' === $state ) {
		$updated = '2026-08-28 10:00:01';
	} elseif ( 'blob_ready' === $state ) {
		$updated = '2026-08-28 10:00:02';
		$blob    = $updated;
	} elseif ( 'applied' === $state ) {
		$updated = '2026-08-28 10:00:03';
		$blob    = '2026-08-28 10:00:02';
		$applied = $updated;
	}

	return array(
		'application_ref' => managed_copy_application_ref(),
		'revision'        => $revision,
		'lifecycle_state' => $state,
		'recovery_state'  => 'none',
		'strategy'        => 'copy_to_managed_blob',
		'created_at'      => $created,
		'updated_at'      => $updated,
		'prepared_at'     => $created,
		'blob_ready_at'   => $blob,
		'applied_at'      => $applied,
	);
}

function managed_copy_blob( string $fingerprint = 'a', string $last_octet = '1' ): array {
	return array(
		'schema_version'  => 1,
		'blob_id'         => managed_copy_uuid( $last_octet ),
		'store_kind'      => 'local_private',
		'integrity'       => array(
			'algorithm'   => 'sha256',
			'fingerprint' => managed_copy_fingerprint( $fingerprint ),
		),
		'lifecycle_state' => 'available',
	);
}

function managed_copy_ok_journal( array $application ): array {
	return array(
		'schema_version' => 1,
		'state'          => 'ok',
		'application'    => $application,
		'reason_code'    => 'accepted',
	);
}

function managed_copy_error_journal( string $state = 'conflict', string $reason = 'conflict' ): array {
	return array(
		'schema_version' => 1,
		'state'          => $state,
		'application'    => null,
		'reason_code'    => $reason,
	);
}

function managed_copy_request( int $revision = 1 ): array {
	return array(
		'schema_version'    => 1,
		'application_ref'   => managed_copy_application_ref(),
		'expected_revision' => $revision,
	);
}

final class FL_Managed_Copy_Test_Throw {
}

final class FL_Managed_Copy_Test_Store implements Free_Library_Blob_Store {
	/** @var array<int,array<int,mixed>> */
	public $events = array();
	/** @var array<int,array<string,mixed>> */
	public $put_requests = array();
	/** @var array<int,array<string,mixed>> */
	public $stat_requests = array();
	/** @var array<int,mixed> */
	public $put_results = array();
	/** @var array<int,mixed> */
	public $stat_results = array();
	/** @var array<string,mixed> */
	public $blob;

	public function __construct( array &$events, ?array $blob = null ) {
		$this->events =& $events;
		$this->blob   = $blob ?? managed_copy_blob();
	}

	public function descriptor(): array {
		return array();
	}

	public function put( array $request ): array {
		$this->events[]       = array( 'store', 'put' );
		$this->put_requests[] = $request;
		$result               = count( $this->put_results ) > 0 ? array_shift( $this->put_results ) : array(
			'schema_version'   => 1,
			'state'            => 'ok',
			'managed_blob_ref' => $this->blob,
			'reason_code'      => 'accepted',
		);
		if ( $result instanceof FL_Managed_Copy_Test_Throw ) {
			throw new RuntimeException( 'put failure' );
		}
		return $result;
	}

	public function stat( array $reference ): array {
		$this->events[]        = array( 'store', 'stat' );
		$this->stat_requests[] = $reference;
		$result                = count( $this->stat_results ) > 0 ? array_shift( $this->stat_results ) : array(
			'schema_version'   => 1,
			'state'            => 'ok',
			'managed_blob_ref' => $this->blob,
			'reason_code'      => 'accepted',
		);
		if ( $result instanceof FL_Managed_Copy_Test_Throw ) {
			throw new RuntimeException( 'stat failure' );
		}
		return $result;
	}

	public function open_read( array $reference, array $context ): array {
		throw new RuntimeException( 'open_read is outside the managed-copy test boundary' );
	}

	public function request_delete( array $reference, array $audit ): array {
		throw new RuntimeException( 'request_delete is outside the managed-copy test boundary' );
	}
}

final class FL_Managed_Copy_Test_Reader {
	/** @var array<int,array<int,mixed>> */
	public $events = array();
	/** @var array<int,array<string,mixed>> */
	public $prehash_requests = array();
	/** @var array<int,array<string,mixed>> */
	public $stream_receipts = array();
	/** @var array<int,mixed> */
	public $callback_results = array();
	/** @var mixed */
	public $prehash_result;
	/** @var mixed */
	public $stream_result;
	/** @var bool */
	public $invoke_callback = true;
	/** @var array<string,mixed> */
	public $stream_metadata;
	/** @var mixed */
	public $stream_content = 'abc';

	public function __construct( array &$events ) {
		$this->events          =& $events;
		$this->prehash_result  = array(
			'schema_version' => 1,
			'state'          => 'ok',
			'prehash'        => array(
				'schema_version' => 1,
				'receipt_ref'    => managed_copy_fingerprint( 'b' ),
				'size_bytes'     => 3,
				'media_type'     => null,
				'integrity'      => managed_copy_fingerprint( 'a' ),
			),
			'reason_code'    => 'accepted',
		);
		$this->stream_result   = array(
			'schema_version' => 1,
			'state'          => 'ok',
			'consumed_bytes' => 3,
			'reason_code'    => 'accepted',
		);
		$this->stream_metadata = array(
			'schema_version' => 1,
			'size_bytes'     => 3,
			'media_type'     => null,
			'integrity'      => managed_copy_fingerprint( 'a' ),
		);
	}

	public function prehash( array $request ): array {
		$this->events[]           = array( 'reader', 'prehash' );
		$this->prehash_requests[] = $request;
		if ( $this->prehash_result instanceof FL_Managed_Copy_Test_Throw ) {
			throw new RuntimeException( 'prehash failure' );
		}
		return $this->prehash_result;
	}

	public function stream( array $prehash, callable $consumer ): array {
		$this->events[]          = array( 'reader', 'stream' );
		$this->stream_receipts[] = $prehash;
		if ( $this->stream_result instanceof FL_Managed_Copy_Test_Throw ) {
			throw new RuntimeException( 'stream failure' );
		}
		if ( $this->invoke_callback ) {
			$handle = fopen( 'php://temp', 'w+b' );
			fwrite( $handle, $this->stream_content );
			rewind( $handle );
			try {
				$this->callback_results[] = $consumer( $handle, $this->stream_metadata );
			} finally {
				fclose( $handle );
			}
		}
		return $this->stream_result;
	}
}

final class FL_Managed_Copy_Test_Journal {
	/** @var array<int,array<int,mixed>> */
	public $events = array();
	/** @var array<int,array<int,mixed>> */
	public $calls = array();
	/** @var array<int,mixed> */
	public $authority_queue = array();
	/** @var mixed */
	public $begin_result;
	/** @var mixed */
	public $record_result;
	/** @var mixed */
	public $finalize_result;
	/** @var array<string,mixed> */
	public $application;
	/** @var object */
	public $store;
	/** @var string */
	public $application_fingerprint = '';
	/** @var string */
	public $scan_ref = '';
	/** @var string */
	public $entry_fingerprint = '';
	/** @var string */
	public $source_uuid = '';
	/** @var int */
	public $source_generation = 1;
	/** @var mixed */
	public $authority_failure;
	/** @var int */
	public $legacy_mutations = 0;
	/** @var array<string,mixed>|null */
	private $known_blob;

	public function __construct( array &$events, object $store, string $state = 'prepared', int $revision = 1, ?array $known_blob = null ) {
		$this->events                  =& $events;
		$this->store                   = $store;
		$this->application             = managed_copy_descriptor( $state, $revision );
		$this->application_fingerprint = managed_copy_fingerprint( 'c' );
		$this->scan_ref                = managed_copy_scan_ref();
		$this->entry_fingerprint       = managed_copy_fingerprint( 'd' );
		$this->source_uuid             = '22222222-2222-4222-8222-222222222222';
		$this->known_blob              = $known_blob;
	}

	public function begin_copy( array $command, $actor ): array {
		$this->events[] = array( 'journal', 'begin_copy' );
		$this->calls[]  = array( 'begin_copy', $command, $actor );
		if ( null !== $this->begin_result ) {
			return $this->begin_result instanceof FL_Managed_Copy_Test_Throw ? $this->throw_call() : $this->begin_result;
		}
		$this->application = managed_copy_descriptor( 'copying', 2 );
		return managed_copy_ok_journal( $this->application );
	}

	public function load_copy_authority( array $command, $actor ): array {
		$this->events[] = array( 'journal', 'load_copy_authority' );
		$this->calls[]  = array( 'load_copy_authority', $command, $actor );
		if ( null !== $this->authority_failure ) {
			if ( $this->authority_failure instanceof FL_Managed_Copy_Test_Throw ) {
				return $this->throw_call();
			}
			return $this->authority_failure;
		}
		if ( count( $this->authority_queue ) > 0 ) {
			$queued = array_shift( $this->authority_queue );
			if ( $queued instanceof Closure ) {
				return $queued( $this );
			}
			if ( $queued instanceof FL_Managed_Copy_Test_Throw ) {
				return $this->throw_call();
			}
			return $queued;
		}
		return $this->authority();
	}

	public function record_blob_ready( array $command, $actor ): array {
		$this->events[] = array( 'journal', 'record_blob_ready' );
		$this->calls[]  = array( 'record_blob_ready', $command, $actor );
		if ( null !== $this->record_result ) {
			return $this->record_result instanceof FL_Managed_Copy_Test_Throw ? $this->throw_call() : $this->record_result;
		}
		$this->application = managed_copy_descriptor( 'blob_ready', 3 );
		$this->known_blob  = $command['managed_blob_ref'];
		return managed_copy_ok_journal( $this->application );
	}

	public function finalize_binding( array $command, $actor ): array {
		$this->events[] = array( 'journal', 'finalize_binding' );
		$this->calls[]  = array( 'finalize_binding', $command, $actor );
		if ( null !== $this->finalize_result ) {
			return $this->finalize_result instanceof FL_Managed_Copy_Test_Throw ? $this->throw_call() : $this->finalize_result;
		}
		$this->application = managed_copy_descriptor( 'applied', 4 );
		return managed_copy_ok_journal( $this->application );
	}

	public function authority( array $overrides = array() ): array {
		$authority = array(
			'application'                     => $this->application,
			'application_fingerprint'         => $this->application_fingerprint,
			'scan_ref'                        => $this->scan_ref,
			'entry_fingerprint'               => $this->entry_fingerprint,
			'source_uuid'                     => $this->source_uuid,
			'source_configuration_generation' => $this->source_generation,
			'store'                           => $this->store,
			'managed_blob_ref'                => $this->known_blob,
		);
		foreach ( $overrides as $key => $value ) {
			$authority[ $key ] = $value;
		}
		return array(
			'schema_version' => 1,
			'state'          => 'ok',
			'authority'      => $authority,
			'reason_code'    => 'accepted',
		);
	}

	public function legacy_mutation(): void {
		++$this->legacy_mutations;
	}

	private function throw_call(): array {
		throw new RuntimeException( 'journal failure' );
	}
}

function managed_copy_handler( FL_Managed_Copy_Test_Journal $journal, FL_Managed_Copy_Test_Reader $reader ): Free_Library_Source_Import_Managed_Copy_Handler {
	return new Free_Library_Source_Import_Managed_Copy_Handler(
		$journal,
		array( $journal->source_uuid . ':' . $journal->source_generation => $reader )
	);
}

function managed_copy_result_has_forbidden_key( $value ): bool {
	if ( is_array( $value ) ) {
		foreach ( $value as $key => $child ) {
			if ( in_array( $key, array( 'integrity', 'idempotency_fingerprint', 'source', 'path', 'provider', 'content_handle' ), true ) ) {
				return true;
			}
			if ( managed_copy_result_has_forbidden_key( $child ) ) {
				return true;
			}
		}
	}
	return false;
}

/* Prepared rev1: begin, two authority proofs, two-pass read, put, checkpoint,
 * re-stat, and final binding all happen in the expected order. */
$events  = array();
$store   = new FL_Managed_Copy_Test_Store( $events );
$reader  = new FL_Managed_Copy_Test_Reader( $events );
$journal = new FL_Managed_Copy_Test_Journal( $events, $store );
$result  = managed_copy_handler( $journal, $reader )->execute( managed_copy_request(), 7 );
managed_copy_assert_same( 'ok', $result['state'], 'prepared application completes' );
managed_copy_assert_same( 'applied', $result['application']['lifecycle_state'], 'prepared application final state is applied' );
managed_copy_assert_same(
	2,
	count(
		array_filter(
			$journal->calls,
			static function ( array $call ): bool {
				return 'load_copy_authority' === $call[0];
			}
		)
	),
	'source authority is loaded before and after prehash'
);
managed_copy_assert_same( managed_copy_fingerprint( 'c' ), $store->put_requests[0]['idempotency_fingerprint'], 'application fingerprint is blob idempotency key' );
managed_copy_assert_same( managed_copy_scan_ref(), $reader->prehash_requests[0]['scan_ref'], 'reader receives server-derived scan reference' );
managed_copy_assert_same( managed_copy_fingerprint( 'd' ), $reader->prehash_requests[0]['entry_fingerprint'], 'reader receives server-derived entry fingerprint' );
managed_copy_assert( array_key_exists( 'prehash', $reader->prehash_result ) && ! array_key_exists( 'receipt', $reader->prehash_result ), 'reader fixture uses the corrected prehash result member' );
managed_copy_assert_same(
	array(
		array( 'journal', 'begin_copy' ),
		array( 'journal', 'load_copy_authority' ),
		array( 'reader', 'prehash' ),
		array( 'journal', 'load_copy_authority' ),
		array( 'reader', 'stream' ),
		array( 'store', 'put' ),
		array( 'store', 'stat' ),
		array( 'journal', 'record_blob_ready' ),
		array( 'store', 'stat' ),
		array( 'journal', 'finalize_binding' ),
	),
	$events,
	'journal transitions do not span source or blob I/O'
);
managed_copy_assert( ! managed_copy_result_has_forbidden_key( $result ), 'successful result contains no private digest, provider, source, path, or handle data' );
managed_copy_assert( ! array_key_exists( 'integrity', $result['managed_blob'] ), 'successful result redacts blob integrity' );
managed_copy_assert_same( 0, $journal->legacy_mutations, 'managed-copy composition does not mutate legacy catalogue state' );

/* A changed fresh authority after prehash is a no-write conflict. */
$events                     = array();
$store                      = new FL_Managed_Copy_Test_Store( $events );
$reader                     = new FL_Managed_Copy_Test_Reader( $events );
$journal                    = new FL_Managed_Copy_Test_Journal( $events, $store );
$journal->authority_queue[] = static function ( FL_Managed_Copy_Test_Journal $current ): array {
	return $current->authority();
};
$journal->authority_queue[] = static function ( FL_Managed_Copy_Test_Journal $current ): array {
	return $current->authority( array( 'application_fingerprint' => managed_copy_fingerprint( 'e' ) ) );
};
$result                     = managed_copy_handler( $journal, $reader )->execute( managed_copy_request(), 7 );
managed_copy_assert_same( 'conflict', $result['state'], 'fresh authority drift conflicts' );
managed_copy_assert_same( 0, count( $store->put_requests ), 'fresh authority drift performs no blob put' );
managed_copy_assert( ! in_array( array( 'journal', 'record_blob_ready' ), $events, true ), 'fresh authority drift performs no journal checkpoint' );

/* A copying rev2 application with a known blob resumes without reading or
 * putting bytes, but still proves, checkpoints, re-stats, and finalizes. */
$events  = array();
$known   = managed_copy_blob( 'a', '2' );
$store   = new FL_Managed_Copy_Test_Store( $events, $known );
$reader  = new FL_Managed_Copy_Test_Reader( $events );
$journal = new FL_Managed_Copy_Test_Journal( $events, $store, 'copying', 2, $known );
$result  = managed_copy_handler( $journal, $reader )->execute( managed_copy_request( 2 ), 7 );
managed_copy_assert_same( 'ok', $result['state'], 'copying resume completes' );
managed_copy_assert_same( 0, count( $reader->prehash_requests ), 'copying resume skips reader' );
managed_copy_assert_same( 0, count( $store->put_requests ), 'copying resume skips put' );
managed_copy_assert_same( 2, count( $store->stat_requests ), 'copying resume stats before and after checkpoint' );
managed_copy_assert_same( array( 'load_copy_authority', 'record_blob_ready', 'finalize_binding' ), array_column( $journal->calls, 0 ), 'copying resume checkpoints then finalizes' );

/* Blob-ready rev3 resumes with two exact stats and no source read/provider
 * mutation. */
$events  = array();
$known   = managed_copy_blob( 'a', '3' );
$store   = new FL_Managed_Copy_Test_Store( $events, $known );
$reader  = new FL_Managed_Copy_Test_Reader( $events );
$journal = new FL_Managed_Copy_Test_Journal( $events, $store, 'blob_ready', 3, $known );
$result  = managed_copy_handler( $journal, $reader )->execute( managed_copy_request( 3 ), 7 );
managed_copy_assert_same( 'ok', $result['state'], 'blob-ready resume completes' );
managed_copy_assert_same( 0, count( $reader->prehash_requests ), 'blob-ready resume skips reader' );
managed_copy_assert_same( 0, count( $store->put_requests ), 'blob-ready resume skips put' );
managed_copy_assert_same( 2, count( $store->stat_requests ), 'blob-ready resume stats before finalization' );
managed_copy_assert_same( array( 'load_copy_authority', 'finalize_binding' ), array_column( $journal->calls, 0 ), 'blob-ready resume only finalizes' );

/* Applied rev4 is an exact idempotent replay: it stats the known blob and does
 * not repeat any journal transition. */
$events  = array();
$known   = managed_copy_blob( 'a', '4' );
$store   = new FL_Managed_Copy_Test_Store( $events, $known );
$reader  = new FL_Managed_Copy_Test_Reader( $events );
$journal = new FL_Managed_Copy_Test_Journal( $events, $store, 'applied', 4, $known );
$result  = managed_copy_handler( $journal, $reader )->execute( managed_copy_request( 4 ), 7 );
managed_copy_assert_same( 'ok', $result['state'], 'applied replay is successful' );
managed_copy_assert_same( 0, count( $reader->prehash_requests ), 'applied replay skips reader' );
managed_copy_assert_same( 0, count( $store->put_requests ), 'applied replay skips put' );
managed_copy_assert_same( 1, count( $store->stat_requests ), 'applied replay stats known blob' );
managed_copy_assert_same( array( 'load_copy_authority' ), array_column( $journal->calls, 0 ), 'applied replay has no journal transition' );

/* A trailing reader conflict after successful publication preserves the
 * private blob and records blob_ready, but does not create the binding. */
$events                = array();
$store                 = new FL_Managed_Copy_Test_Store( $events );
$reader                = new FL_Managed_Copy_Test_Reader( $events );
$reader->stream_result = array(
	'schema_version' => 1,
	'state'          => 'conflict',
	'consumed_bytes' => null,
	'reason_code'    => 'conflict',
);
$journal               = new FL_Managed_Copy_Test_Journal( $events, $store );
$handler               = managed_copy_handler( $journal, $reader );
$result                = $handler->execute( managed_copy_request(), 7 );
managed_copy_assert_same( 'recovery_required', $result['state'], 'trailing source conflict requires recovery' );
managed_copy_assert_same( 'blob_ready', $result['application']['lifecycle_state'], 'trailing conflict checkpoints blob-ready' );
managed_copy_assert( null !== $result['managed_blob'], 'trailing conflict retains known blob descriptor' );
managed_copy_assert( ! array_key_exists( 'integrity', $result['managed_blob'] ), 'recovery descriptor redacts known blob integrity' );
managed_copy_assert_same( array( 'begin_copy', 'load_copy_authority', 'load_copy_authority', 'record_blob_ready' ), array_column( $journal->calls, 0 ), 'trailing conflict never finalizes' );
$retry = $handler->execute( managed_copy_request( 3 ), 7 );
managed_copy_assert_same( 'ok', $retry['state'], 'blob-ready recovery retry finalizes' );
managed_copy_assert_same(
	1,
	count(
		array_filter(
			$journal->calls,
			static function ( array $call ): bool {
				return 'finalize_binding' === $call[0];
			}
		)
	),
	'recovery retry creates one binding transition'
);

/* A nominally successful reader that never invokes its consumer has not
 * published anything and may not manufacture a successful application. */
$events                  = array();
$store                   = new FL_Managed_Copy_Test_Store( $events );
$reader                  = new FL_Managed_Copy_Test_Reader( $events );
$reader->invoke_callback = false;
$journal                 = new FL_Managed_Copy_Test_Journal( $events, $store );
$result                  = managed_copy_handler( $journal, $reader )->execute( managed_copy_request(), 7 );
managed_copy_assert_same( 'unavailable', $result['state'], 'reader success without consumer invocation fails closed' );
managed_copy_assert_same( 'transient_failure', $result['reason_code'], 'missing consumer invocation is a finite retryable failure' );
managed_copy_assert_same( 0, count( $store->put_requests ), 'missing consumer invocation publishes no blob' );
managed_copy_assert_same( array( 'begin_copy', 'load_copy_authority', 'load_copy_authority' ), array_column( $journal->calls, 0 ), 'missing consumer invocation advances no canonical state after copying' );

/* Once the journal has rediscovered an application-keyed durable blob after
 * authority drift, the handler may stat and report it for recovery but may not
 * resume source work or grant a lifecycle/binding transition. */
$events                     = array();
$known                      = managed_copy_blob( 'a', '8' );
$store                      = new FL_Managed_Copy_Test_Store( $events, $known );
$reader                     = new FL_Managed_Copy_Test_Reader( $events );
$journal                    = new FL_Managed_Copy_Test_Journal( $events, $store, 'copying', 2 );
$journal->authority_failure = array(
	'schema_version' => 1,
	'state'          => 'recovery_required',
	'authority'      => array(
		'application'      => $journal->application,
		'stat_probe'       => new Free_Library_Managed_Blob_Stat_Probe( $store ),
		'managed_blob_ref' => $known,
	),
	'reason_code'    => 'conflict',
);
$result                     = managed_copy_handler( $journal, $reader )->execute( managed_copy_request( 2 ), 7 );
managed_copy_assert_same( 'recovery_required', $result['state'], 'drifted authority keeps an exact durable blob recoverable' );
managed_copy_assert_same( 'conflict', $result['reason_code'], 'recovery preserves the journal drift reason' );
managed_copy_assert_same( 1, count( $store->stat_requests ), 'recovery re-proves physical blob presence once' );
managed_copy_assert_same( 0, count( $reader->prehash_requests ), 'recovery authority grants no source read' );
managed_copy_assert_same( 0, count( $store->put_requests ), 'recovery authority grants no provider mutation' );
managed_copy_assert_same( array( 'load_copy_authority' ), array_column( $journal->calls, 0 ), 'recovery authority grants no canonical transition' );
managed_copy_assert( ! managed_copy_result_has_forbidden_key( $result ), 'recovery authority result remains transport redacted' );

/* Recovery discovered by the mandatory post-prehash reproof is equally
 * bounded: the handler must not expect an ordinary failure result or continue
 * into the source stream/provider mutation. */
$events                     = array();
$known                      = managed_copy_blob( 'a', '9' );
$store                      = new FL_Managed_Copy_Test_Store( $events, $known );
$reader                     = new FL_Managed_Copy_Test_Reader( $events );
$journal                    = new FL_Managed_Copy_Test_Journal( $events, $store );
$journal->authority_queue[] = static function ( FL_Managed_Copy_Test_Journal $current ): array {
	return $current->authority();
};
$journal->authority_queue[] = static function ( FL_Managed_Copy_Test_Journal $current ) use ( $store, $known ): array {
	return array(
		'schema_version' => 1,
		'state'          => 'recovery_required',
		'authority'      => array(
			'application'      => $current->application,
			'stat_probe'       => new Free_Library_Managed_Blob_Stat_Probe( $store ),
			'managed_blob_ref' => $known,
		),
		'reason_code'    => 'conflict',
	);
};
$result                     = managed_copy_handler( $journal, $reader )->execute( managed_copy_request(), 7 );
managed_copy_assert_same( 'recovery_required', $result['state'], 'post-prehash recovery remains finite' );
managed_copy_assert_same( 'conflict', $result['reason_code'], 'post-prehash recovery preserves authority drift' );
managed_copy_assert_same( 1, count( $reader->prehash_requests ), 'post-prehash recovery occurs after the first pass' );
managed_copy_assert_same( 0, count( $reader->stream_receipts ), 'post-prehash recovery grants no second source pass' );
managed_copy_assert_same( 0, count( $store->put_requests ), 'post-prehash recovery grants no provider mutation' );
managed_copy_assert_same( array( 'begin_copy', 'load_copy_authority', 'load_copy_authority' ), array_column( $journal->calls, 0 ), 'post-prehash recovery grants no canonical transition' );

/* Put failure, throw, and malformed provider results fail closed without
 * accidentally turning an unproven provider result into a checkpoint. */
foreach (
	array(
		array(
			'schema_version'   => 1,
			'state'            => 'failed',
			'managed_blob_ref' => null,
			'reason_code'      => 'transient_failure',
		),
		new FL_Managed_Copy_Test_Throw(),
		array( 'state' => 'ok' ),
	) as $put_result
) {
	$events               = array();
	$store                = new FL_Managed_Copy_Test_Store( $events );
	$store->put_results[] = $put_result;
	$reader               = new FL_Managed_Copy_Test_Reader( $events );
	$journal              = new FL_Managed_Copy_Test_Journal( $events, $store );
	$result               = managed_copy_handler( $journal, $reader )->execute( managed_copy_request(), 7 );
	managed_copy_assert( in_array( $result['state'], array( 'failed', 'unavailable', 'conflict', 'recovery_required' ), true ), 'put failure is finite and fail closed' );
	managed_copy_assert_same(
		0,
		count(
			array_filter(
				$journal->calls,
				static function ( array $call ): bool {
					return 'record_blob_ready' === $call[0];
				}
			)
		),
		'unpublished put failure does not checkpoint'
	);
}

/* Malformed/throwing prehash and malformed stream envelopes never put bytes. */
$prehash_failures = array(
	array(
		'schema_version' => 1,
		'state'          => 'ok',
		'prehash'        => null,
		'reason_code'    => 'accepted',
	),
	new FL_Managed_Copy_Test_Throw(),
);
foreach ( $prehash_failures as $prehash_result ) {
	$events                 = array();
	$store                  = new FL_Managed_Copy_Test_Store( $events );
	$reader                 = new FL_Managed_Copy_Test_Reader( $events );
	$reader->prehash_result = $prehash_result;
	$journal                = new FL_Managed_Copy_Test_Journal( $events, $store );
	$result                 = managed_copy_handler( $journal, $reader )->execute( managed_copy_request(), 7 );
	managed_copy_assert( in_array( $result['state'], array( 'failed', 'unavailable', 'conflict' ), true ), 'malformed/throwing prehash fails closed' );
	managed_copy_assert_same( 0, count( $store->put_requests ), 'malformed/throwing prehash performs no put' );
}

$events                = array();
$store                 = new FL_Managed_Copy_Test_Store( $events );
$reader                = new FL_Managed_Copy_Test_Reader( $events );
$reader->stream_result = array(
	'schema_version' => 1,
	'state'          => 'ok',
	'consumed_bytes' => 3,
	'reason_code'    => 'accepted',
	'extra'          => true,
);
$journal               = new FL_Managed_Copy_Test_Journal( $events, $store );
$result                = managed_copy_handler( $journal, $reader )->execute( managed_copy_request(), 7 );
managed_copy_assert_same( 'recovery_required', $result['state'], 'malformed trailing stream result retains published blob for recovery' );
managed_copy_assert_same( 'blob_ready', $result['application']['lifecycle_state'], 'malformed trailing stream result checkpoints blob-ready' );
managed_copy_assert_same( 1, count( $store->put_requests ), 'malformed trailing stream still has one provider publication' );

$stream_failures = array(
	new FL_Managed_Copy_Test_Throw(),
	array(
		'schema_version' => 1,
		'size_bytes'     => 3,
		'media_type'     => null,
		'integrity'      => managed_copy_fingerprint( 'z' ),
	),
);
foreach ( $stream_failures as $stream_failure ) {
	$events                  = array();
	$store                   = new FL_Managed_Copy_Test_Store( $events );
	$reader                  = new FL_Managed_Copy_Test_Reader( $events );
	$reader->stream_result   = $stream_failure;
	$reader->invoke_callback = ! is_array( $stream_failure );
	$journal                 = new FL_Managed_Copy_Test_Journal( $events, $store );
	$result                  = managed_copy_handler( $journal, $reader )->execute( managed_copy_request(), 7 );
	managed_copy_assert( in_array( $result['state'], array( 'failed', 'unavailable', 'conflict' ), true ), 'throwing/malformed stream fails closed' );
	managed_copy_assert_same( 0, count( $store->put_requests ), 'throwing/malformed stream performs no put' );
}

$events                  = array();
$store                   = new FL_Managed_Copy_Test_Store( $events );
$reader                  = new FL_Managed_Copy_Test_Reader( $events );
$reader->stream_metadata = array(
	'schema_version' => 1,
	'size_bytes'     => 3,
	'media_type'     => null,
	'integrity'      => managed_copy_fingerprint( 'z' ),
);
$journal                 = new FL_Managed_Copy_Test_Journal( $events, $store );
$result                  = managed_copy_handler( $journal, $reader )->execute( managed_copy_request(), 7 );
managed_copy_assert_same( 'unavailable', $result['state'], 'malformed stream metadata fails before provider mutation' );
managed_copy_assert_same( 0, count( $store->put_requests ), 'malformed stream metadata performs no put' );

/* A stat failure or exact-reference mismatch retains the known blob but does
 * not advance the journal. */
foreach (
	array(
		new FL_Managed_Copy_Test_Throw(),
		array(
			'schema_version'   => 1,
			'state'            => 'ok',
			'managed_blob_ref' => managed_copy_blob( 'a', '9' ),
			'reason_code'      => 'accepted',
		),
	) as $stat_result
) {
	$events                = array();
	$known                 = managed_copy_blob( 'a', '5' );
	$store                 = new FL_Managed_Copy_Test_Store( $events, $known );
	$store->stat_results[] = $stat_result;
	$reader                = new FL_Managed_Copy_Test_Reader( $events );
	$journal               = new FL_Managed_Copy_Test_Journal( $events, $store, 'copying', 2, $known );
	$result                = managed_copy_handler( $journal, $reader )->execute( managed_copy_request( 2 ), 7 );
	managed_copy_assert_same( 'recovery_required', $result['state'], 'stat failure/mismatch requires recovery' );
	managed_copy_assert( null !== $result['managed_blob'], 'stat failure/mismatch retains redacted known blob' );
	managed_copy_assert_same( array( 'load_copy_authority' ), array_column( $journal->calls, 0 ), 'stat failure/mismatch does not transition journal' );
}

/* Record and finalize transition failures preserve the exact known blob and
 * remain resumable rather than pretending the binding was applied. */
$events                 = array();
$known                  = managed_copy_blob( 'a', '6' );
$store                  = new FL_Managed_Copy_Test_Store( $events, $known );
$reader                 = new FL_Managed_Copy_Test_Reader( $events );
$journal                = new FL_Managed_Copy_Test_Journal( $events, $store, 'copying', 2, $known );
$journal->record_result = managed_copy_error_journal( 'unavailable', 'transient_failure' );
$result                 = managed_copy_handler( $journal, $reader )->execute( managed_copy_request( 2 ), 7 );
managed_copy_assert_same( 'recovery_required', $result['state'], 'record transition failure requires recovery' );
managed_copy_assert( null !== $result['managed_blob'], 'record transition failure retains known blob' );

$events                   = array();
$known                    = managed_copy_blob( 'a', '7' );
$store                    = new FL_Managed_Copy_Test_Store( $events, $known );
$reader                   = new FL_Managed_Copy_Test_Reader( $events );
$journal                  = new FL_Managed_Copy_Test_Journal( $events, $store, 'blob_ready', 3, $known );
$journal->finalize_result = managed_copy_error_journal( 'conflict', 'conflict' );
$result                   = managed_copy_handler( $journal, $reader )->execute( managed_copy_request( 3 ), 7 );
managed_copy_assert_same( 'recovery_required', $result['state'], 'finalize transition failure requires recovery' );
managed_copy_assert( null !== $result['managed_blob'], 'finalize transition failure retains known blob' );
managed_copy_assert( ! managed_copy_result_has_forbidden_key( $result ), 'transition recovery result is redacted' );

/* Malformed authority, provider, and journal envelopes fail closed. */
$malformed_authorities = array(
	array(
		'schema_version' => 1,
		'state'          => 'ok',
		'authority'      => null,
		'reason_code'    => 'accepted',
	),
	array(
		'schema_version' => 1,
		'state'          => 'ok',
		'authority'      => array(),
		'reason_code'    => 'accepted',
	),
	array(
		'schema_version' => 1,
		'state'          => 'ok',
		'authority'      => null,
		'reason_code'    => 'not_a_reason',
	),
	array(
		'schema_version' => 2,
		'state'          => 'ok',
		'authority'      => null,
		'reason_code'    => 'accepted',
	),
);
foreach ( $malformed_authorities as $authority_result ) {
	$events                     = array();
	$store                      = new FL_Managed_Copy_Test_Store( $events );
	$reader                     = new FL_Managed_Copy_Test_Reader( $events );
	$journal                    = new FL_Managed_Copy_Test_Journal( $events, $store );
	$journal->authority_failure = $authority_result;
	$result                     = managed_copy_handler( $journal, $reader )->execute( managed_copy_request(), 7 );
	managed_copy_assert_same( 'unavailable', $result['state'], 'malformed authority is unavailable' );
	managed_copy_assert_same( 0, count( $store->put_requests ), 'malformed authority performs no put' );
}

$events                = array();
$store                 = new FL_Managed_Copy_Test_Store( $events );
$reader                = new FL_Managed_Copy_Test_Reader( $events );
$journal               = new FL_Managed_Copy_Test_Journal( $events, $store );
$journal->begin_result = array(
	'schema_version' => 1,
	'state'          => 'ok',
	'application'    => null,
	'reason_code'    => 'accepted',
);
$result                = managed_copy_handler( $journal, $reader )->execute( managed_copy_request(), 7 );
managed_copy_assert_same( 'unavailable', $result['state'], 'malformed begin result is unavailable' );
managed_copy_assert_same( 0, count( $reader->prehash_requests ), 'malformed begin result prevents byte work' );

$events                     = array();
$store                      = new FL_Managed_Copy_Test_Store( $events );
$reader                     = new FL_Managed_Copy_Test_Reader( $events );
$journal                    = new FL_Managed_Copy_Test_Journal( $events, $store );
$journal->authority_failure = $journal->authority( array( 'store' => new stdClass() ) );
$result                     = managed_copy_handler( $journal, $reader )->execute( managed_copy_request( 2 ), 7 );
managed_copy_assert_same( 'unavailable', $result['state'], 'authority with malformed provider fails closed' );
managed_copy_assert_same( 0, count( $store->put_requests ), 'authority with malformed provider performs no put' );

/* The handler only receives its trusted actor and protected collaborators; no
 * legacy catalogue/item/provider object is accepted or mutated by this test
 * composition. Result and event data contain no legacy payload. */
managed_copy_assert( ! managed_copy_result_has_forbidden_key( $result ), 'malformed-journal result remains transport redacted' );

echo "Managed copy handler tests passed.\n";
