<?php
/**
 * Lists the folders of a server into the scan store, one after another (ADR-0185).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Scan_Session_Enumerator', false ) ) {
	require_once __DIR__ . '/class-free-library-source-scan-session-enumerator.php';
}
if ( ! interface_exists( 'Free_Library_Remote_Source_Client' ) ) {
	require_once __DIR__ . '/interface-free-library-remote-source-client.php';
}

/**
 * For servers that have folders. Each is asked for when its turn comes, and kept, sorted, until it has been walked.
 *
 * A folder below the source's that cannot be listed is a finding. The source's
 * own folder, and a server that is busy or away, end the page unwritten.
 */
abstract class Free_Library_Folder_Scan_Enumerator extends Free_Library_Source_Scan_Session_Enumerator {
	/**
	 * Client of the source's server.
	 *
	 * @var Free_Library_Remote_Source_Client
	 */
	private $server;

	/**
	 * Listings of folders still to walk, by folder.
	 *
	 * @var array<string,array{names:list<string>,entries:array<array-key,array<string,mixed>>}>
	 */
	protected $listings = array();

	/**
	 * Store the client; no request is made yet.
	 *
	 * @param string                            $source_uuid Selected source UUID.
	 * @param int                               $configuration_generation Selected source configuration generation.
	 * @param Free_Library_Remote_Source_Client $server Client of the source's server.
	 * @param object                            $scan_store Scan store.
	 * @param string|null                       $folder The source's folder below the server's root.
	 */
	public function __construct( string $source_uuid, int $configuration_generation, Free_Library_Remote_Source_Client $server, object $scan_store, ?string $folder ) {
		parent::__construct( $source_uuid, $configuration_generation, $scan_store, $folder );
		$this->server = $server;
	}

	/** Name of what an observation of this kind of server rests on. */
	abstract protected function observation_kind(): string;

	/** Fingerprint of this source's traversal policy, its folder included. */
	protected function policy_fingerprint(): string {
		return self::fingerprint_of(
			self::common_policy() + array(
				'observation_kind' => $this->observation_kind(),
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
				$observations[] = self::observed( $locator, $entry['size'], null !== $modified && self::valid_timestamp( $modified ) ? $modified : null, Free_Library_Remote_Source_Files::fingerprint( $entry ) );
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
	 * List one folder. A server that gives more in one answer keeps the rest in `listings`.
	 *
	 * @param string|null $directory Folder, or null for the root.
	 * @return array<string,mixed> `{names, entries}`, `{finding}` for a folder that cannot be listed,
	 *         or `{refusal}`.
	 */
	protected function list_directory( ?string $directory ): array {
		return $this->list_level( $directory );
	}

	/**
	 * Ask for one folder and sort it.
	 *
	 * @param string|null $directory Folder, or null for the root.
	 * @return array<string,mixed> `{names, entries}`, `{finding}` for a folder that cannot be listed,
	 *         or `{refusal}`.
	 */
	protected function list_level( ?string $directory ): array {
		$names   = array();
		$entries = array();
		$count   = 0;
		$result  = $this->server->list_folder(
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
		if ( in_array( $result['state'], array( 'not_found', 'refused', 'unreadable' ), true ) && $directory !== $this->folder && 'ok' === $this->server->stat_folder( (string) $this->folder )['state'] ) {
			return array( 'finding' => 'not_found' === $result['state'] ? 'vanished' : 'unreadable' );
		}
		$refused = self::refusal( 'transient_failure', 'unavailable' );
		if ( isset( $result['retry_after'] ) ) {
			$refused['refusal']['retry_after'] = $result['retry_after'];
		}
		return $refused;
	}
}
