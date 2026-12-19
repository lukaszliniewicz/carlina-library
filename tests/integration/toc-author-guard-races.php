<?php

declare( strict_types=1 );

/** Disposable two-order TOC/author races; loaded by the editorial rehearsal. */

function editorial_rehearsal_toc_author_race_stage( string $stage ): void {
	editorial_rehearsal_assert( in_array( $stage, array( 'setup', 'waiting', 'locking', 'lock_wait', 'operation', 'transaction_end' ), true ), 'Invalid TOC author race diagnostic stage.' );
	$GLOBALS['editorial_rehearsal_toc_author_race_stage'] = $stage;
}

/** Bounded diagnostics survive private child-output cleanup without disclosure. */
function editorial_rehearsal_toc_author_race_diagnostic( int $index, int $exit_status, $value, $stderr ): string {
	$code = is_array( $value ) ? ( $value['error_code'] ?? $value['result']['error_code'] ?? 'none' ) : 'malformed_result';
	$allowed_codes = array( 'none', 'malformed_result', 'editorial_rehearsal_child_failed', 'toc_author_not_found', 'author_merge_toc_references', 'author_merge_failed', 'toc_author_storage_unavailable', 'toc_author_sync_failed', 'toc_save_failed', 'toc_lookup_failed', 'toc_schema_unavailable', 'toc_transaction_failed' );
	if ( ! is_string( $code ) || ! in_array( $code, $allowed_codes, true ) ) $code = 'other';
	$stage = is_array( $value ) ? ( $value['error_stage'] ?? 'unavailable' ) : 'unavailable';
	if ( ! is_string( $stage ) || ! in_array( $stage, array( 'setup', 'waiting', 'locking', 'lock_wait', 'operation', 'transaction_end' ), true ) ) $stage = 'unavailable';
	$observation = is_array( $value ) ? ( $value['lock_observation'] ?? 'unavailable' ) : 'unavailable';
	if ( ! in_array( $observation, array( 'unavailable', 'timeout', 'metadata_error', 'proved' ), true ) ) $observation = 'unavailable';
	return sprintf( 'index=%d exit=%d error_code=%s error_stage=%s lock_observation=%s stderr_bytes=%d', $index, $exit_status, $code, $stage, $observation, is_string( $stderr ) ? strlen( $stderr ) : -1 );
}

function editorial_rehearsal_toc_author_race_entries( int $source ): array {
	return array( array(
		'id' => 'toc_0123456789abcdef01234567',
		'label' => 'Race chapter',
		'contributors' => array( array( 'name' => 'Race contributor', 'role' => 'author', 'author_id' => $source ) ),
		'target' => array( 'type' => 'pdf', 'page' => 1 ),
		'children' => array(),
	) );
}

function editorial_rehearsal_toc_author_race_signal( string $directory, string $name, string $value = '1' ): void {
	$path = $directory . '/' . $name;
	editorial_rehearsal_assert( strlen( $value ) === file_put_contents( $path, $value, LOCK_EX ) && chmod( $path, 0600 ), 'TOC author race barrier write failed.' );
}

function editorial_rehearsal_toc_author_race_wait( string $path, float $deadline ): void {
	do {
		clearstatcache( true, $path );
		if ( is_file( $path ) ) return;
		usleep( 10000 );
	} while ( microtime( true ) < $deadline );
	throw new Editorial_Command_Rehearsal_Failure( 'TOC author race barrier timed out.' );
}

/** Run one direct child, using its own database session after bootstrap. */
function editorial_rehearsal_toc_author_race_child(): array {
	editorial_rehearsal_toc_author_race_stage( 'setup' );
	$order = (string) getenv( 'EDITORIAL_REHEARSAL_TOC_RACE_ORDER' );
	$index_raw = (string) getenv( 'EDITORIAL_REHEARSAL_CHILD_INDEX' );
	$barrier = (string) getenv( 'EDITORIAL_REHEARSAL_BARRIER' );
	editorial_rehearsal_assert( in_array( $order, array( 'toc_first', 'merge_first' ), true ) && in_array( $index_raw, array( '0', '1' ), true ), 'Invalid TOC author race worker.' );
	editorial_rehearsal_assert( 1 === preg_match( '~\A/tmp/free-library-toc-race-[a-f0-9]{12}\z~D', $barrier ) && is_dir( $barrier ) && ! is_link( $barrier ), 'Invalid TOC author race barrier.' );
	$ids = array();
	foreach ( array( 'PRIMARY', 'SOURCE', 'VERSION' ) as $field ) {
		$value = (string) getenv( 'EDITORIAL_REHEARSAL_TOC_RACE_' . $field );
		editorial_rehearsal_assert( 1 === preg_match( '/\A[1-9][0-9]*\z/D', $value ) && (int) $value > 0, 'Invalid TOC author race fixture identity.' );
		$ids[ $field ] = (int) $value;
	}
	$users = editorial_rehearsal_bootstrap();
	wp_set_current_user( $users['admin'] );
	global $wpdb;
	$original = $wpdb;
	// Declare only after WordPress has loaded wpdb; inclusion has no side effects.
	if ( ! class_exists( 'Editorial_TOC_Author_Race_WPDB', false ) ) {
		class Editorial_TOC_Author_Race_WPDB extends wpdb {
			public $race_armed = false;
			public $race_barrier = '';
			public $race_authors = '';
			public $race_lock_wait_proved = false;

			public function query( $query ) {
				$normalized = str_replace( '`', '', (string) $query );
				$author_lock = 1 === preg_match( '/\ASELECT\b/i', ltrim( $normalized ) ) && '' !== $this->race_authors && false !== stripos( $normalized, 'FROM ' . $this->race_authors . ' ' ) && false !== stripos( $normalized, 'FOR UPDATE' );
				if ( $author_lock ) editorial_rehearsal_toc_author_race_stage( 'locking' );
				$result = parent::query( $query );
				if ( $this->race_armed && $author_lock ) {
					$this->race_armed = false;
					editorial_rehearsal_assert( false !== $result && $result > 0 && '' === (string) $this->last_error, 'TOC author race first author lock failed.' );
					// Metadata queries must not replace the author SELECT's result
					// before wpdb::get_results() consumes it after query() returns.
					$saved = array();
					foreach ( array( 'last_result', 'last_query', 'last_error', 'num_rows', 'rows_affected', 'insert_id', 'col_info' ) as $property ) $saved[ $property ] = $this->{$property};
					try {
							editorial_rehearsal_toc_author_race_stage( 'waiting' );
							editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'held' );
							$deadline = microtime( true ) + 10.0;
							editorial_rehearsal_toc_author_race_wait( $this->race_barrier . '/attempting', $deadline );
							$connection = file_get_contents( $this->race_barrier . '/connection' );
							editorial_rehearsal_assert( is_string( $connection ) && 1 === preg_match( '/\A[1-9][0-9]*\z/D', $connection ), 'TOC author race second connection unavailable.' );
							editorial_rehearsal_toc_author_race_stage( 'lock_wait' );
							$GLOBALS['editorial_rehearsal_lock_observation'] = 'timeout';
							do {
								$state = $this->get_var( $this->prepare( 'SELECT trx_state FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = %d', (int) $connection ) );
								if ( '' !== (string) $this->last_error ) $GLOBALS['editorial_rehearsal_lock_observation'] = 'metadata_error';
								editorial_rehearsal_assert( '' === (string) $this->last_error, 'TOC author race lock-wait metadata unavailable.' );
								if ( 'LOCK WAIT' === $state ) { $this->race_lock_wait_proved = true; $GLOBALS['editorial_rehearsal_lock_observation'] = 'proved'; break; }
								// InnoDB refreshes its INNODB_TRX snapshot only after 100 ms
								// without a read: a faster poll keeps reading the first one,
								// taken before the second worker reached its lock.
								usleep( 150000 );
							} while ( microtime( true ) < $deadline );
							editorial_rehearsal_assert( $this->race_lock_wait_proved, 'TOC author race lock wait was not proven.' );
					} finally {
						foreach ( $saved as $property => $value ) $this->{$property} = $value;
					}
				}
				if ( $author_lock ) editorial_rehearsal_toc_author_race_stage( 'operation' );
				return $result;
			}
		}
	}
	$child = new Editorial_TOC_Author_Race_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$child->set_prefix( $original->prefix );
	$child->suppress_errors( true );
	$GLOBALS['wpdb'] = $child;
	try {
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $child ), 'TOC author race child starts inside a transaction.' );
		$child->race_authors = editorial_rehearsal_table( 'authors' );
		if ( '0' === $index_raw ) {
			$child->race_barrier = $barrier;
			$child->race_armed = true;
		} else {
			editorial_rehearsal_toc_author_race_stage( 'waiting' );
			editorial_rehearsal_toc_author_race_wait( $barrier . '/held', microtime( true ) + 20.0 );
			$connection = $child->get_var( 'SELECT CONNECTION_ID()' );
			editorial_rehearsal_assert( is_numeric( $connection ) && (int) $connection > 0 && '' === (string) $child->last_error, 'TOC author race connection lookup failed.' );
			editorial_rehearsal_toc_author_race_signal( $barrier, 'connection', (string) (int) $connection );
			editorial_rehearsal_toc_author_race_signal( $barrier, 'attempting' );
		}
		$is_toc = ( 'toc_first' === $order ) === ( '0' === $index_raw );
		editorial_rehearsal_toc_author_race_stage( 'operation' );
		if ( $is_toc ) {
			$result = ( new Free_Library_Version_TOC_Service() )->replace_draft( $ids['VERSION'], 0, 'manual', editorial_rehearsal_toc_author_race_entries( $ids['SOURCE'] ), array(), $users['admin'] );
			$outcome = is_wp_error( $result ) ? editorial_rehearsal_error( $result ) : array( 'outcome' => 'draft_committed', 'content_revision' => (int) ( $result['content_revision'] ?? 0 ) );
		} else {
			$request = new WP_REST_Request( 'POST', '/authors/merge' );
			$request->set_body_params( array( 'primary_id' => $ids['PRIMARY'], 'merge_ids' => array( $ids['SOURCE'] ) ) );
			$result = ( new Free_Library_REST_Authors_Controller() )->merge_authors( $request );
			$outcome = is_wp_error( $result ) ? editorial_rehearsal_error( $result ) : array( 'outcome' => 'merge_committed', 'status' => $result instanceof WP_REST_Response ? $result->get_status() : 0 );
		}
		// A controller can convert a thrown interception failure to WP_Error;
		// retain its original stage before testing the transaction tail.
		$operation_stage = $GLOBALS['editorial_rehearsal_toc_author_race_stage'];
		editorial_rehearsal_toc_author_race_stage( 'transaction_end' );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $child ), 'TOC author race caller transaction was left active.' );
		if ( '0' === $index_raw && ! $child->race_lock_wait_proved ) {
			editorial_rehearsal_toc_author_race_stage( $operation_stage );
			throw new Editorial_Command_Rehearsal_Failure( 'TOC author race first worker missed the lock proof.' );
		}
		return array( 'operation' => $is_toc ? 'toc' : 'merge', 'result' => $outcome, 'transaction_ended' => true, 'lock_wait_proved' => $child->race_lock_wait_proved, 'error_stage' => $GLOBALS['editorial_rehearsal_toc_author_race_stage'] );
	} finally {
		if ( true === Free_Library_Transaction_State::is_active( $child ) ) $child->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		$child->close();
		$GLOBALS['wpdb'] = $original;
	}
}

/** Execute and reap the two private children for one fixed race order. */
function editorial_rehearsal_toc_author_race_processes( string $order, int $primary, int $source, int $version ): array {
	$directory = '/tmp/free-library-toc-race-' . bin2hex( random_bytes( 6 ) );
	editorial_rehearsal_assert( mkdir( $directory, 0700 ), 'TOC author race barrier creation failed.' );
	$processes = array();
	$exit_codes = array();
	try {
		$environment = getenv();
		editorial_rehearsal_assert( is_array( $environment ), 'TOC author race environment unavailable.' );
		$deadline = microtime( true ) + 30.0;
		for ( $index = 0; $index < 2; $index++ ) {
			$child_environment = array_merge( $environment, array(
				'EDITORIAL_REHEARSAL_CHILD_MODE' => 'toc_author_guard_race', 'EDITORIAL_REHEARSAL_WORKER' => '1',
				'EDITORIAL_REHEARSAL_CHILD_INDEX' => (string) $index, 'EDITORIAL_REHEARSAL_BARRIER' => $directory,
				'EDITORIAL_REHEARSAL_TOC_RACE_ORDER' => $order, 'EDITORIAL_REHEARSAL_TOC_RACE_PRIMARY' => (string) $primary,
				'EDITORIAL_REHEARSAL_TOC_RACE_SOURCE' => (string) $source, 'EDITORIAL_REHEARSAL_TOC_RACE_VERSION' => (string) $version,
			) );
			$descriptors = array( 0 => array( 'file', '/dev/null', 'r' ), 1 => array( 'file', $directory . '/stdout-' . $index, 'w' ), 2 => array( 'file', $directory . '/stderr-' . $index, 'w' ) );
			$process = proc_open( array( PHP_BINARY, __DIR__ . '/editorial-command-rehearsal.php' ), $descriptors, $pipes, __DIR__, $child_environment, array( 'bypass_shell' => true ) );
			editorial_rehearsal_assert( is_resource( $process ), 'TOC author race worker could not start.' );
			$processes[ $index ] = $process;
			chmod( $directory . '/stdout-' . $index, 0600 );
			chmod( $directory . '/stderr-' . $index, 0600 );
		}
		do {
			foreach ( $processes as $index => $process ) {
				if ( isset( $exit_codes[ $index ] ) ) continue;
				$status = proc_get_status( $process );
				if ( ! $status['running'] ) $exit_codes[ $index ] = (int) $status['exitcode'];
			}
			if ( 2 === count( $exit_codes ) ) break;
			usleep( 10000 );
		} while ( microtime( true ) < $deadline );
		editorial_rehearsal_assert( 2 === count( $exit_codes ), 'TOC author race workers timed out.' );
		$results = array();
		$diagnostics = array();
		$all_valid = true;
		foreach ( $processes as $index => $process ) {
			proc_close( $process );
			$raw = file_get_contents( $directory . '/stdout-' . $index );
			$stderr = file_get_contents( $directory . '/stderr-' . $index );
			$lines = preg_split( '/\R/', trim( (string) $raw ) );
			$value = json_decode( (string) end( $lines ), true );
			$all_valid = $all_valid && 0 === $exit_codes[ $index ] && '' === $stderr && is_array( $value ) && isset( $value['operation'], $value['result'] ) && true === ( $value['transaction_ended'] ?? false );
			$diagnostics[] = editorial_rehearsal_toc_author_race_diagnostic( $index, $exit_codes[ $index ], $value, $stderr );
			$results[] = $value;
		}
		editorial_rehearsal_assert( $all_valid, 'TOC author race worker failed (' . $order . '): ' . implode( '; ', $diagnostics ) );
		return $results;
	} finally {
		foreach ( $processes as $process ) if ( is_resource( $process ) && proc_get_status( $process )['running'] ) @proc_terminate( $process, 15 );
		$deadline = microtime( true ) + 2.0;
		do {
			$running = false;
			foreach ( $processes as $process ) if ( is_resource( $process ) && proc_get_status( $process )['running'] ) $running = true;
			if ( ! $running ) break;
			usleep( 10000 );
		} while ( microtime( true ) < $deadline );
		foreach ( $processes as $process ) {
			if ( ! is_resource( $process ) ) continue;
			if ( proc_get_status( $process )['running'] ) @proc_terminate( $process, 9 );
			@proc_close( $process );
		}
		foreach ( array( 'held', 'attempting', 'connection', 'stdout-0', 'stdout-1', 'stderr-0', 'stderr-1' ) as $name ) if ( is_file( $directory . '/' . $name ) ) @unlink( $directory . '/' . $name );
		@rmdir( $directory );
	}
}

function editorial_rehearsal_toc_author_races( array $users ): array {
	global $wpdb;
	editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'TOC author race parent starts inside a transaction.' );
	$outcomes = array();
	foreach ( array( 'toc_first', 'merge_first' ) as $order ) {
		$suffix = bin2hex( random_bytes( 6 ) );
		$primary = editorial_rehearsal_author( 'Race primary', 'toc-race-primary-' . $suffix, 'custom' );
		$source = editorial_rehearsal_author( 'Race source', 'toc-race-source-' . $suffix, 'custom' );
		$item = editorial_rehearsal_item( 'toc-race-item-' . $suffix, $users['admin'] );
		editorial_rehearsal_assert( 1 === (int) $wpdb->insert( editorial_rehearsal_table( 'item_versions' ), array(
			'item_id' => $item, 'author_id' => $users['admin'], 'file_type' => 'pdf', 'source_type' => 'local_file',
			'source_value' => 'toc-race.pdf', 'is_encrypted' => 0, 'original_filename' => 'toc-race.pdf',
			'language_code' => 'en', 'variant_label' => '', 'version_role' => 'main', 'is_primary' => 1,
			'timeline_group' => 'original', 'source_version_id' => null, 'source_metadata' => '{}',
			'readiness_status' => 'ready', 'playback_compatible' => 1, 'provider_managed' => 0,
		) ), 'TOC author race version seed failed.' );
		$version = (int) $wpdb->insert_id;
		editorial_rehearsal_assert( $version > 0, 'TOC author race version identity missing.' );
		$results = editorial_rehearsal_toc_author_race_processes( $order, $primary, $source, $version );
		editorial_rehearsal_assert( true === ( $results[0]['lock_wait_proved'] ?? false ), 'TOC author race omitted lock-wait proof.' );
		$by_operation = array();
		foreach ( $results as $result ) $by_operation[ $result['operation'] ] = $result['result'];
		$authors = editorial_rehearsal_table( 'authors' );
		$source_exists = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$authors} WHERE id = %d", $source ) );
		editorial_rehearsal_assert( '' === (string) $wpdb->last_error, 'TOC author race author readback failed.' );
		editorial_rehearsal_assert( 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$authors} WHERE id = %d", $primary ) ) && '' === (string) $wpdb->last_error, 'TOC author race primary was lost.' );
		$tocs = editorial_rehearsal_table( 'version_tocs' );
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$tocs} WHERE version_id = %d", $version ), ARRAY_A );
		editorial_rehearsal_assert( '' === (string) $wpdb->last_error, 'TOC author race TOC readback failed.' );
		$index = editorial_rehearsal_table( 'version_toc_authors' );
		$link_count = (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM {$index} WHERE version_id = %d", $version ) );
		editorial_rehearsal_assert( '' === (string) $wpdb->last_error, 'TOC author race projection readback failed.' );
		if ( 'toc_first' === $order ) {
			editorial_rehearsal_assert( 'draft_committed' === ( $by_operation['toc']['outcome'] ?? '' ) && 1 === ( $by_operation['toc']['content_revision'] ?? 0 ) && 'author_merge_toc_references' === ( $by_operation['merge']['error_code'] ?? '' ) && 409 === ( $by_operation['merge']['status'] ?? 0 ), 'TOC-first race returned unexpected outcomes.' );
			$expected = wp_json_encode( editorial_rehearsal_toc_author_race_entries( $source ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
			editorial_rehearsal_assert( 1 === $source_exists && is_array( $row ) && 1 === (int) $row['content_revision'] && $expected === $row['draft_json'] && hash( 'sha256', $expected ) === $row['draft_content_hash'] && null === $row['published_json'] && 1 === $link_count, 'TOC-first race did not retain the exact committed draft and source.' );
			$service = new Free_Library_Version_TOC_Service();
			$version_row = $service->get_version_record( $version );
			editorial_rehearsal_assert( ! is_wp_error( $version_row ) && 'manual' === $row['draft_source_kind'] && $service->source_fingerprint( $version_row ) === $row['draft_source_fingerprint'], 'TOC-first race changed the source identity.' );
			$link = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$index} WHERE version_id = %d", $version ), ARRAY_A );
			editorial_rehearsal_assert( '' === (string) $wpdb->last_error && is_array( $link ) && $source === (int) $link['author_id'] && 'draft' === $link['entry_state'] && 'author' === $link['author_role'] && 'toc_0123456789abcdef01234567' === $link['toc_entry_id'], 'TOC-first race changed the exact author projection.' );
		} else {
			editorial_rehearsal_assert( 'merge_committed' === ( $by_operation['merge']['outcome'] ?? '' ) && 200 === ( $by_operation['merge']['status'] ?? 0 ) && 'toc_author_not_found' === ( $by_operation['toc']['error_code'] ?? '' ), 'Merge-first race returned unexpected outcomes.' );
			editorial_rehearsal_assert( 0 === $source_exists && null === $row && 0 === $link_count, 'Merge-first race left a dangling TOC reference.' );
		}
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'TOC author race parent transaction was left active.' );
		$outcomes[] = array( 'order' => $order, 'lock_wait_proved' => true, 'transactions_ended' => true, 'toc_rows' => null === $row ? 0 : 1, 'author_links' => $link_count, 'results' => $by_operation );
	}
	return array( 'lock_wait_proved' => true, 'ordered_races' => $outcomes );
}
