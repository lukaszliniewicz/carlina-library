<?php
/**
 * Standalone contract for shared item and collection sharing input.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
}

if ( ! class_exists( 'WP_Error' ) ) {
	$wp_error_stub = new class() {
		/**
		 * Finite error code.
		 *
		 * @var string
		 */
		private string $code;

		/**
		 * Finite error message.
		 *
		 * @var string
		 */
		private string $message;

		/**
		 * Finite error data.
		 *
		 * @var array
		 */
		private array $data;

		/**
		 * Store the finite error fields.
		 *
		 * @param string $code Error code.
		 * @param string $message Error message.
		 * @param array  $data Error data.
		 */
		public function __construct( string $code = '', string $message = '', array $data = array() ) {
			$this->code    = $code;
			$this->message = $message;
			$this->data    = $data;
		}

		/** Return the finite error code. */
		public function get_error_code(): string {
			return $this->code;
		}

		/** Return the finite error message. */
		public function get_error_message(): string {
			return $this->message;
		}

		/** Return the finite error data. */
		public function get_error_data(): array {
			return $this->data;
		}
	};
	class_alias( get_class( $wp_error_stub ), 'WP_Error' );
}

if ( ! function_exists( '__' ) ) {
	/**
	 * Preserve the untranslated source string outside WordPress.
	 *
	 * @param string $text Source text.
	 * @param string $domain Text domain.
	 * @return string Source text.
	 */
	function __( string $text, string $domain = '' ): string {
		unset( $domain );
		return $text;
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-sharing-input.php';

$assertions      = 0;
$assert          = static function ( bool $condition, string $label ) use ( &$assertions ): void {
	++$assertions;
	if ( ! $condition ) {
		unset( $label );
		throw new RuntimeException( 'Sharing input assertion failed.' );
	}
};
$invalid_message = 'Sharing changes require bounded positive user IDs and boolean link actions.';
$assert_error    = static function ( array $params, string $kind ) use ( $assert, $invalid_message ): WP_Error {
	$before           = $params;
	$object_snapshots = array();
	foreach ( $params as $key => $value ) {
		if ( is_object( $value ) ) {
			$object_snapshots[ $key ] = get_object_vars( $value );
		}
	}
	$result = Free_Library_Sharing_Input::share( $params, $kind );
	$assert( $result instanceof WP_Error, 'Malformed intent returns WP_Error.' );
	$assert( 'bad_request' === $result->get_error_code(), 'Malformed intent returns bad_request.' );
	$assert( array( 'status' => 400 ) === $result->get_error_data(), 'Malformed intent returns only status 400.' );
	$assert( $invalid_message === $result->get_error_message(), 'Malformed intent uses the existing finite message.' );
	$assert( $params === $before, 'Malformed input remains unchanged.' );
	foreach ( $object_snapshots as $key => $properties ) {
		$assert( get_object_vars( $params[ $key ] ) === $properties, 'Object input properties remain unchanged.' );
	}
	return $result;
};

$shared_valid_cases = array(
	array( array(), array(), 'none' ),
	array( array( 'user_ids' => array() ), array(), 'none' ),
	array( array( 'user_ids' => array( 9, 2, 9, PHP_INT_MAX ) ), array( 2, 9, PHP_INT_MAX ), 'none' ),
	array( array( 'user_ids' => array_fill( 0, 200, 7 ) ), array( 7 ), 'none' ),
	array( array( 'rotate_token' => true ), array(), 'rotate' ),
	array( array( 'revoke_token' => true ), array(), 'revoke' ),
	array(
		array(
			'user_ids'     => array( 5 ),
			'rotate_token' => true,
			'revoke_token' => true,
		),
		array( 5 ),
		'revoke',
	),
	array(
		array(
			'rotate_token' => false,
			'revoke_token' => false,
		),
		array(),
		'none',
	),
);
$invalid_user_ids   = array(
	0,
	'0',
	null,
	false,
	true,
	1.0,
	array( 1 ),
	(object) array( 'marker' => 'unchanged' ),
	-1,
	'-1',
	'00',
	'01',
	'+1',
	' 1',
	'1 ',
	'1.0',
	'1e0',
	"1\n",
	(string) PHP_INT_MAX . '0',
	str_repeat( '9', strlen( (string) PHP_INT_MAX ) ),
);
$invalid_shared     = array(
	array( 'user_ids' => array_fill( 0, 201, 7 ) ),
	array( 'user_ids' => array( '1' ) ),
	array( 'user_ids' => array( 1, 0 ) ),
	array( 'user_ids' => array( -1 ) ),
	array( 'user_ids' => array( true ) ),
	array( 'user_ids' => array( 1.0 ) ),
	array( 'user_ids' => array( null ) ),
	array( 'user_ids' => array( array( 1 ) ) ),
	array( 'user_ids' => array( 'named' => 1 ) ),
	array( 'user_ids' => null ),
	array( 'user_ids' => 1 ),
	array( 'user_ids' => (object) array( 'marker' => 'unchanged' ) ),
	array( 'user_id' => 1 ),
	array( 'unknown' => 'PRIVATE-SHARE-INPUT-MARKER' ),
	array( 'all_users' => true ),
	array( 'scope' => 'share' ),
	array( 'token_action' => 'rotate' ),
);
foreach ( $invalid_user_ids as $invalid_user_id ) {
	$invalid_shared[] = array( 'user_ids' => array( $invalid_user_id ) );
}
foreach ( array( null, 0, 1, '1', 'true', 'false', array(), (object) array() ) as $invalid_boolean ) {
	$invalid_shared[] = array( 'rotate_token' => $invalid_boolean );
	$invalid_shared[] = array( 'revoke_token' => $invalid_boolean );
}

foreach ( array( 'collection', 'item' ) as $kind ) {
	foreach ( $shared_valid_cases as $case ) {
		list( $params, $expected_users, $expected_action ) = $case;
		$before = $params;
		$actual = Free_Library_Sharing_Input::share( $params, $kind );
		$assert(
			array(
				'scope'        => 'share',
				'user_ids'     => $expected_users,
				'token_action' => $expected_action,
			) === $actual && $before === $params,
			'Common sharing input normalizes identically for both entity kinds.'
		);
	}
	foreach ( $invalid_shared as $params ) {
		$assert_error( $params, $kind );
	}
}

$collection_create_error = $assert_error( array( 'create_token' => true ), 'collection' );
$assert( ! str_contains( $collection_create_error->get_error_message(), 'create_token' ), 'Collection errors do not echo the item-only action key.' );

$item_valid_cases = array(
	array( array( 'create_token' => true ), array(), 'create' ),
	array( array( 'create_token' => false ), array(), 'none' ),
	array(
		array(
			'create_token' => true,
			'rotate_token' => true,
		),
		array(),
		'rotate',
	),
	array(
		array(
			'create_token' => true,
			'rotate_token' => true,
			'revoke_token' => true,
		),
		array(),
		'revoke',
	),
	array(
		array(
			'user_ids'     => array( 11, 3 ),
			'create_token' => true,
		),
		array( 3, 11 ),
		'create',
	),
);
foreach ( $item_valid_cases as $case ) {
	list( $params, $expected_users, $expected_action ) = $case;
	$before = $params;
	$actual = Free_Library_Sharing_Input::share( $params, 'item' );
	$assert(
		array(
			'scope'        => 'share',
			'user_ids'     => $expected_users,
			'token_action' => $expected_action,
		) === $actual && $before === $params,
		'Item-only create intent and revoke/rotate/create precedence are exact.'
	);
}
foreach ( array( null, 0, 1, '1', 'true', 'false', array(), (object) array() ) as $invalid_create_token ) {
	$assert_error( array( 'create_token' => $invalid_create_token ), 'item' );
}
foreach (
	array(
		'create'         => true,
		'generate_token' => true,
	) as $item_alias => $value
) {
	$alias_error = $assert_error( array( $item_alias => $value ), 'item' );
	$assert( ! str_contains( $alias_error->get_error_message(), $item_alias ), 'Unknown item action aliases do not appear in errors.' );
}

$unknown_kind  = 'PRIVATE-UNKNOWN-KIND-MARKER';
$unknown_error = $assert_error( array( 'user_ids' => array( 1 ) ), $unknown_kind );
$assert( ! str_contains( $unknown_error->get_error_message(), $unknown_kind ), 'Unknown entity kinds do not appear in errors.' );
