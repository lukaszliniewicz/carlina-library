<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- This feature fixture includes its scoped database observer.
/**
 * Fixed native rehearsal for the current translation-table retirement.
 *
 * This fixture accepts only its own explicit disposable table, synthetic
 * identities and one protected local subtitle. It performs no provider I/O.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

require_once __DIR__ . '/historical-translation-table-fixture.php';

// phpcs:disable WordPress.Files.FileName.InvalidClassFileName, WordPress.WP.GlobalVariablesOverride.Prohibited, Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- This native fixture keeps narrowly scoped wpdb and LMS-authority doubles with its setup and cleanup helpers.


if ( ! class_exists( 'IARF_LMS_Library_Gateway', false ) ) {
	/** Provides a fixture-local version-one projection authority for the owned-item reproof case. */
	final class IARF_LMS_Library_Gateway {
		public const CONTRACT_VERSION           = 1;
		public const EDITORIAL_REHEARSAL_DOUBLE = true;

			/**
			 * Tracks translation retirement decision for this fixture.
			 *
			 * @var mixed Fixture observer state.
			 */
		public static string $translation_retirement_decision = 'allow';
			/**
			 * Tracks translation retirement calls for this fixture.
			 *
			 * @var mixed Fixture observer state.
			 */
		public static array $translation_retirement_calls = array();

		/**
		 * Fixture helper for contract version.
		 *
		 * @return int Verified fixture result.
		 */
		public static function contract_version(): int {
			return self::CONTRACT_VERSION;
		}

		/**
		 * Fixture helper for readiness.
		 *
		 * @return array Verified fixture result.
		 */
		public static function readiness(): array {
			return array(
				'contract_version'     => self::CONTRACT_VERSION,
				'ready'                => true,
				'status'               => 'ready',
				'reason'               => 'ready',
				'installed_db_version' => 'fixture',
				'required_db_version'  => 'fixture',
			);
		}

		/**
		 * Fixture helper for authorize projection.
		 *
		 * @param mixed $course_id Fixture input.
		 * @param mixed $action Fixture input.
		 * @param mixed $user_id Fixture input.
		 * @return array Verified fixture result.
		 */
		public static function authorize_projection( $course_id, $action, $user_id = null ): array {
			self::$translation_retirement_calls[] = array( (int) $course_id, (string) $action, (int) $user_id );
			$allowed                              = 'allow' === self::$translation_retirement_decision;
			return array(
				'decision'              => self::$translation_retirement_decision,
				'reason'                => $allowed ? 'published_public' : 'policy_denied',
				'course_id'             => (int) $course_id,
				'published_revision_id' => $allowed ? 7 : 0,
			);
		}

		/**
		 * Fixture helper for canonical url.
		 *
		 * @param mixed $course_id Fixture input.
		 * @param mixed $user_id Fixture input.
		 * @return array Verified fixture result.
		 */
		public static function canonical_url( $course_id, $user_id = 0 ): array {
			unset( $user_id );
			return array(
				'decision'              => 'allow',
				'reason'                => 'published_public',
				'course_id'             => (int) $course_id,
				'published_revision_id' => 7,
				'url'                   => 'https://network.invalid/native-fixture/',
			);
		}
	}
}

/**
 * Fixture helper for assert result.
 *
 * @param mixed  $result Fixture input.
 * @param string $operation Fixture input.
 * @param string $digest Fixture input.
 * @param bool   $replay Fixture input.
 * @param int    $selected Fixture input.
 * @return void Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_assert_result( $result, string $operation, string $digest, bool $replay, int $selected = 4 ): void {
	$keys = array( 'schema_version', 'family', 'operation', 'outcome', 'manifest_digest', 'selected_count', 'canonical_count', 'placeholder_count', 'replay' );
	editorial_rehearsal_assert( is_array( $result ), 'Translation retirement result was not an array.' );
	$actual_keys = array_keys( $result );
	sort( $actual_keys, SORT_STRING );
	$expected_keys = $keys;
	sort( $expected_keys, SORT_STRING );
	editorial_rehearsal_assert( $actual_keys === $expected_keys, 'Translation retirement returned an unexpected result shape.' );
	editorial_rehearsal_assert( 1 === $result['schema_version'] && 'translation_table' === $result['family'] && $operation === $result['operation'] && 'completed' === $result['outcome'], 'Translation retirement returned an unexpected operation identity.' );
	editorial_rehearsal_assert( $digest === $result['manifest_digest'] && 1 === preg_match( '/\A[a-f0-9]{64}\z/D', (string) $result['manifest_digest'] ), 'Translation retirement manifest digest was malformed.' );
	editorial_rehearsal_assert( $selected === $result['selected_count'] && 3 === $result['canonical_count'] && 1 === $result['placeholder_count'] && $replay === $result['replay'], 'Translation retirement returned incorrect bounded counts or replay state.' );
}

/**
 * Fixture helper for rows.
 *
 * @param wpdb   $connection Fixture input.
 * @param string $table Fixture input.
 * @param string $order Fixture input.
 * @return array Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_rows( wpdb $connection, string $table, string $order = 'id' ): array {
	$rows = $connection->get_results( $connection->prepare( 'SELECT * FROM %i ORDER BY ' . $order, $table ), ARRAY_A );
	editorial_rehearsal_assert( is_array( $rows ) && '' === $connection->last_error, 'Translation retirement table census failed.' );
	return $rows;
}

/**
 * Fixture helper for rows by id.
 *
 * @param wpdb   $connection Fixture input.
 * @param string $table Fixture input.
 * @param array  $ids Fixture input.
 * @return array Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_rows_by_id( wpdb $connection, string $table, array $ids ): array {
	if ( array() === $ids ) {
		return array();
	}
	$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
	sort( $ids, SORT_NUMERIC );
	$holders = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
	$rows    = $connection->get_results( $connection->prepare( 'SELECT * FROM %i WHERE id IN (' . $holders . ') ORDER BY id', array_merge( array( $table ), $ids ) ), ARRAY_A );
	editorial_rehearsal_assert( is_array( $rows ) && '' === $connection->last_error, 'Translation retirement owned-row census failed.' );
	return $rows;
}

/**
 * Fixture helper for option.
 *
 * @param wpdb   $connection Fixture input.
 * @param string $name Fixture input.
 * @return ?array Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_option( wpdb $connection, string $name ): ?array {
	$row = $connection->get_row( $connection->prepare( 'SELECT option_id,option_name,option_value,autoload FROM %i WHERE option_name=%s LIMIT 2', $connection->options, $name ), ARRAY_A );
	editorial_rehearsal_assert( '' === $connection->last_error, 'Translation retirement raw option read failed.' );
	return is_array( $row ) ? $row : null;
}

/**
 * Fixture helper for set option.
 *
 * @param wpdb    $connection Fixture input.
 * @param string  $name Fixture input.
 * @param ?string $value Fixture input.
 * @param ?array  $before Fixture input.
 * @return void Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_set_option( wpdb $connection, string $name, ?string $value, ?array $before ): void {
	$current = editorial_rehearsal_translation_retirement_option( $connection, $name );
	editorial_rehearsal_assert( $current === $before, 'Translation retirement option changed outside its fixture-owned preimage.' );
	if ( null === $value ) {
		if ( null !== $before ) {
			$result = $connection->delete(
				$connection->options,
				array(
					'option_id'   => (int) $before['option_id'],
					'option_name' => $name,
				)
			);
			editorial_rehearsal_assert( 1 === (int) $result, 'Translation retirement fixture option removal failed.' );
		}
		return;
	}
	if ( null === $before ) {
		$result = $connection->insert(
			$connection->options,
			array(
				'option_name'  => $name,
				'option_value' => $value,
				'autoload'     => 'no',
			)
		);
		editorial_rehearsal_assert( 1 === (int) $result, 'Translation retirement fixture option insertion failed.' );
	} else {
		$result = $connection->update(
			$connection->options,
			array(
				'option_value' => $value,
				'autoload'     => 'no',
			),
			array( 'option_id' => (int) $before['option_id'] )
		);
		editorial_rehearsal_assert( 1 === (int) $result, 'Translation retirement fixture option update failed.' );
	}
}

/**
 * Fixture helper for insert version.
 *
 * @param wpdb   $connection Fixture input.
 * @param string $table Fixture input.
 * @param int    $id Fixture input.
 * @param int    $item_id Fixture input.
 * @param int    $author_id Fixture input.
 * @param array  $overrides Fixture input.
 * @return void Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_insert_version( wpdb $connection, string $table, int $id, int $item_id, int $author_id, array $overrides ): void {
	$fields = array_merge(
		array(
			'id'                  => $id,
			'item_id'             => $item_id,
			'author_id'           => $author_id,
			'file_type'           => 'vtt',
			'source_type'         => 'google_drive',
			'source_value'        => 'fixture-drive-default',
			'is_encrypted'        => 0,
			'original_filename'   => 'subtitle.vtt',
			'language_code'       => 'pl',
			'variant_label'       => 'Fixture subtitle',
			'version_role'        => 'subtitle',
			'is_primary'          => 0,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'source_metadata'     => '{}',
			'readiness_status'    => 'quarantined',
			'playback_compatible' => 0,
			'provider_managed'    => 0,
			'source_hash'         => null,
			'date_created'        => '2026-10-11 12:00:00',
		),
		$overrides
	);
	editorial_rehearsal_assert( 1 === (int) $connection->insert( $table, $fields ), 'Translation retirement canonical version seed failed.' );
}

/**
 * Fixture helper for show create.
 *
 * @param wpdb   $connection Fixture input.
 * @param string $table Fixture input.
 * @return string Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_show_create( wpdb $connection, string $table ): string {
	$row = $connection->get_row( 'SHOW CREATE TABLE `' . str_replace( '`', '``', $table ) . '`', ARRAY_N );
	editorial_rehearsal_assert( is_array( $row ) && isset( $row[1] ) && '' === $connection->last_error, 'Translation retirement schema proof failed.' );
	return (string) preg_replace( '/ AUTO_INCREMENT=\d+/', '', (string) $row[1] );
}

/**
 * Fixture helper for table exists.
 *
 * @param wpdb   $connection Fixture input.
 * @param string $table Fixture input.
 * @return bool Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_table_exists( wpdb $connection, string $table ): bool {
	$rows = $connection->get_results( $connection->prepare( 'SELECT TABLE_NAME AS table_name FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) LIMIT 2', $table ), ARRAY_A );
	editorial_rehearsal_assert( is_array( $rows ) && '' === $connection->last_error && count( $rows ) <= 1, 'Translation retirement physical-table probe failed.' );
	return 1 === count( $rows ) && ( $rows[0]['table_name'] ?? null ) === $table;
}

/**
 * Fixture helper for schema census.
 *
 * @param wpdb  $connection Fixture input.
 * @param array $tables Fixture input.
 * @return array Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_schema_census( wpdb $connection, array $tables ): array {
	$schema = array();
	foreach ( $tables as $table ) {
		$schema[ $table ] = editorial_rehearsal_translation_retirement_show_create( $connection, (string) $table );
	}
	ksort( $schema, SORT_STRING );
	return $schema;
}

/**
 * Fixture helper for auto increment.
 *
 * @param wpdb   $connection Fixture input.
 * @param string $table Fixture input.
 * @return int Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_auto_increment( wpdb $connection, string $table ): int {
	$rows = $connection->get_results( $connection->prepare( 'SELECT AUTO_INCREMENT AS next_id FROM information_schema.TABLES WHERE TABLE_SCHEMA=DATABASE() AND CAST(TABLE_NAME AS BINARY)=CAST(%s AS BINARY) LIMIT 2', $table ), ARRAY_A );
	editorial_rehearsal_assert( is_array( $rows ) && 1 === count( $rows ) && '' === $connection->last_error, 'Translation retirement auto-increment preimage failed.' );
	$next_id = (int) ( $rows[0]['next_id'] ?? 0 );
	editorial_rehearsal_assert( $next_id > 0, 'Translation retirement table has no bounded next identifier.' );
	return $next_id;
}

/**
 * Fixture helper for remove option.
 *
 * @param wpdb   $connection Fixture input.
 * @param string $name Fixture input.
 * @param array  $known_values Fixture input.
 * @return void Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_remove_option( wpdb $connection, string $name, array $known_values ): void {
	$row = editorial_rehearsal_translation_retirement_option( $connection, $name );
	if ( null === $row ) {
		return;
	}
	$value = (string) $row['option_value'];
	editorial_rehearsal_assert( isset( $known_values[ $value ] ), 'Translation retirement cleanup refused an unknown option value.' );
	$deleted = $connection->delete(
		$connection->options,
		array(
			'option_id'    => (int) $row['option_id'],
			'option_name'  => $name,
			'option_value' => $value,
		)
	);
	editorial_rehearsal_assert( 1 === (int) $deleted, 'Translation retirement exact option cleanup failed.' );
	wp_cache_delete( $name, 'options' );
}

/**
 * Fixture helper for reference metadata cases.
 *
 * @param wpdb   $connection Fixture input.
 * @param string $versions_table Fixture input.
 * @param int    $item_id Fixture input.
 * @param int    $actor_id Fixture input.
 * @param string $nonce Fixture input.
 * @param array  $owned_versions Fixture input.
 * @return int Verified fixture result.
 */
function editorial_rehearsal_translation_retirement_reference_metadata_cases( wpdb $connection, string $versions_table, int $item_id, int $actor_id, string $nonce, array &$owned_versions ): int {
	$cases        = 0;
	$insert_probe = static function ( string $label, string $source_value, ?string $metadata ) use ( $connection, $versions_table, $item_id, $actor_id, &$owned_versions ): int {
		$id = max( $owned_versions ) + 1;
		editorial_rehearsal_translation_retirement_insert_version(
			$connection,
			$versions_table,
			$id,
			$item_id,
			$actor_id,
			array(
				'file_type'         => 'pdf',
				'source_type'       => 'local_file',
				'source_value'      => 'protected-local://reference-probe/' . $label . '.pdf',
				'original_filename' => $label . '.pdf',
				'language_code'     => 'und',
				'variant_label'     => 'Reference metadata probe',
				'version_role'      => 'main',
				'readiness_status'  => 'ready',
				'source_metadata'   => $metadata,
			)
		);
		$owned_versions[] = $id;
		return $id;
	};
	$remove_probe = static function ( int $id ) use ( $connection, $versions_table, &$owned_versions ): void {
		$deleted = $connection->delete( $versions_table, array( 'id' => $id ) );
		editorial_rehearsal_assert( 1 === (int) $deleted, 'Translation reference probe cleanup failed.' );
		$owned_versions = array_values( array_diff( $owned_versions, array( $id ) ) );
	};
	$count        = static function ( string $provider, string $source_value ) {
		return Free_Library_External_Media_Cleanup::count_canonical_source_references( $provider, $source_value );
	};

	$nested_value  = 'fixture-drive-nested-' . $nonce;
	$nested_before = $count( 'google_drive', $nested_value );
	editorial_rehearsal_assert( is_int( $nested_before ), 'Nested legacy-translation reference baseline failed.' );
	$nested_metadata = wp_json_encode(
		array(
			'legacy_translation' => array(
				'source_type'  => 'google_drive',
				'source_value' => $nested_value,
			),
		),
		JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	);
	editorial_rehearsal_assert( is_string( $nested_metadata ), 'Nested legacy-translation metadata encoding failed.' );
	$nested_id = $insert_probe( 'nested-' . $nonce, 'fixture-local-nested-' . $nonce, $nested_metadata );
	editorial_rehearsal_assert( $nested_before + 1 === $count( 'google_drive', $nested_value ), 'Nested legacy_translation source pair was not retained.' );
	$remove_probe( $nested_id );
	++$cases;

	$pretty_value  = 'fixture-drive-pretty-' . $nonce;
	$pretty_before = $count( 'google_drive', $pretty_value );
	editorial_rehearsal_assert( is_int( $pretty_before ), 'Pretty JSON reference baseline failed.' );
	$pretty_metadata = wp_json_encode(
		array(
			'original_source_type'  => 'google_drive',
			'original_source_value' => $pretty_value,
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	);
	editorial_rehearsal_assert( is_string( $pretty_metadata ), 'Pretty JSON metadata encoding failed.' );
	$pretty_id = $insert_probe( 'pretty-' . $nonce, 'fixture-local-pretty-' . $nonce, $pretty_metadata );
	editorial_rehearsal_assert( $pretty_before + 1 === $count( 'google_drive', $pretty_value ), 'Pretty-printed original source metadata was not retained.' );
	$remove_probe( $pretty_id );
	++$cases;

	$missing_key_value  = 'fixture-drive-missing-keys-' . $nonce;
	$missing_key_before = $count( 'google_drive', $missing_key_value );
	editorial_rehearsal_assert( is_int( $missing_key_before ), 'Missing-key reference baseline failed.' );
	$missing_key_id = $insert_probe( 'missing-keys-' . $nonce, 'fixture-local-missing-keys-' . $nonce, '{}' );
	editorial_rehearsal_assert( $missing_key_before === $count( 'google_drive', $missing_key_value ), 'Metadata with missing original-source keys falsely granted a reference.' );
	$remove_probe( $missing_key_id );
	++$cases;

	$malformed_value  = 'fixture-drive-malformed-' . $nonce;
	$malformed_before = $count( 'google_drive', $malformed_value );
	editorial_rehearsal_assert( is_int( $malformed_before ), 'Malformed JSON reference baseline failed.' );
	$malformed_id = $insert_probe( 'malformed-' . $nonce, 'fixture-local-malformed-' . $nonce, '{malformed' );
	editorial_rehearsal_assert( $malformed_before + 1 === $count( 'google_drive', $malformed_value ), 'Malformed nonempty metadata did not conservatively retain a provider reference.' );
	$remove_probe( $malformed_id );
	++$cases;

	$nonobject_value  = 'fixture-drive-nonobject-' . $nonce;
	$nonobject_before = $count( 'google_drive', $nonobject_value );
	editorial_rehearsal_assert( is_int( $nonobject_before ), 'Non-object JSON reference baseline failed.' );
	$nonobject_id = $insert_probe( 'nonobject-' . $nonce, 'fixture-local-nonobject-' . $nonce, '[]' );
	editorial_rehearsal_assert( $nonobject_before + 1 === $count( 'google_drive', $nonobject_value ), 'Non-object metadata did not conservatively retain a provider reference.' );
	$remove_probe( $nonobject_id );
	++$cases;

	$attachment_value  = (string) ( 900000000 + random_int( 0, 99999999 ) );
	$attachment_before = $count( 'media_library_id', $attachment_value );
	editorial_rehearsal_assert( is_int( $attachment_before ), 'Attachment reference baseline failed.' );
	$attachment_metadata = wp_json_encode(
		array(
			'original_source_type'  => 'media_library_id',
			'original_source_value' => $attachment_value,
		),
		JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
	);
	editorial_rehearsal_assert( is_string( $attachment_metadata ), 'Attachment source metadata encoding failed.' );
	$attachment_id = $insert_probe( 'attachment-' . $nonce, 'fixture-local-attachment-' . $nonce, $attachment_metadata );
	editorial_rehearsal_assert( $attachment_before + 1 === $count( 'media_library_id', $attachment_value ), 'Original attachment source metadata was not retained.' );
	$remove_probe( $attachment_id );
	++$cases;

	$wrong_provider = $count( 'unreviewed_provider', 'fixture-drive-wrong-provider-' . $nonce );
	editorial_rehearsal_assert( is_wp_error( $wrong_provider ) && 'external_media_cleanup_audit_failed' === $wrong_provider->get_error_code(), 'An unreviewed provider was treated as a clean zero-reference result.' );
	++$cases;

	return $cases;
}

/**
 * Prove exact recovery-cover references using the disposable native connection.
 *
 * @param wpdb $db Native connection.
 * @param int  $version_id Fixture-owned version.
 * @return int Number of independent cases.
 */
function editorial_rehearsal_cover_recovery_references( wpdb $db, int $version_id ): int {
	$table = Free_Library_Database::instance()->get_table_name( 'item_versions' );
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Disposable row preimage must be read from the native connection.
	$before = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $version_id ), ARRAY_A );
	editorial_rehearsal_assert( is_array( $before ) && '' === $db->last_error, 'Recovery-reference fixture could not read its native preimage.' );
	$drive      = 'cover-recovery-' . bin2hex( random_bytes( 6 ) );
	$attachment = '420001';
	$base       = array(
		'google_drive'     => Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', $drive ),
		'media_library_id' => Free_Library_External_Media_Cleanup::count_canonical_source_references( 'media_library_id', $attachment ),
	);
	foreach ( $base as $count ) {
		editorial_rehearsal_assert( is_int( $count ), 'Recovery-reference baseline was not a native count.' );
	}
	$frames = array(
		static fn( $tuple ) => array( 'pdf_replacement' => array( 'prior_cover' => $tuple ) ),
		static fn( $tuple ) => array( 'pdf_replacement_history' => array( array( 'prior_cover' => $tuple ) ) ),
		static fn( $tuple ) => array( 'pdf_replacement_history' => array( array( 'prior_cover_retained' => $tuple ) ) ),
		static fn( $tuple ) => array( 'pdf_replacement_history' => array( array( 'prior_marker' => array( 'prior_cover' => $tuple ) ) ) ),
	);
	$cases  = 0;
	$prove  = static function ( array|string $metadata, string $provider, string $value, int|string $expected ) use ( $db, $table, $version_id, &$cases ): void {
		$encoded = is_array( $metadata ) ? wp_json_encode( $metadata ) : $metadata;
		editorial_rehearsal_assert( is_string( $encoded ), 'Recovery-reference fixture failed JSON encoding.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the fixture-owned version is temporarily changed and independently restored.
		$written = $db->update( $table, array( 'source_metadata' => $encoded ), array( 'id' => $version_id ) );
		editorial_rehearsal_assert( in_array( $written, array( 0, 1 ), true ) && '' === $db->last_error, 'Recovery-reference fixture failed its native write.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Native readback proves the exact synthetic metadata before invoking the real counter.
		$stored = $db->get_var( $db->prepare( 'SELECT source_metadata FROM %i WHERE id = %d', $table, $version_id ) );
		editorial_rehearsal_assert( $encoded === $stored && '' === $db->last_error, 'Recovery-reference fixture write did not persist exact bytes.' );
		$actual  = Free_Library_External_Media_Cleanup::count_canonical_source_references( $provider, $value );
		$matches = is_int( $expected ) ? $expected === $actual : ( is_wp_error( $actual ) && $expected === $actual->get_error_code() );
		editorial_rehearsal_assert( $matches, 'Native recovery-reference case ' . ( $cases + 1 ) . ' for ' . $provider . ' expected ' . $expected . ' but observed ' . ( is_wp_error( $actual ) ? $actual->get_error_code() : (string) $actual ) . '.' );
		++$cases;
	};
	try {
		foreach ( $frames as $frame ) {
			$prove( $frame( array( 'thumbnail_gdrive_id' => $drive ) ), 'google_drive', $drive, $base['google_drive'] + 1 );
			foreach ( array( 'thumbnail_id', 'og_thumbnail_id' ) as $field ) {
				foreach ( array( (int) $attachment, $attachment ) as $value ) {
					$prove( $frame( array( $field => $value ) ), 'media_library_id', $attachment, $base['media_library_id'] + 1 );
				}
			}
		}
		$prove( array( 'unrelated' => array( 'thumbnail_gdrive_id' => $drive ) ), 'google_drive', $drive, $base['google_drive'] );
		$prove( $frames[0]( array( 'thumbnail_gdrive_id' => $drive . '-suffix' ) ), 'google_drive', $drive, $base['google_drive'] );
		$prove( $frames[0]( array( 'unrelated' => $drive ) ), 'google_drive', $drive, $base['google_drive'] );
		$original = array(
			'original_source_type'  => 'google_drive',
			'original_source_value' => $drive,
		);
		$prove( $original + $frames[0]( array( 'thumbnail_gdrive_id' => $drive ) ), 'google_drive', $drive, $base['google_drive'] + 1 );
		foreach ( array( '{invalid', '[]', 'null', '"scalar"' ) as $unknown ) {
			$prove( $unknown, 'google_drive', $drive, $base['google_drive'] + 1 );
		}
		$prove( '{"pdf_replacement":{"prior_cover":{"thumbnail_gdrive_id":9007199254740991}}}', 'google_drive', '9007199254740991', 1 );
		$prove( '{"pdf_replacement":{"prior_cover":{"thumbnail_gdrive_id":9007199254740991}}}', 'google_drive', '9007199254740990', 0 );
		$prove( '{"pdf_replacement":{"prior_cover":{"thumbnail_gdrive_id":9007199254740992}}}', 'google_drive', '9007199254740992', 'external_media_cleanup_audit_failed' );
		$prove( '{"pdf_replacement":{"prior_cover":{"thumbnail_id":9007199254740991}}}', 'media_library_id', '9007199254740991', 1 );
		$prove( '{"pdf_replacement":{"prior_cover":{"thumbnail_id":9007199254740991}}}', 'media_library_id', '9007199254740990', 0 );
		$prove( '{"pdf_replacement":{"prior_cover":{"thumbnail_id":9007199254740992}}}', 'media_library_id', '9007199254740992', 'external_media_cleanup_audit_failed' );
		$prove( '{"pdf_replacement":{"prior_cover":{"thumbnail_gdrive_id":0}}}', 'google_drive', '-0', 0 );
		$large = '9223372036854775808';
		$next  = '9223372036854775809';
		$prove( '{"pdf_replacement":{"prior_cover":{"thumbnail_gdrive_id":' . $large . '}}}', 'google_drive', $large, 'external_media_cleanup_audit_failed' );
		$prove( '{"pdf_replacement":{"prior_cover":{"thumbnail_gdrive_id":' . $large . '}}}', 'google_drive', $next, 'external_media_cleanup_audit_failed' );
		$prove( $frames[0]( array( 'thumbnail_gdrive_id' => $large ) ), 'google_drive', $next, 'external_media_cleanup_audit_failed' );
	} finally {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore every column, including any native automatic timestamps, to the exact disposable preimage.
		$restored = $db->update( $table, $before, array( 'id' => $version_id ) );
		editorial_rehearsal_assert( in_array( $restored, array( 0, 1 ), true ) && '' === $db->last_error, 'Recovery-reference fixture failed to restore its preimage.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent full-row readback proves restoration.
		$after = $db->get_row( $db->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $version_id ), ARRAY_A );
		editorial_rehearsal_assert( $before === $after && '' === $db->last_error, 'Recovery-reference fixture changed its complete row preimage.' );
	}
	return $cases;
}

/**
 * Run the bounded native translation rehearsal.
 *
 * @param array $users Fixture input.
 * @throws Throwable Rethrows a case failure after attempting exact fixture cleanup.
 * @return array Verified fixture result.
 */
function editorial_rehearsal_translation_retirement( array $users ): array {
	global $wpdb;

	if ( ! class_exists( 'Editorial_Translation_Retirement_Fault_WPDB', false ) ) {
		/** Observes the fixture-owned transaction and injects bounded write faults. */
		class Editorial_Translation_Retirement_Fault_WPDB extends wpdb {
			/**
			 * Legacy table.
			 *
			 * @var string
			 */
			public string $legacy_table = '';
			/**
			 * Options table.
			 *
			 * @var string
			 */
			public string $options_table = '';
			/**
			 * Receipt name.
			 *
			 * @var string
			 */
			public string $receipt_name = '';
			/**
			 * Restore name.
			 *
			 * @var string
			 */
			public string $restore_name = '';
			/**
			 * Alias name.
			 *
			 * @var string
			 */
			public string $alias_name = '';
			/**
			 * Fault.
			 *
			 * @var string
			 */
			public string $fault = '';
			/**
			 * Legacy delete hits.
			 *
			 * @var int
			 */
			public int $legacy_delete_hits = 0;
			/**
			 * Alias write hits.
			 *
			 * @var int
			 */
			public int $alias_write_hits = 0;
			/**
			 * Alias state write hits.
			 *
			 * @var int
			 */
			public int $alias_state_write_hits = 0;
			/**
			 * Receipt insert hits.
			 *
			 * @var int
			 */
			public int $receipt_insert_hits = 0;
			/**
			 * Commit hits.
			 *
			 * @var int
			 */
			public int $commit_hits = 0;
			/**
			 * Transaction control hits.
			 *
			 * @var int
			 */
			public int $transaction_control_hits = 0;
			/**
			 * Unexpected writes.
			 *
			 * @var int
			 */
			public int $unexpected_writes = 0;
			/**
			 * Last receipt key.
			 *
			 * @var string
			 */
			public string $last_receipt_key = '';

			/**
			 * Observe admitted SQL and inject the selected fault.
			 *
			 * @param mixed $query Fixture input.
			 */
			public function query( $query ) {
				$sql = (string) $query;
				if ( 1 === preg_match( '/^\s*(?:START TRANSACTION|BEGIN|COMMIT|ROLLBACK)\b/i', $sql ) ) {
					++$this->transaction_control_hits;
				}
				if ( 1 === preg_match( '/^\s*DELETE\b/i', $sql ) && false !== strpos( $sql, $this->legacy_table ) ) {
					++$this->legacy_delete_hits;
				}
				if ( 1 === preg_match( '/^\s*(?:INSERT|UPDATE|DELETE)\b/i', $sql ) && false !== strpos( $sql, $this->options_table ) && ( false !== strpos( $sql, $this->alias_name ) || false !== strpos( $sql, $this->receipt_name ) ) ) {
					++$this->alias_write_hits;
				}
				if ( 1 === preg_match( '/^\s*(?:INSERT|UPDATE|DELETE)\b/i', $sql ) && false !== strpos( $sql, $this->options_table ) && false !== strpos( $sql, $this->alias_name ) ) {
					++$this->alias_state_write_hits;
				}
				if ( 1 === preg_match( '/^\s*INSERT\b/i', $sql ) && false !== strpos( $sql, $this->options_table ) && false !== strpos( $sql, $this->receipt_name ) ) {
					++$this->receipt_insert_hits;
					if ( 1 === preg_match( '/(free_library_translation_retirement_receipt_v1_[a-f0-9]{64})/', $sql, $matches ) ) {
						$this->last_receipt_key = $matches[1];
					}
					if ( 'receipt_insert' === $this->fault ) {
						$this->last_error  = 'fixture immutable receipt insert fault';
						$this->last_result = array();
						return false;
					}
				}
				if ( 1 === preg_match( '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql ) ) {
					$allowed = false !== strpos( $sql, $this->legacy_table )
						|| ( false !== strpos( $sql, $this->options_table )
							&& ( false !== strpos( $sql, $this->alias_name ) || false !== strpos( $sql, $this->receipt_name ) || false !== strpos( $sql, $this->restore_name ) ) );
					if ( ! $allowed ) {
						++$this->unexpected_writes;
					}
				}
				if ( 1 === preg_match( '/^\s*COMMIT\b/i', $sql ) ) {
					++$this->commit_hits;
					$result = parent::query( $query );
					if ( 'commit_after_apply' === $this->fault ) {
						$this->last_error  = 'fixture committed response lost';
						$this->last_result = array();
						return false;
					}
					return $result;
				}
				return parent::query( $query );
			}

			/**
			 * Fixture helper for reset protocol counts.
			 *
			 * @return void Verified fixture result.
			 */
			public function reset_protocol_counts(): void {
				$this->legacy_delete_hits       = 0;
				$this->alias_write_hits         = 0;
				$this->alias_state_write_hits   = 0;
				$this->receipt_insert_hits      = 0;
				$this->commit_hits              = 0;
				$this->transaction_control_hits = 0;
				$this->unexpected_writes        = 0;
				$this->last_receipt_key         = '';
				$this->last_error               = '';
				$this->fault                    = '';
			}
		}
	}

	$original_db                    = $wpdb;
	$previous_user                  = get_current_user_id();
	$legacy_table                   = $wpdb->prefix . 'free_library_item_translations';
	$historical_table               = $wpdb->prefix . 'free_library_translations';
	$items_table                    = editorial_rehearsal_table( 'items' );
	$versions_table                 = editorial_rehearsal_table( 'item_versions' );
	$options_table                  = $wpdb->options;
	$alias_option                   = Free_Library_Translation_Retirement::ALIASES_OPTION;
	$alias_preimage                 = null;
	$created_current_table          = false;
	$ambient_open                   = false;
	$owned_items                    = array();
	$owned_versions                 = array();
	$manifest                       = null;
	$manifest_two                   = null;
	$manifest_digest                = '';
	$receipt_key                    = '';
	$restore_key                    = '';
	$receipt_key_two                = '';
	$restore_key_two                = '';
	$fixture_table_schema           = '';
	$receipt_preimage               = null;
	$restore_receipt_preimage       = null;
	$alias_values_owned             = array();
	$receipt_values_owned           = array();
	$restore_values_owned           = array();
	$private_root                   = '';
	$private_file                   = '';
	$private_relative               = '';
	$private_contents               = "WEBVTT\n\n00:00:01.000 --> 00:00:02.000\nFixture subtitle content.\n";
	$private_filter                 = null;
	$http_attempts                  = 0;
		$http_filter                = static function ( $preempt, $args, $url ) use ( &$http_attempts ) {
			unset( $preempt, $args, $url );
			++$http_attempts;
			return new WP_Error( 'fixture_http_blocked', 'Unexpected HTTP attempt in translation retirement.' );
		};
	$mail_before                    = (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 );
	$connection                     = null;
	$controller                     = null;
	$download_record                = null;
	$download_permission            = null;
	$tables_before                  = array();
	$schema_before                  = array();
	$items_table_preimage           = array();
	$versions_table_preimage        = array();
	$options_table_preimage         = array();
	$items_auto_increment_before    = 0;
	$versions_auto_increment_before = 0;
	$options_auto_increment_before  = 0;
	$items_before                   = array();
	$versions_before                = array();
	$legacy_before                  = array();
	$option_before                  = null;
	$cases                          = 0;
	$stale_cases                    = 0;
	$mutation_faults                = 0;
	$cleanup_reference_cases        = 0;
	$source_reference_baselines     = array();
	$measurements                   = array();

	$insert_item           = static function ( string $slug ) use ( &$owned_items, $users ): int {
		$id            = editorial_rehearsal_item( $slug, $users['admin'], 'publish', 'public' );
		$owned_items[] = $id;
		return $id;
	};
	$items_snapshot        = static function ( wpdb $db ) use ( $items_table, &$owned_items ): array {
		return editorial_rehearsal_translation_retirement_rows_by_id( $db, $items_table, $owned_items );
	};
	$versions_snapshot     = static function ( wpdb $db ) use ( $versions_table, &$owned_versions ): array {
		return editorial_rehearsal_translation_retirement_rows_by_id( $db, $versions_table, $owned_versions );
	};
	$state_snapshot        = static function ( wpdb $db ) use ( $legacy_table, $items_snapshot, $versions_snapshot, $alias_option ): array {
		return array(
			'legacy'   => editorial_rehearsal_translation_retirement_rows( $db, $legacy_table ),
			'items'    => $items_snapshot( $db ),
			'versions' => $versions_snapshot( $db ),
			'aliases'  => editorial_rehearsal_translation_retirement_option( $db, $alias_option ),
		);
	};
	$owned_option          = static function ( wpdb $db, string $name, array &$values ) use ( $options_table ): ?array {
		$row = editorial_rehearsal_translation_retirement_option( $db, $name );
		if ( null !== $row ) {
			$values[ $name ][ (string) $row['option_value'] ] = true;
		}
		return $row;
	};
	$record_option_value   = static function ( string $name, string $value, array &$values ): void {
		$values[ $name ][ $value ] = true;
	};
	$assert_no_error       = static function ( $value, string $message ): array {
		return editorial_rehearsal_require_success( $value, $message );
	};
	$assert_stale_refusal  = static function ( $result, string $name ) use ( &$stale_cases ): void {
		editorial_rehearsal_assert( is_wp_error( $result ) && 'translation_retirement_apply_failed' === $result->get_error_code(), 'Stale translation ' . $name . ' state was accepted.' );
		$data = $result->get_error_data();
		editorial_rehearsal_assert( is_array( $data ) && 'not_committed' === ( $data['outcome'] ?? null ), 'Stale translation ' . $name . ' state returned an uncertain outcome.' );
		++$stale_cases;
	};
	$make_download_request = static function ( string $type, int $id ): WP_REST_Request {
		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'type', $type );
		$request->set_param( 'id', $id );
		return $request;
	};

	add_filter( 'pre_http_request', $http_filter, PHP_INT_MIN, 3 );
	try {
		wp_set_current_user( $users['admin'] );
		$wpdb = $original_db;
		editorial_rehearsal_assert( ! editorial_rehearsal_translation_retirement_table_exists( $original_db, $legacy_table ), 'Translation retirement requires its current legacy table to be absent before fixture setup.' );
		if ( editorial_rehearsal_translation_retirement_table_exists( $original_db, $historical_table ) ) {
			$historical_rows = $original_db->get_var( $original_db->prepare( 'SELECT COUNT(*) FROM %i', $historical_table ) );
			editorial_rehearsal_assert( '' === $original_db->last_error && '0' === (string) $historical_rows, 'Historical translation table contains rows and cannot be included in this fixture.' );
		}
		$alias_preimage = editorial_rehearsal_translation_retirement_option( $original_db, $alias_option );
		editorial_rehearsal_assert( null === $alias_preimage, 'Translation retirement fixture expects its alias option to be absent in the fresh native database.' );
		$option_before = $alias_preimage;
		$tables_before = $original_db->get_col( 'SHOW TABLES' );
		editorial_rehearsal_assert( is_array( $tables_before ) && '' === $original_db->last_error, 'Translation retirement pre-schema census failed.' );
		sort( $tables_before, SORT_STRING );
		$schema_before                  = editorial_rehearsal_translation_retirement_schema_census( $original_db, $tables_before );
		$items_table_preimage           = editorial_rehearsal_translation_retirement_rows( $original_db, $items_table );
		$versions_table_preimage        = editorial_rehearsal_translation_retirement_rows( $original_db, $versions_table );
		$options_table_preimage         = editorial_rehearsal_translation_retirement_rows( $original_db, $options_table, 'option_id' );
		$items_auto_increment_before    = editorial_rehearsal_translation_retirement_auto_increment( $original_db, $items_table );
		$versions_auto_increment_before = editorial_rehearsal_translation_retirement_auto_increment( $original_db, $versions_table );
		$options_auto_increment_before  = editorial_rehearsal_translation_retirement_auto_increment( $original_db, $options_table );
		editorial_rehearsal_translation_retirement_create_table( $original_db, $legacy_table );
		$created_current_table = true;
		$fixture_table_schema  = editorial_rehearsal_translation_retirement_show_create( $original_db, $legacy_table );

		$nonce            = bin2hex( random_bytes( 6 ) );
		$direct_item      = $insert_item( 'translation-retire-direct-' . $nonce );
		$ready_item       = $insert_item( 'translation-retire-ready-local-' . $nonce );
		$placeholder_item = $insert_item( 'translation-retire-placeholder-' . $nonce );
		$collision_item   = $insert_item( 'translation-retire-id-collision-' . $nonce );
		$orphan_item      = (int) $original_db->get_var( 'SELECT COALESCE(MAX(id),0)+50000 FROM ' . $items_table );
		editorial_rehearsal_assert( $orphan_item > 0, 'Translation retirement orphan item identity could not be selected.' );
		$version_max  = (int) $original_db->get_var( 'SELECT COALESCE(MAX(id),0) FROM ' . $versions_table );
		$base         = max( $version_max, $versions_auto_increment_before ) + 10000;
		$legacy_ids   = array( $base + 1, $base + 2, $base + 3, $base + 4 );
		$drive_direct = 'fixture-drive-direct-' . $nonce;
		$drive_ready  = 'fixture-drive-ready-' . $nonce;
		$drive_orphan = 'fixture-drive-orphan-' . $nonce;
		editorial_rehearsal_assert( class_exists( 'Free_Library_External_Media_Cleanup' ), 'Canonical provider-reference counter is unavailable.' );
		foreach ( array( $drive_direct, $drive_ready, $drive_orphan ) as $source_value ) {
			$count = Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', $source_value );
			editorial_rehearsal_assert( is_int( $count ) && $count >= 0, 'Canonical provider-reference baseline failed.' );
			$source_reference_baselines[ $source_value ] = $count;
		}
		$direct_notes    = 'Fixture direct subtitle';
		$ready_notes     = 'Fixture local subtitle';
		$orphan_notes    = 'Fixture orphan subtitle';
		$direct_filename = 'direct-' . $nonce . '.vtt';
		$ready_filename  = 'ready-' . $nonce . '.vtt';
		$orphan_filename = 'orphan-' . $nonce . '.vtt';

		$private_root = rtrim( sys_get_temp_dir(), DIRECTORY_SEPARATOR ) . '/free-library-translation-native-' . bin2hex( random_bytes( 12 ) );
		editorial_rehearsal_assert( ! file_exists( $private_root ) && mkdir( $private_root, 0700 ), 'Translation retirement protected fixture root could not be created.' );
		chmod( $private_root, 0700 );
		$private_relative  = 'items/' . $ready_item . '/' . $ready_filename;
		$private_file      = $private_root . '/' . $private_relative;
		$private_directory = dirname( $private_file );
		editorial_rehearsal_assert( mkdir( $private_directory, 0700, true ), 'Translation retirement protected fixture folder could not be created.' );
		chmod( $private_directory, 0700 );
		editorial_rehearsal_assert( false !== file_put_contents( $private_file, $private_contents, LOCK_EX ), 'Translation retirement protected subtitle file could not be seeded.' );
		chmod( $private_file, 0600 );
		$private_filter = static function ( $configured ) use ( $private_root ): string {
			unset( $configured );
			return $private_root;
		};
		add_filter( 'free_library_private_media_root', $private_filter, PHP_INT_MIN );

		$legacy_ddl  = null;
		$legacy_rows = array(
			array(
				'id'                => $legacy_ids[0],
				'item_id'           => $direct_item,
				'language'          => 'pl',
				'type'              => 'subtitle',
				'source_type'       => 'google_drive',
				'source_value'      => $drive_direct,
				'notes'             => $direct_notes,
				'is_encrypted'      => 0,
				'original_filename' => $direct_filename,
			),
			array(
				'id'                => $legacy_ids[1],
				'item_id'           => $ready_item,
				'language'          => 'pl',
				'type'              => 'subtitle',
				'source_type'       => 'google_drive',
				'source_value'      => $drive_ready,
				'notes'             => $ready_notes,
				'is_encrypted'      => 0,
				'original_filename' => $ready_filename,
			),
			array(
				'id'                => $legacy_ids[2],
				'item_id'           => $placeholder_item,
				'language'          => 'pl',
				'type'              => 'subtitle',
				'source_type'       => null,
				'source_value'      => null,
				'notes'             => 'Source-less encrypted placeholder',
				'is_encrypted'      => 1,
				'original_filename' => 'placeholder-' . $nonce . '.vtt.enc',
			),
			array(
				'id'                => $legacy_ids[3],
				'item_id'           => $orphan_item,
				'language'          => 'pl',
				'type'              => 'subtitle',
				'source_type'       => 'google_drive',
				'source_value'      => $drive_orphan,
				'notes'             => $orphan_notes,
				'is_encrypted'      => 0,
				'original_filename' => $orphan_filename,
			),
		);
		foreach ( $legacy_rows as $row ) {
			$fields   = array_values( $row );
			$inserted = $original_db->insert( $legacy_table, array_combine( array_keys( $row ), $fields ) );
			editorial_rehearsal_assert( 1 === (int) $inserted, 'Translation retirement legacy row seed failed.' );
		}

		$version_ids   = array(
			'direct'      => $base + 20,
			'ready_local' => $legacy_ids[1],
			'placeholder' => $legacy_ids[2],
			'orphan'      => $base + 21,
			'collision'   => $legacy_ids[0],
		);
		$version_specs = array(
			'direct'      => array(
				'item_id'   => $direct_item,
				'overrides' => array(
					'source_type'       => 'google_drive',
					'source_value'      => $drive_direct,
					'original_filename' => $direct_filename,
					'language_code'     => 'pl',
					'variant_label'     => $direct_notes,
					'readiness_status'  => 'quarantined',
				),
			),
			'ready_local' => array(
				'item_id'   => $ready_item,
				'overrides' => array(
					'source_type'       => 'local_file',
					'source_value'      => 'protected-local://' . $private_relative,
					'original_filename' => $ready_filename,
					'language_code'     => 'pl',
					'variant_label'     => $ready_notes,
					'readiness_status'  => 'ready',
					'source_metadata'   => wp_json_encode(
						array(
							'original_source_type'  => 'google_drive',
							'original_source_value' => $drive_ready,
						)
					),
				),
			),
			'placeholder' => array(
				'item_id'   => $placeholder_item,
				'overrides' => array(
					'source_type'       => 'local_file',
					'source_value'      => 'protected-local://items/' . $placeholder_item . '/unrelated-main.pdf',
					'original_filename' => 'unrelated-main.pdf',
					'file_type'         => 'pdf',
					'language_code'     => 'und',
					'variant_label'     => null,
					'version_role'      => 'main',
					'readiness_status'  => 'ready',
				),
			),
			'orphan'      => array(
				'item_id'   => $orphan_item,
				'overrides' => array(
					'source_type'       => 'google_drive',
					'source_value'      => $drive_orphan,
					'original_filename' => $orphan_filename,
					'language_code'     => 'pl',
					'variant_label'     => $orphan_notes,
					'readiness_status'  => 'quarantined',
				),
			),
			'collision'   => array(
				'item_id'   => $collision_item,
				'overrides' => array(
					'source_type'       => 'google_drive',
					'source_value'      => 'fixture-drive-independent-candidate-' . $nonce,
					'original_filename' => 'independent-' . $nonce . '.vtt',
					'language_code'     => 'pl',
					'variant_label'     => 'Independent canonical candidate',
					'readiness_status'  => 'ready',
				),
			),
		);
		foreach ( $version_specs as $name => $spec ) {
			editorial_rehearsal_translation_retirement_insert_version( $original_db, $versions_table, $version_ids[ $name ], $spec['item_id'], $users['admin'], $spec['overrides'] );
			$owned_versions[] = $version_ids[ $name ];
		}
		$owned_item_record_ids             = array( $direct_item, $ready_item, $placeholder_item, $collision_item );
		$owned_item_record_ids             = array_values( array_unique( array_map( 'intval', $owned_item_record_ids ) ) );
		$owned_item_record_ids_for_cleanup = $owned_item_record_ids;
		$owned_items                       = $owned_item_record_ids_for_cleanup;
		$items_before                      = $items_snapshot( $original_db );
		$versions_before                   = $versions_snapshot( $original_db );
		$legacy_before                     = editorial_rehearsal_translation_retirement_rows( $original_db, $legacy_table );
		editorial_rehearsal_assert( 4 === count( $legacy_before ) && 5 === count( $versions_before ), 'Translation retirement fixture row census is not bounded to its owned inputs.' );
		$alias_preimage = editorial_rehearsal_translation_retirement_option( $original_db, $alias_option );
		$option_before  = $alias_preimage;
		$manifest       = Free_Library_Translation_Retirement::plan( $users['admin'] );
		editorial_rehearsal_assert( is_array( $manifest ) && ! is_wp_error( $manifest ), 'Translation retirement plan did not return its private manifest.' );
		editorial_rehearsal_assert( array( 'schema_version', 'family', 'installation_binding', 'actor_id', 'records', 'aliases_before', 'created_at' ) === array_keys( $manifest ), 'Translation retirement plan header shape changed.' );
		editorial_rehearsal_assert( 1 === $manifest['schema_version'] && 'translation_table' === $manifest['family'] && $users['admin'] === $manifest['actor_id'] && 1 === preg_match( '/\A[a-f0-9]{64}\z/D', (string) $manifest['installation_binding'] ), 'Translation retirement plan header identity was malformed.' );
		editorial_rehearsal_assert( 4 === count( $manifest['records'] ) && null === $manifest['aliases_before'], 'Translation retirement plan did not include exactly four rows with the absent alias preimage.' );
		$manifest_actions = array_count_values( array_column( $manifest['records'], 'action' ) );
		editorial_rehearsal_assert( 3 === ( $manifest_actions['canonical'] ?? 0 ) && 1 === ( $manifest_actions['archive_placeholder'] ?? 0 ), 'Translation retirement plan did not identify three canonical sources and one placeholder.' );
		foreach ( $manifest['records'] as $record ) {
			editorial_rehearsal_assert( array( 'legacy', 'item', 'versions', 'action', 'version_id', 'file_proof' ) === array_keys( $record ), 'Translation retirement record shape changed.' );
			editorial_rehearsal_assert( 9 === count( $record['legacy'] ) && ( null === $record['item'] || 9 === count( $record['item'] ) ), 'Translation retirement record omitted its exact source or item preimage.' );
			foreach ( $record['versions'] as $version ) {
				editorial_rehearsal_assert( 20 === count( $version ), 'Translation retirement record omitted a canonical version preimage field.' );
			}
		}
		$by_legacy_id = array();
		foreach ( $manifest['records'] as $record ) {
			$by_legacy_id[ (int) $record['legacy']['id'] ] = $record;
		}
		editorial_rehearsal_assert( 'canonical' === $by_legacy_id[ $legacy_ids[0] ]['action'] && $version_ids['direct'] === $by_legacy_id[ $legacy_ids[0] ]['version_id'] && 'quarantined' === $by_legacy_id[ $legacy_ids[0] ]['versions'][0]['readiness_status'], 'Direct quarantined provider subtitle was not preserved canonically.' );
		editorial_rehearsal_assert( 'canonical' === $by_legacy_id[ $legacy_ids[1] ]['action'] && $version_ids['ready_local'] === $by_legacy_id[ $legacy_ids[1] ]['version_id'] && is_array( $by_legacy_id[ $legacy_ids[1] ]['file_proof'] ) && hash( 'sha256', $private_contents ) === $by_legacy_id[ $legacy_ids[1] ]['file_proof']['sha256'] && strlen( $private_contents ) === $by_legacy_id[ $legacy_ids[1] ]['file_proof']['bytes'], 'Ready protected-local subtitle did not retain its file proof and original provider tuple.' );
		editorial_rehearsal_assert( 'archive_placeholder' === $by_legacy_id[ $legacy_ids[2] ]['action'] && null === $by_legacy_id[ $legacy_ids[2] ]['version_id'] && null === $by_legacy_id[ $legacy_ids[2] ]['file_proof'] && 'placeholder-' . $nonce . '.vtt.enc' === $by_legacy_id[ $legacy_ids[2] ]['legacy']['original_filename'], 'Source-less encrypted placeholder did not remain an archive-only record.' );
		editorial_rehearsal_assert( 'canonical' === $by_legacy_id[ $legacy_ids[3] ]['action'] && null === $by_legacy_id[ $legacy_ids[3] ]['item'] && $version_ids['orphan'] === $by_legacy_id[ $legacy_ids[3] ]['version_id'] && 'quarantined' === $by_legacy_id[ $legacy_ids[3] ]['versions'][0]['readiness_status'], 'Missing-item quarantined source was not retained without item recreation.' );
		editorial_rehearsal_assert( $items_snapshot( $original_db ) === $items_before && $versions_snapshot( $original_db ) === $versions_before && editorial_rehearsal_translation_retirement_rows( $original_db, $legacy_table ) === $legacy_before && null === editorial_rehearsal_translation_retirement_option( $original_db, $alias_option ), 'Translation retirement plan changed persisted state.' );
		++$cases;

		$baseline_state = $state_snapshot( $original_db );
		$connection     = new Editorial_Translation_Retirement_Fault_WPDB( $original_db->dbuser, $original_db->dbpassword, $original_db->dbname, $original_db->dbhost );
		$connection->set_prefix( $original_db->prefix );
		$connection->legacy_table  = $legacy_table;
		$connection->options_table = $options_table;
		$connection->alias_name    = $alias_option;
		$connection->receipt_name  = 'free_library_translation_retirement_receipt_v1_';
		$connection->restore_name  = 'free_library_translation_retirement_restore_v1_';

		$run_stale_case = static function ( string $name, callable $mutate, callable $restore, ?callable $extra_snapshot = null ) use ( &$wpdb, $original_db, $connection, $state_snapshot, $baseline_state, $assert_stale_refusal, $manifest, $users, &$cases ): void {
			editorial_rehearsal_assert( $baseline_state === $state_snapshot( $original_db ), 'Translation retirement preimage drifted before stale case ' . $name . '.' );
			$mutate();
			$expected_state = $state_snapshot( $original_db );
			$expected_extra = null === $extra_snapshot ? null : $extra_snapshot();
			$connection->reset_protocol_counts();
			$wpdb   = $connection;
			$result = Free_Library_Translation_Retirement::apply( $manifest, $users['admin'] );
			$assert_stale_refusal( $result, $name );
			$wpdb = $original_db;
			editorial_rehearsal_assert( $expected_state === $state_snapshot( $original_db ), 'Stale translation ' . $name . ' refusal changed the mutated fixture state.' );
			if ( null !== $extra_snapshot ) {
				editorial_rehearsal_assert( $expected_extra === $extra_snapshot(), 'Stale translation ' . $name . ' refusal changed its bounded external preimage.' );
			}
			editorial_rehearsal_assert( 0 === $connection->legacy_delete_hits && 0 === $connection->alias_state_write_hits && 0 === $connection->receipt_insert_hits && 0 === $connection->commit_hits && 0 === $connection->unexpected_writes, 'Stale translation ' . $name . ' refusal attempted a persistent write.' );
			$restore();
			editorial_rehearsal_assert( $baseline_state === $state_snapshot( $original_db ), 'Translation retirement fixture did not restore the original state after stale case ' . $name . '.' );
			++$cases;
		};

		$duplicate_version_id = $base + 22;
		$run_stale_case(
			'new_canonical_candidate',
			static function () use ( $original_db, $versions_table, $direct_item, $users, $drive_direct, $direct_filename, $direct_notes, $duplicate_version_id, &$owned_versions ): void {
				editorial_rehearsal_translation_retirement_insert_version(
					$original_db,
					$versions_table,
					$duplicate_version_id,
					$direct_item,
					$users['admin'],
					array(
						'source_type'       => 'google_drive',
						'source_value'      => $drive_direct,
						'original_filename' => $direct_filename,
						'language_code'     => 'pl',
						'variant_label'     => $direct_notes,
						'readiness_status'  => 'quarantined',
					)
				);
				$owned_versions[] = $duplicate_version_id;
			},
			static function () use ( $original_db, $versions_table, $duplicate_version_id, &$owned_versions ): void {
				$deleted = $original_db->delete( $versions_table, array( 'id' => $duplicate_version_id ) );
				editorial_rehearsal_assert( 1 === (int) $deleted, 'Translation retirement stale candidate cleanup failed.' );
				$owned_versions = array_values( array_diff( $owned_versions, array( $duplicate_version_id ) ) );
			}
		);

		$direct_item_preimage = $original_db->get_row( $original_db->prepare( 'SELECT * FROM %i WHERE id=%d', $items_table, $direct_item ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $direct_item_preimage ), 'Translation retirement item revision preimage could not be read.' );
		$run_stale_case(
			'item_revision',
			static function () use ( $original_db, $items_table, $direct_item, $direct_item_preimage ): void {
				$updated = $original_db->update( $items_table, array( 'content_revision' => (int) $direct_item_preimage['content_revision'] + 1 ), array( 'id' => $direct_item ) );
				editorial_rehearsal_assert( 1 === (int) $updated, 'Translation retirement stale item revision seed failed.' );
			},
			static function () use ( $original_db, $items_table, $direct_item, $direct_item_preimage ): void {
				$updated = $original_db->update( $items_table, array( 'content_revision' => $direct_item_preimage['content_revision'] ), array( 'id' => $direct_item ) );
				editorial_rehearsal_assert( 1 === (int) $updated, 'Translation retirement stale item revision restore failed.' );
			}
		);

		$direct_version_preimage = $original_db->get_row( $original_db->prepare( 'SELECT * FROM %i WHERE id=%d', $versions_table, $version_ids['direct'] ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $direct_version_preimage ), 'Translation retirement version source preimage could not be read.' );
		$run_stale_case(
			'version_source',
			static function () use ( $original_db, $versions_table, $version_ids, $nonce ): void {
				$updated = $original_db->update( $versions_table, array( 'source_value' => 'fixture-drive-stale-' . $nonce ), array( 'id' => $version_ids['direct'] ) );
				editorial_rehearsal_assert( 1 === (int) $updated, 'Translation retirement stale source seed failed.' );
			},
			static function () use ( $original_db, $versions_table, $version_ids, $direct_version_preimage ): void {
				$updated = $original_db->update( $versions_table, array( 'source_value' => $direct_version_preimage['source_value'] ), array( 'id' => $version_ids['direct'] ) );
				editorial_rehearsal_assert( 1 === (int) $updated, 'Translation retirement stale source restore failed.' );
			}
		);

		$run_stale_case(
			'local_file_bytes',
			static function () use ( $private_file ): void {
				editorial_rehearsal_assert( false !== file_put_contents( $private_file, "WEBVTT\n\n00:00:03.000 --> 00:00:04.000\nChanged fixture bytes.\n", LOCK_EX ), 'Translation retirement stale file mutation failed.' );
				chmod( $private_file, 0600 );
			},
			static function () use ( $private_file, $private_contents ): void {
				editorial_rehearsal_assert( false !== file_put_contents( $private_file, $private_contents, LOCK_EX ), 'Translation retirement stale file restoration failed.' );
				chmod( $private_file, 0600 );
			},
			static fn(): string|false => file_get_contents( $private_file )
		);

		$stale_alias_key                          = (string) ( $base + 99 );
		$stale_alias_object                       = new stdClass();
		$stale_alias_object->{ $stale_alias_key } = (object) array(
			'item_id'    => $direct_item,
			'version_id' => null,
		);
		$stale_alias_value                        = wp_json_encode( $stale_alias_object, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		editorial_rehearsal_assert( is_string( $stale_alias_value ), 'Translation retirement stale alias fixture encoding failed.' );
		$run_stale_case(
			'alias_option',
			static function () use ( $original_db, $alias_option, $stale_alias_value, &$alias_values_owned ): void {
				editorial_rehearsal_translation_retirement_set_option( $original_db, $alias_option, $stale_alias_value, null );
				$alias_values_owned[ $alias_option ][ $stale_alias_value ] = true;
			},
			static function () use ( $original_db, $alias_option ): void {
				$current = editorial_rehearsal_translation_retirement_option( $original_db, $alias_option );
				editorial_rehearsal_translation_retirement_set_option( $original_db, $alias_option, null, $current );
			}
		);
		editorial_rehearsal_assert( 5 === $stale_cases && $baseline_state === $state_snapshot( $original_db ), 'Translation retirement stale-state protocol did not restore its exact baseline.' );

		$connection->reset_protocol_counts();
		$connection->fault = 'receipt_insert';
		$wpdb              = $connection;
		$receipt_fault     = Free_Library_Translation_Retirement::apply( $manifest, $users['admin'] );
		$wpdb              = $original_db;
		editorial_rehearsal_assert( is_wp_error( $receipt_fault ) && 'translation_retirement_apply_failed' === $receipt_fault->get_error_code(), 'Receipt insert fault did not return a finite apply failure.' );
		$receipt_fault_data = $receipt_fault->get_error_data();
		editorial_rehearsal_assert( is_array( $receipt_fault_data ) && 'receipt_insert' === ( $receipt_fault_data['stage'] ?? null ) && 'not_committed' === ( $receipt_fault_data['outcome'] ?? null ), 'Receipt insert fault did not report a rolled-back outcome.' );
		editorial_rehearsal_assert( $connection->legacy_delete_hits > 0 && $connection->alias_state_write_hits > 0 && 1 === $connection->receipt_insert_hits && 0 === $connection->commit_hits && 0 === $connection->unexpected_writes, 'Receipt fault did not occur after owned row and alias writes, or it wrote outside the family.' );
		editorial_rehearsal_assert( $baseline_state === $state_snapshot( $original_db ), 'Receipt insert failure did not roll back the legacy rows, aliases, item rows and canonical versions.' );
		$receipt_key = $connection->last_receipt_key;
		editorial_rehearsal_assert( 1 === preg_match( '/\Afree_library_translation_retirement_receipt_v1_[a-f0-9]{64}\z/D', $receipt_key ) && null === editorial_rehearsal_translation_retirement_option( $original_db, $receipt_key ), 'Receipt insert fault left an applied receipt behind or used an unexpected key.' );
		++$mutation_faults;
		++$cases;

		$connection->reset_protocol_counts();
		$wpdb              = $connection;
		$transaction_start = $connection->query( 'START TRANSACTION' );
		editorial_rehearsal_assert( is_int( $transaction_start ) && '' === $connection->last_error, 'Fixture caller transaction could not be started.' );
		$ambient_open = true;
		$connection->reset_protocol_counts();
		$ambient_apply  = Free_Library_Translation_Retirement::apply( $manifest, $users['admin'] );
		$ambient_active = Free_Library_Transaction_State::is_active( $connection );
		editorial_rehearsal_assert( is_wp_error( $ambient_apply ) && 'translation_retirement_apply_failed' === $ambient_apply->get_error_code() && true === $ambient_active && 0 === $connection->transaction_control_hits && 0 === $connection->legacy_delete_hits && 0 === $connection->alias_state_write_hits && 0 === $connection->unexpected_writes, 'Retirement did not refuse an ambient transaction without taking its controls.' );
		$ambient_data = $ambient_apply->get_error_data();
		editorial_rehearsal_assert( is_array( $ambient_data ) && 'transaction_probe' === ( $ambient_data['stage'] ?? null ) && 'not_committed' === ( $ambient_data['outcome'] ?? null ), 'Ambient transaction refusal was not a finite precommit result.' );
		$caller_rollback = $connection->query( 'ROLLBACK' );
		editorial_rehearsal_assert( is_int( $caller_rollback ) && false === Free_Library_Transaction_State::is_active( $connection ), 'Fixture could not release its own ambient transaction.' );
		$ambient_open = false;
		$wpdb         = $original_db;
		editorial_rehearsal_assert( $baseline_state === $state_snapshot( $original_db ), 'Ambient transaction refusal changed the translation fixture state.' );
		++$mutation_faults;
		++$cases;

		$controller    = ( new ReflectionClass( 'Free_Library_REST_Uploads_Controller' ) )->newInstanceWithoutConstructor();
		$lookup_method = new ReflectionMethod( $controller, 'get_download_version' );

		$permission_method = new ReflectionMethod( $controller, 'check_download_permissions' );

		$resolve_download          = static function ( string $type, int $id ) use ( $controller, $lookup_method, $make_download_request ) {
			return $lookup_method->invoke( $controller, $make_download_request( $type, $id ) );
		};
		$check_download_permission = static function ( string $type, int $id ) use ( $controller, $permission_method, $make_download_request ): bool {
			return (bool) $permission_method->invoke( $controller, $make_download_request( $type, $id ) );
		};

		$connection->reset_protocol_counts();
		$wpdb      = $connection;
		$apply_one = Free_Library_Translation_Retirement::apply( $manifest, $users['admin'] );
		$wpdb      = $original_db;
		$apply_one = $assert_no_error( $apply_one, 'Translation retirement native apply' );
		editorial_rehearsal_translation_retirement_assert_result( $apply_one, 'apply', (string) ( $apply_one['manifest_digest'] ?? '' ), false );
		$manifest_digest = $apply_one['manifest_digest'];
		$receipt_key     = 'free_library_translation_retirement_receipt_v1_' . $manifest_digest;
		$restore_key     = 'free_library_translation_retirement_restore_v1_' . $manifest_digest;
		editorial_rehearsal_assert( $connection->legacy_delete_hits > 0 && 1 === $connection->alias_state_write_hits && 1 === $connection->receipt_insert_hits && 1 === $connection->commit_hits && 0 === $connection->unexpected_writes, 'Native apply did not perform exactly the reviewed legacy/alias/receipt transaction.' );
		$receipt_preimage = $owned_option( $original_db, $receipt_key, $receipt_values_owned );
		editorial_rehearsal_assert( is_array( $receipt_preimage ) && 'no' === $receipt_preimage['autoload'], 'Applied translation receipt was not persisted without autoload.' );
		$applied_alias_row = editorial_rehearsal_translation_retirement_option( $original_db, $alias_option );
		editorial_rehearsal_assert( is_array( $applied_alias_row ) && 'no' === $applied_alias_row['autoload'], 'Translation alias map was not persisted without autoload.' );
		$applied_alias_raw = (string) $applied_alias_row['option_value'];
		$alias_values_owned[ $alias_option ][ $applied_alias_raw ] = true;
		$aliases = json_decode( $applied_alias_raw, true, 16, JSON_THROW_ON_ERROR );
		editorial_rehearsal_assert( is_array( $aliases ) && 4 === count( $aliases ), 'Applied translation alias map did not contain exactly four reviewed identities.' );
		foreach ( $manifest['records'] as $record ) {
			$key = (string) $record['legacy']['id'];
			editorial_rehearsal_assert( isset( $aliases[ $key ] ) && (int) $aliases[ $key ]['item_id'] === (int) $record['legacy']['item_id'] && ( null === $record['version_id'] ? null === $aliases[ $key ]['version_id'] : (int) $aliases[ $key ]['version_id'] === (int) $record['version_id'] ), 'Applied alias map did not preserve the explicit legacy identity.' );
		}
		++$cases;

		$wpdb       = $original_db;
		$verify_one = Free_Library_Translation_Retirement::verify( $manifest, $users['admin'] );
		editorial_rehearsal_translation_retirement_assert_result( $verify_one, 'verify', $manifest_digest, false );
		++$cases;
		$connection->reset_protocol_counts();
		$wpdb             = $connection;
		$apply_one_replay = Free_Library_Translation_Retirement::apply( $manifest, $users['admin'] );
		$wpdb             = $original_db;
		editorial_rehearsal_translation_retirement_assert_result( $apply_one_replay, 'apply', $manifest_digest, true );
		editorial_rehearsal_assert( array_replace( $apply_one, array( 'replay' => true ) ) === $apply_one_replay && 0 === $connection->legacy_delete_hits && 0 === $connection->alias_state_write_hits && 0 === $connection->receipt_insert_hits && 1 === $connection->commit_hits && 0 === $connection->unexpected_writes, 'Apply replay changed the result identity or repeated persistent writes.' );
		editorial_rehearsal_assert( editorial_rehearsal_translation_retirement_option( $original_db, $receipt_key ) === $receipt_preimage && editorial_rehearsal_translation_retirement_option( $original_db, $alias_option ) === $applied_alias_row, 'Apply replay changed the immutable receipt or alias bytes.' );
		++$cases;

		$direct_reference_count = Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', $drive_direct );
		$ready_reference_count  = Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', $drive_ready );
		$orphan_reference_count = Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', $drive_orphan );
		editorial_rehearsal_assert( $direct_reference_count === $source_reference_baselines[ $drive_direct ] + 1 && $ready_reference_count === $source_reference_baselines[ $drive_ready ] + 1 && $orphan_reference_count === $source_reference_baselines[ $drive_orphan ] + 1, 'Canonical source references did not retain direct, original-tuple and orphan provider identities.' );
		++$cleanup_reference_cases;
		$cover_recovery_reference_cases = editorial_rehearsal_cover_recovery_references( $original_db, $version_ids['orphan'] );

		$direct_download = $resolve_download( 'translation', $legacy_ids[0] );
		editorial_rehearsal_assert( is_wp_error( $direct_download ) && 'translation_download_ambiguous' === $direct_download->get_error_code() && 409 === (int) ( $direct_download->get_error_data()['status'] ?? 0 ) && false === $check_download_permission( 'translation', $legacy_ids[0] ), 'Different direct and mapped translation IDs did not refuse with 409 before item policy.' );
		$ready_download = $resolve_download( 'translation', $legacy_ids[1] );
		editorial_rehearsal_assert( is_object( $ready_download ) && (int) $ready_download->id === $version_ids['ready_local'] && (int) $ready_download->item_id === $ready_item && true === $check_download_permission( 'translation', $legacy_ids[1] ), 'Same-ID ready local alias did not resolve and authorize through canonical policy.' );
		$placeholder_download = $resolve_download( 'translation', $legacy_ids[2] );
		editorial_rehearsal_assert( is_wp_error( $placeholder_download ) && 'file_not_found' === $placeholder_download->get_error_code() && false === $check_download_permission( 'translation', $legacy_ids[2] ), 'Source-less placeholder alias became downloadable.' );
		$orphan_download = $resolve_download( 'translation', $legacy_ids[3] );
		editorial_rehearsal_assert( is_wp_error( $orphan_download ) && 'file_not_found' === $orphan_download->get_error_code() && false === $check_download_permission( 'translation', $legacy_ids[3] ), 'Missing-item quarantined alias became downloadable or recreated its item.' );
		++$cases;

		$temporary_quarantine_key                              = (string) ( $base + 100 );
		$temporary_quarantine_map                              = json_decode( $applied_alias_raw, true, 16, JSON_THROW_ON_ERROR );
		$temporary_quarantine_map[ $temporary_quarantine_key ] = array(
			'item_id'    => $direct_item,
			'version_id' => $version_ids['direct'],
		);
		$temporary_quarantine_object                           = new stdClass();
		foreach ( $temporary_quarantine_map as $key => $target ) {
			$temporary_quarantine_object->{ (string) $key} = (object) $target;
		}
		$temporary_quarantine_raw = wp_json_encode( $temporary_quarantine_object, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		editorial_rehearsal_assert( is_string( $temporary_quarantine_raw ), 'Quarantined alias fixture map encoding failed.' );
		editorial_rehearsal_translation_retirement_set_option( $original_db, $alias_option, $temporary_quarantine_raw, $applied_alias_row );
		$alias_values_owned[ $alias_option ][ $temporary_quarantine_raw ] = true;
		$quarantined_download = $resolve_download( 'translation', (int) $temporary_quarantine_key );
		editorial_rehearsal_assert( is_wp_error( $quarantined_download ) && 'file_not_found' === $quarantined_download->get_error_code() && false === $check_download_permission( 'translation', (int) $temporary_quarantine_key ), 'Direct quarantined alias became downloadable.' );
		$temporary_alias_row = editorial_rehearsal_translation_retirement_option( $original_db, $alias_option );
		editorial_rehearsal_translation_retirement_set_option( $original_db, $alias_option, $applied_alias_raw, $temporary_alias_row );
		++$cases;

		$mismatch_map                            = json_decode( $applied_alias_raw, true, 16, JSON_THROW_ON_ERROR );
		$mismatch_map[ (string) $legacy_ids[1] ] = array(
			'item_id'    => $direct_item,
			'version_id' => $version_ids['ready_local'],
		);
		$mismatch_object                         = new stdClass();
		foreach ( $mismatch_map as $key => $target ) {
			$mismatch_object->{ (string) $key} = (object) $target;
		}
		$mismatch_raw = wp_json_encode( $mismatch_object, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		editorial_rehearsal_assert( is_string( $mismatch_raw ), 'Mapped-item mismatch fixture encoding failed.' );
		editorial_rehearsal_translation_retirement_set_option( $original_db, $alias_option, $mismatch_raw, $applied_alias_row );
		$alias_values_owned[ $alias_option ][ $mismatch_raw ] = true;
		$mismatch_download                                    = $resolve_download( 'translation', $legacy_ids[1] );
		editorial_rehearsal_assert( is_wp_error( $mismatch_download ) && 'translation_download_unavailable' === $mismatch_download->get_error_code() && 503 === (int) ( $mismatch_download->get_error_data()['status'] ?? 0 ) && false === $check_download_permission( 'translation', $legacy_ids[1] ), 'Mapped item mismatch did not fail closed before policy.' );
		$mismatch_alias_row = editorial_rehearsal_translation_retirement_option( $original_db, $alias_option );
		editorial_rehearsal_translation_retirement_set_option( $original_db, $alias_option, $applied_alias_raw, $mismatch_alias_row );
		++$cases;
		editorial_rehearsal_assert( editorial_rehearsal_translation_retirement_option( $original_db, $alias_option ) === $applied_alias_row, 'Temporary alias probes did not restore the exact applied alias bytes.' );
		editorial_rehearsal_assert( array() === editorial_rehearsal_translation_retirement_rows( $original_db, $legacy_table ) && $items_snapshot( $original_db ) === $items_before && $versions_snapshot( $original_db ) === $versions_before, 'Download and reference reads changed retired rows or canonical records.' );
		editorial_rehearsal_assert( 0 === $http_attempts && (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 ) === $mail_before, 'Translation retirement lookup attempted HTTP or mail.' );

		$drop_legacy = $original_db->query( $original_db->prepare( 'DROP TABLE %i', $legacy_table ) );
		editorial_rehearsal_assert( true === $drop_legacy && '' === $original_db->last_error, 'Translation retirement fixture could not contract its owned current table.' );
		$created_current_table = false;
		editorial_rehearsal_assert( ! editorial_rehearsal_translation_retirement_table_exists( $original_db, $legacy_table ), 'Current translation table remained after explicit fixture contraction.' );
		$download_after_drop = $resolve_download( 'translation', $legacy_ids[1] );
		editorial_rehearsal_assert( is_object( $download_after_drop ) && (int) $download_after_drop->id === $version_ids['ready_local'] && true === $check_download_permission( 'translation', $legacy_ids[1] ), 'Retained ready alias stopped resolving after the legacy table was dropped.' );
		$items_before_create_tables    = editorial_rehearsal_translation_retirement_rows( $original_db, $items_table );
		$versions_before_create_tables = editorial_rehearsal_translation_retirement_rows( $original_db, $versions_table );
		Free_Library_Database::instance()->create_tables();
		editorial_rehearsal_assert( ! editorial_rehearsal_translation_retirement_table_exists( $original_db, $legacy_table ) && null === Free_Library_Database::instance()->get_table_name( 'translations' ), 'Normal table creation recreated or mapped the retired translation table.' );
		if ( editorial_rehearsal_translation_retirement_table_exists( $original_db, $historical_table ) ) {
			$historical_rows_after = $original_db->get_var( $original_db->prepare( 'SELECT COUNT(*) FROM %i', $historical_table ) );
			editorial_rehearsal_assert( '0' === (string) $historical_rows_after && '' === $original_db->last_error, 'Normal table creation imported historical translation rows.' );
		}
		$tables_after_contract = $original_db->get_col( 'SHOW TABLES' );
		editorial_rehearsal_assert( is_array( $tables_after_contract ) && '' === $original_db->last_error, 'Translation retirement post-contraction table census failed.' );
		sort( $tables_after_contract, SORT_STRING );
		editorial_rehearsal_assert( $tables_before === $tables_after_contract, 'Normal table creation changed the preexisting table inventory after translation contraction.' );
		$schema_after_create_tables = editorial_rehearsal_translation_retirement_schema_census( $original_db, $tables_after_contract );
		editorial_rehearsal_assert( $schema_before === $schema_after_create_tables, 'Normal table creation changed an existing table definition.' );
		editorial_rehearsal_assert( editorial_rehearsal_translation_retirement_rows( $original_db, $items_table ) === $items_before_create_tables && editorial_rehearsal_translation_retirement_rows( $original_db, $versions_table ) === $versions_before_create_tables, 'Normal table creation changed catalogue or canonical versions.' );
		++$cases;

		editorial_rehearsal_translation_retirement_create_table( $original_db, $legacy_table );
		$created_current_table = true;
		editorial_rehearsal_assert( editorial_rehearsal_translation_retirement_show_create( $original_db, $legacy_table ) === $fixture_table_schema, 'Fixture-owned inverse table schema did not match its exact nine-column preimage.' );

		$connection->reset_protocol_counts();
		$wpdb        = $connection;
		$restore_one = Free_Library_Translation_Retirement::restore( $manifest, $users['admin'] );
		$wpdb        = $original_db;
		editorial_rehearsal_translation_retirement_assert_result( $restore_one, 'restore', $manifest_digest, false );
		$restore_receipt_preimage = $owned_option( $original_db, $restore_key, $restore_values_owned );
		editorial_rehearsal_assert( is_array( $restore_receipt_preimage ) && 'no' === $restore_receipt_preimage['autoload'] && editorial_rehearsal_translation_retirement_option( $original_db, $receipt_key ) === $receipt_preimage, 'Inverse receipt was not immutable or was not stored without autoload.' );
		editorial_rehearsal_assert( editorial_rehearsal_translation_retirement_rows( $original_db, $legacy_table ) === $legacy_before && null === editorial_rehearsal_translation_retirement_option( $original_db, $alias_option ), 'Restore did not reproduce all original nine-field rows and absent alias option.' );
		editorial_rehearsal_assert( $items_snapshot( $original_db ) === $items_before && $versions_snapshot( $original_db ) === $versions_before && file_get_contents( $private_file ) === $private_contents, 'Restore changed canonical items, versions or protected media bytes.' );
		++$cases;

		$connection->reset_protocol_counts();
		$wpdb               = $connection;
		$restore_one_replay = Free_Library_Translation_Retirement::restore( $manifest, $users['admin'] );
		$wpdb               = $original_db;
		editorial_rehearsal_translation_retirement_assert_result( $restore_one_replay, 'restore', $manifest_digest, true );
		editorial_rehearsal_assert( array_replace( $restore_one, array( 'replay' => true ) ) === $restore_one_replay && 0 === $connection->legacy_delete_hits && 0 === $connection->alias_state_write_hits && 0 === $connection->receipt_insert_hits && 0 === $connection->unexpected_writes, 'Restore replay changed its result identity or repeated persistent writes.' );
		editorial_rehearsal_assert( editorial_rehearsal_translation_retirement_option( $original_db, $restore_key ) === $restore_receipt_preimage && editorial_rehearsal_translation_retirement_option( $original_db, $receipt_key ) === $receipt_preimage && editorial_rehearsal_translation_retirement_rows( $original_db, $legacy_table ) === $legacy_before, 'Restore replay changed an immutable receipt or the restored nine-field rows.' );
		++$cases;

		$connection->reset_protocol_counts();
		$wpdb             = $connection;
		$reapply_restored = Free_Library_Translation_Retirement::apply( $manifest, $users['admin'] );
		$wpdb             = $original_db;
		editorial_rehearsal_assert( is_wp_error( $reapply_restored ) && 'translation_retirement_apply_failed' === $reapply_restored->get_error_code(), 'A restored manifest was incorrectly applied again.' );
		$reapply_data = $reapply_restored->get_error_data();
		editorial_rehearsal_assert( is_array( $reapply_data ) && 'not_committed' === ( $reapply_data['outcome'] ?? null ) && 0 === $connection->legacy_delete_hits && 0 === $connection->alias_state_write_hits && 0 === $connection->receipt_insert_hits && 0 === $connection->unexpected_writes, 'Restored-manifest refusal wrote data or returned an uncertain result.' );
		editorial_rehearsal_assert( editorial_rehearsal_translation_retirement_rows( $original_db, $legacy_table ) === $legacy_before && null === editorial_rehearsal_translation_retirement_option( $original_db, $alias_option ), 'Restored-manifest refusal changed the exact source preimage.' );
		++$cases;

		editorial_rehearsal_assert( defined( 'IARF_LMS_Library_Gateway::EDITORIAL_REHEARSAL_DOUBLE' ) && true === IARF_LMS_Library_Gateway::EDITORIAL_REHEARSAL_DOUBLE, 'Owned-item authority requires the fixture-local neutral gateway double.' );
		$owned_case_preimage = array(
			'legacy'   => editorial_rehearsal_translation_retirement_rows( $original_db, $legacy_table ),
			'items'    => editorial_rehearsal_translation_retirement_rows( $original_db, $items_table ),
			'versions' => editorial_rehearsal_translation_retirement_rows( $original_db, $versions_table ),
			'options'  => editorial_rehearsal_translation_retirement_rows( $original_db, $options_table, 'option_id' ),
		);
		$owned_item          = $insert_item( 'translation-retire-owned-' . $nonce );
		$owned_course        = 900000 + random_int( 1, 99999 );
		$owned_extra         = wp_json_encode(
			array(
				'lms_course_id'   => $owned_course,
				'lms_sync_mode'   => 'owned',
				'lms_entity_type' => 'course',
			),
			JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
		);
		editorial_rehearsal_assert( is_string( $owned_extra ), 'Owned-item projection marker encoding failed.' );
		$owned_item_update = $original_db->update(
			$items_table,
			array(
				'lms_mode'   => 1,
				'extra_data' => $owned_extra,
			),
			array( 'id' => $owned_item )
		);
		editorial_rehearsal_assert( 1 === (int) $owned_item_update, 'Owned-item projection marker seed failed.' );
		$owned_legacy_id  = $base + 5;
		$owned_version_id = $base + 30;
		$owned_source     = 'fixture-drive-owned-' . $nonce;
		$owned_filename   = 'owned-' . $nonce . '.vtt';
		$owned_notes      = 'Fixture owned subtitle';
		$owned_legacy     = array(
			'id'                => $owned_legacy_id,
			'item_id'           => $owned_item,
			'language'          => 'pl',
			'type'              => 'subtitle',
			'source_type'       => 'google_drive',
			'source_value'      => $owned_source,
			'notes'             => $owned_notes,
			'is_encrypted'      => 0,
			'original_filename' => $owned_filename,
		);
		editorial_rehearsal_assert( 1 === (int) $original_db->insert( $legacy_table, $owned_legacy ), 'Owned-item translation source seed failed.' );
		editorial_rehearsal_translation_retirement_insert_version(
			$original_db,
			$versions_table,
			$owned_version_id,
			$owned_item,
			$users['admin'],
			array(
				'source_type'       => 'google_drive',
				'source_value'      => $owned_source,
				'original_filename' => $owned_filename,
				'language_code'     => 'pl',
				'variant_label'     => $owned_notes,
				'readiness_status'  => 'quarantined',
			)
		);
		$owned_versions[] = $owned_version_id;
		IARF_LMS_Library_Gateway::$translation_retirement_decision = 'allow';
		$owned_gateway_calls_before                                = count( IARF_LMS_Library_Gateway::$translation_retirement_calls );
		$owned_manifest = Free_Library_Translation_Retirement::plan( $users['admin'] );
		editorial_rehearsal_assert( is_array( $owned_manifest ) && 5 === count( $owned_manifest['records'] ), 'Owned-item allow plan did not classify the complete five-row source census.' );
		$owned_manifest_record = null;
		foreach ( $owned_manifest['records'] as $record ) {
			if ( $owned_legacy_id === (int) $record['legacy']['id'] ) {
				$owned_manifest_record = $record;
				break;
			}
		}
		$owned_plan_last_call = IARF_LMS_Library_Gateway::$translation_retirement_calls[ count( IARF_LMS_Library_Gateway::$translation_retirement_calls ) - 1 ] ?? null;
		editorial_rehearsal_assert( is_array( $owned_manifest_record ) && 'canonical' === $owned_manifest_record['action'] && $owned_version_id === $owned_manifest_record['version_id'] && count( IARF_LMS_Library_Gateway::$translation_retirement_calls ) === $owned_gateway_calls_before + 1 && array( $owned_course, 'content', $users['admin'] ) === $owned_plan_last_call, 'Owned-item plan did not receive the exact allow from the projection authority.' );
		$owned_deny_preimage                                       = array(
			'legacy'   => editorial_rehearsal_translation_retirement_rows( $original_db, $legacy_table ),
			'items'    => editorial_rehearsal_translation_retirement_rows( $original_db, $items_table ),
			'versions' => editorial_rehearsal_translation_retirement_rows( $original_db, $versions_table ),
			'options'  => editorial_rehearsal_translation_retirement_rows( $original_db, $options_table, 'option_id' ),
		);
		IARF_LMS_Library_Gateway::$translation_retirement_decision = 'deny';
		$connection->reset_protocol_counts();
		$wpdb            = $connection;
		$owned_deny      = Free_Library_Translation_Retirement::apply( $owned_manifest, $users['admin'] );
		$wpdb            = $original_db;
		$owned_deny_data = is_wp_error( $owned_deny ) ? $owned_deny->get_error_data() : null;
		editorial_rehearsal_assert( is_wp_error( $owned_deny ) && 'translation_retirement_apply_failed' === $owned_deny->get_error_code() && is_array( $owned_deny_data ) && 'not_committed' === ( $owned_deny_data['outcome'] ?? null ), 'Owned-item policy denial did not refuse the stale plan before commit.' );
		$owned_deny_last_call = IARF_LMS_Library_Gateway::$translation_retirement_calls[ count( IARF_LMS_Library_Gateway::$translation_retirement_calls ) - 1 ] ?? null;
		editorial_rehearsal_assert( count( IARF_LMS_Library_Gateway::$translation_retirement_calls ) === $owned_gateway_calls_before + 2 && array( $owned_course, 'content', $users['admin'] ) === $owned_deny_last_call, 'Owned-item reproof did not call the exact projection authority as the explicit actor.' );
		editorial_rehearsal_assert(
			array(
				'legacy'   => editorial_rehearsal_translation_retirement_rows( $original_db, $legacy_table ),
				'items'    => editorial_rehearsal_translation_retirement_rows( $original_db, $items_table ),
				'versions' => editorial_rehearsal_translation_retirement_rows( $original_db, $versions_table ),
				'options'  => editorial_rehearsal_translation_retirement_rows( $original_db, $options_table, 'option_id' ),
			) === $owned_deny_preimage,
			'Owned-item policy denial changed the whole translation/item/version/options family.'
		);
		editorial_rehearsal_assert( 0 === $connection->legacy_delete_hits && 0 === $connection->alias_state_write_hits && 0 === $connection->receipt_insert_hits && 0 === $connection->commit_hits && 0 === $connection->unexpected_writes && false === Free_Library_Transaction_State::is_active( $connection ), 'Owned-item policy denial attempted a persistent write or left a transaction open.' );
		IARF_LMS_Library_Gateway::$translation_retirement_decision = 'allow';
		++$cases;
		$deleted_owned_source  = $original_db->delete( $legacy_table, array( 'id' => $owned_legacy_id ) );
		$deleted_owned_version = $original_db->delete( $versions_table, array( 'id' => $owned_version_id ) );
		$deleted_owned_item    = $original_db->delete( $items_table, array( 'id' => $owned_item ) );
		editorial_rehearsal_assert( 1 === (int) $deleted_owned_source && 1 === (int) $deleted_owned_version && 1 === (int) $deleted_owned_item, 'Fixture-owned owned-item records could not be removed after the deny case.' );
		$owned_items    = array_values( array_diff( $owned_items, array( $owned_item ) ) );
		$owned_versions = array_values( array_diff( $owned_versions, array( $owned_version_id ) ) );
		editorial_rehearsal_assert(
			array(
				'legacy'   => editorial_rehearsal_translation_retirement_rows( $original_db, $legacy_table ),
				'items'    => editorial_rehearsal_translation_retirement_rows( $original_db, $items_table ),
				'versions' => editorial_rehearsal_translation_retirement_rows( $original_db, $versions_table ),
				'options'  => editorial_rehearsal_translation_retirement_rows( $original_db, $options_table, 'option_id' ),
			) === $owned_case_preimage,
			'Owned-item deny fixture cleanup changed the prior exact family preimage.'
		);

		$deadline = microtime( true ) + 2.0;
		while ( gmdate( 'Y-m-d H:i:s' ) === $manifest['created_at'] && microtime( true ) < $deadline ) {
			usleep( 100000 );
		}
		editorial_rehearsal_assert( gmdate( 'Y-m-d H:i:s' ) !== $manifest['created_at'], 'Translation retirement second replay digest could not be separated within the bounded wait.' );
		$manifest_two = Free_Library_Translation_Retirement::plan( $users['admin'] );
		editorial_rehearsal_assert( is_array( $manifest_two ) && 4 === count( $manifest_two['records'] ) && $manifest['created_at'] !== $manifest_two['created_at'], 'Translation retirement second private plan was not a fresh exact preimage.' );
		$connection->reset_protocol_counts();
		$connection->fault = 'commit_after_apply';
		$wpdb              = $connection;
		$commit_unknown    = Free_Library_Translation_Retirement::apply( $manifest_two, $users['admin'] );
		$wpdb              = $original_db;
		editorial_rehearsal_assert( is_wp_error( $commit_unknown ) && 'translation_retirement_apply_failed' === $commit_unknown->get_error_code(), 'Commit-response fault did not return a finite apply failure.' );
		$commit_data = $commit_unknown->get_error_data();
		editorial_rehearsal_assert( is_array( $commit_data ) && 'commit' === ( $commit_data['stage'] ?? null ) && 'unknown' === ( $commit_data['outcome'] ?? null ) && 1 === $connection->commit_hits && $connection->legacy_delete_hits > 0 && 1 === $connection->alias_state_write_hits && 1 === $connection->receipt_insert_hits && 0 === $connection->unexpected_writes, 'Commit-response fault did not record an actual commit after the owned writes.' );
		$connection->fault = '';
		$wpdb              = $original_db;
		$verify_two        = Free_Library_Translation_Retirement::verify( $manifest_two, $users['admin'] );
		editorial_rehearsal_assert( is_array( $verify_two ) && 'verify' === $verify_two['operation'] && 'completed' === $verify_two['outcome'] && false === $verify_two['replay'] && 4 === $verify_two['selected_count'] && 3 === $verify_two['canonical_count'] && 1 === $verify_two['placeholder_count'], 'Independent verification did not prove the committed uncertain outcome.' );
		$manifest_digest_two = $verify_two['manifest_digest'];
		editorial_rehearsal_assert( is_string( $manifest_digest_two ) && 1 === preg_match( '/\A[a-f0-9]{64}\z/D', $manifest_digest_two ) && $manifest_digest !== $manifest_digest_two, 'Second manifest digest was invalid or repeated.' );
		$receipt_key_two      = 'free_library_translation_retirement_receipt_v1_' . $manifest_digest_two;
		$restore_key_two      = 'free_library_translation_retirement_restore_v1_' . $manifest_digest_two;
		$receipt_preimage_two = $owned_option( $original_db, $receipt_key_two, $receipt_values_owned );
		editorial_rehearsal_assert( is_array( $receipt_preimage_two ) && 'no' === $receipt_preimage_two['autoload'], 'Uncertain committed apply did not retain its immutable receipt.' );
		++$mutation_faults;
		++$cases;

		$connection->reset_protocol_counts();
		$wpdb             = $connection;
		$apply_two_replay = Free_Library_Translation_Retirement::apply( $manifest_two, $users['admin'] );
		$wpdb             = $original_db;
		editorial_rehearsal_translation_retirement_assert_result( $apply_two_replay, 'apply', $manifest_digest_two, true );
		editorial_rehearsal_assert( 0 === $connection->legacy_delete_hits && 0 === $connection->alias_state_write_hits && 0 === $connection->receipt_insert_hits && 1 === $connection->commit_hits && 0 === $connection->unexpected_writes && editorial_rehearsal_translation_retirement_option( $original_db, $receipt_key_two ) === $receipt_preimage_two, 'Replay after uncertain commit repeated writes or changed its immutable receipt.' );
		++$cases;

		$connection->reset_protocol_counts();
		$wpdb        = $connection;
		$restore_two = Free_Library_Translation_Retirement::restore( $manifest_two, $users['admin'] );
		$wpdb        = $original_db;
		editorial_rehearsal_translation_retirement_assert_result( $restore_two, 'restore', $manifest_digest_two, false );
		$restore_receipt_preimage_two = $owned_option( $original_db, $restore_key_two, $restore_values_owned );
		editorial_rehearsal_assert( is_array( $restore_receipt_preimage_two ) && 'no' === $restore_receipt_preimage_two['autoload'] && editorial_rehearsal_translation_retirement_option( $original_db, $receipt_key_two ) === $receipt_preimage_two, 'Second inverse receipt was not immutable or was not persisted without autoload.' );
		editorial_rehearsal_assert( editorial_rehearsal_translation_retirement_rows( $original_db, $legacy_table ) === $legacy_before && null === editorial_rehearsal_translation_retirement_option( $original_db, $alias_option ) && $items_snapshot( $original_db ) === $items_before && $versions_snapshot( $original_db ) === $versions_before, 'Second restore did not reproduce the complete source and canonical preimages.' );
		++$cases;
		$connection->reset_protocol_counts();
		$wpdb               = $connection;
		$restore_two_replay = Free_Library_Translation_Retirement::restore( $manifest_two, $users['admin'] );
		$wpdb               = $original_db;
		editorial_rehearsal_translation_retirement_assert_result( $restore_two_replay, 'restore', $manifest_digest_two, true );
		editorial_rehearsal_assert( 0 === $connection->legacy_delete_hits && 0 === $connection->alias_state_write_hits && 0 === $connection->receipt_insert_hits && 0 === $connection->unexpected_writes && editorial_rehearsal_translation_retirement_option( $original_db, $restore_key_two ) === $restore_receipt_preimage_two && editorial_rehearsal_translation_retirement_option( $original_db, $receipt_key_two ) === $receipt_preimage_two, 'Second restore replay changed data or immutable receipts.' );
		++$cases;

		$cleanup_reference_cases = editorial_rehearsal_translation_retirement_reference_metadata_cases( $original_db, $versions_table, $ready_item, $users['admin'], $nonce, $owned_versions );
		editorial_rehearsal_assert( 7 === $cleanup_reference_cases, 'Canonical metadata reference probes did not cover the bounded seven-case contract.' );
		$direct_reference_count = Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', $drive_direct );
		$ready_reference_count  = Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', $drive_ready );
		$orphan_reference_count = Free_Library_External_Media_Cleanup::count_canonical_source_references( 'google_drive', $drive_orphan );
		editorial_rehearsal_assert( $direct_reference_count === $source_reference_baselines[ $drive_direct ] + 1 && $ready_reference_count === $source_reference_baselines[ $drive_ready ] + 1 && $orphan_reference_count === $source_reference_baselines[ $drive_orphan ] + 1, 'Restored canonical rows lost direct, original-tuple or orphan provider references.' );
		editorial_rehearsal_assert( $items_snapshot( $original_db ) === $items_before && $versions_snapshot( $original_db ) === $versions_before && editorial_rehearsal_translation_retirement_rows( $original_db, $legacy_table ) === $legacy_before && null === editorial_rehearsal_translation_retirement_option( $original_db, $alias_option ), 'Final read/reference checks changed the exact fixture family.' );
		editorial_rehearsal_assert( 0 === $http_attempts && (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 ) === $mail_before, 'Translation retirement fixture attempted provider HTTP or mail.' );
		$measurements = array(
			'cases'                         => $cases,
			'stale_refusals'                => $stale_cases,
			'mutation_faults'               => $mutation_faults,
			'owned_policy_deny_cases'       => 1,
			'cleanup_reference_cases'       => 1 + $cleanup_reference_cases,
			'cover_recovery_reference_cases' => $cover_recovery_reference_cases,
			'private_file_preimage_proved'  => true,
			'canonical_preimages_preserved' => true,
			'provider_http_attempts'        => $http_attempts,
			'mail_attempts'                 => (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 ) - $mail_before,
		);
	} catch ( Throwable $error ) {
		// Keep a finite assertion failure visible even if teardown also fails.
		if ( $error instanceof Editorial_Command_Rehearsal_Failure ) {
			fwrite( STDERR, 'Translation retirement case failed: ' . esc_html( $error->getMessage() ) . PHP_EOL );
		} else {
			fwrite( STDERR, 'Translation retirement case raised an unexpected exception.' . PHP_EOL );
		}
		throw $error;
	} finally {
		$wpdb = $original_db;
		wp_set_current_user( $previous_user );
		remove_filter( 'pre_http_request', $http_filter, PHP_INT_MIN );
		if ( null !== $private_filter ) {
			remove_filter( 'free_library_private_media_root', $private_filter, PHP_INT_MIN );
		}

		$cleanup_failures = array();
		if ( $connection instanceof Editorial_Translation_Retirement_Fault_WPDB ) {
			try {
				if ( Free_Library_Transaction_State::is_active( $connection ) ) {
					$rollback = $connection->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					if ( ! is_int( $rollback ) || Free_Library_Transaction_State::is_active( $connection ) ) {
						$cleanup_failures[] = 'transaction';
					}
				}
			} catch ( Throwable $error ) {
				$cleanup_failures[] = 'transaction';
			}
			$wpdb = $original_db;
			$connection->close();
		}

		foreach ( array( array( $versions_table, $owned_versions ), array( $items_table, $owned_items ) ) as $owned_table ) {
			list( $table, $ids ) = $owned_table;
			foreach ( array_unique( array_map( 'intval', $ids ) ) as $id ) {
				try {
					$original_db->delete( $table, array( 'id' => $id ) );
				} catch ( Throwable $error ) {
					$cleanup_failures[] = 'catalogue_rows';
				}
			}
		}

		$option_cleanup_specs = array( $alias_option => $alias_values_owned[ $alias_option ] ?? array() );
		if ( '' !== $receipt_key ) {
			$option_cleanup_specs[ $receipt_key ] = $receipt_values_owned[ $receipt_key ] ?? array();
		}
		if ( '' !== $restore_key ) {
			$option_cleanup_specs[ $restore_key ] = $restore_values_owned[ $restore_key ] ?? array();
		}
		if ( '' !== $receipt_key_two ) {
			$option_cleanup_specs[ $receipt_key_two ] = $receipt_values_owned[ $receipt_key_two ] ?? array();
		}
		if ( '' !== $restore_key_two ) {
			$option_cleanup_specs[ $restore_key_two ] = $restore_values_owned[ $restore_key_two ] ?? array();
		}
		foreach ( $option_cleanup_specs as $name => $known_values ) {
			try {
				editorial_rehearsal_translation_retirement_remove_option( $original_db, (string) $name, $known_values );
			} catch ( Throwable $error ) {
				$cleanup_failures[] = 'options';
			}
		}

		try {
			if ( editorial_rehearsal_translation_retirement_table_exists( $original_db, $legacy_table ) ) {
				$dropped = $original_db->query( $original_db->prepare( 'DROP TABLE %i', $legacy_table ) );
				if ( true !== $dropped || '' !== $original_db->last_error ) {
					$cleanup_failures[] = 'legacy_table';
				}
			}
		} catch ( Throwable $error ) {
			$cleanup_failures[] = 'legacy_table';
		}
		if ( $items_auto_increment_before > 0 && $versions_auto_increment_before > 0 && $options_auto_increment_before > 0 ) {
			foreach ( array(
				$items_table    => $items_auto_increment_before,
				$versions_table => $versions_auto_increment_before,
				$options_table  => $options_auto_increment_before,
			) as $table => $next_id ) {
				try {
					$reset = $original_db->query( $original_db->prepare( 'ALTER TABLE %i AUTO_INCREMENT = %d', $table, $next_id ) );
					if ( true !== $reset || '' !== $original_db->last_error ) {
						$cleanup_failures[] = 'auto_increment';
					}
				} catch ( Throwable $error ) {
					$cleanup_failures[] = 'auto_increment';
				}
			}
		}
		if ( '' !== $private_file && file_exists( $private_file ) && ! unlink( $private_file ) ) {
			$cleanup_failures[] = 'private_file';
		}
		if ( '' !== $private_file && is_dir( dirname( $private_file ) ) && ! rmdir( dirname( $private_file ) ) ) {
			$cleanup_failures[] = 'private_directory';
		}
		if ( '' !== $private_root && is_dir( $private_root . '/items' ) && ! rmdir( $private_root . '/items' ) ) {
			$cleanup_failures[] = 'private_items_directory';
		}
		if ( '' !== $private_root && is_dir( $private_root ) && ! rmdir( $private_root ) ) {
			$cleanup_failures[] = 'private_root';
		}

		editorial_rehearsal_assert( array() === $cleanup_failures, 'Translation retirement fixture cleanup failed: ' . implode( ', ', array_unique( $cleanup_failures ) ) . '.' );
		if ( array() !== $tables_before ) {
			$tables_after = $original_db->get_col( 'SHOW TABLES' );
			sort( $tables_after, SORT_STRING );
			editorial_rehearsal_assert( $tables_before === $tables_after, 'Translation retirement fixture changed the exact table inventory.' );
			editorial_rehearsal_assert( editorial_rehearsal_translation_retirement_schema_census( $original_db, $tables_before ) === $schema_before, 'Translation retirement fixture changed a preexisting table schema.' );
			editorial_rehearsal_assert( editorial_rehearsal_translation_retirement_rows( $original_db, $items_table ) === $items_table_preimage && editorial_rehearsal_translation_retirement_rows( $original_db, $versions_table ) === $versions_table_preimage, 'Translation retirement fixture did not restore canonical row preimages.' );
			editorial_rehearsal_assert( editorial_rehearsal_translation_retirement_rows( $original_db, $options_table, 'option_id' ) === $options_table_preimage, 'Translation retirement fixture did not restore the exact option preimage.' );
			editorial_rehearsal_assert( editorial_rehearsal_translation_retirement_auto_increment( $original_db, $items_table ) === $items_auto_increment_before && editorial_rehearsal_translation_retirement_auto_increment( $original_db, $versions_table ) === $versions_auto_increment_before && editorial_rehearsal_translation_retirement_auto_increment( $original_db, $options_table ) === $options_auto_increment_before, 'Translation retirement fixture did not restore table identity counters.' );
			editorial_rehearsal_assert( ! editorial_rehearsal_translation_retirement_table_exists( $original_db, $legacy_table ), 'Translation retirement fixture did not restore the original absent current-table schema.' );
		}
	}

	return $measurements;
}
