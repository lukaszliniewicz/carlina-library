<?php
/**
 * Native retained-reference proof after the cover-recovery marker contraction.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

/**
 * Prove surviving author markers, absent-marker deferral and retained metadata.
 *
 * The existing runner owns and disposes of this entire synthetic database.
 * No provider, attachment, rendering or live-site operation is part of this proof.
 *
 * @param array<string,int> $users Bootstrapped fixture principals.
 * @return array<string,bool|int> Fixed native evidence.
 */
function filecmd_image_reference_cases( array $users ): array {
	global $wpdb;
	filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Image reference proof requires its idle disposable database.' );
	filecmd_cover_recovery_columns( false );
	$authors = filecmd_table( 'authors' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect the fixed disposable author table before its bounded contraction.
	$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $authors ) );
	filecmd_assert( is_array( $columns ) && '' === $wpdb->last_error && ! array_diff( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), $columns ), 'Image reference proof requires all three author markers initially.' );
	$drive      = 'fixture-image-audit-' . bin2hex( random_bytes( 8 ) );
	$attachment = 999991;
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- This synthetic author belongs to the disposable database only.
	$inserted = $wpdb->insert(
		$authors,
		array(
			'name'            => 'Image reference fixture',
			'slug'            => 'image-reference-' . bin2hex( random_bytes( 8 ) ),
			'photo_path'      => '',
			'og_photo_path'   => '',
			'photo_id'        => 0,
			'photo_gdrive_id' => $drive,
			'og_photo_id'     => $attachment,
		)
	);
	filecmd_assert( 1 === $inserted && '' === $wpdb->last_error, 'Image reference author seed failed.' );
	filecmd_assert( true === Free_Library_External_Media_Cleanup::enqueue_google_drive_retirement( $drive, 'fixture_image_reference' ), 'Image reference Drive intent could not be journaled.' );
	filecmd_assert( true === Free_Library_External_Media_Cleanup::enqueue_media_library_staging( $attachment, 'fixture_image_reference', 0 ), 'Image reference attachment intent could not be journaled.' );
	$queue = get_option( Free_Library_External_Media_Cleanup::QUEUE_OPTION );
	filecmd_assert( is_array( $queue ), 'Image reference journal is unavailable.' );
	$read_queue = static function () use ( $wpdb ): string {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare the durable option bytes independently of WordPress's option cache.
		$value = $wpdb->get_var( $wpdb->prepare( 'SELECT option_value FROM %i WHERE option_name = %s', $wpdb->options, Free_Library_External_Media_Cleanup::QUEUE_OPTION ) );
		filecmd_assert( is_string( $value ) && '' !== $value && '' === $wpdb->last_error, 'Image reference journal readback failed.' );
		return $value;
	};
	$queue_row  = $read_queue();
	$process    = static function () use ( $drive, $attachment ): array {
		return array(
			Free_Library_External_Media_Cleanup::process_google_drive_id( $drive, true ),
			Free_Library_External_Media_Cleanup::process_media_library_id( $attachment, true ),
		);
	};
	foreach ( $process() as $result ) {
		filecmd_assert( is_array( $result ) && 'referenced' === ( $result['status'] ?? null ) && 1 === ( $result['references'] ?? null ), 'An absent item marker hid a surviving author marker.' );
	}
	filecmd_assert( get_option( Free_Library_External_Media_Cleanup::QUEUE_OPTION ) === $queue, 'Referenced assets changed their retirement journal.' );
	filecmd_assert( $read_queue() === $queue_row, 'Referenced assets changed their durable retirement journal.' );
	filecmd_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Image reference author contraction requires an idle transaction.' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Fixed contraction in the uniquely owned disposable database only.
	$altered = $wpdb->query(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Fixed contraction in the uniquely owned disposable database only.
			'ALTER TABLE %i DROP COLUMN photo_id, DROP COLUMN photo_gdrive_id, DROP COLUMN og_photo_id',
			$authors
		)
	);
	filecmd_assert( false !== $altered && '' === $wpdb->last_error, 'Image reference author contraction failed.' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify actual physical absence, never infer it from a failed count.
	$columns = $wpdb->get_col( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $authors ) );
	filecmd_assert( is_array( $columns ) && '' === $wpdb->last_error && ! array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), $columns ), 'Retired author image markers remain in the schema.' );
	foreach ( $process() as $result ) {
		filecmd_assert(
			array(
				'status' => 'deferred',
				'reason' => 'reference_write_coordination_required',
			) === $result,
			'An absent-marker zero-reference snapshot authorized deletion or lost its intent.'
		);
	}
	filecmd_assert( get_option( Free_Library_External_Media_Cleanup::QUEUE_OPTION ) === $queue, 'Deferred assets changed their retirement journal.' );
	filecmd_assert( $read_queue() === $queue_row, 'Deferred assets changed their durable retirement journal.' );
	filecmd_version(
		0,
		$users['admin'],
		'original-reference.pdf',
		'fixture-original-reference',
		null,
		array(
			'source_metadata' => wp_json_encode(
				array(
					'original_source_type'  => 'google_drive',
					'original_source_value' => $drive,
				)
			),
		)
	);
	filecmd_version(
		0,
		$users['admin'],
		'recovery-reference.pdf',
		'fixture-recovery-reference',
		null,
		array( 'source_metadata' => wp_json_encode( array( 'pdf_replacement' => array( 'prior_cover' => array( 'og_thumbnail_id' => $attachment ) ) ) ) )
	);
	foreach ( $process() as $result ) {
		filecmd_assert( is_array( $result ) && 'referenced' === ( $result['status'] ?? null ) && 1 === ( $result['references'] ?? null ), 'Image schema contraction lost a retained original or recovery-cover reference.' );
	}
	filecmd_assert( get_option( Free_Library_External_Media_Cleanup::QUEUE_OPTION ) === $queue, 'Retained metadata references changed their retirement journal.' );
	filecmd_assert( $read_queue() === $queue_row, 'Retained metadata references changed their durable retirement journal.' );
	return array(
		'partial_schema_author_references' => 2,
		'absent_schema_deferred_intents'   => 2,
		'original_and_recovery_references' => 2,
		'physical_columns_absent'          => 6,
		'journal_preserved'                => true,
	);
}
