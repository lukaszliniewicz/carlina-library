<?php
/**
 * Provides bibliography reads, writes, and normalized metadata projections.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Bibliographic relationship and resource provenance boundary.
 *
 * Typed directed relations (translation_of, edition_of, revision_of,
 * excerpt_of, adaptation_of) identify a source for one owned item. Reads are
 * metadata-gated; writes require own-item edit authority plus an exact
 * expected_revision, run inside one database transaction, and never modify
 * the source record. The translation_group_id remains discovery only.
 *
 * Storage is additive: typed edges live in the existing
 * free_library_item_relations table (parent = owned item, child = source
 * item or 0 for an unknown/external source with a citation) with per-edge
 * JSON in the additive relation_metadata column. Provenance lives in the
 * owned item's extra_data JSON under a dedicated validated key. So does the
 * statement of why the item may be offered (`rights`), which an edition made by
 * machine needs before it is published (ADR-0209).
 *
 * @phpstan-type BibliographyRelation array{
 *     relation_type:string,
 *     source_item_id:int,
 *     source_version_id:int,
 *     source_citation:string,
 *     source_scope:string,
 *     scope_note:string,
 *     toc_citation:string
 * }
 * @phpstan-type BibliographyProvenance array{
 *     prepared_by:string,
 *     supplied_by:string,
 *     authorisation:array{basis:string,issuer:string,evidence:string},
 *     review_scope:string
 * }
 * @phpstan-type BibliographyResult array{
 *     item_id:int,
 *     expected_revision:int,
 *     language_codes:list<string>,
 *     relations:list<BibliographyRelation>,
 *     provenance:BibliographyProvenance,
 *     rights:array<string,mixed>|null,
 *     translation_group_id:string
 * }
 */
class Free_Library_Bibliography_Service {

	const RELATION_TABLE_FAMILY = 'item_relations';
	const PROVENANCE_KEY        = 'bibliography_provenance';
	const LANGUAGE_CODES_KEY    = 'bibliography_language_codes';

	const MAX_RELATIONS               = 50;
	const MAX_LANGUAGE_CODES          = 20;
	const MAX_CITATION_LENGTH         = 500;
	const MAX_SCOPE_NOTE_LENGTH       = 1000;
	const MAX_PROVENANCE_FIELD_LENGTH = 500;
	const MAX_REVIEW_SCOPE_LENGTH     = 1000;

	const RIGHTS_KEY             = 'rights';
	const RIGHTS_BASES           = array( 'public_domain', 'own', 'permission' );
	const MAX_RIGHTS_FROM_LENGTH = 300;
	const MAX_RIGHTS_DATE_LENGTH = 50;
	const MAX_RIGHTS_NOTE_LENGTH = 500;

	/**
	 * Return the directed bibliography relation types recognized by this service.
	 *
	 * @return string[]
	 */
	public static function relation_types() {
		return array( 'translation_of', 'edition_of', 'revision_of', 'excerpt_of', 'adaptation_of' );
	}

	/**
	 * Return the supported scope labels for bibliography sources.
	 *
	 * @return string[]
	 */
	public static function source_scopes() {
		return array( 'full', 'partial', 'unknown' );
	}

	/**
	 * Read the bibliography for one item. No writes, no DDL.
	 *
	 * Edges pointing at Library sources the caller may not see are filtered
	 * through the metadata/content policies: unreadable sources drop the
	 * edge, and version pins are only shown with source content access.
	 * In the default view context an unpublished source also drops the
	 * edge unless the caller may edit that source; the edit context (for
	 * callers who may edit this item) returns edges without that filter.
	 *
	 * @param mixed  $item_id Raw catalogue item identifier cast before lookup.
	 * @param string $context Read context: view (default) or edit.
	 * @return BibliographyResult|WP_Error
	 */
	public static function get_bibliography( $item_id, $context = 'view' ) {
		global $wpdb;
		$db          = Free_Library_Database::instance();
		$items_table = $db->get_table_name( 'items' );

		$item_id = (int) $item_id;
		if ( $item_id <= 0 ) {
			return new WP_Error( 'bibliography_item_invalid', __( 'A valid item ID is required.', 'free-library' ), array( 'status' => 400 ) );
		}

        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database; the ID remains a prepared value.
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", $item_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'bibliography_item_unavailable', __( 'The item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! $item ) {
			return new WP_Error( 'bibliography_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( 'publish' !== (string) ( $item->status ?? '' ) && ! Free_Library_Policy_Service::allows_publication_state( $item, (int) get_current_user_id() ) ) {
			return new WP_Error( 'bibliography_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( class_exists( 'Free_Library_Policy_Service' ) ) {
			$metadata = Free_Library_Policy_Service::decide_item_metadata_view( $item );
			if ( self::metadata_read_is_unavailable( $metadata ) ) {
				return new WP_Error( 'bibliography_item_unavailable', __( 'The item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
			}
			if ( ! self::decision_allows( $metadata ) ) {
				if ( Free_Library_Policy_Service::conceals_item( $item ) ) {
					return new WP_Error( 'bibliography_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
				}
				return new WP_Error( 'bibliography_forbidden', __( 'You do not have permission to view this item.', 'free-library' ), array( 'status' => 403 ) );
			}
		}

		$rows = self::typed_relation_rows( $item_id );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		// One bounded source read per chunk serves every relation, in place of
		// one primary-key SELECT per relation.
		$source_ids = array();
		foreach ( $rows as $row ) {
			$row       = is_array( $row ) ? $row : (array) $row;
			$source_id = (int) ( $row['child_item_id'] ?? 0 );
			if ( $source_id > 0 ) {
				$source_ids[ $source_id ] = true;
			}
		}
		$sources = array();
		if ( array() !== $source_ids && class_exists( 'Free_Library_Policy_Service' ) ) {
			foreach ( array_chunk( array_keys( $source_ids ), 100 ) as $source_chunk ) {
				$placeholders = implode( ',', array_fill( 0, count( $source_chunk ), '%d' ) );
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Table identifier is fixed by Free_Library_Database; generated placeholders match the bounded chunk and every ID is prepared.
				$source_rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id IN ({$placeholders})", $source_chunk ) );
				if ( ! is_array( $source_rows ) || ! empty( $wpdb->last_error ) ) {
					return new WP_Error( 'bibliography_source_unavailable', __( 'A source item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
				}
				foreach ( $source_rows as $source_row ) {
					if ( is_object( $source_row ) && isset( $source_row->id ) ) {
						$sources[ (int) $source_row->id ] = $source_row;
					}
				}
			}
		}

		$relations = array();
		foreach ( $rows as $row ) {
			$formatted = self::format_relation_for_reader( $row, 'edit' === $context, $sources );
			if ( is_wp_error( $formatted ) ) {
				return $formatted;
			}
			if ( null === $formatted ) {
				continue;
			}
			$relations[] = $formatted;
		}

		$codes = self::language_codes_from_extra( isset( $item->extra_data ) ? $item->extra_data : null );
		if ( null === $codes ) {
			// Preserve the existing bibliographic language until an editor
			// explicitly records actual document languages (including []).
			// Editing provenance alone must not erase a known language.
			$legacy_language = function_exists( 'free_library_normalize_language_code' )
				? free_library_normalize_language_code( (string) ( $item->language_code ?? '' ), 'und' )
				: strtolower( trim( (string) ( $item->language_code ?? '' ) ) );
			$codes           = '' !== $legacy_language && 'und' !== $legacy_language ? array( $legacy_language ) : array();
		}
		$rights = self::rights_from_extra( $item->extra_data ?? null );
		if ( null !== $rights && 'edit' !== $context ) {
			unset( $rights['recorded'] );
		}
		return array(
			'item_id'              => $item_id,
			'expected_revision'    => (int) $item->content_revision,
			'language_codes'       => $codes,
			'relations'            => $relations,
			'provenance'           => self::provenance_from_extra( isset( $item->extra_data ) ? $item->extra_data : null ),
			'rights'               => $rights,
			'translation_group_id' => isset( $item->translation_group_id ) && is_string( $item->translation_group_id ) ? $item->translation_group_id : '',
		);
	}

	/**
	 * Replace the bibliography for one owned item.
	 *
	 * Only the owned item row and its own typed edges are touched. Source
	 * records are read (metadata policy) but never written.
	 *
	 * @param mixed $item_id  Raw catalogue item identifier cast before lookup.
	 * @param mixed $input    Raw bibliography payload checked for supported fields and types.
	 * @param mixed  $actor_id Explicit acting user ID (canonical principal), cast before comparison.
	 * @param string $context  Read context for the returned bibliography: view (default) or edit.
	 * @return BibliographyResult|WP_Error GET-shaped bibliography on success.
	 */
	public static function save_bibliography( $item_id, $input, $actor_id = 0, $context = 'view' ) {
		global $wpdb;
		$db              = Free_Library_Database::instance();
		$items_table     = $db->get_table_name( 'items' );
		$relations_table = $db->get_table_name( self::RELATION_TABLE_FAMILY );

		$item_id  = (int) $item_id;
		$actor_id = (int) $actor_id > 0 ? (int) $actor_id : (int) get_current_user_id();
		if ( $item_id <= 0 ) {
			return new WP_Error( 'bibliography_item_invalid', __( 'A valid item ID is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( ! is_array( $input ) ) {
			return new WP_Error( 'bibliography_input_invalid', __( 'A bibliography object is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		// Strict shape: only the documented keys, a native integer revision,
		// and an actor matching the current policy principal.
		$unknown_keys = array_diff( array_keys( $input ), array( 'expected_revision', 'relations', 'provenance', 'language_codes', 'rights' ) );
		if ( ! empty( $unknown_keys ) ) {
			return new WP_Error( 'bibliography_input_invalid', __( 'The bibliography contains unsupported fields.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( ! array_key_exists( 'expected_revision', $input ) || ! is_int( $input['expected_revision'] ) || $input['expected_revision'] < 1 ) {
			return new WP_Error( 'bibliography_revision_required', __( 'A positive integer expected_revision is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		$expected_revision = (int) $input['expected_revision'];
		if ( (int) get_current_user_id() !== $actor_id ) {
			return new WP_Error( 'bibliography_actor_mismatch', __( 'The supplied actor does not match the current user.', 'free-library' ), array( 'status' => 403 ) );
		}

		// An omitted relations key preserves the stored edges (provenance-
		// or language-only PATCH). An explicit array replaces them; an
		// explicit [] clears only the typed edges, never reference edges.
		$relations_provided   = array_key_exists( 'relations', $input );
		$normalized_relations = array();
		if ( $relations_provided ) {
			$normalized_relations = self::normalize_relations( $input['relations'] );
			if ( is_wp_error( $normalized_relations ) ) {
				return $normalized_relations;
			}
		}

		$provenance_provided   = array_key_exists( 'provenance', $input );
		$normalized_provenance = null;
		if ( $provenance_provided ) {
			$normalized_provenance = self::normalize_provenance( $input['provenance'] );
			if ( is_wp_error( $normalized_provenance ) ) {
				return $normalized_provenance;
			}
		}

		$languages_provided   = array_key_exists( 'language_codes', $input );
		$normalized_languages = null;
		if ( $languages_provided ) {
			$normalized_languages = self::normalize_language_codes( $input['language_codes'] );
			if ( is_wp_error( $normalized_languages ) ) {
				return $normalized_languages;
			}
		}

		$rights_provided   = array_key_exists( 'rights', $input );
		$normalized_rights = null;
		if ( $rights_provided ) {
			$normalized_rights = self::normalize_rights( $input['rights'] );
			if ( is_wp_error( $normalized_rights ) ) {
				return $normalized_rights;
			}
		}

		// Own-item authority first: LMS-managed items stay fail-closed and no
		// row is touched before the guard passes.
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database; the ID remains a prepared value.
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", $item_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'bibliography_item_unavailable', __( 'The item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! $item ) {
			return new WP_Error( 'bibliography_item_not_found', __( 'The Library item does not exist.', 'free-library' ), array( 'status' => 404 ) );
		}
		$writable = free_library_assert_item_library_writable( $item );
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}
		if ( ! free_library_user_can_edit_item( $item, array(), $actor_id ) ) {
			return new WP_Error( 'bibliography_forbidden', __( 'You do not have permission to edit this item.', 'free-library' ), array( 'status' => 403 ) );
		}

		if ( ! $relations_provided && ! $provenance_provided && ! $languages_provided && ! $rights_provided ) {
			// Revision check with no writes.
			if ( (int) $item->content_revision !== $expected_revision ) {
				return new WP_Error(
					'bibliography_revision_conflict',
					__( 'The item was changed by another editor.', 'free-library' ),
					array(
						'status'            => 409,
						'expected_revision' => (int) $item->content_revision,
					)
				);
			}
			return self::get_bibliography( $item_id, $context );
		}

		// Writes are never lossy: without the additive relation_metadata
		// column, scope/version/citation would be silently dropped. Fail
		// closed until the controlled metadata migration completes. Reads
		// above degrade conservatively instead.
		if ( ! self::metadata_column_present() ) {
			return new WP_Error( 'bibliography_schema_pending', __( 'The bibliography storage is not ready yet.', 'free-library' ), array( 'status' => 500 ) );
		}

		// Source-side checks need only readable metadata, never edit rights.
		// No source record is modified by this write.
		$db_versions_table = $db->get_table_name( 'item_versions' );
		foreach ( $normalized_relations as $relation ) {
			$source_id         = (int) $relation['source_item_id'];
			$source_version_id = (int) $relation['source_version_id'];
			if ( $source_id <= 0 ) {
				// Unknown/external sources carry a citation, never a pinned
				// in-house version. Nothing is inferred for them.
				if ( $source_version_id > 0 ) {
					return new WP_Error( 'bibliography_source_version_external', __( 'An unknown or external source cannot pin a Library version.', 'free-library' ), array( 'status' => 400 ) );
				}
				continue;
			}
			if ( $source_id === $item_id ) {
				return new WP_Error( 'bibliography_source_self', __( 'An item cannot be a bibliographic source of itself.', 'free-library' ), array( 'status' => 409 ) );
			}
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database; the ID remains a prepared value.
			$source = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", $source_id ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return new WP_Error( 'bibliography_source_unavailable', __( 'A source item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
			}
			if ( ! $source || Free_Library_Policy_Service::conceals_item( $source ) ) {
				return new WP_Error( 'bibliography_source_not_found', __( 'A selected source item does not exist.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( ! self::source_metadata_readable( $source ) ) {
				return new WP_Error( 'bibliography_source_forbidden', __( 'A selected source item is not available to you.', 'free-library' ), array( 'status' => 403 ) );
			}
			if ( $source_version_id > 0 ) {
				// Pin membership is proved against the version's owning item
				// only. Provider hashes are never content digests.
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database; IDs remain prepared values.
				$pinned_owner = $wpdb->get_var( $wpdb->prepare( "SELECT item_id FROM {$db_versions_table} WHERE id = %d", $source_version_id ) );
				if ( ! empty( $wpdb->last_error ) ) {
					return new WP_Error( 'bibliography_source_version_unavailable', __( 'A pinned source version could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
				}
				if ( (int) $pinned_owner !== $source_id ) {
					return new WP_Error( 'bibliography_source_version_mismatch', __( 'A pinned source version does not belong to its source item.', 'free-library' ), array( 'status' => 400 ) );
				}
			}
			$cycle = self::same_type_cycle_exists( $item_id, (string) $relation['relation_type'], $source_id );
			if ( is_wp_error( $cycle ) ) {
				return $cycle;
			}
			if ( $cycle ) {
				return new WP_Error( 'bibliography_source_cycle', __( 'The selected source would create a circular bibliographic assertion.', 'free-library' ), array( 'status' => 409 ) );
			}
		}

		if ( ! self::save_transaction_ready( $items_table, $relations_table ) ) {
			return self::save_failure();
		}
		// The item form, cover jobs and file commands read extra_data, then write
		// it whole, under this lock. Without it one of them could write back what
		// it read before this statement.
		$locks = $rights_provided && class_exists( 'Free_Library_Media_Storage_Migration' );
		if ( $locks ) {
			$lock = Free_Library_Media_Storage_Migration::acquire_item_storage_lock( $item_id );
			if ( is_wp_error( $lock ) ) {
				return $lock;
			}
		}
		$needs_rollback = true;
		$failure_code   = 'bibliography_transaction_failed';
		try {
			if ( ! self::save_transaction_query( 'START TRANSACTION' ) ) {
				return self::save_failure();
			}
			// Own the full row, including fields this command must never change.
			$failure_code     = 'bibliography_item_unavailable';
			$wpdb->last_error = '';
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Canonical table identifier; item identity remains prepared.
			$locked        = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d FOR UPDATE", $item_id ) );
			$expected_item = self::save_item_row( $locked, $item_id );
			if ( ! empty( $wpdb->last_error ) || null === $expected_item ) {
				return self::save_failure( $failure_code );
			}
			if ( $expected_item['content_revision'] !== $expected_revision ) {
				return new WP_Error(
					'bibliography_revision_conflict',
					__( 'The item was changed by another editor.', 'free-library' ),
					array(
						'status'            => 409,
						'expected_revision' => $expected_item['content_revision'],
					)
				);
			}
			$wpdb->last_error = '';
			$writable         = free_library_assert_item_library_writable( $locked );
			if ( ! empty( $wpdb->last_error ) ) {
				return self::save_failure( $failure_code );
			}
			if ( is_wp_error( $writable ) ) {
				return $writable;
			}
			$wpdb->last_error = '';
			$editable         = free_library_user_can_edit_item( $locked, array(), $actor_id );
			if ( ! empty( $wpdb->last_error ) ) {
				return self::save_failure( $failure_code );
			}
			if ( ! $editable ) {
				return new WP_Error( 'bibliography_forbidden', __( 'You do not have permission to edit this item.', 'free-library' ), array( 'status' => 403 ) );
			}
			$failure_code = 'bibliography_relations_unavailable';
			$before_rows  = self::translation_source_relation_rows( $item_id, false );
			if ( is_wp_error( $before_rows ) ) {
				return $before_rows;
			}
			$expected_rows = array();
			$typed_count   = 0;
			foreach ( $before_rows as $row ) {
				if ( in_array( $row['relation_type'], self::relation_types(), true ) ) {
					++$typed_count;
					if ( $relations_provided ) {
						continue;
					}
				}
				$expected_rows[ $row['id'] ] = $row;
			}
			if ( $expected_revision >= PHP_INT_MAX ) {
				return self::save_failure( 'bibliography_revision_failed' );
			}
			if ( $relations_provided ) {
				$failure_code = 'bibliography_relations_failed';
				$deleted      = self::delete_typed_edges( $item_id, $typed_count );
				if ( is_wp_error( $deleted ) ) {
					return $deleted;
				}
				foreach ( $normalized_relations as $order => $relation ) {
					$inserted = self::insert_edge( $item_id, $relation, $order );
					if ( is_wp_error( $inserted ) ) {
						return $inserted;
					}
					if ( isset( $expected_rows[ $inserted['id'] ] ) ) {
						return self::translation_source_save_error();
					}
					$expected_rows[ $inserted['id'] ] = $inserted;
				}
			}
			ksort( $expected_rows, SORT_NUMERIC );
			$failure_code                      = 'bibliography_revision_failed';
			$new_revision                      = $expected_revision + 1;
			$item_update                       = array( 'content_revision' => $new_revision );
			$item_formats                      = array( '%d' );
			$expected_item['content_revision'] = $new_revision;
			if ( $provenance_provided || $languages_provided || $rights_provided ) {
				$merged_extra = $locked->extra_data;
				if ( $provenance_provided || $languages_provided ) {
					$merged_extra = self::merge_bibliography_extra( $merged_extra, $provenance_provided ? $normalized_provenance : null, $languages_provided ? $normalized_languages : null );
					if ( is_wp_error( $merged_extra ) ) {
						return $merged_extra;
					}
				}
				if ( null !== $normalized_rights ) {
					if ( '' === $normalized_rights['basis'] ) {
						$needed = self::assert_rights_not_needed( $item_id );
						if ( is_wp_error( $needed ) ) {
							return $needed;
						}
					}
					$merged_extra = self::extra_with_rights( $merged_extra, $normalized_rights, $actor_id );
					if ( is_wp_error( $merged_extra ) ) {
						return $merged_extra;
					}
				}
				$item_update['extra_data']   = $merged_extra;
				$item_formats[]              = '%s';
				$expected_item['extra_data'] = $merged_extra;
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required owned mutation under retained locks; exact uncached readback follows.
			$updated = $wpdb->update( $items_table, $item_update, array( 'id' => $item_id ), $item_formats, array( '%d' ) );
			if ( ! is_int( $updated ) || ! in_array( $updated, array( 0, 1 ), true ) || ! empty( $wpdb->last_error ) ) {
				return self::save_failure( $failure_code );
			}
			$failure_code     = 'bibliography_readback_failed';
			$wpdb->last_error = '';
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Canonical table identifier; exact owned row is read under its retained lock.
			$readback = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d FOR UPDATE", $item_id ) );
			if ( ! empty( $wpdb->last_error ) || self::save_item_row( $readback, $item_id ) !== $expected_item ) {
				return self::save_failure( $failure_code );
			}
			$readback_rows = self::translation_source_relation_rows( $item_id, false );
			if ( is_wp_error( $readback_rows ) ) {
				return self::save_failure( $failure_code );
			}
			$actual_rows = array();
			foreach ( $readback_rows as $row ) {
				$actual_rows[ $row['id'] ] = $row;
			}
			ksort( $actual_rows, SORT_NUMERIC );
			if ( $actual_rows !== $expected_rows ) {
				return self::save_failure( $failure_code );
			}
			if ( ! self::save_transaction_query( 'COMMIT AND NO CHAIN NO RELEASE' ) ) {
				return self::save_failure();
			}
			$needs_rollback = false;
		} catch ( Throwable $error ) {
			return self::save_failure( $failure_code );
		} finally {
			$rolled_back = ! $needs_rollback || self::save_transaction_query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			if ( $locks ) {
				Free_Library_Media_Storage_Migration::release_item_storage_lock( $item_id );
			}
			if ( ! $rolled_back ) {
				return self::save_failure();
			}
		}

		$saved = self::get_bibliography( $item_id, $context );
		if ( is_wp_error( $saved ) ) {
			// The write is durable; report the committed save without
			// pretending the failed response read undid it.
			return new WP_Error(
				'bibliography_read_after_save_failed',
				__( 'The bibliography was saved, but its response could not be loaded.', 'free-library' ),
				array(
					'status'         => 500,
					'item_id'        => $item_id,
					'save_committed' => true,
				)
			);
		}
		return $saved;
	}

	/**
	 * Admit the exact locked owned item, normalizing only its SQL identity/revision.
	 *
	 * @param mixed $row Full native item row.
	 * @param int   $item_id Expected item identity.
	 * @return array<string,mixed>|null
	 */
	private static function save_item_row( $row, $item_id ) {
		if ( ! $row instanceof stdClass ) {
			return null;
		}
		foreach ( array( 'id', 'content_revision', 'extra_data' ) as $field ) {
			if ( ! property_exists( $row, $field ) ) {
				return null;
			}
		}
		$id       = self::translation_source_integer( $row->id, false );
		$revision = self::translation_source_integer( $row->content_revision, false );
		if ( $item_id !== $id || null === $revision || $revision < 1 || ( null !== $row->extra_data && ! is_string( $row->extra_data ) ) ) {
			return null;
		}
		$values                     = (array) $row;
		$values['id']               = $id;
		$values['content_revision'] = $revision;
		ksort( $values, SORT_STRING );
		return $values;
	}

	/**
	 * Prove an idle principal connection and both transactional storage engines.
	 *
	 * @param mixed $items_table Canonical owned item table.
	 * @param mixed $relations_table Canonical relation table.
	 * @return bool
	 */
	private static function save_transaction_ready( $items_table, $relations_table ) {
		global $wpdb;
		try {
			if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
				$path = __DIR__ . '/../core/class-free-library-transaction-state.php';
				if ( ! is_file( $path ) ) {
					return false;
				}
				require_once $path;
			}
			if ( ! class_exists( 'Free_Library_Transaction_State' ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return false;
			}
			if ( ! is_string( $items_table ) || '' === $items_table || ! is_string( $relations_table ) || '' === $relations_table || $items_table === $relations_table ) {
				return false;
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read-only uncached engine proof for the two exact transaction participants.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT TABLE_NAME, ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN (%s, %s)', $items_table, $relations_table ), ARRAY_A );
			if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) || 2 !== count( $rows ) ) {
				return false;
			}
			$expected = array_fill_keys( array( $items_table, $relations_table ), true );
			foreach ( $rows as $row ) {
				if ( ! is_array( $row ) || 2 !== count( $row ) || ! isset( $row['TABLE_NAME'], $row['ENGINE'] ) || ! is_string( $row['TABLE_NAME'] ) || ! is_string( $row['ENGINE'] ) || ! isset( $expected[ $row['TABLE_NAME'] ] ) || 'innodb' !== strtolower( $row['ENGINE'] ) ) {
					return false;
				}
				unset( $expected[ $row['TABLE_NAME'] ] );
			}
			return empty( $expected );
		} catch ( Throwable $error ) {
			return false;
		}
	}

	/**
	 * Check native wpdb transaction-control acknowledgements, including integer zero.
	 *
	 * @param string $query Owned transaction-control statement.
	 * @return bool
	 */
	private static function save_transaction_query( $query ) {
		global $wpdb;
		$wpdb->last_error = '';
		try {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Only fixed START, COMMIT and ROLLBACK statements, without data values, reach this private helper.
			$result = $wpdb->query( $query );
		} catch ( Throwable $error ) {
			return false;
		}
		return is_int( $result ) && $result >= 0 && empty( $wpdb->last_error );
	}

	/**
	 * Retain the established finite save errors without exposing SQL diagnostics.
	 *
	 * @param string $code Existing failure code.
	 * @return WP_Error
	 */
	private static function save_failure( $code = 'bibliography_transaction_failed' ) {
		if ( 'bibliography_item_unavailable' === $code ) {
			return new WP_Error( $code, __( 'The item could not be locked.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( 'bibliography_relations_unavailable' === $code ) {
			return self::translation_source_read_error();
		}
		if ( 'bibliography_relations_failed' === $code ) {
			return self::translation_source_save_error();
		}
		$message = 'bibliography_readback_failed' === $code ? __( 'The bibliography save could not be verified.', 'free-library' ) : __( 'The bibliography could not be saved.', 'free-library' );
		return new WP_Error( $code, $message, array( 'status' => 500 ) );
	}

	/**
	 * Persist the directed translation_of edge implied by item creation or
	 * update without touching the source record. Idempotent: an identical
	 * stored edge is reused. Part of the caller's write; no revision bump.
	 * Refuses to persist when the metadata column is absent rather than
	 * silently dropping the edge scope.
	 *
	 * @param mixed $item_id   Raw owning item identifier cast before validation.
	 * @param mixed $source_id Raw source item identifier cast before validation.
	 * @return true|WP_Error
	 */
	public static function ensure_translation_source( $item_id, $source_id ) {
		global $wpdb;
		$item_id   = (int) $item_id;
		$source_id = (int) $source_id;
		if ( $item_id <= 0 || $source_id <= 0 || $source_id === $item_id ) {
			return new WP_Error( 'bibliography_source_invalid', __( 'The translation source is invalid.', 'free-library' ), array( 'status' => 400 ) );
		}
		try {
			if ( ! self::metadata_column_present() ) {
				return new WP_Error( 'bibliography_schema_pending', __( 'The bibliography storage is not ready yet.', 'free-library' ), array( 'status' => 500 ) );
			}

			$rows = self::translation_source_relation_rows( $item_id );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			foreach ( $rows as $row ) {
				if ( 'translation_of' === $row['relation_type'] && $source_id === $row['child_item_id'] ) {
					return true;
				}
			}

			$relations_table = Free_Library_Database::instance()->get_table_name( self::RELATION_TABLE_FAMILY );
			if ( ! is_string( $relations_table ) || '' === $relations_table ) {
				return self::translation_source_save_error();
			}
			$order             = count( $rows );
			$relation_metadata = wp_json_encode(
				array(
					'source_version_id' => 0,
					'source_citation'   => '',
					'source_scope'      => 'unknown',
					'scope_note'        => '',
					'toc_citation'      => '',
				)
			);
			if ( ! is_string( $relation_metadata ) ) {
				return self::translation_source_save_error();
			}

			$wpdb->last_error = '';
			try {
				$inserted = $wpdb->insert(
					$relations_table,
					array(
						'parent_item_id'    => $item_id,
						'child_item_id'     => $source_id,
						'relation_type'     => 'translation_of',
						'relation_metadata' => $relation_metadata,
						'menu_order'        => $order,
					),
					array( '%d', '%d', '%s', '%s', '%d' )
				);
			} catch ( Throwable $error ) {
				return self::translation_source_save_error();
			}
			if ( 1 !== $inserted || ! empty( $wpdb->last_error ) ) {
				return self::translation_source_save_error();
			}

			$after_rows = self::translation_source_relation_rows( $item_id );
			if ( is_wp_error( $after_rows ) || count( $after_rows ) !== count( $rows ) + 1 ) {
				return self::translation_source_save_error();
			}

			$before_by_id = array();
			foreach ( $rows as $row ) {
				if ( isset( $before_by_id[ $row['id'] ] ) ) {
					return self::translation_source_save_error();
				}
				$before_by_id[ $row['id'] ] = $row;
			}
			$after_by_id = array();
			foreach ( $after_rows as $row ) {
				if ( isset( $after_by_id[ $row['id'] ] ) ) {
					return self::translation_source_save_error();
				}
				$after_by_id[ $row['id'] ] = $row;
			}
			foreach ( $before_by_id as $row_id => $row ) {
				if ( ! isset( $after_by_id[ $row_id ] ) || $row !== $after_by_id[ $row_id ] ) {
					return self::translation_source_save_error();
				}
				unset( $after_by_id[ $row_id ] );
			}
			if ( 1 !== count( $after_by_id ) ) {
				return self::translation_source_save_error();
			}
			$new_row = reset( $after_by_id );
			if ( $new_row['id'] <= 0
				|| $item_id !== $new_row['parent_item_id']
				|| $source_id !== $new_row['child_item_id']
				|| 'translation_of' !== $new_row['relation_type']
				|| $order !== $new_row['menu_order']
				|| $relation_metadata !== $new_row['relation_metadata']
			) {
				return self::translation_source_save_error();
			}
			return true;
		} catch ( Throwable $error ) {
			return self::translation_source_save_error();
		}
	}

	/**
	 * Read exact locked relation rows; the default retains translation-source admission.
	 *
	 * @param int  $item_id Owned item ID.
	 * @param bool $typed_only Whether only typed relations are admitted.
	 * @return array<int,array{id:int,parent_item_id:int,child_item_id:int,relation_type:string,relation_metadata:string|null,menu_order:int|null}>|WP_Error
	 */
	private static function translation_source_relation_rows( $item_id, $typed_only = true ) {
		global $wpdb;
		$relations_table = Free_Library_Database::instance()->get_table_name( self::RELATION_TABLE_FAMILY );
		if ( ! is_string( $relations_table ) || '' === $relations_table ) {
			return self::translation_source_read_error();
		}

		try {
			$wpdb->last_error = '';
			$query            = $typed_only ? $wpdb->prepare(
				'SELECT id, parent_item_id, child_item_id, relation_type, relation_metadata, menu_order FROM %i WHERE parent_item_id = %d AND relation_type IN (%s, %s, %s, %s, %s) ORDER BY menu_order ASC, id ASC FOR UPDATE',
				$relations_table,
				$item_id,
				'translation_of',
				'edition_of',
				'revision_of',
				'excerpt_of',
				'adaptation_of'
			) : $wpdb->prepare(
				'SELECT id, parent_item_id, child_item_id, relation_type, relation_metadata, menu_order FROM %i WHERE parent_item_id = %d ORDER BY id ASC FOR UPDATE',
				$relations_table,
				$item_id
			);
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Both finite queries are prepared above; locked exact persistence reads cannot use cached rows.
			$rows = $wpdb->get_results( $query, ARRAY_A );
		} catch ( Throwable $error ) {
			return self::translation_source_read_error();
		}
		if ( false === $rows || ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
			return self::translation_source_read_error();
		}

		$validated = array();
		$seen      = array();
		foreach ( $rows as $row ) {
			if ( ! self::translation_source_relation_row( $row, $item_id, $typed_only ) ) {
				return self::translation_source_read_error();
			}
			$row_id = self::translation_source_integer( $row['id'], false );
			if ( ! $typed_only && isset( $seen[ $row_id ] ) ) {
				return self::translation_source_read_error();
			}
			$seen[ $row_id ] = true;
			$validated[]     = array(
				'id'                => $row_id,
				'parent_item_id'    => self::translation_source_integer( $row['parent_item_id'], false ),
				'child_item_id'     => self::translation_source_integer( $row['child_item_id'], false ),
				'relation_type'     => $row['relation_type'],
				'relation_metadata' => $row['relation_metadata'],
				'menu_order'        => null === $row['menu_order'] ? null : self::translation_source_integer( $row['menu_order'], true ),
			);
		}
		return $validated;
	}

	/**
	 * Validate one exact six-column physical relation row.
	 *
	 * @param mixed $row Row returned from the exact six-column SELECT.
	 * @param int   $item_id Expected parent item ID.
	 * @param bool  $typed_only Whether only typed relations are admitted.
	 * @return bool
	 */
	private static function translation_source_relation_row( $row, $item_id, $typed_only = true ) {
		if ( ! is_array( $row ) || 6 !== count( $row ) ) {
			return false;
		}
		foreach ( array( 'id', 'parent_item_id', 'child_item_id', 'relation_type', 'relation_metadata', 'menu_order' ) as $key ) {
			if ( ! array_key_exists( $key, $row ) ) {
				return false;
			}
		}
		$id     = self::translation_source_integer( $row['id'], false );
		$parent = self::translation_source_integer( $row['parent_item_id'], false );
		$child  = self::translation_source_integer( $row['child_item_id'], false );
		$order  = null === $row['menu_order'] ? null : self::translation_source_integer( $row['menu_order'], true );
		return null !== $id
			&& $id > 0
			&& $item_id === $parent
			&& null !== $child
			&& ( $typed_only ? in_array( $row['relation_type'], self::relation_types(), true ) : is_string( $row['relation_type'] ) )
			&& ( null === $row['relation_metadata'] || is_string( $row['relation_metadata'] ) )
			&& ( null === $row['menu_order'] || null !== $order );
	}

	/**
	 * Parse a SQL integer without accepting floats, booleans, or overflow.
	 *
	 * @param mixed $value Database value.
	 * @param bool  $allow_negative Whether signed negative values are valid.
	 * @return int|null
	 */
	private static function translation_source_integer( $value, $allow_negative ) {
		if ( is_int( $value ) ) {
			return ! $allow_negative && $value < 0 ? null : $value;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( $allow_negative ? '/^-?[0-9]+$/D' : '/^[0-9]+$/D', $value ) ) {
			return null;
		}

		$negative = isset( $value[0] ) && '-' === $value[0];
		if ( $negative && ! $allow_negative ) {
			return null;
		}
		$digits = ltrim( $negative ? substr( $value, 1 ) : $value, '0' );
		if ( '' === $digits ) {
			return 0;
		}
		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $digits ) > strlen( $maximum ) || ( strlen( $digits ) === strlen( $maximum ) && strcmp( $digits, $maximum ) > 0 ) ) {
			return null;
		}
		$integer = (int) $digits;
		return $negative ? -$integer : $integer;
	}

	/**
	 * Build the established relation-read error.
	 *
	 * @return WP_Error
	 */
	private static function translation_source_read_error() {
		return new WP_Error( 'bibliography_relations_unavailable', __( 'The bibliographic relations could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Build the established relation-save error.
	 *
	 * @return WP_Error
	 */
	private static function translation_source_save_error() {
		return new WP_Error( 'bibliography_relations_failed', __( 'The bibliographic relations could not be saved.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Admit a nonnegative native identity without narrowing a malformed value.
	 *
	 * @param mixed $value Native identity cell.
	 * @return int|null Representable nonnegative identity or null.
	 */
	private static function native_nonnegative_id( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : null;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/\A(?:0|[1-9][0-9]*)\z/', $value ) ) {
			return null;
		}
		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
			return null;
		}
		return (int) $value;
	}

	/**
	 * Normalize raw relation records for bibliography storage.
	 *
	 * @param mixed $relations Raw relation collection checked for supported entries.
	 * @return list<BibliographyRelation>|WP_Error Normalized relations.
	 */
	public static function normalize_relations( $relations ) {
		if ( ! is_array( $relations ) ) {
			return new WP_Error( 'bibliography_relations_invalid', __( 'Relations must be an array.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( count( $relations ) > self::MAX_RELATIONS ) {
			return new WP_Error( 'bibliography_relations_too_many', __( 'Too many bibliographic relations.', 'free-library' ), array( 'status' => 400 ) );
		}
		$normalized = array();
		$seen       = array();
		foreach ( array_values( $relations ) as $index => $relation ) {
			if ( ! is_array( $relation ) ) {
				return new WP_Error( 'bibliography_relation_invalid', __( 'Each relation must be an object.', 'free-library' ), array( 'status' => 400 ) );
			}
			$type = isset( $relation['relation_type'] ) ? (string) $relation['relation_type'] : '';
			if ( ! in_array( $type, self::relation_types(), true ) ) {
				return new WP_Error( 'bibliography_relation_type_invalid', __( 'The relation type is invalid.', 'free-library' ), array( 'status' => 400 ) );
			}
			$source_id = array_key_exists( 'source_item_id', $relation ) && null !== $relation['source_item_id']
				? self::native_nonnegative_id( $relation['source_item_id'] )
				: 0;
			if ( null === $source_id ) {
				return new WP_Error( 'bibliography_source_invalid', __( 'The source item ID is invalid.', 'free-library' ), array( 'status' => 400 ) );
			}
			$source_version_id = array_key_exists( 'source_version_id', $relation ) && null !== $relation['source_version_id']
				? self::native_nonnegative_id( $relation['source_version_id'] )
				: 0;
			if ( null === $source_version_id ) {
				return new WP_Error( 'bibliography_source_version_invalid', __( 'The pinned source version is invalid.', 'free-library' ), array( 'status' => 400 ) );
			}
			$citation = self::bounded_text( isset( $relation['source_citation'] ) ? $relation['source_citation'] : '', self::MAX_CITATION_LENGTH );
			if ( null === $citation ) {
				return new WP_Error( 'bibliography_citation_too_long', __( 'The source citation is too long.', 'free-library' ), array( 'status' => 400 ) );
			}
			if ( 0 === $source_id && '' === $citation ) {
				return new WP_Error( 'bibliography_citation_required', __( 'An unknown source requires a citation.', 'free-library' ), array( 'status' => 400 ) );
			}
			$scope = isset( $relation['source_scope'] ) ? (string) $relation['source_scope'] : 'unknown';
			if ( ! in_array( $scope, self::source_scopes(), true ) ) {
				return new WP_Error( 'bibliography_scope_invalid', __( 'The source scope is invalid.', 'free-library' ), array( 'status' => 400 ) );
			}
			$note = self::bounded_text( isset( $relation['scope_note'] ) ? $relation['scope_note'] : '', self::MAX_SCOPE_NOTE_LENGTH );
			if ( null === $note ) {
				return new WP_Error( 'bibliography_note_too_long', __( 'The scope note is too long.', 'free-library' ), array( 'status' => 400 ) );
			}
			$toc = self::bounded_text( isset( $relation['toc_citation'] ) ? $relation['toc_citation'] : '', self::MAX_CITATION_LENGTH );
			if ( null === $toc ) {
				return new WP_Error( 'bibliography_toc_too_long', __( 'The table-of-contents citation is too long.', 'free-library' ), array( 'status' => 400 ) );
			}
			$fingerprint = $type . '|' . $source_id . '|' . $source_version_id . '|' . $citation;
			if ( isset( $seen[ $fingerprint ] ) ) {
				return new WP_Error( 'bibliography_relation_duplicate', __( 'Duplicate bibliographic relations are not allowed.', 'free-library' ), array( 'status' => 400 ) );
			}
			$seen[ $fingerprint ] = true;
			$normalized[]         = array(
				'relation_type'     => $type,
				'source_item_id'    => $source_id,
				'source_version_id' => $source_version_id,
				'source_citation'   => $citation,
				'source_scope'      => $scope,
				'scope_note'        => $note,
				'toc_citation'      => $toc,
			);
			unset( $index );
		}
		return $normalized;
	}

	/**
	 * Normalize raw provenance fields for bibliography storage.
	 *
	 * @param mixed $provenance Raw provenance value checked for supported fields and bounds.
	 * @return BibliographyProvenance|WP_Error
	 */
	public static function normalize_provenance( $provenance ) {
		if ( ! is_array( $provenance ) ) {
			return new WP_Error( 'bibliography_provenance_invalid', __( 'Provenance must be an object.', 'free-library' ), array( 'status' => 400 ) );
		}
		$prepared = self::bounded_text( isset( $provenance['prepared_by'] ) ? $provenance['prepared_by'] : '', self::MAX_PROVENANCE_FIELD_LENGTH );
		$supplied = self::bounded_text( isset( $provenance['supplied_by'] ) ? $provenance['supplied_by'] : '', self::MAX_PROVENANCE_FIELD_LENGTH );
		$review   = self::bounded_text( isset( $provenance['review_scope'] ) ? $provenance['review_scope'] : '', self::MAX_REVIEW_SCOPE_LENGTH );
		if ( null === $prepared || null === $supplied || null === $review ) {
			return new WP_Error( 'bibliography_provenance_too_long', __( 'A provenance field is too long.', 'free-library' ), array( 'status' => 400 ) );
		}
		$auth_raw = isset( $provenance['authorisation'] ) && is_array( $provenance['authorisation'] ) ? $provenance['authorisation'] : array();
		$basis    = self::bounded_text( isset( $auth_raw['basis'] ) ? $auth_raw['basis'] : '', self::MAX_PROVENANCE_FIELD_LENGTH );
		$issuer   = self::bounded_text( isset( $auth_raw['issuer'] ) ? $auth_raw['issuer'] : '', self::MAX_PROVENANCE_FIELD_LENGTH );
		$evidence = self::bounded_text( isset( $auth_raw['evidence'] ) ? $auth_raw['evidence'] : '', self::MAX_PROVENANCE_FIELD_LENGTH );
		if ( null === $basis || null === $issuer || null === $evidence ) {
			return new WP_Error( 'bibliography_provenance_too_long', __( 'A provenance field is too long.', 'free-library' ), array( 'status' => 400 ) );
		}
		return array(
			'prepared_by'   => $prepared,
			'supplied_by'   => $supplied,
			'authorisation' => array(
				'basis'    => $basis,
				'issuer'   => $issuer,
				'evidence' => $evidence,
			),
			'review_scope'  => $review,
		);
	}

	/**
	 * Normalize a bounded list of bibliography language codes.
	 *
	 * @param mixed $codes Raw language code list.
	 * @return list<string>|WP_Error Normalized codes, unknown dropped ([] means explicit unknown).
	 */
	public static function normalize_language_codes( $codes ) {
		if ( ! is_array( $codes ) ) {
			return new WP_Error( 'bibliography_languages_invalid', __( 'Language codes must be an array.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( count( $codes ) > self::MAX_LANGUAGE_CODES ) {
			return new WP_Error( 'bibliography_languages_too_many', __( 'Too many language codes.', 'free-library' ), array( 'status' => 400 ) );
		}
		$normalized = array();
		foreach ( array_values( $codes ) as $code ) {
			if ( ! is_scalar( $code ) ) {
				return new WP_Error( 'bibliography_languages_invalid', __( 'Each language code must be a string.', 'free-library' ), array( 'status' => 400 ) );
			}
			$clean = function_exists( 'free_library_normalize_language_code' )
				? free_library_normalize_language_code( (string) $code, 'und' )
				: strtolower( trim( (string) $code ) );
			if ( '' === $clean || 'und' === $clean ) {
				continue;
			}
			if ( ! isset( $normalized[ $clean ] ) ) {
				$normalized[ $clean ] = $clean;
			}
		}
		return array_values( $normalized );
	}

	/**
	 * Published items that are translations of one another, for discovery.
	 *
	 * A translation's save writes only its own row, so a source that never
	 * joined a translation group is linked by its directed translation_of
	 * edges alone. Relatives are therefore the item's group members, its
	 * translation sources, the items translated from it, and the other
	 * translations of its sources. Read only; callers keep their own
	 * metadata-view decision for every returned identifier.
	 *
	 * @param int    $item_id           Item whose relatives are read.
	 * @param string $group_id          The item's stored translation group, or ''.
	 * @param bool   $include_relations Whether to add items linked by translation_of edges. Pass
	 *                                  false for list reads (one query per grouped item, as
	 *                                  before) and wherever the caller may not see the item's
	 *                                  bibliography, so the edges are not disclosed as relatives.
	 * @return list<int>|WP_Error Group members first, then related items, at most MAX_RELATIONS.
	 */
	public static function translation_relative_ids( int $item_id, string $group_id, bool $include_relations = true ) {
		global $wpdb;
		if ( $item_id < 1 ) {
			return array();
		}
		$db              = Free_Library_Database::instance();
		$items_table     = $db->get_table_name( 'items' );
		$relations_table = $db->get_table_name( self::RELATION_TABLE_FAMILY );
		$batches         = array();
		if ( '' !== $group_id ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database; values remain prepared.
			$batches[] = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM {$items_table} WHERE translation_group_id = %s AND id != %d AND status = 'publish' LIMIT 50", $group_id, $item_id ) );
			if ( ! empty( $wpdb->last_error ) ) {
				return self::translation_relatives_error();
			}
		}
		if ( $include_relations ) {
			// Sources, items translated from this one, and co-translations of its sources. The
			// union is a derived table joined to the items, so it is read once, not per item.
			$batches[] = $wpdb->get_col(
				$wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifiers are fixed by Free_Library_Database; values remain prepared.
					"SELECT i.id FROM ( SELECT r.child_item_id AS rid FROM {$relations_table} r WHERE r.parent_item_id = %d AND r.relation_type = 'translation_of' UNION SELECT r.parent_item_id FROM {$relations_table} r WHERE r.child_item_id = %d AND r.relation_type = 'translation_of' UNION SELECT o.parent_item_id FROM {$relations_table} s INNER JOIN {$relations_table} o ON o.child_item_id = s.child_item_id AND o.relation_type = 'translation_of' WHERE s.parent_item_id = %d AND s.relation_type = 'translation_of' ) x INNER JOIN {$items_table} i ON i.id = x.rid WHERE i.status = 'publish' AND i.id != %d ORDER BY i.id ASC LIMIT 50",
					$item_id,
					$item_id,
					$item_id,
					$item_id
				)
			);
			if ( ! empty( $wpdb->last_error ) ) {
				return self::translation_relatives_error();
			}
		}
		$relatives = array();
		foreach ( $batches as $batch ) {
			if ( ! is_array( $batch ) ) {
				return self::translation_relatives_error();
			}
			foreach ( $batch as $id ) {
				$canonical = is_int( $id ) ? $id : ( is_string( $id ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $id ) && (string) (int) $id === $id ? (int) $id : 0 );
				if ( $canonical < 1 ) {
					return self::translation_relatives_error();
				}
				if ( $canonical !== $item_id && ! in_array( $canonical, $relatives, true ) && count( $relatives ) < self::MAX_RELATIONS ) {
					$relatives[] = $canonical;
				}
			}
		}
		return $relatives;
	}

	/**
	 * The finite failure for an unreadable relative census.
	 *
	 * @return WP_Error
	 */
	private static function translation_relatives_error(): WP_Error {
		return new WP_Error( 'bibliography_relations_unavailable', __( 'The bibliographic relations could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Read the ordered typed relation rows for one item.
	 *
	 * @param int $item_id Owning item identifier whose typed relations are read.
	 * @return array<array-key,mixed>|WP_Error Raw typed rows, oldest first; row values remain unvalidated.
	 */
	private static function typed_relation_rows( $item_id ) {
		global $wpdb;
		$db              = Free_Library_Database::instance();
		$relations_table = $db->get_table_name( self::RELATION_TABLE_FAMILY );

		$types          = self::relation_types();
		$placeholders   = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$params         = array_merge( array( $item_id ), $types );
		$probe_required = null === self::$metadata_column_cache;
		$has_metadata   = self::metadata_column_present();
		if ( $probe_required && ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'bibliography_relations_unavailable', __( 'The bibliographic relations could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}

		if ( $has_metadata ) {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database; values remain prepared.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, parent_item_id, child_item_id, relation_type, relation_metadata, menu_order FROM {$relations_table} WHERE parent_item_id = %d AND relation_type IN ({$placeholders}) ORDER BY menu_order ASC, id ASC", $params ), ARRAY_A );
		} else {
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database; values remain prepared.
			$rows = $wpdb->get_results( $wpdb->prepare( "SELECT id, parent_item_id, child_item_id, relation_type, menu_order FROM {$relations_table} WHERE parent_item_id = %d AND relation_type IN ({$placeholders}) ORDER BY menu_order ASC, id ASC", $params ), ARRAY_A );
		}
		if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
			return new WP_Error( 'bibliography_relations_unavailable', __( 'The bibliographic relations could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		}
		return $rows;
	}

	/**
	 * Format one stored edge for public reads. Unknown/external sources
	 * carry only the curator's own citation. Library sources are gated: an
	 * unreadable source drops the edge, and the version pin is only shown
	 * with source content access. In view context an unpublished source
	 * also drops the edge unless the caller may edit that source.
	 * Returns null for dropped edges.
	 *
	 * @param mixed             $row          Raw stored relation row formatted for the bibliography read result.
	 * @param bool              $edit_context Whether this is an edit-context read for an editor of the target item.
	 * @param array<int,object> $sources      Preloaded source item rows keyed by item ID.
	 * @return BibliographyRelation|null|WP_Error
	 */
	private static function format_relation_for_reader( $row, $edit_context, array $sources ) {
		$row  = is_array( $row ) ? $row : (array) $row;
		$meta = array();
		if ( isset( $row['relation_metadata'] ) && is_string( $row['relation_metadata'] ) && '' !== $row['relation_metadata'] ) {
			$decoded = json_decode( $row['relation_metadata'], true );
			if ( is_array( $decoded ) ) {
				$meta = $decoded;
			}
		}
		$scope = isset( $meta['source_scope'] ) ? (string) $meta['source_scope'] : 'unknown';
		if ( ! in_array( $scope, self::source_scopes(), true ) ) {
			$scope = 'unknown';
		}
		$source_id = (int) $row['child_item_id'];
		$pin       = isset( $meta['source_version_id'] ) ? max( 0, (int) $meta['source_version_id'] ) : 0;

		if ( $source_id > 0 && class_exists( 'Free_Library_Policy_Service' ) ) {
			$source = $sources[ $source_id ] ?? null;
			if ( ! $source ) {
				return null;
			}
			$metadata = Free_Library_Policy_Service::decide_item_metadata_view( $source );
			if ( self::metadata_read_is_unavailable( $metadata ) ) {
				return new WP_Error( 'bibliography_source_unavailable', __( 'A source item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
			}
			if ( ! self::decision_allows( $metadata ) ) {
				return null;
			}
			if ( ! $edit_context && 'publish' !== (string) ( $source->status ?? '' ) && ! Free_Library_Policy_Service::allows_publication_state( $source, (int) get_current_user_id() ) ) {
				return null;
			}
			$content = Free_Library_Policy_Service::decide_item_content_read( $source );
			if ( ! self::decision_allows( $content ) ) {
				$pin = 0;
			}
		}

		return array(
			'relation_type'     => (string) $row['relation_type'],
			'source_item_id'    => $source_id,
			'source_version_id' => $pin,
			'source_citation'   => isset( $meta['source_citation'] ) ? (string) $meta['source_citation'] : '',
			'source_scope'      => $scope,
			'scope_note'        => isset( $meta['scope_note'] ) ? (string) $meta['scope_note'] : '',
			'toc_citation'      => isset( $meta['toc_citation'] ) ? (string) $meta['toc_citation'] : '',
		);
	}

	/**
	 * Delete exactly the locked typed-edge cohort.
	 *
	 * @param int $item_id Owned item identity.
	 * @param int $expected_count Exact locked typed-edge count.
	 * @return true|WP_Error
	 */
	private static function delete_typed_edges( $item_id, $expected_count ) {
		global $wpdb;
		$db              = Free_Library_Database::instance();
		$relations_table = $db->get_table_name( self::RELATION_TABLE_FAMILY );

		$types            = self::relation_types();
		$placeholders     = implode( ',', array_fill( 0, count( $types ), '%s' ) );
		$params           = array_merge( array( $item_id ), $types );
		$wpdb->last_error = '';
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Table identifier is fixed by Free_Library_Database; values remain prepared.
		$result = $wpdb->query( $wpdb->prepare( "DELETE FROM {$relations_table} WHERE parent_item_id = %d AND relation_type IN ({$placeholders})", $params ) );
		if ( ! is_int( $result ) || $expected_count !== $result || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'bibliography_relations_failed', __( 'The bibliographic relations could not be saved.', 'free-library' ), array( 'status' => 500 ) );
		}
		return true;
	}

	/**
	 * Insert one typed relation and return its exact expected physical row.
	 *
	 * @param int                 $item_id Owned item identity.
	 * @param array<string,mixed> $relation Normalized fields; an omitted version pin defaults to zero.
	 * @param int                 $order Exact replacement order.
	 * @return array{id:int,parent_item_id:int,child_item_id:int,relation_type:string,relation_metadata:string,menu_order:int}|WP_Error Exact expected six-column inserted row.
	 */
	private static function insert_edge( $item_id, $relation, $order ) {
		global $wpdb;
		$db              = Free_Library_Database::instance();
		$relations_table = $db->get_table_name( self::RELATION_TABLE_FAMILY );

		$data    = array(
			'parent_item_id' => (int) $item_id,
			'child_item_id'  => (int) $relation['source_item_id'],
			'relation_type'  => (string) $relation['relation_type'],
			'menu_order'     => (int) $order,
		);
		$formats = array( '%d', '%d', '%s', '%d' );
		if ( self::metadata_column_present() ) {
			$data['relation_metadata'] = wp_json_encode(
				array(
					'source_version_id' => isset( $relation['source_version_id'] ) ? (int) $relation['source_version_id'] : 0,
					'source_citation'   => (string) $relation['source_citation'],
					'source_scope'      => (string) $relation['source_scope'],
					'scope_note'        => (string) $relation['scope_note'],
					'toc_citation'      => (string) $relation['toc_citation'],
				)
			);
			$formats[]                 = '%s';
		}
		if ( ! isset( $data['relation_metadata'] ) || ! is_string( $data['relation_metadata'] ) ) {
			return self::translation_source_save_error();
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Exact uncached required insert in the owned transaction.
		$inserted  = $wpdb->insert( $relations_table, $data, $formats );
		$insert_id = self::translation_source_integer( $wpdb->insert_id ?? null, false );
		if ( 1 !== $inserted || ! empty( $wpdb->last_error ) || null === $insert_id || $insert_id < 1 ) {
			return new WP_Error( 'bibliography_relations_failed', __( 'The bibliographic relations could not be saved.', 'free-library' ), array( 'status' => 500 ) );
		}
		return array(
			'id'                => $insert_id,
			'parent_item_id'    => $data['parent_item_id'],
			'child_item_id'     => $data['child_item_id'],
			'relation_type'     => $data['relation_type'],
			'relation_metadata' => $data['relation_metadata'],
			'menu_order'        => $data['menu_order'],
		);
	}

	/**
	 * Check whether a source would close a same-type directed cycle.
	 *
	 * Only a completed bounded walk proves absence. A failed, malformed,
	 * possibly truncated or budget-exhausted read cannot admit a save.
	 * This read-only preflight does not serialize concurrent graph edits.
	 *
	 * @param int    $own_id Owned item identity.
	 * @param string $relation_type Validated directed relation type.
	 * @param int    $source_id Selected source item identity.
	 * @return bool|WP_Error True for a known cycle, false for a complete acyclic walk, or an unavailable proof error.
	 */
	private static function same_type_cycle_exists( $own_id, $relation_type, $source_id ) {
		global $wpdb;
		$own_id    = (int) $own_id;
		$source_id = (int) $source_id;
		if ( $own_id <= 0 || $source_id <= 0 ) {
			return false;
		}
		if ( $source_id === $own_id ) {
			return true;
		}

		$db              = Free_Library_Database::instance();
		$relations_table = $db->get_table_name( self::RELATION_TABLE_FAMILY );
		if ( ! is_string( $relations_table ) || '' === $relations_table ) {
			return self::translation_source_read_error();
		}

		$visited  = array( $source_id => true );
		$frontier = array( $source_id );
		$depth    = 0;
		while ( ! empty( $frontier ) && $depth < 25 ) {
			if ( count( $visited ) >= 500 ) {
				return self::translation_source_read_error();
			}
			$placeholders = implode( ',', array_fill( 0, count( $frontier ), '%d' ) );
			$params       = array_merge( $frontier, array( $relation_type ) );
			try {
				$wpdb->last_error = '';
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database; values remain prepared.
				$children = $wpdb->get_col( $wpdb->prepare( "SELECT child_item_id FROM {$relations_table} WHERE parent_item_id IN ({$placeholders}) AND relation_type = %s LIMIT 500", $params ) );
			} catch ( Throwable $error ) {
				return self::translation_source_read_error();
			}
			if ( ! empty( $wpdb->last_error ) || ! is_array( $children ) ) {
				return self::translation_source_read_error();
			}
			$frontier = array();
			foreach ( $children as $child ) {
				$child = self::translation_source_integer( $child, false );
				if ( null === $child ) {
					return self::translation_source_read_error();
				}
				if ( $child === $own_id ) {
					return true;
				}
				if ( 0 === $child || isset( $visited[ $child ] ) ) {
					continue;
				}
				if ( count( $visited ) >= 500 ) {
					return self::translation_source_read_error();
				}
				$visited[ $child ] = true;
				$frontier[]        = $child;
			}
			if ( count( $children ) >= 500 ) {
				return self::translation_source_read_error();
			}
			++$depth;
		}
		return empty( $frontier ) ? false : self::translation_source_read_error();
	}

	/** Cached result of the relation_metadata schema probe.
	 *
	 * @var bool|null
	 */
	private static $metadata_column_cache = null;

	/**
	 * Probe for the additive relation_metadata column. Read-only; lets reads
	 * degrade conservatively on installs whose explicit migration has not
	 * run yet. Writes always gate on this probe and fail closed instead of
	 * persisting lossy edges.
	 *
	 * @return bool
	 */
	private static function metadata_column_present() {
		global $wpdb;
		if ( null !== self::$metadata_column_cache ) {
			return self::$metadata_column_cache;
		}
		$db              = Free_Library_Database::instance();
		$relations_table = $db->get_table_name( self::RELATION_TABLE_FAMILY );
        // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Table identifier is fixed by Free_Library_Database.
		$found = $wpdb->get_var( "SHOW COLUMNS FROM {$relations_table} LIKE 'relation_metadata'" );
		if ( ! empty( $wpdb->last_error ) ) {
			return false;
		}
		self::$metadata_column_cache = ! empty( $found );
		return self::$metadata_column_cache;
	}

	/**
	 * Clear the cached relation_metadata schema probe result.
	 *
	 * @return void
	 */
	public static function reset_metadata_column_cache() {
		self::$metadata_column_cache = null;
	}

	/**
	 * Check source metadata visibility through the existing policy service.
	 *
	 * @param object|array<array-key,mixed> $source Raw source item row.
	 * @return bool
	 */
	private static function source_metadata_readable( $source ) {
		if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
			return false;
		}
		$decision = Free_Library_Policy_Service::decide_item_metadata_view( $source );
		return self::decision_allows( $decision );
	}

	/**
	 * Admit a raw policy decision without trusting a declaration-only shape.
	 *
	 * @param mixed $decision Raw policy result whose existing truthy allow is checked.
	 * @return bool
	 */
	private static function decision_allows( $decision ): bool {
		return is_array( $decision ) && ! empty( $decision['allowed'] );
	}

	/**
	 * Recognize the canonical metadata-read failure without widening other decisions.
	 *
	 * @param mixed $decision Raw metadata-policy envelope.
	 * @return bool Whether the canonical metadata read is unavailable.
	 */
	private static function metadata_read_is_unavailable( $decision ): bool {
		return is_array( $decision )
			&& is_array( $decision['reason'] ?? null )
			&& 'legacy_item_metadata_unavailable' === ( $decision['reason']['code'] ?? null );
	}

	/**
	 * Check a statement of rights as a client gives it. It is taken whole: a
	 * field left out is empty. `recorded` is the server's and is refused.
	 *
	 * @param mixed $rights Raw statement.
	 * @return array{basis:string,from:string,date:string,note:string}|WP_Error
	 */
	public static function normalize_rights( mixed $rights ): array|WP_Error {
		$invalid = new WP_Error( 'bibliography_rights_invalid', __( 'The statement of rights is not valid.', 'free-library' ), array( 'status' => 400 ) );
		$limits  = array(
			'basis' => 20,
			'from'  => self::MAX_RIGHTS_FROM_LENGTH,
			'date'  => self::MAX_RIGHTS_DATE_LENGTH,
			'note'  => self::MAX_RIGHTS_NOTE_LENGTH,
		);
		if ( ! is_array( $rights ) || array_diff_key( $rights, $limits ) ) {
			return $invalid;
		}
		$text = array();
		foreach ( $limits as $field => $max ) {
			$value = array_key_exists( $field, $rights ) ? $rights[ $field ] : '';
			$value = is_string( $value ) ? self::bounded_text( $value, $max ) : null;
			if ( null === $value ) {
				return $invalid;
			}
			$text[ $field ] = $value;
		}
		$basis = $text['basis'];
		if ( '' === $basis ) {
			return '' === implode( '', $text ) ? $text : $invalid;
		}
		// Permission is somebody's, so it names them; nothing else does.
		if ( ! in_array( $basis, self::RIGHTS_BASES, true ) || ( 'permission' === $basis ) !== ( '' !== $text['from'] ) ) {
			return $invalid;
		}
		return $text;
	}

	/**
	 * The stored statement of rights. One that is damaged, or that the server
	 * did not record, is none: it never reads as a permission.
	 *
	 * @param mixed $raw Raw extra_data value.
	 * @return array{basis:string,from:string,date:string,note:string,recorded:array{at:string,by:int,through:string}}|null
	 */
	public static function rights_from_extra( mixed $raw ): ?array {
		$decoded = is_string( $raw ) && '' !== $raw ? json_decode( $raw, true ) : null;
		$stored  = is_array( $decoded ) ? ( $decoded[ self::RIGHTS_KEY ] ?? null ) : null;
		if ( ! is_array( $stored ) ) {
			return null;
		}
		$recorded = $stored['recorded'] ?? null;
		unset( $stored['recorded'] );
		$rights = self::normalize_rights( $stored );
		if ( is_wp_error( $rights ) || '' === $rights['basis'] || ! is_array( $recorded )
			|| ! is_string( $recorded['at'] ?? null ) || '' === $recorded['at']
			|| ! is_int( $recorded['by'] ?? null ) || $recorded['by'] < 1
			|| ! in_array( $recorded['through'] ?? null, array( 'person', 'agent' ), true ) ) {
			return null;
		}
		return $rights + array(
			'recorded' => array(
				'at'      => $recorded['at'],
				'by'      => $recorded['by'],
				'through' => (string) $recorded['through'],
			),
		);
	}

	/**
	 * Whether readers may be offered this file as far as rights go: one that a
	 * program made needs the item's statement, any other file does not (ADR-0209).
	 *
	 * @param object|array<string,mixed> $version Version row with `id` and `source_version_id`.
	 * @param mixed                      $raw     Raw extra_data of the item that offers it.
	 * @return bool|null Null when the records could not be read.
	 */
	public static function rights_cover( object|array $version, mixed $raw ): ?bool {
		$records = Free_Library_Derived_Editions::of_files( array( $version ) );
		return null === $records ? null : ( ! $records || null !== self::rights_from_extra( $raw ) );
	}

	/**
	 * The item's extra_data with this statement, recorded now. A statement
	 * without a basis takes the stored one away. The caller holds the item and
	 * decides whether it may be taken away.
	 *
	 * @param string|null                                         $raw     Stored extra_data JSON.
	 * @param array{basis:string,from:string,date:string,note:string} $rights  Statement.
	 * @param int                                                 $user_id Who states it.
	 * @return string|WP_Error New extra_data JSON.
	 */
	public static function extra_with_rights( ?string $raw, array $rights, int $user_id ): string|WP_Error {
		$rights = self::normalize_rights( $rights );
		if ( is_wp_error( $rights ) ) {
			return $rights;
		}
		$decoded = null === $raw || '' === $raw ? array() : json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return new WP_Error( 'bibliography_extra_conflict', __( 'The stored item metadata could not be merged.', 'free-library' ), array( 'status' => 409 ) );
		}
		unset( $decoded[ self::RIGHTS_KEY ] );
		if ( '' !== $rights['basis'] ) {
			$decoded[ self::RIGHTS_KEY ] = $rights + array(
				'recorded' => array(
					'at'      => gmdate( 'Y-m-d\TH:i:s\Z' ),
					'by'      => $user_id,
					'through' => Free_Library_Derived_Editions::through(),
				),
			);
		}
		$encoded = wp_json_encode( $decoded );
		if ( ! is_string( $encoded ) ) {
			return new WP_Error( 'bibliography_extra_failed', __( 'The item metadata could not be saved.', 'free-library' ), array( 'status' => 500 ) );
		}
		return $encoded;
	}

	/**
	 * Refuse to take the statement away while readers are offered an edition
	 * made by machine, directly or as a copy.
	 *
	 * @param int $item_id Item.
	 * @return true|WP_Error
	 */
	private static function assert_rights_not_needed( int $item_id ): true|WP_Error {
		global $wpdb;
		$unavailable      = new WP_Error( 'bibliography_item_unavailable', __( 'The item could not be loaded.', 'free-library' ), array( 'status' => 500 ) );
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read under the item lock, just before the write it decides.
		$versions = $wpdb->get_results( $wpdb->prepare( "SELECT id, source_version_id, source_metadata FROM %i WHERE item_id = %d AND readiness_status = 'ready'", Free_Library_Database::instance()->get_table_name( 'item_versions' ), $item_id ), ARRAY_A );
		if ( ! is_array( $versions ) || ! empty( $wpdb->last_error ) ) {
			return $unavailable;
		}
		$ids = array();
		foreach ( $versions as $version ) {
			if ( ! Free_Library_Version_Withdrawal::is_withdrawn( $version ) ) {
				array_push( $ids, (int) $version['id'], (int) ( $version['source_version_id'] ?? 0 ) );
			}
		}
		$editions = Free_Library_Derived_Editions::of_versions( $ids );
		if ( null === $editions ) {
			return $unavailable;
		}
		if ( $editions ) {
			return new WP_Error( 'bibliography_rights_needed', __( 'This item offers an edition made by machine, so its statement of rights cannot be taken back. Withdraw the edition or move it to the trash first.', 'free-library' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Safe public provenance projection from raw extra_data JSON.
	 *
	 * @param mixed $raw Raw extra_data value inspected for provenance JSON.
	 * @return BibliographyProvenance
	 */
	public static function provenance_from_extra( $raw ) {
		$fallback = array(
			'prepared_by'   => '',
			'supplied_by'   => '',
			'authorisation' => array(
				'basis'    => '',
				'issuer'   => '',
				'evidence' => '',
			),
			'review_scope'  => '',
		);
		if ( ! is_string( $raw ) || '' === $raw ) {
			return $fallback;
		}
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) || ! isset( $decoded[ self::PROVENANCE_KEY ] ) || ! is_array( $decoded[ self::PROVENANCE_KEY ] ) ) {
			return $fallback;
		}
		$stored = $decoded[ self::PROVENANCE_KEY ];
		$auth   = isset( $stored['authorisation'] ) && is_array( $stored['authorisation'] ) ? $stored['authorisation'] : array();
		return array(
			'prepared_by'   => isset( $stored['prepared_by'] ) ? (string) $stored['prepared_by'] : '',
			'supplied_by'   => isset( $stored['supplied_by'] ) ? (string) $stored['supplied_by'] : '',
			'authorisation' => array(
				'basis'    => isset( $auth['basis'] ) ? (string) $auth['basis'] : '',
				'issuer'   => isset( $auth['issuer'] ) ? (string) $auth['issuer'] : '',
				'evidence' => isset( $auth['evidence'] ) ? (string) $auth['evidence'] : '',
			),
			'review_scope'  => isset( $stored['review_scope'] ) ? (string) $stored['review_scope'] : '',
		);
	}

	/**
	 * Read the bounded actual-content language list from stored JSON.
	 *
	 * An absent key permits the legacy label fallback. A present malformed or
	 * over-limit value is explicit unknown. Preserve admitted strings exactly.
	 *
	 * @param mixed $raw Raw stored extra_data JSON.
	 * @return list<string>|null Declared codes, or null when the key is absent.
	 */
	public static function language_codes_from_extra( $raw ) {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}
		$decoded = json_decode( $raw );
		if ( ! $decoded instanceof stdClass || ! property_exists( $decoded, self::LANGUAGE_CODES_KEY ) ) {
			return null;
		}
		$stored = $decoded->{self::LANGUAGE_CODES_KEY};
		if ( ! is_array( $stored ) || count( $stored ) > self::MAX_LANGUAGE_CODES ) {
			return array();
		}
		$codes = array();
		foreach ( $stored as $code ) {
			if ( ! is_string( $code ) || '' === $code ) {
				continue;
			}
			if ( ! in_array( $code, $codes, true ) ) {
				$codes[] = $code;
			}
		}
		return $codes;
	}

	/**
	 * Merge stored protected bibliography keys into a main-form extra_data
	 * payload so a stale editor blob can never clear them. Stored values win
	 * for the protected keys; every other key follows the incoming payload.
	 * The main item form never manages bibliography; PATCH bibliography is
	 * the only writer of these keys. A statement of rights is never taken from
	 * the payload, also when none is stored, so nobody can write its record.
	 *
	 * @param string|null $previous_raw Stored extra_data JSON.
	 * @param string|null $prepared_json Incoming extra_data JSON (null/empty = none).
	 * @return string|WP_Error Merged JSON.
	 */
	public static function preserve_protected_extra( $previous_raw, $prepared_json ) {
		$protected = array();
		if ( is_string( $previous_raw ) && '' !== $previous_raw ) {
			$parsed = json_decode( $previous_raw, true );
			if ( ! is_array( $parsed ) ) {
				return new WP_Error( 'bibliography_extra_conflict', __( 'The stored item metadata could not be merged.', 'free-library' ), array( 'status' => 409 ) );
			}
			foreach ( array( self::PROVENANCE_KEY, self::LANGUAGE_CODES_KEY, self::RIGHTS_KEY ) as $key ) {
				if ( array_key_exists( $key, $parsed ) ) {
					$protected[ $key ] = $parsed[ $key ];
				}
			}
		}
		if ( empty( $protected ) ) {
			$submitted = is_string( $prepared_json ) ? json_decode( $prepared_json, true ) : null;
			if ( ! is_array( $submitted ) || ! array_key_exists( self::RIGHTS_KEY, $submitted ) ) {
				return null === $prepared_json ? '' : (string) $prepared_json;
			}
		}
		$incoming = array();
		if ( is_string( $prepared_json ) && '' !== $prepared_json ) {
			$decoded = json_decode( $prepared_json, true );
			if ( ! is_array( $decoded ) ) {
				return new WP_Error( 'bibliography_extra_conflict', __( 'The item metadata could not be merged.', 'free-library' ), array( 'status' => 409 ) );
			}
			$incoming = $decoded;
		}
		unset( $incoming[ self::RIGHTS_KEY ] );
		foreach ( $protected as $key => $value ) {
			$incoming[ $key ] = $value;
		}
		$encoded = wp_json_encode( $incoming );
		if ( ! is_string( $encoded ) ) {
			return new WP_Error( 'bibliography_extra_failed', __( 'The item metadata could not be saved.', 'free-library' ), array( 'status' => 500 ) );
		}
		return $encoded;
	}

	/**
	 * Merge prepared bibliography fields into the item extra_data JSON.
	 *
	 * @param string|null                 $raw Existing extra_data JSON.
	 * @param BibliographyProvenance|null $provenance Normalized provenance or null to preserve.
	 * @param list<string>|null           $languages Normalized language codes or null to preserve.
	 * @return string|WP_Error
	 */
	private static function merge_bibliography_extra( $raw, $provenance, $languages ) {
		$decoded = array();
		if ( is_string( $raw ) && '' !== $raw ) {
			$parsed = json_decode( $raw, true );
			if ( ! is_array( $parsed ) ) {
				return new WP_Error( 'bibliography_provenance_conflict', __( 'The stored item metadata could not be merged.', 'free-library' ), array( 'status' => 409 ) );
			}
			$decoded = $parsed;
		}
		if ( null !== $provenance ) {
			$decoded[ self::PROVENANCE_KEY ] = $provenance;
		}
		if ( null !== $languages ) {
			$decoded[ self::LANGUAGE_CODES_KEY ] = $languages;
		}
		$encoded = wp_json_encode( $decoded );
		if ( ! is_string( $encoded ) ) {
			return new WP_Error( 'bibliography_provenance_failed', __( 'The provenance could not be saved.', 'free-library' ), array( 'status' => 500 ) );
		}
		return $encoded;
	}

	/**
	 * Normalize one raw field value to trimmed text within a length bound.
	 *
	 * @param mixed $value Raw field value normalized as bounded text.
	 * @param int   $max Maximum accepted character count.
	 * @return string|null Null when over the bound.
	 */
	private static function bounded_text( $value, $max ) {
		if ( ! is_scalar( $value ) && null !== $value ) {
			return '';
		}
		$text = trim( (string) ( null === $value ? '' : $value ) );
		if ( function_exists( 'mb_strlen' ) ? mb_strlen( $text ) > $max : strlen( $text ) > $max ) {
			return null;
		}
		return $text;
	}
}
