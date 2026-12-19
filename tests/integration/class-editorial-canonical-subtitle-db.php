<?php
/**
 * Native canonical subtitle completion with independent persisted-state proof.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This finite native fixture keeps its selected observer and protocol together.
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- The disposable database observer is restored on every exit.

/** Fault only selected canonical statements and owned REST controls. */
final class Editorial_Canonical_Subtitle_DB extends wpdb {
	/**
	 * Selected fault mode.
	 *
	 * @var string
	 */
	public string $fault = '';
	/**
	 * Canonical version table.
	 *
	 * @var string
	 */
	public string $versions_table = '';
	/**
	 * Canonical item table.
	 *
	 * @var string
	 */
	public string $items_table = '';
	/**
	 * Selected item identity.
	 *
	 * @var int
	 */
	public int $item_id = 0;
	/**
	 * Selected keeper identity.
	 *
	 * @var int
	 */
	public int $keeper_id = 0;
	/**
	 * Scoped retirement statements.
	 *
	 * @var int
	 */
	public int $retirements = 0;
	/**
	 * Selected keeper label updates.
	 *
	 * @var int
	 */
	public int $version_updates = 0;
	/**
	 * Selected item revision updates.
	 *
	 * @var int
	 */
	public int $revision_updates = 0;
	/**
	 * Scoped keeper proofs.
	 *
	 * @var int
	 */
	public int $keeper_reads = 0;
	/**
	 * Selected fault sites reached.
	 *
	 * @var int
	 */
	public int $fault_sites = 0;
	/**
	 * Native affected rows before an injected retirement diagnostic.
	 *
	 * @var int|null
	 */
	public ?int $native_retirement = null;
	/**
	 * Only START, COMMIT and ROLLBACK; savepoint probes are allowed.
	 *
	 * @var string[]
	 */
	public array $controls = array();

	/**
	 * Execute native SQL except the selected finite fault.
	 *
	 * @param string $query Native SQL.
	 * @return int|bool Native result or the admitted false/zero fault.
	 */
	public function query( $query ) {
		$sql = trim( (string) $query );
		if ( preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)\b/', $sql ) ) {
			$this->controls[] = $sql;
		}
		$is_version = str_contains( $sql, $this->versions_table ) && '' !== $this->versions_table;
		$is_retire  = $is_version && str_starts_with( $sql, 'UPDATE ' )
			&& str_contains( $sql, "SET readiness_status = 'quarantined', is_primary = 0" )
			&& str_contains( $sql, 'WHERE item_id = ' . $this->item_id . ' AND' )
			&& str_contains( $sql, 'id <> ' . $this->keeper_id );
		$is_label   = $is_version && str_starts_with( $sql, 'UPDATE ' ) && str_contains( $sql, '`variant_label`' )
			&& preg_match( '/WHERE\s+`?id`?\s*=\s*\'?' . $this->keeper_id . '\'?\s+AND\s+`?item_id`?\s*=\s*\'?' . $this->item_id . '\'?\s*$/', $sql );
		if ( $is_retire ) {
			++$this->retirements;
		}
		if ( $is_label ) {
			++$this->version_updates;
		}
		if ( $is_version && str_starts_with( $sql, 'SELECT id FROM ' ) && str_contains( $sql, 'WHERE id = ' . $this->keeper_id . ' AND item_id = ' . $this->item_id ) ) {
			++$this->keeper_reads;
		}
		if ( '' !== $this->items_table && str_contains( $sql, $this->items_table ) && str_starts_with( $sql, 'UPDATE ' ) && str_contains( $sql, 'SET content_revision = content_revision + 1' ) && str_contains( $sql, 'WHERE id = ' . $this->item_id . ' AND' ) ) {
			++$this->revision_updates;
		}
		$selected = ( $is_retire && in_array( $this->fault, array( 'retirement-false', 'retirement-diagnostic', 'retirement-zero' ), true ) )
			|| ( $is_label && 'version-zero' === $this->fault )
			|| ( 'START TRANSACTION' === $sql && 'start-diagnostic' === $this->fault )
			|| ( str_starts_with( $sql, 'COMMIT' ) && 'commit-applied-false' === $this->fault );
		if ( ! $selected ) {
			return parent::query( $query );
		}
		++$this->fault_sites;
		if ( 'retirement-false' === $this->fault ) {
			$this->last_error = '';
			return false;
		}
		if ( in_array( $this->fault, array( 'retirement-zero', 'version-zero' ), true ) ) {
			$this->last_error = '';
			return 0;
		}
		$result = parent::query( $query );
		if ( 'commit-applied-false' === $this->fault ) {
			editorial_rehearsal_assert( 0 === $result, 'Selected native commit did not complete before the false result.' );
			return false;
		}
		if ( 'retirement-diagnostic' === $this->fault ) {
			editorial_rehearsal_assert( 1 === $result, 'Selected native retirement did not apply before its diagnostic.' );
			$this->native_retirement = $result;
		}
		$this->last_error = 'Synthetic diagnostic after the selected native statement.';
		return $result;
	}
}

/**
 * Exercise actual canonical helper and REST saves using real WordPress authority.
 *
 * @param array $users Disposable principals from the parent harness.
 * @return array Finite measurements, without a deployment or provider claim.
 */
function editorial_rehearsal_canonical_subtitles( array $users ): array {
	global $wpdb;
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$items         = editorial_rehearsal_table( 'items' );
	$versions      = editorial_rehearsal_table( 'item_versions' );
	$option_state  = array();
	foreach ( array( 'free_library_variant_player_enabled', 'free_library_public_cache_version' ) as $name ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Snapshot the exact disposable option presence before temporary fixture writes.
		$stored = $original->get_row( $original->prepare( 'SELECT option_name, autoload FROM %i WHERE option_name = %s', $original->options, $name ), ARRAY_A );
		editorial_rehearsal_assert( '' === $original->last_error, 'Canonical fixture option snapshot failed.' );
		$option_state[ $name ] = array(
			'exists'   => is_array( $stored ) && $name === $stored['option_name'],
			'value'    => get_option( $name, false ),
			'autoload' => is_array( $stored ) ? $stored['autoload'] : null,
		);
	}
	$cache_group   = free_library_public_cache_group();
	$cache_found   = false;
	$previous_last = wp_cache_get( 'last_changed', $cache_group, false, $cache_found );
	$read_rows     = static function ( wpdb $connection, int $item_id ) use ( $versions ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independently observe current native rows; cached data is not persistence proof.
		$rows = $connection->get_results( $connection->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id ASC', $versions, $item_id ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $rows ) && '' === $connection->last_error, 'Canonical independent version observation failed.' );
		return array_column( $rows, null, 'id' );
	};
	$read_item     = static function ( int $item_id ) use ( $original, $items ): array {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The original independent connection proves committed revision state.
		$row = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $row ) && '' === $original->last_error, 'Canonical independent item observation failed.' );
		return $row;
	};
	$read_cache    = static function () use ( $original ): string {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independently prove the persisted success cache token rather than an object-cache echo.
		$value = $original->get_var( $original->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $original->options, 'free_library_public_cache_version' ) );
		editorial_rehearsal_assert( is_string( $value ) && '' === $original->last_error, 'Canonical independent cache observation failed.' );
		return $value;
	};
	$seed          = static function ( int $item_id, array $extra = array() ) use ( $original, $versions, $users ): int {
		$data = array_merge(
			array(
				'item_id'             => $item_id,
				'author_id'           => $users['admin'],
				'file_type'           => 'text/vtt',
				'source_type'         => 'local_file',
				'source_value'        => 'protected-local://canonical-native-fixture.vtt',
				'is_encrypted'        => 0,
				'original_filename'   => 'native.vtt',
				'language_code'       => 'en',
				'variant_label'       => '',
				'version_role'        => 'subtitle',
				'is_primary'          => 1,
				'timeline_group'      => 'original',
				'source_version_id'   => null,
				'source_metadata'     => '{}',
				'readiness_status'    => 'ready',
				'playback_compatible' => 1,
				'provider_managed'    => 0,
				'source_hash'         => hash( 'sha256', 'synthetic canonical VTT fixture marker' ),
				'date_created'        => '2026-10-05 12:00:00',
			),
			$extra
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Seed only a disposable canonical row; fixture media bytes never exist or get fetched.
		editorial_rehearsal_assert( 1 === $original->insert( $versions, $data ), 'Canonical native subtitle seed failed.' );
		return (int) $original->insert_id;
	};
	$protocol      = array(
		array( 'helper', 'healthy' ),
		array( 'helper', 'zero-repeat' ),
		array( 'helper', 'keeper-missing' ),
		array( 'helper', 'retirement-false' ),
		array( 'helper', 'retirement-diagnostic' ),
		array( 'helper', 'retirement-zero' ),
		array( 'rest', 'healthy' ),
		array( 'rest', 'borrowed' ),
		array( 'rest', 'retirement-diagnostic' ),
		array( 'rest', 'version-zero' ),
		array( 'rest', 'commit-applied-false' ),
		array( 'rest', 'start-diagnostic' ),
	);
	$cases         = 0;
	try {
		update_option( 'free_library_variant_player_enabled', true );
		wp_set_current_user( $users['admin'] );
		$service    = new Free_Library_Media_Service( false );
		$controller = new Free_Library_REST_Localizations_Controller();
		foreach ( $protocol as list( $route, $mode ) ) {
			$GLOBALS['wpdb'] = $original;
			$item_id         = editorial_rehearsal_item( 'canonical-native-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
			editorial_rehearsal_item_type( $item_id );
			$keeper     = $seed( $item_id );
			$competitor = $seed( $item_id );
			$other_ids  = array(
				$seed( $item_id, array( 'language_code' => 'de' ) ),
				$seed( $item_id, array( 'timeline_group' => 'other' ) ),
				$seed( $item_id, array( 'readiness_status' => 'processing' ) ),
			);
			if ( 'keeper-missing' === $mode ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Remove only the disposable keeper to prove absence before retirement.
				editorial_rehearsal_assert( 1 === $original->delete( $versions, array( 'id' => $keeper ) ), 'Canonical missing-keeper seed failed.' );
			}
			$before_rows = $read_rows( $original, $item_id );
			$before_item = $read_item( $item_id );
			$cache_token = 'canonical-native-preimage-' . bin2hex( random_bytes( 6 ) );
			update_option( 'free_library_public_cache_version', $cache_token, false );
			$db = new Editorial_Canonical_Subtitle_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$db->set_prefix( $original->prefix );
			$db->versions_table = $versions;
			$db->items_table    = $items;
			$db->item_id        = $item_id;
			$db->keeper_id      = $keeper;
			$db->fault          = $mode;
			$prior_suppression  = in_array( $mode, array( 'borrowed', 'retirement-diagnostic' ), true );
			$db->suppress_errors( $prior_suppression );
			try {
				if ( 'helper' === $route || 'borrowed' === $mode ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The fixture caller owns this transaction; helper controls must remain unchanged.
					editorial_rehearsal_assert( 0 === $db->query( 'START TRANSACTION' ), 'Canonical fixture caller transaction failed.' );
					editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $db ), 'Canonical caller transaction was not active.' );
				}
				$controls_before = $db->controls;
				$GLOBALS['wpdb'] = $db;
				ob_start();
				try {
					if ( 'helper' === $route ) {
						$result = $service->enforce_canonical_subtitle( $item_id, 'en', 'original', $keeper );
						if ( 'zero-repeat' === $mode ) {
							editorial_rehearsal_assert( 1 === $result, 'Canonical repeat precondition did not retire its native competitor.' );
							$result = $service->enforce_canonical_subtitle( $item_id, 'en', 'original', $keeper );
						}
					} else {
						$request = new WP_REST_Request( 'POST', '/free-library/v1/items/' . $item_id . '/media-variants/' . $keeper );
						$request->set_param( 'id', $item_id );
						$request->set_param( 'version_id', $keeper );
						$request->set_param( 'expected_revision', 1 );
						$request->set_param( 'variant_label', 'Native canonical label' );
						editorial_rehearsal_assert( true === $controller->write_media_variant_permissions_check( $request ), 'Real WordPress canonical edit permission was unavailable.' );
						$result = $controller->update_media_variant( $request );
					}
				} finally {
					$printed = ob_get_clean();
				}
				$label = $route . '/' . $mode;
				editorial_rehearsal_assert( '' === $printed && $prior_suppression === $db->suppress_errors, $label . ' emitted diagnostics or changed suppression.' );
				$after_rows = $read_rows( $original, $item_id );
				$after_item = $read_item( $item_id );
				if ( 'helper' === $route ) {
					editorial_rehearsal_assert( $controls_before === $db->controls && true === Free_Library_Transaction_State::is_active( $db ), $label . ' took caller transaction ownership.' );
					editorial_rehearsal_assert( $before_rows === $after_rows && $before_item === $after_item, $label . ' prematurely committed caller changes.' );
					if ( in_array( $mode, array( 'healthy', 'zero-repeat' ), true ) ) {
						editorial_rehearsal_assert( ( 'healthy' === $mode ? 1 : 0 ) === $result, $label . ' returned the wrong native retirement count.' );
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the fixture caller commits the helper proof.
						editorial_rehearsal_assert( 0 === $db->query( 'COMMIT AND NO CHAIN NO RELEASE' ), 'Canonical fixture caller commit failed.' );
						$after_rows = $read_rows( $original, $item_id );
						editorial_rehearsal_assert( $before_rows[ $keeper ] === $after_rows[ $keeper ] && 'quarantined' === $after_rows[ $competitor ]['readiness_status'] && '0' === $after_rows[ $competitor ]['is_primary'], $label . ' lost its canonical persisted tuple.' );
					} else {
						editorial_rehearsal_assert(
							array(
								'error_code' => 'media_version_save_failed',
								'status'     => 500,
							) === editorial_rehearsal_error( $result ),
							$label . ' did not report finite helper failure.'
						);
						$pending = $read_rows( $db, $item_id );
						editorial_rehearsal_assert( ( 'retirement-diagnostic' === $mode ? 'quarantined' : 'ready' ) === $pending[ $competitor ]['readiness_status'], $label . ' did not reach its exact native effect.' );
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the fixture caller aborts the helper transaction.
						editorial_rehearsal_assert( 0 === $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Canonical fixture caller rollback failed.' );
						editorial_rehearsal_assert( $before_rows === $read_rows( $original, $item_id ), $label . ' was not restored by the caller rollback.' );
					}
					$expected_retirements = 'keeper-missing' === $mode ? 0 : 1;
					editorial_rehearsal_assert( $expected_retirements === $db->retirements && ( 'zero-repeat' === $mode ? 2 : 1 ) === $db->keeper_reads, $label . ' skipped or repeated the selected helper boundary.' );
				} elseif ( 'healthy' === $mode || 'commit-applied-false' === $mode ) {
					editorial_rehearsal_assert( 'Native canonical label' === $after_rows[ $keeper ]['variant_label'] && '2' === $after_item['content_revision'] && 'quarantined' === $after_rows[ $competitor ]['readiness_status'] && '0' === $after_rows[ $competitor ]['is_primary'], $label . ' lost independently committed canonical state.' );
					editorial_rehearsal_assert( 1 === $db->version_updates && 1 === $db->revision_updates && 1 === $db->retirements && 1 === $db->keeper_reads, $label . ' did not use the selected required boundaries.' );
					if ( 'healthy' === $mode ) {
						editorial_rehearsal_assert( $result instanceof WP_REST_Response && 200 === $result->get_status() && 2 === $result->get_data()['content_revision'] && $item_id === $result->get_data()['item_id'], 'Canonical REST success response did not prove the new revision.' );
						editorial_rehearsal_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls && get_option( 'free_library_public_cache_version' ) !== $cache_token && $read_cache() !== $cache_token, 'Canonical REST success did not commit and invalidate cache.' );
					} else {
						editorial_rehearsal_assert(
							array(
								'error_code' => 'media_variant_save_failed',
								'status'     => 500,
							) === editorial_rehearsal_error( $result ),
							'Applied commit ambiguity was counted as completion.'
						);
						editorial_rehearsal_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->controls, 'Applied commit ambiguity lost its owned error controls.' );
					}
				} else {
					editorial_rehearsal_assert(
						array(
							'error_code' => 'media_variant_save_failed',
							'status'     => 500,
						) === editorial_rehearsal_error( $result ),
						$label . ' did not report finite REST failure.'
					);
					editorial_rehearsal_assert( $before_rows === $after_rows && $before_item === $after_item, $label . ' changed independently observed rows or revision.' );
					if ( 'borrowed' === $mode ) {
						editorial_rehearsal_assert( $controls_before === $db->controls && true === Free_Library_Transaction_State::is_active( $db ) && 0 === $db->version_updates, 'REST borrowed refusal took ownership or changed a label.' );
					} else {
						editorial_rehearsal_assert( array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->controls && false === Free_Library_Transaction_State::is_active( $db ), $label . ' did not abort its owned transaction.' );
						if ( 'retirement-diagnostic' === $mode ) {
							editorial_rehearsal_assert( 1 === $db->native_retirement && 1 === $db->revision_updates && 1 === $db->version_updates, 'REST diagnostic did not apply the selected native changes before rollback.' );
						} elseif ( 'version-zero' === $mode ) {
							editorial_rehearsal_assert( 1 === $db->version_updates && 0 === $db->revision_updates && 0 === $db->retirements, 'Exact version readback did not stop a false unchanged-row claim before later writes.' );
						} else {
							editorial_rehearsal_assert( 0 === $db->version_updates && 0 === $db->revision_updates && 0 === $db->retirements, 'START diagnostic reached row effects.' );
						}
					}
				}
				foreach ( $other_ids as $other_id ) {
					editorial_rehearsal_assert( $before_rows[ $other_id ] === $after_rows[ $other_id ], $label . ' changed another language/timeline or processing subtitle.' );
				}
				$expected_faults = in_array( $mode, array( 'healthy', 'zero-repeat', 'keeper-missing', 'borrowed' ), true ) ? 0 : 1;
				editorial_rehearsal_assert( $expected_faults === $db->fault_sites, $label . ' failed to exercise exactly its selected fault.' );
				if ( 'healthy' !== $mode || 'helper' === $route ) {
					editorial_rehearsal_assert( get_option( 'free_library_public_cache_version' ) === $cache_token && $read_cache() === $cache_token, $label . ' incorrectly published a success cache bump.' );
				}
				++$cases;
			} finally {
				$db->fault = '';
				if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Abort only remaining disposable caller work before closing its observer.
					$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				}
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}
	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
		foreach ( $option_state as $name => $state ) {
			if ( $state['exists'] ) {
				update_option( $name, $state['value'] );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Restore the exact preexisting option autoload metadata changed by the real cache bump.
				$restored = $original->update( $original->options, array( 'autoload' => $state['autoload'] ), array( 'option_name' => $name ) );
				editorial_rehearsal_assert( ( 0 === $restored || 1 === $restored ) && '' === $original->last_error, 'Canonical option metadata restore failed.' );
				wp_cache_delete( $name, 'options' );
				wp_cache_delete( 'alloptions', 'options' );
			} else {
				delete_option( $name );
			}
		}
		if ( $cache_found ) {
			wp_cache_set( 'last_changed', $previous_last, $cache_group );
		} else {
			wp_cache_delete( 'last_changed', $cache_group );
		}
	}
	return array(
		'cases'                     => $cases,
		'real_wpdb'                 => true,
		'real_wordpress_authority'  => true,
		'helper_controls'           => false,
		'borrowed_preserved'        => true,
		'commit_ambiguity_observed' => true,
		'fixture_media_access'      => false,
		'provider_io'               => false,
		'constructor_setup'         => 'ordinary disposable storage initialization retained',
	);
}
