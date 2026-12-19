<?php
/**
 * Native proof of public-cache acknowledgement and option event invalidation.
 *
 * @package FreeLibrary
 */

/**
 * Prove fixed public-cache completion under native competing cache generations.
 *
 * @return array Bounded native concurrency and acknowledgement evidence.
 */
function editorial_rehearsal_public_cache_concurrency(): array {
	$original_db             = $GLOBALS['wpdb'];
	$original_cache          = $GLOBALS['wp_object_cache'] ?? null;
	$prior_installing        = wp_installing();
	$option_name             = 'free_library_public_cache_version';
	$cache_group             = free_library_public_cache_group();
	$cache                   = new class() extends WP_Object_Cache {
		/**
		 * Current actor and peer connections for operation attribution.
		 *
		 * @var object|null
		 */
		public ?object $actor_connection = null;
		/**
		 * Current peer connection for operation attribution.
		 *
		 * @var object|null
		 */
		public ?object $peer_connection = null;
		/**
		 * One armed native cache read control.
		 *
		 * @var array<string,mixed>
		 */
		public array $read_control = array();
		/**
		 * One armed failing last_changed set for the actor.
		 *
		 * @var object|null
		 */
		public ?object $set_failure_owner = null;
		/**
		 * Whether the one-shot last_changed failure is armed.
		 *
		 * @var bool
		 */
		public bool $set_failure_armed = false;
		/**
		 * Fixed unknown observation returned by one negative control.
		 *
		 * @var string
		 */
		public string $unknown_value = 'synthetic-unknown-cache-observation';
		/**
		 * Actual cache state before the unknown observation was returned.
		 *
		 * @var array<string,mixed>
		 */
		public array $unknown_preexisting = array();
		/**
		 * Exact Fiber barrier order.
		 *
		 * @var string[]
		 */
		public array $barrier_order = array();
		/**
		 * Native cache set results for the fixed public key.
		 *
		 * @var array<int,array<string,mixed>>
		 */
		public array $last_changed_sets = array();
		/**
		 * Number of one-shot read barriers reached.
		 *
		 * @var int
		 */
		public int $read_barrier_hits = 0;
		/**
		 * Number of one-shot unknown observations returned.
		 *
		 * @var int
		 */
		public int $unknown_hits = 0;
		/**
		 * Number of one-shot failed cache sets reached.
		 *
		 * @var int
		 */
		public int $set_failure_hits = 0;
		/**
		 * Set the actor and peer whose cache operations are attributed.
		 *
		 * @param object|null $actor Actor connection.
		 * @param object|null $peer Peer connection.
		 * @return void
		 */
		public function set_connections( ?object $actor, ?object $peer ): void {
			$this->actor_connection = $actor;
			$this->peer_connection  = $peer;
		}
		/**
		 * Arm one cache read barrier or unknown-observation control.
		 *
		 * @param object $owner Connection allowed to trigger this control.
		 * @param string $mode One-shot barrier or unknown response.
		 * @param string $key Exact cache key.
		 * @param string $group Exact cache group.
		 * @param string $label Fixed evidence label.
		 * @return void
		 */
		public function arm_read( object $owner, string $mode, string $key, string $group, string $label ): void {
			$this->read_control = array(
				'owner' => $owner,
				'key'   => $key,
				'group' => $group,
				'mode'  => $mode,
				'label' => $label,
			);
		}
		/**
		 * Arm one actor-only failed last_changed set.
		 *
		 * @param object $owner Connection allowed to trigger the failure.
		 * @return void
		 */
		public function arm_set_failure( object $owner ): void {
			$this->set_failure_owner = $owner;
			$this->set_failure_armed = true;
		}
		/**
		 * Clear one-shot controls and per-case evidence.
		 *
		 * @return void
		 */
		public function reset_controls(): void {
			$this->read_control        = array();
			$this->set_failure_owner   = null;
			$this->set_failure_armed   = false;
			$this->barrier_order       = array();
			$this->last_changed_sets   = array();
			$this->unknown_preexisting = array();
			$this->read_barrier_hits   = 0;
			$this->unknown_hits        = 0;
			$this->set_failure_hits    = 0;
		}
		/**
		 * Record a Fiber barrier reached in the native query wrapper.
		 *
		 * @param string $label Fixed evidence label.
		 * @return void
		 */
		public function record_barrier( string $label ): void {
			$this->barrier_order[] = $label;
		}
		/**
		 * Read through the actual parent cache for a non-mutating fixture witness.
		 *
		 * @param string $key Cache key.
		 * @param string $group Cache group.
		 * @param bool   $found Whether the key exists.
		 * @return mixed Stored native cache value.
		 */
		public function stored_value( string $key, string $group, bool &$found ) {
			return parent::get( $key, $group, false, $found );
		}
		/**
		 * Return an exact one-shot observation or the real native cache value.
		 *
		 * @param string    $key Cache key.
		 * @param string    $group Cache group.
		 * @param bool      $force Whether to ignore local cache.
		 * @param bool|null $found Whether the key exists, passed by reference.
		 * @return mixed Native cache value or the selected one-shot observation.
		 * @throws RuntimeException When a selected barrier has no running Fiber.
		 */
		public function get( $key, $group = 'default', $force = false, &$found = null ) {
			$control = $this->read_control;
			if ( array( 'owner', 'key', 'group', 'mode', 'label' ) === array_keys( $control ) && $GLOBALS['wpdb'] === $control['owner'] && $key === $control['key'] && $group === $control['group'] ) {
				$this->read_control = array();
				if ( 'barrier' === $control['mode'] ) {
					++$this->read_barrier_hits;
					$this->record_barrier( $control['label'] );
					if ( ! ( Fiber::getCurrent() instanceof Fiber ) ) {
						throw new RuntimeException( 'Native cache barrier requires its selected Fiber.' );
					}
					Fiber::suspend( $control['label'] );
				} elseif ( 'unknown' === $control['mode'] ) {
					++$this->unknown_hits;
					$preexisting_found         = false;
					$preexisting_value         = parent::get( $key, $group, $force, $preexisting_found );
					$this->unknown_preexisting = array(
						'key'   => $key,
						'group' => $group,
						'value' => $preexisting_value,
						'found' => $preexisting_found,
					);
					$found                     = true;
					return $this->unknown_value;
				}
			}
			return parent::get( $key, $group, $force, $found );
		}
		/**
		 * Apply only the selected native cache-set failure; all other calls use parent.
		 *
		 * @param string $key Cache key.
		 * @param mixed  $data Cache value.
		 * @param string $group Cache group.
		 * @param int    $expire Expiry in seconds.
		 * @return mixed Native cache-set result.
		 * @throws RuntimeException When a selected barrier has no running Fiber.
		 */
		public function set( $key, $data, $group = 'default', $expire = 0 ) {
			$owner = $GLOBALS['wpdb'] === $this->actor_connection ? 'actor' : ( $GLOBALS['wpdb'] === $this->peer_connection ? 'peer' : 'external' );
			if ( $this->set_failure_armed && $GLOBALS['wpdb'] === $this->set_failure_owner && 'last_changed' === $key && 'free_library_public' === $group ) {
				$this->set_failure_armed = false;
				++$this->set_failure_hits;
				$this->record_barrier( 'actor:last_changed-set' );
				if ( ! ( Fiber::getCurrent() instanceof Fiber ) ) {
					throw new RuntimeException( 'Native cache-set barrier requires its selected Fiber.' );
				}
				Fiber::suspend( 'actor:last_changed-set' );
				$this->last_changed_sets[] = array(
					'owner'  => 'actor',
					'value'  => $data,
					'result' => false,
				);
				return false;
			}
			$result = parent::set( $key, $data, $group, $expire );
			if ( 'last_changed' === $key && 'free_library_public' === $group && in_array( $owner, array( 'actor', 'peer' ), true ) ) {
				$this->last_changed_sets[] = array(
					'owner'  => $owner,
					'value'  => $data,
					'result' => $result,
				);
			}
			return $result;
		}
	};
	$factory                 = static function ( string $owner ) use ( $original_db, $cache ): wpdb {
		$db = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
			/**
			 * Actor or peer label.
			 *
			 * @var string
			 */
			public string $owner = '';
			/**
			 * Selected one-shot proof or cache barrier.
			 *
			 * @var string
			 */
			public string $pause_point = '';
			/**
			 * Exact public-option proof SELECT count.
			 *
			 * @var int
			 */
			public int $option_reads = 0;
			/**
			 * Exact prepared proof SQL, installed after native connection setup.
			 *
			 * @var string
			 */
			public string $proof_query = '';
			/**
			 * Independently observed transaction commands.
			 *
			 * @var string[]
			 */
			public array $transaction_commands = array();
			/**
			 * Shared native cache proxy used only to arm the exact barrier.
			 *
			 * @var object|null
			 */
			public ?object $cache_proxy = null;
			/**
			 * Count only the exact prepared completion option proof; delegate every query.
			 *
			 * @param string $query Native SQL statement.
			 * @return int|bool Native wpdb result.
			 * @throws RuntimeException When a selected barrier has no running Fiber.
			 */
			public function query( $query ) {
				$sql = strtoupper( trim( (string) $query ) );
				if ( str_starts_with( $sql, 'START TRANSACTION' ) || str_starts_with( $sql, 'BEGIN' ) ) {
					$this->transaction_commands[] = 'START';
				} elseif ( str_starts_with( $sql, 'COMMIT' ) ) {
					$this->transaction_commands[] = 'COMMIT';
				} elseif ( str_starts_with( $sql, 'ROLLBACK' ) ) {
					$this->transaction_commands[] = 'ROLLBACK';
				}
				if ( '' !== $this->proof_query && $query === $this->proof_query ) {
					if ( 'after-bump' === $this->pause_point && 1 === $this->option_reads ) {
						$this->cache_proxy->record_barrier( $this->owner . ':after-bump' );
						if ( ! ( Fiber::getCurrent() instanceof Fiber ) ) {
							throw new RuntimeException( 'Native option barrier requires its selected Fiber.' );
						}
						Fiber::suspend( $this->owner . ':after-bump' );
					}
					$result = parent::query( $query );
					++$this->option_reads;
					if ( 2 === $this->option_reads && in_array( $this->pause_point, array( 'cached-option', 'object', 'unknown-cached-option', 'unknown-object' ), true ) ) {
						$is_option = in_array( $this->pause_point, array( 'cached-option', 'unknown-cached-option' ), true );
						$key       = $is_option ? 'free_library_public_cache_version' : 'last_changed';
						$group     = $is_option ? 'options' : 'free_library_public';
						$mode      = str_starts_with( $this->pause_point, 'unknown-' ) ? 'unknown' : 'barrier';
						$label     = $this->owner . ':' . ( $is_option ? 'cached-option' : 'object' );
						$this->cache_proxy->arm_read( $this, $mode, $key, $group, $label );
					}
					return $result;
				}
				return parent::query( $query );
			}
		};
		$db->set_prefix( $original_db->prefix );
		$db->proof_query = $db->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name=%s LIMIT 2', $db->options, 'free_library_public_cache_version' );
		$db->owner       = $owner;
		$db->cache_proxy = $cache;
		return $db;
	};
	$actor_db                = null;
	$peer_db                 = null;
	$update_hook             = null;
	$pre_update              = null;
	$cases                   = 0;
	$success_cases           = 0;
	$failure_cases           = 0;
	$unknown_cases           = 0;
	$ownership_cases         = 0;
	$success_matrix          = array();
	$failure_matrix          = array();
	$unknown_matrix          = array();
	$ownership_matrix        = array();
	$make_hook               = static function ( wpdb $actor, wpdb $peer, array &$writes ) use ( $option_name ): Closure {
		return static function ( $option, $old_value, $value ) use ( $actor, $peer, &$writes, $option_name ): void {
			global $wpdb;
			if ( $option_name !== $option ) {
				return;
			}
			$owner    = $wpdb === $actor ? 'actor' : ( $wpdb === $peer ? 'peer' : 'external' );
			$writes[] = array(
				'owner' => $owner,
				'old'   => $old_value,
				'value' => $value,
			);
		};
	};
	$make_fiber              = static function ( string $owner, array &$results, array &$completion_order ): Fiber {
		return new Fiber(
			static function () use ( $owner, &$results, &$completion_order ): void {
				$results[ $owner ]  = Free_Library_Public_Cache_Completion::complete();
				$completion_order[] = $owner;
			}
		);
	};
	$seed_native_state       = static function ( string $baseline ) use ( $original_db, $cache, $option_name, $cache_group ): void {
		editorial_rehearsal_assert( false === wp_installing(), 'Native public cache fixture must run outside WordPress installation mode.' );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Seed exact option/cache witnesses through the original disposable connection.
		$GLOBALS['wpdb'] = $original_db;
		$cache->delete( $option_name, 'options' );
		$cache->delete( 'last_changed', $cache_group );
		editorial_rehearsal_assert( true === update_option( $option_name, $baseline, false ), 'Native cache fixture could not seed its option baseline.' );
		editorial_rehearsal_assert( true === wp_cache_set( 'last_changed', $baseline, $cache_group ), 'Native cache fixture could not seed its object baseline.' );
	};
	$assert_option_matches   = static function ( string $baseline, ?string $expected_owner, array $writes, bool $cache_must_match = true ) use ( $original_db, $cache, $option_name, $cache_group ): string {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Native postcondition reads use the independent disposable observer.
		$GLOBALS['wpdb'] = $original_db;
		$rows            = $original_db->get_results( $original_db->prepare( 'SELECT option_name, option_value FROM %i WHERE option_name = %s', $original_db->options, $option_name ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $rows ) && 1 === count( $rows ) && $option_name === $rows[0]['option_name'] && is_string( $rows[0]['option_value'] ) && '' !== $rows[0]['option_value'] && $baseline !== $rows[0]['option_value'], 'Native public cache version did not change from the seeded baseline.' );
		$value = $rows[0]['option_value'];
		if ( null !== $expected_owner ) {
			$expected = array_values( array_filter( $writes, static fn( array $write ): bool => $expected_owner === $write['owner'] ) );
			editorial_rehearsal_assert( 1 === count( $expected ) && $value === $expected[0]['value'], 'Native public cache option did not retain the expected writer generation.' );
		}
		editorial_rehearsal_assert( get_option( $option_name, '' ) === $value, 'Native option getter disagreed with its exact stored option.' );
		if ( $cache_must_match ) {
			editorial_rehearsal_assert( wp_cache_get( 'last_changed', $cache_group ) === $value, 'Native option and fixed object-cache token diverged.' );
		}
		return $value;
	};
	$assert_idle_suppression = static function ( wpdb $actor, ?wpdb $peer, bool $actor_suppression, bool $peer_suppression ): void {
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $actor ), 'Public cache actor left SQL active or unknown.' );
		editorial_rehearsal_assert( array() === $actor->transaction_commands, 'Public cache actor opened or ended a transaction.' );
		editorial_rehearsal_assert( $actor_suppression === $actor->suppress_errors, 'Public cache actor did not restore its prior error-suppression state.' );
		if ( $peer instanceof wpdb ) {
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $peer ), 'Public cache peer left SQL active or unknown.' );
			editorial_rehearsal_assert( array() === $peer->transaction_commands, 'Public cache peer opened or ended a transaction.' );
			editorial_rehearsal_assert( $peer_suppression === $peer->suppress_errors, 'Public cache peer did not restore its prior error-suppression state.' );
		}
	};
	try {
		wp_installing( false );
		editorial_rehearsal_assert( false === wp_installing(), 'Native public cache concurrency fixture could not leave installation mode.' );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Install only the temporary native object-cache proxy; finally restores the exact prior instance.
		$GLOBALS['wp_object_cache'] = $cache;
		foreach ( array( 'after-bump', 'cached-option', 'object' ) as $point ) {
			foreach ( array( 'actor-first', 'peer-first' ) as $order ) {
				$actor_db = $factory( 'actor' );
				$peer_db  = $factory( 'peer' );
				$cache->set_connections( $actor_db, $peer_db );
				$cache->reset_controls();
				$actor_db->pause_point = $point;
				$peer_db->pause_point  = 'after-bump';
				$baseline              = 'synthetic-public-cache-baseline-' . bin2hex( random_bytes( 8 ) );
				$seed_native_state( $baseline );
				$cache->reset_controls();
				$actor_suppression = 'after-bump' === $point && 'actor-first' === $order;
				$actor_db->suppress_errors( $actor_suppression );
				$peer_db->suppress_errors( false );
				$writes           = array();
				$results          = array();
				$completion_order = array();
				$update_hook      = $make_hook( $actor_db, $peer_db, $writes );
				add_action( 'updated_option', $update_hook, 10, 3 );
				$actor_fiber = $make_fiber( 'actor', $results, $completion_order );
				$peer_fiber  = $make_fiber( 'peer', $results, $completion_order );
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Fibers share the global connection slot; select each owner immediately before start/resume.
				$GLOBALS['wpdb'] = $actor_db;
				$actor_fiber->start();
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Switch the process-global WordPress slot immediately before the peer Fiber starts.
				$GLOBALS['wpdb'] = $peer_db;
				$peer_fiber->start();
				$expected_barriers = array( 'actor:' . $point, 'peer:after-bump' );
				editorial_rehearsal_assert( $actor_fiber->isSuspended() && $peer_fiber->isSuspended() && $expected_barriers === $cache->barrier_order, 'Concurrent completion missed the exact actor/peer barriers in order.' );
				if ( 'actor-first' === $order ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Resume the actor with its owned native connection.
					$GLOBALS['wpdb'] = $actor_db;
					$actor_fiber->resume();
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Resume the peer with its owned native connection.
					$GLOBALS['wpdb'] = $peer_db;
					$peer_fiber->resume();
				} else {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Resume the peer with its owned native connection.
					$GLOBALS['wpdb'] = $peer_db;
					$peer_fiber->resume();
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Resume the actor with its owned native connection.
					$GLOBALS['wpdb'] = $actor_db;
					$actor_fiber->resume();
				}
				$expected_completion_order = 'actor-first' === $order ? array( 'actor', 'peer' ) : array( 'peer', 'actor' );
				editorial_rehearsal_assert( array_fill_keys( $expected_completion_order, true ) === $results && $expected_completion_order === $completion_order, 'Both competing cache completions did not return true in the selected order.' );
				$write_owners = array_column( $writes, 'owner' );
				sort( $write_owners );
				editorial_rehearsal_assert( 2 === count( $writes ) && array( 'actor', 'peer' ) === $write_owners, 'Native option hooks did not observe exactly two actor/peer writes.' );
				$write_values = array_column( $writes, 'value' );
				editorial_rehearsal_assert( 2 === count( array_unique( $write_values, SORT_STRING ) ), 'Competing bumps reused one option generation.' );
				$set_owners = array_column( $cache->last_changed_sets, 'owner' );
				sort( $set_owners );
				editorial_rehearsal_assert( 2 === count( $cache->last_changed_sets ) && array( 'actor', 'peer' ) === $set_owners && array_reduce( $cache->last_changed_sets, static fn( bool $ok, array $set ): bool => $ok && true === $set['result'], true ), 'Native cache proxy did not observe two successful last_changed writes.' );
				foreach ( $writes as $write ) {
					$set = array_values( array_filter( $cache->last_changed_sets, static fn( array $entry ): bool => $write['owner'] === $entry['owner'] ) );
					editorial_rehearsal_assert( 1 === count( $set ) && $write['value'] === $set[0]['value'], 'A native option write did not match its actual last_changed generation.' );
				}
				$this_value = $assert_option_matches( $baseline, null, $writes );
				editorial_rehearsal_assert( is_string( $this_value ) && '' !== $this_value && $this_value !== $baseline, 'Concurrent completion left the baseline version in native storage.' );
				editorial_rehearsal_assert( 2 <= $actor_db->option_reads && 4 >= $actor_db->option_reads && 2 <= $peer_db->option_reads && 4 >= $peer_db->option_reads, 'Concurrent completion exceeded its two-to-four native proof-read envelope.' );
				if ( in_array( $point, array( 'cached-option', 'object' ), true ) ) {
					editorial_rehearsal_assert( 2 < $actor_db->option_reads, 'Competing cached token did not exercise its extra native confirmation.' );
				}
				$assert_idle_suppression( $actor_db, $peer_db, $actor_suppression, false );
				++$cases;
				++$success_cases;
				$success_matrix[ $point ][ $order ] = true;
				remove_action( 'updated_option', $update_hook, 10 );
				$update_hook = null;
				$actor_db->close();
				$peer_db->close();
				$actor_db = null;
				$peer_db  = null;
				$cache->set_connections( null, null );
				$cache->reset_controls();
			}
		}
		foreach ( array( 'option-update', 'cache-set' ) as $failure ) {
			$actor_db = $factory( 'actor' );
			$peer_db  = $factory( 'peer' );
			$cache->set_connections( $actor_db, $peer_db );
			$cache->reset_controls();
			$actor_db->pause_point = '';
			$peer_db->pause_point  = '';
			$baseline              = 'synthetic-public-cache-failure-baseline-' . bin2hex( random_bytes( 8 ) );
			$seed_native_state( $baseline );
			$cache->reset_controls();
			$actor_db->suppress_errors( false );
			$peer_db->suppress_errors( false );
			$writes           = array();
			$results          = array();
			$completion_order = array();
			$update_hook      = $make_hook( $actor_db, $peer_db, $writes );
			add_action( 'updated_option', $update_hook, 10, 3 );
			$actor_fiber = $make_fiber( 'actor', $results, $completion_order );
			$filter_hits = 0;
			if ( 'option-update' === $failure ) {
				$captured_old = null;
				$pre_update   = static function ( $value, $old_value ) use ( &$captured_old, &$filter_hits, $actor_db, $cache ): mixed {
					if ( $GLOBALS['wpdb'] !== $actor_db ) {
						return $value;
					}
					++$filter_hits;
					$captured_old = $old_value;
					$cache->record_barrier( 'actor:pre-update-option' );
					if ( ! ( Fiber::getCurrent() instanceof Fiber ) ) {
						throw new RuntimeException( 'Native option-filter barrier requires its selected Fiber.' );
					}
					Fiber::suspend( 'actor:pre-update-option' );
					return $captured_old;
				};
				add_filter( 'pre_update_option_free_library_public_cache_version', $pre_update, 10, 2 );
			} else {
				$cache->arm_set_failure( $actor_db );
			}
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Start the selected actor under its owned native connection.
			$GLOBALS['wpdb'] = $actor_db;
			$actor_fiber->start();
			editorial_rehearsal_assert( $actor_fiber->isSuspended(), 'Failed-acknowledgement actor missed its exact one-shot barrier.' );
			if ( 'option-update' === $failure ) {
				editorial_rehearsal_assert( null !== $captured_old && 1 === $filter_hits && array( 'actor:pre-update-option' ) === $cache->barrier_order, 'Actor-only pre-update negative control did not fire once before its write.' );
			} else {
				editorial_rehearsal_assert( 1 === $cache->set_failure_hits && array( 'actor:last_changed-set' ) === $cache->barrier_order, 'Actor-only cache-set negative control did not fire once.' );
			}
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The peer completes while the actor is at its exact native failure barrier.
			$GLOBALS['wpdb']    = $peer_db;
			$peer_result        = Free_Library_Public_Cache_Completion::complete();
			$completion_order[] = 'peer';
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Resume the failed actor with its owned native connection.
			$GLOBALS['wpdb'] = $actor_db;
			$actor_fiber->resume();
			editorial_rehearsal_assert( true === $peer_result && array( 'actor' => false ) === $results && array( 'peer', 'actor' ) === $completion_order, 'Failed actor acknowledgement displaced the successful peer completion result.' );
			if ( 'option-update' === $failure ) {
				remove_filter( 'pre_update_option_free_library_public_cache_version', $pre_update, 10 );
				$pre_update = null;
				editorial_rehearsal_assert( 1 === $filter_hits, 'Actor-only pre-update control did not fire exactly once.' );
				editorial_rehearsal_assert( 1 === count( $writes ) && 'peer' === $writes[0]['owner'], 'Rejected actor option acknowledgement performed a fictitious native write.' );
			} else {
				editorial_rehearsal_assert( 1 === $cache->set_failure_hits && array( 'actor:last_changed-set' ) === $cache->barrier_order, 'Cache-set failure control fired more than once.' );
				editorial_rehearsal_assert( 2 === count( $writes ) && 1 === count( array_filter( $writes, static fn( array $write ): bool => 'actor' === $write['owner'] ) ) && 1 === count( array_filter( $writes, static fn( array $write ): bool => 'peer' === $write['owner'] ) ), 'Failed cache-set actor did not preserve its real option write and peer write.' );
			}
			$expected_option_owner = 'peer';
			$this_value            = $assert_option_matches( $baseline, $expected_option_owner, $writes, 'cache-set' === $failure );
			editorial_rehearsal_assert( is_string( $this_value ) && $baseline !== $this_value, 'Successful peer did not retain a changed native option generation.' );
			$assert_idle_suppression( $actor_db, $peer_db, false, false );
			++$cases;
			++$failure_cases;
			$failure_matrix[ $failure ] = true;
			remove_action( 'updated_option', $update_hook, 10 );
			$update_hook = null;
			$actor_db->close();
			$peer_db->close();
			$actor_db = null;
			$peer_db  = null;
			$cache->set_connections( null, null );
			$cache->reset_controls();
		}
		foreach ( array( 'unknown-cached-option', 'unknown-object' ) as $point ) {
			$actor_db = $factory( 'actor' );
			$cache->set_connections( $actor_db, null );
			$cache->reset_controls();
			$actor_db->pause_point = $point;
			$baseline              = 'synthetic-public-cache-unknown-baseline-' . bin2hex( random_bytes( 8 ) );
			$seed_native_state( $baseline );
			$cache->reset_controls();
			$actor_suppression = 'unknown-object' === $point;
			$actor_db->suppress_errors( $actor_suppression );
			$writes           = array();
			$results          = array();
			$completion_order = array();
			$update_hook      = static function ( $option, $old_value, $value ) use ( &$writes, $option_name, $actor_db ): void {
				global $wpdb;
				if ( $option_name === $option ) {
					$writes[] = array(
						'owner' => $wpdb === $actor_db ? 'actor' : 'external',
						'old'   => $old_value,
						'value' => $value,
					);
				}
			};
			add_action( 'updated_option', $update_hook, 10, 3 );
			$actor_fiber = $make_fiber( 'actor', $results, $completion_order );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Run the unknown-value control on its owned native connection.
			$GLOBALS['wpdb'] = $actor_db;
			$actor_fiber->start();
			editorial_rehearsal_assert( false === $results['actor'] && 1 === $cache->unknown_hits && 3 === $actor_db->option_reads && 1 === count( $writes ) && 'actor' === $writes[0]['owner'], 'Unknown cache observation was accepted or skipped native confirmation.' );
			$stored_found = false;
			$stored_key   = 'unknown-object' === $point ? 'last_changed' : $option_name;
			$stored_group = 'unknown-object' === $point ? $cache_group : 'options';
			$stored_value = $cache->stored_value( $stored_key, $stored_group, $stored_found );
			editorial_rehearsal_assert(
				array(
					'key'   => $stored_key,
					'group' => $stored_group,
					'value' => $stored_value,
					'found' => $stored_found,
				) === $cache->unknown_preexisting,
				'One-shot unknown value modified the actual native object cache.'
			);
			$this_value = $assert_option_matches( $baseline, 'actor', $writes );
			editorial_rehearsal_assert( is_string( $cache->unknown_value ) && '' !== $cache->unknown_value && $cache->unknown_value !== $this_value, 'Unknown cache observation was empty or matched the native token.' );
			editorial_rehearsal_assert( array() === $cache->barrier_order && array( 'actor' ) === $completion_order, 'Unknown-observation control crossed a Fiber barrier or skipped completion.' );
			$assert_idle_suppression( $actor_db, null, $actor_suppression, false );
			++$cases;
			++$unknown_cases;
			$unknown_matrix[ $point ] = true;
			remove_action( 'updated_option', $update_hook, 10 );
			$update_hook = null;
			$actor_db->close();
			$actor_db = null;
			$cache->set_connections( null, null );
			$cache->reset_controls();
		}
		foreach ( array( 'after-bump', 'object' ) as $point ) {
			foreach ( array( false, true ) as $actor_suppression ) {
				$actor_db = $factory( 'actor' );
				$peer_db  = $factory( 'peer' );
				$cache->set_connections( $actor_db, $peer_db );
				$cache->reset_controls();
				$actor_db->pause_point = $point;
				$baseline              = 'synthetic-public-cache-owner-baseline-' . bin2hex( random_bytes( 8 ) );
				$seed_native_state( $baseline );
				$cache->reset_controls();
				$actor_db->suppress_errors( $actor_suppression );
				$peer_db->suppress_errors( ! $actor_suppression );
				editorial_rehearsal_assert( false !== $peer_db->query( 'START TRANSACTION' ) && true === Free_Library_Transaction_State::is_active( $peer_db ), 'Replacement connection did not acquire its fixture-owned borrowed transaction.' );
				$results          = array();
				$completion_order = array();
				$actor_fiber      = $make_fiber( 'actor', $results, $completion_order );
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Begin the selected in-flight operation under its original native owner.
				$GLOBALS['wpdb'] = $actor_db;
				$actor_fiber->start();
				editorial_rehearsal_assert( $actor_fiber->isSuspended() && array( 'actor:' . $point ) === $cache->barrier_order, 'Ownership replacement missed its selected native operation barrier.' );
				$actor_queries   = $actor_db->num_queries;
				$peer_queries    = $peer_db->num_queries;
				$peer_commands   = $peer_db->transaction_commands;
				$cache_sets      = $cache->last_changed_sets;
				$cache_read_hits = $cache->read_barrier_hits;
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Deliberately replace the global slot before the in-flight actor callback returns.
				$GLOBALS['wpdb'] = $peer_db;
				$actor_fiber->resume();
				editorial_rehearsal_assert( $actor_fiber->isTerminated() && array( 'actor' => false ) === $results && array( 'actor' ) === $completion_order, 'Replaced native cache ownership was admitted as completed.' );
				editorial_rehearsal_assert( $actor_suppression === $actor_db->suppress_errors && ! $actor_suppression === $peer_db->suppress_errors, 'Cache ownership drift restored suppression on the wrong native driver.' );
				$inflight_queries = 'after-bump' === $point ? 1 : 0;
				editorial_rehearsal_assert( $actor_queries + $inflight_queries === $actor_db->num_queries && 2 === $actor_db->option_reads && array() === $actor_db->transaction_commands, 'Replaced cache completion performed another native read or transaction operation after its in-flight call returned.' );
				editorial_rehearsal_assert( $peer_queries === $peer_db->num_queries && $peer_commands === $peer_db->transaction_commands && 0 === $peer_db->option_reads, 'Cache completion probed or controlled the replacement connection.' );
				editorial_rehearsal_assert( $cache_sets === $cache->last_changed_sets && $cache_read_hits === $cache->read_barrier_hits && array() === $cache->read_control, 'Cache completion continued to a later cache effect after native ownership drift.' );
				editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $peer_db ), 'Cache completion ended the replacement connection transaction.' );
				editorial_rehearsal_assert( false !== $peer_db->query( 'ROLLBACK' ), 'Fixture could not release its replacement connection transaction.' );
				$assert_idle_suppression( $actor_db, null, $actor_suppression, false );
				++$cases;
				++$ownership_cases;
				$ownership_matrix[ $point ][ $actor_suppression ? 'suppressed' : 'visible' ] = true;
				$actor_db->close();
				$peer_db->close();
				$actor_db = null;
				$peer_db  = null;
				$cache->set_connections( null, null );
				$cache->reset_controls();
			}
		}
		foreach ( array( 'catalogue_visibility', 'access_visibility', 'items_per_page', 'page_id' ) as $setting ) {
			foreach (
				array(
					'add'    => 'added',
					'update' => 'updated',
					'delete' => 'deleted',
				) as $event => $obsolete_event
			) {
				$hook = $event . '_option_free_library_' . $setting;
				editorial_rehearsal_assert( 10 === has_action( $hook, 'free_library_invalidate_public_cache' ), 'A public setting lacks its actual WordPress post-write invalidation hook.' );
				$obsolete_hook = $obsolete_event . '_option_free_library_' . $setting;
				editorial_rehearsal_assert( false === has_action( $obsolete_hook, 'free_library_bump_public_cache_version' ) && false === has_action( $obsolete_hook, 'free_library_invalidate_public_cache' ), 'An obsolete public-option hook remains registered.' );
			}
		}
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exercise actual WordPress option events through the independent disposable connection.
		$GLOBALS['wpdb'] = $original_db;
		$watched_option  = 'free_library_items_per_page';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Preserve the exact disposable setting row for fixture-only inverse.
		$watched_preimage = $original_db->get_row( $original_db->prepare( 'SELECT * FROM %i WHERE option_name = %s', $original_db->options, $watched_option ), ARRAY_A );
		editorial_rehearsal_assert( '' === $original_db->last_error && ( null === $watched_preimage || is_array( $watched_preimage ) ), 'The watched option preimage could not be read.' );
		try {
			delete_option( $watched_option );
			foreach ( array( 'add', 'update', 'delete' ) as $event ) {
				$before_event = get_option( $option_name, '' );
				$event_result = match ( $event ) {
					'add' => add_option( $watched_option, 13, '', false ),
					'update' => update_option( $watched_option, 17, false ),
					'delete' => delete_option( $watched_option ),
				};
				editorial_rehearsal_assert( true === $event_result, 'The actual WordPress option event did not acknowledge its write.' );
				$assert_option_matches( $before_event, null, array() );
				++$cases;
			}
		} finally {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Restore only the exact owned disposable setting row without introducing another option event.
			editorial_rehearsal_assert( false !== $original_db->delete( $original_db->options, array( 'option_name' => $watched_option ) ), 'The option-event fixture could not clear its owned row.' );
			if ( is_array( $watched_preimage ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Exact inverse preserves the original option ID, raw value and autoload bytes.
				editorial_rehearsal_assert( 1 === $original_db->insert( $original_db->options, $watched_preimage ), 'The option-event fixture could not restore its exact preimage.' );
			}
			wp_cache_delete( $watched_option, 'options' );
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify the fixture-only exact inverse before returning to other native scopes.
			editorial_rehearsal_assert( $watched_preimage === $original_db->get_row( $original_db->prepare( 'SELECT * FROM %i WHERE option_name = %s', $original_db->options, $watched_option ), ARRAY_A ) && '' === $original_db->last_error, 'The option-event fixture did not preserve its native setting preimage.' );
			free_library_invalidate_public_cache();
		}
	} finally {
		if ( $pre_update instanceof Closure ) {
			remove_filter( 'pre_update_option_free_library_public_cache_version', $pre_update, 10 );
		}
		if ( $update_hook instanceof Closure ) {
			remove_action( 'updated_option', $update_hook, 10 );
		}
		if ( $actor_db instanceof wpdb ) {
			$actor_db->close();
		}
		if ( $peer_db instanceof wpdb ) {
			$peer_db->close();
		}
		$cache->reset_controls();
		$cache->set_connections( null, null );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original native connection after all Fiber and observer work.
		$GLOBALS['wpdb'] = $original_db;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore only the exact original object-cache instance.
		$GLOBALS['wp_object_cache'] = $original_cache;
		wp_installing( $prior_installing );
		wp_cache_delete( $option_name, 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'last_changed', $cache_group );
	}
	return array(
		'cases'                         => $cases,
		'successful_interleavings'      => $success_cases,
		'failed_acknowledgements'       => $failure_cases,
		'unknown_observations_rejected' => $unknown_cases,
		'replaced_owners_rejected'      => $ownership_cases,
		'success_matrix'                => $success_matrix,
		'failure_matrix'                => $failure_matrix,
		'unknown_matrix'                => $unknown_matrix,
		'ownership_matrix'              => $ownership_matrix,
		'actual_option_events'          => array( 'add', 'update', 'delete' ),
		'native_option_and_cache_proof' => true,
		'idle_sql_and_suppression'      => true,
	);
}
