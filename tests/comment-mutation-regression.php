<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

$GLOBALS['comment_mutation_assertions'] = 0;
$GLOBALS['comment_mutation_routes'] = array();
$GLOBALS['comment_mutation_logged_in'] = true;
$GLOBALS['comment_mutation_current_user'] = 7;
$GLOBALS['comment_mutation_editor'] = false;
$GLOBALS['comment_mutation_item_access'] = true;
$GLOBALS['comment_mutation_item_edit'] = false;
$GLOBALS['comment_mutation_access_calls'] = array();
$GLOBALS['comment_mutation_lms_state'] = 'allow';
$GLOBALS['comment_mutation_lms_actions'] = array();
$GLOBALS['comment_mutation_activity_ids'] = array();
$GLOBALS['comment_mutation_activity_criteria'] = array();
$GLOBALS['comment_mutation_events'] = array();
$GLOBALS['comment_mutation_activity_enabled'] = true;
$GLOBALS['comment_mutation_notification_calls'] = array();
$GLOBALS['comment_mutation_activity_return'] = true;
$GLOBALS['comment_mutation_notification_return'] = true;
$GLOBALS['comment_mutation_activity_throw'] = false;
$GLOBALS['comment_mutation_activity_delete_returns'] = array();
$GLOBALS['comment_mutation_activity_delete_throw_id'] = 0;
$GLOBALS['comment_mutation_activity_false_removed_ids'] = array();
$GLOBALS['comment_mutation_notification_throw'] = false;
$GLOBALS['comment_mutation_partial_actor_host'] = false;

final class WP_Error {
    private $code;
    private $message;
    private $data;

    public function __construct( $code, $message = '', $data = array() ) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code() {
        return $this->code;
    }

    public function get_error_data() {
        return $this->data;
    }

    public function get_error_message() {
        return $this->message;
    }
}

final class WP_REST_Response {
    public $data;
    public $status;

    public function __construct( $data, $status = 200 ) {
        $this->data = $data;
        $this->status = (int) $status;
    }

	public $headers = array();

	public function header( $name, $value ) {
		$this->headers[ $name ] = $value;
	}
}

final class WP_REST_Server {
    const READABLE = 'READABLE';
    const CREATABLE = 'CREATABLE';
    const EDITABLE = 'EDITABLE';
    const DELETABLE = 'DELETABLE';
}

final class Comment_Mutation_Request implements ArrayAccess {
    private $params;

    public function __construct( array $params = array() ) {
        $this->params = $params;
    }

    public function get_param( $name ) {
        return $this->params[ $name ] ?? null;
    }

    public function get_params() {
        return $this->params;
    }

    #[\ReturnTypeWillChange]
    public function offsetExists( $offset ) {
        return array_key_exists( $offset, $this->params );
    }

    #[\ReturnTypeWillChange]
    public function offsetGet( $offset ) {
        return $this->params[ $offset ] ?? null;
    }

    #[\ReturnTypeWillChange]
    public function offsetSet( $offset, $value ) {
        $this->params[ $offset ] = $value;
    }

    #[\ReturnTypeWillChange]
    public function offsetUnset( $offset ) {
        unset( $this->params[ $offset ] );
    }
}

final class Free_Library_REST_API {
    public static function instance() {
        return new self();
    }

    public function get_namespace() {
        return 'free-library/v1';
    }
}

final class Free_Library_Database {
    public static function instance() {
        return new self();
    }

    public function get_table_name( $name ) {
        return 'wp_free_library_' . $name;
    }
}

final class Comment_Mutation_WPDB {
	/**
	 * Synthetic activity rows available to the proof query.
	 *
	 * @var array<int, bool>
	 */
	public $activity_rows = array();
	/**
	 * Whether the fixture suppresses database errors.
	 *
	 * @var bool
	 */
	public $suppress_errors = false;

    public $items = array();
    public $comments = array();
    public $insert_id = 0;
    public $last_args = array();
    public $updates = array();
    public $deletes = array();
    public $inserts = array();
    public $delete_fail_ids = array();
    public $child_read_fail_parent_ids = array();
    public $last_error = '';
    public $row_reads = array();
	/**
	 * Service-owned singular comment row reads and their native output mode.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $single_comment_reads = array();
	/**
	 * Controlled fault for a singular comment read before mutation ownership.
	 *
	 * @var string|Throwable
	 */
	public $single_comment_read_fault = '';
    public $transaction_commands      = array();
	/**
	 * Projection callback observations captured by the native doubles.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $projection_calls = array();
	/**
	 * Callback name configured to throw after mutation completion.
	 *
	 * @var string
	 */
	public $projection_throw = '';
	/**
	 * Projection callback counts observed at transaction controls.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $projection_control_snapshots = array();
	/**
	 * Projection callback counts observed at each attempted comment deletion.
	 *
	 * @var array<int, array<string, mixed>>
	 */
	public $projection_delete_snapshots = array();
	/**
	 * Whether a checked transaction completed successfully in this fixture.
	 *
	 * @var bool
	 */
	public $postcommit = false;
	/**
	 * Controlled fault for the committed response-hydration read.
	 *
	 * @var string|Throwable
	 */
	public $postcommit_hydration_fault = '';
    public $fail_transaction_start = false;
    public $fail_transaction_commit = false;
    public $storage_engine = 'InnoDB';
    public $fail_storage_engine_read = false;
    public $row_read_fail_after = array();
	/**
	 * Whether this fake connection currently owns active work.
	 *
	 * @var bool
	 */
	public $active = false;
	/**
	 * Whether transaction-state savepoint probes fail.
	 *
	 * @var bool
	 */
	public $probe_unknown = false;
	/**
	 * Whether rollback control fails.
	 *
	 * @var bool
	 */
	public $fail_transaction_rollback = false;
	/**
	 * Per-table synthetic storage-engine overrides.
	 *
	 * @var array<string, string>
	 */
	public $engines = array();
	/**
	 * Named fault injected into the current fixed test case.
	 *
	 * @var string
	 */
	public $fault = '';
	/**
	 * One-shot callback simulating drift before the first row lock.
	 *
	 * @var callable|null
	 */
	public $before_lock = null;
	/**
	 * Ordered current-row locking queries observed by the fixture.
	 *
	 * @var array<int, string>
	 */
	public $locks = array();
	/**
	 * Persisted comment and transaction observations at provider invocation.
	 *
	 * @var array<int, array>
	 */
	public $provider_states       = array();
    private $transaction_snapshot = null;

    public function prepare( $query, ...$args ) {
        $this->last_args = $args;
		if ( false !== strpos( $query, '%i' ) && isset( $args[0] ) && 'fixture_activity' !== $args[0] ) {
			$query           = preg_replace( '/%i/', (string) array_shift( $args ), $query, 1 );
			$this->last_args = $args;
		}
        return (string) $query;
    }

    public function get_row( $query, $output = null ) {
        $this->last_error = '';
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => 1305 );
		}
		if ( false !== strpos( $query, 'FOR UPDATE' ) ) {
			$this->locks[] = $query;
			if ( is_callable( $this->before_lock ) ) {
				$callback          = $this->before_lock;
				$this->before_lock = null;
				$callback( $this );
			}
		}
        $id = (int) ( $this->last_args[0] ?? 0 );
        if ( false !== strpos( $query, 'free_library_items' ) ) {
            $this->row_reads[] = 'items:' . $id;
            if ( isset( $this->row_read_fail_after[ 'items:' . $id ] ) ) {
                if ( $this->row_read_fail_after[ 'items:' . $id ] > 0 ) {
                    $this->row_read_fail_after[ 'items:' . $id ]--;
                } else {
                    unset( $this->row_read_fail_after[ 'items:' . $id ] );
                    $this->last_error = 'forced row read failure with private database detail';
                    return null;
                }
            }
            return isset( $this->items[ $id ] ) ? (object) $this->items[ $id ] : null;
        }

        if ( false !== strpos( $query, 'free_library_comments' ) ) {
            $this->row_reads[] = 'comments:' . $id;
			if ( ARRAY_A === $output && false !== strpos( $query, ' WHERE id = %d' ) ) {
				$this->single_comment_reads[] = array(
					'id'         => $id,
					'output'     => $output,
					'args'       => $this->last_args,
					'query'      => $query,
					'active'     => $this->active,
					'postcommit' => $this->postcommit,
					'commands'   => $this->transaction_commands,
				);

				$fault = '';
				if ( $this->postcommit && '' !== $this->postcommit_hydration_fault ) {
					$fault                            = $this->postcommit_hydration_fault;
					$this->postcommit_hydration_fault = '';
				} elseif ( ! $this->postcommit && '' !== $this->single_comment_read_fault ) {
					$fault                           = $this->single_comment_read_fault;
					$this->single_comment_read_fault = '';
				}
				if ( $fault instanceof Throwable ) {
					throw $fault;
				}
				if ( 'missing' === $fault ) {
					return null;
				}
				if ( 'database_error' === $fault ) {
					$this->last_error = 'forced response hydration failure with private database detail';
					return null;
				}
				if ( 'false' === $fault ) {
					return false;
				}
				if ( 'empty_array' === $fault ) {
					return array();
				}
				if ( 'malformed' === $fault ) {
					return array(
						'id'      => $id,
						'item_id' => 41,
					);
				}
				if ( 'unknown_diagnostic' === $fault ) {
					$this->last_error = 'unclassified private database detail';
				} elseif ( 'last_error_nonstring' === $fault ) {
					$this->last_error = 17;
				} elseif ( 'last_error_missing' === $fault ) {
					unset( $this->last_error );
				} elseif ( 'driver_replaced' === $fault ) {
					// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Replace the fake driver to exercise captured-driver drift.
					$GLOBALS['wpdb'] = new Comment_Mutation_WPDB();
				} elseif ( 'throw' === $fault ) {
					throw new RuntimeException( 'private singular comment read exception' );
				} elseif ( 'error' === $fault ) {
					throw new Error( 'private singular comment read error' );
				}
			}
            if ( isset( $this->row_read_fail_after[ 'comments:' . $id ] ) ) {
                if ( $this->row_read_fail_after[ 'comments:' . $id ] > 0 ) {
                    $this->row_read_fail_after[ 'comments:' . $id ]--;
                } else {
                    unset( $this->row_read_fail_after[ 'comments:' . $id ] );
                    $this->last_error = 'forced row read failure with private database detail';
                    return null;
                }
            }
            if ( ! isset( $this->comments[ $id ] ) ) {
                return null;
            }
            return ARRAY_A === $output ? $this->comments[ $id ] : (object) $this->comments[ $id ];
        }

        return null;
    }

	public function get_results( $query, $output = null ) {
		$this->last_error = '';
		$rows             = array_values(
			array_filter(
				$this->comments,
				function ( $row ) use ( $query ) {
					return false !== strpos( $query, "'" . $row['status'] . "'" )
						&& ( false === strpos( $query, 'item_id = %d' ) || (int) $row['item_id'] === (int) $this->last_args[0] );
				}
			)
		);
		return $rows;
	}

    public function get_col( $query ) {
        $parent_id = (int) ( $this->last_args[0] ?? 0 );
        $this->last_error = '';
        if ( in_array( $parent_id, $this->child_read_fail_parent_ids, true ) ) {
            $this->last_error = 'forced child read failure with private database detail';
            return array();
        }
        $children = array();
        foreach ( $this->comments as $comment ) {
            if ( $parent_id === (int) $comment['parent_id'] ) {
                $children[] = (int) $comment['id'];
            }
        }
		sort( $children, SORT_NUMERIC );
        return $children;
    }

    public function get_var( $query ) {
        $this->last_error = '';
        if ( false !== strpos( $query, 'information_schema.TABLES' ) ) {
            if ( $this->fail_storage_engine_read ) {
                $this->last_error = 'forced engine read failure with private database detail';
                return null;
            }
			return $this->engines[ $this->last_args[0] ] ?? $this->storage_engine;
        }
        return null;
    }

	/**
	 * Set the synthetic database error-suppression state.
	 *
	 * @param bool $value New suppression state.
	 * @return bool Previous suppression state.
	 */
	public function suppress_errors( $value ) {
		$previous              = $this->suppress_errors;
		$this->suppress_errors = $value;
		return $previous;
	}

    public function query( $query ) {
		if ( in_array( $query, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			$this->projection_control_snapshots[] = array(
				'query' => $query,
				'calls' => count( $this->projection_calls ),
			);
		}
		if ( 'SELECT id FROM %i WHERE component = %s AND %i = %d LIMIT 1 FOR UPDATE' === $query ) {
			$this->last_error = '';
			if ( array( 'fixture_activity', FREE_LIBRARY_PREFIX, 'secondary_item_id' ) !== array_slice( $this->last_args, 0, 3 ) ) {
				throw new RuntimeException( 'Unexpected activity proof criteria.' );
			}
			return isset( $this->activity_rows[ $this->last_args[3] ] ) ? 1 : 0;
		}
		$this->last_error = '';
		if ( str_starts_with( $query, 'SAVEPOINT ' ) ) {
			return $this->probe_unknown ? false : 0;
		}
		if ( str_starts_with( $query, 'RELEASE SAVEPOINT ' ) ) {
			if ( $this->active ) {
				return 0;
			}
			$this->last_error = 'SAVEPOINT does not exist';
			return false;
		}
        $this->transaction_commands[] = $query;
        $GLOBALS['comment_mutation_events'][] = $query;
        if ( 'START TRANSACTION' === $query ) {
			$this->postcommit = false;
            if ( $this->fail_transaction_start ) {
				if ( 'start_active' === $this->fault ) {
					$this->active = true;
				}
				if ( 'start_unknown' === $this->fault ) {
					$this->probe_unknown = true;
				}
                return false;
            }
			$this->active               = true;
            $this->transaction_snapshot = array(
                'comments' => $this->comments,
                'deletes' => $this->deletes,
				'inserts'   => $this->inserts,
				'updates'   => $this->updates,
				'insert_id' => $this->insert_id,
            );
			if ( 'start_diagnostic' === $this->fault ) {
				$this->last_error = 'private diagnostic';
			}
			return 0;
        }
		if ( 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
            if ( $this->fail_transaction_commit ) {
                return false;
            }
            $this->transaction_snapshot = null;
			$this->active               = false;
			$this->postcommit           = true;
			if ( 'commit_diagnostic' === $this->fault ) {
				$this->last_error = 'private diagnostic';
			}
			if ( 'commit_unknown' === $this->fault ) {
				$this->probe_unknown = true;
			}
			return 0;
        }
		if ( 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			if ( $this->fail_transaction_rollback ) {
				return false;
			}
            if ( is_array( $this->transaction_snapshot ) ) {
				foreach ( $this->transaction_snapshot as $key => $value ) {
					$this->$key = $value;
				}
            }
            $this->transaction_snapshot = null;
			$this->active               = false;
			return 0;
        }
        return 0;
    }

    public function insert( $table, $data ) {
		if ( in_array( $this->fault, array( 'insert_false', 'insert_zero' ), true ) ) {
			return 'insert_false' === $this->fault ? false : 0;
		}
		if ( 'insert_throw' === $this->fault ) {
			throw new RuntimeException( 'private insert exception' );
		}
		if ( 'insert_diagnostic' === $this->fault ) {
			$this->last_error = 'private insert diagnostic';
		}
		if ( 'insert_mismatch' === $this->fault ) {
			$data['content'] = 'wrong';
		}
        $this->insert_id = $this->comments ? max( array_keys( $this->comments ) ) + 1 : 1;
        $data['id'] = $this->insert_id;
        $this->comments[ $this->insert_id ] = $data;
        $this->inserts[] = $data;
        return 1;
    }

    public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
        $id = (int) $where['id'];
        if ( ! isset( $this->comments[ $id ] ) ) {
            return false;
        }
		if ( 'update_noop' === $this->fault ) {
			return 0;
		}
		if ( 'update_mismatch' === $this->fault ) {
			$data['rating'] = 5;
		}
        $this->comments[ $id ] = array_merge( $this->comments[ $id ], $data );
        $this->updates[] = array( 'id' => $id, 'data' => $data );
        return 1;
    }

    public function delete( $table, $where, $formats = null ) {
        $id = (int) $where['id'];

		$this->projection_delete_snapshots[] = array(
			'id'     => $id,
			'calls'  => count( $this->projection_calls ),
			'active' => $this->active,
		);
        if ( in_array( $id, $this->delete_fail_ids, true ) ) {
            return false;
        }
		if ( 'delete_zero' === $this->fault ) {
			return 0;
		}
		if ( ! isset( $this->comments[ $id ] ) || ( isset( $where['item_id'] ) && (int) $this->comments[ $id ]['item_id'] !== (int) $where['item_id'] ) ) {
			return 0;
		}
        unset( $this->comments[ $id ] );
        $this->deletes[] = $id;
        $GLOBALS['comment_mutation_events'][] = 'DELETE:' . $id;
        return 1;
    }

	/**
	 * Record a presentation callback and optionally throw at the configured point.
	 *
	 * @param string $name Callback name.
	 * @return void
	 * @throws RuntimeException When the callback is configured to fail.
	 */
	public function record_projection_callback( $name ) {
		$this->projection_calls[] = array(
			'name'          => $name,
			'active'        => $this->active,
			'postcommit'    => $this->postcommit,
			'commands'      => $this->transaction_commands,
			'events'        => $GLOBALS['comment_mutation_events'],
			'activity_rows' => array_keys( $this->activity_rows ),
		);
		if ( 0 === strcmp( $this->projection_throw, $name ) ) {
			throw new RuntimeException( 'private response projection exception' );
		}
	}

	/**
	 * Reset observations and injected read faults between independent cases.
	 *
	 * @return void
	 */
	public function reset_comment_read_evidence() {
		$this->single_comment_reads         = array();
		$this->single_comment_read_fault    = '';
		$this->projection_calls             = array();
		$this->projection_throw             = '';
		$this->projection_control_snapshots = array();
		$this->projection_delete_snapshots  = array();
	}
}

function register_rest_route( $namespace, $route, $handlers ) {
    foreach ( $handlers as $handler ) {
        $GLOBALS['comment_mutation_routes'][] = array(
            'namespace' => $namespace,
            'route' => $route,
            'method' => $handler['methods'],
            'callback' => $handler['callback'][1],
            'permission' => $handler['permission_callback'][1],
        );
    }
}

function __( $value, $domain = null ) { return $value; }
function is_wp_error( $value ) { return $value instanceof WP_Error; }
function is_user_logged_in() { return ! empty( $GLOBALS['comment_mutation_logged_in'] ); }
function get_current_user_id() { return (int) $GLOBALS['comment_mutation_current_user']; }
function free_library_is_editor_or_admin() {
    return ! empty( $GLOBALS['comment_mutation_editor'] );
}
function free_library_current_user_has_member_access() { return false; }
function free_library_user_can_edit_item( $item ) { return ! empty( $GLOBALS['comment_mutation_item_edit'] ); }
function free_library_get_request_share_token( $request ) {
    $token = trim( (string) $request->get_param( 'share_token' ) );
    if ( '' !== $token ) {
        $GLOBALS['comment_mutation_access_calls'][] = array(
            'item_id' => 0,
            'operation' => 'credential',
            'share_token' => $token,
        );
    }
    return $token;
}
function free_library_can_user_access_item( $item, $operation = 'view', $share_token = '' ) {
    return Free_Library_Policy_Service::allows_legacy_item_access( $item, $operation, $share_token );
}
function wp_kses_post( $value ) { return trim( (string) $value ); }
function wp_unslash( $value ) { return is_string( $value ) ? stripslashes( $value ) : $value; }
function current_time( $type ) { return '2026-08-13 12:00:00'; }
function get_userdata( $user_id ) {
	$GLOBALS['wpdb']->record_projection_callback( 'author' );
    if ( ! empty( $GLOBALS['comment_mutation_partial_actor_host'] ) ) {
        $GLOBALS['comment_mutation_events'][] = 'HYDRATION';
    }
    $user = array( 'display_name' => 'User ' . (int) $user_id );
    if ( ! empty( $GLOBALS['comment_mutation_owner_email'] ) ) {
        $user['user_email'] = 'user' . (int) $user_id . '@example.test';
    }
    return (object) $user;
}
/**
 * Capture the synthetic avatar projection callback.
 *
 * @param int $user_id Synthetic comment author.
 * @return string
 */
function get_avatar_url( $user_id ) {
	$GLOBALS['wpdb']->record_projection_callback( 'avatar' );
	return 'https://example.test/avatar/' . (int) $user_id;
}
/**
 * Capture the synthetic date projection callback.
 *
 * @param mixed $format Requested date format.
 * @param mixed $timestamp Requested timestamp.
 * @return string
 */
function date_i18n( $format, $timestamp ) {
	$GLOBALS['wpdb']->record_projection_callback( 'date' );
	unset( $format, $timestamp );
	return '2026-08-13';
}
function get_option( $name, $default = false ) {
	if ( 'free_library_comments' === $name ) {
		return $GLOBALS['comment_mutation_setting'] ?? $default;
	}
    if ( in_array( $name, array( 'free_library_catalogue_visibility', 'free_library_access_visibility' ), true ) ) {
        return ! empty( $GLOBALS['comment_mutation_item_access'] ) ? 'public' : 'members_only';
    }
    unset( $default );
    return 'Y-m-d';
}
/**
 * Capture the synthetic content projection callback.
 *
 * @param string $value Comment content.
 * @return string
 */
function wpautop( $value ) {
	$GLOBALS['wpdb']->record_projection_callback( 'content' );
	return '<p>' . $value . '</p>';
}
function esc_url( $value ) { return $value; }
function esc_html( $value ) { return $value; }
if ( '--partial-actor-host' !== ( $argv[1] ?? '' ) ) {
    function bp_core_get_userlink( $user_id ) { return 'User ' . (int) $user_id; }
}
if ( ! function_exists( 'wp_mail' ) ) {
	/**
	 * Capture neutral owner emails.
	 *
	 * @return bool
	 */
	function wp_mail( $to, $subject, $message ) {
		$GLOBALS['comment_mutation_mail'][] = array( 'to' => $to, 'subject' => $subject, 'message' => $message );
		return true;
	}
}
function free_library_get_item_permalink( $item_id ) { return 'https://example.test/item/' . (int) $item_id; }
function free_library_item_allows_public_activity( $item ) { return ! empty( $GLOBALS['comment_mutation_activity_enabled'] ); }
if ( '--partial-clock-host' !== ( $argv[1] ?? '' ) ) {
	/**
	 * Return the synthetic optional-host UTC clock.
	 *
	 * @return string
	 */
	function bp_core_current_time() {
		return '2026-08-13 12:00:00';
	}
}
function bp_activity_add( $args ) {
	$GLOBALS['wpdb']->provider_states[]           = array(
		'active'           => $GLOBALS['wpdb']->active,
		'commands'         => $GLOBALS['wpdb']->transaction_commands,
		'comments'         => $GLOBALS['wpdb']->comments,
		'projection_calls' => count( $GLOBALS['wpdb']->projection_calls ),
	);
    $GLOBALS['comment_mutation_events'][] = 'ACTIVITY_ADD:' . (int) ( $args['secondary_item_id'] ?? 0 );
    $GLOBALS['comment_mutation_activity_payload'] = $args;
    if ( ! empty( $GLOBALS['comment_mutation_activity_throw'] ) ) {
        throw new RuntimeException( 'activity host failure' );
    }
    return $GLOBALS['comment_mutation_activity_return'];
}
if ( '--no-notification-host' !== ( $argv[1] ?? '' ) ) {
function bp_notifications_add_notification( $args ) {
	$GLOBALS['wpdb']->provider_states[]               = array(
		'active'           => $GLOBALS['wpdb']->active,
		'commands'         => $GLOBALS['wpdb']->transaction_commands,
		'comments'         => $GLOBALS['wpdb']->comments,
		'projection_calls' => count( $GLOBALS['wpdb']->projection_calls ),
	);
    $GLOBALS['comment_mutation_notification_calls'][] = $args;
    if ( ! empty( $GLOBALS['comment_mutation_partial_actor_host'] ) ) {
        $GLOBALS['comment_mutation_events'][] = 'NOTIFICATION';
    }
	if ( $GLOBALS['comment_mutation_notification_throw'] instanceof Throwable ) {
		throw $GLOBALS['comment_mutation_notification_throw'];
	}
    if ( ! empty( $GLOBALS['comment_mutation_notification_throw'] ) ) {
        throw new RuntimeException( 'notification host failure' );
    }
    return $GLOBALS['comment_mutation_notification_return'];
}
}

/**
 * Return the synthetic BuddyPress host used by the comment fixture.
 *
 * @return object Synthetic BuddyPress activity table host.
 */
function buddypress() {
	return (object) array( 'activity' => (object) array( 'table_name' => 'fixture_activity' ) );
}
function bp_activity_delete( $args ) {
	$GLOBALS['wpdb']->provider_states[]              = array(
		'active'           => $GLOBALS['wpdb']->active,
		'commands'         => $GLOBALS['wpdb']->transaction_commands,
		'comments'         => $GLOBALS['wpdb']->comments,
		'projection_calls' => count( $GLOBALS['wpdb']->projection_calls ),
	);
    $comment_id = (int) ( $args['secondary_item_id'] ?? 0 );
    $GLOBALS['comment_mutation_activity_ids'][] = $comment_id;
    $GLOBALS['comment_mutation_activity_criteria'][] = $args;
    $GLOBALS['comment_mutation_events'][] = 'ACTIVITY:' . $comment_id;
    if ( $comment_id === (int) $GLOBALS['comment_mutation_activity_delete_throw_id'] ) {
        throw new RuntimeException( 'comment deletion activity host failure' );
    }
    if ( array_key_exists( $comment_id, $GLOBALS['comment_mutation_activity_delete_returns'] ) ) {
		$result = $GLOBALS['comment_mutation_activity_delete_returns'][ $comment_id ];
		if ( true === $result || ( false === $result && in_array( $comment_id, $GLOBALS['comment_mutation_activity_false_removed_ids'], true ) ) ) {
			unset( $GLOBALS['wpdb']->activity_rows[ $comment_id ] );
		}
		return $result;
	}
	unset( $GLOBALS['wpdb']->activity_rows[ $comment_id ] );
	return true;
}

final class IARF_LMS_Library_Gateway {
    const CONTRACT_VERSION = 1;

    public static function contract_version() { return self::CONTRACT_VERSION; }

    public static function readiness() {
        $unready = 'unready' === $GLOBALS['comment_mutation_lms_state'];
        return array(
            'contract_version'      => self::CONTRACT_VERSION,
            'ready'                 => ! $unready,
            'status'                => $unready ? 'migration_pending' : 'ready',
            'reason'                => $unready ? 'migration_pending' : 'ready',
            'installed_db_version'  => '1',
            'required_db_version'   => '1',
        );
    }

    public static function authorize_projection( $course_id, $action, $user_id = null ) {
        $GLOBALS['comment_mutation_lms_actions'][] = array( (int) $course_id, (string) $action, (int) $user_id );
        $allow = 'allow' === $GLOBALS['comment_mutation_lms_state'];
        return array(
            'decision'              => $allow ? 'allow' : 'deny',
            'reason'                => $allow ? 'policy_allowed' : 'policy_denied',
            'course_id'             => (int) $course_id,
            'published_revision_id' => 1,
        );
    }

    public static function canonical_url( $course_id, $user_id = 0 ) {
        unset( $user_id );
        return array(
            'decision'              => 'deny',
            'reason'                => 'policy_denied',
            'course_id'             => (int) $course_id,
            'published_revision_id' => 1,
            'url'                   => '',
        );
    }
}

function comment_mutation_reset_lms_adapter() {
    $reflection = new ReflectionClass( Free_Library_LMS_Adapter::class );
    $property = $reflection->getProperty( 'gateway_readiness_cache' );
    $property->setValue( null, null );
}

function comment_mutation_assert( $condition, $label ) {
    if ( ! $condition ) {
        fwrite( STDERR, 'FAIL: ' . $label . "\n" );
        exit( 1 );
    }
    $GLOBALS['comment_mutation_assertions']++;
}

function comment_mutation_error_is( $value, $code, $status ) {
    return $value instanceof WP_Error
        && $code === $value->get_error_code()
        && $status === (int) ( $value->get_error_data()['status'] ?? 0 );
}

/**
 * Match the exact finite response for a confirmed saved comment.
 *
 * @param mixed  $value Mutation result.
 * @param string $code Expected error code.
 * @param string $message Expected public message.
 * @param int    $status Expected HTTP status.
 * @param int    $comment_id Exact committed identity.
 * @return bool
 */
function comment_mutation_saved_error_is( $value, $code, $message, $status, $comment_id ) {
	return $value instanceof WP_Error
		&& $code === $value->get_error_code()
		&& $message === $value->get_error_message()
		&& array(
			'status'        => $status,
			'comment_saved' => true,
			'comment_id'    => $comment_id,
		) === $value->get_error_data();
}

/**
 * Prove that a failed mutation makes no confirmed-save claim.
 *
 * @param mixed $value Mutation result.
 * @return bool
 */
function comment_mutation_saved_marker_absent( $value ) {
	if ( ! $value instanceof WP_Error ) {
		return false;
	}

	$data = $value->get_error_data();
	return ! is_array( $data ) || ( ! array_key_exists( 'comment_saved', $data ) && ! array_key_exists( 'comment_id', $data ) );
}

/**
 * Return provider events without the separately asserted transaction controls.
 *
 * @return array<int, string> Ordered provider and hydration events.
 */
function comment_mutation_provider_events() {
	return array_values(
		array_filter(
			$GLOBALS['comment_mutation_events'],
			static function ( $event ) {
				return ! in_array( $event, array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true );
			}
		)
	);
}
function comment_mutation_seed() {
    $GLOBALS['comment_mutation_logged_in'] = true;
    $GLOBALS['comment_mutation_current_user'] = 7;
    $GLOBALS['comment_mutation_editor'] = false;
    $GLOBALS['comment_mutation_item_access'] = true;
    $GLOBALS['comment_mutation_item_edit'] = false;
    $GLOBALS['comment_mutation_access_calls'] = array();
    $GLOBALS['comment_mutation_lms_state'] = 'allow';
    $GLOBALS['comment_mutation_lms_actions'] = array();
    $GLOBALS['comment_mutation_activity_ids'] = array();
    $GLOBALS['comment_mutation_activity_criteria'] = array();
    $GLOBALS['comment_mutation_events'] = array();
    $GLOBALS['comment_mutation_activity_enabled'] = true;
    $GLOBALS['comment_mutation_notification_calls'] = array();
    $GLOBALS['comment_mutation_activity_payload'] = null;
    $GLOBALS['comment_mutation_activity_return'] = true;
    $GLOBALS['comment_mutation_notification_return'] = true;
    $GLOBALS['comment_mutation_activity_throw'] = false;
    $GLOBALS['comment_mutation_activity_delete_returns'] = array();
    $GLOBALS['comment_mutation_activity_delete_throw_id'] = 0;
	$GLOBALS['comment_mutation_activity_false_removed_ids'] = array();
    $GLOBALS['comment_mutation_notification_throw'] = false;
    $GLOBALS['wpdb']->items = array(
        41 => array( 'id' => 41, 'status' => 'publish', 'title' => 'Item 41', 'author_id' => 17, 'visibility' => 'public', 'lms_mode' => 0, 'extra_data' => '' ),
        42 => array( 'id' => 42, 'status' => 'publish', 'title' => 'Item 42', 'author_id' => 18, 'visibility' => 'public', 'lms_mode' => 0, 'extra_data' => '' ),
    );
    $GLOBALS['wpdb']->comments = array(
        9 => array(
            'id' => 9,
            'item_id' => 41,
            'user_id' => 7,
            'content' => 'Original',
            'type' => 'comment',
            'rating' => 0,
            'parent_id' => 0,
            'status' => 'approved',
            'date_created' => '2026-08-13 10:00:00',
        ),
        10 => array(
            'id' => 10,
            'item_id' => 41,
            'user_id' => 8,
            'content' => 'Another user',
            'type' => 'comment',
            'rating' => 0,
            'parent_id' => 0,
            'status' => 'approved',
            'date_created' => '2026-08-13 10:05:00',
        ),
    );
	$GLOBALS['wpdb']->activity_rows                         = array_fill_keys( array( 9, 11, 12, 13 ), true );
	$GLOBALS['wpdb']->suppress_errors                       = false;
    $GLOBALS['wpdb']->insert_id = 0;
    $GLOBALS['wpdb']->last_args = array();
    $GLOBALS['wpdb']->updates = array();
    $GLOBALS['wpdb']->deletes = array();
    $GLOBALS['wpdb']->inserts = array();
    $GLOBALS['wpdb']->delete_fail_ids = array();
    $GLOBALS['wpdb']->child_read_fail_parent_ids = array();
    $GLOBALS['wpdb']->last_error = '';
    $GLOBALS['wpdb']->row_reads = array();
    $GLOBALS['wpdb']->transaction_commands = array();
	$GLOBALS['wpdb']->postcommit                            = false;
	$GLOBALS['wpdb']->postcommit_hydration_fault            = '';
    $GLOBALS['wpdb']->fail_transaction_start = false;
    $GLOBALS['wpdb']->fail_transaction_commit = false;
    $GLOBALS['wpdb']->storage_engine = 'InnoDB';
    $GLOBALS['wpdb']->fail_storage_engine_read = false;
    $GLOBALS['wpdb']->row_read_fail_after = array();
	$GLOBALS['wpdb']->active                                = false;
	$GLOBALS['wpdb']->probe_unknown                         = false;
	$GLOBALS['wpdb']->fail_transaction_rollback             = false;
	$GLOBALS['wpdb']->engines                               = array();
	$GLOBALS['wpdb']->fault                                 = '';
	$GLOBALS['wpdb']->before_lock                           = null;
	$GLOBALS['wpdb']->locks                                 = array();
	$GLOBALS['wpdb']->provider_states                       = array();
	$GLOBALS['wpdb']->reset_comment_read_evidence();
    comment_mutation_reset_lms_adapter();
}

/**
 * Seed comment 9 with two direct replies and one grandchild.
 *
 * @return void
 */
function comment_mutation_seed_thread() {
    comment_mutation_seed();
    $GLOBALS['wpdb']->comments[11] = array(
        'id' => 11,
        'item_id' => 41,
        'user_id' => 8,
        'content' => 'Child reply',
        'type' => 'comment',
        'rating' => 0,
        'parent_id' => 9,
        'status' => 'approved',
        'date_created' => '2026-08-13 10:10:00',
    );
    $GLOBALS['wpdb']->comments[12] = array(
        'id' => 12,
        'item_id' => 41,
        'user_id' => 8,
        'content' => 'Second child reply',
        'type' => 'comment',
        'rating' => 0,
        'parent_id' => 9,
        'status' => 'approved',
        'date_created' => '2026-08-13 10:11:00',
    );
    $GLOBALS['wpdb']->comments[13] = array(
        'id' => 13,
        'item_id' => 41,
        'user_id' => 8,
        'content' => 'Grandchild reply',
        'type' => 'comment',
        'rating' => 0,
        'parent_id' => 11,
        'status' => 'approved',
        'date_created' => '2026-08-13 10:12:00',
    );
}

$GLOBALS['wpdb'] = new Comment_Mutation_WPDB();

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-directory-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-comments-controller.php';

comment_mutation_assert( class_exists( 'Free_Library_Comment_Events_Adapter' ), 'comment-mutation-direct-controller-load-provides-the-comment-events-adapter' );
$comment_mutation_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-comments-controller.php' );
comment_mutation_assert( 1 === substr_count( $comment_mutation_source, 'Free_Library_Comment_Events_Adapter::publish_comment_activity(' ), 'comment-mutation-activity-uses-the-dedicated-event-adapter' );
comment_mutation_assert( 1 === substr_count( $comment_mutation_source, 'Free_Library_Comment_Events_Adapter::notify_comment_item_owner(' ), 'comment-mutation-notification-uses-the-dedicated-event-adapter' );
comment_mutation_assert( 1 === substr_count( $comment_mutation_source, 'Free_Library_Comment_Events_Adapter::remove_deleted_comment_activity(' ), 'comment-mutation-deleted-activity-uses-the-distinct-cleanup-adapter' );
comment_mutation_assert( false === strpos( $comment_mutation_source, 'return bp_activity_add(' ), 'comment-mutation-controller-has-no-direct-activity-host-call' );
comment_mutation_assert( false === strpos( $comment_mutation_source, 'bp_activity_delete( array(' ), 'comment-mutation-controller-has-no-direct-deleted-activity-host-call' );
comment_mutation_assert( false === strpos( $comment_mutation_source, 'bp_notifications_add_notification( array(' ), 'comment-mutation-controller-has-no-direct-notification-host-call' );
$comment_mutation_create_start = strpos( $comment_mutation_source, 'private function announce_comment' );
$comment_mutation_create_end = strpos( $comment_mutation_source, 'public function get_comments', $comment_mutation_create_start );
$comment_mutation_create_source = false === $comment_mutation_create_start || false === $comment_mutation_create_end
    ? ''
    : substr( $comment_mutation_source, $comment_mutation_create_start, $comment_mutation_create_end - $comment_mutation_create_start );
comment_mutation_assert( false !== strpos( $comment_mutation_create_source, "function_exists( 'bp_activity_add' )" ), 'comment-mutation-create-retains-the-outer-activity-host-guard' );
comment_mutation_assert( false !== strpos( $comment_mutation_create_source, "function_exists( 'bp_core_get_userlink' )" ), 'comment-mutation-create-requires-the-actor host-in-the-outer-activity-guard' );
comment_mutation_assert( false !== strpos( $comment_mutation_create_source, '$this->notify_comment_owner( $comment_id );' ), 'comment-mutation-create-notifies-the-owner-on-every-host' );
$comment_mutation_delete_start = strpos( $comment_mutation_source, 'public function delete_comment' );
$comment_mutation_delete_end = strpos( $comment_mutation_source, 'private function notify_comment_owner', $comment_mutation_delete_start );
$comment_mutation_delete_source = false === $comment_mutation_delete_start || false === $comment_mutation_delete_end
    ? ''
    : substr( $comment_mutation_source, $comment_mutation_delete_start, $comment_mutation_delete_end - $comment_mutation_delete_start );

$comment_mutation_adapter_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-comment-events-adapter.php' );
comment_mutation_assert( 1 === substr_count( $comment_mutation_adapter_source, 'public static function remove_deleted_comment_activity(' ), 'comment-mutation-adapter-exposes-one-distinct-deleted-activity-operation' );
comment_mutation_assert( 1 === substr_count( $comment_mutation_adapter_source, 'public static function get_comment_activity_actor_link(' ), 'comment-mutation-adapter-exposes-one-distinct-comment-actor-link-operation' );
comment_mutation_assert( false !== strpos( $comment_mutation_source, 'Free_Library_Comment_Events_Adapter::get_comment_activity_actor_link(' ), 'comment-mutation-activity-resolves-the-actor-through-the-comment-adapter' );

$controller = new Free_Library_REST_Comments_Controller();
$controller->register_routes();

if ( '--no-notification-host' === ( $argv[1] ?? '' ) ) {
	comment_mutation_seed();
	$GLOBALS['comment_mutation_owner_email'] = true;
	$GLOBALS['comment_mutation_mail']        = array();
	$response = $controller->create_comment(
		new Comment_Mutation_Request(
			array(
				'item_id' => 41,
				'content' => 'No notification host',
			)
		)
	);
	comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'comment-mutation-no-notification-host-returns-create-success' );
	comment_mutation_assert( isset( $GLOBALS['wpdb']->comments[11] ) && false === $GLOBALS['wpdb']->active, 'comment-mutation-no-notification-host-keeps-committed-insert' );
	comment_mutation_assert( 1 === count( $GLOBALS['comment_mutation_mail'] ), 'comment-mutation-no-notification-host-emails-the-item-owner-once' );
	comment_mutation_assert( false !== strpos( (string) ( $GLOBALS['comment_mutation_mail'][0]['message'] ?? '' ), 'https://example.test/item/41' ), 'comment-mutation-no-notification-host-email-links-the-item' );
	echo 'Comment mutation no-notification-host regression passed (' . (int) $GLOBALS['comment_mutation_assertions'] . " assertions).\n";
	exit( 0 );
}
if ( '--partial-clock-host' === ( $argv[1] ?? '' ) ) {
	comment_mutation_seed();
	$response = $controller->create_comment(
		new Comment_Mutation_Request(
			array(
				'item_id' => 41,
				'content' => 'Partial clock host',
			)
		)
	);
	comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'comment-mutation-partial-clock-host-returns-create-success' );
	comment_mutation_assert( isset( $GLOBALS['wpdb']->comments[11] ) && false === $GLOBALS['wpdb']->active, 'comment-mutation-partial-clock-host-keeps-committed-insert' );
	comment_mutation_assert( array( 'ACTIVITY_ADD:11' ) === comment_mutation_provider_events(), 'comment-mutation-partial-clock-host-keeps-activity-and-response-hydration' );
	comment_mutation_assert( array() === $GLOBALS['comment_mutation_notification_calls'], 'comment-mutation-partial-clock-host-skips-unavailable-notification' );
	echo 'Comment mutation partial clock-host regression passed (' . (int) $GLOBALS['comment_mutation_assertions'] . " assertions).\n";
	exit( 0 );
}
if ( '--partial-actor-host' === ( $argv[1] ?? '' ) ) {
    comment_mutation_seed();
    $GLOBALS['comment_mutation_partial_actor_host'] = true;
    $response = $controller->create_comment( new Comment_Mutation_Request( array( 'item_id' => 41, 'content' => 'Partial actor host' ) ) );
    comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'comment-mutation-partial-actor-host-returns-create-success' );
    comment_mutation_assert( isset( $GLOBALS['wpdb']->comments[11] ), 'comment-mutation-partial-actor-host-keeps-durable-insert' );
    comment_mutation_assert( false === in_array( 'ACTIVITY_ADD:11', $GLOBALS['comment_mutation_events'], true ), 'comment-mutation-partial-actor-host-does-not-publish-activity' );
	comment_mutation_assert( array( 'NOTIFICATION', 'HYDRATION' ) === comment_mutation_provider_events(), 'comment-mutation-partial-actor-host-notifies-before-hydration' );
    echo 'Comment mutation partial actor-host regression passed (' . (int) $GLOBALS['comment_mutation_assertions'] . " assertions).\n";
    exit( 0 );
}
$expected_routes = array(
    array( '/comments', WP_REST_Server::READABLE, 'get_comments', 'check_list_permission' ),
    array( '/comments', WP_REST_Server::CREATABLE, 'create_comment', 'check_item_comment_permission' ),
    array( '/comments/(?P<id>[\d]+)', WP_REST_Server::EDITABLE, 'update_comment', 'check_comment_permissions' ),
    array( '/comments/(?P<id>[\d]+)', WP_REST_Server::DELETABLE, 'delete_comment', 'check_comment_permissions' ),
    array( '/comments/(?P<id>[\d]+)/approve', WP_REST_Server::CREATABLE, 'approve_comment', 'check_approval_permission' ),
);
$actual_routes = array_map( static function( $route ) {
    return array( $route['route'], $route['method'], $route['callback'], $route['permission'] );
}, $GLOBALS['comment_mutation_routes'] );
comment_mutation_assert( $expected_routes === $actual_routes, 'comment-mutation-registers-the-exact-five-route-handlers' );

comment_mutation_seed();
$GLOBALS['comment_mutation_logged_in'] = false;
$request = new Comment_Mutation_Request( array( 'id' => 9 ) );
$permission = $controller->check_comment_permissions( $request );
comment_mutation_assert( comment_mutation_error_is( $permission, 'rest_not_logged_in', 401 ), 'comment-mutation-requires-authentication' );

comment_mutation_seed();
$permission = $controller->check_comment_permissions( new Comment_Mutation_Request( array( 'id' => 999 ) ) );
comment_mutation_assert( comment_mutation_error_is( $permission, 'rest_not_found', 404 ), 'comment-mutation-does-not-enumerate-missing-comments' );

comment_mutation_seed();
$GLOBALS['wpdb']->row_read_fail_after['items:41'] = 0;
$permission = $controller->check_item_read_permission( new Comment_Mutation_Request( array( 'item_id' => 41 ) ) );
comment_mutation_assert( comment_mutation_error_is( $permission, 'db_error', 500 ), 'comment-mutation-item-permission-db-failure-is-generic' );
comment_mutation_assert( array() === $GLOBALS['comment_mutation_access_calls'], 'comment-mutation-item-permission-db-failure-precedes-policy' );

comment_mutation_seed();
$GLOBALS['wpdb']->row_read_fail_after['comments:9'] = 0;
$permission = $controller->check_comment_permissions( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( comment_mutation_error_is( $permission, 'db_error', 500 ), 'comment-mutation-comment-permission-db-failure-is-generic' );

comment_mutation_seed();
$GLOBALS['wpdb']->row_read_fail_after['comments:9'] = 0;
$request = new Comment_Mutation_Request( array( 'id' => 9, 'content' => 'Changed' ) );
$response = $controller->update_comment( $request );
comment_mutation_assert( comment_mutation_error_is( $response, 'db_error', 500 ) && array() === $GLOBALS['wpdb']->updates, 'comment-mutation-comment-permission-db-failure-precedes-update' );

comment_mutation_seed();
$request = new Comment_Mutation_Request( array( 'id' => 10, 'content' => 'Changed' ) );
$permission = $controller->check_comment_permissions( $request );
comment_mutation_assert( comment_mutation_error_is( $permission, 'rest_not_found', 404 ), 'comment-mutation-does-not-enumerate-another-users-comment' );
comment_mutation_assert( comment_mutation_saved_marker_absent( $permission ), 'comment-mutation-denied-owner-permission-has-no-saved-marker' );
comment_mutation_assert( array() === $GLOBALS['comment_mutation_access_calls'], 'comment-mutation-rejects-non-owner-before-item-policy' );
$response = $controller->update_comment( $request );
comment_mutation_assert( comment_mutation_error_is( $response, 'rest_not_found', 404 ) && array() === $GLOBALS['wpdb']->updates, 'comment-mutation-callback-rechecks-non-owner-without-writing' );
comment_mutation_assert( comment_mutation_saved_marker_absent( $response ), 'comment-mutation-denied-owner-update-has-no-saved-marker' );

comment_mutation_seed();
$GLOBALS['comment_mutation_item_access'] = false;
$request = new Comment_Mutation_Request( array( 'id' => 9, 'content' => 'Changed' ) );
$permission = $controller->check_comment_permissions( $request );
comment_mutation_assert( comment_mutation_error_is( $permission, 'rest_not_found', 404 ), 'comment-mutation-owner-must-retain-item-access' );
$response = $controller->update_comment( $request );
comment_mutation_assert( comment_mutation_error_is( $response, 'rest_not_found', 404 ) && array() === $GLOBALS['wpdb']->updates, 'comment-mutation-direct-update-fails-closed-after-item-access-revocation' );
comment_mutation_assert( array() === $GLOBALS['comment_mutation_access_calls'], 'comment-mutation-policy-rechecks-do-not retain request diagnostics' );

foreach ( array( 'deny', 'unready' ) as $lms_state ) {
    comment_mutation_seed();
    $GLOBALS['wpdb']->items[41]['lms_mode'] = 1;
    $GLOBALS['wpdb']->items[41]['extra_data'] = array(
        'lms_course_id' => 99,
        'lms_sync_mode' => 'owned',
    );
    $GLOBALS['comment_mutation_lms_state'] = $lms_state;
    comment_mutation_reset_lms_adapter();
    $permission = $controller->check_comment_permissions( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
    comment_mutation_assert( comment_mutation_error_is( $permission, 'rest_not_found', 404 ), 'comment-mutation-' . $lms_state . '-lms-authority-remains-a-generic-not-found' );
    comment_mutation_assert( 0 === count( $GLOBALS['comment_mutation_access_calls'] ), 'comment-mutation-' . $lms_state . '-lms-policy-stays-on-the-lms-first-path' );
    comment_mutation_assert( 'deny' === $lms_state
        ? array( array( 99, 'overview', 7 ) ) === $GLOBALS['comment_mutation_lms_actions']
        : array() === $GLOBALS['comment_mutation_lms_actions'], 'comment-mutation-' . $lms_state . '-lms-authority-parity' );

    $response = $controller->update_comment( new Comment_Mutation_Request( array( 'id' => 9, 'content' => 'Denied LMS update' ) ) );
    comment_mutation_assert( comment_mutation_error_is( $response, 'rest_not_found', 404 ) && array() === $GLOBALS['wpdb']->updates, 'comment-mutation-' . $lms_state . '-lms-denial-precedes-update' );
}

comment_mutation_seed();
$GLOBALS['wpdb']->items[41]['lms_mode'] = 1;
$GLOBALS['wpdb']->items[41]['extra_data'] = array(
    'lms_course_id' => 99,
    'lms_sync_mode' => 'owned',
);
$GLOBALS['comment_mutation_lms_state'] = 'allow';
$GLOBALS['comment_mutation_item_access'] = false;
comment_mutation_reset_lms_adapter();
$response = $controller->update_comment( new Comment_Mutation_Request( array( 'id' => 9, 'content' => 'LMS-authorized update' ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'comment-mutation-lms-authority-allow-retains-update' );
comment_mutation_assert( 0 === count( $GLOBALS['comment_mutation_access_calls'] ) && 1 === count( $GLOBALS['wpdb']->updates ), 'comment-mutation-lms-authority-allow-permits-one-lms-first-policy-evaluation-and-write' );
comment_mutation_assert( array( array( 99, 'overview', 7 ), array( 99, 'overview', 7 ) ) === $GLOBALS['comment_mutation_lms_actions'], 'comment-mutation-lms-authority-allow-uses-item-overview' );

comment_mutation_seed();
$GLOBALS['comment_mutation_editor'] = true;
$GLOBALS['comment_mutation_item_access'] = false;
$permission = $controller->check_comment_permissions( new Comment_Mutation_Request( array( 'id' => 10 ) ) );
comment_mutation_assert( true === $permission, 'comment-mutation-editor-retains-the-legacy-editor-policy-shortcut' );

comment_mutation_seed();
$request = new Comment_Mutation_Request( array( 'id' => 9, 'content' => ' Updated ', 'share_token' => 'item-secret' ) );
$response = $controller->update_comment( $request );
comment_mutation_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'comment-mutation-authorized-owner-retains-update-response' );
comment_mutation_assert( 'Updated' === $GLOBALS['wpdb']->comments[9]['content'] && 1 === count( $GLOBALS['wpdb']->updates ), 'comment-mutation-authorized-update-persists-sanitized-content' );
comment_mutation_assert( 'item-secret' === $GLOBALS['comment_mutation_access_calls'][0]['share_token'], 'comment-mutation-preserves-established-item-share-token-input' );

comment_mutation_seed();
$GLOBALS['wpdb']->comments[9]['status'] = 'pending';
$request = new Comment_Mutation_Request( array( 'item_id' => 41, 'parent_id' => 9, 'content' => 'Reply' ) );
$response = $controller->create_comment( $request );
comment_mutation_assert( comment_mutation_error_is( $response, 'invalid_comment_parent', 400 ), 'comment-mutation-rejects-replies-to-unapproved-parents' );
comment_mutation_assert( array() === $GLOBALS['wpdb']->inserts, 'comment-mutation-unapproved-parent-rejection-precedes-insert' );

comment_mutation_seed();
$GLOBALS['wpdb']->row_read_fail_after['comments:9'] = 0;
$request = new Comment_Mutation_Request( array( 'item_id' => 41, 'parent_id' => 9, 'content' => 'Reply' ) );
$response = $controller->create_comment( $request );
comment_mutation_assert( comment_mutation_error_is( $response, 'db_error', 500 ), 'comment-mutation-parent-read-db-failure-is-generic' );
comment_mutation_assert( array() === $GLOBALS['wpdb']->inserts, 'comment-mutation-parent-read-db-failure-precedes-insert' );

comment_mutation_seed();
$request = new Comment_Mutation_Request( array( 'item_id' => 41, 'parent_id' => 999, 'content' => 'Reply' ) );
$response = $controller->create_comment( $request );
comment_mutation_assert( comment_mutation_error_is( $response, 'invalid_comment_parent', 400 ) && array() === $GLOBALS['wpdb']->inserts, 'comment-mutation-clean-missing-parent-retains-rejection' );

comment_mutation_seed();
$GLOBALS['wpdb']->comments[9]['parent_id'] = 10;
$GLOBALS['wpdb']->comments[10]['parent_id'] = 9;
$request = new Comment_Mutation_Request( array( 'item_id' => 41, 'parent_id' => 9, 'content' => 'Reply' ) );
$response = $controller->create_comment( $request );
comment_mutation_assert( comment_mutation_error_is( $response, 'invalid_comment_parent', 409 ) && array() === $GLOBALS['wpdb']->inserts, 'comment-mutation-clean-circular-parent-retains-rejection' );

comment_mutation_seed();
$parent_id = 100;
for ( $depth = 0; $depth < 52; $depth++ ) {
    $GLOBALS['wpdb']->comments[ $parent_id ] = array(
        'id' => $parent_id,
        'item_id' => 41,
        'user_id' => 8,
        'content' => 'Deep parent',
        'type' => 'comment',
        'rating' => 0,
        'parent_id' => $depth > 0 ? $parent_id - 1 : 0,
        'status' => 'approved',
        'date_created' => '2026-08-13 10:10:00',
    );
    $parent_id++;
}
$request = new Comment_Mutation_Request( array( 'item_id' => 41, 'parent_id' => 151, 'content' => 'Reply' ) );
$response = $controller->create_comment( $request );
comment_mutation_assert( comment_mutation_error_is( $response, 'comment_depth_limit', 409 ) && array() === $GLOBALS['wpdb']->inserts, 'comment-mutation-clean-deep-parent-retains-depth-limit' );

comment_mutation_seed();
$GLOBALS['wpdb']->comments[9]['item_id'] = 42;
$request = new Comment_Mutation_Request( array( 'item_id' => 41, 'parent_id' => 9, 'content' => 'Reply' ) );
$response = $controller->create_comment( $request );
comment_mutation_assert( comment_mutation_error_is( $response, 'invalid_comment_parent', 400 ) && array() === $GLOBALS['wpdb']->inserts, 'comment-mutation-rejects-cross-item-parent-before-insert' );

comment_mutation_seed();
$request = new Comment_Mutation_Request( array( 'item_id' => 41, 'parent_id' => 9, 'content' => ' Reply ' ) );
$response = $controller->create_comment( $request );
comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'comment-mutation-authorized-approved-reply-retains-create-response' );
comment_mutation_assert( 9 === (int) $GLOBALS['wpdb']->inserts[0]['parent_id'] && 'Reply' === $GLOBALS['wpdb']->inserts[0]['content'], 'comment-mutation-approved-reply-persists-normalized-parent-and-content' );
comment_mutation_assert( array( 'ACTIVITY_ADD:11' ) === comment_mutation_provider_events(), 'comment-mutation-ordinary-comment-publishes-one-activity-event' );
comment_mutation_assert( array(
    'user_id'           => 7,
    'component'         => FREE_LIBRARY_PREFIX,
    'type'              => 'new_library_comment',
    'action'            => 'User 7 commented on <a href="https://example.test/item/41">Item 41</a> in the library',
    'content'           => '[free-library-comment-activity-card comment_id="11"]',
    'primary_link'      => 'https://example.test/item/41#comment-11',
    'item_id'           => 41,
    'secondary_item_id' => 11,
) === $GLOBALS['comment_mutation_activity_payload'], 'comment-mutation-ordinary-comment-preserves-exact-activity-payload' );
comment_mutation_assert( array(
    'user_id'           => 17,
    'item_id'            => 11,
    'secondary_item_id'  => 41,
    'component_name'     => FREE_LIBRARY_PREFIX,
    'component_action'   => 'new_library_comment_rating',
    'date_notified'      => '2026-08-13 12:00:00',
    'is_new'             => 1,
) === $GLOBALS['comment_mutation_notification_calls'][0], 'comment-mutation-ordinary-comment-preserves-exact-notification-payload' );

// JSON request content is not slashed: literal backslashes must survive the write.
comment_mutation_seed();
$backslash_content = 'Path C:\\temp and regex \\d+';
$response = $controller->create_comment( new Comment_Mutation_Request( array( 'item_id' => 41, 'content' => $backslash_content ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'comment-mutation-backslash-content-retains-create-response' );
comment_mutation_assert( $backslash_content === $GLOBALS['wpdb']->comments[11]['content'], 'comment-mutation-backslash-content-round-trips-through-create' );

comment_mutation_seed();
$backslash_content = 'Updated C:\\temp';
$response = $controller->update_comment( new Comment_Mutation_Request( array( 'id' => 9, 'content' => $backslash_content ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 200 === $response->status && $backslash_content === $GLOBALS['wpdb']->comments[9]['content'], 'comment-mutation-backslash-content-round-trips-through-update' );

// Stored content is the source of truth: the read projection must not strip again.
comment_mutation_seed();
$stored_content = 'Stored \\\\ path and \\d';
$GLOBALS['wpdb']->comments[9]['content'] = $stored_content;
$formatted = Free_Library_Comment_Read_Service::format_one( $GLOBALS['wpdb']->comments[9] );
comment_mutation_assert( '<p>' . $stored_content . '</p>' === $formatted['content'], 'comment-mutation-stored-backslashes-are-not-stripped-on-read' );

comment_mutation_seed();
$response = $controller->create_comment( new Comment_Mutation_Request( array( 'item_id' => 41, 'content' => str_repeat( 'a', 65536 ) ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'comment_content_too_long', 400 ), 'comment-mutation-oversized-create-is-a-finite-400' );
comment_mutation_assert( array() === $GLOBALS['wpdb']->transaction_commands && array() === $GLOBALS['wpdb']->inserts, 'comment-mutation-oversized-create-precedes-owned-work' );

comment_mutation_seed();
$response = $controller->create_comment( new Comment_Mutation_Request( array( 'item_id' => 41, 'content' => str_repeat( 'a', 65535 ) ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'comment-mutation-maximum-create-content-is-accepted' );

comment_mutation_seed();
$response = $controller->update_comment( new Comment_Mutation_Request( array( 'id' => 9, 'content' => str_repeat( 'a', 65536 ) ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'comment_content_too_long', 400 ), 'comment-mutation-oversized-update-is-a-finite-400' );
comment_mutation_assert( array() === $GLOBALS['wpdb']->transaction_commands && array() === $GLOBALS['wpdb']->updates, 'comment-mutation-oversized-update-precedes-owned-work' );

comment_mutation_seed();
$response = $controller->create_comment( new Comment_Mutation_Request( array( 'item_id' => 41, 'type' => 'review', 'rating' => 5, 'content' => 'Review' ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'comment-mutation-review-retains-create-response' );
comment_mutation_assert( array( 'ACTIVITY_ADD:11' ) === comment_mutation_provider_events(), 'comment-mutation-review-publishes-one-activity-event' );
comment_mutation_assert( 'new_library_review' === $GLOBALS['comment_mutation_activity_payload']['type'] && 'User 7 reviewed <a href="https://example.test/item/41">Item 41</a> in the library' === $GLOBALS['comment_mutation_activity_payload']['action'], 'comment-mutation-review-preserves-review-activity-payload' );
comment_mutation_assert( array(
    'user_id'           => 17,
    'item_id'           => 11,
    'secondary_item_id' => 41,
    'component_name'    => FREE_LIBRARY_PREFIX,
    'component_action'  => 'new_library_comment_rating',
    'date_notified'     => '2026-08-13 12:00:00',
    'is_new'            => 1,
) === $GLOBALS['comment_mutation_notification_calls'][0], 'comment-mutation-review-preserves-exact-owner-notification-payload' );

comment_mutation_seed();
$GLOBALS['comment_mutation_current_user'] = 17;
$response = $controller->create_comment( new Comment_Mutation_Request( array( 'item_id' => 41, 'content' => 'Owner comment' ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'comment-mutation-owner-comment-retains-create-response' );
comment_mutation_assert( array( 'ACTIVITY_ADD:11' ) === comment_mutation_provider_events() && 0 === count( $GLOBALS['comment_mutation_notification_calls'] ), 'comment-mutation-owner-comment-suppresses-notification-but-keeps-activity' );

comment_mutation_seed();
$GLOBALS['comment_mutation_activity_enabled'] = false;
$response = $controller->create_comment( new Comment_Mutation_Request( array( 'item_id' => 41, 'content' => 'Private activity' ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'comment-mutation-public-activity-denial-retains-create-response' );
comment_mutation_assert( array() === comment_mutation_provider_events() && 1 === count( $GLOBALS['comment_mutation_notification_calls'] ), 'comment-mutation-public-activity-denial-suppresses-activity-but-keeps-notification' );

comment_mutation_seed();
$GLOBALS['comment_mutation_activity_return'] = false;
$GLOBALS['comment_mutation_notification_return'] = false;
$response = $controller->create_comment( new Comment_Mutation_Request( array( 'item_id' => 41, 'content' => 'False event results' ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status && isset( $GLOBALS['wpdb']->comments[11] ), 'comment-mutation-false-event-results-do-not-fail-create' );
comment_mutation_assert( array( 'ACTIVITY_ADD:11' ) === comment_mutation_provider_events() && 1 === count( $GLOBALS['comment_mutation_notification_calls'] ), 'comment-mutation-false-event-results-are-ignored-after-invocation' );

comment_mutation_seed();
$GLOBALS['comment_mutation_activity_throw'] = true;
$activity_exception = null;
try {
	$response = $controller->create_comment(
		new Comment_Mutation_Request(
			array(
				'item_id' => 41,
				'content' => 'Activity exception',
			)
		)
	);
} catch ( RuntimeException $exception ) {
    $activity_exception = $exception;
}
comment_mutation_assert(
	null === $activity_exception && $response instanceof WP_REST_Response && 201 === $response->status,
	'comment-mutation-activity-exception-preserves-primary-create-success'
);
comment_mutation_assert( isset( $GLOBALS['wpdb']->comments[11] ) && false === $GLOBALS['wpdb']->active && 1 === count( $GLOBALS['comment_mutation_notification_calls'] ), 'comment-mutation-activity-exception-keeps-committed-insert-and-independent-notification' );

comment_mutation_seed();
$GLOBALS['comment_mutation_notification_throw'] = true;
$notification_exception = null;
try {
	$response = $controller->create_comment(
		new Comment_Mutation_Request(
			array(
				'item_id' => 41,
				'content' => 'Notification exception',
			)
		)
	);
} catch ( RuntimeException $exception ) {
    $notification_exception = $exception;
}
comment_mutation_assert(
	null === $notification_exception && $response instanceof WP_REST_Response && 201 === $response->status,
	'comment-mutation-notification-exception-preserves-primary-create-success'
);
comment_mutation_assert( isset( $GLOBALS['wpdb']->comments[11] ) && false === $GLOBALS['wpdb']->active && array( 'ACTIVITY_ADD:11' ) === comment_mutation_provider_events(), 'comment-mutation-notification-exception-keeps-activity-and-committed-insert' );

comment_mutation_seed();
$GLOBALS['comment_mutation_notification_throw'] = new Error( 'private notification host failure' );

$response = $controller->create_comment(
	new Comment_Mutation_Request(
		array(
			'item_id' => 41,
			'content' => 'Notification Error',
		)
	)
);
comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'comment-mutation-notification-error-is-contained' );
comment_mutation_assert( 11 === (int) $response->data['id'] && isset( $GLOBALS['wpdb']->comments[11] ) && false === $GLOBALS['wpdb']->active, 'comment-mutation-notification-error-retains-hydrated-committed-identity' );
comment_mutation_assert( array( 'ACTIVITY_ADD:11' ) === comment_mutation_provider_events() && 1 === count( $GLOBALS['comment_mutation_notification_calls'] ), 'comment-mutation-notification-error-keeps-independent-activity-and-one-attempt' );

comment_mutation_seed();
$GLOBALS['wpdb']->row_read_fail_after['comments:11'] = 1;
$response = $controller->create_comment( new Comment_Mutation_Request( array( 'item_id' => 41, 'content' => 'Activity lookup failure' ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'comment-mutation-activity-lookup-failure-keeps-create-success' );
comment_mutation_assert( 1 === count( $GLOBALS['comment_mutation_notification_calls'] ), 'comment-mutation-activity-lookup-failure-keeps-notification-best-effort' );

comment_mutation_seed();
$GLOBALS['wpdb']->row_read_fail_after['comments:11'] = 2;
$response = $controller->create_comment( new Comment_Mutation_Request( array( 'item_id' => 41, 'content' => 'Notification lookup failure' ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 201 === $response->status, 'comment-mutation-notification-lookup-failure-keeps-create-success' );
comment_mutation_assert( 1 === count( comment_mutation_provider_events() ) && 0 === count( $GLOBALS['comment_mutation_notification_calls'] ), 'comment-mutation-notification-lookup-failure-is-suppressed-after-activity' );

comment_mutation_seed();
$GLOBALS['wpdb']->postcommit_hydration_fault = 'database_error';

$response = $controller->create_comment(
	new Comment_Mutation_Request(
		array(
			'item_id' => 41,
			'content' => 'Saved but unreadable',
		)
	)
);
comment_mutation_assert( comment_mutation_saved_error_is( $response, 'db_error', 'Could not load the comment.', 500, 11 ), 'comment-mutation-create-data-read-failure-reports-the-saved-identity' );
comment_mutation_assert( 11 === (int) $GLOBALS['wpdb']->comments[11]['id'] && 'Saved but unreadable' === $GLOBALS['wpdb']->comments[11]['content'] && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->transaction_commands, 'comment-mutation-create-data-read-failure-keeps-committed-insert-without-rollback' );

comment_mutation_seed();
$GLOBALS['wpdb']->postcommit_hydration_fault = 'missing';

$response = $controller->create_comment(
	new Comment_Mutation_Request(
		array(
			'item_id' => 41,
			'content' => 'Saved response row missing',
		)
	)
);
comment_mutation_assert( comment_mutation_saved_error_is( $response, 'db_error', 'Could not load the saved comment.', 500, 11 ), 'comment-mutation-create-missing-response-row-reports-the-saved-identity' );
comment_mutation_assert( 11 === (int) $GLOBALS['wpdb']->comments[11]['id'] && 'Saved response row missing' === $GLOBALS['wpdb']->comments[11]['content'] && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->transaction_commands, 'comment-mutation-create-missing-response-row-keeps-committed-insert' );

comment_mutation_seed();
$GLOBALS['wpdb']->postcommit_hydration_fault = 'missing';

$response = $controller->update_comment(
	new Comment_Mutation_Request(
		array(
			'id'      => 9,
			'content' => 'Saved update response row missing',
		)
	)
);
comment_mutation_assert( comment_mutation_saved_error_is( $response, 'not_found', 'Comment not found.', 404, 9 ), 'comment-mutation-update-missing-response-row-retains-not-found-with-saved-identity' );
comment_mutation_assert( 'Saved update response row missing' === $GLOBALS['wpdb']->comments[9]['content'] && 1 === count( $GLOBALS['wpdb']->updates ) && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->transaction_commands, 'comment-mutation-update-missing-response-row-keeps-committed-update' );

comment_mutation_seed();
$GLOBALS['wpdb']->postcommit_hydration_fault = new RuntimeException( 'private response RuntimeException' );

$response = $controller->create_comment(
	new Comment_Mutation_Request(
		array(
			'item_id' => 41,
			'content' => 'Saved response RuntimeException',
		)
	)
);
comment_mutation_assert( comment_mutation_saved_error_is( $response, 'db_error', 'Could not load the comment.', 500, 11 ), 'comment-mutation-create-response-runtime-exception-is-finite' );
comment_mutation_assert( 11 === (int) $GLOBALS['wpdb']->comments[11]['id'] && 'Saved response RuntimeException' === $GLOBALS['wpdb']->comments[11]['content'] && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->transaction_commands, 'comment-mutation-create-response-runtime-exception-keeps-commit-without-rollback' );

comment_mutation_seed();
$GLOBALS['wpdb']->postcommit_hydration_fault = new Error( 'private response Error' );

$response = $controller->update_comment(
	new Comment_Mutation_Request(
		array(
			'id'      => 9,
			'content' => 'Saved response Error',
		)
	)
);
comment_mutation_assert( comment_mutation_saved_error_is( $response, 'db_error', 'Could not load the comment.', 500, 9 ), 'comment-mutation-update-response-error-is-finite' );
comment_mutation_assert( 'Saved response Error' === $GLOBALS['wpdb']->comments[9]['content'] && 1 === count( $GLOBALS['wpdb']->updates ) && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->transaction_commands, 'comment-mutation-update-response-error-keeps-commit-without-rollback' );

foreach ( array( 'create', 'update' ) as $operation ) {
	foreach ( array( 'false', 'empty_array', 'malformed', 'unknown_diagnostic', 'last_error_nonstring', 'last_error_missing', 'driver_replaced' ) as $fault ) {
		comment_mutation_seed();
		$db                             = $GLOBALS['wpdb'];
		$comment_id                     = 'create' === $operation ? 11 : 9;
		$content                        = 'Committed ' . $operation . ' after ' . $fault;
		$db->postcommit_hydration_fault = $fault;
		if ( 'create' === $operation ) {
			$response = $controller->create_comment(
				new Comment_Mutation_Request(
					array(
						'item_id' => 41,
						'content' => $content,
					)
				)
			);
		} else {
			$response = $controller->update_comment(
				new Comment_Mutation_Request(
					array(
						'id'      => 9,
						'content' => $content,
					)
				)
			);
		}
		if ( 'driver_replaced' === $fault ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the captured fake driver after the injected drift.
			$GLOBALS['wpdb'] = $db;
		}
		$persisted = $db->comments[ $comment_id ] ?? array();
		$read      = $db->single_comment_reads[0] ?? array();
		comment_mutation_assert(
			comment_mutation_saved_error_is( $response, 'db_error', 'Could not load the comment.', 500, $comment_id ),
			'comment-mutation-postcommit-' . $operation . '-' . $fault . '-retains-committed-identity'
		);
		comment_mutation_assert(
			hash_equals( (string) ( $persisted['content'] ?? '' ), $content )
			&& array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $db->transaction_commands
			&& 1 === count( $db->single_comment_reads )
			&& ARRAY_A === ( $read['output'] ?? null )
			&& array( $comment_id ) === ( $read['args'] ?? null )
			&& false === ( $read['active'] ?? true )
			&& true === ( $read['postcommit'] ?? false ),
			'comment-mutation-postcommit-' . $operation . '-' . $fault . '-keeps-commit-without-retry-or-rollback'
		);
		comment_mutation_assert(
			'create' === $operation ? 1 === count( $db->inserts ) : 1 === count( $db->updates ),
			'comment-mutation-postcommit-' . $operation . '-' . $fault . '-performs-one-write'
		);
		comment_mutation_assert(
			array() === $db->projection_calls,
			'comment-mutation-postcommit-' . $operation . '-' . $fault . '-rejects-row-before-projection'
		);
	}
}

comment_mutation_seed();
$GLOBALS['wpdb']->comments[9]['id']        = '9';
$GLOBALS['wpdb']->comments[9]['item_id']   = '41';
$GLOBALS['wpdb']->comments[9]['user_id']   = '7';
$GLOBALS['wpdb']->comments[9]['parent_id'] = '0';

$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'comment-mutation-authorized-owner-retains-delete-response' );
comment_mutation_assert(
	$response instanceof WP_REST_Response
	&& array() === array_diff(
		array( 'id', 'item_id', 'user_id', 'parent_id', 'content', 'type', 'rating', 'status', 'date_created', 'author_name', 'author_avatar_url', 'date_formatted', 'children', 'message' ),
		array_keys( $response->data )
	),
	'comment-mutation-delete-retains-the-existing-response-field-shape'
);
comment_mutation_assert(
	array( '9', '41', '7', '0' ) === array( $response->data['id'], $response->data['item_id'], $response->data['user_id'], $response->data['parent_id'] ),
	'comment-mutation-delete-response-retains-the-cached-comment-identity'
);
comment_mutation_assert(
	1 === count( $GLOBALS['wpdb']->single_comment_reads )
	&& 9 === $GLOBALS['wpdb']->single_comment_reads[0]['id']
	&& ARRAY_A === $GLOBALS['wpdb']->single_comment_reads[0]['output']
	&& array( 9 ) === $GLOBALS['wpdb']->single_comment_reads[0]['args']
	&& false === $GLOBALS['wpdb']->single_comment_reads[0]['active']
	&& false === $GLOBALS['wpdb']->single_comment_reads[0]['postcommit']
	&& array() === $GLOBALS['wpdb']->single_comment_reads[0]['commands'],
	'comment-mutation-delete-formats-the-single-native-preflight-row-without-rereading'
);
comment_mutation_assert( array( 9 ) === $GLOBALS['wpdb']->deletes && ! isset( $GLOBALS['wpdb']->comments[9] ), 'comment-mutation-authorized-delete-removes-the-comment' );
comment_mutation_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->transaction_commands, 'comment-mutation-authorized-delete-commits-atomically' );
comment_mutation_assert( array( 9 ) === $GLOBALS['comment_mutation_activity_ids'] && array_search( 'COMMIT AND NO CHAIN NO RELEASE', $GLOBALS['comment_mutation_events'], true ) < array_search( 'ACTIVITY:9', $GLOBALS['comment_mutation_events'], true ), 'comment-mutation-activity-cleanup-runs-only-after-commit' );
comment_mutation_assert( array(
    array(
        'component' => FREE_LIBRARY_PREFIX,
        'secondary_item_id' => 9,
    ),
) === $GLOBALS['comment_mutation_activity_criteria'], 'comment-mutation-authorized-delete-forwards-exact-host-criteria' );
comment_mutation_assert(
	array(
		array(
			'query' => 'START TRANSACTION',
			'calls' => 0,
		),
		array(
			'query' => 'COMMIT AND NO CHAIN NO RELEASE',
			'calls' => 0,
		),
	) === $GLOBALS['wpdb']->projection_control_snapshots
	&& array(
		array(
			'id'     => 9,
			'calls'  => 0,
			'active' => true,
		),
	) === $GLOBALS['wpdb']->projection_delete_snapshots
	&& 1 === count( $GLOBALS['wpdb']->provider_states )
	&& 0 === $GLOBALS['wpdb']->provider_states[0]['projection_calls'],
	'comment-mutation-delete-defers-all-projection-callbacks-through-commit-and-activity-cleanup'
);
$projection_calls_after_cleanup = 4 === count( $GLOBALS['wpdb']->projection_calls )
	&& array( 'author', 'avatar', 'date', 'content' ) === array_column( $GLOBALS['wpdb']->projection_calls, 'name' );
foreach ( $GLOBALS['wpdb']->projection_calls as $projection_call ) {
	$projection_calls_after_cleanup = $projection_calls_after_cleanup
		&& false === $projection_call['active']
		&& true === $projection_call['postcommit']
		&& array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $projection_call['commands']
		&& in_array( 'ACTIVITY:9', $projection_call['events'], true )
		&& ! in_array( 9, $projection_call['activity_rows'], true );
}
comment_mutation_assert( $projection_calls_after_cleanup, 'comment-mutation-delete-formats-the-cached-row-only-after-commit-and-cleanup' );

comment_mutation_seed();
$GLOBALS['wpdb']->projection_throw = 'content';

$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert(
	comment_mutation_error_is( $response, 'comment_response_unavailable', 500 )
	&& array(
		'status'           => 500,
		'comments_deleted' => true,
		'comment_id'       => 9,
	) === $response->get_error_data()
	&& false === strpos( $response->get_error_message(), 'private response projection exception' ),
	'comment-mutation-delete-projection-exception-returns-only-the-deletion-completion-envelope'
);
comment_mutation_assert(
	! isset( $GLOBALS['wpdb']->comments[9] )
	&& array( 9 ) === $GLOBALS['wpdb']->deletes
	&& array( 9 ) === $GLOBALS['comment_mutation_activity_ids']
	&& 1 === count( $GLOBALS['wpdb']->single_comment_reads )
	&& array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->transaction_commands,
	'comment-mutation-delete-projection-exception-keeps-the-committed-delete-without-retry-or-control'
);
$projection_calls_after_cleanup = 4 === count( $GLOBALS['wpdb']->projection_calls )
	&& array( 'author', 'avatar', 'date', 'content' ) === array_column( $GLOBALS['wpdb']->projection_calls, 'name' );
foreach ( $GLOBALS['wpdb']->projection_calls as $projection_call ) {
	$projection_calls_after_cleanup = $projection_calls_after_cleanup
		&& false === $projection_call['active']
		&& true === $projection_call['postcommit']
		&& in_array( 'ACTIVITY:9', $projection_call['events'], true )
		&& ! in_array( 9, $projection_call['activity_rows'], true );
}
comment_mutation_assert( $projection_calls_after_cleanup, 'comment-mutation-delete-projection-exception-occurs-after-activity-cleanup' );

comment_mutation_seed_thread();
$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 200 === $response->status, 'comment-mutation-delete-with-replies-retains-response' );
comment_mutation_assert( 'removed' === ( $response instanceof WP_REST_Response ? ( $response->data['status'] ?? null ) : null ), 'comment-mutation-delete-with-replies-response-reports-the-placeholder' );
comment_mutation_assert( isset( $GLOBALS['wpdb']->comments[9], $GLOBALS['wpdb']->comments[11], $GLOBALS['wpdb']->comments[12], $GLOBALS['wpdb']->comments[13] ), 'comment-mutation-delete-with-replies-keeps-every-reply' );
comment_mutation_assert( '' === $GLOBALS['wpdb']->comments[9]['content'] && 0 === (int) $GLOBALS['wpdb']->comments[9]['user_id'] && 'removed' === $GLOBALS['wpdb']->comments[9]['status'], 'comment-mutation-delete-with-replies-becomes-a-removed-placeholder' );
comment_mutation_assert( array() === $GLOBALS['wpdb']->deletes, 'comment-mutation-delete-with-replies-performs-no-row-deletion' );
comment_mutation_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->transaction_commands, 'comment-mutation-delete-with-replies-commits-atomically' );
comment_mutation_assert( array( 9 ) === $GLOBALS['comment_mutation_activity_ids'], 'comment-mutation-delete-with-replies-cleans-only-the-placeholder-activity' );
comment_mutation_assert( ! isset( $GLOBALS['wpdb']->activity_rows[9] ) && isset( $GLOBALS['wpdb']->activity_rows[11] ), 'comment-mutation-delete-with-replies-keeps-reply-activity' );
comment_mutation_assert(
	'' === ( $response->data['author_name'] ?? null )
	&& '' === ( $response->data['author_avatar_url'] ?? null )
	&& '' === ( $response->data['content'] ?? null ),
	'comment-mutation-placeholder-response-has-no-author-or-text'
);
$placeholder_read = Free_Library_Comment_Read_Service::format_one( $GLOBALS['wpdb']->comments[9] );
comment_mutation_assert(
	'' === $placeholder_read['author_name']
	&& '' === $placeholder_read['author_avatar_url']
	&& '' === $placeholder_read['content'],
	'comment-mutation-placeholder-read-has-no-author-or-text'
);
$GLOBALS['comment_mutation_editor'] = true;
$commands_before                     = count( $GLOBALS['wpdb']->transaction_commands );
$updates_before                      = count( $GLOBALS['wpdb']->updates );
$response                            = $controller->update_comment( new Comment_Mutation_Request( array( 'id' => 9, 'content' => 'Replacement' ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'rest_not_found', 404 ) && $updates_before === count( $GLOBALS['wpdb']->updates ), 'comment-mutation-removed-placeholder-refuses-update-without-writing' );
comment_mutation_assert( array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === array_slice( $GLOBALS['wpdb']->transaction_commands, $commands_before ), 'comment-mutation-removed-placeholder-update-rolls-back' );
$GLOBALS['comment_mutation_editor'] = false;
$response                            = $controller->create_comment( new Comment_Mutation_Request( array( 'item_id' => 41, 'parent_id' => 9, 'content' => 'Reply to removed' ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'invalid_comment_parent', 400 ) && array() === $GLOBALS['wpdb']->inserts, 'comment-mutation-removed-placeholder-refuses-replies' );

comment_mutation_seed_thread();
$GLOBALS['comment_mutation_activity_delete_returns'] = array( 9 => false );
$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'comment_activity_cleanup_failed', 500 ), 'comment-mutation-placeholder-reports-unverified-postcommit-cleanup' );
comment_mutation_assert(
	array(
		'status'               => 500,
		'comment_id'           => 9,
		'comments_deleted'     => true,
		'activity_comment_ids' => array( 9 ),
	) === $response->get_error_data(),
	'comment-mutation-placeholder-reports-only-exact-failed-ids'
);
comment_mutation_assert( isset( $GLOBALS['wpdb']->comments[9], $GLOBALS['wpdb']->comments[11], $GLOBALS['wpdb']->comments[12], $GLOBALS['wpdb']->comments[13] ) && '' === $GLOBALS['wpdb']->comments[9]['content'], 'comment-mutation-placeholder-cleanup-failure-retains-committed-placeholder-and-replies' );
comment_mutation_assert( false === $GLOBALS['wpdb']->suppress_errors, 'comment-mutation-placeholder-delete-restores-error-suppression' );

comment_mutation_seed_thread();
$GLOBALS['comment_mutation_activity_delete_throw_id'] = 9;
$exception = null;
$response = null;
try {
    $response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
} catch ( Throwable $caught ) {
    $exception = $caught;
}
comment_mutation_assert( null === $exception && comment_mutation_error_is( $response, 'comment_activity_cleanup_failed', 500 ), 'comment-mutation-placeholder-delete-contains-cleanup-exceptions' );
comment_mutation_assert( array( 9 ) === $response->get_error_data()['activity_comment_ids'], 'comment-mutation-placeholder-delete-reports-the-throwing-identity' );
comment_mutation_assert( array( 9 ) === $GLOBALS['comment_mutation_activity_ids'], 'comment-mutation-placeholder-delete-attempts-the-single-cleanup' );
comment_mutation_assert( isset( $GLOBALS['wpdb']->comments[9], $GLOBALS['wpdb']->comments[11], $GLOBALS['wpdb']->comments[12] ), 'comment-mutation-placeholder-cleanup-exception-does-not-restore-committed-rows' );

comment_mutation_seed();
$GLOBALS['comment_mutation_item_access'] = false;
$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'rest_not_found', 404 ) && array() === $GLOBALS['wpdb']->deletes, 'comment-mutation-direct-delete-fails-closed-after-item-access-revocation' );
comment_mutation_assert( array() === $GLOBALS['wpdb']->transaction_commands && array() === $GLOBALS['comment_mutation_activity_ids'] && array() === $GLOBALS['comment_mutation_notification_calls'], 'comment-mutation-item-access-denial-has-no-delete-side-effects' );

comment_mutation_seed();
$GLOBALS['wpdb']->delete_fail_ids = array( 9 );
$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'db_error', 500 ), 'comment-mutation-delete-storage-failure-is-not-reported-as-success' );
comment_mutation_assert( isset( $GLOBALS['wpdb']->comments[9] ), 'comment-mutation-failed-delete-retains-the-comment-row' );
comment_mutation_assert( array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->transaction_commands, 'comment-mutation-delete-storage-failure-rolls-back' );
comment_mutation_assert( array() === $GLOBALS['comment_mutation_activity_ids'], 'comment-mutation-delete-storage-failure-does-not-clean-activity' );

comment_mutation_seed_thread();
$GLOBALS['wpdb']->child_read_fail_parent_ids = array( 9 );
$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'db_error', 500 ), 'comment-mutation-child-read-failure-stops-the-placeholder-decision' );
comment_mutation_assert( array() === $GLOBALS['wpdb']->deletes && isset( $GLOBALS['wpdb']->comments[9], $GLOBALS['wpdb']->comments[11], $GLOBALS['wpdb']->comments[12] ) && 'Original' === $GLOBALS['wpdb']->comments[9]['content'], 'comment-mutation-child-read-failure-rolls-back-the-entire-comment-thread' );
comment_mutation_assert( 'Could not inspect comment replies.' === $response->get_error_message() && false === strpos( $response->get_error_message(), 'private database detail' ), 'comment-mutation-child-read-failure-does-not-disclose-database-detail' );
comment_mutation_assert( array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->transaction_commands, 'comment-mutation-child-read-failure-rolls-back-before-any-write' );
comment_mutation_assert( array() === $GLOBALS['comment_mutation_activity_ids'], 'comment-mutation-child-read-failure-does-not-clean-rolled-back-activity' );

comment_mutation_seed();
$GLOBALS['wpdb']->fail_transaction_start = true;
$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'db_error', 500 ) && isset( $GLOBALS['wpdb']->comments[9] ), 'comment-mutation-transaction-start-failure-precedes-deletion' );
comment_mutation_assert( array( 'START TRANSACTION' ) === $GLOBALS['wpdb']->transaction_commands && array() === $GLOBALS['wpdb']->deletes, 'comment-mutation-failed-transaction-start-does-not-roll-back-an-unowned-transaction' );

comment_mutation_seed();
$GLOBALS['wpdb']->fail_transaction_commit = true;
$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'db_error', 500 ) && isset( $GLOBALS['wpdb']->comments[9] ), 'comment-mutation-commit-failure-does-not-report-durable-deletion' );
comment_mutation_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->transaction_commands && array() === $GLOBALS['wpdb']->deletes, 'comment-mutation-commit-failure-attempts-rollback-and-retains-the-row-in-the-test-contract' );
comment_mutation_assert( array() === $GLOBALS['comment_mutation_activity_ids'], 'comment-mutation-commit-failure-does-not-clean-activity' );

comment_mutation_seed();
$GLOBALS['wpdb']->storage_engine = 'MyISAM';
$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'comment_storage_not_transactional', 503 ) && isset( $GLOBALS['wpdb']->comments[9] ), 'comment-mutation-nontransactional-storage-fails-closed-before-deletion' );
comment_mutation_assert( array() === $GLOBALS['wpdb']->transaction_commands && array() === $GLOBALS['wpdb']->deletes && array() === $GLOBALS['comment_mutation_activity_ids'], 'comment-mutation-nontransactional-storage-has-no-delete-side-effects' );

comment_mutation_seed();
$GLOBALS['wpdb']->fail_storage_engine_read = true;
$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'db_error', 500 ) && 'Could not verify comment storage.' === $response->get_error_message() && false === strpos( $response->get_error_message(), 'private database detail' ), 'comment-mutation-storage-engine-read-failure-is-generic' );
comment_mutation_assert( array() === $GLOBALS['wpdb']->transaction_commands && array() === $GLOBALS['wpdb']->deletes, 'comment-mutation-storage-engine-read-failure-precedes-transaction-and-deletion' );

comment_mutation_seed();
$GLOBALS['wpdb']->postcommit_hydration_fault = 'database_error';

$response = $controller->update_comment(
	new Comment_Mutation_Request(
		array(
			'id'      => 9,
			'content' => 'Updated but unreadable',
		)
	)
);
comment_mutation_assert( comment_mutation_saved_error_is( $response, 'db_error', 'Could not load the comment.', 500, 9 ), 'comment-mutation-update-data-read-failure-is-generic' );
comment_mutation_assert( 'Updated but unreadable' === $GLOBALS['wpdb']->comments[9]['content'] && 1 === count( $GLOBALS['wpdb']->updates ) && array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $GLOBALS['wpdb']->transaction_commands, 'comment-mutation-update-data-read-failure-does-not-pretend-to-roll-back-the-update' );

comment_mutation_seed();
$GLOBALS['wpdb']->row_read_fail_after['comments:9'] = 1;
$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'db_error', 500 ), 'comment-mutation-delete-data-read-failure-is-generic' );
comment_mutation_assert( array() === $GLOBALS['wpdb']->transaction_commands && array() === $GLOBALS['wpdb']->deletes, 'comment-mutation-delete-data-read-failure-precedes-transaction-and-delete' );

$delete_preflight_faults = array(
	'missing'              => 404,
	'database_error'       => 500,
	'false'                => 500,
	'empty_array'          => 500,
	'malformed'            => 500,
	'unknown_diagnostic'   => 500,
	'last_error_nonstring' => 500,
	'last_error_missing'   => 500,
	'driver_replaced'      => 500,
	'throw'                => 500,
	'error'                => 500,
);
foreach ( $delete_preflight_faults as $fault => $expected_status ) {
	comment_mutation_seed();
	$db = $GLOBALS['wpdb'];

	$before = $db->comments;

	$db->single_comment_read_fault = $fault;

	$response = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
	if ( 'driver_replaced' === $fault ) {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the captured fake driver after the injected drift.
		$GLOBALS['wpdb'] = $db;
	}
	$read = $db->single_comment_reads[0] ?? array();

	$expected_code = 404 === $expected_status ? 'not_found' : 'db_error';
	comment_mutation_assert(
		comment_mutation_error_is( $response, $expected_code, $expected_status )
		&& array( 'status' => $expected_status ) === $response->get_error_data()
		&& false === strpos( $response->get_error_message(), 'private' ),
		'comment-mutation-delete-preflight-' . $fault . '-has-the-finite-error-envelope'
	);
	comment_mutation_assert(
		$before === $db->comments
		&& array() === $db->transaction_commands
		&& array() === $db->deletes
		&& array() === $GLOBALS['comment_mutation_activity_ids']
		&& array() === $db->provider_states,
		'comment-mutation-delete-preflight-' . $fault . '-stops-before-destruction'
	);
	comment_mutation_assert(
		1 === count( $db->single_comment_reads )
		&& 9 === ( $read['id'] ?? null )
		&& ARRAY_A === ( $read['output'] ?? null )
		&& array( 9 ) === ( $read['args'] ?? null )
		&& false === ( $read['active'] ?? true )
		&& false === ( $read['postcommit'] ?? true )
		&& array() === ( $read['commands'] ?? null )
		&& array() === $db->projection_calls,
		'comment-mutation-delete-preflight-' . $fault . '-reads-once-before-any-projection-or-owned-work'
	);
}

// The same boundary evidence applies to every mutation; keep the fault matrix shared.
foreach ( array( 'create', 'update', 'delete' ) as $operation ) {
	$invoke = static function () use ( $controller, $operation ) {
		if ( 'create' === $operation ) {
			return $controller->create_comment(
				new Comment_Mutation_Request(
					array(
						'item_id' => 41,
						'content' => 'New',
					)
				)
			);
		}
		if ( 'update' === $operation ) {
			return $controller->update_comment(
				new Comment_Mutation_Request(
					array(
						'id'      => 9,
						'content' => 'New',
					)
				)
			);
		}
		return $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
	};
	foreach ( array( 'borrowed', 'unknown' ) as $state ) {
		comment_mutation_seed();
		$GLOBALS['wpdb']->active        = 'borrowed' === $state;
		$GLOBALS['wpdb']->probe_unknown = 'unknown' === $state;
		$before                         = $GLOBALS['wpdb']->comments;
		$response                       = $invoke();
		comment_mutation_assert( comment_mutation_error_is( $response, 'comment_transaction_not_owned', 500 ), $operation . '-' . $state . '-transaction-rejected' );
		comment_mutation_assert( $before === $GLOBALS['wpdb']->comments && array() === $GLOBALS['wpdb']->transaction_commands && array() === $GLOBALS['wpdb']->provider_states, $operation . '-' . $state . '-transaction-untouched' );
		comment_mutation_assert( ( 'borrowed' === $state ) === $GLOBALS['wpdb']->active && false === $GLOBALS['wpdb']->suppress_errors, $operation . '-' . $state . '-restores-suppression-without-ending-borrowed-work' );
	}
	foreach ( array( 'items', 'comments' ) as $table ) {
		comment_mutation_seed();
		$GLOBALS['wpdb']->engines[ 'wp_free_library_' . $table ] = 'MyISAM';
		$response = $invoke();
		comment_mutation_assert( comment_mutation_error_is( $response, 'comment_storage_not_transactional', 503 ) && array() === $GLOBALS['wpdb']->transaction_commands && array() === $GLOBALS['wpdb']->provider_states, $operation . '-' . $table . '-engine-fails-before-start' );
	}
	foreach ( array( 'start', 'start_active', 'start_unknown', 'start_diagnostic', 'commit', 'commit_diagnostic', 'commit_unknown' ) as $fault ) {
		comment_mutation_seed();
		$GLOBALS['wpdb']->fault                   = $fault;
		$GLOBALS['wpdb']->fail_transaction_start  = in_array( $fault, array( 'start', 'start_active', 'start_unknown' ), true );
		$GLOBALS['wpdb']->fail_transaction_commit = 'commit' === $fault;
		$before                                   = $GLOBALS['wpdb']->comments;
		$response                                 = $invoke();
		$uncertain                                = in_array( $fault, array( 'start_unknown', 'commit_unknown' ), true );
		comment_mutation_assert( comment_mutation_error_is( $response, $uncertain ? 'comment_transaction_uncertain' : 'db_error', 500 ), $operation . '-' . $fault . '-finite-failure' );
		comment_mutation_assert( comment_mutation_saved_marker_absent( $response ), $operation . '-' . $fault . '-unverified-transaction-has-no-saved-marker' );
		comment_mutation_assert( array() === $GLOBALS['wpdb']->provider_states && false === $GLOBALS['wpdb']->suppress_errors, $operation . '-' . $fault . '-no-provider-restores-suppression' );
		if ( str_starts_with( $fault, 'commit' ) ) {
			comment_mutation_assert( 'unverified' === $response->get_error_data()['transaction_outcome'], $operation . '-' . $fault . '-does-not-claim-durability' );
		}
		if ( in_array( $fault, array( 'start', 'start_unknown' ), true ) ) {
			comment_mutation_assert( array( 'START TRANSACTION' ) === $GLOBALS['wpdb']->transaction_commands, $operation . '-' . $fault . '-does-not-guess-rollback-ownership' );
		} elseif ( 'commit_diagnostic' !== $fault && 'commit_unknown' !== $fault ) {
			comment_mutation_assert( $before === $GLOBALS['wpdb']->comments && false === $GLOBALS['wpdb']->active, $operation . '-' . $fault . '-owned-work-rolled-back' );
		}
	}
	comment_mutation_seed();
	$GLOBALS['wpdb']->fail_transaction_commit   = true;
	$GLOBALS['wpdb']->fail_transaction_rollback = true;
	$response                                   = $invoke();
	comment_mutation_assert( comment_mutation_error_is( $response, 'comment_transaction_uncertain', 500 ) && 'unverified' === $response->get_error_data()['transaction_outcome'] && array() === $GLOBALS['wpdb']->provider_states, $operation . '-failed-rollback-overrides-operation-error' );
	comment_mutation_seed();
	$response = $invoke();
	comment_mutation_assert( $response instanceof WP_REST_Response && false === $GLOBALS['wpdb']->active && false === $GLOBALS['wpdb']->suppress_errors, $operation . '-healthy-controls-end-idle' );
	comment_mutation_assert( str_contains( $GLOBALS['wpdb']->locks[0], 'free_library_items' ), $operation . '-item-locked-first' );
	foreach ( $GLOBALS['wpdb']->provider_states as $provider ) {
		comment_mutation_assert( false === $provider['active'] && 'COMMIT AND NO CHAIN NO RELEASE' === end( $provider['commands'] ), $operation . '-provider-observes-verified-commit' );
	}
}

foreach ( array( 'insert_false', 'insert_zero', 'insert_diagnostic', 'insert_mismatch', 'insert_throw' ) as $fault ) {
	comment_mutation_seed();
	$before                 = $GLOBALS['wpdb']->comments;
	$GLOBALS['wpdb']->fault = $fault;
	$response               = $controller->create_comment(
		new Comment_Mutation_Request(
			array(
				'item_id' => 41,
				'content' => 'New',
			)
		)
	);
	comment_mutation_assert( comment_mutation_error_is( $response, 'db_error', 500 ) && $before === $GLOBALS['wpdb']->comments && array() === $GLOBALS['wpdb']->inserts && array() === $GLOBALS['wpdb']->provider_states, $fault . '-checked-insert-rolls-back-before-provider' );
	comment_mutation_assert( comment_mutation_saved_marker_absent( $response ), $fault . '-precommit-insert-failure-has-no-saved-marker' );
}

comment_mutation_seed();
$GLOBALS['wpdb']->comments[9]['parent_id'] = 999;
$response                                  = $controller->create_comment(
	new Comment_Mutation_Request(
		array(
			'item_id'   => 41,
			'content'   => 'New',
			'parent_id' => 9,
		)
	)
);
comment_mutation_assert( comment_mutation_error_is( $response, 'invalid_comment_parent', 409 ) && array() === $GLOBALS['wpdb']->inserts, 'missing-ancestor-does-not-terminate-successfully' );
comment_mutation_seed();
$response = $controller->create_comment(
	new Comment_Mutation_Request(
		array(
			'item_id'   => 41,
			'content'   => 'New',
			'parent_id' => -1,
		)
	)
);
comment_mutation_assert( comment_mutation_error_is( $response, 'invalid_comment_parent', 400 ) && array() === $GLOBALS['wpdb']->transaction_commands, 'negative-parent-retains-invalid-parent-error' );

foreach ( array( 'update', 'delete' ) as $operation ) {
	foreach ( array( 'owner', 'item', 'item_status', 'missing_item' ) as $drift ) {
		comment_mutation_seed();
		$GLOBALS['wpdb']->before_lock = static function ( $db ) use ( $drift ) {
			if ( 'owner' === $drift ) {
				$db->comments[9]['user_id'] = 8;
			} elseif ( 'item' === $drift ) {
				$db->comments[9]['item_id'] = 42;
			} elseif ( 'item_status' === $drift ) {
				$db->items[41]['status'] = 'draft';
			} else {
				unset( $db->items[41] );
			}
		};
		$request                      = new Comment_Mutation_Request(
			array(
				'id'      => 9,
				'content' => 'New',
			)
		);
		$response                     = 'update' === $operation ? $controller->update_comment( $request ) : $controller->delete_comment( $request );
		comment_mutation_assert( comment_mutation_error_is( $response, 'rest_not_found', 404 ) && array() === $GLOBALS['wpdb']->updates && array() === $GLOBALS['wpdb']->deletes && array() === $GLOBALS['wpdb']->provider_states, $operation . '-' . $drift . '-locked-authority-reproof' );
	}
}

comment_mutation_seed();
$GLOBALS['wpdb']->fault = 'update_noop';
$response               = $controller->update_comment(
	new Comment_Mutation_Request(
		array(
			'id'      => 9,
			'content' => 'Original',
		)
	)
);
comment_mutation_assert( $response instanceof WP_REST_Response && 'Original' === $GLOBALS['wpdb']->comments[9]['content'] && false === $GLOBALS['wpdb']->active, 'healthy-update-zero-proven-by-persisted-content' );
$GLOBALS['wpdb']->fault = 'update_noop';
$response               = $controller->update_comment(
	new Comment_Mutation_Request(
		array(
			'id'      => 9,
			'content' => 'Not persisted',
		)
	)
);
comment_mutation_assert( comment_mutation_error_is( $response, 'db_error', 500 ) && 'Original' === $GLOBALS['wpdb']->comments[9]['content'], 'update-zero-with-mismatched-content-fails' );
comment_mutation_seed();
$GLOBALS['wpdb']->fault = 'update_mismatch';
$response               = $controller->update_comment(
	new Comment_Mutation_Request(
		array(
			'id'      => 9,
			'content' => 'New',
		)
	)
);
comment_mutation_assert( comment_mutation_error_is( $response, 'db_error', 500 ) && 0 === $GLOBALS['wpdb']->comments[9]['rating'] && 'Original' === $GLOBALS['wpdb']->comments[9]['content'], 'update-proves-all-unchanged-canonical-fields' );

comment_mutation_seed_thread();
$GLOBALS['wpdb']->comments[12]['item_id'] = 42;
$foreign_before                          = $GLOBALS['wpdb']->comments[12];
$response                                = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( $response instanceof WP_REST_Response && 200 === $response->status && $foreign_before === $GLOBALS['wpdb']->comments[12] && 'removed' === $GLOBALS['wpdb']->comments[9]['status'], 'placeholder-keeps-a-foreign-item-reply-untouched' );
comment_mutation_seed();
$GLOBALS['wpdb']->fault = 'delete_zero';
$response               = $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 9 ) ) );
comment_mutation_assert( comment_mutation_error_is( $response, 'db_error', 500 ) && isset( $GLOBALS['wpdb']->comments[9] ) && array() === $GLOBALS['wpdb']->provider_states, 'zero-delete-does-not-report-success' );

foreach ( array( -0.5, '9oops', (string) PHP_INT_MAX . '0' ) as $invalid_parent ) {
	comment_mutation_seed();
	$response = $controller->create_comment(
		new Comment_Mutation_Request(
			array(
				'item_id'   => 41,
				'content'   => 'Rejected identity',
				'parent_id' => $invalid_parent,
			)
		)
	);
	comment_mutation_assert( comment_mutation_error_is( $response, 'invalid_comment_parent', 400 ) && array() === $GLOBALS['wpdb']->inserts && array() === $GLOBALS['wpdb']->transaction_commands && array() === $GLOBALS['wpdb']->provider_states, 'noncanonical-parent-input-refuses-before-owned-work' );
}
// A comment that waits: unseen by others, announced once on its first approval.
$comment_mutation_status  = static function ( $value ) {
	return $value instanceof WP_Error ? $value->get_error_code() : '';
};
$comment_mutation_notices = static function () {
	return array( count( preg_grep( '/^ACTIVITY_ADD/', comment_mutation_provider_events() ) ), count( $GLOBALS['comment_mutation_notification_calls'] ) );
};
$comment_mutation_thread  = static function ( $viewer, $editor = false ) use ( $controller ) {
	$GLOBALS['comment_mutation_current_user'] = $viewer;
	$GLOBALS['comment_mutation_logged_in']    = $viewer > 0;
	$GLOBALS['comment_mutation_editor']       = $editor;
	$response                                 = $controller->get_comments( new Comment_Mutation_Request( array( 'item_id' => 41 ) ) );
	return array_column( $response->data, null, 'id' );
};
comment_mutation_seed();
$GLOBALS['comment_mutation_setting'] = 'approval';
$response                            = $controller->create_comment(
	new Comment_Mutation_Request(
		array(
			'item_id' => 41,
			'content' => 'Waits',
		)
	)
);
comment_mutation_assert( 201 === $response->status && 'pending' === $response->data['status'] && array( 0, 0 ) === $comment_mutation_notices(), 'approval-stores-pending-without-notices' );
comment_mutation_assert( ! isset( $comment_mutation_thread( 0 )[11] ) && ! isset( $comment_mutation_thread( 8 )[11] ), 'pending-is-unseen-by-others' );
comment_mutation_assert( 'pending' === $comment_mutation_thread( 7 )[11]['status'] && 'pending' === $comment_mutation_thread( 1, true )[11]['status'], 'pending-is-seen-by-its-author-and-editors' );
$GLOBALS['comment_mutation_current_user'] = 8;
$GLOBALS['comment_mutation_editor']       = false;
comment_mutation_assert( 'rest_not_found' === $comment_mutation_status( $controller->approve_comment( new Comment_Mutation_Request( array( 'id' => 11 ) ) ) ), 'approval-is-for-editors' );
$response = $controller->create_comment(
	new Comment_Mutation_Request(
		array(
			'item_id'   => 41,
			'content'   => 'Reply',
			'parent_id' => 11,
		)
	)
);
comment_mutation_assert( 'invalid_comment_parent' === $comment_mutation_status( $response ), 'nobody-replies-to-a-pending-comment' );
$GLOBALS['comment_mutation_current_user'] = 1;
$GLOBALS['comment_mutation_editor']       = true;
$response                                 = $controller->get_comments( new Comment_Mutation_Request( array( 'status' => 'pending' ) ) );
comment_mutation_assert( 1 === $response->data['total'] && 11 === $response->data['comments'][0]['id'] && 'Item 41' === $response->data['comments'][0]['item_title'] && false === $response->data['comments'][0]['changed'], 'the-queue-lists-what-waits' );
$read = $response->data['comments'][0]['version'];
$GLOBALS['comment_mutation_events']             = array();
$GLOBALS['comment_mutation_notification_calls'] = array();
$GLOBALS['wpdb']->comments[11]['content']       = 'Changed after it was listed';
foreach ( array( array( 'id' => 11 ), array( 'id' => 11, 'version' => $read ) ) as $unread ) {
	comment_mutation_assert( 'comment_changed' === $comment_mutation_status( $controller->approve_comment( new Comment_Mutation_Request( $unread ) ) ), 'nothing-is-approved-unread' );
}
comment_mutation_assert( 'pending' === $GLOBALS['wpdb']->comments[11]['status'] && array( 0, 0 ) === $comment_mutation_notices(), 'what-was-not-read-still-waits' );
$GLOBALS['wpdb']->comments[11]['content'] = 'Waits';
$response                           = $controller->approve_comment( new Comment_Mutation_Request( array( 'id' => 11, 'version' => $read ) ) );
comment_mutation_assert( array( 'id' => 11, 'status' => 'approved' ) === $response->data && array( 1, 1 ) === $comment_mutation_notices(), 'first-approval-announces' );
$GLOBALS['comment_mutation_events']             = array();
$GLOBALS['comment_mutation_notification_calls'] = array();
$response                           = $controller->approve_comment( new Comment_Mutation_Request( array( 'id' => 11 ) ) );
comment_mutation_assert( 'approved' === $response->data['status'] && array( 0, 0 ) === $comment_mutation_notices(), 'approving-again-announces-nothing' );
$GLOBALS['wpdb']->comments[12]            = array_merge( $GLOBALS['wpdb']->comments[11], array( 'id' => 12, 'user_id' => 8, 'parent_id' => 11 ) );
$GLOBALS['comment_mutation_current_user'] = 7;
$GLOBALS['comment_mutation_editor']       = false;
$response                                 = $controller->update_comment(
	new Comment_Mutation_Request(
		array(
			'id'      => 11,
			'content' => 'Changed',
		)
	)
);
comment_mutation_assert( 'pending' === $response->data['status'] && 'pending_again' === $GLOBALS['wpdb']->comments[11]['status'], 'a-change-waits-again' );
$thread = $comment_mutation_thread( 0 );
comment_mutation_assert( 'removed' === $thread[11]['status'] && '' === $thread[11]['content'] && '0' === $thread[11]['user_id'] && 12 === $thread[11]['children'][0]['id'], 'a-changed-comment-with-replies-keeps-its-place' );
unset( $GLOBALS['wpdb']->comments[12] );
comment_mutation_assert( ! isset( $comment_mutation_thread( 0 )[11] ), 'a-changed-comment-without-replies-is-unseen' );
$GLOBALS['comment_mutation_current_user'] = 1;
$GLOBALS['comment_mutation_logged_in']    = true;
$GLOBALS['comment_mutation_editor']       = true;
$GLOBALS['comment_mutation_events']             = array();
$GLOBALS['comment_mutation_notification_calls'] = array();
$controller->approve_comment( new Comment_Mutation_Request( array( 'id' => 11, 'version' => Free_Library_Comment_Policy::version( $GLOBALS['wpdb']->comments[11] ) ) ) );
comment_mutation_assert( 'approved' === $GLOBALS['wpdb']->comments[11]['status'] && array( 0, 0 ) === $comment_mutation_notices(), 'a-second-approval-announces-nothing' );
$GLOBALS['comment_mutation_setting'] = 'off';
$response                            = $controller->update_comment(
	new Comment_Mutation_Request(
		array(
			'id'      => 11,
			'content' => 'No',
		)
	)
);
comment_mutation_assert( comment_mutation_error_is( $response, 'comments_off', 403 ), 'off-refuses-changes' );
$response = $controller->create_comment(
	new Comment_Mutation_Request(
		array(
			'item_id' => 41,
			'content' => 'No',
		)
	)
);
comment_mutation_assert( comment_mutation_error_is( $response, 'comments_off', 403 ), 'off-refuses-new-comments' );
comment_mutation_assert( 200 === $controller->delete_comment( new Comment_Mutation_Request( array( 'id' => 11 ) ) )->status, 'off-keeps-deletion' );
unset( $GLOBALS['comment_mutation_setting'] );

echo 'Comment mutation regression tests passed (' . (int) $GLOBALS['comment_mutation_assertions'] . " assertions).\n";
