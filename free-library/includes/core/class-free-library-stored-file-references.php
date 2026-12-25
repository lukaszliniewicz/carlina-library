<?php
/**
 * Recognise the names of stored files in a row of the catalogue (ADR-0197).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Every text of a row is looked at, whatever its column or JSON field, so that a
 * field a later version adds still counts. A name that only may be a file (a
 * bare Drive id, a path without its root) counts when that file is recorded.
 */
final class Free_Library_Stored_File_References {
	/** A log of past operations: what it names is not thereby in use. */
	const SKIPPED = 'file_operation_receipts_v1';
	/** Fields that hold an attachment id. */
	const ATTACHMENTS = array( 'thumbnail_id', 'og_thumbnail_id', 'photo_id', 'og_photo_id', 'media_library_id' );
	/** Fields that hold a Drive file id, beside those ending in `_gdrive_id`. */
	const DRIVE_FIELDS = array( 'original_drive_id', 'canonical_drive_id', 'gdrive_file_id' );
	/** Which field says what kind of value another one holds. */
	const TYPED = array(
		'source_value'          => array( 'source_type' ),
		'original_source_value' => array( 'original_source_type' ),
		'provider_ref'          => array( 'provider', 'source_type' ),
	);
	/** Columns that may hold a public path without its `free-library/`. */
	const PATH_COLUMNS = array( 'thumbnail_path', 'og_image_path', 'photo_path', 'og_photo_path' );

	/**
	 * Host and path of the public upload folder, as a pattern.
	 *
	 * @var string
	 */
	private $url_pattern;

	/**
	 * What has been found in the row being read.
	 *
	 * @var list<array{storage:string,key:string,role:string,known_only:bool}>
	 */
	private $found = array();

	/**
	 * The table of the row being read.
	 *
	 * @var string
	 */
	private $table = '';

	/**
	 * Note where this site serves its public files.
	 */
	public function __construct() {
		$base = (string) wp_upload_dir( null, false )['baseurl'];
		$host = (string) preg_replace( '#^(?:https?:)?//([^/]*).*$#i', '$1', $base );
		$path = (string) preg_replace( '#^(?:https?:)?//[^/]*#i', '', $base );
		// Another site's address with the same path is not one of this Library's files.
		$this->url_pattern = '~(?<![A-Za-z0-9.:_-])(?:(?:https?:)?//' . preg_quote( $host, '~' ) . ')?' . preg_quote( $path, '~' ) . '/(free-library/[^\s"\'<>?#)\\\\]+)~i';
	}

	/**
	 * The files a row names.
	 *
	 * @param string              $table Table key.
	 * @param array<string,mixed> $row   Stored row.
	 * @return list<array{storage:string,key:string,role:string,known_only:bool}>
	 */
	public function of_row( string $table, array $row ): array {
		$this->table = $table;
		$this->found = array();
		foreach ( $row as $column => $value ) {
			$this->walk( $value, array( (string) $column ), $row );
		}
		return $this->found;
	}

	/**
	 * Go through a value and whatever JSON it holds.
	 *
	 * @param mixed        $value Value.
	 * @param list<string> $path  Column and fields that lead to it.
	 * @param array<mixed> $among The values beside it.
	 */
	private function walk( $value, array $path, array $among ): void {
		if ( is_string( $value ) && '' !== $value && ( '{' === $value[0] || '[' === $value[0] ) ) {
			$decoded = json_decode( $value, true );
			$value   = is_array( $decoded ) ? $decoded : $value;
		}
		if ( is_array( $value ) ) {
			foreach ( $value as $key => $inner ) {
				if ( self::SKIPPED !== $key ) {
					// A list's numbers say nothing about what it holds.
					$this->walk( $inner, is_int( $key ) ? $path : array_merge( $path, array( $key ) ), $value );
				}
			}
			return;
		}
		if ( is_string( $value ) || is_int( $value ) ) {
			$this->read( (string) $value, $path, $among );
		}
	}

	/**
	 * Recognise one text.
	 *
	 * @param string       $text  Text.
	 * @param list<string> $path  Column and fields that lead to it.
	 * @param array<mixed> $among The values beside it.
	 */
	private function read( string $text, array $path, array $among ): void {
		$field = (string) end( $path );
		$type  = '';
		foreach ( self::TYPED[ $field ] ?? array() as $beside ) {
			if ( is_string( $among[ $beside ] ?? null ) && '' !== $among[ $beside ] ) {
				$type = $among[ $beside ];
				break;
			}
		}
		if ( in_array( $field, self::ATTACHMENTS, true ) || 'media_library_id' === $type ) {
			if ( 1 === preg_match( '/^[1-9][0-9]{0,18}$/D', $text ) ) {
				$this->add( 'media_library', $text, $path );
			}
			return;
		}
		$is_id = 1 === preg_match( '/^[A-Za-z0-9._-]{1,255}$/D', $text );
		if ( $is_id && ( 'google_drive' === $type || in_array( $field, self::DRIVE_FIELDS, true ) || '_gdrive_id' === substr( $field, -10 ) ) ) {
			$this->add( 'google_drive', $text, $path );
			return;
		}
		if ( 0 === strpos( $text, Free_Library_Local_Storage::PROTECTED_SCHEME ) || 0 === strpos( $text, Free_Library_Local_Storage::BUCKET_SCHEME ) || 0 === strpos( $text, 'free-library/' ) ) {
			$this->add_server( $text, $path );
			return;
		}
		if ( $is_id ) {
			if ( strlen( $text ) >= 10 ) {
				$this->add( 'google_drive', $text, $path, true );
			}
			return;
		}
		if ( $this->read_within( $text, $path ) || false === strpos( $text, '/' ) || false !== strpos( $text, ':' ) ) {
			return;
		}
		$column = 1 === count( $path ) && ( in_array( $field, self::PATH_COLUMNS, true ) || 'local_file' === $type );
		$this->add_server( 'free-library/' . ltrim( $text, '/' ), $path, ! $column );
	}

	/**
	 * Find references and addresses inside a longer text.
	 *
	 * @param string       $text Text.
	 * @param list<string> $path Column and fields that lead to it.
	 * @return bool Whether any was found.
	 */
	private function read_within( string $text, array $path ): bool {
		$before = count( $this->found );
		// In HTML the address of a Drive file has &amp; between its parameters.
		$text = html_entity_decode( $text, ENT_QUOTES | ENT_HTML5, 'UTF-8' );
		if ( preg_match_all( '~(?:protected-local|bucket)://[^\s"\'<>)\\\\]+~', $text, $matches ) ) {
			foreach ( $matches[0] as $reference ) {
				$this->add_server( rtrim( $reference, '.,;:' ), $path );
			}
		}
		if ( preg_match_all( $this->url_pattern, $text, $matches ) ) {
			foreach ( $matches[1] as $reference ) {
				$this->add_server( rawurldecode( rtrim( $reference, '.,;:' ) ), $path );
			}
		}
		if ( preg_match_all( '~(?:(?:drive|docs)\.google\.com/[^\s"\'<>]*?(?:[?&]id=|/d/)|googleusercontent\.com/d/)([A-Za-z0-9_-]{10,255})~', $text, $matches ) ) {
			foreach ( $matches[1] as $file_id ) {
				$this->add( 'google_drive', $file_id, $path, true );
			}
		}
		return count( $this->found ) > $before;
	}

	/**
	 * Note a reference to the server or the bucket, unless it could not name a file.
	 *
	 * @param string       $reference  Reference.
	 * @param list<string> $path       Column and fields that lead to it.
	 * @param bool         $known_only Whether it counts only for a recorded file.
	 */
	private function add_server( string $reference, array $path, bool $known_only = false ): void {
		if ( strlen( $reference ) > 1000 || '/' === substr( $reference, -1 ) || 1 === preg_match( '#(?:^|/)\.\.(?:/|$)|[\x00-\x1f]#', $reference ) || 1 !== preg_match( '//u', $reference ) ) {
			return;
		}
		$this->add( Free_Library_Local_Storage::is_bucket_reference( $reference ) ? 'bucket' : 'server', $reference, $path, $known_only );
	}

	/**
	 * Note a name.
	 *
	 * @param string       $storage    Storage.
	 * @param string       $key        Key.
	 * @param list<string> $path       Column and fields that lead to it.
	 * @param bool         $known_only Whether it counts only for a recorded file.
	 */
	private function add( string $storage, string $key, array $path, bool $known_only = false ): void {
		$this->found[] = array(
			'storage'    => $storage,
			'key'        => $key,
			'role'       => $this->role( $path ),
			'known_only' => $known_only,
		);
	}

	/**
	 * What a field makes of the file it names.
	 *
	 * @param list<string> $path Column and fields that lead to the name.
	 */
	private function role( array $path ): string {
		if ( 'lms_projection_revisions' === $this->table ) {
			return 'course';
		}
		$field = (string) end( $path );
		if ( preg_grep( '/^prior_cover/', $path ) ) {
			return 'earlier_cover';
		}
		if ( in_array( 'subtitle_archive', $path, true ) ) {
			return 'subtitle_archive';
		}
		if ( 'original_source_value' === $field || ( 'original_drive_id' === $field && in_array( 'lms_document_upload', $path, true ) ) ) {
			return 'original';
		}
		if ( false !== strpos( $field, 'photo' ) ) {
			return 'photo';
		}
		if ( in_array( $field, array( 'thumbnail_path', 'og_image_path', 'thumbnail_id', 'og_thumbnail_id', 'thumbnail_gdrive_id' ), true )
			|| array_intersect( $path, array( 'cover_derivatives', 'periodical_cover_collage_v1' ) ) ) {
			return 'cover';
		}
		return 'item_versions' === $this->table && array( 'source_value' ) === $path ? 'file' : 'other';
	}
}
