<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName, WordPress.Files.FileName.NotHyphenatedLowercase -- Executable fixture contains a provider double.
/**
 * Primary caption selection and worker bounds using the disposable saga protocol.
 *
 * @package FreeLibrary
 */
require __DIR__ . '/lms-projection-deferred-captions.test.php';

foreach ( array( 4, 5 ) as $count ) {
	$db                      = $reset_coordination();
	$languages               = array_slice( array( 'en', 'de', 'ja', 'pl', 'fr' ), 0, $count );
	$payload                 = $base_payload;
	$payload['media_tracks'] = array();
	$db->lang_map            = array_combine( $languages, $languages );
	foreach ( $languages as $index => $language ) {
		$video                     = 101 + $index;
		$subtitle                  = 201 + $index;
		$db->versions[ $video ]    = array(
			'id'               => $video,
			'item_id'          => 70,
			'source_type'      => 'youtube',
			'source_value'     => 'video-' . $language,
			'version_role'     => $index ? 'dub' : 'main',
			'language_code'    => $language,
			'readiness_status' => 'ready',
		);
		$db->versions[ $subtitle ] = array(
			'id'               => $subtitle,
			'item_id'          => 70,
			'source_type'      => 'local_file',
			'source_value'     => 'subtitle-' . $language,
			'version_role'     => 'subtitle',
			'language_code'    => $language,
			'timeline_group'   => 'original',
			'readiness_status' => 'ready',
			'source_hash'      => $hash_en,
		);
		foreach ( array( array( $video, $index ? 'dub' : 'main' ), array( $subtitle, 'subtitle' ) ) as [ $version_id, $track_role ] ) {
			$payload['media_tracks'][] = array(
				'id'               => $version_id,
				'entity_type'      => 'course',
				'entity_id'        => 9,
				'role'             => $track_role,
				'language_code'    => $language,
				'timeline_group'   => 'original',
				'readiness_status' => 'ready',
				'sources'          => array(
					array(
						'library_version_id' => $version_id,
						'provider'           => 'subtitle' === $track_role ? 'library' : 'youtube',
						'readiness_status'   => 'ready',
						'source_hash'        => $hash_en,
					),
				),
			);
		}
	}
	$stage_payload( 30, $payload );
	$legacy = $worker->get_staged_caption_requirements( 9, 30 );
	deferred_assert( ! is_wp_error( $legacy ) && count( $legacy['requirements'] ) === $count * $count && 'all' === $legacy['caption_delivery_policy'], 'Absent frozen policy keeps the legacy full cross product.' );
	$legacy_keys = array_column( $legacy['requirements'], 'requirement_key' );
	$payload['publication_options']['caption_delivery_policy'] = 'primary';
	$stage_payload( 31, $payload );
	$primary = $worker->get_staged_caption_requirements( 9, 31 );
	deferred_assert( ! is_wp_error( $primary ) && count( $primary['requirements'] ) === 2 * $count - 1, 'Primary selects N matching pairs plus N-1 source-original translations.' );
	deferred_assert( 2 * $count - 1 === $primary['pending_insertion_count'] && 400 * ( 2 * $count - 1 ) === $primary['estimated_insertion_units'] && $count * $count - ( 2 * $count - 1 ) === $primary['skipped_optional_count'], 'Counts and insertion-only quota estimate describe the selected work.' );
	deferred_assert( array_fill( 0, $count, 0 ) === array_slice( array_column( $primary['requirements'], 'priority' ), 0, $count ), 'Every matching-language pair ranks before source-original translations.' );
	deferred_assert( array_slice( $legacy_keys, 0, $count ) !== array_slice( array_column( $primary['requirements'], 'requirement_key' ), 0, $count ), 'Only primary gets the new deterministic ordering.' );
	// Persist a saga-owned optional DE-video/EN-caption binding from the previous revision.
	$db->bindings['102:201']   = array(
		'id'                       => 91,
		'item_id'                  => 70,
		'youtube_video_version_id' => 102,
		'subtitle_version_id'      => 201,
		'youtube_caption_id'       => 'existing-optional',
		'source_hash'              => $hash_en,
		'sync_status'              => 'synced',
	);
	$db->sagas['9:30:102:201'] = array(
		'id'                       => 92,
		'lms_course_id'            => 9,
		'lms_revision_id'          => 30,
		'operation_type'           => 'upsert',
		'youtube_video_version_id' => 102,
		'subtitle_version_id'      => 201,
		'candidate_caption_id'     => 'existing-optional',
		'saga_status'              => 'committed',
	);
	$retained                  = $worker->get_staged_caption_requirements( 9, 31 );
	deferred_assert( array() === array_filter( $retained['requirements'], static fn( $row ) => 'remove' === $row['operation_type'] ) && isset( $db->bindings['102:201'] ), 'Unchanged optional serving bindings remain desired when the selected version and hash still match.' );
	// A newly selected B has no optional upsert, so it must not protect old A.
	$db->bindings['103:201'] = array_merge(
		$db->bindings['102:201'],
		array(
			'id'                       => 93,
			'youtube_video_version_id' => 103,
			'youtube_caption_id'       => 'manual-untracked',
		)
	);
	foreach ( array( 'replacement_version', 'changed_hash' ) as $change ) {
		$replacement             = $payload;
		$new_hash                = hash( 'sha256', 'different-canonical-caption-bytes' );
		$new_id                  = 'replacement_version' === $change ? 206 : 201;
		$db->versions[ $new_id ] = array_merge(
			$db->versions[201],
			array(
				'id'          => $new_id,
				'source_hash' => $new_hash,
			)
		);
		foreach ( $replacement['media_tracks'] as &$replacement_track ) {
			if ( 'subtitle' === $replacement_track['role'] && 'en' === $replacement_track['language_code'] ) {
				$replacement_track['sources'][0]['library_version_id'] = $new_id;
				$replacement_track['sources'][0]['source_hash']        = $new_hash;
			}
		}
		unset( $replacement_track );
		$stage_payload( 32, $replacement );
		$changed = $worker->get_staged_caption_requirements( 9, 32 );
		deferred_assert( ! is_wp_error( $changed ), 'Optional replacement inspection uses the existing managed removal contract.' );
		$removed = array_values( array_filter( $changed['requirements'], static fn( $row ) => 'remove' === $row['operation_type'] ) );
		deferred_assert( 1 === count( $removed ) && 91 === $removed[0]['predecessor_binding_id'] && 'existing-optional' === $removed[0]['predecessor_caption_id'], 'Skipped optional replacement retires only the stale saga-owned A binding.' );
		deferred_assert( array() === array_filter( $changed['requirements'], static fn( $row ) => 'upsert' === $row['operation_type'] && 102 === $row['youtube_video_version_id'] && $new_id === $row['subtitle_version_id'] ), 'Primary policy creates no optional B upsert while retiring stale A.' );
		deferred_assert( isset( $db->bindings['103:201'] ) && 'manual-untracked' === $db->bindings['103:201']['youtube_caption_id'], 'Manual or untracked bindings do not enter the managed removal requirements.' );
		deferred_assert( $primary['pending_insertion_count'] === $changed['pending_insertion_count'], 'A removal does not add any insertion to the primary quota estimate.' );
		$db->versions[201]['source_hash'] = $hash_en;
		unset( $db->versions[206] );
	}
	// Original revision is immutable and still yields all pairs, including an in-flight saga.
	unset( $payload['publication_options'] );
	$stage_payload( 30, $payload );
	$replayed = $worker->get_staged_caption_requirements( 9, 30 );
	deferred_assert( array_column( $replayed['requirements'], 'requirement_key' ) === $legacy_keys, 'Legacy stage replay preserves all pair identities and order.' );
}

// Public deferred worker: failures leave native publication valid and never insert.
$local_vtt_primary = tempnam( sys_get_temp_dir(), 'primary-caption-' );
file_put_contents( $local_vtt_primary, $vtt_en );
$storage->paths['prot-en'] = $local_vtt_primary;
foreach ( array( null, 999, 1000, 1001 ) as $duration ) {
	$db      = $reset_coordination();
	$payload = $base_payload;
	$payload['publication_options']['caption_delivery_policy'] = 'primary';
	$stage_payload( 6, $payload, 'promoted' );
	if ( null !== $duration ) {
		$db->versions[101]['source_metadata'] = json_encode(
			array(
				'youtube_upload_attestation' => array(
					'video_id'           => 'video-main',
					'verification_basis' => 'authenticated_owner_metadata',
					'checked_at'         => '2026-10-25 00:00:00',
					'duration_ms'        => $duration,
				),
			)
		);
	}
	deferred_assert( true === $worker->validate_deferred_caption_delivery( 9, 6 ) && array() === $youtube->calls, 'Duration checks never gate native local playback/publication or cause provider I/O in the gate.' );
	$result = $worker->synchronize_published_captions( 9, 6 );
	if ( null === $duration || $duration < 1000 ) {
		$code = null === $duration ? 'caption_duration_evidence_unavailable' : 'caption_timeline_bounds_invalid';
		deferred_assert( is_wp_error( $result ) && ( $result->get_error_data()['failures'][0]['code'] ?? '' ) === $code && array() === deferred_ops( $youtube->calls, 'upload' ), 'Missing/short duration is actionable pending failure before provider insertion.' );
		deferred_assert( array() === $db->bindings && empty( $db->sagas['9:6:101:201']['candidate_caption_id'] ), 'Rejected timing cannot publish a candidate binding.' );
	} else {
		deferred_assert( ! is_wp_error( $result ) && 1 === count( deferred_ops( $youtube->calls, 'upload' ) ), 'Matching or longer destination duration permits one unchanged canonical upload.' );
	}
	deferred_assert( hash_file( 'sha256', $local_vtt_primary ) === $hash_en, 'Canonical subtitle bytes are never retimed or clamped.' );
}

/** Supply fresh owner duration while preserving the existing caption protocol fake. */
class Primary_Duration_YouTube extends Deferred_YouTube {
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $duration = 1000;
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $metadata_reads = 0;
	/**
	 * Synthetic protocol state controlled by the assertions.
	 *
	 * @var mixed
	 */
	public $after_metadata;
	/**
	 * Return the configured synthetic authenticated channel.
	 *
	 * @return mixed Synthetic native result.
	 */
	public function get_authenticated_channel_id() {
		return 'UCabcdefghijklmnopqrstuv'; }
	/**
	 * Return owner metadata and optionally inject concurrent drift.
	 *
	 * @param string $id Synthetic fixture input.
	 * @return mixed Synthetic native result.
	 */
	public function get_uploaded_video_descriptor( string $id ) {
		++$this->metadata_reads;
		if ( is_callable( $this->after_metadata ) ) {
			( $this->after_metadata )(); }
		return array(
			'video_id'                   => $id,
			'channel_id'                 => 'UCabcdefghijklmnopqrstuv',
			'upload_status'              => 'processed',
			'processing_details_present' => true,
			'processing_status'          => 'succeeded',
			'duration_ms'                => $this->duration,
		);
	}
}
$owner_youtube = new Primary_Duration_YouTube();
$owner_worker  = new Free_Library_LMS_Projection_Service(
	array(
		'youtube_api'            => $owner_youtube,
		'media_subtitle_service' => $reader,
		'local_storage'          => $storage,
	)
);
foreach ( array( false, true ) as $stale ) {
	$db                            = $reset_coordination();
	$owner_youtube->calls          = array();
	$owner_youtube->tracks         = array();
	$owner_youtube->metadata_reads = 0;
	$payload                       = $base_payload;
	$payload['publication_options']['caption_delivery_policy'] = 'primary';
	$stage_payload( 6, $payload, 'promoted' );
	$owner_youtube->after_metadata = $stale ? static function () use ( $db ) {
		$db->stage['projection_state'] = 'superseded';
	} : null;
	$result                        = $owner_worker->synchronize_published_captions( 9, 6 );
	deferred_assert( 1 === $owner_youtube->metadata_reads && ( $stale ? is_wp_error( $result ) && array() === deferred_ops( $owner_youtube->calls, 'upload' ) : ! is_wp_error( $result ) && 1 === count( deferred_ops( $owner_youtube->calls, 'upload' ) ) ), 'Owner duration read is allowed only with fresh revision proof before insertion.' );
}
// Legacy strict path: primary policy proves duration bounds before insertion
// and before a resumed draft is activated, not only in the deferred worker.
$db      = $reset_coordination();
$payload = $base_payload;
$payload['publication_options']['caption_delivery_policy'] = 'primary';
$stage_payload( 6, $payload );
$youtube->calls  = array();
$youtube->tracks = array();
$db->versions[101]['source_metadata'] = json_encode(
	array(
		'youtube_upload_attestation' => array(
			'video_id'           => 'video-main',
			'verification_basis' => 'authenticated_owner_metadata',
			'checked_at'         => '2026-10-25 00:00:00',
			'duration_ms'        => 500,
		),
	)
);
$legacy_short = $worker->publish_staged_captions( 9, 6 );
deferred_assert( is_wp_error( $legacy_short ) && array() === deferred_ops( $youtube->calls, 'upload' ), 'Legacy primary publish refuses an over-long caption before upload.' );
$db->versions[101]['source_metadata'] = json_encode(
	array(
		'youtube_upload_attestation' => array(
			'video_id'           => 'video-main',
			'verification_basis' => 'authenticated_owner_metadata',
			'checked_at'         => '2026-10-25 00:00:00',
			'duration_ms'        => 3000,
		),
	)
);
$youtube->calls = array();
$legacy_ok     = $worker->publish_staged_captions( 9, 6 );
deferred_assert( ! is_wp_error( $legacy_ok ) && 1 === count( deferred_ops( $youtube->calls, 'upload' ) ), 'Legacy primary publish uploads when duration evidence covers the caption.' );
$db->versions[101]['source_metadata'] = json_encode(
	array(
		'youtube_upload_attestation' => array(
			'video_id'           => 'video-main',
			'verification_basis' => 'authenticated_owner_metadata',
			'checked_at'         => '2026-10-25 00:00:00',
			'duration_ms'        => 500,
		),
	)
);
$youtube->calls = array();
$activation    = $worker->activate_staged_captions( 9, 6 );
deferred_assert( is_wp_error( $activation ) && array() === deferred_ops( $youtube->calls, 'activate' ), 'Legacy primary activation re-checks duration before making a draft public.' );
$db->versions[101]['source_metadata'] = json_encode(
	array(
		'youtube_upload_attestation' => array(
			'video_id'           => 'video-main',
			'verification_basis' => 'authenticated_owner_metadata',
			'checked_at'         => '2026-10-25 00:00:00',
			'duration_ms'        => 3000,
		),
	)
);
$activation_ok = $worker->activate_staged_captions( 9, 6 );
deferred_assert( ! is_wp_error( $activation_ok ) && 1 === count( deferred_ops( $youtube->calls, 'activate' ) ), 'Legacy primary activation flips a bounded draft.' );
$parse = new ReflectionMethod( $worker, 'canonical_caption_end_ms' );
deferred_assert( 3000 === $parse->invoke( $worker, "WEBVTT\n\n00:00:00.000 --> 00:00:03.000\nOne\n\n00:00:01.000 --> 00:00:02.000\nTwo\n" ), 'Bounds use maximum cue end, including overlapping cues.' );
foreach ( array( "WEBVTT\n", "WEBVTT\n\n00:00:03.000 --> 00:00:01.000\nBad\n", "WEBVTT\n\n00:00:00.000 --> 00:00:01.000\n" ) as $invalid ) {
	deferred_assert( is_wp_error( $parse->invoke( $worker, $invalid ) ), 'Missing or invalid timing cannot become duration evidence.' );
}
unlink( $local_vtt_primary );
echo "Primary caption delivery tests passed.\n";
