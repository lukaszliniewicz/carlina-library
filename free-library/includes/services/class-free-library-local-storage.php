<?php
/**
 * Local file references and held upload ownership.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once dirname( __DIR__ ) . '/core/class-free-library-document-files.php';

/** Shared upload and path contract for the bundled local driver. */
interface Free_Library_Storage_Driver {
	/**
	 * Store a local or uploaded file and return its storage reference.
	 *
	 * @param array<array-key,mixed> $file_array Source file name, temporary path, and declared type.
	 * @param mixed                  $relative_folder Optional storage-relative folder.
	 * @param mixed                  $filename Optional destination name.
	 * @param mixed                  $visibility Only exact 'private' selects protected storage.
	 * @return string|WP_Error Storage reference or finite storage failure.
	 */
	public function upload_file( $file_array, $relative_folder = null, $filename = null, $visibility = 'public' );

	/**
	 * Delete a stored file reference.
	 *
	 * @param mixed $reference Storage reference to delete.
	 * @return true|WP_Error Whether deletion succeeded or a finite failure.
	 */
	public function delete_file( $reference );

	/**
	 * Resolve an existing local file path.
	 *
	 * @param mixed $reference Storage reference to resolve.
	 * @return string Resolved path or an empty string when no safe file exists.
	 */
	public function get_path( $reference );

	/**
	 * Resolve a local file path for writing.
	 *
	 * @param mixed $reference Storage reference to resolve.
	 * @return string|WP_Error Resolved path, an empty string, or a finite failure.
	 */
	public function get_writable_path( $reference );
}

// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- The existing storage contract and its sole bundled implementation share this owner.
/**
 * Local storage upload receipt shape while the copied-file handle is held.
 *
 * @phpstan-type HeldUploadReceipt array{
 * reference:string,
 * path:string,
 * handle:resource,
 * dev:int,
 * ino:int,
 * size:int,
 * sha256:string,
 * root:string,
 * root_dev:int,
 * root_ino:int
 * }
 */
class Free_Library_Local_Storage implements Free_Library_Storage_Driver {
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound

	const PROTECTED_SCHEME = 'protected-local://';

	/** Start of a reference to a file in the bucket (Free_Library_Bucket_Storage::SCHEME). */
	const BUCKET_SCHEME = 'bucket://';

	/**
	 * Public upload root path.
	 *
	 * @var string
	 */
	private $base_dir;
	/**
	 * Configured protected media root path.
	 *
	 * @var string
	 */
	private $protected_dir;

	/**
	 * Resolve storage roots and optionally initialize local storage.
	 *
	 * @param mixed $initialize_storage Whether storage directories may be initialized.
	 */
	public function __construct( $initialize_storage = true ) {
		$upload_dir          = wp_upload_dir( null, (bool) $initialize_storage );
		$this->base_dir      = trailingslashit( $upload_dir['basedir'] ) . 'free-library/';
		$this->protected_dir = $this->resolve_protected_root();

		if ( $initialize_storage && ! file_exists( $this->base_dir ) ) {
			if ( mkdir( $this->base_dir, 0755, true ) ) {
				$this->secure_directory();
			}
		}
	}

	/**
	 * Resolve the configured protected media root.
	 *
	 * Precedence: the FREE_LIBRARY_PRIVATE_MEDIA_DIR constant, its environment
	 * variable, then the free_library_private_media_root filter over the
	 * default sibling of the WordPress root.
	 *
	 * @return string Normalized protected root path.
	 */
	private function resolve_protected_root() {
		$configured = '';
		if ( defined( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR' ) ) {
			$configured = (string) FREE_LIBRARY_PRIVATE_MEDIA_DIR;
		} else {
			$environment = getenv( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR' );
			$configured  = false === $environment ? '' : (string) $environment;
		}

		$default = dirname( rtrim( wp_normalize_path( ABSPATH ), '/\\' ) ) . '/free-library-private';
		$root    = apply_filters( 'free_library_private_media_root', $configured ? $configured : $default );
		return wp_normalize_path( rtrim( (string) $root, '/\\' ) );
	}

	/**
	 * Resolve the web server document root when the host can provide it.
	 *
	 * $_SERVER['DOCUMENT_ROOT'] is absent under WP-CLI and system cron. The
	 * FREE_LIBRARY_DOCUMENT_ROOT constant and free_library_document_root filter
	 * let an operator supply the same fact there so containment stays checked.
	 *
	 * @return string Normalized document root, or an empty string when unknown.
	 */
	private function document_root_path() {
		$document_root = defined( 'FREE_LIBRARY_DOCUMENT_ROOT' ) ? (string) FREE_LIBRARY_DOCUMENT_ROOT : '';
		$document_root = (string) apply_filters( 'free_library_document_root', $document_root );
		if ( '' === trim( $document_root ) && isset( $_SERVER['DOCUMENT_ROOT'] ) && is_string( $_SERVER['DOCUMENT_ROOT'] ) ) {
			// phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Server filesystem path; compared lexically and after realpath canonicalization below.
			$document_root = wp_unslash( $_SERVER['DOCUMENT_ROOT'] );
		}
		$document_root = trim( $document_root );
		return '' === $document_root ? '' : wp_normalize_path( rtrim( $document_root, '/\\' ) );
	}

	/**
	 * Report the resolved protected media root and its readiness without writing.
	 *
	 * The reason is a stable machine token: ready, creatable, not_configured,
	 * not_a_directory, parent_not_writable, or the finite root error code.
	 *
	 * @return array{path:string,ready:bool,reason:string}
	 */
	public function protected_root_status(): array {
		$path = $this->protected_dir;
		if ( '' === $path ) {
			return array(
				'path'   => '',
				'ready'  => false,
				'reason' => 'not_configured',
			);
		}
		$public_error = $this->public_root_error( (string) realpath( $path ) );
		if ( is_wp_error( $public_error ) ) {
			return array(
				'path'   => $path,
				'ready'  => false,
				'reason' => $public_error->get_error_code(),
			);
		}
		if ( file_exists( $path ) ) {
			if ( ! is_dir( $path ) ) {
				return array(
					'path'   => $path,
					'ready'  => false,
					'reason' => 'not_a_directory',
				);
			}
			$validated = $this->validate_protected_root( true );
			return array(
				'path'   => $path,
				'ready'  => ! is_wp_error( $validated ),
				'reason' => is_wp_error( $validated ) ? $validated->get_error_code() : 'ready',
			);
		}
		$existing = $path;
		while ( $existing !== dirname( $existing ) && ! file_exists( $existing ) ) {
			$existing = dirname( $existing );
		}
		$creatable = is_dir( $existing ) && is_writable( $existing );
		return array(
			'path'   => $path,
			'ready'  => $creatable,
			'reason' => $creatable ? 'creatable' : 'parent_not_writable',
		);
	}

	/**
	 * Check the root against the public WordPress and document roots.
	 *
	 * @param string $real_root Canonical root when it exists, otherwise ''.
	 * @return WP_Error|null Containment error or null when it is outside.
	 */
	private function public_root_error( string $real_root ): ?WP_Error {
		$configured   = trailingslashit( wp_normalize_path( $this->protected_dir ) );
		$canonical    = '' !== $real_root ? trailingslashit( wp_normalize_path( $real_root ) ) : $configured;
		$real_abspath = realpath( ABSPATH );
		$abspath_path = $real_abspath ? trailingslashit( wp_normalize_path( $real_abspath ) ) : '';
		if ( '' !== $abspath_path && ( 0 === strpos( $canonical, $abspath_path ) || 0 === strpos( $configured, $abspath_path ) ) ) {
			return new WP_Error( 'free_library_private_root_public', __( 'Protected Free Library media must be stored outside the public WordPress root.', 'free-library' ) );
		}
		$document_root_path = $this->document_root_path();
		if ( '' !== $document_root_path ) {
			$document_root_path = trailingslashit( $document_root_path );
			if ( 0 === strpos( $canonical, $document_root_path ) || 0 === strpos( $configured, $document_root_path ) ) {
				return new WP_Error( 'free_library_private_root_public', __( 'Protected Free Library media must be stored outside the web server document root.', 'free-library' ) );
			}
		}
		$document_root = '' !== $document_root_path ? realpath( $document_root_path ) : false;
		if ( $document_root ) {
			$document_root = trailingslashit( wp_normalize_path( $document_root ) );
			if ( 0 === strpos( $canonical, $document_root ) || 0 === strpos( $configured, $document_root ) ) {
				return new WP_Error( 'free_library_private_root_public', __( 'Protected Free Library media must be stored outside the web server document root.', 'free-library' ) );
			}
		}
		return null;
	}

	/**
	 * Whether a file is private, so that only the Library may hand it out: it
	 * lies in the protected folder, or in the bucket (ADR-0200). Whoever needs a
	 * place on this disk asks in_protected_folder().
	 *
	 * @param mixed $reference Raw storage reference.
	 * @return bool
	 */
	public static function is_protected_reference( $reference ) {
		return self::in_protected_folder( $reference ) || self::is_bucket_reference( $reference );
	}

	/**
	 * Whether a reference leads into the protected folder of this server.
	 *
	 * @param mixed $reference Raw storage reference.
	 */
	public static function in_protected_folder( $reference ): bool {
		return is_string( $reference ) && 0 === strpos( $reference, self::PROTECTED_SCHEME );
	}

	/**
	 * Whether a reference names a file in the bucket, which has no path here.
	 *
	 * @param mixed $reference Raw storage reference.
	 */
	public static function is_bucket_reference( $reference ): bool {
		return is_string( $reference ) && 0 === strpos( $reference, self::BUCKET_SCHEME );
	}

	/**
	 * Whether a file of this name and content is one the Library stores.
	 *
	 * @param string $name          File name.
	 * @param string $path          Readable file.
	 * @param string $declared_mime Media type it is said to be.
	 */
	public function accepts( string $name, string $path, string $declared_mime = '' ): bool {
		return $this->is_allowed_file( sanitize_file_name( $name ), $path, strtolower( trim( $declared_mime ) ) );
	}

	/**
	 * Create and validate the configured protected media root.
	 *
	 * @return true|WP_Error Success or a finite root failure.
	 */
	private function ensure_protected_root() {
		if ( '' === $this->protected_dir ) {
			return new WP_Error( 'free_library_private_root_missing', __( 'The protected Free Library media root is not configured.', 'free-library' ) );
		}
		if ( ! file_exists( $this->protected_dir ) && ! $this->make_private_directory( $this->protected_dir ) ) {
			return new WP_Error(
				'free_library_private_root_unwritable',
				sprintf(
					/* translators: %s: absolute directory path of the protected media root. */
					__( 'The protected Free Library media root could not be created at %s. Set FREE_LIBRARY_PRIVATE_MEDIA_DIR (constant or environment variable) or the free_library_private_media_root filter to a directory PHP can write.', 'free-library' ),
					$this->protected_dir
				)
			);
		}
		// Private material is owner-only even when the root was inherited from
		// an earlier release or created by a wider umask.
		$mode = fileperms( $this->protected_dir );
		if ( false !== $mode && 0700 !== ( $mode & 0777 ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Best effort; validate_protected_root reports an unusable root.
			@chmod( $this->protected_dir, 0700 );
		}

		return $this->validate_protected_root( true );
	}

	/**
	 * Create one directory tree readable only by its owner.
	 *
	 * @param string $directory Absolute directory path.
	 * @return bool Whether the complete tree exists.
	 */
	private function make_private_directory( $directory ) {
		$missing   = array();
		$candidate = (string) $directory;
		while ( '' !== $candidate && ! file_exists( $candidate ) && ! is_link( $candidate ) ) {
			$missing[] = $candidate;
			$parent    = dirname( $candidate );
			if ( $parent === $candidate ) {
				break;
			}
			$candidate = $parent;
		}
		if ( ! file_exists( $directory ) && ! wp_mkdir_p( $directory ) ) {
			// Another request may have made it in the same moment.
			clearstatcache( true, $directory );
			if ( ! is_dir( $directory ) ) {
				return false;
			}
		}
		foreach ( $missing as $created ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A level that cannot be restricted is reported by the caller's writable check.
			@chmod( $created, 0700 );
		}
		return is_dir( $directory );
	}

	/**
	 * Validate the configured protected media root without creating it.
	 *
	 * @param bool $require_writable Whether the root must be writable instead of readable.
	 * @return true|WP_Error Success or a finite validation failure.
	 */
	private function validate_protected_root( $require_writable ) {
		$configured_root = wp_normalize_path( $this->protected_dir );
		if ( preg_match( '#(?:^|/)\.{1,2}(?:/|$)#', $configured_root ) ) {
			return new WP_Error( 'free_library_private_root_invalid', __( 'Protected Free Library media paths must not contain dot segments.', 'free-library' ) );
		}
		$real_root = realpath( $this->protected_dir );
		if ( ! $real_root || ! is_dir( $real_root ) || ( $require_writable ? ! is_writable( $real_root ) : ! is_readable( $real_root ) ) ) {
			return new WP_Error(
				'free_library_private_root_unwritable',
				sprintf(
					/* translators: %s: absolute directory path of the protected media root. */
					__( 'The protected Free Library media root is not writable at %s. Grant PHP write access or point FREE_LIBRARY_PRIVATE_MEDIA_DIR (constant or environment variable) or the free_library_private_media_root filter elsewhere.', 'free-library' ),
					$configured_root
				)
			);
		}
		$public_error = $this->public_root_error( $real_root );
		if ( is_wp_error( $public_error ) ) {
			return $public_error;
		}
		$document_root = $this->document_root_path();
		if ( '' === $document_root ) {
			$real_abspath = realpath( ABSPATH );
			$parent_root  = $real_abspath ? trailingslashit( wp_normalize_path( dirname( $real_abspath ) ) ) : '';
			if ( '' !== $parent_root && 0 === strpos( trailingslashit( wp_normalize_path( $real_root ) ), $parent_root ) ) {
				// CLI and cron have no DOCUMENT_ROOT, so a root beside the
				// WordPress directory cannot be proved outside the web root.
				self::warn_unverified_document_root( $configured_root );
			}
		}

		return true;
	}

	/**
	 * Report once that CLI/cron could not prove document-root containment.
	 *
	 * @param string $configured_root Resolved protected root path.
	 * @return void
	 */
	private static function warn_unverified_document_root( $configured_root ) {
		static $warned = false;
		if ( $warned ) {
			return;
		}
		$warned = true;
		// The message names only the configured root and the explicit setting;
		// it is a one-time operational warning, never a request failure.
		// phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- One-time operational warning naming the root and its setting.
		error_log( 'Free Library: the protected media root ' . $configured_root . ' cannot be proved outside the web server document root because DOCUMENT_ROOT is unavailable (CLI/cron). Define FREE_LIBRARY_DOCUMENT_ROOT (or use the free_library_document_root filter) or keep the root outside the document root.' );
	}

	/**
	 * A folder of the Library's own below its upload folder, guarded like it.
	 *
	 * @param string $name   Folder name, fixed in the code.
	 * @param bool   $create Whether to make it when it is missing.
	 * @return string|null Its path ending in a slash, or null when it is not there or is a link.
	 */
	public function guarded_folder( string $name, bool $create ): ?string {
		$folder = $this->base_dir . $name . '/';
		// A link could lead to somebody else's files.
		if ( is_link( $this->base_dir . $name ) ) {
			return null;
		}
		if ( is_dir( $folder ) ) {
			return $folder;
		}
		if ( ! $create || ! wp_mkdir_p( $folder ) ) {
			return null;
		}
		$this->secure_directory( $folder );
		return $folder;
	}

	/**
	 * A folder of the Library's own in the protected media root, which the web server does not serve.
	 *
	 * @param string $name   Folder names, fixed in the code, separated by slashes.
	 * @param bool   $create Whether to make it when it is missing.
	 * @return string|null Its path ending in a slash, or null when there is no such folder to use.
	 */
	public function protected_folder( string $name, bool $create ): ?string {
		$ready = $create ? $this->ensure_protected_root() : $this->validate_protected_root( false );
		if ( is_wp_error( $ready ) ) {
			return null;
		}
		$folder = $this->protected_dir;
		foreach ( explode( '/', $name ) as $level ) {
			$folder .= '/' . $level;
			// A link could lead to somebody else's files.
			if ( is_link( $folder ) || ( ! is_dir( $folder ) && ( ! $create || ! $this->make_private_directory( $folder ) ) ) ) {
				return null;
			}
		}
		return $folder . '/';
	}

	/**
	 * Put the guard files into a folder.
	 *
	 * @param string $folder Path ending in a slash; the upload folder when empty.
	 */
	private function secure_directory( string $folder = '' ): void {
		$folder = '' === $folder ? $this->base_dir : $folder;
		// 1. Silence is golden
		if ( ! file_exists( $folder . 'index.php' ) ) {
			file_put_contents( $folder . 'index.php', '<?php // Silence is golden' );
		}

		// 2. Prevent PHP execution: Apache 2.4 first, with the 2.2 fallback.
		$rules  = "<FilesMatch \"\\.(php|php5|phtml|phar|pl|py|cgi|asp|aspx)$\">\n";
		$rules .= "<IfModule mod_authz_core.c>\nRequire all denied\n</IfModule>\n";
		$rules .= "<IfModule !mod_authz_core.c>\nOrder Deny,Allow\nDeny from all\n</IfModule>\n";
		$rules .= '</FilesMatch>';
		$guard   = $folder . '.htaccess';
		$current = file_exists( $guard ) ? (string) file_get_contents( $guard ) : '';
		$legacy  = "<FilesMatch \"\\.(php|php5|phtml|phar|pl|py|cgi|asp|aspx)$\">\nOrder Deny,Allow\nDeny from all\n</FilesMatch>";
		// Refresh only our own legacy guard; an operator's custom rules stay.
		if ( $rules !== $current && ( '' === $current || $legacy === $current ) ) {
			file_put_contents( $guard, $rules );
		}
	}

	/**
	 * Extensions accepted for original local storage.
	 *
	 * @return list<string> Lower-case allowed file extensions.
	 */
	public static function allowed_extensions(): array {
		return array_keys( self::allowed_mime_types_by_extension() );
	}

	/**
	 * Allowed detected MIME types indexed by lower-case extension.
	 *
	 * @return array<string,list<string>> Supported extension MIME groups.
	 */
	private static function allowed_mime_types_by_extension(): array {
		return array(
			'pdf'  => array( 'application/pdf' ),
			'epub' => array( 'application/epub+zip', 'application/zip', 'application/x-zip-compressed' ),
			'mobi' => array( 'application/x-mobipocket-ebook' ),
			// The same container as MOBI, which is what PHP calls it.
			'azw3' => array( 'application/x-mobipocket-ebook' ),
			'djvu' => array( 'image/vnd.djvu' ),
			'zip'  => array( 'application/zip', 'application/x-zip-compressed' ),
			'docx' => array( 'application/vnd.openxmlformats-officedocument.wordprocessingml.document', 'application/zip', 'application/x-zip-compressed' ),
			'doc'  => array( 'application/msword', 'application/cdfv2', 'application/x-ole-storage' ),
			'txt'  => array( 'text/plain' ),
			'vtt'  => array( 'text/vtt', 'text/plain' ),
			'csv'  => array( 'text/csv', 'text/plain' ),
			'mp4'  => array( 'video/mp4', 'audio/mp4' ),
			'mov'  => array( 'video/quicktime' ),
			'avi'  => array( 'video/x-msvideo', 'video/avi' ),
			'webm' => array( 'video/webm', 'audio/webm' ),
			'mp3'  => array( 'audio/mpeg' ),
			'wav'  => array( 'audio/wav', 'audio/x-wav' ),
			'ogg'  => array( 'audio/ogg', 'application/ogg' ),
			'oga'  => array( 'audio/ogg', 'application/ogg' ),
			'opus' => array( 'audio/ogg', 'audio/opus', 'application/ogg' ),
			'flac' => array( 'audio/flac', 'audio/x-flac' ),
			'm4a'  => array( 'audio/x-m4a', 'audio/mp4', 'video/mp4' ),
			// PHP calls an MP4 with the audiobook brand a video.
			'm4b'  => array( 'audio/x-m4a', 'audio/x-m4b', 'audio/mp4', 'video/mp4' ),
			'jpg'  => array( 'image/jpeg' ),
			'jpeg' => array( 'image/jpeg' ),
			'png'  => array( 'image/png' ),
			'gif'  => array( 'image/gif' ),
			'webp' => array( 'image/webp' ),
		);
	}

	/**
	 * Strict Allowed Mime Types
	 *
	 * @param mixed  $filename Name used to select the allowed extension.
	 * @param mixed  $path Local file path whose content type is inspected.
	 * @param string $declared_mime Caller-declared MIME type used for encrypted files.
	 * @return bool Whether the extension and detected MIME type are allowed.
	 */
	private function is_allowed_file( $filename, $path, $declared_mime = '' ) {
		$allowed_by_extension = self::allowed_mime_types_by_extension();

		$ext = strtolower( (string) pathinfo( $filename, PATHINFO_EXTENSION ) );
		if ( 'enc' === $ext ) {
			if ( 'application/octet-stream' !== strtolower( (string) $declared_mime ) || ! is_readable( $path ) ) {
				return false;
			}
			// The exemption exists for server-produced ciphertext only. Prove
			// the authenticated FLG1 container instead of trusting a sniffed
			// generic MIME type, which any unidentifiable binary satisfies.
			$prefix = file_get_contents( $path, false, null, 0, 4 );
			return is_string( $prefix ) && 'FLG1' === $prefix;
		}
		if ( ! isset( $allowed_by_extension[ $ext ] ) || ! is_readable( $path ) ) {
			return false;
		}

		$detected_mime = Free_Library_Document_Files::detected_type( (string) $path );
		return '' !== $detected_mime && in_array( $detected_mime, $allowed_by_extension[ $ext ], true );
	}

	/**
	 * Return a storage-relative path with no traversal, scheme, or absolute prefix.
	 *
	 * @param mixed $path Raw path value to normalize.
	 * @param bool  $allow_empty Whether an empty normalized path is allowed.
	 * @return string|WP_Error Normalized relative path or finite validation failure.
	 */
	private function normalize_relative_path( $path, $allow_empty = false ) {
		if ( ! is_string( $path ) || false !== strpos( $path, "\0" ) ) {
			return new WP_Error( 'free_library_invalid_storage_path', __( 'The storage path is invalid.', 'free-library' ) );
		}

		$path = trim( str_replace( '\\', '/', $path ) );
		if ( 0 === strpos( $path, 'free-library/' ) ) {
			$path = substr( $path, strlen( 'free-library/' ) );
		}
		$path = trim( $path, '/' );
		if ( '' === $path ) {
			return $allow_empty ? '' : new WP_Error( 'free_library_invalid_storage_path', __( 'The storage path is empty.', 'free-library' ) );
		}
		if ( preg_match( '#^[a-z][a-z0-9+.-]*:#i', $path ) || preg_match( '#(^|/)\.\.(?:/|$)#', $path ) ) {
			return new WP_Error( 'free_library_invalid_storage_path', __( 'The storage path is outside the configured root.', 'free-library' ) );
		}

		$segments = explode( '/', $path );
		foreach ( $segments as $segment ) {
			if ( '' === $segment || '.' === $segment || '..' === $segment ) {
				return new WP_Error( 'free_library_invalid_storage_path', __( 'The storage path contains an invalid segment.', 'free-library' ) );
			}
		}
		return implode( '/', $segments );
	}

	/**
	 * Check whether a candidate path begins within a root path.
	 *
	 * @param string $candidate Candidate path to check.
	 * @param string $root Root path used for containment.
	 * @return bool Whether the normalized candidate has the root prefix.
	 */
	private function path_is_within( $candidate, $root ) {
		$candidate = wp_normalize_path( (string) $candidate );
		$root      = trailingslashit( wp_normalize_path( (string) $root ) );
		return 0 === strpos( $candidate, $root );
	}

	/**
	 * Generates a date-based folder path
	 *
	 * @return string Relative year-and-month folder path.
	 */
	public function get_upload_path() {
		// phpcs:ignore WordPress.DateTime.RestrictedFunctions.date_date -- Preserve the established server-date storage partition; this value is a path component, not a displayed date.
		$date_path  = date( 'Y/m' ) . '/';
		$target_dir = $this->base_dir . $date_path;

		if ( ! file_exists( $target_dir ) ) {
			wp_mkdir_p( $target_dir );
		}

		return $date_path;
	}

	/**
	 * Gets the relative temporary directory for generating previews.
	 *
	 * @return string Relative temporary folder path.
	 */
	public function get_temp_dir() {
		$temp_dir = $this->base_dir . 'temp/';
		if ( ! file_exists( $temp_dir ) ) {
			wp_mkdir_p( $temp_dir );
		}
		return 'temp/';
	}

	/**
	 * Generates a structured folder path mimicking the GDrive logic.
	 *
	 * @param mixed $item_id Catalogue item identifier included in the folder name.
	 * @param mixed $title Item title used to build the folder name.
	 * @param mixed $author_string Comma-separated author names; the first is included when non-empty.
	 * @param mixed $prefix Optional prefix for the generated folder name.
	 * @return string Generated storage-relative folder path.
	 */
	public function get_item_folder_path( $item_id, $title, $author_string = '', $prefix = '' ) {
		$clean_title  = sanitize_title( substr( $title, 0, 50 ) );
		$clean_author = '';
		if ( ! empty( $author_string ) ) {
			$authors      = explode( ',', $author_string );
			$first_author = trim( $authors[0] );
			$clean_author = '_' . sanitize_title( $first_author );
		}

		$folder_name = $prefix . $item_id . '_' . $clean_title . $clean_author;
		return 'items/' . $folder_name . '/';
	}

	/**
	 * Generates a structured folder path for authors.
	 *
	 * @param mixed $author_id Author identifier included in the folder name.
	 * @param mixed $author_slug Author slug used to build the folder name.
	 * @return string Generated storage-relative author folder path.
	 */
	public function get_author_folder_path( $author_id, $author_slug ) {
		$folder_name = $author_id . '_' . sanitize_title( $author_slug );
		return 'authors/' . $folder_name . '/';
	}

	/**
	 * Garbage Collector for Temporary Files
	 *
	 * A staged version can still reference a temporary preview, so callers
	 * pass every retained storage-relative path and only unreferenced files
	 * older than a week are removed: a form with a chosen preview may stay
	 * open for days before it is saved.
	 *
	 * @param array<array-key,mixed> $retained_relative_paths Storage-relative temp paths still referenced.
	 * @return void No value is returned.
	 */
	public function clean_temp_dir( $retained_relative_paths = array() ) {
		$temp_dir = $this->base_dir . 'temp/';
		// A folder that is a link leads to files that need not be the Library's.
		if ( ! file_exists( $temp_dir ) || is_link( rtrim( $temp_dir, '/' ) ) ) {
			return;
		}
		$retained = array();
		foreach ( (array) $retained_relative_paths as $retained_path ) {
			$relative = $this->normalize_relative_path( $retained_path, true );
			if ( is_string( $relative ) && '' !== $relative ) {
				$retained[ $relative ] = true;
			}
		}

		$files = glob( $temp_dir . '*' );
		$now   = time();
		foreach ( $files as $file ) {
			if ( ! is_file( $file ) || ( $now - filemtime( $file ) < 7 * 86400 ) ) {
				continue;
			}
			if ( isset( $retained[ 'temp/' . basename( $file ) ] ) ) {
				continue;
			}
			@unlink( $file );
		}
	}

	/**
	 * Delete temporary covers and page previews that no version, item or author names.
	 *
	 * Without a clear answer from the database nothing is deleted.
	 *
	 * @param object $wpdb Database port.
	 * @return bool False when what is in use could not be read.
	 */
	public function sweep_temp_dir( object $wpdb ): bool {
		$used = array();
		foreach ( array(
			'item_versions' => array( 'source_value', 'source_metadata' ),
			'items'         => array( 'thumbnail_path', 'og_image_path', 'extra_data' ),
			'authors'       => array( 'photo_path', 'og_photo_path' ),
		) as $table => $columns ) {
			foreach ( $columns as $column ) {
				$name = $wpdb->prefix . 'free_library_' . $table;
				// JSON may write the slash as "\/".
				$texts = $wpdb->get_col( $wpdb->prepare( 'SELECT %i FROM %i WHERE %i LIKE %s OR %i LIKE %s', $column, $name, $column, '%temp/%', $column, '%' . $wpdb->esc_like( 'temp\\/' ) . '%' ) );
				if ( ! is_array( $texts ) || '' !== (string) $wpdb->last_error ) {
					return false;
				}
				foreach ( $texts as $text ) {
					preg_match_all( '#temp\\\\?/([^"/\s?\#]+)#', (string) $text, $found );
					foreach ( $found[1] as $file ) {
						// JSON may also write a letter as its number.
						$plain = json_decode( '"' . $file . '"' );
						$plain = is_string( $plain ) ? $plain : $file;
						array_push( $used, 'temp/' . $plain, 'temp/' . rawurldecode( $plain ) );
					}
				}
			}
		}
		$this->clean_temp_dir( $used );
		return true;
	}

	/**
	 * Uploads a file from an HTTP upload or local migration source.
	 *
	 * @param array<array-key,mixed> $file_array Source file name, temporary path, and declared type.
	 * @param mixed                  $relative_folder Optional storage-relative folder.
	 * @param mixed                  $filename Optional destination name.
	 * @param mixed                  $visibility Only exact 'private' selects protected storage.
	 * @return string|WP_Error Storage reference or finite failure.
	 */
	public function upload_file( $file_array, $relative_folder = null, $filename = null, $visibility = 'public' ) {
		return $this->store_upload( $file_array, $relative_folder, $filename, $visibility, false );
	}

	/**
	 * Copy a local source while retaining its exclusive destination handle.
	 *
	 * @param array<array-key,mixed> $file_array Existing local upload inputs.
	 * @param mixed                  $relative_folder Optional destination folder.
	 * @param mixed                  $filename Optional destination basename.
	 * @param mixed                  $visibility Only exact 'private' selects protected storage.
	 * @return array<array-key,mixed>|WP_Error Held copy receipt; callers reprove fields at this overridable boundary.
	 */
	public function upload_file_with_ownership( $file_array, $relative_folder = null, $filename = null, $visibility = 'public' ) {
		if ( ! empty( $file_array['tmp_name'] ) && is_uploaded_file( $file_array['tmp_name'] ) ) {
			return new WP_Error( 'invalid_file', __( 'File is missing.', 'free-library' ) );
		}
		return $this->store_upload( $file_array, $relative_folder, $filename, $visibility, true );
	}

	/**
	 * Share validation and exclusive allocation with the ordinary upload API.
	 *
	 * @param array<array-key,mixed> $file_array Existing upload inputs.
	 * @param mixed                  $relative_folder Optional destination folder.
	 * @param mixed                  $filename Optional destination basename.
	 * @param mixed                  $visibility Only exact 'private' selects protected storage.
	 * @param bool                   $keep_ownership Whether to retain a local copy receipt.
	 * @return string|array|WP_Error Storage reference, held receipt, or finite failure.
	 * @phpstan-return ($keep_ownership is true ? HeldUploadReceipt|WP_Error : string|WP_Error)
	 */
	private function store_upload( $file_array, $relative_folder, $filename, $visibility, $keep_ownership ) {
		if ( empty( $file_array['tmp_name'] ) || empty( $file_array['name'] ) ) {
			return new WP_Error( 'invalid_file', __( 'File is missing.', 'free-library' ) );
		}
		if ( is_dir( $this->base_dir ) ) {
			// Keep the public-directory guard current for existing installs;
			// an operator's own .htaccess rules are left untouched.
			$this->secure_directory();
		}

		$declared_mime = isset( $file_array['type'] ) ? strtolower( trim( (string) $file_array['type'] ) ) : '';
		$target_name   = $filename ? sanitize_file_name( $filename ) : sanitize_file_name( $file_array['name'] );
		if ( ! $this->is_allowed_file( $target_name, $file_array['tmp_name'], $declared_mime ) ) {
			return new WP_Error( 'security_error', __( 'File type not allowed for security reasons.', 'free-library' ) );
		}

		$folder = $relative_folder ? $this->normalize_relative_path( $relative_folder ) : trim( $this->get_upload_path(), '/' );
		if ( is_wp_error( $folder ) ) {
			return $folder;
		}
		$folder     = trailingslashit( $folder );
		$is_private = 'private' === $visibility;
		if ( $is_private ) {
			$ready = $this->ensure_protected_root();
			if ( is_wp_error( $ready ) ) {
				return $ready;
			}
		}
		$target_root = $is_private ? trailingslashit( $this->protected_dir ) : $this->base_dir;
		$target_dir  = wp_normalize_path( $target_root . $folder );
		if ( ! $this->path_is_within( $target_dir, $target_root ) ) {
			return new WP_Error( 'free_library_invalid_storage_path', __( 'The destination is outside the configured storage root.', 'free-library' ) );
		}
		if ( ! file_exists( $target_dir ) ) {
			$created = $is_private ? $this->make_private_directory( $target_dir ) : wp_mkdir_p( $target_dir );
			if ( ! $created ) {
				return new WP_Error( 'mkdir_failed', __( 'Could not create directory', 'free-library' ) );
			}
		}
		$real_target_dir  = realpath( $target_dir );
		$real_target_root = realpath( $target_root );
		if ( ! $real_target_dir || ! $real_target_root || ! is_dir( $real_target_dir ) || ! $this->path_is_within( $real_target_dir, $real_target_root ) ) {
			return new WP_Error( 'free_library_invalid_storage_path', __( 'The destination is outside the configured storage root.', 'free-library' ) );
		}

		$reservation = $this->reserve_upload_destination( trailingslashit( $real_target_dir ), $target_name, $is_private );
		if ( is_wp_error( $reservation ) ) {
			return $reservation;
		}
		$target_file   = $reservation['path'];
		$target_handle = $reservation['handle'];
		$source_handle = null;
		$source_stat   = null;
		$held_stat     = null;
		$success       = false;
		$receipt       = null;
		$source        = $file_array['tmp_name'];

		try {
			if ( is_uploaded_file( $source ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A missing HTTP source is a finite storage failure.
				$source_stat = @stat( $source );
				$held_stat   = fstat( $target_handle );
				clearstatcache( true, $target_file );
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing reservation identity refuses the native move.
				$target_stat = @lstat( $target_file );
				if ( is_array( $source_stat ) && $source_stat['size'] >= 0
					&& is_array( $held_stat ) && is_array( $target_stat )
					&& 0100000 === ( $target_stat['mode'] & 0170000 )
					&& $held_stat['dev'] === $target_stat['dev'] && $held_stat['ino'] === $target_stat['ino'] ) {
					// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_move_uploaded_file, WordPress.PHP.NoSilencedErrors.Discouraged -- Native HTTP upload provenance and finite failure are required; the reservation is held across the move.
					$success = @move_uploaded_file( $source, $target_file );
					if ( $success ) {
						clearstatcache( true, $target_file );
						// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Stored-file validation failures retain the uncertain moved target.
						$stored_stat = @lstat( $target_file );
						$success     = is_array( $stored_stat ) && 0100000 === ( $stored_stat['mode'] & 0170000 ) && $source_stat['size'] === $stored_stat['size'];
					}
				}
			} else {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- Copy from a native local stream into the held exclusive reservation; expose only finite errors.
				$source_handle = @fopen( $source, 'rb' );
				if ( is_resource( $source_handle ) ) {
					$source_stat = fstat( $source_handle );
					if ( is_array( $source_stat ) && $source_stat['size'] >= 0 && 0100000 === ( $source_stat['mode'] & 0170000 ) ) {
						// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A failed native stream copy must return the established finite storage error.
						$copied = @stream_copy_to_stream( $source_handle, $target_handle );
						// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Flush failure is checked before accepting the copy.
						$flushed   = @fflush( $target_handle );
						$held_stat = fstat( $target_handle );
						clearstatcache( true, $target_file );
						// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A concurrently missing target is a finite ownership failure.
						$target_stat = @lstat( $target_file );
						$success     = $copied === $source_stat['size'] && $flushed
							&& is_array( $held_stat ) && is_array( $target_stat )
							&& 0100000 === ( $target_stat['mode'] & 0170000 )
							&& $held_stat['dev'] === $target_stat['dev'] && $held_stat['ino'] === $target_stat['ino']
							&& $source_stat['size'] === $held_stat['size'] && $source_stat['size'] === $target_stat['size'];
					}
				}
			}
			if ( $success && $keep_ownership ) {
				$digest = $this->hash_upload_handle( $target_handle, $source_stat['size'] );
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A missing canonical root refuses ownership without disclosing its path.
				$root_stat = @lstat( $real_target_root );
				$success   = is_string( $digest ) && is_array( $root_stat ) && 0040000 === ( $root_stat['mode'] & 0170000 );
				if ( $success ) {
					$receipt = array(
						'reference' => $is_private ? self::PROTECTED_SCHEME . $folder . $reservation['filename'] : 'free-library/' . $folder . $reservation['filename'],
						'path'      => $target_file,
						'handle'    => $target_handle,
						'dev'       => $held_stat['dev'],
						'ino'       => $held_stat['ino'],
						'size'      => $source_stat['size'],
						'sha256'    => $digest,
						'root'      => $real_target_root,
						'root_dev'  => $root_stat['dev'],
						'root_ino'  => $root_stat['ino'],
					);
				}
			}
		} finally {
			if ( ! $success ) {
				$this->release_failed_upload_reservation( $target_file, $target_handle );
			}
			if ( is_resource( $source_handle ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the native source stream on every exit.
				fclose( $source_handle );
			}
			if ( ! $success || ! $keep_ownership || ! is_array( $receipt ) ) {
				// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Keep the reserved inode open through cleanup reproof or return it to the explicit owner.
				fclose( $target_handle );
			}
		}

		if ( ! $success ) {
			return new WP_Error( 'move_failed', __( 'Could not save file to local storage', 'free-library' ) );
		}
		return $keep_ownership ? $receipt : ( $is_private ? self::PROTECTED_SCHEME . $folder . $reservation['filename'] : 'free-library/' . $folder . $reservation['filename'] );
	}


	/**
	 * Remove only an unchanged local copy whose original handle remains open.
	 *
	 * @param array<array-key,mixed> $receipt Receipt value to validate for owned-file deletion.
	 * @return true|WP_Error Proven removal or finite ownership refusal.
	 */
	public function delete_owned_upload( array $receipt ) {
		$failure = new WP_Error( 'free_library_upload_ownership_invalid', __( 'The uploaded copy could not be removed safely.', 'free-library' ) );
		if ( ! $this->upload_receipt_matches( $receipt ) ) {
			return $failure;
		}
		$digest = $this->hash_upload_handle( $receipt['handle'], $receipt['size'] );
		if ( ! is_string( $digest ) || ! hash_equals( $receipt['sha256'], $digest ) || ! $this->upload_receipt_matches( $receipt ) ) {
			return $failure;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- Delete only the held, unchanged copied inode after path, root and digest reproof.
		return @unlink( $receipt['path'] ) ? true : $failure;
	}

	/**
	 * Close the held native handle and invalidate the caller's receipt.
	 *
	 * @param array<array-key,mixed> $receipt Receipt passed by reference and invalidated after release.
	 * @return void No value is returned.
	 */
	public function release_upload_ownership( array &$receipt ) {
		if ( isset( $receipt['handle'] ) && is_resource( $receipt['handle'] ) && 'stream' === get_resource_type( $receipt['handle'] ) ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release the explicit native upload owner on every caller exit.
			fclose( $receipt['handle'] );
		}
		$receipt = array();
	}

	/**
	 * Check the configured root, path and original held inode without reopening it.
	 *
	 * Filesystem identities can change between successive proofs.
	 *
	 * @phpstan-impure
	 * @param array<array-key,mixed> $receipt Receipt value whose recorded identities are rechecked.
	 * @return bool Whether every recorded ownership identity still matches.
	 */
	private function upload_receipt_matches( array $receipt ) {
		foreach ( array( 'reference', 'path', 'sha256', 'root' ) as $key ) {
			if ( ! isset( $receipt[ $key ] ) || ! is_string( $receipt[ $key ] ) || '' === $receipt[ $key ] ) {
				return false;
			}
		}
		foreach ( array( 'dev', 'ino', 'size', 'root_dev', 'root_ino' ) as $key ) {
			if ( ! isset( $receipt[ $key ] ) || ! is_int( $receipt[ $key ] ) || $receipt[ $key ] < 0 ) {
				return false;
			}
		}
		if ( ! isset( $receipt['handle'] ) || ! is_resource( $receipt['handle'] ) || 'stream' !== get_resource_type( $receipt['handle'] ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $receipt['sha256'] ) ) {
			return false;
		}
		$private = self::is_protected_reference( $receipt['reference'] );
		$prefix  = $private ? self::PROTECTED_SCHEME : 'free-library/';
		if ( 0 !== strpos( $receipt['reference'], $prefix ) ) {
			return false;
		}
		$relative = $this->normalize_relative_path( substr( $receipt['reference'], strlen( $prefix ) ) );
		$root     = realpath( $private ? $this->protected_dir : $this->base_dir );
		if ( is_wp_error( $relative ) || ! $root || $root !== $receipt['root'] || $root . '/' . $relative !== $receipt['path'] || realpath( $receipt['path'] ) !== $receipt['path'] ) {
			return false;
		}
		clearstatcache( true, $receipt['path'] );
		clearstatcache( true, $root );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing path or root identity retains the uncertain copy.
		$path_stat = @lstat( $receipt['path'] );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing path or root identity retains the uncertain copy.
		$root_stat = @lstat( $root );
		$held_stat = fstat( $receipt['handle'] );
		return is_array( $path_stat ) && is_array( $root_stat ) && is_array( $held_stat )
			&& 0100000 === ( $path_stat['mode'] & 0170000 ) && 0100000 === ( $held_stat['mode'] & 0170000 ) && 0040000 === ( $root_stat['mode'] & 0170000 )
			&& $root_stat['dev'] === $receipt['root_dev'] && $root_stat['ino'] === $receipt['root_ino']
			&& $path_stat['dev'] === $receipt['dev'] && $held_stat['dev'] === $receipt['dev']
			&& $path_stat['ino'] === $receipt['ino'] && $held_stat['ino'] === $receipt['ino']
			&& $path_stat['size'] === $receipt['size'] && $held_stat['size'] === $receipt['size'];
	}

	/**
	 * Hash exactly the held copy bytes, without resolving its pathname again.
	 *
	 * @param resource $handle Held local-copy stream.
	 * @param int      $size Expected copied size.
	 * @return string|false SHA256 or finite stream failure.
	 */
	private function hash_upload_handle( $handle, $size ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fseek, WordPress.PHP.NoSilencedErrors.Discouraged -- Hash the held native reservation rather than reopening a target pathname.
		if ( 0 !== @fseek( $handle, 0 ) ) {
			return false;
		}
		$context = hash_init( 'sha256' );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A native stream hashing failure is a finite ownership refusal.
		$hashed = @hash_update_stream( $context, $handle );
		return $hashed === $size ? hash_final( $context ) : false;
	}

	/**
	 * Reserve one cooperative upload destination without reopening its inode.
	 *
	 * @param string $target_dir Proven canonical destination directory, with trailing slash.
	 * @param string $target_name Sanitized original target name.
	 * @param bool   $private Whether the destination is the protected store.
	 * @return array{handle:resource, path:string, filename:string}|WP_Error Reserved handle, destination path, basename, or finite failure.
	 */
	private function reserve_upload_destination( $target_dir, $target_name, $private = false ) {
		for ( $attempt = 0; $attempt < 32; ++$attempt ) {
			$filename = wp_unique_filename( $target_dir, $target_name );
			if ( ! $this->is_safe_upload_basename( $filename ) ) {
				return new WP_Error( 'free_library_invalid_storage_path', __( 'The destination is outside the configured storage root.', 'free-library' ) );
			}
			$target_file = $target_dir . $filename;
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- Native exclusive creation is the ownership boundary; WP_Filesystem cannot reserve and retain this inode.
			$handle = @fopen( $target_file, 'x+b' );
			if ( is_resource( $handle ) ) {
				if ( $private ) {
					// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- An unsecurable private reservation is removed and retried as a finite storage failure.
					if ( ! @chmod( $target_file, 0600 ) ) {
						// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Release the unusable reservation handle.
						fclose( $handle );
						// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- Remove only the just-created unsecured reservation.
						@unlink( $target_file );
						return new WP_Error( 'move_failed', __( 'Could not save file to local storage', 'free-library' ) );
					}
				}
				return array(
					'handle'   => $handle,
					'path'     => $target_file,
					'filename' => $filename,
				);
			}
			clearstatcache( true, $target_file );
			if ( ! file_exists( $target_file ) && ! is_link( $target_file ) ) {
				break;
			}
		}
		return new WP_Error( 'move_failed', __( 'Could not save file to local storage', 'free-library' ) );
	}

	/**
	 * Validate a candidate basename, including malformed filename-filter values.
	 *
	 * @param mixed $filename Candidate returned by the WordPress allocator.
	 * @return bool Whether the candidate is one sanitized basename.
	 */
	private function is_safe_upload_basename( $filename ) {
		return is_string( $filename ) && '' !== $filename && '.' !== $filename && '..' !== $filename
			&& false === strpos( $filename, '/' ) && false === strpos( $filename, '\\' )
			&& false === strpos( $filename, "\0" ) && sanitize_file_name( $filename ) === $filename;
	}

	/**
	 * Remove only the still-owned failed reservation while its handle is open.
	 *
	 * @param string   $target_file Reserved path.
	 * @param resource $target_handle Held reservation handle.
	 * @return bool Whether the exact reserved inode was removed.
	 */
	private function release_failed_upload_reservation( $target_file, $target_handle ) {
		$held_stat = fstat( $target_handle );
		clearstatcache( true, $target_file );
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Missing or replaced paths are retained through the finite failure return.
		$target_stat = @lstat( $target_file );
		if ( ! is_array( $held_stat ) || ! is_array( $target_stat ) || 0100000 !== ( $target_stat['mode'] & 0170000 )
			|| $held_stat['dev'] !== $target_stat['dev'] || $held_stat['ino'] !== $target_stat['ino'] ) {
			return false;
		}
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink, WordPress.PHP.NoSilencedErrors.Discouraged -- Delete only the exact held reservation after fresh inode identity proof.
		return @unlink( $target_file );
	}

	/**
	 * Delete a local file identified by its storage reference.
	 *
	 * @param mixed $relative_path Raw local storage reference to delete.
	 * @return true|WP_Error Success or a finite deletion failure.
	 */
	public function delete_file( $relative_path ) {
		// Resolve and validate the configured public or protected root before deletion.
		// A file in the bucket is not here; answering that it is gone would be untrue.
		if ( ! is_string( $relative_path ) || '' === trim( $relative_path ) || false !== strpos( $relative_path, '..' ) || self::is_bucket_reference( $relative_path ) ) {
			return new WP_Error( 'invalid_storage_reference', __( 'The local storage reference is invalid.', 'free-library' ) );
		}

		$writable_path = $this->get_writable_path( $relative_path );
		if ( is_wp_error( $writable_path ) ) {
			return $writable_path;
		}
		if ( ! $writable_path ) {
			return new WP_Error( 'invalid_storage_reference', __( 'The local storage reference could not be resolved.', 'free-library' ) );
		}
		if ( ! file_exists( $writable_path ) ) {
			return true;
		}
		$full_path = $this->get_path( $relative_path );
		if ( ! $full_path ) {
			return new WP_Error( 'invalid_storage_reference', __( 'The existing local storage target could not be resolved safely.', 'free-library' ) );
		}
		if ( ! is_file( $full_path ) ) {
			return new WP_Error( 'invalid_storage_target', __( 'The local storage target is not a file.', 'free-library' ) );
		}
		if ( ! @unlink( $full_path ) ) {
			return new WP_Error( 'storage_delete_failed', __( 'The local file could not be deleted.', 'free-library' ) );
		}
		return true;
	}

	/**
	 * Resolve a safe existing local file path.
	 *
	 * @param mixed $reference Raw storage reference to resolve.
	 * @return string Resolved file path, or an empty string when unresolved.
	 */
	public function get_path( $reference ) {
		$candidate = $this->get_readable_path( $reference );
		if ( is_wp_error( $candidate ) || ! file_exists( $candidate ) ) {
			return '';
		}

		$base           = self::in_protected_folder( $reference ) ? $this->protected_dir : $this->base_dir;
		$real_base      = realpath( $base );
		$real_candidate = realpath( $candidate );
		if ( ! $real_base || ! $real_candidate || 0 !== strpos( wp_normalize_path( $real_candidate ), trailingslashit( wp_normalize_path( $real_base ) ) ) ) {
			return '';
		}
		return wp_normalize_path( $real_candidate );
	}

	/**
	 * Write a stored file and its name through to the disk, so that they outlast a power cut.
	 *
	 * @param string $reference Storage reference.
	 * @return bool Whether the disk confirmed it. Not every disk can.
	 */
	public function write_through( string $reference ): bool {
		$path = $this->get_path( $reference );
		// Windows opens no folders.
		foreach ( 'Windows' === PHP_OS_FAMILY ? array( $path ) : array( $path, dirname( $path ) ) as $place ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen, WordPress.PHP.NoSilencedErrors.Discouraged -- Opened to be written through; a failure is the answer.
			$handle = '' === $path ? false : @fopen( $place, 'rb' );
			if ( false === $handle ) {
				return false;
			}
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- As above.
			$written = @fsync( $handle );
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Closes what was opened above.
			if ( ! $written ) {
				return false;
			}
		}
		return true;
	}

	/**
	 * Resolve an existing-file candidate without creating either storage root.
	 * Read-only migrations and diagnostics use this to keep dry runs inert.
	 *
	 * @param mixed $reference Raw storage reference to resolve.
	 * @return string|WP_Error Candidate path, empty string, or finite validation failure.
	 */
	public function get_readable_path( $reference ) {
		if ( ! is_string( $reference ) || '' === $reference || false !== strpos( $reference, '..' ) || self::is_bucket_reference( $reference ) ) {
			return '';
		}

		if ( self::in_protected_folder( $reference ) ) {
			$ready = $this->validate_protected_root( false );
			if ( is_wp_error( $ready ) ) {
				return $ready;
			}
			$relative = ltrim( substr( $reference, strlen( self::PROTECTED_SCHEME ) ), '/' );
			$base     = $this->protected_dir;
		} else {
			$relative = str_replace( '\\', '/', $reference );
			if ( 0 === strpos( $relative, 'free-library/' ) ) {
				$relative = substr( $relative, strlen( 'free-library/' ) );
			}
			$relative = ltrim( $relative, '/' );
			$base     = $this->base_dir;
		}

		if ( '' === $base || '' === $relative || preg_match( '#(^|/)\.\.(?:/|$)#', $relative ) ) {
			return '';
		}
		$candidate       = wp_normalize_path( trailingslashit( $base ) . $relative );
		$base_normalized = trailingslashit( wp_normalize_path( $base ) );
		if ( 0 !== strpos( $candidate, $base_normalized ) ) {
			return new WP_Error( 'free_library_invalid_storage_path', __( 'The storage path is outside the configured root.', 'free-library' ) );
		}
		return $candidate;
	}

	/**
	 * Resolve a local file path for writing.
	 *
	 * @param mixed $reference Raw storage reference to resolve.
	 * @return string|WP_Error Writable candidate path, empty string, or finite failure.
	 */
	public function get_writable_path( $reference ) {
		if ( ! is_string( $reference ) || '' === $reference || false !== strpos( $reference, '..' ) || self::is_bucket_reference( $reference ) ) {
			return '';
		}

		if ( self::in_protected_folder( $reference ) ) {
			$ready = $this->ensure_protected_root();
			if ( is_wp_error( $ready ) ) {
				return $ready;
			}
			$relative = ltrim( substr( $reference, strlen( self::PROTECTED_SCHEME ) ), '/' );
			$base     = $this->protected_dir;
		} else {
			$relative = str_replace( '\\', '/', $reference );
			if ( 0 === strpos( $relative, 'free-library/' ) ) {
				$relative = substr( $relative, strlen( 'free-library/' ) );
			}
			$relative = ltrim( $relative, '/' );
			$base     = $this->base_dir;
		}

		if ( '' === $relative || preg_match( '#(^|/)\.\.(?:/|$)#', $relative ) ) {
			return '';
		}
		$candidate       = wp_normalize_path( trailingslashit( $base ) . $relative );
		$base_normalized = trailingslashit( wp_normalize_path( $base ) );
		if ( 0 !== strpos( $candidate, $base_normalized ) ) {
			return new WP_Error( 'free_library_invalid_storage_path', __( 'The storage path is outside the configured root.', 'free-library' ) );
		}
		return $candidate;
	}

	/**
	 * Build a URL for a public local storage reference.
	 *
	 * @param mixed $relative_path Raw storage reference passed to the optional helper.
	 * @return mixed The bundled helper returns a string; host overrides are not runtime-constrained.
	 */
	public function get_url( $relative_path ) {
		if ( self::is_protected_reference( $relative_path ) ) {
			return '';
		}
		if ( function_exists( 'free_library_get_local_file_url' ) ) {
			return free_library_get_local_file_url( $relative_path );
		}

		$upload_dir    = wp_upload_dir();
		$relative_path = ltrim( str_replace( '\\', '/', $relative_path ), '/' );
		$segments      = array_filter(
			explode( '/', $relative_path ),
			static function ( $segment ) {
				return '' !== $segment; }
		);
		$encoded_path  = implode( '/', array_map( 'rawurlencode', $segments ) );

		return trailingslashit( $upload_dir['baseurl'] ) . $encoded_path;
	}
}
