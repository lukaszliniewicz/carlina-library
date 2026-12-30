<?php
/**
 * The rules for sources: folders the library reads, on this server, on a Nextcloud or WebDAV server, or in a bucket.
 *
 * The WP-CLI commands and the REST routes both call this service. Every method
 * answers with a finite envelope: `state` is `ok`, or `error` with a fixed
 * `code` whose sentence belongs to the caller. Nothing here prints, exits or
 * reads the current user; whoever changes something is checked by account.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Owners', false ) ) {
	require_once __DIR__ . '/class-free-library-source-owners.php';
}

/**
 * Add, list, scan, cancel, pause, resume, confirm the absences of and remove sources.
 */
final class Free_Library_Source_Service {
	const DEFAULT_BATCH_LIMIT = 100;
	const STATUS_LIMIT        = 10;
	const HISTORY_LIMIT       = 100;
	const OPEN_LIMIT          = 100;
	const CANCEL_ATTEMPTS     = 3;
	const LOCK_SECONDS        = 10;
	const FOLDER_LIMIT        = 500;
	/** Entries looked at to learn whether a folder has subfolders. */
	const CHILD_PROBE_LIMIT = 1000;
	/** The recurring event of one source; its only argument is the source UUID. */
	const SCAN_HOOK = 'free_library_scan_source';
	/** The kinds of source these rules know. */
	const TYPES = array( 'local_mount', 'webdav', 's3', 'gdrive' );
	/** Kinds that are read over the network. */
	const REMOTE = array( 'webdav', 's3', 'gdrive' );
	/** An imported catalogue file: a source that is listed, but that has nothing to scan. */
	const CATALOGUE = 'catalogue_file';
	/** Why a folder is blocked, by how it lies to a source. */
	const BLOCKED = array(
		'same'     => 'is_source',
		'inside'   => 'inside_source',
		'contains' => 'contains_source',
	);

	/**
	 * Precomposed ports by name. A missing one is composed on first use.
	 *
	 * @var array<string,mixed>
	 */
	private $ports;

	/**
	 * Capture optional precomposed ports.
	 *
	 * Keys: roots_reader, source_registry, scan_store, job_store,
	 * analysis_store, proposal_store, reconciliation_store, removal_store, copying, uploads, uploaded_folders, storage, connections, source_opener (objects); clock, sleeper, wake, lock, schema_verify,
	 * schema_preflight, schema_apply, arm_worker, may (callables). The lock
	 * returns the callable that releases it, or null when it is not obtained;
	 * `may` receives the account and whether an administrator is needed.
	 *
	 * @param array<string,mixed> $ports Port overrides.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = array_filter(
			$ports,
			static function ( $port ): bool {
				return null !== $port;
			}
		);
		foreach ( array( 'class-free-library-source-roots-reader.php', 'class-free-library-local-mount-allowlist.php', 'class-free-library-source-composition.php', 'class-free-library-webdav-configuration-handler.php', 'class-free-library-s3-configuration-handler.php', 'class-free-library-catalogue-configuration-handler.php' ) as $file ) {
			require_once dirname( __DIR__ ) . '/core/' . $file;
		}
		require_once __DIR__ . '/class-free-library-uploaded-folders.php';
	}

	/**
	 * List the configured roots by alias, never by path.
	 *
	 * @return array<string,mixed> `roots` and `refused`.
	 */
	public function roots(): array {
		$reader    = $this->roots_reader();
		$allowlist = Free_Library_Source_Composition::allowlist( $reader );
		$roots     = array();
		foreach ( array_keys( $reader->roots_to_choose() ) as $alias ) {
			$roots[] = array(
				'alias' => (string) $alias,
				'ready' => 'ok' === ( $allowlist->probe( (string) $alias )['state'] ?? null ),
			);
		}
		$refused = array();
		foreach ( $reader->refused_roots() as $entry ) {
			// A mistyped configuration can put a path where the alias belongs.
			$refused[] = array(
				'alias'  => false === strpbrk( $entry['alias'], '/\\' ) ? $entry['alias'] : '',
				'reason' => $entry['reason'],
			);
		}
		return self::ok(
			array(
				'roots'   => $roots,
				'refused' => $refused,
			)
		);
	}

	/**
	 * Describe one folder and list its direct subfolders in the order people
	 * read them.
	 *
	 * Links, unreadable folders and names that cannot be a locator are left out.
	 *
	 * @param string      $alias  Root alias.
	 * @param string|null $folder Folder beneath the root, or null for the root.
	 * @return array<string,mixed> `alias`, `folder`, `blocked`, `parent`, `folders` and `more`.
	 */
	public function folders( string $alias, ?string $folder = null ): array {
		if ( ! Free_Library_Source_Roots_Reader::valid_alias( $alias ) || ( null !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) ) {
			return self::error( 'invalid_request' );
		}
		$reader  = $this->roots_reader();
		$refusal = self::root_refusal( $reader, $alias );
		if ( null !== $refusal ) {
			return $refusal;
		}
		$allowlist = Free_Library_Source_Composition::allowlist( $reader );
		$before    = $allowlist->resolve_directory( $alias, $folder );
		if ( 'ok' !== ( $before['state'] ?? null ) ) {
			return self::unresolved( $before );
		}
		$registered = $this->registered_folders( 'local_mount' );
		if ( ! $registered['complete'] ) {
			return self::error( 'sources_unreadable' );
		}
		// Nextcloud's own data is not even listed.
		$names = $allowlist->in_nextcloud_data_directory( $alias, $folder ) ? array() : self::entry_names( $before['path'] );
		if ( null === $names ) {
			return self::error( 'folder_unresolved', array( 'reason' => 'not_ready' ) );
		}
		usort(
			$names,
			static function ( string $left, string $right ): int {
				$order = strnatcasecmp( $left, $right );
				return 0 === $order ? strcmp( $left, $right ) : $order;
			}
		);
		$folders = array();
		$more    = false;
		foreach ( $names as $name ) {
			$path = self::subfolder( $allowlist, $alias, $folder, $before['path'], $name );
			if ( null === $path ) {
				continue;
			}
			if ( self::FOLDER_LIMIT === count( $folders ) ) {
				$more = true;
				break;
			}
			$child     = null === $folder ? $name : $folder . '/' . $name;
			$barred    = self::blocked( $allowlist, $alias, $child, $registered['sources'] );
			$folders[] = array(
				'name'         => $name,
				'folder'       => $child,
				'has_children' => 'nextcloud_data' !== ( $barred['reason'] ?? null ) && self::has_subfolder( $allowlist, $alias, $child, $path ),
				'blocked'      => $barred,
			);
		}
		$blocked = self::blocked( $allowlist, $alias, $folder, $registered['sources'] );
		// The names count only when they were read from the folder that was checked.
		$after = $allowlist->resolve_directory( $alias, $folder );
		if ( 'ok' !== ( $after['state'] ?? null ) ) {
			return self::unresolved( $after );
		}
		if ( $after['directory_stat']['dev'] !== $before['directory_stat']['dev'] || $after['directory_stat']['ino'] !== $before['directory_stat']['ino'] ) {
			return self::error( 'folder_unresolved', array( 'reason' => 'conflict' ) );
		}
		return self::ok(
			array(
				'alias'   => $alias,
				'folder'  => $folder,
				'blocked' => $blocked,
				'parent'  => self::parent_folder( $folder ),
				'folders' => $folders,
				'more'    => $more,
			)
		);
	}

	/**
	 * Register one server folder as a source.
	 *
	 * @param int         $actor  Acting user.
	 * @param string      $alias  Root alias.
	 * @param string|null $folder Folder beneath the root, or null for the whole root.
	 * @param string      $label  Display label.
	 * @param int         $owner  Account whose books the folder holds, or 0 for everybody's.
	 * @return array<string,mixed> `source_id`.
	 */
	public function add( int $actor, string $alias, ?string $folder, string $label, int $owner = 0 ): array {
		if ( $actor < 1 || ! Free_Library_Source_Roots_Reader::valid_alias( $alias ) || '' === trim( $label ) || trim( $label ) !== $label || ( null !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor, true ) ) {
			return self::error( 'forbidden' );
		}
		if ( $owner < 0 || ( $owner > 0 && ! $this->may_own( $owner ) ) ) {
			return self::error( 'owner' );
		}
		return $this->locked(
			function () use ( $actor, $alias, $folder, $label, $owner ): array {
				return $this->add_locked( $actor, $alias, $folder, $label, $owner );
			}
		);
	}

	/**
	 * Register a folder that will be uploaded from somebody's computer.
	 *
	 * @param int    $actor Acting user.
	 * @param string $label Display label.
	 * @param int    $files Files that will come.
	 * @param int    $bytes Their bytes together.
	 * @param int    $owner Account whose books the folder holds, or 0 for everybody's.
	 * @return array<string,mixed> `source_id`.
	 */
	public function add_uploaded( int $actor, string $label, int $files, int $bytes, int $owner = 0 ): array {
		if ( $actor < 1 || '' === trim( $label ) || trim( $label ) !== $label ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor, true ) ) {
			return self::error( 'forbidden' );
		}
		if ( $owner < 0 || ( $owner > 0 && ! $this->may_own( $owner ) ) ) {
			return self::error( 'owner' );
		}
		$folder = $this->uploaded_folders()->make( $actor, $files, $bytes );
		if ( 'ok' !== $folder['state'] ) {
			return $folder;
		}
		$configuration = array(
			'mount_alias' => Free_Library_Uploaded_Folders::ALIAS,
			'folder'      => $folder['id'],
		);
		$result        = $this->locked( fn(): array => $this->register( $actor, 'local_mount', $label, $configuration, null, $owner ) );
		if ( 'ok' !== $result['state'] ) {
			$this->uploaded_folders()->remove( $folder['id'] );
		}
		return $result;
	}

	/**
	 * What has come of an uploaded folder, so that an upload that broke off can go on.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `open` and `files`, bytes by path.
	 */
	public function uploaded( int $actor, string $source_id ): array {
		$found = $this->uploaded_folder( $actor, $source_id );
		if ( 'ok' !== $found['state'] ) {
			return $found;
		}
		$files = $this->uploaded_folders()->files( $found['folder'] );
		$note  = $this->uploaded_folders()->note( $found['folder'] );
		return null === $files || null === $note ? self::error( 'upload_no_folder' ) : self::ok(
			array(
				'open'  => $note['open'],
				'files' => $files,
			)
		);
	}

	/**
	 * Take bytes of a file of an uploaded folder.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @param string $path      Path of the file in the folder.
	 * @param int    $size      Bytes of the whole file.
	 * @param int    $from      Where these begin.
	 * @param string $bytes     The bytes.
	 * @param string $sender    What the sender calls itself.
	 * @return array<string,mixed> `received` and `complete`.
	 */
	public function take_uploaded( int $actor, string $source_id, string $path, int $size, int $from, string $bytes, string $sender ): array {
		$found = $this->uploaded_folder( $actor, $source_id );
		return 'ok' === $found['state'] ? $this->uploaded_folders()->take( $found['folder'], $path, $size, $from, $bytes, $sender ) : $found;
	}

	/**
	 * Say that an uploaded folder is whole, and read it as any other folder is read.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `scan_ref`.
	 */
	public function finish_uploaded( int $actor, string $source_id ): array {
		$found = $this->uploaded_folder( $actor, $source_id );
		if ( 'ok' !== $found['state'] ) {
			return $found;
		}
		$note = $this->uploaded_folders()->note( $found['folder'] );
		if ( ( $note['open'] ?? false ) && ! $this->uploaded_folders()->close( $found['folder'] ) ) {
			return self::error( 'upload_empty' );
		}
		return $this->scan( $actor, $source_id );
	}

	/**
	 * The folder of a source whose files were uploaded.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `folder`.
	 */
	private function uploaded_folder( int $actor, string $source_id ): array {
		if ( $actor < 1 || ! self::valid_uuid( $source_id ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor, true ) ) {
			return self::error( 'forbidden' );
		}
		$read = $this->read_live( $source_id );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		$folder = Free_Library_Uploaded_Folders::of( $read['configuration'] );
		return null === $folder ? self::error( 'unsupported_type' ) : self::ok( array( 'folder' => $folder ) );
	}

	/**
	 * Copy into the library what was added from uploaded folders, so that it lies where uploads belong. Drafts that nobody
	 * has edited wait, as they do in every source, because they can still be taken back.
	 *
	 * @param string|null $source_id One source, or null for all of them.
	 */
	public function keep_uploaded( ?string $source_id = null ): void {
		foreach ( $this->registered_folders( 'local_mount' )['sources'] as $source ) {
			$folder = null === $source_id || $source_id === $source['source_id'] ? Free_Library_Uploaded_Folders::of( $source['configuration'] ) : null;
			$note   = null === $folder ? null : $this->uploaded_folders()->note( $folder );
			if ( null === $note || $note['open'] ) {
				continue;
			}
			$this->locked(
				function () use ( $source, $note ): array {
					$read = $this->read_live( $source['source_id'] );
					if ( 'ok' === $read['state'] ) {
						$this->copy_runs()->start( $source['source_id'], $note['user'], true );
					}
					return self::ok();
				}
			);
		}
	}

	/** Do the daily work on uploaded folders: copy what may be copied now, and delete folders that no source reads. */
	public function sweep_uploaded(): void {
		$this->keep_uploaded();
		$registered = $this->registered_folders( 'local_mount' );
		if ( $registered['complete'] ) {
			$this->uploaded_folders()->sweep( array_values( array_filter( array_map( static fn( array $source ): ?string => Free_Library_Uploaded_Folders::of( $source['configuration'] ), $registered['sources'] ) ) ) );
		}
	}

	/** The uploaded folders. */
	private function uploaded_folders(): object {
		$this->ports['uploaded_folders'] ??= new Free_Library_Uploaded_Folders();
		return $this->ports['uploaded_folders'];
	}

	/**
	 * Look at one folder of a connection, with what keeps each folder from being chosen.
	 *
	 * @param int         $actor      Acting user.
	 * @param string      $connection Connection id.
	 * @param string|null $folder     Folder, or null for the root.
	 * @return array<string,mixed> `folder`, `blocked`, `parent`, `folders` and `more`.
	 */
	public function connection_folders( int $actor, string $connection, ?string $folder = null ): array {
		if ( null !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor, true ) ) {
			return self::error( 'forbidden' );
		}
		$held = $this->connections()->account( $actor, $connection );
		if ( 'ok' !== $held['state'] ) {
			return $held;
		}
		$type       = self::account_type( $held['account'] );
		$registered = $this->registered_folders( $type );
		if ( ! $registered['complete'] ) {
			return self::error( 'sources_unreadable' );
		}
		$listed = $this->connections()->subfolders( $held['account'], $folder );
		if ( 'ok' !== $listed['state'] ) {
			return $listed;
		}
		$folders = array();
		foreach ( $listed['folders'] as $name ) {
			$child     = null === $folder ? $name : $folder . '/' . $name;
			$folders[] = array(
				'name'    => $name,
				'folder'  => $child,
				'blocked' => $this->with_uploads( $type, self::remote_configuration( $held['account'], $child ) ) ?? self::taken( $type, self::remote_configuration( $held['account'], $child ), $registered['sources'] ),
			);
		}
		return self::ok(
			array(
				'folder'  => $folder,
				// Of a Drive a folder has to be chosen (ADR-0229).
				'blocked' => null === $folder && 'gdrive' === $type ? array(
					'reason' => 'whole_drive',
					'label'  => '',
				) : $this->with_uploads( $type, self::remote_configuration( $held['account'], $folder ) ) ?? self::taken( $type, self::remote_configuration( $held['account'], $folder ), $registered['sources'] ),
				'parent'  => self::parent_folder( $folder ),
				'folders' => $folders,
				'more'    => $listed['more'],
			)
		);
	}

	/**
	 * The source that a folder on another server lies in, or that lies in the folder.
	 *
	 * For the place where the Library keeps its uploads: a source there would catalogue them a second time.
	 *
	 * @param string              $type          `webdav` or `s3`.
	 * @param array<string,mixed> $configuration Configuration that a source on the folder would have.
	 * @return array<string,mixed> `label`, null when no source is there.
	 */
	public function source_at( string $type, array $configuration ): array {
		$registered = $this->registered_folders( $type );
		if ( ! $registered['complete'] ) {
			return self::error( 'sources_unreadable' );
		}
		$taken = self::taken( $type, $configuration, $registered['sources'] );
		return self::ok( array( 'label' => $taken['label'] ?? null ) );
	}

	/**
	 * Register a folder of a connection as a source. The connection's password or key becomes its credential.
	 *
	 * @param int         $actor      Acting user.
	 * @param string      $connection Connection id.
	 * @param string|null $folder     Folder, or null for everything the account sees.
	 * @param string      $label      Display label.
	 * @param int         $owner      Account whose books the folder holds, or 0 for everybody's.
	 * @return array<string,mixed> `source_id`.
	 */
	public function add_connected( int $actor, string $connection, ?string $folder, string $label, int $owner = 0 ): array {
		if ( $actor < 1 || '' === trim( $label ) || trim( $label ) !== $label || ( null !== $folder && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor, true ) ) {
			return self::error( 'forbidden' );
		}
		if ( $owner < 0 || ( $owner > 0 && ! $this->may_own( $owner ) ) ) {
			return self::error( 'owner' );
		}
		$held = $this->connections()->account( $actor, $connection );
		if ( 'ok' !== $held['state'] ) {
			return $held;
		}
		if ( null === $folder && 'gdrive' === $held['account']['service'] ) {
			return self::error( 'whole_drive' );
		}
		// Asked before the lock is taken: a slow server must not hold up the other sources.
		$there = $this->connections()->folder( $held['account'], $folder );
		if ( 'ok' !== $there['state'] ) {
			return $there;
		}
		$result = $this->locked(
			function () use ( $actor, $connection, $held, $folder, $label, $owner ): array {
				$type          = self::account_type( $held['account'] );
				$handler       = self::handler( $type );
				$configuration = self::remote_configuration( $held['account'], $folder );
				$registered    = $this->registered_folders( $type );
				foreach ( $registered['sources'] as $source ) {
					if ( null !== $handler::folder_relation( $configuration, $source['configuration'] ) ) {
						return self::overlap( $source );
					}
				}
				if ( ! $registered['complete'] ) {
					return self::error( 'sources_unreadable' );
				}
				if ( null !== $this->with_uploads( $type, $configuration ) ) {
					return self::error( 'holds_uploads' );
				}
				$taken = $this->connections()->take( $actor, $connection );
				if ( 'ok' !== $taken['state'] ) {
					return $taken;
				}
				$added = $this->register(
					$actor,
					$type,
					$label,
					$configuration,
					self::credential( $type, $taken['account'] ),
					$owner
				);
				if ( 'ok' !== $added['state'] ) {
					$this->connections()->give_back( $actor, $connection, $taken['account'] );
				}
				return $added;
			}
		);
		if ( 'ok' === $result['state'] ) {
			Free_Library_Source_Composition::note_answer( $result['source_id'], 'ready' );
		}
		return $result;
	}

	/**
	 * Give a source a new password from a connection to the same account. What it has found and linked stays.
	 *
	 * @param int    $actor      Acting user.
	 * @param string $source_id  Source UUID.
	 * @param string $connection Connection id.
	 * @return array<string,mixed>
	 */
	public function reconnect( int $actor, string $source_id, string $connection ): array {
		if ( $actor < 1 || ! self::valid_uuid( $source_id ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor, true ) ) {
			return self::error( 'forbidden' );
		}
		$replaced = null;
		$result   = $this->locked(
			function () use ( $actor, $source_id, $connection, &$replaced ): array {
				return $this->reconnect_locked( $actor, $source_id, $connection, $replaced );
			}
		);
		if ( 'ok' !== $result['state'] ) {
			return $result;
		}
		Free_Library_Source_Composition::note_answer( $source_id, 'ready' );
		if ( null !== $replaced ) {
			$this->connections()->revoke( $replaced['root'], $replaced['login'], $replaced['password'] );
		}
		$this->requeue_apply( $source_id );
		return $result;
	}

	/**
	 * What there is to copy of a source, and what became of the runs.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `copying`.
	 */
	public function copying( int $actor, string $source_id ): array {
		$allowed = $this->copyable( $actor, $source_id );
		if ( 'ok' !== $allowed['state'] ) {
			return $allowed;
		}
		$overview = $this->copy_runs()->overview( $source_id );
		return null === $overview ? self::error( 'sources_unreadable' ) : self::ok( array( 'copying' => $overview ) );
	}

	/**
	 * Start copying the files of a source into the Library. While a run goes on, nothing new is done.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `copying`.
	 */
	public function copy_files( int $actor, string $source_id ): array {
		$result = $this->locked(
			function () use ( $actor, $source_id ): array {
				$allowed = $this->copyable( $actor, $source_id );
				if ( 'ok' !== $allowed['state'] ) {
					return $allowed;
				}
				$started = $this->copy_runs()->start( $source_id, $actor, null !== $allowed['uploaded'] );
				if ( 'ok' !== $started ) {
					return self::error( 'no_space' === $started ? 'copy_no_space' : 'sources_unreadable' );
				}
				return self::ok();
			}
		);
		return 'ok' === $result['state'] ? $this->copying( $actor, $source_id ) : $result;
	}

	/**
	 * Stop copying the files of a source, after the slice that is at work.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `copying`.
	 */
	public function stop_copying( int $actor, string $source_id ): array {
		$result = $this->locked(
			function () use ( $actor, $source_id ): array {
				$allowed = $this->copyable( $actor, $source_id );
				if ( 'ok' !== $allowed['state'] ) {
					return $allowed;
				}
				$this->copy_runs()->stop( $source_id );
				return self::ok();
			}
		);
		return 'ok' === $result['state'] ? $this->copying( $actor, $source_id ) : $result;
	}

	/**
	 * Whether an account may copy the files of a source: one who may remove it, of one whose files can be read.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed>
	 */
	private function copyable( int $actor, string $source_id ): array {
		if ( $actor < 1 || ! self::valid_uuid( $source_id ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor, true ) ) {
			return self::error( 'forbidden' );
		}
		$read = $this->read_live( $source_id );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		return in_array( $read['source']['source_type'] ?? null, self::TYPES, true ) ? self::ok( array( 'uploaded' => Free_Library_Uploaded_Folders::of( $read['configuration'] ) ) ) : self::error( 'unsupported_type' );
	}

	/** The copying of sources, with the ports of these rules. */
	private function copy_runs(): object {
		if ( ! isset( $this->ports['copying'] ) ) {
			require_once __DIR__ . '/class-free-library-source-copying.php';
			$this->ports['copying'] = new Free_Library_Source_Copying(
				array(
					'job_store' => $this->ports['job_store'] ?? null,
					'wake'      => function (): void {
						$this->wake_runner();
					},
				)
			);
		}
		return $this->ports['copying'];
	}

	/**
	 * What removing a source would take and what it would leave.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `waiting`, `drafts`, `published` and `others`.
	 */
	public function removal( int $actor, string $source_id ): array {
		if ( $actor < 1 || ! self::valid_uuid( $source_id ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor, true ) ) {
			return self::error( 'forbidden' );
		}
		$read = $this->read_known( $source_id );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		if ( self::removing( $read['source'] ) ) {
			return self::error( 'being_removed' );
		}
		return self::listed( $read['source'] ) ? $this->removal_counts( $source_id, (string) $read['source']['source_type'] ) : self::error( 'unsupported_type' );
	}

	/**
	 * Start removing a source: mark it, forget its password, end its scans and
	 * its timetable, and leave the rest to the removal job. Files at the source
	 * are never touched.
	 *
	 * For a source that is being removed already, only the job is woken again.
	 *
	 * @param int      $actor     Acting user.
	 * @param string   $source_id Source UUID.
	 * @param int|null $stay      Number of items that stay, as the person saw it.
	 * @return array<string,mixed> `source` and `app_password`: `withdrawn`, `left` or null.
	 */
	public function remove( int $actor, string $source_id, ?int $stay = null ): array {
		if ( $actor < 1 || ! self::valid_uuid( $source_id ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor, true ) ) {
			return self::error( 'forbidden' );
		}
		$left   = array(
			'password' => null,
			'account'  => null,
			'upload'   => null,
		);
		$result = $this->locked(
			function () use ( $actor, $source_id, $stay, &$left ): array {
				return $this->remove_locked( $actor, $source_id, $stay, $left );
			}
		);
		if ( 'ok' !== $result['state'] ) {
			return $result;
		}
		// What is slow or outside is done without the lock.
		if ( null !== $left['upload'] ) {
			$this->uploads()->delete( $left['upload'] );
		}
		$password = $left['password'];
		if ( null !== $left['account'] ) {
			try {
				$revoked = $this->connections()->revoke( $left['account']['root'], $left['account']['login'], $left['account']['password'] );
			} catch ( Throwable $exception ) {
				$revoked = false;
			}
			$password = $revoked ? 'withdrawn' : 'left';
		}
		// The entry is read before the runner is woken: the job of a small source can be done at once.
		$queued = $this->queue_removal();
		$entry  = $this->source( $source_id );
		if ( $queued ) {
			$this->wake_runner();
		}
		return 'ok' === $entry['state'] ? self::ok(
			array(
				'source'       => $entry['source'],
				'app_password' => $password,
			)
		) : $entry;
	}

	/**
	 * List the roots and sources as the command line prints them.
	 *
	 * @return array<string,mixed> `roots` and `sources`.
	 */
	public function listing(): array {
		$reader   = $this->roots_reader();
		$registry = $this->source_registry();
		$listed   = self::list_registry( $registry );
		if ( 'ok' !== $listed['state'] ) {
			return $listed;
		}
		$roots = array();
		foreach ( array_keys( $reader->roots_to_choose() ) as $alias ) {
			$roots[] = array(
				'alias'  => $alias,
				'status' => 'accepted',
				'reason' => 'accepted',
			);
		}
		foreach ( $reader->refused_roots() as $entry ) {
			$roots[] = array(
				'alias'  => $entry['alias'],
				'status' => 'refused',
				'reason' => $entry['reason'],
			);
		}
		$allowlist = Free_Library_Source_Composition::allowlist( $reader );
		$sources   = array();
		foreach ( $listed['sources'] as $source ) {
			if ( ! is_array( $source ) ) {
				continue;
			}
			$readiness = is_array( $source['readiness'] ?? null ) ? $source['readiness'] : array();
			$place     = array();
			if ( self::CATALOGUE === ( $source['source_type'] ?? null ) ) {
				$readiness = array(
					'state'       => 'ready',
					'reason_code' => null,
				);
			} elseif ( 'local_mount' === ( $source['source_type'] ?? null ) ) {
				$readiness = self::live_readiness( $registry, $allowlist, $source );
			} elseif ( in_array( $source['source_type'] ?? null, self::REMOTE, true ) ) {
				$read      = $this->read_source( (string) $source['source_id'] );
				$place     = array( 'place' => 'ok' === $read['state'] ? self::place( (string) $source['source_type'], $read['configuration'] ) : null );
				$answer    = Free_Library_Source_Composition::last_answer( (string) $source['source_id'] );
				$readiness = array(
					'state'       => null === $answer ? 'unknown' : ( 'ready' === $answer ? 'ready' : 'unavailable' ),
					'reason_code' => 'ready' === $answer ? null : $answer,
				);
			}
			$sources[] = array(
				'source_id'                => $source['source_id'] ?? null,
				'source_type'              => $source['source_type'] ?? null,
				'label'                    => $source['label'] ?? null,
				'owner'                    => self::owner_entry( (string) ( $source['source_id'] ?? '' ) ),
				'enabled'                  => $source['enabled'] ?? null,
				'configuration_generation' => $source['configuration_generation'] ?? null,
				'readiness'                => array(
					'state'       => $readiness['state'] ?? null,
					'reason_code' => $readiness['reason_code'] ?? null,
				),
			) + $place + $this->schedule_of( (string) ( $source['source_id'] ?? '' ) );
		}
		return self::ok(
			array(
				'roots'   => $roots,
				'sources' => $sources,
			)
		);
	}

	/**
	 * Describe every source and what it is doing.
	 *
	 * @return array<string,mixed> `sources`, and `without_source`: how many items have a file whose source was removed.
	 */
	public function sources(): array {
		$listed = self::list_registry( $this->source_registry() );
		if ( 'ok' !== $listed['state'] ) {
			return $listed;
		}
		$entries = array();
		foreach ( $listed['sources'] as $source ) {
			if ( ! self::listed( $source ) ) {
				continue;
			}
			$read  = $this->read_source( (string) $source['source_id'] );
			$entry = $this->described( $source, 'ok' === $read['state'] ? $read['configuration'] : null );
			if ( 'ok' !== $entry['state'] ) {
				return $entry;
			}
			$entries[] = $entry['source'];
		}
		$this->ports['reconciliation_store'] ??= Free_Library_Source_Composition::reconciliation_store();
		$without                               = null === $this->ports['reconciliation_store'] ? null : $this->ports['reconciliation_store']->unlinked_items();
		if ( 'ok' !== ( $without['state'] ?? null ) ) {
			return self::error( 'link_store_unavailable' );
		}
		return self::ok(
			array(
				'sources'        => $entries,
				'without_source' => $without['items'],
			)
		);
	}

	/**
	 * Describe one source, as sources() does.
	 *
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `source`.
	 */
	public function source( string $source_id ): array {
		if ( ! self::valid_uuid( $source_id ) ) {
			return self::error( 'invalid_request' );
		}
		$read = $this->read_known( $source_id );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		if ( ! self::listed( $read['source'] ) ) {
			return self::error( 'unsupported_type' );
		}
		return $this->described( $read['source'], $read['configuration'] );
	}

	/**
	 * Name some sources and the folder each one reads, within its root.
	 *
	 * @param string[] $source_ids Source UUIDs.
	 * @return array<string,array{label:string|null,folder:string|null,missing:bool}> By source; what cannot be read is null.
	 */
	public function places( array $source_ids ): array {
		$places = array();
		foreach ( array_unique( $source_ids ) as $source_id ) {
			$read                 = $this->read_source( $source_id );
			$place                = 'ok' === $read['state'] ? self::place( (string) $read['source']['source_type'], $read['configuration'] ) : null;
			$places[ $source_id ] = array(
				'label'   => $read['source']['label'] ?? null,
				'folder'  => $place ? (string) $place['folder'] : null,
				'missing' => 'not_found' === ( $read['code'] ?? null ),
			);
		}
		return $places;
	}

	/**
	 * Read the latest scan sessions of one source, how far its analysis is, what
	 * it proposes and what it has for a person to look at.
	 *
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `sessions`, `analysis`, `proposals`, `links`, `every` and `next_scan`.
	 */
	public function status( string $source_id ): array {
		if ( ! self::valid_uuid( $source_id ) ) {
			return self::error( 'invalid_request' );
		}
		$history = $this->history( $source_id );
		if ( 'ok' !== $history['state'] ) {
			return $history;
		}
		$counted = $this->analysis_counts( $source_id );
		if ( 'ok' !== $counted['state'] ) {
			return $counted;
		}
		$proposed = $this->proposal_counts( $source_id );
		if ( 'ok' !== $proposed['state'] ) {
			return $proposed;
		}
		$lost = $this->link_counts( $source_id );
		if ( 'ok' !== $lost['state'] ) {
			return $lost;
		}
		$sessions = array();
		foreach ( $history['sessions'] as $session ) {
			if ( ! is_array( $session ) ) {
				continue;
			}
			$sessions[] = array(
				'scan_ref'                        => $session['scan_ref'] ?? null,
				'source_configuration_generation' => $session['source_configuration_generation'] ?? null,
				'lifecycle_state'                 => $session['lifecycle_state'] ?? null,
				'revision'                        => $session['revision'] ?? null,
				'counts'                          => $session['counts'] ?? null,
				'created_at'                      => $session['created_at'] ?? null,
				'updated_at'                      => $session['updated_at'] ?? null,
				'completed_at'                    => $session['completed_at'] ?? null,
			);
		}
		return self::ok(
			array(
				'sessions'  => $sessions,
				'analysis'  => $counted['counts'],
				'proposals' => $proposed['counts'],
				'links'     => $lost['links'],
			) + $this->schedule_of( $source_id )
		);
	}

	/**
	 * Start a discovery scan, or join the one in progress. An open scan whose
	 * background job is gone is ended first, and a new one starts.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `scan_ref`.
	 */
	public function scan( int $actor, string $source_id ): array {
		if ( $actor < 1 || ! self::valid_uuid( $source_id ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor ) ) {
			return self::error( 'forbidden' );
		}
		return $this->start_scan( $actor, $source_id );
	}

	/**
	 * Start or join a scan, for whoever may.
	 *
	 * @param int    $actor     Account the scan is recorded for.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `scan_ref`.
	 */
	private function start_scan( int $actor, string $source_id ): array {
		$result = $this->locked(
			function () use ( $actor, $source_id ): array {
				return $this->scan_locked( $actor, $source_id );
			}
		);
		// The works already chosen of an import do not need its file.
		if ( 'ok' === $result['state'] || 'upload_gone' === $result['code'] ) {
			$this->requeue_apply( $source_id );
		}
		return $result;
	}

	/**
	 * Say that the files a scan did not find are gone. Each is looked for once
	 * more, by a reconciliation that asks no further.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @param string $scan_ref  The completed scan whose absences were shown: it must still be the newest.
	 * @return array<string,mixed>
	 */
	public function confirm_absent( int $actor, string $source_id, string $scan_ref ): array {
		if ( $actor < 1 || ! self::valid_uuid( $source_id ) || '' === $scan_ref ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor ) ) {
			return self::error( 'forbidden' );
		}
		return $this->locked(
			function () use ( $actor, $source_id, $scan_ref ): array {
				return $this->confirm_locked( $actor, $source_id, $scan_ref );
			}
		);
	}

	/**
	 * Queue the job that makes drafts and takes them back for one source. Call
	 * it after every decision that gave it work: a job that is ending may no
	 * longer see it, and one with nothing to do ends at once.
	 *
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed>
	 */
	public function queue_apply( string $source_id ): array {
		$read = self::valid_uuid( $source_id ) ? $this->read_live( $source_id ) : self::error( 'invalid_request' );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		$job_store = $this->job_store();
		if ( null === $job_store ) {
			return self::error( 'job_store_unavailable' );
		}
		require_once dirname( __DIR__ ) . '/core/class-free-library-source-apply-job-handler.php';
		$command = Free_Library_Source_Apply_Job_Handler::build_command( $source_id, (int) ( $read['source']['configuration_generation'] ?? 0 ) );
		if ( null === $command ) {
			return self::error( 'command_failed' );
		}
		try {
			$enqueued = $job_store->enqueue( $command );
		} catch ( Throwable $exception ) {
			$enqueued = null;
		}
		if ( ! is_array( $enqueued ) || 'ok' !== ( $enqueued['state'] ?? null ) || 'accepted' !== ( $enqueued['reason_code'] ?? null ) ) {
			return self::error( 'enqueue_failed', array( 'reason' => self::reason( $enqueued ) ) );
		}
		$this->wake_runner();
		return self::ok();
	}

	/**
	 * Queue the apply job again for a source that has accepted or added works.
	 *
	 * A job waiting for another generation of the source is set aside unrun, so
	 * this follows every pause, resume and scan.
	 *
	 * @param string $source_id Source UUID.
	 */
	private function requeue_apply( string $source_id ): void {
		$proposed = $this->proposal_counts( $source_id );
		if ( 'ok' === $proposed['state'] && ( $proposed['counts']['accepted'] ?? 0 ) + ( $proposed['counts']['applied'] ?? 0 ) > 0 ) {
			$this->queue_apply( $source_id );
		}
	}

	/**
	 * End every open scan of one source.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `ended` scan references.
	 */
	public function cancel( int $actor, string $source_id ): array {
		if ( $actor < 1 || ! self::valid_uuid( $source_id ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor ) ) {
			return self::error( 'forbidden' );
		}
		$read = $this->read_live( $source_id );
		if ( 'being_removed' === ( $read['code'] ?? null ) ) {
			return $read;
		}
		if ( self::CATALOGUE === ( $read['source']['source_type'] ?? null ) ) {
			return self::error( 'unsupported_type' );
		}
		$scan_store = $this->scan_store();
		if ( null === $scan_store ) {
			return self::error( 'scan_store_unavailable' );
		}
		return $this->end_open_sessions( $scan_store, $source_id, $actor );
	}

	/**
	 * Stop reading a source: disable it, then end its open scan. Both under the
	 * lock, or a scan that starts after a resume could be ended by this pause.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `ended` scan references.
	 */
	public function pause( int $actor, string $source_id ): array {
		return $this->locked(
			function () use ( $actor, $source_id ): array {
				$changed = $this->set_enabled( $actor, $source_id, false );
				return 'ok' === $changed['state'] ? $this->cancel( $actor, $source_id ) : $changed;
			}
		);
	}

	/**
	 * Allow a paused source to be scanned again.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed>
	 */
	public function resume( int $actor, string $source_id ): array {
		return $this->locked(
			function () use ( $actor, $source_id ): array {
				return $this->set_enabled( $actor, $source_id, true );
			}
		);
	}

	/**
	 * Report whether the source tables are there.
	 *
	 * @return array<string,mixed> `setup`: ready, needs_setup, needs_upgrade or unavailable.
	 */
	public function setup(): array {
		try {
			$report = call_user_func( $this->schema_port( 'verify' ) );
			if ( true === ( $report['verified'] ?? null ) ) {
				return self::ok( array( 'setup' => 'ready' ) );
			}
			$report = call_user_func( $this->schema_port( 'preflight' ) );
			$status = $report['status'] ?? null;
		} catch ( Throwable $exception ) {
			$status = null;
		}
		$states = array(
			'ready'             => 'ready',
			'not_applied'       => 'needs_setup',
			'upgrade_available' => 'needs_upgrade',
		);
		return self::ok( array( 'setup' => is_string( $status ) && isset( $states[ $status ] ) ? $states[ $status ] : 'unavailable' ) );
	}

	/**
	 * Create or upgrade the source tables. The caller has confirmed it.
	 *
	 * @param int $actor Acting user.
	 * @return array<string,mixed>
	 */
	public function apply_setup( int $actor ): array {
		if ( ! $this->may( $actor, true ) ) {
			return self::error( 'forbidden' );
		}
		try {
			$report = call_user_func( $this->schema_port( 'apply' ), true );
			$status = $report['status'] ?? null;
		} catch ( Throwable $exception ) {
			$status = null;
		}
		if ( 'lock_busy' === $status ) {
			return self::error( 'busy' );
		}
		if ( 'applied' !== $status && 'already_ready' !== $status ) {
			return self::error( 'setup_failed' );
		}
		// A runner event that fired before the tables existed booked no successor.
		// Without one, the next scan wakes the worker.
		try {
			if ( isset( $this->ports['arm_worker'] ) ) {
				call_user_func( $this->ports['arm_worker'] );
			} else {
				Free_Library_Durable_Job_Runner_Trigger::production()->arm_fallback();
			}
		} catch ( Throwable $exception ) {
			return self::ok();
		}
		return self::ok();
	}

	/**
	 * Count, compare and mark a source while no add or scan can run.
	 *
	 * @param int                 $actor     Acting user.
	 * @param string              $source_id Source UUID.
	 * @param int|null            $stay      Number of items that stay, as the person saw it.
	 * @param array<string,mixed> $left      Set to what is still to be done: `upload` to delete, `account` to withdraw, or
	 *                                       `password` when it could not be looked at.
	 * @return array<string,mixed>
	 */
	private function remove_locked( int $actor, string $source_id, ?int $stay, array &$left ): array {
		$read = $this->read_known( $source_id );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		$source = $read['source'];
		if ( ! self::listed( $source ) ) {
			return self::error( 'unsupported_type' );
		}
		if ( self::removing( $source ) ) {
			return self::ok();
		}
		if ( null === $stay ) {
			return self::error( 'invalid_request' );
		}
		$counts = $this->removal_counts( $source_id, (string) $source['source_type'] );
		if ( 'ok' !== $counts['state'] ) {
			return $counts;
		}
		if ( $counts['published'] + $counts['others'] !== $stay ) {
			return self::error( 'removal_changed' );
		}
		$store = $this->removal_store();
		if ( null === $store ) {
			return self::error( 'sources_unreadable' );
		}
		if ( $stay > 0 && 'local_mount' === $source['source_type'] ) {
			$folder = Free_Library_Uploaded_Folders::of( $read['configuration'] );
			if ( null === $read['configuration'] ) {
				// Damaged settings do not say whose folder it is, but the files that works read do.
				$folder = $store->folder_that_is_read( $source_id );
				if ( null === $folder ) {
					return self::error( 'sources_unreadable' );
				}
				$folder = $this->uploaded_folders()->may_be_one( $folder ) ? $folder : null;
			}
			if ( null !== $folder ) {
				// The files go with the folder at the end of the removal job, and there may be no others.
				return self::error( 'upload_in_use' );
			}
		}
		// Read before the mark forgets it.
		$account = $this->app_password( $source_id, $source, $read['configuration'] );
		$marked  = $store->mark( $source_id, $actor );
		if ( 'ok' !== $marked ) {
			return self::error( 'gone' === $marked ? 'not_found' : 'update_failed' );
		}
		$left = $account + $left;
		$this->copy_runs()->forget( $source_id );
		if ( self::CATALOGUE === $source['source_type'] ) {
			$left['upload'] = (string) ( $read['configuration']['file'] ?? '' );
		}
		wp_clear_scheduled_hook( self::SCAN_HOOK, array( $source_id ) );
		// The removal job deletes the sessions whether or not they could be ended.
		$scan_store = $this->scan_store();
		if ( null !== $scan_store ) {
			$this->end_open_sessions( $scan_store, $source_id, $actor );
		}
		return self::ok();
	}

	/**
	 * The app password a source has on a Nextcloud, when it is to be withdrawn.
	 *
	 * @param string                   $source_id     Source UUID.
	 * @param array<string,mixed>      $source        Source descriptor.
	 * @param array<string,mixed>|null $configuration Its configuration, or null when it is damaged.
	 * @return array{account?:array{root:string,login:string,password:string},password?:string} Neither when there is none, or
	 *         another source uses it; `password` is `left` when that cannot be told.
	 */
	private function app_password( string $source_id, array $source, ?array $configuration ): array {
		if ( 'webdav' === $source['source_type'] && null === $configuration ) {
			return array( 'password' => 'left' );
		}
		if ( 'webdav' !== $source['source_type'] || 'nextcloud' !== ( $configuration['service'] ?? null ) ) {
			return array();
		}
		$kind = Free_Library_WebDAV_Configuration_Handler::SECRET_KIND;
		$held = $this->source_registry()->read_credential( $source_id, $kind );
		if ( 'ok' !== $held['state'] ) {
			return 'credential_missing' === ( $held['reason_code'] ?? null ) ? array() : array( 'password' => 'left' );
		}
		$registered = $this->registered_folders( 'webdav' );
		$unsure     = ! $registered['complete'];
		foreach ( $registered['sources'] as $other ) {
			if ( $source_id === $other['source_id'] ) {
				continue;
			}
			$theirs = $this->source_registry()->read_credential( $other['source_id'], $kind );
			if ( 'ok' === $theirs['state'] && hash_equals( $theirs['plaintext'], $held['plaintext'] ) ) {
				return array();
			}
			$unsure = $unsure || ( 'ok' !== $theirs['state'] && 'credential_missing' !== ( $theirs['reason_code'] ?? null ) );
		}
		return $unsure ? array( 'password' => 'left' ) : array(
			'account' => array(
				'root'     => (string) $configuration['root'],
				'login'    => (string) $configuration['login'],
				'password' => $held['plaintext'],
			),
		);
	}

	/**
	 * What removing one source takes and leaves.
	 *
	 * @param string $source_id Source UUID.
	 * @param string $type      Source type.
	 * @return array<string,mixed> `waiting`, `drafts`, `published` and `others`.
	 */
	private function removal_counts( string $source_id, string $type ): array {
		$store  = $this->removal_store();
		$counts = null === $store ? null : $store->counts( $source_id, self::CATALOGUE === $type );
		return null === $counts ? self::error( 'sources_unreadable' ) : self::ok( $counts );
	}

	/** Queue the removal job. Without one the source says that its removal stopped. */
	private function queue_removal(): bool {
		require_once dirname( __DIR__ ) . '/core/class-free-library-source-removal-job-handler.php';
		$job_store = $this->job_store();
		$command   = Free_Library_Source_Removal_Job_Handler::build_command();
		if ( null === $job_store || null === $command ) {
			return false;
		}
		try {
			$job_store->enqueue( $command );
		} catch ( Throwable $exception ) {
			return false;
		}
		return true;
	}

	/**
	 * Whether any of some sources is being removed.
	 *
	 * @param string[] $source_ids Source UUIDs.
	 */
	public function any_removing( array $source_ids ): bool {
		foreach ( array_unique( $source_ids ) as $source_id ) {
			$read = self::valid_uuid( $source_id ) ? $this->read_known( $source_id ) : null;
			if ( 'ok' === ( $read['state'] ?? null ) && self::removing( $read['source'] ) ) {
				return true;
			}
		}
		return false;
	}

	/**
	 * Whether a source is marked as being removed.
	 *
	 * @param array<string,mixed> $source Source descriptor.
	 */
	private static function removing( array $source ): bool {
		return 'quarantined' === ( $source['readiness']['state'] ?? null );
	}

	/**
	 * Read a source that is to be shown or removed. One with damaged settings is still a source, and comes without them.
	 *
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> As read_source(), with `configuration` null when it cannot be read.
	 */
	private function read_known( string $source_id ): array {
		$read = $this->read_source( $source_id );
		if ( 'source_unreadable' === ( $read['code'] ?? null ) ) {
			foreach ( self::list_registry( $this->source_registry() )['sources'] ?? array() as $source ) {
				if ( $source_id === $source['source_id'] ) {
					return self::ok(
						array(
							'source'        => $source,
							'configuration' => null,
						)
					);
				}
			}
		}
		return $read;
	}

	/**
	 * Read a source that is to be changed or scanned: one that is being removed is refused.
	 *
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> As read_source().
	 */
	private function read_live( string $source_id ): array {
		$read = $this->read_source( $source_id );
		return 'ok' === $read['state'] && self::removing( $read['source'] ) ? self::error( 'being_removed' ) : $read;
	}

	/**
	 * The entry of one source. That of a source being removed says so instead of what it was doing.
	 *
	 * @param array<string,mixed>      $source        Redacted source descriptor.
	 * @param array<string,mixed>|null $configuration Source configuration, or null when unreadable.
	 * @return array<string,mixed> `source`.
	 */
	private function described( array $source, ?array $configuration ): array {
		$entry = $this->entry( $source, $configuration );
		if ( 'ok' !== $entry['state'] ) {
			return $entry;
		}
		$copying = self::removing( $source ) ? null : $this->copy_runs()->field( (string) $source['source_id'] );
		if ( false === $copying ) {
			return self::error( 'sources_unreadable' );
		}
		$entry['source']['copying'] = $copying;
		if ( ! self::removing( $source ) ) {
			return $entry;
		}
		$job_store = $this->job_store();
		try {
			$pending = null === $job_store ? null : $job_store->earliest_pending(
				array(
					'schema_version' => 1,
					'kinds'          => array( 'source_removal' ),
				)
			);
		} catch ( Throwable $exception ) {
			$pending = null;
		}
		if ( 'ok' !== ( $pending['state'] ?? null ) ) {
			return self::error( 'jobs_unreadable' );
		}
		$entry['source']['activity']  = null === $pending['available_at'] ? self::doing( 'failed', null, 'removal_stopped' ) : self::doing( 'removing' );
		$entry['source']['every']     = 'off';
		$entry['source']['next_scan'] = null;
		return $entry;
	}

	/**
	 * Add a source while no other add or scan can run.
	 *
	 * @param int         $actor  Acting user.
	 * @param string      $alias  Root alias.
	 * @param string|null $folder Folder beneath the root.
	 * @param string      $label  Display label.
	 * @param int         $owner  Account whose books the folder holds, or 0 for everybody's.
	 * @return array<string,mixed>
	 */
	private function add_locked( int $actor, string $alias, ?string $folder, string $label, int $owner = 0 ): array {
		$reader  = $this->roots_reader();
		$refusal = self::root_refusal( $reader, $alias );
		if ( null !== $refusal ) {
			return $refusal;
		}
		$allowlist = Free_Library_Source_Composition::allowlist( $reader );
		$resolved  = $allowlist->resolve_directory( $alias, $folder );
		if ( 'ok' !== ( $resolved['state'] ?? null ) || 'accepted' !== ( $resolved['reason_code'] ?? null ) ) {
			return self::unresolved( $resolved );
		}
		if ( $allowlist->in_nextcloud_data_directory( $alias, $folder ) ) {
			return self::error( 'nextcloud_data' );
		}
		$configuration = null === $folder ? array( 'mount_alias' => $alias ) : array(
			'mount_alias' => $alias,
			'folder'      => $folder,
		);
		$registered    = $this->registered_folders( 'local_mount' );
		try {
			foreach ( $registered['sources'] as $source ) {
				if ( $allowlist->folders_overlap( $configuration, $source['configuration'] ) ) {
					return self::overlap( $source );
				}
			}
		} catch ( Throwable $exception ) {
			return self::error( 'sources_unreadable' );
		}
		if ( ! $registered['complete'] ) {
			return self::error( 'sources_unreadable' );
		}
		return $this->register( $actor, 'local_mount', $label, $configuration, null, $owner );
	}

	/**
	 * Write a new, enabled source.
	 *
	 * @param int                       $actor         Acting user.
	 * @param string                    $type          Source type.
	 * @param string                    $label         Display label.
	 * @param array<string,mixed>       $configuration Configuration.
	 * @param array<string,string>|null $credential    `{secret_kind, plaintext}`, or null.
	 * @param int                       $owner         Account whose books it holds, or 0 for everybody's.
	 * @return array<string,mixed> `source_id`.
	 */
	private function register( int $actor, string $type, string $label, array $configuration, #[\SensitiveParameter] ?array $credential, int $owner = 0 ): array {
		try {
			$result = $this->source_registry()->create(
				array(
					'schema_version' => 1,
					'actor'          => $actor,
					'source_type'    => $type,
					'label'          => $label,
					'enabled'        => true,
					'configuration'  => $configuration,
					'credential'     => $credential,
				)
			);
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! isset( $result['source']['source_id'] ) || ! is_string( $result['source']['source_id'] ) ) {
			return self::error( 'create_failed', array( 'reason' => self::reason( $result ) ) );
		}
		$source_id = $result['source']['source_id'];
		if ( $owner > 0 && ! Free_Library_Source_Owners::set( $source_id, $owner ) ) {
			$store = $this->removal_store();
			if ( null !== $store && method_exists( $store, 'discard' ) ) {
				$store->discard( $source_id, $actor );
			} elseif ( null !== $store && method_exists( $store, 'mark' ) ) {
				$store->mark( $source_id, $actor );
			}
			return self::error( 'create_failed', array( 'reason' => 'owner' ) );
		}
		return self::ok( array( 'source_id' => $source_id ) );
	}

	/**
	 * Replace a source's password while no add or scan can run.
	 *
	 * @param int                      $actor      Acting user.
	 * @param string                   $source_id  Source UUID.
	 * @param string                   $connection Connection id.
	 * @param array<string,mixed>|null $replaced   Set to the old account when its app password is to be withdrawn.
	 * @return array<string,mixed>
	 */
	private function reconnect_locked( int $actor, string $source_id, string $connection, ?array &$replaced ): array {
		$read = $this->read_live( $source_id );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		$old = $read['configuration'];
		$type = (string) ( $read['source']['source_type'] ?? '' );
		if ( ( 'webdav' !== $type && 's3' !== $type ) || ! self::handler( $type )::valid( $old ) ) {
			return self::error( 'unsupported_type' );
		}
		$handler = self::handler( $type );
		$other   = 's3' === $type ? 'connection_other_bucket' : 'connection_other_account';
		$held = $this->connections()->account( $actor, $connection );
		if ( 'ok' !== $held['state'] ) {
			return $held;
		}
		if ( self::account_type( $held['account'] ) !== $type ) {
			return self::error( $other );
		}
		$new = self::remote_configuration( $held['account'], $old['folder'] ?? null );
		if ( ! $handler::same_account( $old, $new ) ) {
			return self::error( $other );
		}
		$fresh    = self::credential( $type, $held['account'] );
		if ( null === $fresh ) {
			return self::error( 'unsupported_type' );
		}
		$kind     = $fresh['secret_kind'];
		$previous = $this->source_registry()->read_credential( $source_id, $kind );
		$held     = $this->connections()->take( $actor, $connection );
		if ( 'ok' !== $held['state'] ) {
			return $held;
		}
		try {
			$result = $this->source_registry()->update(
				array(
					'schema_version'       => 1,
					'actor'                => $actor,
					'source_id'            => $source_id,
					'expected_revision'    => $read['revision'],
					'label'                => $read['source']['label'],
					'enabled'              => $read['source']['enabled'],
					'configuration_change' => $new == $old ? array( 'action' => 'preserve' ) : array( // phpcs:ignore Universal.Operators.StrictComparisons.LooseEqual -- The order of the keys does not matter.
						'action' => 'replace',
						'value'  => $new,
					),
					'credential_change'    => array(
						'action'              => 'replace',
						'current_secret_kind' => $kind,
						'secret_kind'         => $kind,
						'plaintext'           => $fresh['plaintext'],
					),
				)
			);
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) ) {
			$this->connections()->give_back( $actor, $connection, $held['account'] );
			return self::error( 'update_failed', array( 'reason' => self::reason( $result ) ) );
		}
		// A password typed again must not be withdrawn: it is the new one too.
		if ( 'nextcloud' === ( $old['service'] ?? null ) && 'ok' === $previous['state'] && ! hash_equals( $previous['plaintext'], $held['account']['password'] ) ) {
			$replaced = array(
				'root'     => $old['root'],
				'login'    => $old['login'],
				'password' => $previous['plaintext'],
			);
		}
		// A scan begun with the old password can no longer go on.
		$scan_store = $this->scan_store();
		if ( null !== $scan_store ) {
			$this->end_open_sessions( $scan_store, $source_id, $actor );
		}
		return self::ok();
	}

	/**
	 * Start or join a scan while no other add or scan can run.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed>
	 */
	private function scan_locked( int $actor, string $source_id ): array {
		$read = $this->read_live( $source_id );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		$source = $read['source'];
		if ( self::CATALOGUE === ( $source['source_type'] ?? null ) ) {
			return $this->catalogue_imports()->go_on( $source_id, (int) $source['configuration_generation'], $read['configuration'] );
		}
		if ( ! in_array( $source['source_type'] ?? null, self::TYPES, true ) ) {
			return self::error( 'unsupported_type' );
		}
		if ( true !== ( $source['enabled'] ?? null ) ) {
			return self::error( 'disabled' );
		}
		$folder = Free_Library_Uploaded_Folders::of( $read['configuration'] );
		if ( null !== $folder && ( $this->uploaded_folders()->note( $folder )['open'] ?? false ) ) {
			return self::error( 'upload_open' );
		}
		$generation = $source['configuration_generation'] ?? null;
		if ( ! is_int( $generation ) || $generation < 1 || null === self::place( $source['source_type'], $read['configuration'] ) ) {
			return self::error( 'invalid_configuration' );
		}
		$scan_store = $this->scan_store();
		if ( null === $scan_store ) {
			return self::error( 'scan_store_unavailable' );
		}
		$open = self::open_sessions( $scan_store, $source_id );
		if ( 'ok' !== $open['state'] ) {
			return $open;
		}
		$job_store = $this->job_store();
		if ( null === $job_store ) {
			return self::error( 'job_store_unavailable' );
		}
		if ( array() !== $open['sessions'] ) {
			$running = self::has_job( $job_store, 'source_discovery', $source_id );
			if ( null === $running ) {
				return self::error( 'jobs_unreadable' );
			}
			if ( ! $running ) {
				$ended = $this->end_open_sessions( $scan_store, $source_id, $actor );
				if ( 'ok' !== $ended['state'] ) {
					return $ended;
				}
			}
			$joined = null;
			foreach ( $running ? $open['sessions'] : array() as $session ) {
				if ( 'active' === $session['lifecycle_state'] ) {
					$joined = $session['scan_ref'];
					break;
				}
				if ( $generation === $session['source_configuration_generation'] ) {
					$joined = $session['scan_ref'];
				}
			}
			if ( null !== $joined ) {
				$this->wake_runner();
				return self::ok( array( 'scan_ref' => $joined ) );
			}
		}
		return $this->new_scan( $actor, $source, $read['configuration'], $scan_store, $job_store );
	}

	/**
	 * Create a scan session, enqueue its first slice and wake the runner.
	 *
	 * @param int                 $actor         Acting user.
	 * @param array<string,mixed> $source        Source descriptor.
	 * @param array<string,mixed> $configuration Its configuration.
	 * @param object              $scan_store    Scan store port.
	 * @param object              $job_store     Durable job store port.
	 * @return array<string,mixed>
	 */
	private function new_scan( int $actor, array $source, array $configuration, object $scan_store, object $job_store ): array {
		$source_id  = (string) $source['source_id'];
		$generation = (int) $source['configuration_generation'];
		$traversal  = $this->traversal( $source, $configuration, $scan_store );
		if ( 'ok' !== $traversal['state'] ) {
			return $traversal;
		}
		try {
			$history = $scan_store->source_sessions(
				array(
					'schema_version' => 1,
					'source_uuid'    => $source_id,
					'limit'          => 1,
				)
			);
		} catch ( Throwable $exception ) {
			$history = null;
		}
		if ( ! is_array( $history ) || 'ok' !== ( $history['state'] ?? null ) ) {
			return self::error( 'history_unreadable', array( 'reason' => self::reason( $history ) ) );
		}
		if ( is_string( $history['latest_completed_at'] ?? null ) ) {
			$ended = strtotime( $history['latest_completed_at'] . ' UTC' );
			$now   = (int) call_user_func( $this->ports['clock'] ?? 'time' );
			if ( false !== $ended && $now <= $ended ) {
				$wait = min( 1, max( 0, $ended - $now + 1 ) );
				if ( $wait > 0 ) {
					call_user_func( $this->ports['sleeper'] ?? 'sleep', $wait );
				}
			}
		}
		$scan_ref = 'scan_v1_' . rtrim( strtr( base64_encode( random_bytes( 12 ) ), '+/', '-_' ), '=' );
		try {
			$created = $scan_store->create_session(
				array(
					'schema_version'                  => 1,
					'scan_ref'                        => $scan_ref,
					'source_uuid'                     => $source_id,
					'source_configuration_generation' => $generation,
					'traversal_contract_version'      => $traversal['traversal']['contract_version'],
					'traversal_policy_fingerprint'    => $traversal['traversal']['policy_fingerprint'],
					'initial_cursor'                  => $traversal['traversal']['initial_cursor'],
					'actor'                           => $actor,
				)
			);
		} catch ( Throwable $exception ) {
			$created = null;
		}
		if ( ! is_array( $created ) || 'ok' !== ( $created['state'] ?? null ) || ! isset( $created['session']['scan_ref'] ) || ! is_string( $created['session']['scan_ref'] ) ) {
			return self::error( 'session_failed', array( 'reason' => self::reason( $created ) ) );
		}
		require_once dirname( __DIR__ ) . '/core/class-free-library-source-discovery-job-handler.php';
		$command = Free_Library_Source_Discovery_Job_Handler::build_command( $source_id, $generation, $created['session']['scan_ref'], null, null, self::DEFAULT_BATCH_LIMIT );
		if ( null === $command ) {
			return self::error( 'command_failed' );
		}
		try {
			$enqueued = $job_store->enqueue( $command );
		} catch ( Throwable $exception ) {
			$enqueued = null;
		}
		if ( ! is_array( $enqueued ) || 'ok' !== ( $enqueued['state'] ?? null ) || 'accepted' !== ( $enqueued['reason_code'] ?? null ) ) {
			return self::error( 'enqueue_failed', array( 'reason' => self::reason( $enqueued ) ) );
		}
		$this->wake_runner();
		return self::ok( array( 'scan_ref' => $created['session']['scan_ref'] ) );
	}

	/**
	 * What a new scan of a source starts with. Nothing is asked of its server.
	 *
	 * @param array<string,mixed> $source        Source descriptor.
	 * @param array<string,mixed> $configuration Its configuration.
	 * @param object              $scan_store    Scan store port.
	 * @return array<string,mixed> `traversal`.
	 */
	private function traversal( array $source, array $configuration, object $scan_store ): array {
		if ( 'local_mount' === $source['source_type'] ) {
			return self::ok( array( 'traversal' => self::local_traversal( $configuration['folder'] ?? null ) ) );
		}
		$opener = $this->ports['source_opener'] ?? Free_Library_Source_Composition::source_opener();
		$opened = $opener->open( $source, $configuration );
		if ( ! isset( $opened['files'] ) ) {
			$refusal = $opened['refusal'] ?? null;
			return self::error( in_array( $refusal, array( 'credential_missing', 'key_unavailable', 'invalid_configuration' ), true ) ? $refusal : 'source_unreadable' );
		}
		return self::ok( array( 'traversal' => $opened['files']->enumerator( $scan_store )->traversal() ) );
	}

	/**
	 * What a new scan of a server folder starts with.
	 *
	 * @param string|null $folder Source folder.
	 * @return array<string,mixed>
	 */
	private static function local_traversal( ?string $folder ): array {
		require_once dirname( __DIR__ ) . '/core/class-free-library-local-mount-scan-enumerator.php';
		return array(
			'contract_version'   => 2,
			'policy_fingerprint' => Free_Library_Local_Mount_Scan_Enumerator::traversal_policy_fingerprint( $folder ),
			'initial_cursor'     => Free_Library_Local_Mount_Scan_Enumerator::initial_cursor( $folder ),
		);
	}

	/**
	 * Queue a confirmed reconciliation while no scan can start.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @param string $scan_ref  Scan reference.
	 * @return array<string,mixed>
	 */
	private function confirm_locked( int $actor, string $source_id, string $scan_ref ): array {
		$read = $this->read_live( $source_id );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		$source = $read['source'];
		if ( ! in_array( $source['source_type'] ?? null, self::TYPES, true ) ) {
			return self::error( 'unsupported_type' );
		}
		if ( true !== ( $source['enabled'] ?? null ) ) {
			return self::error( 'disabled' );
		}
		$scan_store = $this->scan_store();
		if ( null === $scan_store ) {
			return self::error( 'scan_store_unavailable' );
		}
		$open = self::open_sessions( $scan_store, $source_id );
		if ( 'ok' !== $open['state'] ) {
			return $open;
		}
		if ( array() !== $open['sessions'] ) {
			return self::error( 'scanning' );
		}
		$history = $this->history( $source_id, self::HISTORY_LIMIT );
		if ( 'ok' !== $history['state'] ) {
			return $history;
		}
		$completed = self::last_completed( $history['sessions'] );
		if ( null === $completed || $scan_ref !== $completed['scan_ref'] ) {
			return self::error( 'scan_changed' );
		}
		$job_store = $this->job_store();
		if ( null === $job_store ) {
			return self::error( 'job_store_unavailable' );
		}
		require_once dirname( __DIR__ ) . '/core/class-free-library-source-reconciliation-job-handler.php';
		$command = Free_Library_Source_Reconciliation_Job_Handler::build_command( $source_id, (int) ( $source['configuration_generation'] ?? 0 ), $scan_ref, $actor );
		if ( null === $command ) {
			return self::error( 'command_failed' );
		}
		try {
			$enqueued = $job_store->enqueue( $command );
		} catch ( Throwable $exception ) {
			$enqueued = null;
		}
		if ( ! is_array( $enqueued ) || 'ok' !== ( $enqueued['state'] ?? null ) || 'accepted' !== ( $enqueued['reason_code'] ?? null ) ) {
			return self::error( 'enqueue_failed', array( 'reason' => self::reason( $enqueued ) ) );
		}
		$this->wake_runner();
		return self::ok();
	}

	/**
	 * The newest completed scan among some sessions, newest first.
	 *
	 * @param array<int,array<string,mixed>> $sessions Sessions.
	 * @return array<string,mixed>|null
	 */
	private static function last_completed( array $sessions ): ?array {
		foreach ( $sessions as $session ) {
			if ( 'completed' === ( $session['lifecycle_state'] ?? null ) ) {
				return $session;
			}
		}
		return null;
	}

	/**
	 * Whether a job will still go on with what a scan left.
	 *
	 * @param string $source_id Source UUID.
	 * @return bool|null Null when the jobs cannot be read.
	 */
	private function reconciling( string $source_id ): ?bool {
		$job_store = $this->job_store();
		if ( null === $job_store ) {
			return null;
		}
		foreach ( array( 'source_discovery', 'source_analysis', 'source_reconciliation' ) as $kind ) {
			$pending = self::has_job( $job_store, $kind, $source_id );
			if ( false !== $pending ) {
				return $pending;
			}
		}
		return false;
	}

	/**
	 * Build the entry of one source from a bounded number of reads.
	 *
	 * @param array<string,mixed>      $source        Redacted source descriptor.
	 * @param array<string,mixed>|null $configuration Source configuration, or null when unreadable.
	 * @param bool                     $again         Whether this is the second look at a source that seemed stalled.
	 * @return array<string,mixed> `source`.
	 */
	private function entry( array $source, ?array $configuration, bool $again = false ): array {
		if ( self::CATALOGUE === ( $source['source_type'] ?? null ) ) {
			return $this->import_entry( $source, $configuration );
		}
		$source_id = (string) $source['source_id'];
		$history   = $this->history( $source_id );
		if ( 'ok' !== $history['state'] ) {
			return $history;
		}
		$counted = $this->analysis_counts( $source_id );
		if ( 'ok' !== $counted['state'] ) {
			return $counted;
		}
		$proposed = $this->proposal_counts( $source_id );
		if ( 'ok' !== $proposed['state'] ) {
			return $proposed;
		}
		$type      = (string) $source['source_type'];
		$place     = null === $configuration ? null : self::place( $type, $configuration );
		$last_scan = null;
		$sessions  = $history['sessions'];
		if ( self::STATUS_LIMIT === count( $sessions ) && ! in_array( 'completed', array_column( $sessions, 'lifecycle_state' ), true ) ) {
			// Behind a row of scans that were stopped or failed.
			$sessions = $this->history( $source_id, self::HISTORY_LIMIT )['sessions'] ?? $sessions;
		}
		$completed = self::last_completed( $sessions );
		if ( null !== $completed ) {
			$last_scan = array(
				'scan_ref'    => $completed['scan_ref'],
				'finished_at' => str_replace( ' ', 'T', (string) $completed['completed_at'] ) . 'Z',
				'files'       => $completed['counts']['observed_count'],
				'problems'    => $completed['counts']['finding_count'],
			);
		}
		$lost = $this->link_counts( $source_id );
		if ( 'ok' !== $lost['state'] ) {
			return $lost;
		}
		$links    = $lost['links'];
		$enabled  = true === ( $source['enabled'] ?? null );
		$activity = $this->activity( $source_id, $enabled, $history['sessions'], (int) $counted['counts']['waiting'], $proposed['counts']['folders_waiting'] > 0, (int) ( $proposed['counts']['accepted'] ?? 0 ), (int) ( $proposed['counts']['withdrawing'] ?? 0 ), $links['unseen'] );
		if ( null === $activity ) {
			return self::error( 'jobs_unreadable' );
		}
		// The last job may have ended between the reads above: only what is still so a second time has stalled.
		if ( 'stalled' === $activity['reason'] && ! $again ) {
			return $this->entry( $source, $configuration, true );
		}
		// While a job still looks, what it has not reached is not yet a matter for a person.
		if ( $links['unseen'] > 0 ) {
			$looking = $this->reconciling( $source_id );
			if ( null === $looking ) {
				return self::error( 'jobs_unreadable' );
			}
			$links['unseen'] = $looking ? 0 : $links['unseen'];
		}
		if ( in_array( $type, self::REMOTE, true ) ) {
			// As the last job found it: a listing asks no server anything.
			$answer    = null === $place ? null : Free_Library_Source_Composition::last_answer( $source_id );
			$reachable = null !== $place && ! in_array( $answer, array( 'missing', 'refused', 'locked', 'unreachable' ), true );
			$service   = null === $place ? null : ( $configuration['service'] ?? $type );
		} else {
			$allowlist = Free_Library_Source_Composition::allowlist( $this->roots_reader() );
			$reachable = null !== $place && 'ok' === ( $allowlist->resolve_directory( $place['alias'], $place['folder'] )['state'] ?? null );
			$answer    = $reachable ? 'ready' : 'unreachable';
			$service   = null;
		}
		return self::ok(
			array(
				'source' => array(
					'source_id' => $source_id,
					'label'     => $source['label'],
					'owner'     => self::owner_entry( $source_id ),
					'kind'      => $type,
					'place'     => $place,
					'enabled'   => $enabled,
					'reachable' => $reachable,
					'answer'    => $answer,
					'service'   => $service,
					'lookups'   => $this->looks_up( $source_id ),
					'activity'  => $activity,
					'last_scan' => $last_scan,
					'files'     => $counted['counts'],
					'proposals' => $proposed['counts'],
					'links'     => $links,
					'import'    => null,
					'upload'    => $this->upload_entry( $configuration ),
				) + $this->schedule_of( $source_id ),
			)
		);
	}

	/**
	 * What the entry of an uploaded folder says of its upload.
	 *
	 * @param array<string,mixed>|null $configuration Source configuration.
	 * @return array{open:bool,files:int,bytes:int,here:array{files:int,bytes:int}|null}|null Null for every other source;
	 *         `files` and `bytes` are what was announced, `here` what has come while it is open.
	 */
	private function upload_entry( ?array $configuration ): ?array {
		$folder = Free_Library_Uploaded_Folders::of( $configuration );
		$note   = null === $folder ? null : $this->uploaded_folders()->note( $folder );
		if ( null === $folder || null === $note ) {
			return null === $folder ? null : array(
				'open'  => false,
				'files' => 0,
				'bytes' => 0,
				'here'  => null,
			);
		}
		$here = $note['open'] ? $this->uploaded_folders()->files( $folder ) ?? array() : null;
		return array(
			'open'  => $note['open'],
			'files' => $note['files'],
			'bytes' => $note['bytes'],
			'here'  => null === $here ? null : array(
				'files' => count( $here ),
				'bytes' => array_sum( $here ),
			),
		);
	}

	/**
	 * Build the entry of an imported catalogue file. How far the import is, is the number of its proposals.
	 *
	 * @param array<string,mixed>      $source        Redacted source descriptor.
	 * @param array<string,mixed>|null $configuration Source configuration, or null when unreadable.
	 * @param bool                     $again         Whether this is the second look.
	 * @return array<string,mixed> `source`.
	 */
	private function import_entry( array $source, ?array $configuration, bool $again = false ): array {
		$source_id = (string) $source['source_id'];
		$proposed  = $this->proposal_counts( $source_id );
		if ( 'ok' !== $proposed['state'] ) {
			return $proposed;
		}
		$store = $this->import_store();
		$read  = null === $store ? null : $store->read_count( $source_id );
		if ( null === $read ) {
			return self::error( 'proposals_unreadable' );
		}
		$import   = null;
		$activity = self::doing( 'idle' );
		if ( null !== $configuration && Free_Library_Catalogue_Configuration_Handler::valid( $configuration ) ) {
			if ( $read < $configuration['records'] ) {
				$job_store = $this->job_store();
				$running   = null === $job_store ? null : self::has_job( $job_store, 'source_import', $source_id );
				if ( null === $running ) {
					return self::error( 'jobs_unreadable' );
				}
				// The last job may have ended between the two reads: only what is still missing then has stopped.
				$read = $running ? $read : $store->read_count( $source_id );
				if ( null === $read ) {
					return self::error( 'proposals_unreadable' );
				}
				if ( $running ) {
					$activity = self::doing( 'importing', $read );
				} elseif ( $read < $configuration['records'] ) {
					$activity = self::doing( 'failed', $read, 'import_stopped' );
				}
			}
			$import = array(
				'name'     => $configuration['name'],
				'format'   => $configuration['format'],
				'records'  => $configuration['records'],
				'read'     => $read,
				'left_out' => $configuration['left_out'],
			);
		}
		$accepted = (int) ( $proposed['counts']['accepted'] ?? 0 );
		$leaving  = (int) ( $proposed['counts']['withdrawing'] ?? 0 );
		if ( 'idle' === $activity['state'] && $accepted + $leaving > 0 ) {
			$activity = $this->activity( $source_id, true, array(), 0, false, $accepted, $leaving, 0 );
			if ( null === $activity ) {
				return self::error( 'jobs_unreadable' );
			}
			// Without a scan there is nothing that was never scanned: the drafts wait for their job.
			if ( 'never_scanned' === $activity['state'] ) {
				$activity = self::doing( 'failed', null, 'stalled' );
			}
			// As for a scanned source: only what is still so a second time has stalled.
			if ( 'stalled' === $activity['reason'] && ! $again ) {
				return $this->import_entry( $source, $configuration, true );
			}
		}
		return self::ok(
			array(
				'source' => array(
					'source_id' => $source_id,
					'label'     => $source['label'],
					'owner'     => self::owner_entry( $source_id ),
					'kind'      => self::CATALOGUE,
					'place'     => null,
					'enabled'   => true === ( $source['enabled'] ?? null ),
					'reachable' => true,
					'answer'    => null,
					'service'   => null,
					'lookups'   => null,
					'activity'  => $activity,
					'last_scan' => null,
					'files'     => array_fill_keys( array( 'waiting', 'analysed', 'unsupported', 'failed' ), 0 ),
					'proposals' => $proposed['counts'],
					'links'     => array_fill_keys( array( 'gone', 'changed', 'unseen' ), 0 ),
					'import'    => $import,
					'upload'    => null,
				) + $this->schedule_of( $source_id ),
			)
		);
	}

	/**
	 * Whether the rules list a source: one that is scanned, or an imported catalogue file.
	 *
	 * @param array<string,mixed> $source Source descriptor.
	 */
	private static function listed( array $source ): bool {
		return in_array( $source['source_type'] ?? null, array_merge( self::TYPES, array( self::CATALOGUE ) ), true );
	}

	/**
	 * The owner of a source as an entry gives it, or null when it is everybody's.
	 *
	 * @param string $source_uuid Source UUID.
	 * @return array{id:int,name:string}|null
	 */
	private static function owner_entry( string $source_uuid ): ?array {
		$owner = Free_Library_Source_Owners::of( $source_uuid );
		if ( $owner < 1 ) {
			return null;
		}
		$user = get_userdata( $owner );
		return array(
			'id'   => $owner,
			'name' => $user ? (string) ( $user->display_name ?? '' ) : '',
		);
	}

	/** The import rules, with the ports of these rules. */
	private function catalogue_imports(): Free_Library_Catalogue_Import_Service {
		if ( ! class_exists( 'Free_Library_Catalogue_Import_Service', false ) ) {
			require_once __DIR__ . '/class-free-library-catalogue-import-service.php';
		}
		return new Free_Library_Catalogue_Import_Service( $this->ports );
	}

	/** Resolve the import store port. */
	private function import_store(): ?object {
		$this->ports['import_store'] ??= Free_Library_Source_Composition::import_store();
		return $this->ports['import_store'];
	}

	/**
	 * Whether a source looks up missing details, or null when that cannot be read.
	 *
	 * @param string $source_id Source UUID.
	 */
	private function looks_up( string $source_id ): ?bool {
		$store = $this->lookup_store();
		return null === $store ? null : ( $store->source( $source_id )['lookups'] ?? null );
	}

	/**
	 * Say whether a source looks up missing details by DOI and ISBN.
	 *
	 * Turning it on reads nothing again: the works that are waiting are looked up
	 * in the background. Turning it off stops the requests.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @param bool   $on        Wanted state.
	 * @return array<string,mixed>
	 */
	public function set_lookups( int $actor, string $source_id, bool $on ): array {
		if ( $actor < 1 || ! self::valid_uuid( $source_id ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor ) ) {
			return self::error( 'forbidden' );
		}
		$read = $this->read_live( $source_id );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		if ( ! in_array( $read['source']['source_type'] ?? null, self::TYPES, true ) ) {
			return self::error( 'unsupported_type' );
		}
		$store = $this->lookup_store();
		if ( null === $store || ! $store->set_lookups( $source_id, $on ) ) {
			return self::error( 'update_failed', array( 'reason' => 'lookup_store' ) );
		}
		// A scan in progress ends in a matching run, which starts the lookups itself.
		$open = $on && true === $read['source']['enabled'] ? $this->scan_store() : null;
		$open = null === $open ? null : self::open_sessions( $open, $source_id );
		if ( null === $open || 'ok' !== $open['state'] || array() !== $open['sessions'] ) {
			return self::ok();
		}
		$history   = $this->history( $source_id, self::HISTORY_LIMIT );
		$completed = 'ok' === $history['state'] ? self::last_completed( $history['sessions'] ) : null;
		$job_store = $this->job_store();
		if ( null === $completed || null === $job_store ) {
			return self::ok();
		}
		require_once dirname( __DIR__ ) . '/core/class-free-library-source-enrichment-job-handler.php';
		$command = Free_Library_Source_Enrichment_Job_Handler::build_command( $source_id, (int) ( $read['source']['configuration_generation'] ?? 0 ), $completed['scan_ref'], 'run_' . bin2hex( random_bytes( 16 ) ) );
		if ( null !== $command ) {
			try {
				$job_store->enqueue( $command );
			} catch ( Throwable $exception ) {
				// The next scan starts the lookups.
				return self::ok();
			}
			$this->wake_runner();
		}
		return self::ok();
	}

	/**
	 * Say how often a source is scanned by itself. The recurring event is the
	 * setting: off means that there is none. A paused source keeps it.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @param string $every     off, daily or weekly.
	 * @return array<string,mixed>
	 */
	public function set_schedule( int $actor, string $source_id, string $every ): array {
		if ( $actor < 1 || ! self::valid_uuid( $source_id ) || ! in_array( $every, array( 'off', 'daily', 'weekly' ), true ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor ) ) {
			return self::error( 'forbidden' );
		}
		// Under the lock, or two requests at once could leave two events, or one be set for a source that is being removed.
		return $this->locked(
			function () use ( $source_id, $every ): array {
				$read = $this->read_live( $source_id );
				if ( 'ok' !== $read['state'] ) {
					return $read;
				}
				if ( ! in_array( $read['source']['source_type'] ?? null, self::TYPES, true ) || ( 'off' !== $every && null !== Free_Library_Uploaded_Folders::of( $read['configuration'] ) ) ) {
					return self::error( 'unsupported_type' );
				}
				$args = array( $source_id );
				if ( 'off' !== $every && wp_get_schedule( self::SCAN_HOOK, $args ) === $every ) {
					return self::ok();
				}
				$old  = wp_get_scheduled_event( self::SCAN_HOOK, $args );
				$done = false !== wp_clear_scheduled_hook( self::SCAN_HOOK, $args );
				if ( $done && 'off' !== $every ) {
					// The first run is one interval away, and up to an hour more so that sources do not start together.
					$first = (int) call_user_func( $this->ports['clock'] ?? 'time' )
						+ ( 'daily' === $every ? DAY_IN_SECONDS : WEEK_IN_SECONDS )
						+ hexdec( substr( hash( 'sha256', $source_id ), 0, 6 ) ) % 60 * MINUTE_IN_SECONDS;
					$done  = true === wp_schedule_event( $first, $every, self::SCAN_HOOK, $args );
					if ( ! $done && is_object( $old ) && $old->schedule ) {
						// The change failed, so what was set before stands.
						wp_schedule_event( $old->timestamp, $old->schedule, self::SCAN_HOOK, $args );
					}
				}
				return $done ? self::ok() : self::error( 'update_failed', array( 'reason' => 'cron' ) );
			}
		);
	}

	/**
	 * Run a timed scan: what "Scan now" does, with nobody there to ask. It is
	 * quiet, since nobody reads the answer.
	 *
	 * @param string $source_id Source UUID, as the event carries it.
	 */
	public function scan_on_schedule( string $source_id ): void {
		// Without the tables nothing is known about the source: keep its event.
		if ( 'ready' !== $this->setup()['setup'] ) {
			return;
		}
		$read = self::valid_uuid( $source_id ) ? $this->read_source( $source_id ) : self::error( 'not_found' );
		if ( 'ok' !== $read['state'] ) {
			// Only a source that is not there loses its event; one that cannot be read just now keeps it.
			if ( 'not_found' === $read['code'] ) {
				wp_clear_scheduled_hook( self::SCAN_HOOK, array( $source_id ) );
			}
			return;
		}
		// The scan store wants an account, so the scan is its creator's. A paused source is refused there.
		$this->start_scan( (int) ( $read['created_by'] ?? 0 ), $source_id );
	}

	/**
	 * How often a source is scanned by itself, and when next. An event with
	 * another recurrence is not one of ours and reads as off.
	 *
	 * @param string $source_id Source UUID.
	 * @return array{every:string,next_scan:string|null}
	 */
	private function schedule_of( string $source_id ): array {
		$every = wp_get_schedule( self::SCAN_HOOK, array( $source_id ) );
		$next  = in_array( $every, array( 'daily', 'weekly' ), true ) ? wp_next_scheduled( self::SCAN_HOOK, array( $source_id ) ) : false;
		return false === $next ? array(
			'every'     => 'off',
			'next_scan' => null,
		) : array(
			'every'     => (string) $every,
			'next_scan' => gmdate( 'Y-m-d\TH:i:s\Z', $next ),
		);
	}

	/**
	 * Say what a source is doing now.
	 *
	 * @param string                         $source_id Source UUID.
	 * @param bool                           $enabled   Whether the source is enabled.
	 * @param array<int,array<string,mixed>> $sessions  Latest sessions, newest first.
	 * @param int                            $waiting   Files waiting for analysis.
	 * @param bool                           $ungrouped Whether folders wait for grouping.
	 * @param int                            $accepted  Accepted works without a draft yet.
	 * @param int                            $leaving   Works still to be taken back.
	 * @param int                            $unseen    Files the newest completed scan did not see.
	 * @return array{state:string,found:int|null,reason:string|null}|null Null when the jobs cannot be read.
	 */
	private function activity( string $source_id, bool $enabled, array $sessions, int $waiting, bool $ungrouped, int $accepted, int $leaving, int $unseen ): ?array {
		$open = array();
		foreach ( $sessions as $session ) {
			if ( 'active' === $session['lifecycle_state'] ) {
				array_unshift( $open, $session );
			} elseif ( 'prepared' === $session['lifecycle_state'] ) {
				$open[] = $session;
			}
		}
		if ( array() !== $open || $waiting > 0 || $ungrouped || $unseen > 0 ) {
			$job_store = $this->job_store();
			if ( null === $job_store ) {
				return null;
			}
			$discovering = self::has_job( $job_store, 'source_discovery', $source_id );
			if ( null === $discovering ) {
				return null;
			}
			if ( array() !== $open && $discovering ) {
				return self::doing( 'scanning', (int) $open[0]['counts']['observed_count'] );
			}
			if ( array() === $open ) {
				$analysing = $discovering ? true : self::has_job( $job_store, 'source_analysis', $source_id );
				if ( null === $analysing ) {
					return null;
				}
				if ( $analysing ) {
					return self::doing( 'analysing' );
				}
				$grouping = self::has_job( $job_store, 'source_reconciliation', $source_id );
				// Reconciliation and matching are both grouping to the person waiting.
				$grouping = false === $grouping ? self::has_job( $job_store, 'source_matching', $source_id ) : $grouping;
				if ( null === $grouping ) {
					return null;
				}
				if ( $grouping ) {
					return self::doing( 'grouping' );
				}
			}
		} elseif ( array() !== $sessions ) {
			// Files are marked before their links, so nothing may be left to count while reconciliation still works.
			$job_store   = $this->job_store();
			$reconciling = null === $job_store ? null : self::has_job( $job_store, 'source_reconciliation', $source_id );
			if ( null === $reconciling ) {
				return null;
			}
			if ( $reconciling ) {
				return self::doing( 'grouping' );
			}
		}
		if ( $accepted + $leaving > 0 ) {
			$job_store = $this->job_store();
			$creating  = null === $job_store ? null : self::has_job( $job_store, 'source_apply', $source_id );
			if ( null === $creating ) {
				return null;
			}
			if ( $creating ) {
				return $accepted > 0 ? self::doing( 'creating', $accepted ) : self::doing( 'taking_back', $leaving );
			}
		}
		if ( array() === $sessions ) {
			return self::doing( 'never_scanned' );
		}
		if ( $enabled && array() === $open && 'failed' === $sessions[0]['lifecycle_state'] ) {
			return self::doing( 'failed', null, 'scan_stopped' );
		}
		// Pausing ends scans and leaves files waiting, but not the works that were accepted.
		if ( $accepted + $leaving > 0 || ( $enabled && ( array() !== $open || $waiting > 0 ) ) ) {
			return self::doing( 'failed', null, 'stalled' );
		}
		return self::doing( 'idle' );
	}

	/**
	 * One activity, always with the same keys.
	 *
	 * @param string      $state  What the source is doing.
	 * @param int|null    $found  Files found so far, while scanning.
	 * @param string|null $reason Fixed reason, when failed.
	 * @return array{state:string,found:int|null,reason:string|null}
	 */
	private static function doing( string $state, ?int $found = null, ?string $reason = null ): array {
		return array(
			'state'  => $state,
			'found'  => $found,
			'reason' => $reason,
		);
	}

	/**
	 * Change whether a source may be read.
	 *
	 * @param int    $actor     Acting user.
	 * @param string $source_id Source UUID.
	 * @param bool   $enabled   Wanted flag.
	 * @return array<string,mixed>
	 */
	private function set_enabled( int $actor, string $source_id, bool $enabled ): array {
		if ( $actor < 1 || ! self::valid_uuid( $source_id ) ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor ) ) {
			return self::error( 'forbidden' );
		}
		$read = $this->read_live( $source_id );
		if ( 'ok' !== $read['state'] ) {
			return $read;
		}
		if ( ! in_array( $read['source']['source_type'] ?? null, self::TYPES, true ) ) {
			return self::error( 'unsupported_type' );
		}
		if ( $enabled === $read['source']['enabled'] ) {
			return self::ok();
		}
		try {
			$result = $this->source_registry()->update(
				array(
					'schema_version'       => 1,
					'actor'                => $actor,
					'source_id'            => $source_id,
					'expected_revision'    => $read['revision'],
					'label'                => $read['source']['label'],
					'enabled'              => $enabled,
					'configuration_change' => array( 'action' => 'preserve' ),
					'credential_change'    => array( 'action' => 'preserve' ),
				)
			);
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || ! in_array( $result['state'] ?? null, array( 'ok', 'unchanged' ), true ) ) {
			return self::error( 'update_failed', array( 'reason' => self::reason( $result ) ) );
		}
		// Pausing does not stop drafts from being made.
		$this->requeue_apply( $source_id );
		return self::ok();
	}

	/**
	 * Whether an account may own a source: it may add books of its own.
	 *
	 * @param int $owner Account.
	 */
	private function may_own( int $owner ): bool {
		return get_userdata( $owner ) && Free_Library_Source_Owners::may_own( $owner );
	}

	/**
	 * Give a source an owner, or take its owner away, while no add or scan can run.
	 *
	 * @param int    $actor     Administrator.
	 * @param string $source_id Source UUID.
	 * @param int    $owner     Account, or 0 for everybody's.
	 * @return array<string,mixed>
	 */
	public function set_owner( int $actor, string $source_id, int $owner ): array {
		if ( $actor < 1 || ! self::valid_uuid( $source_id ) || $owner < 0 ) {
			return self::error( 'invalid_request' );
		}
		if ( ! $this->may( $actor, true ) ) {
			return self::error( 'forbidden' );
		}
		return $this->locked(
			function () use ( $source_id, $owner ): array {
				$read = $this->read_live( $source_id );
				if ( 'ok' !== $read['state'] ) {
					return $read;
				}
				if ( $owner > 0 && ! $this->may_own( $owner ) ) {
					return self::error( 'owner' );
				}
				$current = Free_Library_Source_Owners::of( $source_id );
				if ( $current === $owner ) {
					return self::ok();
				}
				$store = $this->removal_store();
				$has   = null === $store || ! method_exists( $store, 'has_work' ) ? null : $store->has_work( $source_id );
				if ( null === $has ) {
					return self::error( 'sources_unreadable' );
				}
				if ( $has && ( $current < 1 || get_userdata( $current ) ) ) {
					return self::error( 'owner_fixed' );
				}
				if ( ! Free_Library_Source_Owners::set( $source_id, $owner ) ) {
					return self::error( 'update_failed', array( 'reason' => 'owner' ) );
				}
				return self::ok();
			}
		);
	}

	/**
	 * Whether an account may change sources.
	 *
	 * @param int  $actor         Acting user.
	 * @param bool $administrator Whether the change reaches into the server and needs an administrator.
	 */
	private function may( int $actor, bool $administrator = false ): bool {
		if ( $actor < 1 ) {
			return false;
		}
		if ( isset( $this->ports['may'] ) ) {
			return true === call_user_func( $this->ports['may'], $actor, $administrator );
		}
		return free_library_user_can_manage_sources( $actor ) && ( ! $administrator || user_can( $actor, 'manage_options' ) );
	}

	/**
	 * Run one check-then-write under the sources lock of this site.
	 *
	 * @param callable $work Work to run; it returns a result envelope.
	 * @return array<string,mixed>
	 */
	private function locked( callable $work ): array {
		$release = call_user_func( $this->ports['lock'] ?? array( self::class, 'database_lock' ) );
		if ( ! is_callable( $release ) ) {
			return self::error( 'busy' );
		}
		try {
			return $work();
		} finally {
			call_user_func( $release );
		}
	}

	/**
	 * Take the named database lock of this site. Importing a catalogue file takes it too.
	 *
	 * @return callable|null Releases the lock; null when it was not obtained.
	 */
	public static function database_lock(): ?callable {
		global $wpdb;
		if ( ! is_object( $wpdb ) || ! method_exists( $wpdb, 'get_var' ) || ! method_exists( $wpdb, 'prepare' ) ) {
			return null;
		}
		// GET_LOCK names are server-wide: database, prefix and blog scope this one.
		$name = 'free_library_sources_' . substr( hash( 'sha256', ( defined( 'DB_NAME' ) ? (string) DB_NAME : '' ) . '|' . ( get_object_vars( $wpdb )['prefix'] ?? '' ) . '|' . ( function_exists( 'get_current_blog_id' ) ? (string) get_current_blog_id() : '0' ) ), 0, 24 );
		try {
			$locked = $wpdb->get_var( $wpdb->prepare( 'SELECT GET_LOCK(%s, %d)', $name, self::LOCK_SECONDS ) );
		} catch ( Throwable $exception ) {
			return null;
		}
		if ( '1' !== (string) $locked ) {
			return null;
		}
		return static function () use ( $wpdb, $name ): void {
			try {
				$wpdb->get_var( $wpdb->prepare( 'SELECT RELEASE_LOCK(%s)', $name ) );
			} catch ( Throwable $exception ) {
				// MySQL releases named locks with the connection.
				return;
			}
		};
	}

	/**
	 * Read the registered folders of one type of source.
	 *
	 * @param string $type Source type.
	 * @return array{sources:list<array{source_id:string,label:string,configuration:array<string,mixed>}>,complete:bool}
	 *         Incomplete when a source could not be read or the list may leave some out.
	 */
	private function registered_folders( string $type ): array {
		$sources  = array();
		$complete = false;
		try {
			$registry = $this->source_registry();
			$listed   = $registry->list_sources( array( 'schema_version' => 1 ) );
			if ( 'ok' === $listed['state'] ) {
				$complete = true;
				foreach ( $listed['sources'] as $source ) {
					if ( $type !== $source['source_type'] ) {
						continue;
					}
					$read = $registry->read_configuration(
						array(
							'schema_version' => 1,
							'source_id'      => $source['source_id'],
						)
					);
					if ( 'ok' !== $read['state'] ) {
						$complete = false;
						break;
					}
					$sources[] = array(
						'source_id'     => (string) $source['source_id'],
						'label'         => (string) ( $source['label'] ?? '' ),
						'configuration' => $read['configuration'],
					);
				}
				// A full list may leave sources out, and those could overlap too.
				require_once dirname( __DIR__ ) . '/core/class-free-library-source-registry.php';
				if ( count( $listed['sources'] ) >= Free_Library_Source_Registry::MAX_LIST_SOURCES ) {
					$complete = false;
				}
			}
		} catch ( Throwable $exception ) {
			$complete = false;
		}
		return array(
			'sources'  => $sources,
			'complete' => $complete,
		);
	}

	/**
	 * Read the registry's source list.
	 *
	 * @param object $registry Source registry port.
	 * @return array<string,mixed> `sources`.
	 */
	private static function list_registry( object $registry ): array {
		try {
			$result = $registry->list_sources( array( 'schema_version' => 1 ) );
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['sources'] ?? null ) ) {
			return self::error( 'list_unreadable', array( 'reason' => self::reason( $result ) ) );
		}
		return self::ok( array( 'sources' => $result['sources'] ) );
	}

	/**
	 * Read one source with its configuration.
	 *
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `source`, `configuration`, `revision` and `created_by`.
	 */
	private function read_source( string $source_id ): array {
		try {
			$result = $this->source_registry()->read_configuration(
				array(
					'schema_version' => 1,
					'source_id'      => $source_id,
				)
			);
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['source'] ?? null ) || ! is_array( $result['configuration'] ?? null ) ) {
			$reason = self::reason( $result );
			return self::error( 'source_not_found' === $reason ? 'not_found' : 'source_unreadable', array( 'reason' => $reason ) );
		}
		return self::ok(
			array(
				'source'        => $result['source'],
				'configuration' => $result['configuration'],
				'revision'      => $result['revision'] ?? null,
				'created_by'    => $result['created_by'] ?? null,
			)
		);
	}

	/**
	 * Where a source reads, as a screen may show it.
	 *
	 * @param string              $type          Source type.
	 * @param array<string,mixed> $configuration Source configuration.
	 * @return array{alias:string,folder:string|null}|array{server:string,account:string,folder:string|null}|array{server:string,bucket:string,folder:string|null}|null Null when it is invalid.
	 */
	private static function place( string $type, array $configuration ): ?array {
		if ( 's3' === $type ) {
			return Free_Library_S3_Configuration_Handler::valid( $configuration ) ? array(
				'server' => Free_Library_S3_Configuration_Handler::server( $configuration ),
				'bucket' => $configuration['bucket'],
				'folder' => $configuration['folder'] ?? null,
			) : null;
		}
		if ( 'gdrive' === $type ) {
			return Free_Library_Drive_Configuration_Handler::valid( $configuration ) ? array(
				'server'  => Free_Library_Drive_Configuration_Handler::SERVER,
				'account' => $configuration['account'],
				'folder'  => $configuration['folder'],
			) : null;
		}
		if ( 'webdav' === $type ) {
			return Free_Library_WebDAV_Configuration_Handler::valid( $configuration ) ? array(
				'server'  => Free_Library_WebDAV_Configuration_Handler::server( $configuration ),
				'account' => $configuration['login'],
				'folder'  => $configuration['folder'] ?? null,
			) : null;
		}
		$keys = array_keys( $configuration );
		sort( $keys, SORT_STRING );
		$alias = $configuration['mount_alias'] ?? null;
		if ( ( array( 'mount_alias' ) !== $keys && array( 'folder', 'mount_alias' ) !== $keys ) || ! Free_Library_Source_Roots_Reader::valid_alias( $alias ) ) {
			return null;
		}
		$folder = $configuration['folder'] ?? null;
		if ( 2 === count( $keys ) && ! Free_Library_Local_Mount_Allowlist::valid_locator( $folder ) ) {
			return null;
		}
		return array(
			'alias'  => (string) $alias,
			'folder' => $folder,
		);
	}

	/**
	 * Read the latest sessions of one source.
	 *
	 * @param string $source_id Source UUID.
	 * @param int    $limit     Most sessions.
	 * @return array<string,mixed> `sessions`, newest first.
	 */
	private function history( string $source_id, int $limit = self::STATUS_LIMIT ): array {
		$scan_store = $this->scan_store();
		if ( null === $scan_store ) {
			return self::error( 'scan_store_unavailable' );
		}
		try {
			$result = $scan_store->source_sessions(
				array(
					'schema_version' => 1,
					'source_uuid'    => $source_id,
					'limit'          => $limit,
				)
			);
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['sessions'] ?? null ) ) {
			return self::error( 'status_unreadable', array( 'reason' => self::reason( $result ) ) );
		}
		return self::ok( array( 'sessions' => $result['sessions'] ) );
	}

	/**
	 * Count the files of one source by analysis state.
	 *
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `counts`.
	 */
	private function analysis_counts( string $source_id ): array {
		$analysis_store = $this->analysis_store();
		if ( null === $analysis_store ) {
			return self::error( 'analysis_store_unavailable' );
		}
		try {
			$result = $analysis_store->counts(
				array(
					'schema_version' => 1,
					'source_uuid'    => $source_id,
				)
			);
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['counts'] ?? null ) ) {
			return self::error( 'analysis_unreadable', array( 'reason' => self::reason( $result ) ) );
		}
		return self::ok( array( 'counts' => $result['counts'] ) );
	}

	/**
	 * Count the proposals of one source and its folders still to be grouped.
	 *
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `counts`.
	 */
	private function proposal_counts( string $source_id ): array {
		$proposal_store = $this->proposal_store();
		if ( null === $proposal_store ) {
			return self::error( 'proposal_store_unavailable' );
		}
		try {
			$result = $proposal_store->counts(
				array(
					'schema_version' => 1,
					'source_uuid'    => $source_id,
				)
			);
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['counts'] ?? null ) ) {
			return self::error( 'proposals_unreadable', array( 'reason' => self::reason( $result ) ) );
		}
		return self::ok( array( 'counts' => $result['counts'] ) );
	}

	/**
	 * Count what one source has for a person to look at.
	 *
	 * @param string $source_id Source UUID.
	 * @return array<string,mixed> `links`: gone, changed and unseen.
	 */
	private function link_counts( string $source_id ): array {
		$this->ports['reconciliation_store'] ??= Free_Library_Source_Composition::reconciliation_store();
		if ( null === $this->ports['reconciliation_store'] ) {
			return self::error( 'link_store_unavailable' );
		}
		try {
			$result = $this->ports['reconciliation_store']->summary( $source_id );
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['links'] ?? null ) ) {
			return self::error( 'links_unreadable', array( 'reason' => self::reason( $result ) ) );
		}
		return self::ok( array( 'links' => $result['links'] ) );
	}

	/**
	 * End every open session of one source.
	 *
	 * @param object $scan_store Scan store port.
	 * @param string $source_id  Source UUID.
	 * @param int    $actor      Acting user.
	 * @return array<string,mixed> `ended` scan references.
	 */
	private function end_open_sessions( object $scan_store, string $source_id, int $actor ): array {
		$ended = array();
		// A slice may move its session between the read and the write: read again.
		for ( $attempt = 0; $attempt <= self::CANCEL_ATTEMPTS; ++$attempt ) {
			$open = self::open_sessions( $scan_store, $source_id );
			if ( 'ok' !== $open['state'] ) {
				return $open;
			}
			if ( array() === $open['sessions'] ) {
				return self::ok( array( 'ended' => $ended ) );
			}
			if ( self::CANCEL_ATTEMPTS === $attempt ) {
				break;
			}
			foreach ( $open['sessions'] as $session ) {
				try {
					$failed = $scan_store->fail_session(
						array(
							'schema_version'              => 1,
							'scan_ref'                    => $session['scan_ref'],
							'expected_revision'           => $session['revision'],
							'expected_cursor_fingerprint' => $session['cursor_fingerprint'],
							'actor'                       => $actor,
						)
					);
				} catch ( Throwable $exception ) {
					$failed = null;
				}
				if ( is_array( $failed ) && 'ok' === ( $failed['state'] ?? null ) ) {
					$ended[] = $session['scan_ref'];
				}
			}
		}
		return self::error( 'still_scanning' );
	}

	/**
	 * Read the source's open sessions, oldest first.
	 *
	 * @param object $scan_store Scan store port.
	 * @param string $source_id  Source UUID.
	 * @return array<string,mixed> `sessions`.
	 */
	private static function open_sessions( object $scan_store, string $source_id ): array {
		try {
			$result = $scan_store->open_sessions(
				array(
					'schema_version' => 1,
					'source_uuid'    => $source_id,
					'limit'          => self::OPEN_LIMIT,
				)
			);
		} catch ( Throwable $exception ) {
			$result = null;
		}
		if ( ! is_array( $result ) || 'ok' !== ( $result['state'] ?? null ) || ! is_array( $result['sessions'] ?? null ) ) {
			return self::error( 'open_scans_unreadable', array( 'reason' => self::reason( $result ) ) );
		}
		return self::ok( array( 'sessions' => $result['sessions'] ) );
	}

	/**
	 * Check whether a background job of one kind will go on with a source.
	 *
	 * @param object $job_store Durable job store port.
	 * @param string $kind      Job kind.
	 * @param string $source_id Source UUID.
	 * @return bool|null Null when the jobs cannot be read.
	 */
	private static function has_job( object $job_store, string $kind, string $source_id ): ?bool {
		try {
			$pending = $job_store->earliest_pending(
				array(
					'schema_version' => 1,
					'kinds'          => array( $kind ),
					'source_id'      => $source_id,
				)
			);
		} catch ( Throwable $exception ) {
			return null;
		}
		return is_array( $pending ) && 'ok' === ( $pending['state'] ?? null ) ? null !== $pending['available_at'] : null;
	}

	/**
	 * Wake the durable job runner. A queued slice stays available without it.
	 *
	 * @return void
	 */
	private function wake_runner(): void {
		try {
			if ( isset( $this->ports['wake'] ) ) {
				call_user_func( $this->ports['wake'] );
				return;
			}
			require_once dirname( __DIR__ ) . '/core/class-free-library-durable-job-runner.php';
			Free_Library_Durable_Job_Runner::wake();
		} catch ( Throwable $exception ) {
			// The queued slice remains available to the CLI worker.
			return;
		}
	}

	/**
	 * Check one server folder now: the stored readiness is never refreshed.
	 *
	 * @param object                             $registry  Source registry port.
	 * @param Free_Library_Local_Mount_Allowlist $allowlist Allowlist of accepted roots.
	 * @param array<string,mixed>                $source    Redacted source descriptor.
	 * @return array{state:string|null,reason_code:string|null}
	 */
	private static function live_readiness( object $registry, Free_Library_Local_Mount_Allowlist $allowlist, array $source ): array {
		try {
			$result        = $registry->read_configuration(
				array(
					'schema_version' => 1,
					'source_id'      => $source['source_id'],
				)
			);
			$configuration = $result['configuration'];
			$mount         = new Free_Library_Local_Mount_Source( $source['source_id'], $source['label'], $source['enabled'], $source['configuration_generation'], $configuration['mount_alias'], $allowlist, null, array(), $configuration['folder'] ?? null );
			$readiness     = $mount->readiness();
		} catch ( Throwable $exception ) {
			return array(
				'state'       => 'unavailable',
				'reason_code' => 'not_ready',
			);
		}
		return array(
			'state'       => $readiness['state'],
			'reason_code' => $readiness['reason_code'],
		);
	}

	/**
	 * Say why a root alias cannot be used.
	 *
	 * @param Free_Library_Source_Roots_Reader $reader Roots reader.
	 * @param string                           $alias  Root alias.
	 * @return array<string,mixed>|null Error envelope, or null when the root is accepted.
	 */
	private static function root_refusal( Free_Library_Source_Roots_Reader $reader, string $alias ): ?array {
		$accepted = $reader->roots_to_choose();
		if ( isset( $accepted[ $alias ] ) ) {
			return null;
		}
		foreach ( $reader->refused_roots() as $entry ) {
			if ( $alias === $entry['alias'] ) {
				return self::error( 'root_refused', array( 'reason' => $entry['reason'] ) );
			}
		}
		return self::error( array() === $accepted ? 'roots_not_configured' : 'root_unknown' );
	}

	/**
	 * Names of everything in a folder.
	 *
	 * @param string $path Resolved folder.
	 * @return list<string>|null Null when it cannot be listed.
	 */
	private static function entry_names( string $path ): ?array {
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A folder that goes away must not put its path in a warning.
		$names = @scandir( $path, SCANDIR_SORT_NONE );
		return false === $names ? null : array_values( array_diff( $names, array( '.', '..' ) ) );
	}

	/**
	 * Resolve one entry of a folder when it is a subfolder that may be shown.
	 *
	 * @param Free_Library_Local_Mount_Allowlist $allowlist Allowlist of accepted roots.
	 * @param string                             $alias     Root alias.
	 * @param string|null                        $folder    Parent locator.
	 * @param string                             $path      Resolved parent.
	 * @param string                             $name      Entry name.
	 * @return string|null Resolved subfolder, or null.
	 */
	private static function subfolder( Free_Library_Local_Mount_Allowlist $allowlist, string $alias, ?string $folder, string $path, string $name ): ?string {
		$locator = null === $folder ? $name : $folder . '/' . $name;
		// The first test spares the allowlist walk for every file.
		if ( ! is_dir( $path . '/' . $name ) || ! Free_Library_Local_Mount_Allowlist::valid_locator( $locator ) ) {
			return null;
		}
		$resolved = $allowlist->resolve_directory( $alias, $locator );
		return 'ok' === ( $resolved['state'] ?? null ) ? $resolved['path'] : null;
	}

	/**
	 * Whether a folder has a subfolder. A very large folder without one among
	 * the first entries is assumed to have one, so it can still be opened.
	 *
	 * @param Free_Library_Local_Mount_Allowlist $allowlist Allowlist of accepted roots.
	 * @param string                             $alias     Root alias.
	 * @param string                             $folder    Folder locator.
	 * @param string                             $path      Resolved folder.
	 */
	private static function has_subfolder( Free_Library_Local_Mount_Allowlist $allowlist, string $alias, string $folder, string $path ): bool {
		$names = self::entry_names( $path ) ?? array();
		foreach ( array_slice( $names, 0, self::CHILD_PROBE_LIMIT ) as $name ) {
			if ( null !== self::subfolder( $allowlist, $alias, $folder, $path, $name ) ) {
				return true;
			}
		}
		return count( $names ) > self::CHILD_PROBE_LIMIT;
	}

	/**
	 * Why a folder cannot be chosen as a source.
	 *
	 * @param Free_Library_Local_Mount_Allowlist                               $allowlist Allowlist of accepted roots.
	 * @param string                                                           $alias     Root alias.
	 * @param string|null                                                      $folder    Folder locator, or null for the root.
	 * @param array<int,array{label:string,configuration:array<string,mixed>}> $sources Registered folders.
	 * @return array{reason:string,label:string|null}|null
	 */
	private static function blocked( Free_Library_Local_Mount_Allowlist $allowlist, string $alias, ?string $folder, array $sources ): ?array {
		if ( $allowlist->in_nextcloud_data_directory( $alias, $folder ) ) {
			return array(
				'reason' => 'nextcloud_data',
				'label'  => null,
			);
		}
		$configuration = null === $folder ? array( 'mount_alias' => $alias ) : array(
			'mount_alias' => $alias,
			'folder'      => $folder,
		);
		foreach ( $sources as $source ) {
			$relation = $allowlist->folder_relation( $configuration, $source['configuration'] );
			if ( null !== $relation ) {
				return array(
					'reason' => self::BLOCKED[ $relation ],
					'label'  => $source['label'],
				);
			}
		}
		return null;
	}

	/**
	 * Why a folder of another server or of a bucket cannot be chosen.
	 *
	 * @param string                                                           $type          `webdav` or `s3`.
	 * @param array<string,mixed>                                              $configuration Configuration the folder would have.
	 * @param array<int,array{label:string,configuration:array<string,mixed>}> $sources       Registered folders of that type.
	 * @return array{reason:string,label:string}|null
	 */
	private static function taken( string $type, array $configuration, array $sources ): ?array {
		$handler = self::handler( $type );
		foreach ( $sources as $source ) {
			$relation = $handler::folder_relation( $configuration, $source['configuration'] );
			if ( null !== $relation ) {
				return array(
					'reason' => self::BLOCKED[ $relation ],
					'label'  => $source['label'],
				);
			}
		}
		return null;
	}

	/**
	 * Whether the Library keeps its own uploads in a folder, below it or above it.
	 *
	 * @param string              $type          Type of the source.
	 * @param array<string,mixed> $configuration Configuration the folder would have.
	 * @return array{reason:string,label:string}|null
	 */
	private function with_uploads( string $type, array $configuration ): ?array {
		if ( ! isset( $this->ports['storage'] ) ) {
			require_once __DIR__ . '/class-free-library-bucket-storage.php';
			$this->ports['storage'] = new Free_Library_Bucket_Storage();
		}
		$settings = $this->ports['storage']->public_settings();
		$place    = null === $settings ? null : Free_Library_Bucket_Storage::as_source( $settings );
		return null === $place || $type !== $place['type'] || null === self::handler( $type )::folder_relation( $configuration, $place['configuration'] ) ? null : array(
			'reason' => 'uploads',
			'label'  => '',
		);
	}

	/**
	 * The refusal that names the source in the way.
	 *
	 * @param array<string,mixed> $source Registered source.
	 * @return array<string,mixed>
	 */
	private static function overlap( array $source ): array {
		return self::error(
			'overlap',
			array(
				'source_id' => $source['source_id'],
				'label'     => $source['label'],
			)
		);
	}

	/**
	 * The type of the sources an account makes.
	 *
	 * @param array<string,mixed> $account Account of a connection.
	 */
	private static function account_type( array $account ): string {
		return in_array( $account['service'], array( 's3', 'gdrive' ), true ) ? $account['service'] : 'webdav';
	}

	/**
	 * The configuration rules of a type of source on another server.
	 *
	 * @param string $type `webdav`, `s3` or `gdrive`.
	 * @return class-string<Free_Library_WebDAV_Configuration_Handler>|class-string<Free_Library_S3_Configuration_Handler>|class-string<Free_Library_Drive_Configuration_Handler>
	 */
	private static function handler( string $type ): string {
		if ( 'gdrive' === $type ) {
			return Free_Library_Drive_Configuration_Handler::class;
		}
		return 's3' === $type ? Free_Library_S3_Configuration_Handler::class : Free_Library_WebDAV_Configuration_Handler::class;
	}

	/**
	 * What a source keeps as its credential. One in Google Drive has none: it uses the library's connection.
	 *
	 * @param string              $type    `webdav`, `s3` or `gdrive`.
	 * @param array<string,mixed> $account Account of a connection.
	 * @return array{secret_kind:string,plaintext:string}|null
	 */
	private static function credential( string $type, array $account ): ?array {
		if ( 'gdrive' === $type ) {
			return null;
		}
		return 's3' === $type ? array(
			'secret_kind' => Free_Library_S3_Configuration_Handler::SECRET_KIND,
			'plaintext'   => $account['access_key'] . ':' . $account['secret'],
		) : array(
			'secret_kind' => Free_Library_WebDAV_Configuration_Handler::SECRET_KIND,
			'plaintext'   => $account['password'],
		);
	}

	/**
	 * The configuration of a source on a folder of an account.
	 *
	 * @param array<string,mixed> $account Account of a connection.
	 * @param string|null         $folder  Folder, or null for the root.
	 * @return array<string,mixed>
	 */
	private static function remote_configuration( array $account, ?string $folder ): array {
		$keys          = array(
			's3'     => array( 'endpoint', 'region', 'bucket', 'addressing' ),
			'gdrive' => array( 'account', 'root' ),
		);
		$configuration = array_intersect_key( $account, array_flip( $keys[ $account['service'] ] ?? array( 'root', 'login', 'service' ) ) );
		return null === $folder ? $configuration : $configuration + array( 'folder' => $folder );
	}

	/**
	 * The folder above one, or null when that is the root.
	 *
	 * @param string|null $folder Folder locator.
	 */
	private static function parent_folder( ?string $folder ): ?string {
		$slash = null === $folder ? false : strrpos( $folder, '/' );
		return false === $slash ? null : substr( (string) $folder, 0, $slash );
	}

	/**
	 * Build the error for a folder the allowlist did not resolve.
	 *
	 * @param array<string,mixed> $resolved Allowlist result.
	 * @return array<string,mixed>
	 */
	private static function unresolved( array $resolved ): array {
		return self::error( 'folder_unresolved', array( 'reason' => is_string( $resolved['reason_code'] ?? null ) ? $resolved['reason_code'] : 'not_ready' ) );
	}

	/**
	 * Read the finite reason of a port result.
	 *
	 * @param mixed $result Port result.
	 */
	private static function reason( $result ): string {
		return is_array( $result ) && is_string( $result['reason_code'] ?? null ) ? $result['reason_code'] : 'unavailable';
	}

	/**
	 * Build a success envelope.
	 *
	 * @param array<string,mixed> $fields Result fields.
	 * @return array<string,mixed>
	 */
	private static function ok( array $fields = array() ): array {
		return array( 'state' => 'ok' ) + $fields;
	}

	/**
	 * Build an error envelope.
	 *
	 * @param string              $code   Fixed code.
	 * @param array<string,mixed> $fields Further fields.
	 * @return array<string,mixed>
	 */
	private static function error( string $code, array $fields = array() ): array {
		return array(
			'state' => 'error',
			'code'  => $code,
		) + $fields;
	}

	/**
	 * Validate a lowercase source UUID.
	 *
	 * @param string $value Candidate.
	 */
	private static function valid_uuid( string $value ): bool {
		return 1 === preg_match( '/^[0-9a-f]{8}-[0-9a-f]{4}-[1-5][0-9a-f]{3}-[89ab][0-9a-f]{3}-[0-9a-f]{12}$/D', $value );
	}

	/** Resolve the roots reader port. */
	private function roots_reader(): Free_Library_Source_Roots_Reader {
		$this->ports['roots_reader'] ??= Free_Library_Source_Composition::roots_reader();
		return $this->ports['roots_reader'];
	}

	/** Resolve the connections port. */
	private function connections(): Free_Library_Source_Connections {
		if ( ! isset( $this->ports['connections'] ) ) {
			require_once __DIR__ . '/class-free-library-source-connections.php';
			$this->ports['connections'] = new Free_Library_Source_Connections();
		}
		return $this->ports['connections'];
	}

	/** Resolve the removal store port. */
	private function removal_store(): ?object {
		$this->ports['removal_store'] ??= Free_Library_Source_Composition::removal_store();
		return $this->ports['removal_store'];
	}

	/** Resolve the port of the uploaded catalogue files. */
	private function uploads(): object {
		if ( ! isset( $this->ports['uploads'] ) ) {
			require_once __DIR__ . '/class-free-library-catalogue-uploads.php';
			$this->ports['uploads'] = new Free_Library_Catalogue_Uploads();
		}
		return $this->ports['uploads'];
	}

	/** Resolve the source registry port. */
	private function source_registry(): object {
		$this->ports['source_registry'] ??= Free_Library_Source_Composition::source_registry();
		return $this->ports['source_registry'];
	}

	/** Resolve the scan store port. */
	private function scan_store(): ?object {
		$this->ports['scan_store'] ??= Free_Library_Source_Composition::scan_store();
		return $this->ports['scan_store'];
	}

	/** Resolve the object analysis store port. */
	private function analysis_store(): ?object {
		$this->ports['analysis_store'] ??= Free_Library_Source_Composition::analysis_store();
		return $this->ports['analysis_store'];
	}

	/** Resolve the proposal store port. */
	private function proposal_store(): ?object {
		$this->ports['proposal_store'] ??= Free_Library_Source_Composition::proposal_store();
		return $this->ports['proposal_store'];
	}

	/** Resolve the lookup store port. */
	private function lookup_store(): ?object {
		$this->ports['lookup_store'] ??= Free_Library_Source_Composition::lookup_store();
		return $this->ports['lookup_store'];
	}

	/** Resolve the durable job store port. */
	private function job_store(): ?object {
		if ( ! isset( $this->ports['job_store'] ) ) {
			require_once dirname( __DIR__ ) . '/core/class-free-library-durable-job-runner-trigger.php';
			$this->ports['job_store'] = Free_Library_Durable_Job_Runner_Trigger::compose_store();
		}
		return $this->ports['job_store'];
	}

	/**
	 * Resolve one schema maintenance port.
	 *
	 * @param string $operation verify, preflight or apply.
	 */
	private function schema_port( string $operation ): callable {
		return $this->ports[ 'schema_' . $operation ] ?? array( 'Free_Library_Source_Boundary_Migration', 'verify' === $operation ? 'verify_for_worker' : $operation );
	}
}
