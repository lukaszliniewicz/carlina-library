<?php
/**
 * Lists a folder of a WebDAV server into the scan store (ADR-0185).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Folder_Scan_Enumerator', false ) ) {
	require_once __DIR__ . '/class-free-library-folder-scan-enumerator.php';
}
if ( ! class_exists( 'Free_Library_WebDAV_Client', false ) ) {
	require_once __DIR__ . '/class-free-library-webdav-client.php';
}

/**
 * WebDAV has no pages, so a folder is asked for with everything below it, and
 * kept, sorted, until it has been walked. Where the server refuses that, or the
 * answer would be too large, it is asked for level by level (ADR-0185).
 *
 * A folder below the source's that cannot be listed is a finding. The source's
 * own folder, and a server that is busy or away, end the page unwritten.
 */
final class Free_Library_WebDAV_Scan_Enumerator extends Free_Library_Folder_Scan_Enumerator {
	/**
	 * Client of the source's server.
	 *
	 * @var Free_Library_WebDAV_Client
	 */
	private $client;

	/**
	 * Whether the server lists a folder with everything below it.
	 *
	 * @var bool
	 */
	private $lists_trees = true;

	/**
	 * Store the client; no request is made yet.
	 *
	 * @param string                     $source_uuid Selected source UUID.
	 * @param int                        $configuration_generation Selected source configuration generation.
	 * @param Free_Library_WebDAV_Client $client Client of the source's server.
	 * @param object                     $scan_store Scan store.
	 * @param string|null                $folder The source's folder below the WebDAV root.
	 */
	public function __construct( string $source_uuid, int $configuration_generation, Free_Library_WebDAV_Client $client, object $scan_store, ?string $folder ) {
		parent::__construct( $source_uuid, $configuration_generation, $client, $scan_store, $folder );
		$this->client = $client;
	}

	/** Name of what an observation of this kind of server rests on. */
	protected function observation_kind(): string {
		return 'webdav-etag-v1';
	}

	/**
	 * List one folder, and with it what lies below if the server gives that.
	 *
	 * @param string|null $directory Folder, or null for the root.
	 * @return array<string,mixed> `{names, entries}`, `{finding}` for a folder that cannot be listed,
	 *         or `{refusal}`.
	 */
	protected function list_directory( ?string $directory ): array {
		$key    = (string) $directory;
		$memory = 'free_library_level_by_level_' . md5( $this->source_uuid . "\n" . $key );
		$tree   = $this->lists_trees && false === get_transient( $memory ) ? $this->list_tree( $key ) : null;
		if ( 'ok' === $tree ) {
			return $this->listings[ $key ];
		}
		$listed = $this->list_level( $directory );
		// What failed was only the larger question.
		if ( isset( $listed['names'] ) ) {
			if ( 'refused' === $tree ) {
				$this->lists_trees = false;
			} elseif ( in_array( $tree, array( 'malformed', 'unreachable' ), true ) ) {
				// Too large or too slow: without this, every slice would find out again.
				set_transient( $memory, 1, DAY_IN_SECONDS );
			}
		}
		return $listed;
	}

	/**
	 * Ask for a folder with everything below it, and keep what came of each folder.
	 *
	 * A folder below that came empty is taken as listed only if the server says
	 * that it holds 0 bytes, and is else asked for when its turn comes: the
	 * server may have answered for one level without saying so, or the storage
	 * behind that folder may be away.
	 *
	 * @param string $directory Folder, or an empty string for the root.
	 * @return string State of the client; the folder's listing is kept when it is `ok`.
	 */
	private function list_tree( string $directory ): string {
		$found  = array( $directory => array() );
		$result = $this->client->list_tree(
			$directory,
			static function ( array $entry ) use ( &$found ): void {
				$found[ ltrim( dirname( '/' . $entry['path'] ), '/' ) ][ $entry['name'] ] = $entry;
				if ( $entry['is_folder'] && 0 === $entry['size'] ) {
					$found[ $entry['path'] ] ??= array();
				}
			}
		);
		if ( 'ok' !== $result['state'] ) {
			return $result['state'];
		}
		if ( self::MAX_DIRECTORY_ENTRIES < max( array_map( 'count', $found ) ) ) {
			return 'malformed';
		}
		foreach ( $found as $folder => $entries ) {
			$names = array_map( 'strval', array_keys( $entries ) );
			sort( $names, SORT_STRING );
			$this->listings[ $folder ] = array(
				'names'   => $names,
				'entries' => $entries,
			);
		}
		return 'ok';
	}
}
