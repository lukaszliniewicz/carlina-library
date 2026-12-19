<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- This feature fixture includes its scoped database observer.
/**
 * Native proof for retained translation download identity resolution.
 *
 * The fixture seeds only owned disposable Library rows and one exact alias
 * option preimage. Lookups must use canonical versions and the reviewed alias
 * option; neither retired translation table is consulted.
 *
 * @package Free_Library
 */

declare( strict_types=1 );

// phpcs:disable WordPress.Files.FileName.InvalidClassFileName, WordPress.WP.GlobalVariablesOverride.Prohibited -- The fault observer is the exact disposable connection and the finally block restores WordPress's original connection.

/**
 * Run the bounded native translation rehearsal.
 *
 * @param array $users Fixture input.
 * @return array Verified fixture result.
 */
function editorial_rehearsal_translation_download_identity( array $users ): array {
	global $wpdb;

	if ( ! class_exists( 'Editorial_Translation_Download_Identity_WPDB', false ) ) {
		// phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The observer class is scoped to this disposable native fixture.
		/**
		 * Observes bounded alias lookups and injects one option-read failure.
		 */
		class Editorial_Translation_Download_Identity_WPDB extends wpdb {
			/**
			 * Items table.
			 *
			 * @var string
			 */
			public string $items_table = '';
			/**
			 * Versions table.
			 *
			 * @var string
			 */
			public string $versions_table = '';
			/**
			 * Alias option.
			 *
			 * @var string
			 */
			public string $alias_option = '';
			/**
			 * Alias option table.
			 *
			 * @var string
			 */
			public string $alias_option_table = '';
			/**
			 * Current translations table.
			 *
			 * @var string
			 */
			public string $current_translations_table = '';
			/**
			 * Historical translations table.
			 *
			 * @var string
			 */
			public string $historical_translations_table = '';
			/**
			 * Fault.
			 *
			 * @var string
			 */
			public string $fault = '';
			/**
			 * Alias reads.
			 *
			 * @var int
			 */
			public int $alias_reads = 0;
			/**
			 * Item reads.
			 *
			 * @var int
			 */
			public int $item_reads = 0;
			/**
			 * Retired table reads.
			 *
			 * @var int
			 */
			public int $retired_table_reads = 0;
			/**
			 * Library writes.
			 *
			 * @var int
			 */
			public int $library_writes = 0;
			/**
			 * Alias read faults.
			 *
			 * @var int
			 */
			public int $alias_read_faults = 0;

			/**
			 * Observe admitted SQL and inject the selected fault.
			 *
			 * @param mixed $query Fixture input.
			 */
			public function query( $query ) {
				$sql = (string) $query;
				if ( 1 === preg_match( '/^\s*SELECT\b/i', $sql ) && false !== strpos( $sql, $this->alias_option_table ) && false !== strpos( $sql, $this->alias_option ) ) {
					++$this->alias_reads;
					if ( 'alias_option_read' === $this->fault ) {
						++$this->alias_read_faults;
						$this->last_error  = 'fixture alias option read fault';
						$this->last_result = array();
						return false;
					}
				}
				if ( 1 === preg_match( '/^\s*SELECT\b/i', $sql ) && false !== strpos( $sql, $this->items_table ) ) {
					++$this->item_reads;
				}
				if ( false !== strpos( $sql, $this->current_translations_table ) || false !== strpos( $sql, $this->historical_translations_table ) ) {
					++$this->retired_table_reads;
				}
				if ( 1 === preg_match( '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|DROP|CREATE|TRUNCATE)\b/i', $sql ) && 1 === preg_match( '/free_library_/i', $sql ) ) {
					++$this->library_writes;
				}
				return parent::query( $query );
			}

			/**
			 * Fixture helper for reset measurements.
			 *
			 * @return void Verified fixture result.
			 */
			public function reset_measurements(): void {
				$this->alias_reads         = 0;
				$this->item_reads          = 0;
				$this->retired_table_reads = 0;
				$this->library_writes      = 0;
				$this->alias_read_faults   = 0;
				$this->fault               = '';
				$this->last_error          = '';
			}
		}
	}

	$original_db                   = $wpdb;
	$previous_user                 = get_current_user_id();
	$items_table                   = editorial_rehearsal_table( 'items' );
	$versions_table                = editorial_rehearsal_table( 'item_versions' );
	$options_table                 = $wpdb->options;
	$alias_option                  = 'free_library_translation_retirement_aliases_v1';
	$current_translations_table    = $wpdb->prefix . 'free_library_item_translations';
	$historical_translations_table = $wpdb->prefix . 'free_library_translations';
	$owned_items                   = array();
	$owned_versions                = array();
	$option_preimage               = null;
	$option_seeded                 = false;
	$http_attempts                 = 0;
	$http_filter                   = static function ( $preempt, $args, $url ) use ( &$http_attempts ) {
		unset( $preempt, $args, $url );
		++$http_attempts;
		return new WP_Error( 'fixture_http_blocked', 'Unexpected HTTP attempt in a database-only lookup.' );
	};
	$mail_before                   = (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 );
	$connection                    = null;
	$controller                    = null;
	$lookup                        = null;
	$permission                    = null;
	$cases                         = 0;
	$measurement                   = array();

	$insert_item    = static function ( string $slug ) use ( &$owned_items, $users ): int {
		$id            = editorial_rehearsal_item( $slug, $users['admin'], 'publish', 'public' );
		$owned_items[] = $id;
		return $id;
	};
	$insert_version = static function ( int $item_id, string $role, string $readiness, string $source_suffix ) use ( &$owned_versions, $users, $versions_table ): int {
		global $wpdb;
		$fields = array(
			'item_id'             => $item_id,
			'author_id'           => $users['admin'],
			'file_type'           => 'webvtt',
			'source_type'         => 'local_file',
			'source_value'        => 'protected-local://translation-identity/' . $source_suffix . '.vtt',
			'is_encrypted'        => 0,
			'original_filename'   => $source_suffix . '.vtt',
			'language_code'       => 'pl',
			'variant_label'       => 'Native identity fixture',
			'version_role'        => $role,
			'is_primary'          => 0,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'source_metadata'     => '{}',
			'readiness_status'    => $readiness,
			'playback_compatible' => 0,
			'provider_managed'    => 0,
			'source_hash'         => null,
			'date_created'        => '2026-10-11 12:00:00',
		);
		editorial_rehearsal_assert( 1 === (int) $wpdb->insert( $versions_table, $fields ), 'Translation identity version seed failed.' );
		$id = (int) $wpdb->insert_id;
		editorial_rehearsal_assert( $id > 0, 'Translation identity version did not receive an ID.' );
		$owned_versions[] = $id;
		return $id;
	};

	$set_option = static function ( array $aliases ) use ( $original_db, $options_table, $alias_option, &$option_preimage, &$option_seeded ): void {
		$row = $original_db->get_row( $original_db->prepare( 'SELECT option_id,option_name,option_value,autoload FROM %i WHERE option_name = %s', $options_table, $alias_option ), ARRAY_A );
		editorial_rehearsal_assert( '' === $original_db->last_error, 'Translation alias option preimage read failed.' );
		$option_preimage = is_array( $row ) ? $row : null;
		$value           = wp_json_encode( (object) $aliases );
		editorial_rehearsal_assert( is_string( $value ), 'Translation alias option JSON encoding failed.' );
		if ( null === $option_preimage ) {
			editorial_rehearsal_assert(
				1 === (int) $original_db->insert(
					$options_table,
					array(
						'option_name'  => $alias_option,
						'option_value' => $value,
						'autoload'     => 'no',
					)
				),
				'Translation alias option seed failed.'
			);
			$option_seeded = true;
		} else {
			editorial_rehearsal_assert( 1 === (int) $original_db->update( $options_table, array( 'option_value' => $value ), array( 'option_id' => (int) $option_preimage['option_id'] ) ), 'Translation alias option replacement failed.' );
		}
	};

	$read_record  = static function ( string $type, int $id ) use ( &$lookup ) {
		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'type', $type );
		$request->set_param( 'id', $id );
		return $lookup->invoke( $GLOBALS['editorial_rehearsal_translation_identity_controller'], $request );
	};
	$make_request = static function ( string $type, int $id ): WP_REST_Request {
		$request = new WP_REST_Request( 'GET' );
		$request->set_param( 'type', $type );
		$request->set_param( 'id', $id );
		return $request;
	};

	add_filter( 'pre_http_request', $http_filter, PHP_INT_MIN, 3 );
	try {
		wp_set_current_user( $users['admin'] );
		$items_before        = editorial_rehearsal_count( 'SELECT COUNT(*) FROM ' . $items_table );
		$versions_before     = editorial_rehearsal_count( 'SELECT COUNT(*) FROM ' . $versions_table );
		$direct_item         = $insert_item( 'translation-identity-direct-' . bin2hex( random_bytes( 4 ) ) );
		$alias_item          = $insert_item( 'translation-identity-alias-' . bin2hex( random_bytes( 4 ) ) );
		$collision_item      = $insert_item( 'translation-identity-collision-' . bin2hex( random_bytes( 4 ) ) );
		$mapped_item         = $insert_item( 'translation-identity-mapped-' . bin2hex( random_bytes( 4 ) ) );
		$unready_item        = $insert_item( 'translation-identity-unready-' . bin2hex( random_bytes( 4 ) ) );
		$mismatch_item       = $insert_item( 'translation-identity-mismatch-' . bin2hex( random_bytes( 4 ) ) );
		$direct_id           = $insert_version( $direct_item, 'subtitle', 'ready', 'direct' );
		$alias_target_id     = $insert_version( $alias_item, 'subtitle', 'ready', 'alias' );
		$collision_direct_id = $insert_version( $collision_item, 'subtitle', 'ready', 'collision-direct' );
		$collision_target_id = $insert_version( $mapped_item, 'subtitle', 'ready', 'collision-target' );
		$same_identity_id    = $insert_version( $mapped_item, 'subtitle', 'ready', 'same-identity' );
		$unready_id          = $insert_version( $unready_item, 'subtitle', 'quarantined', 'unready' );
		$mismatch_id         = $insert_version( $mismatch_item, 'subtitle', 'ready', 'mismatch' );
		$orphan_item_id      = (int) $original_db->get_var( 'SELECT COALESCE(MAX(id), 0) + 100000 FROM ' . $items_table );
		editorial_rehearsal_assert( $orphan_item_id > 0, 'Translation identity orphan fixture ID could not be selected.' );
		$orphan_id             = $insert_version( $orphan_item_id, 'subtitle', 'quarantined', 'orphan' );
		$main_item             = $insert_item( 'translation-identity-main-role-' . bin2hex( random_bytes( 4 ) ) );
		$main_id               = $insert_version( $main_item, 'main', 'ready', 'main-role' );
		$retired_role_item     = $insert_item( 'translation-identity-retired-role-' . bin2hex( random_bytes( 4 ) ) );
		$retired_role_id       = $insert_version( $retired_role_item, 'translation', 'ready', 'retired-role' );
		$orphan_alias_id       = max( $owned_versions ) + 1000;
		$absent_id             = $orphan_alias_id + 1;
		$retired_role_alias_id = $orphan_alias_id + 2;
		$aliases               = array(
			$alias_target_id + 1000 => array(
				'item_id'    => $alias_item,
				'version_id' => $alias_target_id,
			),
			$collision_direct_id    => array(
				'item_id'    => $mapped_item,
				'version_id' => $collision_target_id,
			),
			$same_identity_id       => array(
				'item_id'    => $mapped_item,
				'version_id' => $same_identity_id,
			),
			$orphan_alias_id        => array(
				'item_id'    => $orphan_item_id,
				'version_id' => $orphan_id,
			),
			$main_id                => array(
				'item_id'    => $main_item,
				'version_id' => null,
			),
			$mismatch_id + 1000     => array(
				'item_id'    => $mapped_item,
				'version_id' => $mismatch_id,
			),
			$unready_id + 1000      => array(
				'item_id'    => $unready_item,
				'version_id' => $unready_id,
			),
			$retired_role_alias_id  => array(
				'item_id'    => $retired_role_item,
				'version_id' => $retired_role_id,
			),
		);
		$set_option( $aliases );

		$reflection = new ReflectionClass( 'Free_Library_REST_Uploads_Controller' );
		$controller = $reflection->newInstanceWithoutConstructor();
		$GLOBALS['editorial_rehearsal_translation_identity_controller'] = $controller;
		$lookup = new ReflectionMethod( $controller, 'get_download_version' );

		$permission_method = new ReflectionMethod( $controller, 'check_download_permissions' );

		$connection = new Editorial_Translation_Download_Identity_WPDB( $original_db->dbuser, $original_db->dbpassword, $original_db->dbname, $original_db->dbhost );
		$connection->set_prefix( $original_db->prefix );
		$connection->items_table                   = $items_table;
		$connection->versions_table                = $versions_table;
		$connection->alias_option                  = $alias_option;
		$connection->alias_option_table            = $options_table;
		$connection->current_translations_table    = $current_translations_table;
		$connection->historical_translations_table = $historical_translations_table;
		$wpdb                                      = $connection;

		$result = $read_record( 'translation', $direct_id );
		editorial_rehearsal_assert( is_object( $result ) && (int) $result->id === $direct_id, 'Version-only translation identity did not resolve.' );
		++$cases;
		$result = $read_record( 'translation', $alias_target_id + 1000 );
		editorial_rehearsal_assert( is_object( $result ) && (int) $result->id === $alias_target_id && (int) $result->item_id === $alias_item, 'Relational-only translation alias did not resolve its exact canonical version.' );
		++$cases;
		$result = $read_record( 'translation', $collision_direct_id );
		editorial_rehearsal_assert( is_wp_error( $result ) && 'translation_download_ambiguous' === $result->get_error_code() && 409 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'Competing translation identities did not fail as ambiguous.' );
		$permission_result = $permission_method->invoke( $controller, $make_request( 'translation', $collision_direct_id ) );
		editorial_rehearsal_assert( false === $permission_result, 'Ambiguous translation identity entered item authority.' );
		++$cases;
		$result = $read_record( 'translation', $same_identity_id );
		editorial_rehearsal_assert( is_object( $result ) && (int) $result->id === $same_identity_id && (int) $result->item_id === $mapped_item, 'An explicit same-ID alias did not preserve its reviewed identity.' );
		++$cases;
		$result = $read_record( 'translation', $mismatch_id + 1000 );
		editorial_rehearsal_assert( is_wp_error( $result ) && 'translation_download_unavailable' === $result->get_error_code() && 503 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'A mapped-item mismatch did not fail closed.' );
		$permission_result = $permission_method->invoke( $controller, $make_request( 'translation', $mismatch_id + 1000 ) );
		editorial_rehearsal_assert( false === $permission_result, 'Mapped-item mismatch entered item authority.' );
		++$cases;
		$result = $read_record( 'translation', $unready_id + 1000 );
		editorial_rehearsal_assert( is_wp_error( $result ) && 'file_not_found' === $result->get_error_code() && 404 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'An unready mapped version did not remain unavailable.' );
		++$cases;
		$result = $read_record( 'translation', $orphan_alias_id );
		editorial_rehearsal_assert( is_wp_error( $result ) && 'file_not_found' === $result->get_error_code() && 404 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'An orphaned quarantined alias did not remain unavailable.' );
		$permission_result = $permission_method->invoke( $controller, $make_request( 'translation', $orphan_alias_id ) );
		editorial_rehearsal_assert( false === $permission_result, 'An orphaned translation alias entered item authority.' );
		++$cases;
		$result = $read_record( 'translation', $main_id );
		editorial_rehearsal_assert( is_wp_error( $result ) && 'file_not_found' === $result->get_error_code() && 404 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'A main-role version stole a source-less placeholder alias.' );
		++$cases;
		$result = $read_record( 'translation', $absent_id );
		editorial_rehearsal_assert( is_wp_error( $result ) && 'file_not_found' === $result->get_error_code() && 404 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'A cleanly absent translation identity did not return not found.' );
		++$cases;
		$result = $read_record( 'version', $collision_direct_id );
		editorial_rehearsal_assert( is_object( $result ) && (int) $result->id === $collision_direct_id && (int) $result->item_id === $collision_item, 'Canonical version lookup consulted a colliding translation alias.' );
		++$cases;
		$permission_result = $permission_method->invoke( $controller, $make_request( 'translation', $alias_target_id + 1000 ) );
		editorial_rehearsal_assert( true === $permission_result, 'A ready public local translation alias did not pass canonical item policy.' );
		++$cases;

		$retired_role_before = editorial_rehearsal_row( $versions_table, $retired_role_id );
		foreach ( array( $retired_role_id, $retired_role_alias_id ) as $retired_id ) {
			$item_reads_before = $connection->item_reads;
			$result            = $read_record( 'translation', $retired_id );
			editorial_rehearsal_assert(
				is_wp_error( $result ) && 'file_not_found' === $result->get_error_code() && 404 === (int) ( $result->get_error_data()['status'] ?? 0 ),
				'A retired stored role entered direct or mapped translation delivery.'
			);
			editorial_rehearsal_assert( false === $permission_method->invoke( $controller, $make_request( 'translation', $retired_id ) ), 'A retired stored role entered translation permission.' );
			editorial_rehearsal_assert( $item_reads_before === $connection->item_reads && 0 === $connection->library_writes, 'Retired role refusal queried item authority or changed Library state.' );
			editorial_rehearsal_assert( editorial_rehearsal_row( $versions_table, $retired_role_id ) === $retired_role_before, 'Retired role refusal rewrote its stored preimage.' );
			++$cases;
		}

		$connection->reset_measurements();
		$connection->fault = 'alias_option_read';
		$result            = $read_record( 'translation', $alias_target_id + 1000 );
		editorial_rehearsal_assert( is_wp_error( $result ) && 'translation_download_unavailable' === $result->get_error_code() && 503 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'Alias-option SQL failure did not return unavailable.' );
		editorial_rehearsal_assert( false === $permission_method->invoke( $controller, $make_request( 'translation', $alias_target_id + 1000 ) ), 'Alias-option SQL failure did not deny permission.' );
		editorial_rehearsal_assert( 2 === $connection->alias_read_faults && 0 === $connection->item_reads, 'Alias-option failure was not detected before item authority.' );
		++$cases;

		$connection->fault = '';
		$connection->reset_measurements();
		$before_rows = array(
			'items'    => array_map( static fn( int $id ): array => editorial_rehearsal_row( $items_table, $id ), $owned_items ),
			'versions' => array_map( static fn( int $id ): array => editorial_rehearsal_row( $versions_table, $id ), $owned_versions ),
		);
		$result      = $read_record( 'translation', $direct_id );
		$result      = $read_record( 'translation', $alias_target_id + 1000 );
		editorial_rehearsal_assert( is_object( $result ), 'Final bounded translation lookup failed.' );
		$after_rows = array(
			'items'    => array_map( static fn( int $id ): array => editorial_rehearsal_row( $items_table, $id ), $owned_items ),
			'versions' => array_map( static fn( int $id ): array => editorial_rehearsal_row( $versions_table, $id ), $owned_versions ),
		);
		editorial_rehearsal_assert( $before_rows === $after_rows, 'Translation lookups changed seeded catalogue rows.' );
		editorial_rehearsal_assert( 0 === $connection->retired_table_reads, 'Translation lookups inspected a retired translation table.' );
		editorial_rehearsal_assert( 0 === $connection->library_writes, 'Translation lookups wrote Library catalogue or option state.' );
		editorial_rehearsal_assert( 0 === $http_attempts && (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 ) === $mail_before, 'A translation lookup attempted provider HTTP or mail.' );
		$measurement = array(
			'cases'                         => $cases,
			'alias_option_read_failure_503' => true,
			'ambiguous_permission_denied'   => true,
			'ready_local_alias_authorized'  => true,
			'retired_stored_role_refused'   => true,
			'retired_table_reads'           => $connection->retired_table_reads,
			'library_writes'                => $connection->library_writes,
			'provider_http_attempts'        => $http_attempts,
			'mail_attempts'                 => (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 ) - $mail_before,
			'owned_item_rows'               => count( $owned_items ),
			'owned_version_rows'            => count( $owned_versions ),
			'catalogue_rows_restored'       => true,
		);
	} finally {
		$wpdb = $original_db;
		wp_set_current_user( $previous_user );
		remove_filter( 'pre_http_request', $http_filter, PHP_INT_MIN );
		if ( $connection instanceof Editorial_Translation_Download_Identity_WPDB ) {
			$connection->close();
		}
		if ( $owned_versions ) {
			$placeholders = implode( ',', array_fill( 0, count( $owned_versions ), '%d' ) );
			$original_db->query( $original_db->prepare( "DELETE FROM {$versions_table} WHERE id IN ({$placeholders})", ...$owned_versions ) );
		}
		if ( $owned_items ) {
			$placeholders = implode( ',', array_fill( 0, count( $owned_items ), '%d' ) );
			$original_db->query( $original_db->prepare( "DELETE FROM {$items_table} WHERE id IN ({$placeholders})", ...$owned_items ) );
		}
		if ( is_array( $option_preimage ) ) {
			$original_db->update(
				$options_table,
				array(
					'option_name'  => $option_preimage['option_name'],
					'option_value' => $option_preimage['option_value'],
					'autoload'     => $option_preimage['autoload'],
				),
				array( 'option_id' => (int) $option_preimage['option_id'] )
			);
		} elseif ( $option_seeded ) {
			$original_db->delete( $options_table, array( 'option_name' => $alias_option ) );
		}
		unset( $GLOBALS['editorial_rehearsal_translation_identity_controller'] );
	}
	editorial_rehearsal_assert( editorial_rehearsal_count( 'SELECT COUNT(*) FROM ' . $items_table ) === $items_before && editorial_rehearsal_count( 'SELECT COUNT(*) FROM ' . $versions_table ) === $versions_before, 'Translation identity fixture did not restore its catalogue rows.' );
	$restored_option = $original_db->get_row( $original_db->prepare( 'SELECT option_id,option_name,option_value,autoload FROM %i WHERE option_name = %s', $options_table, $alias_option ), ARRAY_A );
	editorial_rehearsal_assert( '' === $original_db->last_error, 'Translation alias option cleanup read failed.' );
	editorial_rehearsal_assert( ( is_array( $restored_option ) ? $restored_option : null ) === $option_preimage, 'Translation identity fixture did not restore its alias option preimage.' );

	return $measurement;
}

// phpcs:enable WordPress.WP.GlobalVariablesOverride.Prohibited
