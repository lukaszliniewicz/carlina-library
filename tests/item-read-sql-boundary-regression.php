<?php

declare(strict_types=1);

require_once __DIR__ . '/fixtures/test-sql-identifiers.php';

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['item_read_user_id'] = 0;
$GLOBALS['item_read_member_access'] = false;
$GLOBALS['item_read_editor'] = false;
$GLOBALS['item_read_policy_calls'] = 0;
$GLOBALS['item_read_policy_result'] = true;
$GLOBALS['item_read_principal_reads'] = 0;
$GLOBALS['item_read_variant_player_enabled'] = true;
$GLOBALS['item_read_variant_player_reads']   = 0;
$GLOBALS['item_read_groups'] = [];
$GLOBALS['item_read_group_calls'] = 0;
$GLOBALS['item_read_group_user_ids'] = [];
$GLOBALS['item_read_thumbnail_calls'] = 0;

function get_current_user_id(): int {
    $GLOBALS['item_read_principal_reads']++;
    return (int) $GLOBALS['item_read_user_id'];
}
function free_library_current_user_has_member_access(): bool {
    $GLOBALS['item_read_policy_calls']++;
    return (bool) $GLOBALS['item_read_member_access'];
}
function free_library_is_editor_or_admin(): bool { return (bool) $GLOBALS['item_read_editor']; }
function sanitize_text_field( $value ): string { return trim( (string) preg_replace( '/%[a-f0-9]{2}/i', '', (string) $value ) ); }
function sanitize_key( $value ): string { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function absint( $value ): int { return abs( (int) $value ); }
function esc_sql( $value ): string { return addslashes( (string) $value ); }
function get_option( $name, $default = false ) {
    if ( 'free_library_catalogue_visibility' === $name || 'free_library_access_visibility' === $name ) {
        return 'members_only';
    }
    return $default;
}
function rest_sanitize_boolean( $value ): bool { return filter_var( $value, FILTER_VALIDATE_BOOLEAN ); }
function free_library_normalize_language_code( $value, $fallback = 'en' ): string {
    if ( ! is_scalar( $value ) ) return $fallback;
    $value = strtolower( str_replace( '_', '-', trim( (string) $value ) ) );
    if ( '' === $value ) return $fallback;
    if ( 'english' === $value ) return 'en';
    if ( in_array( $value, array( 'undefined', 'unknown', 'und' ), true ) ) return 'und';
    return preg_match( '/^[a-z]{2,8}(?:-[a-z0-9]{1,8})*$/', $value ) && strlen( $value ) <= 35
        ? $value
        : $fallback;
}
function free_library_localization_feature_enabled(): bool { return true; }
/**
 * Encode compact JSON with WordPress's default flag contract.
 *
 * @param mixed $value Value to encode.
 * @param int   $flags Optional encoding flags.
 * @param int   $depth Maximum depth.
 * @return string|false Encoded JSON or native encoding failure.
 */
function wp_json_encode( $value, $flags = 0, $depth = 512 ): string|false {
	return json_encode( $value, $flags, $depth ); // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Minimal wp_json_encode fake with native default encoding flags.
}
/**
 * Observe the resettable variant feature in this isolated protocol.
 *
 * @return bool Current configured state.
 */
function free_library_variant_player_feature_enabled(): bool {
	++$GLOBALS['item_read_variant_player_reads'];
	return (bool) ( $GLOBALS['item_read_variant_player_enabled'] ?? true );
}
function groups_get_user_groups( $user_id ): array {
    $GLOBALS['item_read_group_calls']++;
    $GLOBALS['item_read_group_user_ids'][] = (int) $user_id;
    return [ 'groups' => $GLOBALS['item_read_groups'] ];
}
function free_library_get_item_permalink( $slug ) { return 'https://library.invalid/item/' . rawurlencode( (string) $slug ) . '/'; }
function free_library_get_thumbnail_image_data( $item, $size = 'medium', $sizes = '' ) {
    unset( $size, $sizes );
    $GLOBALS['item_read_thumbnail_calls']++;
    return array( 'src' => 'https://library.invalid/covers/' . (int) $item->id . '.jpg', 'width' => 120, 'height' => 180 );
}
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function free_library_can_user_access_item( $item, $action, $share_token = '' ): bool {
    return Free_Library_Policy_Service::allows_legacy_item_access( $item, $action, $share_token );
}

final class WP_Error {
    private string $code;
    private string $message;
    private array $data;

    public function __construct( string $code, string $message = '', array $data = [] ) {
        $this->code = $code;
        $this->message = $message;
        $this->data = $data;
    }

    public function get_error_code(): string {
        return $this->code;
    }

    public function get_error_message(): string {
        return $this->message;
    }

    public function get_error_data(): array {
        return $this->data;
    }
}

function __( $text, $domain = null ): string {
    unset( $domain );
    return (string) $text;
}

final class Free_Library_Database {
    public static function instance(): self {
        return new self();
    }

    public function get_table_name( $name ): string {
        return 'wp_free_library_' . $name;
    }
}

final class Item_Read_SQL_Test_DB {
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
    public bool $row_failure = false;
    public $row_result = null;
    public bool $collection_token_failure = false;
    public $collection_token_failure_value = null;
    public $collection_token_result = null;
    public bool $shared_access_failure = false;
    public $shared_access_result = false;
	/**
	 * Simulate a catalogue count query error.
	 *
	 * @var bool
	 */
	public bool $count_failure = false;
	/**
	 * Simulate a null count without a database error.
	 *
	 * @var bool
	 */
	public bool $count_null = false;
	/**
	 * Simulated catalogue count result.
	 *
	 * @var mixed
	 */
	public $count_result = 0;
	/**
	 * Number of catalogue count queries.
	 *
	 * @var int
	 */
	public int $count_calls               = 0;
    public bool $descendant_failure = false;
    public int $descendant_failure_parent = 0;
    public array $descendant_children = [];
    public array $prepared_queries = [];
    public array $result_queries = [];
    public array $result_queue = [];
    public bool $result_failure = false;
    public array $column_queries = [];
	/**
	 * Strict hierarchy rows keyed by the queried parent identity.
	 *
	 * @var array<int,list<array<string,mixed>>>
	 */
	public array $children_by_parent = array();

    public function esc_like( $value ): string {
        return addcslashes( (string) $value, '_%\\' );
    }

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @param mixed  ...$args Native bindings.
	 * @return mixed Native fixture result.
	 */
	public function prepare( $query, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$this->prepared_queries[] = array(
			'query' => (string) $query,
			'args'  => $args,
		);
		foreach ( $args as $argument ) {
			$replacement = is_int( $argument )
				? (string) $argument
				: "'" . addslashes( (string) $argument ) . "'";
			$query       = preg_replace_callback(
				'/%[ids]/',
				static function ( array $parts ) use ( $argument, $replacement ): string {
					return '%i' === $parts[0] ? '`' . str_replace( '`', '``', (string) $argument ) . '`' : $replacement;
				},
				$query,
				1
			);
		}
		return (string) $query;
	}

    public function get_row( $query ) {
        unset( $query );
        $this->last_error = '';
        if ( $this->row_failure ) {
            $this->last_error = 'secret item row SQL detail';
        }
        return $this->row_result;
    }

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function get_var( $query ) {
		$query            = free_library_test_sql_unquote_identifiers( (string) $query );
		$query            = preg_replace( '/^SELECT 1 AS can_access FROM /', 'SELECT 1 FROM ', $query );
		$this->last_error = '';
		if ( false !== strpos( (string) $query, 'COUNT(DISTINCT i.id)' ) ) {
			++$this->count_calls;
			if ( $this->count_failure ) {
				$this->last_error = 'secret catalogue count SQL detail';
				return null;
			}
			if ( $this->count_null ) {
				return null;
			}
			return $this->count_result;
		}
		if ( false !== strpos( (string) $query, 'FROM wp_free_library_collections WHERE id' ) ) {
			if ( $this->collection_token_failure ) {
				$this->last_error = 'secret collection token SQL detail';
				return $this->collection_token_failure_value;
			}
			return $this->collection_token_result;
		}
		if ( false !== strpos( (string) $query, 'shared_access' ) ) {
			if ( $this->shared_access_failure ) {
				$this->last_error = 'secret shared access SQL detail';
				return null;
			}
			return $this->shared_access_result;
		}
		return 0;
	}

	/**
	 * Preserve existing native fixture dispatch for the checked policy boundary.
	 *
	 * @param string $query Exact native SQL.
	 * @return mixed Native fixture result.
	 */
	public function get_col( $query ): array {
		$this->last_error       = '';
		$this->column_queries[] = (string) $query;
		$query                  = free_library_test_sql_unquote_identifiers( (string) $query );
		if ( $this->descendant_failure ) {
			$this->last_error = 'secret descendant SQL detail';
			return array();
		}
		preg_match( '/parent_id = (\d+)/', (string) $query, $matches );
		$parent_id = isset( $matches[1] ) ? (int) $matches[1] : 0;
		if ( $parent_id > 0 && $parent_id === $this->descendant_failure_parent ) {
			$this->last_error = 'secret descendant SQL detail';
			return array();
		}
		return $this->descendant_children[ $parent_id ] ?? array();
	}

    public function get_results( $query ) {
        $this->last_error = '';
        $this->result_queries[] = (string) $query;
        if ( $this->result_failure ) {
            $this->last_error = 'secret aggregate SQL detail';
            return false;
        }
		$sql = free_library_test_sql_unquote_identifiers( (string) $query );
		if ( str_starts_with( $sql, 'SELECT child.' ) ) {
			if ( ! preg_match( "/^SELECT child\\.\\*, EXISTS\\(SELECT 1 FROM wp_free_library_items descendant WHERE descendant\\.parent_id = child\\.id AND descendant\\.status = 'publish'\\) AS _fl_has_published_children FROM wp_free_library_items child WHERE child\\.parent_id = ([1-9][0-9]*) AND child\\.status = 'publish' ORDER BY child\\.menu_order ASC, child\\.id ASC LIMIT ([1-9][0-9]*)$/", $sql, $matches ) ) {
				throw new RuntimeException( 'Unbounded or unexpected public child query.' );
			}
			return array_slice( $this->public_hierarchy_rows( (int) $matches[1] ), 0, (int) $matches[2] );
		}
		if ( str_starts_with( $sql, 'SELECT * FROM wp_free_library_items WHERE parent_id =' ) ) {
			if ( ! preg_match( "/^SELECT \\* FROM wp_free_library_items WHERE parent_id = ([1-9][0-9]*)( AND status = 'publish')? ORDER BY menu_order ASC, id ASC LIMIT ([1-9][0-9]*)$/", $sql, $matches ) ) {
				throw new RuntimeException( 'Unbounded or unexpected terminal/edit child query.' );
			}
			$rows = $this->children_by_parent[ (int) $matches[1] ] ?? array();
			if ( ! empty( $matches[2] ) ) {
				$rows = array_values( array_filter( $rows, static fn( $row ): bool => 'publish' === ( $row['status'] ?? '' ) ) );
			}
			return array_slice( $rows, 0, (int) $matches[3] );
		}
		if ( str_starts_with( $sql, 'SELECT * FROM wp_free_library_items WHERE parent_id IN' ) ) {
			if ( ! preg_match( "/^SELECT \\* FROM wp_free_library_items WHERE parent_id IN \\(([1-9][0-9]*(?:, ?[1-9][0-9]*)*)\\) AND status = 'publish' ORDER BY menu_order ASC, id ASC LIMIT ([1-9][0-9]*)$/", $sql, $matches ) ) {
				throw new RuntimeException( 'Unbounded or unexpected batch child query.' );
			}
			$rows = array();
			foreach ( array_map( 'intval', explode( ',', $matches[1] ) ) as $parent_id ) {
				foreach ( $this->children_by_parent[ $parent_id ] ?? array() as $row ) {
					if ( 'publish' === ( $row['status'] ?? '' ) ) {
						$rows[] = $row;
					}
				}
			}
			return array_slice( $rows, 0, (int) $matches[2] );
		}
		if ( false !== strpos( $sql, 'FROM wp_free_library_items' ) && false !== strpos( $sql, 'WHERE parent_id' ) ) {
			throw new RuntimeException( 'Unbounded or unexpected child query.' );
		}
        $result = empty( $this->result_queue ) ? [] : array_shift( $this->result_queue );
        if ( false === $result ) {
            $this->last_error = 'secret aggregate SQL detail';
            return false;
        }
        return $result;
    }

	/**
	 * Add the exact SELECT EXISTS field to child rows for bounded public reads.
	 *
	 * @param int $parent_id Queried parent identity.
	 * @return list<array<string,mixed>> Published raw child rows.
	 */
	private function public_hierarchy_rows( int $parent_id ): array {
		$rows = array_values( array_filter( $this->children_by_parent[ $parent_id ] ?? array(), static fn( $row ): bool => 'publish' === ( $row['status'] ?? '' ) ) );
		foreach ( $rows as &$row ) {
			$row['_fl_has_published_children'] = ! empty( array_filter( $this->children_by_parent[ (int) ( $row['id'] ?? 0 ) ] ?? array(), static fn( $child ): bool => 'publish' === ( $child['status'] ?? '' ) ) ) ? 1 : 0;
		}
		unset( $row );
		return $rows;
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

function item_read_sql_assert( bool $condition, string $message ): void {
    if ( $condition ) {
        return;
    }
    fwrite( STDERR, "Item-read SQL boundary regression failed: {$message}\n" );
    exit( 1 );
}

/**
 * Standalone fixture for the request-memoised schema probe.
 *
 * The real helper lives in free-library-helpers.php beside the full plugin
 * bootstrap; this suite loads only the read service, so the finite probe keeps
 * the pre-memo SQL shape against the synthetic driver.
 */
if ( ! function_exists( 'free_library_schema_column_exists' ) ) {
	function free_library_schema_column_exists( $table, $column ) {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, $column ) );
	}
}

/**
 * Standalone fixture for the shared LMS marker read.
 *
 * The real helper lives in free-library-public-discovery.php beside the full
 * plugin bootstrap; this suite loads only the read service, so a controlled
 * answer stands in. A null answer keeps the previous always-scan behavior.
 */
$GLOBALS['item_read_marker_kinds'] = null;
if ( ! function_exists( 'free_library_lms_marker_kinds' ) ) {
	function free_library_lms_marker_kinds() {
		if ( null === $GLOBALS['item_read_marker_kinds'] ) {
			return array(
				'ready' => false,
				'kinds' => array(),
			);
		}
		return array(
			'ready' => true,
			'kinds' => $GLOBALS['item_read_marker_kinds'],
		);
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-directory-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-search-query.php';
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php';

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$opaque_scope = Free_Library_Policy_Service::begin_catalogue_discovery( [
    'share_token'            => 'item-secret',
    'collection_share_token' => 'collection-secret',
] );
item_read_sql_assert( '{}' === json_encode( $opaque_scope ), 'catalogue discovery scope has no JSON-visible credential or SQL state' );
item_read_sql_assert( false === strpos( print_r( $opaque_scope, true ), 'secret' ), 'catalogue discovery scope redacts credentials from routine debug output' );
item_read_sql_assert( false === strpos( var_export( $opaque_scope, true ), 'secret' ), 'catalogue discovery scope redacts credentials from exported object state' );
$scope_serialization_blocked = false;
try {
    serialize( $opaque_scope );
} catch ( LogicException $error ) {
    $scope_serialization_blocked = false === strpos( $error->getMessage(), 'secret' );
}
item_read_sql_assert( $scope_serialization_blocked, 'catalogue discovery scope rejects persistence without leaking credentials' );
$service = new Free_Library_Item_Read_Service();
$resource_languages_method = new ReflectionMethod( Free_Library_Item_Read_Service::class, 'project_resource_languages' );
$project_resource_languages = static function ( $item, $versions = array() ) use ( $resource_languages_method, $service ) {
    return $resource_languages_method->invoke( $service, $item, $versions );
};
item_read_sql_assert(
    array( 'en' ) === $project_resource_languages( array( 'extra_data' => '{"other":"value"}', 'language_code' => 'EN' ) ),
    'an absent bibliography-language key falls back to the legacy item language'
);
item_read_sql_assert(
    array( 'pt' ) === $project_resource_languages( (object) array( 'extra_data' => '{"invalid"', 'language_code' => 'pt' ) ),
    'invalid whole extra-data JSON retains the legacy item-language fallback'
);
$invalid_declared_language_values = array(
    array(),
    null,
    'en',
    (object) array( '0' => 'en' ),
    array_fill( 0, 21, 'en' ),
);
foreach ( $invalid_declared_language_values as $invalid_declared_language_value ) {
    item_read_sql_assert(
        array() === $project_resource_languages( array(
            'extra_data' => array( 'bibliography_language_codes' => $invalid_declared_language_value ),
            'language_code' => 'en',
        ) ),
        'a present empty, null, non-array, or over-limit bibliography-language value suppresses the legacy fallback'
    );
}
item_read_sql_assert(
    array() === $project_resource_languages( array(
        'extra_data' => '{"bibliography_language_codes":{"0":"en"}}',
        'language_code' => 'en',
    ) ),
    'a JSON object with numeric keys is not mistaken for the bibliography-language array'
);
item_read_sql_assert(
    array( 'en', 'fr' ) === $project_resource_languages( array(
        'extra_data' => json_encode( array( 'bibliography_language_codes' => array( 'en', 'EN', 'fr', 7, null, true, array( 'de' ), 'invalid language', 'unknown', 'und', 'fr' ) ) ),
        'language_code' => 'pt',
    ) ),
    'bibliography projection keeps canonical string members, skips invalid/unknown values, and de-duplicates normalized codes'
);
item_read_sql_assert(
    array( 'zh-hant', 'tlh' ) === $project_resource_languages( array(
        'extra_data' => array( 'bibliography_language_codes' => array( 'ZH-HANT', 'tlh' ) ),
        'language_code' => 'en',
    ) ),
    'custom canonical BCP 47 tags remain eligible without a display-language registry'
);
$projection_method   = new ReflectionMethod( Free_Library_Item_Read_Service::class, 'canonical_projection_versions' );
$projection_rows     = array(
	array(
		'id'              => 1,
		'source_metadata' => '{"pdf_replacement":{"replaced_by":11}}',
	),
	array(
		'id'              => 2,
		'source_metadata' => '{"epub_replacement":{"replaced_by":12}}',
	),
	array(
		'id'              => 3,
		'source_metadata' => '{"epub_replacement":{"replaces":2}}',
	),
	array(
		'id'              => 4,
		'source_metadata' => '{"pdf_replacement":{"replaced_by":-1}}',
	),
	array(
		'id'              => 5,
		'source_metadata' => '{"epub_replacement":"unverified"}',
	),
	array(
		'id'              => 6,
		'source_metadata' => '{"pdf_replacement":{"replaced_by":0},"epub_replacement":{"replaced_by":16}}',
	),
	array(
		'id'              => 7,
		'source_metadata' => array( 'epub_replacement' => array( 'replaced_by' => 17 ) ),
	),
	array(
		'id'              => 8,
		'source_metadata' => '{invalid',
	),
);
$projection_preimage = $projection_rows;
item_read_sql_assert(
	array( 3, 4, 5, 8 ) === array_column( $projection_method->invoke( $service, $projection_rows ), 'id' ),
	'canonical projections omit positive PDF and EPUB successors while retaining inbound, malformed and nonpositive markers'
);
item_read_sql_assert( $projection_preimage === $projection_rows, 'canonical replacement projection preserves every input row' );
$GLOBALS['item_read_variant_player_enabled'] = false;
item_read_sql_assert(
    array( 'en' ) === $project_resource_languages( array( 'extra_data' => '{}', 'language_code' => 'en' ), array(
        array( 'readiness_status' => 'ready', 'source_value' => 'asset.mp4', 'language_code' => 'es' ),
    ) ),
    'the variant-player feature gate excludes version languages from the projection'
);
$GLOBALS['item_read_variant_player_enabled'] = true;
item_read_sql_assert(
    array( 'es' ) === $project_resource_languages( array( 'extra_data' => array( 'bibliography_language_codes' => array() ) ), array(
        array( 'readiness_status' => 'ready', 'source_value' => 'subtitle.vtt', 'language_code' => 'es', 'version_role' => 'subtitle' ),
    ) ),
    'a ready subtitle contributes its language without a role restriction'
);
item_read_sql_assert(
	array() === $project_resource_languages(
		array( 'extra_data' => array( 'bibliography_language_codes' => array() ) ),
		array(
			array(
				'readiness_status' => 'draft',
				'source_value'     => 'draft.vtt',
				'language_code'    => 'es',
			),
			array(
				'readiness_status' => 'ready',
				'source_value'     => '   ',
				'language_code'    => 'fr',
			),
			array(
				'readiness_status' => 'ready',
				'source_value'     => 'replaced.pdf',
				'language_code'    => 'de',
				'source_metadata'  => '{"pdf_replacement":{"replaced_by":42}}',
			),
			array(
				'readiness_status' => 'ready',
				'source_value'     => 'replaced.epub',
				'language_code'    => 'it',
				'source_metadata'  => '{"epub_replacement":{"replaced_by":43}}',
			),
		)
	),
	'draft, SQL-blank, and replacement-superseded versions contribute no languages'
);
item_read_sql_assert(
    array( 'it' ) === $project_resource_languages( array( 'extra_data' => array( 'bibliography_language_codes' => array() ) ), array(
        array( 'readiness_status' => 'ready', 'source_value' => '0', 'language_code' => 'es' ),
        array( 'readiness_status' => 'ready', 'source_value' => 'null', 'language_code' => 'fr' ),
        array( 'readiness_status' => 'ready', 'source_value' => 'undefined', 'language_code' => 'de' ),
        array( 'readiness_status' => 'ready', 'source_value' => 'NuLl', 'language_code' => 'pt' ),
        array( 'readiness_status' => 'ready', 'source_value' => ' UNDEFINED ', 'language_code' => 'nl' ),
        array( 'readiness_status' => 'ready', 'source_value' => '   ', 'language_code' => 'zh' ),
        array( 'readiness_status' => 'ready', 'source_value' => 'audio.mp3', 'language_code' => 'it' ),
    ) ),
    'placeholder source sentinels are excluded case-insensitively after SQL-compatible space trimming'
);
item_read_sql_assert(
    array( 'de' ) === $project_resource_languages( array( 'extra_data' => array( 'bibliography_language_codes' => array() ) ), array(
        array( 'readiness_status' => 'ready', 'source_value' => "\t", 'language_code' => 'de' ),
    ) ),
    'version source sentinel trimming follows SQL TRIM space handling without broadening to tabs'
);

$missing = $service->get_item( 501 );
item_read_sql_assert( $missing instanceof WP_Error, 'a successful empty row remains a not-found error' );
item_read_sql_assert( 'rest_item_not_found' === $missing->get_error_code(), 'a successful empty row retains the 404 code' );
item_read_sql_assert( 404 === ( $missing->get_error_data()['status'] ?? 0 ), 'a successful empty row retains the 404 status' );

$GLOBALS['wpdb']->row_failure = true;
$failed_item = $service->get_item( 501 );
item_read_sql_assert( $failed_item instanceof WP_Error, 'an item row database failure returns an error' );
item_read_sql_assert( 'db_error' === $failed_item->get_error_code(), 'an item row database failure is generic' );
item_read_sql_assert( 500 === ( $failed_item->get_error_data()['status'] ?? 0 ), 'an item row database failure returns 500' );
item_read_sql_assert( false === strpos( $failed_item->get_error_message(), 'secret' ), 'an item row database failure does not leak SQL details' );

$GLOBALS['item_read_policy_calls'] = 0;
$GLOBALS['item_read_policy_result'] = false;
$GLOBALS['item_read_principal_reads'] = 0;
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->row_result = (object) array(
    'id'            => 501,
    'author_id'     => 77,
    'status'        => 'publish',
    'visibility'    => 'public',
    'access_level'  => 'default',
    'sharing_token' => '',
    'lms_mode'      => 0,
    'extra_data'    => array(),
);
$policy_denied_item = $service->get_item( 501 );
item_read_sql_assert( $policy_denied_item instanceof WP_Error, 'a canonical metadata denial remains an error' );
item_read_sql_assert( 'rest_forbidden' === $policy_denied_item->get_error_code(), 'a standalone metadata denial retains the legacy 403 code' );
item_read_sql_assert( 403 === ( $policy_denied_item->get_error_data()['status'] ?? 0 ), 'a standalone metadata denial retains the legacy 403 status' );
item_read_sql_assert( 1 === $GLOBALS['item_read_policy_calls'], 'the metadata policy service evaluates the standalone rule exactly once' );
item_read_sql_assert( 3 === $GLOBALS['item_read_principal_reads'], 'the evaluator, the decision envelope and the words of the refusal ask who reads, without a redundant visibility read' );
item_read_sql_assert( array() === $GLOBALS['wpdb']->result_queries, 'a metadata denial never reaches item enrichment' );
$GLOBALS['item_read_policy_result'] = true;

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$edit_missing = $service->get_item_for_edit( 501 );
item_read_sql_assert( $edit_missing instanceof WP_Error, 'a successful empty edit row remains a not-found error' );
item_read_sql_assert( 'rest_item_not_found' === $edit_missing->get_error_code(), 'a successful empty edit row retains the 404 code' );
item_read_sql_assert( 404 === ( $edit_missing->get_error_data()['status'] ?? 0 ), 'a successful empty edit row retains the 404 status' );

$GLOBALS['wpdb']->row_failure = true;
$failed_edit = $service->get_item_for_edit( 501 );
item_read_sql_assert( $failed_edit instanceof WP_Error, 'an edit row database failure returns an error' );
item_read_sql_assert( 'db_error' === $failed_edit->get_error_code(), 'an edit row database failure is generic' );
item_read_sql_assert( 500 === ( $failed_edit->get_error_data()['status'] ?? 0 ), 'an edit row database failure returns 500' );
item_read_sql_assert( false === strpos( $failed_edit->get_error_message(), 'secret' ), 'an edit row database failure does not leak SQL details' );

$GLOBALS['item_read_user_id'] = 7;
$GLOBALS['item_read_member_access'] = true;
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->collection_token_failure = true;
$failed_collection_token = $service->get_items( [
    'collection_id' => 11,
    'collection_share_token' => 'collection-secret',
] );
item_read_sql_assert( $failed_collection_token instanceof WP_Error, 'a failed collection token lookup returns an error instead of an empty catalogue' );
item_read_sql_assert( 'catalogue_unavailable' === $failed_collection_token->get_error_code(), 'an invalid catalogue scope uses the generic unavailable code' );
item_read_sql_assert( 'The catalogue is temporarily unavailable.' === $failed_collection_token->get_error_message(), 'an invalid catalogue scope uses neutral public text' );
item_read_sql_assert( 503 === ( $failed_collection_token->get_error_data()['status'] ?? 0 ), 'an invalid catalogue scope returns HTTP 503' );
item_read_sql_assert( false === strpos( serialize( $failed_collection_token ), 'secret' ), 'a failed collection token lookup does not leak SQL details' );

$GLOBALS['wpdb']->collection_token_failure_value = false;
$failed_false_collection_token = $service->get_items( [
    'collection_id' => 11,
    'collection_share_token' => 'collection-secret',
] );
item_read_sql_assert( $failed_false_collection_token instanceof WP_Error, 'a false collection token failure is unavailable' );
item_read_sql_assert( 'catalogue_unavailable' === $failed_false_collection_token->get_error_code() && 503 === ( $failed_false_collection_token->get_error_data()['status'] ?? 0 ), 'a false collection token failure retains the generic 503 contract' );

$GLOBALS['item_read_editor']               = true;
$GLOBALS['wpdb']->collection_token_failure = false;
$GLOBALS['wpdb']->result_queue             = array( null );
$null_main_read                            = $service->get_items( array( 'count_total' => false ) );
item_read_sql_assert( $null_main_read instanceof WP_Error, 'a null main catalogue row result without a database error is unavailable' );
item_read_sql_assert( 'catalogue_unavailable' === $null_main_read->get_error_code() && 503 === ( $null_main_read->get_error_data()['status'] ?? 0 ), 'a null main result retains the generic 503 contract' );
item_read_sql_assert( 0 === $GLOBALS['wpdb']->count_calls, 'the main read failure returns before a count query' );

$GLOBALS['wpdb']->result_queue  = array();
$GLOBALS['wpdb']->count_failure = true;
$GLOBALS['wpdb']->count_calls   = 0;
$count_error                    = $service->get_items( array() );
item_read_sql_assert( $count_error instanceof WP_Error, 'a count query error returns unavailable instead of an empty result' );
item_read_sql_assert( 'catalogue_unavailable' === $count_error->get_error_code() && 503 === ( $count_error->get_error_data()['status'] ?? 0 ), 'a count query error uses the generic 503 contract' );
item_read_sql_assert( false === strpos( $count_error->get_error_message(), 'secret' ), 'a count query error does not expose SQL details' );

$GLOBALS['wpdb']->count_failure = false;
$GLOBALS['wpdb']->count_null    = true;
$GLOBALS['wpdb']->count_calls   = 0;
$null_count                     = $service->get_items( array() );
item_read_sql_assert( $null_count instanceof WP_Error, 'a null count without a database error is unavailable' );
item_read_sql_assert( 'catalogue_unavailable' === $null_count->get_error_code() && 503 === ( $null_count->get_error_data()['status'] ?? 0 ), 'a null count uses the generic 503 contract' );
$GLOBALS['item_read_editor'] = false;

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->collection_token_result = 'collection-secret';
$GLOBALS['wpdb']->descendant_children = [ 11 => [ 12 ] ];
$GLOBALS['wpdb']->descendant_failure_parent = 12;
$failed_descendants = $service->get_items( [
    'collection_id' => 11,
    'collection_share_token' => 'collection-secret',
] );
item_read_sql_assert( is_array( $failed_descendants ) && array() === $failed_descendants['data'] && 0 === $failed_descendants['total'], 'an empty direct collection scope remains empty' );
item_read_sql_assert( [] === $GLOBALS['wpdb']->column_queries, 'a collection credential never traverses private descendant collections' );
item_read_sql_assert( false === strpos( serialize( $failed_descendants ), 'secret' ), 'direct collection results never leak credentials or SQL details' );

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->collection_token_result = 'collection-secret';
$GLOBALS['wpdb']->descendant_children = [ 11 => [ 12 ], 12 => [] ];
$collection_result = $service->get_items( [
    'collection_id' => 11,
    'collection_share_token' => 'collection-secret',
] );
$collection_prepares = array_values( array_filter(
    $GLOBALS['wpdb']->prepared_queries,
    static function ( $prepared ) {
        return false !== strpos( $prepared['query'], 'cr_token.collection_id = %d' );
    }
) );
item_read_sql_assert( 3 === count( $collection_prepares ), 'collection scope placeholders are prepared for projection, main, and count reads' );
foreach ( $collection_prepares as $prepared ) {
    $expected_args = false !== strpos( $prepared['query'], 'LIMIT %d OFFSET %d' )
        ? [ 7, 7, 11, 10, 0 ]
        : [ 7, 7, 11 ];
    item_read_sql_assert( $expected_args === $prepared['args'], 'collection scope prepare arguments remain normalized and ordered' );
    item_read_sql_assert( false === strpos( $prepared['query'], 'collection-secret' ), 'collection tokens never enter raw catalogue SQL' );
    item_read_sql_assert( false !== strpos( $prepared['query'], "t_catalogue_type.taxonomy = 'type' AND t_catalogue_type.show_in_catalogue = 1" ), 'ordinary catalogue reads retain the type discoverability predicate' );
}
item_read_sql_assert( 0 === $collection_result['total'] && 0 === $collection_result['pages'], 'a successful empty collection catalogue retains its response shape' );

$GLOBALS['item_read_groups'] = [ 21, '21', 0, 'not-an-id', 22, -4 ];
$GLOBALS['item_read_group_calls'] = 0;
$GLOBALS['item_read_group_user_ids'] = [];
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->collection_token_result = 'collection-secret';
$GLOBALS['wpdb']->descendant_children = [ 11 => [ 12 ], 12 => [] ];
$maximal_result = $service->get_items( [
    'collection_id' => 11,
    'collection_share_token' => 'collection-secret',
    'share_token' => 'item-secret',
    'search_terms' => [ 'later-term' ],
] );
$maximal_prepares = array_values( array_filter(
    $GLOBALS['wpdb']->prepared_queries,
    static function ( $prepared ) {
        return false !== strpos( $prepared['query'], 'cr_token.collection_id = %d' );
    }
) );
item_read_sql_assert( 3 === count( $maximal_prepares ), 'the maximal visibility query is prepared for projection, main, and count reads' );
foreach ( $maximal_prepares as $prepared ) {
    $query = $prepared['query'];
    $is_projection = 0 === strpos( $query, 'SELECT DISTINCT i.id, i.lms_mode, i.extra_data' );
    $is_main = 0 === strpos( $query, 'SELECT DISTINCT i.*' );
    $is_count = 0 === strpos( $query, 'SELECT COUNT(DISTINCT i.id)' );
    item_read_sql_assert( 1 === (int) ( $is_projection + $is_main + $is_count ), 'maximal prepared reads retain distinct projection, main, and count statements' );
    item_read_sql_assert( false !== strpos( $query, 'i.author_id = %d' ), 'maximal query retains the owner placeholder' );
    item_read_sql_assert( false !== strpos( $query, 'BINARY i.sharing_token = BINARY %s' ), 'maximal query retains the case-sensitive item share-token placeholder' );
    item_read_sql_assert( false !== strpos( $query, 'sa.user_id = %d' ), 'maximal query retains the shared-access placeholder' );
    item_read_sql_assert( false !== strpos( $query, 'c.bp_group_id IN (%d,%d)' ), 'maximal query normalizes duplicate and invalid BuddyPress groups' );
    item_read_sql_assert( false !== strpos( $query, 'cr_token.collection_id = %d' ), 'maximal query prepares the root and descendant collection IDs' );
    item_read_sql_assert( false !== strpos( $query, 'i.title LIKE %s' ), 'maximal query preserves a later search placeholder' );
    item_read_sql_assert( false === strpos( $query, 'item-secret' ) && false === strpos( $query, 'collection-secret' ) && false === strpos( $query, 'not-an-id' ), 'maximal raw SQL contains no secrets or invalid group input' );

    $expected_args = [
        7,
        'item-secret',
        7,
        21,
        22,
        11,
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
        '%later-term%',
    ];
    if ( $is_main ) {
        $expected_args[] = 10;
        $expected_args[] = 0;
    }
    item_read_sql_assert( $expected_args === $prepared['args'], 'maximal prepared reads preserve exact visibility and later-search argument order' );
}
item_read_sql_assert( 0 === $maximal_result['total'] && 0 === $maximal_result['pages'], 'maximal successful empty catalogue retains its response shape' );
item_read_sql_assert( 1 === $GLOBALS['item_read_group_calls'], 'an approved item catalogue reads BuddyPress groups exactly once' );
item_read_sql_assert( [ 7 ] === $GLOBALS['item_read_group_user_ids'], 'an approved item catalogue passes its explicit user ID to BuddyPress' );
$GLOBALS['item_read_groups'] = [];

$GLOBALS['item_read_user_id'] = 77;
$GLOBALS['item_read_member_access'] = false;
$GLOBALS['item_read_groups'] = [ 31, 32 ];
$GLOBALS['item_read_group_calls'] = 0;
$GLOBALS['item_read_group_user_ids'] = [];
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$non_member_result = $service->get_items( [] );
item_read_sql_assert( 0 === $GLOBALS['item_read_group_calls'], 'a non-member item catalogue does not call BuddyPress for a reduced user ID' );
item_read_sql_assert( [] === $GLOBALS['item_read_group_user_ids'], 'a non-member item catalogue does not pass a raw user ID to BuddyPress' );
foreach ( $GLOBALS['wpdb']->prepared_queries as $prepared ) {
    item_read_sql_assert( false === strpos( $prepared['query'], 'c.bp_group_id IN' ), 'a non-member item catalogue retains no BuddyPress visibility clause' );
}
item_read_sql_assert( 0 === $non_member_result['total'] && 0 === $non_member_result['pages'], 'a non-member empty catalogue retains its response shape' );

$GLOBALS['item_read_user_id'] = 0;
$GLOBALS['item_read_member_access'] = true;
$GLOBALS['item_read_group_calls'] = 0;
$GLOBALS['item_read_group_user_ids'] = [];
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$zero_user_result = $service->get_items( [] );
item_read_sql_assert( 0 === $GLOBALS['item_read_group_calls'], 'a zero-ID item catalogue does not call BuddyPress' );
item_read_sql_assert( [] === $GLOBALS['item_read_group_user_ids'], 'a zero-ID item catalogue does not pass an invalid user ID to BuddyPress' );
item_read_sql_assert( 0 === $zero_user_result['total'] && 0 === $zero_user_result['pages'], 'a zero-ID empty catalogue retains its response shape' );
$GLOBALS['item_read_user_id'] = 7;
$GLOBALS['item_read_member_access'] = true;
$GLOBALS['item_read_groups'] = [];

$GLOBALS['item_read_policy_calls'] = 0;
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->row_result = (object) [
    'id' => 501,
    'status' => 'publish',
    'visibility' => 'private',
    'author_id' => 99,
    'sharing_token' => '',
];
$GLOBALS['wpdb']->shared_access_failure = true;
$failed_shared_access = $service->get_item( 501 );
item_read_sql_assert( $failed_shared_access instanceof WP_Error, 'a failed shared-access lookup returns an error' );
item_read_sql_assert( 'catalogue_unavailable' === $failed_shared_access->get_error_code(), 'a failed native item-grant policy lookup is unavailable' );
item_read_sql_assert( 503 === ( $failed_shared_access->get_error_data()['status'] ?? 0 ), 'a failed native item-grant policy lookup returns 503' );
item_read_sql_assert( false === strpos( $failed_shared_access->get_error_message(), 'secret' ), 'a failed shared-access lookup does not leak SQL details' );
item_read_sql_assert( 1 === $GLOBALS['item_read_policy_calls'], 'a failed shared-access lookup preserves the preflight canonical policy evaluation' );

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->row_result = (object) [
    'id' => 501,
    'status' => 'publish',
    'visibility' => 'private',
    'author_id' => 99,
    'sharing_token' => '',
];
$denied_shared_access = $service->get_item( 501 );
item_read_sql_assert( $denied_shared_access instanceof WP_Error, 'a genuine missing shared grant remains forbidden' );
item_read_sql_assert( 'rest_forbidden' === $denied_shared_access->get_error_code(), 'a genuine missing shared grant retains the 403 code' );
item_read_sql_assert( 403 === ( $denied_shared_access->get_error_data()['status'] ?? 0 ), 'a genuine missing shared grant retains the 403 status' );

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['item_read_user_id'] = 7;
$GLOBALS['item_read_member_access'] = true;
$bibliographic_filter_result = $service->get_items( [
    'bibliographic_author_ids' => [ 42, 7 ],
    'count_total' => true,
] );
$author_marker_scans = array_values( array_filter(
    $GLOBALS['wpdb']->result_queries,
    static function ( $query ) {
        return false !== strpos( $query, 'SELECT id, lms_mode, extra_data' );
    }
) );
item_read_sql_assert( 1 === count( $author_marker_scans ) && false !== strpos( $author_marker_scans[0], 'LIMIT 10001' ), 'parent ownership uses one bounded linked-marker scan' );
$bibliographic_prepares = array_values( array_filter(
    $GLOBALS['wpdb']->prepared_queries,
    static function ( $prepared ) {
        return false !== strpos( $prepared['query'], 'iar_filter.author_id IN (%d,%d)' );
    }
) );
item_read_sql_assert( 3 === count( $bibliographic_prepares ), 'the bibliographic-author EXISTS predicate is prepared for projection, main, and count reads' );
foreach ( $bibliographic_prepares as $prepared ) {
    item_read_sql_assert( false !== strpos( $prepared['query'], 'EXISTS (' ), 'bibliographic-author filtering uses an exact EXISTS predicate' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 'iar_filter.item_id = i.id' ), 'bibliographic-author filtering is correlated to the current item' );
    item_read_sql_assert( 1 === substr_count( $prepared['query'], 'i.parent_id = 0' ) && false !== strpos( $prepared['query'], "sa.entity_type = 'collection' AND i.parent_id = 0" ), 'bibliographic-author filtering restricts only collection-grant inheritance, not ordinary matching nested resources' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 't_author_direct.is_subsidiary = 0' ), 'directly cataloguable author works remain attributable' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 't_author_child.is_subsidiary = 1' ), 'nested author works must have a subsidiary type' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 'p_author_parent.id = i.parent_id' ), 'subsidiary attribution is correlated to the immediate parent' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 'p_author_parent.parent_id = 0' ), 'the attribution parent must be a top-level work' );
    item_read_sql_assert( false !== strpos( $prepared['query'], "p_author_parent.status = 'publish'" ), 'the attribution parent must be published' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 'p_author_parent.is_unlisted = 0' ), 'the attribution parent cannot be unlisted' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 't_author_parent.show_in_catalogue = 1' ), 'the attribution parent must be directly cataloguable' );
    item_read_sql_assert( [ 7, 7, 7, 7, 7 ] === array_slice( $prepared['args'], 0, 5 ), 'child, parent and both grant branches use the same prepared principal' );
    item_read_sql_assert( [ 42, 7 ] === array_slice( $prepared['args'], 5, 2 ), 'bibliographic author IDs remain prepared in their supplied order' );
    item_read_sql_assert( false === strpos( $prepared['query'], '42' ) && false === strpos( $prepared['query'], '7' ), 'bibliographic author values never enter raw SQL' );
}
item_read_sql_assert( 0 === $bibliographic_filter_result['total'] && 0 === $bibliographic_filter_result['pages'], 'a successful empty bibliographic-author filter retains the catalogue response shape' );

$GLOBALS['item_read_editor'] = true;
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$editor_bibliographic_result = $service->get_items( array(
    'bibliographic_author_ids' => array( 42 ),
    'count_total'              => true,
) );
$editor_bibliographic_prepares = array_values( array_filter(
    $GLOBALS['wpdb']->prepared_queries,
    static function ( $prepared ) {
        return false !== strpos( $prepared['query'], 'iar_filter.author_id IN (%d)' );
    }
) );
item_read_sql_assert( 2 === count( $editor_bibliographic_prepares ), 'editor author attribution is prepared for matching main and count reads' );
foreach ( $editor_bibliographic_prepares as $prepared ) {
    item_read_sql_assert( false !== strpos( $prepared['query'], 't_author_direct.is_subsidiary = 0' ), 'editor attribution keeps the direct catalogue-work branch' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 't_author_child.is_subsidiary = 1' ), 'editor attribution requires a subsidiary child type' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 'p_author_parent.id = i.parent_id' ), 'editor subsidiary attribution remains correlated to its immediate parent' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 'p_author_parent.parent_id = 0' ), 'editor subsidiary attribution requires a top-level parent' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 't_author_parent.show_in_catalogue = 1' ), 'editor subsidiary attribution requires a directly cataloguable parent type' );
    item_read_sql_assert( false === strpos( $prepared['query'], "p_author_parent.status = 'publish'" ), 'editor attribution retains editorial visibility of unpublished parents' );
    item_read_sql_assert( 42 === $prepared['args'][0], 'editor bibliographic author ID remains the first prepared caller value' );
}
item_read_sql_assert( 0 === $editor_bibliographic_result['total'] && 0 === $editor_bibliographic_result['pages'], 'an empty editor author filter retains the catalogue response shape' );
$GLOBALS['item_read_editor'] = false;

foreach (
	array(
		'menu_order'   => 'i.menu_order',
		'date_created' => 'i.date_created',
		'title'        => 'i.title',
		'author'       => 'i.item_author',
		'unknown'      => 'i.date_created',
	) as $input_sort => $expected_column
) {
	foreach ( array( 'asc' => 'ASC', 'desc' => 'DESC', 'invalid' => 'DESC' ) as $input_order => $expected_order ) {
		$GLOBALS['wpdb']->result_queries = array();
		$service->get_items( array( 'parent_id' => 41, 'orderby' => $input_sort, 'order' => $input_order, 'per_page' => 100, 'page' => 2 ) );
		$ordered_queries = array_values(
			array_filter(
				$GLOBALS['wpdb']->result_queries,
				static function ( $query ) {
					return false !== strpos( $query, 'SELECT DISTINCT i.*' );
				}
			)
		);
		item_read_sql_assert( 1 === count( $ordered_queries ), 'ordering executes one canonical catalogue query' );
		item_read_sql_assert( false !== strpos( $ordered_queries[0], "ORDER BY {$expected_column} {$expected_order}, i.id {$expected_order}" ), 'ordering uses its admitted column and a stable ID tie-breaker' );
		item_read_sql_assert( false !== strpos( $ordered_queries[0], 'LIMIT 100 OFFSET 100' ), 'ordering paginates after sorting' );
	}
}

// WordPress percent-encodes a slug that is not in Latin letters.
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$service->get_items( array( 'content_category' => '%d0%bc%d0%b8%d1%80, history' ) );
item_read_sql_assert(
	array() !== array_filter(
		$GLOBALS['wpdb']->prepared_queries,
		static fn( array $prepared ): bool => array() === array_diff( array( 'content_category', '%d0%bc%d0%b8%d1%80', 'history' ), $prepared['args'] )
	),
	'a category with a non-Latin name filters by its own slug'
);

$item_read_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php' );
item_read_sql_assert( false !== $item_read_source, 'the item-read service source remains available for the query-boundary contract' );
item_read_sql_assert( false !== strpos( $item_read_source, "array_map( 'intval', \$item_ids )" ), 'batch child IDs are normalized before preparation' );
item_read_sql_assert( false === strpos( $item_read_source, 'prepare("SELECT * FROM {$items_table} WHERE parent_id IN ({$item_ids_str})' ), 'batch child reads never call wpdb::prepare without a placeholder' );

$GLOBALS['item_read_editor'] = false;
$GLOBALS['item_read_member_access'] = true;
$GLOBALS['item_read_user_id'] = 7;
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->result_queue = array(
    array(),
    array(
        (object) array( 'value' => 'book', 'facet_count' => '2' ),
        (object) array( 'value' => 'video', 'facet_count' => '1' ),
    ),
    array(),
    array( (object) array( 'value' => 'history', 'facet_count' => '2' ) ),
    array(),
    array(
        (object) array( 'value' => 'en', 'facet_count' => '2' ),
        (object) array( 'value' => 'en', 'facet_count' => '1' ),
        (object) array( 'value' => 'EN', 'facet_count' => '1' ),
        (object) array( 'value' => 'english', 'facet_count' => '99' ),
        (object) array( 'value' => ' pt ', 'facet_count' => '99' ),
        (object) array( 'value' => 'und', 'facet_count' => '99' ),
        (object) array( 'value' => 'pl', 'facet_count' => '1' ),
        (object) array( 'value' => 'zh-Hant', 'facet_count' => '2' ),
    ),
    array(),
    array(
        (object) array( 'author_id' => '5', 'author_name' => 'Ada Lovelace', 'facet_count' => '2' ),
        (object) array( 'author_id' => '9', 'author_name' => 'Ben', 'facet_count' => '1' ),
    ),
);
$facets = $service->get_facets( array(
    'type'            => 'book',
    'content_category' => 'history',
    'language'        => 'en',
    'available_in'    => 'de',
    'page'            => 99,
    'per_page'        => 1,
    'order'           => 'ASC',
    'count_total'     => false,
    'search_terms'    => array( 'kept' ),
) );
item_read_sql_assert( ! is_wp_error( $facets ), 'facet aggregates return a structured success payload' );
item_read_sql_assert( array( 'type', 'content_category', 'language', 'author' ) === array_keys( $facets ), 'facet payload exposes exactly the four fixed aggregate families' );
item_read_sql_assert( array( array( 'value' => 'book', 'count' => 2 ), array( 'value' => 'video', 'count' => 1 ) ) === $facets['type'], 'type facets retain positive canonical counts' );
item_read_sql_assert( array( array( 'value' => 'history', 'count' => 2 ) ) === $facets['content_category'], 'category facets retain positive canonical counts' );
item_read_sql_assert( array( array( 'value' => 'en', 'count' => 4 ), array( 'value' => 'pl', 'count' => 1 ), array( 'value' => 'zh-hant', 'count' => 2 ) ) === $facets['language'], 'language sources combine case-insensitive canonical values and omit unsupported aliases' );
item_read_sql_assert( array( array( 'value' => '5', 'name' => 'Ada Lovelace', 'count' => 2 ), array( 'value' => '9', 'name' => 'Ben', 'count' => 1 ) ) === $facets['author'], 'author facets format id, name and count entries' );
$facet_queries = $GLOBALS['wpdb']->prepared_queries;
item_read_sql_assert( 8 === count( $facet_queries ), 'facet discovery performs one bounded authority read and one aggregate per facet' );
foreach ( array( $facet_queries[1], $facet_queries[3], $facet_queries[5], $facet_queries[7] ) as $prepared ) {
    item_read_sql_assert( false === strpos( $prepared['query'], 'OFFSET' ), 'facet aggregates ignore offsets' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 'i.title LIKE' ), 'facet query retains the shared search predicate' );
    item_read_sql_assert( false !== strpos( $prepared['query'], 'AS item_id' ) && false !== strpos( $prepared['query'], 'FROM wp_free_library_items i' ), 'facet aggregates build a valid derived candidate FROM clause' );
}
foreach ( array( $facet_queries[1], $facet_queries[3], $facet_queries[5] ) as $prepared ) {
    item_read_sql_assert( false === strpos( $prepared['query'], 'LIMIT' ), 'taxonomy and language facet aggregates ignore pagination' );
}
$type_facet_args = array_map( 'strval', $facet_queries[1]['args'] );
$category_facet_args = array_map( 'strval', $facet_queries[3]['args'] );
$language_facet_args = array_map( 'strval', $facet_queries[5]['args'] );
$author_facet_query = $facet_queries[7]['query'];
$author_facet_args = array_map( 'strval', $facet_queries[7]['args'] );
item_read_sql_assert( ! in_array( 'book', $type_facet_args, true ) && in_array( 'history', $type_facet_args, true ), 'type facet removes its own selection while retaining the category selection' );
item_read_sql_assert( in_array( 'book', $category_facet_args, true ) && ! in_array( 'history', $category_facet_args, true ), 'category facet removes its own selection while retaining the type selection' );
item_read_sql_assert( ! in_array( 'en', $language_facet_args, true ) && ! in_array( 'de', $language_facet_args, true ) && in_array( 'book', $language_facet_args, true ) && in_array( 'history', $language_facet_args, true ), 'language facet removes both language selection aliases while retaining other selections' );
item_read_sql_assert( false !== strpos( $facet_queries[1]['query'], 'COUNT(DISTINCT candidates.item_id)' ), 'taxonomy facets count distinct policy-filtered item IDs in SQL' );
item_read_sql_assert( false !== strpos( $author_facet_query, 'COUNT(DISTINCT candidates.item_id)' ) && false !== strpos( $author_facet_query, 'wp_free_library_item_author_relationships iar' ) && false !== strpos( $author_facet_query, 'wp_free_library_authors a' ), 'author facet counts distinct works through author credits in SQL' );
item_read_sql_assert( false !== strpos( $author_facet_query, 'ORDER BY facet_count DESC, a.name ASC, a.id ASC' ) && false !== strpos( $author_facet_query, 'LIMIT %d' ) && '12' === end( $author_facet_args ), 'author facet orders by count, name and ID in SQL and keeps twelve' );
$language_facet_query = $facet_queries[5]['query'];
item_read_sql_assert( false !== strpos( $language_facet_query, 'GROUP BY LOWER(language_code)' ), 'case-equivalent declarations group before distinct-item counting' );
item_read_sql_assert( false === strpos( $language_facet_query, 'item_localizations' ) && false === strpos( $language_facet_query, 'published_revision' ), 'actual-language facets never count catalogue-localization overlays' );
item_read_sql_assert( false !== strpos( $language_facet_query, "IF(JSON_VALID(i.extra_data), i.extra_data, '{}')" ), 'language facet parsing guards malformed item JSON before extraction' );
item_read_sql_assert( false !== strpos( $language_facet_query, 'JSON_CONTAINS_PATH(candidates.safe_extra_data' ) && false !== strpos( $language_facet_query, 'WHERE JSON_CONTAINS_PATH(candidates.safe_extra_data' ), 'language facets expose only the legacy fallback branch for absent bibliography-language keys' );
item_read_sql_assert( false !== strpos( $language_facet_query, "JSON_TYPE(JSON_EXTRACT(candidates.safe_extra_data, '$.bibliography_language_codes')) = 'ARRAY'" ) && false !== strpos( $language_facet_query, 'JSON_LENGTH(JSON_EXTRACT(candidates.safe_extra_data' ), 'language facet arrays are type-checked and bounded to the bibliography contract limit' );
item_read_sql_assert( false !== strpos( $language_facet_query, "JSON_TYPE(JSON_EXTRACT(candidates.safe_extra_data, CONCAT('$.bibliography_language_codes['" ) && false !== strpos( $language_facet_query, ")) = 'STRING'" ), 'language facets expand only string values from indexed bibliography-language members' );
item_read_sql_assert( 19 === substr_count( $language_facet_query, 'UNION ALL SELECT ' ), 'language facets use exactly twenty finite JSON index candidates' );
item_read_sql_assert( false !== strpos( $language_facet_query, 'COUNT(DISTINCT item_id)' ), 'language facets retain distinct per-item counts across sources' );
item_read_sql_assert( false !== strpos( $language_facet_query, "JSON_EXTRACT(IF(JSON_VALID(versions.source_metadata), versions.source_metadata, '{}'), '$.pdf_replacement.replaced_by')" ), 'language facets exclude versions carrying the existing PDF-replacement superseded marker' );
item_read_sql_assert( false !== strpos( $language_facet_query, "versions.readiness_status = 'ready'" ) && false !== strpos( $language_facet_query, "LOWER(TRIM(versions.source_value)) NOT IN ('','0','null','undefined')" ), 'language facets include only ready versions with a non-sentinel source value' );
item_read_sql_assert( false === strpos( $language_facet_query, 'version_role' ), 'language availability preserves media and subtitle roles without a new role restriction' );
item_read_sql_assert( substr_count( $language_facet_query, '%s' ) + substr_count( $language_facet_query, '%d' ) === count( $facet_queries[5]['args'] ), 'language source branch duplication retains exact prepared parameter ordering' );

// The shared marker read bounds the per-facet authority projection.
$GLOBALS['item_read_editor']       = false;
$GLOBALS['item_read_marker_kinds'] = array();
$GLOBALS['wpdb']                   = new Item_Read_SQL_Test_DB();
$service->get_facets( array() );
$marker_skipped_queries = array_values( array_filter( $GLOBALS['wpdb']->prepared_queries, static function( $prepared ) {
	return 0 === strpos( (string) $prepared['query'], 'SELECT DISTINCT i.id, i.lms_mode, i.extra_data' );
} ) );
item_read_sql_assert( array() === $marker_skipped_queries, 'no marker rows anywhere means no per-facet authority scan' );

$GLOBALS['item_read_marker_kinds'] = array( 21 => 'standalone', 22 => 'owned' );
$GLOBALS['wpdb']                   = new Item_Read_SQL_Test_DB();
$service->get_facets( array() );
$marker_queries = array_values( array_filter( $GLOBALS['wpdb']->prepared_queries, static function( $prepared ) {
	return 0 === strpos( (string) $prepared['query'], 'SELECT DISTINCT i.id, i.lms_mode, i.extra_data' );
} ) );
item_read_sql_assert( 4 === count( $marker_queries ), 'each facet keeps its own bounded authority projection' );
foreach ( $marker_queries as $prepared ) {
	item_read_sql_assert( false !== strpos( $prepared['query'], 'i.id IN (%d,%d)' ) && in_array( 21, $prepared['args'], true ) && in_array( 22, $prepared['args'], true ), 'the marker projection binds only the cached marker IDs' );
}
$GLOBALS['item_read_marker_kinds'] = null;

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->result_queue = array(
    array(),
    array( (object) array( 'author_id' => '5', 'author_name' => 'A_B% Author', 'facet_count' => '3' ) ),
);
$author_search_facets = $service->get_facets( array( 'author_search' => '  A%_  ', 'type' => 'book' ) );
item_read_sql_assert(
    array(
        'type'             => array(),
        'content_category' => array(),
        'language'         => array(),
        'author'           => array( array( 'value' => '5', 'name' => 'A_B% Author', 'count' => 3 ) ),
    ) === $author_search_facets,
    'author search computes only the author facet and leaves the other families empty'
);
$author_search_queries = $GLOBALS['wpdb']->prepared_queries;
item_read_sql_assert( 2 === count( $author_search_queries ), 'author search performs one authority projection and one bounded author aggregate' );
$author_search_sql = $author_search_queries[1]['query'];
item_read_sql_assert(
    false !== strpos( $author_search_sql, "a.name LIKE %s ESCAPE '!'" )
    && false !== strpos( $author_search_sql, "aa.alias_name LIKE %s ESCAPE '!'" )
    && false !== strpos( $author_search_sql, 'LIMIT %d' )
    && in_array( 'book', $author_search_queries[1]['args'], true ),
    'author search matches name or alias with escaped LIKE while retaining the present filters'
);
item_read_sql_assert(
    2 === count( array_keys( $author_search_queries[1]['args'], '%A!%!_%', true ) ) && '50' === (string) end( $author_search_queries[1]['args'] ),
    'author search escapes percent and underscore and caps the result at fifty in SQL'
);

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$author_search_too_long = $service->get_facets( array( 'author_search' => str_repeat( 'a', 101 ) ) );
item_read_sql_assert( is_wp_error( $author_search_too_long ) && 400 === ( $author_search_too_long->get_error_data()['status'] ?? 0 ), 'author search longer than 100 characters is refused with 400 before any read' );
item_read_sql_assert( array() === $GLOBALS['wpdb']->prepared_queries, 'a refused author search performs no database query' );

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->result_queue = array_fill( 0, 8, array() );
$blank_author_search = $service->get_facets( array( 'author_search' => '   ' ) );
item_read_sql_assert(
    is_array( $blank_author_search ) && array( 'type', 'content_category', 'language', 'author' ) === array_keys( $blank_author_search ) && 8 === count( $GLOBALS['wpdb']->prepared_queries ),
    'a blank author search is treated as not given and computes every facet'
);

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->result_queue = array( array(), array() );
$hundred_author_search = $service->get_facets( array( 'author_search' => '  ' . str_repeat( 'a', 100 ) . '  ' ) );
item_read_sql_assert( is_array( $hundred_author_search ) && 2 === count( $GLOBALS['wpdb']->prepared_queries ), 'author search trims surrounding space before the 100 character limit' );

foreach ( array( 'available_in', 'language' ) as $language_filter_key ) {
	$GLOBALS['item_read_variant_player_reads'] = 0;

    $GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
    $service->get_items( array( $language_filter_key => 'PT', 'count_total' => true ) );
	item_read_sql_assert( 1 === $GLOBALS['item_read_variant_player_reads'], "{$language_filter_key} observes variant readiness once per enabled filtered operation" );
    $language_filter_prepares = array_values( array_filter(
        $GLOBALS['wpdb']->prepared_queries,
        static function ( $prepared ) {
            return false !== strpos( $prepared['query'], 'JSON_CONTAINS_PATH(IF(JSON_VALID(i.extra_data)' );
        }
    ) );
    item_read_sql_assert( 3 === count( $language_filter_prepares ), "{$language_filter_key} prepares the same actual-language policy for projection, main, and count reads" );
    foreach ( $language_filter_prepares as $prepared ) {
        $query = $prepared['query'];
        item_read_sql_assert( false === strpos( $query, 'item_localizations' ) && false === strpos( $query, 'published_revision' ), "{$language_filter_key} excludes translated catalogue overlays" );
        item_read_sql_assert( false !== strpos( $query, "IF(JSON_VALID(i.extra_data), i.extra_data, '{}')" ), "{$language_filter_key} safely guards invalid JSON before extraction" );
        item_read_sql_assert( false !== strpos( $query, "JSON_TYPE(JSON_EXTRACT(IF(JSON_VALID(i.extra_data), i.extra_data, '{}'), '$.bibliography_language_codes')) = 'ARRAY'" ) && false !== strpos( $query, 'JSON_LENGTH(JSON_EXTRACT(IF(JSON_VALID(i.extra_data)' ), "{$language_filter_key} requires a bounded bibliography-language array when the key is present" );
        item_read_sql_assert( false !== strpos( $query, 'BINARY LOWER(JSON_UNQUOTE(JSON_EXTRACT(' ) && false !== strpos( $query, '= BINARY %s' ) && false !== strpos( $query, "= 'STRING'" ), "{$language_filter_key} parameterizes membership in declared source languages" );
        item_read_sql_assert( false !== strpos( $query, "JSON_CONTAINS_PATH(IF(JSON_VALID(i.extra_data), i.extra_data, '{}'), 'one', '$.bibliography_language_codes') = 0 AND i.language_code = %s" ), "{$language_filter_key} uses the legacy language column only when the key is absent" );
        item_read_sql_assert( false !== strpos( $query, 'wp_free_library_item_versions iv' ) && false !== strpos( $query, "iv.readiness_status = 'ready'" ), "{$language_filter_key} retains ready media and subtitle resource discovery" );
        item_read_sql_assert( false !== strpos( $query, "LOWER(TRIM(iv.source_value)) NOT IN ('','0','null','undefined')" ) && false !== strpos( $query, "'$.pdf_replacement.replaced_by'" ), "{$language_filter_key} excludes blank, sentinel, and superseded resource versions" );
        item_read_sql_assert( false === strpos( $query, 'version_role' ), "{$language_filter_key} leaves media/subtitle role coverage intact" );
        $language_value_positions = array_keys( array_filter( $prepared['args'], static function ( $argument ) {
            return 'pt' === $argument;
        } ) );
        item_read_sql_assert( 3 === count( $language_value_positions ), "{$language_filter_key} prepares one code for metadata, legacy fallback, and ready versions" );
        item_read_sql_assert( array( 'pt', 'pt', 'pt' ) === array_slice( $prepared['args'], $language_value_positions[0], 3 ), "{$language_filter_key} preserves source, fallback, and version parameter order" );
        item_read_sql_assert( substr_count( $query, '%s' ) + substr_count( $query, '%d' ) === count( $prepared['args'] ), "{$language_filter_key} keeps every language-filter placeholder prepared" );
    }
}

$GLOBALS['item_read_variant_player_enabled'] = false;
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();

$GLOBALS['item_read_variant_player_reads'] = 0;
$service->get_items( array( 'available_in' => 'PT', 'count_total' => true ) );
item_read_sql_assert( 1 === $GLOBALS['item_read_variant_player_reads'], 'available_in observes variant readiness once per disabled filtered operation' );
$variant_disabled_prepares = array_values( array_filter(
    $GLOBALS['wpdb']->prepared_queries,
    static function ( $prepared ) {
        return false !== strpos( $prepared['query'], 'JSON_CONTAINS_PATH(IF(JSON_VALID(i.extra_data)' );
    }
) );
item_read_sql_assert( 3 === count( $variant_disabled_prepares ), 'source-language filtering remains available when variant discovery is disabled' );
foreach ( $variant_disabled_prepares as $prepared ) {
    item_read_sql_assert( false === strpos( $prepared['query'], 'item_versions' ), 'the variant readiness source obeys its existing feature gate' );
    $language_value_positions = array_keys( array_filter( $prepared['args'], static function ( $argument ) {
        return 'pt' === $argument;
    } ) );
    item_read_sql_assert( 2 === count( $language_value_positions ), 'disabled variant discovery prepares only metadata and legacy source codes' );
    item_read_sql_assert( substr_count( $prepared['query'], '%s' ) + substr_count( $prepared['query'], '%d' ) === count( $prepared['args'] ), 'disabled variant discovery retains complete placeholder preparation' );
}
$variant_disabled_queries = $GLOBALS['wpdb']->prepared_queries;
// Reuse the same finite driver for the opposite language alias.
$GLOBALS['wpdb']->prepared_queries         = array();
$GLOBALS['item_read_variant_player_reads'] = 0;
$service->get_items(
	array(
		'language'    => 'PT',
		'count_total' => true,
	)
);
item_read_sql_assert( 1 === $GLOBALS['item_read_variant_player_reads'] && $variant_disabled_queries === $GLOBALS['wpdb']->prepared_queries, 'disabled language alias observes one fresh variant decision with identical prepared SQL and bindings' );
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$service->get_facets( array() );
item_read_sql_assert( 8 === count( $GLOBALS['wpdb']->prepared_queries ), 'disabled variant discovery still computes each bounded facet' );
item_read_sql_assert( false === strpos( $GLOBALS['wpdb']->prepared_queries[5]['query'], 'item_versions' ), 'language facets omit version sources when variant discovery is disabled' );
$GLOBALS['item_read_variant_player_enabled'] = true;

for ( $failure_index = 0; $failure_index < 8; $failure_index++ ) {
    $GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
    $failure_queue = array_fill( 0, 8, array() );
    $failure_queue[ $failure_index ] = false;
    $GLOBALS['wpdb']->result_queue = $failure_queue;
    $failed_facets = $service->get_facets( array() );
    item_read_sql_assert( is_wp_error( $failed_facets ) && 'facets_unavailable' === $failed_facets->get_error_code(), "facet database failure at read {$failure_index} returns facets_unavailable" );
    item_read_sql_assert( 503 === ( $failed_facets->get_error_data()['status'] ?? 0 ), "facet database failure at read {$failure_index} is unavailable, never an empty success" );
    item_read_sql_assert( $failure_index + 1 === count( $GLOBALS['wpdb']->result_queries ), "facet failure at read {$failure_index} stops at the failed sequential read" );
}

// Collection credentials remain scoped under members-only global settings.
$GLOBALS['item_read_editor'] = false;
$GLOBALS['item_read_user_id'] = 0;
$GLOBALS['item_read_member_access'] = false;
$GLOBALS['item_read_groups'] = [];
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->collection_token_result = 'collection-secret';
$service->get_items( [ 'include' => [501], 'collection_id' => 11, 'collection_share_token' => 'collection-secret' ] );
$token_queries = array_values( array_filter( $GLOBALS['wpdb']->prepared_queries, static function ( $prepared ) {
    return str_contains( $prepared['query'], 'cr_token.collection_id = %d' );
} ) );
item_read_sql_assert( 3 === count( $token_queries ), 'an anonymous private collection scopes projection, item and count reads' );
foreach ( $token_queries as $prepared ) {
    item_read_sql_assert( 2 === substr_count( $prepared['query'], 'cr_token.collection_id = %d' ), 'members-only access admits only the same verified direct-membership predicate' );
    item_read_sql_assert( substr_count( $prepared['query'], '%d' ) + substr_count( $prepared['query'], '%s' ) === count( $prepared['args'] ), 'repeated collection predicates keep all SQL placeholders matched' );
    item_read_sql_assert( str_contains( $prepared['query'], 'ctok.author_id = i.author_id' ) && str_contains( $prepared['query'], 'ctok.bp_group_id = 0' ), 'collection discovery cannot inherit foreign ownership or group authority' );
}
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->collection_token_result = 'collection-secret';
$service->get_items( [ 'include' => [501], 'collection_id' => 11, 'collection_share_token' => 'COLLECTION-SECRET' ] );
foreach ( $GLOBALS['wpdb']->prepared_queries as $prepared ) {
    item_read_sql_assert( ! str_contains( $prepared['query'], 'cr_token.collection_id = %d' ), 'case-insensitive storage cannot turn a mismatched bearer into a collection grant' );
}
item_read_sql_assert( [] === $GLOBALS['wpdb']->column_queries, 'neither successful nor mismatched collection links traverse descendants' );

// Shared-collection item lists are explicit selections, not public discovery:
// a nonempty include skips only the catalogue-only type join while all
// visibility, publication, and LMS authority checks are retained.
$GLOBALS['item_read_user_id'] = 0;
$GLOBALS['item_read_member_access'] = false;
$GLOBALS['item_read_groups'] = [];
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->collection_token_result = 'collection-secret';
$GLOBALS['wpdb']->descendant_children = [ 11 => [ 12 ], 12 => [] ];
$service->get_items( [ 'include' => [ 501, 502 ], 'collection_id' => 11, 'collection_share_token' => 'collection-secret' ] );
$explicit_prepares = array_values( array_filter(
    $GLOBALS['wpdb']->prepared_queries,
    static function ( $prepared ) {
        return false !== strpos( $prepared['query'], 'cr_token.collection_id = %d' );
    }
) );
item_read_sql_assert( 3 === count( $explicit_prepares ), 'explicit shared-collection include scopes projection, main, and count reads' );
foreach ( $explicit_prepares as $prepared ) {
    item_read_sql_assert( false === strpos( $prepared['query'], 't_catalogue_type' ), 'explicit include skips only the catalogue-only type join' );
    item_read_sql_assert( false !== strpos( $prepared['query'], "i.status = 'publish'" ), 'explicit include retains the publication predicate' );
    item_read_sql_assert( false !== strpos( $prepared['query'], "i.visibility = 'public'" ), 'explicit include retains the visibility predicate' );
    item_read_sql_assert( false === strpos( $prepared['query'], 'collection-secret' ), 'explicit include never interpolates the collection bearer' );
}
$explicit_lms_scans = array_values( array_filter(
    $GLOBALS['wpdb']->result_queries,
    static function ( $query ) {
        return false !== strpos( $query, 'lms_course_id' );
    }
) );
item_read_sql_assert( 1 <= count( $explicit_lms_scans ), 'explicit include retains the LMS authority projection scan' );

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$service->get_items( [] );
$normal_prepares = array_values( array_filter(
    $GLOBALS['wpdb']->prepared_queries,
    static function ( $prepared ) {
        return false !== strpos( $prepared['query'], 'FROM wp_free_library_items i' );
    }
) );
item_read_sql_assert( 1 <= count( $normal_prepares ), 'normal discovery executes catalogue reads' );
$normal_type_joins = array_values( array_filter(
    $normal_prepares,
    static function ( $prepared ) {
        return false !== strpos( $prepared['query'], "t_catalogue_type.taxonomy = 'type' AND t_catalogue_type.show_in_catalogue = 1" );
    }
) );
item_read_sql_assert( $normal_prepares === $normal_type_joins, 'normal discovery retains the catalogue-only type predicate on every catalogue read' );

$parsed_search = Free_Library_Search_Query::parse( 'history "free library" -private -"in progress"' );
item_read_sql_assert( ! is_wp_error( $parsed_search ), 'the opt-in parser accepts keywords, quoted phrases, and exclusions' );
item_read_sql_assert( array( 'history' ) === $parsed_search['search_terms'], 'unquoted input becomes a positive keyword' );
item_read_sql_assert( array( 'free library' ) === $parsed_search['search_exact'], 'quoted input remains a single phrase fragment' );
item_read_sql_assert( array( 'private', 'in progress' ) === $parsed_search['search_exclude'], 'negative keywords and phrases become exclusions' );
item_read_sql_assert( 'history free library' === $parsed_search['search_rank_term'], 'ranking receives normalized positive text only' );
$escaped_phrase = Free_Library_Search_Query::parse( '"say \\"hello\\" and \\\\ slash"' );
item_read_sql_assert( ! is_wp_error( $escaped_phrase ) && array( 'say "hello" and \\ slash' ) === $escaped_phrase['search_exact'], 'double-quoted phrases recognize escaped quote and backslash characters' );
$deduplicated_search = Free_Library_Search_Query::parse( 'Book book "BOOK"' );
item_read_sql_assert( ! is_wp_error( $deduplicated_search ) && array() === $deduplicated_search['search_terms'] && array( 'BOOK' ) === $deduplicated_search['search_exact'], 'case-equivalent keyword and quoted phrase deduplicate with the exact phrase preferred' );
$promoted_search = Free_Library_Search_Query::parse( 'alpha beta "alpha" gamma "gamma"' );
item_read_sql_assert(
	array(
		'search_terms'     => array( 'beta' ),
		'search_exact'     => array( 'alpha', 'gamma' ),
		'search_exclude'   => array(),
		'search_rank_term' => 'alpha beta gamma',
	) === $promoted_search,
	'phrase promotions retain unrelated terms and remove the actual appended term after sparse indexes'
);
$one_character_search = Free_Library_Search_Query::parse( 'A 中' );
item_read_sql_assert( ! is_wp_error( $one_character_search ) && array( 'A', '中' ) === $one_character_search['search_terms'], 'one-character Latin and CJK fragments remain searchable' );

$pasted_title = Free_Library_Search_Query::parse( 'one two three four five six seven eight nine "ten eleven" twelve thirteen -not "ten eleven" Twelve' );
item_read_sql_assert(
	array(
		'search_terms'     => array( 'one', 'two', 'three', 'four', 'five', 'six', 'seven', 'eight', 'nine' ),
		'search_exact'     => array( 'ten eleven' ),
		'search_exclude'   => array( 'not' ),
		'search_rank_term' => 'one two three four five six seven eight nine ten eleven twelve thirteen Twelve',
	) === $pasted_title,
	'a pasted title is searched by its first ten fragments and ranked by all of it'
);

$long_title = str_repeat( 'sentence ', 21 ) . 'whole-words-only and more';
foreach (
	array(
		// What is pasted => words, phrases, what the order of the results goes by.
		'Focusing - A Guide'         => array( array( 'Focusing', 'A', 'Guide' ), array(), 'Focusing - A Guide' ),
		'guide -'                    => array( array( 'guide' ), array(), 'guide' ),
		'-'                          => array( array(), array(), '' ),
		'"Focusing": A Guide'        => array( array( 'A', 'Guide' ), array( 'Focusing' ), 'Focusing A Guide' ),
		'"Self"-organisation'        => array( array( 'organisation' ), array( 'Self' ), 'Self organisation' ),
		'The 5" disk'                => array( array( 'The', '5"', 'disk' ), array(), 'The 5" disk' ),
		'("Felt sense") again'       => array( array( '("Felt', 'sense")', 'again' ), array(), '("Felt sense") again' ),
		'unmatched "phrase of words' => array( array( 'unmatched', 'phrase', 'of', 'words' ), array(), 'unmatched phrase of words' ),
		'C-- - C#'                   => array( array( 'C--', 'C#' ), array(), 'C-- - C#' ),
		'- C--'                      => array( array( 'C--' ), array(), 'C--' ),
		'a " b'                      => array( array( 'a', 'b' ), array(), 'a b' ),
		'guide " -'                  => array( array( 'guide' ), array(), 'guide' ),
		'still typing "'             => array( array( 'still', 'typing' ), array(), 'still typing' ),
		$long_title                  => array( array( 'sentence' ), array(), 'sentence' ),
		'中 ' . str_repeat( '文', 199 ) => array( array( '中' ), array(), '中' ),
	) as $pasted => list( $words, $phrases, $rank )
) {
	item_read_sql_assert(
		array(
			'search_terms'     => $words,
			'search_exact'     => $phrases,
			'search_exclude'   => array(),
			'search_rank_term' => $rank,
		) === Free_Library_Search_Query::parse( $pasted ),
		"a dash, a quotation mark or the length of a pasted title is no reason to refuse it: {$pasted}"
	);
}

$half_typed = Free_Library_Search_Query::parse( 'needle -"in progress' );
item_read_sql_assert( array( array( 'needle', 'progress' ), array( 'in' ) ) === array( $half_typed['search_terms'], $half_typed['search_exclude'] ), 'an exclusion stays one while its phrase is still open' );

$invalid_search_inputs = array(
    str_repeat( 'x', 201 ),
    str_repeat( '"a"', 68 ) . '"needle"',
    'positive ' . implode( ' ', array_map( static function( $index ) { return '-skip' . $index; }, range( 1, 6 ) ) ),
    str_repeat( 'x', 65 ),
    '-excluded',
    '-"excluded',
);
foreach ( $invalid_search_inputs as $invalid_search_input ) {
    $invalid_search = Free_Library_Search_Query::parse( $invalid_search_input );
    item_read_sql_assert( is_wp_error( $invalid_search ), 'invalid parser limits and exclusion-only queries return a validation error' );
    item_read_sql_assert( 400 === ( $invalid_search->get_error_data()['status'] ?? 0 ), 'parser validation failures carry HTTP 400 status' );
}
$duplicates_before_limits = Free_Library_Search_Query::parse( implode( ' ', array_fill( 0, 11, 'duplicate' ) ) );
item_read_sql_assert( ! is_wp_error( $duplicates_before_limits ) && array( 'duplicate' ) === $duplicates_before_limits['search_terms'], 'duplicate fragments are removed before the positive-fragment limit is applied' );

$bootstrap_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/free-library.php' );
$query_parser_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-search-query.php' );
$item_read_source = (string) file_get_contents( dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php' );
$schema_probe_calls = preg_match_all( '/free_library_schema_column_exists\(/', $item_read_source, $schema_probe_matches );
item_read_sql_assert( false === strpos( $item_read_source, 'SHOW COLUMNS' ) && $schema_probe_calls >= 5, 'every item-read schema probe goes through the request-memoised helper' );
$query_parser_include = strpos( $bootstrap_source, "includes/core/class-free-library-search-query.php" );
$network_provider_hook = preg_match( "/\\badd_action\\s*\\(\\s*'plugins_loaded'\\s*,\\s*static\\s+function\\s*\\(/", $bootstrap_source, $network_provider_matches, PREG_OFFSET_CAPTURE ) ? $network_provider_matches[0][1] : false;
item_read_sql_assert( false !== $query_parser_include && false !== $network_provider_hook && $query_parser_include < $network_provider_hook, 'Library bootstrap loads the neutral parser before the optional Network-provider hook' );
item_read_sql_assert( false === strpos( $query_parser_source, 'IARF' ), 'the neutral parser names no Network organisation or runtime dependency' );

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$invalid_list = $service->get_items( array( 'search_mode' => 'terms', 'search' => str_repeat( 'q', 201 ) ) );
item_read_sql_assert( is_wp_error( $invalid_list ) && 400 === ( $invalid_list->get_error_data()['status'] ?? 0 ), 'list reads return HTTP 400 for an invalid raw term query' );
item_read_sql_assert( array() === $GLOBALS['wpdb']->result_queries, 'invalid list terms are rejected before any catalogue SQL runs' );
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$invalid_facets = $service->get_facets( array( 'search_mode' => 'terms', 'search' => '-only-exclusion' ) );
item_read_sql_assert( is_wp_error( $invalid_facets ) && 400 === ( $invalid_facets->get_error_data()['status'] ?? 0 ), 'facet reads use the same parser and return HTTP 400 for exclusion-only queries' );
item_read_sql_assert( array() === $GLOBALS['wpdb']->result_queries, 'invalid facet terms are rejected before any aggregate SQL runs' );

$GLOBALS['item_read_editor'] = true;
foreach ( array( 'title', 'description', 'author', 'all' ) as $search_field ) {
    $GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
    $service->get_items( array(
        'search_terms'  => array( 'needle', 'second' ),
        'search_exclude'=> array( 'blocked' ),
        'search_in'     => $search_field,
        'count_total'   => false,
    ) );
    $field_queries = $GLOBALS['wpdb']->prepared_queries;
    item_read_sql_assert( 1 === count( $field_queries ), "{$search_field} search uses one bounded item read" );
    foreach ( $field_queries as $prepared ) {
        $query = $prepared['query'];
        item_read_sql_assert( substr_count( $query, '%s' ) + substr_count( $query, '%d' ) === count( $prepared['args'] ), "{$search_field} search keeps prepared placeholders aligned" );
        item_read_sql_assert( false !== strpos( $query, 'LIKE %s' ) && false !== strpos( $query, 'NOT LIKE %s' ), "{$search_field} positive and exclusion fragments both use escaped LIKE predicates" );
        item_read_sql_assert( false !== strpos( $query, 'AND (' ), "{$search_field} search requires every positive fragment to match" );
        if ( 'title' === $search_field ) {
            item_read_sql_assert( false !== strpos( $query, 'i.title LIKE %s' ) && false === strpos( $query, 'i.item_author' ) && false === strpos( $query, 't_search' ), 'title search is limited to the title field' );
        } elseif ( 'description' === $search_field ) {
            item_read_sql_assert( false !== strpos( $query, 'i.description' ) && false === strpos( $query, 'i.title LIKE' ) && false === strpos( $query, 'i.item_author' ) && false === strpos( $query, 't_search' ), 'description search is limited to the description field' );
        } elseif ( 'author' === $search_field ) {
            item_read_sql_assert( false !== strpos( $query, 'i.item_author' ) && false !== strpos( $query, 'iar_search' ) && false === strpos( $query, 'i.title LIKE' ) && false === strpos( $query, 't_search' ), 'author search combines legacy and canonical authors only' );
            item_read_sql_assert( false !== strpos( $query, 'NOT EXISTS' ), 'author exclusions use NOT EXISTS over the same selected author fields' );
        } else {
            item_read_sql_assert( false !== strpos( $query, 'i.title LIKE' ) && false !== strpos( $query, 'i.description' ) && false !== strpos( $query, 'i.item_author' ) && false !== strpos( $query, 'i.tags' ) && false !== strpos( $query, 'iar_search' ) && false !== strpos( $query, 't_search' ), 'all-fields search includes title, description, legacy and canonical authors, tags, and taxonomy' );
            item_read_sql_assert( false !== strpos( $query, 'i.identifier_1' ) && false !== strpos( $query, 'i.identifier_2' ) && false !== strpos( $query, 'i.publisher' ) && false !== strpos( $query, 'i.container_title' ) && false !== strpos( $query, 'i.part_detail_1' ) && false !== strpos( $query, 'i.part_detail_2' ) && false !== strpos( $query, 'i.extent' ), 'all-fields search includes the stored identifiers, publisher, container, part details and extent' );
            item_read_sql_assert( false !== strpos( $query, 'NOT EXISTS' ), 'all-fields exclusions negate canonical author and taxonomy matches' );
        }
    }
}
// The clause over the credited people is run, to see which names find an item.
$people = new PDO( 'sqlite::memory:' );
$people->exec( 'CREATE TABLE wp_free_library_authors (id, name); CREATE TABLE wp_free_library_item_author_relationships (item_id, author_id, display_name); CREATE TABLE wp_free_library_author_aliases (author_id, alias_name)' );
$people->exec( "INSERT INTO wp_free_library_authors VALUES (5, 'J. Elm Carter'); INSERT INTO wp_free_library_item_author_relationships VALUES (1, 5, 'J. E. C.'); INSERT INTO wp_free_library_author_aliases VALUES (5, 'Josiah Carter')" );
foreach ( array( 'J. E. C.' => true, 'Elm' => true, 'Josiah' => true, 'Martineau' => false ) as $term => $finds ) {
    foreach ( array( 'search_terms', 'search_exclude' ) as $direction ) {
        $GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
        $service->get_items( array( 'search_terms' => array( 'x' ), $direction => array( $term ), 'search_in' => 'author', 'count_total' => false ) );
        $query = $GLOBALS['wpdb']->prepared_queries[0]['query'];
        $start = strpos( $query, ( 'search_exclude' === $direction ? 'NOT ' : '' ) . 'EXISTS (SELECT 1 FROM wp_free_library_item_author_relationships iar_search' );
        item_read_sql_assert( false !== $start, 'author search asks about the credited people' );
        $depth = 0;
        $end   = strpos( $query, '(', $start );
        do {
            $depth += '(' === $query[ $end ] ? 1 : ( ')' === $query[ $end ] ? -1 : 0 );
            ++$end;
        } while ( $depth > 0 );
        $clause = str_replace( '%s', $people->quote( '%' . $term . '%' ), substr( $query, $start, $end - $start ) );
        $kept   = (bool) $people->query( 'SELECT 1 FROM (SELECT 1 AS id) i WHERE ' . $clause )->fetchColumn();
        item_read_sql_assert( ( 'search_exclude' === $direction ? ! $finds : $finds ) === $kept, "{$direction} of the name {$term}: printed name, own name and alias count" );
    }
}

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$service->get_items( array( 'search_terms' => array( 'needle' ), 'count_total' => false ) );
item_read_sql_assert( false !== strpos( $GLOBALS['wpdb']->prepared_queries[0]['query'], 't_search' ) && false !== strpos( $GLOBALS['wpdb']->prepared_queries[0]['query'], 'iar_search' ), 'existing structured adapter terms default to all searchable fields' );
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$service->get_items( array( 'search' => 'legacy raw query', 'count_total' => false ) );
$legacy_query = $GLOBALS['wpdb']->prepared_queries[0]['query'];
item_read_sql_assert( false !== strpos( $legacy_query, 'i.title LIKE %s' ) && false !== strpos( $legacy_query, 'i.description LIKE %s' ) && false !== strpos( $legacy_query, 'i.item_author LIKE %s' ), 'mode-absent raw search retains its legacy three-field behavior' );
item_read_sql_assert( false === strpos( $legacy_query, 'i.tags' ) && false === strpos( $legacy_query, 'iar_search' ) && false === strpos( $legacy_query, 't_search' ), 'mode-absent raw search does not opt into new metadata fields' );
item_read_sql_assert( false !== strpos( $legacy_query, 'i.identifier_1 LIKE %s' ) && false !== strpos( $legacy_query, 'i.identifier_2 LIKE %s' ) && false !== strpos( $legacy_query, 'i.publisher LIKE %s' ) && false !== strpos( $legacy_query, 'i.container_title LIKE %s' ) && false !== strpos( $legacy_query, 'i.part_detail_1 LIKE %s' ) && false !== strpos( $legacy_query, 'i.part_detail_2 LIKE %s' ) && false !== strpos( $legacy_query, 'i.extent LIKE %s' ), 'mode-absent raw all-fields search covers the stored bibliographic columns' );

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$facets_with_terms = $service->get_facets( array( 'search_mode' => 'terms', 'search' => 'library -excluded', 'search_in' => 'author' ) );
item_read_sql_assert( ! is_wp_error( $facets_with_terms ), 'valid terms-mode facet requests pass through the shared parser' );
$term_facet_queries = array_values( array_filter( $GLOBALS['wpdb']->prepared_queries, static function( $prepared ) {
    return false !== strpos( $prepared['query'], 'iar_search' );
} ) );
item_read_sql_assert( 4 === count( $term_facet_queries ), 'all facet families use the same parsed author-field predicates' );
foreach ( $term_facet_queries as $prepared ) {
    item_read_sql_assert( false !== strpos( $prepared['query'], 'NOT EXISTS' ) && false === strpos( $prepared['query'], 'i.title LIKE' ) && false === strpos( $prepared['query'], 't_search' ), 'term-mode facets apply exclusions within the selected author fields' );
    item_read_sql_assert( substr_count( $prepared['query'], '%s' ) + substr_count( $prepared['query'], '%d' ) === count( $prepared['args'] ), 'term-mode facet placeholders remain aligned after query parsing' );
}

$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$search_rows = array();
$search_terms_rows = array();
$search_author_rows = array();
for ( $search_id = 1; $search_id <= 100; ++$search_id ) {
    $search_rows[] = (object) array(
        'id' => $search_id,
        'title' => 'Search title ' . $search_id,
        'description' => 'Search description',
        'slug' => 'search-' . $search_id,
        'status' => 'publish',
        'author_id' => 0,
        'visibility' => 'public',
        'access_level' => 'default',
        'item_author' => 'Legacy author',
        'tags' => 'catalogue tag',
        'date_created' => '2026-09-01 00:00:00',
        'date_modified' => '2026-09-02 00:00:00',
        'lms_mode' => 0,
        'extra_data' => '{"internal_payload":"private-json-' . $search_id . '"}',
        'source_type' => 'drive',
        'source_value' => 'drive-private-' . $search_id,
        'source_url' => 'https://storage.invalid/private-' . $search_id,
        'download_url' => 'https://storage.invalid/download-' . $search_id,
        'is_encrypted' => 1,
        'youtube_id' => 'private-youtube-' . $search_id,
        'sharing_token' => 'share-private-' . $search_id,
        'original_filename' => 'private-' . $search_id . '.pdf',
        'thumbnail_path' => '/private/covers/' . $search_id . '.jpg',
        'versions' => array( array( 'source_value' => 'nested-version-source' ) ),
    );
    $search_terms_rows[] = array( 'item_id' => $search_id, 'name' => 'Book', 'slug' => 'book', 'taxonomy' => 'type' );
    $search_author_rows[] = array( 'item_id' => $search_id, 'author_role' => 'author', 'display_name' => 'Canonical Author', 'name' => 'Canonical Author' );
}
$GLOBALS['wpdb']->result_queue = array( $search_rows, $search_terms_rows, $search_author_rows );
$GLOBALS['item_read_thumbnail_calls'] = 0;
$search_projection = $service->get_search_items( array( 'status' => 'publish', 'per_page' => 100 ) );
item_read_sql_assert( ! is_wp_error( $search_projection ) && 100 === count( $search_projection['data'] ), 'search projection returns the bounded 100-item candidate page' );
item_read_sql_assert( 3 === count( $GLOBALS['wpdb']->result_queries ), 'candidate enrichment uses a constant three result reads for item rows, batched terms, and batched authors' );
item_read_sql_assert( 100 === $GLOBALS['item_read_thumbnail_calls'], 'the cover helper can project each candidate using its raw row without full enrichment' );
item_read_sql_assert( 100 === count( $search_projection['_lms_authority']['item_kinds'] ), 'the lean result retains canonical LMS authority item kinds' );
$expected_search_dto_fields = array( 'id', 'title', 'description', 'slug', 'status', 'author_id', 'visibility', 'access_level', 'item_author', 'tags', 'date_created', 'date_modified', 'permalink', 'thumbnail_url', 'thumbnail_image', 'terms', 'authors_full' );
item_read_sql_assert( $expected_search_dto_fields === array_keys( $search_projection['data'][0] ), 'search candidates use only the explicit catalogue metadata allowlist' );
item_read_sql_assert( array( array( 'name' => 'Book', 'slug' => 'book' ) ) === $search_projection['data'][0]['terms']['type'], 'search projection batches and shapes taxonomy metadata' );
item_read_sql_assert( 'Canonical Author' === $search_projection['data'][0]['authors_full'][0]['display_name'], 'search projection batches canonical bibliographic author names' );
$search_projection_json = json_encode( $search_projection['data'] );
foreach ( array( 'drive-private-', 'storage.invalid', 'private-youtube-', 'share-private-', 'private-json-', 'private-' ) as $private_marker ) {
    item_read_sql_assert( false === strpos( $search_projection_json, $private_marker ), 'search candidate DTOs never serialize raw storage, share, filename, or internal payload values' );
}
foreach ( array( 'source_type', 'source_value', 'source_url', 'download_url', 'is_encrypted', 'youtube_id', 'sharing_token', 'extra_data', 'versions', 'assets', 'children', 'references', 'siblings', 'lms_mode' ) as $private_key ) {
    item_read_sql_assert( ! array_key_exists( $private_key, $search_projection['data'][0] ), 'search candidate DTOs never copy raw or internal field ' . $private_key );
}
item_read_sql_assert( false === strpos( implode( "\n", $GLOBALS['wpdb']->result_queries ), 'item_versions' ) && false === strpos( implode( "\n", $GLOBALS['wpdb']->result_queries ), 'item_relations' ), 'search candidate reads do not hydrate versions, references, or children' );

// Raw query rows remain untrusted even when their container is an array.
foreach ( array( array( null ), array( 17 ), array( array( 'id' => 1 ) ), array( $search_rows[0], array( 'id' => 2 ) ) ) as $malformed_search_rows ) {
	$GLOBALS['wpdb']->result_queue = array( $malformed_search_rows, array(), array() );
	$malformed_search              = $service->get_search_items(
		array(
			'status'   => 'publish',
			'per_page' => 100,
		)
	);
	item_read_sql_assert( is_wp_error( $malformed_search ) && 'catalogue_unavailable' === $malformed_search->get_error_code() && 503 === $malformed_search->get_error_data()['status'], 'A malformed candidate row refuses the entire search page with its finite error.' );
	item_read_sql_assert( array( 'status' => 503 ) === $malformed_search->get_error_data(), 'Malformed candidate refusal exposes no partial rows or raw query data.' );
}

$GLOBALS['item_read_editor'] = false;
$GLOBALS['wpdb'] = new Item_Read_SQL_Test_DB();
$GLOBALS['wpdb']->result_failure = true;
$unavailable_search = $service->get_search_items( array( 'status' => 'publish', 'per_page' => 100 ) );
item_read_sql_assert( is_wp_error( $unavailable_search ) && 503 === ( $unavailable_search->get_error_data()['status'] ?? 0 ), 'a failed canonical policy projection is surfaced as an unavailable search error' );
item_read_sql_assert( 1 === count( $GLOBALS['wpdb']->result_queries ), 'failed policy discovery stops before returning candidates' );

echo "Item-read SQL boundary regression passed.\n";
