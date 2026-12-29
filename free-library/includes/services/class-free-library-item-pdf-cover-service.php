<?php
/**
 * Generate and attach a PDF cover for one Library item.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Generate and attach the first page cover for one already-ready Drive PDF.
 *
 * This service deliberately owns the narrow provider/file boundary for the
 * item-pdf-cover operation.  It is not a general media resolver and is only
 * constructed by an explicit REST/MCP call.
 */
class Free_Library_Item_PDF_Cover_Service {

	const PROVENANCE_KEY   = 'item_pdf_cover_v1';
	const MAX_SOURCE_BYTES = 104857600;

	/**
	 * Injected Drive API value, resolved lazily when absent.
	 *
	 * @var mixed
	 */
	protected mixed $google_drive_api = null;

	/**
	 * Injected item-writer value, constructed lazily when absent.
	 *
	 * @var mixed
	 */
	protected mixed $item_write_service = null;

	/**
	 * Injected local-storage value, constructed lazily when absent.
	 *
	 * @var mixed
	 */
	protected mixed $local_storage = null;

	/**
	 * Capture the optional injected dependency values.
	 *
	 * @param mixed $google_drive_api Injectable Drive API value; runtime duck typing is retained.
	 * @param mixed $item_write_service Injectable item writer value; runtime duck typing is retained.
	 * @param mixed $local_storage Injectable local storage value; runtime duck typing is retained.
	 */
	public function __construct( mixed $google_drive_api = null, mixed $item_write_service = null, mixed $local_storage = null ) {
		$this->google_drive_api   = $google_drive_api;
		$this->item_write_service = $item_write_service;
		$this->local_storage      = $local_storage;
	}

	/**
	 * Execute one strict item/version cover operation.
	 *
	 * @param mixed $input Raw REST/MCP data or a request-like object.
	 * @return array{item_id:int,version_id:int,cover_state:'attached'|'already_attached',content_revision:int,recovered?:true}|WP_Error
	 */
	public function execute( mixed $input ): array|WP_Error {
		if ( is_object( $input ) && method_exists( $input, 'get_params' ) ) {
			$input = $input->get_params();
		}
		$arguments = $this->normalize_input( $input );
		if ( is_wp_error( $arguments ) ) {
			return $arguments;
		}

		global $wpdb;
		$db             = Free_Library_Database::instance();
		$items_table    = $db->get_table_name( 'items' );
		$versions_table = $db->get_table_name( 'item_versions' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier comes from the canonical database map; the item ID is prepared.
		$item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d", $arguments['item_id'] ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->error( 'item_pdf_cover_database_unavailable', 500 );
		}
		if ( ! $item ) {
			// Use the canonical Library ownership boundary for its established
			// missing-item error shape rather than inventing a second one.
			$writable = free_library_assert_item_library_writable( $arguments['item_id'] );
			return is_wp_error( $writable ) ? $writable : $this->error( 'rest_item_not_found', 404 );
		}

		$writable = free_library_assert_item_library_writable( $item );
		if ( is_wp_error( $writable ) ) {
			return $writable;
		}

		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier comes from the canonical database map; the version ID is prepared.
		$version = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$versions_table} WHERE id = %d", $arguments['version_id'] ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->error( 'item_pdf_cover_database_unavailable', 500 );
		}
		if ( ! $version ) {
			return $this->error( 'library_version_not_found', 404 );
		}
		if ( (int) ( $version->item_id ?? 0 ) !== $arguments['item_id'] ) {
			return $this->error( 'library_version_item_mismatch', 409 );
		}

		$version_check = $this->validate_version( $version );
		if ( is_wp_error( $version_check ) ) {
			return $version_check;
		}

		$extra = $this->decode_extra_data( $item->extra_data ?? null );
		if ( is_wp_error( $extra ) ) {
			return $extra;
		}
		$fingerprint = self::version_source_fingerprint( $arguments['item_id'], $arguments['version_id'], $version );
		$has_cover   = $this->item_has_cover( $item );
		if ( $has_cover && $this->matching_provenance( $extra, $arguments['version_id'], $fingerprint, $item ) ) {
			return $this->success( $arguments['item_id'], $arguments['version_id'], 'already_attached', $this->item_revision( $item ) );
		}
		if ( $has_cover ) {
			return $this->error( 'item_pdf_cover_conflict', 409 );
		}

		$current_revision = $this->item_revision( $item );
		if ( $arguments['expected_revision'] !== $current_revision ) {
			return new WP_Error(
				'item_revision_conflict',
				__( 'The item was changed by another editor.', 'free-library' ),
				array(
					'status'            => 409,
					'expected_revision' => $current_revision,
				)
			);
		}

		$provenance                    = array(
			'version_id'  => $arguments['version_id'],
			'fingerprint' => $fingerprint,
		);
		$extra[ self::PROVENANCE_KEY ] = $provenance;

		$api = $this->drive_api();
		if ( ! $api || ! method_exists( $api, 'is_authorized' ) || ! method_exists( $api, 'get_file_details' ) || ! method_exists( $api, 'download_file_to_path_bounded' ) ) {
			return $this->error( 'item_pdf_cover_provider_unavailable', 503 );
		}
		try {
			if ( ! $api->is_authorized() ) {
				return $this->error( 'item_pdf_cover_provider_unavailable', 503 );
			}
		} catch ( Throwable $error ) {
			return $this->error( 'item_pdf_cover_provider_unavailable', 503 );
		}

		$download_path  = '';
		$decrypted_path = '';
		$preview_path   = '';
		try {
			$details = $api->get_file_details( (string) $version->source_value, 'id,mimeType,size' );
			if ( is_wp_error( $details ) || ! $details ) {
				return $this->error( 'item_pdf_cover_provider_unavailable', 502 );
			}
			$provider_id = $this->detail_value( $details, 'id', 'getId' );
			if ( '' !== $provider_id && ! hash_equals( (string) $version->source_value, $provider_id ) ) {
				return $this->error( 'item_pdf_cover_provider_conflict', 409 );
			}
			$provider_size = $this->detail_integer( $details, 'size', 'getSize' );
			if ( $provider_size < 1 ) {
				return $this->error( 'item_pdf_cover_provider_size_unavailable', 502 );
			}
			if ( $provider_size > self::MAX_SOURCE_BYTES ) {
				return $this->error( 'item_pdf_cover_size_limit', 413 );
			}
			$provider_mime = strtolower( trim( $this->detail_value( $details, 'mimeType', 'getMimeType' ) ) );
			if ( (int) ( $version->is_encrypted ?? 0 ) < 1 && '' !== $provider_mime && 'application/pdf' !== $this->mime_token( $provider_mime ) ) {
				return $this->error( 'item_pdf_cover_invalid_mime', 415 );
			}

			$download_path = $this->create_temp_file( 'free-library-item-pdf-cover-' . $arguments['item_id'] . '-' . $arguments['version_id'] . '.pdf' );
			if ( ! $download_path ) {
				return $this->error( 'item_pdf_cover_temp_file_failed', 500 );
			}
			$download = $api->download_file_to_path_bounded( (string) $version->source_value, $download_path, self::MAX_SOURCE_BYTES );
			if ( is_wp_error( $download ) ) {
				if ( 'gdrive_bounded_download_limit' === $download->get_error_code() ) {
					return $this->error( 'item_pdf_cover_size_limit', 413 );
				}
				return $this->error( 'item_pdf_cover_download_failed', 502 );
			}
			if ( ! is_int( $download ) || $download < 1 || ! is_readable( $download_path ) ) {
				return $this->error( 'item_pdf_cover_download_failed', 502 );
			}
			$download_size = filesize( $download_path );
			if ( false === $download_size || $download_size < 1 || $download_size !== $download ) {
				return $this->error( 'item_pdf_cover_download_failed', 502 );
			}
			if ( $download_size > self::MAX_SOURCE_BYTES ) {
				return $this->error( 'item_pdf_cover_size_limit', 413 );
			}
			if ( $download !== $provider_size ) {
				return $this->error( 'item_pdf_cover_provider_conflict', 409 );
			}

			$pdf_path = $download_path;
			if ( (int) ( $version->is_encrypted ?? 0 ) > 0 ) {
				// Decryption holds the ciphertext, its substring and the
				// plaintext at once; refuse before allocating them when the
				// configured limit cannot cover three copies.
				if ( ! self::encrypted_cover_fits_memory( $download_size ) ) {
					return $this->error( 'item_pdf_cover_size_limit', 413 );
				}
				$encrypted = file_get_contents( $download_path );
				if ( false === $encrypted ) {
					return $this->error( 'item_pdf_cover_decrypt_failed', 502 );
				}
				if ( ! function_exists( 'free_library_decrypt' ) ) {
					return $this->error( 'item_pdf_cover_decrypt_failed', 503 );
				}
				/**
				 * Admit the optional helper result before writing the owned plaintext temporary.
				 *
				 * @var mixed $plain
				 */
				$plain = free_library_decrypt( $encrypted );
				unset( $encrypted );
				if ( is_wp_error( $plain ) || ! is_string( $plain ) || '' === $plain ) {
					return $this->error( 'item_pdf_cover_decrypt_failed', 502 );
				}
				if ( strlen( $plain ) > self::MAX_SOURCE_BYTES ) {
					return $this->error( 'item_pdf_cover_size_limit', 413 );
				}
				$decrypted_path = $this->create_temp_file( 'free-library-item-pdf-cover-plain-' . $arguments['item_id'] . '-' . $arguments['version_id'] . '.pdf' );
				if ( ! $decrypted_path ) {
					return $this->error( 'item_pdf_cover_temp_file_failed', 500 );
				}
				$written = file_put_contents( $decrypted_path, $plain, LOCK_EX );
				if ( false === $written || strlen( $plain ) !== (int) $written || ! is_readable( $decrypted_path ) ) {
					return $this->error( 'item_pdf_cover_decrypt_failed', 502 );
				}
				$pdf_path = $decrypted_path;
			}

			$pdf_validation = $this->validate_pdf_bytes( $pdf_path );
			if ( is_wp_error( $pdf_validation ) ) {
				return $pdf_validation;
			}
			$safe_basename = sanitize_file_name( 'item-' . $arguments['item_id'] . '-version-' . $arguments['version_id'] );
			if ( ! function_exists( 'free_library_generate_pdf_covers' ) ) {
				return $this->error( 'item_pdf_cover_renderer_unavailable', 503 );
			}
			/**
			 * Renderer presence does not prove a bundled preview record or cleanup reference.
			 *
			 * @var mixed $generated
			 */
			$generated = free_library_generate_pdf_covers( $pdf_path, $safe_basename, 1 );
			if ( is_wp_error( $generated ) || empty( $generated ) ) {
				return $this->error( 'item_pdf_cover_render_failed', 502 );
			}

			$storage = $this->local_storage();
			foreach ( array_slice( $generated, 1 ) as $unused ) {
				$this->delete_known_preview( $storage, is_array( $unused ) ? ( $unused['path'] ?? '' ) : '' );
			}
			$first        = is_array( $generated[0] ) ? $generated[0] : array();
			$preview_path = isset( $first['path'] ) && is_string( $first['path'] ) ? $first['path'] : '';
			if ( ! $this->is_safe_preview_reference( $preview_path ) ) {
				$this->delete_known_preview( $storage, $preview_path );
				return $this->error( 'item_pdf_cover_render_failed', 502 );
			}
			$cover_sha256 = $this->preview_hash( $storage, $preview_path );
			if ( is_wp_error( $cover_sha256 ) ) {
				$this->delete_known_preview( $storage, $preview_path );
				return $cover_sha256;
			}
			$provenance['cover_sha256']    = $cover_sha256;
			$extra[ self::PROVENANCE_KEY ] = $provenance;

			$writer = $this->item_writer();
			if ( ! $writer || ! method_exists( $writer, 'update_item' ) ) {
				$this->delete_known_preview( $storage, $preview_path );
				return $this->error( 'item_pdf_cover_writer_unavailable', 503 );
			}
			$write_payload = array(
				'thumbnail_path'    => $preview_path,
				'extra_data'        => $extra,
				'expected_revision' => $arguments['expected_revision'],
			);
			try {
				$write_result = $writer->update_item(
					$arguments['item_id'],
					$write_payload,
					array(
						'operation'          => 'item_pdf_cover',
						'source_fingerprint' => $fingerprint,
						'version_id'         => $arguments['version_id'],
					)
				);
			} catch ( Throwable $error ) {
				// A thrown writer error leaves the commit boundary ambiguous. Keep
				// the staged preview and use a post-read below before reporting.
				$fresh = $this->load_item( $items_table, $arguments['item_id'] );
				if ( ! is_wp_error( $fresh ) && $fresh && $this->postread_matches( $fresh, $arguments['version_id'], $fingerprint ) && $this->date_fields_match( $item, $fresh ) ) {
					return $this->success( $arguments['item_id'], $arguments['version_id'], 'attached', $this->item_revision( $fresh ), true );
				}
				return $this->error( 'item_pdf_cover_write_ambiguous', 500 );
			}

			if ( is_wp_error( $write_result ) ) {
				$fresh = $this->load_item( $items_table, $arguments['item_id'] );
				if ( ! is_wp_error( $fresh ) && $fresh && $this->postread_matches( $fresh, $arguments['version_id'], $fingerprint ) && $this->date_fields_match( $item, $fresh ) ) {
					return $this->success( $arguments['item_id'], $arguments['version_id'], 'attached', $this->item_revision( $fresh ), true );
				}
				if ( ! is_wp_error( $fresh ) && $this->known_precommit_error( $write_result ) ) {
					$this->delete_known_preview( $storage, $preview_path );
				}
				if ( 'item_revision_conflict' === $write_result->get_error_code() ) {
					$revision = ! is_wp_error( $fresh ) && $fresh ? $this->item_revision( $fresh ) : $current_revision;
					return new WP_Error(
						'item_revision_conflict',
						__( 'The item was changed by another editor.', 'free-library' ),
						array(
							'status'            => 409,
							'expected_revision' => $revision,
						)
					);
				}
				if ( 'item_pdf_cover_version_changed' === $write_result->get_error_code() ) {
					return $this->error( 'item_pdf_cover_version_changed', 409 );
				}
				if ( 'item_pdf_cover_version_check_failed' === $write_result->get_error_code() ) {
					return $this->error( 'item_pdf_cover_version_check_failed', 503 );
				}
				return $this->error( 'item_pdf_cover_write_failed', 500 );
			}

			$fresh = $this->load_item( $items_table, $arguments['item_id'] );
			if ( is_wp_error( $fresh ) ) {
				return $fresh;
			}
			if ( ! $fresh || ! $this->postread_matches( $fresh, $arguments['version_id'], $fingerprint ) || ! $this->date_fields_match( $item, $fresh ) ) {
				return $this->error( $fresh && $this->item_has_cover( $fresh ) ? 'item_pdf_cover_commit_conflict' : 'item_pdf_cover_commit_unverified', $fresh && $this->item_has_cover( $fresh ) ? 409 : 500 );
			}

			return $this->success( $arguments['item_id'], $arguments['version_id'], 'attached', $this->item_revision( $fresh ) );
		} catch ( Throwable $error ) {
			return $this->error( 'item_pdf_cover_failed', 500 );
		} finally {
			if ( $decrypted_path && is_file( $decrypted_path ) ) {
				@unlink( $decrypted_path );
			}
			if ( $download_path && is_file( $download_path ) ) {
				@unlink( $download_path );
			}
		}
	}

	/**
	 * Admit the exact positive-integer item, version, and revision tuple.
	 *
	 * @param mixed $input Raw command data before array validation.
	 * @return array{item_id:int,version_id:int,expected_revision:int}|WP_Error
	 */
	private function normalize_input( mixed $input ): array|WP_Error {
		if ( ! is_array( $input ) ) {
			return $this->error( 'item_pdf_cover_invalid_arguments', 400 );
		}
		$allowed = array( 'item_id', 'version_id', 'expected_revision' );
		if ( array_diff( array_keys( $input ), $allowed ) ) {
			return $this->error( 'item_pdf_cover_invalid_arguments', 400 );
		}
		foreach ( $allowed as $key ) {
			if ( ! array_key_exists( $key, $input ) || ! is_int( $input[ $key ] ) || $input[ $key ] < 1 ) {
				return $this->error( 'item_pdf_cover_invalid_arguments', 400 );
			}
		}
		return array(
			'item_id'           => $input['item_id'],
			'version_id'        => $input['version_id'],
			'expected_revision' => $input['expected_revision'],
		);
	}

	/**
	 * Require a ready Google Drive PDF source using the existing value casts.
	 *
	 * @param mixed $version Persisted version candidate.
	 * @return true|WP_Error
	 */
	private function validate_version( mixed $version ): true|WP_Error {
		if ( 'ready' !== strtolower( trim( (string) ( $version->readiness_status ?? '' ) ) ) ) {
			return $this->error( 'library_version_not_ready', 409 );
		}
		$file_type = strtolower( trim( (string) ( $version->file_type ?? '' ) ) );
		if ( ! in_array( $file_type, array( 'pdf', 'application/pdf' ), true ) ) {
			return $this->error( 'library_version_pdf_required', 409 );
		}
		if ( 'google_drive' !== strtolower( trim( (string) ( $version->source_type ?? '' ) ) ) ) {
			return $this->error( 'library_version_google_drive_required', 409 );
		}
		$source_value = trim( (string) ( $version->source_value ?? '' ) );
		if ( '' === $source_value || in_array( strtolower( $source_value ), array( '0', 'null', 'undefined' ), true ) ) {
			return $this->error( 'library_version_source_required', 409 );
		}
		return true;
	}

	/**
	 * Build the exact, path-free source identity rechecked by the item writer.
	 *
	 * @param mixed $item_id Item identifier; the existing integer cast is retained.
	 * @param mixed $version_id Version identifier; the existing integer cast is retained.
	 * @param mixed $version Persisted version fields before the existing object cast.
	 * @return string
	 */
	public static function version_source_fingerprint( mixed $item_id, mixed $version_id, mixed $version ): string {
		$version = (object) $version;
		$fields  = array(
			'item_id'          => (int) $item_id,
			'version_id'       => (int) $version_id,
			'source_type'      => strtolower( trim( (string) ( $version->source_type ?? '' ) ) ),
			'source_value'     => (string) ( $version->source_value ?? '' ),
			'is_encrypted'     => (int) ( $version->is_encrypted ?? 0 ),
			'file_type'        => strtolower( trim( (string) ( $version->file_type ?? '' ) ) ),
			'readiness_status' => strtolower( trim( (string) ( $version->readiness_status ?? '' ) ) ),
			'source_hash'      => (string) ( $version->source_hash ?? '' ),
		);
		$encoded = function_exists( 'wp_json_encode' ) ? wp_json_encode( $fields, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE ) : json_encode( $fields, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return hash( 'sha256', false === $encoded ? '' : $encoded );
	}

	/**
	 * Decode stored metadata while preserving its existing cast-before-type-check order.
	 *
	 * @param mixed $raw Stored item metadata before normalization.
	 * @return array<array-key,mixed>|WP_Error
	 */
	private function decode_extra_data( mixed $raw ): array|WP_Error {
		if ( null === $raw || '' === trim( (string) $raw ) ) {
			return array();
		}
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( is_object( $raw ) ) {
			return (array) $raw;
		}
		$decoded = json_decode( (string) $raw, true );
		if ( JSON_ERROR_NONE !== json_last_error() || ! is_array( $decoded ) ) {
			return $this->error( 'item_pdf_cover_extra_data_invalid', 500 );
		}
		return $decoded;
	}

	/**
	 * Match the finite cover marker against this version and the persisted cover.
	 *
	 * @param array<array-key,mixed> $extra Decoded item metadata.
	 * @param int                    $version_id Exact media version.
	 * @param string                 $fingerprint Exact version-source fingerprint.
	 * @param mixed                  $item Item candidate whose cover is being checked.
	 * @return bool
	 */
	private function matching_provenance( array $extra, int $version_id, string $fingerprint, mixed $item = null ): bool {
		if ( ! isset( $extra[ self::PROVENANCE_KEY ] ) || ! is_array( $extra[ self::PROVENANCE_KEY ] ) ) {
			return false;
		}
		$marker = $extra[ self::PROVENANCE_KEY ];
		$keys   = array_keys( $marker );
		sort( $keys );
		if ( array( 'cover_identity', 'cover_sha256', 'fingerprint', 'version_id' ) !== $keys ) {
			return false;
		}
		if ( (int) ( $marker['version_id'] ?? 0 ) !== (int) $version_id || ! is_string( $marker['fingerprint'] ?? null ) || ! hash_equals( $fingerprint, $marker['fingerprint'] ) ) {
			return false;
		}
		if ( ! is_string( $marker['cover_sha256'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/', $marker['cover_sha256'] ) || ! $item ) {
			return false;
		}
		if ( ! is_string( $marker['cover_identity'] ?? null ) || ! preg_match( '/^[a-f0-9]{64}$/', $marker['cover_identity'] ) ) {
			return false;
		}
		$current_identity = self::cover_identity_fingerprint( $item, $fingerprint );
		if ( '' !== $current_identity && hash_equals( $current_identity, $marker['cover_identity'] ) ) {
			$current_hash = $this->item_cover_hash( $item );
			if ( '' !== $current_hash && hash_equals( $current_hash, $marker['cover_sha256'] ) ) {
				return true;
			}
		}
		return $this->derivative_family_matches( $extra, $marker, $fingerprint, $item );
	}

	/**
	 * Whether an item still has the cover that was made from its file.
	 *
	 * The mark stays when somebody chooses another cover, so its presence alone says nothing.
	 *
	 * @param object                 $item  Item row.
	 * @param array<array-key,mixed> $extra Its decoded `extra_data`.
	 */
	public static function has_marked_cover( object $item, array $extra ): bool {
		$marker      = $extra[ self::PROVENANCE_KEY ] ?? null;
		$fingerprint = is_array( $marker ) ? ( $marker['fingerprint'] ?? null ) : null;
		$identity    = is_array( $marker ) ? ( $marker['cover_identity'] ?? null ) : null;
		if ( ! is_string( $fingerprint ) || ! is_string( $identity ) || '' === (string) ( $item->thumbnail_path ?? '' ) ) {
			return false;
		}
		$source = Free_Library_Cover_Derivatives::source_of( $item, $extra );
		$tuple  = array(
			'thumbnail_id'        => $item->thumbnail_id ?? 0,
			'thumbnail_gdrive_id' => $item->thumbnail_gdrive_id ?? '',
			'og_thumbnail_id'     => $item->og_thumbnail_id ?? 0,
		);
		$before = self::cover_identity_fingerprint(
			$tuple + array(
				'thumbnail_path' => $source,
				'og_image_path'  => $source,
			),
			$fingerprint
		);
		return hash_equals( $identity, self::cover_identity_fingerprint( $item, $fingerprint ) ) || hash_equals( $identity, $before );
	}

	/**
	 * Match a replay whose cover tuple the derivative worker rewrote.
	 *
	 * The recorded source is the tuple the marker was written for; the
	 * visible thumbnail and Open Graph paths must be that source or its
	 * sibling derivative family.
	 *
	 * @param array<array-key,mixed> $extra Decoded item metadata.
	 * @param array<array-key,mixed> $marker Stored provenance marker.
	 * @param string                 $fingerprint Exact version-source fingerprint.
	 * @param mixed                  $item Item candidate whose cover is being checked.
	 * @return bool
	 */
	private function derivative_family_matches( array $extra, array $marker, string $fingerprint, mixed $item ): bool {
		$state = $extra['cover_derivatives'] ?? null;
		if ( ! is_object( $item ) || ! is_array( $state ) || 'ready' !== (string) ( $state['status'] ?? '' ) ) {
			return false;
		}
		$source = trim( (string) ( $state['source_path'] ?? '' ) );
		if ( '' === $source ) {
			return false;
		}
		$preimage = array(
			'thumbnail_path'      => $source,
			'thumbnail_id'        => $item->thumbnail_id ?? 0,
			'thumbnail_gdrive_id' => $item->thumbnail_gdrive_id ?? '',
			'og_image_path'       => $source,
			'og_thumbnail_id'     => $item->og_thumbnail_id ?? 0,
		);
		if ( ! hash_equals( self::cover_identity_fingerprint( $preimage, $fingerprint ), (string) $marker['cover_identity'] ) ) {
			return false;
		}
		$directory = trim( dirname( str_replace( '\\', '/', $source ) ), '/' );
		foreach ( array(
			'thumbnail_path' => 'cover-thumb',
			'og_image_path'  => 'cover-og',
		) as $field => $basename ) {
			$candidate = trim( (string) ( $item->$field ?? '' ) );
			if ( '' === $candidate || $candidate === $source ) {
				continue;
			}
			$candidate_directory = trim( dirname( str_replace( '\\', '/', $candidate ) ), '/' );
			if ( $candidate_directory !== $directory || 1 !== preg_match( '/^' . preg_quote( $basename, '/' ) . '\.(?:jpe?g|png|gif|webp)$/i', basename( $candidate ) ) ) {
				return false;
			}
		}
		$source_hash = $this->item_cover_hash( (object) array( 'thumbnail_path' => $source ) );
		return '' === $source_hash || hash_equals( $source_hash, (string) $marker['cover_sha256'] );
	}

	/**
	 * Verify that a writer post-read has the requested cover provenance.
	 *
	 * @param mixed  $item Post-write item row.
	 * @param int    $version_id Exact media version.
	 * @param string $fingerprint Exact version-source fingerprint.
	 * @return bool
	 */
	private function postread_matches( mixed $item, int $version_id, string $fingerprint ): bool {
		$extra = $this->decode_extra_data( $item->extra_data ?? null );
		return ! is_wp_error( $extra ) && $this->item_has_cover( $item ) && $this->matching_provenance( $extra, $version_id, $fingerprint, $item );
	}

	/**
	 * Detect any stored item-cover field using the existing casts.
	 *
	 * @param mixed $item Item row candidate.
	 * @return bool
	 */
	private function item_has_cover( mixed $item ): bool {
		return '' !== trim( (string) ( $item->thumbnail_path ?? '' ) )
			|| (int) ( $item->thumbnail_id ?? 0 ) > 0
			|| '' !== trim( (string) ( $item->thumbnail_gdrive_id ?? '' ) )
			|| '' !== trim( (string) ( $item->og_image_path ?? '' ) )
			|| (int) ( $item->og_thumbnail_id ?? 0 ) > 0;
	}

	/**
	 * Build a path-free identity bound to the complete persisted cover tuple.
	 *
	 * The source fingerprint is the HMAC key so the result remains stable across
	 * server-secret rotation while still binding this exact version operation.
	 *
	 * @param mixed $cover Cover fields before the existing array cast.
	 * @param mixed $source_fingerprint Source fingerprint before the existing string cast.
	 * @return string
	 */
	public static function cover_identity_fingerprint( mixed $cover, mixed $source_fingerprint ): string {
		$source_fingerprint = strtolower( trim( (string) $source_fingerprint ) );
		if ( ! preg_match( '/^[a-f0-9]{64}$/', $source_fingerprint ) ) {
			return '';
		}
		$cover    = (array) $cover;
		$identity = array(
			'thumbnail_path'      => trim( (string) ( $cover['thumbnail_path'] ?? '' ) ),
			'thumbnail_id'        => (int) ( $cover['thumbnail_id'] ?? 0 ),
			'thumbnail_gdrive_id' => trim( (string) ( $cover['thumbnail_gdrive_id'] ?? '' ) ),
			'og_image_path'       => trim( (string) ( $cover['og_image_path'] ?? '' ) ),
			'og_thumbnail_id'     => (int) ( $cover['og_thumbnail_id'] ?? 0 ),
		);
		$encoded  = function_exists( 'wp_json_encode' )
			? wp_json_encode( $identity, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE )
			: json_encode( $identity, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
		return is_string( $encoded ) ? hash_hmac( 'sha256', $encoded, $source_fingerprint ) : '';
	}

	/**
	 * Hash the current local cover file when it can be read safely.
	 *
	 * @param mixed $item Item row candidate.
	 * @return string Empty when the cover cannot be resolved and read.
	 */
	private function item_cover_hash( mixed $item ): string {
		$reference = trim( (string) ( $item->thumbnail_path ?? '' ) );
		if ( '' === $reference ) {
			return '';
		}
		$storage = $this->local_storage();
		if ( ! $storage || ! method_exists( $storage, 'get_path' ) ) {
			return '';
		}
		try {
			$path = $storage->get_path( $reference );
		} catch ( Throwable $error ) {
			return '';
		}
		if ( is_wp_error( $path ) || ! is_string( $path ) || '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return '';
		}
		$hash = @hash_file( 'sha256', $path );
		return is_string( $hash ) ? strtolower( $hash ) : '';
	}

	/**
	 * Hash a generated preview through the injected storage duck type.
	 *
	 * @param mixed  $storage Storage value checked for get_path at runtime.
	 * @param string $reference Known generated-preview reference.
	 * @return string|WP_Error Lowercase SHA-256 or the existing render error.
	 */
	private function preview_hash( mixed $storage, string $reference ): string|WP_Error {
		if ( ! $storage || ! method_exists( $storage, 'get_path' ) ) {
			return $this->error( 'item_pdf_cover_render_failed', 502 );
		}
		try {
			$path = $storage->get_path( $reference );
		} catch ( Throwable $error ) {
			return $this->error( 'item_pdf_cover_render_failed', 502 );
		}
		if ( is_wp_error( $path ) || ! is_string( $path ) || '' === $path || ! is_file( $path ) || ! is_readable( $path ) ) {
			return $this->error( 'item_pdf_cover_render_failed', 502 );
		}
		$hash = @hash_file( 'sha256', $path );
		if ( ! is_string( $hash ) || ! preg_match( '/^[a-f0-9]{64}$/', $hash ) ) {
			return $this->error( 'item_pdf_cover_render_failed', 502 );
		}
		return strtolower( $hash );
	}

	/**
	 * Whether a ciphertext of this size can be held while it is decrypted.
	 *
	 * @param int $bytes Downloaded ciphertext size.
	 * @return bool
	 */
	private static function encrypted_cover_fits_memory( int $bytes ): bool {
		$limit = self::memory_limit_bytes();
		if ( $limit <= 0 ) {
			return true;
		}
		$available = $limit - (int) memory_get_usage( true );
		return $available > 0 && $bytes <= intdiv( $available, 3 );
	}

	/**
	 * Read the configured memory limit in bytes.
	 *
	 * @return int Positive byte limit, or 0 when unlimited.
	 */
	private static function memory_limit_bytes(): int {
		$value = trim( (string) ini_get( 'memory_limit' ) );
		if ( '' === $value || '-1' === $value ) {
			return 0;
		}
		$number = (int) $value;
		$unit   = strtolower( substr( $value, -1 ) );
		if ( 'g' === $unit ) {
			$number *= 1024;
			$unit    = 'm';
		}
		if ( 'm' === $unit ) {
			$number *= 1024;
			$unit    = 'k';
		}
		if ( 'k' === $unit ) {
			$number *= 1024;
		}
		return max( 0, $number );
	}

	/**
	 * Compare the two date fields preserved by the cover writer.
	 *
	 * @param mixed $before Pre-write item row.
	 * @param mixed $after Post-write item row.
	 * @return bool
	 */
	private function date_fields_match( mixed $before, mixed $after ): bool {
		return (string) ( $before->date_display ?? '' ) === (string) ( $after->date_display ?? '' )
			&& (string) ( $before->date_start ?? '' ) === (string) ( $after->date_start ?? '' );
	}

	/**
	 * Read the positive content revision, retaining the existing fallback.
	 *
	 * @param mixed $item Item row candidate.
	 * @return int
	 */
	private function item_revision( mixed $item ): int {
		$revision = (int) ( $item->content_revision ?? 1 );
		return $revision > 0 ? $revision : 1;
	}

	/**
	 * Read an item by its canonical table identifier and numeric ID.
	 *
	 * @param string $table Canonical items-table identifier.
	 * @param int    $item_id Item ID to load.
	 * @return object|WP_Error|null Item row, database error, or no row.
	 */
	private function load_item( string $table, int $item_id ): object|null {
		global $wpdb;
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The caller supplies the canonical items-table identifier; the item ID is prepared.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $item_id ) );
		if ( ! empty( $wpdb->last_error ) ) {
			return $this->error( 'item_pdf_cover_database_unavailable', 500 );
		}
		return $row;
	}

	/**
	 * Read a scalar provider detail from an array or getter-based object.
	 *
	 * @param mixed  $details Provider details value.
	 * @param string $key Array key to inspect.
	 * @param string $method Getter method to inspect.
	 * @return string Trimmed scalar value or an empty string.
	 */
	private function detail_value( mixed $details, string $key, string $method ): string {
		if ( is_array( $details ) && array_key_exists( $key, $details ) ) {
			return is_scalar( $details[ $key ] ) ? trim( (string) $details[ $key ] ) : '';
		}
		if ( is_object( $details ) && method_exists( $details, $method ) ) {
			$value = $details->{$method}();
			return is_scalar( $value ) ? trim( (string) $value ) : '';
		}
		return '';
	}

	/**
	 * Read a provider detail through the scalar helper and cast it to integer.
	 *
	 * @param mixed  $details Provider details value.
	 * @param string $key Array key to inspect.
	 * @param string $method Getter method to inspect.
	 * @return int
	 */
	private function detail_integer( mixed $details, string $key, string $method ): int {
		$value = $this->detail_value( $details, $key, $method );
		return (int) $value;
	}

	/**
	 * Normalize a MIME value to its lowercase token without parameters.
	 *
	 * @param string $mime MIME value.
	 * @return string
	 */
	private function mime_token( string $mime ): string {
		return strtolower( trim( preg_replace( '/;.*$/', '', (string) $mime ) ) );
	}

	/**
	 * Validate a local PDF file's prefix and available MIME evidence.
	 *
	 * @param string $path Local PDF path.
	 * @return true|WP_Error
	 */
	private function validate_pdf_bytes( string $path ): true|WP_Error {
		$handle = @fopen( $path, 'rb' );
		if ( ! $handle ) {
			return $this->error( 'item_pdf_cover_pdf_invalid', 415 );
		}
		$prefix = fread( $handle, 5 );
		fclose( $handle );
		if ( '%PDF-' !== $prefix ) {
			return $this->error( 'item_pdf_cover_pdf_invalid', 415 );
		}
		$mime = '';
		if ( function_exists( 'mime_content_type' ) ) {
			$mime = (string) @mime_content_type( $path );
		}
		if ( '' === trim( $mime ) && class_exists( 'finfo' ) ) {
			$finfo = new finfo( FILEINFO_MIME_TYPE );
			$mime  = (string) $finfo->file( $path );
		}
		if ( '' !== trim( $mime ) && 'application/pdf' !== $this->mime_token( $mime ) ) {
			return $this->error( 'item_pdf_cover_pdf_invalid', 415 );
		}
		return true;
	}

	/**
	 * Create a temporary file with WordPress naming when available.
	 *
	 * @param string $name Suggested file name.
	 * @return string Temporary path or an empty failure string.
	 */
	private function create_temp_file( string $name ): string {
		if ( function_exists( 'wp_tempnam' ) ) {
			return wp_tempnam( $name );
		}
		$path = tempnam( sys_get_temp_dir(), 'fl_pdf_cover_' );
		return false === $path ? '' : $path;
	}

	/**
	 * Check whether a value names a generated temporary image reference.
	 *
	 * @param mixed $reference Candidate storage reference.
	 * @return bool
	 */
	private function is_safe_preview_reference( mixed $reference ): bool {
		$reference = str_replace( '\\', '/', trim( (string) $reference ) );
		if ( 0 === strpos( $reference, 'free-library/' ) ) {
			$reference = substr( $reference, strlen( 'free-library/' ) );
		}
		return 1 === preg_match( '#^temp/[A-Za-z0-9._-]+\.(?:jpe?g|png|gif|webp)$#i', $reference );
	}

	/**
	 * Delete only a safe generated preview through the injected storage value.
	 *
	 * @param mixed $storage Storage value checked for delete_file at runtime.
	 * @param mixed $reference Candidate storage reference.
	 * @return void
	 */
	private function delete_known_preview( mixed $storage, mixed $reference ): void {
		if ( ! $storage || ! method_exists( $storage, 'delete_file' ) || ! $this->is_safe_preview_reference( $reference ) ) {
			return;
		}
		try {
			$storage->delete_file( $reference );
		} catch ( Throwable $error ) {
			/* best effort for a known temporary file */
			return;
		}
	}

	/**
	 * Apply the existing writer-error classification before preview cleanup.
	 *
	 * @param WP_Error $error Writer error.
	 * @return bool
	 */
	private function known_precommit_error( WP_Error $error ): bool {
		$code = strtolower( (string) $error->get_error_code() );
		return false === strpos( $code, 'commit' ) && false === strpos( $code, 'ambiguous' ) && false === strpos( $code, 'transaction' );
	}

	/**
	 * Return the injected Drive value or lazily resolve the existing singleton.
	 *
	 * @return mixed Runtime duck typing is retained by the callers.
	 */
	private function drive_api(): mixed {
		if ( null !== $this->google_drive_api ) {
			return $this->google_drive_api;
		}
		if ( ! class_exists( 'Free_Library_Google_Drive_API' ) ) {
			return null;
		}
		try {
			$this->google_drive_api = Free_Library_Google_Drive_API::instance();
		} catch ( Throwable $error ) {
			return null;
		}
		return $this->google_drive_api;
	}

	/**
	 * Return the injected item writer or lazily construct the existing writer.
	 *
	 * @return mixed Runtime duck typing is retained by the caller.
	 */
	private function item_writer(): mixed {
		if ( null !== $this->item_write_service ) {
			return $this->item_write_service;
		}
		if ( ! class_exists( 'Free_Library_Item_Write_Service' ) ) {
			require_once __DIR__ . '/class-free-library-item-write-service.php';
		}
		$this->item_write_service = new Free_Library_Item_Write_Service();
		return $this->item_write_service;
	}

	/**
	 * Return the injected storage value or lazily construct local storage.
	 *
	 * @return mixed Runtime duck typing is retained by the callers.
	 */
	private function local_storage(): mixed {
		if ( null !== $this->local_storage ) {
			return $this->local_storage;
		}
		if ( ! class_exists( 'Free_Library_Local_Storage' ) ) {
			require_once __DIR__ . '/class-free-library-local-storage.php';
		}
		$this->local_storage = new Free_Library_Local_Storage( false );
		return $this->local_storage;
	}

	/**
	 * Build the finite successful cover-operation response.
	 *
	 * @param int                           $item_id Item ID.
	 * @param int                           $version_id Version ID.
	 * @param 'attached'|'already_attached' $state Cover attachment result.
	 * @param int                           $revision Current content revision.
	 * @param bool                          $recovered Whether a successful post-read recovered an uncertain write.
	 * @return array{item_id:int,version_id:int,cover_state:'attached'|'already_attached',content_revision:int,recovered?:true}
	 */
	private function success( int $item_id, int $version_id, string $state, int $revision, bool $recovered = false ): array {
		$result = array(
			'item_id'          => (int) $item_id,
			'version_id'       => (int) $version_id,
			'cover_state'      => $state,
			'content_revision' => (int) $revision,
		);
		if ( $recovered ) {
			$result['recovered'] = true;
		}
		return $result;
	}

	/**
	 * Build an operation error with the existing status payload.
	 *
	 * @param string $code WordPress error code.
	 * @param int    $status HTTP status carried in error data.
	 * @param string $message Optional message; empty uses the existing default.
	 * @return WP_Error
	 */
	private function error( string $code, int $status, string $message = '' ): WP_Error {
		if ( '' === $message ) {
			$message = __( 'The PDF cover operation could not be completed.', 'free-library' );
		}
		return new WP_Error( $code, $message, array( 'status' => (int) $status ) );
	}
}
