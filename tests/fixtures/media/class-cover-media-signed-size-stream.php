<?php
/**
 * Native signed-size stream fixture for cover response checks.
 *
 * @package Free_Library
 */

/** Synthetic stat producer for a signed native-size failure. */
final class Cover_Media_Signed_Size_Stream {
	/**
	 * Stream context assigned by PHP.
	 *
	 * @var resource|null
	 */
	public $context;

	/**
	 * Report a negative native size without opening content.
	 *
	 * @param string $path  Synthetic stream path.
	 * @param int    $flags Native stat flags.
	 * @return array<string,int> Native stat fields.
	 */
	public function url_stat( $path, $flags ): array {
		unset( $path, $flags );
		return array(
			'dev'     => 0,
			'ino'     => 1,
			'mode'    => 0100644,
			'nlink'   => 1,
			'uid'     => 33,
			'gid'     => 33,
			'rdev'    => 0,
			'size'    => -7,
			'atime'   => 0,
			'mtime'   => 0,
			'ctime'   => 0,
			'blksize' => 4096,
			'blocks'  => 0,
		);
	}
}
