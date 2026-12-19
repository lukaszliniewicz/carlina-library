<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['collection_mutation_assertions'] = 0;
$GLOBALS['collection_mutation_cache_bumps'] = 0;
$GLOBALS['collection_mutation_manage'] = true;
$GLOBALS['collection_mutation_attach'] = true;
$GLOBALS['collection_mutation_permission_arguments'] = array();
$GLOBALS['collection_mutation_manage_by_id'] = array();
$GLOBALS['collection_mutation_editor'] = false;

$GLOBALS['collection_mutation_user_id'] = 1;

final class WP_Error {
	public function __construct( private string $code, private string $message = '', private array $data = array() ) {}
	public function get_error_code(): string { return $this->code; }
	public function get_error_message(): string { return $this->message; }
	public function get_error_data(): array { return $this->data; }
}
function is_wp_error( $value ): bool { return $value instanceof WP_Error; }

class WP_REST_Controller { protected string $namespace = ''; protected string $rest_base = ''; }
final class WP_REST_Response {
	public function __construct( private $data, private int $status = 200 ) {}
	public function get_data() { return $this->data; }
	public function set_data( $data ): void { $this->data = $data; }
	public function get_status(): int { return $this->status; }
	public function set_status( int $status ): void { $this->status = $status; }
	public function add_links( array $links ): void { unset( $links ); }
	public function get_links(): array { return array(); }
}
final class WP_REST_Request implements ArrayAccess {
	private array $json_params = array();
	public function __construct( private string $method = 'POST', private string $route = '/collections', private array $params = array() ) {}
	public function get_params(): array { return $this->params; }
	public function set_json_params( array $params ): void { $this->json_params = $params; }
	public function get_json_params(): array { return $this->json_params; }
	public function get_query_params(): array { return array(); }
	/** Return only route identity, independent of body/query fields. */
	public function get_url_params(): array {
		preg_match( '#/collections/(\\d+)#', $this->route, $matches );
		return isset( $matches[1] ) ? array( 'id' => $matches[1] ) : array();
	}
	public function get_param( string $name ) { return $this->params[ $name ] ?? null; }
	public function set_param( string $name, $value ): void { $this->params[ $name ] = $value; }
	public function set_url_params( array $params ): void { foreach ( $params as $key => $value ) { $this->params[ $key ] = $value; } }
	public function get_route(): string { return $this->route; }
	public function get_method(): string { return $this->method; }
	public function offsetExists( mixed $offset ): bool { return array_key_exists( (string) $offset, $this->params ); }
	public function offsetGet( mixed $offset ): mixed { return $this->params[ (string) $offset ] ?? null; }
	public function offsetSet( mixed $offset, mixed $value ): void { $this->params[ (string) $offset ] = $value; }
	public function offsetUnset( mixed $offset ): void { unset( $this->params[ (string) $offset ] ); }
}
final class WP_REST_Server { public const READABLE = 'GET'; public const CREATABLE = 'POST'; public const EDITABLE = 'POST'; public const DELETABLE = 'DELETE'; }
final class Free_Library_REST_API { public static function instance(): self { return new self(); } public function get_namespace(): string { return 'free-library/v1'; } }

final class Collection_Mutation_DB {
	/** Canonical fixture prefix.
	 *
	 * @var string
	 */
	public string $prefix = 'wp_';
	/** Native diagnostic.
	 *
	 * @var string
	 */
	public string $last_error = '';
	/** Selected malformed grant projection; false uses native-like rows.
	 *
	 * @var mixed
	 */
	public mixed $sharing_rows_override = false;
	/** Current native suppression.
	 *
	 * @var bool
	 */
	public bool $suppressed = false;
	/** Selected collection rows.
	 *
	 * @var array
	 */
	public array $collections = array();
	/** Untouched membership preservation controls.
	 *
	 * @var array
	 */
	public array $relationships = array();
	/** Selected named grants.
	 *
	 * @var array
	 */
	public array $grants = array();
	/** Observed read calls.
	 *
	 * @var array
	 */
	public array $queries = array();
	/** Unexpected write calls.
	 *
	 * @var array
	 */
	public array $writes = array();
	/** Fixed diagnostic selectors.
	 *
	 * @var array
	 */
	public array $faults = array();

	/** Initialize only passive fixture state. */
	public function __construct() {
		$this->reset(); }

	/** Reset selected rows and diagnostics. */
	public function reset(): void {
		$this->last_error            = '';
		$this->sharing_rows_override = false;
		$this->suppressed            = false;
		$this->collections           = array(
			17 => $this->row( 17, 0 ),
			18 => $this->row( 18, 17 ),
			19 => $this->row( 19, 0 ),
		);
		$this->relationships         = array(
			17 => array( 5, 6 ),
			18 => array(),
			19 => array(),
		);
		$this->grants                = array(
			17 => array( 4 => 'old-date' ),
			18 => array(),
			19 => array(),
		);
		$this->queries               = array();
		$this->writes                = array();
		$this->faults                = array();
	}

	/**
	 * Produce one fixed raw collection row.
	 *
	 * @param int $id Identity.
	 * @param int $parent_id Parent identity.
	 * @return object
	 */
	private function row( int $id, int $parent_id ): object {
		return (object) array(
			'id'            => $id,
			'title'         => 'Collection ' . $id,
			'description'   => '',
			'term_id'       => 0,
			'parent_id'     => $parent_id,
			'display_mode'  => 'items',
			'visibility'    => 'private',
			'sharing_token' => 'token-' . $id,
			'bp_group_id'   => 0,
			'author_id'     => 1,
			'slug'          => 'collection-' . $id,
		);
	}

	/**
	 * Contain a selected diagnostic and emulate wpdb query reset semantics.
	 *
	 * @param string $sql Fixed query.
	 * @return bool
	 */
	private function fail( string $sql ): bool {
		$this->last_error = '';
		foreach ( $this->faults as $needle => $message ) {
			if ( str_contains( $sql, $needle ) ) {
				$this->last_error = $message;
				return true;}
		}
		return false;
	}

	/**
	 * Preserve native diagnostic suppression.
	 *
	 * @param bool $value New suppression.
	 * @return bool Previous suppression.
	 */
	public function suppress_errors( bool $value ): bool {
		$previous         = $this->suppressed;
		$this->suppressed = $value;
		return $previous;
	}

	/**
	 * Bind only fixed synthetic placeholders used by the controller.
	 *
	 * @param string $sql Template.
	 * @param mixed  ...$args Bound values.
	 * @return string
	 */
	public function prepare( string $sql, ...$args ): string {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];}
		foreach ( $args as $arg ) {
			$sql = preg_replace_callback( '/%[idsf]/', static fn( array $placeholder ): string=>'%i' === $placeholder[0] || is_int( $arg ) ? (string) $arg : "'" . addslashes( (string) $arg ) . "'", $sql, 1 );}
		return $sql;
	}

	/**
	 * Return only the selected sharing-recipient projection.
	 *
	 * @param string $sql Fixed grant query.
	 * @return mixed Native-like rows or selected failure.
	 * @throws RuntimeException On an unexpected read shape.
	 */
	public function get_results( string $sql ): mixed {
		$this->queries[] = $sql;
		if ( $this->fail( $sql ) ) {
			return null;}
		if ( ! str_contains( $sql, 'SELECT user_id FROM wp_free_library_shared_access' ) ) {
			throw new RuntimeException( 'Unexpected controller read.' );}
		if ( false !== $this->sharing_rows_override ) {
			return $this->sharing_rows_override;}
		preg_match( '/entity_id = (\d+)/', $sql, $matches );
		$out = array();
		foreach ( $this->grants[ (int) ( $matches[1] ?? 0 ) ] ?? array() as $id => $date ) {
			$out[] = (object) array( 'user_id' => $id );}
		return $out;
	}

	/**
	 * Read one selected exact collection for permissions or access details.
	 *
	 * @param string $sql Fixed exact-identity query.
	 * @return object|null
	 */
	public function get_row( string $sql ): ?object {
		$this->queries[] = $sql;
		if ( $this->fail( $sql ) ) {
			return null;}
		preg_match( '/WHERE id = (\d+)/', $sql, $matches );
		return $this->collections[ (int) ( $matches[1] ?? 0 ) ] ?? null;
	}

	/**
	 * Refuse unexpected SQL instead of keeping retired transaction/write models.
	 *
	 * @param string $name Unexpected native method.
	 * @param array  $arguments Unexpected arguments.
	 * @return never
	 * @throws RuntimeException Because persistence must be delegated.
	 */
	public function __call( string $name, array $arguments ): never {
		unset( $arguments );
		$this->writes[] = $name;
		throw new RuntimeException( 'Unexpected controller storage operation.' );
	}
}

function __( string $text, string $domain = '' ): string { unset( $domain ); return $text; }
function current_time( string $type ): string { unset( $type ); return '2026-08-21 12:00:00'; }
/**
 * Read the independently replaceable request principal.
 *
 * @return int Current fixture principal.
 */
function get_current_user_id(): int {
	return $GLOBALS['collection_mutation_user_id'];
}

function is_user_logged_in(): bool { return true; }
function free_library_is_editor_or_admin(): bool { return $GLOBALS['collection_mutation_editor']; }
function free_library_user_can_manage_collection( $collection ): bool { $GLOBALS['collection_mutation_permission_arguments'][] = $collection; $id = (int) ( $collection->id ?? 0 ); return $GLOBALS['collection_mutation_manage_by_id'][ $id ] ?? $GLOBALS['collection_mutation_manage']; }
function free_library_user_can_share_collection( $collection ): bool { return free_library_user_can_manage_collection( $collection ); }
function free_library_user_can_manage_group( int $group ): bool { unset( $group ); return false; }
function free_library_user_can_attach_item_to_collection( int $item, int $collection, int $user, bool $existing ): bool {
	unset( $item, $collection, $user, $existing );
	if ( 'database_fault' === $GLOBALS['collection_mutation_attach'] ) { $GLOBALS['wpdb']->last_error = 'secret attach proof detail'; return false; }
	return $GLOBALS['collection_mutation_attach'];
}
function current_user_can( string $capability ): bool { unset( $capability ); return false; }
function sanitize_text_field( $value ): string { return (string) $value; }
function wp_unslash( $value ): string { return (string) $value; }
function free_library_decode_input( $value ): string { return (string) $value; }
function wp_kses_post( $value ): string { return (string) $value; }
function sanitize_title( string $value ): string { return strtolower( str_replace( ' ', '-', $value ) ); }
/** Same-ABI private-creation token boundary with selected native failures. */
final class Free_Library_Sharing_Token {
	/** Queued fixture values or failures.
	 *
	 * @var array
	 */
	public static array $tokens = array();

	/**
	 * Issue the next token or propagate the selected failure.
	 *
	 * @return string Token.
	 * @throws Throwable Selected generation failure.
	 */
	public static function generate(): string {
		if ( self::$tokens ) {
			$token = array_shift( self::$tokens );
			if ( $token instanceof Throwable ) {
				throw $token;
			}
			return $token;
		}
		return str_repeat( 'g', 32 );
	}
}
function free_library_bump_public_cache_version(): void { $GLOBALS['collection_mutation_cache_bumps']++; }
/**
 * Provide native-like users after the persistence boundary.
 *
 * @param int $id Selected user.
 * @return mixed Selected native-like user or malformed diagnostic.
 */
function get_userdata( int $id ): mixed {
	if ( ! empty( $GLOBALS['collection_mutation_replace_during_users'] ) ) {
		$GLOBALS['collection_mutation_user_id'] = 2;
	}
	if ( ! empty( $GLOBALS['collection_mutation_user_lookup_failed'] ) ) {
		$GLOBALS['wpdb']->last_error = 'secret user lookup detail';
	}
	return $GLOBALS['collection_mutation_user_projection'] ?? (object) array(
		'ID'           => $id,
		'display_name' => 'User ' . $id,
	);
}
/**
 * Select a valid absent avatar or contain its provider diagnostic.
 *
 * @param int $id Selected user.
 * @return string|false Synthetic avatar.
 */
function get_avatar_url( int $id ): string|false {
	$GLOBALS['wpdb']->last_error = ! empty( $GLOBALS['collection_mutation_avatar_failed'] ) ? 'secret avatar detail' : '';
	return ! empty( $GLOBALS['collection_mutation_avatar_absent'] ) ? false : 'avatar-' . $id;
}
function rest_url( string $url ): string { return $url; }
function free_library_get_collection_permalink( string $slug ): string { return $slug; }
function free_library_get_request_share_token( $request ): string { unset( $request ); return ''; }

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Finite controller-composition doubles require the native names together.
/** Finite composition seam; the real owner has its own unit/native protocol. */
final class Free_Library_Collection_Record_Service {
	/** Captured normalized calls.
	 *
	 * @var array
	 */
	public static array $calls = array();
	/** Selected owner receipt/refusal.
	 *
	 * @var array|WP_Error
	 */
	public static array|WP_Error $result = array( 'id' => 90 );

	/**
	 * Capture only the normalized owner call.
	 *
	 * @param array $input Normalized fields.
	 * @param int   $actor_id Current principal.
	 * @return array|WP_Error Selected receipt.
	 */
	public static function create( array $input, int $actor_id ): array|WP_Error {
		self::$calls[] = array( $input, $actor_id );
		return self::$result;
	}
	/**
	 * Captured sparse metadata calls.
	 *
	 * @var array
	 */
	public static array $updates = array();
	/**
	 * Selected update receipt.
	 *
	 * @var array|WP_Error
	 */
	public static array|WP_Error $update_result = array( 'id' => 17 );

	/**
	 * Select the persistence owner's update receipt without duplicating its matrix.
	 *
	 * @param int   $id Target identity.
	 * @param array $patch Sparse normalized patch.
	 * @param int   $actor_id Current principal.
	 * @return array|WP_Error
	 */
	public static function update( int $id, array $patch, int $actor_id ): array|WP_Error {
		self::$updates[] = array( $id, $patch, $actor_id );
		return self::$update_result;
	}
}

/** Controller composition selects a receipt; actual sharing SQL is tested separately. */
final class Free_Library_Sharing_Service {
	/** Captured finite owner calls.
	 *
	 * @var array
	 */
	public static array $calls = array();
	/** Selected owner receipt.
	 *
	 * @var mixed
	 */
	public static mixed $result = array( 'id' => 17 );
	/** Replace the principal at the owner boundary.
	 *
	 * @var bool
	 */
	public static bool $change_principal = false;

	/**
	 * Select a result without duplicating storage behavior.
	 *
	 * @param string $entity_type Exact sharing entity kind.
	 * @param int    $id Target identity.
	 * @param array  $intent Finite normalized intent.
	 * @param int    $actor_id Explicit principal.
	 * @return mixed Selected result.
	 * @throws Throwable When the selected owner fails unexpectedly.
	 */
	public static function mutate( string $entity_type, int $id, array $intent, int $actor_id ): mixed {
		self::$calls[] = array( $entity_type, $id, $intent, $actor_id );
		if ( self::$change_principal ) {
			$GLOBALS['collection_mutation_user_id'] = 2;
		}
		if ( self::$result instanceof Throwable ) {
			throw self::$result;
		}
		return self::$result;
	}
}

/** Deletion persistence has a separate actual-owner fixture. */
final class Free_Library_Collection_Deletion_Service {
	/** Captured selected calls.
	 *
	 * @var array
	 */
	public static array $calls = array();
	/** Selected exact receipt or refusal.
	 *
	 * @var mixed
	 */
	public static mixed $result = array( 'id' => 17 );
	/** Replace the current principal during persistence.
	 *
	 * @var bool
	 */
	public static bool $change_principal = false;

	/**
	 * Select persistence without reproducing its transaction matrix.
	 *
	 * @param int $id Exact target.
	 * @param int $actor_id Explicit current principal.
	 * @return mixed
	 * @throws Throwable On the selected unexpected owner failure.
	 */
	public static function delete( int $id, int $actor_id ): mixed {
		self::$calls[] = array( $id, $actor_id );
		if ( self::$change_principal ) {
			$GLOBALS['collection_mutation_user_id'] = 2;
		}
		if ( self::$result instanceof Throwable ) {
			throw self::$result;
		}
		return self::$result;
	}
}

/** Only the post-commit boundary is selected here; cache proofs run separately. */
final class Free_Library_Public_Cache_Completion {
	/** Selected fixed cache completion.
	 *
	 * @var bool
	 */
	public static bool $result = true;
	/** Throw at the selected post-commit callback.
	 *
	 * @var bool
	 */
	public static bool $throw = false;
	/** Change principal during the cache callback.
	 *
	 * @var bool
	 */
	public static bool $change_principal = false;

	/**
	 * Select the finite post-commit follow-up.
	 *
	 * @return bool Selected result.
	 * @throws RuntimeException On the selected cache-completion failure.
	 */
	public static function complete(): bool {
		free_library_bump_public_cache_version();
		if ( self::$throw ) {
			throw new RuntimeException( 'secret cache failure' );
		}
		if ( self::$change_principal ) {
			$GLOBALS['collection_mutation_user_id'] = 2;
		}
		return self::$result;
	}
}
/** Only the membership owner boundary is selected here. */
final class Free_Library_Collection_Membership_Service {
	/** Recorded owner calls.
	 *
	 * @var array
	 */
	public static array $calls = array();
	/** Selected owner answer.
	 *
	 * @var array
	 */
	public static array $result = array(
		'id'              => 17,
		'add_item_ids'    => array( 19 ),
		'remove_item_ids' => array(),
		'added_count'     => 1,
		'removed_count'   => 0,
		'changed'         => true,
	);

	/**
	 * Select membership persistence without reproducing its transaction matrix.
	 *
	 * @param int   $id Exact target.
	 * @param mixed $input Bounded intent.
	 * @param int   $actor_id Explicit current principal.
	 * @return array
	 */
	public static function mutate( int $id, mixed $input, int $actor_id ): array {
		self::$calls[] = array( $id, $input, $actor_id );
		return self::$result;
	}
}
// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

require_once __DIR__ . '/../free-library/includes/class-free-library-database.php';
require_once __DIR__ . '/../free-library/includes/core/class-free-library-sharing-input.php';
require_once __DIR__ . '/../free-library/includes/rest-api/class-free-library-rest-collections-controller.php';

final class Collection_Mutation_Controller extends Free_Library_REST_Collections_Controller {
	public bool $hydrate_error = false;
	/** Throw from the selected hydration boundary.
	 *
	 * @var bool
	 */
	public bool $hydrate_throw = false;
	/** Replace the principal during hydration.
	 *
	 * @var bool
	 */
	public bool $hydrate_change_principal = false;
	/** Selected malformed/alternate hydration.
	 *
	 * @var mixed
	 */
	public mixed $hydrate_data = null;
	/** Count controller follow-up reads.
	 *
	 * @var int
	 */
	public int $hydrate_calls = 0;

	public function get_collection( $request ) {
		++$this->hydrate_calls;
		if ( $this->hydrate_change_principal ) {
			$GLOBALS['collection_mutation_user_id'] = 2;
		}
		if ( $this->hydrate_throw ) {
			throw new RuntimeException( 'secret hydration detail' );
		}
		if ( $this->hydrate_error ) return new WP_Error( 'db_error', 'The collection could not be loaded.', array( 'status' => 500 ) );
		return new WP_REST_Response( $this->hydrate_data ?? array( 'id' => (int) $request['id'] ) );
	}
}
function cm_assert( bool $condition, string $message ): void { if ( ! $condition ) { fwrite( STDERR, "FAIL: {$message}\n" ); exit( 1 ); } $GLOBALS['collection_mutation_assertions']++; }
function cm_error( $value, int $status, string $message ): void { cm_assert( $value instanceof WP_Error, $message . ' returns WP_Error.' ); cm_assert( $status === ( $value->get_error_data()['status'] ?? 0 ), $message . ' has expected status.' ); cm_assert( ! str_contains( $value->get_error_message(), 'secret' ), $message . ' keeps DB detail private.' ); }
/**
 * Reset controller seams independently of actual persistence fixtures.
 *
 * @return array Database and controller.
 */
function cm_reset(): array {
	Free_Library_Sharing_Token::$tokens = array();
	$GLOBALS['wpdb']->reset();
	$GLOBALS['collection_mutation_user_lookup_failed']          = false;
	$GLOBALS['collection_mutation_user_projection']             = null;
	$GLOBALS['collection_mutation_avatar_failed']               = false;
	$GLOBALS['collection_mutation_avatar_absent']               = false;
	$GLOBALS['collection_mutation_cache_bumps']                 = 0;
	$GLOBALS['collection_mutation_manage']                      = true;
	$GLOBALS['collection_mutation_attach']                      = true;
	$GLOBALS['collection_mutation_permission_arguments']        = array();
	$GLOBALS['collection_mutation_manage_by_id']                = array();
	$GLOBALS['collection_mutation_editor']                      = false;
	$GLOBALS['collection_mutation_user_id']                     = 1;
	Free_Library_Collection_Deletion_Service::$calls            = array();
	Free_Library_Collection_Deletion_Service::$result           = array( 'id' => 17 );
	Free_Library_Collection_Deletion_Service::$change_principal = false;
	Free_Library_Sharing_Service::$calls                        = array();
	Free_Library_Sharing_Service::$result                       = array( 'id' => 17 );
	Free_Library_Sharing_Service::$change_principal             = false;
	$GLOBALS['collection_mutation_replace_during_users']        = false;
	Free_Library_Collection_Record_Service::$updates            = array();
	Free_Library_Collection_Record_Service::$update_result      = array( 'id' => 17 );
	Free_Library_Collection_Record_Service::$calls              = array();
	Free_Library_Collection_Record_Service::$result             = array( 'id' => 90 );
	Free_Library_Public_Cache_Completion::$result               = true;
	Free_Library_Public_Cache_Completion::$throw                = false;
	Free_Library_Public_Cache_Completion::$change_principal     = false;
	Free_Library_Collection_Membership_Service::$calls          = array();
	Free_Library_Collection_Membership_Service::$result         = array(
		'id'              => 17,
		'add_item_ids'    => array( 19 ),
		'remove_item_ids' => array(),
		'added_count'     => 1,
		'removed_count'   => 0,
		'changed'         => true,
	);
	return array( $GLOBALS['wpdb'], new Collection_Mutation_Controller() );
}

$GLOBALS['wpdb'] = new Collection_Mutation_DB();

// Metadata storage and transaction faults are proved by the actual record owner.

// The retired replacement is rejected before storage, including malformed and empty values.
foreach ( array( null, false, '11', array(), array( 8, 9 ) ) as $retired_ids ) {
	foreach ( array( 'create_collection', 'update_collection' ) as $method ) {
		[$db, $controller] = cm_reset();
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- This isolated CLI fixture snapshots native scalar rows without WordPress bootstrap.
		$before = json_encode( array( $db->collections, $db->relationships, $db->grants ), JSON_THROW_ON_ERROR );
		$result = $controller->$method(
			new WP_REST_Request(
				'POST',
				'/collections/17',
				array(
					'id'       => 17,
					'title'    => 'Rejected',
					'item_ids' => $retired_ids,
				)
			)
		);
		cm_error( $result, 410, 'Retired membership replacement' );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Compare the exact native synthetic postimage without serialization.
		$after = json_encode( array( $db->collections, $db->relationships, $db->grants ), JSON_THROW_ON_ERROR );
		cm_assert( 'collection_membership_replacement_retired' === $result->get_error_code() && $before === $after && array() === $db->queries && array() === $db->writes, 'Retired input cannot inspect or mutate collection storage.' );
	}
}

// Sharing SQL and transaction faults are proved by its actual owner.

// Route callbacks differentiate a database fault from clean missing/denied records.
[$db, $controller] = cm_reset(); $db->faults = array( 'SELECT * FROM wp_free_library_collections WHERE id = 17' => 'secret callback detail' ); cm_error( $controller->manage_collection_permissions_check( new WP_REST_Request( 'POST', '/collections/17', array( 'id' => 17 ) ) ), 500, 'Manage permission DB failure' );
[$db, $controller] = cm_reset(); unset( $db->collections[17] ); cm_assert( false === $controller->share_collection_permissions_check( new WP_REST_Request( 'POST', '/collections/17/share', array( 'id' => 17 ) ) ), 'Missing sharing permission stays false.' );

// Creation composes its checked owner, cache and exact-identity read without duplicating SQL tests.
foreach ( array(
	'bad_request'        => array(),
	'invalid_visibility' => array(
		'title'      => 'Invalid',
		'visibility' => 'shared',
	),
) as $case => $input ) {
	[$db, $controller] = cm_reset();
	cm_error( $controller->create_collection( new WP_REST_Request( 'POST', '/collections', $input ) ), 400, $case );
	cm_assert( array() === Free_Library_Collection_Record_Service::$calls && 0 === $controller->hydrate_calls && 0 === $GLOBALS['collection_mutation_cache_bumps'], 'Invalid normalization stops before owner and follow-ups.' );
}
foreach ( array( new RuntimeException( 'Private token generation failure.' ), false, null ) as $token_failure ) {
	[$db, $controller]                  = cm_reset();
	Free_Library_Sharing_Token::$tokens = array( $token_failure );
	$result                             = $controller->create_collection(
		new WP_REST_Request(
			'POST',
			'/collections',
			array(
				'title'      => 'Entropy refusal',
				'visibility' => 'private',
			)
		)
	);
	cm_error( $result, 500, 'Private collection token generation refusal' );
	cm_assert( 'db_error' === $result->get_error_code() && array( 'status' => 500 ) === $result->get_error_data(), 'Generation failure returns only the finite error without a committed or uncertain receipt.' );
	cm_assert( array() === Free_Library_Collection_Record_Service::$calls && array() === $db->queries && array() === $db->writes && 0 === $controller->hydrate_calls && 0 === $GLOBALS['collection_mutation_cache_bumps'], 'Generation refusal precedes the record owner and all controller write follow-ups.' );
}
foreach ( array( 403, 500, 503 ) as $owner_status ) {
	[$db, $controller]                                = cm_reset();
	$owner_error                                      = new WP_Error( 'owner_failure', 'Finite owner refusal.', array( 'status' => $owner_status ) );
	Free_Library_Collection_Record_Service::$result = $owner_error;
	$result = $controller->create_collection(
		new WP_REST_Request(
			'POST',
			'/collections',
			array(
				'title'      => 'Refused',
				'visibility' => 'private',
			)
		)
	);
	cm_assert( $result === $owner_error && 1 === count( Free_Library_Collection_Record_Service::$calls ), 'Owner refusal is preserved exactly.' );
	cm_assert( array() === $db->queries && array() === $db->writes && 0 === $controller->hydrate_calls && 0 === $GLOBALS['collection_mutation_cache_bumps'], 'Owner refusal has no controller SQL/cache/hydration.' );
}
[$db, $controller] = cm_reset();
$created           = $controller->create_collection(
	new WP_REST_Request(
		'POST',
		'/collections',
		array(
			'title'        => 'Created',
			'description'  => 'Description',
			'visibility'   => 'private',
			'parent_id'    => '19',
			'bp_group_id'  => '31',
			'term_id'      => '8',
			'display_mode' => 'subcollections',
			'author_id'    => 99,
			'slug'         => 'untrusted',
		)
	)
);
cm_assert( $created instanceof WP_REST_Response && 201 === $created->get_status() && 90 === ( $created->get_data()['id'] ?? 0 ), 'Checked creation returns the hydrated exact ID and 201.' );
cm_assert(
	array(
		array(
			array(
				'title'         => 'Created',
				'description'   => 'Description',
				'term_id'       => 8,
				'parent_id'     => 19,
				'bp_group_id'   => 31,
				'display_mode'  => 'subcollections',
				'visibility'    => 'private',
				'sharing_token' => str_repeat( 'g', 32 ),
			),
			1,
		),
	) === Free_Library_Collection_Record_Service::$calls,
	'The owner receives only normalized fields and the explicit current principal.'
);
cm_assert( 1 === $GLOBALS['collection_mutation_cache_bumps'] && 1 === $controller->hydrate_calls && array() === $db->queries && array() === $db->writes, 'Creation follows the owner with cache/read and owns no SQL in the controller.' );
[$db, $controller]                            = cm_reset();
Free_Library_Public_Cache_Completion::$result = false;
$result                                       = $controller->create_collection(
	new WP_REST_Request(
		'POST',
		'/collections',
		array(
			'title'      => 'Cached later',
			'visibility' => 'private',
		)
	)
);
cm_error( $result, 500, 'Committed cache failure' );
cm_assert( 'collection_creation_committed_cache_failed' === $result->get_error_code() && true === ( $result->get_error_data()['creation_committed'] ?? null ) && 90 === ( $result->get_error_data()['id'] ?? null ) && 0 === $controller->hydrate_calls, 'A failed post-commit cache retains the checked identity and skips hydration.' );
foreach ( array( 'error', 'throw', 'wrong_id', 'missing_id', 'malformed' ) as $case ) {
	[$db, $controller]         = cm_reset();
	$controller->hydrate_error = 'error' === $case;
	$controller->hydrate_throw = 'throw' === $case;
	$controller->hydrate_data  = match ( $case ) {
		'wrong_id' => array( 'id' => 91 ),
		'missing_id' => array(),
		'malformed' => 'invalid',
		default => null,
	};
	$result = $controller->create_collection(
		new WP_REST_Request(
			'POST',
			'/collections',
			array(
				'title'      => 'Read later',
				'visibility' => 'private',
			)
		)
	);
	cm_error( $result, 500, 'Committed read ' . $case );
	cm_assert( 'collection_creation_committed_read_failed' === $result->get_error_code() && true === ( $result->get_error_data()['creation_committed'] ?? null ) && 90 === ( $result->get_error_data()['id'] ?? null ) && 1 === $controller->hydrate_calls && 1 === $GLOBALS['collection_mutation_cache_bumps'], 'Failed or malformed hydration retains only the acknowledged creation identity.' );
}
foreach ( array( 'cache', 'read' ) as $boundary ) {
	[$db, $controller]                                      = cm_reset();
	Free_Library_Public_Cache_Completion::$change_principal = 'cache' === $boundary;
	$controller->hydrate_change_principal                   = 'read' === $boundary;
	$result = $controller->create_collection(
		new WP_REST_Request(
			'POST',
			'/collections',
			array(
				'title'      => 'Private identity',
				'visibility' => 'private',
			)
		)
	);
	cm_error( $result, 500, 'Post-commit principal drift' );
	cm_assert( 'unverified' === ( $result->get_error_data()['transaction_outcome'] ?? null ) && ! array_key_exists( 'id', $result->get_error_data() ) && ! array_key_exists( 'creation_committed', $result->get_error_data() ), 'Replacement principal receives no identity receipt.' );
	cm_assert( ( 'cache' === $boundary ? 0 : 1 ) === $controller->hydrate_calls, 'Cache principal drift cannot start hydration.' );
}
// Locked update outcomes cover target, hierarchy, membership proof, and all transactional writes.
// Metadata composition preserves sparse input and finite owner outcomes.
foreach ( array(
	array( 'title' => '' ),
	array( 'visibility' => 'friends' ),
	array( 'term_id' => -1 ),
	array( 'parent_id' => -1 ),
	array( 'bp_group_id' => -1 ),
) as $invalid_patch ) {
	[$db, $controller] = cm_reset();
	cm_error( $controller->update_collection( new WP_REST_Request( 'PUT', '/collections/17', array_merge( array( 'id' => 17 ), $invalid_patch ) ) ), 400, 'Invalid sparse metadata' );
	cm_assert( array() === Free_Library_Collection_Record_Service::$updates && array() === $db->queries && 0 === $controller->hydrate_calls, 'Bad metadata stops before storage and follow-ups.' );
}
[$db, $controller] = cm_reset();
$response          = $controller->update_collection(
	new WP_REST_Request(
		'PUT',
		'/collections/17',
		array(
			'id'                => 17,
			'title'             => 'Changed',
			'description'       => 'Raw description',
			'term_id'           => '3',
			'parent_id'         => '0',
			'bp_group_id'       => '0',
			'display_mode'      => 'subcollections',
			'visibility'        => 'private',
			'author_id'         => 99,
			'slug'              => 'ignored',
			'status'            => 'ignored',
			'expected_revision' => 5,
		)
	)
);
cm_assert( $response instanceof WP_REST_Response && 200 === $response->get_status() && 17 === $response->get_data()['id'], 'Update hydrates the exact committed identity.' );
cm_assert(
	array(
		array(
			17,
			array(
				'title'         => 'Changed',
				'description'   => 'Raw description',
				'term_id'       => 3,
				'parent_id'     => 0,
				'bp_group_id'   => 0,
				'display_mode'  => 'subcollections',
				'visibility'    => 'private',
			),
			1,
		),
	) === Free_Library_Collection_Record_Service::$updates,
	'Only normalized sparse fields reach the owner.'
);
cm_assert( array() === $db->queries && array() === $db->writes && 1 === $GLOBALS['collection_mutation_cache_bumps'], 'Controller performs no metadata SQL or speculative closure.' );
[$db, $controller] = cm_reset();
$body_override     = $controller->update_collection(
	new WP_REST_Request(
		'PUT',
		'/collections/17',
		array(
			'id'    => 19,
			'title' => 'Route identity wins',
		)
	)
);
cm_assert(
	$body_override instanceof WP_REST_Response
		&& array( array( 17, array( 'title' => 'Route identity wins' ), 1 ) ) === Free_Library_Collection_Record_Service::$updates,
	'A body id never replaces the matched URL collection identity.'
);
foreach ( array( array( 'term_id' => -1 ), array( 'parent_id' => '-2' ), array( 'bp_group_id' => array() ) ) as $malformed_identifier ) {
	[$db, $controller] = cm_reset();
	cm_error( $controller->create_collection( new WP_REST_Request( 'POST', '/collections', array_merge( array( 'title' => 'Malformed' ), $malformed_identifier ) ) ), 400, 'Malformed creation identifier' );
	cm_assert( array() === Free_Library_Collection_Record_Service::$calls, 'Malformed creation identifiers stop before the record owner.' );
}
[$db, $controller] = cm_reset();
cm_error( $controller->create_collection( new WP_REST_Request( 'POST', '/collections', array( 'title' => 'Malformed', 'description' => array( 'raw' ) ) ) ), 400, 'Malformed creation description' );
cm_assert( array() === Free_Library_Collection_Record_Service::$calls, 'A non-string creation description stops before the record owner.' );
[$db, $controller] = cm_reset();
$GLOBALS['collection_mutation_manage_by_id'] = array( 17 => true, 19 => false );
cm_assert(
	true === $controller->manage_collection_permissions_check( new WP_REST_Request( 'POST', '/collections/17', array( 'id' => 19 ) ) )
		&& 17 === (int) ( $GLOBALS['collection_mutation_permission_arguments'][0]->id ?? 0 ),
	'Manage permission keeps the matched URL target, never a body id.'
);
[$db, $controller] = cm_reset();
$GLOBALS['collection_mutation_manage_by_id'] = array( 17 => false, 19 => true );
cm_assert(
	false === $controller->manage_collection_permissions_check( new WP_REST_Request( 'POST', '/collections/17', array( 'id' => 19 ) ) ),
	'Manage permission denies when only the body id would be manageable.'
);
[$db, $controller] = cm_reset();
$controller->update_collection(
	new WP_REST_Request(
		'PUT',
		'/collections/17',
		array(
			'id'            => 17,
			'description'   => null,
			'visibility'    => null,
			'display_mode'  => 'invalid',
		)
	)
);
cm_assert( array( array( 17, array(), 1 ) ) === Free_Library_Collection_Record_Service::$updates, 'Null omissions and ignored display values do not invent replacement fields.' );
foreach ( array(
	new WP_Error( 'forbidden', 'Denied.', array( 'status' => 403 ) ),
	new WP_Error( 'rest_collection_not_found', 'Missing.', array( 'status' => 404 ) ),
	new WP_Error( 'collection_parent_cycle', 'Cycle.', array( 'status' => 409 ) ),
	new WP_Error( 'collection_storage_unavailable', 'Unavailable.', array( 'status' => 503 ) ),
	new WP_Error(
		'db_error',
		'Unverified.',
		array(
			'status'              => 500,
			'transaction_outcome' => 'unverified',
		)
	),
) as $owner_error ) {
	[$db, $controller]                                     = cm_reset();
	Free_Library_Collection_Record_Service::$update_result = $owner_error;
	$result = $controller->update_collection(
		new WP_REST_Request(
			'PUT',
			'/collections/17',
			array(
				'id'    => 17,
				'title' => 'Proposed',
			)
		)
	);
	cm_assert( $result === $owner_error && 1 === count( Free_Library_Collection_Record_Service::$updates ) && 0 === $controller->hydrate_calls && 0 === $GLOBALS['collection_mutation_cache_bumps'], 'Owner refusal retains its exact outcome and cannot run follow-ups.' );
}
[$db, $controller]                            = cm_reset();
Free_Library_Public_Cache_Completion::$result = false;
$result                                       = $controller->update_collection( new WP_REST_Request( 'PUT', '/collections/17', array( 'id' => 17 ) ) );
cm_error( $result, 500, 'Committed update cache failure' );
cm_assert(
	'collection_update_committed_cache_failed' === $result->get_error_code() && array(
		'status'           => 500,
		'update_committed' => true,
		'id'               => 17,
	) === $result->get_error_data() && 0 === $controller->hydrate_calls,
	'Cache failure retains the proved commit and skips hydration.'
);
foreach ( array( 'error', 'throw', 'empty', 'wrong', 'malformed' ) as $read_failure ) {
	[$db, $controller]         = cm_reset();
	$controller->hydrate_error = 'error' === $read_failure;
	$controller->hydrate_throw = 'throw' === $read_failure;
	$controller->hydrate_data  = match ( $read_failure ) {
		'empty' => array(), 'wrong' => array( 'id' => 18 ), 'malformed' => 'not a DTO', default => null,
	};
	$result = $controller->update_collection( new WP_REST_Request( 'PUT', '/collections/17', array( 'id' => 17 ) ) );
	cm_error( $result, 500, 'Committed update read failure' );
	cm_assert(
		'collection_update_committed_read_failed' === $result->get_error_code() && array(
			'status'           => 500,
			'update_committed' => true,
			'id'               => 17,
		) === $result->get_error_data(),
		'Read failure retains the proved update receipt.'
	);
}
foreach ( array( 'cache', 'read' ) as $boundary ) {
	[$db, $controller]                                      = cm_reset();
	Free_Library_Public_Cache_Completion::$change_principal = 'cache' === $boundary;
	$controller->hydrate_change_principal                   = 'read' === $boundary;
	$result = $controller->update_collection( new WP_REST_Request( 'PUT', '/collections/17', array( 'id' => 17 ) ) );
	cm_error( $result, 500, 'Replaced update principal' );
	cm_assert(
		'db_error' === $result->get_error_code() && array(
			'status'              => 500,
			'transaction_outcome' => 'unverified',
		) === $result->get_error_data(),
		'A replacement principal receives no update identity or committed receipt.'
	);
}

// The controller delegates each explicit sharing intent once, with route identity.
foreach ( array(
	array(
		'share_collection',
		array( 'user_ids' => array( 9, 4, 9 ) ),
		array(
			'scope'        => 'share',
			'user_ids'     => array( 4, 9 ),
			'token_action' => 'none',
		),
	),
	array(
		'share_collection',
		array(
			'rotate_token' => true,
			'revoke_token' => true,
		),
		array(
			'scope'        => 'share',
			'user_ids'     => array(),
			'token_action' => 'revoke',
		),
	),
	array(
		'unshare_collection',
		array( 'user_id' => '4' ),
		array(
			'scope'   => 'user',
			'user_id' => 4,
		),
	),
	array( 'unshare_collection', array( 'all_users' => true ), array( 'scope' => 'all' ) ),
) as [ $method, $input, $expected ] ) {
	[$db, $controller] = cm_reset();
	$result            = $controller->$method( new WP_REST_Request( 'POST', '/collections/17/share', array_merge( $input, array( 'id' => 19 ) ) ) );
	cm_assert( array( array( 'collection', 17, $expected, 1 ) ) === Free_Library_Sharing_Service::$calls, 'Owner receives collection kind, normalized intent, captured principal and URL identity, never a body override.' );
	cm_assert( $result instanceof WP_REST_Response && 17 === $result->get_data()['id'] && 0 === $GLOBALS['collection_mutation_cache_bumps'] && array() === $db->writes, 'Controller hydrates its exact owner receipt without repeating storage or public-cache work.' );
}
foreach ( array(
	'share_collection'   => array( 'user_ids' => array( 4 ) ),
	'unshare_collection' => array( 'user_id' => 4 ),
) as $method => $input ) {
	foreach ( array( 403, 404, 409, 500, 503 ) as $owner_status ) {
		[$db, $controller]                    = cm_reset();
		$owner_failure                        = new WP_Error( 'fixed_owner_failure', 'The operation was refused.', array( 'status' => $owner_status ) );
		Free_Library_Sharing_Service::$result = $owner_failure;
		$result                               = $controller->$method( new WP_REST_Request( 'POST', '/collections/17/share', $input ) );
		cm_assert( $result === $owner_failure && array() === $db->queries && 0 === $GLOBALS['collection_mutation_cache_bumps'], 'Owner refusal retains its exact finite outcome without a follow-up read.' );
	}
	foreach ( array( array( 'SELECT *' => 'secret collection refresh detail' ), array( 'SELECT user_id' => 'secret grants refresh detail' ) ) as $faults ) {
		[$db, $controller] = cm_reset();
		$db->faults        = $faults;
		$result            = $controller->$method( new WP_REST_Request( 'POST', '/collections/17/share', $input ) );
		cm_error( $result, 500, 'Committed sharing read failure' );
		cm_assert(
			'collection_sharing_committed_read_failed' === $result->get_error_code() && array(
				'status'            => 500,
				'sharing_committed' => true,
				'id'                => 17,
			) === $result->get_error_data(),
			'Refresh failure retains only the exact committed sharing receipt.'
		);
	}
	foreach ( array( 'owner', 'read' ) as $boundary ) {
		[$db, $controller]                                   = cm_reset();
		Free_Library_Sharing_Service::$change_principal      = 'owner' === $boundary;
		$GLOBALS['collection_mutation_replace_during_users'] = 'read' === $boundary;
		$result = $controller->$method( new WP_REST_Request( 'POST', '/collections/17/share', $input ) );
		cm_error( $result, 500, 'Replaced sharing principal' );
		cm_assert(
			array(
				'status'              => 500,
				'transaction_outcome' => 'unverified',
			) === $result->get_error_data(),
			'A replacement principal receives no identity, secret or committed receipt.'
		);
	}
}
foreach ( array( array( 'id' => 19 ), array( 'id' => '17' ), array(), null, new RuntimeException( 'secret owner detail' ) ) as $bad_receipt ) {
	[$db, $controller]                    = cm_reset();
	Free_Library_Sharing_Service::$result = $bad_receipt;
	$result                               = $controller->share_collection( new WP_REST_Request( 'POST', '/collections/17/share' ) );
	cm_error( $result, 500, 'Unverified sharing acknowledgement' );
	cm_assert(
		array(
			'status'              => 500,
			'transaction_outcome' => 'unverified',
		) === $result->get_error_data() && array() === $db->queries,
		'Malformed owner acknowledgements cannot establish a committed identity or run refresh.'
	);
}
foreach ( array( array( 'user_ids' => array( 4, 0 ) ), array( 'user_ids' => array( '4' ) ), array( 'rotate_token' => 'true' ) ) as $input ) {
	[$db, $controller] = cm_reset();
	cm_error( $controller->share_collection( new WP_REST_Request( 'POST', '/collections/17/share', $input ) ), 400, 'Malformed sharing intent' );
	cm_assert( array() === Free_Library_Sharing_Service::$calls && array() === $db->queries, 'Malformed sharing stops before storage and read work.' );
}
[$db, $controller] = cm_reset();
cm_error( $controller->share_collection( new WP_REST_Request( 'POST', '/collections', array( 'id' => 17 ) ) ), 400, 'Missing sharing route identity' );
cm_assert( array() === Free_Library_Sharing_Service::$calls && array() === $db->queries, 'Body identity cannot replace missing URL identity.' );

// Sharing reads validate every required storage/provider result before projecting grants.
foreach ( array( null, 'invalid', array( (object) array( 'user_id' => 0 ) ), array( (object) array( 'user_id' => 4 ), (object) array( 'user_id' => 4 ) ) ) as $bad_grant_rows ) {
	[$db, $controller]         = cm_reset();
	$db->sharing_rows_override = $bad_grant_rows;
	cm_error( $controller->get_collection_sharing( new WP_REST_Request( 'GET', '/collections/17/share' ) ), 500, 'Malformed sharing projection' );
}
foreach ( array( 'id', 'author_id', 'bp_group_id' ) as $policy_field ) {
	[$db, $controller]                  = cm_reset();
	$db->collections[17]->$policy_field = array( 1 );
	cm_error( $controller->get_collection_sharing( new WP_REST_Request( 'GET', '/collections/17/share' ) ), 500, 'Malformed sharing policy identity' );
}
foreach ( array( 'collection_mutation_user_lookup_failed', 'collection_mutation_avatar_failed' ) as $provider_fault ) {
	[$db, $controller]          = cm_reset();
	$GLOBALS[ $provider_fault ] = true;
	cm_error( $controller->get_collection_sharing( new WP_REST_Request( 'GET', '/collections/17/share' ) ), 500, 'Required sharing provider failure' );
}
foreach ( array(
	false,
	1,
	array(),
	(object) array(
		'ID'           => 8,
		'display_name' => 'Wrong user',
	),
) as $user_projection ) {
	[$db, $controller]                              = cm_reset();
	$GLOBALS['collection_mutation_user_projection'] = $user_projection;
	$result = $controller->get_collection_sharing( new WP_REST_Request( 'GET', '/collections/17/share' ) );
	if ( false === $user_projection ) {
		cm_assert( $result instanceof WP_REST_Response && array() === $result->get_data()['shared_users'], 'Healthy absent WordPress users are omitted without removing their raw grant.' );
	} else {
		cm_error( $result, 500, 'Malformed sharing user' );
	}
}
[$db, $controller]                            = cm_reset();
$GLOBALS['collection_mutation_avatar_absent'] = true;
$result                                       = $controller->get_collection_sharing( new WP_REST_Request( 'GET', '/collections/17/share' ) );
cm_assert( $result instanceof WP_REST_Response && '' === $result->get_data()['shared_users'][0]['avatar'], 'A healthy absent avatar preserves the named recipient with an empty presentation URL.' );
[$db, $controller]                     = cm_reset();
$GLOBALS['collection_mutation_manage'] = false;
cm_error( $controller->get_collection_sharing( new WP_REST_Request( 'GET', '/collections/17/share' ) ), 403, 'Current sharing read denial' );

// Raw token inputs use the dedicated sharing lifecycle, including explicit nulls.
foreach ( array( null, false, '', 'legacy-token', array() ) as $raw_token ) {
	foreach ( array( 'create_collection', 'update_collection' ) as $method ) {
		[$db, $controller] = cm_reset();
		$result            = $controller->$method(
			new WP_REST_Request(
				'create_collection' === $method ? 'POST' : 'PUT',
				'create_collection' === $method ? '/collections' : '/collections/17',
				array(
					'id'            => 17,
					'title'         => 'Unused',
					'sharing_token' => $raw_token,
				)
			)
		);
		cm_error( $result, 410, 'Retired raw collection token' );
		cm_assert( 'collection_sharing_token_input_retired' === $result->get_error_code(), 'Raw token refusal is explicit.' );
		cm_assert( array() === Free_Library_Collection_Record_Service::$calls && array() === Free_Library_Collection_Record_Service::$updates && array() === $db->queries && array() === $db->writes, 'Retired token inputs stop before record persistence and storage.' );
	}
}

// Unsharing admission must never turn an invalid named recipient into a bulk action.
foreach ( array(
	array(),
	array( 'user_id' => 0 ),
	array( 'user_id' => '0' ),
	array( 'user_id' => -4 ),
	array( 'user_id' => 'not-a-user' ),
	array( 'all_users' => 'true' ),
	array(
		'user_id'   => 4,
		'all_users' => true,
	),
) as $invalid_unshare ) {
	[$db, $controller] = cm_reset();
	$before            = array( array_map( 'get_object_vars', $db->collections ), $db->relationships, $db->grants );
	$result            = $controller->unshare_collection( new WP_REST_Request( 'DELETE', '/collections/17/share', array_merge( array( 'id' => 17 ), $invalid_unshare ) ) );
	cm_error( $result, array() === $invalid_unshare ? 410 : 400, 'Unsharing intent refusal' );
	cm_assert( array( array_map( 'get_object_vars', $db->collections ), $db->relationships, $db->grants ) === $before && array() === $db->queries && array() === $db->writes && 0 === $GLOBALS['collection_mutation_cache_bumps'], 'Invalid unsharing cannot inspect storage, begin SQL or revoke a grant.' );
}
[$db, $controller] = cm_reset();
$controller->unshare_collection(
	new WP_REST_Request(
		'DELETE',
		'/collections/17/share',
		array(
			'id'      => 17,
			'user_id' => '4',
		)
	)
);
cm_assert(
	array(
		array(
			'collection',
			17,
			array(
				'scope'   => 'user',
				'user_id' => 4,
			),
			1,
		),
	) === Free_Library_Sharing_Service::$calls,
	'Canonical numeric query IDs retain named-user unsharing.'
);

// Permission callbacks pass hydrated records to helpers, while clean missing and faults remain distinct.
[$db, $controller]                     = cm_reset();
$GLOBALS['collection_mutation_manage'] = false;
cm_assert( false === $controller->manage_collection_permissions_check( new WP_REST_Request( 'POST', '/collections/17', array( 'id' => 17 ) ) ), 'Manage permission clean denial is false.' );
cm_assert( false === $controller->share_collection_permissions_check( new WP_REST_Request( 'POST', '/collections/17/share', array( 'id' => 17 ) ) ), 'Share permission clean denial is false.' );
[$db, $controller] = cm_reset();
cm_assert( true === $controller->manage_collection_permissions_check( new WP_REST_Request( 'POST', '/collections/17', array( 'id' => 17 ) ) ), 'Manage permission clean allow is true.' );
cm_assert( $GLOBALS['collection_mutation_permission_arguments'][0] instanceof stdClass, 'Manage permission passes a hydrated collection object, not an ID.' );
cm_assert( true === $controller->share_collection_permissions_check( new WP_REST_Request( 'POST', '/collections/17/share', array( 'id' => 17 ) ) ), 'Share permission clean allow is true.' );
[$db, $controller]                     = cm_reset();
$GLOBALS['collection_mutation_editor'] = true;
unset( $db->collections[17] );
cm_assert( true === $controller->manage_collection_permissions_check( new WP_REST_Request( 'POST', '/collections/17', array( 'id' => 17 ) ) ), 'Editor manage callback allows an optimistic missing target.' );
cm_assert( true === $controller->share_collection_permissions_check( new WP_REST_Request( 'POST', '/collections/17/share', array( 'id' => 17 ) ) ), 'Editor share callback allows an optimistic missing target.' );
Free_Library_Collection_Deletion_Service::$result = new WP_Error( 'rest_collection_not_found', 'Collection not found.', array( 'status' => 404 ) );
cm_error( $controller->delete_collection( new WP_REST_Request( 'DELETE', '/collections/17', array( 'id' => 17 ) ) ), 404, 'Editor delete handler missing target' );
$GLOBALS['collection_mutation_manage'] = true;

// Deletion composes a checked owner and the authorized pre-delete view exactly once.
[$db, $controller]        = cm_reset();
$controller->hydrate_data = array(
	'id'    => '17',
	'title' => 'Authorized deleted view',
);
$response                 = $controller->delete_collection( new WP_REST_Request( 'DELETE', '/collections/17', array( 'id' => 19 ) ) );
cm_assert(
	$response instanceof WP_REST_Response && 200 === $response->get_status() && array(
		'id'      => 17,
		'title'   => 'Authorized deleted view',
		'message' => 'Collection deleted successfully.',
	) === $response->get_data(),
	'Deletion preserves the authorized view with a native acknowledged route identity.'
);
cm_assert( array( array( 17, 1 ) ) === Free_Library_Collection_Deletion_Service::$calls && 1 === $controller->hydrate_calls && 1 === $GLOBALS['collection_mutation_cache_bumps'] && array() === $db->queries && array() === $db->writes, 'Deletion delegates once without controller SQL or post-delete hydration.' );
foreach ( array( 'hydrate_error', 'hydrate_throw', 'hydrate_change_principal' ) as $view_failure ) {
	[$db, $controller]         = cm_reset();
	$controller->$view_failure = true;
	cm_error( $controller->delete_collection( new WP_REST_Request( 'DELETE', '/collections/17' ) ), 500, 'Unavailable original deletion view' );
	cm_assert( array() === Free_Library_Collection_Deletion_Service::$calls && 0 === $GLOBALS['collection_mutation_cache_bumps'], 'Failed or superseded original views stop before deletion.' );
}
foreach ( array( array(), array( 'id' => 19 ), array( 'id' => array( 17 ) ) ) as $bad_view ) {
	[$db, $controller]        = cm_reset();
	$controller->hydrate_data = $bad_view;
	cm_error( $controller->delete_collection( new WP_REST_Request( 'DELETE', '/collections/17' ) ), 500, 'Malformed original deletion view' );
	cm_assert( array() === Free_Library_Collection_Deletion_Service::$calls && 0 === $GLOBALS['collection_mutation_cache_bumps'], 'Malformed original views cannot authorize a deletion.' );
}
foreach ( array(
	new WP_Error(
		'has_children',
		'Cannot delete a collection that has subcollections.',
		array(
			'status'              => 400,
			'transaction_outcome' => 'rolled_back',
		)
	),
	new WP_Error( 'forbidden', 'Denied.', array( 'status' => 403 ) ),
) as $owner_refusal ) {
	[$db, $controller]                                = cm_reset();
	Free_Library_Collection_Deletion_Service::$result = $owner_refusal;
	$response = $controller->delete_collection( new WP_REST_Request( 'DELETE', '/collections/17' ) );
	cm_assert( $response === $owner_refusal && 0 === $GLOBALS['collection_mutation_cache_bumps'] && 1 === $controller->hydrate_calls, 'Deletion preserves the owner refusal without cache work or another read.' );
}
foreach ( array(
	array(),
	array( 'id' => '17' ),
	array( 'id' => 19 ),
	array(
		'id'    => 17,
		'extra' => true,
	),
	new RuntimeException( 'secret owner detail' ),
) as $bad_acknowledgement ) {
	[$db, $controller]                                = cm_reset();
	Free_Library_Collection_Deletion_Service::$result = $bad_acknowledgement;
	$response = $controller->delete_collection( new WP_REST_Request( 'DELETE', '/collections/17' ) );
	cm_error( $response, 500, 'Unverified deletion acknowledgement' );
	cm_assert(
		array(
			'status'              => 500,
			'transaction_outcome' => 'unverified',
		) === $response->get_error_data() && 0 === $GLOBALS['collection_mutation_cache_bumps'],
		'Unverified deletion exposes no identity or deleted view.'
	);
}
foreach ( array( 'result', 'throw' ) as $cache_failure ) {
	[$db, $controller] = cm_reset();
	if ( 'result' === $cache_failure ) {
		Free_Library_Public_Cache_Completion::$result = false;
	} else {
		Free_Library_Public_Cache_Completion::$throw = true;
	}
	$response = $controller->delete_collection( new WP_REST_Request( 'DELETE', '/collections/17' ) );
	cm_error( $response, 500, 'Committed deletion cache follow-up' );
	cm_assert(
		'collection_delete_committed_cache_failed' === $response->get_error_code() && array(
			'status'           => 500,
			'delete_committed' => true,
			'id'               => 17,
		) === $response->get_error_data() && 1 === $controller->hydrate_calls,
		'Only the exact committed identity is returned after a failed cache follow-up.'
	);
}
foreach ( array( 'owner', 'cache' ) as $replacement_phase ) {
	[$db, $controller] = cm_reset();
	if ( 'owner' === $replacement_phase ) {
		Free_Library_Collection_Deletion_Service::$change_principal = true;
	} else {
		Free_Library_Public_Cache_Completion::$change_principal = true;
	}
	$response = $controller->delete_collection( new WP_REST_Request( 'DELETE', '/collections/17' ) );
	cm_error( $response, 500, 'Superseded deletion principal' );
	cm_assert(
		array(
			'status'              => 500,
			'transaction_outcome' => 'unverified',
		) === $response->get_error_data(),
		'A replacement principal receives neither identity nor the old deleted view.'
	);
}
[$db, $controller] = cm_reset();
cm_error( $controller->delete_collection( new WP_REST_Request( 'DELETE', '/collections', array( 'id' => 17 ) ) ), 400, 'Missing deletion URL identity' );
cm_assert( 0 === $controller->hydrate_calls && array() === Free_Library_Collection_Deletion_Service::$calls && array() === $db->queries, 'A body identity cannot replace an absent deletion URL identity.' );
[$db, $controller]                           = cm_reset();
$GLOBALS['collection_mutation_manage_by_id'] = array(
	17 => false,
	19 => true,
);
cm_assert( false === $controller->manage_collection_permissions_check( new WP_REST_Request( 'DELETE', '/collections/17', array( 'id' => 19 ) ) ), 'Deletion permission also belongs to the URL target.' );
cm_assert( 17 === $GLOBALS['collection_mutation_permission_arguments'][0]->id, 'The management helper receives the route-owned record.' );

// Membership keeps its receipt only while the entry principal stays current
// across the post-commit cache callback.
[$db, $controller]      = cm_reset();
$membership_request     = new WP_REST_Request( 'PATCH', '/collections/17/items' );
$membership_request->set_json_params( array( 'add_item_ids' => array( 19 ) ) );
$membership_response    = $controller->mutate_membership( $membership_request );
cm_assert( $membership_response instanceof WP_REST_Response && 200 === $membership_response->get_status() && array( 'id' => 17, 'add_item_ids' => array( 19 ), 'remove_item_ids' => array(), 'added_count' => 1, 'removed_count' => 0, 'changed' => true ) === $membership_response->get_data(), 'A stable principal receives the membership receipt after the cache callback.' );
cm_assert( array( array( 17, array( 'add_item_ids' => array( 19 ) ), 1 ) ) === Free_Library_Collection_Membership_Service::$calls, 'The membership owner receives the entry principal.' );

[$db, $controller] = cm_reset();
Free_Library_Public_Cache_Completion::$change_principal = true;
$membership_request = new WP_REST_Request( 'PATCH', '/collections/17/items' );
$membership_request->set_json_params( array( 'add_item_ids' => array( 19 ) ) );
$membership_response = $controller->mutate_membership( $membership_request );
cm_error( $membership_response, 500, 'Superseded membership principal' );
cm_assert( array( 'status' => 500, 'transaction_outcome' => 'unverified' ) === $membership_response->get_error_data(), 'A replacement principal receives no membership receipt or target identity.' );

echo 'Collections REST mutation boundary assertions: ' . $GLOBALS['collection_mutation_assertions'] . PHP_EOL;
