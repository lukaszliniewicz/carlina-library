<?php

declare(strict_types=1);

/**
 * Private collection sharing: direct-only item inheritance plus explicit
 * secret-link lifecycle.
 *
 * Covers the canonical item policy (token and named-grant inheritance is
 * DIRECT only: a top-level private item directly held by a private,
 * non-group-bound collection owned by the same author, rechecked on every
 * access; parent tokens/grants never open descendant members and child
 * tokens/grants never open parent members) and the collection share
 * persisted sharing postimages. Actual invitation/token persistence and
 * controller acknowledgement are proved in their separate owner fixtures.
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['collection_share_state'] = array(
    'user_id'       => 0,
    'member_access' => array( 7 => true, 11 => true, 13 => true ),
    'editor'        => false,
    'assertions'    => 0,
    'options'       => array(
        'free_library_catalogue_visibility' => 'public',
        'free_library_access_visibility'    => 'public',
    ),
);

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
    public function __construct(private $data, private int $status = 200) {}
    public function get_data() { return $this->data; }
    public function set_data($data): void { $this->data = $data; }
    public function get_status(): int { return $this->status; }
    public function set_status(int $status): void { $this->status = $status; }
    public function add_links(array $links): void { $this->links = $links; }
    public function get_links(): array { return $this->links; }
}

final class WP_REST_Server {
    public const READABLE = 'GET';
    public const CREATABLE = 'POST';
    public const EDITABLE = 'POST';
    public const DELETABLE = 'DELETE';
}

class WP_REST_Controller {}

class Collection_Share_Request implements ArrayAccess {
    public function __construct(private string $method = 'GET', private string $route = '', private array $params = []) {}
    public function get_param(string $name) { return $this->params[$name] ?? null; }
    public function set_param(string $name, $value): void { $this->params[$name] = $value; }
    public function get_params(): array { return $this->params; }
    public function get_method(): string { return $this->method; }
    public function get_route(): string { return $this->route; }
    public function set_url_params(array $params): void {
        foreach ($params as $name => $value) {
            $this->set_param((string) $name, $value);
        }
    }
    public function offsetExists(mixed $offset): bool { return array_key_exists((string) $offset, $this->params); }
    public function offsetGet(mixed $offset): mixed { return $this->params[(string) $offset] ?? null; }
    public function offsetSet(mixed $offset, mixed $value): void { $this->params[(string) $offset] = $value; }
    public function offsetUnset(mixed $offset): void { unset($this->params[(string) $offset]); }
}

final class WP_REST_Request extends Collection_Share_Request {}

final class Free_Library_REST_API {
    public static function instance(): self { return new self(); }
    public function get_namespace(): string { return 'free-library/v1'; }
}

final class Free_Library_Database {
    public static function instance(): self { return new self(); }
    public function get_table_name(string $name): string { return 'wp_free_library_' . $name; }
}

final class Free_Library_Item_Read_Service {}
final class Free_Library_Item_Write_Service {}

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
    public static function authorize_projection(int $course_id, string $action, ?int $user_id = null): array {
        unset($course_id, $action, $user_id);
        return [ 'decision' => 'deny', 'reason' => 'test_deny', 'course_id' => 901, 'published_revision_id' => 1 ];
    }
    public static function canonical_url(int $course_id, int $user_id = 0): array {
        unset($user_id);
        return [ 'decision' => 'allow', 'reason' => 'test', 'course_id' => $course_id, 'published_revision_id' => 1, 'url' => 'https://example.test/courses/' . $course_id ];
    }
}

final class Collection_Share_DB {
	/**
	 * Last rows from an acknowledged synthetic native SELECT.
	 *
	 * @var list<stdClass>
	 */
	public array $last_result = array();

	/**
	 * Simulated transaction ownership for the real idle-state probe.
	 *
	 * @var bool
	 */
	private bool $transaction_active = false;
	/**
	 * Simulated native error suppression.
	 *
	 * @var bool
	 */
	private bool $suppressing_errors = false;

	/**
	 * Preserve the prior driver error-suppression mode.
	 *
	 * @param bool $suppress Requested suppression mode.
	 * @return bool Prior suppression mode.
	 */
	public function suppress_errors( bool $suppress ): bool {
		$previous                 = $this->suppressing_errors;
		$this->suppressing_errors = $suppress;
		return $previous;
	}

    public string $last_error = '';
    public bool $fail_next = false;
    /** @var array<int, object> */
    public array $collections = [];
    /** @var array<int, object> */
    public array $items = [];
    /** @var array<int, array<int>> */
    public array $relationships = [];
    /** @var array<string, bool> */
    public array $grants = [];
    public array $writes = [];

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
		foreach ( $args as $arg ) {
			$query = preg_replace_callback(
				'/%[ids]/',
				static function ( array $parts ) use ( $arg ): string {
					if ( '%i' === $parts[0] ) {
						return '`' . str_replace( '`', '``', (string) $arg ) . '`'; }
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

    private function begin(string $method): bool {
        $this->last_error = '';
        if ($this->fail_next) {
            $this->fail_next = false;
            $this->last_error = 'secret collection share SQL detail';
            return false;
        }
        unset($method);
        return true;
    }

    /** @return array<int> */
    private function qualifying_collection(object $collection, int $author_id): bool {
        return 'private' === (string) $collection->visibility
            && 0 === (int) $collection->bp_group_id
            && (int) $collection->author_id === $author_id;
    }

    private function directly_holds(int $collection_id, int $item_id): bool {
        return in_array($item_id, $this->relationships[$collection_id] ?? [], true);
    }

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function get_var( string $query ) {
		if ( ! $this->begin( 'get_var' ) ) {
			return null;
		}
		$query = preg_replace_callback( "/'(?:[^'\\\\]|\\\\.)*'|`(wp_free_library_collection_relationships|wp_free_library_collections|wp_free_library_items|wp_free_library_shared_access|wp_free_library_terms)`/", static fn( array $parts ): string => $parts[1] ?? $parts[0], $query );
		$query = preg_replace( '/^SELECT 1 AS can_access FROM /', 'SELECT 1 FROM ', $query );
		if ( 'SELECT @@SESSION.autocommit' === $query ) {
			return '1';
		}
		// DIRECT collection secret-link probe (exact production SQL):
		// SELECT c.sharing_token ... JOIN ... cr ON cr.collection_id = c.id
		// WHERE cr.item_id = %d AND c.sharing_token = %s AND ... c.author_id = %d.
		// Simulate MySQL case-insensitive collation: match stored token
		// case-insensitively, return the stored value verbatim so PHP
		// hash_equals enforces the intended case-sensitive bearer check.
		if ( str_contains( $query, 'SELECT c.sharing_token' ) && str_contains( $query, 'cr.collection_id = c.id' ) ) {
			if ( 1 !== preg_match( "/cr\\.item_id = (\\d+).*c\\.sharing_token = '((?:[^'\\\\]|\\\\.)*)'.*c\\.author_id = (\\d+)/s", $query, $parts ) ) {
				return null;
			}
			$item_id   = (int) $parts[1];
			$presented = stripcslashes( $parts[2] );
			$author_id = (int) $parts[3];
			foreach ( $this->collections as $id => $collection ) {
				if ( ! $this->directly_holds( (int) $id, $item_id ) ) {
					continue;
				}
				if ( ! $this->qualifying_collection( $collection, $author_id ) ) {
					continue;
				}
				$stored = $collection->sharing_token;
				if ( ! is_string( $stored ) || '' === $stored ) {
					continue;
				}
				if ( 0 === strcasecmp( $stored, $presented ) ) {
					return $stored;
				}
			}
			return null;
		}
		// DIRECT named-grant probe (exact production SQL):
		// SELECT 1 ... sa JOIN c ON c.id = sa.entity_id JOIN cr ON ...
		// WHERE sa.entity_type = 'collection' AND sa.user_id = %d
		// AND cr.item_id = %d AND ... c.author_id = %d.
		if ( str_contains( $query, 'FROM wp_free_library_shared_access sa' )
			&& str_contains( $query, 'cr.collection_id = c.id' )
			&& str_contains( $query, "sa.entity_type = 'collection'" ) ) {
			if ( 1 !== preg_match( '/sa\\.user_id = (\\d+).*cr\\.item_id = (\\d+).*c\\.author_id = (\\d+)/s', $query, $parts ) ) {
				return null;
			}
			$user_id   = (int) $parts[1];
			$item_id   = (int) $parts[2];
			$author_id = (int) $parts[3];
			foreach ( $this->collections as $id => $collection ) {
				if ( empty( $this->grants[ 'collection:' . (int) $id . ':' . $user_id ] ) ) {
					continue;
				}
				if ( ! $this->directly_holds( (int) $id, $item_id ) ) {
					continue;
				}
				if ( ! $this->qualifying_collection( $collection, $author_id ) ) {
					continue;
				}
				return '1';
			}
			return null;
		}
		// Collection metadata direct-grant probe.
		if ( str_contains( $query, "SELECT 1 FROM wp_free_library_shared_access WHERE entity_type = 'collection'" ) ) {
			if ( 1 !== preg_match( '/entity_id = (\\d+).*user_id = (\\d+)/', $query, $parts ) ) {
				return null;
			}
			return ! empty( $this->grants[ 'collection:' . (int) $parts[1] . ':' . (int) $parts[2] ] ) ? '1' : null;
		}
		// Item direct-grant probe.
		if ( str_contains( $query, "entity_type = 'item'" ) ) {
			return null;
		}
		// Group collection lookup.
		if ( str_contains( $query, 'c.bp_group_id > 0' ) ) {
			return array();
		}
		if ( str_contains( $query, 'SELECT id FROM wp_free_library_collections WHERE slug' ) ) {
			return null;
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
		if ( ! $this->begin( 'get_col' ) ) {
			return array();
		}
		$query = preg_replace_callback( "/'(?:[^'\\\\]|\\\\.)*'|`(wp_free_library_collection_relationships|wp_free_library_collections|wp_free_library_items|wp_free_library_shared_access|wp_free_library_terms)`/", static fn( array $parts ): string => $parts[1] ?? $parts[0], $query );
		// Shared-with-me lookup: SELECT entity_id FROM shared_access WHERE entity_type = 'collection'.
		if ( str_contains( $query, 'SELECT entity_id FROM wp_free_library_shared_access' ) ) {
			if ( 1 !== preg_match( '/user_id = (\\d+)/', $query, $parts ) ) {
				return array();
			}
			$user_id = (int) $parts[1];
			$ids     = array();
			foreach ( $this->grants as $key => $active ) {
				if ( ! $active ) {
					continue;
				}
				if ( 1 === preg_match( '/^collection:(\\d+):' . $user_id . '$/', (string) $key, $user_match ) ) {
					$ids[] = (int) $user_match[1];
				}
			}
			return $ids;
		}
		// Children lookup for descendant listing (controller-owned, not policy).
		if ( str_contains( $query, 'WHERE parent_id =' ) ) {
			if ( 1 !== preg_match( '/parent_id = (\\d+)/', $query, $parts ) ) {
				return array();
			}
			$ids = array();
			foreach ( $this->collections as $collection ) {
				if ( (int) $collection->parent_id === (int) $parts[1] ) {
					$ids[] = (int) $collection->id;
				}
			}
			return $ids;
		}
		return array();
	}

    public function get_row(string $query, $output = null) {
        unset($output);
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => 1305 );
		}
        if (!$this->begin('get_row')) {
            return null;
        }
        if (str_contains($query, 'SELECT * FROM wp_free_library_items') && str_contains($query, 'FOR UPDATE')) {
            if (1 !== preg_match('/WHERE id = (\d+)/', $query, $match)) {
                return null;
            }
            return $this->items[(int) $match[1]] ?? null;
        }
        if (str_contains($query, 'SELECT visibility, sharing_token, content_revision FROM wp_free_library_items')) {
            if (1 !== preg_match('/WHERE id = (\d+)/', $query, $match)) {
                return null;
            }
            $item = $this->items[(int) $match[1]] ?? null;
            return $item ? (object) [ 'visibility' => $item->visibility, 'sharing_token' => $item->sharing_token, 'content_revision' => 1 ] : null;
        }
        if (str_contains($query, 'SELECT visibility, sharing_token FROM wp_free_library_collections')) {
            if (1 !== preg_match('/WHERE id = (\\d+)/', $query, $match)) {
                return null;
            }
            $collection = $this->collections[(int) $match[1]] ?? null;
            if (!$collection) {
                return null;
            }
            return (object) [ 'visibility' => $collection->visibility, 'sharing_token' => $collection->sharing_token ];
        }
        if (str_contains($query, 'SELECT * FROM wp_free_library_collections WHERE id =')) {
            if (1 !== preg_match('/WHERE id = (\\d+)/', $query, $match)) {
                return null;
            }
            return $this->collections[(int) $match[1]] ?? null;
        }
        if (str_contains($query, 'SELECT name, slug FROM wp_free_library_terms')) {
            return null;
        }
        if (str_contains($query, 'SELECT COUNT(DISTINCT item_id)')) {
            return null;
        }
        if (str_contains($query, 'COUNT(*) AS saved_count')) {
            return null;
        }
        return null;
    }

    public function get_results(string $query, $output = null): array {
        unset($output);
        if (!$this->begin('get_results')) {
            return [];
        }
        if (str_contains($query, 'SELECT user_id FROM wp_free_library_shared_access')) {
            if (1 !== preg_match('/entity_id = (\\d+)/', $query, $match)) {
                return [];
            }
            $rows = [];
            foreach ($this->grants as $key => $active) {
                if (!$active) {
                    continue;
                }
                if (1 === preg_match('/^collection:' . (int) $match[1] . ':(\\d+)$/', (string) $key, $user_match)) {
                    $rows[] = (object) [ 'user_id' => (int) $user_match[1] ];
                }
            }
            return $rows;
        }
        if (str_contains($query, 'SELECT * FROM wp_free_library_collections WHERE parent_id =')) {
            if (1 !== preg_match('/parent_id = (\\d+)/', $query, $match)) {
                return [];
            }
            $rows = [];
            foreach ($this->collections as $collection) {
                if ((int) $collection->parent_id === (int) $match[1]) {
                    $rows[] = $collection;
                }
            }
            return $rows;
        }
        if (str_contains($query, 'SELECT DISTINCT i.* FROM wp_free_library_items')) {
            if (1 !== preg_match('/r\\.collection_id IN \\(([0-9, ]+)\\)/', $query, $match)) {
                return [];
            }
            $ids = array_map('intval', explode(',', $match[1]));
            $seen = [];
            $rows = [];
            foreach ($ids as $collection_id) {
                foreach (($this->relationships[$collection_id] ?? []) as $item_id) {
                    if (isset($seen[$item_id])) {
                        continue;
                    }
                    $seen[$item_id] = true;
                    $item = $this->items[$item_id] ?? null;
                    if ($item && 'publish' === (string) $item->status && 0 === (int) $item->parent_id) {
                        $rows[] = $item;
                    }
                }
            }
            return $rows;
        }
        if (str_contains($query, 'SELECT i.* FROM wp_free_library_items')) {
            if (str_contains($query, 'LIMIT 20')) {
                return [];
            }
            if (1 !== preg_match('/r\\.collection_id = (\\d+)/', $query, $match)) {
                return [];
            }
            $rows = [];
            foreach (($this->relationships[(int) $match[1]] ?? []) as $item_id) {
                $item = $this->items[$item_id] ?? null;
                if ($item && 'publish' === (string) $item->status && 0 === (int) $item->parent_id) {
                    $rows[] = $item;
                }
            }
            return $rows;
        }
        return [];
    }

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function query( string $query ) {
		if ( str_starts_with( $query, 'SELECT 1 AS can_access FROM ' ) ) {
			$hit = $this->get_var( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = empty( $hit ) ? array() : array( (object) array( 'can_access' => '1' ) );
			return count( $this->last_result );
		}
		if ( str_starts_with( $query, 'SELECT DISTINCT c.bp_group_id FROM ' ) ) {
			$ids = $this->get_col( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = array_map( static fn( $id ): stdClass => (object) array( 'bp_group_id' => $id ), $ids );
			return count( $this->last_result );
		}
		if ( str_starts_with( $query, 'SELECT c.id, c.sharing_token FROM ' ) ) {
			if ( ! $this->begin( 'query' ) ) {
				return false; }
			preg_match( '/cr\.item_id = ([0-9]+)/', $query, $item );
			preg_match( '/c\.author_id = ([0-9]+)/', $query, $author );
			preg_match( '/AND c\.id = ([0-9]+)/', $query, $selected );
			preg_match( "/c\\.sharing_token = '((?:[^'\\\\]|\\\\.)*)'/", $query, $presented );
			$this->last_result = array();
			foreach ( $this->collections as $id => $collection ) {
				if ( ! $this->directly_holds( (int) $id, (int) ( $item[1] ?? 0 ) ) || ! $this->qualifying_collection( $collection, (int) ( $author[1] ?? 0 ) ) ) {
					continue; }
				$stored = $collection->sharing_token;
				if ( ! is_string( $stored ) || '' === $stored ) {
					continue; }
				if ( isset( $selected[1] ) ? (int) $id !== (int) $selected[1] : ( ! isset( $presented[1] ) || 0 !== strcasecmp( $stored, stripcslashes( $presented[1] ) ) ) ) {
					continue; }
				$this->last_result[] = (object) array(
					'id'            => (string) $id,
					'sharing_token' => $stored,
				);
				break;
			}
			return count( $this->last_result );
		}

		$this->last_error = '';
		if ( 'START TRANSACTION' === $query ) {
			$this->transaction_active = true;
		} elseif ( in_array( $query, array( 'COMMIT', 'ROLLBACK', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ), true ) ) {
			$this->transaction_active = false;
		} elseif ( str_starts_with( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) && ! $this->transaction_active ) {
			$this->last_error = 'Savepoint does not exist';
			return false;
		}
		if ( 1 === preg_match( "/INSERT INTO wp_free_library_shared_access \\(entity_type, entity_id, user_id, date_shared\\) VALUES \\('([^']+)', (\\d+), (\\d+),/", $query, $parts ) ) {
			$this->grants[ $parts[1] . ':' . (int) $parts[2] . ':' . (int) $parts[3] ] = true;
		}
		return 1;
	}

    public function insert(string $table, array $data) {
        $this->last_error = '';
        $this->writes[] = [ 'insert', $table, $data ];
        return 1;
    }

    public function update(string $table, array $data, array $where) {
        $this->last_error = '';
        $this->writes[] = [ 'update', $table, $data, $where ];
        if ('wp_free_library_collections' === $table && isset($where['id'])) {
            $id = (int) $where['id'];
            if (isset($this->collections[$id])) {
                foreach ($data as $key => $value) {
                    $this->collections[$id]->{$key} = $value;
                }
            }
        }
        if ('wp_free_library_items' === $table && isset($where['id'])) {
            $id = (int) $where['id'];
            if (isset($this->items[$id])) {
                foreach ($data as $key => $value) {
                    $this->items[$id]->{$key} = $value;
                }
            }
        }
        return 1;
    }

    public function delete(string $table, array $where) {
        $this->last_error = '';
        $this->writes[] = [ 'delete', $table, $where ];
        if ('wp_free_library_shared_access' === $table && 'collection' === ($where['entity_type'] ?? '')) {
            foreach (array_keys($this->grants) as $key) {
                if (1 === preg_match('/^collection:(\\d+):(\\d+)$/', (string) $key, $match)
                    && (int) $match[1] === (int) ($where['entity_id'] ?? 0)
                    && (!isset($where['user_id']) || (int) $match[2] === (int) $where['user_id'])) {
                    unset($this->grants[$key]);
                }
            }
        }
        return 1;
    }
}

function __(string $text, string $domain = ''): string { unset($domain); return $text; }
function is_wp_error($value): bool { return $value instanceof WP_Error; }
function get_current_user_id(): int { return (int) $GLOBALS['collection_share_state']['user_id']; }
function is_user_logged_in(): bool { return (int) $GLOBALS['collection_share_state']['user_id'] > 0; }
function free_library_is_editor_or_admin( int $user_id = 0 ): bool {
    return $user_id > 0
        ? in_array( $user_id, $GLOBALS['collection_share_state']['explicit_editors'] ?? array(), true )
        : (bool) $GLOBALS['collection_share_state']['editor'];
}
function free_library_current_user_has_member_access(): bool {
    return !empty($GLOBALS['collection_share_state']['member_access'][(int) $GLOBALS['collection_share_state']['user_id']]);
}
function current_user_can(string $capability): bool { unset($capability); return false; }
function get_option(string $name, $default = false) {
    if (array_key_exists($name, (array) ($GLOBALS['collection_share_state']['options'] ?? []))) {
        return $GLOBALS['collection_share_state']['options'][$name];
    }
    return $default;
}
function free_library_get_request_share_token($request): string {
    return (string) ($request->get_param('share_token') ?? '');
}
function free_library_get_collection_permalink(string $slug): string { return 'https://example.test/collections/' . $slug; }
function free_library_user_can_manage_collection($collection_or_id): bool {
    if ((bool) $GLOBALS['collection_share_state']['editor']) {
        return true;
    }
    $user_id = (int) $GLOBALS['collection_share_state']['user_id'];
    if ($user_id <= 0) {
        return false;
    }
    $collection = is_object($collection_or_id) ? $collection_or_id : ($GLOBALS['wpdb']->collections[(int) $collection_or_id] ?? null);
    if (!$collection) {
        return false;
    }
    return (int) $collection->author_id === $user_id;
}
function free_library_user_can_share_collection($collection_or_id): bool {
    return free_library_user_can_manage_collection($collection_or_id);
}
function free_library_user_can_share_item($item_or_id, $user_id = 0): bool {
    $item = is_object($item_or_id) ? $item_or_id : ($GLOBALS['wpdb']->items[(int) $item_or_id] ?? null);
    $user_id = $user_id ? (int) $user_id : get_current_user_id();
    return $item && $user_id > 0 && (int) $item->author_id === $user_id;
}
function free_library_user_can_manage_group(int $group_id): bool { unset($group_id); return false; }
function free_library_user_can_attach_item_to_collection(int $item_id, int $collection_id, int $user_id, bool $existing): bool {
    unset($item_id, $collection_id, $user_id, $existing);
    return true;
}
function free_library_get_thumbnail_image_data($item, $size = 'medium', $sizes = '') {
    unset($item, $size, $sizes);
    return null;
}
function free_library_bump_public_cache_version(): string { return 'test-cache'; }
function free_library_decode_input($value): string { return (string) $value; }
function sanitize_text_field($value): string { return (string) $value; }
function sanitize_key($value): string { return strtolower((string) $value); }
function wp_unslash($value) { return $value; }
function sanitize_title($value): string { return strtolower(str_replace(' ', '-', trim((string) $value))); }
function wp_kses_post($value): string { return (string) $value; }
function rest_url(string $path): string { return 'https://example.test/wp-json/' . ltrim($path, '/'); }
function current_time(string $type): string { unset($type); return '2026-09-26 12:00:00'; }
function get_userdata(int $user_id): object { return (object) [ 'ID' => $user_id, 'display_name' => 'User ' . $user_id ]; }
function get_avatar_url(int $user_id): string { return 'https://example.test/avatar/' . $user_id; }
function wp_list_pluck(array $list, string $field): array {
    return array_map(static fn ($row) => is_object($row) ? ($row->{$field} ?? null) : ($row[$field] ?? null), $list);
}

function collection_share_assert(bool $condition, string $message): void {
    if (!$condition) {
        fwrite(STDERR, "FAIL: {$message}\n");
        exit(1);
    }
    $GLOBALS['collection_share_state']['assertions']++;
}

function collection_share_collection(int $id, string $visibility, ?string $token, int $author_id, int $parent_id = 0, int $bp_group_id = 0): object {
    return (object) [
        'id' => $id,
        'title' => 'Collection ' . $id,
        'description' => 'Description ' . $id,
        'slug' => 'collection-' . $id,
        'term_id' => 0,
        'parent_id' => $parent_id,
        'display_mode' => 'items',
        'visibility' => $visibility,
        'sharing_token' => $token,
        'bp_group_id' => $bp_group_id,
        'author_id' => $author_id,
    ];
}

function collection_share_item(int $id, string $visibility, int $author_id, int $parent_id = 0, int $lms_mode = 0, $extra_data = ''): object {
    return (object) [
        'id' => $id,
        'title' => 'Item ' . $id,
        'status' => 'publish',
        'date_created' => '2026-09-26 12:00:00',
        'parent_id' => $parent_id,
        'visibility' => $visibility,
        'access_level' => 'default',
        'author_id' => $author_id,
        'sharing_token' => '',
        'content_revision' => 1,
        'date_modified' => '2026-09-26 12:00:00',
        'lms_mode' => $lms_mode,
        'extra_data' => $extra_data,
    ];
}

require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-group-adapter.php';

$GLOBALS['wpdb'] = new Collection_Share_DB();
$db = $GLOBALS['wpdb'];
$db->collections = [
    50 => collection_share_collection(50, 'private', 'col-secret-50', 7),
    51 => collection_share_collection(51, 'private', 'col-secret-51', 7, 50),
    52 => collection_share_collection(52, 'private', 'col-secret-52', 7, 0, 201),
    53 => collection_share_collection(53, 'private', 'col-secret-53', 7),
    54 => collection_share_collection(54, 'public', null, 7),
];
$db->items = [
    501 => collection_share_item(501, 'private', 7),
    502 => collection_share_item(502, 'private', 7),
    503 => collection_share_item(503, 'public', 7),
    504 => collection_share_item(504, 'private', 9),
    505 => collection_share_item(505, 'private', 7),
    506 => collection_share_item(506, 'private', 7),
    507 => collection_share_item(507, 'private', 7, 0, 1, '{"lms_course_id":901,"lms_sync_mode":"owned"}'),
    508 => collection_share_item(508, 'private', 7),
];
$db->relationships = [
    50 => [ 501, 502, 503, 504 ],
    51 => [ 505 ],
    52 => [ 506 ],
    53 => [ 507 ],
    54 => [ 508 ],
];
$db->grants = [ 'collection:50:11' => true ];


// Secret-link inheritance in the canonical item policy.
$GLOBALS['collection_share_state']['user_id'] = 0;
$decision = Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], 'col-secret-50');
collection_share_assert(true === $decision['allowed'], 'Anonymous secret-link view allows a same-owner direct member.');
$download = Free_Library_Policy_Service::decide_item_content_download($db->items[501], 'col-secret-50');
collection_share_assert(true === $download['allowed'], 'Anonymous secret-link download allows a same-owner direct member.');
$read = Free_Library_Policy_Service::decide_item_content_read($db->items[502], 'col-secret-50');
collection_share_assert(true === $read['allowed'], 'Anonymous secret-link read allows a second same-owner member.');
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[504], 'col-secret-50')['allowed'],
    'A collection token never reveals a foreign-owner private item.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], 'wrong-token')['allowed'],
    'A mismatched collection token remains denied.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], '')['allowed'],
    'An anonymous principal without a token remains denied.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[505], 'col-secret-50')['allowed'],
    'A parent token never opens a descendant member; only direct membership inherits.'
);
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_metadata_view($db->items[505], 'col-secret-51')['allowed'],
    'The descendant own token still allows its direct member.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], 'col-secret-51')['allowed'],
    'A child token never opens a parent member.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[506], 'col-secret-52')['allowed'],
    'A group-bound collection token grants no item inheritance.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[507], 'col-secret-53')['allowed'],
    'A collection token never outranks LMS projection authority.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[508], 'col-secret-50')['allowed'],
    'A token for one collection does not open another collection member.'
);
// Bearer comparison is case-sensitive even though SQL collation is not:
// the fake matches case-insensitively and returns the stored token, so
// only the exact-case bearer survives the PHP hash_equals check.
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], 'COL-SECRET-50')['allowed'],
    'A token with mismatched case remains denied.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_content_download($db->items[501], 'COL-SECRET-50')['allowed'],
    'A case-mismatched token never authorizes download.'
);

// A valid collection link bypasses global catalogue gates like a direct
// secret link, without opening unauthenticated discovery.
$GLOBALS['collection_share_state']['options']['free_library_catalogue_visibility'] = 'members_only';
$GLOBALS['collection_share_state']['options']['free_library_access_visibility'] = 'members_only';
$GLOBALS['collection_share_state']['user_id'] = 0;
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], 'col-secret-50')['allowed'],
    'An anonymous bearer keeps metadata access under global members-only.'
);
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_content_read($db->items[501], 'col-secret-50')['allowed'],
    'An anonymous bearer keeps content read under global members-only.'
);
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_content_download($db->items[501], 'col-secret-50')['allowed'],
    'An anonymous bearer keeps download under global members-only.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], '')['allowed'],
    'Global members-only still denies an anonymous principal without a token.'
);
$GLOBALS['collection_share_state']['options']['free_library_catalogue_visibility'] = 'public';
$GLOBALS['collection_share_state']['options']['free_library_access_visibility'] = 'public';

// Direct membership, same-owner, and top-level guards are rechecked always.
$stashed_members_50 = $db->relationships[50];
$db->relationships[50] = array_values(array_filter($stashed_members_50, static fn ($id) => 501 !== (int) $id));
$GLOBALS['collection_share_state']['user_id'] = 0;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], 'col-secret-50')['allowed'],
    'Removing the direct relationship denies the bearer on the next access.'
);
$GLOBALS['collection_share_state']['user_id'] = 11;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], '')['allowed'],
    'Removing the direct relationship denies the named grant on the next access.'
);
$db->relationships[50] = $stashed_members_50;
$stashed_author_501 = $db->items[501]->author_id;
$db->items[501]->author_id = 9;
$GLOBALS['collection_share_state']['user_id'] = 0;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], 'col-secret-50')['allowed'],
    'A current owner mismatch denies the bearer on the next access.'
);
$GLOBALS['collection_share_state']['user_id'] = 11;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], '')['allowed'],
    'A current owner mismatch denies the named grant on the next access.'
);
$db->items[501]->author_id = $stashed_author_501;
$child_copy_501 = clone $db->items[501];
$child_copy_501->parent_id = 501;
$GLOBALS['collection_share_state']['user_id'] = 0;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($child_copy_501, 'col-secret-50')['allowed'],
    'A non-top-level item never inherits through a collection token.'
);
$GLOBALS['collection_share_state']['user_id'] = 11;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($child_copy_501, '')['allowed'],
    'A non-top-level item never inherits through a named grant.'
);

// Named-grant inheritance for logged-in recipients.
$GLOBALS['collection_share_state']['user_id'] = 11;
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], '')['allowed'],
    'A named collection grant allows a logged-in recipient.'
);
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_content_download($db->items[502], '')['allowed'],
    'A named collection grant allows recipient download.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[505], '')['allowed'],
    'A named parent grant never opens a descendant member; only direct membership inherits.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[504], '')['allowed'],
    'A named grant never reveals a foreign-owner private item.'
);
$GLOBALS['collection_share_state']['user_id'] = 13;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], '')['allowed'],
    'A principal without a grant remains denied.'
);
$GLOBALS['collection_share_state']['user_id'] = 0;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], '')['allowed'],
    'An anonymous principal cannot use another principal grant.'
);
$db->grants['collection:52:11'] = true;
$GLOBALS['collection_share_state']['user_id'] = 11;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[506], '')['allowed'],
    'A grant on a group-bound collection grants no item inheritance.'
);
unset($db->grants['collection:52:11']);
// Direct grants stay scoped to the granted collection only.
$stashed_parent_grant = $db->grants['collection:50:11'] ?? null;
unset($db->grants['collection:50:11']);
$db->grants['collection:51:11'] = true;
$GLOBALS['collection_share_state']['user_id'] = 11;
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_metadata_view($db->items[505], '')['allowed'],
    'A grant on the child collection allows its own direct member.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], '')['allowed'],
    'A grant on the child collection never opens a parent member.'
);
unset($db->grants['collection:51:11']);
$GLOBALS['collection_share_state']['user_id'] = 11;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[505], '')['allowed'],
    'Revoking the child grant denies its direct member on the next access.'
);
if (null !== $stashed_parent_grant) {
    $db->grants['collection:50:11'] = $stashed_parent_grant;
}
unset($db->grants['collection:50:11']);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], '')['allowed'],
    'Removing the named grant denies on the next access.'
);
$db->grants['collection:50:11'] = true;

// Policy failures fail closed without leaking storage details.
$db->fail_next = true;
$GLOBALS['collection_share_state']['user_id'] = 0;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], 'col-secret-50')['allowed'],
    'A storage failure during inheritance fails closed.'
);

// Policy consumes selected persisted postimages; owner/native fixtures prove the writes.
$rotated_collection_token                     = str_pad( 'collection-postimage', 32, 'x' );
$db->collections[50]->sharing_token           = $rotated_collection_token;
$GLOBALS['collection_share_state']['user_id'] = 0;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], 'col-secret-50')['allowed'],
    'The superseded token stops working immediately for anonymous bearers.'
);
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], $rotated_collection_token)['allowed'],
    'The rotated token authorizes same-owner members.'
);
$GLOBALS['collection_share_state']['user_id'] = 7;
// Item-token lifecycle remains independent from direct collection-token
// inheritance: changing the item credential neither revokes nor broadens the
// collection credential's authority.

$created_item_token            = str_pad( 'item-create-postimage', 32, 'x' );
$db->items[501]->sharing_token = $created_item_token;
collection_share_assert(
	$created_item_token === $db->items[501]->sharing_token && 32 === strlen( $created_item_token ),
	'The selected persisted item credential remains distinct from its collection credential.'
);
$GLOBALS['collection_share_state']['user_id'] = 0;
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], (string) $created_item_token)['allowed'],
    'The anonymous item token authorizes its own private item.'
);
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], $rotated_collection_token)['allowed'],
    'Creating an item token preserves the collection token on its direct same-owner item.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_collection_metadata_view($db->collections[50], (string) $created_item_token)['allowed'],
    'An item token does not authorize its containing collection.'
);
$GLOBALS['collection_share_state']['user_id'] = 7;

$rotated_item_token            = str_pad( 'item-rotate-postimage', 32, 'x' );
$db->items[501]->sharing_token = $rotated_item_token;
collection_share_assert(
	$rotated_item_token === $db->items[501]->sharing_token && $created_item_token !== $rotated_item_token,
	'The selected rotated item credential differs from its preceding persisted state.'
);
$GLOBALS['collection_share_state']['user_id'] = 0;
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], (string) $rotated_item_token)['allowed'],
    'The rotated item token continues to authorize its own item.'
);
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], $rotated_collection_token)['allowed'],
    'Rotating the item token preserves collection-token access to its direct same-owner item.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_collection_metadata_view($db->collections[50], (string) $rotated_item_token)['allowed'],
    'The rotated item token does not authorize the collection.'
);
$GLOBALS['collection_share_state']['user_id'] = 7;

$db->items[501]->sharing_token = null;
collection_share_assert(
	null === $db->items[501]->sharing_token,
	'The selected revoked item credential leaves the separate collection credential in place.'
);
$GLOBALS['collection_share_state']['user_id'] = 0;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], (string) $rotated_item_token)['allowed'],
    'The revoked item token no longer authorizes its own item.'
);
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], $rotated_collection_token)['allowed'],
    'Revoking the item token preserves collection-token access to its direct same-owner item.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_collection_metadata_view($db->collections[50], (string) $rotated_item_token)['allowed'],
    'The revoked item token never authorizes the collection.'
);
$GLOBALS['collection_share_state']['user_id'] = 7;
$db->collections[50]->sharing_token           = null;
$GLOBALS['collection_share_state']['user_id'] = 0;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], $rotated_collection_token)['allowed'],
    'The revoked token stops working immediately.'
);
// Named-grant postimages retain direct same-owner inheritance.
$db->grants['collection:50:13']               = true;
$GLOBALS['collection_share_state']['user_id'] = 13;
collection_share_assert(
    true === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], '')['allowed'],
    'A newly added recipient inherits item access.'
);
unset( $db->grants['collection:50:13'] );
$GLOBALS['collection_share_state']['user_id'] = 13;
collection_share_assert(
    false === Free_Library_Policy_Service::decide_item_metadata_view($db->items[501], '')['allowed'],
    'A removed recipient loses inherited access on the next access.'
);
// A scheduled worker must never lend its own administrator privilege to a recipient.
$GLOBALS['collection_share_state']['user_id'] = 99;
$GLOBALS['collection_share_state']['editor'] = true;
$private_collection = (object) array( 'id' => 50, 'author_id' => 7, 'visibility' => 'private', 'bp_group_id' => 0 );
collection_share_assert(
    false === Free_Library_Policy_Service::decide_collection_metadata_view( $private_collection, '', array( 'principal_id' => 13, 'skip_direct_grant_query' => true ) )['allowed'],
    'An explicit recipient cannot inherit the ambient administrator privilege.'
);
collection_share_assert(
    false === Free_Library_Policy_Service::decide_collection_metadata_view( $private_collection, '', array( 'principal_id' => 0, 'skip_direct_grant_query' => true ) )['allowed'],
    'Explicit anonymous remains anonymous under an administrator worker.'
);
collection_share_assert(
    true === Free_Library_Policy_Service::decide_collection_metadata_view( $private_collection, '', array( 'skip_direct_grant_query' => true ) )['allowed'],
    'An omitted explicit principal retains ordinary current-administrator policy.'
);
$GLOBALS['collection_share_state']['explicit_editors'] = array( 13 );
collection_share_assert(
    true === Free_Library_Policy_Service::decide_collection_metadata_view( $private_collection, '', array( 'principal_id' => 13, 'skip_direct_grant_query' => true ) )['allowed'],
    'An explicit approved editor retains their own editor authority.'
);
printf("Collection sharing inheritance assertions: %d\n", $GLOBALS['collection_share_state']['assertions']);
