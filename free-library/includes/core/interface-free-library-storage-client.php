<?php
/**
 * What the Library asks of a place elsewhere where it keeps files of its own.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! interface_exists( 'Free_Library_Remote_Source_Client' ) ) {
	require_once __DIR__ . '/interface-free-library-remote-source-client.php';
}

/**
 * A client that also writes: a bucket, or a folder in a Nextcloud (ADR-0200, ADR-0230).
 *
 * Paths and answers are those of Free_Library_Remote_Source_Client.
 */
interface Free_Library_Storage_Client extends Free_Library_Remote_Source_Client {
	/**
	 * Write one file.
	 *
	 * With `if_absent` a file that is there is left alone and the answer is `exists`.
	 *
	 * @param string              $path    Path.
	 * @param string              $file    File to send.
	 * @param array<string,mixed> $options `content_type`, `if_absent`, and `within`: a folder that is not made where it is
	 *                                     missing, since a place that is away for a while must not be begun anew.
	 * @return array<string,mixed> `{state: ok, size, etag}`, with a null ETag where the server sent none.
	 */
	public function put_file( string $path, string $file, array $options = array() ): array;

	/**
	 * Delete a file. One that is not there counts as deleted.
	 *
	 * @param string $path Path.
	 * @return array<string,mixed> `{state: ok}`.
	 */
	public function delete_file( string $path ): array;

	/**
	 * Pass one page of the files below a folder, at any depth, to a callback.
	 *
	 * @param string                    $path     Folder.
	 * @param callable                  $each     As for list_folder(); only files are passed.
	 * @param array<string,string>|null $from     `next` of the page before, or null to begin.
	 * @param callable|null             $each_odd Receives each name that cannot be a path.
	 * @return array<string,mixed> `{state: ok, entries, odd, next}`. Nothing is passed unless the state is ok.
	 */
	public function list_page( string $path, callable $each, ?array $from = null, ?callable $each_odd = null ): array;

	/**
	 * Whether somebody without a login is handed a file. Only one that is there can answer.
	 *
	 * @param string $path Path.
	 * @return bool|null True when it is handed out, false when refused, null when nobody can say.
	 */
	public function open_to_strangers( string $path ): ?bool;
}
