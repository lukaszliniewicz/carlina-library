<?php
/**
 * The files of one source, wherever they are.
 *
 * Scanning, analysis, reconciliation and covers work against this, so that
 * they need not know whether a source is a folder on this server or on
 * another one (ADR-0185).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Look for, list and read the files of one source. An implementation is made
 * for one slice of work and may remember what it learned while it lives.
 *
 * Locators are paths below the source's root, `/`-separated UTF-8, and include
 * the source's folder. A fingerprint is the `etag_fingerprint` of the scan's
 * observation: it changes whenever the file may have changed.
 */
interface Free_Library_Source_Files {
	/**
	 * Whether the source's folder answers now.
	 *
	 * @return string `ready`; `missing` when the root answers and the folder is not in it; `refused` when the server
	 *         does not accept the credentials or the root is not to be used; `unreachable` for anything that may pass.
	 * @phpstan-impure
	 */
	public function answers(): string;

	/**
	 * Look for one file.
	 *
	 * What has the file's name counts as present, readable or not. A result
	 * counts only if answers() says `ready` before and after.
	 *
	 * @param string $locator File.
	 * @return string `present`, `absent` or `unreachable`.
	 * @phpstan-impure
	 */
	public function look( string $locator ): string;

	/**
	 * Read one observed file and leave it where it can be opened by path.
	 *
	 * `path` is null when the file is too large to fetch from another server;
	 * then `full_hash` is null too, and the sample is of the real file. A path
	 * may be a temporary copy: it is good until the next read() or release().
	 *
	 * @param string $locator     File.
	 * @param int    $size        Observed size in bytes.
	 * @param string $fingerprint Observed fingerprint.
	 * @param bool   $hash        Whether to hash the whole file; without it `full_hash` is null.
	 * @return array{state:'ok',path:string|null,head:string,size:int,sample_fingerprint:string,full_hash:string|null}|array{state:'vanished'|'changed'|'read_failed'|'unreachable'}
	 *         `unreachable` says nothing about the file: the caller stops and tries again later.
	 */
	public function read( string $locator, int $size, string $fingerprint, bool $hash = true ): array;

	/**
	 * Look into one observed file without fetching or hashing the whole of it:
	 * the samples that tell it from others, then whatever the caller asks for.
	 *
	 * @param string   $locator     File.
	 * @param int      $size        Observed size in bytes.
	 * @param string   $fingerprint Observed fingerprint.
	 * @param callable $look        Called once the samples are read, with the pieces read so far, by where they begin, and
	 *                              what gives exactly the bytes at an offset and of a length, or null. Its answer is `found`.
	 * @phpstan-param callable(array<int,string>,callable(int,int):?string):mixed $look
	 * @return array{state:'ok',head:string,size:int,sample_fingerprint:string,found:mixed}|array{state:'vanished'|'changed'|'read_failed'|'unreachable'}
	 *         As read(). `ok` says that all of it came from the observed file.
	 */
	public function glance( string $locator, int $size, string $fingerprint, callable $look ): array;

	/**
	 * Whether the path of the last read() still holds the observed file, for a
	 * caller that went on to read it by name.
	 *
	 * @param int    $size        Observed size in bytes.
	 * @param string $fingerprint Observed fingerprint.
	 * @phpstan-impure
	 */
	public function unchanged( int $size, string $fingerprint ): bool;

	/** Remove a temporary copy that the last read() made. */
	public function release(): void;

	/**
	 * The enumerator of a scan of this source.
	 *
	 * @param object $scan_store Scan store.
	 */
	public function enumerator( object $scan_store ): Free_Library_Source_Scan_Enumerator;
}
