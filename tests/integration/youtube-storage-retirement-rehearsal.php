<?php
/**
 * Fixed disposable native rehearsal for optional YouTube alias storage.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Opt-in native fixture; fixed DDL and exact bounded synthetic row deltas only.

/**
 * Install transport guards before the editorial bootstrap can install WordPress.
 *
 * @return void
 */
function editorial_rehearsal_youtube_storage_preflight(): void {
	$GLOBALS['editorial_youtube_storage_http_attempts'] = 0;
	add_filter( 'pre_http_request', 'editorial_youtube_storage_refuse_http', PHP_INT_MAX );
	add_filter( 'pre_option_permalink_structure', 'editorial_rehearsal_youtube_storage_install_permalinks', PHP_INT_MAX );
	require_once '/fixtures/free-library/includes/core/class-free-library-transaction-state.php';
	editorial_youtube_storage_guard();
}

/**
 * Avoid core install's permalink HTTP probes.
 *
 * @return string Fixed synthetic permalink structure.
 */
function editorial_rehearsal_youtube_storage_install_permalinks(): string {
	return '/%postname%/';
}

/**
 * Deny and count every attempted WordPress HTTP request.
 *
 * @return WP_Error Finite local refusal.
 */
function editorial_youtube_storage_refuse_http(): WP_Error {
	++$GLOBALS['editorial_youtube_storage_http_attempts'];
	return new WP_Error( 'fixture_http_forbidden', 'YouTube storage fixture refuses HTTP.' );
}

/**
 * Prove the exact native CLI connection and idle state before fixed DDL.
 *
 * @return void
 */
function editorial_youtube_storage_guard(): void {
	global $wpdb;
	editorial_rehearsal_assert(
		'cli' === PHP_SAPI && PHP_VERSION_ID >= 80200
		&& defined( 'DB_NAME' ) && defined( 'DB_HOST' )
		&& 1 === preg_match( '/\Afl_editorial_[a-f0-9]{8}\z/D', (string) DB_NAME )
		&& in_array( DB_HOST, array( 'db', 'db:3306' ), true )
		&& $wpdb instanceof wpdb && is_object( $wpdb->dbh )
		&& DB_NAME === $wpdb->dbname && DB_HOST === $wpdb->dbhost,
		'youtube_storage:disposable_connection_required'
	);
	$row = $wpdb->get_row( 'SELECT DATABASE() AS selected_database', ARRAY_A );
	editorial_rehearsal_assert( '' === $wpdb->last_error && array( 'selected_database' => DB_NAME ) === $row, 'youtube_storage:selected_database_required' );
	editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'youtube_storage:idle_required' );
}

/**
 * Independently prove the exact optional column envelope.
 *
 * @param wpdb $database Native observer.
 * @param bool $present Required state.
 * @return void
 */
function editorial_youtube_storage_schema( wpdb $database, bool $present ): void {
	$count = $database->query( $database->prepare( "SHOW COLUMNS FROM %i WHERE Field = 'youtube_id'", editorial_rehearsal_table( 'items' ) ) );
	$rows  = $database->last_result;
	editorial_rehearsal_assert( '' === $database->last_error && is_int( $count ) && ( $present ? 1 : 0 ) === $count && is_array( $rows ) && count( $rows ) === $count, 'youtube_storage:schema_envelope' );
	if ( $present ) {
		editorial_rehearsal_assert( $rows[0] instanceof stdClass && stdClass::class === get_class( $rows[0] ) && 'youtube_id' === $rows[0]->Field && 'varchar(255)' === strtolower( $rows[0]->Type ) && 'YES' === $rows[0]->Null && null === $rows[0]->Default, 'youtube_storage:historical_definition' );
	}
}

/**
 * Install the sole fixed historical witness for explicitly selected old scopes.
 *
 * This prebootstrap helper needs no user account. It proves native identity and
 * idle ownership, and never changes an already present historical column.
 *
 * @return void
 */
function editorial_rehearsal_youtube_storage_install_historical_column(): void {
	global $wpdb;
	editorial_youtube_storage_guard();
	$items = editorial_rehearsal_table( 'items' );
	$count = $wpdb->query( $wpdb->prepare( "SHOW COLUMNS FROM %i WHERE Field = 'youtube_id'", $items ) );
	$rows  = $wpdb->last_result;
	editorial_rehearsal_assert( '' === $wpdb->last_error && is_int( $count ) && in_array( $count, array( 0, 1 ), true ) && is_array( $rows ) && count( $rows ) === $count, 'youtube_storage:historical_schema_envelope' );
	if ( 1 === $count ) {
		editorial_youtube_storage_schema( $wpdb, true );
		return;
	}
	editorial_youtube_storage_guard();
	editorial_rehearsal_assert( true === $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD COLUMN youtube_id VARCHAR(255) DEFAULT NULL', $items ) ) && '' === $wpdb->last_error, 'youtube_storage:historical_fixed_add_failed' );
	editorial_youtube_storage_schema( $wpdb, true );
}

/**
 * Read one independently observed exact row, refusing missing/duplicate IDs.
 *
 * @param wpdb   $database Native observer.
 * @param string $table Fixed Library table.
 * @param int    $id Exact synthetic ID.
 * @return array<string,mixed> Complete native row.
 */
function editorial_youtube_storage_row( wpdb $database, string $table, int $id ): array {
	$rows = $database->get_results( $database->prepare( 'SELECT * FROM %i WHERE id=%d LIMIT 2', $table, $id ), ARRAY_A );
	editorial_rehearsal_assert( '' === $database->last_error && is_array( $rows ) && 1 === count( $rows ) && (string) $id === $rows[0]['id'], 'youtube_storage:row_envelope' );
	return $rows[0];
}

/**
 * Require exact preservation outside a named operation's current fields.
 *
 * @param array $before Complete native preimage.
 * @param array $after Complete native postimage.
 * @param array $fields Fixed mutable fields for the selected operation.
 * @return void
 */
function editorial_youtube_storage_preserved( array $before, array $after, array $fields ): void {
	editorial_rehearsal_assert( array_keys( $before ) === array_keys( $after ), 'youtube_storage:row_shape_changed' );
	foreach ( $before as $field => $value ) {
		if ( ! in_array( $field, $fields, true ) ) {
			editorial_rehearsal_assert( $value === $after[ $field ], 'youtube_storage:unrelated_field_changed_' . $field );
		}
	}
}

/**
 * Compare a complete bounded census after removing precisely the retired field.
 *
 * @param array $census Native capped census.
 * @return array Retained state only; never emitted.
 */
function editorial_youtube_storage_without_alias( array $census ): array {
	$table = editorial_rehearsal_table( 'items' );
	foreach ( $census[ $table ] as &$row ) {
		unset( $row['youtube_id'] );
	}
	unset( $row );
	$census[ $table ] = editorial_rehearsal_import_type_rows( $census[ $table ] );
	return $census;
}

/**
 * Admit only named row deltas and the ordinary writer's numeric cache token.
 *
 * @param array $before Complete census before the selected operation.
 * @param array $after Complete census after the selected operation.
 * @param array $remove Exact old rows.
 * @param array $add Exact validated new rows.
 * @param bool  $cache Whether this operation owns the public cache token.
 * @return void
 */
function editorial_youtube_storage_delta( array $before, array $after, array $remove, array $add, bool $cache = false ): void {
	global $wpdb;
	if ( $cache ) {
		$selected = static fn( array $row ): bool => 'free_library_public_cache_version' === $row['option_name'];
		$old      = array_values( array_filter( $before[ $wpdb->options ], $selected ) );
		$new      = array_values( array_filter( $after[ $wpdb->options ], $selected ) );
		editorial_rehearsal_assert( 1 === count( $old ) && 1 === count( $new ) && 1 === preg_match( '/\A[0-9]+(?:\.[0-9]+)?\z/D', $new[0]['option_value'] ), 'youtube_storage:cache_token_delta' );
		editorial_youtube_storage_preserved( $old[0], $new[0], array( 'option_value' ) );
		$remove[ $wpdb->options ] = $old;
		$add[ $wpdb->options ]    = $new;
	}
	editorial_rehearsal_assert( editorial_rehearsal_import_type_delta( $before, $remove, $add ) === $after, 'youtube_storage:unexplained_transaction_write' );
}

/**
 * Observe real native reads and then corrupt only the selected result envelope.
 *
 * No product dependency is replaced. Every injected read first reaches MySQL.
 *
 * @return wpdb Lazy native observer; safe to include before WordPress loads.
 */
function editorial_youtube_storage_database(): wpdb {
	return new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
		/**
		 * Exact fixed item relation.
		 *
		 * @var string
		 */
		public string $items_table = '';
		/**
		 * One finite fault selector.
		 *
		 * @var string
		 */
		public string $fault = '';
		/**
		 * Selected read family.
		 *
		 * @var string
		 */
		public string $boundary = 'schema';
		/**
		 * Actual injections.
		 *
		 * @var int
		 */
		public int $injections = 0;
		/**
		 * Invocation-local native statements; never emitted.
		 *
		 * @var list<string>
		 */
		public array $statements = array();

		/**
		 * Execute real SQL before injecting bounded false/error/throw/malformed facts.
		 *
		 * @param string $query Prepared native statement.
		 * @return int|bool Native wpdb protocol or selected corruption.
		 * @throws RuntimeException For the selected post-read synthetic exception.
		 */
		public function query( $query ) {
			$sql                = ltrim( (string) $query );
			$this->statements[] = $sql;
			$result             = parent::query( $query );
			$plain              = str_replace( '`', '', $sql );
			$schema             = str_starts_with( $plain, 'SHOW COLUMNS FROM ' . $this->items_table ) && str_contains( $plain, "Field = 'youtube_id'" );
			$audit              = str_contains( $plain, 'information_schema.COLUMNS' ) && str_contains( $plain, "'youtube_id'" );
			$id                 = str_starts_with( $plain, 'SELECT id FROM ' . $this->items_table . ' WHERE id =' ) && str_contains( $plain, 'LIMIT 2' );
			$selected           = ( 'schema' === $this->boundary && $schema ) || ( 'audit' === $this->boundary && $audit ) || ( 'id' === $this->boundary && $id );
			if ( '' === $this->fault || ! $selected ) {
				return $result;
			}
			++$this->injections;
			switch ( $this->fault ) {
				case 'false':
					return false;
				case 'error':
					$this->last_error = 'Synthetic native read diagnostic.';
					return $result;
				case 'throw':
					throw new RuntimeException( 'Synthetic native read exception.' );
				case 'count':
					return '0';
				case 'rows':
					$this->last_result = array( (object) array( 'Field' => 'YOUTUBE_ID' ) );
					return 1;
				default:
					return $result;
			}
		}
	};
}

/**
 * Assert no item/version DML, DDL or helper-owned transaction controls occurred.
 *
 * @param array $statements Captured native SQL.
 * @param bool  $controls Whether to forbid transaction control too.
 * @return void
 */
function editorial_youtube_storage_no_writes( array $statements, bool $controls = false ): void {
	foreach ( $statements as $sql ) {
		editorial_rehearsal_assert( 1 !== preg_match( '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE|ALTER|CREATE|DROP|TRUNCATE|RENAME)\b/i', $sql ), 'youtube_storage:unexpected_write' );
		if ( $controls ) {
			editorial_rehearsal_assert( 1 !== preg_match( '/^\s*(?:START\s+TRANSACTION|BEGIN|COMMIT|ROLLBACK)\b/i', $sql ), 'youtube_storage:borrowed_control_changed' );
		}
	}
}

/**
 * Run one caller-owned native transaction and prove exact rollback by observer.
 *
 * @param wpdb    $database Actual exercised session.
 * @param wpdb    $observer Independent session.
 * @param Closure $operation Bounded operation assertions.
 * @return void
 * @throws Throwable First operation or cleanup failure.
 */
function editorial_youtube_storage_borrowed( wpdb $database, wpdb $observer, Closure $operation ): void {
	$before = editorial_rehearsal_canonical_delivery_census( $observer );
	editorial_rehearsal_assert( 0 === $database->query( 'START TRANSACTION' ) && true === Free_Library_Transaction_State::is_active( $database ), 'youtube_storage:caller_start_failed' );
	$failure = null;
	try {
		$database->statements = array();
		$operation();
		editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $database ), 'youtube_storage:caller_transaction_lost' );
		foreach ( $database->statements as $sql ) {
			editorial_rehearsal_assert( 1 !== preg_match( '/^\s*(?:START\s+TRANSACTION|BEGIN|COMMIT|ROLLBACK|ALTER|CREATE|DROP|TRUNCATE|RENAME)\b/i', $sql ), 'youtube_storage:caller_controls_changed' );
		}
	} catch ( Throwable $error ) {
		$failure = $error;
	} finally {
		$database->fault = '';
		try {
			editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $database ) && 0 === $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $database ), 'youtube_storage:caller_rollback_failed' );
			editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $before, 'youtube_storage:rollback_census_changed' );
		} catch ( Throwable $cleanup_error ) {
			$failure = $failure ?? $cleanup_error;
		}
		wp_cache_delete( 'free_library_public_cache_version', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
	}
	if ( null !== $failure ) {
		throw $failure;
	}
}

/**
 * Exercise real ordinary saves and private owned storage under caller rollback.
 *
 * @param wpdb  $database Actual exercised session.
 * @param wpdb  $observer Independent session.
 * @param int   $ordinary Ordinary canonical-ready item.
 * @param int   $owned Complete explicit owned child.
 * @param array $users Current real fixture principals.
 * @return void
 */
function editorial_youtube_storage_absent_writers( wpdb $database, wpdb $observer, int $ordinary, int $owned, array $users ): void {
	$items    = editorial_rehearsal_table( 'items' );
	$versions = editorial_rehearsal_table( 'item_versions' );
	$writer   = new Free_Library_Item_Write_Service();
	$before   = editorial_youtube_storage_row( $observer, $items, $ordinary );
	editorial_youtube_storage_borrowed(
		$database,
		$observer,
		static function () use ( $database, $writer, $ordinary, $items, $versions, $before, $users ): void {
			$census_before = editorial_rehearsal_canonical_delivery_census( $database );
			$saved         = $writer->update_item(
				$ordinary,
				array(
					'expected_revision' => (int) $before['content_revision'],
					'title'             => 'Synthetic storage updated',
					'sharing_token'     => null,
				)
			);
			editorial_rehearsal_assert( $ordinary === $saved, 'youtube_storage:ordinary_update_failed' );
			$after = editorial_youtube_storage_row( $database, $items, $ordinary );
			editorial_youtube_storage_preserved( $before, $after, array( 'title', 'content_revision', 'date_modified' ) );
			editorial_rehearsal_assert( 'Synthetic storage updated' === $after['title'] && (int) $before['content_revision'] + 1 === (int) $after['content_revision'], 'youtube_storage:ordinary_revision' );
			$read_before = editorial_rehearsal_canonical_delivery_census( $database );
			$dto         = ( new Free_Library_Item_Read_Service() )->get_item( $ordinary );
			editorial_rehearsal_assert( is_array( $dto ) && 'SynthVidA01' === $dto['youtube_id'] && $before['youtube_privacy'] === $dto['youtube_privacy'], 'youtube_storage:canonical_dto' );
			editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $database ) === $read_before, 'youtube_storage:dto_mutated_state' );
			$created = $writer->create_item(
				array(
					'title'         => 'synthetic-youtube-storage-create',
					'status'        => 'draft',
					'visibility'    => 'private',
					'sharing_token' => null,
				)
			);
			editorial_rehearsal_assert( is_int( $created ) && $created > 0, 'youtube_storage:ordinary_create_failed' );
			$new = editorial_youtube_storage_row( $database, $items, $created );
			editorial_rehearsal_assert( ! array_key_exists( 'youtube_id', $new ) && $users['admin'] === (int) $new['author_id'] && 1 === (int) $new['content_revision'], 'youtube_storage:ordinary_create_state' );
			editorial_rehearsal_assert( '0' === $database->get_var( $database->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id=%d', $versions, $created ) ) && '' === $database->last_error, 'youtube_storage:create_added_media' );
			editorial_youtube_storage_delta( $census_before, editorial_rehearsal_canonical_delivery_census( $database ), array( $items => array( $before ) ), array( $items => array( $after, $new ) ), true );
			foreach ( $database->statements as $sql ) {
				if ( 1 === preg_match( '/^\s*(?:INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql ) ) {
					editorial_rehearsal_assert( ! str_contains( $sql, 'youtube_id' ), 'youtube_storage:absent_alias_dml' );
				}
			}
		}
	);

	$service = new Free_Library_LMS_Projection_Service();
	$upsert  = new ReflectionMethod( $service, 'upsert_owned_item' );
	$archive = new ReflectionMethod( $service, 'archive_removed_owned_items' );
	$before  = editorial_youtube_storage_row( $observer, $items, $owned );
	editorial_youtube_storage_borrowed(
		$database,
		$observer,
		static function () use ( $database, $service, $upsert, $archive, $owned, $ordinary, $items, $versions, $before, $users ): void {
			$census_before = editorial_rehearsal_canonical_delivery_census( $database );
			$media_before  = $database->get_results( $database->prepare( 'SELECT * FROM %i WHERE item_id=%d ORDER BY id', $versions, $owned ), ARRAY_A );
			editorial_rehearsal_assert( '' === $database->last_error, 'youtube_storage:owned_media_preimage' );
			$course = array(
				'source_language' => 'en',
				'access_mode'     => 'public',
				'instructor_id'   => $users['admin'],
				'slug'            => 'synthetic-storage-course',
			);
			$source = array(
				'title'           => 'Synthetic owned update',
				'source_language' => 'en',
			);
			$result = $upsert->invoke( $service, $owned, 0, 3, 'course', 700001, 700002, 2, $source, $course, 'syllabus' );
			editorial_rehearsal_assert( $owned === $result, 'youtube_storage:owned_update_failed' . ( is_wp_error( $result ) ? '_' . $result->get_error_code() : '' ) );
			$after = editorial_youtube_storage_row( $database, $items, $owned );
			editorial_youtube_storage_preserved( $before, $after, array( 'parent_id', 'language_code', 'title', 'description', 'status', 'is_unlisted', 'access_level', 'visibility', 'post_to_activity', 'menu_order', 'lms_mode', 'extra_data', 'date_modified', 'content_revision' ) );
			editorial_rehearsal_assert( 'Synthetic owned update' === $after['title'] && 2 === (int) $after['content_revision'] && 'en' === $after['language_code'], 'youtube_storage:owned_update_state' );
			$created = $upsert->invoke( $service, 0, 0, 4, 'course', 700001, 700003, 2, array( 'title' => 'Synthetic owned create' ), $course, 'syllabus' );
			editorial_rehearsal_assert( is_int( $created ) && $created > 0, 'youtube_storage:owned_create_failed' );
			$new = editorial_youtube_storage_row( $database, $items, $created );
			editorial_rehearsal_assert( ! array_key_exists( 'youtube_id', $new ) && 1 === (int) $new['content_revision'] && $users['admin'] === (int) $new['author_id'], 'youtube_storage:owned_create_state' );
			$after['_lms_marker'] = json_decode( $after['extra_data'], true );
			$result               = $archive->invoke( $service, 700001, 3, array( 'rows' => array( $owned => $after ) ), array(), $ordinary );
			editorial_rehearsal_assert( true === $result, 'youtube_storage:owned_archive_failed' );
			unset( $after['_lms_marker'] );
			$archived = editorial_youtube_storage_row( $database, $items, $owned );
			editorial_youtube_storage_preserved( $after, $archived, array( 'parent_id', 'status', 'is_unlisted', 'menu_order', 'extra_data', 'date_modified' ) );
			$marker = json_decode( $archived['extra_data'], true );
			editorial_rehearsal_assert( 'draft' === $archived['status'] && '0' === $archived['parent_id'] && '0' === $archived['menu_order'] && '1' === $archived['is_unlisted'] && 3 === $marker['lms_projection_detached_revision'], 'youtube_storage:archive_state' );
			editorial_rehearsal_assert( $media_before === $database->get_results( $database->prepare( 'SELECT * FROM %i WHERE item_id=%d ORDER BY id', $versions, $owned ), ARRAY_A ) && '' === $database->last_error, 'youtube_storage:owned_media_changed' );
			$relationships = editorial_rehearsal_table( 'term_relationships' );
			$term_rows     = $database->get_results( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy=%s AND slug=%s LIMIT 2', editorial_rehearsal_table( 'terms' ), 'type', 'course' ), ARRAY_A );
			editorial_rehearsal_assert( '' === $database->last_error && 1 === count( $term_rows ), 'youtube_storage:owned_type_identity' );
			$remove_terms = array_values( array_filter( $census_before[ $relationships ], static fn( array $row ): bool => (string) $owned === $row['item_id'] ) );
			$add_terms    = array();
			foreach ( array( $owned, $created ) as $id ) {
				$relations = $database->get_results( $database->prepare( 'SELECT * FROM %i WHERE item_id=%d LIMIT 2', $relationships, $id ), ARRAY_A );
				editorial_rehearsal_assert( '' === $database->last_error && 1 === count( $relations ) && (string) $id === $relations[0]['item_id'] && $term_rows[0]['term_id'] === $relations[0]['term_id'], 'youtube_storage:owned_type_relation' );
				$add_terms[] = $relations[0];
			}
			editorial_youtube_storage_delta(
				$census_before,
				editorial_rehearsal_canonical_delivery_census( $database ),
				array(
					$items         => array( $before ),
					$relationships => $remove_terms,
				),
				array(
					$items         => array( $archived, $new ),
					$relationships => $add_terms,
				)
			);
		}
	);
}

/**
 * Exercise the eight selected native storage acceptance families.
 *
 * @param array $users Real disposable WordPress principals.
 * @return array Finite synthetic-only JSON measurements.
 * @throws Throwable First failure, including guarded cleanup failure.
 */
function editorial_rehearsal_youtube_storage( array $users ): array {
	global $wpdb;
	require_once __DIR__ . '/editorial-native-state.php';
	require_once '/fixtures/free-library/includes/services/class-free-library-youtube-conversion-apply.php';
	require_once '/fixtures/free-library/includes/services/class-free-library-reconciliation.php';
	require_once '/fixtures/free-library/includes/services/class-free-library-lms-projection-service.php';
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$installing    = wp_installing();
	$suppressed    = $original->suppress_errors( true );
	$observer      = null;
	$database      = null;
	$baseline      = null;
	$accepted      = null;
	$owned_rows    = array();
	$owned_options = array();
	$failure       = null;
	$cases         = 0;
	try {
		editorial_youtube_storage_guard();
		wp_set_current_user( $users['admin'] );
		editorial_rehearsal_assert( current_user_can( 'manage_options' ), 'youtube_storage:administrator_required' );
		wp_installing( false );
		editorial_rehearsal_assert( false === wp_installing(), 'youtube_storage:installing_state' );
		editorial_rehearsal_assert( 0 === ( $GLOBALS['editorial_youtube_storage_http_attempts'] ?? null ), 'youtube_storage:bootstrap_http_attempted' );
		// Warm only known core lifecycle settings before the acceptance census.
		wp_widgets_init();
		foreach ( $GLOBALS['wp_widget_factory']->widgets as $widget ) {
			$widget->get_settings();
		}
		free_library_get_public_cache_version();
		// Direct fixture bootstrap preserves existing seeds; initialize the current
		// fresh-install type definitions before the owned projection census.
		editorial_rehearsal_assert( true === Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING ), 'youtube_storage:current_types_unavailable' );
		$observer = editorial_rehearsal_prepare_child_db();
		$observer->suppress_errors( true );
		$database              = editorial_youtube_storage_database();
		$database->items_table = editorial_rehearsal_table( 'items' );
		$database->set_prefix( $original->prefix );
		$database->suppress_errors( true );
		$baseline = editorial_rehearsal_canonical_delivery_census( $observer );
		$accepted = $baseline;
		editorial_youtube_storage_schema( $observer, false );
		$items                    = editorial_rehearsal_table( 'items' );
		$versions                 = editorial_rehearsal_table( 'item_versions' );
		$authors                  = editorial_rehearsal_table( 'authors' );
		$links                    = editorial_rehearsal_table( 'item_author_relationships' );
		$terms                    = editorial_rehearsal_table( 'term_relationships' );
		$author                   = editorial_rehearsal_author( 'Synthetic storage author', 'youtube-storage-author-' . bin2hex( random_bytes( 4 ) ) );
		$owned_rows[ $authors ][] = editorial_youtube_storage_row( $observer, $authors, $author );
		$ids                      = array();
		$version_ids              = array();
		foreach ( array( 'ordinary', 'owned', 'placeholder' ) as $index => $kind ) {
			$id    = editorial_rehearsal_item( 'youtube-storage-' . $kind . '-' . bin2hex( random_bytes( 4 ) ), $users['admin'] );
			$ids[] = $id;
			$extra = array(
				'opaque'       => array(
					'zero' => 0,
					'null' => null,
					'text' => 'synthetic',
				),
				'bibliography' => array( 'languages' => array( 'en', 'de' ) ),
			);
			if ( 'owned' === $kind ) {
				$extra += array(
					'lms_sync_mode'   => 'owned',
					'lms_course_id'   => 700001,
					'lms_entity_type' => 'syllabus',
					'lms_entity_id'   => 700002,
					'lms_source_id'   => 700002,
					'lms_revision_id' => 1,
				);
			}
			editorial_rehearsal_assert(
				1 === $original->update(
					$items,
					array(
						'sharing_token'     => null,
						'submission_reason' => '',
						'extra_data'        => wp_json_encode( $extra ),
						'lms_mode'          => 'owned' === $kind ? 1 : 0,
						'youtube_privacy'   => 'unlisted',
					),
					array( 'id' => $id )
				),
				'youtube_storage:seed_metadata'
			);
			$owned_rows[ $items ][] = editorial_youtube_storage_row( $observer, $items, $id );
			$relation               = array(
				'item_id'      => $id,
				'author_id'    => $author,
				'author_role'  => 'author',
				'display_name' => null,
				'sort_order'   => $index,
			);
			editorial_rehearsal_assert( 1 === $original->insert( $links, $relation ), 'youtube_storage:seed_author_link' );
			$link_rows = $observer->get_results( $observer->prepare( 'SELECT * FROM %i WHERE item_id=%d LIMIT 2', $links, $id ), ARRAY_A );
			editorial_rehearsal_assert( '' === $observer->last_error && 1 === count( $link_rows ), 'youtube_storage:seed_link_readback' );
			$owned_rows[ $links ][] = $link_rows[0];
			if ( 'placeholder' !== $kind ) {
				$data = array(
					'item_id'             => $id,
					'author_id'           => $users['admin'],
					'file_type'           => 'video',
					'source_type'         => 'youtube',
					'source_value'        => 0 === $index ? 'SynthVidA01' : 'SynthVidB02',
					'language_code'       => null,
					'version_role'        => 'main',
					'timeline_group'      => 'original',
					'readiness_status'    => 'ready',
					'is_primary'          => 1,
					'provider_managed'    => 0,
					'playback_compatible' => 1,
					'source_version_id'   => null,
					'source_hash'         => hash( 'sha256', 'youtube:' . ( 0 === $index ? 'SynthVidA01' : 'SynthVidB02' ) ),
					'source_metadata'     => '{"synthetic":{"keep":null,"zero":0}}',
					'date_created'        => '2026-10-15 12:00:00',
				);
				editorial_rehearsal_assert( 1 === $original->insert( $versions, $data ), 'youtube_storage:seed_version' );
				$version_ids[]             = (int) $original->insert_id;
				$owned_rows[ $versions ][] = editorial_youtube_storage_row( $observer, $versions, (int) $original->insert_id );
			}
		}
		$accepted = editorial_rehearsal_import_type_delta( $baseline, array(), $owned_rows );
		editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:seed_census_delta' );
		$GLOBALS['wpdb']      = $database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Owned disposable native test connection; restored below.
		$helper               = new Free_Library_YouTube_Alias_Retirement();
		$database->statements = array();
		editorial_rehearsal_assert( null === $helper->inspect( $ids[0] ) && true === $helper->verify_retired( $ids[0] ) && true === $helper->verify_column_absent( $ids[0] ), 'youtube_storage:absent_existing_item' );
		$missing = max( $ids ) + 100000;
		editorial_rehearsal_assert( is_wp_error( $helper->inspect( $missing ) ) && is_wp_error( $helper->verify_retired( $missing ) ) && is_wp_error( $helper->verify_column_absent( $missing ) ), 'youtube_storage:absent_missing_item_admitted' );
		editorial_youtube_storage_no_writes( $database->statements, true );
		editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:helper_read_changed_census' );
		++$cases;
		editorial_youtube_storage_absent_writers( $database, $observer, $ids[0], $ids[1], $users );
		$cases += 2;

		$writer  = new Free_Library_Item_Write_Service();
		$service = new Free_Library_LMS_Projection_Service();
		$upsert  = new ReflectionMethod( $service, 'upsert_owned_item' );
		foreach ( array( 'false', 'error', 'throw', 'count', 'rows' ) as $fault ) {
			$database->fault      = $fault;
			$database->boundary   = 'schema';
			$database->injections = 0;
			$database->statements = array();
			editorial_rehearsal_assert( is_wp_error( $helper->inspect( $ids[0] ) ), 'youtube_storage:schema_fault_admitted' );
			$failed = $writer->update_item(
				$ids[0],
				array(
					'title'             => 'Synthetic refused',
					'expected_revision' => 1,
				)
			);
			editorial_rehearsal_assert( is_wp_error( $failed ) && $database->injections >= 2, 'youtube_storage:ordinary_schema_fault_admitted' );
			editorial_youtube_storage_no_writes( $database->statements );
			editorial_youtube_storage_borrowed(
				$database,
				$observer,
				static function () use ( $database, $fault, $service, $upsert, $ids, $users ): void {
					$database->fault = $fault;
					$result          = $upsert->invoke( $service, $ids[1], 0, 1, 'course', 700001, 700002, 2, array( 'title' => 'Synthetic refused' ), array( 'instructor_id' => $users['admin'] ), 'syllabus' );
					editorial_rehearsal_assert( is_wp_error( $result ), 'youtube_storage:owned_schema_fault_admitted' );
					editorial_youtube_storage_no_writes( $database->statements, true );
				}
			);
		}
		$database->fault      = 'false';
		$database->boundary   = 'id';
		$database->injections = 0;
		$database->statements = array();
		editorial_rehearsal_assert( is_wp_error( $helper->verify_column_absent( $ids[0] ) ) && 1 === $database->injections, 'youtube_storage:id_fault_admitted' );
		editorial_youtube_storage_no_writes( $database->statements, true );
		$database->fault = '';
		++$cases;

		// Only this exact historical definition is admitted; no generic migrator.
		editorial_youtube_storage_guard();
		editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:pre_add_census' );
		editorial_rehearsal_assert( true === $database->query( $database->prepare( 'ALTER TABLE %i ADD COLUMN youtube_id VARCHAR(255) DEFAULT NULL', $items ) ) && '' === $database->last_error, 'youtube_storage:fixed_add_failed' );
		editorial_youtube_storage_schema( $observer, true );
		$with_column = editorial_rehearsal_canonical_delivery_census( $observer );
		editorial_rehearsal_assert( editorial_youtube_storage_without_alias( $with_column ) === $accepted, 'youtube_storage:add_changed_retained_data' );
		$accepted = $with_column;
		foreach ( array( 'SynthVidA01', null, ' undefined ' ) as $index => $literal ) {
			$before = editorial_youtube_storage_row( $observer, $items, $ids[ $index ] );
			editorial_rehearsal_assert( false !== $database->update( $items, array( 'youtube_id' => $literal ), array( 'id' => $ids[ $index ] ) ), 'youtube_storage:legacy_seed_failed' );
			$after               = $before;
			$after['youtube_id'] = $literal;
			$accepted            = editorial_rehearsal_import_type_delta( $accepted, array( $items => array( $before ) ), array( $items => array( $after ) ) );
		}
		editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:legacy_seed_delta' );
		editorial_rehearsal_assert( 'SynthVidA01' === $helper->inspect( $ids[0] ) && null === $helper->inspect( $ids[1] ) && ' undefined ' === $helper->inspect( $ids[2] ), 'youtube_storage:historical_admission' );
		$version_before = editorial_youtube_storage_row( $observer, $versions, $version_ids[0] );
		editorial_rehearsal_assert( 1 === $database->update( $versions, array( 'source_type' => 'YouTube' ), array( 'id' => $version_ids[0] ) ), 'youtube_storage:noncanonical_seed' );
		editorial_rehearsal_assert( is_wp_error( $helper->inspect( $ids[0] ) ), 'youtube_storage:noncanonical_alias_admitted' );
		editorial_rehearsal_assert( 1 === $database->update( $versions, $version_before, array( 'id' => $version_ids[0] ) ), 'youtube_storage:noncanonical_restore' );
		editorial_rehearsal_assert( true === Free_Library_Migration::run_result( Free_Library_Migration::SEED_MODE_PRESERVE_EXISTING ), 'youtube_storage:additive_migration_failed' );
		editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:migration_changed_historical_values' );
		++$cases;

		$manifest = Free_Library_YouTube_Conversion_Plan::create( array( $ids[0] ), $users['admin'], 2 );
		editorial_rehearsal_assert( is_array( $manifest ) && 2 === $manifest['schema_version'] && 'ready' === $manifest['items'][0]['state'] && 'retire' === $manifest['items'][0]['action'], 'youtube_storage:real_manifest_failed' );
		$pre_apply = editorial_youtube_storage_row( $observer, $items, $ids[0] );
		$applied   = Free_Library_YouTube_Conversion_Apply::apply( $manifest, $users['admin'] );
		editorial_rehearsal_assert( is_array( $applied ) && false === $applied['replay'], 'youtube_storage:real_apply_failed' );
		$post_apply = editorial_youtube_storage_row( $observer, $items, $ids[0] );
		editorial_youtube_storage_preserved( $pre_apply, $post_apply, array( 'youtube_id', 'content_revision', 'date_modified' ) );
		editorial_rehearsal_assert( null === $post_apply['youtube_id'] && (int) $pre_apply['content_revision'] + 1 === (int) $post_apply['content_revision'], 'youtube_storage:apply_postimage' );
		$receipt_name = 'free_library_youtube_conversion_receipt_v1_' . $applied['manifest_digest'];
		$receipt_rows = $observer->get_results( $observer->prepare( 'SELECT * FROM %i WHERE option_name=%s LIMIT 2', $observer->options, $receipt_name ), ARRAY_A );
		editorial_rehearsal_assert( '' === $observer->last_error && 1 === count( $receipt_rows ) && 'no' === $receipt_rows[0]['autoload'] && is_array( json_decode( $receipt_rows[0]['option_value'], true ) ), 'youtube_storage:receipt_readback' );
		$receipt_bytes   = $receipt_rows[0]['option_value'];
		$owned_options[] = $receipt_name;
		$accepted        = editorial_rehearsal_import_type_delta(
			$accepted,
			array( $items => array( $pre_apply ) ),
			array(
				$items             => array( $post_apply ),
				$observer->options => $receipt_rows,
			)
		);
		editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:apply_census_delta' );
		$archived_aliases = array();
		foreach ( $ids as $id ) {
			$before                  = editorial_youtube_storage_row( $observer, $items, $id );
			$archived_aliases[ $id ] = $before['youtube_id'];
			editorial_rehearsal_assert( false !== $database->update( $items, array( 'youtube_id' => null ), array( 'id' => $id ) ), 'youtube_storage:null_normalization_failed' );
			$after               = $before;
			$after['youtube_id'] = null;
			$accepted            = editorial_rehearsal_import_type_delta( $accepted, array( $items => array( $before ) ), array( $items => array( $after ) ) );
		}
		editorial_rehearsal_assert( 3 === count( $archived_aliases ) && editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:normalization_delta' );
		foreach ( $accepted[ $items ] as $row ) {
			editorial_rehearsal_assert( null === $row['youtube_id'], 'youtube_storage:drop_requires_whole_null_census' );
		}
		editorial_youtube_storage_guard();
		editorial_rehearsal_assert( true === $database->query( $database->prepare( 'ALTER TABLE %i DROP COLUMN youtube_id', $items ) ) && '' === $database->last_error, 'youtube_storage:fixed_drop_failed' );
		editorial_youtube_storage_schema( $observer, false );
		$accepted = editorial_youtube_storage_without_alias( $accepted );
		editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:drop_changed_retained_census' );
		++$cases;

		$audit = Free_Library_Reconciliation::preflight( false );
		editorial_rehearsal_assert( 0 === $audit['counts']['legacy_youtube_without_version'] && 0 === $audit['counts']['youtube_legacy_conflicts'] && 0 === $audit['counts']['youtube_projection_mismatches'], 'youtube_storage:absent_audit_counts' );
		$verified = Free_Library_Reconciliation::verify( false );
		editorial_rehearsal_assert( true === $verified['verified'], 'youtube_storage:absent_verify_failed' );
		editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:verify_unexpected_promotion' );
		foreach ( array(
			'source_type'      => 'YouTube',
			'version_role'     => 'Main',
			'readiness_status' => 'Ready',
		) as $field => $value ) {
			editorial_rehearsal_assert( 1 === $database->update( $versions, array( $field => $value ), array( 'id' => $version_ids[0] ) ), 'youtube_storage:canonical_flag_seed' );
			$flag_census = editorial_rehearsal_canonical_delivery_census( $observer );
			$audit       = Free_Library_Reconciliation::preflight( false );
			$verified    = Free_Library_Reconciliation::verify( false );
			editorial_rehearsal_assert( 1 === $audit['counts']['youtube_projection_mismatches'] && false === $verified['verified'] && editorial_rehearsal_canonical_delivery_census( $observer ) === $flag_census, 'youtube_storage:canonical_flag_not_refused' );
			editorial_rehearsal_assert( 1 === $database->update( $versions, $version_before, array( 'id' => $version_ids[0] ) ), 'youtube_storage:canonical_flag_restore' );
		}
		foreach ( array( 'false', 'rows' ) as $fault ) {
			$database->fault      = $fault;
			$database->boundary   = 'audit';
			$database->injections = 0;
			$database->statements = array();
			$audit                = Free_Library_Reconciliation::preflight( false );
			$verified             = Free_Library_Reconciliation::verify( false );
			editorial_rehearsal_assert( $database->injections >= 2 && null === $audit['counts']['legacy_youtube_without_version'] && null === $audit['counts']['youtube_legacy_conflicts'] && false === $verified['verified'], 'youtube_storage:failed_probe_became_zero' );
			editorial_youtube_storage_no_writes( $database->statements );
		}
		$database->fault = '';
		editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:audit_restoration_delta' );
		// A real explicit apply must retain NULL language metadata after contraction.
		$cache_rows = array_values( array_filter( $accepted[ $observer->options ], static fn( array $row ): bool => 'free_library_public_cache_version' === $row['option_name'] ) );
		editorial_rehearsal_assert( 1 === count( $cache_rows ), 'youtube_storage:apply_cache_preimage' );
		$reconciled = Free_Library_Reconciliation::apply( false );
		editorial_rehearsal_assert( array() === $reconciled['errors'] && 0 === $reconciled['updated']['item_languages'], 'youtube_storage:absent_apply_failed' );
		$after_apply = editorial_rehearsal_canonical_delivery_census( $observer );
		editorial_youtube_storage_delta( $accepted, $after_apply, array(), array(), true );
		$after_cache = array_values( array_filter( $after_apply[ $observer->options ], static fn( array $row ): bool => 'free_library_public_cache_version' === $row['option_name'] ) );
		editorial_rehearsal_assert( 1 === count( $after_cache ) && 1 === $database->update( $database->options, array( 'option_value' => $cache_rows[0]['option_value'] ), $after_cache[0] ), 'youtube_storage:apply_cache_restore' );
		wp_cache_delete( 'free_library_public_cache_version', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_set( 'last_changed', $cache_rows[0]['option_value'], free_library_public_cache_group() );
		editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:apply_changed_retained_data' );
		editorial_youtube_storage_schema( $observer, false );
		++$cases;

		$database->statements = array();
		$planned              = Free_Library_YouTube_Conversion_Plan::create( array( $ids[0] ), $users['admin'] );
		editorial_rehearsal_assert( is_wp_error( $planned ) && 'youtube_conversion_plan_failed' === $planned->get_error_code() && 'snapshot' === $planned->get_error_data()['stage'], 'youtube_storage:absent_historical_plan_admitted' );
		foreach ( array( 'apply', 'restore' ) as $operation ) {
			$result = Free_Library_YouTube_Conversion_Apply::$operation( $manifest, $users['admin'] );
			editorial_rehearsal_assert(
				is_wp_error( $result ) && 'youtube_conversion_' . $operation . '_failed' === $result->get_error_code() && array(
					'stage'   => 'reproof',
					'outcome' => 'not_committed',
				) === $result->get_error_data() && false === Free_Library_Transaction_State::is_active( $database ),
				'youtube_storage:absent_historical_operation_admitted'
			);
		}
		editorial_youtube_storage_no_writes( $database->statements );
		editorial_rehearsal_assert( $receipt_bytes === $observer->get_var( $observer->prepare( 'SELECT option_value FROM %i WHERE option_name=%s', $observer->options, $receipt_name ) ) && '' === $observer->last_error, 'youtube_storage:receipt_bytes_changed' );
		editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:historical_refusal_changed_census' );
		editorial_rehearsal_assert( true === Free_Library_Migration::run_result( Free_Library_Migration::SEED_MODE_PRESERVE_EXISTING ), 'youtube_storage:absent_migration_failed' );
		editorial_youtube_storage_schema( $observer, false );
		editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:absent_migration_changed_census' );
		editorial_rehearsal_assert( null === $helper->inspect( $ids[0] ) && true === $helper->verify_retired( $ids[0] ), 'youtube_storage:post_drop_helper_failed' );
		editorial_youtube_storage_absent_writers( $database, $observer, $ids[0], $ids[1], $users );
		++$cases;
	} catch ( Throwable $error ) {
		$failure = $error;
	} finally {
		$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore original real WordPress connection.
		try {
			if ( $database instanceof wpdb ) {
				$database->fault = '';
				if ( true === Free_Library_Transaction_State::is_active( $database ) ) {
					editorial_rehearsal_assert( 0 === $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'youtube_storage:final_rollback_failed' );
				}
			}
			if ( is_array( $accepted ) && $observer instanceof wpdb ) {
				editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $accepted, 'youtube_storage:cleanup_requires_exact_accepted_state' );
				$remove = array();
				foreach ( $owned_rows as $table => $rows ) {
					foreach ( $rows as $seed ) {
						$matches = array_filter( $accepted[ $table ], static fn( array $row ): bool => isset( $seed['id'] ) ? $row['id'] === $seed['id'] : $row['item_id'] === $seed['item_id'] && $row['author_id'] === $seed['author_id'] );
						editorial_rehearsal_assert( 1 === count( $matches ), 'youtube_storage:cleanup_owned_identity' );
						$remove[ $table ][] = reset( $matches );
					}
				}
				foreach ( array( $links ?? '', $terms ?? '', $versions ?? '', $items ?? '', $authors ?? '' ) as $table ) {
					foreach ( $remove[ $table ] ?? array() as $row ) {
						editorial_rehearsal_assert( 1 === $original->delete( $table, $row ), 'youtube_storage:exact_row_cleanup_failed' );
					}
				}
				foreach ( $owned_options as $name ) {
					$matches = array_values( array_filter( $accepted[ $original->options ], static fn( array $row ): bool => $row['option_name'] === $name ) );
					editorial_rehearsal_assert( 1 === count( $matches ) && 1 === $original->delete( $original->options, $matches[0] ), 'youtube_storage:receipt_cleanup_failed' );
					$remove[ $original->options ][] = $matches[0];
					wp_cache_delete( $name, 'options' );
				}
				$expected = editorial_rehearsal_import_type_delta( $accepted, $remove, array() );
				editorial_rehearsal_assert( editorial_rehearsal_canonical_delivery_census( $observer ) === $expected, 'youtube_storage:cleanup_delta_failed' );
				editorial_rehearsal_assert( editorial_youtube_storage_without_alias( $baseline ) === editorial_youtube_storage_without_alias( $expected ), 'youtube_storage:retained_baseline_changed' );
			}
		} catch ( Throwable $cleanup_error ) {
			$failure = $failure ?? $cleanup_error;
		} finally {
			wp_set_current_user( $previous_user );
			wp_installing( $installing );
			$original->suppress_errors( $suppressed );
			remove_filter( 'pre_http_request', 'editorial_youtube_storage_refuse_http', PHP_INT_MAX );
			remove_filter( 'pre_option_permalink_structure', 'editorial_rehearsal_youtube_storage_install_permalinks', PHP_INT_MAX );
			if ( $database instanceof wpdb ) {
				$database->close();
			}
			if ( $observer instanceof wpdb ) {
				$observer->close();
			}
		}
	}
	if ( null !== $failure ) {
		throw $failure;
	}
	editorial_rehearsal_assert( 8 === $cases && 0 === $GLOBALS['editorial_youtube_storage_http_attempts'], 'youtube_storage:case_or_transport_count' );
	return array(
		'scope'                => 'youtube-storage',
		'cases'                => $cases,
		'schema_faults'        => 5,
		'id_faults'            => 1,
		'canonical_flag_cases' => 3,
		'audit_faults'         => 2,
		'historical_refusals'  => 3,
		'null_language_apply'  => 2,
		'http_attempts'        => 0,
		'cleanup_verified'     => true,
	);
}
