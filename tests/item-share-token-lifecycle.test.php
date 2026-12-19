<?php
/**
 * Item-sharing controller orchestration over the checked shared owner boundary.
 *
 * @package FreeLibrary\Tests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

/** Native-like finite error value. */
final class WP_Error {
	/**
	 * Capture a fixed fixture error.
	 *
	 * @param string $code Error code.
	 * @param string $message Error message.
	 * @param array  $data Error details.
	 */
	public function __construct( private string $code, private string $message = '', private array $data = array() ) {}
	/**
	 * Error code.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->code; }
	/**
	 * Error message.
	 *
	 * @return string
	 */
	public function get_error_message(): string {
		return $this->message; }
	/**
	 * Error data.
	 *
	 * @return array
	 */
	public function get_error_data(): array {
		return $this->data; }
}

/** Native-like response retaining actual controller projections. */
final class WP_REST_Response {
	/**
	 * Capture a controller response.
	 *
	 * @param mixed $data Response data.
	 * @param int   $status HTTP status.
	 */
	public function __construct( private mixed $data, private int $status = 200 ) {}
	/**
	 * Response data.
	 *
	 * @return mixed
	 */
	public function get_data(): mixed {
		return $this->data; }
	/**
	 * HTTP status.
	 *
	 * @return int
	 */
	public function get_status(): int {
		return $this->status; }
}

/** Passive native controller base. */
class WP_REST_Controller {}

/** Separate matched URL identity from all other request parameters. */
final class Item_Share_Request {
	/**
	 * Capture an exact request.
	 *
	 * @param array $params Body/query parameters.
	 * @param array $url_params Matched URL parameters.
	 */
	public function __construct( private array $params = array(), private array $url_params = array( 'id' => 41 ) ) {}
	/**
	 * Body/query parameters.
	 *
	 * @return array
	 */
	public function get_params(): array {
		return $this->params; }
	/**
	 * Matched URL parameters.
	 *
	 * @return array
	 */
	public function get_url_params(): array {
		return $this->url_params; }
}

/** Read-only response double; every transaction, state and DML entry is a trap. */
final class Item_Share_DB {
	/**
	 * Current native diagnostic.
	 *
	 * @var string
	 */
	public string $last_error = '';
	/**
	 * Explicit current item state.
	 *
	 * @var array<int,object>
	 */
	public array $items = array();
	/**
	 * Explicit current invitation state.
	 *
	 * @var array
	 */
	public array $shared_access_rows = array();
	/**
	 * Response queries only.
	 *
	 * @var list<string>
	 */
	public array $queries = array();
	/**
	 * Forbidden state/control/write attempts.
	 *
	 * @var int
	 */
	public int $forbidden_calls = 0;
	/**
	 * Caller-owned work, never interpreted by this double.
	 *
	 * @var bool
	 */
	public bool $caller_transaction = false;
	/**
	 * Inject unavailable recipient readback.
	 *
	 * @var bool
	 */
	public bool $failed_users = false;
	/**
	 * Cache count when response metadata is read.
	 *
	 * @var list<int>
	 */
	public array $readback_cache_bumps = array();

	/**
	 * Prepare only the existing response queries with their exact target.
	 *
	 * @param string $sql Native statement.
	 * @param int    $id Matched item ID.
	 * @return string Prepared statement.
	 */
	public function prepare( string $sql, int $id ): string {
		return str_replace( '%d', (string) $id, $sql );
	}
	/**
	 * Read only the existing item-sharing metadata statement.
	 *
	 * @param string $sql Native statement.
	 * @return object|null Current response metadata.
	 * @throws LogicException Unexpected statement.
	 */
	public function get_row( string $sql ): ?object {
		$this->queries[] = $sql;
		if ( 1 !== preg_match( '/^SELECT visibility, sharing_token, content_revision FROM wp_free_library_items WHERE id = ([1-9][0-9]*)$/D', $sql, $match ) ) {
			throw new LogicException( 'Unexpected controller metadata query.' );
		}
		$this->last_error             = '';
		$this->readback_cache_bumps[] = $GLOBALS['item_share_state']['cache_bumps'];
		$item                         = $this->items[ (int) $match[1] ] ?? null;
		return $item ? (object) array(
			'visibility'       => $item->visibility,
			'sharing_token'    => $item->sharing_token,
			'content_revision' => $item->content_revision,
		) : null;
	}
	/**
	 * Read only the existing item-scoped recipient statement.
	 *
	 * @param string $sql Native statement.
	 * @return array|null Current recipients or selected read failure.
	 * @throws LogicException Unexpected statement.
	 */
	public function get_results( string $sql ): ?array {
		$this->queries[] = $sql;
		if ( 1 !== preg_match( "/^SELECT user_id FROM wp_free_library_shared_access WHERE entity_type = 'item' AND entity_id = ([1-9][0-9]*)$/D", $sql, $match ) ) {
			throw new LogicException( 'Unexpected controller recipient query.' );
		}
		$this->last_error = '';
		if ( $this->failed_users ) {
			return null;
		}
		$id = (int) $match[1];
		return array_values( array_map( static fn( array $row ): object => (object) array( 'user_id' => $row['user_id'] ), array_filter( $this->shared_access_rows, static fn( array $row ): bool => 'item' === $row['entity_type'] && $id === $row['entity_id'] ) ) );
	}
	/**
	 * Refuse every undeclared database operation, including native state probes.
	 *
	 * @param string $method Unexpected native method.
	 * @param array  $arguments Unused arguments.
	 * @return never
	 * @throws LogicException Every undeclared database operation.
	 */
	public function __call( string $method, array $arguments ): never {
		unset( $method, $arguments );
		++$this->forbidden_calls;
		throw new LogicException( 'Controller crossed the read-only database boundary.' );
	}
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

/** Passive controller namespace dependency. */
final class Free_Library_REST_API {
	/**
	 * Passive namespace owner.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self(); }
	/**
	 * Existing namespace.
	 *
	 * @return string
	 */
	public function get_namespace(): string {
		return 'free-library/v1'; }
}
/** Passive exact table map. */
final class Free_Library_Database {
	/**
	 * Passive table owner.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self(); }
	/**
	 * Return only the finite fixture table spelling.
	 *
	 * @param string $name Table key.
	 * @return string Native table name.
	 */
	public function get_table_name( string $name ): string {
		return 'wp_free_library_' . $name; }
}
/** Passive unrelated constructor dependency. */
final class Free_Library_Item_Read_Service {}
/** Passive unrelated constructor dependency. */
final class Free_Library_Item_Write_Service {}
/** Passive unrelated constructor dependency. */
final class Free_Library_Group_Adapter {}

/**
 * Translate fixed fixture errors.
 *
 * @param string $text Message.
 * @param string $domain Unused domain.
 * @return string Message.
 */
function __( string $text, string $domain = '' ): string {
	unset( $domain );
	return $text; }
/**
 * Identify native-like errors.
 *
 * @param mixed $value Candidate.
 * @return bool Error identity.
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error; }
/**
 * Current sign-in state.
 *
 * @return bool
 */
function is_user_logged_in(): bool {
	return get_current_user_id() > 0; }
/**
 * Current explicit principal.
 *
 * @return int
 */
function get_current_user_id(): int {
	return $GLOBALS['item_share_state']['user_id']; }
/**
 * Return a healthy native-like user projection.
 *
 * @param int $id Recipient.
 * @return object Current user.
 */
function get_userdata( int $id ): object {
	return (object) array(
		'ID'           => $id,
		'display_name' => 'User ' . $id,
	); }
/**
 * Return a healthy avatar projection.
 *
 * @param int $id Recipient.
 * @return string Avatar URL.
 */
function get_avatar_url( int $id ): string {
	return 'https://example.test/avatar/' . $id; }
/**
 * Checked cache generation.
 *
 * @return string
 */
function free_library_bump_public_cache_version(): string {
	++$GLOBALS['item_share_state']['cache_bumps'];
	return 'test-cache'; }
/**
 * Reprove only the configured current-principal policy observation.
 *
 * @param int $id Exact selected ID.
 * @param int $actor Explicit actor or current-principal default.
 * @return bool Configured authority.
 * @throws RuntimeException Selected policy failure.
 */
function free_library_user_can_share_item( int $id, int $actor = 0 ): bool {
	$GLOBALS['item_share_state']['policy_calls'][] = array( $id, $actor );
	$case_mode                                     = array_shift( $GLOBALS['item_share_state']['policy_modes'] ) ?? 'allow';
	if ( 'diagnostic' === $case_mode ) {
		$GLOBALS['wpdb']->last_error = 'private authority diagnostic';
	}
	if ( 'throw' === $case_mode ) {
		throw new RuntimeException( 'private authority exception' );
	}
	if ( 'drift' === $case_mode ) {
		$GLOBALS['item_share_state']['user_id'] = 8;
	}
	return 'deny' !== $case_mode;
}
/**
 * Return the configured item secret-link issuance decision.
 *
 * @param mixed $item_or_id Selected item or identity.
 * @param int   $actor Explicit actor or current-principal default.
 * @return bool Configured authority.
 */
function free_library_user_can_issue_item_secret_link( $item_or_id, $actor = 0 ): bool {
	$item_id = is_object( $item_or_id ) ? (int) ( $item_or_id->id ?? 0 ) : (int) $item_or_id;
	$GLOBALS['item_share_state']['issue_policy_calls'][] = array( $item_id, (int) $actor );
	$case_mode = array_shift( $GLOBALS['item_share_state']['issue_policy_modes'] ) ?? 'allow';
	return 'deny' !== $case_mode;
}

require_once __DIR__ . '/fixtures/localization-command/class-free-library-public-cache-completion.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-items-controller.php';

/**
 * Fail the finite fixture on a violated assertion.
 *
 * @param bool   $condition Observed result.
 * @param string $message Invariant.
 */
function item_share_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
	++$GLOBALS['item_share_assertions'];
}
/**
 * Build an exact read-only database and configured owner response.
 *
 * @return array Controller and explicit fixture state.
 */
function item_share_reset(): array {
	Free_Library_Public_Cache_Completion::$success  = true;
	Free_Library_Public_Cache_Completion::$throws   = false;
	Free_Library_Public_Cache_Completion::$attempts = 0;
	Free_Library_Sharing_Service::$calls            = array();
	Free_Library_Sharing_Service::$result           = array(
		'id'            => 41,
		'token_changed' => false,
	);
	Free_Library_Sharing_Service::$effect           = null;
	Free_Library_Sharing_Service::$effects          = 0;
	$GLOBALS['item_share_state']                    = array(
		'user_id'            => 7,
		'cache_bumps'        => 0,
		'policy_calls'       => array(),
		'policy_modes'       => array(),
		'issue_policy_calls' => array(),
		'issue_policy_modes' => array(),
	);
	$db                     = new Item_Share_DB();
	$db->items              = array(
		41 => (object) array(
			'visibility'       => 'private',
			'sharing_token'    => null,
			'content_revision' => 4,
			'date_modified'    => 'before',
		),
		42 => (object) array(
			'visibility'       => 'private',
			'sharing_token'    => 'unrelated-link',
			'content_revision' => 8,
			'date_modified'    => 'unrelated',
		),
	);
	$db->shared_access_rows = array(
		array(
			'entity_type' => 'item',
			'entity_id'   => 42,
			'user_id'     => 12,
		),
	);
	$GLOBALS['wpdb']        = $db;
	return array( new Free_Library_REST_Items_Controller(), $db );
}
/**
 * Set one exact already-proved token and invitation commit.
 *
 * @param Item_Share_DB $db Explicit fixture state.
 */
function item_share_committed_effect( Item_Share_DB $db ): void {
	Free_Library_Sharing_Service::$effect = static function () use ( $db ): void {
		$db->items[41]            = (object) array(
			'visibility'       => 'private',
			'sharing_token'    => 'committed-link',
			'content_revision' => 5,
			'date_modified'    => 'committed',
		);
		$db->shared_access_rows[] = array(
			'entity_type' => 'item',
			'entity_id'   => 41,
			'user_id'     => 15,
		);
	};
}
/**
 * Recognize only the fixed unverified acknowledgement error.
 *
 * @param mixed $result Controller reply.
 * @return bool Exact unverified failure.
 */
function item_share_unverified( mixed $result ): bool {
	return $result instanceof WP_Error && 'db_error' === $result->get_error_code() && array(
		'status'              => 500,
		'transaction_outcome' => 'unverified',
	) === $result->get_error_data() && 'The item sharing could not be updated.' === $result->get_error_message();
}

$GLOBALS['item_share_assertions'] = 0;

// Reads may observe caller-owned work without touching its transaction or the owner.
list( $controller, $db ) = item_share_reset();
$db->caller_transaction  = true;
$get                     = $controller->get_item_sharing( new Item_Share_Request() );
$post_read               = $controller->share_item( new Item_Share_Request() );
item_share_assert( $get instanceof WP_REST_Response && $post_read instanceof WP_REST_Response && null === $post_read->get_data()['sharing_token'], 'GET and action-free POST retain the actual nullable read projection.' );
item_share_assert( $db->caller_transaction && 0 === $db->forbidden_calls && array() === Free_Library_Sharing_Service::$calls && 0 === Free_Library_Public_Cache_Completion::$attempts, 'Reads never probe state, control a caller transaction, invoke the owner or complete cache.' );

foreach ( array( array( 'create_token' => 'yes' ), array( 'user_ids' => '2' ), array( 'user_ids' => array( '2' ) ) ) as $malformed ) {
	list( $controller, $db ) = item_share_reset();
	$result                  = $controller->share_item( new Item_Share_Request( $malformed ) );
	item_share_assert( $result instanceof WP_Error && 'bad_request' === $result->get_error_code() && array( 'status' => 400 ) === $result->get_error_data(), 'Representative scalar and boolean aliases return the actual parser error.' );
	item_share_assert( array() === $db->queries && array() === Free_Library_Sharing_Service::$calls && 0 === $db->forbidden_calls, 'Malformed intent stops before owner and response effects.' );
}

foreach ( array(
	array(
		array( 'create_token' => true ),
		array(
			'scope'        => 'share',
			'user_ids'     => array(),
			'token_action' => 'create',
		),
	),
	array(
		array( 'rotate_token' => true ),
		array(
			'scope'        => 'share',
			'user_ids'     => array(),
			'token_action' => 'rotate',
		),
	),
	array(
		array(
			'create_token' => true,
			'rotate_token' => true,
			'revoke_token' => true,
			'user_ids'     => array( 15, 12, 15 ),
		),
		array(
			'scope'        => 'share',
			'user_ids'     => array( 12, 15 ),
			'token_action' => 'revoke',
		),
	),
	array(
		array( 'user_ids' => array( 15 ) ),
		array(
			'scope'        => 'share',
			'user_ids'     => array( 15 ),
			'token_action' => 'none',
		),
	),
) as list( $params, $intent ) ) {
	list( $controller, $db ) = item_share_reset();
	$result                  = $controller->share_item( new Item_Share_Request( $params ) );
	item_share_assert( $result instanceof WP_REST_Response && array( array( 'item', 41, $intent, 7 ) ) === Free_Library_Sharing_Service::$calls, 'Lifecycle actions and sorted unique native recipients reach the fixed owner once.' );
	item_share_assert( 0 === Free_Library_Public_Cache_Completion::$attempts && 0 === $db->forbidden_calls, 'An exact token_changed=false receipt schedules neither cache nor database writes.' );
}

foreach ( array( array( 'user_id' => '15' ), array( 'all_users' => true ) ) as $params ) {
	list( $controller, $db ) = item_share_reset();
	$intent                  = isset( $params['user_id'] ) ? array(
		'scope'   => 'user',
		'user_id' => 15,
	) : array( 'scope' => 'all' );
	$result                  = $controller->unshare_item( new Item_Share_Request( $params ) );
	item_share_assert( $result instanceof WP_REST_Response && array( array( 'item', 41, $intent, 7 ) ) === Free_Library_Sharing_Service::$calls && 0 === $db->forbidden_calls, 'Named and explicit all-users removals forward only their actual parser intent.' );
}

list( $controller, $db ) = item_share_reset();
$request                 = new Item_Share_Request(
	array(
		'id'           => 42,
		'create_token' => true,
	),
	array( 'id' => '41' )
);
item_share_assert( true === $controller->share_item_permissions_check( $request ) && array( 41, 0 ) === $GLOBALS['item_share_state']['policy_calls'][0], 'Permission checks use the matched URL ID despite a competing body ID.' );
$controller->share_item( $request );
item_share_assert( 41 === Free_Library_Sharing_Service::$calls[0][1] && str_ends_with( $db->queries[0], 'id = 41' ), 'POST owner and fresh response retain the URL target.' );
list( $controller, $db ) = item_share_reset();
$get                     = $controller->get_item_sharing( new Item_Share_Request( array( 'id' => 41 ), array( 'id' => 42 ) ) );
item_share_assert( $get instanceof WP_REST_Response && 'unrelated-link' === $get->get_data()['sharing_token'], 'GET body identity cannot replace the URL target.' );
$controller->unshare_item(
	new Item_Share_Request(
		array(
			'id'      => 42,
			'user_id' => 15,
		),
		array( 'id' => 41 )
	)
);
item_share_assert( 41 === Free_Library_Sharing_Service::$calls[0][1], 'DELETE body identity cannot replace the URL target.' );
list( $controller, $db ) = item_share_reset();
$invalid_url             = $controller->share_item(
	new Item_Share_Request(
		array(
			'id'           => 41,
			'create_token' => true,
		),
		array()
	)
);
item_share_assert( $invalid_url instanceof WP_Error && 400 === $invalid_url->get_error_data()['status'] && array() === Free_Library_Sharing_Service::$calls && array() === $db->queries, 'A missing URL target cannot borrow a body ID.' );

foreach ( array(
	null,
	false,
	41,
	array( 'id' => 41 ),
	array(
		'id'            => '41',
		'token_changed' => false,
	),
	array(
		'id'            => 42,
		'token_changed' => true,
	),
	array(
		'id'            => 41,
		'token_changed' => 1,
	),
	array(
		'id'            => 41,
		'token_changed' => false,
		'extra'         => true,
	),
	array(
		'token_changed' => false,
		'id'            => 41,
	),
	new RuntimeException( 'private owner diagnostic' ),
) as $receipt ) {
	list( $controller, $db )              = item_share_reset();
	Free_Library_Sharing_Service::$result = $receipt;
	item_share_committed_effect( $db );
	$result = $controller->share_item( new Item_Share_Request( array( 'create_token' => true ) ) );
	item_share_assert( item_share_unverified( $result ) && 1 === count( Free_Library_Sharing_Service::$calls ) && 1 === Free_Library_Sharing_Service::$effects, 'Malformed or thrown owner acknowledgements return the exact unverified failure after one invocation.' );
	item_share_assert( 'committed-link' === $db->items[41]->sharing_token && 0 === $db->forbidden_calls && array() === $db->queries && 0 === Free_Library_Public_Cache_Completion::$attempts, 'Unverified acknowledgement retains the explicit committed effect without cache, response or compensation.' );
}

list( $controller, $db )              = item_share_reset();
$owner_error                          = new WP_Error(
	'item_storage_unavailable',
	'Selected owner error.',
	array(
		'status'              => 503,
		'transaction_outcome' => 'rolled_back',
	)
);
Free_Library_Sharing_Service::$result = $owner_error;
$result                               = $controller->share_item( new Item_Share_Request( array( 'create_token' => true ) ) );
item_share_assert( $owner_error === $result && array() === $db->queries && 0 === Free_Library_Public_Cache_Completion::$attempts, 'Owner WP_Error identity and completion evidence propagate unchanged.' );

list( $controller, $db )              = item_share_reset();
Free_Library_Sharing_Service::$effect = static function (): void {
	$GLOBALS['item_share_state']['user_id'] = 8;
};
$result                               = $controller->share_item( new Item_Share_Request( array( 'user_ids' => array( 15 ) ) ) );
item_share_assert( item_share_unverified( $result ) && array() === $db->queries && 0 === Free_Library_Public_Cache_Completion::$attempts, 'Principal drift after the owner prevents response and cache admission.' );

foreach ( array( 'success', 'false', 'throw', 'read_failure' ) as $case_mode ) {
	list( $controller, $db )              = item_share_reset();
	Free_Library_Sharing_Service::$result = array(
		'id'            => 41,
		'token_changed' => true,
	);
	item_share_committed_effect( $db );
	Free_Library_Public_Cache_Completion::$success = 'false' !== $case_mode;
	Free_Library_Public_Cache_Completion::$throws  = 'throw' === $case_mode;
	$db->failed_users                              = 'read_failure' === $case_mode;
	$result                                        = $controller->share_item(
		new Item_Share_Request(
			array(
				'create_token' => true,
				'user_ids'     => array( 15 ),
			)
		)
	);
	if ( 'success' === $case_mode ) {
		item_share_assert( $result instanceof WP_REST_Response && 'committed-link' === $result->get_data()['sharing_token'], 'Exact changed receipt completes cache and returns actual fresh readback.' );
	} else {
		$message = 'read_failure' === $case_mode ? 'The item sharing could not be loaded.' : 'The item sharing could not be updated.';
		item_share_assert( $result instanceof WP_Error && 'db_error' === $result->get_error_code() && array( 'status' => 500 ) === $result->get_error_data() && $message === $result->get_error_message(), 'Cache and readback failures return only their established finite error.' );
	}
	item_share_assert( 1 === count( Free_Library_Sharing_Service::$calls ) && 1 === Free_Library_Sharing_Service::$effects && 1 === Free_Library_Public_Cache_Completion::$attempts && 0 === $db->forbidden_calls, 'Completion and readback never repeat the owner, compensate or perform database control/write work.' );
	item_share_assert(
		'committed-link' === $db->items[41]->sharing_token && 5 === $db->items[41]->content_revision && array(
			array(
				'entity_type' => 'item',
				'entity_id'   => 42,
				'user_id'     => 12,
			),
			array(
				'entity_type' => 'item',
				'entity_id'   => 41,
				'user_id'     => 15,
			),
		) === $db->shared_access_rows && 'unrelated-link' === $db->items[42]->sharing_token,
		'All completion outcomes retain exact committed metadata/grants and unrelated state.'
	);
	item_share_assert( in_array( $case_mode, array( 'false', 'throw' ), true ) ? array() === $db->queries : array( 1 ) === $db->readback_cache_bumps, 'Failed cache skips response; acknowledged cache precedes fresh response metadata.' );
}

// Fresh policy refusal after acknowledged persistence preserves that persistence.
foreach ( array( array( 'deny' ), array( 'diagnostic' ), array( 'allow', 'deny' ) ) as $committed_policy_modes ) {
	list( $controller, $db )              = item_share_reset();
	Free_Library_Sharing_Service::$result = array(
		'id'            => 41,
		'token_changed' => true,
	);
	item_share_committed_effect( $db );
	$GLOBALS['item_share_state']['policy_modes'] = $committed_policy_modes;
	$result                                      = $controller->share_item( new Item_Share_Request( array( 'create_token' => true ) ) );
	$committed_status                            = 'diagnostic' === end( $committed_policy_modes ) ? 500 : 403;
	item_share_assert( $result instanceof WP_Error && $committed_status === $result->get_error_data()['status'] && 1 === Free_Library_Public_Cache_Completion::$attempts && 1 === count( Free_Library_Sharing_Service::$calls ) && 1 === Free_Library_Sharing_Service::$effects && 0 === $db->forbidden_calls, 'Fresh policy refusal after cache acknowledgement never compensates or repeats persistence.' );
	item_share_assert( 'committed-link' === $db->items[41]->sharing_token && 5 === $db->items[41]->content_revision && 2 === count( $db->shared_access_rows ), 'Fresh policy failure preserves the exact explicit committed token and invitations.' );
}

foreach ( array( array( 'deny' ), array( 'diagnostic' ), array( 'throw' ), array( 'drift' ), array( 'allow', 'deny' ) ) as $policy_modes ) {
	list( $controller, $db )                     = item_share_reset();
	$GLOBALS['item_share_state']['policy_modes'] = $policy_modes;
	$result                                      = $controller->get_item_sharing( new Item_Share_Request() );
	$case_mode                                   = end( $policy_modes );
	$policy_status                               = in_array( $case_mode, array( 'diagnostic', 'throw' ), true ) ? 500 : 403;
	item_share_assert( $result instanceof WP_Error && $policy_status === $result->get_error_data()['status'] && array() === Free_Library_Sharing_Service::$calls && 0 === $db->forbidden_calls, 'Fresh read policy failures remain finite and never invoke persistence.' );
	item_share_assert( ( 1 === count( $policy_modes ) ? 1 : 2 ) === count( $db->queries ), 'Early policy refusal skips recipients; late refusal follows the complete provider projection.' );
}

printf( "Item share controller orchestration assertions: %d\n", (int) $GLOBALS['item_share_assertions'] );
