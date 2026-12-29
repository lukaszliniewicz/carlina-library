<?php
/**
 * Native current-version and short-commit acceptance for deferred captions.
 *
 * Provider preparation is covered by the pure fixture. This fixture seeds its
 * saved candidate, then exercises the actual private database commit boundary.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable WordPress.WP.GlobalVariablesOverride.Prohibited -- Owned disposable CLI fixture switches between native connections and restores the principal/connection in finally.

/**
 * Exercise retained rows, current reads, rollback and durable replay.
 *
 * @param array $users Synthetic principals.
 * @return array Finite native evidence, excluding provider and physical cleanup.
 */
function editorial_rehearsal_published_caption_coordination( array $users ): array {
	global $wpdb;
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$tables        = array();
	foreach ( array( 'items', 'item_versions', 'lms_projection_revisions', 'youtube_caption_sagas', 'youtube_caption_bindings' ) as $logical ) {
		$tables[ $logical ] = editorial_rehearsal_table( $logical );
	}
	$service       = new Free_Library_LMS_Projection_Service();
	$method        = new ReflectionMethod( $service, 'commit_published_caption_bindings_locked' );
	$cases         = array();
	$http_attempts = 0;
	$block_http    = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'fixture_http_prohibited', 'Fixture HTTP prohibited.' );
	};
	add_filter( 'pre_http_request', $block_http );
	try {
		wp_set_current_user( $users['admin'] );
		foreach ( array( 'ordinary', 'without_item', 'cross_item', 'video_missing', 'subtitle_missing', 'subtitle_digest', 'native_unready', 'writer_first', 'deletion_first', 'lost_commit' ) as $case ) {
			$db   = new Editorial_Caption_Coordination_DB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$peer = editorial_rehearsal_prepare_child_db();
			$db->set_prefix( $original->prefix );
			$db->suppress_errors( true );
			$peer->suppress_errors( true );
			$owned    = array();
			$versions = array();
			$course   = 0;
			try {
				foreach ( array( $db, $peer ) as $connection ) {
					editorial_rehearsal_assert( 0 === $connection->query( 'SET SESSION TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) && 0 === $connection->query( 'SET SESSION innodb_lock_wait_timeout = 1' ), 'Caption native session admission failed.' );
				}
				$owned[] = editorial_rehearsal_item( 'caption-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
				if ( 'cross_item' === $case ) {
					$owned[] = editorial_rehearsal_item( 'caption-source-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
				}
				$course = $owned[0];
				// Media of a course may belong to no item; the course keeps its number.
				$item   = 'without_item' === $case ? 0 : $course;
				$now    = '2026-10-06 12:00:00';
				$hash   = hash( 'sha256', 'WEBVTT synthetic caption' );
				$seed   = array(
					'video'    => array(
						'file_type'     => 'video',
						'source_type'   => 'youtube',
						'source_value'  => 'fixture1234',
						'version_role'  => 'main',
						'language_code' => 'en',
					),
					'native'   => array(
						'file_type'           => 'video/mp4',
						'source_type'         => 'local_file',
						'source_value'        => 'fixture.mp4',
						'version_role'        => 'main',
						'language_code'       => 'en',
						'playback_compatible' => 1,
					),
					'subtitle' => array(
						'file_type'     => 'text/vtt',
						'source_type'   => 'local_file',
						'source_value'  => 'fixture.vtt',
						'version_role'  => 'subtitle',
						'language_code' => 'ja',
						'source_hash'   => $hash,
					),
				);
				foreach ( $seed as $name => $data ) {
					$data += array(
						'item_id'          => 'cross_item' === $case && 'subtitle' === $name ? end( $owned ) : $item,
						'author_id'        => $users['admin'],
						'readiness_status' => 'ready',
						'timeline_group'   => 'original',
						'date_created'     => $now,
					);
					editorial_rehearsal_assert( 1 === $original->insert( $tables['item_versions'], $data ), 'Caption version seed failed.' );
					$versions[ $name ] = (int) $original->insert_id;
				}
				$version_preimages = array();
				foreach ( $versions as $name => $id ) {
					$version_preimages[ $name ] = editorial_rehearsal_row( $tables['item_versions'], $id );
				}
				$payload = array(
					'media_tracks' => array(
						array(
							'id'               => 1,
							'entity_type'      => 'course',
							'entity_id'        => $course,
							'role'             => 'main',
							'readiness_status' => 'ready',
							'language_code'    => 'en',
							'timeline_group'   => 'original',
							'sources'          => array(
								array(
									'provider'           => 'youtube',
									'library_version_id' => $versions['video'],
									'readiness_status'   => 'ready',
								),
								array(
									'provider'           => 'local_file',
									'library_version_id' => $versions['native'],
									'readiness_status'   => 'ready',
								),
							),
						),
						array(
							'id'               => 2,
							'entity_type'      => 'course',
							'entity_id'        => $course,
							'role'             => 'subtitle',
							'readiness_status' => 'ready',
							'language_code'    => 'ja',
							'timeline_group'   => 'original',
							'sources'          => array(
								array(
									'provider'           => 'local_file',
									'library_version_id' => $versions['subtitle'],
									'readiness_status'   => 'ready',
									'source_hash'        => $hash,
								),
							),
						),
					),
				);
				$json    = wp_json_encode( $payload );
				editorial_rehearsal_assert(
					is_string( $json ) && 1 === $original->insert(
						$tables['lms_projection_revisions'],
						array(
							'lms_course_id'    => $course,
							'lms_revision_id'  => $course,
							'projection_state' => 'promoted',
							'payload'          => $json,
							'checksum'         => hash( 'sha256', $json ),
							'date_created'     => $now,
							'date_modified'    => $now,
						)
					),
					'Caption stage seed failed.'
				);
				$requirement = array(
					'requirement_key'          => $versions['video'] . ':' . $versions['subtitle'],
					'operation_type'           => 'upsert',
					'item_id'                  => $item,
					'youtube_video_version_id' => $versions['video'],
					'youtube_video_id'         => 'fixture1234',
					'subtitle_version_id'      => $versions['subtitle'],
					'subtitle_source_type'     => 'local_file',
					'subtitle_source_value'    => 'fixture.vtt',
					'timeline_group'           => 'original',
					'language_code'            => 'ja',
					'youtube_code'             => 'ja',
					'source_hash'              => $hash,
				);
				$saga        = $requirement;
				unset( $saga['subtitle_source_type'], $saga['subtitle_source_value'] );
				$saga += array(
					'lms_course_id'        => $course,
					'lms_revision_id'      => $course,
					'candidate_name'       => 'synthetic saved candidate',
					'candidate_caption_id' => 'synthetic-caption',
					'saga_status'          => 'activated',
					'provider_status'      => 'serving',
					'date_created'         => $now,
					'date_modified'        => $now,
				);
				editorial_rehearsal_assert( 1 === $original->insert( $tables['youtube_caption_sagas'], $saga ), 'Caption saga seed failed.' );
				$saga_id                 = (int) $original->insert_id;
				$preimage                = editorial_rehearsal_row( $tables['youtube_caption_sagas'], $saga_id );
				$contract                = array(
					'lms_course_id'   => $course,
					'lms_revision_id' => $course,
					'checksum'        => hash( 'sha256', $json ),
					'requirements'    => array( $requirement ),
				);
				$observed                = false;
				$mutated                 = false;
				$waited                  = false;
				$db->caption_hook        = static function ( wpdb $connection, string $query, $result ) use ( $case, $peer, $tables, $versions, $course, &$observed, &$mutated, &$waited ): void {
					if ( ! $observed && false !== strpos( $query, $tables['lms_projection_revisions'] ) && false !== strpos( $query, 'FOR UPDATE' ) && 0 === strpos( ltrim( $query ), 'SELECT' ) ) {
						$observed = true;
						// Freeze an old RR snapshot before independent media mutation.
						$row = $connection->get_row( $connection->prepare( 'SELECT * FROM %i WHERE id = %d', $tables['item_versions'], $versions['subtitle'] ), ARRAY_A );
						editorial_rehearsal_assert( is_array( $row ) && 'ready' === $row['readiness_status'], 'Caption old snapshot was not established.' );
						if ( 'video_missing' === $case || 'subtitle_missing' === $case ) {
							$version = 'video_missing' === $case ? $versions['video'] : $versions['subtitle'];
							editorial_rehearsal_assert( 1 === $peer->delete( $tables['item_versions'], array( 'id' => $version ) ), 'Caption independent deletion failed.' );
							$mutated = true;
						} elseif ( 'subtitle_digest' === $case || 'native_unready' === $case ) {
							$version = 'subtitle_digest' === $case ? $versions['subtitle'] : $versions['native'];
							$data    = 'subtitle_digest' === $case ? array( 'source_hash' => str_repeat( 'b', 64 ) ) : array( 'readiness_status' => 'quarantined' );
							editorial_rehearsal_assert( 1 === $peer->update( $tables['item_versions'], $data, array( 'id' => $version ) ), 'Caption independent media drift failed.' );
							$mutated = true;
						} elseif ( 'deletion_first' === $case ) {
							$prior = $GLOBALS['wpdb'];
							try {
								$GLOBALS['wpdb'] = $peer;
								editorial_rehearsal_assert( 0 === $peer->query( 'START TRANSACTION' ), 'Caption deletion-first start failed.' );
								$deleted = ( new Free_Library_Media_Service( false ) )->delete_all_media_for_item( $course, true );
								editorial_rehearsal_assert( is_array( $deleted ) && 3 === count( $deleted ) && 0 === $peer->query( 'COMMIT' ), 'Caption deletion-first staging failed.' );
								$mutated = true;
							} finally {
								$GLOBALS['wpdb'] = $prior;
							}
						}
					}
					if ( 'writer_first' === $case && ! $waited && false !== strpos( $query, $tables['youtube_caption_bindings'] ) && 0 === strpos( ltrim( $query ), 'INSERT' ) && 1 === $result ) {
						$prior = $GLOBALS['wpdb'];
						try {
							$GLOBALS['wpdb'] = $peer;
							editorial_rehearsal_assert( 0 === $peer->query( 'START TRANSACTION' ), 'Caption overlapping deletion start failed.' );
							$deleted = ( new Free_Library_Media_Service( false ) )->delete_all_media_for_item( $course, true );
							editorial_rehearsal_assert( is_wp_error( $deleted ) && 'library_version_lookup_failed' === $deleted->get_error_code() && false !== strpos( $peer->last_error, 'Lock wait timeout exceeded' ), 'Caption current version locks did not block actual deletion.' );
							editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $peer ) && 0 === $peer->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Caption blocked deletion lost caller ownership.' );
							$waited = true;
						} finally {
							$GLOBALS['wpdb'] = $prior;
						}
					}
				};
				$GLOBALS['wpdb']         = $db;
				$db->caption_lose_commit = 'lost_commit' === $case;
				$result                  = $method->invoke( $service, $course, $course, $contract );
				$db->caption_hook        = null;
				$refused                 = in_array( $case, array( 'video_missing', 'subtitle_missing', 'subtitle_digest', 'native_unready', 'deletion_first' ), true );
				$count                   = (int) $peer->get_var( $peer->prepare( 'SELECT COUNT(*) FROM %i WHERE youtube_video_version_id = %d', $tables['youtube_caption_bindings'], $versions['video'] ) );
				$saved                   = $peer->get_row( $peer->prepare( 'SELECT * FROM %i WHERE id = %d', $tables['youtube_caption_sagas'], $saga_id ), ARRAY_A );
				editorial_rehearsal_assert( $observed && false === Free_Library_Transaction_State::is_active( $db ) && false === Free_Library_Transaction_State::is_active( $peer ), 'Caption native completion or observation failed.' );
				if ( $refused ) {
					editorial_rehearsal_assert( $mutated && is_wp_error( $result ) && 0 === $count && $preimage === $saved, 'Caption refusal changed binding or saved candidate.' );
				} else {
					editorial_rehearsal_assert( 1 === $count && is_array( $saved ) && 'committed' === $saved['saga_status'] && 'synthetic-caption' === $saved['candidate_caption_id'], 'Caption native binding did not commit.' );
					$binding = $peer->get_row( $peer->prepare( 'SELECT * FROM %i WHERE youtube_video_version_id = %d', $tables['youtube_caption_bindings'], $versions['video'] ), ARRAY_A );
					foreach ( array( 'item_id', 'youtube_video_version_id', 'subtitle_version_id', 'source_hash' ) as $field ) {
						editorial_rehearsal_assert( is_array( $binding ) && (string) $requirement[ $field ] === (string) $binding[ $field ], 'Caption persisted reference tuple mismatch.' );
					}
					editorial_rehearsal_assert( 'synced' === $binding['sync_status'] && 'synthetic-caption' === $binding['youtube_caption_id'], 'Caption saved binding state mismatch.' );
					foreach ( $versions as $name => $id ) {
						$current = $peer->get_row( $peer->prepare( 'SELECT * FROM %i WHERE id = %d', $tables['item_versions'], $id ), ARRAY_A );
						editorial_rehearsal_assert( $version_preimages[ $name ] === $current, 'Caption commit or blocked deletion changed a version row.' );
					}
					if ( 'lost_commit' === $case ) {
						editorial_rehearsal_assert( is_wp_error( $result ) && 'unknown' === ( $result->get_error_data()['transaction_outcome'] ?? null ), 'Caption lost response claimed known completion.' );
						editorial_rehearsal_require_success( $method->invoke( $service, $course, $course, $contract ), 'Caption committed retry failed' );
						editorial_rehearsal_assert( 1 === (int) $peer->get_var( $peer->prepare( 'SELECT COUNT(*) FROM %i WHERE youtube_video_version_id = %d', $tables['youtube_caption_bindings'], $versions['video'] ) ), 'Caption retry duplicated binding.' );
					} else {
						editorial_rehearsal_require_success( $result, 'Caption local commit failed' );
					}
				}
				editorial_rehearsal_assert( 'writer_first' !== $case || $waited, 'Caption overlap did not execute.' );
				$cases[] = array(
					'case'                 => $case,
					'refused'              => $refused,
					'native_lock_wait'     => $waited,
					'independent_readback' => true,
				);
			} finally {
				$db->caption_hook = null;
				$GLOBALS['wpdb']  = $original;
				foreach ( array( $db, $peer ) as $connection ) {
					if ( false !== Free_Library_Transaction_State::is_active( $connection ) ) {
						$connection->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					}
					$connection->close();
				}
				foreach ( array(
					'youtube_caption_bindings' => array( 'youtube_video_version_id' => $versions['video'] ?? 0 ),
					'youtube_caption_sagas'    => array( 'lms_course_id' => $course ),
					'lms_projection_revisions' => array( 'lms_course_id' => $course ),
				) as $logical => $where ) {
					editorial_rehearsal_assert( false !== $original->delete( $tables[ $logical ], $where ), 'Caption fixture exact dependent cleanup failed.' );
				}
				foreach ( $versions as $id ) {
					editorial_rehearsal_assert( false !== $original->delete( $tables['item_versions'], array( 'id' => $id ) ), 'Caption fixture exact version cleanup failed.' );
				}
				foreach ( $owned as $id ) {
					editorial_rehearsal_assert( false !== $original->delete( $tables['items'], array( 'id' => $id ) ), 'Caption fixture exact item cleanup failed.' );
				}
			}
		}
		editorial_rehearsal_assert( 0 === $http_attempts, 'Caption SQL proof attempted provider HTTP.' );
		return array(
			'cases'              => $cases,
			'real_wpdb'          => true,
			'provider_io'        => false,
			'physical_cleanup'   => false,
			'process_race_claim' => false,
		);
	} finally {
		remove_filter( 'pre_http_request', $block_http );
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
	}
}
// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
