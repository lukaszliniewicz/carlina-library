<?php

declare(strict_types=1);

/**
 * Contract tests for the passive optional comment-event adapter.
 *
 * Each scenario runs in a child process so the optional BuddyPress functions
 * can be genuinely absent or present without leaking PHP's function table
 * between cases.
 */

function comment_events_adapter_assert( $condition, string $message ): void {
    if ( $condition ) {
        return;
    }

    fwrite( STDERR, "FAIL: {$message}\n" );
    exit( 1 );
}

function comment_events_adapter_run_child( string $scenario ): array {
    $process = proc_open(
        array( PHP_BINARY, __FILE__, '--child', $scenario ),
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
    comment_events_adapter_assert( is_resource( $process ), "{$scenario}: child process should start" );
    fclose( $pipes[0] );
    $stdout = stream_get_contents( $pipes[1] );
    $stderr = stream_get_contents( $pipes[2] );
    fclose( $pipes[1] );
    fclose( $pipes[2] );
    $exit_code = proc_close( $process );
    comment_events_adapter_assert( 0 === $exit_code, "{$scenario}: child failed: {$stdout}{$stderr}" );
    comment_events_adapter_assert( '' === $stderr, "{$scenario}: child wrote stderr: {$stderr}" );
    $result = json_decode( $stdout, true );
    comment_events_adapter_assert( is_array( $result ), "{$scenario}: child output must be JSON" );
    comment_events_adapter_assert( $scenario === ( $result['scenario'] ?? '' ), "{$scenario}: child scenario must round-trip" );
    return $result;
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
    $scenario = (string) ( $argv[2] ?? '' );
    $known_scenarios = array(
        'activity_absent',
        'notification_absent',
        'notification_email',
        'notification_email_opted_out',
        'notification_email_approved',
        'notification_email_changed_since',
        'activity_payload',
        'notification_payload',
        'activity_false',
        'notification_false',
        'activity_exception',
        'notification_exception',
        'activity_only_no_cross_calls',
        'notification_only_no_cross_calls',
        'deletion_absent',
		'deletion_valid_absent',
		'deletion_partial_host',
        'deletion_only_no_cross_calls',
        'actor_absent',
        'actor_payload',
        'actor_false',
        'actor_empty',
        'actor_malformed',
        'actor_exception',
        'actor_only_no_cross_calls',
    );
    if ( ! in_array( $scenario, $known_scenarios, true ) ) {
        fwrite( STDERR, "Unknown comment events adapter scenario.\n" );
        exit( 2 );
    }

    define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
	define( 'FREE_LIBRARY_PREFIX', 'free_library' );
    if ( ! function_exists( '__' ) ) {
        function __( $text, $domain = null ) {
            unset( $domain );
            return $text;
        }
    }
    $GLOBALS['comment_events_adapter'] = array(
        'scenario'            => $scenario,
        'activity_calls'      => array(),
        'notification_calls'  => array(),
        'deletion_calls'      => array(),
        'principal_reads'     => 0,
        'db_reads'            => 0,
        'option_reads'        => 0,
        'hook_calls'          => 0,
        'cache_reads'         => 0,
        'actor_calls'         => array(),
        'mail'                => array(),
    );

    function get_current_user_id() {
        $GLOBALS['comment_events_adapter']['principal_reads']++;
        return 77;
    }

    function get_option( $name, $default = false ) {
        unset( $name, $default );
        $GLOBALS['comment_events_adapter']['option_reads']++;
        return false;
    }

    function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
        unset( $hook, $callback, $priority, $accepted_args );
        $GLOBALS['comment_events_adapter']['hook_calls']++;
    }

    function wp_cache_get( $key, $group = '' ) {
        unset( $key, $group );
        $GLOBALS['comment_events_adapter']['cache_reads']++;
        return false;
    }

    $define_activity = in_array( $scenario, array( 'activity_payload', 'activity_false', 'activity_exception', 'activity_only_no_cross_calls' ), true );
    $define_notification = in_array( $scenario, array( 'notification_payload', 'notification_false', 'notification_exception', 'notification_only_no_cross_calls' ), true );
	$define_deletion     = in_array( $scenario, array( 'deletion_partial_host', 'deletion_only_no_cross_calls' ), true );

    if ( 0 === strpos( $scenario, 'actor_' ) && 'actor_absent' !== $scenario ) {
        $actor_body = ' $GLOBALS["comment_events_adapter"]["actor_calls"][] = $user_id; ';
        if ( 'actor_false' === $scenario ) {
            $actor_body .= ' return false; ';
        } elseif ( 'actor_empty' === $scenario ) {
            $actor_body .= ' return ""; ';
        } elseif ( 'actor_malformed' === $scenario ) {
            $actor_body .= ' return array( "unexpected" => true ); ';
        } elseif ( 'actor_exception' === $scenario ) {
            $actor_body .= ' throw new RuntimeException( "actor host failure" ); ';
        } else {
            $actor_body .= ' return "actor-result-" . (string) $user_id; ';
        }
        eval( 'function bp_core_get_userlink( $user_id ) {' . $actor_body . '}' );
    }

    if ( 'actor_only_no_cross_calls' === $scenario ) {
        eval( 'function bp_activity_add( $args ) { $GLOBALS["comment_events_adapter"]["activity_calls"][] = $args; return "activity-result"; }' );
        eval( 'function bp_notifications_add_notification( $args ) { $GLOBALS["comment_events_adapter"]["notification_calls"][] = $args; return "notification-result"; }' );
        eval( 'function bp_activity_delete( $args ) { $GLOBALS["comment_events_adapter"]["deletion_calls"][] = $args; return "deletion-result"; }' );
    }

    if ( $define_activity ) {
        $activity_body = ' $GLOBALS["comment_events_adapter"]["activity_calls"][] = $args; ';
        if ( 'activity_false' === $scenario ) {
            $activity_body .= ' return false; ';
        } elseif ( 'activity_exception' === $scenario ) {
            $activity_body .= ' throw new RuntimeException( "activity host failure" ); ';
        } else {
            $activity_body .= ' return "activity-result"; ';
        }
        eval( 'function bp_activity_add( $args ) {' . $activity_body . '}' );
    }

    if ( $define_notification ) {
        $notification_body = ' $GLOBALS["comment_events_adapter"]["notification_calls"][] = $args; ';
        if ( 'notification_false' === $scenario ) {
            $notification_body .= ' return false; ';
        } elseif ( 'notification_exception' === $scenario ) {
            $notification_body .= ' throw new RuntimeException( "notification host failure" ); ';
        } else {
            $notification_body .= ' return "notification-result"; ';
        }
        eval( 'function bp_notifications_add_notification( $args ) {' . $notification_body . '}' );
    }

	if ( $define_deletion ) {
		// phpcs:ignore Squiz.PHP.Eval.Discouraged -- Isolated child declares a fixed partial-host marker; no input is evaluated.
		eval( 'function bp_activity_delete( $args ) { $GLOBALS["comment_events_adapter"]["deletion_calls"][] = $args; return true; }' );
	}

    if ( 0 === strpos( $scenario, 'notification_email' ) ) {
        function wp_mail( $to, $subject, $message ) {
            $GLOBALS['comment_events_adapter']['mail'][] = array( 'to' => $to, 'subject' => $subject, 'message' => $message );
            return true;
        }
        function get_userdata( $id ) {
            return (object) array( 'ID' => $id, 'user_email' => 'owner@example.test' );
        }
        function get_user_meta( $id, $key, $single ) {
            unset( $id, $key, $single );
            return 'notification_email_opted_out' === $GLOBALS['comment_events_adapter']['scenario'] ? 'no' : '';
        }
    }
    if ( in_array( $scenario, array( 'notification_email_approved', 'notification_email_changed_since' ), true ) ) {
        function wp_strip_all_tags( $text ) {
            return strip_tags( $text );
        }
        class Free_Library_Database {
            public static function instance() {
                return new self();
            }
            public function get_table_name( $name ) {
                return $name;
            }
        }
        $GLOBALS['wpdb'] = new class() {
            public $last_error = '';
            public function prepare( $query ) {
                return $query;
            }
            public function get_row( $query ) {
                return false !== strpos( $query, 'FROM items' )
                    ? (object) array( 'title' => 'A book' )
                    : (object) array(
                        'type'    => 'comment',
                        'status'  => 'notification_email_approved' === $GLOBALS['comment_events_adapter']['scenario'] ? 'approved' : 'pending_again',
                        'content' => 'What was written',
                    );
            }
        };
    }

    require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-comment-events-adapter.php';

    $activity_payload = array(
        'user_id' => 7,
        'component' => 'free_library',
        'nested' => array( 'opaque' => true ),
    );
    $notification_payload = array(
        'user_id' => 17,
        'item_id' => 11,
        'component_action' => 'new_library_comment',
    );
    if ( 0 === strpos( $scenario, 'notification_email' ) ) {
        $notification_payload['secondary_item_id'] = 33;
    }
    $deletion_criteria = array(
        'component' => 'free_library',
        'secondary_item_id' => 91,
        'opaque' => array( 'preserve' => true ),
    );
	// The existing opaque criteria remain invalid; admitted deletion cases use exact identity.
	if ( 0 === strpos( $scenario, 'deletion_' ) && 'deletion_absent' !== $scenario ) {
		unset( $deletion_criteria['opaque'] );
	}
    $actor_user_id = 123;
    $result = array( 'scenario' => $scenario );

    try {
        if ( 0 === strpos( $scenario, 'activity_' ) ) {
            $result['activity_result'] = Free_Library_Comment_Events_Adapter::publish_comment_activity( $activity_payload );
        }
        if ( 0 === strpos( $scenario, 'notification_' ) ) {
            $result['notification_result'] = Free_Library_Comment_Events_Adapter::notify_comment_item_owner( $notification_payload );
        }
		if ( 0 === strpos( $scenario, 'deletion_' ) ) {
            $result['deletion_result'] = Free_Library_Comment_Events_Adapter::remove_deleted_comment_activity( $deletion_criteria );
        }
        if ( 'activity_only_no_cross_calls' === $scenario ) {
            $result['notification_result'] = Free_Library_Comment_Events_Adapter::notify_comment_item_owner( $notification_payload );
        }
        if ( 'notification_only_no_cross_calls' === $scenario ) {
            $result['activity_result'] = Free_Library_Comment_Events_Adapter::publish_comment_activity( $activity_payload );
        }
        if ( 'deletion_only_no_cross_calls' === $scenario ) {
            $result['activity_result'] = Free_Library_Comment_Events_Adapter::publish_comment_activity( $activity_payload );
            $result['notification_result'] = Free_Library_Comment_Events_Adapter::notify_comment_item_owner( $notification_payload );
        }
        if ( 0 === strpos( $scenario, 'actor_' ) ) {
            $result['actor_result'] = Free_Library_Comment_Events_Adapter::get_comment_activity_actor_link( $actor_user_id );
        }
        if ( 'actor_only_no_cross_calls' === $scenario ) {
            $result['activity_result'] = Free_Library_Comment_Events_Adapter::publish_comment_activity( $activity_payload );
            $result['notification_result'] = Free_Library_Comment_Events_Adapter::notify_comment_item_owner( $notification_payload );
            $result['deletion_result'] = Free_Library_Comment_Events_Adapter::remove_deleted_comment_activity( $deletion_criteria );
        }
    } catch ( Throwable $exception ) {
        $result['exception'] = array( get_class( $exception ), $exception->getMessage() );
    }

    $result['activity_calls'] = $GLOBALS['comment_events_adapter']['activity_calls'];
    $result['notification_calls'] = $GLOBALS['comment_events_adapter']['notification_calls'];
    $result['deletion_calls'] = $GLOBALS['comment_events_adapter']['deletion_calls'];
    $result['actor_calls'] = $GLOBALS['comment_events_adapter']['actor_calls'];
    $result['mail_count'] = count( $GLOBALS['comment_events_adapter']['mail'] );
    $result['mail_quotes'] = false !== strpos( $GLOBALS['comment_events_adapter']['mail'][0]['message'] ?? '', 'What was written' );
    $result['side_effects'] = array(
        'principal_reads' => $GLOBALS['comment_events_adapter']['principal_reads'],
        'db_reads'       => $GLOBALS['comment_events_adapter']['db_reads'],
        'option_reads'   => $GLOBALS['comment_events_adapter']['option_reads'],
        'hook_calls'     => $GLOBALS['comment_events_adapter']['hook_calls'],
        'cache_reads'    => $GLOBALS['comment_events_adapter']['cache_reads'],
    );
    echo json_encode( $result ) . "\n";
    exit( 0 );
}

$contracts = array(
    'activity_absent' => array( 'activity_result' => false, 'activity_calls' => array(), 'notification_calls' => array() ),
    'notification_absent' => array( 'notification_result' => false, 'activity_calls' => array(), 'notification_calls' => array() ),
    'notification_email' => array( 'notification_result' => true, 'mail_count' => 1, 'activity_calls' => array(), 'notification_calls' => array() ),
    'notification_email_opted_out' => array( 'notification_result' => false, 'mail_count' => 0, 'activity_calls' => array(), 'notification_calls' => array() ),
    'notification_email_approved' => array( 'notification_result' => true, 'mail_count' => 1, 'mail_quotes' => true ),
    // The writer changed it before the notice went out: it waits again, and its words are not sent.
    'notification_email_changed_since' => array( 'notification_result' => true, 'mail_count' => 1, 'mail_quotes' => false ),
    'activity_payload' => array( 'activity_result' => 'activity-result', 'activity_calls' => array( array( 'user_id' => 7, 'component' => 'free_library', 'nested' => array( 'opaque' => true ) ) ), 'notification_calls' => array() ),
    'notification_payload' => array( 'notification_result' => 'notification-result', 'activity_calls' => array(), 'notification_calls' => array( array( 'user_id' => 17, 'item_id' => 11, 'component_action' => 'new_library_comment' ) ) ),
    'activity_false' => array( 'activity_result' => false, 'activity_calls' => array( array( 'user_id' => 7, 'component' => 'free_library', 'nested' => array( 'opaque' => true ) ) ), 'notification_calls' => array() ),
    'notification_false' => array( 'notification_result' => false, 'activity_calls' => array(), 'notification_calls' => array( array( 'user_id' => 17, 'item_id' => 11, 'component_action' => 'new_library_comment' ) ) ),
    'activity_exception' => array( 'exception' => array( 'RuntimeException', 'activity host failure' ), 'activity_calls' => array( array( 'user_id' => 7, 'component' => 'free_library', 'nested' => array( 'opaque' => true ) ) ), 'notification_calls' => array() ),
    'notification_exception' => array( 'exception' => array( 'RuntimeException', 'notification host failure' ), 'activity_calls' => array(), 'notification_calls' => array( array( 'user_id' => 17, 'item_id' => 11, 'component_action' => 'new_library_comment' ) ) ),
    'activity_only_no_cross_calls' => array( 'activity_result' => 'activity-result', 'notification_result' => false, 'activity_calls' => array( array( 'user_id' => 7, 'component' => 'free_library', 'nested' => array( 'opaque' => true ) ) ), 'notification_calls' => array() ),
    'notification_only_no_cross_calls' => array( 'notification_result' => 'notification-result', 'activity_result' => false, 'activity_calls' => array(), 'notification_calls' => array( array( 'user_id' => 17, 'item_id' => 11, 'component_action' => 'new_library_comment' ) ) ),
    'deletion_absent' => array( 'deletion_result' => false, 'deletion_calls' => array(), 'activity_calls' => array(), 'notification_calls' => array() ),
	'deletion_valid_absent'            => array(
		'deletion_result'    => true,
		'deletion_calls'     => array(),
		'activity_calls'     => array(),
		'notification_calls' => array(),
	),
	'deletion_partial_host'            => array(
		'deletion_result'    => false,
		'deletion_calls'     => array(),
		'activity_calls'     => array(),
		'notification_calls' => array(),
	),
	'deletion_only_no_cross_calls'     => array(
		'deletion_result'     => false,
		'activity_result'     => false,
		'notification_result' => false,
		'activity_calls'      => array(),
		'notification_calls'  => array(),
		'deletion_calls'      => array(),
	),
    'actor_absent' => array( 'actor_result' => false, 'actor_calls' => array(), 'activity_calls' => array(), 'notification_calls' => array(), 'deletion_calls' => array() ),
    'actor_payload' => array( 'actor_result' => 'actor-result-123', 'actor_calls' => array( 123 ), 'activity_calls' => array(), 'notification_calls' => array(), 'deletion_calls' => array() ),
    'actor_false' => array( 'actor_result' => false, 'actor_calls' => array( 123 ), 'activity_calls' => array(), 'notification_calls' => array(), 'deletion_calls' => array() ),
    'actor_empty' => array( 'actor_result' => '', 'actor_calls' => array( 123 ), 'activity_calls' => array(), 'notification_calls' => array(), 'deletion_calls' => array() ),
    'actor_malformed' => array( 'actor_result' => array( 'unexpected' => true ), 'actor_calls' => array( 123 ), 'activity_calls' => array(), 'notification_calls' => array(), 'deletion_calls' => array() ),
    'actor_exception' => array( 'exception' => array( 'RuntimeException', 'actor host failure' ), 'actor_calls' => array( 123 ), 'activity_calls' => array(), 'notification_calls' => array(), 'deletion_calls' => array() ),
	'actor_only_no_cross_calls'        => array(
		'actor_result'        => 'actor-result-123',
		'actor_calls'         => array( 123 ),
		'activity_result'     => 'activity-result',
		'notification_result' => 'notification-result',
		'deletion_result'     => false,
		'activity_calls'      => array(
			array(
				'user_id'   => 7,
				'component' => 'free_library',
				'nested'    => array( 'opaque' => true ),
			),
		),
		'notification_calls'  => array(
			array(
				'user_id'          => 17,
				'item_id'          => 11,
				'component_action' => 'new_library_comment',
			),
		),
		'deletion_calls'      => array(),
	),
);

foreach ( $contracts as $scenario => $contract ) {
    $actual = comment_events_adapter_run_child( $scenario );
    foreach ( $contract as $key => $expected ) {
        comment_events_adapter_assert( $expected === ( $actual[ $key ] ?? null ), "{$scenario}: {$key} contract changed" );
    }
    comment_events_adapter_assert(
        array( 'principal_reads' => 0, 'db_reads' => 0, 'option_reads' => 0, 'hook_calls' => 0, 'cache_reads' => 0 ) === ( $actual['side_effects'] ?? null ),
        "{$scenario}: adapter must remain passive outside the exact host invocation"
    );
}

echo 'Comment events adapter contract tests passed (' . count( $contracts ) . " scenarios).\n";
