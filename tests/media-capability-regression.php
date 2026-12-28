<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );
define( 'AUTH_SALT', 'free-library-regression-test-salt' );
$GLOBALS['fl_capability_user_id']               = 41;
$GLOBALS['fl_endpoint_can_edit']                = false;
$GLOBALS['fl_endpoint_canonical_access']        = false;
$GLOBALS['fl_endpoint_access_checks']           = 0;
$GLOBALS['fl_endpoint_access_operations']       = array();
$GLOBALS['fl_endpoint_access_tokens']           = array();
$GLOBALS['fl_endpoint_principal_reads']         = 0;
$GLOBALS['fl_endpoint_expect_policy_principal'] = false;
$GLOBALS['fl_capability_users']                 = array( 41, 42 );
$GLOBALS['fl_capability_approved']              = array(
	41 => true,
	42 => true,
);
$GLOBALS['fl_capability_roles']                 = array(
	41 => array( 'edit_others_posts' => true ),
	42 => array(),
);
$GLOBALS['fl_capability_explicit_role_checks']  = array();

function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_-]/', '', strtolower( (string) $value ) ); }
function apply_filters( $hook, $value ) { return $value; }
function get_current_user_id() {
    if ( ! empty( $GLOBALS['fl_endpoint_expect_policy_principal'] ) ) {
        $GLOBALS['fl_endpoint_principal_reads']++;
        $GLOBALS['fl_endpoint_expect_policy_principal'] = false;
    }

    return (int) $GLOBALS['fl_capability_user_id'];
}
function is_user_logged_in() { return false; }
/**
 * Expose the actual salt boundary, including malformed optional filter results.
 *
 * @param string $scheme Requested WordPress salt domain.
 * @return mixed Raw host result.
 */
function wp_salt( $scheme ) {
	unset( $scheme );
	return array_key_exists( 'fl_capability_salt', $GLOBALS ) ? $GLOBALS['fl_capability_salt'] : AUTH_SALT;
}
/**
 * Resolve a synthetic explicit WordPress principal.
 *
 * @param int $user_id Principal identifier.
 * @return stdClass|false
 */
function get_userdata( $user_id ) {
	return in_array( $user_id, $GLOBALS['fl_capability_users'], true ) ? (object) array( 'ID' => $user_id ) : false;
}
/**
 * Supply current approval independently of cookie authentication.
 *
 * @param int $user_id Principal identifier.
 * @return bool
 */
function iarf_user_is_approved( $user_id ) {
	return true === ( $GLOBALS['fl_capability_approved'][ $user_id ] ?? false );
}
/**
 * Check the named account without rebinding the global user.
 *
 * @param int    $user_id Principal identifier.
 * @param string $capability Requested capability.
 * @return bool
 */
function user_can( $user_id, $capability ) {
	$GLOBALS['fl_capability_explicit_role_checks'][] = array( $user_id, $capability );
	return true === ( $GLOBALS['fl_capability_roles'][ $user_id ][ $capability ] ?? false );
}
function get_option( $name, $default = false ) { unset( $name ); return $default; }
function wp_json_encode( $value ) { return json_encode( $value, JSON_UNESCAPED_SLASHES ); }
function __( $text, $domain = null ) { return $text; }
function status_header( $status ) {}
function free_library_user_can_edit_item( $item ) { return (bool) $GLOBALS['fl_endpoint_can_edit']; }
function free_library_is_editor_or_admin() {
    $GLOBALS['fl_endpoint_access_checks']++;
    $GLOBALS['fl_endpoint_access_operations'][] = 'canonical';
    $GLOBALS['fl_endpoint_expect_policy_principal'] = true;
    return (bool) $GLOBALS['fl_endpoint_canonical_access'] || (bool) $GLOBALS['fl_endpoint_can_edit'];
}
function free_library_get_request_share_token( $request ) {
    $token = (string) $request->get_param( 'share_token' );
    $GLOBALS['fl_endpoint_access_tokens'][] = $token;
    return $token;
}

class WP_Error {
    private $code;
    private $data;

    public function __construct( $code, $message = '', $data = null ) {
        $this->code = $code;
        $this->data = $data;
    }

    public function get_error_code() { return $this->code; }
    public function get_error_data() { return $this->data; }
}

/**
 * Recognize the native WordPress error fixture.
 *
 * @param mixed $value Value to inspect.
 * @return bool Whether the value is a WordPress error.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

class Free_Library_REST_API {
    public static function instance() { return new self(); }
    public function get_namespace() { return 'free-library/v1'; }
}

class Free_Library_Database {
    public static function instance() { return new self(); }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}

class Free_Library_Local_Storage {
    public function get_path( $reference ) {
        $GLOBALS['fl_endpoint_storage_checks']++;

        return 'cover.gif' === $reference ? (string) ( $GLOBALS['fl_endpoint_cover_path'] ?? '' ) : '';
    }
}

class FL_Media_Capability_Request implements ArrayAccess {
    private $route;
    private $params;

    public function __construct( array $route, array $params = array() ) {
        $this->route = $route;
        $this->params = $params;
    }

    public function get_param( $name ) { return $this->params[ $name ] ?? null; }

	/**
	 * Supply the standard WordPress request header accessor.
	 *
	 * @param string $key Requested header name.
	 * @return null No header is set in this fixture.
	 */
	public function get_header( $key ) {
		unset( $key );
		return null;
	}

    #[\ReturnTypeWillChange]
    public function offsetExists( $offset ) { return isset( $this->route[ $offset ] ); }
    #[\ReturnTypeWillChange]
    public function offsetGet( $offset ) { return $this->route[ $offset ] ?? null; }
    #[\ReturnTypeWillChange]
    public function offsetSet( $offset, $value ) { $this->route[ $offset ] = $value; }
    #[\ReturnTypeWillChange]
    public function offsetUnset( $offset ) { unset( $this->route[ $offset ] ); }
}

class FL_Media_Capability_WPDB {
	public $last_error = '';
	/**
	 * Fresh native SELECT rows; this fixture supplies no grants.
	 *
	 * @var list<stdClass>
	 */
	public $last_result = array();
	public $prepared    = array();
	public $row_mode    = 'success';
	/**
	 * Existing private diagnostic state.
	 *
	 * @var bool
	 */
	private $suppressed = false;

	/**
	 * Prepare the existing finite fixture identifiers and values.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$args Identifier and value parameters.
	 * @return string
	 */
	public function prepare( $query, ...$args ) {
		$this->prepared[] = array(
			'query' => $query,
			'args'  => $args,
		);
		foreach ( $args as $argument ) {
			if ( ! preg_match( '/%[ids]/', $query, $match, PREG_OFFSET_CAPTURE ) ) {
				continue;
			}
			$replacement = match ( $match[0][0] ) {
				'%i' => '`' . str_replace( '`', '``', (string) $argument ) . '`',
				'%d' => (string) (int) $argument,
				'%s' => "'" . str_replace( "'", "''", (string) $argument ) . "'",
			};
			$query = substr_replace( $query, $replacement, $match[0][1], 2 );
		}
		return $query;
	}

	/**
	 * Preserve and restore diagnostic suppression.
	 *
	 * @param bool $suppressed Requested state.
	 * @return bool Previous state.
	 */
	public function suppress_errors( $suppressed ) {
		$previous         = $this->suppressed;
		$this->suppressed = $suppressed;
		return $previous;
	}

	/**
	 * Acknowledge empty SELECTs and reject every unexpected mutation.
	 *
	 * @param string $query SQL text.
	 * @return int|false
	 */
	public function query( $query ) {
		$this->last_result = array();
		$this->last_error  = '';
		if ( ! preg_match( '/^SELECT\\b/i', ltrim( $query ) ) ) {
			$this->last_error = 'Unexpected non-read fixture query.';
			return false;
		}
		return 0;
	}

	public function get_var( $query ) {
		$this->last_error = '';

		return 0;
	}

	public function get_row( $query ) {
		$this->last_error = '';
		if ( 'null-error' === $this->row_mode || 'partial-error' === $this->row_mode ) {
			$this->last_error = 'private cover item SQL detail';

			return 'partial-error' === $this->row_mode ? (object) array( 'id' => 17 ) : null;
		}
		if ( 'empty' === $this->row_mode ) {
			return null;
		}

		return $GLOBALS['fl_endpoint_item'] ?? null;
	}
}

function fl_endpoint_item() {
    return (object) array(
        'id'               => 17,
        'status'           => 'draft',
        'visibility'       => 'private',
        'access_level'     => 'default',
        'sharing_token'    => 'legacy-share',
        'content_revision' => 3,
        'date_modified'    => '2026-08-03 10:00:00',
        'lms_mode'         => 0,
        'thumbnail_path'   => 'cover.gif',
        'og_image_path'    => '',
    );
}

function fl_capability_assert( $condition, $message ) {
    if ( ! $condition ) {
        fwrite( STDERR, "FAIL: {$message}\n" );
        exit( 1 );
    }
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-media-capability.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-projection-classifier.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-membership-adapter.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-media-controller.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';

if ( '--cover-endpoint' === ( $argv[1] ?? '' ) ) {
    $mode = (string) ( $argv[2] ?? '' );
    $GLOBALS['fl_capability_user_id'] = 0;
    $GLOBALS['fl_endpoint_cover_path'] = (string) ( $argv[3] ?? '' );
    $GLOBALS['fl_endpoint_item'] = fl_endpoint_item();
    $GLOBALS['fl_endpoint_access_checks'] = 0;
    $GLOBALS['fl_endpoint_storage_checks'] = 0;
    $GLOBALS['fl_endpoint_principal_reads'] = 0;
    $GLOBALS['fl_endpoint_expect_policy_principal'] = false;
	if ( 'revoked-principal' === $mode ) {
		$GLOBALS['fl_capability_roles'][41] = array();
	}
    if ( 'owned-valid' === $mode ) {
        $GLOBALS['fl_endpoint_item']->lms_mode = 1;
        $GLOBALS['fl_endpoint_item']->extra_data = array(
            'lms_course_id' => 71,
            'lms_sync_mode' => 'owned',
        );
    }
    $GLOBALS['wpdb'] = new FL_Media_Capability_WPDB();
    if ( in_array( $mode, array( 'db-failure', 'db-partial-failure', 'db-missing' ), true ) ) {
        $GLOBALS['wpdb']->row_mode = 'db-failure' === $mode ? 'null-error' : ( 'db-partial-failure' === $mode ? 'partial-error' : 'empty' );
    }
    $capability = in_array( $mode, array( 'valid', 'owned-valid', 'revoked-principal', 'db-failure', 'db-partial-failure' ), true ) ? (string) ( $argv[4] ?? '' ) : '';
    if ( 'invalid' === $mode ) $capability = 'invalid-capability';
    $request = new FL_Media_Capability_Request(
        array( 'id' => 17, 'profile' => 'thumbnail' ),
        array( 'media_cap' => $capability )
    );
    $response = ( new Free_Library_REST_Media_Controller() )->serve_item_cover( $request );
    if ( ! $response instanceof WP_Error ) exit( 2 );
    $data = $response->get_error_data();
    $output = $response->get_error_code() . ':' . (int) ( $data['status'] ?? 0 );
	if ( 'revoked-principal' === $mode ) {
		$output .= '|storage:' . (int) $GLOBALS['fl_endpoint_storage_checks'];
	}
    if ( in_array( $mode, array( 'db-failure', 'db-partial-failure', 'db-missing' ), true ) ) {
        $output .= '|access:' . (int) $GLOBALS['fl_endpoint_access_checks']
            . '|storage:' . (int) $GLOBALS['fl_endpoint_storage_checks']
            . '|sql:' . base64_encode( (string) ( $GLOBALS['wpdb']->prepared[0]['query'] ?? '' ) )
            . '|arg:' . (int) ( $GLOBALS['wpdb']->prepared[0]['args'][0] ?? 0 );
    }
    echo $output;
    exit( 0 );
}

function fl_run_cover_endpoint( $mode, $fixture_path, $capability ) {
    $command = escapeshellarg( PHP_BINARY )
        . ' ' . escapeshellarg( __FILE__ )
        . ' --cover-endpoint ' . escapeshellarg( $mode )
        . ' ' . escapeshellarg( $fixture_path )
        . ' ' . escapeshellarg( $capability );
    $process = proc_open( $command, array( 1 => array( 'pipe', 'w' ), 2 => array( 'pipe', 'w' ) ), $pipes );
    fl_capability_assert( is_resource( $process ), 'The cover endpoint regression child process should start.' );
    $stdout = stream_get_contents( $pipes[1] );
    $stderr = stream_get_contents( $pipes[2] );
    fclose( $pipes[1] );
    fclose( $pipes[2] );
    return array( proc_close( $process ), $stdout, $stderr );
}

$item = (object) array(
    'id'               => 17,
    'status'           => 'publish',
    'visibility'       => 'private',
    'access_level'     => 'default',
    'sharing_token'    => 'persistent-secret-that-must-not-appear',
    'content_revision' => 3,
    'date_modified'    => '2026-08-03 10:00:00',
    'lms_mode'         => 0,
);
$GLOBALS['wpdb'] = new FL_Media_Capability_WPDB();

fl_capability_assert( '' === Free_Library_Media_Capability::issue( 'not-an-item', 'download', 'version', 91, 300, 1000 ), 'A non-item issue request must fail closed.' );
fl_capability_assert( ! Free_Library_Media_Capability::verify( 'not-a-token', 'not-an-item', 'download', 'version', 91, 1000 ), 'A non-item verification request must fail closed.' );
$token = Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 );
fl_capability_assert( '' !== $token, 'A valid scoped capability should be issued.' );
fl_capability_assert( false === strpos( $token, $item->sharing_token ), 'The reusable sharing token must not be serialized into the capability.' );
fl_capability_assert( Free_Library_Media_Capability::verify( $token, $item, 'download', 'version', 91, 1001 ), 'The exact capability should verify during its lifetime.' );
fl_capability_assert( ! Free_Library_Media_Capability::verify( $token, $item, 'reader', 'version', 91, 1001 ), 'Capabilities must be action-scoped.' );
fl_capability_assert( ! Free_Library_Media_Capability::verify( $token, $item, 'download', 'version', 92, 1001 ), 'Capabilities must be resource-scoped.' );
fl_capability_assert( ! Free_Library_Media_Capability::verify( $token . 'x', $item, 'download', 'version', 91, 1001 ), 'Tampered capabilities must fail closed.' );
fl_capability_assert( ! Free_Library_Media_Capability::verify( $token, $item, 'download', 'version', 91, 1301 ), 'Expired capabilities must fail closed.' );
$day   = Free_Library_Media_Capability::COVER_TTL;
$cover = Free_Library_Media_Capability::issue( $item, 'cover', 'cover', 'thumbnail', $day, 1000 );
fl_capability_assert( Free_Library_Media_Capability::verify( $cover, $item, 'cover', 'cover', 'thumbnail', 1000 + $day ), 'A cover may be fetched for a day.' );
fl_capability_assert( ! Free_Library_Media_Capability::verify( $cover, $item, 'cover', 'cover', 'thumbnail', 1001 + $day ), 'And no longer.' );
$file = Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, $day, 1000 );
fl_capability_assert( Free_Library_Media_Capability::verify( $file, $item, 'download', 'version', 91, 1900 ) && ! Free_Library_Media_Capability::verify( $file, $item, 'download', 'version', 91, 1901 ), 'A file keeps its fifteen minutes at most.' );

$changed_item = clone $item;
$changed_item->visibility = 'public';
fl_capability_assert( ! Free_Library_Media_Capability::verify( $token, $changed_item, 'download', 'version', 91, 1001 ), 'Item policy changes must revoke existing capabilities.' );

$GLOBALS['fl_capability_user_id'] = 42;
fl_capability_assert( ! Free_Library_Media_Capability::verify( $token, $item, 'download', 'version', 91, 1001 ), 'An authenticated different account must not replay another account capability.' );
$GLOBALS['fl_capability_user_id'] = 0;
fl_capability_assert( Free_Library_Media_Capability::verify( $token, $item, 'download', 'version', 91, 1001 ), 'The capability remains a usable bearer when REST cookie auth intentionally clears the user.' );

$decode_claims = static function ( string $credential ): array {
	$payload  = explode( '.', $credential )[0];
	$payload  = strtr( $payload, '-_', '+/' );
	$payload .= str_repeat( '=', ( 4 - strlen( $payload ) % 4 ) % 4 );
	$claims   = json_decode( (string) base64_decode( $payload, true ), true );
	fl_capability_assert( is_array( $claims ), 'The synthetic credential payload must decode.' );
	return $claims;
};
$sign_claims   = static function ( array $claims ): string {
	$payload   = rtrim( strtr( base64_encode( wp_json_encode( $claims ) ), '+/', '-_' ), '=' );
	$key       = hash( 'sha256', 'free-library-media-capability|' . AUTH_SALT, true );
	$signature = hash_hmac( 'sha256', $payload, $key, true );
	return $payload . '.' . rtrim( strtr( base64_encode( $signature ), '+/', '-_' ), '=' );
};
$claims        = $decode_claims( $token );
fl_capability_assert( 2 === $claims['v'] && array( 'kind' => 'principal' ) === $claims['c'], 'Account authority is explicit provenance, not a persisted allow.' );
fl_capability_assert( false === strpos( wp_json_encode( $claims ), $item->sharing_token ), 'Decoded claims must contain no reusable item secret.' );
fl_capability_assert( in_array( array( 41, 'edit_others_posts' ), $GLOBALS['fl_capability_explicit_role_checks'], true ) && 0 === get_current_user_id(), 'Cookieless verification reproves the signed principal without rebinding the ambient user.' );

$GLOBALS['fl_capability_roles'][41] = array();
fl_capability_assert( ! Free_Library_Media_Capability::verify( $token, $item, 'download', 'version', 91, 1001 ), 'Removing the issuing account role revokes the existing credential.' );
$GLOBALS['fl_capability_roles'][41]    = array( 'edit_others_posts' => true );
$GLOBALS['fl_capability_approved'][41] = false;
fl_capability_assert( ! Free_Library_Media_Capability::verify( $token, $item, 'download', 'version', 91, 1001 ), 'Removing account approval revokes a credential despite retained editor capabilities.' );
$GLOBALS['fl_capability_approved'][41] = true;
$GLOBALS['fl_capability_users']        = array( 42 );
fl_capability_assert( ! Free_Library_Media_Capability::verify( $token, $item, 'download', 'version', 91, 1001 ), 'Deleting the issuing account revokes its account-based credential.' );
$GLOBALS['fl_capability_users'] = array( 41, 42 );

$item_link_capability = Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000, $item->sharing_token );
$link_claims          = $decode_claims( $item_link_capability );
fl_capability_assert( 'item_link' === $link_claims['c']['kind'] && 64 === strlen( $link_claims['c']['revision'] ), 'A supplied exact item link receives opaque link provenance.' );
fl_capability_assert( false === strpos( wp_json_encode( $link_claims ), $item->sharing_token ), 'Even decoded link claims omit the reusable secret.' );
fl_capability_assert( Free_Library_Media_Capability::verify( $item_link_capability, $item, 'download', 'version', 91, 1001 ), 'A current anonymous secret link remains valid without a REST nonce.' );
$GLOBALS['fl_capability_user_id'] = 42;
fl_capability_assert( Free_Library_Media_Capability::verify( $item_link_capability, $item, 'download', 'version', 91, 1001 ), 'An anonymous link remains a bearer credential for another account.' );
$GLOBALS['fl_capability_user_id'] = 0;
$rotated_link_item                = clone $item;
$rotated_link_item->sharing_token = 'a-different-synthetic-item-link';
fl_capability_assert( ! Free_Library_Media_Capability::verify( $item_link_capability, $rotated_link_item, 'download', 'version', 91, 1001 ), 'Rotating the underlying item link revokes its old media credential.' );

$malformed_claims = array(
	'old-format'            => array_diff_key( array_replace( $claims, array( 'v' => 1 ) ), array( 'c' => true ) ),
	'string-principal'      => array_replace( $claims, array( 'u' => '41' ) ),
	'negative-principal'    => array_replace( $claims, array( 'u' => -1 ) ),
	'malformed-operation'   => array_replace( $claims, array( 'a' => array( 'download' ) ) ),
	'malformed-revision'    => array_replace( $claims, array( 'rev' => array() ) ),
	'serialized-allow'      => array_merge( $claims, array( 'allowed' => true ) ),
	'forged-link-context'   => array_replace( $claims, array( 'c' => array( 'kind' => 'item_link' ) ) ),
	'unknown-context-field' => array_replace(
		$claims,
		array(
			'c' => array(
				'kind'    => 'principal',
				'allowed' => true,
			),
		)
	),
);
foreach ( $malformed_claims as $label => $malformed ) {
	fl_capability_assert( ! Free_Library_Media_Capability::verify( $sign_claims( $malformed ), $item, 'download', 'version', 91, 1001 ), 'A valid signature cannot grant malformed or old-format authority: ' . $label );
}
foreach ( array( '', null, false, array() ) as $unavailable_salt ) {
	$GLOBALS['fl_capability_salt'] = $unavailable_salt;
	fl_capability_assert( '' === Free_Library_Media_Capability::issue( $item, 'download', 'version', 91, 300, 1000 ), 'An unavailable signing salt cannot mint a credential.' );
	fl_capability_assert( ! Free_Library_Media_Capability::verify( $token, $item, 'download', 'version', 91, 1001 ), 'An unavailable signing salt cannot verify an earlier credential.' );
}
unset( $GLOBALS['fl_capability_salt'] );

$unpublished_item                 = fl_endpoint_item();
$GLOBALS['fl_endpoint_item']      = $unpublished_item;
$GLOBALS['fl_capability_user_id'] = 41;

$GLOBALS['wpdb'] = new FL_Media_Capability_WPDB();
$controller_ref = new ReflectionClass( 'Free_Library_REST_Uploads_Controller' );
$downloads = $controller_ref->newInstanceWithoutConstructor();
$GLOBALS['fl_endpoint_can_edit'] = true;
$GLOBALS['fl_endpoint_canonical_access'] = true;
fl_capability_assert(
    Free_Library_Policy_Service::allows_legacy_item_access( $unpublished_item, 'download' ),
    'The media capability must be issued only after canonical download access succeeds.'
);
$download_capability = Free_Library_Media_Capability::issue( $unpublished_item, 'download', 'item', 17 );
$cover_capability = Free_Library_Media_Capability::issue( $unpublished_item, 'cover', 'cover', 'thumbnail' );
$GLOBALS['fl_capability_user_id'] = 0;
$GLOBALS['fl_endpoint_canonical_access'] = false;
$GLOBALS['fl_endpoint_access_checks'] = 0;
$GLOBALS['fl_endpoint_access_operations'] = array();
$GLOBALS['fl_endpoint_access_tokens'] = array();
$GLOBALS['fl_endpoint_principal_reads'] = 0;
$GLOBALS['fl_endpoint_expect_policy_principal'] = false;

$download_request = new FL_Media_Capability_Request(
    array( 'type' => 'item', 'id' => 17 ),
    array( 'media_cap' => $download_capability )
);
fl_capability_assert(
    true === $downloads->check_download_permissions( $download_request ),
    'A valid exact-scope download capability for an unpublished item verifies for an anonymous presenter when its signed issuer may edit the item.'
);
fl_capability_assert(
    0 === $GLOBALS['fl_endpoint_access_checks'],
    'A verified capability must not fall through to legacy download access checks.'
);
$GLOBALS['fl_endpoint_can_edit'] = false;
$anonymous_download_capability = Free_Library_Media_Capability::issue( $unpublished_item, 'download', 'item', 17 );
fl_capability_assert(
    false === $downloads->check_download_permissions( new FL_Media_Capability_Request( array( 'type' => 'item', 'id' => 17 ), array( 'media_cap' => $anonymous_download_capability ) ) ),
    'A download capability for an unpublished item is refused when its signed issuer is anonymous and may not edit the item.'
);
$GLOBALS['fl_capability_user_id'] = 42;
$member_download_capability = Free_Library_Media_Capability::issue( $unpublished_item, 'download', 'item', 17 );
$GLOBALS['fl_capability_user_id'] = 0;
fl_capability_assert(
    false === $downloads->check_download_permissions( new FL_Media_Capability_Request( array( 'type' => 'item', 'id' => 17 ), array( 'media_cap' => $member_download_capability ) ) ),
    'A download capability for an unpublished item is refused when its signed issuer is an ordinary member who may not edit the item.'
);
$anonymous_link_capability = Free_Library_Media_Capability::issue( $unpublished_item, 'download', 'item', 17, 0, null, $unpublished_item->sharing_token );
fl_capability_assert(
    false === $downloads->check_download_permissions( new FL_Media_Capability_Request( array( 'type' => 'item', 'id' => 17 ), array( 'media_cap' => $anonymous_link_capability ) ) ),
    'A download capability for an unpublished item is refused in item-link context when its signed issuer is anonymous.'
);
$GLOBALS['fl_capability_user_id'] = 41;
$GLOBALS['fl_endpoint_can_edit'] = true;
$editor_link_capability = Free_Library_Media_Capability::issue( $unpublished_item, 'download', 'item', 17, 0, null, $unpublished_item->sharing_token );
$GLOBALS['fl_capability_user_id'] = 0;
$GLOBALS['fl_endpoint_access_checks'] = 0;
fl_capability_assert(
    true === $downloads->check_download_permissions( new FL_Media_Capability_Request( array( 'type' => 'item', 'id' => 17 ), array( 'media_cap' => $editor_link_capability ) ) ) && 0 === $GLOBALS['fl_endpoint_access_checks'],
    'A download capability for an unpublished item verifies in item-link context when its signed issuer may edit the item.'
);
$GLOBALS['fl_endpoint_can_edit'] = false;
fl_capability_assert(
    false === $downloads->check_download_permissions( new FL_Media_Capability_Request( array( 'type' => 'item', 'id' => 17 ) ) ),
    'A missing capability must preserve the anonymous unpublished download denial.'
);
fl_capability_assert(
    false === $downloads->check_download_permissions( new FL_Media_Capability_Request( array( 'type' => 'item', 'id' => 17 ), array( 'media_cap' => 'invalid-capability' ) ) ),
    'An invalid capability must preserve the anonymous unpublished download denial.'
);
fl_capability_assert(
    false === $downloads->check_download_permissions( new FL_Media_Capability_Request( array( 'type' => 'item', 'id' => 17 ), array( 'media_cap' => Free_Library_Media_Capability::issue( $unpublished_item, 'download', 'version', 17 ) ) ) ),
    'A capability with the wrong resource scope must not authorize the item download.'
);
$revised_item = clone $unpublished_item;
$revised_item->content_revision++;
$GLOBALS['fl_endpoint_item'] = $revised_item;
fl_capability_assert(
    false === $downloads->check_download_permissions( $download_request ),
    'A capability from an earlier item revision must not authorize the download.'
);
$GLOBALS['fl_endpoint_item'] = $unpublished_item;

$owned_unpublished_item = clone $unpublished_item;
$owned_unpublished_item->lms_mode = 1;
$owned_unpublished_item->extra_data = array( 'lms_course_id' => 71, 'lms_sync_mode' => 'owned' );
$owned_download_capability = Free_Library_Media_Capability::issue( $owned_unpublished_item, 'download', 'item', 17 );
$GLOBALS['fl_endpoint_item'] = $owned_unpublished_item;
$GLOBALS['fl_endpoint_canonical_access'] = false;
$GLOBALS['fl_endpoint_access_checks'] = 0;
$GLOBALS['fl_endpoint_access_operations'] = array();
$GLOBALS['fl_endpoint_access_tokens'] = array();
fl_capability_assert(
    false === $downloads->check_download_permissions( new FL_Media_Capability_Request( array( 'type' => 'item', 'id' => 17 ), array( 'media_cap' => $owned_download_capability ) ) ),
    'A bearer capability cannot bypass current LMS authority for an owned download.'
);
fl_capability_assert(
    0 === $GLOBALS['fl_endpoint_access_checks'],
    'Owned downloads revalidate through the LMS-first canonical path before standalone helpers.'
);
fl_capability_assert(
    array() === $GLOBALS['fl_endpoint_access_operations'],
    'Owned downloads fail closed through the LMS-first canonical policy path.'
);
$GLOBALS['fl_endpoint_item'] = $unpublished_item;

$GLOBALS['fl_capability_user_id'] = 42;
$GLOBALS['fl_endpoint_can_edit'] = true;
fl_capability_assert(
    true === $downloads->check_download_permissions( new FL_Media_Capability_Request( array( 'type' => 'item', 'id' => 17 ) ) ),
    'The existing editor-session download fallback must remain available without a capability.'
);
$published_item = clone $unpublished_item;
$published_item->status = 'publish';
$GLOBALS['fl_endpoint_item'] = $published_item;
$GLOBALS['fl_endpoint_can_edit'] = false;
fl_capability_assert(
    true === $downloads->check_download_permissions( new FL_Media_Capability_Request( array( 'type' => 'item', 'id' => 17 ), array( 'share_token' => 'legacy-share' ) ) ),
    'The existing legacy share-token download fallback must remain available without a capability.'
);
fl_capability_assert(
    array( 'legacy-share' ) === array_slice( $GLOBALS['fl_endpoint_access_tokens'], -1 ),
    'The legacy share token reaches the canonical download policy opaquely.'
);

$cover_bytes = base64_decode( 'R0lGODlhAQABAIAAAAAAAP///ywAAAAAAQABAAACAUwAOw==', true );
$cover_fixture = tempnam( sys_get_temp_dir(), 'fl-cover-' );
fl_capability_assert( false !== $cover_fixture && false !== file_put_contents( $cover_fixture, $cover_bytes ), 'The cover endpoint fixture should be created.' );
register_shutdown_function( function() use ( $cover_fixture ) {
    if ( is_file( $cover_fixture ) ) unlink( $cover_fixture );
} );

list( $cover_status, $cover_output, $cover_error ) = fl_run_cover_endpoint( 'valid', $cover_fixture, $cover_capability );
fl_capability_assert(
    0 === $cover_status && $cover_bytes === $cover_output,
    'A valid exact-scope capability issued after canonical access must serve an anonymous unpublished cover. ' . $cover_error
);
list( $cover_status, $cover_output, $cover_error ) = fl_run_cover_endpoint( 'missing', $cover_fixture, '' );
fl_capability_assert(
    0 === $cover_status && 'cover_not_found:404' === $cover_output,
    'A missing capability must preserve the unpublished cover 404. ' . $cover_error
);
list( $cover_status, $cover_output, $cover_error ) = fl_run_cover_endpoint( 'revoked-principal', $cover_fixture, $cover_capability );
fl_capability_assert(
	0 === $cover_status && 'cover_not_found:404|storage:0' === $cover_output,
	'Revoking the signed account must stop the same cover credential before file lookup or bytes. ' . $cover_error
);
list( $cover_status, $cover_output, $cover_error ) = fl_run_cover_endpoint( 'invalid', $cover_fixture, '' );
fl_capability_assert(
    0 === $cover_status && 'cover_not_found:404' === $cover_output,
    'An invalid capability must preserve the unpublished cover 404. ' . $cover_error
);
$db_item_sql = base64_encode( 'SELECT * FROM wp_free_library_items WHERE id = %d' );
list( $cover_status, $cover_output, $cover_error ) = fl_run_cover_endpoint( 'db-failure', $cover_fixture, $cover_capability );
fl_capability_assert(
    0 === $cover_status
        && 0 === strpos( $cover_output, 'db_error:500|access:0|storage:0|sql:' . $db_item_sql . '|arg:17' ),
    'A null item row with a database error must return a generic 500 before capability, authority, or storage work. ' . $cover_error
);
fl_capability_assert( false === strpos( $cover_output, 'private cover item SQL detail' ), 'A cover database failure must not leak SQL detail.' );
list( $cover_status, $cover_output, $cover_error ) = fl_run_cover_endpoint( 'db-partial-failure', $cover_fixture, $cover_capability );
fl_capability_assert(
    0 === $cover_status
        && 0 === strpos( $cover_output, 'db_error:500|access:0|storage:0|sql:' . $db_item_sql . '|arg:17' ),
    'A partial item row with a database error must return a generic 500 before capability, authority, or storage work. ' . $cover_error
);
list( $cover_status, $cover_output, $cover_error ) = fl_run_cover_endpoint( 'db-missing', $cover_fixture, '' );
fl_capability_assert(
    0 === $cover_status
        && 0 === strpos( $cover_output, 'cover_not_found:404|access:0|storage:0|sql:' . $db_item_sql . '|arg:17' ),
    'A successful empty item row must remain a non-enumerable cover 404 with exact prepared SQL.' . $cover_error
);
$owned_cover_item = clone $unpublished_item;
$owned_cover_item->lms_mode = 1;
$owned_cover_item->extra_data = array( 'lms_course_id' => 71, 'lms_sync_mode' => 'owned' );
$owned_cover_capability = Free_Library_Media_Capability::issue( $owned_cover_item, 'cover', 'cover', 'thumbnail' );
list( $cover_status, $cover_output, $cover_error ) = fl_run_cover_endpoint( 'owned-valid', $cover_fixture, $owned_cover_capability );
fl_capability_assert(
    0 === $cover_status && 'cover_not_found:404' === $cover_output,
    'An owned cover capability must not expose a cover after current LMS authority is denied. ' . $cover_error
);

$cover_controller = new Free_Library_REST_Media_Controller();
$published_cover_item = clone $item;
$published_cover_item->thumbnail_path = 'cover.gif';
$GLOBALS['fl_endpoint_item'] = $published_cover_item;
$GLOBALS['fl_endpoint_cover_path'] = '';
$GLOBALS['wpdb'] = new FL_Media_Capability_WPDB();
$GLOBALS['fl_endpoint_can_edit'] = false;
$GLOBALS['fl_endpoint_canonical_access'] = false;
$GLOBALS['fl_endpoint_access_checks'] = 0;
$GLOBALS['fl_endpoint_access_operations'] = array();
$GLOBALS['fl_endpoint_access_tokens'] = array();
$GLOBALS['fl_endpoint_storage_checks'] = 0;
$GLOBALS['fl_endpoint_principal_reads'] = 0;
$GLOBALS['fl_endpoint_expect_policy_principal'] = false;
$cover_denied = $cover_controller->serve_item_cover( new FL_Media_Capability_Request( array( 'id' => 17, 'profile' => 'thumbnail' ) ) );
fl_capability_assert( $cover_denied instanceof WP_Error && 'rest_forbidden' === $cover_denied->get_error_code(), 'A published inaccessible cover remains a generic 403.' );
fl_capability_assert( array( 'canonical' ) === $GLOBALS['fl_endpoint_access_operations'] && 1 === $GLOBALS['fl_endpoint_principal_reads'] && 0 === $GLOBALS['fl_endpoint_storage_checks'], 'Cover denial enters metadata policy once before storage.' );

$GLOBALS['fl_endpoint_access_checks'] = 0;
$GLOBALS['fl_endpoint_access_operations'] = array();
$GLOBALS['fl_endpoint_access_tokens'] = array();
$GLOBALS['fl_endpoint_storage_checks'] = 0;
$GLOBALS['fl_endpoint_principal_reads'] = 0;
$GLOBALS['fl_endpoint_expect_policy_principal'] = false;
$cover_token_denied = $cover_controller->serve_item_cover( new FL_Media_Capability_Request( array( 'id' => 17, 'profile' => 'thumbnail' ), array( 'share_token' => $published_cover_item->sharing_token ) ) );
fl_capability_assert( $cover_token_denied instanceof WP_Error && 'cover_not_found' === $cover_token_denied->get_error_code(), 'A token-authorized cover retains the existing missing-storage response.' );
fl_capability_assert( array( 'canonical' ) === $GLOBALS['fl_endpoint_access_operations'] && array( $published_cover_item->sharing_token ) === $GLOBALS['fl_endpoint_access_tokens'] && 1 === $GLOBALS['fl_endpoint_principal_reads'] && 1 === $GLOBALS['fl_endpoint_storage_checks'], 'Cover policy forwards the opaque share token once before reference lookup.' );

$standalone_cover_capability = Free_Library_Media_Capability::issue( $published_cover_item, 'cover', 'cover', 'thumbnail', 0, null, $published_cover_item->sharing_token );
$GLOBALS['fl_endpoint_access_checks'] = 0;
$GLOBALS['fl_endpoint_access_operations'] = array();
$GLOBALS['fl_endpoint_access_tokens'] = array();
$GLOBALS['fl_endpoint_storage_checks'] = 0;
$GLOBALS['fl_endpoint_principal_reads'] = 0;
$GLOBALS['fl_endpoint_expect_policy_principal'] = false;
$cover_capability_missing = $cover_controller->serve_item_cover( new FL_Media_Capability_Request( array( 'id' => 17, 'profile' => 'thumbnail' ), array( 'media_cap' => $standalone_cover_capability ) ) );
fl_capability_assert( $cover_capability_missing instanceof WP_Error && 'cover_not_found' === $cover_capability_missing->get_error_code(), 'A valid standalone cover capability retains the storage response.' );
fl_capability_assert( 0 === $GLOBALS['fl_endpoint_access_checks'] && 0 === $GLOBALS['fl_endpoint_principal_reads'] && 1 === $GLOBALS['fl_endpoint_storage_checks'], 'A current standalone link is reproved without ambient account policy before storage resolution.' );

$linked_cover_item = clone $published_cover_item;
$linked_cover_item->lms_mode = 1;
$linked_cover_item->extra_data = array( 'lms_course_id' => 71, 'lms_sync_mode' => 'linked' );
$GLOBALS['fl_endpoint_item'] = $linked_cover_item;
$linked_cover_capability = Free_Library_Media_Capability::issue( $linked_cover_item, 'cover', 'cover', 'thumbnail', 0, null, $linked_cover_item->sharing_token );
$GLOBALS['fl_endpoint_access_checks'] = 0;
$GLOBALS['fl_endpoint_access_operations'] = array();
$GLOBALS['fl_endpoint_access_tokens'] = array();
$GLOBALS['fl_endpoint_storage_checks'] = 0;
$GLOBALS['fl_endpoint_principal_reads'] = 0;
$GLOBALS['fl_endpoint_expect_policy_principal'] = false;
$linked_cover_missing = $cover_controller->serve_item_cover( new FL_Media_Capability_Request( array( 'id' => 17, 'profile' => 'thumbnail' ), array( 'media_cap' => $linked_cover_capability ) ) );
fl_capability_assert( $linked_cover_missing instanceof WP_Error && 'cover_not_found' === $linked_cover_missing->get_error_code(), 'A valid linked cover capability retains the storage response.' );
fl_capability_assert( 0 === $GLOBALS['fl_endpoint_access_checks'] && 0 === $GLOBALS['fl_endpoint_principal_reads'] && 1 === $GLOBALS['fl_endpoint_storage_checks'], 'A current linked item secret is reproved without ambient account policy before storage resolution.' );

$media_source = file_get_contents( dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-media-controller.php' );
$serve_source_start = strpos( $media_source, 'public function serve_item_cover' );
$serve_source = false === $serve_source_start ? '' : substr( $media_source, $serve_source_start );
fl_capability_assert( 1 === preg_match_all( '/decide_item_metadata_view\s*\(/', $serve_source ), 'Cover endpoint consumes metadata view policy exactly once.' );
fl_capability_assert( false === strpos( $serve_source, 'free_library_can_user_access_item' ), 'Cover endpoint no longer bypasses the metadata policy service.' );

fwrite( STDOUT, "PASS: Free Library media capability regression checks\n" );
