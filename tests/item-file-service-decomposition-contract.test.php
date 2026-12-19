<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- Descriptive contract fixture follows the repository test filename convention.
/**
 * The item-file service keeps orchestration and row validators while receipt
 * journal, transaction/lock guard, trash state and cover recovery live in
 * focused collaborators. This guards the decomposition seams.
 *
 * @package FreeLibraryTests
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/' );

final class WP_Error {
	public $code;
	public $message;
	public $data;
	public function __construct( $code = '', $message = '', $data = array() ) {
		$this->code    = (string) $code;
		$this->message = (string) $message;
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
function __( $text, $domain = null ) {
	unset( $domain );
	return (string) $text;
}
function wp_json_encode( $value ) {
	return json_encode( $value );
}

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-file-service.php';

$checks = array();
$check  = static function ( bool $condition, string $label ) use ( &$checks ): void {
	$checks[ $label ] = $condition;
};

foreach ( array(
	'Free_Library_Item_File_Receipt_Journal',
	'Free_Library_Item_File_Transaction_Guard',
	'Free_Library_Item_File_Trash_State',
	'Free_Library_Item_File_Cover_Recovery',
) as $helper ) {
	$check( class_exists( $helper ), "helper exists: {$helper}" );
}

$check(
	Free_Library_Item_File_Receipt_Journal::operation_hash( 'rename', 1, 2, array( 'idempotency_key' => 'a', 'version_id' => 3 ) )
	=== Free_Library_Item_File_Receipt_Journal::operation_hash( 'rename', 1, 2, array( 'version_id' => 3, 'idempotency_key' => 'b' ) ),
	'receipt operation hash ignores the idempotency key'
);
$check(
	null === Free_Library_Item_File_Receipt_Journal::find_receipt( array(), 'idempotency-key-01', 'hash' ),
	'receipt find returns null without a stored key'
);
$check(
	Free_Library_Item_File_Trash_State::retention_deadline( '2026-01-01 00:00:00', 30 ) === '2026-01-31 00:00:00',
	'trash state computes finite retention deadlines'
);
$check(
	Free_Library_Item_File_Cover_Recovery::cover_tuple_present( array( 'thumbnail_path' => '' ) ) === false
	&& Free_Library_Item_File_Cover_Recovery::cover_tuple_present( array( 'thumbnail_path' => 'cover.jpg' ) ) === true,
	'cover recovery retains tuple presence semantics'
);

$service_methods = array();
foreach ( ( new ReflectionClass( Free_Library_Item_File_Service::class ) )->getMethods() as $method ) {
	$service_methods[ $method->getName() ] = true;
}
foreach ( array(
	'operation_hash',
	'find_receipt',
	'assert_receipt_capacity',
	'store_receipt',
	'persist_extra_and_revision',
	'acquire_item_lock',
	'release_item_lock',
	'begin_transaction',
	'commit_transaction',
	'rollback_transaction',
	'abort',
	'make_trash_marker',
	'retention_deadline',
	'parse_utc_datetime',
	'trash_expired',
	'item_has_cover',
	'cover_clear_decision',
	'cover_tuple',
	'cover_tuple_present',
	'cover_restore_decision',
) as $moved ) {
	$check( ! isset( $service_methods[ $moved ] ), "service no longer owns {$moved}" );
}

$failed = array();
foreach ( $checks as $label => $condition ) {
	if ( ! $condition ) {
		$failed[] = $label;
	}
}
if ( array() !== $failed ) {
	foreach ( $failed as $label ) {
		fwrite( STDERR, "FAIL: {$label}\n" );
	}
	exit( 1 );
}
fwrite( STDOUT, 'Item file service decomposition contract passed (' . count( $checks ) . " checks).\n" );
