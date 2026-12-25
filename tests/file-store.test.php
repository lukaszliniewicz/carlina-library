<?php
/**
 * Keeping one new file: the server, Google Drive, and taking it back.
 * Encryption and the upload route are covered by
 * upload-encryption-staging-regression.php.
 *
 * @package FreeLibraryTests
 */

// phpcs:disable Squiz.Commenting, Generic.Commenting, Universal.Files, Generic.Files -- Standalone contract test.

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . '/fake-wordpress/' );

final class WP_Error {
	public function __construct( public string $code = '', public string $message = '', public array $data = array() ) {}
	public function get_error_code(): string {
		return $this->code;
	}
	public function get_error_message(): string {
		return $this->message;
	}
}
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}
function __( string $text, string $domain = '' ): string {
	return $text;
}
function get_option( string $name, mixed $fallback = false ): mixed {
	return $GLOBALS['store_options'][ $name ] ?? $fallback;
}
function free_library_should_encrypt( string $type, int $size, string $name ): bool {
	return false;
}

/** The server's folders. */
final class Free_Library_Local_Storage {
	public static ?WP_Error $refuse = null;
	public static array $calls      = array();
	public function upload_file( array $file, ?string $folder, ?string $name, string $visibility ): string|WP_Error {
		self::$calls[] = array( 'upload', $file['name'], $visibility );
		return self::$refuse ?? 'protected-local://kept';
	}
	public function delete_file( string $reference ): bool {
		self::$calls[] = array( 'delete', $reference );
		return true;
	}
	public static function allowed_extensions(): array {
		return array( 'pdf' );
	}
}

$drive = new class() {
	public bool $authorized = true;
	public bool|string $fails = false;
	public array $calls     = array();
	public function is_authorized(): bool {
		return $this->authorized;
	}
	public function upload_file( string $path, string $name, string $type, int $chunk, bool $private ): array|WP_Error {
		$this->calls[] = array( 'upload', $name, $type, $private );
		return $this->fails ? new WP_Error( is_string( $this->fails ) ? $this->fails : 'drive_down' ) : array( 'id' => 'drive-id' );
	}
	public function delete_file( string $id ): bool {
		$this->calls[] = array( 'delete', $id );
		return true;
	}
};

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-file-store.php';

function store_check( bool $passes, string $label ): void {
	if ( ! $passes ) {
		fwrite( STDERR, "FAIL: {$label}\n" );
		exit( 1 );
	}
}

$GLOBALS['store_options'] = array();
$path                     = tempnam( sys_get_temp_dir(), 'fl-store-' );
file_put_contents( $path, 'content' );
$store = new Free_Library_File_Store( $drive );

store_check( 'server' === $store->destination(), 'the server by default' );
$kept = $store->put( $path, 'book.pdf', 'application/pdf', true );
store_check( array( 'source_type' => 'local_file', 'source_value' => 'protected-local://kept', 'is_encrypted' => false, 'name' => 'book.pdf', 'size' => 7 ) === $kept, 'stored on the server' );
store_check( array( array( 'upload', 'book.pdf', 'private' ) ) === Free_Library_Local_Storage::$calls && is_file( $path ), 'privately, and the file it was given stays' );
store_check( true === $store->discard( $kept ) && array( 'delete', 'protected-local://kept' ) === end( Free_Library_Local_Storage::$calls ), 'and taken back' );

$GLOBALS['store_options']['free_library_gdrive_only_uploads'] = '1';
store_check( 'google_drive' === $store->destination(), 'Drive by the setting for uploads' );
$kept = $store->put( $path, 'book.pdf', 'application/pdf', true );
store_check( array( 'source_type' => 'google_drive', 'source_value' => 'drive-id', 'is_encrypted' => false, 'name' => 'book.pdf', 'size' => 7 ) === $kept, 'stored in Drive' );
store_check( array( 'upload', 'book.pdf', 'application/pdf', true ) === end( $drive->calls ), 'privately' );
store_check( true === $store->discard( $kept ) && array( 'delete', 'drive-id' ) === end( $drive->calls ), 'and taken back' );
store_check( 'local_file' === $store->put( $path, 'book.pdf', 'application/pdf', true, 'local' )['source_type'], 'the server when asked for' );

$drive->fails = true;
store_check( 'upload_failed' === $store->put( $path, 'book.pdf', 'application/pdf', true )->code, 'a failed Drive upload' );
$drive->fails = 'upload_folder_not_private';
store_check( 'upload_folder_not_private' === $store->put( $path, 'book.pdf', 'application/pdf', true )->code, 'which says so when somebody shared the closed folder' );
$drive->authorized = false;
store_check( 'server' === $store->destination(), 'no Drive without authorisation' );
store_check( 'gdrive_error' === $store->put( $path, 'book.pdf', 'application/pdf', true, 'google_drive' )->code, 'and a refusal when it was asked for' );

Free_Library_Local_Storage::$refuse = new WP_Error( 'security_error' );
$refused                            = $store->put( $path, 'book.exe', 'application/octet-stream', true, 'local' );
store_check( 'unsupported_file_type' === $refused->code && 415 === $refused->data['status'], 'a type the server does not take' );
Free_Library_Local_Storage::$refuse = new WP_Error( 'disk_full' );
store_check( 'upload_failed' === $store->put( $path, 'book.pdf', 'application/pdf', true, 'local' )->code, 'any other refusal' );
Free_Library_Local_Storage::$refuse = new WP_Error( 'free_library_private_root_unwritable' );
$refused                            = $store->put( $path, 'book.pdf', 'application/pdf', true, 'local' );
store_check( 'no_private_folder' === $refused->code && 500 === $refused->data['status'], 'a server without a private folder says so' );

unlink( $path );
echo "PASS: file store\n";
