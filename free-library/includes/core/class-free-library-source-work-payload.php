<?php
/**
 * The proposal of one work, built and encoded the same way by a scan and by a person.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Source_Canonical_JSON' ) ) {
	require_once __DIR__ . '/class-free-library-source-canonical-json.php';
}
if ( ! class_exists( 'Free_Library_Source_Work_Grouper' ) ) {
	require_once __DIR__ . '/class-free-library-source-work-grouper.php';
}

/**
 * Turn a grouped work and its catalogue matches into what is stored.
 */
final class Free_Library_Source_Work_Payload {
	/**
	 * Make the proposal of one work, as the store saves it.
	 *
	 * @param string                                 $folder  Path of the folder within the source.
	 * @param array<string,array<string,mixed>>      $files   Loaded files by object uuid.
	 * @param array<string,mixed>                    $work    Work, as the grouper gives it.
	 * @param list<array{item_id:int,reason:string}> $matches Catalogue matches.
	 * @return array<string,mixed> Payload without edits, with its kind.
	 */
	public static function build( string $folder, array $files, array $work, array $matches ): array {
		// An edited volume has no author to find.
		$credited    = ! empty( $work['fields']['authors'] ) || in_array( 'editor', array_column( $work['fields']['contributors'] ?? array(), 'role' ), true );
		$needs_check = 'file_name' === $work['origins']['title'] || ! $credited;
		$listed      = array();
		$duplicates  = array();
		foreach ( $work['files'] as $file ) {
			$uuid     = $file['object_uuid'];
			$listed[] = array(
				'object_uuid' => $uuid,
				'name'        => $files[ $uuid ]['name'],
				'format'      => $file['format'],
				'size_bytes'  => $file['size_bytes'],
				'reason_code' => $file['reason_code'],
			);
			if ( null !== $file['reason_code'] ) {
				$needs_check = true;
			}
			if ( null !== $files[ $uuid ]['duplicate_of'] ) {
				$duplicates[] = $files[ $uuid ]['duplicate_of'];
			}
		}

		// Only a work of nothing but copies is a duplicate; a copy that is in the catalogue says the most.
		$duplicate_of = null;
		if ( $listed && count( $duplicates ) === count( $listed ) ) {
			$duplicate_of = $duplicates[0];
			foreach ( $duplicates as $duplicate ) {
				if ( null !== $duplicate['item_id'] ) {
					$duplicate_of = $duplicate;
					break;
				}
			}
		}
		$kind = $work['kind'];
		if ( null !== $duplicate_of ) {
			$kind = 'duplicate_file';
		} elseif ( 'new_version' !== $kind && $matches ) {
			// A title alone may be another book's: that work stays new, for a person to look at.
			if ( 'title' === $matches[0]['reason'] ) {
				$needs_check = true;
			} else {
				$kind = 'known_work';
			}
		}

		return array(
			'schema'         => 1,
			'folder'         => $folder,
			'arrangement'    => $work['arrangement'],
			'item_id'        => $work['item_id'],
			'item_type'      => $work['item_type'],
			'fields'         => $work['fields'],
			'origins'        => $work['origins'],
			'file_title'     => $work['file_title'],
			'files'          => $listed,
			'metadata_files' => $work['metadata_files'],
			'cover'          => $work['cover'],
			'matches'        => $matches,
			'duplicate_of'   => $duplicate_of,
			'needs_check'    => $needs_check,
			'kind'           => $kind,
		);
	}

	/**
	 * SQL condition for a work whose files are all in formats that the Library does not take.
	 *
	 * Only the entries of `files` have a key `format`: text in the fields, in the edits or in the record
	 * of an imported list has its quotes escaped, and a work of an imported list has no files at all.
	 *
	 * @param string $column Payload column.
	 */
	public static function other_format_condition( string $column ): string {
		if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
			require_once dirname( __DIR__ ) . '/services/class-free-library-local-storage.php';
		}
		$condition = "INSTR( {$column}, '\"files\":[{\"' ) > 0";
		foreach ( array_intersect( Free_Library_Source_Work_Grouper::BOOK_FORMATS, Free_Library_Local_Storage::allowed_extensions() ) as $format ) {
			$condition .= " AND INSTR( {$column}, '\"format\":\"{$format}\"' ) = 0";
		}
		return $condition;
	}

	/**
	 * Encode a work's payload, leaving out what does not fit.
	 *
	 * The description goes first, then all but the title, files and folder and
	 * what the kind rests on: the item, the matches and the copied file.
	 *
	 * @param array<string,mixed>    $work Admitted work, or a stored payload.
	 * @param array<array-key,mixed> $edits Fields a person changed.
	 * @param bool                   $whole Refuse what does not fit instead of leaving something out.
	 * @return array<string,string> Result of the canonical encoder.
	 */
	public static function encode( array $work, array $edits, bool $whole = false ): array {
		unset( $work['kind'] );
		$work['edits'] = $edits;
		$encoded       = Free_Library_Source_Canonical_JSON::encode( $work );
		if ( $whole || 'payload_too_large' !== ( $encoded['reason'] ?? null ) ) {
			return $encoded;
		}
		unset( $work['fields']['description'], $work['origins']['description'] );
		$encoded = Free_Library_Source_Canonical_JSON::encode( $work );
		if ( 'payload_too_large' !== ( $encoded['reason'] ?? null ) ) {
			return $encoded;
		}
		$work['fields']         = array_intersect_key( $work['fields'], array( 'title' => true ) );
		$work['origins']        = array_intersect_key( $work['origins'], array( 'title' => true ) );
		$work['item_type']      = null;
		$work['metadata_files'] = array();
		$work['cover']          = null;
		$work['needs_check']    = true;
		return Free_Library_Source_Canonical_JSON::encode( $work );
	}
}
