<?php
/**
 * Bounded native proof of staged cover tuple persistence and safe failure retention.
 *
 * @package FreeLibrary\Tests\Integration
 */

require_once __DIR__ . '/class-editorial-media-finalizer-db.php';

/**
 * Declare the observer after WordPress bootstrap.
 *
 * @return void
 */
function editorial_common_cover_load_db(): void {
	if ( class_exists( 'Editorial_Common_Cover_DB', false ) ) {
		return;
	}
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- One native observer declared after WordPress bootstrap.
	/** Observer confined to one synthetic item and a closed fault matrix. */
	class Editorial_Common_Cover_DB extends wpdb {
		/**
		 * Canonical synthetic table.
		 *
		 * @var string
		 */
		public $items = '';
		/**
		 * Fixed synthetic identity.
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
		 * Native fault count.
		 *
		 * @var int
		 */
		public $injected = 0;
		/**
		 * Whether the common cover write was observed.
		 *
		 * @var bool
		 */
		public $cover_written = false;
		/**
		 * Exact canonical cover UPDATE statements observed on this connection.
		 *
		 * @var array<int, string>
		 */
		public $cover_queries = array();
		/**
		 * Exact canonical cover readback statements observed on this connection.
		 *
		 * @var array<int, string>
		 */
		public $cover_read_queries = array();

		/**
		 * Fixture-owned storage root.
		 *
		 * @var string
		 */
		public $root = '';
		/**
		 * Exact observed destination, never user/provider storage.
		 *
		 * @var string
		 */
		public $copy_path = '';
		/**
		 * Observed destination content hash before mutation.
		 *
		 * @var string
		 */
		public $copy_hash = '';
		/**
		 * Whether the actual cache option hook was reached.
		 *
		 * @var bool
		 */
		public $cache_attempted = false;

		/**
		 * Learn only the native identity of this synthetic create.
		 *
		 * @param string     $table Native table.
		 * @param array      $data Synthetic fields.
		 * @param array|null $format Native formats.
		 * @return int|false Actual insert result.
		 */
		public function insert( $table, $data, $format = null ) {
			$result = parent::insert( $table, $data, $format );
			if ( $table === $this->items && 0 === $this->target && 1 === $result ) {
				$this->target = $this->insert_id;
			}
			return $result;
		}

		/**
		 * Inject after the exact primary wpdb update, independent of SQL quoting.
		 *
		 * @param string     $table Native table.
		 * @param array      $data Synthetic fields.
		 * @param array      $where Fixed target predicate.
		 * @param array|null $format Native formats.
		 * @param array|null $where_format Native predicate formats.
		 * @return int|false Actual update result or fixed applied failure.
		 */
		public function update( $table, $data, $where, $format = null, $where_format = null ) {
			$result = parent::update( $table, $data, $where, $format, $where_format );
			if ( $table === $this->items && (int) ( $where['id'] ?? 0 ) === $this->target && array_key_exists( 'content_revision', $data ) && 'metadata_false_applied' === $this->mode ) {
				editorial_rehearsal_assert( 1 === $result, 'Native partial primary write did not apply.' );
				++$this->injected;
				return false;
			}
			return $result;
		}

		/**
		 * Observe the actual allocated copy before injecting a fixed native fault.
		 *
		 * @param string $sql Actual synthetic target SQL.
		 * @return void
		 */
		private function observe_copy( string $sql ): void {
			editorial_rehearsal_assert( 1 === preg_match( "/thumbnail_path = '([^']+)'/", $sql, $match ), 'Native cover destination was absent.' );
			$reference = $match[1];
			if ( str_starts_with( $reference, 'protected-local://' ) ) {
				$path = $this->root . '/protected/' . substr( $reference, strlen( 'protected-local://' ) );
			} else {
				editorial_rehearsal_assert( str_starts_with( $reference, 'free-library/' ), 'Native public copy reference invalid.' );
				$path = $this->root . '/public/' . $reference;
			}
			editorial_rehearsal_assert( ! str_contains( $path, '..' ) && ! is_link( $path ) && is_file( $path ) && str_starts_with( (string) realpath( $path ), $this->root . '/' ) && 1 === preg_match( '/^cover-[a-f0-9]{32}(?:-[0-9]+)?\.png$/D', basename( $path ) ), 'Native destination was not the allocated owned nonce copy.' );
			$hash = hash_file( 'sha256', $path );
			editorial_rehearsal_assert( is_string( $hash ), 'Native destination hash unavailable.' );
			$this->copy_path = $path;
			$this->copy_hash = $hash;
		}

		/**
		 * Execute native SQL except for one declared target-specific fault.
		 *
		 * @param string $query Actual SQL.
		 * @return int|bool Native count or declared fault.
		 */
		public function query( $query ) {
			$sql    = str_replace( chr( 96 ), '', (string) $query );
			$target = '' !== $this->items && 1 === preg_match( '/\bWHERE\s+id\s*=\s*' . $this->target . '\b/i', $sql );
			$cover  = $target && str_starts_with( $sql, 'UPDATE ' . $this->items . ' SET thumbnail_path' ) && str_contains( $sql, 'og_image_path' );
			if ( $target && str_starts_with( $sql, 'SELECT id, thumbnail_path, og_image_path' ) ) {
				$this->cover_read_queries[] = $sql;
			}
			if ( 'start_diagnostic_applied' === $this->mode && 'START TRANSACTION' === $query ) {
				$result = parent::query( $query );
				++$this->injected;
				$this->last_error = 'Synthetic native start diagnostic';
				return $result;
			}
			if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query && in_array( $this->mode, array( 'commit_false_applied', 'commit_false_not_applied' ), true ) ) {
				if ( 'commit_false_applied' === $this->mode ) {
					editorial_rehearsal_assert( 0 === parent::query( $query ), 'Native ambiguous commit could not apply.' );
				}
				++$this->injected;
				return false;
			}
			if ( $cover ) {
				$this->cover_queries[] = $sql;
				editorial_rehearsal_assert(
					1 === preg_match( '/\AUPDATE ' . preg_quote( $this->items, '/' ) . ' SET thumbnail_path = .+, og_image_path = .+ WHERE id = [0-9]+\z/D', $sql )
					&& false === strpos( $sql, 'thumbnail_id' )
					&& false === strpos( $sql, 'thumbnail_gdrive_id' )
					&& false === strpos( $sql, 'og_thumbnail_id' ),
					'Native staged cover UPDATE contains only canonical paths.'
				);
				$this->cover_written = true;
				$this->observe_copy( $sql );
				if ( in_array( $this->mode, array( 'zero_not_applied', 'reference_read_false', 'copy_swapped' ), true ) ) {
					if ( 'copy_swapped' === $this->mode ) {
						// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename,WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Only a validated fresh fixture destination; the original held inode remains in the owned root.
						editorial_rehearsal_assert( rename( $this->copy_path, $this->copy_path . '.held' ) && 9 === file_put_contents( $this->copy_path, 'swapped!!', LOCK_EX ), 'Native held-copy swap failed.' );
					}
					++$this->injected;
					return 0;
				}
				$result = parent::query( $query );
				if ( 'zero_applied' === $this->mode ) {
					++$this->injected;
					return 0;
				}
				if ( in_array( $this->mode, array( 'diagnostic_applied', 'diagnostic_rollback_false' ), true ) ) {
					++$this->injected;
					$this->last_error = 'Synthetic private native cover diagnostic';
				}
				return $result;
			}
			if ( $target && $this->cover_written && 'read_missing' === $this->mode && str_starts_with( $sql, 'SELECT id, thumbnail_path' ) ) {
				++$this->injected;
				$this->last_result = array();
				$this->last_error  = '';
				return 0;
			}
			if ( $target && $this->cover_written && 'reference_read_false' === $this->mode && str_starts_with( $sql, 'SELECT thumbnail_path, og_image_path' ) && str_contains( $sql, 'LIMIT 1' ) ) {
				++$this->injected;
				$this->last_error = 'Synthetic native reference diagnostic';
				return false;
			}
			if ( 'diagnostic_rollback_false' === $this->mode && 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
				++$this->injected;
				return false;
			}
			return parent::query( $query );
		}
	}
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
}

/**
 * Inspect only the fresh fixture root without following symlinks.
 *
 * @param string $root Exact fresh mode-0700 fixture root.
 * @return array Relative paths and synthetic content hashes.
 */
function editorial_common_cover_files( string $root ): array {
	$result  = array();
	$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ) );
	$count   = 0;
	foreach ( $entries as $entry ) {
		++$count;
		editorial_rehearsal_assert( $count <= 512 && ! $entry->isLink(), 'Native cover fixture exceeded its owned file envelope.' );
		if ( $entry->isFile() ) {
			$hash = hash_file( 'sha256', $entry->getPathname() );
			editorial_rehearsal_assert( is_string( $hash ), 'Native cover fixture hash failed.' );
			$result[ substr( $entry->getPathname(), strlen( $root ) + 1 ) ] = $hash;
		}
	}
	ksort( $result );
	return $result;
}

/**
 * Remove only this fresh root after validating ownership and bounding entries.
 *
 * @param string $root Exact owned root.
 * @return void
 */
function editorial_common_cover_cleanup( string $root ): void {
	$stat  = lstat( $root );
	$owner = function_exists( 'posix_geteuid' ) ? posix_geteuid() : getmyuid();
	editorial_rehearsal_assert( 1 === preg_match( '~\A/tmp/free-library-common-cover-[a-f0-9]{12}\z~D', $root ) && is_array( $stat ) && $owner === $stat['uid'] && 0700 === ( $stat['mode'] & 0777 ) && is_dir( $root ) && ! is_link( $root ), 'Native cover cleanup root is unowned.' );
	editorial_common_cover_files( $root );
	$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
	foreach ( $entries as $entry ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir,WordPress.WP.AlternativeFunctions.unlink_unlink -- Already bounded fresh private fixture root; never provider or user storage.
		editorial_rehearsal_assert( $entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() ), 'Native cover fixture cleanup failed.' );
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Exact fresh validated fixture root.
	editorial_rehearsal_assert( rmdir( $root ), 'Native cover fixture root cleanup failed.' );
}

/**
 * Count only live streams belonging to this fresh synthetic root.
 *
 * @param string $root Owned root.
 * @return int Live fixture streams.
 */
function editorial_common_cover_streams( string $root ): int {
	$count = 0;
	foreach ( get_resources( 'stream' ) as $handle ) {
		$metadata = stream_get_meta_data( $handle );
		if ( isset( $metadata['uri'] ) && is_string( $metadata['uri'] ) && str_starts_with( $metadata['uri'], $root . '/' ) ) {
			++$count;
		}
	}
	return $count;
}

/**
 * Exercise the actual staged lifecycle using two native database sessions.
 *
 * @param array $users Synthetic WordPress principals.
 * @return array Bounded lifecycle evidence, distinct from full-form atomicity.
 */
function editorial_rehearsal_common_cover_tuple( array $users ): array {
	global $wpdb;
	$original = $wpdb;
	$previous = get_current_user_id();
	$items    = editorial_rehearsal_table( 'items' );
	$root     = '/tmp/free-library-common-cover-' . bin2hex( random_bytes( 6 ) );
	editorial_rehearsal_assert( wp_mkdir_p( $root . '/public/free-library/temp' ) && wp_mkdir_p( $root . '/protected' ), 'Native cover roots could not be created.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict only the newly created disposable root.
	editorial_rehearsal_assert( chmod( $root, 0700 ), 'Native cover root protection failed.' );
	$upload_filter  = static function ( array $uploads ) use ( $root ): array {
		$uploads['basedir'] = $root . '/public';
		$uploads['path']    = $uploads['basedir'];
		$uploads['baseurl'] = 'https://editorial-command-rehearsal.invalid/common-cover';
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
	editorial_common_cover_load_db();
	$db = new Editorial_Common_Cover_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$db->set_prefix( $original->prefix );
	$db->items   = $items;
	$db->root    = $root;
	$observer    = editorial_rehearsal_prepare_child_db();
	$receipts    = array();
	$queue_fault = static function ( $value ) use ( $db ) {
		if ( 'queue_throw' === $db->mode ) {
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Native queue fault ran before commit.' );
			++$db->injected;
			throw new RuntimeException( 'Fixed native queue fault.' );
		}
		return $value;
	};
	$cache_fault = static function ( $value ) use ( $db ) {
		$db->cache_attempted = true;
		if ( in_array( $db->mode, array( 'cache_throw', 'delete_cache_throw' ), true ) ) {
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Native cache fault ran before commit.' );
			++$db->injected;
			throw new RuntimeException( 'Fixed native cache fault.' );
		}
		return $value;
	};
	add_filter( 'pre_update_option_free_library_cover_derivative_queue', $queue_fault, 100 );
	add_filter( 'pre_update_option_free_library_public_cache_version', $cache_fault, 100 );
	try {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exercise explicit no-chain completion on this disposable session only.
		editorial_rehearsal_assert( 0 === $db->query( 'SET SESSION completion_type = 1' ), 'Native cover chain mode unavailable.' );
		wp_set_current_user( $users['admin'] );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Fixed backend bytes exercise storage; no rendered-image claim.
		$bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=', true );
		editorial_rehearsal_assert( is_string( $bytes ) && 68 === strlen( $bytes ), 'Native cover source bytes invalid.' );
		$hash  = hash( 'sha256', $bytes );
		$cases = array();
		foreach ( array( 'public', 'private' ) as $visibility ) {
			foreach ( array( 'healthy', 'zero_not_applied', 'zero_applied', 'diagnostic_applied', 'read_missing', 'diagnostic_rollback_false' ) as $mode ) {
				$cases[] = array( $visibility, $mode, false );
			}
		}
		foreach ( array( 'start_diagnostic_applied', 'commit_false_not_applied', 'commit_false_applied', 'metadata_false_applied', 'copy_swapped', 'reference_read_false' ) as $mode ) {
			$cases[] = array( 'private', $mode, false );
		}
		$cases[] = array( 'public', 'healthy', true );
		$cases[] = array( 'private', 'diagnostic_applied', true );
		$cases[] = array( 'public', 'queue_throw', false );
		$cases[] = array( 'private', 'cache_throw', false );
		foreach ( $cases as $case ) {
			list( $visibility, $mode, $create ) = $case;
			$label                              = $visibility . '/' . $mode . '/' . ( $create ? 'create' : 'update' );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Seed on the ordinary committed session, never the fault connection.
			$GLOBALS['wpdb'] = $original;
			$item            = 0;
			$before          = null;
			if ( ! $create ) {
				$item = editorial_rehearsal_item( 'common-cover-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', $visibility );
				editorial_rehearsal_item_type( $item );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Synthetic committed preimage before the actual operation.
				editorial_rehearsal_assert(
					false !== $original->update(
						$items,
						array(
							'thumbnail_path'      => '',
							'og_image_path'       => '',
							'thumbnail_id'        => 71,
							'thumbnail_gdrive_id' => 'native-retained-cover-marker',
							'og_thumbnail_id'     => 73,
						),
						array( 'id' => $item )
					),
					'Native cover tuple seed failed.'
				);
				$before = editorial_rehearsal_row( $items, $item );
			}
			$stage = 'temp/' . $visibility . '-' . $mode . '-' . ( $create ? 'create' : 'update' ) . '.png';
			$path  = $root . '/public/free-library/' . $stage;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Exact fresh synthetic fixture source.
			editorial_rehearsal_assert( 68 === file_put_contents( $path, $bytes, LOCK_EX ), 'Native staged source write failed.' );
			$files_before        = editorial_common_cover_files( $root );
			$db->target          = $item;
			$db->mode            = 'healthy' === $mode ? '' : $mode;
			$db->injected        = 0;
			$db->cover_written   = false;
			$db->cover_queries      = array();
			$db->cover_read_queries = array();
			$db->copy_path       = '';
			$db->copy_hash       = '';
			$db->cache_attempted = false;
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && false === $db->suppress_errors && 0 === editorial_common_cover_streams( $root ), 'Native cover session was not clean.' );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolated fault session exercises the real full-form writer.
			$GLOBALS['wpdb'] = $db;
			$payload         = array(
				'title'          => 'Synthetic staged cover ' . bin2hex( random_bytes( 4 ) ),
				'thumbnail_path' => $stage,
				'visibility'     => $visibility,
			);
			if ( ! $create ) {
				$payload['expected_revision'] = (int) $before['content_revision'];
			} else {
				$payload['type_slug'] = 'book';
			}
			$writer = new Free_Library_Item_Write_Service();
			$result = $create ? $writer->create_item( $payload ) : $writer->update_item( $item, $payload );
			$item   = $db->target;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent native session observes only committed state.
			$after = $observer->get_row( $observer->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item ), ARRAY_A );
			editorial_rehearsal_assert( '' === $observer->last_error && false === $db->suppress_errors && 0 === editorial_common_cover_streams( $root ), $label . ': diagnostic suppression or held handle leaked.' );
			$success   = in_array( $mode, array( 'healthy', 'zero_applied', 'queue_throw' ), true );
			$uncertain = in_array( $mode, array( 'diagnostic_rollback_false', 'commit_false_not_applied', 'commit_false_applied' ), true );
			$early     = in_array( $mode, array( 'start_diagnostic_applied', 'metadata_false_applied' ), true );
			if ( 'cache_throw' === $mode ) {
				editorial_rehearsal_assert( is_wp_error( $result ) && 'item_cache_invalidation_failed' === $result->get_error_code() && 500 === $result->get_error_data()['status'] && 'unverified' === $result->get_error_data()['cache_invalidation'] && false === Free_Library_Transaction_State::is_active( $db ) && is_array( $after ) && '' !== $after['thumbnail_path'] && $after['thumbnail_path'] === $after['og_image_path'] && ! file_exists( $path ), $label . ': required cache failure lost committed cover or finite outcome.' );
			} elseif ( $success ) {
				editorial_rehearsal_assert( $item > 0 && $item === $result && false === Free_Library_Transaction_State::is_active( $db ) && is_array( $after ), $label . ': matching cover tuple did not complete.' );
				editorial_rehearsal_assert( '' !== $after['thumbnail_path'] && $after['og_image_path'] === $after['thumbnail_path'], $label . ': committed cover tuple is not exact.' );
				editorial_rehearsal_assert( ! file_exists( $path ), $label . ': successful cover retained its public retry source.' );
			} else {
				$code = 'start_diagnostic_applied' === $mode ? 'library_cover_migration_transaction_failed' : ( 'metadata_false_applied' === $mode ? 'item_save_failed' : ( str_starts_with( $mode, 'commit_false' ) ? 'library_cover_migration_commit_failed' : 'library_cover_migration_update_failed' ) );
				editorial_rehearsal_assert( is_wp_error( $result ) && $code === $result->get_error_code() && 500 === $result->get_error_data()['status'], $label . ': failure was not finite.' );
				if ( 'commit_false_applied' === $mode ) {
					editorial_rehearsal_assert( is_array( $after ) && '' !== $after['thumbnail_path'], $label . ': applied ambiguous commit did not persist the tuple.' );
				} else {
					editorial_rehearsal_assert( $before === $after, $label . ': failure lost the committed preimage.' );
				}
				editorial_rehearsal_assert( ( 'diagnostic_rollback_false' === $mode ) === Free_Library_Transaction_State::is_active( $db ) && ( ! $uncertain || 'unverified' === $result->get_error_data()['transaction_outcome'] ), $label . ': closure uncertainty was lost.' );
				if ( 'public' === $visibility || $early ) {
					editorial_rehearsal_assert( file_exists( $path ), $label . ': early/public failure lost its retry.' );
				} else {
					editorial_rehearsal_assert( ! file_exists( $path ), $label . ': secured private retry remained public.' );
				}
			}
			if ( ! $early ) {
				editorial_rehearsal_assert(
					1 === count( $db->cover_queries )
					&& ( in_array( $mode, array( 'diagnostic_applied', 'diagnostic_rollback_false' ), true ) ? 0 : 1 ) === count( $db->cover_read_queries )
					&& ( ! $db->cover_read_queries || 'SELECT id, thumbnail_path, og_image_path, extra_data FROM ' . $items . ' WHERE id = ' . $item . ' FOR UPDATE' === $db->cover_read_queries[0] ),
					$label . ': native persistence and readback use the canonical path tuple.'
				);
			}
			if ( ! $create && is_array( $before ) && is_array( $after ) ) {
				editorial_rehearsal_assert(
					array_intersect_key( $after, array_fill_keys( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ), true ) ) === array_intersect_key( $before, array_fill_keys( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ), true ) ),
					$label . ': staged replacement changed stored legacy markers.'
				);
			}
			$files_after = editorial_common_cover_files( $root );
			$new_files   = array_diff_key( $files_after, $files_before );
			if ( $early ) {
				editorial_rehearsal_assert( ! $db->cover_written && '' === $db->copy_path, $label . ': early failure allocated a destination.' );
			} else {
				editorial_rehearsal_assert( $db->cover_written && $db->copy_hash === $hash, $label . ': actual allocation was not observed before persistence.' );
				$retain = $success || 'cache_throw' === $mode || $uncertain || in_array( $mode, array( 'copy_swapped', 'reference_read_false' ), true );
				if ( $retain ) {
					editorial_rehearsal_assert( is_file( $db->copy_path ), $label . ': an uncertain or committed copy was deleted.' );
				} else {
					editorial_rehearsal_assert( ! file_exists( $db->copy_path ), $label . ': unreferenced held failed copy was not compensated.' );
				}
				if ( 'copy_swapped' === $mode ) {
					editorial_rehearsal_assert( is_file( $db->copy_path . '.held' ) && 9 === filesize( $db->copy_path ), $label . ': held-file substitution was incorrectly compensated.' );
				}
				if ( ! $success && 'private' === $visibility && 'cache_throw' !== $mode ) {
					$retries = array_filter( $new_files, static fn( $value, $key ) => $value === $hash && str_starts_with( $key, 'protected/staged-covers/' ), ARRAY_FILTER_USE_BOTH );
					editorial_rehearsal_assert( 1 === count( $retries ), $label . ': protected retry was not retained.' );
				}
			}
			$expected_faults = 'healthy' === $mode ? 0 : ( in_array( $mode, array( 'diagnostic_rollback_false', 'reference_read_false' ), true ) ? 2 : 1 );
			editorial_rehearsal_assert( $expected_faults === $db->injected, $label . ': native fault injection count mismatch.' );
			if ( 'queue_throw' === $mode ) {
				editorial_rehearsal_assert( $db->cache_attempted, $label . ': optional queue failure skipped later cache invalidation.' );
			}
			$receipts[] = array(
				'visibility' => $visibility,
				'mode'       => $mode,
				'create'     => $create,
				'passed'     => true,
			);
			$db->mode   = '';
			if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixture owner closes its deliberately retained transaction.
				editorial_rehearsal_assert( 0 === $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Native cover fixture rollback failed.' );
			}
		}
		foreach ( array( false, true ) as $direct_child ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Seed only on the ordinary committed synthetic session.
			$GLOBALS['wpdb'] = $original;
			$item            = editorial_rehearsal_item( 'finalizer-delete-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			editorial_rehearsal_item_type( $item );
			$db->target          = $item;
			$db->mode            = 'delete_cache_throw';
			$db->injected        = 0;
			$db->cache_attempted = false;
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Actual native writer and fault hook on this isolated connection.
			$GLOBALS['wpdb'] = $db;
			$result          = ( new Free_Library_Item_Write_Service() )->delete_item( $item, $direct_child );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent observer proves actual committed absence after the callback throws.
			$after = $observer->get_row( $observer->prepare( 'SELECT id FROM %i WHERE id = %d', $items, $item ) );
			editorial_rehearsal_assert( is_wp_error( $result ) && 'item_cache_invalidation_failed' === $result->get_error_code() && 500 === $result->get_error_data()['status'] && true === $result->get_error_data()['catalogue_deleted'] && $item === $result->get_error_data()['item_id'] && 'unverified' === $result->get_error_data()['cache_invalidation'] && 1 === $db->injected && false === Free_Library_Transaction_State::is_active( $db ) && null === $after && '' === $observer->last_error && 0 === editorial_common_cover_streams( $root ), 'Native root/direct-child cache failure lost committed deletion or finite outcome.' );
			$receipts[] = array(
				'operation'    => 'delete',
				'mode'         => 'cache_throw',
				'direct_child' => $direct_child,
				'passed'       => true,
			);
		}
	} finally {
		remove_filter( 'pre_update_option_free_library_cover_derivative_queue', $queue_fault, 100 );
		remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_fault, 100 );
		$db->mode = '';
		if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fixture-owned isolated session only.
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		}
		$db->close();
		$observer->close();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original WordPress session on every path.
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous );
		remove_filter( 'upload_dir', $upload_filter, 100 );
		remove_filter( 'free_library_private_media_root', $private_filter, 100 );
		editorial_common_cover_cleanup( $root );
	}
	return array(
		'cases'                           => count( $receipts ),
		'matrix'                          => $receipts,
		'real_wpdb'                       => true,
		'provider_io'                     => false,
		'source_mount_web_uid_claim'      => false,
		'completion_type_chain'           => true,
		'staged_lifecycle_closed_locally' => true,
		'held_copy_compensation_proved'   => true,
		'postcommit_finalizer_faults'     => true,
		'whole_form_atomic'               => false,
		'media_finalizers'                => editorial_rehearsal_media_finalizers( $users ),
	);
}
