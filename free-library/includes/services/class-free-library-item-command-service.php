<?php
/**
 * Free Library item command service.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-own-works.php';

if ( ! class_exists( 'Free_Library_Item_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-item-input.php';
}

if ( ! class_exists( 'Free_Library_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-input.php';
}

if ( ! class_exists( 'Free_Library_Media_Storage_Migration' ) ) {
	require_once __DIR__ . '/class-free-library-media-storage-migration.php';
}
if ( ! class_exists( 'Free_Library_Localization_Service' ) ) {
	require_once __DIR__ . '/class-free-library-localization-service.php';
}
if ( ! class_exists( 'Free_Library_Group_Adapter' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-group-adapter.php';
}
if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php';
}
if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-policy-service.php';
}

/**
 * Bounded revision-checked editorial commands for item metadata and relations.
 *
 * This service deliberately owns neither transport nor provider work.  The
 * REST and MCP surfaces normalize/execute through these methods, while the
 * existing full-form writer remains available for its compatibility callers.
 *
 * @phpstan-type ItemCommandPatch array{
 *     expected_revision:int,
 *     title?:string,
 *     description?:string,
 *     date_display?:string,
 *     date_end?:string|null,
 *     publisher?:string,
 *     container_title?:string,
 *     identifier_1?:string,
 *     identifier_2?:string,
 *     part_detail_1?:string,
 *     part_detail_2?:string,
 *     extent?:string,
 *     visibility?:'public'|'private'
 * }
 * @phpstan-type ItemCommandRelations array{
 *     expected_revision:int,
 *     family:string,
 *     mode:string,
 *     values:list<int|array{author_id:int,role:string,display_name?:string|null}>,
 *     taxonomy?:string
 * }
 * @phpstan-type ItemCommandSnapshot array{
 *     map:array<array-key,array<string,mixed>>,
 *     order:list<int|string>
 * }
 * @phpstan-type ItemCommandCollections array<int,array{id:int,author_id:int,bp_group_id:int}>
 * @phpstan-type ItemCommandPlan array{
 *     actor_id:int,
 *     family:string,
 *     current:ItemCommandSnapshot,
 *     desired_map:array<array-key,array<string,mixed>>,
 *     desired_order:list<int|string>,
 *     added:list<array<string,mixed>>,
 *     removed:list<array<string,mixed>>,
 *     updated:list<array<string,mixed>>,
 *     changed:bool,
 *     changes:array<string,mixed>
 * }
 * @phpstan-type ItemCommandResult array{
 *     id:int,
 *     content_revision:int,
 *     changed:bool,
 *     command:string,
 *     changes:array<string,mixed>,
 *     preview?:true
 * }
 */
class Free_Library_Item_Command_Service {
	private const PATCH_FIELDS = array(
		'title',
		'description',
		'date_display',
		'date_end',
		'publisher',
		'container_title',
		'identifier_1',
		'identifier_2',
		'part_detail_1',
		'part_detail_2',
		'extent',
		'visibility',
	);

	private const RELATION_FIELDS = array( 'expected_revision', 'family', 'mode', 'values', 'taxonomy' );

	/**
	 * Character widths of the bounded item columns this patch can write.
	 *
	 * Mirrors the items-table DDL owned by Free_Library_Migration:
	 * date_display VARCHAR(255); identifier_1/2, part_detail_1/2 and extent
	 * VARCHAR(50).
	 *
	 * @var array<string,int>
	 */
	private const PATCH_FIELD_MAX_CHARS = array(
		'date_display'  => 255,
		'identifier_1'  => 50,
		'identifier_2'  => 50,
		'part_detail_1' => 50,
		'part_detail_2' => 50,
		'extent'        => 50,
	);

	/**
	 * Normalize raw item metadata patch data.
	 *
	 * @param mixed $data Raw item metadata patch payload.
	 * @return ItemCommandPatch|WP_Error Normalized patch or validation error.
	 */
	public static function normalize_patch( $data ) {
		if ( ! is_array( $data ) ) {
			return self::validation_error( 'item_command_invalid_patch', __( 'The item patch must be an object.', 'free-library' ) );
		}
		foreach ( array_keys( $data ) as $key ) {
			if ( 'expected_revision' !== $key && ! in_array( $key, self::PATCH_FIELDS, true ) ) {
				return self::validation_error( 'item_command_unknown_field', __( 'The item patch contains an unsupported field.', 'free-library' ), array( 'field' => (string) $key ) );
			}
		}
		if ( ! array_key_exists( 'expected_revision', $data ) ) {
			return self::validation_error( 'item_command_revision_required', __( 'An expected item revision is required.', 'free-library' ) );
		}
		$revision = self::positive_integer( $data['expected_revision'] );
		if ( false === $revision ) {
			return self::validation_error( 'item_command_invalid_revision', __( 'The expected item revision must be a positive integer.', 'free-library' ) );
		}

		$normalized = array( 'expected_revision' => $revision );
		foreach ( self::PATCH_FIELDS as $field ) {
			if ( ! array_key_exists( $field, $data ) ) {
				continue;
			}
			if ( ! is_string( $data[ $field ] ) ) {
				return self::validation_error( 'item_command_invalid_field', __( 'Item patch fields must be strings.', 'free-library' ), array( 'field' => $field ) );
			}
			if ( 'visibility' === $field ) {
				if ( ! in_array( $data[ $field ], array( 'public', 'private' ), true ) ) {
					return self::validation_error( 'item_command_invalid_visibility', __( 'Item visibility must be public or private.', 'free-library' ), array( 'field' => 'visibility' ) );
				}
				$normalized['visibility'] = $data[ $field ];
				continue;
			}
			if ( 'date_end' === $field ) {
				$value = Free_Library_Item_Input::normalize_date_end( $data[ $field ] );
				if ( is_wp_error( $value ) ) {
					return $value;
				}
				$normalized[ $field ] = $value;
				continue;
			}
			$value = 'description' === $field
				? wp_kses_post( $data[ $field ] )
				: sanitize_text_field( $data[ $field ] );
			if ( isset( self::PATCH_FIELD_MAX_CHARS[ $field ] ) && null === Free_Library_Input::bounded_string( $value, self::PATCH_FIELD_MAX_CHARS[ $field ] ) ) {
				return self::validation_error( 'item_command_invalid_field', __( 'An item patch field exceeds its stored length.', 'free-library' ), array( 'field' => $field ) );
			}
			if ( 'title' === $field && '' === trim( $value ) ) {
				return self::validation_error( 'item_command_invalid_title', __( 'The item title cannot be empty.', 'free-library' ) );
			}
			$normalized[ $field ] = $value;
		}
		return $normalized;
	}

	/**
	 * Normalize raw item relation command data.
	 *
	 * @param mixed $data Raw item relation command payload.
	 * @return ItemCommandRelations|WP_Error Normalized relation command or validation error.
	 */
	public static function normalize_relations( $data ) {
		if ( ! is_array( $data ) ) {
			return self::validation_error( 'item_command_invalid_relations', __( 'The item relations command must be an object.', 'free-library' ) );
		}
		foreach ( array_keys( $data ) as $key ) {
			if ( ! in_array( $key, self::RELATION_FIELDS, true ) ) {
				return self::validation_error( 'item_command_unknown_relation_field', __( 'The item relations command contains an unsupported field.', 'free-library' ), array( 'field' => (string) $key ) );
			}
		}
		if ( ! array_key_exists( 'expected_revision', $data ) ) {
			return self::validation_error( 'item_command_revision_required', __( 'An expected item revision is required.', 'free-library' ) );
		}
		$revision = self::positive_integer( $data['expected_revision'] );
		if ( false === $revision ) {
			return self::validation_error( 'item_command_invalid_revision', __( 'The expected item revision must be a positive integer.', 'free-library' ) );
		}
		if ( ! is_string( $data['family'] ?? null ) || ! in_array( $data['family'], array( 'authors', 'taxonomies', 'collections' ), true ) ) {
			return self::validation_error( 'item_command_invalid_relation_family', __( 'The item relation family is invalid.', 'free-library' ) );
		}
		if ( ! is_string( $data['mode'] ?? null ) || ! in_array( $data['mode'], array( 'replace', 'add', 'remove' ), true ) ) {
			return self::validation_error( 'item_command_invalid_relation_mode', __( 'The item relation mode is invalid.', 'free-library' ) );
		}
		if ( ! array_key_exists( 'values', $data ) || ! is_array( $data['values'] ) ) {
			return self::validation_error( 'item_command_invalid_relation_values', __( 'Relation values must be an array.', 'free-library' ) );
		}
		if ( ! array_is_list( $data['values'] ) ) {
			return self::validation_error( 'item_command_invalid_relation_values', __( 'Relation values must be a JSON list.', 'free-library' ) );
		}
		if ( count( $data['values'] ) > 500 ) {
			return self::validation_error( 'item_command_relation_limit', __( 'An item relation command may contain at most 500 values.', 'free-library' ) );
		}
		if ( 'taxonomies' === $data['family'] ) {
			if ( ! array_key_exists( 'taxonomy', $data ) || 'content_category' !== $data['taxonomy'] ) {
				return self::validation_error( 'item_command_invalid_taxonomy', __( 'Only the content category taxonomy may be changed by this command.', 'free-library' ) );
			}
		} elseif ( array_key_exists( 'taxonomy', $data ) ) {
			return self::validation_error( 'item_command_unexpected_taxonomy', __( 'A taxonomy selector is valid only for taxonomy relations.', 'free-library' ) );
		}

		$normalized_values = array();
		$seen              = array();
		foreach ( $data['values'] as $value ) {
			if ( 'authors' === $data['family'] ) {
				if ( ! is_array( $value ) || ! array_key_exists( 'author_id', $value ) || ( 'remove' === $data['mode'] && array_key_exists( 'display_name', $value ) ) ) {
					return self::validation_error( 'item_command_invalid_author_relation', __( 'The author relation value is invalid.', 'free-library' ) );
				}
				foreach ( array_keys( $value ) as $key ) {
					if ( ! in_array( $key, array( 'author_id', 'role', 'display_name' ), true ) ) {
						return self::validation_error( 'item_command_invalid_author_relation', __( 'The author relation value is invalid.', 'free-library' ) );
					}
				}
				$author_id = self::positive_integer( $value['author_id'] );
				if ( false === $author_id ) {
					return self::validation_error( 'item_command_invalid_author_relation', __( 'The author ID must be a positive integer.', 'free-library' ) );
				}
				$role = array_key_exists( 'role', $value ) ? $value['role'] : 'author';
				if ( ! is_string( $role ) || ! preg_match( '/\A[a-z][a-z0-9_-]{0,19}\z/D', $role ) ) {
					return self::validation_error( 'item_command_invalid_author_role', __( 'The author role is invalid.', 'free-library' ) );
				}
				$entry = array(
					'author_id' => $author_id,
					'role'      => $role,
				);
				if ( array_key_exists( 'display_name', $value ) ) {
					if ( null !== $value['display_name'] && ! is_string( $value['display_name'] ) ) {
						return self::validation_error( 'item_command_invalid_display_name', __( 'An author display name must be text or null.', 'free-library' ) );
					}
					$entry['display_name'] = null === $value['display_name'] ? null : sanitize_text_field( $value['display_name'] );
					if ( null !== $entry['display_name'] && self::unicode_length( $entry['display_name'] ) > 255 ) {
						return self::validation_error( 'item_command_invalid_display_name', __( 'The author display name is too long.', 'free-library' ) );
					}
				}
				$key = $author_id . ':' . $role;
			} else {
				if ( false === self::positive_integer( $value ) ) {
					return self::validation_error( 'item_command_invalid_relation_id', __( 'Relation IDs must be positive integers.', 'free-library' ) );
				}
				$entry = self::positive_integer( $value );
				$key   = (string) $entry;
			}
			if ( isset( $seen[ $key ] ) ) {
				return self::validation_error( 'item_command_duplicate_relation', __( 'Relation values must be unique.', 'free-library' ) );
			}
			$seen[ $key ]        = true;
			$normalized_values[] = $entry;
		}

		$normalized = array(
			'expected_revision' => $revision,
			'family'            => $data['family'],
			'mode'              => $data['mode'],
			'values'            => $normalized_values,
		);
		if ( 'taxonomies' === $data['family'] ) {
			$normalized['taxonomy'] = 'content_category';
		}
		return $normalized;
	}

	/**
	 * Preview a revision-checked metadata patch for an item.
	 *
	 * @param mixed $item_id Requested item identifier before admission.
	 * @param mixed $data Raw item metadata patch payload.
	 * @param mixed $actor_id Explicit actor identifier before admission.
	 * @return ItemCommandResult|WP_Error Constructed command result or error.
	 */
	public function preview_patch( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_patch( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$row = $this->authorize_item( $item_id, $actor_id, false );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( (int) ( $row->content_revision ?? 0 ) < 1 ) {
			return self::database_error( 'item_command_invalid_revision_state', __( 'The item revision could not be verified.', 'free-library' ) );
		}
		$revision_error = $this->assert_expected_revision( $row, $normalized['expected_revision'] );
		if ( is_wp_error( $revision_error ) ) {
			return $revision_error;
		}
		if ( array_key_exists( 'visibility', $normalized ) ) {
			$visibility_guard = $this->assert_visibility_change_allowed( $row, $normalized['visibility'], (int) $actor_id );
			if ( is_wp_error( $visibility_guard ) ) {
				return $visibility_guard;
			}
		}
		$changes = $this->patch_changes( $row, $normalized );
		return array(
			'id'               => (int) $row->id,
			'content_revision' => (int) $row->content_revision,
			'changed'          => ! empty( $changes ),
			'command'          => 'item_patch',
			'changes'          => $changes,
			'preview'          => true,
		);
	}

	/**
	 * Apply a revision-checked metadata patch to an item.
	 *
	 * @param mixed $item_id Requested item identifier before admission.
	 * @param mixed $data Raw item metadata patch payload.
	 * @param mixed $actor_id Explicit actor identifier before admission.
	 * @return ItemCommandResult|WP_Error Command result or error.
	 */
	public function patch_item( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_patch( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$item_id = (int) $item_id;
		$lock    = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		$in_transaction = false;
		global $wpdb;
		try {
			$transaction = $this->begin_transaction();
			if ( is_wp_error( $transaction ) ) {
				return $transaction;
			}
			$in_transaction = true;
			$row            = $this->authorize_item( $item_id, $actor_id, true );
			if ( is_wp_error( $row ) ) {
				return $this->transaction_failure( $row, $in_transaction );
			}
			if ( (int) ( $row->content_revision ?? 0 ) < 1 ) {
				return $this->transaction_failure( self::database_error( 'item_command_invalid_revision_state', __( 'The item revision could not be verified.', 'free-library' ) ), $in_transaction );
			}
			$revision_error = $this->assert_expected_revision( $row, $normalized['expected_revision'] );
			if ( is_wp_error( $revision_error ) ) {
				return $this->transaction_failure( $revision_error, $in_transaction );
			}
			if ( array_key_exists( 'visibility', $normalized ) ) {
				$visibility_guard = $this->assert_visibility_change_allowed( $row, $normalized['visibility'], (int) $actor_id );
				if ( is_wp_error( $visibility_guard ) ) {
					return $this->transaction_failure( $visibility_guard, $in_transaction );
				}
			}
			$changes = $this->patch_changes( $row, $normalized );
			if ( empty( $changes ) ) {
				$commit         = $this->commit_transaction();
				$in_transaction = false;
				if ( is_wp_error( $commit ) ) {
					return $commit;
				}
				return array(
					'id'               => $item_id,
					'content_revision' => (int) $row->content_revision,
					'changed'          => false,
					'command'          => 'item_patch',
					'changes'          => array(),
				);
			}

			$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
			$updates     = array();
			foreach ( $changes as $field => $value ) {
				$updates[ $field ] = $value;
			}
			if ( array_key_exists( 'date_display', $changes ) ) {
				$updates['date_start'] = free_library_parse_date_for_sql( $changes['date_display'] );
			}
			$next_revision               = (int) $row->content_revision + 1;
			$updates['date_modified']    = current_time( 'mysql' );
			$updates['content_revision'] = $next_revision;
			$updated                     = $this->wpdb_update(
				$items_table,
				$updates,
				array(
					'id'               => $item_id,
					'content_revision' => (int) $row->content_revision,
				)
			);
			if ( is_wp_error( $updated ) ) {
				return $this->transaction_failure( $updated, $in_transaction );
			}
			if ( 0 === $updated ) {
				return $this->transaction_failure( $this->revision_conflict( $row ), $in_transaction );
			}

			$after = $this->get_item_row( $item_id, false );
			if ( is_wp_error( $after ) ) {
				return $this->transaction_failure( $after, $in_transaction );
			}
			if ( ! $after || (int) $after->content_revision !== $next_revision || ! $this->row_matches_patch( $after, $changes, $updates ) ) {
				return $this->transaction_failure( self::database_error( 'item_command_readback_failed', __( 'The item update could not be verified.', 'free-library' ) ), $in_transaction );
			}

			if ( array_key_exists( 'title', $changes ) || array_key_exists( 'description', $changes ) ) {
				$localization    = new Free_Library_Localization_Service();
				$old_source_hash = $localization->get_source_hash( $row );
				$new_source_hash = $localization->get_source_hash( $after );
				$stale           = $localization->mark_item_localizations_stale( $item_id, $old_source_hash, $new_source_hash );
				if ( is_wp_error( $stale ) ) {
					return $this->transaction_failure( $stale, $in_transaction );
				}
			}

			$commit         = $this->commit_transaction();
			$in_transaction = false;
			if ( is_wp_error( $commit ) ) {
				return $commit;
			}
			if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
				free_library_bump_public_cache_version();
			}
			return array(
				'id'               => $item_id,
				'content_revision' => $next_revision,
				'changed'          => true,
				'command'          => 'item_patch',
				'changes'          => $changes,
			);
		} catch ( Throwable $error ) {
			if ( $in_transaction ) {
				$this->rollback_transaction();
			}
			return self::database_error( 'item_command_exception', __( 'The item command could not be completed.', 'free-library' ) );
		} finally {
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
		}
	}

	/**
	 * Preview relation changes for an item.
	 *
	 * @param mixed $item_id Requested item identifier before admission.
	 * @param mixed $data Raw relation command payload.
	 * @param mixed $actor_id Explicit actor identifier before admission.
	 * @return ItemCommandResult|WP_Error Constructed command result or error.
	 */
	public function preview_relations( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_relations( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$row = $this->authorize_item( $item_id, $actor_id, false );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( (int) ( $row->content_revision ?? 0 ) < 1 ) {
			return self::database_error( 'item_command_invalid_revision_state', __( 'The item revision could not be verified.', 'free-library' ) );
		}
		$revision_error = $this->assert_expected_revision( $row, $normalized['expected_revision'] );
		if ( is_wp_error( $revision_error ) ) {
			return $revision_error;
		}
		$plan = $this->relation_plan( $row, $normalized, false, $actor_id );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		return array(
			'id'               => (int) $row->id,
			'content_revision' => (int) $row->content_revision,
			'changed'          => $plan['changed'],
			'command'          => 'item_relations',
			'changes'          => $plan['changes'],
			'preview'          => true,
		);
	}

	/**
	 * Apply relation changes to an item.
	 *
	 * @param mixed $item_id Requested item identifier before admission.
	 * @param mixed $data Raw relation command payload.
	 * @param mixed $actor_id Explicit actor identifier before admission.
	 * @return ItemCommandResult|WP_Error Command result or error.
	 */
	public function update_relations( $item_id, $data, $actor_id ) {
		$normalized = self::normalize_relations( $data );
		if ( is_wp_error( $normalized ) ) {
			return $normalized;
		}
		$item_id = (int) $item_id;
		$lock    = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		$in_transaction = false;
		try {
			$transaction = $this->begin_transaction();
			if ( is_wp_error( $transaction ) ) {
				return $transaction;
			}
			$in_transaction = true;
			$row            = $this->authorize_item( $item_id, $actor_id, true );
			if ( is_wp_error( $row ) ) {
				return $this->transaction_failure( $row, $in_transaction );
			}
			if ( (int) ( $row->content_revision ?? 0 ) < 1 ) {
				return $this->transaction_failure( self::database_error( 'item_command_invalid_revision_state', __( 'The item revision could not be verified.', 'free-library' ) ), $in_transaction );
			}
			$revision_error = $this->assert_expected_revision( $row, $normalized['expected_revision'] );
			if ( is_wp_error( $revision_error ) ) {
				return $this->transaction_failure( $revision_error, $in_transaction );
			}
			$plan = $this->relation_plan( $row, $normalized, true, $actor_id );
			if ( is_wp_error( $plan ) ) {
				return $this->transaction_failure( $plan, $in_transaction );
			}
			if ( ! $plan['changed'] ) {
				$commit         = $this->commit_transaction();
				$in_transaction = false;
				if ( is_wp_error( $commit ) ) {
					return $commit;
				}
				return array(
					'id'               => $item_id,
					'content_revision' => (int) $row->content_revision,
					'changed'          => false,
					'command'          => 'item_relations',
					'changes'          => $plan['changes'],
				);
			}

			$apply = $this->apply_relation_plan( $item_id, $plan );
			if ( is_wp_error( $apply ) ) {
				return $this->transaction_failure( $apply, $in_transaction );
			}
			$next_revision = (int) $row->content_revision + 1;
			$author_names  = $this->author_names_for_item( $item_id, true );
			if ( is_wp_error( $author_names ) ) {
				return $this->transaction_failure( $author_names, $in_transaction );
			}
			$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
			$updated     = $this->wpdb_update(
				$items_table,
				array(
					'item_author'      => implode( ', ', $author_names ),
					'date_modified'    => current_time( 'mysql' ),
					'content_revision' => $next_revision,
				),
				array(
					'id'               => $item_id,
					'content_revision' => (int) $row->content_revision,
				)
			);
			if ( is_wp_error( $updated ) ) {
				return $this->transaction_failure( $updated, $in_transaction );
			}
			if ( 0 === $updated ) {
				return $this->transaction_failure( $this->revision_conflict( $row ), $in_transaction );
			}

			$readback = $this->relation_snapshot( $item_id, $plan['family'], true );
			if ( is_wp_error( $readback ) || ! $this->relation_matches_plan( $readback, $plan['desired_order'], $plan['desired_map'], $plan['family'] ) ) {
				return $this->transaction_failure( self::database_error( 'item_command_readback_failed', __( 'The item relation update could not be verified.', 'free-library' ) ), $in_transaction );
			}
			$after = $this->get_item_row( $item_id, false );
			if ( is_wp_error( $after ) || ! $after || (int) $after->content_revision !== $next_revision || (string) ( $after->item_author ?? '' ) !== implode( ', ', $author_names ) ) {
				return $this->transaction_failure( self::database_error( 'item_command_readback_failed', __( 'The item relation update could not be verified.', 'free-library' ) ), $in_transaction );
			}
			$commit         = $this->commit_transaction();
			$in_transaction = false;
			if ( is_wp_error( $commit ) ) {
				return $commit;
			}
			if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
				free_library_bump_public_cache_version();
			}
			return array(
				'id'               => $item_id,
				'content_revision' => $next_revision,
				'changed'          => true,
				'command'          => 'item_relations',
				'changes'          => $plan['changes'],
			);
		} catch ( Throwable $error ) {
			if ( $in_transaction ) {
				$this->rollback_transaction();
			}
			return self::database_error( 'item_command_exception', __( 'The item relation command could not be completed.', 'free-library' ) );
		} finally {
			Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
		}
	}

	/**
	 * Read and authorize an item for an explicit actor.
	 *
	 * @param mixed $id Requested item identifier before admission.
	 * @param mixed $actor_id Explicit principal identifier; no user fallback is used.
	 * @param mixed $for_update Raw lock selector using its existing truthiness.
	 * @return mixed Raw database row or error result; no object shape is asserted.
	 */
	public function authorize_item( $id, $actor_id, $for_update = false ) {
		$id       = self::positive_integer( $id );
		$actor_id = self::positive_integer( $actor_id );
		if ( false === $id ) {
			return new WP_Error( 'rest_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( false === $actor_id ) {
			return new WP_Error( 'rest_forbidden', __( 'An explicit authenticated actor is required.', 'free-library' ), array( 'status' => 403 ) );
		}
		$row = $this->get_item_row( $id, $for_update );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! $row ) {
			return new WP_Error( 'rest_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
		}
		$writable = free_library_assert_item_library_writable( $row );
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}
		try {
			$allowed = free_library_user_can_edit_item( $row, array(), $actor_id );
		} catch ( Throwable $error ) {
			$allowed = false;
		}
		if ( ! $allowed ) {
			return new WP_Error( 'rest_forbidden', __( 'You do not have permission to edit this item.', 'free-library' ), array( 'status' => 403 ) );
		}
		return $row;
	}

	/**
	 * Plan relation changes against the current item state.
	 *
	 * @param mixed                  $row Raw current item row or row-like input.
	 * @param array<array-key,mixed> $normalized Normalized relation command.
	 * @phpstan-param ItemCommandRelations $normalized
	 * @param bool                   $for_update Whether current relation rows should be locked.
	 * @param mixed                  $actor_id Admitted actor identifier for collection checks.
	 * @return ItemCommandPlan|WP_Error Planned relation operation or error.
	 */
	private function relation_plan( $row, array $normalized, $for_update, $actor_id ) {
		$family          = $normalized['family'];
		$initial_ids     = array();
		$collection_rows = null;
		if ( 'collections' === $family ) {
			$initial_ids = $this->collection_relation_ids( (int) $row->id, false );
			if ( is_wp_error( $initial_ids ) ) {
				return $initial_ids;
			}
			$lock_ids = array_values( array_unique( array_merge( $initial_ids, $normalized['values'] ) ) );
			sort( $lock_ids, SORT_NUMERIC );
			// The collection read below is bounded at 200; an oversized union is
			// a client error, not a server read failure.
			if ( count( $lock_ids ) > 200 ) {
				return self::validation_error( 'item_command_relation_limit', __( 'The item would have more than 200 collections.', 'free-library' ) );
			}
			$collection_rows = $this->collection_rows( $lock_ids, $for_update );
			if ( is_wp_error( $collection_rows ) ) {
				return $collection_rows;
			}
		}
		$current = $this->relation_snapshot( (int) $row->id, $family, $for_update );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( 'collections' === $family ) {
			if ( $current['order'] !== $initial_ids ) {
				return self::database_error( 'item_command_read_failed', __( 'The item relations could not be read.', 'free-library' ) );
			}
			foreach ( $current['order'] as $id ) {
				if ( ! isset( $collection_rows[ $id ] ) ) {
					return self::database_error( 'item_command_read_failed', __( 'The item relations could not be read.', 'free-library' ) );
				}
				$current['map'][ $id ] = $collection_rows[ $id ];
			}
		}
		// Whom a limited account is not told of is not there for it (ADR-0220).
		$untold = array();
		if ( 'authors' === $family ) {
			$untold = Free_Library_Policy_Service::untold_authors( array_map( static fn( $entry ) => (int) $entry['author_id'], $normalized['values'] ), (int) $row->id, (int) ( $row->parent_id ?? 0 ), (int) $actor_id );
		} elseif ( 'taxonomies' === $family ) {
			$untold = Free_Library_Policy_Service::untold_categories( array_map( 'intval', $normalized['values'] ), (int) $row->id, (int) $actor_id );
		}
		if ( null === $untold ) {
			return self::database_error( 'item_command_read_failed', __( 'The item relations could not be read.', 'free-library' ) );
		}
		if ( array() !== $untold ) {
			return self::relation_target_error( 'item_command_relation_target_not_found', __( 'A requested relation target does not exist.', 'free-library' ) );
		}
		$targets = $this->relation_targets( $normalized, $for_update, $collection_rows );
		if ( is_wp_error( $targets ) ) {
			return $targets;
		}
		$actor_id = (int) $actor_id;
		// Shelves that somebody else keeps private are not there for whoever asks, and stay as they are (ADR-0226).
		$untouched = array();
		foreach ( 'collections' === $family && Free_Library_Own_Works::are_kept() ? $collection_rows ?? array() : array() as $id => $collection ) {
			if ( Free_Library_Own_Works::is_anothers( $collection, $actor_id ) ) {
				$untouched[] = (int) $id;
			}
		}
		if ( 'collections' === $family && array_intersect( $untouched, array_map( 'intval', $normalized['values'] ) ) ) {
			return self::relation_target_error( 'item_command_relation_target_not_found', __( 'A requested relation target does not exist.', 'free-library' ) );
		}
		$current_map   = $current['map'];
		$current_order = $current['order'];
		$desired_map   = $current_map;
		$desired_order = $current_order;
		$added         = array();
		$removed       = array();
		$updated       = array();

		if ( 'authors' === $family ) {
			$input_map = array();
			foreach ( $normalized['values'] as $entry ) {
				$input_map[ $entry['author_id'] . ':' . $entry['role'] ] = $entry;
			}
			if ( 'replace' === $normalized['mode'] ) {
				$desired_map   = array();
				$desired_order = array();
				foreach ( $normalized['values'] as $entry ) {
					$key                 = $entry['author_id'] . ':' . $entry['role'];
					$desired_order[]     = $key;
					$existing            = $current_map[ $key ] ?? null;
					$display             = array_key_exists( 'display_name', $entry ) ? $entry['display_name'] : ( $existing['display_name'] ?? null );
					$desired_map[ $key ] = array(
						'key'          => $key,
						'author_id'    => $entry['author_id'],
						'role'         => $entry['role'],
						'display_name' => $display,
						'id'           => $existing['id'] ?? 0,
						'name'         => $existing['name'] ?? ( $targets[ $key ]['name'] ?? '' ),
					);
				}
			} elseif ( 'add' === $normalized['mode'] ) {
				foreach ( $normalized['values'] as $entry ) {
					$key = $entry['author_id'] . ':' . $entry['role'];
					if ( isset( $current_map[ $key ] ) ) {
						if ( array_key_exists( 'display_name', $entry ) && ( $current_map[ $key ]['display_name'] ?? null ) !== $entry['display_name'] ) {
							return self::conflict_error( 'item_command_display_name_conflict', __( 'An existing author credit has a different display name.', 'free-library' ) );
						}
						continue;
					}
					$desired_order[]     = $key;
					$desired_map[ $key ] = array(
						'key'          => $key,
						'author_id'    => $entry['author_id'],
						'role'         => $entry['role'],
						'display_name' => $entry['display_name'] ?? null,
						'id'           => 0,
						'name'         => $targets[ $key ]['name'] ?? '',
					);
				}
			} else {
				foreach ( $normalized['values'] as $entry ) {
					$key = $entry['author_id'] . ':' . $entry['role'];
					if ( isset( $desired_map[ $key ] ) ) {
						$removed[] = $desired_map[ $key ];
						unset( $desired_map[ $key ] );
					}
					$index = array_search( $key, $desired_order, true );
					if ( false !== $index ) {
						array_splice( $desired_order, $index, 1 );
					}
				}
			}
			foreach ( $current_map as $key => $entry ) {
				if ( ! isset( $desired_map[ $key ] ) && ! in_array( $entry, $removed, true ) ) {
					$removed[] = $entry;
				}
			}
			foreach ( $desired_map as $key => $entry ) {
				if ( ! isset( $current_map[ $key ] ) ) {
					$added[] = $entry;
				} elseif ( 'replace' === $normalized['mode'] && array_key_exists( 'display_name', $input_map[ $key ] ?? array() ) && ( $current_map[ $key ]['display_name'] ?? null ) !== ( $entry['display_name'] ?? null ) ) {
					$updated[] = $entry;
				}
			}
			$changed = ! empty( $added ) || ! empty( $removed ) || ! empty( $updated ) || ( 'replace' === $normalized['mode'] && $desired_order !== $current_order );
		} else {
			$input_ids = array_map( 'intval', $normalized['values'] );
			if ( 'replace' === $normalized['mode'] ) {
				$desired_order = array_merge( $input_ids, array_values( array_intersect( $current_order, $untouched ) ) );
			} elseif ( 'add' === $normalized['mode'] ) {
				foreach ( $input_ids as $id ) {
					if ( ! in_array( $id, $desired_order, true ) ) {
						$desired_order[] = $id;
					}
				}
			} else {
				$desired_order = array_values( array_diff( $desired_order, $input_ids ) );
			}
			sort( $desired_order, SORT_NUMERIC );
			$desired_map = array();
			foreach ( $desired_order as $id ) {
				$desired_map[ (string) $id ] = array( 'id' => $id );
			}
			foreach ( $current_order as $id ) {
				if ( ! isset( $desired_map[ (string) $id ] ) ) {
					$removed[] = array( 'id' => $id );
				}
			}
			foreach ( $desired_order as $id ) {
				if ( ! isset( $current_map[ (string) $id ] ) ) {
					$added[] = array( 'id' => $id );
				}
			}
			$changed = $desired_order !== $current_order;
		}

		if ( 'collections' === $family ) {
			foreach ( $added as $entry ) {
				$collection = $targets[ (string) $entry['id'] ] ?? $current['map'][ (string) $entry['id'] ] ?? null;
				if ( ! $collection ) {
					return self::relation_target_error( 'item_command_collection_not_found', __( 'A requested collection does not exist.', 'free-library' ) );
				}
				if ( ! $this->item_collection_authorized( $row, $current['map'], $actor_id ) ) {
					return new WP_Error( 'rest_forbidden', __( 'You cannot add this item to that collection.', 'free-library' ), array( 'status' => 403 ) );
				}
				if ( ! $this->collection_authorized( $collection, $actor_id ) ) {
					return new WP_Error( 'rest_forbidden', __( 'You cannot change that collection relationship.', 'free-library' ), array( 'status' => 403 ) );
				}
			}
			foreach ( $removed as $entry ) {
				$collection = $targets[ (string) $entry['id'] ] ?? $current['map'][ (string) $entry['id'] ] ?? null;
				if ( ! $collection ) {
					return self::relation_target_error( 'item_command_collection_not_found', __( 'A requested collection does not exist.', 'free-library' ) );
				}
				if ( ! $this->collection_authorized( $collection, $actor_id ) ) {
					return new WP_Error( 'rest_forbidden', __( 'You cannot change that collection relationship.', 'free-library' ), array( 'status' => 403 ) );
				}
			}
		}
		$changes = array(
			'family'  => $family,
			'mode'    => $normalized['mode'],
			'added'   => $added,
			'removed' => $removed,
		);
		if ( ! empty( $updated ) ) {
			$changes['updated'] = $updated;
		}
		return array(
			'actor_id'      => $actor_id,
			'family'        => $family,
			'current'       => $current,
			'desired_map'   => $desired_map,
			'desired_order' => $desired_order,
			'added'         => $added,
			'removed'       => $removed,
			'updated'       => $updated,
			'changed'       => $changed,
			'changes'       => $changes,
		);
	}

	/**
	 * Read the current snapshot for one relation family.
	 *
	 * @param mixed  $item_id Requested item identifier before admission.
	 * @param string $family Relation family selector.
	 * @param mixed  $for_update Raw lock selector using its existing truthiness.
	 * @return ItemCommandSnapshot|WP_Error Current relation snapshot or read error.
	 */
	private function relation_snapshot( $item_id, $family, $for_update ) {
		global $wpdb;
		$db     = Free_Library_Database::instance();
		$suffix = $for_update ? ' FOR UPDATE' : '';
		if ( 'authors' === $family ) {
			$table   = $db->get_table_name( 'item_author_relationships' );
			$authors = $db->get_table_name( 'authors' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Both table identifiers come from Free_Library_Database's fixed canonical table map; the suffix is the closed empty/FOR UPDATE choice and item ID is prepared.
			$rows = $this->wpdb_get_results( $wpdb->prepare( "SELECT r.*, a.name AS canonical_name FROM {$table} r INNER JOIN {$authors} a ON a.id = r.author_id WHERE r.item_id = %d ORDER BY r.sort_order ASC, r.id ASC{$suffix}", $item_id ) );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$map   = array();
			$order = array();
			foreach ( $rows as $row ) {
				$author_id   = (int) ( $row->author_id ?? 0 );
				$role        = (string) ( $row->author_role ?? 'author' );
				$key         = $author_id . ':' . $role;
				$entry       = array(
					'key'          => $key,
					'id'           => (int) ( $row->id ?? 0 ),
					'author_id'    => $author_id,
					'role'         => $role,
					'display_name' => property_exists( $row, 'display_name' ) ? $row->display_name : null,
					'name'         => (string) ( $row->canonical_name ?? $row->name ?? '' ),
					'sort_order'   => (int) ( $row->sort_order ?? 0 ),
				);
				$map[ $key ] = $entry;
				$order[]     = $key;
			}
			return array(
				'map'   => $map,
				'order' => $order,
			);
		}
		if ( 'taxonomies' === $family ) {
			$terms     = $db->get_table_name( 'terms' );
			$relations = $db->get_table_name( 'term_relationships' );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Both table identifiers come from Free_Library_Database's fixed canonical table map; the suffix is the closed empty/FOR UPDATE choice and item ID is prepared.
			$rows = $this->wpdb_get_results( $wpdb->prepare( "SELECT r.term_id, t.name FROM {$relations} r INNER JOIN {$terms} t ON t.term_id = r.term_id WHERE r.item_id = %d AND t.taxonomy = 'content_category' ORDER BY r.term_id ASC{$suffix}", $item_id ) );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$map   = array();
			$order = array();
			foreach ( $rows as $row ) {
				$id                  = (int) ( $row->term_id ?? 0 );
				$map[ (string) $id ] = array(
					'id'   => $id,
					'name' => (string) ( $row->name ?? '' ),
				);
				$order[]             = $id;
			}
			return array(
				'map'   => $map,
				'order' => $order,
			);
		}
		$ids = $this->collection_relation_ids( $item_id, $for_update );
		if ( is_wp_error( $ids ) ) {
			return $ids;
		}
		$map = array();
		foreach ( $ids as $id ) {
			$map[ $id ] = array( 'id' => $id );
		}
		return array(
			'map'   => $map,
			'order' => $ids,
		);
	}

	/**
	 * Admit one canonical stored nonnegative integer.
	 *
	 * @param mixed $value Raw value to validate or measure.
	 * @return int|false Canonical nonnegative integer, or false.
	 */
	private function collection_stored_integer( mixed $value ): int|false {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : false;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^(0|[1-9][0-9]*)$/D', $value ) || (string) (int) $value !== $value ) {
			return false;
		}
		return (int) $value;
	}

	/**
	 * Read collection relationship IDs for an item.
	 *
	 * @param int  $item_id Requested item identifier before admission.
	 * @param bool $for_update Whether current relation rows should be locked.
	 * @return list<int>|WP_Error Collection relationship IDs or read error.
	 */
	private function collection_relation_ids( int $item_id, bool $for_update ): array|WP_Error {
		global $wpdb;
		$table  = Free_Library_Database::instance()->get_table_name( 'collection_relationships' );
		$suffix = $for_update ? ' FOR UPDATE' : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The suffix is a closed choice; the canonical table and item ID are prepared.
		$rows = $this->wpdb_get_results( $wpdb->prepare( "SELECT collection_id FROM %i WHERE item_id = %d ORDER BY collection_id ASC LIMIT 201{$suffix}", $table, $item_id ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$error = self::database_error( 'item_command_read_failed', __( 'The item relations could not be read.', 'free-library' ) );
		if ( ! array_is_list( $rows ) || count( $rows ) > 200 ) {
			return $error;
		}
		$ids = array();
		foreach ( $rows as $row ) {
			if ( ! is_object( $row ) || ! isset( $row->collection_id ) ) {
				return $error;
			}
			$id = $this->collection_stored_integer( $row->collection_id );
			if ( false === $id || $id < 1 || isset( $ids[ $id ] ) ) {
				return $error;
			}
			$ids[ $id ] = $id;
		}
		$ids = array_values( $ids );
		sort( $ids, SORT_NUMERIC );
		return $ids;
	}

	/**
	 * Read and validate rows for requested collections.
	 *
	 * @param array<array-key,mixed> $ids Collection identifiers to read.
	 * @phpstan-param list<int> $ids
	 * @param bool                   $for_update Whether collection rows should be locked.
	 * @return ItemCommandCollections|WP_Error Validated collection-row map or read error.
	 */
	private function collection_rows( array $ids, bool $for_update ): array|WP_Error {
		global $wpdb;
		$error = self::database_error( 'item_command_read_failed', __( 'The item relations could not be read.', 'free-library' ) );
		if ( count( $ids ) > 200 ) {
			return $error;
		}
		if ( empty( $ids ) ) {
			return array();
		}
		$private      = Free_Library_Own_Works::are_kept() ? ', visibility' : '';
		$table        = Free_Library_Database::instance()->get_table_name( 'collections' );
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$suffix       = $for_update ? ' FOR UPDATE' : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only generated integer placeholders and a closed lock suffix are interpolated; the canonical table and sorted IDs are prepared.
		$rows = $this->wpdb_get_results( $wpdb->prepare( "SELECT id, author_id, bp_group_id{$private} FROM %i WHERE id IN ({$placeholders}) ORDER BY id ASC{$suffix}", array_merge( array( $table ), $ids ) ) );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( ! array_is_list( $rows ) || count( $rows ) > count( $ids ) ) {
			return $error;
		}
		$map = array();
		foreach ( $rows as $row ) {
			if ( ! is_object( $row ) || ! isset( $row->id, $row->author_id, $row->bp_group_id ) ) {
				return $error;
			}
			$id        = $this->collection_stored_integer( $row->id );
			$author_id = $this->collection_stored_integer( $row->author_id );
			$group_id  = $this->collection_stored_integer( $row->bp_group_id );
			if ( false === $id || $id < 1 || false === $author_id || false === $group_id || ! in_array( $id, $ids, true ) || isset( $map[ $id ] ) ) {
				return $error;
			}
			$map[ $id ] = array(
				'id'          => $id,
				'author_id'   => $author_id,
				'bp_group_id' => $group_id,
			) + ( '' === $private ? array() : array( 'visibility' => (string) ( $row->visibility ?? '' ) ) );
		}
		return $map;
	}

	/**
	 * Resolve targets for the normalized relation command.
	 *
	 * @param array<array-key,mixed>      $normalized Normalized relation command.
	 * @phpstan-param ItemCommandRelations $normalized
	 * @param bool                        $for_update Raw lock selector using its existing truthiness.
	 * @param ItemCommandCollections|null $collection_rows Validated collection rows, when already loaded.
	 * @return array<array-key,array<array-key,mixed>>|WP_Error Target map with raw row values retained, or error.
	 */
	private function relation_targets( array $normalized, $for_update, $collection_rows = null ) {
		if ( 'collections' === $normalized['family'] ) {
			$targets = array();
			foreach ( $normalized['values'] as $id ) {
				if ( ! isset( $collection_rows[ $id ] ) ) {
					return self::relation_target_error( 'item_command_relation_target_not_found', __( 'A requested relation target does not exist.', 'free-library' ) );
				}
				$targets[ $id ] = $collection_rows[ $id ];
			}
			return $targets;
		}
		global $wpdb;
		$db     = Free_Library_Database::instance();
		$suffix = $for_update ? ' FOR UPDATE' : '';

		$requested = array();
		foreach ( $normalized['values'] as $entry ) {
			$id               = 'authors' === $normalized['family'] ? (int) $entry['author_id'] : (int) $entry;
			$requested[ $id ] = true;
		}
		$ids = array_keys( $requested );
		// Deterministic ascending lock order is retained by one ordered IN read.
		sort( $ids, SORT_NUMERIC );
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		if ( 'authors' === $normalized['family'] ) {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The authors table identifier comes from Free_Library_Database's fixed canonical table map; placeholders are generated integers, the suffix is the closed empty/FOR UPDATE choice and IDs are prepared.
			$query = $wpdb->prepare( "SELECT id, name FROM {$db->get_table_name( 'authors' )} WHERE id IN ({$placeholders}) ORDER BY id ASC{$suffix}", $ids );
		} else {
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The canonical terms table and closed lock suffix are internal; placeholders are generated integers and IDs are prepared.
			$query = $wpdb->prepare( "SELECT term_id, taxonomy, name FROM {$db->get_table_name( 'terms' )} WHERE term_id IN ({$placeholders}) ORDER BY term_id ASC{$suffix}", $ids );
		}
		$rows = $this->wpdb_get_results( $query );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		if ( ! array_is_list( $rows ) || count( $rows ) > count( $ids ) ) {
			return self::database_error( 'item_command_read_failed', __( 'The item relations could not be read.', 'free-library' ) );
		}
		$id_field = 'authors' === $normalized['family'] ? 'id' : 'term_id';
		$rows_by_id = array();
		foreach ( $rows as $row ) {
			if ( ! is_object( $row ) || ! isset( $row->{$id_field} ) ) {
				return self::database_error( 'item_command_read_failed', __( 'The item relations could not be read.', 'free-library' ) );
			}
			$id = $this->collection_stored_integer( $row->{$id_field} );
			if ( false === $id || $id < 1 || ! isset( $requested[ $id ] ) || isset( $rows_by_id[ $id ] ) ) {
				return self::database_error( 'item_command_read_failed', __( 'The item relations could not be read.', 'free-library' ) );
			}
			$rows_by_id[ $id ] = (array) $row;
		}
		$targets = array();
		foreach ( $normalized['values'] as $entry ) {
			$id = 'authors' === $normalized['family'] ? (int) $entry['author_id'] : (int) $entry;
			if ( ! isset( $rows_by_id[ $id ] ) ) {
				return self::relation_target_error( 'item_command_relation_target_not_found', __( 'A requested relation target does not exist.', 'free-library' ) );
			}
			$row = $rows_by_id[ $id ];
			if ( 'taxonomies' === $normalized['family'] && 'content_category' !== (string) ( $row['taxonomy'] ?? '' ) ) {
				return self::validation_error( 'item_command_invalid_taxonomy', __( 'Every requested term must be a content category.', 'free-library' ) );
			}
			$targets[ (string) $id ] = $row;
			if ( 'authors' === $normalized['family'] ) {
				$targets[ $id . ':' . $entry['role'] ] = $row;
			}
		}
		return $targets;
	}

	/**
	 * Apply a prevalidated relation plan.
	 *
	 * @param int                    $item_id Admitted item identifier.
	 * @param array<array-key,mixed> $plan Prevalidated relation plan.
	 * @phpstan-param ItemCommandPlan $plan
	 * @return true|WP_Error True when applied, otherwise an error.
	 */
	private function apply_relation_plan( $item_id, array $plan ) {
		$db = Free_Library_Database::instance();
		if ( 'authors' === $plan['family'] ) {
			$table = $db->get_table_name( 'item_author_relationships' );
			foreach ( $plan['removed'] as $entry ) {
				$where   = ! empty( $entry['id'] ) ? array( 'id' => (int) $entry['id'] ) : array(
					'item_id'     => $item_id,
					'author_id'   => (int) $entry['author_id'],
					'author_role' => $entry['role'],
				);
				$deleted = $this->wpdb_delete( $table, $where );
				if ( is_wp_error( $deleted ) || 0 === $deleted ) {
					return self::database_error( 'item_command_relation_write_failed', __( 'An author relation could not be removed.', 'free-library' ) );
				}
			}
			foreach ( $plan['updated'] as $entry ) {
				$updated = $this->wpdb_update( $table, array( 'display_name' => $entry['display_name'] ), array( 'id' => (int) $entry['id'] ) );
				if ( is_wp_error( $updated ) || 0 === $updated ) {
					return self::database_error( 'item_command_relation_write_failed', __( 'An author credit could not be updated.', 'free-library' ) );
				}
			}
			foreach ( $plan['desired_order'] as $position => $key ) {
				if ( ! isset( $plan['desired_map'][ $key ]['id'] ) || ! $plan['desired_map'][ $key ]['id'] ) {
					continue;
				}
				$current = $plan['current']['map'][ $key ] ?? array();
				if ( 'replace' === $plan['changes']['mode'] && (int) ( $current['sort_order'] ?? $position ) !== $position ) {
					$updated = $this->wpdb_update( $table, array( 'sort_order' => $position ), array( 'id' => (int) $plan['desired_map'][ $key ]['id'] ) );
					if ( is_wp_error( $updated ) || 0 === $updated ) {
						return self::database_error( 'item_command_relation_write_failed', __( 'Author order could not be updated.', 'free-library' ) );
					}
				}
			}
			$append_sort = -1;
			foreach ( $plan['current']['map'] as $current_entry ) {
				$append_sort = max( $append_sort, (int) ( $current_entry['sort_order'] ?? -1 ) );
			}
			foreach ( $plan['added'] as $position => $entry ) {
				$sort       = array_search( $entry['key'], $plan['desired_order'], true );
				$sort_order = 'add' === $plan['changes']['mode'] ? ++$append_sort : ( false === $sort ? $position : $sort );
				$inserted   = $this->wpdb_insert(
					$table,
					array(
						'item_id'      => $item_id,
						'author_id'    => $entry['author_id'],
						'author_role'  => $entry['role'],
						'display_name' => $entry['display_name'] ?? null,
						'sort_order'   => $sort_order,
					)
				);
				if ( is_wp_error( $inserted ) ) {
					return $inserted;
				}
			}
			return true;
		}
		$relation_table = 'taxonomies' === $plan['family'] ? $db->get_table_name( 'term_relationships' ) : $db->get_table_name( 'collection_relationships' );
		$id_field       = 'taxonomies' === $plan['family'] ? 'term_id' : 'collection_id';
		foreach ( $plan['removed'] as $entry ) {
			$deleted = $this->wpdb_delete(
				$relation_table,
				array(
					'item_id' => $item_id,
					$id_field => (int) $entry['id'],
				)
			);
			if ( is_wp_error( $deleted ) || 0 === $deleted ) {
				return self::database_error( 'item_command_relation_write_failed', __( 'An item relation could not be removed.', 'free-library' ) );
			}
		}
		foreach ( $plan['added'] as $entry ) {
			$inserted = $this->wpdb_insert(
				$relation_table,
				array(
					'item_id' => $item_id,
					$id_field => (int) $entry['id'],
				)
			);
			if ( is_wp_error( $inserted ) ) {
				return $inserted;
			}
		}
		return true;
	}

	/**
	 * Project the retained author order into the existing stored credit names.
	 *
	 * @param mixed $item_id Item identity forwarded to the current snapshot read.
	 * @param mixed $for_update Existing truthy snapshot-lock flag.
	 * @return list<string>|WP_Error
	 */
	private function author_names_for_item( $item_id, $for_update ) {
		$snapshot = $this->relation_snapshot( $item_id, 'authors', $for_update );
		if ( is_wp_error( $snapshot ) ) {
			return $snapshot;
		}
		$names = array();
		foreach ( $snapshot['order'] as $key ) {
			$entry        = $snapshot['map'][ $key ] ?? array();
			$display_name = trim( (string) ( $entry['display_name'] ?? '' ) );
			$names[]      = sanitize_text_field( '' !== $display_name ? $display_name : (string) ( $entry['name'] ?? '' ) );
		}
		return array_values(
			array_filter(
				$names,
				static function ( $name ) {
					return '' !== $name;
				}
			)
		);
	}

	/**
	 * Compare current relations with the desired plan.
	 *
	 * @param array<array-key,mixed>               $current Current relation snapshot.
	 * @phpstan-param ItemCommandSnapshot $current
	 * @param array<array-key,mixed>               $desired_order Desired relation keys or IDs in order.
	 * @phpstan-param list<int|string> $desired_order
	 * @param array<array-key,array<string,mixed>> $desired_map Desired relation entries indexed by their keys.
	 * @param string                               $family Relation family selector.
	 * @return bool Whether current state matches the desired plan.
	 */
	private function relation_matches_plan( array $current, array $desired_order, array $desired_map, $family ) {
		if ( $current['order'] !== $desired_order ) {
			return false;
		}
		foreach ( $desired_map as $key => $entry ) {
			if ( ! isset( $current['map'][ $key ] ) ) {
				return false;
			}
			if ( 'authors' === $family && ( $current['map'][ $key ]['display_name'] ?? null ) !== ( $entry['display_name'] ?? null ) ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Check whether an actor has authority over the item for a new collection.
	 *
	 * @param mixed                 $row Raw current item row.
	 * @param array<array-key,mixed> $current_collections Current collection rows keyed by ID.
	 * @param int                   $actor_id Admitted actor identifier.
	 * @return bool Whether the actor may add the item to another collection.
	 */
	private function item_collection_authorized( $row, array $current_collections, $actor_id ) {
		if ( function_exists( 'free_library_is_editor_or_admin' ) && free_library_is_editor_or_admin( $actor_id ) && ! Free_Library_Own_Works::is_anothers( $row, (int) $actor_id ) ) {
			return true;
		}
		if ( (int) ( $row->author_id ?? 0 ) === (int) $actor_id ) {
			return true;
		}
		try {
			if ( function_exists( 'free_library_user_can_edit_item' ) && free_library_user_can_edit_item( $row, array(), $actor_id ) ) {
				return true;
			}
		} catch ( Throwable $error ) {
			return false;
		}
		if ( ! class_exists( 'Free_Library_Group_Adapter' ) ) {
			return false;
		}
		foreach ( $current_collections as $collection ) {
			$group_id = (int) ( $collection['bp_group_id'] ?? 0 );
			if ( $group_id > 0 && Free_Library_Group_Adapter::user_can_manage_group( $actor_id, $group_id ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Check whether an actor currently manages a collection.
	 *
	 * @param array<string,mixed> $collection Validated collection row.
	 * @param int                 $actor_id Admitted actor identifier.
	 * @return bool Whether the actor may change the collection relationship.
	 */
	private function collection_authorized( array $collection, $actor_id ) {
		if ( function_exists( 'free_library_is_editor_or_admin' ) && free_library_is_editor_or_admin( $actor_id ) && ! Free_Library_Own_Works::is_anothers( $collection, (int) $actor_id ) ) {
			return true;
		}
		if ( function_exists( 'free_library_user_can_manage_collection' ) ) {
			return true === free_library_user_can_manage_collection( (object) $collection, $actor_id );
		}
		if ( ! class_exists( 'Free_Library_Group_Adapter' ) ) {
			return false;
		}
		if ( ! empty( $collection['bp_group_id'] ) ) {
			return Free_Library_Group_Adapter::user_can_manage_group( $actor_id, (int) $collection['bp_group_id'] );
		}
		return (int) ( $collection['author_id'] ?? 0 ) === (int) $actor_id;
	}

	/**
	 * Check the publication authority for one sparse visibility command.
	 *
	 * @param mixed  $row Raw current item row.
	 * @param string $visibility Requested visibility.
	 * @param int    $actor_id Explicit principal identifier.
	 * @return true|WP_Error True when allowed, otherwise a finite refusal.
	 */
	private function assert_visibility_change_allowed( $row, $visibility, $actor_id ) {
		$stored = array(
			'status'            => isset( $row->status ) && is_scalar( $row->status ) && '' !== (string) $row->status ? (string) $row->status : 'publish',
			'visibility'        => isset( $row->visibility ) && is_scalar( $row->visibility ) && '' !== (string) $row->visibility ? (string) $row->visibility : 'public',
			'is_unlisted'       => ! empty( $row->is_unlisted ),
			'access_level'      => isset( $row->access_level ) && is_scalar( $row->access_level ) && '' !== (string) $row->access_level ? (string) $row->access_level : 'default',
			'lms_mode'          => ! empty( $row->lms_mode ),
			'is_recommendation' => ! empty( $row->is_recommendation ),
			'extra_data'        => $row->extra_data ?? null,
		);
		if ( $visibility !== $stored['visibility'] ) {
			$settled = Free_Library_Own_Works::visibility_change( $row, (int) $actor_id );
			if ( is_wp_error( $settled ) ) {
				return $settled;
			}
		}
		$effective            = $stored;
		$effective['visibility'] = $visibility;
		$allowed = Free_Library_Policy_Service::assert_item_publication_write( $effective, $stored, $actor_id );
		if ( is_wp_error( $allowed ) ) {
			return $allowed;
		}
		if ( 'private' === $visibility && 'private' !== $stored['visibility'] ) {
			$private_transition = Free_Library_Media_Storage_Migration::assert_private_transition_safe( $row, array() );
			if ( is_wp_error( $private_transition ) ) {
				return $private_transition;
			}
		}
		return true;
	}

	/**
	 * Build database changes from a normalized patch.
	 *
	 * @param mixed                  $row Raw item row used as the current-value source.
	 * @param array<array-key,mixed> $normalized Normalized metadata patch.
	 * @phpstan-param ItemCommandPatch $normalized
	 * @return array<string,string|null> Changed item fields and desired values.
	 */
	private function patch_changes( $row, array $normalized ) {
		$changes = array();
		foreach ( self::PATCH_FIELDS as $field ) {
			if ( ! array_key_exists( $field, $normalized ) ) {
				continue;
			}
			$current = $this->current_field_value( $row, $field );
			if ( $current !== $normalized[ $field ] ) {
				$changes[ $field ] = $normalized[ $field ];
			}
		}
		return $changes;
	}

	/**
	 * Read one current field value from the item row.
	 *
	 * @param mixed  $row Raw item row used as the current-value source.
	 * @param string $field Item field name.
	 * @return string|null Current field value, or null when unavailable.
	 */
	private function current_field_value( $row, $field ) {
		if ( ! property_exists( $row, $field ) ) {
			return null;
		}
		$value = $row->{$field};
		if ( null === $value ) {
			return null;
		}
		return 'description' === $field ? wp_kses_post( (string) $value ) : sanitize_text_field( (string) $value );
	}

	/**
	 * Check whether an item row reflects the requested patch.
	 *
	 * @param mixed                     $row Raw item row returned by the database.
	 * @param array<string,string|null> $changes Desired values by item field.
	 * @param array<string,mixed>       $updates Database update values.
	 * @return bool Whether the row reflects the requested changes.
	 */
	private function row_matches_patch( $row, array $changes, array $updates ) {
		foreach ( $changes as $field => $value ) {
			if ( $this->current_field_value( $row, $field ) !== $value ) {
				return false;
			}
		}
		if ( array_key_exists( 'date_start', $updates ) ) {
			$actual = property_exists( $row, 'date_start' ) ? $row->date_start : null;
			if ( $actual !== $updates['date_start'] ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Read the item row with the supplied lock selector.
	 *
	 * @param mixed $item_id Requested item identifier before admission.
	 * @param mixed $for_update Lock selector; existing truthiness semantics are retained.
	 * @return mixed Raw database result; no row shape is asserted.
	 */
	private function get_item_row( $item_id, $for_update ) {
		global $wpdb;
		$table  = Free_Library_Database::instance()->get_table_name( 'items' );
		$suffix = $for_update ? ' FOR UPDATE' : '';
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The items table identifier comes from Free_Library_Database's fixed canonical table map; the suffix is the closed empty/FOR UPDATE choice and item ID is prepared.
		return $this->wpdb_get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d{$suffix}", (int) $item_id ) );
	}

	/**
	 * Begin the service transaction.
	 *
	 * @return true|WP_Error True when started, otherwise an error.
	 */
	private function begin_transaction() {
		global $wpdb;
		if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
			return self::database_error( 'item_command_transaction_state_failed', __( 'The item transaction state could not be checked.', 'free-library' ) );
		}
		try {
			$state = Free_Library_Transaction_State::is_active( $wpdb );
		} catch ( Throwable $error ) {
			$state = null;
		}
		if ( true === $state ) {
			return self::database_error( 'item_command_nested_transaction', __( 'The item command cannot run inside another transaction.', 'free-library' ) );
		}
		if ( false !== $state ) {
			return self::database_error( 'item_command_transaction_state_failed', __( 'The item transaction state could not be checked.', 'free-library' ) );
		}
		if ( isset( $wpdb->last_error ) ) {
			$wpdb->last_error = '';
		}
		try {
			$started = $wpdb->query( 'START TRANSACTION' );
		} catch ( Throwable $error ) {
			$started = false;
		}
		if ( false === $started || ! empty( $wpdb->last_error ) ) {
			return self::database_error( 'item_command_transaction_start_failed', __( 'The item transaction could not be started.', 'free-library' ) );
		}
		return true;
	}

	/**
	 * Commit the service transaction.
	 *
	 * @return true|WP_Error True when committed, otherwise an error.
	 */
	private function commit_transaction() {
		global $wpdb;
		if ( isset( $wpdb->last_error ) ) {
			$wpdb->last_error = '';
		}
		try {
			$committed = $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $error ) {
			$committed = false;
		}
		if ( false === $committed || ! empty( $wpdb->last_error ) ) {
			$this->rollback_transaction();
			return self::database_error( 'item_command_commit_failed', __( 'The item transaction could not be committed.', 'free-library' ) );
		}
		return true;
	}

	/**
	 * Roll back the service transaction.
	 *
	 * @return void No return value.
	 */
	private function rollback_transaction() {
		global $wpdb;
		try {
			$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
		} catch ( Throwable $error ) {
			// Preserve the caller's primary failure when best-effort rollback also throws.
			return;
		}
	}

	/**
	 * Return the transaction failure after conditional rollback.
	 *
	 * @param WP_Error $error Transaction error to preserve.
	 * @param bool     $in_transaction Whether this service began the transaction.
	 * @return WP_Error The supplied transaction error.
	 */
	private function transaction_failure( $error, $in_transaction ) {
		if ( $in_transaction ) {
			$this->rollback_transaction();
		}
		return $error;
	}

	/**
	 * Check the current row against the expected revision.
	 *
	 * @param mixed $row Raw current item row.
	 * @param mixed $expected Expected content revision before admission.
	 * @return true|WP_Error True when the revision matches, otherwise an error.
	 */
	private function assert_expected_revision( $row, $expected ) {
		return (int) $row->content_revision === (int) $expected ? true : $this->revision_conflict( $row );
	}

	/**
	 * Build the revision conflict error for the current row.
	 *
	 * @param mixed $row Raw current item row.
	 * @return WP_Error Revision conflict error.
	 */
	private function revision_conflict( $row ) {
		return new WP_Error(
			'item_revision_conflict',
			__( 'The item was changed by another editor.', 'free-library' ),
			array(
				'status'           => 409,
				'content_revision' => (int) ( $row->content_revision ?? 0 ),
			)
		);
	}

	/**
	 * Perform one guarded wpdb row read.
	 *
	 * @param mixed $query Raw query input; prepared-query success is not asserted.
	 * @return mixed Raw wpdb result or wrapper failure value.
	 */
	private function wpdb_get_row( $query ) {
		global $wpdb;
		if ( isset( $wpdb->last_error ) ) {
			$wpdb->last_error = '';
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- This private read helper accepts only statements prepared by its typed callers; it does not assemble SQL or accept caller values.
			$row = $wpdb->get_row( $query );
		} catch ( Throwable $error ) {
			return self::database_error( 'item_command_read_failed', __( 'The item data could not be read.', 'free-library' ) );
		}
		if ( ! empty( $wpdb->last_error ) ) {
			return self::database_error( 'item_command_read_failed', __( 'The item data could not be read.', 'free-library' ) );
		}
		return $row;
	}

	/**
	 * Perform one guarded wpdb results read.
	 *
	 * @param mixed $query Raw query input; prepared-query success is not asserted.
	 * @return array<array-key,mixed>|WP_Error Outer wpdb result array or wrapper error; row shapes remain mixed.
	 */
	private function wpdb_get_results( $query ) {
		global $wpdb;
		if ( isset( $wpdb->last_error ) ) {
			$wpdb->last_error = '';
		}
		try {
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- This private relation-read helper accepts only statements prepared by its typed callers; it does not assemble SQL or accept caller values.
			$rows = $wpdb->get_results( $query );
		} catch ( Throwable $error ) {
			return self::database_error( 'item_command_read_failed', __( 'The item relations could not be read.', 'free-library' ) );
		}
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return self::database_error( 'item_command_read_failed', __( 'The item relations could not be read.', 'free-library' ) );
		}
		return $rows;
	}

	/**
	 * Run a guarded wpdb update.
	 *
	 * @param mixed $table Raw table argument passed to wpdb.
	 * @param mixed $data Raw column values passed to wpdb.
	 * @param mixed $where Raw row selector passed to wpdb.
	 * @return int|WP_Error Native wpdb acknowledgement or wrapper error.
	 */
	private function wpdb_update( $table, $data, $where ) {
		global $wpdb;
		if ( isset( $wpdb->last_error ) ) {
			$wpdb->last_error = '';
		} try {
			$result = $wpdb->update( $table, $data, $where );
		} catch ( Throwable $error ) {
			return self::database_error( 'item_command_write_failed', __( 'The item data could not be written.', 'free-library' ) );
		} if ( false === $result || ! empty( $wpdb->last_error ) ) {
			return self::database_error( 'item_command_write_failed', __( 'The item data could not be written.', 'free-library' ) );
		}
		return (int) $result;
	}

	/**
	 * Run a guarded wpdb insert.
	 *
	 * @param mixed $table Raw table argument passed to wpdb.
	 * @param mixed $data Raw column values passed to wpdb.
	 * @return int|WP_Error Native wpdb acknowledgement or wrapper error.
	 */
	private function wpdb_insert( $table, $data ) {
		global $wpdb;
		if ( isset( $wpdb->last_error ) ) {
			$wpdb->last_error = '';
		} try {
			$result = $wpdb->insert( $table, $data );
		} catch ( Throwable $error ) {
			return self::database_error( 'item_command_relation_write_failed', __( 'The item relation could not be written.', 'free-library' ) );
		} if ( false === $result || 0 === (int) $result || ! empty( $wpdb->last_error ) ) {
			return self::database_error( 'item_command_relation_write_failed', __( 'The item relation could not be written.', 'free-library' ) );
		}
		return (int) $result;
	}

	/**
	 * Run a guarded wpdb delete.
	 *
	 * @param mixed $table Raw table argument passed to wpdb.
	 * @param mixed $where Raw row selector passed to wpdb.
	 * @return int|WP_Error Native wpdb acknowledgement or wrapper error.
	 */
	private function wpdb_delete( $table, $where ) {
		global $wpdb;
		if ( isset( $wpdb->last_error ) ) {
			$wpdb->last_error = '';
		} try {
			$result = $wpdb->delete( $table, $where );
		} catch ( Throwable $error ) {
			return self::database_error( 'item_command_relation_write_failed', __( 'The item relation could not be removed.', 'free-library' ) );
		} if ( false === $result || ! empty( $wpdb->last_error ) ) {
			return self::database_error( 'item_command_relation_write_failed', __( 'The item relation could not be removed.', 'free-library' ) );
		}
		return (int) $result;
	}

	/**
	 * Count Unicode characters in a value.
	 *
	 * @param mixed $value Raw value whose Unicode length is measured.
	 * @return int Unicode character count.
	 */
	private static function unicode_length( $value ) {
		$count = preg_match_all( '/./us', (string) $value );
		return false === $count ? strlen( (string) $value ) : $count;
	}
	/**
	 * Admit a value as a positive integer when valid.
	 *
	 * @param mixed $value Raw candidate value.
	 * @return positive-int|false Positive integer, or false when not admitted.
	 */
	private static function positive_integer( $value ) {
		return is_int( $value ) && $value > 0 ? $value : false;
	}
	/**
	 * Create a validation error with the supplied details.
	 *
	 * @param string                 $code Error code.
	 * @param string                 $message Error message.
	 * @param array<array-key,mixed> $data Additional error data.
	 * @return WP_Error WordPress validation error.
	 */
	private static function validation_error( $code, $message, $data = array() ) {
		$data['status'] = $data['status'] ?? 400;
		return new WP_Error( $code, $message, $data );
	}
	/**
	 * Create a conflict error with the supplied code and message.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @return WP_Error WordPress conflict error.
	 */
	private static function conflict_error( $code, $message ) {
		return new WP_Error( $code, $message, array( 'status' => 409 ) );
	}
	/**
	 * Create a relation target error with the supplied details.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @return WP_Error WordPress relation-target error.
	 */
	private static function relation_target_error( $code, $message ) {
		return new WP_Error( $code, $message, array( 'status' => 404 ) );
	}
	/**
	 * Create a database error with the supplied code and message.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @return WP_Error WordPress database error.
	 */
	private static function database_error( $code, $message ) {
		return new WP_Error( $code, $message, array( 'status' => 500 ) );
	}
}
