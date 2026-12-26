<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The runner mounts this native fault fixture at its fixed test path.
/**
 * Real-engine alias persistence proof on disposable seeded rows only.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

// phpcs:disable WordPress.Files.FileName.InvalidClassFileName, Universal.Files.SeparateFunctionsFromOO.Mixed -- The prescribed native fixture entry point and its finite real-driver fault injector share this owned test file.

/** Native driver with finite SQL fault points; no mocked success results. */
final class Filecmd_Author_Alias_WPDB extends wpdb {
	/**
	 * Selected finite fault.
	 *
	 * @var string
	 */
	public string $alias_fault = '';
	/**
	 * Exact canonical alias table.
	 *
	 * @var string
	 */
	public string $alias_table = '';
	/**
	 * Actual guarded insert attempts.
	 *
	 * @var int
	 */
	public int $alias_inserts = 0;
	/**
	 * Actual native failures with a fresh diagnostic.
	 *
	 * @var int
	 */
	public int $alias_native_failures = 0;
	/**
	 * Actual zero-row guarded writes after same-session token drift.
	 *
	 * @var int
	 */
	public int $alias_guarded_mismatches = 0;
	/**
	 * Canonical author table for the shared public required-read cases.
	 *
	 * @var string
	 */
	public string $author_read_table = '';
	/**
	 * Canonical users mapping for the exact identity lock.
	 *
	 * @var string
	 */
	public string $author_user_table = '';
	/**
	 * Existing synthetic identity principal.
	 *
	 * @var int
	 */
	public int $author_identity_user = 0;

	/**
	 * Select one finite required-read or primary UPDATE native fault.
	 *
	 * @var string
	 */
	public string $author_read_fault = '';
	/**
	 * Fresh actual native required-read SQL failures.
	 *
	 * @var int
	 */
	public int $author_read_native_failures = 0;
	/**
	 * Mutation/control statements attempted during an armed public author save.
	 *
	 * @var int
	 */
	public int $author_read_effect_queries = 0;
	/**
	 * Exact seeded primary UPDATE target for the shared native protocol.
	 *
	 * @var int
	 */
	public int $author_primary_target = 0;
	/**
	 * Actual armed primary UPDATE attempts and failed native acknowledgements.
	 *
	 * @var int
	 */
	public int $author_primary_attempts = 0;
	/**
	 * Actual primary SQL failures carrying a fresh native diagnostic.
	 *
	 * @var int
	 */
	public int $author_primary_failures = 0;
	/**
	 * Public-call transaction controls/probes, classified without private names.
	 *
	 * @var array<string,int>
	 */
	public array $author_control_counts = array();
	/**
	 * Armed effects outside the exact primary attempt and finite controls.
	 *
	 * @var int
	 */
	public int $author_unexpected_effects = 0;
	/**
	 * Table that keeps the former addresses of people.
	 *
	 * @var string
	 */
	public string $author_address_table = '';
	/**
	 * Armed writes of a former address, which a changed slug makes.
	 *
	 * @var int
	 */
	public int $author_address_writes = 0;

	/**
	 * Observe native calls and send selected invalid-column faults to the engine.
	 *
	 * @param string $query Native query.
	 * @return int|bool Native result.
	 */
	public function query( $query ) {
		$slug_read    = 'slug' === $this->author_read_fault && str_starts_with( $query, 'SELECT id FROM `' . $this->author_read_table . '` WHERE slug = ' );
		$initial_read = 'initial_id' === $this->author_read_fault && str_starts_with( $query, 'SELECT * FROM `' . $this->author_read_table . '` WHERE id = ' ) && str_ends_with( $query, ' LIMIT 2' );
		if ( $initial_read ) {
			$query = substr( $query, 0, -strlen( ' LIMIT 2' ) ) . ' AND fl_author_initial_native_missing_probe = 1 LIMIT 2';
		} elseif ( $slug_read ) {
			$query .= ' AND fl_author_slug_native_missing_probe = 1';
		}
		$identity_read = match ( $this->author_read_fault ) {
			'user_lock' => 0 === strcmp( $query, 'SELECT ID FROM `' . $this->author_user_table . '` WHERE ID = ' . $this->author_identity_user . ' FOR UPDATE' ),
			'locked_author' => 0 === strcmp( $query, 'SELECT * FROM `' . $this->author_read_table . '` WHERE id = ' . $this->author_primary_target . ' LIMIT 2 FOR UPDATE' ),
			'duplicate_identity' => 0 === strcmp( $query, 'SELECT id FROM `' . $this->author_read_table . '` WHERE network_user_id = ' . $this->author_identity_user . ' AND id != ' . $this->author_primary_target . ' LIMIT 1 FOR UPDATE' ),
			default => false,
		};
		if ( $identity_read ) {
			$query = preg_replace( '/( LIMIT [12])? FOR UPDATE$/', ' AND fl_author_identity_native_missing_probe = 1$1 FOR UPDATE', $query );
		}
		$primary_prefix = 'UPDATE `' . $this->author_read_table . '` SET ';
		// Native wpdb defaults this custom-table identity's omitted format to %s.
		$primary_suffix = " WHERE `id` = '" . $this->author_primary_target . "'";
		$primary_update = in_array( $this->author_read_fault, array( 'primary_owned', 'primary_borrowed' ), true ) && str_starts_with( $query, $primary_prefix ) && str_ends_with( $query, $primary_suffix );
		$control_update = in_array( $this->author_read_fault, array( 'control_healthy', 'start_refused', 'commit_refused', 'rollback_refused' ), true ) && str_starts_with( $query, $primary_prefix ) && str_ends_with( $query, $primary_suffix );
		if ( $primary_update || $control_update ) {
			++$this->author_primary_attempts;
		}
		if ( $primary_update ) {
			$query = substr_replace( $query, '`fl_author_primary_native_missing_probe` = 1, ', strlen( $primary_prefix ), 0 );
		}
		if ( '' !== $this->author_read_fault && 1 === preg_match( '/^(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $query ) ) {
			++$this->author_read_effect_queries;
			$control = array();
			if ( 1 === preg_match( '/^(SAVEPOINT|RELEASE|START|ROLLBACK|COMMIT)\b/i', $query, $control ) ) {
				$name                                 = strtolower( $control[1] );
				$this->author_control_counts[ $name ] = ( $this->author_control_counts[ $name ] ?? 0 ) + 1;
			} elseif ( '' !== $this->author_address_table && str_starts_with( $query, 'REPLACE INTO `' . $this->author_address_table . '` ' ) ) {
				++$this->author_address_writes;
			} elseif ( ! $primary_update && ! $control_update ) {
				++$this->author_unexpected_effects;
			}
		}
		$delete = str_starts_with( $query, 'DELETE FROM `' . $this->alias_table . '` ' );
		$insert = str_starts_with( $query, 'INSERT INTO `' . $this->alias_table . '` ' );
		if ( $insert ) {
			++$this->alias_inserts;
		}
		$mismatch = 'token_mismatch' === $this->alias_fault && $delete;
		if ( $mismatch ) {
			$changed = parent::query( 'SET @free_library_author_alias_owner = CONCAT(@free_library_author_alias_owner, CHAR(32))' );
			filecmd_assert( 0 === $changed && '' === $this->last_error, 'Native alias token drift could not be introduced.' );
		}
		$inject = ( 'delete' === $this->alias_fault && $delete ) || ( 'second_insert' === $this->alias_fault && $insert && 2 === $this->alias_inserts );
		if ( $inject ) {
			$query .= ' AND fl_author_alias_native_missing_probe = 1';
		}
		$result = parent::query( $query );
		if ( $primary_update && false === $result && is_string( $this->last_error ) && '' !== $this->last_error ) {
			++$this->author_primary_failures;
		}
		if ( ( $slug_read || $initial_read || $identity_read ) && false === $result && is_string( $this->last_error ) && '' !== $this->last_error ) {
			++$this->author_read_native_failures;
		}
		if ( $inject && false === $result && is_string( $this->last_error ) && '' !== $this->last_error ) {
			++$this->alias_native_failures;
		}
		if ( $mismatch && 0 === $result && '' === $this->last_error ) {
			++$this->alias_guarded_mismatches;
		}
		return $result;
	}
}

/**
 * Fetch the exact uncached native aliases, including IDs, on one connection.
 *
 * @param wpdb   $database Captured native connection.
 * @param string $table Canonical alias table.
 * @param int    $id Exact seeded author.
 * @return array Complete native rows.
 */
function filecmd_author_alias_image( wpdb $database, string $table, int $id ): array {
	$database->last_error = '';
	$rows                 = $database->get_results( $database->prepare( 'SELECT id, author_id, alias_name, type FROM %i WHERE author_id = %d ORDER BY id', $table, $id ), ARRAY_A );
	filecmd_assert( is_array( $rows ) && array_is_list( $rows ) && '' === $database->last_error, 'Native alias image could not be checked.' );
	return $rows;
}

/**
 * Prove owned/borrowed replacement and native rollback with an observer.
 *
 * @param array $users Existing bootstrap principals; the owner supplies the host test identity.
 * @return array Finite measured outcomes.
 */
function filecmd_author_alias_persistence_cases( array $users ): array {
	global $wpdb;
	$original = $wpdb;
	$authors  = filecmd_table( 'authors' );
	$aliases  = filecmd_table( 'author_aliases' );
	$method   = new ReflectionMethod( Free_Library_Author_Service::class, 'replace_author_aliases' );
	$service  = new Free_Library_Author_Service();
	$cases    = array();
	foreach ( array( 'owned', 'empty', 'borrowed', 'delete', 'second_insert', 'borrowed_failure', 'token_mismatch', 'append', 'append_idempotent', 'append_borrowed_refusal' ) as $case ) {
		$ids   = array();
		$actor = null;
		try {
			$slug = 'alias-rehearsal-' . bin2hex( random_bytes( 10 ) );
			foreach ( array( $slug, $slug . '-witness' ) as $seed_slug ) {
				filecmd_assert(
					1 === $original->insert(
						$authors,
						array(
							'name'          => 'Synthetic alias author',
							'slug'          => $seed_slug,
							'author_type'   => 'custom',
							'bio'           => 'before',
							'date_created'  => '2026-10-19 00:00:00',
							'date_modified' => '2026-10-19 00:00:00',
						),
						array( '%s', '%s', '%s', '%s', '%s', '%s' )
					),
					'Native alias author seed failed.'
				);
				$ids[] = (int) $original->insert_id;
			}
			filecmd_assert( 2 === count( $ids ) && $ids[0] > 0 && $ids[1] > $ids[0], 'Native alias seed identity is invalid.' );
			foreach ( array( 'Original one', 'Original two' ) as $name ) {
				filecmd_assert(
					1 === $original->insert(
						$aliases,
						array(
							'author_id'  => $ids[0],
							'alias_name' => $name,
							'type'       => 'legacy',
						),
						array( '%d', '%s', '%s' )
					),
					'Native alias preimage seed failed.'
				);
			}
			$before = filecmd_author_alias_image( $original, $aliases, $ids[0] );
			$actor  = new Filecmd_Author_Alias_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$actor->set_prefix( $original->prefix );
			$actor->alias_table = $aliases;
			filecmd_assert( false === Free_Library_Transaction_State::is_active( $actor ), 'Native alias actor is not initially idle.' );
			$connection = $actor->get_var( 'SELECT CONNECTION_ID()' );
			filecmd_assert( is_string( $connection ) && (int) $connection > 0 && $connection !== $original->get_var( 'SELECT CONNECTION_ID()' ), 'Native alias observer is not an independent connection.' );
			$append   = str_starts_with( $case, 'append' );
			$borrowed = in_array( $case, array( 'borrowed', 'borrowed_failure', 'append_borrowed_refusal' ), true );
			if ( $borrowed ) {
				filecmd_assert( 0 === $actor->query( 'START TRANSACTION' ) && '' === $actor->last_error, 'Alias caller transaction could not start.' );
				filecmd_assert( 1 === $actor->update( $authors, array( 'bio' => 'pending unrelated witness' ), array( 'id' => $ids[1] ), array( '%s' ), array( '%d' ) ), 'Alias caller witness could not be staged.' );
			}
			$actor->alias_fault = 'borrowed_failure' === $case ? 'second_insert' : ( in_array( $case, array( 'delete', 'second_insert', 'token_mismatch' ), true ) ? $case : '' );
			$intended           = 'empty' === $case ? array() : array(
				array(
					'alias_name' => '',
					'type'       => 'opaque',
				),
				array(
					'alias_name' => '0',
					'type'       => '',
				),
				array(
					'alias_name' => 'Repeated',
					'type'       => 'custom value',
				),
				array(
					'alias_name' => 'Repeated',
					'type'       => 'custom value',
				),
			);
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Scope the original-handle service proof to this owned native actor.
			$wpdb           = $actor;
			$queries_before = $actor->num_queries;
			$result         = $append
				? $service->append_author_alias(
					$ids[0],
					$slug,
					array(
						'name' => 'append_idempotent' === $case ? 'Original one' : 'Added alias',
						'type' => 'opaque append',
					)
				)
				: $method->invoke( $service, $actor, $authors, $aliases, $ids[0], $slug, $intended );
			$scope_queries  = $actor->num_queries - $queries_before;
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the independent observer immediately after the bounded call.
			$wpdb     = $original;
			$failed   = in_array( $case, array( 'delete', 'second_insert', 'borrowed_failure', 'token_mismatch', 'append_borrowed_refusal' ), true );
			$mismatch = 'token_mismatch' === $case;
			filecmd_assert( $failed ? $result instanceof WP_Error : ( $append ? is_array( $result ) : true === $result ), 'Native alias operation reported the wrong result: ' . $case );
			filecmd_assert( Free_Library_Transaction_State::is_active( $actor ) === ( $borrowed || $mismatch ) && $connection === $actor->get_var( 'SELECT CONNECTION_ID()' ), 'Native alias operation changed connection or caller transaction ownership.' );
			filecmd_assert( ( $failed && ! $mismatch && ! $append ? 1 : 0 ) === $actor->alias_native_failures, 'Selected alias SQL failure did not reach its actual native consumer.' );
			filecmd_assert( ( $mismatch ? 1 : 0 ) === $actor->alias_guarded_mismatches, 'Native token mismatch did not refuse its actual guarded write.' );
			$inside  = filecmd_author_alias_image( $actor, $aliases, $ids[0] );
			$outside = filecmd_author_alias_image( $original, $aliases, $ids[0] );
			if ( $failed ) {
				filecmd_assert( $before === $inside && $before === $outside, 'Native alias failure did not retain the exact old rows and IDs.' );
			} elseif ( $append ) {
				$created = 'append' === $case;
				filecmd_assert( array_slice( $inside, 0, count( $before ) ) === $before && count( $inside ) === count( $before ) + (int) $created && $inside === $outside, 'Native append lost an existing alias identity or independent durability.' );
				filecmd_assert(
					$ids[0] === $result['id'] && $slug === $result['slug'] && $created === $result['created'] && array(
						'name' => $created ? 'Added alias' : 'Original one',
						'type' => $created ? 'opaque append' : 'legacy',
					) === $result['alias'] && (int) $created === $actor->alias_inserts,
					'Native append/idempotence response or insert count differs from the exact intended operation.'
				);
			} else {
				$values = array_map(
					static fn( array $row ): array => array(
						'alias_name' => $row['alias_name'],
						'type'       => $row['type'],
					),
					$inside
				);
				filecmd_assert( $intended === $values && ( $borrowed ? $before === $outside : $inside === $outside ), 'Native alias success lacks the correct independent durability/staging witness.' );
			}
			if ( $borrowed ) {
				if ( $append ) {
					filecmd_assert( 'rest_author_aliases_state_unavailable' === $result->get_error_code() && 503 === $result->get_error_data()['status'] && 0 === $actor->alias_inserts, 'Native public append did not refuse foreign transaction ownership before alias DML.' );
				}
				filecmd_assert( 'pending unrelated witness' === $actor->get_var( $actor->prepare( 'SELECT bio FROM %i WHERE id = %d', $authors, $ids[1] ) ) && 'before' === $original->get_var( $original->prepare( 'SELECT bio FROM %i WHERE id = %d', $authors, $ids[1] ) ), 'Borrowed alias operation altered or committed the unrelated caller witness.' );
				filecmd_assert( 0 === $actor->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $actor->last_error && false === Free_Library_Transaction_State::is_active( $actor ), 'Caller alias cleanup failed to roll back its own pending work.' );
				filecmd_assert( filecmd_author_alias_image( $original, $aliases, $ids[0] ) === $before && 'before' === $original->get_var( $original->prepare( 'SELECT bio FROM %i WHERE id = %d', $authors, $ids[1] ) ), 'Caller rollback did not restore independent alias and unrelated-work witnesses.' );
			}
			$cases[ $case ] = array(
				'passed'                   => true,
				'native_failures'          => $actor->alias_native_failures,
				'guarded_token_mismatches' => $actor->alias_guarded_mismatches,
				'alias_scope_queries'      => $scope_queries,
				'borrowed'                 => $borrowed,
			);
		} finally {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original connection before exact seeded-row cleanup.
			$wpdb = $original;
			if ( $actor instanceof Filecmd_Author_Alias_WPDB ) {
				$actor->alias_fault = '';
				if ( true === Free_Library_Transaction_State::is_active( $actor ) ) {
					filecmd_assert( 0 === $actor->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Native alias fixture owned actor cleanup failed.' );
				}
				$actor->close();
			}
			foreach ( $ids as $id ) {
				filecmd_assert( false !== $original->delete( $aliases, array( 'author_id' => $id ), array( '%d' ) ) && 1 === $original->delete( $authors, array( 'id' => $id ), array( '%d' ) ), 'Native alias cleanup could not remove its exact seeded rows.' );
				filecmd_assert( array() === filecmd_author_alias_image( $original, $aliases, $id ) && null === $original->get_var( $original->prepare( 'SELECT id FROM %i WHERE id = %d', $authors, $id ) ) && '' === $original->last_error, 'Native alias cleanup retained a seeded row.' );
			}
		}
	}
	foreach ( array( 'slug', 'initial_id', 'primary_owned', 'primary_borrowed', 'user_lock', 'locked_author', 'duplicate_identity' ) as $point ) {
		$key           = in_array( $point, array( 'slug', 'initial_id' ), true ) ? 'custom_' . $point . '_failure' : $point . '_failure';
		$cases[ $key ] = filecmd_author_public_save_case( $point, $users['owner'] );
	}
	$cases['primary_transaction_controls'] = array();
	foreach ( array( 'control_healthy', 'start_refused', 'commit_refused', 'rollback_refused' ) as $point ) {
		$cases['primary_transaction_controls'][ $point ] = filecmd_author_public_save_case( $point, $users['owner'] );
	}
	$cases['append_race_alpha_first'] = filecmd_author_alias_race( 0 );
	$cases['append_race_beta_first']  = filecmd_author_alias_race( 1 );
	$cases['append_rest_targeting']   = filecmd_author_alias_rest_cases( $users );
	filecmd_assert( false === Free_Library_Transaction_State::is_active( $original ), 'Native alias observer did not remain idle.' );
	return $cases;
}

/**
 * Share public-save controls, independent full images and cleanup witnesses.
 *
 * @param string $point Fixed read, primary UPDATE or transaction-control case.
 * @param int    $principal_id Existing synthetic WordPress principal for identity cases.
 * @return array Finite native outcome and preservation measurements.
 */
function filecmd_author_public_save_case( string $point, int $principal_id ): array {
	$control_case = in_array( $point, array( 'control_healthy', 'start_refused', 'commit_refused', 'rollback_refused' ), true );
	filecmd_assert( $control_case || in_array( $point, array( 'slug', 'initial_id', 'primary_owned', 'primary_borrowed', 'user_lock', 'locked_author', 'duplicate_identity' ), true ), 'Unknown finite author save case.' );
	$primary       = in_array( $point, array( 'primary_owned', 'primary_borrowed' ), true );
	$borrowed      = 'primary_borrowed' === $point;
	$identity_read = in_array( $point, array( 'user_lock', 'locked_author', 'duplicate_identity' ), true );
	$network       = $primary || $identity_read || $control_case;
	global $wpdb;
	$original         = $wpdb;
	$authors          = filecmd_table( 'authors' );
	$aliases          = filecmd_table( 'author_aliases' );
	$addresses        = filecmd_table( 'author_addresses' );
	$ids              = array();
	$actor            = null;
	$effects          = array(
		'storage' => 0,
		'photo'   => 0,
		'http'    => 0,
		'action'  => 0,
	);
	$storage_observer = static function ( $uploads ) use ( &$effects ) {
		++$effects['storage'];
		return $uploads;
	};
	$photo_observer   = static function ( $file ) use ( &$effects ) {
		++$effects['photo'];
		return $file;
	};
	$http_observer    = static function () use ( &$effects ) {
		++$effects['http'];
		return new WP_Error( 'synthetic_slug_unexpected_http' );
	};
	$action_states    = array();
	$action_observer  = static function () use ( &$effects, &$action_states, &$actor ): void {
		++$effects['action'];
		$action_states[] = Free_Library_Transaction_State::is_active( $actor );
	};
	$refused_control  = match ( $point ) {
		'start_refused' => 'START TRANSACTION',
		'commit_refused' => 'COMMIT AND NO CHAIN NO RELEASE',
		'rollback_refused' => 'ROLLBACK AND NO CHAIN NO RELEASE',
		default => null,
	};
	$refusals     = 0;
	$query_filter = static function ( $query ) use ( &$actor, $refused_control, &$refusals ) {
		if ( null !== $refused_control && ( $GLOBALS['wpdb'] ?? null ) === $actor && $query === $refused_control ) {
			++$refusals;
			return '';
		}
		return $query;
	};
	try {
		if ( $network ) {
			$original->last_error = '';
			$prior_authors        = $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE network_user_id = %d', $authors, $principal_id ) );
			filecmd_assert( $principal_id > 0 && in_array( $prior_authors, array( 0, '0' ), true ) && '' === $original->last_error, 'The existing synthetic principal is already linked or its author absence is unavailable; parent judgment is required.' );
		}
		$slug = 'slug-read-rehearsal-' . bin2hex( random_bytes( 10 ) );
		foreach ( array( $slug, $slug . '-witness' ) as $seed_index => $seed_slug ) {
			$seed_network = $network && ( 0 === $seed_index || 'rollback_refused' === $point );
			filecmd_assert(
				1 === $original->insert(
					$authors,
					array(
						'name'            => 'Synthetic custom slug author',
						'slug'            => $seed_slug,
						'author_type'     => $seed_network ? 'network' : 'custom',
						'network_user_id' => $seed_network ? $principal_id : 0,
						'bio'             => 'unchanged full-row witness',
						'date_created'    => '2026-10-19 00:00:00',
						'date_modified'   => '2026-10-19 00:00:00',
					),
					array( '%s', '%s', '%s', '%d', '%s', '%s', '%s' )
				),
				'Native custom slug author seed failed.'
			);
			$id = (int) $original->insert_id;
			filecmd_assert( $id > 0, 'Native custom slug seed has no identity.' );
			$ids[] = $id;
			filecmd_assert(
				1 === $original->insert(
					$aliases,
					array(
						'author_id'  => $id,
						'alias_name' => 'Retained alias witness',
						'type'       => 'opaque witness',
					),
					array( '%d', '%s', '%s' )
				),
				'Native custom slug alias seed failed.'
			);
		}
		$snapshot = static function () use ( $original, $authors, $aliases, $ids ): array {
			$original->last_error = '';
			$rows                 = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE id IN (%d, %d) ORDER BY id', $authors, $ids[0], $ids[1] ), ARRAY_A );
			filecmd_assert( is_array( $rows ) && 2 === count( $rows ) && '' === $original->last_error, 'Independent custom slug author image failed.' );
			return array(
				'authors'         => $rows,
				'target_aliases'  => filecmd_author_alias_image( $original, $aliases, $ids[0] ),
				'witness_aliases' => filecmd_author_alias_image( $original, $aliases, $ids[1] ),
			);
		};
		$before   = $snapshot();
		$actor    = new Filecmd_Author_Alias_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$actor->set_prefix( $original->prefix );
		$actor->author_read_table     = $authors;
		$actor->author_primary_target = $ids[0];
		$actor->author_user_table     = $original->users;
		// Only a save that reaches its write may keep a former address.
		$actor->author_address_table  = $control_case ? $addresses : '';
		$actor->author_identity_user  = $principal_id;
		$connection                   = $actor->get_var( 'SELECT CONNECTION_ID()' );
		filecmd_assert( is_string( $connection ) && (int) $connection > 0 && $connection !== $original->get_var( 'SELECT CONNECTION_ID()' ) && false === Free_Library_Transaction_State::is_active( $actor ), 'Native custom slug actor lacks an independent idle connection.' );
		if ( $borrowed ) {
			filecmd_assert( 0 === $actor->query( 'START TRANSACTION' ) && '' === $actor->last_error, 'Primary caller witness transaction could not start.' );
			filecmd_assert( 1 === $actor->update( $authors, array( 'bio' => 'pending primary caller witness' ), array( 'id' => $ids[1] ), array( '%s' ), array( '%d' ) ), 'Primary caller witness could not be staged.' );
		}
		add_filter( 'upload_dir', $storage_observer );
		add_filter( 'get_attached_file', $photo_observer );
		add_filter( 'pre_http_request', $http_observer );
		add_action( 'free_library_author_created', $action_observer, 10, 0 );
		add_action( 'free_library_author_updated', $action_observer, 10, 0 );
		$actor->author_read_fault = $point;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Run this bounded public save on the owned real native fault actor.
		$wpdb    = $actor;
		$payload = array(
			'author_id' => $ids[0],
			'name'      => 'Renamed synthetic custom slug author',
			'type'      => $network ? 'network' : 'custom',
		);
		if ( $network ) {
			$payload['network_user_id'] = $principal_id;
		}
		if ( $control_case ) {
			$payload['name'] = 'Renamed synthetic identity author ' . $ids[0];
		}
		$prior_suppression = $actor->suppress_errors;
		$started_at        = current_time( 'mysql' );
		add_filter( 'query', $query_filter, PHP_INT_MAX );
		try {
			$result = ( new Free_Library_Author_Service() )->save_author_details( $payload );
		} finally {
			remove_filter( 'query', $query_filter, PHP_INT_MAX );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the independent observer before assertions or fixture cleanup.
			$wpdb                     = $original;
			$actor->author_read_fault = '';
		}
		$ended_at = current_time( 'mysql' );
		filecmd_assert( is_bool( $prior_suppression ) && $actor->suppress_errors === $prior_suppression, 'Native public save did not restore the original suppression mode.' );
		$expected_message = match ( $point ) {
			'primary_owned', 'primary_borrowed' => 'The canonical Library author could not be saved.',
			'user_lock' => 'The Network user could not be locked.',
			'duplicate_identity' => 'The Network author identity could not be checked.',
			'initial_id', 'locked_author' => 'The author identity could not be checked.',
			'start_refused' => 'The author identity transaction could not be started.',
			'commit_refused' => 'The canonical Library author transaction could not be committed.',
			'rollback_refused' => 'The author identity transaction could not be checked.',
			default => 'The author slug could not be checked.',
		};
		$expected_code   = $primary ? 'rest_network_author_save_failed' : 'rest_network_author_lookup_failed';
		$expected_status = $primary ? 500 : 503;
		if ( $control_case ) {
			$expected_code = 'commit_refused' === $point ? 'rest_network_author_commit_failed' : 'rest_network_author_transaction_failed';
		}
		$healthy = 'control_healthy' === $point;
		if ( $healthy ) {
			$expected_result = array(
				'id'   => $ids[0],
				'slug' => sanitize_title( $payload['name'] ),
			);
			filecmd_assert( $expected_result === $result, 'Healthy native primary save did not return its exact identity.' );
		} else {
			filecmd_assert( $result instanceof WP_Error && $expected_code === $result->get_error_code() && $expected_message === $result->get_error_message() && array( 'status' => $expected_status ) === $result->get_error_data(), 'Native author failure did not return its exact finite error (' . $point . '; armed=' . $actor->author_primary_attempts . ').' );
		}
		filecmd_assert(
			array(
				'storage' => 0,
				'photo'   => 0,
				'http'    => 0,
				'action'  => $healthy ? 1 : 0,
			) === $effects,
			'Native public save reached an unexpected storage/photo/provider/action tail.'
		);
		filecmd_assert( ( $healthy ? array( $borrowed ) : array() ) === $action_states, 'Native metadata-only success action did not preserve owned/borrowed transaction completion.' );
		if ( $control_case ) {
			$writes = in_array( $point, array( 'control_healthy', 'commit_refused' ), true ) ? 1 : 0;
			filecmd_assert( $writes === $actor->author_primary_attempts && 0 === $actor->author_primary_failures && 0 === $actor->author_read_native_failures && 0 === $actor->author_unexpected_effects, 'Native control case missed its exact primary attempt or reached other DML.' );
			$former = $original->get_col( $original->prepare( 'SELECT slug FROM %i WHERE author_id = %d', $addresses, $ids[0] ) );
			filecmd_assert( '' === $original->last_error, 'Native former address image is unavailable.' );
			filecmd_assert( $writes === $actor->author_address_writes && ( $healthy ? array( $before['authors'][0]['slug'] ) : array() ) === $former, 'A changed slug did not keep exactly its former address, or a refused save kept one.' );
			filecmd_assert( ( $healthy ? 0 : 1 ) === $refusals, 'Native control refusal did not intercept exactly its selected actual wpdb query.' );
			filecmd_assert( array() === array_diff( array_keys( $actor->author_control_counts ), array( 'savepoint', 'release', 'start', 'commit', 'rollback' ) ) && 1 === ( $actor->author_control_counts['start'] ?? 0 ) && ( $writes ? 1 : 0 ) === ( $actor->author_control_counts['commit'] ?? 0 ) && ( $healthy ? 0 : 1 ) === ( $actor->author_control_counts['rollback'] ?? 0 ), 'Native control case retried or used an unexpected transaction control.' );
		} elseif ( $primary ) {
			filecmd_assert( 1 === $actor->author_primary_attempts && 1 === $actor->author_primary_failures && 0 === $actor->author_unexpected_effects && 0 === $actor->author_read_native_failures, 'Primary native failure was not the exact armed UPDATE.' );
			$allowed_controls = $borrowed ? array( 'savepoint', 'release' ) : array( 'savepoint', 'release', 'start', 'rollback' );
			filecmd_assert( array() === array_diff( array_keys( $actor->author_control_counts ), $allowed_controls ), 'Primary service used an inadmissible transaction control.' );
			filecmd_assert( $borrowed ? ! isset( $actor->author_control_counts['start'] ) && ! isset( $actor->author_control_counts['rollback'] ) && ! isset( $actor->author_control_counts['commit'] ) : 1 === ( $actor->author_control_counts['start'] ?? 0 ) && 1 === ( $actor->author_control_counts['rollback'] ?? 0 ), 'Primary failure changed owned/borrowed transaction completion.' );
		} elseif ( $identity_read ) {
			filecmd_assert( 1 === $actor->author_read_native_failures && 0 === $actor->author_primary_attempts && 0 === $actor->author_primary_failures && 0 === $actor->author_unexpected_effects, 'Identity refusal missed its exact native read failure or reached primary DML.' );
			filecmd_assert( array() === array_diff( array_keys( $actor->author_control_counts ), array( 'savepoint', 'release', 'start', 'rollback' ) ) && 1 === ( $actor->author_control_counts['start'] ?? 0 ) && 1 === ( $actor->author_control_counts['rollback'] ?? 0 ), 'Owned identity read failure used an unexpected control or failed existing cleanup.' );
		} elseif ( 'slug' === $point ) {
			filecmd_assert( 1 === $actor->author_read_native_failures && 0 === $actor->author_primary_attempts && 0 === $actor->author_primary_failures && 0 === $actor->author_unexpected_effects && array_sum( $actor->author_control_counts ) === $actor->author_read_effect_queries, 'Slug read failure missed its native fault or reached mutation beyond transaction controls.' );
			filecmd_assert( array() === array_diff( array_keys( $actor->author_control_counts ), array( 'savepoint', 'release', 'start', 'rollback' ) ) && 1 === ( $actor->author_control_counts['start'] ?? 0 ) && 1 === ( $actor->author_control_counts['rollback'] ?? 0 ), 'Slug read failure did not preserve owned transaction cleanup.' );
		} else {
			filecmd_assert( 1 === $actor->author_read_native_failures && 0 === $actor->author_read_effect_queries && array() === $actor->author_control_counts && 0 === $actor->author_primary_attempts, 'Required read failure reached mutation/control effects or missed its native fault: ' . $point . '.' );
		}
		$after    = $snapshot();
		$expected = $before;
		if ( $healthy ) {
			$modified = $after['authors'][0]['date_modified'];
			filecmd_assert( is_string( $modified ) && $modified >= $started_at && $modified <= $ended_at, 'Healthy native save did not persist its current modification time.' );
			$expected['authors'][0]['name']          = $payload['name'];
			$expected['authors'][0]['slug']          = sanitize_title( $payload['name'] );
			$expected['authors'][0]['date_modified'] = $modified;
		}
		$expected_active = $borrowed || 'rollback_refused' === $point;
		filecmd_assert( $after === $expected && $connection === $actor->get_var( 'SELECT CONNECTION_ID()' ) && Free_Library_Transaction_State::is_active( $actor ) === $expected_active, 'Native save changed unexpected full author/alias images, connection or caller state.' );
		if ( 'rollback_refused' === $point ) {
			filecmd_assert( 0 === $actor->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $actor->last_error && false === Free_Library_Transaction_State::is_active( $actor ) && $snapshot() === $before, 'Fixture cleanup after the refused owned rollback did not restore its exact seeded scope.' );
		}
		if ( $borrowed ) {
			filecmd_assert( 'pending primary caller witness' === $actor->get_var( $actor->prepare( 'SELECT bio FROM %i WHERE id = %d', $authors, $ids[1] ) ) && 'unchanged full-row witness' === $original->get_var( $original->prepare( 'SELECT bio FROM %i WHERE id = %d', $authors, $ids[1] ) ), 'Borrowed primary failure lost or committed unrelated pending caller work.' );
			filecmd_assert( 0 === $actor->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $actor->last_error && false === Free_Library_Transaction_State::is_active( $actor ) && $snapshot() === $before, 'Owned fixture cleanup did not restore the borrowed witness scope.' );
		}
		return array(
			'passed'               => true,
			'point'                => $point,
			'native_read_failures' => $actor->author_read_native_failures,
			'primary_attempts'     => $actor->author_primary_attempts,
			'primary_failures'     => $actor->author_primary_failures,
			'effect_queries'       => $actor->author_read_effect_queries,
			'control_counts'       => $actor->author_control_counts,
			'unexpected_effects'   => $actor->author_unexpected_effects,
			'helper_effects'       => $effects,
			'action_states'        => $action_states,
			'borrowed'             => $borrowed,
			'control_refusals'     => $refusals,
			'suppression_restored' => true,
		);
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the observer before exact fixture-owned cleanup, including exceptional paths.
		$wpdb = $original;
		remove_filter( 'query', $query_filter, PHP_INT_MAX );
		remove_filter( 'upload_dir', $storage_observer );
		remove_filter( 'get_attached_file', $photo_observer );
		remove_filter( 'pre_http_request', $http_observer );
		remove_action( 'free_library_author_created', $action_observer );
		remove_action( 'free_library_author_updated', $action_observer );
		if ( $actor instanceof Filecmd_Author_Alias_WPDB ) {
			$actor->author_read_fault = '';
			if ( true === Free_Library_Transaction_State::is_active( $actor ) ) {
				filecmd_assert( 0 === $actor->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Native custom slug actor cleanup failed.' );
			}
			$actor->close();
		}
		foreach ( $ids as $id ) {
			filecmd_assert( false !== $original->delete( $addresses, array( 'author_id' => $id ), array( '%d' ) ), 'Native custom slug cleanup could not remove its former addresses.' );
			filecmd_assert( false !== $original->delete( $aliases, array( 'author_id' => $id ), array( '%d' ) ) && 1 === $original->delete( $authors, array( 'id' => $id ), array( '%d' ) ), 'Native custom slug cleanup could not remove its exact owned rows.' );
			filecmd_assert( array() === filecmd_author_alias_image( $original, $aliases, $id ) && null === $original->get_var( $original->prepare( 'SELECT id FROM %i WHERE id = %d', $authors, $id ) ) && '' === $original->last_error, 'Native custom slug cleanup retained a seeded row.' );
		}
	}
}

/**
 * Construct the single-consumer real owner-lock instrumentation actor.
 *
 * @return wpdb Fresh native actor with no altered query acknowledgments.
 */
function filecmd_author_alias_actor(): wpdb {
	return new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
		/**
		 * Exact prepared author-row selector prefix.
		 *
		 * @var string
		 */
		public string $alias_lock_prefix = '';
		/**
		 * Owned private barrier directory.
		 *
		 * @var string
		 */
		public string $alias_barrier = '';
		/**
		 * One shared coordinator deadline.
		 *
		 * @var float
		 */
		public float $alias_deadline = 0.0;
		/**
		 * Whether this is the designated first lock owner.
		 *
		 * @var bool
		 */
		public bool $alias_pause = false;
		/**
		 * Whether the first successful owner lock was observed.
		 *
		 * @var bool
		 */
		private bool $alias_lock_seen = false;

		/**
		 * Pause only after parent::query consumed the exact real owner lock.
		 *
		 * @param string $query Actual native SQL, never reported or persisted.
		 * @return int|bool Original native acknowledgment.
		 */
		public function query( $query ) {
			$result = parent::query( $query );
			if ( $this->alias_pause && ! $this->alias_lock_seen && 1 === $result && '' === $this->last_error && '' !== $this->alias_lock_prefix && str_starts_with( $query, $this->alias_lock_prefix ) && str_ends_with( $query, ' LIMIT 2 FOR UPDATE' ) ) {
				$this->alias_lock_seen = true;
				// No SQL or wpdb field mutation occurs between this consumed lock and release.
				filecmd_author_alias_marker( $this->alias_barrier, 'lock-held', '1' );
				while ( ! file_exists( $this->alias_barrier . '/release' ) && microtime( true ) < $this->alias_deadline ) {
					usleep( 10000 );
				}
				filecmd_assert( file_exists( $this->alias_barrier . '/release' ) && microtime( true ) < $this->alias_deadline, 'Alias lock release deadline expired.' );
			}
			return $result;
		}
	};
}

/**
 * Admit the actual native integer/string identity without coercive forms.
 *
 * @param mixed $value Raw native value.
 * @return int Positive canonical identity, or zero.
 */
function filecmd_author_alias_native_id( $value ): int {
	if ( is_int( $value ) ) {
		return $value > 0 ? $value : 0;
	}
	return is_string( $value ) && 1 === preg_match( '/\A[1-9][0-9]*\z/', $value ) && (string) (int) $value === $value ? (int) $value : 0;
}

/**
 * Publish only a closed private coordination marker with atomic visibility.
 *
 * @param string $directory Owned mode-0700 directory.
 * @param string $name Closed marker name.
 * @param string $value Finite coordination value, never returned in receipts.
 * @return void
 */
function filecmd_author_alias_marker( string $directory, string $name, string $value ): void {
	filecmd_assert( in_array( $name, array( 'deadline', 'connection-0', 'connection-1', 'lock-held', 'release' ), true ), 'Unknown alias marker.' );
	$target = $directory . '/' . $name;
	filecmd_assert( strlen( $value ) === file_put_contents( $target . '.tmp', $value, LOCK_EX ) && chmod( $target . '.tmp', 0600 ) && rename( $target . '.tmp', $target ), 'Alias marker publication failed.' );
}

/**
 * Execute exactly one append in a pre-existing disposable worker installation.
 *
 * @return array<string,bool> Finite result flags without native identities.
 */
function filecmd_author_alias_child_main(): array {
	global $wpdb;
	filecmd_assert( '1' === (string) getenv( 'FILECMD_REHEARSAL_WORKER' ), 'Alias child requires worker mode.' );
	$raw = getenv( 'FILECMD_REHEARSAL_ALIAS_PAYLOAD' );
	filecmd_assert( is_string( $raw ) && strlen( $raw ) < 4096, 'Alias child payload is unavailable.' );
	$payload = json_decode( $raw, true );
	filecmd_assert( is_array( $payload ) && array( 'author_id', 'slug', 'name', 'index', 'role', 'barrier' ) === array_keys( $payload ), 'Alias child payload has unexpected fields.' );
	filecmd_assert( is_int( $payload['author_id'] ) && $payload['author_id'] > 0 && is_string( $payload['slug'] ) && 1 === preg_match( '/\Aalias-race-[a-f0-9]{24}\z/', $payload['slug'] ), 'Alias child target is invalid.' );
	filecmd_assert( in_array( $payload['index'], array( 0, 1 ), true ) && in_array( $payload['role'], array( 'first', 'second' ), true ) && ( 0 === $payload['index'] ? 'Synthetic alpha alias' : 'Synthetic beta alias' ) === $payload['name'], 'Alias child role is invalid.' );
	$directory = $payload['barrier'];
	filecmd_assert( is_string( $directory ) && dirname( $directory ) === rtrim( sys_get_temp_dir(), DIRECTORY_SEPARATOR ) && 1 === preg_match( '/\Afree-library-author-alias-[a-f0-9]{24}\z/', basename( $directory ) ) && ! is_link( $directory ) && realpath( $directory ) === $directory && 0700 === ( fileperms( $directory ) & 0777 ), 'Alias child barrier is invalid.' );
	$deadline_text = file_get_contents( $directory . '/deadline' );
	filecmd_assert( is_string( $deadline_text ) && strlen( $deadline_text ) < 64 && 1 === preg_match( '/\A[0-9]+\.[0-9]+\z/', $deadline_text ), 'Alias child deadline is invalid.' );
	$deadline = (float) $deadline_text;
	filecmd_assert( microtime( true ) < $deadline && $deadline <= microtime( true ) + 30.0, 'Alias child deadline is unavailable.' );
	// These preconditions prevent the existing bootstrap's installation/user fallbacks.
	filecmd_assert( (bool) get_option( 'siteurl', false ) && 'no' === get_option( 'free_library_localization_migration_pending' ), 'Alias worker installation prerequisites are unavailable.' );
	foreach ( array( 'filecmd_admin', 'filecmd_owner', 'filecmd_generic' ) as $login ) {
		filecmd_assert( get_user_by( 'login', $login ) instanceof WP_User, 'Alias worker principal prerequisite is unavailable.' );
	}
	filecmd_bootstrap();
	$original = $wpdb;
	foreach ( array( filecmd_table( 'authors' ), filecmd_table( 'author_aliases' ) ) as $table ) {
		filecmd_assert( $table === $original->get_var( $original->prepare( 'SHOW TABLES LIKE %s', $original->esc_like( $table ) ) ) && '' === $original->last_error, 'Alias worker schema prerequisite is unavailable.' );
	}
	$actor = filecmd_author_alias_actor();
	try {
		$actor->set_prefix( $original->prefix );
		$actor->suppress_errors( true );
		filecmd_assert( false === Free_Library_Transaction_State::is_active( $actor ), 'Alias worker did not start idle.' );
		$connection = filecmd_author_alias_native_id( $actor->get_var( 'SELECT CONNECTION_ID()' ) );
		filecmd_assert( $connection > 0 && '' === $actor->last_error, 'Alias worker connection could not be captured.' );
		$actor->alias_lock_prefix = $actor->prepare( 'SELECT id, slug FROM %i WHERE id = %d AND slug = %s AND CONNECTION_ID() = %d AND CAST(@free_library_author_alias_owner AS BINARY) = CAST(', filecmd_table( 'authors' ), $payload['author_id'], $payload['slug'], $connection );
		$actor->alias_barrier     = $directory;
		$actor->alias_deadline    = $deadline;
		$actor->alias_pause       = 'first' === $payload['role'];
		filecmd_author_alias_marker( $directory, 'connection-' . $payload['index'], (string) $connection );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind only this fresh idle native actor for its owned alias worker call.
		$wpdb  = $actor;
		$alias = array(
			'name' => $payload['name'],
			'type' => 'pseudonym',
		);
		$saved = ( new Free_Library_Author_Service() )->append_author_alias( $payload['author_id'], $payload['slug'], $alias );
		filecmd_assert( is_array( $saved ) && ( $saved['id'] ?? null ) === $payload['author_id'] && ( $saved['slug'] ?? null ) === $payload['slug'] && true === ( $saved['created'] ?? null ) && ( $saved['alias'] ?? null ) === $alias && false === Free_Library_Transaction_State::is_active( $actor ), 'Alias worker append was not confirmed.' );
		return array(
			'passed'          => true,
			'created'         => true,
			'alias_confirmed' => true,
		);
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the captured bootstrap connection before closing its owned native actor.
		$wpdb = $original;
		filecmd_assert( true === $actor->close(), 'Alias worker native connection cleanup failed.' );
	}
}

/**
 * Launch only this checked-in bootstrap and the closed alias child mode.
 *
 * @param array<string,mixed> $payload Fixed synthetic target/role payload.
 * @return array<string,mixed> Owned native process and first observed exit code.
 */
function filecmd_author_alias_launch( array $payload ): array {
	$environment = getenv();
	filecmd_assert( is_array( $environment ), 'Alias worker environment is unavailable.' );
	$environment['FILECMD_REHEARSAL_CHILD_MODE'] = 'author_alias_append';
	$environment['FILECMD_REHEARSAL_WORKER']     = '1';
	$encoded                                     = wp_json_encode( $payload );
	filecmd_assert( is_string( $encoded ), 'Alias worker payload could not be encoded.' );
	$environment['FILECMD_REHEARSAL_ALIAS_PAYLOAD'] = $encoded;
	$entry = __DIR__ . '/file-command-rehearsal.php';
	filecmd_assert( is_file( $entry ) && is_readable( $entry ), 'Alias worker bootstrap is unavailable.' );
	$descriptors = array(
		0 => array( 'file', '/dev/null', 'r' ),
		1 => array( 'file', $payload['barrier'] . '/stdout-' . $payload['index'], 'w' ),
		2 => array( 'file', $payload['barrier'] . '/stderr-' . $payload['index'], 'w' ),
	);
	$process     = proc_open( array( PHP_BINARY, $entry ), $descriptors, $pipes, __DIR__, $environment, array( 'bypass_shell' => true ) );
	filecmd_assert( is_resource( $process ), 'Alias worker launch failed.' );
	return array(
		'process' => $process,
		'exit'    => null,
	);
}

/**
 * Retain the first native exit code, including on PHP 8.2 repeated status reads.
 *
 * @param array<string,mixed> $worker Owned direct-child handle/state.
 * @return bool Whether the native process still runs.
 */
function filecmd_author_alias_running( array &$worker ): bool {
	$status = proc_get_status( $worker['process'] );
	filecmd_assert( is_array( $status ) && is_bool( $status['running'] ?? null ), 'Alias worker status is unavailable.' );
	if ( ! $status['running'] && null === $worker['exit'] ) {
		$worker['exit']   = $status['exitcode'];
		$worker['signal'] = true === ( $status['signaled'] ?? false ) ? (int) ( $status['termsig'] ?? 0 ) : 0;
	}
	return $status['running'];
}

/**
 * Terminate/join this owned direct child only, with finite TERM/KILL phases.
 *
 * @param array<string,mixed> $worker Owned direct-child handle/state.
 * @return bool Whether exit and handle closure were proved.
 */
function filecmd_author_alias_join( array &$worker ): bool {
	foreach ( array( 15, 9 ) as $signal ) {
		if ( ! filecmd_author_alias_running( $worker ) ) {
			break;
		}
		if ( ! proc_terminate( $worker['process'], $signal ) && filecmd_author_alias_running( $worker ) ) {
			return false;
		}
		$deadline = microtime( true ) + 0.5;
		while ( filecmd_author_alias_running( $worker ) && microtime( true ) < $deadline ) {
			usleep( 10000 );
		}
	}
	if ( filecmd_author_alias_running( $worker ) ) {
		return false;
	}
	$closed = proc_close( $worker['process'] );
	return is_int( $closed ) && ( $closed >= 0 ? $closed === $worker['exit'] : ( -1 === $closed && ( ( is_int( $worker['exit'] ) && $worker['exit'] >= 0 ) || in_array( $worker['signal'] ?? 0, array( 15, 9 ), true ) ) ) );
}

/**
 * Read a single finite child result without forwarding native stdout/stderr.
 *
 * @param string $directory Owned private directory.
 * @param int    $index Closed worker index.
 * @return void
 */
function filecmd_author_alias_result( string $directory, int $index ): void {
	$path = $directory . '/stdout-' . $index;
	clearstatcache( true, $path );
	filecmd_assert( is_file( $path ) && filesize( $path ) > 0 && filesize( $path ) < 4096, 'Alias worker result is unavailable.' );
	$raw = file_get_contents( $path );
	filecmd_assert( is_string( $raw ), 'Alias worker result could not be read.' );
	$decoded = json_decode( trim( $raw ), true );
	filecmd_assert(
		array(
			'passed'          => true,
			'created'         => true,
			'alias_confirmed' => true,
		) === $decoded,
		'Alias worker did not report its finite successful result.'
	);
}

/**
 * Seed only one private synthetic author and the three prescribed alias rows.
 *
 * @param wpdb   $database Coordinator's independent native owner.
 * @param string $slug Closed synthetic slug.
 * @param int[]  $ids Exact seeded identities retained for finally cleanup.
 * @return int Native positive target identity.
 */
function filecmd_author_alias_seed( wpdb $database, string $slug, array &$ids ): int {
	filecmd_assert(
		1 === $database->insert(
			filecmd_table( 'authors' ),
			array(
				'name'          => 'Synthetic alias acceptance author',
				'slug'          => $slug,
				'author_type'   => 'custom',
				'bio'           => 'Private native fixture',
				'date_created'  => '2026-10-26 00:00:00',
				'date_modified' => '2026-10-26 00:00:00',
			),
			array( '%s', '%s', '%s', '%s', '%s', '%s' )
		) && '' === $database->last_error,
		'Alias acceptance author seed failed.'
	);
	$id    = filecmd_author_alias_native_id( $database->insert_id );
	$ids[] = $id;
	filecmd_assert( $id > 0, 'Alias acceptance seed identity is unavailable.' );
	foreach ( array( array( 'Existing name', 'legacy-v9' ), array( '', '' ), array( 'Existing name', 'other-kind' ) ) as $pair ) {
		filecmd_assert(
			1 === $database->insert(
				filecmd_table( 'author_aliases' ),
				array(
					'author_id'  => $id,
					'alias_name' => $pair[0],
					'type'       => $pair[1],
				),
				array( '%d', '%s', '%s' )
			) && '' === $database->last_error,
			'Alias acceptance preimage seed failed.'
		);
	}
	return $id;
}

/**
 * Delete and independently re-read only the exact privately seeded identities.
 *
 * @param wpdb  $database Coordinator native owner.
 * @param int[] $ids Exact seed identities.
 * @return bool Whether every seeded row was proved absent.
 */
function filecmd_author_alias_seed_cleanup( wpdb $database, array $ids ): bool {
	$clean = true;
	foreach ( $ids as $id ) {
		if ( $id <= 0 ) {
			$clean = false;
			continue;
		}
		$aliases_deleted = $database->delete( filecmd_table( 'author_aliases' ), array( 'author_id' => $id ), array( '%d' ) );
		$clean           = is_int( $aliases_deleted ) && '' === $database->last_error && $clean;
		$author_deleted  = $database->delete( filecmd_table( 'authors' ), array( 'id' => $id ), array( '%d' ) );
		$clean           = 1 === $author_deleted && '' === $database->last_error && $clean;
		$remaining       = $database->get_var( $database->prepare( 'SELECT COUNT(*) FROM %i WHERE author_id = %d', filecmd_table( 'author_aliases' ), $id ) );
		$clean           = in_array( $remaining, array( 0, '0' ), true ) && '' === $database->last_error && $clean;
		$remaining       = $database->get_var( $database->prepare( 'SELECT id FROM %i WHERE id = %d', filecmd_table( 'authors' ), $id ) );
		$clean           = null === $remaining && '' === $database->last_error && $clean;
	}
	return $clean;
}

/**
 * Remove only the closed marker/output file set in this owned private directory.
 *
 * @param string $directory Exact coordinator-created directory.
 * @return bool Whether all owned files and the directory were removed.
 */
function filecmd_author_alias_barrier_cleanup( string $directory ): bool {
	$allowed = array( 'deadline', 'connection-0', 'connection-1', 'lock-held', 'release', 'stdout-0', 'stderr-0', 'stdout-1', 'stderr-1' );
	foreach ( array( 'deadline', 'connection-0', 'connection-1', 'lock-held', 'release' ) as $marker ) {
		$allowed[] = $marker . '.tmp';
	}
	$entries = scandir( $directory );
	if ( ! is_array( $entries ) ) {
		return false;
	}
	$clean = true;
	foreach ( array_diff( $entries, array( '.', '..' ) ) as $entry ) {
		$path = $directory . '/' . $entry;
		if ( ! in_array( $entry, $allowed, true ) || is_link( $path ) || ! is_file( $path ) ) {
			$clean = false;
			continue;
		}
		$clean = unlink( $path ) && $clean;
	}
	if ( ! $clean || ! rmdir( $directory ) ) {
		return false;
	}
	clearstatcache( true, $directory );
	return ! is_dir( $directory );
}

/**
 * Prove one fixed first/second real owner-lock contention order.
 *
 * @param int $first Semantic alpha=0 or beta=1 lock owner.
 * @return array<string,int|bool> Bounded measured flags/counts only.
 */
function filecmd_author_alias_race( int $first ): array {
	global $wpdb;
	filecmd_assert( in_array( $first, array( 0, 1 ), true ), 'Unknown alias race order.' );
	$observer    = $wpdb;
	$directory   = sys_get_temp_dir() . '/free-library-author-alias-' . bin2hex( random_bytes( 12 ) );
	$old_umask   = umask( 0077 );
	$created_dir = false;
	$ids         = array();
	$workers     = array();
	$measurement = array();
	$prior       = $observer->suppress_errors( true );
	try {
		filecmd_assert( is_bool( $prior ) && false === Free_Library_Transaction_State::is_active( $observer ), 'Alias observer is not available and idle.' );
		$created_dir = mkdir( $directory, 0700 );
		filecmd_assert( $created_dir && 0700 === ( fileperms( $directory ) & 0777 ), 'Alias race private directory could not be created.' );
		$slug           = 'alias-race-' . bin2hex( random_bytes( 12 ) );
		$id             = filecmd_author_alias_seed( $observer, $slug, $ids );
		$before         = filecmd_author_alias_image( $observer, filecmd_table( 'author_aliases' ), $id );
		$primary_before = filecmd_row( filecmd_table( 'authors' ), $id );
		filecmd_assert( 3 === count( $before ), 'Alias race seed image is incomplete.' );
		$deadline = microtime( true ) + 30.0;
		filecmd_author_alias_marker( $directory, 'deadline', sprintf( '%.6F', $deadline ) );
		$names             = array( 'Synthetic alpha alias', 'Synthetic beta alias' );
		$second            = 1 - $first;
		$payload           = array(
			'author_id' => $id,
			'slug'      => $slug,
			'name'      => $names[ $first ],
			'index'     => $first,
			'role'      => 'first',
			'barrier'   => $directory,
		);
		$workers[ $first ] = filecmd_author_alias_launch( $payload );
		while ( ! file_exists( $directory . '/lock-held' ) && microtime( true ) < $deadline ) {
			filecmd_assert( filecmd_author_alias_running( $workers[ $first ] ), 'First alias worker exited before consuming its lock.' );
			usleep( 10000 );
		}
		filecmd_assert( file_exists( $directory . '/lock-held' ) && microtime( true ) < $deadline && filecmd_author_alias_running( $workers[ $first ] ), 'First alias lock was not consumed before the deadline.' );
		$payload['name']    = $names[ $second ];
		$payload['index']   = $second;
		$payload['role']    = 'second';
		$workers[ $second ] = filecmd_author_alias_launch( $payload );
		while ( ! file_exists( $directory . '/connection-' . $second ) && microtime( true ) < $deadline ) {
			filecmd_assert( filecmd_author_alias_running( $workers[ $first ] ) && filecmd_author_alias_running( $workers[ $second ] ), 'Alias worker exited before its connection witness.' );
			usleep( 10000 );
		}
		filecmd_assert( microtime( true ) < $deadline && file_exists( $directory . '/connection-' . $first ) && file_exists( $directory . '/connection-' . $second ), 'Alias connection witness deadline expired.' );
		$first_connection  = filecmd_author_alias_native_id( file_get_contents( $directory . '/connection-' . $first ) );
		$second_connection = filecmd_author_alias_native_id( file_get_contents( $directory . '/connection-' . $second ) );
		$own_connection    = filecmd_author_alias_native_id( $observer->get_var( 'SELECT CONNECTION_ID()' ) );
		filecmd_assert( $first_connection > 0 && $second_connection > 0 && $own_connection > 0 && $first_connection !== $second_connection && $first_connection !== $own_connection && $second_connection !== $own_connection && '' === $observer->last_error, 'Alias workers do not have independent native connections.' );
		$prefix  = $observer->prepare( 'SELECT id, slug FROM %i WHERE id = %d AND slug = %s AND CONNECTION_ID() = %d AND CAST(@free_library_author_alias_owner AS BINARY) = CAST(', filecmd_table( 'authors' ), $id, $slug, $second_connection );
		$witness = false;
		while ( microtime( true ) < $deadline ) {
			filecmd_assert( filecmd_author_alias_running( $workers[ $first ] ) && filecmd_author_alias_running( $workers[ $second ] ), 'Alias contention ended before its native witness.' );
			$rows = $observer->get_results( 'SHOW FULL PROCESSLIST', ARRAY_A );
			filecmd_assert( is_array( $rows ) && '' === $observer->last_error, 'Alias native contention observer is unavailable.' );
			foreach ( $rows as $row ) {
				if ( filecmd_author_alias_native_id( $row['Id'] ?? null ) === $second_connection && 'Query' === ( $row['Command'] ?? null ) && is_string( $row['Info'] ?? null ) && str_starts_with( $row['Info'], $prefix ) && str_ends_with( $row['Info'], ' LIMIT 2 FOR UPDATE' ) ) {
					$witness = true;
					break;
				}
			}
			unset( $rows, $row ); // Never persist or emit processlist SQL or its token.
			clearstatcache( true, $directory . '/stdout-' . $second );
			filecmd_assert( 0 === filesize( $directory . '/stdout-' . $second ) && ! file_exists( $directory . '/release' ), 'Second alias worker completed before the lock release.' );
			if ( $witness ) {
				break;
			}
			usleep( 10000 );
		}
		filecmd_assert( $witness && microtime( true ) < $deadline && filecmd_author_alias_running( $workers[ $first ] ), 'Actual alias owner-lock contention was not observed.' );
		filecmd_author_alias_marker( $directory, 'release', '1' );
		do {
			$running = false;
			foreach ( $workers as &$worker ) {
				$running = filecmd_author_alias_running( $worker ) || $running;
			}
			unset( $worker );
			if ( $running ) {
				usleep( 10000 );
			}
		} while ( $running && microtime( true ) < $deadline );
		filecmd_assert( ! $running && microtime( true ) < $deadline, 'Alias completion deadline expired.' );
		foreach ( $workers as $index => $worker ) {
			filecmd_assert( 0 === $worker['exit'], 'Alias worker failed instead of completing its append.' );
			filecmd_author_alias_result( $directory, $index );
		}
		$after = filecmd_author_alias_image( $observer, filecmd_table( 'author_aliases' ), $id );
		filecmd_assert( 5 === count( $after ) && array_slice( $after, 0, 3 ) === $before && array( $names[ $first ], $names[ $second ] ) === array_column( array_slice( $after, 3 ), 'alias_name' ) && array( 'pseudonym', 'pseudonym' ) === array_column( array_slice( $after, 3 ), 'type' ), 'Concurrent appends did not preserve every original native row and both exact new aliases.' );
		foreach ( $after as $row ) {
			filecmd_assert( filecmd_author_alias_native_id( $row['author_id'] ) === $id, 'Concurrent alias row ownership changed.' );
		}
		filecmd_assert( filecmd_row( filecmd_table( 'authors' ), $id ) === $primary_before, 'Concurrent aliases changed primary author fields.' );
		$measurement = array(
			'passed'                   => true,
			'workers'                  => 2,
			'created'                  => 2,
			'lock_contention_observed' => $witness,
			'original_rows_preserved'  => 3,
			'appended_rows'            => 2,
			'primary_unchanged'        => true,
		);
	} finally {
		$stopped = true;
		foreach ( $workers as &$worker ) {
			try {
				$stopped = filecmd_author_alias_join( $worker ) && $stopped;
			} catch ( Throwable $error ) {
				$stopped = false;
			}
		}
		unset( $worker );
		$clean = $stopped;
		if ( $stopped ) {
			$clean = ( ! $created_dir || filecmd_author_alias_barrier_cleanup( $directory ) ) && $clean;
			$clean = filecmd_author_alias_seed_cleanup( $observer, $ids ) && $clean;
		}
		$restored = $observer->suppress_errors( $prior );
		umask( $old_umask );
		filecmd_assert( $stopped && $clean && is_bool( $restored ), 'Alias race direct-child or seeded-resource cleanup could not be proved.' );
	}
	$measurement['children_joined']  = count( $workers );
	$measurement['cleanup_verified'] = true;
	return $measurement;
}

/**
 * Prove actual WordPress JSON/body precedence and URI-bound alias targeting.
 *
 * @param array<string,int> $users Existing administrator and generic principals.
 * @return array<string,int|bool> Finite REST and native-preservation measurements.
 */
function filecmd_author_alias_rest_cases( array $users ): array {
	global $wpdb;
	$database  = $wpdb;
	$principal = get_current_user_id();
	$ids       = array();
	try {
		$server = rest_get_server();
		$route  = '/free-library/v1/authors/(?P<slug>[^/]+)/aliases';
		if ( ! isset( $server->get_routes()[ $route ] ) ) {
			filecmd_assert( class_exists( 'Free_Library_REST_Authors_Controller' ), 'Native author REST controller is unavailable.' );
			( new Free_Library_REST_Authors_Controller() )->register_routes();
		}
		filecmd_assert( isset( $server->get_routes()[ $route ] ), 'Native author alias REST route is unavailable.' );
		$nonce    = bin2hex( random_bytes( 12 ) );
		$slug_a   = 'alias-rest-' . $nonce . '-a';
		$slug_b   = 'alias-rest-' . $nonce . '-b';
		$id_a     = filecmd_author_alias_seed( $database, $slug_a, $ids );
		$id_b     = filecmd_author_alias_seed( $database, $slug_b, $ids );
		$aliases  = filecmd_table( 'author_aliases' );
		$before_a = filecmd_author_alias_image( $database, $aliases, $id_a );
		$before_b = filecmd_author_alias_image( $database, $aliases, $id_b );
		filecmd_assert( 3 === count( $before_a ) && 3 === count( $before_b ), 'Native alias REST seed images are incomplete.' );
		$primary_a = filecmd_row( filecmd_table( 'authors' ), $id_a );
		$primary_b = filecmd_row( filecmd_table( 'authors' ), $id_b );
		wp_set_current_user( $users['admin'] );
		$request = new WP_REST_Request( 'POST', '/free-library/v1/authors/' . $slug_a . '/aliases' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'expected_user_id' => $users['generic'],
					'author_id'        => $id_a,
					'slug'             => $slug_b,
					'alias'            => array( 'name' => 'Wrong actor alias' ),
				)
			)
		);
		$response = rest_do_request( $request );
		filecmd_assert( get_current_user_id() === $users['admin'] && $users['admin'] !== $users['generic'] && $response instanceof WP_REST_Response && 403 === $response->get_status() && 'rest_author_alias_principal_changed' === ( $response->get_data()['code'] ?? null ), 'Native authorized actor mismatch did not return the finite403.' );
		filecmd_assert( filecmd_author_alias_image( $database, $aliases, $id_a ) === $before_a && filecmd_author_alias_image( $database, $aliases, $id_b ) === $before_b && filecmd_row( filecmd_table( 'authors' ), $id_a ) === $primary_a && filecmd_row( filecmd_table( 'authors' ), $id_b ) === $primary_b, 'Native actor binding refusal changed an alias or primary image.' );
		$alias   = array(
			'name' => 'Synthetic REST alias',
			'type' => 'pseudonym',
		);
		$request = new WP_REST_Request( 'POST', '/free-library/v1/authors/' . $slug_a . '/aliases' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'expected_user_id' => get_current_user_id(),
					'author_id'        => (string) $id_a,
					'slug'             => $slug_b,
					'alias'            => $alias,
				)
			)
		);
		$request->set_url_params( array( 'slug' => $slug_a ) );
		$response = rest_do_request( $request );
		filecmd_assert( $request->get_param( 'slug' ) === $slug_b && ( $request->get_url_params()['slug'] ?? null ) === $slug_a, 'Native WordPress JSON/URL precedence was not exercised.' );
		filecmd_assert( $response instanceof WP_REST_Response && 200 === $response->get_status(), 'Native URI-bound alias addition was not confirmed.' );
		$body = $response->get_data();
		filecmd_assert( is_array( $body ) && array( 'author', 'alias', 'created' ) === array_keys( $body ) && is_array( $body['author'] ) && filecmd_author_alias_native_id( $body['author']['id'] ?? null ) === $id_a && ( $body['author']['slug'] ?? null ) === $slug_a && $alias === $body['alias'] && true === $body['created'], 'Native alias REST response contract is incomplete.' );
		$after_a = filecmd_author_alias_image( $database, $aliases, $id_a );
		filecmd_assert( 4 === count( $after_a ) && array_slice( $after_a, 0, 3 ) === $before_a && $alias['name'] === $after_a[3]['alias_name'] && $alias['type'] === $after_a[3]['type'] && filecmd_author_alias_native_id( $after_a[3]['author_id'] ) === $id_a && filecmd_author_alias_image( $database, $aliases, $id_b ) === $before_b, 'Native body slug redirected an append or lost exact alias preimages.' );
		filecmd_assert( filecmd_row( filecmd_table( 'authors' ), $id_a ) === $primary_a && filecmd_row( filecmd_table( 'authors' ), $id_b ) === $primary_b, 'Native alias REST addition changed primary author fields.' );

		$request = new WP_REST_Request( 'POST', '/free-library/v1/authors/' . $slug_a . '/aliases' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'expected_user_id' => get_current_user_id(),
					'author_id'        => $id_b,
					'slug'             => $slug_b,
					'alias'            => array( 'name' => 'Must not append' ),
				)
			)
		);
		$request->set_url_params( array( 'slug' => $slug_a ) );
		$response = rest_do_request( $request );
		filecmd_assert( $request->get_param( 'slug' ) === $slug_b && ( $request->get_url_params()['slug'] ?? null ) === $slug_a && $response instanceof WP_REST_Response && 409 === $response->get_status() && 'rest_author_alias_target_changed' === ( $response->get_data()['code'] ?? null ), 'Native URI/body identity mismatch did not return the finite409.' );
		filecmd_assert( filecmd_author_alias_image( $database, $aliases, $id_a ) === $after_a && filecmd_author_alias_image( $database, $aliases, $id_b ) === $before_b && filecmd_row( filecmd_table( 'authors' ), $id_a ) === $primary_a && filecmd_row( filecmd_table( 'authors' ), $id_b ) === $primary_b, 'Native identity conflict changed an alias or primary image.' );

		wp_set_current_user( $users['generic'] );
		$request = new WP_REST_Request( 'POST', '/free-library/v1/authors/' . $slug_a . '/aliases' );
		$request->set_header( 'Content-Type', 'application/json' );
		$request->set_body(
			wp_json_encode(
				array(
					'expected_user_id' => get_current_user_id(),
					'author_id'        => $id_a,
					'alias'            => array( 'name' => 'Denied alias' ),
				)
			)
		);
		$response = rest_do_request( $request );
		filecmd_assert( $response instanceof WP_REST_Response && 403 === $response->get_status(), 'Native subscriber alias addition was not denied.' );
		filecmd_assert( filecmd_author_alias_image( $database, $aliases, $id_a ) === $after_a && filecmd_author_alias_image( $database, $aliases, $id_b ) === $before_b && filecmd_row( filecmd_table( 'authors' ), $id_a ) === $primary_a && filecmd_row( filecmd_table( 'authors' ), $id_b ) === $primary_b, 'Native subscriber denial changed an alias or primary image.' );
	} finally {
		wp_set_current_user( $principal );

		$restored = get_current_user_id() === $principal;
		$cleaned  = filecmd_author_alias_seed_cleanup( $database, $ids );
		filecmd_assert( $restored && $cleaned, 'Native alias REST principal or seed cleanup could not be proved.' );
	}
	return array(
		'passed'                  => true,
		'uri_body_targeting'      => 1,
		'identity_conflict'       => 1,
		'principal_mismatch'      => 1,
		'subscriber_denial'       => 1,
		'original_rows_preserved' => 6,
		'primary_unchanged'       => true,
		'cleanup_verified'        => true,
	);
}
