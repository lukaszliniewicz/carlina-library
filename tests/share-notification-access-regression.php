<?php
/**
 * Share notification access must distinguish a real denial from unavailable evidence.
 *
 * @package FreeLibraryTests
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ );
define( 'ARRAY_A', 'ARRAY_A' );

/** Minimal native-style error value. */
class WP_Error {
	/**
	 * Retain only the finite public contract.
	 *
	 * @param string $code Code.
	 */
	public function __construct( private string $code ) {}

	/**
	 * Return the finite code.
	 *
	 * @return string
	 */
	public function get_error_code(): string {
		return $this->code;
	}
}

/**
 * Identify a native-style error.
 *
 * @param mixed $value Candidate.
 * @return bool
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}

/** Minimal user row used by the resolver. */
class WP_User {
	/**
	 * Keep only the fields the resolver inspects.
	 *
	 * @param int $id User ID.
	 */
	public function __construct( public int $ID ) {}
}

/**
 * Return the fixture recipient only.
 *
 * @param int $id User ID.
 * @return WP_User|false
 */
function get_userdata( int $id ): WP_User|false {
	return 3 === $id ? new WP_User( $id ) : false;
}

/** Fixed table-name owner. */
class Free_Library_Database {
	/**
	 * Return this isolated owner.
	 *
	 * @return self
	 */
	public static function instance(): self {
		return new self();
	}

	/**
	 * Resolve only a named fixture table.
	 *
	 * @param string $name Table key.
	 * @return string
	 */
	public function get_table_name( string $name ): string {
		return 'wp_free_library_' . $name;
	}
}

/** Native-like database double returning queued row sets. */
class wpdb {
	/**
	 * Current diagnostic.
	 *
	 * @var string
	 */
	public string $last_error = '';

	/**
	 * Queued result sets, one per read.
	 *
	 * @var array<int,array<int,array<string,mixed>>>
	 */
	public array $queued = array();

	/**
	 * Preserve the statement shape without executing it.
	 *
	 * @param string $sql Statement template.
	 * @param mixed  ...$args Bound values.
	 * @return string
	 */
	public function prepare( string $sql, mixed ...$args ): string {
		return $sql;
	}

	/**
	 * Return the next queued row set.
	 *
	 * @param string $sql Statement.
	 * @param mixed  $output Output shape.
	 * @return array<int,array<string,mixed>>
	 */
	public function get_results( string $sql, mixed $output = null ): array {
		unset( $sql, $output );
		return array_shift( $this->queued ) ?? array();
	}
}

/** Finite store helpers without persistence. */
final class Free_Library_Share_Notification_Store {
	/**
	 * Run one supplied callback as the checked operation.
	 *
	 * @param wpdb     $db Database double.
	 * @param callable $callback Checked operation.
	 * @return mixed
	 */
	public static function checked( wpdb $db, callable $callback ): mixed {
		unset( $db );
		return $callback();
	}

	/**
	 * Accept the captured object while it remains current and clean.
	 *
	 * @param wpdb $db Database double.
	 * @return bool
	 */
	public static function clean( wpdb $db ): bool {
		return '' === $db->last_error && ( $GLOBALS['wpdb'] ?? null ) === $db;
	}

	/**
	 * Return the neutral dependency failure.
	 *
	 * @return WP_Error
	 */
	public static function unavailable(): WP_Error {
		return new WP_Error( 'share_notification_unavailable' );
	}

	/**
	 * Canonicalize a positive native ID.
	 *
	 * @param mixed $value Candidate.
	 * @return int|false
	 */
	public static function positive_id( mixed $value ): int|false {
		if ( is_int( $value ) ) {
			return $value > 0 ? $value : false;
		}
		return is_string( $value ) && 1 === preg_match( '/^[1-9][0-9]*$/D', $value ) ? (int) $value : false;
	}
}

/** Policy double with a fixed item decision. */
final class Free_Library_Policy_Service {
	/**
	 * Decision returned for every item metadata read.
	 *
	 * @var array<string,mixed>
	 */
	public static array $item_decision = array();

	/**
	 * Return the configured item decision.
	 *
	 * @param mixed $item Item row.
	 * @param mixed $share_token Share token.
	 * @param mixed $principal_id Principal.
	 * @return array<string,mixed>
	 */
	public static function decide_item_metadata_view( mixed $item, mixed $share_token = '', mixed $principal_id = null ): array {
		unset( $item, $share_token, $principal_id );
		return self::$item_decision;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-share-notification-access.php';

$GLOBALS['wpdb'] = new wpdb();

/**
 * Seed one exact grant and entity pair.
 *
 * @param wpdb $db Database double.
 * @return void
 */
function share_access_seed( wpdb $db ): void {
	$db->last_error = '';
	$db->queued     = array(
		array(
			array(
				'id'          => '5',
				'entity_type' => 'item',
				'entity_id'   => '10',
				'user_id'     => '3',
				'sender_id'   => '2',
			),
		),
		array(
			array(
				'id'    => '10',
				'title' => 'Private title',
				'slug'  => 'private-title',
			),
		),
	);
}

/**
 * Assert one expected result shape.
 *
 * @param bool   $condition Condition.
 * @param string $message Failure label.
 * @return void
 */
function share_access_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "FAIL: {$message}\n" );
		exit( 1 );
	}
}

share_access_seed( $GLOBALS['wpdb'] );
Free_Library_Policy_Service::$item_decision = array(
	'allowed' => false,
	'reason'  => array( 'code' => 'legacy_item_metadata_unavailable' ),
);
$unavailable = Free_Library_Share_Notification_Access::resolve( 5 );
share_access_assert(
	is_wp_error( $unavailable ) && 'share_notification_unavailable' === $unavailable->get_error_code(),
	'transient item metadata evidence keeps the notification retryable instead of cancelling it'
);

share_access_seed( $GLOBALS['wpdb'] );
Free_Library_Policy_Service::$item_decision = array(
	'allowed' => false,
	'reason'  => array( 'code' => 'legacy_item_metadata_denied' ),
);
share_access_assert( null === Free_Library_Share_Notification_Access::resolve( 5 ), 'an explicit item metadata denial still cancels the notification' );

share_access_seed( $GLOBALS['wpdb'] );
Free_Library_Policy_Service::$item_decision = array(
	'allowed' => 'yes',
	'reason'  => array( 'code' => 'legacy_item_metadata_allowed' ),
);
share_access_assert(
	is_wp_error( Free_Library_Share_Notification_Access::resolve( 5 ) ),
	'a malformed non-boolean decision remains unavailable'
);

fwrite( STDOUT, "Share notification access regression passed.\n" );
