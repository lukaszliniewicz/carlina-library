<?php
/**
 * Child hierarchy persistence and retained references.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Item_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-item-input.php';
}

/** Completes explicit hierarchy effects using current canonical references. */
class Free_Library_Structure_Service {

	/**
	 * Canonical taxonomy owner.
	 *
	 * @var Free_Library_Taxonomy_Service
	 */
	protected $taxonomy_service;

	/** Initialize the taxonomy owner. */
	public function __construct() {
		$this->taxonomy_service = new Free_Library_Taxonomy_Service();
	}

	/**
	 * Complete the supplied hierarchy and reference effects in order.
	 *
	 * @param mixed $parent_id Current parent item before identifier admission.
	 * @param mixed $structure_data Supplied structure families before admission.
	 * @param mixed $context Existing private writer context before admission.
	 * @return true|WP_Error Required completion or finite failure.
	 */
	public function update_structure( mixed $parent_id, mixed $structure_data, mixed $context = array() ): true|WP_Error {
		$result = Free_Library_Item_Input::validate( $structure_data );
		if ( is_wp_error( $result ) ) {
			return $result;
		}
		$result = true;
		try {
			$parent_id = $this->hierarchy_database_id( $parent_id );
			$result    = null === $parent_id ? $this->structure_read_failure() : free_library_assert_item_library_writable( $parent_id );
			if ( ! is_wp_error( $result ) ) {
				if ( ! is_array( $structure_data ) || ! is_array( $context )
					|| ( array_key_exists( 'children', $structure_data ) && ! is_array( $structure_data['children'] ) )
					|| ( array_key_exists( 'references', $structure_data ) && ! is_array( $structure_data['references'] ) )
					|| ( array_key_exists( 'reference_additions', $structure_data ) && ! is_array( $structure_data['reference_additions'] ) ) ) {
					$result = $this->structure_read_failure();
				} elseif ( ( array_key_exists( 'children', $structure_data ) || array_key_exists( 'references', $structure_data ) || array_key_exists( 'reference_additions', $structure_data ) )
						&& ! is_object( $context['write_service'] ?? null ) ) {

						$result = new WP_Error( 'rest_child_save_failed', __( 'The child item could not be saved.', 'free-library' ), array( 'status' => 500 ) );
				} else {
					$result = true;
					if ( array_key_exists( 'children', $structure_data ) && array() !== $structure_data['children'] ) {
						$result = $this->save_hierarchical_children( $parent_id, $structure_data['children'], $context );
					}
					if ( true === $result && array_key_exists( 'references', $structure_data ) ) {
						$result = $context['write_service']->save_item_references( $parent_id, $structure_data['references'] );
					}
					if ( true === $result && array_key_exists( 'reference_additions', $structure_data ) ) {
						$result = $context['write_service']->add_item_references( $parent_id, $structure_data['reference_additions'] );
					}
				}
			}
		} catch ( Throwable $error ) {
			$result = $this->structure_read_failure();
		}
		if ( true !== $result ) {
			// Earlier siblings or removals may persist; this is no whole-form rollback.
			free_library_bump_public_cache_version();
			return is_wp_error( $result ) ? $result : $this->structure_read_failure();
		}
		return true;
	}
	/**
	 * Save the supplied children with current inheritance and exact child results.
	 *
	 * @param int                    $parent_id Parent item.
	 * @param mixed                  $children Child payloads before admission.
	 * @param array<array-key,mixed> $context Internal writer and taxonomy proof.
	 * @return true|WP_Error Required completion.
	 */
	private function save_hierarchical_children( int $parent_id, mixed $children, array $context ): true|WP_Error {
		$write_service = $context['write_service'] ?? null;
		if ( ! is_object( $write_service ) || ! is_array( $children ) ) {
			return $this->structure_read_failure();
		}

		// Resolve every supplied type slug before the first child is detached,
		// deleted, created, or updated. This is a bounded taxonomy preflight,
		// not a claim that the complete structure mutation is transactional.
		$resolution_context = isset( $context['taxonomy_resolution'] )
			? $context['taxonomy_resolution']
			: $this->build_type_resolution_context( $children );
		if ( isset( $context['taxonomy_resolution'] ) ) {
			$expected_path      = is_array( $resolution_context ) && is_array( $resolution_context['path'] ?? null )
				? $resolution_context['path']
				: array();
			$resolution_context = $this->validate_type_resolution_context( $children, $resolution_context, $expected_path );
		}
		if ( is_wp_error( $resolution_context ) ) {
			return $resolution_context;
		}

		$parent_item = $this->read_hierarchy_item( $parent_id, true );
		if ( is_wp_error( $parent_item ) ) {
			return $parent_item;
		}
		$inherited_authors = array();
		foreach ( $children as $child ) {
			if ( ! is_array( $child ) ) {
				continue;
			}
			if ( Free_Library_Item_Input::is_terminal_child( $child ) ) {
				continue;
			}
			if ( array_key_exists( 'authors', $child ) && is_array( $child['authors'] ) ) {
				continue;
			}
			$inherited_authors = $this->read_hierarchy_authors( $parent_id );
			if ( is_wp_error( $inherited_authors ) ) {
				return $inherited_authors;
			}
			break;
		}

		$menu_order       = 0;
		$child_resolution = 0;
		foreach ( $children as $child_key => $child ) {
			if ( ! is_array( $child ) ) {
				continue;
			}
			$type_node = $resolution_context['children'][ $child_resolution ] ?? null;
			++$child_resolution;
			$child_id = Free_Library_Item_Input::node_id( $child );

			// A linked LMS child is canonical Library data. Removing the link
			// must detach it from this hierarchy without deleting the item.
			if ( isset( $child['detach'] ) && '1' == $child['detach'] && $child_id > 0 ) {
				$stored_child = $this->read_hierarchy_item( $child_id, false );
				if ( is_wp_error( $stored_child ) ) {
					return $stored_child;
				}
				if ( null === $stored_child || $parent_id !== $this->hierarchy_database_id( $stored_child['parent_id'], true ) ) {
					return new WP_Error( 'rest_invalid_child_item', __( 'You do not have permission to detach this child item from the current parent.', 'free-library' ), array( 'status' => 403 ) );
				}
				$writable = free_library_assert_item_library_writable( (object) $stored_child );
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
				if ( true !== free_library_user_can_edit_item( (object) $stored_child ) ) {
					return new WP_Error( 'rest_invalid_child_item', __( 'You do not have permission to detach this child item from the current parent.', 'free-library' ), array( 'status' => 403 ) );
				}
				$detached = $this->detach_child( $child_id, $parent_id );
				if ( is_wp_error( $detached ) ) {
					return $detached;
				}
				continue;
			}

			// Handle delete.
			if ( isset( $child['delete'] ) && '1' == $child['delete'] && $child_id > 0 ) {
				$membership = $this->child_belongs_to_parent( $child_id, $parent_id );
				if ( is_wp_error( $membership ) ) {
					return $membership;
				}
				if ( ! $membership ) {
					return new WP_Error( 'rest_invalid_child_item', __( 'You do not have permission to delete this child item from the current parent.', 'free-library' ), array( 'status' => 403 ) );
				}
				$stored_child = $this->read_hierarchy_item( $child_id, false );
				if ( is_wp_error( $stored_child ) ) {
					return $stored_child;
				}
				if ( null === $stored_child ) {
					return new WP_Error( 'rest_invalid_child_item', __( 'You do not have permission to delete this child item from the current parent.', 'free-library' ), array( 'status' => 403 ) );
				}
				$writable = free_library_assert_item_library_writable( (object) $stored_child );
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
				if ( true !== free_library_user_can_edit_item( (object) $stored_child ) ) {
					return new WP_Error( 'rest_invalid_child_item', __( 'You do not have permission to delete this child item from the current parent.', 'free-library' ), array( 'status' => 403 ) );
				}
				try {
					$deleted = $write_service->delete_item( $child_id, true );
				} catch ( Throwable $error ) {
					$deleted = false;
				}
				if ( is_wp_error( $deleted ) ) {
					return $deleted;
				}
				if ( true !== $deleted ) {
					return new WP_Error( 'rest_child_delete_failed', __( 'The child item could not be deleted.', 'free-library' ), array( 'status' => 500 ) );
				}
				continue;
			}

			// Canonical media envelopes are child-writer inputs.
			// Refuse malformed values before constructing or submitting a child write.
			if ( ( array_key_exists( 'versions', $child ) && ! is_array( $child['versions'] ) )
				|| ( array_key_exists( 'delete_versions', $child ) && ! is_array( $child['delete_versions'] ) ) ) {
				return $this->structure_read_failure();
			}

			++$menu_order;

			// Resolve Type ID from Slug if provided.
			$type_term_id = is_array( $type_node ) ? (int) $type_node['term_id'] : 0;

			// --- FIX START: Determine Title Fallback ---
			$title = isset( $child['title'] ) ? $child['title'] : '';

			// If title is empty, try to grab filename from versions.
			if ( empty( $title ) && ! empty( $child['versions'] ) ) {
				$v = $child['versions'][0];
				if ( ! empty( $v['original_filename'] ) ) {
					$title = $v['original_filename'];
				} elseif ( ! empty( $v['source_media_filename'] ) ) {
					$title = $v['source_media_filename'];
				}
			}

			// Skip children that still have no title.
			if ( empty( $title ) ) {
				continue;
			}
			// --- FIX END ---

			$date_display = $child['date_display'] ?? null;
			$stored_child = array();
			if ( $child_id > 0 ) {
				$stored_child = $this->read_hierarchy_item( $child_id, false );
				if ( is_wp_error( $stored_child ) ) {
					return $stored_child;
				}
				if ( null === $stored_child || $parent_id !== $this->hierarchy_database_id( $stored_child['parent_id'], true ) ) {
					return new WP_Error( 'rest_invalid_child_item', __( 'You do not have permission to update this child item from the current parent.', 'free-library' ), array( 'status' => 403 ) );
				}
				$writable = free_library_assert_item_library_writable( (object) $stored_child );
				if ( is_wp_error( $writable ) ) {
					return $writable;
				}
				if ( true !== free_library_user_can_edit_item( (object) $stored_child ) ) {
					return new WP_Error( 'rest_invalid_child_item', __( 'You do not have permission to update this child item from the current parent.', 'free-library' ), array( 'status' => 403 ) );
				}
			}
			if ( null === $date_display ) {
				$date_display = $stored_child['date_display'] ?? '';
			}
			// Prepare payload for Write Service.
			$child_taxonomies = array();
			if ( $type_term_id > 0 ) {
				$child_taxonomies[ FREE_LIBRARY_PREFIX . '_type' ] = $type_term_id;
			}
			// Preserve other taxonomies if passed in child payload.
			if ( isset( $child['taxonomies'] ) && is_array( $child['taxonomies'] ) ) {
				foreach ( $child['taxonomies'] as $tax => $terms ) {
					if ( ( FREE_LIBRARY_PREFIX . '_type' ) !== $tax ) {
						$child_taxonomies[ $tax ] = $terms;
					}
				}
			}
			$child_payload = array(
				'item_id'         => $child_id,
				'parent_id'       => $parent_id,
				'title'           => $title, // Use the resolved title.
				'description'     => array_key_exists( 'description', $child ) ? $child['description'] : ( $stored_child['description'] ?? '' ),
				'extra_data'      => array_key_exists( 'extra_data', $child ) ? $child['extra_data'] : ( ! empty( $stored_child['extra_data'] ) ? json_decode( $stored_child['extra_data'], true ) : array() ),

				'date_display'    => $date_display,

				'status'          => isset( $child['status'] ) ? sanitize_key( $child['status'] ) : ( $parent_item && ! empty( $parent_item->status ) ? $parent_item->status : 'publish' ),
				'is_unlisted'     => '1',  // Children usually unlisted from main catalogue
				// New children inherit their parent's confidentiality instead
				// of falling through to the writer's public/default defaults.
				'visibility'      => $stored_child['visibility'] ?? ( $parent_item->visibility ?? 'public' ),
				'access_level'    => $stored_child['access_level'] ?? ( $parent_item->access_level ?? 'default' ),
				'lms_mode'        => $context['lms_mode'] ?? false,
				'menu_order'      => $menu_order,
			);
			if ( array() !== $child_taxonomies ) {
				$child_payload['item_taxonomies'] = $child_taxonomies;
			}
			foreach ( array( 'publisher', 'container_title', 'identifier_1', 'identifier_2', 'part_detail_1', 'part_detail_2', 'extent', 'date_end' ) as $field ) {
				if ( isset( $child[ $field ] ) ) {
					$child_payload[ $field ] = $child[ $field ];
				}
			}
			if ( array_key_exists( 'delete_versions', $child ) ) {
				$child_payload['delete_versions'] = $child['delete_versions'];
			}

			// Only the canonical parent field participates in item-language inheritance.
			if ( isset( $child['language_code'] ) ) {
				$child_payload['language_code'] = free_library_normalize_language_code( $child['language_code'], 'und' );
			} elseif ( $parent_item && ! empty( $parent_item->language_code ) ) {
				$child_payload['language_code'] = free_library_normalize_language_code( $parent_item->language_code, 'und' );
			}

			// Explicit empty relationships clear inheritance. Otherwise copy
			// ordered canonical references without resolving names or credits
			// into new identities.
			if ( array_key_exists( 'authors', $child ) && is_array( $child['authors'] ) ) {
				$child_payload['authors'] = $child['authors'];
			} elseif ( ! empty( $inherited_authors ) ) {
				$child_payload['authors'] = $inherited_authors;
			} else {
				$child_payload['author_id'] = get_current_user_id();
			}

			if ( array_key_exists( 'versions', $child ) ) {
				$child_payload['versions'] = $child['versions'];
			}

			// Recursion. Keep these groups in the same merge order used by
			// Item Write Service when it invokes this service recursively.
			if ( ! empty( $child['structure'] ) ) {
				$child_payload['structure'] = $child['structure'];
			}
			if ( ! empty( $child['auxiliary'] ) ) {
				$child_payload['auxiliary'] = $child['auxiliary'];
			}
			if ( ! empty( $child['related_materials'] ) ) {
				$child_payload['related_materials'] = $child['related_materials'];
			}
			if ( ! empty( $child['children'] ) ) {
				$child_payload['children'] = $child['children'];
			}

			$child_context = array( 'taxonomy_resolution' => $type_node );
			if ( $child_id > 0 ) {
				$child_context['hierarchy_parent_id'] = $parent_id;
			}

			try {
				$result = $child_id > 0
					? $write_service->update_item( $child_id, $child_payload, $child_context )
					: $write_service->create_item( $child_payload, $child_context );
			} catch ( Throwable $error ) {
				$result = false;
			}
			if ( is_wp_error( $result ) ) {
				return $result;
			}
			if ( ! is_int( $result ) || $result < 1 || ( $child_id > 0 && $child_id !== $result ) ) {
				return new WP_Error( 'rest_child_save_failed', __( 'The child item could not be saved.', 'free-library' ), array( 'status' => 500 ) );
			}
		}

		return true;
	}

	/**
	 * Build and validate the private recursive taxonomy proof tree.
	 *
	 * @param mixed          $children Child payloads before array admission.
	 * @param array<int,int> $base_path Current ordinal path.
	 * @param int            $depth Current depth.
	 * @return array<string,mixed>|WP_Error Proof tree or finite failure.
	 */
	private function build_type_resolution_context( mixed $children, array $base_path = array(), int $depth = 0 ): array|WP_Error {
		if ( ! is_array( $children ) ) {
			return array(
				'version'  => 1,
				'path'     => $base_path,
				'children' => array(),
			);
		}
		if ( $depth >= 256 ) {
			return new WP_Error( 'rest_structure_depth_exceeded', __( 'The selected item hierarchy is too deep.', 'free-library' ), array( 'status' => 409 ) );
		}

		$nodes   = array();
		$ordinal = 0;
		foreach ( $children as $child ) {
			if ( ! is_array( $child ) ) {
				continue;
			}
			$path = array_merge( $base_path, array( $ordinal ) );
			$node = $this->build_type_resolution_node( $child, $path, $depth );
			if ( is_wp_error( $node ) ) {
				return $node;
			}
			$nodes[] = $node;
			++$ordinal;
		}

		return array(
			'version'  => 1,
			'path'     => $base_path,
			'children' => $nodes,
		);
	}

	/**
	 * Resolve one admitted child and its nested taxonomy proof.
	 *
	 * @param array<array-key,mixed> $child Admitted child payload.
	 * @param array<int,int>         $path Current ordinal path.
	 * @param int                    $depth Current depth.
	 * @return array<string,mixed>|WP_Error Proof node or finite failure.
	 */
	private function build_type_resolution_node( array $child, array $path, int $depth ): array|WP_Error {
		$input_signature = Free_Library_Item_Type_Proof::input_signature_for_resolution( $child );
		$term_id         = 0;

		if ( 'terminal' === $input_signature ) {
			return array(
				'version'          => 1,
				'path'             => $path,
				'index'            => (int) end( $path ),
				'input_signature'  => $input_signature,
				'term_id'          => 0,
				'output_signature' => 'none',
				'children'         => array(),
			);
		}

		if ( 0 === strpos( $input_signature, 'slug:' ) ) {
			$type_result = $this->taxonomy_service->get_term_id_by_slug_result( substr( $input_signature, 5 ) );
			if ( $type_result['query_failed'] ) {
				return Free_Library_Item_Type_Proof::database_error();
			}
			$term_id = $type_result['found'] ? (int) $type_result['value'] : 0;
		} elseif ( 0 === strpos( $input_signature, 'term:' ) ) {
			$term_id = (int) substr( $input_signature, 5 );
		}

		$nested_context = $this->build_type_resolution_context( Free_Library_Item_Type_Proof::merge_nested_children( $child ), $path, $depth + 1 );
		if ( is_wp_error( $nested_context ) ) {
			return $nested_context;
		}

		return array(
			'version'          => 1,
			'path'             => $path,
			'index'            => (int) end( $path ),
			'input_signature'  => $input_signature,
			'term_id'          => $term_id,
			'output_signature' => $term_id > 0 ? 'term:' . $term_id : 'none',
			'children'         => $nested_context['children'],
		);
	}

	/**
	 * Reprove the retained taxonomy tree against the current child inputs.
	 *
	 * The per-node admission and recursion belong to
	 * Free_Library_Item_Type_Proof; this method keeps only the container path
	 * and exact child-count contract.
	 *
	 * @param mixed $children Child payloads.
	 * @param mixed $context Retained proof before admission.
	 * @param mixed $expected_path Expected ordinal path before admission.
	 * @param int   $depth Current depth.
	 * @return array<array-key,mixed>|WP_Error Admitted proof or finite failure.
	 */
	private function validate_type_resolution_context( mixed $children, mixed $context, mixed $expected_path = array(), int $depth = 0 ): array|WP_Error {
		if ( ! Free_Library_Item_Type_Proof::valid_path( $expected_path ) || ! is_array( $context ) || 1 !== (int) ( $context['version'] ?? 0 ) || ! is_array( $context['path'] ?? null ) || $context['path'] !== $expected_path || ! is_array( $context['children'] ?? null ) ) {
			return Free_Library_Item_Type_Proof::database_error();
		}
		if ( $depth >= 256 ) {
			return Free_Library_Item_Type_Proof::database_error();
		}

		$actual_children = array();
		foreach ( (array) $children as $child ) {
			if ( is_array( $child ) ) {
				$actual_children[] = $child;
			}
		}
		if ( count( $actual_children ) !== count( $context['children'] ) ) {
			return Free_Library_Item_Type_Proof::database_error();
		}

		foreach ( $actual_children as $index => $actual ) {
			$node = $context['children'][ $index ];
			// phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Preserve current node observation before computing the expected traversal path.
			if ( ! is_array( $node ) || $node['path'] !== array_merge( $expected_path, array( $index ) ) || (int) ( $node['index'] ?? -1 ) !== $index ) {
				return Free_Library_Item_Type_Proof::database_error();
			}
			$nested = Free_Library_Item_Type_Proof::validate_context( $actual, $node, $depth, true );
			if ( is_wp_error( $nested ) ) {
				return $nested;
			}
		}

		return $context;
	}

	/**
	 * Observe the current connection diagnostic after a native operation.
	 *
	 * The shared wpdb error state can change between reads.
	 *
	 * @phpstan-impure
	 * @return bool Whether the current diagnostic is the empty string.
	 */
	private function hierarchy_database_diagnostic_is_clear(): bool {
		global $wpdb;
		return '' === $wpdb->last_error;
	}

	/**
	 * Return a finite read failure without SQL or private row contents.
	 *
	 * @return WP_Error Read failure.
	 */
	private function structure_read_failure(): WP_Error {
		return new WP_Error( 'rest_structure_read_failed', __( 'The item structure could not be read.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Admit a native database identifier without lossy coercion.
	 *
	 * @param mixed $value Database value.
	 * @param bool  $allow_zero Whether the root sentinel is permitted.
	 * @return int|null Exact integer or malformed value.
	 */
	private function hierarchy_database_id( mixed $value, bool $allow_zero = false ): ?int {
		if ( is_int( $value ) ) {
			return $value >= ( $allow_zero ? 0 : 1 ) ? $value : null;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/\A[0-9]+\z/', $value ) ) {
			return null;
		}
		$digits = ltrim( $value, '0' );
		$limit  = (string) PHP_INT_MAX;
		if ( strlen( $digits ) > strlen( $limit ) || ( strlen( $digits ) === strlen( $limit ) && strcmp( $digits, $limit ) > 0 ) ) {
			return null;
		}
		$id = (int) $value;
		return $id >= ( $allow_zero ? 0 : 1 ) ? $id : null;
	}

	/**
	 * Read complete consumed inheritance facts before building a child payload.
	 *
	 * @param int  $item_id Exact requested item.
	 * @param bool $is_parent Whether the row is the inheritance parent.
	 * @return object|array<array-key,mixed>|null Parent object, child row, null or finite WP_Error (WP_Error is an object).
	 */
	private function read_hierarchy_item( int $item_id, bool $is_parent ): object|array|null {
		global $wpdb;
		try {
			$table            = Free_Library_Database::instance()->get_table_name( 'items' );
			$wpdb->last_error = '';
			$query            = $is_parent
				? $wpdb->prepare( 'SELECT language_code, status, visibility, access_level, id FROM %i WHERE id = %d', $table, $item_id )
				: $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $item_id );
			if ( ! is_string( $query ) || ! $this->hierarchy_database_diagnostic_is_clear() ) {
				return $this->structure_read_failure();
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- This current inheritance read uses the prepared statement checked immediately above; cached policy facts are insufficient.
			$row = $is_parent ? $wpdb->get_row( $query ) : $wpdb->get_row( $query, ARRAY_A );
			if ( ! $this->hierarchy_database_diagnostic_is_clear() || ( $is_parent ? ! is_object( $row ) : ( null !== $row && ! is_array( $row ) ) ) ) {
				return $this->structure_read_failure();
			}
			if ( null === $row ) {
				return null;
			}
			$facts = $is_parent ? get_object_vars( $row ) : $row;
			if ( ! array_key_exists( 'id', $facts ) || $item_id !== $this->hierarchy_database_id( $facts['id'] ) ) {
				return $this->structure_read_failure();
			}
			$nullable_fields = $is_parent ? array( 'language_code', 'status' ) : array( 'description', 'date_display', 'extra_data' );
			foreach ( $nullable_fields as $field ) {
				if ( ! array_key_exists( $field, $facts ) || ( null !== $facts[ $field ] && ! is_string( $facts[ $field ] ) ) ) {
					return $this->structure_read_failure();
				}
			}
			if ( ! in_array( $facts['visibility'] ?? null, array( 'public', 'private' ), true )
				|| ! in_array( $facts['access_level'] ?? null, array( '', 'default', 'public', 'public_view_private_access', 'members_only' ), true )
				|| ( ! $is_parent && ( ! array_key_exists( 'parent_id', $facts ) || null === $this->hierarchy_database_id( $facts['parent_id'], true ) ) ) ) {
				return $this->structure_read_failure();
			}
			return $row;
		} catch ( Throwable $error ) {
			return $this->structure_read_failure();
		}
	}

	/**
	 * Read ordered canonical references before any child effect needs inheritance.
	 *
	 * @param int $parent_id Current parent item.
	 * @return list<array{author_id:int,role:string,display_name:string|null}>|WP_Error References or finite failure.
	 */
	private function read_hierarchy_authors( int $parent_id ): array|WP_Error {
		global $wpdb;
		try {
			$database         = Free_Library_Database::instance();
			$relations        = $database->get_table_name( 'item_author_relationships' );
			$authors          = $database->get_table_name( 'authors' );
			$wpdb->last_error = '';
			$query            = $wpdb->prepare(
				'SELECT r.author_id, r.author_role, r.display_name, a.id AS canonical_author_id FROM %i r LEFT JOIN %i a ON a.id = r.author_id WHERE r.item_id = %d ORDER BY r.sort_order ASC, r.id ASC',
				$relations,
				$authors,
				$parent_id
			);
			if ( ! is_string( $query ) || ! $this->hierarchy_database_diagnostic_is_clear() ) {
				return $this->structure_read_failure();
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Inheritance needs current canonical references; the prepared query and diagnostic were checked immediately above.
			$rows = $wpdb->get_results( $query );
			if ( ! $this->hierarchy_database_diagnostic_is_clear() || ! is_array( $rows ) || ! array_is_list( $rows ) ) {
				return $this->structure_read_failure();
			}
			$references = array();
			foreach ( $rows as $row ) {
				if ( ! is_object( $row ) || ! property_exists( $row, 'author_id' ) || ! property_exists( $row, 'canonical_author_id' )
					|| ! property_exists( $row, 'author_role' ) || ! property_exists( $row, 'display_name' )
					|| ! is_string( $row->author_role ) || '' === trim( $row->author_role )
					|| ( null !== $row->display_name && ! is_string( $row->display_name ) ) ) {
					return $this->structure_read_failure();
				}
				$author_id = $this->hierarchy_database_id( $row->author_id );
				if ( null === $author_id || $author_id !== $this->hierarchy_database_id( $row->canonical_author_id ) ) {
					return $this->structure_read_failure();
				}
				$references[] = array(
					'author_id'    => $author_id,
					'role'         => $row->author_role,
					'display_name' => $row->display_name,
				);
			}
			return $references;
		} catch ( Throwable $error ) {
			return $this->structure_read_failure();
		}
	}

	/**
	 * Distinguish clean non-membership from unavailable membership facts.
	 *
	 * @param int $child_id Current child.
	 * @param int $parent_id Expected parent.
	 * @return bool|WP_Error Current membership or finite read failure.
	 */
	private function child_belongs_to_parent( int $child_id, int $parent_id ): bool|WP_Error {
		global $wpdb;
		try {
			$table            = Free_Library_Database::instance()->get_table_name( 'items' );
			$wpdb->last_error = '';
			$query            = $wpdb->prepare( 'SELECT parent_id FROM %i WHERE id = %d', $table, $child_id );
			if ( ! is_string( $query ) || ! $this->hierarchy_database_diagnostic_is_clear() ) {
				return $this->structure_read_failure();
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Current membership must be read from the prepared query checked above.
			$actual_parent = $wpdb->get_var( $query );
			if ( ! $this->hierarchy_database_diagnostic_is_clear() || ( null !== $actual_parent && null === $this->hierarchy_database_id( $actual_parent, true ) ) ) {
				return $this->structure_read_failure();
			}
			return null !== $actual_parent && $parent_id === $this->hierarchy_database_id( $actual_parent, true );
		} catch ( Throwable $error ) {
			return $this->structure_read_failure();
		}
	}

	/**
	 * Detach one linked child while preserving its exact canonical metadata bytes.
	 *
	 * @param int $child_id Current child.
	 * @param int $parent_id Expected current parent.
	 * @return true|WP_Error Exact stored completion or finite failure.
	 */
	private function detach_child( int $child_id, int $parent_id ): true|WP_Error {
		global $wpdb;
		$failure = new WP_Error( 'rest_child_detach_failed', __( 'The linked child item could not be detached.', 'free-library' ), array( 'status' => 500 ) );
		$writing = false;
		$member  = $this->child_belongs_to_parent( $child_id, $parent_id );
		if ( is_wp_error( $member ) ) {
			return $member;
		}
		if ( ! $member ) {
			return new WP_Error( 'rest_invalid_child_item', __( 'You do not have permission to detach this child item from the current parent.', 'free-library' ), array( 'status' => 403 ) );
		}
		try {
			$writable = free_library_assert_item_library_writable( $child_id );
			if ( is_wp_error( $writable ) ) {
				return $writable;
			}
			$table            = Free_Library_Database::instance()->get_table_name( 'items' );
			$wpdb->last_error = '';
			$query            = $wpdb->prepare( 'SELECT id, parent_id, extra_data FROM %i WHERE id = %d', $table, $child_id );
			if ( ! is_string( $query ) || ! $this->hierarchy_database_diagnostic_is_clear() ) {
				return $this->structure_read_failure();
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The prepared metadata read was checked above; uncertain bytes must never be normalized away.
			$stored = $wpdb->get_row( $query );
			if ( ! $this->hierarchy_database_diagnostic_is_clear() || ! is_object( $stored ) || $child_id !== $this->hierarchy_database_id( $stored->id ?? null )
				|| $parent_id !== $this->hierarchy_database_id( $stored->parent_id ?? null, true ) || ! property_exists( $stored, 'extra_data' )
				|| ( null !== $stored->extra_data && ! is_string( $stored->extra_data ) ) ) {
				return $this->structure_read_failure();
			}
			$expected         = $stored->extra_data;
			$writing          = true;
			$wpdb->last_error = '';
			$update_query     = null === $stored->extra_data
				? $wpdb->prepare( 'UPDATE %i SET parent_id = 0, menu_order = 0 WHERE id = %d AND parent_id = %d AND extra_data IS NULL', $table, $child_id, $parent_id )
				: $wpdb->prepare( 'UPDATE %i SET parent_id = 0, menu_order = 0 WHERE id = %d AND parent_id = %d AND BINARY extra_data = BINARY %s', $table, $child_id, $parent_id, $stored->extra_data );
			if ( ! is_string( $update_query ) || ! $this->hierarchy_database_diagnostic_is_clear() ) {
				return $failure;
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The checked prepared update protects exact prior metadata bytes (or NULL), and the stored detached tuple is verified below.
			$updated = $wpdb->query( $update_query );
			if ( ! $this->hierarchy_database_diagnostic_is_clear() || ( 0 !== $updated && 1 !== $updated ) ) {
				return $failure;
			}
			$wpdb->last_error = '';
			$query            = $wpdb->prepare( 'SELECT id, parent_id, menu_order, extra_data FROM %i WHERE id = %d', $table, $child_id );
			if ( ! is_string( $query ) || ! $this->hierarchy_database_diagnostic_is_clear() ) {
				return $failure;
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prove the exact current detached tuple using the prepared readback checked above, including unchanged writes.
			$stored = $wpdb->get_row( $query );
			if ( ! $this->hierarchy_database_diagnostic_is_clear() || ! is_object( $stored ) || $child_id !== $this->hierarchy_database_id( $stored->id ?? null )
				|| 0 !== $this->hierarchy_database_id( $stored->parent_id ?? null, true ) || 0 !== $this->hierarchy_database_id( $stored->menu_order ?? null, true )
				|| ! property_exists( $stored, 'extra_data' ) || $expected !== $stored->extra_data ) {
				return $failure;
			}
			return true;
		} catch ( Throwable $error ) {
			return $writing ? $failure : $this->structure_read_failure();
		}
	}
}
