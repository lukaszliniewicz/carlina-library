<?php

declare(strict_types=1);

require_once __DIR__ . '/fixtures/taxonomy/class-free-library-public-cache-completion.php';

define( 'ABSPATH', __DIR__ . '/' );
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

$GLOBALS['taxonomy_rest_assertions']    = 0;
$GLOBALS['taxonomy_rest_routes']        = array();
$GLOBALS['taxonomy_rest_editor']        = false;
$GLOBALS['taxonomy_rest_cache_bumps']   = 0;
$GLOBALS['taxonomy_rest_cache_history'] = array();
$GLOBALS['taxonomy_rest_item_guards']   = array();
$GLOBALS['taxonomy_rest_guard_calls']   = array();
$GLOBALS['taxonomy_rest_guard_items']   = array();

final class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

final class WP_REST_Response {
	public $data;
	public $status;

	public function __construct( $data, $status = 200 ) {
		$this->data   = $data;
		$this->status = (int) $status;
	}
}

final class WP_REST_Server {
	const READABLE  = 'READABLE';
	const CREATABLE = 'CREATABLE';
	const EDITABLE  = 'EDITABLE';
	const DELETABLE = 'DELETABLE';
}

final class Taxonomy_REST_Request implements ArrayAccess {
	private $params;
	/**
	 * Raw JSON representation evidence.
	 *
	 * @var string
	 */
	public $json_body = '';
	/**
	 * Exact content-type port result.
	 *
	 * @var mixed
	 */
	public $json_content_type = false;
	/**
	 * Finite input-acquisition observations.
	 *
	 * @var array
	 */
	public $input_calls = array();
	/**
	 * Optional malformed merged-parameter result for admission checks.
	 *
	 * @var array
	 */
	public $params_result_override = array();

	public function __construct( array $params = array() ) {
		$this->params = $params;
	}

	public function get_params() {
		$this->input_calls[] = 'params';
		return array_key_exists( 'value', $this->params_result_override ) ? $this->params_result_override['value'] : $this->params;
	}

	/**
	 * Return the finite raw JSON metadata port.
	 *
	 * @return string Current raw body evidence.
	 */
	public function get_body() {
		$this->input_calls[] = 'body';
		return $this->json_body;
	}

	/**
	 * Return the exact content-type predicate result.
	 *
	 * @return mixed Native content-type result or synthetic malformed value.
	 */
	public function is_json_content_type() {
		$this->input_calls[] = 'content_type';
		return $this->json_content_type;
	}

	public function offsetExists( $offset ): bool {
		return array_key_exists( $offset, $this->params );
	}

	public function offsetGet( $offset ): mixed {
		return $this->params[ $offset ] ?? null;
	}

	public function offsetSet( $offset, $value ): void {
		$this->params[ $offset ] = $value;
	}

	public function offsetUnset( $offset ): void {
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

/** Minimal parent type for controller methods using native wpdb declarations. */
class wpdb {}

final class Taxonomy_REST_WPDB extends wpdb {
	public $terms                  = array();
	public $items                  = array();
	public $relationships          = array();
	public $collection_term_references = array();
	public $images                 = array();
	public $read_rows              = array();
	public $read_result            = null;
	public $read_error             = '';
	public $last_result            = array();
	public $read_prepare_result    = null;
	public $read_replace_global_at = '';
	public $prepare_history        = array();
	public $queries                = array();
	public $writes                 = array();
	public $updates                = array();
	public $deletes                = array();
	public $relationship_deletes   = array();
	public $delete_result_history  = array();
	public $insert_id              = 0;
	public $last_args              = array();
	public $last_error             = '';
	public $last_prepared_query    = '';
	public $prepared_queries       = array();
	public $get_var_failure_queue  = array();
	public $get_var_history        = array();
	public $insert_results         = array();
	public $update_results         = array();
	/** One bounded write/proof fault for the shared create/update fixture matrix.
	 *
	 * @var array<string, mixed>
	 */
	public $term_write_controls = array();
	/** DML, proof-query and diagnostic observations for the bounded write fixture.
	 *
	 * @var array<string, mixed>
	 */
	public $term_write_observations    = array();
	public $connection_id_value        = 41001;
	public $connection_generation      = 1;
	public $connection_reads           = array();
	public $in_transaction             = false;
	public $transaction_generation     = 0;
	public $savepoints                 = array();
	public $savepoint_history          = array();
	public $transaction_controls       = array();
	public $suppression_history        = array();
	public $suppress_errors_state      = false;
	public $control_result_overrides   = array();
	public $control_execute_overrides  = array();
	public $control_throws             = array();
	public $owned_savepoint_result     = null;
	public $owned_savepoint_result_set = false;
	public $owned_savepoint_executes   = false;
	public $owned_savepoint_throws     = false;
	public $unknown_transaction_state  = false;
	public $diagnostic_code            = 1305;
	public $lock_result                = null;
	public $lock_result_set            = false;
	public $lock_error                 = '';
	public $related_result             = null;
	public $related_result_set         = false;
	public $related_error              = '';
	public $delete_error               = '';
	public $delete_error_set           = false;
	public $throw_methods              = array();
	public $fail_start                 = false;
	public $fail_lock                  = false;
	public $fail_related               = false;
	public $fail_relationship_delete   = false;
	public $relationship_delete_result = null;
	public $fail_term_delete           = false;
	public $term_delete_result         = null;
	public $fail_commit                = false;
	/**
	 * Whether the fake edit preflight should fail.
	 *
	 * @var bool
	 */
	public $fail_edit_preflight = false;
	/**
	 * Captured fake transaction state.
	 *
	 * @var array|null
	 */
	private $transaction_snapshot;
	/**
	 * Pending synthetic transaction diagnostic code.
	 *
	 * @var int
	 */
	private $pending_diagnostic_code = 1305;

	/**
	 * Exact category table engine metadata.
	 *
	 * @var mixed
	 */
	public $category_engine = 'InnoDB';
	/**
	 * Exact native autocommit metadata.
	 *
	 * @var mixed
	 */
	public $category_autocommit = 1;
	/**
	 * One-shot category boundary callbacks.
	 *
	 * @var array
	 */
	public $category_hooks = array();
	/**
	 * Category primary identities locked in order.
	 *
	 * @var array
	 */
	public $category_locks = array();
	/**
	 * Assigned native identity override for orphan tests.
	 *
	 * @var int|null
	 */
	public $category_assigned_id = null;
	/**
	 * Native locking query acknowledgment override.
	 *
	 * @var mixed
	 */
	public $category_lock_ack = null;


	/** Reset database, transaction, fault and result state for one isolated case. */
	public function reset() {
		$this->terms                      = array();
		$this->items                      = array();
		$this->relationships              = array();
		$this->collection_term_references = array();
		$this->images                     = array();
		$this->read_rows                  = array();
		$this->read_result                = null;
		$this->read_error                 = '';
		$this->last_result                = array();
		$this->read_prepare_result        = null;
		$this->read_replace_global_at     = '';
		$this->prepare_history            = array();
		$this->queries                    = array();
		$this->writes                     = array();
		$this->updates                    = array();
		$this->deletes                    = array();
		$this->relationship_deletes       = array();
		$this->delete_result_history      = array();
		$this->insert_id                  = 0;
		$this->last_args                  = array();
		$this->last_error                 = '';
		$this->last_prepared_query        = '';
		$this->prepared_queries           = array();
		$this->get_var_failure_queue      = array();
		$this->get_var_history            = array();
		$this->insert_results             = array();
		$this->update_results             = array();
		$this->term_write_controls        = array();
		$this->term_write_observations    = array();
		$this->connection_id_value        = 41001;
		$this->connection_generation      = 1;
		$this->connection_reads           = array();
		$this->in_transaction             = false;
		$this->transaction_generation     = 0;
		$this->savepoints                 = array();
		$this->savepoint_history          = array();
		$this->transaction_controls       = array();
		$this->suppression_history        = array();
		$this->suppress_errors_state      = false;
		$this->control_result_overrides   = array();
		$this->control_execute_overrides  = array();
		$this->control_throws             = array();
		$this->owned_savepoint_result     = null;
		$this->owned_savepoint_result_set = false;
		$this->owned_savepoint_executes   = false;
		$this->owned_savepoint_throws     = false;
		$this->unknown_transaction_state  = false;
		$this->diagnostic_code            = 1305;
		$this->lock_result                = null;
		$this->lock_result_set            = false;
		$this->lock_error                 = '';
		$this->related_result             = null;
		$this->related_result_set         = false;
		$this->related_error              = '';
		$this->delete_error               = '';
		$this->delete_error_set           = false;
		$this->throw_methods              = array();
		$this->fail_start                 = false;
		$this->fail_lock                  = false;
		$this->fail_related               = false;
		$this->fail_relationship_delete   = false;
		$this->relationship_delete_result = null;
		$this->fail_term_delete           = false;
		$this->term_delete_result         = null;
		$this->fail_commit                = false;
		$this->fail_edit_preflight        = false;
		$this->transaction_snapshot       = null;
		$this->pending_diagnostic_code    = 1305;

		$this->category_engine      = 'InnoDB';
		$this->category_autocommit  = 1;
		$this->category_hooks       = array();
		$this->category_locks       = array();
		$this->category_assigned_id = null;
		$this->category_lock_ack    = null;
	}

	/**
	 * Execute one category-specific fault once at its native boundary.
	 *
	 * @param string $stage Native callback boundary.
	 */
	private function category_hook( $stage ) {
		if ( isset( $this->category_hooks[ $stage ] ) ) {
			$hook = $this->category_hooks[ $stage ];
			unset( $this->category_hooks[ $stage ] );
			$hook( $this );
		}
	}

	/**
	 * Toggle native error suppression and return its previous setting.
	 *
	 * @param bool $suppress Whether error suppression should be enabled.
	 */
	public function suppress_errors( $suppress = true ) {
		$previous                    = $this->suppress_errors_state;
		$this->suppress_errors_state = (bool) $suppress;
		$this->suppression_history[] = array( (bool) $suppress, $previous );
		return $previous;
	}

	/**
	 * Consume a scheduled failure for one native method call.
	 *
	 * @param string $method Native method name to check.
	 * @throws RuntimeException When the method has a queued synthetic failure.
	 */
	private function throw_if_requested( $method ) {
		$index = array_search( $method, $this->throw_methods, true );
		if ( false !== $index ) {
			array_splice( $this->throw_methods, $index, 1 );
			throw new RuntimeException( 'Synthetic database method failure.' );
		}
	}

	/**
	 * Replace the global driver at one selected public taxonomy-read boundary.
	 *
	 * @param string $stage Public read stage that triggers the replacement.
	 */
	private function replace_global_for_public_read( $stage ) {
		if ( $this->read_replace_global_at !== $stage ) {
			return;
		}

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate replacement of the captured database driver in the controlled fixture.
		$GLOBALS['wpdb'] = new Taxonomy_REST_WPDB();
	}

	/** Identify the post-write identity/value proof SELECT.
	 *
	 * @param string $query Prepared or unprepared SQL query.
	 * @return bool Whether the query reads the identity/value proof.
	 */
	private function is_term_write_confirmation_query( $query ) {
		return 0 === strpos( ltrim( (string) $query ), 'SELECT `term_id`, `taxonomy`' );
	}

	/** Replace the global database at a selected write or proof stage.
	 *
	 * @param string $stage Native write/proof stage to replace.
	 */
	private function replace_global_for_term_write( $stage ) {
		if ( ( $this->term_write_controls['replace_global_at'] ?? '' ) !== $stage || ! isset( $this->term_write_controls['replacement'] ) ) {
			return;
		}

		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate a global wpdb rebind at one controlled write boundary.
		$GLOBALS['wpdb'] = $this->term_write_controls['replacement'];
	}

	/** Apply one configured diagnostic after a write/proof operation.
	 *
	 * @param string $stage Diagnostic control prefix.
	 */
	private function apply_term_write_diagnostic( $stage ) {
		$missing_key = $stage . '_error_missing';
		$error_key   = $stage . '_error';
		if ( ! empty( $this->term_write_controls[ $missing_key ] ) ) {
			unset( $this->last_error );
		} elseif ( array_key_exists( $error_key, $this->term_write_controls ) ) {
			$this->last_error = $this->term_write_controls[ $error_key ];
		}
	}

	/** Capture diagnostic presence and its exact raw value.
	 *
	 * @return array{present:bool,value:mixed} The captured native diagnostic state.
	 */
	private function term_write_diagnostic_snapshot() {
		$fields  = get_object_vars( $this );
		$present = array_key_exists( 'last_error', $fields );
		return array(
			'present' => $present,
			'value'   => $present ? $fields['last_error'] : null,
		);
	}

	/** Snapshot native proof rows without retaining mutable object references.
	 *
	 * @param mixed $result Native proof result to snapshot.
	 * @return mixed Array values with object rows represented by class and properties.
	 */
	public function term_write_result_snapshot( $result ) {
		if ( ! is_array( $result ) ) {
			return $result;
		}

		$snapshot = array();
		foreach ( $result as $key => $row ) {
			$snapshot[ $key ] = is_object( $row )
				? array(
					'class'      => get_class( $row ),
					'properties' => get_object_vars( $row ),
				)
				: $row;
		}

		return $snapshot;
	}

	/** Record and complete one controlled fake write boundary.
	 *
	 * @param string $stage Native insert/update method.
	 */
	private function finish_term_write( $stage ) {
		$this->apply_term_write_diagnostic( 'dml' );
		$this->term_write_observations['dml_error_after'][] = $this->term_write_diagnostic_snapshot();
		$this->term_write_observations['terms_after_dml']   = $this->terms;
		$this->replace_global_for_term_write( $stage );
		$this->category_hook( $stage );
	}

	/** Project stored term data into the selected write-proof row.
	 *
	 * @param array $query_details Captured SQL template and arguments.
	 * @return array<int, stdClass> The fake native last_result rows.
	 */
	private function term_write_confirmation_rows( $query_details ) {
		if ( ! preg_match( '/^SELECT\s+(.+?)\s+FROM\s/is', $query_details['template'], $matches ) ) {
			return array();
		}

		$term_id = (int) ( $query_details['args'][ substr_count( $query_details['template'], '%i' ) ] ?? 0 );
		$term    = $this->terms[ $term_id ] ?? null;
		if ( ! is_array( $term ) ) {
			return array();
		}

		$row = array();
		foreach ( explode( ',', $matches[1] ) as $field ) {
			$field = trim( str_replace( '`', '', $field ) );
			if ( array_key_exists( $field, $term ) ) {
				$row[ $field ] = $term[ $field ];
			}
		}

		return array( (object) $row );
	}

	/**
	 * Record a transaction-control query with its exact returned value.
	 *
	 * @param string $query Transaction-control SQL.
	 * @param mixed  $result The exact fake driver result.
	 */
	private function record_control( $query, $result ) {
		$this->transaction_controls[] = array(
			'query'  => $query,
			'result' => $result,
		);
		return $result;
	}

	/** Save the fake database rows and mark a new transaction generation active. */
	private function begin_transaction() {
		$this->transaction_snapshot = array(
			'terms'         => $this->terms,
			'relationships' => $this->relationships,
			'items'         => $this->items,
			'images'        => $this->images,
		);
		++$this->transaction_generation;
		$this->in_transaction = true;
		$this->savepoints     = array();
	}

	/**
	 * End a transaction, restoring its row snapshot only for a rollback.
	 *
	 * @param bool $rollback Whether to restore the saved row snapshot.
	 */
	private function finish_transaction( $rollback ) {
		if ( $rollback && $this->in_transaction && is_array( $this->transaction_snapshot ) ) {
			$this->terms         = $this->transaction_snapshot['terms'];
			$this->relationships = $this->transaction_snapshot['relationships'];
			$this->items         = $this->transaction_snapshot['items'];
			$this->images        = $this->transaction_snapshot['images'];
		}
		$this->in_transaction       = false;
		$this->transaction_snapshot = null;
		$this->savepoints           = array();
	}

	/**
	 * Start a caller-owned transaction with a witness savepoint for refusal tests.
	 *
	 * @param string $witness Caller-owned savepoint name.
	 */
	public function start_caller_transaction( $witness ) {
		$this->query( 'START TRANSACTION' );
		$this->query( 'SAVEPOINT ' . $witness );
	}

	/**
	 * Simulate reconnecting this wpdb object to a successor native session.
	 *
	 * @param int|string $connection_id Native connection identifier.
	 */
	public function reconnect( $connection_id ) {
		$this->connection_id_value = $connection_id;
		++$this->connection_generation;
		$this->in_transaction       = false;
		$this->transaction_snapshot = null;
		$this->savepoints           = array();
		$this->last_error           = '';
	}

	/**
	 * Retrieve the bindings for one prepared query, optionally consuming them.
	 *
	 * @param string $query Prepared SQL query.
	 * @param bool   $consume Whether to mark the captured binding as consumed.
	 */
	private function prepared_query_details( $query, $consume = false ) {
		if ( isset( $this->prepared_queries[ $query ] ) ) {
			foreach ( $this->prepared_queries[ $query ] as $index => $details ) {
				if ( ! $details['consumed'] ) {
					if ( $consume ) {
						$this->prepared_queries[ $query ][ $index ]['consumed'] = true;
					}
					return $details;
				}
			}
		}
		return array(
			'template' => (string) $query,
			'args'     => array(),
			'consumed' => true,
		);
	}

	/**
	 * Read term ID and taxonomy from the locked term query's captured bindings.
	 *
	 * @param array $query_details Captured SQL template and arguments.
	 */
	private function term_lock_arguments( $query_details ) {
		$offset = substr_count( $query_details['template'], '%i' );
		return array(
			(int) ( $query_details['args'][ $offset ] ?? 0 ),
			(string) ( $query_details['args'][ $offset + 1 ] ?? '' ),
		);
	}

	/**
	 * Read the term ID from the related-item query's captured bindings.
	 *
	 * @param array $query_details Captured SQL template and arguments.
	 */
	private function related_term_id( $query_details ) {
		return (int) ( $query_details['args'][ substr_count( $query_details['template'], '%i' ) ] ?? 0 );
	}

	/**
	 * Extract a savepoint name while preserving its SQL identifier spelling.
	 *
	 * @param string $query Savepoint-related SQL query.
	 */
	private function savepoint_name( $query ) {
		if ( preg_match( '/^SAVEPOINT `?([A-Za-z][A-Za-z0-9_]*)`?$/i', trim( $query ), $matches ) ) {
			return $matches[1];
		}
		if ( preg_match( '/^RELEASE SAVEPOINT `?([A-Za-z][A-Za-z0-9_]*)`?$/i', trim( $query ), $matches ) ) {
			return $matches[1];
		}
		return null;
	}

	public function prepare( $query, ...$args ) {
		$this->last_args           = $args;
		$this->last_prepared_query = (string) $query;
		$this->prepare_history[]   = array( (string) $query, $args );
		$is_term_write_query       = $this->is_term_write_confirmation_query( (string) $query );
		if ( $is_term_write_query && ! empty( $this->term_write_controls['enabled'] ) ) {
			$this->term_write_observations['prepare_entry_errors'][] = $this->term_write_diagnostic_snapshot();
			$this->term_write_observations['prepare'][]              = array(
				'query' => (string) $query,
				'args'  => $args,
			);
			if ( ! empty( $this->term_write_controls['throw_prepare'] ) ) {
				throw new RuntimeException( 'Synthetic taxonomy write-proof prepare failure.' );
			}
		}
		$this->throw_if_requested( 'prepare' );
		$identifier_index = 0;
		$prepared         = preg_replace_callback(
			'/%i/',
			function () use ( &$identifier_index, $args ) {
				$identifier = (string) ( $args[ $identifier_index ] ?? '' );
				$identifier_index++;
				return '`' . str_replace( '`', '``', $identifier ) . '`';
			},
			(string) $query
		);
		if ( false !== strpos( (string) $query, 'SELECT t.term_id as id' ) && null !== $this->read_prepare_result ) {
			$this->replace_global_for_public_read( 'prepare' );
			return $this->read_prepare_result;
		}
		if ( $is_term_write_query && ! empty( $this->term_write_controls['enabled'] ) && array_key_exists( 'prepare_result', $this->term_write_controls ) ) {
			$this->apply_term_write_diagnostic( 'prepare' );
			$this->term_write_observations['prepare_error_after'][] = $this->term_write_diagnostic_snapshot();
			$this->replace_global_for_term_write( 'prepare' );
			return $this->term_write_controls['prepare_result'];
		}
		$this->prepared_queries[ $prepared ][] = array(
			'template' => (string) $query,
			'args'     => $args,
			'consumed' => false,
		);
		if ( $is_term_write_query && ! empty( $this->term_write_controls['enabled'] ) ) {
			$this->apply_term_write_diagnostic( 'prepare' );
			$this->term_write_observations['prepare_error_after'][] = $this->term_write_diagnostic_snapshot();
			$this->replace_global_for_term_write( 'prepare' );
		}
		$this->replace_global_for_public_read( 'prepare' );
		return $prepared;
	}

	public function query( $query ) {
		$query               = (string) $query;
		$this->queries[]     = $query;
		$is_term_write_query = $this->is_term_write_confirmation_query( $query );
		if ( $is_term_write_query && ! empty( $this->term_write_controls['enabled'] ) ) {
			$this->term_write_observations['query_entry_errors'][] = $this->term_write_diagnostic_snapshot();
		}
		$this->last_error = '';
		if ( $is_term_write_query ) {
			$query_details                            = $this->prepared_query_details( $query, true );
			$this->term_write_observations['query'][] = array(
				'query'    => $query,
				'template' => $query_details['template'],
				'args'     => $query_details['args'],
			);
		}
		$this->throw_if_requested( 'query' );
		if ( $is_term_write_query ) {
			$this->last_result = array_key_exists( 'last_result', $this->term_write_controls )
				? $this->term_write_controls['last_result']
				: $this->term_write_confirmation_rows( $query_details );
			if ( ! empty( $this->term_write_controls['duplicate_row'] ) && isset( $this->last_result[0] ) && is_object( $this->last_result[0] ) ) {
				$this->last_result[] = clone $this->last_result[0];
			}
			if ( isset( $this->term_write_controls['omit_field'] ) && isset( $this->last_result[0] ) && is_object( $this->last_result[0] ) ) {
				unset( $this->last_result[0]->{$this->term_write_controls['omit_field']} );
			}
			if ( isset( $this->term_write_controls['wrong_field'] ) && isset( $this->last_result[0] ) && is_object( $this->last_result[0] ) ) {
				$field                          = $this->term_write_controls['wrong_field'];
				$this->last_result[0]->{$field} = '__mismatched fixture value__';
			}
			$this->apply_term_write_diagnostic( 'query' );
			$this->term_write_observations['last_result_snapshot'] = $this->term_write_result_snapshot( $this->last_result );
			$this->term_write_observations['query_error_after']    = $this->term_write_diagnostic_snapshot();
			$this->term_write_observations['terms_after_query']    = $this->terms;
			$result = array_key_exists( 'query_result', $this->term_write_controls ) ? $this->term_write_controls['query_result'] : 1;
			$this->replace_global_for_term_write( 'query' );
			$this->category_hook( 'proof' );
			return $result;
		}
		if ( str_starts_with( $query, 'SELECT t.term_id as id' ) ) {
			$this->last_result = $this->read_rows;
			$this->last_error  = $this->read_error;
			$result            = null !== $this->read_result
				? $this->read_result
				: ( is_array( $this->read_rows ) ? count( $this->read_rows ) : false );
			$this->replace_global_for_public_read( 'query' );
			return $result;
		}

		if ( str_starts_with( $query, 'SELECT term_id, taxonomy, parent FROM ' ) ) {
			$query_details          = $this->prepared_query_details( $query, true );
			$id                     = (int) $query_details['args'][1];
			$this->category_locks[] = $id;
			$this->category_hook( 'lock' );
			if ( $this->fail_lock ) {
				$this->last_error = 'forced category lock failure';
				return false;
			}
			$term              = $this->terms[ $id ] ?? null;
			$this->last_result = null === $term ? array() : array( (object) array_intersect_key( $term, array_flip( array( 'term_id', 'taxonomy', 'parent' ) ) ) );
			$this->category_hook( 'lock_result' );
			return $this->category_lock_ack ?? count( $this->last_result );
		}

		$normalized = strtoupper( trim( $query ) );
		if ( 'START TRANSACTION' === $normalized ) {
			if ( in_array( $normalized, $this->control_throws, true ) ) {
				throw new RuntimeException( 'Synthetic transaction control failure.' );
			}
			if ( $this->fail_start ) {
				$this->last_error = 'forced transaction start failure';
				return $this->record_control( $normalized, false );
			}
			$result  = $this->control_result_overrides[ $normalized ] ?? 0;
			$execute = $this->control_execute_overrides[ $normalized ] ?? ( false !== $result );
			if ( $execute ) {
				$this->begin_transaction();
			}
			if ( false === $result ) {
				$this->last_error = 'forced transaction start failure';
			}
			return $this->record_control( $normalized, $result );
		}

		if ( 0 === strpos( $normalized, 'COMMIT' ) ) {
			$this->category_hook( 'commit' );
			if ( in_array( $normalized, $this->control_throws, true ) ) {
				throw new RuntimeException( 'Synthetic transaction control failure.' );
			}
			if ( $this->fail_commit ) {
				$this->last_error = 'forced transaction commit failure';
				return $this->record_control( $normalized, false );
			}
			$result  = $this->control_result_overrides[ $normalized ] ?? 0;
			$execute = $this->control_execute_overrides[ $normalized ] ?? ( false !== $result );
			if ( $execute ) {
				$this->finish_transaction( false );
			}
			$this->category_hook( 'after_commit' );
			if ( false === $result ) {
				$this->last_error = 'forced transaction commit failure';
			}
			return $this->record_control( $normalized, $result );
		}

		if ( 0 === strpos( $normalized, 'ROLLBACK' ) ) {
			if ( in_array( $normalized, $this->control_throws, true ) ) {
				throw new RuntimeException( 'Synthetic transaction control failure.' );
			}
			$result  = $this->control_result_overrides[ $normalized ] ?? 0;
			$execute = $this->control_execute_overrides[ $normalized ] ?? ( false !== $result );
			if ( $execute ) {
				$this->finish_transaction( true );
			}
			if ( false === $result ) {
				$this->last_error = 'forced transaction rollback failure';
			}
			return $this->record_control( $normalized, $result );
		}

		if ( 0 === strpos( $normalized, 'SAVEPOINT ' ) ) {
			$name         = $this->savepoint_name( $query );
			$shared_probe = is_string( $name ) && 0 === strpos( strtoupper( $name ), 'FREE_LIBRARY_COMMAND_GUARD_' );
			$owned_marker = $this->in_transaction && ! $shared_probe && null !== $name;
			if ( $owned_marker && $this->owned_savepoint_throws ) {
				$this->owned_savepoint_throws = false;
				throw new RuntimeException( 'Synthetic savepoint failure.' );
			}
			if ( $owned_marker && $this->owned_savepoint_result_set ) {
				$result = $this->owned_savepoint_result;
				if ( $this->owned_savepoint_executes ) {
					$this->savepoints[ $name ] = $this->transaction_generation;
				}
				if ( false === $result ) {
					$this->last_error = 'forced owned savepoint failure';
				}
				$this->savepoint_history[] = array(
					'action'     => 'save',
					'name'       => $name,
					'generation' => $this->transaction_generation,
					'result'     => $result,
				);
				return $result;
			}
			if ( $this->in_transaction && is_string( $name ) ) {
				$this->savepoints[ $name ] = $this->transaction_generation;
			}
			$this->savepoint_history[] = array(
				'action'     => 'save',
				'name'       => $name,
				'generation' => $this->transaction_generation,
				'result'     => 0,
			);
			return 0;
		}

		if ( 0 === strpos( $normalized, 'RELEASE SAVEPOINT ' ) ) {
			$name = $this->savepoint_name( $query );
			if ( $this->in_transaction && is_string( $name ) && isset( $this->savepoints[ $name ] ) ) {
				unset( $this->savepoints[ $name ] );
				$this->savepoint_history[] = array(
					'action'     => 'release',
					'name'       => $name,
					'generation' => $this->transaction_generation,
					'result'     => 0,
				);
				return 0;
			}
			$this->last_error              = 'SAVEPOINT does not exist';
			$this->pending_diagnostic_code = 1305;
			$this->savepoint_history[]     = array(
				'action'     => 'release',
				'name'       => $name,
				'generation' => $this->transaction_generation,
				'result'     => false,
			);
			return false;
		}

		return 0;
	}

	public function get_var( $query ) {
		$query            = (string) $query;
		$query_details    = $this->prepared_query_details( $query, true );
		$query_template   = $query_details['template'];
		$query_args       = $query_details['args'];
		$this->queries[]  = $query;
		$this->last_error = '';
		$this->throw_if_requested( 'get_var' );
		if ( 'SELECT @@SESSION.autocommit' === $query_template ) {
			return $this->category_autocommit;
		}
		if ( 'SELECT ENGINE FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = %s' === $query_template ) {
			return $this->category_engine;
		}
		$this->get_var_history[] = array(
			'query' => $query_template,
			'args'  => $query_args,
		);

		if ( false !== strpos( strtoupper( $query ), 'CONNECTION_ID()' ) ) {
			$this->connection_reads[] = array(
				'query' => $query,
				'value' => $this->connection_id_value,
			);
			return $this->connection_id_value;
		}

		if ( ! empty( $this->get_var_failure_queue ) ) {
			$forced_error = array_shift( $this->get_var_failure_queue );
			if ( null !== $forced_error ) {
				$this->last_error = (string) $forced_error;
				return null;
			}
		}

		$taxonomy_scalar_templates = array(
			'SELECT logical_archetype FROM %i WHERE term_id = %d',
			'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s',
			'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s',
			'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s AND term_id != %d',
			'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d',
			'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1',
		);
		$taxonomy_scalar_query     = in_array( $query_template, $taxonomy_scalar_templates, true );
		$taxonomy_scalar_args      = array_slice( $query_args, $taxonomy_scalar_query ? 1 : 0 );

		if ( $this->fail_edit_preflight && 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s' === $query_template ) {
			$this->last_error = 'forced edit preflight failure';
			return null;
		}

		if ( 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s' === $query_template ) {
			$term_id  = (int) ( $taxonomy_scalar_args[0] ?? 0 );
			$taxonomy = (string) ( $taxonomy_scalar_args[1] ?? '' );
			return isset( $this->terms[ $term_id ] ) && $taxonomy === $this->terms[ $term_id ]['taxonomy'] ? $term_id : null;
		}

		if ( 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s AND term_id != %d' === $query_template ) {
			$taxonomy    = (string) ( $taxonomy_scalar_args[0] ?? '' );
			$slug        = (string) ( $taxonomy_scalar_args[1] ?? '' );
			$excluded_id = (int) ( $taxonomy_scalar_args[2] ?? 0 );
			foreach ( $this->terms as $term_id => $term ) {
				if ( $term_id !== $excluded_id && $taxonomy === $term['taxonomy'] && $slug === $term['slug'] ) {
					return $term_id;
				}
			}
			return null;
		}

		if ( 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s' === $query_template ) {
			$slug     = (string) ( $taxonomy_scalar_args[0] ?? '' );
			$taxonomy = (string) ( $taxonomy_scalar_args[1] ?? '' );
			foreach ( $this->terms as $term_id => $term ) {
				if ( $taxonomy === $term['taxonomy'] && $slug === $term['slug'] ) {
					return $term_id;
				}
			}
			return null;
		}

		if ( 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d' === $query_template ) {
			$taxonomy = (string) ( $taxonomy_scalar_args[0] ?? '' );
			$name     = (string) ( $taxonomy_scalar_args[1] ?? '' );
			$parent   = (int) ( $taxonomy_scalar_args[2] ?? 0 );
			foreach ( $this->terms as $term_id => $term ) {
				if ( $taxonomy === $term['taxonomy'] && $name === $term['name'] && $parent === (int) $term['parent'] ) {
					return $term_id;
				}
			}
			return null;
		}

		if ( 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1' === $query_template ) {
			$taxonomy = (string) ( $taxonomy_scalar_args[0] ?? '' );
			$name     = (string) ( $taxonomy_scalar_args[1] ?? '' );
			foreach ( $this->terms as $term_id => $term ) {
				if ( $taxonomy === $term['taxonomy'] && $name === $term['name'] ) {
					return $term_id;
				}
			}
		}

		return null;
	}

	public function get_row( $query ) {
		$query            = (string) $query;
		$query_details    = $this->prepared_query_details( $query, true );
		$this->queries[]  = $query;
		$this->last_error = '';
		$this->throw_if_requested( 'get_row' );

		if ( 'SHOW ERRORS LIMIT 1' === strtoupper( trim( $query ) ) ) {
			if ( $this->unknown_transaction_state ) {
				return false;
			}
			return array( 'Code' => $this->pending_diagnostic_code ?? $this->diagnostic_code );
		}

		if ( false !== strpos( strtoupper( $query ), 'CONNECTION_ID()' ) ) {
			$this->connection_reads[] = array(
				'query' => $query,
				'value' => $this->connection_id_value,
			);
			return (object) array( 'connection_id' => $this->connection_id_value );
		}

		if ( $this->fail_lock ) {
			$this->last_error = 'forced term lock failure';
			return null;
		}

		if ( $this->lock_result_set ) {
			$this->last_error = $this->lock_error;
			return $this->lock_result;
		}

		list( $term_id, $taxonomy ) = $this->term_lock_arguments( $query_details );
		if ( isset( $this->terms[ $term_id ] ) && $taxonomy === $this->terms[ $term_id ]['taxonomy'] ) {
			return (object) $this->terms[ $term_id ];
		}
		return null;
	}

	public function get_results( $query ) {
		$query            = (string) $query;
		$query_details    = $this->prepared_query_details( $query, true );
		$this->queries[]  = $query;
		$this->last_error = '';
		$this->throw_if_requested( 'get_results' );
		if ( false !== strpos( $query, 'wp_free_library_collections' ) && false !== strpos( $query, 'term_id' ) ) {
			return $this->collection_term_references;
		}
		if ( false !== strpos( $query, 'INNER JOIN' ) ) {
			if ( $this->fail_related ) {
				$this->last_error = 'forced related item lookup failure';
				return false;
			}
			if ( $this->related_result_set ) {
				$this->last_error = $this->related_error;
				return $this->related_result;
			}
			$term_id = $this->related_term_id( $query_details );
			$items   = array();
			foreach ( $this->relationships as $relationship ) {
				if ( $term_id !== (int) $relationship['term_id'] || ! isset( $this->items[ (int) $relationship['item_id'] ] ) ) {
					continue;
				}
				$items[] = is_object( $this->items[ (int) $relationship['item_id'] ] )
					? $this->items[ (int) $relationship['item_id'] ]
					: (object) $this->items[ (int) $relationship['item_id'] ];
			}
			usort(
				$items,
				static function ( $left, $right ) {
					return (int) ( $left->id ?? 0 ) <=> (int) ( $right->id ?? 0 );
				}
			);
			return $items;
		}
		if ( false !== strpos( $query, 'FROM wp_free_library_terms' ) ) {
			if ( null !== $this->read_result ) {
				if ( '' !== $this->read_error ) {
					$this->last_error = $this->read_error;
				}
				return $this->read_result;
			}
			return $this->read_rows;
		}
		return array();
	}

	public function insert( $table, $data ) {
		$this->writes[]   = array( 'insert', $table, $data );
		$track_term_write = ! empty( $this->term_write_controls['enabled'] );
		if ( $track_term_write ) {
			$this->term_write_observations['dml'][] = array(
				'method'      => 'insert',
				'entry_error' => $this->term_write_diagnostic_snapshot(),
			);
		}
		$this->throw_if_requested( 'insert' );
		$result = empty( $this->insert_results ) ? 1 : array_shift( $this->insert_results );
		if ( false === $result ) {
			$this->last_error = 'forced insert failure with SQL details';
			if ( $track_term_write ) {
				$this->finish_term_write( 'insert' );
			}
			return false;
		}
		if ( 0 === $result ) {
			if ( $track_term_write ) {
				$this->finish_term_write( 'insert' );
			}
			return 0;
		}

		$this->insert_id                 = $this->category_assigned_id ?? ( $this->terms ? max( array_keys( $this->terms ) ) + 1 : 1 );
		$data['term_id']                 = $this->insert_id;
		$this->terms[ $this->insert_id ] = $data;
		if ( $track_term_write && array_key_exists( 'insert_id', $this->term_write_controls ) ) {
			$this->insert_id = $this->term_write_controls['insert_id'];
		}
		if ( $track_term_write ) {
			$this->finish_term_write( 'insert' );
		}
		return $result;
	}

	public function update( $table, $data, $where ) {
		$this->writes[]   = array( 'update', $table, $data, $where );
		$this->updates[]  = array(
			'table' => $table,
			'data'  => $data,
			'where' => $where,
		);
		$track_term_write = ! empty( $this->term_write_controls['enabled'] );
		if ( $track_term_write ) {
			$this->term_write_observations['dml'][] = array(
				'method'      => 'update',
				'entry_error' => $this->term_write_diagnostic_snapshot(),
			);
		}
		$this->throw_if_requested( 'update' );
		$result = empty( $this->update_results ) ? null : array_shift( $this->update_results );
		if ( false === $result ) {
			$this->last_error = 'forced update failure with SQL details';
			if ( $track_term_write ) {
				$this->finish_term_write( 'update' );
			}
			return false;
		}
		if ( 0 === $result ) {
			if ( $track_term_write ) {
				$this->finish_term_write( 'update' );
			}
			return 0;
		}
		foreach ( $this->terms as $term_id => $term ) {
			if ( (int) $term_id !== (int) ( $where['term_id'] ?? 0 ) ) {
				continue;
			}
			if ( isset( $where['taxonomy'] ) && $where['taxonomy'] !== $term['taxonomy'] ) {
				continue;
			}
			$this->terms[ $term_id ] = array_merge( $term, $data );
			if ( $track_term_write ) {
				$this->finish_term_write( 'update' );
			}
			return null === $result ? 1 : $result;
		}
		if ( $track_term_write ) {
			$this->finish_term_write( 'update' );
		}
		return null === $result ? 0 : $result;
	}

	public function delete( $table, $where, $format = null, $where_format = null ) {
		$this->last_error = '';
		$this->writes[]   = array( 'delete', $table, $where, $format, $where_format );
		$this->throw_if_requested( 'delete' );
		$table_name = trim( (string) $table, '`' );
		if ( false !== strpos( $table_name, 'term_relationships' ) ) {
			$this->relationship_deletes[] = $where;
			if ( $this->fail_relationship_delete ) {
				$this->last_error              = 'forced relationship delete failure';
				$this->delete_result_history[] = array(
					'table'  => $table_name,
					'result' => false,
				);
				return false;
			}
			if ( null !== $this->relationship_delete_result ) {
				if ( is_int( $this->relationship_delete_result ) && $this->relationship_delete_result > 0 ) {
					$this->relationships = array_values(
						array_filter(
							$this->relationships,
							static function ( $relationship ) use ( $where ) {
								return (int) $relationship['term_id'] !== (int) ( $where['term_id'] ?? 0 );
							}
						)
					);
				}
				if ( false === $this->relationship_delete_result ) {
					$this->last_error = 'forced relationship delete failure';
				}
				if ( $this->delete_error_set ) {
					$this->last_error = $this->delete_error;
				}
				$this->delete_result_history[] = array(
					'table'  => $table_name,
					'result' => $this->relationship_delete_result,
				);
				return $this->relationship_delete_result;
			}
			$this->relationships = array_values(
				array_filter(
					$this->relationships,
					static function ( $relationship ) use ( $where ) {
						return (int) $relationship['term_id'] !== (int) ( $where['term_id'] ?? 0 );
					}
				)
			);
			if ( $this->delete_error_set ) {
				$this->last_error = $this->delete_error;
			}
			$this->delete_result_history[] = array(
				'table'  => $table_name,
				'result' => 1,
			);
			return 1;
		}

		$this->deletes[] = array(
			'table' => $table,
			'where' => $where,
		);
		if ( $this->fail_term_delete ) {
			$this->last_error              = 'forced term delete failure';
			$this->delete_result_history[] = array(
				'table'  => $table_name,
				'result' => false,
			);
			return false;
		}
		if ( null !== $this->term_delete_result ) {
			if ( 1 === $this->term_delete_result ) {
				foreach ( $this->terms as $term_id => $term ) {
					if ( (int) $term_id !== (int) ( $where['term_id'] ?? 0 ) ) {
						continue;
					}
					if ( isset( $where['taxonomy'] ) && $where['taxonomy'] !== $term['taxonomy'] ) {
						continue;
					}
					unset( $this->terms[ $term_id ] );
					break;
				}
			}
			if ( false === $this->term_delete_result ) {
				$this->last_error = 'forced term delete failure';
			}
			if ( $this->delete_error_set ) {
				$this->last_error = $this->delete_error;
			}
			$this->delete_result_history[] = array(
				'table'  => $table_name,
				'result' => $this->term_delete_result,
			);
			return $this->term_delete_result;
		}
		foreach ( $this->terms as $term_id => $term ) {
			if ( (int) $term_id !== (int) ( $where['term_id'] ?? 0 ) ) {
				continue;
			}
			if ( isset( $where['taxonomy'] ) && $where['taxonomy'] !== $term['taxonomy'] ) {
				continue;
			}
			unset( $this->terms[ $term_id ] );
			if ( $this->delete_error_set ) {
				$this->last_error = $this->delete_error;
			}
			$this->delete_result_history[] = array(
				'table'  => $table_name,
				'result' => 1,
			);
			return 1;
		}
		if ( $this->delete_error_set ) {
			$this->last_error = $this->delete_error;
		}
		$this->delete_result_history[] = array(
			'table'  => $table_name,
			'result' => 0,
		);
		return 0;
	}
}

function register_rest_route( $namespace, $route, $handlers ) {
	foreach ( $handlers as $handler ) {
		$callback                          = is_array( $handler['callback'] ) ? $handler['callback'][1] : $handler['callback'];
		$permission                        = is_array( $handler['permission_callback'] ) ? $handler['permission_callback'][1] : $handler['permission_callback'];
		$GLOBALS['taxonomy_rest_routes'][] = array( $namespace, $route, $handler['methods'], $callback, $permission );
	}
}

function __( $value, $domain = null ) {
	return $value;
}

function _n( $single, $plural, $number, $domain = null ) {
	return 1 === (int) $number ? $single : $plural;
}

function rest_url( $path = '' ) {
	return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' );
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

function free_library_public_cache_enabled() {
	return false;
}

function free_library_is_editor_or_admin() {
	return ! empty( $GLOBALS['taxonomy_rest_editor'] );
}

function get_option( $name, $fallback = false ) {
	return 'free_library_catalogue_visibility' === $name ? ( $GLOBALS['taxonomy_rest_catalogue'] ?? $fallback ) : $fallback;
}

function get_current_user_id() {
	return 0;
}

function free_library_current_user_has_member_access() {
	return ! empty( $GLOBALS['taxonomy_rest_member'] );
}

function free_library_open_collections_sql( $alias ) {
	return "'open collections of {$alias}' <> ''";
}

function free_library_bump_public_cache_version() {
	++$GLOBALS['taxonomy_rest_cache_bumps'];
	$GLOBALS['taxonomy_rest_cache_history'][] = array( count( $GLOBALS['wpdb']->queries ), count( $GLOBALS['wpdb']->writes ) );
}

function free_library_assert_item_library_writable( $item_or_id ) {
	$item_id                                = is_object( $item_or_id ) ? (int) ( $item_or_id->id ?? 0 ) : (int) $item_or_id;
	$GLOBALS['taxonomy_rest_guard_calls'][] = $item_id;
	$GLOBALS['taxonomy_rest_guard_items'][] = $item_or_id;
	$guard                                  = $GLOBALS['taxonomy_rest_item_guards'][ $item_id ] ?? true;
	return $guard instanceof Closure ? $guard( $item_or_id ) : $guard;
}

function free_library_library_owned_discovery_sql( $alias ) {
	return $alias . '.library_owned = 1 AND ' . $alias . '.lms_projection = 0';
}

function free_library_decode_input( $value ) {
	return $value;
}

function wp_unslash( $value ) {
	return $value;
}

function sanitize_text_field( $value ) {
	return trim( strip_tags( (string) $value ) );
}

function sanitize_textarea_field( $value ) {
	return sanitize_text_field( $value );
}

function sanitize_title( $value ) {
	$value = strtolower( sanitize_text_field( $value ) );
	$value = preg_replace( '/[^a-z0-9]+/', '-', $value );
	return trim( (string) $value, '-' );
}

function wp_json_encode( $value ) {
	return json_encode( $value );
}

function taxonomy_rest_assert( $condition, $label ) {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $label . "\n" );
		exit( 1 );
	}
	++$GLOBALS['taxonomy_rest_assertions'];
}

function taxonomy_rest_error_is( $value, $code, $status ) {
	return $value instanceof WP_Error
		&& $code === $value->get_error_code()
		&& $status === (int) ( $value->get_error_data()['status'] ?? 0 );
}

function taxonomy_rest_events() {
	return count( $GLOBALS['wpdb']->queries ) + count( $GLOBALS['wpdb']->writes );
}

function taxonomy_rest_query_entry_matches( $entry, $query, $args, $forbidden_values = array() ) {
	if ( ! is_array( $entry ) || $query !== ( $entry['query'] ?? null ) || $args !== ( $entry['args'] ?? null ) ) {
		return false;
	}

	foreach ( $forbidden_values as $forbidden_value ) {
		if ( false !== strpos( $entry['query'], (string) $forbidden_value ) ) {
			return false;
		}
	}

	return true;
}

function taxonomy_rest_term( $id, $taxonomy, $name, $slug, $type_config = '' ) {
	return array(
		'term_id'           => $id,
		'taxonomy'          => $taxonomy,
		'name'              => $name,
		'slug'              => $slug,
		'description'       => '',
		'parent'            => 0,
		'media_type'        => 'document',
		'allowed_formats'   => '',
		'allowed_roles'     => '',
		'is_subsidiary'     => 0,
		'show_in_catalogue' => 1,
		'logical_archetype' => 'singular',
		'type_config'       => $type_config,
	);
}

function taxonomy_rest_prepare_delete_fixture() {
	$db              = $GLOBALS['taxonomy_rest_primary_db'];
	$GLOBALS['wpdb'] = $db;
	$db->reset();
	$db->terms                              = array( 50 => taxonomy_rest_term( 50, 'type', 'Deletable', 'deletable' ) );
	$db->items                              = array(
		501 => (object) array(
			'id'             => 501,
			'title'          => 'Linked item',
			'status'         => 'draft',
			'library_owned'  => 1,
			'lms_projection' => 0,
			'cover_image_id' => 9501,
		),
		502 => (object) array(
			'id'             => 502,
			'title'          => 'Standalone item',
			'status'         => 'draft',
			'library_owned'  => 1,
			'lms_projection' => 0,
			'cover_image_id' => 9502,
		),
		503 => (object) array(
			'id'             => 503,
			'title'          => 'Third item',
			'status'         => 'draft',
			'library_owned'  => 1,
			'lms_projection' => 0,
			'cover_image_id' => 9503,
		),
	);
	$db->relationships                      = array(
		array(
			'term_id'         => 50,
			'item_id'         => 501,
			'relationship_id' => 1501,
		),
		array(
			'term_id'         => 50,
			'item_id'         => 502,
			'relationship_id' => 1502,
		),
		array(
			'term_id'         => 50,
			'item_id'         => 503,
			'relationship_id' => 1503,
		),
	);
	$db->images                             = array(
		9501 => array(
			'id'      => 9501,
			'item_id' => 501,
			'path'    => 'fixture-image-501.jpg',
		),
		9502 => array(
			'id'      => 9502,
			'item_id' => 502,
			'path'    => 'fixture-image-502.jpg',
		),
		9503 => array(
			'id'      => 9503,
			'item_id' => 503,
			'path'    => 'fixture-image-503.jpg',
		),
	);
	$GLOBALS['taxonomy_rest_item_guards']   = array();
	$GLOBALS['taxonomy_rest_guard_calls']   = array();
	$GLOBALS['taxonomy_rest_guard_items']   = array();
	$GLOBALS['taxonomy_rest_cache_bumps']   = 0;
	$GLOBALS['taxonomy_rest_cache_history'] = array();
	$GLOBALS['taxonomy_rest_editor']        = true;
}

function taxonomy_rest_prepare_bulk_failure_fixture() {
	$db                        = $GLOBALS['wpdb'];
	$db->transaction_controls  = array();
	$db->suppression_history   = array();
	$db->terms                 = array();
	$db->queries               = array();
	$db->writes                = array();
	$db->updates               = array();
	$db->prepare_history       = array();
	$db->get_var_history       = array();
	$db->last_args             = array();
	$db->last_error            = '';
	$db->get_var_failure_queue = array();
	$db->insert_results        = array();
	$db->update_results        = array();
}

/**
 * Return a snapshot of the term and related rows used by delete assertions.
 *
 * @param Taxonomy_REST_WPDB|null $db Database double to inspect, or null for the global.
 */
function taxonomy_rest_delete_fixture_state( $db = null ) {
	$db = $db instanceof Taxonomy_REST_WPDB ? $db : $GLOBALS['wpdb'];
	return array( $db->terms, $db->relationships, $db->items, $db->images );
}

/**
 * Confirm every recorded transaction control returned an allowed native integer.
 *
 * @param Taxonomy_REST_WPDB $db Database double to inspect.
 * @param array              $allowed Allowed integer results.
 */
function taxonomy_rest_transaction_control_results_are_ints( $db, $allowed = array( 0, 1 ) ) {
	foreach ( $db->transaction_controls as $control ) {
		if ( ! in_array( $control['result'], $allowed, true ) ) {
			return false;
		}
	}
	return true;
}

/**
 * Keep the original scalar lookup assertions independent of ownership probes.
 *
 * @param Taxonomy_REST_WPDB $db Current host fixture.
 * @return array Original scalar lookup observations.
 */
function taxonomy_rest_scalar_history( $db ) {
	return array_values( array_filter( $db->get_var_history, static fn( $entry ) => 'SELECT CONNECTION_ID()' !== $entry['query'] ) );
}

/**
 * Retain exact application SELECT counts alongside separate control assertions.
 *
 * @param Taxonomy_REST_WPDB $db Current host fixture.
 * @return array Original application SELECT operations.
 */
function taxonomy_rest_data_queries( $db ) {
	return array_values( array_filter( $db->queries, static fn( $query ) => str_starts_with( $query, 'SELECT ' ) && str_contains( $query, 'FROM ' ) && ! str_contains( $query, 'information_schema' ) ) );
}

/**
 * Return transaction-control SQL in the order the fake driver received it.
 *
 * @param Taxonomy_REST_WPDB $db Database double to inspect.
 */
function taxonomy_rest_transaction_control_queries( $db ) {
	return array_column( $db->transaction_controls, 'query' );
}

$GLOBALS['taxonomy_rest_primary_db'] = new Taxonomy_REST_WPDB();
$GLOBALS['wpdb']                     = $GLOBALS['taxonomy_rest_primary_db'];
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-transaction-state.php';

$idle_probe_db                        = new Taxonomy_REST_WPDB();
$idle_probe_db->suppress_errors_state = true;
$idle_probe                           = Free_Library_Transaction_State::is_active( $idle_probe_db );
$idle_probe_save                      = $idle_probe_db->savepoint_history[0] ?? array();
$idle_probe_release                   = $idle_probe_db->savepoint_history[1] ?? array();
taxonomy_rest_assert(
	false === $idle_probe && array(
		'action'     => 'save',
		'name'       => $idle_probe_save['name'] ?? null,
		'generation' => 0,
		'result'     => 0,
	) === $idle_probe_save && 'release' === ( $idle_probe_release['action'] ?? null ) && ( $idle_probe_save['name'] ?? null ) === ( $idle_probe_release['name'] ?? null ) && preg_match( '/^FREE_LIBRARY_COMMAND_GUARD_[a-f0-9]{32}$/i', (string) ( $idle_probe_save['name'] ?? '' ) ),
	'The shared idle probe must use and release its random safe savepoint before reading the native 1305 diagnostic.'
);
taxonomy_rest_assert(
	array( 'SHOW ERRORS LIMIT 1' ) === array_values(
		array_filter(
			$idle_probe_db->queries,
			static function ( $query ) {
				return 'SHOW ERRORS LIMIT 1' === strtoupper( trim( $query ) );
			}
		)
	) && true === $idle_probe_db->suppress_errors_state && '' === $idle_probe_db->last_error && array() === $idle_probe_db->savepoints,
	'The shared idle probe must retain error suppression, clear diagnostics and leave no savepoint behind.'
);

$active_probe_db = new Taxonomy_REST_WPDB();
$active_probe_db->start_caller_transaction( 'fixture_caller_witness' );
$active_probe_db->suppress_errors_state = true;
$active_probe                           = Free_Library_Transaction_State::is_active( $active_probe_db );
taxonomy_rest_assert( true === $active_probe && array( 'fixture_caller_witness' ) === array_keys( $active_probe_db->savepoints ) && true === $active_probe_db->suppress_errors_state && '' === $active_probe_db->last_error, 'The shared active probe must release only its own random savepoint and preserve the caller witness and suppression setting.' );
$active_probe_db->suppress_errors_state = false;

require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-taxonomies-controller.php';

$controller = new Free_Library_REST_Taxonomies_Controller();
$controller->register_routes();
$expected_routes = array(
	array( 'free-library/v1', '/taxonomies', WP_REST_Server::READABLE, 'get_taxonomies', '__return_true' ),
	array( 'free-library/v1', '/taxonomies/(?P<taxonomy>[\w-]+)/terms', WP_REST_Server::READABLE, 'get_taxonomy_terms', '__return_true' ),
	array( 'free-library/v1', '/taxonomies/(?P<taxonomy>[\w-]+)/terms', WP_REST_Server::CREATABLE, 'create_term', 'check_editor_admin_caps' ),
	array( 'free-library/v1', '/taxonomies/(?P<taxonomy>[\w-]+)/terms/(?P<id>[\d]+)', WP_REST_Server::EDITABLE, 'update_term', 'check_editor_admin_caps' ),
	array( 'free-library/v1', '/taxonomies/(?P<taxonomy>[\w-]+)/terms/(?P<id>[\d]+)', WP_REST_Server::DELETABLE, 'delete_term', 'check_editor_admin_caps' ),
	array( 'free-library/v1', '/taxonomies/(?P<taxonomy>[\w-]+)/bulk-add', WP_REST_Server::CREATABLE, 'bulk_add_terms', 'check_editor_admin_caps' ),
);
taxonomy_rest_assert( $expected_routes === $GLOBALS['taxonomy_rest_routes'], 'Taxonomies must retain their exact six-route surface.' );
taxonomy_rest_assert( false === $controller->check_editor_admin_caps( new Taxonomy_REST_Request() ), 'Taxonomy mutator route permission must deny non-editors.' );

$GLOBALS['wpdb']->read_rows = array(
	(object) array(
		'id'                => 1,
		'name'              => 'Book',
		'slug'              => 'book',
		'description'       => '',
		'parent'            => 0,
		'media_type'        => 'document',
		'allowed_formats'   => 'pdf',
		'allowed_roles'     => '',
		'is_subsidiary'     => 0,
		'show_in_catalogue' => 1,
		'logical_archetype' => 'singular',
		'type_config'       => '{"fields":["isbn"]}',
		'item_count'        => 2,
	),
	(object) array(
		'id'                => 2,
		'name'              => 'Broken config',
		'slug'              => 'broken-config',
		'description'       => null,
		'parent'            => 0,
		'media_type'        => 'document',
		'allowed_formats'   => null,
		'allowed_roles'     => null,
		'is_subsidiary'     => 0,
		'show_in_catalogue' => 1,
		'logical_archetype' => null,
		'type_config'       => '{not-json',
		'item_count'        => 0,
	),
	(object) array(
		'id'                => 3,
		'name'              => 'Numeric zero',
		'slug'              => 'numeric-zero',
		'description'       => '',
		'parent'            => 0,
		'media_type'        => 'document',
		'allowed_formats'   => '',
		'allowed_roles'     => '',
		'is_subsidiary'     => 0,
		'show_in_catalogue' => 1,
		'logical_archetype' => 'singular',
		'type_config'       => '0',
		'item_count'        => 0,
	),
	(object) array(
		'id'                => 4,
		'name'              => 'Z Empty config',
		'slug'              => 'z-empty-config',
		'description'       => '',
		'parent'            => 0,
		'media_type'        => 'document',
		'allowed_formats'   => '',
		'allowed_roles'     => '',
		'is_subsidiary'     => 0,
		'show_in_catalogue' => 1,
		'logical_archetype' => 'singular',
		'type_config'       => '',
		'item_count'        => 0,
	),
	(object) array(
		'id'                => 5,
		'name'              => 'ZZ Null config',
		'slug'              => 'zz-null-config',
		'description'       => '',
		'parent'            => 0,
		'media_type'        => 'document',
		'allowed_formats'   => '',
		'allowed_roles'     => '',
		'is_subsidiary'     => 0,
		'show_in_catalogue' => 1,
		'logical_archetype' => 'singular',
		'type_config'       => null,
		'item_count'        => 0,
	),
	(object) array(
		'id'                => 6,
		'name'              => 'ZZZ Array config',
		'slug'              => 'zzz-array-config',
		'description'       => '',
		'parent'            => 0,
		'media_type'        => 'document',
		'allowed_formats'   => '',
		'allowed_roles'     => '',
		'is_subsidiary'     => 0,
		'show_in_catalogue' => 1,
		'logical_archetype' => 'singular',
		'type_config'       => '["alpha",2]',
		'item_count'        => 0,
	),
	(object) array(
		'id'                => 7,
		'name'              => 'ZZZZ Scalar config',
		'slug'              => 'zzzz-scalar-config',
		'description'       => '',
		'parent'            => 0,
		'media_type'        => 'document',
		'allowed_formats'   => '',
		'allowed_roles'     => '',
		'is_subsidiary'     => 0,
		'show_in_catalogue' => 1,
		'logical_archetype' => 'singular',
		'type_config'       => 'true',
		'item_count'        => 0,
	),
);

$GLOBALS['wpdb']->read_rows[0]->future_private_locator   = 'taxonomy-private-scalar-canary';
$GLOBALS['wpdb']->read_rows[0]->future_provider_metadata = array( 'private_key' => 'taxonomy-private-nested-canary' );

$GLOBALS['wpdb']->read_rows[2]->id                = '3';
$GLOBALS['wpdb']->read_rows[2]->parent            = '0';
$GLOBALS['wpdb']->read_rows[2]->is_subsidiary     = '0';
$GLOBALS['wpdb']->read_rows[2]->show_in_catalogue = '1';
$GLOBALS['wpdb']->read_rows[2]->item_count        = '0';

$public_term_source_preimages = array_map(
	static function ( $row ) {
		return get_object_vars( $row );
	},
	$GLOBALS['wpdb']->read_rows
);
$public_read_seed_rows        = array_map(
	static function ( $row ) {
		return (object) get_object_vars( $row );
	},
	$GLOBALS['wpdb']->read_rows
);

$public_taxonomies = $controller->get_taxonomies();
taxonomy_rest_assert( $public_taxonomies instanceof WP_REST_Response && 200 === $public_taxonomies->status && 3 === count( $public_taxonomies->data ), 'Public taxonomy discovery must retain its three taxonomy payloads.' );
foreach ( $public_taxonomies->data as $public_taxonomy ) {
	taxonomy_rest_assert( is_array( $public_taxonomy['_links'] ?? null ) && ! array_key_exists( 'self', $public_taxonomy['_links'] ), 'Taxonomy discovery must not advertise an unregistered self route.' );
}
$public_terms      = $controller->get_taxonomy_terms( new Taxonomy_REST_Request( array( 'taxonomy' => 'type' ) ) );
$public_terms_json = $public_terms instanceof WP_REST_Response ? wp_json_encode( $public_terms->data ) : false;
taxonomy_rest_assert(
	$public_terms instanceof WP_REST_Response
		&& isset( $public_terms->data[0] )
		&& is_object( $public_terms->data[0] )
		&& ! property_exists( $public_terms->data[0], 'future_private_locator' )
		&& ! property_exists( $public_terms->data[0], 'future_provider_metadata' )
		&& is_string( $public_terms_json )
		&& '' !== $public_terms_json
		&& false === strpos( $public_terms_json, 'taxonomy-private-scalar-canary' )
		&& false === strpos( $public_terms_json, 'taxonomy-private-nested-canary' ),
	'Public taxonomy results must omit unknown scalar and nested database columns and their private marker values.'
);
taxonomy_rest_assert( $public_terms instanceof WP_REST_Response && $public_terms->data[0]->type_config instanceof stdClass && null === $public_terms->data[1]->type_config, 'Public term reads must decode valid type_config and null invalid JSON.' );
taxonomy_rest_assert( '0' === $public_terms->data[2]->type_config, 'A stored string-zero type_config must remain raw because the taxonomy reader skips empty values.' );
$expected_public_configs = array(
	(object) array( 'fields' => array( 'isbn' ) ),
	null,
	'0',
	'',
	null,
	array( 'alpha', 2 ),
	true,
);
$expected_public_terms   = array();
foreach ( $public_term_source_preimages as $index => $source_term ) {
	$expected_term = $source_term;
	if ( 0 === $index ) {
		unset( $expected_term['future_private_locator'], $expected_term['future_provider_metadata'] );
	}
	$expected_term['type_config'] = $expected_public_configs[ $index ];
	$expected_public_terms[]      = $expected_term;
}
$actual_public_terms = array_map(
	static function ( $term ) {
		return is_object( $term ) ? get_object_vars( $term ) : $term;
	},
	$public_terms->data
);
$actual_source_rows  = array_map(
	static function ( $row ) {
		return get_object_vars( $row );
	},
	$GLOBALS['wpdb']->read_rows
);

$projected_terms_are_detached = count( $public_terms->data ) === count( $GLOBALS['wpdb']->read_rows );
foreach ( $public_terms->data as $index => $projected_term ) {
	if ( ! ( $projected_term instanceof stdClass ) || ! isset( $GLOBALS['wpdb']->read_rows[ $index ] ) || $projected_term === $GLOBALS['wpdb']->read_rows[ $index ] ) {
		$projected_terms_are_detached = false;
	}
}
// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Compare values using native JSON type and ordering semantics with strict failure behavior.
$expected_public_terms_json = json_encode( $expected_public_terms, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION );
// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Compare values using native JSON type and ordering semantics with strict failure behavior.
$actual_public_terms_json = json_encode( $actual_public_terms, JSON_THROW_ON_ERROR | JSON_PRESERVE_ZERO_FRACTION );
taxonomy_rest_assert(
	7 === count( $public_terms->data )
		&& $expected_public_terms_json === $actual_public_terms_json
		&& $public_term_source_preimages === $actual_source_rows
		&& $projected_terms_are_detached,
	'Projection retains admitted values and order in separate stdClass rows without changing native source rows.'
);
taxonomy_rest_assert(
	'' === $public_terms->data[3]->type_config
		&& null === $public_terms->data[4]->type_config
		&& array( 'alpha', 2 ) === $public_terms->data[5]->type_config
		&& true === $public_terms->data[6]->type_config,
	'Empty and null configs stay unchanged while nonempty JSON arrays and scalar booleans decode.'
);
taxonomy_rest_assert(
	'3' === $public_terms->data[2]->id
		&& '0' === $public_terms->data[2]->parent
		&& '0' === $public_terms->data[2]->is_subsidiary
		&& '1' === $public_terms->data[2]->show_in_catalogue
		&& '0' === $public_terms->data[2]->item_count,
	'Canonical numeric-string identity, parent, flags and count values remain strings through the public projection.'
);
$read_query = end( $GLOBALS['wpdb']->queries );
taxonomy_rest_assert( false !== strpos( $read_query, 'WHERE t.taxonomy = %s' ), 'Public term reads must retain the taxonomy placeholder in the raw SQL.' );
$read_prepare = end( $GLOBALS['wpdb']->prepare_history );
taxonomy_rest_assert( array( $read_query, array( 'type' ) ) === $read_prepare && array( 'type' ) === $GLOBALS['wpdb']->last_args, 'Public term reads must bind the requested taxonomy as the sole prepared string argument without changing the raw SQL.' );
taxonomy_rest_assert( false !== strpos( $read_query, "i.status = 'publish'" ) && false !== strpos( $read_query, "i.visibility = 'public'" ) && false !== strpos( $read_query, 'i.is_unlisted = 0' ) && false !== strpos( $read_query, "i.access_level IN ('', 'default', 'public')" ), 'Public term counts must retain their visibility and access filters.' );
taxonomy_rest_assert( false !== strpos( $read_query, 'i.library_owned = 1' ) && false !== strpos( $read_query, 'i.lms_projection = 0' ), 'Public term counts must use the library-owned discovery SQL boundary.' );
taxonomy_rest_assert(
	false !== strpos( $read_query, 'LEFT JOIN wp_free_library_term_relationships r ON t.term_id = r.term_id' )
		&& false !== strpos( $read_query, 'LEFT JOIN wp_free_library_items i ON r.item_id = i.id' )
		&& false !== strpos( $read_query, 'GROUP BY t.term_id, t.name, t.slug' )
		&& false !== strpos( $read_query, 'ORDER BY t.name ASC' ),
	'Public term reads must preserve the existing joins, grouping and name ordering.'
);
$GLOBALS['wpdb']->last_error  = 'stale error from an earlier query';
$GLOBALS['wpdb']->read_rows   = array();
$GLOBALS['wpdb']->read_result = 0;
$empty_terms                  = $controller->get_taxonomy_terms( new Taxonomy_REST_Request( array( 'taxonomy' => 'content_category' ) ) );
taxonomy_rest_assert( $empty_terms instanceof WP_REST_Response && array() === $empty_terms->data && '' === $GLOBALS['wpdb']->last_error, 'A successful empty public taxonomy read must remain a successful empty response after resetting stale database errors.' );
$partial_read_row             = (object) array(
	'id'          => 99,
	'name'        => 'Partial row',
	'type_config' => '{not-json',
);
$GLOBALS['wpdb']->read_rows   = array( $partial_read_row );
$GLOBALS['wpdb']->read_result = 1;
$GLOBALS['wpdb']->read_error  = 'forced taxonomy query failure with SQL details';
$failed_partial_read          = $controller->get_taxonomy_terms( new Taxonomy_REST_Request( array( 'taxonomy' => 'type' ) ) );
taxonomy_rest_assert( taxonomy_rest_error_is( $failed_partial_read, 'db_error', 500 ), 'A taxonomy query returning partial rows with a database error must fail closed with a generic 500.' );
taxonomy_rest_assert( '{not-json' === $partial_read_row->type_config && false === strpos( $failed_partial_read->get_error_message(), 'forced taxonomy query failure' ), 'Failed taxonomy reads must not process partial rows or expose database details.' );
$GLOBALS['wpdb']->read_rows   = array();
$GLOBALS['wpdb']->read_result = 0;
$GLOBALS['wpdb']->read_error  = 'forced empty taxonomy query failure';
$failed_empty_read            = $controller->get_taxonomy_terms( new Taxonomy_REST_Request( array( 'taxonomy' => 'collection_type' ) ) );
taxonomy_rest_assert( taxonomy_rest_error_is( $failed_empty_read, 'db_error', 500 ) && false === strpos( $failed_empty_read->get_error_message(), 'forced empty taxonomy query failure' ), 'An empty database-failure result must not be mistaken for a successful empty taxonomy response.' );
$before_invalid_read_queries = count( $GLOBALS['wpdb']->queries );
$invalid_read                = $controller->get_taxonomy_terms( new Taxonomy_REST_Request( array( 'taxonomy' => 'not-real' ) ) );
taxonomy_rest_assert( taxonomy_rest_error_is( $invalid_read, 'rest_taxonomy_not_found', 404 ) && $before_invalid_read_queries === count( $GLOBALS['wpdb']->queries ), 'Invalid public taxonomy reads must remain 404 before database work.' );
$GLOBALS['wpdb']->read_result = null;
$GLOBALS['wpdb']->read_error  = '';
$GLOBALS['wpdb']->read_rows   = array_map(
	static function ( $row ) {
		return (object) get_object_vars( $row );
	},
	$public_read_seed_rows
);

$public_terms_sql = static function ( $catalogue, $member, $taxonomy = 'type' ) use ( $controller ) {
	$GLOBALS['taxonomy_rest_catalogue'] = $catalogue;
	$GLOBALS['taxonomy_rest_member']    = $member;
	$controller->get_taxonomy_terms( new Taxonomy_REST_Request( array( 'taxonomy' => $taxonomy ) ) );
	unset( $GLOBALS['taxonomy_rest_catalogue'], $GLOBALS['taxonomy_rest_member'] );
	$sql = (string) end( $GLOBALS['wpdb']->queries );
	return array( str_contains( $sql, "access_level IN ('', 'default', 'public')" ), str_contains( $sql, "access_level IN ('public', 'public_view_private_access')" ), str_contains( $sql, 'HAVING COUNT(DISTINCT i.id) > 0' ), str_contains( $sql, 'open collections of c' ) );
};
foreach ( array( 'type', 'collection_type' ) as $public_terms_taxonomy ) {
	taxonomy_rest_assert( array( true, false, false, false ) === $public_terms_sql( 'public', false, $public_terms_taxonomy ) && array( true, false, false, false ) === $public_terms_sql( 'members_only', true, $public_terms_taxonomy ), 'An open catalogue, and a member of a closed one, must be told every name.' );
}
taxonomy_rest_assert( array( false, true, true, false ) === $public_terms_sql( 'members_only', false ), 'A stranger to a closed catalogue must be told only names that stand with a work made public by itself.' );
taxonomy_rest_assert( array( false, true, false, true ) === $public_terms_sql( 'members_only', false, 'collection_type' ), 'A type of collections must be told where a stranger may see such a collection.' );

$public_read_original_db        = $GLOBALS['wpdb'];
$public_read_cache_bumps_before = $GLOBALS['taxonomy_rest_cache_bumps'];
$public_read_fault_cases        = array(
	array( 'ack/false', 'ack', false, '', null ),
	array( 'ack/true', 'ack', true, '', null ),
	array( 'ack/string', 'ack', '5', '', null ),
	array( 'ack/negative', 'ack', -1, '', null ),
	array( 'ack/count-mismatch', 'ack', 4, '', null ),
	array( 'partial-rows/diagnostic', 'partial', null, 'private taxonomy diagnostic', null ),
	array( 'malformed-diagnostic', 'diagnostic', null, array( 'private taxonomy diagnostic' ), null ),
	array( 'rows/sparse', 'rows', 1, '', 'sparse' ),
	array( 'rows/nonarray', 'rows', 1, '', 'nonarray' ),
	array( 'rows/nonstdclass', 'rows', 1, '', 'array-row' ),
	array( 'rows/missing-field', 'rows', 1, '', 'missing-field' ),
	array( 'row/id-boolean', 'row', null, '', array( 'id', true ) ),
	array( 'row/id-zero', 'row', null, '', array( 'id', 0 ) ),
	array( 'row/id-leading-zero', 'row', null, '', array( 'id', '03' ) ),
	array( 'row/parent-float', 'row', null, '', array( 'parent', 0.0 ) ),
	array( 'row/item-count-boolean', 'row', null, '', array( 'item_count', false ) ),
	array( 'row/subsidiary-boolean', 'row', null, '', array( 'is_subsidiary', true ) ),
	array( 'row/catalogue-boolean', 'row', null, '', array( 'show_in_catalogue', false ) ),
	array( 'row/name-integer', 'row', null, '', array( 'name', 17 ) ),
	array( 'row/slug-array', 'row', null, '', array( 'slug', array() ) ),
	array( 'row/media-type-null', 'row', null, '', array( 'media_type', null ) ),
	array( 'row/description-integer', 'row', null, '', array( 'description', 17 ) ),
	array( 'row/formats-integer', 'row', null, '', array( 'allowed_formats', 17 ) ),
	array( 'row/roles-integer', 'row', null, '', array( 'allowed_roles', 17 ) ),
	array( 'row/archetype-integer', 'row', null, '', array( 'logical_archetype', 17 ) ),
	array( 'row/config-integer', 'row', null, '', array( 'type_config', 17 ) ),
	array( 'prepare/false', 'prepare', false, '', null ),
	array( 'prepare/malformed', 'prepare', array(), '', null ),
	array( 'prepare/throw', 'prepare-throw', null, '', null ),
	array( 'prepare/global-swap', 'prepare-swap', null, '', null ),
	array( 'read/throw', 'read-throw', null, '', null ),
	array( 'read/global-swap', 'read-swap', null, '', null ),
);

foreach ( $public_read_fault_cases as [ $label, $kind, $ack, $diagnostic, $row_fault ] ) {
	$fault_db = new Taxonomy_REST_WPDB();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind an isolated fake database for one public-read fault case.
	$GLOBALS['wpdb']       = $fault_db;
	$fault_db->read_rows   = array_map(
		static function ( $row ) {
			return (object) get_object_vars( $row );
		},
		$public_read_seed_rows
	);
	$fault_db->read_result = $ack;
	$fault_db->read_error  = $diagnostic;
	if ( 'partial' === $kind ) {
		$fault_db->read_rows   = array(
			(object) array(
				'id'          => 99,
				'name'        => 'Partial row',
				'type_config' => '{not-json',
			),
		);
		$fault_db->read_result = 1;
	} elseif ( 'rows' === $kind ) {
		if ( 'sparse' === $row_fault ) {
			$fault_db->read_rows   = array( 1 => $fault_db->read_rows[0] );
			$fault_db->read_result = 1;
		} elseif ( 'nonarray' === $row_fault ) {
			$fault_db->read_rows   = 'malformed last_result';
			$fault_db->read_result = 1;
		} elseif ( 'array-row' === $row_fault ) {
			$fault_db->read_rows   = array( get_object_vars( $fault_db->read_rows[0] ) );
			$fault_db->read_result = 1;
		} else {
			$fault_db->read_rows = array( $fault_db->read_rows[0] );
			unset( $fault_db->read_rows[0]->parent );
			$fault_db->read_result = 1;
		}
	} elseif ( 'row' === $kind ) {
		$field                            = $row_fault[0];
		$value                            = $row_fault[1];
		$fault_db->read_rows[0]->{$field} = $value;
	} elseif ( 'prepare' === $kind ) {
		$fault_db->read_prepare_result = $ack;
	} elseif ( 'prepare-throw' === $kind ) {
		$fault_db->throw_methods = array( 'prepare' );
	} elseif ( 'prepare-swap' === $kind ) {
		$fault_db->read_replace_global_at = 'prepare';
	} elseif ( 'read-throw' === $kind ) {
		$fault_db->throw_methods = array( 'query' );
	} elseif ( 'read-swap' === $kind ) {
		$fault_db->read_replace_global_at = 'query';
	}
	if ( is_array( $fault_db->read_rows ) ) {
		$read_row_preimage = array();
		foreach ( $fault_db->read_rows as $index => $row ) {
			$read_row_preimage[ $index ] = is_object( $row ) ? get_object_vars( $row ) : $row;
		}
	} else {
		$read_row_preimage = $fault_db->read_rows;
	}
	$read_failure       = $controller->get_taxonomy_terms( new Taxonomy_REST_Request( array( 'taxonomy' => 'type' ) ) );
	$read_query_count   = count(
		array_filter(
			$fault_db->queries,
			static function ( $query ) {
				return is_string( $query ) && str_starts_with( $query, 'SELECT t.term_id as id' );
			}
		)
	);
	$read_prepare_count = count(
		array_filter(
			$fault_db->prepare_history,
			static function ( $prepared ) {
				return isset( $prepared[0] ) && str_starts_with( $prepared[0], 'SELECT t.term_id as id' );
			}
		)
	);
	$expect_query       = ! in_array( $kind, array( 'prepare', 'prepare-throw', 'prepare-swap' ), true );
	$read_row_postimage = $fault_db->read_rows;
	if ( is_array( $read_row_postimage ) ) {
		foreach ( $read_row_postimage as $index => $row ) {
			$read_row_postimage[ $index ] = is_object( $row ) ? get_object_vars( $row ) : $row;
		}
	}
	$replacement        = $GLOBALS['wpdb'] !== $fault_db ? $GLOBALS['wpdb'] : null;
	$expect_replacement = in_array( $kind, array( 'prepare-swap', 'read-swap' ), true );
	taxonomy_rest_assert(
		taxonomy_rest_error_is( $read_failure, 'db_error', 500 )
			&& false === strpos( $read_failure->get_error_message(), 'private taxonomy diagnostic' )
			&& false === strpos( $read_failure->get_error_message(), 'malformed last_result' ),
		'Public read fault ' . $label . ' returns only the generic database error.'
	);
	taxonomy_rest_assert(
		1 === $read_prepare_count
			&& ( $expect_query ? 1 : 0 ) === $read_query_count
			&& array( 'type' ) === $fault_db->last_args,
		'Public read fault ' . $label . ' prepares once and reads once only when preparation is usable.'
	);
	taxonomy_rest_assert(
		$read_row_preimage === $read_row_postimage
			&& array() === $fault_db->writes
			&& array() === $fault_db->transaction_controls
			&& array() === $fault_db->suppression_history
			&& false === $fault_db->suppress_errors_state
			&& $public_read_cache_bumps_before === $GLOBALS['taxonomy_rest_cache_bumps'],
		'Public read fault ' . $label . ' does not mutate driver rows or invoke writes, transaction controls, suppression or cache effects.'
	);
	taxonomy_rest_assert(
		$expect_replacement === ( null !== $replacement ),
		'Public read fault ' . $label . ' replaces the captured global driver only at its selected point.'
	);
	if ( null !== $replacement ) {
		taxonomy_rest_assert(
			$replacement instanceof Taxonomy_REST_WPDB
				&& array() === $replacement->queries
				&& array() === $replacement->prepare_history
				&& array() === $replacement->writes
				&& array() === $replacement->transaction_controls
				&& array() === $replacement->suppression_history,
			'Public read fault ' . $label . ' leaves a replacement driver untouched.'
		);
	}
}
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original fixture driver after isolated public-read cases.
$GLOBALS['wpdb'] = $public_read_original_db;

$GLOBALS['taxonomy_rest_editor'] = false;
$denied_calls                    = array(
	array(
		'create_term',
		new Taxonomy_REST_Request(
			array(
				'taxonomy'  => 'type',
				'term_name' => 'Denied',
			)
		),
	),
	array(
		'update_term',
		new Taxonomy_REST_Request(
			array(
				'taxonomy'  => 'type',
				'id'        => 1,
				'term_name' => 'Denied',
			)
		),
	),
	array(
		'delete_term',
		new Taxonomy_REST_Request(
			array(
				'taxonomy' => 'type',
				'id'       => 1,
			)
		),
	),
	array(
		'bulk_add_terms',
		new Taxonomy_REST_Request(
			array(
				'taxonomy' => 'content_category',
				'terms'    => array(
					array(
						'name'  => 'Denied',
						'level' => 0,
					),
				),
			)
		),
	),
);
foreach ( $denied_calls as $denied_call ) {
	$before_events = taxonomy_rest_events();
	$before_bumps  = $GLOBALS['taxonomy_rest_cache_bumps'];
	$result        = $controller->{$denied_call[0]}( $denied_call[1] );
	taxonomy_rest_assert( taxonomy_rest_error_is( $result, 'rest_forbidden', 403 ) && $before_events === taxonomy_rest_events() && $before_bumps === $GLOBALS['taxonomy_rest_cache_bumps'], $denied_call[0] . ' must repeat editor authority before database work or cache invalidation.' );
}

$GLOBALS['taxonomy_rest_editor'] = true;
$invalid_create                  = $controller->create_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'not-real',
			'term_name' => 'Invalid',
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $invalid_create, 'invalid_taxonomy', 400 ), 'Mutating an invalid taxonomy must remain a 400 error.' );
$missing_name = $controller->create_term( new Taxonomy_REST_Request( array( 'taxonomy' => 'type' ) ) );
taxonomy_rest_assert( taxonomy_rest_error_is( $missing_name, 'bad_request', 400 ), 'Creating a term without a name must remain a 400 error.' );
$missing_update_name = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 1,
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $missing_update_name, 'bad_request', 400 ), 'Updating a term without a name must remain a 400 error.' );
$missing_term_id = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 0,
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $missing_term_id, 'bad_request', 400 ), 'Deleting without a term ID must remain a 400 error.' );

$before_add_lookup_failure_bumps        = $GLOBALS['taxonomy_rest_cache_bumps'];
$before_add_lookup_failure_writes       = count( $GLOBALS['wpdb']->writes );
$GLOBALS['wpdb']->get_var_failure_queue = array( 'forced add slug lookup failure with SQL details' );
$add_lookup_failure                     = $controller->create_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'term_name' => 'Add Lookup Failure',
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $add_lookup_failure, 'db_error', 500 ) && false === strpos( $add_lookup_failure->get_error_message(), 'SQL details' ) && $before_add_lookup_failure_writes === count( $GLOBALS['wpdb']->writes ) && $before_add_lookup_failure_bumps === $GLOBALS['taxonomy_rest_cache_bumps'], 'An add slug lookup failure must return a generic 500 before insertion or cache invalidation.' );

$GLOBALS['wpdb']->terms[60]             = taxonomy_rest_term( 60, 'type', 'Later Add Lookup Failure', 'later-add-lookup-failure' );
$before_later_add_queries               = count( $GLOBALS['wpdb']->queries );
$before_later_add_failure_bumps         = $GLOBALS['taxonomy_rest_cache_bumps'];
$before_later_add_failure_writes        = count( $GLOBALS['wpdb']->writes );
$GLOBALS['wpdb']->get_var_failure_queue = array( null, 'forced later add slug lookup failure with SQL details' );
$later_add_lookup_failure               = $controller->create_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'term_name' => 'Later Add Lookup Failure',
		)
	)
);
$later_add_queries                      = array_slice( $GLOBALS['wpdb']->get_var_history, -2 );
taxonomy_rest_assert( taxonomy_rest_error_is( $later_add_lookup_failure, 'db_error', 500 ) && false === strpos( $later_add_lookup_failure->get_error_message(), 'SQL details' ) && 2 === count( $later_add_queries ) && array( 'wp_free_library_terms', 'later-add-lookup-failure', 'type' ) === $later_add_queries[0]['args'] && array( 'wp_free_library_terms', 'later-add-lookup-failure-2', 'type' ) === $later_add_queries[1]['args'] && false === strpos( $later_add_queries[0]['query'], 'later-add-lookup-failure' ) && false === strpos( $later_add_queries[1]['query'], 'later-add-lookup-failure-2' ) && $before_later_add_queries + 2 === count( $GLOBALS['wpdb']->queries ) && $before_later_add_failure_writes === count( $GLOBALS['wpdb']->writes ) && $before_later_add_failure_bumps === $GLOBALS['taxonomy_rest_cache_bumps'], 'A later add slug lookup failure must stop suffix probing before insertion while retaining exact prepared arguments and generic privacy.' );
unset( $GLOBALS['wpdb']->terms[60] );

$before_insert_failure_bumps     = $GLOBALS['taxonomy_rest_cache_bumps'];
$before_insert_failure_writes    = count( $GLOBALS['wpdb']->writes );
$GLOBALS['wpdb']->insert_results = array( false );
$insert_failure                  = $controller->create_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'term_name' => 'Insert Failure',
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $insert_failure, 'db_error', 500 ) && false === strpos( $insert_failure->get_error_message(), 'SQL details' ) && $before_insert_failure_writes + 1 === count( $GLOBALS['wpdb']->writes ) && $before_insert_failure_bumps === $GLOBALS['taxonomy_rest_cache_bumps'], 'An add insert failure must return a generic 500 without a cache bump or false success.' );

$created_db                   = $GLOBALS['wpdb'];
$created_writes_before        = count( $created_db->writes );
$created_completions_before   = Free_Library_Public_Cache_Completion::$calls;
$created_cache_bumps_before   = $GLOBALS['taxonomy_rest_cache_bumps'];
$created_cache_history_before = count( $GLOBALS['taxonomy_rest_cache_history'] );

$created = $controller->create_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'           => 'type',
			'term_name'          => 'New Type',
			'term_description'   => 'Description',
			'media_type'         => 'Custom media type',
			'logical_archetype'  => 'Custom archetype',
			'allowed_roles'      => 'editor,subscriber',
			'allowed_formats'    => ' pdf, epub, ,mp3 ',
			'is_subsidiary'      => 1,
			'show_in_catalogue'  => 0,
			'type_config'        => array( 'fields' => array( 'isbn' ) ),
			'unknown_type_field' => 'not written',
		)
	)
);

$created_write_data          = $created_db->writes[ $created_writes_before ][2] ?? null;
$created_expected_write_data = array(
	'taxonomy'          => 'type',
	'name'              => 'New Type',
	'slug'              => 'new-type',
	'description'       => 'Description',
	'parent'            => 0,
	'media_type'        => 'Custom media type',
	'allowed_formats'   => 'pdf,epub,mp3',
	'allowed_roles'     => 'editor,subscriber',
	'is_subsidiary'     => 1,
	'show_in_catalogue' => 0,
	'logical_archetype' => 'Custom archetype',
	'type_config'       => '{"fields":["isbn"]}',
);
taxonomy_rest_assert( $created instanceof WP_REST_Response && 201 === $created->status && 1 === (int) $created->data['id'], 'Valid term creation must retain its 201 response and ID payload.' );
taxonomy_rest_assert( $created_expected_write_data === $created_write_data && ! array_key_exists( 'unknown_type_field', $created_write_data ), 'Current-form type metadata must retain its strings, normalize CSV formats and integer flags, and write only established fields.' );
taxonomy_rest_assert( '{"fields":["isbn"]}' === $GLOBALS['wpdb']->terms[1]['type_config'], 'Valid type_config input must be persisted as JSON.' );
taxonomy_rest_assert(
	Free_Library_Public_Cache_Completion::$calls === $created_completions_before + 1
	&& array( $created_db ) === array_slice( Free_Library_Public_Cache_Completion::$drivers, $created_completions_before )
	&& $GLOBALS['taxonomy_rest_cache_bumps'] === $created_cache_bumps_before + 1
	&& count( $GLOBALS['taxonomy_rest_cache_history'] ) === $created_cache_history_before + 1,
	'A successful current-form type create must attempt checked cache completion once on its captured database owner.'
);

$array_formats_db                   = $GLOBALS['wpdb'];
$array_formats_writes_before        = count( $array_formats_db->writes );
$array_formats_completions_before   = Free_Library_Public_Cache_Completion::$calls;
$array_formats_cache_bumps_before   = $GLOBALS['taxonomy_rest_cache_bumps'];
$array_formats_cache_history_before = count( $GLOBALS['taxonomy_rest_cache_history'] );
$array_formats_created              = $controller->create_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'           => 'type',
			'term_name'          => 'Array Format Type',
			'allowed_formats'    => array(
				'first_format' => ' PDF ',
				'empty_format' => '',
				'last_format'  => ' ePub ',
			),
			'is_subsidiary'      => true,
			'show_in_catalogue'  => '0',
			'unknown_type_field' => 'not written',
		)
	)
);
$array_formats_write_data           = $array_formats_db->writes[ $array_formats_writes_before ][2] ?? null;
$array_formats_expected_write       = array(
	'taxonomy'          => 'type',
	'name'              => 'Array Format Type',
	'slug'              => 'array-format-type',
	'description'       => '',
	'parent'            => 0,
	'media_type'        => 'document',
	'allowed_formats'   => 'PDF,,ePub',
	'allowed_roles'     => '',
	'is_subsidiary'     => 1,
	'show_in_catalogue' => 0,
	'logical_archetype' => 'singular',
);
taxonomy_rest_assert(
	$array_formats_created instanceof WP_REST_Response
	&& 201 === $array_formats_created->status
	&& $array_formats_expected_write === $array_formats_write_data
	&& ! array_key_exists( 'unknown_type_field', $array_formats_write_data ),
	'Array-formatted type metadata must keep associative string keys, sanitize and join values without filtering empties, and preserve omitted defaults.'
);
taxonomy_rest_assert(
	Free_Library_Public_Cache_Completion::$calls === $array_formats_completions_before + 1
	&& array( $array_formats_db ) === array_slice( Free_Library_Public_Cache_Completion::$drivers, $array_formats_completions_before )
	&& $GLOBALS['taxonomy_rest_cache_bumps'] === $array_formats_cache_bumps_before + 1
	&& count( $GLOBALS['taxonomy_rest_cache_history'] ) === $array_formats_cache_history_before + 1,
	'A successful array-format type create must attempt checked cache completion once on its captured database owner.'
);

$zero_created    = $controller->create_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'          => 'type',
			'term_name'         => 'Numeric zero create',
			'media_type'        => null,
			'logical_archetype' => null,
			'allowed_roles'     => null,
			'allowed_formats'   => null,
			'is_subsidiary'     => null,
			'show_in_catalogue' => null,
			'type_config'       => 0,
		)
	)
);
$zero_created_id = (int) $zero_created->data['id'];
taxonomy_rest_assert( $zero_created instanceof WP_REST_Response && 201 === $zero_created->status && ! array_key_exists( 'type_config', $GLOBALS['wpdb']->terms[ $zero_created_id ] ), 'Numeric-zero type_config creation must be omitted by the existing PHP-falsy writer gate.' );
taxonomy_rest_assert(
	'document' === $GLOBALS['wpdb']->terms[ $zero_created_id ]['media_type']
	&& 'singular' === $GLOBALS['wpdb']->terms[ $zero_created_id ]['logical_archetype']
	&& '' === $GLOBALS['wpdb']->terms[ $zero_created_id ]['allowed_roles']
	&& '' === $GLOBALS['wpdb']->terms[ $zero_created_id ]['allowed_formats']
	&& 0 === $GLOBALS['wpdb']->terms[ $zero_created_id ]['is_subsidiary']
	&& 1 === $GLOBALS['wpdb']->terms[ $zero_created_id ]['show_in_catalogue'],
	'Null and omitted optional type fields must retain the existing controller defaults.'
);

$GLOBALS['wpdb']->terms[10] = taxonomy_rest_term( 10, 'type', 'Original', 'original', '{"fields":["title"]}' );
$GLOBALS['wpdb']->terms[11] = taxonomy_rest_term( 11, 'content_category', 'Other taxonomy', 'other-taxonomy' );
$updated                    = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'    => 'type',
			'id'          => 10,
			'term_name'   => 'Updated',
			'type_config' => array( 'fields' => array( 'author' ) ),
		)
	)
);
taxonomy_rest_assert( $updated instanceof WP_REST_Response && 200 === $updated->status && 10 === (int) $updated->data['id'], 'Valid term updates must retain their 200 response and ID payload.' );
taxonomy_rest_assert(
	array(
		'term_id'  => 10,
		'taxonomy' => 'type',
	) === $GLOBALS['wpdb']->updates[0]['where'],
	'Term updates must bind the database where clause to both ID and taxonomy.'
);
taxonomy_rest_assert( 4 === $GLOBALS['taxonomy_rest_cache_bumps'], 'Successful term updates must bump the public cache once.' );

$zero_updated = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'    => 'type',
			'id'          => 10,
			'term_name'   => 'Numeric zero update',
			'type_config' => 0,
		)
	)
);
taxonomy_rest_assert( $zero_updated instanceof WP_REST_Response && 200 === $zero_updated->status && '{"fields":["author"]}' === $GLOBALS['wpdb']->terms[10]['type_config'], 'Numeric-zero type_config updates must omit the field and preserve the existing stored configuration.' );

$before_cross_update_events = taxonomy_rest_events();
$before_cross_update_bumps  = $GLOBALS['taxonomy_rest_cache_bumps'];
$cross_update               = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'id'        => 11,
			'term_name' => 'Wrong route taxonomy',
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $cross_update, 'term_not_found', 404 ), 'Cross-taxonomy updates must return a stable 404.' );
taxonomy_rest_assert( $before_cross_update_bumps === $GLOBALS['taxonomy_rest_cache_bumps'] && $before_cross_update_events + 1 === taxonomy_rest_events() && 2 === count( $GLOBALS['wpdb']->updates ), 'Cross-taxonomy updates must have no write or cache side effect.' );

$before_first_edit_slug_failure_bumps   = $GLOBALS['taxonomy_rest_cache_bumps'];
$before_first_edit_slug_failure_updates = count( $GLOBALS['wpdb']->updates );
$GLOBALS['wpdb']->get_var_failure_queue = array( null, 'forced first edit slug lookup failure with SQL details' );
$first_edit_slug_failure                = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'id'        => 10,
			'term_name' => 'First Edit Slug Failure',
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $first_edit_slug_failure, 'db_error', 500 ) && false === strpos( $first_edit_slug_failure->get_error_message(), 'SQL details' ) && $before_first_edit_slug_failure_updates === count( $GLOBALS['wpdb']->updates ) && $before_first_edit_slug_failure_bumps === $GLOBALS['taxonomy_rest_cache_bumps'], 'An edit first slug lookup failure must preserve the existence proof and stop before update or cache invalidation.' );

$GLOBALS['wpdb']->terms[12]             = taxonomy_rest_term( 12, 'type', 'Later Edit Slug Failure', 'later-edit-slug-failure' );
$before_later_edit_slug_failure_updates = count( $GLOBALS['wpdb']->updates );
$before_later_edit_slug_failure_bumps   = $GLOBALS['taxonomy_rest_cache_bumps'];
$GLOBALS['wpdb']->get_var_failure_queue = array( null, null, 'forced later edit slug lookup failure with SQL details' );
$later_edit_slug_failure                = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'id'        => 10,
			'term_name' => 'Later Edit Slug Failure',
		)
	)
);
$later_edit_queries                     = array_slice( $GLOBALS['wpdb']->get_var_history, -3 );
taxonomy_rest_assert( taxonomy_rest_error_is( $later_edit_slug_failure, 'db_error', 500 ) && false === strpos( $later_edit_slug_failure->get_error_message(), 'SQL details' ) && 3 === count( $later_edit_queries ) && array( 'wp_free_library_terms', 10, 'type' ) === $later_edit_queries[0]['args'] && array( 'wp_free_library_terms', 'type', 'later-edit-slug-failure', 10 ) === $later_edit_queries[1]['args'] && array( 'wp_free_library_terms', 'type', 'later-edit-slug-failure-2', 10 ) === $later_edit_queries[2]['args'] && false === strpos( $later_edit_queries[1]['query'], 'later-edit-slug-failure' ) && false === strpos( $later_edit_queries[2]['query'], 'later-edit-slug-failure-2' ) && $before_later_edit_slug_failure_updates === count( $GLOBALS['wpdb']->updates ) && $before_later_edit_slug_failure_bumps === $GLOBALS['taxonomy_rest_cache_bumps'], 'A later edit slug lookup failure must stop suffix probing before update while retaining exact prepared arguments and generic privacy.' );
unset( $GLOBALS['wpdb']->terms[12] );

$before_update_failure_bumps     = $GLOBALS['taxonomy_rest_cache_bumps'];
$before_update_failure_updates   = count( $GLOBALS['wpdb']->updates );
$GLOBALS['wpdb']->update_results = array( false );
$update_failure                  = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'id'        => 10,
			'term_name' => 'Update Failure',
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $update_failure, 'db_error', 500 ) && false === strpos( $update_failure->get_error_message(), 'SQL details' ) && $before_update_failure_updates + 1 === count( $GLOBALS['wpdb']->updates ) && $before_update_failure_bumps === $GLOBALS['taxonomy_rest_cache_bumps'], 'An edit update failure must return a generic 500 without a cache bump.' );

$write_matrix_original_db        = $GLOBALS['wpdb'];
$write_matrix_cache_bumps        = $GLOBALS['taxonomy_rest_cache_bumps'];
$write_matrix_cache_history      = $GLOBALS['taxonomy_rest_cache_history'];
$taxonomy_write_cases            = array(
	array(
		'label'          => 'create/malformed-boolean-ack',
		'operation'      => 'create',
		'write_result'   => true,
		'proof_prepares' => 0,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'update/malformed-string-ack',
		'operation'      => 'update',
		'write_result'   => '1',
		'proof_prepares' => 0,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'create/noncanonical-insert-id',
		'operation'      => 'create',
		'controls'       => array( 'insert_id' => '01' ),
		'proof_prepares' => 0,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'create/zero-insert-id',
		'operation'      => 'create',
		'controls'       => array( 'insert_id' => 0 ),
		'proof_prepares' => 0,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'create/zero-ack',
		'operation'      => 'create',
		'write_result'   => 0,
		'proof_prepares' => 0,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'create/write-diagnostic-string-zero',
		'operation'      => 'create',
		'controls'       => array( 'dml_error' => '0' ),
		'proof_prepares' => 0,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'update/write-diagnostic-malformed',
		'operation'      => 'update',
		'controls'       => array( 'dml_error' => array( 'private diagnostic' ) ),
		'proof_prepares' => 0,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'update/write-diagnostic-missing',
		'operation'      => 'update',
		'controls'       => array( 'dml_error_missing' => true ),
		'proof_prepares' => 0,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'update/write-throws',
		'operation'      => 'update',
		'throw_method'   => 'update',
		'proof_prepares' => 0,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'create/proof-prepare-false',
		'operation'      => 'create',
		'controls'       => array( 'prepare_result' => false ),
		'proof_prepares' => 1,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'update/proof-prepare-whitespace',
		'operation'      => 'update',
		'controls'       => array( 'prepare_result' => '   ' ),
		'proof_prepares' => 1,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'create/proof-prepare-throws',
		'operation'      => 'create',
		'controls'       => array( 'throw_prepare' => true ),
		'proof_prepares' => 1,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'update/proof-prepare-diagnostic-zero',
		'operation'      => 'update',
		'controls'       => array( 'prepare_error' => '0' ),
		'proof_prepares' => 1,
		'proof_queries'  => 0,
	),
	array(
		'label'          => 'create/proof-prepare-diagnostic-missing',
		'operation'      => 'create',
		'controls'       => array( 'prepare_error_missing' => true ),
		'proof_prepares' => 1,
		'proof_queries'  => 0,
	),
	array(
		'label'     => 'create/proof-query-zero-ack',
		'operation' => 'create',
		'controls'  => array( 'query_result' => 0 ),
	),
	array(
		'label'     => 'update/proof-query-two-ack',
		'operation' => 'update',
		'controls'  => array( 'query_result' => 2 ),
	),
	array(
		'label'          => 'update/proof-query-throws',
		'operation'      => 'update',
		'throw_method'   => 'query',
		'proof_prepares' => 1,
		'proof_queries'  => 1,
	),
	array(
		'label'     => 'create/proof-query-diagnostic-zero',
		'operation' => 'create',
		'controls'  => array( 'query_error' => '0' ),
	),
	array(
		'label'     => 'update/proof-query-diagnostic-malformed',
		'operation' => 'update',
		'controls'  => array( 'query_error' => array( 'private diagnostic' ) ),
	),
	array(
		'label'     => 'create/proof-query-diagnostic-missing',
		'operation' => 'create',
		'controls'  => array( 'query_error_missing' => true ),
	),
	array(
		'label'                => 'update/proof-zero-rows',
		'operation'            => 'update',
		'initial_matches_data' => true,
		'write_result'         => 0,
		'changed'              => false,
		'controls'             => array( 'last_result' => array() ),
		'proof_queries'        => 1,
	),
	array(
		'label'     => 'create/proof-two-rows',
		'operation' => 'create',
		'controls'  => array( 'duplicate_row' => true ),
	),
	array(
		'label'     => 'update/proof-malformed-result',
		'operation' => 'update',
		'controls'  => array( 'last_result' => false ),
	),
	array(
		'label'     => 'create/proof-missing-field',
		'operation' => 'create',
		'controls'  => array( 'omit_field' => 'name' ),
	),
	array(
		'label'     => 'update/proof-wrong-field-value',
		'operation' => 'update',
		'controls'  => array( 'wrong_field' => 'slug' ),
	),
	array(
		'label'                => 'update/zero-row-matching-noop',
		'operation'            => 'update',
		'outcome'              => 'success',
		'initial_matches_data' => true,
		'write_result'         => 0,
		'changed'              => false,
		'completion_result'    => false,
		'proof_queries'        => 1,
	),
	array(
		'label'          => 'create/global-replacement-during-write',
		'operation'      => 'create',
		'controls'       => array( 'replace_global_at' => 'insert' ),
		'proof_prepares' => 0,
		'proof_queries'  => 0,
	),
	array(
		'label'     => 'update/global-replacement-during-proof',
		'operation' => 'update',
		'controls'  => array( 'replace_global_at' => 'query' ),
	),
	array(
		'label'             => 'create/cache-completion-false',
		'operation'         => 'create',
		'controls'          => array( 'query_result' => 0 ),
		'completion_result' => false,
	),
	array(
		'label'             => 'update/cache-completion-throws',
		'operation'         => 'update',
		'throw_method'      => null,
		'controls'          => array( 'query_result' => 0 ),
		'completion_throws' => true,
	),
	array(
		'label'               => 'create/success-canonical-string-id',
		'operation'           => 'create',
		'outcome'             => 'success',
		'controls'            => array( 'insert_id' => '1' ),
		'request_type_config' => array( 'fields' => array( 'isbn' ) ),
	),
	array(
		'label'             => 'create/success-cache-completion-false',
		'operation'         => 'create',
		'outcome'           => 'success',
		'completion_result' => false,
	),
	array(
		'label'             => 'create/success-cache-completion-throws',
		'operation'         => 'create',
		'outcome'           => 'success',
		'completion_throws' => true,
	),
	array(
		'label'        => 'update/success-changed-one',
		'operation'    => 'update',
		'outcome'      => 'success',
		'write_result' => 1,
	),
);
$clean_taxonomy_write_diagnostic = array(
	'present' => true,
	'value'   => '',
);
$taxonomy_write_transports       = array();
foreach ( $taxonomy_write_cases as $write_case_index => $write_case ) {
	$transports = 'create' === $write_case['operation'] ? array( 'single', 'bulk' ) : array( 'single' );
	foreach ( $transports as $transport ) {
		$taxonomy_write_transports[] = array(
			'case_index' => $write_case_index,
			'transport'  => $transport,
			'case'       => $write_case,
		);
	}
}

foreach ( $taxonomy_write_transports as $write_transport ) {
	$write_case_index                = $write_transport['case_index'];
	$transport                       = $write_transport['transport'];
	$write_case                      = $write_transport['case'];
	$write_case_label                = ( 'bulk' === $transport ? 'Bulk transport ' : 'Write matrix ' ) . $write_case['label'];
	$write_db                        = new Taxonomy_REST_WPDB();
	$write_db->suppress_errors_state = 1 === $write_case_index % 2;
	$write_db->term_write_controls   = array_merge(
		array( 'enabled' => true ),
		$write_case['controls'] ?? array()
	);
	$write_db->insert_results        = 'create' === $write_case['operation'] ? array( $write_case['write_result'] ?? 1 ) : array();
	$write_db->update_results        = 'update' === $write_case['operation'] ? array( $write_case['write_result'] ?? 1 ) : array();
	if ( isset( $write_case['throw_method'] ) && is_string( $write_case['throw_method'] ) ) {
		$write_db->throw_methods = array( $write_case['throw_method'] );
	}

	$write_name        = $write_case['request_name'] ?? 'Taxonomy Write Fixture ' . $write_case_index;
	$write_description = $write_case['request_description'] ?? 'Write fixture description';
	$write_params      = array(
		'taxonomy'         => 'type',
		'term_name'        => $write_name,
		'term_description' => $write_description,
		'allowed_formats'  => array( 'pdf', 'epub' ),
	);
	if ( isset( $write_case['request_type_config'] ) ) {
		$write_params['type_config'] = $write_case['request_type_config'];
	}
	if ( 'update' === $write_case['operation'] ) {
		$write_params['id']                     = 40;
		$initial_name                           = ! empty( $write_case['initial_matches_data'] ) ? $write_name : 'Original Taxonomy Write Fixture';
		$initial_slug                           = sanitize_title( $initial_name );
		$initial_description                    = ! empty( $write_case['initial_matches_data'] ) ? $write_description : '';
		$write_db->terms[40]                    = taxonomy_rest_term( 40, 'type', $initial_name, $initial_slug );
		$write_db->terms[40]['description']     = $initial_description;
		$write_db->terms[40]['allowed_formats'] = ! empty( $write_case['initial_matches_data'] ) ? 'pdf,epub' : '';
	}
	if ( 'bulk' === $transport ) {
		$write_request = new Taxonomy_REST_Request(
			array(
				'taxonomy' => 'content_category',
				'terms'    => array(
					array(
						'name'  => $write_name,
						'level' => 0,
					),
				),
			)
		);
	} else {
		$write_request = new Taxonomy_REST_Request( $write_params );
	}

	$replacement_db           = null;
	$replacement_state_before = null;
	if ( isset( $write_case['controls']['replace_global_at'] ) ) {
		$replacement_db                               = new Taxonomy_REST_WPDB();
		$replacement_db->queries                      = array( 'replacement query sentinel' );
		$replacement_db->prepare_history              = array( array( 'replacement prepare sentinel', array() ) );
		$replacement_db->last_error                   = 'replacement diagnostic sentinel';
		$replacement_db->last_result                  = array( (object) array( 'replacement' => 'result sentinel' ) );
		$replacement_db->terms                        = array( 90 => taxonomy_rest_term( 90, 'type', 'Replacement', 'replacement' ) );
		$replacement_db->writes                       = array( array( 'replacement write sentinel' ) );
		$replacement_db->in_transaction               = true;
		$replacement_db->transaction_controls         = array(
			array(
				'query'  => 'replacement transaction sentinel',
				'result' => 0,
			),
		);
		$replacement_db->suppress_errors_state        = true;
		$write_db->term_write_controls['replacement'] = $replacement_db;
		$replacement_state_before                     = array(
			'queries'              => $replacement_db->queries,
			'prepare_history'      => $replacement_db->prepare_history,
			'last_args'            => $replacement_db->last_args,
			'last_prepared_query'  => $replacement_db->last_prepared_query,
			'last_error'           => $replacement_db->last_error,
			'last_result'          => $replacement_db->term_write_result_snapshot( $replacement_db->last_result ),
			'terms'                => $replacement_db->terms,
			'writes'               => $replacement_db->writes,
			'in_transaction'       => $replacement_db->in_transaction,
			'transaction_controls' => $replacement_db->transaction_controls,
			'suppression_history'  => $replacement_db->suppression_history,
			'suppress_errors'      => $replacement_db->suppress_errors_state,
		);
	}

	$cache_mode = ! empty( $write_case['completion_throws'] ) ? 'throw' : ( false === ( $write_case['completion_result'] ?? true ) ? 'false' : 'normal' );
	Free_Library_Public_Cache_Completion::reset();
	if ( 'false' === $cache_mode ) {
		Free_Library_Public_Cache_Completion::$result = false;
	} elseif ( 'throw' === $cache_mode ) {
		Free_Library_Public_Cache_Completion::$throws = true;
	}
	$GLOBALS['taxonomy_rest_cache_bumps']   = 0;
	$GLOBALS['taxonomy_rest_cache_history'] = array();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate one write-proof matrix case on its own database double.
	$GLOBALS['wpdb'] = $write_db;
	if ( 'bulk' === $transport ) {
		$result = $controller->bulk_add_terms( $write_request );
	} elseif ( 'create' === $write_case['operation'] ) {
		$result = $controller->create_term( $write_request );
	} else {
		$result = $controller->update_term( $write_request );
	}

	$expected_outcome = $write_case['outcome'] ?? 'failure';
	$expected_success = 'success' === $expected_outcome;
	$expected_id      = 'create' === $write_case['operation'] ? ( $write_case['controls']['insert_id'] ?? 1 ) : 40;
	$valid_success    = 'bulk' === $transport
		? $result instanceof WP_REST_Response
			&& 200 === $result->status
			&& isset( $result->data['message'] )
			&& ! array_key_exists( 'id', $result->data )
		: $result instanceof WP_REST_Response
			&& ( 'create' === $write_case['operation'] ? 201 : 200 ) === $result->status
			&& ( $result->data['id'] ?? null ) === $expected_id;
	$generic_failure  = taxonomy_rest_error_is( $result, 'db_error', 500 )
		&& false === strpos( $result->get_error_message(), 'SQL details' )
		&& false === strpos( $result->get_error_message(), 'private' )
		&& false === strpos( $result->get_error_message(), 'Synthetic' );
	taxonomy_rest_assert(
		$expected_success ? $valid_success : $generic_failure,
		$write_case_label . ' preserves its established success envelope or returns only generic db_error 500.'
	);

	$expected_writes        = 1;
	$expected_updates       = 'update' === $write_case['operation'] ? 1 : 0;
	$single_attempt         = 1 === count( $write_db->writes )
		&& count( $write_db->term_write_observations['dml'] ?? array() ) === $expected_writes
		&& count( $write_db->updates ) === $expected_updates;
	$terms_after_dml        = $write_db->term_write_observations['terms_after_dml'] ?? $write_db->terms;
	$owned_rollback         = in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', taxonomy_rest_transaction_control_queries( $write_db ), true ) && ! $write_db->in_transaction;
	$prior_dml_preserved    = 'bulk' === $transport && $owned_rollback ? array() === $write_db->terms : $terms_after_dml === $write_db->terms;
	$expected_prepare_calls = $write_case['proof_prepares'] ?? 1;
	$expected_query_calls   = $write_case['proof_queries'] ?? 1;
	$proof_query_calls      = count(
		array_filter(
			$write_db->queries,
			static function ( $query ) {
				return str_starts_with( ltrim( $query ), 'SELECT `term_id`, `taxonomy`' );
			}
		)
	);
	$proof_calls_match      = count( $write_db->term_write_observations['prepare'] ?? array() ) === $expected_prepare_calls
		&& $expected_query_calls === $proof_query_calls;
	$clean_entries          = 1 === count( $write_db->term_write_observations['dml'] ?? array() )
		&& $clean_taxonomy_write_diagnostic === $write_db->term_write_observations['dml'][0]['entry_error'];
	foreach ( $write_db->term_write_observations['prepare_entry_errors'] ?? array() as $prepare_entry_error ) {
		$clean_entries = $clean_entries && $clean_taxonomy_write_diagnostic === $prepare_entry_error;
	}
	foreach ( $write_db->term_write_observations['query_entry_errors'] ?? array() as $query_entry_error ) {
		$clean_entries = $clean_entries && $clean_taxonomy_write_diagnostic === $query_entry_error;
	}
	$proof_rows_unchanged = ! isset( $write_db->term_write_observations['last_result_snapshot'] )
		|| $write_db->term_write_observations['last_result_snapshot'] === $write_db->term_write_result_snapshot( $write_db->last_result );
	taxonomy_rest_assert(
		$single_attempt
			&& $proof_calls_match
			&& $clean_entries
			&& $prior_dml_preserved
			&& $proof_rows_unchanged
			&& ( 'bulk' === $transport ? in_array( 'START TRANSACTION', taxonomy_rest_transaction_control_queries( $write_db ), true ) : array() === $write_db->transaction_controls )
			&& ( 'bulk' === $transport ? array() !== $write_db->suppression_history : array() === $write_db->suppression_history )
			&& ( ! $write_db->in_transaction || ( 'bulk' === $transport && ! $expected_success && ! $owned_rollback && ! in_array( 'COMMIT AND NO CHAIN NO RELEASE', taxonomy_rest_transaction_control_queries( $write_db ), true ) ) )
			&& ( 1 === $write_case_index % 2 ) === $write_db->suppress_errors_state,
		$write_case_label . ' attempts one raw write, preserves its native proof rows, and uses only its transport-owned transaction controls.'
	);

	$expected_owner              = null !== $replacement_db ? $replacement_db : $write_db;
	$expected_completion_calls   = null === $replacement_db
		&& ( $expected_success || ( ! $owned_rollback && ! empty( $write_case['changed'] ?? true ) ) ) ? 1 : 0;
	$expected_cache_bumps        = 1 === $expected_completion_calls && 'normal' === $cache_mode ? 1 : 0;
	$replacement_state_unchanged = null === $replacement_db;
	if ( null !== $replacement_db ) {
		$replacement_state_after     = array(
			'queries'              => $replacement_db->queries,
			'prepare_history'      => $replacement_db->prepare_history,
			'last_args'            => $replacement_db->last_args,
			'last_prepared_query'  => $replacement_db->last_prepared_query,
			'last_error'           => $replacement_db->last_error,
			'last_result'          => $replacement_db->term_write_result_snapshot( $replacement_db->last_result ),
			'terms'                => $replacement_db->terms,
			'writes'               => $replacement_db->writes,
			'in_transaction'       => $replacement_db->in_transaction,
			'transaction_controls' => $replacement_db->transaction_controls,
			'suppression_history'  => $replacement_db->suppression_history,
			'suppress_errors'      => $replacement_db->suppress_errors_state,
		);
		$replacement_state_unchanged = $replacement_state_before === $replacement_state_after;
	}

	taxonomy_rest_assert(
		$expected_owner === $GLOBALS['wpdb']
		&& Free_Library_Public_Cache_Completion::$calls === $expected_completion_calls
			&& ( 0 === $expected_completion_calls || array( $write_db ) === Free_Library_Public_Cache_Completion::$drivers )
			&& $expected_cache_bumps === $GLOBALS['taxonomy_rest_cache_bumps']
			&& count( $GLOBALS['taxonomy_rest_cache_history'] ) === $expected_cache_bumps
			&& $replacement_state_unchanged,
		$write_case_label . ' attempts cache completion only after uncertain owned changes and leaves replacement drivers untouched.'
	);

	if ( 1 === $expected_prepare_calls ) {
		$write_data              = 'create' === $write_case['operation'] ? $write_db->writes[0][2] : $write_db->updates[0]['data'];
		$selected_fields         = array_values( array_unique( array_merge( array( 'term_id', 'taxonomy' ), array_keys( $write_data ) ) ) );
		$expected_template       = 'SELECT `' . implode( '`, `', $selected_fields ) . '` FROM %i WHERE term_id = %d AND taxonomy = %s';
		$expected_query_id       = 'create' === $write_case['operation'] ? ( $write_case['controls']['insert_id'] ?? 1 ) : 40;
		$expected_taxonomy       = 'bulk' === $transport ? 'content_category' : 'type';
		$expected_query_args     = array( 'wp_free_library_terms', $expected_query_id, $expected_taxonomy );
		$prepare_observation     = $write_db->term_write_observations['prepare'][0] ?? array();
		$query_observation       = $write_db->term_write_observations['query'][0] ?? array();
		$exact_prepare           = array(
			'query' => $expected_template,
			'args'  => $expected_query_args,
		) === $prepare_observation;
		$expected_prepared_query = str_replace( 'FROM %i', 'FROM `wp_free_library_terms`', $expected_template );
		$exact_query             = ( $query_observation['query'] ?? null ) === $expected_prepared_query
			&& ( $query_observation['template'] ?? null ) === $expected_template
			&& ( $query_observation['args'] ?? null ) === $expected_query_args;
		taxonomy_rest_assert(
			$exact_prepare
				&& ( 0 === $expected_query_calls || $exact_query ),
			$write_case_label . ' proves only submitted fields with exact table, identity and taxonomy bindings.'
		);
	}

	if ( 'bulk' === $transport ) {
		$bulk_write_data = $write_db->writes[0][2] ?? array();
		taxonomy_rest_assert(
			array( 'taxonomy', 'name', 'slug', 'parent' ) === array_keys( $bulk_write_data )
				&& 'content_category' === ( $bulk_write_data['taxonomy'] ?? null )
				&& ( $bulk_write_data['name'] ?? null ) === $write_name
				&& sanitize_title( $write_name ) === ( $bulk_write_data['slug'] ?? null )
				&& 0 === ( $bulk_write_data['parent'] ?? null ),
			$write_case_label . ' sends the normalized four-field bulk write tuple.'
		);
	}
}
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the database fixture before existing delete and bulk cases.
$GLOBALS['wpdb']                        = $write_matrix_original_db;
$GLOBALS['taxonomy_rest_cache_bumps']   = $write_matrix_cache_bumps;
$GLOBALS['taxonomy_rest_cache_history'] = $write_matrix_cache_history;
Free_Library_Public_Cache_Completion::reset();
$valid_delete = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 10,
		)
	)
);
taxonomy_rest_assert( $valid_delete instanceof WP_REST_Response && 200 === $valid_delete->status && 10 === (int) $valid_delete->data['id'], 'Valid term deletion must retain its 200 response and ID payload.' );
taxonomy_rest_assert(
	array(
		'term_id'  => 10,
		'taxonomy' => 'type',
	) === $GLOBALS['wpdb']->deletes[0]['where'] && array( 'term_id' => 10 ) === $GLOBALS['wpdb']->relationship_deletes[0],
	'Term deletion must bind the term delete to taxonomy while preserving relationship cleanup.'
);
taxonomy_rest_assert( 6 === $GLOBALS['taxonomy_rest_cache_bumps'], 'Successful term deletion must bump the public cache once.' );

$before_cross_delete_bumps     = $GLOBALS['taxonomy_rest_cache_bumps'];
$before_cross_delete_terms     = $GLOBALS['wpdb']->terms;
$before_cross_delete_relations = $GLOBALS['wpdb']->relationships;
$cross_delete                  = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 11,
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $cross_delete, 'term_not_found', 404 ), 'Cross-taxonomy deletions must return a stable 404.' );
taxonomy_rest_assert( $before_cross_delete_bumps === $GLOBALS['taxonomy_rest_cache_bumps'] && $before_cross_delete_terms === $GLOBALS['wpdb']->terms && $before_cross_delete_relations === $GLOBALS['wpdb']->relationships && 1 === count( $GLOBALS['wpdb']->deletes ) && 1 === count( $GLOBALS['wpdb']->relationship_deletes ), 'Cross-taxonomy deletions must not delete relationships, terms, or bump caches.' );

$bulk_request               = new Taxonomy_REST_Request(
	array(
		'taxonomy' => 'content_category',
		'terms'    => array(
			array(
				'name'  => 'Existing',
				'level' => 0,
			),
			array(
				'name'  => 'New branch',
				'level' => 0,
			),
			array(
				'name'  => 'Child',
				'level' => 1,
			),
		),
	)
);
$GLOBALS['wpdb']->terms[20] = taxonomy_rest_term( 20, 'content_category', 'Existing', 'existing' );
$before_bulk_bumps          = $GLOBALS['taxonomy_rest_cache_bumps'];
$bulk                       = $controller->bulk_add_terms( $bulk_request );
taxonomy_rest_assert( $bulk instanceof WP_REST_Response && 200 === $bulk->status && false !== strpos( $bulk->data['message'], '2' ), 'Bulk add must retain its response and report skipped and added terms.' );
taxonomy_rest_assert( $before_bulk_bumps + 1 === $GLOBALS['taxonomy_rest_cache_bumps'] && isset( $GLOBALS['wpdb']->terms[22] ) && 21 === (int) $GLOBALS['wpdb']->terms[22]['parent'], 'Bulk add must add new branches, preserve parent relationships, and bump cache when additions occur.' );
$before_noop_bumps            = $GLOBALS['taxonomy_rest_cache_bumps'];
$before_noop_completion_calls = Free_Library_Public_Cache_Completion::$calls;
$bulk_noop                    = $controller->bulk_add_terms( $bulk_request );
taxonomy_rest_assert( $bulk_noop instanceof WP_REST_Response && $before_noop_bumps === $GLOBALS['taxonomy_rest_cache_bumps'] && Free_Library_Public_Cache_Completion::$calls === $before_noop_completion_calls, 'Bulk add must not bump cache or attempt completion when every term already exists.' );

taxonomy_rest_prepare_bulk_failure_fixture();
$bulk_normalized_db                   = $GLOBALS['wpdb'];
$bulk_normalized_bumps_before         = $GLOBALS['taxonomy_rest_cache_bumps'];
$bulk_normalized_cache_history_before = $GLOBALS['taxonomy_rest_cache_history'];
Free_Library_Public_Cache_Completion::reset();
$bulk_normalized                 = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'content_category',
			'terms'    => array(
				array(
					'name'     => ' Canonical <b>root</b> ',
					'level'    => '0',
					'taxonomy' => 'type',
					'parent'   => 77,
					'unknown'  => 'discard root field',
				),
				array(
					'name'    => ' Canonical child ',
					'level'   => '1',
					'slug'    => 'untrusted-child-slug',
					'parent'  => 88,
					'unknown' => 'discard child field',
				),
			),
		)
	)
);
$bulk_normalized_expected_terms  = array(
	1 => array(
		'taxonomy' => 'content_category',
		'name'     => 'Canonical root',
		'slug'     => 'canonical-root',
		'parent'   => 0,
		'term_id'  => 1,
	),
	2 => array(
		'taxonomy' => 'content_category',
		'name'     => 'Canonical child',
		'slug'     => 'canonical-child',
		'parent'   => 1,
		'term_id'  => 2,
	),
);
$bulk_normalized_expected_writes = array(
	array(
		'insert',
		'wp_free_library_terms',
		array(
			'taxonomy' => 'content_category',
			'name'     => 'Canonical root',
			'slug'     => 'canonical-root',
			'parent'   => 0,
		),
	),
	array(
		'insert',
		'wp_free_library_terms',
		array(
			'taxonomy' => 'content_category',
			'name'     => 'Canonical child',
			'slug'     => 'canonical-child',
			'parent'   => 1,
		),
	),
);
taxonomy_rest_assert( $bulk_normalized instanceof WP_REST_Response && 200 === $bulk_normalized->status, 'A valid ordered bulk list with canonical decimal-string levels must retain its successful response.' );
taxonomy_rest_assert( $bulk_normalized_expected_terms === $bulk_normalized_db->terms && $bulk_normalized_expected_writes === $bulk_normalized_db->writes, 'Bulk admission must preserve normalized root/child names, derive the child parent, and persist only the four current writer fields.' );
taxonomy_rest_assert( 1 === Free_Library_Public_Cache_Completion::$calls && array( $bulk_normalized_db ) === Free_Library_Public_Cache_Completion::$drivers && $bulk_normalized_bumps_before + 1 === $GLOBALS['taxonomy_rest_cache_bumps'] && count( $bulk_normalized_cache_history_before ) + 1 === count( $GLOBALS['taxonomy_rest_cache_history'] ), 'A valid normalized bulk hierarchy must complete the cache once on its captured database owner.' );

$bulk_wrong_taxonomy = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'terms'    => array(
				array(
					'name'  => 'Nope',
					'level' => 0,
				),
			),
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $bulk_wrong_taxonomy, 'bad_request', 400 ), 'Bulk add must reject unsupported taxonomies.' );
$bulk_empty = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'content_category',
			'terms'    => array(),
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $bulk_empty, 'bad_request', 400 ), 'Bulk add must reject an empty term list.' );

$bulk_overflow_level  = (string) PHP_INT_MAX . '0';
$bulk_invalid_cases   = array(
	array(
		'label' => 'non-array top-level terms',
		'terms' => 'not-an-array',
	),
	array(
		'label' => 'associative top-level terms',
		'terms' => array(
			'first' => array(
				'name'  => 'Valid root',
				'level' => 0,
			),
		),
	),
	array(
		'label' => 'sparse top-level terms',
		'terms' => array(
			1 => array(
				'name'  => 'Valid root',
				'level' => 0,
			),
		),
	),
	array(
		'label' => 'scalar row',
		'terms' => array( 'not-a-row' ),
	),
	array(
		'label' => 'missing name',
		'terms' => array(
			array( 'level' => 0 ),
		),
	),
	array(
		'label' => 'missing level',
		'terms' => array(
			array( 'name' => 'No level' ),
		),
	),
	array(
		'label' => 'non-string name',
		'terms' => array(
			array(
				'name'  => array( 'not', 'a', 'string' ),
				'level' => 0,
			),
		),
	),
	array(
		'label' => 'null level',
		'terms' => array(
			array(
				'name'  => 'Null level',
				'level' => null,
			),
		),
	),
	array(
		'label' => 'boolean level',
		'terms' => array(
			array(
				'name'  => 'Boolean level',
				'level' => true,
			),
		),
	),
	array(
		'label' => 'float level',
		'terms' => array(
			array(
				'name'  => 'Float level',
				'level' => 1.0,
			),
		),
	),
	array(
		'label' => 'negative level',
		'terms' => array(
			array(
				'name'  => 'Negative level',
				'level' => -1,
			),
		),
	),
	array(
		'label' => 'noncanonical numeric-string level',
		'terms' => array(
			array(
				'name'  => 'Leading zero level',
				'level' => '01',
			),
		),
	),
	array(
		'label' => 'overflow numeric-string level',
		'terms' => array(
			array(
				'name'  => 'Overflow level',
				'level' => $bulk_overflow_level,
			),
		),
	),
	array(
		'label' => 'valid prefix then malformed scalar row',
		'terms' => array(
			array(
				'name'  => 'Prefix root',
				'level' => 0,
			),
			array(
				'name'  => 'Prefix child',
				'level' => 1,
			),
			'malformed row',
			array(
				'name'  => 'Later valid row',
				'level' => 0,
			),
		),
	),
	array(
		'label'  => 'non-string media_type',
		'method' => 'create_term',
		'params' => array(
			'taxonomy'   => 'type',
			'term_name'  => 'Invalid media type',
			'media_type' => array( 'document' ),
		),
	),
	array(
		'label'  => 'non-string logical_archetype',
		'method' => 'create_term',
		'params' => array(
			'taxonomy'          => 'type',
			'term_name'         => 'Invalid archetype',
			'logical_archetype' => 1,
		),
	),
	array(
		'label'  => 'non-string allowed_roles',
		'method' => 'create_term',
		'params' => array(
			'taxonomy'      => 'type',
			'term_name'     => 'Invalid roles',
			'allowed_roles' => (object) array( 'role' => 'editor' ),
		),
	),
	array(
		'label'  => 'non-string non-array allowed_formats',
		'method' => 'create_term',
		'params' => array(
			'taxonomy'        => 'type',
			'term_name'       => 'Invalid formats',
			'allowed_formats' => 17,
		),
	),
	array(
		'label'  => 'non-string allowed_formats value',
		'method' => 'create_term',
		'params' => array(
			'taxonomy'        => 'type',
			'term_name'       => 'Invalid format value',
			'allowed_formats' => array(
				'primary' => 'pdf',
				'nested'  => array( 'epub' ),
			),
		),
	),
	array(
		'label'  => 'array flag',
		'method' => 'create_term',
		'params' => array(
			'taxonomy'      => 'type',
			'term_name'     => 'Invalid array flag',
			'is_subsidiary' => array( 1 ),
		),
	),
	array(
		'label'  => 'object flag',
		'method' => 'create_term',
		'params' => array(
			'taxonomy'          => 'type',
			'term_name'         => 'Invalid object flag',
			'show_in_catalogue' => new stdClass(),
		),
	),
	array(
		'label'  => 'float flag',
		'method' => 'create_term',
		'params' => array(
			'taxonomy'      => 'type',
			'term_name'     => 'Invalid float flag',
			'is_subsidiary' => 1.0,
		),
	),
	array(
		'label'  => 'malformed integer-string flag',
		'method' => 'create_term',
		'params' => array(
			'taxonomy'          => 'type',
			'term_name'         => 'Invalid integer string flag',
			'show_in_catalogue' => '01',
		),
	),
	array(
		'label'  => 'overflow integer-string flag',
		'method' => 'create_term',
		'params' => array(
			'taxonomy'      => 'type',
			'term_name'     => 'Overflow integer string flag',
			'is_subsidiary' => (string) PHP_INT_MAX . '0',
		),
	),
	array(
		'label'         => 'edit metadata preflight before existing row read',
		'method'        => 'update_term',
		'seed_taxonomy' => 'type',
		'params'        => array(
			'taxonomy'   => 'type',
			'id'         => 40,
			'term_name'  => 'Invalid edit metadata',
			'media_type' => array( 'audio' ),
		),
	),
	array(
		'label'            => 'denied malformed type metadata',
		'method'           => 'create_term',
		'params'           => array(
			'taxonomy'      => 'type',
			'term_name'     => 'Denied malformed metadata',
			'allowed_roles' => array( 'editor' ),
		),
		'editor'           => false,
		'expected_code'    => 'rest_forbidden',
		'expected_status'  => 403,
		'expected_message' => 'You do not have permission to perform this action.',
	),
	array(
		'label'            => 'denied malformed payload',
		'terms'            => array( 'malformed denied row' ),
		'editor'           => false,
		'expected_code'    => 'rest_forbidden',
		'expected_status'  => 403,
		'expected_message' => 'You do not have permission to perform this action.',
	),
);
$bulk_warning_handler = static function () {
	throw new ErrorException( 'Term input admission emitted a PHP diagnostic.' );
};

foreach ( $bulk_invalid_cases as $bulk_invalid_case ) {
	taxonomy_rest_prepare_bulk_failure_fixture();
	$invalid_bulk_db            = $GLOBALS['wpdb'];
	$invalid_bulk_seed_taxonomy = $bulk_invalid_case['seed_taxonomy'] ?? 'content_category';
	$invalid_bulk_db->terms[40] = taxonomy_rest_term( 40, $invalid_bulk_seed_taxonomy, 'Preserved input target', 'preserved-input-target' );
	Free_Library_Public_Cache_Completion::reset();
	$invalid_bulk_tables_before       = taxonomy_rest_delete_fixture_state( $invalid_bulk_db );
	$invalid_bulk_observations_before = get_object_vars( $invalid_bulk_db );
	$invalid_bulk_cache_before        = array( $GLOBALS['taxonomy_rest_cache_bumps'], $GLOBALS['taxonomy_rest_cache_history'] );
	$invalid_bulk_method              = $bulk_invalid_case['method'] ?? 'bulk_add_terms';
	$invalid_bulk_params              = $bulk_invalid_case['params'] ?? array(
		'taxonomy' => 'content_category',
		'terms'    => $bulk_invalid_case['terms'],
	);
	$expected_error_code              = $bulk_invalid_case['expected_code'] ?? 'bad_request';
	$expected_error_status            = $bulk_invalid_case['expected_status'] ?? 400;
	$expected_error_message           = $bulk_invalid_case['expected_message'] ?? 'Invalid data provided.';
	$bulk_editor_before               = $GLOBALS['taxonomy_rest_editor'];
	$GLOBALS['taxonomy_rest_editor']  = $bulk_invalid_case['editor'] ?? $bulk_editor_before;
	$invalid_bulk_response            = null;
	$invalid_bulk_exception           = null;
	// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- The isolated regression converts request-time diagnostics into exceptions.
	set_error_handler( $bulk_warning_handler, E_ALL );
	try {
		try {
			$invalid_bulk_response = $controller->{$invalid_bulk_method}( new Taxonomy_REST_Request( $invalid_bulk_params ) );
		} catch ( Throwable $error ) {
			$invalid_bulk_exception = $error;
		}
	} finally {
		restore_error_handler();
		$GLOBALS['taxonomy_rest_editor'] = $bulk_editor_before;
	}
	$invalid_bulk_observations_after = get_object_vars( $invalid_bulk_db );
	$invalid_bulk_tables_after       = taxonomy_rest_delete_fixture_state( $invalid_bulk_db );
	$invalid_bulk_cache_after        = array( $GLOBALS['taxonomy_rest_cache_bumps'], $GLOBALS['taxonomy_rest_cache_history'] );
	taxonomy_rest_assert(
		null === $invalid_bulk_exception
		&& taxonomy_rest_error_is( $invalid_bulk_response, $expected_error_code, $expected_error_status )
		&& $expected_error_message === $invalid_bulk_response->get_error_message()
		&& $bulk_editor_before === $GLOBALS['taxonomy_rest_editor'],
		$bulk_invalid_case['label'] . ' must return its expected finite error without a PHP warning or notice.'
	);
	taxonomy_rest_assert(
		$invalid_bulk_tables_before === $invalid_bulk_tables_after
		&& $invalid_bulk_observations_before === $invalid_bulk_observations_after
		&& $invalid_bulk_cache_before === $invalid_bulk_cache_after
		&& 0 === Free_Library_Public_Cache_Completion::$calls
		&& array() === Free_Library_Public_Cache_Completion::$drivers
		&& $GLOBALS['wpdb'] === $invalid_bulk_db,
		$bulk_invalid_case['label'] . ' must remain before term reads, writes, cache attempts or table changes.'
	);
}

taxonomy_rest_prepare_bulk_failure_fixture();
$before_bulk_parent_failure_bumps       = $GLOBALS['taxonomy_rest_cache_bumps'];
$GLOBALS['wpdb']->get_var_failure_queue = array( 'forced exact-parent lookup failure with SQL details' );
$bulk_parent_failure                    = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'content_category',
			'terms'    => array(
				array(
					'name'  => 'Parent lookup failure',
					'level' => 0,
				),
				array(
					'name'  => 'Must not run',
					'level' => 0,
				),
			),
		)
	)
);
$bulk_parent_history                    = taxonomy_rest_scalar_history( $GLOBALS['wpdb'] );
taxonomy_rest_assert( taxonomy_rest_error_is( $bulk_parent_failure, 'db_error', 500 ) && false === strpos( $bulk_parent_failure->get_error_message(), 'SQL details' ) && 1 === count( $GLOBALS['wpdb']->queries ) && 0 === count( $GLOBALS['wpdb']->writes ) && 0 === count( $GLOBALS['wpdb']->terms ) && $before_bulk_parent_failure_bumps === $GLOBALS['taxonomy_rest_cache_bumps'], 'A bulk exact-parent lookup failure must not run fallback or later terms and must not bump the cache without a prior insert.' );
taxonomy_rest_assert( 1 === count( $bulk_parent_history ) && taxonomy_rest_query_entry_matches( $bulk_parent_history[0], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d', array( 'wp_free_library_terms', 'content_category', 'Parent lookup failure', 0 ), array( 'Parent lookup failure' ) ), 'A bulk exact-parent lookup must retain its taxonomy/name/parent placeholders and exact prepared argument order.' );

taxonomy_rest_prepare_bulk_failure_fixture();
$before_bulk_fallback_failure_bumps     = $GLOBALS['taxonomy_rest_cache_bumps'];
$GLOBALS['wpdb']->get_var_failure_queue = array( null, 'forced fallback lookup failure with SQL details' );
$bulk_fallback_failure                  = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'content_category',
			'terms'    => array(
				array(
					'name'  => 'Fallback lookup failure',
					'level' => 0,
				),
			),
		)
	)
);
$bulk_fallback_history                  = taxonomy_rest_scalar_history( $GLOBALS['wpdb'] );
taxonomy_rest_assert( taxonomy_rest_error_is( $bulk_fallback_failure, 'db_error', 500 ) && false === strpos( $bulk_fallback_failure->get_error_message(), 'SQL details' ) && 2 === count( $GLOBALS['wpdb']->queries ) && 0 === count( $GLOBALS['wpdb']->writes ) && $before_bulk_fallback_failure_bumps === $GLOBALS['taxonomy_rest_cache_bumps'], 'A bulk fallback lookup failure must stop before slug probing or writing and must not bump the cache.' );
taxonomy_rest_assert( 2 === count( $bulk_fallback_history ) && taxonomy_rest_query_entry_matches( $bulk_fallback_history[0], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d', array( 'wp_free_library_terms', 'content_category', 'Fallback lookup failure', 0 ), array( 'Fallback lookup failure' ) ) && taxonomy_rest_query_entry_matches( $bulk_fallback_history[1], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1', array( 'wp_free_library_terms', 'content_category', 'Fallback lookup failure' ), array( 'Fallback lookup failure' ) ), 'A bulk fallback failure must follow the exact-parent lookup and retain separate taxonomy/name placeholders without embedding the supplied name.' );

taxonomy_rest_prepare_bulk_failure_fixture();
$before_bulk_slug_failure_bumps         = $GLOBALS['taxonomy_rest_cache_bumps'];
$GLOBALS['wpdb']->get_var_failure_queue = array( null, null, 'forced first bulk slug lookup failure with SQL details' );
$bulk_slug_failure                      = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'content_category',
			'terms'    => array(
				array(
					'name'  => 'First bulk slug failure',
					'level' => 0,
				),
			),
		)
	)
);
$bulk_slug_history                      = taxonomy_rest_scalar_history( $GLOBALS['wpdb'] );
taxonomy_rest_assert( taxonomy_rest_error_is( $bulk_slug_failure, 'db_error', 500 ) && false === strpos( $bulk_slug_failure->get_error_message(), 'SQL details' ) && 3 === count( $GLOBALS['wpdb']->queries ) && 0 === count( $GLOBALS['wpdb']->writes ) && $before_bulk_slug_failure_bumps === $GLOBALS['taxonomy_rest_cache_bumps'], 'A bulk slug lookup failure must stop before writing and must not bump the cache without a prior insert.' );
taxonomy_rest_assert( 3 === count( $bulk_slug_history ) && taxonomy_rest_query_entry_matches( $bulk_slug_history[0], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d', array( 'wp_free_library_terms', 'content_category', 'First bulk slug failure', 0 ), array( 'First bulk slug failure' ) ) && taxonomy_rest_query_entry_matches( $bulk_slug_history[1], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1', array( 'wp_free_library_terms', 'content_category', 'First bulk slug failure' ), array( 'First bulk slug failure' ) ) && taxonomy_rest_query_entry_matches( $bulk_slug_history[2], 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s', array( 'wp_free_library_terms', 'first-bulk-slug-failure', 'content_category' ), array( 'first-bulk-slug-failure' ) ), 'A first bulk slug failure must retain exact parent/fallback/slug query order, placeholders, and prepared arguments.' );

taxonomy_rest_prepare_bulk_failure_fixture();
$before_bulk_later_slug_failure_bumps   = $GLOBALS['taxonomy_rest_cache_bumps'];
$GLOBALS['wpdb']->get_var_failure_queue = array( null, null, null, null, null, 'forced later bulk slug lookup failure with SQL details' );
$bulk_later_slug_failure                = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'content_category',
			'terms'    => array(
				array(
					'name'  => 'First committed bulk term',
					'level' => 0,
				),
				array(
					'name'  => 'Later bulk slug failure',
					'level' => 0,
				),
				array(
					'name'  => 'Must not run after failure',
					'level' => 0,
				),
			),
		)
	)
);
$bulk_later_slug_history                = taxonomy_rest_scalar_history( $GLOBALS['wpdb'] );
taxonomy_rest_assert( taxonomy_rest_error_is( $bulk_later_slug_failure, 'db_error', 500 ) && false === strpos( $bulk_later_slug_failure->get_error_message(), 'SQL details' ) && 7 === count( taxonomy_rest_data_queries( $GLOBALS['wpdb'] ) ) && 1 === count( $GLOBALS['wpdb']->writes ) && isset( $GLOBALS['wpdb']->terms[1] ) && 1 === $GLOBALS['taxonomy_rest_cache_bumps'] - $before_bulk_later_slug_failure_bumps, 'A later bulk slug lookup failure must preserve the prior confirmed insert, stop current and later work, and bump the cache exactly once.' );
taxonomy_rest_assert( 6 === count( $bulk_later_slug_history ) && taxonomy_rest_query_entry_matches( $bulk_later_slug_history[0], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d', array( 'wp_free_library_terms', 'content_category', 'First committed bulk term', 0 ), array( 'First committed bulk term' ) ) && taxonomy_rest_query_entry_matches( $bulk_later_slug_history[1], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1', array( 'wp_free_library_terms', 'content_category', 'First committed bulk term' ), array( 'First committed bulk term' ) ) && taxonomy_rest_query_entry_matches( $bulk_later_slug_history[2], 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s', array( 'wp_free_library_terms', 'first-committed-bulk-term', 'content_category' ), array( 'first-committed-bulk-term' ) ) && taxonomy_rest_query_entry_matches( $bulk_later_slug_history[3], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d', array( 'wp_free_library_terms', 'content_category', 'Later bulk slug failure', 0 ), array( 'Later bulk slug failure' ) ) && taxonomy_rest_query_entry_matches( $bulk_later_slug_history[4], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1', array( 'wp_free_library_terms', 'content_category', 'Later bulk slug failure' ), array( 'Later bulk slug failure' ) ) && taxonomy_rest_query_entry_matches( $bulk_later_slug_history[5], 'SELECT term_id FROM %i WHERE slug = %s AND taxonomy = %s', array( 'wp_free_library_terms', 'later-bulk-slug-failure', 'content_category' ), array( 'later-bulk-slug-failure' ) ), 'A later bulk term must retain parent/fallback/slug ordering and exact suffix-probe arguments without embedding supplied values.' );

taxonomy_rest_prepare_bulk_failure_fixture();
$before_bulk_first_insert_failure_bumps = $GLOBALS['taxonomy_rest_cache_bumps'];
$GLOBALS['wpdb']->insert_results        = array( false );
$bulk_first_insert_failure              = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'content_category',
			'terms'    => array(
				array(
					'name'  => 'First bulk insert failure',
					'level' => 0,
				),
				array(
					'name'  => 'Must not run after insert failure',
					'level' => 0,
				),
			),
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $bulk_first_insert_failure, 'db_error', 500 ) && false === strpos( $bulk_first_insert_failure->get_error_message(), 'SQL details' ) && 1 === count( $GLOBALS['wpdb']->writes ) && 0 === count( $GLOBALS['wpdb']->terms ) && $before_bulk_first_insert_failure_bumps === $GLOBALS['taxonomy_rest_cache_bumps'], 'A first bulk insert failure must return a generic error without inventing a success count or bumping the cache.' );

taxonomy_rest_prepare_bulk_failure_fixture();
$before_bulk_later_insert_failure_bumps = $GLOBALS['taxonomy_rest_cache_bumps'];
$GLOBALS['wpdb']->insert_results        = array( 1, false );
$bulk_later_insert_failure              = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'content_category',
			'terms'    => array(
				array(
					'name'  => 'First bulk insert succeeds',
					'level' => 0,
				),
				array(
					'name'  => 'Later bulk insert failure',
					'level' => 0,
				),
				array(
					'name'  => 'Must not run after false insert',
					'level' => 0,
				),
			),
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $bulk_later_insert_failure, 'db_error', 500 ) && false === strpos( $bulk_later_insert_failure->get_error_message(), 'SQL details' ) && 2 === count( $GLOBALS['wpdb']->writes ) && isset( $GLOBALS['wpdb']->terms[1] ) && 1 === $GLOBALS['taxonomy_rest_cache_bumps'] - $before_bulk_later_insert_failure_bumps, 'A later bulk insert failure must preserve the prior confirmed insert, stop later work, and bump the cache exactly once.' );

$bulk_uncertain_original_db             = $GLOBALS['wpdb'];
$bulk_uncertain_db                      = new Taxonomy_REST_WPDB();
$bulk_uncertain_db->term_write_controls = array( 'enabled' => true );
$bulk_uncertain_db->insert_results      = array( 1, 1, 0 );
$before_bulk_uncertain_bumps            = $GLOBALS['taxonomy_rest_cache_bumps'];
Free_Library_Public_Cache_Completion::reset();
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate sequential bulk writes and their uncertain third acknowledgment.
$GLOBALS['wpdb']                 = $bulk_uncertain_db;
$bulk_uncertain_result           = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'content_category',
			'terms'    => array(
				array(
					'name'  => 'Uncertain bulk root',
					'level' => 0,
				),
				array(
					'name'  => 'Uncertain bulk child',
					'level' => 1,
				),
				array(
					'name'  => 'Uncertain bulk third',
					'level' => 2,
				),
				array(
					'name'  => 'Uncertain bulk later term',
					'level' => 3,
				),
			),
		)
	)
);
$bulk_uncertain_prefix_preserved = isset( $bulk_uncertain_db->terms[1], $bulk_uncertain_db->terms[2] )
	&& 'Uncertain bulk root' === $bulk_uncertain_db->terms[1]['name']
	&& 0 === (int) $bulk_uncertain_db->terms[1]['parent']
	&& 'Uncertain bulk child' === $bulk_uncertain_db->terms[2]['name']
	&& 1 === (int) $bulk_uncertain_db->terms[2]['parent'];
$bulk_uncertain_third_write      = $bulk_uncertain_db->writes[2][2] ?? array();
taxonomy_rest_assert(
	taxonomy_rest_error_is( $bulk_uncertain_result, 'db_error', 500 )
	&& false === strpos( $bulk_uncertain_result->get_error_message(), 'SQL details' )
	&& 3 === count( $bulk_uncertain_db->writes )
	&& 3 === count( $bulk_uncertain_db->term_write_observations['dml'] ?? array() )
	&& $bulk_uncertain_prefix_preserved
	&& ! isset( $bulk_uncertain_db->terms[3], $bulk_uncertain_db->terms[4] )
	&& array( 1, 2 ) === array_keys( $bulk_uncertain_db->terms )
	&& 2 === $bulk_uncertain_db->insert_id
	&& 'Uncertain bulk third' === ( $bulk_uncertain_third_write['name'] ?? null )
	&& 2 === ( $bulk_uncertain_third_write['parent'] ?? null )
	&& 1 === Free_Library_Public_Cache_Completion::$calls
	&& array( $bulk_uncertain_db ) === Free_Library_Public_Cache_Completion::$drivers
	&& $before_bulk_uncertain_bumps + 1 === $GLOBALS['taxonomy_rest_cache_bumps']
	&& array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ) === taxonomy_rest_transaction_control_queries( $bulk_uncertain_db )
	&& array() !== $bulk_uncertain_db->suppression_history
	&& false === $bulk_uncertain_db->in_transaction,
	'A zero third bulk acknowledgment must retain the root and child, stop before later terms, avoid stale insert-ID reuse, and complete cache on the captured owner once.'
);
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the primary database after this focused isolated sequence.
$GLOBALS['wpdb'] = $bulk_uncertain_original_db;
Free_Library_Public_Cache_Completion::reset();

// The shared scalar reader owns malformed-diagnostic admission; these callers
// must stop before a new write, preserving only confirmed earlier bulk inserts.
foreach ( array(
	array(
		'operation' => 'add',
		'failures'  => array( '0' ),
		'retained'  => 0,
		'reads'     => 1,
	),
	array(
		'operation' => 'bulk',
		'failures'  => array( null, null, '0' ),
		'retained'  => 0,
		'reads'     => 3,
	),
	array(
		'operation' => 'bulk',
		'failures'  => array( null, null, null, null, null, '0' ),
		'retained'  => 1,
		'reads'     => 6,
	),
) as $slug_case ) {
	taxonomy_rest_prepare_bulk_failure_fixture();
	$slug_db                        = $GLOBALS['wpdb'];
	$before_slug_bumps              = $GLOBALS['taxonomy_rest_cache_bumps'];
	$before_slug_controls           = $slug_db->transaction_controls;
	$before_slug_suppression        = $slug_db->suppression_history;
	$slug_db->get_var_failure_queue = $slug_case['failures'];
	if ( 'add' === $slug_case['operation'] ) {
		$slug_failure = $controller->create_term(
			new Taxonomy_REST_Request(
				array(
					'taxonomy'  => 'type',
					'term_name' => 'Strict scalar lookup failure',
				)
			)
		);
	} else {
		$slug_failure = $controller->bulk_add_terms(
			new Taxonomy_REST_Request(
				array(
					'taxonomy' => 'content_category',
					'terms'    => array(
						array(
							'name'  => 'First scalar caller term',
							'level' => 0,
						),
						array(
							'name'  => 'Later scalar caller term',
							'level' => 0,
						),
						array(
							'name'  => 'Unreached scalar caller term',
							'level' => 0,
						),
					),
				)
			)
		);
	}
	taxonomy_rest_assert(
		taxonomy_rest_error_is( $slug_failure, 'db_error', 500 )
		&& count( $slug_db->terms ) === $slug_case['retained']
		&& count( $slug_db->writes ) === $slug_case['retained']
		&& count( taxonomy_rest_scalar_history( $slug_db ) ) === $slug_case['reads']
		&& $before_slug_bumps + $slug_case['retained'] === $GLOBALS['taxonomy_rest_cache_bumps']
		&& ( 1 === $slug_case['retained'] ? array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === taxonomy_rest_transaction_control_queries( $slug_db ) : $before_slug_controls === $slug_db->transaction_controls )
		&& ( 1 === $slug_case['retained'] ? array() !== $slug_db->suppression_history && ! $slug_db->suppress_errors_state : $before_slug_suppression === $slug_db->suppression_history ),
		'Add/bulk slug callers must consume the checked failure before a new write and preserve prior bulk inserts/cache behavior.'
	);
	if ( 1 === $slug_case['retained'] ) {
		$retained_slug_term = reset( $slug_db->terms );
		taxonomy_rest_assert( 'First scalar caller term' === $retained_slug_term['name'] && 'first-scalar-caller-term' === $retained_slug_term['slug'] && 0 === (int) $retained_slug_term['parent'], 'A later scalar lookup failure must retain the exact first bulk term without creating later terms.' );
	}
}

$GLOBALS['wpdb']->terms[30]    = taxonomy_rest_term( 30, 'type', 'Collision', 'collision' );
$before_collision_create_bumps = $GLOBALS['taxonomy_rest_cache_bumps'];
$collision_created             = $controller->create_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'term_name' => 'Collision',
		)
	)
);
$collision_id                  = (int) $collision_created->data['id'];
taxonomy_rest_assert( $collision_created instanceof WP_REST_Response && 201 === $collision_created->status && 'collision-2' === $GLOBALS['wpdb']->terms[ $collision_id ]['slug'] && $before_collision_create_bumps + 1 === $GLOBALS['taxonomy_rest_cache_bumps'], 'Add slug collision suffixing must remain successful after the database error boundary changes.' );

$GLOBALS['wpdb']->terms[40]      = taxonomy_rest_term( 40, 'type', 'Zero Row Update', 'zero-row-update' );
$before_zero_row_update_bumps    = $GLOBALS['taxonomy_rest_cache_bumps'];
$before_zero_row_update_name     = $GLOBALS['wpdb']->terms[40]['name'];
$GLOBALS['wpdb']->update_results = array( 0 );
$zero_row_update                 = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'id'        => 40,
			'term_name' => 'Must Not Persist',
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $zero_row_update, 'db_error', 500 ) && $before_zero_row_update_bumps === $GLOBALS['taxonomy_rest_cache_bumps'] && $before_zero_row_update_name === $GLOBALS['wpdb']->terms[40]['name'], 'A zero-row edit whose submitted state does not match must fail without a cache bump or mutation.' );

$blocked_guards = array(
	array(
		'item_id' => 501,
		'guard'   => new WP_Error( 'library_item_managed_by_lms', 'owned', array( 'status' => 409 ) ),
	),
	array(
		'item_id' => 502,
		'guard'   => new WP_Error( 'library_item_managed_by_lms', 'legacy-owned', array( 'status' => 409 ) ),
	),
	array(
		'item_id' => 503,
		'guard'   => new WP_Error( 'library_item_lms_marker_reconciliation_required', 'ambiguous', array( 'status' => 409 ) ),
	),
	array(
		'item_id' => 501,
		'guard'   => false,
	),
	array(
		'item_id' => 501,
		'guard'   => 'malformed-policy-result',
	),
);
foreach ( $blocked_guards as $blocked_case_index => $blocked_case ) {
	taxonomy_rest_prepare_delete_fixture();
	$blocked_item_id = $blocked_case['item_id'];
	$blocked_guard   = $blocked_case['guard'];
	$GLOBALS['taxonomy_rest_item_guards'][ $blocked_item_id ] = $blocked_guard;
	if ( 0 === $blocked_case_index ) {
		$GLOBALS['wpdb']->control_result_overrides['ROLLBACK AND NO CHAIN NO RELEASE'] = 1;
	}
	$before_state         = taxonomy_rest_delete_fixture_state();
	$response             = $controller->delete_term(
		new Taxonomy_REST_Request(
			array(
				'taxonomy' => 'type',
				'id'       => 50,
			)
		)
	);
	$expected_code        = $blocked_guard instanceof WP_Error ? $blocked_guard->get_error_code() : 'db_error';
	$expected_status      = $blocked_guard instanceof WP_Error ? 409 : 500;
	$expected_guard_calls = array_slice( array( 501, 502, 503 ), 0, array_search( $blocked_item_id, array( 501, 502, 503 ), true ) + 1 );
	taxonomy_rest_assert( taxonomy_rest_error_is( $response, $expected_code, $expected_status ), 'Owned, legacy-owned and ambiguous policy errors must retain 409, while false and malformed policy values fail closed.' );
	taxonomy_rest_assert( $expected_guard_calls === $GLOBALS['taxonomy_rest_guard_calls'] && $before_state === taxonomy_rest_delete_fixture_state() && 0 === count( $GLOBALS['wpdb']->writes ) && 0 === $GLOBALS['taxonomy_rest_cache_bumps'] && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', taxonomy_rest_transaction_control_queries( $GLOBALS['wpdb'] ), true ) && ! $GLOBALS['wpdb']->in_transaction && array() === $GLOBALS['wpdb']->savepoints, 'A denied policy result must roll back only its owned transaction and leave all item, relationship and image rows unchanged.' );
	taxonomy_rest_assert( taxonomy_rest_transaction_control_results_are_ints( $GLOBALS['wpdb'] ) && $GLOBALS['wpdb'] === $GLOBALS['taxonomy_rest_primary_db'], 'Policy failures must use acknowledged integer transaction controls and keep the original global database owner current.' );
}

taxonomy_rest_prepare_delete_fixture();
$GLOBALS['taxonomy_rest_item_guards']                                        = array(
	501 => true,
	502 => true,
	503 => true,
);
$GLOBALS['wpdb']->connection_id_value                                        = '41001';
$GLOBALS['wpdb']->control_result_overrides['START TRANSACTION']              = 1;
$GLOBALS['wpdb']->control_result_overrides['COMMIT AND NO CHAIN NO RELEASE'] = 1;
$before_success_state = taxonomy_rest_delete_fixture_state();
$allowed_delete       = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 50,
		)
	)
);
taxonomy_rest_assert( $allowed_delete instanceof WP_REST_Response && 200 === $allowed_delete->status && array() === $GLOBALS['wpdb']->relationships && ! isset( $GLOBALS['wpdb']->terms[50] ), 'Linked and standalone related items must remain deletable through the existing writable boundary.' );
$expected_term_lock    = array( 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s FOR UPDATE', array( 'wp_free_library_terms', 50, 'type' ) );
$expected_related_lock = array( 'SELECT i.* FROM %i i INNER JOIN %i r ON r.item_id = i.id WHERE r.term_id = %d ORDER BY i.id ASC FOR UPDATE', array( 'wp_free_library_items', 'wp_free_library_term_relationships', 50 ) );
taxonomy_rest_assert( in_array( $expected_term_lock, $GLOBALS['wpdb']->prepare_history, true ) && in_array( $expected_related_lock, $GLOBALS['wpdb']->prepare_history, true ), 'Deletion must preserve exact lock SQL placeholders and bind canonical table names, term ID and taxonomy as separate prepared values.' );
taxonomy_rest_assert( array( 501, 502, 503 ) === $GLOBALS['taxonomy_rest_guard_calls'] && count( $GLOBALS['taxonomy_rest_guard_items'] ) === 3 && is_object( $GLOBALS['taxonomy_rest_guard_items'][0] ) && 'Linked item' === $GLOBALS['taxonomy_rest_guard_items'][0]->title && 9501 === $GLOBALS['taxonomy_rest_guard_items'][0]->cover_image_id && 'Third item' === $GLOBALS['taxonomy_rest_guard_items'][2]->title, 'The policy boundary must receive complete related item rows in ascending ID order.' );
$success_controls      = taxonomy_rest_transaction_control_queries( $GLOBALS['wpdb'] );
$success_commit_index  = array_search( 'COMMIT AND NO CHAIN NO RELEASE', $GLOBALS['wpdb']->queries, true );
$success_cache_history = end( $GLOBALS['taxonomy_rest_cache_history'] );
taxonomy_rest_assert(
	array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === $success_controls && taxonomy_rest_transaction_control_results_are_ints( $GLOBALS['wpdb'] ) && $GLOBALS['wpdb']->connection_reads && array_reduce(
		$GLOBALS['wpdb']->connection_reads,
		static function ( $valid, $read ) {
			return $valid && in_array( $read['value'], array( 41001, '41001' ), true );
		},
		true
	),
	'Successful deletion must accept actual integer zero and one controls and canonical native connection IDs.'
);
taxonomy_rest_assert(
	array(
		array(
			'table'  => 'wp_free_library_term_relationships',
			'result' => 1,
		),
		array(
			'table'  => 'wp_free_library_terms',
			'result' => 1,
		),
	) === $GLOBALS['wpdb']->delete_result_history,
	'Successful deletion must accept a nonnegative integer relationship result and require an exact integer one for the term row.'
);
taxonomy_rest_assert( is_int( $success_commit_index ) && $success_commit_index < $success_cache_history[0] && array( count( $GLOBALS['wpdb']->queries ), 2 ) === $success_cache_history && 1 === $GLOBALS['taxonomy_rest_cache_bumps'] && ! $GLOBALS['wpdb']->in_transaction && array() === $GLOBALS['wpdb']->savepoints, 'The cache may bump once only after the committed transaction is idle and its retained savepoint is gone.' );
taxonomy_rest_assert( $before_success_state[2] === $GLOBALS['wpdb']->items && $before_success_state[3] === $GLOBALS['wpdb']->images && $GLOBALS['wpdb'] === $GLOBALS['taxonomy_rest_primary_db'] && false === $GLOBALS['wpdb']->suppress_errors_state, 'Deletion must preserve item/image rows, retain global ownership and restore database error suppression.' );

taxonomy_rest_prepare_delete_fixture();
$GLOBALS['wpdb']->terms[50]['taxonomy']      = 'collection_type';
$GLOBALS['wpdb']->collection_term_references = array( (object) array( 'id' => 61 ) );
$GLOBALS['wpdb']->connection_id_value        = '41001';
$GLOBALS['wpdb']->control_result_overrides['START TRANSACTION'] = 1;
$in_use_writes_before                       = count( $GLOBALS['wpdb']->writes );
$in_use_delete                              = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'collection_type',
			'id'       => 50,
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $in_use_delete, 'term_in_use', 409 ), 'A collection type still named by a collection is refused with 409.' );
taxonomy_rest_assert( $in_use_writes_before === count( $GLOBALS['wpdb']->writes ) && isset( $GLOBALS['wpdb']->terms[50] ) && ! $GLOBALS['wpdb']->in_transaction && array() === $GLOBALS['wpdb']->savepoints, 'The refusal rolls back before any delete write and keeps the term.' );

taxonomy_rest_prepare_delete_fixture();
$GLOBALS['wpdb']->terms[50]['taxonomy']                                    = 'collection_type';
$GLOBALS['wpdb']->connection_id_value                                      = '41001';
$GLOBALS['wpdb']->control_result_overrides['START TRANSACTION']            = 1;
$GLOBALS['wpdb']->control_result_overrides['COMMIT AND NO CHAIN NO RELEASE'] = 1;
$GLOBALS['taxonomy_rest_item_guards']                                      = array(
	501 => true,
	502 => true,
	503 => true,
);
$unused_type_delete = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'collection_type',
			'id'       => 50,
		)
	)
);
taxonomy_rest_assert( $unused_type_delete instanceof WP_REST_Response && 200 === $unused_type_delete->status && ! isset( $GLOBALS['wpdb']->terms[50] ), 'An unreferenced collection type is still deletable.' );

foreach ( array( 'false', 'throw' ) as $completion_mode ) {
	taxonomy_rest_prepare_delete_fixture();
	$completion_db                           = $GLOBALS['wpdb'];
	$GLOBALS['taxonomy_rest_item_guards']    = array(
		501 => true,
		502 => true,
		503 => true,
	);
	$completion_db->connection_id_value      = '41001';
	$completion_db->control_result_overrides = array(
		'START TRANSACTION'              => 1,
		'COMMIT AND NO CHAIN NO RELEASE' => 1,
	);
	$completion_state_before                 = taxonomy_rest_delete_fixture_state( $completion_db );
	Free_Library_Public_Cache_Completion::reset();
	if ( 'false' === $completion_mode ) {
		Free_Library_Public_Cache_Completion::$result = false;
	} else {
		Free_Library_Public_Cache_Completion::$throws = true;
	}
	$completion_delete       = $controller->delete_term(
		new Taxonomy_REST_Request(
			array(
				'taxonomy' => 'type',
				'id'       => 50,
			)
		)
	);
	$completion_term_history = array(
		array(
			'table'  => 'wp_free_library_term_relationships',
			'result' => 1,
		),
		array(
			'table'  => 'wp_free_library_terms',
			'result' => 1,
		),
	);
	taxonomy_rest_assert(
		$completion_delete instanceof WP_REST_Response
		&& 200 === $completion_delete->status
		&& 50 === (int) $completion_delete->data['id']
		&& 'Term deleted successfully.' === $completion_delete->data['message']
		&& ! isset( $completion_db->terms[50] )
		&& array() === $completion_db->relationships
		&& $completion_state_before[2] === $completion_db->items
		&& $completion_state_before[3] === $completion_db->images,
		'Successful deletion must retain its response and exact committed row effects when cache completion ' . $completion_mode . 's.'
	);
	taxonomy_rest_assert(
		array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === taxonomy_rest_transaction_control_queries( $completion_db )
		&& array( 1, 1 ) === array_column( $completion_db->transaction_controls, 'result' )
		&& $completion_term_history === $completion_db->delete_result_history
		&& 1 === count( $completion_db->relationship_deletes )
		&& 1 === count( $completion_db->deletes )
		&& 2 === count( $completion_db->writes )
		&& ! $completion_db->in_transaction
		&& array() === $completion_db->savepoints
		&& $GLOBALS['wpdb'] === $completion_db,
		'Successful deletion must commit once on the captured driver without retry or compensation when cache completion ' . $completion_mode . 's.'
	);
	taxonomy_rest_assert(
		1 === Free_Library_Public_Cache_Completion::$calls
		&& array( $completion_db ) === Free_Library_Public_Cache_Completion::$drivers
		&& 0 === $GLOBALS['taxonomy_rest_cache_bumps']
		&& array() === $GLOBALS['taxonomy_rest_cache_history'],
		'Cache completion ' . $completion_mode . ' must not alter the successful deletion response, retry or bump raw cache state.'
	);
}
Free_Library_Public_Cache_Completion::reset();

taxonomy_rest_prepare_delete_fixture();
$GLOBALS['wpdb']->relationships              = array();
$GLOBALS['wpdb']->relationship_delete_result = 0;
$before_empty_related_state                  = taxonomy_rest_delete_fixture_state();
$empty_related_delete                        = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 50,
		)
	)
);
taxonomy_rest_assert(
	$empty_related_delete instanceof WP_REST_Response && 200 === $empty_related_delete->status && ! isset( $GLOBALS['wpdb']->terms[50] ) && array() === $GLOBALS['wpdb']->relationships && 1 === count( $GLOBALS['wpdb']->relationship_deletes ) && array( 'term_id' => 50 ) === $GLOBALS['wpdb']->relationship_deletes[0] && array(
		array(
			'table'  => 'wp_free_library_term_relationships',
			'result' => 0,
		),
		array(
			'table'  => 'wp_free_library_terms',
			'result' => 1,
		),
	) === $GLOBALS['wpdb']->delete_result_history,
	'An empty related-item list and a valid zero-row relationship cleanup must preserve successful term deletion.'
);
taxonomy_rest_assert( array() === $GLOBALS['taxonomy_rest_guard_calls'] && $before_empty_related_state[2] === $GLOBALS['wpdb']->items && $before_empty_related_state[3] === $GLOBALS['wpdb']->images && 1 === $GLOBALS['taxonomy_rest_cache_bumps'], 'An empty related-item list must skip policy calls while retaining item/image data and the established cache result.' );
taxonomy_rest_assert( array( 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ) === taxonomy_rest_transaction_control_queries( $GLOBALS['wpdb'] ) && array( 0, 0 ) === array_column( $GLOBALS['wpdb']->transaction_controls, 'result' ), 'The empty-list success path must accept actual integer-zero transaction controls.' );

taxonomy_rest_prepare_delete_fixture();
unset( $GLOBALS['wpdb']->terms[50] );
$before_missing_term_state = taxonomy_rest_delete_fixture_state();
$missing_delete            = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 50,
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $missing_delete, 'term_not_found', 404 ) && $before_missing_term_state === taxonomy_rest_delete_fixture_state() && 0 === count( $GLOBALS['wpdb']->writes ) && 0 === $GLOBALS['taxonomy_rest_cache_bumps'], 'A clean absent locked term must preserve the established 404 after confirmed owned cleanup.' );
taxonomy_rest_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', taxonomy_rest_transaction_control_queries( $GLOBALS['wpdb'] ), true ) && ! $GLOBALS['wpdb']->in_transaction && array() === $GLOBALS['wpdb']->savepoints, 'The clean absent-term response must follow an acknowledged rollback of the controller-owned marker.' );

taxonomy_rest_prepare_delete_fixture();
$caller_db = $GLOBALS['wpdb'];
$caller_db->start_caller_transaction( 'caller_witness' );
$caller_before_state    = taxonomy_rest_delete_fixture_state( $caller_db );
$caller_before_controls = count( $caller_db->transaction_controls );
$caller_before_writes   = count( $caller_db->writes );
$caller_response        = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 50,
		)
	)
);
$caller_controls_after  = array_slice( $caller_db->transaction_controls, $caller_before_controls );
taxonomy_rest_assert( taxonomy_rest_error_is( $caller_response, 'db_error', 500 ) && array() === $caller_controls_after && $caller_before_writes === count( $caller_db->writes ) && 0 === $GLOBALS['taxonomy_rest_cache_bumps'], 'A caller-owned transaction must be refused without controller START, COMMIT, ROLLBACK, DML or cache changes.' );
taxonomy_rest_assert( $caller_before_state === taxonomy_rest_delete_fixture_state( $caller_db ) && $caller_db->in_transaction && array( 'caller_witness' ) === array_keys( $caller_db->savepoints ) && $GLOBALS['wpdb'] === $caller_db, 'Refusal must preserve the caller transaction and its rollback witness on the current global database object.' );
$caller_db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
taxonomy_rest_assert( ! $caller_db->in_transaction && $caller_before_state === taxonomy_rest_delete_fixture_state( $caller_db ), 'The caller must still be able to roll back its preserved transaction after refusal.' );

taxonomy_rest_prepare_delete_fixture();
$GLOBALS['wpdb']->unknown_transaction_state = true;
$unknown_state_db                           = $GLOBALS['wpdb'];
$unknown_state_response                     = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 50,
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $unknown_state_response, 'db_error', 500 ) && array() === $unknown_state_db->transaction_controls && 0 === count( $unknown_state_db->writes ) && 0 === $GLOBALS['taxonomy_rest_cache_bumps'] && ! $unknown_state_db->in_transaction, 'Unknown shared transaction state must refuse deletion without transaction controls, writes or cache changes.' );
taxonomy_rest_assert( false === $unknown_state_db->suppress_errors_state && '' === $unknown_state_db->last_error, 'An unknown state probe must restore suppression and clear only its own string diagnostic.' );

$failure_cases = array(
	array(
		'label'    => 'malformed connection ID',
		'fault'    => 'connection_id',
		'rollback' => false,
		'active'   => false,
		'writes'   => 0,
	),
	array(
		'label'    => 'false transaction start',
		'fault'    => 'start_false',
		'rollback' => false,
		'active'   => false,
		'writes'   => 0,
	),
	array(
		'label'    => 'string transaction start acknowledgment',
		'fault'    => 'start_string',
		'rollback' => false,
		'active'   => true,
		'writes'   => 0,
	),
	array(
		'label'    => 'throwing transaction start',
		'fault'    => 'start_throw',
		'rollback' => false,
		'active'   => false,
		'writes'   => 0,
	),
	array(
		'label'    => 'failed owned savepoint',
		'fault'    => 'savepoint_false',
		'rollback' => false,
		'active'   => true,
		'writes'   => 0,
	),
	array(
		'label'    => 'locked term SQL failure',
		'fault'    => 'lock_error',
		'rollback' => true,
		'active'   => false,
		'writes'   => 0,
	),
	array(
		'label'    => 'false locked term result',
		'fault'    => 'lock_false',
		'rollback' => true,
		'active'   => false,
		'writes'   => 0,
	),
	array(
		'label'    => 'malformed locked term row',
		'fault'    => 'lock_malformed',
		'rollback' => true,
		'active'   => false,
		'writes'   => 0,
	),
	array(
		'label'    => 'malformed non-string term diagnostic',
		'fault'    => 'lock_nonstring_error',
		'rollback' => false,
		'active'   => true,
		'writes'   => 0,
	),
	array(
		'label'    => 'throwing writable policy',
		'fault'    => 'policy_throw',
		'rollback' => true,
		'active'   => false,
		'writes'   => 0,
	),
	array(
		'label'    => 'related item SQL failure',
		'fault'    => 'related_error',
		'rollback' => true,
		'active'   => false,
		'writes'   => 0,
	),
	array(
		'label'    => 'malformed related item rows',
		'fault'    => 'related_malformed',
		'rollback' => true,
		'active'   => false,
		'writes'   => 0,
	),
	array(
		'label'    => 'false relationship deletion',
		'fault'    => 'relationship_false',
		'rollback' => true,
		'active'   => false,
		'writes'   => 1,
	),
	array(
		'label'    => 'relationship delete SQL failure',
		'fault'    => 'relationship_error',
		'rollback' => true,
		'active'   => false,
		'writes'   => 1,
	),
	array(
		'label'    => 'string relationship deletion result',
		'fault'    => 'relationship_string',
		'rollback' => true,
		'active'   => false,
		'writes'   => 1,
	),
	array(
		'label'    => 'negative relationship deletion result',
		'fault'    => 'relationship_negative',
		'rollback' => true,
		'active'   => false,
		'writes'   => 1,
	),
	array(
		'label'    => 'zero-row term deletion',
		'fault'    => 'term_zero',
		'rollback' => true,
		'active'   => false,
		'writes'   => 2,
	),
	array(
		'label'    => 'false term deletion',
		'fault'    => 'term_false',
		'rollback' => true,
		'active'   => false,
		'writes'   => 2,
	),
	array(
		'label'    => 'string term deletion result',
		'fault'    => 'term_string',
		'rollback' => true,
		'active'   => false,
		'writes'   => 2,
	),
	array(
		'label'    => 'boolean term deletion result',
		'fault'    => 'term_boolean',
		'rollback' => true,
		'active'   => false,
		'writes'   => 2,
	),
	array(
		'label'    => 'false transaction commit before completion',
		'fault'    => 'commit_false',
		'rollback' => true,
		'active'   => false,
		'writes'   => 2,
	),
);
foreach ( $failure_cases as $failure_case ) {
	taxonomy_rest_prepare_delete_fixture();
	$failure_db = $GLOBALS['wpdb'];
	switch ( $failure_case['fault'] ) {
		case 'connection_id':
			$failure_db->connection_id_value = '041001';
			break;
		case 'start_false':
			$failure_db->fail_start = true;
			break;
		case 'start_string':
			$failure_db->control_result_overrides['START TRANSACTION']  = '0';
			$failure_db->control_execute_overrides['START TRANSACTION'] = true;
			break;
		case 'start_throw':
			$failure_db->control_throws[] = 'START TRANSACTION';
			break;
		case 'savepoint_false':
			$failure_db->owned_savepoint_result_set = true;
			$failure_db->owned_savepoint_result     = false;
			$failure_db->owned_savepoint_executes   = false;
			break;
		case 'lock_error':
			$failure_db->fail_lock = true;
			break;
		case 'lock_false':
			$failure_db->lock_result_set = true;
			$failure_db->lock_result     = false;
			break;
		case 'lock_malformed':
			$failure_db->lock_result_set = true;
			$failure_db->lock_result     = (object) array( 'term_id' => 0 );
			break;
		case 'lock_nonstring_error':
			$failure_db->lock_result_set = true;
			$failure_db->lock_result     = false;
			$failure_db->lock_error      = array( 'unexpected' );
			break;
		case 'policy_throw':
			$GLOBALS['taxonomy_rest_item_guards'][501] = static function () {
				throw new RuntimeException( 'Synthetic policy failure.' );
			};
			break;
		case 'related_error':
			$failure_db->fail_related = true;
			break;
		case 'related_malformed':
			$failure_db->related_result_set = true;
			$failure_db->related_result     = array( (object) array( 'id' => 0 ) );
			break;
		case 'relationship_false':
			$failure_db->relationship_delete_result = false;
			break;
		case 'relationship_error':
			$failure_db->fail_relationship_delete = true;
			break;
		case 'relationship_string':
			$failure_db->relationship_delete_result = '3';
			break;
		case 'relationship_negative':
			$failure_db->relationship_delete_result = -1;
			break;
		case 'term_zero':
			$failure_db->term_delete_result = 0;
			break;
		case 'term_false':
			$failure_db->term_delete_result = false;
			break;
		case 'term_string':
			$failure_db->term_delete_result = '1';
			break;
		case 'term_boolean':
			$failure_db->term_delete_result = true;
			break;
		case 'commit_false':
			$failure_db->fail_commit = true;
			break;
	}
	$before_failure_state = taxonomy_rest_delete_fixture_state( $failure_db );
	$response             = $controller->delete_term(
		new Taxonomy_REST_Request(
			array(
				'taxonomy' => 'type',
				'id'       => 50,
			)
		)
	);
	$failure_controls     = taxonomy_rest_transaction_control_queries( $failure_db );
	taxonomy_rest_assert( taxonomy_rest_error_is( $response, 'db_error', 500 ), $failure_case['label'] . ' must fail with a generic non-leaking 500.' );
	taxonomy_rest_assert( $before_failure_state === taxonomy_rest_delete_fixture_state( $failure_db ) && $failure_case['writes'] === count( $failure_db->writes ) && 0 === $GLOBALS['taxonomy_rest_cache_bumps'], $failure_case['label'] . ' must stop at its boundary and preserve all term, relationship, item and image rows without cache invalidation.' );
	if ( $failure_case['rollback'] ) {
		taxonomy_rest_assert( in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $failure_controls, true ) && ! $failure_db->in_transaction && array() === $failure_db->savepoints && '' === $failure_db->last_error, $failure_case['label'] . ' must roll back only after the original retained marker is positively proved and clear a recoverable string diagnostic.' );
	} else {
		taxonomy_rest_assert( ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $failure_controls, true ) && $failure_case['active'] === $failure_db->in_transaction, $failure_case['label'] . ' must never roll back an unproved or malformed transaction owner.' );
	}
	taxonomy_rest_assert( false === $failure_db->suppress_errors_state && $GLOBALS['wpdb'] === $failure_db, $failure_case['label'] . ' must restore native error suppression and retain the current global database object.' );
}

taxonomy_rest_prepare_delete_fixture();
$original_db    = $GLOBALS['wpdb'];
$original_state = taxonomy_rest_delete_fixture_state( $original_db );
$foreign_db     = new Taxonomy_REST_WPDB();
$foreign_db->start_caller_transaction( 'foreign_witness' );
$foreign_controls_before                   = $foreign_db->transaction_controls;
$GLOBALS['taxonomy_rest_item_guards'][501] = static function ( $item ) use ( $foreign_db ) {
	$GLOBALS['wpdb'] = $foreign_db;
	return true;
};
$rebound_response                          = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 50,
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $rebound_response, 'db_error', 500 ) && $original_state === taxonomy_rest_delete_fixture_state( $original_db ) && ! $original_db->in_transaction && array() === $original_db->savepoints && 0 === count( $original_db->writes ), 'A policy rebind must clean the original owned transaction and refuse the operation without a cache bump.' );
taxonomy_rest_assert( $GLOBALS['wpdb'] === $foreign_db && $foreign_db->in_transaction && array( 'foreign_witness' ) === array_keys( $foreign_db->savepoints ) && $foreign_controls_before === $foreign_db->transaction_controls && 0 === count( $foreign_db->writes ) && 0 === $GLOBALS['taxonomy_rest_cache_bumps'], 'Cleanup after rebind must leave the replacement database and its foreign transaction witness untouched.' );

taxonomy_rest_prepare_delete_fixture();
$same_handle_db                            = $GLOBALS['wpdb'];
$same_handle_state                         = taxonomy_rest_delete_fixture_state( $same_handle_db );
$GLOBALS['taxonomy_rest_item_guards'][501] = static function ( $item ) use ( $same_handle_db ) {
	$same_handle_db->query( 'COMMIT AND NO CHAIN NO RELEASE' );
	$same_handle_db->start_caller_transaction( 'same_handle_successor_witness' );
	return true;
};
$same_handle_response                      = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 50,
		)
	)
);
$same_handle_controls                      = taxonomy_rest_transaction_control_queries( $same_handle_db );
$successor_start                           = array_search( 'START TRANSACTION', array_slice( $same_handle_controls, 2 ), true );
taxonomy_rest_assert( taxonomy_rest_error_is( $same_handle_response, 'db_error', 500 ) && $same_handle_state === taxonomy_rest_delete_fixture_state( $same_handle_db ) && 0 === count( $same_handle_db->writes ) && 0 === $GLOBALS['taxonomy_rest_cache_bumps'], 'A callback that commits and starts a successor transaction must stop before later writes or cache invalidation.' );
taxonomy_rest_assert( $same_handle_db->in_transaction && array( 'same_handle_successor_witness' ) === array_keys( $same_handle_db->savepoints ) && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $same_handle_controls, true ) && false !== $successor_start, 'The missing retained marker must prevent rollback of the same-handle successor transaction.' );

taxonomy_rest_prepare_delete_fixture();
$reconnected_db                            = $GLOBALS['wpdb'];
$reconnected_state                         = taxonomy_rest_delete_fixture_state( $reconnected_db );
$GLOBALS['taxonomy_rest_item_guards'][501] = static function ( $item ) use ( $reconnected_db ) {
	$reconnected_db->reconnect( '41002' );
	$reconnected_db->start_caller_transaction( 'reconnected_successor_witness' );
	return true;
};
$reconnected_response                      = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 50,
		)
	)
);
$reconnected_controls                      = taxonomy_rest_transaction_control_queries( $reconnected_db );
$reconnected_connection_values             = array_column( $reconnected_db->connection_reads, 'value' );
taxonomy_rest_assert( taxonomy_rest_error_is( $reconnected_response, 'db_error', 500 ) && $reconnected_state === taxonomy_rest_delete_fixture_state( $reconnected_db ) && 0 === count( $reconnected_db->writes ) && 0 === $GLOBALS['taxonomy_rest_cache_bumps'], 'A same-object reconnect must stop before writes and cache invalidation.' );
taxonomy_rest_assert( $GLOBALS['wpdb'] === $reconnected_db && $reconnected_db->in_transaction && array( 'reconnected_successor_witness' ) === array_keys( $reconnected_db->savepoints ) && ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', $reconnected_controls, true ) && ( in_array( 41001, $reconnected_connection_values, true ) || in_array( '41001', $reconnected_connection_values, true ) ) && in_array( '41002', $reconnected_connection_values, true ), 'A reconnect and successor transaction on the same object must retain its new native connection and witness.' );

taxonomy_rest_prepare_delete_fixture();
$commit_ack_db                        = $GLOBALS['wpdb'];
$commit_ack_before_state              = taxonomy_rest_delete_fixture_state( $commit_ack_db );
$GLOBALS['taxonomy_rest_item_guards'] = array(
	501 => true,
	502 => true,
	503 => true,
);
$commit_ack_db->control_result_overrides['COMMIT AND NO CHAIN NO RELEASE'] = '0';
$commit_ack_response = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 50,
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $commit_ack_response, 'db_error', 500 ) && ! isset( $commit_ack_db->terms[50] ) && array() === $commit_ack_db->relationships && ! $commit_ack_db->in_transaction && 0 === $GLOBALS['taxonomy_rest_cache_bumps'], 'A malformed acknowledgment after an actual commit must return 500 without cache invalidation and retain completed effects.' );
taxonomy_rest_assert( ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', taxonomy_rest_transaction_control_queries( $commit_ack_db ), true ) && $commit_ack_db->images === $commit_ack_before_state[3] && $commit_ack_db->items === $commit_ack_before_state[2], 'A bad commit acknowledgment must not claim rollback of committed term and relationship changes or alter item/image rows.' );

taxonomy_rest_prepare_delete_fixture();
$rollback_ack_db = $GLOBALS['wpdb'];
$rollback_ack_db->control_result_overrides['ROLLBACK AND NO CHAIN NO RELEASE'] = '0';
$GLOBALS['taxonomy_rest_item_guards'][501]                                     = new WP_Error( 'library_item_managed_by_lms', 'owned', array( 'status' => 409 ) );
$rollback_ack_before   = taxonomy_rest_delete_fixture_state( $rollback_ack_db );
$rollback_ack_response = $controller->delete_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'type',
			'id'       => 50,
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $rollback_ack_response, 'db_error', 500 ) && $rollback_ack_before === taxonomy_rest_delete_fixture_state( $rollback_ack_db ) && ! $rollback_ack_db->in_transaction && 0 === $GLOBALS['taxonomy_rest_cache_bumps'], 'A malformed rollback acknowledgment must turn an otherwise forwardable 409 into a generic 500.' );

taxonomy_rest_prepare_delete_fixture();
$GLOBALS['wpdb']->fail_edit_preflight = true;
$edit_lookup_failure                  = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'id'        => 50,
			'term_name' => 'Still not changed',
		)
	)
);
taxonomy_rest_assert( taxonomy_rest_error_is( $edit_lookup_failure, 'db_error', 500 ) && 0 === count( $GLOBALS['wpdb']->writes ) && 0 === $GLOBALS['taxonomy_rest_cache_bumps'], 'Edit term preflight database failures must return 500 before mutation or cache invalidation.' );

taxonomy_rest_prepare_bulk_failure_fixture();
$GLOBALS['wpdb']->fail_edit_preflight = false;
$canonical                            = $controller->create_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'    => 'content_category',
			'name'        => 'Canonical term',
			'description' => 'Exact description',
			'parent'      => 0,
		)
	)
);
taxonomy_rest_assert( $canonical instanceof WP_REST_Response && 201 === $canonical->status, 'Canonical public term fields must reach the real create callback.' );
$canonical_id = $canonical->data['id'];
taxonomy_rest_assert( 'Canonical term' === $GLOBALS['wpdb']->terms[ $canonical_id ]['name'] && 'Exact description' === $GLOBALS['wpdb']->terms[ $canonical_id ]['description'], 'Canonical fields must persist with their advertised meaning.' );
$canonical_edit = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'    => 'content_category',
			'id'          => $canonical_id,
			'name'        => 'Changed term',
			'description' => '',
			'parent'      => '0',
		)
	)
);
taxonomy_rest_assert( $canonical_edit instanceof WP_REST_Response && 200 === $canonical_edit->status, 'Canonical fields must reach the real update callback.' );
$overflow_parent_value = (string) PHP_INT_MAX . '0';
foreach ( array(
	array(
		'name'      => 'One',
		'term_name' => 'Another',
	),
	array( 'name' => null ),
	array(
		'name'   => 'Valid',
		'parent' => -1,
	),
	array(
		'name'   => 'Valid',
		'parent' => null,
	),
	array(
		'name'   => 'Valid',
		'parent' => true,
	),
	array(
		'name'   => 'Valid',
		'parent' => 1.0,
	),
	array(
		'name'   => 'Valid',
		'parent' => 'not-a-number',
	),
	array(
		'name'   => 'Valid',
		'parent' => '01',
	),
	array(
		'name'   => 'Valid',
		'parent' => $overflow_parent_value,
	),
	array(
		'name'        => 'Valid',
		'parent'      => 7,
		'term_parent' => '8',
	),
	array(
		'name'        => 'Valid',
		'description' => array(),
	),
	array( 'description' => 'No required name' ),
) as $invalid ) {
	$before_writes  = count( $GLOBALS['wpdb']->writes );
	$before_queries = count( $GLOBALS['wpdb']->queries );
	$response       = $controller->create_term( new Taxonomy_REST_Request( array_merge( array( 'taxonomy' => 'content_category' ), $invalid ) ) );
	taxonomy_rest_assert( taxonomy_rest_error_is( $response, 'bad_request', 400 ) && count( $GLOBALS['wpdb']->writes ) === $before_writes && count( $GLOBALS['wpdb']->queries ) === $before_queries, 'Invalid or conflicting canonical fields must be refused before reads or writes.' );
}
$normalized_parent_cases = array(
	array(
		'input'    => 0,
		'expected' => 0,
	),
	array(
		'input'    => '0',
		'expected' => 0,
	),
	array(
		'input'    => 7,
		'expected' => 7,
	),
	array(
		'input'    => '7',
		'expected' => 7,
	),
);
foreach ( $normalized_parent_cases as $parent_case ) {
	$normalized_parent = Free_Library_Term_Input_Contract::normalize(
		array(
			'name'   => 'Parent alias',
			'parent' => $parent_case['input'],
		),
		'add'
	);
	taxonomy_rest_assert( is_array( $normalized_parent ) && $parent_case['expected'] === $normalized_parent['parent'], 'Native non-negative integers and canonical decimal strings must normalize to the same parent integer.' );
}
$same = Free_Library_Term_Input_Contract::normalize(
	array(
		'name'        => 'Identical',
		'term_name'   => 'Identical',
		'parent'      => 0,
		'term_parent' => '0',
	),
	'add'
);
taxonomy_rest_assert( is_array( $same ) && 'Identical' === $same['name'] && ! isset( $same['term_name'], $same['term_parent'] ), 'Equivalent legacy aliases must normalize to one canonical vocabulary.' );
$same_positive_parent = Free_Library_Term_Input_Contract::normalize(
	array(
		'name'        => 'Positive parent alias',
		'parent'      => 7,
		'term_parent' => '7',
	),
	'add'
);
taxonomy_rest_assert( is_array( $same_positive_parent ) && 7 === $same_positive_parent['parent'] && ! isset( $same_positive_parent['term_parent'] ), 'Equivalent positive canonical and legacy parent fields must remain admitted and canonicalized.' );

$raw_type_fields            = array(
	'name'              => 'Raw optional metadata',
	'media_type'        => ' Custom media ',
	'logical_archetype' => 'Case Sensitive Archetype',
	'allowed_roles'     => 'Reader,Editor',
	'allowed_formats'   => array(
		'primary_format' => ' PDF ',
		'empty_format'   => '',
	),
	'is_subsidiary'     => '-7',
	'show_in_catalogue' => false,
	'type_config'       => 0,
	'unknown_type_key'  => array( 'preserved' ),
);
$normalized_raw_type_fields = Free_Library_Term_Input_Contract::normalize( $raw_type_fields, 'add' );
taxonomy_rest_assert(
	is_array( $normalized_raw_type_fields )
	&& ' Custom media ' === $normalized_raw_type_fields['media_type']
	&& 'Case Sensitive Archetype' === $normalized_raw_type_fields['logical_archetype']
	&& 'Reader,Editor' === $normalized_raw_type_fields['allowed_roles']
	&& $raw_type_fields['allowed_formats'] === $normalized_raw_type_fields['allowed_formats']
	&& '-7' === $normalized_raw_type_fields['is_subsidiary']
	&& false === $normalized_raw_type_fields['show_in_catalogue']
	&& 0 === $normalized_raw_type_fields['type_config']
	&& $raw_type_fields['unknown_type_key'] === $normalized_raw_type_fields['unknown_type_key'],
	'Optional type admission must preserve admitted raw representations, type_config zero and unknown fields.'
);
$empty_format_fields = Free_Library_Term_Input_Contract::normalize(
	array(
		'name'            => 'Empty formats',
		'allowed_formats' => array(),
	),
	'add'
);
taxonomy_rest_assert( is_array( $empty_format_fields ) && array() === $empty_format_fields['allowed_formats'], 'An empty allowed_formats array must remain admitted without conversion.' );

$normalized_type_flag_cases = array(
	array(
		'field' => 'is_subsidiary',
		'value' => true,
	),
	array(
		'field' => 'show_in_catalogue',
		'value' => false,
	),
	array(
		'field' => 'is_subsidiary',
		'value' => -7,
	),
	array(
		'field' => 'show_in_catalogue',
		'value' => PHP_INT_MIN,
	),
	array(
		'field' => 'is_subsidiary',
		'value' => '0',
	),
	array(
		'field' => 'show_in_catalogue',
		'value' => '-7',
	),
	array(
		'field' => 'is_subsidiary',
		'value' => (string) PHP_INT_MIN,
	),
	array(
		'field' => 'show_in_catalogue',
		'value' => (string) PHP_INT_MAX,
	),
);
foreach ( $normalized_type_flag_cases as $type_flag_case ) {
	$normalized_type_flag = Free_Library_Term_Input_Contract::normalize(
		array(
			'name'                   => 'Raw flag representation',
			$type_flag_case['field'] => $type_flag_case['value'],
		),
		'add'
	);
	taxonomy_rest_assert(
		is_array( $normalized_type_flag )
		&& array_key_exists( $type_flag_case['field'], $normalized_type_flag )
		&& $type_flag_case['value'] === $normalized_type_flag[ $type_flag_case['field'] ],
		'Native booleans, signed integers and canonical signed integer strings must remain unchanged by normalization.'
	);
}
$invalid_type_flag_strings = array( '01', '-0', '+1', ' 1', '1.0', '1e0', (string) PHP_INT_MAX . '0' );
foreach ( $invalid_type_flag_strings as $invalid_type_flag_string ) {
	$invalid_type_flag = Free_Library_Term_Input_Contract::normalize(
		array(
			'name'          => 'Malformed flag string',
			'is_subsidiary' => $invalid_type_flag_string,
		),
		'add'
	);
	taxonomy_rest_assert( taxonomy_rest_error_is( $invalid_type_flag, 'bad_request', 400 ), 'Noncanonical or out-of-range signed integer strings must be refused as generic bad requests.' );
}

taxonomy_rest_prepare_bulk_failure_fixture();
$GLOBALS['wpdb']->terms[40]           = taxonomy_rest_term( 40, 'content_category', 'Existing elsewhere', 'existing-elsewhere' );
$GLOBALS['wpdb']->terms[40]['parent'] = 7;
$fallback_terms_before                = $GLOBALS['wpdb']->terms;
$fallback_bumps_before                = $GLOBALS['taxonomy_rest_cache_bumps'];
$fallback_cache_before                = $GLOBALS['taxonomy_rest_cache_history'];
$fallback_match                       = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'content_category',
			'terms'    => array(
				array(
					'name'  => 'Existing elsewhere',
					'level' => 0,
				),
			),
		)
	)
);
$fallback_match_history               = taxonomy_rest_scalar_history( $GLOBALS['wpdb'] );
taxonomy_rest_assert( $fallback_match instanceof WP_REST_Response && 200 === $fallback_match->status && $fallback_terms_before === $GLOBALS['wpdb']->terms && 0 === count( $GLOBALS['wpdb']->writes ) && $fallback_bumps_before === $GLOBALS['taxonomy_rest_cache_bumps'], 'The name fallback must still skip a matching term under a different parent without writing or invalidating cache.' );
taxonomy_rest_assert( 2 === count( $fallback_match_history ) && taxonomy_rest_query_entry_matches( $fallback_match_history[0], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d', array( 'wp_free_library_terms', 'content_category', 'Existing elsewhere', 0 ) ) && taxonomy_rest_query_entry_matches( $fallback_match_history[1], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1', array( 'wp_free_library_terms', 'content_category', 'Existing elsewhere' ) ) && $fallback_cache_before === $GLOBALS['taxonomy_rest_cache_history'], 'The name fallback must follow the exact-parent lookup with fixed SQL and prepared values.' );

taxonomy_rest_prepare_bulk_failure_fixture();
$GLOBALS['wpdb']->terms[10]  = taxonomy_rest_term( 10, 'type', 'Original collision target', 'original-collision-target' );
$GLOBALS['wpdb']->terms[12]  = taxonomy_rest_term( 12, 'type', 'Collision target', 'collision-edit' );
$edit_collision_row          = $GLOBALS['wpdb']->terms[12];
$edit_collision_bumps_before = $GLOBALS['taxonomy_rest_cache_bumps'];
$edit_collision              = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'id'        => 10,
			'term_name' => 'Collision Edit',
		)
	)
);
$edit_collision_history      = taxonomy_rest_scalar_history( $GLOBALS['wpdb'] );
taxonomy_rest_assert( $edit_collision instanceof WP_REST_Response && 200 === $edit_collision->status && 'collision-edit-2' === $GLOBALS['wpdb']->terms[10]['slug'] && $edit_collision_row === $GLOBALS['wpdb']->terms[12] && 1 === count( $GLOBALS['wpdb']->updates ) && $edit_collision_bumps_before + 1 === $GLOBALS['taxonomy_rest_cache_bumps'], 'Edit slug exclusion must preserve collision suffixing, the other term, the update, and one cache bump.' );
taxonomy_rest_assert( 3 === count( $edit_collision_history ) && taxonomy_rest_query_entry_matches( $edit_collision_history[0], 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s', array( 'wp_free_library_terms', 10, 'type' ) ) && taxonomy_rest_query_entry_matches( $edit_collision_history[1], 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s AND term_id != %d', array( 'wp_free_library_terms', 'type', 'collision-edit', 10 ) ) && taxonomy_rest_query_entry_matches( $edit_collision_history[2], 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s AND term_id != %d', array( 'wp_free_library_terms', 'type', 'collision-edit-2', 10 ) ), 'Edit existence and exclusion reads must retain their fixed templates and exact argument order.' );

taxonomy_rest_prepare_bulk_failure_fixture();
$GLOBALS['wpdb']->terms[10]             = taxonomy_rest_term( 10, 'type', 'Identity failure target', 'identity-failure-target' );
$identity_failure_terms_before          = $GLOBALS['wpdb']->terms;
$identity_failure_bumps_before          = $GLOBALS['taxonomy_rest_cache_bumps'];
$GLOBALS['wpdb']->get_var_failure_queue = array( '0' );
$identity_diagnostic_zero               = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'id'        => 10,
			'term_name' => 'Must not update',
		)
	)
);
$identity_diagnostic_zero_history       = taxonomy_rest_scalar_history( $GLOBALS['wpdb'] );
taxonomy_rest_assert( taxonomy_rest_error_is( $identity_diagnostic_zero, 'db_error', 500 ) && false === strpos( $identity_diagnostic_zero->get_error_message(), 'SQL details' ) && 1 === count( $identity_diagnostic_zero_history ) && $identity_failure_terms_before === $GLOBALS['wpdb']->terms && 0 === count( $GLOBALS['wpdb']->updates ) && 0 === count( $GLOBALS['wpdb']->writes ) && $identity_failure_bumps_before === $GLOBALS['taxonomy_rest_cache_bumps'], 'An edit identity read with diagnostic string zero must fail before update or cache invalidation.' );
taxonomy_rest_assert( taxonomy_rest_query_entry_matches( $identity_diagnostic_zero_history[0], 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s', array( 'wp_free_library_terms', 10, 'type' ) ), 'The edit identity failure must retain its exact prepared SQL and values.' );

taxonomy_rest_prepare_bulk_failure_fixture();
$GLOBALS['wpdb']->terms[10]             = taxonomy_rest_term( 10, 'type', 'Exclusion failure target', 'exclusion-failure-target' );
$exclusion_failure_terms_before         = $GLOBALS['wpdb']->terms;
$exclusion_failure_bumps_before         = $GLOBALS['taxonomy_rest_cache_bumps'];
$GLOBALS['wpdb']->get_var_failure_queue = array( null, '0' );
$exclusion_diagnostic_zero              = $controller->update_term(
	new Taxonomy_REST_Request(
		array(
			'taxonomy'  => 'type',
			'id'        => 10,
			'term_name' => 'Must stop at exclusion',
		)
	)
);
$exclusion_diagnostic_zero_history      = taxonomy_rest_scalar_history( $GLOBALS['wpdb'] );
taxonomy_rest_assert( taxonomy_rest_error_is( $exclusion_diagnostic_zero, 'db_error', 500 ) && false === strpos( $exclusion_diagnostic_zero->get_error_message(), 'SQL details' ) && 2 === count( $exclusion_diagnostic_zero_history ) && $exclusion_failure_terms_before === $GLOBALS['wpdb']->terms && 0 === count( $GLOBALS['wpdb']->updates ) && 0 === count( $GLOBALS['wpdb']->writes ) && $exclusion_failure_bumps_before === $GLOBALS['taxonomy_rest_cache_bumps'], 'An edit exclusion read with diagnostic string zero must fail before update or cache invalidation.' );
taxonomy_rest_assert( taxonomy_rest_query_entry_matches( $exclusion_diagnostic_zero_history[0], 'SELECT term_id FROM %i WHERE term_id = %d AND taxonomy = %s', array( 'wp_free_library_terms', 10, 'type' ) ) && taxonomy_rest_query_entry_matches( $exclusion_diagnostic_zero_history[1], 'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s AND term_id != %d', array( 'wp_free_library_terms', 'type', 'must-stop-at-exclusion', 10 ) ), 'Edit existence and exclusion failure reads must retain their fixed SQL and exact arguments.' );

taxonomy_rest_prepare_bulk_failure_fixture();
$parent_failure_bumps_before            = $GLOBALS['taxonomy_rest_cache_bumps'];
$parent_failure_cache_before            = $GLOBALS['taxonomy_rest_cache_history'];
$parent_failure_expected_terms          = array(
	1 => array(
		'taxonomy' => 'content_category',
		'name'     => 'First parent failure prior',
		'slug'     => 'first-parent-failure-prior',
		'parent'   => 0,
		'term_id'  => 1,
	),
);
$GLOBALS['wpdb']->get_var_failure_queue = array( null, null, null, '0' );
$parent_diagnostic_zero                 = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'content_category',
			'terms'    => array(
				array(
					'name'  => 'First parent failure prior',
					'level' => 0,
				),
				array(
					'name'  => 'Exact parent diagnostic zero',
					'level' => 0,
				),
				array(
					'name'  => 'Must not run after parent failure',
					'level' => 0,
				),
			),
		)
	)
);
$parent_diagnostic_zero_history         = taxonomy_rest_scalar_history( $GLOBALS['wpdb'] );
taxonomy_rest_assert( taxonomy_rest_error_is( $parent_diagnostic_zero, 'db_error', 500 ) && false === strpos( $parent_diagnostic_zero->get_error_message(), 'SQL details' ) && $parent_failure_expected_terms === $GLOBALS['wpdb']->terms && 1 === count( $GLOBALS['wpdb']->writes ) && 4 === count( $parent_diagnostic_zero_history ) && 1 === $GLOBALS['taxonomy_rest_cache_bumps'] - $parent_failure_bumps_before, 'An exact-parent diagnostic string zero must retain only the first completed bulk row and bump cache once.' );
taxonomy_rest_assert( array( array( count( $GLOBALS['wpdb']->queries ), 1 ) ) === array_slice( $GLOBALS['taxonomy_rest_cache_history'], count( $parent_failure_cache_before ) ) && taxonomy_rest_query_entry_matches( $parent_diagnostic_zero_history[3], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d', array( 'wp_free_library_terms', 'content_category', 'Exact parent diagnostic zero', 0 ) ), 'The parent failure must stop after its exact prepared read and retain the prior cache postcondition.' );

taxonomy_rest_prepare_bulk_failure_fixture();
$fallback_failure_bumps_before          = $GLOBALS['taxonomy_rest_cache_bumps'];
$fallback_failure_cache_before          = $GLOBALS['taxonomy_rest_cache_history'];
$fallback_failure_expected_terms        = array(
	1 => array(
		'taxonomy' => 'content_category',
		'name'     => 'First fallback failure prior',
		'slug'     => 'first-fallback-failure-prior',
		'parent'   => 0,
		'term_id'  => 1,
	),
);
$GLOBALS['wpdb']->get_var_failure_queue = array( null, null, null, null, '0' );
$fallback_diagnostic_zero               = $controller->bulk_add_terms(
	new Taxonomy_REST_Request(
		array(
			'taxonomy' => 'content_category',
			'terms'    => array(
				array(
					'name'  => 'First fallback failure prior',
					'level' => 0,
				),
				array(
					'name'  => 'Fallback diagnostic zero',
					'level' => 0,
				),
				array(
					'name'  => 'Must not run after fallback failure',
					'level' => 0,
				),
			),
		)
	)
);
$fallback_diagnostic_zero_history       = taxonomy_rest_scalar_history( $GLOBALS['wpdb'] );
taxonomy_rest_assert( taxonomy_rest_error_is( $fallback_diagnostic_zero, 'db_error', 500 ) && false === strpos( $fallback_diagnostic_zero->get_error_message(), 'SQL details' ) && $fallback_failure_expected_terms === $GLOBALS['wpdb']->terms && 1 === count( $GLOBALS['wpdb']->writes ) && 5 === count( $fallback_diagnostic_zero_history ) && 1 === $GLOBALS['taxonomy_rest_cache_bumps'] - $fallback_failure_bumps_before, 'A fallback diagnostic string zero must retain only the first completed bulk row and bump cache once.' );
taxonomy_rest_assert( array( array( count( $GLOBALS['wpdb']->queries ), 1 ) ) === array_slice( $GLOBALS['taxonomy_rest_cache_history'], count( $fallback_failure_cache_before ) ) && taxonomy_rest_query_entry_matches( $fallback_diagnostic_zero_history[3], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s AND parent = %d', array( 'wp_free_library_terms', 'content_category', 'Fallback diagnostic zero', 0 ) ) && taxonomy_rest_query_entry_matches( $fallback_diagnostic_zero_history[4], 'SELECT term_id FROM %i WHERE taxonomy = %s AND name = %s LIMIT 1', array( 'wp_free_library_terms', 'content_category', 'Fallback diagnostic zero' ) ), 'The fallback failure must stop after its exact prepared read sequence and retain the prior cache postcondition.' );

// Category ownership adds current ancestry and committed proof around the raw
// port. Its exhaustive native-field matrix above remains shared with type writes.
$category_owner = new Free_Library_Category_Write_Service();
$category_cases = array(
	array(
		'label'     => 'root create',
		'operation' => 'create',
		'parent'    => 0,
	),
	array(
		'label'     => 'deep create',
		'operation' => 'create',
		'parent'    => 1,
		'parents'   => array(
			1 => 2,
			2 => 3,
			3 => 0,
		),
	),
	array(
		'label'   => 'deep update',
		'parent'  => 1,
		'parents' => array(
			1 => 2,
			2 => 3,
			3 => 0,
		),
	),
	array(
		'label'     => 'unchanged',
		'parent'    => 0,
		'unchanged' => true,
	),
	array(
		'label'   => 'missing direct parent',
		'parent'  => 7,
		'failure' => 'invalid_parent',
	),
	array(
		'label'          => 'cross-taxonomy direct parent',
		'parent'         => 1,
		'parents'        => array( 1 => 0 ),
		'other_taxonomy' => 1,
		'failure'        => 'invalid_parent',
	),
	array(
		'label'   => 'self parent',
		'parent'  => 400,
		'failure' => 'parent_cycle',
	),
	array(
		'label'   => 'descendant parent',
		'parent'  => 1,
		'parents' => array( 1 => 400 ),
		'failure' => 'parent_cycle',
	),
	array(
		'label'   => 'repeated ancestry',
		'parent'  => 1,
		'parents' => array(
			1 => 2,
			2 => 1,
		),
		'failure' => 'parent_cycle',
	),
	array(
		'label'   => 'orphan ancestor retained',
		'parent'  => 1,
		'parents' => array( 1 => 999 ),
	),
	array(
		'label'          => 'cross-taxonomy ancestor retained',
		'parent'         => 1,
		'parents'        => array(
			1 => 2,
			2 => 0,
		),
		'other_taxonomy' => 2,
	),
	array(
		'label'   => 'root repairs old cycle',
		'parent'  => 0,
		'parents' => array(
			400 => 1,
			1   => 400,
		),
	),
	array(
		'label'     => 'missing locked target',
		'parent'    => 0,
		'disappear' => true,
		'failure'   => 'term_not_found',
	),
	array(
		'label'        => 'wrong-taxonomy locked target',
		'parent'       => 0,
		'retaxonomize' => true,
		'failure'      => 'term_not_found',
	),
	array(
		'label'   => 'malformed native parent',
		'parent'  => 1,
		'parents' => array( 1 => true ),
		'failure' => false,
	),
	array(
		'label'  => '256 ancestors reach root',
		'parent' => 1,
		'depth'  => 256,
	),
	array(
		'label'   => '257 ancestors refused',
		'parent'  => 1,
		'depth'   => 257,
		'failure' => 'parent_depth',
	),
	array(
		'label'   => '256 ancestors with next orphan refused',
		'parent'  => 1,
		'depth'   => 256,
		'tail'    => 999,
		'failure' => 'parent_depth',
	),
	array(
		'label'   => '256 ancestors with next repeat refused',
		'parent'  => 1,
		'depth'   => 256,
		'tail'    => 1,
		'failure' => 'parent_depth',
	),
	array(
		'label'       => 'assigned ID activates orphan backreference',
		'operation'   => 'create',
		'parent'      => 1,
		'parents'     => array( 1 => 2 ),
		'assigned_id' => 2,
		'failure'     => 'parent_cycle',
	),
);
foreach ( $category_cases as $category_case ) {
	$category_db = new Taxonomy_REST_WPDB();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the captured category owner in this synthetic database case.
	$GLOBALS['wpdb']         = $category_db;
	$category_db->terms[400] = taxonomy_rest_term( 400, 'content_category', 'Category fixture', 'category-fixture' );
	foreach ( $category_case['parents'] ?? array() as $category_ancestor_id => $parent ) {
		$category_db->terms[ $category_ancestor_id ]           = taxonomy_rest_term( $category_ancestor_id, 'content_category', 'Ancestor ' . $category_ancestor_id, 'ancestor-' . $category_ancestor_id );
		$category_db->terms[ $category_ancestor_id ]['parent'] = $parent;
	}
	for ( $category_ancestor_id = 1; $category_ancestor_id <= ( $category_case['depth'] ?? 0 ); ++$category_ancestor_id ) {
		$category_db->terms[ $category_ancestor_id ]           = taxonomy_rest_term( $category_ancestor_id, 'content_category', 'Depth ' . $category_ancestor_id, 'depth-' . $category_ancestor_id );
		$category_db->terms[ $category_ancestor_id ]['parent'] = $category_ancestor_id === $category_case['depth'] ? ( $category_case['tail'] ?? 0 ) : $category_ancestor_id + 1;
	}
	if ( isset( $category_case['other_taxonomy'] ) ) {
		$category_db->terms[ $category_case['other_taxonomy'] ]['taxonomy'] = 'type';
	}
	if ( ! empty( $category_case['disappear'] ) ) {
		$category_db->category_hooks['lock'] = static function ( $db ) {
			unset( $db->terms[400] );
		};
	}
	if ( ! empty( $category_case['retaxonomize'] ) ) {
		$category_db->category_hooks['lock'] = static function ( $db ) {
			$db->terms[400]['taxonomy'] = 'type';
		};
	}
	$category_db->category_assigned_id  = $category_case['assigned_id'] ?? null;
	$category_db->term_write_controls   = array( 'enabled' => true );
	$category_db->suppress_errors_state = true;
	$category_db->update_results        = ! empty( $category_case['unchanged'] ) ? array( 0 ) : array( 1 );
	$category_before                    = $category_db->terms;
	$category_params                    = array(
		'taxonomy' => 'content_category',
		'name'     => 'Category fixture',
		'parent'   => $category_case['parent'],
	);
	$is_create                          = 'create' === ( $category_case['operation'] ?? 'update' );
	if ( ! $is_create ) {
		$category_params['id'] = 400;
	}
	$category_response       = $is_create ? $controller->create_term( new Taxonomy_REST_Request( $category_params ) ) : $controller->update_term( new Taxonomy_REST_Request( $category_params ) );
	$category_failure        = $category_case['failure'] ?? null;
	$category_codes          = array(
		'invalid_parent' => array( 'invalid_parent', 400 ),
		'parent_cycle'   => array( 'category_parent_cycle', 409 ),
		'parent_depth'   => array( 'category_parent_depth', 409 ),
		'term_not_found' => array( 'term_not_found', 404 ),
	);
	$category_refused        = array_key_exists( 'failure', $category_case );
	$category_expected_error = false === $category_failure ? array( 'db_error', 500 ) : ( $category_codes[ $category_failure ?? '' ] ?? array() );
	taxonomy_rest_assert( $category_refused ? taxonomy_rest_error_is( $category_response, ...$category_expected_error ) : $category_response instanceof WP_REST_Response && ( $is_create ? 201 : 200 ) === $category_response->status, 'Category ' . $category_case['label'] . ' returns the exact parent-contract outcome.' );
	$category_controls = taxonomy_rest_transaction_control_queries( $category_db );
	taxonomy_rest_assert( array( 'START TRANSACTION', $category_refused ? 'ROLLBACK AND NO CHAIN NO RELEASE' : 'COMMIT AND NO CHAIN NO RELEASE' ) === $category_controls && ! $category_db->in_transaction && array() === $category_db->savepoints && true === $category_db->suppress_errors_state && ( ! $category_refused || $category_before === $category_db->terms ), 'Category ' . $category_case['label'] . ' finishes only its transaction, restores suppression, and rolls semantic failures back.' );
	taxonomy_rest_assert( ( $is_create || 400 === ( $category_db->category_locks[0] ?? null ) ) && array() === $category_db->relationship_deletes && array() === $category_db->deletes && array() === $GLOBALS['taxonomy_rest_guard_calls'], 'Category ' . $category_case['label'] . ' locks its update target first and touches no item or relationship boundary.' );
	if ( ! $category_refused ) {
		$category_id = (int) $category_response->data['id'];
		taxonomy_rest_assert( (int) $category_case['parent'] === (int) $category_db->terms[ $category_id ]['parent'] && 'content_category' === $category_db->terms[ $category_id ]['taxonomy'], 'Category ' . $category_case['label'] . ' persists the exact submitted parent.' );
	}
}

// Invalid internal values are refused before even a metadata or state probe.
foreach ( array(
	array( 'parent' => '01' ),
	array( 'parent' => true ),
	array( 'parent' => -1 ),
	array( 'parent' => (string) PHP_INT_MAX . '0' ),
	array( 'taxonomy' => 'type' ),
	array( 'name' => null ),
	array( 'description' => array() ),
	array( 'type_config' => '{}' ),
	array( 'unknown' => 'field' ),
) as $category_invalid ) {
	$category_db = new Taxonomy_REST_WPDB();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the captured category owner in this synthetic database case.
	$GLOBALS['wpdb']         = $category_db;
	$category_invalid_result = $category_owner->create(
		$category_db,
		'wp_free_library_terms',
		array_merge(
			array(
				'taxonomy' => 'content_category',
				'name'     => 'Invalid',
				'slug'     => 'invalid',
				'parent'   => 0,
			),
			$category_invalid
		)
	);
	taxonomy_rest_assert( true === $category_invalid_result['query_failed'] && ! $category_invalid_result['may_have_changed'] && null === $category_invalid_result['failure'] && array() === $category_db->queries && array() === $category_db->suppression_history && array() === $category_db->writes, 'Malformed category-only arguments stop before all database work.' );
}
$category_db = new Taxonomy_REST_WPDB();
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate malformed internal argument admission.
$GLOBALS['wpdb'] = $category_db;
foreach ( array(
	array(
		'name' => 'Missing parent',
		'slug' => 'missing-parent',
	),
	array(
		'name'   => 'No slug',
		'parent' => 0,
	),
	array(
		'taxonomy' => 'content_category',
		'name'     => 'Taxonomy change',
		'slug'     => 'taxonomy-change',
		'parent'   => 0,
	),
) as $category_invalid_update ) {
	$category_invalid_result = $category_owner->update( $category_db, 'wp_free_library_terms', 400, $category_invalid_update );
	taxonomy_rest_assert( $category_invalid_result['query_failed'] && ! $category_invalid_result['may_have_changed'] && array() === $category_db->queries, 'Missing parent/name/slug or update taxonomy is refused before database work.' );
}

$category_faults = array( 'borrowed', 'autocommit', 'nontransactional', 'unknown-state', 'postread', 'native-ack', 'global-replacement', 'reconnect', 'successor-commit', 'successor-rollback', 'commit-refused', 'commit-applied-unacknowledged', 'commit-ack-without-execution', 'commit-successor' );
foreach ( $category_faults as $category_fault ) {
	$category_db = new Taxonomy_REST_WPDB();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the captured category owner in this synthetic database case.
	$GLOBALS['wpdb']                  = $category_db;
	$category_db->terms[400]          = taxonomy_rest_term( 400, 'content_category', 'Original', 'original' );
	$category_db->term_write_controls = array( 'enabled' => true );
	$category_replacement             = null;
	if ( 'borrowed' === $category_fault ) {
		$category_db->start_caller_transaction( 'category_caller_witness' );
		$category_db->terms[900] = taxonomy_rest_term( 900, 'content_category', 'Caller work', 'caller-work' );
	} elseif ( 'autocommit' === $category_fault ) {
		$category_db->category_autocommit = 0;
	} elseif ( 'nontransactional' === $category_fault ) {
		$category_db->category_engine = 'MyISAM';
	} elseif ( 'unknown-state' === $category_fault ) {
		$category_db->unknown_transaction_state = true;
	} elseif ( 'postread' === $category_fault ) {
		$category_db->term_write_controls['query_result'] = 0;
	} elseif ( 'native-ack' === $category_fault ) {
		$category_db->update_results = array( true );
	} elseif ( 'global-replacement' === $category_fault ) {
		$category_replacement = new Taxonomy_REST_WPDB();
		$category_replacement->start_caller_transaction( 'replacement_witness' );
		$category_db->category_hooks['proof'] = static function () use ( $category_replacement ) {
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Simulate replacement during the exact native proof callback.
			$GLOBALS['wpdb'] = $category_replacement;
		};
	} elseif ( 'reconnect' === $category_fault ) {
		$category_db->category_hooks['proof'] = static function ( $db ) {
			$db->reconnect( 51002 );
			$db->start_caller_transaction( 'successor_witness' );
		};
	} elseif ( in_array( $category_fault, array( 'successor-commit', 'successor-rollback' ), true ) ) {
		$category_db->category_hooks['proof'] = static function ( $db ) use ( $category_fault ) {
			$db->query( 'successor-commit' === $category_fault ? 'COMMIT' : 'ROLLBACK' );
			$db->start_caller_transaction( 'successor_witness' );
			$db->terms[900] = taxonomy_rest_term( 900, 'content_category', 'Successor work', 'successor-work' );
		};
	} elseif ( 'commit-refused' === $category_fault ) {
		$category_db->fail_commit = true;
	} elseif ( 'commit-applied-unacknowledged' === $category_fault ) {
		$category_db->control_result_overrides['COMMIT AND NO CHAIN NO RELEASE']  = false;
		$category_db->control_execute_overrides['COMMIT AND NO CHAIN NO RELEASE'] = true;
	} elseif ( 'commit-ack-without-execution' === $category_fault ) {
		$category_db->control_execute_overrides['COMMIT AND NO CHAIN NO RELEASE'] = false;
	} elseif ( 'commit-successor' === $category_fault ) {
		$category_db->category_hooks['after_commit'] = static function ( $db ) {
			$db->start_caller_transaction( 'successor_witness' );
		};
	}
	$category_before             = $category_db->terms;
	$category_replacement_before = null === $category_replacement ? null : get_object_vars( $category_replacement );
	$category_fault_result       = $category_owner->update(
		$category_db,
		'wp_free_library_terms',
		400,
		array(
			'name'   => 'Changed',
			'slug'   => 'changed',
			'parent' => 0,
		)
	);
	$category_uncertain          = in_array( $category_fault, array( 'reconnect', 'successor-commit', 'successor-rollback', 'commit-applied-unacknowledged', 'commit-successor' ), true );
	taxonomy_rest_assert( $category_fault_result['query_failed'] && null === $category_fault_result['term_id'] && null === $category_fault_result['failure'] && $category_uncertain === $category_fault_result['may_have_changed'], 'Category ' . $category_fault . ' preserves uncertainty without claiming an identity or semantic failure.' );
	if ( in_array( $category_fault, array( 'borrowed', 'autocommit', 'nontransactional', 'unknown-state' ), true ) ) {
		taxonomy_rest_assert( $category_before === $category_db->terms && array() === $category_db->writes && ( 'borrowed' === $category_fault ? array( 'START TRANSACTION' ) : array() ) === taxonomy_rest_transaction_control_queries( $category_db ) && ( 'borrowed' !== $category_fault || isset( $category_db->savepoints['category_caller_witness'] ) ), 'Category ' . $category_fault . ' refuses before DML and preserves caller work and savepoints.' );
	} elseif ( $category_uncertain ) {
		taxonomy_rest_assert( ! in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', taxonomy_rest_transaction_control_queries( $category_db ), true ) && ( 'commit-applied-unacknowledged' === $category_fault ? ! $category_db->in_transaction : isset( $category_db->savepoints['successor_witness'] ) ), 'Category ' . $category_fault . ' never completes a successor session or a transaction without its private witness.' );
	} else {
		taxonomy_rest_assert( $category_before === $category_db->terms && false === $category_db->in_transaction && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', taxonomy_rest_transaction_control_queries( $category_db ), true ) && ( null === $category_replacement || get_object_vars( $category_replacement ) === $category_replacement_before ), 'Category ' . $category_fault . ' confirms original rollback and leaves replacement drivers untouched.' );
	}
	taxonomy_rest_assert( false === $category_db->suppress_errors_state, 'Category ' . $category_fault . ' restores captured native suppression.' );
}


// Native locking reads must acknowledge absence and exact row cardinality;
// malformed observations cannot become semantic missing-parent/target failures.
foreach ( array( 'false-ack', 'boolean-ack', 'string-ack', 'too-many-ack', 'zero-with-row', 'non-list', 'non-object', 'foreign-object', 'wrong-id', 'missing-field', 'extra-field', 'diagnostic' ) as $category_lock_fault ) {
	$category_db = new Taxonomy_REST_WPDB();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the captured category owner in this synthetic database case.
	$GLOBALS['wpdb']                            = $category_db;
	$category_db->terms[400]                    = taxonomy_rest_term( 400, 'content_category', 'Original', 'original' );
	$category_before                            = $category_db->terms;
	$category_db->category_hooks['lock_result'] = static function ( $db ) use ( $category_lock_fault ) {
		switch ( $category_lock_fault ) {
			case 'false-ack':
				$db->category_lock_ack = false;
				break;
			case 'boolean-ack':
				$db->category_lock_ack = true;
				break;
			case 'string-ack':
				$db->category_lock_ack = '1';
				break;
			case 'too-many-ack':
				$db->category_lock_ack = 2;
				break;
			case 'zero-with-row':
				$db->category_lock_ack = 0;
				break;
			case 'non-list':
				$db->last_result = array( 1 => $db->last_result[0] );
				break;
			case 'non-object':
				$db->last_result = array( get_object_vars( $db->last_result[0] ) );
				break;
			case 'foreign-object':
				$db->last_result = array( new ArrayObject( get_object_vars( $db->last_result[0] ) ) );
				break;
			case 'wrong-id':
				$db->last_result[0]->term_id = 401;
				break;
			case 'missing-field':
				unset( $db->last_result[0]->parent );
				break;
			case 'extra-field':
				$db->last_result[0]->extra = 0;
				break;
			case 'diagnostic':
				$db->last_error = 'private lock diagnostic';
				break;
		}
	};
	$category_lock_result                       = $category_owner->update(
		$category_db,
		'wp_free_library_terms',
		400,
		array(
			'name'   => 'Changed',
			'slug'   => 'changed',
			'parent' => 0,
		)
	);
	taxonomy_rest_assert( $category_lock_result['query_failed'] && null === $category_lock_result['failure'] && ! $category_lock_result['may_have_changed'] && null === $category_lock_result['term_id'] && $category_before === $category_db->terms && array() === $category_db->writes && ! $category_db->in_transaction && in_array( 'ROLLBACK AND NO CHAIN NO RELEASE', taxonomy_rest_transaction_control_queries( $category_db ), true ), 'Category lock ' . $category_lock_fault . ' becomes only a generic rolled-back failure before DML.' );
}

foreach ( array( false, true ) as $category_rollback_executes ) {
	$category_db = new Taxonomy_REST_WPDB();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate the captured category owner in this synthetic database case.
	$GLOBALS['wpdb']                   = $category_db;
	$category_db->terms[1]             = taxonomy_rest_term( 1, 'content_category', 'Orphan', 'orphan' );
	$category_db->terms[1]['parent']   = 2;
	$category_db->category_assigned_id = 2;
	$category_db->control_result_overrides['ROLLBACK AND NO CHAIN NO RELEASE']  = false;
	$category_db->control_execute_overrides['ROLLBACK AND NO CHAIN NO RELEASE'] = $category_rollback_executes;
	$category_refusal_result = $category_owner->create(
		$category_db,
		'wp_free_library_terms',
		array(
			'taxonomy' => 'content_category',
			'name'     => 'Cycle',
			'slug'     => 'cycle',
			'parent'   => 1,
		)
	);
	taxonomy_rest_assert( $category_refusal_result['query_failed'] && $category_refusal_result['may_have_changed'] && null === $category_refusal_result['failure'] && null === $category_refusal_result['term_id'] && ( $category_rollback_executes ? ! isset( $category_db->terms[2] ) : isset( $category_db->terms[2] ) ), 'An unacknowledged rollback never exposes a semantic refusal or clears uncertainty even when it executed.' );
}
// Raw JSON proves representation only when it agrees with current parameters.
$type_shape_cases = array(
	array(
		'label'    => 'root object',
		'json'     => '{}',
		'expected' => '{}',
	),
	array(
		'label'    => 'root list',
		'json'     => '[]',
		'expected' => '[]',
	),
	array(
		'label'    => 'nested extensions',
		'json'     => '{"fields":{},"custom_fields":[],"extension":{"object":{},"list":[],"nested":[{},[]]}}',
		'expected' => '{"fields":{},"custom_fields":[],"extension":{"object":{},"list":[],"nested":[{},[]]}}',
	),
	array(
		'label'    => 'numeric object keys',
		'json'     => '{"0":{},"1":[]}',
		'expected' => '{"0":{},"1":[]}',
	),
	array(
		'label'    => 'list of containers',
		'json'     => '[{},[]]',
		'expected' => '[{},[]]',
	),
	array(
		'label'    => 'literal string',
		'json'     => '"{}"',
		'expected' => '"{}"',
	),
	array(
		'label'    => 'boolean true',
		'json'     => 'true',
		'expected' => 'true',
	),
	array(
		'label'    => 'boolean false',
		'json'     => 'false',
		'expected' => 'false',
	),
	array(
		'label'    => 'numeric scalar',
		'json'     => '3.5',
		'expected' => '3.5',
	),
	array(
		'label'    => 'numeric zero',
		'json'     => '0',
		'expected' => null,
	),
	array(
		'label'    => 'explicit null',
		'json'     => 'null',
		'expected' => null,
	),
	array(
		'label'    => 'config omitted',
		'omit'     => true,
		'json'     => '{}',
		'expected' => null,
	),
	array(
		'label'    => 'invalid raw JSON fallback',
		'json'     => '{}',
		'body'     => '{broken',
		'expected' => '[]',
	),
	array(
		'label'    => 'nonobject raw JSON fallback',
		'json'     => '{}',
		'body'     => '[{"type_config":{}}]',
		'expected' => '[]',
	),
	array(
		'label'    => 'absent raw property fallback',
		'json'     => '{}',
		'body'     => '{}',
		'expected' => '[]',
	),
	array(
		'label'    => 'parameter override dominates',
		'json'     => '{"extension":{}}',
		'override' => array( 'changed' => array() ),
		'expected' => '{"changed":[]}',
	),
	array(
		'label'    => 'strict scalar override dominates',
		'json'     => '0',
		'override' => '0',
		'expected' => '"0"',
	),
	array(
		'label'        => 'nonJSON fallback',
		'json'         => '{}',
		'content_type' => false,
		'expected'     => '[]',
	),
	array(
		'label'        => 'truthy nonboolean metadata fallback',
		'json'         => '{}',
		'content_type' => 1,
		'expected'     => '[]',
	),
);
foreach ( array( 'add', 'edit' ) as $type_shape_action ) {
	foreach ( $type_shape_cases as $type_shape_case ) {
		$type_shape_db = new Taxonomy_REST_WPDB();
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Own one isolated synthetic raw-shape persistence case.
		$GLOBALS['wpdb']   = $type_shape_db;
		$type_shape_params = array(
			'taxonomy' => 'type',
			'name'     => 'Type shape',
		);
		if ( 'edit' === $type_shape_action ) {
			$type_shape_params['id']  = 40;
			$type_shape_db->terms[40] = taxonomy_rest_term( 40, 'type', 'Type shape', 'type-shape', '{"retained":{}}' );
		}
		if ( empty( $type_shape_case['omit'] ) ) {
			$type_shape_params['type_config'] = array_key_exists( 'override', $type_shape_case ) ? $type_shape_case['override'] : json_decode( $type_shape_case['json'], true, 512, JSON_THROW_ON_ERROR );
		}
		$type_shape_request                    = new Taxonomy_REST_Request( $type_shape_params );
		$type_shape_request->json_body         = $type_shape_case['body'] ?? '{"type_config":' . $type_shape_case['json'] . '}';
		$type_shape_request->json_content_type = $type_shape_case['content_type'] ?? true;
		$type_shape_result                     = 'add' === $type_shape_action ? $controller->create_term( $type_shape_request ) : $controller->update_term( $type_shape_request );
		taxonomy_rest_assert( $type_shape_result instanceof WP_REST_Response && ( 'add' === $type_shape_action ? 201 : 200 ) === $type_shape_result->status, 'Type ' . $type_shape_action . '/' . $type_shape_case['label'] . ' retains the exact successful response envelope.' );
		$type_shape_id       = $type_shape_result->data['id'];
		$type_shape_expected = $type_shape_case['expected'] ?? ( 'edit' === $type_shape_action ? '{"retained":{}}' : null );
		taxonomy_rest_assert( ( $type_shape_db->terms[ $type_shape_id ]['type_config'] ?? null ) === $type_shape_expected, 'Type ' . $type_shape_action . '/' . $type_shape_case['label'] . ' persists exact configuration bytes and preserves omitted/null/zero quirks.' );
		$type_shape_calls = empty( $type_shape_case['omit'] ) ? ( true === $type_shape_request->json_content_type ? array( 'params', 'content_type', 'body' ) : array( 'params', 'content_type' ) ) : array( 'params' );
		taxonomy_rest_assert( $type_shape_calls === $type_shape_request->input_calls, 'Type ' . $type_shape_action . '/' . $type_shape_case['label'] . ' captures merged parameters once and calls only admitted body metadata ports.' );
	}
}

foreach ( array( 'category', 'delete', 'denied', 'no-config' ) as $type_metadata_skip ) {
	$type_skip_db = new Taxonomy_REST_WPDB();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate body-port admission from previous configuration writes.
	$GLOBALS['wpdb']  = $type_skip_db;
	$type_skip_params = array(
		'taxonomy'    => 'category' === $type_metadata_skip ? 'content_category' : 'type',
		'name'        => 'Metadata skip',
		'type_config' => array(),
	);
	if ( 'delete' === $type_metadata_skip ) {
		$type_skip_params['id']  = 40;
		$type_skip_db->terms[40] = taxonomy_rest_term( 40, 'type', 'Metadata skip', 'metadata-skip' );
	}
	if ( 'no-config' === $type_metadata_skip ) {
		unset( $type_skip_params['type_config'] );
	}
	$type_skip_request                    = new Taxonomy_REST_Request( $type_skip_params );
	$type_skip_request->json_content_type = true;
	$type_skip_request->json_body         = '{"type_config":{}}';
	$GLOBALS['taxonomy_rest_editor']      = 'denied' !== $type_metadata_skip;
	$type_skip_result                     = 'delete' === $type_metadata_skip ? $controller->delete_term( $type_skip_request ) : $controller->create_term( $type_skip_request );
	$GLOBALS['taxonomy_rest_editor']      = true;
	taxonomy_rest_assert( ( 'denied' === $type_metadata_skip ? array() : array( 'params' ) ) === $type_skip_request->input_calls && ( 'denied' === $type_metadata_skip ? taxonomy_rest_error_is( $type_skip_result, 'rest_forbidden', 403 ) : $type_skip_result instanceof WP_REST_Response ), 'Category/delete/no-config and denied input acquisition never calls raw-body metadata ports.' );
}
foreach ( array( false, 0, array(), new stdClass() ) as $type_invalid_raw_body ) {
	$type_invalid_raw_result = Free_Library_Term_Input_Contract::normalize( array( 'name' => 'Invalid raw source' ), 'add', $type_invalid_raw_body );
	taxonomy_rest_assert( taxonomy_rest_error_is( $type_invalid_raw_result, 'bad_request', 400 ) && 'Invalid data provided.' === $type_invalid_raw_result->get_error_message(), 'A non-null non-string raw source receives only the existing generic validation failure.' );
}


foreach ( array( false, null, 42, 'malformed', new stdClass() ) as $type_malformed_params ) {
	$type_malformed_db = new Taxonomy_REST_WPDB();
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Isolate malformed native request results before term IO.
	$GLOBALS['wpdb']                                = $type_malformed_db;
	$type_malformed_request                         = new Taxonomy_REST_Request(
		array(
			'taxonomy'    => 'type',
			'name'        => 'Malformed parameters',
			'type_config' => array(),
		)
	);
	$type_malformed_request->params_result_override = array( 'value' => $type_malformed_params );
	$type_malformed_request->json_content_type      = true;
	$type_malformed_request->json_body              = '{"type_config":{}}';
	$type_malformed_response                        = $controller->create_term( $type_malformed_request );
	taxonomy_rest_assert( taxonomy_rest_error_is( $type_malformed_response, 'bad_request', 400 ) && 'Term data must be an object.' === $type_malformed_response->get_error_message() && array( 'params' ) === $type_malformed_request->input_calls && array() === $type_malformed_db->queries && array() === $type_malformed_db->writes && array() === $type_malformed_db->suppression_history, 'Malformed merged type parameters retain finite 400 admission before body metadata or database work.' );
}
$term_bound_db = new Taxonomy_REST_WPDB();
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Own one isolated term-length boundary case.
$GLOBALS['wpdb']                = $term_bound_db;
$GLOBALS['taxonomy_rest_editor'] = true;
$overlong_term_name            = str_repeat( 'n', 201 );
$overlong_term_result          = $controller->create_term( new Taxonomy_REST_Request( array( 'taxonomy' => 'type', 'term_name' => $overlong_term_name ) ) );
taxonomy_rest_assert( taxonomy_rest_error_is( $overlong_term_result, 'bad_request', 400 ) && array() === $term_bound_db->writes, 'A term name past the 200-character column is a finite 400 before any write.' );

$long_term_base = str_repeat( 'a', 199 );
$term_bound_db->terms[900] = taxonomy_rest_term( 900, 'type', 'Long existing', $long_term_base );
$long_term_result = $controller->create_term( new Taxonomy_REST_Request( array( 'taxonomy' => 'type', 'term_name' => $long_term_base ) ) );
$long_term_write  = end( $term_bound_db->writes );
taxonomy_rest_assert( $long_term_result instanceof WP_REST_Response && 201 === $long_term_result->status && is_array( $long_term_write ) && 200 === strlen( (string) $long_term_write[2]['slug'] ) && str_ends_with( (string) $long_term_write[2]['slug'], '-2' ), 'The uniqueness suffix fits inside the 200-character slug column.' );

echo 'taxonomy-rest-boundary-regression: ' . $GLOBALS['taxonomy_rest_assertions'] . " assertions passed\n";