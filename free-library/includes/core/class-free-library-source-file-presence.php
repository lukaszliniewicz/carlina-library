<?php
/**
 * Whether a file of a server folder is still there (ADR-0183, decision 2).
 *
 * PHP's lstat() gives false for a file in a folder without search permission
 * too, so a missing name is only believed when the nearest existing folder on
 * its path can be listed and does not list the next name.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Local_Mount_Allowlist', false ) ) {
	require_once __DIR__ . '/class-free-library-local-mount-allowlist.php';
}

/**
 * Look for files beneath one source's folder, following no link.
 */
final class Free_Library_Source_File_Presence {
	/**
	 * Containment boundary.
	 *
	 * @var Free_Library_Local_Mount_Allowlist
	 */
	private $allowlist;

	/**
	 * Root alias.
	 *
	 * @var string
	 */
	private $alias;

	/**
	 * The source's folder within the root, or null for the root.
	 *
	 * @var string|null
	 */
	private $folder;

	/**
	 * Where the folder was when it last answered.
	 *
	 * @var string|null
	 */
	private $path = null;

	/**
	 * Names by folder path, until the source's folder is asked again.
	 *
	 * @var array<string,array<string,int>|null>
	 */
	private $listings = array();

	/**
	 * Capture one source's place.
	 *
	 * @param Free_Library_Local_Mount_Allowlist $allowlist Containment boundary.
	 * @param string                             $alias     Root alias.
	 * @param string|null                        $folder    The source's folder within the root.
	 */
	public function __construct( Free_Library_Local_Mount_Allowlist $allowlist, string $alias, ?string $folder ) {
		$this->allowlist = $allowlist;
		$this->alias     = $alias;
		$this->folder    = $folder;
	}

	/**
	 * Whether the source's folder answers. Ask before and after each page of
	 * files: nothing that was looked at counts unless it still answers.
	 *
	 * @phpstan-impure
	 */
	public function answers(): bool {
		$this->listings = array();
		$resolved       = $this->allowlist->resolve_directory( $this->alias, $this->folder );
		$this->path     = 'ok' === $resolved['state'] && ! $this->allowlist->in_nextcloud_data_directory( $this->alias, $this->folder ) ? $resolved['path'] : null;
		return null !== $this->path;
	}

	/**
	 * Look for one file.
	 *
	 * Anything that has the file's name counts as present, readable or not, and
	 * so does what a link stands in for: neither shows that the file is gone.
	 *
	 * @param string $locator Root-relative file locator.
	 * @return string present, absent or unreachable.
	 */
	public function look( string $locator ): string {
		if ( null === $this->path || ! Free_Library_Local_Mount_Allowlist::valid_locator( $locator ) ) {
			return 'unreachable';
		}
		$inside = null === $this->folder ? '' : $this->folder . '/';
		// A file outside a folder that was narrowed is not looked for.
		if ( '' !== $inside && 0 !== strpos( $locator, $inside ) ) {
			return 'present';
		}
		$parts = explode( '/', substr( $locator, strlen( $inside ) ) );
		$last  = count( $parts ) - 1;
		$path  = $this->path;
		foreach ( $parts as $index => $part ) {
			$next = $path . '/' . $part;
			clearstatcache( true, $next );
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A warning would disclose the path.
			$stat = @lstat( $next );
			if ( false === $stat ) {
				$names = $this->names( $path );
				return null === $names || isset( $names[ $part ] ) ? 'unreachable' : 'absent';
			}
			$type = $stat['mode'] & 0170000;
			if ( $index === $last || 0120000 === $type ) {
				return 'present';
			}
			// Nothing can be beneath a file.
			if ( 0040000 !== $type ) {
				return 'absent';
			}
			$path = $next;
		}
		return 'unreachable';
	}

	/**
	 * The names in a folder.
	 *
	 * @param string $path Folder.
	 * @return array<string,int>|null Null when it cannot be listed.
	 */
	private function names( string $path ): ?array {
		if ( ! array_key_exists( $path, $this->listings ) ) {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A warning would disclose the path.
			$names                   = @scandir( $path, SCANDIR_SORT_NONE );
			$this->listings[ $path ] = false === $names ? null : array_flip( $names );
		}
		return $this->listings[ $path ];
	}
}
