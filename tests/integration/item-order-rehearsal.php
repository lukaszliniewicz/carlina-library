<?php
/**
 * Finite native REST item-order persistence and ownership experiment.
 *
 * @package FreeLibrary\Tests\Integration
 */

declare( strict_types=1 );

/**
 * Read the exact full items census and selected public-cache option.
 *
 * @param wpdb   $database Captured native driver.
 * @param string $table Registry-owned items table.
 * @return array Full native rows and optional cache cell.
 */
function filecmd_item_order_image( wpdb $database, string $table ): array {
	$rows = $database->get_results( $database->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );
	filecmd_assert( is_array( $rows ) && '' === $database->last_error, 'Item-order native row image failed.' );
	$cache = $database->get_row( $database->prepare( 'SELECT * FROM %i WHERE option_name = %s', $database->options, 'free_library_public_cache_version' ), ARRAY_A );
	filecmd_assert( ( null === $cache || is_array( $cache ) ) && '' === $database->last_error, 'Item-order native cache image failed.' );
	return array(
		'rows'  => $rows,
		'cache' => $cache,
	);
}

/**
 * Execute the registered route through native JSON and real REST permissions.
 *
 * @param array $body Exact request body.
 * @param int   $actor Current WordPress principal.
 * @return WP_REST_Response Actual dispatched response.
 */
function filecmd_item_order_request( array $body, int $actor ): WP_REST_Response {
	wp_set_current_user( $actor );
	$request = new WP_REST_Request( 'POST', '/' . Free_Library_REST_API::instance()->get_namespace() . '/items/reorder' );
	$json    = wp_json_encode( $body );
	filecmd_assert( is_string( $json ), 'Item-order request JSON could not be encoded.' );
	$request->set_header( 'content-type', 'application/json' );
	$request->set_body( $json );
	$response = rest_do_request( $request );
	filecmd_assert( $response instanceof WP_REST_Response && get_current_user_id() === $actor, 'Item-order REST dispatch changed its principal or response envelope.' );
	return $response;
}

/**
 * Prove a finite error without exposing SQL, native diagnostics or paths.
 *
 * @param WP_REST_Response $response Actual REST response.
 * @param int              $status Expected HTTP status.
 * @param string           $code Expected finite code.
 * @param string           $table Private native table name.
 * @return void
 */
function filecmd_item_order_error( WP_REST_Response $response, int $status, string $code, string $table ): void {
	$error = $response->as_error();
	filecmd_assert(
		array(
			'error_code' => $code,
			'status'     => $status,
		) === filecmd_error( $error ) && $status === $response->get_status(),
		'Item-order error did not retain its finite status/code: expected ' . $status . '/' . $code . ', observed ' . $response->get_status() . '/' . ( is_wp_error( $error ) ? $error->get_error_code() : 'success' )
	);
	$json = wp_json_encode( $response->get_data() );
	filecmd_assert( is_string( $json ), 'Item-order public error could not be inspected.' );
	foreach ( array( $table, (string) DB_NAME, ABSPATH, 'fl_item_order_missing_probe', 'SELECT ', 'UPDATE ', 'last_error' ) as $private ) {
		filecmd_assert( '' === $private || ! str_contains( strtolower( $json ), strtolower( $private ) ), 'Item-order public error exposed private diagnostics.' );
	}
	if ( 500 === $status ) {
		filecmd_assert( array( 'status' => 500 ) === $error->get_error_data(), 'Item-order uncertainty exposed extra private error data.' );
	}
}

/**
 * Compare complete native rows with only explicitly selected cells changed.
 *
 * @param array $before Full preimage rows.
 * @param array $after Full stored rows.
 * @param array $changes Exact item identity to changed native cells.
 * @return void
 */
function filecmd_item_order_rows( array $before, array $after, array $changes = array() ): void {
	$expected = $before;
	foreach ( $expected as &$row ) {
		foreach ( $changes[ (int) $row['id'] ] ?? array() as $field => $value ) {
			$row[ $field ] = $value;
		}
	}
	unset( $row );
	filecmd_assert( $expected === $after, 'Item-order command changed a row or cell outside its exact expected image.' );
}

/**
 * Exercise the parent-defined finite protocol on one fresh disposable engine.
 *
 * @param array<string,int> $users Existing synthetic administrator and subscriber principals.
 * @return array Compact measured outcomes; native SQL/driver metadata remains private.
 */
function filecmd_item_order_cases( array $users ): array {
	$database = $GLOBALS['wpdb'] ?? null;
	filecmd_assert( $database instanceof wpdb && 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ), 'Item-order fixture requires the owned disposable database.' );
	filecmd_assert( false === Free_Library_Transaction_State::is_active( $database ) && '1' === (string) $database->get_var( 'SELECT @@SESSION.autocommit' ), 'Item-order fixture requires initial idle autocommit.' );
	if ( ! defined( 'SAVEQUERIES' ) ) {
		define( 'SAVEQUERIES', true );
	}
	filecmd_assert( true === SAVEQUERIES, 'Item-order native observation requires the post-native WordPress query hook.' );
	$old_queries         = $database->queries;
	$old_user            = wp_get_current_user();
	$old_suppression     = $database->suppress_errors;
	$old_show_errors     = $database->show_errors;
	$original_connection = (string) $database->get_var( 'SELECT CONNECTION_ID()' );
	$table               = filecmd_table( 'items' );
	$original            = filecmd_item_order_image( $database, $table );
	$old_cache_found     = false;
	$old_cache_object    = wp_cache_get( 'last_changed', free_library_public_cache_group(), false, $old_cache_found );
	$actor               = null;
	$owned               = array();
	$fixture_transaction = false;
	$autocommit_changed  = false;
	$in_call             = false;
	$injecting           = false;
	$point               = '';
	$hits                = 0;
	$events              = array();
	$native              = array();
	$cache_hits          = 0;
	$query_filter        = null;
	$native_filter       = null;
	$cache_filter        = null;
	$measurements        = array();
	try {
		$database->suppress_errors( true );
		$handle_property = new ReflectionProperty( wpdb::class, 'dbh' );
		$native_handle   = $handle_property->getValue( $database );
		filecmd_assert( $native_handle instanceof mysqli, 'Item-order native observer requires the captured mysqli handle.' );
		rest_get_server();
		$actor = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$actor->set_prefix( $database->prefix );
		$actor->suppress_errors( true );
		filecmd_assert( DB_NAME === $actor->get_var( 'SELECT DATABASE()' ) && $original_connection !== (string) $actor->get_var( 'SELECT CONNECTION_ID()' ) && '1' === (string) $actor->get_var( 'SELECT @@SESSION.autocommit' ), 'Item-order actor does not have an independent native session.' );
		$token = bin2hex( random_bytes( 6 ) );
		foreach ( array( 'parent', 'other-parent', 'first', 'second', 'sentinel' ) as $label ) {
			$owned[ $label ] = filecmd_item( 'item-order-' . $label . '-' . $token, $users['owner'] );
		}
		$parent   = $owned['parent'];
		$other    = $owned['other-parent'];
		$first    = $owned['first'];
		$second   = $owned['second'];
		$sentinel = $owned['sentinel'];
		foreach ( array( $first, $second, $sentinel ) as $id ) {
			filecmd_assert( 1 === $database->update( $table, array( 'parent_id' => $parent ), array( 'id' => $id ) ), 'Item-order child seed did not attach to its private parent.' );
		}
		$baseline_cache = 'item-order-cache-' . $token;
		filecmd_assert( true === update_option( 'free_library_public_cache_version', $baseline_cache, false ) && true === wp_cache_set( 'last_changed', $baseline_cache, free_library_public_cache_group() ), 'Item-order cache baseline could not be established.' );
		$lock_sql      = $database->prepare( 'SELECT * FROM %i WHERE id = %d FOR UPDATE', $table, $first );
		$post_sql      = $database->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $first );
		$failure_sql   = $database->prepare( 'SELECT fl_item_order_missing_probe FROM %i WHERE id = %d', $table, $first );
		$partial_sql   = $database->prepare( 'SELECT id, parent_id, menu_order FROM %i WHERE id = %d', $table, $first );
		$zero_sql      = $database->prepare( 'UPDATE %i SET menu_order = menu_order WHERE id = %d', $table, $first );
		$update_match  = '/\AUPDATE\s+`' . preg_quote( $table, '/' ) . '`\s+SET\s+`menu_order`\s*=\s*-?\d+\s+WHERE\s+`id`\s*=\s*' . $first . '\s+AND\s/i';
		$native_filter = static function ( array $data, string $query ) use ( &$in_call, &$injecting, &$native, $native_handle ): array {
			if ( $in_call && ! $injecting ) {
				$native[] = array(
					'query'    => $query,
					// phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_errno -- Read-only native evidence in the approved disposable post-query observer.
					'errno'    => mysqli_errno( $native_handle ),
					// phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_affected_rows -- Observe actual native affected rows without overriding wpdb.
					'affected' => mysqli_affected_rows( $native_handle ),
					// phpcs:ignore WordPress.DB.RestrictedFunctions.mysql_mysqli_field_count -- Observe actual result shape without consuming or replacing it.
					'fields'   => mysqli_field_count( $native_handle ),
				);
			}
			return $data;
		};
		add_filter( 'log_query_custom_data', $native_filter, PHP_INT_MAX, 2 );
		// Prove that the configured WordPress hook observes a real native result.
		$in_call = true;
		$probe   = $database->query( 'SELECT 1 AS item_order_native_probe' );
		$in_call = false;
		filecmd_assert( 1 === $probe && 1 === count( $native ) && 0 === $native[0]['errno'] && 1 === $native[0]['affected'] && 1 === $native[0]['fields'], 'Item-order post-native hook did not observe the known successful native probe.' );
		$query_filter = static function ( string $query ) use ( &$in_call, &$injecting, &$point, &$hits, &$events, &$native, &$fixture_transaction, $database, $actor, $table, $first, $other, $lock_sql, $post_sql, $update_match, $failure_sql, $partial_sql, $zero_sql ): string {
			if ( ! $in_call || $injecting ) {
				return $query;
			}
			$events[]   = $query;
			$lock_hit   = in_array( $point, array( 'race_parent', 'race_order' ), true ) && $lock_sql === $query;
			$write_hit  = in_array( $point, array( 'zero_mismatch', 'successor', 'replacement' ), true ) && 1 === preg_match( $update_match, $query );
			$post_hit   = in_array( $point, array( 'partial_post', 'failed_post' ), true ) && $post_sql === $query
				&& count( array_filter( $native, static fn( array $entry ): bool => 0 === $entry['errno'] && 1 === preg_match( $update_match, $entry['query'] ) ) ) > 0;
			$commit_hit = 'failed_commit' === $point && 'COMMIT AND NO CHAIN NO RELEASE' === $query;
			if ( 0 === $hits && ( $lock_hit || $write_hit || $post_hit || $commit_hit ) ) {
				++$hits;
				$injecting = true;
				try {
					if ( $lock_hit ) {
						filecmd_assert( 0 === $actor->query( 'START TRANSACTION' ), 'Independent actor transaction did not start.' );
						$change = 'race_parent' === $point ? array( 'parent_id' => $other ) : array( 'menu_order' => 47 );
						filecmd_assert( 1 === $actor->update( $table, $change, array( 'id' => $first ) ) && 0 === $actor->query( 'COMMIT AND NO CHAIN NO RELEASE' ) && false === Free_Library_Transaction_State::is_active( $actor ), 'Independent actor change did not commit before the first target lock.' );
					} elseif ( 'zero_mismatch' === $point ) {
						return $zero_sql;
					} elseif ( $post_hit ) {
						return 'partial_post' === $point ? $partial_sql : $failure_sql;
					} elseif ( $commit_hit ) {
						return $failure_sql;
					} elseif ( 'successor' === $point ) {
						filecmd_assert( 0 === $database->query( 'COMMIT AND NO CHAIN NO RELEASE' ) && 0 === $database->query( 'START TRANSACTION' ), 'Successor fixture transaction could not replace the original empty generation.' );
						$fixture_transaction = true;
					} elseif ( 'replacement' === $point ) {
						// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Explicit disposable changed-global-driver experiment.
						$GLOBALS['wpdb'] = $actor;
					}
				} finally {
					$injecting = false;
				}
			}
			return $query;
		};
		add_filter( 'query', $query_filter, PHP_INT_MAX );
		$cache_filter = static function ( $value, $old ) use ( &$in_call, &$point, &$cache_hits ) {
			if ( $in_call ) {
				++$cache_hits;
				if ( 'failed_cache' === $point ) {
					return $old;
				}
			}
			return $value;
		};
		add_filter( 'pre_update_option_free_library_public_cache_version', $cache_filter, PHP_INT_MAX, 2 );
		$invoke          = static function ( array $body, int $user, string $selected ) use ( &$point, &$hits, &$events, &$native, &$cache_hits, &$in_call, $database, $original_connection ): array {
			$point      = $selected;
			$hits       = 0;
			$events     = array();
			$native     = array();
			$cache_hits = 0;
			$in_call    = true;
			try {
				$response = filecmd_item_order_request( $body, $user );
			} finally {
				$in_call = false;
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the captured original after the selected replacement experiment.
				$GLOBALS['wpdb'] = $database;
			}
			filecmd_assert( true === $database->suppress_errors && $original_connection === (string) $database->get_var( 'SELECT CONNECTION_ID()' ), 'Item-order command changed its native suppression or physical session.' );
			return array(
				'response'   => $response,
				'events'     => $events,
				'native'     => $native,
				'hits'       => $hits,
				'cache_hits' => $cache_hits,
			);
		};
		$controls        = static fn( array $call ): array => array_values( array_filter( $call['events'], static fn( string $sql ): bool => in_array( $sql, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) );
		$native_controls = static function ( array $call, array $expected ): void {
			$completed         = array_values( array_filter( $call['native'], static fn( array $entry ): bool => in_array( $entry['query'], array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) );
			$completed_queries = array_column( $completed, 'query' );
			filecmd_assert( $expected === $completed_queries, 'Item-order actual native completion sequence differed from the requested controls.' );
			foreach ( $completed as $entry ) {
				filecmd_assert( 0 === $entry['errno'] && 0 === $entry['affected'], 'Item-order native transaction control was not acknowledged cleanly.' );
			}
		};
		$writes          = static fn( array $call ): array => array_values( array_filter( $call['events'], static fn( string $sql ): bool => 1 === preg_match( '/\A\s*(?:UPDATE|INSERT|DELETE|REPLACE|ALTER|CREATE|DROP)\b/i', $sql ) ) );
		$target_updates  = static fn( array $call ): array => array_values( array_filter( $call['native'], static fn( array $entry ): bool => 1 === preg_match( '/\AUPDATE\s+`?' . preg_quote( $table, '/' ) . '`?\s+SET\s/i', $entry['query'] ) ) );
		$body            = array(
			'parent_id' => $parent,
			'items'     => array(
				array(
					'id'                  => $second,
					'menu_order'          => 0,
					'expected_menu_order' => 3,
				),
				array(
					'id'                  => $first,
					'menu_order'          => -7,
					'expected_menu_order' => 3,
				),
			),
		);
		$ack             = array(
			array(
				'id'         => $second,
				'parent_id'  => $parent,
				'menu_order' => 0,
			),
			array(
				'id'         => $first,
				'parent_id'  => $parent,
				'menu_order' => -7,
			),
		);
		foreach ( array( 'changed', 'exact_noop', 'generic' ) as $normal ) {
			$before = filecmd_item_order_image( $database, $table );
			if ( 'exact_noop' === $normal ) {
				$body['items'][0]['expected_menu_order'] = 0;
				$body['items'][1]['expected_menu_order'] = -7;
			}
			$payload = $body;
			if ( 'generic' === $normal ) {
				$payload              = array(
					'items' => array(
						array(
							'id'         => $second,
							'menu_order' => 2,
						),
						array(
							'id'         => $first,
							'menu_order' => -8,
						),
					),
				);
				$ack[0]['menu_order'] = 2;
				$ack[1]['menu_order'] = -8;
			}
			$call  = $invoke( $payload, $users['admin'], $normal );
			$after = filecmd_item_order_image( $database, $table );
			filecmd_assert(
				200 === $call['response']->get_status() && array(
					'message' => 'Order saved.',
					'items'   => $ack,
				) === $call['response']->get_data(),
				'Native item-order success lacked exact ordered integer acknowledgements.'
			);
			filecmd_item_order_rows(
				$before['rows'],
				$after['rows'],
				array(
					$second => array( 'menu_order' => (string) $ack[0]['menu_order'] ),
					$first  => array( 'menu_order' => (string) $ack[1]['menu_order'] ),
				)
			);
			$updates = $target_updates( $call );
			filecmd_assert( 2 === count( $updates ) && 0 === $updates[0]['errno'] && 0 === $updates[1]['errno'] && ( 'exact_noop' === $normal ? array( 0, 0 ) : array( 1, 1 ) ) === array_column( $updates, 'affected' ), 'Native item-order affected-row measurements did not match changed/no-op semantics.' );
			filecmd_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $controls( $call ) && false === Free_Library_Transaction_State::is_active( $database ) && 1 === $call['cache_hits'] && $before['cache']['option_value'] !== $after['cache']['option_value'], 'Native item-order commit/idle/cache completion was not acknowledged.' );
			$native_controls( $call, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) );
			$expected_cache                 = $before['cache'];
			$expected_cache['option_value'] = $after['cache']['option_value'];
			filecmd_assert( $expected_cache === $after['cache'], 'Successful item order changed unrelated cache option cells.' );
			$measurements[ $normal ] = array(
				'status'                    => 200,
				'native_affected_rows'      => array_column( $updates, 'affected' ),
				'stored_acknowledgements'   => true,
				'complete_row_preservation' => true,
			);
		}
		// Current root items use canonical zero in the NOT NULL parent column.
		filecmd_assert( 1 === $database->update( $table, array( 'parent_id' => 0 ), array( 'id' => $sentinel ) ), 'Item-order root-parent seed failed.' );
		$before = filecmd_item_order_image( $database, $table );
		$call   = $invoke(
			array(
				'parent_id' => 0,
				'items'     => array(
					array(
						'id'                  => $sentinel,
						'menu_order'          => 0,
						'expected_menu_order' => 3,
					),
				),
			),
			$users['admin'],
			'root_parent'
		);
		$after  = filecmd_item_order_image( $database, $table );
		filecmd_assert(
			200 === $call['response']->get_status() && array(
				array(
					'id'         => $sentinel,
					'parent_id'  => 0,
					'menu_order' => 0,
				),
			) === $call['response']->get_data()['items'] && '0' === (string) filecmd_row(
				$table,
				$sentinel
			)['parent_id'],
			'Native zero root parent was rewritten or incorrectly acknowledged.'
		);
		filecmd_item_order_rows( $before['rows'], $after['rows'], array( $sentinel => array( 'menu_order' => '0' ) ) );
		$native_controls( $call, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) );
		filecmd_assert( false === Free_Library_Transaction_State::is_active( $database ) && 1 === $call['cache_hits'] && $before['cache']['option_value'] !== $after['cache']['option_value'], 'Root-parent order did not complete on idle SQL and cache.' );
		$measurements['root_parent'] = array(
			'status'                => 200,
			'native_zero_preserved' => true,
		);
		// Each refusal captures full native row/cache images before the request.
		foreach ( array( 'subscriber', 'malformed', 'duplicate', 'lms_owned', 'lms_ambiguous' ) as $refusal ) {
			if ( in_array( $refusal, array( 'lms_owned', 'lms_ambiguous' ), true ) ) {
				$marker = array(
					'lms_course_id'   => 901,
					'lms_entity_type' => 'course',
				);
				if ( 'lms_owned' === $refusal ) {
					$marker['lms_sync_mode'] = 'owned';
				}
				filecmd_assert(
					1 === $database->update(
						$table,
						array(
							'lms_mode'   => 1,
							'extra_data' => wp_json_encode( $marker ),
						),
						array( 'id' => $first )
					),
					'Item-order real LMS marker seed failed.'
				);
			}
			$before  = filecmd_item_order_image( $database, $table );
			$payload = array(
				'items' => array(
					array(
						'id'         => $first,
						'menu_order' => 17,
					),
				),
			);
			if ( 'malformed' === $refusal ) {
				$payload['items'][0]['menu_order'] = '01';
			} elseif ( 'duplicate' === $refusal ) {
				$payload['items'][] = $payload['items'][0];
			}
			$call            = $invoke( $payload, 'subscriber' === $refusal ? $users['owner'] : $users['admin'], $refusal );
			$expected_status = 'subscriber' === $refusal ? 403 : ( in_array( $refusal, array( 'malformed', 'duplicate' ), true ) ? 400 : 409 );
			$code            = match ( $refusal ) {
				'subscriber' => 'rest_forbidden', 'malformed', 'duplicate' => 'bad_request', 'lms_owned' => 'library_item_managed_by_lms', default => 'library_item_lms_marker_reconciliation_required' };
			filecmd_item_order_error( $call['response'], $expected_status, $code, $table );
			$after = filecmd_item_order_image( $database, $table );
			filecmd_assert( $before === $after && array() === $writes( $call ) && array() === $controls( $call ) && 0 === $call['cache_hits'], 'Early native item-order refusal changed data, cache or transaction completion.' );
			$measurements[ $refusal ] = array(
				'status'                            => $expected_status,
				'no_data_or_transaction_completion' => true,
			);
			if ( in_array( $refusal, array( 'lms_owned', 'lms_ambiguous' ), true ) ) {
				filecmd_assert(
					1 === $database->update(
						$table,
						array(
							'lms_mode'   => 0,
							'extra_data' => '{}',
						),
						array( 'id' => $first )
					),
					'Item-order real LMS marker cleanup failed.'
				);
			}
		}
		foreach ( array( 'race_parent', 'race_order', 'zero_mismatch', 'partial_post', 'failed_post', 'failed_commit', 'borrowed', 'autocommit_off', 'successor', 'replacement', 'failed_cache' ) as $fault ) {
			filecmd_assert( false === Free_Library_Transaction_State::is_active( $database ), 'Item-order next native case inherited an active transaction.' );
			$current = filecmd_row( $table, $first );
			if ( (int) $current['parent_id'] !== $parent || -8 !== (int) $current['menu_order'] ) {
				filecmd_assert(
					false !== $database->update(
						$table,
						array(
							'parent_id'  => $parent,
							'menu_order' => -8,
						),
						array( 'id' => $first )
					),
					'Item-order race baseline could not be restored.'
				);
			}
			$before       = filecmd_item_order_image( $database, $table );
			$payload      = array(
				'parent_id' => $parent,
				'items'     => array(
					array(
						'id'                  => $first,
						'menu_order'          => -11,
						'expected_menu_order' => -8,
					),
					array(
						'id'                  => $second,
						'menu_order'          => 19,
						'expected_menu_order' => 2,
					),
				),
			);
			$caller_image = $before;
			if ( 'borrowed' === $fault ) {
				filecmd_assert( 0 === $database->query( 'START TRANSACTION' ), 'Item-order caller fixture transaction failed.' );
				$fixture_transaction = true;
				filecmd_assert( 0 === $database->query( 'SAVEPOINT filecmd_item_order_caller' ), 'Item-order caller fixture savepoint failed.' );
				filecmd_assert( 1 === $database->update( $table, array( 'description' => 'Uncommitted item-order sentinel' ), array( 'id' => $sentinel ) ), 'Item-order caller sentinel write failed.' );
				$caller_image = filecmd_item_order_image( $database, $table );
			} elseif ( 'autocommit_off' === $fault ) {
				filecmd_assert( 0 === $database->query( 'SET SESSION autocommit = 0' ), 'Item-order autocommit-off fixture setup failed.' );
				$autocommit_changed  = true;
				$fixture_transaction = true;
			}
			$actor_queries = $actor->num_queries;
			$call          = $invoke( $payload, $users['admin'], $fault );
			$status        = str_starts_with( $fault, 'race_' ) ? 409 : 500;
			filecmd_item_order_error( $call['response'], $status, 409 === $status ? 'item_order_conflict' : 'item_reorder_failed', $table );
			$after            = filecmd_item_order_image( $database, $table );
			$expected_changes = array();
			if ( 'race_parent' === $fault ) {
				$expected_changes = array( $first => array( 'parent_id' => (string) $other ) );
			} elseif ( 'race_order' === $fault ) {
				$expected_changes = array( $first => array( 'menu_order' => '47' ) );
			} elseif ( 'failed_cache' === $fault ) {
				$expected_changes = array(
					$first  => array( 'menu_order' => '-11' ),
					$second => array( 'menu_order' => '19' ),
				);
			} elseif ( 'successor' === $fault ) {
				$expected_changes = array( $first => array( 'menu_order' => '-11' ) );
			}
			filecmd_item_order_rows( $caller_image['rows'], $after['rows'], $expected_changes );
			filecmd_assert( $before['cache'] === $after['cache'], 'Refused native item-order case changed the selected cache option.' );
			$expected_controls = in_array( $fault, array( 'borrowed', 'autocommit_off' ), true ) ? array() : ( 'failed_cache' === $fault ? array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) : ( 'successor' === $fault ? array( 'START TRANSACTION' ) : array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) ) );
			if ( 'failed_commit' === $fault ) {
				$expected_controls = array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			filecmd_assert( $expected_controls === $controls( $call ) && ( 'failed_cache' === $fault ? 1 : 0 ) === $call['cache_hits'], 'Native item-order fault reached unexpected transaction or cache effects.' );
			$native_controls( $call, 'failed_commit' === $fault ? array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) : $expected_controls );
			if ( in_array( $fault, array( 'race_parent', 'race_order', 'zero_mismatch', 'partial_post', 'failed_post', 'failed_commit', 'successor', 'replacement' ), true ) ) {
				filecmd_assert( 1 === $call['hits'], 'The selected native item-order fault was not reached exactly once.' );
			}
			if ( str_starts_with( $fault, 'race_' ) || in_array( $fault, array( 'borrowed', 'autocommit_off' ), true ) ) {
				filecmd_assert( array() === $target_updates( $call ), 'Pre-write native refusal reached an owned item UPDATE.' );
			}
			if ( 'zero_mismatch' === $fault ) {
				$zero = array_values( array_filter( $call['native'], static fn( array $entry ): bool => $zero_sql === $entry['query'] ) );
				filecmd_assert( 1 === count( $zero ) && 0 === $zero[0]['errno'] && 0 === $zero[0]['affected'], 'Injected same-target native no-op did not return actual zero.' );
			} elseif ( 'partial_post' === $fault ) {
				$partial = array_values( array_filter( $call['native'], static fn( array $entry ): bool => $partial_sql === $entry['query'] ) );
				filecmd_assert( 1 === count( $partial ) && 0 === $partial[0]['errno'] && 3 === $partial[0]['fields'] && 1 === $partial[0]['affected'], 'Native partial postimage did not omit the two authority columns.' );
			} elseif ( in_array( $fault, array( 'failed_post', 'failed_commit' ), true ) ) {
				$failed = array_values( array_filter( $call['native'], static fn( array $entry ): bool => $failure_sql === $entry['query'] ) );
				filecmd_assert( 1 === count( $failed ) && 1054 === $failed[0]['errno'] && -1 === $failed[0]['affected'], 'Injected native missing-column query did not actually fail.' );
			} elseif ( 'replacement' === $fault ) {
				filecmd_assert( $actor_queries === $actor->num_queries && false === Free_Library_Transaction_State::is_active( $actor ), 'Changed global native driver received command SQL or transaction effects.' );
			}
			$active = Free_Library_Transaction_State::is_active( $database );
			if ( 'borrowed' === $fault ) {
				$actor_image = filecmd_item_order_image( $actor, $table );
				filecmd_assert( true === $active && 0 === $database->query( 'ROLLBACK TO SAVEPOINT filecmd_item_order_caller' ) && $before === $actor_image, 'Borrowed transaction/savepoint or independently invisible sentinel was lost.' );
			} elseif ( 'autocommit_off' === $fault ) {
				filecmd_assert( '0' === (string) $database->get_var( 'SELECT @@SESSION.autocommit' ), 'Item-order command changed caller autocommit.' );
			} elseif ( 'successor' === $fault ) {
				$actor_image = filecmd_item_order_image( $actor, $table );
				filecmd_assert( true === $active && $before === $actor_image, 'Successor transaction was ended or its uncommitted change escaped.' );
			} else {
				filecmd_assert( false === $active, 'Native item-order completion left its original transaction active.' );
				if ( 'failed_cache' === $fault || str_starts_with( $fault, 'race_' ) ) {
					$actor_image = filecmd_item_order_image( $actor, $table );
					filecmd_assert( $after === $actor_image, 'Native independent observer did not retain the exact committed change.' );
				}
			}
			$measurements[ $fault ] = array(
				'status'                => $status,
				'reached'               => $call['hits'],
				'cache_attempts'        => $call['cache_hits'],
				'original_active_after' => $active,
				'exact_row_image'       => true,
				'native_error_count'    => count( array_filter( $call['native'], static fn( array $entry ): bool => 0 !== $entry['errno'] && ! str_starts_with( $entry['query'], 'RELEASE SAVEPOINT' ) ) ),
			);
			if ( $fixture_transaction ) {
				filecmd_assert( 0 === $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Fixture-owned item-order transaction did not roll back.' );
				$fixture_transaction = false;
			}
			if ( $autocommit_changed ) {
				filecmd_assert( 0 === $database->query( 'SET SESSION autocommit = 1' ), 'Fixture-owned item-order autocommit was not restored.' );
				$autocommit_changed = false;
			}
		}
	} finally {
		$in_call = false;
		foreach ( array(
			'query'                 => $query_filter,
			'log_query_custom_data' => $native_filter,
			'pre_update_option_free_library_public_cache_version' => $cache_filter,
		) as $hook => $callback ) {
			if ( is_callable( $callback ) ) {
				remove_filter( $hook, $callback, PHP_INT_MAX );
			}
		}
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore only this disposable fixture's captured principal database owner.
		$GLOBALS['wpdb'] = $database;
		$cleanup_ok      = true;
		$cleanup         = static function ( callable $operation ) use ( &$cleanup_ok ): void {
			try {
				$operation();
			} catch ( Throwable $error ) {
				$cleanup_ok = false;
			}
		};
		$cleanup(
			static function () use ( $actor ): void {
				if ( $actor instanceof wpdb ) {
					try {
						// The actor starts only fixture-owned transactions in the guarded race injection.
						if ( true === Free_Library_Transaction_State::is_active( $actor ) ) {
							filecmd_assert( 0 === $actor->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Independent item-order actor rollback failed.' );
						}
					} finally {
						filecmd_assert( true === $actor->close(), 'Independent item-order actor did not close.' );
					}
				}
			}
		);
		$cleanup(
			static function () use ( $database, $fixture_transaction, $autocommit_changed ): void {
				try {
					if ( $fixture_transaction ) {
						filecmd_assert( 0 === $database->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Item-order fixture transaction cleanup failed.' );
					}
				} finally {
					if ( $autocommit_changed ) {
						filecmd_assert( 0 === $database->query( 'SET SESSION autocommit = 1' ), 'Item-order fixture autocommit cleanup failed.' );
					}
				}
			}
		);
		$cleanup(
			static function () use ( $database, $owned, $table, $original ): void {
				filecmd_assert( false === Free_Library_Transaction_State::is_active( $database ), 'Item-order cleanup cannot adopt an unowned transaction.' );
				foreach ( $owned as $id ) {
					filecmd_assert( 1 === $database->delete( $table, array( 'id' => $id ), array( '%d' ) ), 'Item-order owned row cleanup failed.' );
				}
				if ( null === $original['cache'] ) {
					filecmd_assert( false !== $database->delete( $database->options, array( 'option_name' => 'free_library_public_cache_version' ), array( '%s' ) ), 'Item-order cache absence restoration failed.' );
				} else {
					filecmd_assert( false !== $database->update( $database->options, $original['cache'], array( 'option_name' => 'free_library_public_cache_version' ) ), 'Item-order cache preimage restoration failed.' );
				}
				$restored = filecmd_item_order_image( $database, $table );
				filecmd_assert( $original === $restored, 'Item-order fixture did not restore the complete rows and cache preimage.' );
			}
		);
		wp_cache_delete( 'alloptions', 'options' );
		wp_cache_delete( 'notoptions', 'options' );
		wp_cache_delete( 'free_library_public_cache_version', 'options' );
		if ( $old_cache_found ) {
			wp_cache_set( 'last_changed', $old_cache_object, free_library_public_cache_group() );
		} else {
			wp_cache_delete( 'last_changed', free_library_public_cache_group() );
		}
		$database->queries = $old_queries;
		$database->suppress_errors( $old_suppression );
		wp_set_current_user( (int) $old_user->ID );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact captured principal object after fixture cleanup.
		$GLOBALS['current_user'] = $old_user;
		filecmd_assert( $cleanup_ok && $database->suppress_errors === $old_suppression && $database->show_errors === $old_show_errors && $GLOBALS['wpdb'] === $database, 'Item-order fixture did not restore driver settings and owner.' );
	}
	return $measurements;
}
