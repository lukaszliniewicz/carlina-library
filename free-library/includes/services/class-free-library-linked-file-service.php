<?php
/**
 * Versions whose file stays in its source.
 *
 * A `source_object` version stores the UUID of its source link. This service
 * finds the file through that link, in a folder on this server, in a bucket or on a WebDAV
 * server, decides whether it may be served and opens it. No answer carries a
 * path, a locator or a root alias.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Look at and open a linked file.
 */
final class Free_Library_Linked_File_Service {
	/** How long a content comparison is remembered. */
	const VERDICT_SECONDS = 86400;
	/** How long what another server said of a file is taken as true; every range is still conditional. */
	const LOOK_SECONDS = 300;
	/** The same where the file is missing or its content could not be compared. */
	const FAILED_LOOK_SECONDS = 20;
	/** How long a verified source schema is trusted while its marker does not move. */
	const SCHEMA_SECONDS = 300;

	/**
	 * Precomposed ports by name. A missing one is composed on first use.
	 *
	 * @var array<string,mixed>
	 */
	private $ports;

	/**
	 * Capture optional precomposed ports.
	 *
	 * Keys: link_store, source_registry, roots_reader (objects); item (callable
	 * from an item id to its `status` and `visibility`, or null); remote_client
	 * (callable like Free_Library_Source_Composition::remote_client() without
	 * the registry); source_files (callable from a source and its configuration
	 * to its Free_Library_Source_Files, or null); uploaded_folders (object).
	 *
	 * @param array<string,mixed> $ports Port overrides.
	 */
	public function __construct( array $ports = array() ) {
		$this->ports = $ports;
		$core        = dirname( __DIR__ ) . '/core/';
		foreach ( array(
			'Free_Library_Source_Canonical_JSON'       => 'class-free-library-source-canonical-json.php',
			'Free_Library_Local_Mount_Allowlist'       => 'class-free-library-local-mount-allowlist.php',
			'Free_Library_Local_Mount_Scan_Enumerator' => 'class-free-library-local-mount-scan-enumerator.php',
			'Free_Library_Source_File_Reader'          => 'class-free-library-source-file-reader.php',
			'Free_Library_Source_Link_Store'           => 'class-free-library-source-link-store.php',
			'Free_Library_Source_Composition'          => 'class-free-library-source-composition.php',
		) as $name => $file ) {
			if ( ! class_exists( $name, false ) ) {
				require_once $core . $file;
			}
		}
		require_once __DIR__ . '/class-free-library-open-handle.php';
	}

	/**
	 * Delete the original of a file that was copied into the Library, when it came with an uploaded folder and nothing
	 * reads it there any more. The files of every other source are never touched.
	 *
	 * @param array<string,mixed> $link Its link.
	 */
	public function let_go( array $link ): void {
		$read = $this->link_store()->read_location( array( 'link_uuid' => $link['link_uuid'] ) );
		if ( 'ok' !== $read['state'] || 'copied' !== $read['link']['link_mode'] ) {
			return;
		}
		$source = $this->source_registry()->read_configuration(
			array(
				'schema_version' => 1,
				'source_id'      => $read['source_uuid'],
			)
		);
		require_once __DIR__ . '/class-free-library-uploaded-folders.php';
		$folder = 'ok' === ( $source['state'] ?? null ) ? Free_Library_Uploaded_Folders::of( $source['configuration'] ) : null;
		if ( null === $folder || ! str_starts_with( $read['locator'], $folder . '/' ) || false !== $this->link_store()->reads_in_place( $read['link']['source_object_id'] ) ) {
			return;
		}
		( $this->ports['uploaded_folders'] ?? new Free_Library_Uploaded_Folders() )->let_go( $read['locator'] );
	}

	/**
	 * Say what a request for a version's file would be answered with.
	 *
	 * @param object $version Version row.
	 * @return array{state:'ok'|'changed'|'missing'|'unavailable',size:int|null,key:string,retry_after:int} `key` changes
	 *         whenever the served bytes may differ; `retry_after` is the wait a busy source asked for, else 0.
	 */
	public function inspect( object $version ): array {
		$found = $this->find( $version );
		return 'ok' === $found['state']
			? array(
				'state'       => 'ok',
				'size'        => $found['size'],
				'key'         => $found['key'],
				'retry_after' => 0,
			)
			: array(
				'state'       => $found['state'],
				'size'        => null,
				'key'         => '',
				'retry_after' => $found['retry_after'] ?? 0,
			);
	}

	/**
	 * Open a version's file for sending. The caller closes it.
	 *
	 * @param object $version Version row.
	 * @return array{state:'ok',file:Free_Library_Open_File,size:int,retry_after:int}|array{state:'changed'|'missing'|'unavailable',file:null,size:null,retry_after:int}
	 */
	public function open( object $version ): array {
		$found = $this->find( $version );
		if ( 'ok' === $found['state'] ) {
			$file = $found['open']();
			if ( null !== $file ) {
				return array(
					'state'       => 'ok',
					'file'        => $file,
					'size'        => $file->size(),
					'retry_after' => 0,
				);
			}
			$found = array( 'state' => 'unavailable' );
		}
		return array(
			'state'       => $found['state'],
			'file'        => null,
			'size'        => null,
			'retry_after' => $found['retry_after'] ?? 0,
		);
	}

	/**
	 * The refusal for a state other than `ok`.
	 *
	 * @param string $state       State from inspect() or open().
	 * @param int    $retry_after Wait a busy source asked for, in seconds.
	 * @return WP_Error
	 */
	public static function refusal( string $state, int $retry_after = 0 ): WP_Error {
		if ( 'changed' === $state ) {
			return new WP_Error( 'library_file_changed', __( 'This file has changed since it was added and is waiting for review.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( 'missing' === $state ) {
			return new WP_Error( 'library_file_missing', __( 'The Library can no longer reach this file.', 'free-library' ), array( 'status' => 404 ) );
		}
		$data = array( 'status' => 503 );
		if ( $retry_after > 0 ) {
			$data['retry_after'] = $retry_after;
			// A WP_Error cannot carry headers, and this one is kept when the response is sent.
			if ( ! headers_sent() ) {
				header( 'Retry-After: ' . $retry_after );
			}
		}
		return new WP_Error( 'library_file_unavailable', __( 'This file is not available right now.', 'free-library' ), $data );
	}

	/**
	 * Resolve a version to a file whose content may be served.
	 *
	 * @param object $version Version row.
	 * @return array{state:'ok',size:int,key:string,open:Closure,etag?:string}|array{state:'changed'|'missing'|'unavailable',retry_after?:int}
	 */
	private function find( object $version ): array {
		try {
			return $this->locate( $version );
		} catch ( Throwable $exception ) {
			return array( 'state' => 'unavailable' );
		}
	}

	/**
	 * Follow the link to the file and judge what is there.
	 *
	 * @param object $version Version row.
	 * @return array{state:'ok',size:int,key:string,open:Closure,etag?:string,locator?:string}|array{state:'changed'|'missing'|'unavailable',retry_after?:int}
	 */
	private function locate( object $version ): array {
		$unavailable = array( 'state' => 'unavailable' );
		if ( 'source_object' !== ( $version->source_type ?? null ) ) {
			return $unavailable;
		}
		$read = $this->link_store()->read_location( array( 'link_uuid' => (string) ( $version->source_value ?? '' ) ) );
		// No link: the source of the file was removed. A link that cannot be read says nothing of the file.
		if ( 'not_found' === ( $read['reason_code'] ?? null ) ) {
			return array( 'state' => 'missing' );
		}
		if ( 'ok' !== ( $read['state'] ?? null ) || (int) ( $version->id ?? 0 ) !== (int) $read['link']['item_version_id'] ) {
			return $unavailable;
		}
		$link = $read['link'];
		if ( 'held' === $link['link_state'] ) {
			return array( 'state' => 'changed' );
		}

		// A paused source is still read: pausing stops scans only.
		$source = $this->source_registry()->read_configuration(
			array(
				'schema_version' => 1,
				'source_id'      => $read['source_uuid'],
			)
		);
		$folder = $source['configuration']['folder'] ?? null;
		if ( 'ok' !== ( $source['state'] ?? null ) || ( null !== $folder && ! is_string( $folder ) ) ) {
			return $unavailable;
		}
		$locator = $read['locator'];
		// The configuration may have narrowed since the file was found.
		if ( null !== $folder && 0 !== strpos( $locator, $folder . '/' ) ) {
			return $unavailable;
		}
		$type = $source['source']['source_type'] ?? null;
		if ( in_array( $type, array( 'webdav', 's3', 'gdrive' ), true ) ) {
			return $this->locate_remote( $version, $link, $source, $read['source_uuid'], $locator );
		}
		$alias = $source['configuration']['mount_alias'] ?? null;
		if ( 'local_mount' !== $type || ! is_string( $alias ) ) {
			return $unavailable;
		}

		$allowlist = Free_Library_Source_Composition::allowlist( $this->roots_reader() );
		$slash     = strrpos( $locator, '/' );
		if ( $allowlist->in_nextcloud_data_directory( $alias, false === $slash ? null : substr( $locator, 0, $slash ) ) ) {
			return $unavailable;
		}
		$resolved = $allowlist->resolve_file( $alias, $locator );
		if ( 'ok' !== $resolved['state'] ) {
			// Missing only when the source's folder itself still answers.
			return 'not_found' === $resolved['reason_code'] && 'ok' === $allowlist->resolve_directory( $alias, $folder )['state'] ? array( 'state' => 'missing' ) : $unavailable;
		}
		$stat        = $resolved['leaf_stat'];
		$fingerprint = Free_Library_Local_Mount_Scan_Enumerator::stat_fingerprint( $stat );
		if ( null === $fingerprint ) {
			return $unavailable;
		}
		$accepted = $link['accepted_evidence'];
		if ( $stat['size'] !== $accepted['size_bytes'] || $fingerprint !== $accepted['etag_fingerprint'] ) {
			$verdict = $this->compare(
				$link,
				$stat['size'],
				$fingerprint,
				static fn(): array => ( new Free_Library_Source_File_Reader( $allowlist ) )->read( $alias, $locator, $stat['size'], $fingerprint, ! Free_Library_Source_Link_Store::by_samples( $accepted ) )
			);
			if ( 'same' !== $verdict && 'different' !== $verdict ) {
				return $unavailable;
			}
			if ( 'different' === $verdict && $this->published( (int) ( $version->item_id ?? 0 ) ) ) {
				return array( 'state' => 'changed' );
			}
		}

		$path = $resolved['path'];
		return array(
			'state' => 'ok',
			'size'  => $stat['size'],
			'key'   => self::content_key( $link, $fingerprint ),
			'open'  => static fn(): ?Free_Library_Open_File => self::open_path( $path, $stat ),
		);
	}

	/**
	 * Judge a file on another server.
	 *
	 * What the server said is remembered for a few minutes, so that a range
	 * costs one request; whether the item is published is asked every time.
	 *
	 * @param object              $version     Version row.
	 * @param array<string,mixed> $link        Link record.
	 * @param array<string,mixed> $source      The registry's answer for the source.
	 * @param string              $source_uuid Source UUID.
	 * @param string              $locator     File.
	 * @return array{state:'ok',size:int,key:string,open:Closure,etag:string,locator:string}|array{state:'changed'|'missing'|'unavailable',retry_after?:int}
	 */
	private function locate_remote( object $version, array $link, array $source, string $source_uuid, string $locator ): array {
		$configuration = $source['configuration'];
		$type          = (string) $source['source']['source_type'];
		$memory        = 'free_library_linked_remote_' . substr( hash( 'sha256', $link['link_uuid'] . "\n" . $link['revision'] . "\n" . $source['source']['configuration_generation'] ), 0, 40 );
		$seen          = get_transient( $memory );
		if ( ! is_array( $seen ) ) {
			$seen = $this->look_at_remote( $link, $source, $source_uuid, $locator );
			if ( 'unavailable' === $seen['state'] ) {
				return $seen;
			}
			// What may pass is asked again soon: a file that is not there may be put back, and one not compared was perhaps locked.
			set_transient( $memory, $seen, in_array( $seen['verdict'] ?? null, array( 'same', 'different' ), true ) ? self::LOOK_SECONDS : self::FAILED_LOOK_SECONDS );
		}
		if ( 'missing' === $seen['state'] ) {
			return array( 'state' => 'missing' );
		}
		if ( 'same' !== $seen['verdict'] && $this->published( (int) ( $version->item_id ?? 0 ) ) ) {
			return array( 'state' => 'different' === $seen['verdict'] ? 'changed' : 'unavailable' );
		}

		return array(
			'state'   => 'ok',
			'size'    => $seen['size'],
			'etag'    => $seen['etag'],
			'locator' => $locator,
			'key'     => self::content_key( $link, $seen['fingerprint'] ),
			'open'    => function () use ( $version, $memory, $seen, $source_uuid, $type, $configuration, $locator ): ?Free_Library_Open_File {
				$client = $this->remote_client( $type, $source_uuid, $configuration );
				if ( null === $client ) {
					return null;
				}
				require_once __DIR__ . '/class-free-library-open-remote-file.php';
				return new Free_Library_Open_Remote_File(
					$client,
					$locator,
					$seen['etag'],
					$seen['size'],
					function () use ( $version, $memory ): array {
						delete_transient( $memory );
						return $this->find( $version );
					}
				);
			},
		);
	}

	/**
	 * Ask another server about a file and, if it moved, compare its content.
	 *
	 * @param array<string,mixed> $link        Link record.
	 * @param array<string,mixed> $source      The registry's answer for the source.
	 * @param string              $source_uuid Source UUID.
	 * @param string              $locator     File.
	 * @return array{state:'found',etag:string,size:int,fingerprint:string,verdict:string}|array{state:'missing'}|array{state:'unavailable',retry_after?:int}
	 *         Only the first two are worth remembering.
	 */
	private function look_at_remote( array $link, array $source, string $source_uuid, string $locator ): array {
		$unavailable = array( 'state' => 'unavailable' );
		$client      = $this->remote_client( (string) $source['source']['source_type'], $source_uuid, $source['configuration'] );
		if ( null === $client ) {
			return $unavailable;
		}
		$stat = $client->stat_file( $locator );
		if ( 'not_found' === $stat['state'] ) {
			// Missing only when the source's folder itself still answers.
			$folder = $client->stat_folder( $source['configuration']['folder'] ?? '' );
			return 'ok' === $folder['state'] && $folder['entry']['is_folder'] ? array( 'state' => 'missing' ) : $unavailable;
		}
		if ( 'ok' !== $stat['state'] ) {
			return isset( $stat['retry_after'] ) ? $unavailable + array( 'retry_after' => $stat['retry_after'] ) : $unavailable;
		}
		$entry = $stat['entry'];
		$etag  = $entry['etag'];
		$size  = $entry['size'];
		// Without a strong ETag no range can be tied to what was judged.
		if ( $entry['is_folder'] || null === $size || null === $etag || ! str_starts_with( $etag, '"' ) ) {
			return $unavailable;
		}
		if ( ! class_exists( 'Free_Library_Remote_Source_Files', false ) ) {
			require_once dirname( __DIR__ ) . '/core/class-free-library-remote-source-files.php';
		}
		$fingerprint = Free_Library_Remote_Source_Files::fingerprint( $entry );

		$verdict    = 'same';
		$accepted   = $link['accepted_evidence'];
		$by_samples = Free_Library_Source_Link_Store::by_samples( $accepted );
		if ( $size !== $accepted['size_bytes'] || $fingerprint !== $accepted['etag_fingerprint'] ) {
			$verdict = $this->compare(
				$link,
				$size,
				$fingerprint,
				function () use ( $source, $locator, $size, $fingerprint, $by_samples ): array {
					$files = $this->source_files( $source['source'], $source['configuration'] );
					if ( null === $files ) {
						return array( 'state' => 'read_failed' );
					}
					try {
						// A recording of hundreds of megabytes is not fetched to compare its samples.
						return $by_samples ? $files->glance( $locator, $size, $fingerprint, static fn(): bool => true ) : $files->read( $locator, $size, $fingerprint );
					} finally {
						$files->release();
					}
				}
			);
			// The server may answer better in a moment; that is no judgement of the file.
			if ( in_array( $verdict, array( 'unreachable', 'changed', 'vanished' ), true ) ) {
				return $unavailable;
			}
		}

		return array(
			'state'       => 'found',
			'etag'        => $etag,
			'size'        => $size,
			'fingerprint' => $fingerprint,
			'verdict'     => $verdict,
		);
	}

	/**
	 * Compare a touched or replaced file with the accepted content. A PDF
	 * viewer sends many range requests, so the answer is remembered.
	 *
	 * @param array<string,mixed> $link        Link record.
	 * @param int                 $size        Current size.
	 * @param string              $fingerprint Current fingerprint.
	 * @param callable            $read        Reads the current file, as Free_Library_Source_Files::read() answers, or its samples, as glance() does.
	 * @return string `same` or `different`; else why there is no judgement: the state of the read, or `read_failed`.
	 */
	private function compare( array $link, int $size, string $fingerprint, callable $read ): string {
		$key    = 'free_library_linked_' . substr( self::content_key( $link, $fingerprint ), 0, 40 );
		$cached = get_transient( $key );
		if ( 'same' === $cached || 'different' === $cached ) {
			return $cached;
		}
		$accepted = $link['accepted_evidence'];
		if ( $size !== $accepted['size_bytes'] ) {
			$same = false;
		} else {
			if ( function_exists( 'set_time_limit' ) ) {
				// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some hosts forbid it; the reader bounds the hash itself.
				@set_time_limit( Free_Library_Source_File_Reader::HASH_SECONDS + 30 );
			}
			$now = $read();
			if ( 'ok' !== $now['state'] ) {
				return $now['state'];
			}
			// A file too large to hash in time cannot be judged against a full hash.
			if ( ! Free_Library_Source_Link_Store::by_samples( $accepted ) && null === ( $now['full_hash'] ?? null ) ) {
				return 'read_failed';
			}
			$same = Free_Library_Source_Link_Store::same_content(
				array(
					'size_bytes'         => $now['size'],
					'full_hash'          => $now['full_hash'] ?? null,
					'sample_fingerprint' => $now['sample_fingerprint'],
				),
				$accepted
			);
		}
		$verdict = $same ? 'same' : 'different';
		set_transient( $key, $verdict, self::VERDICT_SECONDS );

		return $verdict;
	}

	/**
	 * A name for what a link serves now.
	 *
	 * @param array<string,mixed> $link        Link record.
	 * @param string              $fingerprint Current fingerprint.
	 */
	public static function content_key( array $link, string $fingerprint ): string {
		return hash( 'sha256', $link['link_uuid'] . "\n" . $link['revision'] . "\n" . $fingerprint );
	}

	/**
	 * Open the file that was checked, and no other.
	 *
	 * @param string                 $path Checked path.
	 * @param array<array-key,mixed> $stat Its stat then.
	 */
	private static function open_path( string $path, array $stat ): ?Free_Library_Open_File {
		// Without n (non-blocking), a named pipe swapped in since the check would hold the open for ever.
		// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file may vanish at any moment, and warnings would disclose its path.
		$handle = @fopen( $path, 'rbn' );
		if ( false === $handle ) {
			return null;
		}
		// The bytes must come from the very file that was checked, not from whatever now has its name.
		if ( ! self::same_file( fstat( $handle ), $stat ) ) {
			fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the read-only source handle.
			return null;
		}
		return new Free_Library_Open_Handle( $handle, $stat['size'] );
	}

	/**
	 * The client of a source on another server, or null when there is none: no credential or no key.
	 *
	 * @param string              $type          `webdav` or `s3`.
	 * @param string              $source_uuid   Source UUID.
	 * @param array<string,mixed> $configuration Its configuration.
	 */
	private function remote_client( string $type, string $source_uuid, array $configuration ): ?Free_Library_Remote_Source_Client {
		$made = isset( $this->ports['remote_client'] )
			? call_user_func( $this->ports['remote_client'], $type, $source_uuid, $configuration )
			: Free_Library_Source_Composition::remote_client( $type, $source_uuid, $configuration, $this->source_registry() );
		return $made['client'] ?? null;
	}

	/**
	 * The files of a source, for reading one whole.
	 *
	 * @param array<string,mixed> $source        Source descriptor.
	 * @param array<string,mixed> $configuration Its configuration.
	 * @return Free_Library_Source_Files|null
	 */
	private function source_files( array $source, array $configuration ) {
		$opened = isset( $this->ports['source_files'] )
			? array( 'files' => call_user_func( $this->ports['source_files'], $source, $configuration ) )
			: Free_Library_Source_Composition::source_opener()->open( $source, $configuration );
		return $opened['files'] ?? null;
	}

	/**
	 * Whether changed bytes must wait for review: the item is published and not private.
	 *
	 * @param int $item_id Item id.
	 * @return bool
	 * @throws RuntimeException When the item cannot be read.
	 */
	private function published( int $item_id ): bool {
		if ( isset( $this->ports['item'] ) ) {
			$item = call_user_func( $this->ports['item'], $item_id );
		} else {
			global $wpdb;
			$item = $wpdb->get_row( $wpdb->prepare( 'SELECT status, visibility FROM %i WHERE id = %d', Free_Library_Database::instance()->get_table_name( 'items' ), $item_id ) );
		}
		if ( ! is_object( $item ) ) {
			throw new RuntimeException( 'Linked item unreadable.' );
		}
		return 'publish' === ( $item->status ?? null ) && 'private' !== ( $item->visibility ?? null );
	}

	/**
	 * The link store.
	 *
	 * @return Free_Library_Source_Link_Store
	 */
	private function link_store() {
		if ( ! isset( $this->ports['link_store'] ) ) {
			global $wpdb;
			$this->ports['link_store'] = new Free_Library_Source_Link_Store(
				$wpdb,
				$wpdb->prefix,
				static function (): array {
					return self::verified_schema();
				}
			);
		}
		return $this->ports['link_store'];
	}

	/**
	 * The source registry.
	 *
	 * @return Free_Library_Source_Registry
	 */
	private function source_registry() {
		if ( ! isset( $this->ports['source_registry'] ) ) {
			$this->ports['source_registry'] = Free_Library_Source_Composition::source_registry(
				static function (): array {
					return self::verified_schema();
				}
			);
		}
		return $this->ports['source_registry'];
	}

	/**
	 * The configured roots.
	 *
	 * @return Free_Library_Source_Roots_Reader
	 */
	private function roots_reader() {
		if ( ! isset( $this->ports['roots_reader'] ) ) {
			$this->ports['roots_reader'] = Free_Library_Source_Composition::roots_reader();
		}
		return $this->ports['roots_reader'];
	}

	/**
	 * Verify the source schema, reusing a recent verification across requests.
	 *
	 * Verification takes close to a hundred queries and every range request is
	 * a request of its own. A migration moves the marker before it touches a
	 * table, so a report is kept only for the marker it was made under.
	 *
	 * @return array<string,mixed> Empty where the source tables were never installed.
	 */
	private static function verified_schema(): array {
		$marker = get_option( Free_Library_Source_Boundary_Migration::OPTION_NAME, false );
		if ( false === $marker ) {
			return array();
		}
		$key    = 'free_library_linked_schema_' . substr( hash( 'sha256', (string) wp_json_encode( $marker ) ), 0, 40 );
		$report = get_transient( $key );
		if ( is_array( $report ) && true === ( $report['verified'] ?? null ) ) {
			return $report;
		}
		$report = Free_Library_Source_Boundary_Migration::verify_for_worker();
		if ( true === ( $report['verified'] ?? null ) ) {
			set_transient( $key, $report, self::SCHEMA_SECONDS );
		}
		return $report;
	}

	/**
	 * Whether an open handle is the file that was checked. Live comparisons keep the device number.
	 *
	 * @param mixed                  $handle_stat Stat of the open handle.
	 * @param array<array-key,mixed> $checked     Stat of the name when it was checked.
	 * @return bool
	 */
	private static function same_file( $handle_stat, array $checked ): bool {
		foreach ( array( 'dev', 'ino', 'mode', 'size', 'mtime' ) as $field ) {
			if ( ! is_array( $handle_stat ) || ! isset( $handle_stat[ $field ], $checked[ $field ] ) || $handle_stat[ $field ] !== $checked[ $field ] ) {
				return false;
			}
		}
		return true;
	}
}
