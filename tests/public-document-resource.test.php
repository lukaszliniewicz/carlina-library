<?php

declare( strict_types=1 );

/**
 * Public document-resource service boundary regression.
 *
 * Runs the real policy and document-resource services against a finite local
 * database double. It never boots WordPress or contacts a provider.
 * Run with: php tests/public-document-resource.test.php
 */

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
	private $code;
	private $message;
	private $data;

	public function __construct( $code, $message = '', $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}

	public function get_error_data() {
		return $this->data;
	}
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

function __( $text, $domain = '' ) {
	unset( $domain );
	return $text;
}

function get_current_user_id() {
	$GLOBALS['pdr_user_reads'][] = (int) $GLOBALS['pdr_current_user'];
	return (int) $GLOBALS['pdr_current_user'];
}

function get_option( $name, $fallback = false ) {
	if ( ! empty( $GLOBALS['pdr_option_throws'] ) ) {
		throw new RuntimeException( 'synthetic option secret' );
	}
	return array_key_exists( $name, $GLOBALS['pdr_options'] ) ? $GLOBALS['pdr_options'][ $name ] : $fallback;
}

function current_user_can( $capability ) {
	unset( $capability );
	return false;
}

function free_library_is_editor_or_admin() {
	return ! empty( $GLOBALS['pdr_editor'] );
}

function get_userdata( $user_id ) {
	$user_id = (int) $user_id;
	return $user_id > 0 && $user_id === (int) $GLOBALS['pdr_current_user'] ? (object) array( 'ID' => $user_id ) : false;
}

function free_library_user_can_edit_item( $item, $params = array(), $user_id = 0 ) {
	unset( $item, $params );
	$user_id = (int) $user_id > 0 ? (int) $user_id : (int) $GLOBALS['pdr_current_user'];
	return $user_id > 0 && $user_id === (int) $GLOBALS['pdr_current_user'] && ! empty( $GLOBALS['pdr_editor'] );
}

function free_library_current_user_has_member_access(): bool {
	return in_array( (int) $GLOBALS['pdr_current_user'], $GLOBALS['pdr_approved_users'], true );
}

function free_library_normalize_language_code( $code, $fallback = 'und' ) {
	$normalized = strtolower( trim( (string) $code ) );
	return '' === $normalized ? $fallback : $normalized;
}

function free_library_get_item_permalink( $slug ) {
	return 'https://library.example.test/items/' . rawurlencode( (string) $slug );
}

function free_library_get_catalogue_url() {
	return 'https://library.example.test/library';
}

function rest_url( $path = '' ) {
	return 'https://library.example.test/wp-json/' . ltrim( (string) $path, '/' );
}

function add_query_arg( $query, $url ) {
	return (string) $url . ( false === strpos( (string) $url, '?' ) ? '?' : '&' ) . http_build_query( (array) $query );
}

function wp_http_validate_url( $url ) {
	return is_string( $url ) && filter_var( $url, FILTER_VALIDATE_URL ) && in_array( strtolower( (string) parse_url( $url, PHP_URL_SCHEME ) ), array( 'http', 'https' ), true ) ? $url : false;
}

function wp_json_encode( $value ) {
	return json_encode( $value );
}

final class Free_Library_Database {
	public static function instance() {
		return new self();
	}

	public function get_table_name( $name ) {
		return 'wp_free_library_' . $name;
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
	 * Whether bibliography reads should throw.
	 *
	 * @var bool
	 */
	public static $throws = false;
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
		return null;
	}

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
		unset( $item_id );
		++self::$calls;
		if ( self::$throws ) {
			throw new RuntimeException( 'synthetic unused bibliography failure' );
		}
		return array( 'relations' => $GLOBALS['pdr_relations'] );
	}

	/**
	 * Group members through the fixture's group query; the fixture has no relation edges.
	 *
	 * @param int    $item_id           Item whose relatives are read.
	 * @param string $group_id          Stored translation group.
	 * @param bool   $include_relations Whether edge relatives are wanted; the fixture has none.
	 * @return list<int>|WP_Error
	 */
	public static function translation_relative_ids( int $item_id, string $group_id, bool $include_relations = true ) {
		global $wpdb;
		unset( $include_relations );
		if ( '' === $group_id ) {
			return array();
		}
		$ids = $wpdb->get_col( $wpdb->prepare( "SELECT id FROM wp_free_library_items WHERE translation_group_id = %s AND id != %d AND status = 'publish' LIMIT 50", $group_id, $item_id ) );
		if ( ! empty( $wpdb->last_error ) || ! is_array( $ids ) ) {
			return new WP_Error( 'bibliography_relations_unavailable', 'unavailable', array( 'status' => 500 ) );
		}
		return array_map( 'intval', $ids );
	}
}

final class Free_Library_Media_Capability {
	public static function issue( $item, $action, $resource_type, $resource_id, $ttl = 0, $now = null ) {
		unset( $item, $ttl, $now );
		++$GLOBALS['pdr_capability_calls'];
		return 'synthetic-capability-' . $action . '-' . $resource_type . '-' . (int) $resource_id;
	}
}

/**
 * Finite contract-v1 test gateway used only by the real Library policy service.
 */
final class IARF_LMS_Library_Gateway {
	const CONTRACT_VERSION = 1;

	public static function contract_version() {
		return self::CONTRACT_VERSION;
	}

	public static function readiness() {
		return array(
			'contract_version'     => self::CONTRACT_VERSION,
			'ready'                => true,
			'status'               => 'ready',
			'reason'               => 'fixture_ready',
			'installed_db_version' => '1',
			'required_db_version'  => '1',
		);
	}

	public static function authorize_projection( $course_id, $action, $user_id = null ) {
		$user_id                        = null === $user_id ? (int) $GLOBALS['pdr_current_user'] : (int) $user_id;
		$GLOBALS['pdr_gateway_calls'][] = array( (int) $course_id, (string) $action, $user_id );
		$key                            = (int) $course_id . ':' . (string) $action . ':' . $user_id;
		return array(
			'decision'              => $GLOBALS['pdr_gateway_decisions'][ $key ] ?? 'allow',
			'reason'                => 'fixture_decision',
			'course_id'             => (int) $course_id,
			'published_revision_id' => 0,
		);
	}

	public static function canonical_url( $course_id, $user_id = 0 ) {
		return array(
			'decision'              => 'allow',
			'reason'                => 'fixture_url',
			'course_id'             => (int) $course_id,
			'published_revision_id' => 0,
			'url'                   => 'https://network.example.test/courses/' . (int) $course_id,
		);
	}
}

/**
 * Finite exact-version authorization double; the resolver still uses the real
 * policy service and passes its exact candidate ID and course context here.
 */
final class Free_Library_Version_Navigation_Service {
	public static $calls  = array();
	public static $throws = false;

	public function authorize_version( $version_id, $course_id = 0 ) {
		self::$calls[] = array( (int) $version_id, (int) $course_id );
		if ( self::$throws ) {
			throw new RuntimeException( 'synthetic navigation secret' );
		}

		$version = $GLOBALS['wpdb']->versions[ (int) $version_id ] ?? null;
		$item    = is_array( $version ) ? ( $GLOBALS['wpdb']->items[ (int) ( $version['item_id'] ?? 0 ) ] ?? null ) : null;
		if ( ! is_array( $version ) || ! is_array( $item ) ) {
			return new WP_Error( 'navigation_forbidden', 'Unavailable.', array( 'status' => 403 ) );
		}
		$decision = Free_Library_Policy_Service::decide_item_content_read( (object) $item );
		if ( true !== ( $decision['allowed'] ?? null ) ) {
			return new WP_Error( 'navigation_forbidden', 'Unavailable.', array( 'status' => 403 ) );
		}

		$projection = Free_Library_LMS_Projection_Classifier::classify( (object) $item );
		if ( 'ambiguous' === ( $projection['kind'] ?? '' ) ) {
			return new WP_Error( 'navigation_forbidden', 'Unavailable.', array( 'status' => 403 ) );
		}
		if ( 'owned' === ( $projection['kind'] ?? '' ) ) {
			$key = (int) $projection['course_id'] . ':' . (int) $version_id . ':' . (int) $GLOBALS['pdr_current_user'];
			if ( (int) $course_id !== (int) $projection['course_id'] || empty( $GLOBALS['pdr_working_grants'][ $key ] ) ) {
				return new WP_Error( 'navigation_forbidden', 'Unavailable.', array( 'status' => 403 ) );
			}
		}

		return (object) $version;
	}
}

final class Public_Document_Resource_Test_DB {
	public $last_error              = '';
	public $items                   = array();
	public $versions                = array();
	public $get_row_calls           = 0;
	public $index_query_calls       = 0;
	public $write_calls             = array();
	public $item_query_error        = false;
	public $item_query_throws       = false;
	public $index_query_error       = false;
	public $index_query_throws      = false;
	public $public_type_present     = true;
	public $version_query_error     = false;
	public $projection_query_error  = false;
	public $projection_query_throws = false;
	public $lineage_query_error     = false;
	public $projection_query_calls  = 0;
	public $lineage_query_calls     = 0;
	/**
	 * Contributor queries made by the fixture.
	 *
	 * @var int
	 */
	public $contributor_query_calls = 0;
	/**
	 * Whether contributor queries should return an error.
	 *
	 * @var bool
	 */
	public $contributor_query_error = false;
	/**
	 * Related-group queries made by the fixture.
	 *
	 * @var int
	 */
	public $related_group_query_calls = 0;
	/**
	 * Whether related-group queries should return an error.
	 *
	 * @var bool
	 */
	public $related_group_query_error = false;
	/**
	 * Whether related-group queries should throw.
	 *
	 * @var bool
	 */
	public $related_group_query_throws = false;

	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		foreach ( $args as $arg ) {
			if ( ! preg_match( '/%([ids])/', $query, $match ) ) {
				break;
			}
			if ( 'i' === $match[1] ) {
				$replacement = preg_replace( '/[^A-Za-z0-9_]/', '', (string) $arg );
			} else {
				$replacement = is_int( $arg ) || ( is_string( $arg ) && preg_match( '/^-?\d+$/', $arg ) )
					? (string) (int) $arg
					: "'" . addslashes( (string) $arg ) . "'";
			}
			$query = preg_replace( '/%[ids]/', $replacement, $query, 1 );
		}
		return $query;
	}

	public function get_row( $query ) {
		++$this->get_row_calls;
		$this->last_error = '';
		if ( $this->item_query_throws ) {
			throw new RuntimeException( 'synthetic SQL secret' );
		}
		if ( $this->item_query_error ) {
			$this->last_error = 'synthetic SQL secret';
			return null;
		}
		$sql = preg_replace( '/\s+/', ' ', (string) $query );
		if ( preg_match( '/FROM wp_free_library_items WHERE id = (\d+)/', $sql, $match ) ) {
			$item = $this->items[ (int) $match[1] ] ?? null;
			return is_array( $item ) ? (object) $item : null;
		}
		return null;
	}

	public function get_results( $query, $output = 'OBJECT' ) {
		unset( $output );
		$sql              = preg_replace( '/\s+/', ' ', (string) $query );
		$this->last_error = '';
		if ( preg_match( '/FROM wp_free_library_items WHERE id IN \(([^)]+)\)/', $sql, $match ) ) {
			$rows = array();
			foreach ( array_map( 'intval', explode( ',', $match[1] ) ) as $item_id ) {
				if ( isset( $this->items[ $item_id ] ) ) {
					$rows[] = (object) $this->items[ $item_id ];
				}
			}
			return $rows;
		}
		if ( false !== strpos( $sql, 'wp_free_library_item_versions' ) ) {
			if ( preg_match( '/WHERE item_id = (\d+) AND \\(id = (\d+) OR source_version_id = (\d+)\\)/', $sql, $match ) ) {
				++$this->projection_query_calls;
				if ( $this->projection_query_throws ) {
					throw new RuntimeException( 'synthetic projection SQL secret' );
				}
				if ( $this->projection_query_error ) {
					$this->last_error = 'synthetic projection SQL secret';
					return array();
				}
				$item_id           = (int) $match[1];
				$source_version_id = (int) $match[2];
				$rows              = array_filter(
					$this->versions,
					static function ( $version ) use ( $item_id, $source_version_id ) {
						return (int) ( $version['item_id'] ?? 0 ) === $item_id
							&& ( (int) ( $version['id'] ?? 0 ) === $source_version_id || (int) ( $version['source_version_id'] ?? 0 ) === $source_version_id )
							&& 'ready' === ( $version['readiness_status'] ?? null )
							&& in_array( $version['version_role'] ?? null, array( 'main', 'translated_document' ), true )
							&& in_array( $version['source_type'] ?? null, array( 'google_drive', 'local_file', 'media_library_id' ), true );
					}
				);
				usort(
					$rows,
					static function ( $left, $right ) {
						return (int) $left['id'] <=> (int) $right['id'];
					}
				);
				return array_slice( array_values( $rows ), 0, 2 );
			}
			if ( preg_match( "/WHERE id = (\d+) AND readiness_status = 'ready' LIMIT 2/", $sql, $match ) ) {
				++$this->lineage_query_calls;
				if ( $this->lineage_query_error ) {
					$this->last_error = 'synthetic lineage SQL secret';
					return array();
				}
				$row = $this->versions[ (int) $match[1] ] ?? null;
				return is_array( $row ) && 'ready' === ( $row['readiness_status'] ?? null ) ? array( $row ) : array();
			}
			if ( $this->version_query_error ) {
				$this->last_error = 'synthetic storage secret';
				return array();
			}
			if ( preg_match( '/item_id = (\d+)/', $sql, $match ) ) {
				$rows = array_filter(
					$this->versions,
					static function ( $version ) use ( $match ) {
						return (int) $version['item_id'] === (int) $match[1];
					}
				);
				return array_values( $rows );
			}
		}
		if ( false !== strpos( $sql, 'wp_free_library_item_author_relationships' ) ) {
			++$this->contributor_query_calls;
			if ( $this->contributor_query_error ) {
				$this->last_error = 'synthetic contributor query secret';
				return array();
			}
			return array();
		}
		return array();
	}

	public function get_var( $query ) {
		unset( $query );
		++$this->index_query_calls;
		if ( $this->index_query_throws ) {
			throw new RuntimeException( 'synthetic index SQL secret' );
		}
		$this->last_error = $this->index_query_error ? 'synthetic index SQL secret' : '';
		return $this->index_query_error || ! $this->public_type_present ? null : 1;
	}

	public function get_col( $query ) {
		$this->last_error = '';
		$sql              = preg_replace( '/\s+/', ' ', (string) $query );
		if ( false !== strpos( $sql, 'translation_group_id =' ) ) {
			++$this->related_group_query_calls;
			if ( $this->related_group_query_throws ) {
				throw new RuntimeException( 'synthetic unused related group failure' );
			}
			if ( $this->related_group_query_error ) {
				$this->last_error = 'synthetic related group query secret';
				return array();
			}
		}
		return array();
	}

	public function __call( $method, $args ) {
		unset( $args );
		$this->write_calls[] = (string) $method;
		throw new LogicException( 'Unexpected database mutation in public resource read.' );
	}
}

$GLOBALS['pdr_current_user']      = 0;
$GLOBALS['pdr_user_reads']        = array();
$GLOBALS['pdr_editor']            = false;
$GLOBALS['pdr_approved_users']    = array();
$GLOBALS['pdr_option_throws']     = false;
$GLOBALS['pdr_options']           = array(
	'free_library_catalogue_visibility' => 'public',
	'free_library_access_visibility'    => 'public',
);
$GLOBALS['pdr_relations']         = array();
$GLOBALS['pdr_capability_calls']  = 0;
$GLOBALS['pdr_gateway_calls']     = array();
$GLOBALS['pdr_gateway_decisions'] = array();
$GLOBALS['pdr_working_grants']    = array();
$GLOBALS['wpdb']                  = new Public_Document_Resource_Test_DB();

require_once __DIR__ . '/../free-library/includes/core/class-free-library-policy-service.php';
require_once __DIR__ . '/../free-library/includes/services/class-free-library-document-resource-service.php';

function pdr_assert( $condition, $message ) {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "FAIL: {$message}\n" );
	exit( 1 );
}

function pdr_status( $error ) {
	$data = is_wp_error( $error ) ? $error->get_error_data() : null;
	return is_array( $data ) && isset( $data['status'] ) ? (int) $data['status'] : 0;
}

function pdr_error_is( $value, $status, $code = 'public_document_resource_unavailable' ) {
	return is_wp_error( $value )
		&& $code === $value->get_error_code()
		&& (int) $status === pdr_status( $value );
}

function pdr_projected_error_is( $value, $code, $status ) {
	return is_wp_error( $value )
		&& $code === $value->get_error_code()
		&& (int) $status === pdr_status( $value )
		&& 'The projected Library version is unavailable.' === $value->get_error_message();
}

function pdr_reset() {
	$GLOBALS['pdr_current_user']                     = 0;
	$GLOBALS['pdr_user_reads']                       = array();
	$GLOBALS['pdr_editor']                           = false;
	$GLOBALS['pdr_approved_users']                   = array();
	$GLOBALS['pdr_option_throws']                    = false;
	$GLOBALS['pdr_options']                          = array(
		'free_library_catalogue_visibility' => 'public',
		'free_library_access_visibility'    => 'public',
	);
	$GLOBALS['pdr_relations']                        = array();
	$GLOBALS['pdr_capability_calls']                 = 0;
	$GLOBALS['pdr_gateway_calls']                    = array();
	$GLOBALS['pdr_gateway_decisions']                = array();
	$GLOBALS['pdr_working_grants']                   = array();
	Free_Library_Bibliography_Service::$calls        = 0;
	Free_Library_Bibliography_Service::$throws       = false;
	Free_Library_Version_Navigation_Service::$calls  = array();
	Free_Library_Version_Navigation_Service::$throws = false;
	$GLOBALS['wpdb']                                 = new Public_Document_Resource_Test_DB();
}

function pdr_item( $id, array $overrides = array() ) {
	$GLOBALS['wpdb']->items[ (int) $id ] = array_merge(
		array(
			'id'                   => (int) $id,
			'title'                => 'Public item ' . (int) $id,
			'slug'                 => 'public-item-' . (int) $id,
			'status'               => 'publish',
			'visibility'           => 'public',
			'access_level'         => 'public',
			'is_unlisted'          => 0,
			'language_code'        => 'en',
			'date_display'         => '2026',
			'translation_group_id' => '',
			'author_id'            => 0,
			'extra_data'           => '',
			'sharing_token'        => '',
		),
		$overrides
	);
}

function pdr_version( $id, $item_id, array $overrides = array() ) {
	$GLOBALS['wpdb']->versions[ (int) $id ] = array_merge(
		array(
			'id'                => (int) $id,
			'item_id'           => (int) $item_id,
			'file_type'         => 'pdf',
			'source_type'       => 'local_file',
			'source_value'      => '/private/provider/path/secret.pdf',
			'source_hash'       => hash( 'sha256', 'local_file:/private/provider/path/secret.pdf' ),
			'is_encrypted'      => 0,
			'source_version_id' => null,
			'language_code'     => 'en',
			'variant_label'     => 'Main PDF',
			'version_role'      => 'main',
			'readiness_status'  => 'ready',
		),
		$overrides
	);
}

function pdr_assert_unavailable_without_details( $error, $status, $forbidden_text = array(), $code = 'public_document_resource_unavailable' ) {
	pdr_assert( pdr_error_is( $error, $status, $code ), 'returns the fixed resource error with status ' . $status );
	$message = is_wp_error( $error ) ? $error->get_error_message() : '';
	foreach ( $forbidden_text as $text ) {
		pdr_assert( false === strpos( $message, $text ), 'error message excludes internal detail' );
	}
}

function pdr_assert_linkable_unavailable( $error, $status, $forbidden_text = array() ) {
	pdr_assert_unavailable_without_details( $error, $status, $forbidden_text, 'linkable_document_resource_unavailable' );
}

// Public independent item: exact pin delegates to describe(), safe fields only.
pdr_reset();
pdr_item(
	10,
	array(
		'extra_data'    => '{"provider_secret":"must-not-escape"}',
		'sharing_token' => 'stored-bearer-secret',
	)
);
pdr_version( 101, 10 );
$descriptor = Free_Library_Document_Resource_Service::describe_public_resource( 10, array( 101 ) );
pdr_assert( is_array( $descriptor ), 'a public independent item with a readable pinned version returns a descriptor' );
pdr_assert( 101 === $descriptor['versions'][0]['id'], 'the exact pinned version is delegated and retained' );
pdr_assert( array( 'item_id', 'title', 'language_codes', 'edition_label', 'contributors', 'provenance', 'rights', 'permalink', 'metadata_only', 'versions' ) === array_keys( $descriptor ), 'public descriptor exposes only the canonical top-level field whitelist' );
pdr_assert( array( 'id', 'language_codes', 'file_type', 'label', 'reader_url', 'download_url', 'external_url' ) === array_keys( $descriptor['versions'][0] ), 'public version exposes only the canonical version field whitelist' );
$encoded_descriptor = serialize( $descriptor );
pdr_assert( false === strpos( $encoded_descriptor, '/private/provider/path' ) && false === strpos( $encoded_descriptor, 'provider_secret' ) && false === strpos( $encoded_descriptor, 'stored-bearer-secret' ), 'provider locator, extra metadata, and bearer are absent from the result' );
$index_decision = Free_Library_Policy_Service::decide_item_index( $GLOBALS['wpdb']->items[10] );
pdr_assert(
	array(
		'schema_version' => 1,
		'allowed'        => true,
		'operation'      => 'index',
		'subject'        => array(
			'kind' => 'item',
			'id'   => 10,
		),
		'principal'      => array( 'kind' => 'anonymous' ),
		'factors'        => array(
			'legacy_access_type' => 'index',
			'projection_kind'    => 'standalone',
			'visibility'         => 'public',
			'access_level'       => 'public',
			'credential_present' => false,
		),
		'reason'         => array( 'code' => 'item_index_allowed' ),
		'credential'     => array(
			'kind'    => 'none',
			'present' => false,
		),
		'cache'          => array( 'scope' => 'none' ),
		'authority'      => 'canonical_policy_service.item_index',
	) === $index_decision,
	'the anonymous index decision retains its exact established envelope'
);
pdr_assert( 0 === $GLOBALS['pdr_current_user'] && in_array( 0, $GLOBALS['pdr_user_reads'], true ), 'the wrapper evaluates as the existing anonymous principal without changing it' );
pdr_assert( array() === $GLOBALS['wpdb']->write_calls, 'the public descriptor performs no database writes' );

// An unpublished public item is refused as missing to anonymous and member
// callers, while an editor still receives its descriptor.
pdr_reset();
pdr_item( 15, array( 'status' => 'draft' ) );
pdr_version( 151, 15 );
pdr_assert( pdr_error_is( Free_Library_Document_Resource_Service::describe( 15 ), 404, 'document_resource_not_found' ), 'an unpublished public item is missing for an anonymous caller' );
pdr_reset();
$GLOBALS['pdr_current_user']   = 89;
$GLOBALS['pdr_approved_users'] = array( 89 );
pdr_item( 15, array( 'status' => 'draft' ) );
pdr_version( 151, 15 );
pdr_assert( pdr_error_is( Free_Library_Document_Resource_Service::describe( 15, 89 ), 404, 'document_resource_not_found' ), 'an unpublished public item is missing for a member who may not edit it' );
pdr_assert( pdr_error_is( Free_Library_Document_Resource_Service::describe_many( array( array( 'item_id' => 15 ) ), 89 )[15] ?? null, 404, 'document_resource_not_found' ), 'an unpublished public item is missing in a batch descriptor for a member' );
pdr_reset();
$GLOBALS['pdr_current_user'] = 90;
$GLOBALS['pdr_editor']       = true;
pdr_item( 15, array( 'status' => 'draft' ) );
pdr_version( 151, 15 );
$draft_descriptor = Free_Library_Document_Resource_Service::describe( 15, 90 );
pdr_assert( is_array( $draft_descriptor ) && 15 === $draft_descriptor['item_id'], 'an unpublished public item returns a descriptor for an editor' );
pdr_reset();
pdr_item( 15 );
pdr_version( 151, 15 );
pdr_assert( is_array( Free_Library_Document_Resource_Service::describe( 15 ) ), 'a published public item is unchanged for an anonymous caller' );

// Unpublished related summaries are left out for a caller the gate denies.
pdr_reset();
$GLOBALS['pdr_current_user']   = 89;
$GLOBALS['pdr_approved_users'] = array( 89 );
pdr_item( 16 );
pdr_version( 161, 16 );
pdr_item( 17, array( 'status' => 'draft' ) );
pdr_item( 18 );
$GLOBALS['pdr_relations'] = array(
	array(
		'source_item_id' => 17,
		'relation_type'  => 'translation_of',
	),
	array(
		'source_item_id' => 18,
		'relation_type'  => 'translation_of',
	),
);
$related_descriptor = Free_Library_Document_Resource_Service::describe( 16, 89 );
pdr_assert( is_array( $related_descriptor ) && array( 18 ) === array_column( $related_descriptor['related_items'], 'item_id' ), 'an unpublished related item is omitted for a member' );
pdr_reset();
$GLOBALS['pdr_current_user'] = 90;
$GLOBALS['pdr_editor']       = true;
pdr_item( 16 );
pdr_version( 161, 16 );
pdr_item( 17, array( 'status' => 'draft' ) );
pdr_item( 18 );
$GLOBALS['pdr_relations'] = array(
	array(
		'source_item_id' => 17,
		'relation_type'  => 'translation_of',
	),
	array(
		'source_item_id' => 18,
		'relation_type'  => 'translation_of',
	),
);
$related_editor_descriptor = Free_Library_Document_Resource_Service::describe( 16, 90 );
pdr_assert( is_array( $related_editor_descriptor ) && array( 17, 18 ) === array_column( $related_editor_descriptor['related_items'], 'item_id' ), 'an unpublished related item is included for an editor' );

// A private item remains unavailable even to an editor, despite a stored token.
pdr_reset();
$GLOBALS['pdr_editor'] = true;
pdr_item(
	20,
	array(
		'visibility'    => 'private',
		'sharing_token' => 'stored-bearer-secret',
	)
);
pdr_version( 201, 20 );
pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 20 ), 403, array( 'stored-bearer-secret' ) );

// LMS-owned and ambiguous projections are refused before ordinary/admin access.
pdr_reset();
pdr_item(
	30,
	array(
		'lms_mode'   => 1,
		'extra_data' => wp_json_encode(
			array(
				'lms_course_id'   => 9,
				'lms_sync_mode'   => 'owned',
				'lms_entity_type' => 'course',
			)
		),
	)
);
pdr_version( 301, 30 );
pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 30 ), 403 );
pdr_reset();
pdr_item(
	31,
	array(
		'lms_mode'   => 1,
		'extra_data' => wp_json_encode(
			array(
				'lms_course_id'   => 9,
				'lms_entity_type' => 'attachment',
			)
		),
	)
);
pdr_version( 311, 31 );
pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 31 ), 403 );
pdr_reset();
pdr_item( 32 );
pdr_version( 321, 32 );
$GLOBALS['wpdb']->public_type_present = false;
pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 32 ), 403 );
pdr_reset();
pdr_item( 33, array( 'is_unlisted' => 1 ) );
pdr_version( 331, 33 );
pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 33 ), 403 );

// Default items require both global settings; explicit public overrides both.
pdr_reset();
pdr_item( 40, array( 'access_level' => 'default' ) );
pdr_version( 401, 40 );
$GLOBALS['pdr_options']['free_library_catalogue_visibility'] = 'members_only';
$GLOBALS['pdr_options']['free_library_access_visibility']    = 'members_only';
pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 40 ), 403 );
pdr_reset();
pdr_item( 41, array( 'access_level' => 'public' ) );
pdr_version( 411, 41 );
$GLOBALS['pdr_options'] = array(
	'free_library_catalogue_visibility' => 'members_only',
	'free_library_access_visibility'    => 'members_only',
);
pdr_assert( is_array( Free_Library_Document_Resource_Service::describe_public_resource( 41 ) ), 'explicit public access remains public when global defaults are members-only' );

// Public-view/private-access, members-only, and unknown access levels deny.
foreach ( array( 'public_view_private_access', 'members_only', 'unknown_access_level' ) as $access_level ) {
	pdr_reset();
	pdr_item( 50, array( 'access_level' => $access_level ) );
	pdr_version( 501, 50 );
	pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 50 ), 403 );
}

// Member link admission uses the real policy decision for the current actor.
foreach (
	array(
		array( 0, array(), false, false, 'anonymous cannot link a member-only work' ),
		array( 88, array(), false, false, 'an authenticated unapproved user cannot link a member-only work' ),
		array( 89, array( 89 ), false, true, 'an approved member can link a member-only work' ),
		array( 90, array(), true, true, 'an editor can link a known member-only work' ),
	) as $actor_case
) {
	pdr_reset();
	$GLOBALS['pdr_current_user']   = $actor_case[0];
	$GLOBALS['pdr_approved_users'] = $actor_case[1];
	$GLOBALS['pdr_editor']         = $actor_case[2];
	pdr_item(
		200,
		array(
			'access_level'  => 'members_only',
			'extra_data'    => '{"provider_secret":"must-not-escape"}',
			'sharing_token' => 'stored-bearer-secret',
		)
	);
	pdr_version( 2001, 200 );
	$decision   = Free_Library_Policy_Service::decide_item_resource_link( $GLOBALS['wpdb']->items[200] );
	$descriptor = Free_Library_Document_Resource_Service::describe_linkable_resource( 200, array( 2001 ) );
	pdr_assert( $actor_case[3] === ( true === ( $decision['allowed'] ?? null ) ), $actor_case[4] . ' at the policy boundary' );
	if ( $actor_case[3] ) {
		pdr_assert( is_array( $descriptor ) && 'members_only' === $descriptor['content_access'], $actor_case[4] . ' in the redacted descriptor' );
		pdr_assert(
			array( 'item_id', 'title', 'language_codes', 'edition_label', 'contributors', 'provenance', 'rights', 'permalink', 'metadata_only', 'versions', 'content_access' ) === array_keys( $descriptor ),
			'linkable descriptor adds only its finite content-access classification'
		);
		pdr_assert(
			false === strpos( serialize( $descriptor ), '/private/provider/path' )
			&& false === strpos( serialize( $descriptor ), 'provider_secret' )
			&& false === strpos( serialize( $descriptor ), 'stored-bearer-secret' ),
			'linkable descriptor omits provider locators, extra metadata, and stored bearers'
		);
	} else {
		pdr_assert_linkable_unavailable( $descriptor, 403, array( 'stored-bearer-secret' ) );
	}
}

// Default settings classify catalogue-member and content-member access alike;
// both remain subject to current approved membership for admission.
foreach (
	array(
		array( 'public', 'members_only', 'catalogue is public but content is member-only' ),
		array( 'members_only', 'public', 'catalogue membership still gates a public-content default' ),
		array( 'members_only', 'members_only', 'member catalogue and content defaults accept an approved member' ),
	) as $default_case
) {
	pdr_reset();
	pdr_item( 210, array( 'access_level' => 'default' ) );
	pdr_version( 2101, 210 );
	$GLOBALS['pdr_options']['free_library_catalogue_visibility'] = $default_case[0];
	$GLOBALS['pdr_options']['free_library_access_visibility']    = $default_case[1];
	$GLOBALS['pdr_current_user']                                 = 89;
	$GLOBALS['pdr_approved_users']                               = array( 89 );
	$descriptor = Free_Library_Document_Resource_Service::describe_linkable_resource( 210, array( 2101 ) );
	pdr_assert( is_array( $descriptor ) && 'members_only' === ( $descriptor['content_access'] ?? null ), $default_case[2] );
	pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 210, array( 2101 ) ), 403 );
	$GLOBALS['pdr_current_user']   = 0;
	$GLOBALS['pdr_approved_users'] = array();
	pdr_assert_linkable_unavailable( Free_Library_Document_Resource_Service::describe_linkable_resource( 210 ), 403 );
}

pdr_reset();
pdr_item( 210, array( 'access_level' => 'default' ) );
pdr_version( 2101, 210 );
$public_default = Free_Library_Document_Resource_Service::describe_linkable_resource( 210, array( 2101 ) );
pdr_assert( is_array( $public_default ) && 'public' === $public_default['content_access'], 'a default with public catalogue and content settings stays public' );
pdr_assert( is_array( Free_Library_Document_Resource_Service::describe_public_resource( 210, array( 2101 ) ) ), 'strict public admission retains the public default' );

// Explicit public content overrides valid member defaults, while the strict
// anonymous boundary continues to reject member-only and private-access works.
pdr_reset();
pdr_item( 211, array( 'access_level' => 'public' ) );
pdr_version( 2111, 211 );
$GLOBALS['pdr_options'] = array(
	'free_library_catalogue_visibility' => 'members_only',
	'free_library_access_visibility'    => 'members_only',
);
$public_link            = Free_Library_Document_Resource_Service::describe_linkable_resource( 211, array( 2111 ) );
pdr_assert( is_array( $public_link ) && 'public' === $public_link['content_access'], 'explicit public access stays public with member-only global defaults' );
pdr_assert( is_array( Free_Library_Document_Resource_Service::describe_public_resource( 211, array( 2111 ) ) ), 'strict public admission still accepts explicit public access' );
foreach ( array( 'members_only', 'public_view_private_access' ) as $member_scope ) {
	pdr_reset();
	$GLOBALS['pdr_current_user']                                 = 90;
	$GLOBALS['pdr_approved_users']                               = array( 90 );
	$GLOBALS['pdr_editor']                                       = true;
	$GLOBALS['pdr_options']['free_library_catalogue_visibility'] = 'members_only';
	$GLOBALS['pdr_options']['free_library_access_visibility']    = 'members_only';
	pdr_item( 212, array( 'access_level' => $member_scope ) );
	pdr_version( 2121, 212 );
	$link = Free_Library_Document_Resource_Service::describe_linkable_resource( 212, array( 2121 ) );
	pdr_assert( is_array( $link ) && 'members_only' === $link['content_access'], 'explicit member scope is labelled members-only' );
	pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 212 ), 403 );
}

// Structural ineligibility and malformed policy state cannot be elevated by an editor.
foreach (
	array(
		array( 220, array( 'visibility' => 'private' ), 'private item' ),
		array( 221, array( 'is_unlisted' => 1 ), 'unlisted item' ),
		array( 222, array( 'status' => 'draft' ), 'draft item' ),
		array(
			223,
			array(
				'lms_mode'   => 1,
				'extra_data' => '{"lms_course_id":9,"lms_sync_mode":"owned","lms_entity_type":"course"}',
			),
			'owned LMS projection',
		),
		array(
			224,
			array(
				'lms_mode'   => 1,
				'extra_data' => '{"lms_course_id":9,"lms_entity_type":"attachment"}',
			),
			'ambiguous LMS projection',
		),
	) as $ineligible_case
) {
	pdr_reset();
	$GLOBALS['pdr_current_user'] = 90;
	$GLOBALS['pdr_editor']       = true;
	pdr_item( $ineligible_case[0], $ineligible_case[1] );
	pdr_assert_linkable_unavailable(
		Free_Library_Document_Resource_Service::describe_linkable_resource( $ineligible_case[0] ),
		403
	);
}
pdr_reset();
$GLOBALS['pdr_current_user'] = 90;
$GLOBALS['pdr_editor']       = true;
pdr_item( 225 );
$GLOBALS['wpdb']->public_type_present = false;
pdr_assert_linkable_unavailable( Free_Library_Document_Resource_Service::describe_linkable_resource( 225 ), 403 );
pdr_reset();
pdr_item( 226, array( 'access_level' => 'public' ) );
pdr_assert_linkable_unavailable( Free_Library_Document_Resource_Service::describe_linkable_resource( '226junk' ), 403 );

foreach (
	array(
		array( 'access', array( 'access_level' => 'future_scope' ) ),
		array( 'catalogue', array( 'free_library_catalogue_visibility' => 'future_scope' ) ),
		array( 'content', array( 'free_library_access_visibility' => 'future_scope' ) ),
	) as $unknown_case
) {
	pdr_reset();
	$GLOBALS['pdr_current_user'] = 90;
	$GLOBALS['pdr_editor']       = true;
	pdr_item( 230, 'access' === $unknown_case[0] ? $unknown_case[1] : array( 'access_level' => 'public' ) );
	if ( 'catalogue' === $unknown_case[0] ) {
		$GLOBALS['pdr_options']['free_library_catalogue_visibility'] = 'future_scope';
	} elseif ( 'content' === $unknown_case[0] ) {
		$GLOBALS['pdr_options']['free_library_access_visibility'] = 'future_scope';
	}
	$link_decision = Free_Library_Policy_Service::decide_item_resource_link( $GLOBALS['wpdb']->items[230] );
	pdr_assert( false === ( $link_decision['allowed'] ?? null ), 'unknown ' . $unknown_case[0] . ' enum denies even for an editor' );
	pdr_assert_linkable_unavailable( Free_Library_Document_Resource_Service::describe_linkable_resource( 230 ), 503 );
}

// Resource admission accepts only exact stored access/global enum values.
// Legacy policy treats some unknown raw access strings like its public default,
// so link admission must reject them before an editor or anonymous actor can
// inherit that fallback.
$malformed_enum_cases = array(
	array( 'access', ' MEMBERS_ONLY ' ),
	array( 'access', 'Public' ),
	array( 'access', 'public ' ),
	array( 'access', 1 ),
	array( 'access', null ),
	array( 'catalogue', 'PUBLIC' ),
	array( 'catalogue', 'public ' ),
	array( 'catalogue', false ),
	array( 'content', 'MEMBERS_ONLY' ),
	array( 'content', 'public ' ),
	array( 'content', 1 ),
);
foreach ( $malformed_enum_cases as $case_number => $malformed_case ) {
	foreach ( array( array( 0, false ), array( 90, true ) ) as $actor ) {
		pdr_reset();
		$GLOBALS['pdr_current_user'] = $actor[0];
		$GLOBALS['pdr_editor']       = $actor[1];
		$item_id                     = 250 + $case_number;
		pdr_item( $item_id, array( 'access_level' => 'access' === $malformed_case[0] ? $malformed_case[1] : 'default' ) );
		if ( 'catalogue' === $malformed_case[0] ) {
			$GLOBALS['pdr_options']['free_library_catalogue_visibility'] = $malformed_case[1];
		} elseif ( 'content' === $malformed_case[0] ) {
			$GLOBALS['pdr_options']['free_library_access_visibility'] = $malformed_case[1];
		}

		$item     = $GLOBALS['wpdb']->items[ $item_id ];
		$decision = Free_Library_Policy_Service::decide_item_resource_link( $item );
		pdr_assert( null === Free_Library_Policy_Service::resource_content_access( $item ), 'malformed exact enum fact grants no content scope' );
		pdr_assert(
			false === ( $decision['allowed'] ?? null ) && 'item_resource_link_policy_unknown' === ( $decision['reason']['code'] ?? null ),
			'malformed access/global enum denies link admission for anonymous and editor actors'
		);
		$error = Free_Library_Document_Resource_Service::describe_linkable_resource( $item_id );
		pdr_assert_linkable_unavailable( $error, 503, array( 'https://', 'provider_secret', 'stored-bearer-secret' ) );
		pdr_assert( false === strpos( serialize( $error ), 'https://' ), 'malformed policy returns no partial resource URLs' );
	}
}

pdr_reset();
$GLOBALS['pdr_current_user']  = 90;
$GLOBALS['pdr_editor']        = true;
$GLOBALS['pdr_option_throws'] = true;
pdr_item( 231, array( 'access_level' => 'public' ) );
pdr_assert_linkable_unavailable( Free_Library_Document_Resource_Service::describe_linkable_resource( 231 ), 503, array( 'synthetic option secret' ) );

foreach ( array( 'item_query_error', 'item_query_throws' ) as $item_fault ) {
	pdr_reset();
	pdr_item( 232, array( 'access_level' => 'public' ) );
	$GLOBALS['wpdb']->{$item_fault} = true;
	pdr_assert_linkable_unavailable( Free_Library_Document_Resource_Service::describe_linkable_resource( 232 ), 503, array( 'synthetic SQL secret' ) );
}

// Shared type-query failures and exact pin failures remain whole-result refusals.
pdr_reset();
pdr_item( 240, array( 'access_level' => 'members_only' ) );
$GLOBALS['wpdb']->index_query_error = true;
pdr_assert_linkable_unavailable( Free_Library_Document_Resource_Service::describe_linkable_resource( 240 ), 503, array( 'synthetic index SQL secret' ) );
pdr_reset();
pdr_item( 241, array( 'access_level' => 'members_only' ) );
$GLOBALS['wpdb']->index_query_throws = true;
pdr_assert_linkable_unavailable( Free_Library_Document_Resource_Service::describe_linkable_resource( 241 ), 503, array( 'synthetic index SQL secret' ) );
pdr_reset();
$GLOBALS['pdr_current_user']   = 89;
$GLOBALS['pdr_approved_users'] = array( 89 );
pdr_item( 242, array( 'access_level' => 'members_only' ) );
pdr_version( 2421, 242, array( 'readiness_status' => 'processing' ) );
$wrong_pin = Free_Library_Document_Resource_Service::describe_linkable_resource( 242, array( 9999 ) );
pdr_assert( is_wp_error( $wrong_pin ) && 'linkable_document_resource_unavailable' === $wrong_pin->get_error_code(), 'a stale or wrong link pin has a fixed error' );
$unready_pin = Free_Library_Document_Resource_Service::describe_linkable_resource( 242, array( 2421 ) );
pdr_assert( is_wp_error( $unready_pin ) && 409 === pdr_status( $unready_pin ), 'a non-ready exact link pin retains the canonical 409 refusal' );
pdr_reset();
$GLOBALS['pdr_current_user']   = 89;
$GLOBALS['pdr_approved_users'] = array( 89 );
pdr_item( 243, array( 'access_level' => 'members_only' ) );
$malformed_pin = Free_Library_Document_Resource_Service::describe_linkable_resource( 243, array( '2431' ) );
pdr_assert( is_wp_error( $malformed_pin ) && 400 === pdr_status( $malformed_pin ), 'a malformed exact link pin retains the canonical 400 refusal' );
pdr_reset();
$GLOBALS['pdr_current_user']   = 89;
$GLOBALS['pdr_approved_users'] = array( 89 );
pdr_item( 244, array( 'access_level' => 'members_only' ) );
$GLOBALS['wpdb']->version_query_error = true;
pdr_assert_linkable_unavailable( Free_Library_Document_Resource_Service::describe_linkable_resource( 244 ), 503, array( 'synthetic storage secret' ) );

// A version withdrawn from readers cannot be pinned by a new course link or
// discovered for one, while an existing pin still resolves for course history.
pdr_reset();
$GLOBALS['pdr_current_user']   = 89;
$GLOBALS['pdr_approved_users'] = array( 89 );
pdr_item( 245, array( 'access_level' => 'members_only' ) );
pdr_version( 2451, 245 );
pdr_version(
	2452,
	245,
	array(
		'file_type'       => 'epub',
		'variant_label'   => 'Earlier EPUB',
		'source_metadata' => '{"reader_withdrawal_v1":{"schema_version":1,"withdrawn_at":"2026-11-25 12:00:00","withdrawn_by":8}}',
	)
);
$withdrawn_pin = Free_Library_Document_Resource_Service::describe_linkable_resource( 245, array( 2452 ) );
pdr_assert( is_wp_error( $withdrawn_pin ) && 409 === pdr_status( $withdrawn_pin ) && 'linkable_document_resource_unavailable' === $withdrawn_pin->get_error_code(), 'a new course link cannot pin a version withdrawn from readers' );
$withdrawn_public_pin = Free_Library_Document_Resource_Service::describe_public_resource( 245, array( 2452 ) );
pdr_assert( is_wp_error( $withdrawn_public_pin ), 'public admission refuses a version withdrawn from readers' );
$withdrawn_discovery = Free_Library_Document_Resource_Service::describe_linkable_resource( 245 );
pdr_assert(
	is_array( $withdrawn_discovery ) && array( 2451 ) === array_column( $withdrawn_discovery['versions'] ?? array(), 'id' ),
	'link discovery offers only versions that readers are offered'
);
$history_pin = Free_Library_Document_Resource_Service::describe( 245, 89, array( 2452 ) );
pdr_assert(
	is_array( $history_pin ) && array( 2452 ) === array_column( $history_pin['versions'] ?? array(), 'id' ),
	'an existing pin to a withdrawn version still resolves for course history'
);
$history_batch = Free_Library_Document_Resource_Service::describe_many( array( array( 'item_id' => 245, 'version_ids' => array( 2452 ) ) ), 89 );
pdr_assert(
	is_array( $history_batch[245] ?? null ) && array( 2452 ) === array_column( $history_batch[245]['versions'] ?? array(), 'id' ),
	'the learner batch still resolves a pinned withdrawn version'
);

// Absent default obeys matching legacy public defaults; unpublished state is rechecked per call.
pdr_reset();
pdr_item( 60 );
unset( $GLOBALS['wpdb']->items[60]['access_level'] );
pdr_version( 601, 60 );
pdr_assert( is_array( Free_Library_Document_Resource_Service::describe_public_resource( 60 ) ), 'an absent access_level uses the public legacy default when both options are public' );
$rows_before                          = $GLOBALS['wpdb']->get_row_calls;
$GLOBALS['wpdb']->items[60]['status'] = 'pending';
pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 60 ), 403 );
pdr_assert( $GLOBALS['wpdb']->get_row_calls === $rows_before + 1, 'each call reloads current publication state rather than reusing a cached public decision' );

// Standalone and explicitly linked public items keep their existing index policy.
pdr_reset();
pdr_item( 70 );
pdr_version( 701, 70 );
pdr_assert( is_array( Free_Library_Document_Resource_Service::describe_public_resource( 70 ) ), 'standalone public item is accepted' );
pdr_reset();
pdr_item(
	71,
	array(
		'lms_mode'   => 1,
		'extra_data' => wp_json_encode(
			array(
				'lms_course_id'   => 9,
				'lms_sync_mode'   => 'linked',
				'lms_entity_type' => 'course',
			)
		),
	)
);
pdr_version( 711, 71 );
pdr_assert( is_array( Free_Library_Document_Resource_Service::describe_public_resource( 71 ) ), 'explicitly linked public item remains independently indexable' );

// Safe explicit external catalogue works may remain metadata-only; unsafe URLs deny.
pdr_reset();
pdr_item( 80 );
pdr_version(
	801,
	80,
	array(
		'source_type'  => 'url',
		'source_value' => 'https://publisher.example.test/work/80',
	)
);
$external = Free_Library_Document_Resource_Service::describe_public_resource( 80 );
pdr_assert( is_array( $external ) && true === $external['metadata_only'], 'an explicit public external work can be returned as metadata-only' );
pdr_assert( 'https://publisher.example.test/work/80' === $external['versions'][0]['external_url'], 'the safe canonical external URL is retained' );
pdr_reset();
pdr_item( 81 );
pdr_version(
	811,
	81,
	array(
		'source_type'  => 'url',
		'source_value' => 'javascript:opaque-private-reference',
	)
);
pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 81 ), 403 );

// Exact pin validation responses remain distinguishable; storage faults become finite 503s.
pdr_reset();
pdr_item( 90 );
pdr_version( 901, 90, array( 'readiness_status' => 'pending' ) );
$invalid_pin = Free_Library_Document_Resource_Service::describe_public_resource( 90, array( '901' ) );
pdr_assert( is_wp_error( $invalid_pin ) && 400 === pdr_status( $invalid_pin ), 'non-integer exact pin retains the canonical validation 400' );
$pending_pin = Free_Library_Document_Resource_Service::describe_public_resource( 90, array( 901 ) );
pdr_assert( is_wp_error( $pending_pin ) && 409 === pdr_status( $pending_pin ), 'non-ready exact pin retains the canonical validation 409' );
pdr_reset();
pdr_item( 91 );
$GLOBALS['wpdb']->item_query_error = true;
pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 91 ), 503, array( 'synthetic SQL secret' ) );
$GLOBALS['wpdb']->item_query_error  = false;
$GLOBALS['wpdb']->item_query_throws = true;
pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 91 ), 503, array( 'synthetic SQL secret' ) );
pdr_reset();
pdr_item( 92 );
$GLOBALS['wpdb']->index_query_error = true;
pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 92 ), 503, array( 'synthetic index SQL secret' ) );
pdr_reset();
pdr_item( 93 );
$GLOBALS['wpdb']->version_query_error = true;
pdr_assert_unavailable_without_details( Free_Library_Document_Resource_Service::describe_public_resource( 93 ), 503, array( 'synthetic storage secret' ) );

// Existing describe() may expose related summaries to an editor; the public wrapper never does.
pdr_reset();
$GLOBALS['pdr_editor'] = true;
pdr_item( 100 );
pdr_item(
	101,
	array(
		'visibility' => 'private',
		'title'      => 'Private related title',
	)
);
pdr_version( 1001, 100 );
$GLOBALS['pdr_relations']   = array(
	array(
		'source_item_id' => 101,
		'relation_type'  => 'translation_of',
	),
);
$public_relation_descriptor = Free_Library_Document_Resource_Service::describe_public_resource( 100 );
pdr_assert( is_array( $public_relation_descriptor ) && ! array_key_exists( 'related_items', $public_relation_descriptor ), 'public wrapper omits principal-specific related summaries' );
pdr_assert( false === strpos( serialize( $public_relation_descriptor ), 'Private related title' ), 'private related metadata never enters the public descriptor' );
// Safe-read operations may mint canonical capabilities but never alter principal state or persistent data.
pdr_assert( array() === $GLOBALS['wpdb']->write_calls, 'public resource reads do not create database writes' );
pdr_assert( 0 === $GLOBALS['pdr_current_user'], 'public resource reads never impersonate or alter the WordPress principal' );

// Public/linkable projections do not execute bibliography or translation-group reads.
pdr_reset();
pdr_item( 102, array( 'translation_group_id' => 'unused-public-related-group' ) );
pdr_version( 1021, 102 );
Free_Library_Bibliography_Service::$throws   = true;
$GLOBALS['wpdb']->related_group_query_throws = true;
$public_without_related_reads                = Free_Library_Document_Resource_Service::describe_public_resource( 102, array( 1021 ) );
pdr_assert( is_array( $public_without_related_reads ), 'public projection succeeds with failing unused related paths' );
pdr_assert( 0 === Free_Library_Bibliography_Service::$calls && 0 === $GLOBALS['wpdb']->related_group_query_calls, 'public projection does not read bibliography or translation groups' );

pdr_reset();
$GLOBALS['pdr_current_user']   = 89;
$GLOBALS['pdr_approved_users'] = array( 89 );
pdr_item(
	103,
	array(
		'access_level'         => 'members_only',
		'translation_group_id' => 'unused-related-group',
	)
);
pdr_version( 1031, 103 );
Free_Library_Bibliography_Service::$throws   = true;
$GLOBALS['wpdb']->related_group_query_throws = true;
$linkable_without_related_reads              = Free_Library_Document_Resource_Service::describe_linkable_resource( 103, array( 1031 ) );
pdr_assert( is_array( $linkable_without_related_reads ) && 'members_only' === $linkable_without_related_reads['content_access'], 'linkable projection succeeds with failing unused related paths' );
pdr_assert( 0 === Free_Library_Bibliography_Service::$calls && 0 === $GLOBALS['wpdb']->related_group_query_calls, 'linkable projection does not read bibliography or translation groups' );

// Root contributor reads are consumed and therefore preserve the fixed 503 wrappers.
pdr_reset();
pdr_item( 104 );
pdr_version( 1041, 104 );
$GLOBALS['wpdb']->contributor_query_error = true;
$public_contributor_failure               = Free_Library_Document_Resource_Service::describe_public_resource( 104, array( 1041 ) );
pdr_assert_unavailable_without_details( $public_contributor_failure, 503, array( 'synthetic contributor query secret' ) );
pdr_assert( 1 === $GLOBALS['wpdb']->contributor_query_calls, 'public projection fails after its consumed contributor query' );

pdr_reset();
$GLOBALS['pdr_current_user']   = 89;
$GLOBALS['pdr_approved_users'] = array( 89 );
pdr_item( 105, array( 'access_level' => 'members_only' ) );
pdr_version( 1051, 105 );
$GLOBALS['wpdb']->contributor_query_error = true;
$linkable_contributor_failure             = Free_Library_Document_Resource_Service::describe_linkable_resource( 105, array( 1051 ) );
pdr_assert_linkable_unavailable( $linkable_contributor_failure, 503, array( 'synthetic contributor query secret' ) );
pdr_assert( 1 === $GLOBALS['wpdb']->contributor_query_calls, 'linkable projection fails after its consumed contributor query' );
pdr_assert( array() === $GLOBALS['wpdb']->write_calls, 'failed linkable resource reads do not create database writes' );
pdr_assert( 89 === $GLOBALS['pdr_current_user'], 'failed linkable resource reads preserve the WordPress principal' );

// One derived mapping is returned only after exact source identity and navigation authorization.
pdr_reset();
pdr_item( 119 );
pdr_item( 120 );
pdr_version( 1201, 119 );
pdr_version( 1202, 120, array( 'source_version_id' => 1201 ) );
$resolved = Free_Library_Document_Resource_Service::resolve_projected_version( 120, 1201 );
pdr_assert( 1202 === $resolved && is_int( $resolved ), 'one exact derived mapping returns only its canonical integer ID' );
pdr_assert( 1 === $GLOBALS['wpdb']->lineage_query_calls, 'derived mapping re-reads its exact ready predecessor' );
pdr_assert( array( array( 1202, 0 ) ) === Free_Library_Version_Navigation_Service::$calls, 'navigation authorization receives the exact derived ID and read context' );
pdr_assert( array() === $GLOBALS['wpdb']->write_calls, 'projected version resolution performs no database writes' );

// Exact candidate IDs need no lineage lookup, even when the row has a predecessor marker.
pdr_reset();
pdr_item( 121 );
pdr_version( 1210, 121, array( 'source_version_id' => 1299 ) );
$resolved = Free_Library_Document_Resource_Service::resolve_projected_version( 121, 1210 );
pdr_assert( 1210 === $resolved && 0 === $GLOBALS['wpdb']->lineage_query_calls, 'an exact candidate ID is authorized without a predecessor lookup' );

// Exact and derived matches are ambiguous together; neither is silently preferred.
pdr_reset();
pdr_item( 130 );
pdr_version( 1301, 130 );
pdr_version( 1302, 130, array( 'source_version_id' => 1301 ) );
$ambiguous = Free_Library_Document_Resource_Service::resolve_projected_version( 130, 1301 );
pdr_assert( pdr_projected_error_is( $ambiguous, 'projected_version_ambiguous', 409 ), 'an exact row plus derived successor fails closed as ambiguous' );
pdr_assert( array() === Free_Library_Version_Navigation_Service::$calls, 'ambiguous mapping is rejected before authority delegation' );

// Derived rows must retain provider, hash, encryption, and file identity.
foreach ( array(
	'source_type' => 'google_drive',
	'source_hash' => hash( 'sha256', 'different-source' ),
) as $field => $value ) {
	pdr_reset();
	pdr_item( 139 );
	pdr_item( 140 );
	pdr_version( 1401, 139 );
	pdr_version(
		1402,
		140,
		array(
			'source_version_id' => 1401,
			$field              => $value,
		)
	);
	$mismatch = Free_Library_Document_Resource_Service::resolve_projected_version( 140, 1401 );
	pdr_assert( pdr_projected_error_is( $mismatch, 'projected_version_lineage_invalid', 409 ), 'derived row provider/hash identity mismatch is refused' );
	pdr_assert( array() === Free_Library_Version_Navigation_Service::$calls, 'identity mismatch is rejected before authority delegation' );
}

// A private item's ordinary policy denial is respected despite a stored bearer.
pdr_reset();
pdr_item(
	150,
	array(
		'visibility'    => 'private',
		'sharing_token' => 'stored-bearer-secret',
	)
);
pdr_version( 1501, 150 );
$denied = Free_Library_Document_Resource_Service::resolve_projected_version( 150, 1501 );
pdr_assert( pdr_projected_error_is( $denied, 'projected_version_forbidden', 403 ), 'current content policy denial remains a generic refusal' );
pdr_assert( false === strpos( $denied->get_error_message(), 'stored-bearer-secret' ), 'policy refusal does not echo stored bearer data' );

// An owned draft needs the exact owning course and explicit current-principal working authority.
pdr_reset();
$GLOBALS['pdr_current_user'] = 73;
pdr_item(
	160,
	array(
		'status'     => 'draft',
		'lms_mode'   => 1,
		'extra_data' => wp_json_encode(
			array(
				'lms_course_id'   => 9,
				'lms_sync_mode'   => 'owned',
				'lms_entity_type' => 'course',
			)
		),
	)
);
pdr_version( 1601, 160 );
$GLOBALS['pdr_working_grants']['9:1601:73'] = true;
$working                                    = Free_Library_Document_Resource_Service::resolve_projected_version( 160, 1601, 9 );
pdr_assert( 1601 === $working && array( array( 1601, 9 ) ) === Free_Library_Version_Navigation_Service::$calls, 'the owned draft delegates the exact version and matching course context' );
pdr_assert( in_array( array( 9, 'content', 73 ), $GLOBALS['pdr_gateway_calls'], true ), 'Library content policy is evaluated for the existing principal and content action' );
pdr_assert( 73 === $GLOBALS['pdr_current_user'], 'working authorization never changes the WordPress principal' );

// Public read context cannot use a draft, and an unrelated course cannot turn a draft into a working read.
pdr_reset();
pdr_item( 170, array( 'status' => 'draft' ) );
pdr_version( 1701, 170 );
$draft_denied = Free_Library_Document_Resource_Service::resolve_projected_version( 170, 1701 );
pdr_assert( pdr_projected_error_is( $draft_denied, 'projected_version_forbidden', 403 ), 'draft item is denied in the public read context' );
pdr_assert( array() === Free_Library_Version_Navigation_Service::$calls, 'public draft is refused before version authority' );
pdr_reset();
$GLOBALS['pdr_current_user'] = 73;
pdr_item(
	171,
	array(
		'status'     => 'draft',
		'lms_mode'   => 1,
		'extra_data' => wp_json_encode(
			array(
				'lms_course_id'   => 9,
				'lms_sync_mode'   => 'owned',
				'lms_entity_type' => 'course',
			)
		),
	)
);
pdr_version( 1711, 171 );
$wrong_course = Free_Library_Document_Resource_Service::resolve_projected_version( 171, 1711, 10 );
pdr_assert( pdr_projected_error_is( $wrong_course, 'projected_version_forbidden', 403 ), 'draft cannot borrow a different course context' );
pdr_assert( array() === Free_Library_Version_Navigation_Service::$calls, 'mismatched draft course is refused before authority delegation' );

// Query, lineage, and navigation faults are generic 503s; SQL/provider details never escape.
pdr_reset();
pdr_item( 180 );
pdr_version( 1801, 180 );
$GLOBALS['wpdb']->projection_query_error = true;
$query_fault                             = Free_Library_Document_Resource_Service::resolve_projected_version( 180, 1801 );
pdr_assert( pdr_projected_error_is( $query_fault, 'projected_version_unavailable', 503 ), 'candidate query faults fail closed as unavailable' );
pdr_assert( false === strpos( $query_fault->get_error_message(), 'synthetic projection SQL secret' ), 'candidate SQL errors are not exposed' );
pdr_reset();
pdr_item( 179 );
pdr_item( 181 );
pdr_version( 1811, 179 );
pdr_version( 1812, 181, array( 'source_version_id' => 1811 ) );
$GLOBALS['wpdb']->lineage_query_error = true;
$lineage_fault                        = Free_Library_Document_Resource_Service::resolve_projected_version( 181, 1811 );
pdr_assert( pdr_projected_error_is( $lineage_fault, 'projected_version_unavailable', 503 ), 'predecessor query faults fail closed as unavailable' );
pdr_reset();
pdr_item( 182 );
pdr_version( 1821, 182 );
Free_Library_Version_Navigation_Service::$throws = true;
$navigation_fault                                = Free_Library_Document_Resource_Service::resolve_projected_version( 182, 1821 );
pdr_assert( pdr_projected_error_is( $navigation_fault, 'projected_version_unavailable', 503 ), 'navigation throws normalize to a generic unavailable result' );
pdr_assert( false === strpos( $navigation_fault->get_error_message(), 'synthetic navigation secret' ), 'navigation details are not exposed' );

// Invalid argument types remain invalid rather than being cast into authority-bearing IDs.
pdr_reset();
pdr_assert( pdr_projected_error_is( Free_Library_Document_Resource_Service::resolve_projected_version( '190', 1901 ), 'projected_version_invalid', 400 ), 'numeric-string item IDs are rejected' );
pdr_assert( pdr_projected_error_is( Free_Library_Document_Resource_Service::resolve_projected_version( 190, 1901, '0' ), 'projected_version_invalid', 400 ), 'numeric-string course IDs are rejected' );

// Media rows are not document versions, and a pin without content access
// gets one generic refusal before any per-pin fact is disclosed.
$format_method = new ReflectionMethod( Free_Library_Document_Resource_Service::class, 'is_non_document_format' );
foreach ( array( 'webm', 'mov', 'mp3', 'm4a', 'wav', 'audio/mpeg', 'video/webm', 'image/png', 'png' ) as $media_type ) {
	pdr_assert( true === $format_method->invoke( null, array( 'file_type' => $media_type ) ), 'media file type is not a document: ' . $media_type );
}
pdr_assert( true === $format_method->invoke( null, array( 'file_type' => 'video/mp4' ) ), 'media MIME prefix is not a document' );
pdr_assert( true === $format_method->invoke( null, array( 'file_type' => 'application/octet-stream', 'original_filename' => 'clip.webm' ) ), 'media extension is not a document' );
pdr_assert( false === $format_method->invoke( null, array( 'file_type' => 'application/pdf', 'original_filename' => 'book.pdf' ) ), 'pdf remains a document' );
pdr_assert( false === $format_method->invoke( null, array( 'file_type' => 'text/plain', 'original_filename' => 'notes.txt' ) ), 'plain text remains a document' );

$pin_method        = new ReflectionMethod( Free_Library_Document_Resource_Service::class, 'select_pinned_versions' );
$metadata_only_pin = $pin_method->invoke( null, array(), array( 9999 ), false, false );
pdr_assert( is_wp_error( $metadata_only_pin ) && 403 === pdr_status( $metadata_only_pin ), 'a metadata-only caller gets the generic 403 before pin membership is checked' );

echo "PASS: public document resource service boundary\n";
