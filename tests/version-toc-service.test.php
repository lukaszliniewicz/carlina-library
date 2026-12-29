<?php

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
if ( ! defined( 'ARRAY_A' ) ) define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
	private string $code;
	/**
	 * Finite service error message.
	 *
	 * @var string
	 */
	private string $message;
	/**
	 * Finite service response data.
	 *
	 * @var array
	 */
	private array $data;
	public function __construct( string $code, string $message = '', array $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data; }
	public function get_error_code(): string {
		return $this->code; }
	/**
	 * Return the finite error message supplied by the service.
	 *
	 * @return string Error message.
	 */
	public function get_error_message(): string {
		return $this->message; }
	/**
	 * Return only the response data supplied by the service.
	 *
	 * @return array Error data.
	 */
	public function get_error_data(): array {
		return $this->data; }
}

function __( $text, $domain = 'default' ) { return $text; }
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }
function sanitize_key( $value ): string { return strtolower( preg_replace( '/[^a-z0-9_\-]/', '', (string) $value ) ); }
$GLOBALS['deleted_options'] = array();
/**
 * Record a deleted option for the version-owned cleanup assertions.
 *
 * @param string $name Option name.
 * @return bool Always deleted.
 */
function delete_option( $name ) {
	$GLOBALS['deleted_options'][] = (string) $name;
	return true;
}
if ( ! function_exists( 'free_library_contents_format_for_version' ) ) {
	/**
	 * Stand-in for the helper that names the format of contents.
	 *
	 * @param mixed $version Version row.
	 * @return string Reader format.
	 */
	function free_library_contents_format_for_version( $version ) {
		$file_type  = strtolower( trim( (string) ( $version->file_type ?? '' ) ) );
		$extension  = strtolower( pathinfo( (string) ( $version->original_filename ?? '' ), PATHINFO_EXTENSION ) );
		$candidates = array_filter( array( $file_type, $extension ) );
		foreach ( $candidates as $candidate ) {
			if ( in_array( $candidate, array( 'pdf', 'application/pdf' ), true ) ) {
				return 'pdf';
			}
			if ( in_array( $candidate, array( 'epub', 'application/epub+zip', 'application/x-epub+zip' ), true ) ) {
				return 'epub';
			}
		}
		return '';
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-version-toc-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-transaction-state.php';
if ( ! function_exists( 'free_library_request_memo_bucket' ) ) {
	/**
	 * Request-local bucket shared by the schema readiness memo.
	 *
	 * @param string $bucket Stable bucket name.
	 * @return array<string,mixed> Mutable bucket by reference.
	 */
	function &free_library_request_memo_bucket( $bucket ) {
		static $buckets = array();
		if ( ! isset( $buckets[ $bucket ] ) || ! is_array( $buckets[ $bucket ] ) ) {
			$buckets[ $bucket ] = array();
		}
		return $buckets[ $bucket ];
	}
}
if ( ! function_exists( 'free_library_schema_readiness_memo_reset' ) ) {
	/**
	 * Mirror the production reset of request-local schema readiness.
	 *
	 * @return void
	 */
	function free_library_schema_readiness_memo_reset() {
		$columns = &free_library_request_memo_bucket( 'schema_columns' );
		$columns = array();
	}
}

function version_toc_assert( bool $condition, string $message ): void {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

$service = new Free_Library_Version_TOC_Service();
$format_method = new ReflectionMethod( $service, 'version_format' );
version_toc_assert(
	'epub' === $format_method->invoke( $service, (object) array( 'file_type' => 'epub', 'original_filename' => 'book.pdf' ) )
		&& 'pdf' === $format_method->invoke( $service, (object) array( 'file_type' => '', 'original_filename' => 'book.pdf' ) )
		&& 'epub' === $format_method->invoke( $service, (object) array( 'file_type' => 'application/epub+zip', 'original_filename' => '' ) )
		&& '' === $format_method->invoke( $service, (object) array( 'file_type' => 'text/plain', 'original_filename' => 'notes.txt' ) ),
	'A declared version type wins over a conflicting filename, and the extension is only the fallback.'
);
$tree = $service->canonicalize_entries( array(
    array(
        'label' => ' <b>Part</b> &amp; One ',
        'target' => array( 'type' => 'epub', 'href' => 'Text/../Text/chapter.xhtml?mode=read#start' ),
        'children' => array( array( 'label' => 'Page', 'target' => array( 'type' => 'pdf', 'page' => 1, 'page_label' => 'i' ) ) ),
    ),
) );
version_toc_assert( is_array( $tree ) && 2 === count( $tree[0]['children'] ) + 1, 'A nested tree is canonicalized.' );
version_toc_assert( 'Part & One' === $tree[0]['label'], 'Labels become normalized plain text.' );
version_toc_assert( preg_match( '/^toc_[a-f0-9]{24}$/', $tree[0]['id'] ) === 1, 'Missing IDs are deterministic toc identifiers.' );
version_toc_assert( $tree[0]['target']['href'] === 'Text/chapter.xhtml?mode=read#start', 'Safe local EPUB hrefs are normalized while retaining query and fragment.' );

$historical = $service->canonicalize_entries( array( array(
    'id' => 'toc_0123456789abcdef01234567',
    'label' => 'Historical chapter',
    'contributors' => array( array( 'name' => 'Writer', 'role' => 'author' ) ),
    'target' => array( 'type' => 'pdf', 'page' => 12, 'page_label' => 'xii' ),
    'children' => array(),
) ) );
$historical_json = json_encode( $historical, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
version_toc_assert( '[{"id":"toc_0123456789abcdef01234567","label":"Historical chapter","contributors":[{"name":"Writer","role":"author"}],"target":{"type":"pdf","page":12,"page_label":"xii"},"children":[]}]' === $historical_json, 'A historical canonical TOC remains byte-identical and omits absent kind.' );
version_toc_assert( ! array_key_exists( 'kind', $historical[0] ), 'Absent kind is omitted from canonical entries.' );

$invalid_kinds = array( null, '', array(), 'PART', 'chapter' );
foreach ( $invalid_kinds as $invalid_kind ) {
    $invalid_kind_result = $service->canonicalize_entries( array( array( 'label' => 'Invalid kind', 'kind' => $invalid_kind, 'target' => array( 'type' => 'pdf', 'page' => 1 ) ) ) );
    version_toc_assert( is_wp_error( $invalid_kind_result ) && 'toc_kind_invalid' === $invalid_kind_result->get_error_code(), 'Every explicit invalid TOC kind is rejected by the finite kind validation family.' );
}

$marked_tree = $service->canonicalize_entries( array(
    array(
        'label' => 'Part One',
        'kind' => 'part',
        'target' => array( 'type' => 'pdf', 'page' => 1 ),
        'children' => array( array( 'label' => 'Chapter one', 'target' => array( 'type' => 'pdf', 'page' => 2 ) ) ),
    ),
    array(
        'label' => 'Chapter two',
        'target' => array( 'type' => 'pdf', 'page' => 3 ),
        'children' => array( array( 'label' => 'Part Appendix', 'kind' => 'part', 'target' => array( 'type' => 'pdf', 'page' => 4 ) ) ),
    ),
) );
version_toc_assert( is_array( $marked_tree ) && array( 'id', 'label', 'contributors', 'target', 'children', 'kind' ) === array_keys( $marked_tree[0] ) && 'part' === $marked_tree[0]['kind'], 'A valid part marker is appended after the historical canonical keys.' );
version_toc_assert( ! array_key_exists( 'kind', $marked_tree[0]['children'][0] ) && 'part' === $marked_tree[1]['children'][0]['kind'], 'Mixed marked and unmarked nested entries retain explicit markers only.' );
$marked_tree_without_kind = $marked_tree;
unset( $marked_tree_without_kind[0]['kind'], $marked_tree_without_kind[1]['children'][0]['kind'] );
$unmarked_tree = $service->canonicalize_entries( $marked_tree_without_kind );
version_toc_assert( $marked_tree[0]['id'] === $unmarked_tree[0]['id'] && $marked_tree[1]['children'][0]['id'] === $unmarked_tree[1]['children'][0]['id'], 'Part markers do not alter stable entry IDs.' );

$again = $service->canonicalize_entries( array( array( 'label' => 'Part &amp; One', 'target' => array( 'type' => 'epub', 'href' => 'Text/chapter.xhtml?mode=read#start' ) ) ) );
version_toc_assert( $again[0]['id'] === $tree[0]['id'], 'Generated IDs are stable for the same hierarchy path, label, and target.' );

$valid_id = $service->canonicalize_entries( array( array( 'id' => 'toc_0123456789abcdef01234567', 'label' => 'Known', 'target' => array( 'type' => 'pdf', 'page' => 2 ) ) ) );
version_toc_assert( 'toc_0123456789abcdef01234567' === $valid_id[0]['id'], 'Valid supplied IDs are preserved.' );

$invalid_cases = array(
	array(
		array(
			1 => array(
				'label'  => 'Sparse root',
				'target' => array(
					'type' => 'pdf',
					'page' => 1,
				),
			),
		),
		'toc_entries_invalid',
	),
	array(
		array(
			array(
				'label'    => 'Sparse children',
				'target'   => array(
					'type' => 'pdf',
					'page' => 1,
				),
				'children' => array(
					1 => array(),
				),
			),
		),
		'toc_children_invalid',
	),
	array(
		array(
			array(
				'label'        => 'Sparse contributors',
				'target'       => array(
					'type' => 'pdf',
					'page' => 1,
				),
				'contributors' => array(
					1 => array(
						'name' => 'Writer',
						'role' => 'author',
					),
				),
			),
		),
		'toc_contributors_invalid',
	),
	array(
		array(
			(object) array(
				'label'  => 'Native object',
				'target' => array(
					'type' => 'pdf',
					'page' => 1,
				),
			),
		),
		'toc_entry_invalid',
	),
    array( array( array( 'label' => 'No target' ) ), 'toc_target_required' ),
    array( array( array( 'label' => 'Bad', 'target' => array( 'type' => 'epub', 'href' => 'https://evil.invalid/a.xhtml' ) ) ), 'toc_epub_href_unsafe' ),
    array( array( array( 'label' => 'Bad', 'target' => array( 'type' => 'epub', 'href' => '../..' ) ) ), 'toc_epub_href_unsafe' ),
    array( array( array( 'label' => 'Bad', 'target' => array( 'type' => 'pdf', 'page' => 0 ) ) ), 'toc_target_invalid' ),
    array( array( array( 'label' => 'Bad', 'target' => array( 'type' => 'pdf', 'page' => 1 ), 'unexpected' => true ) ), 'toc_unknown_field' ),
    array( array( array( 'label' => 'First', 'id' => 'toc_0123456789abcdef01234567', 'target' => array( 'type' => 'pdf', 'page' => 1 ) ), array( 'label' => 'Second', 'id' => 'toc_0123456789abcdef01234567', 'target' => array( 'type' => 'pdf', 'page' => 2 ) ) ), 'toc_duplicate_id' ),
);
foreach ( $invalid_cases as $case ) {
    $error = $service->canonicalize_entries( $case[0] );
    version_toc_assert( is_wp_error( $error ) && $case[1] === $error->get_error_code(), 'Invalid TOC input is rejected with a finite code.' );
}

$too_long = $service->canonicalize_entries( array( array( 'label' => str_repeat( 'x', 501 ), 'target' => array( 'type' => 'pdf', 'page' => 1 ) ) ) );
version_toc_assert( is_wp_error( $too_long ) && 'toc_label_invalid' === $too_long->get_error_code(), 'Labels above the UTF-8 bound are rejected.' );

$make_tree = static function ( $levels ) {
    $entry = array( 'label' => 'Level ' . $levels, 'target' => array( 'type' => 'pdf', 'page' => 1 ) );
    for ( $level = $levels - 1; $level >= 1; $level-- ) {
        $entry = array( 'label' => 'Level ' . $level, 'target' => null, 'children' => array( $entry ) );
    }
    return array( $entry );
};
$eight_levels = $service->canonicalize_entries( $make_tree( 8 ) );
version_toc_assert( ! is_wp_error( $eight_levels ), 'Exactly eight nested TOC levels are accepted.' );
$level_count = 0;
$walk_levels = static function ( $entries ) use ( &$walk_levels, &$level_count ) {
    foreach ( $entries as $entry ) {
        $level_count++;
        if ( ! empty( $entry['children'] ) ) $walk_levels( $entry['children'] );
    }
};
$walk_levels( $eight_levels );
version_toc_assert( 8 === $level_count, 'The exact-depth fixture retains all eight entries.' );
$nine_levels = $service->canonicalize_entries( $make_tree( 9 ) );
version_toc_assert( is_wp_error( $nine_levels ) && 'toc_depth_limit' === $nine_levels->get_error_code(), 'A nonempty ninth TOC level is rejected.' );

$shared_child     = array(
	'id'     => 'toc_aaaaaaaaaaaaaaaaaaaaaaaa',
	'label'  => 'Shared explicit child',
	'target' => array(
		'type' => 'pdf',
		'page' => 1,
	),
);
$branch_duplicate = $service->canonicalize_entries(
	array(
		array(
			'label'    => 'First branch',
			'children' => array( $shared_child ),
		),
		array(
			'label'    => 'Second branch',
			'children' => array( $shared_child ),
		),
	)
);
version_toc_assert( is_wp_error( $branch_duplicate ) && 'toc_duplicate_id' === $branch_duplicate->get_error_code(), 'Explicit child IDs remain unique across separate branches of the same traversal.' );
$targeted_children = array();
for ( $index = 0; $index < 255; ++$index ) {
	$targeted_children[] = array(
		'label'  => 'Targeted child ' . $index,
		'target' => array(
			'type' => 'pdf',
			'page' => $index + 1,
		),
	);
}
$maximum_tree      = array(
	array(
		'label'    => 'First group',
		'children' => $targeted_children,
	),
	array(
		'label'    => 'Second group',
		'children' => $targeted_children,
	),
);
$maximum_canonical = $service->canonicalize_entries( $maximum_tree );
version_toc_assert( is_array( $maximum_canonical ) && 2 === count( $maximum_canonical ) && 255 === count( $maximum_canonical[0]['children'] ) && 255 === count( $maximum_canonical[1]['children'] ), 'Two groups with255 targeted children each admit exactly512 total nodes across shared traversal state.' );
$over_limit_tree                  = $maximum_tree;
$over_limit_tree[1]['children'][] = array(
	'label'  => 'One extra child',
	'target' => array(
		'type' => 'pdf',
		'page' => 256,
	),
);
$over_limit                       = $service->canonicalize_entries( $over_limit_tree );
version_toc_assert( is_wp_error( $over_limit ) && 'toc_node_limit' === $over_limit->get_error_code(), 'One additional child refuses the shared513th node.' );
version_toc_assert( $maximum_canonical === $service->canonicalize_entries( $maximum_tree ) && is_array( $service->canonicalize_entries( array( $shared_child ) ) ) && array() === $service->canonicalize_entries( array() ), 'Fresh canonicalizer invocations reset node counts and global duplicate IDs after both successful and failed traversals.' );
$reset_target = $service->canonicalize_entries( array( array( 'label' => 'Untargeted fresh heading' ) ) );
version_toc_assert( is_wp_error( $reset_target ) && 'toc_target_required' === $reset_target->get_error_code(), 'A previous targeted traversal cannot supply a target to the next invocation.' );
$coerced_credits = $service->canonicalize_entries(
	array(
		array(
			'label'        => 'Coercion characterization',
			'contributors' => array(
				array(
					'author_id' => ' 0042 ',
					'role'      => ' AUTHOR ',
				),
				array(
					'name' => 'Display Writer',
					'role' => ' TRANSLATOR ',
				),
			),
			'target'       => array(
				'type' => 'pdf',
				'page' => 1,
			),
		),
	)
);
version_toc_assert( is_array( $coerced_credits ) && '[{"name":"","role":"author","author_id":42},{"name":"Display Writer","role":"translator"}]' === ( new ReflectionMethod( $service, 'encode' ) )->invoke( $service, $coerced_credits[0]['contributors'] ), 'Trimmed digits, role casing, ID-only empty names and display-only credits retain exact scalar cells and key order.' );
foreach ( array( 42.75, '1e2', '42.0' ) as $non_native_author_id ) {
	$numeric_leniency = $service->canonicalize_entries(
		array(
			array(
				'label'        => 'Numeric leniency',
				'contributors' => array(
					array(
						'name'      => 'Narrowed Writer',
						'role'      => 'author',
						'author_id' => $non_native_author_id,
					),
				),
				'target'       => array(
					'type' => 'pdf',
					'page' => 1,
				),
			),
		)
	);
	version_toc_assert( is_wp_error( $numeric_leniency ) && 'toc_contributor_invalid' === $numeric_leniency->get_error_code(), 'A fractional or exponent contributor ID is refused instead of narrowed.' );
}

$format_validator = new ReflectionMethod( Free_Library_Version_TOC_Service::class, 'validate_target_formats' );
$pdf_entries = $service->canonicalize_entries( array( array( 'label' => 'Page', 'target' => array( 'type' => 'pdf', 'page' => 1 ) ) ) );
$format_error = $format_validator->invoke( $service, $pdf_entries, 'epub' );
version_toc_assert( is_wp_error( $format_error ) && 'toc_target_format_mismatch' === $format_error->get_error_code(), 'Targets cannot use a format different from their immutable version.' );
$parent_relative = $service->canonicalize_entries( array( array( 'label' => 'Parent-relative chapter', 'target' => array( 'type' => 'epub', 'href' => '../Text/chapter.xhtml#opening' ) ) ) );
version_toc_assert( ! is_wp_error( $parent_relative ) && '../Text/chapter.xhtml#opening' === $parent_relative[0]['target']['href'], 'Valid parent-relative package hrefs remain usable for EPUBs whose OPF is below the publication root.' );
$group_entries = $service->canonicalize_entries( array( array( 'label' => 'Group', 'target' => null, 'children' => array( array( 'label' => 'Chapter', 'target' => array( 'type' => 'epub', 'href' => 'Text/chapter.xhtml' ) ) ) ) ) );
version_toc_assert( true === $format_validator->invoke( $service, $group_entries, 'epub' ), 'Targetless group entries remain valid for either version format.' );

$version = (object) array( 'id' => 17, 'item_id' => 1, 'source_type' => 'local_file', 'source_value' => 'private/object', 'source_hash' => str_repeat( 'a', 64 ), 'is_encrypted' => 0, 'file_type' => 'epub', 'original_filename' => 'book.epub' );
$same_identity = clone $version;
$same_identity->item_id = 99;
version_toc_assert( hash_equals( $service->source_fingerprint( $version ), $service->source_fingerprint( $same_identity ) ), 'Source fingerprints exclude item_id so staged attachment retains identity.' );
$changed_identity = clone $version;
$changed_identity->source_value = 'private/other-object';
version_toc_assert( ! hash_equals( $service->source_fingerprint( $version ), $service->source_fingerprint( $changed_identity ) ), 'Source fingerprints change when immutable media identity changes.' );

final class Version_TOC_Fake_WPDB {
	/**
	 * Bind only the next isolated fixture connection.
	 *
	 * @param self $db Synthetic connection.
	 */
	public static function bind_global_database( self $db ): void {
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the isolated connection for this finite native fault case.
		$GLOBALS['wpdb'] = $db;
	}
	/**
	 * Finite schema/relation faults by named native boundary.
	 *
	 * @var array<string,string>
	 */
	public array $relation_faults = array();
	/**
	 * Observed diagnostics at the finite native boundaries.
	 *
	 * @var list<array{point:string,diagnostic:mixed}>
	 */
	public array $relation_observations = array();
	/**
	 * Exact query preparation calls and bindings.
	 *
	 * @var list<array{query:string,args:array}>
	 */
	public array $prepared = array();
	/**
	 * Whether to return a selected raw relation result.
	 *
	 * @var bool
	 */
	public bool $relation_rows_override = false;
	/**
	 * Selected raw native relation rows.
	 *
	 * @var mixed
	 */
	public mixed $relation_rows = array();
	/**
	 * Actual requested output mode for the relation read.
	 *
	 * @var mixed
	 */
	public mixed $relation_output = null;
	/**
	 * Whether the required relation schema is cleanly absent or incomplete.
	 *
	 * @var bool
	 */
	public bool $relation_schema_absent = false;
	/**
	 * Whether the required relation columns are incomplete.
	 *
	 * @var bool
	 */
	public bool $relation_schema_partial = false;
	/**
	 * Whether base TOC storage is cleanly absent.
	 *
	 * @var bool
	 */
	public bool $toc_schema_absent = false;
	/**
	 * Additional finite version rows used by the course-copy short-circuit cases.
	 *
	 * @var array<int,stdClass>
	 */
	public array $native_version_rows = array();
	/**
	 * Additional native TOC rows keyed by version identity.
	 *
	 * @var array<int,stdClass>
	 */
	public array $extra_tocs = array();
	/**
	 * Native item row consumed by the same exact-row protocol.
	 *
	 * @var stdClass|null
	 */
	public ?stdClass $native_item_row = null;


	/**
	 * Native metadata retained by the fixed schema query branches.
	 *
	 * @var mixed
	 */
	public mixed $last_result = array();
	/**
	 * Selected native query acknowledgments by schema read boundary.
	 *
	 * @var array<string,mixed>
	 */
	public array $schema_native_acks = array();
	/**
	 * Selected raw metadata results by schema read boundary.
	 *
	 * @var array<string,mixed>
	 */
	public array $schema_native_results = array();

	/**
	 * Produce the existing finite relation-table metadata value.
	 *
	 * @return mixed Native table value or selected failure.
	 */
	private function relation_table_value() {
		$fault = $this->relation_fault( 'schema_table_read' );
		if ( $this->relation_schema_absent ) {
			return null;
		}
		if ( 'false' === $fault ) {
			return false;
		}
		if ( 'wrong_table' === $fault ) {
			return 'unexpected_table';
		}
		return 'wp_free_library_version_toc_authors';
	}

	/**
	 * Produce the existing finite relation-column metadata rows.
	 *
	 * @return mixed Native column rows or selected failure.
	 */
	private function relation_column_rows() {
		$fault = $this->relation_fault( 'schema_columns_read' );
		if ( 'false' === $fault ) {
			return false;
		}
		if ( $this->relation_schema_partial ) {
			return array( (object) array( 'Field' => 'id' ) );
		}
		return array_map(
			static function ( $field ) {
				return (object) array( 'Field' => $field );
			},
			array( 'id', 'version_id', 'toc_entry_id', 'author_id', 'author_role', 'entry_state', 'display_name', 'date_created', 'date_modified' )
		);
	}


	/**
	 * Produce the existing base-TOC column metadata.
	 *
	 * @return array Native column rows.
	 */
	private function toc_column_rows(): array {
		$this->relation_fault( 'toc_schema_columns_read' );
		$fields = $this->partial_toc_schema
			? array( 'version_id' )
			: array( 'version_id', 'content_revision', 'draft_json', 'draft_source_kind', 'draft_source_fingerprint', 'draft_content_hash', 'draft_warnings_json', 'draft_updated_by', 'draft_updated_at', 'published_json', 'published_source_kind', 'published_source_fingerprint', 'published_content_hash', 'published_by', 'published_at', 'date_created', 'date_modified' );
		return array_map(
			static function ( $field ) {
				return (object) array( 'Field' => $field );
			},
			$fields
		);
	}

	/**
	 * Produce the existing base-TOC primary metadata.
	 *
	 * @return array Native index rows.
	 */
	private function toc_index_rows(): array {
		$this->relation_fault( 'toc_schema_index_read' );
		return array(
			(object) array(
				'Non_unique'  => 0,
				'Column_name' => 'version_id',
			),
		);
	}

	/**
	 * Inject one finite native outcome without implementing SQL behavior.
	 *
	 * @param string $point Native dependency boundary.
	 * @return string Selected fault.
	 * @throws RuntimeException For the selected native throw.
	 */
	private function relation_fault( string $point ): string {
		$this->relation_observations[] = array(
			'point'      => $point,
			'diagnostic' => $this->last_error,
		);
		$fault                         = $this->relation_faults[ $point ] ?? '';
		if ( 'throw' === $fault ) {
			throw new RuntimeException( 'private relation native exception' );
		}
		if ( 'error' === $fault ) {
			$this->last_error = 'private relation native diagnostic';
		}
		if ( 'malformed_error' === $fault ) {
			$this->last_error = false;
		}
		if ( 'global' === $fault ) {
			self::bind_global_database( new self() );
		}
		return $fault;
	}

    public $prefix = 'wp_';
    public $last_error = '';
    public $version;
    public $toc;
    public $toc_author_relations = array();
    public $authors_by_id = array();
    public $insert_calls = 0;
    public $update_calls = 0;
	public $queries = array();
	public $partial_toc_schema = false;
	/**
	 * Whether this fake database has an active transaction.
	 *
	 * @var bool
	 */
	public $transaction_active = false;
	/**
	 * Selected outcome for author lookups: none, false result, or exception.
	 *
	 * @var ''|'false'|'throw'
	 */
	public $author_lookup_fault = '';
	/**
	 * Savepoints currently active in the fake database transaction.
	 *
	 * @var array<string,true>
	 */
	private $savepoints = array();
	/**
	 * Snapshot of TOC state captured when a transaction starts.
	 *
	 * @var array{?object,list<array<string,mixed>>}|null
	 */
	private $transaction_snapshot = null;
	/**
	 * Whether calls to suppress_errors() currently suppress errors.
	 *
	 * @var bool
	 */
	private $errors_suppressed = false;

    public function __construct() {
        $this->version = (object) array(
            'id' => 17,
            'item_id' => 0,
            'source_type' => 'local_file',
            'source_value' => 'private/book.pdf',
            'source_hash' => str_repeat( 'b', 64 ),
            'is_encrypted' => 0,
            'file_type' => 'pdf',
            'original_filename' => 'book.pdf',
            'readiness_status' => 'pending',
        );
        $this->toc = null;

		$this->native_item_row = (object) array(
			'id'        => 1,
			'status'    => 'publish',
			'author_id' => 3,
		);
    }

	/**
	 * Prepare the SQL patterns used by this fake database.
	 *
	 * @param string $query Query containing supported placeholders.
	 * @param mixed  ...$args Values substituted in placeholder order.
	 * @return string Prepared query with fixture values substituted.
	 */
	public function prepare( $query, ...$args ) {
		$this->prepared[] = array(
			'query' => $query,
			'args'  => $args,
		);
		$point            = match ( true ) {
			str_starts_with( $query, 'SELECT id, name, slug FROM %i WHERE id IN (' ) => 'author_prepare',
			str_starts_with( $query, 'SELECT r.version_id, r.toc_entry_id' ) => 'relation_prepare',
			'SHOW TABLES LIKE %s' === $query && str_contains( str_replace( '\\', '', (string) ( $args[0] ?? '' ) ), 'version_toc_authors' ) => 'schema_table_prepare',
			'SHOW COLUMNS FROM %i' === $query && str_contains( (string) ( $args[0] ?? '' ), 'version_toc_authors' ) => 'schema_columns_prepare',
			str_starts_with( $query, 'SELECT * FROM %i WHERE id = %d' ) && 'wp_free_library_item_versions' === ( $args[0] ?? null ) => 'version_prepare',
			str_starts_with( $query, 'SELECT * FROM %i WHERE id = %d' ) && 'wp_free_library_items' === ( $args[0] ?? null ) => 'item_prepare',
			str_starts_with( $query, 'SELECT * FROM %i WHERE version_id = %d' ) => 'toc_prepare',
			'SHOW TABLES LIKE %s' === $query && str_contains( str_replace( '\\', '', (string) ( $args[0] ?? '' ) ), 'version_tocs' ) => 'toc_schema_table_prepare',
			'SHOW COLUMNS FROM %i' === $query && str_contains( (string) ( $args[0] ?? '' ), 'version_tocs' ) => 'toc_schema_columns_prepare',
			'SHOW INDEX FROM %i WHERE Key_name = %s' === $query => 'toc_schema_index_prepare',
			default => '',
		};
		if ( '' !== $point ) {
			$fault = $this->relation_fault( $point );
			if ( in_array( $fault, array( 'false', 'null', 'empty', 'whitespace', 'boolean' ), true ) ) {
				return match ( $fault ) {
					'false' => false,
					'null' => null,
					'empty' => '',
					'whitespace' => '  ',
					'boolean' => true,
				};
			}
		}
		return preg_replace_callback(
			'/%[sdi]/',
			static function ( $match ) use ( &$args ) {
				$value = array_shift( $args );
				if ( '%i' === $match[0] ) {
					return '`' . str_replace( '`', '``', (string) $value ) . '`';
				}
				return '%s' === $match[0] ? "'" . addslashes( (string) $value ) . "'" : (string) (int) $value;
			},
			$query
		);
	}

    public function esc_like( $value ) { return addcslashes( (string) $value, '_%\\' ); }

	/**
	 * Return the values used by the fixture's table and transaction probes.
	 *
	 * @param string $query SQL statement inspected by the fake database.
	 * @return string|null A matched table name, the autocommit value, or null.
	 */
	public function get_var( $query ) {
		$this->queries[] = (string) $query;
		if ( 'SELECT @@SESSION.autocommit' === $query ) {
			return '1';
		}
		if ( false !== stripos( $query, 'SHOW TABLES' ) ) {
			// Emulate MySQL LIKE semantics: the probe escapes the table
			// with esc_like(), so `\_` still matches a literal underscore
			// and the server returns the real table name.
			$normalized = str_replace( '\\', '', (string) $query );
			if ( false !== stripos( $normalized, 'version_toc_authors' ) ) {
				return $this->relation_table_value();
			}
			return 'wp_free_library_version_tocs';
		}
		return null;
	}

	/**
	 * Return fixture query rows for TOC, schema, and author lookups.
	 *
	 * @param string $query SQL statement inspected by the fake database.
	 * @param mixed  $output Native requested output mode.
	 * @return list<array<string,mixed>|object>|null Result rows or a simulated query failure.
	 * @throws RuntimeException When the fixture simulates an author query exception.
	 */
	public function get_results( $query, $output = null ) {
		$this->queries[] = (string) $query;
		$query           = str_replace( '`', '', $query );
		if ( false !== stripos( $query, 'FROM wp_free_library_version_toc_authors' ) && false !== stripos( $query, "entry_state = 'published'" ) ) {
			$this->relation_output = $output;
			$this->relation_fault( 'relation_read' );
			if ( $this->relation_rows_override ) {
				return $this->relation_rows;
			}
			$rows = array();
			foreach ( $this->toc_author_relations as $relation ) {
				if ( 'published' !== (string) ( $relation['entry_state'] ?? '' ) ) {
					continue;
				}
				$rows[] = array(
					'version_id'   => (int) ( $relation['version_id'] ?? 0 ),
					'toc_entry_id' => (string) ( $relation['toc_entry_id'] ?? '' ),
					'author_role'  => (string) ( $relation['author_role'] ?? '' ),
					'display_name' => $relation['display_name'] ?? null,
					'item_id'      => (int) ( $relation['item_id'] ?? $this->version->item_id ),
					'item_title'   => 'Synthetic Issue',
					'item_slug'    => 'synthetic-issue',
				);
			}
			return $rows;
		}
		if ( false !== stripos( $query, 'SHOW COLUMNS' ) ) {
			if ( false !== stripos( $query, 'version_toc_authors' ) ) {
				return $this->relation_column_rows();
			}
			return $this->toc_column_rows();
		}
		if ( false !== stripos( $query, 'SHOW INDEX' ) ) {
			return $this->toc_index_rows();
		}
		if ( false !== stripos( $query, 'FROM wp_free_library_authors' ) ) {
			if ( 'throw' === $this->author_lookup_fault ) {
				throw new RuntimeException( 'Synthetic author query exception' );
			}
			if ( 'false' === $this->author_lookup_fault ) {
				$this->last_error = 'Synthetic author query failure';
				return null;
			}
			$rows = array();
			foreach ( $this->authors_by_id as $id => $author ) {
				if ( false !== stripos( $query, (string) (int) $id ) ) {
					$rows[] = array(
						'id'   => (int) $id,
						'name' => $author['name'],
						'slug' => $author['slug'],
					);
				}
			}
			return $rows;
		}
		return array();
	}

	/**
	 * Return one fixture row for an error, version, item, or TOC query.
	 *
	 * @param string $query SQL statement inspected by the fake database.
	 * @return array<string,int>|object|null The matching fake row, when present.
	 */
	public function get_row( $query ) {
		$this->queries[] = (string) $query;
		if ( 'SHOW ERRORS LIMIT 1' === $query ) {
			return array( 'Code' => 1305 );
		}
		if ( false !== stripos( $query, 'item_versions' ) ) {
			return clone $this->version;
		}
		if ( false !== stripos( $query, 'free_library_items' ) ) {
			return (object) array(
				'id'        => 1,
				'status'    => 'publish',
				'author_id' => 3,
			);
		}
		if ( false !== stripos( $query, 'version_tocs' ) && false === stripos( $query, 'version_toc_authors' ) ) {
			return $this->toc ? clone $this->toc : null;
		}
		return null;
	}

	/**
	 * Set whether the fake database suppresses query errors.
	 *
	 * @param bool $suppress Whether errors should be suppressed.
	 * @return bool Previous suppression state.
	 */
	public function suppress_errors( $suppress = true ) {
		$previous                = $this->errors_suppressed;
		$this->errors_suppressed = $suppress;
		return $previous;
	}

	/**
	 * Track transaction commands and restore the fixture snapshot on rollback.
	 *
	 * @param string $query Transaction or savepoint command.
	 * @return mixed Native acknowledgment or selected finite metadata fault.
	 * @throws RuntimeException When the existing author lookup fault throws.
	 */
	public function query( $query ) {
		$this->queries[]  = (string) $query;
		$this->last_error = '';
		$normalized       = str_replace( array( '`', '\\' ), '', (string) $query );
		if ( 1 === preg_match( '/\ASELECT id, name, slug FROM wp_free_library_authors WHERE id IN \(([0-9,]+)\) ORDER BY id ASC(?: FOR UPDATE)?\z/', $normalized, $author_match ) ) {
			$fault = $this->relation_fault( 'author_read' );
			if ( 'throw' === $this->author_lookup_fault ) {
				throw new RuntimeException( 'Synthetic author query exception' );
			}
			if ( 'false' === $this->author_lookup_fault ) {
				$this->last_error = 'Synthetic author query failure';
				return false;
			}
			if ( 'false' === $fault ) {
				return false;
			}
			$requested = array_map( 'intval', explode( ',', $author_match[1] ) );
			$rows      = array();
			foreach ( $this->authors_by_id as $id => $author ) {
				if ( in_array( (int) $id, $requested, true ) ) {
					$rows[] = (object) array(
						'id'   => (int) $id,
						'name' => $author['name'],
						'slug' => $author['slug'],
					);
				}
			}
			usort( $rows, static fn( stdClass $left, stdClass $right ): int => $left->id <=> $right->id );
			$this->last_result = array_key_exists( 'author_read', $this->schema_native_results ) ? $this->schema_native_results['author_read'] : $rows;
			return array_key_exists( 'author_read', $this->schema_native_acks ) ? $this->schema_native_acks['author_read'] : count( $rows );
		}
		if ( 1 === preg_match( '/\ASELECT \* FROM wp_free_library_item_versions WHERE id IN \(([0-9,]+)\)\z/', $normalized, $batch_version_match ) ) {
			$fault = $this->relation_fault( 'version_read' );
			if ( 'false' === $fault ) {
				return false;
			}
			$rows = array();
			foreach ( array_map( 'intval', explode( ',', $batch_version_match[1] ) ) as $id ) {
				if ( isset( $this->native_version_rows[ $id ] ) ) {
					$rows[] = clone $this->native_version_rows[ $id ];
				} elseif ( (int) ( $this->version->id ?? 0 ) === $id ) {
					$rows[] = clone $this->version;
				}
			}
			$this->last_result = array_key_exists( 'version_read', $this->schema_native_results ) ? $this->schema_native_results['version_read'] : $rows;
			return array_key_exists( 'version_read', $this->schema_native_acks ) ? $this->schema_native_acks['version_read'] : count( $rows );
		}
		if ( 1 === preg_match( '/\ASELECT \* FROM wp_free_library_version_tocs WHERE version_id IN \(([0-9,]+)\)\z/', $normalized, $batch_toc_match ) ) {
			$fault = $this->relation_fault( 'toc_read' );
			if ( 'false' === $fault ) {
				return false;
			}
			$rows = array();
			foreach ( array_map( 'intval', explode( ',', $batch_toc_match[1] ) ) as $id ) {
				if ( isset( $this->extra_tocs[ $id ] ) ) {
					$rows[] = clone $this->extra_tocs[ $id ];
				} elseif ( $this->toc && (int) ( $this->toc->version_id ?? 0 ) === $id ) {
					$rows[] = clone $this->toc;
				}
			}
			$this->last_result = array_key_exists( 'toc_read', $this->schema_native_results ) ? $this->schema_native_results['toc_read'] : $rows;
			return array_key_exists( 'toc_read', $this->schema_native_acks ) ? $this->schema_native_acks['toc_read'] : count( $rows );
		}
		if ( 1 === preg_match( '/\ASELECT \* FROM wp_free_library_(item_versions|version_tocs|items) WHERE (?:id|version_id) = ([0-9]+)(?: FOR UPDATE)?\z/', $normalized, $match ) ) {
			$point = match ( $match[1] ) {
				'item_versions' => 'version_read', 'items' => 'item_read', default => 'toc_read' };
			$fault = $this->relation_fault( $point );
			if ( 'false' === $fault ) {
				return false;
			}
			$id = (int) $match[2];
			if ( 'version_read' === $point ) {
				$row = $this->native_version_rows[ $id ] ?? ( (int) ( $this->version->id ?? 0 ) === $id ? $this->version : null );
			} elseif ( 'item_read' === $point ) {
				$row = (int) ( $this->native_item_row->id ?? 0 ) === $id ? $this->native_item_row : null;
			} else {
				$row = (int) ( $this->toc->version_id ?? 0 ) === $id ? $this->toc : null;
			}
			$rows              = null === $row ? array() : array( clone $row );
			$this->last_result = array_key_exists( $point, $this->schema_native_results ) ? $this->schema_native_results[ $point ] : $rows;
			return array_key_exists( $point, $this->schema_native_acks ) ? $this->schema_native_acks[ $point ] : count( $rows );
		}
		$is_table   = str_starts_with( $normalized, 'SHOW TABLES LIKE ' );
		$is_columns = str_starts_with( $normalized, 'SHOW COLUMNS FROM ' );
		$is_index   = str_starts_with( $normalized, 'SHOW INDEX FROM ' );
		$is_author  = str_contains( $normalized, 'version_toc_authors' );
		$is_toc     = str_contains( $normalized, 'version_tocs' );
		if ( ( $is_table || $is_columns || $is_index ) && ( $is_author || $is_toc ) ) {
			$point = $is_author ? ( $is_table ? 'schema_table_read' : 'schema_columns_read' ) : ( $is_table ? 'toc_schema_table_read' : ( $is_columns ? 'toc_schema_columns_read' : 'toc_schema_index_read' ) );
			if ( $is_table ) {
				if ( $is_author ) {
					$value = $this->relation_table_value();
				} else {
					$this->relation_fault( $point );
					$value = $this->toc_schema_absent ? null : 'wp_free_library_version_tocs';
				}
				$rows = null === $value ? array() : array( (object) array( 'table' => $value ) );
			} elseif ( $is_index ) {
				$rows = $this->toc_index_rows();
			} else {
				$rows = $is_author ? $this->relation_column_rows() : $this->toc_column_rows();
			}
			if ( 'false' === ( $this->relation_faults[ $point ] ?? '' ) ) {
				return false;
			}
			$count             = is_array( $rows ) ? count( $rows ) : 0;
			$this->last_result = array_key_exists( $point, $this->schema_native_results ) ? $this->schema_native_results[ $point ] : $rows;
			return array_key_exists( $point, $this->schema_native_acks ) ? $this->schema_native_acks[ $point ] : $count;
		}
		if ( str_starts_with( $query, 'SAVEPOINT ' ) ) {
			if ( $this->transaction_active ) {
				$this->savepoints[ substr( $query, 10 ) ] = true;
			}
			return 0;
		}
		if ( str_starts_with( $query, 'RELEASE SAVEPOINT ' ) ) {
			$name = substr( $query, 18 );
			if ( ! isset( $this->savepoints[ $name ] ) ) {
				$this->last_error = 'Synthetic missing savepoint';
				return false;
			}
			unset( $this->savepoints[ $name ] );
			return 0;
		}
		if ( 'START TRANSACTION' === $query ) {
			$this->transaction_snapshot = array( $this->toc ? clone $this->toc : null, $this->toc_author_relations );
			$this->transaction_active   = true;
		} elseif ( str_starts_with( $query, 'ROLLBACK' ) ) {
			if ( $this->transaction_active && null !== $this->transaction_snapshot ) {
				list( $this->toc, $this->toc_author_relations ) = $this->transaction_snapshot;
			}
			$this->transaction_active   = false;
			$this->transaction_snapshot = null;
			$this->savepoints           = array();
		} elseif ( str_starts_with( $query, 'COMMIT' ) ) {
			$this->transaction_active   = false;
			$this->transaction_snapshot = null;
			$this->savepoints           = array();
		}
		return 0;
	}

    public function insert( $table, $data ) {
        if ( false !== stripos( (string) $table, 'version_toc_authors' ) ) {
            $this->toc_author_relations[] = $data;
            return 1;
        }
        $this->insert_calls++;
        $defaults = array( 'published_json' => null, 'published_source_kind' => null, 'published_source_fingerprint' => null, 'published_content_hash' => null, 'published_by' => null, 'published_at' => null );
        $this->toc = (object) array_merge( $defaults, $data );
        return 1;
    }

    public function update( $table, $data, $where ) {
        if ( false !== stripos( (string) $table, 'version_toc_authors' ) ) return 1;
        $this->update_calls++;
        if ( ! $this->toc ) return false;
        foreach ( $where as $key => $value ) if ( (string) ( $this->toc->{$key} ?? null ) !== (string) $value ) return 0;
        foreach ( $data as $key => $value ) $this->toc->{$key} = $value;
        return 1;
    }

    public function delete( $table, $where, $formats = array() ) {
        if ( false !== stripos( (string) $table, 'version_toc_authors' ) ) {
            $version_id = isset( $where['version_id'] ) ? (int) $where['version_id'] : null;
            $state = isset( $where['entry_state'] ) ? (string) $where['entry_state'] : null;
            $author_id = isset( $where['author_id'] ) ? (int) $where['author_id'] : null;
            $this->toc_author_relations = array_values( array_filter( $this->toc_author_relations, static function ( $row ) use ( $version_id, $state, $author_id ) {
                if ( null !== $version_id && (int) ( $row['version_id'] ?? 0 ) !== $version_id ) return true;
                if ( null !== $state && (string) ( $row['entry_state'] ?? '' ) !== $state ) return true;
                if ( null !== $author_id && (int) ( $row['author_id'] ?? 0 ) !== $author_id ) return true;
                return false;
            } ) );
            return 1;
        }
        $this->toc = null; return 1;
    }
}

$version_toc_failed_probe = array(
	'table'        => false,
	'columns'      => false,
	'primary_key'  => false,
	'ready'        => false,
	'probe_failed' => true,
);
foreach ( array( null, false, 17, 'unavailable-database', Version_TOC_Fake_WPDB::class, array( 'malformed' => true ), new stdClass() ) as $version_toc_invalid_database ) {
	// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- The isolated fixture installs unsupported native principals before creating its synthetic database below.
	$GLOBALS['wpdb'] = $version_toc_invalid_database;
	version_toc_assert( $version_toc_failed_probe === $service->schema_status(), 'A non-object or unavailable fallback database must report a failed probe before instance calls.' );
	version_toc_assert( $GLOBALS['wpdb'] === $version_toc_invalid_database, 'Fallback admission must preserve the supplied database value.' );
}

$wpdb = new Version_TOC_Fake_WPDB();
$GLOBALS['wpdb'] = $wpdb;
version_toc_assert( $version_toc_failed_probe === $service->schema_status() && array() === $wpdb->queries, 'A missing bundled schema owner never invokes a duplicate service-local probe.' );
// Persistence uses the bundled schema owner rather than service-local probe copies.
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-database.php';
version_toc_assert( true === $service->schema_status()['ready'], 'The bundled database owner proves current TOC schema readiness.' );
$toc_schema_show_queries = static function () use ( $wpdb ): int {
	return count( array_filter( $wpdb->queries, static fn( $query ): bool => 0 === stripos( (string) $query, 'SHOW ' ) ) );
};
$toc_schema_shows_before = $toc_schema_show_queries();
version_toc_assert( true === $service->schema_status()['ready'] && true === $service->schema_status()['ready'], 'Repeated readiness reads stay ready.' );
version_toc_assert( $toc_schema_shows_before === $toc_schema_show_queries(), 'Repeated readiness reads reuse the request-local schema memo instead of re-probing.' );
$wpdb->relation_faults['toc_schema_table_prepare'] = 'false';
free_library_schema_readiness_memo_reset();
version_toc_assert( true === $service->schema_status()['probe_failed'], 'A failed schema probe stays explicitly failed.' );
unset( $wpdb->relation_faults['toc_schema_table_prepare'] );
version_toc_assert( true === $service->schema_status()['ready'], 'A failed schema probe is never cached.' );
$draft = array(
    array( 'label' => 'Part One', 'kind' => 'part', 'target' => array( 'type' => 'pdf', 'page' => 1 ), 'children' => array( array( 'label' => 'Chapter one', 'target' => array( 'type' => 'pdf', 'page' => 2 ) ) ) ),
    array( 'label' => 'Chapter two', 'target' => array( 'type' => 'pdf', 'page' => 3 ), 'children' => array( array( 'label' => 'Part Appendix', 'kind' => 'part', 'target' => array( 'type' => 'pdf', 'page' => 4 ) ) ) ),
);
$first = $service->replace_draft( 17, 0, 'manual', $draft, array(), 3 );
version_toc_assert( ! is_wp_error( $first ) && 1 === (int) $first['content_revision'], 'The first draft write starts at revision one.' );
version_toc_assert( 'part' === $first['draft']['entries'][0]['kind'] && ! array_key_exists( 'kind', $first['draft']['entries'][0]['children'][0] ) && 'part' === $first['draft']['entries'][1]['children'][0]['kind'], 'Draft state preserves mixed root and nested part markers.' );
$replay = $service->replace_draft( 17, 0, 'manual', $draft, array(), 3 );
version_toc_assert( ! is_wp_error( $replay ) && 1 === (int) $replay['content_revision'] && 0 === $wpdb->update_calls, 'An identical draft retry with the pre-write revision is a zero-write replay.' );
$wpdb->version->item_id = 1;
$wpdb->version->readiness_status = 'ready';
$published = $service->publish( 17, 1, 3 );
version_toc_assert( ! is_wp_error( $published ) && 'published' === $published['state'] && false === $published['can_publish'] && 2 === (int) $published['content_revision'], 'Publishing retains an identical draft as the published state and disables republishing.' );
$published_entries = $service->read_published_entries( 17, $wpdb->version );
version_toc_assert( is_array( $published_entries ) && 'Part One' === $published_entries[0]['label'] && 'part' === $published_entries[0]['kind'] && ! array_key_exists( 'kind', $published_entries[0]['children'][0] ) && 'part' === $published_entries[1]['children'][0]['kind'], 'A current published tree preserves mixed marked and unmarked nested entries through byte-exact reads.' );
$original_source_value = $wpdb->version->source_value;
$wpdb->version->source_value = 'private/changed-object';
version_toc_assert( null === $service->read_published_entries( 17, $wpdb->version ), 'A marked publication with a stale source fingerprint is suppressed.' );
$wpdb->version->source_value = $original_source_value;
$public_without_policy = $service->public_state( 17 );
version_toc_assert( 'empty' === $public_without_policy['state'] && empty( $public_without_policy['entries'] ), 'A direct public projection fails closed when the shared metadata policy boundary is unavailable.' );
require_once __DIR__ . '/fixtures/version-toc/class-free-library-policy-service.php';
$public_allowed = $service->public_state( 17 );
version_toc_assert( 'published' === $public_allowed['state'] && 'Part One' === $public_allowed['entries'][0]['label'] && 'part' === $public_allowed['entries'][0]['kind'] && 'part' === $public_allowed['entries'][1]['children'][0]['kind'], 'The public projection preserves explicit part markers after policy allows the current publication.' );
Free_Library_Policy_Service::$allowed = false;
$public_denied = $service->public_state( 17 );
version_toc_assert( 'empty' === $public_denied['state'] && empty( $public_denied['entries'] ), 'The public projection suppresses navigation when metadata policy denies the item.' );
Free_Library_Policy_Service::$allowed = true;
$wpdb->version->readiness_status = 'pending';
version_toc_assert( 'empty' === $service->public_state( 17 )['state'], 'A non-ready version never exposes a public TOC.' );
$wpdb->version->readiness_status = 'ready';
$published_hash = $wpdb->toc->published_content_hash;
$wpdb->toc->published_content_hash = str_repeat( '0', 64 );
version_toc_assert( null === $service->read_published_entries( 17, $wpdb->version ), 'A published tree with a mismatched content hash is suppressed.' );
$wpdb->toc->published_content_hash = $published_hash;
$wpdb->toc->draft_json = '[]';
$empty_publish = $service->publish( 17, 2, 3 );
version_toc_assert( is_wp_error( $empty_publish ) && 'toc_draft_required' === $empty_publish->get_error_code(), 'Publication rejects an empty draft.' );
$changed = $service->replace_draft( 17, 2, 'manual', array( array( 'label' => 'Second page', 'target' => array( 'type' => 'pdf', 'page' => 2 ) ) ), array(), 3 );
version_toc_assert( ! is_wp_error( $changed ) && 'published_with_draft' === $changed['state'] && true === $changed['can_publish'], 'A retained draft differs from publication only after a new draft write.' );
$draft_hash = $wpdb->toc->draft_content_hash;
$wpdb->toc->draft_content_hash = str_repeat( '0', 64 );
$invalid_draft_editor          = $service->editor_state( 17 );
version_toc_assert( ! is_wp_error( $invalid_draft_editor ) && false === $invalid_draft_editor['can_publish'] && $changed['draft']['entries'] === $invalid_draft_editor['draft']['entries'], 'A corrupt draft stays available for editorial recovery while its publication hint is disabled.' );
$invalid_draft_publish = $service->publish( 17, 3, 3 );
version_toc_assert( is_wp_error( $invalid_draft_publish ) && 'toc_draft_invalid' === $invalid_draft_publish->get_error_code(), 'Publication refuses a draft whose persisted content hash no longer authenticates its canonical JSON.' );
$wpdb->toc->draft_content_hash = $draft_hash;

$draft_json             = $wpdb->toc->draft_json;
$draft_source_kind      = $wpdb->toc->draft_source_kind;
$draft_editor_mutations = array( $wpdb->insert_calls, $wpdb->update_calls );
foreach ( array( 'noncanonical_bytes', 'invalid_tree', 'unsupported_source' ) as $draft_integrity_case ) {
	$wpdb->toc->draft_json         = 'noncanonical_bytes' === $draft_integrity_case ? "\n" . $draft_json : ( 'invalid_tree' === $draft_integrity_case ? '[{"label":"Retained recovery text","target":{"type":"pdf","page":0}}]' : $draft_json );
	$wpdb->toc->draft_content_hash = hash( 'sha256', $wpdb->toc->draft_json );
	$wpdb->toc->draft_source_kind  = 'unsupported_source' === $draft_integrity_case ? 'unsupported' : $draft_source_kind;
	$invalid_draft_editor          = $service->editor_state( 17 );
	version_toc_assert( ! is_wp_error( $invalid_draft_editor ) && false === $invalid_draft_editor['can_publish'] && json_decode( $wpdb->toc->draft_json, true ) === $invalid_draft_editor['draft']['entries'], 'An authenticated but unpublishable draft remains visible without an affirmative publication hint: ' . $draft_integrity_case );
	$invalid_draft_publish = $service->publish( 17, 3, 3 );
	version_toc_assert( is_wp_error( $invalid_draft_publish ) && 'toc_draft_invalid' === $invalid_draft_publish->get_error_code(), 'The publication boundary independently rejects the same invalid draft: ' . $draft_integrity_case );
}
$wpdb->toc->draft_json         = $draft_json;
$wpdb->toc->draft_content_hash = $draft_hash;
$wpdb->toc->draft_source_kind  = $draft_source_kind;
version_toc_assert( array( $wpdb->insert_calls, $wpdb->update_calls ) === $draft_editor_mutations && true === $service->editor_state( 17 )['can_publish'], 'Integrity projection does not repair persisted data, and a restored valid draft becomes publishable again.' );

$wpdb->version->item_id = 0;
$wpdb->version->readiness_status = 'pending';
$wpdb->version->file_type = 'epub';
$wpdb->version->original_filename = 'book.epub';
$wpdb->toc = null;
$extracted = $service->persist_extracted_draft( 17, 'epub3_nav', array( array( 'label' => 'Chapter one', 'target' => array( 'type' => 'epub', 'href' => 'Text/chapter.xhtml' ) ) ), array(), 3 );
version_toc_assert( ! is_wp_error( $extracted ) && 'saved' === $extracted['status'] && 1 === (int) $extracted['content_revision'], 'An EPUB extraction creates an advisory draft on a staged version.' );
$extracted_update = $service->persist_extracted_draft( 17, 'epub3_nav', array( array( 'label' => 'Chapter two', 'target' => array( 'type' => 'epub', 'href' => 'Text/chapter-two.xhtml' ) ) ), array(), 3 );
version_toc_assert( ! is_wp_error( $extracted_update ) && 'saved' === $extracted_update['status'] && 2 === (int) $extracted_update['content_revision'], 'A later extraction can replace only the existing EPUB-derived draft.' );
$reviewed_json = $wpdb->toc->draft_json;
$wpdb->toc->draft_source_kind = 'manual';
$reviewed = $service->persist_extracted_draft( 17, 'epub3_nav', array( array( 'label' => 'Ignored', 'target' => array( 'type' => 'epub', 'href' => 'Text/ignored.xhtml' ) ) ), array(), 3 );
version_toc_assert( ! is_wp_error( $reviewed ) && 'skipped' === $reviewed['status'] && 'reviewed_draft_exists' === $reviewed['reason'] && $reviewed_json === $wpdb->toc->draft_json, 'Extraction never overwrites a reviewed manual draft.' );
$wpdb->toc->draft_source_kind = 'epub3_nav';
$wpdb->toc->published_json = $reviewed_json;
$published_skip = $service->persist_extracted_draft( 17, 'epub3_nav', array( array( 'label' => 'Ignored', 'target' => array( 'type' => 'epub', 'href' => 'Text/ignored.xhtml' ) ) ), array(), 3 );
version_toc_assert( ! is_wp_error( $published_skip ) && 'skipped' === $published_skip['status'] && 'published_snapshot_exists' === $published_skip['reason'], 'Extraction never overwrites a row with a published snapshot.' );

$wpdb->toc = null;
$empty_editor = $service->editor_state( 17 );
version_toc_assert( ! is_wp_error( $empty_editor ) && 0 === (int) $empty_editor['content_revision'] && 'empty' === $empty_editor['state'] && null === $empty_editor['draft'] && null === $empty_editor['published'] && false === $empty_editor['can_publish'], 'A version without a TOC row projects a clean empty editor state.' );

$wpdb->toc = (object) array( 'version_id' => 17 );
$wpdb->partial_toc_schema = true;
free_library_schema_readiness_memo_reset();
$partial_delete = $service->delete( 17 );
version_toc_assert( is_wp_error( $partial_delete ) && 'toc_schema_unavailable' === $partial_delete->get_error_code() && null !== $wpdb->toc, 'A present but malformed TOC table fails closed before version tombstone cleanup.' );
$wpdb->partial_toc_schema = false;
free_library_schema_readiness_memo_reset();
$wpdb->relation_faults['item_read'] = 'error';
$item_lookup_failure                = $service->get_item_record( 1 );
version_toc_assert( is_wp_error( $item_lookup_failure ) && 'toc_item_lookup_failed' === $item_lookup_failure->get_error_code(), 'Item lookup failure remains distinct from a genuinely missing item.' );
unset( $wpdb->relation_faults['item_read'] );
$wpdb->last_error = '';

 // Canonical TOC authors: validation, link collection, resolution, and relation sync/cleanup.
$wpdb->version->item_id = 1;
$wpdb->version->readiness_status = 'ready';
$wpdb->version->file_type = 'pdf';
$wpdb->version->original_filename = 'book.pdf';
$wpdb->toc = null;
$wpdb->toc_author_relations = array();
$wpdb->authors_by_id = array( 42 => array( 'name' => 'Example Author', 'slug' => 'example-author' ) );

$canonical_with_author = $service->canonicalize_entries( array( array( 'label' => 'Article one', 'target' => array( 'type' => 'pdf', 'page' => 3 ), 'contributors' => array( array( 'role' => 'author', 'author_id' => 42, 'display_name' => 'E. Author' ) ) ) ) );
foreach ( array( 'false', 'throw' ) as $author_lookup_fault ) {
	$wpdb->author_lookup_fault = $author_lookup_fault;
	$lookup_failure            = $service->replace_draft( 17, 0, 'manual', $canonical_with_author, array(), 3 );
	version_toc_assert(
		is_wp_error( $lookup_failure ) && 'toc_author_storage_unavailable' === $lookup_failure->get_error_code() && null === $wpdb->toc && ! $wpdb->transaction_active,
		'Failed author storage is unavailable, not a missing author; the owned draft transaction is rolled back.'
	);
	version_toc_assert(
		$canonical_with_author === $service->resolve_contributor_metadata( $canonical_with_author ),
		'A failed presentation lookup retains the submitted display credits.'
	);
	$wpdb->last_error = '';
}
$wpdb->author_lookup_fault = '';
version_toc_assert( ! is_wp_error( $canonical_with_author ) && 42 === (int) ( $canonical_with_author[0]['contributors'][0]['author_id'] ?? 0 ) && 'E. Author' === (string) ( $canonical_with_author[0]['contributors'][0]['name'] ?? '' ), 'A canonical contributor may link an author_id with an entry-specific display name.' );
$legacy_contributor = $service->canonicalize_entries( array( array( 'label' => 'Article two', 'target' => array( 'type' => 'pdf', 'page' => 4 ), 'contributors' => array( array( 'name' => 'Legacy Writer', 'role' => 'editor' ) ) ) ) );
version_toc_assert( ! is_wp_error( $legacy_contributor ) && 'Legacy Writer' === (string) ( $legacy_contributor[0]['contributors'][0]['name'] ?? '' ) && ! isset( $legacy_contributor[0]['contributors'][0]['author_id'] ), 'Legacy display-only contributors keep working without an author_id.' );
$unknown_author_write = $service->replace_draft( 17, 0, 'manual', array( array( 'label' => 'Article one', 'target' => array( 'type' => 'pdf', 'page' => 3 ), 'contributors' => array( array( 'role' => 'author', 'author_id' => 999 ) ) ) ), array(), 3 );
version_toc_assert( is_wp_error( $unknown_author_write ) && 'toc_author_not_found' === $unknown_author_write->get_error_code(), 'A draft linking an unknown canonical author is rejected.' );
version_toc_assert( null === $wpdb->toc && array() === $wpdb->toc_author_relations, 'A rejected author reference leaves no draft row or relation behind.' );
$links = $service->collect_canonical_author_links( $canonical_with_author );
version_toc_assert( 1 === count( $links ) && 42 === (int) $links[0]['author_id'] && 'author' === (string) $links[0]['role'], 'Only contributors with a canonical author_id become relation links.' );
$resolved = $service->resolve_contributor_metadata( $canonical_with_author );
version_toc_assert( 'example-author' === (string) ( $resolved[0]['contributors'][0]['author_slug'] ?? '' ) && 'Example Author' === (string) ( $resolved[0]['contributors'][0]['author_name'] ?? '' ), 'Linked contributors resolve to canonical author slug and name.' );
$saved_with_author = $service->replace_draft( 17, 0, 'manual', array( array( 'label' => 'Article one', 'target' => array( 'type' => 'pdf', 'page' => 3 ), 'contributors' => array( array( 'role' => 'author', 'author_id' => 42, 'display_name' => 'E. Author' ) ) ) ), array(), 3 );
version_toc_assert( ! is_wp_error( $saved_with_author ) && 1 === count( $wpdb->toc_author_relations ) && 'draft' === (string) ( $wpdb->toc_author_relations[0]['entry_state'] ?? '' ) && 42 === (int) ( $wpdb->toc_author_relations[0]['author_id'] ?? 0 ), 'A draft write synchronizes the canonical author relation.' );
$published_with_author = $service->publish( 17, 1, 3 );
version_toc_assert( ! is_wp_error( $published_with_author ) && 'published' === $published_with_author['state'], 'A draft with a canonical author publishes.' );
$published_states = array_values( array_unique( array_map( static function ( $row ) { return (string) ( $row['entry_state'] ?? '' ); }, $wpdb->toc_author_relations ) ) );
sort( $published_states );
version_toc_assert( array( 'draft', 'published' ) === $published_states, 'Publication keeps separate draft and published relation row sets.' );
version_toc_assert( 1 === count( $service->get_published_entries_for_author( 42, 50 ) ), 'A current published canonical author link yields one contribution.' );
$published_hash = $wpdb->toc->published_content_hash;
$wpdb->toc->published_content_hash = str_repeat( '0', 64 );
version_toc_assert( array() === $service->get_published_entries_for_author( 42, 50 ), 'A published contribution with a corrupt content hash is suppressed.' );
$wpdb->toc->published_content_hash = $published_hash;
$wpdb->toc_author_relations[1]['author_role'] = 'editor';
version_toc_assert( array() === $service->get_published_entries_for_author( 42, 50 ), 'A normalized relation with a role absent from current JSON is suppressed.' );
$wpdb->toc_author_relations[1]['author_role'] = 'author';
$relation_seed_db                             = $wpdb;
$relation_seed_row                            = array(
	'version_id'   => 17,
	'toc_entry_id' => $wpdb->toc_author_relations[1]['toc_entry_id'],
	'author_role'  => 'author',
	'display_name' => null,
	'item_id'      => 1,
	'item_title'   => 'Synthetic Issue',
	'item_slug'    => 'synthetic-issue',
);
$relation_invoke                              = static function ( array $config = array(), bool $schema_only = false, string $operation = 'contributions', bool $locked = false ) use ( $service, $relation_seed_db ) {
	$db                       = new Version_TOC_Fake_WPDB();
	$db->version              = clone $relation_seed_db->version;
	$db->toc                  = clone $relation_seed_db->toc;
	$db->toc_author_relations = $relation_seed_db->toc_author_relations;
	$db->authors_by_id        = $relation_seed_db->authors_by_id;
	foreach ( $config as $field => $value ) {
		if ( ! in_array( $field, array( 'limit', 'ids', 'author_for_update' ), true ) ) {
			$db->{$field} = $value;
		}
	}
	Version_TOC_Fake_WPDB::bind_global_database( $db );
	if ( $schema_only ) {
		$result = Free_Library_Database::instance()->version_toc_authors_schema_status();
	} elseif ( 'authors' === $operation ) {
		$result = ( new ReflectionMethod( $service, 'load_authors_by_ids' ) )->invoke( $service, array_key_exists( 'ids', $config ) ? $config['ids'] : array( 42 ), array_key_exists( 'author_for_update', $config ) ? $config['author_for_update'] : $locked );
	} elseif ( in_array( $operation, array( 'get_version', 'get_row' ), true ) ) {
		$result = ( new ReflectionMethod( $service, $operation ) )->invoke( $service, 17, $locked );
	} elseif ( 'item' === $operation ) {
		$result = $service->get_item_record( 1 );
	} elseif ( 'published' === $operation ) {
		$result = $service->read_published_entries( 17 );
	} elseif ( 'base_schema' === $operation ) {
		$result = Free_Library_Database::instance()->version_toc_schema_status();
	} elseif ( 'copy' === $operation ) {
		$result = $service->snapshot_course_resource_copy( 17, 18 );
	} else {
		$result = $service->get_published_entries_for_author( 42, $config['limit'] ?? 50 );
	}
	return array(
		'db'          => $db,
		'result'      => $result,
		'replacement' => $GLOBALS['wpdb'] !== $db ? $GLOBALS['wpdb'] : null,
	);
};
$relation_later_reads                         = static function ( Version_TOC_Fake_WPDB $db ): array {
	return array_values( array_filter( $db->queries, static fn( string $query ): bool => str_starts_with( $query, 'SELECT * FROM' ) ) );
};
$relation_no_effects                          = static function ( array $execution, string $label ): void {
	version_toc_assert( 0 === $execution['db']->insert_calls && 0 === $execution['db']->update_calls && array() === array_filter( $execution['db']->queries, static fn( string $query ): bool => 1 === preg_match( '/^(?:INSERT|UPDATE|DELETE|START|COMMIT|ROLLBACK|SAVEPOINT|RELEASE)/', $query ) ), 'Relation reads perform no mutation or transaction controls: ' . $label );
	if ( null !== $execution['replacement'] ) {
		version_toc_assert( array() === $execution['replacement']->queries && array() === $execution['replacement']->prepared, 'A replacement schema/relation driver receives no SQL: ' . $label );
	}
};
foreach ( array( false, true ) as $string_ids ) {
	$row                    = $relation_seed_row;
	$row['version_id']      = $string_ids ? '17' : 17;
	$row['item_id']         = $string_ids ? '1' : 1;
	$row['item_title']      = 'Retained\\Title';
	$row['item_slug']       = 'opaque%2Fslug';
	$row['display_name']    = 'First\\Credit';
	$second                 = $row;
	$second['display_name'] = null;
	$case                   = $relation_invoke(
		array(
			'relation_rows_override' => true,
			'relation_rows'          => array( $row, $second ),
		)
	);
	version_toc_assert( is_array( $case['result'] ) && 2 === count( $case['result'] ) && 17 === $case['result'][0]['version_id'] && 1 === $case['result'][0]['item_id'] && 'RetainedTitle' === $case['result'][0]['item_title'] && 'opaque%2Fslug' === $case['result'][0]['item_slug'] && 'FirstCredit' === $case['result'][0]['display_name'] && '' === $case['result'][1]['display_name'], 'Integer/canonical string identities preserve relation order and existing slash/null formatting.' );
	$prepared = array_values( array_filter( $case['db']->prepared, static fn( array $call ): bool => str_starts_with( $call['query'], 'SELECT r.version_id' ) ) );
	version_toc_assert( ARRAY_A === $case['db']->relation_output && 1 === count( $prepared ) && array( 'wp_free_library_version_toc_authors', 'wp_free_library_item_versions', 'wp_free_library_items', 'wp_free_library_version_tocs', 42, 50 ) === $prepared[0]['args'] && str_contains( $prepared[0]['query'], 'ORDER BY r.version_id ASC, r.id ASC LIMIT %d' ), 'The fixed relation query binds canonical tables, author and default50limit in the existing order.' );
	$relation_no_effects( $case, 'valid-identities' );
}
foreach ( array( array( 0, 1 ), array( -5, 1 ), array( 500, 100 ), array( 50, 50 ) ) as [ $requested_limit, $admitted_limit ] ) {
	$case = $relation_invoke(
		array(
			'limit'                  => $requested_limit,
			'relation_rows_override' => true,
			'relation_rows'          => array_fill( 0, $admitted_limit, $relation_seed_row ),
		)
	);
	version_toc_assert( is_array( $case['result'] ) && count( $case['result'] ) === $admitted_limit, 'Direct-service limit retains the1..100 clamp: ' . $requested_limit );
	$relation_no_effects( $case, 'limit/' . $requested_limit );
}
foreach ( array(
	array(
		'relation_rows_override' => true,
		'relation_rows'          => array(),
	),
	array( 'relation_schema_absent' => true ),
	array( 'relation_schema_partial' => true ),
) as $index => $config ) {
	$case = $relation_invoke( $config );
	version_toc_assert( array() === $case['result'] && array() === $relation_later_reads( $case['db'] ), 'Clean empty/absent/partial relation storage remains an optional empty result: ' . $index );
	$relation_no_effects( $case, 'clean-empty/' . $index );
}
$relation_cases = array();
foreach ( array( 'schema_table_prepare', 'schema_columns_prepare', 'relation_prepare' ) as $point ) {
	foreach ( array( 'false', 'null', 'empty', 'whitespace', 'boolean', 'throw', 'error', 'malformed_error', 'global' ) as $fault ) {
		$relation_cases[] = array( $point . '/' . $fault, array( 'relation_faults' => array( $point => $fault ) ) );
	}
}
foreach ( array( 'schema_table_read', 'schema_columns_read', 'relation_read' ) as $point ) {
	foreach ( array( 'throw', 'error', 'malformed_error', 'global' ) as $fault ) {
		$relation_cases[] = array( $point . '/' . $fault, array( 'relation_faults' => array( $point => $fault ) ) );
	}
}
$relation_cases[] = array( 'schema-table-false', array( 'relation_faults' => array( 'schema_table_read' => 'false' ) ) );
$relation_cases[] = array( 'schema-table-wrong', array( 'relation_faults' => array( 'schema_table_read' => 'wrong_table' ) ) );
$relation_cases[] = array( 'schema-columns-false', array( 'relation_faults' => array( 'schema_columns_read' => 'false' ) ) );
$relation_cases[] = array( 'malformed-initial-diagnostic', array( 'last_error' => false ) );
foreach ( array( false, null, 'rows', new stdClass(), array( 1 => $relation_seed_row ), array_fill( 0, 51, $relation_seed_row ) ) as $index => $rows ) {
	$relation_cases[] = array(
		'list-shape/' . $index,
		array(
			'relation_rows_override' => true,
			'relation_rows'          => $rows,
		),
	);
}
$bad_relation_rows = array( false, null, 'row', new stdClass(), array(), array_values( $relation_seed_row ) );
foreach ( array_keys( $relation_seed_row ) as $field ) {
	$row = $relation_seed_row;
	unset( $row[ $field ] );
	$bad_relation_rows[] = $row;
}
foreach ( array( null, false, true, 0, -1, 17.0, '', '017', '0', '+17', '-17', '17 ', (string) PHP_INT_MAX . '0' ) as $value ) {
	foreach ( array( 'version_id', 'item_id' ) as $field ) {
		$row                 = $relation_seed_row;
		$row[ $field ]       = $value;
		$bad_relation_rows[] = $row;
	}
}
foreach ( array( array( 'item_title', null ), array( 'item_slug', false ), array( 'toc_entry_id', 17 ), array( 'author_role', array() ), array( 'display_name', new stdClass() ) ) as [ $field, $value ] ) {
	$row                 = $relation_seed_row;
	$row[ $field ]       = $value;
	$bad_relation_rows[] = $row;
}
foreach ( $bad_relation_rows as $index => $row ) {
	$relation_cases[] = array(
		'later-row-shape/' . $index,
		array(
			'relation_rows_override' => true,
			'relation_rows'          => array( $relation_seed_row, $row ),
		),
	);
}
foreach ( $relation_cases as [ $label, $config ] ) {
	$case = $relation_invoke( $config );
	version_toc_assert( $case['result'] instanceof WP_Error && 'toc_author_storage_unavailable' === $case['result']->get_error_code() && 'The TOC author storage is unavailable.' === $case['result']->get_error_message() && array( 'status' => 503 ) === $case['result']->get_error_data() && array() === $relation_later_reads( $case['db'] ), 'A required relation failure is finite/status-only and stops before all version/TOC work: ' . $label );
	if ( str_contains( $label, '_prepare/' ) ) {
		$read_point = str_replace( '_prepare', '_read', strstr( $label, '/', true ) );
		version_toc_assert( ! in_array( $read_point, array_column( $case['db']->relation_observations, 'point' ), true ), 'Unadmitted preparation never reaches its native read: ' . $label );
	}
	if ( 'schema_table_read/global' === $label ) {
		version_toc_assert( ! in_array( 'schema_columns_read', array_column( $case['db']->relation_observations, 'point' ), true ) && ! in_array( 'relation_read', array_column( $case['db']->relation_observations, 'point' ), true ), 'First-probe driver drift cannot continue columns or relation reads.' );
	}
	$relation_no_effects( $case, $label );
}
foreach ( array( 'schema_table_read', 'schema_columns_read' ) as $point ) {
	$case = $relation_invoke( array( 'relation_faults' => array( $point => 'global' ) ), true );
	version_toc_assert(
		array(
			'table'        => 'schema_columns_read' === $point,
			'columns'      => false,
			'ready'        => false,
			'probe_failed' => true,
		) === $case['result'],
		'Direct schema drift returns the finite failed bool tuple: ' . $point
	);
	$relation_no_effects( $case, 'direct-schema/' . $point );
}
$schema_ack_cases = array();
foreach ( array( 'schema_table_read', 'schema_columns_read' ) as $point ) {
	foreach ( array( false, null, true, 0, 1.0, '1', -1 ) as $index => $ack ) {
		$schema_ack_cases[] = array( $point . '/ack/' . $index, $point, array( 'schema_native_acks' => array( $point => $ack ) ) );
	}
	foreach ( array( null, false, 'metadata', new stdClass(), array(), array( 1 => (object) array( 'table' => 'wp_free_library_version_toc_authors' ) ) ) as $index => $rows ) {
		$schema_ack_cases[] = array( $point . '/result/' . $index, $point, array( 'schema_native_results' => array( $point => $rows ) ) );
	}
	foreach ( array( false, array( 'Field' => 'id' ), new WP_Error( 'private_metadata', 'private metadata detail' ), new stdClass() ) as $index => $row ) {
		$schema_ack_cases[] = array(
			$point . '/row/' . $index,
			$point,
			array(
				'schema_native_acks'    => array( $point => 1 ),
				'schema_native_results' => array( $point => array( $row ) ),
			),
		);
	}
}
$schema_ack_cases[] = array(
	'table/multiple-native-rows',
	'schema_table_read',
	array(
		'schema_native_acks'    => array( 'schema_table_read' => 2 ),
		'schema_native_results' => array( 'schema_table_read' => array( (object) array( 'table' => 'wp_free_library_version_toc_authors' ), (object) array( 'table' => 'wp_free_library_version_toc_authors' ) ) ),
	),
);
foreach ( array( false, 17, 'unexpected_table' ) as $index => $value ) {
	$schema_ack_cases[] = array( 'table/value/' . $index, 'schema_table_read', array( 'schema_native_results' => array( 'schema_table_read' => array( (object) array( 'table' => $value ) ) ) ) );
}
$schema_ack_cases[] = array(
	'table/extra-column',
	'schema_table_read',
	array(
		'schema_native_results' => array(
			'schema_table_read' => array(
				(object) array(
					'table' => 'wp_free_library_version_toc_authors',
					'extra' => 'unexpected',
				),
			),
		),
	),
);
foreach ( array( false, null, '', array() ) as $index => $value ) {
	$schema_ack_cases[] = array(
		'columns/Field/' . $index,
		'schema_columns_read',
		array(
			'schema_native_acks'    => array( 'schema_columns_read' => 1 ),
			'schema_native_results' => array( 'schema_columns_read' => array( (object) array( 'Field' => $value ) ) ),
		),
	);
}
foreach ( $schema_ack_cases as [ $label, $point, $config ] ) {
	$case = $relation_invoke( $config, true );
	version_toc_assert(
		array(
			'table'        => 'schema_columns_read' === $point,
			'columns'      => false,
			'ready'        => false,
			'probe_failed' => true,
		) === $case['result'] && array() === $relation_later_reads( $case['db'] ),
		'Unadmitted native schema acknowledgment/result is a finite failed probe: ' . $label
	);
	if ( 'schema_table_read' === $point ) {
		version_toc_assert( ! in_array( 'schema_columns_read', array_column( $case['db']->relation_observations, 'point' ), true ), 'Failed native table admission never reaches columns: ' . $label );
	}
	$relation_no_effects( $case, 'native-schema/' . $label );
}
foreach ( array( 'schema_table_read', 'schema_columns_read' ) as $point ) {
	$retained = array( (object) array( 'table' => 'wp_free_library_version_toc_authors' ) );
	$case     = $relation_invoke(
		array(
			'last_result'     => $retained,
			'relation_faults' => array( $point => 'false' ),
		),
		true
	);
	version_toc_assert( true === $case['result']['probe_failed'] && false === $case['result']['ready'] && array_map( 'get_object_vars', $retained ) === array_map( 'get_object_vars', $case['db']->last_result ), 'A false native query with truthy retained metadata is failure, never fresh success or healthy absence: ' . $point );
	$relation_no_effects( $case, 'retained-native-refusal/' . $point );
}
foreach ( array( array( 'relation_schema_absent' => true ), array( 'relation_schema_partial' => true ), array() ) as $index => $config ) {
	$case = $relation_invoke( $config, true );
	version_toc_assert( false === $case['result']['probe_failed'] && ( 0 !== $index ) === $case['result']['table'] && ( 2 === $index ) === $case['result']['ready'], 'Checked native zero/absence, positive partial and complete columns retain readiness semantics: ' . $index );
	$relation_no_effects( $case, 'native-schema-control/' . $index );
}
$empty_columns = $relation_invoke(
	array(
		'schema_native_acks'    => array( 'schema_columns_read' => 0 ),
		'schema_native_results' => array( 'schema_columns_read' => array() ),
	),
	true
);
version_toc_assert(
	array(
		'table'        => true,
		'columns'      => false,
		'ready'        => false,
		'probe_failed' => false,
	) === $empty_columns['result'],
	'A checked native zero-column result is clean incomplete schema, not probe failure.'
);
$relation_no_effects( $empty_columns, 'native-schema-zero-columns' );
$complete_columns   = $case['db']->last_result;
$complete_columns[] = (object) array( 'Field' => 'optional_extra_column' );
$case               = $relation_invoke(
	array(
		'schema_native_acks'    => array( 'schema_columns_read' => count( $complete_columns ) ),
		'schema_native_results' => array( 'schema_columns_read' => $complete_columns ),
	),
	true
);
version_toc_assert( true === $case['result']['ready'] && false === $case['result']['probe_failed'], 'Additional native column metadata is accepted when all required names and the acknowledged count match.' );
$relation_no_effects( $case, 'native-schema-extra-column' );
$case = $relation_invoke( array( 'last_error' => 'stale required-read diagnostic' ) );
version_toc_assert( is_array( $case['result'] ) && 1 === count( $case['result'] ), 'A stale initial string diagnostic is cleared before required schema/read work.' );
foreach ( $case['db']->relation_observations as $observation ) {
	version_toc_assert( '' === $observation['diagnostic'], 'Every required schema/relation native call begins with a clean original diagnostic.' );
}
$relation_id_admission = new ReflectionMethod( $service, 'native_positive_id' );
version_toc_assert( PHP_INT_MAX === $relation_id_admission->invoke( $service, PHP_INT_MAX ) && PHP_INT_MAX === $relation_id_admission->invoke( $service, (string) PHP_INT_MAX ), 'Positive native/canonical maximum IDs stay representable at the finite relation-cell boundary.' );
$required_row_cases = array();
foreach ( array( 'false', 'null', 'empty', 'whitespace', 'boolean', 'throw', 'error', 'malformed_error', 'global' ) as $fault ) {
	$required_row_cases[] = array( 'prepare/' . $fault, 'prepare', $fault, null );
}
foreach ( array( 'false', 'throw', 'error', 'malformed_error', 'global' ) as $fault ) {
	$required_row_cases[] = array( 'read/' . $fault, 'read', $fault, null );
}
foreach ( array( false, null, true, '1', 1.0, -1, 2 ) as $index => $ack ) {
	$required_row_cases[] = array( 'ack/' . $index, 'ack', '', $ack );
}
foreach ( array(
	null,
	false,
	'rows',
	new stdClass(),
	array( 1 => new stdClass() ),
	array(),
	array( false ),
	array(
		array(
			'id'         => 17,
			'version_id' => 17,
		),
	),
	array(
		(object) array(
			'id'         => 18,
			'version_id' => 18,
		),
	),
	array(
		(object) array(
			'id'         => '017',
			'version_id' => '017',
		),
	),
	array(
		(object) array(
			'id'         => true,
			'version_id' => true,
		),
	),
	array( (object) array() ),
) as $index => $rows ) {
	$required_row_cases[] = array( 'rows/' . $index, 'rows', '', $rows );
}
foreach ( array(
	'get_version' => 'version',
	'get_row'     => 'toc',
) as $operation => $prefix ) {
	foreach ( $required_row_cases as $index => [ $label, $kind, $fault, $value ] ) {
		$config = match ( $kind ) {
			'prepare', 'read' => array( 'relation_faults' => array( $prefix . '_' . $kind => $fault ) ),
			'ack' => array( 'schema_native_acks' => array( $prefix . '_read' => $value ) ),
			'rows' => array( 'schema_native_results' => array( $prefix . '_read' => $value ) ),
		};
		$locked  = 0 === $index % 2;
		$case    = $relation_invoke( $config, false, $operation, $locked );
		$code    = 'get_version' === $operation ? 'toc_version_lookup_failed' : 'toc_lookup_failed';
		$message = 'get_version' === $operation ? 'The media version could not be loaded.' : 'The TOC could not be loaded.';
		version_toc_assert( $case['result'] instanceof WP_Error && $code === $case['result']->get_error_code() && $message === $case['result']->get_error_message() && array( 'status' => 503 ) === $case['result']->get_error_data(), 'A required native row failure has fixed status-only lookup semantics: ' . $operation . '/' . $label );
		if ( 'prepare' === $kind ) {
			version_toc_assert( ! in_array( $prefix . '_read', array_column( $case['db']->relation_observations, 'point' ), true ), 'Unadmitted row preparation cannot reach query: ' . $operation . '/' . $label );
		}
		$relation_no_effects( $case, $operation . '/' . $label );
	}
	foreach ( array( false, true ) as $locked ) {
		$row           = clone ( 'get_version' === $operation ? $relation_seed_db->version : $relation_seed_db->toc );
		$field         = 'get_version' === $operation ? 'id' : 'version_id';
		$row->{$field} = '17';
		$case          = $relation_invoke( array( 'schema_native_results' => array( $prefix . '_read' => array( $row ) ) ), false, $operation, $locked );
		version_toc_assert( $case['result'] instanceof stdClass && get_object_vars( $row ) === get_object_vars( $case['result'] ) && 1 === count( $relation_later_reads( $case['db'] ) ) && str_ends_with( $relation_later_reads( $case['db'] )[0], $locked ? ' FOR UPDATE' : '= 17' ), 'Locked/unlocked row queries preserve canonical string identity and every other native cell: ' . $operation );
		$relation_no_effects( $case, $operation . '/valid/' . (int) $locked );
	}
	$case = $relation_invoke(
		array(
			'schema_native_acks'    => array( $prefix . '_read' => 0 ),
			'schema_native_results' => array( $prefix . '_read' => array() ),
		),
		false,
		$operation
	);
	version_toc_assert( 'get_row' === $operation ? null === $case['result'] : ( $case['result'] instanceof WP_Error && 'toc_version_not_found' === $case['result']->get_error_code() && array( 'status' => 404 ) === $case['result']->get_error_data() ), 'Acknowledged zero rows retain clean TOC absence or version-not-found404.' );
	$case = $relation_invoke( array( 'last_error' => false ), false, $operation );
	version_toc_assert( is_wp_error( $case['result'] ) && array() === $case['db']->queries && array() === $case['db']->prepared, 'Malformed initial row diagnostics stop before dependencies: ' . $operation );
	$case = $relation_invoke( array( 'last_error' => 'stale native diagnostic' ), false, $operation );
	version_toc_assert( $case['result'] instanceof stdClass, 'A stale typed row diagnostic is cleared before the required read: ' . $operation );
}
version_toc_assert( 'toc_version_invalid' === $service->get_version_record( 0 )->get_error_code(), 'Nonpositive version input retains its existing invalid400 admission.' );

foreach ( array( 'toc_schema_table_prepare', 'toc_schema_columns_prepare', 'toc_schema_index_prepare', 'toc_schema_table_read', 'toc_schema_columns_read', 'toc_schema_index_read', 'version_read', 'toc_read' ) as $point ) {
	foreach ( array( 'false', 'error', 'malformed_error', 'throw', 'global' ) as $fault ) {
		$case = $relation_invoke( array( 'relation_faults' => array( $point => $fault ) ), false, 'published' );
		version_toc_assert( $case['result'] instanceof WP_Error && array( 'status' => 503 ) === $case['result']->get_error_data() && ( str_starts_with( $point, 'toc_schema_' ) ? 'toc_schema_unavailable' : ( 'version_read' === $point ? 'toc_version_lookup_failed' : 'toc_lookup_failed' ) ) === $case['result']->get_error_code(), 'Required publication reads distinguish finite failures from absence: ' . $point . '/' . $fault );
		$relation_no_effects( $case, 'published/' . $point . '/' . $fault );
	}
}
foreach ( array( array( 'toc_schema_absent' => true ), array( 'partial_toc_schema' => true ), array( 'version' => null ), array( 'toc' => null ) ) as $index => $config ) {
	$case = $relation_invoke( $config, false, 'published' );
	version_toc_assert( null === $case['result'], 'Clean unready/missing version/missing TOC remains absent published navigation: ' . $index );
	$relation_no_effects( $case, 'published/absence/' . $index );
}
foreach ( array( 'version_read', 'toc_read', 'toc_schema_table_read' ) as $point ) {
	$case = $relation_invoke( array( 'relation_faults' => array( $point => 'false' ) ) );
	version_toc_assert( $case['result'] instanceof WP_Error && 'toc_author_storage_unavailable' === $case['result']->get_error_code() && array( 'status' => 503 ) === $case['result']->get_error_data(), 'Contribution projections never cache a failed version/publication as empty: ' . $point );
	$relation_no_effects( $case, 'contribution/publication/' . $point );
}
$index_cases = array(
	array( array(), false, false ),
	array(
		array(
			(object) array(
				'Non_unique'  => '0',
				'Column_name' => 'version_id',
			),
		),
		false,
		true,
	),
	array(
		array(
			(object) array(
				'Non_unique'  => 1,
				'Column_name' => 'version_id',
			),
		),
		false,
		false,
	),
	array(
		array(
			(object) array(
				'Non_unique'  => 0,
				'Column_name' => 'other_id',
			),
		),
		false,
		false,
	),
	array(
		array(
			(object) array(
				'Non_unique'  => 0,
				'Column_name' => 'version_id',
			),
			(object) array(
				'Non_unique'  => 0,
				'Column_name' => 'other_id',
			),
		),
		false,
		false,
	),
	array(
		array(
			(object) array(
				'Non_unique'  => false,
				'Column_name' => 'version_id',
			),
		),
		true,
		false,
	),
	array(
		array(
			(object) array(
				'Non_unique'  => '00',
				'Column_name' => 'version_id',
			),
		),
		true,
		false,
	),
	array(
		array(
			(object) array(
				'Non_unique'  => 0,
				'Column_name' => '',
			),
		),
		true,
		false,
	),
);
foreach ( $index_cases as $index => [ $rows, $failed, $ready ] ) {
	$case = $relation_invoke(
		array(
			'schema_native_acks'    => array( 'toc_schema_index_read' => count( $rows ) ),
			'schema_native_results' => array( 'toc_schema_index_read' => $rows ),
		),
		false,
		'base_schema'
	);
	version_toc_assert( $failed === $case['result']['probe_failed'] && $ready === $case['result']['ready'] && true === $case['result']['table'] && true === $case['result']['columns'], 'Native primary metadata preserves clean zero/composite/nonmatching states and refuses malformed cells: ' . $index );
	$relation_no_effects( $case, 'index-metadata/' . $index );
}
foreach ( array( array(), array( 'native_item_row' => null ), array( 'relation_faults' => array( 'item_read' => 'false' ) ), array( 'relation_faults' => array( 'item_read' => 'global' ) ), array( 'relation_faults' => array( 'item_prepare' => 'false' ) ) ) as $index => $config ) {
	$case = $relation_invoke( $config, false, 'item' );
	version_toc_assert( 0 === $index ? ( $case['result'] instanceof stdClass && 1 === $case['result']->id ) : ( 1 === $index ? null === $case['result'] : ( $case['result'] instanceof WP_Error && 'toc_item_lookup_failed' === $case['result']->get_error_code() && 'The attached item could not be loaded.' === $case['result']->get_error_message() && array( 'status' => 503 ) === $case['result']->get_error_data() ) ), 'Exact item reads retain valid/raw, clean-null and finite failed/drift outcomes: ' . $index );
	version_toc_assert( 'SELECT * FROM %i WHERE id = %d' === $case['db']->prepared[0]['query'] && array( 'wp_free_library_items', 1 ) === $case['db']->prepared[0]['args'] && ! str_contains( implode( '', $case['db']->queries ), 'FOR UPDATE' ), 'Item read binds the exact canonical table/id without a lock.' );
	$relation_no_effects( $case, 'exact-item/' . $index );
}
$author_base = array(
	'ids'           => array( 42, 44 ),
	'authors_by_id' => array(
		44 => array(
			'name' => '',
			'slug' => '',
		),
		42 => array(
			'name' => 'First\\Name',
			'slug' => 'author-42',
		),
	),
);
$case        = $relation_invoke( $author_base, false, 'authors' );
version_toc_assert(
	array(
		42 => array(
			'id'   => 42,
			'name' => 'FirstName',
			'slug' => 'author-42',
		),
		44 => array(
			'id'   => 44,
			'name' => '',
			'slug' => '',
		),
	) === $case['result'],
	'Checked author maps preserve increasing native order, stripslashes and legal empty name/slug cells.'
);
$author_native_rows = array(
	(object) array(
		'id'   => '42',
		'name' => 'Native\\Name',
		'slug' => 'native-42',
	),
	(object) array(
		'id'   => '44',
		'name' => '',
		'slug' => '',
	),
);
$case               = $relation_invoke( array_merge( $author_base, array( 'schema_native_results' => array( 'author_read' => $author_native_rows ) ) ), false, 'authors' );
version_toc_assert( array( 42, 44 ) === array_keys( $case['result'] ) && 42 === $case['result'][42]['id'] && 'NativeName' === $case['result'][42]['name'], 'Canonical numeric-string native IDs become positive integer map keys without altering other cells.' );
$case = $relation_invoke( array( 'ids' => array( 41, 42, 43 ) ), false, 'authors' );
version_toc_assert(
	array(
		42 => array(
			'id'   => 42,
			'name' => 'Example Author',
			'slug' => 'example-author',
		),
	) === $case['result'],
	'A clean requested subset remains a partial checked map for caller-owned author existence validation.'
);
$case = $relation_invoke( array( 'ids' => array( 999 ) ), false, 'authors' );
version_toc_assert( array() === $case['result'] && 1 === count( $case['db']->queries ), 'Acknowledged native zero authors is clean absence.' );
foreach ( array( null, array(), array( 0, -1, '0' ) ) as $empty_ids ) {
	$case = $relation_invoke(
		array(
			'ids'        => $empty_ids,
			'last_error' => false,
		),
		false,
		'authors'
	);
	version_toc_assert( array() === $case['result'] && array() === $case['db']->queries && array() === $case['db']->prepared, 'Empty admitted input returns before driver admission or I/O.' );
}
$case = $relation_invoke( array( 'ids' => array( -4, '3', 2.9, '1', '3', 'not-numeric', 0 ) ), false, 'authors' );
version_toc_assert( array( 'wp_free_library_authors', 1, 2, 3 ) === $case['db']->prepared[0]['args'], 'Existing intval coercion, positive filtering and deduplication precede numeric sorting.' );
$case = $relation_invoke( array( 'ids' => range( 501, 1 ) ), false, 'authors' );
version_toc_assert( 2 === count( $case['db']->prepared ) && array_merge( array( 'wp_free_library_authors' ), range( 1, 400 ) ) === $case['db']->prepared[0]['args'] && array_merge( array( 'wp_free_library_authors' ), range( 401, 501 ) ) === $case['db']->prepared[1]['args'], 'The 400-ID query bound chunks the sorted requested set instead of discarding authors past the 400th.' );
foreach ( array( '', false, 'false', true ) as $lock ) {
	$case = $relation_invoke( array_merge( $author_base, array( 'author_for_update' => $lock ) ), false, 'authors' );
	version_toc_assert( array( 'wp_free_library_authors', 42, 44 ) === $case['db']->prepared[0]['args'] && 'SELECT id, name, slug FROM %i WHERE id IN (%d,%d) ORDER BY id ASC' . ( $lock ? ' FOR UPDATE' : '' ) === $case['db']->prepared[0]['query'] && 1 === count( $case['db']->queries ), 'The fixed SELECT projection, generated bindings and existing lock truthiness remain exact.' );
	$relation_no_effects( $case, 'authors/lock-control' );
}
$author_cases = array();
foreach ( array( 'author_prepare', 'author_read' ) as $point ) {
	foreach ( array( 'false', 'throw', 'error', 'malformed_error', 'global' ) as $fault ) {
		$author_cases[] = array( $point . '/' . $fault, array( 'relation_faults' => array( $point => $fault ) ) );
	}
}
foreach ( array( 'null', 'empty', 'whitespace', 'boolean' ) as $fault ) {
	$author_cases[] = array( 'author_prepare/' . $fault, array( 'relation_faults' => array( 'author_prepare' => $fault ) ) );
}
foreach ( array( false, null, true, '2', 2.0, -1, 3, 0, array() ) as $index => $ack ) {
	$author_cases[] = array( 'ack/' . $index, array( 'schema_native_acks' => array( 'author_read' => $ack ) ) );
}
foreach ( array(
	null,
	false,
	'rows',
	new stdClass(),
	array(),
	array(
		1 => $author_native_rows[0],
		2 => $author_native_rows[1],
	),
	array(
		array(
			'id'   => 42,
			'name' => '',
			'slug' => '',
		),
		$author_native_rows[1],
	),
	array( false, $author_native_rows[1] ),
	array( new WP_Error( 'private_author', 'private native detail' ), $author_native_rows[1] ),
	array( $author_native_rows[0], $author_native_rows[0] ),
	array( $author_native_rows[1], $author_native_rows[0] ),
) as $index => $rows ) {
	$author_cases[] = array( 'result/' . $index, array( 'schema_native_results' => array( 'author_read' => $rows ) ) );
}
foreach ( array( 43, 0, -1, true, 44.0, '044', '+44', '44 ', (string) PHP_INT_MAX . '0' ) as $index => $native_author_id ) {
	$row            = clone $author_native_rows[1];
	$row->id        = $native_author_id;
	$author_cases[] = array( 'native-id/' . $index, array( 'schema_native_results' => array( 'author_read' => array( $author_native_rows[0], $row ) ) ) );
}
foreach ( array( 'id', 'name', 'slug' ) as $field ) {
	$row = clone $author_native_rows[1];
	unset( $row->{$field} );
	$author_cases[] = array( 'missing/' . $field, array( 'schema_native_results' => array( 'author_read' => array( $author_native_rows[0], $row ) ) ) );
}
foreach ( array( array( 'name', null ), array( 'name', array() ), array( 'slug', false ), array( 'slug', 44 ) ) as [ $field, $value ] ) {
	$row            = clone $author_native_rows[1];
	$row->{$field}  = $value;
	$author_cases[] = array( 'native-cell/' . $field, array( 'schema_native_results' => array( 'author_read' => array( $author_native_rows[0], $row ) ) ) );
}
$author_cases[] = array( 'initial-diagnostic', array( 'last_error' => false ) );
foreach ( $author_cases as [ $label, $config ] ) {
	$case = $relation_invoke( array_merge( $author_base, $config ), false, 'authors' );
	version_toc_assert( $case['result'] instanceof WP_Error && 'toc_author_storage_unavailable' === $case['result']->get_error_code() && 'The TOC author storage is unavailable.' === $case['result']->get_error_message() && array( 'status' => 503 ) === $case['result']->get_error_data(), 'Malformed author read outcomes never escape as partial maps or missing-author400: ' . $label );
	if ( str_starts_with( $label, 'author_prepare/' ) || 'initial-diagnostic' === $label ) {
		version_toc_assert( ! in_array( 'author_read', array_column( $case['db']->relation_observations, 'point' ), true ) && array() === $case['db']->queries, 'Refused author preparation/driver state stops before native query: ' . $label );
	} else {
		version_toc_assert( 1 === count( $case['db']->queries ), 'Author read uncertainty never retries or performs later work: ' . $label );
	}
	$relation_no_effects( $case, 'authors/' . $label );
}
$case = $relation_invoke( array_merge( $author_base, array( 'last_error' => 'stale inherited author diagnostic' ) ), false, 'authors' );
version_toc_assert( is_array( $case['result'] ) && 2 === count( $case['result'] ), 'A typed inherited diagnostic is cleared before the author read dependencies.' );
foreach ( $case['db']->relation_observations as $observation ) {
	version_toc_assert( '' === $observation['diagnostic'], 'Each admitted author prepare/query starts with a clean original diagnostic.' );
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-course-resource-copy-service.php';
$copy_source                     = clone $relation_seed_db->version;
$copy_source->id                 = 17;
$copy_source->item_id            = 1;
$copy_source->readiness_status   = 'ready';
$copy_source->language_code      = 'en';
$copy_source->timeline_group     = 'original';
$copy_version                    = clone $copy_source;
$copy_version->id                = 18;
$copy_version->item_id           = 0;
$copy_version->author_id         = 9;
$copy_version->source_version_id = null;
$copy_version->version_role      = 'main';
$copy_version->provider_managed  = 0;
$copy_claim                      = array(
	'contract_version'   => 1,
	'course_id'          => 61,
	'resource_id'        => 71,
	'source_item_id'     => 1,
	'source_version_id'  => 17,
	'actor_id'           => 9,
	'source_fingerprint' => $service->source_fingerprint( $copy_source ),
);
$copy_version->source_metadata   = '{"lms_resource_copy_claim":{"contract_version":1,"course_id":61,"resource_id":71,"source_item_id":1,"source_version_id":17,"actor_id":9,"source_fingerprint":"' . $copy_claim['source_fingerprint'] . '"}}';
version_toc_assert( Free_Library_Course_Resource_Copy_Service::working_claim( $copy_version, 61 ) === $copy_claim, 'The real passive copy dependency admits the parent-specified exact synthetic claim before fault injection.' );
foreach ( array( 'version_read', 'toc_read' ) as $point ) {
	foreach ( array( 'false', 'global' ) as $fault ) {
		$case         = $relation_invoke(
			array(
				'version'             => $copy_source,
				'native_version_rows' => array(
					17 => $copy_source,
					18 => $copy_version,
				),
				'transaction_active'  => true,
				'relation_faults'     => array( $point => $fault ),
			),
			false,
			'copy'
		);
		$queries      = $case['db']->queries;
		$source_reads = array_values( array_filter( $queries, static fn( string $query ): bool => str_starts_with( $query, 'SELECT * FROM' ) ) );
		version_toc_assert( $case['result'] instanceof WP_Error && 'toc_copy_unavailable' === $case['result']->get_error_code() && ( 'version_read' === $point ? 1 : 3 ) === count( $source_reads ) && ! str_contains( implode( '\n', $source_reads ), 'WHERE version_id = 18' ) && true === $case['db']->transaction_active && 0 === $case['db']->insert_calls && 0 === $case['db']->update_calls, 'A failed first source version/TOC read short-circuits copy lookup while retaining caller ownership: ' . $point . '/' . $fault );
		$controls = array_values( array_filter( $queries, static fn( string $query ): bool => 1 === preg_match( '/^(?:START|COMMIT|ROLLBACK|SAVEPOINT|RELEASE|INSERT|UPDATE|DELETE)/', $query ) ) );
		version_toc_assert( 2 === count( $controls ) && str_starts_with( $controls[0], 'SAVEPOINT ' ) && str_starts_with( $controls[1], 'RELEASE SAVEPOINT ' ) && array_search( $controls[1], $queries, true ) < array_search( $source_reads[0], $queries, true ), 'Copy failure preserves only the established caller SAVEPOINT/RELEASE prefix and adds no later controls or DML.' );
		if ( null !== $case['replacement'] ) {
			version_toc_assert( array() === $case['replacement']->queries && array() === $case['replacement']->prepared, 'Copy refusal never directs work to a replacement connection.' );
		}
	}
}
Version_TOC_Fake_WPDB::bind_global_database( $relation_seed_db );
$wpdb->queries = array();
$normal_read   = new ReflectionMethod( Free_Library_Version_TOC_Service::class, 'validate_author_ids_exist' );
$normal_read->invoke( $service, array( array( 'author_id' => 42 ) ), false );
version_toc_assert( false === (bool) array_filter( $wpdb->queries, static function ( $query ) { return false !== strpos( $query, 'FOR UPDATE' ) && false !== strpos( $query, 'free_library_authors' ); } ), 'Normal author metadata reads remain nonlocking.' );
$wpdb->queries = array();
$locked_write  = $normal_read->invoke( $service, array( array( 'author_id' => 42 ) ), true );
version_toc_assert(
	true === $locked_write && (bool) array_filter(
		$wpdb->queries,
		static function ( $query ) {
			return false !== strpos( $query, 'FOR UPDATE' ) && false !== strpos( $query, 'free_library_authors' );
		}
	),
	'TOC write validation locks canonical authors.'
);
$publish_author_preimage = get_object_vars( $wpdb->toc );
foreach ( array( 'false', 'throw' ) as $author_lookup_fault ) {
	$wpdb->author_lookup_fault = $author_lookup_fault;
	$publish_author_failure    = $service->publish( 17, 2, 3 );
	version_toc_assert( $publish_author_failure instanceof WP_Error && 'toc_author_storage_unavailable' === $publish_author_failure->get_error_code() && array( 'status' => 503 ) === $publish_author_failure->get_error_data() && get_object_vars( $wpdb->toc ) === $publish_author_preimage && ! $wpdb->transaction_active, 'Required publication validation preserves storage failure and the published preimage rather than inventing a missing author.' );
	$wpdb->last_error = '';
}
$wpdb->author_lookup_fault = '';
$wpdb->authors_by_id       = array();
$replay_deleted_author     = $service->publish( 17, 2, 3 );
version_toc_assert( is_wp_error( $replay_deleted_author ) && 'toc_author_not_found' === $replay_deleted_author->get_error_code(), 'Publication exact replay refuses a draft whose canonical author was deleted.' );
$wpdb->authors_by_id = array( 42 => array( 'name' => 'Example Author', 'slug' => 'example-author' ) );
version_toc_assert( array() === $service->get_published_entries_for_author( 0 ), 'Author contribution lookup fails closed for a non-positive author.' );
version_toc_assert( array() === $service->get_published_entries_for_author( 999 ), 'Author contribution lookup returns nothing for an author with no published relations.' );
$deleted_with_author = $service->delete( 17 );
version_toc_assert( ! is_wp_error( $deleted_with_author ) && true === $deleted_with_author && array() === $wpdb->toc_author_relations, 'TOC deletion cleans up canonical author relations.' );
version_toc_assert( in_array( 'free_library_navigation_' . $service->source_fingerprint( $wpdb->version ), $GLOBALS['deleted_options'], true ), 'TOC deletion removes the derived navigation cache option with the version.' );

// Author toc_contributions stay policy-gated and entry-scoped; SEO keeps entry authorship on Article parts.
$authors_controller_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-authors-controller.php' );
version_toc_assert( false !== strpos( $authors_controller_source, "'toc_contributions'" ) && false !== strpos( $authors_controller_source, 'get_published_toc_contributions' ) && false !== strpos( $authors_controller_source, 'decide_item_metadata_view' ), 'Author responses expose policy-gated entry-level toc_contributions.' );
$router_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-router.php' );
version_toc_assert( false !== strpos( $router_source, "'hasPart'" ) && false !== strpos( $router_source, 'toc_entry_articles_for_item' ) && 1 === preg_match( "/'@type'\s*=>\s*'Article'/", $router_source ), 'Item SEO exposes TOC entry authorship through hasPart Article parts.' );
version_toc_assert( false !== strpos( $router_source, "'editor'" ) && false !== strpos( $router_source, "'translator'" ) && false !== strpos( $router_source, "'contributor'" ), 'Item SEO keeps editor, translator, and contributor roles off the whole-issue author claim.' );

// Author contribution projection batches version, TOC and author reads across
// versions while still verifying every publication fingerprint and hash.
$batch_db        = new Version_TOC_Fake_WPDB();
$batch_entries_1 = $service->canonicalize_entries(
	array(
		array(
			'label'        => 'Article One',
			'contributors' => array( array( 'role' => 'author', 'author_id' => 42, 'display_name' => 'A. One' ) ),
			'target'       => array( 'type' => 'pdf', 'page' => 2 ),
		),
	)
);
$batch_entries_2 = $service->canonicalize_entries(
	array(
		array(
			'label'        => 'Article Two',
			'contributors' => array( array( 'role' => 'author', 'author_id' => 42, 'display_name' => 'A. Two' ) ),
			'target'       => array( 'type' => 'pdf', 'page' => 5 ),
		),
	)
);
$batch_json_1    = json_encode( $batch_entries_1, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
$batch_json_2    = json_encode( $batch_entries_2, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
$batch_db->version = (object) array(
	'id'                => 21,
	'item_id'           => 701,
	'source_type'       => 'local_file',
	'source_value'      => 'private/one.pdf',
	'source_hash'       => str_repeat( 'a', 64 ),
	'is_encrypted'      => 0,
	'file_type'         => 'pdf',
	'original_filename' => 'one.pdf',
	'readiness_status'  => 'ready',
);
$batch_db->extra_tocs[22] = (object) array(
	'version_id'                   => 22,
	'content_revision'             => 2,
	'published_json'               => $batch_json_2,
	'published_source_kind'        => 'manual',
	'published_source_fingerprint' => '',
	'published_content_hash'       => hash( 'sha256', $batch_json_2 ),
	'published_by'                 => 3,
	'published_at'                 => '2026-12-17 10:00:00',
);
$batch_db->native_version_rows[22] = (object) array(
	'id'                => 22,
	'item_id'           => 702,
	'source_type'       => 'local_file',
	'source_value'      => 'private/two.pdf',
	'source_hash'       => str_repeat( 'c', 64 ),
	'is_encrypted'      => 0,
	'file_type'         => 'pdf',
	'original_filename' => 'two.pdf',
	'readiness_status'  => 'ready',
);
$batch_db->toc = (object) array(
	'version_id'                   => 21,
	'content_revision'             => 1,
	'published_json'               => $batch_json_1,
	'published_source_kind'        => 'manual',
	'published_source_fingerprint' => $service->source_fingerprint( $batch_db->version ),
	'published_content_hash'       => hash( 'sha256', $batch_json_1 ),
	'published_by'                 => 3,
	'published_at'                 => '2026-12-17 09:00:00',
);
$batch_db->extra_tocs[22]->published_source_fingerprint = $service->source_fingerprint( $batch_db->native_version_rows[22] );
foreach ( array( 21 => $batch_entries_1, 22 => $batch_entries_2 ) as $batch_version_id => $batch_tree_entries ) {
	foreach ( $service->collect_canonical_author_links( $batch_tree_entries ) as $batch_link ) {
		$batch_db->toc_author_relations[] = array(
			'version_id'   => $batch_version_id,
			'toc_entry_id' => $batch_link['toc_entry_id'],
			'author_id'    => $batch_link['author_id'],
			'author_role'  => $batch_link['role'],
			'entry_state'  => 'published',
			'display_name' => $batch_link['display_name'],
			'item_id'      => 21 === $batch_version_id ? 701 : 702,
		);
	}
}
$batch_db->authors_by_id = array( 42 => array( 'name' => 'Example Author', 'slug' => 'example-author' ) );
Version_TOC_Fake_WPDB::bind_global_database( $batch_db );
$batch_db->queries   = array();
$batch_db->prepared  = array();
$batch_result        = $service->get_published_entries_for_author( 42, 50 );
$normalized_queries  = array_map( static fn( string $query ): string => str_replace( array( '`', '\\' ), '', $query ), $batch_db->queries );
$batch_version_reads = array_values( array_filter( $normalized_queries, static fn( string $query ): bool => str_starts_with( $query, 'SELECT * FROM wp_free_library_item_versions WHERE id IN (' ) ) );
$batch_toc_reads     = array_values( array_filter( $normalized_queries, static fn( string $query ): bool => str_starts_with( $query, 'SELECT * FROM wp_free_library_version_tocs WHERE version_id IN (' ) ) );
$batch_author_reads  = array_values( array_filter( $normalized_queries, static fn( string $query ): bool => str_contains( $query, 'FROM wp_free_library_authors WHERE id IN (' ) ) );
$batch_schema_reads  = array_values( array_filter( $normalized_queries, static fn( string $query ): bool => str_starts_with( $query, 'SHOW TABLES' ) && str_contains( $query, 'version_tocs' ) && ! str_contains( $query, 'version_toc_authors' ) ) );
version_toc_assert( is_array( $batch_result ) && 2 === count( $batch_result ) && 'Article One' === $batch_result[0]['entry_label'] && 'Article Two' === $batch_result[1]['entry_label'], 'One canonical author lookup returns both verified published contributions in relation order.' );
version_toc_assert( 1 === count( $batch_version_reads ) && 1 === count( $batch_toc_reads ), 'Version and TOC rows are loaded in one bounded query each regardless of the number of versions.' );
version_toc_assert( 1 === count( $batch_author_reads ) && 1 === count( $batch_schema_reads ), 'The author metadata query and base TOC schema probe run once for the complete contribution projection.' );
$batch_missing_version = array_values( array_filter( $normalized_queries, static fn( string $query ): bool => str_contains( $query, 'wp_free_library_item_versions WHERE id =' ) || str_contains( $query, 'wp_free_library_version_tocs WHERE version_id =' ) ) );
version_toc_assert( array() === $batch_missing_version, 'The batched contribution path performs no per-version version or TOC row query.' );

echo "Version TOC service tests passed.\n";
