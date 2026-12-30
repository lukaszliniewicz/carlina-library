<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'OBJECT', 'OBJECT' );

$GLOBALS['author_assertions']          = 0;
$GLOBALS['author_read_input_effects']  = array();
$GLOBALS['author_routes']              = array();
$GLOBALS['author_route_handlers']      = array();
$GLOBALS['author_editor']              = false;
$GLOBALS['author_cache_bumps']         = 0;
$GLOBALS['author_merge_filter_calls']  = array();
$GLOBALS['author_merge_filter_result'] = true;
$GLOBALS['author_delete_guard']        = true;
$GLOBALS['author_delete_guard_calls']  = array();
$GLOBALS['author_user']                = false;
$GLOBALS['author_events']              = array();
$GLOBALS['author_merge_action_fault']  = '';
$GLOBALS['author_member_access']       = false;
$GLOBALS['author_public_items']        = array( (object) array( 'id' => 99 ) );
$GLOBALS['author_actor_items']         = array();
$GLOBALS['author_item_read_calls']     = array();
$GLOBALS['author_profile_active']      = false;
$GLOBALS['author_adapter_bio']         = 'Network profile biography';
$GLOBALS['author_provider_events']     = array();
$GLOBALS['author_toc_expansions']      = array();
$GLOBALS['author_context_stages']      = array();
$GLOBALS['author_context_injection']   = null;
$GLOBALS['author_save_calls']          = array();
$GLOBALS['author_resolver_calls']      = array();
$GLOBALS['author_resolver_result']     = null;

$GLOBALS['author_context_stage_callback'] = static function ( string $stage ): void {
	$callback = $GLOBALS['author_context_provider_callback'] ?? null;
	if ( is_callable( $callback ) ) {
		$callback( $stage );
	}
};

require_once __DIR__ . '/fixtures/author-rest/class-free-library-author-service.php';
require_once __DIR__ . '/fixtures/author-rest/class-free-library-public-cache-completion.php';
require_once __DIR__ . '/fixtures/author-rest/class-free-library-network-author-service.php';
require_once __DIR__ . '/fixtures/author-rest/class-free-library-policy-service.php';

final class WP_REST_Server {
	const READABLE  = 'READABLE';
	const CREATABLE = 'CREATABLE';
	const EDITABLE  = 'EDITABLE';
	const DELETABLE = 'DELETABLE';
}

final class WP_Error {
	private $code;
	private $data;
	/**
	 * Error message passed to the fixture error constructor.
	 *
	 * @var mixed
	 */
	private $message;
	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->data    = $data;
		$this->message = $message; }
	public function get_error_code() {
		return $this->code; }
	public function get_error_data() {
		return $this->data; }
	public function get_error_message() {
		return $this->message; }
}

class WP_REST_Response {
	private $data;
	private $links   = array();
	private $headers = array();
	public $status;
	/**
	 * Selected completion-only response accessor fault.
	 *
	 * @var string
	 */
	public string $completion_fault = '';
	public function __construct( $data = null, $status = 200 ) {
		$this->data   = $data;
		$this->status = (int) $status; }
	/**
	 * Return body data or the selected completion-only accessor fault.
	 *
	 * @return mixed Native response body.
	 * @throws RuntimeException For the selected body accessor failure.
	 */
	public function get_data() {
		if ( 'data_throw' === $this->completion_fault ) {
			throw new RuntimeException( 'private response body accessor detail' );
		}
		if ( 'data_global' === $this->completion_fault ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Prove completion checks ownership after reading final response data.
			$GLOBALS['wpdb'] = new Author_Boundary_WPDB();
		}
		return $this->data;
	}
	/**
	 * Return the selected native status without coercing a malformed result.
	 *
	 * @return mixed Native response status.
	 * @throws RuntimeException For the selected status accessor failure.
	 */
	public function get_status() {
		if ( 'status_throw' === $this->completion_fault ) {
			throw new RuntimeException( 'private response status accessor detail' );
		}
		return $this->status;
	}
	public function set_status( $status ) {
		$this->status = (int) $status; }
	public function add_links( $links ) {
		$this->links = $links; }
	public function get_links() {
		return $this->links; }
	public function header( $name, $value ) {
		$this->headers[ $name ] = $value; }
	public function get_headers() {
		return $this->headers; }
}

final class WP_REST_Request implements ArrayAccess {
	private $params;
	/**
	 * Separate route placeholders for the consumed URL/body distinction.
	 *
	 * @var array
	 */
	private $url_params = array();
	public function __construct( $method = 'GET', $route = '', array $params = array() ) {
		$this->params = $params; }
	public function get_params() {
		return array_merge( $this->url_params, $this->params ); }
	public function get_param( $name ) {
		return $this->get_params()[ $name ] ?? null; }
	public function set_url_params( array $params ) {
		$this->url_params = $params; }
	/**
	 * Read only the actual route placeholders, without merged body parameters.
	 *
	 * @return array Exact URL parameters set by the caller.
	 */
	public function get_url_params() {
		return $this->url_params;
	}
	public function offsetExists( $offset ): bool {
		return array_key_exists( $offset, $this->get_params() ); }
	public function offsetGet( $offset ): mixed {
		return $this->get_param( $offset ); }
	public function offsetSet( $offset, $value ): void {
		$this->params[ $offset ] = $value; }
	public function offsetUnset( $offset ): void {
		unset( $this->params[ $offset ], $this->url_params[ $offset ] ); }
}

final class Free_Library_REST_API {
	public static function instance() {
		return new self(); }
	public function get_namespace() {
		return 'free-library/v1'; }
}

final class Free_Library_Database {
	/**
	 * Number of database-manager instances requested by the current fixture case.
	 *
	 * @var int
	 */
	public static $instance_calls = 0;
	/**
	 * Table names requested by the current fixture case.
	 *
	 * @var array
	 */
	public static $table_lookups = array();
	/**
	 * Canonical containing-item table returned to contribution reads.
	 *
	 * @var mixed
	 */
	public static mixed $contribution_table = 'wp_free_library_items';

	public static function instance() {
		++self::$instance_calls;
		return new self(); }
	public function get_table_name( $name ) {
		self::$table_lookups[] = $name;
		return 'items' === $name ? self::$contribution_table : 'wp_free_library_' . $name; }
}

final class Free_Library_Item_Read_Service {
	public function get_items( $params ) {
		$GLOBALS['author_item_read_calls'][] = $params;
		return array(
			'data'  => $GLOBALS['author_actor_items'],
			'total' => count( $GLOBALS['author_actor_items'] ),
			'pages' => empty( $GLOBALS['author_actor_items'] ) ? 0 : 1,
		);
	}
}

final class Author_Boundary_WPDB {
	/**
	 * Bind one isolated database double to the synthetic WordPress request.
	 *
	 * @param self $db Database double for the next fixture request.
	 */
	public static function bind_global_database( self $db ): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the isolated driver for the next synthetic author request.
		$GLOBALS['wpdb'] = $db;
	}

	public $prefix             = 'wp_';
	public $queries            = array();
	public $prepared           = array();
	public $locked_authors     = array();
	public $collection_authors = array();
	public $alias_rows         = array();
	public $author_row;
	public $item_count = 0;
	/**
	 * Fixed native containing-item rows for contribution metadata reads.
	 *
	 * @var array<int,mixed>
	 */
	public array $contribution_items = array();
	/**
	 * Named author-list SQL fault injected by the focused boundary cases.
	 *
	 * @var string
	 */
	public $author_list_fault        = '';
	public $author_delete_result     = 1;
	public $fail_relationship_update = false;
	public $toc_table_exists         = true;
	public $transaction_active       = false;
	public $transaction_unknown      = false;
	public $fail_rollback            = false;
	/**
	 * Named start-transaction result, driver, diagnostic, or throw fault.
	 *
	 * @var string
	 */
	public $author_transaction_start_fault = '';
	public $toc_probe_failure              = false;
	public $toc_author_count               = 0;
	public $toc_rows                       = array();
	public $last_error                     = '';
	/**
	 * Named initial-row fault.
	 *
	 * @var string
	 */
	public $author_profile_initial_fault = '';
	/**
	 * Named repeated edit-row fault.
	 *
	 * @var string
	 */
	public $author_profile_edit_fault = '';
	/**
	 * Named shared author-alias fault.
	 *
	 * @var string
	 */
	public $author_profile_alias_fault = '';
	/**
	 * Named author-alias cleanup acknowledgment or count-read fault.
	 *
	 * @var string
	 */
	public $author_alias_delete_fault = '';
	/**
	 * Alias-row preimage owned by the active fixture transaction.
	 *
	 * @var array|null
	 */
	public $alias_transaction_preimage = null;
	/**
	 * Number of author-profile prepare calls.
	 *
	 * @var int
	 */
	public $author_profile_prepare_index = 0;
	/**
	 * Optional repeated edit-row override.
	 *
	 * @var bool
	 */
	public $author_profile_edit_row_override = false;
	/**
	 * Selected repeated edit-row result.
	 *
	 * @var mixed
	 */
	public $author_profile_edit_row;
	/**
	 * Optional edit-alias result override.
	 *
	 * @var bool
	 */
	public $author_profile_alias_override = false;
	/**
	 * Selected edit-alias result.
	 *
	 * @var mixed
	 */
	public $author_profile_alias_result;
	/**
	 * Raw joined credit rows.
	 *
	 * @var array
	 */
	public $projection_rows = array();
	/**
	 * Inject a joined-read database error.
	 *
	 * @var bool
	 */
	public $projection_fault = false;
	/**
	 * Return the selected malformed raw result.
	 *
	 * @var bool
	 */
	public $projection_override = false;
	/**
	 * Selected joined-read result.
	 *
	 * @var mixed
	 */
	public $projection_result;
	/**
	 * Last persisted compatibility text.
	 *
	 * @var string
	 */
	public $item_projection = 'Before';

	/**
	 * Native result retained until the next acknowledged read.
	 *
	 * @var mixed
	 */
	public mixed $last_result = array();
	/**
	 * Exact native row count.
	 *
	 * @var mixed
	 */
	public mixed $num_rows = 0;
	/**
	 * Current native suppression mode.
	 *
	 * @var bool
	 */
	public bool $suppressed = false;
	/**
	 * Shared finite synchronization faults.
	 *
	 * @var array<string,array<int,string>>
	 */
	public array $sync_faults = array();
	/**
	 * Actual synchronization operation counts.
	 *
	 * @var array<string,int>
	 */
	public array $sync_calls = array();
	/**
	 * Native observations.
	 *
	 * @var list<array{point:string,suppressed:bool,diagnostic:mixed}>
	 */
	public array $sync_observations = array();
	/**
	 * Exact prepared synchronization queries.
	 *
	 * @var array<string,array{kind:string,id:int}>
	 */
	public array $sync_prepared = array();
	/**
	 * Complete initial linked-item result.
	 *
	 * @var mixed
	 */
	public mixed $sync_item_rows = array();
	/**
	 * Override the normal single related item.
	 *
	 * @var bool
	 */
	public bool $sync_item_override = false;
	/**
	 * Exact per-item credit read overrides.
	 *
	 * @var array<int,mixed>
	 */
	public array $sync_credit_rows = array();
	/**
	 * Exact stored postimage overrides.
	 *
	 * @var array<int,mixed>
	 */
	public array $sync_postimages = array();
	/**
	 * Actual synthetic item rows.
	 *
	 * @var array<int,string>
	 */
	public array $sync_items = array(
		501 => 'Before',
		502 => 'Before',
	);
	/**
	 * Actual attempted item updates and native bindings.
	 *
	 * @var list<array>
	 */
	public array $sync_updates = array();
	/**
	 * Initial native suppression fault by actual occurrence.
	 *
	 * @var array<int,string>
	 */
	public array $sync_suppression_faults = array();
	/**
	 * Actual suppression calls.
	 *
	 * @var int
	 */
	public int $sync_suppression_calls = 0;
	/**
	 * Current native synchronization operation awaiting restoration.
	 *
	 * @var string
	 */
	private string $sync_restore_pending = '';

	/**
	 * Observe one actual native synchronization boundary and apply its finite fault.
	 *
	 * @param string $point Fixed native protocol point.
	 * @return string Selected finite outcome.
	 * @throws RuntimeException For a selected native throw.
	 */
	private function sync_fault( string $point ): string {
		$this->sync_calls[ $point ] = ( $this->sync_calls[ $point ] ?? 0 ) + 1;
		$this->sync_observations[]  = array(
			'point'      => $point,
			'suppressed' => $this->suppressed,
			'diagnostic' => $this->last_error,
		);
		$mode                       = $this->sync_faults[ $point ][ $this->sync_calls[ $point ] ] ?? '';
		if ( 'throw' === $mode ) {
			throw new RuntimeException( 'private author credit native exception' );
		}
		if ( 'error' === $mode ) {
			$this->last_error = 'private author credit native diagnostic';
		}
		if ( 'malformed_error' === $mode ) {
			$this->last_error = array( 'private malformed author credit diagnostic' );
		}
		if ( 'idle' === $mode ) {
			$this->transaction_active = false;
		}
		if ( 'unknown' === $mode ) {
			$this->transaction_unknown = true;
		}
		if ( 'global' === $mode ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Replace the synthetic global to prove the captured original cannot redirect synchronization.
			$GLOBALS['wpdb'] = new self();
		}
		if ( 'principal' === $mode ) {
			$GLOBALS['author_current_user_id'] = get_current_user_id() + 1;
		}
		if ( 'editor' === $mode ) {
			$GLOBALS['author_editor'] = empty( $GLOBALS['author_editor'] );
		}
		return $mode;
	}

	/**
	 * Provide native query fields without calling a row or column convenience method.
	 *
	 * @param string $query Exact prepared synchronization SQL.
	 * @return mixed Selected native acknowledgment.
	 */
	private function sync_query( string $query ): mixed {
		$bound                      = $this->sync_prepared[ $query ];
		$point                      = $bound['kind'] . '_rows';
		$this->sync_restore_pending = $point . '_restore';
		$mode                       = $this->sync_fault( $point );
		if ( in_array( $mode, array( 'false', 'stale' ), true ) ) {
			return false;
		}
		if ( 'locks' === $bound['kind'] ) {
			$rows = $this->locked_authors;
		} elseif ( 'pseudonym' === $bound['kind'] ) {
			$rows = $this->merge_pseudonyms;
		} elseif ( 'relationships' === $bound['kind'] ) {
			return $this->fail_relationship_update ? false : $this->merge_ack( $mode, 2 );
		} elseif ( 'items' === $bound['kind'] ) {
			$rows = $this->sync_item_override ? $this->sync_item_rows : array( (object) array( 'item_id' => '501' ) );
		} elseif ( 'postimage' === $bound['kind'] ) {
			$rows = array_key_exists( $bound['id'], $this->sync_postimages ) ? $this->sync_postimages[ $bound['id'] ] : ( isset( $this->sync_items[ $bound['id'] ] ) ? array(
				(object) array(
					'id'          => (string) $bound['id'],
					'item_author' => $this->sync_items[ $bound['id'] ],
				),
			) : array() );
		} elseif ( 'credits' === $bound['kind'] ) {
			$rows = array();
			foreach ( (array) ( $bound['ids'] ?? array() ) as $credit_item_id ) {
				$item_credit_rows = array_key_exists( $credit_item_id, $this->sync_credit_rows )
					? $this->sync_credit_rows[ $credit_item_id ]
					: $this->projection_rows;
				if ( $this->projection_override ) {
					$item_credit_rows = $this->projection_result;
				}
				if ( $this->projection_fault ) {
					$this->last_error = 'injected projection failure';
					$item_credit_rows = array();
				}
				if ( ! is_array( $item_credit_rows ) || ! array_is_list( $item_credit_rows ) ) {
					$rows = $item_credit_rows;
					break;
				}
				foreach ( $item_credit_rows as $item_credit_row ) {
					if ( is_object( $item_credit_row ) ) {
						$item_credit_row          = clone $item_credit_row;
						$item_credit_row->item_id = (string) $credit_item_id;
					}
					$rows[] = $item_credit_row;
				}
			}
		} elseif ( $this->projection_fault ) {
			$this->last_error = 'injected projection failure';
			$rows             = array();
		} elseif ( array_key_exists( $bound['id'], $this->sync_credit_rows ) ) {
			$rows = $this->sync_credit_rows[ $bound['id'] ];
		} elseif ( $this->projection_override ) {
			$rows = $this->projection_result;
		} else {
			$rows = $this->projection_rows;
			usort(
				$rows,
				static function ( $a, $b ): int {
					$order = $a->sort_order <=> $b->sort_order;
					return 0 !== $order ? $order : $a->id <=> $b->id;
				}
			);
		}
		$this->last_result = $rows;
		$this->num_rows    = is_array( $rows ) ? count( $rows ) : 0;
		$count             = $this->num_rows;
		if ( 'count_string' === $mode ) {
			$this->num_rows = (string) $count;
		}
		if ( 'count_float' === $mode ) {
			$this->num_rows = (float) $count;
		}
		if ( 'count_null' === $mode ) {
			$this->num_rows = null;
		}
		if ( 'count_true' === $mode ) {
			$this->num_rows = true;
		}
		if ( 'count_negative' === $mode ) {
			$this->num_rows = -1;
		}
		if ( 'count_mismatch' === $mode ) {
			++$this->num_rows;
		}
		return match ( $mode ) {
			'ack_true' => true,
			'ack_null' => null,
			'ack_string' => (string) $count,
			'ack_float' => (float) $count,
			'ack_negative' => -1,
			'ack_array' => array(),
			'ack_zero' => 0,
			default => $count,
		};
	}

	/**
	 * Native pseudonym read image; SQL collation decides whether a row exists.
	 *
	 * @var mixed
	 */
	public mixed $merge_pseudonyms = array();

	/**
	 * Finite same-driver transaction-state fault after an external merge boundary.
	 *
	 * @var array<string,string>
	 */
	public array $merge_scope_faults = array();

	/**
	 * End or obscure only this original transaction at a fixed callback boundary.
	 *
	 * @param string $point Fixed TOC, preview or references boundary.
	 */
	public function merge_callback_state( string $point ): void {
		$fault = $this->merge_scope_faults[ $point ] ?? '';
		if ( 'idle' === $fault ) {
			$this->transaction_active = false;
		}
		if ( 'unknown' === $fault ) {
			$this->transaction_unknown = true;
		}
	}

	/**
	 * Return one finite native acknowledgment for the shared merge fault machinery.
	 *
	 * @param string $mode Selected fault.
	 * @param mixed  $normal Normal native result.
	 * @return mixed Native acknowledgment.
	 */
	private function merge_ack( string $mode, $normal ): mixed {
		return match ( $mode ) {
			'false', 'stale' => false,
			'ack_true' => true,
			'ack_null' => null,
			'ack_string' => (string) $normal,
			'ack_float' => (float) $normal,
			'ack_array' => array(),
			'ack_negative' => -1,
			'ack_multiple' => 2,
			'ack_zero' => 0,
			default => $normal,
		};
	}

	public function prepare( $query, ...$args ) {
		$sync_kind = match ( true ) {
			str_starts_with( $query, 'SELECT * FROM %i WHERE id IN (' ) => 'locks',
			str_starts_with( $query, 'SELECT id FROM %i WHERE author_id = %d AND alias_name = %s LIMIT 1' ) => 'pseudonym',
			str_starts_with( $query, 'UPDATE IGNORE %i SET author_id' ) => 'relationships',
			str_starts_with( $query, 'SELECT item_id FROM %i WHERE author_id = %d' ) => 'items',
			str_starts_with( $query, 'SELECT r.item_id, a.name, r.display_name FROM %i' ) => 'credits',
			str_starts_with( $query, 'SELECT id, item_author FROM %i WHERE id = %d LIMIT 2' ) => 'postimage',
			default => '',
		};
		$sync_mode = '';
		if ( '' !== $sync_kind ) {
			$this->sync_restore_pending = $sync_kind . '_prepare_restore';
			$sync_mode                  = $this->sync_fault( $sync_kind . '_prepare' );
		}
		$this->prepared[] = array(
			'query' => (string) $query,
			'args'  => $args,
		);
		$delete_point     = match ( true ) {
			'SELECT * FROM %i WHERE id = %d' === $query && 'wp_free_library_items' === ( $args[0] ?? null ) => 'contribution_prepare',
			'SELECT * FROM %i WHERE slug = %s FOR UPDATE' === $query => 'delete_lock_prepare',
			'SELECT COUNT(*) FROM %i WHERE author_id = %d' === $query && 'wp_free_library_item_author_relationships' === ( $args[0] ?? null ) => 'delete_items_prepare',
			'SELECT COUNT(*) FROM %i WHERE author_id = %d' === $query && 'wp_free_library_author_aliases' === ( $args[0] ?? null ) => 'delete_aliases_prepare',
			default => '',
		};
		if ( '' !== $delete_point ) {
			$delete_mode = $this->sync_fault( $delete_point );
			if ( in_array( $delete_mode, array( 'false', 'ack_null', 'ack_true', 'ack_float', 'ack_array', 'empty', 'whitespace' ), true ) ) {
				return match ( $delete_mode ) {
					'false' => false,
					'ack_null' => null,
					'ack_true' => true,
					'ack_float' => 1.0,
					'ack_array' => array(),
					'empty' => '',
					'whitespace' => '   ',
				};
			}
		}
		$is_author_list    = false !== strpos( (string) $query, 'FROM wp_free_library_authors' )
			|| ( false !== strpos( (string) $query, 'FROM %i' ) && isset( $args[0][0] ) && 'wp_free_library_authors' === $args[0][0] );
		$is_count          = false !== strpos( (string) $query, 'COUNT(*)' );
		$is_author_profile = false !== strpos( (string) $query, 'WHERE slug = %s' );
		if ( $is_author_profile && ( '' !== $this->author_profile_initial_fault || '' !== $this->author_profile_edit_fault ) ) {
			$fault = 0 === $this->author_profile_prepare_index ? $this->author_profile_initial_fault : $this->author_profile_edit_fault;
			++$this->author_profile_prepare_index;
			if ( 'prepare-throw' === $fault ) {
				throw new RuntimeException( 'private author profile prepare detail' );
			}
			if ( 'prepare-false' === $fault ) {
				return false;
			}
			if ( 'prepare-null' === $fault ) {
				return null;
			}
			if ( 'prepare-empty' === $fault ) {
				return '';
			}
			if ( 'prepare-whitespace' === $fault ) {
				return '   ';
			}
			if ( 'prepare-global-replace' === $fault ) {
				$GLOBALS['wpdb'] = new Author_Boundary_WPDB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate a hook replacing the global driver during author profile preparation.
			}
		}
		$is_author_profile_alias = false !== strpos( (string) $query, 'SELECT alias_name as name, type FROM %i' )
			|| false !== strpos( (string) $query, 'SELECT author_id, alias_name as name, type FROM %i' )
			|| ( false !== strpos( (string) $query, 'FROM wp_free_library_author_aliases' ) && false === strpos( (string) $query, 'author_alias.author_id' ) );
		if ( $is_author_profile_alias && '' !== $this->author_profile_alias_fault ) {
			if ( 'prepare-throw' === $this->author_profile_alias_fault ) {
				throw new RuntimeException( 'private author alias prepare detail' );
			}
			if ( 'prepare-false' === $this->author_profile_alias_fault ) {
				return false;
			}
			if ( 'prepare-null' === $this->author_profile_alias_fault ) {
				return null;
			}
			if ( 'prepare-empty' === $this->author_profile_alias_fault ) {
				return '';
			}
			if ( 'prepare-whitespace' === $this->author_profile_alias_fault ) {
				return '   ';
			}
			if ( 'prepare-global-replace' === $this->author_profile_alias_fault ) {
				$GLOBALS['wpdb'] = new Author_Boundary_WPDB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate a hook replacing the global driver during author alias preparation.
			}
		}
		if ( $is_author_list && $is_count && 'count-prepare-throw' === $this->author_list_fault ) {
			throw new RuntimeException( 'private prepare detail' );
		}
		if ( $is_author_list && $is_count && 'count-prepare-false' === $this->author_list_fault ) {
			return false;
		}
		if ( $is_author_list && $is_count && 'count-prepare-null' === $this->author_list_fault ) {
			return null;
		}
		if ( $is_author_list && $is_count && 'count-prepare-empty' === $this->author_list_fault ) {
			return '';
		}
		if ( $is_author_list && ! $is_count && 'page-prepare-throw' === $this->author_list_fault ) {
			throw new RuntimeException( 'private prepare detail' );
		}
		if ( $is_author_list && ! $is_count && 'page-prepare-false' === $this->author_list_fault ) {
			return false;
		}
		if ( $is_author_list && ! $is_count && 'page-prepare-null' === $this->author_list_fault ) {
			return null;
		}
		if ( $is_author_list && ! $is_count && 'page-prepare-empty' === $this->author_list_fault ) {
			return '';
		}
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $arg ) {
			$query = preg_replace_callback(
				'/%[ids]/',
				static function ( $match ) use ( $arg ) {
					return '%i' === $match[0] ? (string) $arg : ( '%d' === $match[0] ? (string) (int) $arg : chr( 39 ) . (string) $arg . chr( 39 ) );
				},
				(string) $query,
				1
			);
		}
		if ( '' !== $sync_kind ) {
			$this->sync_prepared[ $query ] = array(
				'kind' => $sync_kind,
				'id'   => (int) ( $args[ 'credits' === $sync_kind ? 2 : 1 ] ?? 0 ),
				'ids'  => 'credits' === $sync_kind ? array_values( array_map( 'intval', array_slice( $args, 2 ) ) ) : array(),
			);
			return match ( $sync_mode ) {
				'false' => false,
				'ack_null' => null,
				'ack_true' => true,
				'ack_float' => 1.0,
				'ack_array' => array(),
				'empty' => '',
				'whitespace' => '   ',
				default => (string) $query,
			};
		}
		return (string) $query;
	}
	public function suppress_errors( $value ) {
		$previous         = $this->suppressed;
		$this->suppressed = (bool) $value;
		++$this->sync_suppression_calls;
		$mode = $this->sync_suppression_faults[ $this->sync_suppression_calls ] ?? '';
		if ( 'throw' === $mode ) {
			throw new RuntimeException( 'private suppression exception' );
		}
		if ( '' !== $this->sync_restore_pending ) {
			$point                      = $this->sync_restore_pending;
			$this->sync_restore_pending = '';
			$mode                       = $this->sync_fault( $point );
		}
		if ( 'ack_null' === $mode ) {
			return null;
		}
		if ( 'error' === $mode ) {
			$this->last_error = 'private suppression diagnostic';
		}
		if ( 'malformed_error' === $mode ) {
			$this->last_error = array( 'private suppression malformed diagnostic' );
		}
		return $previous;
	}
	public function esc_like( $value ) {
		$GLOBALS['author_read_input_effects'][] = 'esc_like';
		return (string) $value; }
	public function query( $query ) {
		$this->queries[] = (string) $query;
		if ( isset( $this->sync_prepared[ $query ] ) ) {
			return $this->sync_query( $query );
		}
		if ( str_starts_with( $query, 'RELEASE SAVEPOINT' ) && ( ! $this->transaction_active || $this->transaction_unknown ) ) {
			return false;
		}
		if ( 'START TRANSACTION' === $query ) {
			$this->transaction_active         = true;
			$this->alias_transaction_preimage = $this->alias_rows;
			if ( 'global-replace' === $this->author_transaction_start_fault ) {
				self::bind_global_database( new Author_Boundary_WPDB() );
			}
			if ( 'malformed-diagnostic' === $this->author_transaction_start_fault ) {
				$this->last_error = array( 'private malformed transaction start diagnostic' );
			}
			if ( 'ack-string' === $this->author_transaction_start_fault ) {
				return '0';
			}
			if ( 'throw' === $this->author_transaction_start_fault ) {
				throw new RuntimeException( 'private transaction start detail' );
			}
		}
		if ( str_starts_with( $query, 'ROLLBACK' ) && true === $this->fail_rollback ) {
			return false;
		}
		if ( str_starts_with( $query, 'ROLLBACK' ) && null !== $this->alias_transaction_preimage ) {
			$this->alias_rows                 = $this->alias_transaction_preimage;
			$this->alias_transaction_preimage = null;
		}
		$commit_mode = '';
		if ( str_starts_with( $query, 'COMMIT' ) ) {
			$this->sync_restore_pending = 'commit_restore';
			$commit_mode                = $this->sync_fault( 'commit' );
			if ( 'false' === $commit_mode ) {
				return false;
			}
		}
		if ( str_starts_with( $query, 'COMMIT' ) || str_starts_with( $query, 'ROLLBACK' ) ) {
			$this->transaction_active         = false;
			$this->alias_transaction_preimage = null;
		}
		if ( 'active' === $commit_mode ) {
			$this->transaction_active = true;
		}
		if ( $this->fail_relationship_update && false !== strpos( (string) $query, 'UPDATE IGNORE' ) ) {
			return false;
		}
		if ( str_starts_with( $query, 'ROLLBACK' ) && 'ack-string' === $this->fail_rollback ) {
			return '0';
		}
		return $this->merge_ack( $commit_mode, 0 );
	}
	/**
	 * Numbers of works by author.
	 *
	 * @var array<int,object>
	 */
	public array $works_rows = array();

	public function get_results( $query, $output = null ) {
		$this->queries[] = (string) $query;
		if ( str_contains( (string) $query, 'FROM wp_free_library_author_identifiers' ) ) {
			return $this->identifier_rows;
		}
		if ( str_starts_with( (string) $query, 'SELECT author_id, works FROM counted_works' ) ) {
			$this->last_error = 'works-read-error' === $this->author_list_fault ? 'private count detail' : '';
			return $this->works_rows;
		}
		if ( false !== strpos( (string) $query, 'FROM wp_free_library_authors' ) && false !== strpos( (string) $query, 'ORDER BY name ASC' ) ) {
			if ( isset( $this->sync_faults['author_page_rows'] ) ) {
				$this->sync_fault( 'author_page_rows' );
			}
			if ( 'page-read-throw' === $this->author_list_fault ) {
				throw new RuntimeException( 'private page read detail' );
			}
			if ( 'page-read-error' === $this->author_list_fault ) {
				$this->last_error = 'private page read detail';
				return array();
			}
			if ( 'page-malformed-diagnostic' === $this->author_list_fault ) {
				$this->last_error = false;
				return $this->collection_authors;
			}
			if ( 'page-global-replace' === $this->author_list_fault ) {
				$this->last_error = 'captured page diagnostic';
				$GLOBALS['wpdb']  = new Author_Boundary_WPDB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate a hook replacing the global driver during the page read.
				return $this->collection_authors;
			}
			return $this->collection_authors;
		}
		if ( str_contains( $query, 'SELECT a.name,' ) ) {
			$this->last_error = $this->projection_fault ? 'injected projection failure' : '';
			if ( $this->projection_fault ) {
				return array();
			}
			if ( $this->projection_override ) {
				return $this->projection_result;
			}
			$rows = $this->projection_rows;
			usort(
				$rows,
				static function ( $a, $b ) use ( $query ) {
					$order = str_contains( $query, 'r.sort_order ASC' ) ? ( $a->sort_order <=> $b->sort_order ) : 0;
					return 0 !== $order ? $order : ( $a->id <=> $b->id );
				}
			);
			return $rows;
		}
		if ( false !== strpos( (string) $query, 'FROM wp_free_library_author_aliases' ) && preg_match( '/WHERE author_id IN \(([^)]*)\)/', (string) $query, $alias_match ) ) {
			if ( 'read-throw' === $this->author_profile_alias_fault ) {
				throw new RuntimeException( 'private author alias read detail' );
			}
			if ( 'read-error' === $this->author_profile_alias_fault ) {
				$this->last_error = 'private author alias read detail';
				return array();
			}
			if ( 'read-malformed-diagnostic' === $this->author_profile_alias_fault ) {
				$this->last_error = array( 'private malformed author alias diagnostic' );
				return $this->alias_rows;
			}
			if ( 'read-false' === $this->author_profile_alias_fault ) {
				return false;
			}
			if ( 'read-shape' === $this->author_profile_alias_fault ) {
				return (object) array();
			}
			if ( 'read-global-replace' === $this->author_profile_alias_fault ) {
				$GLOBALS['wpdb'] = new Author_Boundary_WPDB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate a hook replacing the global driver during the alias read.
				return $this->alias_rows;
			}
			if ( 'read-empty' === $this->author_profile_alias_fault ) {
				return array();
			}
			$alias_ids = array_values( array_filter( array_map( 'intval', explode( ',', $alias_match[1] ) ), static fn( int $id ): bool => $id > 0 ) );
			$alias_out = array();
			foreach ( $alias_ids as $alias_author_id ) {
				foreach ( $this->alias_rows as $alias_row ) {
					$alias_values = is_object( $alias_row ) ? get_object_vars( $alias_row ) : (array) $alias_row;
					$alias_out[]  = (object) array(
						'author_id' => (string) $alias_author_id,
						'name'      => $alias_values['name'] ?? null,
						'type'      => $alias_values['type'] ?? null,
					);
				}
			}
			return $this->author_profile_alias_override ? array() : $alias_out;
		}
		if ( false !== strpos( (string) $query, 'FROM wp_free_library_version_toc_authors r' ) ) {
			$batch_author_ids = array();
			if ( preg_match( '/r\.author_id IN \(([^)]*)\)/', (string) $query, $batch_match ) ) {
				$batch_author_ids = array_values( array_filter( array_map( 'intval', explode( ',', $batch_match[1] ) ), static fn( int $id ): bool => $id > 0 ) );
			}
			sort( $batch_author_ids, SORT_NUMERIC );
			foreach ( $batch_author_ids as $batch_author_id ) {
				$GLOBALS['author_toc_expansions'][] = array( $batch_author_id, 50 );
			}
			$batch_entries = is_array( Free_Library_Version_TOC_Service::$contribution_entries ) ? Free_Library_Version_TOC_Service::$contribution_entries : array();
			$batch_rows    = array();
			foreach ( $batch_author_ids as $batch_author_id ) {
				foreach ( $batch_entries as $batch_entry ) {
					if ( ! is_array( $batch_entry ) || ! isset( $batch_entry['item_id'], $batch_entry['version_id'], $batch_entry['toc_entry_id'] ) || ! is_int( $batch_entry['item_id'] ) || $batch_entry['item_id'] < 1 ) {
						continue;
					}
					$batch_rows[] = (object) array(
						'author_id'    => (string) $batch_author_id,
						'version_id'   => (string) (int) $batch_entry['version_id'],
						'toc_entry_id' => (string) $batch_entry['toc_entry_id'],
						'author_role'  => (string) ( $batch_entry['entry_role'] ?? 'author' ),
						'display_name' => (string) ( $batch_entry['display_name'] ?? '' ),
						'item_id'      => (string) $batch_entry['item_id'],
						'item_title'   => (string) ( $batch_entry['item_title'] ?? '' ),
						'item_slug'    => (string) ( $batch_entry['item_slug'] ?? '' ),
					);
				}
			}
			return $batch_rows;
		}
		if ( false !== strpos( (string) $query, 'FROM wp_free_library_item_versions' ) && preg_match( '/WHERE id IN \(([^)]*)\)/', (string) $query, $version_match ) ) {
			$versions_out = array();
			$batch_entries = is_array( Free_Library_Version_TOC_Service::$contribution_entries ) ? Free_Library_Version_TOC_Service::$contribution_entries : array();
			foreach ( array_map( 'intval', explode( ',', $version_match[1] ) ) as $batch_version_id ) {
				foreach ( $batch_entries as $batch_entry ) {
					if ( is_array( $batch_entry ) && isset( $batch_entry['version_id'], $batch_entry['item_id'] ) && (int) $batch_entry['version_id'] === $batch_version_id ) {
						$versions_out[] = (object) array(
							'id'                => (string) $batch_version_id,
							'item_id'           => (string) (int) $batch_entry['item_id'],
							'readiness_status'  => 'ready',
							'file_type'         => 'pdf',
							'original_filename' => 'fixture-' . $batch_version_id . '.pdf',
							'source_type'       => 'upload',
							'source_value'      => 'fixture-' . $batch_version_id,
							'source_hash'       => str_repeat( 'a', 64 ),
							'is_encrypted'      => '0',
						);
						break;
					}
				}
			}
			return $versions_out;
		}
		if ( false !== strpos( (string) $query, 'FROM wp_free_library_version_tocs' ) && preg_match( '/WHERE version_id IN \(([^)]*)\)/', (string) $query, $version_match ) ) {
			$tocs_out     = array();
			$batch_entries = is_array( Free_Library_Version_TOC_Service::$contribution_entries ) ? Free_Library_Version_TOC_Service::$contribution_entries : array();
			$contributor_ids = array();
			foreach ( $this->collection_authors as $batch_author ) {
				$batch_author_id = is_object( $batch_author ) ? (int) ( $batch_author->id ?? 0 ) : 0;
				if ( $batch_author_id > 0 ) {
					$contributor_ids[ $batch_author_id ] = true;
				}
			}
			foreach ( array_map( 'intval', explode( ',', $version_match[1] ) ) as $batch_version_id ) {
				$toc_entries = array();
				foreach ( $batch_entries as $batch_entry ) {
					if ( ! is_array( $batch_entry ) || ! isset( $batch_entry['version_id'], $batch_entry['toc_entry_id'] ) || (int) $batch_entry['version_id'] !== $batch_version_id ) {
						continue;
					}
					$contributors = array();
					foreach ( array_keys( $contributor_ids ) as $contributor_id ) {
						$contributors[] = array(
							'name'      => (string) ( $batch_entry['display_name'] ?? '' ),
							'role'      => (string) ( $batch_entry['entry_role'] ?? 'author' ),
							'author_id' => $contributor_id,
						);
					}
					$toc_entries[] = array(
						'id'           => (string) $batch_entry['toc_entry_id'],
						'label'        => (string) ( $batch_entry['entry_label'] ?? '' ),
						'contributors' => $contributors,
						'target'       => array(
							'type'       => 'pdf',
							'page'       => max( 1, (int) ( $batch_entry['page'] ?? 1 ) ),
							'page_label' => (string) ( $batch_entry['page_label'] ?? '' ),
						),
						'children'     => array(),
					);
				}
				if ( array() === $toc_entries ) {
					continue;
				}
				$toc_json  = (string) json_encode( $toc_entries, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
				$tocs_out[] = (object) array(
					'version_id'                     => (string) $batch_version_id,
					'published_json'                 => $toc_json,
					'published_content_hash'         => hash( 'sha256', $toc_json ),
					'published_source_fingerprint'   => 'fixture-fingerprint-' . $batch_version_id,
				);
			}
			return $tocs_out;
		}
		if ( false !== strpos( (string) $query, 'FROM wp_free_library_items' ) && preg_match( '/WHERE id IN \(([^)]*)\)/', (string) $query, $item_match ) ) {
			$items_out = array();
			foreach ( array_map( 'intval', explode( ',', $item_match[1] ) ) as $batch_item_id ) {
				if ( isset( $this->contribution_items[ $batch_item_id ] ) && is_object( $this->contribution_items[ $batch_item_id ] ) ) {
					$items_out[] = $this->contribution_items[ $batch_item_id ];
				}
			}
			return $items_out;
		}
		if ( false !== strpos( (string) $query, 'FROM wp_free_library_author_aliases' ) && false !== strpos( (string) $query, 'WHERE author_id =' ) ) {
			if ( 'read-throw' === $this->author_profile_alias_fault ) {
				throw new RuntimeException( 'private author alias read detail' );
			}
			if ( 'read-error' === $this->author_profile_alias_fault ) {
				$this->last_error = 'private author alias read detail';
				return array();
			}
			if ( 'read-malformed-diagnostic' === $this->author_profile_alias_fault ) {
				$this->last_error = array( 'private malformed author alias diagnostic' );
				return $this->alias_rows;
			}
			if ( 'read-false' === $this->author_profile_alias_fault ) {
				return false;
			}
			if ( 'read-shape' === $this->author_profile_alias_fault ) {
				return (object) array();
			}
			if ( 'read-global-replace' === $this->author_profile_alias_fault ) {
				$GLOBALS['wpdb'] = new Author_Boundary_WPDB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate a hook replacing the global driver during the alias read.
				return $this->alias_rows;
			}
			if ( 'read-empty' === $this->author_profile_alias_fault ) {
				return array();
			}
			return $this->author_profile_alias_override ? $this->author_profile_alias_result : $this->alias_rows;
		}
		if ( false !== strpos( (string) $query, 'FOR UPDATE' ) ) {
			return $this->locked_authors;
		}
		if ( false !== strpos( (string) $query, 'version_tocs' ) ) {
			return preg_match( '/version_id > 0\b/', $query ) ? $this->toc_rows : array();
		}
		// The author search also asks the alias table, and reads authors.
		if ( false !== strpos( (string) $query, 'FROM wp_free_library_author_aliases' ) && false === strpos( (string) $query, 'author_alias.author_id' ) ) {
			return $this->alias_rows;
		}
		if ( false !== strpos( (string) $query, 'FROM wp_free_library_authors' ) ) {
			return $this->collection_authors;
		}
		return array();
	}

	/**
	 * Return fixture rows and honor associative output requests.
	 *
	 * @param string      $query  SQL query.
	 * @param string|null $output Requested output format.
	 * @return array|object|null Fixture row or transaction error.
	 * @throws RuntimeException Simulated author-profile read fault.
	 */
	/**
	 * Identifier rows of the person under test.
	 *
	 * @var array<int,array<string,string>>
	 */
	public $identifier_rows = array();
	/**
	 * The one former address that is known, and whose it was.
	 *
	 * @var array{slug:string,author_id:int}|null
	 */
	public $former_address = null;

	public function get_row( $query, $output = null ) {
		$this->queries[] = (string) $query;
		// With a former address known, only the person's present slug finds a record.
		if ( $this->former_address && str_contains( (string) $query, 'FROM wp_free_library_authors' ) && str_contains( (string) $query, 'WHERE slug =' )
			&& ! in_array( $this->author_row->slug, end( $this->prepared )['args'], true ) ) {
			return null;
		}
		if ( 1 === preg_match( '/\ASELECT \* FROM wp_free_library_items WHERE id = ([1-9][0-9]*)\z/', (string) $query, $match ) ) {
			$this->sync_fault( 'contribution_rows' );
			return $this->contribution_items[ (int) $match[1] ] ?? null;
		}
		if ( str_contains( (string) $query, 'WHERE slug =' ) && str_ends_with( (string) $query, 'FOR UPDATE' ) ) {
			$this->sync_fault( 'delete_lock_rows' );
		}
		if ( str_starts_with( $query, 'SHOW ERRORS' ) ) {
			return array( 'Code' => $this->transaction_unknown ? 999 : 1305 );
		}
		if ( false !== strpos( (string) $query, 'FROM wp_free_library_authors' ) && false !== strpos( (string) $query, 'WHERE slug =' ) ) {
			( $GLOBALS['author_context_stage_callback'] )( 'initial_row' );
			$fault = ARRAY_A === $output ? $this->author_profile_edit_fault : $this->author_profile_initial_fault;
			if ( 'read-throw' === $fault ) {
				throw new RuntimeException( 'private author profile read detail' );
			}
			if ( 'read-error' === $fault ) {
				$this->last_error = 'private author profile read detail';
				return null;
			}
			if ( 'read-wp-error' === $fault ) {
				return new WP_Error( 'private_native_error', 'private author SQL detail', array( 'status' => 503 ) );
			}
			if ( 'read-false' === $fault ) {
				return false;
			}
			if ( 'read-shape' === $fault ) {
				return 'malformed author profile row';
			}
			if ( 'read-global-replace' === $fault ) {
				$GLOBALS['wpdb'] = new Author_Boundary_WPDB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate a hook replacing the global driver during an author profile read.
			}
			if ( 'read-absent' === $fault ) {
				return null;
			}
			if ( ARRAY_A === $output ) {
				if ( $this->author_profile_edit_row_override ) {
					return $this->author_profile_edit_row;
				}
				return is_object( $this->author_row ) ? (array) $this->author_row : $this->author_row;
			}
			return $this->author_row;
		}
		if ( ARRAY_A === $output && is_object( $this->author_row ) ) {
			return (array) $this->author_row;
		}
		return $this->author_row;
	}
	/**
	 * Return linked synthetic item IDs.
	 *
	 * @param string $query Item relationship SQL.
	 * @return array Synthetic item IDs.
	 */
	public function get_col( $query ) {
		$this->last_error = '';
		$this->queries[]  = (string) $query;
		return str_contains( $query, 'SELECT item_id' ) ? array( 501 ) : array(); }
	public function get_var( $query ) {
		$this->queries[] = (string) $query;
		if ( $this->former_address && str_contains( (string) $query, 'FROM wp_free_library_author_addresses' ) ) {
			return in_array( $this->former_address['slug'], end( $this->prepared )['args'], true ) ? (string) $this->former_address['author_id'] : null;
		}
		if ( str_starts_with( (string) $query, 'SELECT COUNT(*) FROM wp_free_library_item_author_relationships WHERE author_id =' ) ) {
			$this->sync_fault( 'delete_items_rows' );
			return $this->item_count;
		}
		if ( str_starts_with( (string) $query, 'SELECT COUNT(*) FROM wp_free_library_author_aliases' ) ) {
			$this->sync_fault( 'delete_aliases_rows' );
			if ( 'count-read-error' === $this->author_alias_delete_fault ) {
				$this->last_error = 'private author alias count detail';
				return 0;
			}
			if ( 'count-nonzero' === $this->author_alias_delete_fault ) {
				return 1;
			}
			return count( $this->alias_rows );
		}
		if ( false !== strpos( (string) $query, 'FROM wp_free_library_authors' ) && false !== strpos( (string) $query, 'COUNT(*)' ) ) {
			if ( isset( $this->sync_faults['author_count_rows'] ) ) {
				$this->sync_fault( 'author_count_rows' );
			}
			if ( 'count-read-throw' === $this->author_list_fault ) {
				throw new RuntimeException( 'private count read detail' );
			}
			if ( 'count-read-error' === $this->author_list_fault ) {
				$this->last_error = 'private count read detail';
				return $this->item_count;
			}
			if ( 'count-malformed-diagnostic' === $this->author_list_fault ) {
				$this->last_error = false;
				return $this->item_count;
			}
			if ( 'count-global-replace' === $this->author_list_fault ) {
				$this->last_error = 'captured count diagnostic';
				$GLOBALS['wpdb']  = new Author_Boundary_WPDB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate a hook replacing the global driver during the count read.
				return $this->item_count;
			}
			return $this->item_count;
		}
		if ( false !== strpos( $query, 'information_schema.TABLES' ) ) {
			return 'InnoDB';
		}
		if ( false !== strpos( $query, 'MAX(version_id)' ) || false !== strpos( $query, 'MIN(version_id)' ) ) {
			$this->merge_callback_state( 'toc' );
			return empty( $this->toc_rows ) ? null : 7;
		}
		if ( false !== stripos( (string) $query, 'SHOW TABLES' ) ) {
			if ( $this->toc_probe_failure ) {
				return false;
			}
			return $this->toc_table_exists ? 'wp_free_library_version_toc_authors' : null;
		}
		if ( false !== stripos( (string) $query, 'COUNT(*)' ) && false !== stripos( (string) $query, 'version_toc_authors' ) ) {
			return $this->toc_author_count;
		}
		return false !== strpos( (string) $query, 'COUNT(*)' ) ? $this->item_count : null;
	}
	public function delete( $table, $where, $formats = null ) {
		$this->queries[] = 'DELETE ' . $table;
		if ( 'wp_free_library_author_aliases' === $table ) {
			$deleted_count    = count( $this->alias_rows );
			$this->alias_rows = array();
			if ( 'ack-false' === $this->author_alias_delete_fault ) {
				return false;
			}
			if ( 'ack-string' === $this->author_alias_delete_fault ) {
				return (string) $deleted_count;
			}
			return $deleted_count;
		}
		if ( in_array( $table, array( 'wp_free_library_author_addresses', 'wp_free_library_author_identifiers', 'wp_free_library_author_lookups' ), true ) ) {
			return 0;
		}
		$point = 'wp_free_library_authors' === $table ? 'source_delete' : 'relationship_delete';
		$mode  = $this->sync_fault( $point );
		return $this->merge_ack( $mode, 'wp_free_library_authors' === $table ? $this->author_delete_result : 1 );
	}
	/**
	 * Capture the persisted compatibility projection.
	 *
	 * @param string $table Target table.
	 * @param array  $data Persisted fields.
	 * @param array  $where Target predicate.
	 * @param mixed  $formats Field formats.
	 * @param mixed  $where_formats Predicate formats.
	 * @return mixed Native row count or the selected finite acknowledgment fault.
	 */
	public function update( $table, $data, $where, $formats = null, $where_formats = null ) {
		$this->queries[] = 'UPDATE ' . $table;
		if ( isset( $data['item_author'] ) ) {
			$this->sync_restore_pending = 'update_restore';
			$mode                       = $this->sync_fault( 'update' );
			$this->sync_updates[]       = array( $table, $data, $where, $formats, $where_formats );
			if ( 'false' === $mode ) {
				return false;
			}
			if ( 'noop' !== $mode ) {
				$this->item_projection            = $data['item_author'];
				$this->sync_items[ $where['id'] ] = $data['item_author'];
			}
			return match ( $mode ) {
				'ack_true' => true,
				'ack_null' => null,
				'ack_string' => '1',
				'ack_float' => 1.0,
				'ack_array' => array(),
				'ack_negative' => -1,
				'ack_multiple' => 2,
				'zero', 'noop' => 0,
				'lost_ack' => false,
				default => 1,
			};
		}
		unset( $where, $formats, $where_formats );
		return $this->merge_ack( $this->sync_fault( 'alias_update' ), 2 );
	}
	public function insert( $table, $data ) {
		$this->queries[] = 'INSERT ' . $table;
		return $this->merge_ack( $this->sync_fault( 'alias_insert' ), 1 ); }
}

function register_rest_route( $namespace, $route, $handlers ) {
	foreach ( $handlers as $handler ) {
		$GLOBALS['author_routes'][]         = array( $route, $handler['methods'], $handler['callback'][1], is_array( $handler['permission_callback'] ) ? $handler['permission_callback'][1] : $handler['permission_callback'] );
		$GLOBALS['author_route_handlers'][] = array(
			'route'   => $route,
			'handler' => $handler,
		);
	}
}
/**
 * Approximate the text sanitizer for this finite credit-label fixture.
 *
 * @param mixed $value Scalar credit label.
 * @return string Trimmed text without fixture HTML tags.
 * @throws RuntimeException For the selected backend projection fault.
 */
function sanitize_text_field( $value ) {
	$GLOBALS['author_read_input_effects'][] = 'sanitize';
	if ( 'Sync sanitizer throw' === $value ) {
		throw new RuntimeException( 'private credit sanitizer detail' );
	}
	if ( 'Sync sanitizer replace' === $value ) {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate driver drift during the backend credit projection only.
		$GLOBALS['wpdb'] = new Author_Boundary_WPDB();
	}
	return trim( (string) preg_replace( '/<[^>]*>/', '', (string) $value ) );
}
function __( $value, $domain = null ) {
	return $value; }
function esc_sql( $value ) {
	return addslashes( (string) $value ); }
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
function free_library_is_editor_or_admin() {
	$GLOBALS['author_read_input_effects'][] = 'authority';
	$editor                                 = ! empty( $GLOBALS['author_editor'] );
	( $GLOBALS['author_context_stage_callback'] )( 'editor_authority' );
	return $editor; }
function free_library_current_user_has_member_access() {
	return ! empty( $GLOBALS['author_member_access'] ); }
if ( ! function_exists( 'rest_sanitize_boolean' ) ) {
	function rest_sanitize_boolean( $value ) {
		if ( is_string( $value ) ) {
			$value = strtolower( $value );
			if ( in_array( $value, array( 'false', '0' ), true ) ) {
				$value = false;
			}
		}
		return (bool) $value;
	}
}
function absint( $value ) {
	return abs( (int) $value ); }
function apply_filters( $name, $value, ...$args ) {
	if ( 'free_library_author_merge_preview' === $name ) {
		$GLOBALS['wpdb']->merge_callback_state( 'preview' );
		$GLOBALS['author_merge_events'][] = array( $name, $args );
		if ( 'preview' === ( $GLOBALS['author_merge_replace_at'] ?? '' ) ) {
			Author_Boundary_WPDB::bind_global_database( new Author_Boundary_WPDB() );
		}
		return array( 'preview' => true );
	}
	if ( 'free_library_author_merge_references' === $name ) {
		$GLOBALS['wpdb']->merge_callback_state( 'references' );
		$GLOBALS['author_merge_filter_calls'][] = $args;
		$GLOBALS['author_merge_events'][]       = array( $name, $args );
		if ( 'references' === ( $GLOBALS['author_merge_replace_at'] ?? '' ) ) {
			Author_Boundary_WPDB::bind_global_database( new Author_Boundary_WPDB() );
		}
		return $GLOBALS['author_merge_filter_result'];
	}
	if ( 'free_library_author_delete_guard' === $name ) {
		$GLOBALS['author_delete_guard_calls'][] = $args;
		return $GLOBALS['author_delete_guard'];
	}
	return $value;
}
function do_action( $name, ...$args ) {
	if ( 'free_library_authors_merged' === $name ) {
		$GLOBALS['author_merge_events'][] = array( $name, $args );
		if ( 'throw' === ( $GLOBALS['author_merge_action_fault'] ?? '' ) ) {
			throw new RuntimeException( 'private merge action detail' );
		}
		if ( 'action' === ( $GLOBALS['author_merge_replace_at'] ?? '' ) ) {
			Author_Boundary_WPDB::bind_global_database( new Author_Boundary_WPDB() );
		}
	}
}
function free_library_bump_public_cache_version() {
	++$GLOBALS['author_cache_bumps'];
	if ( 'cache' === ( $GLOBALS['author_merge_replace_at'] ?? '' ) ) {
		Author_Boundary_WPDB::bind_global_database( new Author_Boundary_WPDB() );
	}
}
function wpautop( $value ) {
	return (string) $value; }
function wp_kses_post( $value ) {
	return (string) $value; }
function esc_attr( $value ) {
	return (string) $value; }
/**
 * Record the optional LMS projection without adding course ownership.
 *
 * @param int $author_id Admitted canonical author identity.
 * @return array Empty optional course projection.
 */
function free_library_get_author_lms_courses( $author_id ): array {
	$GLOBALS['author_lms_profile_reads'][] = $author_id;
	( $GLOBALS['author_context_stage_callback'] )( 'lms_courses' );
	return array();
}
function free_library_get_author_permalink( $slug ) {
	( $GLOBALS['author_context_stage_callback'] )( 'author_permalink' );
	return '/library/authors/' . $slug; }
function rest_url( $path ) {
	( $GLOBALS['author_context_stage_callback'] )( 'rest_url' );
	return '/wp-json/' . $path; }
function get_userdata( $id ) {
	$GLOBALS['author_events'][] = array( 'get_userdata', (int) $id );
	( $GLOBALS['author_context_stage_callback'] )( 'get_userdata' );
	return $GLOBALS['author_user'];
}
/**
 * Read the finite actual principal independently from request body bindings.
 *
 * @return int Current synthetic native actor.
 */
function get_current_user_id(): int {
	$GLOBALS['author_read_input_effects'][] = 'principal';
	return $GLOBALS['author_current_user_id'] ?? 0;
}
function get_option( $option, $default = false ) {
	if ( 'free_library_bp_bio_field_name' === $option ) {
		( $GLOBALS['author_context_stage_callback'] )( 'bio_option' );
	}
	return 'free_library_bp_bio_field_name' === $option ? 'Biography' : $default;
}
function bp_members_get_user_url( $id ) {
	$GLOBALS['author_events'][] = array( 'bp_members_get_user_url', (int) $id );
	( $GLOBALS['author_context_stage_callback'] )( 'profile_url' );
	return 'https://network.example/users/' . (int) $id . '/';
}
function get_author_posts_url( $id ) {
	$GLOBALS['author_events'][] = array( 'get_author_posts_url', (int) $id );
	return '/author/' . $id;
}
require_once __DIR__ . '/fixtures/buddypress-profile-visibility.php';
bp_visibility_fixture_reset( 'Biography' );

function bp_is_active( $component ) {
	if ( 'xprofile' === $component ) {
		( $GLOBALS['author_context_stage_callback'] )( 'profile_component' );
	}
	return 'xprofile' === $component ? ! empty( $GLOBALS['author_profile_active'] ) : true; }
function bp_get_profile_field_data( $args ) {
	$GLOBALS['author_provider_events'][] = array( 'profile_field', $args['field'] ?? '', (int) ( $args['user_id'] ?? 0 ) );
	if ( isset( $GLOBALS['author_bio_profile_error'] ) ) {
		throw $GLOBALS['author_bio_profile_error'];
	}
	( $GLOBALS['author_context_stage_callback'] )( 'profile_bio' );
	return $GLOBALS['author_adapter_bio'];
}
/**
 * Observe the caller-owned stored-photo branch.
 *
 * @param string $path Stored path.
 * @return string Synthetic resolved URL.
 */
function free_library_get_local_file_url( $path ) {
	$GLOBALS['author_provider_events'][] = array( 'stored_photo', $path );
	( $GLOBALS['author_context_stage_callback'] )( 'stored_photo' );
	return 'stored-photo:' . $path;
}
/**
 * Unit-only parser shim for admitted avatar strings.
 *
 * @param string $url Provider URL.
 * @return array|false Parsed components.
 */
function wp_parse_url( $url ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.parse_url_parse_url -- Isolated unit substitute for the WordPress parser.
	return parse_url( $url );
}
function bp_core_fetch_avatar( $args ) {
	$type                                = (string) ( $args['type'] ?? '' );
	$GLOBALS['author_provider_events'][] = array( 'avatar', $type, (int) ( $args['item_id'] ?? 0 ) );
	if ( isset( $GLOBALS['author_avatar_errors'][ $type ] ) ) {
		throw $GLOBALS['author_avatar_errors'][ $type ];
	}
	if ( array_key_exists( $type, $GLOBALS['author_avatar_values'] ?? array() ) ) {
		$value = $GLOBALS['author_avatar_values'][ $type ];
		( $GLOBALS['author_context_stage_callback'] )( 'full' === $type ? 'full_avatar' : 'thumb_avatar' );
		return $value;
	}
	( $GLOBALS['author_context_stage_callback'] )( 'full' === $type ? 'full_avatar' : 'thumb_avatar' );
	return 'https://network.example/avatar/' . $type . '/42.jpg';
}
function get_the_author_meta( $field, $user_id ) {
	if ( array_key_exists( 'author_bio_description', $GLOBALS ) || isset( $GLOBALS['author_bio_description_error'] ) ) {
		$GLOBALS['author_provider_events'][] = array( 'wp_description', $field, $user_id );
	}
	if ( isset( $GLOBALS['author_bio_description_error'] ) ) {
		throw $GLOBALS['author_bio_description_error'];
	}
	( $GLOBALS['author_context_stage_callback'] )( 'wp_description' );
	return $GLOBALS['author_bio_description'] ?? '';
}
function free_library_get_public_catalogue_items_for_seo( $args ) {
	return $GLOBALS['author_public_items']; }
function wp_get_attachment_image_url( $id, $size ) {
	return ''; }
function wp_get_attachment_thumb_url( $id ) {
	return ''; }
function rest_ensure_response( $value ) {
	return new WP_REST_Response( $value ); }

function author_assert( $condition, $label ) {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $label . "\n" );
		exit( 1 );
	}
	++$GLOBALS['author_assertions'];
}

$author_response_canaries = array(
	'future_private_locator_canary' => 'private://future-author-profile-locator-secret',
	'future_provider_marker_canary' => 'future-author-profile-provider-marker-secret',
	'future_nested_author_canary'   => array( 'future_nested_author_marker_key' => 'future-nested-author-profile-marker-secret' ),
);

function author_error_is( $value, $code, $status ) {
	return $value instanceof WP_Error && $value->get_error_code() === $code && (int) ( $value->get_error_data()['status'] ?? 0 ) === $status;
}
function author_fixture( $id, $slug, $name ) {
	return (object) array(
		'id'              => $id,
		'slug'            => $slug,
		'name'            => $name,
		'author_type'     => 'custom',
		'network_user_id' => 0,
		'entity_type'     => 'person',
		'bio'             => '',
		'override_bio'    => 0,
		'override_photo'  => 0,
		'is_structured'   => 0,
		'photo_path'      => '',
		'photo_gdrive_id' => '',
		'photo_id'        => 0,
		'og_photo_id'     => 0,
		'og_photo_path'   => '',
	);
}

final class Free_Library_Version_TOC_Service {
	const MAX_JSON_BYTES = 1048576;
	/**
	 * Selected contribution-list result; unrelated cases retain clean emptiness.
	 *
	 * @var mixed
	 */
	public static mixed $contribution_entries = array();
	/**
	 * Finite fault at service construction.
	 *
	 * @var string
	 */
	public static string $constructor_fault = '';
	/**
	 * Finite fault at the existing contribution read.
	 *
	 * @var string
	 */
	public static string $contribution_fault = '';
	/**
	 * Diagnostic observed immediately before each required service read.
	 *
	 * @var list<mixed>
	 */
	public static array $contribution_observations = array();

	/**
	 * Inject only the selected construction dependency fault.
	 */
	public function __construct() {
		self::contribution_dependency_fault( self::$constructor_fault );
	}

	/**
	 * Inject one finite dependency outcome without implementing service behavior.
	 *
	 * @param string $fault Selected fault.
	 * @throws RuntimeException For the selected service failure.
	 */
	private static function contribution_dependency_fault( string $fault ): void {
		if ( 'throw' === $fault ) {
			throw new RuntimeException( 'private contribution service detail' );
		}
		if ( 'global' === $fault ) {
			Author_Boundary_WPDB::bind_global_database( new Author_Boundary_WPDB() );
		}
		if ( 'principal' === $fault ) {
			$GLOBALS['author_current_user_id'] = get_current_user_id() + 1;
		}
		if ( 'editor' === $fault ) {
			$GLOBALS['author_editor'] = empty( $GLOBALS['author_editor'] );
		}
		if ( 'error' === $fault ) {
			$GLOBALS['wpdb']->last_error = 'private contribution service diagnostic';
		}
		if ( 'malformed_error' === $fault ) {
			$GLOBALS['wpdb']->last_error = false;
		}
	}
	public function table_name() {
		return 'wp_free_library_version_tocs'; }
	public function toc_authors_table_name() {
		return 'wp_free_library_version_toc_authors'; }
	public function schema_status() {
		$toc_ready = (bool) $GLOBALS['wpdb']->toc_table_exists;
		$toc_failed = (bool) $GLOBALS['wpdb']->toc_probe_failure;
		return array(
			'table'        => $toc_ready,
			'columns'      => $toc_ready,
			'primary_key'  => $toc_ready,
			'ready'        => $toc_ready && ! $toc_failed,
			'probe_failed' => $toc_failed,
		); }
	public function toc_authors_schema_status() {
		$status = $this->schema_status();
		unset( $status['primary_key'] );
		return $status; }
	public function source_fingerprint( $version ) {
		return 'fixture-fingerprint-' . (int) ( $version->id ?? 0 ); }
	public function verify_stored_entries( string $json, string $hash ): ?array {
		return hash_equals( hash( 'sha256', $json ), $hash ) ? json_decode( $json, true ) : null; }
	public function collect_canonical_author_links( $entries ) {
		$links = array();
		foreach ( $entries as $entry ) {
			foreach ( $entry['contributors'] ?? array() as $credit ) {
				if ( ! empty( $credit['author_id'] ) ) {
					$links[] = $credit;
				}
			}
			$links = array_merge( $links, $this->collect_canonical_author_links( $entry['children'] ?? array() ) );
		}
		return $links;
	}
	public function get_published_entries_for_author( $author_id, $limit ) {
		$GLOBALS['author_toc_expansions'][] = array( (int) $author_id, (int) $limit );
		self::$contribution_observations[]  = $GLOBALS['wpdb']->last_error;
		self::contribution_dependency_fault( self::$contribution_fault );
		return self::$contribution_entries;
	}
}

/**
 * Build a request with a distinct, explicit author route target.
 *
 * @param string              $method Request method.
 * @param string              $slug   Opaque URL route slug.
 * @param array<string,mixed> $params Merged body/query parameters.
 * @return WP_REST_Request Request with separate URL and merged parameters.
 */
function author_route_request( string $method, string $slug, array $params = array() ): WP_REST_Request {
	$request = new WP_REST_Request( $method, '', $params );
	$request->set_url_params( array( 'slug' => $slug ) );
	return $request;
}

$GLOBALS['wpdb'] = new Author_Boundary_WPDB();
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-authors-controller.php';
author_assert( class_exists( 'Free_Library_Directory_Adapter' ), 'Direct author-controller loads must provide the directory adapter dependency.' );
author_assert( class_exists( 'Free_Library_Creator_Presentation_Adapter' ), 'Direct author-controller loads must provide the creator-presentation adapter dependency.' );

$controller = new Free_Library_REST_Authors_Controller();
$controller->register_routes();
$expected_routes = array(
	array( '/authors', WP_REST_Server::READABLE, 'get_authors', '__return_true' ),
	array( '/authors', WP_REST_Server::CREATABLE, 'create_author', 'check_editor_admin_caps' ),
	array( '/authors/merge', WP_REST_Server::CREATABLE, 'merge_authors', 'check_editor_admin_caps' ),
	array( '/authors/ensure-network-user/(?P<user_id>\d+)', WP_REST_Server::CREATABLE, 'ensure_network_user_author', 'check_network_author_identity_permission' ),
	array( '/authors/(?P<slug>[^/]+)/aliases', WP_REST_Server::CREATABLE, 'add_author_alias', 'check_editor_admin_caps' ),
	array( '/authors/(?P<slug>[^/]+)', WP_REST_Server::READABLE, 'get_author', '__return_true' ),
	array( '/authors/(?P<slug>[^/]+)', WP_REST_Server::EDITABLE, 'update_author', 'check_editor_admin_caps' ),
	array( '/authors/(?P<slug>[^/]+)', WP_REST_Server::DELETABLE, 'delete_author', 'check_editor_admin_caps' ),
);
author_assert( $expected_routes === $GLOBALS['author_routes'], 'Authors retain the existing routes and one finite editor alias command.' );
$collection_args = array();
foreach ( $GLOBALS['author_route_handlers'] as $registered ) {
	if ( '/authors' === $registered['route'] && WP_REST_Server::READABLE === $registered['handler']['methods'] ) {
		$collection_args = $registered['handler']['args'] ?? array();
		break;
	}
}
author_assert(
	array( 'view', 'directory' ) === ( $collection_args['context']['enum'] ?? null )
		&& 'view' === ( $collection_args['context']['default'] ?? null ),
	'The author collection context must accept view or directory and default to view.'
);
author_assert( false === $controller->check_editor_admin_caps(), 'The route permission callback must deny non-editors.' );

$author_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-authors-controller.php' );
author_assert( false !== strpos( $author_source, 'Free_Library_Directory_Adapter::public_author_profile_url(' ), 'The public author projection must use the dedicated profile adapter.' );
author_assert( 1 === substr_count( $author_source, 'Free_Library_Directory_Adapter::public_author_profile_url(' ), 'Only the intended public author projection may use the dedicated profile adapter.' );
author_assert( 0 === substr_count( $author_source, 'bp_core_fetch_avatar(' ), 'Author REST controller must delegate avatar-provider calls.' );
author_assert( 0 === substr_count( $author_source, 'bp_get_profile_field_data(' ), 'Author REST controller must delegate profile-provider calls.' );
// The merge has its own class, which holds its hooks.
$author_merge_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-author-merge.php' );
author_assert( 1 === substr_count( $author_merge_source, "'free_library_author_merge_references'" ), 'Author merge contributor hook must remain present.' );
author_assert( 1 === substr_count( $author_source, 'free_library_author_delete_guard' ), 'Author delete contributor hook must remain present.' );

$denied = array(
	array( 'create_author', new WP_REST_Request() ),
	array(
		'merge_authors',
		new WP_REST_Request(
			'POST',
			'',
			array(
				'primary_id' => 1,
				'merge_ids'  => array( 2 ),
			)
		),
	),
	array( 'ensure_network_user_author', new WP_REST_Request( 'POST', '', array( 'user_id' => 4 ) ) ),
	array( 'update_author', new WP_REST_Request( 'POST', '', array( 'slug' => 'one' ) ) ),
	array( 'delete_author', new WP_REST_Request( 'DELETE', '', array( 'slug' => 'one' ) ) ),
);
foreach ( $denied as $call ) {
	$query_count = count( $GLOBALS['wpdb']->queries );
	$result      = $controller->{$call[0]}( $call[1] );
	author_assert( author_error_is( $result, 'rest_forbidden', 403 ) && $query_count === count( $GLOBALS['wpdb']->queries ), $call[0] . ' must repeat editor authority before mutation work.' );
}

$GLOBALS['author_editor']    = true;
$GLOBALS['wpdb']->author_row = null;
$before_create_bumps         = $GLOBALS['author_cache_bumps'];
$before_create_completions   = Free_Library_Public_Cache_Completion::$calls;
$create_lookup_failure       = null;
try {
	$create_lookup_failure = $controller->create_author( new WP_REST_Request( 'POST', '', array( 'name' => 'Created Author' ) ) );
} catch ( Throwable $create_error ) {
	$create_lookup_failure = $create_error;
}
author_assert(
	author_error_is( $create_lookup_failure, 'rest_author_save_unconfirmed', 500 )
		&& 'The author save could not be confirmed.' === $create_lookup_failure->get_error_message()
		&& array( 'status' => 500 ) === $create_lookup_failure->get_error_data()
		&& Free_Library_Public_Cache_Completion::$calls === $before_create_completions + 1
		&& array( array( 'name' => 'Created Author' ) ) === $GLOBALS['author_save_calls']
		&& $before_create_bumps + 1 === $GLOBALS['author_cache_bumps'],
	'A saved author with a failed final lookup returns fixed uncertainty after one checked cache invocation, without repeating the save.'
);
$GLOBALS['wpdb']->author_row = author_fixture( 10, 'created-author', 'Created Author' );
$created                     = $controller->create_author( new WP_REST_Request( 'POST', '', array( 'name' => 'Created Author' ) ) );
author_assert(
	$created instanceof WP_REST_Response && 201 === $created->status && 2 === count( $GLOBALS['author_save_calls'] ) && Free_Library_Public_Cache_Completion::$calls === $before_create_completions + 2,
	'A successfully hydrated created author must retain status 201 and one save per request.'
);
$GLOBALS['author_cache_bumps'] = 0;

$primary                = author_fixture( 1, 'primary', 'Primary' );
$primary->is_structured = '1';
$primary->date_of_birth = '1980-02-03';
$primary->date_of_death = null;
$primary->date_created  = '2020-01-02 03:04:05';
$primary->date_modified = '2025-06-07 08:09:10';
foreach ( $author_response_canaries as $field => $value ) {
	$primary->{$field} = $value;
}
$primary_preimage_for_projection = get_object_vars( $primary );
$source                          = author_fixture( 2, 'source', 'Source' );
$GLOBALS['wpdb']->locked_authors = array( $primary, $source );
$merge                           = $controller->merge_authors(
	new WP_REST_Request(
		'POST',
		'',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( 2, 2, 1 ),
		)
	)
);
author_assert( $merge instanceof WP_REST_Response && 200 === $merge->status, 'A complete locked merge must succeed.' );
author_assert( Free_Library_Public_Cache_Completion::$calls === $before_create_completions + 3, 'A successful merge invokes strict cache completion exactly once.' );
$merge_primary_author_for_canaries = $merge instanceof WP_REST_Response
	? ( $merge->get_data()['primary_author'] ?? null )
	: null;
author_assert(
	is_object( $merge_primary_author_for_canaries )
		&& 1 === ( $merge_primary_author_for_canaries->id ?? null )
		&& 'primary' === ( $merge_primary_author_for_canaries->slug ?? null )
		&& 'Primary' === ( $merge_primary_author_for_canaries->name ?? null )
		&& 'custom' === ( $merge_primary_author_for_canaries->author_type ?? null )
		&& 'person' === ( $merge_primary_author_for_canaries->entity_type ?? null )
		&& '1' === ( $merge_primary_author_for_canaries->is_structured ?? null )
		&& '1980-02-03' === ( $merge_primary_author_for_canaries->date_of_birth ?? null )
		&& array_key_exists( 'date_of_death', (array) $merge_primary_author_for_canaries )
		&& null === $merge_primary_author_for_canaries->date_of_death
		&& '2020-01-02 03:04:05' === ( $merge_primary_author_for_canaries->date_created ?? null )
		&& '2025-06-07 08:09:10' === ( $merge_primary_author_for_canaries->date_modified ?? null ),
	'A successful merge retains its primary author object, native identity and canonical controls/date values.'
);
$expected_primary_projection = $primary_preimage_for_projection;
$actual_primary_projection   = is_object( $merge_primary_author_for_canaries ) ? get_object_vars( $merge_primary_author_for_canaries ) : array();
foreach ( array_merge( array_keys( $author_response_canaries ), array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ) ) as $field ) {
	unset( $expected_primary_projection[ $field ], $actual_primary_projection[ $field ] );
}
author_assert(
	$expected_primary_projection === $actual_primary_projection
		&& get_object_vars( $primary ) === $primary_preimage_for_projection,
	'The merge response preserves every seeded canonical value, type and key order without mutating the original row.'
);
author_assert( 1 === count( $GLOBALS['author_merge_filter_calls'] ) && array( 2 ) === $GLOBALS['author_merge_filter_calls'][0][1], 'External references must receive one normalized complete source-author set.' );
author_assert(
	(bool) array_filter(
		$GLOBALS['wpdb']->queries,
		static function ( $query ) {
			return false !== strpos( $query, 'FOR UPDATE' );
		}
	),
	'A merge must lock the complete author set.'
);
author_assert( in_array( 'COMMIT AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ) && 1 === $GLOBALS['author_cache_bumps'], 'A successful merge must commit before invalidating public caches.' );

$GLOBALS['wpdb']->queries                           = array();
$GLOBALS['author_merge_filter_calls']               = array();
$GLOBALS['wpdb']->locked_authors                    = array( $primary, $source );
$GLOBALS['wpdb']->toc_table_exists                  = true;
$GLOBALS['wpdb']->toc_rows                          = array(
	array(
		'version_id'             => 7,
		'published_json'         => null,
		'published_content_hash' => null,
		'published_bytes'        => null,
		'draft_json'             => '[{"id":"toc_0123456789abcdef01234567","label":"Chapter","contributors":[{"name":"Source","role":"author","author_id":2}],"target":null,"children":[]}]',
	),
);
$GLOBALS['wpdb']->toc_rows[0]['draft_bytes']        = strlen( $GLOBALS['wpdb']->toc_rows[0]['draft_json'] );
$GLOBALS['wpdb']->toc_rows[0]['draft_content_hash'] = hash( 'sha256', $GLOBALS['wpdb']->toc_rows[0]['draft_json'] );
$unindexed_merge                                    = $controller->merge_authors(
	new WP_REST_Request(
		'POST',
		'',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( 2 ),
		)
	)
);
author_assert( author_error_is( $unindexed_merge, 'author_merge_toc_references', 409 ), 'Canonical TOC references must block merge even when the normalized author index is empty.' );
$GLOBALS['wpdb']->queries    = array();
$GLOBALS['wpdb']->author_row = $source;
$unindexed_delete            = $controller->delete_author( author_route_request( 'DELETE', 'source', array( 'slug' => 'source' ) ) );
author_assert( author_error_is( $unindexed_delete, 'rest_author_has_items', 400 ), 'Canonical TOC references must block deletion when the normalized index is empty.' );
author_assert( ! in_array( 'DELETE wp_free_library_authors', $GLOBALS['wpdb']->queries, true ), 'An unindexed canonical author reference must retain the author row.' );
$GLOBALS['wpdb']->toc_rows         = array();
$GLOBALS['wpdb']->toc_author_count = 1;
$toc_referenced_merge              = $controller->merge_authors(
	new WP_REST_Request(
		'POST',
		'',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( 2 ),
		)
	)
);
author_assert( author_error_is( $toc_referenced_merge, 'author_merge_toc_references', 409 ), 'A TOC-referenced source author is refused with an explicit pending-merge conflict.' );
author_assert( empty( $GLOBALS['author_merge_filter_calls'] ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'A TOC-referenced merge is rejected before external reference mutation.' );
author_assert(
	false === (bool) array_filter(
		$GLOBALS['wpdb']->queries,
		static function ( $query ) {
			return false !== strpos( $query, 'UPDATE IGNORE wp_free_library_version_toc_authors' );
		}
	),
	'A TOC-referenced merge never rewrites normalized TOC relations.'
);

$GLOBALS['wpdb']->queries           = array();
$GLOBALS['wpdb']->toc_probe_failure = true;
$probe_failed_merge                 = $controller->merge_authors(
	new WP_REST_Request(
		'POST',
		'',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( 2 ),
		)
	)
);
author_assert( author_error_is( $probe_failed_merge, 'author_merge_failed', 500 ) && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'An unreadable TOC reference probe fails closed and rolls back.' );
$GLOBALS['wpdb']->toc_probe_failure = false;
$GLOBALS['wpdb']->toc_table_exists  = true;
$GLOBALS['wpdb']->toc_author_count  = 0;

$GLOBALS['wpdb']->queries        = array();
$GLOBALS['wpdb']->locked_authors = array( $primary );
$missing_source                  = $controller->merge_authors(
	new WP_REST_Request(
		'POST',
		'',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( 2 ),
		)
	)
);
author_assert( author_error_is( $missing_source, 'author_merge_failed', 409 ) && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'A changing merge set must roll back with a conflict.' );

$GLOBALS['wpdb']->queries       = array();
$GLOBALS['wpdb']->author_row    = $source;
$GLOBALS['author_delete_guard'] = new WP_Error( 'lms_author_in_use', '', array( 'status' => 409 ) );
$external_delete                = $controller->delete_author( author_route_request( 'DELETE', 'source', array( 'slug' => 'source' ) ) );
author_assert( author_error_is( $external_delete, 'lms_author_in_use', 409 ) && array( 'status' => 409 ) === $external_delete->get_error_data() && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'An integration must be able to block deletion of a referenced canonical author.' );

$GLOBALS['wpdb']->queries       = array();
$GLOBALS['author_delete_guard'] = true;
$GLOBALS['wpdb']->item_count    = 1;
$blocked_delete                 = $controller->delete_author( author_route_request( 'DELETE', 'source', array( 'slug' => 'source' ) ) );
author_assert( author_error_is( $blocked_delete, 'rest_author_has_items', 400 ) && array( 'status' => 400 ) === $blocked_delete->get_error_data() && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'Any item relationship, including draft/private data, must block author deletion.' );
author_assert( ! in_array( 'DELETE wp_free_library_authors', $GLOBALS['wpdb']->queries, true ), 'A referenced author must not be deleted.' );

// A person who stands only on what somebody keeps private is nobody, whatever they are referenced by.
foreach ( array( array( array( (int) $source->id ), 'rest_author_not_found', 404 ), array( null, 'db_error', 500 ) ) as list( $untold, $code, $status ) ) {
	$GLOBALS['wpdb']->queries            = array();
	Free_Library_Policy_Service::$untold = $untold;
	$untold_delete                       = $controller->delete_author( author_route_request( 'DELETE', 'source', array( 'slug' => 'source' ) ) );
	author_assert( author_error_is( $untold_delete, $code, $status ) && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ) && ! in_array( 'DELETE wp_free_library_authors', $GLOBALS['wpdb']->queries, true ), 'Somebody the account is not told of must not be deleted, nor said to be in use.' );
}
Free_Library_Policy_Service::$untold = array();

$GLOBALS['wpdb']->queries              = array();
$GLOBALS['wpdb']->item_count           = 0;
$GLOBALS['wpdb']->author_delete_result = 0;
$lost_delete                           = $controller->delete_author( author_route_request( 'DELETE', 'source', array( 'slug' => 'source' ) ) );
author_assert( author_error_is( $lost_delete, 'rest_author_delete_failed', 500 ) && array( 'status' => 500 ) === $lost_delete->get_error_data() && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'A lost author delete must roll back instead of reporting success.' );

$GLOBALS['wpdb']->author_delete_result = 1;
$GLOBALS['wpdb']->locked_authors       = array( $primary, $source );
foreach ( array( 'active', 'unknown' ) as $transaction_state ) {
	$GLOBALS['wpdb']->transaction_active  = 'active' === $transaction_state;
	$GLOBALS['wpdb']->transaction_unknown = 'unknown' === $transaction_state;
	$GLOBALS['wpdb']->queries             = array();
	$blocked_merge                        = $controller->merge_authors(
		new WP_REST_Request(
			'POST',
			'',
			array(
				'primary_id' => 1,
				'merge_ids'  => array( 2 ),
			)
		)
	);
	$blocked_delete                       = $controller->delete_author( author_route_request( 'DELETE', 'source', array( 'slug' => 'source' ) ) );
	author_assert( author_error_is( $blocked_merge, 'author_merge_failed', 500 ) && author_error_is( $blocked_delete, 'rest_author_delete_failed', 500 ) && array( 'status' => 500 ) === $blocked_delete->get_error_data(), 'Caller-owned or unknown transactions must block destructive author operations without a completion marker.' );
	author_assert( ! in_array( 'START TRANSACTION', $GLOBALS['wpdb']->queries, true ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ) && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true ), 'Refusing an inherited transaction must never start or end caller work.' );
}
$GLOBALS['wpdb']->transaction_active  = false;
$GLOBALS['wpdb']->transaction_unknown = false;
$GLOBALS['wpdb']->toc_author_count    = 1;
$GLOBALS['wpdb']->fail_rollback       = true;
$rollback_failure                     = $controller->merge_authors(
	new WP_REST_Request(
		'POST',
		'',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( 2 ),
		)
	)
);
author_assert( author_error_is( $rollback_failure, 'author_merge_failed', 500 ), 'Failed rollback must not be described as a safely completed reference conflict.' );
$GLOBALS['wpdb']->fail_rollback      = false;
$GLOBALS['wpdb']->transaction_active = false;
$GLOBALS['wpdb']->toc_author_count   = 0;
$network_author                      = author_fixture( 3, 'network-author', 'Network Author' );
$network_author->author_type         = 'network';
$network_author->network_user_id     = 42;
$network_author->photo_id            = 987;
$network_author->photo_gdrive_id     = 'legacy-network-photo-drive-id';
$network_author->photo_path          = '/srv/private/library/authors/canonical-network-photo.jpg';
$network_author->og_photo_id         = 654;
$network_author->og_photo_path       = '/srv/private/library/authors/canonical-network-og.jpg';
$GLOBALS['wpdb']->author_row         = $network_author;
$GLOBALS['author_user']              = (object) array(
	'ID'           => 42,
	'display_name' => 'Network Person',
);
$GLOBALS['author_events']            = array();
$GLOBALS['author_editor']            = false;
$public_network_response             = $controller->get_author( new WP_REST_Request( 'GET', '', array( 'slug' => 'network-author' ) ) );
author_assert( $public_network_response instanceof WP_REST_Response && 200 === $public_network_response->status, 'A public Network author GET must retain its successful response shape.' );
author_assert( array() === $GLOBALS['author_item_read_calls'], 'Anonymous author discovery must retain the fixed anonymous-index boundary.' );
$public_network_data = $public_network_response->get_data();
author_assert( 'https://network.example/users/42/' === ( $public_network_data['network_user_link'] ?? null ), 'A public Network author must retain its resolved profile link.' );
author_assert( ! array_key_exists( 'network_user_id', $public_network_data ), 'A public Network author must continue redacting the Network user ID.' );
author_assert(
	array() === array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), array_keys( $public_network_data ) )
		&& 3 === ( $public_network_data['id'] ?? null )
		&& 'network-author' === ( $public_network_data['slug'] ?? null )
		&& 'Network Author' === ( $public_network_data['name'] ?? null )
		&& 'https://network.example/avatar/full/42.jpg' === ( $public_network_data['photo_url'] ?? null ),
	'Public author view omits stored photo markers while preserving canonical identity and resolved photo URL.'
);
author_assert( array( array( 'get_userdata', 42 ), array( 'bp_members_get_user_url', 42 ) ) === $GLOBALS['author_events'], 'Public author preparation must look up the user before invoking the profile provider.' );

$GLOBALS['author_member_access']   = true;
$GLOBALS['author_public_items']    = array();
$GLOBALS['author_actor_items']     = array( (object) array( 'id' => 101 ) );
$GLOBALS['author_item_read_calls'] = array();
$member_network_response           = $controller->get_author( new WP_REST_Request( 'GET', '', array( 'slug' => 'network-author' ) ) );
author_assert( $member_network_response instanceof WP_REST_Response && 200 === $member_network_response->status, 'A member may discover an author through one actor-visible attributed work.' );
author_assert(
	array(
		array(
			'bibliographic_author_ids' => array( 3 ),
			'page'                     => 1,
			'per_page'                 => 1,
		),
	) === $GLOBALS['author_item_read_calls'],
	'Member author detail must use the same canonical bibliographic-author item filter as its resource list.'
);

require_once __DIR__ . '/fixtures/contents-search-stand-in.php';
$GLOBALS['author_actor_items'] = array();
$member_hidden_author          = $controller->get_author( new WP_REST_Request( 'GET', '', array( 'slug' => 'network-author' ) ) );
author_assert( author_error_is( $member_hidden_author, 'rest_author_not_found', 404 ), 'A member cannot discover an author without an actor-visible attributed work.' );

$GLOBALS['author_member_access'] = false;
$GLOBALS['author_public_items']  = array();
$anonymous_hidden_author         = $controller->get_author( new WP_REST_Request( 'GET', '', array( 'slug' => 'network-author' ) ) );
author_assert( author_error_is( $anonymous_hidden_author, 'rest_author_not_found', 404 ), 'An anonymous caller cannot discover an author without an anonymously indexable attributed work.' );

// A person whom only contents lists name, asked of the contents search by
// visitors and members alike once no item credits them.
foreach ( array( false, true ) as $is_member ) {
	$GLOBALS['author_member_access']  = $is_member;
	$GLOBALS['contents_search_asked'] = array();
	$who                              = $is_member ? 'member' : 'visitor';

	$GLOBALS['contents_search_answer'] = true;
	$named                             = $controller->get_author( new WP_REST_Request( 'GET', '', array( 'slug' => 'network-author' ) ) );
	author_assert( $named instanceof WP_REST_Response && 200 === $named->status && array( 3 ) === $GLOBALS['contents_search_asked'], "An entry which the {$who} finds gives its person a page." );

	$GLOBALS['contents_search_answer'] = false;
	$unnamed                           = $controller->get_author( new WP_REST_Request( 'GET', '', array( 'slug' => 'network-author' ) ) );
	author_assert( author_error_is( $unnamed, 'rest_author_not_found', 404 ), "Without an entry the {$who} finds no such person." );

	$GLOBALS['contents_search_answer'] = new WP_Error( 'toc_entries_unavailable', 'Private failure detail', array( 'status' => 503 ) );
	$unread                            = $controller->get_author( new WP_REST_Request( 'GET', '', array( 'slug' => 'network-author' ) ) );
	author_assert( $unread instanceof WP_Error && 'rest_author_not_found' !== $unread->get_error_code() && 'toc_entries_unavailable' !== $unread->get_error_code(), "A failed contents read is not reported to the {$who} as an unknown person." );
}
$GLOBALS['contents_search_answer'] = false;
$GLOBALS['author_member_access']   = false;

$GLOBALS['author_editor']          = true;
$GLOBALS['wpdb']->alias_rows       = array(
	(object) array(
		'name' => 'Single Alias',
		'type' => 'pseudonym',
	),
);
$GLOBALS['author_toc_expansions']  = array();
$single_directory_context_response = $controller->get_author(
	new WP_REST_Request(
		'GET',
		'',
		array(
			'slug'    => 'network-author',
			'context' => 'directory',
		)
	)
);
$single_directory_context_data     = $single_directory_context_response instanceof WP_REST_Response
	? $single_directory_context_response->get_data()
	: array();
author_assert(
	isset( $single_directory_context_data['network_user_id'] )
		&& isset( $single_directory_context_data['aliases'][0]->name )
		&& array_key_exists( 'toc_contributions', $single_directory_context_data )
		&& array( array( 3, 50 ) ) === $GLOBALS['author_toc_expansions'],
	'A directory context query on the single-author route must retain its established full hydration.'
);

$directory_author                         = author_fixture( 11, 'directory-author', 'Directory Author' );
$directory_author->author_type            = 'network';
$directory_author->network_user_id        = 42;
$directory_author->is_structured          = 1;
$directory_author->bio                    = 'Stored biography must not replace the Network profile bio.';
$directory_author->photo_path             = '/srv/private/library/authors/person.jpg';
$directory_author->photo_gdrive_id        = 'private-drive-file-id';
$directory_author->photo_id               = 987;
$directory_author->og_photo_id            = 654;
$directory_author->og_photo_path          = '/srv/private/library/authors/private-og.jpg';
$directory_author->date_of_birth          = '1970-01-02';
$directory_author->date_of_death          = '2020-03-04';
$directory_author->internal_media_locator = 'private-media-reference';
$directory_author->honorific_prefix       = 'Dr';
$directory_author->first_name             = 'Directory';
$directory_author->middle_name            = 'Q';
$directory_author->last_name_prefix       = 'de';
$directory_author->last_name              = 'Author';
$directory_author->honorific_suffix       = 'Jr';
$directory_author->date_created           = '2020-01-02 03:04:05';
$directory_author->date_modified          = '2025-06-07 08:09:10';
$directory_author->network_profile_url    = 'https://network.example/profiles/42/';
foreach ( $author_response_canaries as $field => $value ) {
	$directory_author->{$field} = $value;
}
$GLOBALS['wpdb']->collection_authors = array( $directory_author );
$GLOBALS['wpdb']->alias_rows         = array(
	(object) array(
		'name' => 'A. Penname',
		'type' => 'pseudonym',
	),
);
$GLOBALS['wpdb']->item_count         = 11;
$GLOBALS['author_editor']            = true;
$GLOBALS['wpdb']->collection_authors = array();

$author_boolean_cases = array(
	array( true, true ),
	array( false, false ),
	array( 1, true ),
	array( 0, false ),
	array( -1, true ),
	array( '1', true ),
	array( '0', false ),
	array( 'true', true ),
	array( 'false', false ),
	array( 'FALSE', false ),
	array( 'no', true ),
	array( 'off', true ),
	array( ' false ', true ),
	array( '', false ),
);

$author_boolean_read = new ReflectionMethod( Free_Library_REST_Authors_Controller::class, 'author_boolean_value' );
foreach ( $author_boolean_cases as [ $structured_value, $expected_boolean ] ) {
	author_assert( $expected_boolean === $author_boolean_read->invoke( $controller, $structured_value ), 'Typed request coercion must preserve the native WordPress boolean value.' );
	$GLOBALS['wpdb']->prepared = array();
	$controller->get_authors( new WP_REST_Request( 'GET', '', array( 'is_structured' => $structured_value ) ) );
	$expected_structured = $expected_boolean ? 1 : 0;
	$structured_prepares = array_values(
		array_filter(
			$GLOBALS['wpdb']->prepared,
			static function ( $prepared ) {
				return str_contains( $prepared['query'], 'is_structured = %d' );
			}
		)
	);
	author_assert(
		2 === count( $structured_prepares )
		&& array( array( 'wp_free_library_authors', $expected_structured ) ) === $structured_prepares[0]['args']
		&& array( array( 'wp_free_library_authors', $expected_structured, 100, 0 ) ) === $structured_prepares[1]['args'],
		'Both count and page queries must honor the declared boolean structured filter.'
	);
}
$read_input_snapshot             = static function () {
	$db = $GLOBALS['wpdb'];
	return array( $db, $db->prepared, $db->queries, $db->last_error, Free_Library_Database::$instance_calls, Free_Library_Database::$table_lookups, $GLOBALS['author_read_input_effects'], $GLOBALS['author_events'], $GLOBALS['author_provider_events'], $GLOBALS['author_item_read_calls'], $GLOBALS['author_toc_expansions'] );
};
$invalid_list_inputs             = array(
	'context'       => array( 'edit', 'VIEW', false, 0, array(), new stdClass(), STDIN ),
	'search'        => array( false, true, array(), new stdClass(), INF, NAN, STDIN ),
	'is_structured' => array( 0.0, 0.5, array(), array( false ), new stdClass(), STDIN ),
);
$invalid_page_inputs             = array( true, false, 0.0, 1.5, -1, '-1', '01', '00', '+1', '1.0', ' 1', (string) PHP_INT_MAX . '0', array(), new stdClass(), STDIN );
$invalid_list_inputs['page']     = $invalid_page_inputs;
$invalid_list_inputs['per_page'] = $invalid_page_inputs;
foreach ( $invalid_list_inputs as $field => $invalid_values ) {
	foreach ( $invalid_values as $value ) {
		$before = $read_input_snapshot();
		$result = $controller->get_authors( new WP_REST_Request( 'GET', '', array( $field => $value ) ) );
		author_assert(
			$result instanceof WP_Error && 'rest_invalid_param' === $result->get_error_code() && 'Provide a valid author query parameter.' === $result->get_error_message() && array(
				'status' => 400,
				'field'  => $field,
			) === $result->get_error_data() && $before === $read_input_snapshot(),
			'Invalid collection input returns its fixed field error before manager, authority, formatting, providers or SQL.'
		);
	}
}
$before          = $read_input_snapshot();
$overflow_offset = $controller->get_authors(
	new WP_REST_Request(
		'GET',
		'',
		array(
			'page'     => PHP_INT_MAX,
			'per_page' => 2,
		)
	)
);
author_assert(
	$overflow_offset instanceof WP_Error && array(
		'status' => 400,
		'field'  => 'page',
	) === $overflow_offset->get_error_data() && $before === $read_input_snapshot(),
	'An overflowing offset is refused before any count or page work.'
);
foreach ( array(
	'slug'    => array( null, '', ' ', "\t", false, 0, 0.5, array(), new stdClass(), STDIN ),
	'context' => array( false, 0, 0.5, array(), new stdClass(), STDIN ),
) as $field => $invalid_values ) {
	foreach ( $invalid_values as $value ) {
		$before = $read_input_snapshot();
		$params = array(
			'slug' => 'network-author',
			$field => $value,
		);
		$result = $controller->get_author( new WP_REST_Request( 'GET', '', $params ) );
		author_assert(
			$result instanceof WP_Error && 'rest_invalid_param' === $result->get_error_code() && 'Provide a valid author query parameter.' === $result->get_error_message() && array(
				'status' => 400,
				'field'  => $field,
			) === $result->get_error_data() && $before === $read_input_snapshot(),
			'Invalid profile input returns its fixed field error before every recorded read or effect.'
		);
	}
}
foreach ( array( null, '', 0, '0' ) as $default_alias ) {
	$GLOBALS['wpdb']->prepared = array();
	$result                    = $controller->get_authors(
		new WP_REST_Request(
			'GET',
			'',
			array(
				'context'       => 0 === $default_alias || '0' === $default_alias ? null : $default_alias,
				'page'          => $default_alias,
				'per_page'      => $default_alias,
				'is_structured' => null,
			)
		)
	);
	author_assert( $result instanceof WP_REST_Response && array( array( 'wp_free_library_authors', 100, 0 ) ) === $GLOBALS['wpdb']->prepared[1]['args'] && ! str_contains( $GLOBALS['wpdb']->prepared[0]['query'], 'is_structured' ), 'Null structured input omits the filter and exact zero/empty pagination aliases retain defaults.' );
}
foreach ( array(
	array(
		'page'     => '2',
		'per_page' => '501',
	),
	array(
		'page'     => '1',
		'per_page' => (string) PHP_INT_MAX,
	),
	array(
		'page'     => (string) PHP_INT_MAX,
		'per_page' => 1,
	),
) as $page_input ) {
	$GLOBALS['wpdb']->prepared = array();
	$result                    = $controller->get_authors( new WP_REST_Request( 'GET', '', $page_input ) );
	$expected_per_page         = min( 500, (int) $page_input['per_page'] );
	$offset                    = ( (int) $page_input['page'] - 1 ) * $expected_per_page;
	author_assert( $result instanceof WP_REST_Response && array( array( 'wp_free_library_authors', $expected_per_page, $offset ) ) === $GLOBALS['wpdb']->prepared[1]['args'], 'Canonical positive pages and native maximum integers retain the bounded exact pagination bindings.' );
}
foreach ( array( '', 0, '0', 0.5, ' 0 ' ) as $search_value ) {
	$GLOBALS['wpdb']->prepared = array();
	$result                    = $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'search' => $search_value ) ) );
	$expected_args             = '' === $search_value ? array( 'wp_free_library_authors' ) : array( 'wp_free_library_authors', '%' . $search_value . '%', 'wp_free_library_author_aliases', 'wp_free_library_authors', '%' . $search_value . '%' );
	author_assert( $result instanceof WP_REST_Response && array( $expected_args ) === $GLOBALS['wpdb']->prepared[0]['args'] && ( '' !== $search_value ) === str_contains( $GLOBALS['wpdb']->prepared[0]['query'], 'name LIKE %s' ), 'Collection search keeps exact bytes and literal zero while empty input omits the filter.' );
}
$GLOBALS['wpdb']->prepared = array();
$controller->get_authors( new WP_REST_Request() );
author_assert(
	! array_filter(
		$GLOBALS['wpdb']->prepared,
		static function ( $prepared ) {
			return str_contains( $prepared['query'], 'is_structured = %d' ); }
	),
	'An omitted structured filter must retain both kinds of author.'
);
$GLOBALS['wpdb']->collection_authors = array( $directory_author );
$GLOBALS['author_profile_active']    = true;
$GLOBALS['author_user']              = (object) array(
	'ID'           => 42,
	'display_name' => 'Network Person',
);
$GLOBALS['author_provider_events']   = array();
$GLOBALS['author_toc_expansions']    = array();
$GLOBALS['wpdb']->queries            = array();
$GLOBALS['wpdb']->prepared           = array();
$default_collection_response         = $controller->get_authors(
	new WP_REST_Request(
		'GET',
		'',
		array(
			'search'        => 'Directory',
			'is_structured' => '1',
			'page'          => 2,
			'per_page'      => 5,
		)
	)
);
author_assert( $default_collection_response instanceof WP_REST_Response, 'The default authors collection context must retain a REST response.' );
$default_collection_data = $default_collection_response->get_data()[0] ?? array();
author_assert(
	isset( $default_collection_data['aliases'][0]->name, $default_collection_data['aliases'][0]->type )
		&& 'A. Penname' === $default_collection_data['aliases'][0]->name
		&& 'pseudonym' === $default_collection_data['aliases'][0]->type,
	'The default collection context must retain alias hydration.'
);
author_assert(
	array_key_exists( 'toc_contributions', $default_collection_data )
		&& array( array( 11, 50 ) ) === $GLOBALS['author_toc_expansions'],
	'The default collection context must retain published TOC contribution expansion.'
);
author_assert(
	'1970-01-02' === ( $default_collection_data['date_of_birth'] ?? null )
		&& '/srv/private/library/authors/person.jpg' === ( $default_collection_data['photo_path'] ?? null )
		&& array() === array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), array_keys( $default_collection_data ) ),
	'The editor default response retains its established full canonical author data without stored photo markers.'
);
author_assert(
	11 === ( $default_collection_data['id'] ?? null )
		&& 'Directory Author' === ( $default_collection_data['name'] ?? null )
		&& 'network' === ( $default_collection_data['author_type'] ?? null )
		&& true === ( $default_collection_data['is_structured'] ?? null )
		&& false === ( $default_collection_data['override_bio'] ?? null )
		&& false === ( $default_collection_data['override_photo'] ?? null )
		&& 'Dr' === ( $default_collection_data['honorific_prefix'] ?? null )
		&& 'de' === ( $default_collection_data['last_name_prefix'] ?? null )
		&& 'Author' === ( $default_collection_data['last_name'] ?? null )
		&& 'Jr' === ( $default_collection_data['honorific_suffix'] ?? null )
		&& '2020-01-02 03:04:05' === ( $default_collection_data['date_created'] ?? null )
		&& '2025-06-07 08:09:10' === ( $default_collection_data['date_modified'] ?? null )
		&& 'https://network.example/profiles/42/' === ( $default_collection_data['network_profile_url'] ?? null )
		&& 'https://network.example/users/42/' === ( $default_collection_data['network_user_link'] ?? null )
		&& 'Network Person' === ( $default_collection_data['network_user_name'] ?? null )
		&& 'https://network.example/avatar/full/42.jpg' === ( $default_collection_data['photo_url'] ?? null )
		&& isset( $default_collection_data['_links']['self']['href'], $default_collection_data['_links']['collection']['href'] )
		&& array() === $default_collection_response->get_links(),
	'The default editor collection retains canonical controls, dates, profile links and response-link separation.'
);
author_assert(
	array(
		'X-WP-Total'      => '11',
		'X-WP-TotalPages' => '3',
	) === $default_collection_response->get_headers(),
	'The default collection response must retain total and total-pages headers.'
);
author_assert(
	in_array( array( 'profile_field', 'Biography', 42 ), $GLOBALS['author_provider_events'], true )
		&& in_array( array( 'avatar', 'full', 42 ), $GLOBALS['author_provider_events'], true )
		&& in_array( array( 'avatar', 'thumb', 42 ), $GLOBALS['author_provider_events'], true )
		&& in_array( array( 'get_userdata', 42 ), $GLOBALS['author_events'], true )
		&& in_array( array( 'bp_members_get_user_url', 42 ), $GLOBALS['author_events'], true ),
	'The default editor collection continues to run its reviewed profile, avatar and link providers.'
);
$extract_author_queries        = static function ( $queries ) {
	return array_values(
		array_filter(
			$queries,
			static function ( $query ) {
				return false !== strpos( $query, 'FROM wp_free_library_authors' );
			}
		)
	);
};
$editor_default_author_queries = $extract_author_queries( $GLOBALS['wpdb']->queries );
$default_paged_prepares        = array_values(
	array_filter(
		$GLOBALS['wpdb']->prepared,
		static function ( $prepare ) {
			return false !== strpos( $prepare['query'], 'LIMIT %d OFFSET %d' );
		}
	)
);
author_assert(
	1 === count( $default_paged_prepares )
		&& array( array( 'wp_free_library_authors', '%Directory%', 'wp_free_library_author_aliases', 'wp_free_library_authors', '%Directory%', 1, 5, 5 ) ) === $default_paged_prepares[0]['args'],
	'The default collection must retain search, structured filtering and page-two pagination values.'
);

$GLOBALS['wpdb']->queries          = array();
$GLOBALS['wpdb']->prepared         = array();
$GLOBALS['author_toc_expansions']  = array();
$GLOBALS['author_provider_events'] = array();
$GLOBALS['author_events']          = array();
$directory_collection_response     = $controller->get_authors(
	new WP_REST_Request(
		'GET',
		'',
		array(
			'search'        => 'Directory',
			'is_structured' => '1',
			'page'          => 2,
			'per_page'      => 5,
			'context'       => 'directory',
		)
	)
);
author_assert( $directory_collection_response instanceof WP_REST_Response, 'An editor may read the authors collection in directory context.' );
$directory_collection_data = $directory_collection_response->get_data()[0] ?? array();
$directory_fields          = array_keys( $directory_collection_data );
sort( $directory_fields );
author_assert(
	array( 'bio', 'entity_type', 'id', 'name', 'network_user_avatar', 'permalink', 'photo_url', 'slug', 'works' ) === $directory_fields,
	'Directory context must project only the explicit small allowlist for editors.'
);
author_assert(
	'Network profile biography' === ( $directory_collection_data['bio'] ?? null )
		&& 'https://network.example/avatar/full/42.jpg' === ( $directory_collection_data['photo_url'] ?? null )
		&& 'https://network.example/avatar/thumb/42.jpg' === ( $directory_collection_data['network_user_avatar'] ?? null ),
	'Directory context must retain adapter-backed public biography and avatar hydration.'
);
author_assert(
	array() === array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), array_keys( $directory_collection_data ) ),
	'Editor directory response omits stored photo markers while retaining its established allowlist.'
);
author_assert(
	empty( $GLOBALS['author_toc_expansions'] )
		&& ! (bool) array_filter(
			$GLOBALS['wpdb']->queries,
			static function ( $query ) {
				return false !== strpos( $query, 'wp_free_library_author_aliases' ) && false === strpos( $query, 'author_alias.author_id' );
			}
		),
	'Directory context must skip both alias lookup and published TOC contribution expansion.'
);
author_assert(
	$editor_default_author_queries === $extract_author_queries( $GLOBALS['wpdb']->queries ),
	'Directory context must preserve the same search, structured-filter and pagination SQL as the default context.'
);
author_assert(
	array(
		'X-WP-Total'      => '11',
		'X-WP-TotalPages' => '3',
	) === $directory_collection_response->get_headers(),
	'Directory context must preserve total and total-pages headers.'
);
author_assert(
	in_array( array( 'profile_field', 'Biography', 42 ), $GLOBALS['author_provider_events'], true )
		&& in_array( array( 'avatar', 'full', 42 ), $GLOBALS['author_provider_events'], true )
		&& in_array( array( 'avatar', 'thumb', 42 ), $GLOBALS['author_provider_events'], true ),
	'Directory context must continue using reviewed profile and avatar adapters.'
);

// Returned avatar cells are admitted after each existing provider call.
$avatar_saved_db     = clone $GLOBALS['wpdb'];
$avatar_saved_events = $GLOBALS['author_provider_events'];
$avatar_saved_links  = $GLOBALS['author_events'];
$avatar_saved_toc    = $GLOBALS['author_toc_expansions'];
$avatar_read         = static function ( $mode ) use ( $controller ) {
	if ( in_array( $mode, array( 'view', 'edit' ), true ) ) {
		return $controller->get_author(
			new WP_REST_Request(
				'GET',
				'',
				array(
					'slug'    => 'directory-author',
					'context' => $mode,
				)
			)
		);
	}
	$params = 'directory' === $mode ? array( 'context' => 'directory' ) : array();
	return $controller->get_authors( new WP_REST_Request( 'GET', '', $params ) );
};
$avatar_data         = static function ( $response, $mode ) {
	author_assert( $response instanceof WP_REST_Response, $mode . ': avatar values retain the successful response' );
	$data = $response->get_data();
	return in_array( $mode, array( 'view', 'edit' ), true ) ? $data : $data[0];
};
try {
	$GLOBALS['wpdb']->author_row = clone $directory_author;
	foreach ( array( 'view', 'default-list', 'directory', 'edit' ) as $avatar_mode ) {
		$GLOBALS['author_provider_events'] = array();
		$avatar_baseline                   = $avatar_data( $avatar_read( $avatar_mode ), $avatar_mode );
		$avatar_baseline_events            = $GLOBALS['author_provider_events'];
		unset( $avatar_baseline['photo_url'], $avatar_baseline['network_user_avatar'] );
		foreach ( array(
			array( array( 'unexpected' => true ), 'https://network.example/valid-thumb.jpg', '', 'https://network.example/valid-thumb.jpg' ),
			array( 'https://network.example/valid-full.jpg', 'https://0:@network.example/thumb.jpg', 'https://network.example/valid-full.jpg', '' ),
			array( false, null, false, null ),
			array( null, false, null, false ),
			array( '', '', '', '' ),
		) as $avatar_case ) {
			try {
				$GLOBALS['author_avatar_values']   = array(
					'full'  => $avatar_case[0],
					'thumb' => $avatar_case[1],
				);
				$GLOBALS['author_provider_events'] = array();
				$avatar_result                     = $avatar_data( $avatar_read( $avatar_mode ), $avatar_mode );
				$expected_photo                    = 'edit' === $avatar_mode ? ( empty( $avatar_case[3] ) ? '' : $avatar_case[3] ) : $avatar_case[2];
				author_assert( $expected_photo === $avatar_result['photo_url'] && $avatar_case[3] === $avatar_result['network_user_avatar'], $avatar_mode . ': full and thumbnail cells keep their separate admission and promotion rules' );
				author_assert( $avatar_baseline_events === $GLOBALS['author_provider_events'], $avatar_mode . ': malformed and no-image values preserve exact provider order and count' );
				unset( $avatar_result['photo_url'], $avatar_result['network_user_avatar'] );
				author_assert( json_encode( $avatar_baseline, JSON_UNESCAPED_SLASHES ) === json_encode( $avatar_result, JSON_UNESCAPED_SLASHES ), $avatar_mode . ': canonical identity and all other fields remain unchanged' );
			} finally {
				unset( $GLOBALS['author_avatar_values'], $GLOBALS['author_avatar_errors'] );
			}
		}

		// Stored photo priority still suppresses full avatars; thumbnails remain separate.
		try {
			$GLOBALS['wpdb']->author_row->override_photo = 1;
			$directory_author->override_photo            = 1;
			$GLOBALS['author_avatar_values']             = array( 'thumb' => 'https://network.example/override-thumb.jpg' );
			$GLOBALS['author_avatar_errors']             = array( 'full' => new RuntimeException( 'Full avatar must be skipped.' ) );
			$GLOBALS['author_provider_events']           = array();
			$avatar_result                               = $avatar_data( $avatar_read( $avatar_mode ), $avatar_mode );
			author_assert( 'stored-photo:' . $directory_author->photo_path === $avatar_result['photo_url'] && 'https://network.example/override-thumb.jpg' === $avatar_result['network_user_avatar'], $avatar_mode . ': stored photo override keeps priority and separate thumbnail' );
			author_assert( ! in_array( array( 'avatar', 'full', 42 ), $GLOBALS['author_provider_events'], true ), $avatar_mode . ': override suppresses the full provider' );
		} finally {
			$GLOBALS['wpdb']->author_row->override_photo = 0;
			$directory_author->override_photo            = 0;
			unset( $GLOBALS['author_avatar_values'], $GLOBALS['author_avatar_errors'] );
		}

		foreach ( 'edit' === $avatar_mode ? array( 'thumb' ) : array( 'full', 'thumb' ) as $avatar_throw_type ) {
			try {
				$avatar_error                      = new RuntimeException( 'Selected avatar provider failure.' );
				$GLOBALS['author_avatar_errors']   = array( $avatar_throw_type => $avatar_error );
				$GLOBALS['author_provider_events'] = array();
				$avatar_caught                     = null;
				try {
					$avatar_read( $avatar_mode );
				} catch ( Throwable $error ) {
					$avatar_caught = $error;
				}
				author_assert( $avatar_error === $avatar_caught, $avatar_mode . ': original provider exception identity propagates' );
				$avatar_expected_events = array_slice( $avatar_baseline_events, 0, array_search( array( 'avatar', $avatar_throw_type, 42 ), $avatar_baseline_events, true ) + 1 );
				author_assert( $avatar_expected_events === $GLOBALS['author_provider_events'], $avatar_mode . ': provider throw still stops later provider work' );
			} finally {
				unset( $GLOBALS['author_avatar_values'], $GLOBALS['author_avatar_errors'] );
			}
		}
	}
} finally {
	foreach ( get_object_vars( $avatar_saved_db ) as $key => $value ) {
		$GLOBALS['wpdb']->{$key} = $value;
	}
	$GLOBALS['author_provider_events'] = $avatar_saved_events;
	$GLOBALS['author_events']          = $avatar_saved_links;
	$GLOBALS['author_toc_expansions']  = $avatar_saved_toc;
	unset( $GLOBALS['author_avatar_values'], $GLOBALS['author_avatar_errors'] );
}
// Biography formatting admission preserves caller-owned fallback selection.
$bio_saved_db     = clone $GLOBALS['wpdb'];
$bio_saved_events = $GLOBALS['author_provider_events'];
$bio_saved_links  = $GLOBALS['author_events'];
$bio_saved_toc    = $GLOBALS['author_toc_expansions'];
$bio_saved_value  = $GLOBALS['author_adapter_bio'];
try {
	$GLOBALS['wpdb']->author_row = clone $directory_author;
	foreach ( array( 'view', 'default-list', 'directory' ) as $bio_mode ) {
		foreach ( array(
			array( 7, 'unused fallback', '7', false ),
			array( true, 'unused fallback', '1', false ),
			array( null, 'Fallback biography', 'Fallback biography', true ),
			array( false, 'Fallback biography', 'Fallback biography', true ),
			array( 0, 'Fallback biography', 'Fallback biography', true ),
			array( '0', 'Fallback biography', 'Fallback biography', true ),
			array( '', 'Fallback biography', 'Fallback biography', true ),
			array( array(), 'Fallback biography', 'Fallback biography', true ),
			array( array(), false, '', true ),
		) as $bio_case ) {
			try {
				$GLOBALS['author_adapter_bio']     = $bio_case[0];
				$GLOBALS['author_bio_description'] = $bio_case[1];
				$GLOBALS['author_provider_events'] = array();
				$bio_data                          = $avatar_data( $avatar_read( $bio_mode ), $bio_mode );
				author_assert( $bio_case[2] === $bio_data['bio'] && 11 === $bio_data['id'] && 'directory-author' === $bio_data['slug'] && 'Directory Author' === $bio_data['name'], $bio_mode . ': scalar/fallback biographies retain canonical author identity and formatting' );
				author_assert( $bio_case[3] === in_array( array( 'wp_description', 'description', 42 ), $GLOBALS['author_provider_events'], true ), $bio_mode . ': exactly native empty values select WordPress fallback' );
			} finally {
				unset( $GLOBALS['author_bio_description'] );
			}
		}
		foreach ( array(
			array( array( 'private biography canary' ), 'unused fallback' ),
			array( new stdClass(), 'unused fallback' ),
			array(
				new WP_Error(
					'private_provider_code',
					'private biography canary',
					array(
						'status'  => 418,
						'private' => true,
					)
				),
				'unused fallback',
			),
			array( array(), array( 'private fallback canary' ) ),
			array( false, new stdClass() ),
			array( '', array() ),
		) as $bio_case ) {
			try {
				$GLOBALS['author_adapter_bio']     = $bio_case[0];
				$GLOBALS['author_bio_description'] = $bio_case[1];
				$GLOBALS['author_provider_events'] = array();
				$GLOBALS['author_toc_expansions']  = array();
				$bio_error                         = $avatar_read( $bio_mode );
				author_assert( author_error_is( $bio_error, 'db_error', 500 ) && array( 'status' => 500 ) === $bio_error->get_error_data() && 'The author profile could not be loaded.' === $bio_error->get_error_message(), $bio_mode . ': malformed selected biography returns only fixed profile error without partial output or provider details' );
				$expected_bio_toc = 'default-list' === $bio_mode ? array( array( 11, 50 ) ) : array();
				author_assert( empty( $bio_case[0] ) === in_array( array( 'wp_description', 'description', 42 ), $GLOBALS['author_provider_events'], true ) && $expected_bio_toc === $GLOBALS['author_toc_expansions'], $bio_mode . ': malformed nonempty xProfile never falls back and preloaded list TOC work retains its boundary' );
			} finally {
				unset( $GLOBALS['author_bio_description'] );
			}
		}
		foreach ( array( 'profile', 'description' ) as $bio_throw_source ) {
			try {
				$bio_throw                     = new RuntimeException( 'private biography provider failure' );
				$GLOBALS['author_adapter_bio'] = 'profile' === $bio_throw_source ? 'unused' : array();
				$GLOBALS[ 'author_bio_' . $bio_throw_source . '_error' ] = $bio_throw;
				$GLOBALS['author_toc_expansions']                        = array();
				$bio_caught = null;
				try {
					$avatar_read( $bio_mode );
				} catch ( Throwable $error ) {
					$bio_caught = $error;
				}
				$expected_throw_toc = 'default-list' === $bio_mode ? array( array( 11, 50 ) ) : array();
				author_assert( $bio_throw === $bio_caught && $expected_throw_toc === $GLOBALS['author_toc_expansions'], $bio_mode . ': biography provider exception identity and preloaded list TOC boundary remain unchanged' );
			} finally {
				unset( $GLOBALS['author_bio_profile_error'], $GLOBALS['author_bio_description_error'] );
			}
		}
	}

	// Hidden profile fields suppress the stored bio and the WordPress fallback.
	$hidden_saved_events    = $GLOBALS['author_provider_events'];
	$hidden_saved_principal = $GLOBALS['author_current_user_id'] ?? null;
	try {
		$GLOBALS['author_current_user_id']  = 0;
		bp_visibility_fixture_choose( 42, 'loggedin' );
		$GLOBALS['author_adapter_bio']      = 'Hidden profile biography';
		$GLOBALS['author_bio_description']  = 'Fallback biography';
		$GLOBALS['author_provider_events']  = array();
		$bio_hidden                         = $avatar_data( $avatar_read( 'view' ), 'view' );
		author_assert( '' === $bio_hidden['bio'] && 11 === $bio_hidden['id'], 'A hidden profile field prints no stored or fallback author biography' );
		author_assert( ! in_array( array( 'wp_description', 'description', 42 ), $GLOBALS['author_provider_events'], true ), 'A hidden profile field never requests the WordPress description fallback' );
		author_assert( ! in_array( array( 'profile_field', 'Biography', 42 ), $GLOBALS['author_provider_events'], true ), 'A hidden profile field skips the configured value provider' );

		// The profile has no field with the configured name: the WordPress biography shows, as its own field allows.
		$GLOBALS['author_adapter_bio'] = false;
		foreach ( array( 'public' => true, 'loggedin' => false ) as $level => $shown ) {
			bp_visibility_fixture_reset( 'Another field' );
			bp_visibility_fixture_add_wordpress_biography( 'Bio (required) ', $level );
			bp_visibility_fixture_new_request();
			$bio_unnamed = $avatar_data( $avatar_read( 'view' ), 'view' );
			author_assert( str_contains( $bio_unnamed['bio'], 'Fallback biography' ) === $shown, "An author page shows the WordPress biography for a configured field that does not exist, where its own field is {$level}" );
		}
		bp_visibility_fixture_new_request();
	} finally {
		$GLOBALS['author_provider_events'] = $hidden_saved_events;
		if ( null === $hidden_saved_principal ) {
			unset( $GLOBALS['author_current_user_id'] );
		} else {
			$GLOBALS['author_current_user_id'] = $hidden_saved_principal;
		}
		unset( $GLOBALS['author_bio_description'] );
		bp_visibility_fixture_reset( 'Biography' );
	}

	// Explicit edit uses canonical biography, and stored override suppresses providers.
	$GLOBALS['author_adapter_bio'] = array( 'unused malformed provider' );
	$bio_edit                      = $avatar_data( $avatar_read( 'edit' ), 'edit' );
	author_assert( $directory_author->bio === $bio_edit['bio'], 'Explicit edit preserves canonical biography despite malformed optional profile value' );
	try {
		$GLOBALS['wpdb']->author_row->override_bio = 1;
		$directory_author->override_bio            = 1;
		$GLOBALS['author_bio_profile_error']       = new RuntimeException( 'Stored biography override must skip the provider.' );
		$bio_override                              = $avatar_data( $avatar_read( 'view' ), 'view' );
		author_assert( $directory_author->bio === $bio_override['bio'], 'Stored biography override retains priority and suppresses profile provider' );
	} finally {
		$directory_author->override_bio = 0;
		unset( $GLOBALS['author_bio_profile_error'] );
	}
} finally {
	foreach ( get_object_vars( $bio_saved_db ) as $key => $value ) {
		$GLOBALS['wpdb']->{$key} = $value;
	}
	$GLOBALS['author_adapter_bio']     = $bio_saved_value;
	$GLOBALS['author_provider_events'] = $bio_saved_events;
	$GLOBALS['author_events']          = $bio_saved_links;
	$GLOBALS['author_toc_expansions']  = $bio_saved_toc;
	unset( $GLOBALS['author_bio_description'], $GLOBALS['author_bio_profile_error'], $GLOBALS['author_bio_description_error'] );
}
$GLOBALS['author_editor']           = false;
$GLOBALS['wpdb']->queries           = array();
$GLOBALS['wpdb']->prepared          = array();
$anonymous_default_response         = $controller->get_authors(
	new WP_REST_Request(
		'GET',
		'',
		array(
			'search'        => 'Directory',
			'is_structured' => '1',
			'page'          => 2,
			'per_page'      => 5,
		)
	)
);
$anonymous_default_author_queries   = $extract_author_queries( $GLOBALS['wpdb']->queries );
$GLOBALS['wpdb']->queries           = array();
$GLOBALS['wpdb']->prepared          = array();
$GLOBALS['author_toc_expansions']   = array();
$anonymous_directory_response       = $controller->get_authors(
	new WP_REST_Request(
		'GET',
		'',
		array(
			'search'        => 'Directory',
			'is_structured' => '1',
			'page'          => 2,
			'per_page'      => 5,
			'context'       => 'directory',
		)
	)
);
$anonymous_directory_author_queries = $extract_author_queries( $GLOBALS['wpdb']->queries );
$anonymous_default_data             = $anonymous_default_response->get_data()[0] ?? array();
$anonymous_directory_data           = $anonymous_directory_response->get_data()[0] ?? array();
author_assert(
	$anonymous_default_author_queries === $anonymous_directory_author_queries
		&& count( $anonymous_directory_author_queries ) === 2
		&& false !== strpos( $anonymous_directory_author_queries[0], 'EXISTS (' ),
	'Anonymous directory reads must retain the policy-owned author predicate and use the default context query constraints.'
);
author_assert(
	$anonymous_default_response instanceof WP_REST_Response
		&& $anonymous_directory_response instanceof WP_REST_Response
		&& array(
			'X-WP-Total'      => '11',
			'X-WP-TotalPages' => '3',
		) === $anonymous_directory_response->get_headers(),
	'Anonymous paging responses must retain their total headers in directory context.'
);
author_assert(
	array() === array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), array_keys( $anonymous_default_data ) )
		&& array() === array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), array_keys( $anonymous_directory_data ) )
		&& 11 === ( $anonymous_default_data['id'] ?? null )
		&& 'directory-author' === ( $anonymous_default_data['slug'] ?? null )
		&& 'Directory Author' === ( $anonymous_default_data['name'] ?? null )
		&& 'https://network.example/avatar/full/42.jpg' === ( $anonymous_default_data['photo_url'] ?? null )
		&& 11 === ( $anonymous_directory_data['id'] ?? null )
		&& 'directory-author' === ( $anonymous_directory_data['slug'] ?? null )
		&& 'Directory Author' === ( $anonymous_directory_data['name'] ?? null ),
	'Anonymous author view and directory projections omit stored markers while preserving their existing identity and photo projections.'
);

$GLOBALS['author_editor']         = true;
$GLOBALS['author_profile_active'] = false;
$GLOBALS['author_user']           = false;

foreach ( array( 0, '0', 23, '23', PHP_INT_MAX, (string) PHP_INT_MAX ) as $author_count ) {
	$author_list_db                     = $GLOBALS['wpdb'];
	$author_list_db->queries            = array();
	$author_list_db->prepared           = array();
	$author_list_db->item_count         = $author_count;
	$author_list_db->collection_authors = array();
	$author_list_db->last_error         = 'stale diagnostic must be cleared';
	$author_response                    = $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'per_page' => 10 ) ) );
	$numeric_author_count               = (int) $author_count;
	$expected_total_pages               = (string) ( intdiv( $numeric_author_count, 10 ) + ( 0 === $numeric_author_count % 10 ? 0 : 1 ) );
	author_assert(
		$author_response instanceof WP_REST_Response
			&& array() === $author_response->get_data()
			&& array(
				'X-WP-Total'      => (string) $author_count,
				'X-WP-TotalPages' => $expected_total_pages,
			) === $author_response->get_headers(),
		'Author-list reads must accept native and canonical string totals, clear stale diagnostics, and preserve string headers.'
	);
}
$author_list_db                     = $GLOBALS['wpdb'];
$author_list_db->queries            = array();
$author_list_db->prepared           = array();
$author_list_db->item_count         = PHP_INT_MAX;
$author_list_db->collection_authors = array();
$author_response                    = $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'per_page' => 500 ) ) );
$expected_max_pages                 = intdiv( PHP_INT_MAX, 500 ) + ( 0 === PHP_INT_MAX % 500 ? 0 : 1 );
author_assert(
	$author_response instanceof WP_REST_Response
		&& array(
			'X-WP-Total'      => (string) PHP_INT_MAX,
			'X-WP-TotalPages' => (string) $expected_max_pages,
		) === $author_response->get_headers(),
	'Author-list pagination must calculate the maximum native total without float overflow.'
);

$invalid_author_totals = array(
	false,
	null,
	true,
	1.5,
	-1,
	'-1',
	'',
	'00',
	'+1',
	' 1',
	'999999999999999999999999999999999999999999999999999999999999',
	array(),
	(object) array(),
	new WP_Error( 'db_error', 'untrusted count message', array( 'status' => 500 ) ),
);
foreach ( $invalid_author_totals as $invalid_author_total ) {
	$author_list_db                    = $GLOBALS['wpdb'];
	$author_list_db->queries           = array();
	$author_list_db->prepared          = array();
	$author_list_db->item_count        = $invalid_author_total;
	$author_list_db->last_error        = '';
	$GLOBALS['author_cache_bumps']     = 0;
	$GLOBALS['author_events']          = array();
	$GLOBALS['author_provider_events'] = array();
	$GLOBALS['author_toc_expansions']  = array();
	$GLOBALS['author_save_calls']      = array();
	$result                            = $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'search' => 'count-boundary' ) ) );
	author_assert(
		author_error_is( $result, 'db_error', 500 )
			&& 'The author list could not be loaded.' === $result->get_error_message()
			&& array( 'status' => 500 ) === $result->get_error_data()
			&& 1 === count( $author_list_db->queries )
			&& false !== strpos( $author_list_db->queries[0], 'COUNT(*)' )
			&& 0 === $GLOBALS['author_cache_bumps']
			&& array() === $GLOBALS['author_events']
			&& array() === $GLOBALS['author_provider_events']
			&& array() === $GLOBALS['author_toc_expansions']
			&& array() === $GLOBALS['author_save_calls'],
		'Invalid author-list totals must fail with one finite error before the page read.'
	);
}

foreach ( array( 'count-prepare-false', 'count-prepare-null', 'count-prepare-empty', 'count-prepare-throw', 'count-read-throw', 'count-read-error', 'count-malformed-diagnostic' ) as $author_count_fault ) {
	$author_list_db                    = $GLOBALS['wpdb'];
	$author_list_db->queries           = array();
	$author_list_db->prepared          = array();
	$author_list_db->last_error        = '';
	$author_list_db->author_list_fault = $author_count_fault;
	$GLOBALS['author_cache_bumps']     = 0;
	$GLOBALS['author_events']          = array();
	$GLOBALS['author_provider_events'] = array();
	$GLOBALS['author_toc_expansions']  = array();
	$GLOBALS['author_save_calls']      = array();
	$result                            = $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'search' => 'count-fault' ) ) );
	$count_read_attempted              = in_array( $author_count_fault, array( 'count-read-throw', 'count-read-error', 'count-malformed-diagnostic' ), true );
	author_assert(
		author_error_is( $result, 'db_error', 500 )
			&& 'The author list could not be loaded.' === $result->get_error_message()
			&& array( 'status' => 500 ) === $result->get_error_data()
			&& ( $count_read_attempted ? 1 === count( $author_list_db->queries ) && false !== strpos( $author_list_db->queries[0], 'COUNT(*)' ) : 0 === count( $author_list_db->queries ) )
			&& 0 === $GLOBALS['author_cache_bumps']
			&& array() === $GLOBALS['author_events']
			&& array() === $GLOBALS['author_provider_events']
			&& array() === $GLOBALS['author_toc_expansions']
			&& array() === $GLOBALS['author_save_calls'],
		'Failed author-list count preparation or execution must stop before the page query and redact database details: ' . $author_count_fault
	);
}

$valid_first_author                  = author_fixture( 21, 'valid-first-author', 'Valid First Author' );
$valid_first_author->author_type     = 'network';
$valid_first_author->network_user_id = 42;
$malformed_author_pages              = array(
	null,
	false,
	'not-an-array',
	(object) array(),
	array( 'row' => author_fixture( 21, 'sparse-author', 'Sparse Author' ) ),
	array( 1 => author_fixture( 21, 'sparse-author', 'Sparse Author' ) ),
	array( $valid_first_author, 'malformed-second-row' ),
);
foreach ( $malformed_author_pages as $malformed_author_page ) {
	$author_list_db                     = $GLOBALS['wpdb'];
	$author_list_db->queries            = array();
	$author_list_db->prepared           = array();
	$author_list_db->last_error         = '';
	$author_list_db->item_count         = 1;
	$author_list_db->collection_authors = $malformed_author_page;
	$author_list_db->author_list_fault  = '';
	$GLOBALS['author_cache_bumps']      = 0;
	$GLOBALS['author_events']           = array();
	$GLOBALS['author_provider_events']  = array();
	$GLOBALS['author_toc_expansions']   = array();
	$GLOBALS['author_save_calls']       = array();
	$GLOBALS['author_profile_active']   = true;
	$GLOBALS['author_user']             = (object) array(
		'ID'           => 42,
		'display_name' => 'Network Person',
	);
	$result                             = $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'context' => 'directory' ) ) );
	author_assert(
		author_error_is( $result, 'db_error', 500 )
			&& 'The author list could not be loaded.' === $result->get_error_message()
			&& array( 'status' => 500 ) === $result->get_error_data()
			&& 2 === count( $author_list_db->queries )
			&& false !== strpos( $author_list_db->queries[0], 'COUNT(*)' )
			&& false !== strpos( $author_list_db->queries[1], 'LIMIT ' )
			&& array() === $GLOBALS['author_provider_events']
			&& array() === $GLOBALS['author_events']
			&& array() === $GLOBALS['author_toc_expansions']
			&& 0 === $GLOBALS['author_cache_bumps']
			&& array() === $GLOBALS['author_save_calls'],
		'Malformed author pages must fail as a whole before any row is decorated.'
	);
}
$GLOBALS['author_profile_active'] = false;
$GLOBALS['author_user']           = false;


foreach ( array( 'page-prepare-false', 'page-prepare-null', 'page-prepare-empty', 'page-prepare-throw', 'page-read-throw', 'page-read-error', 'page-malformed-diagnostic' ) as $author_page_fault ) {
	$author_list_db                    = $GLOBALS['wpdb'];
	$author_list_db->queries           = array();
	$author_list_db->prepared          = array();
	$author_list_db->last_error        = '';
	$author_list_db->item_count        = 1;
	$author_list_db->author_list_fault = $author_page_fault;
	$GLOBALS['author_cache_bumps']     = 0;
	$GLOBALS['author_events']          = array();
	$GLOBALS['author_provider_events'] = array();
	$GLOBALS['author_toc_expansions']  = array();
	$GLOBALS['author_save_calls']      = array();
	$result                            = $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'search' => 'page-fault' ) ) );
	$page_read_attempted               = in_array( $author_page_fault, array( 'page-read-throw', 'page-read-error', 'page-malformed-diagnostic' ), true );
	author_assert(
		author_error_is( $result, 'db_error', 500 )
			&& 'The author list could not be loaded.' === $result->get_error_message()
			&& array( 'status' => 500 ) === $result->get_error_data()
			&& ( $page_read_attempted ? 2 === count( $author_list_db->queries ) && false !== strpos( $author_list_db->queries[1], 'LIMIT ' ) : 1 === count( $author_list_db->queries ) )
			&& array() === $GLOBALS['author_provider_events']
			&& array() === $GLOBALS['author_toc_expansions']
			&& 0 === $GLOBALS['author_cache_bumps']
			&& array() === $GLOBALS['author_save_calls'],
		'Failed author-list page preparation or execution must return a redacted whole-list error without decoration: ' . $author_page_fault
	);
}

$author_list_db                     = $GLOBALS['wpdb'];
$author_list_db->queries            = array();
$author_list_db->prepared           = array();
$author_list_db->last_error         = '';
$author_list_db->item_count         = 1;
$author_list_db->collection_authors = array();
$author_list_db->author_list_fault  = 'page-read-error';
$GLOBALS['author_cache_bumps']      = 0;
$GLOBALS['author_events']           = array();
$GLOBALS['author_provider_events']  = array();
$GLOBALS['author_toc_expansions']   = array();
$GLOBALS['author_save_calls']       = array();
$result                             = $controller->get_authors( new WP_REST_Request() );
author_assert(
	author_error_is( $result, 'db_error', 500 )
		&& 'The author list could not be loaded.' === $result->get_error_message()
		&& array( 'status' => 500 ) === $result->get_error_data()
		&& 2 === count( $author_list_db->queries )
		&& array() === $GLOBALS['author_provider_events']
		&& 0 === $GLOBALS['author_cache_bumps']
		&& array() === $GLOBALS['author_events']
		&& array() === $GLOBALS['author_toc_expansions']
		&& array() === $GLOBALS['author_save_calls'],
	'A database error paired with an empty page must not be mistaken for a successful empty author list.'
);

$author_list_db                     = $GLOBALS['wpdb'];
$author_list_db->queries            = array();
$author_list_db->prepared           = array();
$author_list_db->last_error         = '';
$author_list_db->item_count         = 0;
$author_list_db->collection_authors = array();
$author_list_db->author_list_fault  = '';
$author_response                    = $controller->get_authors( new WP_REST_Request() );
author_assert(
	$author_response instanceof WP_REST_Response
		&& array() === $author_response->get_data()
		&& array(
			'X-WP-Total'      => '0',
			'X-WP-TotalPages' => '0',
		) === $author_response->get_headers(),
	'A genuine empty author page with a zero total remains a successful empty response.'
);

$author_list_db->item_count         = 2;
$author_list_db->collection_authors = array( author_fixture( 31, 'much-read', 'Much Read' ), author_fixture( 32, 'without-works', 'Without Works' ) );
$author_list_db->works_rows         = array( (object) array( 'author_id' => '31', 'works' => '12' ) );
foreach ( array( 'name', 'works' ) as $author_order ) {
	$author_list_db->queries = array();
	$author_response         = $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'context' => 'directory', 'orderby' => $author_order ) ) );
	author_assert( $author_response instanceof WP_REST_Response && array( 12, 0 ) === array_column( $author_response->get_data(), 'works' ), 'The directory says how many works there are of each person: ' . $author_order );
	author_assert( 1 === count( preg_grep( '/^SELECT author_id, works FROM counted_works WHERE author_id IN \(31,32\)/', $author_list_db->queries ) ), 'Works are counted for the people of the page alone: ' . $author_order );
	$sorted = preg_grep( '/LEFT JOIN \(SELECT author_id, works FROM counted_works.*\) author_works ON author_works\.author_id = .+ ORDER BY COALESCE\(author_works\.works, 0\) DESC, name ASC, id ASC LIMIT/s', $author_list_db->queries );
	author_assert( ( 'works' === $author_order ? 1 : 0 ) === count( $sorted ), 'Most works come first only when asked for: ' . $author_order );
}
author_assert( author_error_is( $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'orderby' => 'photo' ) ) ), 'rest_invalid_param', 400 ), 'Another order is refused.' );
$author_list_db->author_list_fault = 'works-read-error';
author_assert( author_error_is( $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'context' => 'directory' ) ) ), 'db_error', 500 ), 'Works that could not be counted are not said to be none.' );
author_assert( $controller->get_authors( new WP_REST_Request() ) instanceof WP_REST_Response, 'Other lists of people do not count works.' );
$author_list_db->author_list_fault          = '';
Free_Library_Policy_Service::$works_known = false;
author_assert( author_error_is( $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'context' => 'directory', 'orderby' => 'works' ) ) ), 'db_error', 500 ), 'A count that cannot be asked for fails as the list does.' );
Free_Library_Policy_Service::$works_known = true;
$author_list_db->works_rows               = array();

$GLOBALS['author_profile_active']  = true;
$GLOBALS['author_user']            = (object) array(
	'ID'           => 42,
	'display_name' => 'Network Person',
);
$edit_author                       = author_fixture( 12, 'edit-marker-author', 'Edit Marker Author' );
$edit_author->author_type          = 'network';
$edit_author->network_user_id      = 42;
$edit_author->photo_id             = 777;
$edit_author->photo_gdrive_id      = 'legacy-edit-photo-drive-id';
$edit_author->photo_path           = '/srv/private/library/authors/edit-canonical.jpg';
$edit_author->og_photo_id          = 778;
$edit_author->og_photo_path        = '/srv/private/library/authors/edit-canonical-og.jpg';
$GLOBALS['wpdb']->author_row       = $edit_author;
$GLOBALS['wpdb']->alias_rows       = array(
	(object) array(
		'name' => 'Edit Alias',
		'type' => 'pseudonym',
	),
);
$GLOBALS['wpdb']->queries          = array();
$GLOBALS['wpdb']->prepared         = array();
$GLOBALS['wpdb']->last_error       = 'stale profile diagnostic';
$GLOBALS['author_events']          = array();
$GLOBALS['author_provider_events'] = array();
$GLOBALS['author_toc_expansions']  = array();
$GLOBALS['author_editor']          = true;
$edit_author_response              = $controller->get_author(
	new WP_REST_Request(
		'GET',
		'',
		array(
			'slug'    => 'edit-marker-author',
			'context' => 'edit',
		)
	)
);
author_assert( $edit_author_response instanceof WP_REST_Response, 'Editor author edit response must retain its successful REST shape.' );
$edit_author_data                 = $edit_author_response->get_data();
$edit_author_semantics            = $edit_author_data;
$edit_author_semantics['aliases'] = array_map( 'get_object_vars', $edit_author_data['aliases'] );
$edit_author_semantics['identifiers'] = (array) ( $edit_author_data['identifiers'] ?? null );
author_assert(
	array() === array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), array_keys( $edit_author_data ) )
		&& 12 === ( $edit_author_data['id'] ?? null )
		&& 'edit-marker-author' === ( $edit_author_data['slug'] ?? null )
		&& 'Edit Marker Author' === ( $edit_author_data['name'] ?? null )
		&& '/srv/private/library/authors/edit-canonical.jpg' === ( $edit_author_data['photo_path'] ?? null )
		&& '/srv/private/library/authors/edit-canonical-og.jpg' === ( $edit_author_data['og_photo_path'] ?? null )
		&& 'https://network.example/avatar/thumb/42.jpg' === ( $edit_author_data['photo_url'] ?? null )
		&& isset( $edit_author_data['aliases'][0]->name ),
	'Editor author edit response omits stored markers while retaining canonical paths, resolved URL, aliases and identity.'
);
author_assert(
	array(
		'id'                  => 12,
		'slug'                => 'edit-marker-author',
		'name'                => 'Edit Marker Author',
		'author_type'         => 'network',
		'network_user_id'     => 42,
		'bio'                 => '',
		'override_bio'        => false,
		'photo_path'          => '/srv/private/library/authors/edit-canonical.jpg',
		'og_photo_path'       => '/srv/private/library/authors/edit-canonical-og.jpg',
		'override_photo'      => false,
		'entity_type'         => 'person',
		'is_structured'       => false,
		'honorific_prefix'    => '',
		'first_name'          => '',
		'middle_name'         => '',
		'last_name_prefix'    => '',
		'last_name'           => '',
		'honorific_suffix'    => '',
		'date_of_birth'       => '',
		'date_of_death'       => '',
		'photo_url'           => 'https://network.example/avatar/thumb/42.jpg',
		'network_user_avatar' => 'https://network.example/avatar/thumb/42.jpg',
		'network_user_name'   => 'Network Person',
		'bio_credit'          => null,
		'aliases'             => array(
			array(
				'name' => 'Edit Alias',
				'type' => 'pseudonym',
			),
		),
		'toc_contributions'   => array(),
		'certainty'           => 'printed',
		'certainty_note'      => '',
		'identifiers'         => array(),
		'lms_courses'         => array(),
	) === $edit_author_semantics,
	'The direct editor projection must retain every established field, default, alias and photo value.'
);
$profile_edit_read_queries = $GLOBALS['wpdb']->queries;
author_assert(
	4 === count( $profile_edit_read_queries )
		&& false !== strpos( $profile_edit_read_queries[0], 'FROM wp_free_library_authors' )
		&& false !== strpos( $profile_edit_read_queries[1], 'FROM wp_free_library_authors' )
		&& false !== strpos( $profile_edit_read_queries[2], 'FROM wp_free_library_author_aliases' )
		&& false !== strpos( $profile_edit_read_queries[3], 'FROM wp_free_library_author_identifiers' )
		&& '' === $GLOBALS['wpdb']->last_error
		&& ! in_array( array( 'profile_field', 'Biography', 42 ), $GLOBALS['author_provider_events'], true ),
	'Edit hydration must start with the single and repeated author rows, then aliases, clearing stale diagnostics without a view projection or edit bio provider call.'
);

$profile_error_is = static function ( $value ) {
	return $value instanceof WP_Error
		&& 'db_error' === $value->get_error_code()
		&& 'The author profile could not be loaded.' === $value->get_error_message()
		&& array( 'status' => 500 ) === $value->get_error_data();
};
$profile_reset    = static function ( $db, $row ) {
	$db->queries                          = array();
	$db->prepared                         = array();
	$db->last_error                       = '';
	$db->author_row                       = $row;
	$db->alias_rows                       = array();
	$db->author_list_fault                = '';
	$db->author_profile_initial_fault     = '';
	$db->author_profile_edit_fault        = '';
	$db->author_profile_alias_fault       = '';
	$db->author_profile_prepare_index     = 0;
	$db->author_profile_edit_row_override = false;
	$db->author_profile_edit_row          = null;
	$db->author_profile_alias_override    = false;
	$db->author_profile_alias_result      = null;
	Author_Boundary_WPDB::bind_global_database( $db );
	$GLOBALS['author_events']          = array();
	$GLOBALS['author_provider_events'] = array();
	$GLOBALS['author_item_read_calls'] = array();
	$GLOBALS['author_toc_expansions']  = array();
	$GLOBALS['author_save_calls']      = array();
	$GLOBALS['author_cache_bumps']     = 0;
};

$profile_db      = $GLOBALS['wpdb'];
$profile_author  = author_fixture( 15, 'Canonical-Spelling', 'Profile Author' );
$profile_request = static function ( $slug, $context = 'edit' ) {
	$request = new WP_REST_Request(
		'GET',
		'',
		array(
			'slug'    => $slug,
			'context' => $context,
		)
	);
	$request->set_url_params( array( 'slug' => $slug ) );
	return $request;
};
foreach ( array( null, '', 'view', 'edit', 'directory', 'VIEW', 'arbitrary text' ) as $read_context ) {
	foreach ( array( 'route', 'completion', 'merged' ) as $read_caller ) {
		$profile_reset( $profile_db, null );
		$read_params = array( 'context' => $read_context );
		if ( 'route' !== $read_caller ) {
			$read_params['slug'] = ' Case Preserved ';
		}
		$read_request = new WP_REST_Request( 'GET', '', $read_params );
		if ( 'completion' !== $read_caller ) {
			$read_request->set_url_params( array( 'slug' => 'route' === $read_caller ? ' Case Preserved ' : 'ignored-url-slug' ) );
		}
		$read_result = $controller->get_author( $read_request );
		author_assert( author_error_is( $read_result, 'rest_author_not_found', 404 ) && array( 'wp_free_library_authors', ' Case Preserved ' ) === $profile_db->prepared[0]['args'], 'Route, completion and merged profile callers preserve admitted selector bytes and clean absence across default/view/edit contexts.' );
	}
}
$initial_fault_families = array(
	'prepare' => array( 'prepare-false', 'prepare-null', 'prepare-empty', 'prepare-whitespace', 'prepare-throw', 'prepare-global-replace' ),
	'read'    => array( 'read-throw', 'read-error', 'read-wp-error', 'read-false', 'read-shape', 'read-global-replace' ),
);
foreach ( array( 'get_author', 'update_author' ) as $profile_callback ) {
	foreach ( $initial_fault_families as $fault_phase => $profile_faults ) {
		foreach ( $profile_faults as $profile_fault ) {
			$profile_reset( $profile_db, $profile_author );
			$profile_db->author_profile_initial_fault = $profile_fault;
			$GLOBALS['author_editor']                 = true;
			$callback_request                         = new WP_REST_Request(
				'update_author' === $profile_callback ? 'POST' : 'GET',
				'',
				array(
					'slug'    => 'Canonical-Spelling',
					'context' => 'edit',
					'name'    => 'Changed Profile Author',
				)
			);
			if ( 'update_author' === $profile_callback ) {
				$callback_request->set_url_params( array( 'slug' => 'Canonical-Spelling' ) );
			}
			$result              = $controller->{$profile_callback}( $callback_request );
			$driver_was_replaced = str_ends_with( $profile_fault, 'global-replace' );
			author_assert(
				$profile_error_is( $result )
					&& 1 === count( $profile_db->prepared )
					&& ( 'prepare' === $fault_phase ? 0 : 1 ) === count( $profile_db->queries )
					&& ( $driver_was_replaced ? $GLOBALS['wpdb'] !== $profile_db : $GLOBALS['wpdb'] === $profile_db )
					&& array() === $GLOBALS['author_events']
					&& array() === $GLOBALS['author_provider_events']
					&& array() === $GLOBALS['author_item_read_calls']
					&& array() === $GLOBALS['author_toc_expansions']
					&& array() === $GLOBALS['author_save_calls']
					&& 0 === $GLOBALS['author_cache_bumps'],
				'An initial author lookup failure must be redacted before save or decoration: ' . $profile_callback . '/' . $profile_fault
			);
		}
	}

	$profile_reset( $profile_db, null );
	$GLOBALS['author_editor'] = true;
	$absent_profile           = $controller->{$profile_callback}( $profile_request( 'missing-author' ) );
	author_assert(
		author_error_is( $absent_profile, 'rest_author_not_found', 404 )
			// Reading also asks whether this is a former address.
			&& ( 'get_author' === $profile_callback ? 2 : 1 ) === count( $profile_db->queries )
			&& array() === $GLOBALS['author_save_calls']
			&& 0 === $GLOBALS['author_cache_bumps'],
		'A clean initial row absence must retain author-not-found before saving: ' . $profile_callback
	);
}

$malformed_initial_rows = array(
	false,
	'malformed row',
	(object) array(),
	array(
		'id'   => 15,
		'slug' => 'canonical-slug',
	),
	array(
		'id'   => 0,
		'name' => '',
		'slug' => 'canonical-slug',
	),
	array(
		'id'   => '015',
		'name' => 'Profile Author',
		'slug' => 'canonical-slug',
	),
	array(
		'id'   => 15,
		'name' => 4,
		'slug' => 'canonical-slug',
	),
	array(
		'id'   => 15,
		'name' => 'Profile Author',
		'slug' => " \t",
	),
);
foreach ( $malformed_initial_rows as $malformed_row ) {
	foreach ( array( 'get_author', 'update_author' ) as $profile_callback ) {
		$profile_reset( $profile_db, $malformed_row );
		$GLOBALS['author_editor'] = true;
		$result                   = $controller->{$profile_callback}( $profile_request( 'requested-spelling' ) );
		author_assert(
			$profile_error_is( $result )
				&& 1 === count( $profile_db->queries )
				&& array() === $GLOBALS['author_events']
				&& array() === $GLOBALS['author_provider_events']
				&& array() === $GLOBALS['author_item_read_calls']
				&& array() === $GLOBALS['author_save_calls']
				&& 0 === $GLOBALS['author_cache_bumps'],
			'Malformed initial identity must fail before saving or decoration: ' . $profile_callback
		);
	}
}

$malformed_profile_rows = array();
$missing_type_row       = clone $profile_author;
unset( $missing_type_row->author_type );
$malformed_profile_rows[] = array( 'missing author_type', $missing_type_row );
$profile_field_faults     = array( 'author_type' => array( null, false, 1, array(), new stdClass(), STDIN ) );
foreach ( array( 'entity_type', 'bio', 'photo_path', 'og_photo_path', 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix', 'date_of_birth', 'date_of_death' ) as $field ) {
	$profile_field_faults[ $field ] = array( false, 1, 0.5, array(), new stdClass(), STDIN );
}
foreach ( array( 'is_structured', 'override_bio', 'override_photo' ) as $field ) {
	$profile_field_faults[ $field ] = array( 0.0, 0.5, array(), new stdClass(), STDIN );
}
$profile_field_faults['network_user_id'] = array( false, true, -1, 0.0, 0.5, '-1', '00', '042', '42bad', (string) PHP_INT_MAX . '0', array(), new stdClass(), STDIN );
foreach ( $profile_field_faults as $field => $invalid_values ) {
	foreach ( $invalid_values as $invalid_value ) {
		$bad_profile_row           = clone $profile_author;
		$bad_profile_row->{$field} = $invalid_value;
		$malformed_profile_rows[]  = array( $field, $bad_profile_row );
	}
}
foreach ( $malformed_profile_rows as [ $field, $bad_profile_row ] ) {
	foreach ( array( 'initial', 'repeated-edit' ) as $read_phase ) {
		$profile_reset( $profile_db, 'initial' === $read_phase ? $bad_profile_row : $profile_author );
		if ( 'repeated-edit' === $read_phase ) {
			$profile_db->author_profile_edit_row_override = true;
			$profile_db->author_profile_edit_row          = (array) $bad_profile_row;
		}
		$GLOBALS['author_editor']             = true;
		$GLOBALS['author_read_input_effects'] = array();
		$GLOBALS['author_lms_profile_reads']  = array();
		$result                               = $controller->get_author( $profile_request( 'canonical-spelling' ) );
		$expected_reads                       = 'initial' === $read_phase ? 1 : 2;
		author_assert( $profile_error_is( $result ) && count( $profile_db->queries ) === $expected_reads && array() === $GLOBALS['author_events'] && array() === $GLOBALS['author_provider_events'] && array() === $GLOBALS['author_item_read_calls'] && array() === $GLOBALS['author_toc_expansions'] && array() === $GLOBALS['author_save_calls'] && array() === array_filter( $GLOBALS['author_read_input_effects'], static fn( $effect ): bool => ! in_array( $effect, array( 'authority', 'principal' ), true ) ), 'Malformed consumed profile cells stop before aliases, formatting or providers: ' . $read_phase . '/' . $field );
		author_assert( ( 'initial' === $read_phase ? array() : array( 15 ) ) === $GLOBALS['author_lms_profile_reads'] && ( 'initial' !== $read_phase || array() === array_filter( $GLOBALS['author_read_input_effects'], static fn( $effect ): bool => ! in_array( $effect, array( 'authority', 'principal' ), true ) ) ), 'Initial field refusal precedes LMS/discovery while repeated refusal retains only earlier allowed work.' );
	}
}

$profile_view = new ReflectionMethod( Free_Library_REST_Authors_Controller::class, 'prepare_item_for_response' );
$profile_reset( $profile_db, $profile_author );
$profile_db->last_error = 'opaque diagnostic retained at formatting admission';
$result                 = $profile_view->invoke( $controller, $missing_type_row, new WP_REST_Request() );
author_assert( $profile_error_is( $result ) && 'opaque diagnostic retained at formatting admission' === $profile_db->last_error && array() === $profile_db->queries, 'Pure field admission preserves the native diagnostic when the formatter refuses before reads.' );

foreach ( array( 'omitted', 'null', 'native-cells' ) as $field_mode ) {
	$native_profile       = clone $profile_author;
	$native_profile->id   = '15';
	$native_profile->name = "Native \\name 0 汉";
	$optional_fields      = array( 'entity_type', 'bio', 'photo_path', 'og_photo_path', 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix', 'date_of_birth', 'date_of_death', 'network_user_id', 'is_structured', 'override_bio', 'override_photo' );
	foreach ( $optional_fields as $field ) {
		if ( 'omitted' === $field_mode ) {
			unset( $native_profile->{$field} );
		} else {
			$native_profile->{$field} = null;
		}
	}
	if ( 'native-cells' === $field_mode ) {
		$native_profile->entity_type     = '';
		$native_profile->bio             = '0';
		$native_profile->photo_path      = '0';
		$native_profile->og_photo_path   = '0';
		$native_profile->network_user_id = '42';
		$native_profile->is_structured   = 'false';
		$native_profile->override_bio    = '0';
		$native_profile->override_photo  = -1;
		foreach ( array( 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix' ) as $field ) {
			$native_profile->{$field} = '0';
		}
		$native_profile->date_of_birth = 'opaque \date 汉';
		$native_profile->date_of_death = '0';
	}
	foreach ( array( 'view', 'edit' ) as $read_context ) {
		$profile_reset( $profile_db, $native_profile );
		$GLOBALS['author_editor'] = true;
		$result                   = $controller->get_author( $profile_request( 'Canonical-Spelling', $read_context ) );
		$data                     = $result instanceof WP_REST_Response ? $result->get_data() : array();
		author_assert( $result instanceof WP_REST_Response && ( 'edit' === $read_context ? 15 : '15' ) === $data['id'] && ( 'edit' === $read_context ? stripslashes( $native_profile->name ) : $native_profile->name ) === $data['name'] && ( 'native-cells' === $field_mode ) === $data['is_structured'] && false === $data['override_bio'] && ( 'native-cells' === $field_mode ) === $data['override_photo'] && '' === $data['photo_url'] && ( 'native-cells' === $field_mode ? '0' : '' ) === $data['bio'], 'Checked defaults and stored scalar truthiness retain raw view identity/name cells and existing edit unslash behavior.' );
		if ( 'edit' === $read_context ) {
			author_assert( ( 'native-cells' === $field_mode ? '42' : '0' ) === (string) $data['network_user_id'] && ( 'native-cells' === $field_mode ? '' : 'person' ) === $data['entity_type'] && ( 'native-cells' === $field_mode ? 'opaque \date 汉' : '' ) === $data['date_of_birth'] && ( 'native-cells' === $field_mode ? '0' : '' ) === $data['first_name'], 'Edit defaults retain nullable strings, canonical UID and opaque dates without new parsing.' );
		} else {
			$raw = get_object_vars( $native_profile );
			foreach ( array( 'network_user_id', 'entity_type', 'photo_path', 'og_photo_path', 'first_name', 'date_of_birth' ) as $field ) {
				author_assert( array_key_exists( $field, $raw ) === array_key_exists( $field, $data ) && ( ! array_key_exists( $field, $raw ) || $raw[ $field ] === $data[ $field ] ), 'View cells retain original key presence, nullability and numeric representation: ' . $field_mode . '/' . $field );
			}
		}
	}
}
foreach ( array( 'view', 'edit' ) as $read_context ) {
	$opaque_profile                  = clone $profile_author;
	$opaque_profile->author_type     = 'opaque author type';
	$opaque_profile->network_user_id = PHP_INT_MAX;
	$profile_reset( $profile_db, $opaque_profile );
	$result = $controller->get_author( $profile_request( 'Canonical-Spelling', $read_context ) );
	author_assert( $result instanceof WP_REST_Response && 'opaque author type' === $result->get_data()['author_type'] && PHP_INT_MAX === $result->get_data()['network_user_id'], 'Opaque stored author types and native maximum nonnegative identities remain admitted without new enum or user classification.' );
}
foreach ( array( 'custom', 'network' ) as $bio_type ) {
	foreach ( array( null, '' ) as $native_bio ) {
		foreach ( array( 'view', 'edit' ) as $read_context ) {
			$nullable_bio_author               = author_fixture( 15, 'nullable-bio', 'Nullable Bio' );
			$nullable_bio_author->author_type  = $bio_type;
			$nullable_bio_author->bio          = $native_bio;
			$nullable_bio_author->override_bio = 1;
			$profile_reset( $profile_db, $nullable_bio_author );
			$GLOBALS['author_editor'] = true;
			// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- This synthetic formatter regression must fail on PHP diagnostics; the prior handler is restored in finally.
			set_error_handler(
				static function () {
					throw new RuntimeException( 'Unexpected PHP diagnostic during author formatting.' );
				}
			);
			try {
				$result = $controller->get_author( $profile_request( 'nullable-bio', $read_context ) );
			} finally {
				restore_error_handler();
			}
			author_assert( $result instanceof WP_REST_Response && '' === $result->get_data()['bio'], 'Nullable and empty custom/Network-override biographies format without PHP warnings or deprecations.' );
		}
	}
}

$profile_reset( $profile_db, (array) $profile_author );
$GLOBALS['author_editor'] = true;
$array_update             = $controller->update_author( $profile_request( 'Canonical-Spelling' ) );
author_assert( $profile_error_is( $array_update ) && array() === $GLOBALS['author_save_calls'] && 0 === $GLOBALS['author_cache_bumps'], 'Update preflight requires the native object row before dereferencing its stored name.' );

foreach ( array( array( array( 10 ), 'rest_author_not_found', 404 ), array( null, 'db_error', 500 ) ) as list( $untold, $code, $status ) ) {
	$profile_reset( $profile_db, author_fixture( '10', 'created-author', 'Created Author' ) );
	$GLOBALS['author_editor']            = true;
	Free_Library_Policy_Service::$untold = $untold;
	$untold_update                       = $controller->update_author( $profile_request( 'created-author' ) );
	author_assert( author_error_is( $untold_update, $code, $status ) && array() === $GLOBALS['author_save_calls'], 'Somebody the account is not told of must not be changed.' );
}
Free_Library_Policy_Service::$untold = array();

$profile_reset( $profile_db, author_fixture( '10', 'created-author', 'Created Author' ) );
$profile_db->last_error   = 'stale diagnostic from an unrelated operation';
$GLOBALS['author_editor'] = true;
$update_response          = $controller->update_author(
	author_route_request(
		'POST',
		'created-author',
		array(
			'slug' => 'created-author',
			'name' => 'Created Author',
		)
	)
);
$update_data              = $update_response instanceof WP_REST_Response ? $update_response->get_data() : null;
author_assert(
	$update_response instanceof WP_REST_Response
		&& is_array( $update_data )
		&& '10' === $update_data['id']
		&& 1 === count( $GLOBALS['author_save_calls'] )
		&& 10 === $GLOBALS['author_save_calls'][0]['author_id']
		&& 1 === $GLOBALS['author_cache_bumps'],
	'A successful update must use the admitted numeric identity, save once and retain the normal cache/refetch response.'
);

$edit_prepare_faults = array( 'prepare-false', 'prepare-null', 'prepare-empty', 'prepare-whitespace', 'prepare-throw', 'prepare-global-replace' );
foreach ( $edit_prepare_faults as $profile_fault ) {
	$profile_reset( $profile_db, $profile_author );
	$profile_db->author_profile_edit_fault = $profile_fault;
	$GLOBALS['author_editor']              = true;
	$result                                = $controller->get_author( $profile_request( 'canonical-spelling' ) );
	$driver_was_replaced                   = 'prepare-global-replace' === $profile_fault;
	author_assert(
		$profile_error_is( $result )
			&& 1 === count( $profile_db->queries )
			&& 2 === count( $profile_db->prepared )
			&& ( $driver_was_replaced ? $GLOBALS['wpdb'] !== $profile_db : $GLOBALS['wpdb'] === $profile_db )
			&& array() === $GLOBALS['author_events']
			&& array() === $GLOBALS['author_provider_events']
			&& array() === $GLOBALS['author_toc_expansions'],
		'A failed repeated author-row prepare must not execute SQL or expose a partial edit draft: ' . $profile_fault
	);
}

$edit_read_faults = array( 'read-throw', 'read-error', 'read-false', 'read-shape', 'read-global-replace' );
foreach ( $edit_read_faults as $profile_fault ) {
	$profile_reset( $profile_db, $profile_author );
	$profile_db->author_profile_edit_fault = $profile_fault;
	$GLOBALS['author_editor']              = true;
	$result                                = $controller->get_author( $profile_request( 'canonical-spelling' ) );
	$driver_was_replaced                   = 'read-global-replace' === $profile_fault;
	author_assert(
		$profile_error_is( $result )
			&& 2 === count( $profile_db->queries )
			&& 2 === count( $profile_db->prepared )
			&& ( $driver_was_replaced ? $GLOBALS['wpdb'] !== $profile_db : $GLOBALS['wpdb'] === $profile_db )
			&& array() === $GLOBALS['author_events']
			&& array() === $GLOBALS['author_provider_events']
			&& array() === $GLOBALS['author_toc_expansions'],
		'A repeated author-row read failure must not expose a partial edit draft or run prior view decoration: ' . $profile_fault
	);
}

$profile_reset( $profile_db, $profile_author );
$profile_db->author_profile_edit_fault = 'read-absent';
$GLOBALS['author_editor']              = true;
$absent_edit_profile                   = $controller->get_author( $profile_request( 'canonical-spelling' ) );
author_assert( author_error_is( $absent_edit_profile, 'rest_author_not_found', 404 ) && 2 === count( $profile_db->queries ), 'A clean repeated edit-row absence must retain the existing author-not-found result.' );

foreach ( array( author_fixture( 16, 'Canonical-Spelling', 'Replacement ID' ), author_fixture( 15, 'replacement-slug', 'Replacement slug' ) ) as $replacement_row ) {
	$profile_reset( $profile_db, $profile_author );
	$profile_db->author_profile_edit_row_override = true;
	$profile_db->author_profile_edit_row          = (array) $replacement_row;
	$GLOBALS['author_editor']                     = true;
	$result                                       = $controller->get_author( $profile_request( 'canonical-spelling' ) );
	author_assert( $profile_error_is( $result ) && 2 === count( $profile_db->queries ) && array() === $GLOBALS['author_events'] && array() === $GLOBALS['author_provider_events'], 'The repeated row must match both the admitted author ID and stored slug before decoration.' );
}

$profile_reset(
	$profile_db,
	array(
		'id'          => '15',
		'author_type' => 'custom',
		'name'        => '',
		'slug'        => 'Canonical-Spelling',
	)
);
$GLOBALS['author_editor']     = true;
$canonical_identity_edit      = $controller->get_author( $profile_request( 'canonical-spelling' ) );
$canonical_identity_edit_data = $canonical_identity_edit instanceof WP_REST_Response ? $canonical_identity_edit->get_data() : array();
author_assert(
	$canonical_identity_edit instanceof WP_REST_Response
		&& 15 === ( $canonical_identity_edit_data['id'] ?? null )
		&& '' === ( $canonical_identity_edit_data['name'] ?? null )
		&& 'Canonical-Spelling' === ( $canonical_identity_edit_data['slug'] ?? null ),
	'Canonical decimal IDs, empty repairable names and a case-insensitive requested spelling must retain the admitted stored identity.'
);

$alias_prepare_faults = array( 'prepare-false', 'prepare-null', 'prepare-empty', 'prepare-whitespace', 'prepare-throw', 'prepare-global-replace' );
foreach ( $alias_prepare_faults as $profile_fault ) {
	$profile_reset( $profile_db, $profile_author );
	$profile_db->author_profile_alias_fault = $profile_fault;
	$GLOBALS['author_editor']               = true;
	$result                                 = $controller->get_author( $profile_request( 'canonical-spelling' ) );
	$driver_was_replaced                    = 'prepare-global-replace' === $profile_fault;
	author_assert(
		$profile_error_is( $result )
			&& 2 === count( $profile_db->queries )
			&& 3 === count( $profile_db->prepared )
			&& ( $driver_was_replaced ? $GLOBALS['wpdb'] !== $profile_db : $GLOBALS['wpdb'] === $profile_db ),
		'A failed edit-alias prepare must propagate as a finite error without querying or returning an empty success: ' . $profile_fault
	);
}

$alias_read_faults = array( 'read-throw', 'read-error', 'read-false', 'read-shape', 'read-global-replace' );
foreach ( $alias_read_faults as $profile_fault ) {
	$profile_reset( $profile_db, $profile_author );
	$profile_db->author_profile_alias_fault = $profile_fault;
	$GLOBALS['author_editor']               = true;
	$result                                 = $controller->get_author( $profile_request( 'canonical-spelling' ) );
	$driver_was_replaced                    = 'read-global-replace' === $profile_fault;
	author_assert(
		$profile_error_is( $result )
			&& 3 === count( $profile_db->queries )
			&& 3 === count( $profile_db->prepared )
			&& ( $driver_was_replaced ? $GLOBALS['wpdb'] !== $profile_db : $GLOBALS['wpdb'] === $profile_db ),
		'A failed edit-alias read must propagate as a finite error without becoming an empty success: ' . $profile_fault
	);
}

$malformed_alias_pages = array(
	false,
	(object) array(),
	array(
		1 => (object) array(
			'name' => 'Sparse alias',
			'type' => 'unknown',
		),
	),
	array( (object) array( 'name' => 'Missing type' ) ),
	array(
		(object) array(
			'name' => 1,
			'type' => 'unknown',
		),
	),
	array(
		(object) array(
			'name' => 'Missing name',
			'type' => null,
		),
	),
);
foreach ( $malformed_alias_pages as $malformed_alias_page ) {
	$profile_reset( $profile_db, $profile_author );
	$profile_db->author_profile_alias_override = true;
	$profile_db->author_profile_alias_result   = $malformed_alias_page;
	$GLOBALS['author_editor']                  = true;
	$result                                    = $controller->get_author( $profile_request( 'canonical-spelling' ) );
	author_assert( $profile_error_is( $result ) && 3 === count( $profile_db->queries ), 'Malformed edit-alias pages must fail as a whole instead of becoming empty successes.' );
}

$profile_reset( $profile_db, $profile_author );
$profile_db->author_profile_alias_fault = 'read-empty';
$GLOBALS['author_editor']               = true;
$empty_alias_edit                       = $controller->get_author( $profile_request( 'canonical-spelling' ) );
$empty_alias_edit_data                  = $empty_alias_edit instanceof WP_REST_Response ? $empty_alias_edit->get_data() : array();
author_assert(
	$empty_alias_edit instanceof WP_REST_Response
		&& array() === ( $empty_alias_edit_data['aliases'] ?? null ),
	'A clean empty edit-alias result must remain a successful dense empty list.'
);

$profile_reset( $profile_db, $profile_author );
$profile_db->alias_rows   = array(
	(object) array(
		'name' => 'Legacy alias',
		'type' => 'unrecognized provider mode/Case Sensitive',
	),
	(object) array(
		'name' => '',
		'type' => '',
	),
);
$GLOBALS['author_editor'] = true;
$unknown_alias_edit       = $controller->get_author( $profile_request( 'canonical-spelling' ) );
$unknown_alias_edit_data  = $unknown_alias_edit instanceof WP_REST_Response ? $unknown_alias_edit->get_data() : array();
$unknown_alias_semantics  = array_map( 'get_object_vars', $unknown_alias_edit_data['aliases'] ?? array() );
author_assert(
	$unknown_alias_edit instanceof WP_REST_Response
		&& array(
			array(
				'name' => 'Legacy alias',
				'type' => 'unrecognized provider mode/Case Sensitive',
			),
			array(
				'name' => '',
				'type' => '',
			),
		) === $unknown_alias_semantics,
	'Valid aliases preserve unknown and empty VARCHAR type strings byte-for-byte.'
);

$shared_alias_rows                    = array(
	(object) array(
		'name' => 'Legacy alias',
		'type' => 'unrecognized provider mode/Case Sensitive',
	),
	(object) array(
		'name' => '',
		'type' => '',
	),
);
$shared_alias_author                  = author_fixture( 18, 'shared-alias-author', 'Shared Alias Author' );
$shared_alias_author->author_type     = 'network';
$shared_alias_author->network_user_id = 42;
foreach ( $author_response_canaries as $field => $value ) {
	$shared_alias_author->{$field} = $value;
}
$invoke_shared_alias_operation  = static function ( $operation, $fault = '', $fail_rollback = false, $alias_delete_fault = '', $transaction_start_fault = '', $item_count = null, $overrides = array() ) use ( $controller, $shared_alias_author, $shared_alias_rows ) {
	$db                                 = new Author_Boundary_WPDB();
	$db->author_row                     = clone $shared_alias_author;
	$db->locked_authors                 = array( clone $shared_alias_author );
	$db->collection_authors             = array( clone $shared_alias_author );
	$db->item_count                     = null === $item_count ? ( 'delete' === $operation ? 0 : 1 ) : $item_count;
	$db->alias_rows                     = 'read-empty' === $fault ? array() : $shared_alias_rows;
	$db->author_profile_alias_fault     = $fault;
	$db->author_alias_delete_fault      = $alias_delete_fault;
	$db->author_transaction_start_fault = $transaction_start_fault;
	$db->fail_rollback                  = $fail_rollback;
	foreach ( $overrides as $field => $value ) {
		if ( 'resolver_result' !== $field ) {
			$db->{$field} = $value;
		}
	}
	Author_Boundary_WPDB::bind_global_database( $db );
	$GLOBALS['author_editor']                         = true;
	$GLOBALS['author_user']                           = false;
	$GLOBALS['author_profile_active']                 = false;
	$GLOBALS['author_delete_guard']                   = true;
	$GLOBALS['author_delete_guard_calls']             = array();
	$GLOBALS['author_resolver_calls']                 = array();
	$GLOBALS['author_resolver_result']                = $overrides['resolver_result'] ?? array(
		'author'   => clone $shared_alias_author,
		'created'  => false,
		'warnings' => array(),
	);
	$GLOBALS['author_events']                         = array();
	$GLOBALS['author_provider_events']                = array();
	$GLOBALS['author_toc_expansions']                 = array();
	$GLOBALS['author_save_calls']                     = array();
	$GLOBALS['author_cache_bumps']                    = 0;
	Free_Library_Public_Cache_Completion::$calls      = 0;
	Free_Library_Public_Cache_Completion::$result     = true;
	Free_Library_Public_Cache_Completion::$fault_mode = '';

	switch ( $operation ) {
		case 'view':
			$result = $controller->get_author(
				new WP_REST_Request(
					'GET',
					'',
					array(
						'slug'    => $shared_alias_author->slug,
						'context' => 'view',
					)
				)
			);
			break;
		case 'list':
			$result = $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'context' => 'view' ) ) );
			break;
		case 'directory':
			$result = $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'context' => 'directory' ) ) );
			break;
		case 'ensure':
			$result = $controller->ensure_network_user_author( new WP_REST_Request( 'POST', '', array( 'user_id' => 42 ) ) );
			break;
		case 'delete':
			$result = $controller->delete_author( author_route_request( 'DELETE', $shared_alias_author->slug, array( 'slug' => $shared_alias_author->slug ) ) );
			break;
		default:
			throw new InvalidArgumentException( 'Unknown shared-alias operation.' );
	}

	return array(
		'db'          => $db,
		'replacement' => ( $GLOBALS['wpdb'] ?? null ) !== $db ? $GLOBALS['wpdb'] : null,
		'result'      => $result,
	);
};
$shared_alias_payload           = static function ( $operation, $result ) {
	if ( ! $result instanceof WP_REST_Response ) {
		return null;
	}
	$data = $result->get_data();
	if ( 'list' === $operation ) {
		$data = $data[0] ?? null;
	} elseif ( 'ensure' === $operation ) {
		$data = $data['author'] ?? null;
	}

	return is_array( $data ) ? ( $data['aliases'] ?? null ) : null;
};
$shared_alias_semantics         = static function ( $aliases ) {
	if ( ! is_array( $aliases ) ) {
		return null;
	}

	return array_map(
		static function ( $alias ) {
			return is_object( $alias ) ? get_object_vars( $alias ) : $alias;
		},
		$aliases
	);
};
$shared_alias_prepare_count     = static function ( $db ) {
	return count(
		array_filter(
			$db->prepared,
			static function ( $prepared ) {
				return is_array( $prepared )
					&& isset( $prepared['query'] )
					&& ( false !== strpos( $prepared['query'], 'SELECT alias_name as name, type FROM %i' )
						|| false !== strpos( $prepared['query'], 'SELECT author_id, alias_name as name, type FROM %i' ) );
			}
		)
	);
};
$shared_alias_read_count        = static function ( $db ) {
	return count(
		array_filter(
			$db->queries,
			static function ( $query ) {
				return ( false !== strpos( $query, 'SELECT alias_name as name, type FROM wp_free_library_author_aliases' )
					|| false !== strpos( $query, 'SELECT author_id, alias_name as name, type FROM wp_free_library_author_aliases' ) )
					&& ( false !== strpos( $query, 'WHERE author_id =' ) || false !== strpos( $query, 'WHERE author_id IN (' ) );
			}
		)
	);
};
$malformed_response_author      = clone $shared_alias_author;
$malformed_response_author->bio = array();
foreach ( array( 'list', 'ensure', 'delete' ) as $operation ) {
	$profile_overrides = match ( $operation ) {
		'list' => array( 'collection_authors' => array( $malformed_response_author ) ),
		'ensure' => array(
			'resolver_result' => array(
				'author'   => $malformed_response_author,
				'created'  => true,
				'warnings' => array(),
			),
		),
		default => array( 'author_row' => $malformed_response_author ),
	};
	$case = $invoke_shared_alias_operation( $operation, '', false, '', '', null, $profile_overrides );
	author_assert( $profile_error_is( $case['result'] ) && 0 === $shared_alias_prepare_count( $case['db'] ) && 0 === $shared_alias_read_count( $case['db'] ) && array() === $GLOBALS['author_provider_events'] && array() === $GLOBALS['author_toc_expansions'], 'Shared formatting admission refuses malformed dense collection, resolved and deletion rows before alias/provider/contribution work: ' . $operation );
	if ( 'ensure' === $operation ) {
		author_assert( array( 42 ) === $GLOBALS['author_resolver_calls'] && true === $GLOBALS['author_resolver_result']['created'], 'Ensure retains the earlier resolver execution and created outcome before refusing its malformed response fields.' );
	}
	if ( 'delete' === $operation ) {
		author_assert( 1 === count( array_keys( $case['db']->queries, 'ROLLBACK AND NO CHAIN NO RELEASE', true ) ) && array() === array_filter( $case['db']->queries, static fn( $query ): bool => str_starts_with( $query, 'DELETE ' ) || str_starts_with( $query, 'COMMIT' ) ) && 0 === $GLOBALS['author_cache_bumps'], 'Malformed deletion presentation rolls back only the established owned transaction before destructive SQL or cache completion.' );
	}
}
$shared_alias_faults = array(
	'prepare-false',
	'prepare-throw',
	'read-error',
	'read-shape',
	'read-malformed-diagnostic',
	'prepare-global-replace',
	'read-global-replace',
);
foreach ( array( 'view', 'list', 'ensure', 'delete' ) as $operation ) {
	foreach ( $shared_alias_faults as $fault ) {
		$case                 = $invoke_shared_alias_operation( $operation, $fault );
		$db                   = $case['db'];
		$result               = $case['result'];
		$replacement          = $case['replacement'];
		$driver_replaced      = str_ends_with( $fault, 'global-replace' );
		$expected_query_count = str_starts_with( $fault, 'read-' ) ? 1 : 0;
		if ( 'delete' === $operation && $driver_replaced ) {
			$error_is_expected = author_error_is( $result, 'rest_author_delete_failed', 500 );
		} else {
			$error_is_expected = author_error_is( $result, 'db_error', 500 )
				&& 'The author profile could not be loaded.' === $result->get_error_message();
		}
		author_assert(
			$error_is_expected
				&& 1 === $shared_alias_prepare_count( $db )
				&& $expected_query_count === $shared_alias_read_count( $db ),
			'A shared alias ' . ( str_starts_with( $fault, 'prepare-' ) ? 'prepare' : 'read' ) . ' refusal must propagate once through ' . $operation . '/' . $fault . '.'
		);
		if ( 'delete' === $operation ) {
			$rollback_queries         = array_values(
				array_filter(
					$db->queries,
					static function ( $query ) {
						return str_starts_with( $query, 'ROLLBACK' );
					}
				)
			);
			$delete_or_commit_queries = array_values(
				array_filter(
					$db->queries,
					static function ( $query ) {
						return str_starts_with( $query, 'DELETE ' ) || str_starts_with( $query, 'COMMIT' );
					}
				)
			);
			author_assert(
				1 === count( $rollback_queries )
					&& array() === $delete_or_commit_queries
					&& 0 === $GLOBALS['author_cache_bumps'],
				'A deletion refused by aliases must roll back once before any delete, commit or cache invalidation: ' . $fault
			);
		} else {
			$transaction_queries = array_values(
				array_filter(
					$db->queries,
					static function ( $query ) {
						return preg_match( '/^(?:START TRANSACTION|ROLLBACK|COMMIT)/', $query );
					}
				)
			);
			author_assert( array() === $transaction_queries && 0 === $GLOBALS['author_cache_bumps'], 'Read-side alias refusal must not open a transaction or invalidate public caches: ' . $operation . '/' . $fault );
		}
		if ( 'ensure' === $operation ) {
			$writes = array_values(
				array_filter(
					$db->queries,
					static function ( $query ) {
						return preg_match( '/^(?:INSERT|UPDATE|DELETE) /', $query );
					}
				)
			);
			author_assert( array( 42 ) === $GLOBALS['author_resolver_calls'] && array() === $writes && array() === $GLOBALS['author_save_calls'], 'Alias refusal after resolver completion must not repeat or rewrite the resolved identity.' );
		} else {
			author_assert( array() === $GLOBALS['author_resolver_calls'], 'Only the ensure caller may invoke the controlled resolver: ' . $operation . '/' . $fault );
		}
		if ( $driver_replaced ) {
			author_assert(
				$replacement instanceof Author_Boundary_WPDB
					&& array() === $replacement->queries
					&& array() === $replacement->prepared
					&& 0 === $replacement->sync_suppression_calls,
				'A replacement global driver must receive no alias SQL or cleanup calls: ' . $operation . '/' . $fault
			);
		} else {
			author_assert( $GLOBALS['wpdb'] === $db, 'A stable alias caller must retain its original driver: ' . $operation . '/' . $fault );
		}
	}

	foreach ( array( '', 'read-empty' ) as $success_fault ) {
		$case   = $invoke_shared_alias_operation( $operation, $success_fault );
		$db     = $case['db'];
		$result = $case['result'];
		if ( '' === $success_fault ) {
			$expected_aliases = array(
				array(
					'name' => 'Legacy alias',
					'type' => 'unrecognized provider mode/Case Sensitive',
				),
				array(
					'name' => '',
					'type' => '',
				),
			);
		} else {
			$expected_aliases = array();
		}
		author_assert(
			$result instanceof WP_REST_Response
				&& 200 === $result->status
				&& $expected_aliases === $shared_alias_semantics( $shared_alias_payload( $operation, $result ) )
				&& 1 === $shared_alias_prepare_count( $db )
				&& 1 === $shared_alias_read_count( $db ),
			'Full alias-bearing ' . $operation . ' response must preserve opaque rows and accept a clean empty page: ' . ( '' === $success_fault ? 'opaque' : 'empty' )
		);
		if ( 'delete' === $operation ) {
			$alias_delete_index  = array_search( 'DELETE wp_free_library_author_aliases', $db->queries, true );
			$author_delete_index = array_search( 'DELETE wp_free_library_authors', $db->queries, true );
			$alias_count_queries = array_values(
				array_filter(
					$db->queries,
					static function ( $query ) {
						return false !== strpos( $query, 'FROM wp_free_library_author_aliases' ) && false !== strpos( $query, 'COUNT(*)' );
					}
				)
			);
			author_assert(
				1 === $GLOBALS['author_cache_bumps']
					&& in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->queries, true )
					&& false !== $alias_delete_index
					&& false !== $author_delete_index
					&& $alias_delete_index < $author_delete_index
					&& 1 === count( $alias_count_queries )
					&& array() === $db->alias_rows,
				'A healthy delete must remove aliases, verify zero canonical rows, preserve previous response data and complete normally.'
			);
		} else {
			author_assert( 0 === $GLOBALS['author_cache_bumps'], 'A successful read or ensure projection must not invalidate public caches: ' . $operation );
		}
		if ( 'ensure' === $operation ) {
			author_assert( array( 42 ) === $GLOBALS['author_resolver_calls'], 'A successful ensure projection must use one completed resolver result.' );
			if ( '' === $success_fault ) {
				$ensure_data        = $result->get_data();
				$ensure_author_data = $ensure_data['author'] ?? array();
				author_assert(
					true === ( $ensure_data['success'] ?? null )
						&& false === ( $ensure_data['created'] ?? null )
						&& array(
							'network_user_id'   => 42,
							'library_author_id' => 18,
							'linked'            => true,
						) === ( $ensure_data['identity'] ?? null )
						&& false === ( $ensure_data['access_effects']['lms_access_granted'] ?? null )
						&& array() === ( $ensure_data['warnings'] ?? null )
						&& is_array( $ensure_author_data )
						&& 18 === ( $ensure_author_data['id'] ?? null )
						&& 'shared-alias-author' === ( $ensure_author_data['slug'] ?? null )
						&& 'Shared Alias Author' === ( $ensure_author_data['name'] ?? null ),
					'Ensure response preserves its wrapper, linked identity and resolved author facts.'
				);
				$ensure_author_projection_for_canaries = $ensure_author_data;
			}
		}
	}
}

// A course-authorised non-editor gets the public author envelope from the
// host-user resolver, not editor-only profile fields.
$GLOBALS['author_editor'] = false;
$GLOBALS['author_current_user_id'] = 5;
if ( ! class_exists( 'IARF_LMS_Library_Author_Identity_Gateway', false ) ) {
	/**
	 * Finite author-identity gateway allowing the synthetic course context.
	 */
	final class IARF_LMS_Library_Author_Identity_Gateway {
		/**
		 * Return the supported contract version.
		 *
		 * @return int
		 */
		public static function contract_version(): int { return 1; }
		/**
		 * Return a ready finite envelope.
		 *
		 * @return array{contract_version:int,ready:bool}
		 */
		public static function readiness(): array { return array( 'contract_version' => 1, 'ready' => true ); }
		/**
		 * Allow the exact actor and course envelope.
		 *
		 * @param int $course_id Course context.
		 * @param int $actor_id  Explicit actor.
		 * @return array{contract_version:int,decision:string,course_id:int,actor_id:int}
		 */
		public static function authorize( $course_id, $actor_id ): array {
			return array( 'contract_version' => 1, 'decision' => 'allow', 'course_id' => (int) $course_id, 'actor_id' => (int) $actor_id );
		}
	}
}
$non_editor_db             = new Author_Boundary_WPDB();
$non_editor_db->author_row = clone $shared_alias_author;
Author_Boundary_WPDB::bind_global_database( $non_editor_db );
$GLOBALS['author_resolver_calls']  = array();
$GLOBALS['author_resolver_result'] = array(
	'author'   => clone $shared_alias_author,
	'created'  => false,
	'warnings' => array(),
);
$GLOBALS['author_provider_events'] = array();
$non_editor_response              = $controller->ensure_network_user_author( new WP_REST_Request( 'POST', '', array( 'user_id' => 42 ) ) );
$non_editor_data                  = $non_editor_response instanceof WP_REST_Response ? $non_editor_response->get_data() : array();
$non_editor_author                = is_array( $non_editor_data['author'] ?? null ) ? $non_editor_data['author'] : array();
author_assert(
	$non_editor_response instanceof WP_REST_Response
		&& array( 42 ) === $GLOBALS['author_resolver_calls']
		&& 18 === ( $non_editor_author['id'] ?? null )
		&& 'Shared Alias Author' === ( $non_editor_author['name'] ?? null )
		&& ! array_key_exists( 'date_of_birth', $non_editor_author )
		&& ! array_key_exists( 'date_of_death', $non_editor_author )
		&& ! array_key_exists( 'network_user_id', $non_editor_author )
		&& ! array_key_exists( 'photo_path', $non_editor_author )
		&& ! array_key_exists( 'is_structured', $non_editor_author ),
	'A non-editor LMS caller receives only the public author projection from ensure.'
);
$GLOBALS['author_editor'] = true;

foreach ( array( 'global-replace', 'malformed-diagnostic', 'ack-string', 'throw' ) as $start_fault ) {
	$case                  = $invoke_shared_alias_operation( 'delete', '', false, '', $start_fault );
	$db                    = $case['db'];
	$replacement           = $case['replacement'];
	$transaction_queries   = array_values(
		array_filter(
			$db->queries,
			static function ( $query ) {
				return preg_match( '/^(?:START TRANSACTION|ROLLBACK|COMMIT)/', $query );
			}
		)
	);
	$data_mutation_queries = array_values(
		array_filter(
			$db->queries,
			static function ( $query ) {
				return preg_match( '/^(?:INSERT|UPDATE|DELETE) /', $query );
			}
		)
	);
	author_assert(
		author_error_is( $case['result'], 'rest_author_delete_failed', 500 )
			&& array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $transaction_queries
			&& 0 === $shared_alias_prepare_count( $db )
			&& 0 === $shared_alias_read_count( $db )
			&& array() === $data_mutation_queries
			&& false === $db->transaction_active
			&& '' === $db->last_error
			&& 0 === $GLOBALS['author_cache_bumps'],
		'An unaccepted start attempt must roll back the original handle once before alias reads, data changes or cache invalidation: ' . $start_fault
	);
	if ( 'global-replace' === $start_fault ) {
		author_assert(
			$replacement instanceof Author_Boundary_WPDB
				&& $replacement !== $db
				&& array() === $replacement->queries
				&& array() === $replacement->prepared
				&& false === $replacement->transaction_active,
			'A start-time replacement driver must receive no SQL, prepares, or transaction controls.'
		);
	} else {
		author_assert( null === $replacement && $GLOBALS['wpdb'] === $db, 'A stable start refusal must retain its original current driver: ' . $start_fault );
	}
}

$rollback_ack_case      = $invoke_shared_alias_operation( 'delete', '', 'ack-string', '', '', 1 );
$rollback_ack_db        = $rollback_ack_case['db'];
$rollback_ack_queries   = array_values(
	array_filter(
		$rollback_ack_db->queries,
		static function ( $query ) {
			return preg_match( '/^(?:START TRANSACTION|ROLLBACK|COMMIT)/', $query );
		}
	)
);
$rollback_ack_mutations = array_values(
	array_filter(
		$rollback_ack_db->queries,
		static function ( $query ) {
			return preg_match( '/^(?:INSERT|UPDATE|DELETE) /', $query );
		}
	)
);
author_assert(
	author_error_is( $rollback_ack_case['result'], 'rest_author_delete_failed', 500 )
		&& array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === $rollback_ack_queries
		&& 0 === $shared_alias_prepare_count( $rollback_ack_db )
		&& 0 === $shared_alias_read_count( $rollback_ack_db )
		&& array() === $rollback_ack_mutations
		&& false === $rollback_ack_db->transaction_active
		&& '' === $rollback_ack_db->last_error
		&& 0 === $GLOBALS['author_cache_bumps'],
	'A non-native rollback acknowledgment must replace an ordinary delete conflict with the fixed delete failure after one idle original-handle rollback.'
);

foreach ( array( 'ack-false', 'ack-string', 'count-read-error', 'count-nonzero' ) as $alias_delete_fault ) {
	$case                = $invoke_shared_alias_operation( 'delete', '', false, $alias_delete_fault );
	$db                  = $case['db'];
	$author_data_deletes = array_values(
		array_filter(
			$db->queries,
			static function ( $query ) {
				return str_starts_with( $query, 'DELETE wp_free_library_authors' )
					|| str_starts_with( $query, 'DELETE wp_free_library_item_author_relationships' );
			}
		)
	);
	$alias_count_queries = array_values(
		array_filter(
			$db->queries,
			static function ( $query ) {
				return false !== strpos( $query, 'FROM wp_free_library_author_aliases' ) && false !== strpos( $query, 'COUNT(*)' );
			}
		)
	);
	$rollback_queries    = array_values(
		array_filter(
			$db->queries,
			static function ( $query ) {
				return str_starts_with( $query, 'ROLLBACK' );
			}
		)
	);
	author_assert(
		author_error_is( $case['result'], 'rest_author_delete_failed', 500 )
			&& 1 === count( array_keys( $db->queries, 'DELETE wp_free_library_author_aliases', true ) )
			&& ( str_starts_with( $alias_delete_fault, 'count-' ) ? 1 === count( $alias_count_queries ) : 0 === count( $alias_count_queries ) )
			&& array() === $author_data_deletes
			&& array() === array_filter(
				$db->queries,
				static function ( $query ) {
					return str_starts_with( $query, 'COMMIT' );
				}
			)
			&& 1 === count( $rollback_queries )
			&& $shared_alias_semantics( $db->alias_rows ) === $shared_alias_semantics( $shared_alias_rows )
			&& 0 === $GLOBALS['author_cache_bumps'],
		'Alias cleanup acknowledgment/count fault must roll back before author DML or cache invalidation: ' . $alias_delete_fault
	);
}

// Reuse the shared deletion path and alias preimage; native fixtures own the
// actual author/relationship table preimages absent from this finite double.
$delete_locked_rows = array(
	array( 'false', false ),
	array(
		'array',
		array(
			'id'   => 18,
			'name' => 'Array Author',
			'slug' => 'shared-alias-author',
		),
	),
	array( 'empty-array', array() ),
	array( 'integer', 18 ),
	array( 'string', 'malformed locked author' ),
	array( 'boolean', true ),
	array( 'missing-identity', new stdClass() ),
	array( 'wrong-class', new WP_Error( 'private_row_error', 'private row detail' ) ),
);
foreach ( array( 'id', 'name', 'slug' ) as $field ) {
	$row = clone $shared_alias_author;
	unset( $row->{$field} );
	$delete_locked_rows[] = array( 'missing-' . $field, $row );
}
foreach ( array( array( 'id', 0 ), array( 'id', true ), array( 'id', '01' ), array( 'id', (string) PHP_INT_MAX . '0' ), array( 'name', null ), array( 'slug', ' ' ) ) as [ $field, $value ] ) {
	$row                  = clone $shared_alias_author;
	$row->{$field}        = $value;
	$delete_locked_rows[] = array( 'invalid-' . $field . '/' . count( $delete_locked_rows ), $row );
}
foreach ( $delete_locked_rows as [ $label, $row ] ) {
	$case = $invoke_shared_alias_operation( 'delete', '', false, '', '', null, array( 'author_row' => $row ) );
	$db   = $case['db'];
	author_assert(
		author_error_is( $case['result'], 'rest_author_delete_failed', 500 )
			&& 'The author could not be checked before deletion.' === $case['result']->get_error_message()
			&& array() === $GLOBALS['author_delete_guard_calls']
			&& ! isset( $db->sync_calls['delete_items_prepare'] )
			&& array() === array_filter( $db->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:INSERT|UPDATE|DELETE|COMMIT)/', $sql ) )
			&& 1 === count( array_keys( $db->queries, 'ROLLBACK AND NO CHAIN NO RELEASE', true ) )
			&& $shared_alias_rows === $db->alias_rows
			&& 0 === Free_Library_Public_Cache_Completion::$calls
			&& 0 === $GLOBALS['author_cache_bumps'],
		'Malformed locked rows stop before adapter, count, DML and completion: ' . $label
	);
}
$case = $invoke_shared_alias_operation( 'delete', '', false, '', '', null, array( 'author_row' => null ) );
author_assert( author_error_is( $case['result'], 'rest_author_not_found', 404 ) && array() === $GLOBALS['author_delete_guard_calls'] && ! isset( $case['db']->sync_calls['delete_items_prepare'] ) && 1 === count( array_keys( $case['db']->queries, 'ROLLBACK AND NO CHAIN NO RELEASE', true ) ) && 0 === Free_Library_Public_Cache_Completion::$calls, 'Only clean native null is locked-author absence before callbacks or count work.' );

$delete_count_cases = array(
	array( 'zero-integer', 0, 200 ),
	array( 'zero-string', '0', 200 ),
	array( 'positive-integer', 1, 400 ),
	array( 'positive-string', '1', 400 ),
	array( 'maximum-integer', PHP_INT_MAX, 400 ),
	array( 'maximum-string', (string) PHP_INT_MAX, 400 ),
);
foreach ( array( null, false, true, -1, 0.0, 1.0, array(), new stdClass(), '', ' ', '-1', '-0', '+0', '00', '01', '1e0', (string) PHP_INT_MAX . '0' ) as $index => $value ) {
	$delete_count_cases[] = array( 'malformed/' . $index, $value, 500 );
}
foreach ( $delete_count_cases as [ $label, $value, $expected_status ] ) {
	$case   = $invoke_shared_alias_operation( 'delete', '', false, '', '', null, array( 'item_count' => $value ) );
	$db     = $case['db'];
	$result = $case['result'];
	if ( 200 === $expected_status ) {
		author_assert( $result instanceof WP_REST_Response && 200 === $result->status && 1 === Free_Library_Public_Cache_Completion::$calls && 1 === $GLOBALS['author_cache_bumps'] && 1 === count( array_keys( $db->queries, 'COMMIT AND NO CHAIN NO RELEASE', true ) ) && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ), 'Canonical zero relationship count permits ordinary deletion: ' . $label );
		foreach ( $db->sync_observations as $observation ) {
			if ( in_array( $observation['point'], array( 'delete_lock_rows', 'delete_items_rows', 'delete_aliases_rows' ), true ) ) {
				author_assert( '' === $observation['diagnostic'], 'Each required deletion read starts with a cleared captured diagnostic: ' . $label . '/' . $observation['point'] );
			}
		}
		continue;
	}
	author_assert(
		author_error_is( $result, 400 === $expected_status ? 'rest_author_has_items' : 'rest_author_delete_failed', $expected_status )
			&& ( 400 === $expected_status ? 'This author cannot be deleted because they are associated with items.' : 'The author relationships could not be checked.' ) === $result->get_error_message()
			&& array( array( 18 ) ) === $GLOBALS['author_delete_guard_calls']
			&& 1 === ( $db->sync_calls['delete_items_rows'] ?? 0 )
			&& 0 === $shared_alias_read_count( $db )
			&& array() === array_filter( $db->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:INSERT|UPDATE|DELETE|COMMIT)/', $sql ) )
			&& 1 === count( array_keys( $db->queries, 'ROLLBACK AND NO CHAIN NO RELEASE', true ) )
			&& $shared_alias_rows === $db->alias_rows
			&& 0 === Free_Library_Public_Cache_Completion::$calls
			&& 0 === $GLOBALS['author_cache_bumps'],
		'Positive or malformed relationship counts refuse before later reads or mutation: ' . $label
	);
}

$delete_native_cases = array();
foreach ( array( 'delete_lock_prepare', 'delete_items_prepare', 'delete_aliases_prepare' ) as $point ) {
	foreach ( array( 'false', 'throw', 'error', 'malformed_error', 'ack_null', 'ack_true', 'ack_float', 'ack_array', 'empty', 'whitespace', 'global' ) as $fault ) {
		$delete_native_cases[] = array( $point, $fault );
	}
}
foreach ( array( 'delete_lock_rows', 'delete_items_rows', 'delete_aliases_rows' ) as $point ) {
	foreach ( array( 'throw', 'error', 'malformed_error', 'global' ) as $fault ) {
		$delete_native_cases[] = array( $point, $fault );
	}
}
foreach ( array( 'false', 'throw', 'error', 'malformed_error', 'ack_true', 'ack_string', 'ack_float', 'ack_null', 'ack_array', 'ack_negative', 'global' ) as $fault ) {
	$delete_native_cases[] = array( 'relationship_delete', $fault );
}
foreach ( $delete_native_cases as [ $point, $fault ] ) {
	$case    = $invoke_shared_alias_operation( 'delete', '', false, '', '', null, array( 'sync_faults' => array( $point => array( 1 => $fault ) ) ) );
	$db      = $case['db'];
	$result  = $case['result'];
	$label   = $point . '/' . $fault;
	$message = match ( true ) {
		in_array( $fault, array( 'throw', 'global' ), true ) => 'The author could not be deleted.',
		str_starts_with( $point, 'delete_lock_' ) => 'The author could not be checked before deletion.',
		str_starts_with( $point, 'delete_items_' ) => 'The author relationships could not be checked.',
		'relationship_delete' === $point => 'The author relationships could not be cleaned up.',
		default => 'The author could not be deleted.',
	};
	author_assert(
		author_error_is( $result, 'rest_author_delete_failed', 500 )
			&& $message === $result->get_error_message()
			&& array( 'status' => 500 ) === $result->get_error_data()
			&& 1 === ( $db->sync_calls[ $point ] ?? 0 )
			&& 1 === count( array_keys( $db->queries, 'ROLLBACK AND NO CHAIN NO RELEASE', true ) )
			&& ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->queries, true )
			&& ! $db->transaction_active
			&& $shared_alias_semantics( $shared_alias_rows ) === $shared_alias_semantics( $db->alias_rows )
			&& 0 === Free_Library_Public_Cache_Completion::$calls
			&& 0 === $GLOBALS['author_cache_bumps'],
		'Unadmitted native deletion work rolls back once and restores modeled aliases without completion: ' . $label
	);
	if ( str_ends_with( $point, '_prepare' ) ) {
		$read_point = substr( $point, 0, -strlen( '_prepare' ) ) . '_rows';
		author_assert( ! isset( $db->sync_calls[ $read_point ] ), 'Unadmitted preparation never invokes its required read: ' . $label );
	}
	if ( str_starts_with( $point, 'delete_lock_' ) || str_starts_with( $point, 'delete_items_' ) ) {
		author_assert( array() === array_filter( $db->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:INSERT|UPDATE|DELETE)/', $sql ) ), 'Early deletion refusal precedes every data mutation: ' . $label );
	} elseif ( str_starts_with( $point, 'delete_aliases_' ) ) {
		author_assert( 1 === count( array_keys( $db->queries, 'DELETE wp_free_library_author_aliases', true ) ) && ! in_array( 'DELETE wp_free_library_authors', $db->queries, true ) && ! in_array( 'DELETE wp_free_library_item_author_relationships', $db->queries, true ), 'Alias count refusal follows its one alias delete and precedes author/relationship deletes: ' . $label );
	} else {
		author_assert( 1 === count( array_keys( $db->queries, 'DELETE wp_free_library_authors', true ) ) && 1 === count( array_keys( $db->queries, 'DELETE wp_free_library_item_author_relationships', true ) ), 'Final cleanup refusal rolls back after one author delete and one cleanup attempt: ' . $label );
	}
	if ( null !== $case['replacement'] ) {
		author_assert( array() === $case['replacement']->queries && array() === $case['replacement']->prepared && 0 === $case['replacement']->sync_suppression_calls, 'Deletion driver drift leaves the replacement untouched: ' . $label );
	}
}
foreach ( array( 'ack_zero', '' ) as $fault ) {
	$case = $invoke_shared_alias_operation( 'delete', '', false, '', '', null, array( 'sync_faults' => array( 'relationship_delete' => array( 1 => $fault ) ) ) );
	author_assert( $case['result'] instanceof WP_REST_Response && 200 === $case['result']->status && 1 === ( $case['db']->sync_calls['relationship_delete'] ?? 0 ) && 1 === Free_Library_Public_Cache_Completion::$calls && 1 === $GLOBALS['author_cache_bumps'] && 1 === count( array_keys( $case['db']->queries, 'COMMIT AND NO CHAIN NO RELEASE', true ) ), 'Native integer zero/one cleanup controls preserve successful deletion: ' . $fault );
}
$collated_author       = clone $shared_alias_author;
$collated_author->slug = strtoupper( $collated_author->slug );
$collated_author->id   = '18';
$case                  = $invoke_shared_alias_operation( 'delete', '', false, '', '', null, array( 'author_row' => $collated_author ) );
author_assert( $case['result'] instanceof WP_REST_Response && 200 === $case['result']->status && array( array( 18 ) ) === $GLOBALS['author_delete_guard_calls'] && ( $case['result']->get_data()['slug'] ?? null ) === $collated_author->slug, 'Locked native rows retain canonical string identities and database-selected slug spelling without route equality.' );

$directory_alias_case = $invoke_shared_alias_operation( 'directory' );
author_assert(
	$directory_alias_case['result'] instanceof WP_REST_Response
		&& 0 === $shared_alias_prepare_count( $directory_alias_case['db'] )
		&& 0 === $shared_alias_read_count( $directory_alias_case['db'] ),
	'The author directory collection must retain its zero-alias-read query shape.'
);

$uncertain_alias_delete = $invoke_shared_alias_operation( 'delete', 'read-error', true );
author_assert(
	author_error_is( $uncertain_alias_delete['result'], 'rest_author_delete_failed', 500 )
		&& in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $uncertain_alias_delete['db']->queries, true )
		&& array() === array_filter(
			$uncertain_alias_delete['db']->queries,
			static function ( $query ) {
				return str_starts_with( $query, 'DELETE ' ) || str_starts_with( $query, 'COMMIT' );
			}
		)
		&& 0 === $GLOBALS['author_cache_bumps'],
	'An uncertain rollback after alias refusal must use the finite deletion failure without deleting or committing.'
);

$bio_author                  = author_fixture( 17, 'stored-edit-bio-author', 'Stored Edit Bio Author' );
$bio_author->author_type     = 'network';
$bio_author->network_user_id = 42;
$bio_author->bio             = 'Stored \\\\canonical edit biography';
$bio_author->override_photo  = 1;
foreach ( array( 0, 1 ) as $bio_override ) {
	$bio_author->override_bio = $bio_override;
	foreach ( array( true, false ) as $profile_component ) {
	$profile_reset( $profile_db, $bio_author );
	$profile_db->last_error           = 'stale bio-profile diagnostic';
	$GLOBALS['author_adapter_bio']    = 'Distinct provider biography';
	$GLOBALS['author_profile_active'] = $profile_component;
	$GLOBALS['author_user']           = (object) array(
		'ID'           => 42,
		'display_name' => 'Network Person',
	);
	$GLOBALS['author_editor']         = true;
	$stored_bio_edit_response         = $controller->get_author( $profile_request( 'stored-edit-bio-author' ) );
	$stored_bio_edit_data             = $stored_bio_edit_response instanceof WP_REST_Response ? $stored_bio_edit_response->get_data() : array();
	$bio_override_matches             = 0 === $bio_override
		? false === ( $stored_bio_edit_data['override_bio'] ?? null )
		: true === ( $stored_bio_edit_data['override_bio'] ?? null );
	author_assert(
		$stored_bio_edit_response instanceof WP_REST_Response
			&& 'Stored \\canonical edit biography' === ( $stored_bio_edit_data['bio'] ?? null )
			&& $bio_override_matches
			&& true === ( $stored_bio_edit_data['override_photo'] ?? null )
			&& 'Network Person' === ( $stored_bio_edit_data['network_user_name'] ?? null )
			&& 'https://network.example/avatar/thumb/42.jpg' === ( $stored_bio_edit_data['network_user_avatar'] ?? null )
			&& '' === ( $stored_bio_edit_data['photo_url'] ?? null )
			&& ! in_array( array( 'profile_field', 'Biography', 42 ), $GLOBALS['author_provider_events'], true )
			&& in_array( array( 'avatar', 'thumb', 42 ), $GLOBALS['author_provider_events'], true ),
		'Writable edit bio remains the stored canonical value with bio override on or off; network name and avatar previews retain their behavior with or without the BuddyPress profile component.'
	);
	}
}


$credit_db       = new Author_Boundary_WPDB();
$GLOBALS['wpdb'] = $credit_db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the actual controller to this isolated synthetic database double.
foreach ( array( array( 9, 'Canonical', 'Printed', 0, 1, 'author' ), array( 2, 'Old Two', null, 1, 2, 'editor' ), array( 3, 'Canonical', '0', 1, 3, 'author' ), array( 4, '<b></b>', null, 2, 4, 'author' ), array( 5, 'Canonical', 'Printed', 3, 1, 'editor' ), array( 6, 'Old Two', '   ', 4, 2, 'translator' ), array( 7, 'Canonical', 'A\\B', 5, 3, 'translator' ) ) as $credit ) {
	$credit_db->projection_rows[] = (object) array(
		'author_id'    => $credit[4],
		'author_role'  => $credit[5],
		'id'           => $credit[0],
		'name'         => $credit[1],
		'display_name' => $credit[2],
		'sort_order'   => $credit[3],
	);
}
$sync_credits    = ( new ReflectionClass( Free_Library_REST_Authors_Controller::class ) )->getMethod( 'sync_item_author_strings' );
$credit_preimage = array_map( 'get_object_vars', $credit_db->projection_rows );
author_assert( true === $sync_credits->invoke( $controller, $credit_db, 1 ) && 'Printed, Old Two, 0, Printed, Old Two, A\\B' === $credit_db->item_projection, 'Author rename sync must preserve ordered printed, fallback, zero, repeated-role and literal backslash credits.' );
author_assert( array_map( 'get_object_vars', $credit_db->projection_rows ) === $credit_preimage, 'Projection sync must leave canonical joined identity and relationship rows unchanged.' );
foreach ( array(
	null,
	false,
	(object) array(),
	array( array() ),
	array(
		1 => (object) array(
			'name'         => 'Name',
			'display_name' => null,
		),
	),
	array( (object) array() ),
	array(
		(object) array(
			'name'         => 1,
			'display_name' => null,
		),
	),
	array(
		(object) array(
			'name'         => 'Name',
			'display_name' => false,
		),
	),
) as $shape ) {
	$credit_db->projection_override = true;
	$credit_db->projection_result   = $shape;
	$credit_db->item_projection     = 'Before';
	$result                         = $sync_credits->invoke( $controller, $credit_db, 1 );
	author_assert( is_wp_error( $result ) && 'author_sync_failed' === $result->get_error_code() && 'Before' === $credit_db->item_projection, 'Malformed joined author reads must fail without a projection update.' );
}
$credit_db->projection_fault = true;
$result                      = $sync_credits->invoke( $controller, $credit_db, 1 );
author_assert( is_wp_error( $result ) && 'author_sync_failed' === $result->get_error_code() && 'Before' === $credit_db->item_projection, 'A failed joined author read must fail without a projection update.' );

$author_list_db                    = $GLOBALS['wpdb'];
$author_list_db->queries           = array();
$author_list_db->prepared          = array();
$author_list_db->item_count        = 1;
$author_list_db->last_error        = '';
$author_list_db->author_list_fault = 'count-global-replace';
$GLOBALS['author_cache_bumps']     = 0;
$GLOBALS['author_events']          = array();
$GLOBALS['author_provider_events'] = array();
$GLOBALS['author_toc_expansions']  = array();
$GLOBALS['author_save_calls']      = array();
$result                            = $controller->get_authors( new WP_REST_Request() );
author_assert(
	author_error_is( $result, 'db_error', 500 )
		&& 'The author list could not be loaded.' === $result->get_error_message()
		&& array( 'status' => 500 ) === $result->get_error_data()
		&& $GLOBALS['wpdb'] !== $author_list_db
		&& 'captured count diagnostic' === $author_list_db->last_error
		&& 1 === count( $author_list_db->queries )
		&& false !== strpos( $author_list_db->queries[0], 'COUNT(*)' )
		&& 0 === $GLOBALS['author_cache_bumps']
		&& array() === $GLOBALS['author_events']
		&& array() === $GLOBALS['author_provider_events']
		&& array() === $GLOBALS['author_toc_expansions']
		&& array() === $GLOBALS['author_save_calls'],
	'A replaced global driver cannot hide the captured count driver failure or proceed to the page read.'
);

$author_list_db                    = $GLOBALS['wpdb'];
$author_list_db->queries           = array();
$author_list_db->prepared          = array();
$author_list_db->item_count        = 1;
$author_list_db->last_error        = '';
$author_list_db->author_list_fault = 'page-global-replace';
$result                            = $controller->get_authors( new WP_REST_Request() );
author_assert(
	author_error_is( $result, 'db_error', 500 )
		&& 'The author list could not be loaded.' === $result->get_error_message()
		&& array( 'status' => 500 ) === $result->get_error_data()
		&& $GLOBALS['wpdb'] !== $author_list_db
		&& 'captured page diagnostic' === $author_list_db->last_error
		&& 2 === count( $author_list_db->queries )
		&& false !== strpos( $author_list_db->queries[0], 'COUNT(*)' )
		&& false !== strpos( $author_list_db->queries[1], 'LIMIT ' )
		&& 0 === $GLOBALS['author_cache_bumps']
		&& array() === $GLOBALS['author_events']
		&& array() === $GLOBALS['author_provider_events']
		&& array() === $GLOBALS['author_toc_expansions']
		&& array() === $GLOBALS['author_save_calls'],
	'A replaced global driver cannot hide the captured page driver failure or return a partial list.'
);


/**
 * Exercise the private backend sync while keeping caller transaction ownership.
 *
 * @param Author_Boundary_WPDB $db Captured synthetic native driver.
 * @param mixed                $author_id Raw selected author ID.
 * @return mixed Existing synchronization outcome.
 */
function author_credit_sync( Author_Boundary_WPDB $db, $author_id = 1 ) {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the isolated actual-controller invocation to its selected native double.
	$GLOBALS['wpdb'] = $db;
	$method          = new ReflectionMethod( Free_Library_REST_Authors_Controller::class, 'sync_item_author_strings' );
	return $method->invoke( new Free_Library_REST_Authors_Controller(), $db, $author_id );
}

/**
 * Require the exact finite error and shared native ownership fences.
 *
 * @param mixed                $result Actual controller sync outcome.
 * @param Author_Boundary_WPDB $db Original native driver.
 * @param string               $message Existing literal failure message.
 * @param string               $label Fixed fault label.
 * @return void
 */
function author_credit_refusal( $result, Author_Boundary_WPDB $db, string $message, string $label ): void {
	author_assert( author_error_is( $result, 'author_sync_failed', 500 ) && $message === $result->get_error_message() && array( 'status' => 500 ) === $result->get_error_data() && ! str_contains( $result->get_error_message(), 'private' ), 'Sync uncertainty returns only the fixed finite500: ' . $label );
	author_assert( array() === array_filter( $db->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:START|COMMIT|ROLLBACK|SAVEPOINT|RELEASE)/', $sql ) ), 'Synchronization never takes or completes a transaction: ' . $label );
	if ( ( $GLOBALS['wpdb'] ?? null ) !== $db ) {
		author_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->prepared && 0 === $GLOBALS['wpdb']->sync_suppression_calls, 'Replacement driver receives no preparation, reads, updates or suppression: ' . $label );
	}
}

$sync_load_error   = 'Related Library items could not be loaded.';
$sync_credit_error = 'Related Library author strings could not be rebuilt.';
$sync_save_error   = 'A related Library author string could not be saved.';
$sync_cases        = array();
foreach ( array( 'false', 'throw', 'error', 'malformed_error', 'ack_true', 'ack_null', 'ack_float', 'ack_array', 'empty', 'whitespace', 'global' ) as $index => $fault ) {
	$sync_cases[] = array( array( 'items_prepare', 'credits_prepare', 'postimage_prepare' )[ $index % 3 ], $fault );
}
foreach ( array( 'false', 'throw', 'error', 'malformed_error', 'ack_true', 'ack_null', 'ack_string', 'ack_float', 'ack_negative', 'ack_array', 'ack_zero', 'count_string', 'count_float', 'count_null', 'count_true', 'count_negative', 'count_mismatch', 'global' ) as $index => $fault ) {
	$sync_cases[] = array( array( 'items_rows', 'credits_rows', 'postimage_rows' )[ $index % 3 ], $fault );
}
foreach ( array( 'items_rows', 'credits_rows', 'postimage_rows' ) as $point ) {
	$sync_cases[] = array( $point, 'stale' );
}
foreach ( array( 'false', 'throw', 'error', 'malformed_error', 'ack_true', 'ack_null', 'ack_string', 'ack_float', 'ack_array', 'ack_negative', 'ack_multiple', 'lost_ack', 'global' ) as $fault ) {
	$sync_cases[] = array( 'update', $fault );
}
foreach ( array( 'throw', 'error', 'malformed_error', 'ack_null', 'global' ) as $index => $fault ) {
	$sync_cases[] = array( array( 'items_prepare_restore', 'credits_prepare_restore', 'postimage_prepare_restore' )[ $index % 3 ], $fault );
	$sync_cases[] = array( array( 'items_rows_restore', 'credits_rows_restore', 'postimage_rows_restore' )[ $index % 3 ], $fault );
	$sync_cases[] = array( 'update_restore', $fault );
}
foreach ( $sync_cases as $index => [ $point, $fault ] ) {
	$db                           = new Author_Boundary_WPDB();
	$db->sync_item_override       = true;
	$db->sync_item_rows           = array( (object) array( 'item_id' => '501' ), (object) array( 'item_id' => 502 ) );
	$db->projection_rows          = array(
		(object) array(
			'id'           => 1,
			'sort_order'   => 0,
			'name'         => 'Fresh',
			'display_name' => null,
		),
	);
	$db->last_result              = array( (object) array( 'retained_truthy' => 'old native rows' ) );
	$db->num_rows                 = 1;
	$db->last_error               = 'stale previous diagnostic';
	$prior                        = 0 === $index % 2;
	$db->suppressed               = $prior;
	$db->transaction_active       = $prior;
	$db->sync_faults[ $point ][1] = $fault;
	$result                       = author_credit_sync( $db );
	$message                      = str_starts_with( $point, 'items_' ) ? $sync_load_error : ( str_starts_with( $point, 'credits_' ) ? $sync_credit_error : $sync_save_error );
	$label                        = $point . '/' . $fault;
	author_credit_refusal( $result, $db, $message, $label );
	author_assert( $prior === $db->suppressed && $prior === $db->transaction_active, 'Known native boolean suppression and caller transaction state are preserved: ' . $label );
	author_assert( count( $db->sync_updates ) <= 1 && 'Before' === $db->sync_items[502], 'Failure never writes a later item or compensates earlier progress: ' . $label );
	if ( str_starts_with( $point, 'items_' ) || str_starts_with( $point, 'credits_' ) ) {
		author_assert( array() === $db->sync_updates && 'Before' === $db->sync_items[501], 'Failed list or credit read refuses before this item update: ' . $label );
	}
	foreach ( $db->sync_calls as $calls ) {
		author_assert( 1 === $calls, 'Finite native operation is never retried: ' . $label );
	}
	foreach ( $db->sync_observations as $observation ) {
		if ( ! str_ends_with( $observation['point'], '_restore' ) ) {
			author_assert( $observation['suppressed'] && '' === $observation['diagnostic'], 'Native prepare/read/update starts with suppressed fresh diagnostics: ' . $label );
		}
	}
	if ( 'stale' === $fault ) {
		author_assert( ! empty( $db->last_result ), 'Truthful retained native rows cannot establish a read without its acknowledgment: ' . $point );
	}
}

foreach ( array( null, false, true, 0, -1, 1.0, '', '01', ' 1', '1 ', '+1', '-1', (string) PHP_INT_MAX . '0', array(), (object) array() ) as $raw_id ) {
	$db     = new Author_Boundary_WPDB();
	$result = author_credit_sync( $db, $raw_id );
	author_credit_refusal( $result, $db, $sync_load_error, 'raw-author-id' );
	author_assert( array() === $db->queries && array() === $db->prepared && 0 === $db->sync_suppression_calls, 'Invalid raw author identity refuses before every native operation.' );
}
foreach ( array( null, false, true, 0, -1, 501.0, '', '0501', ' 501', '501 ', '+501', '-501', (string) PHP_INT_MAX . '0', array(), (object) array() ) as $raw_id ) {
	$db                     = new Author_Boundary_WPDB();
	$db->sync_item_override = true;
	$db->sync_item_rows     = array( (object) array( 'item_id' => 501 ), (object) array( 'item_id' => $raw_id ) );
	$result                 = author_credit_sync( $db );
	author_credit_refusal( $result, $db, $sync_load_error, 'returned-item-id' );
	author_assert( array() === $db->sync_updates && ! isset( $db->sync_calls['credits_prepare'] ), 'Every returned item identity is admitted before even the first credit read or item update.' );
}

$sync_bad_rows = array(
	null,
	false,
	'rows',
	(object) array(),
	array(
		array(
			'item_id'      => 501,
			'name'         => 'Name',
			'display_name' => null,
		),
	),
	array( (object) array() ),
	array(
		1 => (object) array(
			'item_id'      => 501,
			'name'         => 'Name',
			'display_name' => null,
		),
	),
	array(
		new class() {
			/**
			 * Refuse magic native row access in the synthetic read result.
			 *
			 * @param string $name Untrusted property name.
			 * @return never
			 * @throws RuntimeException Whenever magic access is attempted.
			 */
			public function __get( $name ) {
				unset( $name );
				throw new RuntimeException( 'private magic credit access' );
			}
		},
	),
);
foreach ( $sync_bad_rows as $index => $rows ) {
	foreach ( array( 'items', 'credits', 'postimage' ) as $kind ) {
		$db = new Author_Boundary_WPDB();
		if ( 'items' === $kind ) {
			$db->sync_item_override = true;
			$db->sync_item_rows     = $rows;
		} elseif ( 'credits' === $kind ) {
			$db->sync_credit_rows[501] = $rows;
		} else {
			$db->sync_postimages[501] = $rows;
		}
		$result = author_credit_sync( $db );
		author_credit_refusal( $result, $db, 'items' === $kind ? $sync_load_error : ( 'credits' === $kind ? $sync_credit_error : $sync_save_error ), 'consumed-row-shape/' . $kind . '/' . $index );
		author_assert( ( 'postimage' === $kind ? 1 : 0 ) === count( $db->sync_updates ), 'Malformed consumed rows stop at their owning boundary without a later update.' );
	}
}
foreach ( array(
	(object) array( 'name' => null ),
	(object) array(
		'name'         => false,
		'display_name' => null,
	),
	(object) array(
		'name'         => 'Name',
		'display_name' => 0,
	),
) as $row ) {
	$db                        = new Author_Boundary_WPDB();
	$db->sync_credit_rows[501] = array( $row );
	$result                    = author_credit_sync( $db );
	author_credit_refusal( $result, $db, $sync_credit_error, 'unsupported-credit-field' );
	author_assert( array() === $db->sync_updates, 'Missing/nonstring nonnull consumed credit fields never reach update.' );
}
foreach ( array( 'Sync sanitizer throw', 'Sync sanitizer replace' ) as $name ) {
	$db                        = new Author_Boundary_WPDB();
	$db->sync_credit_rows[501] = array(
		(object) array(
			'name'         => $name,
			'display_name' => null,
		),
	);
	$result                    = author_credit_sync( $db );
	author_credit_refusal( $result, $db, $sync_credit_error, 'projection/' . $name );
	author_assert( array() === $db->sync_updates, 'Throwing or driver-replacing projection refuses this item update.' );
}

foreach ( array( 'ack_null', 'throw', 'malformed_error' ) as $fault ) {
	$db                             = new Author_Boundary_WPDB();
	$db->sync_suppression_faults[1] = $fault;
	$result                         = author_credit_sync( $db );
	author_credit_refusal( $result, $db, $sync_load_error, 'initial-suppression/' . $fault );
	author_assert( array() === $db->prepared && array() === $db->queries, 'Unadmitted native suppression never reaches preparation or a query.' );
}

foreach ( array(
	array(),
	array(
		(object) array(
			'id'          => 501,
			'item_author' => '',
		),
		(object) array(
			'id'          => 501,
			'item_author' => '',
		),
	),
	array(
		(object) array(
			'id'          => 502,
			'item_author' => '',
		),
	),
	array(
		(object) array(
			'id'          => '0501',
			'item_author' => '',
		),
	),
	array(
		(object) array(
			'id'          => true,
			'item_author' => '',
		),
	),
	array(
		(object) array(
			'id'          => 501.0,
			'item_author' => '',
		),
	),
	array(
		(object) array(
			'id'          => 501,
			'item_author' => null,
		),
	),
	array(
		(object) array(
			'id'          => 501,
			'item_author' => 0,
		),
	),
	array(
		(object) array(
			'id'          => 501,
			'item_author' => 'Other',
		),
	),
) as $rows ) {
	$db                           = new Author_Boundary_WPDB();
	$db->sync_postimages[501]     = $rows;
	$db->sync_faults['update'][1] = 'zero';
	$result                       = author_credit_sync( $db );
	author_credit_refusal( $result, $db, $sync_save_error, 'required-postimage' );
	author_assert( 1 === count( $db->sync_updates ), 'An acknowledged zero update still needs one exact canonical stored postimage, without retry.' );
}
foreach ( array( 0, 1 ) as $ack ) {
	$db                  = new Author_Boundary_WPDB();
	$db->sync_items[501] = '';
	if ( 0 === $ack ) {
		$db->sync_faults['update'][1] = 'noop';
	}
	author_assert( true === author_credit_sync( $db ) && '' === $db->sync_items[501] && 1 === $db->sync_calls['postimage_rows'], 'Integer0 unchanged and integer1 update both require and accept the exact stored string, including clean empty JOIN semantics.' );
}
foreach ( array( 1, '1', PHP_INT_MAX, (string) PHP_INT_MAX ) as $author_id ) {
	$db                     = new Author_Boundary_WPDB();
	$db->sync_item_override = true;
	$db->sync_item_rows     = array();
	author_assert( true === author_credit_sync( $db, $author_id ) && array() === $db->sync_updates && 1 === $db->sync_calls['items_rows'], 'Canonical integer/decimal author IDs and a clean acknowledged empty item list succeed without updates.' );
}
$db                        = new Author_Boundary_WPDB();
$db->sync_credit_rows[501] = array(
	(object) array(
		'name'         => null,
		'display_name' => null,
	),
	(object) array(
		'name'         => '0',
		'display_name' => '',
	),
	(object) array(
		'name'         => 'Fallback',
		'display_name' => '0',
	),
	(object) array(
		'name'         => ' Name ',
		'display_name' => '  ',
	),
);
author_assert( true === author_credit_sync( $db ) && '0, 0, Name' === $db->sync_items[501], 'NULL/empty fallback, literal zero and trimming preserve the existing credit projection.' );

$db                        = new Author_Boundary_WPDB();
$db->sync_item_override    = true;
$db->sync_item_rows        = array( (object) array( 'item_id' => 502 ), (object) array( 'item_id' => '501' ), (object) array( 'item_id' => 502 ) );
$db->sync_credit_rows[501] = array(
	(object) array(
		'name'         => 'One',
		'display_name' => null,
	),
);
$db->sync_credit_rows[502] = array(
	(object) array(
		'name'         => 'Two',
		'display_name' => null,
	),
);
author_assert( true === author_credit_sync( $db ) && array( 502, 501, 502 ) === array_map( static fn( array $write ): int => $write[2]['id'], $db->sync_updates ), 'The complete initial list retains its order and duplicate items without deduplication.' );
foreach ( $db->sync_updates as $write ) {
	author_assert( 'wp_free_library_items' === $write[0] && array( 'item_author' => 501 === $write[2]['id'] ? 'One' : 'Two' ) === $write[1] && array( '%s' ) === $write[3] && array( '%d' ) === $write[4], 'Each native update uses only the fixed canonical table, intended text, admitted ID and native formats.' );
}
$db                           = new Author_Boundary_WPDB();
$db->sync_item_override       = true;
$db->sync_item_rows           = array( (object) array( 'item_id' => 501 ), (object) array( 'item_id' => 502 ) );
$db->sync_credit_rows[501]    = array(
	(object) array(
		'name'         => 'First persisted',
		'display_name' => null,
	),
);
$db->sync_faults['credits_rows'][1] = 'false';
$result                       = author_credit_sync( $db );
author_credit_refusal( $result, $db, $sync_credit_error, 'batched-credit-read' );
author_assert( array() === $db->sync_updates, 'A failed batched credit read refuses before any item update.' );
foreach ( array( 'update' ) as $point ) {
	$db                           = new Author_Boundary_WPDB();
	$db->sync_item_override       = true;
	$db->sync_item_rows           = array( (object) array( 'item_id' => 501 ), (object) array( 'item_id' => 502 ), (object) array( 'item_id' => 503 ) );
	$db->sync_items[503]          = 'Later';
	$db->sync_credit_rows[501]    = array(
		(object) array(
			'name'         => 'First persisted',
			'display_name' => null,
		),
	);
	$db->sync_faults[ $point ][2] = 'false';
	$result                       = author_credit_sync( $db );
	author_credit_refusal( $result, $db, 'update' === $point ? $sync_save_error : $sync_credit_error, 'second-item/' . $point );
	author_assert( 'First persisted' === $db->sync_items[501] && 'Before' === $db->sync_items[502] && 'Later' === $db->sync_items[503] && ! array_filter( $db->sync_updates, static fn( array $write ): bool => 503 === $write[2]['id'] ), 'A later failure retains actual first-item progress, leaves the failed/later item untouched and performs no compensation.' );
}


$db                               = new Author_Boundary_WPDB();
$db->author_row                   = (object) array(
	'id'   => 1,
	'name' => 'Old',
	'slug' => 'one',
);
$db->sync_faults['items_rows'][1] = 'false';
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exercise the actual update caller against the isolated failing sync driver.
$GLOBALS['wpdb']               = $db;
$GLOBALS['author_editor']      = true;
$GLOBALS['author_cache_bumps'] = 0;
$GLOBALS['author_save_calls']  = array();
$result                        = $controller->update_author(
	author_route_request(
		'POST',
		'one',
		array(
			'slug' => 'one',
			'name' => 'Changed',
		)
	)
);
author_credit_refusal( $result, $db, $sync_load_error, 'existing-update-caller' );
author_assert( 1 === count( $GLOBALS['author_save_calls'] ) && 1 === $GLOBALS['author_save_calls'][0]['author_id'] && 0 === $GLOBALS['author_cache_bumps'] && 2 === count( $db->queries ), 'Existing update invokes primary save once before the sync error, then skips cache/refetch without claiming compensation.' );

$db                               = new Author_Boundary_WPDB();
$db->locked_authors               = array(
	(object) array(
		'id'   => 1,
		'name' => 'Primary',
		'slug' => 'primary',
	),
	(object) array(
		'id'   => 2,
		'name' => 'Source',
		'slug' => 'source',
	),
);
$db->sync_faults['items_rows'][1] = 'false';
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Preserve the merge caller's existing transaction ownership around a finite sync failure.
$GLOBALS['wpdb']                       = $db;
$GLOBALS['author_cache_bumps']         = 0;
$GLOBALS['author_merge_filter_calls']  = array();
$GLOBALS['author_merge_filter_result'] = true;
$result                                = $controller->merge_authors(
	new WP_REST_Request(
		'POST',
		'',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( 2 ),
		)
	)
);
author_assert( author_error_is( $result, 'author_merge_failed', 500 ) && 'The authors could not be merged safely.' === $result->get_error_message() && ! $db->transaction_active && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->queries, true ) && 0 === $GLOBALS['author_cache_bumps'], 'A required sync failure reaches the unchanged merge abort path and leaves completion with its owning caller.' );
author_assert( 1 === count( $GLOBALS['author_merge_filter_calls'] ) && array( 2 ) === $GLOBALS['author_merge_filter_calls'][0][1], 'The existing merge adapter still receives the complete source set before sync; no replacement authority is introduced.' );


/**
 * Build an isolated public create/update with an unchanged-name update preflight.
 *
 * @return array Exact controller, original driver, request and response.
 */
function author_completion_context(): array {
	$db             = new Author_Boundary_WPDB();
	$db->author_row = author_fixture( 10, 'encoded%2Fauthor', 'Same name' );
	$controller     = new class() extends Free_Library_REST_Authors_Controller {
		/**
		 * Number of final profile invocations.
		 *
		 * @var int
		 */
		public int $refetches = 0;
		/**
		 * Exact slugs consumed by the synthetic final GET.
		 *
		 * @var list<mixed>
		 */
		public array $refetch_slugs = array();
		/**
		 * Selected native profile response.
		 *
		 * @var mixed
		 */
		public mixed $response;
		/**
		 * Selected throwing or driver/diagnostic fault during the GET.
		 *
		 * @var string
		 */
		public string $refetch_fault = '';

		/**
		 * Return the selected final result without bypassing create/update preflight.
		 *
		 * @param WP_REST_Request $request Actual constructed final GET request.
		 * @return mixed Selected profile result.
		 * @throws RuntimeException For the selected final-read failure.
		 */
		public function get_author( $request ) {
			++$this->refetches;
			$this->refetch_slugs[] = $request['slug'];
			if ( 'throw' === $this->refetch_fault ) {
				throw new RuntimeException( 'private final profile exception' );
			}
			if ( 'global' === $this->refetch_fault ) {
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Lose captured ownership during the synthetic final GET only.
				$GLOBALS['wpdb'] = new Author_Boundary_WPDB();
			}
			if ( 'error' === $this->refetch_fault ) {
				$GLOBALS['wpdb']->last_error = 'private final profile diagnostic';
			}
			if ( 'malformed_error' === $this->refetch_fault ) {
				$GLOBALS['wpdb']->last_error = array( 'private malformed final diagnostic' );
			}
			return $this->response;
		}

	};
	$response       = new WP_REST_Response(
		array(
			'id'     => '10',
			'slug'   => 'encoded%2Fauthor',
			'opaque' => array( 'preserved' ),
		)
	);
	$response->header( 'X-Synthetic', 'retained' );
	$response->add_links( array( 'self' => array( 'href' => '/library/authors/encoded%2Fauthor' ) ) );
	$controller->response = $response;
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind only the selected isolated caller preflight/completion driver.
	$GLOBALS['wpdb']                       = $db;
	$GLOBALS['author_editor']              = true;
	$GLOBALS['author_save_calls']          = array();
	$GLOBALS['author_save_replace_driver'] = false;
	$GLOBALS['author_cache_bumps']         = 0;
	unset( $GLOBALS['author_save_result'] );
	Free_Library_Public_Cache_Completion::$calls      = 0;
	Free_Library_Public_Cache_Completion::$fault_mode = '';
	Free_Library_Public_Cache_Completion::$result     = true;
	$request = new WP_REST_Request(
		'POST',
		'',
		array(
			'name' => 'Same name',
			'slug' => 'encoded%2Fauthor',
		)
	);
	return array( $controller, $db, $request, $response );
}

/**
 * Require finite uncertainty and at-most-once existing effects after saving.
 *
 * @param mixed                                $result Actual public callback result.
 * @param Free_Library_REST_Authors_Controller $controller Exact synthetic final GET owner.
 * @param Author_Boundary_WPDB                 $db Captured original database.
 * @param int                                  $cache_calls Expected fixed cache invocations.
 * @param int                                  $refetches Expected final GET invocations.
 * @param string                               $label Selected finite fault.
 * @return void
 */
function author_completion_unconfirmed( $result, Free_Library_REST_Authors_Controller $controller, Author_Boundary_WPDB $db, int $cache_calls, int $refetches, string $label ): void {
	author_assert( author_error_is( $result, 'rest_author_save_unconfirmed', 500 ) && 'The author save could not be confirmed.' === $result->get_error_message() && array( 'status' => 500 ) === $result->get_error_data(), 'Completed-save uncertainty exposes only the fixed500: ' . $label );
	author_assert( 1 === count( $GLOBALS['author_save_calls'] ) && Free_Library_Public_Cache_Completion::$calls === $cache_calls && $refetches === $controller->refetches && $cache_calls >= $GLOBALS['author_cache_bumps'], 'Save, fixed cache completion and final GET are called at most once without a raw-bump fallback: ' . $label );
	author_assert( array() === array_filter( $db->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:START|COMMIT|ROLLBACK|SAVEPOINT|RELEASE)/', $sql ) ), 'REST completion introduces no transaction controls or compensation: ' . $label );
	if ( ( $GLOBALS['wpdb'] ?? null ) !== $db ) {
		author_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->prepared && 0 === $GLOBALS['wpdb']->sync_suppression_calls, 'Replacement global receives no foreign profile reads or database operations: ' . $label );
	}
}

foreach ( array( true, false ) as $created ) {
	foreach ( array( 10, '10' ) as $saved_id ) {
		[ $completion, $db, $request, $response ] = author_completion_context();
		$GLOBALS['author_save_result']            = array(
			'id'   => $saved_id,
			'slug' => 'encoded%2Fauthor',
		);
		$before_data                              = $response->get_data();
		$before_links                             = $response->get_links();
		$before_headers                           = $response->get_headers();
		$method                                   = $created ? 'create_author' : 'update_author';
		if ( ! $created ) {
			$request->set_url_params( array( 'slug' => 'encoded%2Fauthor' ) );
		}
		$result = $completion->$method( $request );
		author_assert( $response === $result && ( $created ? 201 : 200 ) === $response->get_status() && $before_data === $response->get_data() && $before_links === $response->get_links() && $before_headers === $response->get_headers(), 'Healthy create/update retain the exact body, string identity representation, links and headers, setting201 only for creation.' );
		author_assert( 1 === count( $GLOBALS['author_save_calls'] ) && 1 === Free_Library_Public_Cache_Completion::$calls && 1 === $GLOBALS['author_cache_bumps'] && 1 === $completion->refetches && array( 'encoded%2Fauthor' ) === $completion->refetch_slugs, 'Canonical native/string saved IDs and the exact percent-encoded slug complete each effect exactly once.' );
	}
}
[ $completion, $db, $request, $response ] = author_completion_context();
$completion->response                     = new WP_REST_Response(
	array(
		'id'   => 10,
		'slug' => 'encoded%2Fauthor',
	)
);
author_assert( $completion->create_author( $request ) === $completion->response && 10 === $completion->response->get_data()['id'], 'Canonical integer identity echoes are admitted without changing their representation.' );

$completion_cases = array();
foreach ( array( 'false', 'throw', 'global', 'error', 'malformed_error', 'integer', 'null' ) as $fault ) {
	$completion_cases[] = array( 'cache', $fault, null );
}
foreach ( array( 'throw', 'global', 'error', 'malformed_error' ) as $fault ) {
	$completion_cases[] = array( 'refetch', $fault, null );
}
foreach ( array( 'data_throw', 'status_throw', 'data_global' ) as $fault ) {
	$completion_cases[] = array( 'accessor', $fault, null );
}
foreach ( array(
	new WP_Error( 'rest_author_not_found', 'Private404 detail', array( 'status' => 404 ) ),
	new WP_Error( 'native_other', 'Private503 detail', array( 'status' => 503 ) ),
	null,
	false,
	array(
		'id'   => 10,
		'slug' => 'encoded%2Fauthor',
	),
	(object) array(
		'id'   => 10,
		'slug' => 'encoded%2Fauthor',
	),
) as $value ) {
	$completion_cases[] = array( 'response', 'not-response', $value );
}
foreach ( array(
	null,
	false,
	'body',
	(object) array(),
	array(),
	array( 'slug' => 'encoded%2Fauthor' ),
	array( 'id' => 10 ),
	array(
		'id'   => 11,
		'slug' => 'encoded%2Fauthor',
	),
	array(
		'id'   => '010',
		'slug' => 'encoded%2Fauthor',
	),
	array(
		'id'   => true,
		'slug' => 'encoded%2Fauthor',
	),
	array(
		'id'   => 10.0,
		'slug' => 'encoded%2Fauthor',
	),
	array(
		'id'   => 10,
		'slug' => 'encoded/author',
	),
	array(
		'id'   => 10,
		'slug' => 'Encoded%2Fauthor',
	),
	array(
		'id'   => 10,
		'slug' => null,
	),
) as $value ) {
	$completion_cases[] = array( 'body', 'wrong-body', $value );
}
foreach ( array( 201, 204, 404, 500, '200', true, null ) as $value ) {
	$completion_cases[] = array( 'status', 'wrong-status', $value );
}
foreach ( array(
	null,
	false,
	'saved',
	(object) array(
		'id'   => 10,
		'slug' => 'encoded%2Fauthor',
	),
	array(),
	array( 'slug' => 'encoded%2Fauthor' ),
	array( 'id' => 10 ),
	array(
		'id'   => 0,
		'slug' => 'encoded%2Fauthor',
	),
	array(
		'id'   => '0',
		'slug' => 'encoded%2Fauthor',
	),
	array(
		'id'   => true,
		'slug' => 'encoded%2Fauthor',
	),
	array(
		'id'   => 10.0,
		'slug' => 'encoded%2Fauthor',
	),
	array(
		'id'   => '010',
		'slug' => 'encoded%2Fauthor',
	),
	array(
		'id'   => ' 10',
		'slug' => 'encoded%2Fauthor',
	),
	array(
		'id'   => (string) PHP_INT_MAX . '0',
		'slug' => 'encoded%2Fauthor',
	),
	array(
		'id'   => 10,
		'slug' => '',
	),
	array(
		'id'   => 10,
		'slug' => null,
	),
	array(
		'id'   => 10,
		'slug' => false,
	),
	array(
		'id'   => 10,
		'slug' => 10,
	),
) as $value ) {
	$completion_cases[] = array( 'service', 'malformed-result', $value );
}
$completion_cases[] = array( 'service-drift', 'global', null );
foreach ( $completion_cases as $index => [ $point, $fault, $value ] ) {
	[ $completion, $db, $request, $response ] = author_completion_context();
	$created                                  = 0 === $index % 2;
	$method                                   = $created ? 'create_author' : 'update_author';
	if ( ! $created ) {
		$request->set_url_params( array( 'slug' => 'encoded%2Fauthor' ) );
	}
	$cache_calls = 1;
	$refetches   = 1;
	if ( 'cache' === $point ) {
		$refetches = 0;
		if ( in_array( $fault, array( 'false', 'integer', 'null' ), true ) ) {
			Free_Library_Public_Cache_Completion::$result = match ( $fault ) {
				'false' => false,
				'integer' => 1,
				default => null
			};
		} else {
			Free_Library_Public_Cache_Completion::$fault_mode = $fault;
		}
	} elseif ( 'refetch' === $point ) {
		$completion->refetch_fault = $fault;
	} elseif ( 'accessor' === $point ) {
		$completion->response                   = new WP_REST_Response( $response->get_data() );
		$completion->response->completion_fault = $fault;
	} elseif ( 'response' === $point ) {
		$completion->response = $value;
	} elseif ( 'body' === $point ) {
		$completion->response = new WP_REST_Response( $value );
	} elseif ( 'status' === $point ) {
		$response->status = $value;
	} elseif ( 'service' === $point ) {
		$GLOBALS['author_save_result'] = $value;
		$cache_calls                   = 0;
		$refetches                     = 0;
	} else {
		$GLOBALS['author_save_replace_driver'] = true;
		$cache_calls                           = 0;
		$refetches                             = 0;
	}
	$result = $completion->$method( $request );
	author_completion_unconfirmed( $result, $completion, $db, $cache_calls, $refetches, $method . '/' . $point . '/' . $fault );
}

foreach ( array( 'private stale diagnostic', false ) as $diagnostic ) {
	[ $completion, $db, $request, $response ] = author_completion_context();
	$db->last_error                           = $diagnostic;
	$result                                   = $completion->create_author( $request );
	author_completion_unconfirmed( $result, $completion, $db, 0, 0, 'before-cache-diagnostic' );
}
foreach ( array( true, false ) as $created ) {
	[ $completion, $db, $request, $response ] = author_completion_context();
	$early                                    = new WP_Error( 'existing_service_failure', 'Existing service failure.', array( 'status' => 409 ) );
	$GLOBALS['author_save_result']            = $early;
	$method                                   = $created ? 'create_author' : 'update_author';
	if ( ! $created ) {
		$request->set_url_params( array( 'slug' => 'encoded%2Fauthor' ) );
	}
	$result = $completion->$method( $request );
	author_assert( $early === $result && 1 === count( $GLOBALS['author_save_calls'] ) && 0 === Free_Library_Public_Cache_Completion::$calls && 0 === $completion->refetches && 0 === $GLOBALS['author_cache_bumps'], 'Existing service WP_Error propagates unchanged before cache/refetch for both callers.' );
	[ $completion, $db, $request, $response ] = author_completion_context();
	$GLOBALS['author_editor']                 = false;
	if ( ! $created ) {
		$request->set_url_params( array( 'slug' => 'encoded%2Fauthor' ) );
	}
	$result = $completion->$method( $request );
	author_assert( author_error_is( $result, 'rest_forbidden', 403 ) && array() === $GLOBALS['author_save_calls'] && 0 === Free_Library_Public_Cache_Completion::$calls && 0 === $completion->refetches && array() === $db->queries, 'Existing permission refusal remains before preflight, save and completion.' );
}
[ $completion, $db, $request, $response ] = author_completion_context();
$db->author_profile_initial_fault         = 'read-error';
$request->set_url_params( array( 'slug' => 'encoded%2Fauthor' ) );
$result = $completion->update_author( $request );
author_assert( author_error_is( $result, 'db_error', 500 ) && array() === $GLOBALS['author_save_calls'] && 0 === Free_Library_Public_Cache_Completion::$calls && 0 === $completion->refetches, 'Existing update preflight failure remains unchanged before service/cache/final GET.' );
[ $completion, $db, $request, $response ] = author_completion_context();
$request['name']                          = 'Changed name';
$request->set_url_params( array( 'slug' => 'encoded%2Fauthor' ) );
$db->sync_faults['items_rows'][1] = 'false';
$result                           = $completion->update_author( $request );
author_assert( author_error_is( $result, 'author_sync_failed', 500 ) && 'Related Library items could not be loaded.' === $result->get_error_message() && 1 === count( $GLOBALS['author_save_calls'] ) && 0 === Free_Library_Public_Cache_Completion::$calls && 0 === $completion->refetches && 0 === $GLOBALS['author_cache_bumps'], 'Existing name-triggered sync failure propagates after save and before completion, without claiming compensation.' );
foreach ( array( 'is_structured', 'entity_type', 'honorific_prefix', 'first_name', 'middle_name', 'last_name_prefix', 'last_name', 'honorific_suffix' ) as $field ) {
	[ $completion, $db, $request, $response ] = author_completion_context();
	$request->set_url_params( array( 'slug' => 'encoded%2Fauthor' ) );
	$request[ $field ]                = 'is_structured' === $field ? true : ( 'entity_type' === $field ? 'person' : 'Changed component' );
	$db->sync_faults['items_rows'][1] = 'false';
	$result                           = $completion->update_author( $request );
	author_assert( author_error_is( $result, 'author_sync_failed', 500 ) && 1 === count( $GLOBALS['author_save_calls'] ) && 1 === ( $db->sync_calls['items_rows'] ?? 0 ) && 0 === Free_Library_Public_Cache_Completion::$calls && 0 === $completion->refetches, 'Every component/classification key triggers the existing checked sync after saving and preserves partial-failure behavior: ' . $field );
}
foreach ( array( array( 'last_name' => 'Changed' ), array( 'is_structured' => false ), array( 'honorific_suffix' => null ), array( 'bio' => 'Metadata only' ) ) as $input ) {
	[ $completion, $db, $request, $response ] = author_completion_context();
	$request->set_url_params( array( 'slug' => 'encoded%2Fauthor' ) );
	foreach ( $input as $field => $value ) {
		$request[ $field ] = $value;
	}
	$result        = $completion->update_author( $request );
	$expected_sync = array_key_exists( 'bio', $input ) ? 0 : 1;
	author_assert( $result instanceof WP_REST_Response && 200 === $result->status && ( $db->sync_calls['items_rows'] ?? 0 ) === $expected_sync && 1 === count( $GLOBALS['author_save_calls'] ) && 1 === Free_Library_Public_Cache_Completion::$calls, 'Component/classification presence, including null, synchronizes; bio-only input adds no sync.' );
}
[ $completion, $db, $request, $response ] = author_completion_context();
$request->set_url_params( array( 'slug' => 'encoded%2Fauthor' ) );
$request['name']               = 'Requested replacement';
$component_error               = new WP_Error(
	'rest_author_name_components_required',
	'Edit the name components or switch to a plain name.',
	array(
		'status' => 400,
		'field'  => 'name',
	)
);
$GLOBALS['author_save_result'] = $component_error;
$result                        = $completion->update_author( $request );
author_assert(
	$component_error === $result && array(
		'status' => 400,
		'field'  => 'name',
	) === $result->get_error_data() && array() === $db->sync_calls && 0 === Free_Library_Public_Cache_Completion::$calls && 0 === $completion->refetches,
	'The addressed structured name-only refusal propagates before synchronization or completion.'
);
unset( $GLOBALS['author_save_result'] );

// A successful service save still requires a healthy actual profile readback.
$bio_completion_globals = array();
foreach ( array( 'wpdb', 'author_editor', 'author_save_calls', 'author_save_replace_driver', 'author_cache_bumps', 'author_save_result', 'author_profile_active', 'author_adapter_bio', 'author_provider_events', 'author_events', 'author_toc_expansions' ) as $key ) {
	$bio_completion_globals[ $key ] = array( array_key_exists( $key, $GLOBALS ), $GLOBALS[ $key ] ?? null );
}
$bio_completion_cache = array( Free_Library_Public_Cache_Completion::$calls, Free_Library_Public_Cache_Completion::$fault_mode, Free_Library_Public_Cache_Completion::$result );
try {
	[ , $bio_completion_db, $bio_completion_request ] = author_completion_context();
	$bio_completion_db->author_row->author_type       = 'network';
	$bio_completion_db->author_row->network_user_id   = 42;
	$GLOBALS['author_profile_active']                 = true;
	$GLOBALS['author_adapter_bio']                    = array( 'private readback biography canary' );
	$bio_completion_request->set_url_params( array( 'slug' => 'encoded%2Fauthor' ) );
	$bio_completion_result = ( new Free_Library_REST_Authors_Controller() )->update_author( $bio_completion_request );
	author_assert( author_error_is( $bio_completion_result, 'rest_author_save_unconfirmed', 500 ) && 'The author save could not be confirmed.' === $bio_completion_result->get_error_message() && array( 'status' => 500 ) === $bio_completion_result->get_error_data(), 'Malformed biography during actual final GET cannot acknowledge a successful service save or reveal provider data' );
	author_assert( 1 === count( $GLOBALS['author_save_calls'] ) && 1 === Free_Library_Public_Cache_Completion::$calls && ! array_filter( $bio_completion_db->queries, static fn( string $sql ): bool => str_starts_with( $sql, 'ROLLBACK' ) ), 'Failed biography readback never repeats the acknowledged service save or claims compensation' );
} finally {
	foreach ( $bio_completion_globals as $key => [ $present, $value ] ) {
		if ( $present ) {
			$GLOBALS[ $key ] = $value;
		} else {
			unset( $GLOBALS[ $key ] );
		}
	}
	[ Free_Library_Public_Cache_Completion::$calls, Free_Library_Public_Cache_Completion::$fault_mode, Free_Library_Public_Cache_Completion::$result ] = $bio_completion_cache;
}
unset( $GLOBALS['author_save_result'] );
$GLOBALS['author_save_replace_driver'] = false;


/**
 * Bind one complete merge to the existing finite native fault double.
 *
 * @param array|null $params Optional request parameters; null uses the accepted duplicate-order case.
 * @return array{0:Author_Boundary_WPDB,1:WP_REST_Request} Fixed merge inputs.
 */
function author_merge_context( ?array $params = null ): array {
	$db = new Author_Boundary_WPDB();
	Author_Boundary_WPDB::bind_global_database( $db );
	Free_Library_Database::$instance_calls = 0;
	Free_Library_Database::$table_lookups  = array();
	$db->locked_authors                    = array(
		author_fixture( 1, 'primary', 'Primary' ),
		author_fixture( 2, 'source', 'Source' ),
		author_fixture( 3, 'another', 'Another' ),
	);
	$GLOBALS['author_editor']              = true;
	$GLOBALS['author_cache_bumps']         = 0;
	$GLOBALS['author_merge_filter_calls']  = array();
	$GLOBALS['author_merge_filter_result'] = true;
	$GLOBALS['author_merge_events']        = array();
	$GLOBALS['author_merge_replace_at']    = '';

	$GLOBALS['author_merge_action_fault'] = '';

	Free_Library_Public_Cache_Completion::$calls      = 0;
	Free_Library_Public_Cache_Completion::$result     = true;
	Free_Library_Public_Cache_Completion::$fault_mode = '';
	return array(
		$db,
		new WP_REST_Request(
			'POST',
			'',
			$params ?? array(
				'primary_id'      => 1,
				'merge_ids'       => array( 2, 3, 2, 1, 3 ),
				'make_pseudonyms' => true,
			)
		),
	);
}

/**
 * Prove one original rollback, bounded work and no replacement SQL on uncertainty.
 *
 * @param mixed                $result Actual merge outcome.
 * @param Author_Boundary_WPDB $db Original database.
 * @param string               $label Selected fault description.
 */
function author_merge_refusal( $result, Author_Boundary_WPDB $db, string $label ): void {
	author_assert( author_error_is( $result, 'author_merge_failed', 500 ) && 'The authors could not be merged safely.' === $result->get_error_message() && array( 'status' => 500 ) === $result->get_error_data(), 'Merge uncertainty keeps its fixed finite failure: ' . $label );
	author_assert( 1 === count( array_keys( $db->queries, 'ROLLBACK AND NO CHAIN NO RELEASE', true ) ) && ! $db->transaction_active && 0 === $GLOBALS['author_cache_bumps'] && 0 === Free_Library_Public_Cache_Completion::$calls && ! in_array( 'free_library_authors_merged', array_column( $GLOBALS['author_merge_events'], 0 ), true ), 'Merge failure cleans the original once and skips cache/action completion: ' . $label );
	author_assert( count( $db->queries ) < 60 && count( $db->prepared ) < 35 && count( $GLOBALS['author_merge_filter_calls'] ) <= 1, 'Failed bounded merge never retries its callbacks or native work: ' . $label . ' (queries=' . count( $db->queries ) . ', prepared=' . count( $db->prepared ) . ')' );
	if ( $GLOBALS['wpdb'] !== $db ) {
		$replacement = $GLOBALS['wpdb'];
		author_assert( array() === $replacement->queries && array() === $replacement->prepared && 0 === $replacement->sync_suppression_calls, 'Replacement receives no SQL, suppression or cleanup: ' . $label );
	}
}

$overflow_identity      = (string) PHP_INT_MAX . '0';
$invalid_merge_requests = array(
	array( 'missing-primary', array( 'merge_ids' => array( 2 ) ) ),
	array( 'missing-source-list', array( 'primary_id' => 1 ) ),
	array(
		'integer-source-list',
		array(
			'primary_id' => 1,
			'merge_ids'  => 2,
		),
	),
	array(
		'string-source-list',
		array(
			'primary_id' => 1,
			'merge_ids'  => '2',
		),
	),
	array(
		'null-source-list',
		array(
			'primary_id' => 1,
			'merge_ids'  => null,
		),
	),
	array(
		'associative-source-list',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( 'source' => 2 ),
		),
	),
	array(
		'sparse-source-list',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( 1 => 2 ),
		),
	),
	array(
		'empty-source-list',
		array(
			'primary_id' => 1,
			'merge_ids'  => array(),
		),
	),
	array(
		'only-primary-sources',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( 1, 1 ),
		),
	),
	array(
		'overflow-source',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( $overflow_identity ),
		),
	),
	array(
		'array-pseudonym-flag',
		array(
			'primary_id'      => 1,
			'merge_ids'       => array( 2 ),
			'make_pseudonyms' => array( 'true' ),
		),
	),
	array(
		'object-pseudonym-flag',
		array(
			'primary_id'      => 1,
			'merge_ids'       => array( 2 ),
			'make_pseudonyms' => (object) array( 'enabled' => true ),
		),
	),
	array(
		'float-pseudonym-flag',
		array(
			'primary_id'      => 1,
			'merge_ids'       => array( 2 ),
			'make_pseudonyms' => 1.0,
		),
	),
	array(
		'invalid-after-source-duplicate',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( 2, 2, '02' ),
		),
	),
	array(
		'invalid-after-primary-exclusion',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( 1, false ),
		),
	),
	array(
		'101-distinct-sources',
		array(
			'primary_id' => 1,
			'merge_ids'  => range( 2, 102 ),
		),
	),
);
foreach ( array( false, true, 0, -1, 1.0, '', ' ', ' 1', '+1', '01', '1e0', '1.0', '1x', null, array(), (object) array(), $overflow_identity ) as $index => $invalid_primary ) {
	$invalid_merge_requests[] = array(
		'invalid-primary/' . $index,
		array(
			'primary_id' => $invalid_primary,
			'merge_ids'  => array( 2 ),
		),
	);
}
foreach ( array( false, true, 0, -1, 2.0, '', ' ', ' 2', '+2', '02', '2e0', '2.0', '2x', null, array(), (object) array(), $overflow_identity ) as $index => $invalid_source ) {
	$invalid_merge_requests[] = array(
		'invalid-source/' . $index,
		array(
			'primary_id' => 1,
			'merge_ids'  => array( $invalid_source ),
		),
	);
}

foreach ( $invalid_merge_requests as [ $label, $params ] ) {
	[ $db, $request ] = author_merge_context( $params );
	$result           = $controller->merge_authors( $request );
	author_assert(
		author_error_is( $result, 'invalid_params', 400 )
			&& 'Invalid merge parameters.' === $result->get_error_message()
			&& array( 'status' => 400 ) === $result->get_error_data(),
		'Invalid merge request keeps its exact finite 400 response: ' . $label
	);
	author_assert(
		0 === Free_Library_Database::$instance_calls
			&& array() === Free_Library_Database::$table_lookups
			&& array() === $db->prepared
			&& array() === $db->queries
			&& array() === $db->sync_calls
			&& array() === $db->sync_observations
			&& ! $db->transaction_active
			&& ! $db->suppressed
			&& 0 === $db->sync_suppression_calls
			&& array() === $GLOBALS['author_merge_filter_calls']
			&& array() === $GLOBALS['author_merge_events']
			&& 0 === $GLOBALS['author_cache_bumps']
			&& 0 === Free_Library_Public_Cache_Completion::$calls,
		'Invalid merge request stops before table lookup, SQL/transaction, callbacks, writes and cache completion: ' . $label
	);
}

$admitted_lock_cases   = array(
	array(
		'canonical-string-ids',
		array(
			'primary_id' => '1',
			'merge_ids'  => array( '2', '3', '2', '1', '3' ),
		),
		array( 'wp_free_library_authors', 1, 2, 3 ),
	),
	array(
		'100-distinct-sources',
		array(
			'primary_id' => 1,
			'merge_ids'  => range( 2, 101 ),
		),
		array_merge( array( 'wp_free_library_authors', 1 ), range( 2, 101 ) ),
	),
	array(
		'101-duplicate-sources',
		array(
			'primary_id' => 1,
			'merge_ids'  => array_fill( 0, 101, 2 ),
		),
		array( 'wp_free_library_authors', 1, 2 ),
	),
	array(
		'PHP_INT_MAX-canonical-primary',
		array(
			'primary_id' => (string) PHP_INT_MAX,
			'merge_ids'  => array( '2' ),
		),
		array( 'wp_free_library_authors', PHP_INT_MAX, 2 ),
	),
	array(
		'PHP_INT_MAX-canonical-source',
		array(
			'primary_id' => 1,
			'merge_ids'  => array( (string) PHP_INT_MAX ),
		),
		array( 'wp_free_library_authors', 1, PHP_INT_MAX ),
	),
);
$admitted_lock_cases[] = array(
	'missing-pseudonym-flag',
	array(
		'primary_id' => 1,
		'merge_ids'  => array( 2 ),
	),
	array( 'wp_free_library_authors', 1, 2 ),
);
foreach (
	array(
		array( 'null', null ),
		array( 'false-boolean', false ),
		array( 'true-boolean', true ),
		array( 'true-string', 'true' ),
		array( 'false-string', 'false' ),
		array( 'zero-string', '0' ),
		array( 'one-string', '1' ),
		array( 'zero-integer', 0 ),
		array( 'one-integer', 1 ),
	) as [ $flag_label, $flag_value ]
) {
	$admitted_lock_cases[] = array(
		'pseudonym-flag/' . $flag_label,
		array(
			'primary_id'      => 1,
			'merge_ids'       => array( 2 ),
			'make_pseudonyms' => $flag_value,
		),
		array( 'wp_free_library_authors', 1, 2 ),
	);
}
foreach ( $admitted_lock_cases as [ $label, $params, $expected_lock_args ] ) {
	[ $db, $request ]                 = author_merge_context( $params );
	$db->sync_faults['locks_rows'][1] = 'false';
	$result                           = $controller->merge_authors( $request );
	$lock_prepares                    = array_values( array_filter( $db->prepared, static fn( array $prepared ): bool => str_starts_with( $prepared['query'], 'SELECT * FROM %i WHERE id IN (' ) ) );
	author_assert(
		author_error_is( $result, 'author_merge_failed', 500 )
			&& 1 === count( $lock_prepares )
			&& $expected_lock_args === $lock_prepares[0]['args']
			&& 1 === ( $db->sync_calls['locks_prepare'] ?? 0 )
			&& 1 === ( $db->sync_calls['locks_rows'] ?? 0 ),
		'Admitted merge IDs reach the exact normalized integer lock bindings before the selected read fault: ' . $label
	);
	author_assert(
		1 === count( array_keys( $db->queries, 'ROLLBACK AND NO CHAIN NO RELEASE', true ) )
			&& array() === $GLOBALS['author_merge_filter_calls']
			&& array() === $GLOBALS['author_merge_events']
			&& 0 === $GLOBALS['author_cache_bumps']
			&& 0 === Free_Library_Public_Cache_Completion::$calls,
		'The admitted lock-boundary fault rolls back before callbacks or completion: ' . $label
	);
}

[ $db, $request ] = author_merge_context();
$result           = $controller->merge_authors( $request );
author_assert(
	$result instanceof WP_REST_Response && 200 === $result->status && array(
		array( 'free_library_author_merge_preview', array( 1, array( 2, 3 ) ) ),
		array( 'free_library_author_merge_references', array( 1, array( 2, 3 ), true ) ),
		array( 'free_library_authors_merged', array( 1, array( 2, 3 ) ) ),
	) === $GLOBALS['author_merge_events'],
	'Two distinct normalized sources reach preview, reference mutation and one post-commit action in their original order.'
);
author_assert( 1 === $GLOBALS['author_cache_bumps'] && ! $db->transaction_active && ! $db->suppressed && 2 === ( $db->sync_calls['pseudonym_rows'] ?? 0 ) && 2 === ( $db->sync_calls['alias_insert'] ?? 0 ) && 2 === ( $db->sync_calls['source_delete'] ?? 0 ) && 1 === ( $db->sync_calls['commit'] ?? 0 ), 'Clean empty pseudonym reads alone admit insertion and one confirmed commit after both source deletions.' );
author_assert( count( $db->queries ) < 60 && count( $db->prepared ) < 35 && 1 === count( array_filter( $db->queries, static fn( string $sql ): bool => str_contains( $sql, 'WHERE id IN (1,2,3) ORDER BY id ASC FOR UPDATE' ) ) ), 'Healthy merge retains its complete ordered lock set and bounded query cost.' );
$merge_relationship_prepares = array_values(
	array_filter(
		$db->prepared,
		static fn( array $prepared ): bool => str_starts_with( $prepared['query'], 'UPDATE IGNORE %i SET author_id' )
	)
);
author_assert(
	2 === count( $merge_relationship_prepares )
		&& array_reduce( $merge_relationship_prepares, static fn( bool $carry, array $prepared ): bool => $carry && str_contains( $prepared['query'], "COALESCE(NULLIF(display_name, ''), %s)" ), true ),
	'Pseudonym merges keep an existing printed credit and only fill an empty display name.'
);
$keep_credit_merge = author_merge_context(
	array(
		'primary_id'      => 1,
		'merge_ids'       => array( 2 ),
		'make_pseudonyms' => false,
	)
);
$keep_credit_merge[0]->locked_authors = array_slice( $keep_credit_merge[0]->locked_authors, 0, 2 );
$keep_credit_result = $controller->merge_authors( $keep_credit_merge[1] );
$keep_credit_prepares = array_values(
	array_filter(
		$keep_credit_merge[0]->prepared,
		static fn( array $prepared ): bool => str_starts_with( $prepared['query'], 'UPDATE IGNORE %i SET author_id' )
	)
);
author_assert(
	$keep_credit_result instanceof WP_REST_Response
		&& 1 === count( $keep_credit_prepares )
		&& str_contains( $keep_credit_prepares[0]['query'], "NULLIF(NULLIF(display_name, ''), %s)" )
		&& 'Source' === ( $keep_credit_prepares[0]['args'][2] ?? null ),
	'A non-pseudonym merge keeps only a deliberate printed credit that differs from the source name.'
);
$adopt_merge = author_merge_context();
$adopt_merge[0]->locked_authors[1]->network_user_id = 42;
$adopt_merge_result = $controller->merge_authors( $adopt_merge[1] );
author_assert(
	$adopt_merge_result instanceof WP_REST_Response
		&& in_array( 'UPDATE wp_free_library_authors', $adopt_merge[0]->queries, true ),
	'A Network-linked source author hands its user mapping to an unlinked primary.'
);
$conflict_merge = author_merge_context();
$conflict_merge[0]->locked_authors[0]->network_user_id = 7;
$conflict_merge[0]->locked_authors[1]->network_user_id = 42;
$conflict_merge_result = $controller->merge_authors( $conflict_merge[1] );
author_assert(
	author_error_is( $conflict_merge_result, 'author_merge_network_identity_conflict', 409 )
		&& in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $conflict_merge[0]->queries, true )
		&& ! in_array( 'DELETE wp_free_library_authors', $conflict_merge[0]->queries, true ),
	'Conflicting Network mappings refuse the merge before deleting the source author.'
);
$merge_lock_prepare = array_values( array_filter( $db->prepared, static fn( array $prepared ): bool => str_starts_with( $prepared['query'], 'SELECT * FROM %i WHERE id IN (' ) ) );
author_assert( 1 === count( $merge_lock_prepare ) && array( 'wp_free_library_authors', 1, 2, 3 ) === $merge_lock_prepare[0]['args'], 'Native merge lock preparation binds exact normalized integer IDs once.' );
foreach ( $db->sync_observations as $observation ) {
	if ( ! str_ends_with( $observation['point'], '_restore' ) ) {
		author_assert( '' === $observation['diagnostic'], 'Every healthy merge native operation starts with clean original diagnostics.' );
	}
}
$merge_completion_queries    = $db->queries;
$merge_completion_prepared   = $db->prepared;
$merge_completion_sync_calls = $db->sync_calls;
$completion_query_projection = static function ( array $queries ): array {
	return array_map(
		static function ( string $query ): string {
			$projected = preg_replace( '/\A(SAVEPOINT|RELEASE SAVEPOINT) free_library_command_guard_[a-f0-9]{32}\z/', '$1 free_library_command_guard_<token>', $query );
			return is_string( $projected ) ? $projected : $query;
		},
		$queries
	);
};

[ $db, $request ] = author_merge_context();

$db->author_row                 = author_fixture( 1, 'primary', 'Primary' );
$db->item_count                 = 0;
$GLOBALS['author_delete_guard'] = true;
$delete_completion              = $controller->delete_author( author_route_request( 'DELETE', 'primary', array( 'slug' => 'primary' ) ) );
$delete_completion_data         = $delete_completion instanceof WP_REST_Response ? $delete_completion->get_data() : null;
author_assert(
	$delete_completion instanceof WP_REST_Response
		&& 200 === $delete_completion->status
		&& is_array( $delete_completion_data )
		&& 1 === ( $delete_completion_data['id'] ?? null )
		&& 'primary' === ( $delete_completion_data['slug'] ?? null )
		&& 1 === Free_Library_Public_Cache_Completion::$calls
		&& 1 === $GLOBALS['author_cache_bumps']
		&& 1 === count( array_keys( $db->queries, 'COMMIT AND NO CHAIN NO RELEASE', true ) )
		&& ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $db->queries, true )
		&& ! $db->transaction_active,
	'A successful delete retains its response identity and invokes cache completion once after one confirmed commit.'
);
$delete_completion_queries  = $db->queries;
$delete_completion_prepared = $db->prepared;
$delete_completion_sync     = $db->sync_calls;

$cache_completion_faults   = array(
	array( 'false', '', false ),
	array( 'integer', '', 1 ),
	array( 'null', '', null ),
	array( 'throw', 'throw', true ),
	array( 'error', 'error', true ),
	array( 'malformed_error', 'malformed_error', true ),
	array( 'global', 'global', true ),
);
$mutation_completion_cases = array();
foreach ( array( 'merge', 'delete' ) as $operation ) {
	foreach ( $cache_completion_faults as [ $fault_name, $fault_mode, $cache_result ] ) {
		$mutation_completion_cases[] = array( $operation, 'cache', $fault_name, $fault_mode, $cache_result, '' );
	}
}
$mutation_completion_cases[] = array( 'merge', 'action', 'throw', '', true, 'throw' );
$mutation_completion_cases[] = array( 'merge', 'action', 'global', '', true, '' );

foreach ( $mutation_completion_cases as [ $operation, $stage, $fault_name, $fault_mode, $cache_result, $action_fault ] ) {
	[ $db, $request ] = author_merge_context();

	Free_Library_Public_Cache_Completion::$fault_mode = $fault_mode;
	Free_Library_Public_Cache_Completion::$result     = $cache_result;

	$GLOBALS['author_merge_action_fault'] = $action_fault;
	$GLOBALS['author_merge_replace_at']   = 'action' === $stage && 'global' === $fault_name ? 'action' : '';
	if ( 'delete' === $operation ) {
		$db->author_row                 = author_fixture( 1, 'primary', 'Primary' );
		$db->item_count                 = 0;
		$GLOBALS['author_delete_guard'] = true;
		$result                         = $controller->delete_author( author_route_request( 'DELETE', 'primary', array( 'slug' => 'primary' ) ) );
		$expected_code                  = 'rest_author_delete_completion_incomplete';
		$expected_data                  = array(
			'status'         => 500,
			'author_deleted' => true,
			'author_id'      => 1,
			'author_slug'    => 'primary',
		);
		$expected_queries               = $delete_completion_queries;
		$expected_prepared              = $delete_completion_prepared;
		$expected_sync                  = $delete_completion_sync;
		$expected_events                = array();
	} else {
		$result            = $controller->merge_authors( $request );
		$expected_code     = 'author_merge_completion_incomplete';
		$expected_data     = array(
			'status'            => 500,
			'authors_merged'    => true,
			'primary_author_id' => 1,
			'merged_author_ids' => array( 2, 3 ),
		);
		$expected_queries  = $merge_completion_queries;
		$expected_prepared = $merge_completion_prepared;
		$expected_sync     = $merge_completion_sync_calls;
		$expected_events   = 'cache' === $stage
			? array( 'free_library_author_merge_preview', 'free_library_author_merge_references' )
			: array( 'free_library_author_merge_preview', 'free_library_author_merge_references', 'free_library_authors_merged' );
	}
	$expected_bumps = 'throw' !== $fault_mode && true === $cache_result ? 1 : 0;
	$case_label     = $operation . '/' . $stage . '/' . $fault_name;
	$actual_events  = array_column( $GLOBALS['author_merge_events'], 0 );
	author_assert(
		author_error_is( $result, $expected_code, 500 ) && $expected_data === $result->get_error_data(),
		'Post-commit ' . $case_label . ' returns only the exact finite completion marker.'
	);
	author_assert(
		1 === Free_Library_Public_Cache_Completion::$calls
			&& $expected_bumps === $GLOBALS['author_cache_bumps']
			&& 1 === count( array_keys( $db->queries, 'COMMIT AND NO CHAIN NO RELEASE', true ) )
			&& 0 === count( array_keys( $db->queries, 'ROLLBACK AND NO CHAIN NO RELEASE', true ) )
			&& ! $db->transaction_active,
		'Post-commit ' . $case_label . ' records one completion attempt and never retries or rolls back committed data.'
	);
	author_assert(
		$completion_query_projection( $expected_queries ) === $completion_query_projection( $db->queries )
			&& $expected_prepared === $db->prepared
			&& $expected_sync === $db->sync_calls
			&& $expected_events === $actual_events
			&& ( 'merge' !== $operation || 1 === count( $GLOBALS['author_merge_filter_calls'] ) ),
		'Post-commit ' . $case_label . ' performs no repeated reads, writes, callbacks or transaction controls.'
	);
	if ( $GLOBALS['wpdb'] !== $db ) {
		$replacement = $GLOBALS['wpdb'];
		author_assert( array() === $replacement->queries && array() === $replacement->prepared && 0 === $replacement->sync_suppression_calls, 'Post-commit ' . $case_label . ' leaves a replacement driver untouched.' );
		Author_Boundary_WPDB::bind_global_database( $db );
	}
}
Free_Library_Public_Cache_Completion::$calls      = 0;
Free_Library_Public_Cache_Completion::$result     = true;
Free_Library_Public_Cache_Completion::$fault_mode = '';

$GLOBALS['author_merge_action_fault'] = '';
$GLOBALS['author_merge_replace_at']   = '';

foreach ( array( 'preview', 'references' ) as $point ) {
	[ $db, $request ]                   = author_merge_context();
	$GLOBALS['author_merge_replace_at'] = $point;
	$result                             = $controller->merge_authors( $request );
	author_merge_refusal( $result, $db, $point );
	author_assert( array() === array_filter( $db->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:UPDATE|DELETE|INSERT|COMMIT)/', $sql ) ) && ( 'preview' === $point ? 0 : 1 ) === count( $GLOBALS['author_merge_filter_calls'] ), 'Callback ownership loss prevents every later reference callback or merge write: ' . $point );
}

foreach ( array( 'toc', 'preview', 'references' ) as $point ) {
	foreach ( array( 'idle', 'unknown' ) as $state ) {
		[ $db, $request ]                 = author_merge_context();
		$db->merge_scope_faults[ $point ] = $state;
		$result                           = $controller->merge_authors( $request );
		$label                            = $point . '/same-driver-' . $state;
		author_merge_refusal( $result, $db, $label );
		author_assert( $GLOBALS['wpdb'] === $db && ! $db->suppressed && ! isset( $db->sync_calls['relationships_prepare'] ) && array() === array_filter( $db->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:UPDATE|DELETE|INSERT|COMMIT)/', $sql ) ), 'Same-driver lost transaction scope prevents all later merge DML/completion and cleans only its original: ' . $label );
		author_assert( ( 'toc' === $point ? 0 : ( 'preview' === $point ? 1 : 2 ) ) === count( $GLOBALS['author_merge_events'] ) && ( 'references' === $point ? 1 : 0 ) === count( $GLOBALS['author_merge_filter_calls'] ), 'TOC and callback scope loss never invokes a later callback or retries a completed one: ' . $label );
	}
}

foreach ( array( false, new WP_Error( 'integration_failed', 'Integration failure.', array( 'status' => 409 ) ) ) as $external_result ) {
	[ $db, $request ]                      = author_merge_context();
	$GLOBALS['author_merge_filter_result'] = $external_result;
	author_merge_refusal( $controller->merge_authors( $request ), $db, 'existing-reference-failure' );
	author_assert( 1 === count( $GLOBALS['author_merge_filter_calls'] ) && ! isset( $db->sync_calls['relationships_prepare'] ), 'Existing false/WP_Error integration outcomes retain their single complete-set call before local mutation.' );
}

$merge_cases = array();
foreach ( array( 'locks_prepare', 'locks_rows', 'relationships_prepare', 'relationships_rows', 'relationship_delete', 'alias_update', 'pseudonym_prepare', 'pseudonym_rows', 'alias_insert', 'source_delete', 'items_prepare', 'items_rows', 'credits_prepare', 'credits_rows', 'update', 'postimage_prepare', 'postimage_rows', 'commit', 'commit_restore' ) as $point ) {
	$merge_cases[] = array( $point, 'global' );
}
foreach ( array( 'locks_prepare', 'relationships_prepare', 'pseudonym_prepare' ) as $point ) {
	foreach ( array( 'false', 'throw', 'error', 'malformed_error', 'ack_null', 'ack_true', 'empty', 'whitespace' ) as $fault ) {
		$merge_cases[] = array( $point, $fault );
	}
}
foreach ( array( 'locks_rows', 'pseudonym_rows' ) as $point ) {
	foreach ( array( 'false', 'stale', 'throw', 'error', 'malformed_error', 'ack_true', 'ack_string', 'ack_float', 'ack_negative', 'count_string', 'count_mismatch' ) as $fault ) {
		$merge_cases[] = array( $point, $fault );
	}
}
foreach ( array( 'relationships_rows', 'relationship_delete', 'alias_update', 'alias_insert', 'source_delete', 'commit' ) as $point ) {
	foreach ( array( 'false', 'throw', 'error', 'malformed_error', 'ack_true', 'ack_null', 'ack_string', 'ack_float', 'ack_array', 'ack_negative' ) as $fault ) {
		$merge_cases[] = array( $point, $fault );
	}
}
$merge_cases[] = array( 'source_delete', 'ack_multiple' );
$merge_cases[] = array( 'alias_insert', 'ack_zero' );
$merge_cases[] = array( 'alias_insert', 'ack_multiple' );
$merge_cases[] = array( 'commit', 'ack_multiple' );
$merge_cases[] = array( 'commit', 'active' );
$merge_cases[] = array( 'commit', 'unknown' );
$merge_cases[] = array( 'postimage_rows_restore', 'idle' );
$merge_cases[] = array( 'postimage_rows_restore', 'unknown' );
foreach ( $merge_cases as [ $point, $fault ] ) {
	[ $db, $request ]             = author_merge_context();
	$db->sync_faults[ $point ][1] = $fault;
	$db->last_result              = array( (object) array( 'id' => 77 ) );
	$db->num_rows                 = 1;
	$result                       = $controller->merge_authors( $request );
	$label                        = $point . '/' . $fault;
	author_merge_refusal( $result, $db, $label );
	if ( 'alias_insert' === $point && in_array( $fault, array( 'ack_zero', 'ack_multiple' ), true ) ) {
		author_assert( 1 === ( $db->sync_calls['alias_insert'] ?? 0 ) && ! isset( $db->sync_calls['source_delete'] ) && ! isset( $db->sync_calls['items_prepare'] ) && array() === $db->alias_rows, 'Unaccepted pseudonym insertion stops before source deletion, synchronization and completion and retains the modeled alias preimage: ' . $label );
	}
	if ( ! str_starts_with( $point, 'commit' ) ) {
		author_assert( ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->queries, true ), 'Uncertain merge work never attempts commit: ' . $label );
	}
	if ( str_starts_with( $point, 'pseudonym' ) ) {
		author_assert( ! in_array( 'INSERT wp_free_library_author_aliases', $db->queries, true ), 'Failed pseudonym proof never turns into a phantom alias insertion: ' . $label );
	}
}

foreach ( array( 'relationships_rows', 'relationship_delete', 'alias_update' ) as $point ) {
	foreach ( array( 'ack_zero', 'ack_multiple' ) as $fault ) {
		[ $db, $request ]             = author_merge_context();
		$db->sync_faults[ $point ][1] = $fault;
		$result                       = $controller->merge_authors( $request );
		author_assert( $result instanceof WP_REST_Response && 200 === $result->status && 2 === ( $db->sync_calls['source_delete'] ?? 0 ) && 2 === ( $db->sync_calls['alias_insert'] ?? 0 ) && 1 === ( $db->sync_calls['commit'] ?? 0 ) && 1 === $GLOBALS['author_cache_bumps'] && 1 === Free_Library_Public_Cache_Completion::$calls, 'Zero/multiple relationship reassignment, cleanup and alias reassignment remain valid controls: ' . $point . '/' . $fault );
	}
}

foreach ( array( 'global-replace', 'malformed-diagnostic', 'ack-string', 'throw' ) as $fault ) {
	[ $db, $request ]                   = author_merge_context();
	$db->author_transaction_start_fault = $fault;
	$result                             = $controller->merge_authors( $request );
	author_assert( author_error_is( $result, 'author_merge_failed', 500 ) && 'The author merge transaction could not be started.' === $result->get_error_message() && array( 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === array_values( array_filter( $db->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:START|ROLLBACK|COMMIT)/', $sql ) ) ) && array() === $db->prepared && array() === $GLOBALS['author_merge_events'] && 0 === $GLOBALS['author_cache_bumps'], 'Unaccepted merge START cleans only the original once before any read or callback: ' . $fault );
	if ( $GLOBALS['wpdb'] !== $db ) {
		author_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->prepared && 0 === $GLOBALS['wpdb']->sync_suppression_calls, 'START replacement remains untouched.' );
	}
}

foreach ( array_merge(
	$sync_bad_rows,
	array(
		array( (object) array() ),
		array( (object) array( 'id' => 0 ) ),
		array( (object) array( 'id' => '01' ) ),
		array( (object) array( 'id' => true ) ),
		array( (object) array( 'id' => 1.0 ) ),
		array( (object) array( 'id' => '7' ), (object) array( 'id' => 8 ) ),
	)
) as $index => $rows ) {
	[ $db, $request ]     = author_merge_context();
	$db->merge_pseudonyms = $rows;
	$result               = $controller->merge_authors( $request );
	author_merge_refusal( $result, $db, 'pseudonym-shape/' . $index );
	author_assert( ! in_array( 'INSERT wp_free_library_author_aliases', $db->queries, true ) && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', $db->queries, true ), 'Malformed pseudonym rows cannot insert aliases or commit.' );
}
foreach ( array( 7, '7' ) as $alias_id ) {
	[ $db, $request ]     = author_merge_context();
	$db->merge_pseudonyms = array(
		(object) array(
			'id'         => $alias_id,
			'alias_name' => 'source',
		),
	);
	$result               = $controller->merge_authors( $request );
	author_assert( $result instanceof WP_REST_Response && 200 === $result->status && ! in_array( 'INSERT wp_free_library_author_aliases', $db->queries, true ), 'Canonical positive alias identity preserves SQL collation existence without byte equality on the alias name.' );
}


foreach ( array(
	null,
	array( 1 => author_fixture( 1, 'primary', 'Primary' ) ),
	array( array( 'id' => 1 ) ),
	array( (object) array( 'id' => '01' ) ),
	array( (object) array( 'id' => true ) ),
	array( (object) array( 'id' => 0 ) ),
	array( (object) array( 'id' => 1 ), (object) array( 'id' => 1 ), (object) array( 'id' => 3 ) ),
	array( (object) array( 'id' => 1 ), (object) array( 'id' => 2 ), (object) array( 'id' => 4 ) ),
) as $index => $rows ) {
	[ $db, $request ]   = author_merge_context();
	$db->locked_authors = $rows;
	$result             = $controller->merge_authors( $request );
	author_merge_refusal( $result, $db, 'locked-set/' . $index );
	author_assert( array() === $GLOBALS['author_merge_events'] && ! isset( $db->sync_calls['relationships_prepare'] ), 'Malformed locked rows fail before callbacks or local mutation.' );
}
foreach ( array( 'locks_prepare_restore', 'locks_rows_restore', 'pseudonym_prepare_restore', 'pseudonym_rows_restore' ) as $point ) {
	[ $db, $request ]             = author_merge_context();
	$db->sync_faults[ $point ][1] = 'global';
	author_merge_refusal( $controller->merge_authors( $request ), $db, $point );
}

foreach ( array( 'ack_string', 'ack_true', 'global' ) as $fault ) {
	[ $db, $request ]               = author_merge_context();
	$db->author_row                 = author_fixture( 1, 'primary', 'Primary' );
	$db->sync_faults['commit'][1]   = $fault;
	$GLOBALS['author_delete_guard'] = true;
	$result                         = $controller->delete_author( author_route_request( 'DELETE', 'primary', array( 'slug' => 'primary' ) ) );
	author_assert( author_error_is( $result, 'rest_author_delete_failed', 500 ) && array( 'status' => 500 ) === $result->get_error_data() && 0 === Free_Library_Public_Cache_Completion::$calls && 1 === count( array_keys( $db->queries, 'COMMIT AND NO CHAIN NO RELEASE', true ) ) && 1 === count( array_keys( $db->queries, 'ROLLBACK AND NO CHAIN NO RELEASE', true ) ) && 0 === $GLOBALS['author_cache_bumps'], 'Deletion shares checked native commit admission and one original abort on uncertain acknowledgment without a completion marker: ' . $fault );
	if ( $GLOBALS['wpdb'] !== $db ) {
		author_assert( array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['wpdb']->prepared && 0 === $GLOBALS['wpdb']->sync_suppression_calls, 'Delete commit replacement receives no SQL or cleanup.' );
	}
}

$author_projection_canary_payloads = array(
	'default editor collection author'   => $default_collection_data,
	'editor directory collection author' => $directory_collection_data,
	'ensured author response'            => $ensure_author_projection_for_canaries,
	'merged primary author response'     => $merge_primary_author_for_canaries,
);
$author_projection_canaries        = array_merge( $author_response_canaries, array( 'internal_media_locator' => $directory_author->internal_media_locator ) );
foreach ( $author_projection_canary_payloads as $context => $projection ) {
	$encoded_author_projection = json_encode( $projection, JSON_UNESCAPED_SLASHES ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The fixture must observe native encoding failure before checking field and marker absence.
	author_assert( is_string( $encoded_author_projection ) && '' !== $encoded_author_projection, $context . ' JSON encoding succeeds for marker checks.' );
	if ( ! is_string( $encoded_author_projection ) || '' === $encoded_author_projection ) {
		continue;
	}
	foreach ( $author_projection_canaries as $field => $value ) {
		author_assert( false === strpos( $encoded_author_projection, '"' . $field . '"' ), $context . ' omits unknown field ' . $field . '.' );
		if ( is_array( $value ) ) {
			foreach ( $value as $nested_field => $nested_value ) {
				author_assert( false === strpos( $encoded_author_projection, '"' . $nested_field . '"' ), $context . ' omits nested unknown field ' . $nested_field . '.' );
				if ( is_string( $nested_value ) ) {
					author_assert( false === strpos( $encoded_author_projection, $nested_value ), $context . ' omits nested marker value ' . $nested_field . '.' );
				}
			}
		} elseif ( is_string( $value ) ) {
			author_assert( false === strpos( $encoded_author_projection, $value ), $context . ' omits marker value for ' . $field . '.' );
		}
	}
}
$merge_primary_author_fields = is_object( $merge_primary_author_for_canaries ) ? array_keys( get_object_vars( $merge_primary_author_for_canaries ) ) : array();
author_assert(
	is_object( $merge_primary_author_for_canaries )
		&& array() === array_intersect( array( 'photo_id', 'photo_gdrive_id', 'og_photo_id' ), $merge_primary_author_fields ),
	'The serialized merged primary author omits retired photo marker fields.'
);

/**
 * Seed the finite alias callback while retaining real identity/cache completion.
 *
 * @return array Controller, captured driver, request and confirmed profile.
 */
function author_alias_completion_context(): array {
	list( $controller, $db, $request, $response ) = author_completion_context();
	$profile                                      = $response->get_data();
	$profile['aliases']                           = array(
		(object) array(
			'name' => 'Retained alias',
			'type' => '',
		),
		(object) array(
			'name' => 'Added alias',
			'type' => 'pseudonym',
		),
	);
	$controller->response                         = new WP_REST_Response( $profile );
	$GLOBALS['author_append_calls']               = array();
	$GLOBALS['author_append_replace_driver']      = false;
	$GLOBALS['author_current_user_id']            = 17;
	unset( $GLOBALS['author_append_result'] );
	$request['author_id']        = '10';
	$request['alias']            = array( 'name' => 'Added alias' );
	$request['expected_user_id'] = get_current_user_id();
	$request->set_url_params( array( 'slug' => 'encoded%2Fauthor' ) );
	return array( $controller, $db, $request, $profile );
}

list( $alias_controller, $db, $request ) = author_alias_completion_context();
unset( $request['expected_user_id'] );
$result = $alias_controller->add_author_alias( $request );
author_assert( author_error_is( $result, 'rest_author_alias_principal_changed', 403 ) && 'The session changed. Reload before saving this name.' === $result->get_error_message() && array() === $db->prepared && array() === $db->queries && array() === $GLOBALS['author_append_calls'] && array() === $GLOBALS['author_save_calls'] && 0 === Free_Library_Public_Cache_Completion::$calls && 0 === $alias_controller->refetches, 'Missing actor binding fails closed before target admission, queries, service or cache work.' );
foreach ( array( null, false, 0, -1, 17.0, '17', 18, array() ) as $invalid_actor ) {
	list( $alias_controller, $db, $request ) = author_alias_completion_context();
	$request['expected_user_id']             = $invalid_actor;
	$result                                  = $alias_controller->add_author_alias( $request );
	author_assert( author_error_is( $result, 'rest_author_alias_principal_changed', 403 ) && array() === $db->prepared && array() === $db->queries && array() === $GLOBALS['author_append_calls'] && array() === $GLOBALS['author_save_calls'] && 0 === Free_Library_Public_Cache_Completion::$calls && 0 === $alias_controller->refetches, 'Coercive, nonpositive or mismatched actor binding refuses all target, service and cache effects.' );
}
list( $alias_controller, $db, $request ) = author_alias_completion_context();
$GLOBALS['author_current_user_id']       = 18;
$result                                  = $alias_controller->add_author_alias( $request );
author_assert( author_error_is( $result, 'rest_author_alias_principal_changed', 403 ) && array() === $db->prepared && array() === $db->queries && array() === $GLOBALS['author_append_calls'] && 0 === Free_Library_Public_Cache_Completion::$calls, 'An authorized actual actor change does not inherit the earlier actor binding.' );

foreach ( array( array( array( 10 ), 'rest_author_not_found', 404 ), array( null, 'db_error', 500 ) ) as list( $untold, $code, $status ) ) {
	list( $alias_controller, $db, $request ) = author_alias_completion_context();
	Free_Library_Policy_Service::$untold     = $untold;
	$result                                  = $alias_controller->add_author_alias( $request );
	author_assert( author_error_is( $result, $code, $status ) && array() === $GLOBALS['author_append_calls'], 'Somebody the account is not told of must not be given another name.' );
}
Free_Library_Policy_Service::$untold = array();

// The merged accessor deliberately exposes the body shadow, like WordPress.
list( $alias_controller, $db, $request ) = author_alias_completion_context();
$request['slug']                         = 'body-author-b';
author_assert( 'body-author-b' === $request['slug'] && 'body-author-b' === $request->get_params()['slug'] && array( 'slug' => 'encoded%2Fauthor' ) === $request->get_url_params(), 'The finite request fake retains distinct URL parameters and body-over-URL merged precedence.' );
$result             = $alias_controller->add_author_alias( $request );
$alias_target_reads = array_values( array_filter( $db->prepared, static fn( array $prepared ): bool => 'SELECT * FROM %i WHERE slug = %s' === $prepared['query'] ) );
author_assert( $result instanceof WP_REST_Response && 200 === $result->get_status() && array( array( 10, 'encoded%2Fauthor', array( 'name' => 'Added alias' ) ) ) === $GLOBALS['author_append_calls'] && array( 'wp_free_library_authors', 'encoded%2Fauthor' ) === $alias_target_reads[0]['args'], 'URL author A plus body slug B and expected ID A reads and appends only A.' );

list( $alias_controller, $db, $request ) = author_alias_completion_context();
$request['slug']                         = 'body-author-b';
$request['author_id']                    = 11;
$result                                  = $alias_controller->add_author_alias( $request );
$alias_target_reads                      = array_values( array_filter( $db->prepared, static fn( array $prepared ): bool => 'SELECT * FROM %i WHERE slug = %s' === $prepared['query'] ) );
author_assert( author_error_is( $result, 'rest_author_alias_target_changed', 409 ) && array( 'wp_free_library_authors', 'encoded%2Fauthor' ) === $alias_target_reads[0]['args'] && array() === $GLOBALS['author_append_calls'] && array() === $GLOBALS['author_save_calls'] && 0 === Free_Library_Public_Cache_Completion::$calls && 0 === $alias_controller->refetches, 'URL author A plus body slug B and expected ID B fails409 without service or cache completion.' );
author_assert( array() === array_filter( $db->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:INSERT|UPDATE|DELETE|START|COMMIT|ROLLBACK|SAVEPOINT|RELEASE)/', $sql ) ), 'A shadowed URL identity mismatch performs no writes or transaction controls.' );

list( $alias_controller, $db, $request ) = author_alias_completion_context();
$request->set_url_params( array() );
$result = $alias_controller->add_author_alias( $request );
author_assert( author_error_is( $result, 'rest_author_alias_identity_required', 400 ) && 'encoded%2Fauthor' === $request['slug'] && array() === $db->queries && array() === $GLOBALS['author_append_calls'] && 0 === Free_Library_Public_Cache_Completion::$calls, 'A missing URL slug fails400 even when the merged body contains a valid slug.' );
foreach ( array( null, array(), '   ' ) as $invalid_url_slug ) {
	list( $alias_controller, $db, $request ) = author_alias_completion_context();
	$request->set_url_params( array( 'slug' => $invalid_url_slug ) );
	$result = $alias_controller->add_author_alias( $request );
	author_assert( author_error_is( $result, 'rest_author_alias_identity_required', 400 ) && array() === $db->queries && array() === $GLOBALS['author_append_calls'], 'Missing, nonstring or blank URL identity is refused before route reads or append.' );
}

list( $alias_controller, $db, $request, $profile ) = author_alias_completion_context();
$result = $alias_controller->add_author_alias( $request );
author_assert(
	$result instanceof WP_REST_Response && 200 === $result->get_status() && array(
		'author'  => $profile,
		'alias'   => array(
			'name' => 'Added alias',
			'type' => 'pseudonym',
		),
		'created' => true,
	) === $result->get_data(),
	'Alias REST returns the exact confirmed-profile/resolved-alias/created envelope.'
);
author_assert( array( array( 10, 'encoded%2Fauthor', array( 'name' => 'Added alias' ) ) ) === $GLOBALS['author_append_calls'] && array() === $GLOBALS['author_save_calls'] && 1 === Free_Library_Public_Cache_Completion::$calls && 1 === $alias_controller->refetches, 'Alias REST forwards one raw alias with canonical expected identity and reuses existing cache/readback completion once.' );

list( $alias_controller, $db, $request, $profile ) = author_alias_completion_context();
$GLOBALS['author_append_result']                   = array(
	'id'      => 10,
	'slug'    => 'encoded%2Fauthor',
	'alias'   => array(
		'name' => 'Retained alias',
		'type' => '',
	),
	'created' => false,
);
$result = $alias_controller->add_author_alias( $request );
author_assert(
	$result instanceof WP_REST_Response && false === $result->get_data()['created'] && array(
		'name' => 'Retained alias',
		'type' => '',
	) === $result->get_data()['alias'],
	'Idempotent alias response preserves actual empty stored type and false creation flag.'
);

list( $alias_controller, $db, $request, $profile ) = author_alias_completion_context();
$GLOBALS['author_append_result']                   = array(
	'id'      => 10,
	'slug'    => 'encoded%2Fauthor',
	'alias'   => array(
		'name'            => 'Added alias',
		'type'            => 'pseudonym',
		'private_context' => 'must not escape',
	),
	'created' => true,
);
$result = $alias_controller->add_author_alias( $request );
author_assert(
	$result instanceof WP_REST_Response && array(
		'name' => 'Added alias',
		'type' => 'pseudonym',
	) === $result->get_data()['alias'],
	'Alias completion projects only the resolved name/type and exposes no extra service context.'
);
list( $alias_controller, $db, $request ) = author_alias_completion_context();
$db->author_profile_initial_fault        = 'read-error';
$result                                  = $alias_controller->add_author_alias( $request );
author_assert( author_error_is( $result, 'db_error', 500 ) && array() === $GLOBALS['author_append_calls'] && 0 === Free_Library_Public_Cache_Completion::$calls, 'A failed checked route read cannot become absence, an append or cache completion.' );

list( $alias_controller, $db, $request ) = author_alias_completion_context();
$GLOBALS['author_editor']                = false;
$result                                  = $alias_controller->add_author_alias( $request );
author_assert( $result instanceof WP_Error && 403 === $result->get_error_data()['status'] && array() === $db->queries && array() === $GLOBALS['author_append_calls'], 'Direct alias callback repeats editor admission before reads or append.' );
foreach ( array( null, false, 0, -1, 10.0, '010', '+10', '10.0', ' 10', '9999999999999999999999999999999999' ) as $invalid_id ) {
	list( $alias_controller, $db, $request ) = author_alias_completion_context();
	$request['author_id']                    = $invalid_id;
	$result                                  = $alias_controller->add_author_alias( $request );
	author_assert( author_error_is( $result, 'rest_author_alias_identity_required', 400 ) && array() === $db->queries && array() === $GLOBALS['author_append_calls'] && 0 === Free_Library_Public_Cache_Completion::$calls, 'Alias expected-ID admission rejects coercive or missing forms before all effects.' );
}
list( $alias_controller, $db, $request ) = author_alias_completion_context();
$request['author_id']                    = 11;
$result                                  = $alias_controller->add_author_alias( $request );
author_assert( author_error_is( $result, 'rest_author_alias_target_changed', 409 ) && array() === $GLOBALS['author_append_calls'] && 0 === Free_Library_Public_Cache_Completion::$calls, 'A route reused for another bibliographic ID fails409 before append or cache effects.' );
list( $alias_controller, $db, $request ) = author_alias_completion_context();
$db->author_row                          = null;
$result                                  = $alias_controller->add_author_alias( $request );
author_assert( author_error_is( $result, 'rest_author_not_found', 404 ) && array() === $GLOBALS['author_append_calls'], 'Missing alias route author preserves existing404.' );

foreach ( array(
	new WP_Error( 'rest_author_alias_invalid', 'A valid alias name is required.', array( 'status' => 400 ) ),
	new WP_Error( 'rest_author_aliases_state_unavailable', 'The author alias state could not be checked.', array( 'status' => 503 ) ),
	new WP_Error( 'rest_author_aliases_save_unconfirmed', 'The author alias save could not be confirmed.', array( 'status' => 500 ) ),
) as $service_error ) {
	list( $alias_controller, $db, $request ) = author_alias_completion_context();
	$GLOBALS['author_append_result']         = $service_error;
	$result                                  = $alias_controller->add_author_alias( $request );
	author_assert( $service_error === $result && 0 === Free_Library_Public_Cache_Completion::$calls && 0 === $alias_controller->refetches, 'Finite alias-service failure propagates once without retry or cache/readback.' );
}
foreach ( array(
	null,
	false,
	array(),
	array(
		'id'      => 11,
		'slug'    => 'encoded%2Fauthor',
		'alias'   => array(
			'name' => 'Added alias',
			'type' => 'pseudonym',
		),
		'created' => true,
	),
	array(
		'id'      => 10,
		'slug'    => 'encoded%2Fauthor',
		'alias'   => array(
			'name' => '',
			'type' => 'pseudonym',
		),
		'created' => true,
	),
	array(
		'id'      => 10,
		'slug'    => 'encoded%2Fauthor',
		'alias'   => array(
			'name' => 'Added alias',
			'type' => 'pseudonym',
		),
		'created' => 1,
	),
) as $malformed_result ) {
	list( $alias_controller, $db, $request ) = author_alias_completion_context();
	$GLOBALS['author_append_result']         = $malformed_result;
	$result                                  = $alias_controller->add_author_alias( $request );
	author_assert( author_error_is( $result, 'rest_author_save_unconfirmed', 500 ) && 1 === count( $GLOBALS['author_append_calls'] ) && 0 === Free_Library_Public_Cache_Completion::$calls, 'Malformed alias completion cannot become a successful envelope or cause another append.' );
}
foreach ( array( 'cache', 'readback', 'missing_alias', 'wrong_type', 'malformed_aliases', 'driver' ) as $fault ) {
	list( $alias_controller, $db, $request, $profile ) = author_alias_completion_context();
	if ( 'cache' === $fault ) {
		Free_Library_Public_Cache_Completion::$result = false;
	} elseif ( 'readback' === $fault ) {
		$alias_controller->response = new WP_Error( 'synthetic_read_failure' );
	} elseif ( 'driver' === $fault ) {
		$GLOBALS['author_append_replace_driver'] = true;
	} else {
		$profile['aliases'] = match ( $fault ) {
			'missing_alias' => array(),
			'wrong_type' => array(
				(object) array(
					'name' => 'Added alias',
					'type' => 'other',
				),
			),
			default => array(
				array(
					'name' => 'Added alias',
					'type' => 'pseudonym',
				),
			),
		};
		$alias_controller->response = new WP_REST_Response( $profile );
	}
	$result = $alias_controller->add_author_alias( $request );
	author_assert( author_error_is( $result, 'rest_author_save_unconfirmed', 500 ) && 1 === count( $GLOBALS['author_append_calls'] ) && Free_Library_Public_Cache_Completion::$calls <= 1 && $alias_controller->refetches <= 1, 'Committed alias completion uncertainty retains effects and never retries: ' . $fault );
	author_assert( array() === array_filter( $db->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:START|COMMIT|ROLLBACK|SAVEPOINT|RELEASE)/', $sql ) ), 'REST alias completion issues no transaction controls or compensation: ' . $fault );
}

$invalid_author_route_slugs = array(
	array( 'missing', false, null ),
	array( 'null', true, null ),
	array( 'non-string', true, 17 ),
	array( 'blank', true, " \t" ),
);
foreach ( array( 'update_author', 'delete_author' ) as $operation ) {
	foreach ( $invalid_author_route_slugs as [ $label, $has_route_slug, $route_slug ] ) {
		$db             = new Author_Boundary_WPDB();
		$db->author_row = author_fixture( 10, 'body-author-b', 'Body Author' );
		Author_Boundary_WPDB::bind_global_database( $db );
		Free_Library_Database::$instance_calls            = 0;
		Free_Library_Database::$table_lookups             = array();
		$GLOBALS['author_editor']                         = true;
		$GLOBALS['author_delete_guard']                   = false;
		$GLOBALS['author_delete_guard_calls']             = array();
		$GLOBALS['author_events']                         = array();
		$GLOBALS['author_provider_events']                = array();
		$GLOBALS['author_item_read_calls']                = array();
		$GLOBALS['author_toc_expansions']                 = array();
		$GLOBALS['author_save_calls']                     = array();
		$GLOBALS['author_save_replace_driver']            = false;
		$GLOBALS['author_cache_bumps']                    = 0;
		Free_Library_Public_Cache_Completion::$calls      = 0;
		Free_Library_Public_Cache_Completion::$fault_mode = '';
		Free_Library_Public_Cache_Completion::$result     = true;
		$request = new WP_REST_Request(
			'update_author' === $operation ? 'POST' : 'DELETE',
			'',
			array(
				'slug' => 'body-author-b',
				'name' => 'Body Author',
			)
		);
		if ( $has_route_slug ) {
			$request->set_url_params( array( 'slug' => $route_slug ) );
		}
		$result = $controller->{$operation}( $request );
		author_assert(
			author_error_is( $result, 'rest_author_identity_required', 400 )
				&& 'A valid author identity is required.' === $result->get_error_message()
				&& array( 'status' => 400 ) === $result->get_error_data()
				&& 'body-author-b' === $request->get_params()['slug'],
			'Invalid URL route identity keeps its fixed 400 even with a valid merged body slug: ' . $operation . '/' . $label
		);
		author_assert(
			0 === Free_Library_Database::$instance_calls
				&& array() === Free_Library_Database::$table_lookups
				&& array() === $db->queries
				&& array() === $db->prepared
				&& array() === $db->sync_calls
				&& ! $db->transaction_active
				&& array() === $GLOBALS['author_delete_guard_calls']
				&& array() === $GLOBALS['author_save_calls']
				&& array() === $GLOBALS['author_item_read_calls']
				&& array() === $GLOBALS['author_events']
				&& array() === $GLOBALS['author_provider_events']
				&& array() === $GLOBALS['author_toc_expansions']
				&& 0 === $GLOBALS['author_cache_bumps']
				&& 0 === Free_Library_Public_Cache_Completion::$calls,
			'Invalid URL route identity stops before manager lookup, SQL, transaction, guard, save or cache effects: ' . $operation . '/' . $label
		);
	}
}

list( $update_controller, $db, $request, $response ) = author_completion_context();
$request['slug']                                     = 'body-author-b';
$request['author_id']                                = 99;
$request->set_url_params( array( 'slug' => 'encoded%2Fauthor' ) );
author_assert(
	'body-author-b' === $request['slug']
		&& 'body-author-b' === $request->get_params()['slug']
		&& array( 'slug' => 'encoded%2Fauthor' ) === $request->get_url_params(),
	'The update collision request preserves body-over-URL merged precedence while retaining its explicit opaque route target.'
);
$update_collision = $update_controller->update_author( $request );
$update_reads     = array_values( array_filter( $db->prepared, static fn( array $prepared ): bool => 'SELECT * FROM %i WHERE slug = %s' === $prepared['query'] ) );
$update_call      = $GLOBALS['author_save_calls'][0] ?? array();
author_assert(
	$update_collision instanceof WP_REST_Response
		&& 200 === $update_collision->status
		&& 1 === count( $update_reads )
		&& array( 'wp_free_library_authors', 'encoded%2Fauthor' ) === $update_reads[0]['args']
		&& 1 === count( $GLOBALS['author_save_calls'] )
		&& 10 === ( $update_call['author_id'] ?? null )
		&& 'encoded%2Fauthor' === ( $update_call['slug'] ?? null )
		&& 'body-author-b' !== ( $update_call['slug'] ?? null ),
	'Update reads the URL author and forwards its admitted numeric ID and exact stored slug instead of conflicting body identity fields.'
);

$delete_db             = new Author_Boundary_WPDB();
$delete_db->author_row = author_fixture( 10, 'encoded%2Fauthor', 'Route Author' );
$delete_db->item_count = 0;
Author_Boundary_WPDB::bind_global_database( $delete_db );
$GLOBALS['author_editor']                    = true;
$GLOBALS['author_delete_guard']              = false;
$GLOBALS['author_delete_guard_calls']        = array();
$GLOBALS['author_cache_bumps']               = 0;
Free_Library_Public_Cache_Completion::$calls = 0;
$delete_request                              = author_route_request(
	'DELETE',
	'encoded%2Fauthor',
	array(
		'slug'      => 'body-author-b',
		'author_id' => 99,
	)
);
author_assert(
	'body-author-b' === $delete_request['slug']
		&& array( 'slug' => 'encoded%2Fauthor' ) === $delete_request->get_url_params(),
	'The delete collision request retains body-over-URL merged precedence and its exact route slug.'
);
$delete_collision  = $controller->delete_author( $delete_request );
$delete_lock_reads = array_values(
	array_filter(
		$delete_db->prepared,
		static fn( array $prepared ): bool => 'SELECT * FROM %i WHERE slug = %s FOR UPDATE' === $prepared['query']
	)
);
$delete_writes     = array_values(
	array_filter(
		$delete_db->queries,
		static fn( string $query ): bool => 1 === preg_match( '/^(?:UPDATE|DELETE|INSERT|COMMIT)/', $query )
	)
);
author_assert(
	author_error_is( $delete_collision, 'rest_author_in_use', 409 )
		&& 1 === count( $delete_lock_reads )
		&& array( 'wp_free_library_authors', 'encoded%2Fauthor' ) === $delete_lock_reads[0]['args']
		&& array( array( 10 ) ) === $GLOBALS['author_delete_guard_calls']
		&& array() === $delete_writes
		&& in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $delete_db->queries, true )
		&& 0 === Free_Library_Public_Cache_Completion::$calls
		&& 0 === $GLOBALS['author_cache_bumps'],
	'Delete locks the URL author, checks that row ID with the existing guard and refuses before destructive work.'
);

$contribution_entries = array(
	array(
		'item_id'      => 701,
		'item_title'   => 'Item 701',
		'item_slug'    => 'item-701',
		'item_url'     => '',
		'version_id'   => 801,
		'toc_entry_id' => 'entry-a',
		'entry_label'  => 'Entry A',
		'entry_role'   => 'author',
		'display_name' => 'Display A',
		'page'         => 1,
		'page_label'   => 'p. 1',
		'href'         => '',
	),
	array(
		'item_id'      => 702,
		'item_title'   => 'Item 702',
		'item_slug'    => 'item-702',
		'item_url'     => '',
		'version_id'   => 802,
		'toc_entry_id' => 'entry-b',
		'entry_label'  => 'Entry B',
		'entry_role'   => 'author',
		'display_name' => 'Display B',
		'page'         => 2,
		'page_label'   => 'p. 2',
		'href'         => '',
	),
	array(
		'item_id'      => 703,
		'item_title'   => 'Item 703',
		'item_slug'    => 'item-703',
		'item_url'     => '',
		'version_id'   => 803,
		'toc_entry_id' => 'entry-c',
		'entry_label'  => 'Entry C',
		'entry_role'   => 'author',
		'display_name' => 'Display C',
		'page'         => 3,
		'page_label'   => 'p. 3',
		'href'         => '',
	),
);
$contribution_items   = array();
foreach ( array( 701, 702, 703 ) as $item_id ) {
	$contribution_items[ $item_id ] = (object) array(
		'id'            => (string) $item_id,
		'author_id'     => '17',
		'parent_id'     => '0',
		'access_level'  => 'public',
		'status'        => 'publish',
		'visibility'    => null,
		'sharing_token' => null,
		'lms_mode'      => 'opaque retained marker',
		'extra_data'    => '{"retained":"provider metadata"}',
	);
}
$invoke_contributions = static function ( string $context, array $config = array() ) use ( $controller, $contribution_entries, $contribution_items ) {
	$db                     = new Author_Boundary_WPDB();
	$db->author_row         = author_fixture( 18, 'contribution-author', 'Contribution Author' );
	$db->collection_authors = array( $db->author_row );
	$db->item_count         = 1;
	$db->contribution_items = $config['items'] ?? $contribution_items;
	$db->sync_faults        = $config['native_faults'] ?? array();
	Author_Boundary_WPDB::bind_global_database( $db );
	Free_Library_Database::$contribution_table                   = $config['table'] ?? 'wp_free_library_items';
	Free_Library_Database::$table_lookups                        = array();
	Free_Library_Version_TOC_Service::$contribution_entries      = $config['entries'] ?? $contribution_entries;
	Free_Library_Version_TOC_Service::$constructor_fault         = $config['constructor_fault'] ?? '';
	Free_Library_Version_TOC_Service::$contribution_fault        = $config['service_fault'] ?? '';
	Free_Library_Version_TOC_Service::$contribution_observations = array();
	if ( array_key_exists( 'entries', $config ) ) {
		Free_Library_Version_TOC_Service::$contribution_entries = $config['entries'];
	}
	$GLOBALS['author_current_user_id']                = $config['principal'] ?? 17;
	$GLOBALS['author_editor']                         = 'edit' === $context;
	$GLOBALS['author_user']                           = false;
	$GLOBALS['author_member_access']                  = false;
	$GLOBALS['author_public_items']                   = array( (object) array( 'id' => 99 ) );
	$GLOBALS['author_profile_active']                 = false;
	$GLOBALS['author_toc_expansions']                 = array();
	$GLOBALS['author_save_calls']                     = array();
	$GLOBALS['author_cache_bumps']                    = 0;
	Free_Library_Public_Cache_Completion::$calls      = 0;
	Free_Library_Public_Cache_Completion::$fault_mode = '';
	Free_Library_Public_Cache_Completion::$result     = true;
	if ( class_exists( 'Free_Library_Policy_Service', false ) ) {
		Free_Library_Policy_Service::$calls             = array();
		Free_Library_Policy_Service::$decisions         = $config['decisions'] ?? array();
		Free_Library_Policy_Service::$faults            = $config['policy_faults'] ?? array();
		Free_Library_Policy_Service::$publication_calls = array();
	}
	$request = author_route_request(
		'GET',
		'contribution-author',
		array(
			'slug'    => 'contribution-author',
			'context' => $context,
		)
	);
	$result  = 'collection-directory' === $context
		? $controller->get_authors( new WP_REST_Request( 'GET', '', array( 'context' => 'directory' ) ) )
		: $controller->get_author( $request );
	return array(
		'db'          => $db,
		'result'      => $result,
		'replacement' => $GLOBALS['wpdb'] !== $db ? $GLOBALS['wpdb'] : null,
	);
};
$contribution_data    = static function ( $result ) {
	return $result instanceof WP_REST_Response ? ( $result->get_data()['toc_contributions'] ?? null ) : null;
};
$contribution_reads   = static function ( Author_Boundary_WPDB $db ): array {
	return array_values( array_filter( $db->queries, static fn( string $sql ): bool => str_starts_with( $sql, 'SELECT * FROM wp_free_library_items WHERE id =' ) || str_starts_with( $sql, 'SELECT * FROM wp_free_library_items WHERE id IN (' ) ) );
};
$contribution_effects = static function ( array $execution, string $label ): void {
	author_assert( array() === array_filter( $execution['db']->queries, static fn( string $sql ): bool => 1 === preg_match( '/^(?:INSERT|UPDATE|DELETE|START|COMMIT|ROLLBACK|SAVEPOINT|RELEASE)/', $sql ) ) && 0 === $GLOBALS['author_cache_bumps'] && 0 === Free_Library_Public_Cache_Completion::$calls && array() === $GLOBALS['author_save_calls'], 'Contribution metadata reads perform no writes, transaction controls or cache completion: ' . $label );
	if ( null !== $execution['replacement'] ) {
		author_assert( array() === $execution['replacement']->queries && array() === $execution['replacement']->prepared && 0 === $execution['replacement']->sync_suppression_calls, 'A replacement contribution driver receives no SQL or cleanup: ' . $label );
	}
};

foreach ( array( 'view', 'edit' ) as $context ) {
	foreach ( array( 0, 17 ) as $principal ) {
		$case = $invoke_contributions(
			$context,
			array(
				'principal' => $principal,
				'decisions' => array( 1 => array( 'allowed' => false ) ),
			)
		);
		author_assert( array( $contribution_entries[0], $contribution_entries[2] ) === $contribution_data( $case['result'] ) && 3 === count( $contribution_reads( $case['db'] ) ) && 3 === count( Free_Library_Policy_Service::$calls ), 'Nonempty view/edit contributions retain allowed entry bytes/order and omit denied entries: ' . $context . '/' . $principal );
		foreach ( Free_Library_Policy_Service::$calls as $index => $call ) {
			author_assert( $contribution_items[ 701 + $index ] === $call['item'] && '' === $call['token'] && 2 === $call['arguments'] && $principal === $call['principal'], 'Canonical metadata policy receives the exact native row, opaque LMS/extra fields, empty token and same implicit principal: ' . $context . '/' . $principal . '/' . $index );
		}
		$contribution_effects( $case, 'allowed/' . $context . '/' . $principal );
	}
}
$repeated_entries = array( $contribution_entries[0], $contribution_entries[0], $contribution_entries[0] );
$case             = $invoke_contributions(
	'view',
	array(
		'entries'   => $repeated_entries,
		'decisions' => array( 1 => array( 'allowed' => false ) ),
	)
);
author_assert( array( $repeated_entries[0], $repeated_entries[2] ) === $contribution_data( $case['result'] ) && 1 === count( $contribution_reads( $case['db'] ) ) && 3 === count( Free_Library_Policy_Service::$calls ), 'Repeated containing items reuse one native row while evaluating policy separately for every entry.' );
$contribution_effects( $case, 'repeated-item' );
$case = $invoke_contributions(
	'edit',
	array(
		'entries' => array( $contribution_entries[0], $contribution_entries[0], $contribution_entries[1] ),
		'items'   => array(
			701 => null,
			702 => $contribution_items[702],
		),
	)
);
author_assert( array( $contribution_entries[1] ) === $contribution_data( $case['result'] ) && 2 === count( $contribution_reads( $case['db'] ) ) && 1 === count( Free_Library_Policy_Service::$calls ), 'Clean native absence is cached per item and omitted without repeated reads or policy calls.' );
$contribution_effects( $case, 'clean-null' );
$draft_item                    = clone $contribution_items[702];
$draft_item->status            = 'draft';
$draft_item->visibility        = 'public';
$draft_entries                 = array( $contribution_entries[1] );
$case                          = $invoke_contributions(
	'view',
	array(
		'principal' => 17,
		'entries'   => $draft_entries,
		'items'     => array( 702 => $draft_item ),
	)
);
author_assert(
	array() === $contribution_data( $case['result'] )
		&& 1 === count( Free_Library_Policy_Service::$publication_calls )
		&& $draft_item === Free_Library_Policy_Service::$publication_calls[0]['item']
		&& 17 === Free_Library_Policy_Service::$publication_calls[0]['principal'],
	'A public draft item contribution is omitted for a non-editor principal after the publication-state decision.'
);
$contribution_effects( $case, 'draft-public-view' );
$case = $invoke_contributions(
	'edit',
	array(
		'principal' => 17,
		'entries'   => $draft_entries,
		'items'     => array( 702 => $draft_item ),
	)
);
author_assert(
	array( $contribution_entries[1] ) === $contribution_data( $case['result'] )
		&& 1 === count( Free_Library_Policy_Service::$publication_calls )
		&& 17 === Free_Library_Policy_Service::$publication_calls[0]['principal'],
	'An editor principal retains a public draft item contribution after the publication-state decision.'
);
$contribution_effects( $case, 'draft-public-edit' );
$fifty_entries = array_fill( 0, 50, $contribution_entries[0] );
$case          = $invoke_contributions( 'view', array( 'entries' => $fifty_entries ) );
author_assert( $fifty_entries === $contribution_data( $case['result'] ) && 1 === count( $contribution_reads( $case['db'] ) ) && 50 === count( Free_Library_Policy_Service::$calls ) && array( array( 18, 50 ) ) === $GLOBALS['author_toc_expansions'], 'Exactly fifty admitted entries preserve the inspection/result bound and per-entry policy.' );
$contribution_effects( $case, 'fifty-entries' );
$case = $invoke_contributions( 'collection-directory' );
author_assert( $case['result'] instanceof WP_REST_Response && array() === $GLOBALS['author_toc_expansions'] && array() === $contribution_reads( $case['db'] ) && array() === Free_Library_Policy_Service::$calls, 'Directory collection bypasses contribution expansion even when nonempty entries are available.' );
$contribution_effects( $case, 'directory-collection' );
$case = $invoke_contributions( 'directory' );
author_assert( $contribution_entries === $contribution_data( $case['result'] ) && 3 === count( Free_Library_Policy_Service::$calls ), 'Single-author directory detail retains its existing contribution expansion.' );
$contribution_effects( $case, 'directory-detail' );

$contribution_fault_cases = array();
foreach ( array( 'false', 'empty', 'whitespace', 'throw', 'error', 'malformed_error', 'global', 'principal', 'editor' ) as $fault ) {
	$contribution_fault_cases[] = array( 'prepare/' . $fault, array( 'native_faults' => array( 'contribution_prepare' => array( 2 => $fault ) ) ), 1, 1 );
}
foreach ( array( 'throw', 'error', 'malformed_error', 'global', 'principal', 'editor' ) as $fault ) {
	$contribution_fault_cases[] = array( 'read/' . $fault, array( 'native_faults' => array( 'contribution_rows' => array( 2 => $fault ) ) ), 2, 1 );
	$contribution_fault_cases[] = array( 'policy/' . $fault, array( 'policy_faults' => array( 1 => $fault ) ), 2, 2 );
}
$bad_contribution_rows = array( false, array(), 'native row', 702, new WP_Error( 'private_item_error', 'private item detail' ), new class() extends stdClass {} );
foreach ( array( 'id', 'author_id', 'parent_id', 'access_level', 'status', 'visibility', 'sharing_token' ) as $field ) {
	$row = clone $contribution_items[702];
	unset( $row->{$field} );
	$bad_contribution_rows[] = $row;
}
foreach ( array( array( 'id', '0702' ), array( 'id', 701 ), array( 'id', 0 ), array( 'id', (string) PHP_INT_MAX . '0' ), array( 'author_id', null ), array( 'author_id', -1 ), array( 'parent_id', false ), array( 'parent_id', '00' ), array( 'access_level', null ), array( 'status', false ), array( 'visibility', array() ), array( 'sharing_token', 0 ) ) as [ $field, $value ] ) {
	$row                     = clone $contribution_items[702];
	$row->{$field}           = $value;
	$bad_contribution_rows[] = $row;
}
foreach ( $bad_contribution_rows as $index => $row ) {
	$items                      = $contribution_items;
	$items[702]                 = $row;
	$contribution_fault_cases[] = array( 'item-shape/' . $index, array( 'items' => $items ), 2, 1 );
}
foreach ( array( false, null, new stdClass(), array(), array( 'allowed' => 1 ), array( 'allowed' => 'true' ), array( 'allowed' => null ) ) as $index => $decision ) {
	$contribution_fault_cases[] = array( 'policy-shape/' . $index, array( 'decisions' => array( 1 => $decision ) ), 2, 2 );
}
foreach ( array( null, false, new stdClass(), 'entries', array( 1 => $contribution_entries[0] ), array_fill( 0, 51, $contribution_entries[0] ) ) as $index => $entries ) {
	$contribution_fault_cases[] = array( 'service-shape/' . $index, array( 'entries' => $entries ), 0, 0 );
}
foreach ( array( null, false, new stdClass(), array(), array( 'item_id' => '702' ), array( 'item_id' => 0 ), array( 'item_id' => true ), array( 'item_id' => 702.0 ) ) as $index => $entry ) {
	$contribution_fault_cases[] = array( 'entry-shape/' . $index, array( 'entries' => array( $contribution_entries[0], $entry, $contribution_entries[2] ) ), 1, 1 );
}
foreach ( array( 'constructor_fault', 'service_fault' ) as $dependency ) {
	foreach ( array( 'throw', 'error', 'malformed_error', 'global', 'principal', 'editor' ) as $fault ) {
		$contribution_fault_cases[] = array( $dependency . '/' . $fault, array( $dependency => $fault ), 0, 0 );
	}
}
$contribution_fault_cases[] = array(
	'empty-service-error',
	array(
		'entries'       => array(),
		'service_fault' => 'error',
	),
	0,
	0,
);
foreach ( array( '', ' ', false ) as $index => $table ) {
	$contribution_fault_cases[] = array( 'table/' . $index, array( 'table' => $table ), 0, 0 );
}
foreach ( $contribution_fault_cases as $index => [ $label, $config, $expected_reads, $expected_policy_calls ] ) {
	$context = 0 === $index % 2 ? 'view' : 'edit';
	$case    = $invoke_contributions( $context, $config );
	author_assert( $profile_error_is( $case['result'] ) && count( $contribution_reads( $case['db'] ) ) === $expected_reads && count( Free_Library_Policy_Service::$calls ) === $expected_policy_calls, 'Contribution uncertainty propagates as a redacted outer500 without a partial list or later item/policy work: ' . $context . '/' . $label );
	if ( str_starts_with( $label, 'constructor_fault/' ) ) {
		author_assert( array() === $GLOBALS['author_toc_expansions'], 'Unaccepted service construction never reaches its contribution read: ' . $label );
	}
	$contribution_effects( $case, $context . '/' . $label );
}

$invoke_author_context_case = static function ( string $context, array $config = array() ) use ( $controller, $directory_author, $contribution_entries, $contribution_items ): array {
	$global_keys     = array(
		'wpdb',
		'author_current_user_id',
		'author_editor',
		'author_context_provider_callback',
		'author_context_stage_callback',
		'author_context_stages',
		'author_context_injection',
		'author_user',
		'author_profile_active',
		'author_adapter_bio',
		'author_bio_description',
		'author_bio_description_error',
		'author_bio_profile_error',
		'author_avatar_values',
		'author_avatar_errors',
		'author_events',
		'author_provider_events',
		'author_lms_profile_reads',
		'author_toc_expansions',
		'author_item_read_calls',
		'author_member_access',
		'author_public_items',
		'author_actor_items',
		'author_read_input_effects',
		'author_save_calls',
		'author_cache_bumps',
	);
	$global_snapshot = array();
	foreach ( $global_keys as $key ) {
		$global_snapshot[ $key ] = array(
			'exists' => array_key_exists( $key, $GLOBALS ),
			'value'  => $GLOBALS[ $key ] ?? null,
		);
	}
	$database_snapshot = array(
		'instance_calls'     => Free_Library_Database::$instance_calls,
		'table_lookups'      => Free_Library_Database::$table_lookups,
		'contribution_table' => Free_Library_Database::$contribution_table,
	);
	$toc_snapshot      = array(
		'entries'      => Free_Library_Version_TOC_Service::$contribution_entries,
		'constructor'  => Free_Library_Version_TOC_Service::$constructor_fault,
		'fault'        => Free_Library_Version_TOC_Service::$contribution_fault,
		'observations' => Free_Library_Version_TOC_Service::$contribution_observations,
	);
	$policy_snapshot   = array(
		'calls'     => Free_Library_Policy_Service::$calls,
		'decisions' => Free_Library_Policy_Service::$decisions,
		'faults'    => Free_Library_Policy_Service::$faults,
	);
	$db                = new Author_Boundary_WPDB();
	$first_author      = clone $directory_author;
	$authors           = array( $first_author );
	if ( 2 === ( $config['author_count'] ?? 1 ) ) {
		$second_author       = clone $first_author;
		$second_author->id   = 12;
		$second_author->slug = 'directory-author-second';
		$second_author->name = 'Directory Author Second';
		$authors[]           = $second_author;
	}
	if ( 'stored_photo' === ( $config['drift']['stage'] ?? '' ) ) {
		$first_author->override_photo = 1;
	}
	$db->author_row         = clone $first_author;
	$db->collection_authors = $authors;
	$db->alias_rows         = array(
		(object) array(
			'name' => 'A. Penname',
			'type' => 'pseudonym',
		),
	);
	$db->item_count         = count( $authors );
	$db->contribution_items = $contribution_items;
	Author_Boundary_WPDB::bind_global_database( $db );
	Free_Library_Database::$instance_calls                       = 0;
	Free_Library_Database::$table_lookups                        = array();
	Free_Library_Database::$contribution_table                   = 'wp_free_library_items';
	Free_Library_Version_TOC_Service::$contribution_entries      = array( $contribution_entries[0] );
	Free_Library_Version_TOC_Service::$constructor_fault         = '';
	Free_Library_Version_TOC_Service::$contribution_fault        = '';
	Free_Library_Version_TOC_Service::$contribution_observations = array();
	Free_Library_Policy_Service::$calls                          = array();
	Free_Library_Policy_Service::$decisions                      = array();
	Free_Library_Policy_Service::$faults                         = array();
	$GLOBALS['author_current_user_id']                           = $config['principal'] ?? 17;
	$GLOBALS['author_editor']                                    = $config['editor'] ?? false;
	$GLOBALS['author_user']                                      = (object) array(
		'ID'           => 42,
		'display_name' => 'Network Person',
	);
	$GLOBALS['author_profile_active']                            = true;
	$GLOBALS['author_adapter_bio']                               = 'Network profile biography';
	$GLOBALS['author_bio_description']                           = 'Fallback biography';
	$GLOBALS['author_provider_events']                           = array();
	$GLOBALS['author_events']                                    = array();
	$GLOBALS['author_lms_profile_reads']                         = array();
	$GLOBALS['author_toc_expansions']                            = array();
	$GLOBALS['author_item_read_calls']                           = array();
	$GLOBALS['author_member_access']                             = false;
	$GLOBALS['author_public_items']                              = array( (object) array( 'id' => 99 ) );
	$GLOBALS['author_actor_items']                               = array();
	$GLOBALS['author_read_input_effects']                        = array();
	$GLOBALS['author_save_calls']                                = array();
	$GLOBALS['author_cache_bumps']                               = 0;
	$GLOBALS['author_context_stages']                            = array();
	$GLOBALS['author_context_injection']                         = null;
	$GLOBALS['author_current_user_id']                           = $config['principal'] ?? 17;
	if ( 'wp_description' === ( $config['drift']['stage'] ?? '' ) ) {
		$GLOBALS['author_adapter_bio'] = '';
	}
	$selected_drift                              = $config['drift'] ?? null;
	$stage_counts                                = array();
	$selection_hits                              = array();
	$replacement                                 = null;
	$injection                                   = null;
	$GLOBALS['author_context_provider_callback'] = static function ( string $stage ) use ( $selected_drift, $db, &$stage_counts, &$selection_hits, &$replacement, &$injection ): void {
		$GLOBALS['author_context_stages'][] = $stage;
		$stage_counts[ $stage ]             = ( $stage_counts[ $stage ] ?? 0 ) + 1;
		if ( ! is_array( $selected_drift ) || $stage !== $selected_drift['stage'] ) {
			return;
		}
		if ( isset( $selected_drift['after_queries'] ) ) {
			if ( count( $db->queries ) !== $selected_drift['after_queries'] ) {
				return;
			}
			$selection_hits[ $stage ] = ( $selection_hits[ $stage ] ?? 0 ) + 1;
			if ( ( $selected_drift['query_progress_hit'] ?? 1 ) !== $selection_hits[ $stage ] ) {
				return;
			}
		} elseif ( ( $selected_drift['occurrence'] ?? 1 ) !== $stage_counts[ $stage ] ) {
			return;
		}
		$injection = array(
			'stage'              => $stage,
			'occurrence'         => $stage_counts[ $stage ],
			'queries'            => count( $db->queries ),
			'prepared'           => count( $db->prepared ),
			'toc_expansions'     => count( $GLOBALS['author_toc_expansions'] ),
			'contribution_reads' => count( array_filter( $db->queries, static fn( string $sql ): bool => str_starts_with( $sql, 'SELECT * FROM wp_free_library_items WHERE id =' ) || str_starts_with( $sql, 'SELECT * FROM wp_free_library_items WHERE id IN (' ) ) ),
			'policy_calls'       => count( Free_Library_Policy_Service::$calls ),
		);
		switch ( $selected_drift['kind'] ) {
			case 'principal':
				$GLOBALS['author_current_user_id'] = $selected_drift['principal'];
				break;
			case 'editor':
				$GLOBALS['author_editor'] = $selected_drift['editor'];
				break;
			case 'driver':
				$replacement             = new Author_Boundary_WPDB();
				$replacement->last_error = 'author context replacement diagnostic sentinel';
				Author_Boundary_WPDB::bind_global_database( $replacement );
				break;
		}
		$GLOBALS['author_context_injection'] = $injection;
	};
	if ( isset( $config['native_drift'] ) ) {
		$point                        = $config['native_drift']['point'];
		$db->sync_faults[ $point ][1] = $config['native_drift']['kind'];
	}
	try {
		if ( in_array( $context, array( 'view', 'edit' ), true ) ) {
			$request = author_route_request( 'GET', 'directory-author', array( 'context' => $context ) );
			$result  = $controller->get_author( $request );
		} else {
			$params = 'directory_collection' === $context ? array( 'context' => 'directory' ) : array();
			$result = $controller->get_authors( new WP_REST_Request( 'GET', '', $params ) );
		}
		return array(
			'db'               => $db,
			'global_db'        => $GLOBALS['wpdb'],
			'replacement'      => $replacement,
			'result'           => $result,
			'stage_counts'     => $stage_counts,
			'stages'           => $GLOBALS['author_context_stages'],
			'injection'        => $injection,
			'author_events'    => $GLOBALS['author_events'],
			'provider_events'  => $GLOBALS['author_provider_events'],
			'lms_reads'        => $GLOBALS['author_lms_profile_reads'],
			'toc_expansions'   => $GLOBALS['author_toc_expansions'],
			'item_reads'       => $GLOBALS['author_item_read_calls'],
			'policy_calls'     => Free_Library_Policy_Service::$calls,
			'policy_arguments' => array_map( static fn( array $call ): int => $call['arguments'], Free_Library_Policy_Service::$calls ),
			'global_principal' => $GLOBALS['author_current_user_id'],
			'global_editor'    => $GLOBALS['author_editor'],
		);
	} finally {
		foreach ( $global_snapshot as $key => $snapshot ) {
			if ( $snapshot['exists'] ) {
				$GLOBALS[ $key ] = $snapshot['value'];
			} else {
				unset( $GLOBALS[ $key ] );
			}
		}
		Free_Library_Database::$instance_calls                       = $database_snapshot['instance_calls'];
		Free_Library_Database::$table_lookups                        = $database_snapshot['table_lookups'];
		Free_Library_Database::$contribution_table                   = $database_snapshot['contribution_table'];
		Free_Library_Version_TOC_Service::$contribution_entries      = $toc_snapshot['entries'];
		Free_Library_Version_TOC_Service::$constructor_fault         = $toc_snapshot['constructor'];
		Free_Library_Version_TOC_Service::$contribution_fault        = $toc_snapshot['fault'];
		Free_Library_Version_TOC_Service::$contribution_observations = $toc_snapshot['observations'];
		Free_Library_Policy_Service::$calls                          = $policy_snapshot['calls'];
		Free_Library_Policy_Service::$decisions                      = $policy_snapshot['decisions'];
		Free_Library_Policy_Service::$faults                         = $policy_snapshot['faults'];
	}
};
$case                       = $invoke_contributions( 'edit', array( 'entries' => array() ) );
author_assert( array() === $contribution_data( $case['result'] ) && array() === $contribution_reads( $case['db'] ) && array() === Free_Library_Policy_Service::$calls, 'A clean empty service list remains normal empty contributions.' );
$contribution_effects( $case, 'clean-empty' );
$contribution_method    = new ReflectionMethod( $controller, 'get_published_toc_contributions' );
$case                   = $invoke_contributions( 'view', array( 'entries' => array() ) );
$contribution_context   = array(
	'driver'       => $case['db'],
	'principal_id' => 17,
	'is_editor'    => false,
);
$case['db']->last_error = 'stale contribution diagnostic';
Free_Library_Version_TOC_Service::$contribution_observations = array();
author_assert( array() === $contribution_method->invoke( $controller, 18, $case['db'], $contribution_context ) && array( '' ) === Free_Library_Version_TOC_Service::$contribution_observations, 'A stale typed initial diagnostic is cleared immediately before the required service read.' );
$case['db']->last_error                                      = false;
Free_Library_Version_TOC_Service::$contribution_observations = array();
author_assert( $profile_error_is( $contribution_method->invoke( $controller, 18, $case['db'], $contribution_context ) ) && array() === Free_Library_Version_TOC_Service::$contribution_observations, 'Malformed initial native diagnostics fail before the contribution service read.' );
author_assert( array() === $contribution_method->invoke( $controller, 0, $case['db'], $contribution_context ) && array() === Free_Library_Version_TOC_Service::$contribution_observations, 'A nonpositive author remains empty before service dependencies.' );
Free_Library_Version_TOC_Service::$contribution_entries = array();
Free_Library_Database::$contribution_table              = 'wp_free_library_items';

$author_context_profile_error = static function ( $result, string $label ): void {
	author_assert(
		$result instanceof WP_Error
			&& 'db_error' === $result->get_error_code()
			&& array( 'status' => 500 ) === $result->get_error_data()
			&& 'The author profile could not be loaded.' === $result->get_error_message(),
		'Context drift returns only the fixed profile db_error/500: ' . $label
	);
};
$author_context_list_error    = static function ( $result, string $label ): void {
	author_assert(
		$result instanceof WP_Error
			&& 'db_error' === $result->get_error_code()
			&& array( 'status' => 500 ) === $result->get_error_data()
			&& 'The author list could not be loaded.' === $result->get_error_message(),
		'Context drift returns only the fixed list db_error/500: ' . $label
	);
};
$author_context_data          = static function ( array $context_case, string $context ): array {
	$data = $context_case['result'] instanceof WP_REST_Response ? $context_case['result']->get_data() : array();
	return in_array( $context, array( 'default-list', 'directory_collection' ), true ) ? ( $data[0] ?? array() ) : $data;
};
$context_control_contexts     = array( 'view', 'edit', 'default-list', 'directory_collection' );
foreach ( $context_control_contexts as $context ) {
	foreach ( array( false, true ) as $editor ) {
		$principal = 17;
		$case      = $invoke_author_context_case(
			$context,
			array(
				'principal' => $principal,
				'editor'    => $editor,
			)
		);
		author_assert( $case['result'] instanceof WP_REST_Response && 200 === $case['result']->status && 11 === ( $author_context_data( $case, $context )['id'] ?? null ), 'Stable author read context keeps complete canonical data: ' . $context . '/' . ( $editor ? 'editor' : 'public' ) );
		$expected_directory_fields = array( 'bio', 'entity_type', 'id', 'name', 'network_user_avatar', 'permalink', 'photo_url', 'slug', 'works' );
		$actual_directory_fields   = array_keys( $author_context_data( $case, $context ) );
		sort( $actual_directory_fields );
		if ( 'directory_collection' === $context ) {
			author_assert( $expected_directory_fields === $actual_directory_fields && array() === $case['toc_expansions'] && array() === $case['policy_calls'], 'Stable directory collection keeps its allowlist and skips contribution expansion: ' . ( $editor ? 'editor' : 'public' ) );
		} else {
			author_assert( array( $contribution_entries[0] ) === ( $author_context_data( $case, $context )['toc_contributions'] ?? null ) && array( array( 11, 50 ) ) === $case['toc_expansions'], 'Stable author view/edit/default-list keeps the same permitted contribution entry: ' . $context . '/' . ( $editor ? 'editor' : 'public' ) );
			author_assert( 1 === count( $case['policy_calls'] ) && 2 === $case['policy_calls'][0]['arguments'] && '' === $case['policy_calls'][0]['token'] && $principal === $case['policy_calls'][0]['principal'] && $contribution_items[701] === $case['policy_calls'][0]['item'], 'Stable contribution metadata policy keeps its exact native row, implicit principal and two-argument contract: ' . $context . '/' . ( $editor ? 'editor' : 'public' ) );
		}
		if ( 'directory_collection' === $context || ! $editor ) {
			author_assert( ! array_key_exists( 'network_user_id', $author_context_data( $case, $context ) ) && ! array_key_exists( 'photo_path', $author_context_data( $case, $context ) ) && ! array_key_exists( 'override_bio', $author_context_data( $case, $context ) ), 'Stable public/directory response keeps private author fields suppressed: ' . $context . '/' . ( $editor ? 'editor' : 'public' ) );
		} else {
			author_assert( array_key_exists( 'network_user_id', $author_context_data( $case, $context ) ) && array_key_exists( 'photo_path', $author_context_data( $case, $context ) ), 'Stable editor profile retains its existing internal fields: ' . $context );
		}
		$expected_provider_events = 'edit' === $context && $editor
			? array( array( 'avatar', 'thumb', 42 ) )
			: array( array( 'avatar', 'full', 42 ), array( 'avatar', 'thumb', 42 ), array( 'profile_field', 'Biography', 42 ) );
		author_assert( $expected_provider_events === $case['provider_events'], 'Stable controls preserve avatar/profile provider order for the selected context: ' . $context . '/' . ( $editor ? 'editor' : 'public' ) );
		$expected_author_events = 'edit' === $context && $editor
			? array( array( 'get_userdata', 42 ) )
			: array( array( 'get_userdata', 42 ), array( 'bp_members_get_user_url', 42 ) );
		author_assert( $expected_author_events === $case['author_events'], 'Stable controls preserve directory adapter order for the selected context: ' . $context . '/' . ( $editor ? 'editor' : 'public' ) );
		$expects_lms = in_array( $context, array( 'view', 'edit' ), true );
		author_assert( ( $expects_lms ? array( 11 ) : array() ) === $case['lms_reads'], 'Stable controls preserve single-profile LMS reachability and skip it for collections: ' . $context );
	}
}

$principal_drift_controls = array(
	array( 'view', 0, false, 'lms_courses', 17 ),
	array( 'default-list', 17, false, 'full_avatar', 0 ),
	array( 'directory_collection', 0, false, 'thumb_avatar', 17 ),
	array( 'edit', 17, true, 'get_userdata', 0 ),
);
foreach ( $principal_drift_controls as [ $context, $principal, $editor, $stage, $replacement_principal ] ) {
	$case  = $invoke_author_context_case(
		$context,
		array(
			'principal' => $principal,
			'editor'    => $editor,
			'drift'     => array(
				'stage'     => $stage,
				'kind'      => 'principal',
				'principal' => $replacement_principal,
			),
		)
	);
	$label = $context . '/principal/' . $principal . '-to-' . $replacement_principal;
	$author_context_profile_error( $case['result'], $label );
	$default_list_preloaded = 'default-list' === $context;
	author_assert(
		$stage === $case['injection']['stage']
			&& ( $default_list_preloaded ? 1 : 0 ) === $case['injection']['toc_expansions']
			&& ( $default_list_preloaded ? array( array( 11, 50 ) ) : array() ) === $case['toc_expansions']
			&& ( $default_list_preloaded ? 1 : 0 ) === $case['injection']['policy_calls']
			&& ( $default_list_preloaded ? 1 : 0 ) === count( $case['policy_calls'] ),
		'Anonymous and authenticated principal drift is rejected with only list-prefetched contribution work: ' . $label
	);
}

foreach ( array( 'view', 'edit' ) as $context ) {
	foreach ( array( false, true ) as $editor ) {
		$replacement_editor = ! $editor;
		$case               = $invoke_author_context_case(
			$context,
			array(
				'principal' => 17,
				'editor'    => $editor,
				'drift'     => array(
					'stage'  => 'initial_row',
					'kind'   => 'editor',
					'editor' => $replacement_editor,
				),
			)
		);
		$label              = $context . '/initial-row/editor-' . ( $editor ? 'loss' : 'gain' );
		$author_context_profile_error( $case['result'], $label );
		author_assert( 'initial_row' === $case['injection']['stage'] && array() === $case['author_events'] && array() === $case['provider_events'] && array() === $case['lms_reads'] && array() === $case['item_reads'] && array() === $case['toc_expansions'] && array() === $case['policy_calls'], 'Initial-row editor-scope drift stops before choosing discovery/edit or decorating the profile: ' . $label );
	}
}
foreach ( array( array( 17, 29 ), array( 0, 17 ), array( 17, 0 ) ) as [ $principal, $replacement_principal ] ) {
	$case  = $invoke_author_context_case(
		'view',
		array(
			'principal' => $principal,
			'editor'    => false,
			'drift'     => array(
				'stage'     => 'initial_row',
				'kind'      => 'principal',
				'principal' => $replacement_principal,
			),
		)
	);
	$label = 'view/initial-row/principal-' . $principal . '-to-' . $replacement_principal;
	$author_context_profile_error( $case['result'], $label );
	author_assert( 'initial_row' === $case['injection']['stage'] && array() === $case['lms_reads'] && array() === $case['item_reads'] && array() === $case['toc_expansions'], 'Initial-row principal drift stops before any discovery or contribution work: ' . $label );
}

$author_context_stage_sets = array(
	'profile_view' => array( 'lms_courses', 'full_avatar', 'get_userdata', 'profile_url', 'thumb_avatar', 'profile_component', 'bio_option', 'profile_bio', 'wp_description', 'stored_photo', 'author_permalink', 'rest_url' ),
	'collection'   => array( 'full_avatar', 'get_userdata', 'profile_url', 'thumb_avatar', 'profile_component', 'bio_option', 'profile_bio', 'wp_description', 'stored_photo', 'author_permalink', 'rest_url' ),
	'profile_edit' => array( 'lms_courses', 'get_userdata', 'thumb_avatar', 'stored_photo' ),
);
foreach ( $context_control_contexts as $context ) {
	foreach ( array( false, true ) as $editor ) {
		$stages = match ( true ) {
			'edit' === $context && $editor => $author_context_stage_sets['profile_edit'],
			in_array( $context, array( 'view', 'edit' ), true ) => $author_context_stage_sets['profile_view'],
			default => $author_context_stage_sets['collection'],
		};
		foreach ( $stages as $stage ) {
			$pre_toc = 'rest_url' !== $stage;
			$cases   = array(
				array( 'principal', array( 'principal' => 29 ) ),
				array( 'editor', array( 'editor' => ! $editor ) ),
				array( 'driver', array() ),
			);
			foreach ( $cases as [ $kind, $target ] ) {
				$case  = $invoke_author_context_case(
					$context,
					array(
						'principal' => 17,
						'editor'    => $editor,
						'drift'     => array_merge(
							array(
								'stage'      => $stage,
								'occurrence' => 'rest_url' === $stage ? 2 : 1,
								'kind'       => $kind,
							),
							$target
						),
					)
				);
				$label = $context . '/' . ( $editor ? 'editor' : 'public' ) . '/' . $stage . '/' . $kind;
				$author_context_profile_error( $case['result'], $label );
				author_assert( isset( $case['stage_counts'][ $stage ] ) && ( 'rest_url' === $stage ? 2 === $case['stage_counts'][ $stage ] : 1 <= $case['stage_counts'][ $stage ] ) && $case['injection']['stage'] === $stage, 'The configured optional callback is reachable at its fixed provider stage: ' . $label );
				if ( 'directory_collection' === $context ) {
					author_assert( 0 === $case['injection']['toc_expansions'] && array() === $case['toc_expansions'] && 0 === $case['injection']['policy_calls'] && array() === $case['policy_calls'] && 0 === $case['injection']['contribution_reads'] && array() === $contribution_reads( $case['db'] ), 'Directory collection drift prevents contribution expansion, SQL and metadata policy reads: ' . $label );
				} elseif ( 'default-list' === $context ) {
					author_assert( 1 === $case['injection']['toc_expansions'] && array( array( 11, 50 ) ) === $case['toc_expansions'] && 1 === $case['injection']['policy_calls'] && 1 === count( $case['policy_calls'] ) && 1 === $case['injection']['contribution_reads'] && 1 === count( $contribution_reads( $case['db'] ) ), 'Default author list completes its page contribution prefetch before row formatting drift: ' . $label );
				} elseif ( $pre_toc ) {
					author_assert( 0 === $case['injection']['toc_expansions'] && array() === $case['toc_expansions'] && 0 === $case['injection']['policy_calls'] && array() === $case['policy_calls'] && 0 === $case['injection']['contribution_reads'] && array() === $contribution_reads( $case['db'] ), 'Drift before TOC work prevents later expansion, contribution SQL and metadata policy reads: ' . $label );
				}
				if ( 'rest_url' === $stage && 'directory_collection' !== $context ) {
					author_assert( 1 === $case['injection']['toc_expansions'] && 1 === $case['injection']['policy_calls'] && 1 === $case['injection']['contribution_reads'] && array( array( 11, 50 ) ) === $case['toc_expansions'] && 1 === count( $case['policy_calls'] ) && 1 === count( $contribution_reads( $case['db'] ) ), 'Link-building drift stops only work that follows the observed link callback: ' . $label );
				}
				author_assert( count( $case['db']->queries ) === $case['injection']['queries'] && count( $case['db']->prepared ) === $case['injection']['prepared'], 'Observed context drift stops later original-driver SQL: ' . $label );
				if ( 'profile_component' === $stage ) {
					author_assert( 0 === ( $case['stage_counts']['bio_option'] ?? 0 ), 'Component-gate drift stops before the optional biography configuration read: ' . $label );
				}
				if ( 'driver' === $kind ) {
					author_assert( $case['replacement'] === $case['global_db'] && array() === $case['replacement']->queries && array() === $case['replacement']->prepared && 0 === $case['replacement']->sync_suppression_calls && 'author context replacement diagnostic sentinel' === $case['replacement']->last_error, 'Driver drift never runs replacement-driver SQL or cleanup and preserves its diagnostic canary: ' . $label );
				} else {
					author_assert( $case['db'] === $case['global_db'], 'Principal/editor drift retains the original global driver: ' . $label );
				}
			}
		}
	}
}

foreach ( array( 'default-list', 'directory_collection' ) as $context ) {
	foreach ( array( 'author_count_rows', 'author_page_rows' ) as $point ) {
		foreach ( array( 'principal', 'editor' ) as $kind ) {
			$case  = $invoke_author_context_case(
				$context,
				array(
					'principal'    => 17,
					'editor'       => false,
					'native_drift' => array(
						'point' => $point,
						'kind'  => $kind,
					),
				)
			);
			$label = $context . '/' . $point . '/' . $kind;
			$author_context_list_error( $case['result'], $label );
			$expected_queries = 'author_count_rows' === $point ? 1 : 2;
			author_assert( count( $case['db']->queries ) === $expected_queries && 1 === ( $case['db']->sync_calls[ $point ] ?? 0 ) && array() === $case['provider_events'] && array() === $case['author_events'] && array() === $case['toc_expansions'] && array() === $case['policy_calls'], 'Count/page context drift stops before later SQL, providers or response formatting: ' . $label );
			author_assert( 'principal' === $kind ? 18 === $case['global_principal'] : true === $case['global_editor'], 'The configured native count/page fault changed the selected principal or editor scope: ' . $label );
		}
	}
}

$nested_authority_drift = $invoke_author_context_case(
	'default-list',
	array(
		'principal' => 17,
		'editor'    => false,
		'drift'     => array(
			'stage'              => 'editor_authority',
			'after_queries'      => 2,
			'query_progress_hit' => 2,
			'kind'               => 'editor',
			'editor'             => true,
		),
	)
);
$author_context_profile_error( $nested_authority_drift['result'], 'default-list/nested-authority-check' );
author_assert( 2 === $nested_authority_drift['injection']['queries'] && 0 === $nested_authority_drift['injection']['toc_expansions'] && 0 === $nested_authority_drift['injection']['policy_calls'] && array() === $nested_authority_drift['toc_expansions'] && array() === $nested_authority_drift['policy_calls'], 'A one-shot capability change occurs at the nested formatter entry after the list page read and before TOC and policy reads.' );
$nested_authority_later_queries  = array_slice( $nested_authority_drift['db']->queries, $nested_authority_drift['injection']['queries'] );
$nested_authority_later_prepared = array_slice( $nested_authority_drift['db']->prepared, $nested_authority_drift['injection']['prepared'] );
author_assert( count( $nested_authority_later_queries ) <= 1 && ( empty( $nested_authority_later_queries ) || false !== strpos( $nested_authority_later_queries[0], 'FROM wp_free_library_author_aliases' ) ) && count( $nested_authority_later_prepared ) <= 1 && ( empty( $nested_authority_later_prepared ) || false !== strpos( $nested_authority_later_prepared[0]['query'], 'FROM %i WHERE author_id = %d' ) ) && $nested_authority_drift['db'] === $nested_authority_drift['global_db'] && 0 === $nested_authority_drift['db']->sync_suppression_calls, 'The in-flight authority callback may finish at most its single canonical alias read, with no later SQL/write or replacement driver.' );

foreach ( array( 'principal', 'editor', 'driver' ) as $kind ) {
	$target = match ( $kind ) {
		'principal' => array( 'principal' => 29 ),
		'editor'    => array( 'editor' => true ),
		default     => array(),
	};
	$case  = $invoke_author_context_case(
		'default-list',
		array(
			'principal'    => 17,
			'editor'       => false,
			'author_count' => 2,
			'drift'        => array_merge(
				array(
					'stage'      => 'author_permalink',
					'occurrence' => 2,
					'kind'       => $kind,
				),
				$target
			),
		)
	);
	$label = 'default-list/second-author/permalink/' . $kind;
	$author_context_profile_error( $case['result'], $label );
	author_assert( 2 === ( $case['stage_counts']['author_permalink'] ?? 0 ) && 2 === $case['injection']['toc_expansions'] && 2 === $case['injection']['policy_calls'] && 1 === $case['injection']['contribution_reads'] && array( array( 11, 50 ), array( 12, 50 ) ) === $case['toc_expansions'] && 2 === count( $case['policy_calls'] ) && 1 === count( $contribution_reads( $case['db'] ) ), 'The list page prefetches every author before second-row permalink drift refuses the complete page: ' . $label );
	author_assert( count( $case['db']->queries ) === $case['injection']['queries'] && count( $case['db']->prepared ) === $case['injection']['prepared'], 'Second-row permalink drift stops later original-driver SQL: ' . $label );
	if ( 'driver' === $kind ) {
		author_assert( $case['replacement'] === $case['global_db'] && array() === $case['replacement']->queries && array() === $case['replacement']->prepared && 0 === $case['replacement']->sync_suppression_calls && 'author context replacement diagnostic sentinel' === $case['replacement']->last_error, 'Second-row driver drift leaves the replacement driver and diagnostic canary untouched.' );
	} else {
		author_assert( $case['db'] === $case['global_db'], 'Second-row principal/editor drift keeps the original global database binding.' );
	}
}

// What readers may be told of a person: identifiers once confirmed, and never
// how sure we are or why. An old address answers only those who may see them.
$known_row                 = author_fixture( 15, 'canonical-spelling', 'Profile Author' );
$known_row->certainty_note = 'private certainty note';
$known_identifiers         = array(
	array(
		'author_id' => '15',
		'scheme'    => 'orcid',
		'value'     => '0000-0002-1825-0097',
	),
);
$known_read                = static function ( $certainty, bool $editor, bool $member, string $slug, string $context = 'view' ) use ( $profile_reset, $profile_db, $profile_request, $controller, $known_row, $known_identifiers ) {
	$row            = clone $known_row;
	$row->certainty = $certainty;
	$profile_reset( $profile_db, $row );
	$profile_db->identifier_rows     = $known_identifiers;
	$profile_db->former_address      = array(
		'slug'      => 'former-spelling',
		'author_id' => 15,
	);
	$GLOBALS['author_editor']        = $editor;
	$GLOBALS['author_member_access'] = $member;
	return $controller->get_author( $profile_request( $slug, $context ) );
};
$GLOBALS['author_public_items'] = array( array( 'id' => 501 ) );
$GLOBALS['author_actor_items']  = array( array( 'id' => 501 ) );
foreach ( array( 'visitor' => false, 'member' => true ) as $reader => $member ) {
	foreach ( array( 'printed', 'probable', 'confirmed' ) as $certainty ) {
		foreach ( array( 'canonical-spelling', 'former-spelling' ) as $asked ) {
			foreach ( array( 'view', 'edit' ) as $context ) {
				$answer = $known_read( $certainty, false, $member, $asked, $context )->get_data();
				$text   = json_encode( $answer );
				author_assert( 'canonical-spelling' === $answer['slug'] && ! array_key_exists( 'certainty', $answer ) && ! str_contains( $text, 'private certainty note' ), "A {$reader} is never told how sure we are: {$certainty}" );
				author_assert(
					'confirmed' === $certainty
						? array( array( 'scheme' => 'orcid', 'value' => '0000-0002-1825-0097', 'url' => 'https://orcid.org/0000-0002-1825-0097' ) ) === $answer['identifiers']
						: array() === $answer['identifiers'] && ! str_contains( $text, '1825' ),
					"A {$reader} gets identifiers of a confirmed person only: {$certainty}"
				);
			}
		}
	}
}
// A photograph and a text from Wikimedia name their maker and licence to every reader.
$borrowing             = clone $known_row;
$borrowing->photo_path = 'free-library/authors/15/photo.jpeg';
$borrowing->bio        = 'First lines.';
$borrowing->author_type = 'custom';
$borrowing->borrowed   = (string) json_encode(
	array(
		'photo' => array( 'page' => 'https://commons.example/photo', 'by' => 'Fred', 'licence' => 'CC BY 4.0', 'licence_url' => 'https://licence.example', 'path' => 'free-library/authors/15/photo.jpeg' ),
		'bio'   => array( 'page' => 'https://wikipedia.example/person', 'title' => 'Person', 'licence' => 'CC BY-SA 4.0', 'licence_url' => 'https://licence.example/sa', 'mark' => '' ),
	)
);
$known_borrowed            = static function ( bool $member ) use ( $profile_reset, $profile_db, $profile_request, $controller, $borrowing ): array {
	$profile_reset( $profile_db, clone $borrowing );
	$GLOBALS['author_editor']        = false;
	$GLOBALS['author_member_access'] = $member;
	return $controller->get_author( $profile_request( 'canonical-spelling', 'view' ) )->get_data();
};
foreach ( array( 'visitor' => false, 'member' => true ) as $reader => $member ) {
	$answer = $known_borrowed( $member );
	author_assert( 'Fred' === ( $answer['photo_credit']['by'] ?? '' ) && 'CC BY-SA 4.0' === ( $answer['bio_credit']['licence'] ?? '' ) && ! array_key_exists( 'borrowed', $answer ), "A {$reader} is told who made a borrowed photograph and text." );
}
$public_view = $known_read( 'probable', true, true, 'canonical-spelling' )->get_data();
author_assert( array() === $public_view['identifiers'] && ! array_key_exists( 'certainty', $public_view ), 'The page view of an editor is the public one.' );
$edit_view = $known_read( 'probable', true, true, 'former-spelling', 'edit' )->get_data();
author_assert( 'probable' === $edit_view['certainty'] && 'private certainty note' === $edit_view['certainty_note'] && array( 'orcid' => '0000-0002-1825-0097' ) === (array) $edit_view['identifiers'], 'An editor sees certainty, note and identifiers.' );

$GLOBALS['author_public_items'] = array();
$GLOBALS['author_actor_items']  = array();
$hidden = $known_read( 'confirmed', false, false, 'former-spelling' );
$never  = $known_read( 'confirmed', false, false, 'never-was' );
author_assert(
	author_error_is( $hidden, 'rest_author_not_found', 404 ) && $hidden->get_error_message() === $never->get_error_message() && $hidden->get_error_data() === $never->get_error_data() && $hidden->get_error_code() === $never->get_error_code(),
	'An old address of a hidden person answers as one that never existed.'
);
$profile_db->former_address  = null;
$profile_db->identifier_rows = array();

fwrite( STDOUT, 'Author REST boundary regression passed (' . $GLOBALS['author_assertions'] . " assertions).\n" );
