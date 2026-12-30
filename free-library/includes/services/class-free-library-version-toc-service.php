<?php
/**
 * Version TOC persistence and projection services.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-derived-editions.php';

/**
 * Version-owned table-of-contents persistence and redacted projections.
 *
 * This service deliberately has no runtime constructor side effects. EPUB
 * extraction, REST, reader, and MCP callers all use the same canonical tree,
 * source identity, and optimistic-concurrency rules.
 *
 * @phpstan-type CanonicalTocRole 'author'|'editor'|'translator'|'compiler'|'contributor'|'corporate_author'
 * @phpstan-type CanonicalTocContributor array{name:string,role:CanonicalTocRole,author_id?:positive-int,display_name?:string}
 * @phpstan-type CanonicalTocPdfTarget array{type:'pdf',page:positive-int,page_label?:string}
 * @phpstan-type CanonicalTocEpubTarget array{type:'epub',href:string}
 * @phpstan-type CanonicalTocTarget CanonicalTocPdfTarget|CanonicalTocEpubTarget
 * @phpstan-type CanonicalTocEntry array{id:string,label:string,contributors:list<CanonicalTocContributor>,target:CanonicalTocTarget|null,children:list<array<string,mixed>>,kind?:'part'}
 * @phpstan-type CanonicalTocEntries list<CanonicalTocEntry>
 */
final class Free_Library_Version_TOC_Service {

	const MAX_NODES         = 512;
	const MAX_DEPTH         = 8;
	const MAX_JSON_BYTES    = 1048576;
	const MAX_WARNING_COUNT = 64;
	const MAX_WARNING_TEXT  = 500;

	/**
	 * Read the version TOC table readiness state.
	 *
	 * @return array{table:bool,columns:bool,primary_key:bool,ready:bool,probe_failed:bool}
	 */
	public function schema_status() {
		$reader = class_exists( 'Free_Library_Database' ) ? array( Free_Library_Database::instance(), 'version_toc_schema_status' ) : null;
		if ( ! is_callable( $reader ) ) {
			return array(
				'table'        => false,
				'columns'      => false,
				'primary_key'  => false,
				'ready'        => false,
				'probe_failed' => true,
			);
		}
		if ( ! function_exists( 'free_library_request_memo_bucket' ) ) {
			return $reader();
		}
		global $wpdb;
		// The shared request memo is cleared by
		// free_library_schema_readiness_memo_reset() after a migration.
		$memo = &free_library_request_memo_bucket( 'schema_columns' );
		if (
			is_object( $wpdb )
			&& isset( $memo['version_toc_driver'], $memo['version_toc_prefix'], $memo['version_toc_status'] )
			&& $memo['version_toc_driver'] === $wpdb
			&& $memo['version_toc_prefix'] === ( $wpdb->prefix ?? null )
			&& is_array( $memo['version_toc_status'] )
		) {
			return $memo['version_toc_status'];
		}
		$status = $reader();
		// A failed probe is never cached: the next read retries it.
		if ( empty( $status['probe_failed'] ) && is_object( $wpdb ) ) {
			$memo['version_toc_driver'] = $wpdb;
			$memo['version_toc_prefix'] = $wpdb->prefix ?? null;
			$memo['version_toc_status'] = $status;
		}
		return $status;
	}

	/**
	 * Return the current version TOC readiness state.
	 *
	 * @return array{table:bool,columns:bool,primary_key:bool,ready:bool,probe_failed:bool}
	 */
	public function readiness() {
		return $this->schema_status();
	}

	/**
	 * Return the version TOC table name when it is available.
	 *
	 * @return string|null
	 */
	public function table_name() {
		if ( class_exists( 'Free_Library_Database' ) ) {
			return Free_Library_Database::instance()->get_table_name( 'version_tocs' );
		}
		global $wpdb;
		return ( $wpdb->prefix ?? 'wp_' ) . 'free_library_version_tocs';
	}

	/**
	 * Name the derived navigation cache option of one exact version source.
	 *
	 * The navigation service writes this option and version deletion removes it,
	 * so both use this one name.
	 *
	 * @param mixed $version Raw version data with any subset of the identity fields.
	 * @return string
	 */
	public function navigation_cache_key( $version ) {
		return 'free_library_navigation_' . $this->source_fingerprint( $version );
	}

	/**
	 * Hash the exact immutable version identity. item_id is intentionally not
	 * included so a staged row keeps its TOC when attached to an item.
	 *
	 * @param mixed $version Raw version data with any subset of the identity fields.
	 * @return string
	 */
	public function source_fingerprint( $version ) {
		$value    = static function ( mixed $source, string $key ): mixed {
			if ( is_array( $source ) ) {
				return $source[ $key ] ?? null;
			}
			return is_object( $source ) ? ( $source->{$key} ?? null ) : null;
		};
		$identity = array(
			'version_id'        => (int) $value( $version, 'id' ),
			'source_type'       => (string) $value( $version, 'source_type' ),
			'source_value'      => (string) $value( $version, 'source_value' ),
			'source_hash'       => (string) $value( $version, 'source_hash' ),
			'is_encrypted'      => (int) $value( $version, 'is_encrypted' ),
			'file_type'         => (string) $value( $version, 'file_type' ),
			'original_filename' => (string) $value( $version, 'original_filename' ),
		);
		return hash( 'sha256', $this->encode( $identity ) );
	}

	/**
	 * Persist current canonical navigation for an exact private course byte copy.
	 * The caller owns the transaction and rolls back on any failure.
	 *
	 * @param int $source_version_id Locked personal source.
	 * @param int $copy_version_id Newly inserted non-owning course stage.
	 * @return true|WP_Error
	 */
	public function snapshot_course_resource_copy( int $source_version_id, int $copy_version_id ) {
		global $wpdb;
		$connection = $wpdb;
		$failure    = $this->error( 'toc_copy_unavailable', 'The document navigation snapshot is unavailable.', 503 );
		try {
			if ( $source_version_id < 1 || $copy_version_id < 1 || $source_version_id === $copy_version_id
				|| true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return $failure;
			}
			$status = $this->schema_status();
			if ( empty( $status['ready'] ) || ! empty( $status['probe_failed'] ) ) {
				return $failure;
			}
			$source = $this->get_version( $source_version_id, true );
			if ( is_wp_error( $source ) ) {
				return $failure;
			}
			$copy = $this->get_version( $copy_version_id, true );
			if ( is_wp_error( $copy ) || 'ready' !== ( $source->readiness_status ?? null ) ) {
				return $failure;
			}
			$metadata = json_decode( (string) ( $copy->source_metadata ?? '' ), true );
			$course   = $metadata['lms_resource_copy_claim']['course_id'] ?? null;
			if ( ! is_int( $course ) ) {
				return $failure;
			}
			$claim = Free_Library_Course_Resource_Copy_Service::working_claim( $copy, $course );
			if ( null === $claim
				|| $claim['source_version_id'] !== $source_version_id || $claim['source_item_id'] !== (int) $source->item_id
				|| ! hash_equals( $claim['source_fingerprint'], $this->source_fingerprint( $source ) ) ) {
				return $failure;
			}
			foreach ( array( 'source_type', 'source_value', 'source_hash', 'is_encrypted', 'file_type', 'original_filename', 'language_code', 'timeline_group' ) as $key ) {
				if ( ! property_exists( $source, $key ) || ! property_exists( $copy, $key ) || $source->$key !== $copy->$key ) {
					return $failure;
				}
			}
			$source_row = $this->get_row( $source_version_id, true );
			if ( is_wp_error( $source_row ) ) {
				return $failure;
			}
			$existing = $this->get_row( $copy_version_id, true );
			if ( is_wp_error( $existing ) || null !== $existing ) {
				return $failure;
			}
			if ( is_object( $source_row ) && '' !== (string) ( $source_row->published_json ?? '' )
				&& hash_equals( $this->source_fingerprint( $source ), (string) ( $source_row->published_source_fingerprint ?? '' ) )
				&& ( ! in_array( $source_row->published_source_kind ?? null, array( 'manual', 'pdf_agent', 'pdf_outline', 'epub3_nav', 'epub2_ncx' ), true )
					|| null === $this->verify_stored_entries( (string) $source_row->published_json, (string) ( $source_row->published_content_hash ?? '' ) ) ) ) {
				return $failure;
			}
			$navigation = ( new Free_Library_Version_Navigation_Service() )->read( $source_version_id );
			if ( is_wp_error( $navigation ) || $wpdb !== $connection || ! empty( $wpdb->last_error )
				|| $navigation['version_id'] !== $source_version_id
				|| ! hash_equals( $this->source_fingerprint( $source ), $navigation['source_fingerprint'] ) ) {
				return $failure;
			}
			$availability = $navigation['availability'];
			if ( 'needs_preparation' === $availability ) {
				return true;
			}
			if ( ! in_array( $availability, array( 'ready', 'empty' ), true ) ) {
				return $failure;
			}
			$kind = $navigation['source_kind'];
			if ( 'empty' === $availability && '' === $kind ) {
				return true;
			}
			if ( ! in_array( $kind, array( 'manual', 'pdf_agent', 'pdf_outline', 'epub3_nav', 'epub2_ncx' ), true ) ) {
				return $failure;
			}
			$canonical = $this->canonicalize_entries( $navigation['entries'] );
			if ( is_wp_error( $canonical ) || $canonical !== $navigation['entries']
				|| is_wp_error( $this->validate_target_formats( $canonical, $this->version_format( $copy ) ) ) ) {
				return $failure;
			}
			$json        = $this->encode( $canonical );
			$fingerprint = $this->source_fingerprint( $copy );
			$now         = $this->now();
			$data        = array(
				'version_id'                   => $copy_version_id,
				'content_revision'             => 1,
				'published_json'               => $json,
				'published_source_kind'        => $kind,
				'published_source_fingerprint' => $fingerprint,
				'published_content_hash'       => hash( 'sha256', $json ),
				'published_by'                 => (int) get_current_user_id(),
				'published_at'                 => $now,
				'date_created'                 => $now,
				'date_modified'                => $now,
			);
			if ( 1 !== $this->wpdb_insert( $this->table_name(), $data ) || ! empty( $wpdb->last_error ) ) {
				return $failure;
			}
			$fresh = $this->get_row( $copy_version_id, true );
			if ( is_wp_error( $fresh ) || ! is_object( $fresh ) ) {
				return $failure;
			}
			foreach ( $data as $key => $value ) {
				if ( ! property_exists( $fresh, $key ) || (string) $fresh->$key !== (string) $value ) {
					return $failure;
				}
			}
			$synced = $this->sync_author_relations( $copy_version_id, 'published', $canonical );
			return is_wp_error( $synced ) || ! empty( $wpdb->last_error )
				|| true !== Free_Library_Transaction_State::is_active( $wpdb ) ? $failure : true;
		} catch ( Throwable $error ) {
			return $failure;
		}
	}

	/**
	 * Load the raw version row for callers using this service boundary.
	 *
	 * @param mixed $version_id Caller-supplied version identifier.
	 * @return stdClass|WP_Error Native version row or its finite lookup error.
	 * @phpstan-impure
	 */
	public function get_version_record( $version_id ) {
		return $this->get_version( $version_id );
	}

	/**
	 * Load the raw item row for callers using this service boundary.
	 *
	 * @param mixed $item_id Caller-supplied item identifier.
	 * @return stdClass|null|WP_Error Native item row, clean absence or lookup error.
	 * @phpstan-impure
	 */
	public function get_item_record( $item_id ) {
		return $this->get_item( $item_id );
	}

	/**
	 * Validate and return the canonical tree. IDs absent from an entry are
	 * deterministic for the hierarchy path and canonical label/target.
	 *
	 * @param mixed $entries Untrusted entry tree to canonicalize.
	 * @return CanonicalTocEntries|WP_Error
	 */
	public function canonicalize_entries( $entries ) {
		if ( ! is_array( $entries ) || ! array_is_list( $entries ) ) {
			return $this->error( 'toc_entries_invalid', 'TOC entries must be an array.', 400 );
		}
		$count      = 0;
		$has_target = false;
		$seen_ids   = array();

		$canonical = $this->canonicalize_entry_list( $entries, 1, array(), $count, $has_target, $seen_ids );
		if ( is_wp_error( $canonical ) ) {
			return $canonical;
		}
		$encoded = $this->encode( $canonical );
		if ( strlen( $encoded ) > self::MAX_JSON_BYTES ) {
			return $this->error( 'toc_json_limit', 'The TOC JSON exceeds the maximum size.', 400 );
		}
		if ( ! empty( $canonical ) && ! $has_target ) {
			return $this->error( 'toc_target_required', 'A nonempty TOC requires at least one navigable target.', 400 );
		}
		return $canonical;
	}

	/**
	 * Canonicalize one runtime-validated list with invocation-local traversal state.
	 *
	 * @param mixed              $nodes Raw nodes at this level.
	 * @param int                $depth Current traversal depth.
	 * @param array              $path Parent index path.
	 * @param int                $count Shared visited-node count.
	 * @param bool               $has_target Whether an admitted target has been found.
	 * @param array<string,true> $seen_ids Shared explicit/generated identity set.
	 * @phpstan-param list<string> $path
	 * @return CanonicalTocEntries|WP_Error Canonical direct cells or finite validation error.
	 */
	private function canonicalize_entry_list( mixed $nodes, int $depth, array $path, int &$count, bool &$has_target, array &$seen_ids ): array|WP_Error {
		if ( $depth > self::MAX_DEPTH ) {
			return $this->error( 'toc_depth_limit', 'The TOC exceeds the maximum depth.', 400 );
		}
		if ( ! is_array( $nodes ) || ! array_is_list( $nodes ) ) {
			return $this->error( 'toc_children_invalid', 'TOC children must be arrays.', 400 );
		}
		$result = array();
		foreach ( $nodes as $index => $raw ) {
			if ( ! is_array( $raw ) ) {
				return $this->error( 'toc_entry_invalid', 'Each TOC entry must be an object.', 400 );
			}
			$unknown = array_diff( array_keys( $raw ), array( 'id', 'label', 'contributors', 'target', 'children', 'kind' ) );
			if ( ! empty( $unknown ) ) {
				return $this->error( 'toc_unknown_field', 'TOC entries contain an unsupported field.', 400 );
			}
			if ( ! array_key_exists( 'label', $raw ) || ! is_string( $raw['label'] ) ) {
				return $this->error( 'toc_label_invalid', 'Each TOC entry requires a text label.', 400 );
			}
			$label = $this->normalize_text( $raw['label'], 500, false );
			if ( '' === $label ) {
				return $this->error( 'toc_label_empty', 'TOC labels cannot be empty.', 400 );
			}
			if ( $this->length( $label ) > 500 ) {
				return $this->error( 'toc_label_invalid', 'TOC labels cannot exceed 500 UTF-8 characters.', 400 );
			}

			$kind = null;
			if ( array_key_exists( 'kind', $raw ) ) {
				if ( 'part' !== $raw['kind'] ) {
					return $this->error( 'toc_kind_invalid', 'TOC entry kind must be part.', 400 );
				}
				$kind = 'part';
			}

			$contributors = $this->canonicalize_entry_contributors( $raw );
			if ( is_wp_error( $contributors ) ) {
				return $contributors;
			}
			$target = $this->canonicalize_entry_target( $raw );
			if ( is_wp_error( $target ) ) {
				return $target;
			}
			if ( null !== $target ) {
				$has_target = true;
			}

			++$count;
			if ( $count > self::MAX_NODES ) {
				return $this->error( 'toc_node_limit', 'The TOC exceeds the maximum node count.', 400 );
			}
			$id = array_key_exists( 'id', $raw ) ? $raw['id'] : '';
			if ( '' !== $id && ( ! is_string( $id ) || ! preg_match( '/^toc_[a-f0-9]{24}$/', $id ) ) ) {
				return $this->error( 'toc_id_invalid', 'TOC entry IDs must use the toc_ identifier format.', 400 );
			}
			$entry_path = array_merge( $path, array( (string) $index ) );
			if ( '' === $id ) {
				$id = 'toc_' . substr( hash( 'sha256', implode( '/', $entry_path ) . '|' . $label . '|' . $this->encode( $target ) ), 0, 24 );
			}
			if ( isset( $seen_ids[ $id ] ) ) {
				return $this->error( 'toc_duplicate_id', 'TOC entry IDs must be unique.', 400 );
			}
			$seen_ids[ $id ] = true;

			$children = array();
			if ( array_key_exists( 'children', $raw ) ) {
				if ( ! is_array( $raw['children'] ) || ! array_is_list( $raw['children'] ) ) {
					return $this->error( 'toc_children_invalid', 'TOC children must be arrays.', 400 );
				}
				if ( ! empty( $raw['children'] ) ) {
					$children = $this->canonicalize_entry_list( $raw['children'], $depth + 1, $entry_path, $count, $has_target, $seen_ids );
					if ( is_wp_error( $children ) ) {
						return $children;
					}
				}
			}
			$canonical_entry = array(
				'id'           => $id,
				'label'        => $label,
				'contributors' => $contributors,
				'target'       => $target,
				'children'     => $children,
			);
			if ( null !== $kind ) {
				$canonical_entry['kind'] = $kind;
			}
			$result[] = $canonical_entry;
		}
		return $result;
	}

	/**
	 * Canonicalize the contributor block of an already array-admitted entry.
	 *
	 * @param array<array-key,mixed> $raw Complete raw entry.
	 * @return list<CanonicalTocContributor>|WP_Error Canonical credits or validation error.
	 */
	private function canonicalize_entry_contributors( array $raw ): array|WP_Error {
		$contributors = array();
		if ( array_key_exists( 'contributors', $raw ) ) {
			if ( ! is_array( $raw['contributors'] ) || ! array_is_list( $raw['contributors'] ) || count( $raw['contributors'] ) > 20 ) {
				return $this->error( 'toc_contributors_invalid', 'TOC contributors must contain at most 20 objects.', 400 );
			}
			foreach ( $raw['contributors'] as $contributor ) {
				if ( ! is_array( $contributor ) ) {
					return $this->error( 'toc_contributor_invalid', 'Each TOC contributor must be an object.', 400 );
				}
				$allowed_keys = array( 'name', 'display_name', 'author_id', 'role' );
				if ( ! empty( array_diff( array_keys( $contributor ), $allowed_keys ) ) || ! isset( $contributor['role'] ) || ! is_string( $contributor['role'] ) ) {
					return $this->error( 'toc_contributor_invalid', 'TOC contributors require name and role.', 400 );
				}
				$role = strtolower( trim( $contributor['role'] ) );
				if ( ! in_array( $role, array( 'author', 'editor', 'translator', 'compiler', 'contributor', 'corporate_author' ), true ) ) {
					return $this->error( 'toc_contributor_invalid', 'TOC contributor name or role is invalid.', 400 );
				}
				// Display-only {name, role} credits are a current format.
				// Canonical entries may additionally carry author_id
				// and/or display_name.
				$author_id = 0;
				if ( array_key_exists( 'author_id', $contributor ) && null !== $contributor['author_id'] && '' !== $contributor['author_id'] ) {
					if ( is_int( $contributor['author_id'] ) ) {
						$author_id = (int) $contributor['author_id'];
					} elseif ( is_string( $contributor['author_id'] ) && preg_match( '/^\d+$/', trim( $contributor['author_id'] ) ) ) {
						$author_id = (int) trim( $contributor['author_id'] );
					} else {
						return $this->error( 'toc_contributor_invalid', 'TOC contributor name or role is invalid.', 400 );
					}
					if ( $author_id < 1 || $author_id > 2147483647 ) {
						return $this->error( 'toc_contributor_invalid', 'TOC contributor name or role is invalid.', 400 );
					}
				}
				$display_name = '';
				if ( array_key_exists( 'display_name', $contributor ) && null !== $contributor['display_name'] ) {
					if ( ! is_string( $contributor['display_name'] ) ) {
						return $this->error( 'toc_contributor_invalid', 'TOC contributor name or role is invalid.', 400 );
					}
					$display_name = $this->normalize_text( $contributor['display_name'], 300, false );
					if ( '' !== $display_name && $this->length( $display_name ) > 300 ) {
						return $this->error( 'toc_contributor_invalid', 'TOC contributor name or role is invalid.', 400 );
					}
				}
				$name = '';
				if ( array_key_exists( 'name', $contributor ) && null !== $contributor['name'] ) {
					if ( ! is_string( $contributor['name'] ) ) {
						return $this->error( 'toc_contributor_invalid', 'TOC contributors require name and role.', 400 );
					}
					$name = $this->normalize_text( $contributor['name'], 300, false );
					if ( '' !== $name && $this->length( $name ) > 300 ) {
						return $this->error( 'toc_contributor_invalid', 'TOC contributor name or role is invalid.', 400 );
					}
				}
				if ( '' === $name && '' === $display_name && $author_id < 1 ) {
					return $this->error( 'toc_contributor_invalid', 'TOC contributors require name and role.', 400 );
				}
				// The presentation name stays in `name` so legacy
				// readers keep working; display_name is retained when
				// it differs from name.
				$presentation          = '' !== $name ? $name : $display_name;
				$canonical_contributor = array(
					'name' => $presentation,
					'role' => $role,
				);
				if ( $author_id > 0 ) {
					$canonical_contributor['author_id'] = $author_id;
				}
				if ( '' !== $display_name && $display_name !== $presentation ) {
					$canonical_contributor['display_name'] = $display_name;
				}
				$contributors[] = $canonical_contributor;
			}
		}

		return $contributors;
	}

	/**
	 * Canonicalize the optional target of an already array-admitted entry.
	 *
	 * @param array<array-key,mixed> $raw Complete raw entry.
	 * @return CanonicalTocTarget|WP_Error|null Canonical target, absence or validation error.
	 */
	private function canonicalize_entry_target( array $raw ): array|WP_Error|null {
		$target = null;
		if ( array_key_exists( 'target', $raw ) && null !== $raw['target'] ) {
			if ( ! is_array( $raw['target'] ) || ! isset( $raw['target']['type'] ) || ! is_string( $raw['target']['type'] ) ) {
				return $this->error( 'toc_target_invalid', 'TOC targets must be null, PDF, or EPUB targets.', 400 );
			}
			$type = strtolower( trim( $raw['target']['type'] ) );
			if ( 'pdf' === $type ) {
				if ( ! empty( array_diff( array_keys( $raw['target'] ), array( 'type', 'page', 'page_label' ) ) ) || ! array_key_exists( 'page', $raw['target'] ) || ! is_int( $raw['target']['page'] ) || $raw['target']['page'] < 1 ) {
					return $this->error( 'toc_target_invalid', 'PDF TOC targets require a positive 1-based page.', 400 );
				}
				$target = array(
					'type' => 'pdf',
					'page' => (int) $raw['target']['page'],
				);
				if ( array_key_exists( 'page_label', $raw['target'] ) ) {
					if ( ! is_string( $raw['target']['page_label'] ) ) {
						return $this->error( 'toc_target_invalid', 'PDF page labels must be text.', 400 );
					}
					$page_label = $this->normalize_text( $raw['target']['page_label'], 100, false );
					if ( '' === $page_label || $this->length( $page_label ) > 100 ) {
						return $this->error( 'toc_target_invalid', 'PDF page labels cannot be empty or exceed 100 UTF-8 characters.', 400 );
					}
					$target['page_label'] = $page_label;
				}
			} elseif ( 'epub' === $type ) {
				if ( ! empty( array_diff( array_keys( $raw['target'] ), array( 'type', 'href' ) ) ) || ! isset( $raw['target']['href'] ) || ! is_string( $raw['target']['href'] ) ) {
					return $this->error( 'toc_target_invalid', 'EPUB TOC targets require a local href.', 400 );
				}
				$href = $this->normalize_epub_href( $raw['target']['href'] );
				if ( is_wp_error( $href ) ) {
					return $href;
				}
				$target = array(
					'type' => 'epub',
					'href' => $href,
				);
			} else {
				return $this->error( 'toc_target_invalid', 'TOC targets must be PDF or EPUB.', 400 );
			}
		}

		return $target;
	}

	/**
	 * Replace draft through one version-row CAS.
	 *
	 * @param mixed $version_id Target version identifier.
	 * @param mixed $expected_revision Caller-observed TOC revision.
	 * @param mixed $source_kind Requested source kind.
	 * @param mixed $entries Untrusted TOC entry tree.
	 * @param mixed $warnings Extraction warnings to persist.
	 * @param mixed $actor WordPress user identifier for the change.
	 * @return array<string,mixed>|WP_Error
	 */
	public function replace_draft( $version_id, $expected_revision, $source_kind, $entries, $warnings = array(), $actor = 0 ) {
		$source_kind = (string) $source_kind;
		if ( ! in_array( $source_kind, array( 'manual', 'pdf_agent', 'epub3_nav', 'epub2_ncx' ), true ) ) {
			return $this->error( 'toc_source_kind_invalid', 'The TOC source kind is invalid.', 400 );
		}
		$canonical = $this->canonicalize_entries( $entries );
		if ( is_wp_error( $canonical ) ) {
			return $canonical;
		}
		return $this->replace_canonical_draft( $version_id, $expected_revision, $source_kind, $canonical, $warnings, $actor, false );
	}

	/**
	 * Persist extraction without replacing reviewed or approved content.
	 *
	 * @param mixed $version_id Target version identifier.
	 * @param mixed $source_kind Requested extraction source kind.
	 * @param mixed $entries Untrusted extracted TOC entry tree.
	 * @param mixed $warnings Extraction warnings to persist.
	 * @param mixed $actor WordPress user identifier for the change.
	 * @return array<string,mixed>|WP_Error
	 */
	public function persist_extracted_draft( $version_id, $source_kind, $entries, $warnings = array(), $actor = 0 ) {
		if ( empty( $entries ) ) {
			return array(
				'status' => 'skipped',
				'reason' => 'empty',
			);
		}
		$source_kind = (string) $source_kind;
		if ( ! in_array( $source_kind, array( 'epub3_nav', 'epub2_ncx' ), true ) ) {
			return $this->error( 'toc_source_kind_invalid', 'The extracted TOC source kind is invalid.', 400 );
		}
		$canonical = $this->canonicalize_entries( $entries );
		if ( is_wp_error( $canonical ) ) {
			return $canonical;
		}
		$result = $this->replace_canonical_draft( $version_id, 0, $source_kind, $canonical, $warnings, $actor, true );
		if ( ! is_wp_error( $result ) && ! isset( $result['status'] ) ) {
			$result['status'] = 'saved';
		}
		return $result;
	}

	/**
	 * Publish the current draft into the separately retained snapshot.
	 *
	 * @param mixed $version_id Target version identifier.
	 * @param mixed $expected_revision Caller-observed TOC revision.
	 * @param mixed $actor WordPress user identifier for publication.
	 * @return array<string,mixed>|WP_Error
	 */
	public function publish( $version_id, $expected_revision, $actor = 0 ) {
		$status = $this->schema_status();
		if ( ! empty( $status['probe_failed'] ) || empty( $status['ready'] ) ) {
			return $this->error( 'toc_schema_unavailable', 'The TOC storage is unavailable.', 503 );
		}
		$version = $this->get_version( $version_id );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( (int) ( $version->item_id ?? 0 ) <= 0 || 'ready' !== strtolower( (string) ( $version->readiness_status ?? 'ready' ) ) ) {
			return $this->error( 'toc_publish_requires_attached_ready_version', 'Only an attached ready version can publish a TOC.', 409 );
		}
		$result = $this->run_transaction(
			function () use ( $version_id, $expected_revision, $actor ): array|WP_Error {
				return $this->publish_locked( $version_id, $expected_revision, $actor );
			},
			'toc_publish_failed',
			'The TOC could not be published.'
		);
		// The list is published whether or not the index follows: a daily run mends it.
		if ( ! is_wp_error( $result ) && class_exists( 'Free_Library_Contents_Index' ) ) {
			( new Free_Library_Contents_Index() )->refresh( Free_Library_Contents_Index::BATCH, (int) $version_id );
		}
		return $result;
	}

	/**
	 * Delete the row after provider/preview cleanup and before tombstone removal.
	 *
	 * @param mixed $version_id Version identifier whose TOC row is deleted.
	 * @return true|WP_Error
	 */
	public function delete( $version_id ) {
		$status = $this->schema_status();
		if ( ! empty( $status['probe_failed'] ) ) {
			return $this->error( 'toc_schema_unavailable', 'The TOC storage could not be checked.', 503 );
		}
		if ( empty( $status['table'] ) ) {
			return true;
		}
		if ( empty( $status['ready'] ) ) {
			return $this->error( 'toc_schema_unavailable', 'The TOC storage is unavailable.', 503 );
		}
		global $wpdb;
		$author_status = $this->toc_authors_schema_status();
		if ( ! empty( $author_status['probe_failed'] ) ) {
			return $this->error( 'toc_schema_unavailable', 'The TOC storage could not be checked.', 503 );
		}
		if ( ! empty( $author_status['ready'] ) ) {
			$relations_deleted = $wpdb->delete( $this->toc_authors_table_name(), array( 'version_id' => (int) $version_id ), array( '%d' ) );
			if ( false === $relations_deleted ) {
				return $this->error( 'toc_delete_failed', 'The version TOC could not be deleted.', 503 );
			}
		}
		$deleted = $wpdb->delete( $this->table_name(), array( 'version_id' => (int) $version_id ), array( '%d' ) );
		if ( false === $deleted ) {
			return $this->error( 'toc_delete_failed', 'The version TOC could not be deleted.', 503 );
		}
		// Last, because nobody can say anything about the entries of a list that is
		// gone. A deletion that stopped here is finished when it is repeated.
		if ( class_exists( 'Free_Library_Contributions' ) ) {
			$forgotten = ( new Free_Library_Contributions() )->forget_version( (int) $version_id );
			if ( is_wp_error( $forgotten ) ) {
				return $forgotten;
			}
		}
		// The derived navigation cache is keyed by this version's fingerprint.
		// Remove it with the version-owned state so a deletion leaves no option.
		$version = $this->get_version_record( (int) $version_id );
		if ( ! is_wp_error( $version ) && function_exists( 'delete_option' ) ) {
			delete_option( $this->navigation_cache_key( $version ) );
		}
		return true;
	}

	/**
	 * What giving the contents lists other people's numbers would change. Reads
	 * only, so that a trial and the merge itself work from the same answer.
	 *
	 * A list is read when the index names one of the replaced people for it, and
	 * both its states are verified byte for byte before anything is said about it.
	 *
	 * @param array<int,int> $replacements Person to replace => person to put there.
	 * @param bool           $for_update   Lock each list row, inside the caller's transaction.
	 * @return list<array{version_id:int,revision:int,columns:array<string,string>,draft:list<array<string,mixed>>,published:list<array<string,mixed>>,occurrences:list<array{entry_id:string,label:string,printed:string,draft:bool}>}>|WP_Error
	 */
	public function plan_author_replacement( array $replacements, bool $for_update = false ): array|WP_Error {
		global $wpdb;
		if ( array() === $replacements ) {
			return array();
		}
		foreach ( array( $this->schema_status(), $this->toc_authors_schema_status() ) as $status ) {
			if ( ! empty( $status['probe_failed'] ) || empty( $status['ready'] ) ) {
				return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
			}
		}
		$ids               = array_keys( $replacements );
		$wpdb->last_error  = '';
		$rows              = $wpdb->get_results(
			// phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- One placeholder for each person.
			$wpdb->prepare(
				'SELECT DISTINCT version_id FROM %i WHERE author_id IN (' . implode( ',', array_fill( 0, count( $ids ), '%d' ) ) . ') ORDER BY version_id ASC',
				$this->toc_authors_table_name(),
				...$ids
			)
		);
		$replacement_error = $this->replacement_database_error();
		if ( null !== $replacement_error || ! is_array( $rows ) ) {
			return $replacement_error ?? $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
		}

		$names = array();
		if ( $rows ) {
			$replaced = $this->load_authors_by_ids( $ids );
			if ( is_wp_error( $replaced ) ) {
				return $this->replacement_database_error() ?? $replaced;
			}
			$names = array_map( fn( $person ): string => trim( $this->normalize_text( $person['name'], 300 ) ), $replaced );
		}

		$plan   = array();
		$people = array();
		foreach ( $rows as $listed ) {
			$version_id = (int) $listed->version_id;
			$row        = $this->get_row( $version_id, $for_update );
			if ( is_wp_error( $row ) ) {
				return $this->replacement_database_error() ?? $row;
			}
			// An index row without its list is left for the reference guard to refuse.
			if ( null === $row ) {
				continue;
			}
			$list = array(
				'version_id'  => $version_id,
				'revision'    => (int) $row->content_revision,
				'columns'     => array(),
				'draft'       => array(),
				'published'   => array(),
				'occurrences' => array(),
			);
			$seen = array();
			foreach ( array( 'published', 'draft' ) as $state ) {
				$json = (string) ( $row->{$state . '_json'} ?? '' );
				$hash = (string) ( $row->{$state . '_content_hash'} ?? '' );
				if ( '' === $json && '' === $hash ) {
					continue;
				}
				$entries = '' === $json ? null : $this->verified_entries( $json, $hash );
				if ( null === $entries ) {
					return $this->unreadable_list( $version_id );
				}
				$changed        = false;
				$entries        = $this->replace_entry_authors( $entries, $replacements, $names, $state, $list['occurrences'], $seen, $changed );
				$list[ $state ] = $entries;
				if ( $changed ) {
					$encoded = $this->encode( $entries );
					$hash    = hash( 'sha256', $encoded );
					// What is written has to be readable again, by the same rule.
					if ( strlen( $encoded ) > self::MAX_JSON_BYTES || null === $this->verified_entries( $encoded, $hash ) ) {
						return $this->unreadable_list( $version_id );
					}
					$list['columns'][ $state . '_json' ]         = $encoded;
					$list['columns'][ $state . '_content_hash' ] = $hash;
				}
				foreach ( $this->collect_canonical_author_links( $entries ) as $link ) {
					$people[ $link['author_id'] ][ $version_id ] = true;
				}
			}
			$plan[] = $list;
		}
		if ( array() === $people ) {
			return $plan;
		}
		// A list that names somebody who is gone could not be indexed again.
		$existing = $this->load_authors_by_ids( array_keys( $people ) );
		if ( is_wp_error( $existing ) ) {
			return $this->replacement_database_error() ?? $existing;
		}
		foreach ( $people as $author_id => $versions ) {
			if ( ! isset( $existing[ $author_id ] ) ) {
				return $this->unreadable_list( (int) array_key_first( $versions ) );
			}
		}
		return $plan;
	}

	/**
	 * Put one person's number where another's stands, in every list that the
	 * index names, inside the caller's transaction and after it locked both
	 * person rows. Printed names, fingerprints, stamps and dates stay; only the
	 * number, the hashes and the revision change, so an open editor is told.
	 *
	 * This cannot go through replace_draft() and publish(): they open their own
	 * transaction, publish a draft's other edits and make a stale draft current.
	 *
	 * @param array<int,int> $replacements Person to replace => person to put there.
	 * @return list<int>|WP_Error Versions whose lists were looked after.
	 */
	public function replace_authors( array $replacements ): array|WP_Error {
		global $wpdb;
		if ( ! is_object( $wpdb ) || true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
			return $this->error( 'toc_transaction_failed', 'The TOC transaction could not start.', 503 );
		}
		$plan = $this->plan_author_replacement( $replacements, true );
		if ( is_wp_error( $plan ) ) {
			return $plan;
		}
		$versions = array();
		foreach ( $plan as $list ) {
			$version_id = $list['version_id'];
			if ( $list['columns'] ) {
				$updated = $this->wpdb_update(
					$this->table_name(),
					array( 'content_revision' => $list['revision'] + 1 ) + $list['columns'],
					array(
						'version_id'       => $version_id,
						'content_revision' => $list['revision'],
					)
				);
				$failed  = $this->replacement_database_error();
				if ( null !== $failed || 1 !== $updated ) {
					return $failed ?? $this->error( 'toc_save_failed', 'The TOC draft could not be saved.', 503 );
				}
			}
			$written = $this->rewrite_author_relations( $version_id, $list );
			if ( is_wp_error( $written ) ) {
				return $written;
			}
			$versions[] = $version_id;
		}
		return $versions;
	}

	/**
	 * Replace the numbers in one canonical tree and note where they stood.
	 *
	 * @param list<array<string,mixed>>                                          $entries      Verified tree.
	 * @param array<int,int>                                                     $replacements Old => new.
	 * @param array<int,string>                                                  $names        Names of the people replaced.
	 * @param string                                                             $state        draft or published.
	 * @param list<array{entry_id:string,label:string,printed:string,draft:bool}> $occurrences Found so far; the published list is read first.
	 * @param array<string,bool>                                                 $seen         Keys of what was found.
	 * @param bool                                                               $changed      Set when a number was replaced.
	 * @return list<array<string,mixed>>
	 */
	private function replace_entry_authors( array $entries, array $replacements, array $names, string $state, array &$occurrences, array &$seen, bool &$changed ): array {
		foreach ( $entries as &$entry ) {
			foreach ( $entry['contributors'] as $position => &$contributor ) {
				$author_id = (int) ( $contributor['author_id'] ?? 0 );
				if ( ! isset( $replacements[ $author_id ] ) ) {
					continue;
				}
				$contributor['author_id'] = $replacements[ $author_id ];
				$changed                  = true;
				// As readers see it in the list; the index keeps the display name.
				$printed = (string) $contributor['name'];
				if ( '' === $printed ) {
					// Nothing was printed, so the name of the record stood there. It stays.
					$printed             = $names[ $author_id ] ?? '';
					$contributor['name'] = $printed;
				}
				$key                      = $entry['id'] . "\n" . $position . "\n" . $printed;
				if ( ! isset( $seen[ $key ] ) ) {
					$seen[ $key ]  = true;
					$occurrences[] = array(
						'entry_id' => (string) $entry['id'],
						'label'    => (string) $entry['label'],
						'printed'  => $printed,
						'draft'    => 'draft' === $state,
					);
				}
			}
			unset( $contributor );
			$entry['children'] = $this->replace_entry_authors( $entry['children'], $replacements, $names, $state, $occurrences, $seen, $changed );
		}
		unset( $entry );
		return $entries;
	}

	/**
	 * Write both states of one list's index again, in two statements however
	 * long the list is. A merge may pass over many lists in one transaction.
	 *
	 * @param int                                                                          $version_id Version.
	 * @param array{draft:list<array<string,mixed>>,published:list<array<string,mixed>>} $list       Both trees.
	 * @return true|WP_Error
	 */
	private function rewrite_author_relations( int $version_id, array $list ): true|WP_Error {
		global $wpdb;
		$table            = $this->toc_authors_table_name();
		$wpdb->last_error = '';
		$deleted          = $wpdb->delete( $table, array( 'version_id' => $version_id ), array( '%d' ) );
		$failed           = $this->replacement_database_error();
		if ( null !== $failed || false === $deleted ) {
			return $failed ?? $this->error( 'toc_author_sync_failed', 'The TOC author relations could not be synchronised.', 503 );
		}
		$now    = $this->now();
		$values = array();
		foreach ( array( 'draft', 'published' ) as $state ) {
			$seen = array();
			foreach ( $this->collect_canonical_author_links( $list[ $state ] ) as $link ) {
				// One person twice in one entry has one row, under the name printed first.
				$key = $link['author_id'] . '|' . $link['toc_entry_id'] . '|' . $link['role'];
				if ( isset( $seen[ $key ] ) ) {
					continue;
				}
				$seen[ $key ] = true;
				$values[]     = array( $version_id, substr( $link['toc_entry_id'], 0, 64 ), $link['author_id'], substr( $link['role'], 0, 32 ), $state, mb_substr( $link['display_name'], 0, 300, 'UTF-8' ), $now, $now );
			}
		}
		foreach ( array_chunk( $values, 500 ) as $chunk ) {
			$rows             = implode( ',', array_fill( 0, count( $chunk ), '(%d, %s, %d, %s, %s, %s, %s, %s)' ) );
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Only placeholders, one group for each row of values.
			$inserted = $wpdb->query( $wpdb->prepare( "INSERT INTO %i (version_id, toc_entry_id, author_id, author_role, entry_state, display_name, date_created, date_modified) VALUES {$rows}", $table, ...array_merge( ...$chunk ) ) );
			$failed   = $this->replacement_database_error();
			if ( null !== $failed || count( $chunk ) !== $inserted ) {
				return $failed ?? $this->error( 'toc_author_sync_failed', 'The TOC author relations could not be synchronised.', 503 );
			}
		}
		return true;
	}

	/**
	 * The answer for a database that gave up because of another transaction.
	 */
	private function replacement_database_error(): ?WP_Error {
		global $wpdb;
		$message = (string) ( $wpdb->last_error ?? '' );
		if ( Free_Library_Transaction_State::is_contention( $message ) ) {
			return $this->error( 'author_merge_busy', 'The records are being changed by somebody else. Nothing was merged; try again.', 503 );
		}
		return '' === $message ? null : $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
	}

	/**
	 * A list that stops the merge.
	 *
	 * @param int $version_id Version of the list.
	 */
	private function unreadable_list( int $version_id ): WP_Error {
		return $this->error( 'author_merge_toc_unreadable', 'A table of contents that names one of these people cannot be read. Nothing was merged.', 409, array( 'version_id' => $version_id ) );
	}

	/**
	 * Read the verified published TOC for a version.
	 *
	 * @param mixed $version_id Target version identifier.
	 * @param mixed $version Optional version data used for source identity.
	 * @return list<array<string,mixed>>|null|WP_Error
	 */
	public function read_published_entries( $version_id, $version = null ) {
		$owner = $GLOBALS['wpdb'] ?? null;
		try {
			if ( ! $this->transaction_owner_is_current( $owner, false ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			$owner->last_error = '';
			$status            = $this->schema_status();
			if ( ! empty( $status['probe_failed'] ) ) {
				return $this->error( 'toc_schema_unavailable', 'The TOC storage is unavailable.', 503 );
			}
			if ( ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			if ( empty( $status['ready'] ) ) {
				return null;
			}
			if ( null === $version ) {
				$version = $this->get_version( $version_id );
			}
			if ( is_wp_error( $version ) ) {
				return 'toc_version_not_found' === $version->get_error_code() ? null : $version;
			}
			if ( ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			if ( ! $version ) {
				return null;
			}
			$row = $this->get_row( $version_id );
			if ( is_wp_error( $row ) ) {
				return $row;
			}
			if ( ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			if ( ! $row || '' === (string) ( $row->published_json ?? '' ) || '[]' === trim( (string) $row->published_json ) || ! hash_equals( (string) ( $row->published_source_fingerprint ?? '' ), $this->source_fingerprint( $version ) ) ) {
				return null;
			}
			$entries = $this->verified_entries( (string) $row->published_json, (string) ( $row->published_content_hash ?? '' ) );
			if ( null === $entries ) {
				return null;
			}
			$resolved = $this->resolve_contributor_metadata( $entries );
			return $this->transaction_owner_is_current( $owner ) ? $resolved : $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
		} catch ( Throwable $error ) {
			return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
		}
	}

	/**
	 * Build the editor state from the version and its TOC row.
	 *
	 * @param mixed $version_id Target version identifier.
	 * @return array<string,mixed>|WP_Error
	 */
	public function editor_state( $version_id ) {
		$status = $this->schema_status();
		if ( ! empty( $status['probe_failed'] ) || empty( $status['ready'] ) ) {
			return $this->error( 'toc_schema_unavailable', 'The TOC storage is unavailable.', 503 );
		}
		$version = $this->get_version( $version_id );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		$row = $this->get_row( $version_id );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		return $this->state_from_row( $version, $row );
	}

	/**
	 * Build the public TOC state after item metadata policy allows access.
	 *
	 * @param mixed $version_id Target version identifier.
	 * @param mixed $share_token Share token supplied to the item policy.
	 * @return array<string,mixed>
	 */
	public function public_state( $version_id, $share_token = '' ) {
		$version = $this->get_version( $version_id );
		if ( is_wp_error( $version ) || (int) ( $version->item_id ?? 0 ) <= 0 ) {
			return $this->empty_public_state( $version_id );
		}
		$item = $this->get_item( (int) $version->item_id );
		if ( ! $item || is_wp_error( $item ) ) {
			return $this->empty_public_state( $version_id );
		}
		if ( ! class_exists( 'Free_Library_Policy_Service' ) ) {
			return $this->empty_public_state( $version_id );
		}
		// Ready, or an edition that waits and that this person may edit (ADR-0209).
		$state = strtolower( (string) ( $version->readiness_status ?? 'ready' ) );
		if ( 'ready' !== $state && ( Free_Library_Derived_Editions::WAITING !== $state || ! Free_Library_Policy_Service::allows_version_state( $version, $item, (int) get_current_user_id() ) ) ) {
			return $this->empty_public_state( $version_id );
		}
		if ( empty( Free_Library_Policy_Service::decide_item_metadata_view( $item, $share_token )['allowed'] ) ) {
			return $this->empty_public_state( $version_id );
		}
		$status = $this->schema_status();
		if ( ! empty( $status['probe_failed'] ) || empty( $status['ready'] ) ) {
			return $this->empty_public_state( $version_id );
		}
		$row = $this->get_row( $version_id );
		if ( is_wp_error( $row ) ) {
			return $this->empty_public_state( $version_id );
		}
		if ( ! $row || '' === (string) ( $row->published_json ?? '' ) || '[]' === trim( (string) $row->published_json ) || ! hash_equals( (string) ( $row->published_source_fingerprint ?? '' ), $this->source_fingerprint( $version ) ) ) {
			return $this->empty_public_state( $version_id, (int) ( $row->content_revision ?? 0 ) );
		}
		$entries = $this->verified_entries( (string) $row->published_json, (string) ( $row->published_content_hash ?? '' ) );
		if ( null === $entries ) {
			return $this->empty_public_state( $version_id, (int) ( $row->content_revision ?? 0 ) );
		}
		return array(
			'version_id'       => (int) $version_id,
			'state'            => 'published',
			'content_revision' => (int) $row->content_revision,
			'entries'          => $this->resolve_contributor_metadata( $entries ),
			'source_kind'      => (string) $row->published_source_kind,
			'published_at'     => (string) $row->published_at,
		);
	}

	/**
	 * Return the TOC-author relation table name.
	 *
	 * @return string
	 */
	public function toc_authors_table_name() {
		if ( class_exists( 'Free_Library_Database' ) ) {
			$name = Free_Library_Database::instance()->get_table_name( 'version_toc_authors' );
			if ( is_string( $name ) && '' !== $name ) {
				return $name;
			}
		}
		global $wpdb;
		return ( $wpdb->prefix ?? 'wp_' ) . 'free_library_version_toc_authors';
	}

	/**
	 * Read the normalized TOC-author relation table readiness state.
	 *
	 * @return array{table:bool,columns:bool,ready:bool,probe_failed:bool}
	 */
	public function toc_authors_schema_status() {
		$reader = class_exists( 'Free_Library_Database' ) ? array( Free_Library_Database::instance(), 'version_toc_authors_schema_status' ) : null;
		if ( ! is_callable( $reader ) ) {
			return array(
				'table'        => false,
				'columns'      => false,
				'ready'        => false,
				'probe_failed' => true,
			);
		}
		return $reader();
	}

	/**
	 * Collect canonical author links from a canonical tree.
	 *
	 * @param mixed $entries Canonical TOC entry tree to inspect.
	 * @return list<array{toc_entry_id:string,author_id:int,role:string,display_name:string}>
	 */
	public function collect_canonical_author_links( $entries ) {
		$links = array();
		$walk  = function ( mixed $nodes ) use ( &$walk, &$links ): void {
			foreach ( (array) $nodes as $entry ) {
				if ( ! is_array( $entry ) || ! isset( $entry['id'] ) ) {
					continue;
				}
				foreach ( (array) ( $entry['contributors'] ?? array() ) as $contributor ) {
					if ( ! is_array( $contributor ) || (int) ( $contributor['author_id'] ?? 0 ) < 1 ) {
						continue;
					}
					$links[] = array(
						'toc_entry_id' => (string) $entry['id'],
						'author_id'    => (int) $contributor['author_id'],
						'role'         => (string) ( $contributor['role'] ?? 'contributor' ),
						'display_name' => (string) ( $contributor['display_name'] ?? $contributor['name'] ?? '' ),
					);
				}
				if ( ! empty( $entry['children'] ) ) {
					$walk( $entry['children'] );
				}
			}
		};
		$walk( $entries );
		return $links;
	}

	/**
	 * Enrich read/editor credits with optional public author metadata.
	 * Display-only {name, role} credits remain a current supported format.
	 *
	 * Raw editor recovery trees also pass here; the result is not a canonical
	 * write payload. Enrichment never changes the stored printed credit.
	 *
	 * @param mixed $entries Verified navigation or raw editorial recovery tree.
	 * @return mixed Read projection, unchanged when no author IDs resolve.
	 */
	public function resolve_contributor_metadata( $entries ) {
		$ids     = $this->collect_contributor_author_ids( $entries );
		if ( empty( $ids ) ) {
			return $entries;
		}
		$authors = $this->load_authors_by_ids( $ids );
		if ( is_wp_error( $authors ) || empty( $authors ) ) {
			return $entries;
		}
		return $this->apply_contributor_metadata( $entries, $authors );
	}

	/**
	 * Collect distinct canonical author identities from a TOC entry tree.
	 *
	 * @param mixed $entries Entry tree to inspect.
	 * @return list<positive-int> Unique author IDs in first-seen order.
	 */
	private function collect_contributor_author_ids( $entries ): array {
		$ids     = array();
		$collect = function ( mixed $nodes ) use ( &$collect, &$ids ): void {
			foreach ( (array) $nodes as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				foreach ( (array) ( $entry['contributors'] ?? array() ) as $contributor ) {
					if ( is_array( $contributor ) && (int) ( $contributor['author_id'] ?? 0 ) > 0 ) {
						$ids[ (int) $contributor['author_id'] ] = true;
					}
				}
				if ( ! empty( $entry['children'] ) ) {
					$collect( $entry['children'] );
				}
			}
		};
		$collect( $entries );
		return array_map( 'intval', array_keys( $ids ) );
	}

	/**
	 * Apply already-loaded canonical author metadata to a TOC entry tree.
	 *
	 * @param mixed                        $entries Entry tree to enrich.
	 * @param array<int,array<string,mixed>> $authors Loaded authors keyed by canonical ID.
	 * @return mixed Enriched read projection.
	 */
	private function apply_contributor_metadata( $entries, array $authors ) {
		$resolve = function ( mixed $nodes ) use ( &$resolve, $authors ): array {
			$result = array();
			foreach ( (array) $nodes as $entry ) {
				if ( ! is_array( $entry ) ) {
					$result[] = $entry;
					continue;
				}
				$contributors = array();
				foreach ( (array) ( $entry['contributors'] ?? array() ) as $contributor ) {
					if ( is_array( $contributor ) && (int) ( $contributor['author_id'] ?? 0 ) > 0 && isset( $authors[ (int) $contributor['author_id'] ] ) ) {
						$author                     = $authors[ (int) $contributor['author_id'] ];
						$contributor['author_slug'] = $author['slug'];
						$contributor['author_name'] = $author['name'];
						if ( function_exists( 'free_library_get_author_permalink' ) && '' !== $contributor['author_slug'] ) {
							$contributor['author_url'] = free_library_get_author_permalink( $contributor['author_slug'] );
						}
					}
					$contributors[] = $contributor;
				}
				$entry['contributors'] = $contributors;
				if ( ! empty( $entry['children'] ) ) {
					$entry['children'] = $resolve( $entry['children'] );
				}
				$result[] = $entry;
			}
			return $result;
		};
		return $resolve( $entries );
	}

	/**
	 * Published TOC contributions for one canonical author.
	 * Each row describes an article-level contribution, never whole-issue
	 * authorship. Callers must apply the item policy boundary.
	 *
	 * @param mixed $author_id Canonical author identifier.
	 * @param mixed $limit Maximum number of relation rows to inspect.
	 * @return list<array{item_id:int,item_title:string,item_slug:string,item_url:string,version_id:int,toc_entry_id:string,entry_label:string,entry_role:string,display_name:string,page:int,page_label:string,href:string}>|WP_Error
	 */
	public function get_published_entries_for_author( $author_id, $limit = 50 ) {
		$author_id = (int) $author_id;
		$limit     = max( 1, min( 100, (int) $limit ) );
		if ( $author_id < 1 ) {
			return array();
		}
		$wpdb = $GLOBALS['wpdb'] ?? null;
		try {
			$rows = $this->read_author_contribution_rows( $wpdb, $author_id, $limit );
			if ( is_wp_error( $rows ) ) {
				return $rows;
			}
			$expected_items = array();
			foreach ( $rows as $row ) {
				$row        = (array) $row;
				$version_id = (int) ( $row['version_id'] ?? 0 );
				$item_id    = (int) ( $row['item_id'] ?? 0 );
				if ( $version_id < 1 || $item_id < 1 ) {
					continue;
				}
				if ( ! array_key_exists( $version_id, $expected_items ) ) {
					$expected_items[ $version_id ] = $item_id;
				}
			}
			$published_by_version = $this->read_published_entries_for_contributions( $expected_items );
			if ( is_wp_error( $published_by_version ) ) {
				return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
			}
			if ( ! $this->transaction_owner_is_current( $wpdb ) ) {
				return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
			}
			$results = array();
			foreach ( $rows as $row ) {
				$row        = (array) $row;
				$version_id = (int) ( $row['version_id'] ?? 0 );
				$item_id    = (int) ( $row['item_id'] ?? 0 );
				if ( $version_id < 1 || $item_id < 1 ) {
					continue;
				}
				$published_entries = $published_by_version[ $version_id ] ?? null;
				if ( ! is_array( $published_entries ) ) {
					continue;
				}
				$entry = $this->find_entry_in_entries( $published_entries, (string) ( $row['toc_entry_id'] ?? '' ) );
				if ( null === $entry ) {
					continue;
				}
				$role   = (string) ( $row['author_role'] ?? '' );
				$linked = false;
				foreach ( (array) ( $entry['contributors'] ?? array() ) as $contributor ) {
					if ( is_array( $contributor ) && (int) ( $contributor['author_id'] ?? 0 ) === $author_id && (string) ( $contributor['role'] ?? '' ) === $role ) {
						$linked = true;
						break;
					}
				}
				// The relation is only a normalized index. An old or manually
				// inconsistent relation must not invent an author membership that
				// is absent from the verified current published JSON.
				if ( ! $linked ) {
					continue;
				}
				$results[] = array(
					'item_id'      => $item_id,
					'item_title'   => isset( $row['item_title'] ) ? stripslashes( (string) $row['item_title'] ) : '',
					'item_slug'    => (string) ( $row['item_slug'] ?? '' ),
					'item_url'     => function_exists( 'free_library_get_item_permalink' ) && '' !== (string) ( $row['item_slug'] ?? '' ) ? free_library_get_item_permalink( (string) $row['item_slug'] ) : '',
					'version_id'   => $version_id,
					'toc_entry_id' => (string) ( $row['toc_entry_id'] ?? '' ),
					'entry_label'  => (string) ( $entry['label'] ?? '' ),
					'entry_role'   => (string) ( $row['author_role'] ?? '' ),
					'display_name' => isset( $row['display_name'] ) ? stripslashes( (string) $row['display_name'] ) : '',
					'page'         => isset( $entry['target']['page'] ) ? (int) $entry['target']['page'] : 0,
					'page_label'   => (string) ( $entry['target']['page_label'] ?? '' ),
					'href'         => (string) ( $entry['target']['href'] ?? '' ),
				);
			}
			if ( ! $this->transaction_owner_is_current( $wpdb ) ) {
				return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
			}
			return $results;
		} catch ( Throwable $error ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
	}

	/**
	 * Batch-read verified published TOC entries for several contributor versions.
	 *
	 * One schema probe admits one bounded version query, one TOC query and at
	 * most one batched contributor lookup for the complete result set.
	 *
	 * @param array<int,int> $expected_item_ids Expected item identity keyed by version identity.
	 * @return array<int,list<array<string,mixed>>|null>|WP_Error Entries or null per version, or a finite lookup error.
	 */
	private function read_published_entries_for_contributions( array $expected_item_ids ): array|WP_Error {
		$published = array_fill_keys( array_keys( $expected_item_ids ), null );
		if ( empty( $expected_item_ids ) ) {
			return $published;
		}
		$owner = $GLOBALS['wpdb'] ?? null;
		try {
			if ( ! $this->transaction_owner_is_current( $owner, false ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			$owner->last_error = '';
			$status            = $this->schema_status();
			if ( ! empty( $status['probe_failed'] ) || ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_schema_unavailable', 'The TOC storage is unavailable.', 503 );
			}
			if ( empty( $status['ready'] ) ) {
				return $published;
			}
			$version_ids = array_map( 'intval', array_keys( $expected_item_ids ) );
			sort( $version_ids, SORT_NUMERIC );
			$versions_table = class_exists( 'Free_Library_Database' )
				? Free_Library_Database::instance()->get_table_name( 'item_versions' )
				: ( $owner->prefix ?? 'wp_' ) . 'free_library_item_versions';
			if ( ! is_string( $versions_table ) || '' === trim( $versions_table ) || ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			$version_placeholders = implode( ',', array_fill( 0, count( $version_ids ), '%d' ) );
			$query                = $owner->prepare( 'SELECT * FROM %i WHERE id IN (' . $version_placeholders . ')', $versions_table, ...$version_ids );
			if ( ! is_string( $query ) || '' === trim( $query ) || ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			$owner->last_error = '';
			$count             = $owner->query( $query );
			if ( ! is_int( $count ) || $count < 0 || $count > count( $version_ids ) || ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			$rows = get_object_vars( $owner )['last_result'] ?? null;
			if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			$versions     = array();
			$eligible_ids = array();
			foreach ( $rows as $row ) {
				if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
					return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
				}
				$values = get_object_vars( $row );
				$id     = $this->native_positive_id( $values['id'] ?? null );
				if ( null === $id || ! array_key_exists( $id, $expected_item_ids ) || isset( $versions[ $id ] ) ) {
					return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
				}
				$versions[ $id ] = $row;
				if (
					(int) ( $row->item_id ?? 0 ) < 1
					|| (int) $row->item_id !== (int) $expected_item_ids[ $id ]
					|| 'ready' !== strtolower( (string) ( $row->readiness_status ?? '' ) )
					|| '' === $this->version_format( $row )
				) {
					continue;
				}
				$eligible_ids[] = $id;
			}
			if ( empty( $eligible_ids ) || ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->transaction_owner_is_current( $owner ) ? $published : $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			sort( $eligible_ids, SORT_NUMERIC );
			$table = $this->table_name();
			if ( ! is_string( $table ) || '' === trim( $table ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			$toc_placeholders = implode( ',', array_fill( 0, count( $eligible_ids ), '%d' ) );
			$query            = $owner->prepare( 'SELECT * FROM %i WHERE version_id IN (' . $toc_placeholders . ')', $table, ...$eligible_ids );
			if ( ! is_string( $query ) || '' === trim( $query ) || ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			$owner->last_error = '';
			$count             = $owner->query( $query );
			if ( ! is_int( $count ) || $count < 0 || $count > count( $eligible_ids ) || ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			$rows = get_object_vars( $owner )['last_result'] ?? null;
			if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			$toc_rows = array();
			foreach ( $rows as $row ) {
				if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
					return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
				}
				$values    = get_object_vars( $row );
				$version_id = $this->native_positive_id( $values['version_id'] ?? null );
				if ( null === $version_id || ! in_array( $version_id, $eligible_ids, true ) || isset( $toc_rows[ $version_id ] ) ) {
					return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
				}
				$toc_rows[ $version_id ] = $row;
			}
			$raw_by_version = array();
			foreach ( $eligible_ids as $version_id ) {
				$row = $toc_rows[ $version_id ] ?? null;
				if ( ! $row || '' === (string) ( $row->published_json ?? '' ) || '[]' === trim( (string) $row->published_json ) || ! hash_equals( (string) ( $row->published_source_fingerprint ?? '' ), $this->source_fingerprint( $versions[ $version_id ] ) ) ) {
					continue;
				}
				$entries = $this->verified_entries( (string) $row->published_json, (string) ( $row->published_content_hash ?? '' ) );
				if ( null === $entries ) {
					continue;
				}
				$raw_by_version[ $version_id ] = $entries;
			}
			if ( empty( $raw_by_version ) ) {
				return $published;
			}
			$author_ids = array();
			foreach ( $raw_by_version as $entries ) {
				foreach ( $this->collect_contributor_author_ids( $entries ) as $author_id ) {
					$author_ids[ $author_id ] = $author_id;
				}
			}
			$authors = array();
			if ( ! empty( $author_ids ) ) {
				$author_ids = array_values( $author_ids );
				sort( $author_ids, SORT_NUMERIC );
				foreach ( array_chunk( $author_ids, 400 ) as $chunk ) {
					$loaded = $this->load_authors_by_ids( $chunk );
					if ( is_wp_error( $loaded ) ) {
						$authors = array();
						break;
					}
					$authors += $loaded;
				}
			}
			if ( ! empty( $authors ) ) {
				foreach ( $raw_by_version as $version_id => $entries ) {
					$raw_by_version[ $version_id ] = $this->apply_contributor_metadata( $entries, $authors );
				}
			}
			if ( ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			foreach ( $raw_by_version as $version_id => $entries ) {
				$published[ $version_id ] = $entries;
			}
			return $published;
		} catch ( Throwable $error ) {
			return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
		}
	}

	/**
	 * Read the complete required relation list before projecting published entries.
	 *
	 * The public operation owns finite exception mapping; this reader owns no
	 * transaction, policy decision or mutation.
	 *
	 * @param mixed $wpdb Captured original database driver.
	 * @param int   $author_id Admitted positive author identity.
	 * @param int   $limit Existing bounded relation limit.
	 * @return list<array<array-key,mixed>>|WP_Error Native rows or the finite read error.
	 */
	private function read_author_contribution_rows( $wpdb, int $author_id, int $limit ): array|WP_Error {
		if ( ! $this->transaction_owner_is_current( $wpdb, false ) ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
		$wpdb->last_error = '';
		/**
		 * Admit the actual schema result before consuming its readiness flags.
		 *
		 * @var mixed $status
		 */
		$status = $this->toc_authors_schema_status();
		if ( ! $this->transaction_owner_is_current( $wpdb ) || ! is_array( $status ) ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
		foreach ( array( 'table', 'columns', 'ready', 'probe_failed' ) as $key ) {
			if ( ! array_key_exists( $key, $status ) || ! is_bool( $status[ $key ] ) ) {
				return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
			}
		}
		if ( $status['probe_failed'] || ( $status['ready'] && ( ! $status['table'] || ! $status['columns'] ) ) ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
		if ( ! $status['ready'] ) {
			return array();
		}
		/**
		 * Admit the native table result before binding the fixed relation query.
		 *
		 * @var mixed $relations
		 */
		$relations = $this->toc_authors_table_name();
		if ( ! is_string( $relations ) || '' === trim( $relations ) || ! $this->transaction_owner_is_current( $wpdb ) ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
		$db_manager = class_exists( 'Free_Library_Database' ) ? Free_Library_Database::instance() : null;
		if ( ! $this->transaction_owner_is_current( $wpdb ) ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
		$versions_table = null !== $db_manager ? $db_manager->get_table_name( 'item_versions' ) : ( $wpdb->prefix ?? 'wp_' ) . 'free_library_item_versions';
		if ( ! is_string( $versions_table ) || '' === trim( $versions_table ) || ! $this->transaction_owner_is_current( $wpdb ) ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
		$items_table = null !== $db_manager ? $db_manager->get_table_name( 'items' ) : ( $wpdb->prefix ?? 'wp_' ) . 'free_library_items';
		if ( ! is_string( $items_table ) || '' === trim( $items_table ) || ! $this->transaction_owner_is_current( $wpdb ) ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
		$tocs_table = $this->table_name();
		if ( ! is_string( $tocs_table ) || '' === trim( $tocs_table ) || ! $this->transaction_owner_is_current( $wpdb ) ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
		$query = $wpdb->prepare( "SELECT r.version_id, r.toc_entry_id, r.author_role, r.display_name, v.item_id, i.title AS item_title, i.slug AS item_slug FROM %i r INNER JOIN %i v ON v.id = r.version_id INNER JOIN %i i ON i.id = v.item_id INNER JOIN %i t ON t.version_id = r.version_id WHERE r.author_id = %d AND r.entry_state = 'published' AND v.item_id > 0 AND v.readiness_status = 'ready' ORDER BY r.version_id ASC, r.id ASC LIMIT %d", $relations, $versions_table, $items_table, $tocs_table, $author_id, $limit );
		if ( ! is_string( $query ) || '' === trim( $query ) || ! $this->transaction_owner_is_current( $wpdb ) ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed query is prepared and admitted above on the captured driver.
		$rows = $wpdb->get_results( $query, ARRAY_A );
		if ( ! $this->transaction_owner_is_current( $wpdb ) || ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) > $limit ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || array_is_list( $row ) ) {
				return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
			}
			foreach ( array( 'version_id', 'toc_entry_id', 'author_role', 'display_name', 'item_id', 'item_title', 'item_slug' ) as $key ) {
				if ( ! array_key_exists( $key, $row ) ) {
					return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
				}
			}
			if ( null === $this->native_positive_id( $row['version_id'] ) || null === $this->native_positive_id( $row['item_id'] )
				|| ! is_string( $row['toc_entry_id'] ) || ! is_string( $row['author_role'] ) || ! is_string( $row['item_title'] ) || ! is_string( $row['item_slug'] )
				|| ( null !== $row['display_name'] && ! is_string( $row['display_name'] ) ) ) {
				return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
			}
		}
		return $rows;
	}

	/**
	 * Admit a positive native identity used by the exact TOC-operation reads.
	 *
	 * @param mixed $value Native identity cell.
	 * @return int|null Representable positive identity or null.
	 */
	private function native_positive_id( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : null;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/\A[1-9][0-9]*\z/', $value ) ) {
			return null;
		}
		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
			return null;
		}
		return (int) $value;
	}

	/**
	 * Find the first entry matching a TOC entry identifier.
	 *
	 * @param mixed $entries Entry tree to search.
	 * @param mixed $toc_entry_id Identifier to find.
	 * @return array<array-key,mixed>|null
	 */
	private function find_entry_in_entries( $entries, $toc_entry_id ) {
		if ( '' === $toc_entry_id ) {
			return null;
		}
		$found = null;
		$walk  = function ( mixed $nodes ) use ( &$walk, $toc_entry_id, &$found ): void {
			foreach ( (array) $nodes as $entry ) {
				if ( ! is_array( $entry ) ) {
					continue;
				}
				if ( (string) ( $entry['id'] ?? '' ) === $toc_entry_id ) {
					$found = $entry;
					return;
				}
				if ( ! empty( $entry['children'] ) ) {
					$walk( $entry['children'] );
				}
				if ( null !== $found ) {
					return;
				}
			}
		};
		$walk( $entries );
		return $found;
	}

	/**
	 * Load a bounded set of authors keyed by their canonical IDs.
	 *
	 * @param mixed $ids Author IDs to load.
	 * @param mixed $for_update Whether to request row locks.
	 * @return array<positive-int,array{id:positive-int,name:string,slug:string}>|WP_Error
	 */
	private function load_authors_by_ids( $ids, $for_update = false ): array|WP_Error {
		$ids = array_values( array_unique( array_map( 'intval', (array) $ids ) ) );
		$ids = array_values(
			array_filter(
				$ids,
				static function ( int $id ): bool {
					return $id > 0;
				}
			)
		);
		if ( empty( $ids ) ) {
			return array();
		}
		sort( $ids, SORT_NUMERIC );
		$owner       = $GLOBALS['wpdb'] ?? null;
		$unavailable = $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		try {
			if ( ! is_object( $owner ) || ! $this->transaction_owner_is_current( $owner, false ) || ! method_exists( $owner, 'prepare' ) || ! method_exists( $owner, 'query' ) ) {
				return $unavailable;
			}
			$owner->last_error = '';
			$authors_table     = class_exists( 'Free_Library_Database' ) ? Free_Library_Database::instance()->get_table_name( 'authors' ) : ( $owner->prefix ?? 'wp_' ) . 'free_library_authors';
			if ( ! is_string( $authors_table ) || '' === trim( $authors_table ) || ! $this->transaction_owner_is_current( $owner ) ) {
				return $unavailable;
			}
			$result      = array();
			$previous_id = 0;
			// Chunk the lookup: the 400-ID bound is one query's bound, never a
			// product limit on how many authors a TOC may credit.
			foreach ( array_chunk( $ids, 400 ) as $chunk ) {
				$placeholders = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
				$lock_suffix  = $for_update ? ' FOR UPDATE' : '';
				$query        = $owner->prepare( 'SELECT id, name, slug FROM %i WHERE id IN (' . $placeholders . ') ORDER BY id ASC' . $lock_suffix, $authors_table, ...$chunk );
				if ( ! is_string( $query ) || '' === trim( $query ) || ! $this->transaction_owner_is_current( $owner ) ) {
					return $unavailable;
				}
				$owner->last_error = '';
				$count             = $owner->query( $query );
				if ( ! is_int( $count ) || $count < 0 || $count > count( $chunk ) || ! $this->transaction_owner_is_current( $owner ) ) {
					return $unavailable;
				}
				$rows = get_object_vars( $owner )['last_result'] ?? null;
				if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
					return $unavailable;
				}
				foreach ( $rows as $row ) {
					if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
						return $unavailable;
					}
					$values = get_object_vars( $row );
					$id     = $this->native_positive_id( $values['id'] ?? null );
					if ( null === $id || ! in_array( $id, $chunk, true ) || $id <= $previous_id
						|| ! array_key_exists( 'name', $values ) || ! is_string( $values['name'] )
						|| ! array_key_exists( 'slug', $values ) || ! is_string( $values['slug'] ) ) {
						return $unavailable;
					}
					$previous_id   = $id;
					$result[ $id ] = array(
						'id'   => $id,
						'name' => stripslashes( $values['name'] ),
						'slug' => $values['slug'],
					);
				}
			}
			return $result;
		} catch ( Throwable $error ) {
			return $unavailable;
		}
	}

	/**
	 * Must run inside the caller's open transaction.
	 *
	 * @param mixed                     $version_id Version whose relations are synchronized.
	 * @param mixed                     $state Requested draft or published state.
	 * @param list<array<string,mixed>> $canonical_entries Canonical TOC entries to index.
	 * @return true|WP_Error
	 */
	private function sync_author_relations( $version_id, $state, $canonical_entries ) {
		$state  = 'published' === $state ? 'published' : 'draft';
		$status = $this->toc_authors_schema_status();
		if ( ! empty( $status['probe_failed'] ) || empty( $status['ready'] ) ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
		$links = $this->collect_canonical_author_links( $canonical_entries );
		$valid = $this->validate_author_ids_exist( $links, true );
		if ( is_wp_error( $valid ) ) {
			return $valid;
		}
		global $wpdb;
		if ( ! isset( $wpdb ) || ! is_object( $wpdb ) || ! method_exists( $wpdb, 'delete' ) || ! method_exists( $wpdb, 'insert' ) ) {
			return $this->error( 'toc_author_storage_unavailable', 'The TOC author storage is unavailable.', 503 );
		}
		$table   = $this->toc_authors_table_name();
		$deleted = $wpdb->delete(
			$table,
			array(
				'version_id'  => (int) $version_id,
				'entry_state' => $state,
			),
			array( '%d', '%s' )
		);
		if ( false === $deleted ) {
			return $this->error( 'toc_author_sync_failed', 'The TOC author relations could not be synchronized.', 503 );
		}
		if ( empty( $links ) ) {
			return true;
		}
		$now  = $this->now();
		$seen = array();
		foreach ( $links as $link ) {
			$key = (int) $link['author_id'] . '|' . (string) $link['toc_entry_id'] . '|' . (string) $link['role'];
			if ( isset( $seen[ $key ] ) ) {
				continue;
			}
			$seen[ $key ] = true;
			$inserted     = $wpdb->insert(
				$table,
				array(
					'version_id'    => (int) $version_id,
					'toc_entry_id'  => substr( (string) $link['toc_entry_id'], 0, 64 ),
					'author_id'     => (int) $link['author_id'],
					'author_role'   => substr( (string) $link['role'], 0, 32 ),
					'entry_state'   => $state,
					'display_name'  => '' !== $link['display_name'] ? mb_substr( $link['display_name'], 0, 300, 'UTF-8' ) : null,
					'date_created'  => $now,
					'date_modified' => $now,
				)
			);
			if ( false === $inserted ) {
				return $this->error( 'toc_author_sync_failed', 'The TOC author relations could not be synchronized.', 503 );
			}
		}
		return true;
	}

	/**
	 * Confirm every referenced author exists.
	 *
	 * @param mixed $links Canonical author links to validate.
	 * @param mixed $for_update Whether to request row locks.
	 * @return true|WP_Error
	 */
	private function validate_author_ids_exist( $links, $for_update = false ) {
		$ids = array();
		foreach ( (array) $links as $link ) {
			if ( (int) ( $link['author_id'] ?? 0 ) > 0 ) {
				$ids[ (int) $link['author_id'] ] = true;
			}
		}
		if ( empty( $ids ) ) {
			return true;
		}
		$existing = $this->load_authors_by_ids( array_keys( $ids ), $for_update );
		if ( is_wp_error( $existing ) ) {
			return $existing;
		}
		foreach ( array_keys( $ids ) as $id ) {
			if ( ! isset( $existing[ $id ] ) ) {
				return $this->error( 'toc_author_not_found', 'A referenced Library author does not exist.', 400, array( 'author_id' => $id ) );
			}
		}
		return true;
	}

	/**
	 * Persist a canonical draft with the requested revision and source identity.
	 *
	 * @param mixed                     $version_id Target version identifier.
	 * @param mixed                     $expected_revision Expected TOC revision.
	 * @param string                    $source_kind Source kind for this draft.
	 * @param list<array<string,mixed>> $canonical Validated canonical TOC entries.
	 * @param mixed                     $warnings Raw extraction warnings.
	 * @param mixed                     $actor WordPress user identifier for the change.
	 * @param bool                      $extraction_only Whether this is automatic extraction.
	 * @return array<string,mixed>|WP_Error
	 */
	private function replace_canonical_draft( $version_id, $expected_revision, $source_kind, $canonical, $warnings, $actor, $extraction_only = false ) {
		$status = $this->schema_status();
		if ( ! empty( $status['probe_failed'] ) || empty( $status['ready'] ) ) {
			return $this->error( 'toc_schema_unavailable', 'The TOC storage is unavailable.', 503 );
		}
		$version = $this->get_version( $version_id );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( '' === $this->version_format( $version ) ) {
			return $this->error( 'toc_version_ineligible', 'Only PDF and EPUB versions can have a TOC.', 415 );
		}
		$readiness = strtolower( (string) ( $version->readiness_status ?? 'ready' ) );
		if ( ! in_array( $readiness, array( 'ready', 'pending' ), true ) ) {
			return $this->error( 'toc_version_not_editable', 'This media version is not editable.', 409 );
		}
		$warnings = $this->canonical_warnings( $warnings );
		return $this->run_transaction(
			function () use ( $version_id, $expected_revision, $source_kind, $canonical, $warnings, $actor, $extraction_only ): array|WP_Error {
				return $this->replace_locked_draft( $version_id, $expected_revision, $source_kind, $canonical, $warnings, $actor, $extraction_only );
			},
			'toc_save_failed',
			'The TOC draft could not be saved.'
		);
	}

	/**
	 * Project a version and TOC row into the editor state envelope.
	 *
	 * @param mixed $version Raw version row.
	 * @param mixed $row Raw TOC row or an absent result.
	 * @return array<string,mixed>
	 */
	private function state_from_row( $version, $row ) {
		if ( ! $row ) {
			return array(
				'version_id'       => (int) $version->id,
				'item_id'          => (int) ( $version->item_id ?? 0 ),
				'content_revision' => 0,
				'state'            => 'empty',
				'draft'            => null,
				'published'        => null,
				'draft_stale'      => false,
				'published_stale'  => false,
				'can_publish'      => false,
			);
		}
		$fingerprint     = $this->source_fingerprint( $version );
		$draft_stale     = '' !== (string) ( $row->draft_json ?? '' ) && ! hash_equals( (string) ( $row->draft_source_fingerprint ?? '' ), $fingerprint );
		$published_stale = '' !== (string) ( $row->published_json ?? '' ) && ! hash_equals( (string) ( $row->published_source_fingerprint ?? '' ), $fingerprint );
		$draft           = '' !== (string) ( $row->draft_json ?? '' ) ? json_decode( (string) $row->draft_json, true ) : null;
		$published       = '' !== (string) ( $row->published_json ?? '' ) ? json_decode( (string) $row->published_json, true ) : null;
		$has_draft       = is_array( $draft ) && ! empty( $draft );
		$has_published   = is_array( $published ) && ! empty( $published );
		$same_snapshot   = $has_published && $has_draft && $this->published_matches_draft( $row );
		$state           = $has_published && $has_draft && ! $same_snapshot ? 'published_with_draft' : ( $has_published ? 'published' : ( $has_draft ? 'draft' : 'empty' ) );
		$publishable     = $has_draft
			&& in_array( (string) ( $row->draft_source_kind ?? '' ), array( 'manual', 'pdf_agent', 'epub3_nav', 'epub2_ncx' ), true )
			&& null !== $this->verified_entries( (string) $row->draft_json, (string) ( $row->draft_content_hash ?? '' ) );
		if ( $has_draft ) {
			$draft = $this->resolve_contributor_metadata( $draft );
		}
		if ( $has_published ) {
			$published = $this->resolve_contributor_metadata( $published );
		}
		return array(
			'version_id'       => (int) $version->id,
			'item_id'          => (int) ( $version->item_id ?? 0 ),
			'content_revision' => (int) $row->content_revision,
			'state'            => $state,
			'draft'            => $has_draft ? array(
				'entries'      => $draft,
				'source_kind'  => (string) $row->draft_source_kind,
				'content_hash' => (string) $row->draft_content_hash,
				'updated_by'   => (int) $row->draft_updated_by,
				'updated_at'   => (string) $row->draft_updated_at,
				'warnings'     => $this->decode_warnings( $row->draft_warnings_json ?? '' ),
			) : null,
			'published'        => $has_published ? array(
				'entries'      => $published,
				'source_kind'  => (string) $row->published_source_kind,
				'content_hash' => (string) $row->published_content_hash,
				'published_by' => (int) $row->published_by,
				'published_at' => (string) $row->published_at,
			) : null,
			'draft_stale'      => $draft_stale,
			'published_stale'  => $published_stale,
			'can_publish'      => $publishable && ! $same_snapshot && ! $draft_stale && (int) ( $version->item_id ?? 0 ) > 0 && 'ready' === strtolower( (string) ( $version->readiness_status ?? 'ready' ) ),
		);
	}

	/**
	 * Check whether the published snapshot exactly matches the draft.
	 *
	 * @param mixed $row Raw TOC row.
	 * @return bool
	 */
	private function published_matches_draft( $row ) {
		return '' !== (string) ( $row->published_json ?? '' ) && (string) $row->published_json === (string) $row->draft_json && (string) $row->published_source_kind === (string) $row->draft_source_kind && (string) $row->published_source_fingerprint === (string) $row->draft_source_fingerprint && (string) $row->published_content_hash === (string) $row->draft_content_hash;
	}

	/**
	 * Authenticate stored canonical bytes without source, policy or author lookup.
	 *
	 * @param string $json Persisted canonical TOC JSON.
	 * @param string $content_hash Expected SHA-256 digest of the JSON.
	 * @return CanonicalTocEntries|null
	 */
	public function verify_stored_entries( string $json, string $content_hash ): ?array {
		return $this->verified_entries( $json, $content_hash );
	}

	/**
	 * Return only a byte-exact canonical tree whose persisted hash still matches.
	 *
	 * @param string $json Persisted canonical TOC JSON.
	 * @param string $content_hash Expected SHA-256 digest of the JSON.
	 * @return CanonicalTocEntries|null
	 */
	private function verified_entries( $json, $content_hash ) {
		if ( '' === $json || strlen( $json ) > self::MAX_JSON_BYTES || ! preg_match( '/^[a-f0-9]{64}$/', $content_hash ) || ! hash_equals( $content_hash, hash( 'sha256', $json ) ) ) {
			return null;
		}
		$entries = json_decode( $json, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $entries ) ) {
			return null;
		}
		$canonical = $this->canonicalize_entries( $entries );
		if ( is_wp_error( $canonical ) || ! hash_equals( $json, $this->encode( $canonical ) ) ) {
			return null;
		}
		return $canonical;
	}

	/**
	 * Build the empty published-state envelope.
	 *
	 * @param mixed $version_id Target version identifier.
	 * @param mixed $content_revision Current TOC revision, when known.
	 * @return array{version_id:int,state:'empty',content_revision:int,entries:array{},source_kind:'',published_at:null}
	 */
	private function empty_public_state( $version_id, $content_revision = 0 ) {
		return array(
			'version_id'       => max( 0, (int) $version_id ),
			'state'            => 'empty',
			'content_revision' => max( 0, (int) $content_revision ),
			'entries'          => array(),
			'source_kind'      => '',
			'published_at'     => null,
		);
	}

	/**
	 * Ensure navigation targets match the immutable media version format.
	 *
	 * @param list<array<string,mixed>> $entries Canonical TOC entries.
	 * @param string                    $format Immutable media format.
	 * @return true|WP_Error
	 */
	private function validate_target_formats( $entries, $format ) {
		foreach ( (array) $entries as $entry ) {
			$target = $entry['target'] ?? null;
			if ( is_array( $target ) && (string) ( $target['type'] ?? '' ) !== $format ) {
				return $this->error( 'toc_target_format_mismatch', 'TOC targets must match the media version format.', 400 );
			}
			if ( ! empty( $entry['children'] ) ) {
				$result = $this->validate_target_formats( $entry['children'], $format );
				if ( is_wp_error( $result ) ) {
					return $result;
				}
			}
		}
		return true;
	}

	/**
	 * Read the TOC row for one version.
	 *
	 * @param mixed $version_id Target version identifier.
	 * @param bool  $for_update Whether to request a row lock.
	 * @return stdClass|null|WP_Error Native TOC row, clean absence or lookup error.
	 */
	private function get_row( $version_id, $for_update = false ): stdClass|null|WP_Error {
		$owner = $GLOBALS['wpdb'] ?? null;
		try {
			if ( ! $this->transaction_owner_is_current( $owner, false ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			$owner->last_error = '';
			$table             = $this->table_name();
			if ( ! is_string( $table ) || '' === trim( $table ) || ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			$suffix = $for_update ? ' FOR UPDATE' : '';
			$query  = $owner->prepare( 'SELECT * FROM %i WHERE version_id = %d' . $suffix, $table, (int) $version_id );
			$row    = $this->read_native_toc_row( $owner, $query, (int) $version_id, 'version_id' );
			if ( false === $row ) {
				return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
			}
			return $row;
		} catch ( Throwable $error ) {
			return $this->error( 'toc_lookup_failed', 'The TOC could not be loaded.', 503 );
		}
	}
	/**
	 * Read the immutable media version row.
	 *
	 * @param mixed $version_id Target version identifier.
	 * @param bool  $for_update Whether to request a row lock.
	 * @return stdClass|WP_Error Native media version row or lookup error.
	 */
	private function get_version( $version_id, $for_update = false ): stdClass|WP_Error {
		if ( (int) $version_id < 1 ) {
			return $this->error( 'toc_version_invalid', 'A positive version ID is required.', 400 );
		}
		$owner = $GLOBALS['wpdb'] ?? null;
		try {
			if ( ! $this->transaction_owner_is_current( $owner, false ) ) {
				return $this->error( 'toc_version_lookup_failed', 'The media version could not be loaded.', 503 );
			}
			$owner->last_error = '';
			$table             = class_exists( 'Free_Library_Database' ) ? Free_Library_Database::instance()->get_table_name( 'item_versions' ) : ( $owner->prefix ?? 'wp_' ) . 'free_library_item_versions';
			if ( ! is_string( $table ) || '' === trim( $table ) || ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_version_lookup_failed', 'The media version could not be loaded.', 503 );
			}
			$suffix = $for_update ? ' FOR UPDATE' : '';
			$query  = $owner->prepare( 'SELECT * FROM %i WHERE id = %d' . $suffix, $table, (int) $version_id );
			$row    = $this->read_native_toc_row( $owner, $query, (int) $version_id, 'id' );
			if ( false === $row ) {
				return $this->error( 'toc_version_lookup_failed', 'The media version could not be loaded.', 503 );
			}
			if ( null === $row ) {
				return $this->error( 'toc_version_not_found', __( 'The media version was not found.', 'free-library' ), 404 );
			}
			return $row;
		} catch ( Throwable $error ) {
			return $this->error( 'toc_version_lookup_failed', 'The media version could not be loaded.', 503 );
		}
	}
	/**
	 * Admit the exact native rows used by TOC operations.
	 *
	 * @param mixed  $owner Captured native connection.
	 * @param mixed  $query Fixed prepared row statement.
	 * @param int    $expected_id Queried integer identity.
	 * @param string $identity_column Closed id or version_id column.
	 * @return stdClass|null|false Checked raw row, clean absence or failed read.
	 */
	private function read_native_toc_row( $owner, $query, int $expected_id, string $identity_column ): stdClass|null|false {
		if ( ! is_string( $query ) || '' === trim( $query ) || ! $this->transaction_owner_is_current( $owner ) ) {
			return false;
		}
		$owner->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed row SQL is prepared above and admitted on this captured connection.
		$count = $owner->query( $query );
		if ( ! is_int( $count ) || $count < 0 || $count > 1 || ! $this->transaction_owner_is_current( $owner ) ) {
			return false;
		}
		$rows = get_object_vars( $owner )['last_result'] ?? null;
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
			return false;
		}
		if ( 0 === $count ) {
			return null;
		}
		$row = $rows[0];
		if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
			return false;
		}
		$values = get_object_vars( $row );
		return $expected_id === $this->native_positive_id( $values[ $identity_column ] ?? null ) ? $row : false;
	}

	/**
	 * Read the parent item row for a media version.
	 *
	 * @param mixed $item_id Parent item identifier.
	 * @return stdClass|null|WP_Error Native attached item row, clean absence or lookup error.
	 */
	private function get_item( $item_id ): stdClass|null|WP_Error {
		$owner = $GLOBALS['wpdb'] ?? null;
		try {
			if ( ! $this->transaction_owner_is_current( $owner, false ) ) {
				return $this->error( 'toc_item_lookup_failed', 'The attached item could not be loaded.', 503 );
			}
			$owner->last_error = '';
			$table             = class_exists( 'Free_Library_Database' ) ? Free_Library_Database::instance()->get_table_name( 'items' ) : ( $owner->prefix ?? 'wp_' ) . 'free_library_items';
			if ( ! is_string( $table ) || '' === trim( $table ) || ! $this->transaction_owner_is_current( $owner ) ) {
				return $this->error( 'toc_item_lookup_failed', 'The attached item could not be loaded.', 503 );
			}
			$query = $owner->prepare( 'SELECT * FROM %i WHERE id = %d', $table, (int) $item_id );
			$row   = $this->read_native_toc_row( $owner, $query, (int) $item_id, 'id' );
			return false === $row ? $this->error( 'toc_item_lookup_failed', 'The attached item could not be loaded.', 503 ) : $row;
		} catch ( Throwable $error ) {
			return $this->error( 'toc_item_lookup_failed', 'The attached item could not be loaded.', 503 );
		}
	}
	/**
	 * Determine whether the media version supports PDF or EPUB navigation.
	 *
	 * The declared file type wins over the filename; a conflicting or absent
	 * declaration falls back to the extension, matching the reader.
	 *
	 * @param mixed $version Raw version data.
	 * @return ''|'pdf'|'epub'
	 */
	private function version_format( $version ) {
		return free_library_contents_format_for_version( $version );
	}

	/**
	 * Validate and normalize a local EPUB navigation reference.
	 *
	 * @param string $href Raw EPUB navigation href.
	 * @return string|WP_Error
	 */
	private function normalize_epub_href( $href ) {
		$href = trim( $href );
		if ( '' === $href || strlen( $href ) > 2048 || false !== strpos( $href, "\0" ) || false !== strpos( $href, '\\' ) || preg_match( '/^[A-Za-z][A-Za-z0-9+.-]*:/', $href ) || 0 === strpos( $href, '/' ) || 0 === strpos( $href, '//' ) ) {
			return $this->error( 'toc_epub_href_unsafe', 'EPUB TOC hrefs must be safe local references.', 400 );
		}
		$fragment      = '';
		$query         = '';
		$hash_position = strpos( $href, '#' );
		if ( false !== $hash_position ) {
			$fragment = substr( $href, $hash_position + 1 );
			$href     = substr( $href, 0, $hash_position );
		}
		$query_position = strpos( $href, '?' );
		if ( false !== $query_position ) {
			$query = substr( $href, $query_position + 1 );
			$href  = substr( $href, 0, $query_position );
		}
		$href = rawurldecode( $href );
		if ( '' === $href || false !== strpos( $href, "\0" ) || false !== strpos( $href, '\\' ) || preg_match( '/^[A-Za-z][A-Za-z0-9+.-]*:/', $href ) || preg_match( '/[\x00-\x1f\x7f]/', $href ) ) {
			return $this->error( 'toc_epub_href_unsafe', 'EPUB TOC hrefs must be safe local references.', 400 );
		}
		$parts = array();
		foreach ( explode( '/', $href ) as $part ) {
			if ( '' === $part || '.' === $part ) {
				continue;
			}
			if ( '..' === $part ) {
				if ( ! empty( $parts ) && '..' !== end( $parts ) ) {
					array_pop( $parts );
				} else {
					$parts[] = '..';
				}
				continue;
			}
			$parts[] = $part;
		}
		if ( empty( $parts ) || empty(
			array_filter(
				$parts,
				static function ( string $part ): bool {
					return '..' !== $part;
				}
			)
		) ) {
			return $this->error( 'toc_epub_href_unsafe', 'EPUB TOC hrefs require a local document path.', 400 );
		}
		foreach ( array( $query, $fragment ) as $suffix ) {
			if ( preg_match( '/[\x00-\x1f\x7f]/', (string) $suffix ) ) {
				return $this->error( 'toc_epub_href_unsafe', 'EPUB TOC hrefs contain unsafe controls.', 400 );
			}
		}
		$normalized = implode( '/', $parts );
		if ( '' !== $query ) {
			$normalized .= '?' . $query;
		}
		if ( '' !== $fragment ) {
			$normalized .= '#' . $fragment;
		}
		return strlen( $normalized ) <= 2048 ? $normalized : $this->error( 'toc_epub_href_unsafe', 'EPUB TOC hrefs exceed the maximum length.', 400 );
	}

	/**
	 * Normalize text and optionally truncate it to a character limit.
	 *
	 * @param mixed $value Input text value.
	 * @param int   $max Maximum normalized character count.
	 * @param bool  $truncate Whether to truncate overlong text.
	 * @return string
	 */
	private function normalize_text( $value, $max, $truncate = true ) {
		$value = (string) $value;
		if ( function_exists( 'wp_strip_all_tags' ) ) {
			$value = wp_strip_all_tags( $value );
		} else {
			$value = strip_tags( $value );
		}
		$value = html_entity_decode( $value, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		$value = preg_replace( '/[\x00-\x08\x0B\x0C\x0E-\x1F\x7F]/u', '', $value );
		$value = preg_replace( '/\s+/u', ' ', (string) $value );
		$value = trim( (string) $value );
		if ( $this->length( $value ) <= $max || ! $truncate ) {
			return $value;
		}
		return function_exists( 'mb_substr' ) ? mb_substr( $value, 0, $max, 'UTF-8' ) : substr( $value, 0, $max );
	}

	/**
	 * Normalize and bound extraction warnings for storage.
	 *
	 * @param mixed $warnings Raw warning values.
	 * @return list<array{code:string,message:string}>
	 */
	private function canonical_warnings( $warnings ) {
		$result = array();
		foreach ( (array) $warnings as $warning ) {
			if ( count( $result ) >= self::MAX_WARNING_COUNT ) {
				break;
			}
			if ( is_string( $warning ) ) {
				$code    = 'warning';
				$message = $warning;
			} elseif ( is_array( $warning ) ) {
				$code    = isset( $warning['code'] ) && is_scalar( $warning['code'] ) ? substr( sanitize_key( $warning['code'] ), 0, 64 ) : 'warning';
				$message = isset( $warning['message'] ) && is_scalar( $warning['message'] ) ? (string) $warning['message'] : '';
			} else {
					continue;
			}
				$message = $this->normalize_text( $message, self::MAX_WARNING_TEXT );
			if ( '' !== $message ) {
				$result[] = array(
					'code'    => $code ? $code : 'warning',
					'message' => $message,
				);
			}
		}
		return $result;
	}

	/**
	 * Decode a bounded stored warning list.
	 *
	 * @param mixed $json JSON text to decode.
	 * @return array<int,mixed>
	 */
	private function decode_warnings( $json ) {
		$value = json_decode( (string) $json, true );
		return is_array( $value ) ? array_slice( $value, 0, self::MAX_WARNING_COUNT ) : array();
	}

	/**
	 * Encode a value using the WordPress JSON helper when available.
	 *
	 * @param mixed $value Value to encode.
	 * @return string
	 */
	private function encode( $value ) {
		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : json_encode( $value, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return false === $encoded ? '' : (string) $encoded;
	}

	/**
	 * Count UTF-8 characters when the multibyte extension is available.
	 *
	 * @param string $value Text to measure.
	 * @return int
	 */
	private function length( $value ) {
		return function_exists( 'mb_strlen' ) ? mb_strlen( $value, 'UTF-8' ) : strlen( $value );
	}



	/**
	 * Return the current WordPress or GMT timestamp.
	 *
	 * @return string
	 */
	private function now() {
		return function_exists( 'current_time' ) ? current_time( 'mysql' ) : gmdate( 'Y-m-d H:i:s' );
	}

	/**
	 * Build the optimistic revision conflict error.
	 *
	 * @param mixed $revision Current TOC revision.
	 * @return WP_Error
	 */
	private function conflict( $revision ) {
		return $this->error( 'toc_revision_conflict', 'The TOC changed; read the current revision and retry.', 409, array( 'content_revision' => (int) $revision ) );
	}

	/**
	 * Create a WP_Error with an HTTP status and additional data.
	 *
	 * @param string              $code Error code.
	 * @param string              $message Human-readable error message.
	 * @param int                 $status HTTP response status.
	 * @param array<string,mixed> $extra Additional WP_Error data.
	 * @return WP_Error
	 */
	private function error( $code, $message, $status, $extra = array() ) {
		return new WP_Error( $code, $message, array_merge( array( 'status' => $status ), $extra ) );
	}

	/**
	 * Insert data into the version TOC table.
	 *
	 * @param string|null         $table Table name returned by the Database service.
	 * @param array<string,mixed> $data Column values to insert.
	 * @return int|false
	 */
	private function wpdb_insert( $table, $data ) {
		global $wpdb;
		return $wpdb->insert( $table, $data );
	}

	/**
	 * Update version TOC table rows.
	 *
	 * @param string|null         $table Table name returned by the Database service.
	 * @param array<string,mixed> $data Column values to update.
	 * @param array<string,mixed> $where Row-selection values.
	 * @return int|false
	 */
	private function wpdb_update( $table, $data, $where ) {
		global $wpdb;
		return $wpdb->update( $table, $data, $where );
	}


	/**
	 * The IDs of every entry of a tree.
	 *
	 * @param array<int,array<string,mixed>> $entries Verified tree.
	 * @return list<string>
	 */
	private function entry_ids( array $entries ): array {
		$ids = array();
		foreach ( $entries as $entry ) {
			$ids = array_merge( $ids, array( (string) $entry['id'] ), $this->entry_ids( $entry['children'] ) );
		}
		return $ids;
	}

	/**
	 * Apply the existing mutation while its ordinary transaction is owned here.
	 *
	 * @param mixed $version_id Exact target version identifier.
	 * @param mixed $expected_revision Caller-observed revision.
	 * @param mixed $actor Current WordPress principal.
	 * @return array<string,mixed>|WP_Error Existing state or finite operation failure.
	 */
	private function publish_locked( mixed $version_id, mixed $expected_revision, mixed $actor ): array|WP_Error {
		// Lock the immutable version identity before locking its TOC row. All
		// publication decisions and fingerprints must use this transactionally
		// current snapshot, never the pre-transaction read above.
		$version = $this->get_version( $version_id, true );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( (int) ( $version->item_id ?? 0 ) <= 0 || 'ready' !== strtolower( (string) ( $version->readiness_status ?? 'ready' ) ) ) {
			return $this->error( 'toc_publish_requires_attached_ready_version', 'Only an attached ready version can publish a TOC.', 409 );
		}
		$item = $this->get_item( (int) $version->item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! $item ) {
			return $this->error( 'toc_item_not_found', 'The attached item was not found.', 404 );
		}
		$row = $this->get_row( $version_id, true );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( ! $row || '' === (string) ( $row->draft_json ?? '' ) || '[]' === trim( (string) $row->draft_json ) ) {
			return $this->error( 'toc_draft_required', 'A nonempty TOC draft is required before publication.', 409 );
		}
		$draft_entries = $this->verified_entries( (string) $row->draft_json, (string) ( $row->draft_content_hash ?? '' ) );
		if (
			! in_array( (string) ( $row->draft_source_kind ?? '' ), array( 'manual', 'pdf_agent', 'epub3_nav', 'epub2_ncx' ), true )
			|| null === $draft_entries
		) {
			return $this->error( 'toc_draft_invalid', 'The TOC draft failed its integrity check.', 503 );
		}
		$fingerprint = $this->source_fingerprint( $version );
		if ( ! hash_equals( (string) ( $row->draft_source_fingerprint ?? '' ), $fingerprint ) ) {
			return $this->error( 'toc_draft_stale', 'The TOC draft no longer matches the media version.', 409 );
		}
		// Author rows are locked before any replay path. This keeps a
		// pre-existing draft with a deleted author from being republished
		// through an exact retry, and serializes publication with author
		// merge/delete operations.
		$author_check = $this->validate_author_ids_exist( $this->collect_canonical_author_links( $draft_entries ), true );
		if ( is_wp_error( $author_check ) ) {
			return $author_check;
		}
		$expected_revision = (int) $expected_revision;
		$current_revision  = (int) $row->content_revision;
		if ( $expected_revision !== $current_revision ) {
			if ( $this->published_matches_draft( $row ) ) {
				return $this->state_from_row( $version, $row );
			}
			return $this->conflict( $current_revision );
		}
		if ( $this->published_matches_draft( $row ) ) {
			return $this->state_from_row( $version, $row );
		}
		$now     = $this->now();
		$updated = $this->wpdb_update(
			$this->table_name(),
			array(
				'published_json'               => $row->draft_json,
				'published_source_kind'        => $row->draft_source_kind,
				'published_source_fingerprint' => $row->draft_source_fingerprint,
				'published_content_hash'       => $row->draft_content_hash,
				'published_by'                 => max( 0, (int) $actor ),
				'published_at'                 => $now,
				'content_revision'             => $current_revision + 1,
				'date_modified'                => $now,
			),
			array(
				'version_id'       => (int) $version_id,
				'content_revision' => $current_revision,
			)
		);
		if ( 1 !== $updated ) {
			return $this->error( 'toc_publish_failed', 'The TOC could not be published.', 503 );
		}
		$fresh = $this->get_row( $version_id );
		if (
			is_wp_error( $fresh )
			|| ! $fresh
			|| (int) $fresh->content_revision !== $current_revision + 1
			|| ! $this->published_matches_draft( $fresh )
		) {
			return $this->error( 'toc_publish_failed', 'The published TOC could not be verified.', 503 );
		}
		$published_entries = $this->verified_entries( (string) $fresh->draft_json, (string) ( $fresh->draft_content_hash ?? '' ) );
		if ( null === $published_entries ) {
			return $this->error( 'toc_draft_invalid', 'The TOC draft failed its integrity check.', 503 );
		}
		$synced = $this->sync_author_relations( (int) $version_id, 'published', $published_entries );
		if ( is_wp_error( $synced ) ) {
			return $synced;
		}
		// Facts go with their entry (ADR-0208).
		if ( class_exists( 'Free_Library_Contributions' ) ) {
			$forgotten = ( new Free_Library_Contributions() )->forget_missing( (int) $version_id, $this->entry_ids( $published_entries ) );
			if ( is_wp_error( $forgotten ) ) {
				return $forgotten;
			}
		}
		return $this->state_from_row( $version, $fresh );
	}

	/**
	 * Apply the existing mutation while its ordinary transaction is owned here.
	 *
	 * @param mixed                                   $version_id Exact target version identifier.
	 * @param mixed                                   $expected_revision Caller-observed revision.
	 * @param string                                  $source_kind Admitted source kind.
	 * @param list<array<string,mixed>>               $canonical Canonical bounded entries.
	 * @param list<array{code:string,message:string}> $warnings Canonical extraction warnings.
	 * @param mixed                                   $actor Current WordPress principal.
	 * @param bool                                    $extraction_only Whether automatic extraction may replace only an unreviewed draft.
	 * @return array<string,mixed>|WP_Error Existing state or finite operation failure.
	 */
	private function replace_locked_draft( mixed $version_id, mixed $expected_revision, string $source_kind, array $canonical, array $warnings, mixed $actor, bool $extraction_only ): array|WP_Error {
		$version = $this->get_version( $version_id, true );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( '' === $this->version_format( $version ) ) {
			return $this->error( 'toc_version_ineligible', 'Only PDF and EPUB versions can have a TOC.', 415 );
		}
		$readiness = strtolower( (string) ( $version->readiness_status ?? 'ready' ) );
		if ( ! in_array( $readiness, array( 'ready', 'pending' ), true ) ) {
			return $this->error( 'toc_version_not_editable', 'This media version is not editable.', 409 );
		}
		$target_format_error = $this->validate_target_formats( $canonical, $this->version_format( $version ) );
		if ( is_wp_error( $target_format_error ) ) {
			return $target_format_error;
		}
		$draft_json    = $this->encode( $canonical );
		$warnings_json = $this->encode( $warnings );
		$fingerprint   = $this->source_fingerprint( $version );
		$hash          = hash( 'sha256', $draft_json );
		$row           = $this->get_row( $version_id, true );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		if ( $extraction_only && $row ) {
			if ( ! empty( $row->published_json ) ) {
				return array(
					'status'           => 'skipped',
					'reason'           => 'published_snapshot_exists',
					'content_revision' => (int) $row->content_revision,
				);
			}
			if ( ! in_array( (string) ( $row->draft_source_kind ?? '' ), array( 'epub3_nav', 'epub2_ncx' ), true ) ) {
				return array(
					'status'           => 'skipped',
					'reason'           => 'reviewed_draft_exists',
					'content_revision' => (int) $row->content_revision,
				);
			}
		}
		$now = $this->now();
		if ( ! $row ) {
			if ( 0 !== (int) $expected_revision ) {
				return $this->conflict( 0 );
			}
			$author_check = $this->validate_author_ids_exist( $this->collect_canonical_author_links( $canonical ), true );
			if ( is_wp_error( $author_check ) ) {
				return $author_check;
			}
			$inserted = $this->wpdb_insert(
				$this->table_name(),
				array(
					'version_id'               => (int) $version_id,
					'content_revision'         => 1,
					'draft_json'               => $draft_json,
					'draft_source_kind'        => $source_kind,
					'draft_source_fingerprint' => $fingerprint,
					'draft_content_hash'       => $hash,
					'draft_warnings_json'      => $warnings_json,
					'draft_updated_by'         => max( 0, (int) $actor ),
					'draft_updated_at'         => $now,
					'date_created'             => $now,
					'date_modified'            => $now,
				)
			);
			if ( 1 !== $inserted ) {
				return $this->error( 'toc_save_failed', 'The TOC draft could not be saved.', 503 );
			}
			$row = $this->get_row( $version_id );
			if (
				is_wp_error( $row )
				|| ! $row
				|| (int) ( $row->version_id ?? 0 ) !== (int) $version_id
				|| 1 !== (int) ( $row->content_revision ?? 0 )
				|| (string) ( $row->draft_json ?? '' ) !== $draft_json
				|| (string) ( $row->draft_source_kind ?? '' ) !== $source_kind
				|| (string) ( $row->draft_source_fingerprint ?? '' ) !== $fingerprint
				|| (string) ( $row->draft_content_hash ?? '' ) !== $hash
				|| (string) ( $row->draft_warnings_json ?? '' ) !== $warnings_json
				|| (int) ( $row->draft_updated_by ?? -1 ) !== max( 0, (int) $actor )
			) {
				return $this->error( 'toc_save_failed', 'The TOC draft could not be verified.', 503 );
			}
			$synced = $this->sync_author_relations( (int) $version_id, 'draft', $canonical );
			if ( is_wp_error( $synced ) ) {
				return $synced;
			}
			return $this->state_from_row( $version, $row );
		}
		$current_revision = (int) $row->content_revision;
		$same             = hash_equals( (string) ( $row->draft_json ?? '' ), $draft_json ) && (string) ( $row->draft_source_kind ?? '' ) === $source_kind && hash_equals( (string) ( $row->draft_source_fingerprint ?? '' ), $fingerprint ) && hash_equals( (string) ( $row->draft_content_hash ?? '' ), $hash ) && (string) ( $row->draft_warnings_json ?? '' ) === $warnings_json;
		if ( $same ) {
			return $this->state_from_row( $version, $row );
		}
		// Extraction is deliberately serialized by the version/TOC locks and
		// may advance an existing EPUB-derived draft without a caller-supplied
		// revision. Human edits continue to use the exact external CAS.
		if ( $extraction_only ) {
			$expected_revision = $current_revision;
		}
		if ( (int) $expected_revision !== $current_revision ) {
			return $this->conflict( $current_revision );
		}
		$author_check = $this->validate_author_ids_exist( $this->collect_canonical_author_links( $canonical ), true );
		if ( is_wp_error( $author_check ) ) {
			return $author_check;
		}
		$updated = $this->wpdb_update(
			$this->table_name(),
			array(
				'content_revision'         => $current_revision + 1,
				'draft_json'               => $draft_json,
				'draft_source_kind'        => $source_kind,
				'draft_source_fingerprint' => $fingerprint,
				'draft_content_hash'       => $hash,
				'draft_warnings_json'      => $warnings_json,
				'draft_updated_by'         => max( 0, (int) $actor ),
				'draft_updated_at'         => $now,
				'date_modified'            => $now,
			),
			array(
				'version_id'       => (int) $version_id,
				'content_revision' => $current_revision,
			)
		);
		if ( 1 !== $updated ) {
			return $this->error( 'toc_save_failed', 'The TOC draft could not be saved.', 503 );
		}
		$fresh = $this->get_row( $version_id );
		if (
			is_wp_error( $fresh )
			|| ! $fresh
			|| (int) $fresh->content_revision !== $current_revision + 1
			|| (string) $fresh->draft_json !== $draft_json
			|| (string) $fresh->draft_source_kind !== $source_kind
			|| (string) $fresh->draft_source_fingerprint !== $fingerprint
			|| (string) $fresh->draft_content_hash !== $hash
			|| (string) $fresh->draft_warnings_json !== $warnings_json
		) {
			return $this->error( 'toc_save_failed', 'The TOC draft could not be verified.', 503 );
		}
		$synced = $this->sync_author_relations( (int) $version_id, 'draft', $canonical );
		if ( is_wp_error( $synced ) ) {
			return $synced;
		}
		return $this->state_from_row( $version, $fresh );
	}

	/**
	 * Run one ordinary TOC mutation without taking over caller-owned work.
	 *
	 * @param callable():(array<string,mixed>|WP_Error) $operation Locked TOC mutation.
	 * @param string                                    $failure_code Operation-specific failure code.
	 * @param string                                    $failure_message Finite operation failure message.
	 * @return array<string,mixed>|WP_Error Committed result or finite failure.
	 */
	private function run_transaction( callable $operation, string $failure_code, string $failure_message ): array|WP_Error {
		$owner         = $GLOBALS['wpdb'] ?? null;
		$start_failure = $this->error( 'toc_transaction_failed', 'The TOC transaction could not start.', 503 );
		$failure       = $this->error( $failure_code, $failure_message, 503 );
		$result        = $start_failure;
		$attempted     = false;
		$completed     = false;
		$running       = false;
		try {
			if ( ! is_object( $owner ) || ! $this->transaction_owner_is_current( $owner, false )
				|| ! is_callable( array( $owner, 'query' ) )
				|| ! is_callable( array( $owner, 'get_var' ) )
				|| ! is_callable( array( $owner, 'get_row' ) )
				|| ! is_callable( array( $owner, 'suppress_errors' ) )
				|| ! class_exists( 'Free_Library_Transaction_State' ) ) {
				return $start_failure;
			}
			$owner->last_error = '';
			$autocommit        = $owner->get_var( 'SELECT @@SESSION.autocommit' );
			if ( ! in_array( $autocommit, array( 1, '1' ), true )
				|| ! $this->transaction_owner_is_current( $owner )
				|| false !== Free_Library_Transaction_State::is_active( $owner )
				|| ! $this->transaction_owner_is_current( $owner ) ) {
				return $start_failure;
			}
			$attempted = true;
			$started   = $owner->query( 'START TRANSACTION' );
			if ( in_array( $started, array( 0, 1 ), true )
				&& $this->transaction_owner_is_current( $owner )
				&& true === Free_Library_Transaction_State::is_active( $owner )
				&& $this->transaction_owner_is_current( $owner ) ) {
				$running   = true;
				$result    = $failure;
				$candidate = $operation();
				if ( is_wp_error( $candidate ) ) {
					$result = $candidate;
				} elseif ( $this->transaction_owner_is_current( $owner )
					&& true === Free_Library_Transaction_State::is_active( $owner )
					&& $this->transaction_owner_is_current( $owner ) ) {
					$committed = $owner->query( 'COMMIT AND NO CHAIN NO RELEASE' );
					if ( in_array( $committed, array( 0, 1 ), true )
						&& $this->transaction_owner_is_current( $owner )
						&& false === Free_Library_Transaction_State::is_active( $owner )
						&& $this->transaction_owner_is_current( $owner ) ) {
						$completed = true;
						$result    = $candidate;
					}
				}
			}
		} catch ( Throwable $error ) {
			$result = $running ? $failure : $start_failure;
		}
		if ( $attempted && ! $completed && ! $this->rollback_transaction( $owner ) ) {
			return $failure;
		}
		return $result;
	}

	/**
	 * Observe the captured driver and its current diagnostic without caching.
	 *
	 * @phpstan-impure
	 * @param mixed $owner Captured database driver.
	 * @param bool  $require_clean Whether the current diagnostic must be empty.
	 * @return bool Whether the captured driver remains current.
	 */
	private function transaction_owner_is_current( $owner, bool $require_clean = true ): bool {
		if ( ! is_object( $owner ) || ( $GLOBALS['wpdb'] ?? null ) !== $owner ) {
			return false;
		}
		$properties = get_object_vars( $owner );
		return is_string( $properties['last_error'] ?? null )
			&& ( ! $require_clean || '' === $properties['last_error'] );
	}

	/**
	 * Attempt cleanup only on the connection that admitted this owned unit.
	 *
	 * @param mixed $owner Captured original connection, never its replacement.
	 * @return bool Whether rollback and an idle original current driver are confirmed.
	 */
	private function rollback_transaction( $owner ): bool {
		try {
			$owner->last_error = '';
			$rolled_back       = $owner->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			return in_array( $rolled_back, array( 0, 1 ), true )
				&& '' === ( get_object_vars( $owner )['last_error'] ?? null )
				&& false === Free_Library_Transaction_State::is_active( $owner )
				&& $this->transaction_owner_is_current( $owner );
		} catch ( Throwable $error ) {
			return false;
		}
	}
}
