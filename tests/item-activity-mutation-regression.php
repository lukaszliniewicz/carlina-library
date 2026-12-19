<?php

declare( strict_types=1 );

/**
 * Regression boundary for item-save activity publication and removal.
 *
 * The host is optional, so adapter scenarios run in child processes where
 * BuddyPress functions can be genuinely absent. The writer payload checks use
 * the real private activity builder on Free_Library_Item_Write_Service; the
 * source assertions freeze the surrounding save semantics that would require
 * the full WordPress persistence stack to exercise end-to-end.
 */

function item_activity_assert( $condition, string $message ): void {
    if ( $condition ) {
        return;
    }

    fwrite( STDERR, "FAIL: {$message}\n" );
    exit( 1 );
}

/**
 * Match source contracts independently of PHP token whitespace.
 *
 * @param string $source Source fragment.
 * @param string $fragment Required token fragment.
 * @return int|false Token position or absence.
 */
function item_activity_source_position( string $source, string $fragment ) {
	$normalized = array();
	foreach ( array( $source, $fragment ) as $part ) {
		$tokens = token_get_all( '<?php ' . $part );
		$value  = '';
		foreach ( $tokens as $token ) {
			if ( is_array( $token ) ) {
				if ( T_WHITESPACE !== $token[0] && T_OPEN_TAG !== $token[0] ) {
					$value .= $token[1];
				}
			} else {
				$value .= $token;
			}
		}
		$normalized[] = $value;
	}
	return strpos( $normalized[0], $normalized[1] );
}

function item_activity_run_child( string $scenario ): array {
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
    item_activity_assert( is_resource( $process ), "{$scenario}: child process should start" );
    fclose( $pipes[0] );
    $stdout = stream_get_contents( $pipes[1] );
    $stderr = stream_get_contents( $pipes[2] );
    fclose( $pipes[1] );
    fclose( $pipes[2] );
    $exit_code = proc_close( $process );
    item_activity_assert( 0 === $exit_code, "{$scenario}: child failed: {$stdout}{$stderr}" );
    item_activity_assert( '' === $stderr, "{$scenario}: child wrote stderr: {$stderr}" );
    $result = json_decode( $stdout, true );
    item_activity_assert( is_array( $result ), "{$scenario}: child output must be JSON" );
    item_activity_assert( $scenario === ( $result['scenario'] ?? '' ), "{$scenario}: child scenario must round-trip" );
    return $result;
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
    $scenario = (string) ( $argv[2] ?? '' );
    $adapter_scenarios = array(
        'adapter_absent',
        'adapter_activity_payload',
        'adapter_activity_false',
        'adapter_activity_zero',
        'adapter_activity_null',
        'adapter_activity_wp_error',
        'adapter_activity_exception',
        'adapter_activity_cross_host',
        'adapter_deleted_absent',
        'adapter_deleted_payload',
        'adapter_deleted_false',
        'adapter_deleted_zero',
        'adapter_deleted_null',
        'adapter_deleted_wp_error',
        'adapter_deleted_exception',
        'adapter_deleted_cross_host',
    );
    $moderation_scenarios = array(
        'adapter_moderation_absent',
        'adapter_moderation_payload',
        'adapter_moderation_false',
        'adapter_moderation_zero',
        'adapter_moderation_null',
        'adapter_moderation_empty',
        'adapter_moderation_wp_error',
        'adapter_moderation_exception',
    );
    $writer_scenarios = array(
        'writer_ordinary',
        'writer_recommendation',
        'writer_type_fallback',
        'writer_type_lookup_error',
        'writer_missing_item',
        'writer_host_absent',
    );
    $actor_scenarios = array(
        'actor_absent',
        'actor_payload',
        'actor_false',
        'actor_empty',
        'actor_malformed',
        'actor_exception',
        'actor_only_no_cross_calls',
    );
    $moderation_actor_scenarios = array(
        'moderation_actor_absent',
        'moderation_actor_payload',
        'moderation_actor_false',
        'moderation_actor_empty',
        'moderation_actor_malformed',
        'moderation_actor_exception',
        'moderation_actor_only_no_cross_calls',
    );
    if ( ! in_array( $scenario, array_merge( $adapter_scenarios, $moderation_scenarios, $writer_scenarios, $actor_scenarios, $moderation_actor_scenarios ), true ) ) {
        fwrite( STDERR, "Unknown item activity scenario.\n" );
        exit( 2 );
    }

    define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
    define( 'FREE_LIBRARY_PREFIX', 'free_library' );
    $GLOBALS['item_activity'] = array(
        'activity_calls' => array(),
        'delete_calls'   => array(),
        'principal_reads' => 0,
        'db_reads'       => 0,
        'option_reads'   => 0,
        'option_writes'  => 0,
        'hook_calls'     => 0,
        'cache_calls'    => 0,
        'type_name'      => 'Book',
        'item_exists'    => true,
        'type_lookup_error' => false,
        'is_recommendation' => false,
        'actor_calls' => array(),
    );

    class WP_Error {
        public $code;
        public function __construct( $code ) { $this->code = $code; }
    }

    class Item_Activity_Test_WPDB {
        public $last_error = '';

		/**
		 * Expand the finite placeholders used by the real activity builder.
		 *
		 * @param string $query SQL template.
		 * @param mixed  ...$args Placeholder values.
		 * @return string Expanded fixture SQL.
		 */
		public function prepare( $query, ...$args ) {
			foreach ( $args as $arg ) {
				$query = preg_replace_callback(
					'/%[ids]/',
					static function ( $match ) use ( $arg ) {
						if ( '%i' === $match[0] ) {
							return '`' . str_replace( '`', '``', (string) $arg ) . '`';
						}
						return '%d' === $match[0] ? (string) (int) $arg : "'" . addslashes( (string) $arg ) . "'";
					},
					$query,
					1
				);
			}
			return $query;
		}

        public function get_row( $query ) {
            $GLOBALS['item_activity']['db_reads']++;
            if ( false !== strpos( (string) $query, 'author_id, id, is_recommendation' ) ) {
                if ( ! $GLOBALS['item_activity']['item_exists'] ) {
                    return null;
                }
                return (object) array(
                    'author_id' => 17,
                    'id' => 42,
                    'is_recommendation' => $GLOBALS['item_activity']['is_recommendation'] ? 1 : 0,
                );
            }
            return null;
        }

        public function get_var( $query ) {
            $GLOBALS['item_activity']['db_reads']++;
            if ( false !== strpos( (string) $query, 'SELECT t.name' ) ) {
                if ( $GLOBALS['item_activity']['type_lookup_error'] ) {
                    $this->last_error = 'type lookup failed';
                    return null;
                }
                return $GLOBALS['item_activity']['type_name'];
            }
            return null;
        }
    }

    function get_current_user_id() {
        $GLOBALS['item_activity']['principal_reads']++;
        return 88;
    }
    function get_option( $name, $default = false ) {
        unset( $name, $default );
        $GLOBALS['item_activity']['option_reads']++;
        return false;
    }
    function update_option( $name, $value, $autoload = null ) {
        unset( $name, $value, $autoload );
        $GLOBALS['item_activity']['option_writes']++;
        return true;
    }
    function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
        unset( $hook, $callback, $priority, $accepted_args );
        $GLOBALS['item_activity']['hook_calls']++;
    }
    function wp_cache_get( $key, $group = '' ) {
        unset( $key, $group );
        $GLOBALS['item_activity']['cache_calls']++;
        return false;
    }
	/**
	 * Translate the controlled fallback while preserving other fixture messages.
	 *
	 * @param mixed $text Synthetic translation key.
	 * @param mixed $domain Synthetic text domain.
	 * @return string Fixture translation or literal message.
	 */
	function __( $text, $domain = null ) {
		return 'resource' === $text && 'free-library' === $domain ? 'fixture resource' : (string) $text;
	}

    if ( in_array( $scenario, $actor_scenarios, true ) ) {
        if ( 'actor_absent' !== $scenario ) {
            $actor_body = ' $GLOBALS["item_activity"]["actor_calls"][] = $user_id; ';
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
        require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-item-activity-adapter.php';
        $actor_payload = array( 'opaque' => 'actor-payload' );
        try {
            $result = array( 'actor_result' => Free_Library_Item_Activity_Adapter::get_item_activity_actor_link( 321 ) );
            if ( 'actor_only_no_cross_calls' === $scenario ) {
                $result['activity_result'] = Free_Library_Item_Activity_Adapter::publish_item_activity( $actor_payload );
                $result['delete_result'] = Free_Library_Item_Activity_Adapter::remove_ineligible_item_activity( $actor_payload );
                $result['deleted_result'] = Free_Library_Item_Activity_Adapter::remove_deleted_item_activity( $actor_payload );
            }
        } catch ( Throwable $exception ) {
            $result = array( 'exception' => array( get_class( $exception ), $exception->getMessage() ) );
        }
        echo json_encode( array(
            'scenario' => $scenario,
            'result' => $result,
            'actor_calls' => $GLOBALS['item_activity']['actor_calls'],
            'activity_calls' => $GLOBALS['item_activity']['activity_calls'],
            'delete_calls' => $GLOBALS['item_activity']['delete_calls'],
            'side_effects' => array(
                'principal_reads' => $GLOBALS['item_activity']['principal_reads'],
                'db_reads' => $GLOBALS['item_activity']['db_reads'],
                'option_reads' => $GLOBALS['item_activity']['option_reads'],
                'option_writes' => $GLOBALS['item_activity']['option_writes'],
                'hook_calls' => $GLOBALS['item_activity']['hook_calls'],
                'cache_calls' => $GLOBALS['item_activity']['cache_calls'],
            ),
        ) ) . "\n";
        exit( 0 );
    }

    if ( in_array( $scenario, $moderation_actor_scenarios, true ) ) {
        if ( 'moderation_actor_absent' !== $scenario ) {
            $actor_body = ' $GLOBALS["item_activity"]["actor_calls"][] = $user_id; ';
            if ( 'moderation_actor_false' === $scenario ) {
                $actor_body .= ' return false; ';
            } elseif ( 'moderation_actor_empty' === $scenario ) {
                $actor_body .= ' return ""; ';
            } elseif ( 'moderation_actor_malformed' === $scenario ) {
                $actor_body .= ' return array( "unexpected" => true ); ';
            } elseif ( 'moderation_actor_exception' === $scenario ) {
                $actor_body .= ' throw new RuntimeException( "moderation actor host failure" ); ';
            } else {
                $actor_body .= ' return "moderation-actor-result-" . (string) $user_id; ';
            }
            eval( 'function bp_core_get_userlink( $user_id ) {' . $actor_body . '}' );
        }
        require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-item-activity-adapter.php';
        $actor_payload = array( 'opaque' => 'moderation-actor-payload' );
        try {
            $result = array( 'actor_result' => Free_Library_Item_Activity_Adapter::get_moderation_activity_actor_link( 654 ) );
            if ( 'moderation_actor_only_no_cross_calls' === $scenario ) {
                $result['moderation_result'] = Free_Library_Item_Activity_Adapter::publish_moderation_activity( $actor_payload );
                $result['item_result'] = Free_Library_Item_Activity_Adapter::get_item_activity_actor_link( 654 );
            }
        } catch ( Throwable $exception ) {
            $result = array( 'exception' => array( get_class( $exception ), $exception->getMessage() ) );
        }
        echo json_encode( array(
            'scenario' => $scenario,
            'result' => $result,
            'actor_calls' => $GLOBALS['item_activity']['actor_calls'],
            'activity_calls' => $GLOBALS['item_activity']['activity_calls'],
            'delete_calls' => $GLOBALS['item_activity']['delete_calls'],
            'side_effects' => array(
                'principal_reads' => $GLOBALS['item_activity']['principal_reads'],
                'db_reads' => $GLOBALS['item_activity']['db_reads'],
                'option_reads' => $GLOBALS['item_activity']['option_reads'],
                'option_writes' => $GLOBALS['item_activity']['option_writes'],
                'hook_calls' => $GLOBALS['item_activity']['hook_calls'],
                'cache_calls' => $GLOBALS['item_activity']['cache_calls'],
            ),
        ) ) . "\n";
        exit( 0 );
    }

    if ( in_array( $scenario, $writer_scenarios, true ) ) {
		$GLOBALS['item_activity']['item_exists']       = 'writer_missing_item' !== $scenario;
        $GLOBALS['item_activity']['is_recommendation'] = 'writer_recommendation' === $scenario;
        $GLOBALS['item_activity']['type_name'] = 'writer_type_fallback' === $scenario || 'writer_type_lookup_error' === $scenario ? null : 'Book';
        $GLOBALS['item_activity']['type_lookup_error'] = 'writer_type_lookup_error' === $scenario;
        $GLOBALS['wpdb'] = new Item_Activity_Test_WPDB();

        class Free_Library_Database {
            public static function instance() { return new self(); }
            public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
        }

        function free_library_get_item_permalink( $item_id ) {
            return 'https://example.test/library/' . (int) $item_id . '/';
        }
        function bp_core_get_userlink( $user_id ) {
            return '<a href="https://example.test/users/' . (int) $user_id . '/">User ' . (int) $user_id . '</a>';
        }

        $define_host = 'writer_host_absent' !== $scenario;
        if ( $define_host ) {
            eval( 'function bp_activity_add( $payload ) { $GLOBALS["item_activity"]["activity_calls"][] = $payload; return "activity-result"; }' );
        }
        require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php';

        $writer_reflection = new ReflectionClass( 'Free_Library_Item_Write_Service' );
        $writer = $writer_reflection->newInstanceWithoutConstructor();
        $method = $writer_reflection->getMethod( '_add_buddypress_activity' );
        try {
            $result = $method->invoke( $writer, 42 );
            $output = array( 'result' => $result );
        } catch ( Throwable $exception ) {
            $output = array( 'exception' => array( get_class( $exception ), $exception->getMessage() ) );
        }
        echo json_encode(
            array(
                'scenario' => $scenario,
                'output' => $output,
                'activity_calls' => $GLOBALS['item_activity']['activity_calls'],
                'side_effects' => array(
                    'principal_reads' => $GLOBALS['item_activity']['principal_reads'],
                    'db_reads' => $GLOBALS['item_activity']['db_reads'],
                    'option_reads' => $GLOBALS['item_activity']['option_reads'],
                    'option_writes' => $GLOBALS['item_activity']['option_writes'],
                    'hook_calls' => $GLOBALS['item_activity']['hook_calls'],
                    'cache_calls' => $GLOBALS['item_activity']['cache_calls'],
                ),
            )
        ) . "\n";
        exit( 0 );
    }

    if ( in_array( $scenario, $moderation_scenarios, true ) ) {
        $moderation_payload = array(
            'opaque' => 'moderation-payload',
            'nested' => array(
                'false' => false,
                'null'  => null,
                'list'  => array( 'alpha', 7 ),
            ),
            'secondary_item_id' => false,
        );
        $GLOBALS['item_activity']['moderation_result'] = false;
        if ( 'adapter_moderation_payload' === $scenario ) {
            $GLOBALS['item_activity']['moderation_result'] = $moderation_payload;
        } elseif ( 'adapter_moderation_zero' === $scenario ) {
            $GLOBALS['item_activity']['moderation_result'] = 0;
        } elseif ( 'adapter_moderation_null' === $scenario ) {
            $GLOBALS['item_activity']['moderation_result'] = null;
        } elseif ( 'adapter_moderation_empty' === $scenario ) {
            $GLOBALS['item_activity']['moderation_result'] = '';
        } elseif ( 'adapter_moderation_wp_error' === $scenario ) {
            $GLOBALS['item_activity']['moderation_result'] = new WP_Error( 'moderation_wp_error' );
        }

        if ( 'adapter_moderation_absent' !== $scenario ) {
            eval( 'function bp_activity_add( $payload ) { $GLOBALS["item_activity"]["activity_calls"][] = $payload; if ( "adapter_moderation_exception" === $GLOBALS["item_activity"]["scenario"] ) { throw new RuntimeException( "moderation host failure" ); } return $GLOBALS["item_activity"]["moderation_result"]; }' );
        }

        $GLOBALS['item_activity']['scenario'] = $scenario;
        require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-item-activity-adapter.php';
        try {
            $result = array(
                'moderation_result' => Free_Library_Item_Activity_Adapter::publish_moderation_activity( $moderation_payload ),
            );
        } catch ( Throwable $exception ) {
            $result = array( 'exception' => array( get_class( $exception ), $exception->getMessage() ) );
        }
        echo json_encode(
            array(
                'scenario' => $scenario,
                'payload' => $moderation_payload,
                'result' => $result,
                'activity_calls' => $GLOBALS['item_activity']['activity_calls'],
                'delete_calls' => $GLOBALS['item_activity']['delete_calls'],
                'side_effects' => array(
                    'principal_reads' => $GLOBALS['item_activity']['principal_reads'],
                    'db_reads' => $GLOBALS['item_activity']['db_reads'],
                    'option_reads' => $GLOBALS['item_activity']['option_reads'],
                    'option_writes' => $GLOBALS['item_activity']['option_writes'],
                    'hook_calls' => $GLOBALS['item_activity']['hook_calls'],
                    'cache_calls' => $GLOBALS['item_activity']['cache_calls'],
                ),
            )
        ) . "\n";
        exit( 0 );
    }

    $deleted_scenarios = array(
        'adapter_deleted_absent',
        'adapter_deleted_payload',
        'adapter_deleted_false',
        'adapter_deleted_zero',
        'adapter_deleted_null',
        'adapter_deleted_wp_error',
        'adapter_deleted_exception',
        'adapter_deleted_cross_host',
    );
    if ( in_array( $scenario, $deleted_scenarios, true ) ) {
        $delete_host = 'adapter_deleted_absent' !== $scenario;
        if ( $delete_host ) {
            eval( 'function bp_activity_delete( $criteria ) { $GLOBALS["item_activity"]["delete_calls"][] = $criteria; $scenario = "' . addslashes( $scenario ) . '"; if ( false !== strpos( $scenario, "exception" ) ) { throw new RuntimeException( "delete host failure" ); } if ( false !== strpos( $scenario, "false" ) ) { return false; } if ( false !== strpos( $scenario, "zero" ) ) { return 0; } if ( false !== strpos( $scenario, "null" ) ) { return null; } if ( false !== strpos( $scenario, "wp_error" ) ) { return new WP_Error( "delete_wp_error" ); } return $criteria; }' );
        }

        require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-item-activity-adapter.php';
        $delete_criteria = array( 'component' => FREE_LIBRARY_PREFIX, 'item_id' => 42 );
        try {
            $result = array(
                'deleted_result' => Free_Library_Item_Activity_Adapter::remove_deleted_item_activity( $delete_criteria ),
            );
        } catch ( Throwable $exception ) {
            $result = array( 'exception' => array( get_class( $exception ), $exception->getMessage() ) );
        }
        echo json_encode(
            array(
                'scenario' => $scenario,
                'result' => $result,
                'activity_calls' => $GLOBALS['item_activity']['activity_calls'],
                'delete_calls' => $GLOBALS['item_activity']['delete_calls'],
                'side_effects' => array(
                    'principal_reads' => $GLOBALS['item_activity']['principal_reads'],
                    'db_reads' => $GLOBALS['item_activity']['db_reads'],
                    'option_reads' => $GLOBALS['item_activity']['option_reads'],
                    'option_writes' => $GLOBALS['item_activity']['option_writes'],
                    'hook_calls' => $GLOBALS['item_activity']['hook_calls'],
                    'cache_calls' => $GLOBALS['item_activity']['cache_calls'],
                ),
            )
        ) . "\n";
        exit( 0 );
    }

    $activity_host = 0 === strpos( $scenario, 'adapter_activity_' ) || 'adapter_activity_cross_host' === $scenario;
    if ( $activity_host ) {
        eval( 'function bp_activity_add( $payload ) { $GLOBALS["item_activity"]["activity_calls"][] = $payload; $scenario = "' . addslashes( $scenario ) . '"; if ( false !== strpos( $scenario, "exception" ) ) { throw new RuntimeException( "activity host failure" ); } if ( false !== strpos( $scenario, "false" ) ) { return false; } if ( false !== strpos( $scenario, "zero" ) ) { return 0; } if ( false !== strpos( $scenario, "null" ) ) { return null; } if ( false !== strpos( $scenario, "wp_error" ) ) { return new WP_Error( "activity_wp_error" ); } return $payload; }' );
    }

    require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-item-activity-adapter.php';
    $activity_payload = array( 'item_id' => 42, 'nested' => array( 'opaque' => true ) );
    $delete_criteria = array( 'component' => FREE_LIBRARY_PREFIX, 'item_id' => 42 );
    try {
        $result = array(
            'activity_result' => Free_Library_Item_Activity_Adapter::publish_item_activity( $activity_payload ),
            'delete_result' => Free_Library_Item_Activity_Adapter::remove_ineligible_item_activity( $delete_criteria ),
        );
    } catch ( Throwable $exception ) {
        $result = array( 'exception' => array( get_class( $exception ), $exception->getMessage() ) );
    }
    echo json_encode(
        array(
            'scenario' => $scenario,
            'result' => $result,
            'activity_calls' => $GLOBALS['item_activity']['activity_calls'],
            'delete_calls' => $GLOBALS['item_activity']['delete_calls'],
            'side_effects' => array(
                'principal_reads' => $GLOBALS['item_activity']['principal_reads'],
                'db_reads' => $GLOBALS['item_activity']['db_reads'],
                'option_reads' => $GLOBALS['item_activity']['option_reads'],
                'option_writes' => $GLOBALS['item_activity']['option_writes'],
                'hook_calls' => $GLOBALS['item_activity']['hook_calls'],
                'cache_calls' => $GLOBALS['item_activity']['cache_calls'],
            ),
        )
    ) . "\n";
    exit( 0 );
}

$adapter_contracts = array(
    'adapter_absent' => array(
        'result' => array( 'activity_result' => false, 'delete_result' => true ),
        'activity_calls' => array(), 'delete_calls' => array(),
    ),
    'adapter_activity_payload' => array(
        'result' => array( 'activity_result' => array( 'item_id' => 42, 'nested' => array( 'opaque' => true ) ), 'delete_result' => false ),
        'activity_calls' => array( array( 'item_id' => 42, 'nested' => array( 'opaque' => true ) ) ), 'delete_calls' => array(),
    ),
    'adapter_activity_false' => array( 'result' => array( 'activity_result' => false, 'delete_result' => false ), 'activity_calls' => array( array( 'item_id' => 42, 'nested' => array( 'opaque' => true ) ) ), 'delete_calls' => array() ),
    'adapter_activity_zero' => array( 'result' => array( 'activity_result' => 0, 'delete_result' => false ), 'activity_calls' => array( array( 'item_id' => 42, 'nested' => array( 'opaque' => true ) ) ), 'delete_calls' => array() ),
    'adapter_activity_null' => array( 'result' => array( 'activity_result' => null, 'delete_result' => false ), 'activity_calls' => array( array( 'item_id' => 42, 'nested' => array( 'opaque' => true ) ) ), 'delete_calls' => array() ),
    'adapter_activity_wp_error' => array( 'result' => array( 'activity_result' => array( 'code' => 'activity_wp_error' ), 'delete_result' => false ), 'activity_calls' => array( array( 'item_id' => 42, 'nested' => array( 'opaque' => true ) ) ), 'delete_calls' => array() ),
    'adapter_activity_exception' => array( 'result' => array( 'exception' => array( 'RuntimeException', 'activity host failure' ) ), 'activity_calls' => array( array( 'item_id' => 42, 'nested' => array( 'opaque' => true ) ) ), 'delete_calls' => array() ),
    'adapter_activity_cross_host' => array( 'result' => array( 'activity_result' => array( 'item_id' => 42, 'nested' => array( 'opaque' => true ) ), 'delete_result' => false ), 'activity_calls' => array( array( 'item_id' => 42, 'nested' => array( 'opaque' => true ) ) ), 'delete_calls' => array() ),
	'adapter_deleted_absent'      => array(
		'result'         => array( 'deleted_result' => true ),
		'activity_calls' => array(),
		'delete_calls'   => array(),
	),
	'adapter_deleted_payload'     => array(
		'result'         => array( 'deleted_result' => false ),
		'activity_calls' => array(),
		'delete_calls'   => array(),
	),
	'adapter_deleted_false'       => array(
		'result'         => array( 'deleted_result' => false ),
		'activity_calls' => array(),
		'delete_calls'   => array(),
	),
	'adapter_deleted_zero'        => array(
		'result'         => array( 'deleted_result' => false ),
		'activity_calls' => array(),
		'delete_calls'   => array(),
	),
	'adapter_deleted_null'        => array(
		'result'         => array( 'deleted_result' => false ),
		'activity_calls' => array(),
		'delete_calls'   => array(),
	),
	'adapter_deleted_wp_error'    => array(
		'result'         => array( 'deleted_result' => false ),
		'activity_calls' => array(),
		'delete_calls'   => array(),
	),
	'adapter_deleted_exception'   => array(
		'result'         => array( 'deleted_result' => false ),
		'activity_calls' => array(),
		'delete_calls'   => array(),
	),
	'adapter_deleted_cross_host'  => array(
		'result'         => array( 'deleted_result' => false ),
		'activity_calls' => array(),
		'delete_calls'   => array(),
	),
);

foreach ( $adapter_contracts as $scenario => $contract ) {
    $actual = item_activity_run_child( $scenario );
    foreach ( $contract as $key => $expected ) {
        item_activity_assert( $expected === ( $actual[ $key ] ?? null ), "{$scenario}: {$key} contract changed" );
    }
    item_activity_assert(
        array( 'principal_reads' => 0, 'db_reads' => 0, 'option_reads' => 0, 'option_writes' => 0, 'hook_calls' => 0, 'cache_calls' => 0 ) === ( $actual['side_effects'] ?? null ),
        "{$scenario}: adapter must remain passive outside the exact host invocation"
    );
}

$moderation_payload_contract = array(
    'opaque' => 'moderation-payload',
    'nested' => array(
        'false' => false,
        'null'  => null,
        'list'  => array( 'alpha', 7 ),
    ),
    'secondary_item_id' => false,
);
$moderation_contracts = array(
    'adapter_moderation_absent' => array( 'result' => array( 'moderation_result' => false ), 'activity_calls' => array() ),
    'adapter_moderation_payload' => array( 'result' => array( 'moderation_result' => $moderation_payload_contract ), 'activity_calls' => array( $moderation_payload_contract ) ),
    'adapter_moderation_false' => array( 'result' => array( 'moderation_result' => false ), 'activity_calls' => array( $moderation_payload_contract ) ),
    'adapter_moderation_zero' => array( 'result' => array( 'moderation_result' => 0 ), 'activity_calls' => array( $moderation_payload_contract ) ),
    'adapter_moderation_null' => array( 'result' => array( 'moderation_result' => null ), 'activity_calls' => array( $moderation_payload_contract ) ),
    'adapter_moderation_empty' => array( 'result' => array( 'moderation_result' => '' ), 'activity_calls' => array( $moderation_payload_contract ) ),
    'adapter_moderation_wp_error' => array( 'result' => array( 'moderation_result' => array( 'code' => 'moderation_wp_error' ) ), 'activity_calls' => array( $moderation_payload_contract ) ),
    'adapter_moderation_exception' => array( 'result' => array( 'exception' => array( 'RuntimeException', 'moderation host failure' ) ), 'activity_calls' => array( $moderation_payload_contract ) ),
);
foreach ( $moderation_contracts as $scenario => $contract ) {
    $actual = item_activity_run_child( $scenario );
    item_activity_assert( $moderation_payload_contract === ( $actual['payload'] ?? null ), "{$scenario}: moderation payload fixture must remain exact" );
    item_activity_assert( $contract['result'] === ( $actual['result'] ?? null ), "{$scenario}: moderation result must remain raw" );
    item_activity_assert( $contract['activity_calls'] === ( $actual['activity_calls'] ?? null ), "{$scenario}: moderation host call count or payload changed" );
    item_activity_assert( array() === ( $actual['delete_calls'] ?? null ), "{$scenario}: moderation operation must not invoke item activity deletion" );
    item_activity_assert(
        array( 'principal_reads' => 0, 'db_reads' => 0, 'option_reads' => 0, 'option_writes' => 0, 'hook_calls' => 0, 'cache_calls' => 0 ) === ( $actual['side_effects'] ?? null ),
        "{$scenario}: moderation adapter must remain passive outside the exact host invocation"
    );
}

$writer_contracts = array(
    'writer_ordinary' => array( 'action' => '<a href="https://example.test/users/17/">User 17</a> published a new book', 'result' => 'activity-result' ),
    'writer_recommendation' => array( 'action' => '<a href="https://example.test/users/17/">User 17</a> published a new book recommendation', 'result' => 'activity-result' ),
    'writer_type_fallback' => array( 'action' => '<a href="https://example.test/users/17/">User 17</a> published a new fixture resource', 'result' => 'activity-result' ),
    'writer_type_lookup_error' => array( 'action' => '<a href="https://example.test/users/17/">User 17</a> published a new fixture resource', 'result' => 'activity-result' ),
    'writer_host_absent' => array( 'action' => null, 'result' => false ),
    'writer_missing_item' => array( 'action' => null, 'result' => false ),
);
foreach ( $writer_contracts as $scenario => $contract ) {
    $actual = item_activity_run_child( $scenario );
	if ( 'writer_missing_item' === $scenario ) {
		item_activity_assert( 1 === ( $actual['side_effects']['db_reads'] ?? null ), 'A missing item must stop after its canonical lookup.' );
	}
    item_activity_assert( $contract['result'] === ( $actual['output']['result'] ?? null ), "{$scenario}: writer result changed" );
    if ( null === $contract['action'] ) {
        item_activity_assert( array() === ( $actual['activity_calls'] ?? null ), "{$scenario}: host must not receive an activity payload" );
    } else {
        item_activity_assert( 1 === count( $actual['activity_calls'] ?? array() ), "{$scenario}: writer must publish exactly one activity" );
        $payload = $actual['activity_calls'][0];
        item_activity_assert( $contract['action'] === ( $payload['action'] ?? null ), "{$scenario}: activity action changed" );
        item_activity_assert( array( 'item_id' => 42 ) === array( 'item_id' => $payload['item_id'] ?? null ), "{$scenario}: activity item ID changed" );
        item_activity_assert( '[free-library-activity-card item_id="42"]' === ( $payload['content'] ?? null ), "{$scenario}: activity card content changed" );
        item_activity_assert( 'https://example.test/library/42/' === ( $payload['primary_link'] ?? null ), "{$scenario}: activity link changed" );
        item_activity_assert( 'new_library_item' === ( $payload['type'] ?? null ), "{$scenario}: activity type changed" );
    }
    item_activity_assert(
        array( 'principal_reads' => 0, 'option_reads' => 0, 'option_writes' => 0, 'hook_calls' => 0, 'cache_calls' => 0 ) === array_intersect_key( $actual['side_effects'] ?? array(), array_flip( array( 'principal_reads', 'option_reads', 'option_writes', 'hook_calls', 'cache_calls' ) ) ),
        "{$scenario}: writer activity builder must not add unrelated side effects"
    );
}

$actor_contracts = array(
    'actor_absent' => array( 'result' => array( 'actor_result' => false ), 'actor_calls' => array(), 'activity_calls' => array(), 'delete_calls' => array() ),
    'actor_payload' => array( 'result' => array( 'actor_result' => 'actor-result-321' ), 'actor_calls' => array( 321 ), 'activity_calls' => array(), 'delete_calls' => array() ),
    'actor_false' => array( 'result' => array( 'actor_result' => false ), 'actor_calls' => array( 321 ), 'activity_calls' => array(), 'delete_calls' => array() ),
    'actor_empty' => array( 'result' => array( 'actor_result' => '' ), 'actor_calls' => array( 321 ), 'activity_calls' => array(), 'delete_calls' => array() ),
    'actor_malformed' => array( 'result' => array( 'actor_result' => array( 'unexpected' => true ) ), 'actor_calls' => array( 321 ), 'activity_calls' => array(), 'delete_calls' => array() ),
    'actor_exception' => array( 'result' => array( 'exception' => array( 'RuntimeException', 'actor host failure' ) ), 'actor_calls' => array( 321 ), 'activity_calls' => array(), 'delete_calls' => array() ),
    'actor_only_no_cross_calls' => array( 'result' => array( 'actor_result' => 'actor-result-321', 'activity_result' => false, 'delete_result' => false, 'deleted_result' => false ), 'actor_calls' => array( 321 ), 'activity_calls' => array(), 'delete_calls' => array() ),
);
foreach ( $actor_contracts as $scenario => $contract ) {
    $actual = item_activity_run_child( $scenario );
    foreach ( $contract as $key => $expected ) {
        item_activity_assert( $expected === ( $actual[ $key ] ?? null ), "{$scenario}: actor-link {$key} contract changed" );
    }
    item_activity_assert(
        array( 'principal_reads' => 0, 'db_reads' => 0, 'option_reads' => 0, 'option_writes' => 0, 'hook_calls' => 0, 'cache_calls' => 0 ) === ( $actual['side_effects'] ?? null ),
        "{$scenario}: actor-link adapter must remain passive outside the exact host invocation"
    );
}

$moderation_actor_contracts = array(
    'moderation_actor_absent' => array( 'result' => array( 'actor_result' => false ), 'actor_calls' => array(), 'activity_calls' => array(), 'delete_calls' => array() ),
    'moderation_actor_payload' => array( 'result' => array( 'actor_result' => 'moderation-actor-result-654' ), 'actor_calls' => array( 654 ), 'activity_calls' => array(), 'delete_calls' => array() ),
    'moderation_actor_false' => array( 'result' => array( 'actor_result' => false ), 'actor_calls' => array( 654 ), 'activity_calls' => array(), 'delete_calls' => array() ),
    'moderation_actor_empty' => array( 'result' => array( 'actor_result' => '' ), 'actor_calls' => array( 654 ), 'activity_calls' => array(), 'delete_calls' => array() ),
    'moderation_actor_malformed' => array( 'result' => array( 'actor_result' => array( 'unexpected' => true ) ), 'actor_calls' => array( 654 ), 'activity_calls' => array(), 'delete_calls' => array() ),
    'moderation_actor_exception' => array( 'result' => array( 'exception' => array( 'RuntimeException', 'moderation actor host failure' ) ), 'actor_calls' => array( 654 ), 'activity_calls' => array(), 'delete_calls' => array() ),
    'moderation_actor_only_no_cross_calls' => array( 'result' => array( 'actor_result' => 'moderation-actor-result-654', 'moderation_result' => false, 'item_result' => 'moderation-actor-result-654' ), 'actor_calls' => array( 654, 654 ), 'activity_calls' => array(), 'delete_calls' => array() ),
);
foreach ( $moderation_actor_contracts as $scenario => $contract ) {
    $actual = item_activity_run_child( $scenario );
    foreach ( $contract as $key => $expected ) {
        item_activity_assert( $expected === ( $actual[ $key ] ?? null ), "{$scenario}: moderation actor-link {$key} contract changed" );
    }
    item_activity_assert(
        array( 'principal_reads' => 0, 'db_reads' => 0, 'option_reads' => 0, 'option_writes' => 0, 'hook_calls' => 0, 'cache_calls' => 0 ) === ( $actual['side_effects'] ?? null ),
        "{$scenario}: moderation actor-link adapter must remain passive outside the exact host invocation"
    );
}

$writer_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php' );
$adapter_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-item-activity-adapter.php' );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Read the bounded local production source for this host-boundary assertion.
$cleanup_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-activity-cleanup-proof.php' );
item_activity_assert( '' !== $writer_source && '' !== $adapter_source, 'item activity production sources must be readable' );
item_activity_assert( false !== strpos( $writer_source, "require_once dirname( __DIR__ ) . '/core/class-free-library-item-activity-adapter.php'" ), 'item writer must direct-load the activity adapter' );
item_activity_assert( 1 === substr_count( $writer_source, 'Free_Library_Item_Activity_Adapter::publish_item_activity(' ), 'item writer must publish through exactly one adapter call' );
// Per-save removal counts and failure ordering are proved by the containment
// and native activity fixtures; a lexical call-site count cannot prove them.
item_activity_assert( 1 === substr_count( $writer_source, 'Free_Library_Item_Activity_Adapter::remove_deleted_item_activity(' ), 'item writer must remove deleted activity through exactly one adapter call' );
item_activity_assert( false === strpos( $writer_source, 'return bp_activity_add(' ), 'item writer must not directly publish a BuddyPress activity' );
item_activity_assert( 1 === substr_count( $writer_source, 'Free_Library_Item_Activity_Adapter::get_item_activity_actor_link(' ), 'item writer must resolve the actor through exactly one operation adapter call' );

$save_activity_start = strpos( $writer_source, '// 7. Activity.' );
$save_activity_end = strpos( $writer_source, "if ( class_exists( 'Free_Library_Periodical_Cover_Collage' ) )", $save_activity_start );
item_activity_assert( false !== $save_activity_start && false !== $save_activity_end, 'item save activity block must remain discoverable' );
$save_activity_source = substr( $writer_source, $save_activity_start, $save_activity_end - $save_activity_start );
$marker_update_source = '$wpdb->update($items_table, array(\'post_to_activity\' => 0), array(\'id\' => $item_id));';
item_activity_assert( false === item_activity_source_position( $save_activity_source, "function_exists( 'bp_activity_delete' )" ), 'ineligible activity removal availability must be decided by its checked adapter' );
item_activity_assert( false !== item_activity_source_position( $save_activity_source, "function_exists('bp_activity_add')" ), 'activity publication must retain its outer host guard' );
item_activity_assert( false !== item_activity_source_position( $save_activity_source, "function_exists( 'bp_core_get_userlink' )" ), 'activity publication must require the actor host in its outer guard' );
item_activity_assert( false === item_activity_source_position( $save_activity_source, 'bp_activity_delete(' ), 'item save must not directly delete a BuddyPress activity' );
item_activity_assert( false === item_activity_source_position( $save_activity_source, 'bp_activity_add(' ), 'item save must not directly publish a BuddyPress activity' );
item_activity_assert( false !== item_activity_source_position( $save_activity_source, 'Free_Library_Item_Activity_Adapter::remove_ineligible_item_activity(' ), 'ineligible activity removal must use its operation adapter' );
item_activity_assert( false !== item_activity_source_position( $save_activity_source, '$this->_add_buddypress_activity($item_id);' ), 'activity builder must remain the writer-owned payload boundary' );
item_activity_assert( false !== item_activity_source_position( $save_activity_source, $marker_update_source ), 'activity marker must remain cleared unconditionally after the host call' );
item_activity_assert( item_activity_source_position( $save_activity_source, '$this->_add_buddypress_activity($item_id);' ) < item_activity_source_position( $save_activity_source, $marker_update_source ), 'activity marker clear must follow the host call so exceptions leave it set' );
$publication_source = substr( $save_activity_source, strpos( $save_activity_source, 'if ( free_library_item_allows_public_activity(' ) );
item_activity_assert( false === item_activity_source_position( $publication_source, 'if ( $activity' ) && false === item_activity_source_position( $publication_source, 'if ($activity' ), 'activity result must not gate the legacy marker clear' );
item_activity_assert( false === item_activity_source_position( $save_activity_source, 'if ( $marker' ) && false === item_activity_source_position( $save_activity_source, 'if ($marker' ), 'marker update result must remain ignored' );
item_activity_assert( false !== item_activity_source_position( $save_activity_source, "&& \$data['post_to_activity'] == 1" ), 'repeat saves must remain gated by the persisted activity marker' );
item_activity_assert( item_activity_source_position( $save_activity_source, $marker_update_source ) < item_activity_source_position( $save_activity_source, 'free_library_bump_public_cache_version();' ), 'successful publication cache bump must remain after the marker write' );

$builder_start = strpos( $writer_source, 'private function _add_buddypress_activity(' );
$builder_end = strpos( $writer_source, 'public function delete_item(', $builder_start );
$builder_source = false !== $builder_start && false !== $builder_end ? substr( $writer_source, $builder_start, $builder_end - $builder_start ) : '';
item_activity_assert( '' !== $builder_source, 'activity builder source must remain discoverable' );
item_activity_assert( false === strpos( $builder_source, 'bp_activity_add(' ), 'activity builder must delegate host publication to the adapter' );
item_activity_assert( false !== strpos( $builder_source, 'Free_Library_Item_Activity_Adapter::get_item_activity_actor_link(' ), 'activity builder must use the item actor-link adapter' );

$delete_start = strpos( $writer_source, 'public function delete_item(' );
$delete_source = false !== $delete_start ? substr( $writer_source, $delete_start ) : '';
item_activity_assert( false === strpos( $delete_source, 'bp_activity_delete(' ), 'post-commit item-tree cleanup must not call BuddyPress directly' );
$commit_position = strpos( $delete_source, "'COMMIT AND NO CHAIN NO RELEASE'" );
$cache_position = strpos( $delete_source, 'free_library_bump_public_cache_version();' );
$activity_cleanup_position = strpos( $delete_source, 'Free_Library_Item_Activity_Adapter::remove_deleted_item_activity(' );
$media_cleanup_position = strpos( $delete_source, '$this->media_service->finalize_pending_deletions( $cleanup_ids );' );
item_activity_assert( false !== $commit_position && false !== $cache_position && false !== $activity_cleanup_position && false !== $media_cleanup_position && $commit_position < $cache_position && $cache_position < $activity_cleanup_position && $activity_cleanup_position < $media_cleanup_position, 'post-commit cleanup order must remain commit, cache bump, activity cleanup, then media finalization' );
item_activity_assert( false !== strpos( $delete_source, 'foreach ( $deleted_item_ids as $deleted_item_id )' ), 'post-commit activity cleanup must retain descendant-first deleted ID order' );

item_activity_assert( false === strpos( $cleanup_source, 'DELETE FROM' ) && false === strpos( $cleanup_source, '$wpdb->delete(' ), 'checked removal must leave host deletion to the provider' );
item_activity_assert( false === strpos( $adapter_source, 'get_current_user_id' ), 'item activity adapter must not inspect the current principal' );
item_activity_assert( false === strpos( $adapter_source, 'get_option' ) && false === strpos( $adapter_source, 'update_option' ), 'item activity adapter must not read or write options' );
item_activity_assert( false === strpos( $adapter_source, 'add_action' ) && false === strpos( $adapter_source, 'do_action' ), 'item activity adapter must not register or emit unrelated hooks' );

echo 'Item activity mutation regression tests passed (' . ( count( $adapter_contracts ) + count( $moderation_contracts ) + count( $writer_contracts ) + count( $actor_contracts ) + count( $moderation_actor_contracts ) ) . " child scenarios and source contracts).\n";
