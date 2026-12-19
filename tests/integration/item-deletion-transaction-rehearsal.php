<?php
/**
 * Native transaction-ownership evidence, using synthetic neutral Library data.
 *
 * @package FreeLibraryTests
 */

/**
 * Test real root/child/media ownership and the actual full-form child caller.
 *
 * @param array $users Disposable WordPress principals.
 * @param bool  $cover_only Run only the attachment-copy boundary.
 * @return array Finite measurements, without catalogue content or credentials.
 */
function editorial_rehearsal_item_deletion_transactions( array $users, bool $cover_only = false ): array {
	global $wpdb;
	// WordPress is loaded by bootstrap before this function runs.
	/** Observe native statements; inject only explicitly selected control failures. */
	final class Editorial_Item_Deletion_Transaction_DB extends wpdb {

		/**

		 * Transaction controls attempted by the service.
		 *
		 * @var string[]
		 */
		public array $controls = array();
		/**
		 * Fail the passive transaction probe.
		 *
		 * @var bool
		 */
		public bool $unknown_transaction = false;
		/**
		 * Refuse START TRANSACTION without sending it to the server.
		 *
		 * @var bool
		 */
		public bool $fail_start = false;
		/**
		 * Refuse COMMIT without sending it to the server.
		 *
		 * @var bool
		 */
		public bool $fail_commit = false;
		/**
		 * Apply COMMIT natively but report an unacknowledged control result.
		 *
		 * @var bool
		 */
		public bool $commit_false_applied = false;
		/**
		 * Exact disposable versions table.
		 *
		 * @var string
		 */
		public string $versions_table = '';
		/**
		 * Native transaction state at media enumeration.
		 *
		 * @var bool[]
		 */
		public array $enumeration_active = array();
		/**
		 * Exact media enumeration statements.
		 *
		 * @var string[]
		 */
		public array $enumeration_sql = array();
		/**
		 * One bounded independent change before a native read.
		 *
		 * @var callable|null
		 */
		public $before_read = null;
		/**
		 * Internal observation guard.
		 *
		 * @var bool
		 */
		private bool $observing = false;

		/**
		 * Preserve the native result except for the admitted control failure.
		 *
		 * @param string $query SQL statement.
		 * @return int|bool Native result.
		 */
		public function query( $query ) {
			$sql = trim( (string) $query );
			if ( preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)\b/', $sql ) ) {
				$this->controls[] = $sql;
			}
			if ( $this->unknown_transaction && str_starts_with( $sql, 'SAVEPOINT free_library_command_guard_' ) ) {
				$this->last_error = 'Synthetic transaction probe failure.';
				return false;
			}
			if ( $this->fail_start && str_starts_with( $sql, 'START TRANSACTION' ) ) {
				return false;
			}
			if ( $this->fail_commit && str_starts_with( $sql, 'COMMIT' ) ) {
				return false;
			}
			if ( $this->commit_false_applied && str_starts_with( $sql, 'COMMIT' ) ) {
				parent::query( $query );
				return false;
			}
			if ( ! $this->observing && is_callable( $this->before_read ) && str_starts_with( $sql, 'SELECT ' ) ) {
				$this->observing = true;
				try {
					( $this->before_read )( $this, $sql );
				} finally {
					$this->observing = false;
				}
			}
			if ( ! $this->observing && '' !== $this->versions_table && str_contains( $sql, $this->versions_table ) && preg_match( '/^SELECT id FROM .* WHERE item_id = [0-9]+(?: ORDER BY id ASC FOR UPDATE)?$/', $sql ) ) {
				$this->observing = true;
				try {
					$this->enumeration_active[] = true === Free_Library_Transaction_State::is_active( $this );
					$this->enumeration_sql[]    = $sql;
				} finally {
					$this->observing = false;
				}
			}
			return parent::query( $query );
		}
	}

	$original                   = $wpdb;
	$previous_user              = get_current_user_id();
	$items                      = editorial_rehearsal_table( 'items' );
	$versions                   = editorial_rehearsal_table( 'item_versions' );
	$cases                      = 0;
	$translations               = $original->prefix . 'free_library_item_translations';
	$created_translations_table = false;
	$owned_legacy_rows          = array();

	$cover_cancellation_transactions = array();

	$connect       = static function () use ( $original, $versions ): Editorial_Item_Deletion_Transaction_DB {
		$db = new Editorial_Item_Deletion_Transaction_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$db->set_prefix( $original->prefix );
		$db->suppress_errors( true );
		$db->versions_table = $versions;
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Deletion fixture connection is not idle.' );
		return $db;
	};
	$seed          = static function ( bool $media = false ) use ( $original, $items, $versions, $users ): array {
		$id = editorial_rehearsal_item( 'delete-transaction-' . bin2hex( random_bytes( 6 ) ), $users['admin'], 'publish', 'public' );
		editorial_rehearsal_item_type( $id );
		editorial_rehearsal_assert(
			false !== $original->update(
				$items,
				array(
					'thumbnail_path' => '',
					'og_image_path'  => '',
				),
				array( 'id' => $id )
			),
			'Deletion fixture item setup failed.'
		);
		$version = 0;
		if ( $media ) {
			editorial_rehearsal_assert(
				1 === $original->insert(
					$versions,
					array(
						'item_id'             => $id,
						'author_id'           => $users['admin'],
						'file_type'           => 'video',
						'source_type'         => 'youtube',
						'source_value'        => 'AbCdEfGhI_1',
						'language_code'       => 'en',
						'version_role'        => 'main',
						'timeline_group'      => 'original',
						'readiness_status'    => 'ready',
						'is_primary'          => 1,
						'provider_managed'    => 0,
						'playback_compatible' => 1,
						'date_created'        => '2026-10-03 12:00:00',
					)
				),
				'Deletion fixture reference setup failed.'
			);
			$version = (int) $original->insert_id;
		}
		return array( $id, $version );
	};
	$exists        = static function ( int $id ) use ( $original, $items ): bool {
		$count = $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $items, $id ) );
		editorial_rehearsal_assert( is_numeric( $count ) && '' === $original->last_error, 'Deletion fixture item observation failed.' );
		return 1 === (int) $count;
	};
	$version_row   = static function ( int $id ) use ( $original, $versions ): array {
		$row = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $id ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $row ) && '' === $original->last_error, 'Deletion fixture version observation failed.' );
		return $row;
	};
	wp_set_current_user( $users['admin'] );
	try {
		editorial_rehearsal_assert( ! function_exists( 'bp_activity_delete' ) && ! class_exists( 'IARF_LMS_Library_Gateway' ) && ! class_exists( 'IARF_LMS_Library_Authoring_Gateway' ), 'Deletion fixture requires the neutral host.' );
		if ( $cover_only ) {
			return editorial_rehearsal_cover_copy_compensation( $users, $seed );
		}
		foreach ( array( false, true ) as $child ) {
			// Both public and internal child calls now own their database unit.
			list( $id )      = $seed();
			$db              = $connect();
			$GLOBALS['wpdb'] = $db;
			try {
				editorial_rehearsal_assert( true === ( new Free_Library_Item_Write_Service() )->delete_item( $id, $child ), 'Native owned item deletion failed.' );
				editorial_rehearsal_assert( ! $exists( $id ) && false === Free_Library_Transaction_State::is_active( $db ), 'Owned item deletion did not end its transaction.' );
				editorial_rehearsal_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls && array( true ) === $db->enumeration_active, 'Root or child media enumeration escaped its owned unit.' );
				++$cases;
			} finally {
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}

			foreach ( array( 'active', 'unknown' ) as $mode ) {
				list( $id, $version ) = $seed( true );
				$before               = $version_row( $version );
				$db                   = $connect();
				$GLOBALS['wpdb']      = $db;
				try {
					if ( 'active' === $mode ) {
						$db->query( 'START TRANSACTION' );
						editorial_rehearsal_assert( 1 === $db->update( $items, array( 'title' => 'Caller sentinel' ), array( 'id' => $id ) ), 'Caller sentinel could not be staged.' );
					}
					$db->controls            = array();
					$db->unknown_transaction = 'unknown' === $mode;
					$result                  = ( new Free_Library_Item_Write_Service() )->delete_item( $id, $child );
					editorial_rehearsal_assert( is_wp_error( $result ) && 'rest_item_delete_transaction_failed' === $result->get_error_code() && array() === $db->controls && array() === $db->enumeration_active, 'Item deletion took ownership of a caller or unknown transaction.' );
					editorial_rehearsal_assert( $exists( $id ) && $before === $version_row( $version ), 'Transaction refusal changed the item or media.' );
					$db->unknown_transaction = false;
					if ( 'active' === $mode ) {
						editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $db ) && 'Caller sentinel' === $db->get_var( $db->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $id ) ) && 'Legacy title' === $original->get_var( $original->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $id ) ), 'Refusal committed or rolled back caller work.' );
						$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					}
					++$cases;
				} finally {
					$db->unknown_transaction = false;
					$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					$db->close();
					$GLOBALS['wpdb'] = $original;
				}
			}

			// Actual DML executes; only the final control is refused.
			list( $id, $version ) = $seed( true );
			$item_before          = editorial_rehearsal_row( $items, $id );
			$before               = $version_row( $version );
			$db                   = $connect();
			$db->fail_commit      = true;
			$GLOBALS['wpdb']      = $db;
			try {
				$result = ( new Free_Library_Item_Write_Service() )->delete_item( $id, $child );
				editorial_rehearsal_assert( is_wp_error( $result ) && 'rest_item_delete_commit_failed' === $result->get_error_code() && false === Free_Library_Transaction_State::is_active( $db ), 'Commit refusal did not return the finite error and roll back.' );
				editorial_rehearsal_assert( editorial_rehearsal_row( $items, $id ) === $item_before && $before === $version_row( $version ), 'Commit refusal did not restore exact item and version rows.' );
				editorial_rehearsal_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->controls, 'Commit refusal lost owned rollback ordering.' );
				++$cases;
			} finally {
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}

			list( $id ) = $seed();
			$db         = $connect();
			$db->query( 'SET SESSION completion_type = 1' );
			$GLOBALS['wpdb'] = $db;
			try {
				editorial_rehearsal_assert( true === ( new Free_Library_Item_Write_Service() )->delete_item( $id, $child ) && false === Free_Library_Transaction_State::is_active( $db ), 'Deletion inherited session transaction chaining.' );
				++$cases;
			} finally {
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}

		// Exercise the real structure-service call reached through full-form save.
		list( $parent ) = $seed();
		list( $child )  = $seed();
		$original->update( $items, array( 'parent_id' => $parent ), array( 'id' => $child ) );
		$db              = $connect();
		$GLOBALS['wpdb'] = $db;
		try {
			$result = ( new Free_Library_Item_Write_Service() )->update_item(
				$parent,
				array(
					'title'    => 'Saved parent',
					'children' => array(
						array(
							'id'     => $child,
							'delete' => '1',
						),
					),
				)
			);
			editorial_rehearsal_assert( $parent === $result && $exists( $parent ) && ! $exists( $child ) && false === Free_Library_Transaction_State::is_active( $db ), 'Full-form child deletion no longer completes.' );
			editorial_rehearsal_assert( array( true ) === $db->enumeration_active && in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->controls, true ), 'Full-form child deletion did not own its media stage.' );
			++$cases;
		} finally {
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}

		foreach ( array( array( false, 'active' ), array( false, 'unknown' ), array( true, 'idle' ), array( true, 'unknown' ) ) as $input ) {
			list( $id, $version ) = $seed( true );
			$before               = $version_row( $version );
			$db                   = $connect();
			if ( 'active' === $input[1] ) {
				$db->query( 'START TRANSACTION' );
			}
			$db->controls            = array();
			$db->unknown_transaction = 'unknown' === $input[1];
			$GLOBALS['wpdb']         = $db;
			try {
				$result = ( new Free_Library_Media_Service() )->delete_all_media_for_item( $id, $input[0] );
				editorial_rehearsal_assert( is_wp_error( $result ) && 'library_media_delete_transaction_failed' === $result->get_error_code() && array() === $db->controls && array() === $db->enumeration_active && $before === $version_row( $version ), 'Media transaction mismatch was not refused before enumeration.' );
				$db->unknown_transaction = false;
				editorial_rehearsal_assert( ( 'active' === $input[1] ) === Free_Library_Transaction_State::is_active( $db ), 'Media refusal changed caller ownership.' );
				++$cases;
			} finally {
				$db->unknown_transaction = false;
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}

		list( $id, $version ) = $seed( true );
		$before               = $version_row( $version );
		$db                   = $connect();
		$db->query( 'START TRANSACTION' );
		$db->controls    = array();
		$GLOBALS['wpdb'] = $db;
		try {
			$result = ( new Free_Library_Media_Service() )->delete_all_media_for_item( $id, true );
			editorial_rehearsal_assert( array( $version ) === $result && true === Free_Library_Transaction_State::is_active( $db ) && array() === $db->controls && array( true ) === $db->enumeration_active && $before === $version_row( $version ), 'Deferred media did not retain caller-owned staging.' );
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			editorial_rehearsal_assert( $before === $version_row( $version ), 'Caller rollback did not restore media staging.' );
			++$cases;
		} finally {
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}

		list( $id, $version ) = $seed( true );
		$db                   = $connect();
		$GLOBALS['wpdb']      = $db;
		try {
			editorial_rehearsal_assert( true === ( new Free_Library_Media_Service() )->delete_all_media_for_item( $id ) && false === Free_Library_Transaction_State::is_active( $db ) && array( true ) === $db->enumeration_active && $exists( $id ), 'Owned media deletion did not commit its own stage.' );
			editorial_rehearsal_assert( 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $versions, $version ) ), 'Owned neutral media finalization failed.' );
			++$cases;
		} finally {
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}

		// Observe refused and unacknowledged owned controls through native wpdb.
		foreach ( array( 'start-refused', 'commit-refused', 'commit-applied' ) as $control_failure ) {
			list( $id, $version )                     = $seed( true );
			list( $unrelated_id, $unrelated_version ) = $seed( true );
			$item_before                              = editorial_rehearsal_row( $items, $id );
			$before                                   = $version_row( $version );
			$unrelated_before                         = editorial_rehearsal_row( $items, $unrelated_id );
			$unrelated_version_before                 = $version_row( $unrelated_version );
			$db                                       = $connect();
			$db->fail_start                           = 'start-refused' === $control_failure;
			$db->fail_commit                          = 'commit-refused' === $control_failure;
			$db->commit_false_applied                 = 'commit-applied' === $control_failure;
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Install the disposable native wpdb actor owned by this fixture.
			$GLOBALS['wpdb'] = $db;
			try {
				$requested_before = gmdate( 'Y-m-d H:i:s' );
				$result           = ( new Free_Library_Media_Service() )->delete_all_media_for_item( $id );
				$requested_after  = gmdate( 'Y-m-d H:i:s' );
				$expected_code    = 'start-refused' === $control_failure ? 'library_media_delete_transaction_failed' : 'library_media_delete_commit_failed';
				editorial_rehearsal_assert( is_wp_error( $result ) && $expected_code === $result->get_error_code() && 500 === $result->get_error_data()['status'], 'Direct media control failure did not retain its exact finite error.' );
				$expected_controls = array( 'START TRANSACTION' );
				if ( 'start-refused' !== $control_failure ) {
					$expected_controls[] = 'COMMIT AND NO CHAIN NO RELEASE';
					if ( 'commit-refused' === $control_failure ) {
						$expected_controls[] = 'ROLLBACK AND NO CHAIN NO RELEASE';
					}
					editorial_rehearsal_assert( 'unverified' === $result->get_error_data()['transaction_outcome'], 'A false COMMIT receipt must remain unverified even after rollback.' );
				}
				editorial_rehearsal_assert( $expected_controls === $db->controls && false === Free_Library_Transaction_State::is_active( $db ), 'Direct media control failure changed its exact control sequence or left the actor active.' );
				editorial_rehearsal_assert( $item_before === $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $id ), ARRAY_A ), 'Direct media control failure changed the original item.' );
				editorial_rehearsal_assert( $unrelated_before === $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $unrelated_id ), ARRAY_A ) && $unrelated_version_before === $version_row( $unrelated_version ), 'Direct media control failure changed unrelated committed seed data.' );
				$persisted = $version_row( $version );
				if ( 'commit-applied' === $control_failure ) {
					$staging_fields = array_flip( array( 'item_id', 'is_primary', 'readiness_status', 'source_metadata' ) );
					editorial_rehearsal_assert( array_diff_key( $before, $staging_fields ) === array_diff_key( $persisted, $staging_fields ) && 0 === (int) $persisted['item_id'] && 0 === (int) $persisted['is_primary'] && 'pending_delete' === $persisted['readiness_status'], 'Applied COMMIT did not retain the exact staged version without physical finalization.' );
					$before_metadata = json_decode( (string) $before['source_metadata'], true );
					$before_metadata = is_array( $before_metadata ) ? $before_metadata : array();
					$metadata        = json_decode( (string) $persisted['source_metadata'], true );
					$pending         = $metadata['delete_pending'] ?? null;
					$requested_at    = $pending['requested_at_gmt'] ?? null;
					editorial_rehearsal_assert( is_string( $requested_at ) && 1 === preg_match( '/^\d{4}-\d{2}-\d{2} \d{2}:\d{2}:\d{2}$/', $requested_at ) && $requested_at >= $requested_before && $requested_at <= $requested_after, 'Applied COMMIT did not retain the generated current GMT deletion time.' );
					editorial_rehearsal_assert(
						array(
							'requested_item_id' => $id,
							'requested_at_gmt'  => $requested_at,
							'attempts'          => 0,
							'last_error'        => '',
						) === $pending,
						'Applied COMMIT did not retain the exact pending-deletion metadata tuple.'
					);
					unset( $metadata['delete_pending'] );
					editorial_rehearsal_assert( $before_metadata === $metadata, 'Applied COMMIT changed existing decoded version metadata.' );
				} else {
					editorial_rehearsal_assert( $before === $persisted, 'Refused START or COMMIT did not preserve the exact committed version preimage.' );
				}
				++$cases;
			} finally {
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				$db->close();
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original wpdb after the fixture-owned disposable actor is closed.
				$GLOBALS['wpdb'] = $original;
			}
		}
		// A real independent connection commits after a deliberately old RR snapshot.
		// These are current-read proofs, not coordination with all attachment writers.
		list( $template_item, $template_version ) = $seed( true );
		$template                                 = $version_row( $template_version );
		unset( $template['id'] );
		$attach = static function ( int $id ) use ( $original, $versions, $template ): int {
			$row            = $template;
			$row['item_id'] = $id;
			editorial_rehearsal_assert( 1 === $original->insert( $versions, $row ), 'Independent synthetic attachment failed.' );
			return (int) $original->insert_id;
		};
		foreach ( array( 'root', 'owned-media', 'borrowed-media' ) as $mode ) {
			list( $id ) = $seed();
			$db         = $connect();
			$db->query( 'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ' );
			if ( 'borrowed-media' === $mode ) {
				$db->query( 'START TRANSACTION' );
			}
			$late_version    = 0;
			$injections      = 0;
			$db->before_read = static function ( $connection, string $sql ) use ( $versions, $id, $attach, &$late_version, &$injections ): void {
				if ( ! preg_match( '/^SELECT id FROM ' . preg_quote( $versions, '/' ) . ' WHERE item_id = ' . $id . '(?: ORDER BY id ASC FOR UPDATE)?$/', $sql ) ) {
					return;
				}
				$connection->before_read = null;
				$plain                   = $connection->prepare( 'SELECT id FROM %i WHERE item_id = %d', $versions, $id );
				editorial_rehearsal_assert( array() === $connection->get_col( $plain ), 'Empty media snapshot could not be primed.' );
				$late_version = $attach( $id );
				editorial_rehearsal_assert( array() === $connection->get_col( $plain ), 'Independent media commit did not leave the RR snapshot stale.' );
				++$injections;
			};
			$GLOBALS['wpdb'] = $db;
			try {
				$result = 'root' === $mode
					? ( new Free_Library_Item_Write_Service() )->delete_item( $id )
					: ( new Free_Library_Media_Service() )->delete_all_media_for_item( $id, 'borrowed-media' === $mode );
				editorial_rehearsal_assert( 1 === $injections && $late_version > 0 && 1 === count( $db->enumeration_sql ) && str_ends_with( $db->enumeration_sql[0], ' ORDER BY id ASC FOR UPDATE' ), 'Deletion did not enumerate current locked media.' );
				if ( 'borrowed-media' === $mode ) {
					editorial_rehearsal_assert( array( $late_version ) === $result && true === Free_Library_Transaction_State::is_active( $db ), 'Borrowed deletion omitted the independently committed media.' );
					$row = $db->get_row( $db->prepare( 'SELECT item_id, readiness_status FROM %i WHERE id = %d', $versions, $late_version ), ARRAY_A );
					editorial_rehearsal_assert( 0 === (int) $row['item_id'] && 'pending_delete' === $row['readiness_status'] && $id === (int) $version_row( $late_version )['item_id'], 'Borrowed current media was not staged without committing.' );
					$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					editorial_rehearsal_assert( $id === (int) $version_row( $late_version )['item_id'] && $exists( $id ), 'Borrowed current-media rollback lost the committed reference.' );
				} else {
					editorial_rehearsal_assert( true === $result && false === Free_Library_Transaction_State::is_active( $db ) && ( 'owned-media' === $mode ) === $exists( $id ), 'Owned current-media deletion did not finish the expected unit.' );
					editorial_rehearsal_assert( 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $versions, $late_version ) ), 'Owned deletion left the newly observed synthetic reference behind.' );
				}
				++$cases;
			} finally {
				$db->before_read = null;
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}

		// A version detached after an old snapshot must not be swept into deletion.
		list( $id, $old_version ) = $seed( true );
		$db                       = $connect();
		$db->query( 'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ' );
		$db->query( 'START TRANSACTION' );
		$plain = $db->prepare( 'SELECT id FROM %i WHERE item_id = %d', $versions, $id );
		editorial_rehearsal_assert( array( (string) $old_version ) === $db->get_col( $plain ), 'Existing media snapshot could not be primed.' );
		editorial_rehearsal_assert( 1 === $original->update( $versions, array( 'item_id' => 0 ), array( 'id' => $old_version ) ), 'Independent detachment failed.' );
		$detached_before = $version_row( $old_version );
		$late_version    = $attach( $id );
		editorial_rehearsal_assert( array( (string) $old_version ) === $db->get_col( $plain ), 'Detached-media snapshot was not stale.' );
		$GLOBALS['wpdb'] = $db;
		try {
			$result = ( new Free_Library_Media_Service() )->delete_all_media_for_item( $id, true );
			editorial_rehearsal_assert( array( $late_version ) === $result && $detached_before === $version_row( $old_version ), 'Current enumeration included a detached reference or omitted a newly committed one.' );
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			editorial_rehearsal_assert( $id === (int) $version_row( $late_version )['item_id'] && $detached_before === $version_row( $old_version ), 'Borrowed rollback altered independent detach/attach commits.' );
			++$cases;
		} finally {
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}

		// Current item authority supersedes a preflight/consistent-read preimage.
		list( $id ) = $seed();
		$db         = $connect();
		$db->query( 'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ' );
		$injections      = 0;
		$db->before_read = static function ( $connection, string $sql ) use ( $items, $id, $original, &$injections ): void {
			// Normalize only this canonical table in the observation, not the executed SQL.
			$sql = str_replace( '`' . $items . '`', $items, $sql );
			if ( ! preg_match( '/^SELECT \* FROM ' . preg_quote( $items, '/' ) . ' WHERE id = ' . $id . '(?: FOR UPDATE)?$/', $sql ) || true !== Free_Library_Transaction_State::is_active( $connection ) ) {
				return;
			}
			$connection->before_read = null;
			$plain                   = $connection->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $id );
			editorial_rehearsal_assert( 0 === (int) $connection->get_row( $plain )->lms_mode, 'Item snapshot could not be primed.' );
			editorial_rehearsal_assert(
				1 === $original->update(
					$items,
					array(
						'lms_mode'   => 1,
						'extra_data' => wp_json_encode(
							array(
								'lms_course_id'   => 55,
								'lms_sync_mode'   => 'owned',
								'lms_entity_type' => 'course',
							)
						),
					),
					array( 'id' => $id )
				),
				'Independent ownership-marker change failed.'
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Read the exact independently committed marker with the prepared statement, without touching the held snapshot.
			$owned_row = $original->get_row( $plain );
			editorial_rehearsal_assert( is_object( $owned_row ) && 'owned' === Free_Library_LMS_Projection_Classifier::classify( $owned_row )['kind'], 'Independent ownership change must use an explicit current course marker.' );
			editorial_rehearsal_assert( 0 === (int) $connection->get_row( $plain )->lms_mode, 'Item ownership snapshot was not stale.' );
			++$injections;
		};
		$GLOBALS['wpdb'] = $db;
		try {
			$result = ( new Free_Library_Item_Write_Service() )->delete_item( $id );
			editorial_rehearsal_assert( 1 === $injections && is_wp_error( $result ) && 'library_item_managed_by_lms' === $result->get_error_code() && 409 === $result->get_error_data()['status'] && $exists( $id ) && false === Free_Library_Transaction_State::is_active( $db ) && array() === $db->enumeration_active, 'Deletion did not refuse the current LMS-owned item before media staging.' );
			++$cases;
		} finally {
			$db->before_read = null;
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}

		list( $parent ) = $seed();
		list( $child )  = $seed();
		$db             = $connect();
		$db->query( 'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ' );
		$injections      = 0;
		$db->before_read = static function ( $connection, string $sql ) use ( $items, $parent, $child, $original, &$injections ): void {
			$sql = str_replace( '`' . $items . '`', $items, $sql );
			if ( ! preg_match( '/^SELECT id FROM ' . preg_quote( $items, '/' ) . ' WHERE parent_id = ' . $parent . ' ORDER BY id ASC(?: FOR UPDATE)?$/', $sql ) || true !== Free_Library_Transaction_State::is_active( $connection ) ) {
				return;
			}
			$connection->before_read = null;
			$plain                   = $connection->prepare( 'SELECT id FROM %i WHERE parent_id = %d ORDER BY id ASC', $items, $parent );
			editorial_rehearsal_assert( array() === $connection->get_col( $plain ), 'Child snapshot could not be primed.' );
			editorial_rehearsal_assert( 1 === $original->update( $items, array( 'parent_id' => $parent ), array( 'id' => $child ) ), 'Independent child attachment failed.' );
			editorial_rehearsal_assert( array() === $connection->get_col( $plain ), 'Child snapshot was not stale.' );
			++$injections;
		};
		$GLOBALS['wpdb'] = $db;
		try {
			$result = ( new Free_Library_Item_Write_Service() )->delete_item( $parent );
			editorial_rehearsal_assert( is_wp_error( $result ) && 'library_item_tree_changed' === $result->get_error_code() && 409 === $result->get_error_data()['status'] && 1 === $injections && $exists( $parent ) && $exists( $child ) && false === Free_Library_Transaction_State::is_active( $db ), 'Deletion did not refuse the newly attached child and preserve both rows.' );
			editorial_rehearsal_assert( array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->controls, 'Tree growth did not end its owned rollback.' );
			++$cases;
		} finally {
			$db->before_read = null;
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}

		// An independently committed shrink is also outside the admitted tree.
		list( $parent ) = $seed();
		list( $child )  = $seed();
		editorial_rehearsal_assert( 1 === $original->update( $items, array( 'parent_id' => $parent ), array( 'id' => $child ) ), 'Shrink fixture child relation failed.' );
		$db              = $connect();
		$injections      = 0;
		$db->before_read = static function ( $connection, string $sql ) use ( $items, $parent, $child, $original, &$injections ): void {
			$sql = str_replace( '`' . $items . '`', $items, $sql );
			if ( ! preg_match( '/^SELECT id FROM ' . preg_quote( $items, '/' ) . ' WHERE parent_id = ' . $parent . ' ORDER BY id ASC FOR UPDATE$/', $sql ) ) {
				return;
			}
			$connection->before_read = null;
			editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $connection ) && 1 === $original->update( $items, array( 'parent_id' => 0 ), array( 'id' => $child ) ), 'Independent child detachment failed.' );
			++$injections;
		};
		$GLOBALS['wpdb'] = $db;
		try {
			$result = ( new Free_Library_Item_Write_Service() )->delete_item( $parent );
			editorial_rehearsal_assert( 1 === $injections && is_wp_error( $result ) && 'library_item_tree_changed' === $result->get_error_code() && 409 === $result->get_error_data()['status'] && $exists( $parent ) && $exists( $child ) && 0 === (int) $original->get_var( $original->prepare( 'SELECT parent_id FROM %i WHERE id = %d', $items, $child ) ), 'Tree shrink did not preserve the committed detachment and both items.' );
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->controls, 'Tree shrink did not end its owned rollback.' );
			++$cases;
		} finally {
			$db->before_read = null;
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}

		// Reentrancy must leave the caller's original advisory count and owner.
		list( $id )      = $seed();
		$db              = $connect();
		$GLOBALS['wpdb'] = $db;
		try {
			$lock_name  = 'free_library_item_storage_' . $id;
			$connection = (int) $db->get_var( 'SELECT CONNECTION_ID()' );
			editorial_rehearsal_assert( true === Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $id ), 'Original shared advisory acquisition failed.' );
			editorial_rehearsal_assert( true === ( new Free_Library_Item_Write_Service() )->delete_item( $id ) && ! $exists( $id ) && false === Free_Library_Transaction_State::is_active( $db ), 'Reentrant item deletion failed.' );
			$counts = new ReflectionProperty( Free_Library_Media_Storage_Migration::class, 'held_item_locks' );
			editorial_rehearsal_assert( 1 === ( $counts->getValue()[ $id ] ?? 0 ) && $connection === (int) $db->get_var( $db->prepare( 'SELECT IS_USED_LOCK(%s)', $lock_name ) ) && '' === $db->last_error, 'Deletion released the original advisory owner or count.' );
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $id );
			editorial_rehearsal_assert( 1 === (int) $db->get_var( $db->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock_name ) ) && '' === $db->last_error && ! isset( $counts->getValue()[ $id ] ), 'Explicit original advisory release did not prove free.' );
			++$cases;
		} finally {
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $id );
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}

		$attachment_races = array();
		foreach ( array( false, true ) as $descendant ) {
			foreach ( array( 'writer_first', 'deletion_first' ) as $order ) {
				list( $root ) = $seed();
				$target       = $root;
				if ( $descendant ) {
					list( $target ) = $seed();
					editorial_rehearsal_assert( $target > $root && 1 === $original->update( $items, array( 'parent_id' => $root ), array( 'id' => $target ) ), 'Attachment race child relation failed.' );
				}
				$total_before = (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $versions ) );
				editorial_rehearsal_assert( '' === $original->last_error && false === Free_Library_Transaction_State::is_active( $original ), 'Attachment race parent state unavailable.' );
				$results      = editorial_rehearsal_item_media_race_processes( $order, $root, $target );
				$by_operation = array();
				foreach ( $results as $result ) {
					$by_operation[ $result['operation'] ] = $result;
				}
				editorial_rehearsal_assert( isset( $by_operation['save'], $by_operation['delete'] ) && true === $results[0]['held_proved'] && $results[0]['connection'] !== $results[1]['connection'], 'Attachment race independent lock ownership not proved.' );
				$lock_names = array( 'free_library_item_storage_' . $root );
				if ( $descendant ) {
					$lock_names[] = 'free_library_item_storage_' . $target;
				}
				$delete_locks             = $by_operation['delete']['locks'];
				$expected_delete_timeouts = array_fill( 0, count( $lock_names ), 0 );
				$expected_delete_results  = array_fill( 0, count( $lock_names ), '1' );
				editorial_rehearsal_assert( array_column( $delete_locks, 'name' ) === $lock_names && array_column( $delete_locks, 'timeout' ) === $expected_delete_timeouts, 'Deletion did not acquire the sorted tree with zero-wait advisories.' );
				editorial_rehearsal_assert( array( 'free_library_item_storage_' . $target ) === array_column( $by_operation['save']['locks'], 'name' ) && array( 5 ) === array_column( $by_operation['save']['locks'], 'timeout' ) && array( '1' ) === array_column( $by_operation['save']['locks'], 'result' ) && array() === $by_operation['save']['controls'], 'Ordinary attachment did not retain its native five-second autocommit path.' );
				foreach ( $lock_names as $lock_name ) {
					editorial_rehearsal_assert( 1 === (int) $original->get_var( $original->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock_name ) ) && '' === $original->last_error, 'Attachment race shared advisory was not free.' );
				}
				if ( 'writer_first' === $order ) {
					editorial_rehearsal_assert(
						array( 'outcome' => 'success' ) === $by_operation['save']['result'] && array(
							'error_code' => 'free_library_item_storage_busy',
							'status'     => 409,
						) === $by_operation['delete']['result'] && array() === $by_operation['delete']['controls'] && $exists( $root ) && $exists( $target ),
						'Writer-first deletion was not refused before transaction controls.'
					);
					$expected_lock_results = $descendant ? array( '1', '0' ) : array( '0' );
					editorial_rehearsal_assert( array_column( $delete_locks, 'result' ) === $expected_lock_results, 'Writer-first child busy did not release the acquired root prefix.' );
					$rows = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id IN (%d, %d) ORDER BY id ASC', $versions, $root, $target ), ARRAY_A );
					editorial_rehearsal_assert( '' === $original->last_error && is_array( $rows ) && 1 === count( $rows ), 'Writer-first canonical attachment count changed.' );
					$row = $rows[0];
					editorial_rehearsal_assert( $target === (int) $row['item_id'] && $users['admin'] === (int) $row['author_id'] && 'youtube' === $row['source_type'] && 'AbCdEfGhI_1' === $row['source_value'] && 'en' === $row['language_code'] && 'main' === $row['version_role'] && 'ready' === $row['readiness_status'] && 1 === (int) $row['is_primary'] && 0 === (int) $row['provider_managed'] && hash( 'sha256', 'youtube:AbCdEfGhI_1' ) === $row['source_hash'] && (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $versions ) ) === $total_before + 1, 'Writer-first exact ready unmanaged reference or no-orphan proof failed.' );
					editorial_rehearsal_assert( true === ( new Free_Library_Item_Write_Service() )->delete_item( $root ) && 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $versions, (int) $row['id'] ) ), 'Writer-first retry left the saved reference behind.' );
				} else {
					editorial_rehearsal_assert(
						true === $results[0]['lock_wait_proved'] && 'proved' === $results[0]['lock_observation'] && array( 'outcome' => 'success' ) === $by_operation['delete']['result'] && array(
							'error_code' => 'rest_item_not_found',
							'status'     => 404,
						) === $by_operation['save']['result'] && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $by_operation['delete']['controls'] && array_column( $delete_locks, 'result' ) === $expected_delete_results,
						'Deletion-first actual waiter or operation outcomes were not proved.'
					);
				}
				editorial_rehearsal_assert( ! $exists( $root ) && ! $exists( $target ) && false === Free_Library_Transaction_State::is_active( $original ) && $total_before === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $versions ) ) && '' === $original->last_error, 'Attachment race deletion left an item, version, orphan or transaction.' );
				foreach ( $lock_names as $lock_name ) {
					editorial_rehearsal_assert( 1 === (int) $original->get_var( $original->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock_name ) ) && '' === $original->last_error, 'Attachment race retry left an advisory held.' );
				}
				$attachment_races[] = array(
					'order'  => $order,
					'target' => $descendant ? 'child' : 'root',
					'actors' => $results,
				);
				++$cases;
			}
		}
		$legacy_import_races = array();
		editorial_youtube_storage_guard();
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $original ), 'Historical translation setup requires the idle disposable connection.' );
		$historical_tables = $original->get_results( $original->prepare( 'SELECT TABLE_NAME AS table_name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) LIMIT 2', $translations ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $historical_tables ) && '' === $original->last_error && count( $historical_tables ) <= 1 && ( array() === $historical_tables || array( array( 'table_name' => $translations ) ) === $historical_tables ), 'Historical translation exact table discovery failed.' );
		if ( array() === $historical_tables ) {
			editorial_rehearsal_translation_retirement_create_table( $original, $translations );
			$created_translations_table = true;
		}
		editorial_rehearsal_item_media_innodb( $original, array( $items, $versions, $translations ) );
		foreach ( array( false, true ) as $descendant ) {
			foreach ( array( 'writer_first', 'deletion_first' ) as $order ) {
				editorial_rehearsal_assert( 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $translations ) ) && '' === $original->last_error, 'Legacy import race requires an empty global legacy census.' );
				list( $root ) = $seed();
				$target       = $root;
				if ( $descendant ) {
					list( $target ) = $seed();
					editorial_rehearsal_assert( $target > $root && 1 === $original->update( $items, array( 'parent_id' => $root ), array( 'id' => $target ) ), 'Legacy import race child relation failed.' );
				}
				foreach ( array_unique( array( $root, $target ) ) as $id ) {
					editorial_rehearsal_assert(
						false !== $original->update(
							$items,
							array(
								'language_code' => 'en',
							),
							array( 'id' => $id )
						),
						'Legacy import race neutral target setup failed.'
					);
				}
				editorial_rehearsal_assert( 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id IN (%d, %d)', $versions, $root, $target ) ) && '' === $original->last_error && false === Free_Library_Transaction_State::is_active( $original ), 'Legacy import race target must begin unattached and idle.' );
				$locator = 'legacy-race-translation-' . $target . '.pdf';
				editorial_rehearsal_assert(
					1 === $original->insert(
						$translations,
						array(
							'item_id'           => $target,
							'language'          => 'en',
							'type'              => 'document',
							'source_type'       => 'local_file',
							'source_value'      => $locator,
							'notes'             => '',
							'is_encrypted'      => 0,
							'original_filename' => 'legacy-race-translation.pdf',
						)
					) && '' === $original->last_error && (int) $original->insert_id > 0,
					'Legacy import race exact native seed failed.'
				);
				$legacy_id                       = (int) $original->insert_id;
				$owned_legacy_rows[ $legacy_id ] = $target;
				$preimage                        = editorial_rehearsal_row( $translations, $legacy_id );
				editorial_rehearsal_item_media_legacy_row( $preimage, $target );
				editorial_rehearsal_assert( $legacy_id === (int) $preimage['id'] && 1 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $translations ) ) && '' === $original->last_error, 'Legacy import race seed identity or census changed.' );
				// Fixture items are inserted directly, so they lack the localization
				// source hash that the upgrade backfill stores on an installed site.
				// Complete that backfill here: the reconciliation actor's own
				// migration pass must then be the silent, write-free replay it is
				// on a migrated site, and the race stays between its two actors.
				editorial_rehearsal_assert( $GLOBALS['wpdb'] === $original && false === Free_Library_Transaction_State::is_active( $original ), 'Legacy import race backfill requires the idle disposable connection.' );
				$backfill = Free_Library_Localization_Record_Migration::backfill();
				editorial_rehearsal_assert( is_array( $backfill ) && '' === $original->last_error, 'Legacy import race localization backfill failed.' );
				$backfill = Free_Library_Localization_Record_Migration::backfill();
				editorial_rehearsal_assert( is_array( $backfill ) && 0 === array_sum( $backfill ) && '' === $original->last_error && false === Free_Library_Transaction_State::is_active( $original ), 'Legacy import race localization backfill was not an idempotent no-op before the actors started.' );
				$total_before = (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $versions ) );
				editorial_rehearsal_assert( '' === $original->last_error, 'Legacy import race version census failed.' );
				$orphans_before = (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i v LEFT JOIN %i i ON i.id = v.item_id WHERE v.item_id > 0 AND i.id IS NULL', $versions, $items ) );
				editorial_rehearsal_assert( '' === $original->last_error, 'Legacy import race orphan census failed.' );
				$results      = editorial_rehearsal_item_media_race_processes( $order, $root, $target, 'legacy_translation_reconciliation' );
				$by_operation = array();
				foreach ( $results as $result ) {
					$by_operation[ $result['operation'] ] = $result;
					editorial_rehearsal_assert( true === $result['repeatable_read_proved'] && true === $result['innodb_proved'] && $legacy_id === $result['legacy_id'] && true === $result['transaction_ended'], 'Legacy import native actor admission or idle completion failed.' );
				}
				editorial_rehearsal_assert( isset( $by_operation['reconcile'], $by_operation['delete'] ) && true === $results[0]['held_proved'] && true === $results[0]['lock_wait_proved'] && 'proved' === $results[0]['lock_observation'] && $results[0]['connection'] !== $results[1]['connection'], 'Legacy import independent native row wait was not proved.' );
				$reconcile = $by_operation['reconcile'];
				$delete    = $by_operation['delete'];
				editorial_rehearsal_assert( array() === $reconcile['locks'] && true === $reconcile['cache_after_delete_proved'] && true === $reconcile['legacy_row_observed'] && true === $reconcile['current_items_proved'] && array( 'outcome' => 'success' ) === $delete['result'] && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $delete['controls'], 'Legacy import or actual deletion lost its admitted native unit.' );
				if ( 'writer_first' === $order ) {
					editorial_rehearsal_assert(
						array(
							'outcome' => 'success',
							'legacy_translation_versions_backfilled' => 1,
						) === $reconcile['result'] && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $reconcile['controls'] && true === $reconcile['legacy_target_proved'] && false === $reconcile['legacy_target_missing_proved'] && true === $reconcile['readback_proved'] && $reconcile['inserted_version'] > 0 && in_array( $reconcile['wait_location'], array( 'root', 'target' ), true ) && ( $descendant || 'root' === $reconcile['wait_location'] ),
						'Legacy import writer-first insertion or actual production readback failed: ' . wp_json_encode(
							array(
								'result'     => $reconcile['result'],
								'controls'   => $reconcile['controls'],
								'target'     => $reconcile['legacy_target_proved'],
								'missing'    => $reconcile['legacy_target_missing_proved'],
								'readback'   => $reconcile['readback_proved'],
								'inserted'   => $reconcile['inserted_version'],
								'wait'       => $reconcile['wait_location'],
								'descendant' => $descendant,
							)
						)
					);
					editorial_rehearsal_assert( 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $versions, $reconcile['inserted_version'] ) ) && '' === $original->last_error, 'Deletion left the actual imported derivative behind.' );
				} else {
					editorial_rehearsal_assert(
						array(
							'outcome'    => 'refused',
							'error_code' => 'reconciliation_legacy_target_missing',
							'stage'      => 'legacy_translation_target',
							'item_id'    => $target,
						) === $reconcile['result'] && array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $reconcile['controls'] && false === $reconcile['legacy_target_proved'] && true === $reconcile['legacy_target_missing_proved'] && false === $reconcile['readback_proved'] && 0 === $reconcile['inserted_version'] && 'items_scan' === $delete['wait_location'],
						'Legacy import deletion-first current scan did not refuse the missing target.'
					);
				}
				$lock_names = array( 'free_library_item_storage_' . $root );
				if ( $descendant ) {
					$lock_names[] = 'free_library_item_storage_' . $target;
				}
				editorial_rehearsal_assert( array_column( $delete['locks'], 'name' ) === $lock_names && array_column( $delete['locks'], 'timeout' ) === array_fill( 0, count( $lock_names ), 0 ) && array_column( $delete['locks'], 'result' ) === array_fill( 0, count( $lock_names ), '1' ), 'Legacy import deletion lost sorted complete advisory ownership.' );
				editorial_rehearsal_assert( editorial_rehearsal_row( $translations, $legacy_id ) === $preimage, 'Actual import/deletion changed the retained historical translation row.' );
				// Ordinary deletion no longer consumes physical historical storage.
				$removed = $original->delete(
					$translations,
					array(
						'id'      => $legacy_id,
						'item_id' => $target,
					)
				);
				editorial_rehearsal_assert( 1 === $removed && '' === $original->last_error, 'Exact fixture-owned historical row cleanup failed.' );
				unset( $owned_legacy_rows[ $legacy_id ] );
				editorial_rehearsal_assert( ! $exists( $root ) && ! $exists( $target ) && 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id IN (%d, %d)', $versions, $root, $target ) ) && '' === $original->last_error && 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $translations ) ) && '' === $original->last_error && $total_before === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $versions ) ) && '' === $original->last_error && false === Free_Library_Transaction_State::is_active( $original ), 'Legacy import race left a tree, derivative, legacy row, orphan or transaction.' );
				editorial_rehearsal_assert( $orphans_before === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i v LEFT JOIN %i i ON i.id = v.item_id WHERE v.item_id > 0 AND i.id IS NULL', $versions, $items ) ) && '' === $original->last_error, 'Legacy import race changed the global orphan census.' );
				foreach ( $lock_names as $lock_name ) {
					editorial_rehearsal_assert( 1 === (int) $original->get_var( $original->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock_name ) ) && '' === $original->last_error, 'Legacy import race left an advisory held.' );
				}
				$legacy_import_races[] = array(
					'order'  => $order,
					'target' => $descendant ? 'child' : 'root',
					'actors' => $results,
				);
				++$cases;
			}
		}
		$lms_subtitle_races = array();
		$audit_table        = editorial_rehearsal_table( 'lms_subtitle_revisions' );
		editorial_rehearsal_item_media_innodb( $original, array( $items, $versions, $audit_table ) );
		// A subtitle revision needs a host-prepared revision (ADR-0164),
		// and a prepared revision means a course references the item, which
		// deletion then refuses before any lock. This gateway-absent race can
		// no longer reach its outcomes here, so it is reported as skipped,
		// never as passed, until it is redesigned.
		$lms_subtitle_skip = editorial_rehearsal_skip_family( 'lms_subtitle_revision', 'requires a Network-prepared subtitle revision, ADR-0164; see train B' );
		foreach ( $lms_subtitle_skip ? array() : array( false, true ) as $descendant ) {
			foreach ( array( 'writer_first', 'deletion_first' ) as $order ) {
				editorial_rehearsal_assert( 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $audit_table ) ) && '' === $original->last_error, 'LMS subtitle race requires no global revision history.' );
				$total_before = (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $versions ) );
				editorial_rehearsal_assert( '' === $original->last_error, 'LMS subtitle initial version census failed.' );
				$orphans_before = (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i v LEFT JOIN %i i ON i.id = v.item_id WHERE v.item_id > 0 AND i.id IS NULL', $versions, $items ) );
				editorial_rehearsal_assert( '' === $original->last_error, 'LMS subtitle initial orphan census failed.' );
				list( $root ) = $seed();
				$target       = $root;
				if ( $descendant ) {
					list( $target ) = $seed();
					editorial_rehearsal_assert( $target > $root && 1 === $original->update( $items, array( 'parent_id' => $root ), array( 'id' => $target ) ), 'LMS subtitle child relation failed.' );
				}
				$item_preimages = array();
				foreach ( array_unique( array( $root, $target ) ) as $id ) {
					editorial_rehearsal_assert(
						false !== $original->update(
							$items,
							array(
								'language_code' => 'en',
								'lms_mode'      => 0,
								'extra_data'    => null,
							),
							array( 'id' => $id )
						),
						'LMS subtitle neutral item setup failed.'
					);
					$item_preimages[ $id ] = editorial_rehearsal_row( $items, $id );
				}
				editorial_rehearsal_assert( 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id IN (%d, %d)', $versions, $root, $target ) ) && '' === $original->last_error, 'LMS subtitle target already has versions.' );
				editorial_rehearsal_assert(
					1 === $original->insert(
						$versions,
						array(
							'item_id'             => $target,
							'author_id'           => $users['admin'],
							'file_type'           => 'text/vtt',
							'source_type'         => 'local_file',
							'source_value'        => 'protected-local://items/item_' . $target . '/subtitles/source.vtt',
							'original_filename'   => 'source.vtt',
							'language_code'       => 'en',
							'timeline_group'      => 'original',
							'version_role'        => 'subtitle',
							'variant_label'       => '',
							'is_primary'          => 1,
							'readiness_status'    => 'ready',
							'playback_compatible' => 1,
							'provider_managed'    => 1,
							'is_encrypted'        => 0,
							'source_version_id'   => null,
							'source_hash'         => hash( 'sha256', editorial_rehearsal_item_media_subtitle_bytes() ),
							'source_metadata'     => wp_json_encode( array( 'lms_upload_claim' => editorial_rehearsal_item_media_subtitle_claim() ) ),
							'date_created'        => '2026-10-03 12:00:00',
						)
					) && '' === $original->last_error && (int) $original->insert_id > 0,
					'LMS subtitle native predecessor insertion failed.'
				);
				$predecessor = (int) $original->insert_id;
				$before      = editorial_rehearsal_row( $versions, $predecessor );
				editorial_rehearsal_item_media_subtitle_predecessor( $before, $target, $users['admin'] );
				editorial_rehearsal_assert( true === ( new Free_Library_Media_Service( false ) )->assert_versions_deletable( array( $predecessor ), array_unique( array( $root, $target ) ) ), 'Real LMS subtitle deletion guards must initially allow.' );
				$results      = editorial_rehearsal_item_media_race_processes( $order, $root, $target, 'lms_subtitle_revision' );
				$by_operation = array();
				foreach ( $results as $result ) {
					$by_operation[ $result['operation'] ] = $result;
					editorial_rehearsal_assert( true === $result['repeatable_read_proved'] && true === $result['innodb_proved'] && $predecessor === $result['predecessor_id'] && true === $result['transaction_ended'], 'LMS subtitle actor native admission or file proof failed.' );
				}
				editorial_rehearsal_assert( isset( $by_operation['subtitle_revision'], $by_operation['delete'] ) && true === $results[0]['held_proved'] && true === $results[0]['lock_wait_proved'] && 'proved' === $results[0]['lock_observation'] && $results[0]['connection'] !== $results[1]['connection'], 'LMS subtitle independent native version wait was not proved.' );
				$writer     = $by_operation['subtitle_revision'];
				$delete     = $by_operation['delete'];
				$counts     = editorial_rehearsal_item_media_subtitle_counts( $original, $root, $target );
				$diagnostic = 'LMS subtitle fixed outcome failed: ' . wp_json_encode(
					array(
						'delete_code'     => $delete['result']['error_code'] ?? 'none',
						'delete_status'   => $delete['result']['status'] ?? 0,
						'delete_outcome'  => $delete['result']['outcome'] ?? 'error',
						'delete_controls' => $delete['controls'],
						'writer_code'     => $writer['result']['error_code'] ?? 'none',
						'writer_status'   => $writer['result']['status'] ?? 0,
						'writer_outcome'  => $writer['result']['outcome'] ?? 'error',
						'writer_controls' => $writer['controls'],
						'counts'          => $counts,
					)
				);
				editorial_rehearsal_assert( array() === $writer['locks'] && true === $delete['version_enumeration_proved'], $diagnostic );
				$race_outcome = 'deletion_first_tombstone';
				if ( 'writer_first' === $order && 'success' === ( $writer['result']['outcome'] ?? null ) ) {
					$race_outcome = 'committed_history';
					editorial_rehearsal_assert(
						array(
							'error_code' => 'lms_source_subtitle_revision_history_retained',
							'status'     => 409,
						) === $delete['result'] && array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $delete['controls'] && array( 'START TRANSACTION', 'COMMIT' ) === $writer['controls'] && true === $writer['predecessor_current_proved'] && false === $writer['predecessor_missing_proved'] && 'version_enumeration' === $writer['wait_location'] && 'success' === ( $writer['result']['outcome'] ?? null ) && $writer['successor_id'] > 0 && $writer['audit_id'] > 0,
						$diagnostic
					);
					editorial_rehearsal_assert( array( true, true ) === array_column( $results, 'postjoin_file_proof' ) && array( true, true ) === array_column( $results, 'local_files_proved' ), $diagnostic );
					$successor = $writer['successor_id'];
					editorial_rehearsal_assert( array( $predecessor, $successor ) === $delete['enumerated_version_ids'], 'LMS subtitle current deletion enumeration did not retain the exact audited endpoints.' );
					$audit_id = $writer['audit_id'];
					editorial_rehearsal_item_media_subtitle_revision_rows( $original, $target, $predecessor, $successor, $audit_id, $users['admin'], $before );
					foreach ( $item_preimages as $id => $preimage ) {
						editorial_rehearsal_assert( editorial_rehearsal_row( $items, $id ) === $preimage, 'LMS subtitle history refusal changed an item row.' );
					}
					$retry_db              = $connect();
					$retry_advisories      = array();
					$retry_db->before_read = static function ( $connection, string $sql ) use ( &$retry_advisories ): void {
						if ( str_starts_with( $sql, 'SELECT GET_LOCK(' ) ) {
							$retry_advisories[] = $sql;
						}
					};
					$GLOBALS['wpdb']       = $retry_db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Actual service retry must use this independent native observer connection.
					try {
						$retry = ( new Free_Library_Item_Write_Service() )->delete_item( $root );
						editorial_rehearsal_assert(
							array(
								'error_code' => 'lms_source_subtitle_revision_history_retained',
								'status'     => 409,
							) === editorial_rehearsal_error( $retry ) && array() === $retry_db->controls && array() === $retry_advisories && false === Free_Library_Transaction_State::is_active( $retry_db ),
							'Committed LMS subtitle history retry did not fail before its transaction.'
						);
						$both = ( new Free_Library_Media_Service( false ) )->assert_versions_deletable( array( $predecessor, $successor ), array( $target ) );
						editorial_rehearsal_assert(
							array(
								'error_code' => 'lms_source_subtitle_revision_history_retained',
								'status'     => 409,
							) === editorial_rehearsal_error( $both ),
							'Actual full endpoint guard did not retain revision history.'
						);
					} finally {
						$retry_db->close();
						$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the native fixture owner after the independent retry.
					}
					editorial_rehearsal_item_media_subtitle_revision_rows( $original, $target, $predecessor, $successor, $audit_id, $users['admin'], $before );
					foreach ( $item_preimages as $id => $preimage ) {
						editorial_rehearsal_assert( editorial_rehearsal_row( $items, $id ) === $preimage, 'LMS subtitle retry or full endpoint guard changed an item.' );
					}
					// Fixture cleanup only: product deletion deliberately retains this history.
					editorial_rehearsal_assert(
						1 === $original->delete(
							$audit_table,
							array(
								'id'      => $audit_id,
								'item_id' => $target,
							)
						) && 1 === $original->delete(
							$versions,
							array(
								'id'      => $successor,
								'item_id' => $target,
							)
						) && 1 === $original->delete(
							$versions,
							array(
								'id'      => $predecessor,
								'item_id' => $target,
							)
						),
						'LMS subtitle exact fixture history cleanup failed.'
					);
					foreach ( array_reverse( array_keys( $item_preimages ) ) as $id ) {
						editorial_rehearsal_assert( 1 === $original->delete( $items, array( 'id' => $id ) ), 'LMS subtitle exact fixture item cleanup failed.' );
					}
				} elseif ( 'writer_first' === $order ) {
					$race_outcome = 'atomic_deadlock_abort';
					editorial_rehearsal_assert(
						array(
							'error_code' => 'lms_source_subtitle_revision_conflict',
							'status'     => 409,
						) === $writer['result'] && array( 'START TRANSACTION', 'ROLLBACK' ) === $writer['controls'] && array(
							'affected' => -1,
							'failed'   => true,
							'error'    => 1213,
						) === $writer['predecessor_write_diagnostic'] && true === $writer['writer_atomic_abort_proved'] && true === $delete['writer_atomic_abort_observed'] && true === $delete['retained_cleanup_proved'] && true === $writer['predecessor_current_proved'] && false === $writer['predecessor_missing_proved'] && 'version_enumeration' === $writer['wait_location'] && $writer['successor_id'] > 0 && 0 === $writer['audit_id'] && array( 'outcome' => 'success' ) === $delete['result'] && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $delete['controls'] && array( $predecessor ) === $delete['enumerated_version_ids'] && ! $exists( $root ) && ! $exists( $target ),
						$diagnostic
					);
					editorial_rehearsal_assert( 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE id IN (%d, %d)', $versions, $predecessor, $writer['successor_id'] ) ) && '' === $original->last_error && 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $audit_table ) ) && '' === $original->last_error && array( true, true ) === array_column( $results, 'postjoin_file_proof' ) && array( true, true ) === array_column( $results, 'local_files_proved' ), $diagnostic );
				} else {
					editorial_rehearsal_assert(
						array( 'outcome' => 'success' ) === $delete['result'] && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $delete['controls'] && array(
							'error_code' => 'lms_source_subtitle_revision_item_mismatch',
							'status'     => 409,
						) === $writer['result'] && array( 'START TRANSACTION', 'ROLLBACK' ) === $writer['controls'] && false === $writer['predecessor_current_proved'] && false === $writer['predecessor_missing_proved'] && true === $writer['predecessor_tombstone_proved'] && true === $delete['postcommit_window_proved'] && true === $delete['retained_cleanup_proved'] && 'predecessor' === $delete['wait_location'] && 0 === $writer['successor_id'] && 0 === $writer['audit_id'] && array( $predecessor ) === $delete['enumerated_version_ids'] && ! $exists( $root ) && ! $exists( $target ),
						$diagnostic
					);
					editorial_rehearsal_assert( array( true, true ) === array_column( $results, 'postjoin_file_proof' ) && array( true, true ) === array_column( $results, 'local_files_proved' ), $diagnostic );
				}
				$lock_names = array( 'free_library_item_storage_' . $root );
				if ( $descendant ) {
					$lock_names[] = 'free_library_item_storage_' . $target;
				}
				editorial_rehearsal_assert( array_column( $delete['locks'], 'name' ) === $lock_names && array_column( $delete['locks'], 'timeout' ) === array_fill( 0, count( $lock_names ), 0 ) && array_column( $delete['locks'], 'result' ) === array_fill( 0, count( $lock_names ), '1' ), 'LMS subtitle deletion lost sorted tree advisories.' );
				foreach ( $lock_names as $name ) {
					editorial_rehearsal_assert( 1 === (int) $original->get_var( $original->prepare( 'SELECT IS_FREE_LOCK(%s)', $name ) ) && '' === $original->last_error, 'LMS subtitle race left an advisory held.' );
				}
				editorial_rehearsal_assert( 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id IN (%d, %d)', $versions, $root, $target ) ) && '' === $original->last_error && 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $audit_table ) ) && '' === $original->last_error && $total_before === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $versions ) ) && '' === $original->last_error && $orphans_before === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i v LEFT JOIN %i i ON i.id = v.item_id WHERE v.item_id > 0 AND i.id IS NULL', $versions, $items ) ) && '' === $original->last_error && false === Free_Library_Transaction_State::is_active( $original ), 'LMS subtitle fixture cleanup changed global unrelated versions or orphans.' );
				$lms_subtitle_races[] = array(
					'outcome' => $race_outcome,
					'order'   => $order,
					'target'  => $descendant ? 'child' : 'root',
					'actors'  => $results,
				);
				++$cases;
			}
		}
		$file_command_races = array();
		$seed_file_version  = static function ( int $item, string $extension, string $reference, int $primary ) use ( $original, $versions, $users ): int {
			editorial_rehearsal_assert(
				1 === $original->insert(
					$versions,
					array(
						'item_id'             => $item,
						'author_id'           => $users['admin'],
						'file_type'           => $extension,
						'source_type'         => 'local_file',
						'source_value'        => $reference,
						'source_hash'         => hash( 'sha256', 'local_file:' . $reference ),
						'is_encrypted'        => 0,
						'original_filename'   => ( $item > 0 ? 'old.' : 'stage.' ) . $extension,
						'language_code'       => 'en',
						'version_role'        => 'main',
						'timeline_group'      => 'original',
						'is_primary'          => $primary,
						'source_version_id'   => null,
						'source_metadata'     => '{}',
						'readiness_status'    => 'ready',
						'provider_managed'    => 0,
						'playback_compatible' => 1,
						'date_created'        => '2026-10-03 12:00:00',
					)
				),
				'File-command native version seed failed.'
			);
			$id = (int) $original->insert_id;
			editorial_rehearsal_assert( $id > 0, 'File-command native version identity missing.' );
			return $id;
		};
		foreach ( array( 'pdf_replace', 'epub_replace', 'epub_attach' ) as $family ) {
			$extension  = 'pdf_replace' === $family ? 'pdf' : 'epub';
			$is_replace = 'epub_attach' !== $family;
			foreach ( array( false, true ) as $descendant ) {
				foreach ( array( 'writer_first', 'deletion_first' ) as $order ) {
					list( $root ) = $seed();
					$target       = $root;
					if ( $descendant ) {
						list( $target ) = $seed();
						editorial_rehearsal_assert( $target > $root && 1 === $original->update( $items, array( 'parent_id' => $root ), array( 'id' => $target ) ), 'File-command race child relation failed.' );
					}
					foreach ( array_unique( array( $root, $target ) ) as $id ) {
						editorial_rehearsal_assert(
							false !== $original->update(
								$items,
								array(
									'content_revision' => 1,
									'language_code'    => 'en',
								),
								array( 'id' => $id )
							),
							'File-command item revision seed failed.'
						);
					}
					$old_ref      = 'free-library/item-media-race-' . $target . '/old.' . $extension;
					$stage_ref    = 'free-library/item-media-race-' . $target . '/stage.' . $extension;
					$old          = $is_replace ? $seed_file_version( $target, $extension, $old_ref, 1 ) : 0;
					$stage        = $seed_file_version( 0, $extension, $stage_ref, 0 );
					$stage_before = $version_row( $stage );
					$config       = array(
						'actor'     => $users['admin'],
						'old'       => $old,
						'stage'     => $stage,
						'revision'  => 1,
						'stage_ref' => $stage_ref,
					);
					$total_before = (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $versions ) );
					editorial_rehearsal_assert( '' === $original->last_error && false === Free_Library_Transaction_State::is_active( $original ), 'File-command race parent census or idle proof failed.' );
					$results      = editorial_rehearsal_item_media_race_processes( $order, $root, $target, $family, $config );
					$by_operation = array();
					foreach ( $results as $result ) {
						$by_operation[ $result['operation'] ] = $result;
					}
					editorial_rehearsal_assert( isset( $by_operation[ $family ], $by_operation['delete'] ) && true === $results[0]['held_proved'] && $results[0]['connection'] !== $results[1]['connection'], 'File-command independent native advisory ownership was not proved.' );
					$writer = $by_operation[ $family ];
					$delete = $by_operation['delete'];
					editorial_rehearsal_assert( 1 === $writer['local_stage_requests'] && array( 'free_library_item_storage_' . $target ) === array_column( $writer['locks'], 'name' ) && array( 5 ) === array_column( $writer['locks'], 'timeout' ) && array( '1' ) === array_column( $writer['locks'], 'result' ) && true === $writer['stage_integrity_proved'], 'Actual file-command materialization or five-second advisory proof failed.' );
					$lock_names = array( 'free_library_item_storage_' . $root );
					if ( $descendant ) {
						$lock_names[] = 'free_library_item_storage_' . $target;
					}
					$expected_timeouts = array_fill( 0, count( $lock_names ), 0 );
					editorial_rehearsal_assert( array_column( $delete['locks'], 'name' ) === $lock_names && array_column( $delete['locks'], 'timeout' ) === $expected_timeouts, 'File-command deletion did not acquire the exact sorted advisory tree.' );
					foreach ( $lock_names as $lock_name ) {
						editorial_rehearsal_assert( 1 === (int) $original->get_var( $original->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock_name ) ) && '' === $original->last_error, 'File-command actor left a shared advisory held.' );
					}
					if ( 'writer_first' === $order ) {
						$expected_lock_results = $descendant ? array( '1', '0' ) : array( '0' );
						editorial_rehearsal_assert(
							array(
								'error_code' => 'free_library_item_storage_busy',
								'status'     => 409,
							) === $delete['result'] && array() === $delete['controls'] && array_column( $delete['locks'], 'result' ) === $expected_lock_results && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $writer['controls'] && $exists( $root ) && $exists( $target ),
							'Writer-first file command or pretransaction busy refusal failed.'
						);
						$outcome          = $writer['result'];
						$expected_command = $is_replace ? 'files/replace-' . $extension : 'files/attach-epub';
						editorial_rehearsal_assert( 'success' === ( $outcome['outcome'] ?? null ) && $expected_command === $outcome['command'] && $target === $outcome['item_id'] && $stage === $outcome['version_id'] && 2 === $outcome['content_revision'] && true === $outcome['changed'] && false === $outcome['replay'] && $writer['stage_sha256'] === $outcome['verified_sha256'] && $writer['stage_bytes'] === $outcome['verified_bytes'], 'Writer-first real file-command receipt was not exact.' );
						$item_after    = editorial_rehearsal_row( $items, $target );
						$item_extra    = json_decode( (string) $item_after['extra_data'], true );
						$receipts      = $item_extra[ Free_Library_Item_File_Service::RECEIPTS_KEY ] ?? null;
						$stored        = is_array( $receipts ) && 1 === count( $receipts ) ? $receipts[0] : null;
						$stored_result = is_array( $stored ) ? ( $stored['result'] ?? null ) : null;
						editorial_rehearsal_assert( is_array( $item_extra ) && is_array( $stored ) && ( $stored['idempotency_key'] ?? null ) === 'item-media-' . $family . '-' . $stage && is_string( $stored['op_hash'] ?? null ) && 1 === preg_match( '/\A[a-f0-9]{64}\z/D', $stored['op_hash'] ) && is_array( $stored_result ) && ( $stored_result['command'] ?? null ) === $expected_command && ( $stored_result['item_id'] ?? null ) === $target && ( $stored_result[ $is_replace ? 'new_version_id' : 'version_id' ] ?? null ) === $stage && ( $stored_result['content_revision'] ?? null ) === 2 && ( $stored_result['expected_revision'] ?? null ) === 2 && true === ( $stored_result['changed'] ?? null ) && ( $stored_result['verified_sha256'] ?? null ) === $writer['stage_sha256'] && ( $stored_result['verified_bytes'] ?? null ) === $writer['stage_bytes'] && ( ! $is_replace || ( $stored_result['old_version_id'] ?? null ) === $old ), 'Current native item readback did not preserve its exact stored command receipt.' );
						$attached = $version_row( $stage );
						editorial_rehearsal_assert( 2 === (int) $item_after['content_revision'] && $target === (int) $attached['item_id'] && $users['admin'] === (int) $attached['author_id'] && $extension === $attached['file_type'] && 'local_file' === $attached['source_type'] && $stage_ref === $attached['source_value'] && hash( 'sha256', 'local_file:' . $stage_ref ) === $attached['source_hash'] && 0 === (int) $attached['is_encrypted'] && 0 === (int) $attached['provider_managed'] && 'ready' === $attached['readiness_status'] && 'main' === $attached['version_role'] && 'en' === $attached['language_code'] && 'original' === $attached['timeline_group'] && ( $is_replace ? 1 : 0 ) === (int) $attached['is_primary'] && ( $is_replace ? $old === (int) $attached['source_version_id'] : null === $attached['source_version_id'] ), 'Current native attachment readback did not prove exact persisted stage identity or lineage.' );
						$metadata = json_decode( (string) $attached['source_metadata'], true );
						$verified = $metadata[ $extension . '_verified_receipt' ] ?? null;
						$marker   = $metadata[ $is_replace ? $extension . '_replacement' : 'epub_attach' ] ?? null;
						editorial_rehearsal_assert( is_array( $metadata ) && is_array( $verified ) && is_array( $marker ) && ( $verified['sha256'] ?? null ) === $writer['stage_sha256'] && ( $verified['bytes'] ?? null ) === $writer['stage_bytes'] && ( $marker['verified_sha256'] ?? null ) === $writer['stage_sha256'] && ( $marker['verified_bytes'] ?? null ) === $writer['stage_bytes'] && ( $marker['idempotency_key'] ?? null ) === 'item-media-' . $family . '-' . $stage, 'Current native version metadata did not persist the exact verified plaintext receipt.' );
						if ( $is_replace ) {
							$old_after    = $version_row( $old );
							$old_metadata = json_decode( (string) $old_after['source_metadata'], true );
							editorial_rehearsal_assert( ( $marker['replaces'] ?? null ) === $old && ( $marker['replaced_by_actor'] ?? null ) === $users['admin'] && $target === (int) $old_after['item_id'] && 0 === (int) $old_after['is_primary'] && 'ready' === $old_after['readiness_status'] && $old_ref === $old_after['source_value'] && hash( 'sha256', 'local_file:' . $old_ref ) === $old_after['source_hash'] && ( $old_metadata[ $extension . '_replacement' ]['replaced_by'] ?? null ) === $stage, 'Current replacement predecessor marker or retained primary demotion failed.' );
						} else {
							editorial_rehearsal_assert( ( $marker['attached_to_item'] ?? null ) === $target && ( $marker['attached_by_actor'] ?? null ) === $users['admin'], 'Current EPUB attachment marker did not preserve its item and actor.' );
						}
						$attached_count = (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id IN (%d, %d)', $versions, $root, $target ) );
						editorial_rehearsal_assert( ( $is_replace ? 2 : 1 ) === $attached_count && '' === $original->last_error && true === ( new Free_Library_Item_Write_Service() )->delete_item( $root ), 'Writer-first actual deletion retry failed to remove the exact version set.' );
						$expected_total = $total_before - ( $is_replace ? 2 : 1 );
					} else {
						$expected_lock_results = array_fill( 0, count( $lock_names ), '1' );
						editorial_rehearsal_assert(
							true === $results[0]['lock_wait_proved'] && 'proved' === $results[0]['lock_observation'] && array( 'outcome' => 'success' ) === $delete['result'] && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $delete['controls'] && array_column( $delete['locks'], 'result' ) === $expected_lock_results && array(
								'error_code' => 'rest_item_not_found',
								'status'     => 404,
							) === $writer['result'] && array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $writer['controls'] && $stage_before === $version_row( $stage ),
							'Deletion-first actual file command did not roll back absent authority and retain the exact original stage.'
						);
						$expected_total = $total_before - ( $is_replace ? 1 : 0 );
					}
					editorial_rehearsal_assert( ! $exists( $root ) && ! $exists( $target ) && 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id IN (%d, %d)', $versions, $root, $target ) ) && '' === $original->last_error && ( 0 === $old || 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $versions, $old ) ) ) && '' === $original->last_error && ( 'deletion_first' === $order || 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $versions, $stage ) ) ) && '' === $original->last_error && (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $versions ) ) === $expected_total && '' === $original->last_error && false === Free_Library_Transaction_State::is_active( $original ), 'File-command race left a target, orphan, unexpected version or transaction.' );
					foreach ( $lock_names as $lock_name ) {
						editorial_rehearsal_assert( 1 === (int) $original->get_var( $original->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock_name ) ) && '' === $original->last_error, 'File-command deletion retry left a shared advisory held.' );
					}
					$file_command_races[] = array(
						'family'                    => $family,
						'order'                     => $order,
						'target'                    => $descendant ? 'child' : 'root',
						'persisted_readback_proved' => 'writer_first' === $order,
						'unchanged_stage_proved'    => 'deletion_first' === $order,
						'actors'                    => $results,
					);
					++$cases;
				}
			}
		}
		$owned_projection_guard = editorial_rehearsal_owned_projection_deletion_guard( $users, $seed );
		$cases                 += count( $owned_projection_guard );

		$linked_projection_current_identity = editorial_rehearsal_linked_projection_current_identity( $users, $seed );
		$cases                             += count( $linked_projection_current_identity );

		$cover_cancellation_transactions = editorial_rehearsal_cover_cancellation_transactions( $users, $seed, $connect );
		$cases                          += $cover_cancellation_transactions['cases'];

		$managed_path_admission = editorial_rehearsal_managed_path_admission( $users, $seed );
		$cases                 += $managed_path_admission['cases'];

		$cover_copy_compensation = editorial_rehearsal_cover_copy_compensation( $users, $seed );
		$cases                  += $cover_copy_compensation['cases'];

		$cleanup_completion_admission = array();
		foreach ( array(
			'completed_without_ids'  => true,
			'boolean_cleanup_member' => array( true ),
		) as $case => $completion ) {
			list( $id ) = $seed( false );
			$item       = editorial_rehearsal_row( $items, $id );
			editorial_rehearsal_assert( 0 === (int) ( $item['thumbnail_id'] ?? 0 ) && 0 === (int) ( $item['og_thumbnail_id'] ?? 0 ), 'Cleanup completion fixture requires a metadata-only item.' );
			$db = $connect();
			try {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Select the explicitly owned native connection for this disposable case.
				$GLOBALS['wpdb'] = $db;
				// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The native fixture supplies two finite recording injectors without physical finalization.
				$media  = new class( $completion ) extends Free_Library_Media_Service {
					/**
					 * Selected native-case completion value.
					 *
					 * @var mixed
					 */
					private $completion;
					/**
					 * Recorded finalizer dispatches.
					 *
					 * @var list<array<array-key,mixed>>
					 */
					public array $finalizations = array();
					/**
					 * Initialize only passive storage and the selected completion.
					 *
					 * @param mixed $completion Fixed native-case value.
					 */
					public function __construct( $completion ) {
						parent::__construct( false );
						$this->completion = $completion;
					}
					/**
					 * Return the fixed result inside the actual borrowed transaction.
					 *
					 * @param int  $item_id Current synthetic item identity.
					 * @param bool $defer_physical_cleanup Whether the writer owns completion.
					 * @return mixed Fixed completion or malformed ID list.
					 */
					public function delete_all_media_for_item( $item_id, $defer_physical_cleanup = false ) {
						editorial_rehearsal_assert( $item_id > 0 && true === $defer_physical_cleanup && true === Free_Library_Transaction_State::is_active( $GLOBALS['wpdb'] ), 'Cleanup completion must execute within the borrowed native transaction.' );
						return $this->completion;
					}
					/**
					 * Record an unexpected dispatch without invoking physical cleanup.
					 *
					 * @param array<array-key,mixed> $version_ids Requested cleanup identities.
					 * @return true
					 */
					public function finalize_pending_deletions( $version_ids = array() ) {
						$this->finalizations[] = $version_ids;
						return true;
					}
				};
				$writer = new class( $media ) extends Free_Library_Item_Write_Service {
					/**
					 * Keep the actual writer with one explicit recording media service.
					 *
					 * @param Free_Library_Media_Service $media Native-case media service.
					 */
					public function __construct( Free_Library_Media_Service $media ) {
						parent::__construct();
						$this->media_service = $media;
					}
				};
				// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
				$result = $writer->delete_item( $id );
				if ( true === $completion ) {
					editorial_rehearsal_assert( true === $result && ! $exists( $id ), 'A completed acknowledgement must commit primary deletion without inventing cleanup identities.' );
				} else {
					editorial_rehearsal_assert( is_wp_error( $result ) && 'library_item_delete_cleanup_invalid' === $result->get_error_code() && array( 'status' => 500 ) === $result->get_error_data() && $exists( $id ), 'A boolean cleanup member must refuse and retain the native item row.' );
				}
				editorial_rehearsal_assert( array() === $media->finalizations && false === Free_Library_Transaction_State::is_active( $db ), 'Cleanup completion admission must leave the native connection idle and dispatch no physical finalizer.' );
				$cleanup_completion_admission[ $case ] = array(
					'primary_deleted' => ! $exists( $id ),
					'finalizer_calls' => count( $media->finalizations ),
				);
				++$cases;
			} finally {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the independent fixture observer before owned-connection cleanup.
				$GLOBALS['wpdb'] = $original;
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				$db->close();
			}
		}
	} finally {
		try {
			if ( $created_translations_table || $owned_legacy_rows ) {
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $original ), 'Historical translation cleanup requires the idle fixture connection.' );
				if ( $created_translations_table ) {
					editorial_rehearsal_assert( true === $original->query( $original->prepare( 'DROP TABLE %i', $translations ) ) && '' === $original->last_error, 'Owned historical translation table cleanup failed.' );
				} else {
					foreach ( $owned_legacy_rows as $legacy_id => $target ) {
						$removed = $original->delete(
							$translations,
							array(
								'id'      => $legacy_id,
								'item_id' => $target,
							)
						);
						editorial_rehearsal_assert( 1 === $removed && '' === $original->last_error, 'Owned historical translation row cleanup failed.' );
					}
				}
			}
		} finally {
			$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the bootstrap owner after scoped historical cleanup.
			wp_set_current_user( $previous_user );
		}
	}

	return array(
		'cases'                                => $cases,
		'owned_projection_guard'               => $owned_projection_guard,
		'linked_projection_current_identity'   => $linked_projection_current_identity,
		'cover_cancellation_transactions'      => $cover_cancellation_transactions,
		'managed_path_admission'               => $managed_path_admission,
		'cover_copy_compensation'              => $cover_copy_compensation,
		'cleanup_completion_admission'         => $cleanup_completion_admission,
		'real_wpdb'                            => true,
		'root_and_child_owned'                 => true,
		'full_form_child_caller'               => true,
		'caller_transaction_retained'          => true,
		'commit_failure_rows_restored'         => true,
		'session_chaining_refused'             => true,
		'current_media_snapshot'               => true,
		'current_item_and_child_snapshot'      => true,
		'ordinary_attachment_both_orders'      => true,
		'descendant_attachment_both_orders'    => true,
		'hierarchy_drift_refused'              => true,
		'reentrant_storage_lock_retained'      => true,
		'attachment_races'                     => $attachment_races,
		'legacy_import_attachment_both_orders' => true,
		'legacy_import_descendant_both_orders' => true,
		'legacy_import_races'                  => $legacy_import_races,
		'file_command_attachment_both_orders'  => true,
		'file_command_descendant_both_orders'  => true,
		'file_command_races'                   => $file_command_races,
		'lms_subtitle_attachment_both_orders'  => ! $lms_subtitle_skip,
		'lms_subtitle_descendant_both_orders'  => ! $lms_subtitle_skip,
		'lms_subtitle_races'                   => $lms_subtitle_races,
		'local_filesystem'                     => true,
		'provider_io'                          => false,
		'concurrent_attachment_race_closed'    => false,
		'whole_form_atomic'                    => false,
	);
}

/**
 * Refuse new permanent image pointers without taking the caller's transaction.
 *
 * @param array    $users Disposable WordPress principals.
 * @param callable $seed  Existing neutral item seed.
 * @return array Finite receipts without database content or physical paths.
 */
function editorial_rehearsal_managed_path_admission( array $users, callable $seed ): array {
	global $wpdb;
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Install only disposable actor connections and restore the original in finally.
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Only this native observer declaration shares the retained fixture file.
	/** Observe all attempted mutating statements on the actual actor connection. */
	final class Editorial_Managed_Path_Admission_DB extends wpdb {
		// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

		/**
		 * Transaction controls attempted during the service invocation.
		 *
		 * @var string[]
		 */
		public array $controls = array();

		/**
		 * Number of attempted DML/DDL statements during the service invocation.
		 *
		 * @var int
		 */
		public int $mutations = 0;

		/**
		 * Preserve native results while counting every mutating statement.
		 *
		 * @param string $query SQL statement.
		 * @return int|bool Native result.
		 */
		public function query( $query ) {
			if ( preg_match( '/^\s*(START TRANSACTION|COMMIT|ROLLBACK)\b/i', (string) $query ) ) {
				$this->controls[] = trim( (string) $query );
			}
			if ( preg_match( '/^\s*(INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|RENAME)\b/i', (string) $query ) ) {
				++$this->mutations;
			}
			return parent::query( $query );
		}
	}

	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$items         = editorial_rehearsal_table( 'items' );
	$authors       = editorial_rehearsal_table( 'authors' );
	$aliases       = editorial_rehearsal_table( 'author_aliases' );
	$owned_authors = array();
	$receipts      = array();
	$hooks         = 0;
	$upload_root   = sys_get_temp_dir() . '/free-library-managed-path-' . bin2hex( random_bytes( 6 ) );
	editorial_rehearsal_assert( wp_mkdir_p( $upload_root . '/free-library/fixture' ), 'Managed-path fixture root creation failed.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict only the newly created private disposable root.
	editorial_rehearsal_assert( chmod( $upload_root, 0700 ), 'Managed-path fixture root protection failed.' );
	$upload_filter = static function ( array $uploads ) use ( $upload_root ): array {
		$uploads['basedir'] = $upload_root;
		$uploads['path']    = $upload_root;
		$uploads['baseurl'] = 'https://editorial-command-rehearsal.invalid/managed-path';
		$uploads['url']     = $uploads['baseurl'];
		$uploads['subdir']  = '';
		$uploads['error']   = false;
		return $uploads;
	};
	$hook_observer = static function () use ( &$hooks ): void {
		++$hooks;
	};
	$snapshot      = static function ( wpdb $db ) use ( $items, $authors, $aliases ): array {
		$tables = array(
			$items,
			editorial_rehearsal_table( 'item_versions' ),
			editorial_rehearsal_table( 'item_author_relationships' ),
			editorial_rehearsal_table( 'term_relationships' ),
			editorial_rehearsal_table( 'collection_relationships' ),
			$authors,
			$aliases,
			$db->posts,
			$db->postmeta,
			$db->options,
			$db->usermeta,
		);
		$result = array();
		$count  = 0;
		foreach ( $tables as $table ) {
			$rows = $db->get_results( $db->prepare( 'SELECT * FROM %i ORDER BY 1, 2 LIMIT 10001', $table ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows ) && '' === $db->last_error, 'Managed-path native snapshot failed.' );
			$count += count( $rows );
			editorial_rehearsal_assert( $count <= 10000, 'Managed-path native snapshot exceeded its finite row envelope.' );
			$result[ $table ] = $rows;
		}
		return $result;
	};
	$file_snapshot = static function () use ( $upload_root ): array {
		$result  = array();
		$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $upload_root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST );
		foreach ( $entries as $entry ) {
			editorial_rehearsal_assert( count( $result ) < 128 && ! $entry->isLink(), 'Managed-path file snapshot exceeded its owned envelope.' );
			$key            = substr( $entry->getPathname(), strlen( $upload_root ) + 1 );
			$result[ $key ] = $entry->isDir() ? 'directory' : hash_file( 'sha256', $entry->getPathname() );
			editorial_rehearsal_assert( false !== $result[ $key ], 'Managed-path fixture hash failed.' );
		}
		ksort( $result );
		return $result;
	};
	add_filter( 'upload_dir', $upload_filter, 100 );
	add_action( 'free_library_author_created', $hook_observer );
	add_action( 'free_library_author_updated', $hook_observer );
	try {
		wp_set_current_user( $users['admin'] );
		list( $donor ) = $seed( false );
		$donor_path    = 'free-library/fixture/donor-cover.png';
		$donor_file    = $upload_root . '/' . $donor_path;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode one fixed 68-byte backend PNG; no rendered-image claim.
		$bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=', true );
		editorial_rehearsal_assert( is_string( $bytes ) && 68 === strlen( $bytes ), 'Managed-path backend bytes are invalid.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only fixed synthetic bytes inside the owned disposable root.
		editorial_rehearsal_assert( strlen( $bytes ) === file_put_contents( $donor_file, $bytes, LOCK_EX ), 'Managed-path donor bytes could not be staged.' );
		editorial_rehearsal_assert( 1 === $original->update( $items, array( 'thumbnail_path' => $donor_path ), array( 'id' => $donor ) ), 'Managed-path donor pointer setup failed.' );
		foreach ( array( 'item', 'author' ) as $family ) {
			foreach ( array( 'create', 'update' ) as $operation ) {
				foreach ( array( false, true ) as $borrowed ) {
					list( $sentinel ) = $seed( false );
					$target           = 0;
					$payload          = array(
						'name'       => 'Managed path admission author',
						'type'       => 'custom',
						'photo_path' => $donor_path,
						'photo_id'   => 9,
						'aliases'    => array( array( 'name' => 'Must not persist' ) ),
					);
					if ( 'item' === $family ) {
						$payload = array(
							'title'          => 'Managed path admission item',
							'thumbnail_path' => $donor_path,
							'thumbnail_id'   => 9,
						);
						if ( 'update' === $operation ) {
							list( $target ) = $seed( false );
							editorial_rehearsal_assert( 1 === $original->update( $items, array( 'thumbnail_path' => 'free-library/fixture/own-cover.jpg' ), array( 'id' => $target ) ), 'Managed-path target pointer setup failed.' );
							$payload['expected_revision'] = (int) $original->get_var( $original->prepare( 'SELECT content_revision FROM %i WHERE id = %d', $items, $target ) );
							editorial_rehearsal_assert( '' === $original->last_error, 'Managed-path target revision read failed.' );
						}
					} elseif ( 'update' === $operation ) {
						$slug                     = 'managed-path-author-' . bin2hex( random_bytes( 6 ) );
						$target                   = editorial_rehearsal_author( 'Managed path retained author', $slug, 'custom' );
						$owned_authors[ $target ] = $slug;
						editorial_rehearsal_assert( 1 === $original->update( $authors, array( 'photo_path' => 'free-library/fixture/own-photo.jpg' ), array( 'id' => $target ) ), 'Managed-path author pointer setup failed.' );
						$payload['author_id'] = $target;
					}
					$observer_before = $snapshot( $original );
					$files_before    = $file_snapshot();
					$db              = new Editorial_Managed_Path_Admission_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
					$db->set_prefix( $original->prefix );
					$db->suppress_errors( true );
					$GLOBALS['wpdb'] = $db;
					try {
						editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Managed-path actor is not initially idle.' );
						if ( $borrowed ) {
							editorial_rehearsal_assert( false !== $db->query( 'START TRANSACTION' ) && '' === $db->last_error, 'Managed-path caller transaction could not start.' );
							editorial_rehearsal_assert( 1 === $db->update( $items, array( 'title' => 'Managed path caller sentinel' ), array( 'id' => $sentinel ) ), 'Managed-path caller sentinel could not be staged.' );
						}
						$caller_before = $snapshot( $db );
						$db->controls  = array();
						$db->mutations = 0;
						$hooks         = 0;
						if ( 'item' === $family ) {
							$service = new Free_Library_Item_Write_Service();
							$result  = 'create' === $operation ? $service->create_item( $payload ) : $service->update_item( $target, $payload );
						} else {
							$result = ( new Free_Library_Author_Service() )->save_author_details( $payload );
						}
						$code = 'item' === $family ? 'rest_cover_path_invalid' : 'rest_author_photo_path_invalid';
						editorial_rehearsal_assert( is_wp_error( $result ) && array( $code ) === $result->get_error_codes() && array( 'status' => 400 ) === $result->get_error_data(), 'Managed-path writer did not return its finite refusal.' );
						editorial_rehearsal_assert( array() === $db->controls && 0 === $db->mutations && 0 === $hooks && Free_Library_Transaction_State::is_active( $db ) === $borrowed, 'Managed-path refusal changed transaction ownership, database rows or hooks.' );
						editorial_rehearsal_assert( $caller_before === $snapshot( $db ) && $observer_before === $snapshot( $original ) && $files_before === $file_snapshot(), 'Managed-path refusal changed actor/observer preimages or owned files.' );
						if ( $borrowed ) {
							editorial_rehearsal_assert( false !== $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $db->last_error, 'Managed-path caller rollback failed.' );
						}
						editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && $observer_before === $snapshot( $db ) && $observer_before === $snapshot( $original ), 'Managed-path caller rollback did not restore the committed preimage.' );
						$receipts[] = array(
							'family'                => $family,
							'operation'             => $operation,
							'borrowed'              => $borrowed,
							'error_code'            => $code,
							'status'                => 400,
							'zero_mutations'        => true,
							'caller_preserved'      => true,
							'owned_files_preserved' => true,
						);
					} finally {
						if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
							$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
						}
						$db->close();
						$GLOBALS['wpdb'] = $original;
					}
				}
			}
		}
		editorial_rehearsal_assert( 8 === count( $receipts ), 'Managed-path refusal receipt count changed.' );
	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
		remove_action( 'free_library_author_created', $hook_observer );
		remove_action( 'free_library_author_updated', $hook_observer );
		remove_filter( 'upload_dir', $upload_filter, 100 );
		foreach ( $owned_authors as $id => $slug ) {
			$stored = $original->get_row( $original->prepare( 'SELECT id, slug FROM %i WHERE id = %d', $authors, $id ), ARRAY_A );
			editorial_rehearsal_assert( '' === $original->last_error && is_array( $stored ) && (int) $stored['id'] === $id && $stored['slug'] === $slug, 'Managed-path author cleanup ownership is uncertain.' );
			editorial_rehearsal_assert( false !== $original->delete( $aliases, array( 'author_id' => $id ) ) && '' === $original->last_error, 'Managed-path alias cleanup failed.' );
			editorial_rehearsal_assert(
				1 === $original->delete(
					$authors,
					array(
						'id'   => $id,
						'slug' => $slug,
					)
				) && '' === $original->last_error,
				'Managed-path author cleanup failed.'
			);
		}
		$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $upload_root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		$count   = 0;
		foreach ( $entries as $entry ) {
			editorial_rehearsal_assert( ++$count < 128 && ! $entry->isLink(), 'Managed-path cleanup exceeded its owned envelope.' );
			if ( $entry->isDir() ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only directories beneath this fixture's new private root.
				editorial_rehearsal_assert( rmdir( $entry->getPathname() ), 'Managed-path directory cleanup failed.' );
			} else {
				wp_delete_file( $entry->getPathname() );
				editorial_rehearsal_assert( ! file_exists( $entry->getPathname() ), 'Managed-path file cleanup failed.' );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only the exact newly created fixture root.
		editorial_rehearsal_assert( rmdir( $upload_root ), 'Managed-path root cleanup failed.' );
	}
	// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	return array(
		'cases'                             => count( $receipts ),
		'receipts'                          => $receipts,
		'real_wpdb'                         => true,
		'provider_io'                       => false,
		'all_reference_writers_coordinated' => false,
	);
}
/**
 * Prove native cover-migration and staged-cancellation transaction ownership.
 *
 * @param array    $users Disposable WordPress principals.
 * @param callable $seed Existing neutral item seed.
 * @param callable $connect Fresh native observer connection factory.
 * @return array Finite transaction receipts without paths or source content.
 */
function editorial_rehearsal_cover_cancellation_transactions( array $users, callable $seed, callable $connect ): array {
	global $wpdb;
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- This native fixture installs supplied connections and restores the original in finally.
	$original              = $wpdb;
	$previous_user         = get_current_user_id();
	$items                 = editorial_rehearsal_table( 'items' );
	$versions              = editorial_rehearsal_table( 'item_versions' );
	$relationships         = editorial_rehearsal_table( 'term_relationships' );
	$posts                 = $original->posts;
	$postmeta              = $original->postmeta;
	$options               = $original->options;
	$admin                 = (int) $users['admin'];
	$fixture_files         = array();
	$attachment_id         = 0;
	$cases                 = 0;
	$cover_refusals        = array();
	$cancellation_refusals = array();
	$healthy_controls      = array();
	$option_name           = 'free_library_cover_derivative_queue';

	$upload_root = sys_get_temp_dir() . '/free-library-cover-ownership-' . bin2hex( random_bytes( 6 ) );
	editorial_rehearsal_assert( wp_mkdir_p( $upload_root ), 'Owned upload fixture root could not be created.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Protect only this owned disposable CLI upload root.
	editorial_rehearsal_assert( chmod( $upload_root, 0700 ), 'Owned upload fixture root could not be protected.' );
	$upload_filter = static function ( array $uploads ) use ( $upload_root ): array {
		$uploads['basedir'] = $upload_root;
		$uploads['path']    = $upload_root;
		$uploads['baseurl'] = 'https://editorial-command-rehearsal.invalid/owned-uploads';
		$uploads['url']     = $uploads['baseurl'];
		$uploads['subdir']  = '';
		$uploads['error']   = false;
		return $uploads;
	};
	add_filter( 'upload_dir', $upload_filter, 100 );

	$raw_queue        = static function () use ( $original, $options, $option_name ): array {
		$row = $original->get_row(
			$original->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $options, $option_name ),
			ARRAY_A
		);
		editorial_rehearsal_assert( '' === $original->last_error && ( null === $row || ( is_array( $row ) && isset( $row['option_value'] ) ) ), 'Raw cover derivative option read failed.' );
		return is_array( $row ) ? array(
			'present' => true,
			'value'   => (string) $row['option_value'],
		) : array(
			'present' => false,
			'value'   => null,
		);
	};
	$count_rows       = static function ( string $table ) use ( $original ): int {
		$count = $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		editorial_rehearsal_assert( is_numeric( $count ) && '' === $original->last_error, 'Native table census failed.' );
		return (int) $count;
	};
	$attachment_rows  = static function ( int $id, bool $allow_absent = false ) use ( $original, $posts, $postmeta ): array {
		if ( $id < 1 ) {
			return array(
				'post' => null,
				'meta' => array(),
			);
		}
		$post = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE ID = %d', $posts, $id ), ARRAY_A );
		editorial_rehearsal_assert( '' === $original->last_error && ( is_array( $post ) || ( $allow_absent && null === $post ) ), 'Native attachment post observation failed.' );
		$meta = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE post_id = %d ORDER BY meta_id ASC', $postmeta, $id ), ARRAY_A );
		editorial_rehearsal_assert( '' === $original->last_error && is_array( $meta ), 'Native attachment meta observation failed.' );
		if ( is_array( $post ) ) {
			editorial_rehearsal_assert( count( $meta ) > 0, 'Seeded attachment has no native metadata rows.' );
		}
		if ( null === $post ) {
			editorial_rehearsal_assert( array() === $meta, 'Missing attachment retained native metadata.' );
		}
		return array(
			'post' => is_array( $post ) ? $post : null,
			'meta' => $meta,
		);
	};
	$snapshot         = static function ( int $item_id, int $version_id, int $unrelated_version_id, int $attachment, bool $allow_missing_version = false, bool $allow_missing_attachment = false ) use ( $count_rows, $items, $versions, $relationships, $attachment_rows, $raw_queue, $original, $posts ): array {
		$item               = null;
		$item_relationships = array();
		if ( $item_id > 0 ) {
			$item = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
			editorial_rehearsal_assert( '' === $original->last_error && is_array( $item ), 'Required native item row observation failed.' );
			$item_relationships = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY term_id ASC', $relationships, $item_id ), ARRAY_A );
			editorial_rehearsal_assert( '' === $original->last_error && is_array( $item_relationships ), 'Native item relationship observation failed.' );
		}
		$version = null;
		if ( $version_id > 0 ) {
			$version = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $version_id ), ARRAY_A );
			editorial_rehearsal_assert( '' === $original->last_error && ( is_array( $version ) || ( $allow_missing_version && null === $version ) ), 'Native target version row observation failed.' );
		}
		$unrelated = null;
		if ( $unrelated_version_id > 0 ) {
			$unrelated = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $unrelated_version_id ), ARRAY_A );
			editorial_rehearsal_assert( '' === $original->last_error && is_array( $unrelated ), 'Required unrelated tombstone observation failed.' );
		}
		$attachment_snapshot = $attachment_rows( $attachment, $allow_missing_attachment );
		$attachment_count    = $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE post_type = %s', $posts, 'attachment' ) );
		editorial_rehearsal_assert( is_numeric( $attachment_count ) && '' === $original->last_error, 'Native attachment census failed.' );
		return array(
			'census'        => array(
				'items'         => $count_rows( $items ),
				'versions'      => $count_rows( $versions ),
				'relationships' => $count_rows( $relationships ),
				'attachments'   => (int) $attachment_count,
			),
			'item'          => is_array( $item ) ? $item : null,
			'relationships' => $item_relationships,
			'version'       => is_array( $version ) ? $version : null,
			'unrelated'     => is_array( $unrelated ) ? $unrelated : null,
			'attachment'    => $attachment_snapshot,
			'queue'         => $raw_queue(),
		);
	};
	$make_file        = static function ( string $directory, string $label, bool $preview_owned = true ) use ( $admin, &$fixture_files ): array {
		$uploads = wp_upload_dir( null, false );
		editorial_rehearsal_assert( is_array( $uploads ) && empty( $uploads['error'] ) && ! empty( $uploads['basedir'] ), 'Disposable upload root is unavailable.' );
		$relative_directory = 'free-library/' . $directory;
		$absolute_directory = trailingslashit( $uploads['basedir'] ) . $relative_directory;
		editorial_rehearsal_assert( wp_mkdir_p( $absolute_directory ), 'Disposable fixture directory could not be created.' );
		$owner_prefix = $preview_owned ? 'u' . $admin . '-' . wp_generate_password( 12, false, false ) . '-' : '';
		$basename     = $owner_prefix . sanitize_key( $label ) . '-' . bin2hex( random_bytes( 6 ) ) . '.png';
		$absolute     = trailingslashit( $absolute_directory ) . $basename;
		$reference    = $relative_directory . '/' . $basename;
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode only the parent-verified 68-byte constant PNG used as a backend copy fixture.
		$bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=', true );
		editorial_rehearsal_assert( is_string( $bytes ) && strlen( $bytes ) < 256, 'Bounded local PNG fixture could not be decoded.' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only the bounded backend PNG fixture under the disposable uploads root.
		$written = file_put_contents( $absolute, $bytes, LOCK_EX );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict the disposable backend fixture to owner read/write access.
		$secured = chmod( $absolute, 0600 );
		editorial_rehearsal_assert( strlen( $bytes ) === $written && true === $secured && 0600 === ( fileperms( $absolute ) & 0777 ), 'Disposable PNG fixture was not written with private permissions.' );
		$fixture_files[] = $absolute;
		return array(
			'absolute'  => $absolute,
			'reference' => $reference,
			'sha256'    => hash( 'sha256', $bytes ),
			'bytes'     => strlen( $bytes ),
		);
	};
	$insert_version   = static function ( array $row ) use ( $original, $versions ): int {
		editorial_rehearsal_assert( 1 === $original->insert( $versions, $row ), 'Synthetic staged version setup failed.' );
		return (int) $original->insert_id;
	};
	$local_version    = static function ( string $reference, int $author_id ) use ( $insert_version ): int {
		return $insert_version(
			array(
				'item_id'             => 0,
				'author_id'           => $author_id,
				'file_type'           => 'image/png',
				'source_type'         => 'local_file',
				'source_value'        => $reference,
				'is_encrypted'        => 0,
				'original_filename'   => basename( $reference ),
				'language_code'       => 'en',
				'variant_label'       => '',
				'version_role'        => 'main',
				'is_primary'          => 0,
				'timeline_group'      => 'original',
				'source_version_id'   => null,
				'source_metadata'     => '{}',
				'readiness_status'    => 'ready',
				'playback_compatible' => 0,
				'provider_managed'    => 1,
				'source_hash'         => hash( 'sha256', 'local_file:' . $reference ),
				'date_created'        => current_time( 'mysql' ),
			)
		);
	};
	$pending_sentinel = static function () use ( $insert_version ): int {
		return $insert_version(
			array(
				'item_id'             => 0,
				'author_id'           => 0,
				'file_type'           => 'video',
				'source_type'         => 'youtube',
				'source_value'        => 'AbCdEfGhI_1',
				'is_encrypted'        => 0,
				'original_filename'   => null,
				'language_code'       => 'en',
				'variant_label'       => '',
				'version_role'        => 'main',
				'is_primary'          => 0,
				'timeline_group'      => 'original',
				'source_version_id'   => null,
				'source_metadata'     => wp_json_encode( array( 'delete_pending' => array( 'requested_item_id' => PHP_INT_MAX ) ) ),
				'readiness_status'    => 'pending_delete',
				'playback_compatible' => 0,
				'provider_managed'    => 0,
				'source_hash'         => hash( 'sha256', 'youtube:AbCdEfGhI_1' ),
				'date_created'        => current_time( 'mysql' ),
			)
		);
	};

	try {
		wp_set_current_user( $admin );
		editorial_rehearsal_assert( ! function_exists( 'bp_activity_delete' ) && ! class_exists( 'IARF_LMS_Library_Gateway' ) && ! class_exists( 'IARF_LMS_Library_Authoring_Gateway' ), 'Cover fixture requires the neutral host.' );
		$cover_stage_refusal = $make_file( 'temp', 'cover-refusal' );
		$attachment_file     = $make_file( 'temp', 'cover-attachment' );
		$cancel_stage_file   = $make_file( 'temp', 'cancel-refusal' );
		$cancel_success_file = $make_file( 'temp', 'cancel-success' );
		$managed_cover_file  = $make_file( 'cover-cancellation-managed', 'managed-cover', false );
		$attachment_id       = wp_insert_attachment(
			array(
				'post_mime_type' => 'image/png',
				'post_title'     => 'Native transaction fixture attachment',
				'post_status'    => 'inherit',
				'post_author'    => $admin,
			),
			$attachment_file['absolute'],
			0,
			true
		);
		editorial_rehearsal_assert( is_int( $attachment_id ) && $attachment_id > 0 && get_attached_file( $attachment_id, true ) === $attachment_file['absolute'], 'Native fixture attachment setup failed.' );

		$cover_families = array( 'create_staged', 'update_staged', 'create_attachment', 'update_attachment' );
		$modes          = array( 'active', 'unknown_idle', 'unknown_active' );
		foreach ( $cover_families as $family ) {
			foreach ( $modes as $mode ) {
				list( $item_id ) = $seed( false );
				$item_before     = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
				editorial_rehearsal_assert( is_array( $item_before ), 'Cover refusal seed item is missing.' );
				$before             = $snapshot( $item_id, 0, 0, $attachment_id );
				$file               = false !== strpos( $family, 'staged' ) ? $cover_stage_refusal : $attachment_file;
				$source_hash_before = hash_file( 'sha256', $file['absolute'] );
				editorial_rehearsal_assert( is_string( $source_hash_before ) && hash_equals( $file['sha256'], $source_hash_before ), 'Cover source fixture changed before refusal.' );
				$payload = array(
					'title'      => 'Native cover refusal ' . bin2hex( random_bytes( 6 ) ),
					'status'     => 'publish',
					'visibility' => 'public',
				);
				if ( false !== strpos( $family, 'staged' ) ) {
					$payload['thumbnail_path'] = $cover_stage_refusal['reference'];
				} else {
					$payload['thumbnail_id'] = $attachment_id;
				}
				if ( 0 === strpos( $family, 'update_' ) ) {
					$payload['expected_revision'] = (int) $item_before['content_revision'];
				}
				$db                  = $connect();
				$GLOBALS['wpdb']     = $db;
				$active              = in_array( $mode, array( 'active', 'unknown_active' ), true );
				$sentinel_title      = 'Caller sentinel ' . bin2hex( random_bytes( 6 ) );
				$transaction_started = false;
				try {
					$service = new Free_Library_Item_Write_Service();
					if ( $active ) {
						$started = $db->query( 'START TRANSACTION' );
						editorial_rehearsal_assert( false !== $started && '' === $db->last_error && true === Free_Library_Transaction_State::is_active( $db ), 'Cover caller transaction could not start.' );
						$transaction_started = true;
						editorial_rehearsal_assert( 1 === $db->update( $items, array( 'title' => $sentinel_title ), array( 'id' => $item_id ) ), 'Cover caller sentinel could not be staged.' );
					}
					$db->controls            = array();
					$db->unknown_transaction = false !== strpos( $mode, 'unknown_' );
					if ( $active ) {
						editorial_rehearsal_assert( $sentinel_title === $db->get_var( $db->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $item_id ) ) && $item_before['title'] === $original->get_var( $original->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $item_id ) ), 'Cover caller sentinel was not isolated before refusal.' );
					}
					$result                    = 0 === strpos( $family, 'create_' )
					? $service->create_item( $payload )
					: $service->update_item( $item_id, $payload );
					$db->unknown_transaction   = false;
					$result_data               = is_wp_error( $result ) ? $result->get_error_data() : null;
					$actual_active             = Free_Library_Transaction_State::is_active( $db );
					$after                     = $snapshot( $item_id, 0, 0, $attachment_id );
					$caller_sentinel_title     = $db->get_var( $db->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $item_id ) );
					$observer_sentinel_title   = $original->get_var( $original->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $item_id ) );
					$caller_sentinel_visible   = ! $active || $sentinel_title === $caller_sentinel_title;
					$observer_preimage_visible = $item_before['title'] === $observer_sentinel_title;
					$rows_unchanged            = $before === $after;
					$source_unchanged          = hash_equals( $source_hash_before, (string) hash_file( 'sha256', $file['absolute'] ) );
					$finite_error              = is_wp_error( $result ) && 'library_cover_migration_transaction_failed' === $result->get_error_code() && is_array( $result_data ) && 500 === (int) ( $result_data['status'] ?? 0 );
					$controls_empty            = array() === $db->controls;
					$active_matches            = $active === $actual_active;
					editorial_rehearsal_assert(
						$finite_error && $controls_empty && $rows_unchanged && $source_unchanged && $active_matches && $caller_sentinel_visible && $observer_preimage_visible,
						sprintf( 'Cover refusal evidence: active=%s caller_sentinel=%s observer_preimage=%s rows=%s source=%s controls=%s error=%s.', $active_matches ? 'true' : 'false', $caller_sentinel_visible ? 'true' : 'false', $observer_preimage_visible ? 'true' : 'false', $rows_unchanged ? 'true' : 'false', $source_unchanged ? 'true' : 'false', $controls_empty ? 'true' : 'false', $finite_error ? 'true' : 'false' )
					);
					if ( $active ) {
						$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
						$transaction_started = false;
						editorial_rehearsal_assert( $before === $snapshot( $item_id, 0, 0, $attachment_id ), 'Cover caller rollback did not restore the independent preimage.' );
					}
					$cover_refusals[ $family ][ $mode ] = 'transaction_refused';
					++$cases;
				} finally {
					$db->unknown_transaction = false;
					if ( $transaction_started && true === Free_Library_Transaction_State::is_active( $db ) ) {
						$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					}
					$db->close();
					$GLOBALS['wpdb'] = $original;
				}
			}
		}

		// These two ordinary writes prove that unrelated caller-owned saves still work.
		foreach ( array( 'no_cover', 'managed_path_precedence' ) as $mode ) {
			list( $item_id )     = $seed( false );
			list( $sentinel_id ) = $seed( false );
			if ( 'managed_path_precedence' === $mode ) {
				editorial_rehearsal_assert( 1 === $original->update( $items, array( 'thumbnail_path' => $managed_cover_file['reference'] ), array( 'id' => $item_id ) ), 'Managed cover pointer fixture setup failed.' );
			}
			$item_before         = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
			$sentinel_before     = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $sentinel_id ), ARRAY_A );
			$before              = $snapshot( $item_id, 0, 0, $attachment_id );
			$managed_hash_before = hash_file( 'sha256', $managed_cover_file['absolute'] );
			$attachment_before   = $attachment_rows( $attachment_id );
			$queue_before        = $raw_queue();
			$db                  = $connect();
			$GLOBALS['wpdb']     = $db;
			$transaction_started = false;
			$sentinel_title      = 'Caller sentinel ' . bin2hex( random_bytes( 6 ) );
			$updated_title       = 'Borrowed ordinary write ' . bin2hex( random_bytes( 6 ) );
			try {
				$service = new Free_Library_Item_Write_Service();
				editorial_rehearsal_assert( false !== $db->query( 'START TRANSACTION' ) && '' === $db->last_error && true === Free_Library_Transaction_State::is_active( $db ), 'Borrowed caller transaction could not start.' );
				$transaction_started = true;
				editorial_rehearsal_assert( 1 === $db->update( $items, array( 'title' => $sentinel_title ), array( 'id' => $sentinel_id ) ), 'Borrowed caller sentinel could not be staged.' );
				$db->controls = array();
				$payload      = array(
					'title'             => $updated_title,
					'expected_revision' => (int) $item_before['content_revision'],
				);
				if ( 'managed_path_precedence' === $mode ) {
					$payload['thumbnail_id'] = $attachment_id;
				}
				$result = $service->update_item( $item_id, $payload );
				editorial_rehearsal_assert( $item_id === $result && array() === $db->controls && true === Free_Library_Transaction_State::is_active( $db ), 'Ordinary update did not remain inside the caller-owned transaction.' );
				$caller_item       = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
				$caller_sentinel   = $db->get_var( $db->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $sentinel_id ) );
				$observer_item     = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
				$observer_sentinel = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $sentinel_id ), ARRAY_A );
				editorial_rehearsal_assert( is_array( $caller_item ) && $updated_title === $caller_item['title'] && $sentinel_title === $caller_sentinel && $item_before === $observer_item && $sentinel_before === $observer_sentinel, 'Borrowed write was not visible only to its caller.' );
				if ( 'managed_path_precedence' === $mode ) {
					editorial_rehearsal_assert( $managed_cover_file['reference'] === $caller_item['thumbnail_path'] && ( ! array_key_exists( 'thumbnail_id', $caller_item ) || 0 === (int) $caller_item['thumbnail_id'] ) && hash_equals( $managed_cover_file['sha256'], (string) hash_file( 'sha256', $managed_cover_file['absolute'] ) ) && $attachment_before === $attachment_rows( $attachment_id ), 'Permanent managed cover did not take precedence over the attachment claim.' );
				} else {
					editorial_rehearsal_assert( '' === (string) $caller_item['thumbnail_path'] && ( ! array_key_exists( 'thumbnail_id', $caller_item ) || 0 === (int) $caller_item['thumbnail_id'] ), 'No-cover ordinary update introduced a cover.' );
				}
				editorial_rehearsal_assert( $queue_before === $raw_queue(), 'Ordinary borrowed update queued an unexpected cover derivative.' );
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				$transaction_started = false;
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && $before === $snapshot( $item_id, 0, 0, $attachment_id ), 'Borrowed caller rollback did not restore its native preimage.' );
				$healthy_controls[ 'borrowed_' . $mode ] = 'caller_transaction_retained_and_rolled_back';
				++$cases;
			} finally {
				if ( $transaction_started && true === Free_Library_Transaction_State::is_active( $db ) ) {
					$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				}
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
			if ( 'managed_path_precedence' === $mode ) {
				editorial_rehearsal_assert( hash_equals( $managed_hash_before, (string) hash_file( 'sha256', $managed_cover_file['absolute'] ) ), 'Borrowed precedence changed the permanent managed source.' );
			}
		}

		$unrelated_tombstone = $pending_sentinel();
		foreach ( array( 'staged_local_file', 'missing_version' ) as $target_family ) {
			foreach ( $modes as $mode ) {
				list( $sentinel_id ) = $seed( false );
				if ( 'staged_local_file' === $target_family ) {
					$version_id = $local_version( $cancel_stage_file['reference'], $admin );
				} else {
					$missing_row_id = $local_version( $cancel_stage_file['reference'], $admin );
					editorial_rehearsal_assert( 1 === $original->delete( $versions, array( 'id' => $missing_row_id ) ), 'Missing cancellation probe could not be removed.' );
					$version_id = $missing_row_id;
				}
				$before             = $snapshot( $sentinel_id, $version_id, $unrelated_tombstone, $attachment_id, 'missing_version' === $target_family );
				$source_hash_before = hash_file( 'sha256', $cancel_stage_file['absolute'] );
				editorial_rehearsal_assert( is_string( $source_hash_before ) && hash_equals( $cancel_stage_file['sha256'], $source_hash_before ), 'Cancellation source fixture changed before refusal.' );
				$db                  = $connect();
				$GLOBALS['wpdb']     = $db;
				$active              = in_array( $mode, array( 'active', 'unknown_active' ), true );
				$transaction_started = false;
				$sentinel_before     = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $sentinel_id ), ARRAY_A );
				$sentinel_title      = 'Caller sentinel ' . bin2hex( random_bytes( 6 ) );
				try {
					$service = new Free_Library_Media_Service();
					if ( $active ) {
						editorial_rehearsal_assert( false !== $db->query( 'START TRANSACTION' ) && '' === $db->last_error && true === Free_Library_Transaction_State::is_active( $db ), 'Cancellation caller transaction could not start.' );
						$transaction_started = true;
						editorial_rehearsal_assert( 1 === $db->update( $items, array( 'title' => $sentinel_title ), array( 'id' => $sentinel_id ) ), 'Cancellation caller sentinel could not be staged.' );
					}
					$db->controls            = array();
					$db->unknown_transaction = false !== strpos( $mode, 'unknown_' );
					if ( $active ) {
						editorial_rehearsal_assert( $sentinel_title === $db->get_var( $db->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $sentinel_id ) ) && $sentinel_before['title'] === $original->get_var( $original->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $sentinel_id ) ), 'Cancellation caller sentinel was not isolated before refusal.' );
					}
					$result                    = $service->cancel_staged_upload( $version_id, $admin, false );
					$db->unknown_transaction   = false;
					$result_data               = is_wp_error( $result ) ? $result->get_error_data() : null;
					$actual_active             = Free_Library_Transaction_State::is_active( $db );
					$after                     = $snapshot( $sentinel_id, $version_id, $unrelated_tombstone, $attachment_id, 'missing_version' === $target_family );
					$caller_sentinel_title     = $db->get_var( $db->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $sentinel_id ) );
					$observer_sentinel_title   = $original->get_var( $original->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $sentinel_id ) );
					$caller_sentinel_visible   = ! $active || $sentinel_title === $caller_sentinel_title;
					$observer_preimage_visible = $sentinel_before['title'] === $observer_sentinel_title;
					$rows_unchanged            = $before === $after;
					$source_unchanged          = hash_equals( $source_hash_before, (string) hash_file( 'sha256', $cancel_stage_file['absolute'] ) );
					$finite_error              = is_wp_error( $result ) && 'library_media_delete_transaction_failed' === $result->get_error_code() && is_array( $result_data ) && 500 === (int) ( $result_data['status'] ?? 0 );
					$controls_empty            = array() === $db->controls;
					$active_matches            = $active === $actual_active;
					editorial_rehearsal_assert(
						$finite_error && $controls_empty && $rows_unchanged && $source_unchanged && $active_matches && $caller_sentinel_visible && $observer_preimage_visible,
						sprintf( 'Cancellation refusal evidence: active=%s caller_sentinel=%s observer_preimage=%s rows=%s source=%s controls=%s error=%s.', $active_matches ? 'true' : 'false', $caller_sentinel_visible ? 'true' : 'false', $observer_preimage_visible ? 'true' : 'false', $rows_unchanged ? 'true' : 'false', $source_unchanged ? 'true' : 'false', $controls_empty ? 'true' : 'false', $finite_error ? 'true' : 'false' )
					);
					if ( $active ) {
						$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
						$transaction_started = false;
						editorial_rehearsal_assert( $before === $snapshot( $sentinel_id, $version_id, $unrelated_tombstone, $attachment_id, 'missing_version' === $target_family ), 'Cancellation caller rollback did not restore the independent preimage.' );
					}
					$cancellation_refusals[ $target_family ][ $mode ] = 'transaction_refused';
					++$cases;
				} finally {
					$db->unknown_transaction = false;
					if ( $transaction_started && true === Free_Library_Transaction_State::is_active( $db ) ) {
						$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					}
					$db->close();
					$GLOBALS['wpdb'] = $original;
				}
				if ( 'staged_local_file' === $target_family ) {
					editorial_rehearsal_assert( 1 === $original->delete( $versions, array( 'id' => $version_id ) ), 'Refused staged version fixture cleanup failed.' );
				}
			}
		}

		foreach ( array( 'staged_local_file', 'missing_version' ) as $target_family ) {
			list( $sentinel_id ) = $seed( false );
			if ( 'staged_local_file' === $target_family ) {
				$version_id  = $local_version( $cancel_success_file['reference'], $admin );
				$source_file = $cancel_success_file;
			} else {
				$missing_row_id = $local_version( $cancel_success_file['reference'], $admin );
				editorial_rehearsal_assert( 1 === $original->delete( $versions, array( 'id' => $missing_row_id ) ), 'Healthy missing-version fixture could not be removed.' );
				$version_id  = $missing_row_id;
				$source_file = null;
			}
			$before          = $snapshot( $sentinel_id, $version_id, $unrelated_tombstone, $attachment_id, 'missing_version' === $target_family );
			$queue_before    = $raw_queue();
			$db              = $connect();
			$GLOBALS['wpdb'] = $db;
			try {
				$service         = new Free_Library_Media_Service();
				$result          = $service->cancel_staged_upload( $version_id, $admin, false );
				$expected_result = array(
					'deleted' => true,
					'file_id' => $version_id,
				);
				editorial_rehearsal_assert( $expected_result === $result && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls && false === Free_Library_Transaction_State::is_active( $db ), 'Idle cancellation did not own and commit its short transaction.' );
				$after = $snapshot( $sentinel_id, $version_id, $unrelated_tombstone, $attachment_id, true );
				editorial_rehearsal_assert( $before['item'] === $after['item'] && $before['relationships'] === $after['relationships'] && $before['unrelated'] === $after['unrelated'] && $before['attachment'] === $after['attachment'] && $queue_before === $after['queue'], 'Idle cancellation changed an unrelated native row, tombstone, attachment, or cover queue.' );
				if ( 'staged_local_file' === $target_family ) {
					$pending   = is_array( $after['version'] ) ? ( json_decode( $after['version']['source_metadata'], true )['delete_pending'] ?? null ) : null;
					$requested = is_array( $pending ) ? ( $pending['requested_at_gmt'] ?? null ) : null;
					$attempted = is_array( $pending ) ? ( $pending['last_attempt_at_gmt'] ?? null ) : null;
					foreach ( array( $requested, $attempted ) as $stamp ) {
						$time = is_string( $stamp ) ? DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $stamp, new DateTimeZone( 'UTC' ) ) : false;
						editorial_rehearsal_assert( false !== $time && $time->format( 'Y-m-d H:i:s' ) === $stamp, 'Staged cancellation retention timestamp is not exact UTC.' );
					}
					editorial_rehearsal_assert(
						array(
							'requested_item_id'   => 0,
							'requested_at_gmt'    => $requested,
							'attempts'            => 1,
							'last_error'          => 'reference_write_coordination_required',
							'last_attempt_at_gmt' => $attempted,
						) === $pending,
						'Staged cancellation did not retain the exact deferred cleanup checkpoint.'
					);
					$expected                     = $before['version'];
					$expected['readiness_status'] = 'pending_delete';
					$expected['source_metadata']  = wp_json_encode( array( 'delete_pending' => $pending ), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
					editorial_rehearsal_assert( $expected === $after['version'] && $before['census'] === $after['census'] && is_file( $source_file['absolute'] ) && filesize( $source_file['absolute'] ) === $source_file['bytes'] && hash_equals( $source_file['sha256'], (string) hash_file( 'sha256', $source_file['absolute'] ) ), 'Local staged cancellation changed retained source bytes, ownership, lineage or unrelated counts.' );
					// Fixture cleanup follows the real retained checkpoint and exact byte proof.
					editorial_rehearsal_assert(
						1 === $original->delete(
							$versions,
							array(
								'id'               => $version_id,
								'item_id'          => 0,
								'readiness_status' => 'pending_delete',
							)
						) && '' === $original->last_error,
						'Staged cancellation fixture-owned tombstone cleanup failed.'
					);
				} else {
					editorial_rehearsal_assert( null === $after['version'] && $before['census']['versions'] === $after['census']['versions'], 'Missing-version cancellation was not idempotent.' );
				}
				$healthy_controls[ 'idle_cancel_' . $target_family ] = 'owned_transaction_committed';
				++$cases;
			} finally {
				if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
					$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				}
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}

		foreach ( array( 'staged_update', 'attachment_update' ) as $mode ) {
			list( $item_id ) = $seed( false );
			$item_before     = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $item_before ), 'Idle cover update seed item is missing.' );
			$file               = 'staged_update' === $mode ? $make_file( 'temp', 'cover-success' ) : $attachment_file;
			$source_hash_before = hash_file( 'sha256', $file['absolute'] );
			editorial_rehearsal_assert( is_string( $source_hash_before ) && hash_equals( $file['sha256'], $source_hash_before ), 'Idle cover source is not intact before migration.' );
			$before          = $snapshot( $item_id, 0, 0, $attachment_id );
			$db              = $connect();
			$GLOBALS['wpdb'] = $db;
			try {
				$service = new Free_Library_Item_Write_Service();
				$payload = array(
					'title'             => 'Idle cover update ' . bin2hex( random_bytes( 6 ) ),
					'expected_revision' => (int) $item_before['content_revision'],
				);
				if ( 'staged_update' === $mode ) {
					$payload['thumbnail_path'] = $file['reference'];
				} else {
					$payload['thumbnail_id'] = $attachment_id;
				}
				$result          = $service->update_item( $item_id, $payload );
				$row             = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
				$stored_path     = is_array( $row ) ? trim( (string) $row['thumbnail_path'] ) : '';
				$storage         = new Free_Library_Local_Storage();
				$stored_absolute = '' !== $stored_path ? $storage->get_path( $stored_path ) : '';
				editorial_rehearsal_assert( $item_id === $result && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls && false === Free_Library_Transaction_State::is_active( $db ), 'Idle cover update did not own and commit its cover transaction.' );
				editorial_rehearsal_assert( '' !== $stored_path && false === strpos( $stored_path, 'temp/' ) && ( ! array_key_exists( 'thumbnail_id', $row ) || 0 === (int) $row['thumbnail_id'] ) && is_string( $stored_absolute ) && '' !== $stored_absolute && hash_equals( $file['sha256'], (string) hash_file( 'sha256', $stored_absolute ) ), 'Idle cover update did not persist the exact local copy.' );
				if ( 'staged_update' === $mode ) {
					editorial_rehearsal_assert( ! file_exists( $file['absolute'] ), 'Committed staged cover source was not cleaned up.' );
				} else {
					$attachment_after    = $attachment_rows( $attachment_id, true );
					$attachment_removed  = null === $attachment_after['post'] && array() === $attachment_after['meta'];
					$attachment_retained = $before['attachment'] === $attachment_after;
					editorial_rehearsal_assert( $attachment_removed || $attachment_retained, 'Attachment migration left a partial post/meta lifecycle state.' );
				}
				$healthy_controls[ 'idle_' . $mode ] = 'owned_transaction_committed';
				++$cases;
			} finally {
				if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
					$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				}
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}

		editorial_rehearsal_assert( 24 === $cases, 'Cover and cancellation helper case count changed.' );
		editorial_rehearsal_assert( 12 === array_sum( array_map( 'count', $cover_refusals ) ) && 6 === array_sum( array_map( 'count', $cancellation_refusals ) ) && 6 === count( $healthy_controls ), 'Cover and cancellation receipt family counts changed.' );
	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
		try {
			if ( $attachment_id > 0 && get_post( $attachment_id ) ) {
				wp_delete_attachment( $attachment_id, true );
			}
			foreach ( $fixture_files as $fixture_file ) {
				if ( is_file( $fixture_file ) ) {
					wp_delete_file( $fixture_file );
					clearstatcache( true, $fixture_file );
					editorial_rehearsal_assert( ! file_exists( $fixture_file ), 'Owned backend fixture cleanup failed.' );
				}
			}

			$owned_entries = new RecursiveIteratorIterator(
				new RecursiveDirectoryIterator( $upload_root, FilesystemIterator::SKIP_DOTS ),
				RecursiveIteratorIterator::CHILD_FIRST
			);
			$owned_count   = 0;
			foreach ( $owned_entries as $owned_entry ) {
				++$owned_count;
				editorial_rehearsal_assert( $owned_count < 512 && ! $owned_entry->isLink(), 'Owned upload cleanup exceeded its finite envelope.' );
				if ( $owned_entry->isDir() ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only a directory beneath this helper's new private temporary root.
					editorial_rehearsal_assert( rmdir( $owned_entry->getPathname() ), 'Owned upload directory cleanup failed.' );
				} else {
					wp_delete_file( $owned_entry->getPathname() );
					editorial_rehearsal_assert( ! file_exists( $owned_entry->getPathname() ), 'Owned upload file cleanup failed.' );
				}
			}
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- This is the exact root newly created by the helper.
			editorial_rehearsal_assert( rmdir( $upload_root ), 'Owned upload root cleanup failed.' );
		} finally {
			remove_filter( 'upload_dir', $upload_filter, 100 );
		}
	}
	// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

	return array(
		'cases'                 => $cases,
		'cover_refusals'        => $cover_refusals,
		'cancellation_refusals' => $cancellation_refusals,
		'healthy_controls'      => $healthy_controls,
		'real_wpdb'             => true,
		'independent_observer'  => true,
		'source_local'          => true,
		'provider_io'           => false,
		'whole_form_atomic'     => false,
	);
}

/**
 * Five native LMS ownership admission cases, without forced deletion races.
 *
 * @param array    $users Disposable WordPress principals.
 * @param callable $seed Existing neutral item seed.
 * @return array Finite guard receipts.
 */
function editorial_rehearsal_owned_projection_deletion_guard( array $users, callable $seed ): array {
	global $wpdb;
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- The native fixture selects and restores its own disposable connections.
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	// WordPress is loaded before the native observer is declared.
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- This observer is restricted to the five native ownership cases.
	/** Observe actual native controls and the exact target row lock. */
	final class Editorial_Owned_Projection_Guard_DB extends wpdb {
		// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
		/**
		 * Native transaction controls.
		 *
		 * @var string[]
		 */
		public array $controls = array();
		/**
		 * Advisory attempts.
		 *
		 * @var int
		 */
		public int $advisories = 0;
		/**
		 * Persistent write attempts.
		 *
		 * @var int
		 */
		public int $writes = 0;
		/**
		 * Exact target lock query.
		 *
		 * @var string
		 */
		public string $target_lock_sql = '';
		/**
		 * Exact synthetic target identity.
		 *
		 * @var int
		 */
		public int $target_id = 0;
		/**
		 * Successful target locks with native transaction state.
		 *
		 * @var bool[]
		 */
		public array $target_locks = array();

		/**
		 * Preserve native execution and all seven wpdb observation cells.
		 *
		 * @param string $query Native statement.
		 * @return int|bool Native result.
		 */
		public function query( $query ) {
			$sql = trim( (string) $query );
			if ( preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)\b/i', $sql ) ) {
				$this->controls[] = $sql;
			}
			if ( preg_match( '/\b(?:GET_LOCK|RELEASE_LOCK)\s*\(/i', $sql ) ) {
				++$this->advisories;
			}
			if ( preg_match( '/^(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE)\b/i', $sql ) ) {
				++$this->writes;
			}
			$lock   = '' !== $this->target_lock_sql && str_replace( '`', '', $sql ) === $this->target_lock_sql;
			$active = null;
			if ( $lock ) {
				$saved = editorial_rehearsal_item_media_db_cells( $this );
				try {
					$active = Free_Library_Transaction_State::is_active( $this );
				} finally {
					foreach ( $saved as $property => $value ) {
						$this->{$property} = $value;
					}
				}
			}
			$result = parent::query( $query );
			if ( $lock ) {
				editorial_rehearsal_assert( 1 === $result && '' === $this->last_error && 1 === $this->num_rows && (int) ( $this->last_result[0]->id ?? 0 ) === $this->target_id, 'Owned projection target lock failed.' );
				$this->target_locks[] = true === $active;
			}
			return $result;
		}
	}

	$items           = editorial_rehearsal_table( 'items' );
	$versions        = editorial_rehearsal_table( 'item_versions' );
	$stages          = editorial_rehearsal_table( 'lms_projection_revisions' );
	$scoped          = array( 'term_relationships', 'item_author_relationships', 'item_localizations', 'lms_subtitle_revisions' );
	$audits          = array( 'lms_subtitle_revisions', 'youtube_caption_bindings', 'youtube_caption_sagas' );
	$required        = array_merge( array( $items, $versions, $stages, editorial_rehearsal_table( 'terms' ), editorial_rehearsal_table( 'item_relations' ) ), array_map( 'editorial_rehearsal_table', array_unique( array_merge( $scoped, $audits ) ) ) );
	$connect         = static function () use ( $original, $required ): Editorial_Owned_Projection_Guard_DB {
		$db = new Editorial_Owned_Projection_Guard_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$db->set_prefix( $original->prefix );
		$db->suppress_errors( true );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Owned projection connection is not idle.' );
		editorial_rehearsal_item_media_repeatable_read( $db );
		editorial_rehearsal_item_media_innodb( $db, $required );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Owned projection admission changed native transaction state.' );
		return $db;
	};
	$read_rows       = static function ( wpdb $db, string $sql ): array {
		$rows = $db->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only prepared finite fixture statements are passed by the closures below.
		editorial_rehearsal_assert( is_array( $rows ) && '' === $db->last_error, 'Owned projection finite row readback failed.' );
		return $rows;
	};
	$census          = static function () use ( $original, $items, $versions, $audits ): array {
		$result = array();
		foreach ( array_merge( array( 'item_versions' ), $audits ) as $name ) {
			$result[ $name ] = $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', editorial_rehearsal_table( $name ) ) );
			editorial_rehearsal_assert( is_numeric( $result[ $name ] ) && '' === $original->last_error, 'Owned projection global row census failed.' );
		}
		$result['orphans'] = $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i v LEFT JOIN %i i ON i.id = v.item_id WHERE v.item_id > 0 AND i.id IS NULL', $versions, $items ) );
		editorial_rehearsal_assert( is_numeric( $result['orphans'] ) && '' === $original->last_error, 'Owned projection global orphan census failed.' );
		return $result;
	};
	$snapshot        = static function ( wpdb $db, int $root, int $child, int $upstream, int $course ) use ( $items, $versions, $stages, $scoped, $read_rows ): array {
		$child  = $child > 0 ? $child : $root;
		$result = array(
			'items'     => $read_rows( $db, $db->prepare( 'SELECT * FROM %i WHERE id IN (%d,%d) ORDER BY id', $items, $root, $child ) ),
			'versions'  => $read_rows( $db, $db->prepare( 'SELECT * FROM %i WHERE item_id IN (%d,%d) OR id = %d ORDER BY id', $versions, $root, $child, $upstream ) ),
			'stages'    => $read_rows( $db, $db->prepare( 'SELECT * FROM %i WHERE lms_course_id = %d ORDER BY id', $stages, $course ) ),
			'relations' => $read_rows( $db, $db->prepare( 'SELECT * FROM %i WHERE parent_item_id IN (%d,%d) OR child_item_id IN (%d,%d) ORDER BY id', editorial_rehearsal_table( 'item_relations' ), $root, $child, $root, $child ) ),
		);
		foreach ( $scoped as $name ) {
			$result[ $name ] = $read_rows( $db, $db->prepare( 'SELECT * FROM %i WHERE item_id IN (%d,%d)', editorial_rehearsal_table( $name ), $root, $child ) );
		}
		return $result;
	};
	$error_context   = static function ( $result ): string {
		if ( ! is_wp_error( $result ) ) {
			return 'unexpected_result/0';
		}
		$code = (string) $result->get_error_code();
		$data = $result->get_error_data();
		return ( preg_match( '/\A[a-z_]{1,80}\z/D', $code ) ? $code : 'invalid_error_code' ) . '/' . (int) ( is_array( $data ) ? ( $data['status'] ?? 0 ) : 0 );
	};
	// The Library loads its LMS projection service only beside an active
	// host (bff6e252); this neutral host loads it as that pair would.
	if ( ! class_exists( 'Free_Library_LMS_Projection_Service', false ) ) {
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-lms-projection-service.php';
	}
	$projection      = new Free_Library_LMS_Projection_Service();
	$provider_method = new ReflectionMethod( Free_Library_LMS_Projection_Service::class, 'require_no_caller_transaction' );
	$provider_guard  = static function ( Editorial_Owned_Projection_Guard_DB $db, bool $active ) use ( $projection, $provider_method, $error_context ): void {
		$controls   = $db->controls;
		$advisories = $db->advisories;
		$writes     = $db->writes;
		$result     = $provider_method->invoke( $projection );
		if ( $active ) {
			editorial_rehearsal_assert( is_wp_error( $result ) && array( 'library_projection_provider_transaction_forbidden' ) === $result->get_error_codes() && 500 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'Owned projection active provider guard expected library_projection_provider_transaction_forbidden/500; actual ' . $error_context( $result ) );
		} else {
			editorial_rehearsal_assert( true === $result, 'Owned projection idle provider guard must allow the native idle connection.' );
		}
		editorial_rehearsal_assert( $controls === $db->controls && $advisories === $db->advisories && $writes === $db->writes && Free_Library_Transaction_State::is_active( $db ) === $active, 'Owned projection provider guard changed native ownership or persistent write state.' );
	};
	$success         = static function ( $result, string $boundary ): array {
		if ( is_wp_error( $result ) ) {
			$code = (string) $result->get_error_code();
			$data = $result->get_error_data();
			editorial_rehearsal_assert( false, $boundary . ': ' . ( preg_match( '/\A[a-z_]{1,80}\z/D', $code ) ? $code : 'invalid_error_code' ) . '/' . (int) ( is_array( $data ) ? ( $data['status'] ?? 0 ) : 0 ) );
		}
		editorial_rehearsal_assert( is_array( $result ), $boundary . ': invalid_result' );
		return $result;
	};
	$refuse          = static function ( Editorial_Owned_Projection_Guard_DB $db, int $target ): void {
		$GLOBALS['wpdb'] = $db;
		$db->controls    = array();
		$db->advisories  = 0;
		$db->writes      = 0;
		$result          = ( new Free_Library_Item_Write_Service() )->delete_item( $target );
		editorial_rehearsal_assert( is_wp_error( $result ) && array( 'library_item_managed_by_lms' ) === $result->get_error_codes() && 409 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'Owned projection deletion admission must return library_item_managed_by_lms/409.' );
		editorial_rehearsal_assert( array() === $db->controls && 0 === $db->advisories && 0 === $db->writes && false === Free_Library_Transaction_State::is_active( $db ), 'Owned projection deletion attempted transaction ownership, advisory locking or mutation.' );
	};
	$receipts        = array();
	wp_set_current_user( $users['admin'] );
	try {
		$before          = $census();
		$db              = $connect();
		$GLOBALS['wpdb'] = $db;
		try {
			$db->controls = array();
			$db->writes   = 0;
			$result       = $projection->promote_projection( 170000001, 170000002 );
			editorial_rehearsal_assert( is_wp_error( $result ) && array( 'library_projection_transaction_required' ) === $result->get_error_codes() && 500 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'Owned projection idle admission expected library_projection_transaction_required/500; actual ' . $error_context( $result ) );
			editorial_rehearsal_assert( array() === $db->controls && 0 === $db->writes && 0 === $db->advisories && false === Free_Library_Transaction_State::is_active( $db ) && $before === $census(), 'Owned projection idle admission changed native state.' );
			$provider_guard( $db, false );
			$receipts[] = array(
				'case'                        => 'idle_promotion',
				'error_code'                  => 'library_projection_transaction_required',
				'status'                      => 500,
				'writes'                      => 0,
				'controls'                    => array(),
				'native_idle'                 => true,
				'provider_guard_idle_allowed' => true,
			);
		} finally {
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}
		foreach ( array( false, true ) as $is_child ) {
			foreach ( array( 'before_promotion', 'during_promotion' ) as $order ) {
				$baseline = $census();
				$root     = 0;
				$child    = 0;
				$upstream = 0;
				$course   = 0;
				$caller   = null;
				$deletion = null;
				try {
					list( $root ) = $seed();
					$course       = 180000000 + $root;
					$revision     = 190000000 + $root;
					$entity       = 200000000 + $root;
					$track        = 210000000 + $root;
					editorial_rehearsal_item_type( $root, 'course' );
					if ( $is_child ) {
						list( $child ) = $seed();
						editorial_rehearsal_item_type( $child, 'session', false, true );
					}
					foreach ( array_filter( array( $root, $child ) ) as $id ) {
						$marker = array(
							'lms_course_id'   => $course,
							'lms_entity_type' => $id === $root ? 'course' : 'syllabus',
							'lms_entity_id'   => $id === $root ? $course : $entity,
							'lms_source_id'   => $id === $root ? $course : $entity,
							'lms_sync_mode'   => 'owned',
							'lms_revision_id' => 0,
						);
						editorial_rehearsal_assert(
							1 === $original->update(
								$items,
								array(
									'lms_mode'   => 1,
									'extra_data' => wp_json_encode( $marker ),
									'parent_id'  => $id === $root ? 0 : $root,
								),
								array( 'id' => $id )
							),
							'Owned projection canonical seed failed.'
						);
					}
					$target = $is_child ? $child : $root;
					$hash   = hash( 'sha256', 'youtube:AbCdEfGhI_1' );
					editorial_rehearsal_assert(
						1 === $original->insert(
							$versions,
							array(
								'item_id'             => 0,
								'author_id'           => $users['admin'],
								'file_type'           => 'video',
								'source_type'         => 'youtube',
								'source_value'        => 'AbCdEfGhI_1',
								'source_hash'         => $hash,
								'language_code'       => 'en',
								'version_role'        => 'main',
								'timeline_group'      => 'original',
								'readiness_status'    => 'ready',
								'is_primary'          => 1,
								'is_encrypted'        => 0,
								'provider_managed'    => 0,
								'playback_compatible' => 1,
								'date_created'        => '2026-10-03 12:00:00',
							)
						),
						'Owned projection upstream seed failed.'
					);
					$upstream                = (int) $original->insert_id;
					$upstream_before         = $read_rows( $original, $original->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $upstream ) );
					$payload                 = array(
						'schema'        => 1,
						'course'        => array(
							'id'                => $course,
							'title'             => 'Synthetic owned course',
							'source_language'   => 'en',
							'status'            => 'published',
							'library_sync_mode' => 'owned',
							'library_item_id'   => $root,
							'instructor_id'     => $users['admin'],
							'access_mode'       => 'public',
							'show_in_library'   => 1,
						),
						'syllabus'      => $is_child ? array(
							array(
								'id'                => $entity,
								'parent_id'         => 0,
								'sort_order'        => 0,
								'title'             => 'Synthetic owned session',
								'library_sync_mode' => 'owned',
								'library_item_id'   => $child,
							),
						) : array(),
						'attachments'   => array(),
						'localizations' => array(),
						'media_tracks'  => array(
							array(
								'id'               => $track,
								'entity_type'      => $is_child ? 'syllabus' : 'course',
								'entity_id'        => $is_child ? $entity : $course,
								'role'             => 'main',
								'language_code'    => 'en',
								'timeline_group'   => 'original',
								'readiness_status' => 'ready',
								'is_default'       => 1,
								'sources'          => array(
									array(
										'id'               => 1,
										'provider'         => 'library',
										'library_version_id' => $upstream,
										'readiness_status' => 'ready',
										'is_default'       => 1,
									),
								),
							),
						),
					);
					$stage                   = $success( $projection->stage_projection( $course, $revision, $payload ), 'Owned projection stage' );
					$preimage                = $snapshot( $original, $root, $child, $upstream, $course );
					$caller                  = $connect();
					$deletion                = $connect();
					$caller->target_id       = $target;
					$caller->target_lock_sql = str_replace( '`', '', $caller->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $items, $target ) );
					if ( 'before_promotion' === $order ) {
						$refuse( $deletion, $target );
						editorial_rehearsal_assert( $preimage === $snapshot( $deletion, $root, $child, $upstream, $course ) && $preimage === $snapshot( $original, $root, $child, $upstream, $course ), 'Owned projection early refusal changed committed preimages.' );
					}
					$GLOBALS['wpdb'] = $caller;
					editorial_rehearsal_assert( false !== $caller->query( 'START TRANSACTION' ) && true === Free_Library_Transaction_State::is_active( $caller ), 'Owned projection caller could not start its transaction.' );
					$caller_controls = $caller->controls;
					editorial_rehearsal_assert( array( 'START TRANSACTION' ) === $caller_controls, 'Owned projection caller controls differed before promotion.' );
					$caller->controls = array();
					$result           = $success( $projection->promote_projection( $course, $revision ), 'Owned projection promotion' );
					$provider_guard( $caller, true );
					editorial_rehearsal_assert( array() === $caller->controls && 0 === $caller->advisories && array( true ) === $caller->target_locks && true === Free_Library_Transaction_State::is_active( $caller ), 'Owned projection stole caller transaction ownership or omitted the native target lock.' );
					$derived  = (int) ( $result['media_track_versions'][ $track ][0] ?? 0 );
					$expected = array(
						'root_item_id'                  => $root,
						'projection_mode'               => 'owned',
						'entities'                      => array(
							'course'     => array( (string) $course => $root ),
							'syllabus'   => $is_child ? array( (string) $entity => $child ) : array(),
							'attachment' => array(),
						),
						'media_track_versions'          => array( (string) $track => array( $derived ) ),
						'caption_finalization_required' => 0,
						'captions_deferred'             => false,
					);
					editorial_rehearsal_assert( $derived > 0 && $upstream !== $derived && $expected === $result, 'Owned projection exact result mapping failed.' );
					$pending = $snapshot( $caller, $root, $child, $upstream, $course );
					editorial_rehearsal_assert( $preimage === $snapshot( $original, $root, $child, $upstream, $course ) && $preimage !== $pending && array() === $pending['lms_subtitle_revisions'], 'Owned projection exposed uncommitted work or produced a subtitle audit.' );
					if ( 'during_promotion' === $order ) {
						$refuse( $deletion, $target );
						editorial_rehearsal_assert( $preimage === $snapshot( $deletion, $root, $child, $upstream, $course ) && $preimage === $snapshot( $original, $root, $child, $upstream, $course ) && $pending === $snapshot( $caller, $root, $child, $upstream, $course ) && true === Free_Library_Transaction_State::is_active( $caller ), 'Owned projection active-caller refusal changed committed or staged preimages.' );
					}
					$GLOBALS['wpdb'] = $caller;
					editorial_rehearsal_assert( array() === $caller->controls && false !== $caller->query( 'COMMIT AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $caller ), 'Owned projection caller commit failed.' );
					editorial_rehearsal_assert( array( 'COMMIT AND NO CHAIN NO RELEASE' ) === $caller->controls, 'Owned projection caller controls differed after promotion.' );
					$provider_guard( $caller, false );
					$committed = $snapshot( $original, $root, $child, $upstream, $course );
					editorial_rehearsal_assert( $pending === $committed && 1 === count( $committed['stages'] ) && (int) $committed['stages'][0]['id'] === (int) $stage['id'] && 'promoted' === $committed['stages'][0]['projection_state'] && json_decode( $committed['stages'][0]['result_map'], true ) === $expected, 'Owned projection exact committed stage mapping failed.' );
					foreach ( $committed['items'] as $row ) {
						$marker = json_decode( $row['extra_data'], true );
						$id     = (int) $row['id'];
						editorial_rehearsal_assert( 2 === (int) $row['content_revision'] && 1 === (int) $row['lms_mode'] && ( $id === $root ? 0 : $root ) === (int) $row['parent_id'] && $course === $marker['lms_course_id'] && $revision === $marker['lms_revision_id'] && 'owned' === $marker['lms_sync_mode'] && ( $id === $root ? 'course' : 'syllabus' ) === $marker['lms_entity_type'] && ( $id === $root ? $course : $entity ) === $marker['lms_entity_id'], 'Owned projection exact committed item marker or revision failed.' );
					}
					$projected = $read_rows( $original, $original->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $derived ) );
					editorial_rehearsal_assert( 1 === count( $projected ), 'Owned projection derived version is missing.' );
					$row      = $projected[0];
					$metadata = array(
						'lms_projection'  => true,
						'lms_course_id'   => $course,
						'lms_revision_id' => $revision,
						'lms_track_id'    => $track,
						'lms_source_key'  => $track . ':id-1',
					);
					editorial_rehearsal_assert( $target === (int) $row['item_id'] && $upstream === (int) $row['source_version_id'] && $users['admin'] === (int) $row['author_id'] && 'video' === $row['file_type'] && 'youtube' === $row['source_type'] && 'AbCdEfGhI_1' === $row['source_value'] && $hash === $row['source_hash'] && 'ready' === $row['readiness_status'] && 1 === (int) $row['is_primary'] && 1 === (int) $row['playback_compatible'] && 0 === (int) $row['is_encrypted'] && 0 === (int) $row['provider_managed'] && 'main' === $row['version_role'] && 'en' === $row['language_code'] && 'original' === $row['timeline_group'] && json_decode( $row['source_metadata'], true ) === $metadata && $upstream_before === $read_rows( $original, $original->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $upstream ) ), 'Owned projection exact committed derivative or unchanged upstream failed.' );
					$refuse( $deletion, $target );
					editorial_rehearsal_assert( $committed === $snapshot( $original, $root, $child, $upstream, $course ) && $committed === $snapshot( $deletion, $root, $child, $upstream, $course ) && false === Free_Library_Transaction_State::is_active( $caller ) && false === Free_Library_Transaction_State::is_active( $deletion ) && false === Free_Library_Transaction_State::is_active( $original ), 'Owned projection committed refusal changed rows or retained a transaction.' );
					$receipts[] = array(
						'case'                          => 'owned_' . ( $is_child ? 'syllabus_child' : 'course_root' ),
						'order'                         => $order,
						'error_code'                    => 'library_item_managed_by_lms',
						'status'                        => 409,
						'deletion_controls'             => array(),
						'deletion_advisories'           => 0,
						'deletion_writes'               => 0,
						'target_lock_in_caller_transaction' => true,
						'caller_controls'               => array_merge( $caller_controls, $caller->controls ),
						'promotion_controls'            => array(),
						'committed_readback'            => true,
						'unchanged_upstream'            => true,
						'postcommit_retry_refused'      => true,
						'native_connections_idle'       => true,
						'locks_retained'                => false,
						'provider_guard_idle_allowed'   => true,
						'provider_guard_active_refused' => true,
					);
				} finally {
					$GLOBALS['wpdb'] = $original;
					foreach ( array( $caller, $deletion ) as $connection ) {
						if ( $connection instanceof wpdb ) {
							if ( false !== Free_Library_Transaction_State::is_active( $connection ) ) {
								$connection->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
							}
							editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $connection ), 'Owned projection cleanup could not end a native transaction.' );
							$connection->close();
						}
					}
					foreach ( array_filter( array( $root, $child ) ) as $id ) {
						foreach ( array_merge( $scoped, array( 'item_versions' ) ) as $name ) {
							editorial_rehearsal_assert( false !== $original->delete( editorial_rehearsal_table( $name ), array( 'item_id' => $id ) ), 'Owned projection scoped fixture cleanup failed.' );
						}
						editorial_rehearsal_assert( false !== $original->query( $original->prepare( 'DELETE FROM %i WHERE parent_item_id = %d OR child_item_id = %d', editorial_rehearsal_table( 'item_relations' ), $id, $id ) ) && false !== $original->delete( $items, array( 'id' => $id ) ), 'Owned projection item fixture cleanup failed.' );
					}
					if ( $upstream > 0 ) {
						editorial_rehearsal_assert(
							false !== $original->delete(
								$versions,
								array(
									'id'      => $upstream,
									'item_id' => 0,
								)
							),
							'Owned projection exact upstream cleanup failed.'
						);
					}
					if ( $course > 0 ) {
						editorial_rehearsal_assert( false !== $original->delete( $stages, array( 'lms_course_id' => $course ) ), 'Owned projection exact stage cleanup failed.' );
					}
					editorial_rehearsal_assert( $baseline === $census() && false === Free_Library_Transaction_State::is_active( $original ), 'Owned projection cleanup changed global versions, audits or orphans.' );
				}
			}
		}
		editorial_rehearsal_assert( 5 === count( $receipts ), 'Owned projection finite five-case admission count changed.' );
		return $receipts;
	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
	}
}
// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

/**
 * Four native linked identity cases under a caller's retained RR snapshot.
 *
 * @param array    $users Disposable native principals.
 * @param callable $seed Existing neutral item seed.
 * @return array Finite snapshot and current-identity receipts.
 * @throws Editorial_Command_Rehearsal_Failure Finite native step or assertion failure.
 */
function editorial_rehearsal_linked_projection_current_identity( array $users, callable $seed ): array {
	global $wpdb;
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Native fixture selects and restores only its disposable connections.
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Independent observer for this finite native fixture, declared after WordPress bootstrap.
	/** Observe native identity locks, controls and writes without substitution. */
	final class Editorial_Linked_Projection_Identity_DB extends wpdb {
		// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
		/**
		 * Native transaction controls.
		 *
		 * @var string[]
		 */
		public array $controls = array();
		/**
		 * Native persistent write attempts.
		 *
		 * @var int
		 */
		public int $writes = 0;
		/**
		 * Persistent writes outside the exact stage table.
		 *
		 * @var int
		 */
		public int $non_stage_writes = 0;
		/**
		 * Exact canonical stage table.
		 *
		 * @var string
		 */
		public string $stage_table = '';
		/**
		 * Exact parent-specified current identity query.
		 *
		 * @var string
		 */
		public string $identity_sql = '';
		/**
		 * Exact synthetic linked target.
		 *
		 * @var int
		 */
		public int $target = 0;
		/**
		 * Successful native identity rows inside the caller transaction.
		 *
		 * @var bool[]
		 */
		public array $current_identity = array();
		/**
		 * Advisory attempts.
		 *
		 * @var int
		 */
		public int $advisories = 0;
		/**
		 * Exact finite native advisory names, never returned in receipts.
		 *
		 * @var string[]
		 */
		public array $advisory_names = array();

		/**
		 * Observe native execution, retaining all seven cells around the probe.
		 *
		 * @param string $query Native SQL.
		 * @return int|bool Native result.
		 */
		public function query( $query ) {
			$sql        = trim( (string) $query );
			$normalized = str_replace( '`', '', $sql );
			if ( preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)\b/i', $sql ) ) {
				$this->controls[] = $sql;
			}
			if ( preg_match( '/^(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE)\b/i', $sql ) ) {
				++$this->writes;
				if ( ! str_starts_with( $normalized, 'UPDATE ' . $this->stage_table . ' SET ' ) ) {
					++$this->non_stage_writes;
				}
			}
			if ( preg_match( '/\b(?:GET_LOCK|RELEASE_LOCK)\s*\(/i', $sql ) ) {
				++$this->advisories;
				editorial_rehearsal_assert( 1 === preg_match( "/\\b(?:GET_LOCK|RELEASE_LOCK)\\('([a-zA-Z0-9_:.-]{1,64})'/", $sql, $match ), 'Linked identity advisory statement exceeded its finite native envelope.' );
				$this->advisory_names[ $match[1] ] = $match[1];
			}
			$identity = '' !== $this->identity_sql && $normalized === $this->identity_sql;
			$active   = null;
			if ( $identity ) {
				$saved = editorial_rehearsal_item_media_db_cells( $this );
				try {
					$active = Free_Library_Transaction_State::is_active( $this );
				} finally {
					foreach ( $saved as $property => $value ) {
						$this->{$property} = $value;
					}
				}
			}
			$result = parent::query( $query );
			if ( $identity ) {
				$this->current_identity[] = true === $active && 1 === $result && 1 === $this->num_rows && '' === $this->last_error && (int) ( $this->last_result[0]->id ?? 0 ) === $this->target;
			}
			return $result;
		}
	}
	$items          = editorial_rehearsal_table( 'items' );
	$versions       = editorial_rehearsal_table( 'item_versions' );
	$stages         = editorial_rehearsal_table( 'lms_projection_revisions' );
	$dependencies   = array( 'term_relationships', 'item_author_relationships', 'collection_relationships' );
	$audits         = array( 'lms_subtitle_revisions', 'youtube_caption_bindings', 'youtube_caption_sagas' );
	$required       = array_merge( array( $items, $versions, $stages, editorial_rehearsal_table( 'terms' ), editorial_rehearsal_table( 'item_relations' ) ), array_map( 'editorial_rehearsal_table', array_merge( $dependencies, $audits ) ) );
	$read           = static function ( wpdb $db, string $sql ): array {
		$result = $db->get_results( $sql, ARRAY_A ); // phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Only prepared finite native fixture queries below reach this reader.
		editorial_rehearsal_assert( is_array( $result ) && '' === $db->last_error, 'Linked identity exact native read failed.' );
		return $result;
	};
	$connect        = static function () use ( $original, $required, $stages ): Editorial_Linked_Projection_Identity_DB {
		$db = new Editorial_Linked_Projection_Identity_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$db->set_prefix( $original->prefix );
		$db->suppress_errors( true );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Linked identity connection must be idle before native cell preservation.' );
		$db->stage_table = $stages;
		editorial_rehearsal_item_media_repeatable_read( $db );
		editorial_rehearsal_item_media_innodb( $db, $required );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Linked identity connection admission is not idle.' );
		return $db;
	};
	$census         = static function () use ( $original, $items, $versions, $audits ): array {
		$result = array();
		foreach ( array_merge( array( 'items', 'item_versions', 'lms_projection_revisions' ), $audits ) as $name ) {
			$result[ $name ] = $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', editorial_rehearsal_table( $name ) ) );
			editorial_rehearsal_assert( is_numeric( $result[ $name ] ) && '' === $original->last_error, 'Linked identity native global census failed.' );
		}
		$result['orphans'] = $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i v LEFT JOIN %i i ON i.id = v.item_id WHERE v.item_id > 0 AND i.id IS NULL', $versions, $items ) );
		editorial_rehearsal_assert( is_numeric( $result['orphans'] ) && '' === $original->last_error, 'Linked identity native orphan census failed.' );
		return $result;
	};
	$tree           = static function ( wpdb $db, int $root, int $child ) use ( $items, $versions, $read, $dependencies ): array {
		$child  = $child > 0 ? $child : $root;
		$result = array(
			'items'     => $read( $db, $db->prepare( 'SELECT * FROM %i WHERE id IN (%d,%d) ORDER BY id', $items, $root, $child ) ),
			'versions'  => $read( $db, $db->prepare( 'SELECT * FROM %i WHERE item_id IN (%d,%d) ORDER BY id', $versions, $root, $child ) ),
			'relations' => $read( $db, $db->prepare( 'SELECT * FROM %i WHERE parent_item_id IN (%d,%d) OR child_item_id IN (%d,%d) ORDER BY id', editorial_rehearsal_table( 'item_relations' ), $root, $child, $root, $child ) ),
		);
		foreach ( $dependencies as $name ) {
			$result[ $name ] = $read( $db, $db->prepare( 'SELECT * FROM %i WHERE item_id IN (%d,%d) ORDER BY item_id', editorial_rehearsal_table( $name ), $root, $child ) );
		}
		return $result;
	};
	$diagnostic     = static function ( $result ): string {
		if ( ! is_wp_error( $result ) ) {
			return is_array( $result ) ? ( 'linked_validate' === ( $result['projection_mode'] ?? null ) ? 'linked_validate/0' : 'array_result/0' ) : 'unexpected_result/0';
		}
		$code = (string) $result->get_error_code();
		$data = $result->get_error_data();
		return ( preg_match( '/\A[a-z_]{1,80}\z/D', $code ) ? $code : 'invalid_error_code' ) . '/' . (int) ( is_array( $data ) ? ( $data['status'] ?? 0 ) : 0 );
	};
	$native_failure = static function ( Throwable $error, string $step ): Editorial_Command_Rehearsal_Failure {
		$class     = get_class( $error );
		$class     = preg_match( '/\A[A-Za-z_][A-Za-z0-9_]{0,79}\z/D', $class ) ? $class : 'Throwable';
		$functions = array();
		foreach ( array_slice( $error->getTrace(), 0, 2 ) as $frame ) {
			$name        = (string) ( $frame['function'] ?? '' );
			$functions[] = preg_match( '/\A[A-Za-z_][A-Za-z0-9_]{0,79}\z/D', $name ) ? $name : 'unknown_function';
		}
		return new Editorial_Command_Rehearsal_Failure( 'Linked identity native throwable: ' . $class . '; step=' . $step . '; functions=' . implode( ',', $functions ) );
	};
	$step           = 'seed';
	$receipts       = array();
	wp_set_current_user( $users['admin'] );
	try {
		editorial_rehearsal_assert( ! class_exists( 'IARF_LMS_Library_Gateway' ) && ! class_exists( 'IARF_LMS_Library_Authoring_Gateway' ) && ! function_exists( 'bp_activity_delete' ), 'Linked identity fixture requires the native neutral host.' );
		foreach ( array( true, false ) as $missing ) {
			foreach ( array( false, true ) as $is_child ) {
				$step     = 'seed';
				$baseline = $census();
				$root     = 0;
				$child    = 0;
				$course   = 0;
				$caller   = null;
				$deletion = null;
				try {
					$GLOBALS['wpdb'] = $original;
					list( $root )    = $seed();
					if ( $is_child ) {
						list( $child ) = $seed();
						editorial_rehearsal_assert( 1 === $original->update( $items, array( 'parent_id' => $root ), array( 'id' => $child ) ), 'Linked identity child relationship seed failed.' );
					}
					foreach ( array_filter( array( $root, $child ) ) as $id ) {
						editorial_rehearsal_assert(
							false !== $original->update(
								$items,
								array(
									'lms_mode'   => 0,
									'extra_data' => null,
								),
								array( 'id' => $id )
							),
							'Linked identity canonical neutral seed failed.'
						);
					}
					$target   = $is_child ? $child : $root;
					$course   = 220000000 + $root;
					$revision = 230000000 + $root;
					$payload  = array(
						'schema'        => 1,
						'course'        => array(
							'id'                => $course,
							'title'             => 'Synthetic linked course',
							'source_language'   => 'en',
							'status'            => 'published',
							'library_sync_mode' => 'linked',
							'library_item_id'   => $target,
						),
						'syllabus'      => array(),
						'attachments'   => array(),
						'localizations' => array(),
						'media_tracks'  => array(),
					);
					$step     = 'stage';
					$service  = new Free_Library_LMS_Projection_Service();
					$stage    = $service->stage_projection( $course, $revision, $payload );
					editorial_rehearsal_assert( is_array( $stage ), 'Linked identity native staging failed: ' . $diagnostic( $stage ) );
					$stage_sql    = $original->prepare( 'SELECT * FROM %i WHERE lms_course_id = %d ORDER BY id', $stages, $course );
					$stage_before = $read( $original, $stage_sql );
					editorial_rehearsal_assert( 1 === count( $stage_before ) && 'staged' === $stage_before[0]['projection_state'] && null === $stage_before[0]['result_map'] && 0 === (int) $stage_before[0]['root_item_id'], 'Linked identity requires exactly one stage and no active predecessor.' );
					$preimage      = $tree( $original, $root, $child );
					$seeded_census = $census();
					editorial_rehearsal_assert( array() === $preimage['versions'] && array() === $preimage['relations'], 'Linked identity seed unexpectedly contains media or linked relations.' );
					$target_before        = $read( $original, $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $target ) );
					$step                 = 'caller_admission';
					$caller               = $connect();
					$deletion             = $connect();
					$caller->target       = $target;
					$caller->identity_sql = str_replace( '`', '', $caller->prepare( 'SELECT id FROM %i WHERE id IN (%d) ORDER BY id ASC FOR UPDATE', $items, $target ) );
					$step                 = 'snapshot';
					$GLOBALS['wpdb']      = $caller;
					editorial_rehearsal_assert( false !== $caller->query( 'START TRANSACTION' ) && true === Free_Library_Transaction_State::is_active( $caller ) && array( 'START TRANSACTION' ) === $caller->controls, 'Linked identity caller could not own its native transaction.' );
					if ( $missing ) {
						editorial_rehearsal_assert( $target_before === $read( $caller, $caller->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $target ) ), 'Linked identity caller did not establish its exact RR snapshot.' );
						$step            = 'delete';
						$GLOBALS['wpdb'] = $deletion;
						$deleted         = ( new Free_Library_Item_Write_Service() )->delete_item( $target );
						editorial_rehearsal_assert( true === $deleted && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $deletion->controls && false === Free_Library_Transaction_State::is_active( $deletion ), 'Linked identity actual deletion did not commit its owned native unit: ' . $diagnostic( $deleted ) );
						$step           = 'deletion_readback';
						$committed_tree = $tree( $original, $root, $child );
						$expected_tree  = $preimage;
						foreach ( array( 'items', 'term_relationships', 'item_author_relationships', 'collection_relationships' ) as $name ) {
							$expected_tree[ $name ] = array_values(
								array_filter(
									$expected_tree[ $name ],
									static function ( array $row ) use ( $name, $target ): bool {
										return (int) $row[ 'items' === $name ? 'id' : 'item_id' ] !== $target;
									}
								)
							);
						}
						editorial_rehearsal_assert( $expected_tree === $committed_tree && array() === $read( $original, $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $target ) ) && $stage_before === $read( $original, $stage_sql ), 'Linked identity committed deletion did not preserve the exact surviving tree or stage.' );
						$step = 'stale_reproof';
						editorial_rehearsal_assert( $target_before === $read( $caller, $caller->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $target ) ), 'Linked identity native RR snapshot did not retain the deleted target preimage.' );
					}
					$step            = 'promote';
					$GLOBALS['wpdb'] = $caller;
					$controls_before = $caller->controls;
					$writes_before   = $caller->writes;
					$result          = $service->promote_projection( $course, $revision );
					$step            = 'outcome';
					if ( $missing ) {
						editorial_rehearsal_assert( is_wp_error( $result ) && array( 'library_projection_item_missing' ) === $result->get_error_codes() && 409 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'Linked identity stale snapshot admission expected library_projection_item_missing/409; actual ' . $diagnostic( $result ) );
						editorial_rehearsal_assert( $controls_before === $caller->controls && $writes_before === $caller->writes && 0 === $caller->advisories && true === Free_Library_Transaction_State::is_active( $caller ) && $stage_before === $read( $caller, $stage_sql ), 'Linked identity missing-target refusal changed stage or caller ownership.' );
						editorial_rehearsal_assert( false !== $caller->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $caller->controls && false === Free_Library_Transaction_State::is_active( $caller ) && $stage_before === $read( $original, $stage_sql ) && $committed_tree === $tree( $original, $root, $child ), 'Linked identity refusal rollback changed committed deletion or staged preimages.' );
						$expected_census          = $seeded_census;
						$expected_census['items'] = (string) ( (int) $expected_census['items'] - 1 );
						editorial_rehearsal_assert( $expected_census === $census(), 'Linked identity missing-target refusal produced a derivative, audit or orphan.' );
					} else {
						$expected = array(
							'root_item_id'         => $target,
							'projection_mode'      => 'linked_validate',
							'entities'             => array(
								'course'     => array( (string) $course => $target ),
								'syllabus'   => array(),
								'attachment' => array(),
							),
							'media_track_versions' => array(),
							'caption_finalization_required' => 0,
							'captions_deferred'    => false,
						);
						editorial_rehearsal_assert( is_array( $result ) && $expected === $result, 'Linked identity healthy promotion did not return the exact linked mapping: ' . $diagnostic( $result ) );
						editorial_rehearsal_assert( array( true ) === $caller->current_identity && $controls_before === $caller->controls && 1 === $caller->writes - $writes_before && 0 === $caller->non_stage_writes && 0 === $caller->advisories && true === Free_Library_Transaction_State::is_active( $caller ), 'Linked identity healthy promotion omitted native current identity or changed canonical ownership.' );
						editorial_rehearsal_assert( $preimage === $tree( $caller, $root, $child ) && $preimage === $tree( $original, $root, $child ) && $stage_before === $read( $original, $stage_sql ), 'Linked identity healthy promotion changed canonical or exposed uncommitted stage rows.' );
						$pending_stage = $read( $caller, $stage_sql );
						editorial_rehearsal_assert( false !== $caller->query( 'COMMIT AND NO CHAIN NO RELEASE' ) && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $caller->controls && false === Free_Library_Transaction_State::is_active( $caller ), 'Linked identity healthy caller commit failed.' );
						$committed_stage                    = $read( $original, $stage_sql );
						$expected_stage                     = $stage_before[0];
						$expected_stage['root_item_id']     = (string) $target;
						$expected_stage['projection_state'] = 'promoted';
						$expected_stage['result_map']       = wp_json_encode( $expected, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
						$expected_stage['date_promoted']    = $committed_stage[0]['date_promoted'];
						$expected_stage['date_modified']    = $committed_stage[0]['date_modified'];
						editorial_rehearsal_assert( $pending_stage === $committed_stage && array( $expected_stage ) === $committed_stage && $preimage === $tree( $original, $root, $child ) && $seeded_census === $census(), 'Linked identity healthy exact stage, payload, checksum or canonical readback failed.' );
					}
					$step = 'finish';
					editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $caller ) && false === Free_Library_Transaction_State::is_active( $deletion ) && false === Free_Library_Transaction_State::is_active( $original ) && 0 === $caller->advisories, 'Linked identity completion retained native transaction ownership.' );
					foreach ( $deletion->advisory_names as $name ) {
						editorial_rehearsal_assert( null === $original->get_var( $original->prepare( 'SELECT IS_USED_LOCK(%s)', $name ) ) && '' === $original->last_error, 'Linked identity actual deletion retained a native advisory lock.' );
					}
					$receipts[] = array(
						'case'                     => ( $missing ? 'missing_target_' : 'healthy_target_' ) . ( $is_child ? 'direct_child' : 'root' ),
						'target'                   => $is_child ? 'direct_child' : 'root',
						'caller_snapshot_retained' => $missing,
						'current_identity_locked'  => ! $missing,
						'outcome'                  => $missing ? 'library_projection_item_missing' : 'linked_validate',
						'status'                   => $missing ? 409 : 200,
						'caller_controls'          => $caller->controls,
						'promotion_canonical_preimages_preserved' => true,
						'exact_stage_readback'     => true,
						'native_connections_idle'  => true,
						'advisories_retained'      => false,
						'provider_io'              => false,
						'installed_network_publication_race' => false,
					);
				} catch ( Editorial_Command_Rehearsal_Failure $error ) {
					throw $error;
				} catch ( Throwable $error ) {
					$sanitized = $native_failure( $error, $step );
					throw $sanitized;
				} finally {
					$step            = 'cleanup';
					$GLOBALS['wpdb'] = $original;
					foreach ( array( $caller, $deletion ) as $db ) {
						if ( $db instanceof wpdb ) {
							if ( false !== Free_Library_Transaction_State::is_active( $db ) ) {
								$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
							}
							editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Linked identity cleanup could not end its native transaction.' );
							$db->close();
						}
					}
					foreach ( array_filter( array( $root, $child ) ) as $id ) {
						foreach ( $dependencies as $name ) {
							editorial_rehearsal_assert( false !== $original->delete( editorial_rehearsal_table( $name ), array( 'item_id' => $id ) ), 'Linked identity exact dependent cleanup failed.' );
						}
						editorial_rehearsal_assert( false !== $original->delete( $items, array( 'id' => $id ) ), 'Linked identity exact item cleanup failed.' );
					}
					if ( $course > 0 ) {
						editorial_rehearsal_assert( false !== $original->delete( $stages, array( 'lms_course_id' => $course ) ), 'Linked identity exact stage cleanup failed.' );
					}
					editorial_rehearsal_assert( $baseline === $census() && false === Free_Library_Transaction_State::is_active( $original ), 'Linked identity cleanup changed global row, audit or orphan census.' );
				}
			}
		}
		editorial_rehearsal_assert( 4 === count( $receipts ), 'Linked identity finite four-case count changed.' );
		return $receipts;
	} catch ( Editorial_Command_Rehearsal_Failure $error ) {
		throw $error;
	} catch ( Throwable $error ) {
		$sanitized = $native_failure( $error, $step );
		throw $sanitized;
	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
	}
}
// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited

/**
 * Bounded private stage shared with the child failure dispatcher.
 *
 * @param string $stage Admitted stage.
 */
function editorial_rehearsal_item_media_race_stage( string $stage ): void {
	editorial_rehearsal_assert( in_array( $stage, array( 'setup', 'waiting', 'locking', 'lock_wait', 'operation', 'transaction_end' ), true ), 'Invalid item media race stage.' );
	$GLOBALS['editorial_rehearsal_item_media_race_stage'] = $stage;
}

/**
 * Waits share the worker's finite overall deadline.
 *
 * @param string $path Owned barrier file.
 */
function editorial_rehearsal_item_media_race_wait( string $path ): void {
	editorial_rehearsal_toc_author_race_wait( $path, min( microtime( true ) + 10.0, $GLOBALS['editorial_rehearsal_item_media_race_deadline'] ) );
}

/**
 * Emit only admitted diagnostic codes, stages and byte counts.
 *
 * @param int   $index Actor index.
 * @param int   $exit_status Native child exit status.
 * @param mixed $value Decoded bounded private child result.
 * @param int   $stderr_bytes Private stderr length, without content.
 */
function editorial_rehearsal_item_media_race_diagnostic( int $index, int $exit_status, $value, int $stderr_bytes ): string {
	$code    = is_array( $value ) ? ( $value['error_code'] ?? $value['result']['error_code'] ?? 'none' ) : 'malformed_result';
	$allowed = array( 'none', 'malformed_result', 'editorial_rehearsal_child_failed', 'free_library_item_storage_busy', 'rest_item_not_found', 'reconciliation_legacy_target_missing', 'lms_source_subtitle_revision_history_retained', 'lms_source_subtitle_revision_not_found' );
	if ( is_array( $value ) && 'subtitle_revision' === ( $value['operation'] ?? null ) ) {
		$allowed = array_merge( $allowed, editorial_rehearsal_item_media_subtitle_error_codes() );
	}
	if ( ! is_string( $code ) || ! in_array( $code, $allowed, true ) ) {
		$code = 'other';
	}
	$stage = is_array( $value ) ? ( $value['error_stage'] ?? 'unavailable' ) : 'unavailable';
	if ( ! is_string( $stage ) || ! in_array( $stage, array( 'setup', 'waiting', 'locking', 'lock_wait', 'operation', 'transaction_end' ), true ) ) {
		$stage = 'unavailable';
	}
	$observation = is_array( $value ) ? ( $value['lock_observation'] ?? 'unavailable' ) : 'unavailable';
	if ( ! in_array( $observation, array( 'unavailable', 'timeout', 'metadata_error', 'proved' ), true ) ) {
		$observation = 'unavailable';
	}
	return sprintf( 'index=%d exit=%d error_code=%s error_stage=%s lock_observation=%s stderr_bytes=%d', $index, $exit_status, $code, $stage, $observation, $stderr_bytes );
}

/**
 * Require native InnoDB ownership for the exact fixture tables.
 *
 * @param wpdb     $db Native connection.
 * @param string[] $tables Canonical mapped tables.
 */
function editorial_rehearsal_item_media_innodb( wpdb $db, array $tables ): void {
	$saved = editorial_rehearsal_item_media_db_cells( $db );
	try {
		foreach ( $tables as $table ) {
			$rows = $db->get_results( $db->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s', $table ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows ) && 1 === count( $rows ) && '' === $db->last_error && 'InnoDB' === $rows[0]['ENGINE'], 'Legacy import fixture requires exact native InnoDB tables.' );
		}
	} finally {
		foreach ( $saved as $property => $value ) {
			$db->{$property} = $value;
		}
	}
}

/**
 * Validate the finite synthetic legacy envelope, without source bytes.
 *
 * @param array $row Exact native row.
 * @param int   $target Synthetic target.
 */
function editorial_rehearsal_item_media_legacy_row( array $row, int $target ): void {
	$id = $row['id'] ?? null;
	editorial_rehearsal_assert( ( is_int( $id ) || is_string( $id ) ) && 1 === preg_match( '/\A[1-9][0-9]*\z/D', (string) $id ) && (string) (int) $id === (string) $id && (int) $row['item_id'] === $target && 'en' === $row['language'] && 'document' === $row['type'] && 'local_file' === $row['source_type'] && 'legacy-race-translation-' . $target . '.pdf' === $row['source_value'] && '' === $row['notes'] && 0 === (int) $row['is_encrypted'] && 'legacy-race-translation.pdf' === $row['original_filename'], 'Legacy import native preimage is not the exact synthetic document.' );
}

/**
 * Fixed canonical local bytes; no external content or provider asset.
 *
 * @param bool $successor Select successor bytes.
 */
function editorial_rehearsal_item_media_subtitle_bytes( bool $successor = false ): string {
	return "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\n" . ( $successor ? 'Fixture revised subtitle.' : 'Fixture prior subtitle.' ) . "\n";
}

/** Exact synthetic LMS import claim, without a host installation. */
function editorial_rehearsal_item_media_subtitle_claim(): array {
	return array(
		'course_id'         => 9,
		'entity_type'       => 'course',
		'entity_id'         => 9,
		'role'              => 'subtitle',
		'source_version_id' => 0,
		'language_code'     => 'en',
		'timeline_group'    => 'original',
	);
}

/**
 * Validate the exact canonical predecessor envelope.
 *
 * @param array $row Actual native predecessor.
 * @param int   $target Synthetic item.
 * @param int   $actor Explicit native principal.
 */
function editorial_rehearsal_item_media_subtitle_predecessor( array $row, int $target, int $actor ): void {
	$id = $row['id'] ?? null;
	editorial_rehearsal_assert( ( is_int( $id ) || is_string( $id ) ) && 1 === preg_match( '/\A[1-9][0-9]*\z/D', (string) $id ) && (string) (int) $id === (string) $id, 'LMS subtitle native predecessor identity is not canonical.' );
	editorial_rehearsal_assert( (int) ( $row['id'] ?? 0 ) > 0 && (int) $row['item_id'] === $target && (int) $row['author_id'] === $actor && 'text/vtt' === $row['file_type'] && 'local_file' === $row['source_type'] && 'protected-local://items/item_' . $target . '/subtitles/source.vtt' === $row['source_value'] && 'source.vtt' === $row['original_filename'] && 'en' === $row['language_code'] && 'original' === $row['timeline_group'] && 'subtitle' === $row['version_role'] && 1 === (int) $row['is_primary'] && 'ready' === $row['readiness_status'] && 1 === (int) $row['playback_compatible'] && 1 === (int) $row['provider_managed'] && 0 === (int) $row['is_encrypted'] && '' === $row['variant_label'] && null === $row['source_version_id'] && hash( 'sha256', editorial_rehearsal_item_media_subtitle_bytes() ) === $row['source_hash'] && array( 'lms_upload_claim' => editorial_rehearsal_item_media_subtitle_claim() ) === json_decode( (string) $row['source_metadata'], true ), 'LMS subtitle fixture predecessor is not the exact protected canonical import.' );
}

/**
 * Capture diagnostic cells without triggering WordPress lazy column loading.
 *
 * A fresh connection or completed control has no native result to inspect.
 *
 * @param wpdb $db Native actor or observer.
 * @return array Exact diagnostic preimage without another database statement.
 */
function editorial_rehearsal_item_media_db_cells( wpdb $db ): array {
	$saved = array();
	foreach ( array( 'last_result', 'last_query', 'last_error', 'num_rows', 'rows_affected', 'insert_id' ) as $property ) {
		$saved[ $property ] = $db->{$property};
	}
	$saved['col_info'] = ( new ReflectionProperty( wpdb::class, 'col_info' ) )->getValue( $db );
	return $saved;
}

/**
 * Force and prove native RR while preserving the caller's wpdb cells.
 *
 * @param wpdb $db Native idle actor.
 */
function editorial_rehearsal_item_media_repeatable_read( wpdb $db ): void {
	$saved = editorial_rehearsal_item_media_db_cells( $db );
	try {
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && 0 === $db->query( 'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) && '' === $db->last_error, 'LMS subtitle actor could not set native RR while idle.' );
		$server = $db->get_var( 'SELECT VERSION()' );
		editorial_rehearsal_assert( is_string( $server ) && '' === $db->last_error, 'LMS subtitle native server identity unavailable.' );
		$sql = str_contains( $server, 'MariaDB' ) ? 'SELECT @@SESSION.tx_isolation' : 'SELECT @@SESSION.transaction_isolation';
		editorial_rehearsal_assert( 'REPEATABLE-READ' === $db->get_var( $sql ) && '' === $db->last_error && false === Free_Library_Transaction_State::is_active( $db ), 'LMS subtitle actor RR readback failed.' );
	} finally {
		foreach ( $saved as $property => $value ) {
			$db->{$property} = $value;
		}
	}
}

/**
 * Bounded native diagnostic counters, without paths or catalogue metadata.
 *
 * @param wpdb $db Observer connection.
 * @param int  $root Synthetic root.
 * @param int  $target Synthetic target.
 */
function editorial_rehearsal_item_media_subtitle_counts( wpdb $db, int $root, int $target ): array {
	$saved = editorial_rehearsal_item_media_db_cells( $db );
	try {
		$items    = editorial_rehearsal_table( 'items' );
		$versions = editorial_rehearsal_table( 'item_versions' );
		$audit    = editorial_rehearsal_table( 'lms_subtitle_revisions' );
		$counts   = array();
		foreach ( array(
			'root'   => $root,
			'target' => $target,
		) as $label => $id ) {
			$value            = $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $items, $id ) );
			$counts[ $label ] = '' === $db->last_error && is_numeric( $value ) ? (int) $value : -1;
		}
		foreach ( array( 'ready', 'quarantined', 'pending_delete' ) as $status ) {
			$value             = $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND readiness_status = %s', $versions, $target, $status ) );
			$counts[ $status ] = '' === $db->last_error && is_numeric( $value ) ? (int) $value : -1;
		}
		$value                     = $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND predecessor_version_id > 0 AND successor_version_id > 0', $audit, $target ) );
		$counts['audit_endpoints'] = '' === $db->last_error && is_numeric( $value ) ? (int) $value : -1;
		return $counts;
	} finally {
		foreach ( $saved as $property => $value ) {
			$db->{$property} = $value;
		}
	}
}

/**
 * Prove the exact persisted derivative and immutable receipt; fixture-only reads.
 *
 * @param wpdb  $db Native observer.
 * @param int   $target Synthetic target.
 * @param int   $predecessor Exact predecessor ID.
 * @param int   $successor Exact successor ID.
 * @param int   $audit_id Exact audit insert ID.
 * @param int   $actor Explicit admin principal.
 * @param array $before Exact predecessor preimage.
 */
function editorial_rehearsal_item_media_subtitle_revision_rows( wpdb $db, int $target, int $predecessor, int $successor, int $audit_id, int $actor, array $before ): void {
	$saved = editorial_rehearsal_item_media_db_cells( $db );
	try {
		$versions    = editorial_rehearsal_table( 'item_versions' );
		$audit_table = editorial_rehearsal_table( 'lms_subtitle_revisions' );
		$old         = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $predecessor ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $old ) && '' === $db->last_error, 'LMS subtitle predecessor fixture readback failed.' );
		$expected_old                     = $before;
		$expected_old['readiness_status'] = 'quarantined';
		$expected_old['is_primary']       = is_int( $before['is_primary'] ) ? 0 : '0';
		editorial_rehearsal_assert( $old === $expected_old, 'LMS subtitle predecessor did not retain its exact native preimage apart from quarantine and primary.' );
		$row = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $successor ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $row ) && '' === $db->last_error, 'LMS subtitle successor fixture readback failed.' );
		$new_hash = hash( 'sha256', editorial_rehearsal_item_media_subtitle_bytes( true ) );
		$key      = 'fixture-lms-source-' . $target . '-revision';
		$name     = 'lms-source-' . $predecessor . '-' . substr( $new_hash, 0, 16 ) . '.vtt';
		$metadata = array(
			'lms_upload_claim'             => editorial_rehearsal_item_media_subtitle_claim(),
			'lms_source_subtitle_revision' => array(
				'predecessor_version_id'  => $predecessor,
				'predecessor_source_hash' => $before['source_hash'],
				'revision_key'            => $key,
				'actor_user_id'           => $actor,
				'actor_context'           => 'Synthetic native subtitle deletion race',
				'original_filename'       => 'fixture-new.vtt',
				'original_mime_type'      => 'text/vtt',
				'original_sha256'         => $new_hash,
				'canonical_format'        => 'text/vtt',
				'canonical_source_hash'   => $new_hash,
			),
		);
		editorial_rehearsal_assert( (int) $row['id'] === $successor && (int) $row['item_id'] === $target && (int) $row['author_id'] === $actor && 'text/vtt' === $row['file_type'] && 'local_file' === $row['source_type'] && 'protected-local://items/item_' . $target . '/subtitles/source-revisions/' . $name === $row['source_value'] && $name === $row['original_filename'] && 'en' === $row['language_code'] && 'original' === $row['timeline_group'] && 'subtitle' === $row['version_role'] && 'ready' === $row['readiness_status'] && '' === $row['variant_label'] && 1 === (int) $row['is_primary'] && 1 === (int) $row['provider_managed'] && 1 === (int) $row['playback_compatible'] && 0 === (int) $row['is_encrypted'] && null === $row['source_version_id'] && $new_hash === $row['source_hash'] && json_decode( (string) $row['source_metadata'], true ) === $metadata, 'LMS subtitle successor exact canonical lineage readback failed.' );
		$audit = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', $audit_table, $audit_id ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $audit ) && '' === $db->last_error, 'LMS subtitle audit fixture readback failed.' );
		$request_hash = hash(
			'sha256',
			wp_json_encode(
				array(
					'item_id'                  => $target,
					'expected_version_id'      => $predecessor,
					'expected_source_hash'     => $before['source_hash'],
					'canonical_language_code'  => 'en',
					'canonical_timeline_group' => 'original',
					'actor_user_id'            => $actor,
					'actor_context'            => 'Synthetic native subtitle deletion race',
					'new_source_hash'          => $new_hash,
				)
			)
		);
		editorial_rehearsal_assert( (int) $audit['id'] === $audit_id && (int) $audit['item_id'] === $target && (int) $audit['predecessor_version_id'] === $predecessor && (int) $audit['successor_version_id'] === $successor && $before['source_hash'] === $audit['expected_source_hash'] && $new_hash === $audit['new_source_hash'] && 'en' === $audit['language_code'] && 'original' === $audit['timeline_group'] && $key === $audit['revision_key'] && $request_hash === $audit['request_hash'] && $actor === (int) $audit['actor_user_id'] && 'Synthetic native subtitle deletion race' === $audit['actor_context'] && 1 === (int) $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $audit_table, $target ) ) && '' === $db->last_error, 'LMS subtitle exact immutable audit envelope failed.' );
	} finally {
		foreach ( $saved as $property => $value ) {
			$db->{$property} = $value;
		}
	}
}

/**
 * Check only the known owned protected paths, never enumerate a directory.
 *
 * @param string $directory Owned barrier.
 * @param int    $target Synthetic item.
 * @param int    $predecessor Native predecessor.
 * @param bool   $retained Expected committed history.
 * @param bool   $predecessor_retained Prior bytes retained after deletion deferral or an atomic writer abort.
 */
function editorial_rehearsal_item_media_subtitle_files( string $directory, int $target, int $predecessor, bool $retained, bool $predecessor_retained = false ): bool {
	$base   = $directory . '/private/items/item_' . $target . '/subtitles/';
	$proved = true;
	foreach ( array( 'private', 'private/items', 'private/items/item_' . $target, 'private/items/item_' . $target . '/subtitles', 'private/items/item_' . $target . '/subtitles/source-revisions' ) as $relative ) {
		$parent = $directory . '/' . $relative;
		editorial_rehearsal_assert( ! is_link( $parent ) && ( ! file_exists( $parent ) || ( is_dir( $parent ) && str_starts_with( (string) realpath( $parent ), $directory . '/' ) ) ), 'LMS subtitle owned protected parent is unsafe.' );
	}
	$name = 'lms-source-' . $predecessor . '-' . substr( hash( 'sha256', editorial_rehearsal_item_media_subtitle_bytes( true ) ), 0, 16 ) . '.vtt';
	foreach ( array(
		'source.vtt'                => editorial_rehearsal_item_media_subtitle_bytes(),
		'source-revisions/' . $name => editorial_rehearsal_item_media_subtitle_bytes( true ),
	) as $relative => $bytes ) {
		$path = $base . $relative;
		clearstatcache( true, $path );
		editorial_rehearsal_assert( ! is_link( $path ) && ( ! file_exists( $path ) || is_file( $path ) ), 'LMS subtitle owned protected path is unsafe.' );
		if ( $retained || ( $predecessor_retained && 'source.vtt' === $relative ) ) {
			if ( ! is_file( $path ) ) {
				$proved = false;
				continue;
			}
			editorial_rehearsal_assert( is_readable( $path ) && fileowner( $path ) === fileowner( $directory ), 'LMS subtitle owned canonical file is unreadable or foreign.' );
			$hash = hash_file( 'sha256', $path );
			$size = filesize( $path );
			editorial_rehearsal_assert( is_string( $hash ) && is_int( $size ), 'LMS subtitle exact owned protected bytes could not be observed.' );
			$proved = $proved && 0600 === ( fileperms( $path ) & 0777 ) && strlen( $bytes ) === $size && hash( 'sha256', $bytes ) === $hash;
		} else {
			$proved = $proved && ! file_exists( $path );
		}
	}
	return $proved;
}

/** Closed finite primitive error codes from the actual subtitle-revision source. */
function editorial_rehearsal_item_media_subtitle_error_codes(): array {
	return array(
		'none',
		'other',
		'lms_source_subtitle_revision_identity_required',
		'lms_source_subtitle_revision_identity_invalid',
		'lms_source_subtitle_revision_actor_required',
		'lms_source_subtitle_revision_actor_mismatch',
		'lms_source_subtitle_revision_key_invalid',
		'lms_source_subtitle_revision_file_required',
		'lms_source_subtitle_revision_file_invalid',
		'lms_source_subtitle_revision_file_write_failed',
		'lms_source_subtitle_revision_mime_invalid',
		'lms_source_subtitle_revision_file_unreadable',
		'lms_source_subtitle_revision_size_invalid',
		'lms_source_subtitle_revision_mime_spoofed',
		'lms_source_subtitle_revision_encoding_invalid',
		'lms_source_subtitle_revision_malformed',
		'lms_source_subtitle_revision_schema_unavailable',
		'lms_source_subtitle_revision_transaction_unavailable',
		'lms_source_subtitle_revision_audit_unavailable',
		'lms_source_subtitle_revision_key_conflict',
		'lms_source_subtitle_revision_not_found',
		'lms_source_subtitle_revision_item_mismatch',
		'lms_source_subtitle_revision_conflict',
		'lms_source_subtitle_revision_not_canonical',
		'lms_source_subtitle_revision_not_lms_source',
		'lms_source_subtitle_revision_identity_mismatch',
		'lms_source_subtitle_revision_save_failed',
		'lms_source_subtitle_revision_audit_failed',
		'lms_source_subtitle_revision_commit_failed',
		'invalid_subtitle',
		'invalid_subtitle_encoding',
	);
}

/**
 * Validate every failed-envelope field; malformed diagnostics remain unavailable.
 *
 * @param mixed $value Candidate private synthetic diagnostic.
 */
function editorial_rehearsal_item_media_subtitle_failure_diagnostic( $value ): array {
	if ( ! is_array( $value ) ) {
		return array();
	}
	$keys = array_keys( $value );
	sort( $keys );
	$reasons = array( 'primitive_refused_before_lock', 'missing_wp_tempnam', 'current_read_failed', 'predecessor_order_failed', 'predecessor_preimage_mismatch', 'lock_proof_missing', 'unclassified_fixture_exception', 'insert_observation_failed', 'insert_envelope_mismatch', 'primitive_receipt_mismatch', 'enumeration_failed', 'wait_connection_missing', 'wait_metadata_failed', 'wait_proof_missing', 'transaction_still_active', 'primitive_result_malformed', 'tombstone_preimage_mismatch', 'postcommit_window_failed', 'tombstone_receipt_mismatch' );
	if ( array( 'controls', 'pred_query_observed', 'primitive_code', 'reason', 'status' ) !== $keys || ! is_string( $value['reason'] ) || ! in_array( $value['reason'], $reasons, true ) || ! is_string( $value['primitive_code'] ) || ! in_array( $value['primitive_code'], editorial_rehearsal_item_media_subtitle_error_codes(), true ) || ! is_int( $value['status'] ) || ! in_array( $value['status'], array( 0, 400, 403, 404, 409, 413, 415, 422, 500, 503 ), true ) || ! is_bool( $value['pred_query_observed'] ) || ! is_array( $value['controls'] ) || count( $value['controls'] ) > 8 || array_values( $value['controls'] ) !== $value['controls'] ) {
		return array();
	}
	foreach ( $value['controls'] as $control ) {
		if ( ! is_string( $control ) || ! in_array( $control, array( 'START TRANSACTION', 'COMMIT', 'ROLLBACK', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			return array();
		}
	}
	return $value;
}

/**
 * Compare only exact synthetic messages; never expose the actual exception text.
 *
 * @param string $message Actual private exception message.
 */
function editorial_rehearsal_item_media_subtitle_failure_reason( string $message ): string {
	$messages = array(
		'Call to undefined function wp_tempnam()'          => 'missing_wp_tempnam',
		'LMS subtitle current read was not successful inside its real transaction.' => 'current_read_failed',
		'LMS subtitle current predecessor contradicted the admitted order.' => 'predecessor_order_failed',
		'LMS subtitle holder did not read the exact canonical predecessor preimage.' => 'predecessor_preimage_mismatch',
		'Item media worker missed the native lock proof.'  => 'lock_proof_missing',
		'LMS subtitle native insert escaped the admitted writer or target.' => 'insert_observation_failed',
		'LMS subtitle inserted more than one successor.'   => 'insert_observation_failed',
		'LMS subtitle audit insertion lost the exact successor.' => 'insert_observation_failed',
		'LMS subtitle actual native insert readback or transaction proof failed.' => 'insert_observation_failed',
		'LMS subtitle persisted insert differs from its actual native envelope.' => 'insert_envelope_mismatch',
		'LMS subtitle actual narrow primitive receipt differs from its exact native identities.' => 'primitive_receipt_mismatch',
		'LMS subtitle native media enumeration identity malformed.' => 'enumeration_failed',
		'LMS subtitle native media enumeration omitted its exact finite endpoints.' => 'enumeration_failed',
		'LMS subtitle contender native session unavailable.' => 'wait_connection_missing',
		'LMS subtitle native row-wait metadata unavailable.' => 'wait_metadata_failed',
		'LMS subtitle native holder transaction was lost.' => 'wait_metadata_failed',
		'LMS subtitle exact native version-row wait was not proved.' => 'wait_proof_missing',
		'Item media operation left a transaction active.'  => 'transaction_still_active',
		'LMS subtitle primitive returned a malformed result.' => 'primitive_result_malformed',
		'LMS subtitle native detached predecessor tombstone differs from its exact preimage.' => 'tombstone_preimage_mismatch',
		'LMS subtitle deletion postcommit window was not successful and idle.' => 'postcommit_window_failed',
		'LMS subtitle detached predecessor refusal receipt failed its exact terminal proof.' => 'tombstone_receipt_mismatch',
	);
	return $messages[ $message ] ?? 'unclassified_fixture_exception';
}

/**
 * Actual ordinary media writer and deleter on independent native sessions.
 *
 * @throws Editorial_Command_Rehearsal_Failure When a native proof is absent.
 * @throws Throwable Preserves the original child operation failure after finite observation.
 */
function editorial_rehearsal_item_media_race_child(): array {
	$GLOBALS['editorial_rehearsal_item_media_race_deadline'] = microtime( true ) + 30.0;
	editorial_rehearsal_item_media_race_stage( 'setup' );
	$family = (string) getenv( 'EDITORIAL_REHEARSAL_ITEM_MEDIA_FAMILY' );
	editorial_rehearsal_assert( in_array( $family, array( 'ordinary', 'legacy_translation_reconciliation', 'lms_subtitle_revision', 'pdf_replace', 'epub_replace', 'epub_attach', 'cross_item_reference', 'cross_item_reference_alias' ), true ), 'Invalid item media family.' );
	$is_reference_family      = in_array( $family, array( 'cross_item_reference', 'cross_item_reference_alias' ), true );
	$is_subtitle_family       = 'lms_subtitle_revision' === $family;
	$is_reconciliation_family = 'legacy_translation_reconciliation' === $family;

	$is_file_family = in_array( $family, array( 'pdf_replace', 'epub_replace', 'epub_attach' ), true );
	$order          = (string) getenv( 'EDITORIAL_REHEARSAL_ITEM_MEDIA_ORDER' );
	$index          = (string) getenv( 'EDITORIAL_REHEARSAL_CHILD_INDEX' );
	$barrier        = (string) getenv( 'EDITORIAL_REHEARSAL_BARRIER' );
	editorial_rehearsal_assert( in_array( $order, array( 'writer_first', 'deletion_first' ), true ) && in_array( $index, array( '0', '1' ), true ), 'Invalid item media worker.' );
	$owner = function_exists( 'posix_geteuid' ) ? posix_geteuid() : ( stat( '/proc/self' )['uid'] ?? -1 );
	$stat  = lstat( $barrier );
	editorial_rehearsal_assert( 1 === preg_match( '~\A/tmp/free-library-item-media-race-[a-f0-9]{12}\z~D', $barrier ) && is_dir( $barrier ) && ! is_link( $barrier ) && is_array( $stat ) && 0700 === ( $stat['mode'] & 0777 ) && $owner === $stat['uid'], 'Invalid item media barrier.' );
	$ids = array();
	foreach ( array( 'ROOT', 'TARGET' ) as $field ) {
		$value = (string) getenv( 'EDITORIAL_REHEARSAL_ITEM_MEDIA_' . $field );
		editorial_rehearsal_assert( 1 === preg_match( '/\A[1-9][0-9]*\z/D', $value ) && (int) $value > 0 && (string) (int) $value === $value, 'Invalid item media identity.' );
		$ids[ $field ] = (int) $value;
	}
	editorial_rehearsal_assert( $ids['TARGET'] >= $ids['ROOT'], 'Invalid item media tree order.' );
	$file_config  = array();
	$stage_path   = '';
	$stage_sha256 = '';
	$stage_bytes  = 0;
	if ( $is_file_family ) {
		$raw = (string) getenv( 'EDITORIAL_REHEARSAL_ITEM_MEDIA_FILE_CONFIG' );
		editorial_rehearsal_assert( strlen( $raw ) <= 1024, 'File-command configuration exceeded its bound.' );
		$file_config = json_decode( $raw, true );
		editorial_rehearsal_assert( is_array( $file_config ), 'Invalid file-command child configuration.' );
		editorial_rehearsal_item_media_file_config( $file_config, $family, $ids['TARGET'] );
		$stage_path   = $barrier . ( 'pdf_replace' === $family ? '/stage.pdf' : '/stage.epub' );
		$stage_sha256 = (string) getenv( 'EDITORIAL_REHEARSAL_ITEM_MEDIA_STAGE_SHA256' );
		$size         = (string) getenv( 'EDITORIAL_REHEARSAL_ITEM_MEDIA_STAGE_BYTES' );
		editorial_rehearsal_assert( 1 === preg_match( '/\A[a-f0-9]{64}\z/D', $stage_sha256 ) && 1 === preg_match( '/\A[1-9][0-9]*\z/D', $size ) && (string) (int) $size === $size && (int) $size < 65536, 'Invalid real stage hash or byte length.' );
		$stage_bytes = (int) $size;
		editorial_rehearsal_assert( ! is_link( $stage_path ) && is_file( $stage_path ) && is_readable( $stage_path ) && fileowner( $stage_path ) === $owner && 0600 === ( fileperms( $stage_path ) & 0777 ) && hash_file( 'sha256', $stage_path ) === $stage_sha256 && filesize( $stage_path ) === $stage_bytes, 'Child stage path is not the exact owned plaintext file.' );
	}
	$previous_umask = $is_subtitle_family ? umask( 0077 ) : null; // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_umask -- Owned CLI process writes protected fixture files only.

	$users = editorial_rehearsal_bootstrap();
	// Constructor setup stays inside this worker's owned disposable directory.
	add_filter(
		'upload_dir',
		static function ( array $uploads ) use ( $barrier ): array {
			$uploads['basedir'] = $barrier . '/uploads';
			$uploads['path']    = $uploads['basedir'];
			return $uploads;
		}
	);
	if ( $is_subtitle_family ) {
		add_filter(
			'free_library_private_media_root',
			static function () use ( $barrier ): string {
				return $barrier . '/private';
			}
		);
	}
	wp_set_current_user( $users['admin'] );
	global $wpdb;
	$original = $wpdb;
	// WordPress must load wpdb before this subclass is declared.
	if ( ! class_exists( 'Editorial_Item_Media_Race_DB', false ) ) {
		// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Both observers belong to this single native fixture, and wpdb is unavailable at inclusion.
		/**
		 * Native advisory observer loaded only after WordPress bootstrap.
		 */
		class Editorial_Item_Media_Race_DB extends wpdb {
			// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
			/**
			 * Native transaction-control attempts.
			 *
			 * @var string[]
			 */
			public array $controls = array();
			/**
			 * Exact native advisory attempts and result cells.
			 *
			 * @var array[]
			 */
			public array $locks = array();

			/**
			 * Actual writer-only local stage adapter.
			 *
			 * @var object|null
			 */
			public $race_local = null;

			/**
			 * Fixed owned stage path; never emitted.
			 *
			 * @var string
			 */
			public string $race_stage_path = '';

			/**
			 * Real expected plaintext SHA-256.
			 *
			 * @var string
			 */
			public string $race_stage_sha256 = '';

			/**
			 * Real expected plaintext byte length.
			 *
			 * @var int
			 */
			public int $race_stage_bytes = 0;

			/**
			 * Fixed admitted writer family.
			 *
			 * @var string
			 */
			public string $race_family = 'ordinary';

			/**
			 * Exact unmanaged source admitted by the native reference race.
			 *
			 * @var array<string,mixed>
			 */
			public array $race_reference_preimage = array();

			/**
			 * Exact direct or alias version supplied to the native writer.
			 *
			 * @var int
			 */
			public int $race_reference_supplied = 0;

			/**
			 * Native canonical predecessor preimage.
			 *
			 * @var array
			 */
			public array $race_subtitle_preimage = array();
			/**
			 * Actual immutable audit table.
			 *
			 * @var string
			 */
			public string $race_subtitle_audit_table = '';
			/**
			 * Actual successor insert identity.
			 *
			 * @var int
			 */
			public int $race_subtitle_successor = 0;
			/**
			 * Actual audit insert identity.
			 *
			 * @var int
			 */
			public int $race_subtitle_audit = 0;
			/**
			 * Exact locked predecessor native preimage observed.
			 *
			 * @var bool
			 */
			public bool $race_predecessor_current = false;

			/**
			 * Exact predecessor statement recognized before its native query.
			 *
			 * @var bool
			 */
			public bool $race_pred_query_observed = false;
			/**
			 * Finite native predecessor-write diagnostics, without SQL or messages.
			 *
			 * @var array
			 */
			public array $race_subtitle_write_diagnostic = array();
			/**
			 * Current missing predecessor observed after deletion.
			 *
			 * @var bool
			 */
			public bool $race_predecessor_missing = false;
			/**
			 * Exact detached pending-delete predecessor observed before finalization.
			 *
			 * @var bool
			 */
			public bool $race_predecessor_tombstone = false;
			/**
			 * Actual deletion commit paused while idle until the writer finished.
			 *
			 * @var bool
			 */
			public bool $race_postcommit_window = false;
			/**
			 * Exact native CAS deadlock rollback postimages proved while idle.
			 *
			 * @var bool
			 */
			public bool $race_writer_atomic_abort = false;
			/**
			 * Deletion observed the proved writer abort inside its actual transaction.
			 *
			 * @var bool
			 */
			public bool $race_writer_atomic_abort_observed = false;
			/**
			 * Exact target version enumeration proved.
			 *
			 * @var bool
			 */
			public bool $race_version_enumeration = false;
			/**
			 * Exact current enumerated native identities.
			 *
			 * @var int[]
			 */
			public array $race_enumerated_versions = array();

			/**
			 * Synthetic root identity.
			 *
			 * @var int
			 */
			public int $race_root = 0;

			/**
			 * Exact native items table.
			 *
			 * @var string
			 */
			public string $race_items_table = '';

			/**
			 * Exact native versions table.
			 *
			 * @var string
			 */
			public string $race_versions_table = '';

			/**
			 * Exact admitted native reconciliation all-items locking SELECT.
			 *
			 * @var string
			 */
			public string $race_current_items_sql = '';

			/**
			 * Exact native legacy target statement.
			 *
			 * @var string
			 */
			public string $race_legacy_target_sql = '';
			/**
			 * Exact mapped legacy translations table.
			 *
			 * @var string
			 */
			public string $race_translations_table = '';
			/**
			 * Exact native seeded legacy row.
			 *
			 * @var array
			 */
			public array $race_legacy_preimage = array();
			/**
			 * Cross-item reference fixture established its retained snapshot.
			 *
			 * @var bool
			 */
			public bool $race_snapshot_proved = false;
			/**
			 * Real current all-items locking read proved the admitted tree census.
			 *
			 * @var bool
			 */
			public bool $race_current_items_proved = false;
			/**
			 * Reconciliation cache proof follows the completed competing deletion.
			 *
			 * @var bool
			 */
			public bool $race_cache_wait_proved = false;

			/**
			 * Real locked legacy read preserved the exact preimage.
			 *
			 * @var bool
			 */
			public bool $race_legacy_row_observed = false;
			/**
			 * Exact current legacy target exists under its native row lock.
			 *
			 * @var bool
			 */
			public bool $race_legacy_target_proved = false;
			/**
			 * Exact current target read proved absence after deletion.
			 *
			 * @var bool
			 */
			public bool $race_legacy_target_missing_proved = false;

			/**
			 * Real reconciliation preparation reached its first transaction start.
			 *
			 * @var bool
			 */
			public bool $race_writer_prepared = false;

			/**
			 * Native target version insert identity.
			 *
			 * @var int
			 */
			public int $race_inserted_version = 0;

			/**
			 * Exact ready unmanaged native version envelope observed.
			 *
			 * @var bool
			 */
			public bool $race_readback_proved = false;

			/**
			 * Finite observed root, target or all-items wait SQL.
			 *
			 * @var string
			 */
			public string $race_wait_location = 'unavailable';

			/**
			 * A reconciliation advisory attempt outside the row-wait protocol.
			 *
			 * @var bool
			 */
			public bool $race_unexpected_advisory = false;

			/**
			 * Fixed actor order.
			 *
			 * @var string
			 */
			public string $race_order = '';
			/**
			 * Direct-child index.
			 *
			 * @var string
			 */
			public string $race_index = '';
			/**
			 * Owned private barrier directory.
			 *
			 * @var string
			 */
			public string $race_barrier = '';
			/**
			 * Synthetic shared advisory target.
			 *
			 * @var int
			 */
			public int $race_target = 0;
			/**
			 * Native database connection identity.
			 *
			 * @var int
			 */
			public int $race_connection = 0;
			/**
			 * Successful native holder result observed.
			 *
			 * @var bool
			 */
			public bool $race_held = false;
			/**
			 * Exact native advisory waiter observed.
			 *
			 * @var bool
			 */
			public bool $race_wait_proved = false;

			/**
			 * Observe native advisories without substituting operation results.
			 *
			 * @param string $query Native statement.
			 * @return int|bool Native wpdb query result.
			 */
			public function query( $query ) {
				$sql = trim( (string) $query );
				if ( preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)\b/', $sql ) ) {
					$this->controls[] = $sql;
				}
				if ( in_array( $this->race_family, array( 'cross_item_reference', 'cross_item_reference_alias' ), true ) ) {
					return $this->reference_query( (string) $query );
				}
				$is_lock = 1 === preg_match( "/\ASELECT GET_LOCK\('free_library_item_storage_([1-9][0-9]*)', ([05])\)\z/D", $sql, $match );
				if ( 'lms_subtitle_revision' === $this->race_family && ! $is_lock ) {
					return $this->subtitle_revision_query( (string) $query );
				}
				if ( 'legacy_translation_reconciliation' === $this->race_family && ! $is_lock ) {
					return $this->reconciliation_query( (string) $query );
				}
				$is_target = $is_lock && $this->race_target === (int) $match[1];
				if ( $is_target ) {
					if ( null !== $this->race_local ) {
						$this->assert_stage_materialized();
					}
					editorial_rehearsal_item_media_race_stage( 'locking' );
					if ( 'deletion_first' === $this->race_order && '1' === $this->race_index ) {
						editorial_rehearsal_assert( '5' === $match[2], 'Ordinary writer advisory timeout changed.' );
						editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'connection', (string) $this->race_connection );
						editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'attempting' );
					}
				}
				$result = parent::query( $query );
				if ( ! $is_lock ) {
					return $result;
				}
				$cells         = isset( $this->last_result[0] ) && is_object( $this->last_result[0] ) ? array_values( get_object_vars( $this->last_result[0] ) ) : array();
				$cell          = $cells[0] ?? null;
				$this->locks[] = array(
					'name'    => 'free_library_item_storage_' . $match[1],
					'timeout' => (int) $match[2],
					'result'  => null === $cell ? null : (string) $cell,
					'sql'     => $sql,
				);
				if ( $is_target && null !== $this->race_local ) {
					editorial_rehearsal_assert( '1' === (string) $cell, 'Native file-command advisory acquisition failed.' );
					$this->assert_stage_materialized();
				}
				if ( in_array( $this->race_family, array( 'ordinary', 'pdf_replace', 'epub_replace', 'epub_attach' ), true ) && $is_target && '0' === $this->race_index && ! $this->race_held ) {
					editorial_rehearsal_assert( false !== $result && '' === (string) $this->last_error && '1' === (string) $cell, 'Native item media advisory acquisition failed.' );
					$this->race_held = true;
					$saved           = editorial_rehearsal_item_media_db_cells( $this );
					try {
						editorial_rehearsal_item_media_race_stage( 'waiting' );
						editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'held' );
						if ( 'writer_first' === $this->race_order ) {
							editorial_rehearsal_item_media_race_wait( $this->race_barrier . '/contender_done' );
						} else {
							editorial_rehearsal_item_media_race_wait( $this->race_barrier . '/attempting' );
							$connection = file_get_contents( $this->race_barrier . '/connection', false, null, 0, 32 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded owned local CLI barrier/output; no remote URL.
							editorial_rehearsal_assert( is_string( $connection ) && 1 === preg_match( '/\A[1-9][0-9]*\z/D', $connection ) && (string) (int) $connection === $connection && (int) $connection !== $this->race_connection, 'Item media contender session unavailable.' );
							$lock_name = 'free_library_item_storage_' . $this->race_target;
							$expected  = $this->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, 5 );
							$deadline  = min( microtime( true ) + 3.0, $GLOBALS['editorial_rehearsal_item_media_race_deadline'] );
							editorial_rehearsal_item_media_race_stage( 'lock_wait' );
							$GLOBALS['editorial_rehearsal_lock_observation'] = 'timeout';
							do {
								$waiting        = $this->get_row( $this->prepare( 'SELECT STATE, INFO FROM information_schema.PROCESSLIST WHERE ID = %d', (int) $connection ), ARRAY_A );
								$metadata_error = '' !== (string) $this->last_error;
								$holder         = $this->get_var( $this->prepare( 'SELECT IS_USED_LOCK(%s)', $lock_name ) );
								$metadata_error = $metadata_error || '' !== (string) $this->last_error;
								if ( $metadata_error ) {
									$GLOBALS['editorial_rehearsal_lock_observation'] = 'metadata_error';
								}
								editorial_rehearsal_assert( ! $metadata_error, 'Item media advisory metadata unavailable.' );
								if ( is_array( $waiting ) && 0 === strcasecmp( (string) $waiting['STATE'], 'User lock' ) && $expected === $waiting['INFO'] && $this->race_connection === (int) $holder ) {
									$this->race_wait_proved                          = true;
									$GLOBALS['editorial_rehearsal_lock_observation'] = 'proved';
									break;
								}
								usleep( 10000 );
							} while ( microtime( true ) < $deadline );
							editorial_rehearsal_assert( $this->race_wait_proved, 'Item media native advisory wait was not proven.' );
						}
					} finally {
						foreach ( $saved as $property => $value ) {
							$this->{$property} = $value;
						}
					}
				}
				editorial_rehearsal_item_media_race_stage( 'operation' );
				return $result;
			}
			/** Require one actual local stage request and intact owned plaintext. */
			private function assert_stage_materialized(): void {
				clearstatcache( true, $this->race_stage_path );
				editorial_rehearsal_assert( null !== $this->race_local && 1 === $this->race_local->calls && ! is_link( $this->race_stage_path ) && is_file( $this->race_stage_path ) && is_readable( $this->race_stage_path ) && filesize( $this->race_stage_path ) === $this->race_stage_bytes && hash_file( 'sha256', $this->race_stage_path ) === $this->race_stage_sha256, 'File-command materialization did not reach the real stage before contention.' );
			}

			/**
			 * Preserve the native insert and observe only the admitted synthetic row.
			 *
			 * @param string     $table Native table.
			 * @param array      $data Native insert envelope.
			 * @param array|null $format Native field formats.
			 * @return int|false Native result.
			 */
			public function insert( $table, $data, $format = null ) {
				$result = parent::insert( $table, $data, $format );
				if ( 'lms_subtitle_revision' === $this->race_family && in_array( $table, array( $this->race_versions_table, $this->race_subtitle_audit_table ), true ) ) {
					editorial_rehearsal_assert( 'writer_first' === $this->race_order && '0' === $this->race_index && 1 === $result && '' === $this->last_error && (int) $this->insert_id > 0 && $this->race_predecessor_current && (int) ( $data['item_id'] ?? 0 ) === $this->race_target, 'LMS subtitle native insert escaped the admitted writer or target.' );
					$id = (int) $this->insert_id;
					if ( $this->race_versions_table === $table ) {
						editorial_rehearsal_assert( 0 === $this->race_subtitle_successor, 'LMS subtitle inserted more than one successor.' );
						$this->race_subtitle_successor = $id;
					} else {
						editorial_rehearsal_assert( 0 === $this->race_subtitle_audit && $this->race_subtitle_successor > 0, 'LMS subtitle audit insertion lost the exact successor.' );
						$this->race_subtitle_audit = $id;
					}
					$saved = editorial_rehearsal_item_media_db_cells( $this );
					try {
						// Fixture-only readback; retain the actual insert return and all seven cells.
						$row = $this->get_row( $this->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
						editorial_rehearsal_assert( is_array( $row ) && '' === $this->last_error && (int) $row['id'] === $id && (int) $row['item_id'] === $this->race_target && true === Free_Library_Transaction_State::is_active( $this ), 'LMS subtitle actual native insert readback or transaction proof failed.' );
						foreach ( $data as $field => $value ) {
							editorial_rehearsal_assert( array_key_exists( $field, $row ) && ( null === $value ? null === $row[ $field ] : (string) $value === (string) $row[ $field ] ), 'LMS subtitle persisted insert differs from its actual native envelope.' );
						}
					} finally {
						foreach ( $saved as $property => $value ) {
							$this->{$property} = $value;
						}
					}
				}
				if ( 'legacy_translation_reconciliation' === $this->race_family && $this->race_versions_table === $table && (int) ( $data['item_id'] ?? 0 ) === $this->race_target ) {
					editorial_rehearsal_assert( 'writer_first' === $this->race_order && 1 === $result && (int) $this->insert_id > 0 && '' === $this->last_error && 0 === $this->race_inserted_version && $this->race_legacy_target_proved, 'Legacy import native target insertion failed or occurred after deletion.' );
					$this->race_inserted_version = (int) $this->insert_id;
				}
				return $result;
			}

			/**
			 * Observe real reference/source locks without replacing SQL results.
			 *
			 * @param string $query Native statement.
			 * @return int|bool Native result.
			 */
			private function reference_query( string $query ) {
				$sql         = trim( $query );
				$normalized  = str_replace( '`', '', $sql );
				$is_writer   = ( 'writer_first' === $this->race_order ) === ( '0' === $this->race_index );
				$source_sql  = $this->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $this->race_versions_table, (int) ( $this->race_reference_preimage['id'] ?? 0 ) );
				$delete_sql  = $this->prepare( 'SELECT id FROM %i WHERE item_id = %d ORDER BY id ASC FOR UPDATE', $this->race_versions_table, $this->race_root );
				$is_source   = $is_writer && str_replace( '`', '', $source_sql ) === $normalized;
				$is_delete   = ! $is_writer && str_replace( '`', '', $delete_sql ) === $normalized;
				$is_snapshot = ! $is_writer && 'writer_first' === $this->race_order && 'START TRANSACTION' === $sql;
				$is_lineage  = ! $is_writer && str_starts_with( $normalized, 'SELECT id, item_id, source_version_id, source_type, source_value, provider_managed, version_role, readiness_status FROM ' . $this->race_versions_table );
				if ( '1' === $this->race_index && ( $is_source || $is_delete ) ) {
					editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'connection', (string) $this->race_connection );
					editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'attempting' );
				}
				$result = parent::query( $query );
				if ( ! $is_snapshot && ! $is_source && ! $is_delete && ! $is_lineage ) {
					return $result;
				}
				$saved = editorial_rehearsal_item_media_db_cells( $this );
				try {
					if ( $is_snapshot || ( $is_lineage && 'writer_first' === $this->race_order ) ) {
						$empty = $this->get_var( $this->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $this->race_versions_table, $this->race_target ) );
						editorial_rehearsal_assert( '0' === (string) $empty && '' === $this->last_error && true === Free_Library_Transaction_State::is_active( $this ), 'Reference deletion did not retain its stale empty RR snapshot.' );
						$this->race_snapshot_proved = true;
					}
					if ( '0' === $this->race_index && ! $this->race_held && ( ( $is_source && true === Free_Library_Transaction_State::is_active( $this ) ) || $is_delete ) ) {
						editorial_rehearsal_assert( 1 === $result && '' === $saved['last_error'], 'Reference holder failed its actual source row lock.' );
						$this->race_held = true;
						$this->hold_subtitle_row( 'writer_first' === $this->race_order ? $delete_sql : $source_sql, 'canonical_reference' );
					}
					if ( $is_lineage && 'writer_first' === $this->race_order ) {
						editorial_rehearsal_assert( str_ends_with( $normalized, 'ORDER BY id ASC FOR UPDATE' ) && ( 'cross_item_reference_alias' === $this->race_family ? 2 : 1 ) === $result, 'Current lineage read missed the committed reference after its row wait.' );
						$targets = array_filter( $saved['last_result'], fn( $row ) => (int) $row->item_id === $this->race_target && (int) $row->source_version_id === (int) $this->race_reference_preimage['id'] );
						editorial_rehearsal_assert( 1 === count( $targets ), 'Current lineage read omitted the exact new target reference.' );
						$this->race_readback_proved = true;
					}
				} finally {
					foreach ( $saved as $property => $value ) {
						$this->{$property} = $value;
					}
				}
				return $result;
			}

			/**
			 * Observe the exact real predecessor and media enumeration statements.
			 *
			 * @param string $query Actual native statement.
			 * @return int|bool Actual native query result.
			 */
			private function subtitle_revision_query( string $query ) {
				$sql             = trim( $query );
				$normalized      = str_replace( '`', '', $sql );
				$is_writer       = ( 'writer_first' === $this->race_order ) === ( '0' === $this->race_index );
				$predecessor_sql = $this->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $this->race_versions_table, (int) ( $this->race_subtitle_preimage['id'] ?? 0 ) );
				$enumeration_sql = $this->prepare( 'SELECT id FROM %i WHERE item_id = %d ORDER BY id ASC FOR UPDATE', $this->race_versions_table, $this->race_target );
				$is_predecessor  = $is_writer && str_replace( '`', '', $predecessor_sql ) === $normalized;
				$is_enumeration  = ! $is_writer && str_replace( '`', '', $enumeration_sql ) === $normalized;
				$is_contender    = '1' === $this->race_index && ( $is_predecessor || $is_enumeration );
				$is_postcommit   = 'deletion_first' === $this->race_order && '0' === $this->race_index && 'COMMIT AND NO CHAIN NO RELEASE' === $sql;
				// Exercise the current-read race after the real delete preflight has passed.
				// Its earlier lineage lock must finish before the writer holds this row.
				if ( 'writer_first' === $this->race_order && $is_predecessor ) {
					editorial_rehearsal_item_media_race_stage( 'waiting' );
					editorial_rehearsal_item_media_race_wait( $this->race_barrier . '/delete_preflight_ready' );
				}
				if ( 'writer_first' === $this->race_order && ! $is_writer && 'START TRANSACTION' === $sql ) {
					editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $this ), 'LMS subtitle delete preflight did not finish while idle.' );
					editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'delete_preflight_ready' );
					editorial_rehearsal_item_media_race_wait( $this->race_barrier . '/held' );
				}
				if ( $is_predecessor ) {
					$this->race_pred_query_observed = true;
				}
				if ( $is_contender ) {
					editorial_rehearsal_item_media_race_stage( 'locking' );
					editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'connection', (string) $this->race_connection );
					editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'attempting' );
				}
				$result = parent::query( $query );
				if ( ! $is_predecessor && ! $is_enumeration && ! $is_postcommit ) {
					if ( $is_writer && str_starts_with( $normalized, 'UPDATE ' . $this->race_versions_table . ' SET ' ) && str_contains( $normalized, "readiness_status = 'quarantined'" ) ) {
						$errno                                = $this->dbh instanceof mysqli ? mysqli_errno( $this->dbh ) : -1; // phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_errno -- Observe native errno immediately after the real fixture CAS; wpdb exposes no equivalent errno cell.
						$this->race_subtitle_write_diagnostic = array(
							'affected' => is_int( $result ) && in_array( $result, array( 0, 1 ), true ) ? $result : -1,
							'failed'   => false === $result,
							'error'    => in_array( $errno, array( 0, 1205, 1213 ), true ) ? $errno : -1,
						);
					}
					return $result;
				}
				$saved = editorial_rehearsal_item_media_db_cells( $this );
				try {
					if ( $is_postcommit ) {
						editorial_rehearsal_assert( 0 === $result && '' === $saved['last_error'] && $this->race_version_enumeration && $this->race_wait_proved && false === Free_Library_Transaction_State::is_active( $this ), 'LMS subtitle deletion postcommit window was not successful and idle.' );
						editorial_rehearsal_item_media_race_stage( 'waiting' );
						editorial_rehearsal_item_media_race_wait( $this->race_barrier . '/contender_done' );
						editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $this ), 'LMS subtitle deletion postcommit window was not successful and idle.' );
						$this->race_postcommit_window = true;
						editorial_rehearsal_item_media_race_stage( 'operation' );
						return $result;
					}
					editorial_rehearsal_assert( is_int( $result ) && $result >= 0 && '' === $this->last_error && is_array( $saved['last_result'] ) && count( $saved['last_result'] ) === $result && true === Free_Library_Transaction_State::is_active( $this ), 'LMS subtitle current read was not successful inside its real transaction.' );
					if ( $is_predecessor ) {
						editorial_rehearsal_assert( 1 === $result, 'LMS subtitle current predecessor contradicted the admitted order.' );
						$row = $saved['last_result'][0];
						if ( 'writer_first' === $this->race_order ) {
							editorial_rehearsal_assert( $row instanceof stdClass && stdClass::class === get_class( $row ) && get_object_vars( $row ) === $this->race_subtitle_preimage, 'LMS subtitle holder did not read the exact canonical predecessor preimage.' );
							$this->race_predecessor_current = true;
						} else {
							editorial_rehearsal_assert( $row instanceof stdClass && stdClass::class === get_class( $row ), 'LMS subtitle native detached predecessor tombstone differs from its exact preimage.' );
							$actual   = get_object_vars( $row );
							$expected = $this->race_subtitle_preimage;
							$metadata = json_decode( (string) ( $actual['source_metadata'] ?? '' ), true );
							$original = json_decode( (string) $expected['source_metadata'], true );
							$pending  = $metadata['delete_pending'] ?? null;
							$stamp    = is_array( $pending ) ? ( $pending['requested_at_gmt'] ?? null ) : null;
							$time     = is_string( $stamp ) ? DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $stamp, new DateTimeZone( 'UTC' ) ) : false;
							editorial_rehearsal_assert(
								false !== $time && $time->format( 'Y-m-d H:i:s' ) === $stamp && array(
									'requested_item_id' => $this->race_target,
									'requested_at_gmt'  => $stamp,
									'attempts'          => 0,
									'last_error'        => '',
								) === $pending && is_array( $original ),
								'LMS subtitle native detached predecessor tombstone differs from its exact preimage.'
							);
							$original['delete_pending']   = $pending;
							$expected['item_id']          = is_int( $expected['item_id'] ) ? 0 : '0';
							$expected['is_primary']       = is_int( $expected['is_primary'] ) ? 0 : '0';
							$expected['readiness_status'] = 'pending_delete';
							$expected['source_metadata']  = wp_json_encode( $original, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
							editorial_rehearsal_assert( $actual === $expected, 'LMS subtitle native detached predecessor tombstone differs from its exact preimage.' );
							$this->race_predecessor_tombstone = true;
						}
					} else {
						$ids = array();
						foreach ( $saved['last_result'] as $row ) {
							editorial_rehearsal_assert( $row instanceof stdClass && stdClass::class === get_class( $row ) && array( 'id' ) === array_keys( get_object_vars( $row ) ) && ( is_int( $row->id ) || is_string( $row->id ) ) && 1 === preg_match( '/\A[1-9][0-9]*\z/D', (string) $row->id ) && (string) (int) $row->id === (string) $row->id, 'LMS subtitle native media enumeration identity malformed.' );
							$ids[] = (int) $row->id;
						}
						$expected_count = 1;
						if ( 'writer_first' === $this->race_order ) {
							editorial_rehearsal_item_media_race_wait( $this->race_barrier . '/contender_done' );
							$token = file_get_contents( $this->race_barrier . '/contender_done', false, null, 0, 64 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded fixed owned private CLI barrier token only.
							editorial_rehearsal_assert( in_array( $token, array( 'committed_history', 'atomic_deadlock_abort' ), true ), 'LMS subtitle writer completion token was not an admitted exact outcome.' );
							$expected_count = 'committed_history' === $token ? 2 : 1;
							if ( 'atomic_deadlock_abort' === $token ) {
								$current = $this->get_row( $predecessor_sql, ARRAY_A );
								editorial_rehearsal_assert( '' === $this->last_error && $current === $this->race_subtitle_preimage && array( (int) $this->race_subtitle_preimage['id'] ) === $ids, 'LMS subtitle deletion did not observe the exact atomic abort predecessor.' );
								editorial_rehearsal_assert( 0 === (int) $this->get_var( $this->prepare( 'SELECT COUNT(*) FROM %i', $this->race_subtitle_audit_table ) ) && '' === $this->last_error && true === Free_Library_Transaction_State::is_active( $this ), 'LMS subtitle deletion did not observe the exact atomic abort predecessor.' );
								$this->race_writer_atomic_abort_observed = true;
							}
						}
						editorial_rehearsal_assert( in_array( (int) $this->race_subtitle_preimage['id'], $ids, true ) && count( $ids ) === count( array_unique( $ids ) ) && count( $ids ) === $expected_count, 'LMS subtitle native media enumeration omitted its exact finite endpoints.' );
						$this->race_enumerated_versions = $ids;
						$this->race_version_enumeration = true;
					}
					if ( '0' === $this->race_index && ! $this->race_held ) {
						$this->race_held = true;
						$this->hold_subtitle_row( 'writer_first' === $this->race_order ? $enumeration_sql : $predecessor_sql, 'writer_first' === $this->race_order ? 'version_enumeration' : 'predecessor' );
					}
				} finally {
					foreach ( $saved as $property => $value ) {
						$this->{$property} = $value;
					}
				}
				return $result;
			}

			/**
			 * Prove one pre-admitted native version-row wait, then release the holder.
			 *
			 * @param string $expected Exact admitted waiter SQL.
			 * @param string $location Finite wait location.
			 */
			private function hold_subtitle_row( string $expected, string $location ): void {
				editorial_rehearsal_item_media_race_stage( 'waiting' );
				editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'held' );
				editorial_rehearsal_item_media_race_wait( $this->race_barrier . '/attempting' );
				$connection = file_get_contents( $this->race_barrier . '/connection', false, null, 0, 32 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded owned private CLI barrier only.
				editorial_rehearsal_assert( is_string( $connection ) && 1 === preg_match( '/\A[1-9][0-9]*\z/D', $connection ) && (string) (int) $connection === $connection && (int) $connection !== $this->race_connection, 'LMS subtitle contender native session unavailable.' );
				$deadline = min( microtime( true ) + 3.0, $GLOBALS['editorial_rehearsal_item_media_race_deadline'] );
				editorial_rehearsal_item_media_race_stage( 'lock_wait' );
				$GLOBALS['editorial_rehearsal_lock_observation'] = 'timeout';
				do {
					$state          = $this->get_var( $this->prepare( 'SELECT trx_state FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = %d', (int) $connection ) );
					$metadata_error = '' !== $this->last_error;
					$waiting        = $this->get_row( $this->prepare( 'SELECT INFO FROM information_schema.PROCESSLIST WHERE ID = %d', (int) $connection ), ARRAY_A );
					$metadata_error = $metadata_error || '' !== $this->last_error;
					if ( $metadata_error ) {
						$GLOBALS['editorial_rehearsal_lock_observation'] = 'metadata_error';
					}
					editorial_rehearsal_assert( ! $metadata_error, 'LMS subtitle native row-wait metadata unavailable.' );
					if ( 'LOCK WAIT' === $state && is_array( $waiting ) && is_string( $waiting['INFO'] ?? null ) && str_replace( '`', '', $expected ) === str_replace( '`', '', $waiting['INFO'] ) ) {
						editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $this ), 'LMS subtitle native holder transaction was lost.' );
						$this->race_wait_proved                          = true;
						$this->race_wait_location                        = $location;
						$GLOBALS['editorial_rehearsal_lock_observation'] = 'proved';
						break;
					}
					// InnoDB refreshes its INNODB_TRX snapshot only after 100 ms
					// without a read: a faster poll keeps reading the first one,
					// taken before the second worker reached its lock.
					usleep( 150000 );
				} while ( microtime( true ) < $deadline );
				editorial_rehearsal_assert( $this->race_wait_proved, 'LMS subtitle exact native version-row wait was not proved.' );
				editorial_rehearsal_item_media_race_stage( 'operation' );
			}

			/**
			 * Observe only the fixed reconciliation row-wait protocol.
			 *
			 * @param string $query Native statement.
			 * @return int|bool Native result.
			 */
			private function reconciliation_query( string $query ) {
				$sql        = trim( $query );
				$normalized = str_replace( '`', '', $sql );
				$is_writer  = ( 'writer_first' === $this->race_order ) === ( '0' === $this->race_index );
				if ( $is_writer && ! $this->race_cache_wait_proved && str_starts_with( $normalized, 'SELECT option_name, option_value FROM ' ) ) {
					$cache_sql = $this->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name=%s LIMIT 2', $this->options, 'free_library_public_cache_version' );
					if ( str_replace( '`', '', $cache_sql ) === $normalized ) {
						// The media transactions still race; their independent cache proofs do not.
						editorial_rehearsal_assert( $this->race_current_items_proved && false === Free_Library_Transaction_State::is_active( $this ), 'Legacy cache coordination began before native media closure.' );
						editorial_rehearsal_item_media_race_wait( $this->race_barrier . '/legacy_delete_complete' );
						editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $this ), 'Legacy cache coordination lost idle ownership.' );
						$this->race_cache_wait_proved = true;
					}
				}

				if ( preg_match( '/\ASELECT GET_LOCK\b/i', $sql ) ) {
					$this->race_unexpected_advisory = true;
				}
				$is_items   = str_replace( '`', '', $this->race_current_items_sql ) === $normalized;
				$root_sql   = $this->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $this->race_items_table, $this->race_root );
				$target_sql = $this->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $this->race_items_table, $this->race_target );
				$is_root    = str_replace( '`', '', $root_sql ) === $normalized;
				$is_target  = str_replace( '`', '', $target_sql ) === $normalized;
				if ( 'deletion_first' === $this->race_order && '1' === $this->race_index && 'START TRANSACTION' === $sql && ! $this->race_writer_prepared ) {
					$this->race_writer_prepared = true;
					editorial_rehearsal_item_media_race_stage( 'waiting' );
					editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'writer_prepared' );
					editorial_rehearsal_item_media_race_wait( $this->race_barrier . '/held' );
				}
				$is_contender = '1' === $this->race_index && ( ( 'writer_first' === $this->race_order && ( $is_root || $is_target ) ) || ( 'deletion_first' === $this->race_order && $is_items ) );
				if ( $is_contender ) {
					editorial_rehearsal_item_media_race_stage( 'locking' );
					editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'connection', (string) $this->race_connection );
					editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'attempting' );
				}
				$result    = parent::query( $query );
				$is_holder = '0' === $this->race_index && ! $this->race_held && ( ( 'writer_first' === $this->race_order && $is_items ) || ( 'deletion_first' === $this->race_order && $is_target ) );
				$this->observe_legacy_query( $normalized, $result );
				if ( $is_holder ) {
					$saved = editorial_rehearsal_item_media_db_cells( $this );
					try {
						editorial_rehearsal_assert( is_int( $result ) && $result >= 0 && '' === $this->last_error && is_array( $saved['last_result'] ) && count( $saved['last_result'] ) === $result && true === Free_Library_Transaction_State::is_active( $this ), 'Legacy import holder current read was not active and successful.' );
						if ( $is_items ) {
							editorial_rehearsal_assert( $this->race_current_items_proved, 'Legacy import holder omitted the exact current target tree.' );
						} else {
							editorial_rehearsal_assert( 1 === $result && (int) ( $saved['last_result'][0]->id ?? 0 ) === $this->race_target, 'Deletion holder did not lock the exact current target.' );
						}
						$this->race_held = true;
						$this->hold_reconciliation_row( $root_sql, $target_sql );
					} finally {
						foreach ( $saved as $property => $value ) {
							$this->{$property} = $value;
						}
					}
				}
				return $result;
			}

			/**
			 * Observe actual locked producer reads, restoring all seven wpdb cells.
			 *
			 * @param string   $sql Normalized native SQL.
			 * @param int|bool $result Native result.
			 */
			private function observe_legacy_query( string $sql, $result ): void {
				$is_writer   = ( 'writer_first' === $this->race_order ) === ( '0' === $this->race_index );
				$is_items    = str_replace( '`', '', $this->race_current_items_sql ) === $sql;
				$is_legacy   = "SELECT * FROM {$this->race_translations_table} WHERE source_type IN ('google_drive','media_library_id','local_file','url') ORDER BY id ASC FOR UPDATE" === $sql;
				$is_target   = str_replace( '`', '', $this->race_legacy_target_sql ) === $sql;
				$is_readback = $this->race_inserted_version > 0 && str_replace( '`', '', $this->prepare( 'SELECT * FROM %i WHERE id = %d AND item_id = %d FOR UPDATE', $this->race_versions_table, $this->race_inserted_version, $this->race_target ) ) === $sql;
				if ( ! $is_writer || ( ! $is_items && ! $is_legacy && ! $is_target && ! $is_readback ) ) {
					return;
				}
				$saved = editorial_rehearsal_item_media_db_cells( $this );
				try {
					editorial_rehearsal_assert( is_int( $result ) && $result >= 0 && '' === $this->last_error && is_array( $saved['last_result'] ) && count( $saved['last_result'] ) === $result && true === Free_Library_Transaction_State::is_active( $this ), 'Legacy import native observation did not retain its active transaction.' );
					if ( $is_items ) {
						$seen        = array();
						$previous_id = 0;
						foreach ( $saved['last_result'] as $row ) {
							editorial_rehearsal_assert( $row instanceof stdClass && stdClass::class === get_class( $row ) && array( 'id', 'language_code', 'book_language' ) === array_keys( get_object_vars( $row ) ) && (int) $row->id > $previous_id && null === $row->book_language, 'Legacy import current items envelope or virtual language alias malformed.' );
							$previous_id = (int) $row->id;
							$seen[]      = $previous_id;
							if ( in_array( $previous_id, array( $this->race_root, $this->race_target ), true ) ) {
								editorial_rehearsal_assert( 'en' === $row->language_code, 'Legacy import current item language changed.' );
							}
						}
						$tree_present = 'writer_first' === $this->race_order;
						editorial_rehearsal_assert( in_array( $this->race_root, $seen, true ) === $tree_present && in_array( $this->race_target, $seen, true ) === $tree_present, 'Legacy import current locking read contradicted the admitted target tree census.' );
						$this->race_current_items_proved = true;
					} elseif ( $is_legacy ) {
						editorial_rehearsal_assert( $this->race_current_items_proved && 1 === $result && $saved['last_result'][0] instanceof stdClass && stdClass::class === get_class( $saved['last_result'][0] ) && get_object_vars( $saved['last_result'][0] ) === $this->race_legacy_preimage, 'Legacy import locked historical row did not preserve its exact preimage.' );
						$this->race_legacy_row_observed = true;
					} elseif ( $is_target ) {
						editorial_rehearsal_assert( $this->race_legacy_row_observed && ( 'writer_first' === $this->race_order ? 1 : 0 ) === $result, 'Legacy import current target read contradicted the admitted race outcome.' );
						if ( 1 === $result ) {
							$row = $saved['last_result'][0];
							editorial_rehearsal_assert( $row instanceof stdClass && stdClass::class === get_class( $row ) && array( 'id' ) === array_keys( get_object_vars( $row ) ) && ( is_int( $row->id ) || is_string( $row->id ) ) && 1 === preg_match( '/\A[1-9][0-9]*\z/D', (string) $row->id ) && (string) (int) $row->id === (string) $row->id && $this->race_target === (int) $row->id, 'Legacy import current target row was not the exact canonical identity.' );
							$this->race_legacy_target_proved = true;
						} else {
							$this->race_legacy_target_missing_proved = true;
						}
					} else {
						$row      = 1 === $result && is_object( $saved['last_result'][0] ) ? get_object_vars( $saved['last_result'][0] ) : array();
						$metadata = json_decode( (string) ( $row['source_metadata'] ?? '' ), true );
						$marker   = array(
							'id'           => (int) $this->race_legacy_preimage['id'],
							'source_type'  => 'local_file',
							'source_value' => $this->race_legacy_preimage['source_value'],
						);
						editorial_rehearsal_assert( $this->race_legacy_target_proved && 1 === $result && (int) ( $row['id'] ?? 0 ) === $this->race_inserted_version && (int) ( $row['item_id'] ?? 0 ) === $this->race_target && 'local_file' === ( $row['source_type'] ?? null ) && ( $row['source_value'] ?? null ) === $this->race_legacy_preimage['source_value'] && hash( 'sha256', 'local_file:' . $this->race_legacy_preimage['source_value'] ) === ( $row['source_hash'] ?? null ) && 'translated_document' === ( $row['version_role'] ?? null ) && 'pdf' === ( $row['file_type'] ?? null ) && 'en' === ( $row['language_code'] ?? null ) && 'original' === ( $row['timeline_group'] ?? null ) && 'ready' === ( $row['readiness_status'] ?? null ) && 0 === (int) ( $row['author_id'] ?? -1 ) && 0 === (int) ( $row['provider_managed'] ?? -1 ) && 0 === (int) ( $row['is_encrypted'] ?? -1 ) && '' === ( $row['variant_label'] ?? null ) && 'legacy-race-translation.pdf' === ( $row['original_filename'] ?? null ) && array_key_exists( 'source_version_id', $row ) && null === $row['source_version_id'] && array( 'legacy_translation' => $marker ) === $metadata, 'Legacy import actual production derivative readback failed.' );
						$this->race_readback_proved = true;
					}
				} finally {
					foreach ( $saved as $property => $value ) {
						$this->{$property} = $value;
					}
				}
			}

			/**
			 * Require the exact contender transaction and finite admitted SQL.
			 *
			 * @param string $root_sql Native current root SELECT.
			 * @param string $target_sql Native current target SELECT.
			 */
			private function hold_reconciliation_row( string $root_sql, string $target_sql ): void {
				editorial_rehearsal_item_media_race_stage( 'waiting' );
				editorial_rehearsal_toc_author_race_signal( $this->race_barrier, 'held' );
				editorial_rehearsal_item_media_race_wait( $this->race_barrier . '/attempting' );
				$connection = file_get_contents( $this->race_barrier . '/connection', false, null, 0, 32 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded owned local CLI barrier; no remote URL.
				editorial_rehearsal_assert( is_string( $connection ) && 1 === preg_match( '/\A[1-9][0-9]*\z/D', $connection ) && (string) (int) $connection === $connection && (int) $connection !== $this->race_connection, 'Reconciliation contender connection unavailable.' );
				$admitted = 'writer_first' === $this->race_order
					? array(
						str_replace( '`', '', $root_sql ) => 'root',
						str_replace( '`', '', $target_sql ) => $this->race_root === $this->race_target ? 'root' : 'target',
					)
					: array( str_replace( '`', '', $this->race_current_items_sql ) => 'items_scan' );
				$deadline = min( microtime( true ) + 3.0, $GLOBALS['editorial_rehearsal_item_media_race_deadline'] );
				editorial_rehearsal_item_media_race_stage( 'lock_wait' );
				$GLOBALS['editorial_rehearsal_lock_observation'] = 'timeout';
				do {
					$state          = $this->get_var( $this->prepare( 'SELECT trx_state FROM information_schema.INNODB_TRX WHERE trx_mysql_thread_id = %d', (int) $connection ) );
					$metadata_error = '' !== (string) $this->last_error;
					$waiting        = $this->get_row( $this->prepare( 'SELECT INFO FROM information_schema.PROCESSLIST WHERE ID = %d', (int) $connection ), ARRAY_A );
					$metadata_error = $metadata_error || '' !== (string) $this->last_error;
					if ( $metadata_error ) {
						$GLOBALS['editorial_rehearsal_lock_observation'] = 'metadata_error';
					}
					editorial_rehearsal_assert( ! $metadata_error, 'Reconciliation row-wait metadata unavailable.' );
					$observed = is_array( $waiting ) && is_string( $waiting['INFO'] ?? null ) ? str_replace( '`', '', $waiting['INFO'] ) : '';
					if ( 'LOCK WAIT' === $state && isset( $admitted[ $observed ] ) ) {
						editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $this ), 'Reconciliation holder transaction was lost.' );
						$this->race_wait_proved                          = true;
						$this->race_wait_location                        = $admitted[ $observed ];
						$GLOBALS['editorial_rehearsal_lock_observation'] = 'proved';
						break;
					}
					// InnoDB refreshes its INNODB_TRX snapshot only after 100 ms
					// without a read: a faster poll keeps reading the first one,
					// taken before the second worker reached its lock.
					usleep( 150000 );
				} while ( microtime( true ) < $deadline );
				editorial_rehearsal_assert( $this->race_wait_proved, 'Reconciliation native item-tree row wait was not proven.' );
				editorial_rehearsal_item_media_race_stage( 'operation' );
			}
		}
	}
	$child = new Editorial_Item_Media_Race_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$child->set_prefix( $original->prefix );
	$child->suppress_errors( true );
	$GLOBALS['wpdb'] = $child;

	$subtitle_primitive_code   = 'none';
	$subtitle_primitive_status = 0;
	try {
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $child ), 'Item media worker starts in a transaction.' );
		$connection = $child->get_var( 'SELECT CONNECTION_ID()' );
		editorial_rehearsal_assert( is_numeric( $connection ) && (int) $connection > 0 && '' === (string) $child->last_error, 'Item media connection lookup failed.' );
		$child->race_connection     = (int) $connection;
		$child->race_order          = $order;
		$child->race_index          = $index;
		$child->race_barrier        = $barrier;
		$child->race_target         = $ids['TARGET'];
		$child->race_family         = $family;
		$child->race_root           = $ids['ROOT'];
		$child->race_items_table    = editorial_rehearsal_table( 'items' );
		$child->race_versions_table = editorial_rehearsal_table( 'item_versions' );
		if ( $is_reference_family ) {
			editorial_rehearsal_item_media_repeatable_read( $child );
			editorial_rehearsal_item_media_innodb( $child, array( $child->race_items_table, $child->race_versions_table ) );
			$rows = $child->get_results( $child->prepare( 'SELECT * FROM %i WHERE item_id = %d', $child->race_versions_table, $ids['ROOT'] ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows ) && 1 === count( $rows ) && '' === $child->last_error && 'youtube' === $rows[0]['source_type'] && 0 === (int) $rows[0]['provider_managed'] && 'ready' === $rows[0]['readiness_status'], 'Reference race requires one unmanaged ready source.' );
			$child->race_reference_preimage = $rows[0];
			$child->race_reference_supplied = (int) $rows[0]['id'];
			if ( 'cross_item_reference_alias' === $family ) {
				$aliases = $child->get_results( $child->prepare( 'SELECT * FROM %i WHERE source_version_id = %d', $child->race_versions_table, (int) $rows[0]['id'] ), ARRAY_A );
				editorial_rehearsal_assert( is_array( $aliases ) && 1 === count( $aliases ) && '' === $child->last_error && (int) $aliases[0]['item_id'] > 0 && (int) $aliases[0]['item_id'] !== $ids['TARGET'] && 'ready' === $aliases[0]['readiness_status'] && 0 === (int) $aliases[0]['provider_managed'] && 'AbCdEfGhI_1' === $aliases[0]['source_value'], 'Alias race requires one exact ready unmanaged supplied row.' );
				$child->race_reference_supplied = (int) $aliases[0]['id'];
			}
		}
		if ( $is_file_family ) {
			editorial_rehearsal_assert( $file_config['actor'] === $users['admin'] && get_current_user_id() === $users['admin'], 'File-command actor must be the native admin principal.' );
			$child->race_stage_path   = $stage_path;
			$child->race_stage_sha256 = $stage_sha256;
			$child->race_stage_bytes  = $stage_bytes;
		}
		if ( 'legacy_translation_reconciliation' === $family ) {
			$child->race_current_items_sql = $child->prepare( 'SELECT id,language_code,NULL AS book_language FROM %i ORDER BY id ASC FOR UPDATE', $child->race_items_table );
			$saved                         = editorial_rehearsal_item_media_db_cells( $child );
			try {
				$legacy_columns = $child->get_results( $child->prepare( 'SELECT COLUMN_NAME AS column_name FROM information_schema.COLUMNS WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) AND CAST(COLUMN_NAME AS BINARY)=CAST(%s AS BINARY) LIMIT 2', $child->race_items_table, 'book_language' ), ARRAY_A );
				editorial_rehearsal_assert( array() === $legacy_columns && '' === $child->last_error, 'Legacy import fixture requires the fresh canonical item schema with no physical book_language.' );
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $child ) && 0 === $child->query( 'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) && '' === $child->last_error, 'Legacy import actor could not set native repeatable read while idle.' );
				$server = $child->get_var( 'SELECT VERSION()' );
				editorial_rehearsal_assert( is_string( $server ) && '' === $child->last_error, 'Legacy import native server identity unavailable.' );
				$isolation_sql = str_contains( $server, 'MariaDB' ) ? 'SELECT @@SESSION.tx_isolation' : 'SELECT @@SESSION.transaction_isolation';
				editorial_rehearsal_assert( 'REPEATABLE-READ' === $child->get_var( $isolation_sql ) && '' === $child->last_error && false === Free_Library_Transaction_State::is_active( $child ), 'Legacy import actor repeatable-read readback failed.' );
				editorial_rehearsal_item_media_innodb( $child, array( $child->race_items_table, $child->race_versions_table, $child->prefix . 'free_library_item_translations' ) );
			} finally {
				foreach ( $saved as $property => $value ) {
					$child->{$property} = $value;
				}
			}
			$child->race_translations_table = $child->prefix . 'free_library_item_translations';
			$child->race_legacy_target_sql  = $child->prepare( 'SELECT id FROM %i WHERE id = %d FOR UPDATE', $child->race_items_table, $ids['TARGET'] );
			$rows                           = $child->get_results( $child->prepare( 'SELECT * FROM %i WHERE item_id = %d AND source_value = %s', $child->race_translations_table, $ids['TARGET'], 'legacy-race-translation-' . $ids['TARGET'] . '.pdf' ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows ) && 1 === count( $rows ) && '' === $child->last_error, 'Legacy import child could not derive its exact native legacy row.' );
			editorial_rehearsal_item_media_legacy_row( $rows[0], $ids['TARGET'] );
			$child->race_legacy_preimage = $rows[0];
			editorial_rehearsal_assert( 1 === (int) $child->get_var( $child->prepare( 'SELECT COUNT(*) FROM %i', $child->race_translations_table ) ) && '' === $child->last_error, 'Legacy import child requires exactly one global legacy row.' );
		}
		if ( $is_subtitle_family ) {
			editorial_rehearsal_item_media_repeatable_read( $child );
			$child->race_subtitle_audit_table = editorial_rehearsal_table( 'lms_subtitle_revisions' );
			editorial_rehearsal_item_media_innodb( $child, array( $child->race_items_table, $child->race_versions_table, $child->race_subtitle_audit_table ) );
			$rows = $child->get_results( $child->prepare( 'SELECT * FROM %i WHERE item_id = %d', $child->race_versions_table, $ids['TARGET'] ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows ) && 1 === count( $rows ) && '' === $child->last_error, 'LMS subtitle actor requires exactly one native target version.' );
			editorial_rehearsal_item_media_subtitle_predecessor( $rows[0], $ids['TARGET'], $users['admin'] );
			$child->race_subtitle_preimage = $rows[0];
			editorial_rehearsal_assert( 0 === (int) $child->get_var( $child->prepare( 'SELECT COUNT(*) FROM %i', $child->race_subtitle_audit_table ) ) && '' === $child->last_error && 'absent' === Free_Library_Media_Service::subtitle_drive_archive_state(), 'LMS subtitle actor requires empty history and no provider archive.' );
			$reference = Free_Library_LMS_Authoring_Adapter::inspect_library_reference_deletion( array( (int) $rows[0]['id'] ), array_unique( array( $ids['ROOT'], $ids['TARGET'] ) ) );
			editorial_rehearsal_assert( is_array( $reference ) && 'allow' === ( $reference['decision'] ?? null ) && 'no_references' === ( $reference['reason'] ?? null ) && 'none' === ( $reference['source'] ?? null ) && true === ( new Free_Library_Media_Service( false ) )->assert_versions_deletable( array( (int) $rows[0]['id'] ), array_unique( array( $ids['ROOT'], $ids['TARGET'] ) ) ), 'LMS subtitle real neutral absence adapter or initial guard refused.' );
			foreach ( array_unique( $ids ) as $id ) {
				$row = $child->get_row( $child->prepare( 'SELECT * FROM %i WHERE id = %d', $child->race_items_table, $id ), ARRAY_A );
				editorial_rehearsal_assert( is_array( $row ) && '' === $child->last_error && (int) $row['id'] === $id && (int) $row['author_id'] === $users['admin'] && 'publish' === $row['status'] && 'public' === $row['visibility'] && 0 === (int) $row['lms_mode'] && null === $row['extra_data'] && 'en' === $row['language_code'], 'LMS subtitle actor item is not neutral and explicitly owned.' );
				foreach ( array( 'thumbnail_id', 'og_thumbnail_id', 'thumbnail_gdrive_id', 'thumbnail_path', 'og_image_path' ) as $field ) {
					editorial_rehearsal_assert( empty( $row[ $field ] ), 'LMS subtitle fixture cover must be empty.' );
				}
			}
			$path = $barrier . '/private/items/item_' . $ids['TARGET'] . '/subtitles/source.vtt';
			editorial_rehearsal_assert( ! is_link( $path ) && is_file( $path ) && 0600 === ( fileperms( $path ) & 0777 ) && hash_file( 'sha256', $path ) === $child->race_subtitle_preimage['source_hash'] && filesize( $path ) === strlen( editorial_rehearsal_item_media_subtitle_bytes() ), 'LMS subtitle actor predecessor bytes are not its exact native hash.' );
		}
		if ( $is_reconciliation_family ) {
			editorial_rehearsal_assert( get_current_user_id() === $users['admin'] && 0 === (int) $child->get_var( $child->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id IN (%d, %d)', $child->race_versions_table, $ids['ROOT'], $ids['TARGET'] ) ) && '' === $child->last_error, 'Reconciliation worker target must be unattached under the admin principal.' );
			foreach ( array_unique( $ids ) as $id ) {
				$row = $child->get_row( $child->prepare( 'SELECT * FROM %i WHERE id = %d', $child->race_items_table, $id ), ARRAY_A );
				editorial_rehearsal_assert( is_array( $row ) && '' === $child->last_error && $id === (int) $row['id'] && $users['admin'] === (int) $row['author_id'] && 'publish' === $row['status'] && 'public' === $row['visibility'] && 0 === (int) $row['lms_mode'] && 'en' === $row['language_code'], 'Reconciliation fixture principal or item identity changed.' );
				foreach ( array( 'thumbnail_id', 'og_thumbnail_id', 'thumbnail_gdrive_id', 'thumbnail_path', 'og_image_path' ) as $field ) {
					editorial_rehearsal_assert( empty( $row[ $field ] ), 'Reconciliation fixture cover must be empty.' );
				}
			}
		}
		if ( $is_subtitle_family ) {
			// Both initial reference checks must finish before either actor holds a row.
			editorial_rehearsal_toc_author_race_signal( $barrier, 'subtitle_setup_ready_' . $index );
			editorial_rehearsal_item_media_race_wait( $barrier . '/subtitle_setup_ready_' . ( '0' === $index ? '1' : '0' ) );
		}
		if ( $is_reconciliation_family && 'deletion_first' === $order && '0' === $index ) {
			editorial_rehearsal_item_media_race_stage( 'waiting' );
			editorial_rehearsal_item_media_race_wait( $barrier . '/writer_prepared' );
		}
		if ( '1' === $index && ( ! $is_reconciliation_family || 'writer_first' === $order ) && ! ( $is_subtitle_family && 'writer_first' === $order ) ) {
			editorial_rehearsal_item_media_race_stage( 'waiting' );
			editorial_rehearsal_item_media_race_wait( $barrier . '/held' );
		}
		$is_writer = ( 'writer_first' === $order ) === ( '0' === $index );
		editorial_rehearsal_item_media_race_stage( 'operation' );
		if ( $is_reference_family ) {
			$media = new Free_Library_Media_Service( false );
			if ( $is_writer ) {
				$result = $media->save_versions( $ids['TARGET'], array( array( 'id' => $child->race_reference_supplied ) ) );
			} else {
				// The real borrowed deletion path stages only; this native caller
				// commits explicitly and never dispatches physical cleanup.
				editorial_rehearsal_assert( 0 === $child->query( 'START TRANSACTION' ) && true === Free_Library_Transaction_State::is_active( $child ), 'Reference race deletion caller could not start its native scope.' );
				$staged = $media->delete_all_media_for_item( $ids['ROOT'], true );
				editorial_rehearsal_assert( is_array( $staged ) && array( (int) $child->race_reference_preimage['id'] ) === $staged && true === Free_Library_Transaction_State::is_active( $child ), 'Reference deletion staging failed or took caller transaction ownership.' );
				editorial_rehearsal_assert( 0 === $child->query( 'COMMIT AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $child ), 'Reference deletion caller did not commit its exact staging.' );
				$result = true;
			}
			$outcome = true === $result ? array( 'outcome' => 'success' ) : editorial_rehearsal_error( $result );
		} elseif ( 'legacy_translation_reconciliation' === $family && $is_writer ) {
			$result = Free_Library_Reconciliation::apply( false );
			editorial_rehearsal_assert( is_array( $result ) && 'apply' === ( $result['mode'] ?? null ), 'Real legacy import reconciliation returned a malformed report.' );
			if ( 'writer_first' === $order ) {
				editorial_rehearsal_assert( array() === ( $result['errors'] ?? null ) && 1 === ( $result['updated']['legacy_translation_versions_backfilled'] ?? null ), 'Real legacy import apply failed or exceeded its exact finite backfill.' );
				$outcome = array(
					'outcome' => 'success',
					'legacy_translation_versions_backfilled' => 1,
				);
			} else {
				$errors = $result['errors'] ?? null;
				editorial_rehearsal_assert( is_array( $errors ) && 1 === count( $errors ) && 'reconciliation_legacy_target_missing' === ( $errors[0]['code'] ?? null ) && 'legacy_translation_target' === ( $errors[0]['stage'] ?? null ) && ( $errors[0]['item_id'] ?? null ) === $ids['TARGET'] && array() === ( $result['updated'] ?? null ) && $child->race_legacy_row_observed && $child->race_legacy_target_missing_proved && 0 === $child->race_inserted_version, 'Real legacy import apply did not roll back with the exact current missing-target refusal.' );
				$outcome = array(
					'outcome'    => 'refused',
					'error_code' => $errors[0]['code'],
					'stage'      => $errors[0]['stage'],
					'item_id'    => $errors[0]['item_id'],
				);
			}
		} elseif ( $is_subtitle_family && $is_writer ) {
			$predecessor_id = (int) $child->race_subtitle_preimage['id'];
			$result         = ( new Free_Library_Media_Service( false ) )->replace_lms_source_subtitle_revision(
				array(
					'item_id'                  => $ids['TARGET'],
					'expected_version_id'      => $predecessor_id,
					'expected_source_hash'     => $child->race_subtitle_preimage['source_hash'],
					'canonical_language_code'  => 'en',
					'canonical_timeline_group' => 'original',
					'actor_user_id'            => $users['admin'],
					'actor_context'            => 'Synthetic native subtitle deletion race',
					'revision_key'             => 'fixture-lms-source-' . $ids['TARGET'] . '-revision',
					'subtitle_bytes'           => editorial_rehearsal_item_media_subtitle_bytes( true ),
					'filename'                 => 'fixture-new.vtt',
					'mime_type'                => 'text/vtt',
				)
			);
			if ( is_wp_error( $result ) ) {
				$code                      = $result->get_error_code();
				$data                      = $result->get_error_data();
				$subtitle_primitive_code   = in_array( $code, editorial_rehearsal_item_media_subtitle_error_codes(), true ) ? $code : 'other';
				$subtitle_primitive_status = is_array( $data ) && is_int( $data['status'] ?? null ) && in_array( $data['status'], array( 0, 400, 403, 404, 409, 413, 415, 422, 500, 503 ), true ) ? $data['status'] : 0;
			}
			if ( is_array( $result ) ) {
				$expected = array(
					'new_version_id'         => $child->race_subtitle_successor,
					'predecessor_version_id' => $predecessor_id,
					'old_source_hash'        => $child->race_subtitle_preimage['source_hash'],
					'new_source_hash'        => hash( 'sha256', editorial_rehearsal_item_media_subtitle_bytes( true ) ),
					'language_code'          => 'en',
					'timeline_group'         => 'original',
					'revision_key'           => 'fixture-lms-source-' . $ids['TARGET'] . '-revision',
					'idempotent_replay'      => false,
				);
				editorial_rehearsal_assert( $result === $expected && $child->race_subtitle_successor > 0 && $child->race_subtitle_audit > 0, 'LMS subtitle actual narrow primitive receipt differs from its exact native identities.' );
				$outcome = array_merge( array( 'outcome' => 'success' ), $result );
			} else {
				editorial_rehearsal_assert( is_wp_error( $result ), 'LMS subtitle primitive returned a malformed result.' );
				$outcome = editorial_rehearsal_error( $result );
			}
		} elseif ( $is_file_family && $is_writer ) {
			$local             = editorial_rehearsal_item_media_file_local( $file_config['stage_ref'], $stage_path );
			$child->race_local = $local;
			$service           = new Free_Library_Item_File_Service( null, $local );
			$data              = array(
				'staged_version_id' => $file_config['stage'],
				'expected_revision' => $file_config['revision'],
				'idempotency_key'   => 'item-media-' . $family . '-' . $file_config['stage'],
				'expected_sha256'   => $stage_sha256,
			);
			if ( 'epub_attach' === $family ) {
				$result = $service->execute_attach_epub( $ids['TARGET'], $data, $file_config['actor'] );
			} else {
				$data['old_version_id'] = $file_config['old'];
				$data['retention_days'] = null;
				$result                 = 'pdf_replace' === $family ? $service->execute_replace( $ids['TARGET'], $data, $file_config['actor'] ) : $service->execute_replace_epub( $ids['TARGET'], $data, $file_config['actor'] );
			}
			editorial_rehearsal_assert( 1 === $local->calls, 'Actual file command did not request the stage exactly once.' );
			if ( is_array( $result ) ) {
				$expected_command = 'epub_attach' === $family ? 'files/attach-epub' : ( 'pdf_replace' === $family ? 'files/replace-pdf' : 'files/replace-epub' );
				$version_key      = 'epub_attach' === $family ? 'version_id' : 'new_version_id';
				editorial_rehearsal_assert( ( $result['command'] ?? null ) === $expected_command && ( $result['item_id'] ?? null ) === $ids['TARGET'] && ( $result[ $version_key ] ?? null ) === $file_config['stage'] && 2 === ( $result['content_revision'] ?? null ) && 2 === ( $result['expected_revision'] ?? null ) && true === ( $result['changed'] ?? null ) && false === ( $result['replay'] ?? null ) && ( $result['verified_sha256'] ?? null ) === $stage_sha256 && ( $result['verified_bytes'] ?? null ) === $stage_bytes, 'Actual file command receipt failed its exact finite proof.' );
				editorial_rehearsal_assert( 'epub_attach' === $family || ( $result['old_version_id'] ?? null ) === $file_config['old'], 'Actual replacement receipt lost its predecessor.' );
				$outcome = array(
					'outcome'          => 'success',
					'command'          => $result['command'],
					'item_id'          => $result['item_id'],
					'version_id'       => $result[ $version_key ],
					'content_revision' => $result['content_revision'],
					'changed'          => $result['changed'],
					'replay'           => $result['replay'],
					'verified_sha256'  => $result['verified_sha256'],
					'verified_bytes'   => $result['verified_bytes'],
				);
			} else {
				editorial_rehearsal_assert( is_wp_error( $result ), 'Actual file command returned an unexpected result.' );
				$outcome = editorial_rehearsal_error( $result );
			}
		} else {
			$result  = $is_writer
			? ( new Free_Library_Media_Service( false ) )->save_versions(
				$ids['TARGET'],
				array(
					array(
						'source_type'   => 'youtube',
						'source_value'  => 'AbCdEfGhI_1',
						'language_code' => 'en',
						'version_role'  => 'main',
						'is_primary'    => 1,
					),
				)
			)
			: ( new Free_Library_Item_Write_Service() )->delete_item( $ids['ROOT'] );
			$outcome = true === $result ? array( 'outcome' => 'success' ) : editorial_rehearsal_error( $result );
		}
		if ( ! $is_reconciliation_family && ! $is_subtitle_family && ! $is_reference_family && 'writer_first' === $order && '1' === $index ) {
			editorial_rehearsal_toc_author_race_signal( $barrier, 'contender_done' );
		}
		$stage = $GLOBALS['editorial_rehearsal_item_media_race_stage'];
		editorial_rehearsal_item_media_race_stage( 'transaction_end' );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $child ), 'Item media operation left a transaction active.' );
		if ( '0' === $index && ( ! $child->race_held || ( ( $is_reconciliation_family || $is_subtitle_family || $is_reference_family || 'deletion_first' === $order ) && ! $child->race_wait_proved ) ) ) {
			editorial_rehearsal_item_media_race_stage( $stage );
			throw new Editorial_Command_Rehearsal_Failure( 'Item media worker missed the native lock proof.' );
		}
		editorial_rehearsal_assert( ( ( $is_reconciliation_family || $is_subtitle_family || $is_file_family ) && $is_writer && is_array( $result ) ) || true === $result || is_wp_error( $result ), 'Item media operation result malformed.' );
		editorial_rehearsal_assert( ! $child->race_unexpected_advisory && ( ! $is_reconciliation_family || ! $is_writer || array() === $child->locks ), 'Reconciliation unexpectedly attempted an advisory lock.' );
		$receipt = array(
			'operation'         => $is_writer ? ( $is_reconciliation_family ? 'reconcile' : ( $is_subtitle_family ? 'subtitle_revision' : ( $is_file_family ? $family : 'save' ) ) ) : 'delete',
			'result'            => $outcome,
			'inserted_version'  => $child->race_inserted_version,
			'readback_proved'   => $child->race_readback_proved,
			'wait_location'     => $child->race_wait_location,
			'transaction_ended' => true,
			'connection'        => $child->race_connection,
			'controls'          => $child->controls,
			'locks'             => $child->locks,
			'held_proved'       => $child->race_held,
			'lock_wait_proved'  => $child->race_wait_proved,
			'lock_observation'  => $GLOBALS['editorial_rehearsal_lock_observation'] ?? 'unavailable',
			'error_stage'       => $GLOBALS['editorial_rehearsal_item_media_race_stage'],
		);
		if ( $is_reference_family ) {
			$receipt['stale_snapshot_proved']  = $child->race_snapshot_proved;
			$receipt['current_lineage_proved'] = $child->race_readback_proved;
		}
		if ( 'legacy_translation_reconciliation' === $family ) {
			$receipt['repeatable_read_proved']       = true;
			$receipt['innodb_proved']                = true;
			$receipt['legacy_id']                    = (int) $child->race_legacy_preimage['id'];
			$receipt['current_items_proved']         = $child->race_current_items_proved;
			$receipt['legacy_row_observed']          = $child->race_legacy_row_observed;
			$receipt['legacy_target_proved']         = $child->race_legacy_target_proved;
			$receipt['legacy_target_missing_proved'] = $child->race_legacy_target_missing_proved;
			$receipt['cache_after_delete_proved']    = $child->race_cache_wait_proved;
		}
		if ( $is_subtitle_family ) {
			$receipt['predecessor_id']               = (int) $child->race_subtitle_preimage['id'];
			$receipt['successor_id']                 = $child->race_subtitle_successor;
			$receipt['audit_id']                     = $child->race_subtitle_audit;
			$receipt['predecessor_current_proved']   = $child->race_predecessor_current;
			$receipt['predecessor_missing_proved']   = $child->race_predecessor_missing;
			$receipt['predecessor_tombstone_proved'] = $child->race_predecessor_tombstone;
			$receipt['postcommit_window_proved']     = $child->race_postcommit_window;
			$receipt['predecessor_write_diagnostic'] = $child->race_subtitle_write_diagnostic;
			$receipt['writer_atomic_abort_proved']   = $child->race_writer_atomic_abort;
			$receipt['writer_atomic_abort_observed'] = $child->race_writer_atomic_abort_observed;
			$receipt['version_enumeration_proved']   = $child->race_version_enumeration;
			$receipt['enumerated_version_ids']       = $child->race_enumerated_versions;
			$receipt['repeatable_read_proved']       = true;
			$receipt['innodb_proved']                = true;
		}
		if ( $is_file_family ) {
			clearstatcache( true, $stage_path );
			editorial_rehearsal_assert( ! is_link( $stage_path ) && is_file( $stage_path ) && is_readable( $stage_path ) && hash_file( 'sha256', $stage_path ) === $stage_sha256 && filesize( $stage_path ) === $stage_bytes, 'Actual command altered or erased original stage bytes.' );
			$receipt['stage_integrity_proved'] = true;
			$receipt['stage_sha256']           = $stage_sha256;
			$receipt['stage_bytes']            = $stage_bytes;
			$receipt['local_stage_requests']   = $is_writer ? $child->race_local->calls : 0;
		}
		if ( $is_subtitle_family && 'writer_first' === $order && '0' === $index ) {
			$token = 'committed_history';
			if ( 'success' === ( $receipt['result']['outcome'] ?? null ) ) {
				editorial_rehearsal_assert( array( 'START TRANSACTION', 'COMMIT' ) === $receipt['controls'] && true === $receipt['predecessor_current_proved'] && $receipt['successor_id'] > 0 && $receipt['audit_id'] > 0, 'LMS subtitle writer completion token was not an admitted exact outcome.' );
			} else {
				$token = 'atomic_deadlock_abort';
				editorial_rehearsal_assert(
					array(
						'error_code' => 'lms_source_subtitle_revision_conflict',
						'status'     => 409,
					) === $receipt['result'] && array( 'START TRANSACTION', 'ROLLBACK' ) === $receipt['controls'] && array(
						'affected' => -1,
						'failed'   => true,
						'error'    => 1213,
					) === $receipt['predecessor_write_diagnostic'] && true === $receipt['predecessor_current_proved'] && $receipt['successor_id'] > 0 && 0 === $receipt['audit_id'] && true === $receipt['transaction_ended'],
					'LMS subtitle atomic CAS deadlock abort was not exactly proved.'
				);
				$saved = editorial_rehearsal_item_media_db_cells( $child );
				try {
					$current = $child->get_row( $child->prepare( 'SELECT * FROM %i WHERE id = %d', $child->race_versions_table, $receipt['predecessor_id'] ), ARRAY_A );
					editorial_rehearsal_assert( '' === $child->last_error && $current === $child->race_subtitle_preimage, 'LMS subtitle atomic CAS deadlock abort was not exactly proved.' );
					editorial_rehearsal_assert( 0 === (int) $child->get_var( $child->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $child->race_versions_table, $receipt['successor_id'] ) ) && '' === $child->last_error && 0 === (int) $child->get_var( $child->prepare( 'SELECT COUNT(*) FROM %i', $child->race_subtitle_audit_table ) ) && '' === $child->last_error && false === Free_Library_Transaction_State::is_active( $child ) && editorial_rehearsal_item_media_subtitle_files( $barrier, $ids['TARGET'], $receipt['predecessor_id'], false, true ), 'LMS subtitle atomic CAS deadlock abort was not exactly proved.' );
					$child->race_writer_atomic_abort       = true;
					$receipt['writer_atomic_abort_proved'] = true;
				} finally {
					foreach ( $saved as $property => $value ) {
						$child->{$property} = $value;
					}
				}
			}
			editorial_rehearsal_toc_author_race_signal( $barrier, 'contender_done', $token );
		}
		if ( $is_subtitle_family && 'deletion_first' === $order && '1' === $index ) {
			editorial_rehearsal_assert(
				array(
					'error_code' => 'lms_source_subtitle_revision_item_mismatch',
					'status'     => 409,
				) === $receipt['result'] && array( 'START TRANSACTION', 'ROLLBACK' ) === $receipt['controls'] && true === $receipt['predecessor_tombstone_proved'] && false === $receipt['predecessor_current_proved'] && false === $receipt['predecessor_missing_proved'] && 0 === $receipt['successor_id'] && 0 === $receipt['audit_id'] && true === $receipt['transaction_ended'],
				'LMS subtitle detached predecessor refusal receipt failed its exact terminal proof.'
			);
			editorial_rehearsal_toc_author_race_signal( $barrier, 'contender_done' );
		}
		if ( $is_reconciliation_family && ! $is_writer ) {
			editorial_rehearsal_assert( array( 'outcome' => 'success' ) === $receipt['result'] && true === $receipt['transaction_ended'], 'Legacy cache coordination requires a completed competing deletion.' );
			editorial_rehearsal_toc_author_race_signal( $barrier, 'legacy_delete_complete' );
		}
		return $receipt;
	} catch ( Throwable $error ) {
		if ( $is_subtitle_family ) {
			$reason = editorial_rehearsal_item_media_subtitle_failure_reason( $error->getMessage() );
			if ( 'none' !== $subtitle_primitive_code && ! $child->race_pred_query_observed ) {
				$reason = 'primitive_refused_before_lock';
			}
			$GLOBALS['editorial_rehearsal_lms_subtitle_failure'] = editorial_rehearsal_item_media_subtitle_failure_diagnostic(
				array(
					'reason'              => $reason,
					'primitive_code'      => $subtitle_primitive_code,
					'status'              => $subtitle_primitive_status,
					'pred_query_observed' => $child->race_pred_query_observed,
					'controls'            => $child->controls,
				)
			);
		}
		throw $error;
	} finally {
		if ( true === Free_Library_Transaction_State::is_active( $child ) ) {
			$child->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		}
		$child->close();
		$GLOBALS['wpdb'] = $original;
		if ( null !== $previous_umask ) {
			umask( $previous_umask ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_umask -- Restore the owned CLI process setting.
		}
	}
}

/**
 * Spawn, collect and reap two direct children, using only owned known files.
 *
 * @param string $order Fixed admitted actor order.
 * @param int    $root Synthetic public root.
 * @param int    $target Root or its synthetic descendant.
 * @param string $family Fixed writer family.
 * @param array  $config Fixed file-command identities, or empty for existing families.
 */
function editorial_rehearsal_item_media_race_processes( string $order, int $root, int $target, string $family = 'ordinary', array $config = array() ): array {
	editorial_rehearsal_assert( in_array( $family, array( 'ordinary', 'legacy_translation_reconciliation', 'lms_subtitle_revision', 'pdf_replace', 'epub_replace', 'epub_attach', 'cross_item_reference', 'cross_item_reference_alias' ), true ), 'Invalid item media process family.' );
	$is_subtitle_family   = 'lms_subtitle_revision' === $family;
	$subtitle_predecessor = 0;
	$subtitle_preimage    = array();

	$is_file_family = in_array( $family, array( 'pdf_replace', 'epub_replace', 'epub_attach' ), true );
	if ( $is_file_family ) {
		editorial_rehearsal_item_media_file_config( $config, $family, $target );
	} else {
		editorial_rehearsal_assert( array() === $config, 'Unexpected configuration for existing race family.' );
	}
	$directory = '/tmp/free-library-item-media-race-' . bin2hex( random_bytes( 6 ) );
	editorial_rehearsal_assert( mkdir( $directory, 0700 ) && chmod( $directory, 0700 ), 'Item media barrier creation failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Private CLI barrier must have explicit Unix permissions.
	$processes  = array();
	$exit_codes = array();
	try {
		editorial_rehearsal_assert( mkdir( $directory . '/uploads', 0700 ) && mkdir( $directory . '/uploads/free-library', 0700 ), 'Item media disposable storage creation failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Fixed private CLI paths require explicit Unix permissions.
		if ( $is_subtitle_family ) {
			global $wpdb;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact uncached native fixture admission, never a runtime request.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE item_id = %d', editorial_rehearsal_table( 'item_versions' ), $target ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows ) && 1 === count( $rows ) && '' === $wpdb->last_error, 'LMS subtitle launcher requires one exact predecessor.' );
			editorial_rehearsal_item_media_subtitle_predecessor( $rows[0], $target, get_current_user_id() );
			$subtitle_predecessor = (int) $rows[0]['id'];
			$subtitle_preimage    = $rows[0];
			foreach ( array( 'private', 'private/items', 'private/items/item_' . $target, 'private/items/item_' . $target . '/subtitles' ) as $relative ) {
				editorial_rehearsal_assert( mkdir( $directory . '/' . $relative, 0700 ) && chmod( $directory . '/' . $relative, 0700 ), 'LMS subtitle owned private directory creation failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Fixed owned private CLI directories require explicit modes.
			}
			$path  = $directory . '/private/items/item_' . $target . '/subtitles/source.vtt';
			$bytes = editorial_rehearsal_item_media_subtitle_bytes();
			editorial_rehearsal_assert( strlen( $bytes ) === file_put_contents( $path, $bytes ) && chmod( $path, 0600 ) && hash_file( 'sha256', $path ) === $rows[0]['source_hash'], 'LMS subtitle launcher failed its exact private predecessor bytes.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Fixed owned private CLI file, never provider I/O.
		}
		$stage_integrity = $is_file_family ? editorial_rehearsal_item_media_file_bytes( $directory, $family ) : array();
		$environment     = getenv();
		editorial_rehearsal_assert( is_array( $environment ), 'Item media environment unavailable.' );
		$deadline = microtime( true ) + 30.0;
		for ( $index = 0; $index < 2; $index++ ) {
			$child_environment = array_merge(
				$environment,
				array(
					'EDITORIAL_REHEARSAL_CHILD_MODE'       => 'item_media_deletion_race',
					'EDITORIAL_REHEARSAL_WORKER'           => '1',
					'EDITORIAL_REHEARSAL_CHILD_INDEX'      => (string) $index,
					'EDITORIAL_REHEARSAL_BARRIER'          => $directory,
					'EDITORIAL_REHEARSAL_ITEM_MEDIA_ORDER' => $order,
					'EDITORIAL_REHEARSAL_ITEM_MEDIA_FAMILY' => $family,
					'EDITORIAL_REHEARSAL_ITEM_MEDIA_ROOT'  => (string) $root,
					'EDITORIAL_REHEARSAL_ITEM_MEDIA_TARGET' => (string) $target,
				)
			);
			if ( $is_file_family ) {
				$child_environment['EDITORIAL_REHEARSAL_ITEM_MEDIA_FILE_CONFIG']  = (string) wp_json_encode( $config, JSON_UNESCAPED_SLASHES );
				$child_environment['EDITORIAL_REHEARSAL_ITEM_MEDIA_STAGE_SHA256'] = $stage_integrity['sha256'];
				$child_environment['EDITORIAL_REHEARSAL_ITEM_MEDIA_STAGE_BYTES']  = (string) $stage_integrity['bytes'];
			}
			foreach ( array( 'stdout-', 'stderr-' ) as $prefix ) {
				$path = $directory . '/' . $prefix . $index;
				editorial_rehearsal_assert( 0 === file_put_contents( $path, '' ) && chmod( $path, 0600 ), 'Item media output preparation failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Precreate owned child output with mode 0600.
			}
			$descriptors = array(
				0 => array( 'file', '/dev/null', 'r' ),
				1 => array( 'file', $directory . '/stdout-' . $index, 'w' ),
				2 => array( 'file', $directory . '/stderr-' . $index, 'w' ),
			);
			$process     = proc_open( array( PHP_BINARY, __DIR__ . '/editorial-command-rehearsal.php' ), $descriptors, $pipes, __DIR__, $child_environment, array( 'bypass_shell' => true ) ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Native fixture requires two bounded direct PHP children.
			editorial_rehearsal_assert( is_resource( $process ), 'Item media worker could not start.' );
			$processes[ $index ] = $process;
		}
		do {
			foreach ( $processes as $index => $process ) {
				foreach ( array( 'stdout-', 'stderr-' ) as $prefix ) {
					$path = $directory . '/' . $prefix . $index;
					clearstatcache( true, $path );
					editorial_rehearsal_assert( ! is_link( $path ) && is_file( $path ) && filesize( $path ) <= 65536, 'Item media worker output exceeded its bound.' );
				}
				if ( ! isset( $exit_codes[ $index ] ) ) {
					$status = proc_get_status( $process );
					if ( ! $status['running'] ) {
						$exit_codes[ $index ] = (int) $status['exitcode'];
					}
				}
			}
			if ( 2 === count( $exit_codes ) ) {
				break;
			}
			usleep( 10000 );
		} while ( microtime( true ) < $deadline );
		editorial_rehearsal_assert( 2 === count( $exit_codes ), 'Item media workers timed out.' );
		$results     = array();
		$diagnostics = array();
		$valid       = true;
		foreach ( $processes as $index => $process ) {
			proc_close( $process );
			clearstatcache();
			$raw              = file_get_contents( $directory . '/stdout-' . $index, false, null, 0, 65537 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded owned local CLI barrier/output; no remote URL.
			$stderr_bytes     = filesize( $directory . '/stderr-' . $index );
			$value            = is_string( $raw ) && strlen( $raw ) <= 65536 ? json_decode( trim( $raw ), true ) : null;
			$stderr           = file_get_contents( $directory . '/stderr-' . $index, false, null, 0, 65537 ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Bounded owned local CLI output; no remote URL.
			$cleanup_deferred = $is_subtitle_family && 0 === $exit_codes[ $index ] && is_array( $value ) && 'delete' === ( $value['operation'] ?? null ) && array( 'outcome' => 'success' ) === ( $value['result'] ?? null ) && true === ( $value['transaction_ended'] ?? false ) && is_string( $stderr ) && 1 === preg_match( '/\A(?:\[([0-9]{2}-(?:Jan|Feb|Mar|Apr|May|Jun|Jul|Aug|Sep|Oct|Nov|Dec)-[0-9]{4} [0-9]{2}:[0-9]{2}:[0-9]{2} UTC)\] )?Free Library item media cleanup deferred\.\n?\z/D', $stderr, $cleanup_match );
			if ( $cleanup_deferred && '' !== ( $cleanup_match[1] ?? '' ) ) {
				$cleanup_time     = DateTimeImmutable::createFromFormat( '!d-M-Y H:i:s T', $cleanup_match[1], new DateTimeZone( 'UTC' ) );
				$cleanup_deferred = false !== $cleanup_time && $cleanup_time->format( 'd-M-Y H:i:s T' ) === $cleanup_match[1];
			}
			$valid = $valid && is_string( $stderr ) && strlen( $stderr ) <= 65536 && strlen( $stderr ) === $stderr_bytes && ( '' === $stderr || $cleanup_deferred ) && 0 === $exit_codes[ $index ] && is_array( $value ) && isset( $value['operation'], $value['result'], $value['controls'], $value['locks'] ) && true === ( $value['transaction_ended'] ?? false );
			if ( $is_subtitle_family && is_array( $value ) ) {
				$value['cleanup_deferred_diagnostic'] = $cleanup_deferred;
			}
			$diagnostic = editorial_rehearsal_item_media_race_diagnostic( $index, $exit_codes[ $index ], $value, (int) $stderr_bytes );

			if ( $is_subtitle_family && is_array( $value ) && isset( $value['lms_subtitle_failure'] ) ) {
				$finite      = editorial_rehearsal_item_media_subtitle_failure_diagnostic( $value['lms_subtitle_failure'] );
				$diagnostic .= ' lms_subtitle_failure=' . wp_json_encode( $finite );
			}
			if ( $is_subtitle_family && is_array( $value ) && isset( $value['predecessor_write_diagnostic'] ) ) {
				$write = $value['predecessor_write_diagnostic'];
				if ( is_array( $write ) && array( 'affected', 'failed', 'error' ) === array_keys( $write ) && in_array( $write['affected'], array( -1, 0, 1 ), true ) && is_bool( $write['failed'] ) && in_array( $write['error'], array( -1, 0, 1205, 1213 ), true ) ) {
					$diagnostic .= ' predecessor_write=' . wp_json_encode( $write );
				}
			}

			if ( is_string( $stderr ) && preg_match( '~(?:PHP )?(Warning|Notice|Deprecated|Fatal error): [^\n]* in /fixtures/([a-zA-Z0-9_./-]+\.php)(?: on line |:)([1-9][0-9]*)~', $stderr, $diagnostic_match ) ) {
				$diagnostic .= sprintf( ' stderr_kind=%s stderr_fixture=%s stderr_line=%d', $diagnostic_match[1], basename( $diagnostic_match[2] ), (int) $diagnostic_match[3] );
			}
			$diagnostics[] = $diagnostic;
			$results[]     = $value;
		}
		if ( $is_subtitle_family && ! $valid ) {
			$diagnostics[] = 'native_counts=' . wp_json_encode( editorial_rehearsal_item_media_subtitle_counts( $wpdb, $root, $target ) );
		}
		editorial_rehearsal_assert( $valid, 'Item media worker failed (' . $family . '/' . $order . '): ' . implode( '; ', $diagnostics ) );
		if ( $is_subtitle_family ) {
			// The real outcomes are checked after both direct children finished and were reaped.
			$committed_history    = 'writer_first' === $order && 'subtitle_revision' === ( $results[0]['operation'] ?? null ) && 'success' === ( $results[0]['result']['outcome'] ?? null );
			$predecessor_retained = false;
			foreach ( $results as $result ) {
				$predecessor_retained = $predecessor_retained || true === $result['cleanup_deferred_diagnostic'];
			}
			if ( $predecessor_retained ) {
				editorial_rehearsal_assert( ! $committed_history && false === Free_Library_Transaction_State::is_active( $wpdb ), 'LMS retained cleanup requires an idle parent after actual successful deletion.' );
				$saved = editorial_rehearsal_item_media_db_cells( $wpdb );
				try {
					$versions = editorial_rehearsal_table( 'item_versions' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact uncached tombstone proof on the idle native fixture connection.
					$tombstone = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $subtitle_predecessor ), ARRAY_A );
					editorial_rehearsal_assert( is_array( $tombstone ) && '' === $wpdb->last_error && 1 === $wpdb->num_rows, 'LMS retained cleanup predecessor read failed.' );
					$metadata  = json_decode( (string) $tombstone['source_metadata'], true );
					$original  = json_decode( (string) $subtitle_preimage['source_metadata'], true );
					$pending   = is_array( $metadata ) ? ( $metadata['delete_pending'] ?? null ) : null;
					$requested = is_array( $pending ) ? ( $pending['requested_at_gmt'] ?? null ) : null;
					$attempted = is_array( $pending ) ? ( $pending['last_attempt_at_gmt'] ?? null ) : null;
					foreach ( array( $requested, $attempted ) as $stamp ) {
						$time = is_string( $stamp ) ? DateTimeImmutable::createFromFormat( '!Y-m-d H:i:s', $stamp, new DateTimeZone( 'UTC' ) ) : false;
						editorial_rehearsal_assert( false !== $time && $time->format( 'Y-m-d H:i:s' ) === $stamp, 'LMS retained cleanup timestamp is not exact UTC.' );
					}
					editorial_rehearsal_assert(
						is_array( $original ) && array(
							'requested_item_id'   => $target,
							'requested_at_gmt'    => $requested,
							'attempts'            => 1,
							'last_error'          => 'reference_write_coordination_required',
							'last_attempt_at_gmt' => $attempted,
						) === $pending,
						'LMS retained cleanup checkpoint differs from its sole admitted deferral.'
					);
					$original['delete_pending']   = $pending;
					$expected                     = $subtitle_preimage;
					$expected['item_id']          = is_int( $expected['item_id'] ) ? 0 : '0';
					$expected['is_primary']       = is_int( $expected['is_primary'] ) ? 0 : '0';
					$expected['readiness_status'] = 'pending_delete';
					$expected['source_metadata']  = wp_json_encode( $original, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
					editorial_rehearsal_assert( $expected === $tombstone, 'LMS retained cleanup changed the complete predecessor source, ownership or lineage preimage.' );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Current native audit census must prove no revision endpoints before owned cleanup.
					editorial_rehearsal_assert( 0 === (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', editorial_rehearsal_table( 'lms_subtitle_revisions' ) ) ) && '' === $wpdb->last_error && false === Free_Library_Transaction_State::is_active( $wpdb ), 'LMS retained cleanup has audit endpoints or an active transaction.' );
					$repeat  = ( new Free_Library_Media_Service( false ) )->finalize_pending_deletions( array( $subtitle_predecessor ) );
					$data    = is_wp_error( $repeat ) ? $repeat->get_error_data() : null;
					$failure = is_array( $data ) ? ( $data['failures'][0] ?? null ) : null;
					editorial_rehearsal_assert(
						is_wp_error( $repeat ) && array( 'library_media_cleanup_pending' ) === $repeat->get_error_codes() && is_array( $failure ) && is_string( $failure['message'] ?? null ) && array(
							'status'    => 503,
							'failures'  => array(
								array(
									'version_id' => $subtitle_predecessor,
									'code'       => 'reference_write_coordination_required',
									'message'    => $failure['message'],
								),
							),
							'retryable' => false,
						) === $data && '' === $wpdb->last_error && false === Free_Library_Transaction_State::is_active( $wpdb ),
						'LMS retained cleanup repeat did not return the exact finite nonretryable deferral.'
					);
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact uncached post-finalizer checkpoint proves idempotent native retention.
					$after = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $subtitle_predecessor ), ARRAY_A );
					editorial_rehearsal_assert( $tombstone === $after && '' === $wpdb->last_error && 1 === $wpdb->num_rows, 'LMS retained cleanup repeat changed its complete tombstone checkpoint.' );
					editorial_rehearsal_assert( editorial_rehearsal_item_media_subtitle_files( $directory, $target, $subtitle_predecessor, false, true ), 'LMS retained cleanup lost exact predecessor bytes or retained a successor file.' );
					// Fixture cleanup only, after the real finalizer proved its retained guard.
					editorial_rehearsal_assert(
						// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only this exact synthetic detached tombstone is removed after native guard and byte proofs.
						1 === $wpdb->delete(
							$versions,
							array(
								'id'               => $subtitle_predecessor,
								'item_id'          => 0,
								'readiness_status' => 'pending_delete',
							)
						) && '' === $wpdb->last_error,
						'LMS retained cleanup exact fixture-owned tombstone removal failed.'
					);
				} finally {
					foreach ( $saved as $property => $value ) {
						$wpdb->{$property} = $value;
					}
				}
			}
			$file_proved = editorial_rehearsal_item_media_subtitle_files( $directory, $target, $subtitle_predecessor, $committed_history, $predecessor_retained );
			foreach ( $results as &$result ) {
				$result['local_files_proved']      = $file_proved;
				$result['postjoin_file_proof']     = $file_proved;
				$result['retained_cleanup_proved'] = $predecessor_retained && 'delete' === $result['operation'];
			}
			unset( $result );
		}

		if ( $is_file_family ) {
			$stage_path = $directory . ( 'pdf_replace' === $family ? '/stage.pdf' : '/stage.epub' );
			clearstatcache( true, $stage_path );
			editorial_rehearsal_assert( ! is_link( $stage_path ) && is_file( $stage_path ) && is_readable( $stage_path ) && hash_file( 'sha256', $stage_path ) === $stage_integrity['sha256'] && filesize( $stage_path ) === $stage_integrity['bytes'], 'Command cleanup erased or altered the original owned stage.' );
			foreach ( $results as $result ) {
				editorial_rehearsal_assert( true === ( $result['stage_integrity_proved'] ?? false ) && ( $result['stage_sha256'] ?? null ) === $stage_integrity['sha256'] && ( $result['stage_bytes'] ?? null ) === $stage_integrity['bytes'], 'File-command actor stage integrity receipt differs from real launcher bytes.' );
			}
		}
		return $results;
	} finally {
		foreach ( $processes as $process ) {
			if ( is_resource( $process ) && proc_get_status( $process )['running'] ) {
				proc_terminate( $process, 15 );
			}
		}
		$deadline = microtime( true ) + 2.0;
		do {
			$running = false;
			foreach ( $processes as $process ) {
				if ( is_resource( $process ) && proc_get_status( $process )['running'] ) {
					$running = true;
				}
			}
			if ( ! $running ) {
				break;
			}
			usleep( 10000 );
		} while ( microtime( true ) < $deadline );
		foreach ( $processes as $process ) {
			if ( ! is_resource( $process ) ) {
				continue;
			}
			if ( proc_get_status( $process )['running'] ) {
				proc_terminate( $process, 9 );
			}
			proc_close( $process );
		}
		if ( $is_subtitle_family ) {
			$base = 'private/items/item_' . $target . '/subtitles/';
			$name = 'lms-source-' . $subtitle_predecessor . '-' . substr( hash( 'sha256', editorial_rehearsal_item_media_subtitle_bytes( true ) ), 0, 16 ) . '.vtt';
			foreach ( array( $base . 'source.vtt', $base . 'source-revisions/' . $name ) as $relative ) {
				$path = $directory . '/' . $relative;
				if ( is_file( $path ) && ! is_link( $path ) ) {
					unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Exact owned known protected fixture file only.
				}
			}
			foreach ( array( $base . 'source-revisions', rtrim( $base, '/' ), 'private/items/item_' . $target, 'private/items', 'private' ) as $relative ) {
				$path = $directory . '/' . $relative;
				if ( is_dir( $path ) && ! is_link( $path ) ) {
					rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Only known empty owned fixture directories, no traversal.
				}
			}
		}
		foreach ( array( 'held', 'attempting', 'connection', 'contender_done', 'writer_prepared', 'delete_preflight_ready', 'subtitle_setup_ready_0', 'subtitle_setup_ready_1', 'legacy_delete_complete', 'stage.pdf', 'stage.epub', 'old.pdf', 'stdout-0', 'stdout-1', 'stderr-0', 'stderr-1' ) as $name ) {
			$path = $directory . '/' . $name;
			if ( is_file( $path ) && ! is_link( $path ) ) {
				unlink( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only owned known private fixture files.
			}
		}
		foreach ( array( 'uploads/free-library', 'uploads' ) as $name ) {
			$path = $directory . '/' . $name;
			if ( is_dir( $path ) && ! is_link( $path ) ) {
				rmdir( $path ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only an owned empty private fixture directory.
			}
		}
		rmdir( $directory ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only the now-empty owned private fixture directory.
	}
}

/**
 * Admit only the fixed file-command identities and synthetic locator.
 *
 * @param array  $config Finite launcher configuration.
 * @param string $family Fixed PDF/EPUB replacement or EPUB attachment.
 * @param int    $target Native synthetic target ID.
 */
function editorial_rehearsal_item_media_file_config( array $config, string $family, int $target ): void {
	$keys = array_keys( $config );
	sort( $keys );
	editorial_rehearsal_assert( array( 'actor', 'old', 'revision', 'stage', 'stage_ref' ) === $keys && in_array( $family, array( 'pdf_replace', 'epub_replace', 'epub_attach' ), true ), 'Invalid file-command configuration shape.' );
	foreach ( array( 'actor', 'stage', 'revision' ) as $field ) {
		editorial_rehearsal_assert( is_int( $config[ $field ] ) && $config[ $field ] > 0, 'Invalid native file-command identity.' );
	}
	$extension = 'pdf_replace' === $family ? 'pdf' : 'epub';
	editorial_rehearsal_assert( 1 === $config['revision'] && is_int( $config['old'] ) && ( 'epub_attach' !== $family ? $config['old'] > 0 && $config['old'] !== $config['stage'] : 0 === $config['old'] ) && 'free-library/item-media-race-' . $target . '/stage.' . $extension === $config['stage_ref'], 'Invalid file-command revision, predecessor or synthetic locator.' );
}

/**
 * Create real finite staged bytes in one owned fixed path.
 *
 * @param string $directory Owned mode-0700 barrier directory.
 * @param string $family Fixed file-command family.
 * @return array Plaintext digest and byte length; no path or raw content.
 */
function editorial_rehearsal_item_media_file_bytes( string $directory, string $family ): array {
	$extension = 'pdf_replace' === $family ? 'pdf' : 'epub';
	$path      = $directory . '/stage.' . $extension;
	editorial_rehearsal_assert( 0 === file_put_contents( $path, '' ) && chmod( $path, 0600 ), 'Owned stage preparation failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Precreate only the fixed synthetic CLI stage with mode 0600.
	if ( 'pdf_replace' === $family ) {
		$bytes = "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
			. "2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
			. "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]/Contents 4 0 R>>endobj\n"
			. "4 0 obj<</Length 44>>stream\nBT /F1 12 Tf 72 720 Td (fixture) Tj ET\nendstream\nendobj\n"
			. "trailer<</Root 1 0 R>>\n%%EOF\n";
		editorial_rehearsal_assert( strlen( $bytes ) < 65536 && strlen( $bytes ) === file_put_contents( $path, $bytes, LOCK_EX ), 'Synthetic PDF stage write failed.' ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write finite synthetic bytes to the owned fixed CLI stage.
	} else {
		editorial_rehearsal_assert( in_array( $family, array( 'epub_replace', 'epub_attach' ), true ) && class_exists( 'ZipArchive' ) && class_exists( 'Free_Library_EPUB_Validator' ), 'Native EPUB validation is unavailable.' );
		$zip = new ZipArchive();
		editorial_rehearsal_assert( true === $zip->open( $path, ZipArchive::CREATE | ZipArchive::OVERWRITE ), 'Native EPUB stage open failed.' );
		try {
			editorial_rehearsal_assert( $zip->addFromString( 'mimetype', 'application/epub+zip' ) && $zip->setCompressionName( 'mimetype', ZipArchive::CM_STORE ), 'Native EPUB mimetype write failed.' );
			editorial_rehearsal_assert( $zip->addFromString( 'META-INF/container.xml', '<?xml version="1.0"?><container version="1.0" xmlns="urn:oasis:names:tc:opendocument:xmlns:container"><rootfiles><rootfile full-path="OEBPS/content.opf" media-type="application/oebps-package+xml"/></rootfiles></container>' ), 'Native EPUB container write failed.' );
			editorial_rehearsal_assert( $zip->addFromString( 'OEBPS/content.opf', '<?xml version="1.0"?><package version="3.0" unique-identifier="uid" xmlns="http://www.idpf.org/2007/opf"><metadata xmlns:dc="http://purl.org/dc/elements/1.1/"><dc:title>Fixture</dc:title><dc:language>en</dc:language><dc:identifier id="uid">urn:uuid:fixture-epub-1</dc:identifier></metadata><manifest><item id="ch1" href="ch1.xhtml" media-type="application/xhtml+xml"/></manifest><spine><itemref idref="ch1"/></spine></package>' ), 'Native EPUB package write failed.' );
			editorial_rehearsal_assert( $zip->addFromString( 'OEBPS/ch1.xhtml', '<html xmlns="http://www.w3.org/1999/xhtml"><head><title>Fixture</title></head><body><p>Fixture.</p></body></html>' ), 'Native EPUB chapter write failed.' );
		} finally {
			editorial_rehearsal_assert( $zip->close(), 'Native EPUB stage close failed.' );
		}
		editorial_rehearsal_assert( true === Free_Library_EPUB_Validator::validate( $path ), 'Real synthetic EPUB validation failed.' );
	}
	clearstatcache( true, $path );
	$size = filesize( $path );
	$sha  = hash_file( 'sha256', $path );
	editorial_rehearsal_assert( ! is_link( $path ) && is_file( $path ) && is_readable( $path ) && 0600 === ( fileperms( $path ) & 0777 ) && is_int( $size ) && $size > 0 && $size < 65536 && is_string( $sha ) && 1 === preg_match( '/\A[a-f0-9]{64}\z/D', $sha ), 'Owned stage integrity envelope failed.' );
	return array(
		'sha256' => $sha,
		'bytes'  => $size,
	);
}

/**
 * Map only the exact synthetic stage to real owned bytes, without a provider.
 *
 * @param string $reference Admitted synthetic stage locator.
 * @param string $path Fixed owned stage path.
 * @return object Native readability-checking local adapter.
 */
function editorial_rehearsal_item_media_file_local( string $reference, string $path ): object {
	return new class( $reference, $path ) {
		/**
		 * Exact actual stage requests.
		 *
		 * @var int
		 */
		public int $calls = 0;
		/**
		 * Exact admitted synthetic locator.
		 *
		 * @var string
		 */
		private string $reference;
		/**
		 * Exact owned local stage.
		 *
		 * @var string
		 */
		private string $path;

		/**
		 * Bind the one fixed mapping.
		 *
		 * @param string $reference Synthetic locator.
		 * @param string $path Owned path.
		 */
		public function __construct( string $reference, string $path ) {
			$this->reference = $reference;
			$this->path      = $path;
		}

		/**
		 * Return only the admitted path after actual file/readability checks.
		 *
		 * @param string $reference Requested synthetic locator.
		 * @return string Exact readable stage path.
		 */
		public function get_path( $reference ): string {
			editorial_rehearsal_assert( $this->reference === $reference && ! is_link( $this->path ) && is_file( $this->path ) && is_readable( $this->path ), 'Unexpected local stage reference or unreadable owned bytes.' );
			++$this->calls;
			editorial_rehearsal_assert( 1 === $this->calls, 'The writer requested staged bytes more than once.' );
			return $this->path;
		}
	};
}

/**
 * Prove staged-save copy compensation with native storage and transactions.
 *
 * @param array    $users Disposable WordPress principals.
 * @param callable $seed  Existing neutral item/version seed.
 * @return array Finite measurements without paths or database content.
 * @throws RuntimeException If a fixed synthetic fault or fixture invariant fails.
 */
function editorial_rehearsal_cover_copy_compensation( array $users, callable $seed ): array {
	global $wpdb;
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Install owned disposable actor connections and restore the original in finally.
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- This bounded native observer shares the retained rehearsal fixture.
	/** Inject one selected boundary failure while retaining native execution. */
	final class Editorial_Cover_Copy_Compensation_DB extends wpdb {
		// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

		/**

		 * Fixed case identity.
		 *
		 * @var string
		 */
		public string $mode = '';
		/**
		 * Exact prepared canonical cover tuple statement.
		 *
		 * @var string
		 */
		public string $cover_sql = '';
		/**
		 * Actual copied bytes captured before the selected write fault.
		 *
		 * @var string
		 */
		public string $copy_sha256 = '';
		/**
		 * Held copy's captured path, private to the fixture.
		 *
		 * @var string
		 */
		public string $copy_path = '';
		/**
		 * Exact captured nonce, never published as evidence.
		 *
		 * @var string
		 */
		public string $nonce = '';
		/**
		 * Attempted owned controls.
		 *
		 * @var string[]
		 */
		public array $controls = array();
		/**
		 * Fault injection count.
		 *
		 * @var int
		 */
		public int $injected = 0;
		/**
		 * Independent committed snapshot before item DML and permanent copy.
		 *
		 * @var callable|null
		 */
		public $before_start = null;
		/**
		 * Intended native postimage immediately before the owned commit.
		 *
		 * @var callable|null
		 */
		public $before_commit = null;

		/**
		 * Preserve the native statement except for the fixed fault protocol.
		 *
		 * @param string $query Native SQL statement.
		 * @return int|bool Native or explicitly injected result.
		 * @throws RuntimeException For the selected synthetic cover-write failure.
		 */
		public function query( $query ) {
			$sql = trim( (string) $query );
			if ( preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)\b/', $sql ) ) {
				$this->controls[] = $sql;
			}
			if ( 'START TRANSACTION' === $sql ) {
				if ( is_callable( $this->before_start ) ) {
					( $this->before_start )();
				}
				if ( 'start_false' === $this->mode ) {
					++$this->injected;
					return false;
				}
			}
			$cover_write = '' !== $this->cover_sql && $sql === $this->cover_sql;
			if ( $cover_write ) {
				editorial_rehearsal_assert( '' === $this->copy_sha256 && ! is_link( $this->copy_path ) && is_file( $this->copy_path ) && is_readable( $this->copy_path ), 'Compensation exact cover write must follow one real owned copy.' );
				$hash = hash_file( 'sha256', $this->copy_path );
				editorial_rehearsal_assert( is_string( $hash ) && 1 === preg_match( '/\A[a-f0-9]{64}\z/D', $hash ), 'Compensation actual copied bytes could not be captured.' );
				$this->copy_sha256 = $hash;
				if ( in_array( $this->mode, array( 'cover_false', 'cover_throw', 'rollback_false', 'reference_prior_cover', 'reference_read_false', 'file_swap' ), true ) ) {
					++$this->injected;
					if ( 'cover_throw' === $this->mode ) {
						throw new RuntimeException( 'Synthetic cover write failure.' );
					}
					if ( 'file_swap' === $this->mode ) {
						$replacement = $this->copy_path . '.replacement';
						// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Replace only the owned disposable candidate, to test inode reproof.
						editorial_rehearsal_assert( strlen( 'Retain replacement bytes' ) === file_put_contents( $replacement, 'Retain replacement bytes', LOCK_EX ), 'Replacement fixture write failed.' );
						// phpcs:ignore WordPress.WP.AlternativeFunctions.rename_rename -- One fixed rename inside the disposable upload root substitutes the candidate inode.
						editorial_rehearsal_assert( rename( $replacement, $this->copy_path ), 'Replacement fixture rename failed.' );
					}
					return false;
				}
				if ( in_array( $this->mode, array( 'cover_diagnostic_apply', 'zero_same' ), true ) ) {
					$result = parent::query( $query );
					editorial_rehearsal_assert( false !== $result, 'The underlying cover write failed before injection.' );
					++$this->injected;
					if ( 'cover_diagnostic_apply' === $this->mode ) {
						$this->last_error = 'Synthetic post-write diagnostic.';
						return $result;
					}
					return 0;
				}
			}
			if ( str_starts_with( $sql, 'ROLLBACK' ) && 'rollback_false' === $this->mode ) {
				++$this->injected;
				return false;
			}
			if ( 'COMMIT AND NO CHAIN NO RELEASE' === $sql && is_callable( $this->before_commit ) ) {
				$saved = editorial_rehearsal_item_media_db_cells( $this );
				try {
					( $this->before_commit )();
				} finally {
					foreach ( $saved as $property => $value ) {
						$this->{$property} = $value;
					}
				}
			}
			if ( str_starts_with( $sql, 'COMMIT' ) && in_array( $this->mode, array( 'commit_false_not_applied', 'commit_false_applied' ), true ) ) {
				if ( 'commit_false_applied' === $this->mode ) {
					editorial_rehearsal_assert( false !== parent::query( $query ), 'Underlying ambiguous commit failed.' );
				}
				++$this->injected;
				return false;
			}
			if ( 'reference_read_false' === $this->mode && str_starts_with( $sql, 'SELECT ' ) && '' !== $this->nonce && str_contains( $sql, $this->nonce ) && str_contains( $sql, 'LIMIT 1' ) ) {
				++$this->injected;
				$this->last_error = 'Synthetic reference proof failure.';
				return false;
			}
			return parent::query( $query );
		}
	}

	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$items         = editorial_rehearsal_table( 'items' );
	$versions      = editorial_rehearsal_table( 'item_versions' );
	$receipts      = array();
	$upload_root   = sys_get_temp_dir() . '/free-library-cover-compensation-' . bin2hex( random_bytes( 6 ) );
	editorial_rehearsal_assert( wp_mkdir_p( $upload_root . '/free-library/fixture' ), 'Compensation upload fixture root creation failed.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict only the newly created private disposable root.
	editorial_rehearsal_assert( chmod( $upload_root, 0700 ), 'Compensation upload fixture root protection failed.' );
	$upload_filter = static function ( array $uploads ) use ( $upload_root ): array {
		$uploads['basedir'] = $upload_root;
		$uploads['path']    = $upload_root;
		$uploads['baseurl'] = 'https://editorial-command-rehearsal.invalid/cover-compensation';
		$uploads['url']     = $uploads['baseurl'];
		$uploads['subdir']  = '';
		$uploads['error']   = false;
		return $uploads;
	};
	$snapshot      = static function ( wpdb $db ): array {
		$tables     = array(
			editorial_rehearsal_table( 'items' ),
			editorial_rehearsal_table( 'item_versions' ),
			editorial_rehearsal_table( 'item_author_relationships' ),
			editorial_rehearsal_table( 'term_relationships' ),
			editorial_rehearsal_table( 'collection_relationships' ),
			editorial_rehearsal_table( 'authors' ),
			editorial_rehearsal_table( 'author_aliases' ),
			$db->posts,
			$db->postmeta,
			$db->options,
			$db->usermeta,
		);
		$result     = array();
		$count      = 0;
		$cache_rows = 0;
		foreach ( $tables as $table ) {
			$rows = $db->get_results( $db->prepare( 'SELECT * FROM %i ORDER BY 1, 2 LIMIT 10001', $table ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows ) && '' === $db->last_error, 'Compensation snapshot read failed.' );
			$count += count( $rows );
			editorial_rehearsal_assert( $count <= 10000, 'Compensation snapshot exceeded its finite row envelope.' );
			if ( $db->options === $table ) {
				foreach ( $rows as &$option ) {
					if ( 'free_library_public_cache_version' === $option['option_name'] ) {
						editorial_rehearsal_assert( is_string( $option['option_value'] ) && '' !== $option['option_value'], 'Compensation public cache generation is not a nonempty opaque string.' );
						$option['option_value'] = '__derived_public_cache_version__';
						++$cache_rows;
					}
				}
				unset( $option );
			}
			$result[ $table ] = $rows;
		}
		editorial_rehearsal_assert( 1 === $cache_rows, 'Compensation requires exactly one retained public cache version row.' );
		return $result;
	};
	$files         = static function () use ( $upload_root ): array {
		$result  = array();
		$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $upload_root, FilesystemIterator::SKIP_DOTS ) );
		foreach ( $entries as $entry ) {
			editorial_rehearsal_assert( count( $result ) < 128 && ! $entry->isLink(), 'Compensation file snapshot exceeded its owned envelope.' );
			if ( $entry->isFile() ) {
				$key            = substr( $entry->getPathname(), strlen( $upload_root ) + 1 );
				$result[ $key ] = hash_file( 'sha256', $entry->getPathname() );
				editorial_rehearsal_assert( is_string( $result[ $key ] ), 'Compensation file hash failed.' );
			}
		}
		ksort( $result );
		return $result;
	};
	add_filter( 'upload_dir', $upload_filter, 100 );
	try {
		wp_set_current_user( $users['admin'] );
		// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Fixed backend PNG bytes exercise real storage, with no rendered-image claim.
		$bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=', true );
		editorial_rehearsal_assert( is_string( $bytes ) && 68 === strlen( $bytes ), 'Compensation source bytes are invalid.' );
		$modes = array( 'start_false', 'cover_false', 'cover_throw', 'cover_diagnostic_apply', 'rollback_false', 'commit_false_not_applied', 'commit_false_applied', 'reference_prior_cover', 'reference_read_false', 'file_swap', 'zero_same' );
		foreach ( $modes as $mode ) {
			list( $item_id, $version_id ) = $seed( true );
			$source_path                  = $upload_root . '/free-library/fixture/source-' . $mode . '.png';
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write only fixed synthetic backend bytes inside the private disposable root.
			editorial_rehearsal_assert( 68 === file_put_contents( $source_path, $bytes, LOCK_EX ), 'Compensation source file creation failed.' );
			$attachment = wp_insert_attachment(
				array(
					'post_mime_type' => 'image/png',
					'post_title'     => 'Compensation fixture',
					'post_status'    => 'inherit',
					'post_author'    => $users['admin'],
				),
				$source_path,
				0,
				true
			);
			editorial_rehearsal_assert( is_int( $attachment ) && $attachment > 0, 'Compensation attachment creation failed.' );
			$row = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $row ) && '' === $original->last_error, 'Compensation seeded item read failed.' );
			$cache_generation = free_library_bump_public_cache_version();
			editorial_rehearsal_assert( is_string( $cache_generation ) && '' !== $cache_generation, 'Compensation public cache initialization was not acknowledged.' );
			$db       = new Editorial_Cover_Copy_Compensation_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$db->mode = $mode;
			$db->set_prefix( $original->prefix );
			$db->suppress_errors( true );
			editorial_rehearsal_item_media_repeatable_read( $db );
			editorial_rehearsal_item_media_innodb( $db, array( $items, $versions ) );
			$before            = null;
			$precommit         = null;
			$files_before      = null;
			$copy_ref          = '';
			$title             = 'Compensation requested title ' . $mode;
			$db->before_start  = static function () use ( &$before, &$files_before, $snapshot, $files, $original, $db, $row, $items, $item_id ): void {
				editorial_rehearsal_assert( null === $before && null === $files_before && '' === $db->copy_path, 'Compensation START must precede permanent copy allocation and preimage capture.' );
				$before       = $snapshot( $original );
				$files_before = $files();
				$current      = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
				editorial_rehearsal_assert( $row === $current && '' === $original->last_error, 'Compensation START did not retain the complete seeded original item/title.' );
			};
			$db->before_commit = static function () use ( &$precommit, &$copy_ref, $snapshot, $db, $items, $item_id, $title, $row ): void {
				editorial_rehearsal_assert( null === $precommit && true === Free_Library_Transaction_State::is_active( $db ), 'Compensation postimage requires the sole active owned precommit boundary.' );
				$current = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
				editorial_rehearsal_assert( is_array( $current ) && '' === $db->last_error && $item_id === (int) $current['id'] && $title === $current['title'] && (int) $row['content_revision'] + 1 === (int) $current['content_revision'] && '' !== $copy_ref && $copy_ref === $current['thumbnail_path'] && $copy_ref === $current['og_image_path'], 'Compensation actual precommit item did not persist the exact requested title, revision and canonical cover paths.' );
				$precommit = $snapshot( $db );
			};
			$filename_filter   = static function ( string $filename, string $extension, string $directory ) use ( $db, $upload_root, &$copy_ref, $mode, $original, $items, $item_id, $versions, $version_id, &$before ): string {
				unset( $extension );
				if ( preg_match( '/^cover-([a-f0-9]{32})(?:-[0-9]+)?\.[a-z0-9]+$/D', $filename, $match ) ) {
					editorial_rehearsal_assert( '' === $db->copy_path && str_starts_with( $directory, $upload_root . '/free-library/' ), 'Compensation copy allocation escaped the owned root or repeated.' );
					$db->copy_path = trailingslashit( $directory ) . $filename;
					$db->nonce     = $match[1];
					$copy_ref      = substr( $db->copy_path, strlen( $upload_root ) + 1 );
					$db->cover_sql = $original->prepare( 'UPDATE %i SET thumbnail_path = %s, og_image_path = %s WHERE id = %d', $items, $copy_ref, $copy_ref, $item_id );
					if ( 'reference_prior_cover' === $mode ) {
						$metadata = wp_json_encode( array( 'pdf_replacement_history' => array( array( 'prior_marker' => array( 'prior_cover' => array( 'thumbnail_path' => $copy_ref ) ) ) ) ) );
						editorial_rehearsal_assert( 1 === $original->update( $versions, array( 'source_metadata' => $metadata ), array( 'id' => $version_id ) ) && '' === $original->last_error, 'Retained replacement-history reference setup failed.' );
						editorial_rehearsal_assert( is_array( $before ), 'Retained replacement-history write requires the already captured committed preimage.' );
						$matched = 0;
						foreach ( $before[ $versions ] as &$version ) {
							if ( $version_id === (int) $version['id'] ) {
								$version['source_metadata'] = $metadata;
								++$matched;
							}
						}
						unset( $version );
						editorial_rehearsal_assert( 1 === $matched, 'Retained replacement-history preimage update did not identify exactly the known synthetic version.' );
					}
				}
				return $filename;
			};
			add_filter( 'wp_unique_filename', $filename_filter, 100, 3 );
			$GLOBALS['wpdb'] = $db;
			try {
				$writer = new Free_Library_Item_Write_Service();
				$result = $writer->update_item(
					$item_id,
					array(
						'title'             => $title,
						'expected_revision' => (int) $row['content_revision'],
						'thumbnail_id'      => $attachment,
					)
				);
				editorial_rehearsal_assert(
					is_array( $before ) && is_array( $files_before ) && ( 'start_false' === $mode ? ( '' === $copy_ref && '' === $db->copy_path && '' === $db->cover_sql && '' === $db->copy_sha256 ) : ( '' !== $copy_ref && '' !== $db->cover_sql && hash( 'sha256', $bytes ) === $db->copy_sha256 ) ),
					'Compensation native preimage/copy capture is missing: ' . $mode . ' ' . wp_json_encode(
						array(
							'error_code' => is_wp_error( $result ) ? $result->get_error_code() : 'none',
							'copy'       => '' !== $copy_ref,
							'preimage'   => is_array( $before ),
						)
					)
				);
				editorial_rehearsal_assert( ( in_array( $mode, array( 'rollback_false', 'reference_read_false' ), true ) ? 2 : 1 ) === $db->injected, 'Compensation fault injection did not match the fixed protocol.' );
				editorial_rehearsal_assert( is_file( $source_path ) && hash_equals( hash( 'sha256', $bytes ), (string) hash_file( 'sha256', $source_path ) ), 'Compensation changed the original attachment source bytes.' );
				$active = Free_Library_Transaction_State::is_active( $db );
				if ( 'zero_same' === $mode ) {
					editorial_rehearsal_assert( $item_id === $result && false === $active, 'Exact zero-result cover persistence was not admitted.' );
					$stored = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $item_id ), ARRAY_A );
					editorial_rehearsal_assert( is_array( $stored ) && '' === $original->last_error && $title === $stored['title'] && (int) $row['content_revision'] + 1 === (int) $stored['content_revision'] && $copy_ref === $stored['thumbnail_path'] && $copy_ref === $stored['og_image_path'] && ( ! array_key_exists( 'thumbnail_id', $stored ) || 0 === (int) $stored['thumbnail_id'] ) && hash_equals( hash( 'sha256', $bytes ), (string) hash_file( 'sha256', $db->copy_path ) ), 'Healthy native cover did not persist the exact owned bytes/tuple.' );
					$success = $snapshot( $original );
					editorial_rehearsal_assert( $before[ $original->posts ] === $success[ $original->posts ] && $before[ $original->postmeta ] === $success[ $original->postmeta ], 'Successful cover save changed original attachment records.' );
					$receipts[ $mode ] = 'exact_persisted_copy';
					continue;
				}
				$error = 'library_cover_migration_update_failed';
				if ( 'start_false' === $mode ) {
					$error = 'library_cover_migration_transaction_failed';
				} elseif ( str_starts_with( $mode, 'commit_false_' ) ) {
					$error = 'library_cover_migration_commit_failed';
				}
				editorial_rehearsal_assert( is_wp_error( $result ) && $error === $result->get_error_code() && 500 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'Compensation native service returned an unexpected finite error: ' . $mode );
				editorial_rehearsal_assert( ( 'rollback_false' === $mode ) === $active, 'Compensation native transaction state was misclassified.' );
				$after = $snapshot( $original );
				if ( 'commit_false_applied' === $mode ) {
					editorial_rehearsal_assert( is_array( $precommit ) && $precommit === $after && $before[ $versions ] === $after[ $versions ], 'Ambiguous applied commit differs from its actual native precommit postimage or added a version tombstone.' );
				} else {
					editorial_rehearsal_assert( $before === $after, 'Native known/uncertain failure changed the original committed rows: ' . $mode );
				}
				$compensated    = in_array( $mode, array( 'start_false', 'cover_false', 'cover_throw', 'cover_diagnostic_apply' ), true );
				$expected_files = $files_before;
				if ( ! $compensated ) {
					$expected_files[ $copy_ref ] = 'file_swap' === $mode ? hash( 'sha256', 'Retain replacement bytes' ) : $db->copy_sha256;
					ksort( $expected_files );
				}
				editorial_rehearsal_assert( $expected_files === $files() && is_file( $source_path ) && hash_equals( hash( 'sha256', $bytes ), (string) hash_file( 'sha256', $source_path ) ), 'Native compensation removed or changed a source/unrelated/referenced file: ' . $mode );
				if ( 'rollback_false' === $mode ) {
					$db->mode = '';
					editorial_rehearsal_assert( false !== $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $db ) && $before === $snapshot( $original ), 'Fixture rollback did not restore the uncertain actor preimage.' );
				}
				$receipts[ $mode ] = $compensated ? 'proven_copy_removed' : 'uncertain_or_referenced_copy_retained';
			} finally {
				remove_filter( 'wp_unique_filename', $filename_filter, 100 );
				$db->mode = '';
				if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
					$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				}
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}
		editorial_rehearsal_assert( 11 === count( $receipts ), 'Compensation fixed native case count changed.' );
		return array(
			'cases'   => count( $receipts ),
			'results' => $receipts,
		);
	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
		remove_filter( 'upload_dir', $upload_filter, 100 );
		$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $upload_root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		foreach ( $entries as $entry ) {
			if ( $entry->isDir() && ! $entry->isLink() ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only directories inside this owned disposable root.
				rmdir( $entry->getPathname() );
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only files/symlinks inside this owned disposable root.
				unlink( $entry->getPathname() );
			}
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only the owned disposable root after its bounded descendants.
		rmdir( $upload_root );
		// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	}
}


/**
 * Prove short reference transactions and both actual deletion race orders.
 *
 * @param array<string,int> $users Native principals.
 * @param callable          $seed Existing finite media fixture seeder.
 * @return array<string,mixed> Finite acceptance measurements.
 */
function editorial_rehearsal_cross_item_references( array $users, callable $seed ): array {
	// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- The native fixture selects and restores only its disposable connections.
	global $wpdb;
	$original = $wpdb;
	$table    = editorial_rehearsal_table( 'item_versions' );
	$service  = new Free_Library_Media_Service( false );
	$cases    = 0;
	foreach ( array( 'direct', 'alias', 'borrowed', 'commit_response', 'commit_idle' ) as $mode ) {
		$source_item = editorial_rehearsal_item( 'reference-source-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$target      = editorial_rehearsal_item( 'reference-target-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$source      = $seed(
			$source_item,
			$users['admin'],
			array(
				'source_type'      => 'youtube',
				'file_type'        => 'video',
				'source_value'     => 'AbCdEfGhI_1',
				'provider_managed' => 0,
			)
		);
		$supplied    = $source;
		if ( 'alias' === $mode ) {
			$alias_item = editorial_rehearsal_item( 'reference-alias-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$supplied   = $seed(
				$alias_item,
				$users['admin'],
				array(
					'source_type'       => 'youtube',
					'file_type'         => 'video',
					'source_value'      => 'AbCdEfGhI_1',
					'source_version_id' => $source,
					'provider_managed'  => 0,
				)
			);
		}
		$before = editorial_rehearsal_row( $table, $source );
		$db     = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
			/**
			 * One finite native completion fault.
			 *
			 * @var string
			 */
			public string $fault = '';
			/**
			 * Actual end controls issued by the operation.
			 *
			 * @var string[]
			 */
			public array $controls = array();
			/**
			 * Fail the first passive proof after a real committed acknowledgement.
			 *
			 * @var bool
			 */
			public bool $fail_idle = false;
			/**
			 * Observe native controls and inject a completion fault after real SQL.
			 *
			 * @param string $query Native SQL.
			 * @return int|bool Native protocol result.
			 */
			public function query( $query ) {
				$sql = trim( (string) $query );
				if ( preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)\b/', $sql ) ) {
					$this->controls[] = $sql;
				}
				if ( $this->fail_idle && str_starts_with( $sql, 'SAVEPOINT free_library_command_guard_' ) ) {
					$this->fail_idle  = false;
					$this->last_error = '';
					return false;
				}
				$result = parent::query( $query );
				if ( 'COMMIT AND NO CHAIN NO RELEASE' === $sql && in_array( $this->fault, array( 'commit_response', 'commit_idle' ), true ) ) {
					editorial_rehearsal_assert( 0 === $result && '' === $this->last_error, 'Reference completion fault did not follow a real successful native COMMIT.' );
					$lost             = 'commit_response' === $this->fault;
					$this->fail_idle  = ! $lost;
					$this->fault      = '';
					$this->last_error = $lost ? 'Synthetic private lost response.' : '';
					return $lost ? false : $result;
				}
				return $result;
			}
		};
		$db->set_prefix( $original->prefix );
		$db->fault       = $mode;
		$GLOBALS['wpdb'] = $db;
		try {
			if ( 'borrowed' === $mode ) {
				editorial_rehearsal_assert( 0 === $db->query( 'START TRANSACTION' ) && true === Free_Library_Transaction_State::is_active( $db ), 'Reference native caller transaction could not start.' );
				$db->controls = array();
			}
			$result = $service->save_versions( $target, array( array( 'id' => $supplied ) ) );
			if ( in_array( $mode, array( 'commit_response', 'commit_idle' ), true ) ) {
				editorial_rehearsal_assert(
					is_wp_error( $result ) && 'media_reference_save_failed' === $result->get_error_code() && array(
						'status'              => 500,
						'transaction_outcome' => 'unknown',
					) === $result->get_error_data(),
					'Reference completion uncertainty was falsely reported as success or not committed.'
				);
			} else {
				editorial_rehearsal_assert( true === $result, 'Native reference operation refused an admitted source.' );
			}
			if ( 'borrowed' === $mode ) {
				editorial_rehearsal_assert( array() === $db->controls && true === Free_Library_Transaction_State::is_active( $db ) && 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $target ) ), 'Reference operation ended or published caller-owned work.' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent native fixture observer.
				editorial_rehearsal_assert( 0 === $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && 0 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $target ) ), 'Caller rollback did not remove its uncommitted reference.' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Native fixture rollback and observer.
			} else {
				editorial_rehearsal_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->controls && false === Free_Library_Transaction_State::is_active( $db ), 'Reference owned transaction did not complete without compensating committed data.' );
				editorial_rehearsal_assert( true === $service->save_versions( $target, array( array( 'id' => $supplied ) ) ) && 1 === (int) $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND source_version_id = %d AND provider_managed = 0', $table, $target, $source ) ), 'Native reference retry duplicated or lost its canonical pointer.' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent native fixture observer.
			}
			editorial_rehearsal_assert( editorial_rehearsal_row( $table, $source ) === $before, 'Reference transaction mutated its canonical source.' );
			++$cases;
		} finally {
			if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}
	}
	// The lineage guard must see a distinct derived asset after an old empty snapshot.
	$source_item = editorial_rehearsal_item( 'lineage-source-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
	$target      = editorial_rehearsal_item( 'lineage-target-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
	$source      = $seed( $source_item, $users['admin'] );
	$db          = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$db->set_prefix( $original->prefix );
	$GLOBALS['wpdb'] = $db;
	try {
		editorial_rehearsal_item_media_repeatable_read( $db );
		editorial_rehearsal_assert( 0 === $db->query( 'START TRANSACTION' ) && 0 === (int) $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE source_version_id = %d', $table, $source ) ), 'Derived lineage stale snapshot did not start empty.' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Native fixture snapshot only.
		$derived = $seed(
			$target,
			$users['admin'],
			array(
				'source_value'      => 'https://example.invalid/derived',
				'source_version_id' => $source,
			)
		);
		editorial_rehearsal_assert( 0 === (int) $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE source_version_id = %d', $table, $source ) ), 'Native RR lineage snapshot was refreshed unexpectedly.' ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Native fixture snapshot only.
		$result = $service->assert_versions_deletable( array( $source ), array( $source_item ) );
		editorial_rehearsal_assert( is_wp_error( $result ) && 'library_media_has_derived_versions' === $result->get_error_code() && array( $derived ) === $result->get_error_data()['derived_version_ids'], 'Current lineage guard missed the independently committed derived version.' );
		++$cases;
	} finally {
		if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		}
		$db->close();
		$GLOBALS['wpdb'] = $original;
	}
	$races = array();
	foreach ( array( 'direct', 'alias' ) as $kind ) {
		foreach ( array( 'writer_first', 'deletion_first' ) as $order ) {
			$source_item = editorial_rehearsal_item( 'reference-race-source-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$alias_item  = 'alias' === $kind ? editorial_rehearsal_item( 'reference-race-alias-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' ) : 0;
			$target      = editorial_rehearsal_item( 'reference-race-target-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$source      = $seed(
				$source_item,
				$users['admin'],
				array(
					'source_type'      => 'youtube',
					'file_type'        => 'video',
					'source_value'     => 'AbCdEfGhI_1',
					'provider_managed' => 0,
				)
			);
			if ( $alias_item > 0 ) {
				$seed(
					$alias_item,
					$users['admin'],
					array(
						'source_type'       => 'youtube',
						'file_type'         => 'video',
						'source_value'      => 'AbCdEfGhI_1',
						'source_version_id' => $source,
						'provider_managed'  => 0,
					)
				);
			}
			$family = 'alias' === $kind ? 'cross_item_reference_alias' : 'cross_item_reference';
			$actors = editorial_rehearsal_item_media_race_processes( $order, $source_item, $target, $family );
			editorial_rehearsal_assert( $actors[0]['connection'] !== $actors[1]['connection'] && true === $actors[0]['held_proved'] && true === $actors[0]['lock_wait_proved'] && 'canonical_reference' === $actors[0]['wait_location'] && 'success' === $actors[0]['result']['outcome'], 'Actual reference/deletion race omitted its independent native row wait.' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent postjoin native fixture observer.
			$rows = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d', $table, $target ), ARRAY_A );
			if ( 'writer_first' === $order ) {
				editorial_rehearsal_assert( 'success' === $actors[1]['result']['outcome'] && true === $actors[1]['stale_snapshot_proved'] && true === $actors[1]['current_lineage_proved'] && 1 === count( $rows ) && 'ready' === $rows[0]['readiness_status'] && 'AbCdEfGhI_1' === $rows[0]['source_value'], 'Deletion missed a committed same-asset reference or left its canonical pointer dangling.' );
				if ( 'direct' === $kind ) {
					editorial_rehearsal_assert( empty( $rows[0]['source_version_id'] ), 'Direct surviving reference did not become the canonical owner.' );
				} else {
					$canonical = editorial_rehearsal_row( $table, (int) $rows[0]['source_version_id'] );
					editorial_rehearsal_assert( (int) $canonical['item_id'] === $alias_item && empty( $canonical['source_version_id'] ) && 'ready' === $canonical['readiness_status'] && 'AbCdEfGhI_1' === $canonical['source_value'], 'Surviving alias lineage did not resolve to its transferred canonical owner.' );
				}
			} else {
				editorial_rehearsal_assert( isset( $actors[1]['result']['error_code'] ) && in_array( $actors[1]['result']['error_code'], array( 'media_version_not_found', 'media_version_deletion_pending', 'media_reference_source_changed' ), true ) && array() === $rows, 'Reference writer continued after source deletion.' );
			}
			$races[ $kind . '_' . $order ] = array(
				'native_row_wait'   => true,
				'transaction_ended' => true,
			);
			++$cases;
		}
	}
	// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
	return array(
		'cases'                    => $cases,
		'caller_ownership'         => true,
		'unknown_commit_replay'    => true,
		'current_lineage_snapshot' => true,
		'races'                    => $races,
		'provider_io'              => false,
	);
}

/**
 * Rehearse native media SQL consumers not covered by item-deletion transactions.
 *
 * @param array $users Disposable WordPress principals.
 * @return array<string,bool> Finite synthetic evidence.
 */
function editorial_rehearsal_media_sql_cases( array $users ): array {
	global $wpdb;

	$database = $wpdb;
	editorial_rehearsal_assert(
		$database instanceof wpdb
		&& 1 === preg_match( '/\Afl_editorial_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& false === Free_Library_Transaction_State::is_active( $database )
		&& '' === (string) $database->last_error
		&& isset( $users['admin'] )
		&& (int) $users['admin'] > 0,
		'Media SQL rehearsal requires its idle disposable WordPress database and fixture administrator.'
	);
	editorial_rehearsal_assert(
		class_exists( 'Free_Library_Media_Service' ) && class_exists( 'Free_Library_Google_Drive_API' ),
		'Media SQL rehearsal requires the real media service and Drive API.'
	);

	$original_user     = get_current_user_id();
	$mail_before       = (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 );
	$http_attempts     = 0;
	$http_observer     = static function ( $preempt, $arguments, $url ) use ( &$http_attempts ) {
		unset( $preempt, $arguments, $url );
		++$http_attempts;
		return new WP_Error( 'editorial_rehearsal_http_blocked', 'External HTTP is blocked in this fixture.' );
	};
	$option_name       = 'free_library_google_drive_folder_id';
	$option_missing    = new stdClass();
	$option_before     = get_option( $option_name, $option_missing );
	$option_existed    = $option_before !== $option_missing;
	$option_touched    = false;
	$drive_property    = new ReflectionProperty( Free_Library_Google_Drive_API::class, '_instance' );
	$drive_before      = $drive_property->getValue();
	$drive_replaced    = false;
	$query_observer    = null;
	$query_observing   = false;
	$mutation_observed = false;
	$item_query_seen   = false;
	$parent_query_seen = false;
	$rollback_result   = null;
	$rollback_error    = null;
	$rollback_issued   = false;
	$version_ids       = array();
	$before_versions   = array();
	$before_binding    = array();
	$binding_id        = 0;
	$attachment_id     = 2147483001;
	$tombstone_id      = 0;

	add_filter( 'pre_http_request', $http_observer, PHP_INT_MAX, 3 );
	try {
		wp_set_current_user( (int) $users['admin'] );
		$items_table           = editorial_rehearsal_table( 'items' );
		$versions_table        = editorial_rehearsal_table( 'item_versions' );
		$bindings_table        = editorial_rehearsal_table( 'youtube_caption_bindings' );
		$terms_table           = editorial_rehearsal_table( 'terms' );
		$relationships         = editorial_rehearsal_table( 'term_relationships' );
		$token                 = bin2hex( random_bytes( 6 ) );
		$item_a                = editorial_rehearsal_item( 'media-sql-source-' . $token, (int) $users['admin'], 'publish', 'public' );
		$item_b                = editorial_rehearsal_item( 'media-sql-reference-' . $token, (int) $users['admin'], 'publish', 'public' );
		$course_term_id        = editorial_rehearsal_item_type( $item_a, 'course' );
		$video_source_value    = 'AbCdEfGhI_1';
		$subtitle_source_value = 'media-sql-subtitle.srt';
		$video_source_hash     = hash( 'sha256', 'youtube:' . $video_source_value );
		$subtitle_source_hash  = hash( 'sha256', 'local_file:' . $subtitle_source_value );
		$fixed_date            = '2026-10-23 12:00:00';

		editorial_rehearsal_assert(
			$item_a !== $item_b && $course_term_id > 0 && '' === (string) $database->last_error,
			'Synthetic media items or their course type relation were not created cleanly.'
		);
		editorial_rehearsal_assert(
			1 === (int) $database->update(
				$items_table,
				array(
					'title'       => 'NativeParent',
					'item_author' => 'FixtureParent',
				),
				array( 'id' => $item_a ),
				array( '%s', '%s' ),
				array( '%d' )
			)
			&& '' === (string) $database->last_error,
			'Synthetic parent projection fields could not be saved.'
		);
		editorial_rehearsal_assert(
			1 === (int) $database->update(
				$items_table,
				array(
					'parent_id'   => $item_a,
					'title'       => 'NativeChild',
					'item_author' => 'FixtureChild',
				),
				array( 'id' => $item_b ),
				array( '%d', '%s', '%s' ),
				array( '%d' )
			)
			&& '' === (string) $database->last_error,
			'Synthetic child projection fields could not be saved.'
		);

		$version_seed = array(
			'item_id'             => $item_a,
			'author_id'           => (int) $users['admin'],
			'file_type'           => 'video',
			'source_type'         => 'youtube',
			'source_value'        => $video_source_value,
			'is_encrypted'        => 0,
			'original_filename'   => '',
			'language_code'       => 'en',
			'version_role'        => 'main',
			'is_primary'          => 1,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'readiness_status'    => 'ready',
			'playback_compatible' => 1,
			'provider_managed'    => 1,
			'source_hash'         => $video_source_hash,
			'date_created'        => $fixed_date,
		);
		editorial_rehearsal_assert(
			1 === (int) $database->insert( $versions_table, $version_seed )
			&& (int) $database->insert_id > 0
			&& '' === (string) $database->last_error,
			'Synthetic canonical video version could not be created.'
		);
		$video_source_id = (int) $database->insert_id;

		$version_seed['item_id']           = $item_b;
		$version_seed['is_primary']        = 0;
		$version_seed['source_version_id'] = $video_source_id;
		$version_seed['provider_managed']  = 0;
		editorial_rehearsal_assert(
			1 === (int) $database->insert( $versions_table, $version_seed )
			&& (int) $database->insert_id > 0
			&& '' === (string) $database->last_error,
			'Synthetic surviving video reference could not be created.'
		);
		$video_successor_id = (int) $database->insert_id;

		$version_seed['item_id']             = $item_a;
		$version_seed['file_type']           = 'srt';
		$version_seed['source_type']         = 'local_file';
		$version_seed['source_value']        = $subtitle_source_value;
		$version_seed['is_primary']          = 0;
		$version_seed['source_version_id']   = null;
		$version_seed['playback_compatible'] = 0;
		$version_seed['provider_managed']    = 1;
		$version_seed['source_hash']         = $subtitle_source_hash;
		editorial_rehearsal_assert(
			1 === (int) $database->insert( $versions_table, $version_seed )
			&& (int) $database->insert_id > 0
			&& '' === (string) $database->last_error,
			'Synthetic canonical subtitle version could not be created.'
		);
		$subtitle_source_id = (int) $database->insert_id;

		$version_seed['item_id']           = $item_b;
		$version_seed['source_version_id'] = $subtitle_source_id;
		$version_seed['provider_managed']  = 0;
		editorial_rehearsal_assert(
			1 === (int) $database->insert( $versions_table, $version_seed )
			&& (int) $database->insert_id > 0
			&& '' === (string) $database->last_error,
			'Synthetic surviving subtitle reference could not be created.'
		);
		$subtitle_successor_id = (int) $database->insert_id;
		$version_ids           = array( $video_source_id, $video_successor_id, $subtitle_source_id, $subtitle_successor_id );
		editorial_rehearsal_assert(
			4 === count( array_unique( $version_ids ) )
			&& min( $version_ids ) > 0,
			'Synthetic video and subtitle versions did not receive four distinct IDs.'
		);
		editorial_rehearsal_assert(
			1 === (int) $database->insert(
				$bindings_table,
				array(
					'item_id'                  => $item_a,
					'youtube_video_version_id' => $video_source_id,
					'subtitle_version_id'      => $subtitle_source_id,
					'youtube_caption_id'       => null,
					'source_hash'              => $video_source_hash,
					'sync_status'              => 'pending',
					'attempts'                 => 0,
					'last_error'               => '',
					'last_synced_at'           => null,
					'date_created'             => $fixed_date,
					'date_modified'            => $fixed_date,
				)
			)
			&& (int) $database->insert_id > 0
			&& '' === (string) $database->last_error,
			'Synthetic YouTube caption binding could not be created.'
		);
		$binding_id = (int) $database->insert_id;

		$read_versions   = static function () use ( $database, $versions_table, $version_ids ): array {
			$rows = $database->get_results(
				$database->prepare( 'SELECT * FROM %i WHERE id IN (%d,%d,%d,%d) ORDER BY id ASC', $versions_table, $version_ids[0], $version_ids[1], $version_ids[2], $version_ids[3] ),
				ARRAY_A
			);
			editorial_rehearsal_assert( is_array( $rows ) && 4 === count( $rows ) && '' === (string) $database->last_error, 'Native version snapshot failed.' );
			return $rows;
		};
		$read_binding    = static function () use ( $database, $bindings_table, $binding_id ): array {
			$row = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE id = %d', $bindings_table, $binding_id ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $row ) && '' === (string) $database->last_error, 'Native caption binding snapshot failed.' );
			return $row;
		};
		$before_versions = $read_versions();
		$before_binding  = $read_binding();
		$media_service   = new Free_Library_Media_Service( false );
		$stage_method    = new ReflectionMethod( Free_Library_Media_Service::class, 'stage_versions_for_deletion' );

		try {
			$start_result = $database->query( 'START TRANSACTION' );
			editorial_rehearsal_assert(
				0 === $start_result
				&& '' === (string) $database->last_error
				&& true === Free_Library_Transaction_State::is_active( $database ),
				'Native caller-owned media transaction did not start cleanly.'
			);
			$staged = $stage_method->invoke( $media_service, array( $video_source_id, $subtitle_source_id ), $item_a );
			editorial_rehearsal_assert(
				array( $video_source_id, $subtitle_source_id ) === $staged
				&& '' === (string) $database->last_error
				&& $GLOBALS['wpdb'] === $database
				&& true === Free_Library_Transaction_State::is_active( $database ),
				'Native canonical-version staging changed caller transaction ownership or failed.'
			);

			$staged_versions = $read_versions();
			$staged_binding  = $read_binding();
			$staged_by_id    = array();
			foreach ( $staged_versions as $staged_version ) {
				$staged_by_id[ (int) $staged_version['id'] ] = $staged_version;
			}
			$video_source_row       = $staged_by_id[ $video_source_id ];
			$video_successor_row    = $staged_by_id[ $video_successor_id ];
			$subtitle_source_row    = $staged_by_id[ $subtitle_source_id ];
			$subtitle_successor_row = $staged_by_id[ $subtitle_successor_id ];
			editorial_rehearsal_assert(
				(int) $video_successor_row['item_id'] === $item_b
				&& 1 === (int) $video_successor_row['provider_managed']
				&& null === $video_successor_row['source_version_id']
				&& (int) $subtitle_successor_row['item_id'] === $item_b
				&& 1 === (int) $subtitle_successor_row['provider_managed']
				&& null === $subtitle_successor_row['source_version_id'],
				'Surviving video and subtitle references did not receive canonical ownership.'
			);
			editorial_rehearsal_assert(
				0 === (int) $video_source_row['item_id']
				&& 'pending_delete' === $video_source_row['readiness_status']
				&& 0 === (int) $video_source_row['provider_managed']
				&& 0 === (int) $subtitle_source_row['item_id']
				&& 'pending_delete' === $subtitle_source_row['readiness_status']
				&& 0 === (int) $subtitle_source_row['provider_managed'],
				'Canonical video and subtitle versions did not enter the expected pending-delete state.'
			);
			editorial_rehearsal_assert(
				(int) $staged_binding['youtube_video_version_id'] === $video_successor_id
				&& (int) $staged_binding['subtitle_version_id'] === $subtitle_successor_id
				&& (int) $staged_binding['item_id'] === $item_b,
				'Caption binding did not follow both canonical version endpoints to the surviving item.'
			);

			$first_tombstones = $media_service->stage_managed_attachment_deletions( array( $attachment_id ), $item_a );
			editorial_rehearsal_assert(
				is_array( $first_tombstones )
				&& 1 === count( $first_tombstones )
				&& (int) $first_tombstones[0] > 0
				&& '' === (string) $database->last_error,
				'Native managed attachment staging did not create one tombstone.'
			);
			$second_tombstones = $media_service->stage_managed_attachment_deletions( array( $attachment_id ), $item_a );
			editorial_rehearsal_assert(
				$first_tombstones === $second_tombstones && '' === (string) $database->last_error,
				'Native managed attachment replay did not reuse its pending tombstone.'
			);
			$tombstone_id = (int) $first_tombstones[0];
			$tombstones   = $database->get_results(
				$database->prepare(
					'SELECT * FROM %i WHERE item_id = 0 AND source_type = %s AND source_value = %s AND readiness_status = %s ORDER BY id ASC',
					$versions_table,
					'media_library_id',
					(string) $attachment_id,
					'pending_delete'
				),
				ARRAY_A
			);
			editorial_rehearsal_assert(
				is_array( $tombstones )
				&& 1 === count( $tombstones )
				&& (int) $tombstones[0]['id'] === $tombstone_id
				&& '' === (string) $database->last_error,
				'Native attachment staging did not retain exactly one pending tombstone.'
			);
		} finally {
			$transaction_state = Free_Library_Transaction_State::is_active( $database );
			if ( true === $transaction_state || null === $transaction_state ) {
				$rollback_issued = true;
				$rollback_result = $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				$rollback_error  = (string) $database->last_error;
			}
		}

		editorial_rehearsal_assert(
			$rollback_issued
			&& 0 === $rollback_result
			&& '' === $rollback_error
			&& false === Free_Library_Transaction_State::is_active( $database )
			&& '' === (string) $database->last_error
			&& $GLOBALS['wpdb'] === $database,
			'Caller-owned media transaction was not rolled back once to its original idle connection.'
		);
		editorial_rehearsal_assert(
			$before_versions === $read_versions()
			&& $before_binding === $read_binding(),
			'Native rollback did not restore exact media and caption-binding preimages.'
		);
		$remaining_tombstones = (int) $database->get_var(
			$database->prepare(
				'SELECT COUNT(*) FROM %i WHERE item_id = 0 AND source_type = %s AND source_value = %s AND readiness_status = %s',
				$versions_table,
				'media_library_id',
				(string) $attachment_id,
				'pending_delete'
			)
		);
		editorial_rehearsal_assert( 0 === $remaining_tombstones && '' === (string) $database->last_error, 'Rolled-back attachment staging retained a tombstone.' );

		$fake_drive = new class() extends Free_Library_Google_Drive_API {
			/** Captured synthetic folder lookups.
			 *
			 * @var array<int,array{item_id:int,parent_id:string,prefix:string}>
			 */
			public array $find_calls = array();

			/** Captured synthetic folder creations.
			 *
			 * @var array<int,array{folder_name:string,parent_id:string}>
			 */
			public array $create_calls = array();

			/** Keep the inherited SDK client uninitialized. */
			public function __construct() {}

			/** Report the fake provider as authorized without SDK access.
			 *
			 * @return bool
			 */
			public function is_authorized() {
				return true;
			}

			/**
			 * Record a synthetic folder lookup without contacting Drive.
			 *
			 * @param mixed $item_id Item identifier.
			 * @param mixed $parent_folder_id Parent folder identifier.
			 * @param mixed $name_prefix Folder-name prefix.
			 * @return null
			 */
			public function find_item_subfolder_by_id( $item_id, $parent_folder_id, $name_prefix = '' ) {
				$this->find_calls[] = array(
					'item_id'   => (int) $item_id,
					'parent_id' => (string) $parent_folder_id,
					'prefix'    => (string) $name_prefix,
				);
				return null;
			}

			/**
			 * Record a synthetic folder creation without contacting Drive.
			 *
			 * @param mixed $folder_name Folder name.
			 * @param mixed $parent_id Parent folder identifier.
			 * @return string Synthetic folder identifier.
			 */
			public function create_folder( $folder_name, $parent_id ) {
				$this->create_calls[] = array(
					'folder_name' => (string) $folder_name,
					'parent_id'   => (string) $parent_id,
				);
				return 1 === count( $this->create_calls ) ? 'native-parent-folder' : 'native-child-folder';
			}
		};
		$drive_property->setValue( null, $fake_drive );
		$drive_replaced = true;
		$synthetic_root = 'native-sql-drive-root';
		$option_touched = true;
		if ( $option_existed ) {
			update_option( $option_name, $synthetic_root );
		} else {
			add_option( $option_name, $synthetic_root, '', 'no' );
		}
		editorial_rehearsal_assert( 'native-sql-drive-root' === get_option( $option_name ), 'Synthetic Drive root option could not be set.' );
		$folder_service      = new Free_Library_Media_Service( false );
		$expected_item_sql   = 'select item_author, is_recommendation from ' . strtolower( $items_table ) . ' where id = ' . $item_b;
		$expected_parent_sql = 'select i.title, i.item_author, t.slug as type_slug from ' . strtolower( $items_table )
			// LIB-R-395: the parent's folder type comes from its typed relation only.
			. ' i inner join ' . strtolower( $relationships ) . ' r on i.id = r.item_id inner join ' . strtolower( $terms_table )
			. " t on r.term_id = t.term_id and t.taxonomy = 'type' where i.id = " . $item_a . ' limit 1';
		$query_observer      = static function ( $query ) use ( &$mutation_observed, &$item_query_seen, &$parent_query_seen, $expected_item_sql, $expected_parent_sql ) {
			$sql = strtolower( preg_replace( '/\s+/', ' ', str_replace( '`', '', trim( (string) $query ) ) ) );
			if ( preg_match( '/\A(?:insert|update|delete|replace|create|alter|drop|truncate|rename|start|commit|rollback|savepoint|release|set)\b/i', $sql ) ) {
				$mutation_observed = true;
			}
			if ( $expected_item_sql === $sql ) {
				$item_query_seen = true;
			}
			if ( $expected_parent_sql === $sql ) {
				$parent_query_seen = true;
			}
			return $query;
		};
		add_filter( 'query', $query_observer, PHP_INT_MAX, 1 );
		$query_observing = true;
		$folder_result   = null;
		try {
			$folder_result = $folder_service->resolve_item_folder( $item_b, 'NativeChild', '', $item_a );
		} finally {
			remove_filter( 'query', $query_observer, PHP_INT_MAX );
			$query_observing = false;
		}

		editorial_rehearsal_assert(
			'native-child-folder' === $folder_result
			&& 2 === count( $fake_drive->find_calls )
			&& 2 === count( $fake_drive->create_calls )
			&& array(
				'item_id'   => $item_a,
				'parent_id' => $synthetic_root,
				'prefix'    => 'course_',
			) === $fake_drive->find_calls[0]
			&& array(
				'item_id'   => $item_b,
				'parent_id' => 'native-parent-folder',
				'prefix'    => '',
			) === $fake_drive->find_calls[1],
			'Fake Drive did not observe the expected parent and child folder lookups.'
		);
		$parent_folder_call = $fake_drive->create_calls[0];
		$child_folder_call  = $fake_drive->create_calls[1];
		editorial_rehearsal_assert(
			str_contains( strtolower( $parent_folder_call['folder_name'] ), 'fixtureparent' )
			&& str_contains( strtolower( $parent_folder_call['folder_name'] ), 'nativeparent' )
			&& $synthetic_root === $parent_folder_call['parent_id']
			&& str_contains( strtolower( $child_folder_call['folder_name'] ), 'fixturechild' )
			&& str_contains( strtolower( $child_folder_call['folder_name'] ), 'nativechild' )
			&& 'native-parent-folder' === $child_folder_call['parent_id'],
			'Folder creation did not use the real SQL projections and nested synthetic parent.'
		);
		editorial_rehearsal_assert(
			$item_query_seen
			&& $parent_query_seen
			&& ! $mutation_observed
			&& '' === (string) $database->last_error
			&& $GLOBALS['wpdb'] === $database
			&& false === Free_Library_Transaction_State::is_active( $database ),
			'Folder resolution did not execute both native SELECT families cleanly on the original idle connection.'
		);
		editorial_rehearsal_assert(
			0 === $http_attempts
			&& (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 ) === $mail_before,
			'Media SQL rehearsal attempted external HTTP or mail.'
		);

		return array(
			'caption_binding_both_endpoints_transferred'  => true,
			'caller_transaction_rolled_back_exactly'      => true,
			'attachment_tombstone_reused_and_rolled_back' => true,
			'folder_item_and_parent_selects_verified'     => true,
			'provider_io_blocked'                         => true,
		);
	} finally {
		if ( $query_observing && null !== $query_observer ) {
			remove_filter( 'query', $query_observer, PHP_INT_MAX );
		}
		try {
			if ( $option_touched ) {
				if ( $option_existed ) {
					update_option( $option_name, $option_before );
				} else {
					delete_option( $option_name );
				}
				$restored_value  = get_option( $option_name, $option_missing );
				$restored_exists = $restored_value !== $option_missing;
				if ( ! $restored_exists ) {
					$restored_value = null;
				}
				editorial_rehearsal_assert(
					$option_existed === $restored_exists
					&& ( ! $option_existed || $option_before === $restored_value ),
					'Drive folder option preimage was not restored exactly.'
				);
			}
		} finally {
			try {
				if ( $drive_replaced ) {
					$drive_property->setValue( null, $drive_before );
				}
			} finally {
				try {
					wp_set_current_user( $original_user );
				} finally {
					remove_filter( 'pre_http_request', $http_observer, PHP_INT_MAX );
				}
			}
		}
		editorial_rehearsal_assert(
			get_current_user_id() === $original_user
			&& $GLOBALS['wpdb'] === $database
			&& false === Free_Library_Transaction_State::is_active( $database )
			&& '' === (string) $database->last_error
			&& $drive_before === $drive_property->getValue()
			&& ( null === $query_observer || false === has_filter( 'query', $query_observer ) )
			&& false === has_filter( 'pre_http_request', $http_observer )
			&& 0 === $http_attempts
			&& (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 ) === $mail_before,
			'Media SQL rehearsal did not restore its actor, transaction, provider, option, or observers.'
		);
	}
}
