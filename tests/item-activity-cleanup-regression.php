<?php

declare( strict_types=1 );

/**
 * Prove bounded, current-state cleanup through the optional activity host.
 * Each scenario runs in a child because WordPress and BuddyPress functions
 * cannot be removed after definition.
 */

// Every selector resolves only to a fixed public class/method and identity key.
const ITEM_ACTIVITY_CLEANUP_OPERATIONS = array(
	'remove_ineligible_item_activity' => array(
		'class' => 'Free_Library_Item_Activity_Adapter',
		'key'   => 'item_id',
	),
	'remove_deleted_item_activity'    => array(
		'class' => 'Free_Library_Item_Activity_Adapter',
		'key'   => 'item_id',
	),
	'remove_deleted_comment_activity' => array(
		'class' => 'Free_Library_Comment_Events_Adapter',
		'key'   => 'secondary_item_id',
	),
);

function item_activity_cleanup_assert( $condition, string $message ): void {
	if ( $condition ) {
		return;
	}

	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

/**
 * Run one cleanup protocol through a finite public method selector.
 *
 * @param string $scenario Isolated host/database scenario.
 * @param string $method One of the three fixed public cleanup operations.
 * @return array Observed child results.
 */
function item_activity_cleanup_child( string $scenario, string $method = 'remove_ineligible_item_activity' ): array {
	item_activity_cleanup_assert( isset( ITEM_ACTIVITY_CLEANUP_OPERATIONS[ $method ] ), 'Only the three fixed public cleanup operations may be selected.' );
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--child', $scenario, $method ),
		array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$pipes,
		null,
		null,
		array( 'bypass_shell' => true )
	);
	item_activity_cleanup_assert( is_resource( $process ), "{$scenario}: child process should start" );
	fclose( $pipes[0] );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] );
	fclose( $pipes[2] );
	$exit_code = proc_close( $process );
	item_activity_cleanup_assert( 0 === $exit_code, "{$scenario}: child failed: {$stdout}{$stderr}" );
	item_activity_cleanup_assert( '' === $stderr, "{$scenario}: child wrote stderr: {$stderr}" );
	$result = json_decode( $stdout, true );
	item_activity_cleanup_assert( is_array( $result ), "{$scenario}: child output must be JSON" );
	item_activity_cleanup_assert( $scenario === ( $result['scenario'] ?? '' ), "{$scenario}: child scenario must round-trip" );
	item_activity_cleanup_assert( ( $result['method'] ?? null ) === $method, "{$scenario}: child cleanup method must round-trip" );
	return $result;
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
	$scenario = (string) ( $argv[2] ?? '' );
	$method   = (string) ( $argv[3] ?? 'remove_ineligible_item_activity' );
	$operation = ITEM_ACTIVITY_CLEANUP_OPERATIONS[ $method ] ?? null;
	item_activity_cleanup_assert( isset( ITEM_ACTIVITY_CLEANUP_OPERATIONS[ $method ] ), 'Only the three fixed public cleanup operations may be selected.' );
	$identity_key = $operation['key'];
	$scenarios = array(
		'neutral_absent',
		'generic_bp_only',
		'partial_add_marker',
		'partial_get_marker',
		'partial_missing_buddypress',
		'partial_bad_host',
		'partial_empty_table',
		'partial_nonstring_table',
		'class_marker_only',
		'invalid_missing_component',
		'invalid_extra_key',
		'invalid_wrong_component',
		'invalid_zero_id',
		'invalid_string_id',
		'invalid_boolean_id',
		'accessor_throw',
		'accessor_property_throw',
		'accessor_bad_result',
		'database_missing',
		'database_missing_prepare',
		'database_missing_suppression',
		'database_missing_query',
		'database_bad_last_error',
		'prepare_throw',
		'prepare_error',
		'suppression_throw',
		'suppression_malformed',
		'suppression_initial_error',
		'preflight_empty',
		'preflight_false_empty_error',
		'preflight_false_with_error',
		'preflight_throw',
		'preflight_string_count',
		'preflight_boolean_count',
		'preflight_two_count',
		'preflight_zero_with_error',
		'provider_true_no_delete',
		'provider_false_retained',
		'provider_false_removed',
		'provider_true_delete',
		'provider_hook_readd',
		'provider_wp_error',
		'provider_zero',
		'provider_null',
		'provider_array',
		'provider_error',
		'provider_malformed_last_error',
		'provider_throw',
		'postflight_false_empty_error',
		'postflight_false_with_error',
		'postflight_throw',
		'postflight_string_count',
		'prior_suppression_false',
		'suppression_differs_from_show_errors',
		'restoration_error',
	);
	if ( ! in_array( $scenario, $scenarios, true ) ) {
		fwrite( STDERR, "Unknown item activity cleanup scenario.\n" );
		exit( 2 );
	}

	define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
	define( 'FREE_LIBRARY_PREFIX', 'free_library' );
	$GLOBALS['activity_cleanup'] = array(
		'scenario'          => $scenario,
		'rows'                 => array(
			array(
				'id'                => 71,
				'component'         => 'free_library',
				'item_id'           => 42,
				'secondary_item_id' => 42,
				'type'              => 'new_item',
				'hide_sitewide'     => 1,
				'is_spam'           => 1,
			),
			array(
				'id'                => 72,
				'component'         => 'free_library',
				'item_id'           => 42,
				'secondary_item_id' => 42,
				'type'              => 'updated_item',
				'hide_sitewide'     => 0,
				'is_spam'           => 0,
			),
		),
		'queries'           => array(),
		'query_errors_seen' => array(),
		'prepared'          => array(),
		'delete_calls'      => array(),
		'buddypress_calls'  => 0,
		'suppression_calls' => array(),
		'suppression_flag'  => ! in_array( $scenario, array( 'prior_suppression_false', 'suppression_differs_from_show_errors', 'suppression_malformed' ), true ),
		'show_errors'       => true,
		'provider_error_state' => array(),
	);

	class Activity_Cleanup_Test_WPDB {
		public $last_error = 'stale initial DB error';
		public $suppress_errors = true;
		public $show_errors = true;

		public function __construct( $suppress_errors, $show_errors ) {
			$this->suppress_errors = $suppress_errors;
			$this->show_errors     = $show_errors;
		}

		public function prepare( $query, ...$args ) {
			$GLOBALS['activity_cleanup']['prepared'][] = array( $query, $args );
			if ( 'prepare_throw' === $GLOBALS['activity_cleanup']['scenario'] ) {
				throw new RuntimeException( 'private prepare diagnostic' );
			}
			if ( 'prepare_error' === $GLOBALS['activity_cleanup']['scenario'] ) {
				$this->last_error = 'private prepare diagnostic';
			}

			$index = 0;
			return preg_replace_callback(
				'/%(?:%|[ids])/',
				function ( $match ) use ( $args, &$index ) {
					if ( '%%' === $match[0] ) {
						return '%';
					}
					$value = $args[ $index++ ] ?? null;
					if ( '%i' === $match[0] ) {
						return '`' . str_replace( '`', '``', (string) $value ) . '`';
					}
					if ( '%d' === $match[0] ) {
						return (string) (int) $value;
					}
					return "'" . str_replace( "'", "''", (string) $value ) . "'";
				},
				$query
			);
		}

		public function query( $query ) {
			$state    = &$GLOBALS['activity_cleanup'];
			$call_num = count( $state['queries'] ) + 1;
			$state['queries'][] = $query;
			$state['query_errors_seen'][] = $this->last_error;
			$this->last_error = '';
			$stage = 1 === $call_num ? 'preflight' : 'postflight';

			if ( "{$stage}_throw" === $state['scenario'] ) {
				throw new RuntimeException( 'private query diagnostic' );
			}
			if ( "{$stage}_false_with_error" === $state['scenario'] ) {
				$this->last_error = 'private SQL diagnostic';
				return false;
			}
			if ( "{$stage}_false_empty_error" === $state['scenario'] ) {
				return false;
			}
			if ( "{$stage}_string_count" === $state['scenario'] ) {
				return '0';
			}
			if ( 'preflight_boolean_count' === $state['scenario'] && 1 === $call_num ) {
				return true;
			}
			if ( 'preflight_two_count' === $state['scenario'] && 1 === $call_num ) {
				return 2;
			}
			if ( 'preflight_zero_with_error' === $state['scenario'] && 1 === $call_num ) {
				$this->last_error = 'private count diagnostic';
				return 0;
			}
			item_activity_cleanup_assert( 1 === preg_match( '/AND `(item_id|secondary_item_id)` = 42 LIMIT 1 FOR UPDATE$/', $query, $selected_identity ), 'Only a quoted finite native identity predicate may be queried.' );
			$has_matching_row = false;
			foreach ( $state['rows'] as $row ) {
				if ( 'free_library' === $row['component'] && 42 === ( $row[ $selected_identity[1] ] ?? null ) ) {
					$has_matching_row = true;
					break;
				}
			}
			return $has_matching_row ? 1 : 0;
		}

		public function suppress_errors( $suppress = true ) {
			$state = &$GLOBALS['activity_cleanup'];
			$state['suppression_calls'][] = $suppress;
			if ( 'suppression_throw' === $state['scenario'] ) {
				throw new RuntimeException( 'private suppression diagnostic' );
			}
			$previous                = $this->suppress_errors;
			$this->suppress_errors = (bool) $suppress;
			if ( 'suppression_initial_error' === $state['scenario'] && 1 === count( $state['suppression_calls'] ) ) {
				$this->last_error = 'private suppression diagnostic';
			}
			if ( 'restoration_error' === $state['scenario'] && 2 === count( $state['suppression_calls'] ) ) {
				$this->last_error = 'private restoration diagnostic';
			}
			if ( 'suppression_malformed' === $state['scenario'] && 1 === count( $state['suppression_calls'] ) ) {
				return 'malformed prior flag';
			}
			return $previous;
		}
	}

	class Activity_Cleanup_Missing_Prepare_DB {
		public $last_error = '';
		public function query( $query ) { unset( $query ); return 0; }
		public function suppress_errors( $suppress = true ) { unset( $suppress ); return false; }
	}

	class Activity_Cleanup_Missing_Suppression_DB {
		public $last_error = '';
		public function prepare( $query, ...$args ) { unset( $args ); return $query; }
		public function query( $query ) { unset( $query ); return 0; }
	}

	class Activity_Cleanup_Missing_Query_DB {
		public $last_error = '';
		public function prepare( $query, ...$args ) { unset( $args ); return $query; }
		public function suppress_errors( $suppress = true ) { return false; }
	}

	class WP_Error {
		public function __construct( $code = '' ) { unset( $code ); }
	}

	class Activity_Cleanup_Throwing_Host {
		public function __isset( $name ) { unset( $name ); throw new RuntimeException( 'private host property diagnostic' ); }
	}

	$prior_suppression = ! in_array( $scenario, array( 'prior_suppression_false', 'suppression_differs_from_show_errors', 'suppression_malformed' ), true );
	$initial_show_errors = true;
	$GLOBALS['activity_cleanup']['suppression_flag'] = $prior_suppression;
	$GLOBALS['wpdb'] = 'database_missing' === $scenario
		? null
		: ( 'database_missing_prepare' === $scenario
			? new Activity_Cleanup_Missing_Prepare_DB()
			: ( 'database_missing_suppression' === $scenario
				? new Activity_Cleanup_Missing_Suppression_DB()
				: ( 'database_missing_query' === $scenario
					? new Activity_Cleanup_Missing_Query_DB()
					: new Activity_Cleanup_Test_WPDB( $prior_suppression, $initial_show_errors ) ) ) );
	if ( 'database_bad_last_error' === $scenario ) {
		$GLOBALS['wpdb']->last_error = 1;
	}

	if ( ! in_array( $scenario, array( 'neutral_absent', 'partial_missing_buddypress', 'class_marker_only' ), true ) ) {
		eval( 'function buddypress() { $GLOBALS["activity_cleanup"]["buddypress_calls"]++; $scenario = $GLOBALS["activity_cleanup"]["scenario"]; if ( "accessor_throw" === $scenario ) { throw new RuntimeException( "private host diagnostic" ); } if ( "accessor_property_throw" === $scenario ) { return new Activity_Cleanup_Throwing_Host(); } if ( "accessor_bad_result" === $scenario ) { return array(); } if ( "partial_bad_host" === $scenario ) { return (object) array( "activity" => array() ); } if ( "partial_empty_table" === $scenario ) { return (object) array( "activity" => (object) array( "table_name" => "" ) ); } if ( "partial_nonstring_table" === $scenario ) { return (object) array( "activity" => (object) array( "table_name" => 17 ) ); } return (object) array( "activity" => (object) array( "table_name" => "bp_activity" ) ); }' );
	}
	if ( 'partial_missing_buddypress' === $scenario ) {
		eval( 'function bp_activity_add( $payload ) { unset( $payload ); return true; }' );
	} elseif ( 'partial_get_marker' === $scenario ) {
		eval( 'function bp_activity_get( $args ) { unset( $args ); return array(); }' );
	} elseif ( ! in_array( $scenario, array( 'neutral_absent', 'generic_bp_only', 'class_marker_only' ), true ) ) {
		if ( 'partial_add_marker' === $scenario ) {
			eval( 'function bp_activity_add( $payload ) { unset( $payload ); return true; }' );
		} else {
			// phpcs:ignore Squiz.PHP.Eval.Discouraged -- Isolated child declares the fixed optional provider stub; no input is evaluated.
			eval( 'function bp_activity_delete( $criteria ) { $state = &$GLOBALS["activity_cleanup"]; $state["delete_calls"][] = $criteria; $scenario = $state["scenario"]; if ( "provider_throw" === $scenario ) { throw new RuntimeException( "private provider diagnostic" ); } if ( "provider_error" === $scenario ) { $GLOBALS["wpdb"]->last_error = "private provider diagnostic"; return true; } if ( "provider_malformed_last_error" === $scenario ) { $GLOBALS["wpdb"]->last_error = 17; return true; } if ( "provider_false_removed" === $scenario ) { $state["rows"] = array(); return false; } if ( "provider_true_delete" === $scenario || "provider_hook_readd" === $scenario ) { $state["rows"] = array(); if ( "provider_hook_readd" === $scenario ) { $state["rows"][] = array( "id" => 73, "component" => "free_library", "item_id" => 42, "secondary_item_id" => 42, "type" => "new_item", "hide_sitewide" => 1, "is_spam" => 0 ); } } if ( "provider_false_retained" === $scenario || "provider_false_removed" === $scenario ) { return false; } if ( "provider_wp_error" === $scenario ) { return new WP_Error( "provider_error" ); } if ( "provider_zero" === $scenario ) { return 0; } if ( "provider_null" === $scenario ) { return null; } if ( "provider_array" === $scenario ) { return array(); } if ( "postflight_false_empty_error" === $scenario || "postflight_false_with_error" === $scenario || "postflight_throw" === $scenario || "postflight_string_count" === $scenario ) { return true; } if ( "provider_true_no_delete" === $scenario ) { return true; } return true; }' );
		}
	}
	if ( 'class_marker_only' === $scenario ) {
		eval( 'class BP_Activity_Activity {}' );
	}
	if ( 'provider_true_delete' === $scenario || 'provider_false_removed' === $scenario || 'provider_hook_readd' === $scenario ) {
		$GLOBALS['activity_cleanup']['rows'] = array(
			array(
				'id'                => 71,
				'component'         => 'free_library',
				'item_id'           => 42,
				'secondary_item_id' => 42,
				'type'              => 'new_item',
				'hide_sitewide'     => 1,
				'is_spam'           => 1,
			),
			array(
				'id'                => 72,
				'component'         => 'free_library',
				'item_id'           => 42,
				'secondary_item_id' => 42,
				'type'              => 'updated_item',
				'hide_sitewide'     => 0,
				'is_spam'           => 0,
			),
		);
	}
	if ( 'preflight_empty' === $scenario ) {
		$GLOBALS['activity_cleanup']['rows'] = array();
	}
	if ( 'restoration_error' === $scenario ) {
		$GLOBALS['activity_cleanup']['rows']                 = array_slice( $GLOBALS['activity_cleanup']['rows'], 0, 1 );
		$GLOBALS['activity_cleanup']['rows'][0]['component'] = 'other_component';
	}
	$rows_before_cleanup = $GLOBALS['activity_cleanup']['rows'];

	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-item-activity-adapter.php';
	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-comment-events-adapter.php';
	$criteria = array(
		'component'   => FREE_LIBRARY_PREFIX,
		$identity_key => 42,
	);
	switch ( $scenario ) {
		case 'invalid_missing_component':
			$criteria = array( $identity_key => 42 );
			break;
		case 'invalid_extra_key':
			$criteria['type'] = 'new_item';
			break;
		case 'invalid_wrong_component':
			$criteria['component'] = 'other';
			break;
		case 'invalid_zero_id':
			$criteria[ $identity_key ] = 0;
			break;
		case 'invalid_string_id':
			$criteria[ $identity_key ] = '42';
			break;
		case 'invalid_boolean_id':
			$criteria[ $identity_key ] = true;
			break;
	}
	$result = false;
	try {
		switch ( $method ) {
			case 'remove_ineligible_item_activity':
				$result = Free_Library_Item_Activity_Adapter::remove_ineligible_item_activity( $criteria );
				break;
			case 'remove_deleted_item_activity':
				$result = Free_Library_Item_Activity_Adapter::remove_deleted_item_activity( $criteria );
				break;
			case 'remove_deleted_comment_activity':
				$result = Free_Library_Comment_Events_Adapter::remove_deleted_comment_activity( $criteria );
				break;
		}
	} catch ( Throwable $exception ) {
		$GLOBALS['activity_cleanup']['thrown'] = get_class( $exception );
	}
	if ( $GLOBALS['wpdb'] instanceof Activity_Cleanup_Test_WPDB ) {
		$GLOBALS['activity_cleanup']['suppression_flag_after'] = $GLOBALS['wpdb']->suppress_errors;
	}
	echo json_encode(
		array(
			'scenario'               => $scenario,
			'method'                 => $method,
			'operation_class'        => $operation['class'],
			'result'                 => $result,
			'rows_before_cleanup'    => $rows_before_cleanup,
			'rows'                   => $GLOBALS['activity_cleanup']['rows'],
			'queries'                => $GLOBALS['activity_cleanup']['queries'],
			'query_error_state'      => $GLOBALS['activity_cleanup']['query_errors_seen'],
			'prepared'               => $GLOBALS['activity_cleanup']['prepared'],
			'delete_calls'           => $GLOBALS['activity_cleanup']['delete_calls'],
			'buddypress_calls'       => $GLOBALS['activity_cleanup']['buddypress_calls'],
			'suppression_calls'      => $GLOBALS['activity_cleanup']['suppression_calls'],
			'suppression_flag_after' => $GLOBALS['activity_cleanup']['suppression_flag_after'] ?? null,
			'show_errors_after'      => $GLOBALS['wpdb'] instanceof Activity_Cleanup_Test_WPDB ? $GLOBALS['wpdb']->show_errors : null,
			'thrown'                 => $GLOBALS['activity_cleanup']['thrown'] ?? null,
		)
	) . "\n";
	exit( 0 );
}

$expected = array(
	'neutral_absent' => array( true, 0, 0, 0 ),
	'generic_bp_only' => array( true, 0, 0, 0 ),
	'partial_add_marker' => array( false, 0, 0, 0 ),
	'partial_get_marker' => array( false, 0, 0, 0 ),
	'partial_missing_buddypress' => array( false, 0, 0, 0 ),
	'partial_bad_host' => array( false, 0, 0, 0 ),
	'partial_empty_table' => array( false, 0, 0, 0 ),
	'partial_nonstring_table' => array( false, 0, 0, 0 ),
	'class_marker_only' => array( false, 0, 0, 0 ),
	'invalid_missing_component' => array( false, 0, 0, 0 ),
	'invalid_extra_key' => array( false, 0, 0, 0 ),
	'invalid_wrong_component' => array( false, 0, 0, 0 ),
	'invalid_zero_id' => array( false, 0, 0, 0 ),
	'invalid_string_id' => array( false, 0, 0, 0 ),
	'invalid_boolean_id' => array( false, 0, 0, 0 ),
	'accessor_throw' => array( false, 0, 0, 0 ),
	'accessor_property_throw' => array( false, 0, 0, 0 ),
	'accessor_bad_result' => array( false, 0, 0, 0 ),
	'database_missing' => array( false, 0, 0, 0 ),
	'database_missing_prepare' => array( false, 0, 0, 0 ),
	'database_missing_suppression' => array( false, 0, 0, 0 ),
	'database_missing_query' => array( false, 0, 0, 0 ),
	'database_bad_last_error' => array( false, 0, 0, 0 ),
	'prepare_throw' => array( false, 0, 0, 2 ),
	'prepare_error' => array( false, 0, 0, 2 ),
	'suppression_throw' => array( false, 0, 0, 2 ),
	'suppression_malformed' => array( false, 0, 0, 2 ),
	'preflight_empty' => array( true, 1, 0, 2 ),
	'preflight_false_empty_error' => array( false, 1, 0, 2 ),
	'preflight_false_with_error' => array( false, 1, 0, 2 ),
	'preflight_throw' => array( false, 1, 0, 2 ),
	'preflight_string_count' => array( false, 1, 0, 2 ),
	'preflight_boolean_count' => array( false, 1, 0, 2 ),
	'preflight_two_count' => array( false, 1, 0, 2 ),
	'preflight_zero_with_error' => array( false, 1, 0, 2 ),
	'provider_true_no_delete' => array( false, 2, 1, 2 ),
	'provider_false_retained' => array( false, 2, 1, 2 ),
	'provider_false_removed' => array( true, 2, 1, 2 ),
	'provider_true_delete' => array( true, 2, 1, 2 ),
	'provider_hook_readd' => array( false, 2, 1, 2 ),
	'provider_wp_error' => array( false, 1, 1, 2 ),
	'provider_zero' => array( false, 1, 1, 2 ),
	'provider_null' => array( false, 1, 1, 2 ),
	'provider_array' => array( false, 1, 1, 2 ),
	'provider_error' => array( false, 1, 1, 2 ),
	'provider_malformed_last_error'        => array( false, 1, 1, 2 ),
	'provider_throw' => array( false, 1, 1, 2 ),
	'postflight_false_empty_error' => array( false, 2, 1, 2 ),
	'postflight_false_with_error' => array( false, 2, 1, 2 ),
	'postflight_throw' => array( false, 2, 1, 2 ),
	'postflight_string_count' => array( false, 2, 1, 2 ),
	'prior_suppression_false' => array( false, 2, 1, 2 ),
	'suppression_differs_from_show_errors' => array( false, 2, 1, 2 ),
	'suppression_initial_error'            => array( false, 0, 0, 2 ),
	'restoration_error'                    => array( false, 1, 0, 2 ),
);

if ( '--red-probe' === ( $argv[1] ?? '' ) ) {
	$case = item_activity_cleanup_child( 'provider_true_no_delete' );
	item_activity_cleanup_assert(
		false === $case['result'] && 2 === count( $case['rows'] ),
		'preimage red probe: a truthy provider result with the matching activity rows retained must fail closed; observed=' . json_encode( $case )
	);
	exit( 0 );
}

foreach ( ITEM_ACTIVITY_CLEANUP_OPERATIONS as $method => $operation ) {
	foreach ( $expected as $scenario => $expectation ) {
		$case = item_activity_cleanup_child( $scenario, $method );
		$identity_key = $operation['key'];
		item_activity_cleanup_assert( $operation['class'] === $case['operation_class'], 'The finite cleanup class mapping must round-trip.' );
		list( $expected_result, $expected_queries, $expected_deletes, $expected_suppressions ) = $expectation;
		item_activity_cleanup_assert( $expected_result === $case['result'], "{$scenario}: completion result mismatch" );
		item_activity_cleanup_assert( count( $case['queries'] ) === $expected_queries, "{$scenario}: checked query count mismatch" );
		item_activity_cleanup_assert( count( $case['delete_calls'] ) === $expected_deletes, "{$scenario}: provider call count mismatch" );
		item_activity_cleanup_assert( count( $case['suppression_calls'] ) === $expected_suppressions, "{$scenario}: error-suppression call count mismatch" );
		item_activity_cleanup_assert( null === $case['thrown'], "{$scenario}: method must contain thrown accessor/database/provider failures" );
		if ( 2 === count( $case['queries'] ) ) {
			foreach ( $case['queries'] as $query ) {
				item_activity_cleanup_assert(
					"SELECT id FROM `bp_activity` WHERE component = 'free_library' AND `{$identity_key}` = 42 LIMIT 1 FOR UPDATE" === $query,
					"{$scenario}: query must use the exact activity host table and only the finite component/identity scope"
				);
			}
		}
		if ( 1 === count( $case['delete_calls'] ) ) {
			item_activity_cleanup_assert(
				array(
					array(
						'component'   => 'free_library',
						$identity_key => 42,
					),
				) === $case['delete_calls'],
				"{$scenario}: provider must receive the exact original criteria"
			);
		}
		if ( 2 === count( $case['queries'] ) ) {
			item_activity_cleanup_assert( array( '', '' ) === $case['query_error_state'], "{$scenario}: last_error must be cleared before each query" );
		}
		if ( in_array( $scenario, array( 'prior_suppression_false', 'suppression_differs_from_show_errors', 'suppression_malformed' ), true ) ) {
			item_activity_cleanup_assert( false === $case['suppression_flag_after'], "{$scenario}: prior false suppression state must be restored" );
			item_activity_cleanup_assert( true === $case['show_errors_after'], "{$scenario}: separate show_errors flag must remain unchanged" );
		}
		if ( in_array( $scenario, array( 'suppression_initial_error', 'provider_malformed_last_error', 'restoration_error' ), true ) ) {
			item_activity_cleanup_assert( $case['rows_before_cleanup'] === $case['rows'], "{$scenario}: every original activity row must remain unchanged" );
			item_activity_cleanup_assert( true === $case['suppression_flag_after'], "{$scenario}: prior true suppression state must be restored" );
			item_activity_cleanup_assert( true === $case['show_errors_after'], "{$scenario}: separate show_errors flag must remain unchanged" );
		}
	}
}
echo 'Item activity cleanup regression tests passed (' . ( count( ITEM_ACTIVITY_CLEANUP_OPERATIONS ) * count( $expected ) ) . " isolated child scenarios across all three cleanup operations).\n";
