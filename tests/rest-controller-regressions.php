<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );
define( 'FREE_LIBRARY_PREFIX', 'free_library' );
require_once __DIR__ . '/fixtures/taxonomy/class-free-library-public-cache-completion.php';
require_once __DIR__ . '/fixtures/origins-stand-in.php';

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
    private array $headers = [];

    public function __construct( private $data, private int $status = 200 ) {}
    public function get_data() { return $this->data; }

	/**
	 * Match the Core response data setter used by successful deletion.
	 *
	 * @param mixed $data Response payload.
	 * @return void
	 */
	public function set_data( mixed $data ): void {
		$this->data = $data;
	}

    public function get_status(): int { return $this->status; }
    public function header( string $key, $value ): void { $this->headers[ $key ] = $value; }
    public function get_headers(): array { return $this->headers; }
    public function add_links( array $links ): void { unset( $links ); }
    public function get_links(): array { return array(); }
}

/** Retain the Core namespace property used by constructor qualification. */
class WP_REST_Controller {

	/**
	 * Route namespace assigned by each concrete controller.
	 *
	 * @var string
	 */
	protected $namespace = '';
}

final class WP_REST_Server {
    public const READABLE = 'GET';
    public const CREATABLE = 'POST';
    public const DELETABLE = 'DELETE';
}

function register_rest_route( $namespace, $route, $args ): void {
    $GLOBALS['rest_controller_regression_routes'][ $route ] = $args;
}

final class Rest_Controller_Regression_Request implements ArrayAccess {
	/**
	 * Capture body/query values, headers and optional separate URL identity.
	 *
	 * @param array      $params Body/query parameters.
	 * @param array      $headers Request headers.
	 * @param array|null $url_params Explicit matched URL map.
	 * @param array|null $json_params Optional separate JSON body parameters.
	 */
	public function __construct( private array $params, private array $headers = array(), private ?array $url_params = null, private ?array $json_params = null ) {}
	/**
	 * Read body/query parameters.
	 *
	 * @return array Request parameters.
	 */
	public function get_params(): array {
		return $this->params; }
	/**
	 * Keep explicit matched URL parameters separate from body/query values.
	 *
	 * @return array Matched route parameters, or the legacy fixture ID default.
	 */
	public function get_url_params(): array {
		return $this->url_params ?? array( 'id' => $this->params['id'] ?? null );
	}
	/**
	 * Read the finite raw body and record the existing observation.
	 *
	 * @return string Request body.
	 */
	public function get_body(): string {
		$GLOBALS['rest_controller_regression_body_reads'] = (int) ( $GLOBALS['rest_controller_regression_body_reads'] ?? 0 ) + 1;
		return (string) ( $this->params['_body'] ?? '' );
	}
	/**
	 * Read the finite JSON parameters.
	 *
	 * @return array Request parameters.
	 */
	public function get_json_params(): array {
		return $this->json_params ?? $this->params; }
	/**
	 * Read one request parameter.
	 *
	 * @param string $key Parameter name.
	 * @return mixed Parameter value.
	 */
	public function get_param( string $key ) {
		return $this->params[ $key ] ?? null; }
	/**
	 * Read a case-insensitive request header.
	 *
	 * @param string $key Header name.
	 * @return string|null Header value.
	 */
	public function get_header( string $key ): ?string {
		foreach ( $this->headers as $header => $value ) {
			if ( 0 === strcasecmp( $header, $key ) ) {
				return (string) $value;
			}
		}
		return null;
	}
	/**
	 * Set one request parameter.
	 *
	 * @param string $key Parameter name.
	 * @param mixed  $value Parameter value.
	 */
	public function set_param( string $key, $value ): void {
		$this->params[ $key ] = $value; }
	/**
	 * Test request parameter presence.
	 *
	 * @param mixed $offset Parameter key.
	 * @return bool Parameter presence.
	 */
	public function offsetExists( mixed $offset ): bool {
		return array_key_exists( (string) $offset, $this->params ); }
	/**
	 * Read one request parameter through the native request ABI.
	 *
	 * @param mixed $offset Parameter key.
	 * @return mixed Parameter value.
	 */
	public function offsetGet( mixed $offset ): mixed {
		return $this->params[ (string) $offset ] ?? null; }
	/**
	 * Set one request parameter through the native request ABI.
	 *
	 * @param mixed $offset Parameter key.
	 * @param mixed $value Parameter value.
	 */
	public function offsetSet( mixed $offset, mixed $value ): void {
		$this->params[ (string) $offset ] = $value; }
	/**
	 * Remove one request parameter.
	 *
	 * @param mixed $offset Parameter key.
	 */
	public function offsetUnset( mixed $offset ): void {
		unset( $this->params[ (string) $offset ] ); }
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Only this required native owner declaration precedes the actual controller in the isolated fixture.
/** Configured receipt and one explicit already-committed fixture effect only. */
final class Free_Library_Sharing_Service {
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
	/**
	 * Recorded exact owner invocations.
	 *
	 * @var array
	 */
	public static array $calls = array();
	/**
	 * Exact receipt, error or throwable selected by the test.
	 *
	 * @var mixed
	 */
	public static mixed $result = null;
	/**
	 * One test-owned zero-argument committed effect.
	 *
	 * @var Closure|null
	 */
	public static ?Closure $effect = null;
	/**
	 * Number of explicit committed effects applied.
	 *
	 * @var int
	 */
	public static int $effects = 0;
	/**
	 * Record orchestration without interpreting or executing sharing intent.
	 *
	 * @param string $kind Selected entity kind.
	 * @param int    $id Matched URL ID.
	 * @param array  $intent Actual normalized intent.
	 * @param int    $actor Captured principal.
	 * @return mixed Deliberately admits malformed receipts for controller checks.
	 * @throws Throwable Selected owner failure.
	 */
	public static function mutate( string $kind, int $id, array $intent, int $actor ): mixed {
		self::$calls[] = array( $kind, $id, $intent, $actor );
		if ( null !== self::$effect ) {
			$effect       = self::$effect;
			self::$effect = null;
			++self::$effects;
			$effect();
		}
		if ( self::$result instanceof Throwable ) {
			throw self::$result;
		}
		return self::$result;
	}
}

final class Rest_Controller_Regression_Item_Write_Service {
    public array $validated = [];
    public array $creates = [];
    public array $updates = [];
	/**
	 * Item identities passed to the injected delete owner.
	 *
	 * @var list<int>
	 */
	public array $deletes = array();
	/**
	 * Configured native-style deletion acknowledgement.
	 *
	 * @var bool
	 */
	public bool $delete_result = true;
	/**
	 * Secret-link policy captured for create calls.
	 *
	 * @var list<bool>
	 */
	public array $create_allow_secret_links = array();
	/**
	 * Secret-link policy captured for update calls.
	 *
	 * @var list<bool>
	 */
	public array $update_allow_secret_links = array();
	/**
	 * Injected writer failure.
	 *
	 * @var WP_Error|null
	 */
	public ?WP_Error $write_error = null;

	/**
	 * Optional real admission seam for selected malformed-credit cases.
	 *
	 * @var callable|null
	 */
	public $validation_callback = null;

    public function validate_item_payload( array $data, int $item_id = 0 ) {
        $this->validated[] = [ $data, $item_id ];
        return is_callable( $this->validation_callback ) ? ( $this->validation_callback )( $data, $item_id ) : true;
    }

	/**
	 * Record an item update and its writer-side secret-link policy.
	 *
	 * @param int   $item_id Item identity.
	 * @param array $data Prepared item fields.
	 * @param mixed $internal_context Unused writer context.
	 * @param bool  $allow_secret_links Whether the writer may create a secret link.
	 * @return int|WP_Error Item identity or the configured failure.
	 */
	public function update_item( int $item_id, array $data, $internal_context = null, bool $allow_secret_links = true ) {
		unset( $internal_context );
		$this->updates[]                   = array( $item_id, $data );
		$this->update_allow_secret_links[] = $allow_secret_links;
		if ( null !== $this->write_error ) {
			return $this->write_error;
		}
		return $item_id;
	}

	/**
	 * Record an item create and its writer-side secret-link policy.
	 *
	 * @param array $data Prepared item fields.
	 * @param mixed $internal_context Unused writer context.
	 * @param bool  $allow_secret_links Whether the writer may create a secret link.
	 * @return int|WP_Error Item identity or the configured failure.
	 */
	public function create_item( array $data, $internal_context = null, bool $allow_secret_links = true ) {
		unset( $internal_context );
		$this->creates[]                   = $data;
		$this->create_allow_secret_links[] = $allow_secret_links;
		if ( null !== $this->write_error ) {
			return $this->write_error;
		}
		return 700 + count( $this->creates );
	}

	/**
	 * Record the unchanged delete selector and configured completion.
	 *
	 * @param int $item_id Selected item identity.
	 * @return bool|WP_Error Existing acknowledgement or writer error.
	 */
	public function delete_item( int $item_id ): bool|WP_Error {
		$this->deletes[] = $item_id;
		return $this->write_error ?? $this->delete_result;
	}
}

final class Rest_Controller_Regression_Item_Read_Service {
    public array $item_reads = [];
	/**
	 * View call arguments.
	 *
	 * @var array
	 */
	public array $view_calls = array();
	/**
	 * Root call arguments.
	 *
	 * @var array
	 */
	public array $root_calls = array();
	/**
	 * Edit call identities.
	 *
	 * @var array
	 */
	public array $edit_calls = array();

	/**
	 * Arguments supplied to the bounded outline read boundary.
	 *
	 * @var array
	 */
	public array $outline_calls = array();

    public array $collection_reads = [];
	/**
	 * Optional complete list result for projection tests.
	 *
	 * @var array<string,mixed>|null
	 */
	public ?array $list_result = null;
    public array|WP_Error $facets_result = [];
    public bool $facets_cacheable = true;
    public array $facet_reads = [];
	/**
	 * Configured localization source row result.
	 *
	 * @var array<string,mixed>|false|null
	 */
	public array|false|null $localization_item_result = array(
		'id'               => 42,
		'title'            => 'Fixture source title',
		'description'      => 'Fixture source description',
		'language_code'    => 'en',
		'content_revision' => 5,
	);
	/**
	 * Configured database diagnostic from the localization source-row read.
	 *
	 * @var string
	 */
	public string $localization_item_error = '';
	/**
	 * Configured localization list response.
	 *
	 * @var array<int,array<string,mixed>>|WP_Error
	 */
	public array|WP_Error $localization_list_result = array();
	/**
	 * Item identifiers passed to localization source-row reads.
	 *
	 * @var array<int,int>
	 */
	public array $localization_item_reads = array();
	/**
	 * Arguments passed to localization list reads.
	 *
	 * @var array<int,array{0:int,1:bool}>
	 */
	public array $localization_list_calls = array();
	/**
	 * Source items passed to hash generation.
	 *
	 * @var array<int,array<string,mixed>>
	 */
	public array $localization_source_hash_calls = array();

	/**
	 * Optional post-save read failure.
	 *
	 * @var WP_Error|null
	 */
	public ?WP_Error $item_error = null;
	/**
	 * Optional complete edit read result.
	 *
	 * @var array<string,mixed>|null
	 */
	public ?array $edit_item = null;
	/**
	 * Whether the post-save read throws.
	 *
	 * @var bool
	 */
	public bool $item_throws = false;

	/**
	 * Read the saved item or inject its response-hydration fault.
	 *
	 * @param int   $item_id Saved item identity.
	 * @param mixed $token Current request share token.
	 * @param mixed $language Requested presentation language.
	 * @return array|WP_Error
	 * @throws RuntimeException For an injected readback failure.
	 */
	public function get_item( int $item_id, $token = '', $language = '' ): array|WP_Error {
		$this->item_reads[] = $item_id;
		$this->view_calls[] = array( $item_id, $token, $language );
		if ( $this->item_throws ) {
			throw new RuntimeException( 'fixture-sensitive-readback-detail' );
		}
		return $this->item_error ?? array( 'id' => $item_id );
	}

	/**
	 * Record an explicitly hierarchy-free item read.
	 *
	 * @param int   $item_id Selected item identity.
	 * @param mixed $token Current request share token.
	 * @param mixed $language Requested presentation language.
	 * @return array|WP_Error Selected root response.
	 */
	public function get_item_root( int $item_id, $token = '', $language = '' ): array|WP_Error {
		$this->root_calls[] = array( $item_id, $token, $language );
		return $this->item_error ?? array(
			'id'                 => $item_id,
			'hierarchy_included' => false,
		);
	}

	/**
	 * Record a complete authorized edit read.
	 *
	 * @param int $item_id Selected item identity.
	 * @return array|WP_Error Complete edit response.
	 */
	public function get_item_for_edit( int $item_id ): array|WP_Error {
		$this->edit_calls[] = $item_id;
		$hook               = $GLOBALS['rest_controller_regression_edit_read_hook'] ?? null;
		if ( is_callable( $hook ) ) {
			$hook( $item_id );
		}
		return $this->item_error ?? ( $this->edit_item ?? array( 'id' => $item_id ) );
	}

	/**
	 * Record exact outline selectors without doing root projection work.
	 *
	 * @param mixed $id Matched parent identity.
	 * @param mixed $cursor Raw opaque cursor.
	 * @param mixed $per_page Raw admitted page size.
	 * @param mixed $token Selected bearer.
	 * @param mixed $language Exact language selector.
	 * @return array|WP_Error Finite page or selected service refusal.
	 */
	public function get_item_outline( $id, $cursor = '', $per_page = 25, $token = '', $language = '' ): array|WP_Error {
		$this->outline_calls[] = array( $id, $cursor, $per_page, $token, $language );
		return $this->item_error ?? array(
			'schema'      => 'free-library.item-outline.v1',
			'parent_id'   => (int) $id,
			'items'       => array(),
			'next_cursor' => null,
		);
	}

	/**
	 * Return the fixture's configured localization source row.
	 *
	 * @param int $item_id Source item identifier.
	 * @return array<string,mixed>|false|null Configured row result.
	 */
	public function get_item_row( int $item_id ): array|false|null {
		$this->localization_item_reads[] = $item_id;
		$GLOBALS['wpdb']->last_error     = $this->localization_item_error;
		return $this->localization_item_result;
	}

	/**
	 * Return the fixture's configured localization list.
	 *
	 * @param int  $item_id        Source item identifier.
	 * @param bool $include_drafts Whether working rows are requested.
	 * @return array<int,array<string,mixed>>|WP_Error Configured list response.
	 */
	public function list_localizations( int $item_id, bool $include_drafts = false ): array|WP_Error {
		$this->localization_list_calls[] = array( $item_id, $include_drafts );
		return $this->localization_list_result;
	}

	/**
	 * Return the fixture's fixed source hash.
	 *
	 * @param array<string,mixed> $item Source item data.
	 * @return string Fixed synthetic hash.
	 */
	public function get_source_hash( array $item ): string {
		$this->localization_source_hash_calls[] = $item;
		return 'fixture-source-hash';
	}

    public function get_items( array $params ): array {
        $ids = array_values( array_map( 'intval', (array) ( $params['include'] ?? [] ) ) );
        $this->collection_reads[] = $params;
        if ( is_array( $this->list_result ) ) {
            return $this->list_result;
        }
        return [
            'data' => array_map( static fn ( $id ) => [ 'id' => $id ], $ids ),
            'total' => count( $ids ),
            'pages' => $ids ? 1 : 0,
        ];
    }

    public function get_facets_with_authority( array $params ) {
        $this->facet_reads[] = $params;
        return $this->facets_result instanceof WP_Error
            ? $this->facets_result
            : [ 'facets' => $this->facets_result, 'cacheable' => $this->facets_cacheable ];
    }
}

final class Free_Library_Database {
    public static function instance(): self { return new self(); }
    public function get_table_name( string $name ): string { return 'wp_free_library_' . $name; }
}

final class Rest_Controller_Regression_DB {
	/**
	 * Current fixture transaction for the real native-state probe.
	 *
	 * @var bool
	 */
	private bool $transaction_active = false;
	/**
	 * Current fixture driver error-suppression mode.
	 *
	 * @var bool
	 */
	private bool $suppressing_errors = false;

	/**
	 * Return the prior suppression mode while admitting the state probe.
	 *
	 * @param bool $suppress Requested driver suppression.
	 * @return bool Previous driver suppression.
	 */
	public function suppress_errors( bool $suppress ): bool {
		$previous                 = $this->suppressing_errors;
		$this->suppressing_errors = $suppress;
		return $previous;
	}

	/**
	 * Last database diagnostic, including malformed fixture values.
	 *
	 * @var mixed
	 */
	public mixed $last_error = '';

    public array $queries = [];
    public array $query_failures = [];
    public int|false $transaction_start_result = 1;
    public int|false $transaction_commit_result = 1;
	/**
	 * Native rows used only by the reorder fixture.
	 *
	 * @var array
	 */
	public array $reorder_rows = array();
	/**
	 * Uncached native reorder query results.
	 *
	 * @var array
	 */
	public array $last_result = array();

    public int|false $reorder_update_result = 1;
    public array $reorder_update_calls = [];
    public int|false $insert_result = 1;
    public array $insert_calls = [];
    public int|false $delete_result = 1;
    public array $delete_calls = [];
    public ?int $slug_id = 91;
    /** @var array<int,array{entity_type:string,entity_id:int,user_id:int}> */
    public array $shared_access_rows = [];
	/**
	 * Raw item-sharing row result for the strict read fixture.
	 *
	 * @var mixed
	 */
	public mixed $item_sharing_row = null;
	/**
	 * Configured recipient query result when its override is enabled.
	 *
	 * @var mixed
	 */
	public mixed $item_sharing_users_result = null;
	/**
	 * Whether to return the configured recipient query result.
	 *
	 * @var bool
	 */
	public bool $item_sharing_users_result_enabled = false;
	/**
	 * Diagnostic override for the item-row read.
	 *
	 * @var mixed
	 */
	public mixed $item_sharing_row_diagnostic = null;
	/**
	 * Whether the item-row diagnostic is overridden.
	 *
	 * @var bool
	 */
	public bool $item_sharing_row_diagnostic_enabled = false;
	/**
	 * Diagnostic override for the recipient read.
	 *
	 * @var mixed
	 */
	public mixed $item_sharing_users_diagnostic = null;
	/**
	 * Whether the recipient diagnostic is overridden.
	 *
	 * @var bool
	 */
	public bool $item_sharing_users_diagnostic_enabled = false;
	/**
	 * Whether the item-row read throws.
	 *
	 * @var bool
	 */
	public bool $item_sharing_row_throws = false;
	/**
	 * Whether the recipient read throws.
	 *
	 * @var bool
	 */
	public bool $item_sharing_users_throws = false;
	/**
	 * Number of strict item-row reads.
	 *
	 * @var int
	 */
	public int $item_sharing_row_reads = 0;
	/**
	 * Number of strict recipient reads.
	 *
	 * @var int
	 */
	public int $item_sharing_users_reads = 0;
	/**
	 * Configured WordPress user lookup results.
	 *
	 * @var array<int,mixed>
	 */
	public array $item_sharing_user_results = array();
	/**
	 * Diagnostic returned immediately after WordPress user lookup.
	 *
	 * @var mixed
	 */
	public mixed $item_sharing_user_diagnostic = null;
	/**
	 * Whether the user lookup diagnostic is overridden.
	 *
	 * @var bool
	 */
	public bool $item_sharing_user_diagnostic_enabled = false;
	/**
	 * Configured avatar lookup results.
	 *
	 * @var array<int,mixed>
	 */
	public array $item_sharing_avatar_results = array();
	/**
	 * Diagnostic returned immediately after avatar lookup.
	 *
	 * @var mixed
	 */
	public mixed $item_sharing_avatar_diagnostic = null;
	/**
	 * Whether the avatar lookup diagnostic is overridden.
	 *
	 * @var bool
	 */
	public bool $item_sharing_avatar_diagnostic_enabled = false;
	/**
	 * User IDs passed to WordPress user lookup.
	 *
	 * @var list<int>
	 */
	public array $item_sharing_user_lookup_calls = array();
	/**
	 * User IDs passed to avatar lookup.
	 *
	 * @var list<int>
	 */
	public array $item_sharing_avatar_lookup_calls = array();

    public ?object $moderation_item = null;
    public int|false $moderation_update_result = 1;
    public int $moderation_updates = 0;
    public array $moderation_update_calls = [];
    public array $collection_grants = [];
    public ?array $stored_collection_ids = null;
    public array $collections = [
        17  => [ 'id' => 17, 'title' => 'Collection 17', 'visibility' => 'private', 'author_id' => 4, 'bp_group_id' => 201 ],
        23  => [ 'id' => 23, 'title' => 'Collection 23', 'visibility' => 'private', 'author_id' => 5, 'bp_group_id' => 203 ],
        99  => [ 'id' => 99, 'title' => 'Collection 99', 'visibility' => 'private', 'author_id' => 6, 'bp_group_id' => 0 ],
        100 => [ 'id' => 100, 'title' => 'Collection 100', 'visibility' => 'public', 'author_id' => 7, 'bp_group_id' => 0 ],
    ];
    public array $collection_queries = [];
    public array $collection_prepared = [];
    public array $prepared = [];
    public array $reading_progress_row = [
        'progress_count' => '2',
        'latest_progress_at' => '2026-08-20 09:00:00',
    ];
    public array $reading_annotation_row = [
        'saved_count' => '4',
        'bookmark_count' => '1',
        'highlight_count' => '1',
        'note_count' => '1',
        'citation_count' => '1',
        'latest_saved_at' => '2026-08-20 10:00:00',
    ];
    public bool $editor = false;

    private function begin_query( string $query ): bool {
        $this->last_error = '';
        $this->queries[] = $query;
        foreach ( $this->query_failures as $fragment => $message ) {
            if ( '' !== (string) $fragment && str_contains( $query, (string) $fragment ) ) {
                $this->last_error = (string) $message;
                return false;
            }
        }
        return true;
    }

    public function prepare( string $query, ...$args ): string {
        if ( 1 === count( $args ) && is_array( $args[0] ) ) {
            $args = $args[0];
        }
        if ( false !== strpos( $query, 'SELECT c.* FROM' ) ) {
            $this->collection_prepared[] = [ 'query' => $query, 'args' => $args ];
        }
        $this->prepared[] = [ $query, $args ];
        foreach ( $args as $arg ) {
			if ( str_contains( $query, '%i' ) ) {
				$query = preg_replace( '/%i/', '`' . (string) $arg . '`', $query, 1 );
				continue;
			}
            $query = preg_replace( '/%d/', (string) (int) $arg, $query, 1 );
            $query = preg_replace( '/%s/', "'" . addslashes( (string) $arg ) . "'", $query, 1 );
        }
        return $query;
    }

    public function get_row( string $query, $output = null ) {
        unset( $output );
		$is_item_sharing_read = str_contains( $query, 'SELECT visibility, sharing_token' );
		if ( $is_item_sharing_read ) {
			++$this->item_sharing_row_reads;
		}
        if ( ! $this->begin_query( $query ) ) {
            return null;
        }
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => 1305 );
		}
        if ( str_contains( $query, 'wp_free_library_reading_progress' ) ) {
            return $this->reading_progress_row;
        }
        if ( str_contains( $query, 'wp_free_library_reading_annotations' ) ) {
            return $this->reading_annotation_row;
        }
		if ( $is_item_sharing_read ) {
			if ( $this->item_sharing_row_throws ) {
				throw new RuntimeException( 'fixture-private-item-sharing-row-marker' );
			}
			if ( $this->item_sharing_row_diagnostic_enabled ) {
				$this->last_error = $this->item_sharing_row_diagnostic;
			}
            if ( is_object( $this->item_sharing_row ) && ! property_exists( $this->item_sharing_row, 'content_revision' ) ) {
                $row                   = clone $this->item_sharing_row;
                $row->content_revision = 4;
                return $row;
            }
            return $this->item_sharing_row;
        }
        return $this->moderation_item;
    }

    public function update( string $table, array $data, array $where, array $formats = [], array $where_formats = [] ): int|false {
        $this->last_error = '';
        if ( array_key_exists( 'menu_order', $data ) ) {
            $this->reorder_update_calls[] = [ 'table' => $table, 'data' => $data, 'where' => $where ];
            if ( false === $this->reorder_update_result ) {
                $this->last_error = 'forced reorder update failure';
            }
			if ( 1 === $this->reorder_update_result && isset( $this->reorder_rows[ $where['id'] ] ) ) {
				$this->reorder_rows[ $where['id'] ]->menu_order = (string) $data['menu_order'];
			}
            return $this->reorder_update_result;
        }
        $this->moderation_updates++;
        $this->moderation_update_calls[] = [
            'data' => $data,
            'where' => $where,
            'formats' => $formats,
            'where_formats' => $where_formats,
        ];
        if ( false === $this->moderation_update_result || 0 === $this->moderation_update_result ) {
            return $this->moderation_update_result;
        }
        if ( $this->moderation_item && isset( $data['status'] ) ) {
            if ( isset( $where['status'] ) && $this->moderation_item->status !== $where['status'] ) {
                return 0;
            }
            $this->moderation_item->status = $data['status'];
        }
        return $this->moderation_update_result;
    }

    public function get_col( string $query ): array {
        if ( ! $this->begin_query( $query ) ) {
            return [];
        }
        if ( str_contains( $query, 'collection_relationships' ) ) {
            if ( str_contains( $query, 'c.bp_group_id > 0' ) || null === $this->stored_collection_ids ) {
                return $this->collection_grants;
            }
            return $this->stored_collection_ids;
        }
        if ( str_contains( $query, "entity_type = 'item'" ) ) {
            preg_match( '/user_id = (\d+)/', $query, $user_matches );
            $user_id = (int) ( $user_matches[1] ?? 0 );
            return array_values( array_map(
                static fn ( array $row ): int => (int) $row['entity_id'],
                array_filter(
                    $this->shared_access_rows,
                    static fn ( array $row ): bool => 'item' === $row['entity_type'] && $user_id === (int) $row['user_id']
                )
            ) );
        }
        return $this->collection_grants;
    }

	/**
	 * Return configured query results for sharing and collection reads.
	 *
	 * @param string $query Prepared SQL query.
	 * @return mixed Result rows or an injected raw result.
	 * @throws LogicException If the expected item-sharing query is malformed.
	 * @throws RuntimeException For an injected item-sharing read failure.
	 */
	public function get_results( string $query ): mixed {
		$is_item_sharing_read = str_contains( $query, "SELECT user_id FROM wp_free_library_shared_access WHERE entity_type = 'item'" );
		if ( $is_item_sharing_read ) {
			++$this->item_sharing_users_reads;
		}
        if ( ! $this->begin_query( $query ) ) {
			return array();
        }
		if ( $is_item_sharing_read ) {
            if ( ! str_contains( $query, "entity_type = 'item'" ) || ! preg_match( '/entity_id = (\d+)/', $query, $entity_matches ) ) {
                throw new LogicException( 'The item sharing-info fixture requires entity_type=item and entity_id predicates.' );
            }
			if ( $this->item_sharing_users_throws ) {
				throw new RuntimeException( 'fixture-private-item-sharing-users-marker' );
			}
			if ( $this->item_sharing_users_diagnostic_enabled ) {
				$this->last_error = $this->item_sharing_users_diagnostic;
			}
			if ( $this->item_sharing_users_result_enabled ) {
				return $this->item_sharing_users_result;
			}
            $entity_id = (int) $entity_matches[1];
            return array_values( array_map(
                static fn ( array $row ): object => (object) [ 'user_id' => (int) $row['user_id'] ],
                array_filter(
                    $this->shared_access_rows,
                    static fn ( array $row ): bool => 'item' === $row['entity_type'] && $entity_id === (int) $row['entity_id']
                )
            ) );
        }
        if ( str_contains( $query, 'SELECT id, bp_group_id FROM' ) ) {
            if ( ! preg_match( '/id IN \(([^)]+)\)/', $query, $matches ) ) {
                return [];
            }
            $ids = array_values( array_filter( array_map( 'intval', explode( ',', $matches[1] ) ) ) );
            return array_values( array_map(
                fn ( $id ) => (object) [
                    'id' => $id,
                    'bp_group_id' => (int) ( $this->collections[ $id ]['bp_group_id'] ?? 0 ),
                ],
                array_filter( $ids, fn ( $id ) => isset( $this->collections[ $id ] ) )
            ) );
        }
        $this->collection_queries[] = $query;
        return $this->visible_collection_rows( $query );
    }

    /** The collection rows a page query returns; the list's count query counts the same rows. */
    private function visible_collection_rows( string $query ): array {
        if ( ! preg_match( '/c\.id IN \(([^)]+)\)/', $query, $matches ) ) {
            return [];
        }
        $ids = array_values( array_filter( array_map( 'intval', explode( ',', $matches[1] ) ) ) );
        $has_member_visibility_predicate = str_contains( $query, "c.visibility = 'public'" )
            && str_contains( $query, 'c.author_id = 101' )
            && str_contains( $query, 'sa.entity_id = c.id' )
            && str_contains( $query, 'sa.user_id = 101' );
        $rows = [];
        foreach ( $ids as $id ) {
            $collection = $this->collections[ $id ] ?? null;
            if ( ! $collection ) {
                continue;
            }
            if ( ! $this->editor ) {
                $visible = 'public' === $collection['visibility']
                    || 101 === (int) $collection['author_id']
                    || in_array( $id, array_map( 'intval', $this->collection_grants ), true );
                if ( ! $has_member_visibility_predicate || ! $visible ) {
                    continue;
                }
            }
            $rows[] = (object) [ 'id' => $id, 'title' => $collection['title'] ];
        }
        return $rows;
    }

    public function get_var( string $query ) {
        if ( ! $this->begin_query( $query ) ) {
            return null;
        }
		if ( 'SELECT CONNECTION_ID()' === $query ) {
			return '41001';
		}
		if ( str_starts_with( $query, 'SELECT ENGINE FROM information_schema.TABLES' ) ) {
			return 'InnoDB';
		}
		if ( 'SELECT @@SESSION.autocommit' === $query ) {
			return '1';
		}
        if ( str_contains( $query, 'SELECT id FROM' ) && str_contains( $query, 'WHERE slug' ) ) {
            return $this->slug_id;
        }
        if ( str_starts_with( $query, 'SELECT COUNT(*) FROM' ) && str_contains( $query, 'c.id IN (' ) ) {
            return (string) count( $this->visible_collection_rows( $query ) );
        }
        if ( str_contains( $query, 'SELECT 1 FROM' ) && str_contains( $query, 'shared_access' ) ) {
            if ( ! str_contains( $query, "entity_type = 'item'" ) || ! preg_match( '/entity_id = (\d+)/', $query, $entity_matches ) ) {
                throw new LogicException( 'The existing-share fixture requires entity_type=item and entity_id predicates.' );
            }
            preg_match( '/user_id = (\d+)/', $query, $user_matches );
            $entity_id = (int) $entity_matches[1];
            $user_id = (int) ( $user_matches[1] ?? 0 );
            foreach ( $this->shared_access_rows as $row ) {
                if ( 'item' === $row['entity_type'] && $entity_id === (int) $row['entity_id'] && $user_id === (int) $row['user_id'] ) {
                    return 1;
                }
            }
            return null;
        }
        return null;
    }

    public function query( string $query ): int|false {
        if ( ! $this->begin_query( $query ) ) {
            return false;
        }
        $query = trim( $query );
		if ( preg_match( '/^SELECT \* FROM `wp_free_library_items` WHERE id = (\d+)/', $query, $matches ) ) {
			$row               = $this->reorder_rows[ (int) $matches[1] ] ?? null;
			$this->last_result = null === $row ? array() : array( clone $row );
			return count( $this->last_result );
		}
        if ( 'START TRANSACTION' === $query ) {
            if ( false === $this->transaction_start_result ) {
                $this->last_error = 'forced transaction start failure';
			} else {
				$this->transaction_active = true;
            }
            return $this->transaction_start_result;
        }
		if ( 'COMMIT' === $query || 'COMMIT AND NO CHAIN NO RELEASE' === $query ) {
			if ( false === $this->transaction_commit_result ) {
				$this->last_error = 'forced transaction commit failure';
			} else {
				$this->transaction_active = false;
			}
			return $this->transaction_commit_result;
		}
		if ( 'ROLLBACK' === $query || 'ROLLBACK AND NO CHAIN NO RELEASE' === $query ) {
			$this->transaction_active = false;
		} elseif ( ( str_starts_with( $query, 'RELEASE SAVEPOINT free_library_command_guard_' ) || str_starts_with( $query, 'RELEASE SAVEPOINT `free_library_item_order_' ) ) && ! $this->transaction_active ) {
			$this->last_error = 'Savepoint does not exist';
			return false;
		}
        return 1;
    }

    public function insert( string $table, array $data ): int|false {
        $this->last_error = '';
        $this->insert_calls[] = [ 'table' => $table, 'data' => $data ];
        if ( false === $this->insert_result ) {
            $this->last_error = 'forced insert failure';
        } elseif ( str_contains( $table, 'shared_access' ) ) {
            $this->shared_access_rows[] = [
                'entity_type' => (string) ( $data['entity_type'] ?? '' ),
                'entity_id' => (int) ( $data['entity_id'] ?? 0 ),
                'user_id' => (int) ( $data['user_id'] ?? 0 ),
            ];
        }
        return $this->insert_result;
    }

	/**
	 * Delete matching rows from the fixture database.
	 *
	 * @param string $table Table name.
	 * @param array  $where Exact where clause.
	 * @return int|false Delete result.
	 */
    public function delete( string $table, array $where ): int|false {
		$this->last_error     = '';
		$this->delete_calls[] = array(
			'table' => $table,
			'where' => $where,
		);
        if ( false === $this->delete_result ) {
            $this->last_error = 'forced delete failure';
		} elseif ( $this->delete_result > 0 && str_contains( $table, 'shared_access' ) ) {
			$this->shared_access_rows = array_values(
				array_filter(
					$this->shared_access_rows,
					static function ( array $row ) use ( $where ): bool {
						foreach ( $where as $field => $value ) {
							if ( ( $row[ $field ] ?? null ) !== $value ) {
								return true;
							}
						}
						return false;
					}
				)
			);
        }
        return $this->delete_result;
    }
}

function __( string $text, string $domain = '' ): string { return $text; }
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function current_time( string $type ): string { return '2026-08-11 12:00:00'; }
/**
 * Report localization migration readiness to the REST fixture.
 *
 * @return bool The synthetic migration is ready.
 */
function free_library_localization_migration_ready(): bool {
	return true;
}

/**
 * Enable the localization feature in the REST fixture.
 *
 * @return bool The synthetic localization feature is enabled.
 */
function free_library_localization_feature_enabled(): bool {
	return true;
}
/**
 * Return the selected approved catalogue authority, including its failure mode.
 *
 * @return bool Current synthetic authority.
 * @throws RuntimeException For a selected optional membership failure.
 */
function free_library_is_editor_or_admin(): bool {
	if ( ! empty( $GLOBALS['rest_controller_regression_authority_throw'] ) ) {
		throw new RuntimeException( 'Synthetic membership provider failure.' );
	}
	return ! empty( $GLOBALS['rest_controller_regression_editor'] );
}
/**
 * Report the synthetic principal's approved membership for list policy scopes.
 *
 * @return bool Current synthetic member access.
 */
function free_library_current_user_has_member_access(): bool {
	return true;
}
/**
 * Return the synthetic catalogue visibility options used by item policy.
 *
 * @param string $name    Option name.
 * @param mixed  $default Default value.
 * @return mixed Option value or default.
 */
function get_option( $name, $default = false ) {
	if ( 'free_library_catalogue_visibility' === $name || 'free_library_access_visibility' === $name ) {
		return 'public';
	}
	return $default;
}
/**
 * Preserve fixture collection descriptions for list projections.
 *
 * @param string $value Raw description.
 * @return string Description.
 */
function wp_kses_post( $value ) {
	return (string) $value;
}
/**
 * Build a fixture collection permalink.
 *
 * @param string $slug Collection slug.
 * @return string Permalink.
 */
function free_library_get_collection_permalink( $slug ) {
	return 'https://example.test/collections/' . (string) $slug;
}
/**
 * Build a fixture REST URL for collection links.
 *
 * @param string $path URL path.
 * @return string REST URL.
 */
function rest_url( $path ) {
	return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' );
}
/**
 * Report fixture collection management authority.
 *
 * @param mixed $collection Collection row.
 * @return bool Always denied for the projection fixture.
 */
function free_library_user_can_manage_collection( $collection ) {
	unset( $collection );
	return false;
}
/**
 * Report fixture collection sharing authority.
 *
 * @param mixed $collection Collection row.
 * @return bool Always denied for the projection fixture.
 */
function free_library_user_can_share_collection( $collection ) {
	unset( $collection );
	return false;
}
/**
 * Supply the existing item gate with optional controlled origin failures.
 *
 * @param mixed $item_id Selected native identity.
 * @param array $params Unused compatibility parameters.
 * @param int   $actor Captured principal supplied by the controller.
 * @return bool
 */
function free_library_user_can_edit_item( $item_id, $params = array(), $actor = 0 ): bool {
	unset( $params );
	$hook = $GLOBALS['rest_controller_regression_edit_gate_hook'] ?? null;
	if ( is_callable( $hook ) ) {
		return $hook( $item_id, $actor );
	}
	return 31 === (int) $item_id;
}
function free_library_get_item_for_permissions( $item_id ): ?object { return $GLOBALS['rest_controller_regression_item'] ?? null; }
function free_library_assert_item_library_writable( $item ) {
    $item_id = is_array( $item )
        ? (int) ( $item['id'] ?? 0 )
        : ( is_object( $item ) ? (int) ( $item->id ?? 0 ) : (int) $item );
    $GLOBALS['rest_controller_regression_writable_checks'][] = $item_id;
    $failures = $GLOBALS['rest_controller_regression_writable_failures'] ?? [];
    return $failures[ $item_id ] ?? true;
}
function sanitize_text_field( $value ): string { return trim( (string) $value ); }
/**
 * Match scalar WordPress unslashing for real author admission.
 *
 * @param mixed $value Scalar identity cell.
 * @return mixed Unslashed cell.
 */
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}
function sanitize_key( $value ): string { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function free_library_get_request_share_token( $request, $param = 'share_token', $header = 'X-Free-Library-Share-Token' ): string {
    $value = $request->get_header( $header );
    if ( ! is_string( $value ) || '' === trim( $value ) ) {
        $value = $request->get_param( $param );
    }
    return is_string( $value ) ? trim( $value ) : '';
}
/**
 * Enable cache observation only for the selected catalogue scenario.
 *
 * @return bool Selected cache state.
 * @throws LogicException If a facet read unexpectedly inspects cache state.
 */
function free_library_public_cache_enabled(): bool {
	return $GLOBALS['rest_controller_regression_catalogue_cache'] ?? false;
}
/**
 * Build the read-cache key from the observed inputs.
 *
 * @param mixed $cache_namespace Cache namespace.
 * @param mixed $parts Distinguishing inputs.
 * @return string Synthetic key.
 */
function free_library_public_read_cache_key( $cache_namespace, $parts = array() ): string {
	$GLOBALS['rest_controller_regression_read_cache_namespaces'][] = (string) $cache_namespace;
	return 'read-key-' . md5( (string) json_encode( array( $cache_namespace, $parts ) ) );
}
/**
 * Read the synthetic anonymous read cache.
 *
 * @param string $key Synthetic key.
 * @return mixed Stored payload, or null.
 */
function free_library_public_read_cache_get( $key ) {
	return $GLOBALS['rest_controller_regression_read_cache'][ $key ] ?? null;
}
/**
 * Reduce request parameters as the cache layer does.
 *
 * @param mixed $params Request parameters.
 * @return array<array-key,mixed> Sorted parameters with scalars as strings.
 */
function free_library_public_read_cache_params( $params ) {
	if ( ! is_array( $params ) ) {
		return array();
	}
	unset( $params['_locale'], $params['_wpnonce'], $params['_'] );
	ksort( $params );
	foreach ( $params as $name => $value ) {
		if ( is_bool( $value ) ) {
			$params[ $name ] = $value ? '1' : '0';
		} elseif ( is_scalar( $value ) ) {
			$params[ $name ] = (string) $value;
		}
	}
	return $params;
}
/**
 * Name the content languages the scenario's site offers.
 *
 * @return array<string,string> Language names by code.
 */
function free_library_get_languages(): array {
	return array(
		'en' => 'English',
		'de' => 'Deutsch',
		'fr' => 'Francais',
	);
}
/**
 * Name the offered language codes.
 *
 * @return list<string> Codes.
 */
function free_library_public_offered_language_codes(): array {
	return array_map( 'strval', array_keys( free_library_get_languages() ) );
}
/**
 * Report the scenario's cached-only latch.
 *
 * @param bool|null $set Ignored.
 * @return bool Latch state.
 */
function free_library_public_read_cache_only( $set = null ): bool {
	unset( $set );
	return $GLOBALS['rest_controller_regression_cache_only'] ?? false;
}
/**
 * Answer a cached-only miss.
 *
 * @return WP_Error Cold-cache refusal.
 */
function free_library_public_read_cache_cold() {
	return new WP_Error( 'free_library_cache_cold', 'No cached answer.', [ 'status' => 404 ] );
}
/**
 * Store into the synthetic anonymous read cache.
 *
 * @param string $key Synthetic key.
 * @param mixed  $payload Payload.
 * @return bool Stored.
 */
function free_library_public_read_cache_put( $key, $payload ): bool {
	$GLOBALS['rest_controller_regression_read_cache'][ $key ] = $payload;
	return true;
}
/**
 * Admit parameters only for the selected catalogue cache scenario.
 *
 * @param mixed $params Catalogue parameters.
 * @return bool Synthetic public-parameter admission.
 * @throws LogicException If a facet read unexpectedly inspects cache parameters.
 */
function free_library_public_items_cache_params_are_safe( $params ): bool {
	unset( $params );
	if ( isset( $GLOBALS['rest_controller_regression_catalogue_cache'] ) ) {
		return true;
	}
	throw new LogicException( 'facet reads must not inspect cache parameters' );
}
/**
 * Observe the exact inputs supplied to the existing cache-key boundary.
 *
 * @param mixed $cache_namespace Cache namespace.
 * @param mixed $params Catalogue cache-key inputs.
 * @return string Synthetic cache key.
 * @throws LogicException If a facet read unexpectedly constructs a cache key.
 */
function free_library_public_cache_key( $cache_namespace, $params ): string {
	if ( isset( $GLOBALS['rest_controller_regression_catalogue_cache'] ) ) {
		$GLOBALS['rest_controller_regression_cache_key_inputs'][] = array( $cache_namespace, $params );
		return 'catalogue-key-' . count( $GLOBALS['rest_controller_regression_cache_key_inputs'] );
	}
	throw new LogicException( 'facet reads must not build a cache key' );
}
/**
 * Return an observed cache miss for the selected catalogue scenario.
 *
 * @param mixed $key Synthetic key.
 * @return false Cache miss.
 * @throws LogicException If a facet read unexpectedly reads the cache.
 */
function free_library_public_cache_get( $key ) {
	unset( $key );
	if ( isset( $GLOBALS['rest_controller_regression_catalogue_cache'] ) ) {
		return false;
	}
	throw new LogicException( 'facet reads must not read the public cache' );
}
function free_library_public_cache_set( $key, $value ): void { unset( $key, $value ); throw new LogicException( 'facet reads must not write the public cache' ); }
function free_library_lms_public_cache_result_is_current( $result ): bool { unset( $result ); throw new LogicException( 'facet reads must not inspect cached authority' ); }
function esc_url_raw( string $url, array $protocols = [] ): string {
    $url = trim( $url );
    $parts = parse_url( $url );
    $scheme = is_array( $parts ) ? strtolower( (string) ( $parts['scheme'] ?? '' ) ) : '';
    return $scheme && ( empty( $protocols ) || in_array( $scheme, $protocols, true ) ) ? $url : '';
}
function wp_http_validate_url( string $url ): bool {
    $parts = parse_url( $url );
    if ( ! is_array( $parts ) || ! in_array( strtolower( (string) ( $parts['scheme'] ?? '' ) ), [ 'http', 'https' ], true ) || empty( $parts['host'] ) || isset( $parts['user'] ) || isset( $parts['pass'] ) ) {
        return false;
    }
    $host = strtolower( (string) $parts['host'] );
    if ( 'localhost' === $host || str_ends_with( $host, '.localhost' ) || str_contains( $host, '[' ) || str_contains( $host, ']' ) || str_contains( $host, ':' ) ) {
        return false;
    }
    if ( false !== filter_var( $host, FILTER_VALIDATE_IP ) ) {
        return false !== filter_var( $host, FILTER_VALIDATE_IP, FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE );
    }
    return false !== filter_var( $url, FILTER_VALIDATE_URL );
}
function free_library_normalize_language_code( $code ): string { return (string) $code; }
function get_post_field( string $field, int $id ) { return 0; }
function get_post_type( int $id ): string { return ''; }
function get_current_user_id(): int {
	$GLOBALS['rest_controller_regression_current_user_reads'] = (int) ( $GLOBALS['rest_controller_regression_current_user_reads'] ?? 0 ) + 1;
	return $GLOBALS['rest_controller_regression_share_actor'] ?? 101;
}
/** Return the established signed-in fixture state. */
function is_user_logged_in(): bool {
	return true; }
/**
 * Return one configured native policy observation without simulating sharing.
 *
 * @param int $item_id Exact selected ID.
 * @param int $actor Explicit principal or the permission callback default.
 * @return bool Configured authority.
 * @throws RuntimeException Selected provider exception.
 */
function free_library_user_can_share_item( int $item_id, int $actor = 0 ): bool {
	$GLOBALS['rest_controller_regression_share_policy_calls'][] = array( $item_id, $actor );
	$modes = $GLOBALS['rest_controller_regression_share_policy_modes'] ?? array();
	$mode  = array_shift( $modes ) ?? 'allow';
	$GLOBALS['rest_controller_regression_share_policy_modes'] = $modes;
	if ( 'diagnostic' === $mode ) {
		$GLOBALS['wpdb']->last_error = 'private sharing authority diagnostic';
	}
	if ( 'throw' === $mode ) {
		throw new RuntimeException( 'private sharing authority exception' );
	}
	if ( 'drift' === $mode ) {
		$GLOBALS['rest_controller_regression_share_actor'] = 102;
	}
	return 'deny' !== $mode;
}
/**
 * Return one configured issuance decision without simulating group storage.
 *
 * @param mixed $item_or_id Selected item or identity.
 * @param int   $actor Explicit principal or the permission callback default.
 * @return bool Configured issuance authority.
 */
function free_library_user_can_issue_item_secret_link( $item_or_id, $actor = 0 ): bool {
	$item_id = is_object( $item_or_id ) ? (int) ( $item_or_id->id ?? 0 ) : (int) $item_or_id;
	$GLOBALS['rest_controller_regression_issue_policy_calls'][] = array( $item_id, (int) $actor );
	$modes = $GLOBALS['rest_controller_regression_issue_policy_modes'] ?? array();
	$mode  = array_shift( $modes ) ?? 'allow';
	$GLOBALS['rest_controller_regression_issue_policy_modes'] = $modes;
	if ( 'diagnostic' === $mode ) {
		$GLOBALS['wpdb']->last_error = 'private issuance authority diagnostic';
	}
	if ( 'throw' === $mode ) {
		throw new RuntimeException( 'private issuance authority exception' );
	}
	return 'deny' !== $mode;
}

if ( '--child-host-absent' === ( $argv[1] ?? '' ) ) {
    require dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-items-controller.php';
    $reflection = new ReflectionClass( Free_Library_REST_Items_Controller::class );
    $controller = $reflection->newInstanceWithoutConstructor();
    $method = $reflection->getMethod( 'authorize_group_collections' );
    $GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
    $result = $method->invoke( $controller, [ 17 ] );
    echo json_encode(
        [
            'is_error' => $result instanceof WP_Error,
            'code' => $result instanceof WP_Error ? $result->get_error_code() : '',
            'status' => $result instanceof WP_Error ? ( $result->get_error_data()['status'] ?? 0 ) : 0,
            'message' => $result instanceof WP_Error ? $result->get_error_message() : '',
            'queries' => $GLOBALS['wpdb']->queries,
        ],
        JSON_THROW_ON_ERROR
    );
    exit( 0 );
}

if ( '--child-lms-authority-missing' === ( $argv[1] ?? '' ) ) {
    require dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-items-controller.php';
    $reflection = new ReflectionClass( Free_Library_REST_Items_Controller::class );
    $controller = $reflection->newInstanceWithoutConstructor();
    $method     = $reflection->getMethod( 'authorize_lms_library_operation' );
    echo json_encode( [ 'allowed' => $method->invoke( $controller, 'lms_item_create', 101 ) ], JSON_THROW_ON_ERROR );
    exit( 0 );
}

if ( '--child-lms-authority-method-absent' === ( $argv[1] ?? '' ) ) {
	/** A partial host with only a misleading magic operation fallback. */
	final class Free_Library_LMS_Authoring_Adapter {
		/**
		 * A magic fallback cannot substitute for the declared authority operation.
		 *
		 * @param string $name Requested method.
		 * @param array  $arguments Requested action and principal.
		 * @return array A superficially complete grant from an unrelated method.
		 */
		public static function __callStatic( $name, $arguments ): array {
			unset( $name );
			return rest_controller_regression_lms_operation_result( 'allow', 'legacy_global_lms_authoring', $arguments[0] );
		}
	}
    require dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-items-controller.php';
    $reflection = new ReflectionClass( Free_Library_REST_Items_Controller::class );
    $controller = $reflection->newInstanceWithoutConstructor();
    $method     = $reflection->getMethod( 'authorize_lms_library_operation' );
    echo json_encode( [ 'allowed' => $method->invoke( $controller, 'lms_item_create', 101 ) ], JSON_THROW_ON_ERROR );
    exit( 0 );
}

if ( ! in_array( $argv[1] ?? '', [ '--child-lms-authority-missing', '--child-lms-authority-method-absent' ], true ) ) {
    final class Free_Library_LMS_Authoring_Adapter {
        public static $result = null;
        public static bool $throw = false;
        public static array $calls = [];

        public static function authorize_library_operation( $action, $user_id = null ) {
            self::$calls[] = [ $action, $user_id ];
            if ( self::$throw ) {
                throw new RuntimeException( 'forced authoring failure' );
            }
            return self::$result;
        }
    }
}

if ( '--child-host-absent' !== ( $argv[1] ?? '' ) ) {
    function groups_is_user_member( int $user_id, int $group_id ): bool {
        $GLOBALS['rest_controller_regression_group_member_calls'][] = [ $user_id, $group_id ];
        return $GLOBALS['rest_controller_regression_group_membership'][ $group_id ] ?? true;
    }
}
/**
 * Return the REST fixture's configured recipient metadata.
 *
 * @param int $user_id Requested recipient ID.
 * @return mixed Configured user or default fixture user.
 * @throws Throwable A configured lookup failure.
 */
function get_userdata( int $user_id ): mixed {
	$database = $GLOBALS['wpdb'];
	if ( $database instanceof Rest_Controller_Regression_DB ) {
		$database->item_sharing_user_lookup_calls[] = $user_id;
		if ( array_key_exists( $user_id, $database->item_sharing_user_results ) ) {
			$result = $database->item_sharing_user_results[ $user_id ];
			if ( $result instanceof Throwable ) {
				throw $result;
			}
			if ( $database->item_sharing_user_diagnostic_enabled ) {
				$database->last_error = $database->item_sharing_user_diagnostic;
			}
			return $result;
		}
	}
	return (object) array(
		'ID'           => $user_id,
		'display_name' => 'User ' . $user_id,
	);
}

/**
 * Return the REST fixture's configured avatar URL.
 *
 * @param int $user_id Requested recipient ID.
 * @return mixed Configured avatar URL or default fixture URL.
 * @throws Throwable A configured lookup failure.
 */
function get_avatar_url( int $user_id ): mixed {
	$database = $GLOBALS['wpdb'];
	if ( $database instanceof Rest_Controller_Regression_DB ) {
		$database->item_sharing_avatar_lookup_calls[] = $user_id;
		if ( array_key_exists( $user_id, $database->item_sharing_avatar_results ) ) {
			$result = $database->item_sharing_avatar_results[ $user_id ];
			if ( $result instanceof Throwable ) {
				throw $result;
			}
			if ( $database->item_sharing_avatar_diagnostic_enabled ) {
				$database->last_error = $database->item_sharing_avatar_diagnostic;
			}
			return $result;
		}
	}
	return 'https://example.org/avatar/' . $user_id;
}
function free_library_bump_public_cache_version(): string {
    $GLOBALS['rest_controller_regression_cache_bumps'] = (int) ( $GLOBALS['rest_controller_regression_cache_bumps'] ?? 0 ) + 1;
    return (string) $GLOBALS['rest_controller_regression_cache_bumps'];
}

function rest_controller_regression_assert( bool $condition, string $message ): void {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
    $GLOBALS['rest_controller_regression_assertions'] = (int) ( $GLOBALS['rest_controller_regression_assertions'] ?? 0 ) + 1;
}

function rest_controller_regression_lms_operation_result( string $decision = 'allow', string $reason = 'legacy_global_lms_authoring', string $action = 'lms_item_create', int $contract_version = 1, string $source = 'gateway' ): array {
    return [
        'decision' => $decision,
        'reason' => $reason,
        'action' => $action,
        'contract_version' => $contract_version,
        'source' => $source,
    ];
}

class_alias( Rest_Controller_Regression_DB::class, 'wpdb' );

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-transaction-state.php';
require dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-items-controller.php';
require dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-moderation-controller.php';
require dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-localizations-controller.php';
if ( ! class_exists( 'Free_Library_Group_Adapter' ) ) {
    require dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-group-adapter.php';
}
require dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-collections-controller.php';

final class Rest_Controller_Regression_Collections_Controller extends Free_Library_REST_Collections_Controller {
    protected function prepare_item_for_response( $collection, $request, $fetch_content = true ) {
        return [ 'id' => (int) $collection->id, 'title' => $collection->title ];
    }

    public function prepare_response_for_collection( $response ) {
        return $response instanceof WP_REST_Response ? $response->get_data() : $response;
    }
}

function rest_controller_regression_items_controller( Rest_Controller_Regression_Item_Write_Service $write, ?Rest_Controller_Regression_Item_Read_Service $read = null ): Free_Library_REST_Items_Controller {
    $reflection = new ReflectionClass( Free_Library_REST_Items_Controller::class );
    $controller = $reflection->newInstanceWithoutConstructor();
    foreach ( [ 'write_service' => $write, 'read_service' => $read ?? new Rest_Controller_Regression_Item_Read_Service() ] as $property => $value ) {
        $reflection_property = $reflection->getProperty( $property );
        $reflection_property->setValue( $controller, $value );
    }
    return $controller;
}

/**
 * Build the actual localization controller with the fixture service double.
 *
 * @param Rest_Controller_Regression_Item_Read_Service $service Localization-capable fixture service.
 * @return Free_Library_REST_Localizations_Controller Controller with injected service.
 */
function rest_controller_regression_localizations_controller( Rest_Controller_Regression_Item_Read_Service $service ): Free_Library_REST_Localizations_Controller {
	$reflection = new ReflectionClass( Free_Library_REST_Localizations_Controller::class );
	$controller = $reflection->newInstanceWithoutConstructor();
	$property   = $reflection->getProperty( 'service' );
	$property->setValue( $controller, $service );
	return $controller;
}

$facet_read = new Rest_Controller_Regression_Item_Read_Service();
$facet_read->facets_result = [
    'type' => [ [ 'value' => 'book', 'count' => 2 ] ],
    'content_category' => [],
    'language' => [ [ 'value' => 'en', 'count' => 2 ] ],
    'author' => [ [ 'value' => '42', 'name' => 'Ada Lovelace', 'count' => 2 ] ],
];
$facet_controller = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service(), $facet_read );
$facet_success = $facet_controller->get_facets( new Rest_Controller_Regression_Request(
    [
        'share_token' => 'query-item-token',
        'collection_share_token' => 'query-collection-token',
        'search_terms' => [ 'kept' ],
    ],
    [
        'X-Free-Library-Share-Token' => 'header-item-token',
        'X-Free-Library-Collection-Share-Token' => 'header-collection-token',
    ]
) );
$facet_success_params = $facet_read->facet_reads[0] ?? [];
rest_controller_regression_assert( $facet_success instanceof WP_REST_Response && 200 === $facet_success->get_status(), 'A successful facet read returns a 200 REST response.' );
rest_controller_regression_assert( $facet_read->facets_result === $facet_success->get_data(), 'A successful facet read returns the service payload without item enrichment.' );
rest_controller_regression_assert(
    'header-item-token' === ( $facet_success_params['share_token'] ?? '' )
    && 'header-collection-token' === ( $facet_success_params['collection_share_token'] ?? '' )
    && [ 'kept' ] === ( $facet_success_params['search_terms'] ?? null ),
    'Facet reads forward normalized share-token headers and ordinary discovery parameters.'
);
rest_controller_regression_assert( [ 'Cache-Control' => 'private, no-store' ] === $facet_success->get_headers(), 'Successful facet reads are private and never cacheable.' );

$facet_read->facets_result = new WP_Error( 'facets_unavailable', 'DB failure: secret SQL detail', [ 'status' => 503 ] );
$facet_failure = $facet_controller->get_facets( new Rest_Controller_Regression_Request( [] ) );
$facet_failure_data = $facet_failure instanceof WP_REST_Response ? $facet_failure->get_data() : [];
rest_controller_regression_assert( $facet_failure instanceof WP_REST_Response && 503 === $facet_failure->get_status(), 'A facet service failure returns a 503 REST response.' );
rest_controller_regression_assert(
    [
        'code' => 'facets_unavailable',
        'message' => 'Catalogue facets are temporarily unavailable.',
    ] === $facet_failure_data
    && false === str_contains( json_encode( $facet_failure_data ), 'secret SQL detail' ),
    'Facet failures expose only the redacted unavailable envelope.'
);
rest_controller_regression_assert( [ 'Cache-Control' => 'private, no-store' ] === $facet_failure->get_headers(), 'Facet failures are private and never cacheable.' );

// Anonymous facet reads are kept in the read cache and served from it; a degraded
// authority answer and a signed-in request are never kept.
$facet_cache_read                         = new Rest_Controller_Regression_Item_Read_Service();
$facet_cache_read->facets_result          = [
    'type' => [ [ 'value' => 'book', 'count' => 1 ] ],
    'content_category' => [],
    'language' => [],
    'author' => [ [ 'value' => '42', 'name' => 'Ada Lovelace', 'count' => 1 ] ],
];
$facet_cache_controller                   = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service(), $facet_cache_read );
$GLOBALS['rest_controller_regression_catalogue_cache']         = true;
$GLOBALS['rest_controller_regression_read_cache']              = [];
$GLOBALS['rest_controller_regression_read_cache_namespaces']   = [];
$facet_miss = $facet_cache_controller->get_facets( new Rest_Controller_Regression_Request( [ 'lang' => 'en' ] ) );
$facet_hit  = $facet_cache_controller->get_facets( new Rest_Controller_Regression_Request( [ 'lang' => 'en' ] ) );
rest_controller_regression_assert( in_array( 'rest_facets_v2', $GLOBALS['rest_controller_regression_read_cache_namespaces'], true ) && ! in_array( 'rest_facets_v1', $GLOBALS['rest_controller_regression_read_cache_namespaces'], true ), 'Facet cache keys use the raised namespace so answers without author are never served.' );
rest_controller_regression_assert( 1 === count( $facet_cache_read->facet_reads ), 'A second anonymous facet read in the same language is served from the cache.' );
rest_controller_regression_assert( $facet_miss->get_data() === $facet_hit->get_data() && 200 === $facet_hit->get_status(), 'A cached facet read returns the same payload.' );
rest_controller_regression_assert( [ 'Cache-Control' => 'private, no-store' ] === $facet_hit->get_headers(), 'A cached facet read is still private to the browser.' );
$facet_cache_controller->get_facets( new Rest_Controller_Regression_Request( [ 'lang' => 'de' ] ) );
rest_controller_regression_assert( 2 === count( $facet_cache_read->facet_reads ), 'Another language is another cache entry.' );
$facet_cache_read->facets_cacheable = false;
$GLOBALS['rest_controller_regression_read_cache'] = [];
$facet_cache_controller->get_facets( new Rest_Controller_Regression_Request( [ 'lang' => 'en' ] ) );
$facet_cache_controller->get_facets( new Rest_Controller_Regression_Request( [ 'lang' => 'en' ] ) );
rest_controller_regression_assert( 4 === count( $facet_cache_read->facet_reads ) && [] === $GLOBALS['rest_controller_regression_read_cache'], 'A facet read whose LMS authority could not be classified is never kept.' );
$GLOBALS['rest_controller_regression_cache_only'] = true;
$facet_reads_before                               = count( $facet_cache_read->facet_reads );
$cold = $facet_cache_controller->get_facets( new Rest_Controller_Regression_Request( [ 'lang' => 'fr' ] ) );
rest_controller_regression_assert( $cold instanceof WP_Error && 'free_library_cache_cold' === $cold->get_error_code() && $facet_reads_before === count( $facet_cache_read->facet_reads ), 'A cached-only facet read on a cold cache answers at once without computing.' );
$facet_cache_read->facets_cacheable = true;
$GLOBALS['rest_controller_regression_cache_only'] = false;
$facet_cache_controller->get_facets( new Rest_Controller_Regression_Request( [ 'lang' => 'fr' ] ) );
$GLOBALS['rest_controller_regression_cache_only'] = true;
$warm = $facet_cache_controller->get_facets( new Rest_Controller_Regression_Request( [ 'lang' => 'fr' ] ) );
rest_controller_regression_assert( $warm instanceof WP_REST_Response && 200 === $warm->get_status(), 'A cached-only facet read on a warm cache is answered from it.' );
unset( $GLOBALS['rest_controller_regression_cache_only'] );
$GLOBALS['rest_controller_regression_read_cache'] = [];
$GLOBALS['rest_controller_regression_catalogue_cache'] = false;
$facet_cache_read->facets_cacheable                    = true;
$facet_cache_controller->get_facets( new Rest_Controller_Regression_Request( [ 'lang' => 'en' ] ) );
rest_controller_regression_assert( [] === $GLOBALS['rest_controller_regression_read_cache'], 'A request the public cache does not admit stores nothing.' );
unset( $GLOBALS['rest_controller_regression_catalogue_cache'], $GLOBALS['rest_controller_regression_read_cache'] );

// Only the unfiltered start-up facets are kept, one entry per offered language: the
// browser's request and the page preload share it, and nothing a visitor can vary
// freely (unknown names, searches, unknown languages) opens a new entry.
$facet_scope_read                = new Rest_Controller_Regression_Item_Read_Service();
$facet_scope_read->facets_result = [ 'type' => [], 'content_category' => [], 'language' => [] ];
$facet_scope_controller          = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service(), $facet_scope_read );
$GLOBALS['rest_controller_regression_catalogue_cache'] = true;
$GLOBALS['rest_controller_regression_read_cache']      = [];
$facet_scope_controller->get_facets( new Rest_Controller_Regression_Request( [ 'lang' => 'en', 'is_recommendation' => '0', '_locale' => 'user', 'page' => '1', 'per_page' => '10' ] ) );
$facet_scope_controller->get_facets( new Rest_Controller_Regression_Request( [ 'is_recommendation' => 0, 'lang' => 'en' ] ) );
rest_controller_regression_assert( 1 === count( $facet_scope_read->facet_reads ) && 1 === count( $GLOBALS['rest_controller_regression_read_cache'] ), 'The browser read and the page preload of the start-up facets share one entry.' );
// Through the route, the schema hands the flag over as a boolean (LIB-R-302): the
// dispatched read must still find that entry instead of computing and keeping nothing.
$facet_scope_controller->get_facets( new Rest_Controller_Regression_Request( [ 'hierarchy' => 'include', 'page' => 1, 'per_page' => 10, 'search_in' => 'all', 'status' => 'publish', 'orderby' => 'date_created', 'is_recommendation' => false, 'lang' => 'en' ] ) );
rest_controller_regression_assert( 1 === count( $facet_scope_read->facet_reads ) && 1 === count( $GLOBALS['rest_controller_regression_read_cache'] ), 'A dispatched start-up facets read with the schema-coerced flag is served from the shared entry.' );
$items_cache_params = new ReflectionMethod( $facet_scope_controller, 'items_cache_params' );
$items_cache_params->setAccessible( true );
rest_controller_regression_assert(
	[ 'is_recommendation' => '0', 'lang' => 'en' ] === $items_cache_params->invoke( $facet_scope_controller, [ 'hierarchy' => 'include', 'page' => 1, 'per_page' => 10, 'search_in' => 'all', 'status' => 'publish', 'orderby' => 'date_created', 'is_recommendation' => false, 'lang' => 'en' ] )
		&& $items_cache_params->invoke( $facet_scope_controller, [ 'is_recommendation' => '0', 'lang' => 'en' ] ) === $items_cache_params->invoke( $facet_scope_controller, [ 'is_recommendation' => false, 'lang' => 'en' ] )
		&& [ 'is_recommendation' => '1' ] === $items_cache_params->invoke( $facet_scope_controller, [ 'is_recommendation' => true ] )
		&& null === $items_cache_params->invoke( $facet_scope_controller, [ 'lang' => 'en', 'page' => true ] ),
	'The catalogue list keys the schema-coerced flag as the browser sends it, and no other boolean.'
);
$facet_scope_controller->get_facets( new Rest_Controller_Regression_Request( [ 'is_recommendation' => 0, 'lang' => 'de' ] ) );
rest_controller_regression_assert( 2 === count( $GLOBALS['rest_controller_regression_read_cache'] ), 'A German start-up read is not served from the English entry.' );
foreach ( [
	'an unknown parameter'  => [ 'lang' => 'en', 'is_recommendation' => '0', 'zz_fuzz' => '1' ],
	'an unknown language'   => [ 'lang' => 'xx', 'is_recommendation' => '0' ],
	'a search'              => [ 'lang' => 'en', 'is_recommendation' => '0', 'search' => 'abc' ],
	'a filter'              => [ 'lang' => 'en', 'type' => 'book' ],
	'a bad flag'            => [ 'lang' => 'en', 'is_recommendation' => '7' ],
	'an author search'      => [ 'lang' => 'en', 'is_recommendation' => '0', 'author_search' => 'Ada' ],
	'an empty author search' => [ 'lang' => 'en', 'is_recommendation' => '0', 'author_search' => '' ],
	'a chosen author'       => [ 'lang' => 'en', 'is_recommendation' => '0', 'bibliographic_author_ids' => [ 42 ] ],
] as $label => $open_params ) {
	$reads_before = count( $facet_scope_read->facet_reads );
	$facet_scope_controller->get_facets( new Rest_Controller_Regression_Request( $open_params ) );
	$facet_scope_controller->get_facets( new Rest_Controller_Regression_Request( $open_params ) );
	rest_controller_regression_assert( $reads_before + 2 === count( $facet_scope_read->facet_reads ) && 2 === count( $GLOBALS['rest_controller_regression_read_cache'] ), "Facets with {$label} are computed each time and never kept." );
}
$GLOBALS['rest_controller_regression_catalogue_cache'] = false;
$reads_before = count( $facet_scope_read->facet_reads );
$facet_scope_controller->get_facets( new Rest_Controller_Regression_Request( [ 'lang' => 'en', 'is_recommendation' => '0', '_locale' => 'user' ] ) );
rest_controller_regression_assert( $reads_before + 1 === count( $facet_scope_read->facet_reads ) && 2 === count( $GLOBALS['rest_controller_regression_read_cache'] ), 'A request the public cache does not admit (signed in) neither reads nor writes it, with or without _locale.' );
unset( $GLOBALS['rest_controller_regression_catalogue_cache'], $GLOBALS['rest_controller_regression_read_cache'] );

// A partial member edit of a stored recommendation must retain its URL and existing
// graph while rejecting every privileged mutation, even without is_recommendation.
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_item'] = (object) [ 'id' => 41, 'is_recommendation' => 1 ];
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();

$localization_source_row = array(
	'id'               => 42,
	'title'            => 'Fixture source title',
	'description'      => 'Fixture source description',
	'language_code'    => 'en',
	'content_revision' => 5,
);
$localization_list_error = new WP_Error(
	'catalogue_unavailable',
	'The catalogue is temporarily unavailable.',
	array( 'status' => 503 )
);
$localization_list_cases = array(
	'source_query_error'   => array( 'unavailable', null, 'fixture-private-item-SQL-detail', 'empty' ),
	'malformed_source_row' => array( 'unavailable', false, '', 'empty' ),
	'list_error'           => array( 'list_error', 'row', '', 'error' ),
	'healthy_empty_list'   => array( 'empty', 'row', '', 'empty' ),
	'healthy_missing_item' => array( 'not_found', null, '', 'empty' ),
);
foreach ( $localization_list_cases as $case_name => $case ) {
	$localization_service                           = new Rest_Controller_Regression_Item_Read_Service();
	$localization_service->localization_item_result = 'row' === $case[1] ? $localization_source_row : $case[1];
	$localization_service->localization_item_error  = $case[2];
	$localization_service->localization_list_result = 'error' === $case[3] ? $localization_list_error : array();
	$localization_controller                        = rest_controller_regression_localizations_controller( $localization_service );
	$localization_response                          = $localization_controller->get_localizations(
		new Rest_Controller_Regression_Request( array( 'id' => 42 ) )
	);

	rest_controller_regression_assert(
		array( 42 ) === $localization_service->localization_item_reads,
		$case_name . ': exactly one source-row read'
	);
	rest_controller_regression_assert(
		array() === $GLOBALS['wpdb']->queries
		&& array() === $GLOBALS['wpdb']->prepared
		&& array() === $GLOBALS['wpdb']->insert_calls
		&& array() === $GLOBALS['wpdb']->delete_calls
		&& array() === $GLOBALS['wpdb']->reorder_update_calls
		&& 0 === $GLOBALS['wpdb']->moderation_updates,
		$case_name . ': no direct SQL or writes from the controller'
	);
	if ( in_array( $case[0], array( 'unavailable', 'not_found' ), true ) ) {
		rest_controller_regression_assert(
			array() === $localization_service->localization_list_calls
			&& array() === $localization_service->localization_source_hash_calls,
			$case_name . ': item-read result stops before the list and source hash'
		);
		if ( 'unavailable' === $case[0] ) {
			rest_controller_regression_assert(
				$localization_response instanceof WP_Error
				&& 'catalogue_unavailable' === $localization_response->get_error_code()
				&& 'The catalogue is temporarily unavailable.' === $localization_response->get_error_message()
				&& array( 'status' => 503 ) === $localization_response->get_error_data()
				&& ( '' === $case[2] || false === strpos( $localization_response->get_error_message(), $case[2] ) ),
				$case_name . ': item-read failure returns only the generic 503'
			);
		} else {
			rest_controller_regression_assert(
				$localization_response instanceof WP_Error
				&& 'rest_item_not_found' === $localization_response->get_error_code()
				&& 404 === ( $localization_response->get_error_data()['status'] ?? null ),
				$case_name . ': healthy null item retains the existing 404'
			);
		}
		continue;
	}

	rest_controller_regression_assert(
		array( array( 42, false ) ) === $localization_service->localization_list_calls,
		$case_name . ': one public localization-list call'
	);
	if ( 'list_error' === $case[0] ) {
		rest_controller_regression_assert(
			$localization_list_error === $localization_response,
			$case_name . ': forwards the service error before building a response'
		);
		rest_controller_regression_assert(
			array() === $localization_service->localization_source_hash_calls,
			$case_name . ': does not build a success envelope after a list error'
		);
		continue;
	}

	rest_controller_regression_assert(
		$localization_response instanceof WP_REST_Response
		&& 200 === $localization_response->get_status()
		&& array(
			'item_id'          => 42,
			'source_language'  => 'en',
			'source_hash'      => 'fixture-source-hash',
			'content_revision' => 5,
			'localizations'    => array(),
		) === $localization_response->get_data()
		&& 1 === count( $localization_service->localization_source_hash_calls ),
		$case_name . ': healthy empty list retains the exact 200 envelope'
	);
}

foreach ( array( 'item_og_image_id', 'og_thumbnail_id' ) as $retired_cover_key ) {
	$legacy_write      = new Rest_Controller_Regression_Item_Write_Service();
	$legacy_controller = rest_controller_regression_items_controller( $legacy_write );
	foreach ( array( 'create_item', 'update_item' ) as $operation ) {
		$legacy_response = $legacy_controller->$operation(
			new Rest_Controller_Regression_Request(
				array(
					'id'                => 41,
					'item_title'        => 'Rejected stored image selector',
					'is_recommendation' => true,
					$retired_cover_key  => 601,
				)
			)
		);
		rest_controller_regression_assert(
			$legacy_response instanceof WP_Error
			&& 'rest_legacy_cover_input' === $legacy_response->get_error_code()
			&& 400 === ( $legacy_response->get_error_data()['status'] ?? null )
			&& array() === $legacy_write->creates && array() === $legacy_write->updates,
			'Retired OG selectors refuse before recommendation hardening or writer dispatch.'
		);
	}
}
$member_write = new Rest_Controller_Regression_Item_Write_Service();
$member_response = rest_controller_regression_items_controller( $member_write )->update_item( new Rest_Controller_Regression_Request( [
    'id' => 41,
    'item_title' => 'Edited recommendation title',
    'item_status' => 'publish',
    'visibility' => 'private',
    'access_level' => 'restricted',
    'is_unlisted' => true,
    'post_to_activity' => true,
    'lms_mode' => 1,
    'structure' => [ [ 'item_id' => 92 ] ],
    'references' => [ 92 ],
    'translation_of' => 92,
    'append_versions' => [ [ 'id' => 9 ] ],
    'delete_versions' => [ 9 ],
    'append_collections' => [ 17 ],
    'extra_data' => [ 'lms_course_id' => 99 ],
    'expected_revision' => 12,
] ) );
$member_payload = $member_write->updates[0][1] ?? [];
rest_controller_regression_assert( $member_response instanceof WP_REST_Response, 'A stored recommendation accepts a legitimate partial update without requiring a repeated URL.' );
rest_controller_regression_assert(
	! array_key_exists( 'translations', $member_payload )
	&& ! array_key_exists( 'delete_translations', $member_payload )
	&& true === Free_Library_Item_Input::validate( $member_payload ),
	'A stored recommendation dispatches no retired aliases and passes the shared media admission validator.'
);
rest_controller_regression_assert( ! array_key_exists( 'versions', $member_payload ), 'An omitted recommendation URL is preserved instead of being cleared during a partial update.' );
rest_controller_regression_assert( ! array_key_exists( 'item_og_image_id', $member_payload ), 'Stored recommendations discard direct internal OG attachment claims.' );
rest_controller_regression_assert( 12 === $member_payload['expected_revision'], 'Stored recommendations preserve optimistic revision checks for the writer.' );
rest_controller_regression_assert(
    '1' === $member_payload['is_recommendation']
    && 'pending' === $member_payload['item_status']
    && 'public' === $member_payload['visibility']
    && 'default' === $member_payload['access_level']
    && '0' === $member_payload['is_unlisted']
    && '0' === $member_payload['item_buddypress_activity']
	&& ! array_key_exists( 'sharing_token', $member_payload )
    && 0 === $member_payload['lms_mode'],
	'Stored recommendations keep their fixed moderation, public, access, activity, and LMS state without raw token input.'
);
rest_controller_regression_assert(
	false === ( $member_write->update_allow_secret_links[0] ?? null ),
	'A recommendation hardening decision disables writer-side secret-link creation.'
);
foreach ( array( 'structure', 'references', 'translation_of', 'append_versions', 'delete_versions', 'append_collections', 'item_collections', 'collections', 'extra_data' ) as $privileged_key ) {
    rest_controller_regression_assert( ! array_key_exists( $privileged_key, $member_payload ), "Stored recommendations discard member-controlled {$privileged_key} mutations." );
}

// A stored recommendation whose group relation is gone keeps its stored
// publication state on an owner save; only an editor may widen it.
$detached_recommendation = (object) [
    'id'                => 59,
    'is_recommendation' => 1,
    'status'            => 'publish',
    'visibility'        => 'private',
    'is_unlisted'       => 1,
    'access_level'      => 'members_only',
    'parent_id'         => 0,
    'lms_mode'          => 0,
    'author_id'         => 101,
];
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_item']   = $detached_recommendation;
$GLOBALS['wpdb']                              = new Rest_Controller_Regression_DB();
$detached_recommendation_write      = new Rest_Controller_Regression_Item_Write_Service();
$detached_recommendation_controller = rest_controller_regression_items_controller( $detached_recommendation_write );
$detached_recommendation_response   = $detached_recommendation_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'           => 59,
    'item_title'   => 'Owner saves detached recommendation',
    'item_status'  => 'pending',
    'visibility'   => 'public',
    'is_unlisted'  => false,
    'access_level' => 'public',
] ) );
$detached_recommendation_payload = $detached_recommendation_write->updates[0][1] ?? [];
rest_controller_regression_assert(
    $detached_recommendation_response instanceof WP_REST_Response
    && 1 === count( $detached_recommendation_write->updates )
    && 'publish' === ( $detached_recommendation_payload['item_status'] ?? '' )
    && 'private' === ( $detached_recommendation_payload['visibility'] ?? '' )
    && '1' === ( $detached_recommendation_payload['is_unlisted'] ?? '' )
    && 'members_only' === ( $detached_recommendation_payload['access_level'] ?? '' ),
    'A detached stored recommendation keeps its stored publication state on an owner save.'
);

$GLOBALS['rest_controller_regression_editor'] = true;
$GLOBALS['wpdb']                              = new Rest_Controller_Regression_DB();
$editor_detached_recommendation_write      = new Rest_Controller_Regression_Item_Write_Service();
$editor_detached_recommendation_controller = rest_controller_regression_items_controller( $editor_detached_recommendation_write );
$editor_detached_recommendation_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'           => 59,
    'item_title'   => 'Editor widens detached recommendation',
    'item_status'  => 'publish',
    'visibility'   => 'public',
    'is_unlisted'  => false,
    'access_level' => 'public',
] ) );
$editor_detached_recommendation_payload = $editor_detached_recommendation_write->updates[0][1] ?? [];
rest_controller_regression_assert(
    'publish' === ( $editor_detached_recommendation_payload['item_status'] ?? '' )
    && 'public' === ( $editor_detached_recommendation_payload['visibility'] ?? '' )
    && '0' === ( $editor_detached_recommendation_payload['is_unlisted'] ?? '' )
    && 'public' === ( $editor_detached_recommendation_payload['access_level'] ?? '' ),
    'An editor may widen a detached stored recommendation.'
);
$GLOBALS['rest_controller_regression_editor'] = false;

$create_write = new Rest_Controller_Regression_Item_Write_Service();
$create_response = rest_controller_regression_items_controller( $create_write )->create_item( new Rest_Controller_Regression_Request( [
    'item_title' => 'Safe recommendation',
    'is_recommendation' => true,
    'versions' => [ [
        'id' => 17,
        'source_type' => 'url',
        'source_value' => 'https://example.org/resource',
        'file_type' => 'media_library_id',
        'version_role' => 'subtitle',
        'language_code' => 'en',
        'timeline_group' => 'member-controlled',
        'is_primary' => 0,
        'provider_managed' => 1,
        'readiness_status' => 'pending',
    ] ],
] ) );
$create_payload = $create_write->creates[0] ?? [];
rest_controller_regression_assert( $create_response instanceof WP_REST_Response, 'A recommendation with a valid HTTPS URL is accepted.' );
rest_controller_regression_assert(
	! array_key_exists( 'translations', $create_payload )
	&& ! array_key_exists( 'delete_translations', $create_payload )
	&& ! array_key_exists( 'delete_versions', $create_payload ),
	'A new recommendation dispatches neither retired translation alias nor a deletion list when none was requested.'
);
rest_controller_regression_assert(
	true === Free_Library_Item_Input::validate( $create_payload ),
	'The exact dispatched recommendation payload passes the real shared media admission validator.'
);
rest_controller_regression_assert( ! array_key_exists( 'item_og_image_id', $create_payload ), 'New recommendations discard external OG attachment claims.' );
rest_controller_regression_assert( [ [
    'source_type' => 'url',
    'source_value' => 'https://example.org/resource',
    'file_type' => 'url',
    'version_role' => 'main',
    'language_code' => 'en',
    'timeline_group' => 'original',
    'is_primary' => 1,
    'provider_managed' => 0,
    'readiness_status' => 'ready',
] ] === ( $create_payload['versions'] ?? null ), 'Accepted recommendation URLs are reduced to the URL-only safe version shape.' );
rest_controller_regression_assert(
    'pending' === ( $create_payload['item_status'] ?? '' )
    && 'public' === ( $create_payload['visibility'] ?? '' )
    && [] === ( $create_payload['item_collections'] ?? null ),
    'A public recommendation without collections retains pending/public moderation state.'
);

// Group recommendations are authorized against every requested collection and
// inherit the ordinary group-item publication hardening.
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$group_create_write = new Rest_Controller_Regression_Item_Write_Service();
$group_create_response = rest_controller_regression_items_controller( $group_create_write )->create_item( new Rest_Controller_Regression_Request( [
    'item_title' => 'Group recommendation',
    'is_recommendation' => true,
    'collections' => [ 17 ],
    'versions' => [ [ 'source_type' => 'url', 'source_value' => 'https://example.org/group-resource' ] ],
    'status' => 'draft',
    'visibility' => 'public',
    'is_unlisted' => false,
    'post_to_activity' => true,
    'structure' => [ [ 'item_id' => 92 ] ],
    'references' => [ 92 ],
] ) );
$group_create_payload = $group_create_write->creates[0] ?? [];
rest_controller_regression_assert( $group_create_response instanceof WP_REST_Response, 'A member group recommendation with a valid group collection is accepted.' );
rest_controller_regression_assert(
	! array_key_exists( 'translations', $group_create_payload )
	&& ! array_key_exists( 'delete_translations', $group_create_payload )
	&& true === Free_Library_Item_Input::validate( $group_create_payload ),
	'A group recommendation dispatches no retired aliases and passes the shared media admission validator.'
);
rest_controller_regression_assert(
    [ 17 ] === ( $group_create_payload['item_collections'] ?? [] )
    && 'publish' === ( $group_create_payload['item_status'] ?? '' )
    && 'private' === ( $group_create_payload['visibility'] ?? '' )
    && '1' === ( $group_create_payload['is_unlisted'] ?? '' )
    && '0' === ( $group_create_payload['item_buddypress_activity'] ?? '' )
	&& ! array_key_exists( 'sharing_token', $group_create_payload )
    && 'default' === ( $group_create_payload['access_level'] ?? '' )
    && 0 === ( $group_create_payload['lms_mode'] ?? 1 )
    && 0 === ( $group_create_payload['item_parent_id'] ?? 1 )
    && [] === ( $group_create_payload['extra_data'] ?? null )
    && ! array_key_exists( 'structure', $group_create_payload )
    && ! array_key_exists( 'references', $group_create_payload ),
	'Group recommendations retain authorized collections and receive private published hardening without a token field.'
);
rest_controller_regression_assert(
	false === ( $group_create_write->create_allow_secret_links[0] ?? null ),
	'Group recommendation hardening disables writer-side secret-link creation.'
);

foreach ( [
    'nonmember' => [ 'collections' => [ 17 ], 'membership' => [ 201 => false ] ],
    'nongroup'  => [ 'collections' => [ 99 ], 'membership' => [ 201 => true ] ],
    'mixed'     => [ 'collections' => [ 17, 99 ], 'membership' => [ 201 => true ] ],
] as $case => $scenario ) {
    $GLOBALS['rest_controller_regression_group_membership'] = $scenario['membership'];
    $GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
    $rejected_group_write = new Rest_Controller_Regression_Item_Write_Service();
    $rejected_group_response = rest_controller_regression_items_controller( $rejected_group_write )->create_item( new Rest_Controller_Regression_Request( [
        'item_title' => 'Rejected group recommendation',
        'is_recommendation' => true,
        'collections' => $scenario['collections'],
        'versions' => [ [ 'source_type' => 'url', 'source_value' => 'https://example.org/rejected' ] ],
    ] ) );
    rest_controller_regression_assert(
        $rejected_group_response instanceof WP_Error
        && 403 === ( $rejected_group_response->get_error_data()['status'] ?? 0 )
        && [] === $rejected_group_write->creates,
        "A {$case} group recommendation is rejected before the writer."
    );
}

$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
$GLOBALS['rest_controller_regression_item'] = (object) [ 'id' => 45, 'is_recommendation' => 1 ];
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$public_scope_write = new Rest_Controller_Regression_Item_Write_Service();
$public_scope_response = rest_controller_regression_items_controller( $public_scope_write )->update_item( new Rest_Controller_Regression_Request( [
    'id' => 45,
    'collections' => [ 17 ],
] ) );
rest_controller_regression_assert(
    $public_scope_response instanceof WP_Error
    && 'rest_recommendation_scope_forbidden' === $public_scope_response->get_error_code()
    && 403 === ( $public_scope_response->get_error_data()['status'] ?? 0 )
    && [] === $public_scope_write->updates,
    'A persisted public recommendation cannot acquire group collections through a member edit.'
);

$GLOBALS['rest_controller_regression_item'] = (object) [ 'id' => 44, 'is_recommendation' => 1 ];
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->collection_grants = [ 17 ];
$group_update_write = new Rest_Controller_Regression_Item_Write_Service();
$group_update_response = rest_controller_regression_items_controller( $group_update_write )->update_item( new Rest_Controller_Regression_Request( [
    'id' => 44,
    'item_title' => 'Retained group recommendation',
    'status' => 'draft',
    'visibility' => 'public',
    'is_unlisted' => false,
    'post_to_activity' => true,
] ) );
$group_update_payload = $group_update_write->updates[0][1] ?? [];
rest_controller_regression_assert( $group_update_response instanceof WP_REST_Response, 'A persisted group recommendation accepts a partial update without collections.' );
rest_controller_regression_assert(
    [ 17 ] === ( $group_update_payload['item_collections'] ?? [] )
    && 'publish' === ( $group_update_payload['item_status'] ?? '' )
    && 'private' === ( $group_update_payload['visibility'] ?? '' )
    && '1' === ( $group_update_payload['is_unlisted'] ?? '' )
    && '0' === ( $group_update_payload['item_buddypress_activity'] ?? '' ),
    'Persisted group recommendations retain authoritative group collections and private publication on partial updates.'
);
rest_controller_regression_assert(
	! array_key_exists( 'sharing_token', $group_update_payload )
	&& false === ( $group_update_write->update_allow_secret_links[0] ?? null ),
	'Persisted group hardening leaves token state to the writer and disables new secret-link creation.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->collection_grants = [ 17 ];
$empty_group_update_write = new Rest_Controller_Regression_Item_Write_Service();
rest_controller_regression_items_controller( $empty_group_update_write )->update_item( new Rest_Controller_Regression_Request( [
    'id' => 44,
    'collections' => [],
] ) );
rest_controller_regression_assert( [ 17 ] === ( $empty_group_update_write->updates[0][1]['item_collections'] ?? [] ), 'An explicit empty collection update cannot detach a persisted group recommendation.' );

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->collection_grants = [ 17 ];
$forged_group_update_write = new Rest_Controller_Regression_Item_Write_Service();
$forged_group_update = rest_controller_regression_items_controller( $forged_group_update_write )->update_item( new Rest_Controller_Regression_Request( [
    'id' => 44,
    'collections' => [ 99 ],
] ) );
rest_controller_regression_assert( $forged_group_update instanceof WP_Error && 403 === ( $forged_group_update->get_error_data()['status'] ?? 0 ) && [] === $forged_group_update_write->updates, 'A forged non-group collection cannot replace a persisted group recommendation binding.' );

foreach ( [
    'media-library' => [ 'source_type' => 'media_library_id', 'source_value' => '81' ],
    'non-http' => [ 'source_type' => 'url', 'source_value' => 'ftp://example.org/resource' ],
    'reserved-address' => [ 'source_type' => 'url', 'source_value' => 'https://127.0.0.1/private' ],
    'userinfo' => [ 'source_type' => 'url', 'source_value' => 'https://user:pass@example.org/private' ],
    'ipv6' => [ 'source_type' => 'url', 'source_value' => 'https://[::1]/private' ],
] as $case => $version ) {
    $rejected_write = new Rest_Controller_Regression_Item_Write_Service();
    $rejected_response = rest_controller_regression_items_controller( $rejected_write )->update_item( new Rest_Controller_Regression_Request( [
        'id' => 41,
        'item_title' => 'Unsafe recommendation URL',
        'versions' => [ $version ],
    ] ) );
    rest_controller_regression_assert( $rejected_response instanceof WP_Error && 'rest_recommendation_url_required' === $rejected_response->get_error_code() && [] === $rejected_write->updates, "{$case} recommendation versions are rejected before the writer." );
}

$omitted_og_write = new Rest_Controller_Regression_Item_Write_Service();
rest_controller_regression_items_controller( $omitted_og_write )->update_item( new Rest_Controller_Regression_Request( [
    'id' => 41,
    'item_title' => 'Recommendation without an OG cover mutation',
] ) );
rest_controller_regression_assert( ! array_key_exists( 'item_og_image_id', $omitted_og_write->updates[0][1] ?? [] ), 'Omitted existing OG thumbnails remain available to the writer fallback instead of being cleared.' );

$GLOBALS['rest_controller_regression_item'] = (object) [ 'id' => 42, 'is_recommendation' => 0 ];
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$ordinary_write = new Rest_Controller_Regression_Item_Write_Service();
$ordinary_response = rest_controller_regression_items_controller( $ordinary_write )->update_item( new Rest_Controller_Regression_Request( [
    'id' => 42,
    'item_title' => 'Ordinary member item',
    'item_status' => 'draft',
] ) );
$ordinary_payload = $ordinary_write->updates[0][1] ?? [];
rest_controller_regression_assert(
    $ordinary_response instanceof WP_REST_Response && 'draft' === $ordinary_payload['item_status'],
    'Non-recommendation member updates keep narrowing metadata changes.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$ordinary_structure_write = new Rest_Controller_Regression_Item_Write_Service();
$ordinary_structure_response = rest_controller_regression_items_controller( $ordinary_structure_write )->update_item( new Rest_Controller_Regression_Request( [
    'id' => 42,
    'item_title' => 'Ordinary member item',
    'item_status' => 'draft',
    'structure' => [ [ 'item_id' => 93 ] ],
] ) );
rest_controller_regression_assert(
    $ordinary_structure_response instanceof WP_Error
    && 400 <= (int) ( $ordinary_structure_response->get_error_data()['status'] ?? 0 )
    && 500 > (int) ( $ordinary_structure_response->get_error_data()['status'] ?? 0 )
    && [ 'structure' ] === ( $ordinary_structure_response->get_error_data()['fields'] ?? null )
    && [] === $ordinary_structure_write->updates,
    'Non-recommendation member updates refuse changed structure instead of silently dropping it.'
);

// LIB-R-293/LIB-R-382: one collection list is shared by the permission check
// and save preparation, conflicting non-empty aliases are rejected, and a
// non-editor create with no authorized group collection fails closed.
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
foreach ( [
    'empty-list'   => [],
    'empty-string' => '',
    'zero-list'    => [ 0 ],
] as $alias_case => $conflicting_collections ) {
    $GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
    $alias_write     = new Rest_Controller_Regression_Item_Write_Service();
    $alias_request   = new Rest_Controller_Regression_Request( [
        'title'            => 'x',
        'type_slug'        => 'book',
        'item_collections' => [ 17 ],
        'collections'      => $conflicting_collections,
    ] );
    $alias_controller = rest_controller_regression_items_controller( $alias_write );
    $alias_permission = $alias_controller->create_item_permissions_check( $alias_request );
    $alias_response   = $alias_controller->create_item( $alias_request );
    rest_controller_regression_assert(
        $alias_permission instanceof WP_Error
        && 403 === ( $alias_permission->get_error_data()['status'] ?? 0 )
        && $alias_response instanceof WP_Error
        && 403 === ( $alias_response->get_error_data()['status'] ?? 0 )
        && [] === $alias_write->validated
        && [] === $alias_write->creates
        && [] === $GLOBALS['wpdb']->queries,
        "Non-editor create with item_collections and {$alias_case} collections alias fails closed with 403 before writes."
    );
}

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true, 203 => false ];
$conflict_write    = new Rest_Controller_Regression_Item_Write_Service();
$conflict_controller = rest_controller_regression_items_controller( $conflict_write );
$conflict_request  = new Rest_Controller_Regression_Request( [
    'title'            => 'Conflicting aliases',
    'type_slug'        => 'book',
    'item_collections' => [ 17 ],
    'collections'      => [ 23 ],
] );
$conflict_permission = $conflict_controller->create_item_permissions_check( $conflict_request );
$conflict_response   = $conflict_controller->create_item( $conflict_request );
rest_controller_regression_assert(
    $conflict_permission instanceof WP_Error
    && 'rest_invalid_param' === $conflict_permission->get_error_code()
    && 400 === ( $conflict_permission->get_error_data()['status'] ?? 0 )
    && $conflict_response instanceof WP_Error
    && 'rest_invalid_param' === $conflict_response->get_error_code()
    && 400 === ( $conflict_response->get_error_data()['status'] ?? 0 )
    && [] === $conflict_write->creates,
    'Two present collection aliases selecting different non-empty sets are rejected with 400 instead of guessed.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
$agree_write      = new Rest_Controller_Regression_Item_Write_Service();
$agree_controller = rest_controller_regression_items_controller( $agree_write );
$agree_request    = new Rest_Controller_Regression_Request( [
    'title'            => 'Agreeing aliases',
    'type_slug'        => 'book',
    'item_collections' => [ 17 ],
    'collections'      => [ '17' ],
    'status'           => 'draft',
    'visibility'       => 'public',
    'is_unlisted'      => false,
    'post_to_activity' => true,
    'structure'        => [ [ 'item_id' => 92 ] ],
    'references'       => [ 92 ],
    'extra_data'       => [ 'lms_course_id' => 99 ],
] );
$agree_permission = $agree_controller->create_item_permissions_check( $agree_request );
$agree_response   = $agree_controller->create_item( $agree_request );
$agree_payload    = $agree_write->creates[0] ?? [];
rest_controller_regression_assert(
    true === $agree_permission
    && $agree_response instanceof WP_REST_Response
    && 201 === $agree_response->get_status()
    && [ 17 ] === ( $agree_payload['item_collections'] ?? null )
    && 'publish' === ( $agree_payload['item_status'] ?? '' )
    && 'private' === ( $agree_payload['visibility'] ?? '' )
    && 'default' === ( $agree_payload['access_level'] ?? '' )
    && '1' === ( $agree_payload['is_unlisted'] ?? '' )
    && '0' === ( $agree_payload['item_buddypress_activity'] ?? '' )
    && 0 === ( $agree_payload['lms_mode'] ?? 1 )
    && 0 === ( $agree_payload['item_parent_id'] ?? 1 )
    && [] === ( $agree_payload['extra_data'] ?? null )
    && ! array_key_exists( 'structure', $agree_payload )
    && ! array_key_exists( 'references', $agree_payload )
    && false === ( $agree_write->create_allow_secret_links[0] ?? null ),
    'Agreeing collection aliases create the same hardened group item as today.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
$query_write      = new Rest_Controller_Regression_Item_Write_Service();
$query_controller = rest_controller_regression_items_controller( $query_write );
$query_request    = new Rest_Controller_Regression_Request(
    [
        'title'       => 'Query collection',
        'type_slug'   => 'book',
        'collections' => [ 17 ],
        'status'      => 'draft',
        'visibility'  => 'public',
    ],
    [],
    null,
    [
        'title'     => 'Query collection',
        'type_slug' => 'book',
    ]
);
$query_permission = $query_controller->create_item_permissions_check( $query_request );
$query_response   = $query_controller->create_item( $query_request );
$query_payload    = $query_write->creates[0] ?? [];
rest_controller_regression_assert(
    true === $query_permission
    && $query_response instanceof WP_REST_Response
    && 201 === $query_response->get_status()
    && [ 17 ] === ( $query_payload['item_collections'] ?? null )
    && 'private' === ( $query_payload['visibility'] ?? '' )
    && '1' === ( $query_payload['is_unlisted'] ?? '' )
    && '0' === ( $query_payload['item_buddypress_activity'] ?? '' ),
    'Collection ids supplied in query parameters with a JSON body use the same permission and hardening path.'
);

// LIB-R-294: detaching a group collection does not let a non-editor widen a
// hardened item or reintroduce privileged writes on a later item update.
$detached_item = (object) [
    'id'                => 47,
    'is_recommendation' => 0,
    'status'            => 'publish',
    'visibility'        => 'private',
    'is_unlisted'       => 1,
    'access_level'      => 'default',
    'author_id'         => 101,
];
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_item']   = $detached_item;
$GLOBALS['wpdb']                              = new Rest_Controller_Regression_DB();
$detached_write      = new Rest_Controller_Regression_Item_Write_Service();
$detached_controller = rest_controller_regression_items_controller( $detached_write );
$detached_response   = $detached_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'                       => 47,
    'title'                    => 'Detached hardened item',
    'status'                   => 'publish',
    'visibility'               => 'public',
    'is_unlisted'              => false,
    'access_level'             => 'public',
    'post_to_activity'         => true,
    'lms_mode'                 => 1,
    'references'               => [ 92 ],
    'translation_of'           => 92,
    'append_versions'          => [ [ 'id' => 9 ] ],
    'delete_versions'          => [ 9 ],
    'append_collections'       => [ 17 ],
    'delete_collections'       => [ 17 ],
    'append_related_materials' => [ 1 ],
] ) );
$detached_payload = $detached_write->updates[0][1] ?? [];
rest_controller_regression_assert(
    $detached_response instanceof WP_REST_Response
    && 1 === count( $detached_write->updates )
    && ( ! array_key_exists( 'item_status', $detached_payload ) || 'publish' === $detached_payload['item_status'] )
    && ! array_key_exists( 'visibility', $detached_payload )
    && ! array_key_exists( 'is_unlisted', $detached_payload )
    && ! array_key_exists( 'access_level', $detached_payload )
    && '0' === ( $detached_payload['item_buddypress_activity'] ?? '' )
    && ! array_key_exists( 'lms_mode', $detached_payload )
    && ! array_key_exists( 'item_parent_id', $detached_payload )
    && true === ( $detached_write->update_allow_secret_links[0] ?? null ),
    'A detached hardened item cannot widen status, visibility, listing or access, and its update keeps stored values.'
);
foreach ( [
    'post_to_activity',
    'references',
    'translation_of',
    'append_collections',
    'delete_collections',
    'item_collections',
    'collections',
    'append_related_materials',
    'reference_additions',
    'sharing_token',
] as $detached_privileged_key ) {
    rest_controller_regression_assert(
        ! array_key_exists( $detached_privileged_key, $detached_payload ),
        "Detached hardened item update strips member-controlled {$detached_privileged_key}."
    );
}
rest_controller_regression_assert(
    [ [ 'id' => 9 ] ] === ( $detached_payload['append_versions'] ?? null )
    && [ 9 ] === ( $detached_payload['delete_versions'] ?? null ),
    'Detached member updates forward explicit version additions and deletions to the writer.'
);

$stored_detached_child = [
    'id'                  => 71,
    'title'               => 'Child title',
    'description'         => 'Child description',
    'status'              => 'publish',
    'type_term_id'        => 9,
    'type_slug'           => 'book',
    'language_code'       => 'en',
    'publisher'           => '',
    'container_title'     => '',
    'identifier_1'        => null,
    'identifier_2'        => '',
    'part_detail_1'       => '',
    'part_detail_2'       => '',
    'extent'              => '',
    'date_display'        => '2024',
    'date_end'            => null,
    'extra_data'          => [ 'child_key' => 'value' ],
    'authors'             => [
        [
            'id'           => 42,
            'name'         => 'Canonical Author',
            'role'         => 'author',
            'display_name' => null,
        ],
    ],
    'versions'            => [
        [
            'id'                => 81,
            'file_type'         => 'application/pdf',
            'source_type'       => 'local_file',
            'source_value'      => 'protected-local://item.pdf',
            'original_filename' => 'item.pdf',
            'is_encrypted'      => 0,
            'language_code'     => 'en',
            'variant_label'     => '',
            'version_role'      => 'main',
            'is_primary'        => 1,
            'timeline_group'    => 'original',
            'source_metadata'   => null,
        ],
    ],
    'structure'           => [],
    'auxiliary'           => [],
    'archetype'           => 'unit',
    'content_revision'    => 3,
    'read_only_future'    => 'ignored',
];
$request_detached_child = [
    'item_id'        => 71,
    'title'          => 'Child title',
    'description'    => 'Child description',
    'status'         => 'publish',
    'type_term_id'   => 9,
    'type_slug'      => 'book',
    'language_code'  => 'en',
    'publisher'      => '',
    'container_title' => '',
    'identifier_1'   => null,
    'identifier_2'   => '',
    'part_detail_1'  => '',
    'part_detail_2'  => '',
    'extent'         => '',
    'date_display'   => '2024',
    'date_end'       => null,
    'extra_data'     => [ 'child_key' => 'value' ],
    'authors'        => [
        [
            'author_id'    => 42,
            'role'         => 'author',
            'display_name' => null,
        ],
    ],
    'versions'       => [
        [
            'id'                => 81,
            'file_type'         => 'application/pdf',
            'source_type'       => 'local_file',
            'source_value'      => 'protected-local://item.pdf',
            'original_filename' => 'item.pdf',
            'is_encrypted'      => 0,
            'language_code'     => 'en',
            'variant_label'     => '',
            'version_role'      => 'main',
            'is_primary'        => 1,
            'timeline_group'    => 'original',
            'source_metadata'   => null,
        ],
    ],
    'delete_versions' => [],
    'structure'       => [],
    'auxiliary'       => [],
];
$detached_fields_item          = clone $detached_item;
$detached_fields_item->extra_data = json_encode( [
    'custom'                      => 'kept',
    'nested'                      => [ 'a' => 1, 'b' => 2 ],
    'periodical_cover_collage_v1' => [ 'schema_version' => 1 ],
    'file_operation_receipts_v1'  => [ 'receipt' => true ],
    'recommendation_v1'           => [ 'schema_version' => 1, 'kind' => 'community' ],
    'bibliography_provenance'     => [ 'prepared_by' => 'fixture' ],
    'bibliography_language_codes' => [ 'en' ],
] );
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_item']   = $detached_fields_item;
$GLOBALS['wpdb']                              = new Rest_Controller_Regression_DB();
$detached_fields_read             = new Rest_Controller_Regression_Item_Read_Service();
$detached_fields_read->edit_item  = [
    'id'          => 47,
    'extra_data'  => [ 'custom' => 'kept', 'nested' => [ 'a' => 1, 'b' => 2 ] ],
    'structure'   => [ $stored_detached_child ],
    'auxiliary'   => [],
];
$detached_fields_write      = new Rest_Controller_Regression_Item_Write_Service();
$detached_fields_controller = rest_controller_regression_items_controller( $detached_fields_write, $detached_fields_read );
$detached_resave_response   = $detached_fields_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'           => 47,
    'item_title'   => 'Detached hardened item',
    'item_status'  => 'publish',
    'visibility'   => 'private',
    'is_unlisted'  => true,
    'access_level' => 'default',
    'extra_data'   => [ 'nested' => [ 'b' => 2, 'a' => 1 ], 'custom' => 'kept' ],
    'structure'    => [ $request_detached_child ],
    'auxiliary'    => [],
] ) );
$detached_resave_payload = $detached_fields_write->updates[0][1] ?? [];
rest_controller_regression_assert(
    $detached_resave_response instanceof WP_REST_Response
    && 1 === count( $detached_fields_write->updates )
    && 'Detached hardened item' === ( $detached_resave_payload['item_title'] ?? '' )
    && ! array_key_exists( 'extra_data', $detached_resave_payload )
    && ! array_key_exists( 'structure', $detached_resave_payload )
    && ! array_key_exists( 'auxiliary', $detached_resave_payload ),
    'A plain re-save of a detached stored item with unchanged fields remains accepted.'
);

foreach ( [
    'extra_data' => [
        'request' => [
            'extra_data' => [ 'custom' => 'changed' ],
        ],
        'fields'  => [ 'extra_data' ],
    ],
    'structure'  => [
        'request' => [
            'structure' => [
                array_merge( $request_detached_child, [ 'title' => 'Changed child title' ] ),
            ],
        ],
        'fields'  => [ 'structure' ],
    ],
    'auxiliary'  => [
        'request' => [
            'auxiliary' => [
                [
                    'item_id'     => 0,
                    'title'       => 'New handout',
                    'type_slug'   => 'handout',
                    'type_term_id' => 12,
                ],
            ],
        ],
        'fields'  => [ 'auxiliary' ],
    ],
    'extra_data+auxiliary' => [
        'request' => [
            'extra_data' => [ 'custom' => 'changed' ],
            'auxiliary'  => [
                [
                    'item_id'      => 0,
                    'title'        => 'New handout',
                    'type_slug'    => 'handout',
                    'type_term_id' => 12,
                ],
            ],
        ],
        'fields'  => [ 'extra_data', 'auxiliary' ],
    ],
] as $detached_field_case => $detached_field ) {
    $GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
    $detached_field_read              = new Rest_Controller_Regression_Item_Read_Service();
    $detached_field_read->edit_item   = [
        'id'          => 47,
        'extra_data'  => [ 'custom' => 'kept' ],
        'structure'   => [ $stored_detached_child ],
        'auxiliary'   => [],
    ];
    $detached_field_write      = new Rest_Controller_Regression_Item_Write_Service();
    $detached_field_controller = rest_controller_regression_items_controller( $detached_field_write, $detached_field_read );
    $detached_field_response   = $detached_field_controller->update_item( new Rest_Controller_Regression_Request( array_merge( [
        'id'    => 47,
        'title' => 'Detached field change',
    ], $detached_field['request'] ) ) );
    rest_controller_regression_assert(
        $detached_field_response instanceof WP_Error
        && 400 <= (int) ( $detached_field_response->get_error_data()['status'] ?? 0 )
        && 500 > (int) ( $detached_field_response->get_error_data()['status'] ?? 0 )
        && $detached_field['fields'] === ( $detached_field_response->get_error_data()['fields'] ?? null )
        && [] === $detached_field_write->updates,
        'A detached owner update changing ' . $detached_field_case . ' is refused before the writer and names the fields.'
    );
}

$GLOBALS['rest_controller_regression_item'] = $detached_item;
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$addition_detached_write      = new Rest_Controller_Regression_Item_Write_Service();
$addition_detached_controller = rest_controller_regression_items_controller( $addition_detached_write );
$addition_detached_response   = $addition_detached_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'                  => 47,
    'title'               => 'Detached reference additions',
    'reference_additions' => [ 12 ],
] ) );
rest_controller_regression_assert(
    $addition_detached_response instanceof WP_REST_Response
    && 1 === count( $addition_detached_write->updates )
    && ! array_key_exists( 'reference_additions', $addition_detached_write->updates[0][1] ),
    'Detached hardened item update strips reference additions without touching the writer.'
);

// A non-editor update on a detached private child item keeps the stored
// parent and LMS mode while allowing ordinary metadata edits.
$child_item = (object) [
    'id'                => 48,
    'is_recommendation' => 0,
    'status'            => 'publish',
    'visibility'        => 'private',
    'is_unlisted'       => 1,
    'access_level'      => 'default',
    'parent_id'         => 12,
    'lms_mode'          => 1,
    'author_id'         => 101,
];
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_item']   = $child_item;
foreach ( [
    'zero-parent'  => [ 'item_parent_id' => 0 ],
    'other-parent' => [ 'item_parent_id' => 55 ],
    'parent-alias' => [ 'parent_id' => 77, 'lms_mode' => 0 ],
] as $child_case => $child_mutation ) {
    $GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
    $child_write      = new Rest_Controller_Regression_Item_Write_Service();
    $child_controller = rest_controller_regression_items_controller( $child_write );
    $child_response   = $child_controller->update_item( new Rest_Controller_Regression_Request( array_merge( [
        'id'    => 48,
        'title' => 'Updated private child title',
    ], $child_mutation ) ) );
    $child_payload = $child_write->updates[0][1] ?? [];
    $child_parent  = array_key_exists( 'item_parent_id', $child_payload )
        ? (int) $child_payload['item_parent_id']
        : ( array_key_exists( 'parent_id', $child_payload ) ? (int) $child_payload['parent_id'] : (int) $child_item->parent_id );
    $child_lms     = array_key_exists( 'lms_mode', $child_payload )
        ? (int) $child_payload['lms_mode']
        : (int) $child_item->lms_mode;
    rest_controller_regression_assert(
        $child_response instanceof WP_REST_Response
        && 1 === count( $child_write->updates )
        && 'Updated private child title' === ( $child_payload['item_title'] ?? '' )
        && 12 === $child_parent
        && 1 === $child_lms,
        "Detached private child update {$child_case} changes the title and retains the stored parent and LMS mode."
    );
}

// A detached non-editor owner update keeps an existing secret link: the writer
// only preserves a stored sharing token when allow_secret_links remains true.
$token_item = (object) [
    'id'                => 49,
    'is_recommendation' => 0,
    'status'            => 'publish',
    'visibility'        => 'private',
    'is_unlisted'       => 1,
    'access_level'      => 'default',
    'parent_id'         => 0,
    'lms_mode'          => 0,
    'sharing_token'     => 'stored-secret-token',
    'author_id'         => 101,
];
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_item']   = $token_item;
$GLOBALS['wpdb']                              = new Rest_Controller_Regression_DB();
$token_write      = new Rest_Controller_Regression_Item_Write_Service();
$token_controller = rest_controller_regression_items_controller( $token_write );
$token_response   = $token_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'    => 49,
    'title' => 'Updated private item title',
] ) );
$token_payload = $token_write->updates[0][1] ?? [];
$token_allowed = $token_write->update_allow_secret_links[0] ?? null;
rest_controller_regression_assert(
    $token_response instanceof WP_REST_Response
    && 1 === count( $token_write->updates )
    && 'Updated private item title' === ( $token_payload['item_title'] ?? '' )
    && ! array_key_exists( 'sharing_token', $token_payload )
    && true === $token_allowed
    && 'stored-secret-token' === ( true === $token_allowed ? $token_item->sharing_token : null ),
    'Detached private item update changes the title and keeps the stored sharing token.'
);

// Empty or falsy status inputs would resolve to publish in the writer, so a
// detached non-editor update must drop them for stored draft/pending items.
foreach ( [ 'draft', 'pending' ] as $stored_status_case ) {
    $status_guard_item = (object) [
        'id'                => 52,
        'is_recommendation' => 0,
        'status'            => $stored_status_case,
        'visibility'        => 'private',
        'is_unlisted'       => 1,
        'access_level'      => 'default',
        'parent_id'         => 0,
        'lms_mode'          => 0,
        'author_id'         => 101,
    ];
    foreach ( [
        'empty-string' => '',
        'zero-string'  => '0',
        'false'        => false,
        'empty-array'  => [],
        'punctuation'  => '!',
    ] as $status_value_case => $status_input ) {
        foreach ( [ 'status', 'item_status' ] as $status_input_key ) {
            $GLOBALS['rest_controller_regression_editor'] = false;
            $GLOBALS['rest_controller_regression_item']   = $status_guard_item;
            $GLOBALS['wpdb']                              = new Rest_Controller_Regression_DB();
            $status_guard_write      = new Rest_Controller_Regression_Item_Write_Service();
            $status_guard_controller = rest_controller_regression_items_controller( $status_guard_write );
            $status_guard_response   = $status_guard_controller->update_item( new Rest_Controller_Regression_Request( [
                'id'             => 52,
                'title'          => 'Attempted publication',
                $status_input_key => $status_input,
            ] ) );
            $status_guard_payload = $status_guard_write->updates[0][1] ?? [];
            $effective_status     = $stored_status_case;
            if ( array_key_exists( 'item_status', $status_guard_payload ) ) {
                $stored_status_value   = $status_guard_payload['item_status'];
                $sanitized_status      = is_scalar( $stored_status_value ) ? sanitize_key( (string) $stored_status_value ) : '';
                $effective_status      = $sanitized_status ? $sanitized_status : 'publish';
            }
            rest_controller_regression_assert(
                $status_guard_response instanceof WP_REST_Response
                && 1 === count( $status_guard_write->updates )
                && $stored_status_case === $effective_status
                && ( ! array_key_exists( 'item_status', $status_guard_payload ) || $stored_status_case === $status_guard_payload['item_status'] ),
                "Detached {$stored_status_case} item keeps its stored status for {$status_input_key} {$status_value_case}."
            );
        }
    }
}

// Legacy child containers are stripped on the detached and group paths.
$material_guard_item = (object) [
    'id'                => 53,
    'is_recommendation' => 0,
    'status'            => 'publish',
    'visibility'        => 'private',
    'is_unlisted'       => 1,
    'access_level'      => 'default',
    'parent_id'         => 0,
    'lms_mode'          => 0,
    'author_id'         => 101,
];
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_item']   = $material_guard_item;
$GLOBALS['wpdb']                              = new Rest_Controller_Regression_DB();
$material_write      = new Rest_Controller_Regression_Item_Write_Service();
$material_controller = rest_controller_regression_items_controller( $material_write );
$material_response   = $material_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'                => 53,
    'title'             => 'Attempted child publication',
    'related_materials' => [ [
        'item_id'    => 93,
        'title'      => 'Published child',
        'status'     => 'publish',
        'visibility' => 'public',
    ] ],
    'children'          => [ [
        'item_id'    => 94,
        'title'      => 'Published child 2',
        'status'     => 'publish',
        'visibility' => 'public',
    ] ],
] ) );
$material_payload = $material_write->updates[0][1] ?? [];
rest_controller_regression_assert(
    $material_response instanceof WP_REST_Response
    && 1 === count( $material_write->updates )
    && ! array_key_exists( 'related_materials', $material_payload )
    && ! array_key_exists( 'children', $material_payload ),
    'Detached owner update with related_materials and children sends no child mutation to the writer.'
);

$group_strip_item = (object) [
    'id'                => 54,
    'is_recommendation' => 0,
    'status'            => 'draft',
    'visibility'        => 'private',
    'is_unlisted'       => 1,
    'access_level'      => 'default',
    'parent_id'         => 0,
    'lms_mode'          => 0,
    'author_id'         => 101,
];
$GLOBALS['rest_controller_regression_editor']             = false;
$GLOBALS['rest_controller_regression_item']               = $group_strip_item;
$GLOBALS['rest_controller_regression_group_membership']   = [ 201 => true ];
$GLOBALS['wpdb']                                          = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->collection_grants                       = [ 17 ];
$group_strip_write      = new Rest_Controller_Regression_Item_Write_Service();
$group_strip_controller = rest_controller_regression_items_controller( $group_strip_write );
$group_strip_response   = $group_strip_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'                => 54,
    'title'             => 'Group child container attempt',
    'related_materials' => [ [
        'item_id'    => 95,
        'title'      => 'Published group child',
        'status'     => 'publish',
        'visibility' => 'public',
    ] ],
    'children'          => [ [ 'item_id' => 96, 'title' => 'Published group child 2' ] ],
] ) );
$group_strip_payload = $group_strip_write->updates[0][1] ?? [];
rest_controller_regression_assert(
    $group_strip_response instanceof WP_REST_Response
    && 1 === count( $group_strip_write->updates )
    && ! array_key_exists( 'related_materials', $group_strip_payload )
    && ! array_key_exists( 'children', $group_strip_payload ),
    'Group hardening strips related_materials and children from member updates.'
);

$group_draft_loss_item = (object) [
    'id'                => 60,
    'is_recommendation' => 0,
    'status'            => 'draft',
    'visibility'        => 'private',
    'is_unlisted'       => 1,
    'access_level'      => 'default',
    'parent_id'         => 12,
    'lms_mode'          => 0,
    'sharing_token'     => 'stored-group-token',
    'author_id'         => 101,
];
$GLOBALS['rest_controller_regression_editor']           = false;
$GLOBALS['rest_controller_regression_item']             = $group_draft_loss_item;
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
$GLOBALS['wpdb']                                        = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->collection_grants                     = [ 17 ];
$GLOBALS['wpdb']->stored_collection_ids                 = [ 17, 99 ];
$group_draft_write      = new Rest_Controller_Regression_Item_Write_Service();
$group_draft_controller = rest_controller_regression_items_controller( $group_draft_write );
$group_draft_response   = $group_draft_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'             => 60,
    'title'          => 'Member group draft save',
    'status'         => 'draft',
    'parent_id'      => 88,
    'extra_data'     => [ 'owner' => 'edit' ],
    'item_collections' => [ 17 ],
    'visibility'     => 'public',
    'is_unlisted'    => false,
    'access_level'   => 'public',
] ) );
$group_draft_payload = $group_draft_write->updates[0][1] ?? [];
rest_controller_regression_assert(
    $group_draft_response instanceof WP_REST_Response
    && 1 === count( $group_draft_write->updates )
    && ! array_key_exists( 'item_parent_id', $group_draft_payload )
    && ! array_key_exists( 'parent_id', $group_draft_payload )
    && ! array_key_exists( 'extra_data', $group_draft_payload ),
    'A group member update unsets parent and extra_data instead of overwriting stored values.'
);
rest_controller_regression_assert(
    true === ( $group_draft_write->update_allow_secret_links[0] ?? null )
    && ! array_key_exists( 'sharing_token', $group_draft_payload ),
    'A group member update leaves the stored sharing token policy intact.'
);
rest_controller_regression_assert(
    ! array_key_exists( 'item_status', $group_draft_payload ) || 'draft' === $group_draft_payload['item_status'],
    'A stored group draft stays a draft on a member update.'
);
rest_controller_regression_assert(
    [ 17, 99 ] === ( $group_draft_payload['item_collections'] ?? null ),
    'A group member update keeps stored memberships in collections the request does not name.'
);
rest_controller_regression_assert(
    'private' === ( $group_draft_payload['visibility'] ?? '' )
    && '1' === ( $group_draft_payload['is_unlisted'] ?? '' )
    && 'default' === ( $group_draft_payload['access_level'] ?? '' )
    && '0' === ( $group_draft_payload['item_buddypress_activity'] ?? '' )
    && 0 === ( $group_draft_payload['lms_mode'] ?? 1 ),
    'Group member hardening still keeps non-widening publication fields.'
);

foreach ( [ 'members_only', 'public_view_private_access' ] as $stored_group_access ) {
    $group_access_item = (object) [
        'id'                => 61,
        'is_recommendation' => 0,
        'status'            => 'publish',
        'visibility'        => 'private',
        'is_unlisted'       => 1,
        'access_level'      => $stored_group_access,
        'parent_id'         => 0,
        'lms_mode'          => 0,
        'author_id'         => 101,
    ];
    $GLOBALS['rest_controller_regression_editor']           = false;
    $GLOBALS['rest_controller_regression_item']             = $group_access_item;
    $GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
    $GLOBALS['wpdb']                                        = new Rest_Controller_Regression_DB();
    $GLOBALS['wpdb']->collection_grants                     = [ 17 ];
    $group_access_write      = new Rest_Controller_Regression_Item_Write_Service();
    $group_access_controller = rest_controller_regression_items_controller( $group_access_write );
    $group_access_response   = $group_access_controller->update_item( new Rest_Controller_Regression_Request( [
        'id'         => 61,
        'item_title' => 'Group item stored access update',
    ] ) );
    $group_access_payload = $group_access_write->updates[0][1] ?? [];
    rest_controller_regression_assert(
        $group_access_response instanceof WP_REST_Response
        && $stored_group_access === ( $group_access_payload['access_level'] ?? null ),
        'A group item update keeps a stored ' . $stored_group_access . ' access level.'
    );
}

$group_public_access_item = (object) [
    'id'                => 61,
    'is_recommendation' => 0,
    'status'            => 'publish',
    'visibility'        => 'private',
    'is_unlisted'       => 1,
    'access_level'      => 'public',
    'parent_id'         => 0,
    'lms_mode'          => 0,
    'author_id'         => 101,
];
$GLOBALS['rest_controller_regression_editor']           = false;
$GLOBALS['rest_controller_regression_item']             = $group_public_access_item;
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
$GLOBALS['wpdb']                                        = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->collection_grants                     = [ 17 ];
$group_public_access_write      = new Rest_Controller_Regression_Item_Write_Service();
$group_public_access_controller = rest_controller_regression_items_controller( $group_public_access_write );
$group_public_access_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'         => 61,
    'item_title' => 'Group item public access update',
] ) );
rest_controller_regression_assert(
    'default' === ( $group_public_access_write->updates[0][1]['access_level'] ?? null ),
    'A group item update changes a stored public access level to default.'
);

$group_create_access_write      = new Rest_Controller_Regression_Item_Write_Service();
$group_create_access_controller = rest_controller_regression_items_controller( $group_create_access_write );
$group_create_access_controller->create_item( new Rest_Controller_Regression_Request( [
    'title'       => 'New group item access',
    'type_slug'   => 'book',
    'collections' => [ 17 ],
] ) );
rest_controller_regression_assert(
    'default' === ( $group_create_access_write->creates[0]['access_level'] ?? null ),
    'A new group item still forces default access.'
);

foreach ( [ 'members_only', 'public_view_private_access' ] as $stored_recommendation_group_access ) {
    $group_access_recommendation = (object) [
        'id'                => 62,
        'is_recommendation' => 1,
        'status'            => 'publish',
        'visibility'        => 'private',
        'is_unlisted'       => 1,
        'access_level'      => $stored_recommendation_group_access,
        'parent_id'         => 0,
        'lms_mode'          => 0,
        'author_id'         => 101,
    ];
    $GLOBALS['rest_controller_regression_editor']           = false;
    $GLOBALS['rest_controller_regression_item']             = $group_access_recommendation;
    $GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
    $GLOBALS['wpdb']                                        = new Rest_Controller_Regression_DB();
    $GLOBALS['wpdb']->collection_grants                     = [ 17 ];
    $group_rec_access_write      = new Rest_Controller_Regression_Item_Write_Service();
    $group_rec_access_controller = rest_controller_regression_items_controller( $group_rec_access_write );
    $group_rec_access_response   = $group_rec_access_controller->update_item( new Rest_Controller_Regression_Request( [
        'id'         => 62,
        'item_title' => 'Group recommendation stored access update',
    ] ) );
    $group_rec_access_payload = $group_rec_access_write->updates[0][1] ?? [];
    rest_controller_regression_assert(
        $group_rec_access_response instanceof WP_REST_Response
        && $stored_recommendation_group_access === ( $group_rec_access_payload['access_level'] ?? null ),
        'A group recommendation update keeps a stored ' . $stored_recommendation_group_access . ' access level.'
    );
}

$GLOBALS['rest_controller_regression_item'] = $group_draft_loss_item;
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->collection_grants = [ 17 ];
$GLOBALS['wpdb']->stored_collection_ids = [ 17, 99 ];
$group_hardening_reflection = new ReflectionClass( Free_Library_REST_Items_Controller::class );
$group_hardening_method     = $group_hardening_reflection->getMethod( 'harden_group_member_item' );
$group_hardening_controller = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service() );
$group_hardening_secret     = true;
$group_hardening_result     = $group_hardening_method->invokeArgs( $group_hardening_controller, [
    [
        'item_parent_id'   => 77,
        'parent_id'        => 77,
        'extra_data'       => [ 'forged' => true ],
        'sharing_token'    => 'forged-token',
        'item_collections' => [ 17 ],
    ],
    60,
    &$group_hardening_secret,
] );
rest_controller_regression_assert(
    is_array( $group_hardening_result )
    && true === $group_hardening_secret
    && ! array_key_exists( 'item_parent_id', $group_hardening_result )
    && ! array_key_exists( 'parent_id', $group_hardening_result )
    && ! array_key_exists( 'extra_data', $group_hardening_result )
    && ! array_key_exists( 'sharing_token', $group_hardening_result )
    && [ 17, 99 ] === ( $group_hardening_result['item_collections'] ?? null ),
    'Group hardening strips stale parent, metadata and raw token inputs for stored items.'
);

// Only an editor or administrator may convert a stored non-recommendation
// item into a member recommendation.
$conversion_item = (object) [
    'id'                => 56,
    'is_recommendation' => 0,
    'status'            => 'draft',
    'visibility'        => 'private',
    'is_unlisted'       => 1,
    'access_level'      => 'default',
    'parent_id'         => 0,
    'lms_mode'          => 0,
    'author_id'         => 101,
];
$conversion_payload = [
    'id'                => 56,
    'title'             => 'Attempted recommendation conversion',
    'is_recommendation' => true,
    'versions'          => [ [
        'source_type'  => 'url',
        'source_value' => 'https://example.org/converted',
    ] ],
];
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_item']   = $conversion_item;
$GLOBALS['wpdb']                              = new Rest_Controller_Regression_DB();
$conversion_write      = new Rest_Controller_Regression_Item_Write_Service();
$conversion_controller = rest_controller_regression_items_controller( $conversion_write );
$conversion_response   = $conversion_controller->update_item( new Rest_Controller_Regression_Request( $conversion_payload ) );
rest_controller_regression_assert(
    $conversion_response instanceof WP_Error
    && 'rest_recommendation_conversion_forbidden' === $conversion_response->get_error_code()
    && 403 === ( $conversion_response->get_error_data()['status'] ?? 0 )
    && [] === $conversion_write->validated
    && [] === $conversion_write->updates,
    'A non-editor cannot convert an existing non-recommendation item into a recommendation.'
);

$GLOBALS['rest_controller_regression_editor'] = true;
$GLOBALS['rest_controller_regression_item']   = $conversion_item;
$GLOBALS['wpdb']                              = new Rest_Controller_Regression_DB();
$editor_conversion_write      = new Rest_Controller_Regression_Item_Write_Service();
$editor_conversion_controller = rest_controller_regression_items_controller( $editor_conversion_write );
$editor_conversion_response   = $editor_conversion_controller->update_item( new Rest_Controller_Regression_Request( $conversion_payload ) );
rest_controller_regression_assert(
    $editor_conversion_response instanceof WP_REST_Response
    && 1 === count( $editor_conversion_write->updates )
    && '1' === ( $editor_conversion_write->updates[0][1]['is_recommendation'] ?? '' ),
    'An editor retains the existing recommendation conversion behavior.'
);
$GLOBALS['rest_controller_regression_editor'] = false;

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$new_recommendation_write      = new Rest_Controller_Regression_Item_Write_Service();
$new_recommendation_controller = rest_controller_regression_items_controller( $new_recommendation_write );
$new_recommendation_response   = $new_recommendation_controller->create_item( new Rest_Controller_Regression_Request( [
    'title'             => 'New member recommendation',
    'is_recommendation' => true,
    'versions'          => [ [
        'source_type'  => 'url',
        'source_value' => 'https://example.org/new-recommendation',
    ] ],
] ) );
rest_controller_regression_assert(
    $new_recommendation_response instanceof WP_REST_Response
    && 201 === $new_recommendation_response->get_status()
    && '1' === ( $new_recommendation_write->creates[0]['is_recommendation'] ?? '' )
    && 'pending' === ( $new_recommendation_write->creates[0]['item_status'] ?? '' ),
    'A non-editor can still create a new member recommendation.'
);

$existing_recommendation = (object) [
    'id'                => 57,
    'is_recommendation' => 1,
    'status'            => 'pending',
    'visibility'        => 'private',
    'is_unlisted'       => 1,
    'access_level'      => 'default',
    'parent_id'         => 0,
    'lms_mode'          => 0,
    'author_id'         => 101,
];
$GLOBALS['rest_controller_regression_item'] = $existing_recommendation;
$GLOBALS['wpdb']                            = new Rest_Controller_Regression_DB();
$recommendation_edit_write      = new Rest_Controller_Regression_Item_Write_Service();
$recommendation_edit_controller = rest_controller_regression_items_controller( $recommendation_edit_write );
$recommendation_edit_response   = $recommendation_edit_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'                => 57,
    'title'             => 'Edited member recommendation',
    'is_recommendation' => true,
] ) );
rest_controller_regression_assert(
    $recommendation_edit_response instanceof WP_REST_Response
    && 1 === count( $recommendation_edit_write->updates )
    && '1' === ( $recommendation_edit_write->updates[0][1]['is_recommendation'] ?? '' ),
    'A non-editor can still edit an existing member recommendation.'
);

// A detached item with stored LMS mode keeps the authorised LMS bypass even
// when the request does not carry lms_mode itself.
$lms_stored_item = (object) [
    'id'                => 58,
    'is_recommendation' => 0,
    'status'            => 'publish',
    'visibility'        => 'private',
    'is_unlisted'       => 1,
    'access_level'      => 'default',
    'parent_id'         => 0,
    'lms_mode'          => 1,
    'author_id'         => 101,
];
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_item']   = $lms_stored_item;
$GLOBALS['wpdb']                              = new Rest_Controller_Regression_DB();
Free_Library_LMS_Authoring_Adapter::$calls  = [];
Free_Library_LMS_Authoring_Adapter::$result = rest_controller_regression_lms_operation_result( 'allow', 'legacy_global_lms_authoring', 'lms_item_group_hardening_bypass' );
$lms_stored_write      = new Rest_Controller_Regression_Item_Write_Service();
$lms_stored_controller = rest_controller_regression_items_controller( $lms_stored_write );
$lms_stored_response   = $lms_stored_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'           => 58,
    'title'        => 'Stored LMS bypass',
    'visibility'   => 'public',
    'structure'    => [ [ 'item_id' => 92 ] ],
] ) );
$lms_stored_payload = $lms_stored_write->updates[0][1] ?? [];
rest_controller_regression_assert(
    $lms_stored_response instanceof WP_REST_Response
    && 1 === count( $lms_stored_write->updates )
    && 'public' === ( $lms_stored_payload['visibility'] ?? '' )
    && isset( $lms_stored_payload['structure'] )
    && ! array_key_exists( 'lms_mode', $lms_stored_payload )
    && [ [ 'lms_item_group_hardening_bypass', 101 ] ] === Free_Library_LMS_Authoring_Adapter::$calls,
    'A detached stored LMS item keeps the exact authorised group-hardening bypass without a request lms_mode.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
Free_Library_LMS_Authoring_Adapter::$calls = [];
$lms_false_write      = new Rest_Controller_Regression_Item_Write_Service();
$lms_false_controller = rest_controller_regression_items_controller( $lms_false_write );
$lms_false_response   = $lms_false_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'         => 58,
    'title'      => 'Stored LMS bypass with false request flag',
    'lms_mode'   => false,
    'visibility' => 'public',
    'structure'  => [ [ 'item_id' => 92 ] ],
] ) );
$lms_false_payload = $lms_false_write->updates[0][1] ?? [];
rest_controller_regression_assert(
    $lms_false_response instanceof WP_REST_Response
    && 1 === count( $lms_false_write->updates )
    && 'public' === ( $lms_false_payload['visibility'] ?? '' )
    && ! array_key_exists( 'lms_mode', $lms_false_payload )
    && [ [ 'lms_item_group_hardening_bypass', 101 ] ] === Free_Library_LMS_Authoring_Adapter::$calls,
    'A stored LMS bypass unsets a falsy requested lms_mode instead of clearing the stored flag.'
);
Free_Library_LMS_Authoring_Adapter::$result = null;

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$narrow_write      = new Rest_Controller_Regression_Item_Write_Service();
$narrow_controller = rest_controller_regression_items_controller( $narrow_write );
$narrow_response   = $narrow_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'           => 47,
    'title'        => 'Narrow detached hardened item',
    'status'       => 'draft',
    'visibility'   => 'private',
    'is_unlisted'  => true,
    'access_level' => 'members_only',
] ) );
$narrow_payload = $narrow_write->updates[0][1] ?? [];
rest_controller_regression_assert(
    $narrow_response instanceof WP_REST_Response
    && 'draft' === ( $narrow_payload['item_status'] ?? '' )
    && 'private' === ( $narrow_payload['visibility'] ?? '' )
    && '1' === ( $narrow_payload['is_unlisted'] ?? '' )
    && 'members_only' === ( $narrow_payload['access_level'] ?? '' ),
    'A narrowing update of a detached hardened item remains allowed.'
);

$GLOBALS['rest_controller_regression_editor'] = true;
$GLOBALS['rest_controller_regression_item']   = $detached_item;
$GLOBALS['wpdb']                              = new Rest_Controller_Regression_DB();
$editor_detached_write      = new Rest_Controller_Regression_Item_Write_Service();
$editor_detached_controller = rest_controller_regression_items_controller( $editor_detached_write );
$editor_detached_response   = $editor_detached_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'           => 47,
    'title'        => 'Editor detached update',
    'visibility'   => 'public',
    'is_unlisted'  => false,
    'access_level' => 'public',
    'structure'    => [ [ 'item_id' => 92 ] ],
] ) );
$editor_detached_payload = $editor_detached_write->updates[0][1] ?? [];
$editor_create_write     = new Rest_Controller_Regression_Item_Write_Service();
$editor_create_response  = rest_controller_regression_items_controller( $editor_create_write )->create_item( new Rest_Controller_Regression_Request( [
    'title'      => 'Editor create without group',
    'type_slug'  => 'book',
    'visibility' => 'public',
] ) );
rest_controller_regression_assert(
    $editor_detached_response instanceof WP_REST_Response
    && 'public' === ( $editor_detached_payload['visibility'] ?? '' )
    && '0' === ( $editor_detached_payload['is_unlisted'] ?? '' )
    && 'public' === ( $editor_detached_payload['access_level'] ?? '' )
    && isset( $editor_detached_payload['structure'] )
    && true === ( $editor_detached_write->update_allow_secret_links[0] ?? null )
    && $editor_create_response instanceof WP_REST_Response
    && 201 === $editor_create_response->get_status()
    && true === ( $editor_create_write->create_allow_secret_links[0] ?? null ),
    'Editors retain unrestricted create and update behavior.'
);
$GLOBALS['rest_controller_regression_editor'] = false;

// The item form sends tags as the editor's trimmed string array.
$GLOBALS['rest_controller_regression_editor'] = true;
$tags_create_write      = new Rest_Controller_Regression_Item_Write_Service();
$tags_create_response   = rest_controller_regression_items_controller( $tags_create_write )->create_item(
    new Rest_Controller_Regression_Request(
        array(
            'title' => 'Tagged item',
            'tags'  => array( 'History', 'Politics' ),
        )
    )
);
$tags_update_write      = new Rest_Controller_Regression_Item_Write_Service();
$tags_update_response   = rest_controller_regression_items_controller( $tags_update_write )->update_item(
    new Rest_Controller_Regression_Request(
        array(
            'id'   => 43,
            'tags' => array(),
        )
    )
);
rest_controller_regression_assert(
    $tags_create_response instanceof WP_REST_Response
    && 201 === $tags_create_response->get_status()
    && 'History, Politics' === ( $tags_create_write->creates[0]['item_tags'] ?? null )
    && $tags_update_response instanceof WP_REST_Response
    && array_key_exists( 'item_tags', $tags_update_write->updates[0][1] ?? array() )
    && '' === $tags_update_write->updates[0][1]['item_tags'],
    'The item form tag array reaches the writer on create and explicit empty tags clear on update.'
);
$terminal_write    = new Rest_Controller_Regression_Item_Write_Service();
$terminal_response = rest_controller_regression_items_controller( $terminal_write )->update_item(
    new Rest_Controller_Regression_Request(
        array(
            'id'                      => 43,
            'structure'               => array( array( 'item_id' => 45, 'delete' => '1' ) ),
            'auxiliary'               => array( array( 'item_id' => 48, 'detach' => '1' ) ),
            'delete_related_materials' => array( 99 ),
        )
    )
);
$terminal_payload = $terminal_write->updates[0][1] ?? array();
rest_controller_regression_assert(
    $terminal_response instanceof WP_REST_Response
    && array( array( 'item_id' => 45, 'delete' => '1' ) ) === ( $terminal_payload['structure'] ?? null )
    && array( array( 'item_id' => 48, 'detach' => '1' ) ) === ( $terminal_payload['auxiliary'] ?? null )
    && ! array_key_exists( 'delete_related_materials', $terminal_payload ),
    'The form terminal child entries reach the writer and the retired material delete key is not forwarded.'
);
$GLOBALS['rest_controller_regression_editor'] = false;

// List responses carry only the projection the cards and list views read.
$projected_read             = new Rest_Controller_Regression_Item_Read_Service();
$projected_read->list_result = array(
    'data'  => array(
        array(
            'id'                => 501,
            'title'             => 'List item',
            'slug'              => 'list-item',
            'description'       => 'Description',
            'permalink'         => 'https://library.example/catalogue/item/list-item/',
            'library_permalink' => 'https://library.example/library/item/list-item/',
            'visibility'        => 'public',
            'access_level'      => 'members_only',
            'media_type'        => 'document',
            'date_display'      => '2026',
            'date_created'      => '2026-01-01 00:00:00',
            'date_modified'     => '2026-01-02 00:00:00',
            'item_author'       => 'Author',
            'language_code'     => 'en',
            'is_recommendation' => false,
            'thumbnail_url'     => 'https://library.example/thumb.jpg',
            'cover_url'         => 'https://library.example/cover.jpg',
            'thumbnail_image'   => array( 'src' => 'https://library.example/thumb.jpg' ),
            'terms'             => array(
                'type'             => array( array( 'name' => 'Book', 'slug' => 'book' ) ),
                'content_category' => array( array( 'name' => 'Long category', 'slug' => 'long' ) ),
            ),
            'authors_full'      => array(
                array(
                    'id'           => 1,
                    'name'         => 'Author',
                    'display_name' => 'Author',
                    'role'         => 'author',
                    'bio'          => 'Long biography',
                    'photo_url'    => 'https://library.example/author.jpg',
                    'permalink'    => 'https://library.example/author/author/',
                ),
            ),
            'assets'            => array(
                array(
                    'id'               => 9,
                    'file_type'        => 'application/pdf',
                    'source_type'      => 'local_file',
                    'source_value'     => 'private/path.pdf',
                    'url'              => 'https://library.example/download',
                    'is_encrypted'     => true,
                    'original_filename' => 'a.pdf',
                    'language_code'    => 'en',
                    'variant_label'    => '',
                    'version_role'     => 'main',
                    'is_primary'       => true,
                    'readiness_status' => 'ready',
                    'source_metadata'  => str_repeat( 'metadata', 5000 ),
                ),
            ),
            'content_summary'   => array(
                'readable'     => true,
                'watchable'    => false,
                'downloadable' => true,
            ),
            'capabilities'      => array(
                'edit'         => true,
                'delete'       => true,
                'share'        => true,
                'read_content' => true,
            ),
            'versions'          => array(
                array(
                    'id'              => 9,
                    'source_value'    => 'private/path.pdf',
                    'source_metadata' => str_repeat( 'metadata', 5000 ),
                ),
            ),
            'extra_data'        => array( 'private_map' => str_repeat( 'extra', 5000 ) ),
            'type_config'       => array( 'field_map' => str_repeat( 'type', 5000 ) ),
            'status'            => 'publish',
            'parent_id'         => 0,
            'menu_order'        => 2,
            'publisher'         => 'Publisher',
            'available_languages' => array(
                array( 'language' => 'de', 'text' => true ),
                array( 'language' => 'pl', 'text' => false ),
            ),
            'hierarchy_included' => false,
        ),
    ),
    'total' => 1,
    'pages' => 1,
);
$projection_controller = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service(), $projected_read );
$projected_response    = $projection_controller->get_items( new Rest_Controller_Regression_Request( array( 'page' => 2 ) ) );
$projected_item        = $projected_response instanceof WP_REST_Response ? ( $projected_response->get_data()[0] ?? array() ) : array();
rest_controller_regression_assert(
    $projected_response instanceof WP_REST_Response
    && 200 === $projected_response->get_status()
    && 501 === ( $projected_item['id'] ?? null )
    && 'members_only' === ( $projected_item['access_level'] ?? null )
    && '2026-01-01 00:00:00' === ( $projected_item['date_created'] ?? null )
    && 'Publisher' === ( $projected_item['publisher'] ?? null )
    && array(
        array( 'language' => 'de', 'text' => true ),
        array( 'language' => 'pl', 'text' => false ),
    ) === ( $projected_item['available_languages'] ?? null )
    && 'https://library.example/author/author/' === ( $projected_item['authors_full'][0]['permalink'] ?? null )
    && ! array_key_exists( 'bio', $projected_item['authors_full'][0] ?? array() )
    && ! array_key_exists( 'source_metadata', $projected_item['assets'][0] ?? array() )
    && ! array_key_exists( 'versions', $projected_item )
    && ! array_key_exists( 'extra_data', $projected_item )
    && ! array_key_exists( 'type_config', $projected_item )
    && ! array_key_exists( 'content_category', $projected_item['terms'] ?? array() )
    && 'https://library.example/cover.jpg' === ( $projected_item['cover_url'] ?? null )
    && false === ( $projected_item['hierarchy_included'] ?? null ),
    'Item list rows are projected to the bounded card/list fields, keep the Network cover fallback and the hierarchy=omit marker, and leave detail and edit routes full.'
);

$GLOBALS['rest_controller_regression_item'] = $detached_item;
$GLOBALS['wpdb']                            = new Rest_Controller_Regression_DB();
Free_Library_LMS_Authoring_Adapter::$calls  = [];
Free_Library_LMS_Authoring_Adapter::$result = rest_controller_regression_lms_operation_result( 'allow', 'legacy_global_lms_authoring', 'lms_item_group_hardening_bypass' );
$lms_detached_write      = new Rest_Controller_Regression_Item_Write_Service();
$lms_detached_controller = rest_controller_regression_items_controller( $lms_detached_write );
$lms_detached_response   = $lms_detached_controller->update_item( new Rest_Controller_Regression_Request( [
    'id'           => 47,
    'title'        => 'LMS detached update',
    'lms_mode'     => 1,
    'visibility'   => 'public',
    'is_unlisted'  => false,
    'access_level' => 'public',
    'structure'    => [ [ 'item_id' => 92 ] ],
] ) );
$lms_detached_payload = $lms_detached_write->updates[0][1] ?? [];
$lms_create_write     = new Rest_Controller_Regression_Item_Write_Service();
$lms_create_response  = rest_controller_regression_items_controller( $lms_create_write )->create_item( new Rest_Controller_Regression_Request( [
    'title'      => 'LMS create',
    'type_slug'  => 'book',
    'lms_mode'   => 1,
    'visibility' => 'public',
] ) );
rest_controller_regression_assert(
    $lms_detached_response instanceof WP_REST_Response
    && 'public' === ( $lms_detached_payload['visibility'] ?? '' )
    && '0' === ( $lms_detached_payload['is_unlisted'] ?? '' )
    && 'public' === ( $lms_detached_payload['access_level'] ?? '' )
    && isset( $lms_detached_payload['structure'] )
    && true === ( $lms_detached_write->update_allow_secret_links[0] ?? null )
    && $lms_create_response instanceof WP_REST_Response
    && 201 === $lms_create_response->get_status()
    && 'public' === ( $lms_create_write->creates[0]['visibility'] ?? '' ),
    'An exact LMS-authorised write retains its existing bypass behavior.'
);
Free_Library_LMS_Authoring_Adapter::$result = null;

$GLOBALS['rest_controller_regression_item'] = (object) [ 'id' => 43, 'is_recommendation' => 1 ];
$GLOBALS['rest_controller_regression_editor'] = true;
$editor_write = new Rest_Controller_Regression_Item_Write_Service();
rest_controller_regression_items_controller( $editor_write )->update_item( new Rest_Controller_Regression_Request( [ 'id' => 43, 'item_title' => 'Editor update', 'item_status' => 'publish' ] ) );
rest_controller_regression_assert( 'publish' === ( $editor_write->updates[0][1]['item_status'] ?? '' ), 'Editors retain unrestricted recommendation update behavior.' );
rest_controller_regression_assert(
	true === ( $editor_write->update_allow_secret_links[0] ?? null ),
	'Editor updates retain the writer default that permits secret-link creation.'
);
$GLOBALS['rest_controller_regression_editor'] = false;

// Cache invalidation belongs exactly after a successful moderation transition.
$moderation_reflection = new ReflectionClass( Free_Library_REST_Moderation_Controller::class );
$moderation_controller = $moderation_reflection->newInstanceWithoutConstructor();
$GLOBALS['rest_controller_regression_editor'] = true;
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->moderation_item = (object) [ 'id' => 51, 'status' => 'pending', 'post_to_activity' => 0, 'author_id' => 1, 'title' => 'Approve', 'is_recommendation' => 1, 'visibility' => 'public', 'is_unlisted' => 0 ];
$GLOBALS['rest_controller_regression_cache_bumps'] = 0;
$approve = $moderation_controller->approve_submission( new Rest_Controller_Regression_Request( [ 'id' => 51 ] ) );
rest_controller_regression_assert( $approve instanceof WP_REST_Response && 1 === $GLOBALS['rest_controller_regression_cache_bumps'], 'Approving a pending submission bumps the public cache exactly once.' );
rest_controller_regression_assert(
    [ 'id' => 51, 'status' => 'pending' ] === ( $GLOBALS['wpdb']->moderation_update_calls[0]['where'] ?? [] )
    && [ '%d', '%s' ] === ( $GLOBALS['wpdb']->moderation_update_calls[0]['where_formats'] ?? [] ),
    'Moderation transitions use an atomic ID-and-pending-status update condition.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->moderation_item = (object) [ 'id' => 52, 'status' => 'pending', 'post_to_activity' => 0, 'author_id' => 1, 'title' => 'Reject', 'is_recommendation' => 1, 'visibility' => 'public', 'is_unlisted' => 0 ];
$GLOBALS['rest_controller_regression_cache_bumps'] = 0;
$reject = $moderation_controller->reject_submission( new Rest_Controller_Regression_Request( [ 'id' => 52 ] ) );
rest_controller_regression_assert( $reject instanceof WP_REST_Response && 1 === $GLOBALS['rest_controller_regression_cache_bumps'], 'Rejecting a pending submission bumps the public cache exactly once.' );

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->moderation_item = null;
$GLOBALS['rest_controller_regression_cache_bumps'] = 0;
$invalid = $moderation_controller->approve_submission( new Rest_Controller_Regression_Request( [ 'id' => 53 ] ) );
rest_controller_regression_assert( $invalid instanceof WP_Error && 0 === $GLOBALS['rest_controller_regression_cache_bumps'], 'Invalid moderation targets never bump the public cache.' );

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->moderation_item = (object) [ 'id' => 54, 'status' => 'pending', 'post_to_activity' => 0, 'author_id' => 1, 'title' => 'Failure', 'is_recommendation' => 1, 'visibility' => 'public', 'is_unlisted' => 0 ];
$GLOBALS['wpdb']->moderation_update_result = false;
$GLOBALS['rest_controller_regression_cache_bumps'] = 0;
$failure = $moderation_controller->approve_submission( new Rest_Controller_Regression_Request( [ 'id' => 54 ] ) );
rest_controller_regression_assert( $failure instanceof WP_Error && 'db_error' === $failure->get_error_code() && 500 === ( $failure->get_error_data()['status'] ?? 0 ) && 0 === $GLOBALS['rest_controller_regression_cache_bumps'], 'False moderation writes return a DB error and never bump the public cache.' );

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->moderation_item = (object) [ 'id' => 55, 'status' => 'pending', 'post_to_activity' => 0, 'author_id' => 1, 'title' => 'No-op', 'is_recommendation' => 1, 'visibility' => 'public', 'is_unlisted' => 0 ];
$GLOBALS['wpdb']->moderation_update_result = 0;
$GLOBALS['rest_controller_regression_cache_bumps'] = 0;
$no_op = $moderation_controller->approve_submission( new Rest_Controller_Regression_Request( [ 'id' => 55 ] ) );
rest_controller_regression_assert( $no_op instanceof WP_Error && 'moderation_transition_conflict' === $no_op->get_error_code() && 409 === ( $no_op->get_error_data()['status'] ?? 0 ) && 0 === $GLOBALS['rest_controller_regression_cache_bumps'], 'A zero-row moderation update returns a lost-transition conflict and never bumps the public cache.' );

$GLOBALS['rest_controller_regression_editor'] = false;
rest_controller_regression_assert( false === $moderation_controller->check_editor_admin_caps() && 0 === $GLOBALS['rest_controller_regression_cache_bumps'], 'Permission rejection does not reach cache invalidation.' );

// Shared collections must pass their exact grants through the regular visibility query.
$collections_controller = ( new ReflectionClass( Rest_Controller_Regression_Collections_Controller::class ) )->newInstanceWithoutConstructor();
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$reading_summary_method = new ReflectionMethod( Free_Library_REST_Collections_Controller::class, 'get_collection_reading_summary' );
$reading_summary = $reading_summary_method->invoke( $collections_controller, [ '7', 8, 7, 0, null ] );
$reading_prepared = $GLOBALS['wpdb']->prepared;
rest_controller_regression_assert(
    2 === $reading_summary['progress_count']
    && 4 === $reading_summary['saved_count']
    && [ 'bookmark' => 1, 'highlight' => 1, 'note' => 1, 'citation' => 1 ] === $reading_summary['annotation_counts'],
    'Collection reading summaries preserve the bounded aggregate response shape.'
);
rest_controller_regression_assert(
    2 === count( $reading_prepared )
    && [ 101, 7, 8 ] === $reading_prepared[0][1]
    && [ 101, 7, 8 ] === $reading_prepared[1][1]
    && str_contains( $reading_prepared[0][0], 'item_id IN (%d,%d)' )
    && str_contains( $reading_prepared[1][0], 'item_id IN (%d,%d)' ),
    'Collection reading summaries bind one user ID and one placeholder for each normalized unique item ID.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->collection_grants = [ 17, 23 ];
$GLOBALS['rest_controller_regression_editor'] = false;
$shared = $collections_controller->get_shared_with_me( new Rest_Controller_Regression_Request( [ 'per_page' => 10 ] ) );
$shared_ids = array_column( $shared->get_data(), 'id' );
$shared_query = $GLOBALS['wpdb']->collection_queries[0] ?? '';
$shared_prepare = $GLOBALS['wpdb']->collection_prepared[0] ?? [];
rest_controller_regression_assert( [ 17, 23 ] === $shared_ids, 'Regular members receive exactly their directly granted collection IDs.' );
rest_controller_regression_assert(
    str_contains( $shared_prepare['query'] ?? '', 'c.id IN (%d,%d)' )
    && [ 17, 23, 101, 101, 10, 0 ] === ( $shared_prepare['args'] ?? [] )
    && str_contains( $shared_query, "c.visibility = 'public'" )
    && str_contains( $shared_query, 'shared_access' ),
    'Direct grants use exact prepared ID placeholders while retaining the ordinary member visibility predicate.'
);

$GLOBALS['rest_controller_regression_editor'] = true;
$GLOBALS['wpdb']->editor = true;
$editor_shared = $collections_controller->get_shared_with_me( new Rest_Controller_Regression_Request( [ 'per_page' => 10 ] ) );
rest_controller_regression_assert( [ 17, 23 ] === array_column( $editor_shared->get_data(), 'id' ), 'Editors also receive exactly their directly granted collection IDs.' );

$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['wpdb']->editor = false;
$private_include = $collections_controller->get_collections( new Rest_Controller_Regression_Request( [ 'include' => [ 99 ], 'per_page' => 10 ] ) );
$private_prepare = $GLOBALS['wpdb']->collection_prepared[2] ?? [];
rest_controller_regression_assert(
    [] === $private_include->get_data()
    && str_contains( $private_prepare['query'] ?? '', 'c.id IN (%d)' )
    && [ 99, 101, 101, 10, 0 ] === ( $private_prepare['args'] ?? [] ),
    'The public route excludes an ungranted private included ID through the generated member visibility predicate.'
);

$public_include = $collections_controller->get_collections( new Rest_Controller_Regression_Request( [ 'include' => [ 100 ], 'per_page' => 10 ] ) );
rest_controller_regression_assert( [ 100 ] === array_column( $public_include->get_data(), 'id' ), 'The same exact-ID constraint still returns a public included collection.' );

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->collection_grants = [];
$empty_shared = $collections_controller->get_shared_with_me( new Rest_Controller_Regression_Request( [] ) );
rest_controller_regression_assert( [] === $empty_shared->get_data() && [] === $GLOBALS['wpdb']->collection_queries, 'No direct collection grants return an empty response instead of the broad collection list.' );

// Item reorder validates the complete batch before opening its transaction and
// only invalidates the public cache after a durable commit.
$reorder_database = static function (): Rest_Controller_Regression_DB {
	$db = new Rest_Controller_Regression_DB();
	foreach ( range( 11, 22 ) as $id ) {
		$db->reorder_rows[ $id ] = (object) array(
			'id'         => (string) $id,
			'parent_id'  => '9',
			'menu_order' => '3',
			'extra_data' => null,
			'lms_mode'   => '0',
		);
	}
	return $db;
};

$transaction_commands = static function ( Rest_Controller_Regression_DB $db ): array {
	return array_values(
		array_filter(
			$db->queries,
			static fn ( string $query ): bool => in_array(
				trim( $query ),
				array(
					'START TRANSACTION',
					'COMMIT',
					'COMMIT AND NO CHAIN NO RELEASE',
					'ROLLBACK',
					'ROLLBACK AND NO CHAIN NO RELEASE',
				),
				true
			)
		)
	);
};
$GLOBALS['rest_controller_regression_writable_checks'] = [];
$GLOBALS['rest_controller_regression_writable_failures'] = [];
$GLOBALS['rest_controller_regression_cache_bumps'] = 0;
$GLOBALS['wpdb'] = $reorder_database();
$reorder_success = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service() )->reorder_items( new Rest_Controller_Regression_Request( [
    'items' => [ [ 'id' => 11, 'menu_order' => 2 ], [ 'id' => 12, 'menu_order' => 1 ] ],
] ) );
rest_controller_regression_assert(
    $reorder_success instanceof WP_REST_Response
    && 200 === $reorder_success->get_status()
    && 1 === $GLOBALS['rest_controller_regression_cache_bumps']
    && [ 11, 12, 11, 12 ] === $GLOBALS['rest_controller_regression_writable_checks']
	&& array(
		array(
			'id'         => 11,
			'parent_id'  => 9,
			'menu_order' => 2,
		),
		array(
			'id'         => 12,
			'parent_id'  => 9,
			'menu_order' => 1,
		),
	) === $reorder_success->get_data()['items']
    && [ 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ] === $transaction_commands( $GLOBALS['wpdb'] ),
    'Successful item reordering authorizes every item, commits once, and bumps the cache once.'
);

$GLOBALS['rest_controller_regression_cache_bumps'] = 0;
$GLOBALS['wpdb'] = $reorder_database();
$GLOBALS['wpdb']->reorder_update_result = 0;
$reorder_no_op = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service() )->reorder_items( new Rest_Controller_Regression_Request( [
    'items' => [ [ 'id' => 13, 'menu_order' => 3 ] ],
] ) );
rest_controller_regression_assert(
    $reorder_no_op instanceof WP_REST_Response
	&& array(
		array(
			'id'         => 13,
			'parent_id'  => 9,
			'menu_order' => 3,
		),
	) === $reorder_no_op->get_data()['items']
    && 1 === $GLOBALS['rest_controller_regression_cache_bumps']
    && [ 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE' ] === $transaction_commands( $GLOBALS['wpdb'] ),
    'A zero-row item reorder update remains a committed no-op and still returns success.'
);

$GLOBALS['wpdb'] = $reorder_database();
$GLOBALS['wpdb']->transaction_start_result = false;
$GLOBALS['rest_controller_regression_cache_bumps'] = 0;
$reorder_start_failure = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service() )->reorder_items( new Rest_Controller_Regression_Request( [
    'items' => [ [ 'id' => 14, 'menu_order' => 1 ] ],
] ) );
rest_controller_regression_assert(
    $reorder_start_failure instanceof WP_Error
    && 'item_reorder_failed' === $reorder_start_failure->get_error_code()
    && [ 'START TRANSACTION' ] === $transaction_commands( $GLOBALS['wpdb'] )
    && [] === $GLOBALS['wpdb']->reorder_update_calls
    && 0 === $GLOBALS['rest_controller_regression_cache_bumps'],
    'A failed reorder transaction start returns the generic error before any write or cache bump.'
);

$GLOBALS['wpdb'] = $reorder_database();
$GLOBALS['wpdb']->reorder_update_result = false;
$GLOBALS['rest_controller_regression_cache_bumps'] = 0;
$reorder_update_failure = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service() )->reorder_items( new Rest_Controller_Regression_Request( [
    'items' => [ [ 'id' => 15, 'menu_order' => 1 ] ],
] ) );
rest_controller_regression_assert(
    $reorder_update_failure instanceof WP_Error
    && [ 'START TRANSACTION', 'ROLLBACK AND NO CHAIN NO RELEASE' ] === $transaction_commands( $GLOBALS['wpdb'] )
    && 0 === $GLOBALS['rest_controller_regression_cache_bumps'],
    'A failed reorder update rolls back and never reports success or bumps the cache.'
);

$GLOBALS['wpdb'] = $reorder_database();
$GLOBALS['wpdb']->transaction_commit_result = false;
$GLOBALS['rest_controller_regression_cache_bumps'] = 0;
$reorder_commit_failure = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service() )->reorder_items( new Rest_Controller_Regression_Request( [
    'items' => [ [ 'id' => 16, 'menu_order' => 1 ] ],
] ) );
rest_controller_regression_assert(
    $reorder_commit_failure instanceof WP_Error
    && [ 'START TRANSACTION', 'COMMIT AND NO CHAIN NO RELEASE', 'ROLLBACK AND NO CHAIN NO RELEASE' ] === $transaction_commands( $GLOBALS['wpdb'] )
    && 0 === $GLOBALS['rest_controller_regression_cache_bumps'],
    'A failed reorder commit performs best-effort rollback and never bumps the cache.'
);

$GLOBALS['wpdb'] = $reorder_database();
$GLOBALS['rest_controller_regression_writable_checks'] = [];
$GLOBALS['rest_controller_regression_writable_failures'] = [ 22 => new WP_Error( 'projection_forbidden', 'not writable', [ 'status' => 403 ] ) ];
$reorder_authority_failure = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service() )->reorder_items( new Rest_Controller_Regression_Request( [
    'items' => [ [ 'id' => 21, 'menu_order' => 1 ], [ 'id' => 22, 'menu_order' => 2 ] ],
] ) );
rest_controller_regression_assert(
    $reorder_authority_failure instanceof WP_Error
    && [ 21, 22 ] === $GLOBALS['rest_controller_regression_writable_checks']
    && [] === $transaction_commands( $GLOBALS['wpdb'] ),
    'Every item authority check completes before reorder transaction or writes begin.'
);
$GLOBALS['rest_controller_regression_writable_failures'] = [];

// Group-backed member writes fail closed when the existing relationship lookup
// or group authorization query cannot be trusted.
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_item'] = (object) [ 'id' => 31, 'is_recommendation' => 0 ];
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->query_failures = [ 'collection_relationships' => 'secret relationship failure' ];
$group_write = new Rest_Controller_Regression_Item_Write_Service();
$group_lookup_failure = rest_controller_regression_items_controller( $group_write )->update_item( new Rest_Controller_Regression_Request( [
    'id' => 31,
    'item_title' => 'Hostile group edit',
    'item_status' => 'publish',
    'visibility' => 'public',
    'access_level' => 'restricted',
    'is_unlisted' => false,
] ) );
rest_controller_regression_assert(
    $group_lookup_failure instanceof WP_Error
    && 'db_error' === $group_lookup_failure->get_error_code()
    && 500 === ( $group_lookup_failure->get_error_data()['status'] ?? 0 )
    && [] === $group_write->updates,
    'A group relationship database failure stops the writer before a hostile unrestricted member payload can pass through.'
);

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-quick-filter-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-quick-filters-controller.php';
$quick_controller = new Free_Library_REST_Quick_Filters_Controller();
$quick_controller->register_routes();
$GLOBALS['rest_controller_regression_authority_throw'] = true;
$quick_unavailable                                     = $quick_controller->permissions_check();
rest_controller_regression_assert( $quick_unavailable instanceof WP_Error && 'quick_filters_unavailable' === $quick_unavailable->get_error_code() && array( 'status' => 503 ) === $quick_unavailable->get_error_data(), 'Optional membership exceptions have a finite quick-filter permission refusal.' );
$GLOBALS['rest_controller_regression_authority_throw'] = false;
$quick_read_endpoint                                   = $GLOBALS['rest_controller_regression_routes']['/quick-filters'][0];
$quick_write_endpoint                                  = $GLOBALS['rest_controller_regression_routes']['/quick-filters'][1];
rest_controller_regression_assert( '__return_true' === $quick_read_endpoint['permission_callback'], 'Neutral quick-filter configuration is intentionally public.' );
$GLOBALS['rest_controller_regression_editor'] = false;
$quick_forbidden                              = call_user_func( $quick_write_endpoint['permission_callback'] );
rest_controller_regression_assert( $quick_forbidden instanceof WP_Error && 'quick_filters_forbidden' === $quick_forbidden->get_error_code() && array( 'status' => 403 ) === $quick_forbidden->get_error_data(), 'Neutral quick-filter writes retain finite catalogue authority.' );
$GLOBALS['rest_controller_regression_editor'] = true;
rest_controller_regression_assert( true === call_user_func( $quick_write_endpoint['permission_callback'] ), 'Approved editors retain neutral quick-filter write authority.' );
$quick_empty = call_user_func( $quick_write_endpoint['callback'], new Rest_Controller_Regression_Request( array() ) );
rest_controller_regression_assert( $quick_empty instanceof WP_Error && 'quick_filters_revision_required' === $quick_empty->get_error_code(), 'The neutral command requires a fresh revision before target work.' );
$items_reflection = new ReflectionClass( Free_Library_REST_Items_Controller::class );
$items_controller = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service() );
$items_controller->register_routes();
foreach ( [ '/items/bulk-update', '/items/reorder', '/items/settings/quick-filters' ] as $route ) {
    foreach ( $GLOBALS['rest_controller_regression_routes'][ $route ] as $endpoint ) {
        if ( WP_REST_Server::CREATABLE !== $endpoint['methods'] ) continue;
        $GLOBALS['rest_controller_regression_editor'] = false;
        $GLOBALS['rest_controller_regression_writable_checks'] = [];
        rest_controller_regression_assert(
            false === call_user_func( $endpoint['permission_callback'], new Rest_Controller_Regression_Request( [ 'id' => 31 ] ) ),
            'An editable item ID must not authorize catalogue-wide writes: ' . $route
        );
        rest_controller_regression_assert( [] === $GLOBALS['rest_controller_regression_writable_checks'], 'Catalogue-wide authorization must not consult a caller-selected item.' );
        $GLOBALS['rest_controller_regression_editor'] = true;
        rest_controller_regression_assert( true === call_user_func( $endpoint['permission_callback'], new Rest_Controller_Regression_Request( [ 'id' => 999 ] ) ), 'An approved editor retains catalogue-wide write access.' );
        rest_controller_regression_assert( true === call_user_func( $endpoint['permission_callback'], new Rest_Controller_Regression_Request( [] ) ), 'Catalogue-wide access does not require an item ID.' );
    }
}

$collection_params = $items_controller->get_collection_params();
rest_controller_regression_assert(
	array_key_exists( 'type', $collection_params ) && ! isset( $collection_params['type']['sanitize_callback'] ),
	'The list and facet routes pass a type slug on as it is: text clean-up strips one that is not in Latin letters.'
);
rest_controller_regression_assert(
	isset( $collection_params['orderby'], $collection_params['order'], $collection_params['tags'], $collection_params['is_recommendation'], $collection_params['bp_group_id'] )
	&& array( 'date_created', 'title', 'author', 'menu_order', 'search_relevance', 'my_rating' ) === $collection_params['orderby']['enum']
	&& array( 'asc', 'desc' ) === $collection_params['order']['enum'],
	'The public item list schema registers every selector the read service consumes.'
);
$quick_legacy                                     = $GLOBALS['rest_controller_regression_routes']['/items/settings/quick-filters'];
$GLOBALS['rest_controller_regression_body_reads'] = $GLOBALS['rest_controller_regression_body_reads'] ?? 0;
$quick_body_reads                                 = $GLOBALS['rest_controller_regression_body_reads'];
$quick_queries                                    = $GLOBALS['wpdb']->queries;
$quick_cache_bumps                                = (int) ( $GLOBALS['rest_controller_regression_cache_bumps'] ?? 0 );
$quick_retired                                    = call_user_func(
	$quick_legacy[1]['callback'],
	new Rest_Controller_Regression_Request(
		array(
			'filters' => array(),
			'enabled' => false,
		)
	)
);
rest_controller_regression_assert( $quick_retired instanceof WP_Error && 'quick_filter_legacy_write_retired' === $quick_retired->get_error_code() && array( 'status' => 410 ) === $quick_retired->get_error_data(), 'The old quick-filter writer has a finite retirement response.' );
rest_controller_regression_assert( $quick_body_reads === $GLOBALS['rest_controller_regression_body_reads'] && $quick_queries === $GLOBALS['wpdb']->queries && (int) ( $GLOBALS['rest_controller_regression_cache_bumps'] ?? 0 ) === $quick_cache_bumps, 'Retired quick-filter writes do not inspect payloads, query or invalidate.' );
$quick_legacy_read  = call_user_func( $quick_legacy[0]['callback'], new Rest_Controller_Regression_Request( array() ) );
$quick_neutral_read = call_user_func( $quick_read_endpoint['callback'] );
rest_controller_regression_assert( $quick_legacy_read instanceof WP_Error && $quick_neutral_read instanceof WP_Error && 'quick_filters_unavailable' === $quick_legacy_read->get_error_code() && $quick_legacy_read->get_error_data() === $quick_neutral_read->get_error_data(), 'The legacy and neutral reads share the finite service result on an unavailable native owner.' );
$GLOBALS['rest_controller_regression_editor'] = false;
rest_controller_regression_assert( true === $items_controller->write_item_permissions_check( new Rest_Controller_Regression_Request( [ 'id' => 31 ] ) ), 'The single-item permission callback retains item-specific edit access.' );

// Existence and LMS ownership diagnostics come only after authentication: an
// anonymous or unauthorized caller gets the opaque refusal, while an approved
// editor reaches the diagnostic even when the edit gate refuses an LMS-owned item.
$GLOBALS['rest_controller_regression_writable_checks']   = [];
$GLOBALS['rest_controller_regression_writable_failures'] = [
	41 => new WP_Error( 'library_item_managed_by_lms', 'Managed by the LMS.', [ 'status' => 409, 'lms_course_id' => 901, 'managed_by' => 'lms' ] ),
];
$GLOBALS['rest_controller_regression_share_actor'] = 0;
$anonymous_item_write                              = $items_controller->write_item_permissions_check( new Rest_Controller_Regression_Request( [ 'id' => 41 ] ) );
rest_controller_regression_assert(
	$anonymous_item_write instanceof WP_Error
	&& 'rest_not_logged_in' === $anonymous_item_write->get_error_code()
	&& 401 === ( $anonymous_item_write->get_error_data()['status'] ?? 0 )
	&& [] === $GLOBALS['rest_controller_regression_writable_checks'],
	'An anonymous item write is refused before any item-existence or LMS ownership diagnostic.'
);

$GLOBALS['rest_controller_regression_share_actor'] = 101;
$unauthorized_item_write                           = $items_controller->write_item_permissions_check( new Rest_Controller_Regression_Request( [ 'id' => 41 ] ) );
rest_controller_regression_assert(
	$unauthorized_item_write instanceof WP_Error
	&& 'rest_forbidden' === $unauthorized_item_write->get_error_code()
	&& 403 === ( $unauthorized_item_write->get_error_data()['status'] ?? 0 )
	&& ! array_key_exists( 'lms_course_id', $unauthorized_item_write->get_error_data() )
	&& [] === $GLOBALS['rest_controller_regression_writable_checks'],
	'A signed-in caller without edit authority gets no LMS course diagnostic.'
);

// The fixture gate refuses item 41 exactly as the real edit gate refuses an
// LMS-owned item; the editor must still receive the ownership diagnostic.
$GLOBALS['rest_controller_regression_editor'] = true;
$editor_item_write                            = $items_controller->write_item_permissions_check( new Rest_Controller_Regression_Request( [ 'id' => 41 ] ) );
rest_controller_regression_assert(
	$editor_item_write instanceof WP_Error
	&& 'library_item_managed_by_lms' === $editor_item_write->get_error_code()
	&& 901 === ( $editor_item_write->get_error_data()['lms_course_id'] ?? 0 )
	&& [ 41 ] === $GLOBALS['rest_controller_regression_writable_checks'],
	'An editor still receives the actionable LMS ownership diagnostic.'
);
$GLOBALS['rest_controller_regression_writable_failures'] = [];
$GLOBALS['rest_controller_regression_editor']            = false;

// An editor is not exempt from the curation gate of an editorial recommendation.
$GLOBALS['rest_controller_regression_editor']         = true;
$GLOBALS['rest_controller_regression_item']           = (object) [ 'id' => 43, 'is_recommendation' => 1 ];
$GLOBALS['rest_controller_regression_edit_gate_hook'] = static fn( $identity, $actor ): bool => 43 !== (int) $identity;
$recommendation_delete                               = $items_controller->write_item_permissions_check( new Rest_Controller_Regression_Request( [ 'id' => 43 ] ) );
rest_controller_regression_assert(
	$recommendation_delete instanceof WP_Error
	&& 'rest_forbidden' === $recommendation_delete->get_error_code()
	&& 403 === ( $recommendation_delete->get_error_data()['status'] ?? 0 ),
	'An editor without curation authority cannot delete or edit an editorial recommendation.'
);
unset( $GLOBALS['rest_controller_regression_edit_gate_hook'] );
$GLOBALS['rest_controller_regression_item'] = null;
$bulk_endpoint = $GLOBALS['rest_controller_regression_routes']['/items/bulk-update'][0];
foreach ( [ '', "-----TITLE-----\nOld item----\n-----TAGS-----obsolete----\n", '{"text":"obsolete"}', str_repeat( 'x', 100000 ) ] as $retired_body ) {
    $GLOBALS['rest_controller_regression_body_reads'] = 0;
    $retired_queries = $GLOBALS['wpdb']->queries;
    $retired_cache_bumps = (int) ( $GLOBALS['rest_controller_regression_cache_bumps'] ?? 0 );
    $retired = call_user_func( $bulk_endpoint['callback'], new Rest_Controller_Regression_Request( [ '_body' => $retired_body ] ) );
    rest_controller_regression_assert( $retired instanceof WP_Error && 'item_bulk_workflow_retired' === $retired->get_error_code() && 410 === (int) $retired->get_error_data()['status'], 'The old bulk route must return a finite retirement response.' );
    rest_controller_regression_assert( 0 === $GLOBALS['rest_controller_regression_body_reads'], 'The retired route must not read or parse the old payload.' );
    rest_controller_regression_assert( $retired_queries === $GLOBALS['wpdb']->queries && $retired_cache_bumps === (int) ( $GLOBALS['rest_controller_regression_cache_bumps'] ?? 0 ), 'Retired bulk payloads must not query or invalidate catalogue state.' );
}
$authorize_groups = $items_reflection->getMethod( 'authorize_group_collections' );
$GLOBALS['rest_controller_regression_group_member_calls'] = [];
$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$group_permission_valid = $items_controller->create_item_permissions_check( new Rest_Controller_Regression_Request( [ 'collections' => [ 17 ] ] ) );
rest_controller_regression_assert( true === $group_permission_valid, 'The public item-create permission callback accepts a current member of a valid group collection.' );

$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => false ];
$group_permission_forbidden = $items_controller->create_item_permissions_check( new Rest_Controller_Regression_Request( [ 'collections' => [ 17 ] ] ) );
rest_controller_regression_assert(
    $group_permission_forbidden instanceof WP_Error
    && 'rest_forbidden' === $group_permission_forbidden->get_error_code()
    && 403 === ( $group_permission_forbidden->get_error_data()['status'] ?? 0 ),
    'The public item-create permission callback retains a 403 for a genuine inaccessible group collection.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->query_failures = [ 'SELECT id, bp_group_id FROM' => 'secret group failure' ];
$group_permission_db_failure = $items_controller->create_item_permissions_check( new Rest_Controller_Regression_Request( [ 'collections' => [ 17 ] ] ) );
rest_controller_regression_assert(
    $group_permission_db_failure instanceof WP_Error
    && 'db_error' === $group_permission_db_failure->get_error_code()
    && 500 === ( $group_permission_db_failure->get_error_data()['status'] ?? 0 ),
    'The public item-create permission callback propagates a group authorization database failure as a generic 500.'
);

$GLOBALS['rest_controller_regression_group_membership'] = [];
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->query_failures = [ 'SELECT id, bp_group_id FROM' => 'secret group failure' ];
$group_authority_db_failure = $authorize_groups->invoke( $items_controller, [ 17 ] );
rest_controller_regression_assert(
    $group_authority_db_failure instanceof WP_Error
    && 'db_error' === $group_authority_db_failure->get_error_code()
    && 500 === ( $group_authority_db_failure->get_error_data()['status'] ?? 0 ),
    'A direct group authorization database failure is a generic 500.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => false ];
$group_inaccessible = $authorize_groups->invoke( $items_controller, [ 17 ] );
rest_controller_regression_assert(
    $group_inaccessible instanceof WP_Error
    && 'rest_group_collection_forbidden' === $group_inaccessible->get_error_code()
    && 403 === ( $group_inaccessible->get_error_data()['status'] ?? 0 ),
    'A genuine inaccessible group collection remains a 403.'
);
$GLOBALS['rest_controller_regression_group_membership'] = [];

// Group-submission authorization keeps the legacy query, row, and error
// envelope in the controller while moving only the host membership decision
// behind the operation-named adapter.
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->collections[ 7 ] = [ 'id' => 7, 'title' => 'Collection 7', 'visibility' => 'private', 'author_id' => 8, 'bp_group_id' => 207 ];
$GLOBALS['wpdb']->collections[ 4 ] = [ 'id' => 4, 'title' => 'Collection 4', 'visibility' => 'private', 'author_id' => 9, 'bp_group_id' => 204 ];
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true, 203 => true, 204 => true, 207 => true ];
$GLOBALS['rest_controller_regression_group_member_calls'] = [];
$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
$group_rows_all_members = $authorize_groups->invoke( $items_controller, [ 23, 17 ] );
rest_controller_regression_assert(
    [ 17, 23 ] === $group_rows_all_members
    && [ [ 101, 203 ], [ 101, 201 ] ] === $GLOBALS['rest_controller_regression_group_member_calls']
    && 1 === $GLOBALS['rest_controller_regression_current_user_reads'],
    'Every selected group is checked once in database row order while the normalized output is numeric-sorted and the current user is read once.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true, 203 => false ];
$GLOBALS['rest_controller_regression_group_member_calls'] = [];
$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
$group_first_denied = $authorize_groups->invoke( $items_controller, [ 23, 17 ] );
rest_controller_regression_assert(
    $group_first_denied instanceof WP_Error
    && 'rest_group_collection_forbidden' === $group_first_denied->get_error_code()
    && 'You must belong to every selected group.' === $group_first_denied->get_error_message()
    && 403 === ( $group_first_denied->get_error_data()['status'] ?? 0 )
    && [ [ 101, 203 ] ] === $GLOBALS['rest_controller_regression_group_member_calls']
    && 1 === $GLOBALS['rest_controller_regression_current_user_reads'],
    'The first denied group preserves the exact 403 envelope and stops membership checks in database row order.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
$GLOBALS['rest_controller_regression_group_member_calls'] = [];
$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
$group_invalid_row = $authorize_groups->invoke( $items_controller, [ 99 ] );
rest_controller_regression_assert(
    $group_invalid_row instanceof WP_Error
    && 'rest_group_collection_forbidden' === $group_invalid_row->get_error_code()
    && 'You must belong to every selected group.' === $group_invalid_row->get_error_message()
    && 403 === ( $group_invalid_row->get_error_data()['status'] ?? 0 )
    && [] === $GLOBALS['rest_controller_regression_group_member_calls']
    && 1 === $GLOBALS['rest_controller_regression_current_user_reads'],
    'A non-group collection row fails closed without invoking the membership host.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
$GLOBALS['rest_controller_regression_group_member_calls'] = [];
$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
$group_missing_row = $authorize_groups->invoke( $items_controller, [ 17, 404 ] );
rest_controller_regression_assert(
    $group_missing_row instanceof WP_Error
    && 'rest_group_collection_forbidden' === $group_missing_row->get_error_code()
    && 'One or more group collections are unavailable.' === $group_missing_row->get_error_message()
    && 403 === ( $group_missing_row->get_error_data()['status'] ?? 0 )
    && [] === $GLOBALS['rest_controller_regression_group_member_calls']
    && 0 === $GLOBALS['rest_controller_regression_current_user_reads'],
    'A missing collection row preserves the exact 403 envelope before reading the current user or consulting membership.'
);

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->query_failures = [ 'SELECT id, bp_group_id FROM' => 'secret group failure' ];
$GLOBALS['rest_controller_regression_group_member_calls'] = [];
$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
$group_authority_db_failure = $authorize_groups->invoke( $items_controller, [ 17 ] );
rest_controller_regression_assert(
    $group_authority_db_failure instanceof WP_Error
    && 'db_error' === $group_authority_db_failure->get_error_code()
    && 'The group collections could not be checked.' === $group_authority_db_failure->get_error_message()
    && 500 === ( $group_authority_db_failure->get_error_data()['status'] ?? 0 )
    && [] === $GLOBALS['rest_controller_regression_group_member_calls']
    && 0 === $GLOBALS['rest_controller_regression_current_user_reads'],
    'A group lookup database failure preserves the exact 500 envelope and performs no host authorization.'
);

$host_absent_process = proc_open(
    [ PHP_BINARY, __FILE__, '--child-host-absent' ],
    [ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ],
    $host_absent_pipes,
    null,
    null,
    [ 'bypass_shell' => true ]
);
rest_controller_regression_assert( is_resource( $host_absent_process ), 'The host-absent child should start.' );
fclose( $host_absent_pipes[0] );
$host_absent_stdout = stream_get_contents( $host_absent_pipes[1] );
$host_absent_stderr = stream_get_contents( $host_absent_pipes[2] );
fclose( $host_absent_pipes[1] );
fclose( $host_absent_pipes[2] );
$host_absent_exit = proc_close( $host_absent_process );
$host_absent_result = json_decode( $host_absent_stdout, true );
rest_controller_regression_assert(
    0 === $host_absent_exit
    && '' === $host_absent_stderr
    && is_array( $host_absent_result )
    && true === ( $host_absent_result['is_error'] ?? false )
    && 'rest_group_collection_forbidden' === ( $host_absent_result['code'] ?? '' )
    && 'A valid group collection is required.' === ( $host_absent_result['message'] ?? '' )
    && 403 === ( $host_absent_result['status'] ?? 0 )
    && [] === ( $host_absent_result['queries'] ?? null ),
    'When the membership host is absent, group authorization fails before any database query.'
);

// The outline route retains raw selectors and matched URL identity without cache access.
$outline_read       = new Rest_Controller_Regression_Item_Read_Service();
$outline_controller = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service(), $outline_read );
$outline_controller->register_routes();
$outline_route = $GLOBALS['rest_controller_regression_routes']['/items/(?P<id>[\d]+)/outline'];
rest_controller_regression_assert( 1 === count( $outline_route ) && WP_REST_Server::READABLE === $outline_route[0]['methods'] && '__return_true' === $outline_route[0]['permission_callback'], 'Outline route is view-only with service-owned policy.' );
$outline_args = $outline_route[0]['args'];
rest_controller_regression_assert( array( 'id', 'context', 'cursor', 'per_page', 'lang' ) === array_keys( $outline_args ) && array( 'view' ) === $outline_args['context']['enum'] && 25 === $outline_args['per_page']['default'] && 1 === $outline_args['per_page']['minimum'] && 100 === $outline_args['per_page']['maximum'] && 1024 === $outline_args['cursor']['maxLength'] && 64 === $outline_args['lang']['maxLength'], 'Outline route registers the exact finite selectors and defaults.' );
foreach ( $outline_args as $argument ) {
	rest_controller_regression_assert( 1.0 === call_user_func( $argument['sanitize_callback'], 1.0 ) && null === call_user_func( $argument['sanitize_callback'], null ), 'Outline sanitation preserves raw values for exact callback admission.' );
}
$outline_response = call_user_func(
	$outline_route[0]['callback'],
	new Rest_Controller_Regression_Request(
		array(
			'id'          => 999,
			'cursor'      => 'opaque-cursor',
			'per_page'    => '3',
			'lang'        => 'FR',
			'share_token' => 'query-outline-token',
		),
		array( 'X-Free-Library-Share-Token' => 'header-outline-token' ),
		array( 'id' => '31' )
	)
);
rest_controller_regression_assert( $outline_response instanceof WP_REST_Response && array( array( '31', 'opaque-cursor', '3', 'header-outline-token', 'FR' ) ) === $outline_read->outline_calls && array( 'Cache-Control' => 'private, no-store' ) === $outline_response->get_headers() && 31 === $outline_response->get_data()['parent_id'], 'Outline callback forwards matched URL identity, exact selectors and existing bearer-header priority; response is private.' );
$default_outline = $outline_controller->get_item_outline(
	new Rest_Controller_Regression_Request(
		array(
			'id'          => 999,
			'share_token' => 'query-outline-token',
		),
		array(),
		array( 'id' => 31 )
	)
);
rest_controller_regression_assert( $default_outline instanceof WP_REST_Response && array( 31, '', 25, 'query-outline-token', '' ) === $outline_read->outline_calls[1], 'Absent outline selectors use exact defaults and preserve query bearer.' );
foreach ( array( array( 'context' => 'edit' ), array( 'context' => null ), array( 'context' => false ), array( 'cursor' => null ), array( 'cursor' => array() ), array( 'cursor' => true ), array( 'cursor' => 1.5 ), array( 'cursor' => str_repeat( 'x', 1025 ) ), array( 'per_page' => null ), array( 'per_page' => true ), array( 'per_page' => 1.0 ), array( 'per_page' => '01' ), array( 'per_page' => 101 ), array( 'per_page' => 0 ), array( 'lang' => null ), array( 'lang' => array() ), array( 'lang' => false ), array( 'lang' => str_repeat( 'x', 65 ) ), array( 'share_token' => null ), array( 'share_token' => array() ), array( 'share_token' => str_repeat( 'x', 4097 ) ) ) as $invalid_selector ) {
	$before_outline_calls   = $outline_read->outline_calls;
	$before_outline_queries = $GLOBALS['wpdb']->queries;
	$invalid_outline        = $outline_controller->get_item_outline( new Rest_Controller_Regression_Request( $invalid_selector, array(), array( 'id' => 31 ) ) );
	rest_controller_regression_assert( $invalid_outline instanceof WP_Error && 'catalogue_outline_invalid' === $invalid_outline->get_error_code() && array( 'status' => 400 ) === $invalid_outline->get_error_data() && $before_outline_calls === $outline_read->outline_calls && $before_outline_queries === $GLOBALS['wpdb']->queries, 'Invalid raw outline selector refuses before any service, SQL or cache operation.' );
}
foreach ( array( array(), array( 'id' => null ), array( 'id' => array() ), array( 'id' => true ), array( 'id' => 1.0 ), array( 'id' => '01' ) ) as $invalid_url ) {
	$before_outline_calls = $outline_read->outline_calls;
	$invalid_outline      = $outline_controller->get_item_outline( new Rest_Controller_Regression_Request( array( 'id' => 31 ), array(), $invalid_url ) );
	rest_controller_regression_assert( $invalid_outline instanceof WP_Error && 'catalogue_outline_invalid' === $invalid_outline->get_error_code() && $before_outline_calls === $outline_read->outline_calls, 'Body/query parent cannot replace malformed or absent matched URL identity.' );
}
$outline_read->item_error = new WP_Error( 'catalogue_unavailable', 'Finite service failure.', array( 'status' => 503 ) );
rest_controller_regression_assert( $outline_read->item_error === $outline_controller->get_item_outline( new Rest_Controller_Regression_Request( array(), array(), array( 'id' => 31 ) ) ), 'Outline service errors propagate unchanged.' );
// Read selectors are admitted even when callbacks bypass native REST validation.
$projection_read       = new Rest_Controller_Regression_Item_Read_Service();
$projection_controller = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service(), $projection_read );
$projection_controller->register_routes();
$hierarchy_schema = array(
	'type'    => 'string',
	'enum'    => array( 'include', 'omit' ),
	'default' => 'include',
);
foreach ( array( '/items', '/items/(?P<id>[\d]+)', '/items/slug/(?P<slug>[^/]+)', '/items/shared-with-me' ) as $projection_route ) {
	$endpoint = $GLOBALS['rest_controller_regression_routes'][ $projection_route ][0];
	rest_controller_regression_assert( WP_REST_Server::READABLE === $endpoint['methods'] && $hierarchy_schema === $endpoint['args']['hierarchy'], 'Selected read routes expose the exact uncoerced hierarchy enum: ' . $projection_route );
	foreach ( array_slice( $GLOBALS['rest_controller_regression_routes'][ $projection_route ], 1 ) as $write_endpoint ) {
		rest_controller_regression_assert( ! isset( $write_endpoint['args']['hierarchy'] ), 'Read hierarchy selector does not enter write route arguments.' );
	}
}
$projection_schema = $projection_controller->get_item_schema()['properties'];
rest_controller_regression_assert( 'boolean' === $projection_schema['hierarchy_included']['type'] && true === $projection_schema['hierarchy_included']['readonly'] && ! isset( $projection_schema['hierarchy'] ), 'Omission marker is a read-only optional field; hierarchy is not an item write field.' );
$projection_db                 = $GLOBALS['wpdb'];
$projection_db->queries        = array();
$projection_db->query_failures = array();
// This independent permission double performs no SQL that could clear an earlier fault.
$projection_db->last_error = '';
foreach ( array( null, array(), 1, false, '', 'OMIT', 'omit!', 'other' ) as $invalid_selector ) {
	foreach ( array( 'get_items', 'get_item', 'get_item_by_slug', 'get_shared_with_me' ) as $callback ) {
		$before_queries = $GLOBALS['wpdb']->queries;
		$invalid_read   = $projection_controller->$callback(
			new Rest_Controller_Regression_Request(
				array(
					'id'        => 31,
					'slug'      => 'root',
					'hierarchy' => $invalid_selector,
				)
			)
		);
		rest_controller_regression_assert( $invalid_read instanceof WP_Error && 'rest_invalid_param' === $invalid_read->get_error_code() && 'The selected hierarchy projection is invalid.' === $invalid_read->get_error_message() && array( 'status' => 400 ) === $invalid_read->get_error_data() && $before_queries === $GLOBALS['wpdb']->queries, 'Invalid raw selectors fail before lookups, cache or service calls: ' . $callback );
	}
}
rest_controller_regression_assert( array() === $projection_read->view_calls && array() === $projection_read->root_calls && array() === $projection_read->edit_calls && array() === $projection_read->collection_reads, 'Invalid selector callbacks never invoke read services.' );
$edit_omit = $projection_controller->get_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'        => 31,
			'context'   => 'edit',
			'hierarchy' => 'omit',
		)
	)
);
rest_controller_regression_assert( $edit_omit instanceof WP_Error && 'rest_invalid_param' === $edit_omit->get_error_code() && 'Edit requests require a complete hierarchy.' === $edit_omit->get_error_message() && array( 'status' => 400 ) === $edit_omit->get_error_data() && array() === $projection_read->edit_calls, 'Edit omission fails before a complete edit service read.' );
foreach ( array( array(), array( 'hierarchy' => 'include' ) ) as $complete_selector ) {
	$edit_complete = $projection_controller->get_item(
		new Rest_Controller_Regression_Request(
			$complete_selector + array(
				'id'      => 31,
				'context' => 'edit',
			)
		)
	);
	rest_controller_regression_assert( $edit_complete instanceof WP_REST_Response && array( 'id' => 31, 'details_origin' => null ) === $edit_complete->get_data(), 'Absent/include selectors preserve the complete edit response.' );
}
$denied_edit = $projection_controller->get_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'      => 32,
			'context' => 'edit',
		)
	)
);
rest_controller_regression_assert( $denied_edit instanceof WP_Error && 'rest_forbidden' === $denied_edit->get_error_code() && array( 31, 31 ) === $projection_read->edit_calls, 'Complete edit reads still enforce existing item permission.' );

// Only the edit read says where the files and details came from.
$origin_read                   = new Rest_Controller_Regression_Item_Read_Service();
$origin_controller             = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service(), $origin_read );
$record                        = array( 'route' => 'upload', 'name' => 'scan 12 (final).pdf' );
$details_record                = array( 'route' => 'source', 'place' => 'Shelf' );
$origin_read->edit_item    = array(
	'id'       => 31,
	'versions' => array( array( 'id' => 5 ), array( 'id' => 6 ) ),
);
Free_Library_Origins::$answer  = array(
	'details' => $details_record,
	'files'   => array( 5 => $record ),
);
Free_Library_Origins::$reads   = array();
$edit_with_origins             = $origin_controller->get_item( new Rest_Controller_Regression_Request( array( 'id' => 31, 'context' => 'edit' ) ) )->get_data();
rest_controller_regression_assert( array( array( 'id' => 5, 'origin' => $record ), array( 'id' => 6, 'origin' => null ) ) === $edit_with_origins['versions'] && $details_record === $edit_with_origins['details_origin'] && array( array( 31, array( 5, 6 ) ) ) === Free_Library_Origins::$reads, 'Each version and the item carry their record on the edit read.' );
Free_Library_Origins::$answer = null;
$edit_without_records         = $origin_controller->get_item( new Rest_Controller_Regression_Request( array( 'id' => 31, 'context' => 'edit' ) ) );
rest_controller_regression_assert( $edit_without_records instanceof WP_REST_Response && null === $edit_without_records->get_data()['details_origin'] && null === $edit_without_records->get_data()['versions'][0]['origin'], 'Records that cannot be read do not fail the item.' );
Free_Library_Origins::$reads = array();
$public_read                 = $origin_controller->get_item( new Rest_Controller_Regression_Request( array( 'id' => 31 ) ) );
$public_list                 = $origin_controller->get_items( new Rest_Controller_Regression_Request( array( 'page' => 1 ) ) );
rest_controller_regression_assert( $public_read instanceof WP_REST_Response && ! array_key_exists( 'details_origin', $public_read->get_data() ) && ! is_wp_error( $public_list ) && array() === Free_Library_Origins::$reads, 'A public read and a list read no record.' );

$edit_origin_database = $GLOBALS['wpdb'];
$edit_origin_actor    = get_current_user_id();
$edit_had_actor       = array_key_exists( 'rest_controller_regression_share_actor', $GLOBALS );
$edit_actor_preimage  = $GLOBALS['rest_controller_regression_share_actor'] ?? null;
$edit_request         = new Rest_Controller_Regression_Request(
	array(
		'id'      => 31,
		'context' => 'edit',
	)
);
try {
	foreach ( array( 'principal', 'driver', 'throw' ) as $gate_fault ) {
		$before_edit_calls                                    = $projection_read->edit_calls;
		$GLOBALS['rest_controller_regression_edit_gate_hook'] = static function ( $identity, $actor ) use ( $gate_fault, $edit_origin_actor ): bool {
			rest_controller_regression_assert( 31 === $identity && $actor === $edit_origin_actor, 'Root edit authority uses the original explicit principal.' );
			if ( 'principal' === $gate_fault ) {
				$GLOBALS['rest_controller_regression_share_actor'] = $edit_origin_actor + 1;
			} elseif ( 'driver' === $gate_fault ) {
				$GLOBALS['wpdb'] = new stdClass(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Controlled REST fixture origin fault; the exact port is restored.
			} else {
				throw new RuntimeException( 'Synthetic edit authority unavailable.' );
			}
			return true;
		};
		$refused = $projection_controller->get_item( $edit_request );
		rest_controller_regression_assert( $refused instanceof WP_Error && 'catalogue_unavailable' === $refused->get_error_code() && array( 'status' => 503 ) === $refused->get_error_data() && $before_edit_calls === $projection_read->edit_calls, 'Changed or unavailable edit authority cannot start the read service.' );
		$GLOBALS['wpdb']                                   = $edit_origin_database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the owned REST fixture database after the fault.
		$GLOBALS['rest_controller_regression_share_actor'] = $edit_origin_actor;
	}
	unset( $GLOBALS['rest_controller_regression_edit_gate_hook'] );
	foreach ( array( false, true ) as $returned_error ) {
		$projection_read->item_error = $returned_error ? new WP_Error( 'foreign_error', 'Unpublishable origin data.', array( 'status' => 404 ) ) : null;
		foreach ( array( 'principal', 'driver' ) as $read_fault ) {
			$GLOBALS['rest_controller_regression_edit_read_hook'] = static function () use ( $read_fault, $edit_origin_actor ): void {
				if ( 'principal' === $read_fault ) {
					$GLOBALS['rest_controller_regression_share_actor'] = $edit_origin_actor + 1;
				} else {
					$GLOBALS['wpdb'] = new stdClass(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Controlled REST fixture origin fault; the exact port is restored.
				}
			};
			$refused = $projection_controller->get_item( $edit_request );
			rest_controller_regression_assert( $refused instanceof WP_Error && 'catalogue_unavailable' === $refused->get_error_code() && array( 'status' => 503 ) === $refused->get_error_data(), 'Old-principal or old-driver data and errors cannot cross the REST boundary.' );
			$GLOBALS['wpdb']                                   = $edit_origin_database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the owned REST fixture database after the fault.
			$GLOBALS['rest_controller_regression_share_actor'] = $edit_origin_actor;
		}
	}
	$projection_read->item_error = null;
	foreach ( array( false, true ) as $throw_with_drift ) {
		$expected_throw                                       = new RuntimeException( 'Original edit-read exception.' );
		$GLOBALS['rest_controller_regression_edit_read_hook'] = static function () use ( $throw_with_drift, $edit_origin_actor, $expected_throw ): void {
			if ( $throw_with_drift ) {
				$GLOBALS['rest_controller_regression_share_actor'] = $edit_origin_actor + 1;
			}
			throw $expected_throw;
		};
		try {
			$refused = $projection_controller->get_item( $edit_request );
			rest_controller_regression_assert( $throw_with_drift && $refused instanceof WP_Error && 'catalogue_unavailable' === $refused->get_error_code(), 'A thrown read under lost context returns only unavailability.' );
		} catch ( RuntimeException $actual_throw ) {
			rest_controller_regression_assert( ! $throw_with_drift && $expected_throw === $actual_throw, 'A stable read preserves its original exception object.' );
		}
		$GLOBALS['rest_controller_regression_share_actor'] = $edit_origin_actor;
	}
} finally {
	unset( $GLOBALS['rest_controller_regression_edit_gate_hook'], $GLOBALS['rest_controller_regression_edit_read_hook'] );
	$GLOBALS['wpdb']             = $edit_origin_database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the owned REST fixture database after the fault.
	$projection_read->item_error = null;
	if ( $edit_had_actor ) {
		$GLOBALS['rest_controller_regression_share_actor'] = $edit_actor_preimage;
	} else {
		unset( $GLOBALS['rest_controller_regression_share_actor'] );
	}
}
$view_omit = $projection_controller->get_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'               => 31,
			'hierarchy'        => 'omit',
			'share_token'      => 'query-token',
			'lang'             => 'fr',
			'content_language' => 'de',
		),
		array( 'X-Free-Library-Share-Token' => 'header-token' )
	)
);
rest_controller_regression_assert( $view_omit instanceof WP_REST_Response && false === $view_omit->get_data()['hierarchy_included'] && array( array( 31, 'header-token', 'fr' ) ) === $projection_read->root_calls && array() === $projection_read->view_calls, 'View omission dispatches root read with existing header priority and requested language.' );
$GLOBALS['wpdb']->slug_id = 31;
$slug_omit                = $projection_controller->get_item_by_slug(
	new Rest_Controller_Regression_Request(
		array(
			'slug'             => 'root',
			'hierarchy'        => 'omit',
			'share_token'      => 'query-token',
			'content_language' => 'de',
		)
	)
);
rest_controller_regression_assert( $slug_omit instanceof WP_REST_Response && array( 31, 'query-token', 'de' ) === $projection_read->root_calls[1], 'Slug omission reuses ID routing and preserves query token/language fallback.' );
$default_view = $projection_controller->get_item( new Rest_Controller_Regression_Request( array( 'id' => 31 ) ) );
$include_view = $projection_controller->get_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'        => 31,
			'hierarchy' => 'include',
		)
	)
);
rest_controller_regression_assert( $default_view instanceof WP_REST_Response && $default_view->get_data() == $include_view->get_data() && 2 === count( $projection_read->view_calls ) && ! array_key_exists( 'hierarchy_included', $default_view->get_data() ), 'Absent/include view selectors retain default service dispatch and shape.' );
$GLOBALS['rest_controller_regression_catalogue_cache']  = true;
$GLOBALS['rest_controller_regression_cache_key_inputs'] = array();
foreach ( array( 'include', 'omit' ) as $selector ) {
	$projection_controller->get_items(
		new Rest_Controller_Regression_Request(
			array(
				'hierarchy' => $selector,
			)
		)
	);
}
$key_inputs = $GLOBALS['rest_controller_regression_cache_key_inputs'];
rest_controller_regression_assert( 2 === count( $key_inputs ) && ! isset( $key_inputs[0][1]['params']['hierarchy'] ) && 'omit' === $key_inputs[1][1]['params']['hierarchy'], 'The full list, which is the route default, keys as the plain request and the list without its hierarchy keys as its own entry.' );
$GLOBALS['rest_controller_regression_catalogue_cache'] = false;
$GLOBALS['wpdb']->shared_access_rows                   = array(
	array(
		'entity_type' => 'item',
		'entity_id'   => 31,
		'user_id'     => get_current_user_id(),
	),
);
$shared_omit   = $projection_controller->get_shared_with_me( new Rest_Controller_Regression_Request( array( 'hierarchy' => 'omit' ) ) );
$shared_params = $projection_read->collection_reads[2];
rest_controller_regression_assert( $shared_omit instanceof WP_REST_Response && array( 31 ) === $shared_params['include'] && 'omit' === $shared_params['hierarchy'], 'Shared-with-me preserves its grant identities and forwards explicit omission through catalogue dispatch.' );
unset( $GLOBALS['rest_controller_regression_catalogue_cache'] );
// Read-side SQL errors must not be mistaken for ordinary empty or missing data.
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->query_failures = [ 'WHERE slug' => 'secret slug failure' ];
$slug_failure = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service() )->get_item_by_slug( new Rest_Controller_Regression_Request( [ 'slug' => 'broken' ] ) );
rest_controller_regression_assert( $slug_failure instanceof WP_Error && 'db_error' === $slug_failure->get_error_code() && 500 === ( $slug_failure->get_error_data()['status'] ?? 0 ), 'A slug lookup database failure is a generic 500, not a 404.' );

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->query_failures = [ 'SELECT entity_id FROM' => 'secret shared-items failure' ];
$shared_items_failure = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service() )->get_shared_with_me( new Rest_Controller_Regression_Request( [] ) );
rest_controller_regression_assert( $shared_items_failure instanceof WP_Error && 'db_error' === $shared_items_failure->get_error_code() && 500 === ( $shared_items_failure->get_error_data()['status'] ?? 0 ), 'A shared-with-me database failure is a generic 500, not an empty response.' );

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->query_failures = [ 'SELECT visibility, sharing_token' => 'secret item-sharing failure' ];
$sharing_item_failure = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( [ 'id' => 32 ] ) );
rest_controller_regression_assert( $sharing_item_failure instanceof WP_Error && 'db_error' === $sharing_item_failure->get_error_code() && 500 === ( $sharing_item_failure->get_error_data()['status'] ?? 0 ), 'An item sharing-record database failure is a generic 500, not a 404.' );

$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->item_sharing_row = (object) [ 'visibility' => 'private', 'sharing_token' => 'token-32' ];
$GLOBALS['wpdb']->query_failures = [ 'SELECT user_id FROM' => 'secret shared-user failure' ];
$sharing_users_failure = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( [ 'id' => 32 ] ) );
rest_controller_regression_assert( $sharing_users_failure instanceof WP_Error && 'db_error' === $sharing_users_failure->get_error_code() && 500 === ( $sharing_users_failure->get_error_data()['status'] ?? 0 ), 'An item sharing-user database failure is a generic 500, not an empty user list.' );

$sharing_read_failed = static function ( $result ): bool {
	return $result instanceof WP_Error
		&& 'db_error' === $result->get_error_code()
		&& array( 'status' => 500 ) === $result->get_error_data()
		&& 'The item sharing could not be loaded.' === $result->get_error_message();
};
$sharing_db          = $GLOBALS['wpdb'];
$reset_sharing_read  = static function () use ( $sharing_db ): void {
	$GLOBALS['rest_controller_regression_share_actor']        = 101;
	$GLOBALS['rest_controller_regression_share_policy_calls'] = array();
	$GLOBALS['rest_controller_regression_share_policy_modes'] = array();
	$GLOBALS['rest_controller_regression_issue_policy_calls'] = array();
	$GLOBALS['rest_controller_regression_issue_policy_modes'] = array();
	$sharing_db->last_error                                   = '';
	$sharing_db->queries                                      = array();
	$sharing_db->prepared                                     = array();
	$sharing_db->query_failures                               = array();
	$sharing_db->item_sharing_row                             = null;
	$sharing_db->item_sharing_users_result                    = null;
	$sharing_db->item_sharing_users_result_enabled            = false;
	$sharing_db->item_sharing_row_diagnostic                  = null;
	$sharing_db->item_sharing_row_diagnostic_enabled          = false;
	$sharing_db->item_sharing_users_diagnostic                = null;
	$sharing_db->item_sharing_users_diagnostic_enabled        = false;
	$sharing_db->item_sharing_row_throws                      = false;
	$sharing_db->item_sharing_users_throws                    = false;
	$sharing_db->item_sharing_row_reads                       = 0;
	$sharing_db->item_sharing_users_reads                     = 0;
	$sharing_db->item_sharing_user_results                    = array();
	$sharing_db->item_sharing_user_diagnostic                 = null;
	$sharing_db->item_sharing_user_diagnostic_enabled         = false;
	$sharing_db->item_sharing_avatar_results                  = array();
	$sharing_db->item_sharing_avatar_diagnostic               = null;
	$sharing_db->item_sharing_avatar_diagnostic_enabled       = false;
	$sharing_db->item_sharing_user_lookup_calls               = array();
	$sharing_db->item_sharing_avatar_lookup_calls             = array();
};

$reset_sharing_read();
$missing_sharing_item = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
rest_controller_regression_assert(
	$missing_sharing_item instanceof WP_Error
	&& 'not_found' === $missing_sharing_item->get_error_code()
	&& 404 === ( $missing_sharing_item->get_error_data()['status'] ?? 0 )
	&& 1 === $sharing_db->item_sharing_row_reads
	&& 0 === $sharing_db->item_sharing_users_reads,
	'A clean absent item keeps its 404 response and stops before recipient reads.'
);

$reset_sharing_read();
$sharing_db->item_sharing_row                  = (object) array(
	'visibility'    => 'private',
	'sharing_token' => 'group-item-token',
);
$sharing_db->item_sharing_users_result         = array();
$sharing_db->item_sharing_users_result_enabled = true;
$GLOBALS['rest_controller_regression_issue_policy_modes'] = array( 'deny' );
$group_item_sharing                            = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
rest_controller_regression_assert(
	$group_item_sharing instanceof WP_REST_Response
	&& 200 === $group_item_sharing->get_status()
	&& false === ( $group_item_sharing->get_data()['can_issue_secret_link'] ?? null )
	&& 'group-item-token' === ( $group_item_sharing->get_data()['sharing_token'] ?? null )
	&& array( array( 32, 101 ) ) === $GLOBALS['rest_controller_regression_issue_policy_calls'],
	'A group item sharing response reports that the current actor cannot issue a secret link.'
);

$reset_sharing_read();
$sharing_db->item_sharing_row                  = (object) array(
	'visibility'    => 'private',
	'sharing_token' => null,
);
$sharing_db->item_sharing_users_result         = array(
	(object) array( 'user_id' => 2 ),
	(object) array( 'user_id' => '3' ),
	(object) array( 'user_id' => 4 ),
);
$sharing_db->item_sharing_users_result_enabled = true;
$sharing_db->item_sharing_user_results         = array(
	3 => (object) array(
		'ID'           => '3',
		'display_name' => 'Canonical user',
	),
	4 => false,
);
$sharing_db->item_sharing_avatar_results       = array( 2 => false );
$healthy_sharing                               = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
rest_controller_regression_assert(
	$healthy_sharing instanceof WP_REST_Response
	&& 200 === $healthy_sharing->get_status()
	&& array(
		'visibility'       => 'private',
		'sharing_token'    => null,
		'shared_users'     => array(
			array(
				'id'     => 2,
				'name'   => 'User 2',
				'avatar' => false,
				'notice' => null,
			),
			array(
				'id'     => 3,
				'name'   => 'Canonical user',
				'avatar' => 'https://example.org/avatar/3',
				'notice' => null,
			),
		),
		'content_revision' => 4,
		'can_issue_secret_link' => true,
	) === $healthy_sharing->get_data()
	&& array( 2, 3, 4 ) === $sharing_db->item_sharing_user_lookup_calls
	&& array( array( 32, 101 ) ) === $GLOBALS['rest_controller_regression_issue_policy_calls'],
	'Valid native and canonical IDs retain nullable tokens, avatar false, row order, and omission of a deleted user.'
);

$reset_sharing_read();
$sharing_db->item_sharing_row                  = (object) array(
	'visibility'    => 'public',
	'sharing_token' => '',
);
$sharing_db->item_sharing_users_result         = array();
$sharing_db->item_sharing_users_result_enabled = true;
$empty_sharing                                 = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
rest_controller_regression_assert(
	$empty_sharing instanceof WP_REST_Response
	&& 200 === $empty_sharing->get_status()
	&& '' === ( $empty_sharing->get_data()['sharing_token'] ?? null )
	&& array() === ( $empty_sharing->get_data()['shared_users'] ?? null ),
	'An empty stored token and a genuine empty recipient list preserve the healthy response.'
);

foreach (
	array(
		'scalar item row'       => 'fixture-private-sharing-row',
		'non-string visibility' => (object) array(
			'visibility'    => 17,
			'sharing_token' => null,
		),
		'missing token field'   => (object) array( 'visibility' => 'private' ),
		'non-string token'      => (object) array(
			'visibility'    => 'private',
			'sharing_token' => 17,
		),
	) as $malformed_item_label => $malformed_item_row
) {
	$reset_sharing_read();
	$sharing_db->item_sharing_row = $malformed_item_row;
	$malformed_item               = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
	rest_controller_regression_assert(
		$sharing_read_failed( $malformed_item )
		&& 1 === $sharing_db->item_sharing_row_reads
		&& 0 === $sharing_db->item_sharing_users_reads
		&& array() === $sharing_db->item_sharing_user_lookup_calls,
		'Malformed item sharing ' . $malformed_item_label . ' fails before recipient or metadata lookup.'
	);
}

foreach (
	array(
		'null recipient list'        => null,
		'associative recipient list' => array(
			'recipient' => (object) array( 'user_id' => 2 ),
		),
		'scalar recipient row'       => array( 'fixture-private-recipient-marker' ),
		'non-canonical recipient ID' => array( (object) array( 'user_id' => '02' ) ),
		'overflowing recipient ID'   => array( (object) array( 'user_id' => '9223372036854775808' ) ),
	) as $malformed_users_label => $malformed_users_result
) {
	$reset_sharing_read();
	$sharing_db->item_sharing_row                  = (object) array(
		'visibility'    => 'private',
		'sharing_token' => null,
	);
	$sharing_db->item_sharing_users_result         = $malformed_users_result;
	$sharing_db->item_sharing_users_result_enabled = true;
	$malformed_users                               = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
	rest_controller_regression_assert(
		$sharing_read_failed( $malformed_users )
		&& 1 === $sharing_db->item_sharing_users_reads
		&& array() === $sharing_db->item_sharing_user_lookup_calls
		&& array() === $sharing_db->item_sharing_avatar_lookup_calls,
		'Malformed item sharing ' . $malformed_users_label . ' fails before user or avatar lookup.'
	);
}

foreach (
	array(
		'row'        => null,
		'recipients' => 17,
	) as $diagnostic_read => $malformed_diagnostic
) {
	$reset_sharing_read();
	$sharing_db->item_sharing_row = (object) array(
		'visibility'    => 'private',
		'sharing_token' => null,
	);
	if ( 'row' === $diagnostic_read ) {
		$sharing_db->item_sharing_row_diagnostic_enabled = true;
		$sharing_db->item_sharing_row_diagnostic         = $malformed_diagnostic;
	} else {
		$sharing_db->item_sharing_users_diagnostic_enabled = true;
		$sharing_db->item_sharing_users_diagnostic         = $malformed_diagnostic;
	}
	$diagnostic_failure = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
	rest_controller_regression_assert(
		$sharing_read_failed( $diagnostic_failure )
		&& ( 'row' === $diagnostic_read ? 0 : 1 ) === $sharing_db->item_sharing_users_reads
		&& array() === $sharing_db->item_sharing_user_lookup_calls,
		'A malformed native diagnostic on the item ' . $diagnostic_read . ' read becomes a fixed 500.'
	);
}

foreach ( array( 'row', 'recipients' ) as $throwing_read ) {
	$reset_sharing_read();
	$sharing_db->item_sharing_row = (object) array(
		'visibility'    => 'private',
		'sharing_token' => null,
	);
	if ( 'row' === $throwing_read ) {
		$sharing_db->item_sharing_row_throws = true;
	} else {
		$sharing_db->item_sharing_users_throws = true;
	}
	$throwing_read_result = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
	rest_controller_regression_assert(
		$sharing_read_failed( $throwing_read_result )
		&& ( 'row' === $throwing_read ? 0 : 1 ) === $sharing_db->item_sharing_users_reads
		&& array() === $sharing_db->item_sharing_user_lookup_calls,
		'A thrown item ' . $throwing_read . ' read becomes a fixed 500 without later metadata calls.'
	);
}

foreach (
	array(
		'mismatched user ID'  => (object) array(
			'ID'           => 3,
			'display_name' => 'Fixture user',
		),
		'malformed user name' => (object) array(
			'ID'           => 2,
			'display_name' => 17,
		),
	) as $malformed_user_label => $malformed_user
) {
	$reset_sharing_read();
	$sharing_db->item_sharing_row                  = (object) array(
		'visibility'    => 'private',
		'sharing_token' => null,
	);
	$sharing_db->item_sharing_users_result         = array( (object) array( 'user_id' => 2 ) );
	$sharing_db->item_sharing_users_result_enabled = true;
	$sharing_db->item_sharing_user_results         = array( 2 => $malformed_user );
	$malformed_user_result                         = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
	rest_controller_regression_assert(
		$sharing_read_failed( $malformed_user_result )
		&& array() === $sharing_db->item_sharing_avatar_lookup_calls,
		'A present recipient with ' . $malformed_user_label . ' is refused before avatar projection.'
	);
}

$reset_sharing_read();
$sharing_db->item_sharing_row                  = (object) array(
	'visibility'    => 'private',
	'sharing_token' => null,
);
$sharing_db->item_sharing_users_result         = array( (object) array( 'user_id' => 2 ) );
$sharing_db->item_sharing_users_result_enabled = true;
$sharing_db->item_sharing_user_results         = array( 2 => new RuntimeException( 'fixture-private-user-lookup-marker' ) );
$throwing_user_result                          = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
rest_controller_regression_assert( $sharing_read_failed( $throwing_user_result ), 'A thrown WordPress user lookup becomes the fixed item-sharing 500.' );

foreach ( array( 17, new RuntimeException( 'fixture-private-avatar-marker' ) ) as $malformed_avatar ) {
	$reset_sharing_read();
	$sharing_db->item_sharing_row                  = (object) array(
		'visibility'    => 'private',
		'sharing_token' => null,
	);
	$sharing_db->item_sharing_users_result         = array( (object) array( 'user_id' => 2 ) );
	$sharing_db->item_sharing_users_result_enabled = true;
	$sharing_db->item_sharing_avatar_results       = array( 2 => $malformed_avatar );
	$malformed_avatar_result                       = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
	rest_controller_regression_assert(
		$sharing_read_failed( $malformed_avatar_result ),
		'A malformed or thrown avatar lookup becomes the fixed item-sharing 500.'
	);
}

$reset_sharing_read();
$sharing_db->item_sharing_row                     = (object) array(
	'visibility'    => 'private',
	'sharing_token' => null,
);
$sharing_db->item_sharing_users_result            = array( (object) array( 'user_id' => 2 ) );
$sharing_db->item_sharing_users_result_enabled    = true;
$sharing_db->item_sharing_user_results            = array( 2 => false );
$sharing_db->item_sharing_user_diagnostic         = 'fixture-private-deleted-user-query-error';
$sharing_db->item_sharing_user_diagnostic_enabled = true;
$failed_user_lookup                               = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
rest_controller_regression_assert(
	$sharing_read_failed( $failed_user_lookup )
	&& array( 2 ) === $sharing_db->item_sharing_user_lookup_calls
	&& array() === $sharing_db->item_sharing_avatar_lookup_calls,
	'A false user lookup with a native database diagnostic fails closed instead of omitting the user.'
);

$reset_sharing_read();
$sharing_db->item_sharing_row                       = (object) array(
	'visibility'    => 'private',
	'sharing_token' => null,
);
$sharing_db->item_sharing_users_result              = array( (object) array( 'user_id' => 2 ) );
$sharing_db->item_sharing_users_result_enabled      = true;
$sharing_db->item_sharing_avatar_results            = array( 2 => false );
$sharing_db->item_sharing_avatar_diagnostic         = 'fixture-private-avatar-query-error';
$sharing_db->item_sharing_avatar_diagnostic_enabled = true;
$failed_avatar_lookup                               = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
rest_controller_regression_assert(
	$sharing_read_failed( $failed_avatar_lookup )
	&& array( 2 ) === $sharing_db->item_sharing_user_lookup_calls
	&& array( 2 ) === $sharing_db->item_sharing_avatar_lookup_calls,
	'A false avatar lookup with a native database diagnostic fails closed instead of projecting false.'
);

$reset_sharing_read();

// Both authority observations retain the existing read projection boundary.
foreach ( array( array( 'deny' ), array( 'diagnostic' ), array( 'throw' ), array( 'drift' ), array( 'allow', 'deny' ) ) as $policy_modes ) {
	$reset_sharing_read();
	$sharing_db->item_sharing_row                             = (object) array(
		'visibility'    => 'private',
		'sharing_token' => null,
	);
	$GLOBALS['rest_controller_regression_share_policy_modes'] = $policy_modes;
	$policy_result   = $items_controller->get_item_sharing( new Rest_Controller_Regression_Request( array( 'id' => 32 ) ) );
	$last_mode       = end( $policy_modes );
	$expected_status = in_array( $last_mode, array( 'diagnostic', 'throw' ), true ) ? 500 : 403;
	rest_controller_regression_assert( $policy_result instanceof WP_Error && $expected_status === $policy_result->get_error_data()['status'] && array() === Free_Library_Sharing_Service::$calls, 'Read authority denial, diagnostics, throw and principal drift retain finite errors without persistence.' );
	rest_controller_regression_assert( ( 1 === count( $policy_modes ) ? 0 : 1 ) === $sharing_db->item_sharing_users_reads && count( $policy_modes ) === count( $GLOBALS['rest_controller_regression_share_policy_calls'] ), 'Initial authority refusal skips recipients; late refusal reproves the completed projection.' );
}
$reset_sharing_read();

// The actual parser and controller forward bounded native intent to one owner.
$GLOBALS['wpdb']                       = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->item_sharing_row     = (object) array(
	'visibility'    => 'private',
	'sharing_token' => 'token-40',
);
$GLOBALS['wpdb']->shared_access_rows   = array(
	array(
		'entity_type' => 'item',
		'entity_id'   => 40,
		'user_id'     => 2,
	),
);
Free_Library_Sharing_Service::$calls   = array();
Free_Library_Sharing_Service::$result  = array(
	'id'            => 40,
	'token_changed' => false,
);
Free_Library_Sharing_Service::$effects = 0;
Free_Library_Sharing_Service::$effect  = static function (): void {
	$GLOBALS['wpdb']->shared_access_rows[] = array(
		'entity_type' => 'item',
		'entity_id'   => 40,
		'user_id'     => 4,
	);
};
$share_success                         = $items_controller->share_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'       => 99,
			'user_ids' => array( 4, 2, 4 ),
		),
		array(),
		array( 'id' => 40 )
	)
);
rest_controller_regression_assert(
	$share_success instanceof WP_REST_Response && array(
		array(
			'item',
			40,
			array(
				'scope'        => 'share',
				'user_ids'     => array( 2, 4 ),
				'token_action' => 'none',
			),
			101,
		),
	) === Free_Library_Sharing_Service::$calls && 1 === Free_Library_Sharing_Service::$effects && array(
		2,
		4,
	) === array_column(
		$share_success->get_data()['shared_users'],
		'id'
	),
	'Sharing forwards sorted unique native recipients with the URL identity and projects the explicit committed owner effect.'
);
rest_controller_regression_assert( array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->delete_calls && array() === $transaction_commands( $GLOBALS['wpdb'] ), 'The controller performs no invitation SQL or transaction controls around its owner.' );

Free_Library_Sharing_Service::$calls = array();
$GLOBALS['wpdb']->queries            = array();
$invalid_share                       = $items_controller->share_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'       => 40,
			'user_ids' => array( '2' ),
		)
	)
);
rest_controller_regression_assert( $invalid_share instanceof WP_Error && 'bad_request' === $invalid_share->get_error_code() && 400 === $invalid_share->get_error_data()['status'] && array() === Free_Library_Sharing_Service::$calls && array() === $GLOBALS['wpdb']->queries, 'A scalar recipient alias fails before persistence or readback instead of being coerced.' );
$empty_share = $items_controller->share_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'       => 40,
			'user_ids' => array(),
		)
	)
);
rest_controller_regression_assert( $empty_share instanceof WP_REST_Response && array() === Free_Library_Sharing_Service::$calls && array() === $transaction_commands( $GLOBALS['wpdb'] ), 'An action-free native share intent retains its read response without entering the owner.' );

$owner_error                          = new WP_Error(
	'db_error',
	'Selected checked owner failure.',
	array(
		'status'              => 500,
		'transaction_outcome' => 'unverified',
	)
);
Free_Library_Sharing_Service::$result = $owner_error;
Free_Library_Sharing_Service::$calls  = array();
$GLOBALS['wpdb']->queries             = array();
$share_owner_failure                  = $items_controller->share_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'       => 40,
			'user_ids' => array( 5 ),
		)
	)
);
rest_controller_regression_assert( $owner_error === $share_owner_failure && 1 === count( Free_Library_Sharing_Service::$calls ) && array() === $GLOBALS['wpdb']->queries, 'The exact owner error and completion evidence propagate without response reads or compensating SQL.' );

$GLOBALS['wpdb']                                    = new Rest_Controller_Regression_DB();
$GLOBALS['wpdb']->item_sharing_row                  = (object) array(
	'visibility'    => 'private',
	'sharing_token' => 'token-40',
);
$GLOBALS['wpdb']->item_sharing_users_result_enabled = true;
$GLOBALS['wpdb']->item_sharing_users_result         = null;
Free_Library_Sharing_Service::$calls                = array();
Free_Library_Sharing_Service::$result               = array(
	'id'            => 40,
	'token_changed' => false,
);
Free_Library_Sharing_Service::$effects              = 0;
Free_Library_Sharing_Service::$effect               = static function (): void {
	$GLOBALS['wpdb']->shared_access_rows = array(
		array(
			'entity_type' => 'item',
			'entity_id'   => 40,
			'user_id'     => 5,
		),
	);
};
$share_readback_failure                             = $items_controller->share_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'       => 40,
			'user_ids' => array( 5 ),
		)
	)
);
rest_controller_regression_assert(
	$sharing_read_failed( $share_readback_failure ) && array(
		array(
			'entity_type' => 'item',
			'entity_id'   => 40,
			'user_id'     => 5,
		),
	) === $GLOBALS['wpdb']->shared_access_rows && 1 === count( Free_Library_Sharing_Service::$calls ) && 1 === Free_Library_Sharing_Service::$effects && array() === $GLOBALS['wpdb']->insert_calls && array() === $GLOBALS['wpdb']->delete_calls && array() === $transaction_commands( $GLOBALS['wpdb'] ),
	'Failed sharing readback preserves the one explicit committed owner effect without compensating SQL or another owner call.'
);

$GLOBALS['wpdb']                      = new Rest_Controller_Regression_DB();
Free_Library_Sharing_Service::$calls  = array();
Free_Library_Sharing_Service::$result = array(
	'id'            => 46,
	'token_changed' => false,
);

// Invalid item removal intent stops before the database and preserves current rows.
$item_unshare_db                          = $GLOBALS['wpdb'];
$item_unshare_db->queries                 = array();
$item_unshare_db->prepared                = array();
$item_unshare_db->insert_calls            = array();
$item_unshare_db->delete_calls            = array();
$item_unshare_db->reorder_update_calls    = array();
$item_unshare_db->moderation_update_calls = array();
$item_unshare_db->moderation_updates      = 0;
$item_unshare_db->last_error              = '';
$item_unshare_db->delete_result           = 1;
$item_unshare_db->item_sharing_row        = (object) array(
	'visibility'    => 'private',
	'sharing_token' => 'private-item-token-before',
);
$item_unshare_db->shared_access_rows      = array(
	array(
		'entity_type' => 'item',
		'entity_id'   => 46,
		'user_id'     => 5,
	),
	array(
		'entity_type' => 'item',
		'entity_id'   => 46,
		'user_id'     => 7,
	),
);
$item_unshare_item_before                 = get_object_vars( $item_unshare_db->item_sharing_row );
$item_unshare_grants_before               = $item_unshare_db->shared_access_rows;
$invalid_item_unshare_requests            = array(
	array(
		'params' => array( 'id' => 46 ),
		'code'   => 'item_unshare_intent_required',
		'status' => 410,
		'label'  => 'omitted intent',
	),
	array(
		'params' => array(
			'id'      => 46,
			'user_id' => 0,
		),
		'code'   => 'bad_request',
		'status' => 400,
		'label'  => 'zero user ID',
	),
	array(
		'params' => array(
			'id'      => 46,
			'user_id' => null,
		),
		'code'   => 'bad_request',
		'status' => 400,
		'label'  => 'null user ID',
	),
	array(
		'params' => array(
			'id'      => 46,
			'user_id' => array(),
		),
		'code'   => 'bad_request',
		'status' => 400,
		'label'  => 'array user ID',
	),
	array(
		'params' => array(
			'id'        => 46,
			'user_id'   => 5,
			'all_users' => true,
		),
		'code'   => 'bad_request',
		'status' => 400,
		'label'  => 'conflicting intents',
	),
	array(
		'params' => array(
			'id'        => 46,
			'all_users' => 'true',
		),
		'code'   => 'bad_request',
		'status' => 400,
		'label'  => 'string all-users flag',
	),
);
foreach ( $invalid_item_unshare_requests as $invalid_item_unshare_request ) {
	$result = $items_controller->unshare_item(
		new Rest_Controller_Regression_Request( $invalid_item_unshare_request['params'] )
	);
	rest_controller_regression_assert(
		$result instanceof WP_Error
		&& $invalid_item_unshare_request['code'] === $result->get_error_code()
		&& ( $result->get_error_data()['status'] ?? null ) === $invalid_item_unshare_request['status'],
		'Invalid item unshare ' . $invalid_item_unshare_request['label'] . ' returns its finite error.'
	);
	rest_controller_regression_assert(
		array() === $item_unshare_db->queries
		&& array() === $item_unshare_db->prepared
		&& array() === $item_unshare_db->delete_calls
		&& array() === $item_unshare_db->insert_calls
		&& array() === $item_unshare_db->reorder_update_calls
		&& array() === $item_unshare_db->moderation_update_calls
		&& 0 === $item_unshare_db->moderation_updates
		&& array() === Free_Library_Sharing_Service::$calls
		&& 0 === $item_unshare_db->item_sharing_row_reads
		&& 0 === $item_unshare_db->item_sharing_users_reads
		&& get_object_vars( $item_unshare_db->item_sharing_row ) === $item_unshare_item_before
		&& $item_unshare_grants_before === $item_unshare_db->shared_access_rows,
		'Invalid item unshare ' . $invalid_item_unshare_request['label'] . ' has no database effects or preimage changes.'
	);
}

// Named and all-users removal share one explicit checked-owner interface.
Free_Library_Sharing_Service::$calls   = array();
Free_Library_Sharing_Service::$effects = 0;
Free_Library_Sharing_Service::$effect  = static function () use ( $item_unshare_db ): void {
	$item_unshare_db->shared_access_rows = array(
		array(
			'entity_type' => 'item',
			'entity_id'   => 46,
			'user_id'     => 7,
		),
	);
};
$named_item_unshare                    = $items_controller->unshare_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'      => 99,
			'user_id' => '5',
		),
		array(),
		array( 'id' => 46 )
	)
);
rest_controller_regression_assert(
	$named_item_unshare instanceof WP_REST_Response && array(
		array(
			'item',
			46,
			array(
				'scope'   => 'user',
				'user_id' => 5,
			),
			101,
		),
	) === Free_Library_Sharing_Service::$calls && 1 === Free_Library_Sharing_Service::$effects && array() === $item_unshare_db->delete_calls,
	'A canonical removal recipient forwards its named intent and URL target to the owner without controller DELETE SQL.'
);
rest_controller_regression_assert( get_object_vars( $item_unshare_db->item_sharing_row ) === $item_unshare_item_before && 'private-item-token-before' === $named_item_unshare->get_data()['sharing_token'] && array( 7 ) === array_column( $named_item_unshare->get_data()['shared_users'], 'id' ), 'Named removal readback preserves item privacy/token and projects the configured remaining invitation.' );

Free_Library_Sharing_Service::$calls   = array();
Free_Library_Sharing_Service::$effects = 0;
Free_Library_Sharing_Service::$effect  = static function () use ( $item_unshare_db ): void {
	$item_unshare_db->shared_access_rows = array();
};
$all_item_unshare                      = $items_controller->unshare_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'        => 46,
			'all_users' => true,
		)
	)
);
rest_controller_regression_assert( $all_item_unshare instanceof WP_REST_Response && array( array( 'item', 46, array( 'scope' => 'all' ), 101 ) ) === Free_Library_Sharing_Service::$calls && 1 === Free_Library_Sharing_Service::$effects && array() === $item_unshare_db->delete_calls, 'Explicit all-users removal forwards only its all scope and invokes the owner once.' );
rest_controller_regression_assert( get_object_vars( $item_unshare_db->item_sharing_row ) === $item_unshare_item_before && 'private-item-token-before' === $all_item_unshare->get_data()['sharing_token'] && array() === $all_item_unshare->get_data()['shared_users'], 'All-users removal readback preserves metadata and projects the configured empty invitation set.' );

$item_unshare_db->last_error                        = '';
$item_unshare_db->queries                           = array();
$item_unshare_db->prepared                          = array();
$item_unshare_db->item_sharing_users_result_enabled = true;
$item_unshare_db->item_sharing_users_result         = null;
$item_unshare_db->shared_access_rows                = array(
	array(
		'entity_type' => 'item',
		'entity_id'   => 46,
		'user_id'     => 5,
	),
	array(
		'entity_type' => 'item',
		'entity_id'   => 46,
		'user_id'     => 7,
	),
);
Free_Library_Sharing_Service::$calls                = array();
Free_Library_Sharing_Service::$effects              = 0;
Free_Library_Sharing_Service::$effect               = static function () use ( $item_unshare_db ): void {
	$item_unshare_db->shared_access_rows = array(
		array(
			'entity_type' => 'item',
			'entity_id'   => 46,
			'user_id'     => 7,
		),
	);
};
$unshare_readback_failure                           = $items_controller->unshare_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'      => 46,
			'user_id' => 5,
		)
	)
);
rest_controller_regression_assert(
	$sharing_read_failed( $unshare_readback_failure ) && array(
		array(
			'entity_type' => 'item',
			'entity_id'   => 46,
			'user_id'     => 7,
		),
	) === $item_unshare_db->shared_access_rows && 1 === count( Free_Library_Sharing_Service::$calls ) && 1 === Free_Library_Sharing_Service::$effects && get_object_vars( $item_unshare_db->item_sharing_row ) === $item_unshare_item_before,
	'A failed post-unshare response preserves the explicit committed named removal, unrelated grant and original metadata.'
);
rest_controller_regression_assert( array( 'SELECT visibility, sharing_token, content_revision FROM wp_free_library_items WHERE id = 46', "SELECT user_id FROM wp_free_library_shared_access WHERE entity_type = 'item' AND entity_id = 46" ) === $item_unshare_db->queries && array() === $item_unshare_db->delete_calls && array() === $item_unshare_db->insert_calls && array() === $item_unshare_db->reorder_update_calls && array() === $transaction_commands( $item_unshare_db ), 'Failed removal response retains both established SELECT shapes without compensating SQL or transaction controls.' );

// Global LMS authoring decisions are operation-specific, principal-bound, and
// fail closed without changing the established REST error or group-hardening
// envelopes.
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_writable_failures'] = [];
$GLOBALS['rest_controller_regression_writable_checks'] = [];
$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
Free_Library_LMS_Authoring_Adapter::$throw = false;
Free_Library_LMS_Authoring_Adapter::$calls = [];
Free_Library_LMS_Authoring_Adapter::$result = rest_controller_regression_lms_operation_result();
$lms_create_allow = $items_controller->create_item_permissions_check( new Rest_Controller_Regression_Request( [ 'id' => 81, 'lms_mode' => 1 ] ) );
rest_controller_regression_assert(
    true === $lms_create_allow
    && [ [ 'lms_item_create', 101 ] ] === Free_Library_LMS_Authoring_Adapter::$calls
    && 1 === $GLOBALS['rest_controller_regression_current_user_reads']
    && [ 81 ] === $GLOBALS['rest_controller_regression_writable_checks'],
    'LMS item creation delegates one explicit principal and exact operation after the projection guard.'
);

$lms_create_cases = [
	null,
	false,
	'scalar-authority',
	new stdClass(),
    rest_controller_regression_lms_operation_result( 'deny', 'policy_denied' ),
    rest_controller_regression_lms_operation_result( 'unavailable', 'authorization_failed' ),
    [ 'decision' => 'allow' ],
    rest_controller_regression_lms_operation_result( 'allow', 'policy_allowed' ),
    rest_controller_regression_lms_operation_result( 'allow', 'legacy_global_lms_authoring', 'other_action' ),
    rest_controller_regression_lms_operation_result( 'allow', 'legacy_global_lms_authoring', 'lms_item_create', 2 ),
    rest_controller_regression_lms_operation_result( 'allow', 'legacy_global_lms_authoring', 'lms_item_create', 1, 'none' ),
];
foreach ( $lms_create_cases as $case_index => $authority_result ) {
    Free_Library_LMS_Authoring_Adapter::$calls = [];
    Free_Library_LMS_Authoring_Adapter::$result = $authority_result;
    $GLOBALS['rest_controller_regression_current_user_reads'] = 0;
    $lms_create_denied = $items_controller->create_item_permissions_check( new Rest_Controller_Regression_Request( [ 'lms_mode' => 1 ] ) );
    rest_controller_regression_assert(
        $lms_create_denied instanceof WP_Error
        && 'rest_forbidden' === $lms_create_denied->get_error_code()
        && 403 === ( $lms_create_denied->get_error_data()['status'] ?? 0 )
        && [ [ 'lms_item_create', 101 ] ] === Free_Library_LMS_Authoring_Adapter::$calls
        && 1 === $GLOBALS['rest_controller_regression_current_user_reads'],
        "LMS create authority case {$case_index} retains the established 403 and never grants malformed or non-allow decisions."
    );
}

Free_Library_LMS_Authoring_Adapter::$calls = [];
Free_Library_LMS_Authoring_Adapter::$result = rest_controller_regression_lms_operation_result();
Free_Library_LMS_Authoring_Adapter::$throw = true;
$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
$lms_create_throw = $items_controller->create_item_permissions_check( new Rest_Controller_Regression_Request( [ 'lms_mode' => 1 ] ) );
Free_Library_LMS_Authoring_Adapter::$throw = false;
rest_controller_regression_assert(
    $lms_create_throw instanceof WP_Error
    && 'rest_forbidden' === $lms_create_throw->get_error_code()
    && 403 === ( $lms_create_throw->get_error_data()['status'] ?? 0 )
    && 1 === $GLOBALS['rest_controller_regression_current_user_reads'],
    'A throwing LMS create authority retains the existing generic 403 without leaking an adapter error.'
);

// Editors and recommendations still exit before optional LMS authority, so a
// neutral/host-degraded installation does not affect those established paths.
$GLOBALS['rest_controller_regression_editor'] = true;
Free_Library_LMS_Authoring_Adapter::$calls = [];
$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
$editor_lms_create = $items_controller->create_item_permissions_check( new Rest_Controller_Regression_Request( [ 'lms_mode' => 1 ] ) );
rest_controller_regression_assert( true === $editor_lms_create && [] === Free_Library_LMS_Authoring_Adapter::$calls && 0 === $GLOBALS['rest_controller_regression_current_user_reads'], 'Editor LMS creation remains an early bypass without reading LMS authority.' );
$GLOBALS['rest_controller_regression_editor'] = false;
Free_Library_LMS_Authoring_Adapter::$calls = [];
$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
$recommendation_create = $items_controller->create_item_permissions_check( new Rest_Controller_Regression_Request( [ 'lms_mode' => 1, 'is_recommendation' => 1 ] ) );
rest_controller_regression_assert( true === $recommendation_create && [] === Free_Library_LMS_Authoring_Adapter::$calls && 0 === $GLOBALS['rest_controller_regression_current_user_reads'], 'Recommendation LMS creation remains an early bypass without reading LMS authority.' );

$harden_member_recommendation                 = $items_reflection->getMethod( 'harden_member_recommendation' );
$GLOBALS['rest_controller_regression_editor'] = true;

$member_hardening_policy_input       = array( 'item_title' => 'Existing editor payload' );
$member_hardening_allow_secret_links = false;
$member_hardening_args               = array( $member_hardening_policy_input, false, 0, &$member_hardening_allow_secret_links );
$member_hardening_result             = $harden_member_recommendation->invokeArgs( $items_controller, $member_hardening_args );
rest_controller_regression_assert(
	$member_hardening_policy_input === $member_hardening_result
	&& false === $member_hardening_allow_secret_links,
	'Member recommendation hardening preserves an incoming false link policy when its editor guard exits early.'
);
$GLOBALS['rest_controller_regression_editor'] = false;

$harden_group_member_item = $items_reflection->getMethod( 'harden_group_member_item' );
$group_hardening_input = [
    'lms_mode' => 1,
    'item_collections' => [ 17 ],
    'item_status' => 'publish',
    'visibility' => 'public',
    'is_unlisted' => '0',
    'item_buddypress_activity' => '1',
];
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
$GLOBALS['rest_controller_regression_group_member_calls'] = [];
$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
Free_Library_LMS_Authoring_Adapter::$calls = [];
Free_Library_LMS_Authoring_Adapter::$result = rest_controller_regression_lms_operation_result( 'allow', 'legacy_global_lms_authoring', 'lms_item_group_hardening_bypass' );

$group_hardening_allow_secret_links = true;
$group_hardening_allow_args         = array( $group_hardening_input, 0, &$group_hardening_allow_secret_links );
$group_hardening_allow              = $harden_group_member_item->invokeArgs( $items_controller, $group_hardening_allow_args );
rest_controller_regression_assert(
    $group_hardening_input === $group_hardening_allow
	&& true === $group_hardening_allow_secret_links
	&& array( array( 'lms_item_group_hardening_bypass', 101 ) ) === Free_Library_LMS_Authoring_Adapter::$calls,
	'An exact LMS group-hardening allow preserves the full manager payload, operation-bound principal, and writer link default.'
);

$group_hardening_cases = [
    rest_controller_regression_lms_operation_result( 'deny', 'policy_denied', 'lms_item_group_hardening_bypass' ),
    rest_controller_regression_lms_operation_result( 'unavailable', 'authorization_failed', 'lms_item_group_hardening_bypass' ),
    rest_controller_regression_lms_operation_result( 'allow', 'policy_allowed', 'lms_item_group_hardening_bypass' ),
    [ 'decision' => 'allow' ],
];
foreach ( $group_hardening_cases as $case_index => $authority_result ) {
    $GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
    $GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
    Free_Library_LMS_Authoring_Adapter::$calls = [];
    Free_Library_LMS_Authoring_Adapter::$result = $authority_result;

		$hardened_group_allow_secret_links = true;
		$hardened_group_args               = array( $group_hardening_input, 0, &$hardened_group_allow_secret_links );
		$hardened_group_item               = $harden_group_member_item->invokeArgs( $items_controller, $hardened_group_args );
    rest_controller_regression_assert(
        is_array( $hardened_group_item )
		&& false === $hardened_group_allow_secret_links
		&& ! array_key_exists( 'sharing_token', $hardened_group_item )
        && 'private' === ( $hardened_group_item['visibility'] ?? '' )
        && '1' === ( $hardened_group_item['is_unlisted'] ?? '' )
        && '0' === ( $hardened_group_item['item_buddypress_activity'] ?? '' )
        && 0 === (int) ( $hardened_group_item['lms_mode'] ?? 1 )
        && [ 17 ] === ( $hardened_group_item['item_collections'] ?? [] )
        && [ [ 'lms_item_group_hardening_bypass', 101 ] ] === Free_Library_LMS_Authoring_Adapter::$calls,
        "LMS group-hardening case {$case_index} retains private/no-activity/no-LMS fallback when authority does not exactly allow."
    );
}

Free_Library_LMS_Authoring_Adapter::$calls = [];
Free_Library_LMS_Authoring_Adapter::$result = rest_controller_regression_lms_operation_result( 'allow', 'legacy_global_lms_authoring', 'lms_item_group_hardening_bypass' );
Free_Library_LMS_Authoring_Adapter::$throw = true;
$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
$GLOBALS['rest_controller_regression_group_membership'] = [ 201 => true ];
$throwing_group_allow_secret_links                      = true;
$throwing_group_args                                    = array( $group_hardening_input, 0, &$throwing_group_allow_secret_links );
$throwing_group_item                                    = $harden_group_member_item->invokeArgs( $items_controller, $throwing_group_args );
Free_Library_LMS_Authoring_Adapter::$throw = false;
rest_controller_regression_assert(
	'private' === ( $throwing_group_item['visibility'] ?? '' )
	&& 0 === (int) ( $throwing_group_item['lms_mode'] ?? 1 )
	&& false === $throwing_group_allow_secret_links
	&& ! array_key_exists( 'sharing_token', $throwing_group_item ),
	'A throwing LMS group authority retains its restrictions and disables secret-link creation.'
);

$GLOBALS['rest_controller_regression_editor'] = true;
Free_Library_LMS_Authoring_Adapter::$calls = [];
$GLOBALS['rest_controller_regression_current_user_reads'] = 0;

$editor_group_allow_secret_links = false;
$editor_group_args               = array( $group_hardening_input, 0, &$editor_group_allow_secret_links );
$editor_group_item               = $harden_group_member_item->invokeArgs( $items_controller, $editor_group_args );
rest_controller_regression_assert(
	$group_hardening_input === $editor_group_item
	&& false === $editor_group_allow_secret_links
	&& array() === Free_Library_LMS_Authoring_Adapter::$calls
	&& 0 === $GLOBALS['rest_controller_regression_current_user_reads'],
	'Editor group hardening remains an early bypass without reading LMS authority or resetting a false link policy.'
);
$GLOBALS['rest_controller_regression_editor'] = false;

$missing_authority_cases = [ '--child-lms-authority-missing', '--child-lms-authority-method-absent' ];
foreach ( $missing_authority_cases as $child_case ) {
    $missing_process = proc_open(
        [ PHP_BINARY, __FILE__, $child_case ],
        [ 0 => [ 'pipe', 'r' ], 1 => [ 'pipe', 'w' ], 2 => [ 'pipe', 'w' ] ],
        $missing_pipes,
        null,
        null,
        [ 'bypass_shell' => true ]
    );
    rest_controller_regression_assert( is_resource( $missing_process ), "{$child_case} should start." );
    fclose( $missing_pipes[0] );
    $missing_stdout = stream_get_contents( $missing_pipes[1] );
    $missing_stderr = stream_get_contents( $missing_pipes[2] );
    fclose( $missing_pipes[1] );
    fclose( $missing_pipes[2] );
    $missing_exit = proc_close( $missing_process );
    $missing_result = json_decode( $missing_stdout, true );
    rest_controller_regression_assert( 0 === $missing_exit && '' === $missing_stderr && is_array( $missing_result ) && false === ( $missing_result['allowed'] ?? true ), "{$child_case} fails closed without an adapter or operation method." );
}

$legacy_item_input_alias_cases = array(
	'create-null-root'            => array(
		'operation'  => 'create',
		'payload'    => array( 'youtube_id' => null ),
		'field_path' => 'youtube_id',
	),
	'create-empty-alias'          => array(
		'operation'  => 'create',
		'payload'    => array( 'item_youtube_id' => '' ),
		'field_path' => 'item_youtube_id',
	),
	'create-both-aliases'         => array(
		'operation'  => 'create',
		'payload'    => array(
			'youtube_id'      => null,
			'item_youtube_id' => '',
		),
		'field_path' => 'youtube_id',
	),
	'create-translations'         => array(
		'operation'  => 'create',
		'payload'    => array( 'translations' => null ),
		'field_path' => 'translations',
	),
	'create-delete'               => array(
		'operation'  => 'create',
		'payload'    => array( 'delete_translations' => array() ),
		'field_path' => 'delete_translations',
	),
	'create-article-journal'      => array(
		'operation'     => 'create',
		'payload'       => array( 'article_journal' => null ),
		'field_path'    => 'article_journal',
		'error_code'    => 'rest_legacy_journal_input',
		'error_message' => 'Use container_title for the journal title.',
	),
	'create-item-article-journal' => array(
		'operation'     => 'create',
		'payload'       => array( 'item_article_journal' => '' ),
		'field_path'    => 'item_article_journal',
		'error_code'    => 'rest_legacy_journal_input',
		'error_message' => 'Use container_title for the journal title.',
	),
	'update-structure'            => array(
		'operation'  => 'update',
		'payload'    => array( 'structure' => array( array( 'youtube_id' => null ) ) ),
		'field_path' => 'structure.0.youtube_id',
	),
	'update-auxiliary'            => array(
		'operation'  => 'update',
		'payload'    => array( 'auxiliary' => array( array( 'item_youtube_id' => '' ) ) ),
		'field_path' => 'auxiliary.0.item_youtube_id',
	),
	'update-related-materials'    => array(
		'operation'  => 'update',
		'payload'    => array( 'related_materials' => array( array( 'youtube_id' => null ) ) ),
		'field_path' => 'related_materials.0.youtube_id',
	),
	'update-children'             => array(
		'operation'  => 'update',
		'payload'    => array( 'children' => array( array( 'item_youtube_id' => '' ) ) ),
		'field_path' => 'children.0.item_youtube_id',
	),
	'update-translations'         => array(
		'operation'  => 'update',
		'payload'    => array( 'translations' => array() ),
		'field_path' => 'translations',
	),
	'update-delete'               => array(
		'operation'  => 'update',
		'payload'    => array( 'delete_translations' => null ),
		'field_path' => 'delete_translations',
	),
	'update-journal-child'        => array(
		'operation'     => 'update',
		'payload'       => array( 'children' => array( array( 'article_journal' => false ) ) ),
		'field_path'    => 'children.0.article_journal',
		'error_code'    => 'rest_legacy_journal_input',
		'error_message' => 'Use container_title for the journal title.',
	),
	'update-structure-part-alias' => array(
		'operation'     => 'update',
		'payload'       => array(
			'structure' => array(
				array(
					'part_detail_1' => 'Canonical',
					'volume'        => null,
				),
			),
		),
		'field_path'    => 'structure.0.volume',
		'error_code'    => 'rest_legacy_part_extent_input',
		'error_message' => 'Use part_detail_1, part_detail_2 and extent for part and page metadata.',
	),
	'update-auxiliary-part-alias' => array(
		'operation'     => 'update',
		'payload'       => array(
			'auxiliary' => array(
				array(
					'extent'                => 'Canonical',
					'item_periodical_pages' => false,
				),
			),
		),
		'field_path'    => 'auxiliary.0.item_periodical_pages',
		'error_code'    => 'rest_legacy_part_extent_input',
		'error_message' => 'Use part_detail_1, part_detail_2 and extent for part and page metadata.',
	),
	'update-related-part-alias'   => array(
		'operation'     => 'update',
		'payload'       => array(
			'related_materials' => array(
				array(
					'part_detail_2'    => 'Canonical',
					'periodical_issue' => '',
				),
			),
		),
		'field_path'    => 'related_materials.0.periodical_issue',
		'error_code'    => 'rest_legacy_part_extent_input',
		'error_message' => 'Use part_detail_1, part_detail_2 and extent for part and page metadata.',
	),
	'update-child-part-alias'     => array(
		'operation'     => 'update',
		'payload'       => array(
			'children' => array(
				array(
					'extent'          => 'Canonical',
					'book_page_count' => 0,
				),
			),
		),
		'field_path'    => 'children.0.book_page_count',
		'error_code'    => 'rest_legacy_part_extent_input',
		'error_message' => 'Use part_detail_1, part_detail_2 and extent for part and page metadata.',
	),
	'update-structure-issn-alias' => array(
		'operation'     => 'update',
		'payload'       => array(
			'identifier_1' => 'Canonical ISSN',
			'identifier_2' => 'Canonical DOI',
			'structure'    => array( array( 'periodical_issn' => null ) ),
		),
		'field_path'    => 'structure.0.periodical_issn',
		'error_code'    => 'rest_legacy_issn_input',
		'error_message' => 'Use identifier_1 for ISSN and identifier_2 for DOI.',
	),
	'update-structure-isbn-alias' => array(
		'operation'     => 'update',
		'payload'       => array(
			'identifier_1' => 'Canonical ISBN',
			'structure'    => array(
				array(
					'book_isbn' => null,
				),
			),
		),
		'field_path'    => 'structure.0.book_isbn',
		'error_code'    => 'rest_legacy_isbn_input',
		'error_message' => 'Use identifier_1 for ISBN.',
	),
);
$rest_part_extent_alias_fields = array(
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
foreach ( $rest_part_extent_alias_fields as $field => $canonical_field ) {
	foreach ( array( 'create', 'update' ) as $operation ) {
		$case_name                                   = $operation . '-part-' . $field;
		$legacy_item_input_alias_cases[ $case_name ] = array(
			'operation'     => $operation,
			'payload'       => array(
				$field           => null,
				$canonical_field => 'Conflicting canonical value',
			),
			'field_path'    => $field,
			'error_code'    => 'rest_legacy_part_extent_input',
			'error_message' => 'Use part_detail_1, part_detail_2 and extent for part and page metadata.',
		);
	}
}
$rest_issn_alias_fields = array( 'periodical_issn', 'item_periodical_issn' );
foreach ( $rest_issn_alias_fields as $field ) {
	foreach ( array( 'create', 'update' ) as $operation ) {
		$case_name                                   = $operation . '-issn-' . $field;
		$legacy_item_input_alias_cases[ $case_name ] = array(
			'operation'     => $operation,
			'payload'       => array(
				$field         => null,
				'identifier_1' => 'Canonical ISSN',
				'identifier_2' => 'Canonical DOI',
			),
			'field_path'    => $field,
			'error_code'    => 'rest_legacy_issn_input',
			'error_message' => 'Use identifier_1 for ISSN and identifier_2 for DOI.',
		);
	}
}
$rest_isbn_alias_fields = array( 'book_isbn', 'item_book_isbn' );
foreach ( $rest_isbn_alias_fields as $field ) {
	foreach ( array( 'create', 'update' ) as $operation ) {
		$case_name                                   = $operation . '-isbn-' . $field;
		$legacy_item_input_alias_cases[ $case_name ] = array(
			'operation'     => $operation,
			'payload'       => array(
				$field         => null,
				'identifier_1' => 'Canonical ISBN',
				'identifier_2' => 'Canonical DOI',
			),
			'field_path'    => $field,
			'error_code'    => 'rest_legacy_isbn_input',
			'error_message' => 'Use identifier_1 for ISBN.',
		);
	}
}
foreach ( array( 'book_language', 'item_book_language' ) as $field ) {
	foreach ( array( 'create', 'update' ) as $operation ) {
		foreach ( array( 'root', 'nested' ) as $location ) {
			$payload = array(
				$field          => null,
				'language_code' => 'de',
			);
			$legacy_item_input_alias_cases[ $operation . '-language-' . $location . '-' . $field ] = array(
				'operation'     => $operation,
				'payload'       => 'root' === $location ? $payload : array( 'structure' => array( $payload ) ),
				'field_path'    => 'root' === $location ? $field : 'structure.0.' . $field,
				'error_code'    => 'rest_legacy_language_input',
				'error_message' => 'Use language_code for the item language.',
			);
		}
	}
}
$rest_author_alias_cases = array(
	'root-empty-authors' => array(
		'payload'    => array(
			'item_author' => null,
			'authors'     => array(),
		),
		'field_path' => 'item_author',
	),
	'root-null-authors'  => array(
		'payload'    => array(
			'item_author' => false,
			'authors'     => null,
		),
		'field_path' => 'item_author',
	),
);
$nested_author_values    = array(
	'structure'         => array( '', array( array( 'name' => 'Canonical author' ) ) ),
	'auxiliary'         => array( 0, array() ),
	'related_materials' => array( 'Retired credit', null ),
	'children'          => array( null, array( array( 'name' => 'Another author' ) ) ),
);
foreach ( $nested_author_values as $group => $details ) {
	$rest_author_alias_cases[ 'nested-' . $group ] = array(
		'payload'    => array(
			$group => array(
				array(
					'item_author' => $details[0],
					'authors'     => $details[1],
				),
			),
		),
		'field_path' => $group . '.0.item_author',
	);
}
foreach ( array( 'create', 'update' ) as $operation ) {
	foreach ( $rest_author_alias_cases as $case => $details ) {
		$legacy_item_input_alias_cases[ $operation . '-author-' . $case ] = array(
			'operation'     => $operation,
			'payload'       => $details['payload'],
			'field_path'    => $details['field_path'],
			'error_code'    => 'rest_legacy_author_input',
			'error_message' => 'Use authors to supply ordered author relationships.',
		);
	}
}
foreach ( array( 'create', 'update' ) as $operation ) {
	foreach (
		array(
			'string' => 'synthetic-link-value',
			'null'   => null,
			'empty'  => '',
			'bool'   => false,
			'array'  => array( 'private' => 'metadata' ),
		) as $value_kind => $value
	) {
		$legacy_item_input_alias_cases[ $operation . '-raw-sharing-token-' . $value_kind ] = array(
			'operation'     => $operation,
			'payload'       => array( 'sharing_token' => $value ),
			'field_path'    => 'sharing_token',
			'error_code'    => 'item_sharing_token_input_retired',
			'error_message' => 'Raw item sharing tokens are retired. Use item sharing link creation, rotation or revocation.',
			'error_data'    => array(
				'status'     => 410,
				'field_path' => 'sharing_token',
			),
		);
	}
	$legacy_item_input_alias_cases[ $operation . '-nested-raw-sharing-token' ] = array(
		'operation'     => $operation,
		'payload'       => array( 'structure' => array( array( 'sharing_token' => null ) ) ),
		'field_path'    => 'structure.0.sharing_token',
		'error_code'    => 'item_sharing_token_input_retired',
		'error_message' => 'Raw item sharing tokens are retired. Use item sharing link creation, rotation or revocation.',
		'error_data'    => array(
			'status'     => 410,
			'field_path' => 'structure.0.sharing_token',
		),
	);
}
foreach ( $legacy_item_input_alias_cases as $case => $details ) {
	$GLOBALS['rest_controller_regression_editor']             = false;
	$GLOBALS['rest_controller_regression_group_membership']   = array( 201 => true );
	$GLOBALS['rest_controller_regression_group_member_calls'] = array();
	$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
	$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
	$write           = new Rest_Controller_Regression_Item_Write_Service();
	$controller      = rest_controller_regression_items_controller( $write );
	$payload         = array_merge(
		array(
			'title'             => 'Alias rejection must precede hardening',
			'is_recommendation' => true,
			'collections'       => array( 17 ),
			'versions'          => array(
				array(
					'source_type'  => 'url',
					'source_value' => 'https://example.org/canonical',
				),
			),
		),
		$details['payload']
	);
	if ( 'update' === $details['operation'] ) {
		$payload['id']                              = 81;
		$GLOBALS['rest_controller_regression_item'] = (object) array(
			'id'                => 81,
			'is_recommendation' => 1,
		);
		$result                                     = $controller->update_item( new Rest_Controller_Regression_Request( $payload ) );
	} else {
		$result = $controller->create_item( new Rest_Controller_Regression_Request( $payload ) );
	}
	$expected_error_code    = $details['error_code'] ?? 'rest_legacy_media_input';
	$expected_error_message = $details['error_message'] ?? 'Use canonical media versions and explicit deletion IDs.';
	$expected_error_data    = $details['error_data'] ?? array(
		'status'     => 400,
		'field_path' => $details['field_path'],
	);
	rest_controller_regression_assert(
		$result instanceof WP_Error
		&& $expected_error_code === $result->get_error_code()
		&& $expected_error_message === $result->get_error_message()
		&& $expected_error_data === $result->get_error_data(),
		"{$case} raw REST alias is rejected with the finite field path."
	);
	rest_controller_regression_assert(
		array() === $write->validated
		&& array() === $write->creates
		&& array() === $write->updates
		&& array() === $write->create_allow_secret_links
		&& array() === $write->update_allow_secret_links
		&& array() === $GLOBALS['wpdb']->queries
		&& array() === $GLOBALS['rest_controller_regression_group_member_calls']
		&& 0 === $GLOBALS['rest_controller_regression_current_user_reads'],
		"{$case} refuses before recommendation/group hardening or writer calls."
	);
}

foreach ( array( 'create', 'update' ) as $operation ) {
	foreach ( array( 'root', 'nested' ) as $location ) {
		$GLOBALS['rest_controller_regression_editor']             = false;
		$GLOBALS['rest_controller_regression_group_membership']   = array( 201 => true );
		$GLOBALS['rest_controller_regression_group_member_calls'] = array();
		$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This isolated fixture substitutes its deterministic wpdb double without a WordPress bootstrap or external connection.
		$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB();
		$write           = new Rest_Controller_Regression_Item_Write_Service();
		$controller      = rest_controller_regression_items_controller( $write );
		$payload         = array(
			'title' => 'Invalid endpoint must be refused before effects',
		);
		if ( 'root' === $location ) {
			$payload['date_end'] = '2024-02-30';
		} else {
			$payload['structure'] = array(
				array(
					'title'    => 'Nested endpoint',
					'date_end' => '2024-02-30',
				),
			);
		}
		if ( 'update' === $operation ) {
			$payload['id']                              = 81;
			$GLOBALS['rest_controller_regression_item'] = (object) array(
				'id'                => 81,
				'is_recommendation' => 0,
			);
			$result                                     = $controller->update_item( new Rest_Controller_Regression_Request( $payload ) );
		} else {
			$result = $controller->create_item( new Rest_Controller_Regression_Request( $payload ) );
		}
		$expected_path = 'root' === $location ? 'date_end' : 'structure.0.date_end';
		rest_controller_regression_assert(
			$result instanceof WP_Error
				&& 'rest_invalid_date_end' === $result->get_error_code()
				&& 'End date must be a valid ISO day or date-time without a time zone.' === $result->get_error_message()
				&& array(
					'status'     => 400,
					'field_path' => $expected_path,
				) === $result->get_error_data(),
			"{$operation} {$location} invalid end date is rejected with its finite path."
		);
		rest_controller_regression_assert(
			array() === $write->validated && array() === $write->creates && array() === $write->updates
				&& array() === $GLOBALS['wpdb']->queries
				&& array() === $GLOBALS['rest_controller_regression_group_member_calls']
				&& 0 === $GLOBALS['rest_controller_regression_current_user_reads'],
			"{$operation} {$location} invalid end date refusal precedes writer and policy effects."
		);
	}
}

$GLOBALS['rest_controller_regression_editor'] = true;
$GLOBALS['wpdb']                              = new Rest_Controller_Regression_DB();
$canonical_versions                           = array(
	array(
		'source_type'  => 'youtube',
		'source_value' => 'canonical-video',
		'version_role' => 'main',
	),
);
$canonical_delete_ids                         = array( 12, 17 );
$canonical_create_write                       = new Rest_Controller_Regression_Item_Write_Service();
$canonical_create_response                    = rest_controller_regression_items_controller( $canonical_create_write )->create_item(
	new Rest_Controller_Regression_Request(
		array(
			'title'           => 'Canonical media create',
			'versions'        => $canonical_versions,
			'delete_versions' => $canonical_delete_ids,
			'youtube_privacy' => 'unlisted',
			'container_title' => 'Canonical journal create',
			'identifier_1'    => 'Canonical ISSN create',
			'identifier_2'    => 'Canonical DOI create',
			'part_detail_1'   => 'Volume 1',
			'part_detail_2'   => '0',
			'extent'          => '',
			'date_end'        => '2024-02-29',
		)
	)
);
$canonical_create_payload                     = $canonical_create_write->creates[0] ?? array();
$canonical_create_versions                    = $canonical_create_payload['versions'] ?? null;
$canonical_create_deletions                   = $canonical_create_payload['delete_versions'] ?? null;
rest_controller_regression_assert(
	$canonical_create_response instanceof WP_REST_Response
	&& true === ( $canonical_create_write->create_allow_secret_links[0] ?? null )
	&& $canonical_versions === $canonical_create_versions
	&& $canonical_delete_ids === $canonical_create_deletions
	&& 'unlisted' === ( $canonical_create_payload['item_youtube_privacy'] ?? '' )
	&& 'Canonical journal create' === ( $canonical_create_payload['container_title'] ?? null )
		&& 'Canonical ISSN create' === ( $canonical_create_payload['identifier_1'] ?? null )
		&& 'Canonical DOI create' === ( $canonical_create_payload['identifier_2'] ?? null )
	&& 'Volume 1' === ( $canonical_create_payload['part_detail_1'] ?? null )
	&& '0' === ( $canonical_create_payload['part_detail_2'] ?? null )
	&& '' === ( $canonical_create_payload['extent'] ?? null )
	&& '2024-02-29' === ( $canonical_create_payload['date_end'] ?? null ),
	'REST create preserves canonical media upserts, explicit deletion IDs, separate YouTube privacy mapping, and canonical journal mapping.'
);

$GLOBALS['rest_controller_regression_item'] = (object) array(
	'id'                => 82,
	'is_recommendation' => 0,
);
$GLOBALS['wpdb']                            = new Rest_Controller_Regression_DB();
$canonical_update_write                     = new Rest_Controller_Regression_Item_Write_Service();
$canonical_update_response                  = rest_controller_regression_items_controller( $canonical_update_write )->update_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'              => 82,
			'title'           => 'Canonical media update',
			'versions'        => $canonical_versions,
			'delete_versions' => $canonical_delete_ids,
			'container_title' => 'Canonical journal update',
			'identifier_1'    => 'Canonical ISSN update',
			'identifier_2'    => 'Canonical DOI update',
			'part_detail_1'   => 'Volume 2',
			'part_detail_2'   => 'Issue 3',
			'extent'          => '80 pages',
			'date_end'        => '',
		)
	)
);
$canonical_update_payload                   = $canonical_update_write->updates[0][1] ?? array();
$canonical_update_versions                  = $canonical_update_payload['versions'] ?? null;
$canonical_update_deletions                 = $canonical_update_payload['delete_versions'] ?? null;
rest_controller_regression_assert(
	$canonical_update_response instanceof WP_REST_Response
	&& true === ( $canonical_update_write->update_allow_secret_links[0] ?? null )
	&& $canonical_versions === $canonical_update_versions
	&& $canonical_delete_ids === $canonical_update_deletions
	&& 'Canonical journal update' === ( $canonical_update_payload['container_title'] ?? null )
	&& 'Canonical ISSN update' === ( $canonical_update_payload['identifier_1'] ?? null )
	&& 'Canonical DOI update' === ( $canonical_update_payload['identifier_2'] ?? null )
	&& 'Volume 2' === ( $canonical_update_payload['part_detail_1'] ?? null )
	&& 'Issue 3' === ( $canonical_update_payload['part_detail_2'] ?? null )
	&& '80 pages' === ( $canonical_update_payload['extent'] ?? null )
	&& array_key_exists( 'date_end', $canonical_update_payload )
	&& '' === $canonical_update_payload['date_end'],
	'REST update preserves canonical media upserts, explicit deletion IDs, and canonical journal mapping.'
);

$GLOBALS['rest_controller_regression_item'] = (object) array(
	'id'                => 82,
	'is_recommendation' => 0,
);
// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This isolated fixture substitutes its deterministic wpdb double without a WordPress bootstrap or external connection.
$GLOBALS['wpdb']        = new Rest_Controller_Regression_DB();
$null_date_end_write    = new Rest_Controller_Regression_Item_Write_Service();
$null_date_end_response = rest_controller_regression_items_controller( $null_date_end_write )->update_item(
	new Rest_Controller_Regression_Request(
		array(
			'id'       => 82,
			'title'    => 'Null date_end is omitted',
			'date_end' => null,
		)
	)
);
$null_date_end_payload  = $null_date_end_write->updates[0][1] ?? array();
rest_controller_regression_assert(
	$null_date_end_response instanceof WP_REST_Response && ! array_key_exists( 'date_end', $null_date_end_payload ),
	'REST update treats date_end null as omission while retaining explicit empty clears.'
);

$item_schema = rest_controller_regression_items_controller( new Rest_Controller_Regression_Item_Write_Service() )->get_item_schema()['properties'];
rest_controller_regression_assert(
	true === ( $item_schema['sharing_token']['readonly'] ?? false ),
	'The item sharing token remains a response-only field in the REST schema.'
);
rest_controller_regression_assert(
	array( 'string', 'null' ) === ( $item_schema['versions']['items']['properties']['language_code']['type'] ?? null ),
	'The REST schema explicitly allows an inherited NULL version language.'
);
rest_controller_regression_assert(
	! array_key_exists( 'thumbnail_gdrive_id', $item_schema )
	&& 'integer' === ( $item_schema['thumbnail_id']['type'] ?? null ),
	'The REST schema retires stored Drive thumbnail IDs while retaining new attachment selection.'
);
rest_controller_regression_assert(
	! array_key_exists( 'youtube_id', $item_schema ) && ! array_key_exists( 'item_youtube_id', $item_schema ),
	'The REST schema no longer documents root YouTube aliases.'
);
rest_controller_regression_assert(
	! array_key_exists( 'item_author', $item_schema ),
	'The REST schema no longer advertises comma-separated item author input.'
);
rest_controller_regression_assert(
	! array_key_exists( 'article_journal', $item_schema )
	&& 'string' === ( $item_schema['container_title']['type'] ?? null ),
	'The REST schema documents the canonical journal title and omits the legacy field.'
);
rest_controller_regression_assert(
	! array_key_exists( 'periodical_issn', $item_schema )
	&& 'string' === ( $item_schema['identifier_1']['type'] ?? null )
	&& 'string' === ( $item_schema['identifier_2']['type'] ?? null ),
	'The REST schema omits the retired ISSN alias and advertises both canonical identifiers.'
);
rest_controller_regression_assert(
	! array_key_exists( 'book_isbn', $item_schema )
	&& ! array_key_exists( 'item_book_isbn', $item_schema )
	&& 'string' === ( $item_schema['identifier_1']['type'] ?? null ),
	'The REST schema omits the retired ISBN aliases and keeps identifier_1 as a string.'
);
rest_controller_regression_assert(
	! array_key_exists( 'book_page_count', $item_schema )
	&& ! array_key_exists( 'periodical_volume', $item_schema )
	&& ! array_key_exists( 'periodical_issue', $item_schema )
	&& ! array_key_exists( 'periodical_pages', $item_schema )
	&& 'string' === ( $item_schema['part_detail_1']['type'] ?? null )
	&& 'string' === ( $item_schema['part_detail_2']['type'] ?? null )
	&& 'string' === ( $item_schema['extent']['type'] ?? null ),
	'The REST schema replaces the four retired bibliographic aliases with canonical part and extent fields.'
);
rest_controller_regression_assert(
	array( 'string', 'null' ) === ( $item_schema['date_end']['type'] ?? null ),
	'The REST schema permits string endpoints and null-as-omission.'
);
rest_controller_regression_assert(
	true === ( $item_schema['translations']['readonly'] ?? false )
	&& str_contains( $item_schema['translations']['description'] ?? '', 'Read-only response projection of canonical versions' )
	&& ! array_key_exists( 'delete_translations', $item_schema ),
	'Translations remain only a read-only canonical-version projection, without a deletion alias schema.'
);
rest_controller_regression_assert(
	str_contains( $item_schema['versions']['description'] ?? '', 'upsert' )
	&& str_contains( $item_schema['versions']['description'] ?? '', 'does not delete' )
	&& str_contains( $item_schema['versions']['description'] ?? '', 'canonical rows' )
	&& in_array( 'file', $item_schema['versions']['items']['properties']['source_type']['enum'] ?? array(), true ),
	'The REST schema describes canonical version upserts and admits staged file rows.'
);
rest_controller_regression_assert(
	'array' === ( $item_schema['delete_versions']['type'] ?? null )
	&& 'integer' === ( $item_schema['delete_versions']['items']['type'] ?? null )
	&& 1 === ( $item_schema['delete_versions']['items']['minimum'] ?? null ),
	'The REST schema documents explicit positive integer deletion IDs.'
);

$items_controller_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-items-controller.php' );
$authorize_source_start = strpos( $items_controller_source, 'private function authorize_group_collections(' );
$authorize_source_end    = strpos( $items_controller_source, 'The recommendation flag', $authorize_source_start );
$authorize_source = false !== $authorize_source_start && false !== $authorize_source_end
    ? substr( $items_controller_source, $authorize_source_start, $authorize_source_end - $authorize_source_start )
    : '';
rest_controller_regression_assert( false === strpos( $authorize_source, 'groups_is_user_member( $' ), 'The REST group-submission caller must not call BuddyPress membership directly.' );
rest_controller_regression_assert( false !== strpos( $authorize_source, 'Free_Library_Group_Adapter::user_can_submit_to_group_collection' ), 'The REST group-submission caller must delegate to the operation-named adapter.' );
rest_controller_regression_assert( false === strpos( $items_controller_source, 'iarf_user_can_manage_lms_courses' ), 'The item REST caller must not invoke the legacy LMS manager helper directly.' );

$author_ids_from_query = [ '42', '7' ];
rest_controller_regression_assert(
    true === $items_controller->validate_bibliographic_author_ids( $author_ids_from_query )
    && [ 42, 7 ] === $items_controller->sanitize_bibliographic_author_ids( $author_ids_from_query ),
    'The bibliographic-author REST filter accepts canonical GET query integers and sanitizes them to positive IDs.'
);
$duplicate_author_ids = $items_controller->validate_bibliographic_author_ids( [ '42', 42 ] );
rest_controller_regression_assert(
    $duplicate_author_ids instanceof WP_Error && 'rest_invalid_param' === $duplicate_author_ids->get_error_code(),
    'The bibliographic-author REST filter rejects duplicates after transport normalization.'
);
$invalid_author_ids = $items_controller->validate_bibliographic_author_ids( [ '042', '7 OR 1=1' ] );
rest_controller_regression_assert(
    $invalid_author_ids instanceof WP_Error && 'rest_invalid_param' === $invalid_author_ids->get_error_code(),
    'The bibliographic-author REST filter rejects non-canonical or non-integer query values.'
);
rest_controller_regression_assert(
    ! array_key_exists( 'author_search', $items_controller->get_collection_params() ),
    'Looking for authors by name is a question to the filters, not to the list of items.'
);

// A completed writer cannot turn a failed response read into an HTTP success.
$GLOBALS['rest_controller_regression_editor'] = true;
foreach ( array( 'create', 'update' ) as $readback_operation ) {
	foreach ( array( 'healthy', 'error', 'throw', 'writer_error' ) as $readback_mode ) {
		$readback_write      = new Rest_Controller_Regression_Item_Write_Service();
		$readback_read       = new Rest_Controller_Regression_Item_Read_Service();
		$readback_controller = rest_controller_regression_items_controller( $readback_write, $readback_read );
		$readback_id         = 'create' === $readback_operation ? 701 : 23;
		$readback_request    = new Rest_Controller_Regression_Request(
			array(
				'id'                => 23,
				'title'             => 'Readback fixture',
				'expected_revision' => 7,
			)
		);
		if ( 'error' === $readback_mode ) {
			$readback_read->item_error = new WP_Error(
				'fixture_read_denied',
				'fixture-sensitive-readback-detail',
				array(
					'status'          => 403,
					'readback_detail' => 'fixture-sensitive-readback-detail',
				)
			);
		} elseif ( 'throw' === $readback_mode ) {
			$readback_read->item_throws = true;
		} elseif ( 'writer_error' === $readback_mode ) {
			$readback_write->write_error = new WP_Error( 'fixture_write_failed', 'Write failed.', array( 'status' => 500 ) );
		}
		$readback_result = 'create' === $readback_operation
			? $readback_controller->create_item( $readback_request )
			: $readback_controller->update_item( $readback_request );
		rest_controller_regression_assert( 1 === count( $readback_write->creates ) + count( $readback_write->updates ), $readback_operation . '/' . $readback_mode . ': exactly one writer invocation' );
		if ( 'writer_error' === $readback_mode ) {
			rest_controller_regression_assert( $readback_result === $readback_write->write_error && array() === $readback_read->item_reads, $readback_operation . ': writer failure passes through before readback' );
		} elseif ( 'healthy' === $readback_mode ) {
			rest_controller_regression_assert( $readback_result instanceof WP_REST_Response && ( 'create' === $readback_operation ? 201 : 200 ) === $readback_result->get_status() && array( 'id' => $readback_id ) === $readback_result->get_data() && array( $readback_id ) === $readback_read->item_reads, $readback_operation . ': successful status/body and single read remain unchanged' );
		} else {
			$expected_readback_error = array(
				'status'         => 500,
				'item_id'        => $readback_id,
				'save_committed' => true,
			);
			rest_controller_regression_assert( $readback_result instanceof WP_Error && 'item_save_response_failed' === $readback_result->get_error_code() && $expected_readback_error === $readback_result->get_error_data() && false === strpos( $readback_result->get_error_message(), 'fixture-sensitive' ) && array( $readback_id ) === $readback_read->item_reads, $readback_operation . '/' . $readback_mode . ': failed readback reports the completed save with no raw read details' );
		}
	}
}

// Root reference additions forward only after stateless admission and retained hardening.
$addition_reflection = new ReflectionClass( Free_Library_REST_Items_Controller::class );
$addition_prepare    = $addition_reflection->getMethod( 'prepare_item_data_for_save' );
$addition_write      = new Rest_Controller_Regression_Item_Write_Service();
$addition_controller = rest_controller_regression_items_controller( $addition_write );
$addition_payload    = $addition_prepare->invoke(
	$addition_controller,
	new Rest_Controller_Regression_Request(
		array(
			'title'               => 'Addition fixture',
			'reference_additions' => array( 11, '12', 11 ),
		)
	)
);
rest_controller_regression_assert( array( 11, '12', 11 ) === ( $addition_payload['reference_additions'] ?? null ) && ! array_key_exists( 'references', $addition_payload ), 'Admitted root additions forward without replaying an unobserved replacement family.' );
foreach ( array(
	array( 'reference_additions' => null ),
	array( 'reference_additions' => array( 11, '01' ) ),
	array(
		'references'          => null,
		'reference_additions' => array(),
	),
	array(
		'children' => array(
			array(
				'id'                  => 7,
				'delete'              => true,
				'reference_additions' => array(),
			),
		),
	),
) as $invalid_addition ) {
	$GLOBALS['wpdb'] = new Rest_Controller_Regression_DB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset the isolated CLI database double before this admission or hardening case.
	$GLOBALS['rest_controller_regression_current_user_reads'] = 0;
	$GLOBALS['rest_controller_regression_group_member_calls'] = array();
	$addition_write      = new Rest_Controller_Regression_Item_Write_Service();
	$addition_controller = rest_controller_regression_items_controller( $addition_write );
	$result              = $addition_controller->update_item( new Rest_Controller_Regression_Request( array_merge( array( 'id' => 41 ), $invalid_addition ) ) );
	rest_controller_regression_assert( $result instanceof WP_Error && 'rest_invalid_item_reference_additions' === $result->get_error_code() && 400 === $result->get_error_data()['status'] && array() === $addition_write->validated && array() === $addition_write->updates && array() === $GLOBALS['wpdb']->queries && array() === $GLOBALS['rest_controller_regression_group_member_calls'] && 0 === $GLOBALS['rest_controller_regression_current_user_reads'], 'Invalid or mixed additions refuse before hardening, authority reads and writer effects.' );
}
$GLOBALS['rest_controller_regression_editor']           = false;
$GLOBALS['rest_controller_regression_group_membership'] = array( 201 => true );
$GLOBALS['wpdb']                                        = new Rest_Controller_Regression_DB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Reset the isolated CLI database double before this admission or hardening case.
$member_addition_hardener                               = $addition_reflection->getMethod( 'harden_member_recommendation' );
foreach ( array( false, true ) as $persisted ) {
	$secret_links = true;
	$args         = array(
		array(
			'is_recommendation'   => true,
			'reference_additions' => array( 12 ),
			'versions'            => array(
				array(
					'source_type'  => 'url',
					'source_value' => 'https://example.org/selected',
				),
			),
		),
		$persisted,
		$persisted ? 41 : 0,
		&$secret_links,
	);
	$hardened     = $member_addition_hardener->invokeArgs( $addition_controller, $args );
	rest_controller_regression_assert( is_array( $hardened ) && ! array_key_exists( 'reference_additions', $hardened ) && false === $secret_links, 'Both new and persisted member recommendations strip additions without adding them to special allowed fields.' );
}
$group_addition_hardener = $addition_reflection->getMethod( 'harden_group_member_item' );
$secret_links            = true;
$args                    = array(
	array(
		'item_collections'    => array( 17 ),
		'reference_additions' => array( 12 ),
	),
	0,
	&$secret_links,
);
$hardened                = $group_addition_hardener->invokeArgs( $addition_controller, $args );
rest_controller_regression_assert( is_array( $hardened ) && ! array_key_exists( 'reference_additions', $hardened ) && false === $secret_links, 'Group member hardening strips reference additions under its unchanged collection authority.' );

// Recommendation attribution remains raw until canonical writer admission/normalization.
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-write-service.php';
$credit_writer_reflection                     = new ReflectionClass( Free_Library_Item_Write_Service::class );
$credit_writer_preflight                      = $credit_writer_reflection->getMethod( 'preflight_author_selectors' );
$credit_writer                                = $credit_writer_reflection->newInstanceWithoutConstructor();
$credit_hardener                              = ( new ReflectionClass( Free_Library_REST_Items_Controller::class ) )->getMethod( 'harden_member_recommendation' );
$GLOBALS['rest_controller_regression_editor'] = false;
$GLOBALS['rest_controller_regression_group_membership'] = array();
$GLOBALS['rest_controller_regression_item']             = (object) array(
	'id'                => 41,
	'is_recommendation' => 1,
);
foreach ( array( false, true ) as $persisted ) {
	foreach ( array( null, '', '0', 'Printed credit', 'Printed \ literal credit', array(), new stdClass() ) as $credit ) {
		$write      = new Rest_Controller_Regression_Item_Write_Service();
		$controller = rest_controller_regression_items_controller( $write );
		$payload    = array(
			'item_title'        => 'Recommendation credit fixture',
			'is_recommendation' => 1,
			'authors'           => array(
				array(
					'author_id'       => 91,
					'role'            => 'author',
					'display_name'    => $credit,
					'name'            => 'Discarded profile name',
					'bio'             => 'Discarded profile bio',
					'photo_path'      => 'Discarded profile photo',
					'network_user_id' => 17,
				),
			),
		);
		if ( ! $persisted ) {
			$payload['versions'] = array(
				array(
					'source_type'  => 'url',
					'source_value' => 'https://example.org/recommendation-credit',
				),
			);
		}
		$secret_links    = true;
		$args            = array( $payload, $persisted, $persisted ? 41 : 0, &$secret_links );
		$hardened        = $credit_hardener->invokeArgs( $controller, $args );
		$expected_author = array(
			'author_id'    => 91,
			'name'         => 'Discarded profile name',
			'role'         => 'author',
			'display_name' => $credit,
		);
		rest_controller_regression_assert( is_array( $hardened ) && array_key_exists( 'display_name', $hardened['authors'][0] ) && $expected_author === $hardened['authors'][0] && false === $secret_links, 'New/persisted member hardening preserves exact nullable/zero/text/backslash and malformed raw credit while stripping shared profile fields.' );
		$write->validation_callback = static function ( array $data ) use ( $credit_writer, $credit_writer_preflight ) {
			return $credit_writer_preflight->invoke( $credit_writer, $data['authors'] ?? null );
		};
		$queries_before             = $GLOBALS['wpdb']->queries;
		if ( $persisted ) {
			$payload['id'] = 41;
			$response      = $controller->update_item( new Rest_Controller_Regression_Request( $payload ) );
		} else {
			$response = $controller->create_item( new Rest_Controller_Regression_Request( $payload ) );
		}
		if ( is_array( $credit ) || is_object( $credit ) ) {
			rest_controller_regression_assert( $response instanceof WP_Error && 'rest_invalid_author' === $response->get_error_code() && 400 === $response->get_error_data()['status'] && 'authors[0].display_name' === $response->get_error_data()['field_path'] && array() === $write->creates && array() === $write->updates && array() === array_filter( array_slice( $GLOBALS['wpdb']->queries, count( $queries_before ) ), static fn( string $sql ): bool => 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $sql ) ), 'Malformed credit reaches the actual writer author-selector preflight and refuses before persistent or transaction effects; passive hardening reads retain their contract.' );
		} else {
			$saved = $persisted ? ( $write->updates[0][1] ?? array() ) : ( $write->creates[0] ?? array() );
			rest_controller_regression_assert( $response instanceof WP_REST_Response && array( $expected_author ) === ( $saved['authors'] ?? null ) && ( $persisted ? 200 : 201 ) === $response->get_status(), 'Controller dispatch preserves exact present member credit for the existing writer text normalizer.' );
		}
	}
}

// One contributor parser receives raw member selectors, rows and relation metadata.
$selector_prepare     = ( new ReflectionClass( Free_Library_REST_Items_Controller::class ) )->getMethod( 'prepare_item_data_for_save' );
$invalid_contributors = array(
	array( null, 'authors' ),
	array( false, 'authors' ),
	array( 'not a family', 'authors' ),
	array( new stdClass(), 'authors' ),
	array( array( 'not a row' ), 'authors[0]' ),
	array(
		array(
			array(
				'author_id' => '091',
				'name'      => 'No fallback',
			),
		),
		'authors[0].author_id',
	),
	array(
		array(
			array(
				'author_id' => true,
				'name'      => 'No fallback',
			),
		),
		'authors[0].author_id',
	),
	array(
		array(
			2 => array( 'name' => 'Earlier person' ),
			5 => array(
				'author_id' => '91bad',
				'name'      => 'No fallback',
			),
		),
		'authors[5].author_id',
	),
	array(
		array(
			array( 'name' => 'Earlier person' ),
			array(
				'author_id' => 91,
				'role'      => array(),
			),
		),
		'authors[1].role',
	),
	array( array( array( 'name' => 'Earlier person' ), new stdClass() ), 'authors[1]' ),
	array( array( array() ), 'authors[0].name' ),
	array(
		array(
			array(
				'is_structured' => true,
				'first_name'    => 'Stripped',
				'last_name'     => 'Identity',
			),
		),
		'authors[0].name',
	),
);
foreach ( array( false, true ) as $persisted ) {
	foreach ( $invalid_contributors as list( $authors, $field_path ) ) {
		$write      = new Rest_Controller_Regression_Item_Write_Service();
		$controller = rest_controller_regression_items_controller( $write );
		$payload    = array(
			'item_title'        => 'Contributor admission fixture',
			'is_recommendation' => 1,
			'authors'           => $authors,
		);
		if ( ! $persisted ) {
			$payload['versions'] = array(
				array(
					'source_type'  => 'url',
					'source_value' => 'https://example.org/contributor-admission',
				),
			);
		}
		$mapped = $selector_prepare->invoke( $controller, new Rest_Controller_Regression_Request( $payload ) );
		rest_controller_regression_assert( is_array( $mapped ) && array_key_exists( 'authors', $mapped ) && $authors === $mapped['authors'], 'Present malformed contributor family remains present and raw through the mapper, including NULL.' );
		$write->validation_callback = static function ( array $data, int $item_id ) use ( $credit_writer ) {
			return $credit_writer->validate_item_payload( $data, $item_id );
		};
		$before_queries             = count( $GLOBALS['wpdb']->queries );
		if ( $persisted ) {
			$payload['id'] = 41;
			$response      = $controller->update_item( new Rest_Controller_Regression_Request( $payload ) );
		} else {
			$response = $controller->create_item( new Rest_Controller_Regression_Request( $payload ) );
		}
		rest_controller_regression_assert( $response instanceof WP_Error && 'rest_invalid_author' === $response->get_error_code() && 400 === $response->get_error_data()['status'] && $field_path === $response->get_error_data()['field_path'] && array() === $write->creates && array() === $write->updates && array() === array_filter( array_slice( $GLOBALS['wpdb']->queries, $before_queries ), static fn( string $sql ): bool => 1 === preg_match( '/\A\s*(?:INSERT|UPDATE|DELETE|REPLACE|CREATE|ALTER|DROP|TRUNCATE|START|BEGIN|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|SET)\b/i', $sql ) ), 'New/persisted member contributors reach full real writer validation with exact addressed400 before persistence or transaction effects.' );
	}
	foreach ( array(
		array(
			'name' => '0',
			'role' => null,
		),
		array(
			'author_id' => null,
			'name'      => '0',
			'role'      => false,
		),
		array(
			'author_id' => 0,
			'name'      => '0',
			'role'      => 0,
		),
		array(
			'author_id' => '0',
			'name'      => '0',
			'role'      => '0',
		),
		array(
			'author_id' => 91,
			'role'      => ' EDITOR ',
		),
		array(
			'author_id' => '91',
			'role'      => null,
		),
	) as $row ) {
		$payload = array(
			'item_title'        => 'Raw contributor control',
			'is_recommendation' => 1,
			'authors'           => array(
				4 => $row + array(
					'bio'             => 'Strip profile',
					'is_structured'   => true,
					'first_name'      => 'Strip structured',
					'network_user_id' => 17,
				),
			),
		);
		if ( ! $persisted ) {
			$payload['versions'] = array(
				array(
					'source_type'  => 'url',
					'source_value' => 'https://example.org/contributor-admission',
				),
			);
		}
		$secret_links = true;
		$args         = array( $payload, $persisted, $persisted ? 41 : 0, &$secret_links );
		$hardened     = $credit_hardener->invokeArgs( $controller, $args );
		rest_controller_regression_assert( is_array( $hardened ) && array( 4 => $row ) === $hardened['authors'] && true === $credit_writer_preflight->invoke( $credit_writer, $hardened['authors'] ), 'Valid int/string and missing/null/zero selectors, zero-text identities and scalar roles retain raw values and row keys; unknown profile fields remain stripped.' );
	}
	foreach ( array( 'omitted', 'empty' ) as $contributor_mode ) {
		$payload = array( 'is_recommendation' => 1 );
		if ( 'empty' === $contributor_mode ) {
			$payload['authors'] = array();
		}
		if ( ! $persisted ) {
			$payload['versions'] = array(
				array(
					'source_type'  => 'url',
					'source_value' => 'https://example.org/contributor-admission',
				),
			);
		}
		$secret_links = true;
		$args         = array( $payload, $persisted, $persisted ? 41 : 0, &$secret_links );
		$hardened     = $credit_hardener->invokeArgs( $controller, $args );
		rest_controller_regression_assert( is_array( $hardened ) && ( $persisted && 'omitted' === $contributor_mode ? ! array_key_exists( 'authors', $hardened ) : array() === $hardened['authors'] ), 'Contributor omission defaults and explicit empty replacement remain unchanged.' );
	}
}

foreach ( array( 'trash_refused', 'success', 'read_error', 'write_error', 'unacknowledged' ) as $delete_mode ) {
	$delete_write      = new Rest_Controller_Regression_Item_Write_Service();
	$delete_read       = new Rest_Controller_Regression_Item_Read_Service();
	$delete_controller = rest_controller_regression_items_controller( $delete_write, $delete_read );
	if ( 'read_error' === $delete_mode ) {
		$delete_read->item_error = new WP_Error( 'fixture_read_failed', 'Read failed.', array( 'status' => 503 ) );
	} elseif ( 'write_error' === $delete_mode ) {
		$delete_write->write_error = new WP_Error( 'fixture_delete_failed', 'Delete failed.', array( 'status' => 500 ) );
	} elseif ( 'unacknowledged' === $delete_mode ) {
		$delete_write->delete_result = false;
	}
	$delete_params   = 'trash_refused' === $delete_mode ? array( 'id' => 31, 'force' => false ) : array( 'id' => 31 );
	$delete_response = $delete_controller->delete_item( new Rest_Controller_Regression_Request( $delete_params ) );
	if ( 'trash_refused' === $delete_mode ) {
		rest_controller_regression_assert( $delete_response instanceof WP_Error && 'rest_trash_not_supported' === $delete_response->get_error_code() && 501 === ( $delete_response->get_error_data()['status'] ?? 0 ), 'A non-true force is refused with the finite trash-not-supported result.' );
		rest_controller_regression_assert( array() === $delete_read->item_reads && array() === $delete_write->deletes, 'The trash refusal precedes the prior read and every delete owner call.' );
	} elseif ( 'read_error' === $delete_mode ) {
		rest_controller_regression_assert( $delete_read->item_error === $delete_response && array() === $delete_write->deletes, 'A failed prior read prevents any delete owner call.' );
	} elseif ( 'write_error' === $delete_mode ) {
		rest_controller_regression_assert( $delete_write->write_error === $delete_response && array( 31 ) === $delete_write->deletes, 'The injected delete owner receives the exact identity and retains its error.' );
	} elseif ( 'unacknowledged' === $delete_mode ) {
		rest_controller_regression_assert( $delete_response instanceof WP_Error && 'rest_item_deletion_failed' === $delete_response->get_error_code() && array( 31 ) === $delete_write->deletes, 'An unacknowledged deletion retains its finite failure without replay.' );
	} else {
		rest_controller_regression_assert(
			$delete_response instanceof WP_REST_Response && array( 31 ) === $delete_write->deletes && array(
				'id'      => 31,
				'message' => 'Item deleted successfully.',
			) === $delete_response->get_data(),
			'A successful injected delete owner retains its prior projection and response.'
		);
	}
}

// The reader double is sufficient: route construction must not load writer dependencies.
rest_controller_regression_assert( ! class_exists( 'Free_Library_Item_Read_Service', false ), 'Passive construction uses the independent reader double.' );
class_alias( Rest_Controller_Regression_Item_Read_Service::class, 'Free_Library_Item_Read_Service' );
// Reuse the real API identity without registering WordPress hooks in this unit fixture.
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-rest-api.php';
$api_reflection = new ReflectionClass( Free_Library_REST_API::class );
$api_instance   = $api_reflection->getProperty( 'instance' );
$api_preimage   = $api_instance->getValue();
$api_instance->setValue( null, $api_reflection->newInstanceWithoutConstructor() );
try {
	$passive_controller = new Free_Library_REST_Items_Controller();
	$writer_property    = ( new ReflectionClass( Free_Library_REST_Items_Controller::class ) )->getProperty( 'write_service' );
	rest_controller_regression_assert( null === $writer_property->getValue( $passive_controller ), 'Constructing a read controller must not construct its writer.' );
	$passive_controller->register_routes();
	rest_controller_regression_assert( null === $writer_property->getValue( $passive_controller ), 'Registering item routes must not construct a writer.' );
	$passive_response = $passive_controller->get_item( new Rest_Controller_Regression_Request( array( 'id' => 31 ) ) );
	$passive_data     = $passive_response instanceof WP_REST_Response ? $passive_response->get_data() : array();
	rest_controller_regression_assert( $passive_response instanceof WP_REST_Response && 31 === ( $passive_data['id'] ?? null ) && array_key_exists( 'bare_url', $passive_data ) && array_key_exists( 'equivalents', $passive_data ) && null === $writer_property->getValue( $passive_controller ), 'An ordinary read retains its projection plus the public equivalent fields without a writer.' );
} finally {
	$api_instance->setValue( null, $api_preimage );
}

fwrite( STDOUT, 'PASS: REST controller regressions (' . (int) $GLOBALS['rest_controller_regression_assertions'] . " assertions).\n" );
