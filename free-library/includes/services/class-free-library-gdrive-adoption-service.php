<?php
/**
 * Existing Drive object adoption under the captured upload context.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Own Drive ancestry, reservation, replay and failed-adoption cleanup.
 *
 * The controller retains LMS preflight and request/processing transport. Shared
 * claim and persistence helpers remain controller-owned fixed callbacks.
 */
class Free_Library_GDrive_Adoption_Service {
	/**
	 * Controller-owned callbacks validated at construction.
	 *
	 * @var array<string, callable>
	 */
	private $callbacks;

	/**
	 * Construct the lifecycle with the controller's fixed internal helpers.
	 *
	 * @param array<string, mixed> $callbacks Named controller callbacks required by this lifecycle.
	 * @throws InvalidArgumentException When a required callback is missing or unexpected.
	 */
	public function __construct( array $callbacks ) {
		$required = array(
			'gdrive_adoption_error',
			'upload_database_diagnostic_is_clean',
			'gdrive_adoption_size',
			'lms_version_fields',
			'lms_claim_metadata',
			'assert_staging_capacity',
		);
		if ( array_diff( $required, array_keys( $callbacks ) ) || array_diff( array_keys( $callbacks ), $required ) ) {
			throw new InvalidArgumentException( 'The Drive adoption service requires its exact internal callback set.' );
		}
		$validated_callbacks = array();
		foreach ( $required as $name ) {
			$callback = $callbacks[ $name ];
			if ( ! is_callable( $callback ) ) {
				throw new InvalidArgumentException( 'A Drive adoption service callback is unavailable.' );
			}
			$validated_callbacks[ $name ] = $callback;
		}
		$this->callbacks = $validated_callbacks;
	}

	/**
	 * The named lock of one Drive file, held while it is adopted or deleted.
	 *
	 * @param string $gdrive_id Drive file identifier.
	 */
	public static function lock_name( string $gdrive_id ): string {
		return 'free_library_gdrive_adopt_' . substr( hash( 'sha256', $gdrive_id ), 0, 32 );
	}

	/**
	 * Adopt the exact Drive object through the existing upload processing owner.
	 *
	 * @param string                                  $gdrive_id Sanitized provider object identifier.
	 * @param array<string,mixed>                     $lms_context Checked LMS upload context.
	 * @param wpdb                                    $adoption_database Original captured database port.
	 * @param int                                     $current_user_id Original WordPress actor identifier.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload identity context.
	 * @param callable(int,string):void               $prepare_processing Original request preparation callback.
	 * @param callable():mixed                        $process Raw existing processor callback.
	 * @return WP_REST_Response|WP_Error Original processor response or adoption refusal.
	 */
	public function adopt( $gdrive_id, $lms_context, $adoption_database, $current_user_id, Free_Library_Upload_Version_Persistence $staging, callable $prepare_processing, callable $process ) {
		$gdrive_api        = null;
		$lock_acquired     = false;
		$staged_id         = 0;
		$cleanup_attempted = false;

		try {
			$gdrive_api = Free_Library_Google_Drive_API::instance();
			if ( ! $gdrive_api->is_authorized() ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}

			if ( ! $staging->is_current() ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			$lock_acquired = $this->acquire_gdrive_adoption_lock( $gdrive_id, $adoption_database, $staging );
			if ( is_wp_error( $lock_acquired ) ) {
				return $lock_acquired;
			}

			if ( ! $this->upload_database_diagnostic_is_clean( $adoption_database ) || ! $staging->is_current() || ! $this->upload_database_diagnostic_is_clean( $adoption_database ) ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}

			$details = $gdrive_api->get_file_details( $gdrive_id, 'id,name,mimeType,size,trashed,parents' );
			if ( ! $staging->is_current() ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			if ( is_wp_error( $details ) || ! $this->is_gdrive_adoption_file_shape( $details ) ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			if ( $gdrive_id !== (string) $details->getId() ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			if ( $details->getTrashed() ) {
				return new WP_Error( 'gdrive_file_trashed', 'The selected Google Drive file is in the trash.', array( 'status' => 409 ) );
			}

			$mime_type = (string) $details->getMimeType();
			if ( 'application/vnd.google-apps.folder' === $mime_type ) {
				return new WP_Error( 'gdrive_file_required', 'Select a Google Drive file rather than a folder.', array( 'status' => 422 ) );
			}
			if ( 0 === strpos( strtolower( $mime_type ), 'application/vnd.google-apps.' ) ) {
				return new WP_Error( 'gdrive_native_file_unsupported', 'Google-native Drive objects require an explicit export workflow.', array( 'status' => 422 ) );
			}

			if ( ! $staging->is_current() ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			$scope = $this->assert_gdrive_adoption_scope( $gdrive_api, $details );
			if ( is_wp_error( $scope ) ) {
				return $scope;
			}

			if ( ! $staging->is_current() ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			$file_size = call_user_func( $this->callbacks['gdrive_adoption_size'], $details );
			if ( is_wp_error( $file_size ) ) {
				return $file_size;
			}
			if ( ! $staging->is_current() ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			try {
				$maximum_size = max( 1, (int) apply_filters( 'free_library_max_provider_upload_bytes', 2 * GB_IN_BYTES, $mime_type ) );
			} catch ( Throwable $error ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			if ( $file_size > $maximum_size ) {
				return new WP_Error(
					'upload_size_limit',
					'The selected Drive file exceeds the configured provider upload limit.',
					array(
						'status'        => 413,
						'maximum_bytes' => $maximum_size,
					)
				);
			}

			if ( ! $staging->is_current() ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			$versions_table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
			$existing       = $this->find_gdrive_adoption_rows( $versions_table, $gdrive_id, $adoption_database, $staging );
			if ( is_wp_error( $existing ) ) {
				return $existing;
			}
			if ( count( $existing ) > 1 ) {
				return new WP_Error( 'gdrive_adoption_conflict', 'The selected Drive file already has more than one Library adoption record.', array( 'status' => 409 ) );
			}

			if ( $existing ) {
				$existing = $existing[0];
				if ( ! $this->is_replayable_gdrive_adoption_row( $existing, $gdrive_id, $lms_context, $current_user_id ) ) {
					return new WP_Error( 'gdrive_adoption_conflict', 'The selected Drive file is already claimed by another Library record.', array( 'status' => 409 ) );
				}
				$staged_id = (int) $existing['id'];
			} else {
				$original_filename = sanitize_file_name( (string) $details->getName() );
				if ( '' === $original_filename ) {
					$original_filename = 'file';
				}
				$ext                             = strtolower( pathinfo( $original_filename, PATHINFO_EXTENSION ) );
				$ext                             = $ext ? $ext : 'file';
				$metadata                        = array(
					'upload_state' => 'pending',
					'provider'     => 'google_drive',
					'ingest_mode'  => 'adopt_existing',
				);
				$version_data                    = array(
					'item_id'           => 0,
					'author_id'         => $current_user_id,
					'file_type'         => $ext,
					'source_type'       => 'google_drive',
					'source_value'      => $gdrive_id,
					'is_encrypted'      => 0,
					'original_filename' => $original_filename,
					// Do not deletion-own the caller's source until processing has
					// successfully promoted this exact staged version.
					'provider_managed'  => 0,
					'readiness_status'  => 'pending',
					'source_hash'       => hash( 'sha256', 'google_drive:' . $gdrive_id ),
					'date_created'      => current_time( 'mysql' ),
				);
				$version_data                    = array_merge( $version_data, call_user_func( $this->callbacks['lms_version_fields'], $lms_context ) );
				$version_data['source_metadata'] = call_user_func( $this->callbacks['lms_claim_metadata'], $lms_context, $metadata );

				try {
					$capacity = call_user_func( $this->callbacks['assert_staging_capacity'], $adoption_database, $staging );
				} catch ( Throwable $error ) {
					return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
				}
				if ( ! $this->upload_database_diagnostic_is_clean( $adoption_database ) || ! $staging->is_current() || ! $this->upload_database_diagnostic_is_clean( $adoption_database ) ) {
					return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
				}
				if ( is_wp_error( $capacity ) ) {
					if ( 'staged_upload_capacity_unavailable' === $capacity->get_error_code() ) {
						return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
					}
					return $capacity;
				}
				// Somebody else's file: the Library must never delete it (ADR-0199). One it made earlier stays its own.
				if ( class_exists( 'Free_Library_Stored_Files_Table' ) ) {
					Free_Library_Stored_Files_Table::note_origin( 'google_drive', (string) $gdrive_id, 'adopted' );
				}
				$staged_row = $staging->insert( $version_data );
				if ( null === $staged_row ) {
					return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
				}
				$staged_id = (int) $staged_row['id'];
			}

			if ( ! $staging->is_current() ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}

			$prepare_processing( $staged_id, $gdrive_id );

			try {
				if ( ! $staging->is_current() ) {
					return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
				}
				$result = $process();
			} catch ( Throwable $error ) {
				$cleanup_attempted = true;
				$this->cleanup_failed_gdrive_adoption( $versions_table, $staged_id, $gdrive_id, $current_user_id, $adoption_database, $staging );
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_processing_failed', 502 );
			}
			if ( ! $staging->is_current() ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			if ( is_wp_error( $result ) || ! $result instanceof WP_REST_Response ) {
				$cleanup_attempted = true;
				$this->cleanup_failed_gdrive_adoption( $versions_table, $staged_id, $gdrive_id, $current_user_id, $adoption_database, $staging );
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_processing_failed', 502 );
			}

			return $result;
		} catch ( Throwable $error ) {
			if ( $staged_id > 0 && $gdrive_api && ! $cleanup_attempted && $staging->is_current() ) {
				$this->cleanup_failed_gdrive_adoption( Free_Library_Database::instance()->get_table_name( 'item_versions' ), $staged_id, $gdrive_id, $current_user_id, $adoption_database, $staging );
			}
			return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
		} finally {
			if ( true === $lock_acquired ) {
				$this->release_gdrive_adoption_lock( $gdrive_id, $adoption_database );
			}
		}
	}

	/**
	 * Serialize all reservations and processing for one exact external object.
	 *
	 * @param mixed                                   $gdrive_id Raw provider object identity.
	 * @param wpdb                                    $database Original captured database port.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload identity context.
	 * @return true|WP_Error Acquired lock or finite refusal.
	 */
	private function acquire_gdrive_adoption_lock( $gdrive_id, $database, Free_Library_Upload_Version_Persistence $staging ) {
		if ( ! $staging->is_current() ) {
			return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
		}
		$lock_name = self::lock_name( (string) $gdrive_id );
		$sql       = $database->prepare( 'SELECT GET_LOCK(%s, %d)', $lock_name, 2 );
		if ( ! $staging->is_current() ) {
			return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed lock query prepared immediately above.
		$locked = $database->get_var( $sql );
		if ( '1' !== (string) $locked ) {
			return new WP_Error( 'gdrive_adoption_busy', 'The existing Drive file is currently being adopted. Please retry.', array( 'status' => 503 ) );
		}

		// The caller must record the acquired original-connection lock before
		// checking context again, so drift cannot skip its exact release.
		return true;
	}

	/**
	 * Release the current connection's reservation for one provider object.
	 *
	 * @param mixed $gdrive_id Raw provider object identity.
	 * @param wpdb  $database Original captured database port.
	 * @return void
	 */
	private function release_gdrive_adoption_lock( $gdrive_id, $database ) {
		$lock_name = self::lock_name( (string) $gdrive_id );
		try {
			$database->get_var( $database->prepare( 'SELECT RELEASE_LOCK(%s)', $lock_name ) );
		} catch ( Throwable $error ) {
			// The reservation is connection-scoped. Never replace a safe route
			// result with provider/database detail from best-effort release.
			return;
		}
	}

	/**
	 * Read at most two rows so an old duplicate is never silently selected.
	 *
	 * @param string                                  $versions_table Current canonical version table.
	 * @param mixed                                   $gdrive_id Raw provider object identity.
	 * @param wpdb                                    $database Original captured database port.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload identity context.
	 * @return list<array<string,mixed>>|WP_Error Normalized raw rows or a finite refusal.
	 */
	private function find_gdrive_adoption_rows( $versions_table, $gdrive_id, $database, Free_Library_Upload_Version_Persistence $staging ) {
		if ( ! $staging->is_current() ) {
			return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
		}
		$sql = $database->prepare(
			"SELECT id, item_id, author_id, source_type, source_value, provider_managed, readiness_status, source_metadata
             FROM {$versions_table} WHERE source_type = 'google_drive' AND source_value = %s ORDER BY id ASC LIMIT 2", // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; the Drive ID remains a prepared value.
			(string) $gdrive_id
		);
		if ( ! $staging->is_current() ) {
			return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed adoption lookup prepared immediately above.
		$rows = $database->get_results( $sql, ARRAY_A );
		if ( ! $this->upload_database_diagnostic_is_clean( $database ) || ! $staging->is_current() || ! $this->upload_database_diagnostic_is_clean( $database ) || ! is_array( $rows ) ) {
			return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
		}

		return $this->normalize_gdrive_adoption_rows( $rows );
	}

	/**
	 * Admit the native port's row envelope without trusting a stub's narrower row type.
	 *
	 * @param mixed $rows Observed database rows, including malformed port results.
	 * @return list<array<string,mixed>>|WP_Error Normalized rows or a finite refusal.
	 */
	private function normalize_gdrive_adoption_rows( mixed $rows ) {
		if ( ! is_array( $rows ) ) {
			return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
		}
		$normalized = array();
		foreach ( $rows as $row ) {
			if ( is_object( $row ) ) {
				$row = get_object_vars( $row );
			}
			if ( ! is_array( $row ) || empty( $row['id'] ) ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			$normalized[] = $row;
		}
		return $normalized;
	}

	/**
	 * Check whether a raw row is the exact pending adoption for this actor and context.
	 *
	 * @param mixed               $row Raw staged database row.
	 * @param mixed               $gdrive_id Raw provider object identity.
	 * @param array<string,mixed> $lms_context Checked LMS upload context.
	 * @param int                 $current_user_id Current WordPress user ID.
	 * @return bool Whether the row proves the exact replayable claim.
	 */
	private function is_replayable_gdrive_adoption_row( $row, $gdrive_id, $lms_context, $current_user_id ) {
		return is_array( $row )
			&& 0 === (int) ( $row['item_id'] ?? -1 )
			&& (int) ( $row['author_id'] ?? 0 ) === (int) $current_user_id
			&& 'google_drive' === (string) ( $row['source_type'] ?? '' )
			&& hash_equals( (string) $gdrive_id, (string) ( $row['source_value'] ?? '' ) )
			&& 0 === (int) ( $row['provider_managed'] ?? 1 )
			&& 'pending' === (string) ( $row['readiness_status'] ?? '' )
			&& $this->gdrive_adoption_claim_matches( $row['source_metadata'] ?? '', $lms_context );
	}

	/**
	 * Compare decoded retained claim fields against the checked upload context.
	 *
	 * @param mixed               $metadata Raw stored source metadata.
	 * @param array<string,mixed> $context Checked LMS upload context.
	 * @return bool Whether the retained claim matches every consumed field.
	 */
	private function gdrive_adoption_claim_matches( $metadata, $context ) {
		$metadata = json_decode( (string) $metadata, true );
		$claim    = is_array( $metadata ) && isset( $metadata['lms_upload_claim'] ) && is_array( $metadata['lms_upload_claim'] )
			? $metadata['lms_upload_claim']
			: array();
		return is_array( $metadata )
			&& 'google_drive' === (string) ( $metadata['provider'] ?? '' )
			&& 'adopt_existing' === (string) ( $metadata['ingest_mode'] ?? '' )
			&& 'pending' === (string) ( $metadata['upload_state'] ?? '' )
			&& (int) ( $claim['course_id'] ?? 0 ) === (int) ( $context['course_id'] ?? 0 )
			&& (string) ( $claim['entity_type'] ?? '' ) === (string) ( $context['entity_type'] ?? '' )
			&& (int) ( $claim['entity_id'] ?? 0 ) === (int) ( $context['entity_id'] ?? 0 )
			&& (string) ( $claim['role'] ?? '' ) === (string) ( $context['role'] ?? '' )
			&& (string) ( $claim['language_code'] ?? '' ) === (string) ( $context['language_code'] ?? '' )
			&& (string) ( $claim['timeline_group'] ?? '' ) === (string) ( $context['timeline_group'] ?? '' )
			&& (int) ( $claim['source_version_id'] ?? 0 ) === (int) ( $context['source_version_id'] ?? 0 )
			&& (int) ( $claim['expected_revision'] ?? 0 ) === (int) ( $context['expected_revision'] ?? 0 );
	}

	/**
	 * Delete only the exact pending, unmanaged row created by this adoption attempt.
	 *
	 * @param string                                  $versions_table Current canonical version table.
	 * @param int                                     $staged_id Exact staged version identifier.
	 * @param mixed                                   $gdrive_id Raw provider object identity.
	 * @param int                                     $current_user_id Current WordPress user ID.
	 * @param wpdb                                    $database Original captured database port.
	 * @param Free_Library_Upload_Version_Persistence $staging Original upload identity context.
	 * @return bool Whether deletion or checked absence is proved.
	 */
	private function cleanup_failed_gdrive_adoption( $versions_table, $staged_id, $gdrive_id, $current_user_id, $database, Free_Library_Upload_Version_Persistence $staging ) {
		if ( ! $staging->is_current() ) {
			return false;
		}
        // phpcs:disable WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; row identity values remain prepared.
		$delete_sql = $database->prepare(
			"DELETE FROM {$versions_table}
             WHERE id = %d AND item_id = 0 AND author_id = %d AND source_type = 'google_drive'
            AND source_value = %s AND provider_managed = 0 AND readiness_status = 'pending'",
			(int) $staged_id,
			(int) $current_user_id,
			(string) $gdrive_id
		);
		if ( ! $staging->is_current() ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Exact pending unmanaged identity prepared above.
		$deleted = $database->query( $delete_sql );
		if ( ! $this->upload_database_diagnostic_is_clean( $database ) || ! $staging->is_current() || ! $this->upload_database_diagnostic_is_clean( $database ) || false === $deleted ) {
			return false;
		}

		$remaining_sql = $database->prepare(
			"SELECT id FROM {$versions_table}
             WHERE id = %d AND item_id = 0 AND author_id = %d AND source_type = 'google_drive'
            AND source_value = %s AND provider_managed = 0 AND readiness_status = 'pending' LIMIT 1",
			(int) $staged_id,
			(int) $current_user_id,
			(string) $gdrive_id
		);
		if ( ! $staging->is_current() ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Exact pending unmanaged identity prepared above.
		$remaining = $database->get_row( $remaining_sql );
        // phpcs:enable WordPress.DB.PreparedSQL.InterpolatedNotPrepared
		if ( ! $this->upload_database_diagnostic_is_clean( $database ) || ! $staging->is_current() || ! $this->upload_database_diagnostic_is_clean( $database ) ) {
			return false;
		}
		return ! $remaining;
	}

	/**
	 * Check the provider methods and parent list consumed for adoption.
	 *
	 * @param mixed $details Raw provider result.
	 * @return bool Whether the consumed file shape is present.
	 */
	private function is_gdrive_adoption_file_shape( $details ) {
		return is_object( $details )
			&& method_exists( $details, 'getId' )
			&& method_exists( $details, 'getName' )
			&& method_exists( $details, 'getMimeType' )
			&& method_exists( $details, 'getSize' )
			&& method_exists( $details, 'getTrashed' )
			&& method_exists( $details, 'getParents' )
			&& '' !== trim( (string) $details->getId() )
			&& is_array( $details->getParents() );
	}

	/**
	 * Check the provider methods and parent list consumed for scope proof.
	 *
	 * @param mixed $details Raw provider result.
	 * @return bool Whether the consumed parent shape is present.
	 */
	private function gdrive_adoption_parent_shape( $details ) {
		return is_object( $details )
			&& method_exists( $details, 'getId' )
			&& method_exists( $details, 'getMimeType' )
			&& method_exists( $details, 'getTrashed' )
			&& method_exists( $details, 'getParents' )
			&& '' !== trim( (string) $details->getId() )
			&& is_array( $details->getParents() );
	}

	/**
	 * Prove bounded ancestor containment under the configured upload root.
	 * Drive IDs are not paths, so every uncertain provider response fails closed.
	 *
	 * @param mixed $gdrive_api Current provider adapter.
	 * @param mixed $details Checked provider file result.
	 * @return true|WP_Error Containment proof or finite refusal.
	 */
	private function assert_gdrive_adoption_scope( $gdrive_api, $details ) {
		$root_id = trim( (string) get_option( 'free_library_google_drive_folder_id' ) );
		if ( '' === $root_id || ! preg_match( '/^[A-Za-z0-9_-]+$/', $root_id ) ) {
			return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
		}

		$queue = array();
		foreach ( $details->getParents() as $parent_id ) {
			if ( ! is_scalar( $parent_id ) || '' === trim( (string) $parent_id ) ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			$queue[] = array(
				'id'    => (string) $parent_id,
				'depth' => 1,
			);
		}
		$visited = array();
		$nodes   = 0;
		while ( $queue ) {
			$candidate = array_shift( $queue );
			$parent_id = $candidate['id'];
			$depth     = (int) $candidate['depth'];
			if ( isset( $visited[ $parent_id ] ) ) {
				continue;
			}
			$visited[ $parent_id ] = true;
			if ( ++$nodes > 32 || $depth > 32 ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}

			try {
				$parent = $gdrive_api->get_file_details( $parent_id, 'id,mimeType,trashed,parents' );
			} catch ( Throwable $error ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			if ( is_wp_error( $parent ) || ! $this->gdrive_adoption_parent_shape( $parent ) ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			if ( $parent_id !== (string) $parent->getId() ) {
				return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
			}
			if ( $parent->getTrashed() ) {
				return new WP_Error( 'gdrive_adoption_scope_denied', 'The selected Drive file is outside the configured Library folder.', array( 'status' => 403 ) );
			}
			if ( 'application/vnd.google-apps.folder' !== (string) $parent->getMimeType() ) {
				return new WP_Error( 'gdrive_adoption_scope_denied', 'The selected Drive file is outside the configured Library folder.', array( 'status' => 403 ) );
			}
			if ( $parent_id === $root_id ) {
				return true;
			}
			foreach ( $parent->getParents() as $ancestor_id ) {
				if ( ! is_scalar( $ancestor_id ) || '' === trim( (string) $ancestor_id ) ) {
					return call_user_func( $this->callbacks['gdrive_adoption_error'], 'gdrive_adoption_unavailable', 503 );
				}
				$queue[] = array(
					'id'    => (string) $ancestor_id,
					'depth' => $depth + 1,
				);
			}
		}

		return new WP_Error( 'gdrive_adoption_scope_denied', 'The selected Drive file is outside the configured Library folder.', array( 'status' => 403 ) );
	}

	/**
	 * Observe a fresh typed diagnostic on the explicitly captured database port.
	 *
	 * @param wpdb $database Original database port.
	 * @return bool Whether this observed diagnostic is an exactly empty string.
	 * @phpstan-impure
	 */
	private function upload_database_diagnostic_is_clean( $database ): bool {
		return call_user_func( $this->callbacks['upload_database_diagnostic_is_clean'], $database );
	}
}
