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

		$judged = array();
		foreach ( $rows as $row ) {
			$id    = (int) $row['id'];
			$purge = array();
			$why   = self::row( $row );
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
			'shared_bucket'  => __( 'The sites of this network may share the bucket, so nothing in it is deleted here.', 'free-library' ),
			'media_library'  => __( 'It is in the Media Library, from which the Library never deletes.', 'free-library' ),
			'not_ours'       => __( 'Nothing records that the Library made this file in Google Drive, so it is never deleted there.', 'free-library' ),
			'aside'          => __( 'It has been set aside. Bring it back first.', 'free-library' ),
			'fresh'          => __( 'It arrived within the last day.', 'free-library' ),
			'in_use'         => __( 'Something uses it.', 'free-library' ),
			'unsaved_upload' => __( 'An upload that nobody has saved yet still names it.', 'free-library' ),
			'trash_kept'     => __( 'The file trash is still keeping it.', 'free-library' ),
			'unknown'        => __( 'It is no longer in the list.', 'free-library' ),
			'changed_since'  => __( 'It changed while you were choosing it.', 'free-library' ),
		);
		return $reasons[ $code ] ?? $code;
	}
}
