<?php
/**
 * Required REST read failures against the disposable WordPress database.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

/**
 * Inject one native SQL failure into one selected callback read.
 *
 * @param callable        $read         Callback that performs one real read.
 * @param string|callable $selected_sql Exact SQL or a bounded statement selector.
 * @param string          $fault_sql    Prepared SQL statement that must fail natively.
 * @param string          $label        Bounded case label for assertion messages.
 * @param int             $occurrence   Exact matched-query occurrence to replace.
 * @param string          $error_code   Existing finite error code for this caller.
 * @param int             $status       Existing HTTP error status for this caller.
 * @return void
 */
function filecmd_required_read_fault( callable $read, string|callable $selected_sql, string $fault_sql, string $label, int $occurrence = 1, string $error_code = 'db_error', int $status = 500 ): void {
	global $wpdb;

	$database      = $wpdb;
	$matches       = 0;
	$injections    = 0;
	$write_queries = 0;
	$matched_sql   = '';
	filecmd_assert( $occurrence > 0, 'Required read fault occurrence must be positive: ' . $label );
	$is_write_query = static function ( string $query ): bool {
		return 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $query );
	};
	$inject         = static function ( string $query ) use ( $selected_sql, $fault_sql, $occurrence, $is_write_query, &$matches, &$injections, &$write_queries, &$matched_sql ): string {
		if ( $is_write_query( $query ) ) {
			++$write_queries;
		}
		if ( is_string( $selected_sql ) ? $selected_sql === $query : $selected_sql( $query ) ) {
			$matched_sql = $query;
			++$matches;
			if ( $occurrence === $matches ) {
				++$injections;
				return $fault_sql;
			}
		}
		return $query;
	};

	$previous_suppression = $database->suppress_errors( true );
	try {
		add_filter( 'query', $inject );
		$response          = $read();
		$native_diagnostic = $database->last_error;
	} finally {
		remove_filter( 'query', $inject );
		$database->suppress_errors( $previous_suppression );
	}

	filecmd_assert(
		is_bool( $previous_suppression ) && $database->suppress_errors === $previous_suppression,
		'Native database error suppression was not restored: ' . $label
	);
	filecmd_assert(
		$GLOBALS['wpdb'] === $database && $wpdb === $database,
		'Required read changed the current database driver: ' . $label
	);
	filecmd_assert(
		$occurrence === $matches && 1 === $injections && is_string( $native_diagnostic ) && '' !== $native_diagnostic,
		'Selected required read did not reach its actual native SQL failure: ' . $label
	);
	filecmd_required_read_error( $response, $matched_sql, $fault_sql, $native_diagnostic, $label, $error_code, $status );
	filecmd_assert(
		0 === $write_queries && false === Free_Library_Transaction_State::is_active( $database ),
		'Required read fault attempted a write or left a transaction active: ' . $label
	);
}

/**
 * Qualify the editor item lookup against real rows in the disposable database.
 *
 * @param array<string,int> $users Existing synthetic WordPress principals.
 * @return array Bounded native lookup measurements, not installed-site evidence.
 */
function filecmd_item_lookup_read_cases( array $users ): array {
	global $wpdb;

	$database = $wpdb;
	filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $database ), 'Item lookup requires the idle disposable database.' );
	filecmd_assert( ! class_exists( 'IARF_LMS_Library_Gateway', false ), 'Item lookup native fixture expects the neutral gateway-absent harness.' );
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-searches-controller.php';
	$actor       = wp_get_current_user();
	$suppression = $database->suppress_errors;
	$owned       = array();
	$terms       = array();
	$observer    = null;
	$table       = filecmd_table( 'items' );
	$terms_table = filecmd_table( 'terms' );
	$relations   = filecmd_table( 'term_relationships' );
	$queries     = array();
	$controller  = new Free_Library_REST_Searches_Controller();
	$route       = '/' . Free_Library_REST_API::instance()->get_namespace() . '/searches/items';
	$snapshot    = static function () use ( $database, $table ): array {
		$rows = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );
		filecmd_assert( is_array( $rows ) && '' === $database->last_error, 'Native item lookup image failed.' );
		$cache = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
		filecmd_assert( '' === $database->last_error, 'Native item lookup cache image failed.' );
		return array(
			'rows'  => $rows,
			'cache' => $cache,
		);
	};
	$original    = $snapshot();
	try {
		wp_set_current_user( $users['admin'] );
		rest_get_server();
		$token       = bin2hex( random_bytes( 6 ) );
		$window_term = 'Lookup-window-' . $token;
		$window_ids  = array();
		foreach ( range( 1, 12 ) as $index ) {
			$id           = filecmd_item( 'lookup-window-' . $index . '-' . $token, $users['owner'], 'publish', 'private' );
			$owned[]      = $id;
			$window_ids[] = $id;
			filecmd_assert( 1 === $database->update( $table, array( 'title' => $window_term . ' ' . $index ), array( 'id' => $id ) ), 'Item lookup window title seed failed.' );
		}
		foreach ( array( 'draft', 'child' ) as $kind ) {
			$id      = filecmd_item( 'lookup-' . $kind . '-' . $token, $users['owner'], 'draft' === $kind ? 'pending' : 'publish' );
			$owned[] = $id;
			filecmd_assert(
				1 === $database->update(
					$table,
					array(
						'title'     => $window_term,
						'parent_id' => 'child' === $kind ? $window_ids[0] : 0,
					),
					array( 'id' => $id )
				),
				'Item lookup published-root exclusion seed failed.'
			);
		}
		$mixed_term = 'Lookup-mixed-' . $token;
		$mixed_ids  = array();
		foreach ( array( 'standalone', 'linked', 'owned', 'ambiguous' ) as $kind ) {
			$id                 = filecmd_item( 'lookup-' . $kind . '-' . $token, $users['owner'], 'publish', 'private' );
			$owned[]            = $id;
			$mixed_ids[ $kind ] = $id;
			$marker             = array();
			if ( 'standalone' !== $kind ) {
				$marker = array(
					'lms_course_id'   => 901,
					'lms_entity_type' => 'course',
				);
				if ( 'ambiguous' !== $kind ) {
					$marker['lms_sync_mode'] = $kind;
				}
			}
			filecmd_assert(
				1 === $database->update(
					$table,
					array(
						'title'      => $mixed_term . ' Zażółć ' . $kind . ' ' . chr( 92 ) . 'quoted',
						'lms_mode'   => 'standalone' === $kind ? 0 : 1,
						'extra_data' => wp_json_encode( $marker ),
					),
					array( 'id' => $id )
				),
				'Item lookup real projection marker seed failed.'
			);
			$projection = Free_Library_LMS_Projection_Classifier::classify( filecmd_row( $table, $id ) );
			filecmd_assert( 0 === (int) filecmd_row( $table, $id )['parent_id'] && $kind === $projection['kind'], 'Item lookup fixture did not preserve its native root/projection facts.' );
		}
		$archetype = 'lookup-' . $token;
		foreach ( range( 1, 2 ) as $index ) {
			filecmd_assert(
				1 === $database->insert(
					$terms_table,
					array(
						'taxonomy'          => 'type',
						'name'              => 'Lookup type ' . $token . $index,
						'slug'              => 'lookup-type-' . $token . $index,
						'parent'            => 0,
						'logical_archetype' => $archetype,
					)
				),
				'Item lookup archetype seed failed.'
			);
			$term_id = (int) $database->insert_id;
			$terms[] = $term_id;
			filecmd_assert(
				1 === $database->insert(
					$relations,
					array(
						'item_id' => $mixed_ids['standalone'],
						'term_id' => $term_id,
					)
				),
				'Item lookup duplicate-join membership seed failed.'
			);
		}
		$seeded   = $snapshot();
		$observer = static function ( string $sql ) use ( &$queries ): string {
			$queries[] = $sql;
			return $sql;
		};
		$lookup   = static function ( array $params, int $user ) use ( $route, $snapshot, $observer, $database, $seeded, &$queries ): WP_REST_Response {
			wp_set_current_user( $user );
			$request = new WP_REST_Request( 'GET', $route );
			foreach ( $params as $key => $value ) {
				$request->set_param( $key, $value );
			}
			$queries = array();
			add_filter( 'query', $observer, PHP_INT_MIN );
			try {
				$response = rest_do_request( $request );
			} finally {
				remove_filter( 'query', $observer, PHP_INT_MIN );
			}
			filecmd_assert( $response instanceof WP_REST_Response && $GLOBALS['wpdb'] === $database && get_current_user_id() === $user, 'Native item lookup changed response, database or principal ownership.' );
			filecmd_assert( array() === array_values( array_filter( $queries, static fn( string $sql ): bool => 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $sql ) ) ), 'Native item lookup attempted persistent or transaction effects.' );
			$after = $snapshot();
			filecmd_assert( $seeded === $after, 'Native item lookup changed a full row or selected cache option.' );
			return $response;
		};
		$bounded  = $lookup( array( 'term' => $window_term ), $users['admin'] );
		// Every window row shares one creation time, so the ordered window is
		// newest identity first and the ten suggestions are its first ten.
		$newest_ids = array_slice( array_reverse( $window_ids ), 0, 10 );
		filecmd_assert( 200 === $bounded->get_status() && $newest_ids === array_column( $bounded->get_data(), 'id' ), 'Native item lookup did not return the ten newest published roots in order.' );
		foreach ( $bounded->get_data() as $dto ) {
			filecmd_assert( array( 'id', 'label', 'value' ) === array_keys( $dto ) && is_int( $dto['id'] ) && in_array( $dto['id'], $window_ids, true ) && is_string( $dto['label'] ) && $dto['label'] === $dto['value'], 'Native item lookup admitted a child, unpublished row or malformed DTO.' );
		}
		$candidates = array_values( array_filter( $queries, static fn( string $sql ): bool => str_starts_with( $sql, 'SELECT DISTINCT i.id,' ) ) );
		// One bounded candidate read: published roots, newest first, a window
		// of fifty that the discovery policy filters down to ten (LIB-R-018).
		filecmd_assert( 1 === count( $candidates ) && str_contains( $candidates[0], "i.status = 'publish'" ) && str_contains( $candidates[0], 'i.parent_id = 0' ) && str_ends_with( $candidates[0], ' ORDER BY i.date_created DESC, i.id DESC LIMIT 50' ), 'Native item lookup changed the published-root ordered bounded SQL contract.' );
		// Exclude the newest row, which the unexcluded lookup returned first,
		// so the next-newest row must take the tenth place.
		$excluded_id = $newest_ids[0];
		$exclusions  = $lookup(
			array(
				'term'    => $window_term,
				'exclude' => (string) $excluded_id,
			),
			$users['admin']
		);
		filecmd_assert( 200 === $exclusions->get_status() && array_slice( array_reverse( $window_ids ), 1, 10 ) === array_column( $exclusions->get_data(), 'id' ), 'Native item lookup lost scalar exclusion compatibility.' );
		$mixed = $lookup( array( 'term' => $mixed_term ), $users['admin'] );
		$got   = array_column( $mixed->get_data(), 'id' );
		sort( $got );
		$expected = array( $mixed_ids['standalone'], $mixed_ids['linked'] );
		sort( $expected );
		filecmd_assert( 200 === $mixed->get_status() && $expected === $got, 'Native canonical lookup did not retain editor-owned/linked items and exclude unavailable/ambiguous LMS projections.' );
		foreach ( $mixed->get_data() as $dto ) {
			$native_row = filecmd_row( $table, $dto['id'] );
			filecmd_assert( stripslashes( $native_row['title'] ) === $dto['label'] && $dto['label'] === $dto['value'], 'Native Unicode/slashes were not copied into the exact label/value DTO.' );
		}
		$typed = $lookup(
			array(
				'term'      => $mixed_term,
				'archetype' => $archetype,
			),
			$users['admin']
		);
		filecmd_assert( 200 === $typed->get_status() && array( $mixed_ids['standalone'] ) === array_column( $typed->get_data(), 'id' ), 'Native exact archetype/DISTINCT lookup changed duplicate-join behavior.' );
		$typed_excluded = $lookup(
			array(
				'term'      => $mixed_term,
				'archetype' => $archetype,
				'exclude'   => array( (string) $mixed_ids['standalone'] ),
			),
			$users['admin']
		);
		filecmd_assert( 200 === $typed_excluded->get_status() && array() === $typed_excluded->get_data(), 'Native item lookup lost list exclusions or real empty success.' );
		// Signed-in members use the same lookup through the discovery policy
		// (LIB-R-791): the owner keeps their private roots, newest first, under
		// the unlisted predicate bound to their own identity; another member is
		// offered none of them; anonymous callers stay outside the route.
		$member            = $lookup( array( 'term' => $window_term ), $users['owner'] );
		$member_candidates = array_values( array_filter( $queries, static fn( string $sql ): bool => str_starts_with( $sql, 'SELECT DISTINCT i.id,' ) ) );
		filecmd_assert( 200 === $member->get_status() && $newest_ids === array_column( $member->get_data(), 'id' ) && 1 === count( $member_candidates ) && str_contains( $member_candidates[0], '(i.is_unlisted = 0 OR i.author_id = ' . $users['owner'] . ')' ) && str_ends_with( $member_candidates[0], ' ORDER BY i.date_created DESC, i.id DESC LIMIT 50' ), 'Owner item lookup lost its discovery-policy window or bound unlisted predicate.' );
		$foreign = $lookup( array( 'term' => $window_term ), $users['generic'] );
		filecmd_assert( 200 === $foreign->get_status() && array() === $foreign->get_data(), 'Member item lookup offered another owner\'s private roots.' );
		$anonymous = $lookup( array( 'term' => $window_term ), 0 );
		filecmd_assert( 401 === $anonymous->get_status(), 'Anonymous item lookup bypassed the signed-in route permission.' );
		wp_set_current_user( $users['admin'] );
		$request = new WP_REST_Request( 'GET', $route );
		$request->set_param( 'term', $window_term );
		$fault_sql = $database->prepare( 'SELECT fl_item_lookup_missing_probe FROM %i', $table );
		filecmd_required_read_fault( static fn() => $controller->search_items( $request ), static fn( string $sql ): bool => str_starts_with( $sql, 'SELECT DISTINCT i.id,' ), $fault_sql, 'item_lookup_candidates' );
		$after_fault = $snapshot();
		filecmd_assert( $seeded === $after_fault, 'Failed native required lookup changed a row/cache image.' );
		return array(
			'bounded_result_count'               => count( $bounded->get_data() ),
			'native_published_root_window'       => true,
			'scalar_and_list_exclusions'         => true,
			'archetype_distinct'                 => true,
			'exact_native_dto'                   => true,
			'canonical_editor_projection_filter' => true,
			'gateway_absent_owned_excluded'      => true,
			'member_owner_status'                => $member->get_status(),
			'member_foreign_private_excluded'    => true,
			'anonymous_status'                   => $anonymous->get_status(),
			'required_read_fault'                => true,
			'full_rows_and_cache_preserved'      => true,
		);
	} finally {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the captured driver before disposable cleanup.
		$GLOBALS['wpdb'] = $database;
		if ( is_callable( $observer ) ) {
			remove_filter( 'query', $observer, PHP_INT_MIN );
		}
		try {
			foreach ( $terms as $term_id ) {
				filecmd_assert( false !== $database->delete( $relations, array( 'term_id' => $term_id ) ) && 1 === $database->delete( $terms_table, array( 'term_id' => $term_id ) ), 'Native item lookup type cleanup failed.' );
			}
			foreach ( $owned as $id ) {
				filecmd_assert( 1 === $database->delete( $table, array( 'id' => $id ) ), 'Native item lookup row cleanup failed.' );
			}
			$restored = $snapshot();
			filecmd_assert( $original === $restored, 'Native item lookup did not restore its rows and selected cache option.' );
		} finally {
			$database->suppress_errors( $suppression );
			wp_set_current_user( (int) $actor->ID );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore this disposable fixture's exact captured principal.
			$GLOBALS['current_user'] = $actor;
			filecmd_assert( $GLOBALS['wpdb'] === $database && $suppression === $database->suppress_errors, 'Native item lookup did not restore its rows, cache, principal and driver.' );
		}
	}
}
/**
 * Assert the shared finite failure and redaction after a native required read.
 *
 * @param mixed  $response          Observed REST result.
 * @param string $selected_sql      Exact successful statement.
 * @param string $fault_sql         Prepared native missing-column statement.
 * @param string $native_diagnostic Diagnostic captured immediately after failure.
 * @param string $label             Bounded assertion label.
 * @param string $error_code        Existing finite error code for this caller.
 * @param int    $status            Existing HTTP error status for this caller.
 * @return void
 */
function filecmd_required_read_error( $response, string $selected_sql, string $fault_sql, string $native_diagnostic, string $label, string $error_code = 'db_error', int $status = 500 ): void {
	filecmd_assert(
		$response instanceof WP_Error
		&& array(
			'error_code' => $error_code,
			'status'     => $status,
		) === filecmd_error( $response )
		&& array( 'status' => $status ) === $response->get_error_data(),
		'Native required read became success or partial data: ' . $label
	);

	$public              = wp_json_encode( rest_convert_error_to_response( $response )->get_data() );
	$missing_identifiers = array();
	$table_match         = array();
	preg_match_all( '/\bfl_[a-z0-9_]+_missing_probe\b/i', $fault_sql, $missing_identifiers );
	filecmd_assert(
		! empty( $missing_identifiers[0] )
		&& 1 === preg_match( '/\bFROM\s+[\x60]?([a-z0-9_]+)[\x60]?/i', $fault_sql, $table_match ),
		'Required read fault SQL must name its synthetic column and table: ' . $label
	);
	$redaction_needles = array_merge(
		array( $fault_sql, $selected_sql, $table_match[1] ),
		$missing_identifiers[0]
	);
	$redacted          = is_string( $public )
		&& ! str_contains( $public, $native_diagnostic )
		&& 0 === preg_match( '/\b(?:SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER|DROP|TRUNCATE)\b/i', $public );
	if ( is_string( $public ) ) {
		foreach ( $redaction_needles as $needle ) {
			if ( str_contains( $public, $needle ) ) {
				$redacted = false;
			}
		}
	}
	filecmd_assert( $redacted, 'Required read exposed its SQL failure details: ' . $label );
}

/**
 * Bind the shared native fixture database; callers retain cleanup ownership.
 *
 * @param wpdb $driver Fixture-owned original, actor or replacement connection.
 * @return void
 */
function filecmd_bind_author_database( wpdb $driver ): void {
	global $wpdb;

	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind only fixture-owned native connections, restored by callers in finally.
	$wpdb = $driver;
}

/**
 * Capture complete native author-boundary tables and selected option rows.
 *
 * @param wpdb          $driver       Native disposable connection.
 * @param array<string> $option_names Exact additional option witnesses.
 * @return array<string,array> Full byte/NULL-sensitive native image.
 */
function filecmd_author_boundary_image( wpdb $driver, array $option_names = array() ): array {
	$image = array(
		'tables'  => array(),
		'options' => array(),
	);
	foreach ( array( 'authors', 'items', 'item_author_relationships', 'author_aliases' ) as $logical ) {
		$table = filecmd_table( $logical );
		$rows  = $driver->get_results( $driver->prepare( 'SELECT * FROM %i ORDER BY id ASC', $table ), ARRAY_A );
		filecmd_assert( is_array( $rows ) && '' === $driver->last_error, 'Complete native author-boundary image is unavailable.' );
		$image['tables'][ $table ] = $rows;
	}
	foreach ( array_merge( array( 'free_library_public_cache_version' ), $option_names ) as $name ) {
		$row = $driver->get_row( $driver->prepare( 'SELECT * FROM %i WHERE option_name = %s', $driver->options, $name ), ARRAY_A );
		filecmd_assert( ( is_array( $row ) || null === $row ) && '' === $driver->last_error, 'Native author option image is unavailable.' );
		$image['options'][ $name ] = $row;
	}
	return $image;
}

/**
 * Rehearse successful, empty and natively failed author-list reads.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,bool> Bounded native evidence.
 */
function filecmd_author_list_read_cases( array $users ): array {
	global $wpdb;

	$original             = $wpdb;
	$original_suppression = $original->suppress_errors;
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-authors-controller.php';
	filecmd_assert(
		1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& false === Free_Library_Transaction_State::is_active( $wpdb ),
		'Author-list rehearsal requires its idle disposable database.'
	);

	$previous_user = get_current_user_id();
	$mail_before   = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$http_calls    = 0;
	$deny_http     = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden', 'External HTTP is unavailable in this fixture.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
	try {
		wp_set_current_user( $users['admin'] );
		$authors_table = filecmd_table( 'authors' );
		$author_name   = 'Native Required Author ' . bin2hex( random_bytes( 6 ) );
		$author_slug   = sanitize_title( $author_name );
		$inserted      = $wpdb->insert(
			$authors_table,
			array(
				'name'          => $author_name,
				'slug'          => $author_slug,
				'author_type'   => 'custom',
				'entity_type'   => 'person',
				'is_structured' => 0,
				'date_created'  => gmdate( 'Y-m-d H:i:s' ),
				'date_modified' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		$author_id     = (int) $wpdb->insert_id;
		filecmd_assert(
			1 === $inserted && $author_id > 0 && '' === (string) $wpdb->last_error,
			'Author-list fixture row could not be created in its disposable database.'
		);
		$before     = filecmd_row( $authors_table, $author_id );
		$controller = new Free_Library_REST_Authors_Controller();
		$request    = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
		$request->set_param( 'search', $author_name );
		$request->set_param( 'page', 1 );
		$request->set_param( 'per_page', 5 );
		$request->set_param( 'context', 'directory' );

		$queries        = array();
		$observe        = static function ( $query ) use ( &$queries ) {
			$queries[] = $query;
			return $query;
		};
		$is_write_query = static function ( string $query ): bool {
			return 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $query );
		};
		add_filter( 'query', $observe );
		try {
			$response      = $controller->get_authors( $request );
			$response_data = $response instanceof WP_REST_Response ? $response->get_data() : null;
		} finally {
			remove_filter( 'query', $observe );
		}

		filecmd_assert(
			$response instanceof WP_REST_Response
			&& 200 === $response->get_status()
			&& is_array( $response_data )
			&& 1 === count( $response_data )
			&& isset( $response_data[0]['id'], $response_data[0]['name'] )
			&& $author_id === (int) $response_data[0]['id']
			&& $author_name === $response_data[0]['name'],
			'Author-list read did not return its exact synthetic author.'
		);
		filecmd_assert(
			'1' === $response->get_headers()['X-WP-Total']
			&& '1' === $response->get_headers()['X-WP-TotalPages'],
			'Author-list read changed its string cardinality headers.'
		);
		filecmd_assert(
			array() === array_values( array_filter( $queries, $is_write_query ) ),
			'Author-list initialization made an unexplained persistent or transaction-control write.'
		);

		$table_boundary = '/\bFROM\s+[\x60]?' . preg_quote( $authors_table, '/' ) . '[\x60]?(?=\s|$)/i';
		$from_authors   = static fn( string $query ): bool => 1 === preg_match( $table_boundary, $query );
		$count_queries  = array_values(
			array_filter(
				$queries,
				static fn( string $query ): bool => $from_authors( $query )
				&& 1 === preg_match( '/\A\s*SELECT\s+COUNT\s*\(\s*\*\s*\)/i', $query )
			)
		);
		$page_queries   = array_values(
			array_filter(
				$queries,
				static fn( string $query ): bool => $from_authors( $query )
				&& 1 === preg_match( '/\bLIMIT\s+\d+\s+OFFSET\s+\d+\b/i', $query )
				&& 0 === preg_match( '/\A\s*SELECT\s+COUNT\s*\(/i', $query )
			)
		);
		filecmd_assert(
			1 === count( $count_queries ) && 1 === count( $page_queries ),
			'Author-list rehearsal could not identify its exact count and page statements.'
		);

		$fault_sql = $wpdb->prepare( 'SELECT %i FROM %i', 'fl_author_list_missing_probe', $authors_table );
		foreach (
			array(
				'count' => $count_queries[0],
				'page'  => $page_queries[0],
			) as $family => $selected_query
		) {
			$fault_response = null;
			filecmd_required_read_fault(
				static function () use ( $controller, $request, &$fault_response ) {
					$fault_response = $controller->get_authors( $request );
					return $fault_response;
				},
				$selected_query,
				$fault_sql,
				'author_list_' . $family
			);
			filecmd_assert(
				$fault_response instanceof WP_Error
				&& __( 'The author list could not be loaded.', 'free-library' ) === $fault_response->get_error_message()
				&& array( 'status' => 500 ) === $fault_response->get_error_data(),
				'Author-list failure did not retain its fixed redacted error: ' . $family
			);
			filecmd_assert(
				filecmd_row( $authors_table, $author_id ) === $before
				&& false === Free_Library_Transaction_State::is_active( $wpdb ),
				'Author-list fault changed its fixture row or transaction state: ' . $family
			);
		}

		$empty_request = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
		$empty_request->set_param( 'search', 'Absent Native Author ' . bin2hex( random_bytes( 6 ) ) );
		$empty_request->set_param( 'page', 1 );
		$empty_request->set_param( 'per_page', 5 );
		$empty_request->set_param( 'context', 'directory' );
		$empty_queries = array();
		$observe_empty = static function ( $query ) use ( &$empty_queries ) {
			$empty_queries[] = $query;
			return $query;
		};
		add_filter( 'query', $observe_empty );
		try {
			$empty_response      = $controller->get_authors( $empty_request );
			$empty_response_data = $empty_response instanceof WP_REST_Response ? $empty_response->get_data() : null;
		} finally {
			remove_filter( 'query', $observe_empty );
		}
		filecmd_assert(
			$empty_response instanceof WP_REST_Response
			&& 200 === $empty_response->get_status()
			&& array() === $empty_response_data
			&& '0' === $empty_response->get_headers()['X-WP-Total']
			&& '0' === $empty_response->get_headers()['X-WP-TotalPages'],
			'Native valid-empty author list became a failure or changed its headers.'
		);
		filecmd_assert(
			array() === array_values( array_filter( $empty_queries, $is_write_query ) )
			&& filecmd_row( $authors_table, $author_id ) === $before,
			'Empty author-list read wrote data, repaired state or changed its witness row.'
		);

		$additional_author_ids   = array();
		$additional_author_slugs = array();
		foreach ( array( 'tie-a', 'tie-b' ) as $suffix ) {
			$slug                      = sanitize_title( $author_name . ' ' . $suffix );
			$additional_author_slugs[] = $slug;
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert one fixture-owned author on the disposable native database.
			$duplicate_inserted = $wpdb->insert(
				$authors_table,
				array(
					'name'          => $author_name,
					'slug'          => $slug,
					'author_type'   => 'custom',
					'entity_type'   => 'person',
					'is_structured' => 0,
					'date_created'  => gmdate( 'Y-m-d H:i:s' ),
					'date_modified' => gmdate( 'Y-m-d H:i:s' ),
				),
				array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
			);
			$duplicate_id       = (int) $wpdb->insert_id;
			if ( 1 === $duplicate_inserted && $duplicate_id > 0 ) {
				$additional_author_ids[] = $duplicate_id;
			}
			filecmd_assert(
				1 === $duplicate_inserted
				&& $duplicate_id > 0
				&& '' === (string) $wpdb->last_error,
				'Native author-list tie row could not be inserted with a distinct owned ID.'
			);
		}
		$expected_author_ids = array_merge( array( $author_id ), $additional_author_ids );
		sort( $expected_author_ids, SORT_NUMERIC );
		filecmd_assert(
			2 === count( $additional_author_ids )
			&& 2 === count( array_unique( $additional_author_slugs ) )
			&& ! in_array( $author_slug, $additional_author_slugs, true )
			&& 3 === count( $expected_author_ids )
			&& 3 === count( array_unique( $expected_author_ids ) ),
			'Native author-list paging requires exactly three unique equal-name author IDs.'
		);
		$before_paging = filecmd_author_boundary_image( $wpdb );
		$request->set_param( 'per_page', 1 );
		$paging_cases   = array(
			array(
				'page'   => 1,
				'offset' => 0,
				'index'  => 0,
			),
			array(
				'page'   => 2,
				'offset' => 1,
				'index'  => 1,
			),
			array(
				'page'   => 3,
				'offset' => 2,
				'index'  => 2,
			),
			array(
				'page'   => 4,
				'offset' => 3,
				'index'  => null,
			),
			array(
				'page'   => 2,
				'offset' => 1,
				'index'  => 1,
			),
		);
		$paging_results = array();
		foreach ( $paging_cases as $case ) {
			$request->set_param( 'page', $case['page'] );
			$query_start        = count( $queries );
			$driver_before      = $GLOBALS['wpdb'] ?? null;
			$user_before        = get_current_user_id();
			$suppression_before = $wpdb->suppress_errors;
			$error_before       = $wpdb->last_error;
			$http_before        = $http_calls;
			$mail_before_read   = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
			add_filter( 'query', $observe );
			try {
				$page_response      = $controller->get_authors( $request );
				$page_response_data = $page_response instanceof WP_REST_Response ? $page_response->get_data() : null;
			} finally {
				remove_filter( 'query', $observe );
			}
			$page_queries = array_slice( $queries, $query_start );
			$user_after   = get_current_user_id();
			$mail_after   = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
			filecmd_assert(
				$driver_before === $wpdb
				&& ( $GLOBALS['wpdb'] ?? null ) === $driver_before
				&& $user_before === $users['admin']
				&& $user_before === $user_after
				&& $suppression_before === $wpdb->suppress_errors
				&& $error_before === $wpdb->last_error
				&& false === Free_Library_Transaction_State::is_active( $wpdb ),
				'Native author page changed its driver, principal, error/suppression state or idle transaction.'
			);
			filecmd_assert(
				$page_response instanceof WP_REST_Response
				&& 200 === $page_response->get_status()
				&& is_array( $page_response_data )
				&& '3' === $page_response->get_headers()['X-WP-Total']
				&& '3' === $page_response->get_headers()['X-WP-TotalPages']
				&& array() === array_values( array_filter( $page_queries, $is_write_query ) )
				&& $http_before === $http_calls
				&& $mail_before_read === $mail_after,
				'Native author page changed its response, cardinality or read-only/external-effect witnesses.'
			);
			if ( null === $case['index'] ) {
				filecmd_assert( array() === $page_response_data, 'Native author page four was not empty.' );
				$paging_results[] = array();
			} else {
				$expected_id = $expected_author_ids[ $case['index'] ];
				filecmd_assert( 1 === count( $page_response_data ) && isset( $page_response_data[0]['id'] ), 'Native author page did not return its singleton row.' );
				$row        = $page_response_data[0];
				$raw_id     = $row['id'];
				$id_matches = $raw_id === $expected_id || ( is_string( $raw_id ) && (string) $expected_id === $raw_id );
				filecmd_assert( $id_matches && isset( $row['name'] ) && $author_name === $row['name'], 'Native author page did not return the exact ascending tied ID.' );
				$paging_results[] = $raw_id;
			}
			$main_page_queries = array_values(
				array_filter(
					$page_queries,
					static fn( string $query ): bool => $from_authors( $query )
					&& 1 === preg_match( '/\bLIMIT\s+1\s+OFFSET\s+' . $case['offset'] . '\s*\z/i', $query )
					&& 0 === preg_match( '/\A\s*SELECT\s+COUNT\s*\(/i', $query )
				)
			);
			filecmd_assert(
				1 === count( $main_page_queries )
				&& 1 === preg_match( '/\bORDER\s+BY\s+name\s+ASC\s*,\s*id\s+ASC\s+LIMIT\s+1\s+OFFSET\s+' . $case['offset'] . '\s*\z/i', $main_page_queries[0] ),
				'Native author page SQL did not order equal names by ID with the exact limit and offset.'
			);
		}
		$after_paging = filecmd_author_boundary_image( $wpdb );
		filecmd_assert(
			$paging_results[1] === $paging_results[4]
			&& $before_paging === $after_paging,
			'Native author paging was unstable or changed its complete author-boundary table/option image.'
		);
		filecmd_assert(
			0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before,
			'Author-list reads attempted an external follow-up.'
		);
		return array(
			'valid_empty'          => true,
			'count_native_failure' => true,
			'page_native_failure'  => true,
			'stable_tied_paging'   => true,
			'read_only_faults'     => true,
			'no_external_io'       => true,
		);
	} finally {
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		filecmd_bind_author_database( $original );
		try {
			if ( Free_Library_Transaction_State::is_active( $original ) ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Restore an unexpected transaction on the fixture-owned disposable connection.
				$rollback = $original->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				filecmd_assert( 0 === $rollback && '' === (string) $original->last_error && false === Free_Library_Transaction_State::is_active( $original ), 'Unexpected author-list transaction could not be returned to idle.' );
			}
		} finally {
			$original->suppress_errors( $original_suppression );
			wp_set_current_user( $previous_user );
		}
	}
}

/**
 * Prove author photo formatting fails closed when optional presentation drifts context.
 *
 * @param Free_Library_REST_Authors_Controller $controller   Existing author controller.
 * @param WP_REST_Request                      $edit_request Existing edit-profile request.
 * @param WP_REST_Request                      $view_request Existing view-profile request.
 * @param WP_REST_Request                      $list_request Existing searched-list request.
 * @param array<string,int>                    $users        Synthetic WordPress principals.
 * @param int                                  $profile_id   Seeded profile author ID.
 * @param string                               $photo_path   Harmless relative photo path.
 * @param callable                             $assert_witness Shared original-database witness.
 * @return array<string,array<string,array<string,int|bool>>>
 */
function filecmd_author_presentation_context_cases( Free_Library_REST_Authors_Controller $controller, WP_REST_Request $edit_request, WP_REST_Request $view_request, WP_REST_Request $list_request, array $users, int $profile_id, string $photo_path, callable $assert_witness ): array {
	global $wpdb;

	$original           = $wpdb;
	$previous_user      = get_current_user_id();
	$active_replacement = null;
	filecmd_assert(
		$original instanceof wpdb
		&& ( $GLOBALS['wpdb'] ?? null ) === $original
		&& $previous_user === $users['admin']
		&& false === Free_Library_Transaction_State::is_active( $original ),
		'Author presentation context rehearsal requires its current idle admin driver.'
	);

	wp_set_current_user( $users['admin'] );
	$admin_user      = get_userdata( $users['admin'] );
	$owner_user      = get_userdata( $users['owner'] );
	$owner_edit_cap  = $owner_user instanceof WP_User ? user_can( $owner_user, 'edit_others_posts' ) : null;
	$owner_admin_cap = $owner_user instanceof WP_User ? user_can( $owner_user, 'manage_options' ) : null;
	filecmd_assert(
		$admin_user instanceof WP_User
		&& $owner_user instanceof WP_User
		&& user_can( $admin_user, 'edit_others_posts' )
		&& user_can( $admin_user, 'manage_options' )
		&& is_bool( $owner_edit_cap )
		&& is_bool( $owner_admin_cap ),
		'Author presentation context rehearsal could not warm the admin and owner capability metadata.'
	);
	$uploads = wp_upload_dir( null, false );
	filecmd_assert(
		is_array( $uploads )
		&& is_string( $uploads['baseurl'] ?? null )
		&& '' !== $uploads['baseurl'],
		'Author presentation context rehearsal could not warm the uploads URL.'
	);
	$expected_photo_url = rtrim( $uploads['baseurl'], '/' ) . '/' . ltrim( $photo_path, '/' );
	$directory_request  = clone $list_request;
	$directory_request->set_param( 'context', 'directory' );
	$modes           = array(
		'view'                 => array(
			'request' => $view_request,
			'list'    => false,
		),
		'edit'                 => array(
			'request' => $edit_request,
			'list'    => false,
		),
		'default_list'         => array(
			'request' => $list_request,
			'list'    => true,
		),
		'directory_collection' => array(
			'request' => $directory_request,
			'list'    => true,
		),
	);
	$measurements    = array();
	$forbidden_query = static function ( string $query ): bool {
		return 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET|LOCK|UNLOCK)\b/i', $query );
	};

	try {
		foreach ( $modes as $mode => $definition ) {
			foreach ( array( 'stable', 'principal', 'editor', 'driver' ) as $drift ) {
				$label                   = 'author_presentation_' . $mode . '_' . $drift;
				$request                 = clone $definition['request'];
				$request_method          = $request->get_method();
				$request_route           = $request->get_route();
				$request_params          = $request->get_params();
				$queries                 = array();
				$expected_drift          = 'stable' !== $drift;
				$upload_calls            = 0;
				$query_index_at_upload   = null;
				$drift_injected          = false;
				$injection_was_exact     = false;
				$editor_scope_drift      = false;
				$cap_filter_installed    = false;
				$replacement             = null;
				$replacement_before      = null;
				$replacement_canary      = null;
				$replacement_suppression = null;

				if ( 'driver' === $drift ) {
					$replacement            = filecmd_author_boundary_driver( $original );
					$active_replacement     = $replacement;
					$replacement_connection = $replacement->get_var( 'SELECT CONNECTION_ID()' );
					filecmd_assert(
						is_numeric( $replacement_connection )
						&& $original->get_var( 'SELECT CONNECTION_ID()' ) !== $replacement_connection
						&& false === Free_Library_Transaction_State::is_active( $replacement ),
						'Author presentation driver drift did not start on an independent idle physical connection.'
					);
					$replacement_before      = filecmd_author_boundary_image( $replacement );
					$replacement_suppression = $replacement->suppress_errors( true );
					$canary_sql              = $replacement->prepare(
						'SELECT %i FROM %i',
						'fl_author_context_missing_probe',
						filecmd_table( 'authors' )
					);
					$canary_result           = $replacement->query( $canary_sql ); // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Prepared read-only native error on this independently owned disposable connection.
					$replacement->suppress_errors( $replacement_suppression );
					filecmd_assert(
						false === $canary_result
						&& is_string( $replacement->last_error )
						&& '' !== $replacement->last_error,
						'Author presentation replacement driver did not retain its diagnostic canary.'
					);
					$replacement_canary     = array(
						'connection'      => $replacement_connection,
						'last_query'      => $replacement->last_query,
						'last_error'      => $replacement->last_error,
						'last_result'     => $replacement->last_result,
						'num_queries'     => $replacement->num_queries,
						'insert_id'       => $replacement->insert_id,
						'suppress_errors' => $replacement->suppress_errors,
					);
					$replacement->alias_sql = $canary_sql;
				}

				$query_observer = static function ( string $query ) use ( &$queries ): string {
					$queries[] = $query;
					return $query;
				};
				$cap_filter     = static function ( array $allcaps, array $caps, array $args, WP_User $user ) use ( &$editor_scope_drift, $users ): array { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed -- Preserve the full WordPress user_has_cap filter signature.
					if ( $editor_scope_drift && $users['admin'] === (int) $user->ID ) {
						$allcaps['edit_others_posts'] = false;
						$allcaps['manage_options']    = false;
					}
					return $allcaps;
				};
				$upload_filter  = static function ( array $upload_dir ) use ( &$upload_calls, &$query_index_at_upload, &$drift_injected, &$injection_was_exact, &$editor_scope_drift, &$cap_filter_installed, $cap_filter, $drift, &$queries, $users, $original, $replacement ): array {
					++$upload_calls;
					if ( 1 !== $upload_calls ) {
						return $upload_dir;
					}
					$query_index_at_upload = count( $queries );
					if ( 'stable' === $drift ) {
						$injection_was_exact = get_current_user_id() === $users['admin'] && ( $GLOBALS['wpdb'] ?? null ) === $original;
						return $upload_dir;
					}

					$drift_injected = true;
					if ( 'principal' === $drift ) {
						wp_set_current_user( $users['owner'] );
						$injection_was_exact = get_current_user_id() === $users['owner'];
					} elseif ( 'editor' === $drift ) {
						$editor_scope_drift   = true;
						$cap_filter_installed = true;
						add_filter( 'user_has_cap', $cap_filter, PHP_INT_MAX, 4 );
						$injection_was_exact = get_current_user_id() === $users['admin']
							&& false === current_user_can( 'edit_others_posts' )
							&& false === current_user_can( 'manage_options' );
					} elseif ( 'driver' === $drift && $replacement instanceof wpdb ) {
						$replacement->alias_armed = true;
						filecmd_bind_author_database( $replacement );
						$injection_was_exact = ( $GLOBALS['wpdb'] ?? null ) === $replacement;
					}
					return $upload_dir;
				};

				$response                  = null;
				$principal_after_operation = null;
				$driver_after_operation    = null;
				wp_set_current_user( $users['admin'] );
				add_filter( 'query', $query_observer, PHP_INT_MIN );
				add_filter( 'upload_dir', $upload_filter, PHP_INT_MAX );
				try {
					$response                  = $definition['list']
						? $controller->get_authors( $request )
						: $controller->get_author( $request );
					$principal_after_operation = get_current_user_id();
					$driver_after_operation    = $GLOBALS['wpdb'] ?? null;
				} finally {
					remove_filter( 'upload_dir', $upload_filter, PHP_INT_MAX );
					if ( $cap_filter_installed ) {
						remove_filter( 'user_has_cap', $cap_filter, PHP_INT_MAX );
					}
					remove_filter( 'query', $query_observer, PHP_INT_MIN );
					$editor_scope_drift = false;
					filecmd_bind_author_database( $original );
					wp_set_current_user( $users['admin'] );
				}

				try {
					filecmd_assert(
						1 === $upload_calls
						&& is_int( $query_index_at_upload )
						&& $drift_injected === $expected_drift
						&& true === $injection_was_exact,
						'Author presentation drift did not reach exactly its first upload-directory callback: ' . $label
					);
					filecmd_assert(
						$request_method === $request->get_method()
						&& $request_route === $request->get_route()
						&& $request_params === $request->get_params(),
						'Author presentation context case changed its input or route: ' . $label
					);
					filecmd_assert(
						array() === array_values( array_filter( $queries, $forbidden_query ) )
						&& false === Free_Library_Transaction_State::is_active( $original )
						&& ( $GLOBALS['wpdb'] ?? null ) === $original
						&& get_current_user_id() === $users['admin'],
						'Author presentation read attempted DML, DDL, transaction control or failed to restore its context: ' . $label
					);
					if ( 'stable' === $drift ) {
						filecmd_assert(
							$users['admin'] === $principal_after_operation
							&& $original === $driver_after_operation,
							'Author presentation stable control changed its principal or database driver: ' . $label
						);
					}

					if ( 'stable' === $drift ) {
						$data = $response instanceof WP_REST_Response ? $response->get_data() : null;
						filecmd_assert(
							$response instanceof WP_REST_Response
							&& 200 === $response->get_status()
							&& is_array( $data ),
							'Author presentation stable control did not return a complete 200 response: ' . $label
						);
						$rows = $definition['list'] ? $data : array( $data );
						filecmd_assert(
							( $definition['list'] ? 2 : 1 ) === count( $rows ),
							'Author presentation stable control changed its profile or collection cardinality: ' . $label
						);
						$profile_rows = array_values(
							array_filter(
								$rows,
								static fn( array $row ): bool => (int) ( $row['id'] ?? 0 ) === $profile_id
							)
						);
						filecmd_assert(
							1 === count( $profile_rows )
							&& ( $profile_rows[0]['photo_url'] ?? null ) === $expected_photo_url,
							'Author presentation stable control changed the matching profile identity or resolved photo URL: ' . $label
						);
						if ( 'directory_collection' === $mode ) {
							filecmd_assert(
								! array_key_exists( 'photo_path', $profile_rows[0] ),
								'Author directory collection exposed the photo path excluded by its fixed allowlist.'
							);
						} else {
							filecmd_assert(
								( $profile_rows[0]['photo_path'] ?? null ) === $photo_path,
								'Author profile/list presentation changed its admitted relative photo path.'
							);
						}
					} else {
						$queries_after_injection = count( $queries ) - $query_index_at_upload;
						filecmd_assert(
							0 === $queries_after_injection
							&& $response instanceof WP_Error
							&& array( 'db_error' ) === $response->get_error_codes()
							&& __( 'The author profile could not be loaded.', 'free-library' ) === $response->get_error_message( 'db_error' )
							&& array( 'status' => 500 ) === $response->get_error_data( 'db_error' ),
							'Author presentation drift did not return the fixed profile error without later SQL or partial data: ' . $label
						);
					}

					if ( $replacement instanceof wpdb ) {
						$canary_after = array(
							'connection'      => $replacement_connection,
							'last_query'      => $replacement->last_query,
							'last_error'      => $replacement->last_error,
							'last_result'     => $replacement->last_result,
							'num_queries'     => $replacement->num_queries,
							'insert_id'       => $replacement->insert_id,
							'suppress_errors' => $replacement->suppress_errors,
						);
						filecmd_assert(
							true === $replacement->alias_armed
							&& array() === $replacement->alias_events
							&& $replacement_canary === $canary_after,
							'Author presentation driver drift queried or altered the foreign driver after injection.'
						);
						$replacement->alias_armed = false;
						filecmd_assert(
							filecmd_author_boundary_image( $replacement ) === $replacement_before
							&& false === Free_Library_Transaction_State::is_active( $replacement ),
							'Author presentation driver drift changed the independent native image or transaction state.'
						);
					}
					$assert_witness( $label );
					$measurements[ $mode ][ $drift ] = array(
						'passed'                   => true,
						'upload_dir_calls'         => $upload_calls,
						'query_index_at_injection' => $query_index_at_upload,
						'queries_after_injection'  => 'stable' === $drift ? count( $queries ) - $query_index_at_upload : 0,
						'photo_url_verified'       => 'stable' === $drift,
					);
				} finally {
					if ( $replacement instanceof wpdb ) {
						$replacement->alias_armed = false;
						$replacement->suppress_errors( $replacement_suppression );
						$replacement->close();
						$active_replacement = null;
					}
					filecmd_bind_author_database( $original );
					wp_set_current_user( $users['admin'] );
				}
				filecmd_assert(
					( $GLOBALS['wpdb'] ?? null ) === $original
					&& get_current_user_id() === $users['admin']
					&& null !== $principal_after_operation
					&& null !== $driver_after_operation,
					'Author presentation case failed to restore the original admin principal and driver: ' . $label
				);
			}
		}
	} finally {
		if ( $active_replacement instanceof wpdb ) {
			$active_replacement->alias_armed = false;
			if ( is_bool( $replacement_suppression ?? null ) ) {
				$active_replacement->suppress_errors( $replacement_suppression );
			}
			$active_replacement->close();
		}
		filecmd_bind_author_database( $original );
		wp_set_current_user( $previous_user );
	}

	return $measurements;
}

/**
 * Rehearse complete edit-profile hydration and its required native reads.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,mixed> Bounded native evidence.
 */
function filecmd_author_profile_read_cases( array $users ): array {
	global $wpdb;

	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-authors-controller.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-searches-controller.php';
	filecmd_assert(
		1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& false === Free_Library_Transaction_State::is_active( $wpdb ),
		'Author-profile rehearsal requires its idle disposable database.'
	);

	$original      = $wpdb;
	$owned         = array();
	$previous_user = get_current_user_id();
	$mail_before   = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$http_calls    = 0;
	$deny_http     = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden', 'External HTTP is unavailable in this fixture.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
	try {
		wp_set_current_user( $users['admin'] );
		$authors_table      = filecmd_table( 'authors' );
		$aliases_table      = filecmd_table( 'author_aliases' );
		$token              = str_replace( '0', 'x', bin2hex( random_bytes( 6 ) ) );
		$created            = gmdate( 'Y-m-d H:i:s' );
		$author_name        = 'Native Author Profile ' . $token;
		$author_slug        = sanitize_title( $author_name );
		$author_bio         = 'Canonical author bio ' . $token . ' includes the author\'s exact wording.';
		$profile_photo_path = 'free-library/authors/native-context-photo.jpg';
		$empty_name         = 'Native 汉 0 ' . $token;
		$empty_slug         = sanitize_title( $empty_name );
		$empty_bio          = null;
		$author_ids         = array();
		foreach (
			array(
				'profile' => array(
					'name'       => $author_name,
					'slug'       => $author_slug,
					'bio'        => $author_bio,
					'photo_path' => $profile_photo_path,
				),
				'empty'   => array(
					'name' => $empty_name,
					'slug' => $empty_slug,
					'bio'  => $empty_bio,
				),
			) as $key => $author
		) {
			$inserted  = $wpdb->insert(
				$authors_table,
				array(
					'name'          => $author['name'],
					'slug'          => $author['slug'],
					'author_type'   => 'custom',
					'entity_type'   => 'person',
					'is_structured' => 0,
					'bio'           => $author['bio'],
					'photo_path'    => $author['photo_path'] ?? null,
					'date_created'  => $created,
					'date_modified' => $created,
				),
				array( '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
			);
			$author_id = (int) $wpdb->insert_id;
			filecmd_assert(
				1 === $inserted && $author_id > 0 && '' === (string) $wpdb->last_error,
				'Author-profile fixture row could not be created in its disposable database: ' . $key
			);
			$author_ids[ $key ]        = $author_id;
			$owned[ $authors_table ][] = $author_id;
		}

		$alias_name     = 'Native Former Name 0 ' . $token;
		$alias_type     = 'former-name-v9';
		$alias_inserted = $wpdb->insert(
			$aliases_table,
			array(
				'author_id'  => $author_ids['profile'],
				'alias_name' => $alias_name,
				'type'       => $alias_type,
			),
			array( '%d', '%s', '%s' )
		);
		$alias_id       = (int) $wpdb->insert_id;
		filecmd_assert(
			1 === $alias_inserted && $alias_id > 0 && '' === (string) $wpdb->last_error,
			'Author-profile alias fixture could not be created in its disposable database.'
		);

		$owned[ $aliases_table ][] = $alias_id;
		$items_table               = filecmd_table( 'items' );
		$relations_table           = filecmd_table( 'item_author_relationships' );
		$witness_item              = filecmd_item( 'native-profile-witness-' . $token, $users['owner'] );
		$owned[ $items_table ][]   = $witness_item;
		filecmd_assert(
			1 === $wpdb->insert(
				$relations_table,
				array(
					'item_id'      => $witness_item,
					'author_id'    => $author_ids['profile'],
					'author_role'  => 'author',
					'display_name' => null,
					'sort_order'   => 0,
				),
				array( '%d', '%d', '%s', '%s', '%d' )
			),
			'Author-profile relation witness could not be created.'
		);
		$owned[ $relations_table ][] = (int) $wpdb->insert_id;
		$boundary_before             = filecmd_author_boundary_image( $wpdb );
		$author_before               = filecmd_row( $authors_table, $author_ids['profile'] );
		$empty_before                = filecmd_row( $authors_table, $author_ids['empty'] );
		$read_aliases                = static function ( int $author_id ) use ( $wpdb, $aliases_table ): array {
			$aliases = $wpdb->get_results(
				$wpdb->prepare( 'SELECT * FROM %i WHERE author_id = %d ORDER BY id ASC', $aliases_table, $author_id ),
				ARRAY_A
			);
			filecmd_assert( is_array( $aliases ) && '' === (string) $wpdb->last_error, 'Author-profile alias witness could not be read.' );
			return $aliases;
		};
		$aliases_before              = $read_aliases( $author_ids['profile'] );
		$empty_aliases_before        = $read_aliases( $author_ids['empty'] );
		filecmd_assert( count( $boundary_before['tables'][ $authors_table ] ) <= 10, 'Author-profile bounded fixture contains too many authors for the unchanged autocomplete cap.' );
		filecmd_assert(
			'custom' === $author_before['author_type']
			&& 'person' === $author_before['entity_type']
			&& $author_bio === $author_before['bio']
			&& $profile_photo_path === $author_before['photo_path']
			&& array_key_exists( 'bio', $empty_before )
			&& null === $empty_before['bio']
			&& array_key_exists( 'photo_path', $empty_before )
			&& null === $empty_before['photo_path']
			&& array_key_exists( 'first_name', $empty_before )
			&& null === $empty_before['first_name']
			&& array_key_exists( 'date_of_birth', $empty_before )
			&& null === $empty_before['date_of_birth']
			&& false === str_contains( $author_name, '0' )
			&& true === str_contains( $empty_name, '0' )
			&& 1 === count( $aliases_before )
			&& (string) $alias_id === (string) $aliases_before[0]['id']
			&& $alias_name === $aliases_before[0]['alias_name']
			&& true === str_contains( $alias_name, '0' )
			&& $alias_type === $aliases_before[0]['type']
			&& array() === $empty_aliases_before,
			'Author-profile setup did not preserve its exact author and alias preimages.'
		);

		$controller        = new Free_Library_REST_Authors_Controller();
		$search_controller = new Free_Library_REST_Searches_Controller();
		$request           = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
		$request->set_param( 'slug', $author_slug );
		$request->set_param( 'context', 'edit' );
		$queries        = array();
		$observe        = static function ( $query ) use ( &$queries ) {
			$queries[] = $query;
			return $query;
		};
		$is_write_query = static function ( string $query ): bool {
			return 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $query );
		};
		$assert_witness = static function ( string $label ) use ( $authors_table, $author_ids, $author_before, $empty_before, $aliases_before, $empty_aliases_before, $read_aliases, $boundary_before ): void {
			filecmd_assert(
				filecmd_row( $authors_table, $author_ids['profile'] ) === $author_before
				&& filecmd_row( $authors_table, $author_ids['empty'] ) === $empty_before
				&& $read_aliases( $author_ids['profile'] ) === $aliases_before
				&& $read_aliases( $author_ids['empty'] ) === $empty_aliases_before
				&& filecmd_author_boundary_image( $GLOBALS['wpdb'] ) === $boundary_before
				&& false === Free_Library_Transaction_State::is_active( $GLOBALS['wpdb'] ),
				'Author-profile fault changed its witness rows, aliases or transaction state: ' . $label
			);
		};

		$observe_read = static function ( callable $read ) use ( $observe ) {
			add_filter( 'query', $observe );
			try {
				return $read();
			} finally {
				remove_filter( 'query', $observe );
			}
		};

		$profile_response = $observe_read( static fn() => $controller->get_author( $request ) );
		$warm_queries     = $queries;
		$profile_data     = $profile_response instanceof WP_REST_Response ? $profile_response->get_data() : null;
		$profile_alias    = is_array( $profile_data ) ? ( $profile_data['aliases'][0] ?? null ) : null;
		filecmd_assert(
			$profile_response instanceof WP_REST_Response
			&& 200 === $profile_response->get_status()
			&& is_array( $profile_data )
			&& is_int( $profile_data['id'] ?? null )
			&& $author_ids['profile'] === $profile_data['id']
			&& ( $profile_data['slug'] ?? null ) === $author_slug
			&& ( $profile_data['bio'] ?? null ) === $author_bio
			&& is_object( $profile_alias )
			&& ( $profile_alias->name ?? null ) === $alias_name
			&& ( $profile_alias->type ?? null ) === $alias_type,
			'Author edit response did not preserve its canonical identity, bio and opaque alias type.'
		);
		filecmd_assert(
			false === Free_Library_Transaction_State::is_active( $wpdb )
			&& $GLOBALS['wpdb'] === $wpdb,
			'Author edit response changed its database connection or transaction state.'
		);
		$run_observed_read  = static function ( callable $read, string $label ) use ( $observe_read, &$queries, $original, $assert_witness, &$http_calls ): array {
			$query_start        = count( $queries );
			$driver_before      = $GLOBALS['wpdb'] ?? null;
			$user_before        = get_current_user_id();
			$suppression_before = (bool) $original->suppress_errors;
			$http_before        = $http_calls;
			$mail_before_read   = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- This synthetic formatter regression must fail on PHP diagnostics; the prior handler is restored in finally.
			set_error_handler(
				static function (): void {
					throw new RuntimeException( 'Unexpected PHP diagnostic during native author formatting.' );
				},
				E_WARNING | E_NOTICE | E_DEPRECATED | E_USER_WARNING | E_USER_NOTICE | E_USER_DEPRECATED
			);
			try {
				$response = $observe_read( $read );
			} finally {
				restore_error_handler();
			}
			$observed_queries = array_slice( $queries, $query_start );
			filecmd_assert(
				$driver_before === $original
				&& ( $GLOBALS['wpdb'] ?? null ) === $original
				&& get_current_user_id() === $user_before
				&& $suppression_before === (bool) $original->suppress_errors
				&& false === Free_Library_Transaction_State::is_active( $original ),
				'Observed author read changed its driver, principal, suppression state or idle transaction: ' . $label
			);
			filecmd_assert(
				$http_calls === $http_before
				&& (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before_read,
				'Observed author read attempted an external follow-up: ' . $label
			);
			$assert_witness( $label );
			return array(
				'response' => $response,
				'queries'  => $observed_queries,
			);
		};
		$empty_view_request = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
		$empty_view_request->set_param( 'slug', $empty_slug );
		$empty_view_request->set_param( 'context', 'view' );
		$empty_view_observed = $run_observed_read( static fn() => $controller->get_author( $empty_view_request ), 'nullable_profile_view' );
		$empty_view_response = $empty_view_observed['response'];
		$empty_view_data     = $empty_view_response instanceof WP_REST_Response ? $empty_view_response->get_data() : null;
		$empty_view_id       = $empty_view_data['id'] ?? null;
		$empty_view_id_int   = (int) ( $empty_view_data['id'] ?? 0 );
		filecmd_assert(
			$empty_view_response instanceof WP_REST_Response
			&& 200 === $empty_view_response->get_status()
			&& is_array( $empty_view_data )
			&& $empty_before['id'] === $empty_view_id
			&& $author_ids['empty'] === $empty_view_id_int
			&& '' === ( $empty_view_data['bio'] ?? null )
			&& array_key_exists( 'network_user_id', $empty_before )
			&& array_key_exists( 'network_user_id', $empty_view_data )
			&& $empty_before['network_user_id'] === $empty_view_data['network_user_id']
			&& array_key_exists( 'first_name', $empty_view_data )
			&& $empty_before['first_name'] === $empty_view_data['first_name']
			&& array_key_exists( 'date_of_birth', $empty_view_data )
			&& $empty_before['date_of_birth'] === $empty_view_data['date_of_birth']
			&& array_key_exists( 'photo_path', $empty_view_data )
			&& $empty_before['photo_path'] === $empty_view_data['photo_path'],
			'Nullable author view did not preserve its native identity and nullable cells with an empty rendered biography.'
		);
		$empty_edit_request = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
		$empty_edit_request->set_param( 'slug', $empty_slug );
		$empty_edit_request->set_param( 'context', 'edit' );
		$empty_edit_observed = $run_observed_read( static fn() => $controller->get_author( $empty_edit_request ), 'nullable_profile_edit' );
		$empty_edit_response = $empty_edit_observed['response'];
		$empty_edit_data     = $empty_edit_response instanceof WP_REST_Response ? $empty_edit_response->get_data() : null;
		filecmd_assert(
			$empty_edit_response instanceof WP_REST_Response
			&& 200 === $empty_edit_response->get_status()
			&& is_array( $empty_edit_data )
			&& is_int( $empty_edit_data['id'] ?? null )
			&& $author_ids['empty'] === $empty_edit_data['id']
			&& '' === ( $empty_edit_data['bio'] ?? null )
			&& '' === ( $empty_edit_data['first_name'] ?? null )
			&& '' === ( $empty_edit_data['date_of_birth'] ?? null )
			&& '' === ( $empty_edit_data['photo_path'] ?? null ),
			'Nullable author edit did not preserve its int ID and empty-string form fields.'
		);
		$assert_input_error = static function ( callable $read, string $field, string $message, string $label ) use ( $run_observed_read ): void {
			$observed = $run_observed_read( $read, $label );
			filecmd_assert(
				$observed['response'] instanceof WP_Error
				&& array( 'rest_invalid_param' ) === $observed['response']->get_error_codes()
				&& $message === $observed['response']->get_error_message()
				&& array(
					'status' => 400,
					'field'  => $field,
				) === $observed['response']->get_error_data()
				&& array() === $observed['queries'],
				'Invalid author read input did not fail exactly before SQL: ' . $label
			);
		};
		$list_input_cases   = array(
			array(
				'label' => 'list_search_array',
				'field' => 'search',
				'value' => array( 'synthetic' ),
			),
			array(
				'label' => 'list_context_array',
				'field' => 'context',
				'value' => array( 'synthetic' ),
			),
			array(
				'label' => 'list_structured_object',
				'field' => 'is_structured',
				'value' => new stdClass(),
			),
			array(
				'label' => 'list_page_array',
				'field' => 'page',
				'value' => array( 'synthetic' ),
			),
			array(
				'label' => 'list_per_page_float',
				'field' => 'per_page',
				'value' => 1.5,
			),
			array(
				'label'    => 'list_page_offset_overflow',
				'field'    => 'page',
				'value'    => PHP_INT_MAX,
				'per_page' => 2,
			),
		);
		foreach ( $list_input_cases as $case ) {
			$list_input_request = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
			$list_input_request->set_param( 'context', 'directory' );
			$list_input_request->set_param( 'page', 1 );
			$list_input_request->set_param( 'per_page', 5 );
			$list_input_request->set_param( $case['field'], $case['value'] );
			if ( isset( $case['per_page'] ) ) {
				$list_input_request->set_param( 'per_page', $case['per_page'] );
			}
			$assert_input_error(
				static fn() => $controller->get_authors( $list_input_request ),
				$case['field'],
				__( 'Provide a valid author query parameter.', 'free-library' ),
				$case['label']
			);
		}
		$profile_input_cases = array(
			array(
				'label'   => 'profile_slug_array',
				'field'   => 'slug',
				'value'   => array( 'synthetic' ),
				'slug'    => $author_slug,
				'context' => 'edit',
			),
			array(
				'label'   => 'profile_context_array',
				'field'   => 'context',
				'value'   => array( 'synthetic' ),
				'slug'    => $author_slug,
				'context' => 'view',
			),
		);
		foreach ( $profile_input_cases as $case ) {
			$profile_input_request = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
			$profile_input_request->set_param( 'slug', $case['slug'] );
			$profile_input_request->set_param( 'context', $case['context'] );
			$profile_input_request->set_param( $case['field'], $case['value'] );
			$assert_input_error(
				static fn() => $controller->get_author( $profile_input_request ),
				$case['field'],
				__( 'Provide a valid author query parameter.', 'free-library' ),
				$case['label']
			);
		}
		$search_input_cases = array(
			array(
				'label' => 'search_term_array',
				'value' => array( 'synthetic' ),
			),
			array(
				'label' => 'search_term_false',
				'value' => false,
			),
		);
		foreach ( $search_input_cases as $case ) {
			$search_input_request = new WP_REST_Request( 'GET', '/free-library/v1/searches/authors' );
			$search_input_request->set_param( 'term', $case['value'] );
			$assert_input_error(
				static fn() => $search_controller->search_authors( $search_input_request ),
				'term',
				__( 'Provide a valid author search term.', 'free-library' ),
				$case['label']
			);
		}
		$assert_empty_autocomplete = static function ( WP_REST_Request $empty_request, string $label ) use ( $run_observed_read, $search_controller ): void {
			$observed = $run_observed_read( static fn() => $search_controller->search_authors( $empty_request ), $label );
			filecmd_assert(
				$observed['response'] instanceof WP_REST_Response
				&& 200 === $observed['response']->get_status()
				&& array() === $observed['response']->get_data()
				&& array() === $observed['queries'],
				'Empty author autocomplete did not return read-free 200: ' . $label
			);
		};

		$omitted_term_request = new WP_REST_Request( 'GET', '/free-library/v1/searches/authors' );
		$assert_empty_autocomplete( $omitted_term_request, 'search_term_omitted' );
		$null_term_request = new WP_REST_Request( 'GET', '/free-library/v1/searches/authors' );
		$null_term_request->set_param( 'term', null );
		$assert_empty_autocomplete( $null_term_request, 'search_term_null' );
		$empty_term_request = new WP_REST_Request( 'GET', '/free-library/v1/searches/authors' );
		$empty_term_request->set_param( 'term', '' );
		$assert_empty_autocomplete( $empty_term_request, 'search_term_empty' );
		$space_term_request = new WP_REST_Request( 'GET', '/free-library/v1/searches/authors' );
		$space_term_request->set_param( 'term', '   ' );
		$assert_empty_autocomplete( $space_term_request, 'search_term_whitespace' );

		foreach ( array( '0', 0 ) as $zero_term ) {
			$zero_collection_request = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
			$zero_collection_request->set_param( 'context', 'directory' );
			$zero_collection_request->set_param( 'page', 1 );
			$zero_collection_request->set_param( 'per_page', 500 );
			$zero_collection_request->set_param( 'search', $zero_term );
			$collection_observed = $run_observed_read( static fn() => $controller->get_authors( $zero_collection_request ), 'collection_literal_zero' );
			$collection_response = $collection_observed['response'];
			$collection_data     = $collection_response instanceof WP_REST_Response ? $collection_response->get_data() : null;
			filecmd_assert(
				$collection_response instanceof WP_REST_Response
				&& 200 === $collection_response->get_status()
				&& is_array( $collection_data )
				&& (string) count( $collection_data ) === $collection_response->get_headers()['X-WP-Total']
				&& '1' === $collection_response->get_headers()['X-WP-TotalPages'],
				'Literal-zero collection read changed its response type, status or cardinality headers.'
			);
			$collection_ids = array_map( static fn( array $row ): int => (int) ( $row['id'] ?? 0 ), $collection_data );
			filecmd_assert(
				in_array( $author_ids['empty'], $collection_ids, true )
				&& in_array( $author_ids['profile'], $collection_ids, true ),
				'Literal-zero collection did not return both the canonical-name and alias-only author matches.'
			);
			$empty_collection_rows = array_values(
				array_filter(
					$collection_data,
					static function ( array $row ) use ( $author_ids ): bool {
						$row_id = (int) ( $row['id'] ?? 0 );
						return $author_ids['empty'] === $row_id;
					}
				)
			);
			filecmd_assert(
				1 === count( $empty_collection_rows )
				&& array_key_exists( 'bio', $empty_collection_rows[0] )
				&& '' === $empty_collection_rows[0]['bio'],
				'Literal-zero collection did not render its nullable author biography as an empty string.'
			);
			$collection_zero_filter = array_values(
				array_filter(
					$collection_observed['queries'],
					static fn( string $query ): bool => str_contains( $query, $authors_table ) && str_contains( $query, "WHERE (name LIKE '%0%' OR EXISTS (" )
				)
			);
			filecmd_assert( 2 === count( $collection_zero_filter ), 'Literal-zero collection did not prepare its count and page author-name LIKE filters.' );

			$zero_search_request = new WP_REST_Request( 'GET', '/free-library/v1/searches/authors' );
			$zero_search_request->set_param( 'term', $zero_term );
			$search_observed = $run_observed_read( static fn() => $search_controller->search_authors( $zero_search_request ), 'autocomplete_literal_zero' );
			$search_response = $search_observed['response'];
			$search_data     = $search_response instanceof WP_REST_Response ? $search_response->get_data() : null;
			filecmd_assert( $search_response instanceof WP_REST_Response && 200 === $search_response->get_status() && is_array( $search_data ), 'Literal-zero autocomplete changed its response type or status.' );
			$search_ids = array_map( static fn( array $row ): int => (int) ( $row['id'] ?? 0 ), $search_data );
			filecmd_assert(
				in_array( $author_ids['empty'], $search_ids, true )
				&& in_array( $author_ids['profile'], $search_ids, true ),
				'Literal-zero autocomplete did not return both the canonical-name and alias-only author matches.'
			);
			$empty_search_rows = array_values(
				array_filter(
					$search_data,
					static function ( array $row ) use ( $author_ids ): bool {
						$row_id = (int) ( $row['id'] ?? 0 );
						return $author_ids['empty'] === $row_id;
					}
				)
			);
			filecmd_assert(
				1 === count( $empty_search_rows )
				&& array_key_exists( 'bio', $empty_search_rows[0] )
				&& '' === $empty_search_rows[0]['bio'],
				'Literal-zero autocomplete did not render its nullable author biography as an empty string.'
			);
			$alias_aware_search = array_values(
				array_filter(
					$search_observed['queries'],
					static fn( string $query ): bool => str_contains( $query, $authors_table )
					&& str_contains( $query, $aliases_table )
					&& str_contains( $query, "a.name LIKE '%0%'" )
					&& str_contains( $query, "aa.alias_name LIKE '%0%'" )
					&& 1 === preg_match( '/\bLIMIT\s+50\b/i', $query )
				)
			);
			filecmd_assert( 1 === count( $alias_aware_search ), 'Literal-zero autocomplete did not bind both existing prepared name and alias filters with its fixed limit.' );
		}

		$table_boundary = '/\bFROM\s+[`]?' . preg_quote( $authors_table, '/' ) . '[`]?(?=\s|$)/i';
		$row_queries    = array_values(
			array_filter(
				$warm_queries,
				static fn( string $query ): bool => 1 === preg_match( '/\A\s*SELECT\s+\*\s+/i', $query )
				&& 1 === preg_match( $table_boundary, $query )
				&& 1 === preg_match( '/\bWHERE\s+slug\s*=/i', $query )
			)
		);
		$alias_boundary = '/\bFROM\s+[`]?' . preg_quote( $aliases_table, '/' ) . '[`]?(?=\s|$)/i';
		$alias_queries  = array_values(
			array_filter(
				$warm_queries,
				static fn( string $query ): bool => 1 === preg_match( '/\A\s*SELECT\s+alias_name\s+as\s+name\s*,\s*type\s+FROM\b/i', $query )
				&& 1 === preg_match( $alias_boundary, $query )
			)
		);
		filecmd_assert(
			2 === count( $row_queries )
			&& $row_queries[0] === $row_queries[1]
			&& 1 === count( $alias_queries ),
			'Author-profile rehearsal could not identify the two exact author-row reads and alias read.'
		);

		$author_fault_sql = $wpdb->prepare( 'SELECT %i FROM %i', 'fl_author_profile_missing_probe', $authors_table );
		$alias_fault_sql  = $wpdb->prepare( 'SELECT %i FROM %i', 'fl_author_profile_missing_probe', $aliases_table );
		foreach (
			array(
				'initial_row'  => array(
					'sql'        => $row_queries[0],
					'fault_sql'  => $author_fault_sql,
					'occurrence' => 1,
				),
				'repeated_row' => array(
					'sql'        => $row_queries[0],
					'fault_sql'  => $author_fault_sql,
					'occurrence' => 2,
				),
				'aliases'      => array(
					'sql'        => $alias_queries[0],
					'fault_sql'  => $alias_fault_sql,
					'occurrence' => 1,
				),
			) as $family => $case
		) {
			$fault_response = null;
			filecmd_required_read_fault(
				static function () use ( $controller, $request, $observe_read, &$fault_response ) {
					$fault_response = $observe_read( static fn() => $controller->get_author( $request ) );
					return $fault_response;
				},
				$case['sql'],
				$case['fault_sql'],
				'author_profile_' . $family,
				$case['occurrence']
			);
			filecmd_assert(
				$fault_response instanceof WP_Error
				&& array(
					'error_code' => 'db_error',
					'status'     => 500,
				) === filecmd_error( $fault_response )
				&& __( 'The author profile could not be loaded.', 'free-library' ) === $fault_response->get_error_message()
				&& array( 'status' => 500 ) === $fault_response->get_error_data(),
				'Author-profile failure did not remain a fixed error before response hydration: ' . $family
			);
			$assert_witness( $family );
		}

		$full_request = clone $request;
		$full_request->set_param( 'context', 'view' );
		$list_request = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
		$list_request->set_param( 'search', $token );
		$list_request->set_param( 'context', 'view' );
		$presentation_context_cases = filecmd_author_presentation_context_cases(
			$controller,
			$request,
			$full_request,
			$list_request,
			$users,
			$author_ids['profile'],
			$profile_photo_path,
			$assert_witness
		);
		$empty_alias_sql            = $wpdb->prepare( 'SELECT alias_name as name, type FROM %i WHERE author_id = %d', $aliases_table, $author_ids['empty'] );
		$collection_fault_sql       = '';
		foreach ( array( 'full_single', 'full_empty_single', 'full_collection', 'directory' ) as $projection ) {
			$projection_request = clone ( in_array( $projection, array( 'full_collection', 'directory' ), true ) ? $list_request : $full_request );
			if ( 'full_empty_single' === $projection ) {
				$projection_request->set_param( 'slug', $empty_slug );
			}
			if ( 'directory' === $projection ) {
				$projection_request->set_param( 'context', 'directory' );
			}
			$query_start = count( $queries );
			$is_list     = in_array( $projection, array( 'full_collection', 'directory' ), true );
			$response    = $observe_read( static fn() => $is_list ? $controller->get_authors( $projection_request ) : $controller->get_author( $projection_request ) );
			filecmd_assert( $response instanceof WP_REST_Response && 200 === $response->get_status() && is_array( $response->get_data() ), 'Native full author projection did not succeed: ' . $projection );
			$rows = $is_list ? $response->get_data() : array( $response->get_data() );
			filecmd_assert( ( $is_list ? 2 : 1 ) === count( $rows ), 'Native full author projection changed its exact cardinality: ' . $projection );
			foreach ( $rows as $row ) {
				$id = (int) $row['id'];
				filecmd_assert( in_array( $id, $author_ids, true ), 'Full author projection returned an unrelated author.' );
				if ( 'directory' === $projection ) {
					filecmd_assert( ! array_key_exists( 'aliases', $row ), 'Directory unexpectedly hydrated aliases.' );
				} else {
					$expected = $author_ids['profile'] === $id ? array(
						array(
							'name' => $alias_name,
							'type' => $alias_type,
						),
					) : array();
					filecmd_assert( isset( $row['aliases'] ) && is_array( $row['aliases'] ) && array_map( 'get_object_vars', $row['aliases'] ) === $expected, 'Full author projection changed opaque aliases or genuine absence: ' . $projection );
				}
			}
			// The count and page queries of a search only filter by an alias;
			// they read none, so they are not counted here.
			$alias_filter       = '/\bEXISTS\s*\(\s*SELECT\s+1\s+FROM\s+[`]?' . preg_quote( $aliases_table, '/' ) . '[`]?\s+author_alias\b/i';
			$projection_aliases = array_values( array_filter( array_slice( $queries, $query_start ), static fn( string $query ): bool => 1 === preg_match( $alias_boundary, $query ) && 1 !== preg_match( $alias_filter, $query ) ) );
			if ( 'directory' === $projection ) {
				$expected_queries = array();
			} elseif ( 'full_collection' === $projection ) {
				// A page of authors reads its aliases once, batched over the
				// page's sorted identities (LIB-R-208).
				$page_ids = array_map( static fn( array $row ): int => (int) $row['id'], $rows );
				sort( $page_ids, SORT_NUMERIC );
				$expected_queries = array( $wpdb->prepare( 'SELECT author_id, alias_name as name, type FROM %i WHERE author_id IN (' . implode( ',', array_fill( 0, count( $page_ids ), '%d' ) ) . ') ORDER BY author_id ASC, id ASC', $aliases_table, ...$page_ids ) );
			} else {
				$expected_queries = array_map( static fn( array $row ): string => $author_ids['profile'] === (int) $row['id'] ? $alias_queries[0] : $empty_alias_sql, $rows );
			}
			filecmd_assert( $projection_aliases === $expected_queries, 'Full author projection did not execute exactly one alias read per single author, one batched read per page, or none for directory: ' . $projection );
			if ( 'full_collection' === $projection ) {
				$collection_fault_sql = $projection_aliases[ array_key_last( $projection_aliases ) ];
			}
			$assert_witness( $projection );
		}
		foreach ( array( 'full_single', 'full_collection' ) as $projection ) {
			filecmd_required_read_fault(
				static fn() => $observe_read( static fn() => 'full_single' === $projection ? $controller->get_author( $full_request ) : $controller->get_authors( $list_request ) ),
				'full_single' === $projection ? $alias_queries[0] : $collection_fault_sql,
				$alias_fault_sql,
				'author_alias_' . $projection
			);
			$assert_witness( $projection . '_native_failure' );
		}

		$update_request = new WP_REST_Request( 'POST', '/free-library/v1/authors' );
		$update_request->set_url_params( array( 'slug' => $author_slug ) );
		$update_request->set_param( 'name', 'A rename that must not be saved' );
		filecmd_required_read_fault(
			static fn() => $observe_read( static fn() => $controller->update_author( $update_request ) ),
			$row_queries[0],
			$author_fault_sql,
			'author_update_preflight'
		);
		$assert_witness( 'update_preflight' );

		$empty_request = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
		$empty_request->set_param( 'slug', $empty_slug );
		$empty_request->set_param( 'context', 'edit' );
		$empty_response = $observe_read( static fn() => $controller->get_author( $empty_request ) );
		$empty_data     = $empty_response instanceof WP_REST_Response ? $empty_response->get_data() : null;
		filecmd_assert(
			$empty_response instanceof WP_REST_Response
			&& 200 === $empty_response->get_status()
			&& is_array( $empty_data )
			&& is_int( $empty_data['id'] ?? null )
			&& $author_ids['empty'] === $empty_data['id']
			&& ( $empty_data['slug'] ?? null ) === $empty_slug
			&& '' === ( $empty_data['bio'] ?? null )
			&& array() === ( $empty_data['aliases'] ?? null ),
			'Author edit response did not preserve genuine empty aliases and canonical author data.'
		);

		$encoded_response = $observe_read(
			static function () use ( $controller, $empty_slug ) {
				$route_pattern = '/free-library/v1/authors/(?P<slug>[^/]+)';
				$rest_server   = rest_get_server();
				$routes        = $rest_server->get_routes();
				if ( ! isset( $routes[ $route_pattern ] ) ) {
					$controller->register_routes();
					$routes = $rest_server->get_routes();
				}
				filecmd_assert( isset( $routes[ $route_pattern ] ), 'Author-profile REST detail route is not registered.' );
				$encoded_route = '/free-library/v1/authors/' . $empty_slug;
				filecmd_assert(
					str_contains( $encoded_route, '%e6%b1%89' )
					&& ! str_contains( $encoded_route, '%25e6' ),
					'Unicode author-profile route did not retain the stored percent-encoded slug.'
				);
				$encoded_request = new WP_REST_Request( 'GET', $encoded_route );
				$encoded_request->set_param( 'context', 'edit' );
				return rest_do_request( $encoded_request );
			}
		);
		$encoded_data     = $encoded_response instanceof WP_REST_Response ? $encoded_response->get_data() : null;
		filecmd_assert(
			$encoded_response instanceof WP_REST_Response
			&& 200 === $encoded_response->get_status()
			&& is_array( $encoded_data )
			&& is_int( $encoded_data['id'] ?? null )
			&& $author_ids['empty'] === $encoded_data['id']
			&& ( $encoded_data['slug'] ?? null ) === $empty_slug
			&& array() === ( $encoded_data['aliases'] ?? null ),
			'Encoded Unicode author-profile REST route did not hydrate the stored author and empty aliases.'
		);
		$assert_witness( 'encoded_unicode_route' );

		$missing_request = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
		$missing_request->set_param( 'slug', sanitize_title( 'Absent Author Profile ' . bin2hex( random_bytes( 6 ) ) ) );
		$missing_request->set_param( 'context', 'edit' );
		$missing_response = $observe_read( static fn() => $controller->get_author( $missing_request ) );
		filecmd_assert(
			$missing_response instanceof WP_Error
			&& array(
				'error_code' => 'rest_author_not_found',
				'status'     => 404,
			) === filecmd_error( $missing_response ),
			'Clean missing author slug no longer remains a 404.'
		);

		filecmd_assert(
			array() === array_values( array_filter( $queries, $is_write_query ) )
			&& false === Free_Library_Transaction_State::is_active( $wpdb )
			&& $GLOBALS['wpdb'] === $wpdb,
			'Author-profile reads attempted a write or changed connection or transaction state.'
		);
		$assert_witness( 'final' );
		filecmd_assert(
			0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before,
			'Author-profile reads attempted an external follow-up.'
		);
		$delete_cases = filecmd_author_delete_alias_cases( $users );
		$assert_witness( 'delete_fixture_cleanup' );
		$merge_cases = filecmd_author_merge_owner_cases( $users );
		$assert_witness( 'merge_fixture_cleanup' );
		$contribution_cases = filecmd_author_contribution_read_cases( $users );
		filecmd_assert( 0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before, 'Author deletion attempted an external follow-up.' );
		return array(
			'presentation_context'      => $presentation_context_cases,
			'full_single_aliases'       => true,
			'full_collection_aliases'   => true,
			'directory_alias_reads'     => 0,
			'full_alias_native_errors'  => true,
			'delete_alias_cases'        => $delete_cases,
			'merge_owner_cases'         => $merge_cases,
			'valid_edit_profile'        => true,
			'valid_empty_aliases'       => true,
			'nullable_profile_fields'   => true,
			'clean_missing_slug'        => true,
			'input_refusals_before_sql' => true,
			'literal_zero_lookup'       => true,
			'initial_row_native_error'  => true,
			'repeated_row_native_error' => true,
			'aliases_native_error'      => true,
			'update_preflight_error'    => true,
			'toc_contribution_reads'    => $contribution_cases,
			'read_only_faults'          => true,
			'no_external_io'            => true,
		);
	} finally {
		filecmd_bind_author_database( $original );
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		wp_set_current_user( $previous_user );
		foreach ( array( 'item_author_relationships', 'author_aliases', 'items', 'authors' ) as $logical ) {
			$table = filecmd_table( $logical );
			foreach ( $owned[ $table ] ?? array() as $id ) {
				filecmd_assert( 1 === $original->delete( $table, array( 'id' => $id ), array( '%d' ) ) && null === $original->get_var( $original->prepare( 'SELECT id FROM %i WHERE id = %d', $table, $id ) ) && '' === $original->last_error, 'Author-profile cleanup retained a fixture-owned row.' );
			}
		}
	}
}

/**
 * Rehearse principal-scoped reads of real published TOC author contributions.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,bool> Bounded read and cleanup evidence.
 */
function filecmd_author_contribution_read_cases( array $users ): array {
	global $wpdb;

	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-authors-controller.php';
	$original = $wpdb;
	filecmd_assert(
		1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& $original instanceof wpdb
		&& ( $GLOBALS['wpdb'] ?? null ) === $original
		&& false === Free_Library_Transaction_State::is_active( $original ),
		'TOC-contribution rehearsal requires its current idle disposable database.'
	);

	$previous_user        = get_current_user_id();
	$original_suppression = $original->suppress_errors;
	$tables               = array(
		'authors'                   => filecmd_table( 'authors' ),
		'author_aliases'            => filecmd_table( 'author_aliases' ),
		'item_author_relationships' => filecmd_table( 'item_author_relationships' ),
		'items'                     => filecmd_table( 'items' ),
		'terms'                     => filecmd_table( 'terms' ),
		'term_relationships'        => filecmd_table( 'term_relationships' ),
		'item_versions'             => filecmd_table( 'item_versions' ),
		'version_tocs'              => filecmd_toc_table(),
		'version_toc_authors'       => filecmd_table( 'version_toc_authors' ),
	);
	$owned                = array_fill_keys( array_keys( $tables ), array() );
	$before_seed          = array();
	$has_before_seed      = false;
	$read_baseline        = array();
	$has_read_baseline    = false;
	$cache_after_seed     = null;
	$measurements         = array();

	$native_census        = static function ( wpdb $database ) use ( $tables ): array {
		$image = array();
		foreach ( $tables as $logical => $table ) {
			$order_column = match ( $logical ) {
				'version_tocs' => 'version_id',
				'terms'        => 'term_id',
				default        => 'id',
			};
			$database->last_error = '';
			$query                = 'term_relationships' === $logical
				? $database->prepare( 'SELECT * FROM %i ORDER BY item_id ASC, term_id ASC LIMIT 10001', $table )
				: $database->prepare( 'SELECT * FROM %i ORDER BY %i ASC LIMIT 10001', $table, $order_column );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- The prepared bounded native table image is the exact disposable-fixture preservation witness.
			$rows = is_string( $query ) ? $database->get_results( $query, ARRAY_A ) : null;
			filecmd_assert(
				is_array( $rows )
				&& array_is_list( $rows )
				&& count( $rows ) <= 10000
				&& '' === (string) $database->last_error,
				'Bounded native TOC-contribution census failed or exceeded its row limit.'
			);
			$image[ $logical ] = $rows;
		}
		return array( 'tables' => $image );
	};
	$read_cache_option    = static function ( wpdb $database ): ?array {
		$database->last_error = '';
		$query                = $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Read the exact native cache-option row around each controller call.
		$row = is_string( $query ) ? $database->get_row( $query, ARRAY_A ) : false;
		filecmd_assert(
			( is_array( $row ) || null === $row ) && '' === (string) $database->last_error,
			'Native public-cache option image is unavailable.'
		);
		return $row;
	};
	$strip_owned_rows     = static function ( array $image, array $owned ) use ( $tables ): array {
		foreach ( $tables as $logical => $table ) {
			unset( $table );
			$version_key = in_array( $logical, array( 'version_tocs', 'version_toc_authors' ), true );
			$column      = match ( $logical ) {
				'version_tocs', 'version_toc_authors' => 'version_id',
				'term_relationships' => 'item_id',
				'terms' => 'term_id',
				default => 'id',
			};
			$owned_ids                   = 'term_relationships' === $logical ? $owned['items'] : ( $version_key ? $owned['item_versions'] : $owned[ $logical ] );
			$image['tables'][ $logical ] = array_values(
				array_filter(
					$image['tables'][ $logical ],
					static fn( array $row ): bool => ! in_array( (int) ( $row[ $column ] ?? 0 ), $owned_ids, true )
				)
			);
		}
		return $image;
	};
	$read_toc_author_rows = static function ( int $version_id ) use ( $original, $tables, &$owned ): array {
		$original->last_error = '';
		$query                = $original->prepare( 'SELECT id, version_id, toc_entry_id, author_id, author_role, entry_state, display_name FROM %i WHERE version_id = %d ORDER BY id ASC', $tables['version_toc_authors'], $version_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Track only positive index-row IDs for the owned version being seeded.
		$rows = is_string( $query ) ? $original->get_results( $query, ARRAY_A ) : null;
		filecmd_assert( is_array( $rows ) && array_is_list( $rows ) && '' === (string) $original->last_error, 'Native TOC-author seed census failed.' );
		foreach ( $rows as $row ) {
			$id = (int) ( $row['id'] ?? 0 );
			if ( $id > 0 && ! in_array( $id, $owned['version_toc_authors'], true ) ) {
				$owned['version_toc_authors'][] = $id;
			}
		}
		return $rows;
	};
	$count_rows           = static function ( wpdb $database, string $table, string $column, int $id ): int {
		$database->last_error = '';
		$query                = $database->prepare( 'SELECT COUNT(*) FROM %i WHERE %i = %d', $table, $column, $id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Verify native row counts for exact fixture-owned IDs and version IDs.
		$count         = is_string( $query ) ? $database->get_var( $query ) : null;
		$valid_integer = is_int( $count ) && 0 <= $count && 10000 >= $count;
		$valid_string  = is_string( $count )
			&& 1 === preg_match( '/\A(?:0|[1-9][0-9]{0,4})\z/', $count )
			&& 10000 >= (int) $count;
		filecmd_assert( ( $valid_integer || $valid_string ) && '' === (string) $database->last_error, 'Native owned-row count failed.' );
		return (int) $count;
	};
	$write_query          = static function ( string $query ): bool {
		return 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $query );
	};

	try {
		filecmd_assert(
			isset( $users['admin'], $users['owner'] )
			&& is_int( $users['admin'] ) && $users['admin'] > 0
			&& is_int( $users['owner'] ) && $users['owner'] > 0
			&& user_can( $users['admin'], 'manage_options' ),
			'TOC-contribution rehearsal requires the runner-owned admin and item-owner principals.'
		);
		$before_seed     = $native_census( $original );
		$has_before_seed = true;
		// Discovery initializes this existing cache generation on its first cold read.
		// Admit that known setup effect before the read-only controller census.
		$cache_before_init = $read_cache_option( $original );
		$cache_generation  = free_library_get_public_cache_version();
		$cache_after_init  = $read_cache_option( $original );
		filecmd_assert(
			is_string( $cache_generation )
			&& '' !== $cache_generation
			&& is_array( $cache_after_init )
			&& 'free_library_public_cache_version' === $cache_after_init['option_name']
			&& $cache_generation === $cache_after_init['option_value']
			&& ( null === $cache_before_init || $cache_after_init === $cache_before_init )
			&& $native_census( $original ) === $before_seed,
			'Known public-cache initialization changed unrelated rows or did not persist its exact generation.'
		);
		wp_set_current_user( $users['admin'] );

		$token                = bin2hex( random_bytes( 8 ) );
		$created              = gmdate( 'Y-m-d H:i:s' );
		$author_name          = 'Native TOC Contributor ' . $token;
		$author_slug          = sanitize_title( 'native-toc-contributor-' . $token );
		$authors              = $tables['authors'];
		$original->last_error = '';
		$author_inserted      = $original->insert(
			$authors,
			array(
				'name'          => $author_name,
				'slug'          => $author_slug,
				'author_type'   => 'custom',
				'entity_type'   => 'person',
				'is_structured' => 0,
				'date_created'  => $created,
				'date_modified' => $created,
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		$author_id            = (int) $original->insert_id;
		if ( $author_id > 0 ) {
			$owned['authors'][] = $author_id;
		}
		filecmd_assert( 1 === $author_inserted && $author_id > 0 && '' === (string) $original->last_error, 'Synthetic bibliographic author seed failed.' );

		$public_slug      = 'native-toc-public-' . $token;
		$public_item      = filecmd_item( $public_slug, $users['owner'], 'publish', 'public' );
		$owned['items'][] = $public_item;
		$private_slug     = 'native-toc-private-' . $token;
		$private_item     = filecmd_item( $private_slug, $users['owner'], 'publish', 'private' );
		$owned['items'][] = $private_item;
		filecmd_assert( $public_item > 0 && $private_item > 0 && $public_item !== $private_item, 'Synthetic public/private item seeds are not distinct.' );

		$relation_inserted = $original->insert(
			$tables['item_author_relationships'],
			array(
				'item_id'      => $public_item,
				'author_id'    => $author_id,
				'author_role'  => 'author',
				'display_name' => null,
				'sort_order'   => 0,
			),
			array( '%d', '%d', '%s', '%s', '%d' )
		);
		$relation_id       = (int) $original->insert_id;
		if ( $relation_id > 0 ) {
			$owned['item_author_relationships'][] = $relation_id;
		}
		filecmd_assert( 1 === $relation_inserted && $relation_id > 0 && '' === (string) $original->last_error, 'Public author-discovery relation seed failed.' );

		// Ordinary author discovery also requires a directly catalogued resource type.
		$original->last_error = '';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify the existing canonical type without creating or repairing terms.
		$book_type = $original->get_row( $original->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s AND show_in_catalogue = 1 AND is_subsidiary = 0', $tables['terms'], 'type', 'book' ), ARRAY_A );
		filecmd_assert( is_array( $book_type ) && (int) $book_type['term_id'] > 0 && '' === $original->last_error, 'The existing catalogued Book type is required for anonymous author discovery.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Attach only this fixture-owned public item to the existing Book type.
		$type_linked = $original->insert(
			$tables['term_relationships'],
			array(
				'item_id' => $public_item,
				'term_id' => (int) $book_type['term_id'],
			),
			array( '%d', '%d' )
		);
		filecmd_assert( 1 === $type_linked && '' === $original->last_error, 'The synthetic public item could not receive its required catalogued type.' );
		$discovery_witness = free_library_get_public_catalogue_items_for_seo_result(
			array(
				'author_id' => $author_id,
				'limit'     => 1,
				'top_level' => false,
			)
		);
		filecmd_assert(
			false === $discovery_witness['query_failed']
			&& 1 === count( $discovery_witness['items'] )
			&& $public_item === (int) $discovery_witness['items'][0]['id'],
			'The canonical anonymous predicate must admit the typed public witness before the controller protocol.'
		);

		$public_locator           = 'synthetic-local-author-contribution/' . $token . '/public.pdf';
		$private_locator          = 'synthetic-local-author-contribution/' . $token . '/private.pdf';
		$public_version           = filecmd_version( $public_item, $users['owner'], 'public-contribution.pdf', $public_locator );
		$owned['item_versions'][] = $public_version;
		$private_version          = filecmd_version( $private_item, $users['owner'], 'private-contribution.pdf', $private_locator );
		$owned['item_versions'][] = $private_version;

		$entry_specs = array(
			array(
				'item_id'    => $public_item,
				'version_id' => $public_version,
				'label'      => 'Public contribution one ' . $token,
				'page'       => 1,
			),
			array(
				'item_id'    => $public_item,
				'version_id' => $public_version,
				'label'      => 'Public contribution two ' . $token,
				'page'       => 2,
			),
			array(
				'item_id'    => $private_item,
				'version_id' => $private_version,
				'label'      => 'Private contribution one ' . $token,
				'page'       => 1,
			),
			array(
				'item_id'    => $private_item,
				'version_id' => $private_version,
				'label'      => 'Private contribution two ' . $token,
				'page'       => 2,
			),
		);
		foreach ( $entry_specs as &$spec ) {
			$spec['entry_id'] = 'toc_' . bin2hex( random_bytes( 12 ) );
		}
		unset( $spec );
		$entry_ids = array_column( $entry_specs, 'entry_id' );
		filecmd_assert(
			4 === count( array_unique( $entry_ids ) )
			&& 4 === count( array_filter( $entry_ids, static fn( string $id ): bool => 1 === preg_match( '/\Atoc_[a-f0-9]{24}\z/', $id ) ) ),
			'Synthetic contribution entries require four unique canonical TOC IDs.'
		);

		$toc_service = new Free_Library_Version_TOC_Service();
		$toc_status  = $toc_service->schema_status();
		filecmd_assert( ! empty( $toc_status['ready'] ) && empty( $toc_status['probe_failed'] ), 'TOC contribution storage is not ready in the disposable fixture.' );
		foreach ( array( $public_version, $private_version ) as $version_id ) {
			$entries = array();
			foreach ( $entry_specs as $spec ) {
				if ( $version_id !== $spec['version_id'] ) {
					continue;
				}
				$entries[] = array(
					'id'           => $spec['entry_id'],
					'label'        => $spec['label'],
					'target'       => array(
						'type' => 'pdf',
						'page' => $spec['page'],
					),
					'children'     => array(),
					'contributors' => array(
						array(
							'name'      => $author_name,
							'author_id' => $author_id,
							'role'      => 'author',
						),
					),
				);
			}
			filecmd_assert( 2 === count( $entries ), 'Each owned PDF version must receive two linked contribution entries.' );
			$draft = $toc_service->replace_draft( $version_id, 0, 'manual', $entries, array(), $users['admin'] );
			filecmd_assert( is_array( $draft ) && (int) ( $draft['content_revision'] ?? 0 ) > 0, 'TOC contribution draft could not be created.' );
			$draft_author_rows = $read_toc_author_rows( $version_id );
			filecmd_assert( 2 === count( $draft_author_rows ), 'Draft TOC-author links do not match the two seeded entries.' );
			$published = $toc_service->publish( $version_id, (int) $draft['content_revision'], $users['admin'] );
			filecmd_assert( is_array( $published ), 'TOC contribution publication failed.' );
			$published_author_rows = $read_toc_author_rows( $version_id );
			$published_index_rows  = array_values(
				array_filter(
					$published_author_rows,
					static fn( array $row ): bool => 'published' === ( $row['entry_state'] ?? null )
				)
			);
			filecmd_assert(
				4 === count( $published_author_rows )
				&& 2 === count( $published_index_rows )
				&& array( 'published', 'published' ) === array_column( $published_index_rows, 'entry_state' ),
				'Draft and published TOC-author indexes do not retain exactly the two current entry links per state.'
			);
		}

		$full_records      = $toc_service->get_published_entries_for_author( $author_id, 50 );
		$record_identity   = static function ( array $record ): array {
			return array(
				'item_id'      => (int) ( $record['item_id'] ?? 0 ),
				'version_id'   => (int) ( $record['version_id'] ?? 0 ),
				'toc_entry_id' => (string) ( $record['toc_entry_id'] ?? '' ),
				'entry_role'   => (string) ( $record['entry_role'] ?? '' ),
				'page'         => (int) ( $record['page'] ?? 0 ),
				'entry_label'  => (string) ( $record['entry_label'] ?? '' ),
			);
		};
		$expected_identity = array_map(
			static fn( array $spec ): array => array(
				'item_id'      => $spec['item_id'],
				'version_id'   => $spec['version_id'],
				'toc_entry_id' => $spec['entry_id'],
				'entry_role'   => 'author',
				'page'         => $spec['page'],
				'entry_label'  => $spec['label'],
			),
			$entry_specs
		);
		filecmd_assert(
			is_array( $full_records )
			&& array_is_list( $full_records )
			&& 4 === count( $full_records )
			&& array_map( $record_identity, $full_records ) === $expected_identity,
			'Actual verified published TOC service output did not return the four exact ordered item/version/entry/role/page/label records.'
		);
		$seed_image              = $native_census( $original );
		$owned_index_rows        = array_values(
			array_filter(
				$seed_image['tables']['version_toc_authors'],
				static fn( array $row ): bool => in_array( (int) ( $row['version_id'] ?? 0 ), $owned['item_versions'], true )
			)
		);
		$expected_index_identity = array();
		foreach ( array( $public_version, $private_version ) as $version_id ) {
			foreach ( array( 'draft', 'published' ) as $entry_state ) {
				foreach ( $entry_specs as $spec ) {
					if ( $version_id === $spec['version_id'] ) {
						$expected_index_identity[] = array(
							'version_id'   => $spec['version_id'],
							'toc_entry_id' => $spec['entry_id'],
							'author_id'    => $author_id,
							'author_role'  => 'author',
							'entry_state'  => $entry_state,
						);
					}
				}
			}
		}
		$actual_index_identity = array_map(
			static fn( array $row ): array => array(
				'version_id'   => (int) ( $row['version_id'] ?? 0 ),
				'toc_entry_id' => (string) ( $row['toc_entry_id'] ?? '' ),
				'author_id'    => (int) ( $row['author_id'] ?? 0 ),
				'author_role'  => (string) ( $row['author_role'] ?? '' ),
				'entry_state'  => (string) ( $row['entry_state'] ?? '' ),
			),
			$owned_index_rows
		);
		$owned_toc_rows        = array_values(
			array_filter(
				$seed_image['tables']['version_tocs'],
				static fn( array $row ): bool => in_array( (int) ( $row['version_id'] ?? 0 ), $owned['item_versions'], true )
			)
		);
		filecmd_assert(
			8 === count( $owned_index_rows )
			&& $expected_index_identity === $actual_index_identity
			&& 2 === count( $owned_toc_rows )
			&& array() === $owned['author_aliases']
			&& 1 === count( $owned['item_author_relationships'] ),
			'Published TOC-author, TOC, alias, or anonymous-discovery seed shape is not exact.'
		);
		filecmd_assert(
			$strip_owned_rows( $seed_image, $owned ) === $before_seed,
			'TOC-contribution setup changed rows outside its tracked author/items/versions and TOC indexes.'
		);
		$read_baseline     = $seed_image;
		$has_read_baseline = true;
		$cache_after_seed  = $read_cache_option( $original );

		$items_table        = $tables['items'];
		$public_item_query  = $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, $public_item );
		$private_item_query = $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items_table, $private_item );
		$fault_sql          = $original->prepare( 'SELECT %i FROM %i', 'fl_author_contribution_missing_probe', $items_table );
		$absence_sql        = $original->prepare( 'SELECT * FROM %i WHERE id = -1', $items_table );
		filecmd_assert(
			is_string( $public_item_query ) && is_string( $private_item_query ) && is_string( $fault_sql ) && is_string( $absence_sql ),
			'Exact native contribution item queries could not be prepared.'
		);
		$relations_table        = $tables['version_toc_authors'];
		$relation_fault_sql     = $original->prepare( 'SELECT %i FROM %i', 'fl_toc_author_relation_missing_probe', $relations_table );
		$relation_schema_sql    = $original->prepare( 'SHOW TABLES LIKE %s', $original->esc_like( $relations_table ) );
		$relation_columns_sql   = $original->prepare( 'SHOW COLUMNS FROM %i', $relations_table );
		$relation_absence_sql   = $original->prepare( 'SHOW TABLES LIKE %s', 'fl_absent_toc_author_' . $token );
		$private_version_query  = $original->prepare( 'SELECT * FROM %i WHERE id = %d', $tables['item_versions'], $private_version );
		$private_toc_query      = $original->prepare( 'SELECT * FROM %i WHERE version_id = %d', $tables['version_tocs'], $private_version );
		$toc_schema_sql         = $original->prepare( 'SHOW TABLES LIKE %s', $original->esc_like( $tables['version_tocs'] ) );
		$toc_columns_sql        = $original->prepare( 'SHOW COLUMNS FROM %i', $tables['version_tocs'] );
		$toc_index_sql          = $original->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $tables['version_tocs'], 'PRIMARY' );
		// A contributor projection reads its versions and their publications
		// in one bounded query each, over the sorted version identities
		// (LIB-R-473); single-version reads keep the exact-row statements.
		filecmd_assert( $public_version < $private_version, 'Contribution fixture versions must keep their ascending identities.' );
		$contribution_versions_query = $original->prepare( 'SELECT * FROM %i WHERE id IN (%d,%d)', $tables['item_versions'], $public_version, $private_version );
		$contribution_tocs_query     = $original->prepare( 'SELECT * FROM %i WHERE version_id IN (%d,%d)', $tables['version_tocs'], $public_version, $private_version );
		$public_versions_only_sql    = $original->prepare( 'SELECT * FROM %i WHERE id IN (%d)', $tables['item_versions'], $public_version );
		$public_tocs_only_sql        = $original->prepare( 'SELECT * FROM %i WHERE version_id IN (%d)', $tables['version_tocs'], $public_version );
		$relation_query_matches = static function ( string $query ) use ( $relations_table, $author_id ): bool {
			return 1 === preg_match( '/\ASELECT\s+r\.version_id\b/i', $query )
				&& 1 === preg_match( '/\bFROM\s+`?' . preg_quote( $relations_table, '/' ) . '`?\s+r\b/i', $query )
				&& 1 === preg_match( '/\br\.author_id\s*=\s*' . $author_id . '\b/', $query );
		};
		$selected_item_queries  = array( $public_item_query, $private_item_query );
		$request_for_context    = static function ( string $context ) use ( $author_slug ): WP_REST_Request {
			$request = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
			$request->set_param( 'slug', $author_slug );
			$request->set_param( 'context', $context );
			return $request;
		};
		$assert_item_queries    = static function ( array $queries, array $expected, string $label ) use ( $selected_item_queries ): void {
			$actual = array_values( array_filter( $queries, static fn( string $query ): bool => in_array( $query, $selected_item_queries, true ) ) );
			filecmd_assert( $expected === $actual, 'Exact per-item contribution SELECT sequence changed: ' . $label );
		};
		$run_observed           = static function ( string $label, int $principal, callable $operation ) use ( $original, $native_census, $read_cache_option, $read_baseline, $has_read_baseline, $cache_after_seed, $original_suppression, $write_query ): array {
			filecmd_assert( $has_read_baseline, 'TOC-contribution read baseline was not captured.' );
			wp_set_current_user( $principal );
			filecmd_assert(
				get_current_user_id() === $principal
				&& $GLOBALS['wpdb'] === $original
				&& false === Free_Library_Transaction_State::is_active( $original ),
				'TOC-contribution call did not begin on its captured principal and idle native driver: ' . $label
			);
			$before        = $native_census( $original );
			$option_before = $read_cache_option( $original );
			filecmd_assert( $before === $read_baseline && $option_before === $cache_after_seed, 'TOC-contribution state drifted before a controller call: ' . $label );
			$queries      = array();
			$observer     = static function ( $query ) use ( &$queries ) {
				$queries[] = (string) $query;
				return $query;
			};
			$response     = $operation( $observer );
			$diagnostic   = $original->last_error;
			$after        = $native_census( $original );
			$option_after = $read_cache_option( $original );
			$writes       = array_values( array_filter( $queries, $write_query ) );
			filecmd_assert(
				$after === $before
				&& $option_after === $option_before
				&& $after === $read_baseline
				&& $option_after === $cache_after_seed,
				'TOC-contribution controller call changed its exact nine-table or cache-option preimage: ' . $label
			);
			filecmd_assert(
				$GLOBALS['wpdb'] === $original
				&& get_current_user_id() === $principal
				&& false === Free_Library_Transaction_State::is_active( $original )
				&& $original_suppression === $original->suppress_errors,
				'TOC-contribution controller call changed its driver, principal, transaction, or native suppression state: ' . $label
			);
			filecmd_assert( array() === $writes, 'TOC-contribution controller call attempted a write, DDL, transaction control, or SET: ' . $label );
			return array(
				'response'   => $response,
				'queries'    => $queries,
				'diagnostic' => $diagnostic,
			);
		};
		$controller             = new Free_Library_REST_Authors_Controller();
		$metadata_service       = new Free_Library_Version_TOC_Service();
		$metadata_loader        = new ReflectionMethod( $metadata_service, 'load_authors_by_ids' );
		$metadata_sql           = $original->prepare( 'SELECT id, name, slug FROM %i WHERE id IN (%d) ORDER BY id ASC', $authors, $author_id );
		$metadata_error_sql     = $original->prepare( 'SELECT %i FROM %i', 'fl_toc_author_metadata_missing_probe', $authors );
		$metadata_absence_sql   = $original->prepare( 'SELECT id, name, slug FROM %i WHERE id = -1', $authors );
		$metadata_tree          = $metadata_service->canonicalize_entries(
			array(
				array(
					'label'        => 'Retained printed credit',
					'contributors' => array(
						array(
							'name'      => 'Printed name',
							'role'      => 'author',
							'author_id' => $author_id,
						),
					),
					'target'       => array(
						'type' => 'pdf',
						'page' => 1,
					),
				),
			)
		);
		filecmd_assert( is_string( $metadata_sql ) && is_string( $metadata_error_sql ) && is_string( $metadata_absence_sql ) && is_array( $metadata_tree ), 'Native TOC-author metadata inputs could not be prepared.' );
		$metadata_healthy = $run_observed(
			'checked_native_author_metadata',
			$users['admin'],
			static function ( callable $observer ) use ( $metadata_loader, $metadata_service, $author_id ) {
				add_filter( 'query', $observer, 9 );
				try {
					return $metadata_loader->invoke( $metadata_service, array( $author_id ) );
				} finally {
					remove_filter( 'query', $observer, 9 );
				}
			}
		);
		filecmd_assert(
			array(
				$author_id => array(
					'id'   => $author_id,
					'name' => $author_name,
					'slug' => $author_slug,
				),
			) === $metadata_healthy['response']
			&& array( $metadata_sql ) === $metadata_healthy['queries'] && '' === $metadata_healthy['diagnostic'],
			'Native author metadata was not admitted as the exact requested identity and string fields.'
		);
		foreach ( array( 'required', 'optional' ) as $metadata_operation ) {
			foreach ( array( 'native_error', 'refused', 'clean_absence' ) as $metadata_mode ) {
				$metadata_hits   = 0;
				$metadata_case   = $run_observed(
					'author_metadata_' . $metadata_operation . '_' . $metadata_mode,
					$users['admin'],
					static function ( callable $observer ) use ( $original, $metadata_service, $metadata_loader, $metadata_sql, $metadata_error_sql, $metadata_absence_sql, $metadata_tree, $author_id, $metadata_operation, $metadata_mode, &$metadata_hits ) {
						$held           = null;
						$before_queries = null;
						if ( 'refused' === $metadata_mode ) {
							// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed a real matching author row before Core refuses its subsequent query without flushing.
							$seeded = $original->query( $metadata_sql );
							filecmd_assert( 1 === $seeded && 1 === count( $original->last_result ) && (int) $original->last_result[0]->id === $author_id && '' === $original->last_error, 'A matching native author row could not be retained before refusal.' );
							$held           = $original->last_result;
							$before_queries = $original->num_queries;
						}
						$metadata_filter = static function ( string $query ) use ( $observer, $metadata_sql, $metadata_error_sql, $metadata_absence_sql, $metadata_mode, &$metadata_hits ): string {
							$query = $observer( $query );
							if ( $metadata_sql !== $query ) {
								return $query;
							}
							++$metadata_hits;
							return match ( $metadata_mode ) {
								'native_error' => $metadata_error_sql,
								'clean_absence' => $metadata_absence_sql,
								default => '',
							};
						};
						add_filter( 'query', $metadata_filter, 9 );
						try {
							$result = 'required' === $metadata_operation ? $metadata_loader->invoke( $metadata_service, array( $author_id ) ) : $metadata_service->resolve_contributor_metadata( $metadata_tree );
							if ( 'refused' === $metadata_mode ) {
								filecmd_assert( $original->last_result === $held && $original->num_queries === $before_queries && '' === $original->last_error, 'A refused native author query did not preserve its actual retained result and clean diagnostic.' );
							}
							return $result;
						} finally {
							remove_filter( 'query', $metadata_filter, 9 );
						}
					}
				);
				$metadata_result = $metadata_case['response'];
				$metadata_failed = 'clean_absence' !== $metadata_mode;
				filecmd_assert(
					1 === $metadata_hits && array( $metadata_sql ) === $metadata_case['queries']
					&& ( 'native_error' === $metadata_mode ? is_string( $metadata_case['diagnostic'] ) && '' !== $metadata_case['diagnostic'] : '' === $metadata_case['diagnostic'] )
					&& ( 'optional' === $metadata_operation
						? $metadata_tree === $metadata_result
						: ( $metadata_failed
							? $metadata_result instanceof WP_Error && 'toc_author_storage_unavailable' === $metadata_result->get_error_code() && array( 'status' => 503 ) === $metadata_result->get_error_data()
							: array() === $metadata_result ) ),
					'Native metadata failure/absence lost required-read failure or optional unchanged-credit behavior: ' . $metadata_operation . '/' . $metadata_mode
				);
			}
		}

		$admin_view      = $run_observed(
			'admin_view',
			$users['admin'],
			static function ( callable $observer ) use ( $controller, $request_for_context ) {
				$request = $request_for_context( 'view' );
				add_filter( 'query', $observer, 9 );
				try {
					return $controller->get_author( $request );
				} finally {
					remove_filter( 'query', $observer, 9 );
				}
			}
		);
		$admin_view_data = $admin_view['response'] instanceof WP_REST_Response ? $admin_view['response']->get_data() : null;
		filecmd_assert(
			$admin_view['response'] instanceof WP_REST_Response
			&& 200 === $admin_view['response']->get_status()
			&& is_array( $admin_view_data )
			&& ( $admin_view_data['toc_contributions'] ?? null ) === $full_records
			&& is_string( $admin_view['diagnostic'] )
			&& '' === $admin_view['diagnostic'],
			'Admin view did not return all four current verified contribution records.'
		);
		$assert_item_queries( $admin_view['queries'], $selected_item_queries, 'admin_view' );

		$public_records   = array_values(
			array_filter( $full_records, static fn( array $record ): bool => (int) ( $record['item_id'] ?? 0 ) === $public_item )
		);
		$anonymous_view   = $run_observed(
			'anonymous_view',
			0,
			static function ( callable $observer ) use ( $controller, $request_for_context ) {
				$request = $request_for_context( 'view' );
				add_filter( 'query', $observer, 9 );
				try {
					return $controller->get_author( $request );
				} finally {
					remove_filter( 'query', $observer, 9 );
				}
			}
		);
		$anonymous_data   = $anonymous_view['response'] instanceof WP_REST_Response ? $anonymous_view['response']->get_data() : null;
		$anonymous_json   = is_array( $anonymous_data ) ? wp_json_encode( $anonymous_data, JSON_UNESCAPED_SLASHES ) : false;
		$private_record   = $full_records[2] ?? array();
		$private_needles  = array(
			$private_slug,
			$private_locator,
			(string) ( $private_record['item_url'] ?? '' ),
			(string) ( $private_record['toc_entry_id'] ?? '' ),
			(string) ( $private_record['entry_label'] ?? '' ),
		);
		$private_needles  = array_values( array_filter( $private_needles, static fn( string $needle ): bool => '' !== $needle ) );
		$private_redacted = is_string( $anonymous_json );
		foreach ( $private_needles as $needle ) {
			if ( is_string( $anonymous_json ) && str_contains( $anonymous_json, $needle ) ) {
				$private_redacted = false;
			}
		}
		filecmd_assert(
			$anonymous_view['response'] instanceof WP_REST_Response
			&& 200 === $anonymous_view['response']->get_status()
			&& is_array( $anonymous_data )
			&& ( $anonymous_data['toc_contributions'] ?? null ) === $public_records
			&& $private_redacted
			&& is_string( $anonymous_view['diagnostic'] )
			&& '' === $anonymous_view['diagnostic'],
			'Anonymous view did not retain only exact public contribution records or exposed private contribution data.'
		);
		$assert_item_queries( $anonymous_view['queries'], $selected_item_queries, 'anonymous_view' );

		$admin_edit      = $run_observed(
			'admin_edit',
			$users['admin'],
			static function ( callable $observer ) use ( $controller, $request_for_context ) {
				$request = $request_for_context( 'edit' );
				add_filter( 'query', $observer, 9 );
				try {
					return $controller->get_author( $request );
				} finally {
					remove_filter( 'query', $observer, 9 );
				}
			}
		);
		$admin_edit_data = $admin_edit['response'] instanceof WP_REST_Response ? $admin_edit['response']->get_data() : null;
		filecmd_assert(
			$admin_edit['response'] instanceof WP_REST_Response
			&& 200 === $admin_edit['response']->get_status()
			&& is_array( $admin_edit_data )
			&& ( $admin_edit_data['toc_contributions'] ?? null ) === $full_records
			&& is_string( $admin_edit['diagnostic'] )
			&& '' === $admin_edit['diagnostic'],
			'Admin edit did not return all four current verified contribution records.'
		);
		$assert_item_queries( $admin_edit['queries'], $selected_item_queries, 'admin_edit' );

		$fault_families = array(
			'item_metadata'         => array(
				'selector'   => $private_item_query,
				'fault_sql'  => $fault_sql,
				'contexts'   => array( 'view', 'edit' ),
				'item_reads' => $selected_item_queries,
			),
			'author_relations'      => array(
				'selector'   => $relation_query_matches,
				'fault_sql'  => $relation_fault_sql,
				'contexts'   => array( 'service', 'view', 'edit' ),
				'item_reads' => array(),
			),
			'author_schema_table'   => array(
				'selector'   => $relation_schema_sql,
				'fault_sql'  => $relation_fault_sql,
				'contexts'   => array( 'service' ),
				'item_reads' => array(),
			),
			'author_schema_columns' => array(
				'selector'   => $relation_columns_sql,
				'fault_sql'  => $relation_fault_sql,
				'contexts'   => array( 'service' ),
				'item_reads' => array(),
			),
			'private_version'       => array(
				'selector'   => $contribution_versions_query,
				'fault_sql'  => $relation_fault_sql,
				'contexts'   => array( 'service', 'view', 'edit' ),
				'item_reads' => array(),
			),
			'private_toc'           => array(
				'selector'   => $contribution_tocs_query,
				'fault_sql'  => $relation_fault_sql,
				'contexts'   => array( 'service', 'view', 'edit' ),
				'item_reads' => array(),
			),
			'toc_schema_table'      => array(
				'selector'   => $toc_schema_sql,
				'fault_sql'  => $relation_fault_sql,
				'contexts'   => array( 'service' ),
				'item_reads' => array(),
			),
			'toc_schema_columns'    => array(
				'selector'   => $toc_columns_sql,
				'fault_sql'  => $relation_fault_sql,
				'contexts'   => array( 'service' ),
				'item_reads' => array(),
			),
			'toc_schema_index'      => array(
				'selector'   => $toc_index_sql,
				'fault_sql'  => $relation_fault_sql,
				'contexts'   => array( 'service' ),
				'item_reads' => array(),
			),
		);
		foreach ( $fault_families as $family => $case ) {
			foreach ( $case['contexts'] as $context ) {
				$fault_response = null;
				$fault_scope    = 'author_contribution_' . $family . '_' . $context;
				$direct_service = 'service' === $context;
				$error_code     = $direct_service ? 'toc_author_storage_unavailable' : 'db_error';
				$error_status   = $direct_service ? 503 : 500;
				$fault          = $run_observed(
					$fault_scope,
					$users['admin'],
					static function ( callable $observer ) use ( $controller, $request_for_context, $context, $author_id, $case, $fault_scope, $direct_service, $error_code, $error_status, &$fault_response ) {
						filecmd_required_read_fault(
							static function () use ( $controller, $request_for_context, $context, $author_id, $direct_service, $observer, &$fault_response ) {
								// Each fault case is a cold request: the TOC schema probe is
								// memoised per request after a successful read (LIB-R-477),
								// so clear it to make the probe statements run again.
								free_library_schema_readiness_memo_reset();
								add_filter( 'query', $observer, 9 );
								try {
									$fault_response = $direct_service
										? ( new Free_Library_Version_TOC_Service() )->get_published_entries_for_author( $author_id, 50 )
										: $controller->get_author( $request_for_context( $context ) );
									return $fault_response;
								} finally {
									remove_filter( 'query', $observer, 9 );
								}
							},
							$case['selector'],
							$case['fault_sql'],
							$fault_scope,
							1,
							$error_code,
							$error_status
						);
						return $fault_response;
					}
				);
				filecmd_assert(
					$fault_response instanceof WP_Error
					&& $fault['response'] === $fault_response
					&& $error_code === $fault_response->get_error_code()
					&& array( 'status' => $error_status ) === $fault_response->get_error_data()
					&& ( $direct_service ? __( 'The TOC author storage is unavailable.', 'free-library' ) : __( 'The author profile could not be loaded.', 'free-library' ) ) === $fault_response->get_error_message(),
					'Required TOC read changed its finite service/profile error or returned partial data: ' . $fault_scope
				);
				$assert_item_queries( $fault['queries'], $case['item_reads'], $fault_scope );
				$last_query = $fault['queries'][ array_key_last( $fault['queries'] ) ];
				filecmd_assert(
					is_string( $case['selector'] ) ? $last_query === $case['selector'] : $case['selector']( $last_query ),
					'Required TOC read continued after its native failure; immediate diagnostics belong to the shared fault helper: ' . $fault_scope
				);
			}
		}

		// The batched reads lose only the private row: the substitute is the
		// same bounded statement over the surviving public version.
		$absence_cases = array(
			'item'    => array( $private_item_query, $absence_sql, $selected_item_queries, array() ),
			'version' => array( $contribution_versions_query, $public_versions_only_sql, array( $public_item_query ), array( $public_version ) ),
			'toc'     => array( $contribution_tocs_query, $public_tocs_only_sql, array( $public_item_query ), array( $public_version ) ),
		);
		foreach ( $absence_cases as $family => [ $selected_query, $native_absence_query, $expected_item_queries, $surviving_versions ] ) {
			$absence_matches      = 0;
			$absence_replacements = 0;
			$clean_absence        = $run_observed(
				'admin_view_private_clean_absence_' . $family,
				$users['admin'],
				static function ( callable $observer ) use ( $controller, $request_for_context, $selected_query, $native_absence_query, &$absence_matches, &$absence_replacements ) {
					$request              = $request_for_context( 'view' );
					$replace_private_read = static function ( $query ) use ( $observer, $selected_query, $native_absence_query, &$absence_matches, &$absence_replacements ) {
						$query = $observer( $query );
						if ( $query === $selected_query ) {
							++$absence_matches;
							if ( 1 === $absence_matches ) {
								++$absence_replacements;
								return $native_absence_query;
							}
						}
						return $query;
					};
					add_filter( 'query', $replace_private_read, 9 );
					try {
						return $controller->get_author( $request );
					} finally {
						remove_filter( 'query', $replace_private_read, 9 );
					}
				}
			);
			$clean_absence_data   = $clean_absence['response'] instanceof WP_REST_Response ? $clean_absence['response']->get_data() : null;
			filecmd_assert(
				$clean_absence['response'] instanceof WP_REST_Response
				&& 200 === $clean_absence['response']->get_status()
				&& is_array( $clean_absence_data )
				&& ( $clean_absence_data['toc_contributions'] ?? null ) === $public_records
				&& 1 === $absence_matches
				&& 1 === $absence_replacements
				&& is_string( $clean_absence['diagnostic'] )
				&& '' === $clean_absence['diagnostic'],
				'Clean missing private contribution input did not preserve the exact public-only response: ' . $family
			);
			$assert_item_queries( $clean_absence['queries'], $expected_item_queries, 'admin_view_private_absence_' . $family );
			$surviving_rows = $original->get_results( $native_absence_query, ARRAY_A );
			filecmd_assert( is_array( $surviving_rows ) && '' === (string) $original->last_error && $surviving_versions === array_map( static fn( array $row ): int => (int) $row[ 'toc' === $family ? 'version_id' : 'id' ], $surviving_rows ), 'Valid native missing contribution input did not return only its surviving rows: ' . $family );
		}
		$refusal_queries = array(
			'author_schema' => $relation_schema_sql,
			'toc_index'     => $toc_index_sql,
			'version'       => $contribution_versions_query,
			'toc_row'       => $contribution_tocs_query,
		);
		foreach ( $refusal_queries as $family => $selected_query ) {
			$schema_refusals = 0;
			$schema_refusal  = $run_observed(
				'refused_query_retains_old_result_' . $family,
				$users['admin'],
				static function ( callable $observer ) use ( $original, $relations_table, $selected_query, $author_id, $family, &$schema_refusals ) {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Establish truthy native metadata before the selected Core query-filter refusal.
					$seeded = $original->query( $original->prepare( 'SELECT %s AS retained_schema_table', $relations_table ) );
					filecmd_assert( 1 === $seeded && 1 === count( $original->last_result ) && $relations_table === $original->last_result[0]->retained_schema_table && '' === $original->last_error, 'Native retained-result seed is unavailable.' );
					$held           = null;
					$before_queries = null;
					$refuse_probe   = static function ( string $query ) use ( $original, $observer, $selected_query, &$schema_refusals, &$held, &$before_queries ): string {
						$query = $observer( $query );
						if ( $query === $selected_query ) {
							++$schema_refusals;
							$held           = $original->last_result;
							$before_queries = $original->num_queries;
							return '';
						}
						return $query;
					};
					// Cold request: clear the memoised TOC schema probe (LIB-R-477).
					free_library_schema_readiness_memo_reset();
					add_filter( 'query', $refuse_probe, 9 );
					try {
						$result = ( new Free_Library_Version_TOC_Service() )->get_published_entries_for_author( $author_id, 50 );
						filecmd_assert(
							$result instanceof WP_Error
							&& 'toc_author_storage_unavailable' === $result->get_error_code()
							&& array( 'status' => 503 ) === $result->get_error_data()
							&& 1 === $schema_refusals
							&& is_array( $held )
							&& ( ! in_array( $family, array( 'author_schema', 'toc_index' ), true ) || count( $held ) > 0 )
							&& $original->num_queries === $before_queries
							&& $original->last_result === $held
							&& '' === $original->last_error,
							'Refused query checkpoint: ' . $family . ' ' . wp_json_encode(
								array(
									'error'            => $result instanceof WP_Error ? $result->get_error_code() : 'not_error',
									'status'           => $result instanceof WP_Error ? $result->get_error_data() : null,
									'matches'          => $schema_refusals,
									'held_count'       => is_array( $held ) ? count( $held ) : null,
									'no_later_queries' => $original->num_queries === $before_queries,
									'retained'         => $original->last_result === $held,
									'clean_diagnostic' => '' === $original->last_error,
								)
							)
						);
						return $result;
					} finally {
						remove_filter( 'query', $refuse_probe, 9 );
					}
				}
			);
			$assert_item_queries( $schema_refusal['queries'], array(), 'refused_query_retains_old_result_' . $family );
		}

		$schema_absence_matches = 0;
		$schema_absence         = $run_observed(
			'clean_optional_author_schema_absence',
			$users['admin'],
			static function ( callable $observer ) use ( $controller, $request_for_context, $relation_schema_sql, $relation_absence_sql, &$schema_absence_matches ) {
				$replace_probe = static function ( string $query ) use ( $observer, $relation_schema_sql, $relation_absence_sql, &$schema_absence_matches ): string {
					$query = $observer( $query );
					if ( $query === $relation_schema_sql ) {
						++$schema_absence_matches;
						return $relation_absence_sql;
					}
					return $query;
				};
				add_filter( 'query', $replace_probe, 9 );
				try {
					return $controller->get_author( $request_for_context( 'view' ) );
				} finally {
					remove_filter( 'query', $replace_probe, 9 );
				}
			}
		);
		$schema_absence_data    = $schema_absence['response'] instanceof WP_REST_Response ? $schema_absence['response']->get_data() : null;
		filecmd_assert(
			$schema_absence['response'] instanceof WP_REST_Response
			&& 200 === $schema_absence['response']->get_status()
			&& is_array( $schema_absence_data )
			&& array() === ( $schema_absence_data['toc_contributions'] ?? null )
			&& 1 === $schema_absence_matches
			&& '' === $schema_absence['diagnostic'],
			'Clean optional TOC-author storage absence must remain an empty contribution projection.'
		);
		$assert_item_queries( $schema_absence['queries'], array(), 'clean_optional_author_schema_absence' );

		$optional_state = $run_observed(
			'optional_public_state_control',
			$users['admin'],
			static function ( callable $observer ) use ( $private_version ) {
				add_filter( 'query', $observer, 9 );
				try {
					return ( new Free_Library_Version_TOC_Service() )->public_state( $private_version );
				} finally {
					remove_filter( 'query', $observer, 9 );
				}
			}
		);
		filecmd_assert(
			is_array( $optional_state['response'] )
			&& 'published' === ( $optional_state['response']['state'] ?? null )
			&& ( $optional_state['response']['version_id'] ?? null ) === $private_version
			&& 2 === count( $optional_state['response']['entries'] ?? array() )
			&& '' === $optional_state['diagnostic'],
			'The optional public-state control must reach the real allowed private publication.'
		);
		foreach ( array(
			'version' => $private_version_query,
			'item'    => $private_item_query,
			'toc'     => $private_toc_query,
		) as $family => $selected_query ) {
			$optional_fault_hits = 0;
			$optional_fault      = $run_observed(
				'optional_public_state_native_failure_' . $family,
				$users['admin'],
				static function ( callable $observer ) use ( $private_version, $selected_query, $relation_fault_sql, &$optional_fault_hits ) {
					$replace_query = static function ( string $query ) use ( $observer, $selected_query, $relation_fault_sql, &$optional_fault_hits ): string {
						$query = $observer( $query );
						if ( $query === $selected_query ) {
							++$optional_fault_hits;
							return $relation_fault_sql;
						}
						return $query;
					};
					add_filter( 'query', $replace_query, 9 );
					try {
						return ( new Free_Library_Version_TOC_Service() )->public_state( $private_version );
					} finally {
						remove_filter( 'query', $replace_query, 9 );
					}
				}
			);
			filecmd_assert(
				array(
					'version_id'       => $private_version,
					'state'            => 'empty',
					'content_revision' => 0,
					'entries'          => array(),
					'source_kind'      => '',
					'published_at'     => null,
				) === $optional_fault['response']
				&& 1 === $optional_fault_hits
				&& is_string( $optional_fault['diagnostic'] ) && '' !== $optional_fault['diagnostic']
				&& $selected_query === $optional_fault['queries'][ array_key_last( $optional_fault['queries'] ) ],
				'Optional public navigation must stop at its native failure and preserve the exact empty-state contract: ' . $family
			);
		}

		$authority_handoff = $run_observed(
			'projection_authority_native_diagnostic',
			$users['admin'],
			static function ( callable $observer ) use ( $original, $private_version, $relation_fault_sql ) {
				$navigation = new Free_Library_Version_Navigation_Service();
				$fence      = new ReflectionMethod( $navigation, 'projection_owner_is_current' );
				$principal  = get_current_user_id();
				filecmd_assert( true === $fence->invoke( $navigation, $original, $principal ), 'Native projection-owner control is unavailable.' );
				add_filter( 'query', $observer, 9 );
				try {
					// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared,WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- The same prepared read-only fault proves the live guard before a later native read clears its diagnostic.
					$failed = $original->query( $relation_fault_sql );
					filecmd_assert( false === $failed && '' !== $original->last_error && false === $fence->invoke( $navigation, $original, $principal ), 'An actual native SQL error must fail the projection-owner fence immediately.' );
					$fresh = ( new Free_Library_Version_TOC_Service() )->get_version_record( $private_version );
					filecmd_assert( $fresh instanceof stdClass && (int) $fresh->id === $private_version && '' === $original->last_error && true === $fence->invoke( $navigation, $original, $principal ), 'A subsequent valid native read clears the diagnostic, so authority must be fenced before it.' );
					return true;
				} finally {
					remove_filter( 'query', $observer, 9 );
				}
			}
		);
		filecmd_assert( true === $authority_handoff['response'] && '' === $authority_handoff['diagnostic'], 'Native projection diagnostic handoff did not preserve its exact read-only contract.' );

		$directory_request = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
		$directory_request->set_param( 'search', $token );
		$directory_request->set_param( 'page', 1 );
		$directory_request->set_param( 'per_page', 5 );
		$directory_request->set_param( 'context', 'directory' );
		$directory      = $run_observed(
			'directory_collection',
			$users['admin'],
			static function ( callable $observer ) use ( $controller, $directory_request ) {
				add_filter( 'query', $observer, 9 );
				try {
					return $controller->get_authors( $directory_request );
				} finally {
					remove_filter( 'query', $observer, 9 );
				}
			}
		);
		$directory_data = $directory['response'] instanceof WP_REST_Response ? $directory['response']->get_data() : null;
		filecmd_assert(
			$directory['response'] instanceof WP_REST_Response
			&& 200 === $directory['response']->get_status()
			&& is_array( $directory_data )
			&& 1 === count( $directory_data )
			&& (int) ( $directory_data[0]['id'] ?? 0 ) === $author_id
			&& ! array_key_exists( 'toc_contributions', $directory_data[0] )
			&& ! array_key_exists( 'aliases', $directory_data[0] )
			&& is_string( $directory['diagnostic'] )
			&& '' === $directory['diagnostic'],
			'Directory collection expanded contribution or alias data instead of retaining its existing projection.'
		);
		$assert_item_queries( $directory['queries'], array(), 'directory_collection' );
		$measurements = array(
			'current_source_four_entries'    => true,
			'admin_view_all'                 => true,
			'anonymous_public_only'          => true,
			'admin_edit_all'                 => true,
			'view_private_native_error'      => true,
			'required_relation_native_error' => true,
			'required_schema_native_errors'  => true,
			'version_toc_native_errors'      => true,
			'version_toc_clean_absence'      => true,
			'version_toc_refused_queries'    => true,
			'optional_public_state_faults'   => true,
			'projection_native_diagnostic'   => true,
			'checked_author_metadata'        => true,
			'author_metadata_native_errors'  => true,
			'author_metadata_query_refusal'  => true,
			'optional_metadata_fallback'     => true,
			'optional_author_schema_absence' => true,
			'retained_schema_result_refused' => true,
			'edit_private_native_error'      => true,
			'private_clean_native_absence'   => true,
			'directory_not_expanded'         => true,
			'exact_native_read_only'         => true,
			'owned_cleanup_restored'         => true,
		);
	} finally {
		filecmd_bind_author_database( $original );
		wp_set_current_user( $previous_user );
		try {
			if ( $has_before_seed ) {
				$before_cleanup = $native_census( $original );
				$cleanup_rows   = array(
					'version_toc_authors'       => array( 'version_id', $owned['item_versions'] ),
					'version_tocs'              => array( 'version_id', $owned['item_versions'] ),
					'item_versions'             => array( 'id', $owned['item_versions'] ),
					'item_author_relationships' => array( 'id', $owned['item_author_relationships'] ),
					'term_relationships'        => array( 'item_id', $owned['items'] ),
					'author_aliases'            => array( 'id', $owned['author_aliases'] ),
					'items'                     => array( 'id', $owned['items'] ),
					'authors'                   => array( 'id', $owned['authors'] ),
				);
				foreach ( $cleanup_rows as $logical => $selection ) {
					list( $column, $ids ) = $selection;
					foreach ( array_values( array_unique( $ids ) ) as $id ) {
						$expected_count = count(
							array_filter(
								$before_cleanup['tables'][ $logical ],
								static fn( array $row ): bool => (int) ( $row[ $column ] ?? 0 ) === (int) $id
							)
						);
						$deleted        = $original->delete( $tables[ $logical ], array( $column => (int) $id ), array( '%d' ) );
						filecmd_assert( is_int( $deleted ) && $deleted === $expected_count && '' === (string) $original->last_error, 'Exact owned TOC-contribution cleanup count changed: ' . $logical );
					}
				}
				foreach ( $owned['version_toc_authors'] as $id ) {
					filecmd_assert( 0 === $count_rows( $original, $tables['version_toc_authors'], 'id', $id ), 'A tracked owned TOC-author ID survived cleanup.' );
				}
				foreach ( array( 'authors', 'items', 'item_versions', 'item_author_relationships' ) as $logical ) {
					foreach ( $owned[ $logical ] as $id ) {
						filecmd_assert( 0 === $count_rows( $original, $tables[ $logical ], 'id', $id ), 'A tracked owned row survived cleanup: ' . $logical );
					}
				}
				foreach ( $owned['item_versions'] as $version_id ) {
					filecmd_assert( 0 === $count_rows( $original, $tables['version_tocs'], 'version_id', $version_id ), 'An owned TOC row survived cleanup.' );
					filecmd_assert( 0 === $count_rows( $original, $tables['version_toc_authors'], 'version_id', $version_id ), 'An owned TOC-author row survived cleanup.' );
				}
				$after_cleanup = $native_census( $original );
				filecmd_assert( $after_cleanup === $before_seed, 'Owned TOC-contribution cleanup did not restore the complete nine-table pre-seed census.' );
			}
		} finally {
			filecmd_bind_author_database( $original );
			$original->suppress_errors( $original_suppression );
			wp_set_current_user( $previous_user );
		}
	}
	return $measurements;
}

/**
 * Reuse the native author-boundary observer on an independent connection.
 *
 * @param wpdb $original Original disposable database used for its prefix.
 * @return wpdb Native driver with bounded operation-only query observation.
 */
function filecmd_author_boundary_driver( wpdb $original ): wpdb {
	$driver = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
		/**
		 * Observe only the operation, excluding fixture setup and cleanup.
		 *
		 * @var bool
		 */
		public bool $alias_armed = false;

		/**
		 * Exact alias read selected for immediate native failure observation.
		 *
		 * @var string
		 */
		public string $alias_sql = '';

		/**
		 * Native query acknowledgements and diagnostics; never emitted.
		 *
		 * @var array
		 */
		public array $alias_events = array();

		/**
		 * Record the real parent query result before rollback clears errors.
		 *
		 * @param string $query Actual query before the selected WordPress filter.
		 * @return int|bool Native wpdb acknowledgement.
		 */
		public function query( $query ) {
			$result = parent::query( $query );
			if ( $this->alias_armed ) {
				$this->alias_events[] = array(
					'query'      => $query,
					'result'     => $result,
					'diagnostic' => $this->last_error,
				);
			}
			return $result;
		}
	};
	$driver->set_prefix( $original->prefix );
	filecmd_assert( DB_NAME === $driver->get_var( 'SELECT DATABASE()' ) && false === Free_Library_Transaction_State::is_active( $driver ), 'Author deletion observer did not connect to the idle disposable database.' );
	return $driver;
}

/**
 * Rehearse alias-aware deletion without controlling a replacement or caller.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,array> Finite native observations, without SQL diagnostics.
 */
function filecmd_author_delete_alias_cases( array $users ): array {
	global $wpdb;

	$original = $wpdb;
	filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $original ), 'Author deletion requires its idle disposable database.' );
	$authors       = filecmd_table( 'authors' );
	$aliases       = filecmd_table( 'author_aliases' );
	$identifiers   = filecmd_table( 'author_identifiers' );
	$addresses     = filecmd_table( 'author_addresses' );
	$lookups       = filecmd_table( 'author_lookups' );
	$people        = array();
	$owned         = array(
		$authors => array(),
		$aliases => array(),
	);
	$actor         = null;
	$replacement   = null;
	$query_filter  = null;
	$cache_filter  = null;
	$previous_user = get_current_user_id();
	$cache_before  = filecmd_author_boundary_image( $original )['options']['free_library_public_cache_version'];
	$cache_found   = false;
	$cache_value   = wp_cache_get( 'last_changed', free_library_public_cache_group(), false, $cache_found );
	$cases         = array();

	$whole_controls = static fn( array $events ): array => array_values( array_filter( $events, static fn( array $event ): bool => 1 === preg_match( '/\A\s*(?:START|BEGIN|COMMIT|ROLLBACK)\b/i', $event['query'] ) ) );
	$mutations      = static fn( array $events ): array => array_values( array_filter( $events, static fn( array $event ): bool => 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|SET)\b/i', $event['query'] ) ) );
	// The person's identifiers, former addresses and what was looked up about them, which a deletion also removes.
	$kept = static function ( wpdb $driver, int $author_id ) use ( $identifiers, $addresses, $lookups ): array {
		$rows = array( 'identifiers' => $driver->get_results( $driver->prepare( 'SELECT scheme, value FROM %i WHERE author_id = %d ORDER BY scheme ASC', $identifiers, $author_id ), ARRAY_A ) );
		filecmd_assert( is_array( $rows['identifiers'] ) && '' === $driver->last_error, 'Native identifier image is unavailable.' );
		$rows['addresses'] = $driver->get_col( $driver->prepare( 'SELECT slug FROM %i WHERE author_id = %d ORDER BY slug ASC', $addresses, $author_id ) );
		filecmd_assert( '' === $driver->last_error, 'Native former address image is unavailable.' );
		$rows['lookups'] = $driver->get_col( $driver->prepare( 'SELECT state FROM %i WHERE author_id = %d', $lookups, $author_id ) );
		filecmd_assert( '' === $driver->last_error, 'Native lookup image is unavailable.' );
		return $rows;
	};
	try {
		wp_set_current_user( $users['admin'] );
		$controller = new Free_Library_REST_Authors_Controller();
		$token      = bin2hex( random_bytes( 8 ) );
		foreach ( array( 'native_alias_error', 'replacement_driver', 'start_replacement_driver', 'caller_transaction', 'child_delete_error', 'remaining_count_error', 'cache_ack_failure', 'healthy' ) as $point ) {
			$replacement_case     = in_array( $point, array( 'replacement_driver', 'start_replacement_driver' ), true );
			$expected_alias_reads = 'start_replacement_driver' === $point ? 0 : 1;
			$name                 = 'Native Alias Delete ' . $point . ' ' . $token;
			filecmd_assert(
				1 === $original->insert(
					$authors,
					array(
						'name'          => $name,
						'slug'          => sanitize_title( $name ),
						'author_type'   => 'custom',
						'entity_type'   => 'person',
						'is_structured' => 0,
						'date_created'  => '2026-10-20 00:00:00',
						'date_modified' => '2026-10-20 00:00:00',
					)
				) && '' === $original->last_error,
				'Author deletion seed failed.'
			);
			$author_id           = (int) $original->insert_id;
			$owned[ $authors ][] = $author_id;
			$alias_name          = 'Opaque former name ' . $point . ' ' . $token;
			$alias_type          = 'native-former-v9';
			filecmd_assert(
				1 === $original->insert(
					$aliases,
					array(
						'author_id'  => $author_id,
						'alias_name' => $alias_name,
						'type'       => $alias_type,
					)
				) && '' === $original->last_error,
				'Author deletion alias seed failed.'
			);
			$alias_id            = (int) $original->insert_id;
			$owned[ $aliases ][] = $alias_id;
			$people[]            = $author_id;
			$former_slug         = 'former-' . $author_id . '-' . $token;
			filecmd_assert(
				1 === $original->insert(
					$identifiers,
					array(
						'author_id'    => $author_id,
						'scheme'       => 'viaf',
						'value'        => (string) $author_id,
						'date_created' => '2026-10-20 00:00:00',
					)
				) && 1 === $original->insert(
					$addresses,
					array(
						'slug'         => $former_slug,
						'author_id'    => $author_id,
						'date_created' => '2026-10-20 00:00:00',
					)
				) && 1 === $original->insert(
					$lookups,
					array(
						'author_id' => $author_id,
						'state'     => 'none',
						'looked_at' => '2026-10-20 00:00:00',
					)
				) && '' === $original->last_error,
				'Author deletion identifier, former address and lookup seed failed.'
			);
			$kept_before         = $kept( $original, $author_id );
			$witness_name        = 'fl_native_delete_' . $point . '_' . $token;
			$cache_baseline      = 'native-delete-cache-' . $point . '-' . $token;
			if ( 'cache_ack_failure' === $point ) {
				filecmd_assert( true === update_option( 'free_library_public_cache_version', $cache_baseline, false ) && true === wp_cache_set( 'last_changed', $cache_baseline, free_library_public_cache_group() ), 'Author deletion cache baseline is unavailable.' );
			}
			$before = filecmd_author_boundary_image( $original, array( $witness_name ) );
			filecmd_assert( null === $before['options'][ $witness_name ], 'Author deletion witness was not absent before its owned transaction.' );
			$actor               = filecmd_author_boundary_driver( $original );
			$actor->alias_sql    = $actor->prepare( 'SELECT alias_name as name, type FROM %i WHERE author_id = %d', $aliases, $author_id );
			$actor_connection    = $actor->get_var( 'SELECT CONNECTION_ID()' );
			$original_connection = $original->get_var( 'SELECT CONNECTION_ID()' );
			filecmd_assert( is_numeric( $actor_connection ) && is_numeric( $original_connection ) && $actor_connection !== $original_connection, 'Author deletion actor must use its independent real connection.' );
			$fault_sql            = 'child_delete_error' === $point
				? $actor->prepare( 'DELETE FROM %i WHERE %i = %d', $aliases, 'fl_author_delete_alias_missing_probe', $author_id )
				: $actor->prepare( 'SELECT %i FROM %i', 'fl_author_delete_alias_missing_probe', $aliases );
			$matches              = 0;
			$start_swaps          = 0;
			$replacement_controls = array();
			$witness_before       = null;
			if ( $replacement_case || 'caller_transaction' === $point ) {
				if ( $replacement_case ) {
					$replacement            = filecmd_author_boundary_driver( $original );
					$replacement_connection = $replacement->get_var( 'SELECT CONNECTION_ID()' );
					filecmd_assert( is_numeric( $replacement_connection ) && $replacement_connection !== $actor_connection && $replacement_connection !== $original_connection, 'Author deletion replacement must use another real connection.' );
				}
				$caller = $replacement_case ? $replacement : $actor;
				filecmd_assert(
					0 === $caller->query( 'START TRANSACTION' ) && 1 === $caller->insert(
						$caller->options,
						array(
							'option_name'  => $witness_name,
							'option_value' => 'uncommitted caller ' . $token,
							'autoload'     => 'off',
						),
						array( '%s', '%s', '%s' )
					) && true === Free_Library_Transaction_State::is_active( $caller ),
					'Author deletion caller transaction witness could not be established.'
				);
				$witness_before = filecmd_author_boundary_image( $caller, array( $witness_name ) )['options'][ $witness_name ];
				filecmd_assert( is_array( $witness_before ) && 'uncommitted caller ' . $token === $witness_before['option_value'] && filecmd_author_boundary_image( $original, array( $witness_name ) ) === $before, 'Author deletion caller witness was not isolated from the independent observer.' );
			}
			$remaining_sql      = $actor->prepare( 'SELECT COUNT(*) FROM %i WHERE author_id = %d', $aliases, $author_id );
			$child_boundary     = '/\A\s*DELETE\s+FROM\s+[`]?' . preg_quote( $aliases, '/' ) . '[`]?(?=\s|$)/i';
			$selected_fault_sql = '';
			$fault_matches      = 0;
			$query_filter       = static function ( string $query ) use ( $point, $actor, $replacement, $fault_sql, $remaining_sql, $child_boundary, &$matches, &$start_swaps, &$fault_matches, &$selected_fault_sql ): string {
				if ( 'start_replacement_driver' === $point && 'START TRANSACTION' === $query && ( $GLOBALS['wpdb'] ?? null ) === $actor ) {
					++$start_swaps;
					filecmd_bind_author_database( $replacement );
				}
				if ( ( $GLOBALS['wpdb'] ?? null ) === $actor && ( ( 'child_delete_error' === $point && 1 === preg_match( $child_boundary, $query ) ) || ( 'remaining_count_error' === $point && $remaining_sql === $query ) ) ) {
					++$fault_matches;
					if ( 1 === $fault_matches ) {
						$selected_fault_sql = $query;
						return $fault_sql;
					}
				}
				if ( $query === $actor->alias_sql && ( $GLOBALS['wpdb'] ?? null ) === $actor ) {
					++$matches;
					if ( 1 === $matches && 'native_alias_error' === $point ) {
						return $fault_sql;
					}
					if ( 1 === $matches && 'replacement_driver' === $point ) {
						filecmd_bind_author_database( $replacement );
					}
				}
				return $query;
			};
			$cache_attempts     = 0;
			$cache_token        = null;
			if ( 'cache_ack_failure' === $point ) {
				$cache_filter = static function ( $value, $old ) use ( $actor, $cache_baseline, &$cache_attempts, &$cache_token ) {
					++$cache_attempts;
					filecmd_assert( ( $GLOBALS['wpdb'] ?? null ) === $actor && false === Free_Library_Transaction_State::is_active( $actor ) && $cache_baseline === $old && is_string( $value ) && 1 === preg_match( '/\A[a-f0-9]{32}\z/', $value ), 'Author deletion cache completion lost its fresh token or idle captured owner.' );
					$cache_token = $value;
					return $old;
				};
				add_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX, 2 );
			}
			$request = new WP_REST_Request( 'DELETE', '/free-library/v1/authors' );
			$request->set_url_params( array( 'slug' => sanitize_title( $name ) ) );
			$prior_suppression = $actor->suppress_errors( true );
			$query_start       = $actor->num_queries;
			$started           = hrtime( true );
			add_filter( 'query', $query_filter, PHP_INT_MAX );
			filecmd_bind_author_database( $actor );
			$actor->alias_armed = true;
			if ( $replacement instanceof wpdb ) {
				$replacement->alias_armed = true;
			}
			try {
				$response = $controller->delete_author( $request );
				$current  = $GLOBALS['wpdb'];
			} finally {
				$elapsed_ms         = ( hrtime( true ) - $started ) / 1000000;
				$observed_queries   = $actor->num_queries - $query_start;
				$actor->alias_armed = false;
				if ( $replacement instanceof wpdb ) {
					$replacement->alias_armed = false;
					$replacement_controls     = $whole_controls( $replacement->alias_events );
				}
				remove_filter( 'query', $query_filter, PHP_INT_MAX );
				$query_filter = null;
				if ( is_callable( $cache_filter ) ) {
					remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX );
					$cache_filter = null;
				}
				$actor->suppress_errors( $prior_suppression );
				filecmd_bind_author_database( $original );
			}
			filecmd_assert( $actor->suppress_errors === $prior_suppression && $actor_connection === $actor->get_var( 'SELECT CONNECTION_ID()' ), 'Author deletion changed suppression or the actor connection.' );
			$controls     = $whole_controls( $actor->alias_events );
			$alias_events = array_values( array_filter( $actor->alias_events, static fn( array $event ): bool => $actor->alias_sql === $event['query'] ) );
			$after        = filecmd_author_boundary_image( $original, array( $witness_name ) );
			$kept_expected = in_array( $point, array( 'healthy', 'cache_ack_failure' ), true ) ? array(
				'identifiers' => array(),
				'addresses'   => array(),
				'lookups'     => array(),
			) : $kept_before;
			filecmd_assert( $kept( $original, $author_id ) === $kept_expected, 'Author deletion did not remove, or a refusal did not keep, the identifiers, former addresses and lookup: ' . $point );
			if ( in_array( $point, array( 'healthy', 'cache_ack_failure' ), true ) ) {
				if ( 'cache_ack_failure' === $point ) {
					filecmd_assert(
						$response instanceof WP_Error && 'rest_author_delete_completion_incomplete' === $response->get_error_code() && array(
							'status'         => 500,
							'author_deleted' => true,
							'author_id'      => $author_id,
							'author_slug'    => sanitize_title( $name ),
						) === $response->get_error_data(),
						'Committed author deletion lost its exact incomplete-completion identity.'
					);
				} else {
					$data = $response instanceof WP_REST_Response ? $response->get_data() : null;
					filecmd_assert(
						$response instanceof WP_REST_Response && 200 === $response->get_status() && is_array( $data ) && $author_id === (int) $data['id'] && array(
							array(
								'name' => $alias_name,
								'type' => $alias_type,
							),
						) === array_map(
							'get_object_vars',
							$data['aliases'] ?? array()
						),
						'Healthy author deletion did not return its exact aliases.'
					);
				}
				$expected                       = $before;
				$expected['tables'][ $authors ] = array_values( array_filter( $expected['tables'][ $authors ], static fn( array $row ): bool => $author_id !== (int) $row['id'] ) );
				$expected['tables'][ $aliases ] = array_values( array_filter( $expected['tables'][ $aliases ], static fn( array $row ): bool => $author_id !== (int) $row['author_id'] ) );
				if ( 'healthy' === $point ) {
					$expected['options'] = $after['options'];
					filecmd_assert( $after['options']['free_library_public_cache_version'] !== $before['options']['free_library_public_cache_version'], 'Healthy author deletion failed its cache invalidation.' );
				} else {
					$cache_observed = wp_cache_get( 'last_changed', free_library_public_cache_group() );
					$write_events   = $mutations( $actor->alias_events );
					$commit_index   = array_search( 'COMMIT AND NO CHAIN NO RELEASE', array_column( $actor->alias_events, 'query' ), true );
					filecmd_assert( 1 === $cache_attempts && is_string( $cache_token ) && $cache_token === $cache_observed && $cache_baseline !== $cache_observed && 6 === count( $write_events ) && 1 === preg_match( $child_boundary, $write_events[0]['query'] ) && 1 === $write_events[0]['result'] && 1 === preg_match( '/\A\s*DELETE\s+FROM\s+[`]?' . preg_quote( $identifiers, '/' ) . '[`]?(?=\s|$)/i', $write_events[1]['query'] ) && 1 === $write_events[1]['result'] && 1 === preg_match( '/\A\s*DELETE\s+FROM\s+[`]?' . preg_quote( $addresses, '/' ) . '[`]?(?=\s|$)/i', $write_events[2]['query'] ) && 1 === $write_events[2]['result'] && 1 === preg_match( '/\A\s*DELETE\s+FROM\s+[`]?' . preg_quote( $lookups, '/' ) . '[`]?(?=\s|$)/i', $write_events[3]['query'] ) && 1 === $write_events[3]['result'] && 1 === preg_match( '/\A\s*DELETE\s+FROM\s+[`]?' . preg_quote( $authors, '/' ) . '[`]?(?=\s|$)/i', $write_events[4]['query'] ) && 1 === $write_events[4]['result'] && 1 === preg_match( '/\A\s*DELETE\s+FROM\s+[`]?' . preg_quote( filecmd_table( 'item_author_relationships' ), '/' ) . '[`]?(?=\s|$)/i', $write_events[5]['query'] ) && 0 === $write_events[5]['result'] && false !== $commit_index && array() === $mutations( array_slice( $actor->alias_events, $commit_index + 1 ) ), 'Incomplete author deletion repeated mutation, lost its known partial cache effect or wrote after its confirmed commit.' );
				}
				filecmd_assert( $after === $expected && filecmd_author_boundary_image( $actor, array( $witness_name ) ) === $expected && null === $after['options'][ $witness_name ], 'Committed author deletion changed unexpected author-boundary rows or cache options.' );
				$owned[ $authors ] = array_values( array_diff( $owned[ $authors ], array( $author_id ) ) );
				$owned[ $aliases ] = array_values( array_diff( $owned[ $aliases ], array( $alias_id ) ) );
				filecmd_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === array_column( $controls, 'query' ) && array( 0, 0 ) === array_column( $controls, 'result' ) && 1 === $matches && 1 === count( $alias_events ) && '' === $alias_events[0]['diagnostic'], 'Healthy deletion did not preserve one alias read and acknowledged owned controls.' );
			} else {
				filecmd_assert( $after === $before, 'Refused author deletion changed its full table census, cache option or independent witness image: ' . $point );
				$child_fault    = in_array( $point, array( 'child_delete_error', 'remaining_count_error' ), true );
				$write_events   = $mutations( $actor->alias_events );
				$failure_events = array_values( array_filter( $actor->alias_events, static fn( array $event ): bool => $selected_fault_sql === $event['query'] ) );
				if ( $child_fault ) {
					filecmd_assert( 1 === $fault_matches && 1 === count( $failure_events ) && false === $failure_events[0]['result'] && '' !== $failure_events[0]['diagnostic'] && 1 === count( $write_events ) && 1 === preg_match( $child_boundary, $write_events[0]['query'] ) && ( 'child_delete_error' === $point ? false : 1 ) === $write_events[0]['result'], 'Native child deletion failure reached unexpected DML or did not observe its actual SQL refusal.' );
					filecmd_required_read_error( $response, $selected_fault_sql, $fault_sql, $failure_events[0]['diagnostic'], 'author_delete_' . $point, 'rest_author_delete_failed' );
				} else {
					filecmd_assert( array() === $write_events, 'Refused author deletion reached DML, DDL or session mutation: ' . $point );
				}
				if ( 'native_alias_error' === $point ) {
					filecmd_assert( 1 === $matches && 1 === count( $alias_events ) && false === $alias_events[0]['result'] && '' !== $alias_events[0]['diagnostic'], 'Author deletion did not reach exactly one actual native alias failure.' );
					filecmd_required_read_error( $response, $actor->alias_sql, $fault_sql, $alias_events[0]['diagnostic'], 'author_delete_aliases' );
				} elseif ( ! $child_fault ) {
					filecmd_assert( $response instanceof WP_Error && 'rest_author_delete_failed' === $response->get_error_code() && array( 'status' => 500 ) === $response->get_error_data() && ( in_array( $point, array( 'caller_transaction', 'start_replacement_driver' ), true ) ? 'The author deletion transaction could not be started.' : 'The author could not be deleted.' ) === $response->get_error_message(), 'Author deletion lost its fixed caller/replacement refusal: ' . $point );
				}
				if ( 'caller_transaction' === $point ) {
					filecmd_assert( array() === $controls && 0 === $matches && array() === $alias_events && $current === $actor, 'Inherited caller transaction reached aliases or whole-transaction controls.' );
				} else {
					filecmd_assert( $expected_alias_reads === $matches && count( $alias_events ) === $expected_alias_reads && array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === array_column( $controls, 'query' ) && array( 0, 0 ) === array_column( $controls, 'result' ), 'Refused deletion did not acknowledge exactly one original owned rollback.' );
				}
			}
			if ( $replacement_case || 'caller_transaction' === $point ) {
				$caller                                      = $replacement_case ? $replacement : $actor;
				$expected_caller                             = $before;
				$expected_caller['options'][ $witness_name ] = $witness_before;
				filecmd_assert( true === Free_Library_Transaction_State::is_active( $caller ) && filecmd_author_boundary_image( $caller, array( $witness_name ) ) === $expected_caller && filecmd_author_boundary_image( $original, array( $witness_name ) ) === $before, 'Refused deletion lost, committed or changed unrelated caller work.' );
				if ( $replacement_case ) {
					filecmd_assert( $current === $replacement && $expected_alias_reads === $matches && count( $alias_events ) === $expected_alias_reads && ( 'start_replacement_driver' === $point ? 1 : 0 ) === $start_swaps && array() === $replacement->alias_events && array() === $replacement_controls && false === Free_Library_Transaction_State::is_active( $actor ) && $replacement_connection === $replacement->get_var( 'SELECT CONNECTION_ID()' ), 'Replacement received transaction control/query work or the original rollback was not isolated.' );
				}
				filecmd_assert( 0 === $caller->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $caller ) && filecmd_author_boundary_image( $caller, array( $witness_name ) ) === $before && filecmd_author_boundary_image( $original, array( $witness_name ) ) === $before, 'Explicit caller rollback did not remove its witness on both independent native views.' );
			}
			filecmd_assert( false === Free_Library_Transaction_State::is_active( $actor ) && false === Free_Library_Transaction_State::is_active( $original ) && ( $replacement_case ? $replacement : $actor ) === $current, 'Author deletion changed its expected driver binding or left owned work active.' );
			$cases[ $point ] = array(
				'passed'                               => true,
				'alias_reads'                          => count( $alias_events ),
				'native_alias_failures'                => 'native_alias_error' === $point ? 1 : 0,
				'original_controls'                    => count( $controls ),
				'replacement_controls'                 => count( $replacement_controls ),
				'start_replacements'                   => $start_swaps,
				'observed_queries'                     => $observed_queries,
				'elapsed_ms'                           => $elapsed_ms,
				'full_native_images_checked'           => true,
				'child_rows_removed_on_healthy_delete' => 'healthy' === $point,
				'cache_attempts'                       => $cache_attempts,
				'native_child_failures'                => $fault_matches,
			);
			$actor->close();
			$actor = null;
			if ( $replacement instanceof wpdb ) {
				$replacement->close();
				$replacement = null;
			}
		}
		return $cases;
	} finally {
		filecmd_bind_author_database( $original );
		wp_set_current_user( $previous_user );
		if ( is_callable( $query_filter ) ) {
			remove_filter( 'query', $query_filter, PHP_INT_MAX );
		}
		if ( is_callable( $cache_filter ) ) {
			remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX );
		}
		$connections_clean = true;
		foreach ( array( $actor, $replacement ) as $driver ) {
			if ( $driver instanceof wpdb ) {
				$driver->alias_armed = false;
				$active              = Free_Library_Transaction_State::is_active( $driver );
				if ( true === $active ) {
					$rolled_back       = $driver->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					$connections_clean = 0 === $rolled_back && false === Free_Library_Transaction_State::is_active( $driver ) && $connections_clean;
				} else {
					$connections_clean = false === $active && $connections_clean;
				}
				$driver->close();
			}
		}
		filecmd_assert( $connections_clean, 'Author deletion owned connection cleanup failed.' );
		foreach ( $people as $id ) {
			foreach ( array( $identifiers, $addresses, $lookups ) as $table ) {
				filecmd_assert( false !== $original->delete( $table, array( 'author_id' => $id ), array( '%d' ) ) && '' === $original->last_error, 'Author deletion cleanup retained an identifier, a former address or a lookup.' );
			}
		}
		foreach ( array( $aliases, $authors ) as $table ) {
			foreach ( $owned[ $table ] as $id ) {
				$removed    = $original->delete( $table, array( 'id' => $id ), array( '%d' ) );
				$diagnostic = $original->last_error;
				filecmd_assert( in_array( $removed, array( 0, 1 ), true ) && '' === $diagnostic && null === $original->get_var( $original->prepare( 'SELECT id FROM %i WHERE id = %d', $table, $id ) ) && '' === $original->last_error, 'Author deletion cleanup retained a fixture-owned row.' );
			}
		}
		if ( null === $cache_before ) {
			filecmd_assert( false !== $original->delete( $original->options, array( 'option_name' => 'free_library_public_cache_version' ), array( '%s' ) ), 'Author deletion cache cleanup failed.' );
		} else {
			filecmd_assert( false !== $original->update( $original->options, $cache_before, array( 'option_id' => $cache_before['option_id'] ) ), 'Author deletion cache preimage could not be restored.' );
		}
		wp_cache_delete( 'free_library_public_cache_version', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( $cache_found ) {
			wp_cache_set( 'last_changed', $cache_value, free_library_public_cache_group() );
		} else {
			wp_cache_delete( 'last_changed', free_library_public_cache_group() );
		}
	}
}

/**
 * Prove synthetic shared-callback merge ownership and native failure outcomes.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,array> Finite native observations; no provider integration claim.
 */
function filecmd_author_merge_owner_cases( array $users ): array {
	global $wpdb;

	$original = $wpdb;
	filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $original ), 'Author merge requires its idle disposable database.' );
	$tables = array();
	foreach ( array( 'authors', 'items', 'item_author_relationships', 'author_aliases' ) as $logical ) {
		$tables[ $logical ] = filecmd_table( $logical );
	}
	$owned         = array_fill_keys( array_values( $tables ), array() );
	$identifiers   = filecmd_table( 'author_identifiers' );
	$addresses     = filecmd_table( 'author_addresses' );
	$lookups       = filecmd_table( 'author_lookups' );
	$people        = array();
	$owned_options = array();
	$actor         = null;
	$foreign       = null;
	$preview       = null;
	$references    = null;
	$action        = null;
	$query_filter  = null;
	$cache_filter  = null;
	$previous_user = get_current_user_id();
	$entry_image   = filecmd_author_boundary_image( $original );
	$cache_before  = $entry_image['options']['free_library_public_cache_version'];
	$cache_found   = false;
	$cache_value   = wp_cache_get( 'last_changed', free_library_public_cache_group(), false, $cache_found );
	$cases         = array();
	// Identifiers and former addresses, which the person who remains takes over, and lookups, of which only theirs stays.
	$held = static function ( wpdb $driver ) use ( $identifiers, $addresses, $lookups ): array {
		$rows = array( 'identifiers' => $driver->get_results( $driver->prepare( 'SELECT author_id, scheme, value, date_created FROM %i ORDER BY author_id ASC, scheme ASC', $identifiers ), ARRAY_A ) );
		filecmd_assert( is_array( $rows['identifiers'] ) && '' === $driver->last_error, 'Native identifier image is unavailable.' );
		$rows['addresses'] = $driver->get_results( $driver->prepare( 'SELECT slug, author_id FROM %i ORDER BY slug ASC', $addresses ), ARRAY_A );
		filecmd_assert( is_array( $rows['addresses'] ) && '' === $driver->last_error, 'Native former address image is unavailable.' );
		$rows['lookups'] = $driver->get_results( $driver->prepare( 'SELECT author_id, state FROM %i ORDER BY author_id ASC', $lookups ), ARRAY_A );
		filecmd_assert( is_array( $rows['lookups'] ) && '' === $driver->last_error, 'Native lookup image is unavailable.' );
		return $rows;
	};
	$entry_held = $held( $original );
	try {
		wp_set_current_user( $users['admin'] );
		$controller = new Free_Library_REST_Authors_Controller();
		$token      = bin2hex( random_bytes( 8 ) );
		foreach ( array( 'healthy', 'cache_ack_failure', 'completion_action_throw', 'references_callback_swap', 'commit_swap', 'pseudonym_native_error', 'references_callback_idle' ) as $point ) {
			$completion_failure = in_array( $point, array( 'cache_ack_failure', 'completion_action_throw' ), true );
			$cache_completed    = in_array( $point, array( 'healthy', 'completion_action_throw' ), true );
			$ids                = array();
			$names              = array();
			foreach ( array( 'target', 'first', 'second' ) as $key ) {
				$names[ $key ] = 'Native Merge ' . $key . ' ' . $point . ' ' . $token;
				filecmd_assert(
					1 === $original->insert(
						$tables['authors'],
						array(
							'name'          => $names[ $key ],
							'slug'          => sanitize_title( $names[ $key ] ),
							'author_type'   => 'custom',
							'entity_type'   => 'person',
							'is_structured' => 0,
							'date_created'  => '2026-10-20 00:00:00',
							'date_modified' => '2026-10-20 00:00:00',
						)
					) && '' === $original->last_error,
					'Author merge seed failed.'
				);
				$ids[ $key ]                   = (int) $original->insert_id;
				$owned[ $tables['authors'] ][] = $ids[ $key ];
			}
			$sources = array( $ids['second'], $ids['first'] );
			foreach ( array( 'first', 'second' ) as $key ) {
				filecmd_assert(
					1 === $original->insert(
						$tables['author_aliases'],
						array(
							'author_id'  => $ids[ $key ],
							'alias_name' => 'Opaque retained ' . $key . ' ' . $token,
							'type'       => 'native-former-v9',
						)
					) && '' === $original->last_error,
					'Author merge alias seed failed.'
				);
				$owned[ $tables['author_aliases'] ][] = (int) $original->insert_id;
			}
			$people      = array_merge( $people, array_values( $ids ) );
			$former_slug = 'former-merge-' . $ids['first'] . '-' . $token;
			// The first source has an identifier the target lacks, the second one
			// that differs from the target's.
			foreach ( array(
				array( $ids['target'], 'viaf', '1' . $ids['target'] ),
				array( $ids['first'], 'orcid', '2' . $ids['first'] ),
				array( $ids['second'], 'viaf', '3' . $ids['second'] ),
			) as [ $author_id, $scheme, $value ] ) {
				filecmd_assert(
					1 === $original->insert(
						$identifiers,
						array(
							'author_id'    => $author_id,
							'scheme'       => $scheme,
							'value'        => $value,
							'date_created' => '2026-10-20 00:00:00',
						)
					) && '' === $original->last_error,
					'Author merge identifier seed failed.'
				);
			}
			filecmd_assert(
				1 === $original->insert(
					$addresses,
					array(
						'slug'         => $former_slug,
						'author_id'    => $ids['first'],
						'date_created' => '2026-10-20 00:00:00',
					)
				) && '' === $original->last_error,
				'Author merge former address seed failed.'
			);
			foreach ( array( 'target', 'first', 'second' ) as $key ) {
				filecmd_assert(
					1 === $original->insert(
						$lookups,
						array(
							'author_id' => $ids[ $key ],
							'state'     => 'none',
							'looked_at' => '2026-10-20 00:00:00',
						)
					) && '' === $original->last_error,
					'Author merge lookup seed failed.'
				);
			}
			$held_before = $held( $original );
			$item_ids    = array();
			foreach ( array( 'one', 'two' ) as $key ) {
				$item_ids[ $key ]            = filecmd_item( 'native-merge-' . $key . '-' . $point . '-' . $token, $users['owner'] );
				$owned[ $tables['items'] ][] = $item_ids[ $key ];
			}
			foreach ( array(
				array( 'one', 'first', 'author', '  Before first  ', 1 ),
				array( 'one', 'second', 'translator', null, 0 ),
				array( 'one', 'target', 'editor', null, 2 ),
				array( 'two', 'second', 'author', 'Before second', 1 ),
				array( 'two', 'target', 'editor', '0', 0 ),
			) as [ $item_key, $author_key, $role, $display_name, $order ] ) {
				filecmd_assert(
					1 === $original->insert(
						$tables['item_author_relationships'],
						array(
							'item_id'      => $item_ids[ $item_key ],
							'author_id'    => $ids[ $author_key ],
							'author_role'  => $role,
							'display_name' => $display_name,
							'sort_order'   => $order,
						)
					) && '' === $original->last_error,
					'Author merge ordered relationship seed failed.'
				);
				$owned[ $tables['item_author_relationships'] ][] = (int) $original->insert_id;
			}
			$external_name  = 'fl_native_merge_external_' . $point . '_' . $token;
			$caller_name    = 'fl_native_merge_caller_' . $point . '_' . $token;
			$external_value = 'coordinated merge ' . $point . ' ' . $token;
			filecmd_assert(
				1 === $original->insert(
					$original->options,
					array(
						'option_name'  => $external_name,
						'option_value' => 'unmerged ' . $token,
						'autoload'     => 'off',
					),
					array( '%s', '%s', '%s' )
				) && '' === $original->last_error,
				'Author merge external callback witness seed failed.'
			);
			$owned_options[] = $external_name;
			$cache_baseline  = 'native-merge-cache-' . $point . '-' . $token;
			filecmd_assert( true === update_option( 'free_library_public_cache_version', $cache_baseline, false ) && true === wp_cache_set( 'last_changed', $cache_baseline, free_library_public_cache_group() ), 'Author merge cache baseline is unavailable.' );
			$before = filecmd_author_boundary_image( $original, array( $external_name, $caller_name ) );
			filecmd_assert( null === $before['options'][ $caller_name ], 'Author merge foreign witness was not initially absent.' );
			$actor        = filecmd_author_boundary_driver( $original );
			$connections  = array( $original->get_var( 'SELECT CONNECTION_ID()' ), $actor->get_var( 'SELECT CONNECTION_ID()' ) );
			$uses_foreign = in_array( $point, array( 'references_callback_swap', 'commit_swap' ), true );
			$caller_row   = null;
			if ( $uses_foreign ) {
				$foreign       = filecmd_author_boundary_driver( $original );
				$connections[] = $foreign->get_var( 'SELECT CONNECTION_ID()' );
				filecmd_assert(
					0 === $foreign->query( 'START TRANSACTION' ) && 1 === $foreign->insert(
						$foreign->options,
						array(
							'option_name'  => $caller_name,
							'option_value' => 'uncommitted merge caller ' . $token,
							'autoload'     => 'off',
						),
						array( '%s', '%s', '%s' )
					) && true === Free_Library_Transaction_State::is_active( $foreign ),
					'Author merge foreign transaction witness could not be staged.'
				);
				$caller_row = filecmd_author_boundary_image( $foreign, array( $external_name, $caller_name ) )['options'][ $caller_name ];
				filecmd_assert( is_array( $caller_row ) && 'uncommitted merge caller ' . $token === $caller_row['option_value'] && filecmd_author_boundary_image( $original, array( $external_name, $caller_name ) ) === $before, 'Author merge foreign witness was not independently isolated.' );
			}
			filecmd_assert( count( $connections ) === count( array_unique( $connections ) ) && count( $connections ) === count( array_filter( $connections, 'is_numeric' ) ), 'Author merge connections are not independent native sessions.' );
			$preview_value              = array( 'synthetic_shared_callback' => true );
			$preview_calls              = 0;
			$reference_calls            = 0;
			$action_calls               = 0;
			$cache_attempts             = 0;
			$cache_token                = null;
			$swaps                      = 0;
			$injections                 = 0;
			$in_reference_commit        = false;
			$reference_commit_attempts  = 0;
			$completion_commit_attempts = 0;
			$preview                    = static function ( ...$arguments ) use ( $actor, $ids, $sources, $preview_value, &$preview_calls ) {
				++$preview_calls;
				filecmd_assert( array( array(), $ids['target'], $sources ) === $arguments && ( $GLOBALS['wpdb'] ?? null ) === $actor && true === Free_Library_Transaction_State::is_active( $actor ), 'Author merge preview did not receive the complete normalized source set on its owned active connection.' );
				return $preview_value;
			};
			$references                 = static function ( ...$arguments ) use ( $actor, $foreign, $point, $ids, $sources, $external_name, $external_value, &$reference_calls, &$swaps, &$in_reference_commit ) {
				++$reference_calls;
				filecmd_assert( array( true, $ids['target'], $sources, true ) === $arguments && ( $GLOBALS['wpdb'] ?? null ) === $actor && true === Free_Library_Transaction_State::is_active( $actor ), 'Author merge references callback did not receive one complete source set in the shared native transaction.' );
				filecmd_assert( 1 === $actor->update( $actor->options, array( 'option_value' => $external_value ), array( 'option_name' => $external_name ), array( '%s' ), array( '%s' ) ) && '' === $actor->last_error, 'Author merge coordinated external callback did not acknowledge its actual witness update.' );
				if ( 'references_callback_idle' === $point ) {
					$in_reference_commit = true;
					try {
						filecmd_assert( 0 === $actor->query( 'COMMIT AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $actor ), 'Author merge callback did not acknowledge its actual same-handle commit.' );
					} finally {
						$in_reference_commit = false;
					}
				}
				if ( 'references_callback_swap' === $point ) {
					++$swaps;
					filecmd_bind_author_database( $foreign );
				}
				return true;
			};
			$action                     = static function ( ...$arguments ) use ( $actor, $ids, $sources, $point, &$action_calls ): void {
				++$action_calls;
				filecmd_assert( array( $ids['target'], $sources ) === $arguments && ( $GLOBALS['wpdb'] ?? null ) === $actor && false === Free_Library_Transaction_State::is_active( $actor ), 'Author merge completion action did not run once with the existing arguments after confirmed commit.' );
				if ( 'completion_action_throw' === $point ) {
					throw new RuntimeException( 'Synthetic private native merge completion action failure.' );
				}
			};
			$cache_filter               = static function ( $value, $old ) use ( $actor, $cache_baseline, $point, &$cache_attempts, &$cache_token ) {
				++$cache_attempts;
				filecmd_assert( ( $GLOBALS['wpdb'] ?? null ) === $actor && false === Free_Library_Transaction_State::is_active( $actor ) && $cache_baseline === $old && is_string( $value ) && 1 === preg_match( '/\A[a-f0-9]{32}\z/', $value ), 'Author merge cache completion lost its fresh token or captured owner.' );
				$cache_token = $value;
				return 'cache_ack_failure' === $point ? $old : $value;
			};
			$pseudonym_sql              = $actor->prepare( 'SELECT id FROM %i WHERE author_id = %d AND alias_name = %s LIMIT 1', $tables['author_aliases'], $ids['target'], $names['second'] );
			$fault_sql                  = $actor->prepare( 'SELECT %i FROM %i', 'fl_author_merge_pseudonym_missing_probe', $tables['author_aliases'] );
			$query_filter               = static function ( string $query ) use ( $actor, $foreign, $point, $pseudonym_sql, $fault_sql, &$swaps, &$injections, &$in_reference_commit, &$reference_commit_attempts, &$completion_commit_attempts ): string {
				if ( ( $GLOBALS['wpdb'] ?? null ) !== $actor ) {
					return $query;
				}
				if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
					if ( $in_reference_commit ) {
						++$reference_commit_attempts;
					} else {
						++$completion_commit_attempts;
					}
				}
				if ( 'commit_swap' === $point && 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
					++$swaps;
					filecmd_bind_author_database( $foreign );
				}
				if ( 'pseudonym_native_error' === $point && $pseudonym_sql === $query ) {
					++$injections;
					if ( 1 === $injections ) {
						return $fault_sql;
					}
				}
				return $query;
			};
			$request                    = new WP_REST_Request( 'POST', '/free-library/v1/authors/merge' );
			$request->set_param( 'primary_id', $ids['target'] );
			$request->set_param( 'merge_ids', array( $ids['second'], $ids['first'], $ids['second'], $ids['target'], $ids['first'] ) );
			$request->set_param( 'make_pseudonyms', true );
			add_filter( 'free_library_author_merge_preview', $preview, PHP_INT_MAX, 99 );
			add_filter( 'free_library_author_merge_references', $references, PHP_INT_MAX, 99 );
			add_action( 'free_library_authors_merged', $action, PHP_INT_MAX, 99 );
			add_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX, 2 );
			add_filter( 'query', $query_filter, PHP_INT_MAX );
			$prior_suppression = $actor->suppress_errors( true );
			$query_start       = $actor->num_queries;
			$started           = hrtime( true );
			filecmd_bind_author_database( $actor );
			$actor->alias_armed = true;
			if ( $foreign instanceof wpdb ) {
				$foreign->alias_armed = true;
			}
			try {
				$response = $controller->merge_authors( $request );
				$current  = $GLOBALS['wpdb'];
			} finally {
				$elapsed_ms         = ( hrtime( true ) - $started ) / 1000000;
				$observed_queries   = $actor->num_queries - $query_start;
				$actor->alias_armed = false;
				if ( $foreign instanceof wpdb ) {
					$foreign->alias_armed = false;
				}
				remove_filter( 'query', $query_filter, PHP_INT_MAX );
				remove_filter( 'free_library_author_merge_preview', $preview, PHP_INT_MAX );
				remove_filter( 'free_library_author_merge_references', $references, PHP_INT_MAX );
				remove_action( 'free_library_authors_merged', $action, PHP_INT_MAX );
				remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX );
				$query_filter = null;
				$preview      = null;
				$references   = null;
				$action       = null;
				$cache_filter = null;
				$actor->suppress_errors( $prior_suppression );
				filecmd_bind_author_database( $original );
			}
			filecmd_assert( $actor->suppress_errors === $prior_suppression && 1 === $preview_calls && 1 === $reference_calls && ( $uses_foreign ? $foreign : $actor ) === $current, 'Author merge changed suppression, callback cardinality or its expected binding.' );
			foreach ( array( $original, $actor, $foreign ) as $index => $driver ) {
				if ( $driver instanceof wpdb ) {
					filecmd_assert( $connections[ $index ] === $driver->get_var( 'SELECT CONNECTION_ID()' ), 'Author merge changed a physical native connection.' );
				}
			}
			$controls     = array_values( array_filter( $actor->alias_events, static fn( array $event ): bool => 1 === preg_match( '/\A\s*(?:START|BEGIN|COMMIT|ROLLBACK)\b/i', $event['query'] ) ) );
			$writes       = array_values( array_filter( $actor->alias_events, static fn( array $event ): bool => 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|SET)\b/i', $event['query'] ) ) );
			$write_tables = array_merge( array_values( $tables ), array( $identifiers, $addresses, $lookups, $actor->options ) );
			$write_target = '/\A\s*(?:INSERT\s+INTO|REPLACE\s+INTO|UPDATE(?:\s+IGNORE)?|DELETE\s+FROM)\s+[`]?(' . implode( '|', array_map( static fn( string $table ): string => preg_quote( $table, '/' ), $write_tables ) ) . ')[`]?(?=\s|$)/i';
			$taken_over = array();
			foreach ( $writes as $event ) {
				$target = array();
				filecmd_assert( 1 === preg_match( $write_target, $event['query'], $target ) && is_int( $event['result'] ) && $event['result'] >= 0, 'Author merge attempted an unexplained write or did not acknowledge its native result.' );
				if ( in_array( $target[1], array( $identifiers, $addresses, $lookups ), true ) ) {
					$taken_over[] = array( strtoupper( (string) strtok( ltrim( $event['query'] ), " \n\t" ) ), $target[1], $event['result'] );
				}
				if ( $actor->options === $target[1] ) {
					$known_option = str_contains( $event['query'], $external_name );
					if ( $cache_completed ) {
						$known_option = $known_option || str_contains( $event['query'], 'free_library_public_cache_version' );
					}
					filecmd_assert( $known_option, 'Author merge wrote an option outside its coordinated callback or confirmed cache invalidation.' );
				}
				if ( in_array( $point, array( 'references_callback_swap', 'references_callback_idle' ), true ) ) {
					filecmd_assert( $actor->options === $target[1] && str_contains( $event['query'], $external_name ), 'Merge continued DML after the references callback lost its owned transaction.' );
				}
			}
			$after     = filecmd_author_boundary_image( $original, array( $external_name, $caller_name ) );
			$persisted = $completion_failure || in_array( $point, array( 'healthy', 'commit_swap' ), true );
			$expected  = $before;
			if ( $persisted ) {
				$expected['tables'][ $tables['authors'] ] = array_values( array_filter( $expected['tables'][ $tables['authors'] ], static fn( array $row ): bool => ! in_array( (int) $row['id'], $sources, true ) ) );
				foreach ( $expected['tables'][ $tables['item_author_relationships'] ] as &$row ) {
					$source_key = (int) $row['author_id'] === $ids['first'] ? 'first' : ( (int) $row['author_id'] === $ids['second'] ? 'second' : null );
					if ( null !== $source_key ) {
						// A pseudonym merge keeps a deliberate printed credit and
						// gives an empty one the source author's name (LIB-R-286).
						$row['author_id']    = (string) $ids['target'];
						$row['display_name'] = null !== $row['display_name'] && '' !== $row['display_name'] ? $row['display_name'] : $names[ $source_key ];
					}
				}
				unset( $row );
				// The item credit mirror shows the kept printed credits, trimmed.
				foreach ( $expected['tables'][ $tables['items'] ] as &$row ) {
					if ( (int) $row['id'] === $item_ids['one'] ) {
						$row['item_author'] = $names['second'] . ', Before first, ' . $names['target'];
					} elseif ( (int) $row['id'] === $item_ids['two'] ) {
						$row['item_author'] = '0, Before second';
					}
				}
				unset( $row );
				foreach ( $expected['tables'][ $tables['author_aliases'] ] as &$row ) {
					if ( in_array( (int) $row['author_id'], $sources, true ) ) {
						$row['author_id'] = (string) $ids['target'];
					}
				}
				unset( $row );
				$previous_alias_ids = array_column( $before['tables'][ $tables['author_aliases'] ], 'id' );
				$new_aliases        = array_values( array_filter( $after['tables'][ $tables['author_aliases'] ], static fn( array $row ): bool => ! in_array( $row['id'], $previous_alias_ids, true ) ) );
				filecmd_assert( 2 === count( $new_aliases ), 'Committed merge did not add exactly the two selected pseudonyms.' );
				$new_ids = array();
				foreach ( $new_aliases as $index => $row ) {
					$new_id = (int) $row['id'];
					filecmd_assert(
						$new_id > 0 && (string) $new_id === (string) $row['id'] && ! in_array( $new_id, $new_ids, true ) && array(
							'id'         => $row['id'],
							'author_id'  => (string) $ids['target'],
							'alias_name' => $names[ 0 === $index ? 'second' : 'first' ],
							'type'       => 'pseudonym',
						) === $row,
						'Committed merge added an unexpected pseudonym field or noncanonical/duplicate identity.'
					);
					$new_ids[] = $new_id;
					$expected['tables'][ $tables['author_aliases'] ][] = $row;
					$owned[ $tables['author_aliases'] ][]              = $new_id;
				}
				usort( $expected['tables'][ $tables['author_aliases'] ], static fn( array $left, array $right ): int => (int) $left['id'] <=> (int) $right['id'] );
				if ( $cache_completed ) {
					filecmd_assert( is_string( $cache_token ), 'Healthy merge did not provide its admitted cache token.' );
					$expected['options']['free_library_public_cache_version']['option_value'] = $cache_token;
					$expected['options']['free_library_public_cache_version']['autoload']     = 'off';
				}
			}
			// All of it happens in the merge's transaction. A lost transaction stops the
			// merge before any of it.
			$expected_taken_over = in_array( $point, array( 'references_callback_swap', 'references_callback_idle' ), true ) ? array() : array(
				array( 'DELETE', $identifiers, 1 ),
				array( 'UPDATE', $identifiers, 1 ),
				array( 'DELETE', $identifiers, 0 ),
				array( 'UPDATE', $addresses, 1 ),
				array( 'REPLACE', $addresses, 1 ),
				array( 'REPLACE', $addresses, 1 ),
				array( 'DELETE', $lookups, 1 ),
				array( 'DELETE', $lookups, 1 ),
			);
			if ( 'pseudonym_native_error' === $point ) {
				// It breaks off at the first person, whose lookup goes last.
				$expected_taken_over = array_slice( $expected_taken_over, 0, -2 );
			}
			filecmd_assert( $expected_taken_over === $taken_over, 'Author merge did not move identifiers and former addresses, and forget lookups, with exactly its expected writes: ' . $point );
			$held_after = $held( $original );
			if ( $persisted ) {
				$mine = static fn( array $row ): bool => in_array( (int) $row['author_id'], $ids, true );
				filecmd_assert(
					array(
						array(
							'author_id'    => (string) $ids['target'],
							'scheme'       => 'orcid',
							'value'        => '2' . $ids['first'],
							'date_created' => '2026-10-20 00:00:00',
						),
						array(
							'author_id'    => (string) $ids['target'],
							'scheme'       => 'viaf',
							'value'        => '1' . $ids['target'],
							'date_created' => '2026-10-20 00:00:00',
						),
					) === array_values( array_filter( $held_after['identifiers'], $mine ) ),
					'Committed merge did not keep exactly the identifiers the person who remains should hold.'
				);
				filecmd_assert(
					array(
						array(
							'author_id' => (string) $ids['target'],
							'state'     => 'none',
						),
					) === array_values( array_filter( $held_after['lookups'], $mine ) ),
					'Author merge did not keep only the lookup of the person who remains: ' . $point
				);
				$led        = array_values( array_filter( $held_after['addresses'], $mine ) );
				$led_slugs  = array_column( $led, 'slug' );
				$want_slugs = array( $former_slug, sanitize_title( $names['first'] ), sanitize_title( $names['second'] ) );
				sort( $led_slugs, SORT_STRING );
				sort( $want_slugs, SORT_STRING );
				filecmd_assert( $want_slugs === $led_slugs && array_fill( 0, 3, (string) $ids['target'] ) === array_column( $led, 'author_id' ), 'Committed merge did not lead exactly the source and former addresses to the person who remains.' );
			} else {
				filecmd_assert( $held_before === $held_after, 'Refused merge changed identifiers, former addresses or lookups: ' . $point );
			}
			if ( $persisted || 'references_callback_idle' === $point ) {
				$expected['options'][ $external_name ]['option_value'] = $external_value;
			}
			filecmd_assert( $after === $expected && filecmd_author_boundary_image( $actor, array( $external_name, $caller_name ) ) === $expected, 'Author merge changed unexpected full table/option bytes or failed to preserve its specified outcome.' );
			if ( $persisted ) {
				$owned[ $tables['authors'] ] = array_values( array_diff( $owned[ $tables['authors'] ], $sources ) );
			}
			if ( 'healthy' === $point ) {
				$data = $response instanceof WP_REST_Response ? $response->get_data() : null;
				filecmd_assert( $response instanceof WP_REST_Response && 200 === $response->get_status() && is_array( $data ) && $ids['target'] === (int) $data['primary_author']->id && $preview_value === $data['external_references'] && 1 === $cache_attempts && 1 === $action_calls && 0 === $swaps && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === array_column( $controls, 'query' ) && array( 0, 0 ) === array_column( $controls, 'result' ), 'Healthy merge did not confirm its owned commit, cache, existing response and action.' );
			} elseif ( $completion_failure ) {
				filecmd_assert(
					$response instanceof WP_Error && 'author_merge_completion_incomplete' === $response->get_error_code() && array(
						'status'            => 500,
						'authors_merged'    => true,
						'primary_author_id' => $ids['target'],
						'merged_author_ids' => $sources,
					) === $response->get_error_data() && 1 === $cache_attempts && ( $cache_completed ? 1 : 0 ) === $action_calls && 0 === $swaps && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === array_column( $controls, 'query' ) && array( 0, 0 ) === array_column( $controls, 'result' ),
					'Committed merge lost its exact incomplete-completion identity, cache/action cardinality or acknowledged controls.'
				);
				$commit_index = array_search( 'COMMIT AND NO CHAIN NO RELEASE', array_column( $actor->alias_events, 'query' ), true );
				filecmd_assert( false !== $commit_index, 'Incomplete merge did not record its confirmed commit.' );
				$post_commit_writes = array_values( array_filter( array_slice( $actor->alias_events, $commit_index + 1 ), static fn( array $event ): bool => 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|SET)\b/i', $event['query'] ) ) );
				if ( $cache_completed ) {
					filecmd_assert( 1 === count( $post_commit_writes ) && 1 === $post_commit_writes[0]['result'] && 1 === preg_match( '/\A\s*UPDATE\s+[`]?' . preg_quote( $actor->options, '/' ) . '[`]?(?=\s|$)/i', $post_commit_writes[0]['query'] ) && str_contains( $post_commit_writes[0]['query'], 'free_library_public_cache_version' ), 'Throwing merge action reached unexpected DML after its one cache update.' );
				} else {
					filecmd_assert( array() === $post_commit_writes, 'Failed merge cache acknowledgment reached DML after confirmed commit.' );
				}
			} else {
				filecmd_assert( $response instanceof WP_Error && 'author_merge_failed' === $response->get_error_code() && 'The authors could not be merged safely.' === $response->get_error_message() && array( 'status' => 500 ) === $response->get_error_data() && 0 === $cache_attempts && 0 === $action_calls && ( $uses_foreign ? 1 : 0 ) === $swaps, 'Unconfirmed merge lost its fixed failure or reached cache/actions/retry.' );
				$expected_controls = in_array( $point, array( 'commit_swap', 'references_callback_idle' ), true ) ? array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ) : array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' );
				filecmd_assert( array_column( $controls, 'query' ) === $expected_controls && array_fill( 0, count( $expected_controls ), 0 ) === array_column( $controls, 'result' ), 'Failed merge did not use exactly its acknowledged original owned controls.' );
			}
			filecmd_assert( ( 'references_callback_idle' === $point ? 1 : 0 ) === $reference_commit_attempts && ( $persisted ? 1 : 0 ) === $completion_commit_attempts, 'Merge confused callback transaction completion with its own commit or retried completion.' );
			$cache_observed = wp_cache_get( 'last_changed', free_library_public_cache_group() );
			$expected_cache = $cache_completed || 'cache_ack_failure' === $point ? $cache_token : $cache_baseline;
			filecmd_assert( $expected_cache === $cache_observed, 'Author merge lost its confirmed or known partial cache generation.' );
			if ( 'pseudonym_native_error' === $point ) {
				$faults        = array_values( array_filter( $actor->alias_events, static fn( array $event ): bool => $pseudonym_sql === $event['query'] ) );
				$alias_inserts = array_values( array_filter( $writes, static fn( array $event ): bool => str_starts_with( $event['query'], 'INSERT INTO `' . $tables['author_aliases'] . '`' ) ) );
				$earlier_dml   = array_values( array_filter( $writes, static fn( array $event ): bool => is_int( $event['result'] ) && $event['result'] > 0 && str_contains( $event['query'], $tables['item_author_relationships'] ) ) );
				filecmd_assert( 1 === $injections && 1 === count( $faults ) && false === $faults[0]['result'] && '' !== $faults[0]['diagnostic'] && array() === $alias_inserts && ! empty( $earlier_dml ), 'Pseudonym failure did not occur once after acknowledged relationship DML and before alias insertion.' );
				filecmd_required_read_error( $response, $pseudonym_sql, $fault_sql, $faults[0]['diagnostic'], 'author_merge_pseudonym', 'author_merge_failed' );
			} else {
				filecmd_assert( 0 === $injections, 'Author merge unexpectedly injected a pseudonym fault.' );
			}
			if ( $uses_foreign ) {
				$expected_foreign                            = $before;
				$expected_foreign['options'][ $caller_name ] = $caller_row;
				filecmd_assert( array() === $foreign->alias_events && true === Free_Library_Transaction_State::is_active( $foreign ) && filecmd_author_boundary_image( $foreign, array( $external_name, $caller_name ) ) === $expected_foreign && filecmd_author_boundary_image( $original, array( $external_name, $caller_name ) ) === $expected, 'Merge touched the foreign driver or lost/committed its isolated caller work.' );
				filecmd_assert( 0 === $foreign->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $foreign ) && filecmd_author_boundary_image( $foreign, array( $external_name, $caller_name ) ) === $expected && filecmd_author_boundary_image( $original, array( $external_name, $caller_name ) ) === $expected, 'Explicit foreign caller rollback did not remove its witness from independent native views.' );
			}
			filecmd_assert( false === Free_Library_Transaction_State::is_active( $actor ) && false === Free_Library_Transaction_State::is_active( $original ), 'Merge left an original owned transaction active.' );
			$cases[ $point ] = array(
				'passed'                     => true,
				'scope'                      => 'synthetic_shared_callback_transaction',
				'preview_calls'              => $preview_calls,
				'reference_calls'            => $reference_calls,
				'action_calls'               => $action_calls,
				'cache_attempts'             => $cache_attempts,
				'reference_commit_attempts'  => $reference_commit_attempts,
				'completion_commit_attempts' => $completion_commit_attempts,
				'original_controls'          => count( $controls ),
				'native_write_results'       => array_column( $writes, 'result' ),
				'native_pseudonym_failures'  => $injections,
				'foreign_queries'            => $uses_foreign ? count( $foreign->alias_events ) : 0,
				'observed_queries'           => $observed_queries,
				'elapsed_ms'                 => $elapsed_ms,
			);
			$actor->close();
			$actor = null;
			if ( $foreign instanceof wpdb ) {
				$foreign->close();
				$foreign = null;
			}
		}
		return $cases;
	} finally {
		filecmd_bind_author_database( $original );
		wp_set_current_user( $previous_user );
		foreach ( array(
			'query'                                => $query_filter,
			'free_library_author_merge_preview'    => $preview,
			'free_library_author_merge_references' => $references,
			'pre_update_option_free_library_public_cache_version' => $cache_filter,
		) as $hook => $callback ) {
			if ( is_callable( $callback ) ) {
				remove_filter( $hook, $callback, PHP_INT_MAX );
			}
		}
		if ( is_callable( $action ) ) {
			remove_action( 'free_library_authors_merged', $action, PHP_INT_MAX );
		}
		$connections_clean = true;
		foreach ( array( $actor, $foreign ) as $driver ) {
			if ( $driver instanceof wpdb ) {
				$driver->alias_armed = false;
				$active              = Free_Library_Transaction_State::is_active( $driver );
				if ( true === $active ) {
					$rolled_back       = $driver->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					$connections_clean = 0 === $rolled_back && false === Free_Library_Transaction_State::is_active( $driver ) && $connections_clean;
				} else {
					$connections_clean = false === $active && $connections_clean;
				}
				$driver->close();
			}
		}
		filecmd_assert( $connections_clean, 'Author merge fixture connection cleanup failed.' );
		foreach ( $people as $id ) {
			foreach ( array( $identifiers, $addresses, $lookups ) as $table ) {
				filecmd_assert( false !== $original->delete( $table, array( 'author_id' => $id ), array( '%d' ) ) && '' === $original->last_error, 'Author merge cleanup retained an identifier, a former address or a lookup.' );
			}
		}
		filecmd_assert( $held( $original ) === $entry_held, 'Author merge cleanup did not restore the identifiers, former addresses and lookups.' );
		foreach ( array( 'item_author_relationships', 'author_aliases', 'items', 'authors' ) as $logical ) {
			$table = $tables[ $logical ];
			foreach ( $owned[ $table ] as $id ) {
				filecmd_assert( 1 === $original->delete( $table, array( 'id' => $id ), array( '%d' ) ) && null === $original->get_var( $original->prepare( 'SELECT id FROM %i WHERE id = %d', $table, $id ) ) && '' === $original->last_error, 'Author merge cleanup retained a fixture-owned row.' );
			}
		}
		foreach ( $owned_options as $name ) {
			filecmd_assert( 1 === $original->delete( $original->options, array( 'option_name' => $name ), array( '%s' ) ) && null === $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE option_name = %s', $original->options, $name ), ARRAY_A ) && '' === $original->last_error, 'Author merge cleanup retained an external callback witness.' );
		}
		if ( null === $cache_before ) {
			filecmd_assert( false !== $original->delete( $original->options, array( 'option_name' => 'free_library_public_cache_version' ), array( '%s' ) ), 'Author merge cache cleanup failed.' );
		} else {
			filecmd_assert( false !== $original->update( $original->options, $cache_before, array( 'option_id' => $cache_before['option_id'] ) ), 'Author merge cache preimage could not be restored.' );
		}
		wp_cache_delete( 'free_library_public_cache_version', 'options' );
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		if ( $cache_found ) {
			wp_cache_set( 'last_changed', $cache_value, free_library_public_cache_group() );
		} else {
			wp_cache_delete( 'last_changed', free_library_public_cache_group() );
		}
		filecmd_assert( filecmd_author_boundary_image( $original ) === $entry_image, 'Author merge fixture cleanup did not restore its complete entry boundary.' );
	}
}

/**
 * Prove native credit synchronization and author cache/profile completion.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,array> Native outcomes and owned cleanup observations.
 */
function filecmd_author_credit_sync_cases( array $users ): array {
	global $wpdb;
	$original = $wpdb;
	filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $original ), 'Credit synchronization requires its idle disposable database.' );
	$authors       = filecmd_table( 'authors' );
	$items         = filecmd_table( 'items' );
	$relations     = filecmd_table( 'item_author_relationships' );
	$aliases       = filecmd_table( 'author_aliases' );
	$addresses     = filecmd_table( 'author_addresses' );
	$owned         = array_fill_keys( array( $authors, $items, $relations, $aliases ), array() );
	$actor         = null;
	$query_filter  = null;
	$cache_filter  = null;
	$previous_user = get_current_user_id();
	$mail_before   = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$effects       = array(
		'storage' => 0,
		'photo'   => 0,
		'http'    => 0,
		'action'  => 0,
	);
	$storage       = static function ( $uploads ) use ( &$effects ) {
		++$effects['storage'];
		return $uploads;
	};
	$photo         = static function ( $file ) use ( &$effects ) {
		++$effects['photo'];
		return $file;
	};
	$http          = static function () use ( &$effects ) {
		++$effects['http'];
		return new WP_Error( 'fixture_credit_http_forbidden' );
	};
	$action        = static function () use ( &$effects ): void {
		++$effects['action'];
	};
	try {
		wp_set_current_user( $users['admin'] );
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-local-storage.php';
		// Initialize the known core/storage baseline before observing fault cases.
		new Free_Library_Local_Storage();
		$token = bin2hex( random_bytes( 8 ) );
		foreach ( array( 'One', 'Two' ) as $name ) {
			filecmd_assert(
				1 === $original->insert(
					$authors,
					array(
						'name'          => 'Canonical ' . $name . ' ' . $token,
						'slug'          => 'native-credit-' . strtolower( $name ) . '-' . $token,
						'author_type'   => 'custom',
						'date_created'  => '2026-10-19 00:00:00',
						'date_modified' => '2026-10-19 00:00:00',
					)
				),
				'Credit author seed failed.'
			);
			$owned[ $authors ][] = (int) $original->insert_id;
		}
		foreach ( array( 'target', 'witness' ) as $name ) {
			$owned[ $items ][] = filecmd_item( 'native-credit-' . $name . '-' . $token, $users['owner'] );
		}
		filecmd_assert(
			1 === $original->insert(
				$aliases,
				array(
					'author_id'  => $owned[ $authors ][0],
					'alias_name' => 'Retained credit alias',
					'type'       => 'opaque native witness',
				)
			),
			'Credit alias seed failed.'
		);
		$owned[ $aliases ][] = (int) $original->insert_id;
		foreach ( array(
			array( $owned[ $authors ][1], 'author', '  Visible coauthor  ', 0 ),
			array( $owned[ $authors ][0], 'author', null, 1 ),
			array( $owned[ $authors ][1], 'translator', '0', 2 ),
		) as [ $author_id, $role, $display_name, $order ] ) {
			filecmd_assert(
				1 === $original->insert(
					$relations,
					array(
						'item_id'      => $owned[ $items ][0],
						'author_id'    => $author_id,
						'author_role'  => $role,
						'display_name' => $display_name,
						'sort_order'   => $order,
					),
					array( '%d', '%d', '%s', '%s', '%d' )
				),
				'Credit relation seed failed.'
			);
			$owned[ $relations ][] = (int) $original->insert_id;
		}
		$snapshot   = static function ( wpdb $driver ) use ( $owned ): array {
			$image = array();
			foreach ( $owned as $table => $ids ) {
				$image[ $table ] = array();
				foreach ( $ids as $id ) {
					$driver->last_error = '';
					$row                = $driver->get_row( $driver->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $id ), ARRAY_A );
					filecmd_assert( is_array( $row ) && '' === $driver->last_error, 'Complete native credit image is unavailable.' );
					$image[ $table ][] = $row;
				}
			}
			return $image;
		};
		$before     = $snapshot( $original );
		$intended   = 'Visible coauthor, Canonical One ' . $token . ', 0';
		$controller = new Free_Library_REST_Authors_Controller();
		$sync       = new ReflectionMethod( $controller, 'sync_item_author_strings' );
		$id_sql     = $original->prepare( 'SELECT item_id FROM %i WHERE author_id = %d', $relations, $owned[ $authors ][0] );
		$cases      = array();
		foreach ( array( 'healthy_and_unchanged', 'ids_refused_with_retained_result', 'postimage_mismatch', 'borrowed', 'post_save_failure', 'save_completed', 'post_save_cache_failure', 'post_save_response_failure' ) as $point ) {
			$public_save = in_array( $point, array( 'post_save_failure', 'save_completed', 'post_save_cache_failure', 'post_save_response_failure' ), true );
			$completion  = in_array( $point, array( 'save_completed', 'post_save_cache_failure', 'post_save_response_failure' ), true );
			filecmd_assert( false !== $original->update( $authors, array_intersect_key( $before[ $authors ][0], array_fill_keys( array( 'name', 'slug', 'date_modified' ), true ) ), array( 'id' => $owned[ $authors ][0] ) ) && false !== $original->update( $items, array( 'item_author' => $before[ $items ][0]['item_author'] ), array( 'id' => $owned[ $items ][0] ), array( '%s' ), array( '%d' ) ) && $snapshot( $original ) === $before, 'Credit case reset changed an unexpected full preimage.' );
			$cache_before = 'native-credit-before-' . $point . '-' . $token;
			filecmd_assert( true === update_option( 'free_library_public_cache_version', $cache_before, false ) && true === wp_cache_set( 'last_changed', $cache_before, free_library_public_cache_group() ) && get_option( 'free_library_public_cache_version' ) === $cache_before, 'Credit cache baseline is unavailable.' );
			filecmd_assert( false !== $original->delete( $addresses, array( 'author_id' => $owned[ $authors ][0] ), array( '%d' ) ) && '' === $original->last_error, 'Credit case reset could not remove former addresses.' );
			$actor = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
				/**
				 * Whether only the service call is being observed.
				 *
				 * @var bool
				 */
				public bool $credit_armed = false;
				/**
				 * Whether this case includes the separate primary save before credit sync.
				 *
				 * @var bool
				 */
				public bool $credit_public_save = false;
				/**
				 * Exact first credit read and its observed phase transition.
				 *
				 * @var string
				 */
				public string $credit_ids_sql = '';
				/**
				 * Whether the credit operation has begun, including a refused first read.
				 *
				 * @var bool
				 */
				public bool $credit_sync_seen = false;
				/**
				 * Exact native controls of the preceding owned primary scope.
				 *
				 * @var list<array{sql:string,result:int|bool}>
				 */
				public array $credit_primary_controls = array();
				/**
				 * Passive state-probe statements in that separate primary prefix.
				 *
				 * @var int
				 */
				public int $credit_primary_probes = 0;
				/**
				 * Canonical items table.
				 *
				 * @var string
				 */
				public string $credit_items = '';
				/**
				 * Canonical authors table.
				 *
				 * @var string
				 */
				public string $credit_authors = '';
				/**
				 * Table that keeps the former addresses of people.
				 *
				 * @var string
				 */
				public string $credit_addresses = '';
				/**
				 * Actual native item-update acknowledgments.
				 *
				 * @var list<int|bool>
				 */
				public array $credit_updates = array();
				/**
				 * Actual primary author updates.
				 *
				 * @var int
				 */
				public int $credit_primary_updates = 0;
				/**
				 * Exact cache-token update admitted by the fixed option hook.
				 *
				 * @var string
				 */
				public string $credit_cache_update_sql = '';
				/**
				 * Actual native cache-token update results.
				 *
				 * @var list<int|bool>
				 */
				public array $credit_cache_updates = array();
				/**
				 * Existing passive transaction-state probes.
				 *
				 * @var int
				 */
				public int $credit_passive_controls = 0;
				/**
				 * Mutations outside the fixed author/item/cache writes and passive probes.
				 *
				 * @var int
				 */
				public int $credit_unexpected_mutations = 0;

				/**
				 * Observe real operations without inventing success acknowledgments.
				 *
				 * @param string $query Actual native query.
				 * @return int|bool Actual native result.
				 */
				public function query( $query ) {
					if ( $this->credit_armed && $query === $this->credit_ids_sql ) {
						$this->credit_sync_seen = true;
					}
					$primary_control = $this->credit_armed && $this->credit_public_save && ! $this->credit_sync_seen
						&& in_array( $query, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ), true );
					$item_update     = $this->credit_armed && str_starts_with( $query, 'UPDATE `' . $this->credit_items . '` SET ' );
					$author_update   = $this->credit_armed && str_starts_with( $query, 'UPDATE `' . $this->credit_authors . '` SET ' );
					$cache_update    = $this->credit_armed && '' !== $this->credit_cache_update_sql && $query === $this->credit_cache_update_sql;
					// A changed slug keeps the former one, in the primary save only.
					$address_write   = $this->credit_armed && $this->credit_public_save && ! $this->credit_sync_seen
						&& str_starts_with( $query, 'REPLACE INTO `' . $this->credit_addresses . '` ' );
					$passive         = $this->credit_armed && 1 === preg_match( '/\A(?:SAVEPOINT|RELEASE SAVEPOINT) free_library_command_guard_[a-f0-9]{32}\z/', $query );
					if ( $passive ) {
						++$this->credit_passive_controls;
						if ( $this->credit_public_save && ! $this->credit_sync_seen ) {
							++$this->credit_primary_probes;
						}
					}
					if ( $author_update ) {
						++$this->credit_primary_updates;
					}
					if ( $this->credit_armed && ! $item_update && ! $author_update && ! $cache_update && ! $passive && ! $primary_control && ! $address_write && 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $query ) ) {
						++$this->credit_unexpected_mutations;
					}
					$result = parent::query( $query );
					if ( $primary_control || $address_write ) {
						$this->credit_primary_controls[] = array(
							'sql'    => $address_write ? 'former address' : $query,
							'result' => $result,
						);
					}
					if ( $item_update ) {
						$this->credit_updates[] = $result;
					}
					if ( $cache_update ) {
						$this->credit_cache_updates[] = $result;
					}
					return $result;
				}
			};
			$actor->set_prefix( $original->prefix );
			$actor->credit_items       = $items;
			$actor->credit_authors     = $authors;
			$actor->credit_addresses   = $addresses;
			$actor->credit_public_save = $public_save;
			$actor->credit_ids_sql     = $id_sql;
			$connection                = $actor->get_var( 'SELECT CONNECTION_ID()' );
			filecmd_assert( is_string( $connection ) && $connection !== $original->get_var( 'SELECT CONNECTION_ID()' ) && false === Free_Library_Transaction_State::is_active( $actor ), 'Credit actor lacks an independent idle connection.' );
			if ( 'borrowed' === $point ) {
				filecmd_assert( 0 === $actor->query( 'START TRANSACTION' ) && 1 === $actor->update( $items, array( 'description' => 'pending unrelated caller witness' ), array( 'id' => $owned[ $items ][1] ), array( '%s' ), array( '%d' ) ), 'Credit caller witness could not be staged.' );
			}
			if ( 'ids_refused_with_retained_result' === $point ) {
				filecmd_assert( 1 === $actor->query( $actor->prepare( 'SELECT %d AS item_id', $owned[ $items ][0] ) ), 'Credit retained-result precondition failed.' );
			}
			$refusals          = 0;
			$cache_attempts    = 0;
			$refetches         = 0;
			$refetch_sql       = $actor->prepare( 'SELECT * FROM %i WHERE slug = %s', $authors, sanitize_title( 'Renamed native credit author ' . $token ) );
			$query_filter      = static function ( string $query ) use ( $point, $actor, $id_sql, $refetch_sql, $items, $authors, $owned, &$refusals, &$refetches, &$cache_attempts ): string {
				if ( ( $GLOBALS['wpdb'] ?? null ) !== $actor ) {
					return $query;
				}
				if ( in_array( $point, array( 'ids_refused_with_retained_result', 'post_save_failure' ), true ) && $query === $id_sql ) {
					++$refusals;
					return '';
				}
				if ( 'postimage_mismatch' === $point && str_starts_with( $query, 'UPDATE `' . $items . '` SET ' ) ) {
					++$refusals;
					return $actor->prepare( 'UPDATE %i SET item_author = %s WHERE id = %d', $items, 'unexpected native stored value', $owned[ $items ][0] );
				}
				if ( 0 < $cache_attempts && $query === $refetch_sql ) {
					++$refetches;
					if ( 'post_save_response_failure' === $point ) {
						++$refusals;
						return $actor->prepare( 'SELECT * FROM %i WHERE id = %d', $authors, 0 );
					}
				}
				return $query;
			};
			$cache_filter      = static function ( $value, $old ) use ( $point, $actor, &$cache_attempts ) {
				if ( ( $GLOBALS['wpdb'] ?? null ) !== $actor ) {
					return $value;
				}
				++$cache_attempts;
				filecmd_assert( is_string( $value ) && 1 === preg_match( '/\A[a-f0-9]{32}\z/', $value ) && $value !== $old, 'Credit cache attempt lost its fresh native token.' );
				$actor->credit_cache_update_sql = $actor->prepare( 'UPDATE %i SET %i = %s, %i = %s WHERE %i = %s', $actor->options, 'option_value', $value, 'autoload', 'off', 'option_name', 'free_library_public_cache_version' );
				return 'post_save_cache_failure' === $point ? $old : $value;
			};
			$effects           = array(
				'storage' => 0,
				'photo'   => 0,
				'http'    => 0,
				'action'  => 0,
			);
			$prior_suppression = $actor->suppress_errors;
			$started_at        = current_time( 'mysql' );
			$query_start       = $actor->num_queries;
			$started_tick      = hrtime( true );
			add_filter( 'upload_dir', $storage );
			add_filter( 'get_attached_file', $photo );
			add_filter( 'pre_http_request', $http, PHP_INT_MAX );
			add_action( 'free_library_author_updated', $action, 10, 0 );
			add_filter( 'query', $query_filter, PHP_INT_MAX );
			add_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX, 2 );
			filecmd_bind_author_database( $actor );
			$actor->credit_armed = true;
			try {
				if ( $public_save ) {
					$request = new WP_REST_Request( 'POST', '/free-library/v1/authors' );
					$request->set_url_params( array( 'slug' => $before[ $authors ][0]['slug'] ) );
					$request->set_param( 'name', 'Renamed native credit author ' . $token );
					$result = $controller->update_author( $request );
				} else {
					$result = $sync->invoke( $controller, $actor, $owned[ $authors ][0] );
					if ( 'healthy_and_unchanged' === $point ) {
						filecmd_assert( true === $result, 'Healthy native credit synchronization failed.' );
						$result = $sync->invoke( $controller, $actor, $owned[ $authors ][0] );
					}
				}
			} finally {
				$observed_queries = $actor->num_queries - $query_start;
				$elapsed_ms       = ( hrtime( true ) - $started_tick ) / 1000000;
				remove_filter( 'query', $query_filter, PHP_INT_MAX );
				remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX );
				remove_filter( 'upload_dir', $storage );
				remove_filter( 'get_attached_file', $photo );
				remove_filter( 'pre_http_request', $http, PHP_INT_MAX );
				remove_action( 'free_library_author_updated', $action );
				$actor->credit_armed = false;
				filecmd_bind_author_database( $original );
			}
			$ended_at = current_time( 'mysql' );
			filecmd_assert( $actor->suppress_errors === $prior_suppression && 0 === $actor->credit_unexpected_mutations, 'Credit synchronization changed suppression or used unexpected mutation/transaction controls: ' . $point );
			$primary_controls = $public_save ? array(
				array(
					'sql'    => 'START TRANSACTION',
					'result' => 0,
				),
				array(
					'sql'    => 'former address',
					'result' => 1,
				),
				array(
					'sql'    => 'COMMIT AND NO CHAIN NO RELEASE',
					'result' => 0,
				),
			) : array();
			filecmd_assert(
				$actor->credit_primary_controls === $primary_controls
				&& ( $public_save ? 0 < $actor->credit_primary_probes : 0 === $actor->credit_primary_probes ),
				'Only the admitted primary-save prefix may own its exact native transaction before credit synchronization: ' . $point
			);
			$failed = in_array( $point, array( 'ids_refused_with_retained_result', 'postimage_mismatch', 'post_save_failure' ), true );
			if ( $completion ) {
				$successful = 'save_completed' === $point;
				filecmd_assert( $successful ? $result instanceof WP_REST_Response && 200 === $result->get_status() && (int) $result->get_data()['id'] === $owned[ $authors ][0] && sanitize_title( 'Renamed native credit author ' . $token ) === $result->get_data()['slug'] : $result instanceof WP_Error && 'rest_author_save_unconfirmed' === $result->get_error_code() && 'The author save could not be confirmed.' === $result->get_error_message() && array( 'status' => 500 ) === $result->get_error_data(), 'Native public author save lost its exact completion or uncertainty result.' );
				filecmd_assert( 1 === $cache_attempts && ( 'post_save_cache_failure' === $point ? 0 : 1 ) === $refetches && ( 'post_save_response_failure' === $point ? 1 : 0 ) === $refusals && 0 < $actor->credit_passive_controls, 'Native author completion retried or reached an unexpected cache/readback tail.' );
				filecmd_assert( ( 'post_save_cache_failure' === $point ? array() : array( 1 ) ) === $actor->credit_cache_updates && ( 'post_save_cache_failure' === $point ? get_option( 'free_library_public_cache_version' ) === $cache_before : get_option( 'free_library_public_cache_version' ) !== $cache_before ), 'Native author completion changed its cache acknowledgment or persisted option outcome.' );
			} elseif ( $failed ) {
				$message = 'postimage_mismatch' === $point ? 'A related Library author string could not be saved.' : 'Related Library items could not be loaded.';
				filecmd_assert( $result instanceof WP_Error && 'author_sync_failed' === $result->get_error_code() && $message === $result->get_error_message() && array( 'status' => 500 ) === $result->get_error_data() && 1 === $refusals, 'Native credit failure lost its exact finite result or selected fault.' );
			} else {
				filecmd_assert( true === $result && 0 === $refusals, 'Native credit synchronization did not confirm its expected successful outcome.' );
			}
			filecmd_assert( $completion || ( 0 === $cache_attempts && 0 === $refetches && array() === $actor->credit_cache_updates && $actor->credit_primary_probes === $actor->credit_passive_controls ), 'Credit synchronization unexpectedly reached cache or profile completion.' );
			if ( 'ids_refused_with_retained_result' === $point ) {
				filecmd_assert( 1 === $actor->num_rows && in_array( $actor->last_result[0]->item_id ?? null, array( $owned[ $items ][0], (string) $owned[ $items ][0] ), true ), 'The actual query refusal did not retain its truthy prior result.' );
			}
			$expected = $before;
			if ( 'healthy_and_unchanged' === $point ) {
				$expected[ $items ][0]['item_author'] = $intended;
			}
			if ( 'postimage_mismatch' === $point ) {
				$expected[ $items ][0]['item_author'] = 'unexpected native stored value';
			}
			$after = $snapshot( $original );
			if ( $public_save ) {
				$modified = $after[ $authors ][0]['date_modified'];
				filecmd_assert( is_string( $modified ) && $modified >= $started_at && $modified <= $ended_at, 'Native author save did not persist its current modification time.' );
				$expected[ $authors ][0]['name']          = 'Renamed native credit author ' . $token;
				$expected[ $authors ][0]['slug']          = sanitize_title( $expected[ $authors ][0]['name'] );
				$expected[ $authors ][0]['date_modified'] = $modified;
			}
			if ( $completion ) {
				$expected[ $items ][0]['item_author'] = 'Visible coauthor, Renamed native credit author ' . $token . ', 0';
			}
			filecmd_assert( $after === $expected, 'Native credit synchronization changed unexpected full author/item/relation/alias images.' );
			$former = $original->get_col( $original->prepare( 'SELECT slug FROM %i WHERE author_id = %d', $addresses, $owned[ $authors ][0] ) );
			filecmd_assert( ( $public_save ? array( $before[ $authors ][0]['slug'] ) : array() ) === $former && '' === $original->last_error, 'A changed slug did not keep exactly its former address: ' . $point );
			$expected_updates = match ( $point ) {
				'healthy_and_unchanged' => array( 1, 0 ),
				'postimage_mismatch', 'borrowed', 'save_completed', 'post_save_cache_failure', 'post_save_response_failure' => array( 1 ),
				default => array(),
			};
			$save_tail = $public_save ? 1 : 0;
			filecmd_assert( $actor->credit_updates === $expected_updates && $save_tail === $actor->credit_primary_updates && $connection === $actor->get_var( 'SELECT CONNECTION_ID()' ), 'Native credit acknowledgment/primary/tail observations changed.' );
			// These name-only saves perform no photo or storage initialization.
			filecmd_assert(
				array(
					'storage' => 0,
					'photo'   => 0,
					'http'    => 0,
					'action'  => $save_tail,
				) === $effects && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before,
				'Native credit synchronization reached unexpected storage/photo/provider/action/mail effects: ' . $point . ' ' . wp_json_encode( $effects )
			);
			filecmd_assert( Free_Library_Transaction_State::is_active( $actor ) === ( 'borrowed' === $point ), 'Native credit synchronization changed caller transaction ownership.' );
			if ( 'borrowed' === $point ) {
				$pending                             = $before;
				$pending[ $items ][0]['item_author'] = $intended;
				$pending[ $items ][1]['description'] = 'pending unrelated caller witness';
				filecmd_assert( $snapshot( $actor ) === $pending && 0 === $actor->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && $snapshot( $original ) === $before, 'Native credit synchronization lost, committed or ended unrelated caller work.' );
			}
			$cases[ $point ] = array(
				'passed'                     => true,
				'native_item_update_results' => $actor->credit_updates,
				'primary_updates'            => $actor->credit_primary_updates,
				'primary_controls'           => $actor->credit_primary_controls,
				'primary_state_probes'       => $actor->credit_primary_probes,
				'control_or_other_mutations' => $actor->credit_unexpected_mutations,
				'faults'                     => $refusals,
				'cache_attempts'             => $cache_attempts,
				'native_cache_updates'       => $actor->credit_cache_updates,
				'profile_refetches'          => $refetches,
				'passive_state_probes'       => $actor->credit_passive_controls,
				'observed_queries'           => $observed_queries,
				'elapsed_ms'                 => $elapsed_ms,
				'helper_effects'             => $effects,
			);
			$actor->close();
			$actor = null;
		}
		return $cases;
	} finally {
		filecmd_bind_author_database( $original );
		if ( is_callable( $query_filter ) ) {
			remove_filter( 'query', $query_filter, PHP_INT_MAX );
		}
		if ( is_callable( $cache_filter ) ) {
			remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX );
		}
		remove_filter( 'upload_dir', $storage );
		remove_filter( 'get_attached_file', $photo );
		remove_filter( 'pre_http_request', $http, PHP_INT_MAX );
		remove_action( 'free_library_author_updated', $action );
		if ( $actor instanceof wpdb ) {
			$actor->credit_armed = false;
			if ( true === Free_Library_Transaction_State::is_active( $actor ) ) {
				filecmd_assert( 0 === $actor->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Native credit actor cleanup failed.' );
			}
			$actor->close();
		}
		foreach ( $owned[ $authors ] as $id ) {
			filecmd_assert( false !== $original->delete( $addresses, array( 'author_id' => $id ), array( '%d' ) ) && '' === $original->last_error, 'Native credit cleanup could not remove former addresses.' );
		}
		foreach ( array( $relations, $aliases, $items, $authors ) as $table ) {
			foreach ( $owned[ $table ] as $id ) {
				filecmd_assert( 1 === $original->delete( $table, array( 'id' => $id ), array( '%d' ) ) && null === $original->get_var( $original->prepare( 'SELECT id FROM %i WHERE id = %d', $table, $id ) ) && '' === $original->last_error, 'Native credit cleanup retained an owned seeded row.' );
			}
		}
		wp_set_current_user( $previous_user );
	}
}

/**
 * Prove anonymous author visibility follows public item-author relationships.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,bool> Bounded native read evidence.
 */
function filecmd_anonymous_author_list_read_cases( array $users ): array {
	global $wpdb;

	$database = $wpdb;
	filecmd_assert(
		$database instanceof wpdb
		&& 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& false === Free_Library_Transaction_State::is_active( $database )
		&& '' === (string) $database->last_error
		&& isset( $users['admin'] ),
		'Anonymous author-list rehearsal requires its idle disposable database and administrator.'
	);

	$admin_id   = (int) $users['admin'];
	$admin_user = get_userdata( $admin_id );
	filecmd_assert(
		$admin_id > 0
		&& $admin_user instanceof WP_User
		&& user_can( $admin_id, 'manage_options' ),
		'Anonymous author-list rehearsal requires a valid fixture administrator.'
	);

	if ( ! class_exists( 'Free_Library_Migration' ) ) {
		require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/core/class-free-library-migration.php';
	}
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-authors-controller.php';
	filecmd_assert(
		class_exists( 'Free_Library_Migration' ) && class_exists( 'Free_Library_REST_Authors_Controller' ),
		'Anonymous author-list rehearsal requires the real migration and REST controller.'
	);

	$previous_user = get_current_user_id();
	$mail_before   = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$http_calls    = 0;
	$deny_http     = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden', 'External HTTP is unavailable in this fixture.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );

	try {
		wp_set_current_user( $admin_id );
		filecmd_assert( get_current_user_id() === $admin_id, 'Fixture administrator could not become the current actor.' );
		filecmd_assert(
			true === Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING )
			&& '' === (string) $database->last_error
			&& $GLOBALS['wpdb'] === $database,
			'Synthetic default types could not be initialized on the original database.'
		);

		$terms_table      = filecmd_table( 'terms' );
		$authors_table    = filecmd_table( 'authors' );
		$term_rel_table   = filecmd_table( 'term_relationships' );
		$author_rel_table = filecmd_table( 'item_author_relationships' );
		$book_rows        = $database->get_results(
			$database->prepare(
				'SELECT term_id, logical_archetype, media_type FROM %i WHERE taxonomy = %s AND slug = %s',
				$terms_table,
				'type',
				'book'
			),
			ARRAY_A
		);
		filecmd_assert(
			is_array( $book_rows )
			&& 1 === count( $book_rows )
			&& '' === (string) $database->last_error
			&& (int) $book_rows[0]['term_id'] > 0
			&& 'singular' === (string) $book_rows[0]['logical_archetype']
			&& 'document' === (string) $book_rows[0]['media_type'],
			'The canonical Book type is missing or has an unexpected native projection.'
		);
		$book_term_id = (int) $book_rows[0]['term_id'];

		$token       = bin2hex( random_bytes( 8 ) );
		$author_name = 'Native Anonymous Author ' . $token;
		$author_slug = sanitize_title( $author_name );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Seed one synthetic author in the disposable native fixture.
		$inserted  = $database->insert(
			$authors_table,
			array(
				'name'          => $author_name,
				'slug'          => $author_slug,
				'author_type'   => 'custom',
				'entity_type'   => 'person',
				'is_structured' => 0,
				'date_created'  => gmdate( 'Y-m-d H:i:s' ),
				'date_modified' => gmdate( 'Y-m-d H:i:s' ),
			),
			array( '%s', '%s', '%s', '%s', '%d', '%s', '%s' )
		);
		$author_id = (int) $database->insert_id;
		filecmd_assert(
			1 === $inserted && $author_id > 0 && '' === (string) $database->last_error,
			'Synthetic unlinked author could not be inserted cleanly.'
		);

		$controller = new Free_Library_REST_Authors_Controller();
		$request    = new WP_REST_Request( 'GET', '/free-library/v1/authors' );
		$request->set_param( 'search', $author_name );
		$request->set_param( 'context', 'directory' );
		$request->set_param( 'page', 1 );
		$request->set_param( 'per_page', 1 );
		$request->set_param( 'is_structured', false );
		$is_write_query = static function ( string $query ): bool {
			return 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $query );
		};

		wp_set_current_user( 0 );
		filecmd_assert(
			0 === get_current_user_id() && false === free_library_is_editor_or_admin(),
			'Unlinked author read did not run as the anonymous principal.'
		);
		$unlinked_before  = filecmd_author_boundary_image( $database );
		$unlinked_queries = array();
		$unlinked_observe = static function ( $query ) use ( &$unlinked_queries ) {
			$unlinked_queries[] = (string) $query;
			return $query;
		};
		add_filter( 'query', $unlinked_observe, PHP_INT_MAX, 1 );
		try {
			$unlinked_response = $controller->get_authors( $request );
			$unlinked_error    = (string) $database->last_error;
			$unlinked_driver   = $GLOBALS['wpdb'] === $database && $wpdb === $database;
			$unlinked_actor    = get_current_user_id();
		} finally {
			remove_filter( 'query', $unlinked_observe, PHP_INT_MAX );
		}
		$unlinked_after = filecmd_author_boundary_image( $database );
		$unlinked_data  = $unlinked_response instanceof WP_REST_Response ? $unlinked_response->get_data() : null;
		filecmd_assert(
			$unlinked_response instanceof WP_REST_Response
			&& 200 === $unlinked_response->get_status()
			&& array() === $unlinked_data
			&& '0' === $unlinked_response->get_headers()['X-WP-Total']
			&& '0' === $unlinked_response->get_headers()['X-WP-TotalPages'],
			'Anonymous author-list read exposed an unlinked author or changed its empty headers.'
		);
		filecmd_assert(
			'' === $unlinked_error
			&& $unlinked_driver
			&& 0 === $unlinked_actor
			&& false === Free_Library_Transaction_State::is_active( $database )
			&& $unlinked_before === $unlinked_after
			&& array() === array_values( array_filter( $unlinked_queries, $is_write_query ) )
			&& false === has_filter( 'query', $unlinked_observe ),
			'Anonymous unlinked-author read changed native state, wrote data or left its observer installed.'
		);

		wp_set_current_user( $admin_id );
		filecmd_assert( get_current_user_id() === $admin_id, 'Fixture administrator could not be restored for linked row setup.' );
		$item_id = filecmd_item( 'anonymous-author-read-' . $token, $admin_id, 'publish', 'public' );
		filecmd_assert(
			$item_id > 0 && '' === (string) $database->last_error && $GLOBALS['wpdb'] === $database,
			'Synthetic public author item could not be created cleanly.'
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Seed the canonical Book relation in the disposable native fixture.
		$term_inserted = $database->insert(
			$term_rel_table,
			array(
				'item_id' => $item_id,
				'term_id' => $book_term_id,
			),
			array( '%d', '%d' )
		);
		filecmd_assert(
			1 === $term_inserted && '' === (string) $database->last_error,
			'Canonical Book term relationship could not be seeded cleanly.'
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Link the synthetic author through the disposable native relation table.
		$author_relation_inserted = $database->insert(
			$author_rel_table,
			array(
				'item_id'      => $item_id,
				'author_id'    => $author_id,
				'author_role'  => 'author',
				'display_name' => $author_name,
				'sort_order'   => 0,
			),
			array( '%d', '%d', '%s', '%s', '%d' )
		);
		filecmd_assert(
			1 === $author_relation_inserted
			&& '' === (string) $database->last_error
			&& false === Free_Library_Transaction_State::is_active( $database ),
			'Public item-author relation could not be seeded cleanly.'
		);

		wp_set_current_user( 0 );
		filecmd_assert(
			0 === get_current_user_id() && false === free_library_is_editor_or_admin(),
			'Linked author read did not run as the anonymous principal.'
		);
		$linked_before  = filecmd_author_boundary_image( $database );
		$linked_queries = array();
		$linked_observe = static function ( $query ) use ( &$linked_queries ) {
			$linked_queries[] = (string) $query;
			return $query;
		};
		add_filter( 'query', $linked_observe, PHP_INT_MAX, 1 );
		try {
			$linked_response = $controller->get_authors( $request );
			$linked_error    = (string) $database->last_error;
			$linked_driver   = $GLOBALS['wpdb'] === $database && $wpdb === $database;
			$linked_actor    = get_current_user_id();
		} finally {
			remove_filter( 'query', $linked_observe, PHP_INT_MAX );
		}
		$linked_after = filecmd_author_boundary_image( $database );
		$linked_data  = $linked_response instanceof WP_REST_Response ? $linked_response->get_data() : null;
		filecmd_assert(
			$linked_response instanceof WP_REST_Response
			&& 200 === $linked_response->get_status()
			&& is_array( $linked_data )
			&& 1 === count( $linked_data )
			&& isset( $linked_data[0]['id'], $linked_data[0]['name'] )
			&& $author_id === (int) $linked_data[0]['id']
			&& $author_name === $linked_data[0]['name']
			&& '1' === $linked_response->get_headers()['X-WP-Total']
			&& '1' === $linked_response->get_headers()['X-WP-TotalPages'],
			'Anonymous author list did not return the exact author linked to the public item.'
		);
		filecmd_assert(
			'' === $linked_error
			&& $linked_driver
			&& 0 === $linked_actor
			&& false === Free_Library_Transaction_State::is_active( $database )
			&& $linked_before === $linked_after
			&& array() === array_values( array_filter( $linked_queries, $is_write_query ) )
			&& false === has_filter( 'query', $linked_observe ),
			'Anonymous linked-author read changed native state, wrote data or left its observer installed.'
		);

		$author_table_pattern = '/\bFROM\s+[\x60]?' . preg_quote( $authors_table, '/' ) . '[\x60]?(?=\s|$)/i';
		foreach ( array( $unlinked_queries, $linked_queries ) as $observed_queries ) {
			$count_queries = array_values(
				array_filter(
					$observed_queries,
					static function ( string $query ) use ( $author_table_pattern ): bool {
						return 1 === preg_match( $author_table_pattern, $query )
							&& 1 === preg_match( '/\A\s*SELECT\s+COUNT\s*\(\s*\*\s*\)/i', $query );
					}
				)
			);
			$page_queries  = array_values(
				array_filter(
					$observed_queries,
					static function ( string $query ) use ( $author_table_pattern ): bool {
						return 1 === preg_match( $author_table_pattern, $query )
							&& 1 === preg_match( '/\bLIMIT\s+\d+\s+OFFSET\s+\d+\b/i', $query )
							&& 0 === preg_match( '/\A\s*SELECT\s+COUNT\s*\(/i', $query );
					}
				)
			);
			filecmd_assert(
				1 === count( $count_queries ) && 1 === count( $page_queries ),
				'Anonymous author-list rehearsal could not identify one count and bounded page query.'
			);
			foreach ( array( $count_queries[0], $page_queries[0] ) as $policy_query ) {
				filecmd_assert(
					1 === preg_match( '/\bEXISTS\s*\(/i', $policy_query )
					&& str_contains( $policy_query, $author_rel_table )
					&& str_contains( $policy_query, filecmd_table( 'version_toc_entries' ) )
					&& str_contains( $policy_query, "i.visibility = 'public'" ),
					'Anonymous author SQL did not limit the credits of items and contents lists to public items.'
				);
			}
		}

		filecmd_assert(
			$GLOBALS['wpdb'] === $database
			&& $wpdb === $database
			&& '' === (string) $database->last_error
			&& false === Free_Library_Transaction_State::is_active( $database )
			&& 0 === $http_calls
			&& (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before,
			'Anonymous author reads changed the driver, left a transaction, or attempted external I/O.'
		);
	} finally {
		if ( $GLOBALS['wpdb'] !== $database ) {
			filecmd_bind_author_database( $database );
		}
		try {
			wp_set_current_user( $previous_user );
		} finally {
			remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		}
	}

	filecmd_assert(
		get_current_user_id() === $previous_user
		&& $GLOBALS['wpdb'] === $database
		&& false === has_filter( 'pre_http_request', $deny_http )
		&& 0 === $http_calls
		&& (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before,
		'Anonymous author-list fixture did not restore its actor, driver and external-effect witness.'
	);

	return array(
		'unlinked_hidden'    => true,
		'public_linked'      => true,
		'predicate_executed' => true,
		'read_only'          => true,
		'no_external_io'     => true,
	);
}

/**
 * Prove native public taxonomy rows, empty reads and finite read failures.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,array> Bounded native read observations.
 */
function filecmd_public_taxonomy_read_cases( array $users ): array {
	global $wpdb;

	$database = $wpdb;
	filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $database ), 'Public taxonomy reads require the idle disposable database.' );
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-taxonomies-controller.php';
	$previous_user = get_current_user_id();
	$replacement   = null;
	$observe       = null;
	$term_id       = 0;
	$terms_table   = filecmd_table( 'terms' );
	$cases         = array();
	try {
		wp_set_current_user( $users['generic'] );
		filecmd_assert( ! current_user_can( 'manage_options' ) && in_array( 'subscriber', wp_get_current_user()->roles, true ), 'Public taxonomy read requires the generic subscriber.' );
		$token   = bin2hex( random_bytes( 8 ) );
		$name    = 'Native Public Taxonomy ' . $token;
		$config  = '{"native_fixture":{"enabled":true,"value":0},"label":"public"}';
		$seeded  = $database->insert(
			$terms_table,
			array(
				'taxonomy'          => 'content_category',
				'name'              => $name,
				'slug'              => sanitize_title( $name ),
				'description'       => null,
				'parent'            => 0,
				'media_type'        => 'document',
				'allowed_formats'   => null,
				'allowed_roles'     => '',
				'is_subsidiary'     => 0,
				'show_in_catalogue' => 1,
				'logical_archetype' => 'document',
				'type_config'       => $config,
			)
		);
		$term_id = (int) $database->insert_id;
		filecmd_assert( 1 === $seeded && $term_id > 0 && '' === $database->last_error, 'Public taxonomy fixture could not seed its owned term.' );
		$before = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
		filecmd_assert( is_array( $before ) && '' === $database->last_error, 'Public taxonomy term-table preimage is unavailable.' );
		$seed_rows = array_values( array_filter( $before, static fn( array $row ): bool => $term_id === (int) $row['term_id'] ) );
		filecmd_assert( 1 === count( $seed_rows ), 'Public taxonomy preimage lost its unique owned term.' );
		$seed                = $seed_rows[0];
		$fields              = array( 'id', 'name', 'slug', 'description', 'parent', 'media_type', 'allowed_formats', 'allowed_roles', 'is_subsidiary', 'show_in_catalogue', 'logical_archetype', 'type_config', 'item_count' );
		$controller          = new Free_Library_REST_Taxonomies_Controller();
		$request             = new WP_REST_Request( 'GET', '/free-library/v1/taxonomies/content_category/terms' );
		$request['taxonomy'] = 'content_category';
		$main_read           = static fn( string $query ): bool => 1 === preg_match( '/\A\s*SELECT\b/i', $query ) && str_contains( $query, 'COUNT(DISTINCT i.id) as item_count' ) && 1 === preg_match( '/\bWHERE\s+t\.taxonomy\s*=/i', $query );
		$fault_sql           = $database->prepare( 'SELECT %i FROM %i', 'fl_public_taxonomy_missing_probe', $terms_table );
		$original_connection = $database->get_var( 'SELECT CONNECTION_ID()' );
		filecmd_assert( is_numeric( $original_connection ), 'Public taxonomy original connection identity is unavailable.' );
		foreach ( array( 'healthy', 'empty', 'native_error', 'driver_replacement' ) as $point ) {
			$replacement_queries = null;
			if ( 'driver_replacement' === $point ) {
				$replacement = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
				$replacement->set_prefix( $database->prefix );
				$replacement_connection = $replacement->get_var( 'SELECT CONNECTION_ID()' );
				filecmd_assert( is_numeric( $replacement_connection ) && $replacement_connection !== $original_connection && DB_NAME === $replacement->get_var( 'SELECT DATABASE()' ), 'Public taxonomy replacement lacks an independent disposable connection.' );
				$replacement_queries = $replacement->num_queries;
			}
			$queries = array();
			$matches = 0;
			$swaps   = 0;
			$in_call = false;
			$observe = static function ( string $query ) use ( $point, $database, $replacement, $main_read, &$queries, &$matches, &$swaps, &$in_call ): string {
				if ( ! $in_call ) {
					return $query;
				}
				$queries[] = $query;
				if ( $main_read( $query ) ) {
					++$matches;
					filecmd_assert( ( $GLOBALS['wpdb'] ?? null ) === $database, 'Public taxonomy main read lost its entry driver before query admission.' );
					if ( 'empty' === $point ) {
						return $query . ' LIMIT 0';
					}
					if ( 'driver_replacement' === $point ) {
						++$swaps;
						filecmd_bind_author_database( $replacement );
					}
				}
				return $query;
			};
			$read    = static function () use ( $controller, $request, &$in_call ) {
				$in_call = true;
				try {
					return $controller->get_taxonomy_terms( $request );
				} finally {
					$in_call = false;
				}
			};
			$started = hrtime( true );
			add_filter( 'query', $observe, PHP_INT_MIN );
			try {
				if ( 'native_error' === $point ) {
					filecmd_required_read_fault( $read, $main_read, $fault_sql, 'public_taxonomy_terms' );
				} else {
					$response = $read();
					$raw_rows = $database->last_result;
				}
			} finally {
				$elapsed_ms = ( hrtime( true ) - $started ) / 1000000;
				remove_filter( 'query', $observe, PHP_INT_MIN );
				$observe = null;
			}
			filecmd_assert( 1 === $matches && count( $queries ) === count( array_filter( $queries, static fn( string $query ): bool => 1 === preg_match( '/\A\s*SELECT\b/i', $query ) ) ), 'Public taxonomy call did not make exactly one selected read or attempted a non-SELECT statement.' );
			if ( 'healthy' === $point || 'empty' === $point ) {
				$data = $response instanceof WP_REST_Response ? $response->get_data() : null;
				filecmd_assert( $response instanceof WP_REST_Response && 200 === $response->get_status() && is_array( $data ) && array_is_list( $data ), 'Public taxonomy read did not return its healthy list.' );
				if ( 'empty' === $point ) {
					filecmd_assert( array() === $data && array() === $raw_rows, 'Native zero-row taxonomy read became failure or retained data.' );
				} else {
					foreach ( $data as $term ) {
						filecmd_assert( $term instanceof stdClass && stdClass::class === get_class( $term ), 'Public taxonomy read returned a non-native object.' );
						$term_fields = array_keys( get_object_vars( $term ) );
						filecmd_assert( $fields === $term_fields, 'Public taxonomy read changed its exact current object fields.' );
					}
					$terms     = array_values( array_filter( $data, static fn( stdClass $term ): bool => $term_id === (int) $term->id ) );
					$raw_terms = array_values( array_filter( $raw_rows, static fn( stdClass $term ): bool => $term_id === (int) $term->id ) );
					filecmd_assert( 1 === count( $terms ) && 1 === count( $raw_terms ), 'Public taxonomy response or native result lost its owned term.' );
					$term     = $terms[0];
					$raw_term = $raw_terms[0];
					$expected = array();
					foreach ( $fields as $field ) {
						$expected[ $field ] = 'id' === $field ? $seed['term_id'] : ( 'item_count' === $field ? $raw_term->item_count : $seed[ $field ] );
					}
					$raw_values = get_object_vars( $raw_term );
					filecmd_assert( ( 0 === $raw_term->item_count || '0' === $raw_term->item_count ) && $expected === $raw_values && $term !== $raw_term && $term->type_config instanceof stdClass && wp_json_encode( json_decode( $config ) ) === wp_json_encode( $term->type_config ), 'Public taxonomy read changed native values, mutated its raw result or lost decoded configuration.' );
					$expected['type_config'] = $term->type_config;
					$term_values             = get_object_vars( $term );
					filecmd_assert( $expected === $term_values, 'Public taxonomy projection changed a native value outside its decoded configuration.' );
				}
			} elseif ( 'driver_replacement' === $point ) {
				filecmd_assert( $response instanceof WP_Error && 'db_error' === $response->get_error_code() && array( 'status' => 500 ) === $response->get_error_data() && __( 'The taxonomy terms could not be loaded.', 'free-library' ) === $response->get_error_message() && $GLOBALS['wpdb'] === $replacement && 1 === $swaps && $replacement_queries === $replacement->num_queries, 'Public taxonomy driver replacement returned data or queried/controlled the replacement.' );
			}
			filecmd_assert( ( 'driver_replacement' === $point ? $replacement : $database ) === $GLOBALS['wpdb'] && ( 'driver_replacement' === $point ? 1 : 0 ) === $swaps && $original_connection === $database->get_var( 'SELECT CONNECTION_ID()' ) && false === Free_Library_Transaction_State::is_active( $database ), 'Public taxonomy call changed its expected driver, physical connection or transaction state.' );
			$after = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
			filecmd_assert( $before === $after && '' === $database->last_error, 'Public taxonomy read changed the complete persisted term-table image.' );
			$cases[ $point ] = array(
				'passed'         => true,
				'main_reads'     => $matches,
				'observed_reads' => count( $queries ),
				'elapsed_ms'     => $elapsed_ms,
			);
		}
		filecmd_assert( $replacement_queries === $replacement->num_queries, 'Public taxonomy replacement received fixture readback or transaction cleanup.' );
	} finally {
		if ( is_callable( $observe ) ) {
			remove_filter( 'query', $observe, PHP_INT_MIN );
		}
		filecmd_bind_author_database( $database );
		try {
			if ( $term_id > 0 ) {
				$deleted = $database->delete( $terms_table, array( 'term_id' => $term_id ), array( '%d' ) );
				filecmd_assert( in_array( $deleted, array( 0, 1 ), true ) && '' === $database->last_error && null === $database->get_var( $database->prepare( 'SELECT term_id FROM %i WHERE term_id = %d', $terms_table, $term_id ) ) && '' === $database->last_error, 'Public taxonomy cleanup retained its owned term.' );
			}
		} finally {
			wp_set_current_user( $previous_user );
			if ( $replacement instanceof wpdb ) {
				$replacement->close();
			}
		}
	}
	return $cases;
}

/**
 * Prove active scalar taxonomy reads through selected real service methods.
 *
 * The writer constructor is deliberately bypassed to avoid storage setup; only
 * its declared taxonomy owner and actual private resolver participate here.
 * Media initialization is disabled, and only failed pre-provider reads execute.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,array> Bounded native scalar-read observations.
 */
function filecmd_taxonomy_scalar_read_cases( array $users ): array {
	global $wpdb;

	$database = $wpdb;
	filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $database ), 'Scalar taxonomy reads require the idle disposable database.' );
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-taxonomy-service.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-structure-service.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-write-service.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-media-service.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-taxonomies-controller.php';
	$previous_user        = get_current_user_id();
	$original_suppression = $database->suppress_errors;
	$mail_before          = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$terms_table          = filecmd_table( 'terms' );
	$owned                = array();
	$replacement          = null;
	$replacement_open     = false;
	$original_open        = false;
	$observe              = null;
	$cases                = array();
	$http_calls           = 0;
	$deny_http            = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden', 'External HTTP is unavailable in this fixture.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
	try {
		wp_set_current_user( $users['generic'] );
		$token = bin2hex( random_bytes( 8 ) );
		$ids   = array();
		$slugs = array();
		$names = array();
		foreach ( array(
			'unit'  => 'unit',
			'empty' => '',
		) as $key => $archetype ) {
			$slugs[ $key ]        = 'native-scalar-' . $key . '-' . $token;
			$names[ $key ]        = 'Native Scalar ' . $key . ' ' . $token;
			$database->last_error = '';
			$inserted             = $database->insert(
				$terms_table,
				array(
					'taxonomy'          => 'type',
					'name'              => $names[ $key ],
					'slug'              => $slugs[ $key ],
					'description'       => null,
					'parent'            => 0,
					'media_type'        => 'document',
					'allowed_formats'   => null,
					'allowed_roles'     => null,
					'is_subsidiary'     => 0,
					'show_in_catalogue' => 1,
					'logical_archetype' => $archetype,
					'type_config'       => null,
				)
			);
			$ids[ $key ]          = (int) $database->insert_id;
			if ( $ids[ $key ] > 0 ) {
				$owned[] = $ids[ $key ];
			}
			filecmd_assert( 1 === $inserted && $ids[ $key ] > 0 && '' === $database->last_error, 'Scalar taxonomy fixture could not seed its owned type.' );
		}
		$before = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
		filecmd_assert( is_array( $before ) && '' === $database->last_error, 'Scalar taxonomy complete term-table preimage is unavailable.' );
		$missing_id = max( array_map( 'intval', array_column( $before, 'term_id' ) ) ) + 1;
		$connection = $database->get_var( 'SELECT CONNECTION_ID()' );
		filecmd_assert( is_numeric( $connection ) && $missing_id > 0, 'Scalar taxonomy fixture lacks a physical connection or absent identity.' );
		$raw_id = $database->get_var( $database->prepare( 'SELECT term_id FROM %i WHERE term_id = %d', $terms_table, $ids['unit'] ) );
		filecmd_assert( is_string( $raw_id ) && (string) $ids['unit'] === $raw_id && '' === $database->last_error, 'Scalar taxonomy fixture lacks its native term-ID string.' );
		$taxonomy          = new Free_Library_Taxonomy_Service();
		$structure         = new Free_Library_Structure_Service();
		$writer_class      = new ReflectionClass( Free_Library_Item_Write_Service::class );
		$writer            = $writer_class->newInstanceWithoutConstructor();
		$taxonomy_property = $writer_class->getProperty( 'taxonomy_service' );
		filecmd_assert( $taxonomy_property->isProtected() && Free_Library_Item_Write_Service::class === $taxonomy_property->getDeclaringClass()->getName(), 'Scalar writer fixture must inject only its declared protected taxonomy owner.' );
		$taxonomy_property->setValue( $writer, $taxonomy );
		$writer_method         = $writer_class->getMethod( 'resolve_archetype' );
		$structure_method      = new ReflectionMethod( Free_Library_Structure_Service::class, 'build_type_resolution_node' );
		$media                 = new Free_Library_Media_Service( false );
		$writer_read           = static fn() => $writer_method->invoke( $writer, array( 'type_slug' => $slugs['unit'] ) );
		$structure_read        = static fn() => $structure_method->invoke(
			$structure,
			array(
				'title'     => 'Native scalar child',
				'type_slug' => $slugs['unit'],
			),
			array( 0 ),
			0
		);
		$media_read            = static fn() => $media->resolve_item_folder( $ids['unit'], 'Native scalar folder', $slugs['unit'], 0 );
		$normalize             = static fn( string $query ): string => str_replace( '`', '', $query );
		$slug_sql              = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s', $terms_table, $slugs['unit'], 'type' ) );
		$archetype_sql         = $normalize( $database->prepare( 'SELECT logical_archetype FROM %i WHERE term_id = %d', $terms_table, $ids['unit'] ) );
		$missing_slug          = 'native-scalar-absent-' . $token;
		$missing_slug_sql      = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s', $terms_table, $missing_slug, 'type' ) );
		$missing_archetype_sql = $normalize( $database->prepare( 'SELECT logical_archetype FROM %i WHERE term_id = %d', $terms_table, $missing_id ) );
		$empty_archetype_sql   = $normalize( $database->prepare( 'SELECT logical_archetype FROM %i WHERE term_id = %d', $terms_table, $ids['empty'] ) );
		$identity_sql          = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s', $terms_table, $ids['unit'], 'type' ) );
		$missing_identity_sql  = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s', $terms_table, $missing_id, 'type' ) );
		$excluded_other_sql    = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s AND term_id != %d', $terms_table, 'type', $slugs['unit'], $ids['empty'] ) );
		$excluded_self_sql     = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s AND term_id != %d', $terms_table, 'type', $slugs['unit'], $ids['unit'] ) );
		$name_parent_sql       = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d', $terms_table, 'type', $names['unit'], 0 ) );
		$name_other_parent_sql = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d', $terms_table, 'type', $names['unit'], $missing_id ) );
		$name_any_sql          = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1', $terms_table, 'type', $names['unit'] ) );
		$name_missing_sql      = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1', $terms_table, 'type', $missing_slug ) );
		$request_option_sql    = $normalize( $database->prepare( 'SELECT option_value FROM %i WHERE option_name = %s LIMIT 1', $database->options, 'permalink_structure' ) );
		$bulk_name             = 'Native Scalar bulk absent ' . $token;
		$bulk_parent_sql       = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d', $terms_table, 'content_category', $bulk_name, 0 ) );
		$bulk_fallback_sql     = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1', $terms_table, 'content_category', $bulk_name ) );
		$controller            = new Free_Library_REST_Taxonomies_Controller();
		$edit_request          = new WP_REST_Request( 'PUT', '/free-library/v1/taxonomies/type/terms/' . $ids['unit'] );
		$edit_request->set_param( 'taxonomy', 'type' );
		$edit_request->set_param( 'id', $ids['unit'] );
		$edit_request->set_param( 'name', $names['unit'] );
		$bulk_request = new WP_REST_Request( 'POST', '/free-library/v1/taxonomies/content_category/bulk-add' );
		$bulk_request->set_param( 'taxonomy', 'content_category' );
		$bulk_request->set_param(
			'terms',
			array(
				array(
					'name'  => $bulk_name,
					'level' => 0,
				),
			)
		);
		$fault_sql         = $database->prepare( 'SELECT %i FROM %i', 'fl_taxonomy_scalar_missing_probe', $terms_table );
		$present_id        = array(
			'value'        => $raw_id,
			'found'        => true,
			'query_failed' => false,
		);
		$present_archetype = array(
			'value'        => 'unit',
			'found'        => true,
			'query_failed' => false,
		);
		$absent            = array(
			'value'        => null,
			'found'        => false,
			'query_failed' => false,
		);
		$protocol          = array(
			'slug_present'           => array(
				'read'     => static fn() => $taxonomy->get_term_id_by_slug_result( $slugs['unit'] ),
				'queries'  => array( $slug_sql ),
				'expected' => $present_id,
			),
			'archetype_present'      => array(
				'read'     => static fn() => $taxonomy->get_term_archetype_result( $ids['unit'] ),
				'queries'  => array( $archetype_sql ),
				'expected' => $present_archetype,
			),
			'slug_missing'           => array(
				'read'     => static fn() => $taxonomy->get_term_id_by_slug_result( $missing_slug ),
				'queries'  => array( $missing_slug_sql ),
				'expected' => $absent,
			),
			'archetype_missing'      => array(
				'read'     => static fn() => $taxonomy->get_term_archetype_result( $missing_id ),
				'queries'  => array( $missing_archetype_sql ),
				'expected' => $absent,
			),
			'archetype_empty'        => array(
				'read'     => static fn() => $taxonomy->get_term_archetype_result( $ids['empty'] ),
				'queries'  => array( $empty_archetype_sql ),
				'expected' => $absent,
			),
			'identity_present'       => array(
				'read'     => static fn() => $taxonomy->get_term_id_result( $ids['unit'], 'type' ),
				'queries'  => array( $identity_sql ),
				'expected' => $present_id,
			),
			'identity_missing'       => array(
				'read'     => static fn() => $taxonomy->get_term_id_result( $missing_id, 'type' ),
				'queries'  => array( $missing_identity_sql ),
				'expected' => $absent,
			),
			'excluded_other'         => array(
				'read'     => static fn() => $taxonomy->get_term_id_by_slug_excluding_result( $slugs['unit'], 'type', $ids['empty'] ),
				'queries'  => array( $excluded_other_sql ),
				'expected' => $present_id,
			),
			'excluded_self'          => array(
				'read'     => static fn() => $taxonomy->get_term_id_by_slug_excluding_result( $slugs['unit'], 'type', $ids['unit'] ),
				'queries'  => array( $excluded_self_sql ),
				'expected' => $absent,
			),
			'name_parent_present'    => array(
				'read'     => static fn() => $taxonomy->get_term_id_by_name_result( $names['unit'], 'type', 0 ),
				'queries'  => array( $name_parent_sql ),
				'expected' => $present_id,
			),
			'name_other_parent'      => array(
				'read'     => static fn() => $taxonomy->get_term_id_by_name_result( $names['unit'], 'type', $missing_id ),
				'queries'  => array( $name_other_parent_sql ),
				'expected' => $absent,
			),
			'name_any_present'       => array(
				'read'     => static fn() => $taxonomy->get_term_id_by_name_result( $names['unit'], 'type' ),
				'queries'  => array( $name_any_sql ),
				'expected' => $present_id,
			),
			'name_any_missing'       => array(
				'read'     => static fn() => $taxonomy->get_term_id_by_name_result( $missing_slug, 'type' ),
				'queries'  => array( $name_missing_sql ),
				'expected' => $absent,
			),
			'edit_identity_error'    => array(
				'read'       => static fn() => $controller->update_term( $edit_request ),
				'queries'    => array( $request_option_sql, $identity_sql ),
				'fault'      => $identity_sql,
				'error_code' => 'db_error',
				'actor'      => $users['admin'],
			),
			'edit_exclusion_error'   => array(
				'read'       => static fn() => $controller->update_term( $edit_request ),
				'queries'    => array( $request_option_sql, $identity_sql, $excluded_self_sql ),
				'fault'      => $excluded_self_sql,
				'error_code' => 'db_error',
				'actor'      => $users['admin'],
			),
			'bulk_parent_error'      => array(
				'read'       => static fn() => $controller->bulk_add_terms( $bulk_request ),
				'queries'    => array( $request_option_sql, $bulk_parent_sql ),
				'fault'      => $bulk_parent_sql,
				'error_code' => 'db_error',
				'actor'      => $users['admin'],
			),
			'bulk_fallback_error'    => array(
				'read'       => static fn() => $controller->bulk_add_terms( $bulk_request ),
				'queries'    => array( $request_option_sql, $bulk_parent_sql, $bulk_fallback_sql ),
				'fault'      => $bulk_fallback_sql,
				'error_code' => 'db_error',
				'actor'      => $users['admin'],
			),
			'slug_stale_error'       => array(
				'read'     => static fn() => $taxonomy->get_term_id_by_slug_result( $slugs['unit'] ),
				'queries'  => array( $slug_sql ),
				'expected' => $present_id,
			),
			'archetype_stale_error'  => array(
				'read'     => static fn() => $taxonomy->get_term_archetype_result( $ids['unit'] ),
				'queries'  => array( $archetype_sql ),
				'expected' => $present_archetype,
			),
			'writer_healthy'         => array(
				'read'     => $writer_read,
				'queries'  => array( $slug_sql, $archetype_sql ),
				'expected' => 'unit',
			),
			'structure_healthy'      => array(
				'read'     => $structure_read,
				'queries'  => array( $slug_sql ),
				'expected' => array(
					'version'          => 1,
					'path'             => array( 0 ),
					'index'            => 0,
					'input_signature'  => 'slug:' . $slugs['unit'],
					'term_id'          => $ids['unit'],
					'output_signature' => 'term:' . $ids['unit'],
					'children'         => array(),
				),
			),
			'writer_slug_error'      => array(
				'read'       => $writer_read,
				'queries'    => array( $slug_sql ),
				'fault'      => $slug_sql,
				'error_code' => 'db_error',
			),
			'writer_archetype_error' => array(
				'read'       => $writer_read,
				'queries'    => array( $slug_sql, $archetype_sql ),
				'fault'      => $archetype_sql,
				'error_code' => 'db_error',
			),
			'media_slug_error'       => array(
				'read'       => $media_read,
				'queries'    => array( $slug_sql ),
				'fault'      => $slug_sql,
				'error_code' => 'free_library_taxonomy_resolution_failed',
			),
			'media_archetype_error'  => array(
				'read'       => $media_read,
				'queries'    => array( $slug_sql, $archetype_sql ),
				'fault'      => $archetype_sql,
				'error_code' => 'free_library_taxonomy_resolution_failed',
			),
			'borrowed_direct'        => array(
				'read'     => static fn() => $taxonomy->get_term_id_by_slug_result( $slugs['unit'] ),
				'queries'  => array( $slug_sql ),
				'expected' => $present_id,
			),
			'writer_driver_swap'     => array(
				'read'    => $writer_read,
				'queries' => array( $slug_sql ),
			),
		);
		foreach ( $protocol as $point => $case ) {
			wp_set_current_user( $case['actor'] ?? $users['generic'] );
			$replacement_snapshot = null;
			if ( 'borrowed_direct' === $point ) {
				filecmd_assert( 0 === $database->query( 'START TRANSACTION' ), 'Scalar taxonomy original transaction could not start.' );
				$original_open      = true;
				$original_savepoint = 'fl_scalar_original_' . $token;
				filecmd_assert( 0 === $database->query( $database->prepare( 'SAVEPOINT %i', $original_savepoint ) ) && true === Free_Library_Transaction_State::is_active( $database ), 'Scalar taxonomy original savepoint could not be established.' );
			}
			if ( 'writer_driver_swap' === $point ) {
				$replacement = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
				$replacement->set_prefix( $database->prefix );
				$replacement_connection = $replacement->get_var( 'SELECT CONNECTION_ID()' );
				filecmd_assert( is_numeric( $replacement_connection ) && $replacement_connection !== $connection && DB_NAME === $replacement->get_var( 'SELECT DATABASE()' ) && 0 === $replacement->query( 'START TRANSACTION' ), 'Scalar taxonomy replacement lacks an independent disposable transaction.' );
				$replacement_open      = true;
				$replacement_savepoint = 'fl_scalar_replacement_' . $token;
				filecmd_assert( 0 === $replacement->query( $replacement->prepare( 'SAVEPOINT %i', $replacement_savepoint ) ) && true === Free_Library_Transaction_State::is_active( $replacement ), 'Scalar taxonomy replacement savepoint could not be established.' );
				$replacement->suppress_errors( true );
				filecmd_assert( false === $replacement->query( $fault_sql ) && '' !== $replacement->last_error && array() === $replacement->last_result, 'Scalar taxonomy replacement lacks its actual native diagnostic and empty failure result.' );
				$replacement->suppress_errors( ! $original_suppression );
				$replacement_snapshot = array( $replacement->num_queries, $replacement->last_error, $replacement->last_result, $replacement->suppress_errors );
			}
			if ( str_ends_with( $point, '_stale_error' ) ) {
				$database->last_error = 'Synthetic scalar taxonomy stale entry diagnostic';
			}
			$queries = array();
			$swaps   = 0;
			$in_call = false;
			$observe = static function ( string $query ) use ( $point, $database, $replacement, $normalize, $slug_sql, &$queries, &$swaps, &$in_call ): string {
				if ( $in_call ) {
					$queries[] = $normalize( $query );
					if ( 'writer_driver_swap' === $point && $slug_sql === $normalize( $query ) ) {
						filecmd_assert( ( $GLOBALS['wpdb'] ?? null ) === $database, 'Scalar taxonomy writer lost its original driver before the in-flight read.' );
						++$swaps;
						filecmd_bind_author_database( $replacement );
					}
				}
				return $query;
			};
			$read    = static function () use ( $case, &$in_call ) {
				$in_call = true;
				try {
					return $case['read']();
				} finally {
					$in_call = false;
				}
			};
			$started = hrtime( true );
			add_filter( 'query', $observe, PHP_INT_MIN );
			try {
				if ( isset( $case['fault'] ) ) {
					$selected = static fn( string $query ): bool => $case['fault'] === $normalize( $query );
					filecmd_required_read_fault( $read, $selected, $fault_sql, 'taxonomy_scalar_' . $point, 1, $case['error_code'] );
				} else {
					$response = $read();
					if ( 'writer_driver_swap' === $point ) {
						filecmd_assert( $response instanceof WP_Error && 'db_error' === $response->get_error_code() && array( 'status' => 500 ) === $response->get_error_data(), 'Scalar writer driver swap returned success or partial data.' );
					} else {
						filecmd_assert( $case['expected'] === $response && '' === $database->last_error, 'Scalar taxonomy read lost its exact native value, absence or selected-method proof: ' . $point );
					}
				}
			} finally {
				$elapsed_ms = ( hrtime( true ) - $started ) / 1000000;
				remove_filter( 'query', $observe, PHP_INT_MIN );
				$observe = null;
			}
			filecmd_assert( $case['queries'] === $queries && count( $queries ) === count( array_filter( $queries, static fn( string $query ): bool => 1 === preg_match( '/\A\s*SELECT\b/i', $query ) ) ), 'Scalar taxonomy read changed its exact SELECT order/count or attempted transaction/persistent controls: ' . $point );
			filecmd_assert( $original_suppression === $database->suppress_errors && 0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before, 'Scalar taxonomy read changed original suppression or attempted HTTP/mail.' );
			if ( 'writer_driver_swap' === $point ) {
				$replacement_observed = array( $replacement->num_queries, $replacement->last_error, $replacement->last_result, $replacement->suppress_errors );
				filecmd_assert( 1 === $swaps && $GLOBALS['wpdb'] === $replacement && $replacement_snapshot === $replacement_observed, 'Scalar writer touched the replacement query count, actual native diagnostic/empty result or opposite suppression.' );
			} else {
				filecmd_assert( 0 === $swaps && $GLOBALS['wpdb'] === $database, 'Scalar taxonomy read unexpectedly replaced its original driver.' );
			}
			filecmd_assert( $connection === $database->get_var( 'SELECT CONNECTION_ID()' ) && ( 'borrowed_direct' === $point ) === Free_Library_Transaction_State::is_active( $database ), 'Scalar taxonomy read changed its original physical connection or borrowed transaction posture.' );
			$after = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
			filecmd_assert( $before === $after && '' === $database->last_error, 'Scalar taxonomy reads changed the complete persisted term-table image.' );
			if ( $original_open ) {
				filecmd_assert( 0 === $database->query( $database->prepare( 'RELEASE SAVEPOINT %i', $original_savepoint ) ) && 0 === $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $database ), 'Scalar taxonomy fixture could not release and roll back its original borrowed-read transaction.' );
				$original_open = false;
			}
			if ( $replacement_open ) {
				$replacement_observed = array( $replacement->num_queries, $replacement->last_error, $replacement->last_result, $replacement->suppress_errors );
				filecmd_assert( $replacement_snapshot === $replacement_observed, 'Scalar taxonomy original readback changed the retained replacement.' );
				filecmd_assert( true === Free_Library_Transaction_State::is_active( $replacement ) && 0 === $replacement->query( $replacement->prepare( 'RELEASE SAVEPOINT %i', $replacement_savepoint ) ) && 0 === $replacement->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $replacement ), 'Scalar taxonomy fixture could not release and roll back its own replacement transaction.' );
				$replacement_open = false;
			}
			$cases[ $point ] = array(
				'passed'                          => true,
				'selects'                         => count( $queries ),
				'elapsed_ms'                      => $elapsed_ms,
				'selected_methods'                => true,
				'empty_native_replacement_result' => 'writer_driver_swap' === $point,
			);
		}
	} finally {
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		if ( is_callable( $observe ) ) {
			remove_filter( 'query', $observe, PHP_INT_MIN );
		}
		filecmd_bind_author_database( $database );
		try {
			if ( $original_open ) {
				filecmd_assert( 0 === $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Scalar taxonomy original fixture transaction cleanup failed.' );
			}
			if ( $replacement_open && $replacement instanceof wpdb ) {
				filecmd_assert( 0 === $replacement->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Scalar taxonomy replacement fixture transaction cleanup failed.' );
			}
			foreach ( $owned as $id ) {
				$database->last_error = '';
				$deleted              = $database->delete( $terms_table, array( 'term_id' => $id ), array( '%d' ) );
				filecmd_assert( in_array( $deleted, array( 0, 1 ), true ) && '' === $database->last_error && null === $database->get_var( $database->prepare( 'SELECT term_id FROM %i WHERE term_id = %d', $terms_table, $id ) ) && '' === $database->last_error, 'Scalar taxonomy cleanup retained an owned term.' );
			}
		} finally {
			$database->suppress_errors( $original_suppression );
			wp_set_current_user( $previous_user );
			if ( $replacement instanceof wpdb ) {
				$replacement->close();
			}
		}
	}
	return $cases;
}

/**
 * Prove native taxonomy writes and postread refusal without compensation.
 *
 * The query-filter acknowledgement checkpoint relies on the pinned WordPress
 * filter-before-flush order. Cache observations cover admitted effects only;
 * unit evidence owns the exact shared-completer invocation count.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,array> Bounded native write/postread observations.
 */
function filecmd_taxonomy_write_cases( array $users ): array {
	global $wpdb;

	$database = $wpdb;
	filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $database ), 'Taxonomy writes require the idle disposable database.' );
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-taxonomies-controller.php';
	$previous_user        = get_current_user_id();
	$original_suppression = $database->suppress_errors;
	$terms_table          = filecmd_table( 'terms' );
	$owned                = array();
	$create_slug          = null;
	$replacement          = null;
	$replacement_open     = false;
	$original_open        = false;
	$observe              = null;
	$cache_filter         = null;
	$cases                = array();
	$delete_id            = 0;
	$mail_before          = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$http_calls           = 0;
	$deny_http            = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden', 'External HTTP is unavailable in this fixture.' );
	};
	$cache_specs          = array(
		array( 'free_library_public_cache_version', 'options' ),
		array( 'alloptions', 'options' ),
		array( 'notoptions', 'options' ),
		array( 'last_changed', free_library_public_cache_group() ),
	);
	$object_image         = static function () use ( $cache_specs ): array {
		$image = array();
		foreach ( $cache_specs as [ $key, $group ] ) {
			$found   = false;
			$value   = wp_cache_get( $key, $group, false, $found );
			$image[] = array(
				'found' => $found,
				'value' => $value,
			);
		}
		return $image;
	};
	$restore_objects      = static function ( array $image ) use ( $cache_specs ): void {
		foreach ( $cache_specs as $index => [ $key, $group ] ) {
			if ( $image[ $index ]['found'] ) {
				filecmd_assert( true === wp_cache_set( $key, $image[ $index ]['value'], $group ), 'Taxonomy write cache object preimage could not be restored.' );
			} else {
				wp_cache_delete( $key, $group );
			}
		}
	};
	$entry_objects        = $object_image();
	$entry_option         = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
	filecmd_assert( ( null === $entry_option || is_array( $entry_option ) ) && '' === $database->last_error, 'Taxonomy write cache option preimage is unavailable.' );
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
	try {
		wp_set_current_user( $users['admin'] );
		filecmd_assert( current_user_can( 'manage_options' ), 'Taxonomy writes require the synthetic administrator.' );
		$controller = new Free_Library_REST_Taxonomies_Controller();
		$connection = $database->get_var( 'SELECT CONNECTION_ID()' );
		filecmd_assert( is_numeric( $connection ), 'Taxonomy write original connection identity is unavailable.' );
		$native_handle = $database->dbh;
		filecmd_assert( $native_handle instanceof mysqli, 'Taxonomy write fixture requires its pinned native mysqli handle.' );
		$token                = bin2hex( random_bytes( 8 ) );
		$template_name        = 'Native Taxonomy Template ' . $token;
		$database->last_error = '';
		$inserted             = $database->insert(
			$terms_table,
			array(
				'taxonomy'    => 'content_category',
				'name'        => $template_name,
				'slug'        => sanitize_title( $template_name ),
				'description' => 'Native template description',
				'parent'      => 0,
			)
		);
		$template_id          = (int) $database->insert_id;
		if ( $template_id > 0 ) {
			$owned[] = $template_id;
		}
		filecmd_assert( 1 === $inserted && $template_id > 0 && '' === $database->last_error, 'Taxonomy write native default template seed failed.' );
		$template = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE term_id = %d', $terms_table, $template_id ), ARRAY_A );
		filecmd_assert( is_array( $template ) && '' === $database->last_error, 'Taxonomy write native default template is unavailable.' );
		$normalize     = static fn( string $query ): string => trim( preg_replace( '/\s*=\s*/', '=', preg_replace( '/\s+/', ' ', str_replace( '`', '', $query ) ) ) );
		$term_boundary = '/\b(?:FROM|UPDATE|INTO)\s+[`]?' . preg_quote( $terms_table, '/' ) . '[`]?(?=\s|$)/i';
		$term_dml      = '/\A\s*(?:INSERT\s+INTO|UPDATE|DELETE\s+FROM|REPLACE\s+INTO)\s+[`]?' . preg_quote( $terms_table, '/' ) . '[`]?(?=\s|$)/i';
		$fault_sql     = $database->prepare( 'SELECT %i FROM %i', 'fl_taxonomy_write_missing_probe', $terms_table );
		// Core get_params() reads this option directly while this fixture is installing.
		$request_option_sql = $normalize( $database->prepare( 'SELECT option_value FROM %i WHERE option_name = %s LIMIT 1', $database->options, 'permalink_structure' ) );
		filecmd_assert( true === wp_installing(), 'Taxonomy write fixture requires its known installing-mode core option read.' );
		foreach ( array( 'create', 'type_create', 'update_changed', 'update_unchanged', 'update_zero_mismatch', 'postread_native_error', 'postread_empty', 'driver_replacement', 'borrowed_update', 'bulk_create', 'bulk_postread_native_error', 'bulk_postread_empty', 'bulk_driver_replacement' ) as $point ) {
			$is_bulk        = str_starts_with( $point, 'bulk_' );
			$is_type_create = 'type_create' === $point;
			$taxonomy_name  = $is_type_create ? 'type' : 'content_category';
			$write_point    = $is_bulk ? substr( $point, 5 ) : $point;
			$is_create      = $is_bulk || $is_type_create || 'create' === $point;
			$category_owner = 'content_category' === $taxonomy_name;
			$type_fields    = array(
				'media_type'        => 'document',
				'allowed_formats'   => 'pdf,epub',
				'allowed_roles'     => 'Author,Editor',
				'is_subsidiary'     => '1',
				'show_in_catalogue' => '0',
				'logical_archetype' => 'unit',
			);
			$old_name       = 'Native Taxonomy Before ' . $point . ' ' . $token;
			$name           = 'update_unchanged' === $point ? $old_name : 'Native Taxonomy After ' . $point . ' ' . $token;
			$description    = 'Native taxonomy description ' . $point;
			$slug           = sanitize_title( $name );
			$id             = 0;
			if ( ! $is_create ) {
				$database->last_error = '';
				$seeded               = $database->insert(
					$terms_table,
					array(
						'taxonomy'    => 'content_category',
						'name'        => $old_name,
						'slug'        => sanitize_title( $old_name ),
						'description' => $description,
						'parent'      => 0,
					)
				);
				$id                   = (int) $database->insert_id;
				if ( $id > 0 ) {
					$owned[] = $id;
				}
				filecmd_assert( 1 === $seeded && $id > 0 && '' === $database->last_error, 'Taxonomy write case could not seed its owned row.' );
			}
			$baseline = 'native-taxonomy-write-cache-' . $point . '-' . $token;
			filecmd_assert( true === update_option( 'free_library_public_cache_version', $baseline, false ) && true === wp_cache_set( 'last_changed', $baseline, free_library_public_cache_group() ), 'Taxonomy write cache baseline is unavailable.' );
			$before         = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
			$option_before  = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
			$objects_before = $object_image();
			filecmd_assert( is_array( $before ) && is_array( $option_before ) && $baseline === $option_before['option_value'] && '' === $database->last_error && array() === array_values( array_filter( $before, static fn( array $row ): bool => $is_create && $slug === $row['slug'] && $taxonomy_name === $row['taxonomy'] ) ), 'Taxonomy write full native preimage or unique create identity is unavailable.' );
			if ( $is_create ) {
				$create_slug = $slug;
			}
			$request = new WP_REST_Request( $is_create ? 'POST' : 'PUT', '/free-library/v1/taxonomies/' . $taxonomy_name . '/' . ( $is_bulk ? 'bulk-add' : 'terms' ) );
			if ( $is_bulk || $is_type_create ) {
				$payload = $is_bulk
					? array(
						'terms' => array(
							array(
								'name'  => $name,
								'level' => 'bulk_create' === $point ? '0' : 0,
							),
						),
					)
					: array_merge(
						$type_fields,
						array(
							'name'              => $name,
							'description'       => $description,
							'parent'            => 0,
							'allowed_formats'   => ' pdf, ,epub, ',
							'is_subsidiary'     => 1,
							'show_in_catalogue' => 0,
						)
					);
				$body    = wp_json_encode( $payload );
				filecmd_assert( is_string( $body ), 'Native taxonomy payload must encode as JSON.' );
				$request->set_header( 'content-type', 'application/json' );
				$request->set_url_params( array( 'taxonomy' => $taxonomy_name ) );
				$request->set_body( $body );
			} else {
				$request->set_param( 'taxonomy', 'content_category' );
				foreach ( array(
					'name'        => $name,
					'description' => $description,
					'parent'      => 0,
				) as $key => $value ) {
					$request->set_param( $key, $value );
				}
				if ( ! $is_create ) {
					$request->set_param( 'id', $id );
				}
			}
			$expected_prefix = $is_create ? array() : array( $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s', $terms_table, $id, 'content_category' ) ) );
			if ( $is_bulk ) {
				$expected_prefix[] = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d', $terms_table, 'content_category', $name, 0 ) );
				$expected_prefix[] = $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1', $terms_table, 'content_category', $name ) );
			}
			$expected_prefix[] = $is_create
				? $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s', $terms_table, $slug, $taxonomy_name ) )
				: $normalize( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s AND term_id != %d', $terms_table, 'content_category', $slug, $id ) );
			$expected_prefix[] = 'write';
			$expected_prefix[] = 'postread';
			$post_fields       = $is_bulk ? array( 'term_id', 'taxonomy', 'name', 'slug', 'parent' ) : array( 'term_id', 'taxonomy', 'name', 'slug', 'description', 'parent' );
			if ( $is_type_create ) {
				$post_fields = array_merge( $post_fields, array_keys( $type_fields ) );
			}
			$post_head            = 'SELECT ' . implode( ', ', $post_fields ) . ' FROM ' . $terms_table . ' WHERE term_id=';
			$previous_suppression = $database->suppress_errors( true );
			$call_suppression     = $database->suppress_errors;
			$replacement_snapshot = null;
			if ( 'borrowed_update' === $point ) {
				filecmd_assert( 0 === $database->query( 'START TRANSACTION' ), 'Taxonomy write borrowed transaction could not start.' );
				$original_open      = true;
				$original_savepoint = 'fl_taxonomy_write_original_' . $token;
				filecmd_assert( 0 === $database->query( $database->prepare( 'SAVEPOINT %i', $original_savepoint ) ) && true === Free_Library_Transaction_State::is_active( $database ), 'Taxonomy write borrowed savepoint is unavailable.' );
			}
			if ( 'driver_replacement' === $write_point ) {
				$replacement = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
				$replacement->set_prefix( $database->prefix );
				$replacement_connection = $replacement->get_var( 'SELECT CONNECTION_ID()' );
				filecmd_assert( is_numeric( $replacement_connection ) && $replacement_connection !== $connection && DB_NAME === $replacement->get_var( 'SELECT DATABASE()' ) && 0 === $replacement->query( 'START TRANSACTION' ), 'Taxonomy write replacement lacks its independent disposable transaction.' );
				$replacement_open      = true;
				$replacement_savepoint = 'fl_taxonomy_write_replacement_' . $token;
				filecmd_assert( 0 === $replacement->query( $replacement->prepare( 'SAVEPOINT %i', $replacement_savepoint ) ) && true === Free_Library_Transaction_State::is_active( $replacement ), 'Taxonomy write replacement savepoint is unavailable.' );
				$replacement->suppress_errors( true );
				filecmd_assert( false === $replacement->query( $fault_sql ) && '' !== $replacement->last_error && array() === $replacement->last_result, 'Taxonomy write replacement lacks actual native failure sentinels.' );
				$replacement->suppress_errors( ! $call_suppression );
				$replacement_snapshot = array( $replacement->num_queries, $replacement->last_error, $replacement->last_result, $replacement->suppress_errors );
			}
			$queries          = array();
			$term_trace       = array();
			$write_queries    = array();
			$sent_write       = null;
			$native_write     = null;
			$native_post      = null;
			$awaiting_post    = false;
			$post_matches     = 0;
			$post_query_index = null;
			$write_rewrites   = 0;
			$swaps            = 0;
			$cache_attempts   = 0;
			$cache_token      = null;
			$in_call          = false;
			$capture_post     = static function () use ( $database, $native_handle, &$native_post, &$awaiting_post ): void {
				if ( $awaiting_post ) {
					// The completer clears wpdb's diagnostic before its first query;
					// mysqli error accessors still observe the preceding native SELECT.
					$native_post   = array(
						'count'           => $database->num_rows,
						'wpdb_diagnostic' => $database->last_error,
						'native_errno'    => $native_handle->errno,
						'diagnostic'      => $native_handle->error,
						'rows'            => $database->last_result,
					);
					$awaiting_post = false;
				}
			};
			$observe          = static function ( string $query ) use ( $write_point, $is_create, $database, $replacement, $terms_table, $term_boundary, $term_dml, $normalize, $post_head, $fault_sql, $call_suppression, $capture_post, &$queries, &$term_trace, &$write_queries, &$sent_write, &$native_write, &$awaiting_post, &$post_matches, &$post_query_index, &$write_rewrites, &$swaps, &$owned, &$in_call ): string {
				if ( ! $in_call ) {
					return $query;
				}
				$capture_post();
				$normalized = $normalize( $query );
				$queries[]  = $query;
				if ( 1 === preg_match( $term_dml, $query ) ) {
					$term_trace[]    = 'write';
					$write_queries[] = $query;
					if ( 'update_zero_mismatch' === $write_point ) {
						$query = preg_replace( '/\bWHERE\b.*\z/is', 'WHERE 1 = 0', $query, 1, $write_rewrites );
					}
					$sent_write = $query;
					return $query;
				}
				if ( str_starts_with( $normalized, $post_head ) ) {
					++$post_matches;
					$post_query_index = count( $queries ) - 1;
					$term_trace[]     = 'postread';
					filecmd_assert( ( $GLOBALS['wpdb'] ?? null ) === $database && $call_suppression === $database->suppress_errors && $sent_write === $database->last_query && '' === $database->last_error, 'Taxonomy writer changed owner/suppression or did not reach postread immediately after its native write.' );
					$native_write = array(
						'rows_affected' => $database->rows_affected,
						'insert_id'     => $database->insert_id,
					);
					if ( $is_create && ( is_int( $database->insert_id ) || is_string( $database->insert_id ) ) && (int) $database->insert_id > 0 ) {
						$owned[] = (int) $database->insert_id;
					}
					$awaiting_post = true;
					if ( 'postread_native_error' === $write_point ) {
						return $fault_sql;
					}
					if ( 'postread_empty' === $write_point ) {
						return $query . ' LIMIT 0';
					}
					if ( 'driver_replacement' === $write_point ) {
						++$swaps;
						filecmd_bind_author_database( $replacement );
					}
				} elseif ( 1 === preg_match( $term_boundary, $query ) ) {
					$term_trace[] = $normalized;
				}
				return $query;
			};
			$cache_filter     = static function ( $value, $old ) use ( $database, $baseline, &$cache_attempts, &$cache_token ) {
				++$cache_attempts;
				filecmd_assert( ( $GLOBALS['wpdb'] ?? null ) === $database && $baseline === $old && is_string( $value ) && 1 === preg_match( '/\A[a-f0-9]{32}\z/', $value ), 'Taxonomy write cache effect lost its known baseline, token or original owner.' );
				$cache_token = $value;
				return $value;
			};
			$started          = hrtime( true );
			add_filter( 'query', $observe, PHP_INT_MIN );
			add_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX, 2 );
			try {
				$in_call = true;
				try {
					$response = $is_bulk ? $controller->bulk_add_terms( $request ) : ( $is_create ? $controller->create_term( $request ) : $controller->update_term( $request ) );
				} finally {
					$in_call = false;
				}
				$capture_post();
				$current = $GLOBALS['wpdb'];
				filecmd_assert( $call_suppression === $database->suppress_errors, 'Taxonomy writer changed its original entry suppression.' );
				if ( $replacement instanceof wpdb ) {
					$replacement_observed = array( $replacement->num_queries, $replacement->last_error, $replacement->last_result, $replacement->suppress_errors );
					filecmd_assert( $current === $replacement && 1 === $swaps && $replacement_snapshot === $replacement_observed, 'Taxonomy postread replacement received product queries, controls, diagnostic/result changes or suppression changes.' );
				} else {
					filecmd_assert( $current === $database && 0 === $swaps, 'Taxonomy write unexpectedly changed its original driver.' );
				}
			} finally {
				$elapsed_ms = ( hrtime( true ) - $started ) / 1000000;
				remove_filter( 'query', $observe, PHP_INT_MIN );
				remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX );
				$observe      = null;
				$cache_filter = null;
				filecmd_bind_author_database( $database );
				$database->suppress_errors( $previous_suppression );
			}
			$borrowed_refusal = 'borrowed_update' === $point;
			$expected_ack     = in_array( $point, array( 'update_unchanged', 'update_zero_mismatch' ), true ) ? 0 : 1;
			if ( $category_owner ) {
				$expected_preflight = array_slice( $expected_prefix, 0, -2 );
				$actual_preflight   = array_slice( $term_trace, 0, count( $expected_preflight ) );
				$raw_sequence       = array_values( array_filter( $term_trace, static fn( string $entry ): bool => in_array( $entry, array( 'write', 'postread' ), true ) ) );
				filecmd_assert(
					( $borrowed_refusal ? 0 : 1 ) === $post_matches
					&& ( $borrowed_refusal ? 0 : 1 ) === count( $write_queries )
					&& $expected_preflight === $actual_preflight
					&& ( $borrowed_refusal ? array() === $raw_sequence : array( 'write', 'postread' ) === $raw_sequence )
					&& ( $borrowed_refusal || ( is_array( $native_write ) && $expected_ack === $native_write['rows_affected'] ) )
					&& ( 'update_zero_mismatch' === $write_point ? 1 : 0 ) === $write_rewrites,
					'Category owner changed its controller preflight or raw-writer acknowledgement.'
				);
			} else {
				filecmd_assert( 1 === $post_matches && 1 === count( $write_queries ) && $expected_prefix === $term_trace && is_array( $native_write ) && $expected_ack === $native_write['rows_affected'] && ( 'update_zero_mismatch' === $write_point ? 1 : 0 ) === $write_rewrites, 'Raw taxonomy writer changed its exact term SQL order/count or native acknowledgement.' );
			}
			filecmd_assert( $request_option_sql === $normalize( $queries[0] ), 'Taxonomy writer changed the exact core parameter read.' );
			$post_index = $post_query_index;
			if ( ! $category_owner ) {
				$observed_prefix = array_slice( $queries, 0, $post_index + 1 );
				filecmd_assert( count( $expected_prefix ) + 1 === count( $observed_prefix ) && count( $observed_prefix ) === count( array_filter( $observed_prefix, static fn( string $query ): bool => 1 === preg_match( '/\A\s*(?:SELECT|INSERT|UPDATE)\b/i', $query ) ) ), 'Raw taxonomy writer performed transaction, suppression or other SQL controls before its postread.' );
			}
			foreach ( array_slice( $queries, is_int( $post_index ) ? $post_index + 1 : count( $queries ) ) as $query ) {
				$allowed = 1 === preg_match( '/\A\s*SELECT\b/i', $query )
					|| ( 1 === preg_match( '/\A\s*UPDATE\s+[`]?' . preg_quote( $database->options, '/' ) . '[`]?(?=\s|$)/i', $query ) && str_contains( $query, 'free_library_public_cache_version' ) )
					|| ( $category_owner
						&& 1 === preg_match( '/\A\s*(?:START\s+TRANSACTION|SAVEPOINT|RELEASE\s+SAVEPOINT|COMMIT\s+AND\s+NO\s+CHAIN\s+NO\s+RELEASE|ROLLBACK\s+AND\s+NO\s+CHAIN\s+NO\s+RELEASE|SHOW\s+ERRORS)\b/i', $query ) )
					|| ( ! $category_owner && 1 === preg_match( '/\A\s*(?:SAVEPOINT|RELEASE\s+SAVEPOINT|SHOW\s+ERRORS)\b/i', $query ) );
				filecmd_assert( $allowed, 'Taxonomy postread reached unexplained DML, DDL or transaction controls.' );
			}
			$failure           = $borrowed_refusal || in_array( $write_point, array( 'update_zero_mismatch', 'postread_native_error', 'postread_empty', 'driver_replacement' ), true );
			$native_diagnostic = is_array( $native_post ) ? (string) $native_post['diagnostic'] : '';
			if ( $failure ) {
				filecmd_assert( $response instanceof WP_Error && 'db_error' === $response->get_error_code() && array( 'status' => 500 ) === $response->get_error_data(), 'Taxonomy write refusal returned success, identity markers or a different failure.' );
				$public = wp_json_encode( rest_convert_error_to_response( $response )->get_data() );
				filecmd_assert( is_string( $public ) && ! str_contains( $public, $terms_table ) && ! str_contains( $public, 'fl_taxonomy_write_missing_probe' ) && ! str_contains( $public, $fault_sql ) && 0 === preg_match( '/\b(?:SELECT|INSERT|UPDATE|DELETE|CREATE|ALTER|DROP|TRUNCATE)\b/i', $public ) && ( '' === $native_diagnostic || ! str_contains( $public, $native_diagnostic ) ), 'Taxonomy write refusal exposed its native SQL/diagnostic.' );
			} else {
				$data        = $response instanceof WP_REST_Response ? $response->get_data() : null;
				$expected_id = $is_create ? $native_write['insert_id'] : $id;
				$valid_data  = is_array( $data ) && ( $is_bulk ? array( 'message' ) === array_keys( $data ) && is_string( $data['message'] ) && '' !== $data['message'] : $expected_id === $data['id'] );
				filecmd_assert( $response instanceof WP_REST_Response && ( $is_create && ! $is_bulk ? 201 : 200 ) === $response->get_status() && $valid_data && ( is_int( $expected_id ) || is_string( $expected_id ) ) && (int) $expected_id > 0 && (string) (int) $expected_id === (string) $expected_id, 'Taxonomy write success lost its exact native identity or transport response.' );
				if ( 'bulk_create' === $point ) {
					$delete_id = (int) $native_write['insert_id'];
				}
			}
			$zero_post = in_array( $write_point, array( 'postread_native_error', 'postread_empty' ), true );
			if ( ! $borrowed_refusal ) {
				filecmd_assert( ( 'postread_native_error' === $write_point ? 1054 : 0 ) === $native_post['native_errno'], 'Taxonomy postread did not retain its actual original-handle native SQL status.' );
				filecmd_assert( is_array( $native_post ) && ( $zero_post ? 0 : 1 ) === $native_post['count'] && is_array( $native_post['rows'] ) && array_is_list( $native_post['rows'] ) && ( $zero_post ? 0 : 1 ) === count( $native_post['rows'] ) && ( 'postread_native_error' === $write_point ? '' !== $native_post['diagnostic'] : '' === $native_post['diagnostic'] ), 'Taxonomy write did not retain its actual selected postread outcome.' );
			}
			if ( ! $zero_post && ! $borrowed_refusal ) {
				filecmd_assert( $native_post['rows'][0] instanceof stdClass, 'Taxonomy postread lost its native object.' );
				$post_values   = get_object_vars( $native_post['rows'][0] );
				$post_keys     = array_keys( $post_values );
				$expected_post = array(
					'term_id'     => (string) ( $is_create ? $native_write['insert_id'] : $id ),
					'taxonomy'    => $taxonomy_name,
					'name'        => 'update_zero_mismatch' === $point ? $old_name : $name,
					'slug'        => 'update_zero_mismatch' === $point ? sanitize_title( $old_name ) : $slug,
					'description' => $description,
					'parent'      => '0',
				);
				if ( $is_bulk ) {
					unset( $expected_post['description'] );
				}
				if ( $is_type_create ) {
					$expected_post = array_merge( $expected_post, $type_fields );
				}
				filecmd_assert( $post_fields === $post_keys && $expected_post === $post_values, 'Taxonomy postread changed its exact submitted-field values or projection.' );
			}
			$after          = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
			$expected       = $before;
			$owned_rollback = $category_owner && ( $borrowed_refusal || in_array( $write_point, array( 'postread_native_error', 'postread_empty', 'driver_replacement' ), true ) );
			if ( $is_create && ! $owned_rollback ) {
				$created                = $template;
				$created['term_id']     = (string) $native_write['insert_id'];
				$created['taxonomy']    = $taxonomy_name;
				$created['name']        = $name;
				$created['slug']        = $slug;
				$created['description'] = $is_bulk ? null : $description;
				if ( $is_type_create ) {
					$created = array_merge( $created, $type_fields );
				}
				$expected[] = $created;
				usort( $expected, static fn( array $left, array $right ): int => (int) $left['term_id'] <=> (int) $right['term_id'] );
			} elseif ( ! $is_create && ! $owned_rollback && 'update_zero_mismatch' !== $point ) {
				foreach ( $expected as &$row ) {
					if ( $id === (int) $row['term_id'] ) {
						$row['name']        = $name;
						$row['slug']        = $slug;
						$row['description'] = $description;
						$row['parent']      = '0';
					}
				}
				unset( $row );
			}
			filecmd_assert( $expected === $after && '' === $database->last_error, 'Taxonomy write changed unexpected complete term-table bytes or lost its retained write.' );
			$no_cache = in_array( $write_point, array( 'update_zero_mismatch', 'driver_replacement', 'borrowed_update' ), true ) || ( $category_owner && in_array( $write_point, array( 'postread_native_error', 'postread_empty' ), true ) );
			filecmd_assert( ( $no_cache ? 0 : 1 ) === $cache_attempts, 'Taxonomy write changed its admitted cache-effect count.' );
			$option_after     = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
			$expected_option  = $option_before;
			$expected_objects = $objects_before;
			if ( ! $no_cache ) {
				filecmd_assert( is_string( $cache_token ), 'Taxonomy write did not admit its one cache token.' );
				$expected_option['option_value'] = $cache_token;
				// Installing-mode update_option() preserves the option object-cache preimage.
				$expected_objects[3] = array(
					'found' => true,
					'value' => $cache_token,
				);
			}
			$objects_after = $object_image();
			filecmd_assert( $expected_option === $option_after && '' === $database->last_error && $expected_objects === $objects_after, 'Taxonomy write cache option/object effects differ from their exact admitted images.' );
			filecmd_assert( $connection === $database->get_var( 'SELECT CONNECTION_ID()' ) && $original_suppression === $database->suppress_errors && ( 'borrowed_update' === $point ) === Free_Library_Transaction_State::is_active( $database ), 'Taxonomy write changed original physical connection, suppression or transaction posture.' );
			if ( $original_open ) {
				filecmd_assert( 0 === $database->query( $database->prepare( 'RELEASE SAVEPOINT %i', $original_savepoint ) ) && 0 === $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $database ), 'Taxonomy write fixture could not release/rollback its borrowed transaction.' );
				$original_open = false;
				$rolled_terms  = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
				$rolled_option = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
				filecmd_assert( $before === $rolled_terms && $option_before === $rolled_option && '' === $database->last_error, 'Taxonomy fixture rollback did not restore term and cache database images.' );
				$restore_objects( $objects_before );
				$restored_objects = $object_image();
				filecmd_assert( $objects_before === $restored_objects, 'Taxonomy fixture did not explicitly restore its nontransactional object cache.' );
			}
			if ( $replacement_open ) {
				$replacement_observed = array( $replacement->num_queries, $replacement->last_error, $replacement->last_result, $replacement->suppress_errors );
				filecmd_assert( $replacement_snapshot === $replacement_observed && true === Free_Library_Transaction_State::is_active( $replacement ) && 0 === $replacement->query( $replacement->prepare( 'RELEASE SAVEPOINT %i', $replacement_savepoint ) ) && 0 === $replacement->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $replacement ), 'Taxonomy fixture could not preserve then release/rollback its own replacement transaction.' );
				$replacement_open = false;
				$replacement->close();
				$replacement = null;
			}
			filecmd_assert( 0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before, 'Taxonomy write attempted HTTP or mail effects.' );
			$cases[ $point ] = array(
				'passed'                => true,
				'native_rows_affected'  => is_array( $native_write ) ? $native_write['rows_affected'] : null,
				'postread_rows'         => is_array( $native_post ) ? $native_post['count'] : 0,
				'postread_native_errno' => is_array( $native_post ) ? $native_post['native_errno'] : 0,
				'wpdb_diagnostic_cleared_before_checkpoint' => 'postread_native_error' === $write_point && is_array( $native_post ) && '' === $native_post['wpdb_diagnostic'],
				'cache_effects'         => $cache_attempts,
				'elapsed_ms'            => $elapsed_ms,
			);
		}

		$relations_table = filecmd_table( 'term_relationships' );
		$items_table     = filecmd_table( 'items' );
		$delete_baseline = 'native-taxonomy-delete-cache-' . $token;
		filecmd_assert( $delete_id > 0 && true === update_option( 'free_library_public_cache_version', $delete_baseline, false ) && true === wp_cache_set( 'last_changed', $delete_baseline, free_library_public_cache_group() ), 'Taxonomy deletion cache baseline is unavailable.' );
		$delete_before    = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A );
		$relations_before = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY item_id ASC, term_id ASC', $relations_table ), ARRAY_A );
		$items_before     = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY id ASC', $items_table ), ARRAY_A );
		$option_before    = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
		$objects_before   = $object_image();
		filecmd_assert( is_array( $delete_before ) && is_array( $relations_before ) && is_array( $items_before ) && is_array( $option_before ) && '' === $database->last_error && array() === array_values( array_filter( $relations_before, static fn( array $row ): bool => $delete_id === (int) $row['term_id'] ) ), 'Taxonomy deletion needs its exact unreferenced owned-row preimage.' );

		$invalid_payloads = array(
			'bulk_invalid_payload' => array(
				'taxonomy' => 'content_category',
				'route'    => 'bulk-add',
				'callback' => 'bulk_add_terms',
				'payload'  => array(
					'terms' => array(
						array(
							'name'  => 'Native Admission Root ' . $token,
							'level' => 0,
						),
						array(
							'name'  => 'Native Admission Child ' . $token,
							'level' => 1,
						),
						'malformed later row',
						array(
							'name'  => 'Native Admission Later ' . $token,
							'level' => 0,
						),
					),
				),
			),
			'type_invalid_payload' => array(
				'taxonomy' => 'type',
				'route'    => 'terms',
				'callback' => 'create_term',
				'payload'  => array(
					'name'          => 'Native Admission Type ' . $token,
					'allowed_roles' => array( 'Author', 'Editor' ),
				),
			),
		);
		foreach ( $invalid_payloads as $point => $invalid_case ) {
			$invalid_request = new WP_REST_Request( 'POST', '/free-library/v1/taxonomies/' . $invalid_case['taxonomy'] . '/' . $invalid_case['route'] );
			$invalid_body    = wp_json_encode( $invalid_case['payload'] );
			filecmd_assert( is_string( $invalid_body ), 'Native malformed payload must encode as JSON.' );
			$invalid_request->set_header( 'content-type', 'application/json' );
			$invalid_request->set_url_params( array( 'taxonomy' => $invalid_case['taxonomy'] ) );
			$invalid_request->set_body( $invalid_body );
			$invalid_queries = array();
			$observe         = static function ( string $query ) use ( $normalize, &$invalid_queries ): string {
				$invalid_queries[] = $normalize( $query );
				return $query;
			};
			$started         = hrtime( true );
			add_filter( 'query', $observe, PHP_INT_MIN );
			try {
				$invalid_response = $controller->{$invalid_case['callback']}( $invalid_request );
			} finally {
				$elapsed_ms = ( hrtime( true ) - $started ) / 1000000;
				remove_filter( 'query', $observe, PHP_INT_MIN );
				$observe = null;
			}
			$invalid_expected = array(
				'error_code' => 'bad_request',
				'status'     => 400,
			);
			filecmd_assert( $invalid_response instanceof WP_Error && filecmd_error( $invalid_response ) === $invalid_expected && 'Invalid data provided.' === $invalid_response->get_error_message() && array( $request_option_sql ) === $invalid_queries, 'Malformed taxonomy JSON must refuse the complete request before any term SQL or persistent controls.' );
			filecmd_assert( $delete_before === $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A ) && $relations_before === $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY item_id ASC, term_id ASC', $relations_table ), ARRAY_A ) && $items_before === $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY id ASC', $items_table ), ARRAY_A ) && $option_before === $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A ) && $objects_before === $object_image() && '' === $database->last_error, 'Rejected taxonomy payload changed table or cache images before complete admission.' );
			filecmd_assert( ( $GLOBALS['wpdb'] ?? null ) === $database && $connection === $database->get_var( 'SELECT CONNECTION_ID()' ) && false === Free_Library_Transaction_State::is_active( $database ) && $original_suppression === $database->suppress_errors && 0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before, 'Rejected taxonomy payload changed driver, connection, transaction, suppression or external effects.' );
			$cases[ $point ] = array(
				'passed'     => true,
				'selects'    => count( $invalid_queries ),
				'elapsed_ms' => $elapsed_ms,
			);
		}

		$delete_request = new WP_REST_Request( 'DELETE', '/free-library/v1/taxonomies/content_category/terms/' . $delete_id );
		$delete_request->set_param( 'taxonomy', 'content_category' );
		$delete_request->set_param( 'id', $delete_id );
		$delete_queries = array();
		$cache_attempts = 0;
		$cache_token    = null;
		$observe        = static function ( string $query ) use ( &$delete_queries ): string {
			$delete_queries[] = $query;
			return $query;
		};
		$cache_filter   = static function ( $value, $old ) use ( $database, $delete_baseline, &$cache_attempts, &$cache_token ) {
			++$cache_attempts;
			filecmd_assert( ( $GLOBALS['wpdb'] ?? null ) === $database && $delete_baseline === $old && is_string( $value ) && 1 === preg_match( '/\A[a-f0-9]{32}\z/', $value ), 'Taxonomy deletion cache lost its original owner, baseline or token.' );
			$cache_token = $value;
			return $value;
		};
		$started        = hrtime( true );
		add_filter( 'query', $observe, PHP_INT_MIN );
		add_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX, 2 );
		try {
			$delete_response = $controller->delete_term( $delete_request );
		} finally {
			$elapsed_ms = ( hrtime( true ) - $started ) / 1000000;
			remove_filter( 'query', $observe, PHP_INT_MIN );
			remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX );
			$observe      = null;
			$cache_filter = null;
		}
		$delete_data = $delete_response instanceof WP_REST_Response ? $delete_response->get_data() : null;
		filecmd_assert( $delete_response instanceof WP_REST_Response && 200 === $delete_response->get_status() && is_array( $delete_data ) && $delete_id === $delete_data['id'], 'Taxonomy deletion lost its confirmed response.' );
		$commit_index = null;
		$cache_index  = null;
		$deletes      = array();
		foreach ( $delete_queries as $index => $query ) {
			$normalized = $normalize( $query );
			if ( 'COMMIT AND NO CHAIN NO RELEASE' === $normalized ) {
				filecmd_assert( null === $commit_index, 'Taxonomy deletion committed more than once.' );
				$commit_index = $index;
			} elseif ( str_starts_with( $normalized, 'DELETE FROM ' ) ) {
				$deletes[] = str_starts_with( $normalized, 'DELETE FROM ' . $relations_table . ' ' ) ? 'relationships' : ( str_starts_with( $normalized, 'DELETE FROM ' . $terms_table . ' ' ) ? 'term' : 'unexpected' );
			} elseif ( str_starts_with( $normalized, 'UPDATE ' . $database->options . ' ' ) && str_contains( $query, 'free_library_public_cache_version' ) ) {
				filecmd_assert( null === $cache_index, 'Taxonomy deletion changed its cache option more than once.' );
				$cache_index = $index;
			} else {
				filecmd_assert( 0 === preg_match( '/\A\s*(?:INSERT|UPDATE|REPLACE|CREATE|ALTER|DROP|TRUNCATE)\b/i', $query ), 'Taxonomy deletion reached unexplained writes or DDL.' );
			}
		}
		filecmd_assert( array( 'relationships', 'term' ) === $deletes && is_int( $commit_index ) && is_int( $cache_index ) && $commit_index < $cache_index && 1 === $cache_attempts, 'Taxonomy deletion must commit its exact removals before one cache effect.' );
		$delete_expected = array_values( array_filter( $delete_before, static fn( array $row ): bool => $delete_id !== (int) $row['term_id'] ) );
		filecmd_assert( $delete_expected === $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC', $terms_table ), ARRAY_A ) && $relations_before === $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY item_id ASC, term_id ASC', $relations_table ), ARRAY_A ) && $items_before === $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY id ASC', $items_table ), ARRAY_A ) && '' === $database->last_error, 'Taxonomy deletion changed unexpected complete table images.' );
		filecmd_assert( is_string( $cache_token ), 'Taxonomy deletion cache token is unavailable.' );
		$option_before['option_value'] = $cache_token;
		$objects_before[3]             = array(
			'found' => true,
			'value' => $cache_token,
		);
		filecmd_assert( $option_before === $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A ) && $objects_before === $object_image() && '' === $database->last_error, 'Taxonomy deletion changed unexpected option/object cache images.' );
		filecmd_assert( ( $GLOBALS['wpdb'] ?? null ) === $database && $connection === $database->get_var( 'SELECT CONNECTION_ID()' ) && false === Free_Library_Transaction_State::is_active( $database ) && $original_suppression === $database->suppress_errors && 0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before, 'Taxonomy deletion changed owner, connection, transaction, suppression or external effects.' );
		$cases['delete_after_commit'] = array(
			'passed'        => true,
			'cache_effects' => $cache_attempts,
			'elapsed_ms'    => $elapsed_ms,
		);
	} finally {
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		if ( is_callable( $observe ) ) {
			remove_filter( 'query', $observe, PHP_INT_MIN );
		}
		if ( is_callable( $cache_filter ) ) {
			remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX );
		}
		filecmd_bind_author_database( $database );
		try {
			if ( $original_open ) {
				filecmd_assert( 0 === $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Taxonomy write original transaction cleanup failed.' );
			}
			if ( $replacement_open && $replacement instanceof wpdb ) {
				filecmd_assert( 0 === $replacement->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Taxonomy write replacement transaction cleanup failed.' );
			}
			if ( is_string( $create_slug ) ) {
				$created_id = $database->get_var( $database->prepare( 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s', $terms_table, 'content_category', $create_slug ) );
				filecmd_assert( ( null === $created_id || ( is_string( $created_id ) && (string) (int) $created_id === $created_id && (int) $created_id > 0 ) ) && '' === $database->last_error, 'Taxonomy write owned-create cleanup lookup is uncertain.' );
				if ( null !== $created_id ) {
					$owned[] = (int) $created_id;
				}
			}
			foreach ( array_unique( $owned ) as $id ) {
				$database->last_error = '';
				$deleted              = $database->delete( $terms_table, array( 'term_id' => $id ), array( '%d' ) );
				filecmd_assert( in_array( $deleted, array( 0, 1 ), true ) && '' === $database->last_error && null === $database->get_var( $database->prepare( 'SELECT term_id FROM %i WHERE term_id = %d', $terms_table, $id ) ) && '' === $database->last_error, 'Taxonomy write cleanup retained an owned row.' );
			}
			if ( null === $entry_option ) {
				filecmd_assert( false !== $database->delete( $database->options, array( 'option_name' => 'free_library_public_cache_version' ), array( '%s' ) ), 'Taxonomy write cache option cleanup failed.' );
			} else {
				filecmd_assert( false !== $database->update( $database->options, $entry_option, array( 'option_id' => $entry_option['option_id'] ) ), 'Taxonomy write cache option preimage could not be restored.' );
			}
			$restored_option = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
			filecmd_assert( $entry_option === $restored_option && '' === $database->last_error, 'Taxonomy write cache database preimage was not restored exactly.' );
		} finally {
			try {
				$restore_objects( $entry_objects );
			} finally {
				$database->suppress_errors( $original_suppression );
				wp_set_current_user( $previous_user );
				if ( $replacement instanceof wpdb ) {
					$replacement->close();
				}
			}
		}
	}
	return $cases;
}

/**
 * Rehearse stable pagination for equal-title collection index rows.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,mixed> Bounded native page-order evidence.
 */
function filecmd_collection_index_read_cases( array $users ): array {
	global $wpdb;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Native SQL seeds, observes and removes only fixture-owned rows on the disposable database.
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-collections-controller.php';
	$original               = $wpdb;
	$tables                 = array(
		'collections'              => filecmd_table( 'collections' ),
		'collection_relationships' => filecmd_table( 'collection_relationships' ),
		'items'                    => filecmd_table( 'items' ),
		'terms'                    => filecmd_table( 'terms' ),
	);
	$previous_user          = get_current_user_id();
	$original_suppression   = $original->suppress_errors;
	$mail_before            = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$http_calls             = 0;
	$http_filter_active     = false;
	$owned_ids              = array();
	$seed_rows              = array();
	$before_seed            = array();
	$has_before_seed        = false;
	$with_owned_rows        = array();
	$measurements           = array();
	$deny_http              = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden', 'External HTTP is unavailable in this fixture.' );
	};
	$native_integer_matches = static function ( $value, int $expected ): bool {
		return $value === $expected || ( is_string( $value ) && (string) $expected === $value );
	};
	$native_image           = static function ( wpdb $database ) use ( $tables ): array {
		$image = array();
		foreach ( $tables as $logical => $table ) {
			$database->last_error = '';
			if ( 'collection_relationships' === $logical ) {
				$query = $database->prepare( 'SELECT * FROM %i ORDER BY collection_id ASC, item_id ASC LIMIT 10001', $table );
			} elseif ( 'terms' === $logical ) {
				$query = $database->prepare( 'SELECT * FROM %i ORDER BY term_id ASC LIMIT 10001', $table );
			} else {
				$query = $database->prepare( 'SELECT * FROM %i ORDER BY id ASC LIMIT 10001', $table );
			}
			$rows = is_string( $query ) ? $database->get_results( $query, ARRAY_A ) : false;
			filecmd_assert(
				is_array( $rows )
				&& array_is_list( $rows )
				&& count( $rows ) <= 10000
				&& '' === (string) $database->last_error,
				'Bounded collection-index native table image failed or exceeded its row limit: ' . $logical
			);
			$image[ $logical ] = $rows;
		}
		return $image;
	};
	$is_write_or_control    = static function ( string $query ): bool {
		return 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET|LOCK|UNLOCK)\b/i', $query );
	};

	try {
		filecmd_assert(
			1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME )
			&& $original instanceof wpdb
			&& ( $GLOBALS['wpdb'] ?? null ) === $original
			&& is_bool( $original_suppression )
			&& '' === (string) $original->last_error
			&& false === Free_Library_Transaction_State::is_active( $original ),
			'Collection-index rehearsal requires its current idle disposable database.'
		);
		filecmd_assert(
			isset( $users['admin'] )
			&& is_int( $users['admin'] )
			&& $users['admin'] > 0
			&& user_can( $users['admin'], 'manage_options' ),
			'Collection-index rehearsal requires the runner-owned administrator principal.'
		);
		$admin_id = $users['admin'];

		$before_seed     = $native_image( $original );
		$has_before_seed = true;
		wp_set_current_user( $admin_id );
		$collections_table = $tables['collections'];
		$token             = bin2hex( random_bytes( 8 ) );
		$title             = 'Native Equal Title Collection ' . $token;
		$created           = gmdate( 'Y-m-d H:i:s' );
		$collection_seeds  = array(
			array(
				'slug' => sanitize_title( 'native-tied-' . $token . '-a' ),
			),
			array(
				'slug' => sanitize_title( 'native-tied-' . $token . '-b' ),
			),
		);
		foreach ( $collection_seeds as $seed ) {
			$inserted      = $original->insert(
				$collections_table,
				array(
					'bp_group_id'   => 0,
					'parent_id'     => 0,
					'term_id'       => 0,
					'title'         => $title,
					'slug'          => $seed['slug'],
					'description'   => '',
					'display_mode'  => 'items',
					'author_id'     => $users['admin'],
					'visibility'    => 'private',
					'sharing_token' => null,
					'date_created'  => $created,
					'date_modified' => $created,
				),
				array( '%d', '%d', '%d', '%s', '%s', '%s', '%s', '%d', '%s', '%s', '%s', '%s' )
			);
			$collection_id = (int) $original->insert_id;
			if ( 1 === $inserted && $collection_id > 0 ) {
				$owned_ids[] = $collection_id;
			}
			filecmd_assert(
				1 === $inserted
				&& $collection_id > 0
				&& '' === (string) $original->last_error,
				'Native tied collection row could not be created in its disposable database.'
			);
			$row         = filecmd_row( $collections_table, $collection_id );
			$seed_rows[] = $row;
			filecmd_assert(
				$native_integer_matches( $row['id'] ?? null, $collection_id )
				&& array_key_exists( 'title', $row )
				&& $title === $row['title']
				&& array_key_exists( 'slug', $row )
				&& $seed['slug'] === $row['slug']
				&& array_key_exists( 'description', $row )
				&& '' === $row['description']
				&& 'items' === ( $row['display_mode'] ?? null )
				&& $native_integer_matches( $row['author_id'] ?? null, $users['admin'] )
				&& 'private' === ( $row['visibility'] ?? null )
				&& $native_integer_matches( $row['bp_group_id'] ?? null, 0 )
				&& $native_integer_matches( $row['parent_id'] ?? null, 0 )
				&& $native_integer_matches( $row['term_id'] ?? null, 0 )
				&& array_key_exists( 'sharing_token', $row )
				&& null === $row['sharing_token']
				&& array_key_exists( 'date_created', $row )
				&& $created === $row['date_created']
				&& array_key_exists( 'date_modified', $row )
				&& $created === $row['date_modified'],
				'Native tied collection preimage did not retain its exact metadata, owner or schema-valid dates.'
			);
		}
		filecmd_assert(
			2 === count( $owned_ids )
			&& $owned_ids[0] < $owned_ids[1]
			&& $seed_rows[0]['title'] === $seed_rows[1]['title']
			&& $seed_rows[0]['slug'] !== $seed_rows[1]['slug'],
			'Native tied collection seeds do not provide two ordered IDs with one title and unique slugs.'
		);
		$expected_image                = $before_seed;
		$expected_image['collections'] = array_merge( $before_seed['collections'], $seed_rows );
		usort(
			$expected_image['collections'],
			static function ( array $left, array $right ): int {
				return (int) ( $left['id'] ?? 0 ) <=> (int) ( $right['id'] ?? 0 );
			}
		);
		$with_owned_rows = $native_image( $original );
		filecmd_assert(
			$with_owned_rows === $expected_image
			&& '' === (string) $original->last_error,
			'Collection-index seeding changed unrelated rows or did not produce the exact owned-row image.'
		);

		$low_id             = $owned_ids[0];
		$high_id            = $owned_ids[1];
		$include_ids        = array( $low_id, $high_id );
		$http_filter_active = true;
		add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		$controller  = new Free_Library_REST_Collections_Controller();
		$queries     = array();
		$run_read    = static function ( int $page, string $label ) use ( $controller, $include_ids, $admin_id, $original, &$queries, &$http_calls, $mail_before, $is_write_or_control ): array {
			$request = new WP_REST_Request( 'GET', '/free-library/v1/collections' );
			$request->set_param( 'include', $include_ids );
			$request->set_param( 'page', $page );
			$request->set_param( 'per_page', 1 );
			$query_start        = count( $queries );
			$driver_before      = $GLOBALS['wpdb'] ?? null;
			$user_before        = get_current_user_id();
			$suppression_before = $original->suppress_errors;
			$error_before       = $original->last_error;
			$http_before        = $http_calls;
			$mail_before_read   = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
			filecmd_assert(
				$driver_before === $original
				&& $user_before === $admin_id
				&& $suppression_before === $original->suppress_errors
				&& '' === (string) $error_before
				&& false === Free_Library_Transaction_State::is_active( $original ),
				'Collection-index call did not start from the owned admin, original driver and idle clean state: ' . $label
			);
			$observer = static function ( string $query ) use ( &$queries ): string {
				$queries[] = $query;
				return $query;
			};
			add_filter( 'query', $observer, PHP_INT_MAX );
			try {
				$response = $controller->get_collections( $request );
			} finally {
				remove_filter( 'query', $observer, PHP_INT_MAX );
			}
			$observed_queries = array_slice( $queries, $query_start );
			$user_after       = get_current_user_id();
			$mail_after_read  = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
			filecmd_assert(
				$driver_before === $original
				&& ( $GLOBALS['wpdb'] ?? null ) === $original
				&& $user_before === $user_after
				&& $suppression_before === $original->suppress_errors
				&& $error_before === $original->last_error
				&& false === Free_Library_Transaction_State::is_active( $original ),
				'Collection-index read changed its driver, principal, error/suppression state or idle transaction: ' . $label
			);
			filecmd_assert(
				$http_before === $http_calls
				&& $mail_before_read === $mail_after_read
				&& array() === array_values( array_filter( $observed_queries, $is_write_or_control ) ),
				'Collection-index read attempted a write, transaction control or external HTTP/mail effect: ' . $label
			);
			return array(
				'response' => $response,
				'queries'  => $observed_queries,
			);
		};
		$assert_page = static function ( array $observed, int $expected_offset, ?int $expected_id, string $label ) use ( $tables, $low_id, $high_id, $title, $seed_rows, $native_integer_matches, $native_image, $with_owned_rows, $original ) {
			$response = $observed['response'];
			$data     = $response instanceof WP_REST_Response ? $response->get_data() : null;
			filecmd_assert(
				$response instanceof WP_REST_Response
				&& 200 === $response->get_status()
				&& is_array( $data ),
				'Native collection-index page did not return a 200 array response: ' . $label
			);
			if ( null === $expected_id ) {
				filecmd_assert( array() === $data, 'Native collection-index end page was not empty: ' . $label );
			} else {
				filecmd_assert( 1 === count( $data ) && is_array( $data[0] ), 'Native collection-index page did not return one collection: ' . $label );
				$row           = $data[0];
				$expected_slug = $seed_rows[ $expected_id === $low_id ? 0 : 1 ]['slug'];
				filecmd_assert(
					$native_integer_matches( $row['id'] ?? null, $expected_id )
					&& array_key_exists( 'title', $row )
					&& $title === $row['title']
					&& array_key_exists( 'slug', $row )
					&& $expected_slug === $row['slug']
					&& array_key_exists( 'item_count', $row )
					&& is_int( $row['item_count'] )
					&& 0 === $row['item_count']
					&& array_key_exists( 'preview_images', $row )
					&& array() === $row['preview_images'],
					'Native collection-index summary changed its identity, empty item count or previews: ' . $label
				);
			}
			$collections_table = $tables['collections'];
			$main_pattern      = '/\A\s*SELECT\s+c\.\*\s+FROM\s+' . preg_quote( $collections_table, '/' ) . '\s+c\b/i';
			$main_queries      = array_values(
				array_filter(
					$observed['queries'],
					static function ( string $query ) use ( $main_pattern ): bool {
						return 1 === preg_match( $main_pattern, $query );
					}
				)
			);
			filecmd_assert( 1 === count( $main_queries ), 'Native page did not issue exactly one main prepared collection query: ' . $label );
			$main_query = $main_queries[0];
			filecmd_assert(
				1 === preg_match( '/\bc\.id\s+IN\s*\(\s*' . $low_id . '\s*,\s*' . $high_id . '\s*\)/i', $main_query )
				&& 1 === preg_match( '/\bORDER\s+BY\s+c\.title\s+ASC\s*,\s*c\.id\s+ASC\s+LIMIT\s+1\s+OFFSET\s+' . $expected_offset . '\s*\z/i', $main_query ),
				'Observed native main SQL did not preserve the exact owned IDs, deterministic tie order and page offset: ' . $label
			);
			filecmd_assert(
				$with_owned_rows === $native_image( $original )
				&& '' === (string) $original->last_error,
				'Collection-index read changed one of the four complete native table images: ' . $label
			);
			return null === $expected_id ? null : $data[0]['id'];
		};

		$page_one        = $assert_page( $run_read( 1, 'page_one' ), 0, $low_id, 'page_one' );
		$page_two        = $assert_page( $run_read( 2, 'page_two' ), 1, $high_id, 'page_two' );
		$page_end        = $assert_page( $run_read( 3, 'page_end' ), 2, null, 'page_end' );
		$page_two_repeat = $assert_page( $run_read( 2, 'page_two_repeat' ), 1, $high_id, 'page_two_repeat' );
		filecmd_assert(
			$native_integer_matches( $page_one, $low_id ),
			'Collection-index page one did not retain its native ordered low ID.'
		);
		$mail_after = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
		filecmd_assert(
			$page_two === $page_two_repeat
			&& null === $page_end
			&& 0 === $http_calls
			&& $mail_before === $mail_after,
			'Collection-index repeat/end page or external-effect witness changed.'
		);
		$measurements = array(
			'equal_title_collection_ids' => array( $low_id, $high_id ),
			'native_page_ids'            => array(
				'page_1'        => $page_one,
				'page_2'        => $page_two,
				'page_3'        => $page_end,
				'page_2_repeat' => $page_two_repeat,
			),
			'observed_page_offsets'      => array( 0, 1, 2, 1 ),
		);
	} finally {
		if ( $http_filter_active ) {
			remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		}
		filecmd_bind_author_database( $original );
		try {
			$cleanup_failures = array();
			if ( '' !== (string) $original->last_error ) {
				$cleanup_failures[]   = 'a native database diagnostic remained before owned-row cleanup';
				$original->last_error = '';
			}
			if ( Free_Library_Transaction_State::is_active( $original ) ) {
				$rollback = $original->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				if ( 0 !== $rollback || '' !== (string) $original->last_error || Free_Library_Transaction_State::is_active( $original ) ) {
					$cleanup_failures[] = 'an unexpected transaction could not be returned to idle';
				}
			}
			foreach ( $owned_ids as $collection_id ) {
				$original->last_error = '';
				$deleted              = $original->delete( $tables['collections'], array( 'id' => $collection_id ), array( '%d' ) );
				$delete_error         = $original->last_error;
				$remaining            = $original->get_var( $original->prepare( 'SELECT id FROM %i WHERE id = %d', $tables['collections'], $collection_id ) );
				$read_error           = $original->last_error;
				if ( 1 !== $deleted || '' !== (string) $delete_error || null !== $remaining || '' !== (string) $read_error ) {
					$cleanup_failures[] = 'a tracked owned collection row was not deleted and read back cleanly';
				}
			}
			if ( $has_before_seed ) {
				try {
					if ( $before_seed !== $native_image( $original ) ) {
						$cleanup_failures[] = 'the exact four-table entry image was not restored';
					}
				} catch ( Throwable $exception ) {
					$cleanup_failures[] = 'the complete four-table post-cleanup image could not be proven';
				}
			}
			filecmd_assert( array() === $cleanup_failures, 'Collection-index owned cleanup failed: ' . implode( '; ', $cleanup_failures ) );
		} finally {
			$original->suppress_errors( $original_suppression );
			wp_set_current_user( $previous_user );
		}
	}
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
	return $measurements;
}

/**
 * Prove finite descriptor failures and independent admitted projections natively.
 *
 * @param array<string,int> $users Synthetic WordPress principals.
 * @return array<string,mixed> Current descriptor read measurements.
 */
function filecmd_descriptor_read_cases( array $users ): array {
	global $wpdb;

	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-bibliography-service.php';
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-document-resource-service.php';
	filecmd_assert(
		1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME )
		&& false === Free_Library_Transaction_State::is_active( $wpdb ),
		'Descriptor reads require the idle disposable database.'
	);
	$database             = $wpdb;
	$original_suppression = $database->suppress_errors;
	filecmd_assert( $database instanceof wpdb && is_bool( $original_suppression ) && $GLOBALS['wpdb'] === $database, 'Descriptor policy proof requires the original native driver and suppression state.' );
	$previous_user    = get_current_user_id();
	$mail_before      = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$http_calls       = 0;
	$option_missing   = new stdClass();
	$previous_options = array();
	$deny_http        = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden', 'External HTTP is unavailable in this fixture.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
	try {
		wp_set_current_user( $users['admin'] );
		filecmd_assert(
			true === Free_Library_Migration::seed_default_types( Free_Library_Migration::SEED_MODE_INITIALIZE_MISSING )
			&& '' === (string) $wpdb->last_error,
			'Descriptor fixture default types could not be initialized.'
		);
		foreach ( array( 'free_library_catalogue_visibility', 'free_library_access_visibility' ) as $name ) {
			$previous_options[ $name ] = get_option( $name, $option_missing );
			update_option( $name, 'public' );
			filecmd_assert( 'public' === get_option( $name ), 'Descriptor fixture exposure is unavailable.' );
		}
		$items_table     = filecmd_table( 'items' );
		$versions_table  = filecmd_table( 'item_versions' );
		$relations_table = filecmd_table( 'item_relations' );
		$credits_table   = filecmd_table( 'item_author_relationships' );
		$authors_table   = filecmd_table( 'authors' );
		$terms_table     = filecmd_table( 'terms' );
		$term_rel_table  = filecmd_table( 'term_relationships' );
		$suffix          = bin2hex( random_bytes( 6 ) );
		$target          = filecmd_item( 'descriptor-target-' . $suffix, $users['admin'], 'publish', 'public' );
		$source          = filecmd_item( 'descriptor-source-' . $suffix, $users['admin'], 'publish', 'public' );
		$peer            = filecmd_item( 'descriptor-peer-' . $suffix, $users['admin'], 'publish', 'public' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Admit the existing canonical public type before seeding this disposable catalogue item.
		$book_type = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE taxonomy = %s AND slug = %s AND show_in_catalogue = 1 AND is_subsidiary = 0', $terms_table, 'type', 'book' ), ARRAY_A );
		filecmd_assert( is_array( $book_type ) && (int) $book_type['term_id'] > 0 && '' === $wpdb->last_error, 'Descriptor fixture requires the existing catalogued Book type.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Give only the fixture-owned target its required public primary type.
		$inserted = $wpdb->insert(
			$term_rel_table,
			array(
				'item_id' => $target,
				'term_id' => (int) $book_type['term_id'],
			)
		);
		filecmd_assert( 1 === $inserted && '' === $wpdb->last_error, 'Descriptor public-type association seed failed.' );
		foreach ( array( $target, $source, $peer ) as $item_id ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Configure only fixture-owned synthetic rows before the read matrix.
			$updated = $wpdb->update(
				$items_table,
				array(
					'translation_group_id' => 'descriptor-group-' . $suffix,
					'access_level'         => 'public',
				),
				array( 'id' => $item_id )
			);
			filecmd_assert( 1 === $updated && '' === $wpdb->last_error, 'Descriptor group seed failed.' );
		}
		// A public literal avoids DNS during real URL validation; the HTTP guard prevents any delivery.
		$source_url = 'https://1.1.1.1/fixture/descriptor-' . $suffix . '.pdf';
		filecmd_assert( wp_http_validate_url( $source_url ) === $source_url, 'Descriptor fixture URL is not admitted by native WordPress validation.' );
		$version = filecmd_version( $target, $users['admin'], 'descriptor.pdf', $source_url, null, array( 'source_type' => 'url' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed one typed edge in the disposable fixture only.
		$inserted = $wpdb->insert(
			$relations_table,
			array(
				'parent_item_id'    => $target,
				'child_item_id'     => $source,
				'relation_type'     => 'translation_of',
				'relation_metadata' => null,
				'menu_order'        => 0,
			)
		);
		$edge     = (int) $wpdb->insert_id;
		filecmd_assert( 1 === $inserted && $edge > 0 && '' === $wpdb->last_error, 'Descriptor edge seed failed.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed one synthetic bibliographic contributor in the disposable database.
		$inserted = $wpdb->insert(
			$authors_table,
			array(
				'name'          => 'Native descriptor contributor',
				'slug'          => 'descriptor-credit-' . $suffix,
				'author_type'   => 'custom',
				'entity_type'   => 'person',
				'is_structured' => 0,
				'date_created'  => gmdate( 'Y-m-d H:i:s' ),
				'date_modified' => gmdate( 'Y-m-d H:i:s' ),
			)
		);
		$author   = (int) $wpdb->insert_id;
		filecmd_assert( 1 === $inserted && $author > 0 && '' === $wpdb->last_error, 'Descriptor author seed failed.' );
		$credit_ids = array();
		foreach ( array(
			$target => 'author',
			$source => 'translator',
		) as $item_id => $role ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed fixture-only printed credits before any observed GET.
			$inserted     = $wpdb->insert(
				$credits_table,
				array(
					'item_id'      => $item_id,
					'author_id'    => $author,
					'author_role'  => $role,
					'display_name' => 'Native ' . $role . ' credit',
					'sort_order'   => 0,
				)
			);
			$credit_ids[] = (int) $wpdb->insert_id;
			filecmd_assert( 1 === $inserted && $wpdb->insert_id > 0 && '' === $wpdb->last_error, 'Descriptor credit seed failed.' );
		}
		$image           = static function () use ( $wpdb, $items_table, $versions_table, $relations_table, $credits_table, $authors_table, $terms_table, $term_rel_table, $book_type, $target, $source, $peer, $version, $edge, $author, $credit_ids ): array {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Capture the consumed fixture taxonomy preimage outside the observed GETs.
			$type = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE term_id = %d', $terms_table, (int) $book_type['term_id'] ), ARRAY_A );
			filecmd_assert( is_array( $type ) && '' === $wpdb->last_error, 'Descriptor public-type preimage is unavailable.' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Capture only this fixture target's type relationship outside the observed GETs.
			$type_link = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE item_id = %d AND term_id = %d', $term_rel_table, $target, (int) $book_type['term_id'] ), ARRAY_A );
			filecmd_assert( is_array( $type_link ) && '' === $wpdb->last_error, 'Descriptor type-association preimage is unavailable.' );
			return array(
				'target'        => filecmd_row( $items_table, $target ),
				'source'        => filecmd_row( $items_table, $source ),
				'peer'          => filecmd_row( $items_table, $peer ),
				'version'       => filecmd_row( $versions_table, $version ),
				'edge'          => filecmd_row( $relations_table, $edge ),
				'author'        => filecmd_row( $authors_table, $author ),
				'target_credit' => filecmd_row( $credits_table, $credit_ids[0] ),
				'source_credit' => filecmd_row( $credits_table, $credit_ids[1] ),
				'public_type'   => $type,
				'type_link'     => $type_link,
			);
		};
		$before          = $image();
		$ordinary        = static function () use ( $target ) {
			return Free_Library_Document_Resource_Service::describe( $target );
		};
		$public          = static function () use ( $target ) {
			return Free_Library_Document_Resource_Service::describe_public_resource( $target );
		};
		$linkable        = static function () use ( $target ) {
			return Free_Library_Document_Resource_Service::describe_linkable_resource( $target );
		};
		$control_writes  = 0;
		$observe_control = static function ( string $query ) use ( &$control_writes ): string {
			if ( 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $query ) ) {
				++$control_writes;
			}
			return $query;
		};
		add_filter( 'query', $observe_control );
		try {
			Free_Library_Bibliography_Service::reset_metadata_column_cache();
			$healthy = $ordinary();
			filecmd_assert(
				is_array( $healthy ) && isset( $healthy['related_items'], $healthy['contributors'][0]['name'] )
				&& is_array( $healthy['related_items'] ) && array_is_list( $healthy['related_items'] )
				&& array( $source, $peer ) === array_column( $healthy['related_items'], 'item_id' )
				&& 'translation_of' === $healthy['related_items'][0]['relation']
				&& 'group' === $healthy['related_items'][1]['relation']
				&& array( 'Native translator credit' ) === $healthy['related_items'][0]['translators']
				&& 'Native author credit' === $healthy['contributors'][0]['name'],
				'Healthy descriptor did not preserve its native directed/group/credit projection.'
			);
			foreach ( array(
				'public'   => $public,
				'linkable' => $linkable,
			) as $projection => $read ) {
				$admitted = $read();
				filecmd_assert( is_array( $admitted ) && ! array_key_exists( 'related_items', $admitted ) && isset( $admitted['versions'][0]['id'] ) && $version === $admitted['versions'][0]['id'], 'Healthy ' . $projection . ' descriptor failed: ' . wp_json_encode( filecmd_error( $admitted ) ) );
			}
		} finally {
			remove_filter( 'query', $observe_control );
		}
		filecmd_assert( 0 === $control_writes, 'Healthy descriptor performed an unexplained write or transaction operation.' );
		$select_target = 'SELECT * FROM ' . $items_table . ' WHERE id = ' . $target;
		// LIB-R-471 and LIB-R-083: the bibliography source read and the related
		// candidate read are each one bounded IN statement, not one row read per id.
		$select_source  = 'SELECT * FROM ' . $items_table . ' WHERE id IN (' . $source . ')';
		$select_related = 'SELECT * FROM ' . $items_table . ' WHERE id IN (' . $source . ', ' . $peer . ')';
		$probe         = "SHOW COLUMNS FROM {$relations_table} LIKE 'relation_metadata'";
		$typed         = static function ( string $query ) use ( $relations_table, $target ): bool {
			return str_starts_with( $query, 'SELECT id, parent_item_id, child_item_id, relation_type,' ) && str_contains( $query, 'FROM ' . $relations_table . ' WHERE parent_item_id = ' . $target . ' ' );
		};
		$group         = static function ( string $query ) use ( $items_table, $target ): bool {
			return str_starts_with( $query, 'SELECT id FROM ' . $items_table . ' WHERE translation_group_id = ' ) && str_contains( $query, 'AND id != ' . $target . " AND status = 'publish' LIMIT 50" );
		};
		$related_credits = static function ( string $query ) use ( $credits_table, $source, $peer ): bool {
			return str_contains( $query, 'FROM ' . $credits_table . ' r LEFT JOIN ' ) && str_contains( $query, 'WHERE r.item_id IN (' . $source . ', ' . $peer . ') ORDER BY r.item_id ASC' );
		};
		$credits       = static function ( int $item_id ) use ( $credits_table ): callable {
			return static function ( string $query ) use ( $credits_table, $item_id ): bool {
				return str_contains( $query, 'FROM ' . $credits_table . ' r LEFT JOIN ' ) && str_contains( $query, 'WHERE r.item_id = ' . $item_id . ' ORDER BY ' );
			};
		};
		$fault_sql     = $wpdb->prepare( 'SELECT fl_descriptor_read_missing_probe FROM %i WHERE id = %d', $items_table, $target );
		$faults        = array(
			'bibliography_owner'  => array( $select_target, 2 ),
			'typed_relations'     => array( $typed, 1 ),
			'bibliography_source' => array( $select_source, 1 ),
			'translation_group'   => array( $group, 1 ),
			'related_item'        => array( $select_related, 1 ),
			'root_contributors'   => array( $credits( $target ), 1 ),
			'translators'         => array( $related_credits, 1 ),
		);
		foreach ( $faults as $label => $fault ) {
			filecmd_required_read_fault( $ordinary, $fault[0], $fault_sql, 'descriptor_' . $label, $fault[1], 'document_resource_unavailable' );
		}
		Free_Library_Bibliography_Service::reset_metadata_column_cache();
		$probes       = 0;
		$count_probes = static function ( string $query ) use ( $probe, &$probes ): string {
			if ( $probe === $query ) {
				++$probes;
			}
			return $query;
		};
		add_filter( 'query', $count_probes );
		try {
			filecmd_required_read_fault( $ordinary, $probe, $fault_sql, 'descriptor_schema_probe', 1, 'document_resource_unavailable' );
			$recovered = $ordinary();
			filecmd_assert(
				2 === $probes && is_array( $recovered )
				&& ( $recovered['related_items'] ?? null ) === $healthy['related_items']
				&& ( $recovered['contributors'] ?? null ) === $healthy['contributors'],
				'Failed schema proof poisoned a later healthy native descriptor.'
			);
		} finally {
			remove_filter( 'query', $count_probes );
		}
		$unused_reads = 0;
		$deny_unused  = static function ( string $query ) use ( $probe, $typed, $group, $select_source, $select_related, $related_credits, $fault_sql, &$unused_reads ): string {
			if ( $probe === $query || $typed( $query ) || $group( $query ) || $select_source === $query || $select_related === $query || $related_credits( $query ) ) {
				++$unused_reads;
				return $fault_sql;
			}
			return $query;
		};
		Free_Library_Bibliography_Service::reset_metadata_column_cache();
		add_filter( 'query', $deny_unused );
		try {
			foreach ( array(
				'public'   => $public,
				'linkable' => $linkable,
			) as $projection => $read ) {
				$admitted = $read();
				filecmd_assert( is_array( $admitted ) && ! array_key_exists( 'related_items', $admitted ) && isset( $admitted['versions'][0]['id'] ) && $version === $admitted['versions'][0]['id'], 'Unused related read blocked ' . $projection . ': ' . wp_json_encode( filecmd_error( $admitted ) ) );
			}
		} finally {
			remove_filter( 'query', $deny_unused );
		}
		filecmd_assert( 0 === $unused_reads, 'Admitted descriptor still queried unused related data.' );
		filecmd_required_read_fault( $public, $credits( $target ), $fault_sql, 'public_descriptor_contributors', 1, 'public_document_resource_unavailable', 503 );
		filecmd_required_read_fault( $linkable, $credits( $target ), $fault_sql, 'linkable_descriptor_contributors', 1, 'linkable_document_resource_unavailable', 503 );
		filecmd_assert( $image() === $before, 'Descriptor reads changed their native item/version/credit/edge preimages.' );
		filecmd_assert( 0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before, 'Descriptor reads attempted provider HTTP or mail.' );
		$salt_source = ( new ReflectionFunction( 'wp_salt' ) )->getFileName();
		filecmd_assert( is_string( $salt_source ) && realpath( $salt_source ) === realpath( ABSPATH . WPINC . '/pluggable.php' ), 'Private descriptor setup requires the known Core salt owner.' );
		foreach ( array( 'auth', 'secure_auth', 'logged_in', 'nonce' ) as $scheme ) {
			$salt = wp_salt( $scheme );
			filecmd_assert( is_string( $salt ) && 32 <= strlen( $salt ) && hash_equals( $salt, wp_salt( $scheme ) ), 'Core descriptor salt setup did not stabilize before the private read census.' );
		}
		$grants_table         = filecmd_table( 'shared_access' );
		$owned_grants         = array();
		$grant_rows           = array();
		$private_actor_before = get_current_user_id();
		$private_image        = static function () use ( $image, $database, $grants_table, &$owned_grants ): array {
			$current           = $image();
			$current['grants'] = array();
			if ( ! empty( $owned_grants ) ) {
				$sql = $database->prepare( 'SELECT * FROM %i WHERE id IN (' . implode( ',', array_fill( 0, count( $owned_grants ), '%d' ) ) . ') ORDER BY id', array_merge( array( $grants_table ), $owned_grants ) );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.PreparedSQL.NotPrepared -- Exact tracked synthetic grant IDs are prepared above for native preimage observation.
				$current['grants'] = $database->get_results( $sql, ARRAY_A );
				filecmd_assert( is_array( $current['grants'] ) && '' === $database->last_error, 'Private descriptor grant preimage failed.' );
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Bounded full option image after explicit Core initialization and fixture option setup.
			$current['options'] = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY option_id LIMIT 10001', $database->options ), ARRAY_A );
			filecmd_assert( is_array( $current['options'] ) && 10000 >= count( $current['options'] ) && '' === $database->last_error, 'Private descriptor option preimage failed.' );
			return $current;
		};
		$missing_id           = 2147483647;
		filecmd_assert( 0 === filecmd_count( $database->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $items_table, $missing_id ) ), 'Private descriptor absence selector is unexpectedly occupied.' );
		$private_preimage = $private_image();
		try {
			foreach ( array( $target, $source ) as $item_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Only the exact existing fixture root/source visibility changes for this private policy proof.
				$updated = $database->update( $items_table, array( 'visibility' => 'private' ), array( 'id' => $item_id ) );
				filecmd_assert( 1 === $updated && '' === $database->last_error, 'Private descriptor item setup was not acknowledged.' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Checked exact live item grant to the real synthetic non-editor principal.
				$inserted = $database->insert(
					$grants_table,
					array(
						'entity_type' => 'item',
						'entity_id'   => $item_id,
						'user_id'     => $users['generic'],
						'date_shared' => '2026-11-01 12:00:00',
					)
				);
				$grant_id = (int) $database->insert_id;
				if ( 1 === $inserted && 0 < $grant_id ) {
					$owned_grants[] = $grant_id;
				}
				filecmd_assert( 1 === $inserted && 0 < $grant_id && '' === $database->last_error, 'Private descriptor exact native item grant seed failed.' );
				$grant_rows[ $item_id ] = filecmd_row( $grants_table, $grant_id );
				filecmd_assert( 'item' === $grant_rows[ $item_id ]['entity_type'] && (int) $grant_rows[ $item_id ]['entity_id'] === $item_id && (int) $grant_rows[ $item_id ]['user_id'] === $users['generic'], 'Private descriptor grant seed changed its entity or principal.' );
			}
			wp_set_current_user( $users['generic'] );
			filecmd_assert( get_current_user_id() === $users['generic'] && Free_Library_Membership_Adapter::current_user_has_member_access() && ! free_library_is_editor_or_admin() && $users['generic'] !== (int) $before['target']['author_id'] && $users['generic'] !== (int) $before['source']['author_id'], 'Private descriptor proof requires the distinct approved non-editor principal.' );
			$private_expected                       = $private_image();
			$intended_setup                         = $private_preimage;
			$intended_setup['target']['visibility'] = 'private';
			$intended_setup['source']['visibility'] = 'private';
			$intended_setup['grants']               = array_values( $grant_rows );
			filecmd_assert( $intended_setup === $private_expected, 'Private descriptor setup changed an unexplained row, option or seed field.' );
			$private_run          = static function ( callable $read, string $label, bool $observe_read = true ) use ( $database, $users, $original_suppression, $private_image, &$private_expected, &$http_calls, $mail_before ) {
				filecmd_assert( $GLOBALS['wpdb'] === $database && get_current_user_id() === $users['generic'] && $database->suppress_errors === $original_suppression && false === Free_Library_Transaction_State::is_active( $database ), 'Private descriptor read lost its original idle session: ' . $label );
				$writes = 0;
				$watch  = static function ( string $query ) use ( &$writes ): string {
					if ( 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET|LOCK|UNLOCK)\b/i', $query ) ) {
						++$writes;
					}
					return $query;
				};
				if ( $observe_read ) {
					add_filter( 'query', $watch, PHP_INT_MIN );
				}
				try {
					$result = $read();
				} finally {
					if ( $observe_read ) {
						remove_filter( 'query', $watch, PHP_INT_MIN );
					}
				}
				filecmd_assert( 0 === $writes && 0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before && $GLOBALS['wpdb'] === $database && get_current_user_id() === $users['generic'] && $database->suppress_errors === $original_suppression && false === Free_Library_Transaction_State::is_active( $database ), 'Private descriptor read attempted effects or changed native context: ' . $label );
				filecmd_assert( $private_expected === $private_image(), 'Private descriptor read changed complete seeded rows or options: ' . $label );
				return $result;
			};
			$bibliography         = static fn() => Free_Library_Bibliography_Service::get_bibliography( $target );
			$private_healthy      = $private_run( $ordinary, 'private_descriptor_healthy' );
			$private_bibliography = $private_run( $bibliography, 'private_bibliography_healthy' );
			filecmd_assert( is_array( $private_healthy ) && ( $private_healthy['item_id'] ?? null ) === $target && array( $source, $peer ) === array_column( $private_healthy['related_items'] ?? array(), 'item_id' ) && is_array( $private_bibliography ) && ( $private_bibliography['item_id'] ?? null ) === $target && array( $source ) === array_column( $private_bibliography['relations'] ?? array(), 'source_item_id' ), 'Live exact native grants did not preserve private descriptor/bibliography admission.' );
			$root_grant_sql   = $database->prepare( "SELECT 1 AS can_access FROM %i WHERE entity_type = 'item' AND entity_id = %d AND user_id = %d LIMIT 1", $grants_table, $target, $users['generic'] );
			$source_grant_sql = $database->prepare( "SELECT 1 AS can_access FROM %i WHERE entity_type = 'item' AND entity_id = %d AND user_id = %d LIMIT 1", $grants_table, $source, $users['generic'] );
			$policy_fault_sql = $database->prepare( 'SELECT fl_descriptor_policy_missing_probe FROM %i', $grants_table );
			// The shared helper observes actual application reads before its own transaction-state probe.
			$private_run( static fn() => filecmd_required_read_fault( $ordinary, $root_grant_sql, $policy_fault_sql, 'descriptor_root_metadata_policy', 1, 'document_resource_unavailable' ), 'descriptor_root_metadata_policy', false );
			$private_run( static fn() => filecmd_required_read_fault( $bibliography, $root_grant_sql, $policy_fault_sql, 'bibliography_root_metadata_policy', 1, 'bibliography_item_unavailable' ), 'bibliography_root_metadata_policy', false );
			$private_run( static fn() => filecmd_required_read_fault( $bibliography, $source_grant_sql, $policy_fault_sql, 'bibliography_source_metadata_policy', 1, 'bibliography_source_unavailable' ), 'bibliography_source_metadata_policy', false );
			$private_run( static fn() => filecmd_required_read_fault( $ordinary, $source_grant_sql, $policy_fault_sql, 'descriptor_source_metadata_policy', 1, 'document_resource_unavailable' ), 'descriptor_source_metadata_policy', false );
			filecmd_assert( $private_run( $ordinary, 'descriptor_policy_recovered' ) === $private_healthy && $private_run( $bibliography, 'bibliography_policy_recovered' ) === $private_bibliography, 'A failed metadata-policy read poisoned healthy descriptor/bibliography recovery.' );
			foreach ( array( array( static fn() => Free_Library_Document_Resource_Service::describe( $missing_id ), 'document_resource_not_found' ), array( static fn() => Free_Library_Bibliography_Service::get_bibliography( $missing_id ), 'bibliography_item_not_found' ) ) as $absence ) {
				$missing = $private_run( $absence[0], 'private_metadata_clean_absence' );
				filecmd_assert(
					array(
						'error_code' => $absence[1],
						'status'     => 404,
					) === filecmd_error( $missing ) && array( 'status' => 404 ) === $missing->get_error_data(),
					'Clean native absence changed to metadata unavailability or partial success.'
				);
			}
			foreach ( array( $source, $target ) as $revoked_item ) {
				$revoked_grant = $grant_rows[ $revoked_item ];
				try {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact owned grant removal creates a clean missing-grant control, not a storage failure.
					$deleted = $database->delete( $grants_table, array( 'id' => (int) $revoked_grant['id'] ) );
					filecmd_assert( 1 === $deleted && '' === $database->last_error, 'Clean metadata grant removal was not acknowledged.' );
					$private_expected    = $private_image();
					$denied_descriptor   = $private_run( $ordinary, 'clean_descriptor_metadata_denial' );
					$denied_bibliography = $private_run( $bibliography, 'clean_bibliography_metadata_denial' );
					if ( $source === $revoked_item ) {
						filecmd_assert( is_array( $denied_descriptor ) && array( $peer ) === array_column( $denied_descriptor['related_items'] ?? array(), 'item_id' ) && is_array( $denied_bibliography ) && array() === ( $denied_bibliography['relations'] ?? null ), 'Clean source metadata denial became unavailability or prevented complete omission.' );
					} else {
						filecmd_assert(
							array(
								'error_code' => 'document_resource_forbidden',
								'status'     => 403,
							) === filecmd_error( $denied_descriptor ) && array( 'status' => 403 ) === $denied_descriptor->get_error_data() && array(
								'error_code' => 'bibliography_forbidden',
								'status'     => 403,
							) === filecmd_error( $denied_bibliography ) && array( 'status' => 403 ) === $denied_bibliography->get_error_data(),
							'Clean root metadata denial became unavailability or partial success.'
						);
					}
				} finally {
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Reinsert only this exact deleted owned synthetic grant preimage, including its original ID.
					$inserted = $database->insert( $grants_table, $revoked_grant );
					filecmd_assert( 1 === $inserted && '' === $database->last_error && filecmd_row( $grants_table, (int) $revoked_grant['id'] ) === $revoked_grant, 'Clean denial control failed exact grant restoration.' );
					$private_expected = $private_image();
				}
			}
			filecmd_assert( $private_run( $ordinary, 'descriptor_clean_denial_recovered' ) === $private_healthy && $private_run( $bibliography, 'bibliography_clean_denial_recovered' ) === $private_bibliography, 'Clean missing-grant controls poisoned healthy private reads.' );
		} finally {
			foreach ( $owned_grants as $grant_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Remove only tracked synthetic grants; final full census below proves exact absence.
				$deleted = $database->delete( $grants_table, array( 'id' => $grant_id ) );
				filecmd_assert( in_array( $deleted, array( 0, 1 ), true ) && '' === $database->last_error, 'Private metadata grant cleanup was not acknowledged.' );
			}
			foreach ( array(
				'target' => $target,
				'source' => $source,
			) as $row_name => $item_id ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Restore the sole changed field on the exact existing public fixture rows.
				$updated = $database->update( $items_table, array( 'visibility' => $before[ $row_name ]['visibility'] ), array( 'id' => $item_id ) );
				filecmd_assert( in_array( $updated, array( 0, 1 ), true ) && '' === $database->last_error, 'Private descriptor row restoration was not acknowledged.' );
			}
			wp_set_current_user( $private_actor_before );
			$database->suppress_errors( $original_suppression );
			filecmd_assert( $private_image() === $private_preimage && $GLOBALS['wpdb'] === $database && get_current_user_id() === $private_actor_before && $database->suppress_errors === $original_suppression && false === Free_Library_Transaction_State::is_active( $database ), 'Private descriptor policy proof failed exact row/grant/option/context restoration.' );
		}
		return array(
			'healthy'                        => true,
			'failures'                       => array_keys( $faults ),
			'schema_recovery'                => true,
			'admitted_related_independence'  => true,
			'consumed_contributors_required' => true,
			'preimages_preserved'            => true,
			'provider_http'                  => $http_calls,
			'metadata_policy_unavailable'    => true,
			'metadata_clean_denial'          => true,
			'metadata_clean_absence'         => true,
			'metadata_policy_recovery'       => true,
		);
	} finally {
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		Free_Library_Bibliography_Service::reset_metadata_column_cache();
		foreach ( $previous_options as $name => $value ) {
			if ( $value === $option_missing ) {
				delete_option( $name );
			} else {
				update_option( $name, $value );
			}
		}
		wp_set_current_user( $previous_user );
	}
}

/**
 * Qualify item-less upload-version persistence against the real disposable database.
 *
 * @param array<string,int> $users Existing synthetic WordPress principals.
 * @return array<string,mixed> Bounded native persistence measurements.
 */
function filecmd_upload_staging_persistence_cases( array $users ): array {
	global $wpdb;

	filecmd_assert(
		$wpdb instanceof wpdb
		&& ( $GLOBALS['wpdb'] ?? null ) === $wpdb
		&& 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ),
		'Upload staging persistence requires the real disposable WordPress database.'
	);

	$original_database    = $wpdb;
	$original_principal   = get_current_user_id();
	$original_suppression = $original_database->suppress_errors;
	$owner_id             = (int) ( $users['owner'] ?? 0 );
	filecmd_assert( $owner_id > 0 && is_bool( $original_suppression ), 'Upload staging persistence requires a captured owner and database state.' );

	$service_path = FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-upload-version-persistence.php';
	if ( ! class_exists( 'Free_Library_Upload_Version_Persistence', false ) ) {
		require_once $service_path;
	}
	filecmd_assert( class_exists( 'Free_Library_Upload_Version_Persistence', false ), 'Upload staging persistence helper did not load.' );

	$table                      = filecmd_table( 'item_versions' );
	$marker                     = bin2hex( random_bytes( 8 ) );
	$seed_ref                   = 'native-stage-' . $marker . '-seed';
	$zero_insert_ref            = 'native-stage-' . $marker . '-zero-insert';
	$readback_insert_ref        = 'native-stage-' . $marker . '-readback-insert';
	$readback_update_ref        = 'native-stage-' . $marker . '-readback-update';
	$cas_target_ref             = 'native-stage-' . $marker . '-cas-target';
	$transaction_ref            = 'native-stage-' . $marker . '-transaction';
	$autocommit_ref             = 'native-stage-' . $marker . '-autocommit';
	$all_refs                   = array(
		$seed_ref,
		$zero_insert_ref,
		$readback_insert_ref,
		$readback_update_ref,
		$cas_target_ref,
		$transaction_ref,
		$autocommit_ref,
	);
	$owned_ids                  = array();
	$maybe_insert_refs          = array();
	$fixture_transaction_active = false;
	$fixture_autocommit_changed = false;
	$lock_observer              = null;
	$lock_owned                 = false;
	$lock_source                = 'native-stage-' . $marker . '-lock';

	$native_nonnegative_integer = static function ( mixed $value ): ?int {
		if ( is_int( $value ) ) {
			return $value >= 0 ? $value : null;
		}
		if ( ! is_string( $value ) || 1 !== preg_match( '/\A(?:0|[1-9][0-9]*)\z/', $value ) ) {
			return null;
		}
		$integer = (int) $value;
		return (string) $integer === $value ? $integer : null;
	};
	$native_field_map_matches   = static function ( array $actual, array $expected ) use ( $native_nonnegative_integer ): bool {
		$actual_fields   = array_keys( $actual );
		$expected_fields = array_keys( $expected );
		sort( $actual_fields );
		sort( $expected_fields );
		if ( $actual_fields !== $expected_fields ) {
			return false;
		}

		$integer_fields = array(
			'item_id',
			'author_id',
			'is_encrypted',
			'playback_compatible',
			'provider_managed',
			'source_version_id',
		);
		foreach ( $expected as $field => $value ) {
			if ( in_array( $field, $integer_fields, true ) ) {
				if ( null === $value ) {
					if ( null !== $actual[ $field ] ) {
						return false;
					}
				} elseif ( $native_nonnegative_integer( $actual[ $field ] ) !== $native_nonnegative_integer( $value ) ) {
					return false;
				}
			} elseif ( $actual[ $field ] !== $value ) {
				return false;
			}
		}

		return true;
	};
	$native_row_matches         = static function ( array $row, int $id, array $expected ) use ( $native_nonnegative_integer ): bool {
		$columns        = array_merge( array( 'id' ), array_keys( $expected ) );
		$actual_columns = array_keys( $row );
		sort( $columns );
		sort( $actual_columns );
		if ( 18 !== count( $row ) || $columns !== $actual_columns ) {
			return false;
		}

		if ( $native_nonnegative_integer( $row['id'] ?? null ) !== $id ) {
			return false;
		}

		$integer_fields = array(
			'item_id',
			'author_id',
			'is_encrypted',
			'playback_compatible',
			'provider_managed',
			'source_version_id',
		);
		foreach ( $expected as $field => $value ) {
			$actual = $row[ $field ];
			if ( in_array( $field, $integer_fields, true ) ) {
				if ( null === $value ) {
					if ( null !== $actual ) {
						return false;
					}
				} elseif ( null === $native_nonnegative_integer( $value ) || $native_nonnegative_integer( $actual ) !== $native_nonnegative_integer( $value ) ) {
					return false;
				}
			} elseif ( $actual !== $value ) {
				return false;
			}
		}

		return true;
	};
	$native_physical_matches    = static function ( array $row, int $id, array $expected ) use ( $native_row_matches ): bool {
		$selected = array_intersect_key( $row, array( 'id' => true ) + $expected );
		return $native_row_matches( $selected, $id, $expected );
	};
	$rows_by_reference          = static function ( string $reference ) use ( $original_database, $table ): array {
		$rows = $original_database->get_results(
			$original_database->prepare( 'SELECT * FROM %i WHERE source_value = %s ORDER BY id ASC', $table, $reference ),
			ARRAY_A
		);
		filecmd_assert( is_array( $rows ) && '' === $original_database->last_error, 'Native upload staging reference read failed.' );
		return $rows;
	};
	$row_by_id                  = static function ( int $id ) use ( $original_database, $table ): ?array {
		$row = $original_database->get_row(
			$original_database->prepare( 'SELECT * FROM %i WHERE id = %d LIMIT 1', $table, $id ),
			ARRAY_A
		);
		filecmd_assert( ( null === $row || is_array( $row ) ) && '' === $original_database->last_error, 'Native upload staging row read failed.' );
		return is_array( $row ) ? $row : null;
	};
	$whole_table_image          = static function () use ( $original_database, $table ): array {
		$rows = $original_database->get_results(
			$original_database->prepare( 'SELECT * FROM %i ORDER BY id ASC', $table ),
			ARRAY_A
		);
		filecmd_assert( is_array( $rows ) && '' === $original_database->last_error, 'Native upload staging table image failed.' );
		return $rows;
	};
	$table_row_count            = static function () use ( $original_database, $table, $native_nonnegative_integer ): int {
		$count      = $original_database->get_var( $original_database->prepare( 'SELECT COUNT(*) FROM %i', $table ) );
		$normalized = $native_nonnegative_integer( $count );
		filecmd_assert( null !== $normalized && '' === $original_database->last_error, 'Native upload staging row count failed.' );
		return $normalized;
	};
	$maximum_id                 = static function () use ( $original_database, $table, $native_nonnegative_integer ): int {
		$id         = $original_database->get_var( $original_database->prepare( 'SELECT COALESCE(MAX(id), 0) FROM %i', $table ) );
		$normalized = $native_nonnegative_integer( $id );
		filecmd_assert( null !== $normalized && '' === $original_database->last_error, 'Native upload staging maximum ID read failed.' );
		return $normalized;
	};
	$assert_idle_autocommit     = static function () use ( $original_database, $native_nonnegative_integer ): void {
		$active     = Free_Library_Transaction_State::is_active( $original_database );
		$autocommit = $original_database->get_var( 'SELECT @@SESSION.autocommit' );
		filecmd_assert(
			false === $active
			&& 1 === $native_nonnegative_integer( $autocommit )
			&& '' === $original_database->last_error,
			'Upload staging persistence did not restore a known idle autocommit connection.'
		);
	};
	$assert_operation_context   = static function () use ( $original_database, $original_suppression, $owner_id ): void {
		filecmd_assert(
			( $GLOBALS['wpdb'] ?? null ) === $original_database
			&& get_current_user_id() === $owner_id
			&& $original_database->suppress_errors === $original_suppression,
			'Upload staging persistence changed its captured driver, principal, or suppression state.'
		);
	};
	$make_insert                = static function ( string $reference, string $label ) use ( $owner_id, $marker ): array {
		return array(
			'item_id'           => 0,
			'author_id'         => $owner_id,
			'file_type'         => 'pdf',
			'source_type'       => 'google_drive',
			'source_value'      => $reference,
			'is_encrypted'      => 0,
			'original_filename' => 'Rèsumé \\ archive – ' . $marker . '-' . $label . '.pdf',
			'readiness_status'  => 'pending',
			'provider_managed'  => 1,
			'date_created'      => current_time( 'mysql' ),
		);
	};
	$make_metadata              = static function ( string $label ) use ( $marker ): string {
		$note    = 'Café \\ archive/' . $label;
		$encoded = wp_json_encode(
			array(
				'fixture_marker' => $marker,
				'note'           => $note,
			),
			JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
		);
		$decoded = is_string( $encoded ) ? json_decode( $encoded, true ) : null;
		filecmd_assert(
			is_string( $encoded )
			&& is_array( $decoded )
			&& JSON_ERROR_NONE === json_last_error()
			&& ( $decoded['fixture_marker'] ?? null ) === $marker
			&& ( $decoded['note'] ?? null ) === $note,
			'Native upload staging metadata fixture is not exact valid JSON.'
		);
		return $encoded;
	};

	$assert_idle_autocommit();
	$before_image = $whole_table_image();
	$assert_idle_autocommit();
	$quoted_table      = substr(
		$original_database->prepare( 'SELECT * FROM %i', $table ),
		strlen( 'SELECT * FROM ' )
	);
	$read_projection   = 'SELECT id, item_id, author_id, file_type, source_type, source_value, is_encrypted, original_filename, readiness_status, playback_compatible, provider_managed, source_hash, date_created, version_role, language_code, timeline_group, source_version_id, source_metadata';
	$readback_prefix   = $read_projection . ' FROM ' . $quoted_table . ' WHERE id = ';
	$readback_selector = static function ( string $query ) use ( $readback_prefix ): bool {
		if ( ! str_starts_with( $query, $readback_prefix ) ) {
			return false;
		}
		return 1 === preg_match( '/\A[1-9][0-9]* LIMIT 1\z/', substr( $query, strlen( $readback_prefix ) ) );
	};
	$insert_selector   = static function ( string $query ) use ( $quoted_table ): bool {
		return str_starts_with( $query, 'INSERT INTO ' . $quoted_table . ' (' )
			&& str_contains( $query, ' VALUES ' );
	};
	$update_selector   = static function ( string $query ) use ( $quoted_table ): bool {
		return str_starts_with( $query, 'UPDATE ' . $quoted_table . ' SET ' );
	};
	$measure_operation = static function (
		callable $operation,
		?callable $selector = null,
		?callable $replacement = null,
		?callable $before_replacement = null,
		?callable $observer = null
	) use ( $original_database ): array {
		$events           = array();
		$matches          = 0;
		$injections       = 0;
		$mutation_queries = 0;
		$native_error     = '';
		$listener         = static function ( string $query ) use (
			$original_database,
			$selector,
			$replacement,
			$before_replacement,
			$observer,
			&$events,
			&$matches,
			&$injections,
			&$mutation_queries
		): string {
			$event    = array(
				'query'                => $query,
				'rows_affected_before' => $original_database->rows_affected,
			);
			$events[] = $event;
			if ( null !== $observer ) {
				$observer( $query, $event );
			}
			// Established SAVEPOINT/RELEASE probes are transient observations, not
			// persistent DML or transaction takeover counted by these assertions.
			if ( 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SET)\b/i', $query ) ) {
				++$mutation_queries;
			}
			if ( null !== $selector && $selector( $query ) ) {
				++$matches;
				if ( 1 === $matches ) {
					++$injections;
					if ( null !== $before_replacement ) {
						$before_replacement();
					}
					if ( null !== $replacement ) {
						return $replacement();
					}
				}
			}
			return $query;
		};

		add_filter( 'query', $listener, PHP_INT_MAX );
		try {
			$result       = $operation();
			$native_error = $original_database->last_error;
		} finally {
			remove_filter( 'query', $listener, PHP_INT_MAX );
		}

		return array(
			'result'           => $result,
			'matches'          => $matches,
			'injections'       => $injections,
			'mutation_queries' => $mutation_queries,
			'native_error'     => is_string( $native_error ) && '' !== $native_error,
			'events'           => $events,
		);
	};
	$write_acknowledgement = static function ( array $operation, callable $selector ) use ( $native_nonnegative_integer ): ?int {
		$seen_write = false;
		foreach ( $operation['events'] as $event ) {
			if ( $seen_write ) {
				return $native_nonnegative_integer( $event['rows_affected_before'] ?? null );
			}
			if ( $selector( $event['query'] ) ) {
				$seen_write = true;
			}
		}
		return null;
	};

	$missing_table              = $original_database->prefix . 'fl_upload_version_missing_probe_' . bin2hex( random_bytes( 4 ) );
	$readback_fault_sql         = $original_database->prepare(
		'SELECT fl_upload_staging_missing_probe FROM %i WHERE id = %d',
		$missing_table,
		1
	);
	$readback_fault_replacement = static fn(): string => $readback_fault_sql;

	$measurements = array();
	try {
		foreach ( $all_refs as $reference ) {
			filecmd_assert( array() === $rows_by_reference( $reference ), 'Upload staging marker unexpectedly existed before fixture seeding.' );
		}

		wp_set_current_user( $owner_id );
		$assert_operation_context();
		$assert_idle_autocommit();
		$persistence = new Free_Library_Upload_Version_Persistence( $original_database, $owner_id );

		// Qualify the lifecycle owner's actual connection-scoped cleanup.
		$controller       = new Free_Library_REST_Uploads_Controller();
		$adoption_factory = new ReflectionMethod( $controller, 'create_gdrive_adoption_service' );
		$adoption         = $adoption_factory->invoke( $controller );
		$acquire_lock     = new ReflectionMethod( $adoption, 'acquire_gdrive_adoption_lock' );
		$release_lock     = new ReflectionMethod( $adoption, 'release_gdrive_adoption_lock' );
		$lock_name        = 'free_library_gdrive_adopt_' . substr( hash( 'sha256', $lock_source ), 0, 32 );
		$lock_result      = $acquire_lock->invoke( $adoption, $lock_source, $original_database, $persistence );
		$lock_owned       = true === $lock_result;
		filecmd_assert( $lock_owned, 'Native adoption reservation was not acquired.' );
		$connection_id = $original_database->get_var( 'SELECT CONNECTION_ID()' );
		$lock_holder   = $original_database->get_var( $original_database->prepare( 'SELECT IS_USED_LOCK(%s)', $lock_name ) );
		filecmd_assert( '' === $original_database->last_error && (string) $connection_id === (string) $lock_holder, 'Native adoption reservation is not held by its captured connection.' );
		$lock_observer = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		filecmd_assert( $lock_observer->ready && '' === $lock_observer->last_error, 'Native lock observer could not connect to the owned disposable database.' );
		$lock_observer->last_error = 'Synthetic successor diagnostic canary.';
		$lock_observer->suppress_errors( true );
		filecmd_bind_author_database( $lock_observer );
		$release_lock->invoke( $adoption, $lock_source, $original_database );
		$lock_owned = false;
		filecmd_assert( 'Synthetic successor diagnostic canary.' === $lock_observer->last_error && true === $lock_observer->suppress_errors, 'Native reservation cleanup touched the successor connection.' );
		filecmd_bind_author_database( $original_database );
		$lock_free = $original_database->get_var( $original_database->prepare( 'SELECT IS_FREE_LOCK(%s)', $lock_name ) );
		filecmd_assert( in_array( $lock_free, array( 1, '1' ), true ) && '' === $original_database->last_error, 'Captured native adoption reservation remained held after context drift.' );
		$lock_observer->close();
		$lock_observer = null;

		$seed_data                      = $make_insert( $seed_ref, 'seed' );
		$seed_expected                  = array_replace(
			array(
				'playback_compatible' => 0,
				'version_role'        => 'main',
				'language_code'       => null,
				'timeline_group'      => 'original',
				'source_version_id'   => null,
				'source_hash'         => null,
				'source_metadata'     => null,
			),
			$seed_data
		);
		$seed_maximum_before            = $maximum_id();
		$maybe_insert_refs[ $seed_ref ] = true;
		$seed_operation                 = $measure_operation( static fn(): ?array => $persistence->insert( $seed_data ) );
		filecmd_assert( 1 === $seed_operation['mutation_queries'] && 0 === $seed_operation['matches'] && 0 === $seed_operation['injections'], 'Native staging insert did not issue one bounded write.' );
		$seed_row = $seed_operation['result'];
		filecmd_assert( is_array( $seed_row ), 'Native staging insert did not return its complete postimage.' );
		$seed_id = $native_nonnegative_integer( $seed_row['id'] ?? null );
		filecmd_assert(
			null !== $seed_id
			&& $seed_id > $seed_maximum_before
			&& $native_row_matches( $seed_row, $seed_id, $seed_expected )
			&& 1 === $write_acknowledgement( $seed_operation, $insert_selector ),
			'Native staging insert did not prove a fresh exact 18-field row.'
		);
		$owned_ids[ $seed_id ] = true;
		unset( $maybe_insert_refs[ $seed_ref ] );
		$seed_physical_rows = $rows_by_reference( $seed_ref );
		filecmd_assert(
			1 === count( $seed_physical_rows )
			&& $native_physical_matches( $seed_physical_rows[0], $seed_id, $seed_expected ),
			'Independent native SELECT * did not prove the staging insert defaults and exact cells.'
		);
		$assert_operation_context();
		$assert_idle_autocommit();

		$seed_read_operation = $measure_operation(
			static fn(): ?array => $persistence->read(
				$seed_id,
				array(
					'id'           => $seed_id,
					'item_id'      => 0,
					'author_id'    => $owner_id,
					'source_value' => $seed_ref,
				)
			)
		);
		filecmd_assert(
			is_array( $seed_read_operation['result'] )
			&& $native_row_matches( $seed_read_operation['result'], $seed_id, $seed_expected )
			&& 0 === $seed_read_operation['mutation_queries'],
			'Native staging read did not return the exact complete row without writes.'
		);
		$assert_operation_context();
		$assert_idle_autocommit();

		$seed_preimage = $row_by_id( $seed_id );
		filecmd_assert( is_array( $seed_preimage ), 'Native staging update preimage is missing.' );
		$promotion_changes = array(
			'readiness_status'    => 'ready',
			'source_value'        => 'native-stage-' . $marker . '-promoted',
			'is_encrypted'        => 0,
			'playback_compatible' => 1,
			'source_hash'         => hash( 'sha256', $marker . ':promoted' ),
			'source_metadata'     => $make_metadata( 'promoted' ),
		);
		$promoted_expected = Free_Library_Upload_Version_Persistence::postimage( $seed_preimage, $promotion_changes );
		filecmd_assert(
			is_array( $promoted_expected )
			&& 17 === count( $promoted_expected )
			&& $native_field_map_matches( $promoted_expected, array_replace( $seed_expected, $promotion_changes ) ),
			'Native staging promotion did not derive its complete expected postimage from the physical preimage.'
		);
		$promoted_ref        = $promotion_changes['source_value'];
		$all_refs[]          = $promoted_ref;
		$promotion_where     = array(
			'id'           => $seed_id,
			'item_id'      => 0,
			'author_id'    => $owner_id,
			'source_type'  => 'google_drive',
			'source_value' => $seed_ref,
		);
		$promotion_operation = $measure_operation(
			static fn(): ?array => $persistence->update( $seed_id, $promotion_changes, $promotion_where, $promoted_expected )
		);
		filecmd_assert(
			is_array( $promotion_operation['result'] )
			&& $native_row_matches( $promotion_operation['result'], $seed_id, $promoted_expected )
			&& 1 === $promotion_operation['mutation_queries']
			&& 1 === $write_acknowledgement( $promotion_operation, $update_selector ),
			'Native staging promotion did not prove its complete exact postimage.'
		);
		$promoted_physical = $row_by_id( $seed_id );
		filecmd_assert(
			is_array( $promoted_physical )
			&& $native_physical_matches( $promoted_physical, $seed_id, $promoted_expected ),
			'Independent native SELECT * did not prove the promoted staging row.'
		);
		$assert_operation_context();
		$assert_idle_autocommit();

		$repeat_operation = $measure_operation(
			static fn(): ?array => $persistence->update(
				$seed_id,
				$promotion_changes,
				array(
					'id'               => $seed_id,
					'item_id'          => 0,
					'author_id'        => $owner_id,
					'source_type'      => 'google_drive',
					'source_value'     => $promoted_ref,
					'readiness_status' => 'ready',
				),
				$promoted_expected
			)
		);
		filecmd_assert(
			is_array( $repeat_operation['result'] )
			&& $native_row_matches( $repeat_operation['result'], $seed_id, $promoted_expected )
			&& 1 === $repeat_operation['mutation_queries']
			&& 0 === $write_acknowledgement( $repeat_operation, $update_selector ),
			'Native unchanged update acknowledgement did not retain its exact complete proof.'
		);
		$assert_operation_context();
		$assert_idle_autocommit();

		$cas_changes  = array(
			'source_value' => $cas_target_ref,
			'source_hash'  => hash( 'sha256', $marker . ':cas-target' ),
		);
		$cas_expected = Free_Library_Upload_Version_Persistence::postimage( $promoted_physical, $cas_changes );
		filecmd_assert( is_array( $cas_expected ), 'Native staging CAS miss postimage could not be derived.' );
		$cas_acknowledgement = null;
		$cas_observer        = static function ( string $query, array $event ) use ( $readback_selector, &$cas_acknowledgement, $native_nonnegative_integer ): void {
			if ( $readback_selector( $query ) ) {
				$cas_acknowledgement = $native_nonnegative_integer( $event['rows_affected_before'] ?? null );
			}
		};
		$cas_operation       = $measure_operation(
			static fn(): ?array => $persistence->update(
				$seed_id,
				$cas_changes,
				array(
					'id'           => $seed_id,
					'item_id'      => 0,
					'author_id'    => $owner_id,
					'source_type'  => 'google_drive',
					'source_value' => $seed_ref,
				),
				$cas_expected
			),
			null,
			null,
			null,
			$cas_observer
		);
		filecmd_assert(
			null === $cas_operation['result']
			&& 1 === $cas_operation['mutation_queries']
			&& 0 === $write_acknowledgement( $cas_operation, $update_selector )
			&& 0 === $cas_acknowledgement,
			'Native staging CAS miss did not observe an exact zero acknowledgement.'
		);
		$seed_after_cas = $row_by_id( $seed_id );
		filecmd_assert(
			is_array( $seed_after_cas )
			&& $native_physical_matches( $seed_after_cas, $seed_id, $promoted_expected )
			&& array() === $rows_by_reference( $cas_target_ref ),
			'Native staging CAS miss changed the physical preimage.'
		);
		$assert_operation_context();
		$assert_idle_autocommit();

		$zero_data                             = $make_insert( $zero_insert_ref, 'zero-insert' );
		$zero_count_before                     = $table_row_count();
		$zero_sql                              = $original_database->prepare(
			'INSERT INTO %i (item_id, author_id, file_type, source_type, source_value, is_encrypted, original_filename, readiness_status, playback_compatible, provider_managed, source_hash, date_created, version_role, language_code, timeline_group, source_version_id, source_metadata) '
			. 'SELECT %d, %d, %s, %s, %s, %d, %s, %s, %d, %d, NULL, %s, %s, NULL, %s, NULL, NULL WHERE 1=0',
			$table,
			$zero_data['item_id'],
			$zero_data['author_id'],
			$zero_data['file_type'],
			$zero_data['source_type'],
			$zero_data['source_value'],
			$zero_data['is_encrypted'],
			$zero_data['original_filename'],
			$zero_data['readiness_status'],
			0,
			$zero_data['provider_managed'],
			$zero_data['date_created'],
			'main',
			'original'
		);
		$primed_insert_id                      = null;
		$prime_stale_id                        = static function () use ( $original_database, $seed_id, &$primed_insert_id ): void {
			$original_database->insert_id = $seed_id;
			$primed_insert_id             = $original_database->insert_id;
		};
		$zero_replacement                      = static fn(): string => $zero_sql;
		$maybe_insert_refs[ $zero_insert_ref ] = true;
		$zero_operation                        = $measure_operation(
			static fn(): ?array => $persistence->insert( $zero_data ),
			$insert_selector,
			$zero_replacement,
			$prime_stale_id
		);
		$zero_count_after                      = $table_row_count();
		$after_zero_insert_id                  = $native_nonnegative_integer( $original_database->insert_id );
		filecmd_assert(
			null === $zero_operation['result']
			&& 1 === $zero_operation['matches']
			&& 1 === $zero_operation['injections']
			&& 1 === $zero_operation['mutation_queries']
			&& 0 === $write_acknowledgement( $zero_operation, $insert_selector )
			&& false === $zero_operation['native_error']
			&& $primed_insert_id === $seed_id
			&& ( 0 === $after_zero_insert_id || $seed_id === $after_zero_insert_id )
			&& $zero_count_before === $zero_count_after
			&& array() === $rows_by_reference( $zero_insert_ref ),
			'Native zero-row staging insert accepted a stale ID or changed the row census.'
		);
		unset( $maybe_insert_refs[ $zero_insert_ref ] );
		$assert_operation_context();
		$assert_idle_autocommit();

		$readback_insert_data                      = $make_insert( $readback_insert_ref, 'readback-insert' );
		$readback_insert_maximum_before            = $maximum_id();
		$maybe_insert_refs[ $readback_insert_ref ] = true;
		$readback_insert_operation                 = $measure_operation(
			static fn(): ?array => $persistence->insert( $readback_insert_data ),
			$readback_selector,
			$readback_fault_replacement
		);
		filecmd_assert(
			null === $readback_insert_operation['result']
			&& 1 === $readback_insert_operation['matches']
			&& 1 === $readback_insert_operation['injections']
			&& 1 === $readback_insert_operation['mutation_queries']
			&& 1 === $write_acknowledgement( $readback_insert_operation, $insert_selector )
			&& true === $readback_insert_operation['native_error'],
			'Native staging insert readback fault did not preserve its SQL-failure witness.'
		);
		$insert_fault_rows        = $rows_by_reference( $readback_insert_ref );
		$readback_insert_expected = array_replace(
			array(
				'playback_compatible' => 0,
				'version_role'        => 'main',
				'language_code'       => null,
				'timeline_group'      => 'original',
				'source_version_id'   => null,
				'source_hash'         => null,
				'source_metadata'     => null,
			),
			$readback_insert_data
		);
		filecmd_assert( 1 === count( $insert_fault_rows ), 'Native staging insert readback fault did not leave one independently discoverable row.' );
		$readback_insert_id = $native_nonnegative_integer( $insert_fault_rows[0]['id'] ?? null );
		filecmd_assert(
			null !== $readback_insert_id
			&& $readback_insert_id > $readback_insert_maximum_before
			&& $native_physical_matches( $insert_fault_rows[0], $readback_insert_id, $readback_insert_expected ),
			'Native staging insert readback fault did not preserve the exact applied insert.'
		);
		$owned_ids[ $readback_insert_id ] = true;
		unset( $maybe_insert_refs[ $readback_insert_ref ] );
		$assert_operation_context();
		$assert_idle_autocommit();

		$readback_update_preimage = $row_by_id( $readback_insert_id );
		filecmd_assert(
			is_array( $readback_update_preimage )
			&& $native_physical_matches( $readback_update_preimage, $readback_insert_id, $readback_insert_expected ),
			'Native staging update fault preimage is missing or changed.'
		);
		$readback_update_changes  = array(
			'readiness_status'    => 'ready',
			'source_value'        => $readback_update_ref,
			'playback_compatible' => 1,
			'source_hash'         => hash( 'sha256', $marker . ':readback-update' ),
			'source_metadata'     => $make_metadata( 'readback-update' ),
		);
		$readback_update_expected = Free_Library_Upload_Version_Persistence::postimage( $readback_update_preimage, $readback_update_changes );
		filecmd_assert( is_array( $readback_update_expected ), 'Native staging update fault postimage could not be derived.' );
		$readback_update_operation = $measure_operation(
			static fn(): ?array => $persistence->update(
				$readback_insert_id,
				$readback_update_changes,
				array(
					'id'           => $readback_insert_id,
					'item_id'      => 0,
					'author_id'    => $owner_id,
					'source_type'  => 'google_drive',
					'source_value' => $readback_insert_ref,
				),
				$readback_update_expected
			),
			$readback_selector,
			$readback_fault_replacement
		);
		filecmd_assert(
			null === $readback_update_operation['result']
			&& 1 === $readback_update_operation['matches']
			&& 1 === $readback_update_operation['injections']
			&& 1 === $readback_update_operation['mutation_queries']
			&& 1 === $write_acknowledgement( $readback_update_operation, $update_selector )
			&& true === $readback_update_operation['native_error'],
			'Native staging update readback fault did not preserve its SQL-failure witness.'
		);
		$readback_update_physical = $row_by_id( $readback_insert_id );
		filecmd_assert(
			is_array( $readback_update_physical )
			&& $native_physical_matches( $readback_update_physical, $readback_insert_id, $readback_update_expected )
			&& array() === $rows_by_reference( $readback_insert_ref )
			&& 1 === count( $rows_by_reference( $readback_update_ref ) ),
			'Native staging update readback fault did not preserve its exact applied update.'
		);
		$assert_operation_context();
		$assert_idle_autocommit();

		$transaction_data           = $make_insert( $transaction_ref, 'transaction' );
		$transaction_start          = $original_database->query( 'START TRANSACTION' );
		$transaction_start_error    = $original_database->last_error;
		$transaction_is_active      = Free_Library_Transaction_State::is_active( $original_database );
		$fixture_transaction_active = false !== $transaction_start && '' === $transaction_start_error;
		filecmd_assert(
			false !== $transaction_start
			&& '' === $transaction_start_error
			&& true === $transaction_is_active,
			'Fixture-owned transaction could not be proved active.'
		);
		$maybe_insert_refs[ $transaction_ref ] = true;
		$transaction_operation                 = $measure_operation( static fn(): ?array => $persistence->insert( $transaction_data ) );
		filecmd_assert(
			null === $transaction_operation['result']
			&& 0 === $transaction_operation['mutation_queries']
			&& 0 === $transaction_operation['matches']
			&& 0 === $transaction_operation['injections']
			&& true === Free_Library_Transaction_State::is_active( $original_database )
			&& array() === $rows_by_reference( $transaction_ref ),
			'Upload staging operation wrote or ended the caller-owned transaction.'
		);
		$transaction_rollback = $original_database->query( 'ROLLBACK' );
		filecmd_assert( false !== $transaction_rollback && '' === $original_database->last_error, 'Fixture-owned transaction rollback failed.' );
		$fixture_transaction_active = false;
		unset( $maybe_insert_refs[ $transaction_ref ] );
		$assert_idle_autocommit();

		$autocommit_data            = $make_insert( $autocommit_ref, 'autocommit' );
		$autocommit_disable         = $original_database->query( 'SET SESSION autocommit = 0' );
		$autocommit_disable_error   = $original_database->last_error;
		$autocommit_before          = $native_nonnegative_integer( $original_database->get_var( 'SELECT @@SESSION.autocommit' ) );
		$fixture_autocommit_changed = 0 === $autocommit_before;
		filecmd_assert(
			false !== $autocommit_disable
			&& '' === $autocommit_disable_error
			&& 0 === $autocommit_before
			&& '' === $original_database->last_error,
			'Fixture could not prove disabled native autocommit.'
		);
		$maybe_insert_refs[ $autocommit_ref ] = true;
		$autocommit_operation                 = $measure_operation( static fn(): ?array => $persistence->insert( $autocommit_data ) );
		$autocommit_after                     = $native_nonnegative_integer( $original_database->get_var( 'SELECT @@SESSION.autocommit' ) );
		filecmd_assert(
			null === $autocommit_operation['result']
			&& 0 === $autocommit_operation['mutation_queries']
			&& 0 === $autocommit_operation['matches']
			&& 0 === $autocommit_operation['injections']
			&& 0 === $autocommit_after
			&& '' === $original_database->last_error
			&& array() === $rows_by_reference( $autocommit_ref ),
			'Upload staging operation wrote or changed the disabled autocommit state.'
		);
		$autocommit_restore = $original_database->query( 'SET SESSION autocommit = 1' );
		filecmd_assert( false !== $autocommit_restore && '' === $original_database->last_error, 'Fixture could not restore native autocommit.' );
		$fixture_autocommit_changed = false;
		unset( $maybe_insert_refs[ $autocommit_ref ] );
		$assert_idle_autocommit();

		$assert_operation_context();
		$measurements = array(
			'original_lock_release_after_driver_drift' => true,
			'seed_insert_exact_postimage'              => true,
			'complete_native_read'                     => true,
			'promoted_complete_postimage'              => true,
			'unchanged_update_zero_ack'                => true,
			'cas_miss_native_zero'                     => true,
			'native_zero_insert'                       => array(
				'matches'          => $zero_operation['matches'],
				'injections'       => $zero_operation['injections'],
				'mutation_queries' => $zero_operation['mutation_queries'],
				'native_ack'       => $write_acknowledgement( $zero_operation, $insert_selector ),
			),
			'insert_readback_native_fault'             => array(
				'matches'                => $readback_insert_operation['matches'],
				'injections'             => $readback_insert_operation['injections'],
				'mutation_queries'       => $readback_insert_operation['mutation_queries'],
				'native_ack'             => $write_acknowledgement( $readback_insert_operation, $insert_selector ),
				'native_error_witnessed' => $readback_insert_operation['native_error'],
			),
			'update_readback_native_fault'             => array(
				'matches'                => $readback_update_operation['matches'],
				'injections'             => $readback_update_operation['injections'],
				'mutation_queries'       => $readback_update_operation['mutation_queries'],
				'native_ack'             => $write_acknowledgement( $readback_update_operation, $update_selector ),
				'native_error_witnessed' => $readback_update_operation['native_error'],
			),
			'caller_transaction_rejected'              => array(
				'mutation_queries' => $transaction_operation['mutation_queries'],
			),
			'autocommit_zero_rejected'                 => array(
				'mutation_queries'  => $autocommit_operation['mutation_queries'],
				'autocommit_before' => $autocommit_before,
				'autocommit_after'  => $autocommit_after,
			),
		);
	} finally {
		filecmd_bind_author_database( $original_database );
		if ( $lock_owned ) {
			$release_lock->invoke( $adoption, $lock_source, $original_database );
		}
		if ( $lock_observer instanceof wpdb ) {
			$lock_observer->close();
		}
		if ( $fixture_transaction_active ) {
			$rollback = $original_database->query( 'ROLLBACK' );
			filecmd_assert( false !== $rollback && '' === $original_database->last_error, 'Fixture-owned transaction cleanup failed.' );
			$fixture_transaction_active = false;
		}
		if ( $fixture_autocommit_changed ) {
			$restore = $original_database->query( 'SET SESSION autocommit = 1' );
			filecmd_assert( false !== $restore && '' === $original_database->last_error, 'Fixture autocommit cleanup failed.' );
			$fixture_autocommit_changed = false;
		}
		$original_database->suppress_errors( $original_suppression );

		foreach ( array_keys( $maybe_insert_refs ) as $reference ) {
			foreach ( $rows_by_reference( $reference ) as $row ) {
				$id = $native_nonnegative_integer( $row['id'] ?? null );
				filecmd_assert(
					null !== $id
					&& 0 === $native_nonnegative_integer( $row['item_id'] ?? null )
					&& $owner_id === $native_nonnegative_integer( $row['author_id'] ?? null )
					&& 'google_drive' === ( $row['source_type'] ?? null )
					&& ( $row['source_value'] ?? null ) === $reference,
					'Uncertain native insert cleanup refused a row outside its exact marker.'
				);
				$owned_ids[ $id ] = true;
			}
		}

		foreach ( array_keys( $owned_ids ) as $id ) {
			$row = $row_by_id( (int) $id );
			if ( null === $row ) {
				continue;
			}
			$reference = $row['source_value'] ?? null;
			filecmd_assert(
				0 === $native_nonnegative_integer( $row['item_id'] ?? null )
				&& $owner_id === $native_nonnegative_integer( $row['author_id'] ?? null )
				&& 'google_drive' === ( $row['source_type'] ?? null )
				&& is_string( $reference )
				&& in_array( $reference, $all_refs, true ),
				'Native staging cleanup refused an ID outside its owned author, item, type, or marker.'
			);
			$deleted = $original_database->delete(
				$table,
				array(
					'id'           => (int) $id,
					'item_id'      => 0,
					'author_id'    => $owner_id,
					'source_type'  => 'google_drive',
					'source_value' => $reference,
				),
				array( '%d', '%d', '%d', '%s', '%s' )
			);
			filecmd_assert( 1 === $deleted && '' === $original_database->last_error, 'Tracked native staging row cleanup failed.' );
		}

		wp_set_current_user( $original_principal );
		filecmd_bind_author_database( $original_database );
		$original_database->suppress_errors( $original_suppression );
		$after_image = $whole_table_image();
		$assert_idle_autocommit();
		filecmd_assert(
			$after_image === $before_image
			&& ( $GLOBALS['wpdb'] ?? null ) === $original_database
			&& get_current_user_id() === $original_principal
			&& $original_database->suppress_errors === $original_suppression,
			'Upload staging persistence cleanup did not restore the complete native table and caller context.'
		);
	}

	return $measurements;
}

/**
 * Prove required native item-policy failures abort the complete item projection.
 *
 * @param array<string,int> $users Runner-owned synthetic WordPress principals.
 * @return array<string,bool> Bounded native witnesses, not installed-site evidence.
 */
function filecmd_item_metadata_policy_availability_cases( array $users ): array {
	global $wpdb;

	// phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact synthetic seeds and native readback on the disposable database only.
	$database    = $wpdb;
	$actor       = get_current_user_id();
	$suppression = $database->suppress_errors;
	filecmd_assert( $database instanceof wpdb && $GLOBALS['wpdb'] === $database && is_bool( $suppression ) && '' === $database->last_error && 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $database ), 'Item-policy reads require the original idle disposable database.' );
	filecmd_assert( ! class_exists( 'IARF_LMS_Library_Gateway', false ) && ! function_exists( 'iarf_user_is_approved' ), 'Item-policy reads require the neutral membership and gateway profile.' );
	require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-item-read-service.php';
	$salt_source = ( new ReflectionFunction( 'wp_salt' ) )->getFileName();
	filecmd_assert( is_string( $salt_source ) && realpath( $salt_source ) === realpath( ABSPATH . WPINC . '/pluggable.php' ), 'Outline rehearsal requires the native Core secure-auth salt owner.' );
	$outline_salt = wp_salt( 'secure_auth' );
	filecmd_assert( is_string( $outline_salt ) && 32 <= strlen( $outline_salt ) && hash_equals( $outline_salt, wp_salt( 'secure_auth' ) ), 'Core outline cursor salt initialization was not stable before the initial census.' );
	$synthetic_groups = ! function_exists( 'groups_is_user_member' );
	if ( $synthetic_groups ) {
		/**
		 * Establish only provider presence; this isolated scope never grants access.
		 *
		 * @return bool Always deny synthetic group membership.
		 */
		function groups_is_user_member() {
			return false;
		}
	}
	$tables = array();
	$owned  = array();
	$keys   = array(
		'items'                    => 'id',
		'terms'                    => 'term_id',
		'term_relationships'       => 'term_id',
		'collections'              => 'id',
		'collection_relationships' => 'collection_id',
		'shared_access'            => 'id',
	);
	foreach ( $keys as $logical => $key ) {
		$tables[ $logical ] = filecmd_table( $logical );
		$owned[ $logical ]  = array();
	}
	$image        = static function () use ( $database, $tables, $keys, &$owned ): array {
		$image = array();
		foreach ( $keys as $logical => $key ) {
			$image[ $logical ] = array();
			if ( empty( $owned[ $logical ] ) ) {
				continue;
			}
			$sql = $database->prepare(
				'SELECT * FROM %i WHERE %i IN (' . implode( ',', array_fill( 0, count( $owned[ $logical ] ), '%d' ) ) . ') ORDER BY %i',
				array_merge( array( $tables[ $logical ], $key ), $owned[ $logical ], array( $key ) )
			);
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The exact owned identifiers and IDs are prepared above.
			$image[ $logical ] = $database->get_results( $sql, ARRAY_A );
			filecmd_assert( is_array( $image[ $logical ] ) && '' === $database->last_error, 'Item-policy owned row image failed.' );
		}
		$image['options'] = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY option_id LIMIT 10001', $database->options ), ARRAY_A );
		filecmd_assert( is_array( $image['options'] ) && 10000 >= count( $image['options'] ) && '' === $database->last_error, 'Item-policy bounded options image failed.' );
		return $image;
	};
	$before       = $image();
	$http_calls   = 0;
	$mail_before  = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 );
	$deny_http    = static function () use ( &$http_calls ) {
		++$http_calls;
		return new WP_Error( 'fixture_http_forbidden', 'External HTTP is unavailable in this fixture.' );
	};
	$measurements = array();
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX, 0 );
	try {
		wp_set_current_user( $users['generic'] );
		filecmd_assert( $users['owner'] !== $users['generic'] && get_current_user_id() === $users['generic'] && Free_Library_Membership_Adapter::current_user_has_member_access() && ! free_library_is_editor_or_admin(), 'Item-policy recipient must be the approved non-editor distinct from the owner.' );
		filecmd_assert( 'public' === get_option( 'free_library_catalogue_visibility', 'public' ) && 'public' === get_option( 'free_library_access_visibility', 'public' ), 'Item-policy fixture expects public global catalogue and content defaults.' );
		$token   = bin2hex( random_bytes( 6 ) );
		$share   = 'm06-native-collection-token';
		$service = new Free_Library_Item_Read_Service();
		filecmd_assert( method_exists( $service, 'get_item_outline' ) && method_exists( $service, 'get_item_root' ) && method_exists( $service, 'get_item_media_context' ) && method_exists( $service, 'get_item_media_context_for_edit' ), 'Required root-media context methods are unavailable.' );
		$parent_id        = filecmd_item( 'policy-parent-' . $token, $users['generic'], 'publish', 'public' );
		$owned['items'][] = $parent_id;
		$child_id         = filecmd_item( 'policy-child-' . $token, $users['owner'], 'publish', 'private' );
		$owned['items'][] = $child_id;
		$private_id       = filecmd_item( 'policy-collection-item-' . $token, $users['owner'], 'publish', 'private' );
		$owned['items'][] = $private_id;
		filecmd_assert(
			1 === $database->update(
				$tables['items'],
				array(
					'parent_id'   => $parent_id,
					'is_unlisted' => 1,
				),
				array( 'id' => $child_id )
			),
			'Item-policy private unlisted child seed failed.'
		);
		filecmd_assert(
			1 === $database->insert(
				$tables['terms'],
				array(
					'taxonomy'          => 'type',
					'name'              => 'Policy unit',
					'slug'              => 'policy-unit-' . $token,
					'parent'            => 0,
					'logical_archetype' => 'unit',
					'show_in_catalogue' => 0,
					'media_type'        => 'document',
				)
			),
			'Item-policy structural type seed failed.'
		);
		$term_id                       = (int) $database->insert_id;
		$owned['terms'][]              = $term_id;
		$owned['term_relationships'][] = $term_id;
		$unit_row                      = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE term_id = %d', $tables['terms'], $term_id ), ARRAY_A );
		filecmd_assert( is_array( $unit_row ) && 'unit' === $unit_row['logical_archetype'] && 0 === (int) $unit_row['show_in_catalogue'] && '' === $database->last_error, 'Outline unit type did not retain its exact non-catalogue native postimage.' );
		filecmd_assert(
			0 < $term_id && 1 === $database->insert(
				$tables['term_relationships'],
				array(
					'item_id' => $child_id,
					'term_id' => $term_id,
				)
			),
			'Item-policy child type relationship seed failed.'
		);
		filecmd_assert(
			1 === $database->insert(
				$tables['collections'],
				array(
					'bp_group_id'   => 0,
					'parent_id'     => 0,
					'term_id'       => 0,
					'title'         => 'Policy collection',
					'slug'          => 'policy-collection-' . $token,
					'description'   => '',
					'display_mode'  => 'items',
					'author_id'     => $users['owner'],
					'visibility'    => 'private',
					'sharing_token' => $share,
					'date_created'  => '2026-11-01 12:00:00',
					'date_modified' => '2026-11-01 12:00:00',
				)
			),
			'Item-policy private collection seed failed.'
		);
		$collection_id                       = (int) $database->insert_id;
		$owned['collections'][]              = $collection_id;
		$owned['collection_relationships'][] = $collection_id;
		filecmd_assert(
			0 < $collection_id && 1 === $database->insert(
				$tables['collection_relationships'],
				array(
					'collection_id' => $collection_id,
					'item_id'       => $private_id,
				)
			),
			'Item-policy direct collection membership seed failed.'
		);
		filecmd_assert( 0 === (int) filecmd_row( $tables['items'], $private_id )['parent_id'] && (int) filecmd_row( $tables['items'], $private_id )['author_id'] === $users['owner'], 'Collection inheritance item must remain top-level and same-owner.' );
		filecmd_assert(
			1 === $database->insert(
				$tables['shared_access'],
				array(
					'entity_type' => 'item',
					'entity_id'   => $child_id,
					'user_id'     => $users['generic'],
					'date_shared' => '2026-11-01 12:00:00',
				)
			),
			'Item-policy named item grant seed failed.'
		);
		$item_grant               = (int) $database->insert_id;
		$owned['shared_access'][] = $item_grant;
		filecmd_assert( 0 < $item_grant, 'Item-policy grant lacks its native identity.' );

		$expected = $image();
		$run      = static function ( callable $read, string $label, bool $observe_read = true ) use ( $database, $users, $suppression, $image, &$expected, &$http_calls, $mail_before ) {
			filecmd_assert( $GLOBALS['wpdb'] === $database && get_current_user_id() === $users['generic'] && false === Free_Library_Transaction_State::is_active( $database ) && $database->suppress_errors === $suppression, 'Item-policy read lost original session ownership: ' . $label );
			$writes = 0;
			$watch  = static function ( string $sql ) use ( &$writes ): string {
				if ( 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET|LOCK|UNLOCK)\b/i', $sql ) ) {
					++$writes;
				}
				return $sql;
			};
			if ( $observe_read ) {
				add_filter( 'query', $watch, PHP_INT_MIN );
			}
			try {
				$result = $read();
			} finally {
				if ( $observe_read ) {
					remove_filter( 'query', $watch, PHP_INT_MIN );
				}
			}
			filecmd_assert( 0 === $writes && 0 === $http_calls && (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) === $mail_before && $GLOBALS['wpdb'] === $database && get_current_user_id() === $users['generic'] && $database->suppress_errors === $suppression && false === Free_Library_Transaction_State::is_active( $database ), 'Item-policy read changed native state or attempted external effects: ' . $label );
			filecmd_assert( $expected === $image(), 'Item-policy read changed seeded preimages or options: ' . $label );
			return $result;
		};
		$detail   = static fn() => $service->get_item( $parent_id );
		$positive = $run( $detail, 'item_grant_positive' );
		filecmd_assert( is_array( $positive ) && (int) ( $positive['id'] ?? 0 ) === $parent_id && array( $child_id ) === array_map( 'intval', wp_list_pluck( $positive['structure'] ?? array(), 'id' ) ), 'A live exact item grant did not expose the private unlisted child in complete detail.' );
		$root_mask        = array_fill_keys( array( 'id', 'title', 'slug', 'visibility', 'can_share', 'can_edit', 'permalink', 'authors_full', 'date_display', 'publisher', 'identifier_1', 'identifier_2', 'versions', 'assets', 'translations', 'language_code', 'content_revision', 'thumbnail_image', 'thumbnail_url' ), true );
		$view_root        = array_intersect_key( $positive, $root_mask );
		$child_sql        = static function ( string $sql ) use ( $tables ): bool {
			return 1 === preg_match( '/\bFROM\s+`?' . preg_quote( $tables['items'], '/' ) . '`?(?:\s|$)/i', $sql )
				&& 1 === preg_match( '/\bWHERE\s+(?:(?:child|descendant)\.)?parent_id\s*(?:=|IN\s*\()/i', $sql );
		};
		$child_missing    = $database->prepare( 'SELECT fl_root_media_child_missing_probe FROM %i', $tables['items'] );
		$child_injections = 0;
		$inject_child     = static function ( string $sql ) use ( $child_sql, $child_missing, &$child_injections ): string {
			if ( $child_sql( $sql ) ) {
				++$child_injections;
				return $child_missing;
			}
			return $sql;
		};
		$view_context     = $run(
			static function () use ( $database, $inject_child, $service, $parent_id ) {
				$previous = $database->suppress_errors( true );
				add_filter( 'query', $inject_child );
				try {
					return $service->get_item_media_context( $parent_id );
				} finally {
					remove_filter( 'query', $inject_child );
					$database->suppress_errors( $previous );
				}
			},
			'root_media_view'
		);
		filecmd_assert( 0 === $child_injections && $view_root === $view_context, 'Root-media view queried child hierarchy or changed the present root field mask.' );
		$expected_omitted = $positive;
		unset( $expected_omitted['structure'], $expected_omitted['auxiliary'] );
		$expected_omitted['hierarchy_included'] = false;
		$omitted                                = $run(
			static function () use ( $database, $inject_child, $service, $parent_id ) {
				$previous = $database->suppress_errors( true );
				add_filter( 'query', $inject_child );
				try {
					return $service->get_item_root( $parent_id );
				} finally {
					remove_filter( 'query', $inject_child );
					$database->suppress_errors( $previous );
				}
			},
			'normal_root_omit'
		);
		filecmd_assert( 0 === $child_injections && $expected_omitted === $omitted, 'Hierarchy omission queried children/presence or changed a non-hierarchy root field.' );
		$run( static fn() => filecmd_required_read_fault( $detail, $child_sql, $child_missing, 'full_view_child_sql', 1, 'catalogue_unavailable', 503 ), 'full_view_child_sql', false );

		$edit_parent_preimage = filecmd_row( $tables['items'], $parent_id );
		$edit_child_preimage  = filecmd_row( $tables['items'], $child_id );
		filecmd_assert( 1 === $database->update( $tables['items'], array( 'visibility' => 'private' ), array( 'id' => $parent_id ) ) && '' === $database->last_error, 'Root-media edit private parent update was not acknowledged.' );
		$expected = $image();
		try {
			filecmd_assert( true === free_library_user_can_edit_item( $parent_id, array(), $users['generic'] ), 'Root-media edit principal cannot edit its own private parent.' );
			$edit_read      = static fn() => $service->get_item_for_edit( $parent_id );
			$edit_rest_base = '/' . Free_Library_REST_API::instance()->get_namespace() . '/items';
			$run(
				static function () use ( $edit_rest_base ): bool {
					require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-items-controller.php';
					$storage_initializations = 0;
					$observe_storage         = static function ( array $uploads ) use ( &$storage_initializations ): array {
						++$storage_initializations;
						return $uploads;
					};
					add_filter( 'upload_dir', $observe_storage );
					try {
						$controller = new Free_Library_REST_Items_Controller();
					} finally {
						remove_filter( 'upload_dir', $observe_storage );
					}
					filecmd_assert( 0 === $storage_initializations, 'Read controller construction must not initialize upload storage.' );
					$server = rest_get_server();
					$routes = $server->get_routes();
					if ( ! isset( $routes[ $edit_rest_base . '/(?P<id>[\d]+)' ] ) ) {
						$controller->register_routes();
					}
					filecmd_assert( isset( $server->get_routes()[ $edit_rest_base . '/(?P<id>[\d]+)' ] ), 'Native edit route is unavailable.' );
					return true;
				},
				'edit_rest_initialize',
				false
			);
			$edit_dispatch = static function ( string $label ) use ( $run, $edit_rest_base, $parent_id ): WP_REST_Response {
				$request = new WP_REST_Request( 'GET', $edit_rest_base . '/' . $parent_id );
				$request->set_query_params(
					array(
						'context'   => 'edit',
						'hierarchy' => 'include',
					)
				);
				return $run( static fn() => rest_do_request( $request ), $label );
			};
			filecmd_assert( false === free_library_user_can_edit_item( $child_id, array(), $users['generic'] ), 'An exact read grant must not supply child edit authority.' );
			$foreign_edit = $run( $edit_read, 'full_edit_foreign_read_grant' );
			filecmd_assert( is_wp_error( $foreign_edit ) && 'rest_forbidden' === $foreign_edit->get_error_code() && array( 'status' => 403 ) === $foreign_edit->get_error_data(), 'A foreign child must refuse the entire authoring projection.' );
			$foreign_rest = $edit_dispatch( 'rest_edit_foreign_read_grant' );
			filecmd_assert( 403 === $foreign_rest->get_status() && 'rest_forbidden' === ( $foreign_rest->get_data()['code'] ?? null ), 'Core edit dispatch must not disclose a read-granted foreign child.' );

			filecmd_assert( 1 === $database->update( $tables['items'], array( 'author_id' => $users['generic'] ), array( 'id' => $child_id ) ) && '' === $database->last_error, 'Admitted edit child ownership seed failed.' );
			$expected  = $image();
			$full_edit = $run( $edit_read, 'full_edit_positive' );
			filecmd_assert( is_array( $full_edit ) && array( $child_id ) === array_map( 'intval', wp_list_pluck( $full_edit['structure'] ?? array(), 'id' ) ), 'Full edit lost the existing private child structure.' );
			$full_rest = $edit_dispatch( 'rest_edit_positive' );
			filecmd_assert( 200 === $full_rest->get_status() && $full_edit === $full_rest->get_data(), 'Core edit dispatch must preserve the admitted native projection.' );
			$edit_root        = array_intersect_key( $full_edit, $root_mask );
			$child_injections = 0;
			$edit_context     = $run(
				static function () use ( $database, $inject_child, $service, $parent_id ) {
					$previous = $database->suppress_errors( true );
					add_filter( 'query', $inject_child );
					try {
						return $service->get_item_media_context_for_edit( $parent_id );
					} finally {
						remove_filter( 'query', $inject_child );
						$database->suppress_errors( $previous );
					}
				},
				'root_media_edit'
			);
			filecmd_assert( 0 === $child_injections && $edit_root === $edit_context, 'Root-media edit queried child hierarchy or changed the present root field mask.' );
			$run( static fn() => filecmd_required_read_fault( $edit_read, $child_sql, $child_missing, 'full_edit_child_sql', 1, 'catalogue_unavailable', 503 ), 'full_edit_child_sql', false );

			$edit_native_controller = new Free_Library_REST_Items_Controller();
			$edit_native_request    = new WP_REST_Request( 'GET', $edit_rest_base . '/' . $parent_id );
			$edit_native_request->set_url_params( array( 'id' => $parent_id ) );
			$edit_native_request->set_query_params( array( 'context' => 'edit' ) );
			$permission_item_sql     = $database->prepare( 'SELECT * FROM %i WHERE id = %d', $tables['items'], $parent_id );
			$permission_item_missing = $database->prepare( 'SELECT fl_m04a_permission_missing_probe FROM %i', $tables['items'] );
			$run(
				static fn() => filecmd_required_read_fault( static fn() => $edit_native_controller->get_item( $edit_native_request ), $permission_item_sql, $permission_item_missing, 'edit_permission_item_sql', 1, 'catalogue_unavailable', 503 ),
				'edit_permission_item_sql',
				false
			);

			$permission_group_preimage = filecmd_row( $tables['collections'], $collection_id );
			$permission_link_added     = false;
			try {
				filecmd_assert( 1 === $database->update( $tables['collections'], array( 'bp_group_id' => 777 ), array( 'id' => $collection_id ) ) && '' === $database->last_error, 'Permission group context seed failed.' );
				filecmd_assert(
					1 === $database->insert(
						$tables['collection_relationships'],
						array(
							'collection_id' => $collection_id,
							'item_id'       => $parent_id,
						)
					) && '' === $database->last_error,
					'Permission group relationship seed failed.'
				);
				$permission_link_added = true;
				filecmd_assert( 1 === $database->update( $tables['items'], array( 'visibility' => 'public' ), array( 'id' => $parent_id ) ) && '' === $database->last_error, 'Permission group root visibility seed failed.' );
				$expected = $image();
				filecmd_assert( true === free_library_user_can_edit_item( $parent_id, array(), $users['generic'] ), 'The existing owner/group authority must permit the group fault control.' );
				$group_positive = $edit_dispatch( 'rest_edit_group_positive' );
				filecmd_assert( 200 === $group_positive->get_status(), 'The clean native group authority control failed.' );
				$permission_group_sql = $database->prepare( 'SELECT DISTINCT c.bp_group_id FROM %i c JOIN %i cr ON c.id = cr.collection_id WHERE cr.item_id = %d AND c.bp_group_id > 0', $tables['collections'], $tables['collection_relationships'], $parent_id );
				$permission_match     = static fn( string $sql ): bool => preg_replace( '/\s+/', ' ', trim( $sql ) ) === $permission_group_sql;
				$permission_missing   = $database->prepare( 'SELECT fl_m04a_permission_missing_probe FROM %i', $tables['collections'] );
				foreach ( array( 1, 2, 3 ) as $occurrence ) {
					$label = 'edit_group_authority_sql_' . $occurrence;
					$run( static fn() => filecmd_required_read_fault( $edit_read, $permission_match, $permission_missing, $label, $occurrence, 'catalogue_unavailable', 503 ), $label, false );
				}
				$media_permission_read = static fn() => $service->get_item_media_context_for_edit( $parent_id );
				foreach ( array( 1, 2 ) as $occurrence ) {
					$label = 'media_group_capability_sql_' . $occurrence;
					$run( static fn() => filecmd_required_read_fault( $media_permission_read, $permission_match, $permission_missing, $label, $occurrence, 'catalogue_unavailable', 503 ), $label, false );
				}
			} finally {
				if ( $permission_link_added ) {
					filecmd_assert(
						1 === $database->delete(
							$tables['collection_relationships'],
							array(
								'collection_id' => $collection_id,
								'item_id'       => $parent_id,
							)
						) && '' === $database->last_error,
						'Permission group relationship restoration failed.'
					);
				}
				$permission_group_restored = $database->update( $tables['collections'], array( 'bp_group_id' => $permission_group_preimage['bp_group_id'] ), array( 'id' => $collection_id ) );
				filecmd_assert( in_array( $permission_group_restored, array( 0, 1 ), true ) && (int) filecmd_row( $tables['collections'], $collection_id )['bp_group_id'] === (int) $permission_group_preimage['bp_group_id'] && '' === $database->last_error, 'Permission group context restoration failed.' );
				$permission_root_restored = $database->update( $tables['items'], array( 'visibility' => 'private' ), array( 'id' => $parent_id ) );
				filecmd_assert( in_array( $permission_root_restored, array( 0, 1 ), true ) && 'private' === filecmd_row( $tables['items'], $parent_id )['visibility'] && '' === $database->last_error, 'Permission group root restoration failed.' );
				$expected = $image();
			}
			$marker_cases = array(
				'owned'      => array(
					'lms_course_id'   => $parent_id,
					'lms_sync_mode'   => 'owned',
					'lms_entity_type' => 'lesson',
					'lms_entity_id'   => $child_id,
				),
				'ambiguous'  => array(
					'lms_course_id'   => $parent_id,
					'lms_entity_type' => 'lesson',
					'lms_entity_id'   => $child_id,
				),
				'linked'     => array(
					'lms_course_id'   => $parent_id,
					'lms_sync_mode'   => 'linked',
					'lms_entity_type' => 'lesson',
					'lms_entity_id'   => $child_id,
				),
				'structural' => array(),
			);
			foreach ( $marker_cases as $kind => $markers ) {
				filecmd_assert(
					1 === $database->update(
						$tables['items'],
						array(
							'lms_mode'   => 1,
							'extra_data' => wp_json_encode( $markers ),
						),
						array( 'id' => $child_id )
					) && '' === $database->last_error,
					'Child marker seed failed: ' . $kind
				);
				$expected        = $image();
				$classifier_kind = 'structural' === $kind ? 'standalone' : $kind;
				filecmd_assert( Free_Library_LMS_Projection_Classifier::classify( filecmd_row( $tables['items'], $child_id ) )['kind'] === $classifier_kind, 'Native child marker does not establish its intended class.' );
				$marked_edit = $run( $edit_read, 'full_edit_child_' . $kind );
				$marked_rest = $edit_dispatch( 'rest_edit_child_' . $kind );
				if ( in_array( $kind, array( 'owned', 'ambiguous' ), true ) ) {
					filecmd_assert( is_wp_error( $marked_edit ) && 'rest_forbidden' === $marked_edit->get_error_code() && array( 'status' => 403 ) === $marked_edit->get_error_data(), 'Managed or ambiguous child authority cannot inherit root edit access.' );
					filecmd_assert( 403 === $marked_rest->get_status() && 'rest_forbidden' === ( $marked_rest->get_data()['code'] ?? null ), 'Core edit dispatch must refuse a managed or ambiguous child.' );
				} else {
					filecmd_assert( is_array( $marked_edit ) && 200 === $marked_rest->get_status() && $marked_edit === $marked_rest->get_data(), 'Library-owned linked and structural children retain canonical edit access.' );
				}
			}
			filecmd_assert(
				1 === $database->update(
					$tables['items'],
					array(
						'lms_mode'   => $edit_child_preimage['lms_mode'],
						'extra_data' => $edit_child_preimage['extra_data'],
					),
					array( 'id' => $child_id )
				) && '' === $database->last_error,
				'Child marker restoration failed.'
			);
			$expected = $image();

			filecmd_assert(
				1 === $database->update(
					$tables['items'],
					array(
						'lms_mode'   => 1,
						'extra_data' => wp_json_encode( $marker_cases['owned'] ),
					),
					array( 'id' => $parent_id )
				) && '' === $database->last_error,
				'Caller-authorized owned root media seed failed.'
			);
			$expected         = $image();
			$owned_root_media = $run( static fn() => $service->get_item_media_context_for_edit( $parent_id ), 'owned_root_media_caller_contract' );
			filecmd_assert( is_array( $owned_root_media ) && false === $owned_root_media['can_edit'], 'Root media must preserve separate caller-owned LMS authoring authority without inventing Library edit access.' );
			$owned_root_edit = $edit_dispatch( 'rest_owned_root_edit_refused' );
			filecmd_assert( 403 === $owned_root_edit->get_status(), 'Owned root media eligibility must not grant ordinary REST edit access.' );
			filecmd_assert(
				1 === $database->update(
					$tables['items'],
					array(
						'lms_mode'   => $edit_parent_preimage['lms_mode'],
						'extra_data' => $edit_parent_preimage['extra_data'],
					),
					array( 'id' => $parent_id )
				) && '' === $database->last_error,
				'Root marker restoration failed.'
			);
			$expected = $image();

			$actor_changed = false;
			$change_actor  = static function ( array $allcaps, array $caps, array $args, WP_User $user ) use ( $users, &$actor_changed ): array {
				unset( $caps, $args );
				if ( ! $actor_changed && (int) $user->ID === $users['generic'] ) {
					$actor_changed = true;
					wp_set_current_user( $users['owner'] );
				}
				return $allcaps;
			};
			$actor_request = new WP_REST_Request( 'GET', $edit_rest_base . '/' . $parent_id );
			$actor_request->set_query_params( array( 'context' => 'edit' ) );
			$actor_response = $run(
				static function () use ( $change_actor, $actor_request, $users ): WP_REST_Response {
					add_filter( 'user_has_cap', $change_actor, PHP_INT_MAX, 4 );
					try {
						return rest_do_request( $actor_request );
					} finally {
						remove_filter( 'user_has_cap', $change_actor, PHP_INT_MAX );
						wp_set_current_user( $users['generic'] );
					}
				},
				'rest_edit_actor_drift'
			);
			filecmd_assert( $actor_changed && 503 === $actor_response->get_status() && 'catalogue_unavailable' === ( $actor_response->get_data()['code'] ?? null ), 'Core edit dispatch must refuse principal drift during canonical authorization.' );

			$edit_root_sql = $database->prepare( 'SELECT * FROM %i WHERE id = %d', $tables['items'], $parent_id );
			foreach ( array( 'get_item_for_edit', 'get_item_media_context_for_edit' ) as $edit_method ) {
				foreach ( array( false, true ) as $throw_after_drift ) {
					$driver_changed = false;
					$change_driver  = static function ( string $sql ) use ( $edit_root_sql, $throw_after_drift, &$driver_changed ): string {
						if ( ! $driver_changed && $sql === $edit_root_sql ) {
							$driver_changed  = true;
							$GLOBALS['wpdb'] = new stdClass(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This owned native fault is restored immediately after the read.
							if ( $throw_after_drift ) {
								throw new RuntimeException( 'Synthetic native read callback failure.' );
							}
						}
						return $sql;
					};
					$driver_result  = $run(
						static function () use ( $change_driver, $service, $parent_id, $edit_method, $database ) {
							add_filter( 'query', $change_driver, PHP_INT_MAX );
							try {
								return $service->$edit_method( $parent_id );
							} finally {
								remove_filter( 'query', $change_driver, PHP_INT_MAX );
								$GLOBALS['wpdb'] = $database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact owned native port, not a replacement connection.
							}
						},
						'edit_driver_drift_' . $edit_method . ( $throw_after_drift ? '_throw' : '' )
					);
					filecmd_assert( $driver_changed && is_wp_error( $driver_result ) && 'catalogue_unavailable' === $driver_result->get_error_code() && array( 'status' => 503 ) === $driver_result->get_error_data(), 'Both native edit boundaries must refuse a changed database, including thrown reads.' );
				}
			}
		} finally {
			$restore_child = $database->update(
				$tables['items'],
				array(
					'author_id'  => $edit_child_preimage['author_id'],
					'lms_mode'   => $edit_child_preimage['lms_mode'],
					'extra_data' => $edit_child_preimage['extra_data'],
				),
				array( 'id' => $child_id )
			);
			filecmd_assert( in_array( $restore_child, array( 0, 1 ), true ) && '' === $database->last_error && array_intersect_key( filecmd_row( $tables['items'], $child_id ), array_flip( array( 'author_id', 'lms_mode', 'extra_data' ) ) ) === array_intersect_key( $edit_child_preimage, array_flip( array( 'author_id', 'lms_mode', 'extra_data' ) ) ), 'Edit child fixture restoration was not verified.' );
			filecmd_assert(
				1 === $database->update(
					$tables['items'],
					array(
						'visibility' => $edit_parent_preimage['visibility'],
						'lms_mode'   => $edit_parent_preimage['lms_mode'],
						'extra_data' => $edit_parent_preimage['extra_data'],
					),
					array( 'id' => $parent_id )
				) && '' === $database->last_error,
				'Root-media parent restoration was not acknowledged.'
			);
			$expected = $image();
		}
		$item_sql  = $database->prepare( "SELECT 1 AS can_access FROM %i WHERE entity_type = 'item' AND entity_id = %d AND user_id = %d LIMIT 1", $tables['shared_access'], $child_id, $users['generic'] );
		$group_sql = $database->prepare( 'SELECT DISTINCT c.bp_group_id FROM %i c JOIN %i cr ON c.id = cr.collection_id WHERE cr.item_id = %d AND c.bp_group_id > 0', $tables['collections'], $tables['collection_relationships'], $child_id );
		$fault     = static function ( callable $read, string|callable $sql, string $table, string $label ) use ( $database, $run ): void {
			$missing = $database->prepare( 'SELECT fl_m06_policy_missing_probe FROM %i', $table );
			// The shared fault helper watches the actual read before its own transaction-state probe.
			$run( static fn() => filecmd_required_read_fault( $read, $sql, $missing, $label, 1, 'catalogue_unavailable', 503 ), $label, false );
		};
		$fault( $detail, $item_sql, $tables['shared_access'], 'item_grant' );
		$fault( static fn() => $service->get_item_outline( $parent_id ), $item_sql, $tables['shared_access'], 'outline_item_grant' );
		filecmd_assert( 1 === $database->delete( $tables['shared_access'], array( 'id' => $item_grant ) ) && '' === $database->last_error, 'Item-policy named grant removal was not acknowledged.' );
		$expected = $image();
		filecmd_assert( array() === $expected['shared_access'], 'Item-policy removed grant remains present.' );
		$denied = $run( $detail, 'clean_child_denial' );
		filecmd_assert( is_array( $denied ) && (int) ( $denied['id'] ?? 0 ) === $parent_id && array() === ( $denied['structure'] ?? null ) && array() === ( $denied['auxiliary'] ?? null ), 'Clean child denial did not produce a complete empty outline.' );
		$fault( $detail, $group_sql, $tables['collections'], 'groups' );

		$token_read     = static fn() => $service->get_item( $private_id, $share );
		$token_positive = $run( $token_read, 'collection_token_positive' );
		filecmd_assert( is_array( $token_positive ) && (int) ( $token_positive['id'] ?? 0 ) === $private_id, 'Live collection token lost direct same-owner item access.' );
		$token_sql = $database->prepare( "SELECT c.id, c.sharing_token FROM %i c JOIN %i cr ON cr.collection_id = c.id WHERE cr.item_id = %d AND c.sharing_token = %s AND c.visibility = 'private' AND c.bp_group_id = 0 AND c.author_id = %d LIMIT 1", $tables['collections'], $tables['collection_relationships'], $private_id, $share, $users['owner'] );
		$fault( $token_read, $token_sql, $tables['collections'], 'collection_token' );
		$fault( static fn() => $service->get_item_media_context( $private_id, $share ), $token_sql, $tables['collections'], 'root_media_collection_token' );
		$fault( static fn() => $service->get_item_root( $private_id, $share ), $token_sql, $tables['collections'], 'omit_collection_token' );
		$root_lookup  = static function ( string $sql ) use ( $tables, $parent_id ): bool {
			return preg_replace( '/\s+/', ' ', str_replace( '`', '', trim( $sql ) ) ) === ( 'SELECT * FROM ' . $tables['items'] . ' WHERE id = ' . $parent_id );
		};
		$root_missing = $database->prepare( 'SELECT fl_hierarchy_root_missing_probe FROM %i', $tables['items'] );
		$run( static fn() => filecmd_required_read_fault( static fn() => $service->get_item_root( $parent_id ), $root_lookup, $root_missing, 'omit_root_lookup', 1, 'db_error', 500 ), 'omit_root_lookup', false );
		$run( static fn() => filecmd_required_read_fault( static fn() => $service->get_item_outline( $parent_id ), $root_lookup, $root_missing, 'outline_root_lookup', 1, 'db_error', 500 ), 'outline_root_lookup', false );
		$fault( static fn() => $service->get_item_outline( $parent_id ), $child_sql, $tables['items'], 'outline_child_read' );
		$outline_denied = $run( static fn() => $service->get_item_outline( $child_id ), 'outline_private_parent_denied' );
		filecmd_assert(
			array(
				'error_code' => 'rest_forbidden',
				'status'     => 403,
			) === filecmd_error( $outline_denied ) && array( 'status' => 403 ) === $outline_denied->get_error_data(),
			'Outline parent denial changed its exact finite refusal or returned partial data.'
		);
		$references_table = filecmd_table( 'item_relations' );
		$reference_lookup = static function ( string $sql ) use ( $references_table, $parent_id ): bool {
			$normalized = str_replace( '`', '', $sql );
			return str_contains( $normalized, 'FROM ' . $references_table . ' r ' ) && str_contains( $normalized, 'WHERE r.parent_item_id IN (' . $parent_id . ')' );
		};
		$fault( static fn() => $service->get_item_root( $parent_id ), $reference_lookup, $references_table, 'omit_required_references' );
		filecmd_assert(
			1 === $database->insert(
				$tables['shared_access'],
				array(
					'entity_type' => 'collection',
					'entity_id'   => $collection_id,
					'user_id'     => $users['generic'],
					'date_shared' => '2026-11-01 12:00:00',
				)
			),
			'Item-policy named collection grant seed failed.'
		);
		$collection_grant         = (int) $database->insert_id;
		$owned['shared_access'][] = $collection_grant;
		filecmd_assert( 0 < $collection_grant, 'Item-policy collection grant lacks its native identity.' );
		$expected       = $image();
		$grant_read     = static fn() => $service->get_item( $private_id );
		$grant_positive = $run( $grant_read, 'collection_grant_positive' );
		filecmd_assert( is_array( $grant_positive ) && (int) ( $grant_positive['id'] ?? 0 ) === $private_id, 'Live named collection grant lost direct same-owner item access.' );
		$grant_sql = $database->prepare( "SELECT 1 AS can_access FROM %i sa JOIN %i c ON c.id = sa.entity_id JOIN %i cr ON cr.collection_id = c.id WHERE sa.entity_type = 'collection' AND sa.user_id = %d AND cr.item_id = %d AND c.visibility = 'private' AND c.bp_group_id = 0 AND c.author_id = %d LIMIT 1", $tables['shared_access'], $tables['collections'], $tables['collection_relationships'], $users['generic'], $private_id, $users['owner'] );
		$fault( $grant_read, $grant_sql, $tables['shared_access'], 'collection_grant' );
		$assert_limit             = static function ( $response, string $code, string $label ) use ( $token ): void {
			filecmd_assert(
				$response instanceof WP_Error && array(
					'error_code' => $code,
					'status'     => 413,
				) === filecmd_error( $response ) && array( 'status' => 413 ) === $response->get_error_data() && array( $code ) === $response->get_error_codes(),
				'Catalogue limit returned partial data or changed its finite error: ' . $label
			);
			$public = rest_convert_error_to_response( $response )->get_data();
			$json   = wp_json_encode( $public );
			filecmd_assert( array( 'code', 'message', 'data' ) === array_keys( $public ) && array( 'status' => 413 ) === $public['data'] && is_string( $json ) && ! str_contains( $json, $token ) && 0 === preg_match( '/"(?:id|title|structure|auxiliary|versions|assets)"\s*:/', $json ), 'Catalogue limit exposed seed identities or a partial projection: ' . $label );
		};
		$observed_child_queries   = array();
		$observe_children         = static function ( string $sql ) use ( $child_sql, &$observed_child_queries ): string {
			if ( $child_sql( $sql ) ) {
				$bound = array();
				filecmd_assert( 1 === preg_match( '/ORDER BY\s+(?:child\.)?menu_order ASC,\s*(?:child\.)?id ASC LIMIT ([1-9][0-9]*)\z/i', $sql, $bound ) && 1001 >= (int) $bound[1], 'Native child query lost its stable order or prepared finite numeric limit.' );
				$observed_child_queries[] = $sql;
			}
			return $sql;
		};
		$outline_queries          = array();
		$outline_forbidden_tables = array_map( 'filecmd_table', array( 'item_versions', 'authors', 'item_author_relationships', 'item_relations' ) );
		$outline_read             = static function ( int $id, string $cursor = '', int $per_page = 25, string $bearer = '', string $language = '' ) use ( $run, $service, $outline_forbidden_tables, &$outline_queries ) {
			$outline_queries = array();
			return $run(
				static function () use ( $service, $id, $cursor, $per_page, $bearer, $language, $outline_forbidden_tables, &$outline_queries ) {
					$watch_outline = static function ( string $sql ) use ( $outline_forbidden_tables, &$outline_queries ): string {
						$outline_queries[] = $sql;
						filecmd_assert( ! str_contains( $sql, '_fl_has_published_children' ) && ! str_contains( $sql, 'descendant.parent_id' ), 'Outline read attempted descendant/presence enrichment.' );
						foreach ( $outline_forbidden_tables as $table ) {
							filecmd_assert( 0 === preg_match( '/\b(?:FROM|JOIN)\s+`?' . preg_quote( $table, '/' ) . '`?(?:\s|$)/i', $sql ), 'Outline read attempted version, author, media or reference enrichment.' );
						}
						return $sql;
					};
					add_filter( 'query', $watch_outline, PHP_INT_MIN );
					try {
						return $service->get_item_outline( $id, $cursor, $per_page, $bearer, $language );
					} finally {
						remove_filter( 'query', $watch_outline, PHP_INT_MIN );
					}
				},
				'bounded_outline'
			);
		};
		$assert_outline           = static function ( $page, int $id ): void {
			filecmd_assert( is_array( $page ) && array( 'schema', 'parent_id', 'items', 'next_cursor' ) === array_keys( $page ) && 'free-library.item-outline.v1' === $page['schema'] && $id === $page['parent_id'] && is_array( $page['items'] ) && array_is_list( $page['items'] ) && 100 >= count( $page['items'] ) && ( null === $page['next_cursor'] || ( is_string( $page['next_cursor'] ) && '' !== $page['next_cursor'] && 1024 >= strlen( $page['next_cursor'] ) ) ), 'Outline page changed its exact finite envelope.' );
			foreach ( $page['items'] as $node ) {
				filecmd_assert( is_array( $node ) && array( 'id', 'title', 'slug', 'type_name', 'type_slug', 'kind', 'hierarchy_included' ) === array_keys( $node ) && is_int( $node['id'] ) && 0 < $node['id'] && is_string( $node['title'] ) && is_string( $node['slug'] ) && is_string( $node['type_name'] ) && is_string( $node['type_slug'] ) && in_array( $node['kind'], array( 'structure', 'auxiliary' ), true ) && false === $node['hierarchy_included'], 'Outline node exposed a non-metadata field or changed its finite schema.' );
			}
		};
		add_filter( 'query', $observe_children );
		try {
			$deep_root        = filecmd_item( 'hierarchy-deep-' . $token, $users['generic'], 'publish', 'public' );
			$owned['items'][] = $deep_root;
			$chain            = array();
			$previous_parent  = $deep_root;
			foreach ( range( 1, 5 ) as $level ) {
				$id               = filecmd_item( 'hierarchy-level-' . $level . '-' . $token, $users['generic'], 'publish', 'public' );
				$owned['items'][] = $id;
				$chain[]          = $id;
				filecmd_assert(
					1 === $database->update(
						$tables['items'],
						array(
							'parent_id'   => $previous_parent,
							'is_unlisted' => 1,
							'status'      => 'publish',
						),
						array( 'id' => $id )
					) && '' === $database->last_error,
					'Deep hierarchy native child setup failed.'
				);
				filecmd_assert(
					1 === $database->insert(
						$tables['term_relationships'],
						array(
							'item_id' => $id,
							'term_id' => $term_id,
						)
					) && '' === $database->last_error,
					'Deep hierarchy native unit relation setup failed.'
				);
				$previous_parent = $id;
			}
			filecmd_assert( 6 === count( array_unique( array_merge( array( $deep_root ), $chain ) ) ), 'Deep hierarchy did not retain six distinct native identities.' );
			$expected               = $image();
			$observed_child_queries = array();
			$assert_limit( $run( static fn() => $service->get_item( $deep_root ), 'deep_public_limit' ), 'catalogue_hierarchy_limit', 'deep_public_limit' );
			filecmd_assert( ! empty( $observed_child_queries ), 'Deep public refusal did not perform bounded native child reads.' );
			$observed_child_queries = array();
			$deep_context           = $run( static fn() => $service->get_item_media_context( $deep_root ), 'deep_root_media' );
			filecmd_assert( is_array( $deep_context ) && (int) ( $deep_context['id'] ?? 0 ) === $deep_root && array() === $observed_child_queries, 'Deep root-media context read child hierarchy or failed.' );
			$deep_public_preimage = filecmd_row( $tables['items'], $deep_root );
			filecmd_assert( 1 === $database->update( $tables['items'], array( 'visibility' => 'private' ), array( 'id' => $deep_root ) ) && '' === $database->last_error, 'Deep edit root private setup was not acknowledged.' );
			$deep_edit_preimages = array();
			try {
				// Published public ownership alone does not grant canonical edit authority.
				foreach ( $chain as $deep_child ) {
					$deep_edit_preimages[ $deep_child ] = filecmd_row( $tables['items'], $deep_child );
					filecmd_assert( 1 === $database->update( $tables['items'], array( 'visibility' => 'private' ), array( 'id' => $deep_child ) ) && '' === $database->last_error, 'Deep edit child private setup was not acknowledged.' );
					filecmd_assert( true === free_library_user_can_edit_item( $deep_child, array(), $users['generic'] ), 'Deep edit child lacks canonical owner edit authority.' );
				}
				$expected = $image();
				filecmd_assert( true === free_library_user_can_edit_item( $deep_root, array(), $users['generic'] ), 'Deep edit root lacks current owner edit authority.' );
				$assert_limit( $run( static fn() => $service->get_item_for_edit( $deep_root ), 'deep_edit_limit' ), 'catalogue_hierarchy_limit', 'deep_edit_limit' );
				$observed_child_queries = array();
				$deep_edit_context      = $run( static fn() => $service->get_item_media_context_for_edit( $deep_root ), 'deep_edit_root_media' );
				filecmd_assert( is_array( $deep_edit_context ) && (int) ( $deep_edit_context['id'] ?? 0 ) === $deep_root && array() === $observed_child_queries, 'Deep editable root-media context read child hierarchy or failed.' );
			} finally {
				foreach ( $deep_edit_preimages as $deep_child => $deep_preimage ) {
					$restored = $database->update( $tables['items'], array( 'visibility' => $deep_preimage['visibility'] ), array( 'id' => $deep_child ) );
					filecmd_assert( in_array( $restored, array( 0, 1 ), true ) && '' === $database->last_error && filecmd_row( $tables['items'], $deep_child ) === $deep_preimage, 'Deep edit child did not restore its exact public preimage.' );
				}
				filecmd_assert( 1 === $database->update( $tables['items'], array( 'visibility' => 'public' ), array( 'id' => $deep_root ) ) && '' === $database->last_error && filecmd_row( $tables['items'], $deep_root ) === $deep_public_preimage, 'Deep edit root did not restore its exact public preimage.' );
				$expected = $image();
			}

			$fifth_preimage = filecmd_row( $tables['items'], $chain[4] );
			filecmd_assert(
				1 === $database->update(
					$tables['items'],
					array(
						'visibility' => 'private',
						'author_id'  => $users['owner'],
					),
					array( 'id' => $chain[4] )
				) && '' === $database->last_error,
				'Denied fifth native child setup failed.'
			);
			$expected = $image();
			try {
				$denied_fifth = $run( static fn() => $service->get_item( $deep_root ), 'denied_fifth_complete' );
				filecmd_assert( is_array( $denied_fifth ), 'A cleanly denied fifth child prevented the complete public projection.' );
				$outline = $denied_fifth['structure'] ?? null;
				foreach ( array_slice( $chain, 0, 4 ) as $expected_id ) {
					filecmd_assert( is_array( $outline ) && 1 === count( $outline ), 'Denied fifth public projection lost an authorized level.' );
					$node = (array) $outline[0];
					filecmd_assert( (int) ( $node['id'] ?? 0 ) === $expected_id, 'Denied fifth public projection changed an authorized child identity.' );
					$outline = $node['structure'] ?? null;
				}
				filecmd_assert( array() === $outline, 'Denied fifth child was represented or left an incomplete terminal outline.' );
				filecmd_assert( 1 === $database->update( $tables['items'], array( 'visibility' => 'private' ), array( 'id' => $deep_root ) ) && '' === $database->last_error, 'Denied fifth edit root private setup failed.' );
				$admitted_level_preimages = array();
				try {
					foreach ( array_slice( $chain, 0, 4 ) as $deep_child ) {
						$admitted_level_preimages[ $deep_child ] = filecmd_row( $tables['items'], $deep_child );
						filecmd_assert( 1 === $database->update( $tables['items'], array( 'visibility' => 'private' ), array( 'id' => $deep_child ) ) && '' === $database->last_error, 'Denied fifth admitted-level private setup failed.' );
						filecmd_assert( true === free_library_user_can_edit_item( $deep_child, array(), $users['generic'] ), 'Denied fifth admitted level lacks canonical edit authority.' );
					}
					$expected = $image();
					filecmd_assert( true === free_library_user_can_edit_item( $deep_root, array(), $users['generic'] ), 'Denied fifth edit root lacks current owner edit authority.' );
					$assert_limit( $run( static fn() => $service->get_item_for_edit( $deep_root ), 'denied_fifth_edit_limit' ), 'catalogue_hierarchy_limit', 'denied_fifth_edit_limit' );
				} finally {
					foreach ( $admitted_level_preimages as $deep_child => $deep_preimage ) {
						$restored = $database->update( $tables['items'], array( 'visibility' => $deep_preimage['visibility'] ), array( 'id' => $deep_child ) );
						filecmd_assert( in_array( $restored, array( 0, 1 ), true ) && '' === $database->last_error && filecmd_row( $tables['items'], $deep_child ) === $deep_preimage, 'Denied fifth admitted level did not restore its exact public preimage.' );
					}
					filecmd_assert( 1 === $database->update( $tables['items'], array( 'visibility' => 'public' ), array( 'id' => $deep_root ) ) && '' === $database->last_error && filecmd_row( $tables['items'], $deep_root ) === $deep_public_preimage, 'Denied fifth edit root did not restore its exact public preimage.' );
					$expected = $image();
				}
			} finally {
				filecmd_assert(
					1 === $database->update(
						$tables['items'],
						array(
							'visibility' => $fifth_preimage['visibility'],
							'author_id'  => $fifth_preimage['author_id'],
						),
						array( 'id' => $chain[4] )
					) && '' === $database->last_error && filecmd_row(
						$tables['items'],
						$chain[4]
					) === $fifth_preimage,
					'Fifth child did not restore its exact public preimage.'
				);
				$expected = $image();
			}

			$deep_outline = $outline_read( $chain[3] );
			$assert_outline( $deep_outline, $chain[3] );
			filecmd_assert( array( $chain[4] ) === array_column( $deep_outline['items'], 'id' ) && null === $deep_outline['next_cursor'], 'Direct outline did not reach the authorized child beyond the full-tree depth boundary.' );
			$wide_ids         = array();
			$wide_root        = filecmd_item( 'hierarchy-wide-' . $token, $users['generic'], 'publish', 'public' );
			$owned['items'][] = $wide_root;
			foreach ( range( 1, 1001 ) as $index ) {
				$id               = filecmd_item( 'hierarchy-wide-' . $index . '-' . $token, $users['generic'], 'publish', 'public' );
				$wide_ids[]       = $id;
				$owned['items'][] = $id;
				filecmd_assert(
					1 === $database->update(
						$tables['items'],
						array(
							'parent_id'   => $wide_root,
							'menu_order'  => intdiv( $index, 3 ) - 100,
							'is_unlisted' => 1,
							'status'      => 'publish',
						),
						array( 'id' => $id )
					) && '' === $database->last_error,
					'Wide hierarchy native child setup failed.'
				);
				if ( 1 === $index ) {
					filecmd_assert(
						1 === $database->insert(
							$tables['term_relationships'],
							array(
								'item_id' => $id,
								'term_id' => $term_id,
							)
						) && '' === $database->last_error,
						'Wide unlisted non-catalogue unit relation setup failed.'
					);
				}
			}
			$expected               = $image();
			$observed_child_queries = array();
			$assert_limit( $run( static fn() => $service->get_item( $wide_root ), 'wide_public_limit' ), 'catalogue_hierarchy_limit', 'wide_public_limit' );
			filecmd_assert( 1 === count( $observed_child_queries ) && 1 === preg_match( '/ LIMIT 1001\z/', $observed_child_queries[0] ), 'Wide hierarchy refusal did not use its actual native LIMIT 1001 sentinel query.' );
			$observed_child_queries = array();
			$wide_context           = $run( static fn() => $service->get_item_media_context( $wide_root ), 'wide_root_media' );
			filecmd_assert( is_array( $wide_context ) && (int) ( $wide_context['id'] ?? 0 ) === $wide_root && array() === $observed_child_queries, 'Wide root-media context read child hierarchy or failed.' );
			$assert_omitted         = static function ( $item, int $id ): void {
				filecmd_assert( is_array( $item ) && (int) ( $item['id'] ?? 0 ) === $id && false === ( $item['hierarchy_included'] ?? null ) && ! array_key_exists( 'structure', $item ) && ! array_key_exists( 'auxiliary', $item ), 'Hierarchy-free projection lost its root identity, explicit marker or absent outline fields.' );
			};
			$observed_child_queries = array();
			$assert_limit(
				$run(
					static fn() => $service->get_items(
						array(
							'include'     => array( $wide_root ),
							'count_total' => false,
						)
					),
					'wide_list_default_limit'
				),
				'catalogue_hierarchy_limit',
				'wide_list_default_limit'
			);
			filecmd_assert( 1 === count( $observed_child_queries ) && 1 === preg_match( '/ LIMIT 1001\z/', $observed_child_queries[0] ), 'Default list did not retain its bounded child sentinel refusal.' );
			$observed_child_queries = array();
			$wide_omitted           = $run( static fn() => $service->get_item_root( $wide_root ), 'wide_root_omit' );
			$assert_omitted( $wide_omitted, $wide_root );
			filecmd_assert( array() === $observed_child_queries, 'Wide root omission queried child hierarchy or presence.' );
			$wide_list = $run(
				static fn() => $service->get_items(
					array(
						'include'     => array( $wide_root ),
						'hierarchy'   => 'omit',
						'count_total' => false,
					)
				),
				'wide_list_omit'
			);
			filecmd_assert( is_array( $wide_list ) && 1 === count( $wide_list['data'] ?? array() ) && array() === $observed_child_queries, 'Wide omitted list failed admission or queried child hierarchy/presence.' );
			$assert_omitted( $wide_list['data'][0], $wide_root );
			$walked_ids     = array();
			$cursor         = '';
			$cursor_history = array();
			$first_cursor   = null;
			$maximum_pages  = count( $wide_ids ) + 1;
			for ( $page_index = 0; $page_index < $maximum_pages; ++$page_index ) {
				$offset                 = count( $walked_ids );
				$observed_child_queries = array();
				$page                   = $outline_read( $wide_root, $cursor, 100 );
				$assert_outline( $page, $wide_root );
				filecmd_assert( 1 === count( $observed_child_queries ) && 1 === preg_match( '/ LIMIT 101\z/', $observed_child_queries[0] ), 'Outline walk did not retain its actual native LIMIT 101 direct-child query.' );
				$type_candidates = array();
				foreach ( $outline_queries as $sql ) {
					$match = array();
					if ( 1 === preg_match( '/WHERE r\.item_id IN \(([0-9, ]+)\)/', $sql, $match ) ) {
						$type_candidates[] = array_map( 'intval', explode( ',', $match[1] ) );
					}
				}
				$expected_ids = array_slice( $wide_ids, $offset, 100 );
				filecmd_assert( array( $expected_ids ) === $type_candidates && array_column( $page['items'], 'id' ) === $expected_ids, 'Outline page skipped/repeated an owned tie-ordered ID or included its sentinel in type work.' );
				if ( 0 === $page_index ) {
					filecmd_assert( 'structure' === $page['items'][0]['kind'] && $unit_row['slug'] === $page['items'][0]['type_slug'], 'Unlisted non-catalogue unit child was not represented as outline structure.' );
					$first_cursor = $page['next_cursor'];
				}
				$walked_ids = array_merge( $walked_ids, array_column( $page['items'], 'id' ) );
				filecmd_assert( count( $walked_ids ) === count( array_unique( $walked_ids ) ), 'Outline continuation repeated an owned node identity.' );
				if ( null === $page['next_cursor'] ) {
					break;
				}
				filecmd_assert( $cursor !== $page['next_cursor'] && ! in_array( $page['next_cursor'], $cursor_history, true ), 'Outline continuation did not make opaque cursor progress.' );
				$cursor           = $page['next_cursor'];
				$cursor_history[] = $cursor;
			}
			filecmd_assert( $wide_ids === $walked_ids && null === $page['next_cursor'] && is_string( $first_cursor ), 'Outline walk did not finish with exactly all native owned IDs.' );
			$revoked_child_preimage  = filecmd_row( $tables['items'], $wide_ids[100] );
			$revoked_parent_preimage = filecmd_row( $tables['items'], $wide_root );
			try {
				filecmd_assert(
					1 === $database->update(
						$tables['items'],
						array(
							'visibility' => 'private',
							'author_id'  => $users['owner'],
						),
						array( 'id' => $wide_ids[100] )
					) && '' === $database->last_error,
					'Outline child revocation setup failed.'
				);
				$expected = $image();
				$page     = $outline_read( $wide_root, $first_cursor, 100 );
				$assert_outline( $page, $wide_root );
				filecmd_assert( array_slice( $wide_ids, 101, 99 ) === array_column( $page['items'], 'id' ), 'Fresh outline continuation ignored child revocation or its finite raw-visit boundary.' );
				filecmd_assert(
					1 === $database->update(
						$tables['items'],
						array(
							'visibility' => 'private',
							'author_id'  => $users['owner'],
						),
						array( 'id' => $wide_root )
					) && '' === $database->last_error,
					'Outline parent revocation setup failed.'
				);
				$expected    = $image();
				$denied_page = $outline_read( $wide_root, $first_cursor, 100 );
				filecmd_assert(
					array(
						'error_code' => 'rest_forbidden',
						'status'     => 403,
					) === filecmd_error( $denied_page ) && array( 'status' => 403 ) === $denied_page->get_error_data(),
					'Fresh outline continuation ignored parent revocation.'
				);
			} finally {
				filecmd_assert(
					in_array(
						$database->update(
							$tables['items'],
							array(
								'visibility' => $revoked_child_preimage['visibility'],
								'author_id'  => $revoked_child_preimage['author_id'],
							),
							array( 'id' => $wide_ids[100] )
						),
						array( 0, 1 ),
						true
					) && '' === $database->last_error && filecmd_row(
						$tables['items'],
						$wide_ids[100]
					) === $revoked_child_preimage,
					'Outline child revocation did not restore its full preimage.'
				);
				filecmd_assert(
					in_array(
						$database->update(
							$tables['items'],
							array(
								'visibility' => $revoked_parent_preimage['visibility'],
								'author_id'  => $revoked_parent_preimage['author_id'],
							),
							array( 'id' => $wide_root )
						),
						array( 0, 1 ),
						true
					) && '' === $database->last_error && filecmd_row(
						$tables['items'],
						$wide_root
					) === $revoked_parent_preimage,
					'Outline parent revocation did not restore its full preimage.'
				);
				$expected = $image();
			}

			require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/rest-api/class-free-library-rest-items-controller.php';
			$controller  = new Free_Library_REST_Items_Controller();
			$rest_server = rest_get_server();
			$rest_base   = '/' . Free_Library_REST_API::instance()->get_namespace() . '/items';
			$routes      = $rest_server->get_routes();
			if ( ! isset( $routes[ $rest_base ], $routes[ $rest_base . '/(?P<id>[\d]+)' ], $routes[ $rest_base . '/slug/(?P<slug>[^/]+)' ], $routes[ $rest_base . '/(?P<id>[\d]+)/outline' ] ) ) {
				$controller->register_routes();
				$routes = $rest_server->get_routes();
			}
			filecmd_assert( isset( $routes[ $rest_base ], $routes[ $rest_base . '/(?P<id>[\d]+)' ], $routes[ $rest_base . '/slug/(?P<slug>[^/]+)' ], $routes[ $rest_base . '/(?P<id>[\d]+)/outline' ] ), 'Core REST item routes are unavailable after explicit local registration.' );
			$wide_slug         = filecmd_row( $tables['items'], $wide_root )['slug'];
			$rest_paths        = array(
				'id'   => $rest_base . '/' . $wide_root,
				'slug' => $rest_base . '/slug/' . $wide_slug,
				'list' => $rest_base,
			);
			$rest_item_queries = array();
			$dispatch          = static function ( string $path, array $params, string $label, array $query_params = array() ) use ( $run, $tables, &$rest_item_queries ): WP_REST_Response {
				$request = new WP_REST_Request( 'GET', $path );
				$request->set_query_params( $query_params );
				$request->set_header( 'Content-Type', 'application/json' );
				$request->set_body( wp_json_encode( $params ) );
				$rest_item_queries = array();
				return $run(
					static function () use ( $request, $tables, &$rest_item_queries ) {
						$observe = static function ( string $sql ) use ( $tables, &$rest_item_queries ): string {
							if ( 1 === preg_match( '/\b(?:FROM|JOIN)\s+`?' . preg_quote( $tables['items'], '/' ) . '`?(?:\s|$)/i', $sql ) ) {
								$rest_item_queries[] = $sql;
							}
							return $sql;
						};
						add_filter( 'query', $observe, PHP_INT_MIN );
						try {
							return rest_do_request( $request );
						} finally {
							remove_filter( 'query', $observe, PHP_INT_MIN );
						}
					},
					$label
				);
			};
			foreach ( $rest_paths as $kind => $path ) {
				$observed_child_queries = array();
				$response               = $dispatch(
					$path,
					array(
						'hierarchy'   => 'omit',
						'include'     => array( $wide_root ),
						'count_total' => false,
					),
					'rest_omit_' . $kind
				);
				filecmd_assert( 200 === $response->get_status() && array() === $observed_child_queries && ! empty( $rest_item_queries ), 'Core REST omission failed native root admission or queried hierarchy/presence.' );
				$data = $response->get_data();
				if ( 'list' === $kind ) {
					filecmd_assert( is_array( $data ) && 1 === count( $data ), 'Core REST omitted list changed the exact admitted root set.' );
					$data = $data[0];
				}
				$assert_omitted( $data, $wide_root );
				foreach ( array(
					'array'   => array( 'omit' ),
					'null'    => null,
					'integer' => 7,
					'unknown' => 'invalid-hierarchy-' . $token,
					'edit'    => 'omit',
				) as $case => $selector ) {
					$params = array(
						'hierarchy' => $selector,
						'include'   => array( $wide_root ),
					);
					if ( 'edit' === $case ) {
						$params['context'] = 'edit';
					}
					$observed_child_queries = array();
					$invalid                = $dispatch( $path, $params, 'rest_selector_' . $kind . '_' . $case );
					$data                   = $invalid->get_data();
					$public                 = wp_json_encode( $data );
					filecmd_assert( 400 === $invalid->get_status() && is_array( $data ) && 'rest_invalid_param' === ( $data['code'] ?? null ) && 400 === ( $data['data']['status'] ?? null ) && is_string( $public ) && ! str_contains( $public, $token ) && array() === $rest_item_queries && array() === $observed_child_queries, 'Core REST selector refusal leaked a canary or reached item lookup/enrichment.' );
					if ( 'edit' === $case ) {
						filecmd_assert( 'Edit requests require a complete hierarchy.' === ( $data['message'] ?? null ), 'Core REST edit omission changed its callback-specific refusal.' );
					}
				}
			}

			$outline_path = $rest_base . '/' . $wide_root . '/outline';
			foreach ( array( 'body', 'query' ) as $identity_source ) {
				$params       = array( 'per_page' => 1 );
				$query_params = array();
				if ( 'body' === $identity_source ) {
					$params['id'] = $private_id;
				} else {
					$query_params['id'] = $private_id;
				}
				$observed_child_queries = array();
				$response               = $dispatch( $outline_path, $params, 'rest_outline_' . $identity_source, $query_params );
				$page                   = $response->get_data();
				$assert_outline( $page, $wide_root );
				$headers = array_change_key_case( $response->get_headers(), CASE_LOWER );
				filecmd_assert( 200 === $response->get_status() && array( $wide_ids[0] ) === array_column( $page['items'], 'id' ) && 'private, no-store' === ( $headers['cache-control'] ?? null ) && 1 === count( $observed_child_queries ) && 1 === preg_match( '/ LIMIT 101\z/', $observed_child_queries[0] ), 'Core outline route substituted body/query identity, lost private headers or changed its finite native child read.' );
			}
			foreach ( array( array( 'per_page' => null ), array( 'per_page' => array( 1 ) ), array( 'per_page' => true ), array( 'per_page' => 0 ), array( 'per_page' => 101 ), array( 'cursor' => null ), array( 'cursor' => array( 'bad' ) ), array( 'cursor' => false ), array( 'cursor' => 'invalid-outline-' . $token ), array( 'cursor' => str_repeat( 'x', 1025 ) ), array( 'context' => 'edit' ) ) as $invalid_params ) {
				$observed_child_queries = array();
				$response               = $dispatch( $outline_path, $invalid_params, 'rest_outline_invalid' );
				$data                   = $response->get_data();
				filecmd_assert( 400 === $response->get_status() && is_array( $data ) && in_array( $data['code'] ?? '', array( 'rest_invalid_param', 'catalogue_outline_invalid' ), true ) && 400 === ( $data['data']['status'] ?? null ) && ! str_contains( wp_json_encode( $data ), $token ) && array() === $rest_item_queries && array() === $observed_child_queries, 'Malformed Core outline request leaked a canary or reached native item lookup.' );
			}

			$output_root      = filecmd_item( 'output-limit-' . $token, $users['generic'], 'publish', 'public' );
			$owned['items'][] = $output_root;
			$output_preimage  = filecmd_row( $tables['items'], $output_root );
			filecmd_assert( 1 === $database->update( $tables['items'], array( 'description' => str_repeat( 'A', 4194305 ) ), array( 'id' => $output_root ) ) && '' === $database->last_error, 'Output-limit native description setup failed.' );
			try {
				$expected = $image();
				$assert_limit( $run( static fn() => $service->get_item( $output_root ), 'public_output_limit' ), 'catalogue_output_limit', 'public_output_limit' );
				$assert_limit( $run( static fn() => $service->get_item_root( $output_root ), 'omitted_output_limit' ), 'catalogue_output_limit', 'omitted_output_limit' );
				$small_outline = $outline_read( $output_root );
				$assert_outline( $small_outline, $output_root );
				filecmd_assert( array() === $small_outline['items'] && null === $small_outline['next_cursor'], 'Unused oversized parent description prevented a finite empty outline.' );
				$observed_child_queries = array();
				$output_context         = $run( static fn() => $service->get_item_media_context( $output_root ), 'output_root_media' );
				filecmd_assert( is_array( $output_context ) && (int) ( $output_context['id'] ?? 0 ) === $output_root && ! array_key_exists( 'description', $output_context ) && array() === $observed_child_queries, 'Finite root-media context included the unused oversized description or child hierarchy.' );
			} finally {
				filecmd_assert( 1 === $database->update( $tables['items'], array( 'description' => $output_preimage['description'] ), array( 'id' => $output_root ) ) && '' === $database->last_error && filecmd_row( $tables['items'], $output_root ) === $output_preimage, 'Output-limit root did not restore its exact description preimage.' );
				$expected = $image();
			}
		} finally {
			remove_filter( 'query', $observe_children );
		}
		$measurements = array(
			'item_grant'                => true,
			'groups'                    => true,
			'collection_token'          => true,
			'collection_grant'          => true,
			'clean_child_denial'        => true,
			'synthetic_groups_presence' => $synthetic_groups,
			'root_media_view'           => true,
			'root_media_edit'           => true,
			'root_media_policy_failure' => true,
			'authorized_fifth_limit'    => true,
			'denied_fifth_complete'     => true,
			'edit_fifth_limit'          => true,
			'wide_child_limit'          => true,
			'public_output_limit'       => true,
			'bounded_root_media'        => true,
			'hierarchy_omission'        => true,
			'omitted_required_reads'    => true,
			'omitted_output_limit'      => true,
			'core_rest_omission'        => true,
			'core_rest_selectors'       => true,
			'outline_native_walk'       => true,
			'outline_direct_depth'      => true,
			'outline_current_authority' => true,
			'outline_native_rest'       => true,
		);
	} finally {
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		foreach ( array( 'shared_access', 'collection_relationships', 'collections', 'term_relationships', 'terms', 'items' ) as $logical ) {
			foreach ( $owned[ $logical ] as $id ) {
				$deleted = $database->delete( $tables[ $logical ], array( $keys[ $logical ] => $id ) );
				filecmd_assert( is_int( $deleted ) && 0 <= $deleted && '' === $database->last_error, 'Item-policy owned seed cleanup was not acknowledged.' );
			}
		}
		wp_set_current_user( $actor );
		$database->suppress_errors( $suppression );
		$after = $image();
		filecmd_assert( $before === $after && $GLOBALS['wpdb'] === $database && get_current_user_id() === $actor && $database->suppress_errors === $suppression && false === Free_Library_Transaction_State::is_active( $database ), 'Item-policy fixture failed to restore exact row absence, options and original session state.' );
	}
	return $measurements;
	// phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching
}
