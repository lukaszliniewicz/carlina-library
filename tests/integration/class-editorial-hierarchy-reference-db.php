<?php
/**
 * Native hierarchy/reference completion with independent row observation.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- The selected observer and its bounded protocol share this disposable fixture.
// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Every selected observer is restored and closed in finally.

/** Fault only the newly admitted hierarchy/reference boundaries. */
final class Editorial_Hierarchy_Reference_DB extends wpdb {

	/**
	 * Selected finite fault.
	 *
	 * @var string
	 */
	public string $fault = '';
	/**
	 * Exact selected child identity.
	 *
	 * @var int
	 */
	public int $child_id = 0;
	/**
	 * Independent connection for one committed child drift.
	 *
	 * @var wpdb|null
	 */
	public ?wpdb $drift_connection = null;
	/**
	 * Exact independent author or parent mutation.
	 *
	 * @var array<string,int>
	 */
	public array $drift_update = array();
	/**
	 * Independently committed child preimage for the refused writer.
	 *
	 * @var array
	 */
	public array $drift_postimage = array();
	/**
	 * Successful selected storage lock acquisitions.
	 *
	 * @var int
	 */
	public int $storage_locks = 0;
	/**
	 * Selected native advisory lock is currently held by this connection.
	 *
	 * @var bool
	 */
	private bool $storage_lock_held = false;
	/**
	 * Current selected child reads after storage lock acquisition.
	 *
	 * @var int
	 */
	public int $locked_child_reads = 0;
	/**
	 * Selected child mutation attempts on the writer connection.
	 *
	 * @var int
	 */
	public int $child_writes = 0;
	/**
	 * Native mutation attempts, including refused-operation regressions.
	 *
	 * @var int
	 */
	public int $mutation_attempts = 0;
	/**
	 * Observed reference mutations.
	 *
	 * @var int
	 */
	public int $reference_writes = 0;
	/**
	 * Observed selected fault sites.
	 *
	 * @var int
	 */
	public int $fault_sites = 0;
	/**
	 * Observed transaction controls.
	 *
	 * @var string[]
	 */
	public array $controls = array();

	/**
	 * Execute real SQL with a finite selected fault.
	 *
	 * @param string $query Native SQL.
	 * @return int|bool|string Native or deliberately malformed result.
	 */
	public function query( $query ) {
		$sql = trim( (string) $query );
		if ( preg_match( '/^(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE)\b/i', $sql ) ) {
			++$this->mutation_attempts;
		}
		$child_read = str_starts_with( $sql, 'SELECT * FROM' ) && str_contains( $sql, 'free_library_items' ) && preg_match( '/WHERE\s+`?id`?\s*=\s*\'?' . $this->child_id . '\'?\s*$/', $sql );
		if ( $child_read && $this->storage_lock_held ) {
			++$this->locked_child_reads;
		}
		if ( str_starts_with( $sql, 'UPDATE' ) && str_contains( $sql, 'free_library_items' ) && preg_match( '/WHERE\s+`?id`?\s*=\s*\'?' . $this->child_id . '\'?\s*$/', $sql ) ) {
			++$this->child_writes;
		}
		if ( $sql === $this->prepare( 'SELECT RELEASE_LOCK(%s)', 'free_library_item_storage_' . $this->child_id ) ) {
			$this->storage_lock_held = false;
		}
		if ( preg_match( '/^SELECT GET_LOCK\(\'free_library_item_storage_' . $this->child_id . '\', [0-9]+\)$/D', $sql ) ) {
			$result = parent::query( $query );
			$values = isset( $this->last_result[0] ) ? array_values( (array) $this->last_result[0] ) : array();
			if ( '' === $this->last_error && 1 === (int) ( $values[0] ?? 0 ) ) {
				++$this->storage_locks;
				$this->storage_lock_held = true;
				if ( in_array( $this->fault, array( 'author-drift', 'parent-drift' ), true ) ) {
					editorial_rehearsal_assert( 0 === $this->fault_sites && $this->drift_connection instanceof wpdb && 1 === count( $this->drift_update ), 'Selected child drift was not finite or independent.' );
					editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $this->drift_connection ), 'Independent child drift connection was not autocommitting.' );
					editorial_rehearsal_assert( 1 === $this->drift_connection->update( editorial_rehearsal_table( 'items' ), $this->drift_update, array( 'id' => $this->child_id ) ), 'Independent child authority drift failed.' );
					$postimage = $this->drift_connection->get_row( $this->drift_connection->prepare( 'SELECT * FROM %i WHERE id = %d', editorial_rehearsal_table( 'items' ), $this->child_id ), ARRAY_A );
					editorial_rehearsal_assert( is_array( $postimage ) && '' === $this->drift_connection->last_error, 'Independent child authority preimage was not observed.' );
					$this->drift_postimage = $postimage;
					++$this->fault_sites;
				}
			}
			return $result;
		}
		if ( preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK|SAVEPOINT|RELEASE SAVEPOINT)\b/', $sql ) ) {
			$this->controls[] = $sql;
		}
		$ref_delete = str_starts_with( $sql, 'DELETE FROM' ) && str_contains( $sql, 'free_library_item_relations' );
		$ref_insert = str_starts_with( $sql, 'INSERT INTO' ) && str_contains( $sql, 'free_library_item_relations' );
		if ( $ref_delete || $ref_insert ) {
			++$this->reference_writes;
		}
		$addition_insert_fault = 'addition-insert-failure' === $this->fault && $ref_insert && 2 === $this->reference_writes;
		$addition_read_fault   = 'addition-postimage-failure' === $this->fault && str_starts_with( $sql, 'SELECT id, parent_item_id, child_item_id, relation_type, relation_metadata, menu_order FROM' );
		if ( $addition_insert_fault || $addition_read_fault ) {
			++$this->fault_sites;
			$table = editorial_rehearsal_table( 'item_relations' );
			return parent::query( $addition_insert_fault ? $this->prepare( 'INSERT INTO %i (fl_missing_reference_addition_probe) VALUES (1)', $table ) : $this->prepare( 'SELECT fl_missing_reference_addition_probe FROM %i LIMIT 1', $table ) );
		}
		$selected = ( 'delete-false' === $this->fault && $ref_delete )
			|| ( 'insert-diagnostic' === $this->fault && $ref_insert )
			|| ( 'reference-readback-missing' === $this->fault && str_starts_with( $sql, 'SELECT child_item_id, menu_order' ) )
			|| ( 'parent-read-diagnostic' === $this->fault && str_starts_with( $sql, 'SELECT language_code, status, visibility, access_level, id FROM' ) )
			|| ( 'child-read-diagnostic' === $this->fault && $child_read )
			|| ( str_starts_with( $this->fault, 'detach-' ) && str_starts_with( $sql, 'UPDATE' ) && str_contains( $sql, 'free_library_items' ) && preg_match( '/`?parent_id`?\s*=\s*0/', $sql ) )
			|| ( 'commit-applied-error' === $this->fault && str_starts_with( $sql, 'COMMIT' ) );
		if ( ! $selected ) {
			return parent::query( $query );
		}
		++$this->fault_sites;
		if ( 'delete-false' === $this->fault ) {
			$this->last_error = '';
			return false;
		}
		if ( 'reference-readback-missing' === $this->fault ) {
			$this->last_result = array();
			$this->last_error  = '';
			return 0;
		}
		if ( in_array( $this->fault, array( 'parent-read-diagnostic', 'child-read-diagnostic' ), true ) ) {
			$this->last_result = array();
			$this->last_error  = 'Synthetic hierarchy read diagnostic.';
			return false;
		}
		if ( 'detach-metadata-drift' === $this->fault ) {
			editorial_rehearsal_assert( $this->drift_connection instanceof wpdb, 'Independent metadata connection is absent.' );
			editorial_rehearsal_assert( 1 === $this->drift_connection->update( editorial_rehearsal_table( 'items' ), array( 'extra_data' => '{"lms_course_id":123,"lms_source_id":123,"lms_sync_mode":"linked","keep":"INDEPENDENT"}' ), array( 'id' => $this->child_id ) ), 'Independent metadata drift failed.' );
			return parent::query( $query );
		}
		if ( 'detach-zero-mismatch' === $this->fault ) {
			$this->last_error = '';
			return 0;
		}
		$result = parent::query( $query );
		if ( 'detach-zero' === $this->fault ) {
			$result = parent::query( $query );
			editorial_rehearsal_assert( 0 === $result, 'Native detach unchanged-row control was not zero.' );
		} elseif ( in_array( $this->fault, array( 'insert-diagnostic', 'detach-diagnostic', 'commit-applied-error' ), true ) ) {
			$this->last_error = 'Synthetic diagnostic after the selected real mutation.';
			if ( 'commit-applied-error' === $this->fault ) {
				return false;
			}
		}
		return $result;
	}
}

/**
 * Verify only this slice; no provider, browser or whole-form atomicity claim.
 *
 * @param array $users Disposable principals.
 * @return array Local boundary measurements.
 */
function editorial_rehearsal_hierarchy_references( array $users ): array {
	global $wpdb;
	$original       = $wpdb;
	$previous_user  = get_current_user_id();
	$items          = editorial_rehearsal_table( 'items' );
	$relations      = editorial_rehearsal_table( 'item_relations' );
	$read_edges     = static function ( int $id, string $family ) use ( $original, $relations ): array {
		$rows = $original->get_results( $original->prepare( 'SELECT child_item_id, relation_type, relation_metadata, menu_order FROM %i WHERE parent_item_id = %d AND relation_type = %s ORDER BY menu_order ASC, id ASC', $relations, $id, $family ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $rows ) && '' === $original->last_error, 'Independent relationship observation failed.' );
		return $rows;
	};
	$read_item      = static function ( int $id ) use ( $original, $items ): array {
		$row = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $id ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $row ) && '' === $original->last_error, 'Independent hierarchy observation failed.' );
		return $row;
	};
	$read_relations = static function ( int $parent_id, int $child_id ) use ( $original, $relations ): array {
		$rows = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE parent_item_id IN (%d, %d) OR child_item_id = %d ORDER BY id ASC', $relations, $parent_id, $child_id, $child_id ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $rows ) && '' === $original->last_error, 'Independent complete relation observation failed.' );
		return $rows;
	};
	$protocol       = array();
	foreach ( array( 'owned', 'borrowed' ) as $route ) {
		foreach ( array( 'healthy', 'empty', 'delete-false', 'insert-diagnostic', 'reference-readback-missing' ) as $mode ) {
			$protocol[] = array( 'references', $route, $mode );
		}
	}
	$protocol[] = array( 'references', 'owned', 'commit-applied-error' );
	foreach ( array( 'healthy', 'parent-read-diagnostic', 'child-read-diagnostic' ) as $mode ) {
		$protocol[] = array( 'hierarchy', 'ordinary', $mode );
	}
	foreach ( array( 'healthy', 'parent-read-diagnostic' ) as $mode ) {
		$protocol[] = array( 'hierarchy-new', 'ordinary', $mode );
	}
	foreach ( array( 'healthy', 'detach-zero', 'detach-zero-mismatch', 'detach-diagnostic', 'detach-metadata-drift' ) as $mode ) {
		$protocol[] = array( 'detach', 'ordinary', $mode );
	}
	foreach ( array( 'standalone', 'linked' ) as $route ) {
		foreach ( array( 'owner-healthy', 'foreign-denied', 'author-drift', 'parent-drift' ) as $mode ) {
			$protocol[] = array( 'hierarchy-authority', $route, $mode );
		}
	}
	$cases           = 0;
	$authority_cases = array();
	try {
		wp_set_current_user( $users['admin'] );
		$writer    = new Free_Library_Item_Write_Service();
		$structure = new Free_Library_Structure_Service();
		$admission = new Editorial_Hierarchy_Reference_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$admission->set_prefix( $original->prefix );
		$count_items = static function () use ( $original, $items ): string {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent current observation proves this refused synthetic operation creates no catalogue row.
			$count = $original->get_var( $original->prepare( 'SELECT COUNT(*) FROM %i', $items ) );
			editorial_rehearsal_assert( '' === $original->last_error && ( ( is_int( $count ) && $count >= 0 ) || ( is_string( $count ) && ctype_digit( $count ) ) ), 'PDF-create refusal census is unavailable.' );
			return (string) $count;
		};
		try {
			$GLOBALS['wpdb'] = $admission;
			$before_create   = $count_items();
			foreach ( array(
				array(
					'title'     => 'Refused PDF-context create',
					'type_slug' => 'book',
				),
				array(
					'thumbnail_path'    => 'free-library/temp/cover.jpg',
					'extra_data'        => array(),
					'expected_revision' => 1,
				),
			) as $create_payload ) {
				$refused_create = $writer->create_item(
					$create_payload,
					array(
						'operation'          => 'item_pdf_cover',
						'source_fingerprint' => str_repeat( 'a', 64 ),
						'version_id'         => 1,
					)
				);
				editorial_rehearsal_assert( is_wp_error( $refused_create ) && 'item_pdf_cover_payload_invalid' === $refused_create->get_error_code() && 500 === $refused_create->get_error_data()['status'], 'PDF-cover context admitted an unsupported create.' );
				editorial_rehearsal_assert( 0 === $admission->mutation_attempts && array() === $admission->controls && $before_create === $count_items(), 'Refused PDF-context create attempted persistence or changed catalogue rows.' );
			}
		} finally {
			$GLOBALS['wpdb'] = $original;
			$admission->close();
		}
		foreach ( $protocol as list( $family, $route, $mode ) ) {
			$GLOBALS['wpdb'] = $original;
			$is_authority    = 'hierarchy-authority' === $family;
			$actor           = $is_authority ? $users['owner'] : $users['admin'];
			$child_author    = $is_authority && 'foreign-denied' !== $mode ? $users['owner'] : $users['admin'];
			wp_set_current_user( $actor );
			$parent = editorial_rehearsal_item( 'hierarchy-parent-' . bin2hex( random_bytes( 6 ) ), $actor, 'publish', 'private' );
			$child  = editorial_rehearsal_item( 'hierarchy-child-' . bin2hex( random_bytes( 6 ) ), $child_author, 'publish', 'private' );
			$target = editorial_rehearsal_item( 'reference-target-' . bin2hex( random_bytes( 6 ) ), $users['admin'], 'publish', 'private' );
			$type   = editorial_rehearsal_item_type( $child, 'book' );
			editorial_rehearsal_item_type( $parent, 'book' );
			$extra = '{"lms_course_id":123,"lms_source_id":123,"lms_sync_mode":"linked","keep":"independent"}';
			if ( $is_authority && 'standalone' === $route ) {
				$extra = '{"keep":"independent"}';
			}
			editorial_rehearsal_assert(
				false !== $original->update(
					$items,
					array(
						'visibility'   => 'private',
						'access_level' => 'members_only',
					),
					array( 'id' => $parent )
				),
				'Parent policy seed failed.'
			);
			editorial_rehearsal_assert(
				false !== $original->update(
					$items,
					array(
						'parent_id'    => $parent,
						'visibility'   => 'private',
						'access_level' => 'members_only',
						'extra_data'   => $extra,
					),
					array( 'id' => $child )
				),
				'Child policy seed failed.'
			);
			foreach ( array( 'reference', 'edition_of', 'lms_linked', 'unknown_retained' ) as $edge_type ) {
				editorial_rehearsal_assert(
					1 === $original->insert(
						$relations,
						array(
							'parent_item_id'    => $parent,
							'child_item_id'     => $child,
							'relation_type'     => $edge_type,
							'relation_metadata' => '{"retain":"exact"}',
							'menu_order'        => 7,
						)
					),
					'Relationship seed failed.'
				);
			}
			$old_refs = $read_edges( $parent, 'reference' );
			$foreign  = array();
			foreach ( array( 'edition_of', 'lms_linked', 'unknown_retained' ) as $edge_type ) {
				$foreign[ $edge_type ] = $read_edges( $parent, $edge_type );
			}
			$before        = $read_item( $child );
			$all_relations = $read_relations( $parent, $child );
			$drift_update  = array();
			if ( $is_authority ) {
				editorial_rehearsal_assert( ! free_library_is_editor_or_admin() && true === free_library_user_can_edit_item( (object) $read_item( $parent ) ), 'Ordinary owner cannot edit the private parent through the actual helper.' );
				editorial_rehearsal_assert( ( 'foreign-denied' !== $mode ) === free_library_user_can_edit_item( (object) $before ) && true === free_library_assert_item_library_writable( (object) $before ), 'Selected child preflight did not prove the actual private owner boundary.' );
				editorial_rehearsal_assert( Free_Library_LMS_Projection_Classifier::classify( $before )['kind'] === $route, 'Selected child source classification was not exact.' );
				if ( 'author-drift' === $mode ) {
					$drift_update = array( 'author_id' => $users['admin'] );
				} elseif ( 'parent-drift' === $mode ) {
					$alternate    = editorial_rehearsal_item( 'hierarchy-alternate-' . bin2hex( random_bytes( 6 ) ), $actor, 'publish', 'private' );
					$drift_update = array( 'parent_id' => $alternate );
				}
			}
			$db = new Editorial_Hierarchy_Reference_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$db->set_prefix( $original->prefix );
			$db->fault            = $mode;
			$db->child_id         = $child;
			$db->drift_connection = $original;
			$db->drift_update     = $drift_update;
			$payload              = array( 'references' => 'empty' === $mode ? array() : array( $target, $child, $target ) );
			if ( in_array( $family, array( 'hierarchy', 'hierarchy-authority' ), true ) ) {
				$payload['children'] = array(
					array(
						'id'           => $child,
						'title'        => 'Private child retained',
						'type_term_id' => $type,
					),
				);
			} elseif ( 'hierarchy-new' === $family ) {
				$payload['children'] = array(
					array(
						'title'        => 'Private child created',
						'type_term_id' => $type,
					),
				);
			} elseif ( 'detach' === $family ) {
				$payload['children'] = array(
					array(
						'id'     => $child,
						'detach' => '1',
						'type'   => 'stale-terminal-type',
					),
				);
			}
			try {
				if ( 'borrowed' === $route ) {
					editorial_rehearsal_assert( false !== $db->query( 'START TRANSACTION' ), 'Borrowed reference transaction failed.' );
					$db->controls = array();
				} elseif ( 'references' === $family ) {
					editorial_rehearsal_assert( false !== $db->query( 'SET SESSION completion_type = CHAIN' ), 'Reference completion-type fixture failed.' );
				}
				$GLOBALS['wpdb'] = $db;
				$result          = $structure->update_structure( $parent, $payload, array( 'write_service' => $writer ) );
				$failed          = ! in_array( $mode, array( 'healthy', 'empty', 'detach-zero', 'owner-healthy' ), true );
				$label           = $family . '/' . $route . '/' . $mode;
				editorial_rehearsal_assert( $failed ? is_wp_error( $result ) : true === $result, $label . ' did not report exact completion.' );
				if ( $failed ) {
					if ( $is_authority ) {
						editorial_rehearsal_assert( 'rest_invalid_child_item' === $result->get_error_code() && 403 === $result->get_error_data()['status'], $label . ' missed the finite child authority refusal.' );
					} else {
						editorial_rehearsal_assert( $db->fault_sites > 0 && 500 === $result->get_error_data()['status'], $label . ' missed its selected finite failure.' );
					}
				}
				editorial_rehearsal_assert( ( 'borrowed' === $route ) === Free_Library_Transaction_State::is_active( $db ), $label . ' changed caller transaction ownership.' );
				if ( 'borrowed' === $route ) {
					foreach ( $db->controls as $control ) {
						editorial_rehearsal_assert( ! preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK AND)\b/', $control ), $label . ' ended the outer transaction.' );
					}
					editorial_rehearsal_assert( $old_refs === $read_edges( $parent, 'reference' ), $label . ' exposed uncommitted reference writes.' );
					editorial_rehearsal_assert( false !== $db->query( 'COMMIT AND NO CHAIN NO RELEASE' ), 'Caller commit failed.' );
				}
				foreach ( $foreign as $edge_type => $rows ) {
					editorial_rehearsal_assert( $rows === $read_edges( $parent, $edge_type ), $label . ' erased a different relationship family.' );
				}
				if ( 'references' === $family && in_array( $mode, array( 'healthy', 'empty' ), true ) ) {
					$reader = new Free_Library_Item_Read_Service();
					$method = new ReflectionMethod( $reader, 'get_batch_references' );
					$shown  = $method->invoke( $reader, array( $parent ) );
					$types  = array_count_values( array_map( static fn( $row ) => $row->relation_type, $shown[ $parent ] ?? array() ) );
					editorial_rehearsal_assert( 1 === ( $types['lms_linked'] ?? 0 ) && ( 'empty' === $mode ? 0 : 3 ) === ( $types['reference'] ?? 0 ) && count( $types ) === ( 'empty' === $mode ? 1 : 2 ), $label . ' lost passive LMS display or exposed a bibliography family.' );
				}
				$refs = $read_edges( $parent, 'reference' );
				if ( $failed && 'commit-applied-error' !== $mode ) {
					editorial_rehearsal_assert( $old_refs === $refs, $label . ' retained a failed replacement.' );
				} else {
					$expected = 'empty' === $mode ? array() : array( $target, $child, $target );
					editorial_rehearsal_assert( array_map( 'intval', array_column( $refs, 'child_item_id' ) ) === $expected, $label . ' lost reference ordering or duplicates.' );
					$expected_order = empty( $expected ) ? array() : range( 0, count( $expected ) - 1 );
					editorial_rehearsal_assert( array_map( 'intval', array_column( $refs, 'menu_order' ) ) === $expected_order, $label . ' stored incorrect reference order.' );
				}
				$after = $read_item( $child );
				if ( $is_authority ) {
					if ( $failed ) {
						$expected = $before;
						foreach ( $drift_update as $field => $value ) {
							$expected[ $field ] = (string) $value;
						}
						editorial_rehearsal_assert( $expected === $after && $all_relations === $read_relations( $parent, $child ) && 0 === $db->child_writes && 0 === $db->reference_writes, $label . ' changed the exact refused child/relation preimage or continued to reference replacement.' );
						if ( 'foreign-denied' === $mode ) {
							editorial_rehearsal_assert( 0 === $db->storage_locks && 0 === $db->fault_sites && false === free_library_user_can_edit_item( (object) $after ), $label . ' dispatched an unauthorized child writer.' );
						} else {
							editorial_rehearsal_assert( 1 === $db->storage_locks && 1 === $db->fault_sites && $db->locked_child_reads > 0 && $db->drift_postimage === $after, $label . ' did not retain the committed competing preimage after a current locked reread.' );
							editorial_rehearsal_assert( 'author-drift' === $mode ? false === free_library_user_can_edit_item( (object) $after ) : true === free_library_user_can_edit_item( (object) $after ), $label . ' confused current principal refusal with changed parent membership.' );
						}
					} else {
						editorial_rehearsal_assert( 'Private child retained' === $after['title'] && $before['title'] !== $after['title'] && $before['visibility'] === $after['visibility'] && $before['access_level'] === $after['access_level'] && $before['extra_data'] === $after['extra_data'] && $before['author_id'] === $after['author_id'] && $before['parent_id'] === $after['parent_id'] && $db->child_writes > 0 && 1 === $db->storage_locks && $db->locked_child_reads > 0, $label . ' did not persist the permitted private owner title edit.' );
					}
					$authority_cases[ $label ] = array(
						'storage_locks'      => $db->storage_locks,
						'locked_child_reads' => $db->locked_child_reads,
						'competing_writes'   => $db->fault_sites,
						'child_writes'       => $db->child_writes,
						'reference_writes'   => $db->reference_writes,
					);
				} elseif ( 'hierarchy' === $family ) {
					editorial_rehearsal_assert( $before['visibility'] === $after['visibility'] && $before['access_level'] === $after['access_level'], $label . ' lost private child policy.' );
					if ( ! $failed ) {
						editorial_rehearsal_assert( 'Private child retained' === $after['title'] && $before['title'] !== $after['title'], $label . ' did not persist the healthy administrator child title edit.' );
					}
					if ( $failed ) {
						editorial_rehearsal_assert( $before === $after && 0 === $db->reference_writes, $label . ' continued after an unproved inheritance read.' );
					}
				} elseif ( 'hierarchy-new' === $family ) {
					$created = $original->get_results( $original->prepare( 'SELECT visibility, access_level FROM %i WHERE parent_id = %d AND title = %s', $items, $parent, 'Private child created' ), ARRAY_A );
					editorial_rehearsal_assert(
						'' === $original->last_error && ( $failed ? array() === $created : array(
							array(
								'visibility'   => 'private',
								'access_level' => 'members_only',
							),
						) === $created ),
						$label . ' failed private child inheritance.'
					);
					if ( $failed ) {
						editorial_rehearsal_assert( 0 === $db->reference_writes, $label . ' continued after an unproved parent.' );
					}
				} elseif ( 'detach' === $family ) {
					$did_write = ! in_array( $mode, array( 'detach-zero-mismatch', 'detach-metadata-drift' ), true );
					editorial_rehearsal_assert( ( $did_write ? '0' : (string) $parent ) === $after['parent_id'], $label . ' lost the observed detach outcome.' );
					if ( $did_write ) {
						editorial_rehearsal_assert( $before['extra_data'] === $after['extra_data'], $label . ' changed canonical detach metadata.' );
						editorial_rehearsal_assert( 'linked' === Free_Library_LMS_Projection_Classifier::classify( $after )['kind'] && true === free_library_assert_item_library_writable( (object) $after ), $label . ' manufactured ambiguous ownership after detach.' );
					} else {
						if ( 'detach-metadata-drift' === $mode ) {
							$before['extra_data'] = '{"lms_course_id":123,"lms_source_id":123,"lms_sync_mode":"linked","keep":"INDEPENDENT"}';
						}
						editorial_rehearsal_assert( $before === $after, $label . ' changed a refused detach or erased committed metadata.' );
					}
					if ( $failed ) {
						editorial_rehearsal_assert( 0 === $db->reference_writes, $label . ' continued after detach failure.' );
					}
				}
				++$cases;
			} finally {
				$db->fault = '';
				if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
					$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				}
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}
	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
	}
	return array(
		'cases'                         => $cases,
		'real_wpdb'                     => true,
		'whole_form_atomic'             => false,
		'pdf_cover_create_refused'      => true,
		'borrowed_owner_preserved'      => true,
		'applied_commit_error_retained' => true,
		'child_authority_cases'         => $authority_cases,
		'child_authority_race_scope'    => 'Committed author/parent drift after the existing advisory lock and before its current reread; no row-lock or universal race guarantee.',
		'canonical_child_media'         => editorial_rehearsal_canonical_child_media( $users ),
		'structure_metadata'            => editorial_rehearsal_structure_metadata( $users ),
		'recommendation_url_primary'    => editorial_rehearsal_recommendation_url_primary( $users ),
		'reference_additions'           => editorial_rehearsal_reference_additions( $users ),
		'edit_author_credits'           => editorial_rehearsal_edit_author_credits( $users ),
	);
}

/**
 * Prove canonical child media transport against independent committed rows.
 *
 * @param array $users Disposable principals.
 * @return array Bounded media results; no provider or whole-form claim.
 */
function editorial_rehearsal_canonical_child_media( array $users ): array {
	global $wpdb;
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$items         = editorial_rehearsal_table( 'items' );
	$versions      = editorial_rehearsal_table( 'item_versions' );
	$bindings      = editorial_rehearsal_table( 'youtube_caption_bindings' );
	$http_attempts = 0;
	$block_http    = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'fixture_http_blocked', 'No provider request is admitted by this fixture.' );
	};
	$seed          = static function ( int $item_id, string $role, string $source_type, string $source_value ) use ( $original, $versions, $users ): int {
		editorial_rehearsal_assert(
			1 === $original->insert(
				$versions,
				array(
					'item_id'          => $item_id,
					'author_id'        => $users['admin'],
					'file_type'        => 'subtitle' === $role ? 'text/vtt' : 'video',
					'source_type'      => $source_type,
					'source_value'     => $source_value,
					'language_code'    => 'en',
					'version_role'     => $role,
					'timeline_group'   => 'original',
					'readiness_status' => 'ready',
					'provider_managed' => 0,
					'date_created'     => '2026-10-07 12:00:00',
				)
			),
			'Canonical child media seed failed.'
		);
		return (int) $original->insert_id;
	};
	$observe       = static function ( array $ids ) use ( $original, $versions ): array {
		$rows = array();
		foreach ( $ids as $id ) {
			$row = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $versions, $id ), ARRAY_A );
			editorial_rehearsal_assert( '' === $original->last_error, 'Independent child media observation failed.' );
			$rows[ $id ] = $row;
		}
		return $rows;
	};
	$read_item     = static function ( int $id ) use ( $original, $items ): array {
		$row = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $id ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $row ) && '' === $original->last_error, 'Independent canonical child observation failed.' );
		return $row;
	};
	$cases         = array();
	add_filter( 'pre_http_request', $block_http );
	try {
		wp_set_current_user( $users['admin'] );
		$writer    = new Free_Library_Item_Write_Service();
		$structure = new Free_Library_Structure_Service();
		foreach ( array( 'empty', 'empty-with-flat', 'explicit-delete', 'foreign-delete', 'malformed-delete', 'malformed-versions' ) as $mode ) {
			$GLOBALS['wpdb'] = $original;
			$parent          = editorial_rehearsal_item( 'canonical-parent-' . bin2hex( random_bytes( 6 ) ), $users['admin'], 'publish', 'private' );
			$child           = editorial_rehearsal_item( 'canonical-child-' . bin2hex( random_bytes( 6 ) ), $users['admin'], 'publish', 'private' );
			$foreign         = editorial_rehearsal_item( 'canonical-foreign-' . bin2hex( random_bytes( 6 ) ), $users['admin'], 'publish', 'private' );
			$type            = editorial_rehearsal_item_type( $child, 'book' );
			editorial_rehearsal_item_type( $parent, 'book' );
			editorial_rehearsal_assert( 1 === $original->update( $items, array( 'parent_id' => $parent ), array( 'id' => $child ) ), 'Canonical child parent seed failed.' );
			$removed = $seed( $child, 'main', 'youtube', 'fixture12345' );
			$kept    = $seed( $child, 'main', 'url', 'https://example.invalid/retained-video' );
			$caption = $seed( $child, 'subtitle', 'url', 'https://example.invalid/retained.vtt' );
			$other   = $seed( $foreign, 'main', 'youtube', 'foreign12345' );
			$before  = $observe( array( $removed, $kept, $caption, $other ) );
			$item    = $read_item( $child );
			$payload = array(
				'id'           => $child,
				'title'        => 'Canonical child saved',
				'type_term_id' => $type,
				'versions'     => array(),
			);
			if ( 'empty-with-flat' === $mode ) {
				$payload['file_version_id']     = $kept;
				$payload['source_type']         = 'url';
				$payload['source_value']        = 'https://example.invalid/stale-flat';
				$payload['subtitle_version_id'] = $caption;
				$payload['subtitle_language']   = 'fr';
			} elseif ( 'malformed-versions' === $mode ) {
				$payload['versions'] = '';
			} elseif ( 'explicit-delete' === $mode ) {
				$payload['delete_versions'] = array( $removed );
			} elseif ( 'foreign-delete' === $mode ) {
				$payload['delete_versions'] = array( $other );
			} elseif ( 'malformed-delete' === $mode ) {
				$payload['delete_versions'] = (string) $removed;
			}
			$db = new Editorial_Hierarchy_Reference_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$db->set_prefix( $original->prefix );
			$db->child_id = $child;
			try {
				$GLOBALS['wpdb'] = $db;
				$result          = $structure->update_structure( $parent, array( 'children' => array( $payload ) ), array( 'write_service' => $writer ) );
				$after           = $observe( array( $removed, $kept, $caption, $other ) );
				if ( in_array( $mode, array( 'empty-with-flat', 'foreign-delete', 'malformed-delete', 'malformed-versions' ), true ) ) {
					editorial_rehearsal_assert( is_wp_error( $result ) && $before === $after, $mode . ' changed media before refusal.' );
					$expected_error = match ( $mode ) {
						'foreign-delete' => 'rest_forbidden_version_delete',
						'empty-with-flat' => 'rest_legacy_media_input',
						'malformed-versions' => 'rest_invalid_versions',
						default => 'rest_structure_read_failed',
					};
					editorial_rehearsal_assert( $expected_error === $result->get_error_code(), $mode . ' missed the existing finite refusal.' );
					if ( 'foreign-delete' !== $mode ) {
						editorial_rehearsal_assert( 0 === $db->child_writes && $item === $read_item( $child ), 'Malformed deletion reached the child writer.' );
						if ( in_array( $mode, array( 'empty-with-flat', 'malformed-versions' ), true ) ) {
							editorial_rehearsal_assert(
								array(
									'status'     => 400,
									'field_path' => 'children.0.' . ( 'malformed-versions' === $mode ? 'versions' : 'file_version_id' ),
								) === $result->get_error_data(),
								'Child media preflight refusal did not report its exact field and status.'
							);
						}
					} else {
						// The existing full-form writer may persist metadata before
						// its deletion transaction proves exact row ownership.
						editorial_rehearsal_assert( $db->child_writes > 0 && 'Canonical child saved' === $read_item( $child )['title'], 'Foreign deletion did not retain the established partial-save outcome.' );
					}
				} else {
					editorial_rehearsal_assert( true === $result && 'Canonical child saved' === $read_item( $child )['title'], $mode . ' did not complete child persistence.' );
					if ( 'explicit-delete' === $mode ) {
						$before[ $removed ] = null;
					}
					editorial_rehearsal_assert( $before === $after, $mode . ' changed an unselected media row or did not remove the exact selection.' );
				}
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), $mode . ' leaked a child transaction.' );
				$cases[ $mode ] = true;
			} finally {
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}
		editorial_rehearsal_assert( 0 === $http_attempts && 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i', $bindings ) ), 'Canonical transport introduced provider or caption state.' );
	} finally {
		remove_filter( 'pre_http_request', $block_http );
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
	}
	return array(
		'cases'             => $cases,
		'http_attempts'     => $http_attempts,
		'whole_form_atomic' => false,
	);
}

/**
 * Prove canonical metadata reaches real recursive child writers and storage.
 *
 * @param array $users Disposable WordPress principals.
 * @return array Bounded native observations; no whole-form atomicity claim.
 */
function editorial_rehearsal_structure_metadata( array $users ): array {
	global $wpdb;
	$database = $wpdb;
	editorial_rehearsal_assert( 1 === preg_match( '/\Afl_editorial_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $database ) && ! class_exists( 'IARF_LMS_Library_Gateway', false ), 'Structure metadata requires the idle neutral disposable database.' );
	$actor            = wp_get_current_user();
	$suppression      = $database->suppress_errors;
	$items            = editorial_rehearsal_table( 'items' );
	$terms            = editorial_rehearsal_table( 'terms' );
	$relations        = editorial_rehearsal_table( 'term_relationships' );
	$versions         = editorial_rehearsal_table( 'item_versions' );
	$owned            = array();
	$owned_types      = array();
	$owned_versions   = array();
	$observe          = null;
	$queries          = array();
	$http_calls       = 0;
	$mail_before      = (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 );
	$block_http       = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_blocked', 'Provider I/O is unavailable in this fixture.' );
	};
	$old_cache_found  = false;
	$old_cache_object = wp_cache_get( 'last_changed', free_library_public_cache_group(), false, $old_cache_found );
	$tables           = array();
	foreach ( array( 'items', 'terms', 'term_relationships', 'item_versions', 'item_relations', 'item_author_relationships', 'authors' ) as $logical ) {
		$tables[ $logical ] = editorial_rehearsal_table( $logical );
	}
	$image          = static function () use ( $database, $tables ): array {
		$snapshot = array();
		foreach ( $tables as $logical => $table ) {
			$rows = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY 1', $table ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows ) && '' === $database->last_error, 'Structure metadata native table image failed.' );
			$snapshot[ $logical ] = $rows;
		}
		$snapshot['cache'] = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
		editorial_rehearsal_assert( '' === $database->last_error, 'Structure metadata native cache image failed.' );
		return $snapshot;
	};
	$read           = static function ( int $id ) use ( $database, $items ): array {
		$row = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $id ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $row ) && '' === $database->last_error, 'Structure metadata native item read failed.' );
		return $row;
	};
	$before_fixture = $image();
	add_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
	try {
		wp_set_current_user( $users['admin'] );
		$token = bin2hex( random_bytes( 6 ) );
		foreach ( array(
			'root'       => 'container',
			'child'      => 'unit',
			'grandchild' => 'unit',
		) as $level => $archetype ) {
			editorial_rehearsal_assert(
				1 === $database->insert(
					$terms,
					array(
						'taxonomy'          => 'type',
						'name'              => 'Structure metadata ' . $level . ' ' . $token,
						'slug'              => 'structure-metadata-' . $level . '-' . $token,
						'logical_archetype' => $archetype,
						'media_type'        => 'document',
						'allowed_formats'   => 'pdf,epub',
						'is_subsidiary'     => 'root' === $level ? 0 : 1,
						'show_in_catalogue' => 'root' === $level ? 1 : 0,
					)
				),
				'Structure metadata private type seed failed.'
			);
			$owned_types[ $level ] = (int) $database->insert_id;
			$owned[ $level ]       = editorial_rehearsal_item( 'structure-metadata-' . $level . '-' . $token, $users['admin'], 'publish', 'private' );
			editorial_rehearsal_assert(
				1 === $database->insert(
					$relations,
					array(
						'item_id' => $owned[ $level ],
						'term_id' => $owned_types[ $level ],
					)
				),
				'Structure metadata private type membership failed.'
			);
		}
		$expected_dates = array(
			'root'       => array(
				'date_display' => '2000-01-02',
				'date_start'   => '2000-01-02 00:00:00',
				'date_end'     => null,
			),
			'child'      => array(
				'date_display' => '2001-02-03',
				'date_start'   => '2001-02-03 00:00:00',
				'date_end'     => '2031-06-07 08:09:10',
			),
			'grandchild' => array(
				'date_display' => '',
				'date_start'   => null,
				'date_end'     => null,
			),
		);
		$expected_extra = array();
		foreach ( $owned as $level => $id ) {
			$expected_extra[ $level ] = array(
				'opaque' => array(
					'publisher'    => array( 'keep', 0, false, null ),
					'identifier_1' => 'extension-only',
					'level'        => $level,
				),
			);
			$parent                   = 'root' === $level ? 0 : $owned[ 'child' === $level ? 'root' : 'child' ];
			$seed                     = array_merge(
				$expected_dates[ $level ],
				array(
					'parent_id'    => $parent,
					'is_unlisted'  => 'root' === $level ? 0 : 1,
					'access_level' => 'members_only',
					'extra_data'   => wp_json_encode( $expected_extra[ $level ] ),
				)
			);
			editorial_rehearsal_assert( 1 === $database->update( $items, $seed, array( 'id' => $id ) ), 'Structure metadata canonical hierarchy seed failed.' );
			editorial_rehearsal_assert(
				1 === $database->insert(
					$versions,
					array(
						'item_id'          => $id,
						'author_id'        => $users['admin'],
						'file_type'        => 'video',
						'source_type'      => 'url',
						'source_value'     => 'https://example.invalid/structure-metadata-' . $level,
						'language_code'    => 'en',
						'version_role'     => 'main',
						'timeline_group'   => 'original',
						'readiness_status' => 'ready',
						'provider_managed' => 0,
						'date_created'     => '2026-10-07 12:00:00',
					)
				),
				'Structure metadata ready media seed failed.'
			);
			$owned_versions[] = (int) $database->insert_id;
		}
		$media_before = $image()['item_versions'];
		$writer       = new Free_Library_Item_Write_Service();
		$fields       = array( 'publisher', 'container_title', 'identifier_1', 'identifier_2' );
		$expected     = array();
		$measurements = array();
		foreach ( array( 'supplied', 'omitted', 'null', 'empty', 'zero' ) as $mode ) {
			$nodes = array();
			foreach ( $owned as $level => $id ) {
				$node = array(
					'id'           => $id,
					'title'        => 'Structure metadata ' . $level,
					'type_term_id' => $owned_types[ $level ],
				);
				foreach ( $fields as $field ) {
					if ( 'supplied' === $mode ) {
						$expected[ $level ][ $field ] = $level . ' ' . $field;
						$node[ $field ]               = 'publisher' === $field ? '<b>' . $expected[ $level ][ $field ] . '</b>' : $expected[ $level ][ $field ];
					} elseif ( 'empty' === $mode || 'zero' === $mode ) {
						$node[ $field ]               = 'empty' === $mode ? '' : ( 'publisher' === $field ? 0.0 : 0 );
						$expected[ $level ][ $field ] = 'empty' === $mode ? '' : '0';
					} elseif ( 'null' === $mode ) {
						$node[ $field ] = null;
					}
				}
				if ( 'null' === $mode ) {
					$node['date_display'] = null;
					$node['date_end']     = null;
				}
				$nodes[ $level ] = $node;
			}
			$nodes['child']['children'] = array( $nodes['grandchild'] );
			$nodes['root']['children']  = array( $nodes['child'] );
			$nodes['root']['authors']   = array();
			$result                     = $writer->update_item( $owned['root'], $nodes['root'] );
			editorial_rehearsal_assert( $owned['root'] === $result, 'Actual root writer did not acknowledge recursive canonical metadata.' );
			foreach ( $owned as $level => $id ) {
				$row = $read( $id );
				foreach ( $fields as $field ) {
					editorial_rehearsal_assert( $expected[ $level ][ $field ] === $row[ $field ], 'Native recursive metadata differs from its explicit canonical target.' );
				}
				$parent = 'root' === $level ? 0 : $owned[ 'child' === $level ? 'root' : 'child' ];
				editorial_rehearsal_assert( $id === (int) $row['id'] && $parent === (int) $row['parent_id'] && $users['admin'] === (int) $row['author_id'] && 'private' === $row['visibility'] && 'members_only' === $row['access_level'] && 'publish' === $row['status'], 'Recursive metadata changed native identity, hierarchy, principal or confidentiality.' );
				foreach ( $expected_dates[ $level ] as $field => $value ) {
					editorial_rehearsal_assert( $value === $row[ $field ], 'Recursive metadata changed the existing date/null/end-date semantics.' );
				}
				$stored_extra = json_decode( $row['extra_data'], true );
				editorial_rehearsal_assert( $expected_extra[ $level ] === $stored_extra, 'Recursive metadata lost or interpreted opaque extension data.' );
			}
			$after = $image();
			editorial_rehearsal_assert( $media_before === $after['item_versions'] && false === Free_Library_Transaction_State::is_active( $database ), 'Recursive metadata changed ready media or left SQL active.' );
			$measurements[ $mode ] = array(
				'root_child_grandchild_saved' => true,
				'canonical_storage_exact'     => true,
				'media_unchanged'             => true,
			);
		}
		foreach ( array( 'root', 'nested' ) as $level ) {
			$before  = $image();
			$payload = 'root' === $level ? array( 'publisher' => array( 'invalid' ) ) : array(
				'children' => array(
					array(
						'id'       => $owned['child'],
						'title'    => 'Child',
						'children' => array(
							array(
								'id'           => $owned['grandchild'],
								'title'        => 'Grandchild',
								'identifier_2' => new stdClass(),
							),
						),
					),
				),
			);
			$queries = array();
			$observe = static function ( string $query ) use ( &$queries ): string {
				$queries[] = $query;
				return $query;
			};
			add_filter( 'query', $observe, PHP_INT_MIN );
			try {
				$result = $writer->update_item( $owned['root'], $payload );
			} finally {
				remove_filter( 'query', $observe, PHP_INT_MIN );
			}
			$field_path = 'root' === $level ? 'publisher' : 'children.0.children.0.identifier_2';
			editorial_rehearsal_assert(
				is_wp_error( $result ) && 'rest_invalid_catalogue_metadata' === $result->get_error_code() && 'Provide a valid catalogue metadata value.' === $result->get_error_message() && array(
					'status'     => 400,
					'field_path' => $field_path,
				) === $result->get_error_data(),
				'Actual root writer did not retain the exact malformed metadata400/path.'
			);
			$after = $image();
			editorial_rehearsal_assert( $before === $after && array() === array_values( array_filter( $queries, static fn( string $sql ): bool => 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $sql ) ) ), 'Malformed metadata changed a relevant table/cache image or reached persistent/transaction SQL.' );
			$measurements[ 'invalid_' . $level ] = array(
				'status'                               => 400,
				'field_path'                           => $field_path,
				'no_persistent_or_transaction_effects' => true,
			);
		}
		editorial_rehearsal_assert( 0 === $http_calls && (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 ) === $mail_before, 'Structure metadata attempted provider HTTP or mail.' );
		return array(
			'outcomes'                   => $measurements,
			'real_recursive_root_writer' => true,
			'whole_form_atomic'          => false,
			'provider_io'                => false,
		);
	} finally {
		remove_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
		if ( is_callable( $observe ) ) {
			remove_filter( 'query', $observe, PHP_INT_MIN );
		}
		$GLOBALS['wpdb'] = $database;
		try {
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $database ), 'Structure metadata cleanup cannot adopt an active transaction.' );
			foreach ( $owned_versions as $id ) {
				editorial_rehearsal_assert( 1 === $database->delete( $versions, array( 'id' => $id ) ), 'Structure metadata owned media cleanup failed.' );
			}
			foreach ( $owned as $id ) {
				foreach ( array( 'term_relationships', 'item_author_relationships' ) as $logical ) {
					editorial_rehearsal_assert( false !== $database->delete( $tables[ $logical ], array( 'item_id' => $id ) ), 'Structure metadata owned membership cleanup failed.' );
				}
				editorial_rehearsal_assert( 1 === $database->delete( $items, array( 'id' => $id ) ), 'Structure metadata owned item cleanup failed.' );
			}
			foreach ( $owned_types as $id ) {
				editorial_rehearsal_assert( 1 === $database->delete( $terms, array( 'term_id' => $id ) ), 'Structure metadata owned type cleanup failed.' );
			}
			if ( null === $before_fixture['cache'] ) {
				editorial_rehearsal_assert( false !== $database->delete( $database->options, array( 'option_name' => 'free_library_public_cache_version' ) ), 'Structure metadata cache absence restoration failed.' );
			} else {
				editorial_rehearsal_assert( false !== $database->update( $database->options, $before_fixture['cache'], array( 'option_name' => 'free_library_public_cache_version' ) ), 'Structure metadata cache preimage restoration failed.' );
			}
			$after_cleanup = $image();
			editorial_rehearsal_assert( $before_fixture === $after_cleanup, 'Structure metadata cleanup did not restore relevant original rows/types/media/cache.' );
		} finally {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'free_library_public_cache_version', 'options' );
			if ( $old_cache_found ) {
				wp_cache_set( 'last_changed', $old_cache_object, free_library_public_cache_group() );
			} else {
				wp_cache_delete( 'last_changed', free_library_public_cache_group() );
			}
			$database->suppress_errors( $suppression );
			wp_set_current_user( (int) $actor->ID );
			$GLOBALS['current_user'] = $actor;
		}
		editorial_rehearsal_assert( $GLOBALS['wpdb'] === $database && $suppression === $database->suppress_errors && get_current_user_id() === (int) $actor->ID, 'Structure metadata fixture did not restore native driver, suppression and actor.' );
	}
}

/**
 * Exercise recommendation primary URL selection through real REST admission.
 *
 * @param array $users Disposable WordPress principals.
 * @return array Bounded native identity/pointer evidence, without whole-form atomicity.
 */
function editorial_rehearsal_recommendation_url_primary( array $users ): array {
	global $wpdb;
	$db = $wpdb;
	editorial_rehearsal_assert( 1 === preg_match( '/\Afl_editorial_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $db ) && ! class_exists( 'IARF_LMS_Library_Gateway', false ), 'Recommendation URL fixture requires the idle neutral disposable database.' );
	$actor                = wp_get_current_user();
	$suppression          = $db->suppress_errors;
	$items                = editorial_rehearsal_table( 'items' );
	$versions             = editorial_rehearsal_table( 'item_versions' );
	$relations            = editorial_rehearsal_table( 'item_relations' );
	$terms                = editorial_rehearsal_table( 'terms' );
	$memberships          = editorial_rehearsal_table( 'term_relationships' );
	$owned                = array();
	$type_id              = 0;
	$http                 = 0;
	$mail                 = (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 );
	$block                = static function () use ( &$http ) {
		++$http;
		return new WP_Error( 'fixture_http_blocked', 'Provider I/O is unavailable.' );
	};
	$cache                = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE option_name = %s', $db->options, 'free_library_public_cache_version' ), ARRAY_A );
	$cache_found          = false;
	$cache_object         = wp_cache_get( 'last_changed', free_library_public_cache_group(), false, $cache_found );
	$read                 = static function () use ( $db, $versions, $relations ): array {
		$rows  = $db->get_results( $db->prepare( 'SELECT * FROM %i ORDER BY id', $versions ), ARRAY_A );
		$edges = $db->get_results( $db->prepare( 'SELECT * FROM %i ORDER BY id', $relations ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $rows ) && is_array( $edges ) && '' === $db->last_error, 'Native URL identity image failed.' );
		return array(
			'versions'  => array_column( $rows, null, 'id' ),
			'relations' => $edges,
		);
	};
	$original             = $read();
	$filter               = null;
	$point                = '';
	$hits                 = 0;
	$queries              = array();
	$normalization_counts = array();
	$in_call              = false;
	add_filter( 'pre_http_request', $block, PHP_INT_MAX );
	try {
		wp_set_current_user( $users['admin'] );
		rest_get_server();
		$token = bin2hex( random_bytes( 5 ) );
		// A public literal avoids DNS; the HTTP blocker above still prohibits provider I/O.
		editorial_rehearsal_assert( wp_http_validate_url( 'https://8.8.8.8/' . $token ), 'Public-IP URL was not admitted by native WordPress.' );
		editorial_rehearsal_assert(
			1 === $db->insert(
				$terms,
				array(
					'taxonomy'          => 'type',
					'name'              => 'URL primary fixture ' . $token,
					'slug'              => 'url-primary-' . $token,
					'logical_archetype' => 'singular',
					'media_type'        => 'document',
				)
			),
			'URL fixture private type seed failed.'
		);
		$type_id = (int) $db->insert_id;
		$seed    = static function ( int $item, int $owner, string $path, array $extra = array() ) use ( $db, $versions ): int {
			$data = array_merge(
				array(
					'item_id'          => $item,
					'author_id'        => $owner,
					'file_type'        => 'url',
					'source_type'      => 'url',
					'source_value'     => 'https://8.8.8.8/' . $path,
					'language_code'    => 'en',
					'version_role'     => 'main',
					'variant_label'    => '',
					'timeline_group'   => 'original',
					'is_primary'       => 1,
					'readiness_status' => 'ready',
					'source_hash'      => hash( 'sha256', 'url:https://8.8.8.8/' . $path ),
					'date_created'     => '2026-10-01 12:00:00',
				),
				$extra
			);
			editorial_rehearsal_assert( 1 === $db->insert( $versions, $data ), 'Native URL/media witness seed failed.' );
			return (int) $db->insert_id;
		};
		$roots   = array();
		foreach ( array(
			'editor'   => $users['admin'],
			'member'   => $users['owner'],
			'ordinary' => $users['admin'],
		) as $label => $owner ) {
			$id              = editorial_rehearsal_item( 'url-primary-' . $label . '-' . $token, $owner, 'pending', 'public' );
			$owned[]         = $id;
			$roots[ $label ] = $id;
			editorial_rehearsal_assert(
				false !== $db->update(
					$items,
					array(
						'is_recommendation' => 'ordinary' === $label ? 0 : 1,
					),
					array( 'id' => $id )
				) && 1 === $db->insert(
					$memberships,
					array(
						'item_id' => $id,
						'term_id' => $type_id,
					)
				),
				'Native recommendation root/type seed failed.'
			);
		}
		$filter = static function ( string $sql ) use ( &$in_call, &$point, &$hits, &$queries, &$normalization_counts, $db, $versions ): string {
			if ( ! $in_call ) {
				return $sql;
			}
			if ( is_string( $db->last_query ) && str_starts_with( $db->last_query, 'UPDATE' ) && str_contains( $db->last_query, 'is_primary = CASE' ) ) {
				$normalization_counts[] = $db->rows_affected;
			}
			$queries[] = $sql;
			$selected  = 'update' === $point ? str_starts_with( $sql, 'UPDATE' ) && str_contains( $sql, 'is_primary = CASE' ) : ( 'read' === $point && str_starts_with( $sql, 'SELECT COUNT(CASE WHEN id =' ) );
			if ( $selected && 0 === $hits++ ) {
				return $db->prepare( 'SELECT fl_recommendation_primary_missing_probe FROM %i', $versions );
			}
			return $sql;
		};
		add_filter( 'query', $filter, PHP_INT_MAX );
		$invoke   = static function ( int $id, int $user, array $batch, string $fault = '' ) use ( &$point, &$hits, &$queries, &$in_call, &$normalization_counts, $type_id ): WP_REST_Response {
			wp_set_current_user( $user );
			$request = new WP_REST_Request( 'PUT', '/' . Free_Library_REST_API::instance()->get_namespace() . '/items/' . $id );
			$request->set_url_params( array( 'id' => $id ) );
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body(
				wp_json_encode(
					array(
						'title'           => 'Selected URL fixture',
						'type_term_id'    => $type_id,
						'versions'        => $batch,
						'delete_versions' => array(),
					)
				)
			);
			$point                = $fault;
			$hits                 = 0;
			$queries              = array();
			$normalization_counts = array();
			$in_call              = true;
			try {
				$response = rest_do_request( $request );
			} finally {
				$in_call = false;
			}
			editorial_rehearsal_assert( $response instanceof WP_REST_Response && get_current_user_id() === $user, 'Native URL REST admission changed response/principal.' );
			return $response;
		};
		$find_url = static function ( array $image, int $item, string $url ): array {
			$found = array_values( array_filter( $image['versions'], static fn( array $row ): bool => $item === (int) $row['item_id'] && 'url' === $row['source_type'] && $url === $row['source_value'] && 'main' === $row['version_role'] ) );
			editorial_rehearsal_assert( 1 === count( $found ), 'Exact native URL tuple was missing or duplicated.' );
			return $found[0];
		};
		$outcomes = array();
		foreach ( array(
			'editor' => $users['admin'],
			'member' => $users['owner'],
		) as $label => $user ) {
			$item = $roots[ $label ];
			$old  = $seed( $item, $user, $token . '-' . $label . '-old' );
			$seed(
				$item,
				$user,
				$token . '-' . $label . '-dub',
				array(
					'version_role' => 'dub',
					'is_primary'   => 0,
				)
			);
			$seed(
				$item,
				$user,
				$token . '-' . $label . '-subtitle',
				array(
					'version_role' => 'subtitle',
					'file_type'    => 'text/vtt',
					'is_primary'   => 0,
				)
			);
			$seed(
				$item,
				$user,
				$token . '-' . $label . '-history',
				array(
					'readiness_status'  => 'superseded',
					'source_version_id' => $old,
				)
			);
			$seed(
				$item,
				$user,
				$token . '-' . $label . '-video',
				array(
					'source_type'  => 'youtube',
					'source_value' => 'fixture12345',
					'file_type'    => 'video',
					'is_primary'   => 0,
				)
			);
			$seed( $roots['ordinary'], $users['admin'], $token . '-' . $label . '-reference', array( 'source_version_id' => $old ) );
			editorial_rehearsal_assert(
				1 === $db->insert(
					$relations,
					array(
						'parent_item_id'    => $item,
						'child_item_id'     => $roots['ordinary'],
						'relation_type'     => 'reference',
						'relation_metadata' => '{"opaque":true}',
						'menu_order'        => 2,
					)
				),
				'Native unrelated reference witness seed failed.'
			);
			$before   = $read();
			$url      = 'https://8.8.8.8/' . $token . '-' . $label . '-selected';
			$selected = array(
				'source_type'    => 'url',
				'source_value'   => $url,
				'is_primary'     => 1,
				'version_role'   => 'main',
				'timeline_group' => 'original',
				'language_code'  => 'en',
			);
			$response = $invoke( $item, $user, array( $selected ) );
			editorial_rehearsal_assert( 200 === $response->get_status(), 'Selected recommendation URL failed native REST admission.' );
			$after = $read();
			$new   = $find_url( $after, $item, $url );
			editorial_rehearsal_assert( (int) $new['id'] !== $old && '1' === $new['is_primary'] && 'en' === $new['language_code'] && 'original' === $new['timeline_group'], 'Selected URL did not acquire a distinct native canonical primary.' );
			$expected = $before;
			foreach ( $expected['versions'] as &$row ) {
				if ( $item === (int) $row['item_id'] && 'url' === $row['source_type'] && 'main' === $row['version_role'] && 0 !== (int) $row['is_primary'] ) {
					$row['is_primary'] = '0';
				}
			} unset( $row );
			$expected['versions'][ $new['id'] ] = $new;
			editorial_rehearsal_assert( $expected === $after, 'Recommendation selection changed an old source/non-pointer cell, unrelated media/history or reference tuple.' );
			$projection = ( new Free_Library_Item_Read_Service() )->get_item( $item );
			editorial_rehearsal_assert( is_array( $projection ) && (int) $projection['id'] === $item && (int) $projection['versions'][0]['id'] === (int) $new['id'], 'Actual canonical item read did not prefer the selected URL.' );
			$response = $invoke( $item, $user, array( $selected ) );
			editorial_rehearsal_assert( 200 === $response->get_status() && array( 0 ) === $normalization_counts && $after === $read(), 'Exact URL replay duplicated a version or changed retained cells.' );
			$outcomes[ $label ] = array(
				'selected_primary_read'  => true,
				'new_identity'           => true,
				'old_source_retained'    => true,
				'exact_retry'            => true,
				'omitted_rows_preserved' => true,
			);
			if ( 'editor' === $label ) {
				$response = $invoke(
					$item,
					$user,
					array(
						array_merge(
							$selected,
							array(
								'id'           => $old,
								'source_value' => 'https://8.8.8.8/ignored',
							)
						),
					)
				);
				$image    = $read();
				editorial_rehearsal_assert( 200 === $response->get_status() && $before['versions'][ $old ]['source_value'] === $image['versions'][ $old ]['source_value'] && '1' === $image['versions'][ $old ]['is_primary'], 'Saved ID changed its immutable source instead of selecting its stored URL.' );
			}
		}
		$ordinary = $roots['ordinary'];
		$old      = $seed( $ordinary, $users['admin'], $token . '-ordinary-old' );
		$response = $invoke(
			$ordinary,
			$users['admin'],
			array(
				array(
					'source_type'  => 'url',
					'source_value' => 'https://8.8.8.8/' . $token . '-ordinary-new',
					'is_primary'   => 1,
				),
			)
		);
		editorial_rehearsal_assert( 200 === $response->get_status() && '1' === $read()['versions'][ $old ]['is_primary'] && ! str_contains( implode( '\n', $queries ), 'is_primary = CASE' ), 'Ordinary item acquired recommendation-only normalization.' );
		$response = $invoke(
			$roots['editor'],
			$users['admin'],
			array(
				array(
					'source_type'  => 'url',
					'source_value' => 'https://8.8.8.8/' . $token . '-no-primary',
				),
			)
		);
		editorial_rehearsal_assert( 200 === $response->get_status() && ! str_contains( implode( '\n', $queries ), 'is_primary = CASE' ), 'No submitted primary acquired an added normalization.' );
		foreach ( array( 'update', 'read' ) as $fault ) {
			$url      = 'https://8.8.8.8/' . $token . '-fault-' . $fault;
			$response = $invoke(
				$roots['editor'],
				$users['admin'],
				array(
					array(
						'source_type'  => 'url',
						'source_value' => $url,
						'is_primary'   => 1,
					),
				),
				$fault
			);
			$stored   = $find_url( $read(), $roots['editor'], $url );
			editorial_rehearsal_assert( 1 === $hits && 500 === $response->get_status() && 'media_version_save_failed' === ( $response->get_data()['code'] ?? null ) && (int) $stored['id'] > 0 && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $queries, true ), 'Native primary completion failure reconstructed success or rolled back a retained created source.' );
		}
		$before   = $read();
		$response = $invoke(
			$roots['member'],
			$users['owner'],
			array(
				array(
					'source_type'  => 'url',
					'source_value' => '',
				),
			)
		);
		$after    = $read();
		editorial_rehearsal_assert( 400 === $response->get_status() && 'rest_recommendation_url_required' === ( $response->get_data()['code'] ?? null ) && $before === $after, 'Established blank selected-link admission changed or inferred deletion.' );
		editorial_rehearsal_assert( 0 === $http && (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 ) === $mail && false === Free_Library_Transaction_State::is_active( $db ), 'Native URL protocol attempted provider/mail I/O or left SQL active.' );
		return array(
			'principals'                       => $outcomes,
			'saved_identity_immutable'         => true,
			'ordinary_and_no_primary_controls' => true,
			'native_failure_retains_sources'   => true,
			'blank_member_url_refused'         => true,
			'whole_form_atomic'                => false,
		);
	} finally {
		if ( is_callable( $filter ) ) {
			remove_filter( 'query', $filter, PHP_INT_MAX );
		}
		remove_filter( 'pre_http_request', $block, PHP_INT_MAX );
		$GLOBALS['wpdb'] = $db;
		try {
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'URL cleanup cannot adopt an active transaction.' );
			foreach ( $owned as $id ) {
				$db->delete( $versions, array( 'item_id' => $id ) );
				$db->delete( $relations, array( 'parent_item_id' => $id ) );
				$db->delete( $memberships, array( 'item_id' => $id ) );
				$db->delete( editorial_rehearsal_table( 'item_author_relationships' ), array( 'item_id' => $id ) );
				editorial_rehearsal_assert( 1 === $db->delete( $items, array( 'id' => $id ) ), 'Owned URL root cleanup failed.' );
			}
			if ( $type_id ) {
				editorial_rehearsal_assert( 1 === $db->delete( $terms, array( 'term_id' => $type_id ) ), 'Owned URL type cleanup failed.' );
			}
			$clean = $read();
			editorial_rehearsal_assert( $original === $clean, 'URL fixture changed unrelated media/reference rows during cleanup.' );
			if ( null === $cache ) {
				$db->delete( $db->options, array( 'option_name' => 'free_library_public_cache_version' ) );
			} else {
				$db->update( $db->options, $cache, array( 'option_name' => 'free_library_public_cache_version' ) );
			}
		} finally {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'free_library_public_cache_version', 'options' );
			if ( $cache_found ) {
				wp_cache_set( 'last_changed', $cache_object, free_library_public_cache_group() );
			} else {
				wp_cache_delete( 'last_changed', free_library_public_cache_group() );
			}
			$db->suppress_errors( $suppression );
			wp_set_current_user( (int) $actor->ID );
			$GLOBALS['current_user'] = $actor;
		}
	}
}

/**
 * Ensure root reference additions preserve unseen historical relationship tuples.
 *
 * @param array $users Existing disposable WordPress principals.
 * @return array Native append-only measurements without whole-form atomicity.
 */
function editorial_rehearsal_reference_additions( array $users ): array {
	global $wpdb;
	$original = $wpdb;
	editorial_rehearsal_assert( 1 === preg_match( '/\Afl_editorial_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $original ) && ! class_exists( 'IARF_LMS_Library_Gateway', false ), 'Reference additions require the idle neutral disposable database.' );
	$actor        = wp_get_current_user();
	$cache_found  = false;
	$cache_object = wp_cache_get( 'last_changed', free_library_public_cache_group(), false, $cache_found );
	$tables       = array();
	foreach ( array( 'items', 'terms', 'term_relationships', 'item_relations', 'item_author_relationships', 'item_versions', 'authors' ) as $logical ) {
		$tables[ $logical ] = editorial_rehearsal_table( $logical );
	}
	$image          = static function () use ( $original, $tables ): array {
		$rows = array();
		foreach ( $tables as $name => $table ) {
			$rows[ $name ] = $original->get_results( $original->prepare( 'SELECT * FROM %i ORDER BY 1', $table ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows[ $name ] ) && '' === $original->last_error, 'Reference addition preimage census failed.' );
		}
		$rows['cache'] = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE option_name = %s', $original->options, 'free_library_public_cache_version' ), ARRAY_A );
		editorial_rehearsal_assert( '' === $original->last_error, 'Reference addition cache census failed.' );
		return $rows;
	};
	$before_fixture = $image();
	$owned          = array();
	$type_id        = 0;
	$db             = null;
	$http           = 0;
	$mail           = (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 );
	$block          = static function () use ( &$http ) {
		++$http;
		return new WP_Error( 'fixture_http_blocked', 'Provider I/O is unavailable in this fixture.' );
	};
	add_filter( 'pre_http_request', $block, PHP_INT_MAX );
	try {
		$db = new Editorial_Hierarchy_Reference_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$db->set_prefix( $original->prefix );
		$db->suppress_errors( true );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Reference addition driver is not idle.' );
		$GLOBALS['wpdb'] = $db;
		wp_set_current_user( $users['admin'] );
		rest_get_server();
		$token = bin2hex( random_bytes( 5 ) );
		editorial_rehearsal_assert(
			1 === $db->insert(
				$tables['terms'],
				array(
					'taxonomy'          => 'type',
					'name'              => 'Reference additions ' . $token,
					'slug'              => 'reference-additions-' . $token,
					'logical_archetype' => 'singular',
					'media_type'        => 'document',
				)
			),
			'Reference addition owned type seed failed.'
		);
		$type_id = (int) $db->insert_id;
		foreach ( array( 'root', 'member', 'old', 'new_a', 'new_b', 'fault_a', 'fault_b' ) as $label ) {
			$id              = editorial_rehearsal_item( 'reference-additions-' . $label . '-' . $token, 'member' === $label ? $users['owner'] : $users['admin'], 'member' === $label ? 'pending' : 'draft', 'member' === $label ? 'public' : 'private' );
			$owned[ $label ] = $id;
			editorial_rehearsal_assert(
				false !== $db->update(
					$tables['items'],
					array(
						'item_author'       => '',
						'is_recommendation' => 'member' === $label ? 1 : 0,
					),
					array( 'id' => $id )
				) && 1 === $db->insert(
					$tables['term_relationships'],
					array(
						'item_id' => $id,
						'term_id' => $type_id,
					)
				),
				'Reference addition owned item/type seed failed.'
			);
		}
		foreach ( array(
			array( $owned['root'], $owned['old'], 'reference', null, '{"opaque":[1,"retain"]}' ),
			array( $owned['root'], $owned['old'], 'reference', -4, '' ),
			array( $owned['root'], $owned['new_a'], 'bibliography', 10, '{"typed":"retain"}' ),
			array( $owned['root'], $owned['new_b'], 'lms_linked', -2, null ),
			array( $owned['member'], $owned['old'], 'reference', 3, '{"member":"retain"}' ),
		) as list( $parent, $child, $family, $order, $metadata ) ) {
			editorial_rehearsal_assert(
				1 === $db->insert(
					$tables['item_relations'],
					array(
						'parent_item_id'    => $parent,
						'child_item_id'     => $child,
						'relation_type'     => $family,
						'menu_order'        => $order,
						'relation_metadata' => $metadata,
					)
				),
				'Reference addition duplicate/opaque/typed witness seed failed.'
			);
		}
		$invoke   = static function ( int $id, int $user, array $extra = array(), string $fault = '' ) use ( $db, $type_id ): WP_REST_Response {
			wp_set_current_user( $user );
			$request = new WP_REST_Request( 'PUT', '/' . Free_Library_REST_API::instance()->get_namespace() . '/items/' . $id );
			$request->set_url_params( array( 'id' => $id ) );
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body(
				wp_json_encode(
					array_merge(
						array(
							'title'        => 'Reference addition metadata',
							'type_term_id' => $type_id,
						),
						$extra
					)
				)
			);
			$db->reference_writes  = 0;
			$db->mutation_attempts = 0;
			$db->controls          = array();
			$db->fault_sites       = 0;
			$db->fault             = $fault;
			try {
				$response = rest_do_request( $request );
			} finally {
				$db->fault = '';
			}
			editorial_rehearsal_assert( $response instanceof WP_REST_Response && get_current_user_id() === $user, 'Reference addition REST response/principal changed.' );
			return $response;
		};
		$before   = $image();
		$response = $invoke( $owned['root'], $users['admin'] );
		editorial_rehearsal_assert( 200 === $response->get_status() && $before['item_relations'] === $image()['item_relations'] && 0 === $db->reference_writes, 'Ordinary metadata PUT replayed an unobserved reference family.' );
		$before    = $image();
		$selection = array( 'reference_additions' => array( $owned['old'], $owned['new_a'], $owned['new_a'], $owned['new_b'] ) );
		$response  = $invoke( $owned['root'], $users['admin'], $selection );
		$after     = $image();
		$added     = array_slice( $after['item_relations'], count( $before['item_relations'] ) );
		editorial_rehearsal_assert( 200 === $response->get_status() && 2 === $db->reference_writes && 2 === count( $added ) && array_slice( $after['item_relations'], 0, count( $before['item_relations'] ) ) === $before['item_relations'], 'Root additions changed existing duplicate/opaque/NULL/negative/typed tuples.' );
		editorial_rehearsal_assert( array( (string) $owned['new_a'], (string) $owned['new_b'] ) === array_column( $added, 'child_item_id' ) && array( '0', '1' ) === array_column( $added, 'menu_order' ) && array( null, null ) === array_column( $added, 'relation_metadata' ) && array( 'reference', 'reference' ) === array_column( $added, 'relation_type' ) && array( (string) $owned['root'], (string) $owned['root'] ) === array_column( $added, 'parent_item_id' ), 'Root additions did not append exact absent targets once in first-seen order.' );
		$response = $invoke( $owned['root'], $users['admin'], $selection );
		editorial_rehearsal_assert( 200 === $response->get_status() && $after['item_relations'] === $image()['item_relations'] && 0 === $db->reference_writes, 'Exact retry appended duplicate reference edges.' );
		$response = $invoke( $owned['member'], $users['owner'], array( 'reference_additions' => array( $owned['new_a'] ) ) );
		editorial_rehearsal_assert( 200 === $response->get_status() && $after['item_relations'] === $image()['item_relations'] && 0 === $db->reference_writes, 'Member recommendation hardening admitted reference additions.' );
		$invalid_outcomes = array();
		foreach ( array(
			array( 'reference_additions' => array( $owned['new_a'], '01' ) ),
			array(
				'references'          => array(),
				'reference_additions' => array(),
			),
		) as $payload ) {
			$before   = $image();
			$response = $invoke( $owned['root'], $users['admin'], $payload );
			$data     = $response->get_data();
			editorial_rehearsal_assert( 400 === $response->get_status() && 'rest_invalid_item_reference_additions' === ( $data['code'] ?? null ) && $before === $image() && 0 === $db->mutation_attempts && array() === $db->controls, 'Malformed/mixed additions reached persistent or transaction effects.' );
			$invalid_outcomes[] = array(
				'status'     => $response->get_status(),
				'field_path' => $data['data']['field_path'] ?? null,
			);
		}
		$failures = array();
		foreach ( array( 'addition-insert-failure', 'addition-postimage-failure' ) as $fault ) {
			$before   = $image();
			$response = $invoke( $owned['root'], $users['admin'], array( 'reference_additions' => array( $owned['fault_a'], $owned['fault_b'] ) ), $fault );
			$after    = $image();
			editorial_rehearsal_assert( 500 === $response->get_status() && 'rest_item_relationship_save_failed' === ( $response->get_data()['code'] ?? null ) && 1 === $db->fault_sites && $before['item_relations'] === $after['item_relations'] && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->controls, true ) && false === Free_Library_Transaction_State::is_active( $db ), 'Native addition failure left reference residue or changed transaction ownership.' );
			$failures[ $fault ] = array(
				'status'                      => $response->get_status(),
				'reference_preimage_retained' => true,
				'whole_form_atomic'           => false,
			);
		}
		editorial_rehearsal_assert( 0 === $http && (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 ) === $mail, 'Reference additions attempted provider HTTP/mail.' );
		return array(
			'ordinary_omission_preserves' => true,
			'append_only_ordered_targets' => true,
			'exact_retry_preserves'       => true,
			'member_additions_stripped'   => true,
			'invalid'                     => $invalid_outcomes,
			'native_failure'              => $failures,
			'whole_form_atomic'           => false,
		);
	} finally {
		remove_filter( 'pre_http_request', $block, PHP_INT_MAX );
		$GLOBALS['wpdb'] = $original;
		try {
			if ( $db instanceof wpdb ) {
				$db->fault = '';
				try {
					editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Reference addition cleanup cannot adopt a transaction.' );
				} finally {
					$db->close();
				}
			}
			foreach ( $owned as $id ) {
				editorial_rehearsal_assert( false !== $original->delete( $tables['item_relations'], array( 'parent_item_id' => $id ) ), 'Reference addition owned edge cleanup failed.' );
				foreach ( array( 'term_relationships', 'item_author_relationships' ) as $family ) {
					editorial_rehearsal_assert( false !== $original->delete( $tables[ $family ], array( 'item_id' => $id ) ), 'Reference addition owned membership cleanup failed.' );
				}
				editorial_rehearsal_assert( 1 === $original->delete( $tables['items'], array( 'id' => $id ) ), 'Reference addition owned item cleanup failed.' );
			}
			if ( $type_id ) {
				editorial_rehearsal_assert( 1 === $original->delete( $tables['terms'], array( 'term_id' => $type_id ) ), 'Reference addition owned type cleanup failed.' );
			}
			if ( null === $before_fixture['cache'] ) {
				$original->delete( $original->options, array( 'option_name' => 'free_library_public_cache_version' ) );
			} else {
				$original->update( $original->options, $before_fixture['cache'], array( 'option_name' => 'free_library_public_cache_version' ) );
			}
			editorial_rehearsal_assert( $before_fixture === $image(), 'Reference addition cleanup did not restore original rows/types/cache.' );
		} finally {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'free_library_public_cache_version', 'options' );
			if ( $cache_found ) {
				wp_cache_set( 'last_changed', $cache_object, free_library_public_cache_group() );
			} else {
				wp_cache_delete( 'last_changed', free_library_public_cache_group() );
			}
			wp_set_current_user( (int) $actor->ID );
			$GLOBALS['current_user'] = $actor;
		}
	}
}

/**
 * Round-trip exact nullable editable credits without changing canonical profiles.
 *
 * @param array $users Existing disposable WordPress principals.
 * @return array Native credit/revision measurements without row-ID or atomicity claims.
 */
function editorial_rehearsal_edit_author_credits( array $users ): array {
	global $wpdb;
	$original = $wpdb;
	editorial_rehearsal_assert( 1 === preg_match( '/\Afl_editorial_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $original ) && ! class_exists( 'IARF_LMS_Library_Gateway', false ), 'Editable credit fixture requires the idle neutral disposable database.' );
	$actor        = wp_get_current_user();
	$cache_found  = false;
	$cache_object = wp_cache_get( 'last_changed', free_library_public_cache_group(), false, $cache_found );
	$tables       = array();
	foreach ( array( 'items', 'authors', 'author_aliases', 'item_author_relationships', 'terms', 'term_relationships', 'item_versions', 'item_relations' ) as $name ) {
		$tables[ $name ] = editorial_rehearsal_table( $name );
	}
	$image           = static function () use ( $original, $tables ): array {
		$rows = array();
		foreach ( $tables as $name => $table ) {
			$rows[ $name ] = $original->get_results( $original->prepare( 'SELECT * FROM %i ORDER BY 1', $table ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows[ $name ] ) && '' === $original->last_error, 'Editable credit native census failed.' );
		}
		$rows['cache'] = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE option_name = %s', $original->options, 'free_library_public_cache_version' ), ARRAY_A );
		editorial_rehearsal_assert( '' === $original->last_error, 'Editable credit cache census failed.' );
		return $rows;
	};
	$before_fixture  = $image();
	$db              = null;
	$owned           = array();
	$author_id       = 0;
	$created_authors = array();
	$type_id         = 0;
	$child_type_id   = 0;
	$http            = 0;
	$mail            = (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 );
	$block           = static function () use ( &$http ) {
		++$http;
		return new WP_Error( 'fixture_http_blocked', 'Provider I/O is unavailable in this fixture.' );
	};
	add_filter( 'pre_http_request', $block, PHP_INT_MAX );
	try {
		$db = new Editorial_Hierarchy_Reference_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$db->set_prefix( $original->prefix );
		$db->suppress_errors( true );
		editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Editable credit fixture driver is not idle.' );
		$GLOBALS['wpdb'] = $db;
		wp_set_current_user( $users['admin'] );
		rest_get_server();
		$token            = bin2hex( random_bytes( 5 ) );
		$structured_first = 'Admission' . $token;
		$structured_name  = $structured_first . ' Person';
		foreach ( array( '0', $structured_name ) as $selected_name ) {
			editorial_rehearsal_assert( array() === array_values( array_filter( $before_fixture['authors'], static fn( array $row ): bool => $selected_name === $row['name'] ) ), 'By-name admission fixture requires its selected canonical names to be absent before seeds.' );
		}
		editorial_rehearsal_assert(
			1 === $db->insert(
				$tables['terms'],
				array(
					'taxonomy'          => 'type',
					'name'              => 'Edit credit ' . $token,
					'slug'              => 'edit-credit-' . $token,
					'logical_archetype' => 'singular',
					'media_type'        => 'document',
				)
			),
			'Editable credit owned type seed failed.'
		);
		$type_id = (int) $db->insert_id;
		editorial_rehearsal_assert(
			1 === $db->insert(
				$tables['authors'],
				array(
					'name'            => 'Canonical profile ' . $token,
					'slug'            => 'edit-credit-author-' . $token,
					'author_type'     => 'custom',
					'entity_type'     => 'person',
					'network_user_id' => 0,
					'bio'             => 'Canonical profile bio remains unchanged.',
					'override_bio'    => 0,
					'override_photo'  => 0,
					'date_created'    => '2026-10-01 12:00:00',
					'date_modified'   => '2026-10-01 12:00:00',
				)
			),
			'Editable credit owned profile seed failed.'
		);
		$author_id = (int) $db->insert_id;
		foreach ( array( 'root', 'member', 'target' ) as $label ) {
			$id              = editorial_rehearsal_item( 'edit-credit-' . $label . '-' . $token, 'member' === $label ? $users['owner'] : $users['admin'], 'member' === $label ? 'pending' : 'draft', 'member' === $label ? 'public' : 'private' );
			$owned[ $label ] = $id;
			editorial_rehearsal_assert(
				false !== $db->update(
					$tables['items'],
					array(
						'item_author'       => '',
						'is_recommendation' => 'member' === $label ? 1 : 0,
					),
					array( 'id' => $id )
				) && 1 === $db->insert(
					$tables['term_relationships'],
					array(
						'item_id' => $id,
						'term_id' => $type_id,
					)
				),
				'Editable credit owned item/type seed failed.'
			);
		}
		foreach ( array(
			'root'   => $users['admin'],
			'member' => $users['owner'],
		) as $label => $principal_id ) {
			$item_id = $owned[ $label ];
			editorial_rehearsal_assert(
				1 === $db->insert(
					$tables['item_versions'],
					array(
						'item_id'          => $item_id,
						'author_id'        => $principal_id,
						'source_type'      => 'url',
						'source_value'     => 'https://8.8.8.8/edit-credit-' . $label . '-' . $token,
						'file_type'        => 'url',
						'version_role'     => 'main',
						'timeline_group'   => 'original',
						'language_code'    => 'en',
						'is_primary'       => 1,
						'readiness_status' => 'ready',
						'date_created'     => '2026-10-01 12:00:00',
					)
				),
				'Editable credit owned media witness seed failed.'
			);
			editorial_rehearsal_assert(
				1 === $db->insert(
					$tables['item_relations'],
					array(
						'parent_item_id'    => $item_id,
						'child_item_id'     => $owned['target'],
						'relation_type'     => 'reference',
						'relation_metadata' => '{"opaque":"retain"}',
						'menu_order'        => null,
					)
				),
				'Editable credit owned relation witness seed failed.'
			);
		}
		$witness      = $image();
		$get_edit     = static function ( int $item_id ): array {
			$request = new WP_REST_Request( 'GET', '/' . Free_Library_REST_API::instance()->get_namespace() . '/items/' . $item_id );
			$request->set_url_params( array( 'id' => $item_id ) );
			$request->set_query_params( array( 'context' => 'edit' ) );
			$response = rest_do_request( $request );
			editorial_rehearsal_assert( $response instanceof WP_REST_Response && 200 === $response->get_status(), 'Editable credit GET failed actual REST admission.' );
			$data = $response->get_data();
			editorial_rehearsal_assert( is_array( $data ) && $item_id === $data['id'] && is_int( $data['parent_id'] ) && $data['parent_id'] >= 0 && is_string( $data['status'] ) && '' !== $data['status'] && is_int( $data['content_revision'] ) && $data['content_revision'] > 0 && is_array( $data['authors'] ) && 1 === count( $data['authors'] ) && is_array( $data['terms'] ) && is_array( $data['versions'] ) && is_array( $data['collections'] ) && is_array( $data['structure'] ) && is_array( $data['auxiliary'] ), 'Actual edit GET did not return its complete canonical envelope.' );
			return $data;
		};
		$measurements = array();
		foreach ( array(
			'admin'  => array( $owned['root'], $users['admin'] ),
			'member' => array( $owned['member'], $users['owner'] ),
		) as $principal => list( $item_id, $principal_id ) ) {
			wp_set_current_user( $principal_id );
			foreach ( array( null, '', '0', 'Printed credit', 'Printed \ literal credit' ) as $credit ) {
				editorial_rehearsal_assert(
					false !== $db->delete( $tables['item_author_relationships'], array( 'item_id' => $item_id ) ) && 1 === $db->insert(
						$tables['item_author_relationships'],
						array(
							'item_id'      => $item_id,
							'author_id'    => $author_id,
							'author_role'  => 'author',
							'display_name' => $credit,
							'sort_order'   => 0,
						)
					),
					'Editable credit canonical tuple seed failed.'
				);
				$other_authors = array_values( array_filter( $image()['item_author_relationships'], static fn( array $row ): bool => $item_id !== (int) $row['item_id'] ) );
				$data          = $get_edit( $item_id );
				$author        = $data['authors'][0];
				editorial_rehearsal_assert( (string) $author_id === (string) $author['id'] && 'author' === $author['role'] && array_key_exists( 'display_name', $author ) && $credit === $author['display_name'], 'Actual edit GET replaced or altered the stored nullable credit.' );
				$request = new WP_REST_Request( 'PUT', '/' . Free_Library_REST_API::instance()->get_namespace() . '/items/' . $item_id );
				$request->set_url_params( array( 'id' => $item_id ) );
				$request->set_header( 'content-type', 'application/json' );
				$request->set_body(
					wp_json_encode(
						array(
							'item_title'        => $data['title'],
							'taxonomies'        => array( 'type' => $type_id ),
							'expected_revision' => $data['content_revision'],
							'authors'           => array(
								array(
									'author_id'    => (int) $author['id'],
									'role'         => $author['role'],
									'display_name' => $author['display_name'],
								),
							),
							'post_to_activity'  => false,
						)
					)
				);
				$response = rest_do_request( $request );
				editorial_rehearsal_assert( $response instanceof WP_REST_Response && 200 === $response->get_status(), 'Editable credit round-trip metadata save failed actual REST admission.' );
				$stored = $db->get_results( $db->prepare( 'SELECT author_id, author_role, display_name, sort_order FROM %i WHERE item_id = %d ORDER BY sort_order ASC, id ASC', $tables['item_author_relationships'], $item_id ), ARRAY_A );
				editorial_rehearsal_assert(
					'' === $db->last_error && array(
						array(
							'author_id'    => (string) $author_id,
							'author_role'  => 'author',
							'display_name' => $credit,
							'sort_order'   => '0',
						),
					) === $stored,
					'Real writer changed the canonical author identity, role or nullable credit.'
				);
				$after = $image();
				editorial_rehearsal_assert( array_values( array_filter( $after['item_author_relationships'], static fn( array $row ): bool => $item_id !== (int) $row['item_id'] ) ) === $other_authors, 'Credit round-trip changed another item author relationship.' );
				editorial_rehearsal_assert( $witness['authors'] === $after['authors'] && $witness['item_versions'] === $after['item_versions'] && $witness['item_relations'] === $after['item_relations'], 'Edit credit round-trip changed canonical profiles or unrelated media/reference witnesses.' );
				$readback = $get_edit( $item_id );
				editorial_rehearsal_assert( $credit === $readback['authors'][0]['display_name'], 'Saved credit did not survive the next actual edit read.' );
				$measurements[ $principal ][] = array(
					'credit'            => $credit,
					'revision_read'     => $data['content_revision'],
					'revision_after'    => $readback['content_revision'],
					'profile_unchanged' => true,
				);
			}
			editorial_rehearsal_assert( get_current_user_id() === $principal_id, 'Editable credit principal changed during its own item round trip.' );
		}
		wp_set_current_user( $users['admin'] );
		editorial_rehearsal_assert(
			1 === $db->insert(
				$tables['terms'],
				array(
					'taxonomy'          => 'type',
					'name'              => 'Edit credit auxiliary ' . $token,
					'slug'              => 'edit-credit-auxiliary-' . $token,
					'logical_archetype' => 'auxiliary',
					'media_type'        => 'document',
				)
			),
			'Nested editable credit owned auxiliary type seed failed.'
		);
		$child_type_id = (int) $db->insert_id;
		editorial_rehearsal_assert(
			1 === $db->delete( $tables['term_relationships'], array( 'item_id' => $owned['target'] ) )
			&& 1 === $db->insert(
				$tables['term_relationships'],
				array(
					'item_id' => $owned['target'],
					'term_id' => $child_type_id,
				)
			),
			'Nested editable credit owned auxiliary membership seed failed.'
		);
		editorial_rehearsal_assert( 1 === $db->update( $tables['items'], array( 'parent_id' => $owned['root'] ), array( 'id' => $owned['target'] ) ), 'Nested editable credit owned child attachment failed.' );
		$nested_measurements = array();
		foreach ( array( null, '', '0', 'Printed credit', 'Printed \ literal credit' ) as $credit ) {
			editorial_rehearsal_assert(
				false !== $db->delete( $tables['item_author_relationships'], array( 'item_id' => $owned['target'] ) ) && 1 === $db->insert(
					$tables['item_author_relationships'],
					array(
						'item_id'      => $owned['target'],
						'author_id'    => $author_id,
						'author_role'  => 'author',
						'display_name' => $credit,
						'sort_order'   => 0,
					)
				),
				'Nested editable credit canonical tuple seed failed.'
			);
			$before        = $image();
			$other_authors = array_values( array_filter( $before['item_author_relationships'], static fn( array $row ): bool => $owned['target'] !== (int) $row['item_id'] ) );
			$data          = $get_edit( $owned['root'] );
			editorial_rehearsal_assert( 1 === count( $data['auxiliary'] ) && is_array( $data['auxiliary'][0] ) && $owned['target'] === (int) $data['auxiliary'][0]['id'], 'Nested edit GET did not return the exact owned auxiliary child.' );
			$child = $data['auxiliary'][0];
			editorial_rehearsal_assert( $owned['root'] === (int) $child['parent_id'] && $child_type_id === (int) $child['type_term_id'] && is_string( $child['language_code'] ) && is_array( $child['authors'] ) && 1 === count( $child['authors'] ), 'Nested edit GET lost its owned parent, current type, language or contributor envelope.' );
			$author = $child['authors'][0];
			editorial_rehearsal_assert( (string) $author_id === (string) $author['id'] && 'author' === $author['role'] && array_key_exists( 'display_name', $author ) && $credit === $author['display_name'], 'Nested edit GET replaced or altered its canonical identity, role or nullable credit.' );
			$request = new WP_REST_Request( 'PUT', '/' . Free_Library_REST_API::instance()->get_namespace() . '/items/' . $owned['root'] );
			$request->set_url_params( array( 'id' => $owned['root'] ) );
			$request->set_header( 'content-type', 'application/json' );
			$request->set_body(
				wp_json_encode(
					array(
						'item_title'        => $data['title'],
						'taxonomies'        => array( 'type' => $type_id ),
						'expected_revision' => $data['content_revision'],
						'post_to_activity'  => false,
						'auxiliary'         => array(
							array(
								'item_id'       => $owned['target'],
								'title'         => $child['title'],
								'type_term_id'  => $child['type_term_id'],
								'language_code' => $child['language_code'],
								'authors'       => array(
									array(
										'author_id'    => (int) $author['id'],
										'role'         => $author['role'],
										'display_name' => $author['display_name'],
									),
								),
								'versions'      => array(),
								'structure'     => array(),
								'auxiliary'     => array(),
							),
						),
					)
				)
			);
			$response      = rest_do_request( $request );
			$response_data = $response instanceof WP_REST_Response ? $response->get_data() : array();
			editorial_rehearsal_assert(
				$response instanceof WP_REST_Response && 200 === $response->get_status() && get_current_user_id() === $users['admin'],
				'Nested editable credit save failed actual REST admission or changed its administrator principal: ' . wp_json_encode(
					array(
						'status' => $response instanceof WP_REST_Response ? $response->get_status() : 0,
						'code'   => is_array( $response_data ) ? ( $response_data['code'] ?? '' ) : '',
						'data'   => is_array( $response_data ) ? ( $response_data['data'] ?? null ) : null,
					)
				)
			);
			$stored = $original->get_results( $original->prepare( 'SELECT author_id, author_role, display_name, sort_order FROM %i WHERE item_id = %d ORDER BY sort_order ASC, id ASC', $tables['item_author_relationships'], $owned['target'] ), ARRAY_A );
			editorial_rehearsal_assert(
				'' === $original->last_error && array(
					array(
						'author_id'    => (string) $author_id,
						'author_role'  => 'author',
						'display_name' => $credit,
						'sort_order'   => '0',
					),
				) === $stored,
				'Nested real writer changed the canonical author identity, role or nullable credit.'
			);
			$readback = $get_edit( $owned['root'] );
			$after    = $image();
			editorial_rehearsal_assert( $before['authors'] === $after['authors'] && $before['item_versions'] === $after['item_versions'] && $before['item_relations'] === $after['item_relations'] && array_values( array_filter( $after['item_author_relationships'], static fn( array $row ): bool => $owned['target'] !== (int) $row['item_id'] ) ) === $other_authors, 'Nested credit round-trip changed canonical profiles, media/references or another item author relationship.' );
			$target_rows = array_values( array_filter( $after['items'], static fn( array $row ): bool => $owned['target'] === (int) $row['id'] ) );
			editorial_rehearsal_assert( 1 === count( $target_rows ) && $owned['root'] === (int) $target_rows[0]['parent_id'], 'Nested credit save detached or replaced the owned target.' );
			editorial_rehearsal_assert( 1 === count( $readback['auxiliary'] ) && $owned['target'] === (int) $readback['auxiliary'][0]['id'] && $child_type_id === (int) $readback['auxiliary'][0]['type_term_id'] && 1 === count( $readback['auxiliary'][0]['authors'] ) && (string) $author_id === (string) $readback['auxiliary'][0]['authors'][0]['id'] && 'author' === $readback['auxiliary'][0]['authors'][0]['role'] && array_key_exists( 'display_name', $readback['auxiliary'][0]['authors'][0] ) && $credit === $readback['auxiliary'][0]['authors'][0]['display_name'], 'Saved nested canonical identity, role, type or nullable credit did not survive the next recursive edit GET.' );
			$nested_measurements[] = array(
				'credit'              => $credit,
				'revision_read'       => $data['content_revision'],
				'revision_after'      => $readback['content_revision'],
				'canonical_author_id' => $author_id,
				'parent_retained'     => true,
				'witnesses_unchanged' => true,
			);
		}
		$submit_authors = static function ( int $item_id, int $principal_id, $authors, bool $creating = false ) use ( $get_edit, $type_id ): array {
			wp_set_current_user( $principal_id );
			$data    = $creating ? null : $get_edit( $item_id );
			$request = new WP_REST_Request( $creating ? 'POST' : 'PUT', '/' . Free_Library_REST_API::instance()->get_namespace() . '/items' . ( $creating ? '' : '/' . $item_id ) );
			if ( ! $creating ) {
				$request->set_url_params( array( 'id' => $item_id ) );
			}
			$request->set_header( 'content-type', 'application/json' );
			$payload = array(
				'item_title'       => $creating ? 'Contributor admission refusal' : $data['title'],
				'taxonomies'       => array( 'type' => $type_id ),
				'authors'          => $authors,
				'post_to_activity' => false,
			);
			if ( $creating ) {
				$payload['is_recommendation'] = 1;
				$payload['versions']          = array(
					array(
						'source_type'  => 'url',
						'source_value' => 'https://8.8.8.8/contributor-admission',
					),
				);
			} else {
				$payload['expected_revision'] = $data['content_revision'];
			}
			$request->set_body( wp_json_encode( $payload ) );
			$response = rest_do_request( $request );
			editorial_rehearsal_assert( $response instanceof WP_REST_Response && get_current_user_id() === $principal_id, 'Contributor admission REST principal or response changed.' );
			return array( $response, $creating ? null : $data['content_revision'] );
		};
		$refusals       = array();
		foreach ( array(
			'admin_update'  => array( $owned['root'], $users['admin'], false ),
			'member_update' => array( $owned['member'], $users['owner'], false ),
			'member_create' => array( 0, $users['owner'], true ),
		) as $route => list( $item_id, $principal_id, $creating ) ) {
			$negative_inputs = array(
				'padded_id'     => array(
					array(
						array(
							'author_id' => '0' . $author_id,
							'name'      => 'No selector fallback',
						),
					),
					'authors[0].author_id',
				),
				'malformed_row' => array( array( false ), 'authors[0]' ),
				'null_family'   => array( null, 'authors' ),
			);
			if ( 'admin_update' !== $route ) {
				$negative_inputs['structured_only_stripped'] = array(
					array(
						array(
							'author_id'     => 0,
							'is_structured' => true,
							'entity_type'   => 'person',
							'first_name'    => $structured_first,
							'last_name'     => 'Person',
						),
					),
					'authors[0].name',
				);
			}
			foreach ( $negative_inputs as $case => list( $authors, $field_path ) ) {
				$before                      = $image();
				list( $response, $revision ) = $submit_authors( $item_id, $principal_id, $authors, $creating );
				$data                        = $response->get_data();
				editorial_rehearsal_assert( 400 === $response->get_status() && 'rest_invalid_author' === ( $data['code'] ?? null ) && ( $data['data']['field_path'] ?? null ) === $field_path && $before === $image(), 'Real contributor selector/family/row refusal changed a native table/cache preimage or its addressed400.' );
				$refusals[ $route ][ $case ] = array(
					'status'             => $response->get_status(),
					'field_path'         => $field_path,
					'revision_read'      => $revision,
					'preimage_unchanged' => true,
				);
			}
		}
		$by_name = array();
		foreach ( array(
			'admin_structured' => array(
				$owned['root'],
				$users['admin'],
				$structured_name,
				array(
					'author_id'     => 0,
					'is_structured' => true,
					'entity_type'   => 'person',
					'first_name'    => $structured_first,
					'last_name'     => 'Person',
					'type'          => 'custom',
					'role'          => 'author',
				),
			),
			'member_zero_text' => array(
				$owned['member'],
				$users['owner'],
				'0',
				array(
					'author_id'       => 0,
					'name'            => '0',
					'role'            => 'author',
					'is_structured'   => true,
					'entity_type'     => 'organization',
					'first_name'      => 'Strip member structured identity',
					'bio'             => 'Strip member shared profile',
					'network_user_id' => $users['admin'],
				),
			),
		) as $case => list( $item_id, $principal_id, $expected_name, $row ) ) {
			$before                      = $image();
			list( $response, $revision ) = $submit_authors( $item_id, $principal_id, array( $row ) );
			$after                       = $image();
			$new_profiles                = array_values( array_filter( $after['authors'], static fn( array $profile ): bool => ! in_array( $profile['id'], array_column( $before['authors'], 'id' ), true ) ) );
			foreach ( $new_profiles as $profile ) {
				$created_authors[] = (int) $profile['id'];
			}
			editorial_rehearsal_assert( 200 === $response->get_status() && 1 === count( $new_profiles ), 'Real by-name row did not resolve to exactly one new owned canonical profile.' );
			$profile = $new_profiles[0];
			editorial_rehearsal_assert( $expected_name === $profile['name'] && 'custom' === $profile['author_type'] && 'person' === $profile['entity_type'], 'Real by-name canonical profile has the wrong admitted identity or classification.' );
			if ( 'admin_structured' === $case ) {
				editorial_rehearsal_assert( '1' === $profile['is_structured'] && $structured_first === $profile['first_name'] && 'Person' === $profile['last_name'], 'Editor structured-only profile did not retain its existing structured writer behavior.' );
			} else {
				editorial_rehearsal_assert( '0' === $profile['is_structured'] && '0' === $profile['network_user_id'] && '' === $profile['first_name'] && '' === $profile['last_name'] && '' === $profile['bio'], 'Member zero-text identity smuggled structured, Network or shared profile fields.' );
			}
			$stored = $db->get_results( $db->prepare( 'SELECT author_id, author_role, display_name FROM %i WHERE item_id = %d', $tables['item_author_relationships'], $item_id ), ARRAY_A );
			editorial_rehearsal_assert(
				'' === $db->last_error && array(
					array(
						'author_id'    => $profile['id'],
						'author_role'  => 'author',
						'display_name' => null,
					),
				) === $stored && array_values(
					array_filter(
						$after['authors'],
						static fn( array $existing ): bool => $profile['id'] !== $existing['id']
					)
				) === $before['authors'] && $before['author_aliases'] === $after['author_aliases'] && $witness['item_versions'] === $after['item_versions'] && $witness['item_relations'] === $after['item_relations'],
				'By-name resolution changed another profile/media/reference or lost the admitted canonical relationship.'
			);
			$readback = $get_edit( $item_id );
			editorial_rehearsal_assert( (string) $profile['id'] === (string) $readback['authors'][0]['id'] && null === $readback['authors'][0]['display_name'], 'By-name save did not survive its actual edit read.' );
			$by_name[ $case ] = array(
				'canonical_name'         => $profile['name'],
				'revision_read'          => $revision,
				'revision_after'         => $readback['content_revision'],
				'canonical_relationship' => true,
			);
		}
		editorial_rehearsal_assert( 0 === $http && (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 ) === $mail && false === Free_Library_Transaction_State::is_active( $db ), 'Editable credit protocol attempted HTTP/mail or changed actor/transaction ownership.' );
		return array(
			'measurements'                => $measurements,
			'nested_measurements'         => $nested_measurements,
			'contributor_refusals'        => $refusals,
			'by_name_resolution'          => $by_name,
			'real_edit_rest'              => true,
			'canonical_profile_unchanged' => true,
			'whole_form_atomic'           => false,
		);
	} finally {
		remove_filter( 'pre_http_request', $block, PHP_INT_MAX );
		$GLOBALS['wpdb'] = $original;
		try {
			if ( $db instanceof wpdb ) {
				try {
					editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Editable credit cleanup cannot adopt a transaction.' );
				} finally {
					editorial_rehearsal_assert( true === $db->close(), 'Editable credit private fixture connection did not close.' );
				}
			}
			foreach ( $owned as $id ) {
				foreach ( array( 'item_author_relationships', 'term_relationships', 'item_versions' ) as $name ) {
					editorial_rehearsal_assert( false !== $original->delete( $tables[ $name ], array( 'item_id' => $id ) ), 'Editable credit owned membership/media cleanup failed.' );
				}
				editorial_rehearsal_assert( false !== $original->delete( $tables['item_relations'], array( 'parent_item_id' => $id ) ) && 1 === $original->delete( $tables['items'], array( 'id' => $id ) ), 'Editable credit owned item/relation cleanup failed.' );
			}
			foreach ( $created_authors as $created_id ) {
				editorial_rehearsal_assert( 1 === $original->delete( $tables['authors'], array( 'id' => $created_id ) ), 'Contributor admission owned created profile cleanup failed.' );
			}
			if ( $author_id ) {
				editorial_rehearsal_assert( 1 === $original->delete( $tables['authors'], array( 'id' => $author_id ) ), 'Editable credit owned author cleanup failed.' );
			}
			if ( $type_id ) {
				editorial_rehearsal_assert( 1 === $original->delete( $tables['terms'], array( 'term_id' => $type_id ) ), 'Editable credit owned type cleanup failed.' );
			}
			if ( $child_type_id ) {
				editorial_rehearsal_assert( 1 === $original->delete( $tables['terms'], array( 'term_id' => $child_type_id ) ), 'Editable credit owned auxiliary type cleanup failed.' );
			}
			if ( null === $before_fixture['cache'] ) {
				$original->delete( $original->options, array( 'option_name' => 'free_library_public_cache_version' ) );
			} else {
				$original->update( $original->options, $before_fixture['cache'], array( 'option_name' => 'free_library_public_cache_version' ) );
			}
			editorial_rehearsal_assert( $before_fixture === $image() && false === Free_Library_Transaction_State::is_active( $original ), 'Editable credit cleanup did not restore the full preimage and idle original driver.' );
		} finally {
			wp_cache_delete( 'alloptions', 'options' );
			wp_cache_delete( 'notoptions', 'options' );
			wp_cache_delete( 'free_library_public_cache_version', 'options' );
			if ( $cache_found ) {
				wp_cache_set( 'last_changed', $cache_object, free_library_public_cache_group() );
			} else {
				wp_cache_delete( 'last_changed', free_library_public_cache_group() );
			}
			wp_set_current_user( (int) $actor->ID );
			$GLOBALS['current_user'] = $actor;
		}
	}
}
