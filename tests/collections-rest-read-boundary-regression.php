<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['collections_read_assertions'] = 0;
$GLOBALS['collections_read_editor'] = false;
$GLOBALS['collections_read_user_id'] = 101;
$GLOBALS['collections_read_groups'] = [ 201, 0, 201, 203, -4 ];
$GLOBALS['collections_read_group_calls'] = 0;
$GLOBALS['collections_read_group_user_ids'] = [];
$GLOBALS['collections_read_group_members'] = [];
$GLOBALS['collections_read_group_admins'] = [];
$GLOBALS['collections_read_group_events'] = [];
$GLOBALS['collections_read_principal_reads'] = 0;
$GLOBALS['collections_read_share_token'] = '';
$GLOBALS['collections_read_item_access'] = [];
$GLOBALS['collections_read_lms_access'] = [];
$GLOBALS['collections_read_lms_calls'] = [];
$GLOBALS['collections_read_thumbnail_calls'] = [];
$GLOBALS['collections_read_cache_enabled'] = false;
$GLOBALS['collections_read_cache_store'] = [];

if ( ! function_exists( 'free_library_public_cache_enabled' ) ) {
	function free_library_public_cache_enabled(): bool { return ! empty( $GLOBALS['collections_read_cache_enabled'] ); }
}
if ( ! function_exists( 'free_library_public_read_cache_key' ) ) {
	function free_library_public_read_cache_key( string $namespace, array $parts = array() ): string {
		return $namespace . ':' . md5( json_encode( $parts ) );
	}
}
if ( ! function_exists( 'free_library_public_read_cache_get' ) ) {
	function free_library_public_read_cache_get( string $key ) {
		return $GLOBALS['collections_read_cache_store'][ $key ] ?? null;
	}
}
if ( ! function_exists( 'free_library_public_read_cache_put' ) ) {
	function free_library_public_read_cache_put( string $key, $payload ): bool {
		$GLOBALS['collections_read_cache_store'][ $key ] = $payload;
		return true;
	}
}

final class WP_Error {
    public function __construct(
        private string $code,
        private string $message = '',
        private array $data = []
    ) {}

    public function get_error_code(): string { return $this->code; }
    public function get_error_message(): string { return $this->message; }
    public function get_error_data(): array { return $this->data; }
}

final class WP_REST_Response {
    private array $links = [];
    private array $headers = [];

    public function __construct(private $data, private int $status = 200) {}
    public function get_data() { return $this->data; }
    public function set_data($data): void { $this->data = $data; }
    public function get_status(): int { return $this->status; }
    public function set_status(int $status): void { $this->status = $status; }
    public function add_links(array $links): void { $this->links = $links; }
    public function get_links(): array { return $this->links; }
    public function header(string $key, string $value): void { $this->headers[$key] = $value; }
    public function get_header(string $key): ?string { return $this->headers[$key] ?? null; }
}

final class WP_REST_Server {
    public const READABLE = 'GET';
    public const CREATABLE = 'POST';
    public const EDITABLE = 'POST';
    public const DELETABLE = 'DELETE';
}

class Collections_Read_Request implements ArrayAccess {
    public function __construct(private array $params = []) {}
    public function get_param(string $name) { return $this->params[$name] ?? null; }
    public function set_param(string $name, $value): void { $this->params[$name] = $value; }
    public function get_params(): array { return $this->params; }
	/** Synthetic constructor parameters supply the selected URL identity. */
	public function get_url_params(): array {
		return array_intersect_key( $this->params, array( 'id' => true, 'slug' => true ) );
	}
	public function set_url_params( array $params ): void {
		foreach ( $params as $name => $value ) {
			$this->params[ (string) $name ] = $value;
		}
	}
    public function get_method(): string { return 'GET'; }
    public function offsetExists(mixed $offset): bool { return array_key_exists((string) $offset, $this->params); }
    public function offsetGet(mixed $offset): mixed { return $this->params[(string) $offset] ?? null; }
    public function offsetSet(mixed $offset, mixed $value): void { $this->params[(string) $offset] = $value; }
    public function offsetUnset(mixed $offset): void { unset($this->params[(string) $offset]); }
}

final class WP_REST_Request extends Collections_Read_Request {
    public function __construct(private string $method = 'GET', private string $route = '', array $params = []) {
        parent::__construct($params);
    }

    public function get_route(): string { return $this->route; }
    public function set_url_params(array $params): void {
        foreach ($params as $name => $value) {
            $this->set_param((string) $name, $value);
        }
    }
}

final class Free_Library_REST_API {
    public static function instance(): self { return new self(); }
    public function get_namespace(): string { return 'free-library/v1'; }
}

final class Free_Library_Database {
    public static function instance(): self { return new self(); }
    public function get_table_name(string $name): string { return 'wp_free_library_' . $name; }

}

final class IARF_LMS_Library_Gateway {
    public const CONTRACT_VERSION = 1;

    public static function contract_version(): int { return 1; }
    public static function readiness(): array {
        return [
            'contract_version' => 1,
            'ready' => true,
            'status' => 'ready',
            'reason' => 'test_ready',
            'installed_db_version' => '1',
            'required_db_version' => '1',
        ];
    }
    public static function authorize_projection( int $course_id, string $action, ?int $user_id = null ): array {
        $GLOBALS['collections_read_lms_calls'][] = [ $course_id, $action, $user_id ];
        return [
            'decision' => ! empty( $GLOBALS['collections_read_lms_access'][ $course_id ] ) ? 'allow' : 'deny',
            'reason' => 'test_gateway',
            'course_id' => $course_id,
            'published_revision_id' => 1,
        ];
    }
    public static function canonical_url( int $course_id, int $user_id = 0 ): array {
        unset( $user_id );
        return [
            'decision' => 'allow',
            'reason' => 'test_gateway',
            'course_id' => $course_id,
            'published_revision_id' => 1,
            'url' => 'https://example.test/courses/' . $course_id,
        ];
    }
}

final class Collections_Read_DB {
	/**
	 * Last rows from an acknowledged synthetic native SELECT.
	 *
	 * @var list<stdClass>
	 */
	public array $last_result = array();

    public string $last_error = '';
	/** Native diagnostic suppression state.
	 *
	 * @var bool
	 */
	private bool $suppressed = false;
	/**
	 * Preserve the native suppression protocol around actual controller reads.
	 *
	 * @param bool $value New state.
	 * @return bool Previous state.
	 */
	public function suppress_errors( bool $value ): bool {
		$previous         = $this->suppressed;
		$this->suppressed = $value;
		return $previous;
	}


    public int $insert_id = 501;
    public array $prepared = [];
    public array $reads = [];
    public array $writes = [];
    public array $insert_calls = [];
    public array $update_calls = [];
    public array $failures = [];
    public array $shared_collection_ids = [];
    public array $descendants = [];
    public ?int $slug_id = 100;
    public bool $subcollections_mode = false;
    public bool $sharing_missing = false;
    public int $collection_row_calls = 0;
    public int $fail_collection_row_on_call = 0;
    public array $shared_users = [ 12, 13 ];
    public array $collections = [];
    public array $direct_members = [];
	/** Whether candidate rows follow exact synthetic membership.
	 *
	 * @var bool
	 */
	public bool $enforce_membership_filter = false;
    public array $candidate_items = [];
    public array $subcollection_items = [];
    public ?object $term = null;
    public ?array $progress_row = null;
    public ?array $annotation_row = null;
    public array $failure_rows = [];
    public array $failure_exclusions = [];

    public function __construct() {
        $this->reset();
    }

    public function reset(): void {
        $this->last_error = '';
        $this->insert_id = 501;
        $this->prepared = [];
        $this->reads = [];
        $this->writes = [];
        $this->insert_calls = [];
        $this->update_calls = [];
        $this->failures = [];
        $this->shared_collection_ids = [];
        $this->descendants = [];
        $this->slug_id = 100;
        $this->subcollections_mode = false;
        $this->sharing_missing = false;
        $this->collection_row_calls = 0;
        $this->fail_collection_row_on_call = 0;
        $this->shared_users = [ 12, 13 ];
        $this->direct_members = [];
		$this->enforce_membership_filter   = false;
        $this->candidate_items = [];
        $this->subcollection_items = [];
        $this->term = null;
        $this->progress_row = null;
        $this->annotation_row = null;
        $this->failure_rows = [];
        $this->failure_exclusions = [];
        $this->collections = [
            17 => $this->collection(17, 'Private 17', 'private', 4),
            23 => $this->collection(23, 'Private 23', 'private', 5),
            99 => $this->collection(99, 'Missing access', 'private', 6),
            100 => $this->collection(100, 'Public 100', 'public', 7),
        ];
    }

    public function collection(int $id, string $title, string $visibility, int $author_id, int $parent_id = 0, string $display_mode = 'items'): object {
        return (object) [
            'id' => $id,
            'title' => $title,
            'description' => 'Description ' . $id,
            'slug' => 'collection-' . $id,
            'term_id' => 0,
            'parent_id' => $parent_id,
            'display_mode' => $display_mode,
            'visibility' => $visibility,
            'sharing_token' => 'token-' . $id,
            'bp_group_id' => 0,
            'author_id' => $author_id,
        ];
    }

    private function begin(string $method, string $query): bool {
        $this->last_error = '';
        $this->reads[] = [ 'method' => $method, 'query' => $query ];
        foreach ($this->failures as $fragment => $message) {
            $excluded = array_filter(
                (array) ( $this->failure_exclusions[ (string) $fragment ] ?? [] ),
                static function ( $exclusion ) use ( $query ): bool {
                    return '' !== (string) $exclusion && str_contains( $query, (string) $exclusion );
                }
            );
            if ( '' !== (string) $fragment && str_contains($query, (string) $fragment) && empty( $excluded ) ) {
                $this->last_error = (string) $message;
                return false;
            }
        }
        return true;
    }

    private function failure_value(string $query, $default) {
        foreach ( $this->failure_rows as $fragment => $value ) {
            if ( '' !== (string) $fragment && str_contains( $query, (string) $fragment ) ) {
                return $value;
            }
        }
        return $default;
    }

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @param mixed  ...$args Native bindings.
	 * @return mixed Native fixture result.
	 */
	public function prepare( string $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$this->prepared[] = array(
			'query' => $query,
			'args'  => $args,
		);
		foreach ( $args as $arg ) {
			$query = preg_replace_callback(
				'/%[idsf]/',
				static function ( array $parts ) use ( $arg ): string {
					if ( '%i' === $parts[0] ) {
						return '`' . str_replace( '`', '``', (string) $arg ) . '`';
					}
					if ( '%s' === $parts[0] ) {
						return "'" . addslashes( (string) $arg ) . "'";
					}
					return (string) (int) $arg;
				},
				$query,
				1
			);
		}
		return $query;
	}

    public function esc_like(string $value): string { return addcslashes($value, '_%\\'); }

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @param mixed  $output Existing result format.
	 * @return mixed Native fixture result.
	 */
	public function get_results( string $query, $output = null ): array {
		unset( $output );
		$native_query = $query;
		$query        = preg_replace_callback( "/'(?:[^'\\\\]|\\\\.)*'|`(wp_free_library_collection_relationships|wp_free_library_collections|wp_free_library_items|wp_free_library_shared_access|wp_free_library_terms)`/", static fn( array $parts ): string => $parts[1] ?? $parts[0], $query );
		$available    = $this->begin( 'get_results', $query );
		$this->reads[ array_key_last( $this->reads ) ]['query'] = $native_query;
		if ( ! $available ) {
			return $this->failure_value( $query, array() );
		}

		if ( str_contains( $query, 'SELECT c.* FROM' ) ) {
			preg_match( '/c\.id IN \(([^)]+)\)/', $query, $matches );
			$ids = isset( $matches[1] ) ? array_map( 'intval', explode( ',', $matches[1] ) ) : array_keys( $this->collections );
			return array_values(
				array_filter(
					array_map( fn ( int $id ): ?object => $this->collections[ $id ] ?? null, $ids ),
					static fn ( $row ): bool => null !== $row
				)
			);
		}
		if ( str_contains( $query, 'SELECT DISTINCT i.* FROM wp_free_library_items' ) ) {
			if ( $this->enforce_membership_filter ) {
				preg_match( '/r\.collection_id IN \(([^)]+)\)/', $query, $matches );
				$collection_ids = isset( $matches[1] ) ? array_map( 'intval', explode( ',', $matches[1] ) ) : array();
				$members        = array();
				foreach ( $collection_ids as $collection_id ) {
					foreach ( $this->direct_members[ $collection_id ] ?? array() as $item_id ) {
						$members[ $item_id ] = true;
					}
				}
				return array_values( array_filter( $this->candidate_items, static fn( object $item ): bool => isset( $members[ $item->id ] ) ) );
			}
			return $this->candidate_items;
		}
		if ( str_contains( $query, 'SELECT r.collection_id AS sub_collection_id, i.* FROM wp_free_library_items' ) ) {
			preg_match( '/r\.collection_id IN \(([^)]+)\)/', $query, $matches );
			$collection_ids = isset( $matches[1] ) ? array_map( 'intval', explode( ',', $matches[1] ) ) : array();
			$rows           = array();
			foreach ( $collection_ids as $collection_id ) {
				foreach ( $this->subcollection_items[ $collection_id ] ?? array() as $item_row ) {
					$copy                       = clone $item_row;
					$copy->sub_collection_id    = $collection_id;
					$rows[]                     = $copy;
				}
			}
			return $rows;
		}
		if ( str_contains( $query, 'SELECT i.* FROM wp_free_library_items' ) ) {
			preg_match( '/r\.collection_id = (\d+)/', $query, $matches );
			return $this->subcollection_items[ (int) ( $matches[1] ?? 0 ) ] ?? array();
		}
		if ( str_contains( $query, 'WHERE parent_id =' ) && str_contains( $query, 'SELECT * FROM wp_free_library_collections' ) ) {
			if ( ! $this->subcollections_mode ) {
				return array();
			}
			$child                = $this->collection( 201, 'Private child', 'private', 4, 100 );
			$child->sharing_token = 'child-token';
			return array( $child );
		}
		if ( str_contains( $query, 'SELECT user_id FROM wp_free_library_shared_access' ) ) {
			return array_map( static fn ( int $user_id ): object => (object) array( 'user_id' => $user_id ), $this->shared_users );
		}
		$list_rows = $this->list_fixture_rows( $query );
		if ( null !== $list_rows ) {
			return $list_rows;
		}
		return array();
	}

	/**
	 * Model the batched collection list reads from the fixture's synthetic rows.
	 *
	 * @param string $query Normalized native query.
	 * @return array<int,object>|null Synthetic response, or null for an unrelated query.
	 */
	private function list_fixture_rows( string $query ): ?array {
		if ( str_contains( $query, 'SELECT id, parent_id FROM wp_free_library_collections' ) ) {
			$rows = array();
			foreach ( $this->collections as $id => $collection ) {
				$rows[ (int) $id ] = (object) array(
					'id'        => (int) $id,
					'parent_id' => (int) ( $collection->parent_id ?? 0 ),
				);
			}
			foreach ( $this->descendants as $parent_id => $children ) {
				foreach ( (array) $children as $child_id ) {
					$child_id = (int) $child_id;
					if ( $child_id > 0 && ! isset( $rows[ $child_id ] ) ) {
						$rows[ $child_id ] = (object) array(
							'id'        => $child_id,
							'parent_id' => (int) $parent_id,
						);
					}
				}
			}
			return array_values( $rows );
		}
		if ( str_contains( $query, 'SELECT term_id, name, slug FROM wp_free_library_terms' ) ) {
			if ( null === $this->term ) {
				return array();
			}
			preg_match( '/term_id IN \(([^)]+)\)/', $query, $matches );
			$term_ids = isset( $matches[1] ) ? array_map( 'intval', explode( ',', $matches[1] ) ) : array();
			return array_map(
				fn ( int $term_id ): object => (object) array(
					'term_id' => $term_id,
					'name'    => (string) ( $this->term->name ?? '' ),
					'slug'    => (string) ( $this->term->slug ?? '' ),
				),
				$term_ids
			);
		}
		if ( str_contains( $query, 'GROUP BY item_id' ) && ( str_contains( $query, 'reading_progress' ) || str_contains( $query, 'reading_annotations' ) ) ) {
			$prepared = $this->prepared[ array_key_last( $this->prepared ) ] ?? array( 'args' => array() );
			$args     = is_array( $prepared['args'] ?? null ) ? $prepared['args'] : array();
			$item_ids = array_map( 'intval', array_slice( $args, 1 ) );
			$rows     = array();
			if ( str_contains( $query, 'reading_progress' ) && null !== $this->progress_row ) {
				foreach ( $item_ids as $item_id ) {
					$rows[] = (object) array(
						'item_id'            => $item_id,
						'latest_progress_at' => $this->progress_row['latest_progress_at'] ?? '',
					);
				}
			} elseif ( str_contains( $query, 'reading_annotations' ) && null !== $this->annotation_row ) {
				foreach ( $item_ids as $item_id ) {
					$rows[] = (object) array_merge(
						array( 'item_id' => $item_id ),
						$this->annotation_row
					);
				}
			}
			return $rows;
		}
		preg_match_all( '/SELECT (\d+) AS root_id, (\d+) AS collection_id/', $query, $tree_matches, PREG_SET_ORDER );
		if ( empty( $tree_matches ) ) {
			return null;
		}
		$tree = array();
		foreach ( $tree_matches as $match ) {
			$tree[ (int) $match[1] ][] = (int) $match[2];
		}
		$items = array();
		foreach ( $this->candidate_items as $candidate ) {
			$values = get_object_vars( $candidate );
			$values += array(
				'status'           => 'publish',
				'parent_id'        => 0,
				'visibility'       => 'private',
				'access_level'     => 'default',
				'author_id'        => 0,
				'sharing_token'    => '',
				'lms_mode'         => 0,
				'extra_data'       => '',
				'date_created'     => '2026-08-21 12:00:00',
				'content_revision' => 0,
				'date_modified'    => '',
			);
			if ( empty( $values['thumbnail_path'] ) || ! is_string( $values['thumbnail_path'] ) ) {
				$values['thumbnail_path'] = 'thumbs/' . (int) $values['id'] . '.jpg';
			}
			if ( isset( $values['preview_image_src'] ) ) {
				$GLOBALS['collections_read_thumbnail_sources'][ (int) $values['id'] ] = (string) $values['preview_image_src'];
			}
			$extra                  = $values['extra_data'];
			$values['is_potential'] = ! in_array( $values['lms_mode'], array( 0, 1, '0', '1', null, '' ), true )
				|| ( is_array( $extra ) && ( array_key_exists( 'lms_course_id', $extra ) || array_key_exists( 'lms_sync_mode', $extra ) || array_key_exists( 'lms_entity_type', $extra ) ) )
				|| ( is_string( $extra ) && ( str_contains( $extra, 'lms_course_id' ) || str_contains( $extra, 'lms_sync_mode' ) || str_contains( $extra, 'lms_entity_type' ) ) );
			$items[]                = $values;
		}
		$current_user = (int) ( $GLOBALS['collections_read_user_id'] ?? 0 );
		$visible      = static function ( array $item ) use ( $current_user ): bool {
			if ( 'publish' !== $item['status'] || 0 !== (int) $item['parent_id'] ) {
				return false;
			}
			if ( ! empty( $item['is_potential'] ) ) {
				return false;
			}
			if ( 'private' === $item['visibility'] ) {
				return $current_user > 0 && (int) $item['author_id'] === $current_user;
			}
			if ( $current_user > 0 ) {
				return true;
			}
			return in_array( $item['access_level'], array( 'default', '', 'public', 'public_view_private_access' ), true );
		};
		$belongs = static function ( array $item, array $collection_ids ) use ( $current_user ): bool {
			unset( $current_user );
			$members = array();
			foreach ( $collection_ids as $collection_id ) {
				foreach ( $GLOBALS['wpdb']->direct_members[ $collection_id ] ?? array() as $member_id ) {
					$members[ (int) $member_id ] = true;
				}
			}
			return empty( $members ) || isset( $members[ (int) $item['id'] ] );
		};
		$rows_for = static function ( array $item, int $root_id ): object {
			$row            = (object) $item;
			$row->root_id   = $root_id;
			$row->id        = (int) $item['id'];
			unset( $row->is_potential );
			return $row;
		};
		if ( str_contains( $query, "WHERE i.status = 'publish' AND i.parent_id = 0 AND" ) && str_contains( $query, 'COALESCE(i.lms_mode, 0) NOT IN' ) ) {
			$rows = array();
			foreach ( $tree as $root_id => $collection_ids ) {
				foreach ( $items as $item ) {
					if ( 'publish' === $item['status'] && 0 === (int) $item['parent_id'] && ! empty( $item['is_potential'] ) && $belongs( $item, $collection_ids ) ) {
						$rows[] = $rows_for( $item, (int) $root_id );
					}
				}
			}
			return $rows;
		}
		if ( str_contains( $query, 'SELECT trees.root_id, i.id, i.date_created' ) ) {
			$rows = array();
			foreach ( $tree as $root_id => $collection_ids ) {
				foreach ( $items as $item ) {
					if ( $visible( $item ) && $belongs( $item, $collection_ids ) ) {
						$rows[] = (object) array(
							'root_id'      => (int) $root_id,
							'id'           => (int) $item['id'],
							'date_created' => (string) $item['date_created'],
						);
					}
				}
			}
			return $rows;
		}
		if ( str_contains( $query, 'COUNT(DISTINCT i.id) AS item_count' ) ) {
			$rows = array();
			foreach ( $tree as $root_id => $collection_ids ) {
				$seen = array();
				foreach ( $items as $item ) {
					if ( $visible( $item ) && $belongs( $item, $collection_ids ) ) {
						$seen[ (int) $item['id'] ] = true;
					}
				}
				$rows[] = (object) array(
					'root_id'    => (int) $root_id,
					'item_count' => count( $seen ),
				);
			}
			return $rows;
		}
		if ( str_contains( $query, 'preview_rank' ) && str_contains( $query, 'ROW_NUMBER()' ) ) {
			$rows = array();
			foreach ( $tree as $root_id => $collection_ids ) {
				$paths = array();
				foreach ( $items as $item ) {
					$path = (string) $item['thumbnail_path'];
					if ( ! $visible( $item ) || ! $belongs( $item, $collection_ids ) || 'private' === $item['visibility'] || str_starts_with( $path, 'protected-local://' ) || '' === $path ) {
						continue;
					}
					if ( ! isset( $paths[ $path ] ) ) {
						$paths[ $path ] = array(
							'latest_at'       => (string) $item['date_created'],
							'preview_item_id' => (int) $item['id'],
						);
					} else {
						$paths[ $path ]['preview_item_id'] = min( $paths[ $path ]['preview_item_id'], (int) $item['id'] );
						$paths[ $path ]['latest_at']       = max( $paths[ $path ]['latest_at'], (string) $item['date_created'] );
					}
				}
				uasort(
					$paths,
					static fn ( array $left, array $right ): int => 0 !== strcmp( $right['latest_at'], $left['latest_at'] )
						? strcmp( $right['latest_at'], $left['latest_at'] )
						: ( $left['preview_item_id'] <=> $right['preview_item_id'] )
				);
				foreach ( array_slice( $paths, 0, 4, true ) as $path => $data ) {
					$rows[] = (object) array(
						'root_id'         => (int) $root_id,
						'thumbnail_path'  => $path,
						'preview_item_id' => $data['preview_item_id'],
						'latest_at'       => $data['latest_at'],
					);
				}
			}
			return $rows;
		}
		if ( str_contains( $query, "i.visibility = 'private' OR i.thumbnail_path LIKE" ) ) {
			$rows = array();
			foreach ( $tree as $root_id => $collection_ids ) {
				foreach ( $items as $item ) {
					$path = (string) $item['thumbnail_path'];
					if ( ! $visible( $item ) || ! $belongs( $item, $collection_ids ) || '' === $path || ( 'private' !== $item['visibility'] && ! str_starts_with( $path, 'protected-local://' ) ) ) {
						continue;
					}
					$rows[] = $rows_for( $item, (int) $root_id );
				}
			}
			return $rows;
		}
		return null;
	}

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @param mixed  $output Existing result format.
	 * @return mixed Native fixture result.
	 */
	public function get_row( string $query, $output = null ) {
		unset( $output );
		$native_query = $query;
		$query        = preg_replace_callback( "/'(?:[^'\\\\]|\\\\.)*'|`(wp_free_library_collection_relationships|wp_free_library_collections|wp_free_library_items|wp_free_library_shared_access|wp_free_library_terms)`/", static fn( array $parts ): string => $parts[1] ?? $parts[0], $query );
		$available    = $this->begin( 'get_row', $query );
		$this->reads[ array_key_last( $this->reads ) ]['query'] = $native_query;
		if ( ! $available ) {
			return $this->failure_value( $query, null );
		}
		if ( str_contains( $query, 'SELECT name, slug FROM wp_free_library_terms' ) ) {
			return $this->term;
		}
		if ( str_contains( $query, 'SELECT COUNT(DISTINCT item_id)' ) ) {
			return $this->progress_row;
		}
		if ( str_contains( $query, 'COUNT(*) AS saved_count' ) ) {
			return $this->annotation_row;
		}
		if ( str_contains( $query, 'SELECT * FROM wp_free_library_collections WHERE id =' ) ) {
			if ( $this->sharing_missing ) {
				return null;
			}
			++$this->collection_row_calls;
			if ( $this->fail_collection_row_on_call === $this->collection_row_calls ) {
				$this->last_error = 'secret collection hydration SQL detail';
				return null;
			}
			preg_match( '/WHERE id = (\d+)/', $query, $matches );
			return $this->collections[ (int) ( $matches[1] ?? 0 ) ] ?? null;
		}
		if ( str_contains( $query, 'SELECT visibility, sharing_token' ) ) {
			if ( $this->sharing_missing ) {
				return null;
			}
			return (object) array(
				'visibility'    => 'private',
				'sharing_token' => 'share-token',
			);
		}
		return null;
	}

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function get_var( string $query ) {
		$native_query = $query;
		$query        = preg_replace_callback( "/'(?:[^'\\\\]|\\\\.)*'|`(wp_free_library_collection_relationships|wp_free_library_collections|wp_free_library_items|wp_free_library_shared_access|wp_free_library_terms)`/", static fn( array $parts ): string => $parts[1] ?? $parts[0], $query );
		$query        = preg_replace( '/^SELECT 1 AS can_access FROM /', 'SELECT 1 FROM ', $query );
		$available    = $this->begin( 'get_var', $query );
		$this->reads[ array_key_last( $this->reads ) ]['query'] = $native_query;
		if ( ! $available ) {
			return null;
		}
		if ( str_contains( $query, 'SELECT COUNT(*) FROM wp_free_library_collections' ) ) {
			preg_match( '/c\.id IN \(([^)]+)\)/', $query, $matches );
			if ( isset( $matches[1] ) ) {
				$ids = array_map( 'intval', explode( ',', $matches[1] ) );
				return (string) count( array_filter( $ids, fn ( $id ): bool => isset( $this->collections[ (int) $id ] ) ) );
			}
			return (string) count( $this->collections );
		}
		if ( str_contains( $query, 'SELECT 1 FROM wp_free_library_shared_access' ) ) {
			preg_match( '/entity_id = (\d+)/', $query, $matches );
			return in_array( (int) ( $matches[1] ?? 0 ), $this->shared_collection_ids, true ) ? '1' : null;
		}
		if ( str_contains( $query, 'SELECT COUNT(i.id)' ) ) {
			return '0';
		}
		if ( str_contains( $query, 'SELECT id FROM wp_free_library_collections WHERE slug' ) ) {
			return $this->slug_id;
		}
		return null;
	}

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function get_col( string $query ): array {
		$native_query = $query;
		$query        = preg_replace_callback( "/'(?:[^'\\\\]|\\\\.)*'|`(wp_free_library_collection_relationships|wp_free_library_collections|wp_free_library_items|wp_free_library_shared_access|wp_free_library_terms)`/", static fn( array $parts ): string => $parts[1] ?? $parts[0], $query );
		$available    = $this->begin( 'get_col', $query );
		$this->reads[ array_key_last( $this->reads ) ]['query'] = $native_query;
		if ( ! $available ) {
			return array();
		}
		if ( str_contains( $query, 'SELECT entity_id FROM wp_free_library_shared_access' ) ) {
			return $this->shared_collection_ids;
		}
		if ( str_contains( $query, 'SELECT item_id FROM wp_free_library_collection_relationships' ) ) {
			preg_match( '/collection_id = (\\d+)/', $query, $matches );
			return $this->direct_members[ (int) ( $matches[1] ?? 0 ) ] ?? array();
		}
		if ( str_contains( $query, 'SELECT id FROM wp_free_library_collections WHERE parent_id =' ) ) {
			preg_match( '/parent_id = (\d+)/', $query, $matches );
			return $this->descendants[ (int) ( $matches[1] ?? 0 ) ] ?? array();
		}
		return array();
	}

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function query( string $query ): int|false {
		if ( str_starts_with( $query, 'SELECT 1 AS can_access FROM ' ) ) {
			$hit = $this->get_var( $query );
			$this->reads[ array_key_last( $this->reads ) ]['method'] = 'query';
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = empty( $hit ) ? array() : array( (object) array( 'can_access' => '1' ) );
			return count( $this->last_result );
		}
		if ( str_starts_with( $query, 'SELECT DISTINCT c.bp_group_id FROM ' ) ) {
			$ids = $this->get_col( $query );
			$this->reads[ array_key_last( $this->reads ) ]['method'] = 'query';
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = array_map( static fn( $id ): stdClass => (object) array( 'bp_group_id' => $id ), $ids );
			return count( $this->last_result );
		}
		if ( str_starts_with( $query, 'SELECT c.id, c.sharing_token FROM ' ) ) {
			$this->get_var( $query );
			$this->reads[ array_key_last( $this->reads ) ]['method'] = 'query';
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = array();
			return 0;
		}

		$this->last_error = '';
		$this->reads[]    = array(
			'method' => 'query',
			'query'  => $query,
		);
		return 1;
	}

    public function insert(string $table, array $data): int|false {
        $this->last_error = '';
        $this->insert_calls[] = [ 'table' => $table, 'data' => $data ];
        $this->writes[] = [ 'method' => 'insert', 'table' => $table, 'data' => $data ];
        return 1;
    }

    public function update(string $table, array $data, array $where): int|false {
        $this->last_error = '';
        $this->update_calls[] = [ 'table' => $table, 'data' => $data, 'where' => $where ];
        $this->writes[] = [ 'method' => 'update', 'table' => $table, 'data' => $data, 'where' => $where ];
        return 1;
    }

    public function delete(string $table, array $where): int|false {
        $this->writes[] = [ 'method' => 'delete', 'table' => $table, 'where' => $where ];
        return 1;
    }
}

/**
 * Capture actual route registrations without bootstrapping a REST server.
 *
 * @param string $route_namespace Namespace.
 * @param string $route           Route.
 * @param array  $args            Declared route attributes.
 * @return bool
 */
function register_rest_route( string $route_namespace, string $route, array $args ): bool {
	$GLOBALS['collections_read_routes'][ $route_namespace . $route ] = $args;
	return true;
}
function __(string $text, string $domain = ''): string { unset($domain); return $text; }
function get_option(string $name, $default = false) {
	if ( 'free_library_catalogue_visibility' === $name || 'free_library_access_visibility' === $name ) {
		return 'public';
	}
	return $default;
}
function is_wp_error($value): bool { return $value instanceof WP_Error; }
function free_library_is_editor_or_admin(): bool { return (bool) $GLOBALS['collections_read_editor']; }
function free_library_current_user_has_member_access(): bool { return true; }
function get_current_user_id(): int {
    $GLOBALS['collections_read_principal_reads']++;
    return (int) $GLOBALS['collections_read_user_id'];
}
function groups_get_user_groups(int $user_id): array {
    $GLOBALS['collections_read_group_calls']++;
    $GLOBALS['collections_read_group_user_ids'][] = $user_id;
    return [ 'groups' => $GLOBALS['collections_read_groups'] ];
}
function groups_is_user_member(int $user_id, int $group_id): bool {
    $GLOBALS['collections_read_group_events'][] = 'member';
    return in_array( $user_id . ':' . $group_id, $GLOBALS['collections_read_group_members'], true );
}
function groups_is_user_admin(int $user_id, int $group_id): bool {
    $GLOBALS['collections_read_group_events'][] = 'admin';
    return in_array( $user_id . ':' . $group_id, $GLOBALS['collections_read_group_admins'], true );
}
function free_library_get_request_share_token($request): string { return (string) ($request->get_param('share_token') ?? $GLOBALS['collections_read_share_token']); }
function free_library_get_collection_permalink(string $slug): string { return 'https://example.test/collections/' . $slug; }
/**
 * Model only the optional host's current URL, independently of collection policy.
 *
 * @param int $group_id Canonical group identity.
 * @return mixed Configured host result.
 * @throws RuntimeException For the selected host failure.
 */
function iarf_get_group_library_url( int $group_id ): mixed {
	$GLOBALS['collections_navigation_calls'][] = $group_id;
	if ( 'throw' === ( $GLOBALS['collections_navigation_value'] ?? null ) ) {
		throw new RuntimeException( 'Synthetic private navigation failure.' );
	}
	return $GLOBALS['collections_navigation_value'] ?? null;
}
function free_library_user_can_manage_collection($collection): bool { unset($collection); return (bool) $GLOBALS['collections_read_editor']; }
function free_library_user_can_share_collection($collection): bool { unset($collection); return true; }
function free_library_get_thumbnail_image_data($item, string $size, string $sizes): ?array {
    unset($size, $sizes);
    $item_id = (int) ( $item->id ?? 0 );
    $GLOBALS['collections_read_thumbnail_calls'][] = $item_id;
    $source     = null;
    $candidates = (array) ( $GLOBALS['wpdb']->candidate_items ?? array() );
    foreach ( (array) ( $GLOBALS['wpdb']->subcollection_items ?? array() ) as $subcollection_rows ) {
        foreach ( (array) $subcollection_rows as $subcollection_row ) {
            $candidates[] = $subcollection_row;
        }
    }
    foreach ( $candidates as $candidate_row ) {
        if ( is_object( $candidate_row ) && (int) ( $candidate_row->id ?? 0 ) === $item_id && isset( $candidate_row->preview_image_src ) ) {
            $source = (string) $candidate_row->preview_image_src;
            break;
        }
    }
    if ( null === $source ) {
        $source = isset( $item->preview_image_src )
            ? (string) $item->preview_image_src
            : 'https://example.test/thumb/' . $item_id;
    }
    return '' === $source ? null : [ 'src' => $source ];
}
function wp_kses_post(string $value): string { return $value; }
function wp_list_pluck(array $list, string $field): array { return array_map(static fn ($row) => $row->{$field} ?? null, $list); }
function rest_url(string $path): string { return 'https://example.test/wp-json/' . ltrim($path, '/'); }
function get_userdata(int $user_id): object { return (object) [ 'ID' => $user_id, 'display_name' => 'User ' . $user_id ]; }
function get_avatar_url(int $user_id): string { return 'https://example.test/avatar/' . $user_id; }
function is_user_logged_in(): bool { return true; }
function sanitize_text_field($value): string { return (string) $value; }
function wp_unslash($value): string { return (string) $value; }
function free_library_decode_input($value): string { return (string) $value; }
function sanitize_title(string $value): string { return strtolower(str_replace(' ', '-', trim($value))); }
function current_time(string $type): string { unset($type); return '2026-08-21 12:00:00'; }
function free_library_bump_public_cache_version(): string { return 'test-cache'; }
function current_user_can(string $capability): bool { unset($capability); return false; }
function free_library_user_can_manage_group(int $group_id): bool { unset($group_id); return false; }
function free_library_user_can_attach_item_to_collection(int $item_id, int $collection_id, int $user_id, bool $existing): bool { unset($item_id, $collection_id, $user_id, $existing); return true; }

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Finite controller-composition doubles require the native names together.
/** Creation persistence is proved by its owning fixture; this selects hydration. */
final class Free_Library_Collection_Record_Service {
	/** Captured owner invocations.
	 *
	 * @var int
	 */
	public static int $calls = 0;
	/**
	 * Select a checked identity before the actual response read.
	 *
	 * @param array $input Normalized fields.
	 * @param int   $actor_id Current principal.
	 * @return array Selected owner receipt.
	 */
	public static function create( array $input, int $actor_id ): array {
		unset( $input, $actor_id );
		++self::$calls;
		return array( 'id' => 501 );
	}
	/**
	 * Captured metadata owner calls.
	 *
	 * @var int
	 */
	public static int $updates = 0;
	/**
	 * Select an acknowledged metadata commit before exercising actual GET failure.
	 *
	 * @param int   $id Identity.
	 * @param array $patch Patch.
	 * @param int   $actor_id Principal.
	 * @return array
	 */
	public static function update( int $id, array $patch, int $actor_id ): array {
		unset( $patch, $actor_id );
		++self::$updates;
		return array( 'id' => $id );
	}
}
/** Select completed cache follow-up; actual cache proof lives in its fixture. */
final class Free_Library_Public_Cache_Completion {
	/**
	 * Acknowledge the finite selected cache boundary.
	 *
	 * @return bool Completed.
	 */
	public static function complete(): bool {
		return true;
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

function collections_read_assert(bool $condition, string $message): void {
    if ( ! $condition ) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    $GLOBALS['collections_read_assertions']++;
}

function collections_read_error($value, string $message): void {
    collections_read_assert($value instanceof WP_Error, $message . ' returns WP_Error.');
    collections_read_assert('db_error' === $value->get_error_code(), $message . ' uses db_error.');
    collections_read_assert(500 === ($value->get_error_data()['status'] ?? 0), $message . ' returns HTTP 500.');
    collections_read_assert(false === str_contains($value->get_error_message(), 'secret'), $message . ' does not expose database details.');
}

function collections_read_item(int $id, string $kind, int $parent_id = 0, ?int $author_override = null): object {
    $extra_data = [];
    $lms_mode = 0;
    if ( 'linked' === $kind ) {
        $lms_mode = 1;
        $extra_data = [ 'lms_course_id' => 41, 'lms_sync_mode' => 'linked' ];
    } elseif ( 'ambiguous' === $kind ) {
        $lms_mode = 1;
        $extra_data = [ 'lms_course_id' => 41, 'lms_sync_mode' => 'foreign' ];
    } elseif ( 'owned' === $kind ) {
        $lms_mode = 1;
        $extra_data = [ 'lms_course_id' => $id, 'lms_sync_mode' => 'owned' ];
    } elseif ( 'missing_mode' === $kind ) {
        $lms_mode = 1;
        $extra_data = [ 'lms_course_id' => $id ];
    }

    return (object) [
        'id'           => $id,
        'title'        => 'Item ' . $id,
        'status'       => 'publish',
        'date_created' => '2026-08-21 12:00:00',
        'parent_id'    => $parent_id,
        'visibility'   => 'private',
        'access_level' => 'default',
        'author_id'    => null !== $author_override ? $author_override : ( ! empty( $GLOBALS['collections_read_item_access'][ $id ] ) || ! array_key_exists( $id, $GLOBALS['collections_read_item_access'] ) ? 101 : 0 ),
        'lms_mode'     => $lms_mode,
        'extra_data'   => $extra_data,
    ];
}

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-group-adapter.php';
require dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-collections-controller.php';

$policy_source = file_get_contents( dirname(__DIR__) . '/free-library/includes/core/class-free-library-policy-service.php' );
$collection_decision_start = strpos( $policy_source, 'public static function decide_collection_metadata_view(' );
$collection_decision_end = strpos( $policy_source, 'public static function decide_item_index(', $collection_decision_start );
collections_read_assert(
    false !== $collection_decision_start
    && false !== $collection_decision_end
    && false === strpos( substr( $policy_source, $collection_decision_start, $collection_decision_end - $collection_decision_start ), 'groups_is_user_' ),
    'Collection policy delegates group authority through the operation adapter.'
);

$GLOBALS['wpdb'] = new Collections_Read_DB();
$controller = new Free_Library_REST_Collections_Controller();
$controller->register_routes();
$navigation_args = $GLOBALS['collections_read_routes']['free-library/v1/collections/(?P<id>[\d]+)'][0]['args']['navigation_only'] ?? null;
collections_read_assert( is_array( $navigation_args ) && 'boolean' === $navigation_args['type'] && false === $navigation_args['default'], 'Navigation is an opt-in boolean inside the registered single-collection GET arguments.' );
// A successful collection query keeps every dynamic filter prepared, including
// normalized BuddyPress group IDs and the owner/grant visibility arguments.
$response = $controller->get_collections(new Collections_Read_Request([
    'type' => 'book',
    'submitter' => 7,
    'bp_group_id' => 201,
    'include' => [ 23, 17, 0, 23 ],
    'per_page' => 10,
    'page' => 1,
]));
collections_read_assert($response instanceof WP_REST_Response && 200 === $response->get_status(), 'A successful collection query retains its REST response.');
$main_prepare = $GLOBALS['wpdb']->prepared[0] ?? [];
collections_read_assert(
    [ 'book', 7, 201, 23, 17, 101, 101, 201, 203, 10, 0 ] === ($main_prepare['args'] ?? [])
    && str_contains($main_prepare['query'] ?? '', 'c.id IN (%d,%d)')
    && str_contains($main_prepare['query'] ?? '', 'c.bp_group_id IN (%d,%d)'),
    'Collection filters use ordered typed placeholders for include, owner, grant, and normalized group IDs.'
);
collections_read_assert(2 === $GLOBALS['collections_read_group_calls'], 'A collection list reads BuddyPress groups once per policy scope.');
collections_read_assert([ 101, 101 ] === $GLOBALS['collections_read_group_user_ids'], 'Collection list policy scopes pass the raw current user ID to BuddyPress.');
collections_read_assert(
    $response instanceof WP_REST_Response && '2' === $response->get_header( 'X-WP-Total' ) && '1' === $response->get_header( 'X-WP-TotalPages' ),
    'Collection list totals count the include-filtered set with one page at per_page 10.'
);
$GLOBALS['wpdb']->reset();
$all_response = $controller->get_collections(new Collections_Read_Request([ 'per_page' => 2 ]));
collections_read_assert(
    $all_response instanceof WP_REST_Response && '4' === $all_response->get_header( 'X-WP-Total' ) && '2' === $all_response->get_header( 'X-WP-TotalPages' ),
    'Removing the include filter raises the collection total and page count.'
);
$empty_response = $controller->get_collections(new Collections_Read_Request([ 'include' => [ 0 ] ]));
collections_read_assert(
    $empty_response instanceof WP_REST_Response && '0' === $empty_response->get_header( 'X-WP-Total' ) && '0' === $empty_response->get_header( 'X-WP-TotalPages' ),
    'An empty include filter reports zero collection totals.'
);

// The list DTO keeps its compact item shape while optional identity and
// reading-summary projections remain explicitly requested.
$GLOBALS['wpdb']->reset();
$GLOBALS['collections_read_user_id'] = 101;
$owner_projection                    = $GLOBALS['wpdb']->collection( 501, 'Owner Collection', 'private', 101 );
$owner_projection->id                = '501';
$owner_projection->description       = 'Schema-shaped collection description';
$owner_projection->date_created      = '2026-10-01 09:30:00';
$owner_projection->date_modified     = null;
$GLOBALS['wpdb']->collections[501]   = $owner_projection;
$GLOBALS['wpdb']->candidate_items    = array(
	collections_read_item( 901, 'standalone', 0, 101 ),
	collections_read_item( 902, 'standalone', 0, 101 ),
);
$GLOBALS['wpdb']->direct_members     = array( 501 => array( 901, 902 ) );
$GLOBALS['wpdb']->progress_row       = array(
	'progress_count'     => '2',
	'latest_progress_at' => '2026-10-10 10:00:00',
);
$GLOBALS['wpdb']->annotation_row     = array(
	'saved_count'     => '3',
	'bookmark_count'  => '1',
	'highlight_count' => '1',
	'note_count'      => '1',
	'citation_count'  => '0',
	'latest_saved_at' => '2026-10-11 11:00:00',
);
$projection_response                 = $controller->get_collections(
	new Collections_Read_Request(
		array(
			'submitter'               => 101,
			'include'                 => array( '501' ),
			'per_page'                => 100,
			'include_item_ids'        => '1',
			'include_reading_summary' => '1',
		)
	)
);
$projection_rows                     = $projection_response instanceof WP_REST_Response ? $projection_response->get_data() : array();
$projection_dto                      = $projection_rows[0] ?? array();
$projection_id                       = $projection_dto['id'] ?? null;
$canonical_projection_id             = is_int( $projection_id ) && $projection_id > 0;
if ( is_string( $projection_id ) ) {
	$canonical_projection_id = 1 === preg_match( '/^[1-9][0-9]*$/D', $projection_id )
		&& (string) (int) $projection_id === $projection_id;
}
collections_read_assert(
	$projection_response instanceof WP_REST_Response
	&& 200 === $projection_response->get_status()
	&& 1 === count( $projection_rows ),
	'An authenticated owner receives one successful collection list row.'
);
collections_read_assert(
	101 === $GLOBALS['collections_read_user_id']
	&& 101 === $owner_projection->author_id
	&& $canonical_projection_id,
	'The owner list preserves a canonical positive ID when the database row ID is numeric text.'
);
collections_read_assert(
	'Owner Collection' === ( $projection_dto['title'] ?? null )
	&& 'collection-501' === ( $projection_dto['slug'] ?? null )
	&& is_string( $projection_dto['description'] ?? null )
	&& 'https://example.test/collections/collection-501' === ( $projection_dto['permalink'] ?? null ),
	'The selected list DTO retains its canonical string metadata and permalink.'
);
collections_read_assert(
	'private' === ( $projection_dto['visibility'] ?? null )
	&& 'items' === ( $projection_dto['display_mode'] ?? null )
	&& '2026-10-01 09:30:00' === ( $projection_dto['date_created'] ?? null )
	&& array_key_exists( 'date_modified', $projection_dto )
	&& null === $projection_dto['date_modified'],
	'The list DTO preserves its enum metadata and raw nullable date fields.'
);
$projection_item_ids       = $projection_dto['item_ids'] ?? null;
$projection_item_ids_valid = is_array( $projection_item_ids );
$projection_item_id_set    = is_array( $projection_item_ids ) ? $projection_item_ids : array();
sort( $projection_item_id_set );
if ( is_array( $projection_item_ids ) ) {
	foreach ( $projection_item_ids as $projection_item_id ) {
		if ( ! is_int( $projection_item_id ) || $projection_item_id <= 0 ) {
			$projection_item_ids_valid = false;
			break;
		}
	}
	$projection_item_ids_valid = $projection_item_ids_valid
		&& count( $projection_item_ids ) === count( array_unique( $projection_item_ids ) );
}
collections_read_assert(
	is_int( $projection_dto['item_count'] ?? null )
	&& 2 === $projection_dto['item_count']
	&& array( 901, 902 ) === $projection_item_id_set
	&& $projection_item_ids_valid
	&& array() === ( $projection_dto['items'] ?? null ),
	'The owner list reports a native item count, unique native item IDs, and a suppressed items list.'
);
$projection_summary           = $projection_dto['reading_summary'] ?? null;
$projection_annotation_counts = is_array( $projection_summary )
	? ( $projection_summary['annotation_counts'] ?? null )
	: null;
$required_annotation_counts   = array( 'bookmark', 'highlight', 'note', 'citation' );
$actual_annotation_counts     = is_array( $projection_annotation_counts )
	? array_keys( $projection_annotation_counts )
	: array();
sort( $required_annotation_counts );
sort( $actual_annotation_counts );
$annotation_counts_valid = $required_annotation_counts === $actual_annotation_counts;
if ( is_array( $projection_annotation_counts ) ) {
	foreach ( $projection_annotation_counts as $annotation_count ) {
		if ( ! is_int( $annotation_count ) || $annotation_count < 0 ) {
			$annotation_counts_valid = false;
			break;
		}
	}
}
collections_read_assert(
	is_array( $projection_summary )
	&& is_int( $projection_summary['progress_count'] ?? null )
	&& $projection_summary['progress_count'] >= 0
	&& is_int( $projection_summary['saved_count'] ?? null )
	&& $projection_summary['saved_count'] >= 0
	&& $annotation_counts_valid
	&& is_string( $projection_summary['latest_activity_at'] ?? null ),
	'The actual PHP summary DTO has native nonnegative counts, all annotation categories, and a string activity timestamp.'
);
$projection_json        = json_encode( $projection_dto ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Standalone fixture checks the JSON wire shape without a WordPress bootstrap.
$projection_json_object = is_string( $projection_json ) ? json_decode( $projection_json ) : null;
collections_read_assert(
	is_array( $projection_summary )
	&& is_object( $projection_json_object )
	&& isset( $projection_json_object->reading_summary )
	&& is_object( $projection_json_object->reading_summary )
	&& isset( $projection_json_object->reading_summary->annotation_counts )
	&& is_object( $projection_json_object->reading_summary->annotation_counts ),
	'The associative PHP summary serializes as the expected JSON object shape.'
);
$default_projection_response = $controller->get_collections(
	new Collections_Read_Request(
		array(
			'submitter' => 101,
			'include'   => array( '501' ),
			'per_page'  => 100,
		)
	)
);
$default_projection_rows     = $default_projection_response instanceof WP_REST_Response
	? $default_projection_response->get_data()
	: array();
$default_projection_dto      = $default_projection_rows[0] ?? array();
collections_read_assert(
	$default_projection_response instanceof WP_REST_Response
	&& 200 === $default_projection_response->get_status()
	&& 1 === count( $default_projection_rows )
	&& is_int( $default_projection_dto['item_count'] ?? null )
	&& array() === ( $default_projection_dto['items'] ?? null )
	&& ! array_key_exists( 'item_ids', $default_projection_dto )
	&& ! array_key_exists( 'reading_summary', $default_projection_dto ),
	'The same owner list omits both optional projections when their flags are absent.'
);
collections_read_assert(
	array() === $GLOBALS['wpdb']->writes
	&& 'private' === $GLOBALS['wpdb']->collections[17]->visibility
	&& 'public' === $GLOBALS['wpdb']->collections[100]->visibility,
	'The list DTO reads preserve the existing private/public collection controls and perform no writes.'
);

// Collection metadata.view preserves the established detail order: editor,
// public, owner, exact token, direct grant, then BuddyPress member/admin.
$GLOBALS['wpdb']->reset();
$GLOBALS['collections_read_user_id'] = 4;
$owner_response = $controller->get_collection(new Collections_Read_Request([ 'id' => 17 ]));
collections_read_assert($owner_response instanceof WP_REST_Response && 200 === $owner_response->get_status(), 'A collection owner can view a private collection.');
$GLOBALS['collections_read_user_id'] = 0;
$GLOBALS['wpdb']->reset();
$public_response = $controller->get_collection(new Collections_Read_Request([ 'id' => 100 ]));
collections_read_assert($public_response instanceof WP_REST_Response && 200 === $public_response->get_status(), 'An anonymous principal can view a public collection.');
$GLOBALS['collections_read_user_id'] = 101;
$GLOBALS['wpdb']->reset();
$token_mismatch = $controller->get_collection(new Collections_Read_Request([ 'id' => 17, 'share_token' => 'wrong-token' ]));
collections_read_assert($token_mismatch instanceof WP_Error && 'rest_forbidden' === $token_mismatch->get_error_code(), 'A mismatched collection token remains denied.');
$GLOBALS['wpdb']->reset();
$token_match = $controller->get_collection(new Collections_Read_Request([ 'id' => 17, 'share_token' => 'token-17' ]));
collections_read_assert($token_match instanceof WP_REST_Response && 200 === $token_match->get_status(), 'An exact collection token grants metadata view.');
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->shared_collection_ids = [ 17 ];
$grant_response = $controller->get_collection(new Collections_Read_Request([ 'id' => 17 ]));
collections_read_assert($grant_response instanceof WP_REST_Response && 200 === $grant_response->get_status(), 'A direct collection grant grants metadata view.');
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->collections[17]->bp_group_id = 201;
$GLOBALS['collections_read_group_events'] = [];
$GLOBALS['collections_read_group_members'] = [ '101:201' ];
$group_member_response = $controller->get_collection(new Collections_Read_Request([ 'id' => 17 ]));
collections_read_assert($group_member_response instanceof WP_REST_Response && 200 === $group_member_response->get_status(), 'A BuddyPress group member can view a collection.');
collections_read_assert([ 'admin', 'member' ] === $GLOBALS['collections_read_group_events'], 'Collection group read checks admin before member without short-circuiting member.');
$GLOBALS['collections_read_group_members'] = [];
$GLOBALS['collections_read_group_admins'] = [ '101:201' ];
$GLOBALS['collections_read_group_events'] = [];
$group_admin_response = $controller->get_collection(new Collections_Read_Request([ 'id' => 17 ]));
collections_read_assert($group_admin_response instanceof WP_REST_Response && 200 === $group_admin_response->get_status(), 'A BuddyPress group admin can view a collection.');
collections_read_assert([ 'admin', 'member' ] === $GLOBALS['collections_read_group_events'], 'Collection group admin access still evaluates membership.');
$GLOBALS['collections_read_group_admins'] = [];
$moderator_response = $controller->get_collection(new Collections_Read_Request([ 'id' => 17 ]));
collections_read_assert($moderator_response instanceof WP_Error && 'rest_forbidden' === $moderator_response->get_error_code(), 'A non-member/non-admin moderator remains denied.');
$GLOBALS['wpdb']->collections[17]->bp_group_id = 0;
$GLOBALS['collections_read_user_id']           = 0;
$GLOBALS['wpdb']->reset();
$anonymous_editor_response = $controller->get_collection( new Collections_Read_Request( array( 'id' => 17 ) ) );
collections_read_assert( $anonymous_editor_response instanceof WP_Error && 'rest_forbidden' === $anonymous_editor_response->get_error_code(), 'An anonymous principal remains denied for a private collection.' );
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->shared_collection_ids = array( 17 );
$anonymous_grant_response               = $controller->get_collection( new Collections_Read_Request( array( 'id' => 17 ) ) );
collections_read_assert( $anonymous_grant_response instanceof WP_Error && 'rest_forbidden' === $anonymous_grant_response->get_error_code() && 403 === $anonymous_grant_response->get_error_data()['status'], 'An anonymous principal cannot use a named collection grant.' );
collections_read_assert( array() === array_filter( $GLOBALS['wpdb']->reads, static fn( array $read ): bool => str_contains( $read['query'], 'shared_access' ) ), 'Anonymous metadata admission never reads named collection grants.' );
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->failures = array( 'SELECT 1 FROM wp_free_library_shared_access' => 'secret anonymous grant SQL detail' );
$anonymous_grant_failure   = $controller->get_collection( new Collections_Read_Request( array( 'id' => 17 ) ) );
collections_read_assert( $anonymous_grant_failure instanceof WP_Error && 'rest_forbidden' === $anonymous_grant_failure->get_error_code() && 403 === $anonymous_grant_failure->get_error_data()['status'], 'An armed unused anonymous grant query cannot replace clean denial with a database failure.' );
collections_read_assert( array() === array_filter( $GLOBALS['wpdb']->reads, static fn( array $read ): bool => str_contains( $read['query'], 'shared_access' ) ), 'An armed anonymous named-grant query remains unvisited.' );

// String-zero tokens remain non-authorizing; account identity zero never owns private rows.
$GLOBALS['collections_read_user_id'] = 101;
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->collections[17]->sharing_token = '0';
$zero_token_response                             = $controller->get_collection(
	new Collections_Read_Request(
		array(
			'id'          => 17,
			'share_token' => '0',
		)
	)
);
collections_read_assert( $zero_token_response instanceof WP_Error && 'rest_forbidden' === $zero_token_response->get_error_code(), 'A falsey string collection token remains non-authorizing.' );
$GLOBALS['collections_read_user_id'] = 0;
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->collections[17]->author_id = 0;
$anonymous_orphan_response                   = $controller->get_collection( new Collections_Read_Request( array( 'id' => 17 ) ) );
collections_read_assert( $anonymous_orphan_response instanceof WP_Error && 'rest_forbidden' === $anonymous_orphan_response->get_error_code() && 403 === $anonymous_orphan_response->get_error_data()['status'], 'An anonymous principal cannot own an orphaned author-id-zero collection.' );

$can_view_collection                 = new ReflectionMethod( $controller, 'can_view_collection' );
$private_child                       = $GLOBALS['wpdb']->collection( 201, 'Private child', 'private', 4, 100 );
$private_child->sharing_token        = '0';
$GLOBALS['collections_read_user_id'] = 101;
$GLOBALS['wpdb']->reset();
collections_read_assert( false === $can_view_collection->invoke( $controller, $private_child, '0' ), 'The child-visibility path also rejects a falsey string token.' );
$private_child->author_id            = 0;
$GLOBALS['collections_read_user_id'] = 0;
collections_read_assert( false === $can_view_collection->invoke( $controller, $private_child, '' ), 'The child-visibility path also denies anonymous ownership of author-id-zero rows.' );
$GLOBALS['collections_read_user_id'] = 101;
$GLOBALS['collections_read_editor'] = true;
$GLOBALS['wpdb']->reset();
$editor_response = $controller->get_collection(new Collections_Read_Request([ 'id' => 17 ]));
collections_read_assert($editor_response instanceof WP_REST_Response && 200 === $editor_response->get_status(), 'An editor can view a private collection without a grant.');
$GLOBALS['collections_read_editor'] = false;

// The redacted decision and request-local scope cannot leak credentials or
// policy SQL through the common export/debug paths.
$GLOBALS['collections_read_principal_reads'] = 0;
$decision = Free_Library_Policy_Service::decide_collection_metadata_view(
    $GLOBALS['wpdb']->collections[17],
    'secret-collection-token'
);
collections_read_assert( 1 === $GLOBALS['collections_read_principal_reads'], 'Collection policy reads the current principal exactly once when no explicit context is supplied.' );
collections_read_assert(
    [ 'schema_version', 'allowed', 'operation', 'subject', 'principal', 'factors', 'reason', 'credential', 'cache', 'authority' ] === array_keys( $decision )
    && 'collection' === ( $decision['subject']['kind'] ?? '' )
    && 'metadata.view' === ( $decision['operation'] ?? '' )
    && ! str_contains( json_encode( $decision ), 'secret-collection-token' )
    && ! str_contains( serialize( $decision ), 'secret-collection-token' ),
    'Collection policy decisions use the stable redacted schema without credentials.'
);
$scope = Free_Library_Policy_Service::begin_collection_discovery();
collections_read_assert(
    ! str_contains( json_encode( $scope ), 'wp_free_library' )
    && ! str_contains( print_r( $scope, true ), 'wp_free_library' )
    && ! str_contains( var_export( $scope, true ), 'wp_free_library' ),
    'Collection discovery scopes do not export raw SQL.'
);
try {
    serialize( $scope );
    collections_read_assert( false, 'Collection discovery scopes reject serialization.' );
} catch ( LogicException $exception ) {
    collections_read_assert( true, 'Collection discovery scopes reject serialization.' );
}

// Restore the neutral harness principal before the enrichment characterization.
$GLOBALS['collections_read_user_id'] = 101;
$GLOBALS['collections_read_group_members'] = [];
$GLOBALS['collections_read_group_admins'] = [];
$GLOBALS['wpdb']->reset();

// Enrichment reads preserve successful absence while rejecting a failed term
// lookup before a collection DTO can be assembled.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->collections[100]->term_id = 8;
$GLOBALS['wpdb']->term = (object) [ 'name' => 'Book', 'slug' => 'book' ];
$term_response = $controller->get_collection(new Collections_Read_Request([ 'id' => 100 ]));
collections_read_assert(
    $term_response instanceof WP_REST_Response
    && [ 'name' => 'Book', 'slug' => 'book' ] === ( $term_response->get_data()['type'] ?? null ),
    'A successful term enrichment populates the collection type.'
);
$GLOBALS['wpdb']->term = null;
$term_absent_response = $controller->get_collection(new Collections_Read_Request([ 'id' => 100 ]));
collections_read_assert(
    $term_absent_response instanceof WP_REST_Response
    && array_key_exists( 'type', $term_absent_response->get_data() )
    && null === $term_absent_response->get_data()['type'],
    'A successful absent term preserves the null type semantics.'
);
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->collections[100]->term_id = 8;
$GLOBALS['wpdb']->failures = [ 'SELECT name, slug FROM wp_free_library_terms' => 'secret term SQL detail' ];
$term_failure = $controller->get_collection(new Collections_Read_Request([ 'id' => 100 ]));
collections_read_error($term_failure, 'Collection term enrichment database failure');

// Empty candidate results remain a successful empty collection, while a
// plausible partial result accompanied by last_error cannot escape as a DTO.
$GLOBALS['wpdb']->reset();
$empty_candidates = $controller->get_collection(new Collections_Read_Request([
    'id' => 100,
    'include_item_ids' => 1,
    'include_reading_summary' => 1,
]));
collections_read_assert(
    $empty_candidates instanceof WP_REST_Response
    && 0 === (int) ( $empty_candidates->get_data()['item_count'] ?? -1 )
    && [] === ( $empty_candidates->get_data()['item_ids'] ?? null )
    && [] === ( $empty_candidates->get_data()['items'] ?? null ),
    'A successful empty candidate query preserves count, IDs, and item-list empties.'
);
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->candidate_items = [ collections_read_item( 611, 'standalone' ) ];
$GLOBALS['wpdb']->failure_rows = [ 'SELECT DISTINCT i.*' => [ collections_read_item( 612, 'standalone' ) ] ];
$GLOBALS['wpdb']->failures = [ 'SELECT DISTINCT i.*' => 'secret candidate SQL detail' ];
$candidate_failure = $controller->get_collection(new Collections_Read_Request([
    'id' => 100,
    'include_item_ids' => 1,
    'include_reading_summary' => 1,
]));
collections_read_error($candidate_failure, 'Collection candidate enrichment database failure');

// The direct-membership lookup backing token scope fails closed like every
// other collection read.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->failures = [ 'SELECT item_id FROM' => 'secret direct membership SQL detail' ];
collections_read_error($controller->get_collection(new Collections_Read_Request([ 'id' => 100, 'share_token' => 'token-100' ])), 'Collection direct-membership database failure');

// Candidate visibility drives every downstream aggregate from the same ordered
// visible ID set, and generated collection IDs are normalized to positive ints.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->descendants[100] = [ 202, 0, 202, -9, 203 ];
$GLOBALS['collections_read_item_access'] = [ 621 => true, 622 => false ];
$GLOBALS['wpdb']->candidate_items = [
    collections_read_item( 621, 'standalone' ),
    collections_read_item( 622, 'standalone' ),
    collections_read_item( 0, 'standalone' ),
    collections_read_item( -9, 'standalone' ),
];
$GLOBALS['wpdb']->progress_row = [
    'progress_count' => 1,
    'latest_progress_at' => '2026-08-21 10:00:00',
];
$GLOBALS['wpdb']->annotation_row = [
    'saved_count' => 2,
    'bookmark_count' => 1,
    'highlight_count' => 1,
    'note_count' => 0,
    'citation_count' => 0,
    'latest_saved_at' => '2026-08-21 11:00:00',
];
$visible_response = $controller->get_collection(new Collections_Read_Request([
    'id' => 100,
    'include_item_ids' => 1,
    'include_reading_summary' => 1,
]));
collections_read_assert($visible_response instanceof WP_REST_Response, 'Visible candidate enrichment returns successfully.');
$visible_data = $visible_response->get_data();
collections_read_assert(
    [ 621 ] === ( $visible_data['item_ids'] ?? [] )
    && [ 621 ] === array_column( $visible_data['items'] ?? [], 'id' )
    && 1 === (int) ( $visible_data['item_count'] ?? -1 ),
    'Denied candidates do not escape into collection IDs, items, or counts.'
);
$candidate_prepare = array_values( array_filter(
    $GLOBALS['wpdb']->prepared,
    static function ( array $entry ): bool {
        return str_contains( $entry['query'], 'SELECT DISTINCT i.*' );
    }
) )[0] ?? [];
collections_read_assert(
    [ 100, 202, 203 ] === ( $candidate_prepare['args'] ?? [] ),
    'Root and descendant candidate arguments are normalized and preserve order.'
);
collections_read_assert(
    str_contains( $candidate_prepare['query'] ?? '', 'i.parent_id = 0' ),
    'Collection item discovery keeps the ordinary catalogue top-level-work predicate.'
);

$aggregate_prepares = array_values( array_filter(
    $GLOBALS['wpdb']->prepared,
    static function ( array $entry ): bool {
        return str_contains( $entry['query'], 'reading_progress' )
            || str_contains( $entry['query'], 'reading_annotations' );
    }
) );
collections_read_assert(
    2 === count( $aggregate_prepares )
    && [ 101, 621 ] === ( $aggregate_prepares[0]['args'] ?? [] )
    && [ 101, 621 ] === ( $aggregate_prepares[1]['args'] ?? [] ),
    'Progress and annotation aggregates use the current user followed only by visible IDs.'
);

// Collection pages mirror ordinary catalogue structure: a nested resource may
// remain attached to the same collection for parent/detail use, but it must not
// appear beside its top-level parent in collection IDs, lists, or counts.
$GLOBALS['wpdb']->reset();
$GLOBALS['collections_read_item_access'] = [ 623 => true, 624 => true ];
$GLOBALS['wpdb']->candidate_items = [
    collections_read_item( 623, 'standalone' ),
    collections_read_item( 624, 'standalone', 623 ),
];
$structural_response = $controller->get_collection(new Collections_Read_Request([
    'id'               => 100,
    'include_item_ids' => 1,
]));
collections_read_assert($structural_response instanceof WP_REST_Response, 'Top-level collection structural filtering returns successfully.');
$structural_data = $structural_response->get_data();
collections_read_assert(
    [ 623 ] === ( $structural_data['item_ids'] ?? [] )
    && [ 623 ] === array_column( $structural_data['items'] ?? [], 'id' )
    && 1 === (int) ( $structural_data['item_count'] ?? -1 ),
    'Nested collection resources do not appear beside their top-level parent.'
);

// Aggregate failures fail closed at their own stage: progress failure prevents
// annotation access, while annotation failure rejects partial summary data.
$GLOBALS['wpdb']->reset();
$GLOBALS['collections_read_item_access'] = [ 631 => true ];
$GLOBALS['wpdb']->candidate_items = [ collections_read_item( 631, 'standalone' ) ];
$GLOBALS['wpdb']->progress_row = [ 'progress_count' => 1, 'latest_progress_at' => '2026-08-21 10:00:00' ];
$GLOBALS['wpdb']->failure_rows = [
    'SELECT COUNT(DISTINCT item_id)' => [ 'progress_count' => 1, 'latest_progress_at' => '2026-08-21 10:00:00' ],
];
$GLOBALS['wpdb']->failures = [ 'SELECT COUNT(DISTINCT item_id)' => 'secret progress SQL detail' ];
$progress_failure = $controller->get_collection(new Collections_Read_Request([
    'id' => 100,
    'include_reading_summary' => 1,
]));
collections_read_error($progress_failure, 'Collection progress aggregate database failure');
collections_read_assert(
    [] === array_filter(
        $GLOBALS['wpdb']->reads,
        static function ( array $read ): bool {
            return str_contains( $read['query'], 'reading_annotations' );
        }
    ),
    'Progress failure stops the annotation aggregate.'
);
$GLOBALS['wpdb']->reset();
$GLOBALS['collections_read_item_access'] = [ 632 => true ];
$GLOBALS['wpdb']->candidate_items = [ collections_read_item( 632, 'standalone' ) ];
$GLOBALS['wpdb']->progress_row = [ 'progress_count' => 1, 'latest_progress_at' => '2026-08-21 10:00:00' ];
$GLOBALS['wpdb']->failure_rows = [
    'COUNT(*) AS saved_count' => [
        'saved_count' => 4,
        'bookmark_count' => 2,
        'highlight_count' => 1,
        'note_count' => 1,
        'citation_count' => 0,
        'latest_saved_at' => '2026-08-21 11:00:00',
    ],
];
$GLOBALS['wpdb']->failures = [ 'COUNT(*) AS saved_count' => 'secret annotation SQL detail' ];
$annotation_failure = $controller->get_collection(new Collections_Read_Request([
    'id' => 100,
    'include_reading_summary' => 1,
]));
collections_read_error($annotation_failure, 'Collection annotation aggregate database failure');

// Main list failures must not become an empty successful response or a partial list.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->failures = [ 'SELECT c.* FROM' => 'secret collections SQL detail' ];
$failure = $controller->get_collections(new Collections_Read_Request([ 'per_page' => 10 ]));
collections_read_error($failure, 'Collection list database failure');
collections_read_assert([] === $GLOBALS['wpdb']->writes, 'Collection list read failures perform no writes.');

// A failed primary row is distinct from a genuine missing collection.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->failures = [ 'SELECT * FROM wp_free_library_collections WHERE id' => 'secret collection SQL detail' ];
collections_read_error($controller->get_collection(new Collections_Read_Request([ 'id' => 17 ])), 'Collection row database failure');
$GLOBALS['wpdb']->reset();
$missing = $controller->get_collection(new Collections_Read_Request([ 'id' => 404 ]));
collections_read_assert($missing instanceof WP_Error && 'rest_collection_not_found' === $missing->get_error_code() && 404 === ($missing->get_error_data()['status'] ?? 0), 'A successful absent collection remains a 404.');

// Direct-grant authorization failures fail closed before response formatting.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->collections[17]->bp_group_id = 201;
$GLOBALS['collections_read_group_events'] = [];
$GLOBALS['wpdb']->failures = [ 'SELECT 1 FROM wp_free_library_shared_access' => 'secret grant SQL detail' ];
collections_read_error($controller->get_collection(new Collections_Read_Request([ 'id' => 17 ])), 'Collection grant database failure');
collections_read_assert( [] === $GLOBALS['collections_read_group_events'], 'A direct-grant database failure prevents collection group authority calls.');
$GLOBALS['wpdb']->collections[17]->bp_group_id = 0;

// Hierarchy and child visibility failures propagate through the real response path.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->failures = [ 'SELECT id FROM wp_free_library_collections WHERE parent_id' => 'secret hierarchy SQL detail' ];
collections_read_error($controller->get_collection(new Collections_Read_Request([ 'id' => 100 ])), 'Collection descendant database failure');

$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->subcollections_mode = true;
$GLOBALS['wpdb']->collections[100] = $GLOBALS['wpdb']->collection(100, 'Public with children', 'public', 7, 0, 'subcollections');
$GLOBALS['wpdb']->failures = [ 'SELECT 1 FROM wp_free_library_shared_access' => 'secret child authorization SQL detail' ];
collections_read_error($controller->get_collection(new Collections_Read_Request([ 'id' => 100 ])), 'Subcollection authorization database failure');
collections_read_assert([] === $GLOBALS['wpdb']->writes, 'Hierarchy and authorization read failures perform no writes.');

// Slug lookup preserves 500, 404, and successful delegation separately.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->failures = [ 'SELECT id FROM wp_free_library_collections WHERE slug' => 'secret slug SQL detail' ];
collections_read_error($controller->get_collection_by_slug(new Collections_Read_Request([ 'slug' => 'broken' ])), 'Collection slug database failure');
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->slug_id = null;
$slug_missing = $controller->get_collection_by_slug(new Collections_Read_Request([ 'slug' => 'missing' ]));
collections_read_assert($slug_missing instanceof WP_Error && 'rest_collection_not_found' === $slug_missing->get_error_code() && 404 === ($slug_missing->get_error_data()['status'] ?? 0), 'A successful missing slug remains a 404.');
$GLOBALS['wpdb']->reset();
$slug_response = $controller->get_collection_by_slug(new Collections_Read_Request([ 'slug' => 'collection-100' ]));
collections_read_assert($slug_response instanceof WP_REST_Response && 200 === $slug_response->get_status(), 'A successful slug lookup delegates to the ID response.');
collections_read_assert(100 === ($slug_response->get_data()['id'] ?? 0), 'Slug delegation preserves the collection DTO.');

// A successful write remains committed when its follow-up hydration fails, but
// the read error must be returned before status/message mutation can mislead the caller.
$GLOBALS['collections_read_editor'] = true;
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->slug_id                     = null;
$GLOBALS['wpdb']->fail_collection_row_on_call = 1;
$create_response                              = $controller->create_collection(
	new WP_REST_Request(
		'POST',
		'/collections',
		array(
			'title'      => 'Created collection',
			'visibility' => 'public',
		)
	)
);
collections_read_assert( $create_response instanceof WP_Error && 'collection_creation_committed_read_failed' === $create_response->get_error_code() && 500 === ( $create_response->get_error_data()['status'] ?? 0 ), 'Create reports the failed committed response read.' );
collections_read_assert( true === ( $create_response->get_error_data()['creation_committed'] ?? null ) && 501 === ( $create_response->get_error_data()['id'] ?? null ), 'Create retains its confirmed identity after hydration failure.' );
collections_read_assert( 1 === Free_Library_Collection_Record_Service::$calls && array() === $GLOBALS['wpdb']->insert_calls, 'Create delegates persistence once and performs no controller insert.' );

$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->fail_collection_row_on_call = 1;
$update_response = $controller->update_collection(new Collections_Read_Request([
    'id' => 17,
    'title' => 'Updated collection',
]));
collections_read_assert( $update_response instanceof WP_Error && 500 === ( $update_response->get_error_data()['status'] ?? null ), 'A failed post-commit GET is an explicit update follow-up failure.' );
collections_read_assert( 1 === Free_Library_Collection_Record_Service::$updates && array() === $GLOBALS['wpdb']->update_calls, 'Update delegates persistence once before actual hydration fails.' );
collections_read_assert( 'collection_update_committed_read_failed' === $update_response->get_error_code() && true === ( $update_response->get_error_data()['update_committed'] ?? null ) && 17 === ( $update_response->get_error_data()['id'] ?? null ), 'Failed GET preserves the checked update receipt.' );
$GLOBALS['collections_read_editor'] = false;

// Shared-with-me distinguishes a failed grant list from a successful empty list.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->failures = [ 'SELECT entity_id FROM wp_free_library_shared_access' => 'secret shared-list SQL detail' ];
collections_read_error($controller->get_shared_with_me(new Collections_Read_Request()), 'Shared-with-me database failure');
$GLOBALS['wpdb']->reset();
$empty_shared = $controller->get_shared_with_me(new Collections_Read_Request());
collections_read_assert($empty_shared instanceof WP_REST_Response && 200 === $empty_shared->get_status() && [] === $empty_shared->get_data(), 'A successful empty shared-with-me query remains HTTP 200 with an empty list.');
collections_read_assert(1 === count($GLOBALS['wpdb']->reads), 'An empty shared-with-me result does not run a broad collection query.');

// Sharing metadata reads preserve absent 404s and fail closed for either query.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->failures = array( 'SELECT * FROM wp_free_library_collections' => 'secret sharing row SQL detail' );
collections_read_error($controller->get_collection_sharing(new Collections_Read_Request([ 'id' => 100 ])), 'Sharing collection row database failure');
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->sharing_missing = true;
$sharing_missing = $controller->get_collection_sharing(new Collections_Read_Request([ 'id' => 100 ]));
collections_read_assert($sharing_missing instanceof WP_Error && 'not_found' === $sharing_missing->get_error_code() && 404 === ($sharing_missing->get_error_data()['status'] ?? 0), 'A successful missing sharing target remains a 404.');
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->failures = [ 'SELECT user_id FROM wp_free_library_shared_access' => 'secret shared users SQL detail' ];
collections_read_error($controller->get_collection_sharing(new Collections_Read_Request([ 'id' => 100 ])), 'Sharing users database failure');
$GLOBALS['wpdb']->reset();
$sharing = $controller->get_collection_sharing(new Collections_Read_Request([ 'id' => 100 ]));
collections_read_assert($sharing instanceof WP_REST_Response && 200 === $sharing->get_status(), 'A successful sharing metadata read preserves HTTP 200.');
collections_read_assert([ 12, 13 ] === array_column($sharing->get_data()['shared_users'] ?? [], 'id'), 'Sharing metadata preserves exact shared users.');

// Collection tokens remain scoped credentials for ordinary Library records,
// but they cannot bypass LMS authority, make malformed projections visible,
// or expose another author's private works. The token only reveals private
// items owned by the same author as the private, non-group-bound collection.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->collections[100]->visibility = 'private';
$GLOBALS['collections_read_item_access'] = [
    701 => false,
    702 => false,
    703 => true,
    704 => true,
    705 => false,
    706 => true,
    707 => false,
    708 => false,
    709 => false,
];
$GLOBALS['collections_read_lms_access'] = [ 704 => true, 705 => false, 706 => true, 707 => false ];
$GLOBALS['wpdb']->candidate_items = [
    collections_read_item( 701, 'standalone', 0, 7 ),
    collections_read_item( 702, 'linked', 0, 7 ),
    collections_read_item( 703, 'ambiguous' ),
    collections_read_item( 704, 'owned' ),
    collections_read_item( 705, 'owned' ),
    collections_read_item( 706, 'missing_mode' ),
    collections_read_item( 707, 'missing_mode' ),
    // Foreign-owner private work: never revealed by this collection's token.
    collections_read_item( 708, 'standalone', 0, 9 ),
    // Same-owner private work held only by a descendant: the parent token
    // does not reveal it, since token scope is direct membership only.
    collections_read_item( 709, 'standalone', 0, 7 ),
];
// Item 709 arrives through the descendant-flattened candidate set but is
// not a direct member of collection 100.
$GLOBALS['wpdb']->direct_members = [ 100 => [ 701, 702, 703, 704, 705, 706, 707, 708 ] ];
$GLOBALS['collections_read_lms_calls'] = [];
$token_response = $controller->get_collection(new Collections_Read_Request([
    'id'             => 100,
    'share_token'    => 'token-100',
    'include_item_ids' => 1,
]));
collections_read_assert($token_response instanceof WP_REST_Response && 200 === $token_response->get_status(), 'A collection share token still returns the collection.');
$token_data = $token_response->get_data();
collections_read_assert(
    [ 701, 702, 704 ] === ( $token_data['item_ids'] ?? [] )
    && 3 === (int) ( $token_data['item_count'] ?? -1 )
    && [ 701, 702, 704 ] === array_column( $token_data['items'] ?? [], 'id' ),
    'A matching collection token includes same-owner direct-member standalone/linked items while excluding foreign-owner works and descendant-only members, but root IDs, items, and count agree after LMS filtering.'
);
collections_read_assert(
    [
        [ 704, 'overview', 101 ],
        [ 705, 'overview', 101 ],
    ] === $GLOBALS['collections_read_lms_calls'],
    'A collection token still defers explicit owned rows to the LMS authority while ambiguous projections fail closed before it.'
);

// Without a collection token every projection kind follows the existing item
// access decision; the token must not become an alternate authorization path.
$GLOBALS['collections_read_lms_calls'] = [];
$GLOBALS['wpdb']->collections[100]->visibility = 'public';
$no_token_response = $controller->get_collection(new Collections_Read_Request([
    'id'               => 100,
    'include_item_ids' => 1,
]));
collections_read_assert($no_token_response instanceof WP_REST_Response, 'A collection without a share token still returns successfully.');
$no_token_data = $no_token_response->get_data();
collections_read_assert(
    [ 704 ] === ( $no_token_data['item_ids'] ?? [] )
    && 1 === (int) ( $no_token_data['item_count'] ?? -1 ),
    'Without a collection token, all item kinds defer to the existing access decision and ambiguous projections remain excluded.'
);
collections_read_assert(
    [
        [ 704, 'overview', 101 ],
        [ 705, 'overview', 101 ],
    ] === $GLOBALS['collections_read_lms_calls'],
    'The no-token path retains canonical private-item checks and LMS authority, while ambiguous rows fail closed.'
);

// Collection previews reuse the already visible self+descendant candidate
// rows, deduplicate responsive sources, and preserve the first-image aliases.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->descendants[100] = [ 200 ];
$GLOBALS['collections_read_item_access'] = [ 711 => false ];
$GLOBALS['collections_read_thumbnail_calls'] = [];
$preview_items = [
    collections_read_item( 711, 'standalone' ),
    collections_read_item( 712, 'standalone' ),
    collections_read_item( 713, 'standalone' ),
    collections_read_item( 714, 'standalone' ),
    collections_read_item( 715, 'standalone' ),
    collections_read_item( 716, 'standalone' ),
    collections_read_item( 717, 'standalone' ),
    collections_read_item( 718, 'standalone', 712 ),
];
// The first two allowed works share one responsive source. Item 717 is the
// fifth unique image, and item 718 is a nested resource, not a catalogue work.
$preview_items[1]->preview_image_src = 'https://example.test/thumb/shared';
$preview_items[2]->preview_image_src = 'https://example.test/thumb/shared';
$preview_items[3]->preview_image_src = 'https://example.test/thumb/714';
$preview_items[4]->preview_image_src = 'https://example.test/thumb/715';
$preview_items[5]->preview_image_src = 'https://example.test/thumb/716';
$preview_items[6]->preview_image_src = 'https://example.test/thumb/717';
$preview_items[7]->preview_image_src = 'https://example.test/thumb/718';
$GLOBALS['wpdb']->candidate_items = $preview_items;
$thumbnail_response = $controller->get_collection(new Collections_Read_Request([ 'id' => 100 ]));
$thumbnail_data = $thumbnail_response instanceof WP_REST_Response ? $thumbnail_response->get_data() : [];
collections_read_assert(
    $thumbnail_response instanceof WP_REST_Response
    && [
        [ 'src' => 'https://example.test/thumb/shared' ],
        [ 'src' => 'https://example.test/thumb/714' ],
        [ 'src' => 'https://example.test/thumb/715' ],
        [ 'src' => 'https://example.test/thumb/716' ],
    ] === ( $thumbnail_data['preview_images'] ?? null )
    && ( $thumbnail_data['preview_images'][0] ?? null ) === ( $thumbnail_data['thumbnail_image'] ?? null )
    && 'https://example.test/thumb/shared' === ( $thumbnail_data['thumbnail_url'] ?? null )
    && 6 === (int) ( $thumbnail_data['item_count'] ?? -1 )
    && [ 712, 713, 714, 715, 716, 717 ] === array_column( $thumbnail_data['items'] ?? [], 'id' ),
    'Collection detail previews use visible descendants, exclude denied/nested rows, deduplicate sources, cap at four, and preserve first-image aliases.'
);
collections_read_assert(
    [ 712, 713, 714, 715, 716 ] === $GLOBALS['collections_read_thumbnail_calls'],
    'Preview image helpers run only for visible rows and stop after four unique sources.'
);
$preview_queries = array_values( array_filter(
    $GLOBALS['wpdb']->reads,
    static function ( array $read ): bool {
        return false !== strpos( $read['query'], 'SELECT DISTINCT i.*' );
    }
) );
collections_read_assert(
    1 === count( $preview_queries )
    && [ 100, 200 ] === ( array_values( array_filter(
        $GLOBALS['wpdb']->prepared,
        static function ( array $entry ): bool {
            return str_contains( $entry['query'], 'SELECT DISTINCT i.*' );
        }
    ) )[0]['args'] ?? [] )
    && [] === array_filter(
        $GLOBALS['wpdb']->reads,
        static function ( array $read ): bool {
            return str_contains( $read['query'], 'LIMIT 20' );
        }
    ),
    'Collection previews reuse the prepared visible candidate query, including descendants, with no second candidate query.'
);

// List hydration uses the same preview projection with fetch_content=false.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->candidate_items = $preview_items;
$GLOBALS['collections_read_item_access'] = [ 711 => false ];
$GLOBALS['collections_read_thumbnail_calls'] = [];
$list_preview_response = $controller->get_collections(new Collections_Read_Request([
    'include' => [ 100 ],
    'per_page' => 10,
]));
$list_preview_data = $list_preview_response instanceof WP_REST_Response ? $list_preview_response->get_data() : [];
collections_read_assert(
    $list_preview_response instanceof WP_REST_Response
    && 1 === count( $list_preview_data )
    && [
        [ 'src' => 'https://example.test/thumb/shared' ],
        [ 'src' => 'https://example.test/thumb/714' ],
        [ 'src' => 'https://example.test/thumb/715' ],
        [ 'src' => 'https://example.test/thumb/716' ],
    ] === ( $list_preview_data[0]['preview_images'] ?? null )
    && ( $list_preview_data[0]['preview_images'][0] ?? null ) === ( $list_preview_data[0]['thumbnail_image'] ?? null ),
    'Collection list hydration includes the bounded preview and compatibility thumbnail fields.'
);

// Direct child counts use the same parent token scope and item policy. A raw
// COUNT query would count all five rows and fail this query-aware assertion.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->collections[100] = $GLOBALS['wpdb']->collection( 100, 'Public with children', 'public', 7, 0, 'subcollections' );
$GLOBALS['wpdb']->subcollections_mode = true;
$GLOBALS['collections_read_item_access'] = [
    701 => false,
    702 => false,
    703 => true,
    704 => true,
    705 => false,
    706 => true,
    707 => false,
    801 => false,
    802 => false,
    803 => true,
    804 => true,
    805 => false,
    806 => true,
];
$GLOBALS['collections_read_lms_access'] = [ 804 => true, 805 => false ];
$GLOBALS['wpdb']->subcollection_items[201] = [
    collections_read_item( 801, 'standalone', 0, 4 ),
    collections_read_item( 802, 'linked', 0, 4 ),
    collections_read_item( 803, 'ambiguous' ),
    collections_read_item( 804, 'owned' ),
    collections_read_item( 805, 'missing_mode' ),
    collections_read_item( 806, 'standalone', 801 ),
];
$GLOBALS['collections_read_lms_calls'] = [];
$GLOBALS['collections_read_thumbnail_calls'] = [];
$child_response = $controller->get_collection(new Collections_Read_Request([
    'id'          => 100,
    'share_token' => 'token-100',
]));
collections_read_assert($child_response instanceof WP_REST_Response, 'A subcollection response still returns successfully with a matching parent token.');
collections_read_assert(
    101 === $GLOBALS['collections_read_user_id']
    && [] === ( $child_response->get_data()['subcollections'] ?? [] )
    && [] === ( $child_response->get_data()['preview_images'] ?? null )
    && [] === $GLOBALS['collections_read_thumbnail_calls'],
    'A parent token never opens a private descendant collection or invokes its image helper.'
);
$granted_child_response = $controller->get_collection(new Collections_Read_Request([
    'id'          => 100,
    'share_token' => 'child-token',
]));
collections_read_assert($granted_child_response instanceof WP_REST_Response, 'The child token still returns the subcollection response successfully.');
$child_data = $granted_child_response->get_data();
collections_read_assert(
    101 === $GLOBALS['collections_read_user_id']
    && 1 === count( $child_data['subcollections'] ?? [] ),
    'The child token lets a genuine non-owner traverse the private direct child it was issued for.'
);
collections_read_assert(
    3 === (int) ( $child_data['subcollections'][0]['item_count'] ?? -1 ),
    'A direct child count includes token-visible standalone/linked rows and allowed LMS rows, but excludes ambiguous and denied rows.'
);
collections_read_assert(
    [
        [ 'src' => 'https://example.test/thumb/801' ],
        [ 'src' => 'https://example.test/thumb/802' ],
        [ 'src' => 'https://example.test/thumb/804' ],
    ] === ( $child_data['subcollections'][0]['preview_images'] ?? null )
    && ( $child_data['subcollections'][0]['preview_images'][0] ?? null ) === ( $child_data['subcollections'][0]['thumbnail_image'] ?? null )
    && 'https://example.test/thumb/801' === ( $child_data['subcollections'][0]['thumbnail_url'] ?? null )
    && [ 801, 802, 804 ] === $GLOBALS['collections_read_thumbnail_calls'],
    'A child preview uses only the child’s own visible direct members and preserves its first-image aliases.'
);
$child_item_queries = array_values( array_filter(
    $GLOBALS['wpdb']->reads,
    static function ( array $read ): bool {
        return false !== strpos( $read['query'], 'r.collection_id IN (201)' );
    }
) );
collections_read_assert(
    1 === count( $child_item_queries )
    && [] === array_filter(
        $child_item_queries,
        static function ( array $read ): bool {
            return false !== strpos( $read['query'], 'COUNT(i.id)' )
                || false !== strpos( $read['query'], 'LIMIT 20' );
        }
    ),
    'Direct child counts and previews load one row set for policy filtering instead of separate thumbnail or raw COUNT queries.'
);
collections_read_assert(
    [] === array_filter(
        $child_item_queries,
        static function ( array $read ): bool {
            return false === strpos( $read['query'], 'i.parent_id = 0' );
        }
    ),
    'Direct-child item reads retain the catalogue top-level-work predicate.'
);

$GLOBALS['collections_read_thumbnail_calls'] = [];
$no_child_token_response = $controller->get_collection(new Collections_Read_Request([ 'id' => 100 ]));
collections_read_assert(
    $no_child_token_response instanceof WP_REST_Response
    && [] === ( $no_child_token_response->get_data()['subcollections'] ?? [] )
    && [] === $GLOBALS['collections_read_thumbnail_calls'],
    'Without a collection token, a private child remains hidden and contributes no preview image.'
);

// Direct-child and child-item failures abort before a partially assembled
// child list can be returned.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->collections[100] = $GLOBALS['wpdb']->collection( 100, 'Public with children', 'public', 7, 0, 'subcollections' );
$GLOBALS['wpdb']->subcollections_mode = true;
$GLOBALS['wpdb']->failure_rows = [
    'SELECT * FROM wp_free_library_collections WHERE parent_id' => [ $GLOBALS['wpdb']->collection( 201, 'Partial child', 'private', 4, 100 ) ],
];
$GLOBALS['wpdb']->failures = [ 'SELECT * FROM wp_free_library_collections WHERE parent_id' => 'secret child-list SQL detail' ];
$child_list_failure = $controller->get_collection(new Collections_Read_Request([ 'id' => 100 ]));
collections_read_error($child_list_failure, 'Direct child collection database failure');
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->collections[100] = $GLOBALS['wpdb']->collection( 100, 'Public with children', 'public', 7, 0, 'subcollections' );
$GLOBALS['wpdb']->subcollections_mode = true;
$GLOBALS['wpdb']->subcollection_items[201] = [ collections_read_item( 841, 'standalone' ) ];
$GLOBALS['wpdb']->failure_rows = [
    'r.collection_id IN (201) AND i.status' => [ collections_read_item( 842, 'standalone' ) ],
];
$GLOBALS['wpdb']->failures = [ 'r.collection_id IN (201) AND i.status' => 'secret child-item SQL detail' ];
$child_items_failure = $controller->get_collection(new Collections_Read_Request([
    'id' => 100,
    'share_token' => 'child-token',
]));
collections_read_error($child_items_failure, 'Direct child item-row database failure');
$child_item_reads_before_failure = array_values( array_filter(
    $GLOBALS['wpdb']->reads,
    static function ( array $read ): bool {
        return str_contains( $read['query'], 'r.collection_id IN (201)' );
    }
) );
collections_read_assert(
    1 === count( $child_item_reads_before_failure )
    && ! str_contains( $child_item_reads_before_failure[0]['query'], 'LIMIT 20' ),
    'Child item-row failure is reached on the one policy-filtered item query used for count and preview.'
);

// Empty previews retain null/empty thumbnail compatibility; candidate read
// failures still reject partial collection data at the shared source query.
$GLOBALS['wpdb']->reset();
$parent_thumbnail_empty = $controller->get_collection(new Collections_Read_Request([ 'id' => 100 ]));
collections_read_assert(
    $parent_thumbnail_empty instanceof WP_REST_Response
    && [] === ( $parent_thumbnail_empty->get_data()['preview_images'] ?? null )
    && null === ( $parent_thumbnail_empty->get_data()['thumbnail_image'] ?? null )
    && array_key_exists( 'thumbnail_url', $parent_thumbnail_empty->get_data() )
    && null === $parent_thumbnail_empty->get_data()['thumbnail_url'],
    'An empty parent preview remains a successful empty array and null thumbnail.'
);

// Management-list hydration uses the same enrichment path even with
// fetch_content=false, and slug/detail routes preserve enrichment failures.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->failure_rows = [ 'COUNT(DISTINCT i.id) AS item_count' => [ collections_read_item( 851, 'standalone' ) ] ];
$GLOBALS['wpdb']->failures = [ 'COUNT(DISTINCT i.id) AS item_count' => 'secret list enrichment SQL detail' ];
$list_enrichment_failure = $controller->get_collections(new Collections_Read_Request([ 'per_page' => 10 ]));
collections_read_error($list_enrichment_failure, 'Fetch-content-false collection enrichment database failure');
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->candidate_items = [ collections_read_item( 852, 'standalone' ) ];
$GLOBALS['wpdb']->failure_rows = [ 'SELECT DISTINCT i.*' => [ collections_read_item( 853, 'standalone' ) ] ];
$GLOBALS['wpdb']->failures = [ 'SELECT DISTINCT i.*' => 'secret detail candidate SQL detail' ];
collections_read_error(
    $controller->get_collection(new Collections_Read_Request([ 'id' => 100 ])),
    'Collection detail preview candidate database failure'
);
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->failure_rows = [ 'SELECT DISTINCT i.*' => [ collections_read_item( 854, 'standalone' ) ] ];
$GLOBALS['wpdb']->failures = [ 'SELECT DISTINCT i.*' => 'secret slug candidate SQL detail' ];
collections_read_error(
    $controller->get_collection_by_slug(new Collections_Read_Request([ 'slug' => 'collection-100' ])),
    'Collection slug preview candidate database failure'
);

// Editing requests narrow the existing policy-filtered projection to direct
// membership; browse mode and a descendant's membership are independent.
$GLOBALS['collections_read_user_id']           = 101;
$GLOBALS['collections_read_editor']            = false;
$GLOBALS['collections_read_share_token']       = '';
$GLOBALS['collections_read_item_access'][9911] = true;
$GLOBALS['collections_read_item_access'][9912] = false;
$GLOBALS['collections_read_item_access'][9913] = true;
foreach ( array( 'items', 'subcollections' ) as $display_mode ) {
	$GLOBALS['wpdb']->reset();
	$GLOBALS['wpdb']->collections[100]->display_mode = $display_mode;
	$GLOBALS['wpdb']->enforce_membership_filter      = true;
	$GLOBALS['wpdb']->descendants                    = array( 100 => array( 201 ) );
	$GLOBALS['wpdb']->direct_members                 = array(
		100 => array( 9911, 9912 ),
		201 => array( 9913 ),
	);
	$GLOBALS['wpdb']->candidate_items                = array(
		collections_read_item( 9911, 'standalone' ),
		collections_read_item( 9912, 'standalone' ),
		collections_read_item( 9913, 'standalone' ),
	);
	if ( 'items' === $display_mode ) {
		$default_detail = $controller->get_collection( new Collections_Read_Request( array( 'id' => 100 ) ) );
		collections_read_assert( $default_detail instanceof WP_REST_Response && array( 9911, 9913 ) === array_column( $default_detail->get_data()['items'], 'id' ), 'Default browsing still flattens visible descendant members.' );
	}
	$GLOBALS['wpdb']->failures = array( 'WHERE parent_id = 100' => 'secret unused descendant fault' );
	$direct_detail             = $controller->get_collection(
		new Collections_Read_Request(
			array(
				'id'               => 100,
				'item_scope'       => 'direct',
				'include_item_ids' => true,
			)
		)
	);
	collections_read_assert(
		$direct_detail instanceof WP_REST_Response
		&& 'direct' === ( $direct_detail->get_data()['item_scope'] ?? null )
		&& array( 9911 ) === array_column( $direct_detail->get_data()['items'], 'id' )
		&& array( 9911 ) === $direct_detail->get_data()['item_ids']
		&& 1 === $direct_detail->get_data()['item_count'],
		'Direct scope ignores descendant reads, preserves item policy, and provides editable direct items independently of display mode.'
	);
	collections_read_assert( array() === $GLOBALS['wpdb']->writes, 'Direct membership detail is read-only.' );
}

foreach ( array( '', 'tree', false, 1, array( 'direct' ) ) as $invalid_scope ) {
	$GLOBALS['wpdb']->reset();
	$invalid_detail = $controller->get_collection(
		new Collections_Read_Request(
			array(
				'id'         => 100,
				'item_scope' => $invalid_scope,
			)
		)
	);
	collections_read_assert( $invalid_detail instanceof WP_Error && 400 === ( $invalid_detail->get_error_data()['status'] ?? null ), 'Only the declared direct item scope is admitted.' );
	collections_read_assert( array() === $GLOBALS['wpdb']->writes, 'Invalid item scope cannot cause persistent work.' );
}

$GLOBALS['wpdb']->reset();
$GLOBALS['collections_read_user_id']            = 101;
$GLOBALS['collections_read_editor']             = false;
$GLOBALS['collections_read_share_token']        = '';
$GLOBALS['collections_read_group_members']      = array( '101:19' );
$GLOBALS['collections_read_group_admins']       = array();
$GLOBALS['collections_navigation_calls']        = array();
$GLOBALS['collections_navigation_value']        = 'https://example.test/site/network/groups/circle/library/';
$GLOBALS['wpdb']->collections[100]->bp_group_id = 19;
$GLOBALS['wpdb']->failures                      = array( Free_Library_Database::instance()->get_table_name( 'items' ) => 'Synthetic unused content fault' );
$navigation_detail                              = $controller->get_collection(
	new Collections_Read_Request(
		array(
			'id'              => 100,
			'navigation_only' => true,
		)
	)
);
collections_read_assert( $navigation_detail instanceof WP_REST_Response && $GLOBALS['collections_navigation_value'] === $navigation_detail->get_data()['group_library_url'] && array( 19 ) === $GLOBALS['collections_navigation_calls'], 'Authorized detail projects its canonical group destination once.' );
collections_read_assert( array( 'id', 'permalink', 'group_library_url' ) === array_keys( $navigation_detail->get_data() ), 'Navigation skips item, hierarchy, term, share-token and reading payloads.' );
$GLOBALS['wpdb']->failures                 = array();
$GLOBALS['collections_read_group_members'] = array();
$GLOBALS['collections_navigation_calls']   = array();
$nonmember_detail                          = $controller->get_collection(
	new Collections_Read_Request(
		array(
			'id'              => 100,
			'navigation_only' => true,
		)
	)
);
collections_read_assert( $nonmember_detail instanceof WP_REST_Response && null === $nonmember_detail->get_data()['group_library_url'] && array() === $GLOBALS['collections_navigation_calls'], 'Readable collection metadata does not imply access to its group destination.' );
$GLOBALS['collections_read_group_members'] = array( '101:19' );
$GLOBALS['collections_navigation_value']   = 'throw';
$navigation_detail                         = $controller->get_collection(
	new Collections_Read_Request(
		array(
			'id'              => 100,
			'navigation_only' => true,
		)
	)
);
collections_read_assert( $navigation_detail instanceof WP_REST_Response && null === $navigation_detail->get_data()['group_library_url'] && 'https://example.test/collections/collection-100' === $navigation_detail->get_data()['permalink'], 'Optional navigation failure preserves the readable local collection.' );
$GLOBALS['collections_read_group_members']     = array();
$GLOBALS['collections_navigation_calls']       = array();
$GLOBALS['wpdb']->collections[99]->bp_group_id = 19;
$navigation_denied                             = $controller->get_collection(
	new Collections_Read_Request(
		array(
			'id'              => 99,
			'navigation_only' => true,
		)
	)
);
collections_read_assert( $navigation_denied instanceof WP_Error && 403 === ( $navigation_denied->get_error_data()['status'] ?? null ) && array() === $GLOBALS['collections_navigation_calls'], 'Denied collection metadata never consults or exposes host navigation.' );
$default_detail = $controller->get_collection( new Collections_Read_Request( array( 'id' => 100 ) ) );
collections_read_assert( $default_detail instanceof WP_REST_Response && ! array_key_exists( 'group_library_url', $default_detail->get_data() ) && array() === $GLOBALS['collections_navigation_calls'], 'Default detail adds no navigation metadata or host lookups.' );
$navigation_list = $controller->get_collections( new Collections_Read_Request( array() ) );
collections_read_assert( $navigation_list instanceof WP_REST_Response && array() === $GLOBALS['collections_navigation_calls'], 'List projections add no per-row navigation provider reads.' );
collections_read_assert( array() === $GLOBALS['wpdb']->writes, 'Navigation metadata performs no writes.' );

// Batched list hydration reaches descendants, counts and previews without a
// per-collection candidate read or full item projection.
$GLOBALS['wpdb']->reset();
$GLOBALS['collections_read_user_id'] = 101;
$GLOBALS['collections_read_item_access'] = array();
$GLOBALS['wpdb']->collections[100]->visibility = 'public';
$GLOBALS['wpdb']->descendants[100] = array( 200 );
$GLOBALS['wpdb']->candidate_items = array(
	collections_read_item( 1001, 'standalone', 0 ),
	collections_read_item( 1002, 'standalone', 0 ),
);
$single_response = $controller->get_collections( new Collections_Read_Request( array( 'include' => array( 100 ), 'per_page' => 10 ) ) );
$single_reads    = count( $GLOBALS['wpdb']->reads );
collections_read_assert(
	$single_response instanceof WP_REST_Response
	&& 1 === count( $single_response->get_data() )
	&& 2 === (int) ( $single_response->get_data()[0]['item_count'] ?? -1 )
	&& array() === array_filter(
		$GLOBALS['wpdb']->reads,
		static function ( array $read ): bool {
			return str_contains( $read['query'], 'SELECT DISTINCT i.*' );
		}
	)
	&& 0 === count( array_filter( $GLOBALS['wpdb']->reads, static fn( array $read ): bool => str_contains( $read['query'], 'WHERE parent_id =' ) ) ),
	'The batched list computes counts without a per-collection descendant walk or full item select.'
);
$GLOBALS['wpdb']->reset();
$GLOBALS['collections_read_user_id'] = 101;
$GLOBALS['collections_read_item_access'] = array();
$GLOBALS['wpdb']->collections[100]->visibility = 'public';
$GLOBALS['wpdb']->descendants[100] = array( 200 );
for ( $extra_collection = 301; $extra_collection <= 312; $extra_collection++ ) {
	$GLOBALS['wpdb']->collections[ $extra_collection ] = $GLOBALS['wpdb']->collection( $extra_collection, 'Public ' . $extra_collection, 'public', 7 );
}
$GLOBALS['wpdb']->candidate_items = array(
	collections_read_item( 1001, 'standalone', 0 ),
	collections_read_item( 1002, 'standalone', 0 ),
);
$many_response = $controller->get_collections( new Collections_Read_Request( array( 'per_page' => 20 ) ) );
$many_reads    = count( $GLOBALS['wpdb']->reads );
$many_data     = $many_response instanceof WP_REST_Response ? $many_response->get_data() : array();
collections_read_assert(
	$many_response instanceof WP_REST_Response
	&& 16 === count( $many_data )
	&& $single_reads === $many_reads
	&& 2 === (int) ( $many_data[0]['item_count'] ?? -1 )
	&& 2 === (int) ( $many_data[12]['item_count'] ?? -1 ),
	'Collection list query count is independent of the number of listed collections.'
);

// List and detail policy projections agree for ordinary and LMS-marked rows.
$GLOBALS['wpdb']->reset();
$GLOBALS['collections_read_user_id'] = 101;
$GLOBALS['collections_read_item_access'] = array( 706 => false );
$GLOBALS['collections_read_lms_access'] = array( 702 => true, 703 => false );
$GLOBALS['collections_read_lms_calls'] = array();
$GLOBALS['wpdb']->collections[100]->visibility = 'public';
$GLOBALS['wpdb']->descendants = array();
$GLOBALS['wpdb']->candidate_items = array(
	collections_read_item( 701, 'standalone', 0 ),
	collections_read_item( 702, 'owned', 0 ),
	collections_read_item( 703, 'owned', 0 ),
	collections_read_item( 704, 'linked', 0 ),
	collections_read_item( 705, 'ambiguous', 0 ),
	collections_read_item( 706, 'standalone', 0 ),
);
$lms_list_response = $controller->get_collections( new Collections_Read_Request( array( 'include' => array( 100 ), 'include_item_ids' => 1, 'per_page' => 10 ) ) );
$lms_list_row      = $lms_list_response instanceof WP_REST_Response ? ( $lms_list_response->get_data()[0] ?? array() ) : array();
$lms_list_ids      = is_array( $lms_list_row['item_ids'] ?? null ) ? $lms_list_row['item_ids'] : array();
sort( $lms_list_ids );
$GLOBALS['wpdb']->reset();
$GLOBALS['collections_read_user_id'] = 101;
$GLOBALS['collections_read_item_access'] = array( 706 => false );
$GLOBALS['collections_read_lms_access'] = array( 702 => true, 703 => false );
$GLOBALS['collections_read_lms_calls'] = array();
$GLOBALS['wpdb']->collections[100]->visibility = 'public';
$GLOBALS['wpdb']->candidate_items = array(
	collections_read_item( 701, 'standalone', 0 ),
	collections_read_item( 702, 'owned', 0 ),
	collections_read_item( 703, 'owned', 0 ),
	collections_read_item( 704, 'linked', 0 ),
	collections_read_item( 705, 'ambiguous', 0 ),
	collections_read_item( 706, 'standalone', 0 ),
);
$lms_detail_response = $controller->get_collection( new Collections_Read_Request( array( 'id' => 100, 'include_item_ids' => 1 ) ) );
$lms_detail_data     = $lms_detail_response instanceof WP_REST_Response ? $lms_detail_response->get_data() : array();
$lms_detail_ids      = is_array( $lms_detail_data['item_ids'] ?? null ) ? $lms_detail_data['item_ids'] : array();
sort( $lms_detail_ids );
collections_read_assert(
	$lms_list_response instanceof WP_REST_Response
	&& [ 701, 702, 704 ] === $lms_list_ids
	&& $lms_list_ids === $lms_detail_ids
	&& (int) ( $lms_list_row['item_count'] ?? -1 ) === (int) ( $lms_detail_data['item_count'] ?? -2 )
	&& count( $GLOBALS['collections_read_lms_calls'] ) >= 2,
	'List aggregation agrees with the detail read for standalone, linked, owned, ambiguous and denied rows.'
);

// An anonymous public list is stored under the existing public-cache version.
$GLOBALS['wpdb']->reset();
$GLOBALS['collections_read_user_id']     = 0;
$GLOBALS['collections_read_cache_enabled'] = true;
$GLOBALS['collections_read_cache_store']   = array();
$GLOBALS['collections_read_item_access']   = array();
$GLOBALS['wpdb']->collections[100]->visibility = 'public';
$GLOBALS['wpdb']->candidate_items = array( collections_read_item( 1001, 'standalone', 0, 0 ) );
$GLOBALS['wpdb']->candidate_items[0]->visibility = 'public';
$cache_first = $controller->get_collections( new Collections_Read_Request( array( 'include' => array( 100 ) ) ) );
$cache_reads = count( $GLOBALS['collections_read_cache_store'] );
$GLOBALS['wpdb']->reset();
$cache_second = $controller->get_collections( new Collections_Read_Request( array( 'include' => array( 100 ) ) ) );
collections_read_assert(
	$cache_first instanceof WP_REST_Response
	&& 1 === $cache_reads
	&& $cache_second instanceof WP_REST_Response
	&& array() === $GLOBALS['wpdb']->reads
	&& $cache_first->get_data() === $cache_second->get_data()
	&& $cache_first->get_header( 'X-WP-Total' ) === $cache_second->get_header( 'X-WP-Total' ),
	'A public collection list miss fills the public cache and a hit returns it without database reads.'
);
$GLOBALS['collections_read_cache_enabled'] = false;
// Unfiltered editor lists never run wpdb::prepare() on a placeholder-free count.
$GLOBALS['collections_read_route_args'] = $GLOBALS['collections_read_routes']['free-library/v1/collections/(?P<id>[\d]+)'][0]['args'] ?? array();
collections_read_assert(
	isset( $GLOBALS['collections_read_route_args']['include_item_ids'], $GLOBALS['collections_read_route_args']['include_reading_summary'] )
	&& 'boolean' === $GLOBALS['collections_read_route_args']['include_item_ids']['type']
	&& 'boolean' === $GLOBALS['collections_read_route_args']['include_reading_summary']['type'],
	'The single collection read declares its optional item ID and reading summary flags.'
);
$GLOBALS['wpdb']->reset();
$GLOBALS['collections_read_editor'] = true;
$unfiltered_editor = $controller->get_collections( new Collections_Read_Request( array( 'per_page' => 10 ) ) );
$GLOBALS['collections_read_editor'] = false;
collections_read_assert(
	$unfiltered_editor instanceof WP_REST_Response
	&& array() === array_filter(
		$GLOBALS['wpdb']->prepared,
		static function ( array $entry ): bool {
			return str_starts_with( $entry['query'], 'SELECT COUNT(*) FROM wp_free_library_collections c' );
		}
	),
	'A placeholder-free editor count runs without wpdb::prepare().'
);

// A hierarchy beyond the visited cap is a finite error, not a partial count.
$GLOBALS['wpdb']->reset();
$GLOBALS['wpdb']->descendants[100] = range( 300, 1300 );
$bounded_detail = $controller->get_collection( new Collections_Read_Request( array( 'id' => 100 ) ) );
collections_read_error( $bounded_detail, 'Collection hierarchy limit' );

// The declared list schema splits a comma list exactly as WordPress does.
$GLOBALS['collections_read_route_list_args'] = $GLOBALS['collections_read_routes']['free-library/v1/collections'][0]['args'] ?? array();
$declared_list_args = array_values( array_intersect( array( 'include', 'include_item_ids', 'include_reading_summary', 'bp_group_id', 'submitter' ), array_keys( $GLOBALS['collections_read_route_list_args'] ) ) );
sort( $declared_list_args );
collections_read_assert(
	array( 'bp_group_id', 'include', 'include_item_ids', 'include_reading_summary', 'submitter' ) === $declared_list_args,
	'The collection list declares every parameter it consumes.'
);
/**
 * Mirror core REST schema sanitisation for the finite declared types.
 *
 * @param mixed              $value  Raw request value.
 * @param array<string,mixed> $schema Declared argument schema.
 * @return mixed Sanitized value.
 */
function collections_read_sanitize_schema( $value, array $schema ) {
	$type = $schema['type'] ?? '';
	if ( 'array' === $type ) {
		if ( is_scalar( $value ) ) {
			$value = preg_split( '/[\s,]+/', (string) $value, -1, PREG_SPLIT_NO_EMPTY );
		}
		if ( ! is_array( $value ) ) {
			$value = array();
		}
		$value = array_values( $value );
		foreach ( $value as $index => $entry ) {
			$value[ $index ] = collections_read_sanitize_schema( $entry, $schema['items'] ?? array() );
		}
		return $value;
	}
	if ( 'integer' === $type ) {
		return (int) $value;
	}
	if ( 'boolean' === $type ) {
		return (bool) $value;
	}
	return $value;
}
$schema_request_params = array( 'include' => '23,17', 'submitter' => '101', 'bp_group_id' => 201, 'include_item_ids' => '1', 'include_reading_summary' => '0' );
$schema_validated      = array();
foreach ( $GLOBALS['collections_read_route_list_args'] as $arg_name => $arg_schema ) {
	if ( array_key_exists( $arg_name, $schema_request_params ) ) {
		$schema_validated[ $arg_name ] = collections_read_sanitize_schema( $schema_request_params[ $arg_name ], $arg_schema );
	}
}
collections_read_assert(
	array( 23, 17 ) === ( $schema_validated['include'] ?? null )
	&& 101 === ( $schema_validated['submitter'] ?? null )
	&& 201 === ( $schema_validated['bp_group_id'] ?? null )
	&& true === ( $schema_validated['include_item_ids'] ?? null )
	&& false === ( $schema_validated['include_reading_summary'] ?? null ),
	'The declared schema turns include=23,17 into two typed integer IDs.'
);
$GLOBALS['wpdb']->reset();
$split_response = $controller->get_collections( new Collections_Read_Request( array( 'include' => $schema_validated['include'], 'per_page' => 10 ) ) );
$split_prepare  = $GLOBALS['wpdb']->prepared[0] ?? array();
collections_read_assert(
	$split_response instanceof WP_REST_Response
	&& str_contains( $split_prepare['query'] ?? '', 'c.id IN (%d,%d)' )
	&& array( 23, 17 ) === array_slice( $split_prepare['args'] ?? array(), 0, 2 ),
	'The split comma list binds both collection IDs.'
);

printf("Collections REST read boundary assertions: %d\n", $GLOBALS['collections_read_assertions']);
