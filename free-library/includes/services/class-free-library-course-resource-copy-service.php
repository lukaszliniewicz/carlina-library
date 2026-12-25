<?php
/**
 * Personal private documents copied into exact course-owned working resources.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}
if ( ! class_exists( 'Free_Library_Version_Withdrawal' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-version-withdrawal.php';
}
if ( ! class_exists( 'Free_Library_Transaction_State' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-transaction-state.php';
}

/** No provider operations or transaction ownership cross this boundary. */
final class Free_Library_Course_Resource_Copy_Service {
	/**
	 * Describe only current-principal-owned private PDF/EPUB sources.
	 *
	 * @param mixed            $item_id Exact item identifier.
	 * @param array<int,mixed> $version_ids Exact optional version pins.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function describe_source( $item_id, array $version_ids = array() ): array|WP_Error {
		global $wpdb;
		$connection = $wpdb;
		try {
			$actor = (int) get_current_user_id();
			if ( $actor < 1 ) {
				return self::refuse();
			}
			if ( $wpdb !== $connection ) {
				return self::refuse( 503 );
			}
			$id = self::database_id( $item_id );
			if ( $id < 1 || count( $version_ids ) > 20 ) {
				return self::refuse();
			}
			$pins = array();
			foreach ( $version_ids as $pin ) {
				if ( ! is_int( $pin ) || $pin < 1 || isset( $pins[ $pin ] ) ) {
					return self::refuse();
				}
				$pins[ $pin ] = true;
			}
			$item      = self::item( $id );
			$admission = self::source_allowed( $item, $id );
			if ( is_wp_error( $admission ) ) {
				return $admission;
			}
			if ( ! $admission || self::database_id( $item->author_id ?? null ) !== $actor || get_current_user_id() !== $actor ) {
				return self::refuse();
			}
			if ( $wpdb !== $connection ) {
				return self::refuse( 503 );
			}
			$table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh exact-row proof and atomic copy writes cannot use a policy cache.
			$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id ASC', $table, $id ) );
			if ( ! empty( $wpdb->last_error ) || ! is_array( $rows ) ) {
				return self::refuse( 503 );
			}
			$versions = array();
			$seen     = array();
			foreach ( $rows as $row ) {
				$version_id = is_object( $row ) ? self::database_id( $row->id ?? null ) : 0;
				if ( $version_id < 1 || self::database_id( $row->item_id ?? null ) !== $id || isset( $seen[ $version_id ] ) ) {
					return self::refuse( 503 );
				}
				$seen[ $version_id ] = true;
				if ( ! empty( $pins ) && ! isset( $pins[ $version_id ] ) ) {
					continue;
				}
				if ( ! self::eligible_version( $row, $item ) ) {
					if ( isset( $pins[ $version_id ] ) ) {
						return self::refuse();
					}
					continue;
				}
				$versions[] = array(
					'id'             => $version_id,
					'language_codes' => empty( $row->language_code ) ? array() : array( $row->language_code ),
					'file_type'      => $row->file_type,
					'label'          => (string) ( $row->variant_label ?? '' ),
					'reader_url'     => null,
					'download_url'   => null,
					'external_url'   => null,
				);
			}
			if ( empty( $versions ) || ( ! empty( $pins ) && count( $versions ) !== count( $pins ) ) ) {
				return self::refuse();
			}
			if ( $wpdb !== $connection || ! empty( $wpdb->last_error ) ) {
				return self::refuse( 503 );
			}
			if ( get_current_user_id() !== $actor ) {
				return self::refuse();
			}
			return array(
				'item_id'        => $id,
				'title'          => stripslashes( (string) ( $item->title ?? '' ) ),
				'language_codes' => empty( $item->language_code ) ? array() : array( $item->language_code ),
				'edition_label'  => stripslashes( (string) ( $item->date_display ?? '' ) ),
				'contributors'   => array(),
				'provenance'     => array(),
				'permalink'      => null,
				'metadata_only'  => false,
				'versions'       => $versions,
				'content_access' => 'private',
			);
		} catch ( Throwable $error ) {
			return self::refuse( 503 );
		}
	}

	/**
	 * Borrow the caller transaction to create one non-owning byte reference.
	 *
	 * @param int $course_id Target course.
	 * @param int $resource_id Persisted owned attachment.
	 * @param int $source_item_id Personal source item.
	 * @param int $source_version_id Exact ready source version.
	 * @return array{version_id:int}|WP_Error Caller rolls back every failure.
	 */
	public static function stage_copy( int $course_id, int $resource_id, int $source_item_id, int $source_version_id ): array|WP_Error {
		global $wpdb;
		$connection = $wpdb;
		try {
			$actor = (int) get_current_user_id();
			if ( $actor < 1 ) {
				return self::refuse();
			}
			if ( $wpdb !== $connection ) {
				return self::refuse( 503 );
			}
			if ( min( $course_id, $resource_id, $source_item_id, $source_version_id ) < 1 ) {
				return self::refuse();
			}
			$active = Free_Library_Transaction_State::is_active( $connection );
			if ( null === $active ) {
				return self::refuse( 503 );
			}
			if ( ! $active ) {
				return self::refuse();
			}
			$item      = self::item( $source_item_id, true );
			$admission = self::source_allowed( $item, $source_item_id );
			if ( is_wp_error( $admission ) ) {
				return $admission;
			}
			if ( ! $admission || self::database_id( $item->author_id ?? null ) !== $actor || get_current_user_id() !== $actor ) {
				return self::refuse();
			}
			if ( $wpdb !== $connection ) {
				return self::refuse( 503 );
			}
			$table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh exact-row proof and atomic copy writes cannot use a policy cache.
			$source = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $table, $source_version_id ) );
			if ( ! empty( $wpdb->last_error ) || $wpdb !== $connection ) {
				return self::refuse( 503 );
			}
			if ( get_current_user_id() !== $actor || ! self::eligible_version( $source, $item ) || self::database_id( $source->id ?? null ) !== $source_version_id ) {
				return self::refuse();
			}
			$authority = Free_Library_LMS_Authoring_Adapter::authorize_resource_copy( $course_id, $resource_id, $actor );
			if ( 'unavailable' === ( $authority['decision'] ?? null ) ) {
				return self::refuse( 503 );
			}
			if ( $wpdb !== $connection || ! empty( $wpdb->last_error ) ) {
				return self::refuse( 503 );
			}
			if ( get_current_user_id() !== $actor ) {
				return self::refuse();
			}
			if ( 'allow' !== ( $authority['decision'] ?? null ) || 'gateway' !== ( $authority['source'] ?? null )
				|| 1 !== ( $authority['contract_version'] ?? null ) || ( $authority['course_id'] ?? null ) !== $course_id
				|| ( $authority['resource_id'] ?? null ) !== $resource_id || ! empty( $wpdb->last_error ) ) {
				return self::refuse();
			}
			if ( $wpdb !== $connection || ! empty( $wpdb->last_error ) ) {
				return self::refuse( 503 );
			}
			if ( get_current_user_id() !== $actor ) {
				return self::refuse();
			}
			$toc = new Free_Library_Version_TOC_Service();
			if ( ! self::transactional_footprint( $connection, $toc ) || $wpdb !== $connection ) {
				return self::refuse( 503 );
			}
			$claim    = array(
				'contract_version'   => 1,
				'course_id'          => $course_id,
				'resource_id'        => $resource_id,
				'source_item_id'     => $source_item_id,
				'source_version_id'  => $source_version_id,
				'actor_id'           => $actor,
				'source_fingerprint' => $toc->source_fingerprint( $source ),
			);
			$metadata = array( 'lms_resource_copy_claim' => $claim );
			$copied   = json_decode( (string) ( $source->source_metadata ?? '' ), true );
			if ( is_array( $copied ) && true === ( $copied['library_private'] ?? null ) ) {
				// The copy names the same file in Drive, which only the Library hands out.
				$metadata['library_private'] = true;
			}
			$data = array();
			foreach ( array( 'file_type', 'source_type', 'source_value', 'source_hash', 'is_encrypted', 'original_filename', 'language_code', 'timeline_group' ) as $key ) {
				$data[ $key ] = $source->$key;
			}
			$data = array_merge(
				$data,
				array(
					'item_id'             => 0,
					'author_id'           => $actor,
					'source_version_id'   => $source_version_id,
					'provider_managed'    => 0,
					'readiness_status'    => 'ready',
					'version_role'        => 'main',
					'is_primary'          => 1,
					'variant_label'       => (string) ( $source->variant_label ?? '' ),
					'playback_compatible' => 0,
					'source_metadata'     => wp_json_encode( $metadata ),
					'date_created'        => current_time( 'mysql' ),
				)
			);
			if ( ! is_string( $data['source_metadata'] ) || $wpdb !== $connection || get_current_user_id() !== $actor
				|| true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return self::refuse( 503 );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh exact-row proof and atomic copy writes cannot use a policy cache.
			if ( 1 !== $wpdb->insert( $table, $data ) || ! empty( $wpdb->last_error ) ) {
				return self::refuse( 503 );
			}
			$new_id = self::database_id( $wpdb->insert_id );
			if ( $new_id < 1 || $new_id === $source_version_id ) {
				return self::refuse( 503 );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh exact-row proof and atomic copy writes cannot use a policy cache.
			$fresh = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $table, $new_id ) );
			if ( ! empty( $wpdb->last_error ) || ! is_object( $fresh ) || self::database_id( $fresh->id ?? null ) !== $new_id ) {
				return self::refuse( 503 );
			}
			foreach ( $data as $key => $value ) {
				if ( ! property_exists( $fresh, $key ) || ( null === $value ? null !== $fresh->$key : (string) $value !== (string) $fresh->$key ) ) {
					return self::refuse( 503 );
				}
			}
			$snapshot = $toc->snapshot_course_resource_copy( $source_version_id, $new_id );
			if ( is_wp_error( $snapshot ) || $wpdb !== $connection || get_current_user_id() !== $actor
				|| true !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return self::refuse( 503 );
			}
			return array( 'version_id' => $new_id );
		} catch ( Throwable $error ) {
			return self::refuse( 503 );
		}
	}

	/**
	 * Validate the finite claim without consulting the original owner's policy.
	 * Current exact-version course authority is always an additional requirement.
	 *
	 * @param mixed $version Exact canonical ready version.
	 * @param int   $course_id Explicit working course.
	 * @return array<string,mixed>|null
	 */
	public static function working_claim( $version, int $course_id ): ?array {
		if ( ! is_object( $version ) || $course_id < 1 || ! in_array( $version->item_id ?? null, array( 0, '0' ), true )
			|| ! property_exists( $version, 'source_version_id' ) || 'ready' !== ( $version->readiness_status ?? null ) || 'main' !== ( $version->version_role ?? null )
			|| ! in_array( $version->provider_managed ?? null, array( 0, 1, '0', '1' ), true )
			|| ( null !== ( $version->source_version_id ?? null ) && ! in_array( $version->source_version_id, array( 0, '0' ), true ) && self::database_id( $version->source_version_id ) < 1 ) ) {
			return null;
		}
		$metadata = json_decode( (string) ( $version->source_metadata ?? '' ), true );
		$claim    = is_array( $metadata ) ? ( $metadata['lms_resource_copy_claim'] ?? null ) : null;
		$keys     = array( 'contract_version', 'course_id', 'resource_id', 'source_item_id', 'source_version_id', 'actor_id', 'source_fingerprint' );
		if ( ! is_array( $claim ) || count( $claim ) !== count( $keys ) || array_diff( $keys, array_keys( $claim ) )
			|| 1 !== $claim['contract_version'] || $course_id !== $claim['course_id'] ) {
			return null;
		}
		foreach ( array( 'course_id', 'resource_id', 'source_item_id', 'source_version_id', 'actor_id' ) as $key ) {
			if ( ! is_int( $claim[ $key ] ) || $claim[ $key ] < 1 ) {
				return null;
			}
		}
		if ( ! is_string( $claim['source_fingerprint'] ) || ! preg_match( '/^[a-f0-9]{64}$/D', $claim['source_fingerprint'] )
			|| self::database_id( $version->author_id ?? null ) !== $claim['actor_id']
			|| self::database_id( $version->id ?? null ) < 1 || self::database_id( $version->id ) === $claim['source_version_id'] ) {
			return null;
		}
		foreach ( array( 'lms_upload_claim', 'lms_claim', 'provider_claim', 'mcp_private_import' ) as $key ) {
			if ( array_key_exists( $key, $metadata ) ) {
				return null;
			}
		}
		$identity     = clone $version;
		$identity->id = $claim['source_version_id'];
		if ( ! hash_equals( $claim['source_fingerprint'], ( new Free_Library_Version_TOC_Service() )->source_fingerprint( $identity ) ) ) {
			return null;
		}
		return $claim;
	}

	/**
	 * Parse one exact database identifier.
	 *
	 * @param mixed $id Database identifier.
	 * @return int
	 */
	private static function database_id( $id ): int {
		if ( is_int( $id ) ) {
			return $id > 0 ? $id : 0;
		}
		if ( ! is_string( $id ) || ! preg_match( '/^[1-9][0-9]*$/D', $id ) || (string) (int) $id !== $id ) {
			return 0;
		}
		return (int) $id;
	}

	/**
	 * Read the exact source item and optionally lock it.
	 *
	 * @param int  $id Item identity.
	 * @param bool $lock Lock source.
	 * @return object|WP_Error|null
	 */
	private static function item( int $id, bool $lock = false ): ?object {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'items' );
		$row   = $lock
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh exact-row proof and atomic copy writes cannot use a policy cache.
			? $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $table, $id ) )
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh exact-row proof and atomic copy writes cannot use a policy cache.
			: $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return self::refuse( 503 );
		}
		return is_object( $row ) ? $row : null;
	}

	/**
	 * Validate the canonical source-admission envelope.
	 *
	 * @param mixed $item Canonical row.
	 * @param int   $id Exact identity.
	 * @return bool|WP_Error
	 */
	private static function source_allowed( $item, int $id ): bool|WP_Error {
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! is_object( $item ) || self::database_id( $item->id ?? null ) !== $id ) {
			return false;
		}
		$decision = Free_Library_Policy_Service::decide_item_resource_copy( $item );
		if ( 1 !== ( $decision['schema_version'] ?? null ) || 'resource.copy' !== ( $decision['operation'] ?? null )
			|| 'canonical_policy_service.item_resource_copy' !== ( $decision['authority'] ?? null )
			|| ! is_bool( $decision['allowed'] ?? null )
			|| ! in_array( $decision['reason']['code'] ?? null, array( 'item_resource_copy_allowed', 'item_resource_copy_denied' ), true ) ) {
			return self::refuse( 503 );
		}
		return true === $decision['allowed'] && 'item_resource_copy_allowed' === $decision['reason']['code'];
	}

	/**
	 * Admit a ready main PDF or EPUB without unrelated staging claims and not
	 * withdrawn from readers.
	 *
	 * @param mixed  $row Version row.
	 * @param object $item Canonical source item.
	 * @return bool
	 */
	private static function eligible_version( $row, object $item ): bool {
		$item_id = self::database_id( $item->id ?? null );
		if ( ! is_object( $row ) || self::database_id( $row->id ?? null ) < 1 || self::database_id( $row->item_id ?? null ) !== $item_id
			|| 'main' !== ( $row->version_role ?? null ) || 'ready' !== ( $row->readiness_status ?? null )
			|| ! in_array( $row->file_type ?? null, array( 'pdf', 'application/pdf', 'epub', 'application/epub+zip' ), true )
			|| ! in_array( $row->source_type ?? null, array( 'google_drive', 'local_file', 'media_library_id' ), true )
			|| ! is_string( $row->source_value ?? null ) || '' === trim( $row->source_value )
			|| in_array( strtolower( trim( $row->source_value ) ), array( '0', 'null', 'undefined' ), true )
			|| ! property_exists( $row, 'source_hash' ) || ( null !== $row->source_hash && ( ! is_string( $row->source_hash ) || ! preg_match( '/^[a-f0-9]{64}$/D', $row->source_hash ) ) )
			|| ! in_array( $row->is_encrypted ?? null, array( 0, 1, '0', '1' ), true )
			|| ! property_exists( $row, 'original_filename' ) || ( null !== $row->original_filename && ! is_string( $row->original_filename ) )
			|| ! property_exists( $row, 'language_code' ) || ( null !== $row->language_code && ! is_string( $row->language_code ) )
			|| ! is_string( $row->timeline_group ?? null )
			|| Free_Library_Version_Withdrawal::is_withdrawn( $row ) ) {
			return false;
		}
		$raw      = $row->source_metadata ?? null;
		$metadata = null === $raw || '' === $raw ? array() : ( is_string( $raw ) && str_starts_with( trim( $raw ), '{' ) ? json_decode( $raw, true ) : null );
		if ( ! is_array( $metadata ) || ( ! empty( $metadata ) && array_is_list( $metadata ) ) ) {
			return false;
		}
		foreach ( array( 'lms_claim', 'lms_upload_claim', 'lms_resource_copy_claim', 'provider_claim', 'subtitle_archive', 'lms_document_upload', 'file_trash_v1' ) as $key ) {
			if ( array_key_exists( $key, $metadata ) ) {
				return false;
			}
		}
		if ( array_key_exists( 'mcp_private_import', $metadata ) ) {
			try {
				if ( ! class_exists( 'Free_Library_MCP_Private_PDF_Import_Service' ) ) {
					require_once __DIR__ . '/class-free-library-mcp-private-pdf-import-service.php';
				}
				$method = new ReflectionMethod( 'Free_Library_MCP_Private_PDF_Import_Service', 'is_completed_resource_copy_source' );
				if ( ! $method->isPublic() || $method->isStatic() || 2 !== $method->getNumberOfParameters()
					|| 2 !== $method->getNumberOfRequiredParameters() || 'bool' !== (string) $method->getReturnType() ) {
					return false;
				}
				foreach ( $method->getParameters() as $parameter ) {
					if ( 'array' !== (string) $parameter->getType() ) {
						return false;
					}
				}
				return true === ( new Free_Library_MCP_Private_PDF_Import_Service() )->is_completed_resource_copy_source( (array) $item, (array) $row );
			} catch ( Throwable $error ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Prove the write footprint is transactional without changing its schema.
	 *
	 * @param wpdb                             $connection Captured caller connection.
	 * @param Free_Library_Version_TOC_Service $toc Canonical schema owner.
	 * @return bool
	 */
	private static function transactional_footprint( $connection, Free_Library_Version_TOC_Service $toc ): bool {
		$schema  = $toc->schema_status();
		$authors = $toc->toc_authors_schema_status();
		if ( empty( $schema['ready'] ) || ! empty( $schema['probe_failed'] ) || empty( $authors['ready'] ) || ! empty( $authors['probe_failed'] ) ) {
			return false;
		}
		$db = Free_Library_Database::instance();
		foreach ( array( 'items', 'item_versions', 'version_tocs', 'version_toc_authors' ) as $name ) {
			$table  = $db->get_table_name( $name );
			$status = $connection->get_row( $connection->prepare( 'SHOW TABLE STATUS WHERE Name = %s', $table ) );
			if ( ! empty( $connection->last_error ) || ! is_object( $status ) || ( ( (array) $status )['Name'] ?? null ) !== $table || 'InnoDB' !== ( ( (array) $status )['Engine'] ?? null ) ) {
				return false;
			}
		}
		$columns = $connection->get_results( $connection->prepare( 'SHOW COLUMNS FROM %i', $db->get_table_name( 'item_versions' ) ) );
		if ( ! empty( $connection->last_error ) || ! is_array( $columns ) ) {
			return false;
		}
		$present = array();
		foreach ( $columns as $column ) {
			if ( ! is_string( ( (array) $column )['Field'] ?? null ) ) {
				return false;
			}
			$present[] = ( (array) $column )['Field'];
		}
		return ! array_diff( array( 'id', 'item_id', 'author_id', 'file_type', 'source_type', 'source_value', 'source_hash', 'is_encrypted', 'original_filename', 'language_code', 'timeline_group', 'source_version_id', 'provider_managed', 'readiness_status', 'version_role', 'is_primary', 'variant_label', 'playback_compatible', 'source_metadata', 'date_created' ), $present );
	}

	/**
	 * Return one redacted refusal for every unavailable source/copy.
	 *
	 * @param int $status Finite HTTP status.
	 * @return WP_Error
	 */
	private static function refuse( int $status = 403 ): WP_Error {
		return new WP_Error( 'course_resource_copy_unavailable', 'The private document source is unavailable.', array( 'status' => $status ) );
	}
}
