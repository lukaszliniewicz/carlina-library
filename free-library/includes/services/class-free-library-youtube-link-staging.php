<?php
/**
 * Persist and prove externally owned YouTube links staged for LMS tracks.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/** Persists and verifies one controller-built canonical YouTube link. */
final class Free_Library_YouTube_Link_Staging {
	/**
	 * Exact version fields accepted from the authorized controller.
	 *
	 * @var list<string>
	 */
	private const VERSION_FIELDS = array(
		'item_id',
		'author_id',
		'file_type',
		'source_type',
		'source_value',
		'is_encrypted',
		'original_filename',
		'readiness_status',
		'playback_compatible',
		'provider_managed',
		'source_hash',
		'date_created',
		'version_role',
		'language_code',
		'timeline_group',
		'source_version_id',
		'source_metadata',
	);

	/**
	 * Version fields that must retain integer database semantics.
	 *
	 * @var list<string>
	 */
	private const INTEGER_FIELDS = array(
		'item_id',
		'author_id',
		'is_encrypted',
		'playback_compatible',
		'provider_managed',
		'source_version_id',
	);

	/**
	 * Insert one controller-built link and return only its exact persisted row.
	 *
	 * @param array<string, mixed> $version_data Controller-built canonical version fields.
	 * @return array<string, mixed>|WP_Error Proved row including its canonical ID, or a finite save error.
	 */
	public static function persist( array $version_data ): array|WP_Error {
		global $wpdb;

		$insert_attempted  = false;
		$suppression_state = null;

		try {
			$actor_id = get_current_user_id();
			if ( $actor_id < 1 || ! self::valid_version_data( $version_data, $actor_id ) ) {
				return self::save_error( false );
			}

			$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
			if ( '' === $versions_table ) {
				return self::save_error( false );
			}

			$fields = array();
			foreach ( self::VERSION_FIELDS as $field ) {
				$fields[ $field ] = $version_data[ $field ];
			}

			$suppression_state = $wpdb->suppress_errors( true );
			if ( ! self::autocommit_is_enabled( $wpdb ) || false !== Free_Library_Transaction_State::is_active( $wpdb ) ) {
				return self::save_error( false );
			}

			$wpdb->last_error = '';
			$wpdb->insert_id  = 0;
			$insert_attempted = true;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Persist the fixed canonical row directly so its exact result can be proved below.
			$inserted = $wpdb->insert( $versions_table, $fields );
			if ( 1 !== $inserted || ! self::has_clean_database_diagnostic( $wpdb ) ) {
				return self::save_error( true );
			}

			$version_id = self::positive_database_integer( $wpdb->insert_id );
			if ( null === $version_id ) {
				return self::save_error( true );
			}

			$row = self::read_inserted_row( $wpdb, $versions_table, $version_id );
			if ( null === $row || ! self::row_matches_input( $row, $version_id, $version_data ) ) {
				return self::save_error( true );
			}

			if ( false !== Free_Library_Transaction_State::is_active( $wpdb ) || ! self::autocommit_is_enabled( $wpdb ) ) {
				return self::save_error( true );
			}

			return $row;
		} catch ( Throwable $error ) {
			return self::save_error( $insert_attempted );
		} finally {
			if ( isset( $wpdb ) && is_object( $wpdb ) ) {
				$wpdb->last_error = '';
				if ( null !== $suppression_state ) {
					try {
						$wpdb->suppress_errors( (bool) $suppression_state );
					} catch ( Throwable $error ) {
						return self::save_error( $insert_attempted );
					}
				}
			}
		}
	}

	/**
	 * Check the controller's fixed native ready/unmanaged YouTube-link shape.
	 *
	 * @param array<string, mixed> $version_data Controller-built canonical version fields.
	 * @param int                  $actor_id     Current WordPress principal.
	 */
	private static function valid_version_data( array $version_data, int $actor_id ): bool {
		if ( count( $version_data ) !== count( self::VERSION_FIELDS ) ) {
			return false;
		}
		foreach ( self::VERSION_FIELDS as $field ) {
			if ( ! array_key_exists( $field, $version_data ) ) {
				return false;
			}
		}

		if (
			0 !== ( $version_data['item_id'] ?? null )
			|| ( $version_data['author_id'] ?? null ) !== $actor_id
			|| 'video' !== ( $version_data['file_type'] ?? null )
			|| 'youtube' !== ( $version_data['source_type'] ?? null )
			|| ! is_string( $version_data['source_value'] ?? null )
			|| ! preg_match( '/^[A-Za-z0-9_-]{11}$/D', $version_data['source_value'] )
			|| 0 !== ( $version_data['is_encrypted'] ?? null )
			|| 'ready' !== ( $version_data['readiness_status'] ?? null )
			|| 1 !== ( $version_data['playback_compatible'] ?? null )
			|| 0 !== ( $version_data['provider_managed'] ?? null )
			|| ! in_array( $version_data['version_role'] ?? null, array( 'main', 'dub' ), true )
			|| ! is_string( $version_data['original_filename'] ?? null )
			|| ! is_string( $version_data['language_code'] ?? null )
			|| ! is_string( $version_data['timeline_group'] ?? null )
			|| ! is_string( $version_data['source_hash'] ?? null )
			|| hash( 'sha256', 'youtube:' . $version_data['source_value'] ) !== $version_data['source_hash']
			|| ! is_string( $version_data['date_created'] ?? null )
			|| ! is_string( $version_data['source_metadata'] ?? null )
		) {
			return false;
		}

		$source_version_id = $version_data['source_version_id'] ?? null;
		if ( null !== $source_version_id && ( ! is_int( $source_version_id ) || $source_version_id < 1 ) ) {
			return false;
		}

		$metadata = json_decode( $version_data['source_metadata'], true );
		if ( ! is_array( $metadata ) ) {
			return false;
		}
		$claim = $metadata['lms_upload_claim'] ?? null;
		if (
			'ready' !== ( $metadata['upload_state'] ?? null )
			|| 'youtube' !== ( $metadata['provider'] ?? null )
			|| 'external_link' !== ( $metadata['provider_ownership'] ?? null )
			|| ! is_array( $claim )
			|| ! self::positive_database_integer( $claim['course_id'] ?? null )
			|| ! is_string( $claim['entity_type'] ?? null )
			|| '' === $claim['entity_type']
			|| ! self::positive_database_integer( $claim['entity_id'] ?? null )
			|| ( $claim['role'] ?? null ) !== $version_data['version_role']
			|| ( $claim['language_code'] ?? null ) !== $version_data['language_code']
			|| ( $claim['timeline_group'] ?? null ) !== $version_data['timeline_group']
			|| ( null === $source_version_id ? 0 : $source_version_id ) !== ( $claim['source_version_id'] ?? null )
			|| ! self::positive_database_integer( $claim['expected_revision'] ?? null )
			|| ( $claim['claimed_by_user_id'] ?? null ) !== $actor_id
			|| ! is_string( $claim['claimed_at_gmt'] ?? null )
			|| '' === $claim['claimed_at_gmt']
		) {
			return false;
		}

		foreach ( self::INTEGER_FIELDS as $field ) {
			if ( 'source_version_id' === $field && null === $source_version_id ) {
				continue;
			}
			if ( ! is_int( $version_data[ $field ] ) ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Read at most two uncached rows using the fixed table and exact inserted ID.
	 *
	 * @param wpdb   $wpdb Current WordPress database connection.
	 * @param string $versions_table Fixed canonical versions table.
	 * @param int    $version_id Exact inserted canonical ID.
	 * @return array<string, mixed>|null One selected row only when the read is clean and unique.
	 */
	private static function read_inserted_row( wpdb $wpdb, string $versions_table, int $version_id ): ?array {
		$wpdb->last_error = '';
		$sql              = $wpdb->prepare(
			'SELECT id, item_id, author_id, file_type, source_type, source_value, is_encrypted, original_filename,
					readiness_status, playback_compatible, provider_managed, source_hash, date_created,
					version_role, language_code, timeline_group, source_version_id, source_metadata
			 FROM %i WHERE id = %d LIMIT 2',
			$versions_table,
			$version_id
		);
		if ( ! is_string( $sql ) || '' === $sql ) {
			return null;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The fixed identifier and exact ID were prepared above; this uncached readback proves the just-inserted row.
		$rows = $wpdb->get_results( $sql, ARRAY_A );
		if ( ! self::has_clean_database_diagnostic( $wpdb ) || ! is_array( $rows ) || 1 !== count( $rows ) ) {
			return null;
		}
		return self::array_row( $rows[0] );
	}

	/**
	 * Compare every selected database field without coercing strings or NULLs.
	 *
	 * @param array<string, mixed> $row         Selected native row.
	 * @param int                  $version_id  Exact inserted canonical ID.
	 * @param array<string, mixed> $version_data Controller-built expected fields.
	 */
	private static function row_matches_input( array $row, int $version_id, array $version_data ): bool {
		if ( count( $row ) !== count( self::VERSION_FIELDS ) + 1 || self::positive_database_integer( $row['id'] ?? null ) !== $version_id ) {
			return false;
		}

		foreach ( self::VERSION_FIELDS as $field ) {
			if ( ! array_key_exists( $field, $row ) ) {
				return false;
			}
			$expected = $version_data[ $field ];
			$actual   = $row[ $field ];
			if ( in_array( $field, self::INTEGER_FIELDS, true ) ) {
				if ( null === $expected ) {
					if ( null !== $actual ) {
						return false;
					}
				} elseif ( ! is_int( $expected ) || self::nonnegative_database_integer( $actual ) !== $expected ) {
					return false;
				}
			} elseif ( ! is_string( $expected ) || ! is_string( $actual ) || $expected !== $actual ) {
				return false;
			}
		}

		return true;
	}

	/**
	 * Require the native autocommit value and a clean database diagnostic.
	 *
	 * @param wpdb $wpdb Current WordPress database connection.
	 */
	private static function autocommit_is_enabled( wpdb $wpdb ): bool {
		$wpdb->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Session state must be read directly before and after this write.
		$value = $wpdb->get_var( 'SELECT @@SESSION.autocommit' );
		return self::has_clean_database_diagnostic( $wpdb ) && self::is_native_one( $value );
	}

	/**
	 * Read the current diagnostic so an old error cannot appear clean.
	 *
	 * @param wpdb $wpdb Current WordPress database connection.
	 */
	private static function has_clean_database_diagnostic( wpdb $wpdb ): bool {
		$database_state = get_object_vars( $wpdb );
		$diagnostic     = $database_state['last_error'] ?? null;
		return is_string( $diagnostic ) && '' === $diagnostic;
	}

	/**
	 * Keep the WordPress `get_var()` string contract while admitting a native integer.
	 *
	 * @param mixed $value Native autocommit result.
	 */
	private static function is_native_one( mixed $value ): bool {
		return 1 === $value || '1' === $value;
	}

	/**
	 * Require an ARRAY_A result row even when the wpdb stub narrows the type.
	 *
	 * @param mixed $value Database result row.
	 * @return array<string, mixed>|null
	 */
	private static function array_row( mixed $value ): ?array {
		return is_array( $value ) ? $value : null;
	}

	/**
	 * Parse an integer or canonical nonnegative decimal string without coercion.
	 *
	 * @param mixed $value Native database integer or decimal string.
	 */
	private static function nonnegative_database_integer( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return 0 <= $value ? $value : null;
		}
		if ( ! is_string( $value ) || ! preg_match( '/^(?:0|[1-9][0-9]*)$/D', $value ) ) {
			return null;
		}
		$maximum = (string) PHP_INT_MAX;
		if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
			return null;
		}
		$integer = (int) $value;
		return (string) $integer === $value ? $integer : null;
	}

	/**
	 * Parse a positive native or canonical database identifier.
	 *
	 * @param mixed $value Native database identifier.
	 */
	private static function positive_database_integer( mixed $value ): ?int {
		$integer = self::nonnegative_database_integer( $value );
		return null !== $integer && $integer > 0 ? $integer : null;
	}

	/**
	 * Return a finite error without exposing SQL, metadata, or provider locators.
	 *
	 * @param bool $insert_attempted Whether an insert call was attempted.
	 */
	private static function save_error( bool $insert_attempted ): WP_Error {
		$data = array( 'status' => 500 );
		if ( $insert_attempted ) {
			$data['recovery_required'] = true;
		}
		return new WP_Error( 'library_version_save_failed', __( 'The YouTube link could not be saved as a canonical Library version.', 'free-library' ), $data );
	}
}
