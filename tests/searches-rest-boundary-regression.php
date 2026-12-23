<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['searches_rest_logged_in'] = true;
$GLOBALS['searches_rest_editor'] = false;
$GLOBALS['searches_rest_routes'] = [];
$GLOBALS['searches_rest_assertions'] = 0;
$GLOBALS['searches_rest_access_calls'] = [];
$GLOBALS['searches_rest_principal_reads'] = 0;
$GLOBALS['searches_rest_input_effects']   = array();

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
    public function __construct(private $data, private int $status = 200) {}
    public function get_data() { return $this->data; }
    public function get_status(): int { return $this->status; }
}

final class WP_REST_Server {
    public const READABLE = 'READABLE';
    public const CREATABLE = 'CREATABLE';
}

final class Searches_REST_Boundary_Request {
    public function __construct(private array $params = []) {}
    public function get_param(string $key) { return $this->params[$key] ?? null; }
}

final class Free_Library_REST_API {
    public static function instance(): self { return new self(); }
    public function get_namespace(): string { return 'free-library/v1'; }
}

final class Free_Library_Database {
	public static function instance(): self {
		$GLOBALS['searches_rest_input_effects'][] = 'manager';
		return new self();
	}
	public function get_table_name( string $name ): string {
		$GLOBALS['searches_rest_input_effects'][] = 'table';
		return 'wp_free_library_' . $name;
	}
}

final class Searches_REST_Boundary_WPDB {
	/**
	 * Native diagnostic privacy for required policy reads.
	 *
	 * @var bool
	 */
	private bool $policy_suppressed = false;

	/**
	 * Last rows from an acknowledged synthetic native SELECT.
	 *
	 * @var list<stdClass>
	 */
	public array $last_result = array();

    public string $last_error = '';
    public array $authors = [];
    public array $candidate_items = [];
    public array $legacy_items = [];
    public mixed $items = [];
	/** Selected item candidate read failure mode.
	 *
	 * @var string
	 */
	public string $item_fault = '';

    public array $prepared = [];
    public array $queries = [];
    public array $writes = [];
    public ?string $fail_on = null;

    public function reset(): void {
        $this->last_error = '';
        $this->authors = [];
        $this->candidate_items = [];
        $this->legacy_items = [];
        $this->items = [];

		$this->item_fault = '';

        $this->prepared = [];
        $this->queries = [];
        $this->writes = [];
        $this->fail_on = null;
    }

	public function esc_like( string $value ): string {
		$GLOBALS['searches_rest_input_effects'][] = 'esc_like';
		return addcslashes( $value, '\\%_' );
	}

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @param mixed  ...$args Native bindings.
	 * @return mixed Native fixture result.
	 * @throws RuntimeException For the selected preparation fault.
	 */
	public function prepare( string $query, ...$args ): mixed {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		if ( str_contains( $query, 'SELECT DISTINCT i.id' ) ) {
			if ( 'prepare_throw' === $this->item_fault ) {
				throw new RuntimeException( 'private item prepare failure' );
			}
			if ( 'prepare_empty' === $this->item_fault ) {
				return '';
			}
			if ( 'prepare_null' === $this->item_fault ) {
				return null;
			}
			if ( 'prepare_false' === $this->item_fault ) {
				return false;
			}
		}
		$this->prepared[] = array(
			'query' => $query,
			'args'  => $args,
		);
		$rendered         = $query;
		foreach ( $args as $arg ) {
			$replacement = is_int( $arg ) || ctype_digit( (string) $arg )
				? (string) (int) $arg
				: "'" . addslashes( (string) $arg ) . "'";
			$rendered    = preg_replace_callback(
				'/%[ids]/',
				static function ( array $parts ) use ( $arg, $replacement ): string {
					return '%i' === $parts[0] ? '`' . str_replace( '`', '``', (string) $arg ) . '`' : $replacement;
				},
				$rendered,
				1
			) ?? $rendered;
		}
		return $rendered;
	}

    public function get_results(string $query): mixed {
        $this->queries[] = $query;
        $this->last_error = '';
		if ( preg_match( '/\ba\.(?:photo_id|photo_gdrive_id)\b/', $query ) ) {
			$this->last_error = 'retired author image column queried';
			return array();
		}
        $kind = $this->query_kind($query);
		if ( 'items' === $kind && 'read_throw' === $this->item_fault ) {
			throw new RuntimeException( 'private item read failure' );
		}
        if ( $this->fail_on === $kind ) {
            $this->last_error = 'forced SQL failure for ' . $kind;
            return [];
        }
        if ( 'canonical' === $kind ) {
            $rows = $this->authors;
            if ( str_contains( $query, 'ar_author_search' ) ) {
                $visible_author_ids = [];
                foreach ( $this->candidate_items as $candidate_item ) {
                    if ( ! is_object( $candidate_item ) ) {
                        continue;
                    }
                    $author_id = (int) ( $candidate_item->matched_author_id ?? 0 );
                    $parent_id = (int) ( $candidate_item->parent_id ?? 0 );
                    $accessible = ! property_exists( $candidate_item, 'accessible' ) || $candidate_item->accessible;
                    // The ordinary policy admits top-level works and the
                    // member's own nested works; collection grants stay
                    // top-level-only inside their SQL clause.
                    $ordinary = $accessible && ( 0 === $parent_id || 7 === (int) ( $candidate_item->author_id ?? 0 ) );
                    $projection = Free_Library_LMS_Projection_Classifier::classify( $candidate_item );
                    $kind       = $projection['kind'];
                    $refined    = str_contains( $query, 'i.id NOT IN' ) || str_contains( $query, 'OR i.id IN' );
                    if ( in_array( $kind, array( 'standalone', 'linked' ), true ) ) {
                        if ( $ordinary ) {
                            $visible_author_ids[ $author_id ] = true;
                        }
                    } elseif ( 'owned' === $kind ) {
                        if ( ! $refined ) {
                            // The first read knows nothing of LMS authority.
                            $visible_author_ids[ $author_id ] = true;
                        } else {
                            $decision = Free_Library_LMS_Adapter::authorize_projection( (int) $projection['course_id'], 'overview', null );
                            if ( 'allow' === $decision['decision'] ) {
                                $visible_author_ids[ $author_id ] = true;
                            }
                        }
                    } elseif ( ! $refined ) {
                        $visible_author_ids[ $author_id ] = true;
                    }
                }
                $rows = array_values( array_filter( $rows, static fn ( $author ): bool => isset( $visible_author_ids[ (int) $author->id ] ) ) );
            }
            usort( $rows, static fn ( $left, $right ): int => 0 !== strcasecmp( $left->name, $right->name ) ? strcasecmp( $left->name, $right->name ) : ( (int) $left->id <=> (int) $right->id ) );
            return array_slice( $rows, 0, 50 );
        }
        if ( 'lms_potential' === $kind ) {
            return array_values(
                array_filter(
                    $this->candidate_items,
                    static function ( $candidate_item ): bool {
                        if ( ! is_object( $candidate_item ) ) {
                            return false;
                        }
                        $extra = $candidate_item->extra_data ?? '';
                        return ! in_array( $candidate_item->lms_mode ?? 0, array( 0, 1, '0', '1' ), true )
                            || ( is_array( $extra ) && ( array_key_exists( 'lms_course_id', $extra ) || array_key_exists( 'lms_sync_mode', $extra ) || array_key_exists( 'lms_entity_type', $extra ) ) )
                            || ( is_string( $extra ) && str_contains( $extra, 'lms_course_id' ) );
                    }
                )
            );
        }
        if ( 'items' === $kind ) {
            $rows = $this->items;
            // Mirror the controller's unlisted predicate so a member's item
            // lookup is exercised as SQL would run it, including the bound user.
            if ( preg_match( '/\(i\.is_unlisted = 0 OR i\.author_id = (\d+)\)/', $query, $unlisted_match ) ) {
                $member = (int) $unlisted_match[1];
                $rows   = array_values(
                    array_filter(
                        $rows,
                        static fn ( $row ): bool => ! is_object( $row ) || empty( $row->is_unlisted ) || (int) ( $row->author_id ?? 0 ) === $member
                    )
                );
            }
            return array_slice(
                $rows,
                0,
                preg_match( '/LIMIT (\d+)/', $query, $limit_match ) ? (int) $limit_match[1] : 10,
                true
            );
        }
        return match ( $kind ) {
            'candidate' => $this->candidate_items,
            'legacy' => $this->legacy_items,
            default => [],
        };
    }

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function get_col( string $query ): array {
		$this->queries[]  = $query;
		$query            = preg_replace_callback( "/'(?:[^'\\\\]|\\\\.)*'|`(wp_free_library_collection_relationships|wp_free_library_collections|wp_free_library_shared_access)`/", static fn( array $parts ): string => $parts[1] ?? $parts[0], $query );
		$this->last_error = '';
		return array();
	}

    public function get_var(string $query) {
        unset( $query );
        $this->last_error = 'policy_diagnostic' === $this->item_fault ? 'private policy SQL diagnostic' : '';
        return null;
    }

    public function insert(string $table, array $data): int|false {
        $this->writes[] = [ 'operation' => 'insert', 'table' => $table, 'data' => $data ];
        return 1;
    }

    public function update(string $table, array $data, array $where): int|false {
        $this->writes[] = [ 'operation' => 'update', 'table' => $table, 'data' => $data, 'where' => $where ];
        return 1;
    }

    public function delete(string $table, array $where): int|false {
        $this->writes[] = [ 'operation' => 'delete', 'table' => $table, 'where' => $where ];
        return 1;
    }

    private function query_kind(string $query): string {
        if ( str_contains( $query, 'SELECT DISTINCT i.id, i.lms_mode, i.extra_data' ) ) return 'lms_potential';
        if ( str_contains($query, 'SELECT DISTINCT a.id') ) return 'canonical';
        if ( str_contains($query, 'matched_author_id') ) return 'candidate';
        if ( str_contains($query, 'item_author') ) return 'legacy';
        if ( str_contains($query, 'SELECT DISTINCT i.id') ) return 'items';
        return 'unknown';
    }

	/**
	 * Preserve the native error-suppression protocol for policy SELECTs.
	 *
	 * @param bool $value New suppression mode.
	 * @return bool Previous mode.
	 */
	public function suppress_errors( bool $value ): bool {
		$previous                = $this->policy_suppressed;
		$this->policy_suppressed = $value;
		return $previous;
	}

	/**
	 * Acknowledge only exact native SELECT projections used by item policy.
	 *
	 * @param string $query Prepared SQL.
	 * @return int|false Native row count or query refusal.
	 */
	public function query( string $query ): int|false {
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
			$this->get_var( $query );
			if ( '' !== $this->last_error ) {
				return false; }
			$this->last_result = array();
			return 0;
		}
		$this->last_error = 'Unexpected synthetic policy SELECT.';
		return false;
	}
}

function register_rest_route($namespace, $route, $handlers): void {
    foreach ( $handlers as $handler ) {
        $GLOBALS['searches_rest_routes'][] = [
            'namespace' => $namespace,
            'route' => $route,
            'method' => $handler['methods'],
            'callback' => is_array($handler['callback']) ? $handler['callback'][1] : $handler['callback'],
            'permission' => is_array($handler['permission_callback']) ? $handler['permission_callback'][1] : $handler['permission_callback'],
        ];
    }
}

function __($value, $domain = null): string { return (string) $value; }
function is_user_logged_in(): bool { return ! empty($GLOBALS['searches_rest_logged_in']); }
function free_library_is_editor_or_admin(): bool {
	$GLOBALS['searches_rest_input_effects'][] = 'authority';
	return ! empty( $GLOBALS['searches_rest_editor'] );
}
function free_library_current_user_has_member_access(): bool {
    $GLOBALS['searches_rest_access_calls'][] = [ 'operation' => 'canonical' ];
    return true;
}
function get_current_user_id(): int {
    $GLOBALS['searches_rest_principal_reads']++;
    return 7;
}
function sanitize_text_field( $value ): string {
	$GLOBALS['searches_rest_input_effects'][] = 'sanitize';
	return trim( strip_tags( (string) $value ) );
}
function wp_unslash( $value ) {
	$GLOBALS['searches_rest_input_effects'][] = 'unslash';
	return $value;
}
function wp_list_pluck(array $list, string $field): array {
    return array_map(static fn($item) => is_object($item) ? ($item->{$field} ?? null) : ($item[$field] ?? null), $list);
}
function esc_attr($value): string { return htmlspecialchars((string) $value, ENT_QUOTES, 'UTF-8'); }
function wp_trim_words($value, $number): string { return (string) $value; }
/** Reject the retired attachment-photo fallback.
 *
 * @param int   $id Attachment ID.
 * @param array $size Requested thumbnail size.
 * @return void
 * @throws RuntimeException Whenever the retired fallback is used.
 */
function wp_get_attachment_image_url( $id, $size ) {
	unset( $id, $size );
	throw new RuntimeException( 'Retired author attachment fallback used.' );
}
/** Return the selected host avatar without provider access.
 *
 * @param array $args Requested avatar arguments.
 * @return string
 */
function bp_core_fetch_avatar( $args ): string {
	$GLOBALS['searches_rest_avatar_calls'][] = $args;
	return 'https://example.test/network-avatar.png';
}
/** Resolve only the selected canonical photo in this fixture.
 *
 * @param string $path Selected canonical photo reference.
 * @return string
 */
function free_library_get_local_file_url( $path ): string {
	return 'https://example.test/' . $path;
}
function get_option($name, $default = false) { return $default; }
function get_the_author_meta($field, $user_id): string {
	$GLOBALS['searches_rest_description_calls'][] = array( $field, (int) $user_id );
	return (string) ( $GLOBALS['searches_rest_description'] ?? '' );
}
require_once __DIR__ . '/fixtures/buddypress-profile-visibility.php';
bp_visibility_fixture_reset( 'Bio' );

/**
 * Report the optional xProfile component for biography visibility formatting.
 *
 * @param string $component Requested BuddyPress component.
 * @return bool Whether the synthetic xProfile component is active.
 */
function bp_is_active( $component ): bool {
	return 'xprofile' === $component;
}
/**
 * Return the bounded selected profile-field value.
 *
 * @param array $args Provider arguments.
 * @return string Synthetic profile value.
 */
function bp_get_profile_field_data( $args ): string {
	$GLOBALS['searches_rest_profile_calls'][] = $args;
	return (string) ( $GLOBALS['searches_rest_profile_value'] ?? '' );
}
if ( ! function_exists('mb_substr') ) {
    function mb_substr($value, $start, $length = null) {
        return null === $length ? substr((string) $value, (int) $start) : substr((string) $value, (int) $start, (int) $length);
    }
}

function searches_rest_assert(bool $condition, string $label): void {
    if ( ! $condition ) {
        fwrite(STDERR, "FAIL: {$label}\n");
        exit(1);
    }
    $GLOBALS['searches_rest_assertions']++;
}

function searches_rest_error_is($value, string $message): bool {
    return $value instanceof WP_Error
        && 'db_error' === $value->get_error_code()
        && 500 === (int) ($value->get_error_data()['status'] ?? 0)
        && $message === $value->get_error_message()
        && ! str_contains($value->get_error_message(), 'SQL');
}

function searches_rest_reset_policy_trace(): void {
    $GLOBALS['searches_rest_access_calls'] = [];
    $GLOBALS['searches_rest_principal_reads'] = 0;
}

/** Build one canonical contributor without stored image markers.
 *
 * @param int    $id Contributor ID.
 * @param string $name Contributor name.
 * @return object
 */
function searches_rest_author( int $id, string $name ): object {
	return (object) array(
		'id'              => $id,
		'name'            => $name,
		'author_type'     => 'custom',
		'slug'            => strtolower( $name ),
		'photo_path'      => '',
		'network_user_id' => 0,
		'bio'             => '',
		'override_photo'  => 0,
		'override_bio'    => 0,
	);
}

function searches_rest_item(int $id, bool $accessible, string $item_author = ''): object {
    return (object) [
        'id' => $id,
        'title' => 'Item ' . $id,
        'item_author' => $item_author,
        'status' => 'publish',
        'visibility' => 'private',
        'access_level' => 'default',
        'author_id' => $accessible ? 7 : 0,
        'sharing_token' => '',
        'lms_mode' => 0,
        'extra_data' => '',
        'is_unlisted' => 0,
        'accessible' => $accessible,
		'parent_id'     => 0,
    ];
}

$wpdb = new Searches_REST_Boundary_WPDB();
$GLOBALS['wpdb'] = $wpdb;
// Only the isolated port-fault child substitutes the canonical policy envelope.
// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Native-named isolated policy/gateway test doubles share this existing executable fixture.
if ( 'item-policy-faults' === ( $argv[1] ?? '' ) ) {
	/** Controlled discovery envelope for the isolated caller-port fault cases. */
	final class Free_Library_Policy_Service {
		/** Exact native candidates observed by this isolated port.
		 *
		 * @var array
		 */
		public static array $calls = array();
		/** Selected envelope/fault.
		 *
		 * @var mixed
		 */
		public static mixed $result = null;
		/** Optional decisions by exact candidate occurrence.
		 *
		 * @var array
		 */
		public static array $results = array();
		/** Return the controlled discovery result once for the current candidate.
		 *
		 * @param object $row Admitted raw candidate.
		 * @return mixed Controlled envelope.
		 * @throws RuntimeException For the selected thrown decision.
		 */
		public static function decide_item_discover( $row ) {
			$result        = self::$results[ count( self::$calls ) ] ?? self::$result;
			self::$calls[] = $row->id;
			if ( 'throw' === $result ) {
				throw new RuntimeException( 'private policy failure' );
			}
			if ( 'diagnostic' === $result ) {
				$GLOBALS['wpdb']->last_error = 'private policy diagnostic';
			}
			return $result;
		}
	}
} else {
	/** Finite optional gateway controlling the real canonical LMS authority. */
	final class IARF_LMS_Library_Gateway {
		/** Existing immutable gateway version. */
		public const CONTRACT_VERSION = 1;
		/** Selected native gateway result.
		 *
		 * @var string
		 */
		public static string $decision = 'deny';
		/** Exact projection authority calls.
		 *
		 * @var array
		 */
		public static array $calls = array();
		/** Return the existing gateway contract version.
		 *
		 * @return int
		 */
		public static function contract_version() {
			return 1; }
		/** Return a healthy finite readiness envelope.
		 *
		 * @return array
		 */
		public static function readiness() {
			return array(
				'contract_version'     => 1,
				'ready'                => true,
				'status'               => 'ready',
				'reason'               => 'fixture_ready',
				'installed_db_version' => '1',
				'required_db_version'  => '1',
			);
		}
		/** Return only the selected synthetic gateway authority.
		 *
		 * @param int      $course_id Owning course.
		 * @param string   $action Canonical projection operation.
		 * @param int|null $user_id Current principal.
		 * @return array
		 */
		public static function authorize_projection( $course_id, $action, $user_id = null ) {
			self::$calls[] = array( $course_id, $action, $user_id );
			return array(
				'contract_version'      => 1,
				'decision'              => self::$decision,
				'reason'                => 'fixture_decision',
				'course_id'             => $course_id,
				'published_revision_id' => 1,
			);
		}
		/** Keep the required optional canonical URL capability available.
		 *
		 * @param int $course_id Owning course.
		 * @param int $user_id Current principal.
		 * @return array
		 */
		public static function canonical_url( $course_id, $user_id = 0 ) {
			unset( $course_id, $user_id );
			return array( 'url' => '' );
		}
	}
	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-searches-controller.php';

if ( 'item-policy-faults' === ( $argv[1] ?? '' ) ) {
	$controller = new Free_Library_REST_Searches_Controller();
	$valid      = array(
		'schema_version' => 1,
		'allowed'        => true,
		'operation'      => 'discover',
		'subject'        => array(
			'kind' => 'item',
			'id'   => 22,
		),
	);
	$bad        = array(
		null,
		false,
		(object) $valid,
		'throw',
		'diagnostic',
		array_replace( $valid, array( 'allowed' => 1 ) ),
		array_replace( $valid, array( 'schema_version' => '1' ) ),
		array_replace( $valid, array( 'operation' => 'view' ) ),
		array_replace(
			$valid,
			array(
				'subject' => array(
					'kind' => 'item',
					'id'   => 23,
				),
			)
		),
		array_replace(
			$valid,
			array(
				'subject' => array(
					'kind' => 'item',
					'id'   => '22',
				),
			)
		),
		array_replace(
			$valid,
			array(
				'subject' => array(
					'kind' => 'collection',
					'id'   => 22,
				),
			)
		),
	);
	foreach ( $bad as $decision ) {
		$wpdb->reset();
		$wpdb->items                         = array( searches_rest_item( 22, true ) );
		Free_Library_Policy_Service::$calls  = array();
		Free_Library_Policy_Service::$result = $decision;
		$result                              = $controller->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
		searches_rest_assert( searches_rest_error_is( $result, 'The item search could not be completed.' ) && array( 22 ) === Free_Library_Policy_Service::$calls && array() === $wpdb->writes, 'Malformed/thrown/diagnostic policy decision never returns partial item results.' );
	}
	foreach ( array( true, false ) as $allowed ) {
		$wpdb->reset();
		$wpdb->items                         = array( searches_rest_item( 22, true ) );
		Free_Library_Policy_Service::$calls  = array();
		Free_Library_Policy_Service::$result = array_replace( $valid, array( 'allowed' => $allowed ) );
		$result                              = $controller->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
		searches_rest_assert( $result instanceof WP_REST_Response && ( $allowed ? array( 22 ) : array() ) === array_column( $result->get_data(), 'id' ) && array( 22 ) === Free_Library_Policy_Service::$calls, 'Exact policy allow/deny is consumed once.' );
	}
	$wpdb->reset();
	$wpdb->items                          = array( searches_rest_item( 22, true ), searches_rest_item( 23, true ) );
	Free_Library_Policy_Service::$calls   = array();
	Free_Library_Policy_Service::$results = array( $valid, 'throw' );
	$result                               = $controller->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
	searches_rest_assert( searches_rest_error_is( $result, 'The item search could not be completed.' ) && array( 22, 23 ) === Free_Library_Policy_Service::$calls, 'Later policy failure discards every earlier admitted DTO.' );
	exit( 0 );
}

$searches_source = file_get_contents(dirname(__DIR__) . '/free-library/includes/rest-api/class-free-library-rest-searches-controller.php');
$author_search_start = strpos($searches_source, 'public function search_authors');
$author_search_end = strpos($searches_source, 'public function search_users', (int) $author_search_start);
$author_search_source = false === $author_search_start || false === $author_search_end
    ? ''
    : substr($searches_source, $author_search_start, $author_search_end - $author_search_start);
searches_rest_assert(false === strpos($author_search_source, 'free_library_can_user_access_item'), 'author-search-does-not-bypass-canonical-discovery-policy');
searches_rest_assert(0 === substr_count($searches_source, 'bp_core_fetch_avatar('), 'searches-controller-delegates-avatar-provider-calls');
searches_rest_assert(0 === substr_count($searches_source, 'bp_get_profile_field_data('), 'searches-controller-delegates-profile-provider-calls');
searches_rest_assert(false !== strpos($searches_source, 'Free_Library_Creator_Presentation_Adapter::thumbnail_avatar_url('), 'searches-controller-uses-thumbnail-presentation-adapter');

$searches = new Free_Library_REST_Searches_Controller();
$searches->register_routes();
$expected_routes = [
    [ '/searches/authors', WP_REST_Server::READABLE, 'search_authors', 'check_logged_in' ],
    [ '/searches/users', WP_REST_Server::READABLE, 'search_users', 'check_logged_in' ],
    [ '/searches/items', WP_REST_Server::READABLE, 'search_items', 'check_logged_in' ],
    [ '/searches/books', WP_REST_Server::READABLE, 'search_books', 'check_logged_in' ],
    [ '/searches/books/import', WP_REST_Server::CREATABLE, 'import_book', 'check_logged_in' ],
    [ '/searches/articles', WP_REST_Server::READABLE, 'search_articles', 'check_logged_in' ],
];
$actual_routes = array_map(static fn(array $route): array => [ $route['route'], $route['method'], $route['callback'], $route['permission'] ], $GLOBALS['searches_rest_routes']);
searches_rest_assert($expected_routes === $actual_routes, 'searches-registers-all-route-method-and-permission-boundaries');

$GLOBALS['searches_rest_logged_in'] = true;
$GLOBALS['searches_rest_editor'] = false;
searches_rest_assert(true === $searches->check_logged_in(null), 'logged-in-search-permission-allows-authenticated-user');
searches_rest_assert(false === $searches->check_editor_admin_caps(null), 'item-search-permission-denies-non-editor');
$wpdb->reset();
$wpdb->items = array( searches_rest_item( 22, true ) );
$member_lookup = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
searches_rest_assert( $member_lookup instanceof WP_REST_Response && array( 22 ) === array_column( $member_lookup->get_data(), 'id' ), 'A signed-in non-editor owner reads their discoverable item through the item lookup route.' );

// An unlisted item is hidden from other members' lookups, stays visible to
// its owner, and editors keep the whole catalogue.
$foreign_unlisted               = searches_rest_item( 30, false );
$foreign_unlisted->author_id     = 8;
$foreign_unlisted->is_unlisted   = 1;
$foreign_unlisted->visibility    = 'public';
$own_unlisted                   = searches_rest_item( 31, true );
$own_unlisted->is_unlisted       = 1;
$wpdb->reset();
$wpdb->items = array( $foreign_unlisted, $own_unlisted );
$member_unlisted = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
searches_rest_assert( $member_unlisted instanceof WP_REST_Response && array( 31 ) === array_column( $member_unlisted->get_data(), 'id' ), 'Another member\'s unlisted item is not returned while the owner keeps their own.' );
$unlisted_prepared = array_values( array_filter( $wpdb->prepared, static fn ( array $entry ): bool => str_contains( $entry['query'], 'SELECT DISTINCT i.id' ) ) );
searches_rest_assert( 1 === count( $unlisted_prepared ) && str_contains( $unlisted_prepared[0]['query'], '(i.is_unlisted = 0 OR i.author_id = %d)' ) && array( '%Item%', 7 ) === $unlisted_prepared[0]['args'], 'The member item lookup binds the current user into the unlisted predicate.' );
$GLOBALS['searches_rest_editor'] = true;
$wpdb->reset();
$wpdb->items = array( $foreign_unlisted, $own_unlisted );
$editor_unlisted = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
searches_rest_assert( $editor_unlisted instanceof WP_REST_Response && array( 30, 31 ) === array_column( $editor_unlisted->get_data(), 'id' ), 'An editor still sees every unlisted item.' );
$GLOBALS['searches_rest_editor'] = false;
$GLOBALS['searches_rest_logged_in'] = false;
searches_rest_assert(false === $searches->check_logged_in(null), 'logged-in-search-permission-denies-anonymous-user');
$GLOBALS['searches_rest_logged_in'] = true;
$GLOBALS['searches_rest_editor'] = true;
searches_rest_assert(true === $searches->check_editor_admin_caps(null), 'item-search-permission-allows-editor');

foreach ( array( 'custom', 'network' ) as $bio_type ) {
	foreach ( array( null, '' ) as $native_bio ) {
		$wpdb->reset();
		$nullable_author                 = searches_rest_author( 10, 'Nullable Biography' );
		$nullable_author->author_type    = $bio_type;
		$nullable_author->bio            = $native_bio;
		$nullable_author->override_bio   = 1;
		$wpdb->authors                   = array( $nullable_author );
		$GLOBALS['searches_rest_editor'] = true;
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- This synthetic formatter regression must fail on PHP diagnostics; the prior handler is restored in finally.
		set_error_handler(
			static function () {
				throw new RuntimeException( 'Unexpected PHP diagnostic during author formatting.' );
			}
		);
		try {
			$result = $searches->search_authors( new Searches_REST_Boundary_Request( array( 'term' => 'Nullable' ) ) );
		} finally {
			restore_error_handler();
		}
		searches_rest_assert( $result instanceof WP_REST_Response && '' === $result->get_data()[0]['bio'], 'Autocomplete nullable/empty canonical biographies retain empty output without PHP deprecations.' );
	}
}

$wpdb->reset();
$bounded_bio_author                 = searches_rest_author( 10, 'Bounded Biography' );
$bounded_bio_author->author_type    = 'network';
$bounded_bio_author->network_user_id = 23;
$bounded_bio_author->bio            = 'Stored search biography';
$wpdb->authors                      = array( $bounded_bio_author );
$GLOBALS['searches_rest_editor']    = true;
try {
	bp_visibility_fixture_choose( 23, 'adminsonly' );
	$GLOBALS['searches_rest_profile_value']      = 'Hidden search biography';
	$GLOBALS['searches_rest_description']        = 'Fallback search biography';
	$GLOBALS['searches_rest_profile_calls']      = array();
	$GLOBALS['searches_rest_description_calls']  = array();
	$hidden_bio_search = $searches->search_authors( new Searches_REST_Boundary_Request( array( 'term' => 'Bounded' ) ) );
	searches_rest_assert( $hidden_bio_search instanceof WP_REST_Response && '' === $hidden_bio_search->get_data()[0]['bio'], 'Author search prints no biography for a profile field hidden from the signed-in reader.' );
	searches_rest_assert( array() === $GLOBALS['searches_rest_description_calls'] && array() === $GLOBALS['searches_rest_profile_calls'], 'Author search skips both the value provider and WordPress fallback for a hidden profile field.' );

	bp_visibility_fixture_reset( 'Bio' );
	$GLOBALS['searches_rest_profile_value']     = '';
	$GLOBALS['searches_rest_description']       = 'Fallback search biography';
	$GLOBALS['searches_rest_profile_calls']     = array();
	$GLOBALS['searches_rest_description_calls'] = array();
	$fallback_bio_search = $searches->search_authors( new Searches_REST_Boundary_Request( array( 'term' => 'Bounded' ) ) );
	searches_rest_assert( $fallback_bio_search instanceof WP_REST_Response && 'Fallback search biography' === $fallback_bio_search->get_data()[0]['bio'], 'Author search keeps the WordPress description fallback for a visible empty profile field.' );
	searches_rest_assert( array( array( 'field' => 'Bio', 'user_id' => 23 ) ) === $GLOBALS['searches_rest_profile_calls'] && array( array( 'description', 23 ) ) === $GLOBALS['searches_rest_description_calls'], 'Author search reads the configured field and requests the fallback once for a visible empty value.' );

	// The profile has no field with the configured name: the WordPress biography shows, as its own field allows.
	foreach ( array( 'public' => 'Fallback search biography', 'adminsonly' => '' ) as $level => $expected_bio ) {
		bp_visibility_fixture_reset( 'Another field' );
		bp_visibility_fixture_add_wordpress_biography( 'Bio (required) ', $level );
		bp_visibility_fixture_new_request();
		$unnamed_bio_search = $searches->search_authors( new Searches_REST_Boundary_Request( array( 'term' => 'Bounded' ) ) );
		searches_rest_assert( $unnamed_bio_search instanceof WP_REST_Response && $expected_bio === $unnamed_bio_search->get_data()[0]['bio'], "Author search shows the WordPress biography for a configured field that does not exist, where its own field is {$level}." );
	}
	bp_visibility_fixture_new_request();
	bp_visibility_fixture_reset( 'Bio' );
} finally {
	unset(
		$GLOBALS['searches_rest_profile_value'],
		$GLOBALS['searches_rest_description'],
		$GLOBALS['searches_rest_profile_calls'],
		$GLOBALS['searches_rest_description_calls']
	);
	$GLOBALS['searches_rest_editor'] = true;
}

foreach ( array( false, true, array(), array( '0' ), new stdClass(), STDIN, INF, NAN ) as $invalid_term ) {
	$wpdb->reset();
	searches_rest_reset_policy_trace();
	$GLOBALS['searches_rest_input_effects'] = array();
	$result                                 = $searches->search_authors( new Searches_REST_Boundary_Request( array( 'term' => $invalid_term ) ) );
	searches_rest_assert(
		$result instanceof WP_Error && 'rest_invalid_param' === $result->get_error_code() && 'Provide a valid author search term.' === $result->get_error_message() && array(
			'status' => 400,
			'field'  => 'term',
		) === $result->get_error_data() && array() === $wpdb->prepared && array() === $wpdb->queries && array() === $wpdb->writes && array() === $GLOBALS['searches_rest_input_effects'] && array() === $GLOBALS['searches_rest_access_calls'] && 0 === $GLOBALS['searches_rest_principal_reads'],
		'Invalid author search inputs refuse before database, authority, policy or formatting work.'
	);
}
foreach ( array( array(), array( 'term' => null ), array( 'term' => '' ), array( 'term' => '   ' ), array( 'term' => '<b></b>' ) ) as $empty_input ) {
	$wpdb->reset();
	searches_rest_reset_policy_trace();
	$GLOBALS['searches_rest_input_effects'] = array();
	$result                                 = $searches->search_authors( new Searches_REST_Boundary_Request( $empty_input ) );
	searches_rest_assert( $result instanceof WP_REST_Response && array() === $result->get_data() && 200 === $result->get_status() && array() === $wpdb->prepared && array() === $wpdb->queries && array() === $GLOBALS['searches_rest_access_calls'] && 0 === $GLOBALS['searches_rest_principal_reads'] && array() === array_diff( $GLOBALS['searches_rest_input_effects'], array( 'sanitize', 'unslash' ) ), 'Absent, null and sanitized-empty author terms stay read-free empty successes.' );
}
foreach ( array( 0.5, ' A\\B ', str_repeat( 'x', 105 ) ) as $valid_term ) {
	$wpdb->reset();
	$result        = $searches->search_authors( new Searches_REST_Boundary_Request( array( 'term' => $valid_term ) ) );
	$expected_term = '%' . addcslashes( substr( trim( (string) $valid_term ), 0, 100 ), '\\%_' ) . '%';
	searches_rest_assert( $result instanceof WP_REST_Response && array( $expected_term, $expected_term ) === $wpdb->prepared[0]['args'], 'Admitted terms retain unslash, sanitization, escaping and the hundred-character limit.' );
}
foreach ( array( 0, '0' ) as $zero_term ) {
	$wpdb->reset();
	$zero_result = $searches->search_authors( new Searches_REST_Boundary_Request( array( 'term' => $zero_term ) ) );
	searches_rest_assert( $zero_result instanceof WP_REST_Response && array( '%0%', '%0%' ) === ( $wpdb->prepared[0]['args'] ?? null ) && str_contains( $wpdb->prepared[0]['query'], 'LIMIT 50' ), 'Literal zero binds both canonical and alias search predicates with the existing bound.' );
}

$wpdb->reset();
$empty_authors = $searches->search_authors(new Searches_REST_Boundary_Request([ 'term' => '' ]));
$empty_items = $searches->search_items(new Searches_REST_Boundary_Request([ 'term' => '' ]));
searches_rest_assert($empty_authors instanceof WP_REST_Response && [] === $empty_authors->get_data() && 200 === $empty_authors->get_status(), 'empty-author-search-retains-empty-success-shape');
searches_rest_assert($empty_items instanceof WP_REST_Response && [] === $empty_items->get_data() && 200 === $empty_items->get_status(), 'empty-item-search-retains-empty-success-shape');
searches_rest_assert([] === $wpdb->queries, 'empty-searches-do-not-query-or-write');

$GLOBALS['searches_rest_editor'] = false;
$wpdb->reset();
$wpdb->authors                = array( searches_rest_author( 10, '0' ) );
$zero_item                    = searches_rest_item( 100, true );
$zero_item->matched_author_id = 10;
$wpdb->candidate_items        = array( $zero_item );
searches_rest_reset_policy_trace();
$zero_result = $searches->search_authors( new Searches_REST_Boundary_Request( array( 'term' => 0 ) ) );
searches_rest_assert( $zero_result instanceof WP_REST_Response && array( 10 ) === array_column( $zero_result->get_data(), 'id' ) && 1 === count( $GLOBALS['searches_rest_access_calls'] ) && 1 === $GLOBALS['searches_rest_principal_reads'], 'Literal zero author search retains canonical discovery policy.' );

$GLOBALS['searches_rest_editor'] = false;
$wpdb->reset();
$wpdb->authors = array( searches_rest_author(10, 'Alice Canonical, Jr.') );
$candidate_item = searches_rest_item(100, true);
$candidate_item->matched_author_id = 10;
$wpdb->candidate_items = [ $candidate_item ];
$wpdb->legacy_items = [ searches_rest_item(101, true, 'Legacy Alice') ];
searches_rest_reset_policy_trace();
$success = $searches->search_authors(new Searches_REST_Boundary_Request([ 'term' => 'Alice' ]));
$labels = array_column($success->get_data(), 'label');
searches_rest_assert($success instanceof WP_REST_Response && 200 === $success->get_status(), 'author-search-success-retains-response-status');
searches_rest_assert(array( 'Alice Canonical, Jr.' ) === $labels && array( 10 ) === array_column($success->get_data(), 'id'), 'author-search-returns-only-visible-canonical-identities');
searches_rest_assert(
    1 === count( $GLOBALS['searches_rest_access_calls'] ),
    'author-search-evaluates canonical candidates through the canonical policy'
);
searches_rest_assert(1 === $GLOBALS['searches_rest_principal_reads'], 'author-search-reads the principal once for the discovery predicate');
searches_rest_assert(
    [ 'id', 'label', 'name', 'value', 'author_type', 'slug', 'photo_url', 'bio' ] === array_keys($success->get_data()[0]),
    'canonical-author-result-retains-response-shape'
);
$author_prepared = $wpdb->prepared[0] ?? array( 'query' => '', 'args' => array() );
searches_rest_assert(
    str_contains( $author_prepared['query'], 'ar_author_search' )
    && str_contains( $author_prepared['query'], 'i.parent_id = 0' )
    && false !== strpos( $author_prepared['query'], 'ORDER BY a.name ASC, a.id ASC LIMIT 50' )
    && array( '%Alice%', '%Alice%', 7, 7 ) === $author_prepared['args'],
    'author-search-uses an ordered bounded query with a bound member discovery predicate'
);
searches_rest_assert([] === $wpdb->writes, 'successful-author-search-has-no-write-side-effects');

// Canonical paths own custom/override photos; host avatars keep their authority.
$GLOBALS['searches_rest_editor'] = true;
foreach ( array( 'canonical', 'retired_only', 'network_avatar', 'network_override' ) as $photo_case ) {
	$wpdb->reset();
	$author                  = searches_rest_author( 10, 'Photo Author' );
	$author->photo_path      = 'canonical/photo.png';
	$author->photo_id        = 88;
	$author->photo_gdrive_id = 'retired-photo-id';
	$author->network_user_id = 23;
	$expected_photo          = 'https://example.test/canonical/photo.png';
	$expected_avatar_calls   = 0;
	if ( 'retired_only' === $photo_case ) {
		$author->photo_path = '';
		$expected_photo     = '';
	} elseif ( 'network_avatar' === $photo_case || 'network_override' === $photo_case ) {
		$author->author_type    = 'network';
		$author->override_photo = 'network_override' === $photo_case ? 1 : 0;
		if ( 'network_avatar' === $photo_case ) {
			$expected_photo        = 'https://example.test/network-avatar.png';
			$expected_avatar_calls = 1;
		}
	}
	$GLOBALS['searches_rest_avatar_calls'] = array();
	$wpdb->authors                         = array( $author );
	$photos                                = $searches->search_authors( new Searches_REST_Boundary_Request( array( 'term' => 'Photo' ) ) );
	searches_rest_assert( $photos instanceof WP_REST_Response && $photos->get_data()[0]['photo_url'] === $expected_photo, $photo_case . '-uses-its-owned-photo-authority' );
	searches_rest_assert( count( $GLOBALS['searches_rest_avatar_calls'] ) === $expected_avatar_calls && array() === $wpdb->writes, $photo_case . '-keeps-avatar-selection-and-read-only-behavior' );
}
$GLOBALS['searches_rest_editor'] = false;

$wpdb->reset();
$wpdb->authors = [ searches_rest_author(10, 'Alice Canonical') ];
$candidate_item = searches_rest_item(100, false);
$candidate_item->matched_author_id = 10;
$wpdb->candidate_items = [ $candidate_item ];
$wpdb->legacy_items = [ searches_rest_item(101, false, 'Legacy Alice') ];
searches_rest_reset_policy_trace();
$hidden = $searches->search_authors(new Searches_REST_Boundary_Request([ 'term' => 'Alice' ]));
searches_rest_assert($hidden instanceof WP_REST_Response && [] === $hidden->get_data(), 'member-author-search-filters-canonical-items-by-visibility');
searches_rest_assert(
    1 === count( $GLOBALS['searches_rest_access_calls'] ),
    'denied-canonical-author-candidate-uses-the-discovery-scope'
);
searches_rest_assert(1 === $GLOBALS['searches_rest_principal_reads'], 'denied-author-search-reads-the-principal-once-for-discovery');

$wpdb->reset();
$wpdb->authors = [
    searches_rest_author(10, 'Beta Author'),
    searches_rest_author(11, 'Alice Author'),
];
$canonical_candidate = searches_rest_item(201, true);
$canonical_candidate->matched_author_id = 10;
$second_canonical_candidate = searches_rest_item(202, true);
$second_canonical_candidate->matched_author_id = 11;
$wpdb->candidate_items = [ $canonical_candidate, $second_canonical_candidate ];
$wpdb->legacy_items = [
    searches_rest_item(301, true, 'Alice Author, Gamma Author'),
    searches_rest_item(302, true, 'Beta Author, Delta Author'),
];
searches_rest_reset_policy_trace();
$ordered = $searches->search_authors(new Searches_REST_Boundary_Request([ 'term' => 'Author' ]));
searches_rest_assert(
    [ 'Alice Author', 'Beta Author' ] === array_column($ordered->get_data(), 'label'),
    'author-search-retains-sorted-canonical-order-without-legacy-text-identities'
);
searches_rest_assert(2 === count($ordered->get_data()), 'author-search-omits-derived-cache-only-names');
searches_rest_assert(
    1 === count( $GLOBALS['searches_rest_access_calls'] )
        && 1 === $GLOBALS['searches_rest_principal_reads'],
    'author-search-compiles-one-member-discovery-scope-for-the-ordered-candidates'
);

$GLOBALS['searches_rest_editor'] = true;
$wpdb->reset();
$empty_author_results = $searches->search_authors(new Searches_REST_Boundary_Request([ 'term' => 'No match' ]));
$empty_item_results = $searches->search_items(new Searches_REST_Boundary_Request([ 'term' => 'No match' ]));
searches_rest_assert($empty_author_results instanceof WP_REST_Response && [] === $empty_author_results->get_data() && 200 === $empty_author_results->get_status(), 'successful-empty-author-query-retains-empty-success-shape');
searches_rest_assert($empty_item_results instanceof WP_REST_Response && [] === $empty_item_results->get_data() && 200 === $empty_item_results->get_status(), 'successful-empty-item-query-retains-empty-success-shape');

$wpdb->reset();
$wpdb->items           = array( searches_rest_item( 22, true ) );
$wpdb->items[0]->id    = '22';
$wpdb->items[0]->title = 'Alpha Book';

$item_success = $searches->search_items(new Searches_REST_Boundary_Request([ 'term' => 'Alpha', 'archetype' => 'book', 'exclude' => [ 7, '8' ] ]));
searches_rest_assert($item_success instanceof WP_REST_Response && 1 === count($item_success->get_data()), 'editor-item-search-retains-successful-results');
$item_prepared = array_values(array_filter($wpdb->prepared, static fn(array $entry): bool => str_contains($entry['query'], 'SELECT DISTINCT i.id')));
searches_rest_assert(1 === count($item_prepared), 'editor-item-search-prepares-the-assembled-query');
searches_rest_assert([ '%Alpha%', 'book', 7, 8 ] === $item_prepared[0]['args'], 'editor-item-search-records-search-archetype-and-exclusion-args');
searches_rest_assert(str_contains($item_prepared[0]['query'], 'i.id NOT IN (%d,%d)'), 'editor-item-search-uses-normalized-exclusion-placeholders');

$GLOBALS['searches_rest_editor'] = false;
$wpdb->reset();
$wpdb->fail_on = 'canonical';
searches_rest_reset_policy_trace();
$canonical_failure = $searches->search_authors(new Searches_REST_Boundary_Request([ 'term' => 'Alice' ]));
searches_rest_assert(searches_rest_error_is($canonical_failure, 'The author search could not be completed.'), 'canonical-author-query-failure-is-a-generic-rest-500');
searches_rest_assert(! is_array($canonical_failure), 'canonical-author-query-failure-emits-no-author-payload');
searches_rest_assert(1 === count($GLOBALS['searches_rest_access_calls']) && 1 === $GLOBALS['searches_rest_principal_reads'], 'member-author-query-compiles-its-discovery-scope-before-running');

// A nested child never makes its contributor discoverable through a
// collection grant, while the member's own nested work stays discoverable.
$GLOBALS['searches_rest_editor'] = false;
$wpdb->reset();
$wpdb->authors = [
	searches_rest_author( 10, 'Granted Child Author' ),
	searches_rest_author( 11, 'Owned Nested Author' ),
];
$granted_child = searches_rest_item( 100, false );
$granted_child->matched_author_id = 10;
$granted_child->parent_id = 555;
$owned_nested = searches_rest_item( 101, true );
$owned_nested->matched_author_id = 11;
$owned_nested->parent_id = 556;
$wpdb->candidate_items = [ $granted_child, $owned_nested ];
searches_rest_reset_policy_trace();
$nested_result = $searches->search_authors( new Searches_REST_Boundary_Request( array( 'term' => 'Author' ) ) );
searches_rest_assert(
	$nested_result instanceof WP_REST_Response && [ 'Owned Nested Author' ] === array_column( $nested_result->get_data(), 'label' ),
	'a granted nested child hides its author but the member own nested item shows its author'
);

// LMS authority matches decide_item_discover(): an owned projection follows
// the gateway and an ambiguous one is never suggested.
$GLOBALS['searches_rest_editor'] = false;
$wpdb->reset();
$wpdb->authors = [
	searches_rest_author( 12, 'LMS Owned Author' ),
	searches_rest_author( 13, 'Ambiguous Author' ),
];
$lms_owned = searches_rest_item( 403, true );
$lms_owned->matched_author_id = 12;
$lms_owned->lms_mode = 1;
$lms_owned->extra_data = [ 'lms_course_id' => 901, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ];
$ambiguous_item = searches_rest_item( 404, true );
$ambiguous_item->matched_author_id = 13;
$ambiguous_item->lms_mode = 1;
$ambiguous_item->extra_data = [ 'lms_course_id' => 902, 'lms_sync_mode' => 'foreign' ];
$wpdb->candidate_items = [ $lms_owned, $ambiguous_item ];
IARF_LMS_Library_Gateway::$decision = 'deny';
$GLOBALS['searches_rest_editor'] = false;
$lms_result = $searches->search_authors( new Searches_REST_Boundary_Request( array( 'term' => 'Author' ) ) );
searches_rest_assert(
	$lms_result instanceof WP_REST_Response && [] === $lms_result->get_data(),
	'a denied owned LMS item and an ambiguous projection reveal no author'
);
searches_rest_assert(
	[] !== array_filter( $wpdb->prepared, static fn ( array $entry ): bool => str_contains( $entry['query'], 'i.id NOT IN' ) ),
	'the author predicate carries the LMS exclusions'
);
IARF_LMS_Library_Gateway::$decision = 'allow';
$wpdb->reset();
$wpdb->authors = [ searches_rest_author( 12, 'LMS Owned Author' ) ];
$wpdb->candidate_items = [ $lms_owned ];
$lms_allowed = $searches->search_authors( new Searches_REST_Boundary_Request( array( 'term' => 'Author' ) ) );
searches_rest_assert(
	$lms_allowed instanceof WP_REST_Response && [ 'LMS Owned Author' ] === array_column( $lms_allowed->get_data(), 'label' ),
	'an allowed owned LMS item keeps its author'
);
IARF_LMS_Library_Gateway::$decision = 'deny';

$GLOBALS['searches_rest_editor'] = true;
$wpdb->reset();
$wpdb->fail_on = 'legacy';
searches_rest_reset_policy_trace();
$without_legacy = $searches->search_authors(new Searches_REST_Boundary_Request([ 'term' => 'Alice' ]));
searches_rest_assert($without_legacy instanceof WP_REST_Response && array() === $without_legacy->get_data() && 200 === $without_legacy->get_status(), 'retired-legacy-query-is-never-required-for-canonical-search');
searches_rest_assert([] === $GLOBALS['searches_rest_access_calls'] && 0 === $GLOBALS['searches_rest_principal_reads'], 'empty-editor-search-needs-no-item-policy-read');

$wpdb->reset();
$wpdb->fail_on = 'items';
$item_failure = $searches->search_items(new Searches_REST_Boundary_Request([ 'term' => 'Alpha' ]));
searches_rest_assert(searches_rest_error_is($item_failure, 'The item search could not be completed.'), 'item-query-failure-stops-the-request');
searches_rest_assert([] === $wpdb->writes, 'database-search-failures-have-no-write-or-import-side-effects');

// An unrelated earlier diagnostic does not suppress a fresh authoritative read.
foreach ( array( array(), array( searches_rest_item( 22, true ) ) ) as $clean_rows ) {
	$wpdb->reset();
	$wpdb->last_error = 'private unrelated earlier failure';
	$wpdb->items      = $clean_rows;
	$result           = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
	searches_rest_assert( $result instanceof WP_REST_Response && count( $clean_rows ) === count( $result->get_data() ) && 1 === count( $wpdb->queries ), 'Fresh nonempty/empty native read replaces a stale inherited diagnostic.' );
}
foreach ( array( new stdClass(), STDIN, array( array() ), array( new stdClass() ), array( STDIN ) ) as $malformed_exclusion ) {
	$wpdb->reset();
	$result = $searches->search_items(
		new Searches_REST_Boundary_Request(
			array(
				'term'    => 'Item',
				'exclude' => $malformed_exclusion,
			)
		)
	);
	searches_rest_assert( $result instanceof WP_Error && 'rest_invalid_param' === $result->get_error_code() && 400 === $result->get_error_data()['status'] && array() === $wpdb->queries && array() === $wpdb->prepared, 'Complex item exclusions refuse before integer casts and database work.' );
}
foreach ( array( null, false, true, 4, 4.5, '', '4', array( null, false, true, 4.5, '04' ) ) as $compatible_exclusion ) {
	$wpdb->reset();
	$result        = $searches->search_items(
		new Searches_REST_Boundary_Request(
			array(
				'term'    => 'Item',
				'exclude' => $compatible_exclusion,
			)
		)
	);
	$expected_args = array( '%Item%' );
	if ( $compatible_exclusion ) {
		array_push( $expected_args, ...array_map( 'intval', (array) $compatible_exclusion ) );
	}
	searches_rest_assert( $result instanceof WP_REST_Response && $expected_args === $wpdb->prepared[0]['args'], 'Scalar/null item exclusion casts retain historical prepared values.' );
}

// Item lookup admission and native rows keep the bounded existing SQL contract.
foreach ( array( null, '', false, 0, '0', '  ', '<b></b>' ) as $empty ) {
	$wpdb->reset();
	$result = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => $empty ) ) );
	searches_rest_assert( $result instanceof WP_REST_Response && array() === $result->get_data() && array() === $wpdb->queries, 'Falsey/sanitized-empty item terms retain empty success.' );
}
foreach ( array( 'term', 'archetype' ) as $field ) {
	foreach ( array( array(), new stdClass(), STDIN, INF, NAN ) as $invalid ) {
		$wpdb->reset();
		$result = $searches->search_items(
			new Searches_REST_Boundary_Request(
				array(
					'term' => 'Item',
					$field => $invalid,
				)
			)
		);
		searches_rest_assert( $result instanceof WP_Error && 'rest_invalid_param' === $result->get_error_code() && 400 === $result->get_error_data()['status'] && array() === $wpdb->queries && array() === $wpdb->prepared, 'Malformed consumed item lookup input refuses before string or database operations.' );
	}
}
foreach ( array(
	null,
	false,
	(object) array(),
	array( null ),
	array(
		(object) array(
			'id'    => 22,
			'title' => 'Partial',
		),
	),
	array( 4 => searches_rest_item( 22, true ) ),
	array_fill( 0, 11, searches_rest_item( 22, true ) ),
) as $invalid_rows ) {
	$wpdb->reset();
	$wpdb->items = $invalid_rows;
	$result      = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
	searches_rest_assert( searches_rest_error_is( $result, 'The item search could not be completed.' ) && array() === $wpdb->writes, 'Only a complete bounded native candidate list is a successful required read.' );
}
foreach ( array( 0, -1, '01', '22.0', true, 22.0, '9007199254740992', '18446744073709551615' ) as $invalid_id ) {
	$wpdb->reset();
	$row         = searches_rest_item( 22, true );
	$row->id     = $invalid_id;
	$wpdb->items = array( $row );
	$result      = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
	searches_rest_assert( searches_rest_error_is( $result, 'The item search could not be completed.' ), 'Unsafe/noncanonical native item identity cannot reach the DTO.' );
}
foreach ( array( 'extra_data', 'lms_mode', 'title', 'status', 'visibility', 'access_level', 'author_id', 'sharing_token', 'is_unlisted', 'parent_id' ) as $field ) {
	$wpdb->reset();
	$row = searches_rest_item( 22, true );
	unset( $row->$field );
	$wpdb->items = array( $row );
	$result      = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
	searches_rest_assert( searches_rest_error_is( $result, 'The item search could not be completed.' ), 'An omitted selected policy field never implies standalone authority.' );
}
$wpdb->reset();
$wpdb->items = array( searches_rest_item( 22, true ), searches_rest_item( 22, true ) );
$result      = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
searches_rest_assert( searches_rest_error_is( $result, 'The item search could not be completed.' ), 'Duplicate native candidates cannot become partial DTOs.' );
foreach ( array( 'read_throw', 'prepare_throw', 'prepare_empty', 'prepare_null', 'prepare_false' ) as $fault ) {
	$wpdb->reset();
	$wpdb->item_fault = $fault;
	$result           = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
	searches_rest_assert( searches_rest_error_is( $result, 'The item search could not be completed.' ), 'Thrown required reads and failed preparation retain a generic item-search500.' );
}
$wpdb->reset();
$row            = searches_rest_item( 22, true );
$row->id        = '22';
$row->title     = 'Zażółć ' . chr( 92 ) . 'quoted' . chr( 92 ) . ' / 東京';
$wpdb->items    = array( $row );
$expected_title = stripslashes( $row->title );
$result         = $searches->search_items(
	new Searches_REST_Boundary_Request(
		array(
			'term'    => 12.5,
			'exclude' => '8',
		)
	)
);
searches_rest_assert(
	$result instanceof WP_REST_Response && array(
		array(
			'id'    => 22,
			'label' => $expected_title,
			'value' => $expected_title,
		),
	) === $result->get_data(),
	'Native string identity and Unicode/slashes produce copied exact DTO strings.'
);
$prepared = $wpdb->prepared[0];
searches_rest_assert( array( '%12.5%', 8 ) === $prepared['args'] && str_contains( $prepared['query'], "i.status = 'publish'" ) && str_contains( $prepared['query'], 'i.parent_id = 0' ) && str_ends_with( $prepared['query'], ' ORDER BY i.date_created DESC, i.id DESC LIMIT 50' ) && 1 === substr_count( $prepared['query'], ' LIKE ' ), 'Item lookup retains prepared title-only published-root scalar exclusion and the ordered fifty-candidate window.' );
$selected_columns = array();
$ordered_columns  = array();
if ( preg_match( '/SELECT DISTINCT (.+?) FROM /s', (string) $prepared['query'], $selected_match ) ) {
	$selected_columns = array_map( 'trim', explode( ',', $selected_match[1] ) );
}
if ( preg_match( '/ORDER BY (.+?) LIMIT /s', (string) $prepared['query'], $ordered_match ) ) {
	$ordered_columns = array_map(
		static fn ( string $term ): string => (string) preg_replace( '/\s+(?:ASC|DESC)$/i', '', trim( $term ) ),
		explode( ',', $ordered_match[1] )
	);
}
searches_rest_assert( array() !== $ordered_columns && array() === array_diff( $ordered_columns, $selected_columns ), 'Every ordered column of the DISTINCT item lookup is selected, so MySQL 8 cannot reject it with 3065.' );

// Eleven hidden matches ahead of one visible match still leave the visible one
// inside the ordered candidate window the policy filter reads.
$GLOBALS['searches_rest_editor'] = false;
$wpdb->reset();
$wpdb->items = array_merge(
	array_map( static fn ( int $index ): object => searches_rest_item( 600 + $index, false ), range( 1, 11 ) ),
	array( searches_rest_item( 700, true ) )
);
$windowed = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
searches_rest_assert(
	$windowed instanceof WP_REST_Response && array( 700 ) === array_column( $windowed->get_data(), 'id' ),
	'a visible match behind the ten-row window is still suggested'
);
$GLOBALS['searches_rest_editor'] = true;
$wpdb->reset();
$wpdb->items = array_merge(
	array_map( static fn ( int $index ): object => searches_rest_item( 800 + $index, true ), range( 1, 12 ) )
);
$capped = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
searches_rest_assert(
	$capped instanceof WP_REST_Response
	&& 10 === count( $capped->get_data() )
	&& range( 801, 810 ) === array_column( $capped->get_data(), 'id' ),
	'the policy filter stops after ten admitted suggestions'
);
foreach ( array( 'allow', 'deny', 'unavailable' ) as $decision ) {
	$wpdb->reset();
	$row           = searches_rest_item( 22, true );
	$row->lms_mode = '1';
// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fixed synthetic JSON in the standalone WordPress-free fixture.
	$row->extra_data                    = json_encode(
		array(
			'lms_course_id'   => 901,
			'lms_sync_mode'   => 'owned',
			'lms_entity_type' => 'course',
		)
	);
	$wpdb->items                        = array( $row );
	IARF_LMS_Library_Gateway::$decision = $decision;
	IARF_LMS_Library_Gateway::$calls    = array();
	$result                             = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
	searches_rest_assert( $result instanceof WP_REST_Response && ( 'allow' === $decision ? array( 22 ) : array() ) === array_column( $result->get_data(), 'id' ) && array( array( 901, 'overview', 7 ) ) === IARF_LMS_Library_Gateway::$calls, 'Real canonical policy evaluates LMS before editor authority exactly once: ' . $decision );
}
$wpdb->reset();
$row           = searches_rest_item( 22, true );
$row->lms_mode = '1';
// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Fixed synthetic JSON in the standalone WordPress-free fixture.
$row->extra_data                 = json_encode( array( 'lms_course_id' => 901 ) );
$wpdb->items                     = array( $row );
IARF_LMS_Library_Gateway::$calls = array();
$result                          = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
searches_rest_assert( $result instanceof WP_REST_Response && array() === $result->get_data() && array() === IARF_LMS_Library_Gateway::$calls, 'Ambiguous LMS markers remain excluded before editor shortcut.' );
$wpdb->reset();
$GLOBALS['searches_rest_editor'] = false;
$wpdb->items                     = array( searches_rest_item( 22, false ) );
$wpdb->item_fault                = 'policy_diagnostic';
$result                          = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
searches_rest_assert( searches_rest_error_is( $result, 'The item search could not be completed.' ), 'A required canonical policy SQL diagnostic cannot become an ordinary denied item.' );
$wpdb->reset();
$GLOBALS['searches_rest_editor'] = true;
$row                             = searches_rest_item( 22, true );
$row->id                         = '9007199254740991';
$wpdb->items                     = array( $row );
$wpdb->suppress_errors( true );
$result = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => str_repeat( 'α', 120 ) ) ) );
searches_rest_assert( $result instanceof WP_REST_Response && 9007199254740991 === $result->get_data()[0]['id'] && true === $wpdb->suppress_errors( false ) && array( '%' . mb_substr( str_repeat( 'α', 120 ), 0, 100 ) . '%' ) === $wpdb->prepared[0]['args'], 'Maximum safe identity, caller suppression and the existing100-character term bound remain exact.' );
foreach ( array(
	'title'       => array(),
	'extra_data'  => array(),
	'lms_mode'    => false,
	'author_id'   => 'unsafe',
	'is_unlisted' => true,
	'parent_id'   => null,
) as $field => $malformed ) {
	$wpdb->reset();
	$row         = searches_rest_item( 22, true );
	$row->$field = $malformed;
	$wpdb->items = array( $row );
	$result      = $searches->search_items( new Searches_REST_Boundary_Request( array( 'term' => 'Item' ) ) );
	searches_rest_assert( searches_rest_error_is( $result, 'The item search could not be completed.' ) && false === $wpdb->suppress_errors( false ), 'Malformed native consumed fields fail without changing caller suppression.' );
}
// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- Isolated PHP policy-port fixture, without external I/O.
$process = proc_open(
	array( PHP_BINARY, __FILE__, 'item-policy-faults' ),
	array(
		0 => array( 'pipe', 'r' ),
		1 => array( 'pipe', 'w' ),
		2 => array( 'pipe', 'w' ),
	),
	$pipes
);
searches_rest_assert( is_resource( $process ), 'Isolated item policy-port fault process starts.' );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only this fixture-owned child pipe.
fclose( $pipes[0] );
$child_out   = stream_get_contents( $pipes[1] );
$child_error = stream_get_contents( $pipes[2] );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only this fixture-owned child pipe.
fclose( $pipes[1] );
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close only this fixture-owned child pipe.
fclose( $pipes[2] );
searches_rest_assert( 0 === proc_close( $process ) && '' === $child_out && '' === $child_error, 'Isolated malformed/thrown policy-envelope tests pass without replacing the real policy in normal cases.' );

fwrite(STDOUT, 'searches-rest-boundary-regression: ' . $GLOBALS['searches_rest_assertions'] . " assertions passed\n");
