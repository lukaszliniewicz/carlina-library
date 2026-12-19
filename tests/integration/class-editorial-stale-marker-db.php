<?php
/**
 * Native required stale-marker writes and caller transaction ownership.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This opt-in native fixture keeps its one observer and protocol together.
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- The disposable wpdb fault observer is always restored in finally.

/** Observe only the selected localization write and transaction controls. */
final class Editorial_Stale_Marker_DB extends wpdb {

	/**
	 * Selected finite fault, or empty for native behavior.
	 *
	 * @var string
	 */
	public string $fault = '';
	/**
	 * Refuse the owned rollback before sending it to the server.
	 *
	 * @var bool
	 */
	public bool $throw_rollback = false;
	/**
	 * Selected update attempts.
	 *
	 * @var int
	 */
	public int $stale_updates = 0;
	/**
	 * Final metadata reads after the selected update.
	 *
	 * @var int
	 */
	public int $tail_reads = 0;
	/**
	 * Transaction controls attempted by the product.
	 *
	 * @var string[]
	 */
	public array $controls = array();

	/**
	 * Execute native statements except for a selected bounded failure.
	 *
	 * @param string $query Native statement.
	 * @return int|bool|string Native result or deliberately malformed fixture result.
	 * @throws RuntimeException For the admitted write or rollback fault.
	 */
	public function query( $query ) {
		$sql = trim( (string) $query );
		if ( preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)\b/', $sql ) ) {
			$this->controls[] = $sql;
			if ( $this->throw_rollback && str_starts_with( $sql, 'ROLLBACK' ) ) {
				throw new RuntimeException( 'Synthetic owned rollback failure.' );
			}
		}
		if ( $this->stale_updates > 0 && str_starts_with( $sql, 'SELECT title, item_author' ) ) {
			++$this->tail_reads;
		}
		if ( str_starts_with( $sql, 'UPDATE ' ) && str_contains( $sql, 'free_library_item_localizations' ) ) {
			++$this->stale_updates;
			if ( 'false' === $this->fault ) {
				$this->last_error = '';
				return false;
			}
			if ( 'throw' === $this->fault ) {
				throw new RuntimeException( 'Synthetic localization update failure.' );
			}
			$result = parent::query( $query );
			if ( 'diagnostic' === $this->fault ) {
				$this->last_error = 'Synthetic diagnostic after a real localization write.';
			} elseif ( 'malformed' === $this->fault ) {
				return '1';
			}
			return $result;
		}
		return parent::query( $query );
	}
}

/**
 * Prove required-write refusal and the three actual caller outcomes.
 *
 * @param array $users Disposable WordPress principals.
 * @return array Finite measurements; no user data or provider state.
 */
function editorial_rehearsal_stale_marker_writes( array $users ): array {
	global $wpdb;
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$items         = editorial_rehearsal_table( 'items' );
	$localizations = editorial_rehearsal_table( 'item_localizations' );
	$upload_root   = sys_get_temp_dir() . '/fl-stale-marker-' . bin2hex( random_bytes( 8 ) );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only this random disposable fixture root.
	editorial_rehearsal_assert( mkdir( $upload_root, 0700 ), 'Stale-marker upload root could not be created.' );
	$upload_filter = static function ( array $uploads ) use ( $upload_root ): array {
		$uploads['basedir'] = $upload_root;
		$uploads['path']    = $upload_root;
		$uploads['baseurl'] = 'https://editorial-command-rehearsal.invalid/stale-marker';
		$uploads['url']     = $uploads['baseurl'];
		$uploads['subdir']  = '';
		$uploads['error']   = false;
		return $uploads;
	};
	$read_row      = static function ( string $table, int $id ) use ( $original ): array {
		$row = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $row ) && '' === $original->last_error, 'Independent stale-marker row read failed.' );
		return $row;
	};
	$cases         = 0;
	add_filter( 'upload_dir', $upload_filter, 100 );
	try {
		wp_set_current_user( $users['admin'] );
		$writer   = new Free_Library_Item_Write_Service();
		$command  = new Free_Library_Item_Command_Service();
		$protocol = array();
		foreach ( array( 'ordinary', 'borrowed', 'editorial' ) as $route ) {
			foreach ( array( 'healthy', 'zero', 'false', 'throw', 'diagnostic', 'malformed' ) as $mode ) {
				$protocol[] = array( $route, $mode, false );
			}
		}
		foreach ( array( 'false', 'throw', 'diagnostic' ) as $mode ) {
			$protocol[] = array( 'staged', $mode, false );
		}
		$protocol[] = array( 'staged', 'false', true );
		foreach ( $protocol as list( $route, $mode, $rollback_fault ) ) {
			$GLOBALS['wpdb']  = $original;
			$item_id          = editorial_rehearsal_item( 'stale-marker-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
			$loc_id           = 'zero' === $mode ? 0 : editorial_rehearsal_seed_localization( $item_id );
			$before           = $read_row( $items, $item_id );
			$loc_before       = $loc_id > 0 ? $read_row( $localizations, $loc_id ) : null;
			$relations_before = editorial_rehearsal_relations( $item_id );
			$db               = new Editorial_Stale_Marker_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$db->set_prefix( $original->prefix );
			$db->fault          = in_array( $mode, array( 'healthy', 'zero' ), true ) ? '' : $mode;
			$db->throw_rollback = $rollback_fault;
			$payload            = array(
				'expected_revision' => 1,
				'title'             => 'Stale marker changed title',
			);
			$staged_file        = '';
			if ( 'staged' === $route ) {
				$directory = $upload_root . '/free-library/temp';
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only the staged child of the owned fixture root.
				editorial_rehearsal_assert( is_dir( $directory ) || mkdir( $directory, 0700, true ), 'Staged stale-marker directory could not be created.' );
				$payload['thumbnail_path'] = 'temp/stale-' . bin2hex( random_bytes( 6 ) ) . '.png';
				$staged_file               = $upload_root . '/free-library/' . $payload['thumbnail_path'];
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Fixed 68-byte backend PNG; no rendered-image claim.
				$bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=', true );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write fixed synthetic bytes only inside the owned fixture root.
				editorial_rehearsal_assert( is_string( $bytes ) && strlen( $bytes ) === file_put_contents( $staged_file, $bytes ), 'Staged stale-marker bytes could not be written.' );
			}
			try {
				if ( 'staged' === $route && 'false' === $mode && ! $rollback_fault ) {
					editorial_rehearsal_assert( false !== $db->query( 'SET SESSION completion_type = CHAIN' ) && '' === $db->last_error, 'Staged chain-mode fixture could not be prepared.' );
				}
				if ( 'borrowed' === $route ) {
					editorial_rehearsal_assert( false !== $db->query( 'START TRANSACTION' ) && '' === $db->last_error, 'Borrowed stale-marker transaction could not start.' );
					$db->controls = array();
				}
				$GLOBALS['wpdb'] = $db;
				$result          = 'editorial' === $route
					? $command->patch_item( $item_id, $payload, $users['admin'] )
					: $writer->update_item( $item_id, $payload );
				$label           = $route . '/' . $mode . ( $rollback_fault ? '/rollback' : '' );
				editorial_rehearsal_assert( 1 === $db->stale_updates, $label . ' missed or repeated the selected write.' );
				$failed = ! in_array( $mode, array( 'healthy', 'zero' ), true );
				if ( $failed ) {
					editorial_rehearsal_assert(
						array(
							'error_code' => 'localization_stale_write_failed',
							'status'     => 500,
						) === editorial_rehearsal_error( $result ),
						$label . ' did not propagate the bounded required-write failure (' . wp_json_encode( editorial_rehearsal_error( $result ) ) . ').'
					);
					editorial_rehearsal_assert( 0 === $db->tail_reads, $label . ' continued into final metadata after required failure.' );
				} else {
					editorial_rehearsal_assert( ! is_wp_error( $result ) && ( 'editorial' === $route ? is_array( $result ) : $item_id === $result ), $label . ' rejected a healthy native result.' );
				}
				$active = Free_Library_Transaction_State::is_active( $db );
				editorial_rehearsal_assert( ( 'borrowed' === $route || $rollback_fault ) === $active, $label . ' violated transaction ownership.' );
				$observer_item = $read_row( $items, $item_id );
				$observer_loc  = $loc_id > 0 ? $read_row( $localizations, $loc_id ) : null;
				if ( 'borrowed' === $route || 'staged' === $route || ( 'editorial' === $route && $failed ) ) {
					editorial_rehearsal_assert( $before === $observer_item && $loc_before === $observer_loc, $label . ' leaked uncommitted or rolled-back changes.' );
				} else {
					editorial_rehearsal_assert( 'Stale marker changed title' === $observer_item['title'] && 2 === (int) $observer_item['content_revision'], $label . ' lost the established earlier metadata write.' );
					if ( $loc_id > 0 ) {
						$expected_stale = ! $failed || in_array( $mode, array( 'diagnostic', 'malformed' ), true ) ? 1 : 0;
						editorial_rehearsal_assert( (int) $observer_loc['is_stale'] === $expected_stale, $label . ' hid the actual native localization outcome.' );
					}
				}
				if ( in_array( $route, array( 'ordinary', 'borrowed' ), true ) ) {
					editorial_rehearsal_assert( array() === $db->controls, $label . ' acquired caller transaction control.' );
				}
				if ( 'borrowed' === $route ) {
					$actor_item = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
					editorial_rehearsal_assert( is_array( $actor_item ) && 'Stale marker changed title' === $actor_item['title'], $label . ' rolled back its caller.' );
				}
				$GLOBALS['wpdb'] = $original;
				if ( $failed ) {
					editorial_rehearsal_assert( editorial_rehearsal_relations( $item_id ) === $relations_before, $label . ' changed relationships after required failure.' );
				}
				if ( '' !== $staged_file ) {
					editorial_rehearsal_assert( is_file( $staged_file ) && hash( 'sha256', $bytes ) === hash_file( 'sha256', $staged_file ), $label . ' consumed staged bytes before required-write proof.' );
				}
				++$cases;
			} finally {
				$db->throw_rollback = false;
				if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
					editorial_rehearsal_assert( false !== $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Owned fixture transaction cleanup failed.' );
				}
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
			editorial_rehearsal_assert( 'borrowed' !== $route || ( $read_row( $items, $item_id ) === $before && ( $loc_id > 0 ? $read_row( $localizations, $loc_id ) : null ) === $loc_before ), 'Borrowed caller rollback did not restore its exact preimage.' );
		}
		$db = new Editorial_Stale_Marker_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$db->set_prefix( $original->prefix );
		$db->fault = 'throw';
		try {
			$GLOBALS['wpdb'] = $db;
			$result          = ( new Free_Library_Localization_Service() )->mark_item_localizations_stale( 0, 'same', 'same' );
			editorial_rehearsal_assert( 0 === $result && 0 === $db->stale_updates && array() === $db->controls, 'Equal source hashes performed a write or transaction.' );
			++$cases;
		} finally {
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}
		editorial_rehearsal_assert( 23 === $cases, 'Stale-marker native protocol count changed.' );
	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
		remove_filter( 'upload_dir', $upload_filter, 100 );
		$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $upload_root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		$count   = 0;
		foreach ( $entries as $entry ) {
			editorial_rehearsal_assert( ++$count <= 128 && ! $entry->isLink(), 'Stale-marker cleanup exceeded its owned finite tree.' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only bounded non-symlink entries of this disposable fixture tree.
			editorial_rehearsal_assert( $entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() ), 'Stale-marker fixture cleanup failed.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only the now-empty owned fixture root.
		editorial_rehearsal_assert( rmdir( $upload_root ), 'Stale-marker upload root cleanup failed.' );
	}
	return array(
		'cases'                              => $cases,
		'real_wpdb'                          => true,
		'owned_rollback'                     => true,
		'borrowed_preserved'                 => true,
		'ordinary_earlier_metadata_retained' => true,
		'whole_form_atomic'                  => false,
		'provider_io'                        => false,
	);
}
