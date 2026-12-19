<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Executable endpoint fixture.
/**
 * Canonical upload persistence faults through actual subtitle endpoints and files.
 *
 * @package FreeLibrary
 */
// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- The endpoint fixture owns one database subclass and its assertions.
define( 'FREE_LIBRARY_LMS_SUBTITLE_FIXTURE_ONLY', true );
require __DIR__ . '/lms-drive-subtitle-regression.php';

/** Inject one selected native result without replacing endpoint behavior. */
final class Upload_Staging_Endpoint_DB extends FL_Drive_Sub_DB {
	/**
	 * Selected finite fault.
	 *
	 * @var string
	 */
	public $fault = '';
	/**
	 * Number of selected fault injections.
	 *
	 * @var int
	 */
	public $fault_calls = 0;
	/**
	 * ID selected for one readback fault.
	 *
	 * @var int
	 */
	public $read_fault_id = 0;
	/**
	 * Actual finalization data.
	 *
	 * @var array<string,mixed>|null
	 */
	public $attempted = null;

	/**
	 * Apply the selected insert result or arm its readback fault.
	 *
	 * @param string              $table Native table name.
	 * @param array<string,mixed> $data Native insert data.
	 * @return int|false Native result.
	 */
	public function insert( $table, $data ) {
		if ( 'insert_zero' === $this->fault ) {
			++$this->fault_calls;
			++$this->item_version_insert_calls;
			return 0;
		}
		$result = parent::insert( $table, $data );
		if ( 'insert_read' === $this->fault ) {
			$this->read_fault_id = $this->insert_id;
		}
		return $result;
	}

	/**
	 * Apply a positive update while selecting one incomplete postimage.
	 *
	 * @param string              $table Native table name.
	 * @param array<string,mixed> $data Attempted finalization data.
	 * @param array<string,mixed> $where Native preimage predicates.
	 * @return int|false Native result.
	 */
	public function update( $table, $data, $where ) {
		$this->attempted = $data;
		$applied         = $data;
		if ( 'metadata_omitted' === $this->fault ) {
			unset( $applied['source_metadata'] );
			++$this->fault_calls;
		}
		$result = parent::update( $table, $applied, $where );
		if ( 'update_read' === $this->fault ) {
			$this->read_fault_id = (int) $where['id'];
		}
		return $result;
	}

	/**
	 * Fail only the required selected-row read, with a fresh diagnostic.
	 *
	 * @param string $query Native prepared SQL.
	 * @param string $output Native representation.
	 * @return array<string,mixed>|object|null Native row.
	 */
	public function get_row( $query, $output = 'OBJECT' ) {
		if ( $this->read_fault_id > 0 && str_starts_with( $query, 'SELECT id, item_id, author_id,' ) && str_contains( $query, 'WHERE id = ' . $this->read_fault_id . ' ' ) ) {
			$this->read_fault_id = 0;
			++$this->fault_calls;
			$this->last_error = 'Synthetic required upload row unavailable.';
			return null;
		}
		return parent::get_row( $query, $output );
	}
}

/**
 * Remove only the temporary root allocated by the shared fixture.
 *
 * @param string $path Owned temporary path.
 * @return void
 */
function upload_staging_remove_tree( $path ) {
	if ( ! is_dir( $path ) ) {
		return;
	}
	foreach ( scandir( $path ) as $entry ) {
		if ( '.' === $entry || '..' === $entry ) {
			continue;
		}
		$child = $path . '/' . $entry;
		if ( is_dir( $child ) ) {
			upload_staging_remove_tree( $child );
		} else {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only owned disposable fixture files.
			unlink( $child );
		}
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only the owned disposable root.
	rmdir( $path );
}

$observations = array();
$seed         = null;
try {
	foreach ( array( '', 'insert_zero', 'insert_read', 'metadata_omitted', 'update_read' ) as $fault ) {
		$srt       = "1\n00:00:00,000 --> 00:00:01,000\nHello " . ( '' === $fault ? 'healthy' : $fault ) . "\n";
		$srt_sha   = hash( 'sha256', $srt );
		$db        = new Upload_Staging_Endpoint_DB();
		$db->fault = str_starts_with( $fault, 'insert_' ) ? $fault : '';
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The isolated fixture installs its own database double.
		$GLOBALS['wpdb']                                  = $db;
		$GLOBALS['fl_options']                            = array( 'free_library_google_drive_folder_id' => 'folder-1' );
		Free_Library_Google_Drive_API::$next_resumable_id = 'drive-staging-' . ( '' === $fault ? 'healthy' : $fault );
		if ( 'insert_zero' === $fault ) {
			$old_metadata                                  = json_decode( $seed['source_metadata'], true );
			$old_metadata['lms_upload_claim']['course_id'] = 42;
			$old_row                                       = $seed;
			$old_row['id']                                 = 9072;
			$old_row['source_metadata']                    = wp_json_encode( $old_metadata );
			$db->versions[9072]                            = $old_row;
			$db->insert_id                                 = 9072;
		}
		$before      = $db->versions;
		$deleted     = Free_Library_Google_Drive_API::$deleted;
		$provider_id = Free_Library_Google_Drive_API::$next_resumable_id;
		Free_Library_Google_Drive_API::$files[ $provider_id ] = array(
			'name'    => 'persistence.srt',
			'mime'    => 'application/x-subrip',
			'size'    => strlen( $srt ),
			'trashed' => false,
			'bytes'   => $srt,
		);
		$start           = $controller->get_gdrive_upload_url(
			new FL_Drive_Sub_Request(
				array_merge(
					$lms_params,
					array(
						'file_name'         => 'persistence.srt',
						'file_type'         => 'application/x-subrip',
						'file_size'         => strlen( $srt ),
						'expected_sha256'   => $srt_sha,
						'expected_revision' => 40,
					)
				)
			)
		);
		$payload         = $start instanceof WP_REST_Response ? $start->get_data() : array();
		$staged_identity = (int) ( $payload['staged_file_id'] ?? $db->insert_id );
		$pending         = $db->versions[ $staged_identity ] ?? null;

		$result = null;
		$replay = null;
		if ( $start instanceof WP_REST_Response ) {
			$seed      = $pending;
			$db->fault = $fault;
			$params    = array_merge(
				$lms_params,
				array(
					'gdrive_id'         => $provider_id,
					'staged_file_id'    => $staged_identity,
					'expected_revision' => 41,
				)
			);
			$result    = $controller->process_gdrive_file( new FL_Drive_Sub_Request( $params ) );
			if ( '' === $fault && $result instanceof WP_REST_Response ) {
				$params['expected_revision'] = 42;
				$replay                      = $controller->process_gdrive_file( new FL_Drive_Sub_Request( $params ) );
			}
		}
		$row            = $db->versions[ $staged_identity ] ?? null;
		$attempted      = $db->attempted;
		$metadata       = is_array( $attempted ) ? json_decode( $attempted['source_metadata'], true ) : null;
		$archive        = $metadata['subtitle_archive']['canonical_drive_id'] ?? null;
		$local_path     = is_array( $attempted ) ? ( new Free_Library_Local_Storage() )->get_readable_path( $attempted['source_value'] ) : null;
		$bytes_ok       = is_string( $local_path ) && is_file( $local_path ) && hash_equals( $attempted['source_hash'], hash_file( 'sha256', $local_path ) );
		$observations[] = compact( 'fault', 'start', 'payload', 'pending', 'result', 'replay', 'row', 'attempted', 'metadata', 'bytes_ok' ) + array(
			'declared_sha'  => $srt_sha,
			'fault_calls'   => $db->fault_calls,
			'before'        => $before,
			'after'         => $db->versions,
			'provider_kept' => isset( Free_Library_Google_Drive_API::$files[ $provider_id ] ),
			'archive_kept'  => is_string( $archive ) && isset( Free_Library_Google_Drive_API::$files[ $archive ] ),
			'no_deletes'    => Free_Library_Google_Drive_API::$deleted === $deleted,
		);
	}
} finally {
	// Capture all evidence before cleanup; no assertion can strand the owned root.
	upload_staging_remove_tree( $root );
}
foreach ( $observations as $observation ) {
	$fault = $observation['fault'];
	drv_sub_assert( $observation['provider_kept'] && $observation['no_deletes'], 'Every outcome retains its original provider object.' );
	if ( str_starts_with( $fault, 'insert_' ) ) {
		$endpoint_error = $observation['start'];
		drv_sub_assert( is_wp_error( $endpoint_error ) && 'library_version_save_failed' === $endpoint_error->get_error_code() && 500 === $endpoint_error->get_error_data()['status'], 'Unproved creation preserves the finite 500.' );
		drv_sub_assert( 1 === $observation['fault_calls'] && array() === $observation['payload'], 'The selected creation fault fires once without adopting an identity.' );
		if ( 'insert_zero' === $fault ) {
			drv_sub_assert( $observation['before'] === $observation['after'], 'Zero insert with stale ID cannot adopt or alter another course row.' );
		} else {
			drv_sub_assert( 1 === count( $observation['after'] ) && 'pending' === $observation['row']['readiness_status'], 'A persisted but unreadable creator row remains available for reconciliation.' );
		}
		continue;
	}
	drv_sub_assert( $observation['start'] instanceof WP_REST_Response && 19 === (int) $observation['pending']['author_id'], 'Completion begins with a canonical actor-owned stage.' );
	$pending_metadata = json_decode( $observation['pending']['source_metadata'], true );
	$pending_claim    = $pending_metadata['lms_upload_claim'];
	drv_sub_assert( 41 === $pending_claim['course_id'] && 'attachment' === $pending_claim['entity_type'] && 31 === $pending_claim['entity_id'] && 19 === $pending_claim['claimed_by_user_id'] && 40 === $pending_claim['expected_revision'] && 'subtitle' === $pending_claim['role'] && 'en' === $pending_claim['language_code'] && 'original' === $pending_claim['timeline_group'], 'The R40 stage retains the complete authorized subtitle tuple.' );
	drv_sub_assert( is_array( $observation['attempted'] ), 'Completion must reach finalization: ' . ( is_wp_error( $observation['result'] ) ? $observation['result']->get_error_code() : $fault ) );
	$expected = array_merge( $observation['pending'], $observation['attempted'] );
	if ( 'metadata_omitted' === $fault ) {
		$expected['source_metadata'] = $observation['pending']['source_metadata'];
		drv_sub_assert( $observation['attempted']['source_metadata'] !== $expected['source_metadata'], 'The positive update omits the actual intended complete metadata.' );
	}
	drv_sub_assert( $expected === $observation['row'], 'Every attempted nonmetadata field and the selected metadata postimage are retained exactly.' );
	drv_sub_assert( $observation['bytes_ok'] && $observation['archive_kept'], 'The actual canonical bytes and archive survive the endpoint return.' );
	if ( '' === $fault ) {
		drv_sub_assert( $observation['result'] instanceof WP_REST_Response && $observation['replay'] instanceof WP_REST_Response, 'Healthy completion and advanced replay both return canonical responses.' );
		$data   = $observation['result']->get_data();
		$replay = $observation['replay']->get_data();
		drv_sub_assert( 0 === $observation['fault_calls'] && $data['file_id'] === $data['library_version_id'] && $data['file_id'] === $replay['file_id'] && $replay['idempotent_replay'], 'Healthy creation, completion and advanced revision replay share one proved canonical identity.' );
		drv_sub_assert( 'ready' === $observation['metadata']['upload_state'] && 41 === $observation['metadata']['lms_upload_claim']['course_id'] && hash_equals( $observation['declared_sha'], $observation['metadata']['subtitle_archive']['original_sha256'] ), 'Healthy completion persists ready metadata and its exact course claim.' );
	} else {
		$endpoint_error = $observation['result'];
		drv_sub_assert( 1 === $observation['fault_calls'] && is_wp_error( $endpoint_error ) && 'library_version_save_failed' === $endpoint_error->get_error_code() && 'The subtitle could not be committed to its canonical Library version.' === $endpoint_error->get_error_message() && array( 'status' => 500 ) === $endpoint_error->get_error_data(), 'An incomplete positive update fires once and retains the exact subtitle 500.' );
	}
}
echo "Upload staging persistence endpoint regression passed.\n";
