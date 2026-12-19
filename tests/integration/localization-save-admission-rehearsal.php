<?php
/**
 * Native refusal proof for Library localization writes on borrowed or unknown SQL.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

/**
 * Create a private native connection with finite observation and probe failure.
 *
 * @param string $localizations Exact physical localization table.
 * @return wpdb Real connection delegating all SQL except the armed guard probe.
 */
function editorial_rehearsal_localization_admission_database( string $localizations ): wpdb {
	$database                = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
		/**
		 * Exact localization table whose writes are observed.
		 *
		 * @var string
		 */
		public string $localizations = '';
		/**
		 * Whether the recognized admission savepoint should report unavailability.
		 *
		 * @var bool
		 */
		public bool $probe_unavailable = false;
		/**
		 * Number of recognized guard savepoint attempts.
		 *
		 * @var int
		 */
		public int $probe_attempts = 0;
		/**
		 * Number of localization write statements delegated to native SQL.
		 *
		 * @var int
		 */
		public int $localization_writes = 0;
		/**
		 * Number of options write statements delegated to native SQL.
		 *
		 * @var int
		 */
		public int $option_writes = 0;
		/**
		 * Observed native transaction controls after the fixture resets counters.
		 *
		 * @var array<int,string>
		 */
		public array $controls = array();

		/**
		 * Delegate native queries while observing only exact owned tables and probes.
		 *
		 * @param string $query SQL statement passed to wpdb.
		 * @return int|bool Native result or the finite unknown-probe failure.
		 */
		public function query( $query ) {
			$sql = is_string( $query ) ? $query : '';
			if ( 1 === preg_match( '/^SAVEPOINT free_library_command_guard_[a-f0-9]{32}$/', $sql ) ) {
				++$this->probe_attempts;
				if ( $this->probe_unavailable ) {
					$this->last_result = array();
					$this->last_error  = 'Synthetic localization admission probe failure.';
					return false;
				}
			}
			if ( 1 === preg_match( '/^(?:START TRANSACTION|COMMIT|ROLLBACK)(?:\s|$)/', strtoupper( trim( $sql ) ) ) ) {
				$this->controls[] = strtoupper( trim( $sql ) );
			}
			$options = isset( $this->options ) && is_string( $this->options ) ? $this->options : '';
			foreach ( array(
				'localization_writes' => $this->localizations,
				'option_writes'       => $options,
			) as $counter => $table ) {
				if ( '' !== $table && 1 === preg_match( '/^\s*(?:INSERT\s+INTO|REPLACE\s+INTO|UPDATE|DELETE\s+FROM)\s+`?' . preg_quote( $table, '/' ) . '`?(?=\s|\()/i', $sql ) ) {
					++$this->$counter;
				}
			}
			return parent::query( $query );
		}
	};
	$database->localizations = $localizations;
	return $database;
}

/**
 * Read one complete native row through a specified private or observer connection.
 *
 * @param wpdb   $database Actual connection to observe.
 * @param string $table Fixed fixture table.
 * @param int    $id Exact owned row ID.
 * @return array<string,mixed> Persisted or caller-pending row.
 */
function editorial_rehearsal_localization_admission_row( wpdb $database, string $table, int $id ): array {
	$query = $database->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id );
	editorial_rehearsal_assert( is_string( $query ), 'Localization admission row query could not be prepared.' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact native owned-row observations prove isolation across independent connections.
	$row = $database->get_row( $query, ARRAY_A );
	editorial_rehearsal_assert( is_array( $row ) && '' === (string) $database->last_error, 'Localization admission row observation failed.' );
	return $row;
}

/**
 * Snapshot the exact native cache option, including healthy absence.
 *
 * @param wpdb $database Independent observer connection.
 * @return array<int,array<string,mixed>> Exact option row set.
 */
function editorial_rehearsal_localization_admission_cache( wpdb $database ): array {
	$query = $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' );
	editorial_rehearsal_assert( is_string( $query ), 'Localization admission cache query could not be prepared.' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- An uncached native preimage permits a cold option without creating it.
	$rows = $database->get_results( $query, ARRAY_A );
	editorial_rehearsal_assert( is_array( $rows ) && count( $rows ) <= 1 && '' === (string) $database->last_error, 'Localization admission cache preimage failed.' );
	return $rows;
}

/**
 * Read native connection identity without accepting reconnect as preservation.
 *
 * @param wpdb $database Private native connection.
 * @return string Positive native connection identifier.
 */
function editorial_rehearsal_localization_admission_connection( wpdb $database ): string {
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh native connection identity detects release and reconnect.
	$id = $database->get_var( 'SELECT CONNECTION_ID()' );
	editorial_rehearsal_assert( '' === (string) $database->last_error && ( is_string( $id ) || is_int( $id ) ) && 1 === preg_match( '/^[1-9][0-9]*$/', (string) $id ), 'Localization admission connection identity is unavailable.' );
	return (string) $id;
}

/**
 * Prove all three actual service methods refuse borrowed and unknown transactions.
 *
 * @param array<string,int> $users Bootstrapped WordPress principals.
 * @return array<string,mixed> Finite admission measurements without fixture content.
 */
function editorial_rehearsal_localization_save_admission( array $users ): array {
	$original_database = $GLOBALS['wpdb'] ?? null;
	editorial_rehearsal_assert( $original_database instanceof wpdb, 'Localization admission requires the bootstrapped native connection.' );
	editorial_rehearsal_assert( isset( $users['admin'] ) && 0 < (int) $users['admin'], 'Localization admission requires its administrator.' );
	$original_user = get_current_user_id();
	$admin_id      = (int) $users['admin'];
	$items         = editorial_rehearsal_table( 'items' );
	$localizations = editorial_rehearsal_table( 'item_localizations' );
	$database      = null;
	$observer      = null;
	$owned_items   = array();
	$owned_locales = array();
	$case_results  = array();
	$http_attempts = 0;
	$deny_http     = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'localization_admission_http_disabled', 'External HTTP is outside localization admission proof.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX, 3 );

	try {
		wp_set_current_user( $admin_id );
		editorial_rehearsal_assert( current_user_can( 'manage_options' ), 'Localization admission principal is not an administrator.' );
		$service = new Free_Library_Localization_Service();
		editorial_rehearsal_assert( $service->schema_ready(), 'Localization admission schema is not ready.' );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $original_database ), 'Localization admission bootstrap connection is not idle.' );
		$database = editorial_rehearsal_localization_admission_database( $localizations );
		$database->set_prefix( $original_database->prefix );
		$observer = editorial_rehearsal_prepare_child_db();
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $database ) && false === Free_Library_Transaction_State::is_active( $observer ), 'Localization admission private connections are not idle.' );
		$connection_id = editorial_rehearsal_localization_admission_connection( $database );
		$cache_before  = editorial_rehearsal_localization_admission_cache( $observer );

		foreach ( array( 'save_localization', 'transition', 'unpublish' ) as $method ) {
			foreach ( array( 'foreign', 'unknown' ) as $mode ) {
				$label = $method . '_' . $mode;
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Seed only exact fixture-owned rows on the original idle connection before native admission observation.
				$GLOBALS['wpdb'] = $original_database;
				$target_slug     = 'localization-admission-target-' . bin2hex( random_bytes( 6 ) );
				$target_id       = editorial_rehearsal_item( $target_slug, $admin_id );
				$owned_items[]   = array(
					'id'   => $target_id,
					'slug' => $target_slug,
				);
				$sentinel_slug   = 'localization-admission-sentinel-' . bin2hex( random_bytes( 6 ) );
				$sentinel_id     = editorial_rehearsal_item( $sentinel_slug, $admin_id );
				$owned_items[]   = array(
					'id'   => $sentinel_id,
					'slug' => $sentinel_slug,
				);
				$locale_id       = editorial_rehearsal_seed_localization( $target_id );
				$owned_locales[] = array(
					'id'      => $locale_id,
					'item_id' => $target_id,
				);
				$target_before   = editorial_rehearsal_row( $items, $target_id );
				$source_hash     = $service->get_source_hash( $target_before );
				editorial_rehearsal_assert(
					1 === $original_database->update(
						$localizations,
						array(
							'published_title'       => 'Polish title',
							'published_description' => 'Polish description',
							'published_source_hash' => $source_hash,
							'published_revision'    => 1,
							'published_at'          => '2026-09-12 12:00:00',
						),
						array( 'id' => $locale_id )
					),
					'Localization admission public snapshot seed failed.'
				);
				$locale_before   = editorial_rehearsal_row( $localizations, $locale_id );
				$sentinel_before = editorial_rehearsal_row( $items, $sentinel_id );
				editorial_rehearsal_assert( 'draft' === $locale_before['workflow_status'] && 'library' === $locale_before['managed_by'] && 1 === (int) $locale_before['content_revision'], 'Localization admission seed does not reach the selected workflow admission.' );
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $database ), 'Localization admission case did not begin idle.' );
				editorial_rehearsal_assert( editorial_rehearsal_localization_admission_connection( $database ) === $connection_id, 'Localization admission case changed native connection.' );
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The actual service resolves wpdb globally; restore it before cleanup in finally.
				$GLOBALS['wpdb'] = $database;
				$pending_title   = 'Synthetic caller-pending title';
				if ( 'foreign' === $mode ) {
					editorial_rehearsal_assert( false !== $database->query( 'START TRANSACTION' ), 'Localization admission caller transaction could not start.' );
					editorial_rehearsal_assert( 1 === $database->update( $items, array( 'title' => $pending_title ), array( 'id' => $sentinel_id ) ), 'Localization admission caller sentinel could not be staged.' );
					editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $database ), 'Localization admission caller transaction is not active.' );
				}
				$suppression_before = $database->suppress_errors;
				editorial_rehearsal_assert( is_bool( $suppression_before ), 'Localization admission suppression state is unavailable.' );
				$database->controls            = array();
				$database->probe_attempts      = 0;
				$database->localization_writes = 0;
				$database->option_writes       = 0;
				$database->probe_unavailable   = 'unknown' === $mode;
				try {
					$result = match ( $method ) {
						'save_localization' => $service->save_localization(
							$target_id,
							'pl',
							array(
								'title'             => 'Synthetic changed localization',
								'description'       => 'Synthetic changed description',
								'source_hash'       => $source_hash,
								'expected_revision' => 1,
							)
						),
						'transition' => $service->transition( $target_id, 'pl', 'in_review', 1 ),
						'unpublish' => $service->unpublish( $target_id, 'pl', 1 ),
					};
				} finally {
					$database->probe_unavailable = false;
				}
				$observed = array(
					'admission_probes'     => $database->probe_attempts,
					'localization_writes'  => $database->localization_writes,
					'option_writes'        => $database->option_writes,
					'transaction_controls' => count( $database->controls ),
				);
				editorial_rehearsal_assert( is_wp_error( $result ) && 'localization_save_failed' === $result->get_error_code() && 500 === (int) ( $result->get_error_data()['status'] ?? 0 ), $label . ': service did not return its bounded admission refusal.' );
				editorial_rehearsal_assert( 1 === $observed['admission_probes'] && 0 === $observed['localization_writes'] && 0 === $observed['option_writes'] && 0 === $observed['transaction_controls'], $label . ': refusal performed effects or missed its one admission probe.' );
				editorial_rehearsal_assert( '' === $database->last_error && $suppression_before === $database->suppress_errors, $label . ': refusal retained a diagnostic or changed suppression.' );
				editorial_rehearsal_assert( ( 'foreign' === $mode ) === Free_Library_Transaction_State::is_active( $database ), $label . ': refusal changed caller transaction state.' );
				editorial_rehearsal_assert( editorial_rehearsal_localization_admission_connection( $database ) === $connection_id, $label . ': refusal released or changed its native connection.' );
				foreach ( array( $database, $observer ) as $connection ) {
					editorial_rehearsal_assert( editorial_rehearsal_localization_admission_row( $connection, $items, $target_id ) === $target_before && editorial_rehearsal_localization_admission_row( $connection, $localizations, $locale_id ) === $locale_before, $label . ': refusal changed the target or localization preimage.' );
				}
				$own_sentinel      = editorial_rehearsal_localization_admission_row( $database, $items, $sentinel_id );
				$expected_sentinel = $sentinel_before;
				if ( 'foreign' === $mode ) {
					$expected_sentinel['title'] = $pending_title;
				}
				editorial_rehearsal_assert( $own_sentinel === $expected_sentinel && editorial_rehearsal_localization_admission_row( $observer, $items, $sentinel_id ) === $sentinel_before, $label . ': refusal lost caller-pending data or isolation.' );
				editorial_rehearsal_assert( editorial_rehearsal_localization_admission_cache( $observer ) === $cache_before, $label . ': refusal changed the native public cache option.' );
				if ( 'foreign' === $mode ) {
					editorial_rehearsal_assert( false !== $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Localization admission fixture could not roll back its caller transaction.' );
				}
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $database ), $label . ': fixture-owned rollback did not leave SQL idle.' );
				editorial_rehearsal_assert( editorial_rehearsal_localization_admission_row( $observer, $items, $sentinel_id ) === $sentinel_before, $label . ': caller rollback did not preserve the sentinel preimage.' );
				$case_results[ $method ][ $mode ] = $observed;
			}
		}
		editorial_rehearsal_assert( 0 === $http_attempts, 'Localization admission attempted external HTTP.' );
		return array(
			'cases'              => $case_results,
			'http_attempts'      => $http_attempts,
			'owned_rows_removed' => true,
		);
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the bootstrapped connection before closing private SQL or deleting exact owned rows.
		$GLOBALS['wpdb'] = $original_database;
		if ( $database instanceof wpdb ) {
			$database->probe_unavailable = false;
			$database->close();
		}
		wp_set_current_user( $original_user );
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		$cleanup = $observer instanceof wpdb ? $observer : $original_database;
		try {
			foreach ( $owned_locales as $owned_locale ) {
				editorial_rehearsal_assert(
					1 === $cleanup->delete(
						$localizations,
						array(
							'id'            => $owned_locale['id'],
							'item_id'       => $owned_locale['item_id'],
							'language_code' => 'pl',
						)
					),
					'Localization admission exact localization cleanup failed.'
				);
				$query = $cleanup->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $localizations, $owned_locale['id'] );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent exact owned-ID absence proves cleanup after private locks are released.
				editorial_rehearsal_assert( '0' === (string) $cleanup->get_var( $query ) && '' === (string) $cleanup->last_error, 'Localization admission localization cleanup left a row.' );
			}
			foreach ( $owned_items as $owned_item ) {
				editorial_rehearsal_assert(
					1 === $cleanup->delete(
						$items,
						array(
							'id'   => $owned_item['id'],
							'slug' => $owned_item['slug'],
						)
					),
					'Localization admission exact item cleanup failed.'
				);
				$query = $cleanup->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $items, $owned_item['id'] );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent exact owned-ID absence proves cleanup without touching other items.
				editorial_rehearsal_assert( '0' === (string) $cleanup->get_var( $query ) && '' === (string) $cleanup->last_error, 'Localization admission item cleanup left a row.' );
			}
		} finally {
			if ( $observer instanceof wpdb ) {
				$observer->close();
			}
		}
	}
}
