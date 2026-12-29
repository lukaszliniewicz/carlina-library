<?php
declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

$privacy_workspace_child_modes       = array(
	'missing_class',
	'missing_schema_status',
	'non_static_method',
	'private_method',
	'throwing_method',
	'malformed_result',
	'diagnostic_result',
	'healthy',
);
$privacy_workspace_export_operations = array( 'export_progress', 'export_annotations' );
$privacy_workspace_erase_operations  = array( 'erase_progress', 'erase_annotations' );
$privacy_workspace_child_mode        = isset( $argv[1] ) && '--privacy-workspace-child' === $argv[1];
$privacy_workspace_mode              = $privacy_workspace_child_mode ? (string) ( $argv[2] ?? '' ) : '';
$privacy_workspace_operation         = $privacy_workspace_child_mode ? (string) ( $argv[3] ?? '' ) : '';
$privacy_workspace_valid_child_case  = in_array( $privacy_workspace_mode, $privacy_workspace_child_modes, true ) && (
	in_array( $privacy_workspace_operation, $privacy_workspace_export_operations, true )
	|| ( in_array( $privacy_workspace_operation, $privacy_workspace_erase_operations, true ) && in_array( $privacy_workspace_mode, array( 'missing_class', 'throwing_method' ), true ) )
);
if ( $privacy_workspace_child_mode && ! $privacy_workspace_valid_child_case ) {
	exit( 2 );
}
$GLOBALS['privacy_workspace_mode']                = $privacy_workspace_mode;
$GLOBALS['privacy_workspace_status_calls']        = 0;
$GLOBALS['privacy_workspace_last_error_on_entry'] = null;
$GLOBALS['privacy_workspace_autoload_attempts']   = 0;

class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() { return $this->code; }
	public function get_error_message() { return $this->message; }
	public function get_error_data() { return $this->data; }
}

function is_wp_error( $value ) { return $value instanceof WP_Error; }
function __( $message, $domain = null ) { return $message; }
function wp_json_encode( $value ) { return json_encode( $value ); }
function is_email( $value ) { return is_string( $value ) && false !== filter_var( $value, FILTER_VALIDATE_EMAIL ); }

/**
 * Produce the fixed schema-provider outcomes used by isolated child cases.
 *
 * @param mixed $status Healthy synthetic schema status.
 * @return mixed Configured test result.
 * @throws RuntimeException The fixed throwing-provider case.
 */
function privacy_workspace_status_body( $status ) {
	++$GLOBALS['privacy_workspace_status_calls'];
	$GLOBALS['privacy_workspace_last_error_on_entry'] = $GLOBALS['wpdb']->last_error;
	if ( 'throwing_method' === $GLOBALS['privacy_workspace_mode'] ) {
		throw new RuntimeException( 'private schema provider failure' );
	}
	if ( 'malformed_result' === $GLOBALS['privacy_workspace_mode'] ) {
		return 17;
	}
	if ( 'diagnostic_result' === $GLOBALS['privacy_workspace_mode'] ) {
		$GLOBALS['wpdb']->last_error = 'private workspace schema diagnostic';
	}
	return $status;
}

function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['privacy_filters'][] = array( $hook, $callback, $priority, $accepted_args );
}

function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['privacy_actions'][] = array( $hook, $callback, $priority, $accepted_args );
}

function get_user_by( $field, $value ) {
	if ( 'email' !== $field ) {
		return false;
	}
	return $GLOBALS['privacy_users'][strtolower( (string) $value )] ?? false;
}

function metadata_exists( $type, $user_id, $meta_key ) {
	if ( 'user' !== $type ) {
		return false;
	}
	if ( $GLOBALS['privacy_meta_metadata_error'] ) {
		return null;
	}
	return array_key_exists( $meta_key, $GLOBALS['privacy_meta'][ (int) $user_id ] ?? array() );
}

function get_user_meta( $user_id, $meta_key, $single = false ) {
	return $GLOBALS['privacy_meta'][ (int) $user_id ][ $meta_key ] ?? '';
}

function delete_user_meta( $user_id, $meta_key ) {
	$GLOBALS['privacy_meta_delete_calls'][] = array( (int) $user_id, $meta_key );
	if ( $GLOBALS['privacy_meta_delete_mode'] === $meta_key . ':throw' ) {
		throw new RuntimeException( 'private delete failure' );
	}
	$removed = array_key_exists( $meta_key, $GLOBALS['privacy_meta'][ (int) $user_id ] ?? array() );
	if ( $GLOBALS['privacy_meta_delete_mode'] === $meta_key . ':false_keep' ) {
		return false;
	}
	if ( $removed ) {
		unset( $GLOBALS['privacy_meta'][ (int) $user_id ][ $meta_key ] );
	}
	if ( $GLOBALS['privacy_meta_delete_mode'] === $meta_key . ':false' ) {
		return false;
	}
	return $removed;
}

/* phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Separate-process fixture double. */
/** Profile eraser boundary double; the owner has independent storage fixtures. */
final class Free_Library_Bookmark_Service {
	/**
	 * Remove bookmark metadata for the privacy erasure contract.
	 *
	 * @param int $user_id Resolved user ID.
	 * @return true|WP_Error True when removed or a storage failure.
	 */
	public static function erase( int $user_id ): true|WP_Error {
		$result = delete_user_meta( $user_id, '_free_library_bookmarks' );
		if ( ! is_bool( $result ) || array_key_exists( '_free_library_bookmarks', $GLOBALS['privacy_meta'][ $user_id ] ?? array() ) ) {
			return new WP_Error( 'bookmark_storage_unavailable', 'Bookmarks are temporarily unavailable.', array( 'status' => 500 ) );
		}
		return true;
	}
}
/* phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound */

class Privacy_Test_Database {
	public static $instance;
	public static function instance() { return self::$instance ?: ( self::$instance = new self() ); }
	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name;
	}
}

class Free_Library_Database extends Privacy_Test_Database {}

$privacy_workspace_provider = null;
if ( 'missing_class' !== $privacy_workspace_mode ) {
	if ( 'missing_schema_status' === $privacy_workspace_mode ) {
		$privacy_workspace_provider = new class() {
			/**
			 * Healthy synthetic workspace schema flags.
			 *
			 * @var array<string,bool> Healthy synthetic workspace schema status.
			 */
			public static $status = array(
				'progress_table'    => true,
				'annotations_table' => true,
				'tags_column'       => true,
			);
		};
	} elseif ( 'non_static_method' === $privacy_workspace_mode ) {
		$privacy_workspace_provider = new class() {
			/**
			 * Healthy synthetic workspace schema flags.
			 *
			 * @var array<string,bool> Healthy synthetic workspace schema status.
			 */
			public static $status = array(
				'progress_table'    => true,
				'annotations_table' => true,
				'tags_column'       => true,
			);

			/**
			 * Return the synthetic status if called as an instance method.
			 *
			 * @return mixed Synthetic status result.
			 */
			public function schema_status() {
				return privacy_workspace_status_body( self::$status );
			}
		};
	} elseif ( 'private_method' === $privacy_workspace_mode ) {
		$privacy_workspace_provider = new class() {
			/**
			 * Healthy synthetic workspace schema flags.
			 *
			 * @var array<string,bool> Healthy synthetic workspace schema status.
			 */
			public static $status = array(
				'progress_table'    => true,
				'annotations_table' => true,
				'tags_column'       => true,
			);

			/**
			 * Return the synthetic status if called within this class.
			 *
			 * @return mixed Synthetic status result.
			 */
			private static function schema_status() {
				return privacy_workspace_status_body( self::$status );
			}
		};
	} else {
		$privacy_workspace_provider = new class() {
			/**
			 * Healthy synthetic workspace schema flags.
			 *
			 * @var array<string,bool> Healthy synthetic workspace schema status.
			 */
			public static $status = array(
				'progress_table'    => true,
				'annotations_table' => true,
				'tags_column'       => true,
			);

			/**
			 * Return the configured synthetic status result.
			 *
			 * @return mixed Synthetic status result.
			 */
			public static function schema_status() {
				return privacy_workspace_status_body( self::$status );
			}
		};
	}
	class_alias( get_class( $privacy_workspace_provider ), 'Free_Library_Reading_Workspace_Migration', false );
}

class Privacy_Test_WPDB {
	public $prefix = 'wp_';
	public $usermeta = 'wp_usermeta';
	public $last_error = '';
	public $progress = array();
	public $annotations = array();
	public $shared_access = array();
	public $comments = array();
	public $suggestions = array();
	public $share_notifications = array();
	public $resource_tokens = array();
	public $prepare_calls = array();
	public $get_results_calls = array();
	public $app_connections = array();
	public $usermeta_reads = 0;
	public $query_calls = array();
	public $get_results_mode = 'normal';
	public $query_mode = 'normal';
	public $query_result_override = null;

	public function prepare( $query, ...$args ) {
		$this->prepare_calls[] = array( $query, $args );
		return array( 'query' => $query, 'args' => $args );
	}

	public function get_results( $prepared, $output = null ) {
		$this->get_results_calls[] = $prepared;
		if ( 'throw' === $this->get_results_mode ) {
			throw new RuntimeException( 'private database failure' );
		}
		if ( 'false' === $this->get_results_mode ) {
			$this->last_error = 'private SQL detail';
			return false;
		}
		$this->last_error = 'last_error' === $this->get_results_mode ? 'private SQL detail' : '';
		if ( strpos( $prepared['query'], 'FROM wp_usermeta' ) !== false ) {
			$this->usermeta_reads++;
			if ( 'after_first_usermeta' === $this->get_results_mode && $this->usermeta_reads > 1 ) {
				$this->last_error = 'private SQL detail';
				return false;
			}
			$user_id = (int) $prepared['args'][0];
			$keys = array_slice( $prepared['args'], 1 );
			$rows = array();
			foreach ( $GLOBALS['privacy_meta'][ $user_id ] ?? array() as $meta_key => $meta_value ) {
				if ( in_array( $meta_key, $keys, true ) ) {
					$rows[] = array( 'meta_key' => $meta_key, 'meta_value' => is_string( $meta_value ) ? $meta_value : serialize( $meta_value ) );
				}
			}
			return $rows;
		}
		if ( false !== strpos( $prepared['query'], 'free_library_app_connections' ) ) {
			return privacy_slice_owned( $this->app_connections, 'user_id', (int) $prepared['args'][0], (int) $prepared['args'][1], (int) $prepared['args'][2] );
		}
		if ( false !== strpos( $prepared['query'], 'free_library_comments' ) ) {
			return privacy_slice_owned( $this->comments, 'user_id', (int) $prepared['args'][0], (int) $prepared['args'][1], (int) ( $prepared['args'][2] ?? 0 ) );
		}
		if ( false !== strpos( $prepared['query'], 'item_localization_suggestions' ) ) {
			return privacy_slice_owned( $this->suggestions, 'suggested_by', (int) $prepared['args'][0], (int) $prepared['args'][1], (int) ( $prepared['args'][2] ?? 0 ) );
		}
		if ( false !== strpos( $prepared['query'], 'SELECT n.id FROM' ) ) {
			$grant_ids = array_map(
				static function ( $row ) {
					return (int) $row['id'];
				},
				$this->shared_access
			);
			$ids = array();
			foreach ( $this->share_notifications as $notification ) {
				if ( in_array( (int) $notification['id'], $grant_ids, true ) ) {
					$ids[] = array( 'id' => (int) $notification['id'] );
				}
			}
			usort(
				$ids,
				static function ( $left, $right ) {
					return $left['id'] <=> $right['id'];
				}
			);
			return array_slice( $ids, 0, (int) $prepared['args'][1] );
		}
		if ( false !== strpos( $prepared['query'], 'share_notifications n' ) ) {
			$user_id = (int) $prepared['args'][0];
			$limit   = (int) $prepared['args'][3];
			$offset  = (int) $prepared['args'][4];
			$grant_ids = array_map( static function ( $row ) {
				return (int) $row['id'];
			}, $this->shared_access );
			$rows = array();
			foreach ( $this->share_notifications as $notification ) {
				$received = in_array( (int) $notification['id'], $grant_ids, true );
				if ( ! $received && (int) $notification['sender_id'] !== $user_id ) {
					continue;
				}
				$notification['direction'] = $received ? 'received' : 'sent';
				$rows[] = $notification;
			}
			usort( $rows, static function ( $left, $right ) {
				return (int) $left['id'] <=> (int) $right['id'];
			} );
			return array_slice( $rows, $offset, $limit );
		}
		$is_shared_access = false !== strpos( $prepared['query'], 'shared_access' );
		$table = $is_shared_access
			? $this->shared_access
			: ( strpos( $prepared['query'], 'reading_progress' ) !== false ? $this->progress : $this->annotations );
		if ( $is_shared_access ) {
			if ( false === strpos( $prepared['query'], 'WHERE user_id = %d' ) || ! array_key_exists( 0, $prepared['args'] ) ) {
				$this->last_error = 'private SQL detail';
				return false;
			}
			$recipient_id = (int) $prepared['args'][0];
			$table = array_values( array_filter( $table, static function ( $row ) use ( $recipient_id ) {
				return is_array( $row ) && (int) ( $row['user_id'] ?? 0 ) === $recipient_id;
			} ) );
		}
		if ( false !== strpos( $prepared['query'], 'ORDER BY id ASC' ) ) {
			usort( $table, static function ( $left, $right ) {
				return (int) ( $left['id'] ?? 0 ) <=> (int) ( $right['id'] ?? 0 );
			} );
		}
		$offset = (int) ( $prepared['args'][2] ?? 0 );
		$limit = (int) ( $prepared['args'][1] ?? 0 );
		$rows = array_slice( $table, $offset, $limit );
		if ( strpos( $prepared['query'], 'reading_annotations' ) !== false && false === strpos( $prepared['query'], 'tags,' ) ) {
			$rows = array_map( static function ( $row ) {
				unset( $row['tags'] );
				return $row;
			}, $rows );
		}
		return $rows;
	}

	public function query( $prepared ) {
		$this->query_calls[] = $prepared;
		if ( 'throw' === $this->query_mode ) {
			throw new RuntimeException( 'private delete failure' );
		}
		if ( 'false' === $this->query_mode ) {
			$this->last_error = 'private SQL detail';
			return false;
		}
		$this->last_error = 'last_error' === $this->query_mode ? 'private SQL detail' : '';
		if ( 'last_error' === $this->query_mode ) {
			return 0;
		}
		if ( null !== $this->query_result_override ) {
			return $this->query_result_override;
		}
		if ( false !== strpos( $prepared['query'], 'free_library_comments' ) ) {
			$owner   = (int) $prepared['args'][0];
			$limit   = (int) $prepared['args'][1];
			$changed = 0;
			foreach ( $this->comments as $index => $row ) {
				if ( $changed >= $limit ) {
					break;
				}
				if ( (int) ( $row['user_id'] ?? 0 ) === $owner ) {
					$this->comments[ $index ]['user_id'] = 0;
					$this->comments[ $index ]['content'] = '';
					$this->comments[ $index ]['rating']  = 0;
					$this->comments[ $index ]['status']  = 'removed';
					$changed++;
				}
			}
			return $changed;
		}
		if ( false !== strpos( $prepared['query'], 'item_localization_suggestions' ) ) {
			$owner   = (int) $prepared['args'][3];
			$limit   = (int) $prepared['args'][4];
			$changed = 0;
			foreach ( $this->suggestions as $index => $row ) {
				if ( $changed >= $limit ) {
					break;
				}
				if ( (int) ( $row['suggested_by'] ?? 0 ) === $owner ) {
					$this->suggestions[ $index ]['suggested_by'] = 0;
					$this->suggestions[ $index ]['text']         = '';
					$this->suggestions[ $index ]['note']         = '';
					$this->suggestions[ $index ]['text_hash']    = $prepared['args'][0];
					if ( 'open' === ( $row['state'] ?? null ) ) {
						$this->suggestions[ $index ]['state']        = 'declined';
						$this->suggestions[ $index ]['decided_by']   = null;
						$this->suggestions[ $index ]['decided_via']  = null;
						$this->suggestions[ $index ]['decided_at']   = $prepared['args'][1];
						$this->suggestions[ $index ]['decided_note'] = $prepared['args'][2];
					}
					$changed++;
				}
			}
			return $changed;
		}
		if ( false !== strpos( $prepared['query'], 'share_notifications' ) ) {
			if ( 0 === strpos( ltrim( $prepared['query'] ), 'UPDATE' ) ) {
				$owner   = (int) $prepared['args'][0];
				$limit   = (int) $prepared['args'][1];
				$changed = 0;
				foreach ( $this->share_notifications as $index => $row ) {
					if ( $changed >= $limit ) {
						break;
					}
					if ( (int) ( $row['sender_id'] ?? 0 ) === $owner ) {
						$this->share_notifications[ $index ]['sender_id'] = 0;
						$changed++;
					}
				}
				return $changed;
			}
			$ids    = array_map( 'intval', $prepared['args'] );
			$before = count( $this->share_notifications );
			$this->share_notifications = array_values(
				array_filter(
					$this->share_notifications,
					static function ( $row ) use ( $ids ) {
						return ! in_array( (int) ( $row['id'] ?? 0 ), $ids, true );
					}
				)
			);
			return $before - count( $this->share_notifications );
		}
		if ( false !== strpos( $prepared['query'], 'free_library_app_connections' ) ) {
			$owned                 = array_slice( array_filter( $this->app_connections, static fn( $row ) => (int) $row['user_id'] === (int) $prepared['args'][0] ), 0, (int) $prepared['args'][1], true );
			$this->app_connections = array_values( array_diff_key( $this->app_connections, $owned ) );
			return count( $owned );
		}
		$user_id = (int) $prepared['args'][0];
		$limit = (int) $prepared['args'][1];
		$is_shared_access = false !== strpos( $prepared['query'], 'shared_access' );
		$table = $is_shared_access
			? 'shared_access'
			: ( strpos( $prepared['query'], 'reading_progress' ) !== false ? 'progress' : 'annotations' );
		if ( $is_shared_access && false === strpos( $prepared['query'], 'WHERE user_id = %d' ) ) {
			$this->last_error = 'private SQL detail';
			return false;
		}
		$property = $table;
		$removed = 0;
		$remove_ids = array();
		$candidates = array();
		foreach ( $this->{$property} as $row ) {
			if ( (int) ( $row['user_id'] ?? 0 ) === $user_id ) {
				$candidates[] = $row;
			}
		}
		if ( $is_shared_access && false !== strpos( $prepared['query'], 'ORDER BY id ASC' ) ) {
			usort( $candidates, static function ( $left, $right ) {
				return (int) ( $left['id'] ?? 0 ) <=> (int) ( $right['id'] ?? 0 );
			} );
		}
		foreach ( array_slice( $candidates, 0, $limit ) as $row ) {
			$remove_ids[] = (string) ( $row['id'] ?? '' );
		}
		$removed = count( $remove_ids );
		$remaining = array();
		foreach ( $this->{$property} as $row ) {
			if ( in_array( (string) ( $row['id'] ?? '' ), $remove_ids, true ) && (int) ( $row['user_id'] ?? 0 ) === $user_id ) {
				continue;
			}
			$remaining[] = $row;
		}
		$this->{$property} = $remaining;
		return $removed;
	}
}

global $wpdb;
$wpdb = new Privacy_Test_WPDB();
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-privacy-service.php';

function privacy_assert( $condition, $message ) {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
	$GLOBALS['privacy_assertions'] = (int) ( $GLOBALS['privacy_assertions'] ?? 0 ) + 1;
}

function privacy_reset() {
	global $wpdb;
	$wpdb->last_error = '';
	$wpdb->progress = array();
	$wpdb->annotations = array();
	$wpdb->app_connections = array();
	$wpdb->shared_access = array();
	$wpdb->comments = array();
	$wpdb->suggestions = array();
	$wpdb->share_notifications = array();
	$wpdb->resource_tokens = array( 'item' => 'item-resource-token', 'collection' => 'collection-resource-token' );
	$wpdb->prepare_calls = array();
	$wpdb->get_results_calls = array();
	$wpdb->usermeta_reads = 0;
	$wpdb->query_calls = array();
	$wpdb->get_results_mode = 'normal';
	$wpdb->query_mode = 'normal';
	$wpdb->query_result_override = null;
	$GLOBALS['privacy_users'] = array( 'reader@example.test' => (object) array( 'ID' => 7 ) );
	$GLOBALS['privacy_meta'] = array( 7 => array() );
	$GLOBALS['privacy_meta_delete_calls'] = array();
	$GLOBALS['privacy_meta_delete_mode'] = '';
	$GLOBALS['privacy_meta_metadata_error'] = false;
	$GLOBALS['privacy_filters'] = array();
	$GLOBALS['privacy_actions'] = array();
	$GLOBALS['privacy_workspace_status_calls']        = 0;
	$GLOBALS['privacy_workspace_last_error_on_entry'] = null;
	$GLOBALS['privacy_workspace_autoload_attempts']   = 0;
	if ( class_exists( 'Free_Library_Privacy_Service', false ) ) {
		Free_Library_Privacy_Service::reset_request_memo();
	}
	if ( class_exists( 'Free_Library_Reading_Workspace_Migration', false ) ) {
		Free_Library_Reading_Workspace_Migration::$status = array(
			'progress_table'    => true,
			'annotations_table' => true,
			'tags_column'       => true,
		);
	}
}

/**
 * Return one id-ordered owner-scoped page from a synthetic table.
 *
 * @param array<int,array<string,mixed>> $rows Synthetic rows.
 * @param string                        $owner_key Owner column.
 * @param int                           $owner_id Exact owner.
 * @param int                           $limit Page size.
 * @param int                           $offset Page offset.
 * @return array<int,array<string,mixed>>
 */
function privacy_slice_owned( array $rows, string $owner_key, int $owner_id, int $limit, int $offset ): array {
	$owned = array_values(
		array_filter(
			$rows,
			static function ( $row ) use ( $owner_key, $owner_id ) {
				return is_array( $row ) && (int) ( $row[ $owner_key ] ?? 0 ) === $owner_id;
			}
		)
	);
	usort(
		$owned,
		static function ( $left, $right ) {
			return (int) ( $left['id'] ?? 0 ) <=> (int) ( $right['id'] ?? 0 );
		}
	);
	return array_slice( $owned, $offset, $limit );
}

function privacy_row( $id, $user_id = 7 ) {
	return array(
		'id' => $id,
		'user_id' => $user_id,
		'item_id' => 1000 + $id,
		'version_id' => 2000 + $id,
		'format' => 'pdf',
		'locator_json' => '{"page":' . $id . '}',
		'progress_percent' => '50.00',
		'last_read_at' => '2026-08-23 10:00:00',
		'created_at' => '2026-08-22 10:00:00',
		'updated_at' => '2026-08-23 10:00:00',
	);
}

function privacy_shared_access_row( $id, $user_id = 7, $entity_type = 'item' ) {
	return array(
		'id' => $id,
		'entity_type' => $entity_type,
		'entity_id' => 3000 + $id,
		'user_id' => $user_id,
		'date_shared' => '2026-08-23 10:00:00',
	);
}

/**
 * Invoke one fixed public privacy operation for an isolated child case.
 *
 * @param string $operation Public privacy operation name.
 * @return mixed Privacy operation result.
 */
function privacy_workspace_call_operation( $operation ) {
	switch ( $operation ) {
		case 'export_progress':
			return Free_Library_Privacy_Service::export_progress( 'reader@example.test', 1 );
		case 'export_annotations':
			return Free_Library_Privacy_Service::export_annotations( 'reader@example.test', 1 );
		case 'erase_progress':
			return Free_Library_Privacy_Service::erase_progress( 'reader@example.test', 1 );
		case 'erase_annotations':
			return Free_Library_Privacy_Service::erase_annotations( 'reader@example.test', 1 );
	}
	return null;
}

/**
 * Return one child case using only fixed synthetic fixture values.
 *
 * @param string $mode Fixed schema-provider mode.
 * @param string $operation Fixed public privacy operation.
 * @return array<string,mixed> Synthetic child evidence.
 */
function privacy_workspace_child_payload( $mode, $operation ) {
	global $wpdb;
	privacy_reset();
	$GLOBALS['privacy_meta'][7] = array( 'fixture_marker' => 'private synthetic metadata' );

	$wpdb->last_error = 'preexisting private schema diagnostic';

	$state_before = array(
		'users'           => $GLOBALS['privacy_users'],
		'meta'            => $GLOBALS['privacy_meta'],
		'resource_tokens' => $wpdb->resource_tokens,
		'progress'        => $wpdb->progress,
		'annotations'     => $wpdb->annotations,
		'shared_access'   => $wpdb->shared_access,
	);
	spl_autoload_register(
		static function ( $class_name ) {
			if ( 'Free_Library_Reading_Workspace_Migration' === $class_name ) {
				$GLOBALS['privacy_workspace_autoload_attempts']++;
			}
		}
	);
	$result = privacy_workspace_call_operation( $operation );
	if ( is_wp_error( $result ) ) {
		$result_summary = array(
			'kind'    => 'error',
			'code'    => $result->get_error_code(),
			'message' => $result->get_error_message(),
			'data'    => $result->get_error_data(),
		);
	} else {
		$result_summary = array(
			'kind'  => 'success',
			'value' => $result,
		);
	}
	$state_after = array(
		'users'           => $GLOBALS['privacy_users'],
		'meta'            => $GLOBALS['privacy_meta'],
		'resource_tokens' => $wpdb->resource_tokens,
		'progress'        => $wpdb->progress,
		'annotations'     => $wpdb->annotations,
		'shared_access'   => $wpdb->shared_access,
	);

	return array(
		'mode'                    => $mode,
		'operation'               => $operation,
		'result'                  => $result_summary,
		'status_calls'            => $GLOBALS['privacy_workspace_status_calls'],
		'last_error_on_entry'     => $GLOBALS['privacy_workspace_last_error_on_entry'],
		'last_error'              => $wpdb->last_error,
		'autoload_attempts'       => $GLOBALS['privacy_workspace_autoload_attempts'],
		'workspace_class_loaded'  => class_exists( 'Free_Library_Reading_Workspace_Migration', false ),
		'fixture_state_preserved' => $state_before === $state_after,
		'prepare_calls'           => $wpdb->prepare_calls,
		'get_results_calls'       => $wpdb->get_results_calls,
		'query_calls'             => $wpdb->query_calls,
	);
}

/**
 * Launch a fixed child process so each provider declaration is isolated.
 *
 * @param string $mode Fixed schema-provider mode.
 * @param string $operation Fixed public privacy operation.
 * @return array<string,mixed> Decoded child evidence.
 */
function privacy_workspace_run_child_case( $mode, $operation ) {
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Isolate fixed CLI fixture cases without a shell or an optional extension.
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--privacy-workspace-child', $mode, $operation ),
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
	if ( ! is_resource( $process ) ) {
		privacy_assert( false, 'privacy workspace child process starts for each fixed case' );
		return array();
	}
	fclose( $pipes[0] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close an owned subprocess pipe.
	$child_json  = stream_get_contents( $pipes[1] );
	$child_error = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close an owned subprocess pipe.
	fclose( $pipes[2] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close an owned subprocess pipe.
	$exit_code = proc_close( $process );
	$decoded   = json_decode( is_string( $child_json ) ? $child_json : '', true );
	privacy_assert( 0 === $exit_code, 'privacy workspace child exits successfully for the fixed case' );
	privacy_assert( '' === $child_error, 'privacy workspace child writes no stderr for the fixed case' );
	privacy_assert( is_array( $decoded ), 'privacy workspace child returns finite JSON for the fixed case' );
	return is_array( $decoded ) ? $decoded : array();
}

/**
 * Assert one fixed provider or eraser-independence child case.
 *
 * @param array<string,mixed> $child_result Child evidence.
 * @param string              $mode Fixed schema-provider mode.
 * @param string              $operation Fixed public privacy operation.
 * @return void
 */
function privacy_workspace_assert_case( $child_result, $mode, $operation ) {
	$label         = $mode . ' ' . $operation;
	$empty_eraser  = array(
		'kind'  => 'success',
		'value' => array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		),
	);
	$generic_error = array(
		'kind'    => 'error',
		'code'    => 'free_library_privacy_error',
		'message' => 'Free Library could not complete this privacy request.',
		'data'    => array( 'status' => 500 ),
	);
	privacy_assert( ( $child_result['mode'] ?? null ) === $mode && ( $child_result['operation'] ?? null ) === $operation, $label . ' reports its fixed child identity' );
	privacy_assert( 0 === ( $child_result['autoload_attempts'] ?? null ), $label . ' never autoloads the workspace migration provider' );
	privacy_assert( true === ( $child_result['fixture_state_preserved'] ?? false ), $label . ' preserves users, metadata, resource tokens, and workspace rows' );
	if ( in_array( $operation, $GLOBALS['privacy_workspace_erase_operations'], true ) ) {
		$expected_table = 'erase_progress' === $operation ? 'reading_progress' : 'reading_annotations';
		$expected_sql   = 'DELETE FROM wp_free_library_' . $expected_table . ' WHERE user_id = %d ORDER BY id ASC LIMIT %d';
		$expected_args  = array( 7, 100 );
		$prepared       = array(
			'query' => $expected_sql,
			'args'  => $expected_args,
		);
		privacy_assert( ( $child_result['result'] ?? null ) === $empty_eraser, $label . ' preserves the exact completed Core eraser booleans' );
		privacy_assert( 0 === ( $child_result['status_calls'] ?? null ) && null === ( $child_result['last_error_on_entry'] ?? null ), $label . ' does not invoke the schema provider' );
		privacy_assert( '' === ( $child_result['last_error'] ?? null ), $label . ' follows the existing eraser diagnostic reset' );
		$expected_class_loaded = 'missing_class' !== $mode;
		privacy_assert( ( $child_result['workspace_class_loaded'] ?? false ) === $expected_class_loaded, $label . ' leaves the provider presence state independent of erasure' );
		privacy_assert( array( array( $expected_sql, $expected_args ) ) === ( $child_result['prepare_calls'] ?? null ) && array() === ( $child_result['get_results_calls'] ?? null ) && array( $prepared ) === ( $child_result['query_calls'] ?? null ), $label . ' performs only its exact bounded user-scoped DELETE' );
		privacy_assert( ! preg_match( '/\b(?:CREATE|ALTER|DROP|TRUNCATE|RENAME)\b/i', $expected_sql ), $label . ' performs no schema-changing SQL' );
		return;
	}
	$preflight_failure = in_array( $mode, array( 'missing_class', 'missing_schema_status', 'non_static_method', 'private_method' ), true );
	if ( $preflight_failure ) {
		privacy_assert( ( $child_result['result'] ?? null ) === $generic_error, $label . ' returns the exact generic status-500 privacy error' );
		privacy_assert( 0 === ( $child_result['status_calls'] ?? null ) && null === ( $child_result['last_error_on_entry'] ?? null ), $label . ' refuses before the schema-status body runs' );
		privacy_assert( 'preexisting private schema diagnostic' === ( $child_result['last_error'] ?? null ), $label . ' preserves the existing database diagnostic byte-for-byte' );
		$expected_class_loaded = 'missing_class' !== $mode;
		privacy_assert( ( $child_result['workspace_class_loaded'] ?? false ) === $expected_class_loaded, $label . ' records the expected passive class-presence state' );
	} elseif ( in_array( $mode, array( 'throwing_method', 'malformed_result', 'diagnostic_result' ), true ) ) {
		$expected_error = 'diagnostic_result' === $mode ? 'private workspace schema diagnostic' : '';
		privacy_assert( ( $child_result['result'] ?? null ) === $generic_error, $label . ' returns the exact generic status-500 privacy error' );
		privacy_assert( 1 === ( $child_result['status_calls'] ?? null ) && '' === ( $child_result['last_error_on_entry'] ?? null ), $label . ' invokes schema status once after clearing the prior diagnostic' );
		privacy_assert( ( $child_result['last_error'] ?? null ) === $expected_error, $label . ' retains only the expected post-invocation database diagnostic' );
	} else {
		$expected_result = array(
			'kind'  => 'success',
			'value' => array(
				'data' => array(),
				'done' => true,
			),
		);
		$expected_table  = 'export_progress' === $operation ? 'reading_progress' : 'reading_annotations';
		$expected_sql    = 'reading_progress' === $expected_table
			? 'SELECT id, user_id, item_id, version_id, format, locator_json, progress_percent, last_read_at, created_at, updated_at FROM wp_free_library_reading_progress WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d'
			: 'SELECT id, user_id, item_id, version_id, format, annotation_type, locator_json, selected_text, note, color, citation_text, tags, visibility, created_at, updated_at FROM wp_free_library_reading_annotations WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d';
		$expected_args   = array( 7, 1, 0 );
		$prepared        = array(
			'query' => $expected_sql,
			'args'  => $expected_args,
		);
		privacy_assert( ( $child_result['result'] ?? null ) === $expected_result, $label . ' preserves the exact empty Core export shape and native completion boolean' );
		privacy_assert( 1 === ( $child_result['status_calls'] ?? null ) && '' === ( $child_result['last_error_on_entry'] ?? null ) && '' === ( $child_result['last_error'] ?? null ), $label . ' invokes healthy schema status once with a cleared diagnostic' );
		privacy_assert( array( array( $expected_sql, $expected_args ) ) === ( $child_result['prepare_calls'] ?? null ) && array( $prepared ) === ( $child_result['get_results_calls'] ?? null ) && array() === ( $child_result['query_calls'] ?? null ), $label . ' performs only its exact bounded user-scoped SELECT' );
		privacy_assert( ! preg_match( '/\b(?:CREATE|ALTER|DROP|TRUNCATE|RENAME)\b/i', $expected_sql ), $label . ' performs no schema-changing SQL' );
		return;
	}
	privacy_assert( array() === ( $child_result['prepare_calls'] ?? null ) && array() === ( $child_result['get_results_calls'] ?? null ) && array() === ( $child_result['query_calls'] ?? null ), $label . ' performs no SQL when schema status is unavailable or invalid' );
}

if ( $privacy_workspace_child_mode ) {
	$child_payload = privacy_workspace_child_payload( $privacy_workspace_mode, $privacy_workspace_operation );
	$child_json    = wp_json_encode( $child_payload );
	if ( ! is_string( $child_json ) ) {
		exit( 3 );
	}
	fwrite( STDOUT, $child_json ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Fixed synthetic CLI JSON; HTML escaping would corrupt the evidence.
	exit( 0 );
}

foreach ( $privacy_workspace_child_modes as $privacy_workspace_case_mode ) {
	foreach ( $privacy_workspace_export_operations as $privacy_workspace_case_operation ) {
		$privacy_workspace_case = privacy_workspace_run_child_case( $privacy_workspace_case_mode, $privacy_workspace_case_operation );
		privacy_workspace_assert_case( $privacy_workspace_case, $privacy_workspace_case_mode, $privacy_workspace_case_operation );
	}
}
foreach ( array( 'missing_class', 'throwing_method' ) as $privacy_workspace_case_mode ) {
	foreach ( $privacy_workspace_erase_operations as $privacy_workspace_case_operation ) {
		$privacy_workspace_case = privacy_workspace_run_child_case( $privacy_workspace_case_mode, $privacy_workspace_case_operation );
		privacy_workspace_assert_case( $privacy_workspace_case, $privacy_workspace_case_mode, $privacy_workspace_case_operation );
	}
}

privacy_reset();
$exporters = Free_Library_Privacy_Service::register_exporters( array( 'existing' => array( 'callback' => 'existing' ) ) );
$erasers = Free_Library_Privacy_Service::register_erasers( array() );
privacy_assert( array( 'existing', 'free-library-profile', 'free-library-reading-progress', 'free-library-reading-annotations', 'free-library-shared-access', 'free-library-comments', 'free-library-translation-suggestions', 'free-library-share-notifications', 'free-library-reading-apps', 'free-library-reading-positions', 'free-library-share-links', 'free-library-invitations', 'free-library-ratings' ) === array_keys( $exporters ), 'exporters preserve existing entries and register the twelve exact Free Library groups' );
privacy_assert( array( 'free-library-profile', 'free-library-reading-progress', 'free-library-reading-annotations', 'free-library-shared-access', 'free-library-comments', 'free-library-translation-suggestions', 'free-library-share-notifications', 'free-library-reading-apps', 'free-library-reading-positions', 'free-library-share-links', 'free-library-invitations', 'free-library-ratings' ) === array_keys( $erasers ), 'erasers register the twelve exact Free Library groups' );
Free_Library_Privacy_Service::register_hooks();
privacy_assert( array( 'wp_privacy_personal_data_exporters', 'wp_privacy_personal_data_erasers' ) === array_column( $GLOBALS['privacy_filters'], 0 ), 'privacy hooks register only the two WordPress core filters' );
privacy_assert( array( array( 'deleted_user', array( 'Free_Library_Privacy_Service', 'delete_reading_rows_for_deleted_user' ), 10, 2 ) ) === $GLOBALS['privacy_actions'], 'privacy hooks register the deleted_user reading-row cleanup' );

privacy_reset();
$GLOBALS['privacy_meta'][7] = array(
	'_free_library_profile_visibility' => 'private',
	'_free_library_bookmarks' => array( 12, '13' ),
	'_free_library_profile_sharing_token' => 'never-export-this',
);
$profile = Free_Library_Privacy_Service::export_profile( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $profile ) && true === $profile['done'] && 2 === count( $profile['data'] ), 'profile export returns visibility and bookmarks only' );
$profile_json = json_encode( $profile );
privacy_assert( false === strpos( $profile_json, 'never-export-this' ) && false === strpos( $profile_json, 'sharing_token' ), 'profile sharing token is omitted from export data and labels' );
privacy_assert( array( 12, 13 ) === json_decode( $profile['data'][1]['data'][0]['value'], true ), 'bookmark IDs export as a bounded stable ID list' );
privacy_assert( true === Free_Library_Privacy_Service::export_profile( 'reader@example.test', 2 )['done'], 'profile exporter is page-one-only and idempotent' );

privacy_reset();
for ( $id = 1; $id <= 101; $id++ ) {
	$wpdb->progress[] = privacy_row( $id, 7 );
}
$wpdb->progress[] = privacy_row( 900, 8 );
for ( $id = 1; $id <= 5; $id++ ) {
	$wpdb->annotations[] = privacy_row( $id, 7 );
}
$wpdb->annotations[] = privacy_row( 900, 8 );
$wpdb->comments = array(
	array( 'id' => 1, 'item_id' => 10, 'user_id' => 7, 'content' => 'Mine', 'type' => 'comment', 'rating' => 0, 'parent_id' => 0, 'status' => 'approved', 'date_created' => '2026-08-23 10:00:00' ),
	array( 'id' => 2, 'item_id' => 10, 'user_id' => 8, 'content' => 'Theirs', 'type' => 'review', 'rating' => 4, 'parent_id' => 0, 'status' => 'approved', 'date_created' => '2026-08-23 10:00:00' ),
);
$wpdb->suggestions = array(
	array( 'id' => 1, 'item_id' => 10, 'suggested_by' => 7, 'text' => 'Mine', 'note' => 'Mine', 'text_hash' => 'old', 'state' => 'open' ),
	array( 'id' => 2, 'item_id' => 10, 'suggested_by' => 8, 'text' => 'Theirs', 'note' => 'Theirs', 'text_hash' => 'old', 'state' => 'open' ),
);
$wpdb->share_notifications = array(
	array( 'id' => 501, 'sender_id' => 7, 'created_at' => '2026-08-23 10:00:00', 'state' => 'pending', 'email_status' => 'pending', 'in_app_status' => 'pending', 'push_status' => 'pending' ),
	array( 'id' => 502, 'sender_id' => 8, 'created_at' => '2026-08-23 10:00:00', 'state' => 'pending', 'email_status' => 'pending', 'in_app_status' => 'pending', 'push_status' => 'pending' ),
	array( 'id' => 503, 'sender_id' => 8, 'created_at' => '2026-08-23 10:00:00', 'state' => 'pending', 'email_status' => 'pending', 'in_app_status' => 'pending', 'push_status' => 'pending' ),
);
$wpdb->shared_access = array(
	privacy_shared_access_row( 503, 7 ),
	privacy_shared_access_row( 504, 8 ),
);
$wpdb->app_connections = array(
	array( 'id' => 1, 'user_id' => 7, 'name' => 'Mine' ),
	array( 'id' => 2, 'user_id' => 8, 'name' => 'Theirs' ),
);
Free_Library_Privacy_Service::delete_reading_rows_for_deleted_user( 7, 8 );
privacy_assert( array( 'Theirs' ) === array_column( $wpdb->app_connections, 'name' ), 'deleted_user cleanup leaves the app passwords of others' );
privacy_assert( 1 === count( $wpdb->progress ) && 8 === (int) $wpdb->progress[0]['user_id'] && 1 === count( $wpdb->annotations ) && 8 === (int) $wpdb->annotations[0]['user_id'], 'deleted_user cleanup removes only the deleted account reading rows in both tables' );
privacy_assert( 0 === (int) $wpdb->comments[0]['user_id'] && '' === $wpdb->comments[0]['content'] && 'removed' === $wpdb->comments[0]['status'] && 'Theirs' === $wpdb->comments[1]['content'], 'deleted_user cleanup turns only the deleted account comments into removed placeholders' );
privacy_assert( 0 === (int) $wpdb->suggestions[0]['suggested_by'] && '' === $wpdb->suggestions[0]['text'] && 'declined' === $wpdb->suggestions[0]['state'] && '' !== (string) $wpdb->suggestions[0]['decided_note'] && 'Theirs' === $wpdb->suggestions[1]['text'], 'deleted_user cleanup declines open suggestions of the deleted account and keeps other members rows' );
privacy_assert( 0 === (int) $wpdb->share_notifications[0]['sender_id'] && 8 === (int) $wpdb->share_notifications[1]['sender_id'] && ! in_array( 503, array_column( $wpdb->share_notifications, 'id' ), true ), 'deleted_user cleanup anonymises sent share notifications and removes the outbox rows of deleted grants' );
privacy_assert( array( 504 ) === array_map( 'intval', array_column( $wpdb->shared_access, 'id' ) ), 'deleted_user cleanup removes only the deleted account received grants' );
privacy_assert( 'DELETE FROM wp_free_library_reading_progress WHERE user_id = %d ORDER BY id ASC LIMIT %d' === $wpdb->query_calls[0]['query'] && array( 7, 100 ) === $wpdb->query_calls[0]['args'] && 'DELETE FROM wp_free_library_reading_annotations WHERE user_id = %d ORDER BY id ASC LIMIT %d' === $wpdb->query_calls[2]['query'], 'deleted_user cleanup reuses the bounded id-ordered batch deletes until each table is empty' );
privacy_assert( 'DELETE FROM wp_free_library_app_connections WHERE user_id = %d ORDER BY id ASC LIMIT %d' === $wpdb->query_calls[3]['query'] && array( 7, 100 ) === $wpdb->query_calls[3]['args'], 'deleted_user cleanup removes the account reading app passwords' );
privacy_assert( 'DELETE FROM wp_free_library_app_positions WHERE user_id = %d ORDER BY id ASC LIMIT %d' === $wpdb->query_calls[4]['query'] && array( 7, 100 ) === $wpdb->query_calls[4]['args'], 'deleted_user cleanup removes the positions the account apps sent' );
privacy_assert( 10 === count( $wpdb->query_calls ), 'deleted_user cleanup performs one bounded write per table and batch' );
$queries_before_invalid = count( $wpdb->query_calls );
Free_Library_Privacy_Service::delete_reading_rows_for_deleted_user( 'not-an-id', 8 );
Free_Library_Privacy_Service::delete_reading_rows_for_deleted_user( 0 );
privacy_assert( $queries_before_invalid === count( $wpdb->query_calls ), 'deleted_user cleanup ignores invalid account IDs without probing storage' );

privacy_reset();
$unknown = Free_Library_Privacy_Service::export_profile( 'missing@example.test', 1 );
privacy_assert( array( 'data' => array(), 'done' => true ) === $unknown && 0 === count( $wpdb->get_results_calls ), 'unknown email returns empty completed export without probing storage' );
$malformed_email = Free_Library_Privacy_Service::export_progress( 'not-an-email', 1 );
privacy_assert( ! is_wp_error( $malformed_email ) && true === $malformed_email['done'] && array() === $malformed_email['data'], 'malformed email is treated as an unknown privacy principal' );
$unknown_eraser = Free_Library_Privacy_Service::erase_annotations( 'missing@example.test', 1 );
privacy_assert( ! is_wp_error( $unknown_eraser ) && false === $unknown_eraser['items_removed'] && false === $unknown_eraser['items_retained'] && true === $unknown_eraser['done'], 'unknown email returns the Core boolean eraser shape without probing storage' );
$bad_page = Free_Library_Privacy_Service::export_progress( 'reader@example.test', 0 );
privacy_assert( is_wp_error( $bad_page ) && 'free_library_privacy_error' === $bad_page->get_error_code(), 'zero page is rejected with a generic error' );
$bad_erase_page = Free_Library_Privacy_Service::erase_progress( 'reader@example.test', 0 );
privacy_assert( is_wp_error( $bad_erase_page ) && 0 === count( $wpdb->query_calls ), 'zero eraser page is rejected before deletion' );
$large_safe_page = Free_Library_Privacy_Service::export_progress( 'reader@example.test', 1000001 );
privacy_assert( ! is_wp_error( $large_safe_page ) && true === $large_safe_page['done'] && 1000000 === (int) $wpdb->get_results_calls[0]['args'][2], 'large representable pages retain complete one-row export reach and an exact safe offset' );
privacy_reset();
$overflow_page = Free_Library_Privacy_Service::export_progress( 'reader@example.test', str_repeat( '9', strlen( (string) PHP_INT_MAX ) + 1 ) );
privacy_assert( is_wp_error( $overflow_page ) && 0 === count( $wpdb->get_results_calls ), 'an integer-overflow page is rejected before SQL offset calculation' );

privacy_reset();
$large_progress_locator = '{"location":"' . str_repeat( 'P', 100001 ) . '"}';
$wpdb->progress[] = privacy_row( 2 );
$wpdb->progress[] = array_merge( privacy_row( 1 ), array( 'locator_json' => $large_progress_locator ) );
$progress_page_one = Free_Library_Privacy_Service::export_progress( 'reader@example.test', 1 );
$progress_page_two = Free_Library_Privacy_Service::export_progress( 'reader@example.test', 2 );
$progress_page_three = Free_Library_Privacy_Service::export_progress( 'reader@example.test', 3 );
privacy_assert( 1 === count( $progress_page_one['data'] ) && false === $progress_page_one['done'], 'progress export uses a bounded one-row page for unbounded LONGTEXT locators' );
privacy_assert( 'progress-1' === $progress_page_one['data'][0]['item_id'] && $large_progress_locator === $progress_page_one['data'][0]['data'][3]['value'], 'progress export remains id ascending and preserves a valid locator over 100KB byte-for-byte' );
privacy_assert( 1 === count( $progress_page_two['data'] ) && false === $progress_page_two['done'] && 'progress-2' === $progress_page_two['data'][0]['item_id'] && array() === $progress_page_three['data'] && true === $progress_page_three['done'], 'progress export returns the second row and completes on the empty follow-up page' );
privacy_assert( false === strpos( json_encode( $progress_page_one ), 'item_title' ) && false === strpos( json_encode( $progress_page_one ), 'permalink' ), 'progress export does not enrich with catalogue URLs or titles' );
privacy_assert( 3 === count( $wpdb->get_results_calls ) && false !== strpos( $wpdb->get_results_calls[0]['query'], 'ORDER BY id ASC' ) && 1 === (int) $wpdb->get_results_calls[0]['args'][1] && 0 === (int) $wpdb->get_results_calls[0]['args'][2] && 1 === (int) $wpdb->get_results_calls[1]['args'][2] && 2 === (int) $wpdb->get_results_calls[2]['args'][2], 'progress pagination uses exact id-ordered one-row reads' );
privacy_reset();
$wpdb->progress[] = privacy_row( 1 );
$memo_first_page = Free_Library_Privacy_Service::export_progress( 'reader@example.test', 1 );
$memo_second_page = Free_Library_Privacy_Service::export_progress( 'reader@example.test', 2 );
privacy_assert( ! is_wp_error( $memo_first_page ) && ! is_wp_error( $memo_second_page ) && 1 === $GLOBALS['privacy_workspace_status_calls'], 'workspace schema status is probed once per request across export pages' );

privacy_reset();
$wpdb->progress[] = privacy_row( 1, 8 );
$foreign_progress = Free_Library_Privacy_Service::export_progress( 'reader@example.test', 1 );
privacy_assert( is_wp_error( $foreign_progress ), 'workspace export fails closed if storage violates the user scope' );

privacy_reset();
$wpdb->annotations[] = array_merge( privacy_row( 1 ), array( 'annotation_type' => 'highlight', 'selected_text' => 'A quote', 'note' => 'A note', 'color' => 'yellow', 'citation_text' => 'Citation', 'tags' => '["research"]', 'visibility' => 'private' ) );
$annotation = Free_Library_Privacy_Service::export_annotations( 'reader@example.test', 1 );
privacy_assert( 1 === count( $annotation['data'] ) && 'annotation-1' === $annotation['data'][0]['item_id'], 'annotation export uses stable row IDs and personal fields' );
privacy_assert( false === strpos( json_encode( $annotation ), 'author_id' ) && false === strpos( json_encode( $annotation ), 'source_value' ), 'annotation export excludes catalogue authorship and source fields' );

privacy_reset();
$large_locator = '{"quote":"' . str_repeat( 'L', 100001 ) . '"}';
$large_selected = str_repeat( 'S', 100001 );
$large_note = str_repeat( 'N', 100001 );
$large_citation = str_repeat( 'C', 100001 );
$large_tags = str_repeat( 'T', 100001 );
$wpdb->annotations[] = array_merge(
	privacy_row( 2 ),
	array( 'annotation_type' => 'note', 'note' => 'second row', 'visibility' => 'private' )
);
$wpdb->annotations[] = array_merge(
	privacy_row( 1 ),
	array(
		'annotation_type' => 'highlight',
		'locator_json' => $large_locator,
		'selected_text' => $large_selected,
		'note' => $large_note,
		'color' => 'yellow',
		'citation_text' => $large_citation,
		'tags' => $large_tags,
		'visibility' => 'private',
	)
);
$large_annotation_page_one = Free_Library_Privacy_Service::export_annotations( 'reader@example.test', 1 );
$large_annotation_page_two = Free_Library_Privacy_Service::export_annotations( 'reader@example.test', 2 );
$large_annotation_page_three = Free_Library_Privacy_Service::export_annotations( 'reader@example.test', 3 );
privacy_assert( ! is_wp_error( $large_annotation_page_one ) && false === $large_annotation_page_one['done'] && 1 === count( $large_annotation_page_one['data'] ), 'annotation export uses a bounded one-row page without rejecting valid LONGTEXT values' );
privacy_assert( $large_locator === $large_annotation_page_one['data'][0]['data'][4]['value'] && $large_selected === $large_annotation_page_one['data'][0]['data'][5]['value'] && $large_note === $large_annotation_page_one['data'][0]['data'][6]['value'] && $large_citation === $large_annotation_page_one['data'][0]['data'][8]['value'] && $large_tags === $large_annotation_page_one['data'][0]['data'][9]['value'], 'annotation export preserves exact long locator, selected text, note, citation, and tag content' );
privacy_assert( ! is_wp_error( $large_annotation_page_two ) && false === $large_annotation_page_two['done'] && 1 === count( $large_annotation_page_two['data'] ) && 'annotation-2' === $large_annotation_page_two['data'][0]['item_id'] && 'second row' === $large_annotation_page_two['data'][0]['data'][6]['value'] && ! is_wp_error( $large_annotation_page_three ) && true === $large_annotation_page_three['done'] && array() === $large_annotation_page_three['data'], 'annotation export page two is stable and page three completes after the second row' );
privacy_assert( 3 === count( $wpdb->get_results_calls ) && false !== strpos( $wpdb->get_results_calls[0]['query'], 'ORDER BY id ASC' ) && 1 === (int) $wpdb->get_results_calls[0]['args'][1] && 0 === (int) $wpdb->get_results_calls[0]['args'][2] && 1 === (int) $wpdb->get_results_calls[1]['args'][2] && 2 === (int) $wpdb->get_results_calls[2]['args'][2] && array() === $wpdb->query_calls, 'annotation pagination uses exact id-ordered one-row reads and performs no writes' );

privacy_reset();
Free_Library_Reading_Workspace_Migration::$status['tags_column'] = false;
$wpdb->annotations[] = array_merge( privacy_row( 1 ), array( 'annotation_type' => 'highlight', 'selected_text' => 'Legacy quote', 'note' => 'Legacy note', 'color' => 'yellow', 'citation_text' => 'Citation', 'visibility' => 'private' ) );
$legacy_annotation = Free_Library_Privacy_Service::export_annotations( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $legacy_annotation ) && '' === $legacy_annotation['data'][0]['data'][9]['value'], 'legacy annotation schema exports a stable empty Tags value' );
privacy_assert( false === strpos( $wpdb->get_results_calls[0]['query'], 'tags,' ) && array() === $wpdb->query_calls, 'legacy annotation export uses a fixed projection without tags and performs no writes' );

privacy_reset();
$exporters = Free_Library_Privacy_Service::register_exporters( array() );
$erasers = Free_Library_Privacy_Service::register_erasers( array() );
privacy_assert( 'Free Library shared access grants' === $exporters['free-library-shared-access']['exporter_friendly_name'] && array( 'Free_Library_Privacy_Service', 'export_shared_access' ) === $exporters['free-library-shared-access']['callback'], 'shared-access exporter has the exact Core name and callback shape' );
privacy_assert( 'Free Library shared access grants' === $erasers['free-library-shared-access']['eraser_friendly_name'] && array( 'Free_Library_Privacy_Service', 'erase_shared_access' ) === $erasers['free-library-shared-access']['callback'], 'shared-access eraser has the exact Core name and callback shape' );

$shared_resource_tokens_before = $wpdb->resource_tokens;
for ( $id = 101; $id >= 1; $id-- ) {
	$wpdb->shared_access[] = privacy_shared_access_row( $id, 7, 0 === $id % 2 ? 'collection' : 'item' );
}
$shared_page_one = Free_Library_Privacy_Service::export_shared_access( 'reader@example.test', 1 );
$shared_page_two = Free_Library_Privacy_Service::export_shared_access( 'reader@example.test', 2 );
privacy_assert( ! is_wp_error( $shared_page_one ) && 100 === count( $shared_page_one['data'] ) && false === $shared_page_one['done'] && 'shared-access-1' === $shared_page_one['data'][0]['item_id'] && '1' === $shared_page_one['data'][0]['data'][0]['value'], 'shared-access export orders a reverse-seeded fixture by ascending grant ID and bounds page one at 100 rows' );
privacy_assert( ! is_wp_error( $shared_page_two ) && 1 === count( $shared_page_two['data'] ) && true === $shared_page_two['done'] && 'shared-access-101' === $shared_page_two['data'][0]['item_id'] && 'item' === $shared_page_two['data'][0]['data'][1]['value'] && '3101' === $shared_page_two['data'][0]['data'][2]['value'] && '2026-08-23 10:00:00' === $shared_page_two['data'][0]['data'][3]['value'], 'shared-access export returns the final ordered grant with exact direct metadata and completion' );
$shared_export_json = json_encode( $shared_page_one );
privacy_assert( false === strpos( $shared_export_json, 'title' ) && false === strpos( $shared_export_json, 'url' ) && false === strpos( $shared_export_json, 'owner' ) && false === strpos( $shared_export_json, 'sharing_token' ) && false === strpos( $shared_export_json, 'resource_tokens' ), 'shared-access export does not enrich grants with resource, owner, URL, or credential data' );
privacy_assert( 2 === count( $wpdb->get_results_calls ) && false !== strpos( $wpdb->get_results_calls[0]['query'], 'FROM wp_free_library_shared_access' ) && false !== strpos( $wpdb->get_results_calls[0]['query'], 'WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d' ) && 100 === (int) $wpdb->get_results_calls[0]['args'][1] && 0 === (int) $wpdb->get_results_calls[0]['args'][2] && 100 === (int) $wpdb->get_results_calls[1]['args'][2] && array() === $wpdb->query_calls && $shared_resource_tokens_before === $wpdb->resource_tokens, 'shared-access export uses the exact recipient predicate, projection, ordering, and offsets without resource reads or writes' );

privacy_reset();
$unknown_shared_export = Free_Library_Privacy_Service::export_shared_access( 'missing@example.test', 1 );
$unknown_shared_erase = Free_Library_Privacy_Service::erase_shared_access( 'missing@example.test', 1 );
privacy_assert( ! is_wp_error( $unknown_shared_export ) && array( 'data' => array(), 'done' => true ) === $unknown_shared_export && ! is_wp_error( $unknown_shared_erase ) && false === $unknown_shared_erase['items_removed'] && true === $unknown_shared_erase['done'] && array() === $wpdb->get_results_calls && array() === $wpdb->query_calls, 'unknown shared-access principals are safe no-ops without database probes' );

privacy_reset();
$wpdb->shared_access[] = privacy_shared_access_row( 1, 8 );
$foreign_shared_export = Free_Library_Privacy_Service::export_shared_access( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $foreign_shared_export ) && array( 'data' => array(), 'done' => true ) === $foreign_shared_export, 'shared-access export cannot enumerate a grant received by another principal' );

$malformed_shared_rows = array(
	array( 'id' => '01' ),
	array( 'entity_type' => 'version' ),
	array( 'entity_id' => '0' ),
	array( 'date_shared' => '2026-02-29 10:00:00' ),
	array( 'date_shared' => 'not-a-date' ),
);
foreach ( $malformed_shared_rows as $malformed_shared_row ) {
	privacy_reset();
	$wpdb->shared_access[] = array_merge( privacy_shared_access_row( 1 ), $malformed_shared_row );
	$malformed_shared_export = Free_Library_Privacy_Service::export_shared_access( 'reader@example.test', 1 );
	privacy_assert( is_wp_error( $malformed_shared_export ) && false === strpos( $malformed_shared_export->get_error_message(), 'private' ), 'malformed shared-access row fields fail closed with a generic error' );
}

privacy_reset();
$wpdb->get_results_mode = 'false';
$shared_read_false = Free_Library_Privacy_Service::export_shared_access( 'reader@example.test', 1 );
privacy_reset();
$wpdb->get_results_mode = 'throw';
$shared_read_throw = Free_Library_Privacy_Service::export_shared_access( 'reader@example.test', 1 );
privacy_reset();
$wpdb->get_results_mode = 'last_error';
$shared_read_error = Free_Library_Privacy_Service::export_shared_access( 'reader@example.test', 1 );
privacy_assert( is_wp_error( $shared_read_false ) && is_wp_error( $shared_read_throw ) && is_wp_error( $shared_read_error ), 'shared-access database false, throw, and last-error reads fail generically' );

privacy_reset();
for ( $id = 1; $id <= 99; $id++ ) {
	$wpdb->shared_access[] = privacy_shared_access_row( $id );
}
$wpdb->shared_access[] = privacy_shared_access_row( 900, 8 );
$shared_erase_99 = Free_Library_Privacy_Service::erase_shared_access( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $shared_erase_99 ) && is_bool( $shared_erase_99['items_removed'] ) && is_bool( $shared_erase_99['items_retained'] ) && is_array( $shared_erase_99['messages'] ) && is_bool( $shared_erase_99['done'] ) && true === $shared_erase_99['items_removed'] && true === $shared_erase_99['done'] && 1 === count( $wpdb->query_calls ) && 1 === count( $wpdb->shared_access ) && 8 === (int) $wpdb->shared_access[0]['user_id'], '99-row shared-access erasure completes once with the exact Core boolean response shape and preserves another recipient' );

privacy_reset();
for ( $id = 1; $id <= 100; $id++ ) {
	$wpdb->shared_access[] = privacy_shared_access_row( $id );
}
$shared_erase_100 = Free_Library_Privacy_Service::erase_shared_access( 'reader@example.test', 1 );
$shared_erase_100_repeat = Free_Library_Privacy_Service::erase_shared_access( 'reader@example.test', 2 );
privacy_assert( ! is_wp_error( $shared_erase_100 ) && true === $shared_erase_100['items_removed'] && false === $shared_erase_100['done'] && ! is_wp_error( $shared_erase_100_repeat ) && false === $shared_erase_100_repeat['items_removed'] && true === $shared_erase_100_repeat['done'] && 2 === count( $wpdb->query_calls ), 'exactly 100 shared-access rows require one repeat head-batch callback' );

privacy_reset();
$shared_resource_tokens_before = $wpdb->resource_tokens;
$wpdb->shared_access[] = privacy_shared_access_row( 900, 8 );
for ( $id = 1; $id <= 101; $id++ ) {
	$wpdb->shared_access[] = privacy_shared_access_row( $id );
}
$shared_erase_101 = Free_Library_Privacy_Service::erase_shared_access( 'reader@example.test', 1 );
$shared_erase_101_repeat = Free_Library_Privacy_Service::erase_shared_access( 'reader@example.test', 2 );
privacy_assert( ! is_wp_error( $shared_erase_101 ) && false === $shared_erase_101['done'] && ! is_wp_error( $shared_erase_101_repeat ) && true === $shared_erase_101_repeat['items_removed'] && true === $shared_erase_101_repeat['done'] && 1 === count( $wpdb->shared_access ) && 8 === (int) $wpdb->shared_access[0]['user_id'] && $shared_resource_tokens_before === $wpdb->resource_tokens, '101-row shared-access erasure uses exactly two recipient batches, preserves the other recipient, and leaves resource tokens untouched' );
privacy_assert( 2 === count( $wpdb->query_calls ) && false === strpos( $wpdb->query_calls[0]['query'], 'OFFSET' ) && false !== strpos( $wpdb->query_calls[0]['query'], 'FROM wp_free_library_shared_access WHERE user_id = %d ORDER BY id ASC LIMIT %d' ) && 100 === (int) $wpdb->query_calls[0]['args'][1], 'shared-access erasure uses one exact bounded recipient delete per callback without OFFSET' );

privacy_reset();
$before_shared_resources = $wpdb->resource_tokens;
$wpdb->shared_access[] = privacy_shared_access_row( 1 );
$wpdb->query_result_override = 101;
$shared_erase_out_of_range = Free_Library_Privacy_Service::erase_shared_access( 'reader@example.test', 1 );
privacy_assert( is_wp_error( $shared_erase_out_of_range ) && $before_shared_resources === $wpdb->resource_tokens && 1 === count( $wpdb->shared_access ), 'out-of-range shared-access delete results fail closed without resource mutation' );

foreach ( array( 'false', 'throw', 'last_error' ) as $shared_query_mode ) {
	privacy_reset();
	$wpdb->shared_access[] = privacy_shared_access_row( 1 );
	$wpdb->query_mode = $shared_query_mode;
	$shared_erase_error = Free_Library_Privacy_Service::erase_shared_access( 'reader@example.test', 1 );
	privacy_assert( is_wp_error( $shared_erase_error ) && false === strpos( $shared_erase_error->get_error_message(), 'private' ) && 1 === count( $wpdb->shared_access ), 'shared-access database delete uncertainty fails closed without raw details or mutation' );
}

privacy_reset();

for ( $id = 1; $id <= 99; $id++ ) {
	$wpdb->progress[] = privacy_row( $id );
}
$erase_99 = Free_Library_Privacy_Service::erase_progress( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $erase_99 ) && true === $erase_99['items_removed'] && true === $erase_99['done'] && 1 === count( $wpdb->query_calls ), '99-row progress erasure completes in one bounded callback' );

privacy_reset();
for ( $id = 1; $id <= 100; $id++ ) {
	$wpdb->progress[] = privacy_row( $id );
}
$erase_100 = Free_Library_Privacy_Service::erase_progress( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $erase_100 ) && true === $erase_100['items_removed'] && false === $erase_100['done'] && 1 === count( $wpdb->query_calls ), 'exactly 100 rows keep the progress eraser open for a repeat call' );
$erase_100_repeat = Free_Library_Privacy_Service::erase_progress( 'reader@example.test', 2 );
privacy_assert( ! is_wp_error( $erase_100_repeat ) && false === $erase_100_repeat['items_removed'] && true === $erase_100_repeat['done'] && 2 === count( $wpdb->query_calls ), 'a repeated 100-row progress erasure performs one empty head batch and no OFFSET' );

privacy_reset();
$wpdb->progress[] = privacy_row( 1, 8 );
for ( $id = 1; $id <= 101; $id++ ) {
	$wpdb->progress[] = privacy_row( $id );
}
$erase_101 = Free_Library_Privacy_Service::erase_progress( 'reader@example.test', 1 );
$erase_101_repeat = Free_Library_Privacy_Service::erase_progress( 'reader@example.test', 2 );
privacy_assert( ! is_wp_error( $erase_101 ) && true === $erase_101['items_removed'] && false === $erase_101['done'] && ! is_wp_error( $erase_101_repeat ) && true === $erase_101_repeat['items_removed'] && true === $erase_101_repeat['done'], '101-row progress erasure requires exactly two repeated callbacks' );
privacy_assert( 1 === count( $wpdb->progress ) && 8 === (int) $wpdb->progress[0]['user_id'], 'progress eraser preserves another user rows' );
privacy_assert( 2 === count( $wpdb->query_calls ) && false === strpos( $wpdb->query_calls[0]['query'], 'OFFSET' ) && false !== strpos( $wpdb->query_calls[0]['query'], 'ORDER BY id ASC LIMIT %d' ) && 100 === (int) $wpdb->query_calls[0]['args'][1], 'progress eraser performs at most one bounded id-ordered delete per callback' );

privacy_reset();

for ( $id = 1; $id <= 100; $id++ ) {
	$wpdb->annotations[] = privacy_row( $id );
}
$erase_annotations = Free_Library_Privacy_Service::erase_annotations( 'reader@example.test', 1 );
$erase_annotations_repeat = Free_Library_Privacy_Service::erase_annotations( 'reader@example.test', 2 );
privacy_assert( ! is_wp_error( $erase_annotations ) && true === $erase_annotations['items_removed'] && false === $erase_annotations['done'] && ! is_wp_error( $erase_annotations_repeat ) && false === $erase_annotations_repeat['items_removed'] && true === $erase_annotations_repeat['done'] && array() === $wpdb->annotations, 'annotation eraser uses one 100-row batch and repeats to completion' );

privacy_reset();
$GLOBALS['privacy_meta'][7] = array(
	'_free_library_profile_visibility' => 'private',
	'_free_library_bookmarks' => array( 1 ),
	'_free_library_profile_sharing_token' => 'credential',
);
$erase_profile = Free_Library_Privacy_Service::erase_profile( 'reader@example.test' );
privacy_assert( ! is_wp_error( $erase_profile ) && true === $erase_profile['items_removed'] && false === $erase_profile['items_retained'] && true === $erase_profile['done'], 'profile eraser removes bookmarks, visibility, and token with Core boolean response fields' );
privacy_assert( array() === $GLOBALS['privacy_meta'][7], 'profile eraser verifies all allowlisted metadata is absent' );
$repeat_profile = Free_Library_Privacy_Service::erase_profile( 'reader@example.test' );
privacy_assert( ! is_wp_error( $repeat_profile ) && false === $repeat_profile['items_removed'] && false === $repeat_profile['items_retained'], 'profile erasure is repeatable with boolean empty fields' );

privacy_reset();
$GLOBALS['privacy_meta'][7] = array( '_free_library_profile_visibility' => 'private' );
$GLOBALS['privacy_meta_delete_mode'] = '_free_library_profile_visibility:false_keep';
$ambiguous_delete = Free_Library_Privacy_Service::erase_profile( 'reader@example.test' );
privacy_assert( is_wp_error( $ambiguous_delete ) && false === strpos( $ambiguous_delete->get_error_message(), 'private delete failure' ), 'ambiguous user-meta deletion fails closed without raw details' );

privacy_reset();
$GLOBALS['privacy_meta'][7] = array( '_free_library_profile_visibility' => 'private' );
$GLOBALS['privacy_meta_delete_mode'] = '_free_library_profile_visibility:false';
$verified_false_delete = Free_Library_Privacy_Service::erase_profile( 'reader@example.test' );
privacy_assert( ! is_wp_error( $verified_false_delete ) && true === $verified_false_delete['items_removed'], 'a false delete result is accepted only after a fresh exact absence readback' );

privacy_reset();
$GLOBALS['privacy_meta'][7] = array( '_free_library_profile_visibility' => 'private' );
$wpdb->get_results_mode = 'false';
$cold_meta_error = Free_Library_Privacy_Service::export_profile( 'reader@example.test', 1 );
privacy_assert( is_wp_error( $cold_meta_error ) && false === strpos( $cold_meta_error->get_error_message(), 'private SQL detail' ), 'cold-cache user-meta read failure is generic and never treated as absent' );

privacy_reset();
$GLOBALS['privacy_meta'][7] = array( '_free_library_profile_visibility' => 'private' );
$wpdb->get_results_mode = 'after_first_usermeta';
$meta_readback_error = Free_Library_Privacy_Service::erase_profile( 'reader@example.test' );
privacy_assert( is_wp_error( $meta_readback_error ) && false === strpos( $meta_readback_error->get_error_message(), 'private SQL detail' ), 'user-meta post-delete readback failure is generic and never falsely completed' );

privacy_reset();
$wpdb->get_results_mode = 'last_error';
$database_error = Free_Library_Privacy_Service::export_progress( 'reader@example.test', 1 );
privacy_assert( is_wp_error( $database_error ) && false === strpos( $database_error->get_error_message(), 'private SQL detail' ), 'database read failure is generic and never falsely completed' );
privacy_reset();
$wpdb->query_mode = 'false';
$delete_error = Free_Library_Privacy_Service::erase_progress( 'reader@example.test', 1 );
privacy_assert( is_wp_error( $delete_error ) && false === strpos( $delete_error->get_error_message(), 'private SQL detail' ), 'database delete failure is generic and never falsely completed' );

privacy_reset();
$GLOBALS['privacy_meta'][7] = array( '_free_library_bookmarks' => array( new stdClass() ) );
$malformed_meta = Free_Library_Privacy_Service::export_profile( 'reader@example.test', 1 );
privacy_assert( is_wp_error( $malformed_meta ), 'malformed bookmark metadata fails rather than being silently coerced' );

$decode_meta = new ReflectionMethod( Free_Library_Privacy_Service::class, 'decode_meta_value' );
privacy_assert( false === $decode_meta->invoke( null, 'b:0;' ), 'a valid serialized false remains false rather than a privacy error' );
privacy_assert( is_wp_error( $decode_meta->invoke( null, 'a:1:{' ) ), 'malformed serialized metadata returns the generic privacy error without an installation error handler' );
$metadata_warning_calls = 0;
set_error_handler( static function ( $severity, $message, $file, $line ) use ( &$metadata_warning_calls ) {
	$metadata_warning_calls++;
	throw new ErrorException( 'private installation error-handler detail', 0, $severity, $file, $line );
} );
try {
	$throwing_handler_meta = $decode_meta->invoke( null, 'a:1:{' );
} finally {
	restore_error_handler();
}
privacy_assert( 1 === $metadata_warning_calls && is_wp_error( $throwing_handler_meta ) && 'free_library_privacy_error' === $throwing_handler_meta->get_error_code() && 'Free Library could not complete this privacy request.' === $throwing_handler_meta->get_error_message() && array( 'status' => 500 ) === $throwing_handler_meta->get_error_data(), 'an installation error handler throwing on a suppressed unserialize warning returns only the generic privacy error' );

class Privacy_Test_Wakeup_Metadata {
	public static $calls = 0;
	public function __wakeup() {
		self::$calls++;
	}
}

class Privacy_Test_Unserialize_Metadata {
	public static $calls = 0;
	public function __unserialize( array $data ): void {
		self::$calls++;
	}
}

foreach ( array( new Privacy_Test_Wakeup_Metadata(), new Privacy_Test_Unserialize_Metadata() ) as $serialized_metadata_object ) {
	$object_meta = $decode_meta->invoke( null, serialize( $serialized_metadata_object ) );
	privacy_assert( is_wp_error( $object_meta ) && 'free_library_privacy_error' === $object_meta->get_error_code(), 'serialized metadata objects are rejected with allowed_classes disabled' );
}
privacy_assert( 0 === Privacy_Test_Wakeup_Metadata::$calls && 0 === Privacy_Test_Unserialize_Metadata::$calls, 'metadata decoding never invokes serialized object wakeup or unserialize hooks' );

privacy_reset();
$wpdb->progress[] = array_merge( privacy_row( 1 ), array( 'locator_json' => '{malformed' ) );
$malformed_row = Free_Library_Privacy_Service::export_progress( 'reader@example.test', 1 );
privacy_assert( is_wp_error( $malformed_row ), 'malformed locator storage fails rather than being silently coerced' );

privacy_reset();
$wpdb->comments = array(
	array( 'id' => 1, 'item_id' => 10, 'user_id' => 7, 'content' => 'My comment', 'type' => 'comment', 'rating' => 0, 'parent_id' => 0, 'status' => 'approved', 'date_created' => '2026-08-23 10:00:00' ),
	array( 'id' => 2, 'item_id' => 10, 'user_id' => 7, 'content' => 'My review', 'type' => 'review', 'rating' => 5, 'parent_id' => 1, 'status' => 'approved', 'date_created' => '2026-08-24 10:00:00' ),
	array( 'id' => 3, 'item_id' => 10, 'user_id' => 8, 'content' => 'Someone else', 'type' => 'comment', 'rating' => 0, 'parent_id' => 1, 'status' => 'approved', 'date_created' => '2026-08-24 11:00:00' ),
);
$comment_export = Free_Library_Privacy_Service::export_comments( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $comment_export ) && true === $comment_export['done'] && 2 === count( $comment_export['data'] ), 'comment export returns only the principal rows on one completed page' );
privacy_assert( false === strpos( json_encode( $comment_export ), 'Someone else' ) && false === strpos( json_encode( $comment_export ), 'user_id' ), 'comment export never includes another member content or raw user IDs' );
$comment_erase = Free_Library_Privacy_Service::erase_comments( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $comment_erase ) && true === $comment_erase['items_removed'] && true === $comment_erase['done'] && 1 === count( $comment_erase['messages'] ), 'comment erasure is bounded, complete, and explains its deliberate anonymisation' );
privacy_assert( 0 === (int) $wpdb->comments[0]['user_id'] && '' === $wpdb->comments[0]['content'] && 0 === (int) $wpdb->comments[0]['rating'] && 'Someone else' === $wpdb->comments[2]['content'], 'comment erasure anonymises the principal rows and keeps other members rows intact' );

privacy_reset();
$wpdb->suggestions = array(
	array( 'id' => 1, 'item_id' => 10, 'kind' => 'correction', 'language_code' => 'de', 'text' => 'My suggestion', 'note' => 'My note', 'state' => 'open', 'created_at' => '2026-08-23 10:00:00', 'suggested_by' => 7, 'text_hash' => 'old' ),
	array( 'id' => 2, 'item_id' => 10, 'kind' => 'correction', 'language_code' => 'de', 'text' => 'Someone else', 'note' => 'Their note', 'state' => 'open', 'created_at' => '2026-08-23 10:00:00', 'suggested_by' => 8, 'text_hash' => 'old' ),
);
$suggestion_export = Free_Library_Privacy_Service::export_translation_suggestions( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $suggestion_export ) && 1 === count( $suggestion_export['data'] ) && 'suggestion-1' === $suggestion_export['data'][0]['item_id'], 'translation-suggestion export returns only the principal suggestion' );
$suggestion_erase = Free_Library_Privacy_Service::erase_translation_suggestions( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $suggestion_erase ) && true === $suggestion_erase['items_removed'] && true === $suggestion_erase['done'] && 1 === count( $suggestion_erase['messages'] ), 'translation-suggestion erasure is complete and explains its deliberate anonymisation' );
privacy_assert( 0 === (int) $wpdb->suggestions[0]['suggested_by'] && '' === $wpdb->suggestions[0]['text'] && '' === $wpdb->suggestions[0]['note'] && hash( 'sha256', '' ) === $wpdb->suggestions[0]['text_hash'] && 'Someone else' === $wpdb->suggestions[1]['text'], 'translation-suggestion erasure clears the principal free text and keeps other members rows' );

privacy_reset();
$wpdb->share_notifications = array(
	array( 'id' => 601, 'sender_id' => 7, 'created_at' => '2026-08-23 10:00:00', 'state' => 'pending', 'email_status' => 'pending', 'in_app_status' => 'pending', 'push_status' => 'pending' ),
	array( 'id' => 602, 'sender_id' => 8, 'created_at' => '2026-08-23 10:00:00', 'state' => 'pending', 'email_status' => 'pending', 'in_app_status' => 'pending', 'push_status' => 'pending' ),
	array( 'id' => 603, 'sender_id' => 8, 'created_at' => '2026-08-23 10:00:00', 'state' => 'pending', 'email_status' => 'pending', 'in_app_status' => 'pending', 'push_status' => 'pending' ),
);
$wpdb->shared_access = array( privacy_shared_access_row( 603, 7 ) );
$share_export = Free_Library_Privacy_Service::export_share_notifications( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $share_export ) && 2 === count( $share_export['data'] ) && 'sent' === $share_export['data'][0]['data'][0]['value'] && 'received' === $share_export['data'][1]['data'][0]['value'], 'share-notification export returns received and sent rows with their direction only' );
$share_erase = Free_Library_Privacy_Service::erase_share_notifications( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $share_erase ) && true === $share_erase['items_removed'] && true === $share_erase['done'] && 1 === count( $share_erase['messages'] ), 'share-notification erasure is bounded and complete' );
privacy_assert( 0 === (int) $wpdb->share_notifications[0]['sender_id'] && ! in_array( 603, array_column( $wpdb->share_notifications, 'id' ), true ) && in_array( 602, array_column( $wpdb->share_notifications, 'id' ), true ), 'share-notification erasure anonymises sent rows and deletes only the received rows' );

privacy_reset();
$wpdb->comments = array( array( 'id' => 1, 'item_id' => 10, 'user_id' => 7, 'content' => 'Mine', 'type' => 'comment', 'rating' => 0, 'parent_id' => 0, 'status' => 'approved', 'date_created' => '2026-08-23 10:00:00' ) );
$wpdb->query_mode = 'false';
$comment_erase_failure = Free_Library_Privacy_Service::erase_comments( 'reader@example.test', 1 );
privacy_assert( is_wp_error( $comment_erase_failure ) && false === strpos( $comment_erase_failure->get_error_message(), 'private SQL detail' ) && 'Mine' === $wpdb->comments[0]['content'], 'a comment-erasure write failure is generic and leaves the row untouched' );

$privacy_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-privacy-service.php' );
$shared_access_start = false === $privacy_source ? false : strpos( $privacy_source, 'private static function export_shared_access_rows' );
$shared_access_end = false === $privacy_source ? false : strpos( $privacy_source, 'private static function resolve_user_id' );
$shared_access_source = false !== $shared_access_start && false !== $shared_access_end ? substr( $privacy_source, $shared_access_start, $shared_access_end - $shared_access_start ) : '';
$source_without_profile_token = false === $privacy_source ? '' : str_replace( '_free_library_profile_sharing_token', '', $privacy_source );
privacy_assert( false !== $privacy_source && false === strpos( $privacy_source, 'Free_Library_LMS_' ) && false === strpos( $privacy_source, 'Free_Library_BP_' ) && false === strpos( $privacy_source, 'source_value' ) && false === strpos( $source_without_profile_token, 'sharing_token' ) && false !== strpos( $privacy_source, 'shared_access' ) && false === strpos( $shared_access_source, 'sharing_token' ) && false === strpos( $shared_access_source, 'Free_Library_Database::instance()->get_table_name( \'items\'' ) && false === strpos( $shared_access_source, 'Free_Library_Database::instance()->get_table_name( \'collections\'' ) && false === strpos( $privacy_source, 'MAX_LONG_TEXT' ) && false === strpos( $privacy_source, 'MAX_PROGRESS_TEXT' ) && 1 === Free_Library_Privacy_Service::PROGRESS_PAGE_SIZE && 1 === Free_Library_Privacy_Service::ANNOTATION_PAGE_SIZE, 'privacy service source permits only direct Library personal rows while excluding resource tokens, LMS, BuddyPress, provider values, and unbounded workspace guards' );
privacy_assert( 1 === substr_count( $privacy_source, "SET user_id = 0, content = '', rating = 0" ) && 1 === substr_count( $privacy_source, "SET suggested_by = 0, text = '', note = ''" ) && 1 === substr_count( $privacy_source, 'SET sender_id = 0' ), 'the new erasers anonymise personal columns instead of deleting rows another member references' );

privacy_reset();
$wpdb->app_connections = array(
	array( 'id' => 1, 'user_id' => 7, 'name' => 'Kitchen e-reader', 'created_at' => '2026-12-01 10:00:00', 'last_used_at' => null ),
	array( 'id' => 2, 'user_id' => 8, 'name' => 'Theirs', 'created_at' => '2026-12-01 10:00:00', 'last_used_at' => null ),
);
$apps      = Free_Library_Privacy_Service::export_reading_apps( 'reader@example.test', 1 );
$apps_data = is_wp_error( $apps ) ? array() : array_column( $apps['data'][0]['data'] ?? array(), 'value' );
privacy_assert( array( 'Kitchen e-reader', '2026-12-01 10:00:00', '' ) === $apps_data && true === $apps['done'], 'reading apps export name, when made and last used' );
privacy_assert( false === strpos( $wpdb->get_results_calls[0]['query'], 'secret_hash' ), 'reading apps export never reads the password hash' );
$erased_apps = Free_Library_Privacy_Service::erase_reading_apps( 'reader@example.test', 1 );
privacy_assert( ! is_wp_error( $erased_apps ) && true === $erased_apps['done'] && 'DELETE FROM wp_free_library_app_connections WHERE user_id = %d ORDER BY id ASC LIMIT %d' === $wpdb->query_calls[0]['query'] && array( 7, 100 ) === $wpdb->query_calls[0]['args'], 'reading app passwords are erased for their owner only' );
privacy_assert( array( 'Theirs' ) === array_column( $wpdb->app_connections, 'name' ), 'and are gone from the table' );

echo 'Privacy service contract tests passed (' . (int) $GLOBALS['privacy_assertions'] . " assertions).\n";
