<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- This fixture declares its native wpdb observer at runtime.
/**
 * Native transaction ownership rehearsal for version-owned TOCs.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This disposable native fixture reads exact persisted rows and observes the private connection.

/**
 * Verify transaction admission, rollback, and explicit completion for TOC writes.
 *
 * @param array<string,int> $users Existing disposable WordPress principals.
 * @return array<string,mixed> Bounded case results without SQL diagnostics or fixture identity.
 * @throws RuntimeException When a fixture assertion fails or a selected native query fault is surfaced.
 * @throws Throwable When a checked native database callback propagates an exception.
 */
function editorial_rehearsal_version_toc_transactions( array $users ): array {
	global $wpdb;

	/** Observe native SQL and inject one selected transaction or relation failure. */
	final class Editorial_Version_TOC_Transaction_DB extends wpdb {
		/**
		 * The selected one-shot native query fault.
		 *
		 * @var string
		 */
		public string $fault = '';

		/**
		 * Number of selected query faults injected.
		 *
		 * @var int
		 */
		public int $fault_hits = 0;

		/**
		 * Native transaction-control attempts.
		 *
		 * @var array<int,array{sql:string,result:mixed,error:string}>
		 */
		public array $controls = array();

		/**
		 * Persistent DML attempts made by the operation under observation.
		 *
		 * @var int
		 */
		public int $write_attempts = 0;

		/**
		 * Successfully acknowledged primary TOC writes.
		 *
		 * @var int
		 */
		public int $primary_toc_writes = 0;

		/**
		 * TOC-author relation DELETE attempts.
		 *
		 * @var int
		 */
		public int $relation_delete_attempts = 0;

		/**
		 * TOC-author relation INSERT attempts.
		 *
		 * @var int
		 */
		public int $relation_insert_attempts = 0;

		/**
		 * Transaction-state savepoint probes.
		 *
		 * @var int
		 */
		public int $state_probes = 0;

		/**
		 * Exact canonical TOC table observed by this fixture.
		 *
		 * @var string
		 */
		private string $toc_table = '';

		/**
		 * Exact canonical TOC-author table observed by this fixture.
		 *
		 * @var string
		 */
		private string $author_table = '';

		/**
		 * Exact canonical author table observed by this fixture.
		 *
		 * @var string
		 */
		private string $authors_table = '';

		/**
		 * Exact canonical author metadata SELECT statements observed by this fixture.
		 *
		 * @var list<string>
		 */
		public array $metadata_selects = array();

		/**
		 * Whether the selected malformed metadata SELECT returned false with a native diagnostic.
		 *
		 * @var bool
		 */
		public bool $native_metadata_error = false;

		/**
		 * Set exact table names after applying the bootstrap prefix.
		 *
		 * @param string $toc_table Canonical TOC table.
		 * @param string $author_table Canonical TOC-author relation table.
		 * @param string $authors_table Canonical author table.
		 */
		public function configure_tables( string $toc_table, string $author_table, string $authors_table ): void {
			$this->toc_table     = $toc_table;
			$this->author_table  = $author_table;
			$this->authors_table = $authors_table;
		}

		/** Reset measurements after fixture setup and before one operation. */
		public function reset_observations(): void {
			$this->fault_hits               = 0;
			$this->controls                 = array();
			$this->write_attempts           = 0;
			$this->primary_toc_writes       = 0;
			$this->relation_delete_attempts = 0;
			$this->relation_insert_attempts = 0;
			$this->state_probes             = 0;
			$this->metadata_selects         = array();
			$this->native_metadata_error    = false;
			$this->last_error               = '';
		}

		/**
		 * Preserve native results except for the exact selected fault.
		 *
		 * @param string $query SQL statement.
		 * @return int|bool Native result or the selected finite failure.
		 * @throws RuntimeException For the selected throwing query fault.
		 * @throws Throwable When the native wpdb query propagates an exception.
		 */
		public function query( $query ) {
			$sql           = trim( (string) $query );
			$control_index = null;
			if ( 1 === preg_match( '/^(?:START TRANSACTION|BEGIN|COMMIT|ROLLBACK)\b/i', $sql ) ) {
				$control_index    = count( $this->controls );
				$this->controls[] = array(
					'sql'    => $sql,
					'result' => null,
					'error'  => '',
				);
			}

			if ( 1 === preg_match( '/^SAVEPOINT free_library_command_guard_[a-f0-9]{32}$/D', $sql ) ) {
				++$this->state_probes;
			}

			if ( preg_match( '/^(?:INSERT|REPLACE|UPDATE|DELETE)\s/i', $sql ) ) {
				++$this->write_attempts;
			}

			$is_primary_toc_write      = str_starts_with( $sql, 'UPDATE `' . $this->toc_table . '` SET ' );
			$is_author_delete          = str_starts_with( $sql, 'DELETE FROM `' . $this->author_table . '` WHERE ' );
			$is_author_insert          = str_starts_with( $sql, 'INSERT INTO `' . $this->author_table . '` ' );
			$author_select_pattern     = '/^SELECT id, name, slug FROM ' . preg_quote( '`' . $this->authors_table . '`', '/' ) . ' WHERE id IN \(\s*[1-9][0-9]*(?:\s*,\s*[1-9][0-9]*)*\s*\) ORDER BY id ASC(?: FOR UPDATE)?$/D';
			$is_author_metadata_select = '' !== $this->authors_table && 1 === preg_match( $author_select_pattern, $sql );
			$is_author_metadata_lock   = $is_author_metadata_select && 1 === preg_match( '/ FOR UPDATE$/D', $sql );
			if ( $is_author_metadata_select ) {
				$this->metadata_selects[] = $sql;
			}
			if ( $is_author_delete ) {
				++$this->relation_delete_attempts;
			}
			if ( $is_author_insert ) {
				++$this->relation_insert_attempts;
			}

			$selected_fault = '';
			if ( 'probe_unknown' === $this->fault && 1 === preg_match( '/^SAVEPOINT free_library_command_guard_[a-f0-9]{32}$/D', $sql ) ) {
				$selected_fault = 'false_error';
			} elseif ( 1 === preg_match( '/^START TRANSACTION\b/i', $sql ) && str_starts_with( $this->fault, 'start_' ) ) {
				$selected_fault = substr( $this->fault, 6 );
			} elseif ( $is_author_delete && $this->primary_toc_writes > 0 && str_starts_with( $this->fault, 'relation_delete_' ) ) {
				$selected_fault = substr( $this->fault, 16 );
			} elseif ( $is_author_metadata_lock && 'author_lookup_native_error' === $this->fault && 0 === $this->fault_hits ) {
				$selected_fault = 'author_lookup_native_error';
			} elseif ( 1 === preg_match( '/^COMMIT\b/i', $sql ) && str_starts_with( $this->fault, 'commit_' ) ) {
				$selected_fault = substr( $this->fault, 7 );
			}

			if ( '' !== $selected_fault ) {
				++$this->fault_hits;
				$this->flush();
				if ( 'author_lookup_native_error' === $selected_fault ) {
					$native_error_query = preg_replace( '/^SELECT id, name, slug FROM /', 'SELECT id, name, slug, free_library_fixture_missing_author_column FROM ', $sql, 1 );
					if ( ! is_string( $native_error_query ) || $native_error_query === $sql ) {
						throw new RuntimeException( 'The selected author metadata query could not be transformed into its native SQL fault.' );
					}
					$native_result               = parent::query( $native_error_query );
					$this->native_metadata_error = false === $native_result && '' !== $this->last_error;
					return $native_result;
				}
				if ( 'throw' === $selected_fault ) {
					if ( null !== $control_index ) {
						$this->controls[ $control_index ]['result'] = 'throw';
					}
					throw new RuntimeException( 'Synthetic native fixture query exception.' );
				}
				if ( 'error' === $selected_fault || 'false_error' === $selected_fault ) {
					$this->last_error = 'Synthetic native fixture query error.';
				}
				if ( null !== $control_index ) {
					$this->controls[ $control_index ]['result'] = false;
					$this->controls[ $control_index ]['error']  = '' === $this->last_error ? '' : 'present';
				}
				return false;
			}

			try {
				$result = parent::query( $query );
			} catch ( Throwable $error ) {
				if ( null !== $control_index ) {
					$this->controls[ $control_index ]['result'] = 'throw';
				}
				throw $error;
			}

			if ( null !== $control_index ) {
				$this->controls[ $control_index ]['result'] = $result;
				$this->controls[ $control_index ]['error']  = '' === $this->last_error ? '' : 'present';
			}
			if ( $is_primary_toc_write && false !== $result && '' === $this->last_error ) {
				++$this->primary_toc_writes;
			}
			return $result;
		}
	}

	$original             = $wpdb;
	$previous_user        = get_current_user_id();
	$observer             = null;
	$previous_suppression = false;
	$previous_completion  = null;
	$http_attempts        = 0;
	$http_filter          = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'editorial_native_fixture_http_blocked' );
	};
	$case_results         = array();
	$filter_attached      = false;

	try {
		editorial_rehearsal_assert( isset( $users['admin'] ) && (int) $users['admin'] > 0, 'TOC transaction fixture requires the disposable administrator.' );
		editorial_rehearsal_assert( $original instanceof wpdb, 'TOC transaction fixture requires the bootstrap wpdb connection.' );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $original ), 'TOC transaction fixture bootstrap connection must start idle.' );
		wp_set_current_user( (int) $users['admin'] );
		add_filter( 'pre_http_request', $http_filter, PHP_INT_MAX, 0 );
		$filter_attached = true;

		$tocs      = editorial_rehearsal_table( 'version_tocs' );
		$relations = editorial_rehearsal_table( 'version_toc_authors' );
		$authors   = editorial_rehearsal_table( 'authors' );
		$versions  = editorial_rehearsal_table( 'item_versions' );
		$suffix    = bin2hex( random_bytes( 8 ) );
		$author_id = editorial_rehearsal_author( 'Synthetic TOC transaction contributor', 'toc-transaction-' . $suffix, 'custom' );
		$item_id   = editorial_rehearsal_item( 'toc-transaction-' . $suffix, (int) $users['admin'] );
		editorial_rehearsal_item_type( $item_id, 'book' );
		$version_data = array(
			'item_id'             => $item_id,
			'file_type'           => 'pdf',
			'source_type'         => 'local_file',
			'source_value'        => 'toc-transaction-' . $suffix . '.pdf',
			'is_encrypted'        => 0,
			'original_filename'   => 'toc-transaction.pdf',
			'language_code'       => 'en',
			'variant_label'       => '',
			'version_role'        => 'main',
			'is_primary'          => 1,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'source_metadata'     => '{}',
			'readiness_status'    => 'ready',
			'playback_compatible' => 1,
			'provider_managed'    => 0,
		);
		editorial_rehearsal_assert( 1 === (int) $original->insert( $versions, $version_data ) && '' === $original->last_error, 'TOC transaction fixture version seed failed.' );
		$version_id = (int) $original->insert_id;
		editorial_rehearsal_assert( $version_id > 0, 'TOC transaction fixture version identity is missing.' );

		$service = new Free_Library_Version_TOC_Service();
		$entries = static function ( int $page, int $canonical_author_id, string $chapter_label ) use ( $service ): array {
			$canonical = $service->canonicalize_entries(
				array(
					array(
						'id'           => 'toc_0123456789abcdef01234567',
						'label'        => 'Part',
						'contributors' => array(),
						'target'       => null,
						'children'     => array(
							array(
								'id'           => 'toc_abcdef0123456789abcdef01',
								'label'        => $chapter_label,
								'contributors' => array(
									array(
										'name'      => 'Synthetic contributor',
										'role'      => 'author',
										'author_id' => $canonical_author_id,
									),
								),
								'target'       => array(
									'type' => 'pdf',
									'page' => $page,
								),
								'children'     => array(),
							),
						),
					),
				)
			);
			editorial_rehearsal_assert( ! is_wp_error( $canonical ) && is_array( $canonical ), 'TOC transaction entries failed the production canonicalizer.' );
			return $canonical;
		};
		$entry_a = $entries( 1, $author_id, 'Chapter one' );
		$entry_b = $entries( 2, $author_id, 'Chapter two' );
		$entry_c = $entries( 3, $author_id, 'Chapter three' );
		$actor   = (int) $users['admin'];

		$read_snapshot         = static function ( wpdb $connection ) use ( $tocs, $relations, $authors, $version_id, $author_id ): array {
			$toc_rows = $connection->get_results( $connection->prepare( 'SELECT * FROM %i WHERE version_id = %d', $tocs, $version_id ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $toc_rows ) && count( $toc_rows ) <= 1 && '' === $connection->last_error, 'TOC transaction fixture canonical-row read failed.' );
			$relation_rows = $connection->get_results( $connection->prepare( 'SELECT * FROM %i WHERE version_id = %d ORDER BY id ASC', $relations, $version_id ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $relation_rows ) && '' === $connection->last_error, 'TOC transaction fixture author-relation read failed.' );
			$author_rows = $connection->get_results( $connection->prepare( 'SELECT * FROM %i WHERE id = %d', $authors, $author_id ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $author_rows ) && 1 === count( $author_rows ) && '' === $connection->last_error, 'TOC transaction fixture seeded-author read failed.' );
			return array(
				'toc'       => $toc_rows,
				'relations' => $relation_rows,
				'author'    => $author_rows[0],
			);
		};
		$assert_state          = static function ( int $revision, array $draft, ?array $published, int $canonical_author_id ) use ( $read_snapshot, $original, $service ): void {
			$snapshot = $read_snapshot( $original );
			editorial_rehearsal_assert( 1 === count( $snapshot['toc'] ), 'TOC transaction fixture omitted its canonical row.' );
			$row = $snapshot['toc'][0];
			editorial_rehearsal_assert( $revision === (int) $row['content_revision'], 'TOC transaction fixture revision differed from the exact expected value.' );
			editorial_rehearsal_assert( json_decode( (string) $row['draft_json'], true ) === $draft, 'TOC transaction fixture draft JSON differed from canonical entries.' );
			editorial_rehearsal_assert( json_decode( (string) $row['published_json'], true ) === $published, 'TOC transaction fixture published JSON differed from canonical entries.' );
			$expected_relations = array();
			foreach ( array(
				'draft'     => $draft,
				'published' => $published,
			) as $state => $tree ) {
				foreach ( $service->collect_canonical_author_links( $tree ) as $link ) {
					$expected_relations[] = array(
						'entry_state'  => $state,
						'toc_entry_id' => (string) $link['toc_entry_id'],
						'author_id'    => (int) $canonical_author_id,
						'author_role'  => (string) $link['role'],
						'display_name' => (string) $link['display_name'],
					);
				}
			}
			$actual_relations = array();
			foreach ( $snapshot['relations'] as $relation ) {
				$actual_relations[] = array(
					'entry_state'  => (string) $relation['entry_state'],
					'toc_entry_id' => (string) $relation['toc_entry_id'],
					'author_id'    => (int) $relation['author_id'],
					'author_role'  => (string) $relation['author_role'],
					'display_name' => null === $relation['display_name'] ? '' : (string) $relation['display_name'],
				);
			}
			usort( $expected_relations, static fn( array $left, array $right ): int => strcmp( $left['entry_state'] . '|' . $left['toc_entry_id'], $right['entry_state'] . '|' . $right['toc_entry_id'] ) );
			usort( $actual_relations, static fn( array $left, array $right ): int => strcmp( $left['entry_state'] . '|' . $left['toc_entry_id'], $right['entry_state'] . '|' . $right['toc_entry_id'] ) );
			editorial_rehearsal_assert( $expected_relations === $actual_relations, 'TOC transaction fixture canonical author links differed from independently read rows.' );
		};
		$finite_error          = static function ( $result, string $expected_code = '' ): array {
			editorial_rehearsal_assert( is_wp_error( $result ), 'TOC transaction refusal returned success instead of WP_Error.' );
			$envelope = editorial_rehearsal_error( $result );
			editorial_rehearsal_assert( 1 === preg_match( '/^[a-z0-9_]{1,64}$/D', $envelope['error_code'] ) && 503 === $envelope['status'], 'TOC transaction refusal returned an unexpected finite error envelope.' );
			if ( '' !== $expected_code ) {
				editorial_rehearsal_assert( $expected_code === $envelope['error_code'], 'TOC transaction admission error code differed from the finite contract.' );
			}
			return $envelope;
		};
		$invoke                = static function ( string $operation, int $expected_revision, array $submitted_entries ) use ( $service, $version_id, $actor ) {
			if ( 'replace_draft' === $operation ) {
				return $service->replace_draft( $version_id, $expected_revision, 'manual', $submitted_entries, array(), $actor );
			}
			if ( 'persist_extracted_draft' === $operation ) {
				return $service->persist_extracted_draft( $version_id, 'epub3_nav', $submitted_entries, array(), $actor );
			}
			return $service->publish( $version_id, $expected_revision, $actor );
		};
		$set_completion        = static function ( wpdb $connection, int $mode ): void {
			$query = $connection->prepare( 'SET SESSION completion_type = %d', $mode );
			editorial_rehearsal_assert( is_string( $query ) && false !== $connection->query( $query ) && '' === $connection->last_error, 'TOC transaction fixture could not set its private session completion mode.' );
			$actual   = $connection->get_var( 'SELECT @@SESSION.completion_type' );
			$expected = match ( $mode ) {
				0 => array( 0, '0', 'NO_CHAIN' ),
				1 => array( 1, '1', 'CHAIN' ),
				2 => array( 2, '2', 'RELEASE' ),
			};
			editorial_rehearsal_assert( '' === $connection->last_error && in_array( $actual, $expected, true ), 'TOC transaction fixture completion mode readback differed.' );
		};
		$assert_native_control = static function ( Editorial_Version_TOC_Transaction_DB $connection, array $expected_sql ): void {
			editorial_rehearsal_assert( array_column( $connection->controls, 'sql' ) === $expected_sql, 'TOC transaction fixture attempted unexpected completion statements.' );
			foreach ( $connection->controls as $control ) {
				editorial_rehearsal_assert( 0 === $control['result'] && '' === $control['error'], 'TOC transaction fixture did not preserve native zero-valued control success.' );
			}
		};

		$initial = editorial_rehearsal_require_success( $service->replace_draft( $version_id, 0, 'manual', $entry_a, array(), $actor ), 'TOC transaction fixture initial draft seed' );
		editorial_rehearsal_assert( 1 === (int) ( $initial['content_revision'] ?? 0 ), 'TOC transaction fixture initial draft revision differed.' );
		$assert_state( 1, $entry_a, null, $author_id );
		$initial_publication = editorial_rehearsal_require_success( $service->publish( $version_id, 1, $actor ), 'TOC transaction fixture initial publication seed' );
		editorial_rehearsal_assert( 2 === (int) ( $initial_publication['content_revision'] ?? 0 ), 'TOC transaction fixture initial publication revision differed.' );
		$assert_state( 2, $entry_a, $entry_a, $author_id );
		$draft_b = editorial_rehearsal_require_success( $service->replace_draft( $version_id, 2, 'manual', $entry_b, array(), $actor ), 'TOC transaction fixture healthy draft case' );
		editorial_rehearsal_assert( 3 === (int) ( $draft_b['content_revision'] ?? 0 ), 'TOC transaction fixture healthy draft revision differed.' );
		$assert_state( 3, $entry_b, $entry_a, $author_id );

		$observer = new Editorial_Version_TOC_Transaction_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$observer->set_prefix( $original->prefix );
		$observer->configure_tables( $tocs, $relations, $authors );
		$previous_suppression = (bool) $observer->suppress_errors( true );
		$observer->reset_observations();
		$completion = $observer->get_var( 'SELECT @@SESSION.completion_type' );
		editorial_rehearsal_assert( '' === $observer->last_error && in_array( $completion, array( 0, 1, 2, '0', '1', '2', 'NO_CHAIN', 'CHAIN', 'RELEASE' ), true ), 'TOC transaction fixture could not read the private session completion mode.' );
		$previous_completion = match ( $completion ) {
			0, '0', 'NO_CHAIN' => 0,
			1, '1', 'CHAIN' => 1,
			2, '2', 'RELEASE' => 2,
		};
		$set_completion( $observer, 0 );
		$autocommit = $observer->get_var( 'SELECT @@SESSION.autocommit' );
		editorial_rehearsal_assert( '' === $observer->last_error && in_array( $autocommit, array( 1, '1' ), true ) && false === Free_Library_Transaction_State::is_active( $observer ), 'TOC transaction fixture private connection must start idle with autocommit enabled.' );

		$assert_clean_after = static function ( array $preimage, wpdb $database ) use ( $read_snapshot, $original ): void {
			editorial_rehearsal_assert( $preimage === $read_snapshot( $original ), 'TOC transaction failure changed the exact bootstrap-connection preimage.' );
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $database ), 'TOC transaction failure left the private connection active or unknown.' );
			$actual_autocommit = $database->get_var( 'SELECT @@SESSION.autocommit' );
			editorial_rehearsal_assert( '' === $database->last_error && in_array( $actual_autocommit, array( 1, '1' ), true ), 'TOC transaction fixture changed private autocommit.' );
		};
		$run_with_observer  = static function ( callable $callback ) use ( $observer, $original ) {
			$GLOBALS['wpdb'] = $observer; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exercise the production writer on its isolated native observer connection.
			try {
				return $callback();
			} finally {
				$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact bootstrap connection before independent row inspection.
			}
		};
		$read_revision      = static function () use ( $read_snapshot, $original ): int {
			$snapshot = $read_snapshot( $original );
			editorial_rehearsal_assert( 1 === count( $snapshot['toc'] ), 'TOC transaction fixture could not read current revision.' );
			return (int) $snapshot['toc'][0]['content_revision'];
		};

		foreach ( array( 'replace_draft', 'persist_extracted_draft', 'publish' ) as $operation ) {
			$preimage      = $read_snapshot( $original );
			$item_preimage = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', editorial_rehearsal_table( 'items' ), $item_id ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $item_preimage ) && '' === $original->last_error, 'TOC caller-transaction fixture item preimage failed.' );
			$GLOBALS['wpdb'] = $observer; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Start one caller-owned transaction on the isolated observer connection.
			$observer->fault = '';
			$observer->reset_observations();
			editorial_rehearsal_assert( false !== $observer->query( 'START TRANSACTION' ) && '' === $observer->last_error, 'TOC caller-transaction fixture could not start its caller-owned transaction.' );
			editorial_rehearsal_assert( 1 === (int) $observer->update( editorial_rehearsal_table( 'items' ), array( 'description' => 'Uncommitted caller transaction marker' ), array( 'id' => $item_id ), array( '%s' ), array( '%d' ) ) && '' === $observer->last_error, 'TOC caller-transaction fixture could not seed its uncommitted synthetic item update.' );
			$observer->reset_observations();
			$result = $run_with_observer( static fn() => $invoke( $operation, $read_revision(), $entry_c ) );
			$error  = $finite_error( $result, 'toc_transaction_failed' );
			editorial_rehearsal_assert( array() === $observer->controls && 0 === $observer->write_attempts && 0 < $observer->state_probes, 'TOC writer attempted ownership SQL or a persistent write inside a caller transaction.' );
			editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $observer ), 'TOC writer refusal did not preserve the caller transaction.' );
			$observer_item = $observer->get_row( $observer->prepare( 'SELECT * FROM %i WHERE id = %d', editorial_rehearsal_table( 'items' ), $item_id ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $observer_item ) && 'Uncommitted caller transaction marker' === (string) $observer_item['description'], 'TOC caller-transaction fixture lost its uncommitted synthetic update.' );
			editorial_rehearsal_assert( $item_preimage === $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', editorial_rehearsal_table( 'items' ), $item_id ), ARRAY_A ), 'TOC caller-transaction update escaped before caller rollback.' );
			$rollback_result = $observer->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			editorial_rehearsal_assert( 0 === $rollback_result && '' === $observer->last_error && false === Free_Library_Transaction_State::is_active( $observer ), 'TOC caller could not explicitly roll back its preserved transaction.' );
			editorial_rehearsal_assert( $item_preimage === $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', editorial_rehearsal_table( 'items' ), $item_id ), ARRAY_A ), 'TOC caller rollback did not restore the synthetic item preimage.' );
			editorial_rehearsal_assert( $preimage === $read_snapshot( $original ), 'TOC caller-transaction refusal changed canonical TOC rows.' );
			$case_results[] = array(
				'operation'       => $operation,
				'case'            => 'caller_transaction',
				'error'           => $error,
				'caller_rollback' => true,
			);
		}

		foreach ( array( 'replace_draft', 'persist_extracted_draft', 'publish' ) as $operation ) {
			$preimage        = $read_snapshot( $original );
			$observer->fault = 'probe_unknown';
			$observer->reset_observations();
			$result          = $run_with_observer( static fn() => $invoke( $operation, $read_revision(), $entry_c ) );
			$error           = $finite_error( $result, 'toc_transaction_failed' );
			$observer->fault = '';
			editorial_rehearsal_assert( 1 === $observer->fault_hits && 1 === $observer->state_probes && array() === $observer->controls && 0 === $observer->write_attempts, 'Unknown transaction-state probe attempted ownership SQL or a persistent write.' );
			$assert_clean_after( $preimage, $observer );
			$case_results[] = array(
				'operation'             => $operation,
				'case'                  => 'unknown_probe',
				'error'                 => $error,
				'no_ownership_or_write' => true,
			);
		}

		$failure_modes = array( 'start_false', 'start_error', 'start_throw', 'relation_delete_false', 'relation_delete_throw', 'commit_false', 'commit_error', 'commit_throw', 'author_lookup_native_error' );
		foreach ( array( 'replace_draft', 'publish' ) as $operation ) {
			foreach ( $failure_modes as $fault ) {
				$preimage        = $read_snapshot( $original );
				$expected_rev    = $read_revision();
				$observer->fault = $fault;
				$observer->reset_observations();
				$result          = $run_with_observer( static fn() => $invoke( $operation, $expected_rev, $entry_c ) );
				$error           = 'author_lookup_native_error' === $fault ? $finite_error( $result, 'toc_author_storage_unavailable' ) : $finite_error( $result );
				$observer->fault = '';
				editorial_rehearsal_assert( 1 === $observer->fault_hits, 'TOC transaction fixture did not inject exactly the selected native query failure.' );
				if ( str_starts_with( $fault, 'start_' ) ) {
					editorial_rehearsal_assert( 0 === $observer->write_attempts && 0 === $observer->primary_toc_writes, 'Failed TOC transaction start reached a persistent write.' );
				} elseif ( 'author_lookup_native_error' === $fault ) {
					$expected_metadata_select = $observer->prepare( 'SELECT id, name, slug FROM %i WHERE id IN (%d) ORDER BY id ASC FOR UPDATE', $authors, $author_id );
					editorial_rehearsal_assert( is_string( $expected_metadata_select ) && array( $expected_metadata_select ) === $observer->metadata_selects, 'TOC author metadata fault did not observe the exact seeded-author lock SELECT.' );
					editorial_rehearsal_assert( true === $observer->native_metadata_error, 'TOC author metadata fault did not capture a native false result with a database diagnostic.' );
					editorial_rehearsal_assert( 0 === $observer->write_attempts && 0 === $observer->primary_toc_writes && 0 === $observer->relation_delete_attempts && 0 === $observer->relation_insert_attempts, 'Failed TOC author metadata lookup reached a persistent write.' );
				} else {
					editorial_rehearsal_assert( 1 === $observer->primary_toc_writes, 'TOC primary write did not succeed before the selected relation or commit failure.' );
					editorial_rehearsal_assert( 1 === $observer->relation_delete_attempts, 'TOC transaction did not attempt the selected author-relation DELETE.' );
				}
				if ( ! str_starts_with( $fault, 'start_' ) ) {
					editorial_rehearsal_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', array_column( $observer->controls, 'sql' ), true ), 'TOC transaction failure omitted explicit rollback completion.' );
					$rollback_controls = array_values( array_filter( $observer->controls, static fn( array $control ): bool => str_starts_with( $control['sql'], 'ROLLBACK' ) ) );
					editorial_rehearsal_assert( 1 === count( $rollback_controls ) && 0 === $rollback_controls[0]['result'] && '' === $rollback_controls[0]['error'], 'TOC transaction rollback lacked a native zero-valued acknowledgement.' );
				}
				$assert_clean_after( $preimage, $observer );
				$case_results[] = array(
					'operation'         => $operation,
					'case'              => $fault,
					'error'             => $error,
					'preimage_restored' => true,
				);
			}
		}

		foreach ( array(
			'replace_draft' => $entry_c,
			'publish'       => $entry_c,
		) as $operation => $submitted_entries ) {
			$expected_revision = $read_revision();
			$observer->fault   = '';
			$observer->reset_observations();
			$set_completion( $observer, 1 );
			$result = $run_with_observer( static fn() => $invoke( $operation, $expected_revision, $submitted_entries ) );
			editorial_rehearsal_assert( ! is_wp_error( $result ) && is_array( $result ), 'TOC transaction healthy completion-mode operation failed.' );
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $observer ), 'TOC transaction healthy completion-mode operation left a chained transaction active.' );
			$actual_completion = $observer->get_var( 'SELECT @@SESSION.completion_type' );
			editorial_rehearsal_assert( '' === $observer->last_error && in_array( $actual_completion, array( 1, '1', 'CHAIN' ), true ), 'TOC transaction operation did not preserve completion_type=1.' );
			$assert_native_control( $observer, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) );
			if ( 'replace_draft' === $operation ) {
				++$expected_revision;
				$assert_state( $expected_revision, $entry_c, $entry_a, $author_id );
			} else {
				++$expected_revision;
				$assert_state( $expected_revision, $entry_c, $entry_c, $author_id );
			}
			$case_results[] = array(
				'operation'             => $operation,
				'case'                  => 'completion_type_chain',
				'native_controls'       => true,
				'idle_after_completion' => true,
			);
			$set_completion( $observer, 0 );
		}

		editorial_rehearsal_assert( 0 === $http_attempts, 'TOC transaction fixture attempted WordPress HTTP.' );
		return array(
			'cases'                    => count( $case_results ),
			'case_results'             => $case_results,
			'preimages_verified'       => true,
			'caller_transactions_kept' => true,
			'explicit_completion_idle' => true,
			'autocommit_enabled'       => true,
			'http_attempts'            => $http_attempts,
		);
	} finally {
		if ( null !== $observer ) {
			$GLOBALS['wpdb'] = $observer; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Final cleanup is limited to the newly created disposable connection.
			$observer->fault = '';
			try {
				if ( false !== Free_Library_Transaction_State::is_active( $observer ) ) {
					$cleanup_rollback = $observer->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					editorial_rehearsal_assert( 0 === $cleanup_rollback && '' === $observer->last_error && false === Free_Library_Transaction_State::is_active( $observer ), 'TOC transaction fixture cleanup could not acknowledge its final rollback.' );
				}
				if ( null !== $previous_completion ) {
					$set_completion( $observer, $previous_completion );
				}
				$observer->suppress_errors( $previous_suppression );
				$observer->close();
			} finally {
				$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore bootstrap state after closing the observer.
			}
		}
		$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact bootstrap connection if observer setup failed partway through.
		wp_set_current_user( $previous_user );
		if ( $filter_attached ) {
			remove_filter( 'pre_http_request', $http_filter, PHP_INT_MAX );
		}
	}
}
