<?php
/**
 * Read the catalogue for what names each stored file (ADR-0197).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * A chunk of one table at a time, in id order. A file that no walk has seen is
 * recorded here and asked for afterwards.
 */
final class Free_Library_Stored_File_Uses {
	/** The tables that name files, and the rows read at once. */
	const TABLES = array(
		'items'                    => 500,
		'item_versions'            => 500,
		'authors'                  => 500,
		// A revision carries a whole course.
		'lms_projection_revisions' => 20,
		'lms_subtitle_revisions'   => 500,
	);
	/** Versions the courses are asked about at once. */
	const ASKED = 100;

	/**
	 * Recogniser of names.
	 *
	 * @var Free_Library_Stored_File_References
	 */
	private $references;

	/**
	 * Compose the recogniser.
	 */
	public function __construct() {
		$this->references = new Free_Library_Stored_File_References();
	}

	/**
	 * Read the next chunk.
	 *
	 * @param int                       $look   Number of the look.
	 * @param array{table?:int,id?:int} $cursor Where the last chunk ended.
	 * @return array{table:int,id:int}|null Where this one ended, or null when all is read.
	 */
	public function read( int $look, array $cursor ): ?array {
		$index  = (int) ( $cursor['table'] ?? 0 );
		$tables = array_keys( self::TABLES );
		if ( ! isset( $tables[ $index ] ) ) {
			return null;
		}
		$table = $tables[ $index ];
		$rows  = Free_Library_Stored_Files_Table::rows( 'SELECT * FROM %i WHERE id > %d ORDER BY id LIMIT %d', Free_Library_Stored_Files_Table::name( $table ), (int) ( $cursor['id'] ?? 0 ), self::TABLES[ $table ] );
		if ( ! $rows ) {
			return array(
				'table' => $index + 1,
				'id'    => 0,
			);
		}
		$this->record( $look, $table, $rows );
		return array(
			'table' => $index,
			'id'    => (int) end( $rows )['id'],
		);
	}

	/**
	 * Record what a chunk of rows names.
	 *
	 * @param int                       $look  Number of the look.
	 * @param string                    $table Table key.
	 * @param list<array<string,mixed>> $rows  Rows.
	 */
	private function record( int $look, string $table, array $rows ): void {
		$held   = 'item_versions' === $table ? $this->held_by_courses( $rows ) : array();
		$uses   = array();
		$create = array();
		$keys   = array();
		foreach ( $rows as $row ) {
			foreach ( $this->references->of_row( $table, $row ) as $found ) {
				$use                                        = $this->owned( $table, $row, $found['role'], $held );
				$use['look']                                = $look;
				$uses[]                                     = array( $found['storage'], $found['key'], $use );
				$keys[ $found['storage'] ][ $found['key'] ] = true;
				// The sites of a network share the private folder, and may share a bucket. Only the file of a version is surely this site's own; anything else may name another's.
				$foreign = 'file' !== $found['role'] && is_multisite() && Free_Library_Local_Storage::is_protected_reference( $found['key'] );
				if ( ! $found['known_only'] && ! $foreign ) {
					$create[ $found['storage'] . "\n" . $found['key'] ] = self::unseen( $found['storage'], $found['key'] );
				}
			}
		}
		if ( ! $uses ) {
			return;
		}
		Free_Library_Stored_Files_Table::save_files( array_values( $create ) );
		$ids = array();
		foreach ( $keys as $storage => $of_storage ) {
			// A key of digits only comes back from the array as a number.
			$ids[ $storage ] = Free_Library_Stored_Files_Table::ids( $storage, array_map( 'strval', array_keys( $of_storage ) ) );
		}
		$saved = array();
		foreach ( $uses as list( $storage, $key, $use ) ) {
			if ( isset( $ids[ $storage ][ $key ] ) ) {
				$use                           = array( 'file_id' => $ids[ $storage ][ $key ] ) + $use;
				$saved[ implode( ' ', $use ) ] = $use;
			}
		}
		Free_Library_Stored_Files_Table::save_uses( array_values( $saved ) );
	}

	/**
	 * A row for a file that is named and has not been seen.
	 *
	 * @param string $storage Storage.
	 * @param string $key     Key.
	 * @return array<string,mixed>
	 */
	private static function unseen( string $storage, string $key ): array {
		if ( 'bucket' === $storage ) {
			$relative = substr( $key, strlen( Free_Library_Local_Storage::BUCKET_SCHEME ) );
			$slash    = strrpos( $relative, '/' );
			return Free_Library_Stored_Files_Table::file(
				$storage,
				$key,
				array(
					'name'       => mb_substr( false === $slash ? $relative : substr( $relative, $slash + 1 ), 0, 255 ),
					'folder'     => false === $slash ? '' : substr( $relative, 0, $slash ),
					'visibility' => 'private',
				)
			);
		}
		if ( 'server' !== $storage ) {
			return Free_Library_Stored_Files_Table::file( $storage, $key, array( 'visibility' => 'media_library' === $storage ? 'public' : '' ) );
		}
		$private  = Free_Library_Local_Storage::is_protected_reference( $key );
		$relative = substr( $key, strlen( $private ? Free_Library_Local_Storage::PROTECTED_SCHEME : 'free-library/' ) );
		$slash    = strrpos( $relative, '/' );
		return Free_Library_Stored_Files_Table::file(
			$storage,
			$key,
			array(
				'name'       => false === $slash ? $relative : substr( $relative, $slash + 1 ),
				'folder'     => false === $slash ? '' : substr( $relative, 0, $slash ),
				'visibility' => $private ? 'private' : 'public',
			)
		);
	}

	/**
	 * Who names the file, and as what.
	 *
	 * @param string              $table Table key.
	 * @param array<string,mixed> $row   Row.
	 * @param string              $role  Role the field gives.
	 * @param array<int,int>      $held  Course by version that no item holds.
	 * @return array{owner_type:string,owner_id:int,version_id:int,role:string}
	 */
	private function owned( string $table, array $row, string $role, array $held ): array {
		$use = array(
			'owner_type' => 'item',
			'owner_id'   => (int) ( $row['id'] ?? 0 ),
			'version_id' => 0,
			'role'       => $role,
		);
		if ( 'authors' === $table ) {
			$use['owner_type'] = 'author';
		} elseif ( 'lms_projection_revisions' === $table ) {
			$use['owner_type'] = 'course';
			$use['owner_id']   = (int) $row['lms_course_id'];
		} elseif ( 'lms_subtitle_revisions' === $table ) {
			$use['owner_id'] = (int) $row['item_id'];
		} elseif ( 'item_versions' === $table ) {
			$id                = (int) $row['id'];
			$item_id           = (int) $row['item_id'];
			$status            = (string) $row['readiness_status'];
			$use['version_id'] = $id;
			$use['owner_id']   = $item_id;
			$gone              = array(
				'trashed'        => 'trash',
				'pending_delete' => 'leaving',
			)[ $status ] ?? null;
			if ( $item_id < 1 ) {
				$use['owner_type'] = null === $gone && isset( $held[ $id ] ) ? 'course' : 'library';
				$use['owner_id']   = 'course' === $use['owner_type'] ? $held[ $id ] : 0;
			}
			// What had been replaced already stays what it was.
			if ( 'original' === $role ) {
				return $use;
			}
			if ( null !== $gone ) {
				$use['role'] = $gone;
			} elseif ( $item_id < 1 && ! isset( $held[ $id ] ) ) {
				$use['role'] = 'upload';
			} elseif ( $item_id < 1 && 'file' === $role ) {
				$use['role'] = 'course';
			}
		}
		return $use;
	}

	/**
	 * Which versions without an item belong to a course, rather than being an
	 * upload that nobody has saved. Only the courses know what they kept, so
	 * they are asked, as the clearing of abandoned uploads does.
	 *
	 * @param list<array<string,mixed>> $rows Version rows.
	 * @return array<int,int> Course, or zero when unknown, by version.
	 */
	private function held_by_courses( array $rows ): array {
		$courses = array();
		foreach ( $rows as $row ) {
			if ( (int) $row['item_id'] > 0 || in_array( $row['readiness_status'], array( 'trashed', 'pending_delete' ), true ) ) {
				continue;
			}
			$metadata = json_decode( (string) $row['source_metadata'], true );
			$metadata = is_array( $metadata ) ? $metadata : array();

			$courses[ (int) $row['id'] ] = (int) ( $metadata['lms_course_id']
				?? $metadata['lms_upload_claim']['course_id']
				?? $metadata['lms_resource_copy_claim']['course_id']
				?? 0 );
		}
		$held = array();
		foreach ( array_chunk( array_keys( $courses ), self::ASKED ) as $ids ) {
			$answer = Free_Library_LMS_Authoring_Adapter::inspect_library_reference_deletion( $ids );
			// An answer that does not name the versions, or no answer, keeps them all.
			$named = 'allow' === $answer['decision'] ? array() : ( $answer['library_version_ids'] ? $answer['library_version_ids'] : $ids );
			// A replaced subtitle stays part of a course's history.
			$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
			foreach ( Free_Library_Stored_Files_Table::rows( "SELECT predecessor_version_id, successor_version_id FROM %i WHERE predecessor_version_id IN ({$marks}) OR successor_version_id IN ({$marks})", Free_Library_Stored_Files_Table::name( 'lms_subtitle_revisions' ), ...$ids, ...$ids ) as $receipt ) {
				$named[] = (int) $receipt['predecessor_version_id'];
				$named[] = (int) $receipt['successor_version_id'];
			}
			foreach ( array_intersect( $ids, $named ) as $id ) {
				$held[ $id ] = $courses[ $id ];
			}
		}
		return $held;
	}
}
