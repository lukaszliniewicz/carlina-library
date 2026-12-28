<?php

declare( strict_types=1 );

// Standalone share-token contract for the document-resource descriptor.
// No WordPress, no network. Run with:
// php tests/document-resource-share-token.test.php

define( 'ABSPATH', __DIR__ . '/' );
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
function get_current_user_id() {
	return (int) $GLOBALS['st_current_user']; }
function rest_url( $path = '' ) {
	return 'https://example.test/wp-json/' . ltrim( (string) $path, '/' ); }
function add_query_arg( $query, $url ) {
	$sep = false === strpos( (string) $url, '?' ) ? '?' : '&';
	return (string) $url . $sep . http_build_query( (array) $query );
}
function wp_http_validate_url( $url ) {
	$url = trim( (string) $url );
	if ( 0 === strpos( $url, 'https://' ) || 0 === strpos( $url, 'http://' ) ) {
		return $url;
	}
	return false;
}
function free_library_normalize_language_code( $input, $fallback = 'en' ) {
	if ( ! is_scalar( $input ) || '' === trim( (string) $input ) ) {
		return $fallback;
	}
	return strtolower( trim( (string) $input ) );
}
function free_library_get_item_permalink( $id_or_slug ) {
	return 'https://example.test/items/' . (string) $id_or_slug;
}
function free_library_get_catalogue_url() {
	return 'https://example.test/library'; }
function free_library_user_can_edit_item( $item_or_id, $params = array(), $user_id = 0 ) {
	unset( $params, $user_id );
	$id = is_object( $item_or_id ) ? (int) ( $item_or_id->id ?? 0 ) : (int) $item_or_id;
	return in_array( $id, $GLOBALS['st_editable'], true );
}
// Canonical bearer helper mirror: header wins, param retained for embeds.
function free_library_get_request_share_token( $request, $param = 'share_token', $header = 'X-Free-Library-Share-Token' ) {
	$value = method_exists( $request, 'get_header' ) ? $request->get_header( $header ) : null;
	if ( ! is_string( $value ) || '' === trim( $value ) ) {
		$value = method_exists( $request, 'get_param' ) ? $request->get_param( $param ) : null;
	}
	if ( ! is_string( $value ) ) {
		return '';
	}
	return trim( $value );
}

final class Free_Library_Media_Capability {
	public static function issue( $item, $action, $resource_type, $resource_id, $ttl = 0, $now = null, $share_token = '' ) {
		unset( $ttl, $now );
		$GLOBALS['st_capability_token'] = $share_token;
		$id                             = is_object( $item ) ? (int) ( $item->id ?? 0 ) : 0;
		if ( $id <= 0 || '' === (string) $action || (int) $resource_id <= 0 ) {
			return '';
		}
		if ( array_key_exists( 'st_capability_override', $GLOBALS ) ) {
			return $GLOBALS['st_capability_override'];
		}
		return 'testcap-' . $action . '-' . (int) $resource_id;
	}
}

final class Free_Library_Database {
	public static function instance() {
		return new self(); }
	public function get_table_name( $name ) {
		$map = array(
			'items'                     => 'wp_free_library_items',
			'item_versions'             => 'wp_free_library_item_versions',
			'item_author_relationships' => 'wp_free_library_item_author_relationships',
			'authors'                   => 'wp_free_library_authors',
		);
		return $map[ $name ] ?? ( 'wp_free_library_' . $name );
	}
}

final class Free_Library_Policy_Service {
	/** Nobody is limited here, unless a test says so (ADR-0220). */
	public static function conceals_item( $item, int $user = 0 ): bool {
		return ! empty( $GLOBALS['st_conceals'] );
	}
	private static function granted( $item, $share_token ) {
		$item = is_array( $item ) ? (object) $item : $item;
		if ( ! empty( $item->lms_owned ) ) {
			return false; // LMS fail-closed: token never bypasses.
		}
		if ( 'public' === (string) ( $item->visibility ?? 'public' ) ) {
			return true;
		}
		$presented = ( is_string( $share_token ) || is_numeric( $share_token ) ) ? (string) $share_token : '';
		$stored    = (string) ( $item->sharing_token ?? '' );
		return '' !== $presented && '' !== $stored && hash_equals( $stored, $presented );
	}
	public static function decide_item_metadata_view( $item, $share_token = '' ) {
		return self::decision( 'metadata', $item, $share_token );
	}
	public static function decide_item_content_read( $item, $share_token = '' ) {
		return self::decision( 'read', $item, $share_token );
	}
	public static function decide_item_content_download( $item, $share_token = '' ) {
		return self::decision( 'download', $item, $share_token );
	}
	/**
	 * Returns the ordinary decision or an injected provider result.
	 *
	 * @param string $operation Policy operation.
	 * @param object $item Item row.
	 * @param mixed  $share_token Presented bearer.
	 * @return mixed Provider decision under test.
	 */
	private static function decision( $operation, $item, $share_token ) {
		$decision                     = array( 'allowed' => self::granted( $item, $share_token ) );
		$GLOBALS['st_policy_calls'][] = array( $operation, (int) ( $item->id ?? 0 ), (string) $share_token );
		$override                     = $GLOBALS['st_policy_override'] ?? null;
		return is_callable( $override ) ? $override( $operation, $item, $share_token, $decision ) : $decision;
	}
}

final class Free_Library_Bibliography_Service {
	/**
	 * Number of bibliography reads.
	 *
	 * @var int
	 */
	public static $calls = 0;
	/**
	 * Return the canonical relation types.
	 *
	 * @return string[] Relation type names.
	 */
	public static function relation_types() {
		return array( 'translation_of', 'edition_of', 'revision_of', 'excerpt_of', 'adaptation_of' );
	}
	public static function language_codes_from_extra( $extra ) {
		unset( $extra );
		return null; }
	public static function rights_from_extra( $extra ) {
		unset( $extra );
		return null;
	}

	public static function provenance_from_extra( $extra ) {
		unset( $extra );
		return array(
			'prepared_by'   => '',
			'supplied_by'   => '',
			'authorisation' => array(
				'basis'    => '',
				'issuer'   => '',
				'evidence' => '',
			),
			'review_scope'  => '',
		);
	}
	public static function get_bibliography( $item_id ) {
		++self::$calls;
		if ( ! empty( $GLOBALS['st_bibliography_throws'] ) ) {
			throw new RuntimeException( 'synthetic bibliography read failure' );
		}
		if ( array_key_exists( 'st_bibliography_override', $GLOBALS ) ) {
			return $GLOBALS['st_bibliography_override'];
		}
		$relations = array();
		foreach ( $GLOBALS['st_relations'] as $edge ) {
			if ( (int) $edge['parent'] === (int) $item_id ) {
				$relations[] = array(
					'relation_type'  => $edge['type'],
					'source_item_id' => (int) $edge['child'],
				);
			}
		}
		return array( 'relations' => $relations );
	}

	/**
	 * Group members through the fixture's group query, then the fixture's
	 * edge relatives when the caller asks for them.
	 *
	 * @param int    $item_id           Item whose relatives are read.
	 * @param string $group_id          Stored translation group.
	 * @param bool   $include_relations Whether edge relatives are wanted.
	 * @return list<int>|WP_Error
	 */
	public static function translation_relative_ids( int $item_id, string $group_id, bool $include_relations = true ) {
		global $wpdb;
		$GLOBALS['st_relative_reads'][] = $include_relations;
		$ids                            = array();
		if ( '' !== $group_id ) {
			$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM wp_free_library_items WHERE translation_group_id = %s AND id != %d AND status = 'publish' LIMIT 50", $group_id, $item_id ) );
			if ( ! empty( $wpdb->last_error ) || ! is_array( $ids ) ) {
				return new WP_Error( 'bibliography_relations_unavailable', 'unavailable', array( 'status' => 500 ) );
			}
		}
		if ( $include_relations ) {
			$ids = array_merge( $ids, $GLOBALS['st_edge_relative_ids'] ?? array() );
		}
		return array_values( array_unique( array_map( 'intval', $ids ) ) );
	}
}

final class Share_Token_Test_DB {
	public $last_error = '';
	/**
	 * Group-item queries made by the fixture.
	 *
	 * @var int
	 */
	public $group_query_calls = 0;
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $arg ) {
			$replacement = is_int( $arg ) || ( is_string( $arg ) && preg_match( '/^-?\d+$/', $arg ) )
				? (string) (int) $arg
				: "'" . addslashes( (string) $arg ) . "'";
			$query       = preg_replace( '/%[ds]/', $replacement, $query, 1 );
		}
		return $query;
	}
	private function flat( $query ) {
		return preg_replace( '/\s+/', ' ', trim( (string) $query ) ); }
	public function get_row( $query ) {
		$sql              = $this->flat( $query );
		$this->last_error = '';
		if ( preg_match( '/FROM (\S+) WHERE id = (\d+)/', $sql, $m ) && false !== strpos( $m[1], 'free_library_items' ) ) {
			$id = (int) $m[2];
			return isset( $GLOBALS['st_items'][ $id ] ) ? (object) $GLOBALS['st_items'][ $id ] : null;
		}
		return null;
	}
	public function get_results( $query, $output = 'OBJECT' ) {
		unset( $output );
		$sql              = $this->flat( $query );
		$this->last_error = '';
		if ( preg_match( '/FROM \S*free_library_items\S* WHERE id IN \(([^)]+)\)/', $sql, $m ) ) {
			$rows = array();
			foreach ( array_map( 'intval', explode( ',', $m[1] ) ) as $item_id ) {
				if ( isset( $GLOBALS['st_items'][ $item_id ] ) ) {
					$rows[] = (object) $GLOBALS['st_items'][ $item_id ];
				}
			}
			return $rows;
		}
		if ( preg_match( '/WHERE (?:r\.)?item_id = (\d+)/', $sql, $m ) && false !== strpos( $sql, 'free_library_item_author_relationships' ) ) {
			return array();
		}
		if ( false !== strpos( $sql, 'free_library_item_versions' ) && preg_match( '/item_id = (\d+)/', $sql, $m ) ) {
			$out = array();
			foreach ( $GLOBALS['st_versions'] as $row ) {
				if ( (int) $row['item_id'] === (int) $m[1] ) {
					$out[] = $row;
				}
			}
			return $out;
		}
		return array();
	}
	public function get_col( $query ) {
		$sql              = $this->flat( $query );
		$this->last_error = '';
		if ( preg_match( "/WHERE translation_group_id = '([^']+)' AND id != (\d+)/", $sql ) ) {
			++$this->group_query_calls;
			return $GLOBALS['st_group_ids'];
		}
		return array();
	}
	public function get_var( $query ) {
		unset( $query );
		$this->last_error = '';
		return null; }
}

final class Fake_Share_Request implements ArrayAccess {
	public $params;
	public $headers;
	public function __construct( array $params = array(), array $headers = array() ) {
		$this->params  = $params;
		$this->headers = $headers;
	}
	public function get_param( $key ) {
		return $this->params[ $key ] ?? null; }
	public function get_header( $key ) {
		return $this->headers[ $key ] ?? ''; }
	public function offsetExists( $offset ): bool {
		return isset( $this->params[ $offset ] ); }
	public function offsetGet( $offset ): mixed {
		return $this->params[ $offset ] ?? null; }
	public function offsetSet( $offset, $value ): void {
		$this->params[ $offset ] = $value; }
	public function offsetUnset( $offset ): void {
		unset( $this->params[ $offset ] ); }
}

require_once __DIR__ . '/../free-library/includes/services/class-free-library-document-resource-service.php';

$GLOBALS['st_pass'] = 0;
$GLOBALS['st_fail'] = 0;
function st_assert( $condition, $message ) {
	if ( $condition ) {
		++$GLOBALS['st_pass'];
	} else {
		++$GLOBALS['st_fail'];
		fwrite( STDERR, "FAIL: {$message}\n" );
	}
}
function st_status( $error ) {
	$data = $error instanceof WP_Error ? $error->get_error_data() : null;
	return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
}
function st_reset() {
	$GLOBALS['st_current_user']               = 0; // anonymous bearer caller.
	$GLOBALS['st_editable']                   = array();
	$GLOBALS['st_items']                      = array();
	$GLOBALS['st_versions']                   = array();
	$GLOBALS['st_relations']                  = array();
	$GLOBALS['st_group_ids']                  = array();
	$GLOBALS['st_policy_calls']               = array();
	$GLOBALS['st_bibliography_throws']        = false;
	Free_Library_Bibliography_Service::$calls = 0;
	$GLOBALS['st_capability_token']           = null;
	unset( $GLOBALS['st_policy_override'], $GLOBALS['st_capability_override'], $GLOBALS['st_bibliography_override'] );
	$GLOBALS['wpdb'] = new Share_Token_Test_DB();
}

function st_item( $id, array $overrides = array() ) {
	$GLOBALS['st_items'][ (int) $id ] = array_merge(
		array(
			'id'                   => (int) $id,
			'title'                => 'Item ' . (int) $id,
			'slug'                 => 'item-' . (int) $id,
			'status'               => 'publish',
			'visibility'           => 'private',
			'author_id'            => 7,
			'sharing_token'        => '',
			'content_revision'     => 1,
			'language_code'        => 'en',
			'date_display'         => '',
			'translation_group_id' => '',
			'extra_data'           => '',
		),
		$overrides
	);
}
function st_version( $id, $item_id, array $overrides = array() ) {
	$GLOBALS['st_versions'][] = array_merge(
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

// 1. Valid bearer unlocks a private item: metadata plus content URLs.
st_reset();
st_item( 200, array( 'sharing_token' => 'secret-abc' ) );
st_version( 2001, 200 );
$ok = Free_Library_Document_Resource_Service::describe( 200, 0, array(), 'view', 'secret-abc' );
st_assert( ! is_wp_error( $ok ), 'valid bearer describes private item' );
st_assert( false === $ok['metadata_only'] && 1 === count( $ok['versions'] ), 'bearer grants content, not metadata-only' );
st_assert( 'https://example.test/library/reader/2001' === $ok['versions'][0]['reader_url'], 'reader URL minted for bearer' );
st_assert( false !== strpos( (string) $ok['versions'][0]['download_url'], 'media_cap=testcap-download-2001' ), 'capability download minted for bearer' );
st_assert( 'secret-abc' === $GLOBALS['st_capability_token'], 'download issuance privately receives the canonical request credential' );

// 2. Missing bearer denied; revoked/wrong bearer denied.
st_assert( is_wp_error( Free_Library_Document_Resource_Service::describe( 200, 0 ) ) && 403 === st_status( Free_Library_Document_Resource_Service::describe( 200, 0 ) ), 'missing bearer 403' );
$wrong = Free_Library_Document_Resource_Service::describe( 200, 0, array(), 'view', 'wrong-token' );
st_assert( is_wp_error( $wrong ) && 403 === st_status( $wrong ), 'wrong bearer 403' );
$revoked = Free_Library_Document_Resource_Service::describe( 200, 0, array(), 'view', 'secret-old' );
st_assert( is_wp_error( $revoked ) && 403 === st_status( $revoked ), 'revoked bearer 403' );

// 3. Bearer never echoes in the descriptor.
$flat = wp_json_encode_test( $ok );
st_assert( false === strpos( $flat, 'secret-abc' ), 'bearer not echoed in descriptor' );
st_assert( ! array_key_exists( 'share_token', $ok ), 'no share_token descriptor field' );
function wp_json_encode_test( $data ) {
	return json_encode( $data ); }

// 4. View bearer never grants edit context.
$edit = Free_Library_Document_Resource_Service::describe( 200, 0, array(), 'edit', 'secret-abc' );
st_assert( is_wp_error( $edit ) && 403 === st_status( $edit ), 'bearer plus edit context stays 403 without edit rights' );

// 5. No broad granting: a foreign-owned private related item stays hidden
// even when the target bearer is valid.
st_reset();
st_item( 200, array( 'sharing_token' => 'secret-abc' ) );
st_version( 2001, 200 );
st_item(
	201,
	array(
		'author_id'     => 99,
		'sharing_token' => 'other-secret',
	)
); // foreign owner.
st_item(
	202,
	array(
		'visibility' => 'public',
		'author_id'  => 99,
	)
);
$GLOBALS['st_relations'] = array(
	array(
		'parent' => 200,
		'child'  => 201,
		'type'   => 'translation_of',
	),
	array(
		'parent' => 200,
		'child'  => 202,
		'type'   => 'translation_of',
	),
);
$gated                   = Free_Library_Document_Resource_Service::describe( 200, 0, array(), 'view', 'secret-abc' );
st_assert( ! is_wp_error( $gated ), 'gated target still describes' );
$gated_ids = array_column( $gated['related_items'], 'item_id' );
st_assert( ! in_array( 201, $gated_ids, true ), 'foreign private related never inherits target bearer' );
st_assert( in_array( 202, $gated_ids, true ), 'public related still listed' );

// An exact bibliography 403 omits directed candidates but still reads group candidates.
st_reset();
st_item(
	203,
	array(
		'sharing_token'        => 'secret-abc',
		'translation_group_id' => 'bearer-group',
	)
);
st_item(
	204,
	array(
		'sharing_token'        => 'secret-abc',
		'translation_group_id' => 'bearer-group',
	)
);
// 205 is linked to 203 only by a translation_of edge, which the 403 keeps hidden.
st_item( 205, array( 'sharing_token' => 'secret-abc' ) );
$GLOBALS['st_bibliography_override'] = new WP_Error( 'bibliography_forbidden', 'Unavailable.', array( 'status' => 403 ) );
$GLOBALS['st_group_ids']             = array( '204' );
$GLOBALS['st_edge_relative_ids']     = array( 205 );
$GLOBALS['st_relative_reads']        = array();
$same_owner                          = Free_Library_Document_Resource_Service::describe( 203, 0, array(), 'view', 'secret-abc' );
st_assert(
	! is_wp_error( $same_owner ) && array( 204 ) === array_column( $same_owner['related_items'], 'item_id' ) && 'group' === $same_owner['related_items'][0]['relation'],
	'exact bibliography 403 omits directed edges while retaining group summaries'
);
st_assert( array( false ) === $GLOBALS['st_relative_reads'], 'exact bibliography 403 asks for group relatives only' );
unset( $GLOBALS['st_edge_relative_ids'] );
st_assert(
	in_array( array( 'metadata', 204, '' ), $GLOBALS['st_policy_calls'], true ) && in_array( array( 'metadata', 204, 'secret-abc' ), $GLOBALS['st_policy_calls'], true ),
	'same-owner bearer reprobe remains limited to the related row'
);

$legacy_metadata_unavailable = array(
	'allowed' => false,
	'reason'  => array(
		'code'       => 'legacy_item_metadata_unavailable',
		'diagnostic' => 'private-policy-diagnostic',
	),
);

// An unavailable group candidate stops before a same-owner bearer reprobe.
st_reset();
st_item(
	203,
	array(
		'sharing_token'        => 'secret-abc',
		'translation_group_id' => 'unavailable-group',
	)
);
st_item(
	204,
	array(
		'sharing_token'        => 'secret-abc',
		'translation_group_id' => 'unavailable-group',
	)
);
$GLOBALS['st_bibliography_override'] = new WP_Error( 'bibliography_forbidden', 'Unavailable.', array( 'status' => 403 ) );
$GLOBALS['st_group_ids']             = array( '204' );
$GLOBALS['st_policy_override']       = static function ( $operation, $item, $token, $ordinary ) use ( $legacy_metadata_unavailable ) {
	if ( 'metadata' === $operation && 204 === (int) $item->id && '' === (string) $token ) {
		return $legacy_metadata_unavailable;
	}
	return $ordinary;
};
$unavailable_group                   = Free_Library_Document_Resource_Service::describe( 203, 0, array(), 'view', 'secret-abc' );
st_assert(
	is_wp_error( $unavailable_group ) && 'document_resource_unavailable' === $unavailable_group->get_error_code() && 500 === st_status( $unavailable_group ),
	'group-related base metadata unavailability becomes document-resource 500'
);
$unavailable_group_metadata_calls = array_values(
	array_filter(
		$GLOBALS['st_policy_calls'],
		static function ( $call ) {
			return 'metadata' === $call[0] && 204 === $call[1];
		}
	)
);
st_assert(
	array( array( 'metadata', 204, '' ) ) === $unavailable_group_metadata_calls,
	'group-related metadata unavailability stops before same-owner bearer reprobe'
);

// A typed source with unavailable metadata fails the containing descriptor.
st_reset();
st_item( 208, array( 'sharing_token' => 'secret-abc' ) );
st_item( 209, array( 'author_id' => 99 ) );
st_version( 2081, 208 );
$GLOBALS['st_bibliography_override'] = array(
	'relations' => array(
		array(
			'relation_type'  => 'translation_of',
			'source_item_id' => 209,
		),
	),
);
$GLOBALS['st_policy_override']       = static function ( $operation, $item, $token, $ordinary ) use ( $legacy_metadata_unavailable ) {
	return 'metadata' === $operation && 209 === (int) $item->id ? $legacy_metadata_unavailable : $ordinary;
};
$unavailable_typed_source            = Free_Library_Document_Resource_Service::describe( 208, 0, array(), 'view', 'secret-abc' );
st_assert(
	is_wp_error( $unavailable_typed_source ) && 'document_resource_unavailable' === $unavailable_typed_source->get_error_code() && 500 === st_status( $unavailable_typed_source ),
	'typed-source metadata unavailability fails the containing descriptor instead of omitting the relation'
);
$typed_source_metadata_calls = array_values(
	array_filter(
		$GLOBALS['st_policy_calls'],
		static function ( $call ) {
			return 'metadata' === $call[0] && 209 === $call[1];
		}
	)
);
st_assert(
	array( array( 'metadata', 209, '' ) ) === $typed_source_metadata_calls,
	'foreign typed-source metadata check does not inherit the target bearer'
);

// A clean same-owner denial followed by unavailable bearer metadata is not omission.
st_reset();
st_item( 211, array( 'sharing_token' => 'secret-abc' ) );
st_item( 212, array( 'sharing_token' => 'secret-abc' ) );
$GLOBALS['st_bibliography_override'] = array(
	'relations' => array(
		array(
			'relation_type'  => 'translation_of',
			'source_item_id' => 212,
		),
	),
);
$GLOBALS['st_policy_override']       = static function ( $operation, $item, $token, $ordinary ) use ( $legacy_metadata_unavailable ) {
	if ( 'metadata' === $operation && 212 === (int) $item->id ) {
		return '' === (string) $token ? array( 'allowed' => false ) : $legacy_metadata_unavailable;
	}
	return $ordinary;
};
$unavailable_same_owner_source       = Free_Library_Document_Resource_Service::describe( 211, 0, array(), 'view', 'secret-abc' );
st_assert(
	is_wp_error( $unavailable_same_owner_source ) && 'document_resource_unavailable' === $unavailable_same_owner_source->get_error_code() && 500 === st_status( $unavailable_same_owner_source ),
	'same-owner typed-source bearer metadata unavailability becomes 500 instead of relation omission'
);
$same_owner_source_metadata_calls = array_values(
	array_filter(
		$GLOBALS['st_policy_calls'],
		static function ( $call ) {
			return 'metadata' === $call[0] && 212 === $call[1];
		}
	)
);
st_assert(
	array( array( 'metadata', 212, '' ), array( 'metadata', 212, 'secret-abc' ) ) === $same_owner_source_metadata_calls,
	'same-owner typed-source is retried only after clean base denial'
);

// Required bibliography failures and malformed admitted shapes fail closed.
$malformed_bibliographies = array(
	new WP_Error( 'bibliography_item_not_found', 'Unavailable.', array( 'status' => 404 ) ),
	new WP_Error( 'bibliography_unavailable', 'Unavailable.', array( 'status' => 500 ) ),
	new WP_Error( 'bibliography_forbidden', 'Unavailable.', array( 'status' => '403' ) ),
	array( 'unexpected' => array() ),
	array( 'relations' => 'not-a-list' ),
	array(
		'relations' => array(
			2 => array(
				'source_item_id' => 205,
				'relation_type'  => 'translation_of',
			),
		),
	),
	array( 'relations' => array( 'not-a-row' ) ),
	array(
		'relations' => array(
			array(
				'source_item_id' => '205',
				'relation_type'  => 'translation_of',
			),
		),
	),
	array(
		'relations' => array(
			array(
				'source_item_id' => '0',
				'relation_type'  => 'translation_of',
			),
		),
	),
	array(
		'relations' => array(
			array(
				'source_item_id' => -1,
				'relation_type'  => 'translation_of',
			),
		),
	),
	array(
		'relations' => array(
			array(
				'source_item_id' => 205,
				'relation_type'  => 'unknown',
			),
		),
	),
);
// The sources of a work that a link opened do not know the link. An account with a limit is told that there is no such work.
foreach ( array( array( true, 'bibliography_item_not_found', 404, true ), array( true, 'bibliography_unavailable', 500, false ), array( false, 'bibliography_item_not_found', 404, false ) ) as list( $limited, $code, $status, $opens ) ) {
	st_reset();
	st_item( 205, array( 'sharing_token' => 'secret-abc' ) );
	$GLOBALS['st_conceals']              = $limited;
	$GLOBALS['st_bibliography_override'] = new WP_Error( $code, '', array( 'status' => $status ) );
	$result                              = Free_Library_Document_Resource_Service::describe( 205, 0, array(), 'view', 'secret-abc' );
	st_assert( $opens !== is_wp_error( $result ), 'a work opened by a link comes without its sources, and only then: ' . $code );
	$GLOBALS['st_conceals'] = false;
}
foreach ( $malformed_bibliographies as $bibliography_override ) {
	st_reset();
	st_item( 205, array( 'sharing_token' => 'secret-abc' ) );
	$GLOBALS['st_bibliography_override'] = $bibliography_override;
	$result                              = Free_Library_Document_Resource_Service::describe( 205, 0, array(), 'view', 'secret-abc' );
	st_assert( is_wp_error( $result ) && 'document_resource_unavailable' === $result->get_error_code() && 500 === st_status( $result ), 'malformed or non-403 bibliography result is unavailable' );
}
st_reset();
st_item( 206, array( 'sharing_token' => 'secret-abc' ) );
$GLOBALS['st_bibliography_override'] = array(
	'relations' => array(
		array(
			'source_item_id' => 0,
			'relation_type'  => 'translation_of',
		),
	),
);
$external_relation                   = Free_Library_Document_Resource_Service::describe( 206, 0, array(), 'view', 'secret-abc' );
st_assert( ! is_wp_error( $external_relation ) && array() === $external_relation['related_items'], 'external source zero remains a successful omission' );
st_reset();
st_item( 207, array( 'sharing_token' => 'secret-abc' ) );
$GLOBALS['st_bibliography_throws'] = true;
$throwing_bibliography             = Free_Library_Document_Resource_Service::describe( 207, 0, array(), 'view', 'secret-abc' );
st_assert( is_wp_error( $throwing_bibliography ) && 'document_resource_unavailable' === $throwing_bibliography->get_error_code() && 500 === st_status( $throwing_bibliography ), 'thrown bibliography read is unavailable' );

// 6. Public and no-token callers unchanged.
st_reset();
st_item( 210, array( 'visibility' => 'public' ) );
st_version( 2101, 210 );
$public = Free_Library_Document_Resource_Service::describe( 210, 0 );
st_assert( ! is_wp_error( $public ) && false === $public['metadata_only'], 'public anonymous describe unchanged' );

// 7. Principal mismatch unchanged.
$mismatch = Free_Library_Document_Resource_Service::describe( 210, 999 );
st_assert( is_wp_error( $mismatch ) && 403 === st_status( $mismatch ), 'principal mismatch still 403' );

// 8. LMS-owned record stays fail-closed even with a matching token.
st_reset();
st_item(
	220,
	array(
		'sharing_token' => 'secret-abc',
		'lms_owned'     => true,
	)
);
st_version( 2201, 220 );
$lms = Free_Library_Document_Resource_Service::describe( 220, 0, array(), 'view', 'secret-abc' );
st_assert( is_wp_error( $lms ) && 403 === st_status( $lms ), 'LMS-owned stays denied with bearer' );

// Malformed provider decisions cannot expose metadata, files or related rows.
foreach ( array( false, array( 'reason' => 'unavailable' ), (object) array( 'allowed' => true ) ) as $malformed ) {
	st_reset();
	st_item( 230, array( 'visibility' => 'public' ) );
	st_version( 2301, 230 );
	$GLOBALS['st_policy_override'] = static function ( $operation, $item, $token, $ordinary ) use ( $malformed ) {
		return 'metadata' === $operation ? $malformed : $ordinary;
	};
	$result                        = Free_Library_Document_Resource_Service::describe( 230 );
	st_assert( is_wp_error( $result ) && 403 === st_status( $result ), 'malformed metadata decision stays denied' );

	foreach ( array( 'read', 'download', 'both' ) as $denied_operation ) {
		$GLOBALS['st_policy_override'] = static function ( $operation, $item, $token, $ordinary ) use ( $malformed, $denied_operation ) {
			return $operation === $denied_operation || ( 'both' === $denied_operation && 'metadata' !== $operation ) ? $malformed : $ordinary;
		};
		$result                        = Free_Library_Document_Resource_Service::describe( 230 );
		if ( 'both' === $denied_operation ) {
			st_assert( ! is_wp_error( $result ) && array() === $result['versions'] && $result['metadata_only'], 'two malformed content decisions hide the file graph' );
		} else {
			$url_key = 'read' === $denied_operation ? 'reader_url' : 'download_url';
			st_assert( ! is_wp_error( $result ) && null === $result['versions'][0][ $url_key ], 'malformed content decision does not grant its delivery URL' );
		}
	}

	$read_calls                    = 0;
	$GLOBALS['st_policy_override'] = static function ( $operation, $item, $token, $ordinary ) use ( $malformed, &$read_calls ) {
		if ( 'read' === $operation && ++$read_calls > 1 ) {
			return $malformed;
		}
		return $ordinary;
	};
	$result                        = Free_Library_Document_Resource_Service::describe( 230 );
	st_assert( ! is_wp_error( $result ) && false === strpos( $result['versions'][0]['download_url'], 'media_cap=' ), 'malformed download reprobe cannot mint a capability' );

	foreach ( array( 7, 99 ) as $related_owner ) {
		st_item( 231, array( 'author_id' => $related_owner ) );
		$GLOBALS['st_relations']       = array(
			array(
				'parent' => 230,
				'child'  => 231,
				'type'   => 'translation_of',
			),
		);
		$GLOBALS['st_policy_override'] = static function ( $operation, $item, $token, $ordinary ) use ( $malformed ) {
			return 'metadata' === $operation && 231 === (int) $item->id ? $malformed : $ordinary;
		};
		$result                        = Free_Library_Document_Resource_Service::describe( 230, 0, array(), 'view', 'target-bearer' );
		st_assert( ! is_wp_error( $result ) && array() === $result['related_items'], 'malformed related decision stays hidden after any permitted reprobe' );
	}
}

// Exact legacy metadata-read failures map to descriptor unavailability.
st_reset();
st_item( 215, array( 'visibility' => 'public' ) );
st_version( 2151, 215 );
$GLOBALS['st_policy_override'] = static function ( $operation, $item, $token, $ordinary ) use ( $legacy_metadata_unavailable ) {
	return 'metadata' === $operation && 215 === (int) $item->id ? $legacy_metadata_unavailable : $ordinary;
};
$unavailable_root              = Free_Library_Document_Resource_Service::describe( 215 );
st_assert(
	is_wp_error( $unavailable_root ) && 'document_resource_unavailable' === $unavailable_root->get_error_code() && 500 === st_status( $unavailable_root ),
	'root metadata unavailability maps to document-resource 500'
);

// Only the exact nested code is classified as metadata unavailability.
foreach (
	array(
		'non-array-reason' => 'legacy_item_metadata_unavailable',
		'missing-code'     => array( 'diagnostic' => 'private-policy-diagnostic' ),
		'different-code'   => array( 'code' => 'another_metadata_condition' ),
	) as $reason_case => $reason
) {
	st_reset();
	st_item( 216, array( 'visibility' => 'public' ) );
	st_version( 2161, 216 );
	$GLOBALS['st_policy_override'] = static function ( $operation, $item, $token, $ordinary ) use ( $reason ) {
		return 'metadata' === $operation
			? array(
				'allowed' => true,
				'reason'  => $reason,
			)
			: $ordinary;
	};
	$allowed_metadata              = Free_Library_Document_Resource_Service::describe( 216 );
	st_assert(
		! is_wp_error( $allowed_metadata ) && false === $allowed_metadata['metadata_only'] && 1 === count( $allowed_metadata['versions'] ),
		$reason_case . ': allowed metadata decision remains allowed'
	);
}

// Batch descriptors retain per-item errors while neighboring items succeed.
st_reset();
st_item( 218, array( 'visibility' => 'public' ) );
st_version( 2181, 218 );
st_item( 219, array( 'visibility' => 'public' ) );
$GLOBALS['st_policy_override'] = static function ( $operation, $item, $token, $ordinary ) use ( $legacy_metadata_unavailable ) {
	return 'metadata' === $operation && 219 === (int) $item->id ? $legacy_metadata_unavailable : $ordinary;
};
$batch_with_unavailable_item   = Free_Library_Document_Resource_Service::describe_many(
	array(
		array( 'item_id' => 218 ),
		array( 'item_id' => 219 ),
	)
);
st_assert(
	is_array( $batch_with_unavailable_item )
	&& array( 218, 219 ) === array_keys( $batch_with_unavailable_item )
	&& ! is_wp_error( $batch_with_unavailable_item[218] )
	&& is_wp_error( $batch_with_unavailable_item[219] )
	&& 'document_resource_unavailable' === $batch_with_unavailable_item[219]->get_error_code()
	&& 500 === st_status( $batch_with_unavailable_item[219] ),
	'describe-many preserves per-item unavailable 500 beside a successful descriptor'
);

// Retain the existing policy envelope's truthiness interpretation.
st_reset();
st_item( 235, array( 'visibility' => 'public' ) );
st_version( 2351, 235 );
$GLOBALS['st_policy_override'] = static function ( $operation, $item, $token, $ordinary ) {
	unset( $operation, $item, $token, $ordinary );
	return array( 'allowed' => 'granted' );
};
$result                        = Free_Library_Document_Resource_Service::describe( 235 );
st_assert( ! is_wp_error( $result ) && ! $result['metadata_only'] && 1 === count( $result['versions'] ), 'truthy allowed values preserve the existing policy interpretation' );

// An invalid capability is never serialized into a public delivery URL.
foreach ( array( '', false, null, 0, array(), (object) array( 'token' => 'unsafe' ) ) as $malformed ) {
	st_reset();
	st_item( 240, array( 'visibility' => 'public' ) );
	st_version( 2401, 240 );
	$GLOBALS['st_capability_override'] = $malformed;
	$result                            = Free_Library_Document_Resource_Service::describe( 240 );
	st_assert( ! is_wp_error( $result ) && false === strpos( $result['versions'][0]['download_url'], 'media_cap=' ), 'invalid capability is omitted without losing the guarded download route' );
}
$GLOBALS['st_capability_override'] = '0';
$result                            = Free_Library_Document_Resource_Service::describe( 240 );
st_assert( ! is_wp_error( $result ) && false !== strpos( $result['versions'][0]['download_url'], 'media_cap=0' ), 'nonempty capability string preserves exact string admission' );
st_assert( array() === Free_Library_Document_Resource_Service::describe_many( 'unexpected' ), 'non-array batch remains an empty result' );

// 9. REST boundary forwards the bearer: header first, param fallback, missing stays denied.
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
		public function get_data() {
			return $this->data; }
		public function header( $key, $value ) {
			$this->headers[ $key ] = $value; }
	}
}
require_once __DIR__ . '/../free-library/includes/rest-api/class-free-library-rest-document-resource-controller.php';
st_reset();
st_item( 200, array( 'sharing_token' => 'secret-abc' ) );
st_version( 2001, 200 );
$controller = ( new ReflectionClass( 'Free_Library_REST_Document_Resource_Controller' ) )->newInstanceWithoutConstructor();
$via_header = $controller->get_document_resource(
	new Fake_Share_Request(
		array( 'id' => 200 ),
		array( 'X-Free-Library-Share-Token' => 'secret-abc' )
	)
);
st_assert( $via_header instanceof WP_REST_Response && 2001 === $via_header->get_data()['versions'][0]['id'], 'REST forwards header bearer' );
st_assert( array( 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache' ) === $via_header->headers, 'Document-resource response is private no-store.' );
$via_bibliography = $controller->get_bibliography( new Fake_Share_Request( array( 'id' => 200 ) ) );
st_assert( $via_bibliography instanceof WP_REST_Response && array_key_exists( 'relations', $via_bibliography->get_data() ), 'Bibliography REST returns the service relations.' );
st_assert( array( 'Cache-Control' => 'private, no-store, max-age=0', 'Pragma' => 'no-cache' ) === $via_bibliography->headers, 'Bibliography response is private no-store.' );
$via_param = $controller->get_document_resource(
	new Fake_Share_Request(
		array(
			'id'          => 200,
			'share_token' => 'secret-abc',
		)
	)
);
st_assert( $via_param instanceof WP_REST_Response && false === $via_param->get_data()['metadata_only'], 'REST forwards param bearer' );
$via_missing = $controller->get_document_resource( new Fake_Share_Request( array( 'id' => 200 ) ) );
st_assert( is_wp_error( $via_missing ) && 403 === st_status( $via_missing ), 'REST without bearer still 403' );
$via_revoked = $controller->get_document_resource(
	new Fake_Share_Request(
		array( 'id' => 200 ),
		array( 'X-Free-Library-Share-Token' => 'stale-token' )
	)
);
st_assert( is_wp_error( $via_revoked ) && 403 === st_status( $via_revoked ), 'REST with revoked bearer 403' );

st_reset();
st_item( 260, array( 'visibility' => 'public' ) );
$GLOBALS['st_policy_override'] = static function ( $operation, $item, $token, $ordinary ) use ( $legacy_metadata_unavailable ) {
	return 'metadata' === $operation && 260 === (int) $item->id ? $legacy_metadata_unavailable : $ordinary;
};
$via_unavailable               = $controller->get_document_resource( new Fake_Share_Request( array( 'id' => 260 ) ) );
$safe_rest_data                = is_wp_error( $via_unavailable ) ? $via_unavailable->get_error_data() : null;
$safe_rest_message             = is_wp_error( $via_unavailable ) ? $via_unavailable->get_error_message() : '';
st_assert(
	is_wp_error( $via_unavailable )
	&& 'document_resource_unavailable' === $via_unavailable->get_error_code()
	&& 500 === st_status( $via_unavailable )
	&& false === strpos( $safe_rest_message, 'legacy_item_metadata_unavailable' )
	&& false === strpos( $safe_rest_message, 'private-policy-diagnostic' )
	&& array( 'status' => 500 ) === $safe_rest_data,
	'REST forwards safe document-resource 500 without raw policy reason or diagnostic'
);

fwrite( STDOUT, "document-resource-share-token: {$GLOBALS['st_pass']} passed, {$GLOBALS['st_fail']} failed\n" );
exit( $GLOBALS['st_fail'] > 0 ? 1 : 0 );
