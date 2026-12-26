<?php
/**
 * Taking in an edition made by machine, publishing it and listing those that wait (ADR-0209).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Item_File_Service' ) ) {
	require_once __DIR__ . '/class-free-library-item-file-service.php';
}
require_once __DIR__ . '/class-free-library-audio-signature.php';

/**
 * Whoever may edit the item may do all of this, by screen, REST or MCP. Nothing
 * here asks whether a person or a program is calling; that is only recorded.
 *
 * @phpstan-import-type EditionRow from Free_Library_Derived_Editions
 */
final class Free_Library_Edition_Service {
	/** Settings a program may record, as JSON and in number. */
	const MAX_SETTINGS_BYTES = 4096;
	const MAX_SETTINGS       = 40;

	/**
	 * Injected Drive client, or null for the configured one.
	 *
	 * @var mixed
	 */
	private $drive_api;

	/**
	 * Injected local storage, or null for the configured one.
	 *
	 * @var mixed
	 */
	private $local_storage;

	/**
	 * Borrowed for its rules about staged files and its rights check under lock.
	 *
	 * @var Free_Library_Item_File_Service
	 */
	private $files;

	/**
	 * Reads and checks the bytes of files.
	 *
	 * @var Free_Library_Item_File_Materializer
	 */
	private $materializer;

	/**
	 * No provider or filesystem work happens here.
	 *
	 * @param mixed $drive_api     Drive client for tests.
	 * @param mixed $local_storage Local storage for tests.
	 */
	public function __construct( $drive_api = null, $local_storage = null ) {
		$this->drive_api     = $drive_api;
		$this->local_storage = $local_storage;
		$this->files         = new Free_Library_Item_File_Service( $drive_api, $local_storage );
		$this->materializer  = new Free_Library_Item_File_Materializer(
			$drive_api,
			$local_storage,
			static function ( string $code, int $status, array $data = array() ): WP_Error {
				return self::error( $code, $status, $data );
			}
		);
	}

	/*
	 * Shapes.
	 */

	/**
	 * The fields of a new edition, checked and in the form they are kept in.
	 *
	 * @param mixed $data Untrusted input.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function normalize_attach( $data ) {
		if ( ! is_array( $data ) ) {
			return self::invalid( '' );
		}
		$unknown = array_diff( array_keys( $data ), array( 'kind', 'source_version_id', 'source_sha256', 'staged_version_id', 'sha256', 'made_with', 'language_code', 'label', 'file_name', 'key' ) );
		if ( $unknown ) {
			return self::error( 'edition_unknown_field', 400, array( 'field' => (string) reset( $unknown ) ) );
		}
		$kind = $data['kind'] ?? null;
		if ( Free_Library_Derived_Editions::KIND_TEXT !== $kind && Free_Library_Derived_Editions::KIND_AUDIO !== $kind ) {
			return self::invalid( 'kind' );
		}
		$clean = array( 'kind' => $kind );
		foreach ( array( 'source_version_id', 'staged_version_id' ) as $field ) {
			if ( ! is_int( $data[ $field ] ?? null ) || $data[ $field ] < 1 ) {
				return self::invalid( $field );
			}
			$clean[ $field ] = $data[ $field ];
		}
		foreach ( array( 'source_sha256', 'sha256' ) as $field ) {
			if ( ! is_string( $data[ $field ] ?? null ) || 1 !== preg_match( '/^[a-f0-9]{64}$/D', $data[ $field ] ) ) {
				return self::invalid( $field );
			}
			$clean[ $field ] = $data[ $field ];
		}
		$made_with = self::normalize_made_with( $data['made_with'] ?? null );
		if ( is_wp_error( $made_with ) ) {
			return $made_with;
		}
		// Listeners and rights holders may ask whose voice it is.
		if ( Free_Library_Derived_Editions::KIND_AUDIO === $kind && '' === $made_with['voice'] ) {
			return self::invalid( 'made_with.voice' );
		}
		$clean['made_with'] = $made_with;
		if ( ! is_string( $data['key'] ?? null ) || 1 !== preg_match( '/^[\x20-\x7E]{16,128}$/D', $data['key'] ) ) {
			return self::invalid( 'key' );
		}
		$clean['key'] = $data['key'];
		if ( array_key_exists( 'language_code', $data ) ) {
			$code = is_string( $data['language_code'] ) ? free_library_normalize_language_code( $data['language_code'], 'invalid value' ) : 'invalid value';
			if ( 'invalid value' === $code || strlen( $code ) > 35 ) {
				return self::invalid( 'language_code' );
			}
			$clean['language_code'] = $code;
		}
		if ( array_key_exists( 'label', $data ) ) {
			$label = self::text( $data['label'], 100 );
			if ( null === $label ) {
				return self::invalid( 'label' );
			}
			$clean['label'] = $label;
		}
		if ( array_key_exists( 'file_name', $data ) ) {
			if ( ! is_string( $data['file_name'] ) ) {
				return self::invalid( 'file_name' );
			}
			$clean['file_name'] = $data['file_name'];
		}
		return $clean;
	}

	/**
	 * The fields of a publication.
	 *
	 * @param mixed $data Untrusted input.
	 * @return array{rights:?array<string,mixed>}|WP_Error
	 */
	public static function normalize_publish( $data ) {
		if ( ! is_array( $data ) ) {
			return self::invalid( '' );
		}
		$unknown = array_diff( array_keys( $data ), array( 'rights' ) );
		if ( $unknown ) {
			return self::error( 'edition_unknown_field', 400, array( 'field' => (string) reset( $unknown ) ) );
		}
		if ( ! isset( $data['rights'] ) ) {
			return array( 'rights' => null );
		}
		$rights = Free_Library_Bibliography_Service::normalize_rights( $data['rights'] );
		return is_wp_error( $rights ) ? $rights : array( 'rights' => $rights );
	}

	/**
	 * What made the file.
	 *
	 * @param mixed $input Untrusted input.
	 * @return array<string,?string>|WP_Error Columns of the record.
	 */
	private static function normalize_made_with( $input ) {
		if ( ! is_array( $input ) || array_diff( array_keys( $input ), array( 'tool', 'version', 'model', 'voice', 'settings', 'made_at' ) ) ) {
			return self::invalid( 'made_with' );
		}
		$columns = array();
		foreach ( array(
			'tool'    => array( 'tool', 100 ),
			'version' => array( 'tool_version', 50 ),
			'model'   => array( 'model', 200 ),
			'voice'   => array( 'voice', 200 ),
		) as $field => list( $column, $length ) ) {
			$value = self::text( $input[ $field ] ?? '', $length );
			if ( null === $value || ( 'tool' === $field && '' === $value ) ) {
				return self::invalid( 'made_with.' . $field );
			}
			$columns[ $column ] = $value;
		}
		$settings = $input['settings'] ?? array();
		$settings = $settings instanceof stdClass ? (array) $settings : $settings;
		if ( ! is_array( $settings ) || count( $settings ) > self::MAX_SETTINGS || ( $settings && array_is_list( $settings ) )
			|| array_filter( $settings, static fn( $value ) => ! is_scalar( $value ) ) ) {
			return self::invalid( 'made_with.settings' );
		}
		$json = wp_json_encode( (object) $settings );
		if ( ! is_string( $json ) || strlen( $json ) > self::MAX_SETTINGS_BYTES ) {
			return self::invalid( 'made_with.settings' );
		}
		$columns['settings'] = $json;
		$columns['made_at']  = null;
		$made_at             = $input['made_at'] ?? '';
		if ( '' !== $made_at ) {
			if ( ! is_string( $made_at ) || 1 !== preg_match( '/^(\d{4})-(\d\d)-(\d\d)T([01]\d|2[0-3]):[0-5]\d(:[0-5]\d(\.\d{1,9})?)?(Z|[+-]\d\d:?\d\d)$/D', $made_at, $parts )
				|| ! checkdate( (int) $parts[2], (int) $parts[3], (int) $parts[1] ) ) {
				return self::invalid( 'made_with.made_at' );
			}
			$columns['made_at'] = gmdate( 'Y-m-d H:i:s', (int) strtotime( $made_at ) );
		}
		return $columns;
	}

	/**
	 * A short line of text, or null when it is not one.
	 *
	 * @param mixed $value  Raw value.
	 * @param int   $length Longest, in characters.
	 */
	private static function text( $value, int $length ): ?string {
		if ( ! is_string( $value ) ) {
			return null;
		}
		$value = trim( sanitize_text_field( $value ) );
		return mb_strlen( $value ) > $length ? null : $value;
	}

	/*
	 * Taking an edition in.
	 */

	/**
	 * Every check of attach() that needs neither file read, for previews that
	 * must not contact the storage.
	 *
	 * @param int   $item_id  Item.
	 * @param mixed $data     Untrusted input.
	 * @param int   $actor_id Who.
	 * @return array<string,mixed>|WP_Error
	 */
	public function preview_attach( int $item_id, $data, int $actor_id ) {
		$request = self::normalize_attach( $data );
		if ( is_wp_error( $request ) ) {
			return $request;
		}
		$item = $this->editable_item( $item_id, $actor_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$replay = $this->replay( $item, $request );
		if ( null !== $replay ) {
			return $replay;
		}
		$checked = $this->check_attach( $item, $request, $actor_id );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		return array(
			'dry_run'          => true,
			'replay'           => false,
			'content_revision' => (int) ( $item->content_revision ?? 1 ),
		);
	}

	/**
	 * Attach an uploaded EPUB or recording to an item as an edition that waits.
	 *
	 * @param int   $item_id  Item.
	 * @param mixed $data     Untrusted input.
	 * @param int   $actor_id Who.
	 * @param bool  $dry_run  Run every check and write nothing.
	 * @return array<string,mixed>|WP_Error
	 */
	public function attach( int $item_id, $data, int $actor_id, bool $dry_run = false ) {
		$request = self::normalize_attach( $data );
		if ( is_wp_error( $request ) ) {
			return $request;
		}
		$item = $this->editable_item( $item_id, $actor_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		$replay = $this->replay( $item, $request );
		if ( null !== $replay ) {
			return $replay;
		}
		$result = $this->take_in( $item, $request, $actor_id, $dry_run );
		if ( ! is_wp_error( $result ) ) {
			return $result;
		}
		// The same request may have been carried out while this one was working.
		// It then meets its own file attached, and is answered as a replay.
		$replay = $this->replay( $item, $request );
		return $replay ?? $result;
	}

	/**
	 * The checks, the reading of both files and the writing.
	 *
	 * @param object              $item     Item row.
	 * @param array<string,mixed> $request  Normalized request.
	 * @param int                 $actor_id Who.
	 * @param bool                $dry_run  Write nothing.
	 * @return array<string,mixed>|WP_Error
	 */
	private function take_in( object $item, array $request, int $actor_id, bool $dry_run ) {
		$checked = $this->check_attach( $item, $request, $actor_id );
		if ( is_wp_error( $checked ) ) {
			return $checked;
		}
		$source = $this->check_source_bytes( $checked['source'], (string) $request['source_sha256'] );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		if ( Free_Library_Derived_Editions::KIND_AUDIO === $request['kind'] ) {
			$materialized = $this->inspect_recording( $checked['staged'] );
		} else {
			$materialized = $this->materializer->materialize_epub( $checked['staged'] );
			if ( ! is_wp_error( $materialized ) ) {
				self::discard( $materialized );
			}
		}
		if ( is_wp_error( $materialized ) ) {
			return $materialized;
		}
		if ( ! hash_equals( (string) $request['sha256'], $materialized['sha256'] ) ) {
			return self::error( 'edition_hash_mismatch', 409 );
		}
		if ( $dry_run ) {
			return array(
				'dry_run'          => true,
				'replay'           => false,
				'content_revision' => (int) ( $item->content_revision ?? 1 ),
			);
		}
		return $this->write_attach( (int) $item->id, $request, $checked, $materialized['bytes'], $actor_id );
	}

	/**
	 * Size and hash of an uploaded recording, when its bytes are audio. The
	 * ceiling is the one the upload itself had on that way in.
	 *
	 * @param object $staged Version row.
	 * @return array{bytes:int,sha256:string}|WP_Error
	 */
	private function inspect_recording( object $staged ) {
		// A long book takes a while to hash, and longer to fetch first.
		if ( function_exists( 'set_time_limit' ) ) {
			// phpcs:ignore Squiz.PHP.DiscouragedFunctions.Discouraged, WordPress.PHP.NoSilencedErrors.Discouraged -- As for other large files.
			@set_time_limit( 0 );
		}
		$mime    = Free_Library_Audio_Signature::CONTENT_TYPES[ free_library_audio_format_for_version( $staged ) ] ?? '';
		$maximum = 'google_drive' === (string) $staged->source_type
			? apply_filters( 'free_library_max_resumable_provider_upload_bytes', 4 * GB_IN_BYTES, $mime )
			: apply_filters( 'free_library_max_server_upload_bytes', wp_max_upload_size(), $mime );
		return $this->materializer->inspect_audio( $staged, max( 1, (int) $maximum ) );
	}

	/**
	 * What an original is, as far as editions care: 'pdf', 'epub' or neither.
	 *
	 * @param object $version Version row.
	 */
	private static function source_format( object $version ): string {
		$type = strtolower( trim( (string) $version->file_type ) );
		if ( in_array( $type, array( 'pdf', 'application/pdf' ), true ) ) {
			return 'pdf';
		}
		return in_array( $type, array( 'epub', 'application/epub+zip', 'application/x-epub+zip' ), true ) ? 'epub' : '';
	}

	/**
	 * The rows are what the request says they are.
	 *
	 * @param object              $item     Item row.
	 * @param array<string,mixed> $request  Normalized request.
	 * @param int                 $actor_id Who.
	 * @param bool                $lock     Lock the rows for this transaction.
	 * @return array{source:object,staged:object,file_name:string}|WP_Error
	 */
	private function check_attach( object $item, array $request, int $actor_id, bool $lock = false ) {
		$item_id = (int) $item->id;
		$source  = $this->version( (int) $request['source_version_id'], $lock );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		if ( null === $source || (int) $source->item_id !== $item_id ) {
			return self::error( 'edition_source_not_found', 404 );
		}
		$audio  = Free_Library_Derived_Editions::KIND_AUDIO === $request['kind'];
		$format = self::source_format( $source );
		$own    = Free_Library_Derived_Editions::of_versions( array( (int) $source->id ) );
		if ( null === $own ) {
			return self::unavailable();
		}
		// A recording may be read from an edition, such as the e-book made from a scan. An e-book may not.
		if ( 'ready' !== (string) $source->readiness_status || Free_Library_Item_File_Service::version_is_superseded( $source )
			|| ( $audio ? '' === $format : 'pdf' !== $format || $own ) ) {
			return self::error( 'edition_source_unusable', 409 );
		}
		$staged = $this->version( (int) $request['staged_version_id'], $lock );
		if ( is_wp_error( $staged ) ) {
			return $staged;
		}
		if ( null === $staged ) {
			return self::error( 'library_staged_version_not_found', 404 );
		}
		$usable = $audio ? $this->files->check_staged_audio( $staged, $actor_id ) : $this->files->check_staged_epub( $staged, $actor_id );
		if ( is_wp_error( $usable ) ) {
			return $usable;
		}
		if ( self::has_public_address( $staged ) ) {
			return self::error( 'edition_upload_public', 409 );
		}
		$same = Free_Library_Derived_Editions::of_content( $item_id, 'sha256:' . $request['sha256'] );
		if ( null === $same ) {
			return self::unavailable();
		}
		foreach ( $same as $version_id => $record ) {
			$version = $this->version( (int) $version_id );
			if ( is_wp_error( $version ) ) {
				return $version;
			}
			// A purged file leaves its record behind until the daily sweep.
			if ( null !== $version && (int) $version->item_id === $item_id ) {
				return self::error(
					'edition_exists',
					409,
					array(
						'version_id' => (int) $version_id,
						'state'      => self::state( $version, $item_id ),
					)
				);
			}
		}
		$original  = Free_Library_Item_File_Service::uploaded_name( $staged );
		$expected  = $audio ? free_library_audio_format_for_version( $staged ) : 'epub';
		$file_name = Free_Library_Item_File_Service::normalize_filename( $request['file_name'] ?? $original, $expected, $original );
		if ( is_wp_error( $file_name ) ) {
			return $file_name;
		}
		return array(
			'source'    => $source,
			'staged'    => $staged,
			'file_name' => $file_name,
		);
	}

	/**
	 * Whether an uploaded file can be opened by its own address, past the
	 * Library: such an edition would not wait unseen. New uploads never are.
	 *
	 * @param object $staged Version row.
	 */
	private static function has_public_address( object $staged ): bool {
		$metadata = json_decode( (string) ( $staged->source_metadata ?? '' ), true );
		if ( 'google_drive' === (string) $staged->source_type && is_array( $metadata ) && true === ( $metadata['library_private'] ?? null ) ) {
			return false;
		}
		return is_wp_error( Free_Library_Media_Storage_Migration::assert_version_private_storage_safe( $staged ) );
	}

	/**
	 * Whether the original still has the bytes the program worked on. The
	 * cheapest way that says so for certain is taken.
	 *
	 * @param object $source Version row.
	 * @param string $sha256 Hash the caller saw.
	 * @return true|WP_Error
	 */
	private function check_source_bytes( object $source, string $sha256 ) {
		$hash = $this->cheap_hash( $source );
		if ( is_wp_error( $hash ) ) {
			return $hash;
		}
		if ( null === $hash ) {
			$hash = $this->recorded_hash( $source );
		}
		if ( is_wp_error( $hash ) ) {
			return $hash;
		}
		if ( null === $hash ) {
			$materialized = 'epub' === self::source_format( $source ) ? $this->materializer->materialize_epub( $source ) : $this->materializer->materialize_pdf( $source );
			if ( is_wp_error( $materialized ) ) {
				return self::source_error( $materialized );
			}
			self::discard( $materialized );
			$hash = $materialized['sha256'];
		}
		return hash_equals( $sha256, $hash ) ? true : self::error( 'edition_source_changed', 409 );
	}

	/**
	 * The hash of an unencrypted file, where the storage gives it without a copy.
	 *
	 * @param object $source Version row.
	 * @return string|WP_Error|null Null when this storage cannot say.
	 */
	private function cheap_hash( object $source ) {
		if ( (int) $source->is_encrypted > 0 ) {
			return null;
		}
		$type  = (string) $source->source_type;
		$value = (string) $source->source_value;
		try {
			if ( 'google_drive' === $type ) {
				/** @var Free_Library_Google_Drive_API $api The configured client, or a double. */
				$api = $this->drive_api ?? Free_Library_Google_Drive_API::instance();
				if ( ! $api->is_authorized() ) {
					return self::error( 'edition_source_unreadable', 503 );
				}
				$gone = false;
				$file = $api->get_file_details( $value, 'sha256Checksum,trashed', $gone );
				if ( $gone ) {
					return self::error( 'edition_source_unusable', 409 );
				}
				if ( is_wp_error( $file ) || ! is_object( $file ) ) {
					return self::error( 'edition_source_unreadable', 503 );
				}
				if ( $file->getTrashed() ) {
					return self::error( 'edition_source_unusable', 409 );
				}
				$sha = strtolower( (string) $file->getSha256Checksum() );
				return '' === $sha ? null : $sha;
			}
			if ( 'local_file' === $type && ! str_starts_with( $value, 'bucket://' ) ) {
				$path = ( $this->local_storage ?? new Free_Library_Local_Storage( false ) )->get_path( $value );
			} elseif ( 'media_library_id' === $type ) {
				$path = get_attached_file( (int) $value );
			} else {
				return null;
			}
			if ( ! is_string( $path ) || '' === $path || ! is_file( $path ) ) {
				return self::error( 'edition_source_unusable', 409 );
			}
			$sha = is_readable( $path ) ? hash_file( 'sha256', $path ) : false;
			return false === $sha ? self::error( 'edition_source_unreadable', 503 ) : $sha;
		} catch ( Throwable $error ) {
			return self::error( 'edition_source_unreadable', 503 );
		}
	}

	/**
	 * The hash of the file as it came, as its newest record of origin has it.
	 *
	 * @param object $source Version row.
	 * @return string|WP_Error|null Null when no record can be relied on.
	 */
	private function recorded_hash( object $source ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( 'SELECT content_hash, found_later FROM %i WHERE version_id = %d ORDER BY id DESC LIMIT 1', self::table( 'origins' ), (int) $source->id ), ARRAY_A );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return self::unavailable();
		}
		$row = $rows[0] ?? null;
		// A record made later from an encrypted file does not tell what was encrypted.
		if ( ! $row || ( (int) $row['found_later'] && (int) $source->is_encrypted > 0 )
			|| 1 !== preg_match( '/^sha256:([a-f0-9]{64})$/D', (string) $row['content_hash'], $found ) ) {
			return null;
		}
		return $found[1];
	}

	/**
	 * Write the edition: the uploaded row, its record and the item's revision.
	 *
	 * @param int                                                  $item_id  Item.
	 * @param array<string,mixed>                                  $request  Normalized request.
	 * @param array{source:object,staged:object,file_name:string} $before   Rows as they were when the files were read.
	 * @param int                                                  $bytes    Size of the result.
	 * @param int                                                  $actor_id Who.
	 * @return array<string,mixed>|WP_Error
	 */
	private function write_attach( int $item_id, array $request, array $before, int $bytes, int $actor_id ) {
		return $this->in_transaction(
			$item_id,
			$actor_id,
			function ( object $item ) use ( $request, $before, $bytes, $actor_id ) {
				global $wpdb;
				$replay = $this->replay( $item, $request );
				if ( null !== $replay ) {
					return $replay;
				}
				$locked = $this->check_attach( $item, $request, $actor_id, true );
				if ( is_wp_error( $locked ) ) {
					return $locked;
				}
				// The files that were read are still the files of these rows.
				foreach ( array( 'source', 'staged' ) as $which ) {
					foreach ( array( 'source_type', 'source_value', 'source_hash', 'is_encrypted' ) as $column ) {
						if ( (string) ( $locked[ $which ]->$column ?? '' ) !== (string) ( $before[ $which ]->$column ?? '' ) ) {
							return self::error( 'source' === $which ? 'edition_source_changed' : 'item_file_staged_changed', 409 );
						}
					}
				}
				$source = $locked['source'];
				$staged = $locked['staged'];
				$id     = (int) $staged->id;
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
				$attached = $wpdb->update(
					self::table( 'item_versions' ),
					array(
						'item_id'           => (int) $item->id,
						'is_primary'        => 0,
						'readiness_status'  => Free_Library_Derived_Editions::WAITING,
						'language_code'     => $request['language_code'] ?? (string) $source->language_code,
						'variant_label'     => $request['label'] ?? '',
						'original_filename' => $locked['file_name'],
					),
					array( 'id' => $id )
				);
				$added    = false !== $attached && Free_Library_Derived_Editions::add(
					array(
						'version_id'        => $id,
						'item_id'           => (int) $item->id,
						'request_hash'      => Free_Library_Derived_Editions::request_hash( (int) $item->id, (string) $request['key'] ),
						'kind'              => (string) $request['kind'],
						'source_version_id' => (int) $source->id,
						'source_format'     => self::source_format( $source ),
						'source_hash'       => 'sha256:' . $request['source_sha256'],
						'content_hash'      => 'sha256:' . $request['sha256'],
						'size_bytes'        => $bytes,
						'brought_at'        => gmdate( 'Y-m-d H:i:s' ),
						'brought_by'        => $actor_id,
						'brought_through'   => Free_Library_Derived_Editions::through(),
					) + $request['made_with']
				);
				if ( ! $added ) {
					return self::error( 'edition_write_failed', 500 );
				}
				// A contents list that was read from the upload goes on with it under its own name.
				$toc = Free_Library_Version_TOC_Rebind::locked( $staged, array( 'original_filename' => $locked['file_name'] ) );
				if ( is_wp_error( $toc ) ) {
					return $toc;
				}
				$revision = $this->next_revision( $item );
				if ( is_wp_error( $revision ) ) {
					return $revision;
				}
				$edition = $this->edition_of( $id, (int) $item->id );
				if ( is_wp_error( $edition ) ) {
					return $edition;
				}
				return array(
					'edition'          => $edition,
					'replay'           => false,
					'content_revision' => $revision,
				);
			}
		);
	}

	/**
	 * The answer to a key that was used before, or null for a new one.
	 *
	 * @param object              $item    Item row.
	 * @param array<string,mixed> $request Normalized request.
	 * @return array<string,mixed>|WP_Error|null
	 */
	private function replay( object $item, array $request ) {
		$item_id = (int) $item->id;
		$records = Free_Library_Derived_Editions::of_request( Free_Library_Derived_Editions::request_hash( $item_id, (string) $request['key'] ) );
		if ( null === $records ) {
			return self::unavailable();
		}
		$record = reset( $records );
		if ( ! $record ) {
			return null;
		}
		if ( (string) $record['kind'] !== $request['kind'] || (int) $record['source_version_id'] !== $request['source_version_id']
			|| (string) $record['source_hash'] !== 'sha256:' . $request['source_sha256'] || (string) $record['content_hash'] !== 'sha256:' . $request['sha256'] ) {
			return self::error( 'edition_key_used', 409 );
		}
		$edition = $this->edition_of( (int) $record['version_id'], $item_id );
		if ( is_wp_error( $edition ) ) {
			return $edition;
		}
		// Read again: the item's row may be older than the edition.
		$current = $this->item( $item_id );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		return array(
			'edition'          => $edition,
			'replay'           => true,
			'content_revision' => (int) ( $current->content_revision ?? 1 ),
		);
	}

	/*
	 * Publishing.
	 */

	/**
	 * Offer a waiting edition to readers.
	 *
	 * @param int   $item_id    Item.
	 * @param int   $version_id Edition.
	 * @param mixed $data       Untrusted input.
	 * @param int   $actor_id   Who.
	 * @param bool  $dry_run    Run every check and write nothing.
	 * @return array<string,mixed>|WP_Error
	 */
	public function publish( int $item_id, int $version_id, $data, int $actor_id, bool $dry_run = false ) {
		$request = self::normalize_publish( $data );
		if ( is_wp_error( $request ) ) {
			return $request;
		}
		$item = $this->editable_item( $item_id, $actor_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( $dry_run ) {
			return $this->publish_locked( $item, $version_id, $request['rights'], $actor_id, true );
		}
		$result = $this->in_transaction(
			$item_id,
			$actor_id,
			fn( object $locked ) => $this->publish_locked( $locked, $version_id, $request['rights'], $actor_id, false )
		);
		if ( ! is_wp_error( $result ) && $result['changed'] ) {
			if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
				free_library_bump_public_cache_version();
			}
		}
		return $result;
	}

	/**
	 * Check a publication and, unless it is a dry run, write it.
	 *
	 * @param object                   $item       Item row, locked when it writes.
	 * @param int                      $version_id Edition.
	 * @param array<string,mixed>|null $given      Rights in the request.
	 * @param int                      $actor_id   Who.
	 * @param bool                     $dry_run    Write nothing.
	 * @return array<string,mixed>|WP_Error
	 */
	private function publish_locked( object $item, int $version_id, ?array $given, int $actor_id, bool $dry_run ) {
		global $wpdb;
		$item_id = (int) $item->id;
		$records = Free_Library_Derived_Editions::of_versions( array( $version_id ) );
		if ( null === $records ) {
			return self::unavailable();
		}
		$version = $this->version( $version_id, ! $dry_run );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( ! isset( $records[ $version_id ] ) || null === $version || (int) $version->item_id !== $item_id ) {
			return self::error( 'edition_not_found', 404 );
		}
		$status = (string) $version->readiness_status;
		if ( 'trashed' === $status ) {
			return self::error( 'edition_discarded', 409 );
		}
		$revision = (int) ( $item->content_revision ?? 1 );
		$changed  = Free_Library_Derived_Editions::WAITING === $status;
		$extra    = null;
		$stated   = Free_Library_Bibliography_Service::rights_from_extra( $item->extra_data ?? null );
		if ( null !== $stated && null !== $given ) {
			foreach ( array( 'basis', 'from', 'date', 'note' ) as $field ) {
				if ( (string) ( $given[ $field ] ?? '' ) !== $stated[ $field ] ) {
					return self::error( 'edition_rights_stated', 409 );
				}
			}
		}
		if ( $changed && null === $stated ) {
			if ( null === $given || '' === $given['basis'] ) {
				return self::error( 'edition_rights_missing', 409 );
			}
			$extra = Free_Library_Bibliography_Service::extra_with_rights( $item->extra_data ?? null, $given, $actor_id );
			if ( is_wp_error( $extra ) ) {
				return $extra;
			}
		}
		if ( $changed && ! $dry_run ) {
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
			$ready = $wpdb->update( self::table( 'item_versions' ), array( 'readiness_status' => 'ready' ), array( 'id' => $version_id ) );
			// An edition back from the trash may be published again by the same
			// person within a second, which changes no row and is no failure.
			if ( false === $ready || ( ! Free_Library_Derived_Editions::published( $version_id, $actor_id ) && self::query_failed() ) ) {
				return self::error( 'edition_write_failed', 500 );
			}
			$revision = $this->next_revision( $item, null === $extra ? array() : array( 'extra_data' => $extra ) );
			if ( is_wp_error( $revision ) ) {
				return $revision;
			}
		}
		$edition = $this->edition_of( $version_id, $item_id );
		if ( is_wp_error( $edition ) ) {
			return $edition;
		}
		return array(
			'edition'          => $edition,
			'changed'          => $changed,
			'content_revision' => $revision,
		) + ( $dry_run ? array( 'dry_run' => true ) : array() );
	}

	/*
	 * The list.
	 */

	/**
	 * Editions that wait, of items this person may edit, newest first.
	 *
	 * @param int $page     Page, from 1.
	 * @param int $per_page Rows in a page.
	 * @param int $actor_id Who.
	 * @return array<string,mixed>|WP_Error
	 */
	public function waiting( int $page, int $per_page, int $actor_id ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own tables.
		$found = $wpdb->get_results( $wpdb->prepare( 'SELECT e.version_id, v.item_id FROM %i e INNER JOIN %i v ON v.id = e.version_id WHERE v.readiness_status = %s AND v.item_id > 0 ORDER BY e.brought_at DESC, e.version_id DESC', self::table( 'derived_editions' ), self::table( 'item_versions' ), Free_Library_Derived_Editions::WAITING ), ARRAY_A );
		if ( ! is_array( $found ) || '' !== (string) $wpdb->last_error ) {
			return self::unavailable();
		}
		$items = $this->rows_by_id( 'items', array_column( $found, 'item_id' ) );
		if ( null === $items ) {
			return self::unavailable();
		}
		$allowed = array_filter(
			$items,
			static fn( object $item ) => Free_Library_Doctor::shown( $item ) && free_library_user_can_edit_item( $item, array(), $actor_id )
		);
		$found   = array_values( array_filter( $found, static fn( array $row ) => isset( $allowed[ (int) $row['item_id'] ] ) ) );
		$total   = count( $found );
		$shown   = array_slice( $found, ( $page - 1 ) * $per_page, $per_page );
		$rows    = $this->list_rows( $shown, $allowed );
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		return array(
			'total' => $total,
			'page'  => $page,
			'pages' => (int) ceil( $total / $per_page ),
			'rows'  => $rows,
		);
	}

	/**
	 * One page of the list.
	 *
	 * @param list<array<string,mixed>> $shown Version and item of each row.
	 * @param array<int,object>         $items Items by ID.
	 * @return list<array<string,mixed>>|WP_Error
	 */
	private function list_rows( array $shown, array $items ) {
		global $wpdb;
		if ( ! $shown ) {
			return array();
		}
		$ids      = array_map( 'intval', array_column( $shown, 'version_id' ) );
		$records  = Free_Library_Derived_Editions::of_versions( $ids );
		$versions = $this->rows_by_id( 'item_versions', $ids );
		$sources  = null === $records ? null : $this->rows_by_id( 'item_versions', array_column( $records, 'source_version_id' ) );
		$parents  = $this->rows_by_id( 'items', array_map( static fn( array $row ) => $items[ (int) $row['item_id'] ]->parent_id ?? 0, $shown ) );
		$item_ids = array_values( array_unique( array_map( 'intval', array_column( $shown, 'item_id' ) ) ) );
		$marks    = implode( ',', array_fill( 0, count( $item_ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholders only, over the plugin's own tables.
		$types = $wpdb->get_results( $wpdb->prepare( "SELECT r.item_id, t.slug, t.name FROM %i r INNER JOIN %i t ON t.term_id = r.term_id WHERE t.taxonomy = 'type' AND r.item_id IN ({$marks}) ORDER BY t.term_id", self::table( 'term_relationships' ), self::table( 'terms' ), ...$item_ids ), ARRAY_A );
		if ( null === $records || null === $versions || null === $sources || null === $parents || ! is_array( $types ) || '' !== (string) $wpdb->last_error ) {
			return self::unavailable();
		}
		$type_of = array();
		foreach ( $types as $type ) {
			$type_of[ (int) $type['item_id'] ] ??= array(
				'slug' => (string) $type['slug'],
				'name' => Free_Library_Stored_Text::read( $type['name'] ),
			);
		}
		$rows = array();
		foreach ( $shown as $row ) {
			$item   = $items[ (int) $row['item_id'] ];
			$record = $records[ (int) $row['version_id'] ];
			$rows[] = array(
				'item'    => Free_Library_Doctor::item_summary( $item, $type_of[ (int) $item->id ] ?? array(), $parents[ (int) $item->parent_id ] ?? null, Free_Library_Doctor::CHECKS['no_file'][1] ) + array(
					'content_revision' => (int) ( $item->content_revision ?? 1 ),
					'rights'           => Free_Library_Bibliography_Service::rights_from_extra( $item->extra_data ?? null ),
				),
				'edition' => self::edition( $record, (int) $item->id, $versions[ (int) $row['version_id'] ], $sources[ (int) $record['source_version_id'] ] ?? null ),
			);
		}
		return $rows;
	}

	/*
	 * Reading.
	 */

	/**
	 * The edition as those who may edit the item see it.
	 *
	 * @param int $version_id Version with a record.
	 * @param int $item_id    Item asked about.
	 * @return array<string,mixed>|WP_Error
	 */
	private function edition_of( int $version_id, int $item_id ) {
		$records = Free_Library_Derived_Editions::of_versions( array( $version_id ) );
		$record  = $records[ $version_id ] ?? null;
		$version = $this->version( $version_id );
		if ( null === $record || is_wp_error( $version ) ) {
			return self::unavailable();
		}
		$source = $this->version( (int) $record['source_version_id'] );
		if ( is_wp_error( $source ) ) {
			return $source;
		}
		return self::edition( $record, $item_id, $version, $source );
	}

	/**
	 * Put the pieces of an edition together.
	 *
	 * @param EditionRow  $record  Record.
	 * @param int         $item_id Item.
	 * @param object|null $version Its version, or null when it has been purged.
	 * @param object|null $source  The version it was made from, or null when that is gone.
	 * @return array<string,mixed>
	 */
	private static function edition( array $record, int $item_id, ?object $version, ?object $source ): array {
		if ( null !== $version && (int) $version->item_id !== $item_id ) {
			$version = null;
		}
		$format = 'epub';
		if ( Free_Library_Derived_Editions::KIND_AUDIO === (string) $record['kind'] ) {
			$format = null === $version ? '' : free_library_audio_format_for_version( $version );
		}
		return array(
			'version_id' => (int) $record['version_id'],
			'item_id'    => $item_id,
			'state'      => self::state( $version, $item_id ),
			'file'       => array(
				'name'          => (string) ( $version->original_filename ?? '' ),
				'format'        => $format,
				'language_code' => (string) ( $version->language_code ?? '' ),
				'label'         => (string) ( $version->variant_label ?? '' ),
			),
		) + Free_Library_Derived_Editions::for_editors( $record ) + array(
			'source' => array(
				'version_id' => (int) $record['source_version_id'],
				'name'       => (string) ( $source->original_filename ?? '' ),
				'there'      => null !== $source && (int) $source->item_id > 0 && 'trashed' !== (string) $source->readiness_status,
			),
		);
	}

	/**
	 * What has become of an edition.
	 *
	 * @param object|null $version Its version.
	 * @param int         $item_id Item it belongs to.
	 */
	private static function state( ?object $version, int $item_id ): string {
		if ( null === $version || (int) $version->item_id !== $item_id || 'trashed' === (string) $version->readiness_status ) {
			return 'discarded';
		}
		if ( Free_Library_Derived_Editions::WAITING === (string) $version->readiness_status ) {
			return 'waiting';
		}
		return Free_Library_Version_Withdrawal::is_withdrawn( $version ) ? 'withdrawn' : 'published';
	}

	/**
	 * The item, when this person may edit it.
	 *
	 * @param int $item_id  Item.
	 * @param int $actor_id Who.
	 * @return object|WP_Error
	 */
	private function editable_item( int $item_id, int $actor_id ) {
		$writable = free_library_assert_item_library_writable( $item_id );
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}
		if ( $actor_id < 1 || ! free_library_user_can_edit_item( $item_id, array(), $actor_id ) ) {
			return self::error( 'rest_forbidden', 403 );
		}
		return $this->item( $item_id );
	}

	/**
	 * The item's row.
	 *
	 * @param int $item_id Item.
	 * @return object|WP_Error
	 */
	private function item( int $item_id ) {
		$items = $this->rows_by_id( 'items', array( $item_id ) );
		if ( null === $items ) {
			return self::unavailable();
		}
		return $items[ $item_id ] ?? self::error( 'rest_item_not_found', 404 );
	}

	/**
	 * One version row.
	 *
	 * @param int  $version_id Version.
	 * @param bool $lock       Lock it for this transaction.
	 * @return object|WP_Error|null
	 */
	private function version( int $version_id, bool $lock = false ) {
		global $wpdb;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- The plugin's own table; the suffix is fixed.
		$row = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE id = %d' . ( $lock ? ' FOR UPDATE' : '' ), self::table( 'item_versions' ), $version_id ) );
		return '' !== (string) $wpdb->last_error ? self::unavailable() : ( $row ? $row : null );
	}

	/**
	 * Rows of one table by their IDs.
	 *
	 * @param string       $table Table name without prefix.
	 * @param array<mixed> $ids   IDs.
	 * @return array<int,object>|null Null when they could not be read.
	 */
	private function rows_by_id( string $table, array $ids ): ?array {
		global $wpdb;
		$ids = array_values( array_unique( array_filter( array_map( 'intval', $ids ) ) ) );
		if ( ! $ids ) {
			return array();
		}
		$marks = implode( ',', array_fill( 0, count( $ids ), '%d' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Placeholders only, over the plugin's own table.
		$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i WHERE id IN ({$marks})", self::table( $table ), ...$ids ) );
		if ( ! is_array( $rows ) || '' !== (string) $wpdb->last_error ) {
			return null;
		}
		$by_id = array();
		foreach ( $rows as $row ) {
			$by_id[ (int) $row->id ] = $row;
		}
		return $by_id;
	}

	/*
	 * Writing.
	 */

	/**
	 * Run a write under the item's lock, in one transaction.
	 *
	 * @param int      $item_id  Item.
	 * @param int      $actor_id Who.
	 * @param callable $write    Receives the locked item; its answer or error is returned.
	 * @return array<string,mixed>|WP_Error
	 */
	private function in_transaction( int $item_id, int $actor_id, callable $write ) {
		$lock = Free_Library_Item_File_Transaction_Guard::acquire_item_lock( $item_id );
		if ( is_wp_error( $lock ) ) {
			return $lock;
		}
		$begun = Free_Library_Item_File_Transaction_Guard::begin_transaction();
		if ( is_wp_error( $begun ) ) {
			return Free_Library_Item_File_Transaction_Guard::abort( false, $item_id, $begun );
		}
		try {
			$auth   = $this->files->authorize_item_locked( $item_id, $actor_id );
			$result = is_wp_error( $auth ) ? $auth : $write( $auth['item'] );
		} catch ( Throwable $error ) {
			$result = self::error( 'edition_write_failed', 500 );
		}
		if ( is_wp_error( $result ) ) {
			return Free_Library_Item_File_Transaction_Guard::abort( true, $item_id, $result );
		}
		$committed = Free_Library_Item_File_Transaction_Guard::commit_transaction();
		Free_Library_Item_File_Transaction_Guard::release_item_lock( $item_id );
		return is_wp_error( $committed ) ? $committed : $result;
	}

	/**
	 * Move the item's revision on, so that a form opened before cannot save over
	 * what was done here.
	 *
	 * @param object               $item    Locked item row.
	 * @param array<string,string> $columns Other columns to write with it.
	 * @return int|WP_Error The new revision.
	 */
	private function next_revision( object $item, array $columns = array() ) {
		global $wpdb;
		$current = (int) ( $item->content_revision ?? 1 );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The plugin's own table.
		$written = $wpdb->update(
			self::table( 'items' ),
			$columns + array( 'content_revision' => $current + 1 ),
			array(
				'id'               => (int) $item->id,
				'content_revision' => $current,
			)
		);
		return 1 === $written ? $current + 1 : self::error( 'edition_write_failed', 500 );
	}

	/*
	 * Small things.
	 */

	/**
	 * The name of one of the plugin's tables.
	 *
	 * @param string $name Short name.
	 */
	private static function table( string $name ): string {
		return (string) Free_Library_Database::instance()->get_table_name( $name );
	}

	/** Whether the last statement failed, as against changing no row. */
	private static function query_failed(): bool {
		global $wpdb;
		return '' !== (string) $wpdb->last_error;
	}

	/**
	 * Remove a temporary copy.
	 *
	 * @param array{path:string,own:bool} $materialized Result of the materializer.
	 */
	private static function discard( array $materialized ): void {
		if ( $materialized['own'] && is_file( $materialized['path'] ) ) {
			wp_delete_file( $materialized['path'] );
		}
	}

	/**
	 * Why the original could not be read, in the words of this command.
	 *
	 * @param WP_Error $error Error of the materializer.
	 */
	private static function source_error( WP_Error $error ): WP_Error {
		$data   = $error->get_error_data();
		$status = is_array( $data ) ? (int) ( $data['status'] ?? 500 ) : 500;
		if ( $status >= 500 ) {
			return self::error( 'edition_source_unreadable', 503 );
		}
		// A file that is too large to read keeps its reason.
		return 413 === $status ? $error : self::error( 'edition_source_unusable', 409 );
	}

	/** A value of the request is missing or not valid. */
	private static function invalid( string $field ): WP_Error {
		return self::error( 'edition_invalid_request', 400, '' === $field ? array() : array( 'field' => $field ) );
	}

	/** A read failed: that is never an empty answer. */
	private static function unavailable(): WP_Error {
		return self::error( 'editions_unavailable', 503 );
	}

	/**
	 * A refusal with its stable code.
	 *
	 * @param string                 $code   Code.
	 * @param int                    $status HTTP status.
	 * @param array<array-key,mixed> $data   Further detail.
	 */
	private static function error( string $code, int $status, array $data = array() ): WP_Error {
		$messages = array(
			'edition_invalid_request'          => __( 'The request is incomplete or a value in it is not valid. Check what you typed.', 'free-library' ),
			'edition_unknown_field'            => __( 'The request has a field that this command does not know.', 'free-library' ),
			'edition_key_used'                 => __( 'This key was already used for another edition. Choose a new one.', 'free-library' ),
			'edition_source_not_found'         => __( 'The original file is not a file of this item.', 'free-library' ),
			'edition_source_unusable'          => __( 'An edition cannot be made from this file. An e-book is made from a PDF, a recording from a PDF or an EPUB, and the item has to still have it.', 'free-library' ),
			'edition_upload_public'            => __( 'The uploaded file can be opened by its own address, so readers could see it before it is published. Upload it to the Library again.', 'free-library' ),
			'edition_source_changed'           => __( 'The original file has changed since the edition was made from it.', 'free-library' ),
			'edition_source_unreadable'        => __( 'The original file could not be read just now. Try again in a moment.', 'free-library' ),
			'library_staged_version_not_found' => __( 'The staged file was not found.', 'free-library' ),
			'edition_exists'                   => __( 'This item already has this file as an edition. Look among its files and in its trash.', 'free-library' ),
			'edition_hash_mismatch'            => __( 'The uploaded file is not the one the request describes. Upload it again.', 'free-library' ),
			'edition_not_found'                => __( 'This item has no such edition.', 'free-library' ),
			'edition_discarded'                => __( 'This edition is in the trash. Restore it before you publish it.', 'free-library' ),
			'edition_rights_missing'           => __( 'State by what right the Library may publish this before you publish it.', 'free-library' ),
			'edition_rights_stated'            => __( 'The item already states its rights. Change them with the item’s details.', 'free-library' ),
			'editions_unavailable'             => __( 'The editions could not be read just now. Try again in a moment.', 'free-library' ),
			'rest_item_not_found'              => __( 'The item was not found.', 'free-library' ),
			'rest_forbidden'                   => __( 'You do not have permission to edit this item.', 'free-library' ),
			'item_file_invalid_audio'          => __( 'The uploaded file is not a recording. Upload an MP3, M4A, M4B, Ogg, WAV or FLAC file.', 'free-library' ),
			'item_file_size_limit'             => __( 'This file is too large.', 'free-library' ),
		);
		return new WP_Error( $code, $messages[ $code ] ?? __( 'The file command could not be completed.', 'free-library' ), array_merge( array( 'status' => $status ), $data ) );
	}
}
