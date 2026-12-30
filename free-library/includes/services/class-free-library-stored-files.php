<?php
/**
 * What the last look found, and what a person asks of it (ADR-0197, ADR-0199).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Bucket_Storage' ) ) {
	require_once __DIR__ . '/class-free-library-bucket-storage.php';
}

/**
 * The answers name private items and files, so the callers are for
 * administrators. Folders are never counted or listed.
 */
final class Free_Library_Stored_Files {
	const LISTS  = array( 'all', 'used', 'unused', 'trash', 'missing', 'working', 'aside', 'deleted' );
	const PLACES = array( 'server_public', 'server_private', 'google_drive', 'media_library', 'bucket', 'nextcloud' );
	const SORTS  = array(
		'size' => 'size_bytes',
		'name' => 'name',
		'date' => 'modified_at',
	);
	/** Uses named in one row of the list. */
	const USES = 5;

	/**
	 * Items read for this answer.
	 *
	 * @var array<int,object|null>
	 */
	private $items = array();

	/**
	 * The service that removes trashed versions, composed when null.
	 *
	 * @var Free_Library_Item_File_Service|null
	 */
	private $item_files;

	/**
	 * Compose the service.
	 *
	 * @param Free_Library_Item_File_Service|null $item_files Override; only `execute_purge` is used.
	 */
	public function __construct( ?object $item_files = null ) {
		$this->item_files = $item_files;
	}

	/**
	 * The numbers of the latest look.
	 *
	 * @return array<string,mixed>
	 * @throws RuntimeException When the database could not be read.
	 */
	public function summary(): array {
		$state = Free_Library_Stored_Files_Look::state();
		$files = Free_Library_Stored_Files_Table::name( 'stored_files' );

		// A place whose files are all missing is still one to look at.
		$places = array();
		foreach ( Free_Library_Stored_Files_Table::rows(
			"SELECT storage, visibility, SUM(CASE WHEN state <> 'missing' THEN 1 ELSE 0 END) AS files, COALESCE(SUM(CASE WHEN state <> 'missing' THEN size_bytes END), 0) AS size, SUM(CASE WHEN state <> 'missing' AND size_bytes IS NULL THEN 1 ELSE 0 END) AS unsized FROM %i WHERE is_folder = 0 AND state <> 'gone' GROUP BY storage, visibility",
			$files
		) as $row ) {
			$place = self::place( $row );
			foreach ( array(
				'files'   => 'files',
				'bytes'   => 'size',
				'unsized' => 'unsized',
			) as $key => $column ) {
				$places[ $place ][ $key ] = ( $places[ $place ][ $key ] ?? 0 ) + (int) $row[ $column ];
			}
		}

		$lists = array_fill_keys(
			array_slice( self::LISTS, 1 ),
			array(
				'files' => 0,
				'bytes' => 0,
			)
		);
		foreach ( Free_Library_Stored_Files_Table::rows( 'SELECT standing, state, COUNT(*) AS files, COALESCE(SUM(size_bytes), 0) AS size FROM %i WHERE is_folder = 0 GROUP BY standing, state', $files ) as $row ) {
			if ( 'present' === $row['state'] ) {
				// Back under a deleted name, and not yet judged by a look.
				$list = 'deleted' === $row['standing'] ? '' : $row['standing'];
			} else {
				$list = array(
					'gone'    => 'deleted',
					'missing' => 'missing',
					'binned'  => 'missing',
				)[ $row['state'] ] ?? '';
			}
			if ( isset( $lists[ $list ] ) ) {
				$lists[ $list ]['files'] += (int) $row['files'];
				$lists[ $list ]['bytes'] += (int) $row['size'];
			}
		}

		list( $movable, $args ) = Free_Library_Stored_Files_Moving::movable();
		$moves                  = array();
		foreach ( Free_Library_Stored_Files_Table::rows( "SELECT f.storage, f.visibility, COUNT(*) AS files, COALESCE(SUM(f.size_bytes), 0) AS size FROM %i f WHERE {$movable} GROUP BY f.storage, f.visibility", $files, ...$args ) as $row ) {
			$place = self::place( $row );
			foreach ( array(
				'files' => 'files',
				'bytes' => 'size',
			) as $key => $column ) {
				$moves[ $place ][ $key ] = ( $moves[ $place ][ $key ] ?? 0 ) + (int) $row[ $column ];
			}
		}

		$answer = array();
		foreach ( self::PLACES as $place ) {
			if ( isset( $places[ $place ] ) ) {
				$answer[] = array( 'place' => $place ) + $places[ $place ] + array(
					'movable' => $moves[ $place ] ?? array(
						'files' => 0,
						'bytes' => 0,
					),
				);
			}
		}
		$finished = self::iso( $state['finished_at'] ?? null );
		$summary  = array(
			'look'   => array(
				'state'       => null === $state ? 'never' : ( 'done' === $state['phase'] ? 'done' : 'looking' ),
				'started_at'  => self::iso( $state['started_at'] ?? null ),
				'finished_at' => $finished,
				'files'       => (int) ( $state['files'] ?? 0 ),
				'problems'    => array_map(
					static fn( array $problem ): array => array(
						'storage' => $problem['storage'],
						'reason'  => self::reason( $problem['reason'] ),
					),
					$state['problems'] ?? array()
				),
			),
			'places'   => $answer,
			'lists'    => $lists,
			'deletion' => Free_Library_Stored_Files_Deletion::progress(),
			'moving'   => Free_Library_Stored_Files_Moving::progress(),
			// Read from their source, which keeps them.
			'linked' => (int) Free_Library_Stored_Files_Table::rows( "SELECT COUNT(*) AS versions FROM %i WHERE source_type = 'source_object' AND readiness_status <> 'pending_delete'", Free_Library_Stored_Files_Table::name( 'item_versions' ) )[0]['versions'],
		);
		// Said only when a chosen place cannot be used, and new files go to the server instead.
		$chosen = class_exists( 'Free_Library_File_Store' ) ? Free_Library_File_Store::chosen() : '';
		if ( '' !== $chosen && ( new Free_Library_File_Store() )->destination() !== $chosen ) {
			$summary['upload_fallback'] = Free_Library_Bucket_Storage::told( $chosen );
		}
		return $summary;
	}

	/**
	 * One page of files.
	 *
	 * @param array{list:string,place:string,q:string,sort:string,order:string,page:int,per_page:int} $query Admitted query.
	 * @return array{total:int,bytes:int,rows:list<array<string,mixed>>}
	 * @throws RuntimeException When the database could not be read.
	 */
	public function page( array $query ): array {
		global $wpdb;
		$files = Free_Library_Stored_Files_Table::name( 'stored_files' );
		$where = array( 'f.is_folder = 0' );
		$args  = array();
		if ( 'all' === $query['list'] ) {
			$where[] = "f.standing <> 'working' AND f.state <> 'gone'";
		} elseif ( 'missing' === $query['list'] ) {
			$where[] = "f.state IN ('missing', 'binned')";
		} elseif ( 'deleted' === $query['list'] ) {
			$where[] = "f.state = 'gone'";
		} else {
			$where[] = "f.state = 'present' AND f.standing = %s";
			$args[]  = $query['list'];
		}
		if ( '' !== $query['place'] ) {
			$server  = 0 === strpos( $query['place'], 'server_' );
			$where[] = 'f.storage = %s';
			$args[]  = $server ? 'server' : Free_Library_Bucket_Storage::meant( $query['place'] );
			if ( $server ) {
				$where[] = 'f.visibility = %s';
				$args[]  = substr( $query['place'], strlen( 'server_' ) );
			}
		}
		if ( '' !== $query['q'] ) {
			$like    = '%' . $wpdb->esc_like( $query['q'] ) . '%';
			$where[] = "(f.name LIKE %s OR f.folder LIKE %s OR f.id IN (SELECT u.file_id FROM %i u INNER JOIN %i i ON i.id = u.owner_id WHERE u.owner_type = 'item' AND i.title LIKE %s))";
			array_push( $args, $like, $like, Free_Library_Stored_Files_Table::name( 'stored_file_uses' ), Free_Library_Stored_Files_Table::name( 'items' ), $like );
		}
		$where = implode( ' AND ', $where );
		$total = Free_Library_Stored_Files_Table::rows( "SELECT COUNT(*) AS files, COALESCE(SUM(f.size_bytes), 0) AS size FROM %i f WHERE {$where}", $files, ...$args )[0];
		$order = self::SORTS[ $query['sort'] ] . ( 'asc' === $query['order'] ? ' ASC' : ' DESC' );
		$rows  = Free_Library_Stored_Files_Table::rows( "SELECT f.* FROM %i f WHERE {$where} ORDER BY f.{$order}, f.id LIMIT %d OFFSET %d", $files, ...array_merge( $args, array( $query['per_page'], ( $query['page'] - 1 ) * $query['per_page'] ) ) );
		return array(
			'total' => (int) $total['files'],
			'bytes' => (int) $total['size'],
			'rows'  => $this->shown( $rows ),
		);
	}

	/**
	 * Turn stored rows into the screen's.
	 *
	 * @param list<array<string,mixed>> $rows Stored rows.
	 * @return list<array<string,mixed>>
	 */
	private function shown( array $rows ): array {
		if ( ! $rows ) {
			return array();
		}
		$uses  = array_fill_keys( array_map( 'intval', array_column( $rows, 'id' ) ), array() );
		$marks = implode( ',', array_fill( 0, count( $uses ), '%d' ) );
		$live  = implode( ',', array_fill( 0, count( Free_Library_Stored_Files_Look::LIVE ), '%s' ) );
		foreach ( Free_Library_Stored_Files_Table::rows(
			"SELECT file_id, owner_type, owner_id, version_id, role FROM %i WHERE file_id IN ({$marks}) ORDER BY CASE WHEN role IN ({$live}) THEN 0 ELSE 1 END, id",
			Free_Library_Stored_Files_Table::name( 'stored_file_uses' ),
			...array_merge( array_keys( $uses ), Free_Library_Stored_Files_Look::LIVE )
		) as $use ) {
			$uses[ (int) $use['file_id'] ][] = $use;
		}
		$named   = array_map( static fn( array $of_file ): array => array_slice( $of_file, 0, self::USES ), $uses );
		$flat    = array_merge( array(), ...array_values( $named ) );
		$authors = $this->authors( self::owners( $flat, 'author' ) );
		$courses = $this->courses( self::owners( $flat, 'course' ) );
		$judged  = Free_Library_Stored_File_Eligibility::of( $rows, $uses );

		list( $movable, $args ) = Free_Library_Stored_Files_Moving::movable();
		$all                    = array_keys( $uses );
		$may                    = array_map( 'intval', array_column( Free_Library_Stored_Files_Table::rows( "SELECT f.id FROM %i f WHERE f.id IN ({$marks}) AND {$movable}", Free_Library_Stored_Files_Table::name( 'stored_files' ), ...array_merge( $all, $args ) ), 'id' ) );

		$shown = array();
		foreach ( $rows as $row ) {
			$id     = (int) $row['id'];
			$of_row = array();
			foreach ( $named[ $id ] as $use ) {
				$owner = (int) $use['owner_id'];
				if ( 'item' === $use['owner_type'] ) {
					$known = $this->item( $owner );
				} elseif ( 'author' === $use['owner_type'] ) {
					$known = $authors[ $owner ] ?? array();
				} elseif ( 'course' === $use['owner_type'] ) {
					$known = isset( $courses[ $owner ] ) ? $this->item( $courses[ $owner ] ) : array();
				} else {
					$known = array();
				}
				$of_row[] = array(
					'role'     => $use['role'],
					'owner'    => $use['owner_type'],
					'title'    => $known['title'] ?? null,
					'url'      => $known['url'] ?? null,
					'edit_url' => $known['edit_url'] ?? null,
				);
			}
			$shown[] = array(
				'id'          => $id,
				// A file that was never there to see has no name but its reference.
				'name'        => '' === (string) $row['name'] ? (string) $row['file_key'] : (string) $row['name'],
				'place'       => self::place( $row ),
				'folder'      => '' === (string) $row['folder'] ? null : (string) $row['folder'],
				'drive_url'   => 'google_drive' === $row['storage'] ? Free_Library_Google_Drive_API::page_address( (string) $row['file_key'] ) : null,
				'size'        => null === $row['size_bytes'] ? null : (int) $row['size_bytes'],
				'modified_at' => self::iso( $row['modified_at'] ),
				'visibility'  => '' === (string) $row['visibility'] ? null : (string) $row['visibility'],
				'state'       => (string) $row['state'],
				'standing'    => (string) $row['standing'],
				'uses_total'  => count( $uses[ $id ] ),
				'uses'        => $of_row,
				'origin'      => (string) $row['origin'],
				'can_delete'  => '' === $judged[ $id ]['why'],
				'why_not'     => '' === $judged[ $id ]['why'] ? null : Free_Library_Stored_File_Eligibility::sentence( $judged[ $id ]['why'] ),
				// A file that was moved says so in its own field, not as one that stayed.
				'kept'        => 'present' === $row['state'] && ! in_array( $row['reason'], array( '', 'moved' ), true ) ? Free_Library_Stored_Files_Deletion::sentence( (string) $row['reason'], (string) $row['reason_table'] ) : null,
				'can_move'    => '' === $row['moving_to'] && in_array( $id, $may, true ),
				'moving'      => '' !== $row['moving_to'],
				'moved'       => 'moved' === $row['reason'],
				'deleted_at'  => 'gone' === $row['state'] ? self::iso( $row['gone_at'] ) : null,
				'deleted_by'  => 'gone' === $row['state'] ? self::person( (int) $row['going_by'] ) : null,
			);
		}
		return $shown;
	}

	/**
	 * A person's display name.
	 *
	 * @param int $user_id User.
	 */
	private static function person( int $user_id ): ?string {
		$user = $user_id > 0 ? get_userdata( $user_id ) : false;
		return $user ? (string) $user->display_name : null;
	}

	/**
	 * Which of these files may be deleted, and why the others may not.
	 *
	 * @param list<int> $ids Files.
	 * @return array{rows:array<int,array<string,mixed>>,purge:array<int,array<int,int>>,refused:array<string,int>} The rows that may,
	 *         the trashed versions to remove first by file, and how many may not by sentence.
	 * @throws RuntimeException When the database could not be read.
	 */
	public function choose( array $ids ): array {
		$ids    = array_values( array_unique( array_map( 'intval', $ids ) ) );
		$chosen = array(
			'rows'    => array(),
			'purge'   => array(),
			'refused' => array(),
		);
		$rows   = array();
		$uses   = array();
		if ( $ids ) {
			$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			$rows  = Free_Library_Stored_Files_Table::rows( "SELECT * FROM %i WHERE id IN ({$marks}) ORDER BY id", Free_Library_Stored_Files_Table::name( 'stored_files' ), ...$ids );
			foreach ( Free_Library_Stored_Files_Table::rows( "SELECT file_id, version_id, role FROM %i WHERE file_id IN ({$marks})", Free_Library_Stored_Files_Table::name( 'stored_file_uses' ), ...$ids ) as $use ) {
				$uses[ (int) $use['file_id'] ][] = $use;
			}
		}
		$judged = Free_Library_Stored_File_Eligibility::of( $rows, $uses );
		foreach ( $rows as $row ) {
			$id = (int) $row['id'];
			if ( '' === $judged[ $id ]['why'] ) {
				$chosen['rows'][ $id ]  = $row;
				$chosen['purge'][ $id ] = $judged[ $id ]['purge'];
			} else {
				self::refuse( $chosen['refused'], Free_Library_Stored_File_Eligibility::sentence( $judged[ $id ]['why'] ) );
			}
		}
		if ( count( $rows ) < count( $ids ) ) {
			self::refuse( $chosen['refused'], Free_Library_Stored_File_Eligibility::sentence( 'unknown' ), count( $ids ) - count( $rows ) );
		}
		return $chosen;
	}

	/**
	 * Ask for files to be deleted for good. They are only marked here; a pass of
	 * the deletion searches for them and removes them.
	 *
	 * @param list<int> $ids   Files.
	 * @param int       $actor Who asks.
	 * @return array{accepted:int,refused:list<array{reason:string,files:int}>}
	 * @throws RuntimeException When the database could not be read or written.
	 */
	public function delete( array $ids, int $actor ): array {
		$chosen   = $this->choose( $ids );
		$refused  = $chosen['refused'];
		$eligible = array();
		$purged   = array();
		foreach ( array_keys( $chosen['rows'] ) as $id ) {
			foreach ( $chosen['purge'][ $id ] as $version_id => $item_id ) {
				if ( isset( $purged[ $version_id ] ) ) {
					continue;
				}
				$error = $this->purge( $item_id, $version_id, $actor );
				if ( null !== $error ) {
					/* translators: %s: why the version could not be removed. */
					self::refuse( $refused, sprintf( __( 'Its version in the file trash could not be removed: %s', 'free-library' ), $error->get_error_message() ) );
					continue 2;
				}
				$purged[ $version_id ] = true;
			}
			$eligible[] = $id;
		}
		if ( $purged ) {
			$this->forget_trashed( array_keys( $purged ) );
		}

		$accepted = 0;
		if ( $eligible ) {
			$marks = implode( ',', array_fill( 0, count( $eligible ), '%d' ) );
			$dead  = implode( ',', array_fill( 0, count( Free_Library_Stored_File_Eligibility::DEAD ), '%s' ) );
			// The conditions again, so that nothing that changed meanwhile is taken along. Setting aside changes the standing.
			$accepted = Free_Library_Stored_Files_Table::write(
				"UPDATE %i SET state = 'going', standing = 'unused', frozen = 0, going_by = %d, going_at = %s, reason = '', reason_table = ''"
				. " WHERE id IN ({$marks}) AND is_folder = 0 AND state = 'present' AND standing IN ('unused', 'trash') AND moving_to = ''"
				. " AND ((storage = 'server' AND (%d = 0 OR visibility <> 'private')) OR (storage = 'bucket' AND %d = 0) OR (storage = 'google_drive' AND origin = 'library'))"
				// A version still in the file trash is met again under the lock, before the file goes.
				. " AND id NOT IN (SELECT file_id FROM %i WHERE role NOT IN ({$dead}, 'trash'))",
				Free_Library_Stored_Files_Table::name( 'stored_files' ),
				$actor,
				gmdate( 'Y-m-d H:i:s' ),
				...array_merge(
					$eligible,
					array( is_multisite() ? 1 : 0, is_multisite() ? 1 : 0, Free_Library_Stored_Files_Table::name( 'stored_file_uses' ) ),
					Free_Library_Stored_File_Eligibility::DEAD
				)
			);
			if ( $accepted < count( $eligible ) ) {
				self::refuse( $refused, Free_Library_Stored_File_Eligibility::sentence( 'changed_since' ), count( $eligible ) - $accepted );
			}
		}
		if ( $accepted > 0 ) {
			Free_Library_Stored_Files_Deletion::schedule( time() );
		}

		$list = array();
		foreach ( $refused as $reason => $files ) {
			$list[] = array(
				'reason' => (string) $reason,
				'files'  => $files,
			);
		}
		return array(
			'accepted' => $accepted,
			'refused'  => $list,
		);
	}

	/**
	 * Set unused Drive files aside, or bring them back. Nothing in Drive changes.
	 *
	 * @param list<int> $ids   Files.
	 * @param bool      $aside Whether to set aside.
	 * @return int Files changed.
	 * @throws RuntimeException When the database could not be written.
	 */
	public function set_aside( array $ids, bool $aside ): int {
		$ids = array_values( array_unique( array_map( 'intval', $ids ) ) );
		if ( ! $ids ) {
			return 0;
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		$where = " WHERE storage = 'google_drive' AND is_folder = 0 AND id IN ({$marks}) AND ";
		$files = Free_Library_Stored_Files_Table::name( 'stored_files' );
		if ( $aside ) {
			return Free_Library_Stored_Files_Table::write( "UPDATE %i SET is_aside = 1, standing = 'aside'{$where}state = 'present' AND standing = 'unused'", $files, ...$ids );
		}
		return Free_Library_Stored_Files_Table::write( "UPDATE %i SET is_aside = 0, standing = CASE WHEN standing = 'aside' THEN 'unused' ELSE standing END{$where}is_aside = 1", $files, ...$ids );
	}

	/**
	 * Remove one version from the file trash, by the item's own command.
	 *
	 * @param int $item_id    Item.
	 * @param int $version_id Version.
	 * @param int $actor      Who asks.
	 * @return WP_Error|null The refusal, or null when it is removed.
	 */
	private function purge( int $item_id, int $version_id, int $actor ): ?WP_Error {
		if ( null === $this->item_files ) {
			if ( ! class_exists( 'Free_Library_Item_File_Service' ) ) {
				require_once __DIR__ . '/class-free-library-item-file-service.php';
			}
			$this->item_files = new Free_Library_Item_File_Service();
		}
		$item     = Free_Library_Stored_Files_Table::rows( 'SELECT content_revision FROM %i WHERE id = %d', Free_Library_Stored_Files_Table::name( 'items' ), $item_id );
		$revision = (int) ( $item[0]['content_revision'] ?? 1 );
		$result   = $this->item_files->execute_purge(
			$item_id,
			array(
				'version_id'        => $version_id,
				'expected_revision' => $revision,
				'idempotency_key'   => "stored-file-purge-{$version_id}-{$revision}",
			),
			$actor
		);
		return is_wp_error( $result ) ? $result : null;
	}

	/**
	 * Drop the uses of versions that have just left the file trash, so that
	 * their files count as not used now and not only after the next look.
	 *
	 * @param list<int> $versions Versions.
	 */
	private function forget_trashed( array $versions ): void {
		$marks = implode( ',', array_fill( 0, count( $versions ), '%d' ) );
		$uses  = Free_Library_Stored_Files_Table::name( 'stored_file_uses' );
		Free_Library_Stored_Files_Table::write( "DELETE FROM %i WHERE role = 'trash' AND version_id IN ({$marks})", $uses, ...$versions );
		Free_Library_Stored_Files_Table::write( "UPDATE %i SET standing = 'unused' WHERE standing = 'trash' AND id NOT IN (SELECT file_id FROM %i WHERE role = 'trash')", Free_Library_Stored_Files_Table::name( 'stored_files' ), $uses );
	}

	/**
	 * Count a refusal.
	 *
	 * @param array<string,int> $refused Refusals by sentence.
	 * @param string            $reason  Sentence.
	 * @param int               $files   Files.
	 */
	private static function refuse( array &$refused, string $reason, int $files = 1 ): void {
		$refused[ $reason ] = ( $refused[ $reason ] ?? 0 ) + $files;
	}

	/**
	 * The owners of one kind among these uses.
	 *
	 * @param list<array<string,mixed>> $uses Uses.
	 * @param string                    $type Owner type.
	 * @return list<int>
	 */
	private static function owners( array $uses, string $type ): array {
		$ids = array();
		foreach ( $uses as $use ) {
			if ( $type === $use['owner_type'] && (int) $use['owner_id'] > 0 ) {
				$ids[ (int) $use['owner_id'] ] = (int) $use['owner_id'];
			}
		}
		return array_values( $ids );
	}

	/**
	 * An item's title and addresses, as the source screens name it.
	 *
	 * @param int $item_id Item.
	 * @return array<string,mixed> Empty when it is gone or may not be seen.
	 */
	private function item( int $item_id ): array {
		if ( $item_id < 1 ) {
			return array();
		}
		if ( ! array_key_exists( $item_id, $this->items ) ) {
			$this->items[ $item_id ] = free_library_get_item_for_permissions( $item_id );
		}
		$item = $this->items[ $item_id ];
		if ( ! $item || true !== ( Free_Library_Policy_Service::decide_item_metadata_view( $item )['allowed'] ?? null ) ) {
			return array();
		}
		$page_id = (int) get_option( 'free_library_page_id', 0 );
		$base    = $page_id ? get_permalink( $page_id ) : false;
		return array(
			'title'    => (string) $item->title,
			'url'      => free_library_get_item_public_url( $item ),
			'edit_url' => $base ? user_trailingslashit( trailingslashit( $base ) . 'edit-item/' . $item_id ) : null,
		);
	}

	/**
	 * Names and addresses of authors.
	 *
	 * @param list<int> $ids Authors.
	 * @return array<int,array{title:string,url:string}>
	 */
	private function authors( array $ids ): array {
		$found = array();
		if ( $ids ) {
			$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			foreach ( Free_Library_Stored_Files_Table::rows( "SELECT id, name, slug FROM %i WHERE id IN ({$marks})", Free_Library_Stored_Files_Table::name( 'authors' ), ...$ids ) as $author ) {
				$found[ (int) $author['id'] ] = array(
					'title' => (string) $author['name'],
					'url'   => free_library_get_author_permalink( (string) $author['slug'] ),
				);
			}
		}
		return $found;
	}

	/**
	 * The Library item that stands for each published course.
	 *
	 * @param list<int> $ids Courses.
	 * @return array<int,int>
	 */
	private function courses( array $ids ): array {
		$found = array();
		if ( $ids ) {
			$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			foreach ( Free_Library_Stored_Files_Table::rows( "SELECT lms_course_id, root_item_id FROM %i WHERE projection_state = 'promoted' AND lms_course_id IN ({$marks}) ORDER BY lms_revision_id", Free_Library_Stored_Files_Table::name( 'lms_projection_revisions' ), ...$ids ) as $revision ) {
				$found[ (int) $revision['lms_course_id'] ] = (int) $revision['root_item_id'];
			}
		}
		return $found;
	}

	/**
	 * The place of a row, as a screen is told it.
	 *
	 * @param array<string,mixed> $row Row with storage and visibility.
	 */
	private static function place( array $row ): string {
		if ( 'server' !== $row['storage'] ) {
			return Free_Library_Bucket_Storage::told( (string) $row['storage'] );
		}
		return 'private' === $row['visibility'] ? 'server_private' : 'server_public';
	}

	/**
	 * A stored UTC time as the answers write it.
	 *
	 * @param mixed $time Database time.
	 */
	private static function iso( $time ): ?string {
		return is_string( $time ) && '' !== $time ? str_replace( ' ', 'T', $time ) . 'Z' : null;
	}

	/**
	 * A sentence for what could not be read.
	 *
	 * @param string $code Reason code.
	 */
	private static function reason( string $code ): string {
		$reasons = array(
			'unreadable'          => __( 'A folder on the server could not be read. Its files are shown as they were before.', 'free-library' ),
			'media_unreadable'    => __( 'A folder of the Media Library could not be read. Its files are shown as they were before.', 'free-library' ),
			'root_unavailable'    => __( 'A folder where the Library keeps files on the server is missing or cannot be used. Its files are shown as they were before.', 'free-library' ),
			'name'                => __( 'A file on the server was left out, because its name is not valid text.', 'free-library' ),
			'drive_failed'        => __( 'Google Drive did not answer. Its files are shown as they were before.', 'free-library' ),
			'drive_folder'        => __( 'A folder where the Library keeps files in Google Drive is not set, was not found or is in the bin. Its files are shown as they were before.', 'free-library' ),
			'drive_not_connected' => __( 'Google Drive is not connected, so the files kept there could not be checked.', 'free-library' ),
			'bucket_failed'       => Free_Library_Bucket_Storage::explain( 'bucket_failed' ),
			'bucket_name'         => Free_Library_Bucket_Storage::explain( 'bucket_name' ),
		);
		return $reasons[ $code ] ?? $code;
	}
}
