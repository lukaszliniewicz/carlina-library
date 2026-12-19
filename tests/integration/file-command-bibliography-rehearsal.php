<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The runner mounts this fixture at its fixed test path.
/**
 * Disposable native-engine rehearsal for bibliography persistence.
 *
 * @package FreeLibrary
 */

// phpcs:disable WordPress.Files.FileName.InvalidClassFileName -- The existing runner mounts this fixture at its fixed test path.
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This fixture uses the existing procedural harness with one scoped wpdb proxy.

declare( strict_types=1 );

/**
 * Native persistence rehearsal for revision-checked bibliography saves.
 *
 * Included by the existing disposable file-command lifecycle after its real
 * WordPress and Library bootstrap. Results contain bounded facts and counts,
 * never SQL, database diagnostics, or provider locators.
 */
final class Filecmd_Bibliography_Save_WPDB extends wpdb {
	/**
	 * The selected finite fault.
	 *
	 * @var string
	 */
	public $bibliography_fault = '';
	/**
	 * The canonical items table.
	 *
	 * @var string
	 */
	public $bibliography_items_table = '';
	/**
	 * The canonical relations table.
	 *
	 * @var string
	 */
	public $bibliography_relations_table = '';
	/**
	 * The exact owned item ID.
	 *
	 * @var int
	 */
	public $bibliography_owned_item_id = 0;
	/**
	 * Whether the service call is being observed.
	 *
	 * @var bool
	 */
	public $bibliography_observing = false;
	/**
	 * The exact owned item lock reads during the call.
	 *
	 * @var int
	 */
	public $bibliography_owned_lock_reads = 0;
	/**
	 * Native relation insert affected rows.
	 *
	 * @var int
	 */
	public $bibliography_native_relation_inserts = 0;
	/**
	 * Native owned-edge insert ID.
	 *
	 * @var int
	 */
	public $bibliography_native_relation_insert_id = 0;
	/**
	 * Native owned item update affected rows.
	 *
	 * @var int
	 */
	public $bibliography_native_item_update = -1;
	/**
	 * Service DML statement count.
	 *
	 * @var int
	 */
	public $bibliography_service_dml = 0;
	/**
	 * Exact owned relation insert method attempts.
	 *
	 * @var int
	 */
	public $bibliography_owned_insert_attempts = 0;
	/**
	 * Exact owned item update method attempts.
	 *
	 * @var int
	 */
	public $bibliography_owned_update_attempts = 0;
	/**
	 * Exact service transaction-control attempts.
	 *
	 * @var array<string,int>
	 */
	public $bibliography_controls = array(
		'start'    => 0,
		'commit'   => 0,
		'rollback' => 0,
	);
	/**
	 * Whether native COMMIT succeeded.
	 *
	 * @var bool
	 */
	public $bibliography_native_commit = false;
	/**
	 * Failed bounded transaction-state probes.
	 *
	 * @var int
	 */
	public $bibliography_probe_failures = 0;
	/**
	 * Native failures observed for the exact cycle-walk read.
	 *
	 * @var int
	 */
	public $bibliography_cycle_read_failures = 0;

	/**
	 * Open an independent native connection for the exact fixture operation.
	 *
	 * @param string $fault Selected finite fault.
	 * @param string $items_table Canonical items table.
	 * @param string $relations_table Canonical relations table.
	 * @param int    $owned_item_id Exact item identity.
	 * @param string $prefix WordPress table prefix.
	 */
	public function __construct( $fault, $items_table, $relations_table, $owned_item_id, $prefix ) {
		parent::__construct( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$this->set_prefix( $prefix );
		$this->bibliography_fault           = (string) $fault;
		$this->bibliography_items_table     = (string) $items_table;
		$this->bibliography_relations_table = (string) $relations_table;
		$this->bibliography_owned_item_id   = (int) $owned_item_id;
	}

	/** Reset counters immediately before the service call. */
	public function bibliography_begin_observation(): void {
		$this->bibliography_observing                 = true;
		$this->bibliography_owned_lock_reads          = 0;
		$this->bibliography_native_relation_inserts   = 0;
		$this->bibliography_native_relation_insert_id = 0;
		$this->bibliography_native_item_update        = -1;
		$this->bibliography_service_dml               = 0;
		$this->bibliography_owned_insert_attempts     = 0;
		$this->bibliography_owned_update_attempts     = 0;
		$this->bibliography_controls                  = array(
			'start'    => 0,
			'commit'   => 0,
			'rollback' => 0,
		);
		$this->bibliography_native_commit             = false;
		$this->bibliography_probe_failures            = 0;
		$this->bibliography_cycle_read_failures       = 0;
	}

	/** Stop counting service activity before independent verification. */
	public function bibliography_end_observation(): void {
		$this->bibliography_observing = false;
	}

	/**
	 * Execute native relation inserts with two exact owned-edge injections.
	 *
	 * @param string $table Table name.
	 * @param array  $data Insert data.
	 * @param array  $format Optional formats.
	 * @return int|false
	 */
	public function insert( $table, $data, $format = null ) {
		$owned_edge = $this->bibliography_observing
			&& $this->bibliography_relations_table === $table
			&& is_array( $data )
			&& isset( $data['parent_item_id'] )
			&& $this->bibliography_owned_item_id === (int) $data['parent_item_id'];

		if ( $owned_edge ) {
			++$this->bibliography_owned_insert_attempts;
			if ( 'drop_insert_ack' === $this->bibliography_fault ) {
				$this->last_error    = '';
				$this->insert_id     = (int) $this->get_var(
					$this->prepare(
						'SELECT COALESCE(MAX(id), 0) + 1 FROM %i',
						$table
					)
				);
				$this->rows_affected = 1;
				return 1;
			}
			if ( 'wrong_edge_metadata' === $this->bibliography_fault && array_key_exists( 'relation_metadata', $data ) ) {
				$data['relation_metadata'] = wp_json_encode( array( 'scope_note' => 'fixture mismatch' ) );
			}
		}

		$inserted = parent::insert( $table, $data, $format );
		if ( $owned_edge && is_int( $inserted ) && 0 < $inserted ) {
			$this->bibliography_native_relation_insert_id = (int) $this->insert_id;
			$this->bibliography_native_relation_inserts  += $inserted;
		}
		return $inserted;
	}

	/**
	 * Execute native updates and inject exact owned-item acknowledgement faults.
	 *
	 * @param string $table Table name.
	 * @param array  $data Update data.
	 * @param array  $where Where conditions.
	 * @param array  $format Optional update formats.
	 * @param array  $where_format Optional where formats.
	 * @return int|false
	 */
	public function update( $table, $data, $where, $format = null, $where_format = null ) {
		$owned_item = $this->bibliography_observing
			&& $this->bibliography_items_table === $table
			&& is_array( $where )
			&& isset( $where['id'] )
			&& $this->bibliography_owned_item_id === (int) $where['id'];

		if ( $owned_item ) {
			++$this->bibliography_owned_update_attempts;
			if ( 'drop_update_ack' === $this->bibliography_fault ) {
				$this->last_error    = '';
				$this->rows_affected = 0;
				return 0;
			}
			if ( 'partial_item_update' === $this->bibliography_fault ) {
				$data   = array( 'content_revision' => $data['content_revision'] );
				$format = array( '%d' );
			} elseif ( 'unrelated_item_column' === $this->bibliography_fault ) {
				$data['title'] = 'Fixture unrelated update';
				if ( is_array( $format ) ) {
					$format[] = '%s';
				} else {
					$format = array( '%s' );
				}
			}
		}

		$updated = parent::update( $table, $data, $where, $format, $where_format );
		if ( $owned_item && is_int( $updated ) ) {
			$this->bibliography_native_item_update = $updated;
			if ( 'update_zero_after_native_write' === $this->bibliography_fault && 0 < $updated ) {
				return 0;
			}
		}
		return $updated;
	}

	/**
	 * Inject a readback failure only after the exact locked owned row was read.
	 *
	 * @param string|null $query SQL query.
	 * @param string      $output Output format.
	 * @param int         $y Row offset.
	 * @return mixed
	 */
	public function get_row( $query = null, $output = OBJECT, $y = 0 ) {
		if ( $this->bibliography_observing && $this->bibliography_is_owned_lock_read( $query ) ) {
			++$this->bibliography_owned_lock_reads;
			if ( 'readback_failure' === $this->bibliography_fault && 2 === $this->bibliography_owned_lock_reads ) {
				$this->last_error = 'Fixture owned-item readback unavailable.';
				return null;
			}
		}
		return parent::get_row( $query, $output, $y );
	}

	/**
	 * Count real DML and intercept the bounded transaction-control boundaries.
	 *
	 * @param string $query SQL statement.
	 * @return int|bool Native result or fixture-only lost result.
	 */
	public function query( $query ) {
		$sql = strtoupper( trim( (string) $query ) );
		if ( $this->bibliography_observing ) {
			$cycle_read_pattern = '/\ASELECT\s+CHILD_ITEM_ID\s+FROM\s+'
				. preg_quote( strtoupper( $this->bibliography_relations_table ), '/' )
				. '\s+WHERE\s+PARENT_ITEM_ID\s+IN\s*\(/';
			if ( 'cycle_native_read_failure' === $this->bibliography_fault && preg_match( $cycle_read_pattern, $sql ) ) {
				$native_result = parent::query(
					$this->prepare(
						'SELECT %i FROM %i LIMIT 1',
						'filecmd_missing_cycle_probe_column',
						$this->bibliography_relations_table
					)
				);
				if ( false === $native_result && '' !== $this->last_error ) {
					++$this->bibliography_cycle_read_failures;
				}
				return $native_result;
			}
			if ( 'START TRANSACTION' === $sql ) {
				++$this->bibliography_controls['start'];
			} elseif ( 'COMMIT AND NO CHAIN NO RELEASE' === $sql ) {
				++$this->bibliography_controls['commit'];
				if ( 'commit_before_native_failure' === $this->bibliography_fault ) {
					$this->last_error = 'Fixture COMMIT was rejected before native execution.';
					return false;
				}
			} elseif ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $sql ) {
				++$this->bibliography_controls['rollback'];
			}
			if ( preg_match( '/\A(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\b/', $sql ) ) {
				++$this->bibliography_service_dml;
			}
			if ( 'unknown_transaction_probe' === $this->bibliography_fault && preg_match( '/\ASAVEPOINT FREE_LIBRARY_COMMAND_GUARD_[A-F0-9]{32}\z/', $sql ) ) {
				++$this->bibliography_probe_failures;
				$this->last_error = 'Fixture transaction-state probe unavailable.';
				return false;
			}
		}

		$result = parent::query( $query );
		if ( $this->bibliography_observing && 'COMMIT AND NO CHAIN NO RELEASE' === $sql && is_int( $result ) && 0 <= $result && '' === $this->last_error ) {
			$this->bibliography_native_commit = true;
		}
		return $result;
	}

	/**
	 * Match only the canonical full-row lock for this exact item.
	 *
	 * @param string|null $query SQL query.
	 * @return bool
	 */
	private function bibliography_is_owned_lock_read( $query ): bool {
		if ( ! is_string( $query ) ) {
			return false;
		}
		$pattern = '/\bFROM\s+' . preg_quote( $this->bibliography_items_table, '/' )
			. '\s+WHERE\s+id\s*=\s*' . $this->bibliography_owned_item_id . '\s+FOR UPDATE\b/i';
		return 1 === preg_match( $pattern, $query );
	}
}

/**
 * Return fixed synthetic provenance.
 *
 * @return array
 */
function filecmd_bibliography_fixture_provenance(): array {
	return array(
		'prepared_by'   => 'Editor "A" / Ω',
		'supplied_by'   => 'Archive / "B"',
		'authorisation' => array(
			'basis'    => 'permission / "letter"',
			'issuer'   => 'IARF Ω',
			'evidence' => 'ref-7 / "folio"',
		),
		'review_scope'  => 'full / "quoted"',
	);
}

/**
 * Fixed synthetic typed relation used by replacement cases.
 *
 * @param int $source_id Readable source item identity.
 * @return array
 */
function filecmd_bibliography_fixture_relation( int $source_id ): array {
	return array(
		'relation_type'     => 'translation_of',
		'source_item_id'    => $source_id,
		'source_version_id' => 0,
		'source_citation'   => '',
		'source_scope'      => 'partial',
		'scope_note'        => 'Ch. 1 / "opening" — 漢字',
		'toc_citation'      => 'p. 2 / "Fig." — 東京',
	);
}

/**
 * Seed one owned item, one readable source, and NULL metadata/order edges.
 *
 * @param array  $users Fixture users.
 * @param string $label Unique case label.
 * @return array
 */
function filecmd_bibliography_fixture_context( array $users, string $label ): array {
	global $wpdb;
	$items_table     = filecmd_table( 'items' );
	$relations_table = filecmd_table( 'item_relations' );
	$suffix          = bin2hex( random_bytes( 4 ) );
	$item_id         = filecmd_item( 'filecmd-bibliography-' . $label . '-' . $suffix, $users['owner'] );
	$source_id       = filecmd_item( 'filecmd-bibliography-source-' . $label . '-' . $suffix, $users['generic'], 'publish', 'public' );
	$opaque_extra    = wp_json_encode(
		array(
			'fixture_opaque' => array(
				'slash'   => 'a/b',
				'quote'   => '"keep"',
				'unicode' => 'Ω',
			),
		)
	);
	filecmd_assert( is_string( $opaque_extra ), 'Bibliography fixture opaque metadata could not be encoded.' );
	filecmd_assert(
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed exact synthetic metadata in the disposable database.
		1 === $wpdb->update( $items_table, array( 'extra_data' => $opaque_extra ), array( 'id' => $item_id ), array( '%s' ), array( '%d' ) ),
		'Bibliography fixture opaque metadata could not be seeded.'
	);

	foreach ( array( 'translation_of', 'reference' ) as $relation_type ) {
		filecmd_assert(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed exact synthetic relations in the disposable database.
			1 === $wpdb->insert(
				$relations_table,
				array(
					'parent_item_id'    => $item_id,
					'child_item_id'     => $source_id,
					'relation_type'     => $relation_type,
					'relation_metadata' => null,
					'menu_order'        => null,
				),
				array( '%d', '%d', '%s', '%s', '%d' )
			),
			'Bibliography fixture relation seed failed.'
		);
	}
	return array(
		'items_table'     => $items_table,
		'relations_table' => $relations_table,
		'item_id'         => $item_id,
		'source_id'       => $source_id,
	);
}

/**
 * Read all relation columns for the exact parent item.
 *
 * @param string $relations_table Canonical relation table.
 * @param int    $item_id Owned item ID.
 * @return array
 */
function filecmd_bibliography_fixture_rows( string $relations_table, int $item_id ): array {
	global $wpdb;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the full owned relation preimage from the disposable database.
	$rows = $wpdb->get_results(
		$wpdb->prepare(
			'SELECT * FROM %i WHERE parent_item_id = %d ORDER BY id ASC',
			$relations_table,
			$item_id
		),
		ARRAY_A
	);
	filecmd_assert( is_array( $rows ) && '' === (string) $wpdb->last_error, 'Bibliography fixture relation read failed.' );
	return $rows;
}

/**
 * Capture full owned/source rows and the complete owned relation set.
 *
 * @param array $context Fixture context.
 * @return array
 */
function filecmd_bibliography_fixture_snapshot( array $context ): array {
	return array(
		'item'      => filecmd_row( $context['items_table'], $context['item_id'] ),
		'source'    => filecmd_row( $context['items_table'], $context['source_id'] ),
		'relations' => filecmd_bibliography_fixture_rows( $context['relations_table'], $context['item_id'] ),
	);
}

/**
 * Build the full expected item row for the selected bibliography update.
 *
 * @param array      $before Full preimage.
 * @param array|null $provenance Expected provenance.
 * @param array|null $languages Expected language codes.
 * @return array
 */
function filecmd_bibliography_expected_item( array $before, ?array $provenance, ?array $languages ): array {
	$expected                     = $before['item'];
	$expected['content_revision'] = (string) ( (int) $expected['content_revision'] + 1 );
	if ( null !== $provenance || null !== $languages ) {
		$extra = json_decode( (string) $expected['extra_data'], true );
		filecmd_assert( is_array( $extra ), 'Bibliography fixture preimage metadata is malformed.' );
		if ( null !== $provenance ) {
			$extra['bibliography_provenance'] = $provenance;
		}
		if ( null !== $languages ) {
			$extra['bibliography_language_codes'] = $languages;
		}
		$encoded = wp_json_encode( $extra );
		filecmd_assert( is_string( $encoded ), 'Bibliography fixture expected metadata could not be encoded.' );
		$expected['extra_data'] = $encoded;
	}
	return $expected;
}

/**
 * Reject database diagnostics from returned service values.
 *
 * @param mixed $value Service result.
 * @return bool
 */
function filecmd_bibliography_has_private_diagnostics( $value ): bool {
	if ( is_wp_error( $value ) ) {
		$value = array(
			'code'     => $value->get_error_code(),
			'messages' => $value->get_error_messages(),
			'data'     => $value->get_error_data(),
		);
	}
	if ( is_object( $value ) ) {
		$value = (array) $value;
	}
	if ( is_string( $value ) ) {
		$private_values = array(
			'Fixture owned-item readback unavailable.',
			'Fixture COMMIT was rejected before native execution.',
			'Fixture transaction-state probe unavailable.',
		);
		foreach ( array( 'DB_USER', 'DB_PASSWORD', 'DB_NAME', 'DB_HOST' ) as $credential_name ) {
			if ( defined( $credential_name ) ) {
				$credential = (string) constant( $credential_name );
				if ( '' !== $credential ) {
					$private_values[] = $credential;
				}
			}
		}
		foreach ( $private_values as $private_value ) {
			if ( false !== strpos( $value, $private_value ) ) {
				return true;
			}
		}
		return false;
	}
	if ( ! is_array( $value ) ) {
		return false;
	}
	$private_keys = array( 'sql', 'query', 'last_error', 'diagnostic', 'credentials', 'provider_locator' );
	foreach ( $value as $key => $nested ) {
		if ( is_string( $key ) && in_array( strtolower( $key ), $private_keys, true ) ) {
			return true;
		}
		if ( filecmd_bibliography_has_private_diagnostics( $nested ) ) {
			return true;
		}
	}
	return false;
}

/**
 * Swap the independent connection for one actual service call, then restore it.
 *
 * @param array                          $context Fixture context.
 * @param array                          $input Bibliography request.
 * @param Filecmd_Bibliography_Save_WPDB $observer Independent native connection.
 * @param int                            $actor_id Explicit actor.
 * @return array
 */
function filecmd_bibliography_invoke( array $context, array $input, Filecmd_Bibliography_Save_WPDB $observer, int $actor_id ): array {
	global $wpdb;
	$original_db            = $wpdb;
	$previous_user          = get_current_user_id();
	$http_attempts          = 0;
	$http_filter            = static function ( $preempt, $args, $url ) use ( &$http_attempts ) {
		unset( $args, $url );
		++$http_attempts;
		return new WP_Error( 'filecmd_bibliography_http_blocked', 'External HTTP is unavailable in this fixture.' );
	};
	$mail_before            = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$drive                  = $GLOBALS['filecmd_drive'] ?? null;
	$drive_downloads_before = is_object( $drive ) && isset( $drive->downloads ) ? (int) $drive->downloads : 0;
	$drive_details_before   = is_object( $drive ) && isset( $drive->details_calls ) ? (int) $drive->details_calls : 0;
	$result                 = null;
	add_filter( 'pre_http_request', $http_filter, PHP_INT_MAX, 3 );
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Swap the database only while the service call uses the isolated observer.
	$wpdb = $observer;
	wp_set_current_user( $actor_id );
	$observer->bibliography_begin_observation();
	try {
		Free_Library_Bibliography_Service::reset_metadata_column_cache();
		$result = Free_Library_Bibliography_Service::save_bibliography( $context['item_id'], $input, $actor_id );
	} finally {
		$observer->bibliography_end_observation();
		remove_filter( 'pre_http_request', $http_filter, PHP_INT_MAX );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore WordPress to its original database connection.
		$wpdb = $original_db;
		wp_set_current_user( $previous_user );
	}
	$drive_downloads_after = is_object( $drive ) && isset( $drive->downloads ) ? (int) $drive->downloads : 0;
	$drive_details_after   = is_object( $drive ) && isset( $drive->details_calls ) ? (int) $drive->details_calls : 0;
	filecmd_assert( ! filecmd_bibliography_has_private_diagnostics( $result ), 'Bibliography result exposed private diagnostics.' );
	return array(
		'result'  => $result,
		'effects' => array(
			'wp_http'         => $http_attempts,
			'wp_mail'         => (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) - $mail_before,
			'drive_downloads' => $drive_downloads_after - $drive_downloads_before,
			'drive_details'   => $drive_details_after - $drive_details_before,
		),
	);
}

/**
 * Run one case and capture independent persisted postimages.
 *
 * @param array      $users Fixture users.
 * @param string     $label Unique case label.
 * @param array|null $input Bibliography input, or null for the fixed replacement.
 * @param string     $fault Selected bounded fault.
 * @return array
 */
function filecmd_bibliography_run_attempt( array $users, string $label, ?array $input = null, string $fault = '' ): array {
	global $wpdb;
	$context = filecmd_bibliography_fixture_context( $users, $label );
	if ( null === $input ) {
		$input = array(
			'expected_revision' => 1,
			'relations'         => array( filecmd_bibliography_fixture_relation( $context['source_id'] ) ),
			'provenance'        => filecmd_bibliography_fixture_provenance(),
			'language_codes'    => array( 'de', 'pl' ),
		);
	}
	$before     = filecmd_bibliography_fixture_snapshot( $context );
	$observer   = new Filecmd_Bibliography_Save_WPDB(
		$fault,
		$context['items_table'],
		$context['relations_table'],
		$context['item_id'],
		$wpdb->prefix
	);
	$invocation = filecmd_bibliography_invoke( $context, $input, $observer, $users['owner'] );
	if ( 'unknown_transaction_probe' === $fault ) {
		$observer->bibliography_fault = '';
	}
	$transaction_active = Free_Library_Transaction_State::is_active( $observer );
	$after              = filecmd_bibliography_fixture_snapshot( $context );
	return array(
		'context'            => $context,
		'before'             => $before,
		'after'              => $after,
		'result'             => $invocation['result'],
		'effects'            => $invocation['effects'],
		'observer'           => $observer,
		'transaction_active' => $transaction_active,
	);
}
/**
 * Assert no selected external effect occurred during the service call.
 *
 * @param array $attempt Attempt evidence.
 */
function filecmd_bibliography_assert_no_selected_effects( array $attempt ): void {
	filecmd_assert(
		array(
			'wp_http'         => 0,
			'wp_mail'         => 0,
			'drive_downloads' => 0,
			'drive_details'   => 0,
		) === $attempt['effects'],
		'Bibliography save triggered a selected external effect.'
	);
}

/**
 * Assert rollback restored every committed row in a fault case.
 *
 * @param array $attempt Attempt evidence.
 */
function filecmd_bibliography_assert_rollback( array $attempt ): void {
	filecmd_assert( is_wp_error( $attempt['result'] ), 'Bibliography fault unexpectedly succeeded.' );
	filecmd_assert( 500 === filecmd_error( $attempt['result'] )['status'], 'Bibliography fault did not return the existing server-error family.' );
	filecmd_assert( $attempt['before'] === $attempt['after'], 'Bibliography fault changed a committed item, source, or relation row.' );
	filecmd_assert( false === $attempt['transaction_active'], 'Bibliography fault left its transaction active.' );
	filecmd_assert(
		array(
			'start'    => 1,
			'commit'   => 0,
			'rollback' => 1,
		) === $attempt['observer']->bibliography_controls
			|| array(
				'start'    => 1,
				'commit'   => 1,
				'rollback' => 1,
			) === $attempt['observer']->bibliography_controls,
		'Bibliography fault did not finish with an owned rollback.'
	);
	filecmd_bibliography_assert_no_selected_effects( $attempt );
	$attempt['observer']->close();
}

/**
 * Assert the complete expected owned-item postimage after success.
 *
 * @param array      $attempt Attempt evidence.
 * @param array|null $provenance Expected provenance.
 * @param array|null $languages Expected language codes.
 */
function filecmd_bibliography_assert_item_success( array $attempt, ?array $provenance, ?array $languages ): void {
	filecmd_assert( ! is_wp_error( $attempt['result'] ), 'Bibliography success case returned an error.' );
	filecmd_assert(
		filecmd_bibliography_expected_item( $attempt['before'], $provenance, $languages ) === $attempt['after']['item'],
		'Bibliography success changed an unexpected owned-item column.'
	);
	filecmd_assert( $attempt['before']['source'] === $attempt['after']['source'], 'Bibliography save changed its source item.' );
	filecmd_assert( false === $attempt['transaction_active'], 'Bibliography success left its transaction active.' );
	filecmd_assert(
		array(
			'start'    => 1,
			'commit'   => 1,
			'rollback' => 0,
		) === $attempt['observer']->bibliography_controls,
		'Bibliography success did not use one owned transaction.'
	);
	filecmd_bibliography_assert_no_selected_effects( $attempt );
}

/**
 * Count typed and non-typed rows without exposing database identities.
 *
 * @param array $rows Full relation rows.
 * @return array
 */
function filecmd_bibliography_relation_counts( array $rows ): array {
	$typed     = 0;
	$reference = 0;
	foreach ( $rows as $row ) {
		if ( in_array( $row['relation_type'], Free_Library_Bibliography_Service::relation_types(), true ) ) {
			++$typed;
		} elseif ( 'reference' === $row['relation_type'] ) {
			++$reference;
		}
	}
	return array(
		'typed'     => $typed,
		'reference' => $reference,
	);
}

/**
 * Assert the exact six-column replacement edge and complete owned relation set.
 *
 * @param array  $attempt Attempt evidence.
 * @param string $metadata Expected persisted edge metadata bytes.
 */
function filecmd_bibliography_assert_replacement_relations( array $attempt, string $metadata ): void {
	$expected_edge = array(
		'id'                => (string) $attempt['observer']->bibliography_native_relation_insert_id,
		'parent_item_id'    => (string) $attempt['context']['item_id'],
		'child_item_id'     => (string) $attempt['context']['source_id'],
		'relation_type'     => 'translation_of',
		'relation_metadata' => $metadata,
		'menu_order'        => '0',
	);
	$references    = array_values(
		array_filter(
			$attempt['before']['relations'],
			static function ( array $row ): bool {
				return 'reference' === $row['relation_type'];
			}
		)
	);
	$expected_rows = array_merge( $references, array( $expected_edge ) );
	usort(
		$expected_rows,
		static function ( array $left, array $right ): int {
			return (int) $left['id'] <=> (int) $right['id'];
		}
	);
	filecmd_assert(
		0 < $attempt['observer']->bibliography_native_relation_insert_id
			&& 1 === $attempt['observer']->bibliography_native_relation_inserts
			&& $expected_rows === $attempt['after']['relations'],
		'Bibliography replacement did not persist the exact edge and complete relation postimage.'
	);
}

/**
 * Rehearse exact bibliography persistence and transaction ownership on InnoDB.
 *
 * @param array $users Fixture users.
 * @return array Bounded case facts and persisted native row counts.
 */
function filecmd_bibliography_save_cases( array $users ): array {
	$provenance = filecmd_bibliography_fixture_provenance();
	$languages  = array( 'de', 'pl' );
	$facts      = array();
	$row_counts = array();
	$effects    = array(
		'wp_http'         => 0,
		'wp_mail'         => 0,
		'drive_downloads' => 0,
		'drive_details'   => 0,
	);

	$collect_effects = static function ( array $attempt ) use ( &$effects ): void {
		foreach ( array_keys( $effects ) as $key ) {
			$effects[ $key ] += (int) $attempt['effects'][ $key ];
		}
	};
	$run             = static function ( string $label, string $fault = '' ) use ( $users ): array {
		return filecmd_bibliography_run_attempt( $users, $label, null, $fault );
	};

	// Case 1: exact replacement, provenance, languages, and preserved reference.
	$attempt = $run( 'replacement' );
	$collect_effects( $attempt );
	filecmd_bibliography_assert_item_success( $attempt, $provenance, $languages );
	$expected_metadata = wp_json_encode(
		array(
			'source_version_id' => 0,
			'source_citation'   => '',
			'source_scope'      => 'partial',
			'scope_note'        => 'Ch. 1 / "opening" — 漢字',
			'toc_citation'      => 'p. 2 / "Fig." — 東京',
		)
	);
	$new_typed         = array_values(
		array_filter(
			$attempt['after']['relations'],
			static function ( array $row ): bool {
				return 'translation_of' === $row['relation_type'];
			}
		)
	);
	filecmd_assert( is_string( $expected_metadata ) && 1 === count( $new_typed ), 'Bibliography replacement edge metadata could not be prepared.' );
	filecmd_bibliography_assert_replacement_relations( $attempt, $expected_metadata );
	$saved = (array) $attempt['result'];
	filecmd_assert(
		2 === (int) $saved['expected_revision']
			&& $languages === $saved['language_codes']
			&& $provenance === $saved['provenance']
			&& 'partial' === $saved['relations'][0]['source_scope']
			&& 'Ch. 1 / "opening" — 漢字' === $saved['relations'][0]['scope_note']
			&& 'p. 2 / "Fig." — 東京' === $saved['relations'][0]['toc_citation'],
		'Bibliography success response did not match its persisted GET-shaped values.'
	);
	$row_counts['replacement']                       = filecmd_bibliography_relation_counts( $attempt['after']['relations'] );
	$facts['exact_replacement_provenance_languages'] = true;
	$attempt['observer']->close();

	// Case 2: provenance-only preserves exact typed/reference IDs and NULL values.
	$attempt = filecmd_bibliography_run_attempt(
		$users,
		'provenance-only',
		array(
			'expected_revision' => 1,
			'provenance'        => $provenance,
		)
	);
	$collect_effects( $attempt );
	filecmd_bibliography_assert_item_success( $attempt, $provenance, null );
	filecmd_assert( $attempt['before']['relations'] === $attempt['after']['relations'], 'Provenance-only save changed an omitted relation.' );
	$row_counts['provenance_only']                        = filecmd_bibliography_relation_counts( $attempt['after']['relations'] );
	$facts['provenance_only_preserves_omitted_relations'] = true;
	$attempt['observer']->close();

	// Case 3: explicit [] clears typed rows but preserves the exact reference row.
	$attempt = filecmd_bibliography_run_attempt(
		$users,
		'clear-typed',
		array(
			'expected_revision' => 1,
			'relations'         => array(),
		)
	);
	$collect_effects( $attempt );
	$expected_item = filecmd_bibliography_expected_item( $attempt['before'], null, null );
	filecmd_assert( ! is_wp_error( $attempt['result'] ) && $expected_item === $attempt['after']['item'], 'Explicit [] changed an unexpected item field.' );
	filecmd_assert( $attempt['before']['source'] === $attempt['after']['source'], 'Explicit [] changed its source item.' );
	$reference_rows = array_values(
		array_filter(
			$attempt['before']['relations'],
			static function ( array $row ): bool {
				return 'reference' === $row['relation_type'];
			}
		)
	);
	filecmd_assert( 1 === count( $reference_rows ) && $reference_rows === $attempt['after']['relations'], 'Explicit [] did not clear only typed relations.' );
	filecmd_assert( false === $attempt['transaction_active'], 'Explicit [] left its transaction active.' );
	filecmd_assert(
		array(
			'start'    => 1,
			'commit'   => 1,
			'rollback' => 0,
		) === $attempt['observer']->bibliography_controls,
		'Explicit [] did not use one owned transaction.'
	);
	filecmd_bibliography_assert_no_selected_effects( $attempt );
	$row_counts['explicit_empty']              = filecmd_bibliography_relation_counts( $attempt['after']['relations'] );
	$facts['explicit_empty_clears_typed_only'] = true;
	$attempt['observer']->close();

	// Cases 4 and 5: dropped insert acknowledgement and count-matched wrong bytes.
	foreach ( array(
		'dropped_insert'     => 'drop_insert_ack',
		'wrong_insert_bytes' => 'wrong_edge_metadata',
	) as $fact_name => $fault ) {
		$attempt = $run( $fact_name, $fault );
		$collect_effects( $attempt );
		filecmd_bibliography_assert_rollback( $attempt );
		if ( 'drop_insert_ack' === $fault ) {
			filecmd_assert( 0 === $attempt['observer']->bibliography_native_relation_inserts, 'Dropped insert case reached native insertion.' );
		} else {
			filecmd_assert( 1 === $attempt['observer']->bibliography_native_relation_inserts, 'Wrong-byte case did not perform its native insert.' );
		}
		$row_counts[ $fact_name ]             = filecmd_bibliography_relation_counts( $attempt['after']['relations'] );
		$facts[ $fact_name . '_rolled_back' ] = true;
	}

	// Cases 6 and 7: missing requested metadata or unrelated item-column drift.
	foreach ( array(
		'partial_item_update'   => 'partial_item_update',
		'unrelated_item_column' => 'unrelated_item_column',
	) as $fact_name => $fault ) {
		$attempt = $run( $fact_name, $fault );
		$collect_effects( $attempt );
		filecmd_bibliography_assert_rollback( $attempt );
		filecmd_assert( 1 === $attempt['observer']->bibliography_native_item_update, 'Item-update drift case did not reach one native update.' );
		$facts[ $fact_name . '_rolled_back' ] = true;
		$row_counts[ $fact_name ]             = filecmd_bibliography_relation_counts( $attempt['after']['relations'] );
	}

	// Case 8: exact native update returned as zero is accepted by readback.
	$attempt = $run( 'update-zero-after-write', 'update_zero_after_native_write' );
	$collect_effects( $attempt );
	filecmd_bibliography_assert_item_success( $attempt, $provenance, $languages );
	filecmd_assert( 1 === $attempt['observer']->bibliography_native_item_update, 'Zero acknowledgement did not follow a native item update.' );
	filecmd_bibliography_assert_replacement_relations( $attempt, (string) $expected_metadata );
	$facts['native_update_zero_acknowledgement_verified'] = true;
	$row_counts['update_zero_after_write']                = filecmd_bibliography_relation_counts( $attempt['after']['relations'] );
	$attempt['observer']->close();

	// Cases 9 and 10: dropped item update and readback failure after actual writes.
	foreach ( array(
		'dropped_item_update'   => 'drop_update_ack',
		'item_readback_failure' => 'readback_failure',
	) as $fact_name => $fault ) {
		$attempt = $run( $fact_name, $fault );
		$collect_effects( $attempt );
		filecmd_bibliography_assert_rollback( $attempt );
		if ( 'readback_failure' === $fault ) {
			filecmd_assert( 1 === $attempt['observer']->bibliography_native_item_update, 'Readback failure did not follow a real item write.' );
			filecmd_assert( 1 === $attempt['observer']->bibliography_native_relation_inserts, 'Readback failure did not follow a real relation insert.' );
		} else {
			filecmd_assert( -1 === $attempt['observer']->bibliography_native_item_update, 'Dropped update acknowledgement reached a native item write.' );
		}
		$facts[ $fact_name . '_rolled_back' ] = true;
		$row_counts[ $fact_name ]             = filecmd_bibliography_relation_counts( $attempt['after']['relations'] );
	}

	// A native failure in the source-cycle read must refuse before write admission.
	$attempt = $run( 'cycle-native-read-failure', 'cycle_native_read_failure' );
	$collect_effects( $attempt );
	$observer = $attempt['observer'];
	filecmd_assert( 1 === $observer->bibliography_cycle_read_failures, 'Native source-cycle read failure was not observed exactly once.' );
	filecmd_assert(
		is_wp_error( $attempt['result'] )
			&& array(
				'error_code' => 'bibliography_relations_unavailable',
				'status'     => 500,
			) === filecmd_error( $attempt['result'] ),
		'Native source-cycle read failure did not return the existing relations-unavailable error.'
	);
	filecmd_assert( $attempt['before'] === $attempt['after'], 'Native source-cycle read failure changed an owned, source, or relation row.' );
	filecmd_assert( false === $attempt['transaction_active'], 'Native source-cycle read failure left a transaction active.' );
	filecmd_assert(
		array(
			'start'    => 0,
			'commit'   => 0,
			'rollback' => 0,
		) === $observer->bibliography_controls,
		'Native source-cycle read failure started or controlled a transaction.'
	);
	filecmd_assert(
		0 === $observer->bibliography_service_dml
			&& 0 === $observer->bibliography_native_relation_inserts
			&& 0 === $observer->bibliography_native_relation_insert_id
			&& 0 === $observer->bibliography_owned_insert_attempts
			&& -1 === $observer->bibliography_native_item_update
			&& 0 === $observer->bibliography_owned_update_attempts,
		'Native source-cycle read failure reached a service DML or owned write attempt.'
	);
	filecmd_assert( ! filecmd_bibliography_has_private_diagnostics( $attempt['result'] ), 'Native source-cycle read failure exposed private database diagnostics.' );
	filecmd_bibliography_assert_no_selected_effects( $attempt );
	$facts['source_cycle_read_failure_refused_before_write'] = true;
	$row_counts['cycle_native_read_failure']                 = filecmd_bibliography_relation_counts( $attempt['after']['relations'] );
	$observer->close();

	// One pre-native COMMIT failure proves the completed rollback path.
	$attempt = $run( 'commit-before-native-failure', 'commit_before_native_failure' );
	$collect_effects( $attempt );
	filecmd_bibliography_assert_rollback( $attempt );
	filecmd_assert( ! $attempt['observer']->bibliography_native_commit, 'Pre-native COMMIT fault reached the database.' );
	$facts['commit_before_native_failure_rolled_back'] = true;
	$row_counts['commit_before_native_failure']        = filecmd_bibliography_relation_counts( $attempt['after']['relations'] );

	// Cases 11 and 12: active caller work and an unknown probe remain caller-owned.
	foreach ( array(
		'caller_transaction_active'        => '',
		'caller_transaction_unknown_probe' => 'unknown_transaction_probe',
	) as $fact_name => $fault ) {
		$context      = filecmd_bibliography_fixture_context( $users, $fact_name );
		$sentinel_id  = filecmd_item( 'filecmd-bibliography-sentinel-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
		$before       = filecmd_bibliography_fixture_snapshot( $context );
		$sentinel_pre = filecmd_row( $context['items_table'], $sentinel_id );
		$observer     = new Filecmd_Bibliography_Save_WPDB( $fault, $context['items_table'], $context['relations_table'], $context['item_id'], $GLOBALS['wpdb']->prefix );
		$started      = $observer->query( 'START TRANSACTION' );
		filecmd_assert( is_int( $started ) && 0 <= $started && '' === $observer->last_error, 'Caller transaction setup failed.' );
		$sentinel_title = 'Uncommitted bibliography sentinel';
		filecmd_assert(
			1 === $observer->update( $context['items_table'], array( 'title' => $sentinel_title ), array( 'id' => $sentinel_id ), array( '%s' ), array( '%d' ) ),
			'Caller sentinel setup failed.'
		);
		$invocation                   = filecmd_bibliography_invoke(
			$context,
			array(
				'expected_revision' => 1,
				'provenance'        => $provenance,
			),
			$observer,
			$users['owner']
		);
		$observer->bibliography_fault = '';
		$still_active                 = Free_Library_Transaction_State::is_active( $observer );
		$inside_sentinel              = $observer->get_row(
			$observer->prepare( 'SELECT * FROM %i WHERE id = %d', $context['items_table'], $sentinel_id ),
			ARRAY_A
		);
		$after                        = filecmd_bibliography_fixture_snapshot( $context );
		$sentinel_after_original      = filecmd_row( $context['items_table'], $sentinel_id );
		$controls                     = $observer->bibliography_controls;
		$dml                          = $observer->bibliography_service_dml;
		$insert_attempts              = $observer->bibliography_owned_insert_attempts;
		$update_attempts              = $observer->bibliography_owned_update_attempts;
		$probe_failures               = $observer->bibliography_probe_failures;
		$attempt                      = array(
			'result'  => $invocation['result'],
			'effects' => $invocation['effects'],
		);
		$collect_effects( $attempt );
		filecmd_assert( is_wp_error( $invocation['result'] ) && 500 === filecmd_error( $invocation['result'] )['status'], 'Bibliography save did not refuse caller-owned transaction work.' );
		filecmd_assert( true === $still_active, 'Bibliography save ended the caller transaction.' );
		filecmd_assert( is_array( $inside_sentinel ) && $sentinel_title === $inside_sentinel['title'], 'Bibliography save changed or lost the uncommitted sentinel.' );
		filecmd_assert( $before === $after && $sentinel_pre === $sentinel_after_original, 'Bibliography save changed committed caller preimages.' );
		filecmd_assert(
			array(
				'start'    => 0,
				'commit'   => 0,
				'rollback' => 0,
			) === $controls
				&& 0 === $dml
				&& 0 === $insert_attempts
				&& 0 === $update_attempts,
			'Bibliography save attempted transaction control or DML on caller work.'
		);
		if ( 'unknown_transaction_probe' === $fault ) {
			filecmd_assert( 1 === $probe_failures, 'Unknown transaction state did not exercise the bounded failed probe.' );
		}
		filecmd_bibliography_assert_no_selected_effects( $attempt );
		$cleanup = $observer->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		filecmd_assert( is_int( $cleanup ) && 0 <= $cleanup && '' === $observer->last_error, 'Fixture caller cleanup failed.' );
		filecmd_assert( false === Free_Library_Transaction_State::is_active( $observer ), 'Caller cleanup did not leave its connection idle.' );
		filecmd_assert( filecmd_row( $context['items_table'], $sentinel_id ) === $sentinel_pre, 'Caller cleanup did not restore its sentinel.' );
		$facts[ $fact_name . '_preserved' ] = true;
		$row_counts[ $fact_name ]           = filecmd_bibliography_relation_counts( $after['relations'] );
		$observer->close();
	}

	filecmd_assert(
		array(
			'wp_http'         => 0,
			'wp_mail'         => 0,
			'drive_downloads' => 0,
			'drive_details'   => 0,
		) === $effects,
		'Bibliography rehearsal observed a selected external effect.'
	);
	return array(
		'facts'            => $facts,
		'native_rows'      => $row_counts,
		'selected_effects' => $effects,
	);
}
