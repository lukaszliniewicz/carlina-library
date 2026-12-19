<?php
/**
 * Fixed native rehearsal for PDF cover recovery across retired item markers.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

/** Read and verify the three historical item marker columns.
 *
 * @param bool $expected_present Whether all three markers should exist.
 */
function filecmd_cover_recovery_columns( bool $expected_present ): array {
	global $wpdb;
	$table = filecmd_table( 'items' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The disposable rehearsal checks the physical schema directly.
	$columns = $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i', $table ), ARRAY_A );
	filecmd_assert( is_array( $columns ) && '' === (string) $wpdb->last_error, 'Cover recovery schema inspection failed.' );
	$names = array();
	foreach ( $columns as $column ) {
		if ( is_array( $column ) && isset( $column['Field'] ) ) {
			$names[] = (string) $column['Field'];
		}
	}
	$markers = array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' );
	foreach ( $markers as $marker ) {
		if ( $expected_present ) {
			filecmd_assert( in_array( $marker, $names, true ), 'Cover recovery marker schema did not match the expected state.' );
		} else {
			filecmd_assert( ! in_array( $marker, $names, true ), 'Cover recovery marker schema did not match the expected state.' );
		}
	}
	return $names;
}

/** Capture the exact rows whose immutability is part of the refusal contract.
 *
 * @param int $item_id Item identifier.
 * @param int $old_id Predecessor version identifier.
 * @param int $new_id Successor version identifier.
 */
function filecmd_cover_recovery_rows( int $item_id, int $old_id, int $new_id ): array {
	return array(
		'item' => filecmd_row( filecmd_table( 'items' ), $item_id ),
		'old'  => filecmd_row( filecmd_table( 'item_versions' ), $old_id ),
		'new'  => filecmd_row( filecmd_table( 'item_versions' ), $new_id ),
	);
}

/** Fields identifying the two original local PDF sources.
 *
 * @param array $row Version row.
 */
function filecmd_cover_recovery_source_identity( array $row ): array {
	$fields = array( 'source_type', 'source_value', 'source_hash', 'is_encrypted' );
	return array_intersect_key( $row, array_fill_keys( $fields, true ) );
}

/** Confirm that an operation retained each physical synthetic PDF unchanged.
 *
 * @param array $file Synthetic PDF fixture.
 */
function filecmd_cover_recovery_assert_pdf( array $file ): void {
	$actual_sha256 = is_file( (string) $file['path'] ) ? hash_file( 'sha256', (string) $file['path'] ) : false;
	filecmd_assert(
		is_string( $actual_sha256 ) && hash_equals( (string) $file['sha256'], $actual_sha256 ),
		'Synthetic PDF bytes changed during cover recovery.'
	);
}

/** Run one fixed replacement/rollback case.
 *
 * @param string     $name Case label used only in fixture identities.
 * @param int        $actor Admin fixture user ID.
 * @param bool       $markers_present Whether legacy marker columns exist.
 * @param array|null $marker_seed Present-schema marker values, including NULL values.
 * @param array|null $historical_marker One deliberate nonempty historical marker for refusal cases.
 */
function filecmd_cover_recovery_case( string $name, int $actor, bool $markers_present, ?array $marker_seed, ?array $historical_marker = null ): array {
	global $wpdb;
	$old_file = null;
	$new_file = null;
	try {
		$old_file           = filecmd_write_storage_pdf( 'cover-recovery-old-' . $name );
		$new_file           = filecmd_write_storage_pdf( 'cover-recovery-new-' . $name );
		$item_id            = filecmd_item( 'cover-recovery-' . $name . '-' . bin2hex( random_bytes( 4 ) ), $actor );
		$old_id             = filecmd_version( $item_id, $actor, 'cover-recovery-old.pdf', $old_file['ref'] );
		$new_id             = filecmd_version( 0, $actor, 'cover-recovery-new.pdf', $new_file['ref'] );
		$provenance         = array(
			'version_id'     => $old_id,
			'fingerprint'    => str_repeat( 'c', 64 ),
			'cover_sha256'   => str_repeat( 'e', 64 ),
			'cover_identity' => str_repeat( 'f', 64 ),
		);
		$initial            = array(
			'thumbnail_path' => 'covers/fixture-before.jpg',
			'og_image_path'  => 'covers/fixture-before-og.jpg',
			'extra_data'     => wp_json_encode( array( 'item_pdf_cover_v1' => $provenance ) ),
		);
		$normalized_markers = array(
			'thumbnail_id'        => (int) ( $marker_seed['thumbnail_id'] ?? 0 ),
			'thumbnail_gdrive_id' => (string) ( $marker_seed['thumbnail_gdrive_id'] ?? '' ),
			'og_thumbnail_id'     => (int) ( $marker_seed['og_thumbnail_id'] ?? 0 ),
		);
		if ( $markers_present ) {
			filecmd_assert( is_array( $marker_seed ), 'Present-schema case has no marker seed.' );
			$initial = array_merge( $initial, $marker_seed );
		}
		$items_table = filecmd_table( 'items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The fixture seeds one disposable item row.
		filecmd_assert( 1 === (int) $wpdb->update( $items_table, $initial, array( 'id' => $item_id ) ), 'Cover fixture seed failed.' );
		filecmd_assert( '' === (string) $wpdb->last_error, 'Cover fixture seed failed.' );

		$item_before = filecmd_row( $items_table, $item_id );
		$old_before  = filecmd_row( filecmd_table( 'item_versions' ), $old_id );
		$new_before  = filecmd_row( filecmd_table( 'item_versions' ), $new_id );
		filecmd_assert(
			1 === (int) $item_before['content_revision']
			&& $actor === (int) $item_before['author_id']
			&& $item_id === (int) $old_before['item_id']
			&& 'ready' === (string) $old_before['readiness_status']
			&& 1 === (int) $old_before['is_primary']
			&& 0 === (int) $new_before['item_id']
			&& 'ready' === (string) $new_before['readiness_status'],
			'Cover fixture did not start from revision one with an attached primary and detached staged PDF.'
		);
		$old_identity         = filecmd_cover_recovery_source_identity( $old_before );
		$new_identity         = filecmd_cover_recovery_source_identity( $new_before );
		$expected_prior_cover = array(
			'thumbnail_path'      => 'covers/fixture-before.jpg',
			'thumbnail_id'        => $normalized_markers['thumbnail_id'],
			'thumbnail_gdrive_id' => $normalized_markers['thumbnail_gdrive_id'],
			'og_image_path'       => 'covers/fixture-before-og.jpg',
			'og_thumbnail_id'     => $normalized_markers['og_thumbnail_id'],
			'provenance'          => $provenance,
		);

		$replace_key = 'cover-replace-' . bin2hex( random_bytes( 8 ) );
		$replace     = filecmd_require_success(
			filecmd_dispatch(
				'replace',
				$item_id,
				array(
					'old_version_id'    => $old_id,
					'staged_version_id' => $new_id,
					'expected_revision' => 1,
					'idempotency_key'   => $replace_key,
					'expected_sha256'   => $new_file['sha256'],
				),
				$actor
			),
			'Cover recovery replacement failed'
		);
		filecmd_assert( true === ( $replace['cover_cleared'] ?? false ), 'Replacement did not report its cover clear.' );
		$item_replaced     = filecmd_row( $items_table, $item_id );
		$old_replaced      = filecmd_row( filecmd_table( 'item_versions' ), $old_id );
		$new_replaced      = filecmd_row( filecmd_table( 'item_versions' ), $new_id );
		$extra_replaced    = json_decode( (string) ( $item_replaced['extra_data'] ?? '' ), true );
		$old_meta_replaced = filecmd_version_meta( $old_replaced );
		filecmd_assert(
			2 === (int) $item_replaced['content_revision']
			&& '' === (string) $item_replaced['thumbnail_path']
			&& '' === (string) $item_replaced['og_image_path']
			&& is_array( $extra_replaced )
			&& ! array_key_exists( 'item_pdf_cover_v1', $extra_replaced )
			&& ( $old_meta_replaced['pdf_replacement']['prior_cover'] ?? null ) === $expected_prior_cover
			&& (int) $new_replaced['item_id'] === $item_id
			&& 1 === (int) $new_replaced['is_primary']
			&& 0 === (int) $old_replaced['is_primary']
			&& filecmd_cover_recovery_source_identity( $old_replaced ) === $old_identity
			&& filecmd_cover_recovery_source_identity( $new_replaced ) === $new_identity,
			'Replacement did not clear and preserve the exact prior cover tuple and PDF identities.'
		);
		if ( $markers_present ) {
			filecmd_assert(
				0 === (int) $item_replaced['thumbnail_id']
				&& '' === (string) $item_replaced['thumbnail_gdrive_id']
				&& 0 === (int) $item_replaced['og_thumbnail_id'],
				'Replacement did not clear the present cover markers.'
			);
		} else {
			foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $field ) {
				filecmd_assert( ! array_key_exists( $field, $item_replaced ), 'Replacement recreated an absent cover marker.' );
			}
		}
		filecmd_cover_recovery_assert_pdf( $old_file );
		filecmd_cover_recovery_assert_pdf( $new_file );

		$rollback_params = array(
			'replacement_version_id' => $new_id,
			'expected_revision'      => 2,
			'idempotency_key'        => 'cover-rollback-' . bin2hex( random_bytes( 8 ) ),
		);
		if ( null !== $historical_marker ) {
			$old_meta_replaced['pdf_replacement']['prior_cover'][ $historical_marker['field'] ] = $historical_marker['value'];
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The refusal fixture changes only the historical metadata tuple.
			$metadata_update = $wpdb->update(
				filecmd_table( 'item_versions' ),
				array( 'source_metadata' => wp_json_encode( $old_meta_replaced ) ),
				array( 'id' => $old_id )
			);
			filecmd_assert( 1 === (int) $metadata_update, 'Historical cover marker fixture write failed.' );
			filecmd_assert( '' === (string) $wpdb->last_error, 'Historical cover marker fixture write failed.' );
			$before_refusal = filecmd_cover_recovery_rows( $item_id, $old_id, $new_id );
			$rollback_error = filecmd_error( filecmd_dispatch( 'rollback', $item_id, $rollback_params, $actor ) );
			filecmd_assert(
				array(
					'error_code' => 'item_file_cover_recovery_requires_conversion',
					'status'     => 409,
				) === $rollback_error,
				'Historical nonempty cover marker did not return the conversion conflict.'
			);
			$after_refusal = filecmd_cover_recovery_rows( $item_id, $old_id, $new_id );
			filecmd_assert( $before_refusal === $after_refusal, 'Refused rollback wrote an item, predecessor, successor, receipt, or cover history change.' );
			$old_meta_after_refusal = filecmd_version_meta( $after_refusal['old'] );
			filecmd_assert( ! isset( $old_meta_after_refusal['pdf_replacement_history'] ), 'Refused rollback added cover restore history.' );
			filecmd_cover_recovery_assert_pdf( $old_file );
			filecmd_cover_recovery_assert_pdf( $new_file );
			return array(
				'replace'              => true,
				'rollback_refused_409' => true,
				'rows_unchanged'       => true,
			);
		}

		$rollback = filecmd_require_success(
			filecmd_dispatch( 'rollback', $item_id, $rollback_params, $actor ),
			'Cover recovery rollback failed'
		);
		filecmd_assert( true === ( $rollback['cover_restored'] ?? false ), 'Rollback did not report the cover restoration.' );
		$item_rolled_back  = filecmd_row( $items_table, $item_id );
		$old_rolled_back   = filecmd_row( filecmd_table( 'item_versions' ), $old_id );
		$new_rolled_back   = filecmd_row( filecmd_table( 'item_versions' ), $new_id );
		$extra_rolled_back = json_decode( (string) ( $item_rolled_back['extra_data'] ?? '' ), true );
		filecmd_assert(
			3 === (int) $item_rolled_back['content_revision']
			&& 'covers/fixture-before.jpg' === (string) $item_rolled_back['thumbnail_path']
			&& 'covers/fixture-before-og.jpg' === (string) $item_rolled_back['og_image_path']
			&& is_array( $extra_rolled_back )
			&& ( $extra_rolled_back['item_pdf_cover_v1'] ?? null ) === $provenance
			&& 'ready' === (string) $old_rolled_back['readiness_status']
			&& 1 === (int) $old_rolled_back['is_primary']
			&& 'trashed' === (string) $new_rolled_back['readiness_status']
			&& 0 === (int) $new_rolled_back['is_primary']
			&& filecmd_cover_recovery_source_identity( $old_rolled_back ) === $old_identity
			&& filecmd_cover_recovery_source_identity( $new_rolled_back ) === $new_identity,
			'Rollback did not restore the cover and prior primary while retaining both PDFs.'
		);
		if ( $markers_present ) {
			filecmd_assert(
				$normalized_markers['thumbnail_id'] === (int) $item_rolled_back['thumbnail_id']
				&& $normalized_markers['thumbnail_gdrive_id'] === (string) $item_rolled_back['thumbnail_gdrive_id']
				&& $normalized_markers['og_thumbnail_id'] === (int) $item_rolled_back['og_thumbnail_id'],
				'Rollback did not restore or normalize the present cover markers.'
			);
		} else {
			foreach ( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ) as $field ) {
				filecmd_assert( ! array_key_exists( $field, $item_rolled_back ), 'Rollback recreated an absent cover marker.' );
			}
		}
		filecmd_cover_recovery_assert_pdf( $old_file );
		filecmd_cover_recovery_assert_pdf( $new_file );

		if ( ! $markers_present ) {
			$after_rollback = filecmd_cover_recovery_rows( $item_id, $old_id, $new_id );
			$replay         = filecmd_require_success(
				filecmd_dispatch( 'rollback', $item_id, $rollback_params, $actor ),
				'Absent-schema rollback replay failed'
			);
			filecmd_assert( true === ( $replay['replay'] ?? false ), 'Absent-schema rollback replay was not identified as an exact replay.' );
			filecmd_assert( filecmd_cover_recovery_rows( $item_id, $old_id, $new_id ) === $after_rollback, 'Absent-schema rollback replay changed stored rows.' );
		}
		return array(
			'replace'      => true,
			'rollback'     => true,
			'exact_replay' => ! $markers_present,
		);
	} finally {
		if ( is_array( $old_file ) ) {
			filecmd_cleanup_storage_ref( (string) $old_file['ref'] );
		}
		if ( is_array( $new_file ) ) {
			filecmd_cleanup_storage_ref( (string) $new_file['ref'] );
		}
	}
}

/**
 * Run the exact present-schema and post-conversion acceptance cases.
 *
 * @param array<string, int> $users Bootstrapped rehearsal users.
 * @return array<string, mixed> Compact case results and actual absent columns.
 */
function filecmd_cover_recovery_cases( array $users ): array {
	global $wpdb;
	filecmd_assert( isset( $users['admin'] ) && (int) $users['admin'] > 0, 'Cover recovery admin fixture is unavailable.' );
	filecmd_assert(
		defined( 'DB_NAME' ) && 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ),
		'Cover recovery requires the exact disposable rehearsal database name.'
	);
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Rehearsal scope must match the actual selected database.
	$database = $wpdb->get_var( 'SELECT DATABASE()' );
	filecmd_assert(
		'' === (string) $wpdb->last_error
		&& 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) $database )
		&& hash_equals( (string) DB_NAME, (string) $database ),
		'Cover recovery database identity did not match the disposable rehearsal database.'
	);
	filecmd_cover_recovery_columns( true );

	$cases                     = array();
	$cases['present_positive'] = filecmd_cover_recovery_case(
		'present-positive',
		(int) $users['admin'],
		true,
		array(
			'thumbnail_id'        => 101,
			'thumbnail_gdrive_id' => 'fixture-history-drive',
			'og_thumbnail_id'     => 102,
		)
	);
	$cases['present_null']     = filecmd_cover_recovery_case(
		'present-null',
		(int) $users['admin'],
		true,
		array(
			'thumbnail_id'        => null,
			'thumbnail_gdrive_id' => null,
			'og_thumbnail_id'     => null,
		)
	);

	filecmd_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Cover recovery DDL requires an idle database transaction.' );
	filecmd_cover_recovery_columns( true );
	$items_table = filecmd_table( 'items' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- This one-time schema contraction is the fixed disposable rehearsal protocol.
	$altered = $wpdb->query(
		$wpdb->prepare(
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- This one-time schema contraction is the fixed disposable rehearsal protocol.
			'ALTER TABLE %i DROP COLUMN thumbnail_id, DROP COLUMN thumbnail_gdrive_id, DROP COLUMN og_thumbnail_id',
			$items_table
		)
	);
	filecmd_assert( false !== $altered && '' === (string) $wpdb->last_error, 'Cover recovery marker-column conversion failed.' );
	$column_names = filecmd_cover_recovery_columns( false );

	$cases['absent_zero']                     = filecmd_cover_recovery_case( 'absent-zero', (int) $users['admin'], false, null );
	$cases['absent_thumbnail_id_history']     = filecmd_cover_recovery_case(
		'absent-thumbnail-id-history',
		(int) $users['admin'],
		false,
		null,
		array(
			'field' => 'thumbnail_id',
			'value' => 101,
		)
	);
	$cases['absent_thumbnail_gdrive_history'] = filecmd_cover_recovery_case(
		'absent-thumbnail-gdrive-history',
		(int) $users['admin'],
		false,
		null,
		array(
			'field' => 'thumbnail_gdrive_id',
			'value' => 'fixture-history-drive',
		)
	);
	$cases['absent_og_thumbnail_id_history']  = filecmd_cover_recovery_case(
		'absent-og-thumbnail-id-history',
		(int) $users['admin'],
		false,
		null,
		array(
			'field' => 'og_thumbnail_id',
			'value' => 102,
		)
	);

	return array(
		'cases'                    => $cases,
		'absent_columns_confirmed' => array_values( array_diff( array( 'thumbnail_id', 'thumbnail_gdrive_id', 'og_thumbnail_id' ), $column_names ) ),
	);
}
