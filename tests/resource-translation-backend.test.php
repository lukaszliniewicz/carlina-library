<?php

declare( strict_types=1 );

// Standalone resource-translation backend contract test. No WordPress, no
// network, no filesystem outside this repository. Run with:
// php tests/resource-translation-backend.test.php

define( 'ABSPATH', __DIR__ . '/' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
	public function get_error_code() {
		return $this->code; }
	public function get_error_message() {
		return $this->message; }
	public function get_error_data() {
		return $this->data; }
}
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
function __( $text, $domain = '' ) {
	unset( $domain );
	return $text; }
/**
 * Standalone WordPress encoder double with one finite insertion fault.
 *
 * @param mixed $data Data to encode.
 * @return string|false
 */
function wp_json_encode( $data ) {
	if ( isset( $GLOBALS['rt_db'] ) && 'encode_failure' === $GLOBALS['rt_db']->fault && is_array( $data ) && isset( $data['source_version_id'] ) ) {
		return false;
	}
	// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This standalone test defines the WordPress wrapper itself.
	return json_encode( $data );
}
function wp_generate_uuid4() {
	return sprintf( 'uuid-%d', ++$GLOBALS['rt_uuids'] ); }
function get_current_user_id() {
	return (int) $GLOBALS['rt_current_user']; }
function rest_url( $path = '' ) {
	return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' ); }
function add_query_arg( $query, $url ) {
	$sep = false === strpos( (string) $url, '?' ) ? '?' : '&';
	return (string) $url . $sep . http_build_query( (array) $query );
}

final class Free_Library_Media_Capability {
	public static function issue( $item, $action, $resource_type, $resource_id, $ttl = 0, $now = null ) {
		unset( $ttl, $now );
		$id = is_object( $item ) ? (int) ( $item->id ?? 0 ) : 0;
		if ( $id <= 0 || '' === (string) $action || '' === (string) $resource_type || (int) $resource_id <= 0 ) {
			return '';
		}
		return 'testcap-' . $action . '-' . (int) $resource_id;
	}
}

function free_library_normalize_language_code( $input, $fallback = 'en' ) {
	$fallback = is_string( $fallback ) && '' !== $fallback ? $fallback : 'und';
	if ( ! is_scalar( $input ) || '' === trim( (string) $input ) ) {
		return $fallback;
	}
	$raw     = trim( str_replace( '_', '-', (string) $input ) );
	$lookup  = strtolower( $raw );
	$aliases = array(
		'en'      => 'en',
		'pl'      => 'pl',
		'fr'      => 'fr',
		'de'      => 'de',
		'unknown' => 'und',
		'und'     => 'und',
	);
	if ( isset( $aliases[ $lookup ] ) ) {
		return $aliases[ $lookup ];
	}
	if ( ! preg_match( '/^[A-Za-z]{2,8}(?:-[A-Za-z0-9]{1,8})*$/', $raw ) ) {
		return $fallback;
	}
	$parts    = explode( '-', $raw );
	$parts[0] = strtolower( $parts[0] );
	return implode( '-', $parts );
}
function free_library_get_item_permalink( $id_or_slug ) {
	return 'https://example.test/items/' . ( is_object( $id_or_slug ) ? (int) $id_or_slug->id : (string) $id_or_slug );
}
function free_library_get_catalogue_url() {
	return 'https://example.test/library'; }
function trailingslashit( $value ) {
	return rtrim( (string) $value, '/' ) . '/'; }
function free_library_assert_item_library_writable( $item_or_id ) {
	$id = 0;
	if ( is_object( $item_or_id ) && isset( $item_or_id->id ) ) {
		$id = (int) $item_or_id->id;
	} elseif ( is_array( $item_or_id ) && isset( $item_or_id['id'] ) ) {
		$id = (int) $item_or_id['id'];
	} else {
		$id = (int) $item_or_id;
	}
	if ( in_array( $id, $GLOBALS['rt_unwritable'], true ) ) {
		return new WP_Error( 'library_item_managed_by_lms', 'Managed by LMS.', array( 'status' => 409 ) );
	}
	if ( $id <= 0 || ! isset( $GLOBALS['rt_db']->tables['items'][ $id ] ) ) {
		return new WP_Error( 'rest_item_not_found', 'Missing item.', array( 'status' => 404 ) );
	}
	return true;
}
function free_library_get_item_for_permissions( $item ) { return (object) array( 'id' => $item ); }
function free_library_user_can_edit_item( $item_or_id, $params = array(), $user_id = 0 ) {
	unset( $params, $user_id );
	$id = 0;
	if ( is_object( $item_or_id ) && isset( $item_or_id->id ) ) {
		$id = (int) $item_or_id->id;
	} elseif ( is_array( $item_or_id ) && isset( $item_or_id['id'] ) ) {
		$id = (int) $item_or_id['id'];
	} else {
		$id = (int) $item_or_id;
	}
	return in_array( $id, $GLOBALS['rt_editable'], true );
}

final class Free_Library_Database {
	public static function instance() {
		return new self(); }
	public function get_table_name( $name ) {
		$map = array(
			'items'                     => 'wp_free_library_items',
			'item_versions'             => 'wp_free_library_item_versions',
			'item_relations'            => 'wp_free_library_item_relations',
			'item_author_relationships' => 'wp_free_library_item_author_relationships',
			'authors'                   => 'wp_free_library_authors',
		);
		return $map[ $name ] ?? ( 'wp_free_library_' . $name );
	}
}

final class Free_Library_Policy_Service {
	/** Nobody is limited here (ADR-0220). */
	public static function conceals_item( $item, int $user = 0 ): bool {
		return false;
	}
	public static function decide_item_metadata_view( $item ) {
		$id = is_object( $item ) ? (int) ( $item->id ?? 0 ) : (int) ( $item['id'] ?? 0 );
		if ( $id > 0 && $id === $GLOBALS['rt_db']->policy_stale_error_item_id ) {
			$GLOBALS['wpdb']->last_error = 'synthetic stale relation error';
		}
		if ( array_key_exists( $id, $GLOBALS['rt_policy_metadata_raw'] ) ) {
			return $GLOBALS['rt_policy_metadata_raw'][ $id ];
		}
		$allowed = $GLOBALS['rt_policy_metadata'][ $id ] ?? true;
		return array( 'allowed' => $allowed );
	}
	public static function decide_item_content_read( $item ) {
		$id = is_object( $item ) ? (int) ( $item->id ?? 0 ) : (int) ( $item['id'] ?? 0 );
		if ( array_key_exists( $id, $GLOBALS['rt_policy_content_raw'] ) ) {
			return $GLOBALS['rt_policy_content_raw'][ $id ];
		}
		if ( array_key_exists( $id, $GLOBALS['rt_policy_read_items'] ) ) {
			return array( 'allowed' => $GLOBALS['rt_policy_read_items'][ $id ] );
		}
		return array( 'allowed' => $GLOBALS['rt_policy_read'] );
	}
	public static function decide_item_content_download( $item ) {
		unset( $item );
		return array( 'allowed' => $GLOBALS['rt_policy_download'] );
	}
	public static function allows_publication_state( $item, $principal_id ) {
		$status = is_object( $item ) ? (string) ( $item->status ?? '' ) : (string) ( $item['status'] ?? '' );
		if ( 'publish' === $status ) {
			return true;
		}
		if ( (int) $principal_id <= 0 ) {
			return false;
		}
		$id = is_object( $item ) ? (int) ( $item->id ?? 0 ) : (int) ( $item['id'] ?? 0 );
		return in_array( $id, $GLOBALS['rt_editable'], true );
	}
}

final class Resource_Translation_Test_DB {
	public $last_error       = '';
	public $prefix           = 'wp_';
	public $tables           = array();
	public $next_relation_id = 1;
	public $editions         = array();
	/**
	 * Escape LIKE wildcards exactly as WordPress does.
	 *
	 * @param string $text Literal text.
	 * @return string Escaped text.
	 */
	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}
	/**
	 * Fault.
	 *
	 * @var string
	 */
	public $fault = '';
	/**
	 * Item with an injected related-item fault.
	 *
	 * @var int
	 */
	public $descriptor_related_fault_id = 0;
	/**
	 * Item with an injected contributor fault.
	 *
	 * @var int
	 */
	public $descriptor_contributor_fault_item_id = 0;
	/**
	 * Injected contributor fault kind.
	 *
	 * @var string
	 */
	public $descriptor_contributor_fault = '';
	/**
	 * Metadata-column schema probes made by the fixture.
	 *
	 * @var int
	 */
	public $metadata_probe_calls = 0;
	/**
	 * Typed relation reads made by the fixture.
	 *
	 * @var int
	 */
	public $typed_relation_read_calls = 0;
	/**
	 * Item whose policy leaves a stale database error.
	 *
	 * @var int
	 */
	public $policy_stale_error_item_id = 0;
	/**
	 * Source-cycle queries made by the save preflight.
	 *
	 * @var int
	 */
	public $cycle_queries = 0;
	/**
	 * Insert id.
	 *
	 * @var int
	 */
	public $insert_id = 0;
	/**
	 * Active.
	 *
	 * @var bool
	 */
	public $active = false;
	/**
	 * Events.
	 *
	 * @var array
	 */
	public $events = array();
	/**
	 * Item updates.
	 *
	 * @var int
	 */
	public $item_updates = 0;
	/**
	 * Suppressed.
	 *
	 * @var bool
	 */
	private $suppressed = false;
	/**
	 * Savepoints.
	 *
	 * @var array
	 */
	private $savepoints = array();
	/**
	 * Diagnostic.
	 *
	 * @var int
	 */
	private $diagnostic = 0;
	private $snapshot   = null;

	/**
	 * Match wpdb error-suppression state for the real transaction probe.
	 *
	 * @param bool $suppress Whether errors are suppressed.
	 * @return bool Previous suppression state.
	 */
	public function suppress_errors( $suppress = true ) {
		$previous         = $this->suppressed;
		$this->suppressed = $suppress;
		return $previous;
	}

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $arg ) {
			$replacement = is_int( $arg ) || ( is_string( $arg ) && preg_match( '/^-?\d+$/', $arg ) )
				? (string) (int) $arg
				: "'" . addslashes( (string) $arg ) . "'";
			$query       = preg_replace_callback(
				'/%[dis]/',
				static function ( $match ) use ( $arg, $replacement ) {
					return '%i' === $match[0] ? '`' . str_replace( '`', '``', (string) $arg ) . '`' : $replacement;
				},
				$query,
				1
			);
		}
		return $query;
	}

	private function flat( $query ) {
		return preg_replace( '/\s+/', ' ', trim( (string) $query ) );
	}

	public function query( $query ) {
		$sql              = $this->flat( $query );
		$this->last_error = '';
		$this->events[]   = $sql;
		if ( 1 === preg_match( '/^SAVEPOINT (free_library_command_guard_[a-f0-9]+)$/', $sql, $match ) ) {
			if ( 'probe_throw' === $this->fault ) {
				throw new RuntimeException( 'synthetic probe fault' );
			}
			if ( 'probe_unknown' === $this->fault ) {
				$this->last_error = 'synthetic probe unavailable';
				return false;
			}
			if ( $this->active ) {
				$this->savepoints[ $match[1] ] = true;
			}
			return 0;
		}
		if ( 1 === preg_match( '/^RELEASE SAVEPOINT (free_library_command_guard_[a-f0-9]+)$/', $sql, $match ) ) {
			if ( isset( $this->savepoints[ $match[1] ] ) ) {
				unset( $this->savepoints[ $match[1] ] );
				return 0;
			}
			$this->last_error = 'synthetic savepoint absent';
			$this->diagnostic = 1305;
			return false;
		}
		if ( 'START TRANSACTION' === $sql ) {
			if ( 'begin_throw' === $this->fault ) {
				throw new RuntimeException( 'synthetic begin fault' );
			}
			if ( 'begin_false' === $this->fault ) {
				return false;
			}
			$this->snapshot = serialize( array( $this->tables, $this->next_relation_id ) );
			$this->active   = true;
			if ( 'begin_error' === $this->fault ) {
				$this->last_error = 'synthetic begin unavailable';
			}
			if ( 'begin_string' === $this->fault ) {
				return '0';
			}
			return 'begin_bool' === $this->fault ? true : 0;
		}
		if ( in_array( $sql, array( 'COMMIT', 'COMMIT AND NO CHAIN NO RELEASE' ), true ) ) {
			if ( 'commit_throw' === $this->fault ) {
				throw new RuntimeException( 'synthetic commit fault' );
			}
			if ( 'commit_false' === $this->fault ) {
				return false;
			}
			if ( 'commit_bool' === $this->fault ) {
				return true;
			}
			if ( 'commit_error' === $this->fault ) {
				$this->last_error = 'synthetic commit unavailable';
				return 0;
			}
			$this->snapshot = null;
			$this->active   = false;
			return 0;
		}
		if ( in_array( $sql, array( 'ROLLBACK', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			if ( 'rollback_throw' === $this->fault ) {
				throw new RuntimeException( 'synthetic rollback fault' );
			}
			if ( 'rollback_false' === $this->fault ) {
				return false;
			}
			if ( 'rollback_bool' === $this->fault ) {
				return true;
			}
			if ( 'rollback_error' === $this->fault ) {
				$this->last_error = 'synthetic rollback unavailable';
				return 0;
			}
			if ( null !== $this->snapshot ) {
				list( $this->tables, $this->next_relation_id ) = unserialize( $this->snapshot );
				$this->snapshot                                = null;
			}
			$this->active     = false;
			$this->savepoints = array();
			return 0;
		}
		if ( false !== strpos( $sql, 'ALTER TABLE' ) && false !== strpos( $sql, 'relation_metadata' ) ) {
			if ( ! empty( $GLOBALS['rt_mig_alter_fail'] ) ) {
				$this->last_error = 'alter failed';
				return false;
			}
			$GLOBALS['rt_mig_column_present'] = true;
			return true;
		}
		if ( preg_match( '/^DELETE FROM (\S+) WHERE parent_item_id = (\d+) AND relation_type IN \((.*)\)$/', $sql, $m ) ) {
			if ( 'delete_throw' === $this->fault ) {
				throw new RuntimeException( 'synthetic delete fault' );
			}
			if ( 'delete_false' === $this->fault ) {
				return false;
			}
			if ( 'delete_drop' === $this->fault ) {
				return 0;
			}
			$before_count = count( $this->tables['relations'] );
			preg_match_all( "/'([^']+)'/", $m[3], $types );
			$types                     = $types[1];
			$this->tables['relations'] = array_values(
				array_filter(
					$this->tables['relations'],
					static function ( $row ) use ( $m, $types ) {
						return ! ( (int) $row['parent_item_id'] === (int) $m[2] && in_array( $row['relation_type'], $types, true ) );
					}
				)
			);
			$deleted_count             = $before_count - count( $this->tables['relations'] );
			if ( 'delete_wrong_count' === $this->fault ) {
				return $deleted_count + 1;
			}
			if ( 'delete_string' === $this->fault ) {
				return (string) $deleted_count;
			}
			return $deleted_count;
		}
		$this->last_error = 'unsupported query';
		return false;
	}

	public function insert( $table, $data, $format = null ) {
		unset( $format );
		$this->last_error = '';
		$this->events[]   = 'INSERT ' . $table;
		if ( 'wp_free_library_item_relations' === $table ) {
			if ( 'insert_throw' === $this->fault ) {
				throw new RuntimeException( 'synthetic insert fault' );
			}
			if ( in_array( $this->fault, array( 'insert_false', 'rollback_false', 'rollback_throw', 'rollback_error', 'rollback_bool' ), true ) ) {
				return false;
			}
			if ( 'insert_zero' === $this->fault ) {
				return 0;
			}
			if ( 'insert_string' === $this->fault ) {
				return '1';
			}
			if ( 'insert_bool' === $this->fault ) {
				return true;
			}
			$data['id']      = $this->next_relation_id++;
			$this->insert_id = $data['id'];
			if ( 'insert_drop' === $this->fault ) {
				return 1;
			}
			if ( 'wrong_edge_metadata' === $this->fault ) {
				$data['relation_metadata'] = '{"source_citation":"wrong persisted bytes"}';
			}
			if ( 'edge_json_whitespace' === $this->fault ) {
				$data['relation_metadata'] .= ' ';
			}
			if ( 'wrong_edge_source' === $this->fault ) {
				$data['child_item_id'] = 182;
			}
			if ( 'wrong_edge_type' === $this->fault ) {
				$data['relation_type'] = 'edition_of';
			}
			if ( 'wrong_edge_order' === $this->fault ) {
				$data['menu_order'] = 9;
			}
			if ( 'insert_reused_id' === $this->fault ) {
				$data['id']      = 1;
				$this->insert_id = 1;
			}
			$this->tables['relations'][] = $data;
			if ( 'insert_bad_id' === $this->fault ) {
				$this->insert_id = 0;
			}
			if ( 'insert_wrong_id' === $this->fault ) {
				$this->insert_id += 10;
			}
			if ( 'insert_error' === $this->fault ) {
				$this->last_error = 'synthetic insert error';
			}
			return 1;
		}
		$this->last_error = 'unsupported insert';
		return false;
	}

	public function update( $table, $data, $where, $format = null, $where_format = null ) {
		unset( $format, $where_format );
		$this->last_error = '';
		$this->events[]   = 'UPDATE ' . $table;
		if ( 'wp_free_library_items' === $table && isset( $where['id'] ) ) {
			++$this->item_updates;
			if ( 'update_throw' === $this->fault ) {
				throw new RuntimeException( 'synthetic update fault' );
			}
			if ( 'update_false' === $this->fault ) {
				return false;
			}
			if ( 'update_string' === $this->fault ) {
				return '1';
			}
			if ( 'update_bool' === $this->fault ) {
				return true;
			}
			if ( 'update_two' === $this->fault ) {
				return 2;
			}
			if ( 'update_drop' === $this->fault ) {
				return 1;
			}
			if ( 'update_zero_missing' === $this->fault ) {
				return 0;
			}
			$id = (int) $where['id'];
			if ( ! isset( $this->tables['items'][ $id ] ) ) {
				$this->last_error = 'missing row';
				return false;
			}
			if ( in_array( $this->fault, array( 'partial_provenance', 'partial_languages' ), true ) ) {
				$key             = 'partial_provenance' === $this->fault ? 'bibliography_provenance' : 'bibliography_language_codes';
				$old             = json_decode( $this->tables['items'][ $id ]['extra_data'], true );
				$partial         = json_decode( $data['extra_data'], true );
				$partial[ $key ] = $old[ $key ];
				// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Deliberately persist a partial JSON payload in this synthetic database fault.
				$data['extra_data'] = json_encode( $partial );
			}
			foreach ( $data as $key => $value ) {
				$this->tables['items'][ $id ][ $key ] = $value;
			}
			if ( 'unrelated_item_drift' === $this->fault ) {
				$this->tables['items'][ $id ]['title'] = 'unexpected';
			}
			if ( 'update_error' === $this->fault ) {
				$this->last_error = 'synthetic update error';
			}
			if ( 'retained_edge_drift' === $this->fault ) {
				$this->tables['relations'][0]['relation_metadata'] = '';
			}
			if ( 'retained_edge_drop' === $this->fault ) {
				array_shift( $this->tables['relations'] );
			}
			return 'update_zero_exact' === $this->fault ? 0 : 1;
		}
		$this->last_error = 'unsupported update';
		return false;
	}

	/**
	 * Read one synthetic row or the probe diagnostic.
	 *
	 * @param string $query Prepared SQL.
	 * @param string $output Requested output form.
	 * @return object|array|false|null
	 * @throws RuntimeException Finite synthetic read fault.
	 */
	public function get_row( $query, $output = 'OBJECT' ) {
		$sql              = $this->flat( $query );
		$this->last_error = '';
		if ( 'SHOW ERRORS LIMIT 1' === $sql ) {
			return array( 'Code' => $this->diagnostic );
		}
		if ( false !== strpos( $sql, 'FOR UPDATE' ) ) {
			$prefix = $this->item_updates > 0 ? 'item_readback_' : 'locked_';
			if ( $prefix . 'throw' === $this->fault ) {
				throw new RuntimeException( 'synthetic item read fault' );
			}
			if ( $prefix . 'false' === $this->fault ) {
				return false;
			}
			if ( $prefix . 'error' === $this->fault ) {
				$this->last_error = 'synthetic item unavailable';
				return null;
			}
			if ( $prefix . 'malformed' === $this->fault ) {
				return array( 'id' => 180 );
			}
			if ( 'locked_edit_denied' === $this->fault ) {
				$GLOBALS['rt_editable'] = array();
			}
			if ( 'locked_writable_denied' === $this->fault ) {
				$GLOBALS['rt_unwritable'] = array( 180 );
			}
		}
		if ( preg_match( '/FROM (\S+) WHERE id = (\d+)/', $sql, $m ) ) {
			if ( false !== strpos( $m[1], 'free_library_items' ) ) {
				$id  = (int) $m[2];
				$row = $this->tables['items'][ $id ] ?? null;
				if ( false === strpos( $sql, 'FOR UPDATE' ) && 'descriptor_root_throw' === $this->fault ) {
					throw new RuntimeException( 'synthetic descriptor root read failure' );
				}
				if ( false === strpos( $sql, 'FOR UPDATE' ) && 'descriptor_root_error' === $this->fault ) {
					$this->last_error = 'synthetic descriptor root read failure';
					return null;
				}
				if ( false === strpos( $sql, 'FOR UPDATE' ) && 'descriptor_root_false' === $this->fault ) {
					return false;
				}
				if ( false === strpos( $sql, 'FOR UPDATE' ) && 'descriptor_root_nonobject' === $this->fault ) {
					return array( 'id' => $id );
				}
				if ( false === strpos( $sql, 'FOR UPDATE' ) && 'descriptor_root_bad_identity' === $this->fault && is_array( $row ) ) {
					$row['id'] = '0' . $id;
				}
				if ( false === strpos( $sql, 'FOR UPDATE' ) && 'descriptor_root_mismatched_identity' === $this->fault && is_array( $row ) ) {
					$row['id'] = $id + 1;
				}
				if ( false === strpos( $sql, 'FOR UPDATE' ) && $this->descriptor_related_fault_id === $id ) {
					if ( 'descriptor_related_error' === $this->fault ) {
						$this->last_error = 'synthetic related item read failure';
						return null;
					}
					if ( 'descriptor_related_throw' === $this->fault ) {
						throw new RuntimeException( 'synthetic related item read failure' );
					}
					if ( 'descriptor_related_false' === $this->fault ) {
						return false;
					}
					if ( 'descriptor_related_nonobject' === $this->fault ) {
						return array( 'id' => $id );
					}
					if ( 'descriptor_related_mismatched_identity' === $this->fault && is_array( $row ) ) {
						$row['id'] = $id + 1;
					}
					if ( 'descriptor_related_string_identity' === $this->fault && is_array( $row ) ) {
						$row['id'] = (string) $id;
					}
				}
				if ( is_array( $row ) && false !== strpos( $sql, 'FOR UPDATE' ) ) {
					if ( 'item_readback_bad_revision' === $this->fault && $this->item_updates > 0 ) {
						$row['content_revision'] = true;
					}
					if ( 'item_readback_wrong_id' === $this->fault && $this->item_updates > 0 ) {
						$row['id'] = 999;
					}
					if ( 'item_readback_bad_extra' === $this->fault && $this->item_updates > 0 ) {
						$row['extra_data'] = array();
					}
					if ( 'numeric_item_readback' === $this->fault ) {
						$row['id']               = (string) $row['id'];
						$row['content_revision'] = (string) $row['content_revision'];
					}
				}
				return null === $row ? null : ( ARRAY_A === $output ? $row : (object) $row );
			}
		}
		return null;
	}

	public function get_var( $query ) {
		$sql              = $this->flat( $query );
		$this->last_error = '';
		if ( preg_match( "/SHOW TABLES LIKE '([^']+)'/", $sql, $m ) ) {
			return ! empty( $GLOBALS['rt_mig_table_missing'] ) ? null : str_replace( '\\', '', $m[1] );
		}
		if ( false !== strpos( $sql, 'SHOW COLUMNS' ) && false !== strpos( $sql, 'relation_metadata' ) ) {
			++$this->metadata_probe_calls;
			if ( 'metadata_probe_error' === $this->fault ) {
				$this->last_error = 'synthetic metadata column probe failure';
				return null;
			}
			if ( ! empty( $GLOBALS['rt_mig_column_present'] ) ) {
				return 'relation_metadata';
			}
			return $GLOBALS['rt_no_meta_column'] ? null : 'relation_metadata';
		}
		if ( preg_match( '/SELECT content_revision FROM \S+ WHERE id = (\d+)/', $sql, $m ) ) {
			$id = (int) $m[1];
			return isset( $this->tables['items'][ $id ] ) ? $this->tables['items'][ $id ]['content_revision'] : null;
		}
		if ( preg_match( '/SELECT item_id FROM \S+ WHERE id = (\d+)/', $sql, $m ) ) {
			foreach ( $this->tables['versions'] as $row ) {
				if ( (int) $row['id'] === (int) $m[1] ) {
					return $row['item_id'];
				}
			}
			return null;
		}
		return null;
	}

	public function get_col( $query ) {
		$sql              = $this->flat( $query );
		$this->last_error = '';
		if ( preg_match( "/SELECT child_item_id FROM \S+ WHERE parent_item_id IN \((.*)\) AND relation_type = '([^']+)'/", $sql, $m ) ) {
			++$this->cycle_queries;
			switch ( $this->fault ) {
				case 'cycle_read_failure':
					$this->last_error = 'synthetic cycle read unavailable';
					return false;
				case 'cycle_read_null':
					return null;
				case 'cycle_read_throw':
					throw new RuntimeException( 'synthetic cycle reader exception' );
				case 'cycle_read_malformed':
					return array( 'not-a-native-integer' );
				case 'cycle_read_saturated':
					return array_fill( 0, 500, '3' );
				default:
					break;
			}
			$parents = array_map( 'intval', explode( ',', $m[1] ) );
			$out     = array();
			foreach ( $this->tables['relations'] as $row ) {
				if ( in_array( (int) $row['parent_item_id'], $parents, true ) && $row['relation_type'] === $m[2] ) {
					$out[] = $row['child_item_id'];
				}
			}
			return $out;
		}
		if ( preg_match( "/SELECT id FROM \S+ WHERE translation_group_id = '([^']+)' AND id != (\d+)/", $sql, $m ) ) {
			if ( 'descriptor_group_error' === $this->fault ) {
				$this->last_error = 'synthetic related group query failure';
				return array();
			}
			if ( 'descriptor_group_false' === $this->fault ) {
				return false;
			}
			if ( 'descriptor_group_bad_id' === $this->fault ) {
				return array( '0' . ( (int) $m[2] + 1 ) );
			}
			if ( 'descriptor_group_overflow_id' === $this->fault ) {
				return array( '9223372036854775808' );
			}
			if ( 'descriptor_group_string_id' === $this->fault ) {
				return array( (string) ( (int) $m[2] + 1 ) );
			}
			if ( 'descriptor_group_missing_related' === $this->fault ) {
				return array( (int) $m[2] + 1000 );
			}
			$out = array();
			foreach ( $this->tables['items'] as $id => $row ) {
				if ( (string) ( $row['translation_group_id'] ?? '' ) === $m[1] && (int) $id !== (int) $m[2] && 'publish' === ( $row['status'] ?? '' ) ) {
					$out[] = $id;
				}
			}
			return $out;
		}
		return array();
	}

	public function get_results( $query, $output = 'OBJECT' ) {
		$sql              = $this->flat( $query );
		$this->last_error = '';
		if ( preg_match( "/SELECT id, source_version_id, source_metadata FROM \S+ WHERE item_id = (\d+) AND readiness_status = 'ready'/", $sql, $m ) ) {
			return array_values(
				array_filter(
					$this->tables['versions'],
					static function ( $row ) use ( $m ) {
						return (int) $m[1] === (int) $row['item_id'] && 'ready' === ( $row['readiness_status'] ?? '' );
					}
				)
			);
		}
		if ( preg_match( '/FROM `wp_free_library_derived_editions` WHERE version_id IN \(([^)]+)\)/', $sql, $m ) ) {
			return array_values( array_intersect_key( $this->editions, array_flip( array_map( 'intval', explode( ',', $m[1] ) ) ) ) );
		}
		if ( preg_match( '/FROM \S*free_library_items\S* WHERE id IN \(([^)]+)\)/', $sql, $m ) ) {
			$ids = array_map( 'intval', explode( ',', $m[1] ) );
			if ( null !== $this->descriptor_related_fault_id && in_array( $this->descriptor_related_fault_id, $ids, true ) ) {
				if ( 'descriptor_related_error' === $this->fault ) {
					$this->last_error = 'synthetic related item read failure';
					return array();
				}
				if ( 'descriptor_related_throw' === $this->fault ) {
					throw new RuntimeException( 'synthetic related item read failure' );
				}
				if ( 'descriptor_related_false' === $this->fault ) {
					return false;
				}
			}
			$out = array();
			foreach ( $ids as $id ) {
				$row = $this->tables['items'][ $id ] ?? null;
				if ( ! is_array( $row ) ) {
					continue;
				}
				if ( $id === $this->descriptor_related_fault_id && 'descriptor_related_nonobject' === $this->fault ) {
					$out[] = array( 'id' => $id );
					continue;
				}
				if ( $id === $this->descriptor_related_fault_id ) {
					if ( 'descriptor_related_mismatched_identity' === $this->fault ) {
						$row['id'] = $id + 1;
					}
					if ( 'descriptor_related_string_identity' === $this->fault ) {
						$row['id'] = (string) $id;
					}
				}
				$out[] = ARRAY_A === $output ? $row : (object) $row;
			}
			return $out;
		}
		if ( false !== strpos( $sql, 'information_schema.TABLES' ) ) {
			if ( 'engine_throw' === $this->fault ) {
				throw new RuntimeException( 'synthetic engine fault' );
			}
			if ( 'engine_false' === $this->fault ) {
				return false;
			}
			if ( 'engine_error' === $this->fault ) {
				$this->last_error = 'synthetic engine unavailable';
			}
			if ( 'engine_malformed' === $this->fault ) {
				return array(
					array(
						'TABLE_NAME' => true,
						'ENGINE'     => array(),
					),
				);
			}
			$rows = array(
				array(
					'TABLE_NAME' => 'wp_free_library_items',
					'ENGINE'     => 'InnoDB',
				),
				array(
					'TABLE_NAME' => 'wp_free_library_item_relations',
					'ENGINE'     => 'engine_nontransactional' === $this->fault ? 'MyISAM' : 'InnoDB',
				),
			);
			return 'engine_missing' === $this->fault ? array_slice( $rows, 0, 1 ) : $rows;
		}
		if ( false !== strpos( $sql, 'SHOW COLUMNS' ) && false !== strpos( $sql, 'relation_metadata' ) ) {
			return ! empty( $GLOBALS['rt_mig_column_present'] ) ? array( array( 'Field' => 'relation_metadata' ) ) : array();
		}
		if ( preg_match( '/FROM \S*items WHERE id IN \(([^)]+)\)/', $sql, $m ) ) {
			$ids = array_map( 'intval', explode( ',', $m[1] ) );
			if ( in_array( $this->descriptor_related_fault_id, $ids, true ) ) {
				if ( 'descriptor_related_error' === $this->fault ) {
					$this->last_error = 'synthetic related item read failure';
					return array();
				}
				if ( 'descriptor_related_throw' === $this->fault ) {
					throw new RuntimeException( 'synthetic related item read failure' );
				}
				if ( 'descriptor_related_false' === $this->fault ) {
					return false;
				}
			}
			$out = array();
			foreach ( $ids as $id ) {
				$row = $this->tables['items'][ $id ] ?? null;
				if ( null === $row ) {
					continue;
				}
				if ( $id === $this->descriptor_related_fault_id ) {
					if ( 'descriptor_related_nonobject' === $this->fault ) {
						$out[] = array( 'id' => $id );
						continue;
					}
					if ( 'descriptor_related_mismatched_identity' === $this->fault ) {
						$row['id'] = $id + 1;
					}
					if ( 'descriptor_related_string_identity' === $this->fault ) {
						$row['id'] = (string) $id;
					}
				}
				$out[] = (object) $row;
			}
			return $out;
		}
		if ( preg_match( '/FROM \S+ WHERE parent_item_id = (\d+)(?: AND relation_type IN \((.*)\))? ORDER BY/', $sql, $m ) ) {
			$is_readback = $this->item_updates > 0 && false !== strpos( $sql, 'FOR UPDATE' );
			if ( ! $is_readback ) {
				++$this->typed_relation_read_calls;
				if ( 'descriptor_relation_nonarray' === $this->fault ) {
					return false;
				}
			}
			if ( ! $is_readback && 'descriptor_relation_error' === $this->fault ) {
				$this->last_error = 'synthetic descriptor relation unavailable';
				return array();
			}
			if ( ! $is_readback && false !== strpos( $sql, 'FOR UPDATE' ) ) {
				if ( 'relation_before_false' === $this->fault ) {
					return false;
				}
				if ( 'relation_before_throw' === $this->fault ) {
					throw new RuntimeException( 'synthetic preimage fault' );
				}
				if ( 'relation_before_malformed' === $this->fault ) {
					return array( array( 'id' => 1 ) );
				}
			}
			if ( $is_readback && 'relation_readback_throw' === $this->fault ) {
				throw new RuntimeException( 'synthetic relation read fault' );
			}
			if ( $is_readback && 'relation_readback_false' === $this->fault ) {
				return false;
			}
			if ( $is_readback && 'relation_readback_error' === $this->fault ) {
				$this->last_error = 'synthetic relation unavailable';
			}
			if ( $is_readback && 'relation_readback_malformed' === $this->fault ) {
				return array( array( 'id' => 1 ) );
			}
			$types = null;
			if ( isset( $m[2] ) && '' !== $m[2] ) {
				preg_match_all( "/'([^']+)'/", $m[2], $types );
				$types = $types[1];
			}
			$out = array();
			foreach ( $this->tables['relations'] as $row ) {
				// Native ALTER leaves a NULL in the newly added column for existing rows.
				if ( false !== strpos( $sql, 'relation_metadata' ) && ! array_key_exists( 'relation_metadata', $row ) ) {
					$row['relation_metadata'] = null;
				}
				if ( (int) $row['parent_item_id'] === (int) $m[1] && ( null === $types || in_array( $row['relation_type'], $types, true ) ) ) {
					$out[] = $row;
				}
			}
			usort(
				$out,
				static function ( $a, $b ) {
					$order = $a['menu_order'] <=> $b['menu_order'];
					return 0 === $order ? ( $a['id'] <=> $b['id'] ) : $order;
				}
			);
			if ( $is_readback && 'relation_readback_duplicate' === $this->fault ) {
				$out[] = $out[0];
			}
			if ( $is_readback && 'relation_readback_bad_id' === $this->fault ) {
				$out[0]['id'] = true;
			}
			if ( $is_readback && 'relation_readback_bad_metadata' === $this->fault ) {
				$out[0]['relation_metadata'] = array();
			}
			if ( $is_readback && 'relation_readback_bad_order' === $this->fault ) {
				$out[0]['menu_order'] = 0.5;
			}
			if ( $is_readback && 'relation_readback_numeric' === $this->fault ) {
				foreach ( $out as &$row ) {
					foreach ( array( 'id', 'parent_item_id', 'child_item_id', 'menu_order' ) as $key ) {
						if ( null !== $row[ $key ] ) {
							$row[ $key ] = (string) $row[ $key ];
						}
					}
				}
				unset( $row );
			}
			return $out;
		}
		if ( preg_match( '/WHERE (?:[a-z]\.)?item_id (?:= (\d+)|IN \(([^)]+)\))/', $sql, $m ) ) {
			$item_ids = isset( $m[2] ) && '' !== $m[2] ? array_map( 'intval', explode( ',', $m[2] ) ) : array( (int) $m[1] );
			if ( false !== strpos( $sql, 'free_library_item_author_relationships' ) ) {
				foreach ( $item_ids as $item_id ) {
					if ( $item_id !== $this->descriptor_contributor_fault_item_id ) {
						continue;
					}
					if ( 'error' === $this->descriptor_contributor_fault ) {
						$this->last_error = 'synthetic contributor read failure';
						return array();
					}
					if ( 'nonarray' === $this->descriptor_contributor_fault ) {
						return false;
					}
					if ( 'badrow' === $this->descriptor_contributor_fault ) {
						return array( 'malformed contributor row' );
					}
				}
				$out = array();
				foreach ( $this->tables['author_rels'] as $rel ) {
					if ( ! in_array( (int) $rel['item_id'], $item_ids, true ) ) {
						continue;
					}
					$author = $this->tables['authors'][ (int) $rel['author_id'] ] ?? array( 'name' => '' );
					$out[]  = array(
						'item_id'      => $rel['item_id'],
						'author_id'    => $rel['author_id'],
						'author_role'  => $rel['author_role'],
						'display_name' => $rel['display_name'],
						'name'         => $author['name'] ?? '',
					);
				}
				return $out;
			}
			if ( false !== strpos( $sql, 'free_library_item_versions' ) ) {
				$out = array();
				foreach ( $this->tables['versions'] as $row ) {
					if ( in_array( (int) $row['item_id'], $item_ids, true ) ) {
						$out[] = $row;
					}
				}
				usort(
					$out,
					static function ( $a, $b ) {
						return $a['id'] <=> $b['id'];
					}
				);
				return $out;
			}
		}
		return array();
	}
}

require_once __DIR__ . '/../free-library/includes/core/class-free-library-version-withdrawal.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-derived-editions.php';
require_once __DIR__ . '/../free-library/includes/services/class-free-library-bibliography-service.php';
require_once __DIR__ . '/../free-library/includes/services/class-free-library-document-resource-service.php';

$GLOBALS['rt_pass']  = 0;
$GLOBALS['rt_fail']  = 0;
$GLOBALS['rt_uuids'] = 0;

function rt_assert( $condition, $message ) {
	if ( $condition ) {
		++$GLOBALS['rt_pass'];
	} else {
		++$GLOBALS['rt_fail'];
		fwrite( STDERR, "FAIL: {$message}\n" );
	}
}

function rt_status( $error ) {
	$data = $error instanceof WP_Error ? $error->get_error_data() : null;
	return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
}

function rt_reset() {
	$GLOBALS['rt_current_user']        = 7;
	$GLOBALS['rt_editable']            = array();
	$GLOBALS['rt_unwritable']          = array();
	$GLOBALS['rt_policy_metadata']     = array();
	$GLOBALS['rt_policy_read_items']   = array();
	$GLOBALS['rt_policy_metadata_raw'] = array();
	$GLOBALS['rt_policy_content_raw']  = array();
	$GLOBALS['rt_policy_read']         = true;
	$GLOBALS['rt_policy_download']     = true;
	$GLOBALS['rt_no_meta_column']      = false;
	$GLOBALS['rt_mig_table_missing']   = false;
	$GLOBALS['rt_mig_column_present']  = false;
	$GLOBALS['rt_mig_alter_fail']      = false;
	$db                                = new Resource_Translation_Test_DB();
	$db->tables                        = array(
		'items'       => array(),
		'versions'    => array(),
		'relations'   => array(),
		'author_rels' => array(),
		'authors'     => array(),
	);
	$GLOBALS['rt_db']                  = $db;
	$GLOBALS['wpdb']                   = $db;
	Free_Library_Bibliography_Service::reset_metadata_column_cache();
}

function rt_item( $id, array $overrides = array() ) {
	$GLOBALS['rt_db']->tables['items'][ (int) $id ] = array_merge(
		array(
			'id'                   => (int) $id,
			'title'                => 'Item ' . (int) $id,
			'slug'                 => 'item-' . (int) $id,
			'status'               => 'publish',
			'visibility'           => 'public',
			'content_revision'     => 1,
			'language_code'        => 'en',
			'date_display'         => '',
			'translation_group_id' => '',
			'extra_data'           => '',
			'author_id'            => 7,
		),
		$overrides
	);
}

function rt_version( $id, $item_id, array $overrides = array() ) {
	$GLOBALS['rt_db']->tables['versions'][] = array_merge(
		array(
			'id'               => (int) $id,
			'item_id'          => (int) $item_id,
			'file_type'        => 'pdf',
			'source_type'      => 'local_file',
			'source_value'     => 'library/doc.pdf',
			'language_code'    => 'en',
			'variant_label'    => '',
			'version_role'     => 'main',
			'readiness_status' => 'ready',
		),
		$overrides
	);
}

function rt_edge( $parent, $child, $type, array $meta = array() ) {
	$db  = $GLOBALS['rt_db'];
	$row = array(
		'parent_item_id' => (int) $parent,
		'child_item_id'  => (int) $child,
		'relation_type'  => (string) $type,
		'menu_order'     => count( $db->tables['relations'] ),
	);
	if ( ! $GLOBALS['rt_no_meta_column'] ) {
		$row['relation_metadata'] = wp_json_encode( $meta );
	}
	$db->tables['relations'][] = array_merge( array( 'id' => $db->next_relation_id++ ), $row );
}

function rt_contributor( $item_id, $author_id, $role, $name, $display = '' ) {
	$GLOBALS['rt_db']->tables['authors'][ (int) $author_id ] = array(
		'id'   => (int) $author_id,
		'name' => $name,
	);
	$GLOBALS['rt_db']->tables['author_rels'][]               = array(
		'item_id'      => (int) $item_id,
		'author_id'    => (int) $author_id,
		'author_role'  => $role,
		'display_name' => $display,
		'sort_order'   => 0,
	);
}

// Paired-consumer tests reuse the real services with the same isolated database fixture.
if ( defined( 'RESOURCE_TRANSLATION_FIXTURE_ONLY' ) && RESOURCE_TRANSLATION_FIXTURE_ONLY ) {
	return;
}

// 1. GET shape with version pin, languages, provenance, group; reference excluded.
rt_reset();
rt_item(
	10,
	array(
		'content_revision'     => 5,
		'translation_group_id' => 'g1',
		'extra_data'           => wp_json_encode(
			array(
				'bibliography_provenance'     => array(
					'prepared_by'   => 'A. Editor',
					'supplied_by'   => '',
					'authorisation' => array(
						'basis'    => 'licence',
						'issuer'   => 'R',
						'evidence' => '',
					),
					'review_scope'  => 'full',
				),
				'bibliography_language_codes' => array( 'en', 'fr' ),
			)
		),
	)
);
rt_item( 11 );
rt_edge(
	10,
	11,
	'translation_of',
	array(
		'source_version_id' => 101,
		'source_citation'   => '',
		'source_scope'      => 'full',
		'scope_note'        => 'Ch. 1-3',
		'toc_citation'      => 'p.1',
	)
);
rt_edge( 10, 12, 'reference' );
$got = Free_Library_Bibliography_Service::get_bibliography( 10 );
rt_assert( ! is_wp_error( $got ), 'GET bibliography succeeds' );
rt_assert( 5 === $got['expected_revision'], 'GET exposes expected_revision' );
rt_assert( array( 'en', 'fr' ) === $got['language_codes'], 'GET exposes language codes' );
rt_assert( 1 === count( $got['relations'] ) && 101 === $got['relations'][0]['source_version_id'], 'GET exposes pinned version, excludes reference edges' );
rt_assert( 'Ch. 1-3' === $got['relations'][0]['scope_note'] && 'A. Editor' === $got['provenance']['prepared_by'], 'GET exposes scope note and provenance' );
rt_assert( 'g1' === $got['translation_group_id'], 'GET exposes discovery group' );
rt_assert( is_wp_error( Free_Library_Bibliography_Service::get_bibliography( 999 ) ) && 404 === rt_status( Free_Library_Bibliography_Service::get_bibliography( 999 ) ), 'GET missing item 404' );

// 2. SAVE success: revision bump, edge replacement, reference preserved, source untouched.
rt_reset();
rt_item( 20, array( 'content_revision' => 1 ) );
rt_item( 21 );
rt_edge( 20, 22, 'reference' );
$GLOBALS['rt_editable'] = array( 20 );
$source_before          = $GLOBALS['rt_db']->tables['items'][21];
$saved                  = Free_Library_Bibliography_Service::save_bibliography(
	20,
	array(
		'expected_revision' => 1,
		'language_codes'    => array( 'en', 'pl' ),
		'relations'         => array(
			array(
				'relation_type'  => 'translation_of',
				'source_item_id' => 21,
				'source_scope'   => 'full',
			),
		),
		'provenance'        => array(
			'prepared_by'   => 'Ed',
			'supplied_by'   => 'Dep',
			'authorisation' => array(
				'basis'    => 'gift',
				'issuer'   => 'X',
				'evidence' => 'Y',
			),
			'review_scope'  => 'full',
		),
	),
	7
);
rt_assert( ! is_wp_error( $saved ), 'SAVE succeeds' );
rt_assert( 2 === $saved['expected_revision'] && 2 === $GLOBALS['rt_db']->tables['items'][20]['content_revision'], 'SAVE bumps revision by one' );
rt_assert( array( 'en', 'pl' ) === $saved['language_codes'], 'SAVE stores language codes' );
$types = array_column( $GLOBALS['rt_db']->tables['relations'], 'relation_type' );
rt_assert(
	in_array( 'reference', $types, true ) && 1 === count(
		array_filter(
			$GLOBALS['rt_db']->tables['relations'],
			static function ( $r ) {
				return 'translation_of' === $r['relation_type'];
			}
		)
	),
	'SAVE replaces typed edges, preserves reference'
);
rt_assert( $source_before === $GLOBALS['rt_db']->tables['items'][21], 'SAVE never modifies the source record' );

// 3. Stale revision rolls back without partial edges.
rt_reset();
rt_item( 20, array( 'content_revision' => 2 ) );
rt_item( 21 );
rt_edge( 20, 21, 'edition_of' );
$GLOBALS['rt_editable'] = array( 20 );
$stale                  = Free_Library_Bibliography_Service::save_bibliography(
	20,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'  => 'translation_of',
				'source_item_id' => 21,
			),
		),
	),
	7
);
rt_assert( is_wp_error( $stale ) && 409 === rt_status( $stale ), 'SAVE stale revision 409' );
rt_assert( 2 === $GLOBALS['rt_db']->tables['items'][20]['content_revision'], 'stale SAVE keeps revision' );
rt_assert( 1 === count( $GLOBALS['rt_db']->tables['relations'] ) && 'edition_of' === $GLOBALS['rt_db']->tables['relations'][0]['relation_type'], 'stale SAVE rolls back edge deletion' );
$missing_rev = Free_Library_Bibliography_Service::save_bibliography( 20, array( 'relations' => array() ), 7 );
rt_assert( is_wp_error( $missing_rev ) && 400 === rt_status( $missing_rev ), 'SAVE without expected_revision 400' );

// 4. Unknown source needs citation; self and cycles rejected.
rt_reset();
rt_item( 30, array( 'content_revision' => 1 ) );
$GLOBALS['rt_editable'] = array( 30 );
$no_cite                = Free_Library_Bibliography_Service::save_bibliography(
	30,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'  => 'translation_of',
				'source_item_id' => 0,
			),
		),
	),
	7
);
rt_assert( is_wp_error( $no_cite ) && 400 === rt_status( $no_cite ), 'unknown source without citation 400' );
$ext_version = Free_Library_Bibliography_Service::save_bibliography(
	30,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'     => 'translation_of',
				'source_item_id'    => 0,
				'source_version_id' => 9,
				'source_citation'   => 'Pub, 2020',
			),
		),
	),
	7
);
rt_assert( is_wp_error( $ext_version ) && 400 === rt_status( $ext_version ), 'external source cannot pin a version' );
$cite_ok = Free_Library_Bibliography_Service::save_bibliography(
	30,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'   => 'translation_of',
				'source_item_id'  => 0,
				'source_citation' => 'Pub, 2020',
			),
		),
	),
	7
);
rt_assert( ! is_wp_error( $cite_ok ) && 0 === $cite_ok['relations'][0]['source_item_id'], 'unknown source with citation persists' );
$self = Free_Library_Bibliography_Service::save_bibliography(
	30,
	array(
		'expected_revision' => 2,
		'relations'         => array(
			array(
				'relation_type'  => 'translation_of',
				'source_item_id' => 30,
			),
		),
	),
	7
);
rt_assert( is_wp_error( $self ) && 409 === rt_status( $self ), 'self source 409' );

// 5. Two-node and multi-hop same-type cycles rejected; other types pass.
rt_reset();
rt_item( 40, array( 'content_revision' => 1 ) );
rt_item( 41 );
rt_item( 42 );
rt_edge( 41, 40, 'translation_of' );
$GLOBALS['rt_editable'] = array( 40 );
$two_hop                = Free_Library_Bibliography_Service::save_bibliography(
	40,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'  => 'translation_of',
				'source_item_id' => 41,
			),
		),
	),
	7
);
rt_assert( is_wp_error( $two_hop ) && 409 === rt_status( $two_hop ), 'two-node cycle 409' );
rt_reset();
rt_item( 40, array( 'content_revision' => 1 ) );
rt_item( 41 );
rt_item( 42 );
rt_edge( 40, 41, 'translation_of' );
rt_edge( 41, 42, 'translation_of' );
$GLOBALS['rt_editable']                                    = array( 42 );
$GLOBALS['rt_db']->tables['items'][42]['content_revision'] = 1;
$multi_hop = Free_Library_Bibliography_Service::save_bibliography(
	42,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'  => 'translation_of',
				'source_item_id' => 40,
			),
		),
	),
	7
);
rt_assert( is_wp_error( $multi_hop ) && 409 === rt_status( $multi_hop ), 'multi-hop same-type cycle 409' );
$other_type = Free_Library_Bibliography_Service::save_bibliography(
	42,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'  => 'edition_of',
				'source_item_id' => 40,
			),
		),
	),
	7
);
rt_assert( ! is_wp_error( $other_type ), 'cross-type edge is not a cycle' );

// Unavailable cycle proofs refuse before transaction controls or DML.
foreach ( array( 'cycle_read_failure', 'cycle_read_null', 'cycle_read_throw', 'cycle_read_malformed', 'cycle_read_saturated' ) as $fault ) {
	rt_reset();
	rt_item( 1 );
	rt_item( 2 );
	$GLOBALS['rt_editable'] = array( 1 );
	$db                     = $GLOBALS['rt_db'];
	$db->fault              = $fault;
	$before                 = $db->tables;
	$result                 = Free_Library_Bibliography_Service::save_bibliography(
		1,
		array(
			'expected_revision' => 1,
			'relations'         => array(
				array(
					'relation_type'  => 'translation_of',
					'source_item_id' => 2,
				),
			),
		),
		7
	);
	rt_assert( is_wp_error( $result ) && 'bibliography_relations_unavailable' === $result->get_error_code() && 500 === rt_status( $result ), 'unavailable cycle proof returns its finite read failure' );
	rt_assert( $before === $db->tables && array() === $db->events && ! $db->active && 0 === $db->item_updates, 'unavailable cycle proof preserves all rows before transaction admission' );
	rt_assert( 1 === $db->cycle_queries, 'failed or saturated cycle read stops after its first query' );
}

// Complete depth-boundary walks pass; an unvisited frontier stays unavailable.
foreach ( array( 24, 25 ) as $edge_count ) {
	rt_reset();
	rt_item( 1 );
	rt_item( 2 );
	$GLOBALS['rt_editable'] = array( 1 );
	for ( $edge = 0; $edge < $edge_count; ++$edge ) {
		rt_edge( 2 + $edge, 3 + $edge, 'translation_of' );
	}
	$db     = $GLOBALS['rt_db'];
	$before = $db->tables;
	$result = Free_Library_Bibliography_Service::save_bibliography(
		1,
		array(
			'expected_revision' => 1,
			'relations'         => array(
				array(
					'relation_type'  => 'translation_of',
					'source_item_id' => 2,
				),
			),
		),
		7
	);
	if ( 24 === $edge_count ) {
		rt_assert( ! is_wp_error( $result ) && 2 === $db->tables['items'][1]['content_revision'], 'completed acyclic walk at the depth boundary still saves' );
		rt_assert( $before['items'][2] === $db->tables['items'][2], 'successful bounded cycle check preserves the source' );
	} else {
		rt_assert( is_wp_error( $result ) && 'bibliography_relations_unavailable' === $result->get_error_code(), 'unvisited depth frontier is not an acyclic proof' );
		rt_assert( $before === $db->tables && array() === $db->events && ! $db->active, 'depth exhaustion refuses before transaction controls and writes' );
	}
	rt_assert( 25 === $db->cycle_queries, 'source-cycle depth bound remains 25 queries' );
}

// A full visited budget cannot silently discard the remaining frontier.
rt_reset();
rt_item( 1 );
rt_item( 2 );
$GLOBALS['rt_editable'] = array( 1 );
for ( $child = 3; $child < 502; ++$child ) {
	rt_edge( 2, $child, 'translation_of' );
}
$db     = $GLOBALS['rt_db'];
$before = $db->tables;
$result = Free_Library_Bibliography_Service::save_bibliography(
	1,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'  => 'translation_of',
				'source_item_id' => 2,
			),
		),
	),
	7
);
rt_assert( is_wp_error( $result ) && 'bibliography_relations_unavailable' === $result->get_error_code(), 'visited-budget exhaustion remains unavailable' );
rt_assert( $before === $db->tables && array() === $db->events && ! $db->active && 1 === $db->cycle_queries, 'visited-budget refusal preserves the exact graph without further queries' );

// 6. Version pins validated against owning item.
rt_reset();
rt_item( 50, array( 'content_revision' => 1 ) );
rt_item( 51 );
rt_version( 501, 51 );
rt_version( 502, 99 );
$GLOBALS['rt_editable'] = array( 50 );
$pin_ok                 = Free_Library_Bibliography_Service::save_bibliography(
	50,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'     => 'translation_of',
				'source_item_id'    => 51,
				'source_version_id' => 501,
			),
		),
	),
	7
);
rt_assert( ! is_wp_error( $pin_ok ) && 501 === $pin_ok['relations'][0]['source_version_id'], 'matching version pin persists' );
$pin_bad = Free_Library_Bibliography_Service::save_bibliography(
	50,
	array(
		'expected_revision' => 2,
		'relations'         => array(
			array(
				'relation_type'     => 'translation_of',
				'source_item_id'    => 51,
				'source_version_id' => 502,
			),
		),
	),
	7
);
rt_assert( is_wp_error( $pin_bad ) && 400 === rt_status( $pin_bad ), 'foreign version pin 400' );
$pin_missing = Free_Library_Bibliography_Service::save_bibliography(
	50,
	array(
		'expected_revision' => 2,
		'relations'         => array(
			array(
				'relation_type'     => 'translation_of',
				'source_item_id'    => 51,
				'source_version_id' => 999,
			),
		),
	),
	7
);
rt_assert( is_wp_error( $pin_missing ) && 400 === rt_status( $pin_missing ), 'missing version pin 400' );

// 7. Readable-but-not-editable source allowed; LMS-managed own item refused.
rt_reset();
rt_item( 60, array( 'content_revision' => 1 ) );
rt_item( 61 );
$GLOBALS['rt_editable'] = array( 60 );
$readable               = Free_Library_Bibliography_Service::save_bibliography(
	60,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'  => 'translation_of',
				'source_item_id' => 61,
			),
		),
	),
	7
);
rt_assert( ! is_wp_error( $readable ), 'readable source needs no edit rights' );
$GLOBALS['rt_policy_metadata'] = array( 61 => false );
$unreadable                    = Free_Library_Bibliography_Service::save_bibliography(
	60,
	array(
		'expected_revision' => 2,
		'relations'         => array(
			array(
				'relation_type'  => 'translation_of',
				'source_item_id' => 61,
			),
		),
	),
	7
);
rt_assert( is_wp_error( $unreadable ) && 403 === rt_status( $unreadable ), 'unreadable source 403' );
rt_reset();
rt_item( 62, array( 'content_revision' => 1 ) );
rt_item( 63 );
$GLOBALS['rt_editable']   = array( 62 );
$GLOBALS['rt_unwritable'] = array( 62 );
$managed                  = Free_Library_Bibliography_Service::save_bibliography(
	62,
	array(
		'expected_revision' => 1,
		'relations'         => array(),
	),
	7
);
rt_assert( is_wp_error( $managed ) && 409 === rt_status( $managed ), 'LMS-managed own item refused' );
rt_assert( 0 === count( $GLOBALS['rt_db']->tables['relations'] ), 'refused SAVE writes nothing' );

// 8. Pre-migration writes fail closed (never lossy); reads degrade; post-migration writes succeed.
rt_reset();
$GLOBALS['rt_no_meta_column'] = true;
Free_Library_Bibliography_Service::reset_metadata_column_cache();
rt_item( 70, array( 'content_revision' => 1 ) );
rt_item( 71 );
$GLOBALS['rt_editable'] = array( 70 );
$pending                = Free_Library_Bibliography_Service::save_bibliography(
	70,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'  => 'translation_of',
				'source_item_id' => 71,
				'source_scope'   => 'full',
			),
		),
	),
	7
);
rt_assert( is_wp_error( $pending ) && 'bibliography_schema_pending' === $pending->get_error_code(), 'pre-migration SAVE rejected as schema-pending' );
rt_assert( 1 === $GLOBALS['rt_db']->tables['items'][70]['content_revision'] && 0 === count( $GLOBALS['rt_db']->tables['relations'] ), 'rejected SAVE mutates nothing' );
$snapshot_before = serialize( $GLOBALS['rt_db']->tables );
$pending_retry   = Free_Library_Bibliography_Service::save_bibliography(
	70,
	array(
		'expected_revision' => 1,
		'language_codes'    => array( 'en' ),
		'provenance'        => array(
			'prepared_by'   => 'Ed',
			'supplied_by'   => '',
			'authorisation' => array(
				'basis'    => '',
				'issuer'   => '',
				'evidence' => '',
			),
			'review_scope'  => '',
		),
	),
	7
);
rt_assert( is_wp_error( $pending_retry ) && serialize( $GLOBALS['rt_db']->tables ) === $snapshot_before, 'pending WRITE with any mutating keys leaves the full store byte-identical' );
rt_assert( is_wp_error( Free_Library_Bibliography_Service::ensure_translation_source( 70, 71 ) ), 'pre-migration directed edge refused' );
rt_edge( 70, 71, 'translation_of' );
$degraded = Free_Library_Bibliography_Service::get_bibliography( 70 );
rt_assert( ! is_wp_error( $degraded ) && 1 === count( $degraded['relations'] ) && 'unknown' === $degraded['relations'][0]['source_scope'], 'pre-migration reads degrade conservatively' );
$GLOBALS['rt_no_meta_column']     = false;
$GLOBALS['rt_mig_column_present'] = true;
Free_Library_Bibliography_Service::reset_metadata_column_cache();
$migrated = Free_Library_Bibliography_Service::save_bibliography(
	70,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'  => 'translation_of',
				'source_item_id' => 71,
				'source_scope'   => 'full',
				'scope_note'     => 'All chapters',
			),
		),
	),
	7
);
rt_assert( ! is_wp_error( $migrated ) && 'full' === $migrated['relations'][0]['source_scope'] && 'All chapters' === $migrated['relations'][0]['scope_note'], 'post-migration SAVE persists full edge metadata' );

// 9. describe(): discovery, policy-gated URLs, bibliography languages, filtered related.
rt_reset();
rt_item(
	80,
	array(
		'title'                => 'Doc',
		'slug'                 => 'doc',
		'date_display'         => '2nd ed.',
		'translation_group_id' => 'g9',
		'language_code'        => 'pl',
		'extra_data'           => wp_json_encode( array( 'bibliography_language_codes' => array( 'en' ) ) ),
	)
);
rt_item(
	81,
	array(
		'title'         => 'Source',
		'slug'          => 'source-edition',
		'date_display'  => '1st ed.',
		'language_code' => 'de',
	)
);
rt_item( 82, array( 'title' => 'Sibling' ) );
rt_item( 83, array( 'title' => 'Hidden' ) );
$GLOBALS['rt_db']->tables['items'][82]['translation_group_id'] = 'g9';
$GLOBALS['rt_db']->tables['items'][83]['translation_group_id'] = 'g9';
rt_edge( 80, 81, 'translation_of' );
rt_version(
	801,
	80,
	array(
		'file_type'     => 'pdf',
		'language_code' => 'en',
	)
);
rt_version(
	802,
	80,
	array(
		'file_type'     => 'epub',
		'language_code' => 'fr',
	)
);
rt_version(
	803,
	80,
	array(
		'file_type'    => 'pdf',
		'version_role' => 'dub',
	)
);
rt_version(
	804,
	80,
	array(
		'file_type'        => 'pdf',
		'readiness_status' => 'pending',
	)
);
rt_contributor( 80, 5, 'author', 'Writer' );
rt_contributor( 81, 6, 'translator', 'Translator Name' );
$GLOBALS['rt_policy_metadata'] = array( 83 => false );
$GLOBALS['rt_policy_read']     = true;
$GLOBALS['rt_policy_download'] = false;
$desc                          = Free_Library_Document_Resource_Service::describe( 80, 7 );
rt_assert( ! is_wp_error( $desc ), 'describe succeeds' );
rt_assert( array( 'en' ) === $desc['language_codes'], 'descriptor prefers bibliography languages over label language' );
rt_assert( 2 === count( $desc['versions'] ) && ! $desc['metadata_only'], 'discovery keeps ready main versions only' );
rt_assert( null !== $desc['versions'][0]['reader_url'] && null === $desc['versions'][0]['download_url'], 'reader allowed, download denied' );
rt_assert( 'https://example.test/library/reader/801' === $desc['versions'][0]['reader_url'], 'reader URL is the catalogue UI page' );
rt_assert( array( 'en' ) === $desc['versions'][0]['language_codes'] && array( 'fr' ) === $desc['versions'][1]['language_codes'], 'version languages actual' );
rt_assert( 'Writer' === $desc['contributors'][0]['name'] && 'author' === $desc['contributors'][0]['role'], 'canonical contributors' );
$related_ids = array_column( $desc['related_items'], 'item_id' );
rt_assert( in_array( 81, $related_ids, true ) && in_array( 82, $related_ids, true ) && ! in_array( 83, $related_ids, true ), 'related filtered by metadata permission, no recursion' );
foreach ( $desc['related_items'] as $rel ) {
	if ( 81 === $rel['item_id'] ) {
		rt_assert( array( 'Translator Name' ) === $rel['translators'] && '1st ed.' === $rel['edition_label'] && 'translation_of' === $rel['relation'], 'related summary exact title/translator/edition' );
		rt_assert( 'source-edition' === $rel['slug'], 'authorized directed source carries its own catalogue slug without group membership' );
		rt_assert( array( 'de' ) === $rel['language_codes'], 'related row carries its own language codes, not the current item\'s' );
	}
}

// A directed source that also belongs to the group retains its typed position and relation.
$GLOBALS['rt_db']->tables['items'][81]['translation_group_id'] = 'g9';
$overlap_desc = Free_Library_Document_Resource_Service::describe( 80, 7 );
rt_assert( ! is_wp_error( $overlap_desc ), 'typed/group overlap descriptor succeeds' );
$overlap_items = $overlap_desc['related_items'];
rt_assert(
	array( 81, 82 ) === array_column( $overlap_items, 'item_id' ) && 'translation_of' === $overlap_items[0]['relation'] && 'group' === $overlap_items[1]['relation'],
	'typed-over-group overlap is deduplicated after preserving typed-first order and relation'
);

// A typed bibliography read failure must not be presented as successful partial metadata.
rt_reset();
rt_item( 84 );
rt_edge( 84, 85, 'translation_of' );
$GLOBALS['rt_db']->fault = 'descriptor_relation_error';
$failed_relation_desc    = Free_Library_Document_Resource_Service::describe( 84, 7 );
rt_assert(
	is_wp_error( $failed_relation_desc ) && 'document_resource_unavailable' === $failed_relation_desc->get_error_code() && 500 === rt_status( $failed_relation_desc ),
	'isolate typed bibliography failure as unavailable; pre-fix observed ' . ( is_array( $failed_relation_desc ) ? 'successful partial descriptor with ' . count( $failed_relation_desc['related_items'] ?? array() ) . ' related rows' : 'a non-descriptor result' )
);

// Root reads require a native object with the exact positive item identity.
foreach ( array( 'descriptor_root_error', 'descriptor_root_throw', 'descriptor_root_false', 'descriptor_root_nonobject', 'descriptor_root_bad_identity', 'descriptor_root_mismatched_identity' ) as $root_fault ) {
	rt_reset();
	rt_item( 845 );
	$GLOBALS['rt_db']->fault = $root_fault;
	$result                  = Free_Library_Document_Resource_Service::describe( 845, 7 );
	rt_assert(
		is_wp_error( $result ) && 'document_resource_unavailable' === $result->get_error_code() && 500 === rt_status( $result ),
		$root_fault . ' root read is unavailable'
	);
}
rt_reset();
rt_item( 846 );
$GLOBALS['rt_db']->tables['items'][846]['id'] = '846';
$canonical_root                               = Free_Library_Document_Resource_Service::describe( 846, 7 );
rt_assert( ! is_wp_error( $canonical_root ), 'canonical positive decimal root ID is accepted' );
rt_reset();
$missing_root = Free_Library_Document_Resource_Service::describe( 847, 7 );
rt_assert( is_wp_error( $missing_root ) && 'document_resource_not_found' === $missing_root->get_error_code() && 404 === rt_status( $missing_root ), 'clean null root read retains 404' );

// Contributor query/shape failures invalidate the descriptor; clean credits retain printed names, fallback names, roles, and unresolved IDs.
foreach ( array( 'error', 'nonarray', 'badrow' ) as $contributor_fault ) {
	rt_reset();
	rt_item( 848 );
	$GLOBALS['rt_db']->descriptor_contributor_fault_item_id = 848;
	$GLOBALS['rt_db']->descriptor_contributor_fault         = $contributor_fault;
	$result = Free_Library_Document_Resource_Service::describe( 848, 7 );
	rt_assert(
		is_wp_error( $result ) && 'document_resource_unavailable' === $result->get_error_code() && 500 === rt_status( $result ),
		$contributor_fault . ' root contributor read is unavailable'
	);
}
rt_reset();
rt_item( 849 );
rt_contributor( 849, 0, 'author', 'Canonical author', 'Printed credit' );
rt_contributor( 849, 12, null, 'Canonical name' );
$credit_descriptor = Free_Library_Document_Resource_Service::describe( 849, 7 );
rt_assert(
	array(
		array(
			'id'   => 0,
			'name' => 'Printed credit',
			'role' => 'author',
		),
		array(
			'id'   => 12,
			'name' => 'Canonical name',
			'role' => 'author',
		),
	) === $credit_descriptor['contributors'],
	'printed credits, canonical-name fallback, default role, and unresolved author ID remain intact'
);
rt_reset();
rt_item( 850 );
rt_item( 851 );
rt_edge( 850, 851, 'translation_of' );
rt_contributor( 851, 15, 'translator', 'Translator' );
$GLOBALS['rt_db']->descriptor_contributor_fault_item_id = 851;
$GLOBALS['rt_db']->descriptor_contributor_fault         = 'error';
$translator_read_failure                                = Free_Library_Document_Resource_Service::describe( 850, 7 );
rt_assert(
	is_wp_error( $translator_read_failure ) && 'document_resource_unavailable' === $translator_read_failure->get_error_code() && 500 === rt_status( $translator_read_failure ),
	'related translator query failure invalidates the whole descriptor'
);

// Group candidate reads fail closed on database and identity-shape faults.
foreach ( array( 'descriptor_group_error', 'descriptor_group_false', 'descriptor_group_bad_id', 'descriptor_group_overflow_id' ) as $group_fault ) {
	rt_reset();
	rt_item( 850, array( 'translation_group_id' => 'required-read-group' ) );
	rt_item( 851, array( 'translation_group_id' => 'required-read-group' ) );
	$GLOBALS['rt_db']->fault = $group_fault;
	$result                  = Free_Library_Document_Resource_Service::describe( 850, 7 );
	rt_assert(
		is_wp_error( $result ) && 'document_resource_unavailable' === $result->get_error_code() && 500 === rt_status( $result ),
		$group_fault . ' group result is unavailable'
	);
}
rt_reset();
rt_item( 852, array( 'translation_group_id' => 'required-read-group' ) );
rt_item( 853, array( 'translation_group_id' => 'required-read-group' ) );
$GLOBALS['rt_db']->fault = 'descriptor_group_string_id';
$group_string_descriptor = Free_Library_Document_Resource_Service::describe( 852, 7 );
rt_assert(
	! is_wp_error( $group_string_descriptor )
	&& array( 853 ) === array_column( $group_string_descriptor['related_items'], 'item_id' )
	&& 'group' === $group_string_descriptor['related_items'][0]['relation'],
	'canonical positive decimal group IDs are accepted as group summaries'
);
rt_reset();
rt_item( 854, array( 'translation_group_id' => 'required-read-group' ) );
$GLOBALS['rt_db']->fault = 'descriptor_group_missing_related';
$missing_related         = Free_Library_Document_Resource_Service::describe( 854, 7 );
rt_assert( ! is_wp_error( $missing_related ) && array() === $missing_related['related_items'], 'clean null related row remains a successful omission' );

foreach ( array( 'descriptor_related_error', 'descriptor_related_throw', 'descriptor_related_false', 'descriptor_related_nonobject', 'descriptor_related_mismatched_identity' ) as $related_fault ) {
	rt_reset();
	rt_item( 855, array( 'translation_group_id' => 'required-read-group' ) );
	rt_item( 856, array( 'translation_group_id' => 'required-read-group' ) );
	$GLOBALS['rt_db']->descriptor_related_fault_id = 856;
	$GLOBALS['rt_db']->fault                       = $related_fault;
	$result                                        = Free_Library_Document_Resource_Service::describe( 855, 7 );
	rt_assert(
		is_wp_error( $result ) && 'document_resource_unavailable' === $result->get_error_code() && 500 === rt_status( $result ),
		$related_fault . ' related row is unavailable'
	);
}
rt_reset();
rt_item( 857, array( 'translation_group_id' => 'required-read-group' ) );
rt_item( 858, array( 'translation_group_id' => 'required-read-group' ) );
$GLOBALS['rt_db']->descriptor_related_fault_id = 858;
$GLOBALS['rt_db']->fault                       = 'descriptor_related_string_identity';
$related_string_identity                       = Free_Library_Document_Resource_Service::describe( 857, 7 );
rt_assert( ! is_wp_error( $related_string_identity ) && 858 === $related_string_identity['related_items'][0]['item_id'], 'canonical related-row ID is accepted' );

rt_reset();
rt_item( 859 );
rt_edge( 859, 860, 'translation_of' );
$GLOBALS['rt_db']->fault = 'descriptor_relation_nonarray';
$malformed_relation_rows = Free_Library_Document_Resource_Service::describe( 859, 7 );
rt_assert(
	is_wp_error( $malformed_relation_rows ) && 'document_resource_unavailable' === $malformed_relation_rows->get_error_code() && 500 === rt_status( $malformed_relation_rows ),
	'non-array typed relation query result is unavailable'
);

// A failed uncached metadata probe is not treated as a clean absent column or cached.
rt_reset();
rt_item( 861 );
rt_item( 862 );
rt_edge( 861, 862, 'translation_of' );
$GLOBALS['rt_db']->fault = 'metadata_probe_error';
$failed_probe            = Free_Library_Bibliography_Service::get_bibliography( 861 );
rt_assert( is_wp_error( $failed_probe ) && 'bibliography_relations_unavailable' === $failed_probe->get_error_code() && 500 === rt_status( $failed_probe ), 'failed metadata probe returns bibliography unavailable' );
rt_assert( 0 === $GLOBALS['rt_db']->typed_relation_read_calls, 'failed metadata probe does not issue relation SQL' );
$GLOBALS['rt_db']->fault = '';
$recovered_probe         = Free_Library_Bibliography_Service::get_bibliography( 861 );
rt_assert( ! is_wp_error( $recovered_probe ) && 1 === count( $recovered_probe['relations'] ) && 2 === $GLOBALS['rt_db']->metadata_probe_calls, 'uncached failed probe is retried and recovered' );

// A stale prior error with cached schema evidence does not poison a healthy relation read.
rt_reset();
rt_item( 863 );
rt_item( 864 );
rt_edge( 863, 864, 'translation_of' );
$warm_bibliography = Free_Library_Bibliography_Service::get_bibliography( 863 );
rt_assert( ! is_wp_error( $warm_bibliography ), 'clean schema probe warms the relation metadata cache' );
$GLOBALS['rt_db']->policy_stale_error_item_id = 863;
$cached_schema_bibliography                   = Free_Library_Bibliography_Service::get_bibliography( 863 );
rt_assert(
	! is_wp_error( $cached_schema_bibliography ) && 1 === count( $cached_schema_bibliography['relations'] ) && 1 === $GLOBALS['rt_db']->metadata_probe_calls,
	'successful cached-schema query clears stale policy error without re-probing'
);

// 10. Catalogue-only record is metadata-only; unknown language stays empty.
rt_reset();
rt_item(
	90,
	array(
		'title'         => 'External',
		'language_code' => '',
	)
);
$desc_only = Free_Library_Document_Resource_Service::describe( 90, 7 );
rt_assert( ! is_wp_error( $desc_only ) && true === $desc_only['metadata_only'] && array() === $desc_only['versions'], 'catalogue-only is metadata-only' );
rt_assert( array() === $desc_only['language_codes'], 'unknown language stays empty' );

// 10b. Two hosted formats with full access carry canonical capability URLs;
// private denial exposes no version IDs, counts, or formats.
rt_reset();
rt_item( 92, array( 'title' => 'Two-format' ) );
rt_version( 921, 92, array( 'file_type' => 'pdf' ) );
rt_version(
	922,
	92,
	array(
		'file_type'     => 'epub',
		'language_code' => 'fr',
	)
);
$GLOBALS['rt_policy_read']     = true;
$GLOBALS['rt_policy_download'] = true;
$two                           = Free_Library_Document_Resource_Service::describe( 92, 7 );
rt_assert( ! is_wp_error( $two ) && 2 === count( $two['versions'] ) && ! $two['metadata_only'], 'two formats discovered' );
rt_assert( 'https://example.test/library/reader/921' === $two['versions'][0]['reader_url'], 'pdf reader URL canonical' );
rt_assert( false !== strpos( (string) $two['versions'][1]['download_url'], 'media_cap=testcap-download-922' ), 'download URL carries capability' );
$GLOBALS['rt_policy_read']     = false;
$GLOBALS['rt_policy_download'] = false;
$denied                        = Free_Library_Document_Resource_Service::describe( 92, 7 );
rt_assert( ! is_wp_error( $denied ) && true === $denied['metadata_only'] && array() === $denied['versions'], 'content denial exposes no version graph' );

// 10c. Supplied actor must equal the current policy principal.
$mismatch = Free_Library_Document_Resource_Service::describe( 92, 999 );
rt_assert( is_wp_error( $mismatch ) && 403 === rt_status( $mismatch ), 'principal mismatch 403' );

// 11. Pins validated exactly, no fallback; main videos are not documents.
rt_reset();
rt_item( 100 );
rt_version( 1001, 100 );
rt_version( 1002, 100, array( 'version_role' => 'dub' ) );
rt_version( 1003, 100, array( 'readiness_status' => 'pending' ) );
rt_version( 1004, 101 );
rt_version(
	1005,
	100,
	array(
		'file_type'    => 'video',
		'source_type'  => 'youtube',
		'source_value' => 'abc123',
	)
);
$svc = 'Free_Library_Document_Resource_Service';
rt_assert( 404 === rt_status( $svc::describe( 100, 7, array( 9999 ) ) ), 'pin outside item 404' );
rt_assert( 400 === rt_status( $svc::describe( 100, 7, array( 1002 ) ) ), 'non-main pin 400' );
rt_assert( 409 === rt_status( $svc::describe( 100, 7, array( 1003 ) ) ), 'unready pin 409' );
rt_assert( 404 === rt_status( $svc::describe( 100, 7, array( 1004 ) ) ), 'other-item pin 404' );
rt_assert( 400 === rt_status( $svc::describe( 100, 7, array( 1005 ) ) ), 'main video pin rejected' );
rt_assert( 400 === rt_status( $svc::describe( 100, 7, array( '1001' ) ) ), 'string pin rejected: exact integers only' );
rt_assert( 400 === rt_status( $svc::describe( 100, 7, range( 1, 21 ) ) ), 'pin count bounded' );
$discovery = $svc::describe( 100, 7 );
rt_assert( ! is_wp_error( $discovery ) && array( 1001 ) === array_column( $discovery['versions'], 'id' ), 'discovery skips main videos' );
$GLOBALS['rt_policy_read']     = false;
$GLOBALS['rt_policy_download'] = false;
rt_assert( 403 === rt_status( $svc::describe( 100, 7, array( 1001 ) ) ), 'pin without content access 403' );
$GLOBALS['rt_policy_metadata'] = array( 100 => false );
rt_assert( 403 === rt_status( $svc::describe( 100, 7 ) ), 'describe without metadata access 403' );

// 12. describe_many keyed; ensure_translation_source idempotent.
rt_reset();
rt_item( 110 );
rt_item( 111 );
$many = Free_Library_Document_Resource_Service::describe_many( array( array( 'item_id' => 110 ), array( 'item_id' => 111 ), array( 'item_id' => 999 ) ), 7 );
rt_assert( isset( $many[110], $many[111], $many[999] ) && ! is_wp_error( $many[110] ) && is_wp_error( $many[999] ), 'describe_many keyed by item ID' );
rt_item( 120 );
rt_item( 121 );
$first  = Free_Library_Bibliography_Service::ensure_translation_source( 120, 121 );
$second = Free_Library_Bibliography_Service::ensure_translation_source( 120, 121 );
rt_assert( true === $first && true === $second && 1 === count( $GLOBALS['rt_db']->tables['relations'] ), 'ensure_translation_source idempotent' );
rt_assert( is_wp_error( Free_Library_Bibliography_Service::ensure_translation_source( 120, 120 ) ), 'ensure rejects self source' );

// 13. Omitted relations are preserved; explicit [] clears typed only.
rt_reset();
rt_item( 130, array( 'content_revision' => 1 ) );
rt_item( 131 );
rt_edge( 130, 131, 'translation_of', array( 'source_scope' => 'full' ) );
rt_edge( 130, 132, 'reference' );
$GLOBALS['rt_editable'] = array( 130 );
$prov_only              = Free_Library_Bibliography_Service::save_bibliography(
	130,
	array(
		'expected_revision' => 1,
		'provenance'        => array(
			'prepared_by'   => 'Ed',
			'supplied_by'   => '',
			'authorisation' => array(
				'basis'    => '',
				'issuer'   => '',
				'evidence' => '',
			),
			'review_scope'  => '',
		),
	),
	7
);
rt_assert( ! is_wp_error( $prov_only ) && 2 === $prov_only['expected_revision'], 'provenance-only PATCH bumps revision' );
rt_assert( 1 === count( $prov_only['relations'] ) && 'translation_of' === $prov_only['relations'][0]['relation_type'], 'provenance-only PATCH preserves omitted relations' );
$cleared = Free_Library_Bibliography_Service::save_bibliography(
	130,
	array(
		'expected_revision' => 2,
		'relations'         => array(),
	),
	7
);
rt_assert( ! is_wp_error( $cleared ) && array() === $cleared['relations'], 'explicit [] clears typed relations' );
$remaining_types = array_column( $GLOBALS['rt_db']->tables['relations'], 'relation_type' );
rt_assert( array( 'reference' ) === $remaining_types, 'explicit [] never clears reference edges' );
$rev_only = Free_Library_Bibliography_Service::save_bibliography( 130, array( 'expected_revision' => 3 ), 7 );
rt_assert( ! is_wp_error( $rev_only ) && 3 === $rev_only['expected_revision'] && 3 === $GLOBALS['rt_db']->tables['items'][130]['content_revision'], 'revision-only PATCH writes nothing' );

// 14. Strict input: native int revision, known keys, matching actor.
rt_reset();
rt_item( 132, array( 'content_revision' => 1 ) );
$GLOBALS['rt_editable'] = array( 132 );
$coerced                = Free_Library_Bibliography_Service::save_bibliography(
	132,
	array(
		'expected_revision' => '1',
		'relations'         => array(),
	),
	7
);
rt_assert( is_wp_error( $coerced ) && 400 === rt_status( $coerced ), 'coerced string revision rejected' );
$smuggled = Free_Library_Bibliography_Service::save_bibliography(
	132,
	array(
		'expected_revision' => 1,
		'relations'         => array(),
		'publish'           => true,
	),
	7
);
rt_assert( is_wp_error( $smuggled ) && 400 === rt_status( $smuggled ), 'unknown keys rejected' );
$foreign_actor = Free_Library_Bibliography_Service::save_bibliography(
	132,
	array(
		'expected_revision' => 1,
		'relations'         => array(),
	),
	8
);
rt_assert( is_wp_error( $foreign_actor ) && 403 === rt_status( $foreign_actor ), 'mismatched actor rejected' );

// 15. Reader URLs are catalogue UI pages with supported source/format; externals are link-only and safe.
rt_reset();
rt_item( 140 );
rt_version(
	1401,
	140,
	array(
		'file_type'         => 'application/pdf',
		'source_type'       => 'local_file',
		'source_value'      => 'library/a.pdf',
		'original_filename' => 'a.pdf',
	)
);
rt_version(
	1402,
	140,
	array(
		'file_type'    => 'epub',
		'source_type'  => 'media_library_id',
		'source_value' => '77',
	)
);
rt_version(
	1403,
	140,
	array(
		'file_type'    => 'pdf',
		'source_type'  => 'url',
		'source_value' => 'https://cdn.example/x.pdf',
	)
);
rt_version(
	1404,
	140,
	array(
		'file_type'    => 'pdf',
		'source_type'  => 'url',
		'source_value' => 'javascript:alert(1)',
	)
);
rt_version(
	1405,
	140,
	array(
		'file_type'    => 'pdf',
		'source_type'  => 'youtube',
		'source_value' => 'abc123',
	)
);
$GLOBALS['rt_policy_read']     = true;
$GLOBALS['rt_policy_download'] = true;
$ui                            = Free_Library_Document_Resource_Service::describe( 140, 7 );
rt_assert( ! is_wp_error( $ui ), 'UI descriptor succeeds' );
$by_id = array();
foreach ( $ui['versions'] as $entry ) {
	$by_id[ $entry['id'] ] = $entry;
}
rt_assert( 'https://example.test/library/reader/1401' === $by_id[1401]['reader_url'] && 'pdf' === $by_id[1401]['file_type'], 'MIME file type normalized, catalogue reader URL' );
rt_assert( false === strpos( (string) $by_id[1401]['reader_url'], '/wp-json/' ), 'reader points to UI, never the JSON API' );
rt_assert( 'https://example.test/library/reader/1402' === $by_id[1402]['reader_url'], 'media library source readable in UI' );
rt_assert( null === $by_id[1403]['reader_url'] && null === $by_id[1403]['download_url'] && 'https://cdn.example/x.pdf' === $by_id[1403]['external_url'], 'external URL-only offers no hosted delivery' );
rt_assert( null === $by_id[1404]['external_url'], 'unsafe external scheme suppressed' );
rt_assert( null === $by_id[1405]['reader_url'] && null !== $by_id[1405]['download_url'], 'unsupported reader source keeps download only' );

// 16. Explicit [] languages stay empty; absent keys fall back to the label.
rt_reset();
rt_item(
	150,
	array(
		'language_code'    => 'pl',
		'content_revision' => 1,
		'extra_data'       => wp_json_encode( array( 'bibliography_language_codes' => array() ) ),
	)
);
rt_item( 151, array( 'language_code' => 'pl' ) );
$GLOBALS['rt_editable'] = array( 150 );
$explicit_empty         = Free_Library_Document_Resource_Service::describe( 150, 7 );
rt_assert( ! is_wp_error( $explicit_empty ) && array() === $explicit_empty['language_codes'], 'explicit [] stays empty' );
$legacy_absent = Free_Library_Document_Resource_Service::describe( 151, 7 );
rt_assert( ! is_wp_error( $legacy_absent ) && array( 'pl' ) === $legacy_absent['language_codes'], 'absent key falls back to label language' );
$set_empty = Free_Library_Bibliography_Service::save_bibliography(
	150,
	array(
		'expected_revision' => 1,
		'language_codes'    => array(),
	),
	7
);
rt_assert( ! is_wp_error( $set_empty ) && array() === $set_empty['language_codes'], 'PATCH [] persists explicit unknown' );

// Stored declarations retain their JSON shape, raw entry bound and string values.
foreach ( array(
	array( '{}', null ),
	array( '{invalid', null ),
	array( '[]', null ),
	array( '{"bibliography_language_codes":null}', array() ),
	array( '{"bibliography_language_codes":"en"}', array() ),
	array( '{"bibliography_language_codes":{}}', array() ),
	array( '{"bibliography_language_codes":{"0":"en"}}', array() ),
	array( '{"bibliography_language_codes":["en","en",null,7,{},["fr"],"fr"]}', array( 'en', 'fr' ) ),
	array( '{"bibliography_language_codes":["123","0","123"]}', array( '123', '0' ) ),
	array( wp_json_encode( array( 'bibliography_language_codes' => array_fill( 0, 20, 'en' ) ) ), array( 'en' ) ),
	array( wp_json_encode( array( 'bibliography_language_codes' => array_fill( 0, 21, 'en' ) ) ), array() ),
) as $case ) {
	rt_assert( Free_Library_Bibliography_Service::language_codes_from_extra( $case[0] ) === $case[1], 'stored language projection preserves absence, shape, bound and string identity' );
}
rt_reset();
$stored_language_json = wp_json_encode( array( 'bibliography_language_codes' => array_fill( 0, 21, 'en' ) ) );
rt_item(
	152,
	array(
		'language_code' => 'pl',
		'extra_data'    => $stored_language_json,
	)
);
rt_version( 1521, 152, array( 'language_code' => 'mul' ) );
$bounded_bibliography = Free_Library_Bibliography_Service::get_bibliography( 152 );
$bounded_descriptor   = Free_Library_Document_Resource_Service::describe( 152, 7 );
rt_assert( ! is_wp_error( $bounded_bibliography ) && array() === $bounded_bibliography['language_codes'], 'over-limit declaration is explicit unknown in bibliography reads' );
rt_assert( ! is_wp_error( $bounded_descriptor ) && array() === $bounded_descriptor['language_codes'] && array() === $bounded_descriptor['versions'][0]['language_codes'], 'over-limit declaration cannot expand a multilingual descriptor or fall back to its label' );
rt_assert( $stored_language_json === $GLOBALS['rt_db']->tables['items'][152]['extra_data'], 'bounded language reads preserve the exact stored metadata' );

// 17. REST pins reject malformed input instead of falling back to discovery.
if ( ! class_exists( 'WP_REST_Controller' ) ) {
	class WP_REST_Controller {} }
if ( ! class_exists( 'Free_Library_REST_API' ) ) {
	final class Free_Library_REST_API {
		public static function instance() {
			return new self(); }
		public function get_namespace() {
			return 'free-library/v1'; }
	}
}
if ( ! class_exists( 'WP_REST_Response' ) ) {
	final class WP_REST_Response {
		public $data;
		public $status;
		public $headers = array();
		public function __construct( $data = null, $status = 200 ) {
			$this->data   = $data;
			$this->status = $status; }
		public function header( $key, $value ) {
			$this->headers[ $key ] = $value; }
	}
}
if ( ! class_exists( 'Resource_Translation_Test_Request' ) ) {
	final class Resource_Translation_Test_Request implements ArrayAccess {
		private $params;
		public function __construct( array $params = array() ) {
			$this->params = $params; }
		public function get_param( $key ) {
			return $this->params[ $key ] ?? null; }
		public function get_params() {
			return $this->params; }
		public function get_json_params() {
			return $this->params['body'] ?? array(); }
		public function offsetExists( $offset ): bool {
			return isset( $this->params[ $offset ]); }
		public function offsetGet( $offset ): mixed {
			return $this->params[ $offset ] ?? null; }
		public function offsetSet( $offset, $value ): void {
			$this->params[ $offset ] = $value; }
		public function offsetUnset( $offset ): void {
			unset( $this->params[ $offset ]); }
	}
}
require_once __DIR__ . '/../free-library/includes/rest-api/class-free-library-rest-document-resource-controller.php';
$parse      = new ReflectionMethod( 'Free_Library_REST_Document_Resource_Controller', 'parse_version_ids' );
$controller = ( new ReflectionClass( 'Free_Library_REST_Document_Resource_Controller' ) )->newInstanceWithoutConstructor();
rt_assert( array( 12 ) === $parse->invoke( $controller, array( 12, '12' ) ), 'digit strings coerce, duplicates collapse' );
foreach ( array( '1,2', 1.5, '1.5', 0, '0', -3, 'abc', true, array( 1 ) ) as $bad ) {
	rt_assert( is_wp_error( $parse->invoke( $controller, array( $bad ) ) ), 'malformed pin rejected' );
}
rt_assert( is_wp_error( $parse->invoke( $controller, '7' ) ), 'non-array pins rejected' );

// 18. Migration step propagates failures instead of marking success.
require_once __DIR__ . '/../free-library/includes/core/class-free-library-migration.php';
$ensure = new ReflectionMethod( 'Free_Library_Migration', 'ensure_item_relations_metadata_schema' );
rt_reset();
$GLOBALS['rt_mig_table_missing'] = true;
rt_assert( is_wp_error( $ensure->invoke( null ) ), 'missing relations table fails the step' );
rt_reset();
$GLOBALS['rt_mig_column_present'] = true;
rt_assert( true === $ensure->invoke( null ), 'present column succeeds without DDL' );
rt_reset();
$GLOBALS['rt_mig_alter_fail'] = true;
rt_assert( is_wp_error( $ensure->invoke( null ) ), 'failed ALTER fails the step' );
rt_assert( empty( $GLOBALS['rt_mig_column_present'] ), 'failed ALTER leaves no success marker' );
rt_reset();
rt_assert( true === $ensure->invoke( null ), 'missing column migrates' );
rt_assert( ! empty( $GLOBALS['rt_mig_column_present'] ), 'successful ALTER verified by reprobe' );

// 19. Main-form saves preserve protected bibliography keys from stale blobs.
$stored      = wp_json_encode(
	array(
		'bibliography_provenance'     => array(
			'prepared_by'   => 'Ed',
			'supplied_by'   => '',
			'authorisation' => array(
				'basis'    => '',
				'issuer'   => '',
				'evidence' => '',
			),
			'review_scope'  => '',
		),
		'bibliography_language_codes' => array( 'en' ),
		'cover_claim'                 => 'old',
	)
);
$stale       = wp_json_encode( array( 'cover_claim' => 'new' ) );
$merged      = Free_Library_Bibliography_Service::preserve_protected_extra( $stored, $stale );
$merged_data = json_decode( $merged, true );
rt_assert( ! is_wp_error( $merged ) && 'Ed' === $merged_data['bibliography_provenance']['prepared_by'] && array( 'en' ) === $merged_data['bibliography_language_codes'] && 'new' === $merged_data['cover_claim'], 'stale editor blob keeps protected keys, own keys update' );
$conflict      = Free_Library_Bibliography_Service::preserve_protected_extra( $stored, wp_json_encode( array( 'bibliography_language_codes' => array( 'de' ) ) ) );
$conflict_data = json_decode( $conflict, true );
rt_assert( array( 'en' ) === $conflict_data['bibliography_language_codes'], 'stored bibliography wins over main-form claims' );
rt_assert( is_wp_error( Free_Library_Bibliography_Service::preserve_protected_extra( '{broken', $stale ) ), 'corrupt stored blob surfaces instead of merging' );
rt_assert( $stale === Free_Library_Bibliography_Service::preserve_protected_extra( wp_json_encode( array( 'cover_claim' => 'old' ) ), $stale ), 'no protected keys passes through untouched' );

// 20. Public bibliography GET filters private sources through policy.
rt_reset();
rt_item( 160, array( 'content_revision' => 1 ) );
rt_item( 161, array( 'title' => 'Private source' ) );
rt_item( 162, array( 'title' => 'Restricted files' ) );
rt_version( 1601, 162 );
rt_edge(
	160,
	161,
	'translation_of',
	array(
		'source_citation' => 'secret',
		'source_scope'    => 'full',
	)
);
rt_edge(
	160,
	162,
	'translation_of',
	array(
		'source_version_id' => 1601,
		'source_scope'      => 'full',
	)
);
rt_edge(
	160,
	0,
	'translation_of',
	array(
		'source_citation' => 'Public Press, 2020',
		'source_scope'    => 'full',
	)
);
$GLOBALS['rt_policy_metadata']   = array( 161 => false );
$GLOBALS['rt_policy_read_items'] = array( 162 => false );
$filtered                        = Free_Library_Bibliography_Service::get_bibliography( 160 );
rt_assert( ! is_wp_error( $filtered ), 'filtered GET succeeds' );
$shown = array_column( $filtered['relations'], 'source_item_id' );
rt_assert( ! in_array( 161, $shown, true ) && in_array( 162, $shown, true ) && in_array( 0, $shown, true ), 'unreadable source dropped, external citation kept' );
foreach ( $filtered['relations'] as $edge ) {
	if ( 162 === $edge['source_item_id'] ) {
		rt_assert( 0 === $edge['source_version_id'], 'pin hidden without source content access' );
	}
}
$GLOBALS['rt_policy_metadata'] = array( 160 => false );
rt_assert( 403 === rt_status( Free_Library_Bibliography_Service::get_bibliography( 160 ) ), 'private own item GET forbidden' );

// Unpublished sources are omitted in view context unless the caller may
// edit the source; edit context returns them to an editor of the target.
rt_reset();
rt_item( 210, array( 'content_revision' => 1 ) );
rt_item( 211, array( 'title' => 'Draft source', 'status' => 'draft' ) );
rt_item( 212, array( 'title' => 'Editable draft source', 'status' => 'draft' ) );
rt_item( 213, array( 'title' => 'Published source' ) );
$GLOBALS['rt_editable'] = array( 212 );
rt_edge( 210, 211, 'translation_of', array( 'source_citation' => 'Draft citation', 'source_scope' => 'full' ) );
rt_edge( 210, 212, 'translation_of', array( 'source_scope' => 'full' ) );
rt_edge( 210, 213, 'translation_of', array( 'source_scope' => 'full' ) );
$view_bibliography = Free_Library_Bibliography_Service::get_bibliography( 210 );
rt_assert( ! is_wp_error( $view_bibliography ) && array( 212, 213 ) === array_column( $view_bibliography['relations'], 'source_item_id' ), 'view omits unpublished source the caller may not edit and keeps editable and published sources' );
$edit_bibliography = Free_Library_Bibliography_Service::get_bibliography( 210, 'edit' );
rt_assert( ! is_wp_error( $edit_bibliography ) && array( 211, 212, 213 ) === array_column( $edit_bibliography['relations'], 'source_item_id' ), 'edit context returns the unpublished source relation' );
$view_response = $controller->get_bibliography( new Resource_Translation_Test_Request( array( 'id' => 210 ) ) );
rt_assert( $view_response instanceof WP_REST_Response && array( 212, 213 ) === array_column( $view_response->data['relations'], 'source_item_id' ), 'REST view bibliography omits the unpublished source' );
rt_assert( array( 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache' ) === $view_response->headers, 'REST bibliography response is private no-store' );
$refused_edit = $controller->get_bibliography( new Resource_Translation_Test_Request( array( 'id' => 210, 'context' => 'edit' ) ) );
rt_assert( is_wp_error( $refused_edit ) && 403 === rt_status( $refused_edit ) && 'You do not have permission to edit this item.' === $refused_edit->get_error_message(), 'REST edit bibliography refuses a non-editor with the edit-permission 403' );
$GLOBALS['rt_editable'] = array( 210, 212 );
$edit_response          = $controller->get_bibliography( new Resource_Translation_Test_Request( array( 'id' => 210, 'context' => 'edit' ) ) );
rt_assert( $edit_response instanceof WP_REST_Response && array( 211, 212, 213 ) === array_column( $edit_response->data['relations'], 'source_item_id' ), 'REST edit bibliography returns every relation to an editor' );
rt_assert( array( 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache' ) === $edit_response->headers, 'REST edit bibliography response is private no-store' );

// Public raw inputs retain finite failures before policy or transaction work.
rt_reset();
rt_item( 190 );
$before_raw = $GLOBALS['rt_db']->tables;
foreach ( array( null, true, (object) array() ) as $raw_input ) {
	$raw_save      = Free_Library_Bibliography_Service::save_bibliography( 190, $raw_input, 7 );
	$raw_relations = Free_Library_Bibliography_Service::normalize_relations( $raw_input );
	rt_assert( is_wp_error( $raw_save ) && 'bibliography_input_invalid' === $raw_save->get_error_code() && 400 === rt_status( $raw_save ), 'raw bibliography input keeps its finite 400' );
	rt_assert( is_wp_error( $raw_relations ) && 'bibliography_relations_invalid' === $raw_relations->get_error_code() && 400 === rt_status( $raw_relations ), 'raw relation input keeps its finite 400' );
}
rt_assert( $before_raw === $GLOBALS['rt_db']->tables && array() === $GLOBALS['rt_db']->events && 0 === $GLOBALS['rt_db']->item_updates, 'invalid raw inputs perform no writes or transaction controls' );

// Raw policy envelopes remain guarded independently of declaration types.
foreach ( array(
	'null'        => array( null, false ),
	'scalar'      => array( true, false ),
	'object'      => array( (object) array( 'allowed' => true ), false ),
	'empty'       => array( array(), false ),
	'false'       => array( array( 'allowed' => false ), false ),
	'truthy-int'  => array( array( 'allowed' => 1 ), true ),
	'truthy-text' => array( array( 'allowed' => 'permitted' ), true ),
) as $name => list( $decision, $allowed ) ) {
	rt_reset();
	rt_item( 190 );
	rt_item( 191 );
	$GLOBALS['rt_editable'] = array( 190 );
	rt_version( 1911, 191 );
	rt_edge(
		190,
		191,
		'revision_of',
		array(
			'source_version_id' => 1911,
			'source_scope'      => 'full',
		)
	);
	$before                                 = $GLOBALS['rt_db']->tables;
	$GLOBALS['rt_policy_metadata_raw'][190] = $decision;
	$own                                    = Free_Library_Bibliography_Service::get_bibliography( 190 );
	rt_assert( $allowed ? ! is_wp_error( $own ) : 403 === rt_status( $own ), $name . ': raw owned metadata envelope preserves admission' );
	unset( $GLOBALS['rt_policy_metadata_raw'][190] );
	$GLOBALS['rt_policy_metadata_raw'][191] = $decision;
	$source                                 = Free_Library_Bibliography_Service::get_bibliography( 190 );
	rt_assert( ! is_wp_error( $source ) && ( $allowed ? 1 : 0 ) === count( $source['relations'] ), $name . ': raw source metadata envelope preserves filtering' );
	unset( $GLOBALS['rt_policy_metadata_raw'][191] );
	$GLOBALS['rt_policy_content_raw'][191] = $decision;
	$content                               = Free_Library_Bibliography_Service::get_bibliography( 190 );
	rt_assert( ! is_wp_error( $content ) && ( $allowed ? 1911 : 0 ) === $content['relations'][0]['source_version_id'], $name . ': raw source content envelope preserves pin admission' );
	rt_assert( $before === $GLOBALS['rt_db']->tables && array() === $GLOBALS['rt_db']->events && 0 === $GLOBALS['rt_db']->item_updates, $name . ': guarded reads do not write' );
	$GLOBALS['rt_policy_metadata_raw'][191] = $decision;
	$saved                                  = Free_Library_Bibliography_Service::save_bibliography(
		190,
		array(
			'expected_revision' => 1,
			'relations'         => array(
				array(
					'relation_type'  => 'revision_of',
					'source_item_id' => 191,
				),
			),
		),
		7
	);
	rt_assert( $allowed ? ! is_wp_error( $saved ) : 403 === rt_status( $saved ), $name . ': raw source metadata envelope preserves save admission' );
	if ( ! $allowed ) {
		rt_assert( $before === $GLOBALS['rt_db']->tables && array() === $GLOBALS['rt_db']->events && 0 === $GLOBALS['rt_db']->item_updates, $name . ': unavailable source authority refuses before writes' );
	}
}

$legacy_metadata_unavailable = array(
	'allowed' => false,
	'reason'  => array(
		'code'       => 'legacy_item_metadata_unavailable',
		'diagnostic' => 'private-policy-diagnostic',
	),
);

// Root bibliography metadata-read failures retain an operation-owned 500.
rt_reset();
rt_item( 192 );
$GLOBALS['rt_policy_metadata_raw'][192] = $legacy_metadata_unavailable;
$unavailable_bibliography_root          = Free_Library_Bibliography_Service::get_bibliography( 192 );
rt_assert(
	is_wp_error( $unavailable_bibliography_root )
	&& 'bibliography_item_unavailable' === $unavailable_bibliography_root->get_error_code()
	&& 500 === rt_status( $unavailable_bibliography_root ),
	'root bibliography metadata unavailability maps to bibliography-item 500'
);

// Typed-source metadata-read failures fail the whole bibliography result.
rt_reset();
rt_item( 193 );
rt_item( 194 );
rt_edge( 193, 194, 'translation_of' );
$GLOBALS['rt_policy_metadata_raw'][194] = $legacy_metadata_unavailable;
$unavailable_bibliography_source        = Free_Library_Bibliography_Service::get_bibliography( 193 );
rt_assert(
	is_wp_error( $unavailable_bibliography_source )
	&& 'bibliography_source_unavailable' === $unavailable_bibliography_source->get_error_code()
	&& 500 === rt_status( $unavailable_bibliography_source ),
	'typed-source metadata unavailability fails the direct bibliography instead of omitting the relation'
);

// Malformed or unrelated reason metadata never upgrades an allowed decision.
foreach (
	array(
		'non-array-reason' => 'legacy_item_metadata_unavailable',
		'missing-code'     => array( 'diagnostic' => 'private-policy-diagnostic' ),
		'different-code'   => array( 'code' => 'another_metadata_condition' ),
	) as $reason_case => $reason
) {
	rt_reset();
	rt_item( 195 );
	$GLOBALS['rt_policy_metadata_raw'][195] = array(
		'allowed' => true,
		'reason'  => $reason,
	);
	$allowed_metadata                       = Free_Library_Bibliography_Service::get_bibliography( 195 );
	rt_assert( ! is_wp_error( $allowed_metadata ), $reason_case . ': allowed bibliography metadata remains allowed' );
}

// 21. describe_many unions pins for repeated items.
rt_reset();
rt_item( 170 );
rt_version( 1701, 170 );
rt_version( 1702, 170, array( 'file_type' => 'epub' ) );
$union = Free_Library_Document_Resource_Service::describe_many(
	array(
		array(
			'item_id'     => 170,
			'version_ids' => array( 1701 ),
		),
		array(
			'item_id'     => 170,
			'version_ids' => array( 1702, 1701 ),
		),
	),
	7
);
rt_assert( isset( $union[170] ) && ! is_wp_error( $union[170] ) && array( 1701, 1702 ) === array_column( $union[170]['versions'], 'id' ), 'repeated item unions pins' );

// Count equality cannot prove the requested edge metadata persisted.
rt_reset();
rt_item( 180 );
rt_item( 181 );
$GLOBALS['rt_editable']  = array( 180 );
$GLOBALS['rt_db']->fault = 'wrong_edge_metadata';
$wrong_edge              = Free_Library_Bibliography_Service::save_bibliography(
	180,
	array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'  => 'translation_of',
				'source_item_id' => 181,
			),
		),
	),
	7
);
rt_assert( is_wp_error( $wrong_edge ), 'SAVE refuses count-matched wrong edge metadata' );

/** Seed the direct-save family without copying its normalization or persistence code. */
function rt_save_seed() {
	rt_reset();
	rt_item( 180, array( 'extra_data' => '{"opaque":{"keep":true},"bibliography_language_codes":["en"],"bibliography_provenance":{"prepared_by":"Old editor"}}' ) );
	rt_item( 181 );
	rt_item( 182 );
	rt_version( 1811, 181 );
	rt_edge( 180, 181, 'reference' );
	$GLOBALS['rt_db']->tables['relations'][0]['relation_metadata'] = null;
	$GLOBALS['rt_db']->tables['relations'][0]['menu_order']        = null;
	rt_edge( 180, 182, 'lms_linked' );
	$GLOBALS['rt_db']->tables['relations'][1]['relation_metadata'] = 'opaque bytes';
	$GLOBALS['rt_db']->tables['relations'][1]['menu_order']        = -3;
	rt_edge( 180, 0, 'custom' );
	rt_edge( 180, 181, 'edition_of' );
	rt_edge( 181, 182, 'reference' );
	$GLOBALS['rt_editable'] = array( 180 );
	return array(
		'expected_revision' => 1,
		'relations'         => array(
			array(
				'relation_type'     => 'translation_of',
				'source_item_id'    => 181,
				'source_version_id' => 1811,
				'source_scope'      => 'full',
				'scope_note'        => 'Selected scope',
				'toc_citation'      => 'p. 3',
			),
		),
		'language_codes'    => array( 'pl', 'de' ),
		'provenance'        => array(
			'prepared_by'   => 'Reviewed editor',
			'supplied_by'   => 'Donor',
			'authorisation' => array(
				'basis'    => 'permission',
				'issuer'   => 'Author',
				'evidence' => 'Synthetic reference',
			),
			'review_scope'  => 'full',
		),
	);
}

// Direct-save native-compatible acknowledgements and full persistence proof.
$save_cases = array(
	'exact_replace'                  => array( '', 'replace', null ),
	'omitted_relations'              => array( '', 'omit', null ),
	'explicit_typed_clear'           => array( '', 'clear', null ),
	'revision_only_no_probe'         => array( 'probe_unknown', 'readonly', null ),
	'zero_exact'                     => array( 'update_zero_exact', 'replace', null ),
	'numeric_item'                   => array( 'numeric_item_readback', 'replace', null ),
	'numeric_edges'                  => array( 'relation_readback_numeric', 'replace', null ),
	'delete_dropped'                 => array( 'delete_drop', 'replace', 'bibliography_relations_failed' ),
	'delete_false_without_error'     => array( 'delete_false', 'replace', 'bibliography_relations_failed' ),
	'delete_wrong_count'             => array( 'delete_wrong_count', 'replace', 'bibliography_relations_failed' ),
	'delete_string'                  => array( 'delete_string', 'replace', 'bibliography_relations_failed' ),
	'delete_throw'                   => array( 'delete_throw', 'replace', 'bibliography_relations_failed' ),
	'insert_zero'                    => array( 'insert_zero', 'replace', 'bibliography_relations_failed' ),
	'insert_false'                   => array( 'insert_false', 'replace', 'bibliography_relations_failed' ),
	'insert_throw'                   => array( 'insert_throw', 'replace', 'bibliography_relations_failed' ),
	'insert_string'                  => array( 'insert_string', 'replace', 'bibliography_relations_failed' ),
	'insert_bool'                    => array( 'insert_bool', 'replace', 'bibliography_relations_failed' ),
	'insert_drop'                    => array( 'insert_drop', 'replace', 'bibliography_readback_failed' ),
	'insert_bad_id'                  => array( 'insert_bad_id', 'replace', 'bibliography_relations_failed' ),
	'insert_reused_id'               => array( 'insert_reused_id', 'replace', 'bibliography_relations_failed' ),
	'insert_wrong_id'                => array( 'insert_wrong_id', 'replace', 'bibliography_readback_failed' ),
	'insert_error'                   => array( 'insert_error', 'replace', 'bibliography_relations_failed' ),
	'encode_failure'                 => array( 'encode_failure', 'replace', 'bibliography_relations_failed' ),
	'edge_metadata_bytes'            => array( 'wrong_edge_metadata', 'replace', 'bibliography_readback_failed' ),
	'edge_equivalent_json_bytes'     => array( 'edge_json_whitespace', 'replace', 'bibliography_readback_failed' ),
	'edge_source'                    => array( 'wrong_edge_source', 'replace', 'bibliography_readback_failed' ),
	'edge_type'                      => array( 'wrong_edge_type', 'replace', 'bibliography_readback_failed' ),
	'edge_order'                     => array( 'wrong_edge_order', 'replace', 'bibliography_readback_failed' ),
	'item_dropped'                   => array( 'update_drop', 'replace', 'bibliography_readback_failed' ),
	'item_zero_missing'              => array( 'update_zero_missing', 'replace', 'bibliography_readback_failed' ),
	'partial_provenance'             => array( 'partial_provenance', 'replace', 'bibliography_readback_failed' ),
	'partial_languages'              => array( 'partial_languages', 'replace', 'bibliography_readback_failed' ),
	'unrelated_item_drift'           => array( 'unrelated_item_drift', 'replace', 'bibliography_readback_failed' ),
	'retained_edge_drift'            => array( 'retained_edge_drift', 'omit', 'bibliography_readback_failed' ),
	'retained_edge_drop'             => array( 'retained_edge_drop', 'replace', 'bibliography_readback_failed' ),
	'item_update_false'              => array( 'update_false', 'replace', 'bibliography_revision_failed' ),
	'item_update_throw'              => array( 'update_throw', 'replace', 'bibliography_revision_failed' ),
	'item_update_error'              => array( 'update_error', 'replace', 'bibliography_revision_failed' ),
	'item_update_bool'               => array( 'update_bool', 'replace', 'bibliography_revision_failed' ),
	'item_update_string'             => array( 'update_string', 'replace', 'bibliography_revision_failed' ),
	'item_update_two'                => array( 'update_two', 'replace', 'bibliography_revision_failed' ),
	'item_readback_false'            => array( 'item_readback_false', 'replace', 'bibliography_readback_failed' ),
	'item_readback_error'            => array( 'item_readback_error', 'replace', 'bibliography_readback_failed' ),
	'item_readback_throw'            => array( 'item_readback_throw', 'replace', 'bibliography_readback_failed' ),
	'item_readback_malformed'        => array( 'item_readback_malformed', 'replace', 'bibliography_readback_failed' ),
	'item_readback_bad_revision'     => array( 'item_readback_bad_revision', 'replace', 'bibliography_readback_failed' ),
	'item_readback_wrong_id'         => array( 'item_readback_wrong_id', 'replace', 'bibliography_readback_failed' ),
	'item_readback_bad_extra'        => array( 'item_readback_bad_extra', 'replace', 'bibliography_readback_failed' ),
	'relation_readback_false'        => array( 'relation_readback_false', 'replace', 'bibliography_readback_failed' ),
	'relation_readback_error'        => array( 'relation_readback_error', 'replace', 'bibliography_readback_failed' ),
	'relation_readback_throw'        => array( 'relation_readback_throw', 'replace', 'bibliography_readback_failed' ),
	'relation_readback_malformed'    => array( 'relation_readback_malformed', 'replace', 'bibliography_readback_failed' ),
	'relation_readback_duplicate'    => array( 'relation_readback_duplicate', 'replace', 'bibliography_readback_failed' ),
	'relation_readback_bad_id'       => array( 'relation_readback_bad_id', 'replace', 'bibliography_readback_failed' ),
	'relation_readback_bad_order'    => array( 'relation_readback_bad_order', 'replace', 'bibliography_readback_failed' ),
	'relation_readback_bad_metadata' => array( 'relation_readback_bad_metadata', 'replace', 'bibliography_readback_failed' ),
	'relation_before_false'          => array( 'relation_before_false', 'replace', 'bibliography_relations_unavailable' ),
	'relation_before_throw'          => array( 'relation_before_throw', 'replace', 'bibliography_relations_unavailable' ),
	'relation_before_malformed'      => array( 'relation_before_malformed', 'replace', 'bibliography_relations_unavailable' ),
	'locked_false'                   => array( 'locked_false', 'replace', 'bibliography_item_unavailable' ),
	'locked_error'                   => array( 'locked_error', 'replace', 'bibliography_item_unavailable' ),
	'locked_throw'                   => array( 'locked_throw', 'replace', 'bibliography_item_unavailable' ),
	'locked_malformed'               => array( 'locked_malformed', 'replace', 'bibliography_item_unavailable' ),
	'locked_edit_denied'             => array( 'locked_edit_denied', 'replace', 'bibliography_forbidden' ),
	'locked_writable_denied'         => array( 'locked_writable_denied', 'replace', 'library_item_managed_by_lms' ),
	'active_caller'                  => array( '', 'caller', 'bibliography_transaction_failed' ),
	'unknown_caller'                 => array( 'probe_unknown', 'replace', 'bibliography_transaction_failed' ),
	'throwing_probe'                 => array( 'probe_throw', 'replace', 'bibliography_transaction_failed' ),
	'engine_missing'                 => array( 'engine_missing', 'replace', 'bibliography_transaction_failed' ),
	'engine_nontransactional'        => array( 'engine_nontransactional', 'replace', 'bibliography_transaction_failed' ),
	'engine_false'                   => array( 'engine_false', 'replace', 'bibliography_transaction_failed' ),
	'engine_error'                   => array( 'engine_error', 'replace', 'bibliography_transaction_failed' ),
	'engine_throw'                   => array( 'engine_throw', 'replace', 'bibliography_transaction_failed' ),
	'engine_malformed'               => array( 'engine_malformed', 'replace', 'bibliography_transaction_failed' ),
	'begin_false'                    => array( 'begin_false', 'replace', 'bibliography_transaction_failed' ),
	'begin_error'                    => array( 'begin_error', 'replace', 'bibliography_transaction_failed' ),
	'begin_throw'                    => array( 'begin_throw', 'replace', 'bibliography_transaction_failed' ),
	'begin_bool'                     => array( 'begin_bool', 'replace', 'bibliography_transaction_failed' ),
	'begin_string'                   => array( 'begin_string', 'replace', 'bibliography_transaction_failed' ),
	'commit_false'                   => array( 'commit_false', 'replace', 'bibliography_transaction_failed' ),
	'commit_error'                   => array( 'commit_error', 'replace', 'bibliography_transaction_failed' ),
	'commit_throw'                   => array( 'commit_throw', 'replace', 'bibliography_transaction_failed' ),
	'commit_bool'                    => array( 'commit_bool', 'replace', 'bibliography_transaction_failed' ),
	'rollback_false_uncertain'       => array( 'rollback_false', 'replace', 'bibliography_transaction_failed' ),
	'rollback_error_uncertain'       => array( 'rollback_error', 'replace', 'bibliography_transaction_failed' ),
	'rollback_throw_uncertain'       => array( 'rollback_throw', 'replace', 'bibliography_transaction_failed' ),
	'rollback_bool_uncertain'        => array( 'rollback_bool', 'replace', 'bibliography_transaction_failed' ),
	'locked_revision_conflict'       => array( '', 'stale', 'bibliography_revision_conflict' ),
);
foreach ( $save_cases as $name => list( $fault, $save_mode, $expected_code ) ) {
	$input = rt_save_seed();
	$db    = $GLOBALS['rt_db'];
	if ( 'omit' === $save_mode ) {
		unset( $input['relations'] );
		$db->tables['relations'][3]['relation_metadata'] = null;
		$db->tables['relations'][3]['menu_order']        = null;
	}
	if ( 'clear' === $save_mode ) {
		$input = array(
			'expected_revision' => 1,
			'relations'         => array(),
		);
	}
	if ( 'readonly' === $save_mode ) {
		$input = array( 'expected_revision' => 1 );
	}
	if ( 'stale' === $save_mode ) {
		$input['expected_revision'] = 2;
	}
	if ( 'caller' === $save_mode ) {
		$db->query( 'START TRANSACTION' );
		$db->tables['items'][180]['caller_sentinel'] = 'caller-work';
		$db->events                                  = array();
	}
	$db->fault = $fault;
	$before    = $db->tables;
	$result    = Free_Library_Bibliography_Service::save_bibliography( 180, $input, 7 );
	$controls  = array_values(
		array_filter(
			$db->events,
			static function ( $sql ) {
				return 1 === preg_match( '/^(?:START TRANSACTION|COMMIT|ROLLBACK|INSERT|UPDATE|DELETE)\b/', $sql );
			}
		)
	);
	$rollbacks = count( array_filter( $controls, static fn( $sql ) => 'ROLLBACK AND NO CHAIN NO RELEASE' === $sql ) );
	$commits   = count( array_filter( $controls, static fn( $sql ) => 'COMMIT AND NO CHAIN NO RELEASE' === $sql ) );
	$uncertain = 0 === strpos( $fault, 'rollback_' );
	$preflight = 'caller' === $save_mode || 0 === strpos( $fault, 'probe_' ) || 0 === strpos( $fault, 'engine_' );
	if ( null !== $expected_code ) {
		rt_assert( is_wp_error( $result ) && $expected_code === $result->get_error_code(), $name . ': exact finite refusal' );
		if ( ! $uncertain ) {
			rt_assert( $db->tables === $before, $name . ': full item/source/version/edge preimages retained' );
		}
		if ( $preflight ) {
			rt_assert( array() === $controls, $name . ': no BEGIN/end or DML on caller refusal' );
		} else {
			rt_assert( 1 === $rollbacks && ( 0 === strpos( $fault, 'commit_' ) ? 1 : 0 ) === $commits, $name . ': exactly one owned rollback and no later commit' );
		}
		if ( $uncertain ) {
			rt_assert( $db->active && $db->tables !== $before && 'bibliography_transaction_failed' === $result->get_error_code(), $name . ': rollback uncertainty is explicit, never clean success' );
		} else {
			rt_assert( ( 'caller' === $save_mode ) === $db->active, $name . ': correct transaction ownership retained' );
		}
	} else {
		rt_assert( ! is_wp_error( $result ), $name . ': save succeeds' );
		$revision = 'readonly' === $save_mode ? 1 : 2;
		rt_assert( $revision === $db->tables['items'][180]['content_revision'] && $revision === $result['expected_revision'], $name . ': exact revision and GET-shaped response' );
		rt_assert( 0 === $rollbacks && ( 'readonly' === $save_mode ? 0 : 1 ) === $commits && ! $db->active, $name . ': owned transaction closes once' );
		rt_assert( $before['items'][181] === $db->tables['items'][181] && $before['items'][182] === $db->tables['items'][182] && $before['versions'] === $db->tables['versions'], $name . ': source rows and versions untouched' );
		if ( in_array( $save_mode, array( 'omit', 'readonly' ), true ) ) {
			rt_assert( $before['relations'] === $db->tables['relations'], $name . ': all omitted IDs, NULLs, order and metadata retained exactly' );
		} else {
			$kept     = array_values( array_filter( $db->tables['relations'], static fn( $row ) => ! in_array( $row['relation_type'], Free_Library_Bibliography_Service::relation_types(), true ) ) );
			$old_kept = array_values( array_filter( $before['relations'], static fn( $row ) => ! in_array( $row['relation_type'], Free_Library_Bibliography_Service::relation_types(), true ) ) );
			rt_assert( $kept === $old_kept, $name . ': reference/LMS/custom and unrelated-parent rows retain exact bytes' );
			if ( 'clear' === $save_mode ) {
				rt_assert( array() === $result['relations'], $name . ': explicit clear removes typed only' );
			}
			if ( 'replace' === $save_mode ) {
				$edge = $result['relations'][0];
				rt_assert( 1 === count( $result['relations'] ) && 'translation_of' === $edge['relation_type'] && 181 === $edge['source_item_id'] && 1811 === $edge['source_version_id'] && 'Selected scope' === $edge['scope_note'], $name . ': requested edge identity and metadata persisted' );
				$extra = json_decode( $db->tables['items'][180]['extra_data'], true );
				rt_assert( array( 'keep' => true ) === $extra['opaque'] && array( 'pl', 'de' ) === $extra['bibliography_language_codes'] && 'Reviewed editor' === $extra['bibliography_provenance']['prepared_by'], $name . ': merged metadata preserves opaque values' );
			}
		}
	}
	if ( $db->active ) {
		$db->fault = '';
		$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
	}
}

// An unpublished public item's bibliography is missing to a non-editor and
// readable to an editor.
rt_reset();
rt_item( 190, array( 'status' => 'draft' ) );
$unpublished_bibliography = Free_Library_Bibliography_Service::get_bibliography( 190 );
rt_assert( is_wp_error( $unpublished_bibliography ) && 'bibliography_item_not_found' === $unpublished_bibliography->get_error_code() && 404 === rt_status( $unpublished_bibliography ), 'unpublished public bibliography is missing for a non-editor' );
$GLOBALS['rt_editable'] = array( 190 );
$editor_bibliography = Free_Library_Bibliography_Service::get_bibliography( 190 );
rt_assert( ! is_wp_error( $editor_bibliography ) && 190 === $editor_bibliography['item_id'], 'unpublished public bibliography is readable for an editor' );

// The statement of why an item may be offered (ADR-0209).
$permission = array(
	'basis' => 'permission',
	'from'  => 'Example Press',
);
rt_assert( array( 'basis' => 'permission', 'from' => 'Example Press', 'date' => '', 'note' => '' ) === Free_Library_Bibliography_Service::normalize_rights( $permission ), 'rights: a field left out is empty' );
rt_assert( ! is_wp_error( Free_Library_Bibliography_Service::normalize_rights( array( 'basis' => '' ) ) ), 'rights: an empty basis takes the statement back' );
$refused = array(
	'not an object'            => 'own',
	'unknown basis'            => array( 'basis' => 'fair_use' ),
	'permission of nobody'     => array( 'basis' => 'permission' ),
	'somebody for own work'    => array( 'basis' => 'own', 'from' => 'Example Press' ),
	'text without basis'       => array( 'note' => 'x' ),
	'client record'            => array( 'basis' => 'own', 'recorded' => array() ),
	'not text'                 => array( 'basis' => 'own', 'note' => 5 ),
	'from too long'            => array( 'basis' => 'permission', 'from' => str_repeat( 'a', 301 ) ),
	'date too long'            => array( 'basis' => 'own', 'date' => str_repeat( 'a', 51 ) ),
	'note too long'            => array( 'basis' => 'own', 'note' => str_repeat( 'a', 501 ) ),
);
foreach ( $refused as $case => $input ) {
	$result = Free_Library_Bibliography_Service::normalize_rights( $input );
	rt_assert( is_wp_error( $result ) && 'bibliography_rights_invalid' === $result->get_error_code() && 400 === rt_status( $result ), 'rights refused: ' . $case );
}

$record  = array( 'at' => '2026-01-01T00:00:00Z', 'by' => 7, 'through' => 'agent' );
$damaged = array(
	null,
	'',
	'{broken',
	'{"rights":"own"}',
	wp_json_encode( array( 'rights' => array( 'basis' => 'own' ) ) ),
	wp_json_encode( array( 'rights' => array( 'basis' => 'fair_use', 'recorded' => $record ) ) ),
	wp_json_encode( array( 'rights' => array( 'basis' => 'permission', 'recorded' => $record ) ) ),
	wp_json_encode( array( 'rights' => array( 'basis' => '', 'recorded' => $record ) ) ),
	wp_json_encode( array( 'rights' => array( 'basis' => 'own', 'recorded' => array( 'at' => 'x', 'by' => '7', 'through' => 'agent' ) ) ) ),
);
foreach ( $damaged as $index => $raw ) {
	rt_assert( null === Free_Library_Bibliography_Service::rights_from_extra( $raw ), 'rights: a damaged statement reads as none (' . $index . ')' );
}

$stated = Free_Library_Bibliography_Service::extra_with_rights( '{"opaque":{"keep":true}}', $permission + array( 'date' => '', 'note' => '' ), 7 );
$read   = Free_Library_Bibliography_Service::rights_from_extra( $stated );
rt_assert( is_array( $read ) && 'Example Press' === $read['from'] && 7 === $read['recorded']['by'] && 'agent' === $read['recorded']['through'] && 1 === preg_match( '/^\d{4}-\d\d-\d\dT\d\d:\d\d:\d\dZ$/', $read['recorded']['at'] ), 'rights: stored with who, when in UTC and by which way' );
rt_assert( array( 'keep' => true ) === json_decode( $stated, true )['opaque'], 'rights: other metadata stays' );
rt_assert( '{"opaque":{"keep":true}}' === Free_Library_Bibliography_Service::extra_with_rights( $stated, array( 'basis' => '', 'from' => '', 'date' => '', 'note' => '' ), 7 ), 'rights: taking back leaves the rest' );
rt_assert( is_wp_error( Free_Library_Bibliography_Service::extra_with_rights( '{broken', $read['recorded'], 7 ) ), 'rights: a record is not a statement' );

// Saves of the whole form keep it, and never take it from the request.
$forged = wp_json_encode( array( 'rights' => array( 'basis' => 'own', 'recorded' => $record ), 'opaque' => 1 ) );
foreach ( array( '{"opaque":2}', $forged, '', null, '[]' ) as $incoming ) {
	$merged = Free_Library_Bibliography_Service::preserve_protected_extra( $stated, $incoming );
	rt_assert( $read === Free_Library_Bibliography_Service::rights_from_extra( $merged ), 'rights: a form save keeps the statement: ' . var_export( $incoming, true ) );
}
foreach ( array( null, '', '{"opaque":2}' ) as $stored ) {
	$merged = Free_Library_Bibliography_Service::preserve_protected_extra( $stored, $forged );
	rt_assert( array( 'opaque' => 1 ) === json_decode( $merged, true ), 'rights: a form save cannot state them: ' . var_export( $stored, true ) );
}

// PATCH with rights only changes the statement and the revision, nothing else.
rt_reset();
rt_item( 300, array( 'extra_data' => '{"opaque":{"keep":true},"bibliography_provenance":{"prepared_by":"Editor","authorisation":{"basis":"gift"}}}' ) );
rt_item( 301 );
rt_edge( 300, 301, 'translation_of' );
$GLOBALS['rt_editable'] = array( 300 );
$before_item            = $GLOBALS['rt_db']->tables['items'][300];
$before_edges           = $GLOBALS['rt_db']->tables['relations'];
$saved                  = Free_Library_Bibliography_Service::save_bibliography( 300, array( 'expected_revision' => 1, 'rights' => $permission ), 7, 'edit' );
$after_item             = $GLOBALS['rt_db']->tables['items'][300];
$after_extra            = json_decode( $after_item['extra_data'], true );
unset( $after_extra['rights'] );
rt_assert( ! is_wp_error( $saved ) && 'Example Press' === $saved['rights']['from'] && 7 === $saved['rights']['recorded']['by'], 'rights PATCH: saved and returned with its record' );
rt_assert( $before_edges === $GLOBALS['rt_db']->tables['relations'] && json_decode( $before_item['extra_data'], true ) === $after_extra, 'rights PATCH: relations and other metadata unchanged' );
rt_assert( array_diff_key( $before_item, array_flip( array( 'extra_data', 'content_revision' ) ) ) === array_diff_key( $after_item, array_flip( array( 'extra_data', 'content_revision' ) ) ) && 2 === $after_item['content_revision'], 'rights PATCH: no other column changes' );
$view = Free_Library_Bibliography_Service::get_bibliography( 300 );
rt_assert( 'Example Press' === $view['rights']['from'] && ! isset( $view['rights']['recorded'] ), 'rights GET: readers are not told who recorded it' );
$later = Free_Library_Bibliography_Service::save_bibliography( 300, array( 'expected_revision' => 2, 'language_codes' => array( 'en' ) ), 7, 'edit' );
rt_assert( ! is_wp_error( $later ) && $saved['rights'] === $later['rights'], 'rights: a section left out stays' );
$stale = Free_Library_Bibliography_Service::save_bibliography( 300, array( 'expected_revision' => 2, 'rights' => array( 'basis' => 'own' ) ), 7 );
rt_assert( is_wp_error( $stale ) && 409 === rt_status( $stale ), 'rights PATCH: guarded by the revision' );
rt_assert( 'Example Press' === Free_Library_Bibliography_Service::get_bibliography( 300 )['rights']['from'], 'rights: a refused save leaves the statement' );
$client_record = Free_Library_Bibliography_Service::save_bibliography( 300, array( 'expected_revision' => 3, 'rights' => $saved['rights'] ), 7 );
rt_assert( is_wp_error( $client_record ) && 'bibliography_rights_invalid' === $client_record->get_error_code(), 'rights PATCH: a record sent by a client is refused' );

// The statement cannot be taken back while an edition made by machine is offered.
$take_back = array( 'expected_revision' => 3, 'rights' => array( 'basis' => '' ) );
$offered   = array(
	'the edition itself' => array( array( 'id' => 3001 ), 3001 ),
	'a copy of one'      => array( array( 'id' => 3002, 'source_version_id' => 2001 ), 2001 ),
);
foreach ( $offered as $case => $setup ) {
	rt_version( $setup[0]['id'], 300, $setup[0] + array( 'readiness_status' => 'ready', 'source_metadata' => null ) );
	$GLOBALS['rt_db']->editions = array( $setup[1] => array( 'version_id' => $setup[1] ) );
	$refused                    = Free_Library_Bibliography_Service::save_bibliography( 300, $take_back, 7 );
	rt_assert( is_wp_error( $refused ) && 'bibliography_rights_needed' === $refused->get_error_code() && 409 === rt_status( $refused ), 'rights needed: ' . $case );
	$GLOBALS['rt_db']->tables['versions'] = array();
}
rt_assert( 3 === $GLOBALS['rt_db']->tables['items'][300]['content_revision'], 'rights needed: nothing changes' );
rt_version( 3001, 300, array( 'readiness_status' => 'waiting', 'source_metadata' => null ) );
rt_version( 3003, 300, array( 'readiness_status' => 'ready', 'source_metadata' => wp_json_encode( array( Free_Library_Version_Withdrawal::MARKER_KEY => array() ) ) ) );
$GLOBALS['rt_db']->editions = array( 3001 => array( 'version_id' => 3001 ), 3003 => array( 'version_id' => 3003 ) );
$taken                      = Free_Library_Bibliography_Service::save_bibliography( 300, $take_back, 7 );
rt_assert( ! is_wp_error( $taken ) && null === $taken['rights'], 'rights: taken back when the editions wait or are withdrawn' );

fwrite( STDOUT, "resource-translation-backend: {$GLOBALS['rt_pass']} passed, {$GLOBALS['rt_fail']} failed\n" );
exit( $GLOBALS['rt_fail'] > 0 ? 1 : 0 );
