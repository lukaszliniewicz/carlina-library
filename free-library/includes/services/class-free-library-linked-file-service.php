<?php
/**
 * Versions whose file stays in its source.
 *
 * A `source_object` version stores the UUID of its source link. This service
 * finds the file through that link, decides whether it may be served and opens
 * it. No answer carries a path, a locator or a root alias.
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
	 * from an item id to its `status` and `visibility`, or null).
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
	}

	/**
	 * Say what a request for a version's file would be answered with.
	 *
	 * @param object $version Version row.
	 * @return array{state:'ok'|'changed'|'missing'|'unavailable',size:int|null,key:string} `key` changes whenever the served bytes may differ.
	 */
	public function inspect( object $version ): array {
		$found = $this->find( $version );
		return 'ok' === $found['state']
			? array(
				'state' => 'ok',
				'size'  => $found['size'],
				'key'   => $found['key'],
			)
			: array(
				'state' => $found['state'],
				'size'  => null,
				'key'   => '',
			);
	}

	/**
	 * Open a version's file for reading. The caller closes the handle.
	 *
	 * @param object $version Version row.
	 * @return array{state:'ok',handle:resource,size:int}|array{state:'changed'|'missing'|'unavailable',handle:null,size:null}
	 */
	public function open( object $version ): array {
		$found = $this->find( $version );
		if ( 'ok' === $found['state'] ) {
			// Without n (non-blocking), a named pipe swapped in since the check would hold the open for ever.
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- A file may vanish at any moment, and warnings would disclose its path.
			$handle = @fopen( $found['path'], 'rbn' );
			if ( false !== $handle ) {
				// The bytes must come from the very file that was checked, not from whatever now has its name.
				if ( self::same_file( fstat( $handle ), $found['stat'] ) ) {
					return array(
						'state'  => 'ok',
						'handle' => $handle,
						'size'   => $found['size'],
					);
				}
				fclose( $handle ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the read-only source handle.
			}
			$found = array( 'state' => 'unavailable' );
		}
		return array(
			'state'  => $found['state'],
			'handle' => null,
			'size'   => null,
		);
	}

	/**
	 * The refusal for a state other than `ok`.
	 *
	 * @param string $state State from inspect() or open().
	 * @return WP_Error
	 */
	public static function refusal( string $state ): WP_Error {
		if ( 'changed' === $state ) {
			return new WP_Error( 'library_file_changed', __( 'This file has changed since it was added and is waiting for review.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( 'missing' === $state ) {
			return new WP_Error( 'library_file_missing', __( 'This file is no longer in its folder on the server.', 'free-library' ), array( 'status' => 404 ) );
		}
		return new WP_Error( 'library_file_unavailable', __( 'This file is not available right now.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Resolve a version to a contained file whose content may be served.
	 *
	 * @param object $version Version row.
	 * @return array{state:'ok',path:string,stat:array<array-key,mixed>,size:int,key:string}|array{state:'changed'|'missing'|'unavailable'}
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
	 * @return array{state:'ok',path:string,stat:array<array-key,mixed>,size:int,key:string}|array{state:'changed'|'missing'|'unavailable'}
	 */
	private function locate( object $version ): array {
		$unavailable = array( 'state' => 'unavailable' );
		if ( 'source_object' !== ( $version->source_type ?? null ) ) {
			return $unavailable;
		}
		$read = $this->link_store()->read_location( array( 'link_uuid' => (string) ( $version->source_value ?? '' ) ) );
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
		$alias  = $source['configuration']['mount_alias'] ?? null;
		$folder = $source['configuration']['folder'] ?? null;
		if ( 'ok' !== ( $source['state'] ?? null ) || 'local_mount' !== ( $source['source']['source_type'] ?? null ) || ! is_string( $alias ) || ( null !== $folder && ! is_string( $folder ) ) ) {
			return $unavailable;
		}
		$locator = $read['locator'];
		// The configuration may have narrowed since the file was found.
		if ( null !== $folder && 0 !== strpos( $locator, $folder . '/' ) ) {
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
			$same = $this->content_matches( $allowlist, $alias, $locator, $link, $stat['size'], $fingerprint );
			if ( null === $same ) {
				return $unavailable;
			}
			if ( ! $same && $this->published( (int) ( $version->item_id ?? 0 ) ) ) {
				return array( 'state' => 'changed' );
			}
		}

		return array(
			'state' => 'ok',
			'path'  => $resolved['path'],
			'stat'  => $stat,
			'size'  => $stat['size'],
			'key'   => hash( 'sha256', $link['link_uuid'] . "\n" . $link['revision'] . "\n" . $fingerprint ),
		);
	}

	/**
	 * Compare a touched or replaced file with the accepted content. A PDF
	 * viewer sends many range requests, so the answer is remembered.
	 *
	 * @param Free_Library_Local_Mount_Allowlist $allowlist   Containment boundary.
	 * @param string                             $alias       Root alias.
	 * @param string                             $locator     Root-relative file locator.
	 * @param array<string,mixed>                $link        Link record.
	 * @param int                                $size        Current size.
	 * @param string                             $fingerprint Current stat fingerprint.
	 * @return bool|null Null when the content could not be judged.
	 */
	private function content_matches( Free_Library_Local_Mount_Allowlist $allowlist, string $alias, string $locator, array $link, int $size, string $fingerprint ): ?bool {
		$key    = 'free_library_linked_' . substr( hash( 'sha256', $link['link_uuid'] . "\n" . $link['revision'] . "\n" . $fingerprint ), 0, 40 );
		$cached = get_transient( $key );
		if ( 'same' === $cached || 'different' === $cached ) {
			return 'same' === $cached;
		}
		$accepted = $link['accepted_evidence'];
		if ( $size !== $accepted['size_bytes'] ) {
			$same = false;
		} else {
			// phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Some hosts forbid it; the reader bounds the hash itself.
			@set_time_limit( Free_Library_Source_File_Reader::HASH_SECONDS + 30 );
			$read = ( new Free_Library_Source_File_Reader( $allowlist ) )->read( $alias, $locator, $size, $fingerprint );
			// A file too large to hash in time cannot be judged against a full hash.
			if ( 'ok' !== $read['state'] || ( null !== $accepted['full_hash'] && null === $read['full_hash'] ) ) {
				return null;
			}
			$same = Free_Library_Source_Link_Store::same_content(
				array(
					'size_bytes'         => $read['size'],
					'full_hash'          => $read['full_hash'],
					'sample_fingerprint' => $read['sample_fingerprint'],
				),
				$accepted
			);
		}
		set_transient( $key, $same ? 'same' : 'different', self::VERDICT_SECONDS );

		return $same;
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
