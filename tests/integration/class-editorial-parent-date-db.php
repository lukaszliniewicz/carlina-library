<?php
/**
 * Native parent-date completion and caller ownership rehearsal.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- This selected fixture keeps its observer and finite protocol together.
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- The disposable wpdb observer is restored on every exit.

/** Observe only the existing parent sorting-date effect. */
final class Editorial_Parent_Date_DB extends wpdb {

	/**
	 * Selected fault mode.
	 *
	 * @var string
	 */
	public string $fault = '';
	/**
	 * Parent row targeted by this case.
	 *
	 * @var int
	 */
	public int $parent_id = 0;
	/**
	 * Selected sorting-date updates.
	 *
	 * @var int
	 */
	public int $sort_updates = 0;
	/**
	 * Selected sorting classification reads.
	 *
	 * @var int
	 */
	public int $sort_reads = 0;
	/**
	 * Final metadata reads after the selected sorting boundary.
	 *
	 * @var int
	 */
	public int $tail_reads = 0;
	/**
	 * Transaction controls after the selected date boundary.
	 *
	 * @var string[]
	 */
	public array $controls = array();
	/**
	 * Throw instead of sending the selected rollback.
	 *
	 * @var bool
	 */
	public bool $throw_rollback = false;

	/**
	 * Execute native SQL except the admitted finite fault.
	 *
	 * @param string $query Native SQL.
	 * @return int|bool|string Native result or deliberately malformed result.
	 * @throws RuntimeException For a selected database/rollback fault.
	 */
	public function query( $query ) {
		$sql = trim( (string) $query );
		if ( $this->sort_reads > 0 && preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)\b/', $sql ) ) {
			$this->controls[] = $sql;
			if ( $this->throw_rollback && str_starts_with( $sql, 'ROLLBACK' ) ) {
				throw new RuntimeException( 'Synthetic parent-date rollback failure.' );
			}
		}
		if ( str_starts_with( $sql, 'SELECT t.logical_archetype' ) ) {
			++$this->sort_reads;
			if ( 'read-diagnostic' === $this->fault ) {
				$this->last_result = array();
				$this->last_error  = 'Synthetic diagnostic at the selected parent-date read.';
				return false;
			}
		}
		if ( $this->sort_reads > 0 && str_starts_with( $sql, 'SELECT title, item_author' ) ) {
			++$this->tail_reads;
		}
		$is_parent_update = str_starts_with( $sql, 'UPDATE ' )
			&& str_contains( $sql, 'free_library_items' )
			&& preg_match( '/WHERE\s+`?id`?\s*=\s*\'?' . $this->parent_id . '\'?\s*$/', $sql )
			&& str_contains( $sql, '`date_created`' );
		if ( $is_parent_update ) {
			++$this->sort_updates;
			if ( 'false' === $this->fault ) {
				$this->last_error = '';
				return false;
			}
			if ( 'throw' === $this->fault ) {
				throw new RuntimeException( 'Synthetic parent-date write failure.' );
			}
			$result = parent::query( $query );
			if ( 'zero' === $this->fault ) {
				// The first native write prepares the exact tuple; the tested native
				// statement then observes a genuine unchanged-row result.
				$result = parent::query( $query );
				editorial_rehearsal_assert( 0 === $result, 'Native unchanged parent-date result was not zero.' );
			} elseif ( 'diagnostic' === $this->fault ) {
				$this->last_error = 'Synthetic diagnostic after a real parent-date write.';
			} elseif ( 'malformed' === $this->fault ) {
				return '1';
			}
			return $result;
		}
		$is_readback = str_starts_with( $sql, 'SELECT date_created, date_modified FROM' );
		if ( $is_readback && 'readback-missing' === $this->fault ) {
			$this->last_result = array();
			$this->last_error  = '';
			return 0;
		}
		return parent::query( $query );
	}
}

/**
 * Exercise actual saves and hierarchy callers with independent row observation.
 *
 * @param array<string,int> $users Disposable principals.
 * @return array<string,int|bool> Finite local measurements.
 */
function editorial_rehearsal_parent_dates( array $users ): array {
	global $wpdb;
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$items         = editorial_rehearsal_table( 'items' );
	$parent_fields = array(
		'date_display',
		'date_start',
		'date_end',
		'publisher',
	);
	$legacy_parent_fields = array( 'publisher_name', 'book_publication_date', 'book_publisher' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh schema proof selects only intentional historical witnesses in this disposable fixture.
	$parent_columns = $original->get_col( $original->prepare( 'SELECT COLUMN_NAME FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = %s AND TABLE_NAME = %s', DB_NAME, $items ) );
	editorial_rehearsal_assert( is_array( $parent_columns ) && '' === $original->last_error, 'Parent-date witness schema could not be proved.' );
	$present_legacy_fields = array_values( array_intersect( $legacy_parent_fields, $parent_columns ) );
	editorial_rehearsal_assert( array() === $present_legacy_fields || $legacy_parent_fields === $present_legacy_fields, 'Parent-date witness found partial historical metadata storage.' );
	$parent_fields = array_merge( $parent_fields, $present_legacy_fields );
	$upload_root   = sys_get_temp_dir() . '/fl-parent-dates-' . bin2hex( random_bytes( 8 ) );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only this random disposable fixture root.
	editorial_rehearsal_assert( mkdir( $upload_root, 0700 ), 'Parent-date upload root could not be created.' );
	$uploads         = static function ( array $value ) use ( $upload_root ): array {
		$value['basedir'] = $upload_root;
		$value['path']    = $upload_root;
		$value['baseurl'] = 'https://editorial-command-rehearsal.invalid/parent-dates';
		$value['url']     = $value['baseurl'];
		$value['subdir']  = '';
		$value['error']   = false;
		return $value;
	};
	$read_on         = static function ( $connection, int $id ) use ( $items ): array {
		$row = $connection->get_row(
			$connection->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $id ),
			ARRAY_A
		);
		editorial_rehearsal_assert(
			is_array( $row ) && '' === $connection->last_error,
			'Independent parent-date observation failed.'
		);
		return $row;
	};
	$read            = static function ( int $id ) use ( $read_on, $original ): array {
		return $read_on( $original, $id );
	};
	$read_references = static function ( $connection, int $parent_id ): array {
		$rows = $connection->get_results(
			$connection->prepare(
				'SELECT child_item_id, menu_order FROM %i WHERE parent_item_id = %d '
				. "AND relation_type = 'reference' ORDER BY menu_order ASC, id ASC",
				editorial_rehearsal_table( 'item_relations' ),
				$parent_id
			),
			ARRAY_A
		);
		editorial_rehearsal_assert(
			is_array( $rows ) && '' === $connection->last_error,
			'Independent parent-date reference observation failed.'
		);
		return array_map( static fn( $row ) => (int) $row['child_item_id'], $rows );
	};
	$parent_tuple    = static function ( array $row ) use ( $parent_fields ): array {
		$tuple = array();
		foreach ( $parent_fields as $field ) {
			$tuple[ $field ] = $row[ $field ] ?? null;
		}
		return $tuple;
	};
	$cases           = 0;
	$protocol        = array();
	$sort_modes      = array(
		'healthy',
		'zero',
		'false',
		'throw',
		'diagnostic',
		'malformed',
		'read-diagnostic',
		'readback-missing',
	);
	foreach ( array( 'ordinary', 'borrowed' ) as $route ) {
		foreach ( $sort_modes as $mode ) {
			$protocol[] = array( $route, $mode );
		}
	}
	foreach ( array( 'false', 'diagnostic', 'throw', 'rollback-throw' ) as $mode ) {
		$protocol[] = array( 'staged', $mode );
	}
	add_filter( 'upload_dir', $uploads, 100 );
	try {
		wp_set_current_user( $users['admin'] );
		$writer    = new Free_Library_Item_Write_Service();
		$structure = new Free_Library_Structure_Service();
		// Retained public save triggers for parent sorting dates.
		foreach ( array( 'unchanged-parent', 'detach', 'non-container', 'create' ) as $control ) {
			$GLOBALS['wpdb'] = $original;
			$parent          = editorial_rehearsal_item( 'date-control-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
			$child           = editorial_rehearsal_item( 'date-control-child-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
			$child_type      = editorial_rehearsal_item_type( $child, 'book' );
			$term            = editorial_rehearsal_item_type(
				$parent,
				'non-container' === $control ? 'book' : 'parent-date-container'
			);
			$original->update(
				editorial_rehearsal_table( 'terms' ),
				array( 'logical_archetype' => 'non-container' === $control ? 'content' : 'container' ),
				array( 'term_id' => $term )
			);
			if ( in_array( $control, array( 'unchanged-parent', 'detach' ), true ) ) {
				$original->update(
					$items,
					array( 'parent_id' => $parent ),
					array( 'id' => $child )
				);
			}
			$parent_before = $read( $parent );
			$db            = new Editorial_Parent_Date_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$db->set_prefix( $original->prefix );
			$db->parent_id = $parent;
			$db->fault     = 'throw';
			try {
				$GLOBALS['wpdb'] = $db;
				if ( 'create' === $control ) {
					$db->fault = '';
					$result    = $writer->create_item(
						array(
							'parent_id' => $parent,
							'title'     => 'New dated child',
						)
					);
				} else {
					$result = $writer->update_item(
						$child,
						array(
							'parent_id' => 'detach' === $control ? 0 : $parent,
							'title'     => 'Retained date trigger',
						)
					);
				}
				editorial_rehearsal_assert(
					! is_wp_error( $result ) && is_int( $result ) && $result > 0,
					$control . ' rejected a retained trigger.'
				);
				if ( 'create' === $control ) {
					editorial_rehearsal_assert(
						1 === $db->sort_reads && 1 === $db->sort_updates
						&& (string) $parent === $read( $result )['parent_id']
						&& $parent_before['date_created'] !== $read( $parent )['date_created'],
						'Create did not refresh the new parent.'
					);
				} else {
					editorial_rehearsal_assert(
						( 'non-container' === $control ? 1 : 0 ) === $db->sort_reads
						&& 0 === $db->sort_updates
						&& $parent_before === $read( $parent ),
						$control . ' changed an unrelated parent tuple or publisher.'
					);
				}
				++$cases;
			} finally {
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}
		foreach ( $protocol as list( $route, $mode ) ) {
			$GLOBALS['wpdb'] = $original;
			$parent          = editorial_rehearsal_item( 'parent-date-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
			$child           = editorial_rehearsal_item( 'child-date-' . bin2hex( random_bytes( 6 ) ), $users['admin'] );
			$term            = editorial_rehearsal_item_type( $parent, 'parent-date-container' );
			$original->update( editorial_rehearsal_table( 'terms' ), array( 'logical_archetype' => 'container' ), array( 'term_id' => $term ) );
			$parent_before = $read( $parent );
			$child_before  = $read( $child );
			$db            = new Editorial_Parent_Date_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$db->set_prefix( $original->prefix );
			$db->parent_id      = $parent;
			$db->fault          = 'rollback-throw' === $mode ? 'false' : $mode;
			$db->throw_rollback = 'rollback-throw' === $mode;
			$payload            = array(
				'parent_id' => $parent,
				'title'     => 'Parent-date child changed',
			);
			$staged_file        = '';
			if ( 'staged' === $route ) {
				$directory = $upload_root . '/free-library/temp';
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Create only the staged directory under the owned fixture root.
				editorial_rehearsal_assert( is_dir( $directory ) || mkdir( $directory, 0700, true ), 'Parent-date staging directory failed.' );
				$payload['thumbnail_path'] = 'temp/date-' . bin2hex( random_bytes( 6 ) ) . '.png';
				$staged_file               = $upload_root . '/free-library/' . $payload['thumbnail_path'];
				// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Fixed synthetic backend PNG, without a rendered-image claim.
				$bytes = base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+ip1sAAAAASUVORK5CYII=', true );
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents -- Write fixed bytes only in the private disposable fixture root.
				editorial_rehearsal_assert( is_string( $bytes ) && strlen( $bytes ) === file_put_contents( $staged_file, $bytes ), 'Parent-date staged bytes failed.' );
			}
			try {
				if ( 'borrowed' === $route ) {
					editorial_rehearsal_assert( false !== $db->query( 'START TRANSACTION' ), 'Parent-date borrowed transaction failed.' );
				} elseif ( 'staged' === $route && 'false' === $mode ) {
					editorial_rehearsal_assert( false !== $db->query( 'SET SESSION completion_type = CHAIN' ), 'Parent-date chain fixture failed.' );
				}
				$GLOBALS['wpdb'] = $db;
				$cache_calls     = 0;
				$cache_filter    = static function ( $value ) use ( &$cache_calls, $db ) {
					if ( $db->sort_reads > 0 ) {
						++$cache_calls;
					}
					return $value;
				};
				add_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter );
				try {
					$result = $writer->update_item( $child, $payload );
				} finally {
					remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter );
				}
				$label  = 'sorting/' . $route . '/' . $mode;
				$failed = ! in_array( $mode, array( 'healthy', 'zero' ), true );
				editorial_rehearsal_assert(
					1 === $db->sort_reads,
					$label . ' did not reach exactly one selected date read.'
				);
				editorial_rehearsal_assert(
					( 'read-diagnostic' === $mode ? 0 : 1 ) === $db->sort_updates,
					$label . ' missed or repeated its date write.'
				);
				if ( $failed ) {
					editorial_rehearsal_assert(
						array(
							'error_code' => 'item_parent_dates_failed',
							'status'     => 500,
						) === editorial_rehearsal_error( $result ),
						$label . ' did not propagate required parent-date failure.'
					);
					$cache_deferred = 'borrowed' === $route || 'rollback-throw' === $mode;
					editorial_rehearsal_assert(
						$cache_deferred
							? 0 === $cache_calls && 'unverified' === ( $result->get_error_data()['cache_invalidation'] ?? null )
							: $cache_calls > 0,
						$label . ' did not match cache invalidation to transaction ownership.'
					);
					editorial_rehearsal_assert( 0 === $db->tail_reads, $label . ' continued after sorting-date failure.' );
				} else {
					editorial_rehearsal_assert( $child === $result, $label . ' rejected healthy completion.' );
				}
				$active = Free_Library_Transaction_State::is_active( $db );
				editorial_rehearsal_assert( ( 'borrowed' === $route || 'rollback-throw' === $mode ) === $active, $label . ' changed caller ownership.' );
				$parent_after = $read( $parent );
				$child_after  = $read( $child );
				if ( 'borrowed' === $route || 'staged' === $route ) {
					editorial_rehearsal_assert( $child_before === $child_after && $parent_before === $parent_after, $label . ' committed or retained owned child/parent changes.' );
				} else {
					editorial_rehearsal_assert( $payload['title'] === $child_after['title'], $label . ' lost established earlier child metadata.' );
					if ( in_array( $mode, array( 'false', 'throw', 'read-diagnostic' ), true ) ) {
						editorial_rehearsal_assert( $parent_before === $parent_after, $label . ' changed a parent before a refused write.' );
					} else {
						editorial_rehearsal_assert( $parent_after['date_created'] !== $parent_before['date_created'] && $parent_after['date_created'] === $parent_after['date_modified'], $label . ' lost the native sorting tuple.' );
					}
				}
				if ( 'staged' === $route ) {
					editorial_rehearsal_assert( array( 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $db->controls, $label . ' did not retain its explicit rollback contract.' );
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_read_file_exists -- Read only the fixed staged source within the owned fixture root.
					editorial_rehearsal_assert( is_file( $staged_file ), $label . ' consumed its retry bytes.' );
				} elseif ( $failed ) {
					editorial_rehearsal_assert(
						array() === $db->controls,
						$label . ' added sorting-helper transaction controls.'
					);
				}
				++$cases;
			} finally {
				$db->throw_rollback = false;
				if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
					$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				}
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}
		$parent_metadata = array(
			'date_display'          => 'Parent course date label',
			'date_start'            => '1999-01-02 03:04:05',
			'date_end'              => '2000-02-03 04:05:06',
			'publisher'             => 'Canonical parent publisher',
		);
		$legacy_parent_metadata = array(
			'publisher_name'        => 'Legacy publisher-name witness',
			'book_publication_date' => '2001-02-03',
			'book_publisher'        => '2003-04-05',
		);
		$parent_metadata        = array_merge( $parent_metadata, array_intersect_key( $legacy_parent_metadata, array_fill_keys( $present_legacy_fields, true ) ) );
		foreach ( array( 'course', 'non-course' ) as $parent_kind ) {
			foreach ( array( 'ordinary', 'borrowed' ) as $route ) {
				$GLOBALS['wpdb'] = $original;
				$parent          = editorial_rehearsal_item(
					'explicit-parent-date-' . bin2hex( random_bytes( 6 ) ),
					$users['admin']
				);
				$parent_slug     = 'course' === $parent_kind ? 'course' : 'book';
				$parent_term     = editorial_rehearsal_item_type( $parent, $parent_slug );
				$original->update(
					editorial_rehearsal_table( 'terms' ),
					array( 'logical_archetype' => 'course' === $parent_kind ? 'container' : 'content' ),
					array( 'term_id' => $parent_term )
				);
				$parent_update = $original->update( $items, $parent_metadata, array( 'id' => $parent ) );
				editorial_rehearsal_assert(
					1 === $parent_update,
					'Parent date witnesses could not be seeded.'
				);
				$parent_before_full = $read( $parent );
				$parent_before      = $parent_tuple( $parent_before_full );
				editorial_rehearsal_assert(
					$parent_metadata === $parent_before,
					'Selected parent date witnesses were not seeded exactly.'
				);
				$child_specs    = array(
					array(
						'stored_date'  => '1990-01-02',
						'submitted'    => '2001-02-03',
						'expected'     => '2001-02-03',
						'date_end'     => '2035-06-07',
						'expected_end' => '2035-06-07 00:00:00',
					),
					array(
						'stored_date' => '1991-02-03',
						'submitted'   => '2024-05-06',
						'expected'    => '2024-05-06',
					),
					array(
						'stored_date' => '1988-06-07',
						'expected'    => '1988-06-07',
					),
					array(
						'stored_date' => '1989-07-08',
						'submitted'   => null,
						'expected'    => '1989-07-08',
					),
					array(
						'stored_date' => '1992-08-09',
						'submitted'   => '',
						'expected'    => '',
					),
				);
				$child_payloads = array();
				$child_ids      = array();
				$child_before   = array();
				foreach ( $child_specs as $index => $spec ) {
					$child_id         = editorial_rehearsal_item(
						'explicit-date-child-' . bin2hex( random_bytes( 6 ) ),
						$users['admin']
					);
					$child_type       = editorial_rehearsal_item_type( $child_id, 'book' );
					$child_seed       = $original->update(
						$items,
						array(
							'parent_id'    => $parent,
							'date_display' => $spec['stored_date'],
						),
						array( 'id' => $child_id )
					);
					$child_before_row = $read( $child_id );
					editorial_rehearsal_assert( 1 === $child_seed, 'Child date witness could not be seeded.' );
					editorial_rehearsal_assert(
						$spec['stored_date'] === $child_before_row['date_display'],
						'Child canonical date witness was not seeded exactly.'
					);
					$child_ids[]    = $child_id;
					$child_before[] = $child_before_row;
					$child_payload  = array(
						'id'           => $child_id,
						'title'        => 'Explicit canonical child ' . $index,
						'type_term_id' => $child_type,
					);
					if ( array_key_exists( 'submitted', $spec ) ) {
						$child_payload['date_display'] = $spec['submitted'];
					}
					if ( array_key_exists( 'date_end', $spec ) ) {
						$child_payload['date_end'] = $spec['date_end'];
					}
					$child_payloads[] = $child_payload;
				}
				$references_before = $read_references( $original, $parent );
				editorial_rehearsal_assert(
					array() === $references_before,
					'New parent unexpectedly began with references.'
				);
				$db = new Editorial_Parent_Date_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
				$db->set_prefix( $original->prefix );
				$db->parent_id = $parent;
				try {
					if ( 'borrowed' === $route ) {
						editorial_rehearsal_assert(
							false !== $db->query( 'START TRANSACTION' ),
							'Borrowed explicit-date transaction failed.'
						);
					}
					$GLOBALS['wpdb'] = $db;
					$result          = $structure->update_structure(
						$parent,
						array(
							'children'   => $child_payloads,
							'references' => $child_ids,
						),
						array( 'write_service' => $writer )
					);
					$label           = $parent_kind . '/' . $route;
					editorial_rehearsal_assert(
						true === $result,
						$label . ' did not complete canonical child and reference work.'
					);
					editorial_rehearsal_assert(
						0 === $db->sort_reads && 0 === $db->sort_updates,
						$label . ' refreshed sorting dates despite retained child parents.'
					);
					$parent_during_full = $read_on( $db, $parent );
					$parent_during      = $parent_tuple( $parent_during_full );
					editorial_rehearsal_assert(
						$parent_before_full === $parent_during_full,
						$label . ' changed the parent row, revision, ownership or operational dates.'
					);
					editorial_rehearsal_assert(
						$parent_before === $parent_during,
						$label . ' changed canonical or legacy parent date/publisher bytes.'
					);
					if ( 'ordinary' === $route ) {
						foreach ( $child_payloads as $index => $child_payload ) {
							$child_after = $read( $child_ids[ $index ] );
							editorial_rehearsal_assert(
								$child_payload['title'] === $child_after['title'],
								$label . ' lost child title work.'
							);
							editorial_rehearsal_assert(
								$child_specs[ $index ]['expected'] === $child_after['date_display'],
								$label . ' did not persist the canonical child display date.'
							);
							if ( array_key_exists( 'expected_end', $child_specs[ $index ] ) ) {
								editorial_rehearsal_assert(
									$child_specs[ $index ]['expected_end'] === $child_after['date_end'],
									$label . ' did not preserve canonical child end-date forwarding.'
								);
							}
						}
						editorial_rehearsal_assert(
							$child_ids === $read_references( $original, $parent ),
							$label . ' did not complete ordered reference work.'
						);
						editorial_rehearsal_assert(
							$parent_before === $parent_tuple( $read( $parent ) ),
							$label . ' changed parent metadata after completion.'
						);
					} else {
						editorial_rehearsal_assert(
							true === Free_Library_Transaction_State::is_active( $db ),
							$label . ' ended its caller-owned transaction.'
						);
						editorial_rehearsal_assert(
							$references_before === $read_references( $original, $parent ),
							$label . ' exposed uncommitted references to another connection.'
						);
						editorial_rehearsal_assert(
							$child_ids === $read_references( $db, $parent ),
							$label . ' did not retain references inside the caller transaction.'
						);
						foreach ( $child_payloads as $index => $child_payload ) {
							$child_during = $read_on( $db, $child_ids[ $index ] );
							editorial_rehearsal_assert(
								$child_payload['title'] === $child_during['title'],
								$label . ' did not retain child title work inside the caller transaction.'
							);
							editorial_rehearsal_assert(
								$child_specs[ $index ]['expected'] === $child_during['date_display'],
								$label . ' did not retain canonical child date work inside the caller transaction.'
							);
							if ( array_key_exists( 'expected_end', $child_specs[ $index ] ) ) {
								editorial_rehearsal_assert(
									$child_specs[ $index ]['expected_end'] === $child_during['date_end'],
									$label . ' lost canonical child end-date forwarding inside the caller transaction.'
								);
							}
							$child_external = $read( $child_ids[ $index ] );
							editorial_rehearsal_assert(
								$child_before[ $index ] === $child_external,
								$label . ' exposed uncommitted child writes to another connection.'
							);
						}
						editorial_rehearsal_assert(
							false !== $db->query( 'ROLLBACK' ),
							$label . ' could not roll back caller-owned work.'
						);
						editorial_rehearsal_assert(
							false === Free_Library_Transaction_State::is_active( $db ),
							$label . ' retained a caller transaction after rollback.'
						);
						editorial_rehearsal_assert(
							$references_before === $read_references( $original, $parent ),
							$label . ' retained rolled-back references.'
						);
						foreach ( $child_ids as $index => $child_id ) {
							editorial_rehearsal_assert(
								$child_before[ $index ] === $read( $child_id ),
								$label . ' retained rolled-back child changes.'
							);
						}
						editorial_rehearsal_assert(
							$parent_before === $parent_tuple( $read( $parent ) ),
							$label . ' retained rolled-back parent metadata changes.'
						);
					}
					++$cases;
				} finally {
					if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
						$db->query( 'ROLLBACK' );
					}
					$db->close();
					$GLOBALS['wpdb'] = $original;
				}
			}
		}
	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
		remove_filter( 'upload_dir', $uploads, 100 );
		$entries = new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $upload_root, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::CHILD_FIRST );
		$count   = 0;
		foreach ( $entries as $entry ) {
			editorial_rehearsal_assert( ++$count <= 128 && ! $entry->isLink(), 'Parent-date cleanup exceeded its finite owned tree.' );
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir, WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only finite non-symlink fixture entries.
			editorial_rehearsal_assert( $entry->isDir() ? rmdir( $entry->getPathname() ) : unlink( $entry->getPathname() ), 'Parent-date fixture cleanup failed.' );
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only the now-empty owned fixture root.
		editorial_rehearsal_assert( rmdir( $upload_root ), 'Parent-date upload root cleanup failed.' );
	}
	return array(
		'cases'              => $cases,
		'real_wpdb'          => true,
		'whole_form_atomic'  => false,
		'borrowed_preserved' => true,
		'provider_io'        => false,
	);
}
