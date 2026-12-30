<?php
/**
 * Which stored files may be deleted for good, and why not (ADR-0199).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * The list and the deletion both ask here, so that what one offers the other
 * takes. It is a first answer only: the database is searched and the record read
 * again under a lock before a file goes.
 */
final class Free_Library_Stored_File_Eligibility {
	/** Roles of a name that is no use: what was replaced, and what is being removed. */
	const DEAD = array( 'original', 'leaving' );

	/**
	 * Judge rows of the list.
	 *
	 * @param list<array<string,mixed>>                  $rows Stored file rows.
	 * @param array<int,list<array<string,mixed>>>       $uses Uses by file, each with `role` and `version_id`.
	 * @return array<int,array{why:string,purge:array<int,int>}> By file: why not, or nothing, and the versions in the file
	 *                                                          trash to remove first, with the item of each.
	 * @throws RuntimeException When the database could not be read.
	 */
	public static function of( array $rows, array $uses ): array {
		$trashed = array();
		foreach ( $uses as $of_file ) {
			foreach ( $of_file as $use ) {
				if ( 'trash' === $use['role'] && (int) $use['version_id'] > 0 ) {
					$trashed[ (int) $use['version_id'] ] = (int) $use['version_id'];
				}
			}
		}
		$versions = self::versions( array_values( $trashed ) );
		$missed   = self::missed( $rows );

		$judged = array();
		foreach ( $rows as $row ) {
			$id    = (int) $row['id'];
			$purge = array();
			$why   = self::row( $row );
			$why   = '' === $why && isset( $missed[ $id ] ) ? 'maybe_moved' : $why;
			foreach ( '' === $why ? ( $uses[ $id ] ?? array() ) : array() as $use ) {
				if ( in_array( $use['role'], self::DEAD, true ) ) {
					continue;
				}
				$version_id = (int) $use['version_id'];
				if ( 'trash' !== $use['role'] || $version_id < 1 ) {
					$why = 'upload' === $use['role'] ? 'unsaved_upload' : 'in_use';
					break;
				}
				$version = $versions[ $version_id ] ?? null;
				// The use is as old as the last look: a version removed since is none.
				if ( null === $version || 'pending_delete' === $version->readiness_status ) {
					continue;
				}
				if ( ! self::expired( $version ) ) {
					$why = 'trash_kept';
					break;
				}
				$purge[ $version_id ] = (int) $version->item_id;
			}
			$judged[ $id ] = array(
				'why'   => $why,
				'purge' => '' === $why ? $purge : array(),
			);
		}
		return $judged;
	}

	/**
	 * Files that may be ones that a work misses, moved or renamed by somebody in the storage itself: nothing names them
	 * there, and yet they are the only copy. The same size to the byte is what tells.
	 *
	 * @param list<array<string,mixed>> $rows Stored file rows.
	 * @return array<int,true> By file.
	 * @throws RuntimeException When the database could not be read.
	 */
	public static function missed( array $rows ): array {
		$sizes = array();
		foreach ( $rows as $row ) {
			if ( in_array( $row['storage'], array( 'server', 'bucket' ), true ) && (int) $row['size_bytes'] > 0 ) {
				$sizes[ (string) $row['storage'] ][ (int) $row['size_bytes'] ][] = (int) $row['id'];
			}
		}
		$missed = array();
		foreach ( $sizes as $storage => $files ) {
			foreach ( array_chunk( array_keys( $files ), Free_Library_Stored_Files_Table::CHUNK ) as $chunk ) {
				$marks = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
				foreach ( Free_Library_Stored_Files_Table::rows( "SELECT DISTINCT size_bytes FROM %i WHERE storage = %s AND state = 'missing' AND standing = 'used' AND is_folder = 0 AND size_bytes IN ({$marks})", Free_Library_Stored_Files_Table::name( 'stored_files' ), $storage, ...$chunk ) as $found ) {
					$missed += array_fill_keys( $files[ (int) $found['size_bytes'] ], true );
				}
			}
		}
		return $missed;
	}

	/**
	 * What the record alone rules out.
	 *
	 * @param array<string,mixed> $row Stored file row.
	 */
	private static function row( array $row ): string {
		if ( ! empty( $row['is_folder'] ) || 'working' === $row['standing'] ) {
			return 'working';
		}
		if ( 'present' !== $row['state'] ) {
			return array(
				'gone'    => 'deleted',
				'going'   => 'going',
				'leaving' => 'going',
			)[ $row['state'] ] ?? 'not_there';
		}
		if ( ! empty( $row['moving_to'] ) ) {
			return 'moving';
		}
		if ( 'server' === $row['storage'] ) {
			if ( is_multisite() && Free_Library_Local_Storage::is_protected_reference( (string) $row['file_key'] ) ) {
				return 'shared_folder';
			}
		} elseif ( 'bucket' === $row['storage'] ) {
			if ( is_multisite() ) {
				return 'shared_bucket';
			}
		} elseif ( 'google_drive' !== $row['storage'] ) {
			return 'media_library';
		} elseif ( 'library' !== $row['origin'] ) {
			return 'not_ours';
		}
		$standing = (string) $row['standing'];
		if ( 'unused' === $standing || 'trash' === $standing ) {
			return '';
		}
		return array(
			'aside' => 'aside',
			'new'   => 'fresh',
		)[ $standing ] ?? 'in_use';
	}

	/**
	 * Version rows by id.
	 *
	 * @param list<int> $ids Versions.
	 * @return array<int,object>
	 */
	private static function versions( array $ids ): array {
		$found = array();
		foreach ( array_chunk( $ids, Free_Library_Stored_Files_Table::CHUNK ) as $chunk ) {
			$marks = implode( ',', array_fill( 0, count( $chunk ), '%d' ) );
			foreach ( Free_Library_Stored_Files_Table::rows( "SELECT * FROM %i WHERE id IN ({$marks})", Free_Library_Stored_Files_Table::name( 'item_versions' ), ...$chunk ) as $row ) {
				$found[ (int) $row['id'] ] = (object) $row;
			}
		}
		return $found;
	}

	/**
	 * Whether the file trash has kept a version as long as it promised.
	 *
	 * @param object $version Version row.
	 */
	private static function expired( object $version ): bool {
		if ( ! class_exists( 'Free_Library_Item_File_Trash_State' ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-item-file-service.php';
		}
		$metadata = json_decode( (string) ( $version->source_metadata ?? '' ), true );
		$marker   = Free_Library_Item_File_Trash_State::validate_marker( is_array( $metadata ) ? ( $metadata['file_trash_v1'] ?? null ) : null, $version );
		return ! is_wp_error( $marker ) && Free_Library_Item_File_Trash_State::trash_expired( $marker );
	}

	/**
	 * A sentence for why a file may not be deleted.
	 *
	 * @param string $code Reason code.
	 */
	public static function sentence( string $code ): string {
		$reasons = array(
			'working'        => __( 'It is in a folder that the Library clears itself.', 'free-library' ),
			'deleted'        => __( 'It has been deleted.', 'free-library' ),
			'going'          => __( 'It is being deleted.', 'free-library' ),
			'not_there'      => __( 'It is not where it was, so there is nothing to delete.', 'free-library' ),
			'shared_folder'  => __( 'The sites of this network share the private folder, so nothing in it is deleted here.', 'free-library' ),
			'shared_bucket'  => Free_Library_Bucket_Storage::explain( 'shared_bucket' ),
			'media_library'  => __( 'It is in the Media Library, from which the Library never deletes.', 'free-library' ),
			'not_ours'       => __( 'Nothing records that the Library made this file in Google Drive, so it is never deleted there.', 'free-library' ),
			'aside'          => __( 'It has been set aside. Bring it back first.', 'free-library' ),
			'fresh'          => __( 'It arrived within the last day.', 'free-library' ),
			'in_use'         => __( 'Something uses it.', 'free-library' ),
			'unsaved_upload' => __( 'An upload that nobody has saved yet still names it.', 'free-library' ),
			'trash_kept'     => __( 'The file trash is still keeping it.', 'free-library' ),
			'maybe_moved'    => __( 'A work misses a file of exactly this size. Perhaps somebody moved or renamed it. Put it back, or give the work its file again, and look for stored files once more.', 'free-library' ),
			'unknown'        => __( 'It is no longer in the list.', 'free-library' ),
			'changed_since'  => __( 'It changed while you were choosing it.', 'free-library' ),
			'moving'              => __( 'It is being moved.', 'free-library' ),
			'move_media'          => __( 'It is in the Media Library, which WordPress looks after.', 'free-library' ),
			'move_unused'         => __( 'Nothing uses it, so there is nothing to move it for.', 'free-library' ),
			'move_other_use'      => __( 'Something other than the file of a version uses it, such as a cover, a subtitle or a course.', 'free-library' ),
			'move_there'          => __( 'It is already there.', 'free-library' ),
			'move_not_there'      => __( 'It is not where it was, so there is nothing to move.', 'free-library' ),
			'move_missing'        => __( 'The file is no longer where it was.', 'free-library' ),
			'move_unavailable'    => __( 'Its storage did not give the file. Try again when it answers.', 'free-library' ),
			'move_changed'        => __( 'It changed while it was being moved. Try again.', 'free-library' ),
			'move_not_whole'      => __( 'The copy did not match the file.', 'free-library' ),
			'move_no_space'       => __( 'There is not enough free space on the disk.', 'free-library' ),
			'move_too_large'      => __( 'The file is too large to encrypt with the memory this server allows.', 'free-library' ),
			'move_unreadable'     => __( 'The encrypted file could not be decrypted with the memory and the key this server has.', 'free-library' ),
			'move_type'           => __( 'The Library does not store files of this type.', 'free-library' ),
			'move_storage_failed' => __( 'The copy could not be stored. Check the storage settings and the server’s error log.', 'free-library' ),
			'move_interrupted'    => __( 'Storing the copy stopped unexpectedly each time. It may be too large for the time this server allows.', 'free-library' ),
			'move_unknown'        => __( 'The database did not say whether the change was made. Look for stored files again to see where the file is.', 'free-library' ),
			'move_private_drive'  => __( 'A private item cannot keep a plain file in Google Drive.', 'free-library' ),
			'move_no_drive'       => __( 'Google Drive is not connected.', 'free-library' ),
			'move_no_bucket'      => Free_Library_Bucket_Storage::explain( 'move_no_bucket' ),
		);
		return $reasons[ $code ] ?? $code;
	}
}
