<?php
/**
 * Bounded native proof of media transaction closure and finalizer containment.
 *
 * @package FreeLibrary\Tests\Integration
 */

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Dedicated disposable native actor and independent observer are the acceptance protocol.
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- The original native session is restored in finally.

/**
 * Declare the fixed native fault observer after WordPress bootstrap.
 *
 * @return void
 * @throws RuntimeException Only a declared synthetic native injection.
 */
function editorial_media_finalizer_load_db(): void {
	if ( class_exists( 'Editorial_Media_Finalizer_DB', false ) ) {
		return;
	}
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- One observer declared after the WordPress bootstrap.
	/** Native observer restricted to exact fixture version identities. */
	class Editorial_Media_Finalizer_DB extends wpdb {
		/**
		 * Synthetic versions table.
		 *
		 * @var string
		 */
		public $versions = '';
		/**
		 * Exact synthetic fault identity.
		 *
		 * @var int
		 */
		public $target = 0;
		/**
		 * Closed injection mode.
		 *
		 * @var string
		 */
		public $mode = '';
		/**
		 * Observed caller transaction controls.
		 *
		 * @var array
		 */
		public $controls = array();
		/**
		 * Exact version deletion attempts.
		 *
		 * @var array
		 */
		public $deletes = array();
		/**
		 * Injection labels, without raw diagnostics.
		 *
		 * @var array
		 */
		public $injections = array();
		/**
		 * Work queries excluding the transaction-state probe.
		 *
		 * @var int
		 */
		public $work_queries = 0;

		/**
		 * Apply fixed control faults only after the native command has applied.
		 *
		 * @param string $query Native SQL.
		 * @return int|bool Native result or fixed fault.
		 */
		public function query( $query ) {
			$probe = str_starts_with( $query, 'SAVEPOINT free_library_command_guard_' ) || str_starts_with( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) || 'SHOW ERRORS LIMIT 1' === $query;
			if ( $probe && 'unknown' === $this->mode && str_starts_with( $query, 'SAVEPOINT free_library_command_guard_' ) ) {
				$this->injections[] = 'unknown_state';
				return false;
			}
			if ( ! $probe ) {
				++$this->work_queries;
			}
			if ( in_array( $query, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
				$this->controls[] = $query;
				if ( ( 'START TRANSACTION' === $query && 'start_false_applied' === $this->mode ) || ( 'COMMIT AND NO CHAIN NO RELEASE' === $query && 'commit_false_applied' === $this->mode ) ) {
					editorial_rehearsal_assert( 0 === parent::query( $query ) && '' === $this->last_error, 'Native injected control did not apply cleanly.' );
					$this->injections[] = $this->mode;
					return false;
				}
			}
			return parent::query( $query );
		}

		/**
		 * Throw only at the exact staged write or failed-cleanup checkpoint.
		 *
		 * @param string     $table Native table.
		 * @param array      $data Fields.
		 * @param array      $where Exact identity.
		 * @param array|null $format Native formats.
		 * @param array|null $where_format Native predicate formats.
		 * @return int|false Native result.
		 * @throws RuntimeException Only at the exact synthetic fixture write.
		 */
		public function update( $table, $data, $where, $format = null, $where_format = null ) {
			if ( $this->versions === $table && (int) ( $where['id'] ?? 0 ) === $this->target ) {
				if ( 'stage_throw' === $this->mode && ( $data['readiness_status'] ?? '' ) === 'pending_delete' ) {
					$this->injections[] = 'stage_throw';
					throw new RuntimeException( 'Synthetic sensitive finalizer sentinel.' );
				}
				if ( 'cleanup_faults' === $this->mode && array_key_exists( 'source_metadata', $data ) && ! array_key_exists( 'readiness_status', $data ) ) {
					$this->injections[] = 'checkpoint_throw';
					throw new RuntimeException( 'Synthetic sensitive finalizer sentinel.' );
				}
			}
			return parent::update( $table, $data, $where, $format, $where_format );
		}

		/**
		 * Contain a throw before deleting one exact synthetic tombstone.
		 *
		 * @param string     $table Native table.
		 * @param array      $where Exact identity.
		 * @param array|null $where_format Native predicate formats.
		 * @return int|false Native result.
		 * @throws RuntimeException Only before the exact synthetic tombstone delete.
		 */
		public function delete( $table, $where, $where_format = null ) {
			if ( $this->versions === $table ) {
				$id              = (int) ( $where['id'] ?? 0 );
				$this->deletes[] = $id;
				if ( 'cleanup_faults' === $this->mode && $this->target === $id ) {
					$this->injections[] = 'delete_throw';
					throw new RuntimeException( 'Synthetic sensitive finalizer sentinel.' );
				}
			}
			return parent::delete( $table, $where, $where_format );
		}
	}
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
}

/**
 * Exercise direct media closure and bounded batches on real wpdb sessions.
 *
 * @param array $users Synthetic WordPress principals.
 * @return array Finite evidence, without installed-provider or full-form claims.
 */
function editorial_rehearsal_media_finalizers( array $users ): array {
	global $wpdb;
	$original = $wpdb;
	$previous = get_current_user_id();
	$versions = editorial_rehearsal_table( 'item_versions' );
	$items    = editorial_rehearsal_table( 'items' );
	$root     = '/tmp/free-library-common-cover-' . bin2hex( random_bytes( 6 ) );
	editorial_rehearsal_assert( wp_mkdir_p( $root . '/public/free-library/temp' ) && wp_mkdir_p( $root . '/protected' ), 'Native media fixture roots unavailable.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Protect only the fresh disposable fixture root.
	editorial_rehearsal_assert( chmod( $root, 0700 ), 'Native media fixture root protection failed.' );
	$upload_filter  = static function ( array $uploads ) use ( $root ): array {
		$uploads['basedir'] = $root . '/public';
		$uploads['path']    = $uploads['basedir'];
		$uploads['baseurl'] = 'https://editorial-command-rehearsal.invalid/media-finalizer';
		$uploads['url']     = $uploads['baseurl'];
		$uploads['subdir']  = '';
		$uploads['error']   = false;
		return $uploads;
	};
	$private_filter = static function () use ( $root ): string {
		return $root . '/protected';
	};
	add_filter( 'upload_dir', $upload_filter, 100 );
	add_filter( 'free_library_private_media_root', $private_filter, 100 );
	editorial_media_finalizer_load_db();
	$db           = new Editorial_Media_Finalizer_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$db->versions = $versions;
	$db->set_prefix( $original->prefix );
	$observer       = editorial_rehearsal_prepare_child_db();
	$receipts       = array();
	$scheduled      = 0;
	$schedule_fault = static function ( $value, $event ) use ( $db, &$scheduled ) {
		if ( 'free_library_finalize_media_deletions' === $event->hook ) {
			++$scheduled;
			if ( 'cleanup_faults' === $db->mode ) {
				$db->injections[] = 'scheduler_throw';
				throw new RuntimeException( 'Synthetic sensitive finalizer sentinel.' );
			}
		}
		return $value;
	};
	$read           = static function ( int $id ) use ( $observer, $versions ) {
		$row = $observer->get_row( $observer->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $id ), ARRAY_A );
		editorial_rehearsal_assert( '' === $observer->last_error, 'Native media observer failed.' );
		return $row;
	};
	$seed           = static function ( int $item, string $reference, bool $local = false, bool $pending = false ) use ( $original, $versions, $users ): int {
		$data = array(
			'item_id'             => $item,
			'author_id'           => (int) $users['admin'],
			'file_type'           => 'text/plain',
			'source_type'         => $local ? 'local_file' : 'url',
			'source_value'        => $reference,
			'is_encrypted'        => 0,
			'original_filename'   => $local ? basename( $reference ) : '',
			'language_code'       => 'en',
			'variant_label'       => '',
			'version_role'        => 'main',
			'is_primary'          => 0,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'source_metadata'     => $pending ? wp_json_encode(
				array(
					'delete_pending' => array(
						'requested_item_id' => 0,
						'attempts'          => 0,
						'last_error'        => '',
					),
				)
			) : '{}',
			'readiness_status'    => $pending ? 'pending_delete' : 'ready',
			'playback_compatible' => 0,
			'provider_managed'    => $local ? 1 : 0,
			'source_hash'         => hash( 'sha256', $reference ),
			'date_created'        => current_time( 'mysql' ),
		);
		editorial_rehearsal_assert( 1 === $original->insert( $versions, $data ), 'Native media version seed failed.' );
		return (int) $original->insert_id;
	};
	$reset          = static function ( string $mode, int $target ) use ( $db, &$scheduled ): void {
		$db->mode         = $mode;
		$db->target       = $target;
		$db->controls     = array();
		$db->deletes      = array();
		$db->injections   = array();
		$db->work_queries = 0;
		$scheduled        = 0;
	};
	try {
		editorial_rehearsal_assert( 0 === $db->query( 'SET SESSION completion_type = 1' ), 'Native media chain mode unavailable.' );
		editorial_rehearsal_assert( ! class_exists( 'IARF_LMS_Library_Authoring_Gateway' ) && ! class_exists( 'IARF_LMS_Library_Gateway' ), 'Native media fixture requires the neutral host.' );
		wp_set_current_user( $users['admin'] );
		wp_clear_scheduled_hook( 'free_library_finalize_media_deletions' );
		add_filter( 'pre_schedule_event', $schedule_fault, 100, 2 );
		$GLOBALS['wpdb'] = $db;
		$service         = new Free_Library_Media_Service();
		foreach ( array( 'delete_versions', 'cancel_staged_upload' ) as $operation ) {
			$modes = array( 'healthy', 'commit_false_applied', 'start_false_applied' );
			if ( 'delete_versions' === $operation ) {
				$modes[] = 'stage_throw';
				$modes[] = 'cleanup_faults';
			}
			foreach ( $modes as $mode ) {
				$local = 'cancel_staged_upload' === $operation;
				$item  = $local ? 0 : editorial_rehearsal_item( 'media-finalizer-' . bin2hex( random_bytes( 6 ) ), (int) $users['admin'] );
				$path  = '';
				$ref   = 'https://editorial-command-rehearsal.invalid/reference-' . bin2hex( random_bytes( 6 ) );
				if ( $local ) {
					$ref  = 'free-library/temp/u' . (int) $users['admin'] . '-' . bin2hex( random_bytes( 12 ) ) . '.txt';
					$path = $root . '/public/' . $ref;
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Bounded synthetic text in the fresh private fixture root.
					editorial_rehearsal_assert( strlen( 'Synthetic staged text only.' ) === file_put_contents( $path, 'Synthetic staged text only.', LOCK_EX ) && chmod( $path, 0600 ), 'Native staged text setup failed.' );
				}
				$id     = $seed( $item, $ref, $local );
				$before = $read( $id );
				$second = 'cleanup_faults' === $mode ? $seed( $item, 'https://editorial-command-rehearsal.invalid/later-' . bin2hex( random_bytes( 6 ) ) ) : 0;
				$ids    = $second > 0 ? array( $id, $second ) : array( $id );
				$result = null;
				$thrown = false;
				$reset( $mode, $id );
				try {
					$result = $local ? $service->cancel_staged_upload( $id, (int) $users['admin'], false ) : $service->delete_versions( $ids, $item );
				} catch ( Throwable $error ) {
					editorial_rehearsal_assert( 'stage_throw' === $mode && $error instanceof RuntimeException && 'Synthetic sensitive finalizer sentinel.' === $error->getMessage(), 'Native media encountered an undeclared throwable.' );
					$thrown = true;
				}
				$after = $read( $id );
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && false === $db->suppress_errors, 'Native media transaction or diagnostic suppression leaked.' );
				editorial_rehearsal_assert( ! str_contains( (string) wp_json_encode( $result ), 'Synthetic sensitive finalizer sentinel' ), 'Native media response exposed a raw exception.' );
				if ( 'healthy' === $mode ) {
					$logical_success = $local ? is_array( $result ) && true === $result['deleted'] && $id === $result['file_id'] : true === $result;
					$cleanup_ready   = null === $after && array( $id ) === $db->deletes;
					if ( $local ) {
						$metadata      = is_array( $after ) ? json_decode( $after['source_metadata'], true ) : array();
						$cleanup_ready = is_array( $after ) && 0 === (int) $after['item_id'] && 'pending_delete' === $after['readiness_status']
							&& 1 === (int) $after['provider_managed'] && $ref === $after['source_value'] && array() === $db->deletes
							&& 'reference_write_coordination_required' === ( $metadata['delete_pending']['last_error'] ?? null )
							&& hash( 'sha256', 'Synthetic staged text only.' ) === hash_file( 'sha256', $path );
					}
					editorial_rehearsal_assert( $logical_success && $cleanup_ready && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls && 0 === $scheduled, 'Native healthy media deletion did not close with its admitted cleanup posture.' );
				} elseif ( 'commit_false_applied' === $mode ) {
					editorial_rehearsal_assert( is_wp_error( $result ) && 'library_media_delete_commit_failed' === $result->get_error_code() && 500 === $result->get_error_data()['status'] && 'unverified' === $result->get_error_data()['transaction_outcome'] && is_array( $after ) && 0 === (int) $after['item_id'] && 'pending_delete' === $after['readiness_status'] && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls && array() === $db->deletes && 0 === $scheduled && ( ! $local || hash( 'sha256', 'Synthetic staged text only.' ) === hash_file( 'sha256', $path ) ), 'Native ambiguous media commit lost its tombstone or started cleanup.' );
				} elseif ( 'cleanup_faults' === $mode ) {
					editorial_rehearsal_assert( true === $result && is_array( $after ) && 'pending_delete' === $after['readiness_status'] && array( $id, $second ) === $db->deletes && null === $read( $second ) && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls && in_array( 'checkpoint_throw', $db->injections, true ) && in_array( 'scheduler_throw', $db->injections, true ), 'Native postcommit faults changed logical deletion success or stopped later cleanup.' );
				} else {
					editorial_rehearsal_assert( ( 'stage_throw' === $mode ? $thrown && null === $result && array( 'stage_throw' ) === $db->injections : is_wp_error( $result ) && 'library_media_delete_transaction_failed' === $result->get_error_code() && 500 === $result->get_error_data()['status'] ) && $before === $after && array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->controls && array() === $db->deletes && 0 === $scheduled && ( ! $local || is_file( $path ) ), 'Native owned precommit failure did not preserve its preimage.' );
				}
				$receipts[] = array(
					'operation' => $operation,
					'mode'      => $mode,
					'passed'    => true,
				);
				$db->mode   = '';
			}
		}
		foreach ( array( 'healthy', 'cleanup_faults' ) as $mode ) {
			$first  = $seed( 0, 'https://editorial-command-rehearsal.invalid/first-' . bin2hex( random_bytes( 6 ) ), false, true );
			$second = $seed( 0, 'https://editorial-command-rehearsal.invalid/second-' . bin2hex( random_bytes( 6 ) ), false, true );
			$before = $read( $first );
			$reset( $mode, $first );
			$result = $service->finalize_pending_deletions( array( $first, $second ) );
			editorial_rehearsal_assert( array( $first, $second ) === $db->deletes && null === $read( $second ) && false === Free_Library_Transaction_State::is_active( $db ) && array() === $db->controls, 'Native finalizer batch stopped early or changed transaction controls.' );
			if ( 'healthy' === $mode ) {
				editorial_rehearsal_assert( true === $result && null === $read( $first ) && 0 === $scheduled, 'Native healthy batch did not delete both exact rows.' );
			} else {
				$data = is_wp_error( $result ) ? $result->get_error_data() : array();
				editorial_rehearsal_assert( is_wp_error( $result ) && 'library_media_cleanup_pending' === $result->get_error_code() && 503 === $data['status'] && 1 === count( $data['failures'] ) && $first === $data['failures'][0]['version_id'] && 'library_media_cleanup_exception' === $data['failures'][0]['code'] && $before === $read( $first ) && array( 'delete_throw', 'checkpoint_throw', 'scheduler_throw' ) === $db->injections && 1 === $scheduled && ! str_contains( (string) wp_json_encode( $result ), 'Synthetic sensitive finalizer sentinel' ), 'Native batch faults were not contained with fixed public errors.' );
			}
			$receipts[] = array(
				'operation' => 'batch',
				'mode'      => $mode,
				'passed'    => true,
			);
			$db->mode   = '';
		}
		foreach ( array( 'active', 'unknown' ) as $mode ) {
			$id       = $seed( 0, 'https://editorial-command-rehearsal.invalid/refusal-' . bin2hex( random_bytes( 6 ) ), false, true );
			$sentinel = editorial_rehearsal_item( 'media-finalizer-sentinel-' . bin2hex( random_bytes( 6 ) ), (int) $users['admin'] );
			$before   = $read( $id );
			if ( 'active' === $mode ) {
				editorial_rehearsal_assert( 0 === $db->query( 'START TRANSACTION' ) && 1 === $db->update( $items, array( 'title' => 'Synthetic caller sentinel' ), array( 'id' => $sentinel ) ), 'Native caller transaction setup failed.' );
			}
			$reset( $mode, $id );
			$result = $service->finalize_pending_deletions( array( $id ) );
			editorial_rehearsal_assert( is_wp_error( $result ) && 'library_media_cleanup_transaction_unready' === $result->get_error_code() && 503 === $result->get_error_data()['status'] && 0 === $db->work_queries && array() === $db->controls && array() === $db->deletes && 0 === $scheduled && $before === $read( $id ), 'Native finalizer refusal performed cleanup work.' );
			$db->mode = '';
			if ( 'active' === $mode ) {
				editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $db ) && 'Synthetic caller sentinel' === $db->get_var( $db->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $sentinel ) ) && 'Legacy title' === $observer->get_var( $observer->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $sentinel ) ), 'Native finalizer refusal lost or committed caller work.' );
				editorial_rehearsal_assert( 0 === $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $db ), 'Native caller rollback failed.' );
			} else {
				editorial_rehearsal_assert( array( 'unknown_state' ) === $db->injections && false === Free_Library_Transaction_State::is_active( $db ), 'Native unknown probe changed the idle session.' );
			}
			$receipts[] = array(
				'operation' => 'admission',
				'mode'      => $mode,
				'passed'    => true,
			);
		}
	} finally {
		remove_filter( 'pre_schedule_event', $schedule_fault, 100 );
		$db->mode = '';
		if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		}
		$db->close();
		$observer->close();
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous );
		remove_filter( 'upload_dir', $upload_filter, 100 );
		remove_filter( 'free_library_private_media_root', $private_filter, 100 );
		editorial_common_cover_cleanup( $root );
	}
	editorial_rehearsal_assert( 12 === count( $receipts ), 'Native media finalizer matrix changed its fixed envelope.' );
	return array(
		'cases'                 => count( $receipts ),
		'matrix'                => $receipts,
		'real_wpdb'             => true,
		'provider_io'           => false,
		'completion_type_chain' => true,
		'whole_form_atomic'     => false,
	);
}
