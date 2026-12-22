<?php
/**
 * What the library asks of another server's files (ADR-0185, ADR-0189).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The WebDAV and S3 clients. Answers are `{state: ok, ...}` or a finite state
 * that says why not; only `not_found` says that something is not there.
 */
interface Free_Library_Remote_Source_Client {
	/**
	 * Read the properties of a file. A server that has folders may answer with a folder of that name.
	 *
	 * @param string $path Relative path.
	 * @return array<string,mixed> `{state: ok, entry}`.
	 */
	public function stat_file( string $path ): array;

	/**
	 * Read the properties of a folder. A server that has folders may answer with a file of that name.
	 *
	 * @param string $path Relative path, empty for the root.
	 * @return array<string,mixed> `{state: ok, entry}`.
	 */
	public function stat_folder( string $path ): array;

	/**
	 * Pass the entries of one folder to a callback.
	 *
	 * @param string   $path       Folder.
	 * @param callable $each       Receives `{path, name, is_folder, size, modified_at, etag, file_id, mount_type}`.
	 * @param int|null $most_pages Stop after this many requests where a listing comes in pages, and say `more`.
	 * @return array<string,mixed> `{state: ok, entries, odd, more?}`.
	 */
	public function list_folder( string $path, callable $each, ?int $most_pages = null ): array;

	/**
	 * Read bytes of the version of a file that has the given ETag, or of any version.
	 *
	 * @param string      $path   File.
	 * @param int         $offset First byte.
	 * @param int         $length Number of bytes, within the file.
	 * @param string|null $etag   Strong ETag, or null to learn it with the bytes.
	 * @param callable    $write  Receives the bytes in pieces.
	 * @return array<string,mixed> `{state: ok, bytes, etag}`.
	 */
	public function read_range( string $path, int $offset, int $length, ?string $etag, callable $write ): array;
}
