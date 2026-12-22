<?php
/**
 * Lists a folder of a WebDAV server into the scan store (ADR-0185).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Scan_Session_Enumerator', false ) ) {
	require_once __DIR__ . '/class-free-library-source-scan-session-enumerator.php';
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
final class Free_Library_WebDAV_Scan_Enumerator extends Free_Library_Source_Scan_Session_Enumerator {
	/**
	 * Client of the source's server.
	 *
	 * @var Free_Library_WebDAV_Client
	 */
	private $client;

	/**
	 * Listings of folders still to walk, by folder.
	 *
	 * @var array<string,array{names:list<string>,entries:array<array-key,array<string,mixed>>}>
	 */
	private $listings = array();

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
		parent::__construct( $source_uuid, $configuration_generation, $scan_store, $folder );
		$this->client = $client;
	}

	/** Fingerprint of this source's traversal policy, its folder included. */
	protected function policy_fingerprint(): string {
		return self::fingerprint_of(
			self::common_policy() + array(
				'observation_kind' => 'webdav-etag-v1',
				'finding_reasons'  => array( 'invalid_utf8', 'component_too_long', 'locator_too_long', 'unsafe_locator', 'vanished', 'unreadable' ),
			),
			$this->folder
		);
	}

	/**
	 * Walk one bounded page. Entries the client could not name are left out.
	 *
	 * @param array<array-key,array<string,mixed>> $frames Frames of the loaded cursor.
	 * @param int                                  $limit  Most entries to record.
	 * @return array<string,mixed> The page, or `refusal`: the envelope that ends it.
	 */
	protected function walk( array $frames, int $limit ): array {
		$observations = array();
		$findings     = array();
		$visits       = 0;
		$changed      = false;

		while ( count( $observations ) + count( $findings ) < $limit && array() !== $frames ) {
			$index     = count( $frames ) - 1;
			$directory = $frames[ $index ]['directory'];
			$key       = (string) $directory;
			if ( ! isset( $this->listings[ $key ] ) ) {
				if ( self::MAX_DIRECTORY_VISITS === $visits ) {
					break;
				}
				++$visits;
				$listed = $this->list_directory( $directory );
				if ( isset( $listed['refusal'] ) ) {
					return $listed;
				}
				if ( isset( $listed['finding'] ) ) {
					array_pop( $frames );
					$findings[] = $this->finding( $key, $listed['finding'] );
					$changed    = true;
					continue;
				}
				$this->listings[ $key ] = $listed;
			}
			$name = self::next_name( $this->listings[ $key ]['names'], $frames[ $index ]['after_name_b64url'] );
			if ( null === $name ) {
				array_pop( $frames );
				unset( $this->listings[ $key ] );
				$changed = true;
				continue;
			}
			if ( self::MAX_AFTER_NAME_BYTES < strlen( $name ) ) {
				return self::refusal( 'entry_name_limit' );
			}
			$locator = null === $directory ? $name : $directory . '/' . $name;
			$entry   = $this->listings[ $key ]['entries'][ $name ];
			$problem = self::preflight_finding( $name, $locator );
			if ( null === $problem && ! $entry['is_folder'] && ( null === $entry['size'] || 9007199254740991 < $entry['size'] ) ) {
				$problem = 'unreadable';
			}
			if ( null === $problem && $entry['is_folder'] && self::MAX_CURSOR_FRAMES <= count( $frames ) ) {
				return self::refusal( 'traversal_depth_limit' );
			}
			$this->advance_frame( $frames, $index, $name );
			$changed = true;
			if ( null !== $problem ) {
				$findings[] = $this->finding( $locator, $problem );
			} elseif ( $entry['is_folder'] ) {
				$frames[] = array(
					'directory'         => $locator,
					'after_name_b64url' => null,
				);
			} else {
				$modified       = $entry['modified_at'];
				$observations[] = self::observed( $locator, $entry['size'], null !== $modified && self::valid_timestamp( $modified ) ? $modified : null, Free_Library_WebDAV_Source_Files::fingerprint( $entry ) );
			}
		}

		return array(
			'frames'       => $frames,
			'observations' => $observations,
			'findings'     => $findings,
			'changed'      => $changed,
		);
	}

	/**
	 * List one folder, and with it what lies below if the server gives that.
	 *
	 * @param string|null $directory Folder, or null for the root.
	 * @return array<string,mixed> `{names, entries}`, `{finding}` for a folder that cannot be listed,
	 *         or `{refusal}`.
	 */
	private function list_directory( ?string $directory ): array {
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

	/**
	 * Ask for one folder and sort it.
	 *
	 * @param string|null $directory Folder, or null for the root.
	 * @return array<string,mixed> `{names, entries}`, `{finding}` for a folder that cannot be listed,
	 *         or `{refusal}`.
	 */
	private function list_level( ?string $directory ): array {
		$names   = array();
		$entries = array();
		$count   = 0;
		$result  = $this->client->list_folder(
			(string) $directory,
			static function ( array $entry ) use ( &$names, &$entries, &$count ): void {
				if ( ++$count <= self::MAX_DIRECTORY_ENTRIES ) {
					$names[]                   = $entry['name'];
					$entries[ $entry['name'] ] = $entry;
				}
			}
		);
		if ( 'ok' === $result['state'] ) {
			if ( self::MAX_DIRECTORY_ENTRIES < $count ) {
				return self::refusal( 'directory_limit' );
			}
			sort( $names, SORT_STRING );
			return array(
				'names'   => $names,
				'entries' => $entries,
			);
		}
		// A refused password or a server that lost its root looks like this for every folder.
		if ( in_array( $result['state'], array( 'not_found', 'refused', 'unreadable' ), true ) && $directory !== $this->folder && 'ok' === $this->client->stat( (string) $this->folder )['state'] ) {
			return array( 'finding' => 'not_found' === $result['state'] ? 'vanished' : 'unreadable' );
		}
		$refused = self::refusal( 'transient_failure', 'unavailable' );
		if ( isset( $result['retry_after'] ) ) {
			$refused['refusal']['retry_after'] = $result['retry_after'];
		}
		return $refused;
	}
}
