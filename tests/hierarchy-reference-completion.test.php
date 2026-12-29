<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- The dotted standalone fixture contains required WordPress dependency doubles.
/** Exercise actual hierarchy/reference services with isolated current facts and family rollback. */
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The isolated fixture groups minimal WordPress dependency doubles.
declare( strict_types=1 );
define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );

/** Minimal finite WordPress error. */
final class WP_Error {
	/**
	 * Error code.
	 *
	 * @var string
	 */
	public $code;
	/**
	 * Safe message.
	 *
	 * @var string
	 */
	public $message;
	/**
	 * Error details.
	 *
	 * @var array
	 */
	public $data;
	/**
	 * Store an exact finite failure.
	 *
	 * @param string $code Code.
	 * @param string $message Message.
	 * @param array  $data Details.
	 */
	public function __construct( $code, $message, $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}
}
/**
 * Translation double.
 *
 * @param string $text Text.
 * @param string $domain Domain.
 * @return string Text.
 */
function __( $text, $domain = '' ) { // phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed -- Function and class doubles share this standalone fixture.
	unset( $domain );
	return $text;
}
/**
 * Error predicate.
 *
 * @param mixed $value Result.
 * @return bool Error status.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error; }
/**
 * No option is stored.
 *
 * @param string $name     Option.
 * @param mixed  $fallback Answer without one.
 * @return mixed
 */
function get_option( $name, $fallback = false ) {
	unset( $name );
	return $fallback;
}
/**
 * Preserve the existing writable guard and its explicit current principal input.
 *
 * @param mixed $item Current item.
 * @return true|WP_Error Writable result.
 */
function free_library_assert_item_library_writable( $item ) {
	$GLOBALS['hierarchy_guards'][] = $item;
	return $GLOBALS['hierarchy_guard_result'];
}
/**
 * Observe per-child edit admission independently of the parent's guard.
 *
 * @param object $item Current stored child.
 * @return mixed Selected exact, malformed or throwing policy outcome.
 * @throws RuntimeException Selected unavailable-policy fixture.
 */
function free_library_user_can_edit_item( $item ) {
	$GLOBALS['hierarchy_edit_calls'][] = $item;
	if ( 'throw' === $GLOBALS['hierarchy_edit_result'] ) {
		throw new RuntimeException( 'Private policy diagnostic.' );
	}
	if ( is_callable( $GLOBALS['hierarchy_edit_result'] ) ) {
		return ( $GLOBALS['hierarchy_edit_result'] )( $item );
	}
	return $GLOBALS['hierarchy_edit_result'];
}
/**
 * Record fixture event order.
 *
 * @param string $event Event name.
 */
function hierarchy_record_event( $event ) {
	$GLOBALS['hierarchy_events'][] = $event;
}
/**
 * Count visits to one current-fact phase.
 *
 * @param string $phase Phase name.
 * @return int Number of visits.
 */
function hierarchy_phase_count( $phase ) {
	return count( array_keys( $GLOBALS['wpdb']->phases, $phase, true ) );
}
/**
 * Build a canonical author row with finite omissions or value overrides.
 *
 * @param array $overrides Replacement fields.
 * @param array $omitted Fields to omit.
 * @return object Current row.
 */
function hierarchy_author_row( $overrides = array(), $omitted = array() ) {
	$row = array(
		'author_id'           => 51,
		'canonical_author_id' => 51,
		'author_role'         => 'author',
		'display_name'        => 'Current display credit',
	);
	foreach ( $omitted as $field ) {
		unset( $row[ $field ] );
	}
	return (object) array_merge( $row, $overrides );
}
/**
 * Resolve current fixture rows for the real recursive preflight.
 *
 * @param mixed $item Stored row or item identity.
 * @return object|null Current permissions row.
 */
function free_library_get_item_for_permissions( $item ) {
	if ( is_object( $item ) ) {
		return $item;
	}
	if ( is_array( $item ) ) {
		return (object) $item;
	}
	return isset( $GLOBALS['wpdb']->items[ $item ] ) ? (object) $GLOBALS['wpdb']->items[ $item ] : null;
}
/** Record the single error-boundary cache invalidation. */
function free_library_bump_public_cache_version() {
	++$GLOBALS['hierarchy_cache']; }
/**
 * Isolated key sanitizer.
 *
 * @param string $value Key.
 * @return string Key.
 */
function sanitize_key( $value ) {
	return strtolower( $value ); }
/**
 * Isolated language normalizer preserving the healthy fallback route.
 *
 * @param string $value Language.
 * @param string $fallback Fallback.
 * @return string Language.
 */
function free_library_normalize_language_code( $value, $fallback = 'und' ) {
	return $value ? strtolower( $value ) : $fallback; }
/**
 * Current principal for legacy author fallback.
 *
 * @return int Principal.
 */
function get_current_user_id() {
	return 3; }
/**
 * Encoded JSON may independently fail.
 *
 * @param mixed $value Metadata.
 * @return string|false Encoded bytes.
 */
function wp_json_encode( $value ) {
	return $GLOBALS['hierarchy_encode_fail'] ? false : json_encode( $value ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- The WordPress encoder double delegates to native JSON once; calling itself would recurse.
}
/**
 * Current public permalink double.
 *
 * @param string $slug Slug.
 * @return string URL.
 */
function free_library_get_item_permalink( $slug ) {
	return '/items/' . $slug; }
/**
 * Current thumbnail DTO double.
 *
 * @param object $item Item.
 * @return array Image DTO.
 */
function free_library_get_thumbnail_image_data( $item ) {
	unset( $item );
	return array( 'src' => '/fixture.png' ); }
/** Minimal current metadata policy, retaining the caller's share token. */
final class Free_Library_Policy_Service {
	/**
	 * Record the unchanged metadata-policy consumer.
	 *
	 * @param object $item Target.
	 * @param string $token Explicit token.
	 * @return array Metadata decision.
	 */
	public static function decide_item_metadata_view( $item, $token ) {
		$GLOBALS['hierarchy_policy_calls'][] = array( $item->id, $token );
		return array( 'allowed' => true );
	}
}
/** Minimal table-name owner. */
final class Free_Library_Database {
	/**
	 * Return the stateless table-name owner.
	 *
	 * @return self Dependency.
	 */
	public static function instance() {
		return new self(); }
	/**
	 * Map a logical identifier.
	 *
	 * @param string $name Name.
	 * @return string Identifier.
	 */
	public function get_table_name( $name ) {
		return 'fixture_free_library_' . $name; }
}
/** Taxonomy proof double for only the inherited preflight protocol. */
final class Free_Library_Taxonomy_Service {
	/**
	 * Resolve a supplied type without writing taxonomy state.
	 *
	 * @param string $slug Type slug.
	 * @return array Original result interface.
	 */
	public function get_term_id_by_slug_result( $slug ) {
		$GLOBALS['hierarchy_type_calls'][] = $slug;
		return array(
			'query_failed' => false,
			'found'        => false,
			'value'        => null,
		);
	}
}
/** Faultable child writer, retaining payloads and later-family witnesses. */
final class Hierarchy_Child_Writer {
	/**
	 * Child calls.
	 *
	 * @var array
	 */
	public $calls = array();
	/**
	 * Reference calls.
	 *
	 * @var array
	 */
	public $reference_calls = array();
	/**
	 * Requested create result.
	 *
	 * @var mixed
	 */
	public $create_result = 8;
	/**
	 * Requested update result.
	 *
	 * @var mixed
	 */
	public $update_result = 7;
	/**
	 * Requested delete result.
	 *
	 * @var mixed
	 */
	public $delete_result = true;
	/**
	 * Record an ordinary new child write.
	 *
	 * @param array $payload Child payload.
	 * @param array $context Taxonomy proof.
	 * @return mixed Required result.
	 */
	public function create_item( $payload, $context ) {
		hierarchy_record_event( 'child_create' );
		$this->calls[] = array( 'create', $payload, $context );
		return $this->create_result; }
	/**
	 * Record an existing child write.
	 *
	 * @param int   $id Child.
	 * @param array $payload Child payload.
	 * @param array $context Taxonomy proof.
	 * @return mixed Required result.
	 */
	public function update_item( $id, $payload, $context ) {
		hierarchy_record_event( 'child_update' );
		$this->calls[] = array( 'update', $payload, $context, $id );
		return $this->update_result; }
	/**
	 * Record a terminal child deletion.
	 *
	 * @param int  $id Child.
	 * @param bool $recursive Original recursive flag.
	 * @return mixed Required result.
	 */
	public function delete_item( $id, $recursive ) {
		hierarchy_record_event( 'child_delete' );
		$this->calls[] = array( 'delete', $id, $recursive );
		return $this->delete_result; }
	/**
	 * Record a later family so early failures prove their stopping point.
	 *
	 * @param int   $id Parent.
	 * @param array $reference_targets References.
	 * @return true Completion.
	 */
	public function save_item_references( $id, $reference_targets ) {
		$this->reference_calls[] = array( $id, $reference_targets );
		return true; }
}
/** Current-fact wpdb with real family snapshots and independently faultable operations. */
final class Hierarchy_Wpdb {
	/**
	 * Prefix.
	 *
	 * @var string
	 */
	public $prefix = 'fixture_';
	/**
	 * Raw diagnostic.
	 *
	 * @var mixed
	 */
	public $last_error = 'Old private diagnostic.';
	/**
	 * Native acknowledged relation identity.
	 *
	 * @var mixed
	 */
	public $insert_id = 0;

	/**
	 * Selected fault phase.
	 *
	 * @var string
	 */
	public $fault_phase = '';
	/**
	 * Selected fault mode.
	 *
	 * @var string
	 */
	public $fault_mode = '';
	/**
	 * Diagnostic payload.
	 *
	 * @var mixed
	 */
	public $diagnostic = 'Private SQL diagnostic.';
	/**
	 * Explicit per-phase result replacements.
	 *
	 * @var array
	 */
	public $results = array();
	/**
	 * Current item rows.
	 *
	 * @var array
	 */
	public $items;
	/**
	 * Current typed relations.
	 *
	 * @var array
	 */
	public $relations;
	/**
	 * Canonical author relationship rows.
	 *
	 * @var array
	 */
	public $author_relations;
	/**
	 * Current canonical author rows keyed by identity.
	 *
	 * @var array
	 */
	public $authors;
	/**
	 * Operation phases.
	 *
	 * @var array
	 */
	public $phases = array();
	/**
	 * Mutation witnesses.
	 *
	 * @var array
	 */
	public $writes = array();
	/**
	 * SQL/transaction witnesses.
	 *
	 * @var array
	 */
	public $queries = array();
	/**
	 * Current savepoint snapshots.
	 *
	 * @var array
	 */
	public $savepoints = array();
	/**
	 * Owned transaction snapshot.
	 *
	 * @var array|null
	 */
	public $snapshot = null;
	/**
	 * Current transaction state.
	 *
	 * @var bool
	 */
	public $active = false;
	/**
	 * Simulate commit applied before an error is received.
	 *
	 * @var bool
	 */
	public $commit_applied_error = false;
	/**
	 * Whether a successful detach write applies.
	 *
	 * @var bool
	 */
	public $apply_detach = true;
	/**
	 * Simulate unrelated metadata changing before the detach compare.
	 *
	 * @var bool
	 */
	public $drift_extra = false;
	/**
	 * Concurrent replacement bytes.
	 *
	 * @var string
	 */
	public $drift_value = '{"keep":"Concurrent edit"}';

	/** Seed independent current parent, child and reference facts. */
	public function __construct() {
		$this->items            = array(
			41 => array(
				'id'            => 41,
				'item_author'   => 'Stale parent author cache',
				'book_language' => 'pl',
				'language_code' => 'pl',
				'status'        => 'draft',
				'visibility'    => 'private',
				'access_level'  => 'members_only',
			),
			7  => array(
				'id'           => 7,
				'parent_id'    => 41,
				'description'  => 'Existing description',
				'date_display' => '2020-04-03',
				'extra_data'   => '{"keep":"private","lms_source_id":17,"lms_sync_mode":"linked"}',
				'visibility'   => 'private',
				'access_level' => 'public_view_private_access',
				'menu_order'   => 5,
			),
			11 => array( 'id' => 11 ),
			12 => array( 'id' => 12 ),
		);
		$this->relations        = array(
			array(
				'id'             => 1,
				'parent_item_id' => 41,
				'child_item_id'  => 11,
				'relation_type'  => 'reference',
				'menu_order'     => 0,
			),
			array(
				'id'             => 2,
				'parent_item_id' => 41,
				'child_item_id'  => 12,
				'relation_type'  => 'bibliography',
				'menu_order'     => 1,
			),
			array(
				'id'             => 3,
				'parent_item_id' => 41,
				'child_item_id'  => 12,
				'relation_type'  => 'lms_linked',
				'menu_order'     => 2,
			),
			array(
				'id'             => 4,
				'parent_item_id' => 7,
				'child_item_id'  => 11,
				'relation_type'  => 'reference',
				'menu_order'     => 0,
			),
		);
		$this->author_relations = array(
			array(
				'id'           => 20,
				'item_id'      => 41,
				'author_id'    => 51,
				'author_role'  => 'author',
				'display_name' => 'Parent credit',
				'sort_order'   => 0,
			),
			array(
				'id'           => 30,
				'item_id'      => 41,
				'author_id'    => 52,
				'author_role'  => 'translator',
				'display_name' => 'Parent translation credit',
				'sort_order'   => 1,
			),
			array(
				'id'           => 40,
				'item_id'      => 7,
				'author_id'    => 53,
				'author_role'  => 'author',
				'display_name' => 'Existing child credit',
				'sort_order'   => 0,
			),
		);
		$this->authors          = array(
			51 => array( 'id' => 51 ),
			52 => array( 'id' => 52 ),
			53 => array( 'id' => 53 ),
		);
	}
	/**
	 * Apply a selected failure or result anomaly to one observable operation.
	 *
	 * @param string $phase Operation phase.
	 * @param mixed  $healthy Healthy result.
	 * @return mixed Observed result.
	 * @throws RuntimeException When the selected operation throws.
	 */
	private function result( $phase, $healthy ) {
		$this->phases[] = $phase;
		if ( $phase === $this->fault_phase ) {
			if ( 'throw' === $this->fault_mode ) {
				throw new RuntimeException( 'Private database exception.' ); }
			if ( 'false' === $this->fault_mode ) {
				return false; }
			if ( 'diagnostic' === $this->fault_mode ) {
				$this->last_error = $this->diagnostic; }
		}
		return array_key_exists( $phase, $this->results ) ? $this->results[ $phase ] : $healthy;
	}
	/**
	 * Identify a consumed current-fact query independently of its bound identifier.
	 *
	 * @param string $query Query.
	 * @return string Phase.
	 */
	private function phase( $query ) {
		if ( str_starts_with( $query, 'SELECT DISTINCT child_item_id' ) ) {
			return 'addition_members';
		}
		if ( str_starts_with( $query, 'SELECT MAX(menu_order)' ) ) {
			return 'addition_max';
		}
		if ( str_starts_with( $query, 'SELECT id, parent_item_id, child_item_id' ) ) {
			return 'addition_postimage';
		}
		if ( str_starts_with( $query, 'UPDATE %i SET parent_id' ) ) {
			return 'detach_update'; }
		if ( false !== strpos( $query, 'SELECT language_code, status, visibility, access_level, id' ) ) {
			return 'parent'; }
		if ( false !== strpos( $query, 'SELECT r.author_id, r.author_role, r.display_name' ) ) {
			return 'authors'; }
		if ( false !== strpos( $query, 'SELECT * FROM' ) ) {
			return 'child'; }
		if ( false !== strpos( $query, 'SELECT parent_id FROM' ) ) {
			return 'membership'; }
		if ( false !== strpos( $query, 'SELECT id, parent_id, menu_order' ) ) {
			return 'detach_readback'; }
		if ( false !== strpos( $query, 'SELECT id, parent_id, extra_data' ) ) {
			return 'extra'; }
		if ( false !== strpos( $query, 'SELECT child_item_id, menu_order' ) ) {
			return 'references'; }
		if ( false !== strpos( $query, 'SELECT t.slug' ) ) {
			return 'course'; }
		return 'other';
	}
	/**
	 * Bind the supported placeholders with native individual or array arguments.
	 *
	 * @param string $query Template.
	 * @param mixed  ...$args Values.
	 * @return mixed Prepared query or explicit preparation failure.
	 */
	public function prepare( $query, ...$args ) {
		$phase         = $this->phase( $query );
		$prepare_phase = 'authors' === $phase ? 'authors_prepare' : 'prepare_' . $phase;
		$prepared      = $this->result( $prepare_phase, $query );
		if ( ! is_string( $prepared ) ) {
			return $prepared; }
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $value ) {
			$prepared = preg_replace_callback(
				'/%[dis]/',
				static function ( $placeholder_match ) use ( $value ) {
					if ( '%i' === $placeholder_match[0] ) {
						return '`' . $value . '`'; }
					return '%d' === $placeholder_match[0] ? (string) $value : "'" . addslashes( $value ) . "'";
				},
				$prepared,
				1
			);
		}
		return $prepared;
	}
	/**
	 * Read current scalar facts including independently locked target identity.
	 *
	 * @param string $query Prepared query.
	 * @return mixed Current fact.
	 */
	public function get_var( $query ) {
		$this->queries[] = $query;
		if ( false !== strpos( $query, 'information_schema.TABLES' ) ) {
			return $this->result( 'engine', 'InnoDB' ); }
		preg_match( '/WHERE id = (\d+)/', $query, $placeholder_match );
		$id = (int) ( $placeholder_match[1] ?? 0 );
		if ( false !== strpos( $query, 'SELECT id FROM' ) ) {
			return $this->result( 41 === $id ? 'anchor' : 'target', $this->items[ $id ]['id'] ?? null ); }
		if ( 'membership' === $this->phase( $query ) ) {
			return $this->result( 'membership', $this->items[ $id ]['parent_id'] ?? null ); }
		return $this->result( 'course', null );
	}
	/**
	 * Read the current exact parent/child tuple, keeping array/object modes distinct.
	 *
	 * @param string      $query Query.
	 * @param string|null $output Shape.
	 * @return mixed Row.
	 */
	public function get_row( $query, $output = null ) {
		$this->queries[] = $query;
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => 1305 ); }
		preg_match( '/WHERE id = (\d+)/', $query, $placeholder_match );
		$row = $this->items[ (int) ( $placeholder_match[1] ?? 0 ) ] ?? null;
		if ( 'parent' === $this->phase( $query ) && is_array( $row ) ) {
			$row = array_intersect_key(
				$row,
				array_fill_keys( array( 'language_code', 'status', 'visibility', 'access_level', 'id' ), true )
			);
		}
		return $this->result( $this->phase( $query ), null === $row ? null : ( ARRAY_A === $output ? $row : (object) $row ) );
	}
	/**
	 * Read current media/reference families and the retained display DTOs.
	 *
	 * @param string      $query Query.
	 * @param string|null $output Shape.
	 * @return mixed Rows.
	 */
	public function get_results( $query, $output = null ) {
		unset( $output );
		// Match wpdb::query() flushing the preceding query's diagnostic.
		$this->last_error = '';

		$this->queries[] = $query;
		$phase           = $this->phase( $query );
		if ( in_array( $phase, array( 'addition_members', 'addition_max', 'addition_postimage' ), true ) ) {
			preg_match( '/parent_item_id = (\d+)/', $query, $parent_match );
			$parent = (int) $parent_match[1];
			preg_match( '/ IN \(([0-9,]+)\)/', $query, $requested_match );
			$requested = isset( $requested_match[1] ) ? array_map( 'intval', explode( ',', $requested_match[1] ) ) : array();
			$rows      = array_values( array_filter( $this->relations, static fn( $row ) => $parent === $row['parent_item_id'] && 'reference' === $row['relation_type'] ) );
			if ( 'addition_max' === $phase ) {
				$orders = array_column( $rows, 'menu_order' );
				$orders = array_values( array_filter( $orders, static fn( $value ) => null !== $value ) );
				return $this->result( $phase, array( (object) array( 'maximum_order' => array() === $orders ? null : (string) max( $orders ) ) ) );
			}
			if ( 'addition_members' === $phase ) {
				$members = array();
				foreach ( $rows as $row ) {
					if ( in_array( $row['child_item_id'], $requested, true ) ) {
						$members[ $row['child_item_id'] ] = (object) array( 'child_item_id' => (string) $row['child_item_id'] );
					}
				}
				return $this->result( $phase, array_values( $members ) );
			}
			$selected = array();
			foreach ( $rows as $row ) {
				if ( in_array( $row['id'], $requested, true ) ) {
					$selected[] = (object) array(
						'id'                => (string) $row['id'],
						'parent_item_id'    => (string) $row['parent_item_id'],
						'child_item_id'     => (string) $row['child_item_id'],
						'relation_type'     => $row['relation_type'],
						'relation_metadata' => $row['relation_metadata'],
						'menu_order'        => (string) $row['menu_order'],
					);
				}
			}
			return $this->result( $phase, $selected );
		}
		if ( 'authors' === $phase ) {
			hierarchy_record_event( 'authors_read' );
			preg_match( '/WHERE r\.item_id = (\d+)/', $query, $placeholder_match );
			$item_id = (int) ( $placeholder_match[1] ?? 0 );
			$rows    = array();
			foreach ( $this->author_relations as $relation ) {
				if ( $item_id !== $relation['item_id'] ) {
					continue;
				}
				$rows[] = (object) array(
					'author_id'           => $relation['author_id'],
					'author_role'         => $relation['author_role'],
					'display_name'        => $relation['display_name'],
					'canonical_author_id' => $this->authors[ $relation['author_id'] ]['id'] ?? null,
					'sort_order'          => $relation['sort_order'],
					'id'                  => $relation['id'],
				);
			}
			usort(
				$rows,
				static function ( $left, $right ) {
					return array( $left->sort_order, $left->id ) <=> array( $right->sort_order, $right->id );
				}
			);
			$rows = array_map(
				static function ( $row ) {
					return (object) array(
						'author_id'           => $row->author_id,
						'author_role'         => $row->author_role,
						'display_name'        => $row->display_name,
						'canonical_author_id' => $row->canonical_author_id,
					);
				},
				$rows
			);
			return $this->result( 'authors', $rows );
		}
		if ( 'references' === $phase ) {
			$rows = array_filter(
				$this->relations,
				static function ( $row ) {
					return 41 === $row['parent_item_id'] && 'reference' === $row['relation_type'];
				}
			);
			usort(
				$rows,
				static function ( $left, $right ) {
					return array( $left['menu_order'], $left['id'] ) <=> array( $right['menu_order'], $right['id'] );
				}
			);
			return $this->result(
				'references',
				array_map(
					static function ( $row ) {
						return (object) array(
							'child_item_id' => $row['child_item_id'],
							'menu_order'    => $row['menu_order'],
						);
					},
					$rows
				)
			);
		}
		if ( false !== strpos( $query, 'SELECT r.parent_item_id' ) ) {
			$types = false !== strpos( $query, "r.relation_type IN ('reference', 'lms_linked')" ) ? array( 'reference', 'lms_linked' ) : array( 'reference', 'lms_linked', 'bibliography' );
			$rows  = array();
			foreach ( $this->relations as $row ) {
				if ( 41 === $row['parent_item_id'] && in_array( $row['relation_type'], $types, true ) ) {
					$rows[] = array_merge(
						$row,
						array(
							'id'           => $row['child_item_id'],
							'title'        => 'Target',
							'slug'         => 'target',
							'visibility'   => 'public',
							'access_level' => 'default',
							'author_id'    => 3,
							'lms_mode'     => 0,
							'extra_data'   => null,
						)
					);
				}
			}
			return $rows;
		}
		return array();
	}
	/**
	 * Apply exact linked-child writes unless the test models concurrent drift.
	 *
	 * @param string $table Identifier.
	 * @param array  $data Tuple.
	 * @param array  $where Exact identity and membership.
	 * @param array  $formats Formats.
	 * @param array  $where_formats Where formats.
	 * @return mixed Native update result.
	 */
	public function update( $table, $data, $where, $formats = array(), $where_formats = array() ) {
		unset( $table, $formats, $where_formats );
		$this->writes[] = array( 'detach', $data, $where );
		if ( $this->drift_extra ) {
			$this->items[ $where['id'] ]['extra_data'] = '{"keep":"Concurrent edit"}'; }
		$placeholder_matches = $this->items[ $where['id'] ]['parent_id'] === $where['parent_id'] && ( ! array_key_exists( 'extra_data', $where ) || $this->items[ $where['id'] ]['extra_data'] === $where['extra_data'] );
		$result              = $this->result( 'detach_update', $placeholder_matches ? 1 : 0 );
		if ( $placeholder_matches && $this->apply_detach && is_int( $result ) && $result >= 0 ) {
			$this->items[ $where['id'] ] = array_merge( $this->items[ $where['id'] ], $data ); }
		return $result;
	}
	/**
	 * Delete only the selected current parent/family.
	 *
	 * @param string $table Identifier.
	 * @param array  $where Family selector.
	 * @param array  $formats Formats.
	 * @return mixed Native delete result.
	 */
	public function delete( $table, $where, $formats = array() ) {
		unset( $table, $formats );
		$this->writes[] = array( 'delete', $where );
		$result         = $this->result( 'delete', 1 );
		if ( is_int( $result ) && $result >= 0 ) {
			$this->relations = array_values(
				array_filter(
					$this->relations,
					static function ( $row ) use ( $where ) {
						return $row['parent_item_id'] !== $where['parent_item_id'] || ( isset( $where['relation_type'] ) && $row['relation_type'] !== $where['relation_type'] );
					}
				)
			); }
		return $result;
	}
	/**
	 * Insert one ordered current reference tuple.
	 *
	 * @param string $table Identifier.
	 * @param array  $data Fields.
	 * @param array  $formats Formats.
	 * @return mixed Native insert result.
	 */
	public function insert( $table, $data, $formats = array() ) {
		unset( $table, $formats );
		$this->writes[] = array( 'insert', $data );
		$result         = $this->result( 'insert', 1 );
		if ( 1 === $result ) {
			$data['id']        = 10 + count( $this->relations );
			$this->relations[] = $data;
			$this->insert_id   = $this->result( 'insert_ack', $data['id'] ); }
		return $result;
	}
	/**
	 * Retain the transaction probe's error-suppression interface.
	 *
	 * @param bool $suppressed Suppression flag.
	 * @return bool Prior flag.
	 */
	public function suppress_errors( $suppressed ) {
		unset( $suppressed );
		return false; }
	/**
	 * Exercise owned and borrowed controls using durable family snapshots.
	 *
	 * @param string $query Control.
	 * @return mixed Native control result.
	 */
	public function query( $query ) {
		$this->queries[] = $query;
		if ( str_starts_with( $query, 'UPDATE ' ) && false !== strpos( $query, 'SET parent_id = 0' ) ) {
			preg_match( '/WHERE id = (\d+) AND parent_id = (\d+)/', $query, $ids );
			$id    = (int) $ids[1];
			$prior = null;
			if ( false !== strpos( $query, 'BINARY extra_data = BINARY' ) ) {
				preg_match( "/BINARY extra_data = BINARY '((?:\\\\.|[^'])*)'$/", $query, $old_bytes );
				$prior = stripslashes( $old_bytes[1] );
			}
			$where          = array(
				'id'         => $id,
				'parent_id'  => (int) $ids[2],
				'extra_data' => $prior,
			);
			$data           = array(
				'parent_id'  => 0,
				'menu_order' => 0,
			);
			$this->writes[] = array( 'detach', $data, $where );
			if ( $this->drift_extra ) {
				$this->items[ $id ]['extra_data'] = $this->drift_value; }
			$placeholder_matches = $this->items[ $id ]['parent_id'] === $where['parent_id'] && $this->items[ $id ]['extra_data'] === $prior;
			$result              = $this->result( 'detach_update', $placeholder_matches ? 1 : 0 );
			if ( $placeholder_matches && $this->apply_detach && is_int( $result ) && $result >= 0 ) {
				$this->items[ $id ] = array_merge( $this->items[ $id ], $data ); }
			return $result;
		}
		if ( 'START TRANSACTION' === $query ) {
			$this->snapshot = $this->relations;
			$this->active   = true;
			return 1; }
		if ( str_starts_with( $query, 'SAVEPOINT ' ) ) {
			if ( $this->active ) {
				$this->savepoints[ substr( $query, 10 ) ] = $this->relations;
			} return 1; }
		if ( str_starts_with( $query, 'RELEASE SAVEPOINT ' ) ) {
			$name = substr( $query, 18 );
			if ( ! array_key_exists( $name, $this->savepoints ) ) {
				$this->last_error = 'Savepoint absent.';
				return false; }
			unset( $this->savepoints[ $name ] );
			return 1;
		}
		if ( str_starts_with( $query, 'ROLLBACK TO SAVEPOINT ' ) ) {
			$this->relations = $this->savepoints[ substr( $query, 22 ) ];
			return 1; }
		if ( str_starts_with( $query, 'ROLLBACK AND' ) ) {
			if ( null !== $this->snapshot ) {
				$this->relations = $this->snapshot;
			} $this->snapshot = null;
			$this->active     = false;
			return 1; }
		if ( str_starts_with( $query, 'COMMIT AND' ) ) {
			$this->snapshot = null;
			$this->active   = false;
			if ( $this->commit_applied_error ) {
				$this->last_error = 'Applied commit acknowledgement lost.';
				return false; }
			return 1;
		}
		return 1;
	}
}

/**
 * Record a strict behavioral claim.
 *
 * @param bool   $condition Observed fact.
 * @param string $label Claim.
 */
function hierarchy_assert( $condition, $label ) {
	++$GLOBALS['hierarchy_checks'];
	if ( ! $condition ) {
		++$GLOBALS['hierarchy_failures'];
		fwrite( STDERR, "FAIL: {$label}\n" ); } // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone CLI assertion output.
}
/**
 * Match an exact redacted finite error.
 *
 * @param mixed  $result Result.
 * @param string $code Code.
 * @param int    $status Status.
 * @return bool Exact finite failure.
 */
function hierarchy_error( $result, $code, $status = 500 ) {
	return $result instanceof WP_Error && $code === $result->code && array( 'status' => $status ) === $result->data && false === strpos( $result->message, 'Private' ); }
/** Reset current facts and every effect witness. */
function hierarchy_reset() {
	$GLOBALS['wpdb']                   = new Hierarchy_Wpdb(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Replace wpdb with this isolated no-I/O current-fact double.
	$GLOBALS['hierarchy_cache']        = 0;
	$GLOBALS['hierarchy_guards']       = array();
	$GLOBALS['hierarchy_guard_result'] = true;
	$GLOBALS['hierarchy_encode_fail']  = false;
	$GLOBALS['hierarchy_type_calls']   = array();
	$GLOBALS['hierarchy_policy_calls'] = array();
	$GLOBALS['hierarchy_edit_calls']   = array();
	$GLOBALS['hierarchy_edit_result']  = true;
	$GLOBALS['hierarchy_events']       = array();
}
/**
 * Run actual public structure effects with a later-reference witness.
 *
 * @param object $structure Actual structure service.
 * @param object $writer Child writer.
 * @param array  $children Children.
 * @return mixed Actual result.
 */
function hierarchy_structure( $structure, $writer, $children ) {
	return $structure->update_structure(
		41,
		array(
			'children'   => $children,
			'references' => array( 11 ),
		),
		array( 'write_service' => $writer )
	); }
$GLOBALS['hierarchy_checks']   = 0;
$GLOBALS['hierarchy_failures'] = 0;
$source_root                   = $argv[1] ?? getenv( 'HIERARCHY_REFERENCE_SOURCE_ROOT' );
$source_root                   = $source_root ? rtrim( $source_root, '/' ) : dirname( __DIR__ );
require_once $source_root . '/free-library/includes/services/class-free-library-item-write-service.php';
require_once $source_root . '/free-library/includes/services/class-free-library-structure-service.php';
require_once $source_root . '/free-library/includes/services/class-free-library-item-read-service.php';
require_once $source_root . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once $source_root . '/free-library/includes/core/class-free-library-item-input.php';
$structure   = new Free_Library_Structure_Service();
$writer      = ( new ReflectionClass( 'Free_Library_Item_Write_Service' ) )->newInstanceWithoutConstructor();
$reader      = ( new ReflectionClass( 'Free_Library_Item_Read_Service' ) )->newInstanceWithoutConstructor();
$read_method = new ReflectionMethod( $reader, 'get_batch_references' );

$part_extent_alias_fields  = array(
	'periodical_volume'      => 'part_detail_1',
	'item_periodical_volume' => 'part_detail_1',
	'periodical_issue'       => 'part_detail_2',
	'item_periodical_issue'  => 'part_detail_2',
	'periodical_pages'       => 'extent',
	'item_periodical_pages'  => 'extent',
	'book_page_count'        => 'extent',
	'item_book_page_count'   => 'extent',
	'volume'                 => 'part_detail_1',
	'issue'                  => 'part_detail_2',
	'pages'                  => 'extent',
);
$retired_hierarchy_aliases = array(
	array( 'translations', null, 'rest_legacy_media_input', 'Use canonical media versions and explicit deletion IDs.' ),
	array( 'translations', array(), 'rest_legacy_media_input', 'Use canonical media versions and explicit deletion IDs.' ),
	array( 'delete_translations', null, 'rest_legacy_media_input', 'Use canonical media versions and explicit deletion IDs.' ),
	array( 'delete_translations', array(), 'rest_legacy_media_input', 'Use canonical media versions and explicit deletion IDs.' ),
	array( 'file_version_id', null, 'rest_legacy_media_input', 'Use canonical media versions and explicit deletion IDs.' ),
	array( 'source_type', '', 'rest_legacy_media_input', 'Use canonical media versions and explicit deletion IDs.' ),
	array( 'source_value', false, 'rest_legacy_media_input', 'Use canonical media versions and explicit deletion IDs.' ),
	array( 'subtitle_version_id', null, 'rest_legacy_media_input', 'Use canonical media versions and explicit deletion IDs.' ),
	array( 'subtitle_language', false, 'rest_legacy_media_input', 'Use canonical media versions and explicit deletion IDs.' ),
	array( 'book_language', null, 'rest_legacy_language_input', 'Use language_code for the item language.', 'language_code' ),
	array( 'item_book_language', false, 'rest_legacy_language_input', 'Use language_code for the item language.', 'language_code' ),
);
foreach ( $part_extent_alias_fields as $field => $canonical_field ) {
	$retired_hierarchy_aliases[] = array(
		$field,
		null,
		'rest_legacy_part_extent_input',
		'Use part_detail_1, part_detail_2 and extent for part and page metadata.',
		$canonical_field,
	);
}
$retired_hierarchy_aliases[] = array(
	'periodical_issn',
	null,
	'rest_legacy_issn_input',
	'Use identifier_1 for ISSN and identifier_2 for DOI.',
	'identifier_1',
);
$retired_hierarchy_aliases[] = array(
	'item_periodical_issn',
	'',
	'rest_legacy_issn_input',
	'Use identifier_1 for ISSN and identifier_2 for DOI.',
	'identifier_2',
);
$retired_hierarchy_aliases[] = array(
	'book_isbn',
	null,
	'rest_legacy_isbn_input',
	'Use identifier_1 for ISBN.',
	'identifier_1',
);
$retired_hierarchy_aliases[] = array(
	'item_book_isbn',
	'',
	'rest_legacy_isbn_input',
	'Use identifier_1 for ISBN.',
	'identifier_1',
);
foreach ( $retired_hierarchy_aliases as $retired_alias ) {
	hierarchy_reset();
	$child_writer    = new Hierarchy_Child_Writer();
	$field           = $retired_alias[0];
	$child           = array(
		'id'    => 7,
		'title' => 'Refused legacy alias',
	);
	$child[ $field ] = $retired_alias[1];
	if ( in_array( $field, array( 'file_version_id', 'source_type', 'source_value', 'subtitle_version_id', 'subtitle_language' ), true ) ) {
		$child['versions'] = array(
			array(
				'source_type'   => 'youtube',
				'source_value'  => 'canonical-child-source',
				'language_code' => 'en',
			),
		);
	}
	if ( isset( $retired_alias[4] ) ) {
		$child[ $retired_alias[4] ] = 'Conflicting canonical value';
	}
	$result = hierarchy_structure( $structure, $child_writer, array( $child ) );
	hierarchy_assert(
		$result instanceof WP_Error
		&& $retired_alias[2] === $result->code
		&& $retired_alias[3] === $result->message
		&& array(
			'status'     => 400,
			'field_path' => 'children.0.' . $field,
		) === $result->data,
		'public nested structure refuses present ' . $field . ' with the finite path error'
	);
	hierarchy_assert(
		array() === $child_writer->calls
			&& array() === $child_writer->reference_calls
			&& array() === $GLOBALS['wpdb']->writes
			&& array() === $GLOBALS['wpdb']->queries
			&& array() === $GLOBALS['wpdb']->phases
			&& array() === $GLOBALS['hierarchy_guards']
		&& array() === $GLOBALS['hierarchy_policy_calls']
		&& array() === $GLOBALS['hierarchy_edit_calls']
		&& array() === $GLOBALS['hierarchy_type_calls'],
		'public nested ' . $field . ' refusal precedes authority, database, child, reference, and taxonomy effects'
	);
	hierarchy_assert( 0 === $GLOBALS['hierarchy_cache'], 'public nested ' . $field . ' refusal does not invalidate the public cache' );
}

hierarchy_reset();
$invalid_date_end_writer = new Hierarchy_Child_Writer();
$invalid_date_end        = hierarchy_structure(
	$structure,
	$invalid_date_end_writer,
	array(
		array(
			'id'       => 7,
			'title'    => 'Invalid endpoint',
			'date_end' => '2024-02-30',
		),
	)
);
hierarchy_assert(
	$invalid_date_end instanceof WP_Error
		&& 'rest_invalid_date_end' === $invalid_date_end->code
		&& 'End date must be a valid ISO day or date-time without a time zone.' === $invalid_date_end->message
		&& array(
			'status'     => 400,
			'field_path' => 'children.0.date_end',
		) === $invalid_date_end->data,
	'Public nested structure rejects an invalid endpoint with its bounded path.'
);
hierarchy_assert(
	array() === $invalid_date_end_writer->calls
		&& array() === $invalid_date_end_writer->reference_calls
		&& array() === $GLOBALS['wpdb']->writes
		&& array() === $GLOBALS['wpdb']->queries
		&& array() === $GLOBALS['hierarchy_guards'],
	'Invalid nested endpoint refusal precedes structure authority, database, child, and reference effects.'
);

// Healthy private inheritance and unchanged existing private policy both reach the actual payload producer.
foreach ( array(
	array( 'title' => 'New' ),
	array(
		'id'    => 7,
		'title' => 'Existing',
	),
) as $child ) {
	hierarchy_reset();
	$child_writer = new Hierarchy_Child_Writer();
	hierarchy_assert( true === hierarchy_structure( $structure, $child_writer, array( $child ) ), 'healthy private child save completes before references' );
	$payload = $child_writer->calls[0][1];
	hierarchy_assert( 'private' === $payload['visibility'] && ( isset( $child['id'] ) ? 'public_view_private_access' : 'members_only' ) === $payload['access_level'], 'child confidentiality comes from exact parent or current child' );
	hierarchy_assert(
		'draft' === $payload['status']
			&& 'pl' === $payload['language_code']
			&& array(
				array(
					'author_id'    => 51,
					'role'         => 'author',
					'display_name' => 'Parent credit',
				),
				array(
					'author_id'    => 52,
					'role'         => 'translator',
					'display_name' => 'Parent translation credit',
				),
			) === $payload['authors']
			&& ! array_key_exists( 'item_author', $payload )
			&& ! array_key_exists( 'author_id', $payload ),
		'healthy author, language and status inheritance uses canonical author references rather than cached text'
	);
	hierarchy_assert(
		1 === hierarchy_phase_count( 'authors' )
			&& array( 'authors_read', isset( $child['id'] ) ? 'child_update' : 'child_create' ) === $GLOBALS['hierarchy_events']
			&& false === strpos( $GLOBALS['wpdb']->queries[0], 'item_author' ),
		'ordered canonical author facts are read once before the first child effect without selecting the text cache'
	);
	$author_query = $GLOBALS['wpdb']->queries[1] ?? '';
	hierarchy_assert(
		false !== strpos( $author_query, 'SELECT r.author_id, r.author_role, r.display_name, a.id AS canonical_author_id' )
			&& false !== strpos( $author_query, 'FROM `fixture_free_library_item_author_relationships` r' )
			&& false !== strpos( $author_query, 'LEFT JOIN `fixture_free_library_authors` a ON a.id = r.author_id' )
			&& false !== strpos( $author_query, 'ORDER BY r.sort_order ASC, r.id ASC' ),
		'parent authors come from one ordered canonical relationship read and checked author join'
	);
	hierarchy_assert(
		true === Free_Library_Item_Input::validate( $payload )
			&& ! array_key_exists( 'book_language', $payload )
			&& ! array_key_exists( 'item_book_language', $payload ),
		'healthy emitted child payload passes shared admission without legacy language keys'
	);
	hierarchy_assert( 1 === count( $child_writer->reference_calls ) && 0 === $GLOBALS['hierarchy_cache'], 'healthy required saves reach references without error invalidation' );
	if ( isset( $child['id'] ) ) {
		hierarchy_assert( 41 === $child_writer->calls[0][2]['hierarchy_parent_id'] && 7 === $GLOBALS['hierarchy_edit_calls'][0]->id, 'existing child admission uses the stored row and passes the server-owned parent boundary' );
	} else {
		hierarchy_assert( ! array_key_exists( 'hierarchy_parent_id', $child_writer->calls[0][2] ) && array() === $GLOBALS['hierarchy_edit_calls'], 'new child creation retains its current inherited authority' );
	}
}

// Actual child payload production forwards canonical metadata at both hierarchy levels.
foreach ( array( 'supplied', 'omitted', 'null', 'empty', 'zero' ) as $metadata_mode ) {
	hierarchy_reset();
	$child_writer    = new Hierarchy_Child_Writer();
	$metadata_fields = array( 'publisher', 'container_title', 'identifier_1', 'identifier_2' );
	$grandchild      = array(
		'id'    => 8,
		'title' => 'Grandchild canonical metadata',
	);
	$child           = array(
		'id'    => 7,
		'title' => 'Child canonical metadata',
	);
	foreach ( $metadata_fields as $field ) {
		if ( 'omitted' !== $metadata_mode ) {
			$value = match ( $metadata_mode ) {
				'null' => null, 'empty' => '', 'zero' => 0, default => $field . ' child' };
			$child[ $field ]      = $value;
			$grandchild[ $field ] = 'supplied' === $metadata_mode ? $field . ' grandchild' : $value;
		}
	}
	$child['children'] = array( $grandchild );
	hierarchy_assert( true === hierarchy_structure( $structure, $child_writer, array( $child ) ), 'Canonical child metadata reaches the captured native writer port.' );
	$payload = $child_writer->calls[0][1];
	hierarchy_assert( array( $grandchild ) === $payload['children'], 'The existing nested group preserves complete grandchild metadata before recursive dispatch.' );
	$GLOBALS['wpdb']->items[7]['status']        = 'draft';
	$GLOBALS['wpdb']->items[7]['language_code'] = 'pl';
	$GLOBALS['wpdb']->items[8]                  = array_merge(
		$GLOBALS['wpdb']->items[7],
		array(
			'id'        => 8,
			'parent_id' => 7,
		)
	);
	$grand_writer                               = new Hierarchy_Child_Writer();
	$grand_writer->update_result                = 8;
	$result                                     = $structure->update_structure( 7, array( 'children' => $payload['children'] ), array( 'write_service' => $grand_writer ) );
	hierarchy_assert( true === $result && 8 === $grand_writer->calls[0][3], 'Recursive grandchild payload uses the actual structure producer at its current parent.' );
	foreach ( array( array( $payload, $child ), array( $grand_writer->calls[0][1], $grandchild ) ) as $pair ) {
		foreach ( $metadata_fields as $field ) {
			hierarchy_assert( in_array( $metadata_mode, array( 'omitted', 'null' ), true ) ? ! array_key_exists( $field, $pair[0] ) : $pair[1][ $field ] === $pair[0][ $field ], 'Omitted/null canonical metadata preserves writer fallback; empty and native zero are forwarded exactly.' );
		}
	}
}
foreach ( array( 'publisher', 'container_title', 'identifier_1', 'identifier_2', 'part_detail_1', 'part_detail_2', 'extent', 'date_display' ) as $field ) {
	foreach ( array( 'root', 'nested' ) as $level ) {
		hierarchy_reset();
		$child_writer = new Hierarchy_Child_Writer();
		$data         = 'root' === $level ? array( $field => array() ) : array(
			'children' => array(
				array(
					'id'       => 7,
					'title'    => 'Child',
					'children' => array(
						array(
							'title' => 'Grandchild',
							$field  => array(),
						),
					),
				),
			),
		);
		$result       = $structure->update_structure( 41, $data, array( 'write_service' => $child_writer ) );
		hierarchy_assert(
			$result instanceof WP_Error && 'rest_invalid_catalogue_metadata' === $result->code && 'Provide a valid catalogue metadata value.' === $result->message && array(
				'status'     => 400,
				'field_path' => ( 'root' === $level ? '' : 'children.0.children.0.' ) . $field,
			) === $result->data,
			'Active malformed root/nested metadata retains the exact finite admission path.'
		);
		hierarchy_assert( array() === $child_writer->calls && array() === $child_writer->reference_calls && array() === $GLOBALS['wpdb']->writes && array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['hierarchy_guards'] && array() === $GLOBALS['hierarchy_policy_calls'] && array() === $GLOBALS['hierarchy_edit_calls'] && array() === $GLOBALS['hierarchy_type_calls'] && 0 === $GLOBALS['hierarchy_cache'], 'Malformed canonical metadata refuses before authority, SQL, child, reference, taxonomy or cache effects.' );
	}
}

// Canonical inheritance preserves database relationship ordering and display-credit bytes.
hierarchy_reset();
$GLOBALS['wpdb']->items[41]['item_author'] = 'Drifted legacy parent cache';
$GLOBALS['wpdb']->author_relations         = array(
	array(
		'id'           => 31,
		'item_id'      => 41,
		'author_id'    => 8,
		'author_role'  => 'translator',
		'display_name' => '\\N',
		'sort_order'   => 1,
	),
	array(
		'id'           => 21,
		'item_id'      => 41,
		'author_id'    => 6,
		'author_role'  => 'editor',
		'display_name' => null,
		'sort_order'   => 0,
	),
	array(
		'id'           => 20,
		'item_id'      => 41,
		'author_id'    => 6,
		'author_role'  => 'author',
		'display_name' => '0',
		'sort_order'   => 0,
	),
	array(
		'id'           => 30,
		'item_id'      => 41,
		'author_id'    => 8,
		'author_role'  => 'contributor',
		'display_name' => 'Backslash: \\author',
		'sort_order'   => 1,
	),
	array(
		'id'           => 40,
		'item_id'      => 7,
		'author_id'    => 53,
		'author_role'  => 'author',
		'display_name' => 'Existing child credit',
		'sort_order'   => 0,
	),
);

$GLOBALS['wpdb']->authors = array(
	6  => array( 'id' => 6 ),
	8  => array( 'id' => 8 ),
	53 => array( 'id' => 53 ),
);

$child_writer = new Hierarchy_Child_Writer();

$result = hierarchy_structure(
	$structure,
	$child_writer,
	array(
		array(
			'title' => 'Ordered authors',
		),
	)
);

$payload = $child_writer->calls[0][1] ?? array();

$expected_authors = array(
	array(
		'author_id'    => 6,
		'role'         => 'author',
		'display_name' => '0',
	),
	array(
		'author_id'    => 6,
		'role'         => 'editor',
		'display_name' => null,
	),
	array(
		'author_id'    => 8,
		'role'         => 'contributor',
		'display_name' => 'Backslash: \\author',
	),
	array(
		'author_id'    => 8,
		'role'         => 'translator',
		'display_name' => '\\N',
	),
);
hierarchy_assert(
	true === $result
		&& array_key_exists( 'authors', $payload )
		&& $expected_authors === $payload['authors']
		&& true === Free_Library_Item_Input::validate( $payload )
		&& ! array_key_exists( 'item_author', $payload )
		&& ! array_key_exists( 'name', $payload )
		&& false === strpos( $GLOBALS['wpdb']->queries[0], 'item_author' ),
	'ordered canonical inheritance sorts by relationship order and ID, retains duplicate roles and display credits, ignores text-cache drift, and passes Item_Input admission'
);
hierarchy_assert(
	array( 'authors_read', 'child_create' ) === $GLOBALS['hierarchy_events']
		&& array( 'author_id', 'role', 'display_name' ) === array_keys( $payload['authors'][0] )
		&& ! array_key_exists( 'name', $payload['authors'][0] ),
	'canonical child payload contains only IDs, roles, and display credits after the author read'
);

// Several inheriting siblings share the one author read and preflight boundary.
hierarchy_reset();
$child_writer = new Hierarchy_Child_Writer();
$result       = hierarchy_structure(
	$structure,
	$child_writer,
	array(
		array( 'title' => 'First sibling' ),
		array( 'title' => 'Second sibling' ),
	)
);
hierarchy_assert(
	true === $result
		&& 2 === count( $child_writer->calls )
		&& 1 === hierarchy_phase_count( 'authors' )
		&& array( 'authors_read', 'child_create', 'child_create' ) === $GLOBALS['hierarchy_events'],
	'multiple inheriting siblings reuse one canonical parent-author read before all child calls'
);

// Explicit child relationships, including an explicit clear, bypass parent-author lookup.
$explicit_author_cases = array(
	'present' => array(
		array(
			'author_id'    => 64,
			'role'         => 'author',
			'display_name' => 'Child credit',
		),
	),
	'empty'   => array(),
);
foreach ( $explicit_author_cases as $case => $explicit_authors ) {
	hierarchy_reset();
	$GLOBALS['wpdb']->fault_phase = 'authors_prepare';

	$GLOBALS['wpdb']->fault_mode = 'throw';

	$child_writer = new Hierarchy_Child_Writer();

	$result = hierarchy_structure(
		$structure,
		$child_writer,
		array(
			array(
				'title'   => 'Explicit authors',
				'authors' => $explicit_authors,
			),
		)
	);

	$payload = $child_writer->calls[0][1] ?? array();

	hierarchy_assert(
		true === $result
			&& array_key_exists( 'authors', $payload )
			&& $explicit_authors === $payload['authors']
			&& true === Free_Library_Item_Input::validate( $payload )
			&& ! in_array( 'authors_prepare', $GLOBALS['wpdb']->phases, true )
			&& ! in_array( 'authors', $GLOBALS['wpdb']->phases, true ),
		'explicit ' . $case . ' child authors are preserved and skip parent-author lookup'
	);
}

// A terminal-only batch does not invoke the faultable parent-author reader.
hierarchy_reset();
$GLOBALS['wpdb']->fault_phase = 'authors_prepare';
$GLOBALS['wpdb']->fault_mode  = 'throw';
$child_writer                 = new Hierarchy_Child_Writer();
$result                       = hierarchy_structure(
	$structure,
	$child_writer,
	array(
		array(
			'id'     => 7,
			'delete' => '1',
		),
	)
);
hierarchy_assert(
	true === $result
		&& array( array( 'delete', 7, true ) ) === $child_writer->calls
		&& ! in_array( 'authors_prepare', $GLOBALS['wpdb']->phases, true )
		&& ! in_array( 'authors', $GLOBALS['wpdb']->phases, true )
		&& array( 'child_delete' ) === $GLOBALS['hierarchy_events'],
	'terminal-only child batches do not read parent authors even when author prepare would throw'
);

// An empty canonical parent preserves the child relationship set and WordPress author fallback.
hierarchy_reset();
$child_author_relations = array();
foreach ( $GLOBALS['wpdb']->author_relations as $relation ) {
	if ( 41 !== $relation['item_id'] ) {
		$child_author_relations[] = $relation;
	}
}
$GLOBALS['wpdb']->author_relations = $child_author_relations;

$child_author_preimage = $GLOBALS['wpdb']->author_relations;

$canonical_author_preimage = $GLOBALS['wpdb']->authors;

$child_writer = new Hierarchy_Child_Writer();

$result = hierarchy_structure(
	$structure,
	$child_writer,
	array(
		array(
			'id'    => 7,
			'title' => 'No parent author relationships',
		),
	)
);

$payload = $child_writer->calls[0][1] ?? array();
hierarchy_assert(
	true === $result
		&& 3 === ( $payload['author_id'] ?? null )
		&& ! array_key_exists( 'authors', $payload )
		&& $child_author_preimage === $GLOBALS['wpdb']->author_relations
		&& $canonical_author_preimage === $GLOBALS['wpdb']->authors
		&& ! array_key_exists( 'name', $payload )
		&& 1 === hierarchy_phase_count( 'authors' ),
	'empty canonical parent authors retain the existing WordPress author fallback without clearing child relationships'
);

$language_inheritance_cases = array(
	'child canonical language wins over the parent' => array(
		'parent'   => array(
			'language_code' => 'PL',
			'book_language' => 'DE',
		),
		'child'    => array( 'language_code' => 'FR' ),
		'expected' => 'fr',
	),
	'explicit empty child canonical language emits und' => array(
		'parent'   => array(
			'language_code' => 'pl',
			'book_language' => 'DE',
		),
		'child'    => array( 'language_code' => '' ),
		'expected' => 'und',
	),
	'null child canonical language inherits canonical parent' => array(
		'parent'   => array(
			'language_code' => 'pl',
			'book_language' => 'DE',
		),
		'child'    => array( 'language_code' => null ),
		'expected' => 'pl',
	),
	'canonical parent language wins over legacy stored language' => array(
		'parent'   => array(
			'language_code' => 'pl',
			'book_language' => 'DE',
		),
		'child'    => array(),
		'expected' => 'pl',
	),
	'null parent canonical language ignores the populated legacy alias' => array(
		'parent'   => array(
			'language_code' => null,
			'book_language' => 'DE',
		),
		'child'    => array(),
	),
	'parent with both language fields empty leaves child language omitted' => array(
		'parent' => array(
			'language_code' => null,
			'book_language' => null,
		),
		'child'  => array(),
	),
);
foreach ( $language_inheritance_cases as $case => $facts ) {
	hierarchy_reset();
	foreach ( array( 'language_code', 'book_language' ) as $field ) {
		$GLOBALS['wpdb']->items[41][ $field ] = $facts['parent'][ $field ] ?? null;
	}
	$child        = array_merge( array( 'title' => 'Language precedence' ), $facts['child'] );
	$child_writer = new Hierarchy_Child_Writer();
	$result       = hierarchy_structure( $structure, $child_writer, array( $child ) );
	$payload      = $child_writer->calls[0][1] ?? array();
	hierarchy_assert( true === $result && 1 === count( $child_writer->calls ), $case . ' reaches the child payload producer' );
	$parent_query = $GLOBALS['wpdb']->queries[0] ?? '';
	hierarchy_assert(
		false !== strpos( $parent_query, 'SELECT language_code, status, visibility, access_level, id' )
			&& false === strpos( $parent_query, 'book_language' ),
		$case . ' parent preflight selects canonical inheritance facts without either legacy language alias'
	);
	if ( array_key_exists( 'expected', $facts ) ) {
		hierarchy_assert( ( $payload['language_code'] ?? null ) === $facts['expected'], $case . ' emits the selected canonical language' );
	} else {
		hierarchy_assert( ! array_key_exists( 'language_code', $payload ), $case . ' omits language_code' );
	}
	hierarchy_assert(
		true === Free_Library_Item_Input::validate( $payload )
			&& ! array_key_exists( 'book_language', $payload )
			&& ! array_key_exists( 'item_book_language', $payload ),
		$case . ' payload passes shared admission and omits both retired aliases'
	);
}

$canonical_structure_fields = array( 'part_detail_1', 'part_detail_2', 'extent' );
$canonical_structure_cases  = array(
	'populated' => array(
		'part_detail_1' => 'Volume 5',
		'part_detail_2' => 'Issue 6',
		'extent'        => '120 pages',
	),
	'zero'      => array(
		'part_detail_1' => '0',
		'part_detail_2' => '0',
		'extent'        => '0',
	),
	'empty'     => array(
		'part_detail_1' => '',
		'part_detail_2' => '',
		'extent'        => '',
	),
	'absent'    => array(),
	'null'      => array(
		'part_detail_1' => null,
		'part_detail_2' => null,
		'extent'        => null,
	),
);
foreach ( $canonical_structure_cases as $case => $metadata ) {
	hierarchy_reset();
	$child_writer = new Hierarchy_Child_Writer();
	$child        = array_merge(
		array(
			'id'    => 7,
			'title' => 'Existing child',
		),
		$metadata
	);
	$result       = hierarchy_structure( $structure, $child_writer, array( $child ) );
	$payload      = $child_writer->calls[0][1] ?? array();
	$expected     = array();
	foreach ( $canonical_structure_fields as $field ) {
		if ( isset( $metadata[ $field ] ) ) {
			$expected[ $field ] = $metadata[ $field ];
		}
	}
	$retired_payload_keys = array_fill_keys(
		array_keys( $part_extent_alias_fields ),
		true
	);
	hierarchy_assert(
		true === $result
			&& array_intersect_key( $payload, array_fill_keys( $canonical_structure_fields, true ) ) === $expected
			&& array() === array_intersect_key( $payload, $retired_payload_keys ),
		'Existing structure update forwards only supplied canonical part/extent ' . $case . ' values'
	);
}

$date_end_structure_cases = array(
	'populated-day'       => array( 'date_end' => '2024-02-29' ),
	'populated-date-time' => array( 'date_end' => '2024-02-29T23:59:59' ),
	'empty'               => array( 'date_end' => '' ),
	'absent'              => array(),
	'null'                => array( 'date_end' => null ),
);
foreach ( $date_end_structure_cases as $case => $metadata ) {
	hierarchy_reset();
	$child_writer = new Hierarchy_Child_Writer();
	$child        = array_merge(
		array(
			'id'    => 7,
			'title' => 'Existing endpoint child',
		),
		$metadata
	);
	$result       = hierarchy_structure( $structure, $child_writer, array( $child ) );
	$payload      = $child_writer->calls[0][1] ?? array();
	$expected     = isset( $metadata['date_end'] ) ? array( 'date_end' => $metadata['date_end'] ) : array();
	hierarchy_assert(
		true === $result
			&& array_intersect_key( $payload, array( 'date_end' => true ) ) === $expected,
		'Existing structure update forwards only a supplied non-null endpoint for ' . $case . '.'
	);
}

hierarchy_reset();
$child_writer = new Hierarchy_Child_Writer();
hierarchy_assert(
	true === hierarchy_structure(
		$structure,
		$child_writer,
		array(
			array(
				'id'       => 7,
				'title'    => 'Canonical empty',
				'versions' => array(),
			),
		)
	),
	'an explicit empty canonical versions list completes without inferred removals'
);
$payload = $child_writer->calls[0][1];
hierarchy_assert(
	array() === $payload['versions'] && ! array_key_exists( 'delete_versions', $payload ),
	'an empty canonical versions list is forwarded as empty without generated delete IDs'
);

hierarchy_reset();
$child_writer = new Hierarchy_Child_Writer();
hierarchy_assert(
	true === hierarchy_structure(
		$structure,
		$child_writer,
		array(
			array(
				'id'    => 7,
				'title' => 'Omitted canonical versions',
			),
		)
	),
	'an omitted canonical versions list completes without inferred removals'
);
$payload = $child_writer->calls[0][1];
hierarchy_assert(
	! array_key_exists( 'versions', $payload ) && ! array_key_exists( 'delete_versions', $payload ),
	'an omitted canonical versions list remains omitted and creates no deletion intent'
);

hierarchy_reset();
$canonical_versions  = array(
	array(
		'id'           => 51,
		'version_role' => 'main',
		'source_value' => 'canonical-main',
	),
	array(
		'id'           => 52,
		'version_role' => 'subtitle',
		'source_value' => 'canonical-subtitle',
	),
);
$requested_deletions = array( 53 );
$child_writer        = new Hierarchy_Child_Writer();
hierarchy_assert(
	true === hierarchy_structure(
		$structure,
		$child_writer,
		array(
			array(
				'id'              => 7,
				'title'           => 'Canonical media',
				'versions'        => $canonical_versions,
				'delete_versions' => $requested_deletions,
			),
		)
	),
	'canonical versions with explicit same-item removal intent complete'
);
$payload = $child_writer->calls[0][1];
hierarchy_assert(
	$canonical_versions === $payload['versions'] && $requested_deletions === $payload['delete_versions'],
	'canonical versions and explicit delete_versions intent are forwarded exactly'
);

hierarchy_reset();
$canonical_selected_version = array(
	'id'            => 72,
	'file_type'     => 'video',
	'source_type'   => 'media_library_id',
	'source_value'  => 'selected-main',
	'language_code' => 'en',
	'version_role'  => 'main',
	'is_primary'    => 1,
);
$explicit_deletions         = array( 70, 71 );
$child_writer               = new Hierarchy_Child_Writer();
hierarchy_assert(
	true === hierarchy_structure(
		$structure,
		$child_writer,
		array(
			array(
				'id'              => 7,
				'title'           => 'Canonical selected media',
				'versions'        => array( $canonical_selected_version ),
				'delete_versions' => $explicit_deletions,
			),
		)
	),
	'canonical selected media retains explicit deletion intent'
);
$payload = $child_writer->calls[0][1];
hierarchy_assert(
	array( $canonical_selected_version ) === $payload['versions'] && $explicit_deletions === $payload['delete_versions'],
	'canonical media identity and explicit delete_versions intent are forwarded exactly'
);

hierarchy_reset();
$child_writer      = new Hierarchy_Child_Writer();
$stale_flat_result = hierarchy_structure(
	$structure,
	$child_writer,
	array(
		array(
			'id'                  => 7,
			'title'               => 'Canonical empty with stale aliases',
			'versions'            => array(),
			'delete_versions'     => array(),
			'file_version_id'     => 55,
			'source_value'        => 'https://stale.example/main.mp4',
			'subtitle_version_id' => 56,
			'subtitle_language'   => 'fr',
		),
	)
);
hierarchy_assert(
	$stale_flat_result instanceof WP_Error
		&& 'rest_legacy_media_input' === $stale_flat_result->code
		&& array(
			'status'     => 400,
			'field_path' => 'children.0.file_version_id',
		) === $stale_flat_result->data,
	'canonical empty versions with stale flat selectors fail at item admission with an exact field path'
);
hierarchy_assert(
	array() === $child_writer->calls
		&& array() === $child_writer->reference_calls
		&& array() === $GLOBALS['wpdb']->writes
		&& array() === $GLOBALS['wpdb']->queries
		&& 0 === $GLOBALS['hierarchy_cache'],
	'stale flat selectors with canonical versions fail before reads, writes, or cache finalization'
);

foreach ( array( null, false, 'malformed' ) as $bad_delete_versions ) {
	hierarchy_reset();
	$child_writer = new Hierarchy_Child_Writer();
	hierarchy_assert(
		hierarchy_error(
			hierarchy_structure(
				$structure,
				$child_writer,
				array(
					array(
						'id'              => 7,
						'title'           => 'Malformed deletions',
						'versions'        => array(),
						'delete_versions' => $bad_delete_versions,
					),
				)
			),
			'rest_structure_read_failed'
		),
		'malformed explicit delete_versions envelopes fail with the existing structure error'
	);
	hierarchy_assert(
		array() === $child_writer->calls && array() === $child_writer->reference_calls && array() === $GLOBALS['wpdb']->writes,
		'malformed delete_versions is refused before the child writer'
	);
}

hierarchy_reset();
$child_writer = new Hierarchy_Child_Writer();
hierarchy_assert(
	hierarchy_error(
		hierarchy_structure(
			$structure,
			$child_writer,
			array(
				array(
					'id'       => 7,
					'title'    => 'Malformed canonical media',
					'versions' => null,
				),
			)
		),
		'rest_structure_read_failed'
	),
	'malformed canonical versions with flat aliases fail with the existing structure error'
);
hierarchy_assert(
	array() === $child_writer->calls && array() === $child_writer->reference_calls && array() === $GLOBALS['wpdb']->writes,
	'malformed canonical versions do not reach the child writer or infer deletions'
);

foreach ( array( false, null, 1, '1', 'throw' ) as $policy_result ) {
	hierarchy_reset();
	$GLOBALS['hierarchy_edit_result'] = $policy_result;
	$before                           = $GLOBALS['wpdb']->items;
	$child_writer                     = new Hierarchy_Child_Writer();
	hierarchy_assert(
		hierarchy_error(
			hierarchy_structure(
				$structure,
				$child_writer,
				array(
					array(
						'id'    => 7,
						'title' => 'Rejected',
					),
				)
			),
			'throw' === $policy_result ? 'rest_structure_read_failed' : 'rest_invalid_child_item',
			'throw' === $policy_result ? 500 : 403
		),
		'denied/malformed/unavailable child authority stops normal hierarchy saves'
	);
	hierarchy_assert( $before === $GLOBALS['wpdb']->items && array() === $child_writer->calls && array() === $child_writer->reference_calls && 1 === $GLOBALS['hierarchy_cache'], 'child authority failure reaches no child mutation or later reference family' );
}

$child_authority = new ReflectionMethod( $writer, 'assert_hierarchy_update_authority' );
foreach ( array( 0, -1, '41', null, true, 42 ) as $invalid_parent ) {
	hierarchy_reset();
	hierarchy_assert( hierarchy_error( $child_authority->invoke( $writer, (object) $GLOBALS['wpdb']->items[7], array( 'hierarchy_parent_id' => $invalid_parent ) ), 'rest_invalid_child_item', 403 ) && array() === $GLOBALS['hierarchy_edit_calls'], 'private hierarchy membership requires an exact positive native parent and current stored match' );
}
hierarchy_reset();
$current_child = (object) $GLOBALS['wpdb']->items[7];
hierarchy_assert( true === $child_authority->invoke( $writer, $current_child, array( 'hierarchy_parent_id' => 41 ) ), 'exact current parent and independent child edit authority admit a nested update' );
$current_child->parent_id = 42;
hierarchy_assert( hierarchy_error( $child_authority->invoke( $writer, $current_child, array( 'hierarchy_parent_id' => 41 ) ), 'rest_invalid_child_item', 403 ), 'a fresh stored parent change refuses the same previously admitted child context' );
$current_child->parent_id         = 41;
$GLOBALS['hierarchy_edit_result'] = false;
hierarchy_assert( hierarchy_error( $child_authority->invoke( $writer, $current_child, array( 'hierarchy_parent_id' => 41 ) ), 'rest_invalid_child_item', 403 ), 'a fresh edit-policy denial refuses the same previously admitted child context' );
hierarchy_assert( true === $child_authority->invoke( $writer, $current_child, null ), 'ordinary top-level writer admission remains owned by its existing caller' );

$preflight = new ReflectionMethod( $writer, 'validate_structure_preprocessing_depth' );
foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $family ) {
	hierarchy_reset();
	$GLOBALS['hierarchy_edit_result'] = false;
	$result                           = $preflight->invoke(
		$writer,
		array(
			$family => array(
				array(
					'id'         => 7,
					'title'      => 'Rejected',
					'extra_data' => array(),
				),
			),
		)
	);
	hierarchy_assert( hierarchy_error( $result, 'rest_invalid_child_item', 403 ) && 7 === $GLOBALS['hierarchy_edit_calls'][0]->id, 'recursive normal-child preflight proves stored child edit authority independently of submitted markers' );
	hierarchy_assert( array() === $GLOBALS['wpdb']->writes && array() === $GLOBALS['wpdb']->queries, 'denied child preflight requires no mutation or transaction control' );
}
foreach ( array( 'detach', 'delete' ) as $terminal ) {
	hierarchy_reset();
	$GLOBALS['hierarchy_edit_result'] = false;
	$terminal_removal               = array(
		'children' => array(
			array(
				'id'        => 7,
				$terminal   => '1',
				'structure' => array( array( 'id' => 999 ) ),
			),
		),
	);
	hierarchy_assert(
		hierarchy_error( $preflight->invoke( $writer, $terminal_removal ), 'rest_invalid_child_item', 403 )
			&& 7 === (int) ( $GLOBALS['hierarchy_edit_calls'][0]->id ?? 0 ),
		'terminal removals require the same stored-child edit authority as updates'
	);
	$GLOBALS['hierarchy_edit_result'] = true;
	$GLOBALS['hierarchy_edit_calls']  = array();
	hierarchy_assert(
		true === $preflight->invoke( $writer, $terminal_removal )
			&& array( 7 ) === array_map( static fn( $item ) => (int) $item->id, $GLOBALS['hierarchy_edit_calls'] ),
		'an authorized terminal removal still skips stale nested payloads'
	);
}
// A shadow item_id never redirects the stored-child authority check.
foreach ( array( 'detach', 'delete' ) as $terminal ) {
	foreach ( array( 0, 99 ) as $shadow_item_id ) {
		hierarchy_reset();
		$GLOBALS['hierarchy_edit_result'] = static function ( $item ) {
			return 99 === (int) $item->id;
		};
		$shadow_removal = array(
			'children' => array(
				array(
					'id'      => 7,
					'item_id' => $shadow_item_id,
					$terminal => '1',
				),
			),
		);
		hierarchy_assert(
			hierarchy_error( $preflight->invoke( $writer, $shadow_removal ), 'rest_invalid_child_item', 403 )
				&& 7 === (int) ( $GLOBALS['hierarchy_edit_calls'][0]->id ?? 0 ),
			'a shadow item_id cannot redirect terminal authority: ' . $terminal . '/' . $shadow_item_id
		);
	}
}
// The structure service independently refuses detach/delete without per-child edit authority.
foreach ( array( 'detach', 'delete' ) as $terminal ) {
	hierarchy_reset();
	$GLOBALS['hierarchy_edit_result'] = false;
	$child_writer                     = new Hierarchy_Child_Writer();
	$structure_result                 = $structure->update_structure(
		41,
		array( 'children' => array( array( 'id' => 7, $terminal => '1' ) ) ),
		array( 'write_service' => $child_writer )
	);
	hierarchy_assert( hierarchy_error( $structure_result, 'rest_invalid_child_item', 403 ), 'the structure service refuses ' . $terminal . ' without per-child edit authority' );
	hierarchy_assert( array() === $child_writer->calls, 'the structure service performs no child effect after an authority refusal: ' . $terminal );
}
foreach ( array( 'children', 'references' ) as $family ) {
	foreach ( array( null, false, 'bad', 1 ) as $malformed ) {
		hierarchy_reset();
		$child_writer = new Hierarchy_Child_Writer();
		hierarchy_assert( hierarchy_error( $structure->update_structure( 41, array( $family => $malformed ), array( 'write_service' => $child_writer ) ), 'rest_structure_read_failed' ), 'supplied malformed family is a finite failure' );
		hierarchy_assert( array() === $child_writer->calls && array() === $child_writer->reference_calls && 1 === $GLOBALS['hierarchy_cache'], 'family validation precedes every child/reference effect and invalidates once' );
	}
	hierarchy_reset();
	hierarchy_assert( hierarchy_error( $structure->update_structure( 41, array( $family => array() ) ), 'rest_child_save_failed' ), 'even an empty supplied family requires its internal writer' );
}
foreach ( array( 'parent', 'prepare_parent', 'authors_prepare', 'authors', 'child', 'prepare_child', 'membership', 'prepare_membership' ) as $phase ) {
	foreach ( array( 'false', 'throw', 'diagnostic' ) as $fault_mode ) {
		hierarchy_reset();
		$child_writer                 = new Hierarchy_Child_Writer();
		$GLOBALS['wpdb']->fault_phase = $phase;
		$GLOBALS['wpdb']->fault_mode  = $fault_mode;
		$child                        = array(
			'id'    => 7,
			'title' => 'Existing',
		);
		if ( false !== strpos( $phase, 'membership' ) ) {
			$child = array(
				'id'     => 7,
				'delete' => '1',
			); }
		hierarchy_assert( hierarchy_error( hierarchy_structure( $structure, $child_writer, array( $child ) ), 'rest_structure_read_failed' ), $phase . ' ' . $fault_mode . ' is a read failure rather than public defaults or non-membership' );
		hierarchy_assert( array() === $child_writer->calls && array() === $child_writer->reference_calls && array() === $GLOBALS['wpdb']->writes && 1 === $GLOBALS['hierarchy_cache'], 'failed required facts stop before child effects and invalidate once' );
		if ( 'authors_prepare' === $phase ) {
			hierarchy_assert(
				! in_array( 'authors', $GLOBALS['wpdb']->phases, true )
					&& ! in_array( 'authors_read', $GLOBALS['hierarchy_events'], true ),
				$phase . ' ' . $fault_mode . ' completes no author result read'
			);
		}
	}
}
foreach ( array( 'parent', 'authors_prepare', 'authors', 'child', 'membership' ) as $phase ) {
	foreach ( array( null, false, 0, '0', array() ) as $raw_diagnostic ) {
		hierarchy_reset();
		$child_writer                 = new Hierarchy_Child_Writer();
		$GLOBALS['wpdb']->fault_phase = $phase;
		$GLOBALS['wpdb']->fault_mode  = 'diagnostic';
		$GLOBALS['wpdb']->diagnostic  = $raw_diagnostic;
		$child                        = 'membership' === $phase ? array(
			'id'     => 7,
			'delete' => '1',
		) : array(
			'id'    => 7,
			'title' => 'Existing',
		);
		hierarchy_assert( hierarchy_error( hierarchy_structure( $structure, $child_writer, array( $child ) ), 'rest_structure_read_failed' ), 'raw diagnostic must be the exact empty string at ' . $phase );
	}
}
foreach ( array(
	null,
	false,
	array(),
	(object) array( 'id' => 41 ),
	(object) array( 'id' => 99 ),
	(object) array(
		'id'            => 41,
		'language_code' => null,
		'status'        => null,
		'visibility'    => null,
		'access_level'  => 'default',
	),
) as $bad_parent ) {
	hierarchy_reset();
	$child_writer                       = new Hierarchy_Child_Writer();
	$GLOBALS['wpdb']->results['parent'] = $bad_parent;
	hierarchy_assert( hierarchy_error( hierarchy_structure( $structure, $child_writer, array( array( 'title' => 'New' ) ) ), 'rest_structure_read_failed' ) && array() === $child_writer->calls, 'missing/malformed inheritance never manufactures a public child' );
}
$valid_author_row = hierarchy_author_row();

$malformed_author_rows = array(
	'false result'             => false,
	'null result'              => null,
	'object result'            => (object) array( 'author_id' => 51 ),
	'non-list result'          => array( 1 => $valid_author_row ),
	'array row'                => array( (array) $valid_author_row ),
	'missing author id'        => array( hierarchy_author_row( array(), array( 'author_id' ) ) ),
	'missing canonical id'     => array( hierarchy_author_row( array(), array( 'canonical_author_id' ) ) ),
	'missing author role'      => array( hierarchy_author_row( array(), array( 'author_role' ) ) ),
	'missing display name'     => array( hierarchy_author_row( array(), array( 'display_name' ) ) ),
	'invalid author id'        => array( hierarchy_author_row( array( 'author_id' => '51.0' ) ) ),
	'nonpositive author id'    => array( hierarchy_author_row( array( 'author_id' => 0 ) ) ),
	'negative author id'       => array( hierarchy_author_row( array( 'author_id' => -1 ) ) ),
	'mismatched canonical id'  => array( hierarchy_author_row( array( 'canonical_author_id' => 52 ) ) ),
	'dangling author relation' => array( hierarchy_author_row( array( 'canonical_author_id' => null ) ) ),
	'invalid canonical id'     => array( hierarchy_author_row( array( 'canonical_author_id' => true ) ) ),
	'empty role'               => array( hierarchy_author_row( array( 'author_role' => '' ) ) ),
	'blank role'               => array( hierarchy_author_row( array( 'author_role' => " \t" ) ) ),
	'non-string role'          => array( hierarchy_author_row( array( 'author_role' => 1 ) ) ),
	'integer display name'     => array( hierarchy_author_row( array( 'display_name' => 0 ) ) ),
	'boolean display name'     => array( hierarchy_author_row( array( 'display_name' => false ) ) ),
	'array display name'       => array( hierarchy_author_row( array( 'display_name' => array() ) ) ),
);
foreach ( $malformed_author_rows as $case => $bad_author_rows ) {
	hierarchy_reset();
	$child_writer                        = new Hierarchy_Child_Writer();
	$GLOBALS['wpdb']->results['authors'] = $bad_author_rows;
	$result                              = hierarchy_structure( $structure, $child_writer, array( array( 'title' => 'Malformed canonical author facts' ) ) );
	hierarchy_assert(
		hierarchy_error( $result, 'rest_structure_read_failed' )
			&& array() === $child_writer->calls
			&& array() === $child_writer->reference_calls
			&& array() === $GLOBALS['wpdb']->writes
			&& 1 === $GLOBALS['hierarchy_cache'],
		$case . ' canonical author read fails closed before child/reference writes with a redacted error'
	);
}
foreach ( array(
	false,
	new stdClass(),
	array( 'id' => 7 ),
	array(
		'id'           => 7,
		'parent_id'    => 41,
		'description'  => '',
		'date_display' => '',
		'extra_data'   => null,
		'visibility'   => 'unknown',
		'access_level' => 'default',
	),
) as $bad_child ) {
	hierarchy_reset();
	$child_writer                      = new Hierarchy_Child_Writer();
	$GLOBALS['wpdb']->results['child'] = $bad_child;
	hierarchy_assert(
		hierarchy_error(
			hierarchy_structure(
				$structure,
				$child_writer,
				array(
					array(
						'id'    => 7,
						'title' => 'Existing',
					),
				)
			),
			'rest_structure_read_failed'
		) && array() === $child_writer->calls,
		'malformed current child policy never falls through to inherited public defaults'
	);
}
foreach ( array( null, 99 ) as $missing_or_other_parent ) {
	hierarchy_reset();
	$child_writer = new Hierarchy_Child_Writer();
	if ( null === $missing_or_other_parent ) {
		unset( $GLOBALS['wpdb']->items[7] );
	} else {
		$GLOBALS['wpdb']->items[7]['parent_id'] = $missing_or_other_parent; }
	hierarchy_assert(
		hierarchy_error(
			hierarchy_structure(
				$structure,
				$child_writer,
				array(
					array(
						'id'    => 7,
						'title' => 'Existing',
					),
				)
			),
			'rest_invalid_child_item',
			403
		),
		'clean missing or wrong-parent child retains the existing 403'
	);
}
// Terminal detach/delete bypass stale nested taxonomy but keep required current membership.
foreach ( array( 'detach', 'delete' ) as $terminal ) {
	hierarchy_reset();
	$child_writer = new Hierarchy_Child_Writer();
	$child        = array(
		'id'        => 7,
		$terminal   => '1',
		'type_slug' => 'stale-type',
		'structure' => array( array( 'type_slug' => 'stale-nested' ) ),
	);
	hierarchy_assert( true === hierarchy_structure( $structure, $child_writer, array( $child ) ) && array() === $GLOBALS['hierarchy_type_calls'], 'terminal ' . $terminal . ' preserves stale-taxonomy bypass' );
}
hierarchy_assert( method_exists( $structure, 'detach_child' ), 'actual structure owns the checked terminal detach boundary' );
if ( method_exists( $structure, 'detach_child' ) ) {
	$detach_method = new ReflectionMethod( $structure, 'detach_child' );
	foreach ( array( null, '{not-json', 'null', '["keep"]', '{"keep":"private","lms_source_id":17,"lms_sync_mode":"linked"}', '{"keep":"private","lms_source_id":17,"lms_sync_mode":"linked","lms_course_id":29,"lms_entity_type":"resource"}' ) as $metadata ) {
		foreach ( array( 0, 1 ) as $changed ) {
			hierarchy_reset();
			$GLOBALS['wpdb']->items[7]['extra_data']   = $metadata;
			$GLOBALS['wpdb']->results['detach_update'] = $changed;
			hierarchy_assert( true === $detach_method->invoke( $structure, 7, 41 ), 'changed/unchanged detach completes only with exact stored proof' );
			$expected = $metadata;
			hierarchy_assert( $expected === $GLOBALS['wpdb']->items[7]['extra_data'] && 0 === $GLOBALS['wpdb']->items[7]['parent_id'] && 0 === $GLOBALS['wpdb']->items[7]['menu_order'], 'detach preserves every original metadata byte, including complete LMS identity and unrelated fields' );
			hierarchy_assert(
				array() === array_filter(
					$GLOBALS['wpdb']->queries,
					static function ( $query ) {
						return str_starts_with( $query, 'START' ) || str_starts_with( $query, 'ROLLBACK' ) || str_starts_with( $query, 'COMMIT' );
					}
				),
				'detach never owns transaction controls'
			);
		}
	}
	hierarchy_reset();
	$GLOBALS['wpdb']->drift_extra = true;
	hierarchy_assert( hierarchy_error( $detach_method->invoke( $structure, 7, 41 ), 'rest_child_detach_failed' ) && '{"keep":"Concurrent edit"}' === $GLOBALS['wpdb']->items[7]['extra_data'] && 41 === $GLOBALS['wpdb']->items[7]['parent_id'], 'raw metadata compare refuses a concurrent unrelated edit and preserves its bytes' );
	hierarchy_assert( '{"keep":"private","lms_source_id":17,"lms_sync_mode":"linked"}' === $GLOBALS['wpdb']->writes[0][2]['extra_data'], 'detach where predicate includes the exact captured metadata preimage' );
	foreach ( array( 'Case', 'case ' ) as $concurrent_bytes ) {
		hierarchy_reset();
		$GLOBALS['wpdb']->items[7]['extra_data'] = 'case';
		$GLOBALS['wpdb']->drift_extra            = true;
		$GLOBALS['wpdb']->drift_value            = $concurrent_bytes;
		hierarchy_assert( hierarchy_error( $detach_method->invoke( $structure, 7, 41 ), 'rest_child_detach_failed' ) && $concurrent_bytes === $GLOBALS['wpdb']->items[7]['extra_data'], 'byte-exact detach refuses collation-equivalent case or trailing-space metadata drift' );
		hierarchy_assert( false !== strpos( $GLOBALS['wpdb']->queries[2], 'BINARY extra_data = BINARY' ), 'string metadata compare uses the exact binary SQL predicate' );
	}
	hierarchy_reset();
	$child_writer = new Hierarchy_Child_Writer();
	hierarchy_assert( true === $structure->update_structure( '41', array( 'children' => array( array( 'title' => 'New' ) ) ), array( 'write_service' => $child_writer ) ) && 41 === $child_writer->calls[0][1]['parent_id'], 'public structure admits a numeric parent identity once before strict current-fact checks' );
	foreach ( array( false, true, '0', '1', -1, 2, null, 1.0 ) as $bad_update ) {
		hierarchy_reset();
		$GLOBALS['wpdb']->results['detach_update'] = $bad_update;
		hierarchy_assert( hierarchy_error( $detach_method->invoke( $structure, 7, 41 ), 'rest_child_detach_failed' ), 'detach rejects every malformed native write outcome' );
	}
	foreach ( array( 'extra', 'prepare_extra', 'prepare_detach_update', 'detach_update', 'prepare_detach_readback', 'detach_readback' ) as $phase ) {
		foreach ( array( 'false', 'throw', 'diagnostic' ) as $fault_mode ) {
			hierarchy_reset();
			$GLOBALS['wpdb']->fault_phase = $phase;
			$GLOBALS['wpdb']->fault_mode  = $fault_mode;
			$result                       = $detach_method->invoke( $structure, 7, 41 );
			hierarchy_assert( $result instanceof WP_Error && array( 'status' => 500 ) === $result->data, 'detach rejects ' . $phase . ' ' . $fault_mode . ' with finite failure' );
			if ( 'extra' === $phase || 'prepare_extra' === $phase ) {
				hierarchy_assert( array() === $GLOBALS['wpdb']->writes && false !== strpos( $GLOBALS['wpdb']->items[7]['extra_data'], '"keep"' ), 'failed extra read performs no detach and preserves original metadata' ); }
		}
	}
	foreach ( array( 0, 1 ) as $changed ) {
		hierarchy_reset();
		$GLOBALS['wpdb']->results['detach_update'] = $changed;
		$GLOBALS['wpdb']->apply_detach             = false;
		hierarchy_assert( hierarchy_error( $detach_method->invoke( $structure, 7, 41 ), 'rest_child_detach_failed' ), 'unchanged or changed reports cannot complete a drifted detach' );
	}
	hierarchy_reset();
	$GLOBALS['wpdb']->items[7]['extra_data'] = '{"keep":"private","lms_source_id":17,"lms_sync_mode":"linked","lms_course_id":29,"lms_entity_type":"resource"}';
	$GLOBALS['wpdb']->items[7]['lms_mode']   = 0;
	$before_classification                   = Free_Library_LMS_Projection_Classifier::classify( $GLOBALS['wpdb']->items[7] );
	hierarchy_assert( 'linked' === $before_classification['kind'], 'the representative complete marker is an actual linked canonical item' );
	hierarchy_assert( true === $detach_method->invoke( $structure, 7, 41 ) && 0 === $GLOBALS['wpdb']->items[7]['lms_mode'] && Free_Library_LMS_Projection_Classifier::classify( $GLOBALS['wpdb']->items[7] ) === $before_classification, 'hierarchy detach preserves the actual linked classifier decision and the original lms_mode' );
}
foreach ( array( 'create', 'update', 'delete' ) as $operation ) {
	foreach ( array( false, null, true, '7', 0, 9, 1.0, array() ) as $bad_result ) {
		if ( 'delete' === $operation && true === $bad_result ) {
			continue; }
		if ( 'create' === $operation && is_int( $bad_result ) && $bad_result > 0 ) {
			continue; }
		hierarchy_reset();
		$child_writer            = new Hierarchy_Child_Writer();
		$property                = $operation . '_result';
		$child_writer->$property = $bad_result;
		$child                   = 'create' === $operation ? array( 'title' => 'New' ) : array(
			'id'    => 7,
			'title' => 'Existing',
		);
		if ( 'delete' === $operation ) {
			$child['delete'] = '1'; }
		$result = hierarchy_structure( $structure, $child_writer, array( $child, array( 'title' => 'Later sibling' ) ) );
		hierarchy_assert( hierarchy_error( $result, 'delete' === $operation ? 'rest_child_delete_failed' : 'rest_child_save_failed' ) && 1 === count( $child_writer->calls ) && array() === $child_writer->reference_calls && 1 === $GLOBALS['hierarchy_cache'], 'non-exact ' . $operation . ' result stops siblings, dates and references and invalidates once' );
		hierarchy_assert( ! in_array( 'course', $GLOBALS['wpdb']->phases, true ), 'failed child effect never starts the parent-date effect' );
	}
}

foreach ( array( 'create', 'update', 'delete' ) as $operation ) {
	hierarchy_reset();
	$child_writer            = new Hierarchy_Child_Writer();
	$original_error          = new WP_Error( 'required_child_error', 'The required child operation failed.', array( 'status' => 500 ) );
	$property                = $operation . '_result';
	$child_writer->$property = $original_error;
	$child                   = 'create' === $operation ? array( 'title' => 'New' ) : array(
		'id'    => 7,
		'title' => 'Existing',
	);
	if ( 'delete' === $operation ) {
		$child['delete'] = '1';
	}
	hierarchy_assert( hierarchy_structure( $structure, $child_writer, array( $child ) ) === $original_error && array() === $child_writer->reference_calls && 1 === $GLOBALS['hierarchy_cache'], 'child WP_Error propagates unchanged before later structure families' );
}

// Ensure-only additions share the actual writer and transaction fixture.
foreach ( array( false, true ) as $borrowed ) {
	hierarchy_reset();
	$db                                    = $GLOBALS['wpdb'];
	$db->active                            = $borrowed;
	$db->items[13]                         = array( 'id' => 13 );
	$db->items[14]                         = array( 'id' => 14 );
	$db->relations[0]['menu_order']        = null;
	$db->relations[0]['relation_metadata'] = '{"opaque":["retain",0]}';
	$db->relations[]                       = array(
		'id'                => 8,
		'parent_item_id'    => 41,
		'child_item_id'     => 11,
		'relation_type'     => 'reference',
		'relation_metadata' => '',
		'menu_order'        => -7,
	);
	$before                                = $db->relations;
	hierarchy_assert( true === $structure->update_structure( 41, array( 'reference_additions' => array( '11', 13, 13, '14' ) ), array( 'write_service' => $writer ) ), 'Structure completion ensures only absent targets in first-seen order.' );
	$added = array_slice( $db->relations, count( $before ) );
	hierarchy_assert( array_slice( $db->relations, 0, count( $before ) ) === $before && array( 13, 14 ) === array_column( $added, 'child_item_id' ) && array( 0, 1 ) === array_column( $added, 'menu_order' ) && array( null, null ) === array_column( $added, 'relation_metadata' ), 'Old duplicates, NULL/negative orders, opaque bytes and other families remain exact while additions append once.' );
	$after       = $db->relations;
	$write_count = count( $db->writes );
	hierarchy_assert( true === $writer->add_item_references( 41, array( 11, 13, 13, 14 ) ) && true === $writer->add_item_references( 41, array() ) && $after === $db->relations && count( $db->writes ) === $write_count && $borrowed === $db->active, 'Exact retry and empty addition perform no relationship mutation and retain transaction ownership.' );
	hierarchy_assert( array() === array_filter( $db->writes, static fn( $write ) => 'insert' !== $write[0] ), 'Additions never update, delete or reinsert existing rows.' );
}
foreach ( array( null, -2147483648, -1, 0, 2147483646 ) as $maximum ) {
	hierarchy_reset();
	$db                          = $GLOBALS['wpdb'];
	$db->results['addition_max'] = array( (object) array( 'maximum_order' => $maximum ) );
	hierarchy_assert( true === $writer->add_item_references( 41, array( 12 ) ) && max( -1, null === $maximum ? -1 : $maximum ) + 1 === end( $db->relations )['menu_order'], 'Nullable signed native maximum produces one representable appended order.' );
}
foreach ( array( '2147483647', 2147483647, 2147483646, true, '01', '-0', ' 1', '2147483648', '-2147483649', 1.0, array() ) as $maximum ) {
	hierarchy_reset();
	$db                          = $GLOBALS['wpdb'];
	$db->items[13]               = array( 'id' => 13 );
	$before                      = $db->relations;
	$db->results['addition_max'] = array( (object) array( 'maximum_order' => $maximum ) );
	hierarchy_assert( hierarchy_error( $writer->add_item_references( 41, array( 12, 13 ) ), 'rest_item_relationship_save_failed' ) && $before === $db->relations && array() === $db->writes, 'Malformed/overflowing planned orders refuse before reference inserts.' );
}
hierarchy_reset();
$before  = $GLOBALS['wpdb']->relations;
$missing = $writer->add_item_references( 41, array( 999 ) );
hierarchy_assert( $missing instanceof WP_Error && 'rest_invalid_item_reference_additions' === $missing->code && 400 === $missing->data['status'] && $before === $GLOBALS['wpdb']->relations && array() === $GLOBALS['wpdb']->writes, 'Missing target retains target-existence admission before mutation.' );
foreach ( array( '41', 0, null, true, 41.0 ) as $parent ) {
	hierarchy_reset();
	$result = $writer->add_item_references( $parent, array( 12 ) );
	hierarchy_assert( $result instanceof WP_Error && 400 === $result->data['status'] && array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['hierarchy_guards'], 'Malformed parent refuses before authority or database effects.' );
}
foreach ( array(
	'addition_members'   => array( null, false, 'rows', array( false ), array( (object) array( 'child_item_id' => '999' ) ), array( (object) array( 'child_item_id' => '11' ), (object) array( 'child_item_id' => '11' ) ), array( 1 => (object) array( 'child_item_id' => '11' ) ) ),
	'addition_max'       => array(
		null,
		array(),
		array( new stdClass() ),
		array(
			(object) array(
				'maximum_order' => 0,
				'extra'         => 1,
			),
		),
	),
	'insert'             => array( true, '1', 0, -1, null, 2 ),
	'insert_ack'         => array( 0, false, '01', '9999999999999999999999999' ),
	'addition_postimage' => array(
		null,
		false,
		array(),
		array( new stdClass() ),
		array(
			(object) array(
				'id'                => '14',
				'parent_item_id'    => '41',
				'child_item_id'     => '11',
				'relation_type'     => 'reference',
				'relation_metadata' => null,
				'menu_order'        => '1',
			),
		),
	),
) as $phase => $faults ) {
	foreach ( $faults as $fault ) {
		hierarchy_reset();
		$db                    = $GLOBALS['wpdb'];
		$before                = $db->relations;
		$db->results[ $phase ] = $fault;
		hierarchy_assert( hierarchy_error( $writer->add_item_references( 41, array( 11, 12 ) ), 'rest_item_relationship_save_failed' ) && $before === $db->relations, 'Malformed native addition ' . $phase . ' refuses and rolls back its family.' );
	}
}
hierarchy_reset();
$GLOBALS['wpdb']->items[13]             = array( 'id' => 13 );
$GLOBALS['wpdb']->results['insert_ack'] = 17;
$before                                 = $GLOBALS['wpdb']->relations;
hierarchy_assert( hierarchy_error( $writer->add_item_references( 41, array( 12, 13 ) ), 'rest_item_relationship_save_failed' ) && $before === $GLOBALS['wpdb']->relations, 'Repeated acknowledged insert identity cannot prove two distinct addition tuples.' );
hierarchy_reset();
$before = $GLOBALS['wpdb']->relations;
$result = $structure->update_structure(
	41,
	array(
		'references'          => array(),
		'reference_additions' => array(),
	),
	array( 'write_service' => $writer )
);
hierarchy_assert( $result instanceof WP_Error && 400 === $result->data['status'] && $before === $GLOBALS['wpdb']->relations && array() === $GLOBALS['wpdb']->queries && 0 === $GLOBALS['hierarchy_cache'], 'Mixed replacement/addition admission precedes all structure effects.' );

foreach ( array(
	'id'                => '15',
	'parent_item_id'    => '7',
	'child_item_id'     => '11',
	'relation_type'     => 'bibliography',
	'relation_metadata' => '',
	'menu_order'        => '0',
) as $field => $wrong ) {
	hierarchy_reset();
	$db                                = $GLOBALS['wpdb'];
	$before                            = $db->relations;
	$row                               = array(
		'id'                => '14',
		'parent_item_id'    => '41',
		'child_item_id'     => '12',
		'relation_type'     => 'reference',
		'relation_metadata' => null,
		'menu_order'        => '1',
	);
	$row[ $field ]                     = $wrong;
	$db->results['addition_postimage'] = array( (object) $row );
	hierarchy_assert( hierarchy_error( $writer->add_item_references( 41, array( 12 ) ), 'rest_item_relationship_save_failed' ) && $before === $db->relations, 'Wrong acknowledged addition postimage ' . $field . ' refuses completion.' );
}
hierarchy_reset();
$guard_error                       = new WP_Error( 'fixture_guard_denied', 'Writable guard denied.', array( 'status' => 403 ) );
$GLOBALS['hierarchy_guard_result'] = $guard_error;
hierarchy_assert( $guard_error === $writer->add_item_references( 41, array( 12 ) ) && array() === $GLOBALS['wpdb']->queries, 'Additions retain the existing writable denial before SQL.' );

// Actual writer family replacement proves ordered duplicates and every other family's preservation.
hierarchy_assert( method_exists( $writer, 'save_item_references' ), 'actual writer owns the reference family completion entry' );
if ( method_exists( $writer, 'save_item_references' ) ) {
	foreach ( array( false, true ) as $borrowed ) {
		foreach ( array( 0, -1, '41', null, false, true, 41.0, new stdClass() ) as $invalid_parent ) {
			hierarchy_reset();
			$GLOBALS['wpdb']->active = $borrowed;
			$before                  = $GLOBALS['wpdb']->relations;
			hierarchy_assert(
				hierarchy_error( $writer->save_item_references( $invalid_parent, array( 11 ) ), 'rest_invalid_item_references', 400 )
				&& $before === $GLOBALS['wpdb']->relations && array() === $GLOBALS['wpdb']->writes
				&& array() === $GLOBALS['wpdb']->queries && $borrowed === $GLOBALS['wpdb']->active,
				'Invalid reference parents preserve rows and caller ownership without SQL.'
			);
		}
	}
	$relationship_transaction = new ReflectionMethod( $writer, 'run_relationship_transaction' );
	foreach ( array( false, true ) as $borrowed ) {
		hierarchy_reset();
		$GLOBALS['wpdb']->active = $borrowed;
		$before                  = $GLOBALS['wpdb']->relations;
		$operation_calls         = 0;
		$result                  = $relationship_transaction->invoke(
			$writer,
			41,
			array( null ),
			static function () use ( &$operation_calls ) {
				++$operation_calls;
				return true;
			}
		);
		hierarchy_assert(
			hierarchy_error( $result, 'rest_item_relationship_storage_unavailable', 503 )
			&& 0 === $operation_calls && $before === $GLOBALS['wpdb']->relations
			&& array() === $GLOBALS['wpdb']->writes && $borrowed === $GLOBALS['wpdb']->active,
			'An unresolved required table refuses before relation mutation and preserves caller ownership.'
		);
	}
	foreach ( array( false, true ) as $borrowed ) {
		foreach ( array( array( 12, '11', 12 ), array() ) as $reference_targets ) {
			hierarchy_reset();
			$GLOBALS['wpdb']->active = $borrowed;
			$before                  = $GLOBALS['wpdb']->relations;
			hierarchy_assert( true === $writer->save_item_references( 41, $reference_targets ), 'owned/borrowed reference replacement completes ordered duplicates or explicit clear' );
			$other_before = array_values(
				array_filter(
					$before,
					static function ( $row ) {
						return 41 !== $row['parent_item_id'] || 'reference' !== $row['relation_type'];
					}
				)
			);
			$other_after  = array_values(
				array_filter(
					$GLOBALS['wpdb']->relations,
					static function ( $row ) {
						return 41 !== $row['parent_item_id'] || 'reference' !== $row['relation_type'];
					}
				)
			);
			hierarchy_assert( $other_before === $other_after, 'reference replacement retains bibliography, LMS links and another parent exactly' );
			$refs = array_values(
				array_filter(
					$GLOBALS['wpdb']->relations,
					static function ( $row ) {
						return 41 === $row['parent_item_id'] && 'reference' === $row['relation_type'];
					}
				)
			);
			hierarchy_assert( array_map( 'intval', $reference_targets ) === array_column( $refs, 'child_item_id' ) && array_keys( $reference_targets ) === array_column( $refs, 'menu_order' ), 'ordered duplicates retain zero-based supplied positions' );
			hierarchy_assert( $borrowed === $GLOBALS['wpdb']->active, 'reference helper retains outer transaction ownership' );
			if ( $borrowed ) {
				hierarchy_assert(
					array() === array_filter(
						$GLOBALS['wpdb']->queries,
						static function ( $query ) {
							return str_starts_with( $query, 'COMMIT' ) || str_starts_with( $query, 'ROLLBACK AND' ) || 'START TRANSACTION' === $query;
						}
					),
					'borrowed reference save never ends or starts the outer transaction'
				); }
		}
	}
	foreach ( array( null, false, 'list', array( 1 => 11 ), array( -1 ), array( 0 ), array( true ), array( 1.0 ), array( '+11' ), array( ' 11' ), array( '11x' ), array( '9999999999999999999999' ), array( new stdClass() ) ) as $invalid_targets ) {
		hierarchy_reset();
		$before = $GLOBALS['wpdb']->relations;
		hierarchy_assert( hierarchy_error( $writer->save_item_references( 41, $invalid_targets ), 'rest_invalid_item_references', 400 ) && $before === $GLOBALS['wpdb']->relations && array() === $GLOBALS['wpdb']->writes && array() === $GLOBALS['wpdb']->queries, 'invalid ordered reference inputs refuse before destructive work or transaction controls' );
	}
	hierarchy_reset();
	$before = $GLOBALS['wpdb']->relations;
	hierarchy_assert( hierarchy_error( $writer->save_item_references( 41, array( 999 ) ), 'rest_invalid_item_references', 400 ) && $before === $GLOBALS['wpdb']->relations && array() === $GLOBALS['wpdb']->writes, 'missing target is checked inside the transaction before the family delete' );
	foreach ( array(
		'save_item_references' => array( 'target', 'delete', 'insert', 'references', 'prepare_references' ),
		'add_item_references'  => array( 'target', 'addition_members', 'addition_max', 'insert', 'addition_postimage', 'prepare_addition_members', 'prepare_addition_max', 'prepare_addition_postimage' ),
	) as $reference_method => $method_phases ) {
		foreach ( array( false, true ) as $borrowed ) {
			foreach ( $method_phases as $phase ) {
				foreach ( array( 'false', 'throw', 'diagnostic' ) as $fault_mode ) {
					hierarchy_reset();
					$GLOBALS['wpdb']->active      = $borrowed;
					$before                       = $GLOBALS['wpdb']->relations;
					$GLOBALS['wpdb']->fault_phase = $phase;
					$GLOBALS['wpdb']->fault_mode  = $fault_mode;
					hierarchy_assert( hierarchy_error( $writer->$reference_method( 41, array( 12, 11, 12 ) ), 'rest_item_relationship_save_failed' ) && $before === $GLOBALS['wpdb']->relations, 'failed ' . $phase . ' ' . $fault_mode . ' rolls back the required reference family' );
					hierarchy_assert( $borrowed === $GLOBALS['wpdb']->active, 'reference failure preserves the outer owner' );
					if ( $borrowed ) {
						hierarchy_assert(
							1 === count(
								array_filter(
									$GLOBALS['wpdb']->queries,
									static function ( $query ) {
										return str_starts_with( $query, 'ROLLBACK TO SAVEPOINT' );
									}
								)
							) && array() === array_filter(
								$GLOBALS['wpdb']->queries,
								static function ( $query ) {
									return str_starts_with( $query, 'ROLLBACK AND' ) || str_starts_with( $query, 'COMMIT' );
								}
							),
							'borrowed failure rolls back only its family savepoint'
						); }
				}
			}
		}
	}

	foreach ( array( 'delete', 'insert' ) as $phase ) {
		foreach ( array( true, '1', -1, null, array(), 1.0, 2 ) as $bad_write ) {
			if ( 'delete' === $phase && 2 === $bad_write ) {
				continue; }
			hierarchy_reset();
			$before                             = $GLOBALS['wpdb']->relations;
			$GLOBALS['wpdb']->results[ $phase ] = $bad_write;
			hierarchy_assert( hierarchy_error( $writer->save_item_references( 41, array( 12 ) ), 'rest_item_relationship_save_failed' ) && $before === $GLOBALS['wpdb']->relations, 'reference ' . $phase . ' refuses malformed native result without changing other families' );
		}
	}
	foreach ( array(
		null,
		false,
		array(),
		'row',
		array( new stdClass() ),
		array(
			(object) array(
				'child_item_id' => 12,
				'menu_order'    => true,
			),
		),
		array(
			(object) array(
				'child_item_id' => 11,
				'menu_order'    => 0,
			),
		),
		array(
			3 => (object) array(
				'child_item_id' => 12,
				'menu_order'    => 0,
			),
		),
	) as $bad_readback ) {
		hierarchy_reset();
		$before                                 = $GLOBALS['wpdb']->relations;
		$GLOBALS['wpdb']->results['references'] = $bad_readback;
		hierarchy_assert( hierarchy_error( $writer->save_item_references( 41, array( 12 ) ), 'rest_item_relationship_save_failed' ) && $before === $GLOBALS['wpdb']->relations, 'wrong/missing/malformed reference readback refuses completion and restores the family' );
	}
	hierarchy_reset();
	$GLOBALS['wpdb']->commit_applied_error = true;
	hierarchy_assert( hierarchy_error( $writer->save_item_references( 41, array( 12 ) ), 'rest_item_relationship_commit_failed' ), 'an applied commit with a lost acknowledgement remains an error' );
	hierarchy_assert(
		12 === array_values(
			array_filter(
				$GLOBALS['wpdb']->relations,
				static function ( $row ) {
					return 41 === $row['parent_item_id'] && 'reference' === $row['relation_type'];
				}
			)
		)[0]['child_item_id'],
		'commit ambiguity does not falsely prove rollback or preserved preimage'
	);
}
hierarchy_reset();
$displayed = $read_method->invoke( $reader, array( 41 ), 'explicit-share-token' );
hierarchy_assert(
	1 === count( $GLOBALS['wpdb']->queries )
	&& false !== strpos( $GLOBALS['wpdb']->queries[0], 'WHERE r.parent_item_id IN (41)' )
	&& false === strpos( $GLOBALS['wpdb']->queries[0], '%i' ),
	'reference display binds its exact parent and table identities through the native argument-array form'
);
hierarchy_assert(
	array( 'reference', 'lms_linked' ) === array_map(
		static function ( $row ) {
			return $row->relation_type;
		},
		$displayed[41]
	),
	'generic display retains reference and immutable LMS link families while excluding bibliography'
);
hierarchy_assert( array( array( 11, 'explicit-share-token' ), array( 12, 'explicit-share-token' ) ) === $GLOBALS['hierarchy_policy_calls'], 'retained reference display keeps target metadata policy and the explicit share token' );
$checks   = $GLOBALS['hierarchy_checks'];
$failures = $GLOBALS['hierarchy_failures'];
fwrite( STDOUT, "Hierarchy/reference completion: {$checks} checks, {$failures} failures.\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone CLI fixture summary.
exit( $failures ? 1 : 0 );
