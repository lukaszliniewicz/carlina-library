<?php
/**
 * Disposable current prepared source-subtitle authority witnesses.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

// phpcs:disable WordPress.DB.DirectDatabaseQuery -- Bounded private native census, exact synthetic seeds, observers and owned cleanup.
// phpcs:disable WordPress.DB.PreparedSQL.NotPrepared -- Only prepared first-party table names and fixed native session controls enter this fixture.

/**
 * Exercise current staff locks, saved grants and both cancellation race orders.
 *
 * @param array $users Existing disposable WordPress principals.
 * @return array Finite private observations without content, locators or SQL.
 * @throws Editorial_Command_Rehearsal_Failure On an independently retained fixture assertion.
 */
function editorial_rehearsal_prepared_source_subtitle_authority( array $users ): array {
	$primary       = $GLOBALS['wpdb'];
	$observer      = editorial_rehearsal_prepare_child_db();
	$previous_user = get_current_user_id();
	$old_umask     = umask();
	$connections   = array( $primary, $observer );
	$suppression   = array( $primary->suppress_errors, $observer->suppress_errors );
	$levels        = array_map( 'editorial_rehearsal_import_type_isolation', $connections );
	$autocommit    = array_map( static fn( wpdb $db ): int => (int) $db->get_var( 'SELECT @@SESSION.autocommit' ), $connections );
	$old_timeout   = (int) $observer->get_var( 'SELECT @@SESSION.innodb_lock_wait_timeout' );
	$tables        = array();
	foreach ( array( 'courses', 'course_contributors', 'syllabus', 'syllabus_contributors', 'attachments', 'enrollment', 'course_languages', 'media_tracks', 'media_sources', 'course_revisions', 'localizations', 'source_subtitle_revisions', 'course_staff', 'translation_grants', 'translation_invites' ) as $suffix ) {
		$tables[ 'network_' . $suffix ] = $primary->prefix . 'iarf_lms_' . $suffix;
	}
	foreach ( array( 'items', 'terms', 'term_relationships', 'authors', 'comments', 'collections', 'collection_relationships', 'item_author_relationships', 'item_versions', 'version_tocs', 'version_toc_authors', 'item_localizations', 'youtube_caption_bindings', 'youtube_caption_sagas', 'lms_projection_revisions', 'lms_subtitle_revisions', 'content_languages', 'author_aliases', 'item_relations', 'shared_access', 'reading_progress', 'reading_annotations' ) as $logical ) {
		$tables[ $logical ] = editorial_rehearsal_table( $logical );
	}
	editorial_rehearsal_assert( $tables['content_languages'] === $primary->prefix . 'iarf_content_languages', 'prepared_authority:shared_registry_identity_changed' );
	$historical = $primary->prefix . 'free_library_translations';
	$presence   = array();
	foreach ( $connections as $db ) {
		$count = $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $historical ) );
		editorial_rehearsal_assert( '' === $db->last_error && in_array( (string) $count, array( '0', '1' ), true ), 'prepared_authority:historical_presence_unproved' );
		$presence[] = (string) $count;
	}
	editorial_rehearsal_assert( $presence[0] === $presence[1], 'prepared_authority:historical_presence_drift' );
	if ( '1' === $presence[0] ) {
		$tables['translations'] = $historical;
	}
	$census         = static function ( wpdb $db ) use ( $tables ): array {
		$state = array();
		foreach ( $tables as $key => $table ) {
			$rows = $db->get_results( $db->prepare( 'SELECT * FROM %i LIMIT 1025', $table ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows ) && count( $rows ) <= 1024 && '' === $db->last_error, 'prepared_authority:census_failed_or_unbounded' );
			$state[ $key ] = editorial_rehearsal_import_type_rows( $rows );
		}
		return $state;
	};
	$row            = static function ( array $state, string $key, int $id ): array {
		$rows = array_values( array_filter( $state[ $key ], static fn( array $value ): bool => (int) $value['id'] === $id ) );
		editorial_rehearsal_assert( 1 === count( $rows ), 'prepared_authority:exact_row_missing' );
		return $rows[0];
	};
	$replace        = static function ( array &$state, string $key, array $value ): void {
		$found = false;
		foreach ( $state[ $key ] as &$old ) {
			if ( $old['id'] === $value['id'] ) {
				$old   = $value;
				$found = true;
				break;
			}
		}
		unset( $old );
		editorial_rehearsal_assert( $found, 'prepared_authority:expected_row_missing' );
		$state[ $key ] = editorial_rehearsal_import_type_rows( $state[ $key ] );
	};
	$entry          = $census( $observer );
	$cache          = editorial_rehearsal_import_type_cache_rows( $primary );
	$cron           = get_option( 'cron' );
	$upload_options = array( get_option( 'upload_path' ), get_option( 'upload_url_path' ), get_option( 'uploads_use_yearmonth_folders' ) );
	$directory      = '/tmp/free-library-prepared-authority-' . bin2hex( random_bytes( 6 ) );
	$directories    = array();
	$files          = array();
	$owned          = array();
	$predecessors   = array();
	$http_attempts  = 0;
	$filter         = null;
	$upload_filter  = null;
	$private_filter = null;
	$scope          = false;
	$cases          = array();
	$insert         = static function ( string $key, array $data ) use ( $primary, $tables, &$owned ): int {
		editorial_rehearsal_assert( 1 === $primary->insert( $tables[ $key ], $data ) && '' === $primary->last_error && (int) $primary->insert_id > 0, 'prepared_authority:seed_failed' );
		$id              = (int) $primary->insert_id;
		$owned[ $key ][] = $id;
		return $id;
	};
	$mkdir          = static function ( string $path ) use ( &$directories ): void {
		if ( in_array( $path, $directories, true ) ) {
			editorial_rehearsal_assert( is_dir( $path ) && ! is_link( $path ), 'prepared_authority:owned_directory_drift' );
			return;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_mkdir -- Private synthetic CLI root with exact restrictive modes.
		editorial_rehearsal_assert( ! file_exists( $path ) && mkdir( $path, 0700 ), 'prepared_authority:mkdir_failed' );
		$directories[] = $path;
	};
	$write          = static function ( string $path, string $bytes ) use ( &$files ): void {
		$files[] = $path;
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents,WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Exact fixture-owned synthetic caption bytes.
		editorial_rehearsal_assert( ! file_exists( $path ) && strlen( $bytes ) === file_put_contents( $path, $bytes ) && chmod( $path, 0600 ), 'prepared_authority:write_failed' );
	};
	$file_state     = static function () use ( $directory ): array {
		$state = array();
		foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $directory, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $entry ) {
			$path = $entry->getPathname();
			editorial_rehearsal_assert( count( $state ) < 1024 && ! $entry->isLink() && realpath( $path ) === $path && ( $entry->isDir() || $entry->isFile() ) && ( $entry->isDir() ? 0700 : 0600 ) === ( $entry->getPerms() & 0777 ), 'prepared_authority:private_root_drift_or_unbounded' );
			$state[ $path ] = $entry->isFile() ? array(
				'size' => $entry->getSize(),
				'hash' => hash_file( 'sha256', $path ),
			) : null;
		}
		ksort( $state );
		return $state;
	};
	$cleanup        = static function () use ( $primary, $tables, &$owned, &$predecessors, &$files, &$directories, $directory ): void {
		// Discover only successors owned through exact synthetic predecessor endpoints.
		foreach ( $predecessors as $id => $identity ) {
			$audits = $primary->get_results( $primary->prepare( 'SELECT * FROM %i WHERE predecessor_version_id=%d AND item_id=0 AND actor_user_id=%d AND revision_key=%s LIMIT 2', $tables['lms_subtitle_revisions'], $id, $identity['actor'], $identity['key'] ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $audits ) && count( $audits ) <= 1 && '' === $primary->last_error, 'prepared_authority:cleanup_audit_unproved' );
			foreach ( $audits as $audit ) {
				$successor = $primary->get_row( $primary->prepare( 'SELECT * FROM %i WHERE id=%d LIMIT 2', $tables['item_versions'], $audit['successor_version_id'] ), ARRAY_A );
				$metadata  = is_array( $successor ) ? json_decode( $successor['source_metadata'] ?? '', true ) : null;
				editorial_rehearsal_assert( is_array( $successor ) && '' === $primary->last_error && '0' === $successor['item_id'] && ( $metadata['lms_source_subtitle_revision']['predecessor_version_id'] ?? null ) === $id && ( $metadata['lms_source_subtitle_revision']['revision_key'] ?? null ) === $identity['key'] && str_starts_with( $successor['source_value'], $identity['prefix'] ), 'prepared_authority:cleanup_endpoint_drift' );
				$owned['item_versions'][]          = (int) $successor['id'];
				$owned['lms_subtitle_revisions'][] = (int) $audit['id'];
			}
		}
		foreach ( array_reverse( $owned, true ) as $key => $ids ) {
			foreach ( array_unique( $ids ) as $id ) {
				editorial_rehearsal_assert( 1 === $primary->delete( $tables[ $key ], array( 'id' => $id ) ) && '' === $primary->last_error, 'prepared_authority:owned_row_cleanup_failed' );
			}
		}
		$owned = array();
		if ( is_dir( $directory ) ) {
			foreach ( new RecursiveIteratorIterator( new RecursiveDirectoryIterator( $directory, FilesystemIterator::SKIP_DOTS ), RecursiveIteratorIterator::SELF_FIRST ) as $entry ) {
				editorial_rehearsal_assert( count( $files ) + count( $directories ) < 2048 && ! $entry->isLink() && realpath( $entry->getPathname() ) === $entry->getPathname(), 'prepared_authority:cleanup_root_drift' );
				if ( $entry->isDir() ) {
					$directories[] = $entry->getPathname();
				} else {
					editorial_rehearsal_assert( $entry->isFile(), 'prepared_authority:cleanup_special_file' );
					$files[] = $entry->getPathname();
				}
			}
		}
		foreach ( array_unique( $files ) as $path ) {
			if ( is_file( $path ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Only the dedicated private fixture root contains retained copies.
				editorial_rehearsal_assert( str_starts_with( $path, $directory . '/' ) && ! is_link( $path ) && unlink( $path ), 'prepared_authority:owned_file_cleanup_failed' );
			}
		}
		$paths = array_unique( $directories );
		usort( $paths, static fn( string $a, string $b ): int => strlen( $b ) <=> strlen( $a ) );
		foreach ( $paths as $path ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only this fixture's empty directory tree.
			editorial_rehearsal_assert( ( $path === $directory || str_starts_with( $path, $directory . '/' ) ) && ! is_link( $path ) && rmdir( $path ), 'prepared_authority:owned_directory_cleanup_failed' );
		}
	};
	$block_http     = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'fixture_http_prohibited', 'Fixture HTTP prohibited.' );
	};
	add_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
	try {
		umask( 0077 );
		editorial_rehearsal_assert( 'wpdb' === get_class( $primary ) && 'wpdb' === get_class( $observer ) && $primary !== $observer && $entry === $census( $primary ) && $old_timeout > 0 && true === IARF_LMS_Source_Subtitle_Revision_Service::availability() && 2 === Free_Library_Media_Service::lms_source_subtitle_revision_contract_version(), 'prepared_authority:native_environment_invalid' );
		foreach ( array( 'owner', 'generic' ) as $principal ) {
			editorial_rehearsal_assert( get_userdata( $users[ $principal ] ) instanceof WP_User && ! user_can( $users[ $principal ], 'manage_options' ) && IARF_LMS_Access_Policy::is_network_member( $users[ $principal ] ), 'prepared_authority:nonadmin_principal_invalid' );
		}
		editorial_rehearsal_assert( $users['owner'] !== $users['generic'] && 'absent' === Free_Library_Media_Service::subtitle_drive_archive_state() && '' === trim( (string) get_option( 'free_library_google_drive_folder_id', '' ) ), 'prepared_authority:provider_or_principal_precondition' );
		foreach ( $tables as $table ) {
			editorial_rehearsal_assert( 'InnoDB' === $observer->get_var( $observer->prepare( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND TABLE_NAME=%s', $table ) ) && '' === $observer->last_error, 'prepared_authority:innodb_required' );
		}
		foreach ( $connections as $db ) {
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'prepared_authority:borrowed_transaction' );
			editorial_rehearsal_import_type_isolation( $db, 'REPEATABLE-READ' );
			editorial_rehearsal_assert( false !== $db->query( 'SET SESSION autocommit=1' ), 'prepared_authority:autocommit_failed' );
			$db->suppress_errors( true );
		}
		wp_set_current_user( $users['owner'] );
		foreach ( array( $directory, $directory . '/private', $directory . '/private/sources', $directory . '/private/lms', $directory . '/private/lms/source-revisions', $directory . '/uploads', $directory . '/uploads/free-library' ) as $path ) {
			$mkdir( $path );
		}
		$upload_filter  = static function ( array $uploads ) use ( $directory ): array {
			$uploads['basedir'] = $directory . '/uploads';
			$uploads['path']    = $directory . '/uploads';
			$uploads['subdir']  = '';
			return $uploads;
		};
		$private_filter = static fn(): string => $directory . '/private';
		add_filter( 'upload_dir', $upload_filter, PHP_INT_MAX );
		add_filter( 'free_library_private_media_root', $private_filter, PHP_INT_MAX );
		// Any upload refreshes the web guard (index.php, .htaccess) of the
		// existing public Library root (11337edc). Write it once through the
		// product before the first preimage, so each case's exact file census
		// measures only that case's own writes.
		( new ReflectionMethod( 'Free_Library_Local_Storage', 'secure_directory' ) )->invoke( new Free_Library_Local_Storage( false ) );
		editorial_rehearsal_assert( is_file( $directory . '/uploads/free-library/index.php' ) && is_file( $directory . '/uploads/free-library/.htaccess' ), 'prepared_authority:public_guard_not_established' );
		// Adopt no existing registry row: preserve an enabled native row or seed an owned absent language.
		$languages = $primary->get_results( $primary->prepare( 'SELECT * FROM %i WHERE language_code=%s LIMIT 2', $tables['content_languages'], 'pl' ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $languages ) && count( $languages ) <= 1 && '' === $primary->last_error, 'prepared_authority:language_lookup_failed' );
		if ( array() === $languages ) {
			$insert(
				'content_languages',
				array(
					'language_code' => 'pl',
					'english_name'  => 'Fixture Polish',
					'native_name'   => 'Fixture Polish',
					'enabled'       => 1,
				)
			);
		} else {
			editorial_rehearsal_assert( '1' === $languages[0]['enabled'], 'prepared_authority:existing_language_disabled' );
		}
		$old_bytes = editorial_rehearsal_item_media_subtitle_bytes();
		$new_bytes = editorial_rehearsal_item_media_subtitle_bytes( true );
		$old_hash  = hash( 'sha256', $old_bytes );
		$new_hash  = hash( 'sha256', $new_bytes );
		foreach ( array( 'staff_current_revoked', 'staff_lock_retained', 'saved_grant_active', 'saved_grant_revoked', 'receipt_before_cancellation', 'cancellation_before_revision' ) as $case ) {
			$slug      = 'native-authority-' . bin2hex( random_bytes( 6 ) );
			$actor     = $users['owner'];
			$course    = $insert(
				'network_courses',
				array(
					'slug'              => $slug,
					'title'             => $slug,
					'status'            => 'draft',
					'publication_state' => 'draft',
					'manager_user_id'   => $users['generic'],
					'instructor_id'     => 0,
					'source_language'   => 'en',
					'content_revision'  => 1,
					'sync_state'        => 'idle',
					'created_at'        => '2026-09-12 12:00:00',
					'updated_at'        => '2026-09-12 12:00:00',
				)
			);
			$track     = $insert(
				'network_media_tracks',
				array(
					'course_id'        => $course,
					'entity_type'      => 'course',
					'entity_id'        => $course,
					'role'             => 'subtitle',
					'language_code'    => 'en',
					'timeline_group'   => 'original',
					'readiness_status' => 'ready',
					'is_default'       => 1,
					'source_hash'      => $old_hash,
				)
			);
			$reference = 'protected-local://sources/' . $slug . '.vtt';
			$old_path  = $directory . '/private/sources/' . $slug . '.vtt';
			$write( $old_path, $old_bytes );
			$predecessor = $insert(
				'item_versions',
				array(
					'item_id'             => 0,
					'author_id'           => $actor,
					'file_type'           => 'text/vtt',
					'source_type'         => 'local_file',
					'source_value'        => $reference,
					'original_filename'   => 'source.vtt',
					'is_encrypted'        => 0,
					'is_primary'          => 0,
					'version_role'        => 'subtitle',
					'language_code'       => 'en',
					'timeline_group'      => 'original',
					'source_version_id'   => null,
					'source_metadata'     => null,
					'readiness_status'    => 'ready',
					'playback_compatible' => 1,
					'provider_managed'    => 0,
					'source_hash'         => $old_hash,
					'date_created'        => '2026-09-12 12:00:00',
				)
			);
			$source      = $insert(
				'network_media_sources',
				array(
					'track_id'           => $track,
					'provider'           => 'library',
					'library_version_id' => $predecessor,
					'source_hash'        => $old_hash,
					'readiness_status'   => 'processing',
					'provider_managed'   => 0,
					'is_default'         => 1,
				)
			);
			$is_grant    = str_starts_with( $case, 'saved_grant_' );
			$staff       = $is_grant ? 0 : $insert(
				'network_course_staff',
				array(
					'course_id'               => $course,
					'user_id'                 => $actor,
					'role'                    => 'instructor',
					'status'                  => 'active',
					'can_edit_course_content' => 1,
					'created_by'              => $users['admin'],
				)
			);
			$grant       = 0;
			$invite      = 0;
			if ( $is_grant ) {
				$insert(
					'network_course_languages',
					array(
						'course_id'       => $course,
						'language_code'   => 'pl',
						'delivery_level'  => 'text',
						'workflow_status' => 'draft',
					)
				);
				$capabilities = wp_json_encode( IARF_LMS_Translation_Invitation_Service::normalize_capabilities( array( IARF_LMS_Translation_Invitation_Service::CAPABILITY_SOURCE_SUBTITLES ) ) );
				$invite_data  = array(
					'course_id'            => $course,
					'language_code'        => 'pl',
					'token_hash'           => hash( 'sha256', $slug . ':invite' ),
					'idempotency_key_hash' => hash( 'sha256', $slug . ':idempotency' ),
					'request_hash'         => hash( 'sha256', $slug . ':request' ),
					'capabilities_json'    => $capabilities,
					'status'               => 'claimed',
					'expires_at'           => '2099-01-01 00:00:00',
					'created_by_user_id'   => $users['admin'],
					'claimed_by_user_id'   => $actor,
					'claimed_at'           => '2026-10-01 12:00:00',
				);
				$invite       = $insert( 'network_translation_invites', $invite_data );
				$grant_data   = array(
					'invite_id'          => $invite,
					'course_id'          => $course,
					'language_code'      => 'pl',
					'user_id'            => $actor,
					'capabilities_json'  => $capabilities,
					'granted_by_user_id' => $users['admin'],
				);
				$grant        = $insert( 'network_translation_grants', $grant_data );
				if ( 'saved_grant_revoked' === $case ) {
					editorial_rehearsal_assert(
						1 === $primary->update(
							$tables['network_translation_grants'],
							array(
								'revoked_at'         => '2026-10-02 12:00:00',
								'revoked_by_user_id' => $users['admin'],
							),
							array( 'id' => $grant )
						),
						'prepared_authority:grant_revocation_failed'
					);
					// A different active grant must not replace the saved revoked grant.
					$invite_data['token_hash']           = hash( 'sha256', $slug . ':new-invite' );
					$invite_data['idempotency_key_hash'] = hash( 'sha256', $slug . ':new-idempotency' );
					$invite_data['request_hash']         = hash( 'sha256', $slug . ':new-request' );
					$new_invite                          = $insert( 'network_translation_invites', $invite_data );
					$grant_data['invite_id']             = $new_invite;
					$insert( 'network_translation_grants', $grant_data );
				}
			}
			$key        = 'native-source-authority:' . bin2hex( random_bytes( 16 ) );
			$journal_id = $insert(
				'network_source_subtitle_revisions',
				array(
					'course_id'                 => $course,
					'track_id'                  => $track,
					'media_source_id'           => $source,
					'target_language_code'      => $is_grant ? 'pl' : 'en',
					'source_language_code'      => 'en',
					'timeline_group'            => 'original',
					'library_item_id'           => 0,
					'predecessor_version_id'    => $predecessor,
					'expected_source_hash'      => $old_hash,
					'expected_content_revision' => 1,
					'idempotency_key_hash'      => hash( 'sha256', $slug . ':key' ),
					'request_hash'              => hash( 'sha256', $slug . ':journal' ),
					'library_revision_key'      => $key,
					'actor_user_id'             => $actor,
					'grant_id'                  => $grant,
					'invite_id'                 => $invite,
					'state'                     => 'prepared',
					'prepared_at'               => current_time( 'mysql', true ),
				)
			);
			$folder     = sprintf( 'lms/source-revisions/course_%d/track_%d/', $course, $track );
			foreach ( array( $directory . '/private/lms/source-revisions/course_' . $course, $directory . '/private/' . rtrim( $folder, '/' ) ) as $path ) {
				$mkdir( $path );
			}
			$name                         = sprintf( 'lms-source-%d-%d-%d-%s.vtt', $course, $track, $source, substr( $new_hash, 0, 16 ) );
			$new_path                     = $directory . '/private/' . $folder . $name;
			$predecessors[ $predecessor ] = array(
				'actor'  => $actor,
				'key'    => $key,
				'prefix' => 'protected-local://' . $folder,
			);
			$context                      = sprintf( 'network:lms-source-subtitle:course=%d:track=%d:source=%d:grant=%d:invite=%d', $course, $track, $source, $grant, $invite );
			$input                        = array(
				'prepared_revision_id'     => $journal_id,
				'item_id'                  => 0,
				'expected_version_id'      => $predecessor,
				'expected_source_hash'     => $old_hash,
				'canonical_language_code'  => 'en',
				'canonical_timeline_group' => 'original',
				'actor_user_id'            => $actor,
				'actor_context'            => $context,
				'revision_key'             => $key,
				'subtitle_bytes'           => $new_bytes,
				'filename'                 => 'fixture-new.vtt',
				'mime_type'                => 'text/vtt',
			);
			$seed                         = $census( $observer );
			editorial_rehearsal_assert( $seed === $census( $primary ) && false === Free_Library_Transaction_State::is_active( $primary ) && ( new Free_Library_Local_Storage( false ) )->get_path( $reference ) === $old_path && ! is_file( $new_path ), 'prepared_authority:seed_not_committed' );
			$journal    = $row( $seed, 'network_source_subtitle_revisions', $journal_id );
			$repository = new IARF_LMS_Course_Staff_Repository();
			IARF_LMS_Course_Staff_Repository::begin_read_scope();
			$scope = true;
			if ( $staff > 0 ) {
				$cached = $repository->get( $course, $actor, true );
				editorial_rehearsal_assert( is_array( $cached ) && true === $cached['can_edit_course_content'] && IARF_LMS_Access_Policy::can_manage( (object) $row( $seed, 'network_courses', $course ), $actor ) && (int) $row( $seed, 'network_courses', $course )['manager_user_id'] !== $actor, 'prepared_authority:staff_cache_not_primed' );
			} else {
				editorial_rehearsal_assert( ! IARF_LMS_Access_Policy::can_manage( (object) $row( $seed, 'network_courses', $course ), $actor ), 'prepared_authority:translator_is_manager' );
			}
			$before_files         = $file_state();
			$guard                = false;
			$current_staff_reads  = 0;
			$revoked_current      = false;
			$lock_proved          = false;
			$network_journal_lock = false;
			$absence_under_lock   = false;
			$dml                  = 0;
			$ddl                  = 0;
			$fixture_failure      = null;
			$staff_sql            = $primary->prepare( "SELECT * FROM {$tables['network_course_staff']} WHERE course_id = %d AND user_id = %d AND status = 'active' LIMIT 1 FOR UPDATE", $course, $actor );
			$recovery_sql         = $primary->prepare( "SELECT * FROM {$tables['network_source_subtitle_revisions']} WHERE id=%d FOR UPDATE", $journal_id );
			$filter               = static function ( $query ) use ( $primary, $observer, $tables, $case, $staff, $staff_sql, $recovery_sql, &$guard, &$current_staff_reads, &$revoked_current, &$lock_proved, &$network_journal_lock, &$absence_under_lock, &$dml, &$ddl, &$fixture_failure ): mixed {
				if ( $guard || $GLOBALS['wpdb'] !== $primary ) {
					return $query;
				}
				$guard = true;
				try {
					$sql  = trim( (string) $query );
					$dml += (int) ( 1 === preg_match( '/\A(?:INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql ) );
					$ddl += (int) ( 1 === preg_match( '/\A(?:CREATE|ALTER|DROP|TRUNCATE|RENAME|LOCK|UNLOCK)\b/i', $sql ) );
					if ( $recovery_sql === $query ) {
						editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $primary ), 'prepared_authority:recovery_journal_not_active' );
						$network_journal_lock = true;
					}
					if ( $network_journal_lock && str_starts_with( $sql, 'SELECT revision_key FROM' ) && str_contains( $sql, $tables['lms_subtitle_revisions'] ) && str_ends_with( $sql, 'FOR UPDATE' ) ) {
						editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $primary ), 'prepared_authority:recovery_absence_not_active' );
						$absence_under_lock = true;
					}
					if ( $staff_sql === $query && true === Free_Library_Transaction_State::is_active( $primary ) ) {
						++$current_staff_reads;
						if ( 'staff_current_revoked' === $case && ! $revoked_current ) {
							editorial_rehearsal_assert(
								false === Free_Library_Transaction_State::is_active( $observer ) && 1 === $observer->update(
									$tables['network_course_staff'],
									array( 'status' => 'inactive' ),
									array(
										'id'     => $staff,
										'status' => 'active',
									)
								) && '' === $observer->last_error && false === Free_Library_Transaction_State::is_active( $observer ),
								'prepared_authority:observer_revocation_not_committed'
							);
							$revoked_current = true;
						}
					}
					if ( 'staff_lock_retained' === $case && $current_staff_reads > 0 && ! $lock_proved && str_starts_with( $sql, 'SELECT' ) && str_contains( $sql, $tables['lms_subtitle_revisions'] ) && str_contains( $sql, 'FOR UPDATE' ) ) {
						editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $primary ) && false === Free_Library_Transaction_State::is_active( $observer ) && false !== $observer->query( 'SET SESSION innodb_lock_wait_timeout=1' ), 'prepared_authority:lock_probe_context_invalid' );
						$updated = $observer->update(
							$tables['network_course_staff'],
							array( 'status' => 'inactive' ),
							array(
								'id'     => $staff,
								'status' => 'active',
							)
						);
						$driver  = $observer->dbh;
						editorial_rehearsal_assert( $driver instanceof mysqli, 'prepared_authority:native_observer_missing' );
						$errno      = $driver->errno;
						$error      = $driver->error;
						$diagnostic = $observer->get_row( 'SHOW ERRORS LIMIT 1', ARRAY_A );
						editorial_rehearsal_assert( false === $updated && 1205 === $errno && '' !== $error && is_array( $diagnostic ) && 1205 === (int) ( $diagnostic['Code'] ?? 0 ) && false === Free_Library_Transaction_State::is_active( $observer ), 'prepared_authority:native_staff_lock_not_proved' );
						$lock_proved = true;
					}
				} catch ( Editorial_Command_Rehearsal_Failure $failure ) {
					$fixture_failure = $failure;
					throw $failure;
				} finally {
					$guard = false;
				}
				return $query;
			};
			$started              = current_time( 'mysql' );
			$sql_started          = (string) $observer->get_var( 'SELECT CURRENT_TIMESTAMP' );
			$utc_started          = current_time( 'mysql', true );
			$service              = new IARF_LMS_Source_Subtitle_Revision_Service();
			$recover              = new ReflectionMethod( $service, 'recover_pre_library_abort' );
			$lookup               = new ReflectionMethod( $service, 'library_receipt_for_revision_key' );
			$cancelled_first      = 'cancellation_before_revision' === $case;
			$receipt_first        = 'receipt_before_cancellation' === $case;
			if ( $cancelled_first || $receipt_first ) {
				editorial_rehearsal_assert( false === $lookup->invoke( $service, $journal ) && false === Free_Library_Transaction_State::is_active( $primary ) && $seed === $census( $observer ), 'prepared_authority:earlier_idle_absence_not_proved' );
			}
			add_filter( 'query', $filter, PHP_INT_MAX );
			if ( $cancelled_first ) {
				$result = $recover->invoke( $service, $journal, 'fixture_cancellation', 'cancelled' );
			} else {
				$result = ( new Free_Library_Media_Service( false ) )->replace_lms_source_subtitle_revision( $input );
			}
			remove_filter( 'query', $filter, PHP_INT_MAX );
			if ( null !== $fixture_failure ) {
				throw $fixture_failure;
			}
			$finished     = current_time( 'mysql' );
			$utc_finished = current_time( 'mysql', true );
			$after        = $census( $observer );
			$sql_finished = (string) $observer->get_var( 'SELECT CURRENT_TIMESTAMP' );
			editorial_rehearsal_assert( $after === $census( $primary ) && false === Free_Library_Transaction_State::is_active( $primary ) && false === Free_Library_Transaction_State::is_active( $observer ) && 0 === $ddl && $row( $seed, 'item_versions', $predecessor ) === $row( $after, 'item_versions', $predecessor ) && hash_file( 'sha256', $old_path ) === $old_hash, 'prepared_authority:completion_context_or_predecessor_changed' );
			$expected = $seed;
			$success  = in_array( $case, array( 'staff_lock_retained', 'saved_grant_active', 'receipt_before_cancellation' ), true );
			if ( $success ) {
				$audits = array_values( array_filter( $after['lms_subtitle_revisions'], static fn( array $value ): bool => $value['revision_key'] === $key ) );
				editorial_rehearsal_assert( 1 === count( $audits ) && is_array( $result ), 'prepared_authority:committed_receipt_missing' );
				$audit     = $audits[0];
				$successor = (int) $audit['successor_version_id'];
				$new       = $row( $after, 'item_versions', $successor );
				$metadata  = json_decode( $new['source_metadata'] ?? '', true );
				$claim     = array(
					'course_id'          => $course,
					'entity_type'        => 'course',
					'entity_id'          => $course,
					'role'               => 'subtitle',
					'language_code'      => 'en',
					'timeline_group'     => 'original',
					'source_version_id'  => 0,
					'expected_revision'  => 1,
					'claimed_by_user_id' => $actor,
					'claimed_at_gmt'     => $metadata['lms_upload_claim']['claimed_at_gmt'] ?? null,
				);
				editorial_rehearsal_assert( is_string( $claim['claimed_at_gmt'] ) && $claim['claimed_at_gmt'] >= $utc_started && $claim['claimed_at_gmt'] <= $utc_finished, 'prepared_authority:server_claim_time_invalid' );
				$expected_metadata = array(
					'lms_upload_claim'             => $claim,
					'lms_source_subtitle_revision' => array(
						'predecessor_version_id'  => $predecessor,
						'predecessor_source_hash' => $old_hash,
						'revision_key'            => $key,
						'actor_user_id'           => $actor,
						'actor_context'           => $context,
						'original_filename'       => 'fixture-new.vtt',
						'original_mime_type'      => 'text/vtt',
						'original_sha256'         => $new_hash,
						'canonical_format'        => 'text/vtt',
						'canonical_source_hash'   => $new_hash,
					),
				);
				$expected_new      = $row( $seed, 'item_versions', $predecessor );
				foreach ( array(
					'id'                => (string) $successor,
					'provider_managed'  => '1',
					'source_value'      => 'protected-local://' . $folder . $name,
					'original_filename' => $name,
					'variant_label'     => (string) ( $expected_new['variant_label'] ?? '' ),
					'source_hash'       => $new_hash,
					'source_metadata'   => wp_json_encode( $expected_metadata ),
					'date_created'      => $new['date_created'],
				) as $field => $value ) {
					$expected_new[ $field ] = $value;
				}
				editorial_rehearsal_assert( $new === $expected_new && $new['date_created'] >= $started && $new['date_created'] <= $finished && is_file( $new_path ) && hash_file( 'sha256', $new_path ) === $new_hash, 'prepared_authority:successor_full_postimage_failed' );
				$fingerprint    = hash(
					'sha256',
					wp_json_encode(
						array(
							'item_id'                  => 0,
							'expected_version_id'      => $predecessor,
							'expected_source_hash'     => $old_hash,
							'canonical_language_code'  => 'en',
							'canonical_timeline_group' => 'original',
							'actor_user_id'            => $actor,
							'actor_context'            => $context,
							'new_source_hash'          => $new_hash,
						)
					)
				);
				$expected_audit = array(
					'id'                     => $audit['id'],
					'item_id'                => '0',
					'predecessor_version_id' => (string) $predecessor,
					'successor_version_id'   => (string) $successor,
					'expected_source_hash'   => $old_hash,
					'new_source_hash'        => $new_hash,
					'language_code'          => 'en',
					'timeline_group'         => 'original',
					'revision_key'           => $key,
					'request_hash'           => $fingerprint,
					'actor_user_id'          => (string) $actor,
					'actor_context'          => $context,
					'date_created'           => $audit['date_created'],
				);
				ksort( $expected_audit );
				$sorted_audit = $audit;
				ksort( $sorted_audit );
				$receipt = array(
					'new_version_id'         => $successor,
					'predecessor_version_id' => $predecessor,
					'old_source_hash'        => $old_hash,
					'new_source_hash'        => $new_hash,
					'language_code'          => 'en',
					'timeline_group'         => 'original',
					'revision_key'           => $key,
					'idempotent_replay'      => false,
				);
				editorial_rehearsal_assert( $expected_audit === $sorted_audit && $result === $receipt && $audit['date_created'] >= $started && $audit['date_created'] <= $finished && 2 === $dml, 'prepared_authority:audit_or_legacy_receipt_failed' );
				$expected['item_versions'][]          = $new;
				$expected['lms_subtitle_revisions'][] = $audit;
				$expected['item_versions']            = editorial_rehearsal_import_type_rows( $expected['item_versions'] );
				$expected['lms_subtitle_revisions']   = editorial_rehearsal_import_type_rows( $expected['lms_subtitle_revisions'] );
				$expected_files                       = $before_files;
				$expected_files[ $new_path ]          = array(
					'size' => strlen( $new_bytes ),
					'hash' => $new_hash,
				);
				ksort( $expected_files );
				editorial_rehearsal_assert( $after === $expected && $expected_files === $file_state(), 'prepared_authority:committed_full_census_or_files_delta_failed' );
				$replay_before                = $file_state();
				$receipt['idempotent_replay'] = true;
				$dml                          = 0;
				add_filter( 'query', $filter, PHP_INT_MAX );
				$replayed = ( new Free_Library_Media_Service( false ) )->replace_lms_source_subtitle_revision( $input );
				remove_filter( 'query', $filter, PHP_INT_MAX );
				if ( null !== $fixture_failure ) {
					throw $fixture_failure;
				}
				editorial_rehearsal_assert( $receipt === $replayed && 0 === $dml && 0 === $ddl && $after === $census( $observer ) && $replay_before === $file_state(), 'prepared_authority:replay_not_exact_noop' );
				if ( 'staff_lock_retained' === $case ) {
					$unlock_started = (string) $observer->get_var( 'SELECT CURRENT_TIMESTAMP' );
					editorial_rehearsal_assert(
						$lock_proved && $current_staff_reads > 0 && 1 === $observer->update(
							$tables['network_course_staff'],
							array( 'status' => 'inactive' ),
							array(
								'id'     => $staff,
								'status' => 'active',
							)
						) && '' === $observer->last_error,
						'prepared_authority:postcommit_staff_unlock_unproved'
					);
					$staff_after                  = $row( $census( $observer ), 'network_course_staff', $staff );
					$expected_staff               = $row( $after, 'network_course_staff', $staff );
					$expected_staff['status']     = 'inactive';
					$expected_staff['updated_at'] = $staff_after['updated_at'];
					editorial_rehearsal_assert( $staff_after === $expected_staff && $staff_after['updated_at'] >= $unlock_started && $staff_after['updated_at'] <= (string) $observer->get_var( 'SELECT CURRENT_TIMESTAMP' ), 'prepared_authority:postcommit_staff_delta_failed' );
					$replace( $expected, 'network_course_staff', $expected_staff );
					editorial_rehearsal_assert( $expected === $census( $observer ) && $expected === $census( $primary ), 'prepared_authority:postcommit_unlock_census_failed' );
				}
				if ( $receipt_first ) {
					$before_recovery       = $census( $observer );
					$before_recovery_files = $file_state();
					$dml                   = 0;
					add_filter( 'query', $filter, PHP_INT_MAX );
					$value = $recover->invoke( $service, $journal, 'fixture_cancellation', 'cancelled' );
					remove_filter( 'query', $filter, PHP_INT_MAX );
					if ( null !== $fixture_failure ) {
						throw $fixture_failure;
					}
					editorial_rehearsal_assert( is_wp_error( $value ) && 'source_subtitle_reconciliation_pending' === $value->get_error_code() && 503 === (int) ( $value->get_error_data()['status'] ?? 0 ) && $network_journal_lock && $absence_under_lock && 0 === $dml && 0 === $ddl && $before_recovery === $census( $observer ) && $before_recovery === $census( $primary ) && $before_recovery_files === $file_state() && false === Free_Library_Transaction_State::is_active( $primary ), 'prepared_authority:receipt_cancellation_race_not_pending' );
				}
			} elseif ( $cancelled_first ) {
				$expected_source                     = $row( $seed, 'network_media_sources', $source );
				$expected_source['readiness_status'] = 'ready';
				$expected_source['updated_at']       = $row( $after, 'network_media_sources', $source )['updated_at'];
				$replace( $expected, 'network_media_sources', $expected_source );
				$expected_journal                 = $journal;
				$expected_journal['state']        = 'cancelled';
				$expected_journal['failure_code'] = 'fixture_cancellation';
				$replace( $expected, 'network_source_subtitle_revisions', $expected_journal );
				editorial_rehearsal_assert( $expected_source['updated_at'] >= $sql_started && $expected_source['updated_at'] <= $sql_finished && true === $result && $network_journal_lock && $absence_under_lock && 2 === $dml && $after === $expected && $before_files === $file_state(), 'prepared_authority:cancellation_first_delta_failed' );
				$dml = 0;
				add_filter( 'query', $filter, PHP_INT_MAX );
				$value = ( new Free_Library_Media_Service( false ) )->replace_lms_source_subtitle_revision( $input );
				remove_filter( 'query', $filter, PHP_INT_MAX );
				if ( null !== $fixture_failure ) {
					throw $fixture_failure;
				}
				editorial_rehearsal_assert( is_wp_error( $value ) && 'lms_source_subtitle_revision_conflict' === $value->get_error_code() && 409 === (int) ( $value->get_error_data()['status'] ?? 0 ) && 0 === $dml && 0 === $ddl && $after === $census( $primary ) && $after === $census( $observer ) && $before_files === $file_state() && false === Free_Library_Transaction_State::is_active( $primary ), 'prepared_authority:cancelled_journal_admitted_new_revision' );
			} else {
				editorial_rehearsal_assert( is_wp_error( $result ) && 'lms_source_subtitle_revision_forbidden' === $result->get_error_code() && 403 === (int) ( $result->get_error_data()['status'] ?? 0 ) && 0 === $dml, 'prepared_authority:current_denial_failed' );
				$expected_files = $before_files;
				if ( 'staff_current_revoked' === $case ) {
					$staff_after                  = $row( $after, 'network_course_staff', $staff );
					$expected_staff               = $row( $seed, 'network_course_staff', $staff );
					$expected_staff['status']     = 'inactive';
					$expected_staff['updated_at'] = $staff_after['updated_at'];
					editorial_rehearsal_assert( $staff_after === $expected_staff && $staff_after['updated_at'] >= $sql_started && $staff_after['updated_at'] <= $sql_finished && $revoked_current && 1 === $current_staff_reads && $cached === $repository->get( $course, $actor, true ) && IARF_LMS_Access_Policy::can_manage( (object) $row( $seed, 'network_courses', $course ), $actor ) && is_file( $new_path ) && hash_file( 'sha256', $new_path ) === $new_hash, 'prepared_authority:cached_allow_or_retained_staging_not_witnessed' );
					$replace( $expected, 'network_course_staff', $expected_staff );
					$expected_files[ $new_path ] = array(
						'size' => strlen( $new_bytes ),
						'hash' => $new_hash,
					);
					ksort( $expected_files );
				}
				$files_after = $file_state();
				editorial_rehearsal_assert( $after === $expected && $expected_files === $files_after, 'prepared_authority:denial_full_census_or_files_delta_failed (' . ( $after === $expected ? 'census equal' : 'census differs' ) . '; file delta: ' . implode( ',', array_map( static fn( string $path ): string => substr( $path, strlen( $directory ) ), array_keys( array_diff_key( $expected_files, $files_after ) + array_diff_key( $files_after, $expected_files ) ) ) ) . ')' );
			}
			IARF_LMS_Course_Staff_Repository::end_read_scope();
			$scope  = false;
			$filter = null;
			editorial_rehearsal_assert( false !== $observer->query( 'SET SESSION innodb_lock_wait_timeout=' . $old_timeout ) && $primary === $GLOBALS['wpdb'] && get_current_user_id() === $actor && false === Free_Library_Transaction_State::is_active( $primary ) && false === Free_Library_Transaction_State::is_active( $observer ) && 0 === $http_attempts && get_option( 'cron' ) === $cron, 'prepared_authority:case_context_changed' );
			$cases[ $case ] = array(
				'outcome'                                  => $success ? 'committed' : ( $cancelled_first ? 'cancelled_then_denied' : 'denied' ),
				'predecessor_full_row_and_bytes_unchanged' => true,
				'full_census_verified'                     => true,
				'current_staff_read_count'                 => $current_staff_reads,
				'native_staff_lock_1205'                   => $lock_proved,
				'observer_revocation_committed'            => $revoked_current,
				'recovery_journal_and_current_receipt_lock' => $network_journal_lock && $absence_under_lock,
				'physical_copies_retained'                 => $success || $revoked_current,
				'sql_ddl_count'                            => $ddl,
			);
		}
	} finally {
		if ( null !== $filter ) {
			remove_filter( 'query', $filter, PHP_INT_MAX );
		}
		if ( $scope ) {
			IARF_LMS_Course_Staff_Repository::end_read_scope();
		}
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore only the captured disposable connection before owned cleanup.
		$GLOBALS['wpdb'] = $primary;
		foreach ( $connections as $db ) {
			if ( false !== Free_Library_Transaction_State::is_active( $db ) ) {
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
		}
		$cleanup();
		editorial_rehearsal_import_type_cache_restore( $primary, $cache );
		if ( null !== $upload_filter ) {
			remove_filter( 'upload_dir', $upload_filter, PHP_INT_MAX );
		}
		if ( null !== $private_filter ) {
			remove_filter( 'free_library_private_media_root', $private_filter, PHP_INT_MAX );
		}
		foreach ( $connections as $index => $db ) {
			editorial_rehearsal_import_type_isolation( $db, $levels[ $index ] );
			editorial_rehearsal_assert( false !== $db->query( 'SET SESSION autocommit=' . $autocommit[ $index ] ), 'prepared_authority:autocommit_restore_failed' );
			$db->suppress_errors( $suppression[ $index ] );
		}
		editorial_rehearsal_assert( false !== $observer->query( 'SET SESSION innodb_lock_wait_timeout=' . $old_timeout ), 'prepared_authority:timeout_restore_failed' );
		wp_set_current_user( $previous_user );
		umask( $old_umask );
		remove_filter( 'pre_http_request', $block_http, PHP_INT_MAX );
	}
	foreach ( $connections as $index => $db ) {
		editorial_rehearsal_assert( $entry === $census( $db ) && false === Free_Library_Transaction_State::is_active( $db ) && editorial_rehearsal_import_type_isolation( $db ) === $levels[ $index ] && (int) $db->get_var( 'SELECT @@SESSION.autocommit' ) === $autocommit[ $index ] && $suppression[ $index ] === $db->suppress_errors, 'prepared_authority:final_census_or_session_drift' );
	}
	editorial_rehearsal_assert( $primary === $GLOBALS['wpdb'] && get_current_user_id() === $previous_user && umask() === $old_umask && (int) $observer->get_var( 'SELECT @@SESSION.innodb_lock_wait_timeout' ) === $old_timeout && editorial_rehearsal_import_type_cache_rows( $primary ) === $cache && get_option( 'cron' ) === $cron && array( get_option( 'upload_path' ), get_option( 'upload_url_path' ), get_option( 'uploads_use_yearmonth_folders' ) ) === $upload_options && ! is_dir( $directory ) && 0 === $http_attempts, 'prepared_authority:final_restoration_failed' );
	return array(
		'cases'                   => $cases,
		'full_census_table_count' => count( $tables ),
		'cleanup_verified'        => true,
		'sessions_principal_global_cache_cron_uploads_restored' => true,
		'http_attempts'           => $http_attempts,
	);
}
