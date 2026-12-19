<?php
/**
 * Localization and media metadata service for the Free Library catalogue.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Input' ) ) {
	require_once dirname( __DIR__ ) . '/core/class-free-library-input.php';
}

/**
 * Manage localized item metadata and locale-aware media tracks.
 *
 * Course-family records may be managed by the LMS, but retain the same read
 * contract as standalone Library items.
 *
 * @package FreeLibrary
 */
class Free_Library_Localization_Service {
	/**
	 * Supported localization workflow states.
	 *
	 * @var string[]
	 */
	const WORKFLOW = array( 'draft', 'in_review', 'approved', 'published' );

	/**
	 * Supported localization provenance values.
	 *
	 * @var string[]
	 */
	const PROVENANCE = array( 'manual', 'mcp', 'lms' );

	/**
	 * Server-side write channels whose text is always a model's.
	 *
	 * @var string[]
	 */
	const MODEL_CHANNELS = array( 'mcp', 'run' );

	/**
	 * Scoped channel of a nested server dispatch, if any.
	 *
	 * @var string|null
	 */
	private static $write_channel = null;

	/**
	 * Run a callback with one explicit server-side write channel.
	 *
	 * The MCP server dispatches its localization writes through the same REST
	 * route, so it names its own channel here instead of trusting the request
	 * body. The previous scope is restored on every exit.
	 *
	 * @param string   $channel  One of rest, mcp or run.
	 * @param callable $callback Callback to run.
	 * @return mixed The callback's result.
	 */
	public static function with_write_channel( string $channel, callable $callback ) {
		$previous            = self::$write_channel;
		self::$write_channel = in_array( $channel, array_merge( array( 'rest' ), self::MODEL_CHANNELS ), true ) ? $channel : 'rest';
		try {
			return $callback();
		} finally {
			self::$write_channel = $previous;
		}
	}

	/**
	 * Calculate the source snapshot hash used to guard localization writes.
	 *
	 * @param mixed $item Item data to hash.
	 * @return string Source snapshot hash.
	 */
	public function get_source_hash( $item ) {
		$item = (array) $item;
		return hash(
			'sha256',
			wp_json_encode(
				array(
					'id'            => (int) ( $item['id'] ?? 0 ),
					'language_code' => free_library_normalize_language_code( $item['language_code'] ?? '', 'und' ),
					'title'         => (string) ( $item['title'] ?? '' ),
					'description'   => (string) ( $item['description'] ?? '' ),
				),
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			)
		);
	}

	/**
	 * Fingerprint each non-empty English field of one item.
	 *
	 * The hash covers the field's declared format and its stored text, so a
	 * change of either is a change of the English. A field with no English
	 * has no fingerprint.
	 *
	 * @param array<string,mixed> $item Item row.
	 * @return array<string,string> Field => SHA-256 fingerprint.
	 */
	public function unit_hashes( array $item ): array {
		$hashes = array();
		foreach ( array(
			'title'       => 'plain',
			'description' => 'html',
		) as $field => $format ) {
			$text = (string) ( $item[ $field ] ?? '' );
			if ( '' === $text ) {
				continue;
			}
			$json = wp_json_encode(
				array(
					'format' => $format,
					'text'   => $text,
				),
				JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES
			);
			if ( ! is_string( $json ) ) {
				continue;
			}
			$hashes[ $field ] = hash( 'sha256', $json );
		}
		return $hashes;
	}

	/**
	 * Read one catalogue item row by its identifier.
	 *
	 * @param mixed $item_id Item identifier.
	 * @return array<string,mixed>|WP_Error|null Observed item, healthy absence or an unavailable read.
	 */
	public function get_item_row( $item_id ) {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'items' );
		// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The items table identifier is fixed by Free_Library_Database; the item ID remains a typed placeholder.
		$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", (int) $item_id ), ARRAY_A );
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ( null !== $row && ! is_array( $row ) ) ) {
			return $this->read_unavailable();
		}
		return $row;
	}

	/**
	 * List item localizations or report an unavailable catalogue read.
	 *
	 * @param int|string $item_id        Item identifier.
	 * @param bool       $include_drafts Whether to include working localization rows.
	 * @return array<int,array<string,mixed>>|WP_Error Public or working localization rows, or an unavailable-read error.
	 */
	public function list_localizations( $item_id, $include_drafts = false ) {
		global $wpdb;
		try {
			$database = $wpdb;
			$prefix   = $database->prefix;
			$rows     = $this->read_localization_batch( array( (int) $item_id ), $include_drafts, $database, $prefix );
			return is_wp_error( $rows ) ? $rows : ( $rows[ (int) $item_id ] ?? array() );
		} catch ( Throwable $error ) {
			return $this->read_unavailable();
		}
	}

	/**
	 * Read published localization rows for a bounded item list.
	 *
	 * This is the public batch reader behind the language-prefixed equivalents
	 * and sitemap. It returns immutable published snapshots only, keeps the
	 * existing native diagnostic behaviour, and never repairs or caches rows.
	 *
	 * @param array<int,mixed> $item_ids Item identifiers.
	 * @return array<int,list<array<string,mixed>>>|WP_Error Grouped published rows or an unavailable read.
	 */
	public function read_public_localizations_batch( array $item_ids ) {
		global $wpdb;
		try {
			$database = $wpdb;
			$prefix   = is_object( $database ) && isset( $database->prefix ) && is_string( $database->prefix ) ? $database->prefix : null;
			if ( ! is_object( $database ) || null === $prefix ) {
				return $this->read_unavailable();
			}
			$ids = array();
			foreach ( $item_ids as $item_id ) {
				$item_id = (int) $item_id;
				if ( $item_id > 0 ) {
					$ids[ $item_id ] = $item_id;
				}
			}
			return $this->read_localization_batch( array_values( $ids ), false, $database, $prefix );
		} catch ( Throwable $error ) {
			return $this->read_unavailable();
		}
	}

	/**
	 * Read one working localization row.
	 *
	 * @param mixed $item_id       Item identifier.
	 * @param mixed $language_code Requested language tag.
	 * @return array<string,mixed>|WP_Error|null Observed localization, healthy absence or an unavailable read.
	 */
	public function get_localization( $item_id, $language_code ) {
		global $wpdb;
		$table        = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		$table_exists = $this->table_exists( $table );
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return $this->read_unavailable();
		}
		if ( ! $table_exists ) {
			return null;
		}
		$language_code = free_library_normalize_language_code( $language_code, 'und' );
		$row           = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The localization table identifier is fixed by Free_Library_Database; item ID and normalized language remain typed placeholders.
				"SELECT * FROM {$table} WHERE item_id = %d AND language_code = %s",
				(int) $item_id,
				$language_code
			),
			ARRAY_A
		);
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ( null !== $row && ! is_array( $row ) ) ) {
			return $this->read_unavailable();
		}
		return $row ? $this->format_localization( $row ) : null;
	}

	/**
	 * Read the immutable public snapshot for one localization.
	 *
	 * @param mixed $item_id       Item identifier.
	 * @param mixed $language_code Requested language tag.
	 * @return array<string,mixed>|WP_Error|null Published snapshot, healthy absence or an unavailable read.
	 */
	public function get_public_localization( $item_id, $language_code ) {
		$row = $this->get_localization( $item_id, $language_code );
		if ( is_wp_error( $row ) ) {
			return $row;
		}
		return $row && (int) $row['published_revision'] > 0 ? $this->format_public_localization( $row ) : null;
	}

	/**
	 * Create or update a Library-managed localization draft.
	 *
	 * @param mixed               $item_id       Item identifier.
	 * @param mixed               $language_code Target language tag.
	 * @param array<string,mixed> $data          Localization input and revision preconditions.
	 * @param string|null         $channel       Server-side write channel, or null for the scoped one.
	 * @return array<string,mixed>|WP_Error Observed saved localization or a bounded failure.
	 */
	public function save_localization( $item_id, $language_code, array $data, ?string $channel = null ) {
		global $wpdb;
		if ( ! $this->schema_ready() ) {
			return $this->migration_required_error();
		}
		$channel = null === $channel ? ( self::$write_channel ?? 'rest' ) : $channel;
		if ( ! in_array( $channel, array_merge( array( 'rest' ), self::MODEL_CHANNELS ), true ) ) {
			$channel = 'rest';
		}
		$written_as = $this->request_is_person_write( $channel ) ? 'person' : 'model';
		$item = $this->get_item_row( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! $item ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$ownership = $this->assert_library_managed_localization( $item );
		if ( is_wp_error( $ownership ) ) {
			return $ownership;
		}

		$language_code   = free_library_normalize_language_code( $language_code, 'und' );
		$source_language = free_library_normalize_language_code( $item['language_code'] ?? '', 'und' );
		if ( 'und' === $language_code || $language_code === $source_language ) {
			return new WP_Error( 'invalid_target_language', __( 'A valid target language different from the source language is required.', 'free-library' ), array( 'status' => 400 ) );
		}

		$source_hash = $this->get_source_hash( $item );
		if ( empty( $data['source_hash'] ) || ! hash_equals( $source_hash, (string) $data['source_hash'] ) ) {
			return new WP_Error(
				'localization_source_changed',
				__( 'The source item changed. Read it again before translating.', 'free-library' ),
				array(
					'status'      => 409,
					'source_hash' => $source_hash,
				)
			);
		}

		$table    = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The localization table identifier is fixed by Free_Library_Database; item ID and normalized language remain typed placeholders.
				"SELECT * FROM {$table} WHERE item_id = %d AND language_code = %s",
				(int) $item_id,
				$language_code
			),
			ARRAY_A
		);
		if ( false === $existing || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'localization_existing_read_failed', __( 'Could not inspect the existing localization.', 'free-library' ), array( 'status' => 500 ) );
		}

		$expected  = $existing ? (int) $existing['content_revision'] : (int) $item['content_revision'];
		$requested = Free_Library_Input::strict_id( $data['expected_revision'] ?? null );
		if ( null === $requested || $requested !== $expected ) {
			return new WP_Error(
				'localization_revision_conflict',
				__( 'The localization was changed by another editor.', 'free-library' ),
				array(
					'status'            => 409,
					'expected_revision' => $expected,
				)
			);
		}

		$ownership = $this->assert_library_managed_localization( $item, $existing );
		if ( is_wp_error( $ownership ) ) {
			return $ownership;
		}

		$title       = array_key_exists( 'title', $data ) ? sanitize_text_field( $data['title'] ) : ( $existing['title'] ?? '' );
		$description = array_key_exists( 'description', $data ) ? wp_kses_post( $data['description'] ) : ( $existing['description'] ?? '' );
		if ( '' === trim( $title ) ) {
			return new WP_Error( 'invalid_localization_title', __( 'Localized title is required.', 'free-library' ), array( 'status' => 400 ) );
		}

		// A save that changes no field writes nothing, so it can never relabel
		// a person's working text as a model's or advance the revision.
		if ( $existing ) {
			$changed_fields = array();
			$candidates     = array(
				'title'       => $title,
				'description' => $description,
			);
			foreach ( $candidates as $field => $candidate ) {
				if ( (string) ( $existing[ $field ] ?? '' ) !== $candidate ) {
					$changed_fields[] = $field;
				}
			}
			if ( array() === $changed_fields ) {
				return $this->format_localization( $existing );
			}
		} else {
			$changed_fields = array( 'title', 'description' );
		}

		// Rule 1: a model's write never takes a person's text.
		if ( 'model' === $written_as && $existing ) {
			$replace = true === ( $data['replace_person_version'] ?? false );
			if ( $replace && ! free_library_is_editor_or_admin() ) {
				return new WP_Error( 'review_forbidden', __( 'Only an editor or administrator may replace a person\'s translation.', 'free-library' ), array( 'status' => 403 ) );
			}
			$person_fields = array();
			if ( 'person' === ( $existing['working_written_as'] ?? null ) ) {
				$person_fields = $changed_fields;
			} elseif ( (int) ( $existing['published_revision'] ?? 0 ) > 0 ) {
				$person_fields = $this->person_passage_changes( $item, $existing, $changed_fields );
				if ( is_wp_error( $person_fields ) ) {
					return $person_fields;
				}
			}
			if ( array() !== $person_fields && ! $replace ) {
				return $this->person_version_present_error( $person_fields, $this->sent_field_texts( $data ) );
			}
		}

		// Provenance is decided by the server from the channel; a caller's
		// provenance value is accepted for compatibility and ignored.
		$provenance = in_array( $channel, self::MODEL_CHANNELS, true ) ? 'mcp' : 'manual';
		// Public Library REST/MCP writes can author standalone Library rows
		// only. LMS ownership markers are reserved for the internal projection
		// service and may never be spoofed by a capable client.
		$managed_by = 'library';

		$hashes   = $this->unit_hashes( $item );
		$now      = current_time( 'mysql' );
		$revision = $expected + 1;
		$row      = array(
			'item_id'             => (int) $item_id,
			'language_code'       => $language_code,
			'title'               => $title,
			'description'         => $description,
			'workflow_status'     => 'draft',
			'source_hash'         => $source_hash,
			'is_stale'            => 0,
			'provenance'          => $provenance,
			'managed_by'          => $managed_by,
			'external_source_id'  => $existing['external_source_id'] ?? null,
			'content_revision'    => $revision,
			'translator_id'       => get_current_user_id(),
			'working_written_as'  => $written_as,
			'working_unit_hashes' => array() === $hashes ? null : (string) wp_json_encode( $hashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			'handed_in'           => null,
			'date_modified'       => $now,
		);

		if ( ! $this->database_is_idle() ) {
			return $this->localization_save_failed();
		}
		if ( $existing ) {
			$updated = $wpdb->update(
				$table,
				$row,
				array(
					'id'               => (int) $existing['id'],
					'content_revision' => $expected,
				)
			);
			$outcome = $this->guarded_write_outcome( $updated, $this->database_diagnostic_is_clear( $wpdb ) );
			if ( 'conflict' === $outcome ) {
				return new WP_Error( 'localization_revision_conflict', __( 'The localization was changed by another editor.', 'free-library' ), array( 'status' => 409 ) );
			}
			if ( 'failed' === $outcome ) {
				return $this->localization_save_failed();
			}
		} else {
			$row['date_created'] = $now;
			if ( false === $wpdb->insert( $table, $row ) ) {
				return new WP_Error( 'localization_create_failed', __( 'Could not save the localization.', 'free-library' ), array( 'status' => 500 ) );
			}
		}

		if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return $this->localization_save_failed();
		}
		return $this->complete_localization_save( $item_id, $language_code, $revision );
	}

	/**
	 * Publish one composed translation as a model's, in one transaction.
	 *
	 * The run's publication lays its fields over the live text and publishes
	 * the result without an intermediate draft. Rule 1 still protects a
	 * person's passages; a refusal names the fields and writes nothing.
	 *
	 * @param mixed       $item_id       Item identifier.
	 * @param mixed       $language_code Target language tag.
	 * @param array<string,mixed> $data  Composed title, description and source hash.
	 * @param string|null $channel       Server-side write channel.
	 * @param int         $owner         Run owner recorded as the publisher.
	 * @param string      $worker        Worker label recorded with the version.
	 * @param array<string,mixed> $publication_facts Review-provider facts: mode, accepted_by,
	 *        accepted_via, written_by, machine_check, authorised_publisher, expected_revision and
	 *        accept_intent. Empty keeps the established behaviour for existing callers.
	 * @return array<string,mixed>|WP_Error Observed localization or a bounded failure.
	 */
	public function publish_localization( $item_id, $language_code, array $data, ?string $channel = null, int $owner = 0, string $worker = '', bool $replace_person_version = false, array $publication_facts = array() ) {
		global $wpdb;
		if ( ! $this->schema_ready() ) {
			return $this->migration_required_error();
		}
		$channel = null === $channel ? ( self::$write_channel ?? 'rest' ) : $channel;
		if ( ! in_array( $channel, array_merge( array( 'rest' ), self::MODEL_CHANNELS ), true ) ) {
			$channel = 'rest';
		}
		$item = $this->get_item_row( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! $item ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$ownership = $this->assert_library_managed_localization( $item );
		if ( is_wp_error( $ownership ) ) {
			return $ownership;
		}
		$language_code   = free_library_normalize_language_code( $language_code, 'und' );
		$source_language = free_library_normalize_language_code( $item['language_code'] ?? '', 'und' );
		if ( 'und' === $language_code || $language_code === $source_language ) {
			return new WP_Error( 'invalid_target_language', __( 'A valid target language different from the source language is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		$source_hash = $this->get_source_hash( $item );
		if ( empty( $data['source_hash'] ) || ! hash_equals( $source_hash, (string) $data['source_hash'] ) ) {
			return new WP_Error(
				'localization_source_changed',
				__( 'The source item changed. Read it again before translating.', 'free-library' ),
				array(
					'status'      => 409,
					'source_hash' => $source_hash,
				)
			);
		}
		$table    = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		$existing = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The localization table identifier is fixed by Free_Library_Database; item ID and normalized language remain typed placeholders.
				"SELECT * FROM {$table} WHERE item_id = %d AND language_code = %s",
				(int) $item_id,
				$language_code
			),
			ARRAY_A
		);
		if ( false === $existing || ! empty( $wpdb->last_error ) ) {
			return new WP_Error( 'localization_existing_read_failed', __( 'Could not inspect the existing localization.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! is_array( $existing ) ) {
			return new WP_Error( 'localization_not_found', __( 'Localization not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		$expected = (int) $existing['content_revision'];
		if ( isset( $publication_facts['expected_revision'] ) && (int) $publication_facts['expected_revision'] !== $expected ) {
			return new WP_Error(
				'localization_revision_conflict',
				__( 'The localization was changed by another editor.', 'free-library' ),
				array(
					'status'            => 409,
					'expected_revision' => $expected,
				)
			);
		}
		$title    = array_key_exists( 'title', $data ) ? sanitize_text_field( $data['title'] ) : (string) ( $existing['title'] ?? '' );
		$desc     = array_key_exists( 'description', $data ) ? wp_kses_post( $data['description'] ) : (string) ( $existing['description'] ?? '' );
		if ( '' === trim( $title ) ) {
			return new WP_Error( 'invalid_localization_title', __( 'Localized title is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		$changed_fields = array();
		$has_live       = (int) ( $existing['published_revision'] ?? 0 ) > 0;
		foreach ( array( 'title' => $title, 'description' => $desc ) as $field => $candidate ) {
			if ( $has_live ) {
				if ( (string) ( $existing[ 'published_' . $field ] ?? '' ) !== $candidate ) {
					$changed_fields[] = $field;
				}
			} elseif ( '' !== trim( $candidate ) ) {
				// With nothing live every non-empty field is a change.
				$changed_fields[] = $field;
			}
		}
		$equal_live = $has_live && array() === $changed_fields && hash_equals( (string) ( $existing['published_source_hash'] ?? '' ), $source_hash );
		if ( $equal_live ) {
			// The text on the site is already this text. Only accepting a
			// pending hand-in has work left; every other caller keeps the
			// historical no-op and writes nothing.
			$pending = 'in_review' === (string) ( $existing['workflow_status'] ?? '' ) || null !== ( $existing['handed_in'] ?? null );
			if ( ! $pending || 'review' !== ( $publication_facts['mode'] ?? null ) || empty( $publication_facts['accept_intent'] ) ) {
				return $this->format_localization( $existing );
			}
		}
		// Rule 1: a model's publication never takes a person's live passage.
		// A person's own publication is their acceptance, as the transition
		// path already decides it. A person's working text is different: the
		// publication leaves it where it is, and only its fields that still
		// equal the old live text follow the new live text.
		$person_fields = array();
		if ( ! $this->request_is_person_write( $channel ) ) {
			if ( $has_live ) {
				$person_fields = $this->person_passage_changes( $item, $existing, $changed_fields );
				if ( is_wp_error( $person_fields ) ) {
					return $person_fields;
				}
			}
			if ( array() !== $person_fields && ! $replace_person_version ) {
				return $this->person_version_present_error(
					$person_fields,
					array(
						'title'       => $title,
						'description' => $desc,
					)
				);
			}
		}
		if ( $replace_person_version && ! free_library_is_editor_or_admin() ) {
			return new WP_Error( 'review_forbidden', __( 'Only an editor or administrator may replace a person\'s translation.', 'free-library' ), array( 'status' => 403 ) );
		}
		if ( empty( $publication_facts['authorised_publisher'] ) && ! free_library_is_editor_or_admin() && ! $this->can_manage_lms_projection( get_current_user_id() ) ) {
			return new WP_Error( 'rest_forbidden', __( 'A course manager or Library editor must review and publish translations.', 'free-library' ), array( 'status' => 403 ) );
		}
		if ( $equal_live ) {
			// The hand-in is only completed by the authorised acceptance that
			// carries the same text as live; no new version is written.
			return $this->complete_pending_handin( $existing, $expected, $publication_facts );
		}

		$hashes      = $this->unit_hashes( $item );
		$hashes_json = array() === $hashes ? null : (string) wp_json_encode( $hashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		$now         = current_time( 'mysql' );
		$revision    = $expected + 1;
		$publisher   = $owner > 0 ? $owner : get_current_user_id();
		$keep_person = ! $replace_person_version && 'person' === ( $existing['working_written_as'] ?? null );
		$working_title = $title;
		$working_desc  = $desc;
		$working_json  = $hashes_json;
		if ( $keep_person ) {
			// A field the person left equal to the old live text follows the new
			// live text; a field they changed stays theirs. The revision moves so
			// an open editor sees the change through its revision guard.
			$working_title = (string) ( $existing['title'] ?? '' );
			$working_desc  = (string) ( $existing['description'] ?? '' );
			$follow_title  = '' !== (string) ( $existing['published_title'] ?? '' ) && $working_title === (string) $existing['published_title'];
			$follow_desc   = '' !== (string) ( $existing['published_description'] ?? '' ) && $working_desc === (string) $existing['published_description'];
			if ( $follow_title ) {
				$working_title = $title;
			}
			if ( $follow_desc ) {
				$working_desc = $desc;
			}
			$old_work_hashes = $this->decoded_unit_hashes( $existing['working_unit_hashes'] ?? null );
			foreach ( array( 'title', 'description' ) as $field ) {
				$follows = ( 'title' === $field && $follow_title ) || ( 'description' === $field && $follow_desc );
				if ( ! $follows ) {
					continue;
				}
				if ( isset( $hashes[ $field ] ) ) {
					$old_work_hashes[ $field ] = $hashes[ $field ];
				} else {
					unset( $old_work_hashes[ $field ] );
				}
			}
			$working_json = array() === $old_work_hashes ? null : (string) wp_json_encode( $old_work_hashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		}
		// A kept working text that still differs from the new live text is the
		// person's draft or hand-in, not a publication of their text. The row
		// keeps its working state, the English it was made against and its
		// provenance; only the live columns and the revision move.
		$kept_draft = $keep_person && ( $working_title !== $title || $working_desc !== $desc );
		$current = array_merge(
			$existing,
			array(
				'title'               => $title,
				'description'         => $desc,
				'working_written_as'  => 'model',
				'working_unit_hashes' => $hashes_json,
				'source_hash'         => $source_hash,
				'translator_id'       => $publisher,
				'content_revision'    => $revision,
			)
		);
		$mode_override = isset( $publication_facts['mode'] ) && in_array( $publication_facts['mode'], array( 'model', 'review' ), true ) ? $publication_facts['mode'] : 'model';
		$version = $this->publication_version( $current, $now, $mode_override, $publisher, $worker );
		if ( array() !== $publication_facts ) {
			if ( 'model' === $version['mode'] ) {
				$version['accepted_by']  = null;
				$version['accepted_at']  = null;
				$version['accepted_via'] = null;
				$version['written_by']   = null;
			} else {
				$accepted_by = isset( $publication_facts['accepted_by'] ) ? (int) $publication_facts['accepted_by'] : 0;
				$version['accepted_by'] = $accepted_by > 0 ? $accepted_by : null;
				$version['accepted_at'] = null !== $version['accepted_by'] ? $now : null;
				if ( isset( $publication_facts['accepted_via'] ) && in_array( $publication_facts['accepted_via'], array( 'person', 'agent' ), true ) ) {
					$version['accepted_via'] = null !== $version['accepted_by'] ? $publication_facts['accepted_via'] : null;
				}
				if ( array_key_exists( 'written_by', $publication_facts ) ) {
					$written_by            = (int) ( $publication_facts['written_by'] ?? 0 );
					$version['written_by'] = $written_by > 0 ? $written_by : null;
				} elseif ( 'person' === (string) ( $existing['working_written_as'] ?? '' ) && (int) ( $existing['translator_id'] ?? 0 ) > 0 ) {
					$version['written_by'] = (int) $existing['translator_id'];
				}
			}
			if ( isset( $publication_facts['machine_check'] ) && is_array( $publication_facts['machine_check'] ) ) {
				$encoded_check = wp_json_encode( $publication_facts['machine_check'], JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
				if ( ! is_string( $encoded_check ) ) {
					return $this->localization_save_failed();
				}
				$version['machine_check'] = $encoded_check;
			}
		}
		$updates = array(
			'title'                   => $working_title,
			'description'             => $working_desc,
			'workflow_status'         => $kept_draft ? (string) ( $existing['workflow_status'] ?? 'draft' ) : 'published',
			'source_hash'             => $kept_draft ? (string) ( $existing['source_hash'] ?? '' ) : $source_hash,
			'is_stale'                => $kept_draft ? (int) ( $existing['is_stale'] ?? 0 ) : 0,
			'provenance'              => $kept_draft ? (string) ( $existing['provenance'] ?? '' ) : ( in_array( $channel, self::MODEL_CHANNELS, true ) ? 'mcp' : 'manual' ),
			'working_written_as'      => $keep_person ? 'person' : 'model',
			'working_unit_hashes'     => $working_json,
			'translator_id'           => $keep_person ? (int) ( $existing['translator_id'] ?? 0 ) : $publisher,
			'reviewer_id'             => get_current_user_id(),
			'content_revision'        => $revision,
			'published_title'         => $title,
			'published_description'   => $desc,
			'published_source_hash'   => $source_hash,
			'published_revision'      => $revision,
			'published_at'            => $now,
			'published_mode'          => $version['mode'],
			'published_unit_hashes'   => $version['unit_hashes'],
			'date_modified'           => $now,
		);
		// A publication ends any hand-in and send-back of the working text,
		// unless the person's draft itself stays where it is: a kept draft
		// keeps both records whatever its status.
		if ( ! $kept_draft ) {
			$updates['handed_in'] = null;
			$updates['returned']  = null;
		}
		if ( ! $this->database_is_idle() ) {
			return $this->localization_save_failed();
		}
		if ( ! $this->begin_owned_write() ) {
			return $this->localization_save_failed();
		}
		// Lock in the order deletion and the other writers use: the item,
		// then the localization row, then the version rows below.
		$items_table = Free_Library_Database::instance()->get_table_name( 'items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; its identifier is a typed placeholder.
		$locked_item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items_table} WHERE id = %d FOR UPDATE", (int) $item_id ), ARRAY_A );
		if ( ! is_array( $locked_item ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		$item = $locked_item;
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; its identifier is a typed placeholder.
		$locked_row = $wpdb->get_row( $wpdb->prepare( "SELECT id, content_revision FROM {$table} WHERE id = %d FOR UPDATE", (int) $existing['id'] ), ARRAY_A );
		if ( ! is_array( $locked_row ) || (int) $locked_row['content_revision'] !== $expected || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$conflict = is_array( $locked_row ) && $this->database_diagnostic_is_clear( $wpdb );
			$this->rollback_owned_write();
			return $conflict
				? new WP_Error( 'localization_revision_conflict', __( 'The localization was changed by another editor.', 'free-library' ), array( 'status' => 409 ) )
				: $this->localization_save_failed();
		}
		$closed = $this->close_live_version( $existing, $now );
		if ( is_wp_error( $closed ) ) {
			$this->rollback_owned_write();
			return $closed;
		}
		$version_id = $this->insert_publication_version( $version );
		if ( is_wp_error( $version_id ) ) {
			$this->rollback_owned_write();
			return $version_id;
		}
		$updates['published_version_id'] = $version_id;
		$updated = $wpdb->update(
			$table,
			$updates,
			array(
				'id'               => (int) $existing['id'],
				'content_revision' => $expected,
			)
		);
		$outcome = $this->guarded_write_outcome( $updated, $this->database_diagnostic_is_clear( $wpdb ) );
		if ( 'ok' !== $outcome ) {
			$this->rollback_owned_write();
			return 'conflict' === $outcome
				? new WP_Error( 'localization_revision_conflict', __( 'The localization was changed by another editor.', 'free-library' ), array( 'status' => 409 ) )
				: $this->localization_save_failed();
		}
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		if ( ! $this->commit_owned_write() ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		return $this->complete_localization_save( $item_id, $language_code, $revision );
	}

	/**
	 * Record one machine check on the item's live version.
	 *
	 * The check belongs to the version it read: it is written only while that
	 * version is the item's live one and has not been replaced, and nothing is
	 * written otherwise. The row is locked and re-read inside a transaction so
	 * a publication landing between the read and the write cannot move it.
	 *
	 * The version must still be the item's live one, written by a model and
	 * without a machine check of its own: a person's or another model's later
	 * publication is not this run's to mark, and a second sweep cannot write
	 * over an existing check.
	 *
	 * @param mixed               $item_id       Item identifier.
	 * @param mixed               $language_code Target language tag.
	 * @param mixed               $version_id    The version the check read.
	 * @param array<string,mixed> $check         at, by, doubts, note and worker.
	 * @return array<string,mixed>|WP_Error Recorded version or a bounded failure.
	 */
	public function record_check( $item_id, $language_code, $version_id, array $check ) {
		global $wpdb;
		if ( ! $this->schema_ready() ) {
			return $this->migration_required_error();
		}
		$item = $this->get_item_row( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! is_array( $item ) ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$ownership = $this->assert_library_managed_localization( $item );
		if ( is_wp_error( $ownership ) ) {
			return $ownership;
		}
		$language_code   = free_library_normalize_language_code( $language_code, 'und' );
		$source_language = free_library_normalize_language_code( $item['language_code'] ?? '', 'und' );
		if ( 'und' === $language_code || $language_code === $source_language ) {
			return new WP_Error( 'invalid_target_language', __( 'A valid target language different from the source language is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		$not_live = new WP_Error( 'translation_version_not_current', __( 'The live version is not the one the check read.', 'free-library' ), array( 'status' => 409 ) );
		$table    = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		$versions = Free_Library_Database::instance()->get_table_name( 'item_localization_versions' );
		if ( ! $this->database_is_idle() ) {
			return $this->localization_save_failed();
		}
		if ( ! $this->begin_owned_write() ) {
			return $this->localization_save_failed();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; item ID and language are typed placeholders.
		$locked = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE item_id = %d AND language_code = %s FOR UPDATE", (int) $item_id, $language_code ), ARRAY_A );
		if ( ! is_array( $locked ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return is_array( $locked ) ? $this->localization_save_failed() : $not_live;
		}
		if ( (int) ( $locked['published_revision'] ?? 0 ) < 1 || (int) ( $locked['published_version_id'] ?? 0 ) !== (int) $version_id ) {
			$this->rollback_owned_write();
			return $not_live;
		}
		$ownership = $this->assert_library_managed_localization( $item, $locked );
		if ( is_wp_error( $ownership ) ) {
			$this->rollback_owned_write();
			return $ownership;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; its identifiers are typed placeholders.
		$version = $wpdb->get_row( $wpdb->prepare( "SELECT id, mode, machine_check, replaced_at FROM {$versions} WHERE id = %d AND item_id = %d AND language_code = %s", (int) $version_id, (int) $item_id, $language_code ), ARRAY_A );
		if ( ! is_array( $version ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		if (
			null !== ( $version['replaced_at'] ?? null )
			|| 'model' !== (string) ( $version['mode'] ?? '' )
			|| null !== ( $version['machine_check'] ?? null )
		) {
			$this->rollback_owned_write();
			return $not_live;
		}
		$encoded = wp_json_encode( $check, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $encoded ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		$updated = $wpdb->update(
			$versions,
			array( 'machine_check' => $encoded ),
			array(
				'id'            => (int) $version_id,
				'replaced_at'   => null,
				'mode'          => 'model',
				'machine_check' => null,
			)
		);
		if ( 1 !== $updated ) {
			$clear = $this->database_diagnostic_is_clear( $wpdb );
			$this->rollback_owned_write();
			return ( 0 === $updated && $clear ) ? $not_live : $this->localization_save_failed();
		}
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		if ( ! $this->commit_owned_write() ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		return array(
			'item_id'       => (int) $item_id,
			'language_code' => $language_code,
			'version_id'    => (int) $version_id,
		);
	}

	/**
	 * Complete a pending hand-in when the publication would write the live text again.
	 *
	 * The text is already live, so no new version is made; the acceptance is
	 * recorded on the live version and the hand-in ends.
	 *
	 * @param array<string,mixed> $existing          Localization row as read.
	 * @param int                 $expected          Current content revision.
	 * @param array<string,mixed> $publication_facts Acceptance facts.
	 * @return array<string,mixed>|WP_Error Saved localization or a bounded failure.
	 */
	private function complete_pending_handin( array $existing, int $expected, array $publication_facts ) {
		global $wpdb;
		$table    = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		$versions = Free_Library_Database::instance()->get_table_name( 'item_localization_versions' );
		if ( ! $this->database_is_idle() || ! $this->begin_owned_write() ) {
			return $this->localization_save_failed();
		}
		$now     = current_time( 'mysql' );
		$updated = $wpdb->update(
			$table,
			array(
				'workflow_status' => 'published',
				'published_mode'  => 'review',
				'handed_in'       => null,
				'returned'        => null,
				'date_modified'   => $now,
			),
			array(
				'id'               => (int) $existing['id'],
				'content_revision' => $expected,
			)
		);
		if ( 1 !== $updated || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		$accepted_by  = isset( $publication_facts['accepted_by'] ) ? (int) $publication_facts['accepted_by'] : get_current_user_id();
		$accepted_via = isset( $publication_facts['accepted_via'] ) && in_array( $publication_facts['accepted_via'], array( 'person', 'agent' ), true )
			? (string) $publication_facts['accepted_via']
			: ( $this->request_is_person() ? 'person' : 'agent' );
		$version_id = (int) ( $existing['published_version_id'] ?? 0 );
		if ( $accepted_by > 0 && $version_id > 0 ) {
			$accepted = $wpdb->update(
				$versions,
				array(
					'mode'         => 'review',
					'accepted_by'  => $accepted_by,
					'accepted_at'  => $now,
					'accepted_via' => $accepted_via,
				),
				array(
					'id'          => $version_id,
					'replaced_at' => null,
				)
			);
			if ( 1 !== $accepted || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
				$this->rollback_owned_write();
				return $this->localization_save_failed();
			}
		}
		if ( ! $this->commit_owned_write() ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		return $this->complete_localization_save( (int) $existing['item_id'], (string) $existing['language_code'], $expected );
	}

	/**
	 * Mark a live text as reviewed without a new publication.
	 *
	 * The row's published mode becomes `review` and the acceptance is recorded
	 * on the live version row, whose own mode stays as it went live. The
	 * revision does not rise: the text itself did not change, and the caller
	 * has already checked that the English is unchanged and no differing
	 * working text waits.
	 *
	 * @param mixed  $item_id          Item identifier.
	 * @param mixed  $language_code    Localization language tag.
	 * @param mixed  $expected_revision Expected current content revision.
	 * @param int    $reviewer_id      The accepting user.
	 * @param string $via              How the acceptance came: person or agent.
	 * @return array<string,mixed>|WP_Error Observed localization or a bounded failure.
	 */
	public function mark_live_reviewed( $item_id, $language_code, $expected_revision, int $reviewer_id, string $via ) {
		global $wpdb;
		if ( ! $this->schema_ready() ) {
			return $this->migration_required_error();
		}
		$item = $this->get_item_row( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! is_array( $item ) ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$ownership = $this->assert_library_managed_localization( $item );
		if ( is_wp_error( $ownership ) ) {
			return $ownership;
		}
		$language_code   = free_library_normalize_language_code( $language_code, 'und' );
		$source_language = free_library_normalize_language_code( $item['language_code'] ?? '', 'und' );
		if ( 'und' === $language_code || $language_code === $source_language ) {
			return new WP_Error( 'invalid_target_language', __( 'A valid target language different from the source language is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( $reviewer_id < 1 || ! in_array( $via, array( 'person', 'agent' ), true ) ) {
			return $this->localization_save_failed();
		}
		$table = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		$versions = Free_Library_Database::instance()->get_table_name( 'item_localization_versions' );
		if ( ! $this->database_is_idle() || ! $this->begin_owned_write() ) {
			return $this->localization_save_failed();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; item ID and language are typed placeholders.
		$locked = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE item_id = %d AND language_code = %s FOR UPDATE", (int) $item_id, $language_code ), ARRAY_A );
		if ( ! is_array( $locked ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		if ( (int) ( $locked['published_revision'] ?? 0 ) < 1 || (int) ( $locked['published_version_id'] ?? 0 ) < 1 ) {
			$this->rollback_owned_write();
			return new WP_Error( 'localization_not_published', __( 'The localization is not published.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( (int) $expected_revision !== (int) ( $locked['content_revision'] ?? 0 ) ) {
			$this->rollback_owned_write();
			return new WP_Error(
				'localization_revision_conflict',
				__( 'The localization was changed by another editor.', 'free-library' ),
				array(
					'status'            => 409,
					'expected_revision' => (int) ( $locked['content_revision'] ?? 0 ),
				)
			);
		}
		$ownership = $this->assert_library_managed_localization( $item, $locked );
		if ( is_wp_error( $ownership ) ) {
			$this->rollback_owned_write();
			return $ownership;
		}
		$now = current_time( 'mysql' );
		$updated = $wpdb->update(
			$table,
			array(
				'published_mode' => 'review',
				'handed_in'      => null,
				'date_modified'  => $now,
			),
			array(
				'id'               => (int) $locked['id'],
				'content_revision' => (int) $locked['content_revision'],
			)
		);
		if ( 1 !== $updated || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		$accepted = $wpdb->update(
			$versions,
			array(
				'accepted_by'   => $reviewer_id,
				'accepted_at'   => $now,
				'accepted_via'  => $via,
			),
			array(
				'id'          => (int) $locked['published_version_id'],
				'replaced_at' => null,
			)
		);
		if ( 1 !== $accepted || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		if ( ! $this->commit_owned_write() ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		return $this->complete_localization_save( $item_id, $language_code, (int) $locked['content_revision'] );
	}

	/**
	 * Discard a working text, restoring the live text as the working copy.
	 *
	 * With something live, the working text becomes the live text again, with
	 * the live text's authorship, fingerprints and source hash. With nothing
	 * live, the working row is deleted; its versions, if any, stay in history.
	 *
	 * @param mixed $item_id           Item identifier.
	 * @param mixed $language_code     Localization language tag.
	 * @param mixed $expected_revision Expected current content revision.
	 * @return array<string,mixed>|WP_Error Observed localization, or the deleted row's identity.
	 */
	public function discard_working( $item_id, $language_code, $expected_revision ) {
		global $wpdb;
		if ( ! $this->schema_ready() ) {
			return $this->migration_required_error();
		}
		$item = $this->get_item_row( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! is_array( $item ) ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$ownership = $this->assert_library_managed_localization( $item );
		if ( is_wp_error( $ownership ) ) {
			return $ownership;
		}
		$language_code   = free_library_normalize_language_code( $language_code, 'und' );
		$source_language = free_library_normalize_language_code( $item['language_code'] ?? '', 'und' );
		if ( 'und' === $language_code || $language_code === $source_language ) {
			return new WP_Error( 'invalid_target_language', __( 'A valid target language different from the source language is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		$table = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		if ( ! $this->database_is_idle() || ! $this->begin_owned_write() ) {
			return $this->localization_save_failed();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; item ID and language are typed placeholders.
		$locked = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE item_id = %d AND language_code = %s FOR UPDATE", (int) $item_id, $language_code ), ARRAY_A );
		if ( ! is_array( $locked ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return is_array( $locked ) ? $this->localization_save_failed() : new WP_Error( 'localization_not_found', __( 'Localization not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( (int) $expected_revision !== (int) ( $locked['content_revision'] ?? 0 ) ) {
			$this->rollback_owned_write();
			return new WP_Error(
				'localization_revision_conflict',
				__( 'The localization was changed by another editor.', 'free-library' ),
				array(
					'status'            => 409,
					'expected_revision' => (int) ( $locked['content_revision'] ?? 0 ),
				)
			);
		}
		$ownership = $this->assert_library_managed_localization( $item, $locked );
		if ( is_wp_error( $ownership ) ) {
			$this->rollback_owned_write();
			return $ownership;
		}
		$now      = current_time( 'mysql' );
		$revision = (int) $locked['content_revision'] + 1;
		$live_writer = null;
		if ( (int) ( $locked['published_version_id'] ?? 0 ) > 0 ) {
			$versions = Free_Library_Database::instance()->get_table_name( 'item_localization_versions' );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; its identifier is a typed placeholder.
			$live_version = $wpdb->get_row( $wpdb->prepare( "SELECT written_by, accepted_by FROM {$versions} WHERE id = %d", (int) $locked['published_version_id'] ), ARRAY_A );
			if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
				$this->rollback_owned_write();
				return $this->localization_save_failed();
			}
			if ( is_array( $live_version ) ) {
				$live_writer = (int) ( $live_version['written_by'] ?? 0 ) > 0
					? (int) $live_version['written_by']
					: ( (int) ( $live_version['accepted_by'] ?? 0 ) > 0 ? (int) $live_version['accepted_by'] : null );
			}
		}
		if ( (int) ( $locked['published_revision'] ?? 0 ) > 0 ) {
			$updated = $wpdb->update(
				$table,
				array(
					'title'                 => (string) ( $locked['published_title'] ?? '' ),
					'description'           => (string) ( $locked['published_description'] ?? '' ),
					'workflow_status'       => 'published',
					'source_hash'           => (string) ( $locked['published_source_hash'] ?? '' ),
					'working_written_as'    => 'review' === (string) ( $locked['published_mode'] ?? '' ) ? 'person' : 'model',
					'working_unit_hashes'   => $locked['published_unit_hashes'] ?? null,
					'translator_id'         => $live_writer,
					'handed_in'             => null,
					'content_revision'      => $revision,
					'date_modified'         => $now,
				),
				array(
					'id'               => (int) $locked['id'],
					'content_revision' => (int) $locked['content_revision'],
				)
			);
			if ( 1 !== $updated || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
				$this->rollback_owned_write();
				return $this->localization_save_failed();
			}
			if ( ! $this->commit_owned_write() ) {
				$this->rollback_owned_write();
				return $this->localization_save_failed();
			}
			return $this->complete_localization_save( $item_id, $language_code, $revision );
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; its identifiers are typed placeholders.
		$deleted = $wpdb->query(
			$wpdb->prepare(
				'DELETE FROM %i WHERE id = %d AND content_revision = %d',
				$table,
				(int) $locked['id'],
				(int) $locked['content_revision']
			)
		);
		if ( 1 !== $deleted || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		if ( ! $this->commit_owned_write() ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		$this->complete_public_cache_after_localization_write( $item_id, $language_code, (int) $locked['content_revision'] );
		return array(
			'item_id'          => (int) $item_id,
			'language_code'    => $language_code,
			'content_revision' => 0,
		);
	}

	/**
	 * Load one published version into the working text as a draft.
	 *
	 * The two fields keep their keys, so placement by fingerprint is the
	 * identity here: the version's text becomes the restorer's working text,
	 * made against the English as it is now. The expected revision is the
	 * review provider's revision: the row's, or 0 when no row exists, in
	 * which case the new row is guarded on the item's own revision.
	 *
	 * @param mixed  $item_id           Item identifier.
	 * @param mixed  $language_code     Localization language tag.
	 * @param mixed  $version_id        Version to restore.
	 * @param mixed  $expected_revision Provider revision: the row's, or 0 with no row.
	 * @param int    $actor_id          The restoring user.
	 * @param string $via               How the restore came: person or agent. The restored
	 *                                  draft is always the restorer's own person text; the channel
	 *                                  it arrived by is provenance, as for a person's save.
	 * @return array<string,mixed>|WP_Error Observed localization or a bounded failure.
	 */
	public function restore_localization_version( $item_id, $language_code, $version_id, $expected_revision, int $actor_id, string $via = 'person' ) {
		global $wpdb;
		if ( ! $this->schema_ready() ) {
			return $this->migration_required_error();
		}
		$item = $this->get_item_row( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! is_array( $item ) ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$ownership = $this->assert_library_managed_localization( $item );
		if ( is_wp_error( $ownership ) ) {
			return $ownership;
		}
		$language_code   = free_library_normalize_language_code( $language_code, 'und' );
		$source_language = free_library_normalize_language_code( $item['language_code'] ?? '', 'und' );
		if ( 'und' === $language_code || $language_code === $source_language ) {
			return new WP_Error( 'invalid_target_language', __( 'A valid target language different from the source language is required.', 'free-library' ), array( 'status' => 400 ) );
		}
		if ( $actor_id < 1 || ! in_array( $via, array( 'person', 'agent' ), true ) || (int) $version_id < 1 ) {
			return $this->localization_save_failed();
		}
		$table    = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		$versions = Free_Library_Database::instance()->get_table_name( 'item_localization_versions' );
		if ( ! $this->database_is_idle() || ! $this->begin_owned_write() ) {
			return $this->localization_save_failed();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table names; every value is a typed placeholder.
		$version = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$versions} WHERE id = %d AND item_id = %d AND language_code = %s", (int) $version_id, (int) $item_id, $language_code ), ARRAY_A );
		if ( ! is_array( $version ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return is_array( $version ) ? $this->localization_save_failed() : new WP_Error( 'localization_version_not_found', __( 'Localization version not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		if ( '' === trim( (string) ( $version['title'] ?? '' ) ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; item ID and language are typed placeholders.
		$locked = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE item_id = %d AND language_code = %s FOR UPDATE", (int) $item_id, $language_code ), ARRAY_A );
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ( null !== $locked && ! is_array( $locked ) ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		$provider_revision = is_array( $locked ) ? (int) $locked['content_revision'] : 0;
		if ( (int) $expected_revision !== $provider_revision ) {
			$this->rollback_owned_write();
			return new WP_Error(
				'localization_revision_conflict',
				__( 'The localization was changed by another editor.', 'free-library' ),
				array(
					'status'            => 409,
					'expected_revision' => $provider_revision,
				)
			);
		}
		$ownership = $this->assert_library_managed_localization( $item, $locked );
		if ( is_wp_error( $ownership ) ) {
			$this->rollback_owned_write();
			return $ownership;
		}
		$base     = is_array( $locked ) ? (int) $locked['content_revision'] : (int) ( $item['content_revision'] ?? 0 );
		$revision = $base + 1;
		$now      = current_time( 'mysql' );
		$hashes   = $this->unit_hashes( $item );
		$row      = array(
			'item_id'             => (int) $item_id,
			'language_code'       => $language_code,
			'title'               => sanitize_text_field( (string) $version['title'] ),
			'description'         => wp_kses_post( (string) ( $version['description'] ?? '' ) ),
			'workflow_status'     => 'draft',
			'source_hash'         => $this->get_source_hash( $item ),
			'is_stale'            => 0,
			'provenance'          => 'person' === $via ? 'manual' : 'mcp',
			'managed_by'          => 'library',
			'content_revision'    => $revision,
			'translator_id'       => $actor_id,
			'working_written_as'  => 'person',
			'working_unit_hashes' => array() === $hashes ? null : (string) wp_json_encode( $hashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ),
			'handed_in'           => null,
			'returned'            => null,
			'date_modified'       => $now,
		);
		if ( is_array( $locked ) ) {
			$row['external_source_id'] = $locked['external_source_id'] ?? null;
			$updated = $wpdb->update(
				$table,
				$row,
				array(
					'id'               => (int) $locked['id'],
					'content_revision' => $base,
				)
			);
			if ( 1 !== $updated ) {
				$this->rollback_owned_write();
				return new WP_Error( 'localization_revision_conflict', __( 'The localization was changed by another editor.', 'free-library' ), array( 'status' => 409 ) );
			}
		} else {
			$row['date_created'] = $now;
			if ( false === $wpdb->insert( $table, $row ) ) {
				$this->rollback_owned_write();
				return $this->localization_save_failed();
			}
		}
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		if ( ! $this->commit_owned_write() ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		return $this->complete_localization_save( $item_id, $language_code, $revision );
	}

	/**
	 * List one localization's published versions, newest first.
	 *
	 * @param int    $item_id       Item identifier.
	 * @param string $language_code Localization language tag.
	 * @param int    $limit         Maximum versions, at most 50.
	 * @return list<array<string,mixed>>|WP_Error Version rows or a bounded failure.
	 */
	public function list_versions( $item_id, $language_code, int $limit = 50 ) {
		global $wpdb;
		if ( ! $this->schema_ready() ) {
			return $this->migration_required_error();
		}
		$limit = max( 1, min( 50, $limit ) );
		$table = Free_Library_Database::instance()->get_table_name( 'item_localization_versions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; every value is a typed placeholder.
		$rows = $wpdb->get_results(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE item_id = %d AND language_code = %s ORDER BY id DESC LIMIT %d',
				$table,
				(int) $item_id,
				free_library_normalize_language_code( $language_code, 'und' ),
				$limit
			),
			ARRAY_A
		);
		if ( ! is_array( $rows ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return $this->read_unavailable();
		}
		return $rows;
	}

	/**
	 * Read one published version of a localization.
	 *
	 * @param int    $item_id       Item identifier.
	 * @param string $language_code Localization language tag.
	 * @param int    $version_id    Version identifier.
	 * @return array<string,mixed>|WP_Error|null Version row, healthy absence or a bounded failure.
	 */
	public function get_version( $item_id, $language_code, $version_id ) {
		global $wpdb;
		if ( ! $this->schema_ready() ) {
			return $this->migration_required_error();
		}
		$table = Free_Library_Database::instance()->get_table_name( 'item_localization_versions' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; every value is a typed placeholder.
		$row = $wpdb->get_row(
			$wpdb->prepare(
				'SELECT * FROM %i WHERE id = %d AND item_id = %d AND language_code = %s',
				$table,
				(int) $version_id,
				(int) $item_id,
				free_library_normalize_language_code( $language_code, 'und' )
			),
			ARRAY_A
		);
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) || ( null !== $row && ! is_array( $row ) ) ) {
			return $this->read_unavailable();
		}
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Record one publication that the LMS projection wrote directly.
	 *
	 * A course owns its own text, so the projection never runs the person
	 * rule. It still leaves the Library's record complete: when the text it
	 * just published differs from the live version (or there is no live
	 * version), the live version is closed and its successor inserted, and the
	 * row names that version and whose text it is. The caller owns the
	 * projection's transaction; this method opens none.
	 *
	 * @param array<string,mixed> $row Localization row as the projection wrote it.
	 * @return true|WP_Error Whether the row now carries its live version.
	 */
	public function record_projected_publication( array $row ) {
		global $wpdb;
		if ( ! $this->schema_ready() ) {
			return $this->migration_required_error();
		}
		$item_id   = (int) ( $row['item_id'] ?? 0 );
		$language  = free_library_normalize_language_code( $row['language_code'] ?? '', 'und' );
		$published = (int) ( $row['published_revision'] ?? 0 );
		if ( $item_id < 1 || 'und' === $language || $published < 1 ) {
			return true;
		}
		$reviewer    = (int) ( $row['reviewer_id'] ?? 0 );
		$translator  = (int) ( $row['translator_id'] ?? 0 );
		$mode        = 'manual' === ( $row['provenance'] ?? '' ) && $reviewer > 0 ? 'review' : 'model';
		$version_id  = (int) ( $row['published_version_id'] ?? 0 );
		$live        = $version_id > 0 ? $this->projected_version_row( $version_id, $item_id, $language ) : null;
		if ( is_wp_error( $live ) ) {
			return $live;
		}
		if (
			is_array( $live )
			&& (string) ( $live['title'] ?? '' ) === (string) ( $row['published_title'] ?? '' )
			&& (string) ( $live['description'] ?? '' ) === (string) ( $row['published_description'] ?? '' )
		) {
			return true;
		}
		$item = $this->get_item_row( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! is_array( $item ) ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$source_hash = (string) ( $row['published_source_hash'] ?? '' );
		$hashes      = $this->unit_hashes( $item );
		$now         = current_time( 'mysql', true );
		$published_at = (string) ( $row['published_at'] ?? '' );
		if ( '' === $published_at ) {
			$published_at = $now;
		}
		$version = array(
			'item_id'       => $item_id,
			'language_code' => $language,
			'title'         => (string) ( $row['published_title'] ?? '' ),
			'description'   => (string) ( $row['published_description'] ?? '' ),
			'unit_hashes'   => array() !== $hashes && hash_equals( $this->get_source_hash( $item ), $source_hash ) ? (string) wp_json_encode( $hashes, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES ) : null,
			'source_hash'   => $source_hash,
			'mode'          => $mode,
			'written_by'    => 'review' === $mode && $translator > 0 ? $translator : null,
			'accepted_by'   => 'review' === $mode ? $reviewer : null,
			'accepted_at'   => 'review' === $mode ? $published_at : null,
			'accepted_via'  => 'review' === $mode ? 'person' : null,
			'published_by'  => null,
			'published_at'  => $published_at,
			'replaced_at'   => null,
			'machine_check' => null,
			'worker'        => null,
		);
		if ( $version_id > 0 ) {
			$closed = $this->close_live_version( array( 'published_version_id' => $version_id ), $now );
			if ( is_wp_error( $closed ) ) {
				return $closed;
			}
		}
		$new_version = $this->insert_publication_version( $version );
		if ( is_wp_error( $new_version ) ) {
			return $new_version;
		}
		$table   = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		$updated = $wpdb->update(
			$table,
			array(
				'published_mode'        => $version['mode'],
				'published_unit_hashes' => $version['unit_hashes'],
				'published_version_id'  => $new_version,
				'working_written_as'    => 'review' === $mode ? 'person' : 'model',
			),
			array( 'id' => (int) ( $row['id'] ?? 0 ) )
		);
		if ( 1 !== $updated || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return $this->localization_save_failed();
		}
		return true;
	}

	/**
	 * Close the live version of a localization the projection is removing.
	 *
	 * The row is about to disappear, so its history must already have its
	 * successor closed rather than pointing at a version that is still live.
	 *
	 * @param array<string,mixed> $row Localization row about to be removed.
	 * @return true|WP_Error Whether the live version was closed or none was.
	 */
	public function retire_projected_publication( array $row ) {
		if ( ! $this->schema_ready() ) {
			return $this->migration_required_error();
		}
		if ( (int) ( $row['published_version_id'] ?? 0 ) < 1 ) {
			return true;
		}
		return $this->close_live_version( $row, current_time( 'mysql', true ) );
	}

	/**
	 * Read one version of a projected localization.
	 *
	 * @param int    $version_id Version identifier.
	 * @param int    $item_id    Item identifier.
	 * @param string $language   Normalized language tag.
	 * @return array<string,mixed>|WP_Error|null Version row, absence or an unavailable read.
	 */
	private function projected_version_row( int $version_id, int $item_id, string $language ) {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'item_localization_versions' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The versions table identifier is fixed by Free_Library_Database; every value remains a typed placeholder.
				"SELECT * FROM {$table} WHERE id = %d AND item_id = %d AND language_code = %s",
				$version_id,
				$item_id,
				$language
			),
			ARRAY_A
		);
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return $this->localization_save_failed();
		}
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Move a localization through its allowed workflow transition.
	 *
	 * The hand-in facts are derived from the request, except when a translation
	 * run passes the exact facts its own ending recorded.
	 *
	 * @param mixed $item_id           Item identifier.
	 * @param mixed $language_code     Localization language tag.
	 * @param mixed $target_status     Requested workflow state.
	 * @param mixed $expected_revision Expected current content revision.
	 * @param bool  $replace_person_version Whether an editor explicitly replaces a person's text.
	 * @param array<string,mixed> $hand_in Explicit hand-in facts, or an empty array to derive them.
	 * @return array<string,mixed>|WP_Error Observed updated localization or a bounded failure.
	 */
	public function transition( $item_id, $language_code, $target_status, $expected_revision, $replace_person_version = false, array $hand_in = array() ) {
		return $this->transition_localization( $item_id, $language_code, $target_status, $expected_revision, $replace_person_version, $hand_in, null );
	}

	/**
	 * Send one handed-in localization back to its writer.
	 *
	 * The send-back is a transition from review to draft by someone other than
	 * the person who handed the text in. It keeps the working text where it is
	 * and records who sent it back, how and why, so the review contract's
	 * `returned` shape has something durable behind it.
	 *
	 * @param mixed  $item_id           Item identifier.
	 * @param mixed  $language_code     Localization language tag.
	 * @param mixed  $expected_revision Expected current content revision.
	 * @param string $note              Plain-text note of 1 to 2,000 characters.
	 * @return array<string,mixed>|WP_Error Observed updated localization or a bounded failure.
	 */
	public function return_to_draft( $item_id, $language_code, $expected_revision, string $note ) {
		return $this->transition_localization( $item_id, $language_code, 'draft', $expected_revision, false, array(), $note );
	}

	/**
	 * Move one localization through its allowed workflow transition.
	 *
	 * @param mixed       $item_id           Item identifier.
	 * @param mixed       $language_code     Localization language tag.
	 * @param mixed       $target_status     Requested workflow state.
	 * @param mixed       $expected_revision Expected current content revision.
	 * @param bool        $replace_person_version Whether an editor explicitly replaces a person's text.
	 * @param array<string,mixed> $hand_in   Explicit hand-in facts, or an empty array to derive them.
	 * @param string|null $return_note       Send-back note, or null when this is not a send-back.
	 * @return array<string,mixed>|WP_Error Observed updated localization or a bounded failure.
	 */
	private function transition_localization( $item_id, $language_code, $target_status, $expected_revision, $replace_person_version, array $hand_in, ?string $return_note ) {
		global $wpdb;
		if ( ! $this->schema_ready() ) {
			return $this->migration_required_error();
		}
		$target_status = sanitize_key( $target_status );
		if ( ! in_array( $target_status, self::WORKFLOW, true ) ) {
			return new WP_Error( 'invalid_localization_status', __( 'Invalid localization workflow status.', 'free-library' ), array( 'status' => 400 ) );
		}

		$current = $this->get_localization( $item_id, $language_code );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( ! $current ) {
			return new WP_Error( 'localization_not_found', __( 'Localization not found.', 'free-library' ), array( 'status' => 404 ) );
		}
		$item = $this->get_item_row( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! $item ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$ownership = $this->assert_library_managed_localization( $item, $current );
		if ( is_wp_error( $ownership ) ) {
			return $ownership;
		}
		if ( (int) $expected_revision !== (int) $current['content_revision'] ) {
			return new WP_Error(
				'localization_revision_conflict',
				__( 'The localization was changed by another editor.', 'free-library' ),
				array(
					'status'            => 409,
					'expected_revision' => (int) $current['content_revision'],
				)
			);
		}
		if ( in_array( $target_status, array( 'approved', 'published' ), true ) ) {
			$current_source_hash = $this->get_source_hash( $item );
			if ( ! empty( $current['is_stale'] ) || empty( $current['source_hash'] ) || ! hash_equals( $current_source_hash, (string) $current['source_hash'] ) ) {
				return new WP_Error(
					'localization_source_changed',
					__( 'The source item changed. Refresh the translation before publishing it.', 'free-library' ),
					array(
						'status'      => 409,
						'source_hash' => $current_source_hash,
					)
				);
			}
		}

		$allowed = array(
			'draft'     => array( 'in_review' ),
			'in_review' => array( 'draft', 'approved' ),
			'approved'  => array( 'draft', 'published' ),
			'published' => array( 'draft' ),
		);
		if ( ! in_array( $target_status, $allowed[ $current['workflow_status'] ] ?? array(), true ) ) {
			return new WP_Error( 'invalid_localization_transition', __( 'That localization transition is not allowed.', 'free-library' ), array( 'status' => 409 ) );
		}
		if ( null !== $return_note && 'in_review' !== (string) ( $current['workflow_status'] ?? '' ) ) {
			return new WP_Error( 'invalid_localization_transition', __( 'That localization transition is not allowed.', 'free-library' ), array( 'status' => 409 ) );
		}
		// Rule 1 also governs publication: an agent's publication must not put
		// its working text over a person's live passage without an editor's
		// explicit replacement. A person's own publication is their acceptance
		// of the text they are publishing.
		if ( 'published' === $target_status && ! $this->request_is_person_write() ) {
			$replace = true === $replace_person_version;
			if ( $replace && ! free_library_is_editor_or_admin() ) {
				return new WP_Error( 'review_forbidden', __( 'Only an editor or administrator may replace a person\'s translation.', 'free-library' ), array( 'status' => 403 ) );
			}
			$person_fields = array();
			if ( (int) ( $current['published_revision'] ?? 0 ) > 0 ) {
				$changed_fields = array();
				foreach ( array( 'title', 'description' ) as $field ) {
					if ( (string) ( $current[ $field ] ?? '' ) !== (string) ( $current[ 'published_' . $field ] ?? '' ) ) {
						$changed_fields[] = $field;
					}
				}
				$person_fields = $this->person_passage_changes( $item, $current, $changed_fields );
				if ( is_wp_error( $person_fields ) ) {
					return $person_fields;
				}
			}
			if ( array() !== $person_fields && ! $replace ) {
				return $this->person_version_present_error(
					$person_fields,
					array(
						'title'       => (string) ( $current['title'] ?? '' ),
						'description' => (string) ( $current['description'] ?? '' ),
					)
				);
			}
		}
		if ( in_array( $target_status, array( 'approved', 'published' ), true ) && ! free_library_is_editor_or_admin() && ! $this->can_manage_lms_projection( get_current_user_id() ) ) {
			return new WP_Error( 'rest_forbidden', __( 'A course manager or Library editor must review and publish translations.', 'free-library' ), array( 'status' => 403 ) );
		}
		$records = $this->transition_records( $current, $target_status, $hand_in, $return_note );
		if ( is_wp_error( $records ) ) {
			return $records;
		}

		$table   = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		$now     = current_time( 'mysql' );
		$updates = array(
			'workflow_status'  => $target_status,
			'content_revision' => (int) $current['content_revision'] + 1,
			'date_modified'    => $now,
		);
		$updates = array_merge( $updates, $records );
		if ( in_array( $target_status, array( 'approved', 'published' ), true ) ) {
			$updates['reviewer_id'] = get_current_user_id();
		}
		$version = null;
		if ( 'published' === $target_status ) {
			$version                       = $this->publication_version( $current, $now );
			$updates['published_title']       = $current['title'];
			$updates['published_description'] = $current['description'];
			$updates['published_source_hash'] = $current['source_hash'];
			$updates['published_revision']    = (int) $current['content_revision'] + 1;
			$updates['published_at']          = $now;
			$updates['published_mode']        = $version['mode'];
			$updates['published_unit_hashes'] = $version['unit_hashes'];
		}

		if ( ! $this->database_is_idle() ) {
			return $this->localization_save_failed();
		}
		$in_transaction = null !== $version;
		if ( $in_transaction && ! $this->begin_owned_write() ) {
			return $this->localization_save_failed();
		}
		if ( $in_transaction ) {
			$locked = $this->lock_localization_write( (int) $item_id, (string) $current['language_code'], (int) $current['content_revision'] );
			if ( is_wp_error( $locked ) ) {
				$this->rollback_owned_write();
				return $locked;
			}
			$item    = $locked[0];
			$current = array_merge( $current, $locked[1] );
			$closed = $this->close_live_version( $current, $now );
			if ( is_wp_error( $closed ) ) {
				$this->rollback_owned_write();
				return $closed;
			}
			$version_id = $this->insert_publication_version( $version );
			if ( is_wp_error( $version_id ) ) {
				$this->rollback_owned_write();
				return $version_id;
			}
			$updates['published_version_id'] = $version_id;
		}
		$updated = $wpdb->update(
			$table,
			$updates,
			array(
				'id'               => (int) $current['id'],
				'content_revision' => (int) $current['content_revision'],
			)
		);
		$outcome = $this->guarded_write_outcome( $updated, $this->database_diagnostic_is_clear( $wpdb ) );
		if ( 'ok' !== $outcome ) {
			if ( $in_transaction ) {
				$this->rollback_owned_write();
			}
			return 'conflict' === $outcome
				? new WP_Error( 'localization_revision_conflict', __( 'The localization was changed by another editor.', 'free-library' ), array( 'status' => 409 ) )
				: $this->localization_save_failed();
		}
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			if ( $in_transaction ) {
				$this->rollback_owned_write();
			}
			return $this->localization_save_failed();
		}
		if ( $in_transaction && ! $this->commit_owned_write() ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		return $this->complete_localization_save( $item_id, $language_code, $updates['content_revision'] );
	}

	/**
	 * Explicitly remove the public snapshot. Returning a published row to
	 * draft for editing intentionally does not call this method.
	 *
	 * @param mixed $item_id           Item identifier.
	 * @param mixed $language_code     Localization language tag.
	 * @param mixed $expected_revision Expected current content revision.
	 * @param bool  $replace_person_version Whether an editor explicitly replaces a person's text.
	 * @return array<string,mixed>|WP_Error Observed updated localization or a bounded failure.
	 */
	public function unpublish( $item_id, $language_code, $expected_revision, $replace_person_version = false ) {
		global $wpdb;
		if ( ! $this->schema_ready() ) {
			return $this->migration_required_error();
		}
		if ( ! free_library_is_editor_or_admin() && ! $this->can_manage_lms_projection( get_current_user_id() ) ) {
			return new WP_Error( 'rest_forbidden', __( 'A course manager or Library editor must unpublish translations.', 'free-library' ), array( 'status' => 403 ) );
		}

		$current = $this->get_localization( $item_id, $language_code );
		if ( is_wp_error( $current ) ) {
			return $current;
		}
		if ( ! $current || (int) $current['published_revision'] < 1 ) {
			return new WP_Error( 'localization_not_published', __( 'The localization is not published.', 'free-library' ), array( 'status' => 409 ) );
		}
		$item = $this->get_item_row( $item_id );
		if ( is_wp_error( $item ) ) {
			return $item;
		}
		if ( ! $item ) {
			return new WP_Error( 'rest_item_not_found', __( 'Invalid item ID.', 'free-library' ), array( 'status' => 404 ) );
		}
		$ownership = $this->assert_library_managed_localization( $item, $current );
		if ( is_wp_error( $ownership ) ) {
			return $ownership;
		}
		if ( (int) $expected_revision !== (int) $current['content_revision'] ) {
			return new WP_Error(
				'localization_revision_conflict',
				__( 'The localization was changed by another editor.', 'free-library' ),
				array(
					'status'            => 409,
					'expected_revision' => (int) $current['content_revision'],
				)
			);
		}
		// Rule 1 also covers removing a live text that holds a person's passage.
		if ( ! $this->request_is_person() ) {
			$replace = true === $replace_person_version;
			if ( $replace && ! free_library_is_editor_or_admin() ) {
				return new WP_Error( 'review_forbidden', __( 'Only an editor or administrator may replace a person\'s translation.', 'free-library' ), array( 'status' => 403 ) );
			}
			$person_fields = $this->person_passage_changes( $item, $current, array( 'title', 'description' ) );
			if ( is_wp_error( $person_fields ) ) {
				return $person_fields;
			}
			if ( array() !== $person_fields && ! $replace ) {
				return $this->person_version_present_error( $person_fields, array( 'title' => null, 'description' => null ) );
			}
		}
		$table   = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		$now     = current_time( 'mysql' );
		$updates = array(
			'workflow_status'        => 'draft',
			'published_title'        => null,
			'published_description'  => null,
			'published_source_hash'  => null,
			'published_revision'     => 0,
			'published_at'           => null,
			'published_mode'         => null,
			'published_unit_hashes'  => null,
			'published_version_id'   => null,
			'handed_in'              => null,
			'content_revision'       => (int) $current['content_revision'] + 1,
			'date_modified'          => $now,
		);
		if ( ! $this->database_is_idle() ) {
			return $this->localization_save_failed();
		}
		if ( ! $this->begin_owned_write() ) {
			return $this->localization_save_failed();
		}
		$locked = $this->lock_localization_write( (int) $item_id, (string) $current['language_code'], (int) $current['content_revision'] );
		if ( is_wp_error( $locked ) ) {
			$this->rollback_owned_write();
			return $locked;
		}
		$item    = $locked[0];
		$current = array_merge( $current, $locked[1] );
		$closed = $this->close_live_version( $current, $now );
		if ( is_wp_error( $closed ) ) {
			$this->rollback_owned_write();
			return $closed;
		}
		$updated = $wpdb->update(
			$table,
			$updates,
			array(
				'id'               => (int) $current['id'],
				'content_revision' => (int) $current['content_revision'],
			)
		);
		$outcome = $this->guarded_write_outcome( $updated, $this->database_diagnostic_is_clear( $wpdb ) );
		if ( 'ok' !== $outcome ) {
			$this->rollback_owned_write();
			return 'conflict' === $outcome
				? new WP_Error( 'localization_revision_conflict', __( 'The localization was changed by another editor.', 'free-library' ), array( 'status' => 409 ) )
				: $this->localization_save_failed();
		}
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		if ( ! $this->commit_owned_write() ) {
			$this->rollback_owned_write();
			return $this->localization_save_failed();
		}
		return $this->complete_localization_save( $item_id, $language_code, $updates['content_revision'] );
	}

	/**
	 * Complete the public cache step after a committed localization write.
	 *
	 * The write is already committed when this runs, so a failing cache step
	 * must not turn the answer into an error: the caller still answers the
	 * write's own result. The cache recovers by itself instead. A direct
	 * generation bump orphans every entry cached under the old generation, so
	 * the next public read misses and reads the stored text, and a shutdown
	 * retry covers a bump that fails here too. The failure is logged with the
	 * item, language and revision it belongs to. Failures of the write itself
	 * are decided before this point and still answer as errors.
	 *
	 * @param mixed $item_id       Saved item identifier.
	 * @param mixed $language_code Saved localization language tag.
	 * @param int   $revision      Saved content revision, for the log line.
	 */
	private function complete_public_cache_after_localization_write( $item_id, $language_code, int $revision ): void {
		$completed = false;
		try {
			$completed = Free_Library_Public_Cache_Completion::complete();
		} catch ( Throwable ) {
			$completed = false;
		}
		if ( $completed ) {
			return;
		}
		error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Logged after a committed write whose cache step failed; the write's own answer stands and the cache retries below.
			sprintf(
				'Free Library localization: public cache completion failed after the committed write for item %d in %s at revision %d; retrying the invalidation directly and again at shutdown.',
				(int) $item_id,
				free_library_normalize_language_code( $language_code, 'und' ),
				$revision
			)
		);
		try {
			if ( function_exists( 'free_library_bump_public_cache_version' ) ) {
				free_library_bump_public_cache_version();
			}
			if ( function_exists( 'add_action' ) && function_exists( 'free_library_invalidate_public_cache' ) ) {
				add_action( 'shutdown', 'free_library_invalidate_public_cache', 0 );
			}
		} catch ( Throwable ) {
			error_log( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Logged so a failed cache recovery after a committed write can still be found; the write's own answer stands.
				sprintf(
					'Free Library localization: retrying the public cache invalidation also failed after the committed write for item %d in %s at revision %d.',
					(int) $item_id,
					free_library_normalize_language_code( $language_code, 'und' ),
					$revision
				)
			);
		}
	}

	/**
	 * Acknowledge the exact saved localization revision after its cache step.
	 *
	 * A cache failure here does not undo or mask the preceding write: it is
	 * recovered by complete_public_cache_after_localization_write() and the
	 * saved row is still proved by readback below. The observed identity and
	 * revision do not establish whole-form atomicity or exclude a later edit.
	 *
	 * @param mixed $item_id       Saved item identifier.
	 * @param mixed $language_code Saved localization language tag.
	 * @param int   $revision      Expected saved content revision.
	 * @return array<string,mixed>|WP_Error Observed saved row or a bounded failure.
	 */
	private function complete_localization_save( $item_id, $language_code, int $revision ) {
		$this->complete_public_cache_after_localization_write( $item_id, $language_code, $revision );
		$saved = $this->get_localization( $item_id, $language_code );
		if ( is_wp_error( $saved ) ) {
			return $saved;
		}
		if (
			! $saved
			|| (int) ( $saved['id'] ?? 0 ) < 1
			|| (int) ( $saved['item_id'] ?? 0 ) !== (int) $item_id
			|| ( $saved['language_code'] ?? 'und' ) !== free_library_normalize_language_code( $language_code, 'und' )
			|| (int) ( $saved['content_revision'] ?? 0 ) !== $revision
		) {
			return $this->localization_save_failed();
		}
		return $saved;
	}

	/**
	 * Require idle native state without taking ownership of caller SQL.
	 *
	 * @return bool Whether the exact operation connection is known to be idle.
	 */
	private function database_is_idle(): bool {
		global $wpdb;
		return false === Free_Library_Transaction_State::is_active( $wpdb );
	}

	/**
	 * Report an unacknowledged save without claiming rollback or retry safety.
	 *
	 * @return WP_Error Generic save failure without private database details.
	 */
	private function localization_save_failed() {
		return new WP_Error( 'localization_save_failed', __( 'Could not save the localization.', 'free-library' ), array( 'status' => 500 ) );
	}

	/**
	 * Mark existing localizations stale when their source item changes.
	 *
	 * Equal hashes need no readiness probe or write. Changed hashes require
	 * existing migration readiness and a checked native database write result.
	 * The item's own stored English hash is kept in the same caller-owned
	 * transaction, so a queue row never has to analyse a source. This method
	 * owns no transaction, schema, cache, or provider work.
	 *
	 * @param int    $item_id         Source item identifier.
	 * @param string $old_source_hash Source hash before the item write.
	 * @param string $new_source_hash Source hash after the item write.
	 * @return int|WP_Error Number of rows changed, or a bounded failure.
	 */
	public function mark_item_localizations_stale( $item_id, $old_source_hash, $new_source_hash ) {
		if ( $old_source_hash === $new_source_hash ) {
			return 0;
		}

		global $wpdb;
		$wpdb->last_error = '';
		try {
			$ready = free_library_localization_migration_ready();
		} catch ( Throwable $error ) {
			return new WP_Error( 'localization_stale_write_failed', __( 'The localization stale state could not be updated.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return new WP_Error( 'localization_stale_write_failed', __( 'The localization stale state could not be updated.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( ! $ready ) {
			return $this->migration_required_error();
		}

		$wpdb->last_error = '';
		try {
			$table   = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
			$present = $this->table_exists( $table );
			if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
				return new WP_Error( 'localization_stale_write_failed', __( 'The localization stale state could not be updated.', 'free-library' ), array( 'status' => 500 ) );
			}
			if ( ! $present ) {
				return $this->migration_required_error();
			}
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required localization invalidation is a checked write; the caller owns cache invalidation after its successful item save.
			$updated = $wpdb->query(
				$wpdb->prepare(
					'UPDATE %i SET is_stale = 1, date_modified = %s WHERE item_id = %d AND source_hash != %s',
					$table,
					current_time( 'mysql' ),
					(int) $item_id,
					$new_source_hash
				)
			);
			// Check the invalidation before the next query clears its diagnostic.
			if ( ! is_int( $updated ) || $updated < 0 || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
				return new WP_Error( 'localization_stale_write_failed', __( 'The localization stale state could not be updated.', 'free-library' ), array( 'status' => 500 ) );
			}
			// The item's own store of the English hash is what the review queue
			// filters on, so it moves with the text in the same transaction.
			$stored = $this->store_item_source_hash( (int) $item_id, (string) $new_source_hash );
		} catch ( Throwable $error ) {
			return new WP_Error( 'localization_stale_write_failed', __( 'The localization stale state could not be updated.', 'free-library' ), array( 'status' => 500 ) );
		}
		if ( is_wp_error( $stored ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return new WP_Error( 'localization_stale_write_failed', __( 'The localization stale state could not be updated.', 'free-library' ), array( 'status' => 500 ) );
		}
		return $updated;
	}

	/**
	 * Keep one item's stored English hash equal to the text it describes.
	 *
	 * The caller has already written the item row and owns its transaction;
	 * this method only brings the stored hash to the caller's view of that row.
	 * It never invents a hash from a partial row.
	 *
	 * @param array<string,mixed> $item Item as stored: id, language_code, title and description.
	 * @return true|WP_Error Whether the stored hash now describes the item.
	 */
	public function write_item_source_hash( array $item ) {
		if ( ! $this->schema_ready() ) {
			// Creating an item must never wait on this migration: the column
			// does not exist yet, so there is nothing to write and the
			// backfill fills it once the migration runs.
			return true;
		}
		$item_id = (int) ( $item['id'] ?? 0 );
		if ( $item_id < 1 ) {
			return new WP_Error( 'localization_source_hash_invalid', __( 'The item source hash needs an existing item.', 'free-library' ), array( 'status' => 500 ) );
		}
		return $this->store_item_source_hash( $item_id, $this->get_source_hash( $item ) );
	}

	/**
	 * Write one item's stored English hash when it differs.
	 *
	 * @param int    $item_id Item identifier.
	 * @param string $hash    Hash of the item as stored.
	 * @return true|WP_Error Whether the column was checked and written.
	 */
	private function store_item_source_hash( int $item_id, string $hash ) {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'items' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required stored-record write in the caller's item transaction; a row already holding the hash is left alone.
		$updated = $wpdb->query(
			$wpdb->prepare(
				'UPDATE %i SET localization_source_hash = %s WHERE id = %d AND (localization_source_hash IS NULL OR localization_source_hash != %s)',
				$table,
				$hash,
				$item_id,
				$hash
			)
		);
		if ( ! is_int( $updated ) || $updated < 0 || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return new WP_Error( 'localization_source_hash_failed', __( 'The item source hash could not be stored.', 'free-library' ), array( 'status' => 500 ) );
		}
		return true;
	}

	/**
	 * Decorate one item with localized text and media-track metadata.
	 *
	 * @param array<string,mixed> $data               Item data to decorate.
	 * @param string              $requested_language Requested locale.
	 * @param bool                $include_drafts     Whether working localization data is allowed.
	 * @return array<string,mixed>|WP_Error Decorated item or an unavailable-read error.
	 */
	public function decorate_item( array $data, $requested_language = '', $include_drafts = false ) {
		$batch = $this->prepare_decoration_batch( array( (int) ( $data['id'] ?? 0 ) ), $requested_language, $include_drafts );
		return is_wp_error( $batch ) ? $batch : $batch['decorate']( $data );
	}

	/**
	 * Prepare request-local localization rows and canonical source hashes.
	 *
	 * @param array<mixed> $item_ids Item identifiers, using the single-item integer conversion.
	 * @param string       $requested_language Requested locale.
	 * @param bool         $include_drafts Whether working localization data is allowed.
	 * @param bool|null    $variant_enabled Observed operation state, or null for a fresh variant observation.
	 * @return array{decorate:Closure,variant_enabled:bool}|WP_Error Prepared callback or unavailable read.
	 */
	public function prepare_decoration_batch( array $item_ids, $requested_language = '', $include_drafts = false, ?bool $variant_enabled = null ) {
		global $wpdb;
		$database = $wpdb;
		try {
			$prefix               = is_object( $database ) ? ( $database->prefix ?? null ) : null;
			$localization_enabled = $include_drafts ? true : $this->decoration_boolean( free_library_localization_feature_enabled() );
			if ( null === $localization_enabled || ( is_object( $database ) && ! $this->decoration_origin_is_current( $database, $prefix ) ) ) {
				return $this->read_unavailable();
			}
			if ( ( $GLOBALS['wpdb'] ?? null ) !== $database || ( is_object( $database ) && ( $database->prefix ?? null ) !== $prefix ) ) {
				return $this->read_unavailable();
			}
			$variant_enabled = $include_drafts ? true : ( $variant_enabled ?? $this->decoration_boolean( free_library_variant_player_feature_enabled() ) );
			if ( null === $variant_enabled || ( $GLOBALS['wpdb'] ?? null ) !== $database || ( is_object( $database ) && ! $this->decoration_origin_is_current( $database, $prefix ) ) ) {
				return $this->read_unavailable();
			}
			if ( ! $localization_enabled && ! $variant_enabled ) {
				return array(
					'decorate'        => static function ( array $data ): array {
						return $data;
					},
					'variant_enabled' => false,
				);
			}
			if ( ! $this->decoration_origin_is_current( $database, $prefix ) ) {
				return $this->read_unavailable();
			}
			$item_ids      = array_values( array_unique( array_map( 'intval', $item_ids ) ) );
			$prepared_ids  = array_fill_keys( $item_ids, true );
			$localizations = $localization_enabled ? $this->read_localization_batch( $item_ids, $include_drafts, $database, $prefix ) : array();
			if ( is_wp_error( $localizations ) ) {
				return $localizations;
			}
			$hashes = $this->read_source_hash_batch( $item_ids, $database, $prefix );
			if ( is_wp_error( $hashes ) ) {
				return $hashes;
			}
			return array(
				'decorate'        => function ( array $data ) use ( $database, $prefix, $prepared_ids, $localizations, $hashes, $requested_language, $include_drafts, $variant_enabled ): array|WP_Error {
					try {
						$item_id = (int) ( $data['id'] ?? 0 );
						if ( ! $this->decoration_origin_is_current( $database, $prefix ) || ! isset( $prepared_ids[ $item_id ] ) ) {
							return $this->read_unavailable();
						}
						return $this->decorate_prepared_item( $data, $requested_language, $include_drafts, $variant_enabled, $localizations[ $item_id ] ?? array(), $hashes[ $item_id ] ?? null );
					} catch ( Throwable $error ) {
						return $this->read_unavailable();
					}
				},
				'variant_enabled' => $variant_enabled,
			);
		} catch ( Throwable $error ) {
			return $this->read_unavailable();
		}
	}

	/**
	 * Require the captured connection, prefix and exact healthy diagnostic.
	 *
	 * @param mixed $database Captured connection.
	 * @param mixed $prefix Captured prefix.
	 * @phpstan-impure
	 * @return bool Whether another read or callback may proceed.
	 */
	private function decoration_origin_is_current( $database, $prefix ): bool {
		return is_object( $database ) && is_string( $prefix )
			&& ( $GLOBALS['wpdb'] ?? null ) === $database
			&& $database->prefix === $prefix
			&& $this->database_diagnostic_is_clear( $database );
	}

	/**
	 * Validate a native integer binding without accepting lossy coercion.
	 *
	 * @param mixed $value Native binding.
	 * @return bool Whether the binding is an integer or integer string.
	 */
	private function decoration_binding_is_integer( $value ): bool {
		return is_int( $value ) || ( is_string( $value ) && (string) (int) $value === $value );
	}

	/**
	 * Admit a native feature flag without coercing malformed helper results.
	 *
	 * @param mixed $value Observed feature flag.
	 * @return bool|null Exact boolean, or a malformed result.
	 */
	private function decoration_boolean( $value ): ?bool {
		return is_bool( $value ) ? $value : null;
	}

	/**
	 * Admit raw native rows only when their integer identity binds to the chunk.
	 *
	 * @param mixed          $row Native row.
	 * @param string         $binding Item identity column.
	 * @param array<int,int> $chunk Requested identifiers.
	 * @return bool Whether the native shape and bindings are usable.
	 */
	private function decoration_row_is_bound( $row, $binding, array $chunk ): bool {
		return is_array( $row )
			&& $this->decoration_binding_is_integer( $row['id'] ?? null )
			&& $this->decoration_binding_is_integer( $row[ $binding ] ?? null )
			&& in_array( (int) $row[ $binding ], $chunk, true );
	}

	/**
	 * Read and format all requested localization rows in bounded chunks.
	 *
	 * @param array<int,int> $item_ids Requested identifiers.
	 * @param bool           $include_drafts Whether to retain working rows.
	 * @param wpdb           $wpdb Captured connection.
	 * @param string         $prefix Captured prefix.
	 * @return array<int,list<array<string,mixed>>>|WP_Error Grouped rows or unavailable read.
	 */
	private function read_localization_batch( array $item_ids, $include_drafts, $wpdb, $prefix ) {
		$grouped = array();
		if ( ! $this->decoration_origin_is_current( $wpdb, $prefix ) ) {
			return $this->read_unavailable();
		}
		if ( ! $item_ids ) {
			return $grouped;
		}
		$table = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		$query = $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) );
		if ( ! $this->decoration_origin_is_current( $wpdb, $prefix ) ) {
			return $this->read_unavailable();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Request-local optional-table observation uses the prepared query above.
		$present = $wpdb->get_var( $query );
		if ( ! $this->decoration_origin_is_current( $wpdb, $prefix ) ) {
			return $this->read_unavailable();
		}
		if ( $present !== $table ) {
			return $grouped;
		}
		$seen = array();
		foreach ( array_chunk( $item_ids, 100 ) as $chunk ) {
			if ( ! $this->decoration_origin_is_current( $wpdb, $prefix ) ) {
				return $this->read_unavailable();
			}
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only generated typed ID placeholders are interpolated; the table and every ID are prepared.
			$query = $include_drafts ? "SELECT * FROM %i WHERE item_id IN ({$placeholders}) ORDER BY item_id ASC, language_code ASC" : "SELECT * FROM %i WHERE item_id IN ({$placeholders}) AND published_revision > 0 ORDER BY item_id ASC, language_code ASC";
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Both query branches above contain only generated typed placeholders and fixed SQL.
			$query = $wpdb->prepare( $query, array_merge( array( $table ), $chunk ) );
			if ( ! $this->decoration_origin_is_current( $wpdb, $prefix ) ) {
				return $this->read_unavailable();
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared request-local metadata snapshot; no durable cache or repair.
			$rows = $wpdb->get_results( $query, ARRAY_A );
			if ( ! $this->decoration_origin_is_current( $wpdb, $prefix ) || ! is_array( $rows ) ) {
				return $this->read_unavailable();
			}
			foreach ( $rows as $row ) {
				if ( ! $this->decoration_row_is_bound( $row, 'item_id', $chunk ) || isset( $seen[ (int) $row['id'] ] ) ) {
					return $this->read_unavailable();
				}
				$seen[ (int) $row['id'] ]           = true;
				$grouped[ (int) $row['item_id'] ][] = $include_drafts ? $this->format_localization( $row ) : $this->format_public_localization( $row );
			}
		}
		return $grouped;
	}

	/**
	 * Hash canonical rows eagerly without retaining their raw buffers.
	 *
	 * @param array<int,int> $item_ids Requested identifiers.
	 * @param wpdb           $wpdb Captured connection.
	 * @param string         $prefix Captured prefix.
	 * @return array<int,string>|WP_Error Canonical hashes or unavailable read.
	 */
	private function read_source_hash_batch( array $item_ids, $wpdb, $prefix ) {
		$hashes = array();
		foreach ( array_chunk( $item_ids, 100 ) as $chunk ) {
			if ( ! $this->decoration_origin_is_current( $wpdb, $prefix ) ) {
				return $this->read_unavailable();
			}
			$table        = Free_Library_Database::instance()->get_table_name( 'items' );
			$placeholders = implode( ', ', array_fill( 0, count( $chunk ), '%d' ) );
			$query        = $wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Only generated typed placeholders are interpolated; identifiers and IDs remain prepared.
				"SELECT id, language_code, title, description FROM %i WHERE id IN ({$placeholders}) ORDER BY id ASC",
				array_merge( array( $table ), $chunk )
			);
			if ( ! $this->decoration_origin_is_current( $wpdb, $prefix ) ) {
				return $this->read_unavailable();
			}
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Prepared request-local canonical source read; only hashes survive preparation.
			$rows = $wpdb->get_results( $query, ARRAY_A );
			if ( ! $this->decoration_origin_is_current( $wpdb, $prefix ) || ! is_array( $rows ) ) {
				return $this->read_unavailable();
			}
			foreach ( $rows as $row ) {
				if ( ! $this->decoration_row_is_bound( $row, 'id', $chunk ) || isset( $hashes[ (int) $row['id'] ] ) ) {
					return $this->read_unavailable();
				}
				$hashes[ (int) $row['id'] ] = $this->get_source_hash( $row );
			}
		}
		return $hashes;
	}

	/**
	 * Apply the unchanged decoration rules to prepared read-only metadata.
	 *
	 * @param array<string,mixed>       $data Caller-shaped item.
	 * @param string                    $requested_language Requested locale.
	 * @param bool                      $include_drafts Whether working rows are allowed.
	 * @param bool                      $variant_enabled Whether media variants are enabled.
	 * @param list<array<string,mixed>> $localizations Prepared localization rows.
	 * @param string|null               $source_hash Prepared canonical hash, absent for a missing source row.
	 * @return array<string,mixed> Decorated item.
	 */
	private function decorate_prepared_item( array $data, $requested_language, $include_drafts, $variant_enabled, array $localizations, $source_hash ) {
		$source_language   = free_library_normalize_language_code( $data['language_code'] ?? '', 'und' );
		$requested         = free_library_normalize_language_code( $requested_language, $source_language );
		$selected          = null;
		$locale_candidates = array( $requested );
		if ( false !== strpos( $requested, '-' ) ) {
			$locale_candidates[] = strtolower( strtok( $requested, '-' ) );
		}
		foreach ( $locale_candidates as $candidate ) {
			foreach ( $localizations as $localization ) {
				if ( $localization['language_code'] === $candidate && ( $include_drafts || (int) $localization['published_revision'] > 0 ) ) {
					$selected = $localization;
					break 2;
				}
			}
		}

		$resolved = $source_language;
		if ( $selected ) {
			$resolved            = $selected['language_code'];
			$data['title']       = $include_drafts ? $selected['title'] : $selected['published_title'];
			$data['description'] = $include_drafts ? $selected['description'] : $selected['published_description'];
		}

		$data['source_language']    = $source_language;
		$data['requested_language'] = $requested;
		$data['resolved_language']  = $resolved;
		$data['fallback_used']      = $requested !== $resolved;

		$data['source_hash'] = $source_hash ?? $this->get_source_hash( $data );

		$data['content_revision']    = (int) ( $data['content_revision'] ?? 1 );
		$data['localizations']       = $include_drafts ? $localizations : array();
		$data['edit_status']         = $selected ? $selected['workflow_status'] : null;
		$data['media_tracks']        = $variant_enabled ? $this->build_media_tracks( $data['versions'] ?? array(), $include_drafts ) : array();
		$data['available_languages'] = $this->build_available_languages( $source_language, $localizations, $data['media_tracks'] );
		return $data;
	}

	/**
	 * Group eligible item versions into locale-specific media tracks.
	 *
	 * @param array<array-key,array<string,mixed>> $versions       Candidate item versions.
	 * @param bool                                 $include_unready Whether to include unready versions.
	 * @return list<array<string,mixed>> Grouped media tracks.
	 */
	public function build_media_tracks( array $versions, $include_unready = false ) {
		$groups = array();
		foreach ( $versions as $version ) {
			// Historical versions remain in the input but are not current playback.
			if ( ! empty( $version['superseded_by'] ) ) {
				continue;
			}
			$role = sanitize_key( $version['version_role'] ?? 'main' );
			if ( ! in_array( $role, array( 'main', 'dub', 'subtitle', 'transcript', 'translated_document' ), true ) ) {
				continue;
			}
			if ( ! $include_unready && 'ready' !== ( $version['readiness_status'] ?? 'ready' ) ) {
				continue;
			}
			// Reader tracks never offer a version withdrawn from readers;
			// editor reads (include_unready) keep it visible.
			if ( ! $include_unready && class_exists( 'Free_Library_Version_Withdrawal' ) && Free_Library_Version_Withdrawal::is_withdrawn( $version ) ) {
				continue;
			}
			if ( ! $include_unready && in_array( $role, array( 'main', 'dub' ), true ) && ! $this->is_playable_version( $version ) ) {
				continue;
			}
			$source_candidate = $this->valid_source_value( $version['source_value'] ?? '' ) ? $version['source_value'] : ( $version['url'] ?? '' );
			if ( ! $this->valid_source_value( $source_candidate ) ) {
				continue;
			}

			$language = free_library_normalize_language_code( $version['language_code'] ?? '', 'und' );
			$timeline = sanitize_key( $version['timeline_group'] ?? 'original' );
			if ( ! $timeline ) {
				$timeline = 'original';
			}
			$key = $role . '|' . $language . '|' . $timeline;
			if ( ! isset( $groups[ $key ] ) ) {
				$groups[ $key ] = array(
					'role'           => $role,
					'language'       => $language,
					'timeline_group' => $timeline,
					'status'         => $version['readiness_status'] ?? 'ready',
					'is_primary'     => ! empty( $version['is_primary'] ),
					'sources'        => array(),
				);
			}
			$groups[ $key ]['is_primary'] = $groups[ $key ]['is_primary'] || ! empty( $version['is_primary'] );
			$groups[ $key ]['sources'][]  = array(
				'version_id'          => (int) ( $version['id'] ?? 0 ),
				'source_type'         => $version['source_type'] ?? null,
				'source_value'        => $version['source_value'] ?? null,
				'url'                 => $version['url'] ?? null,
				'provider_managed'    => ! empty( $version['provider_managed'] ),
				'playback_compatible' => ! empty( $version['playback_compatible'] ),
			);
		}
		return array_values( $groups );
	}

	/**
	 * Check whether a version is eligible for audio or video playback.
	 *
	 * @param array<string,mixed> $version Candidate version data.
	 * @return bool Whether the version can be played.
	 */
	public function is_playable_version( array $version ) {
		if ( 'ready' !== ( $version['readiness_status'] ?? 'ready' ) ) {
			return false;
		}
		if ( 'youtube' === ( $version['source_type'] ?? '' ) ) {
			return $this->valid_source_value( $version['source_value'] ?? '' )
				|| $this->valid_source_value( $version['url'] ?? '' );
		}
		if ( ! in_array( $version['source_type'] ?? '', array( 'local_file', 'media_library_id', 'google_drive' ), true ) ) {
			return false;
		}
		if ( empty( $version['playback_compatible'] ) ) {
			return false;
		}
		$filename  = (string) ( $version['original_filename'] ?? '' );
		$file_type = strtolower( (string) ( $version['file_type'] ?? '' ) );
		return in_array( $file_type, array( 'mp4', 'video/mp4' ), true ) || (bool) preg_match( '/\.mp4$/i', $filename );
	}

	/**
	 * Check whether a source value is present and not a placeholder.
	 *
	 * @param mixed $value Candidate source value.
	 * @return bool Whether the source value is usable.
	 */
	public function valid_source_value( $value ) {
		if ( ! is_scalar( $value ) ) {
			return false;
		}
		$value = trim( (string) $value );
		return '' !== $value && ! in_array( strtolower( $value ), array( '0', 'null', 'undefined' ), true );
	}

	/**
	 * Build language coverage from the source, public text and eligible tracks.
	 *
	 * @param string                               $source_language Source language tag.
	 * @param array<array-key,array<string,mixed>> $localizations   Localization rows.
	 * @param array<array-key,array<string,mixed>> $tracks          Media tracks.
	 * @return list<array<string,mixed>> Available language coverage.
	 */
	private function build_available_languages( $source_language, array $localizations, array $tracks ) {
		$coverage      = array(
			$source_language => array(
				'language'       => $source_language,
				'delivery_level' => 'text',
				'text'           => true,
				'subtitles'      => false,
				'audio'          => false,
			),
		);
		$dub_languages = array();
		foreach ( $localizations as $localization ) {
			if ( (int) $localization['published_revision'] < 1 ) {
				continue;
			}
			$code                      = $localization['language_code'];
			$coverage[ $code ]         = $coverage[ $code ] ?? array(
				'language'       => $code,
				'delivery_level' => 'text',
				'text'           => false,
				'subtitles'      => false,
				'audio'          => false,
			);
			$coverage[ $code ]['text'] = true;
		}
		foreach ( $tracks as $track ) {
			$code = $track['language'];
			if ( 'und' === $code ) {
				continue;
			}
			$coverage[ $code ] = $coverage[ $code ] ?? array(
				'language'       => $code,
				'delivery_level' => 'text',
				'text'           => false,
				'subtitles'      => false,
				'audio'          => false,
			);
			if ( 'subtitle' === $track['role'] ) {
				$coverage[ $code ]['subtitles'] = true;
			}
			if ( in_array( $track['role'], array( 'main', 'dub' ), true ) ) {
				$coverage[ $code ]['audio'] = true;
			}
			if ( 'dub' === $track['role'] ) {
				$dub_languages[ $code ] = true;
			}
		}
		foreach ( $coverage as &$entry ) {
			$entry['delivery_level'] = isset( $dub_languages[ $entry['language'] ] )
				? 'dubbed'
				: ( $entry['subtitles'] ? 'subtitled' : 'text' );
		}
		unset( $entry );
		return array_values( $coverage );
	}

	/**
	 * Normalize identifiers and language in a working localization row.
	 *
	 * @param array<string,mixed> $row Raw localization row.
	 * @return array<string,mixed> Normalized localization row.
	 */
	private function format_localization( array $row ) {
		foreach ( array( 'id', 'item_id', 'content_revision', 'published_revision', 'published_version_id', 'translator_id', 'reviewer_id' ) as $field ) {
			$row[ $field ] = (int) ( $row[ $field ] ?? 0 );
		}
		$row['is_stale']      = ! empty( $row['is_stale'] );
		$row['language_code'] = free_library_normalize_language_code( $row['language_code'] ?? '', 'und' );
		$row['written_as']    = in_array( $row['working_written_as'] ?? null, array( 'person', 'model' ), true ) ? $row['working_written_as'] : null;
		$row['published_mode'] = in_array( $row['published_mode'] ?? null, array( 'review', 'model' ), true ) ? $row['published_mode'] : null;
		$row['handed_in']      = 'in_review' === ( $row['workflow_status'] ?? null ) ? $this->formatted_record( $row['handed_in'] ?? null, true ) : null;
		$row['returned']       = $this->formatted_record( $row['returned'] ?? null, false );
		return $row;
	}

	/**
	 * Decode one stored review record for the edit shape.
	 *
	 * The stored JSON is the review contract's own shape; `by` is a user id or
	 * null and `worker` belongs only to a hand-in.
	 *
	 * @param mixed $raw         Stored JSON text.
	 * @param bool  $with_worker Whether the record carries a worker label.
	 * @return array<string,mixed>|null Decoded record, or null when absent or malformed.
	 */
	private function formatted_record( $raw, bool $with_worker ): ?array {
		$decoded = $this->decoded_record( $raw );
		if ( null === $decoded ) {
			return null;
		}
		$by              = (int) ( $decoded['by'] ?? 0 );
		$record          = array( 'by' => $by > 0 ? $by : null );
		$record['via']   = 'person' === ( $decoded['via'] ?? null ) ? 'person' : 'agent';
		if ( $with_worker ) {
			$worker            = $decoded['worker'] ?? null;
			$record['worker']  = is_string( $worker ) && '' !== $worker ? $worker : null;
		}
		$record['at']   = (string) ( $decoded['at'] ?? '' );
		$record['note'] = (string) ( $decoded['note'] ?? '' );
		return $record;
	}

	/**
	 * Project an immutable published snapshot onto the public localization shape.
	 *
	 * @param array<string,mixed> $row Raw localization row.
	 * @return array<string,mixed> Public snapshot row.
	 */
	private function format_public_localization( array $row ) {
		$row = $this->format_localization( $row );
		// Public delivery keeps its established shape: the record of who
		// wrote the working copy, its fingerprints and which version is live
		// are editor-only. They are removed as columns as well as derived
		// fields, because rows are read with SELECT *.
		unset(
			$row['working_written_as'],
			$row['working_unit_hashes'],
			$row['published_mode'],
			$row['published_unit_hashes'],
			$row['published_version_id'],
			$row['handed_in'],
			$row['returned'],
			$row['written_as']
		);
		// The working row may already have returned to draft after a later
		// edit. Public reads must remain pinned to the immutable last-known-
		// good snapshot until explicit unpublish or a newer publication.
		$row['title']            = (string) ( $row['published_title'] ?? '' );
		$row['description']      = (string) ( $row['published_description'] ?? '' );
		$row['source_hash']      = (string) ( $row['published_source_hash'] ?? '' );
		$row['workflow_status']  = 'published';
		$row['content_revision'] = (int) $row['published_revision'];
		$row['is_stale']         = false;
		return $row;
	}

	/**
	 * Admit only the bundled adapter's exact gateway-backed publishing override.
	 *
	 * @param int $user_id Explicit principal identifier.
	 * @return bool Whether the principal has the finite override.
	 */
	private function can_manage_lms_projection( $user_id ) {
		if ( ! class_exists( 'Free_Library_LMS_Authoring_Adapter' ) ) {
			return false;
		}
		try {
			$decision = Free_Library_LMS_Authoring_Adapter::authorize_library_operation( 'lms_localization_publish', $user_id );
		} catch ( Throwable $error ) {
			return false;
		}
		$keys = array_keys( $decision );
		sort( $keys );
		return array( 'action', 'contract_version', 'decision', 'reason', 'source' ) === $keys
			&& 'allow' === ( $decision['decision'] ?? null )
			&& 'legacy_global_lms_authoring' === ( $decision['reason'] ?? null )
			&& 'lms_localization_publish' === ( $decision['action'] ?? null )
			&& 1 === ( $decision['contract_version'] ?? null )
			&& 'gateway' === ( $decision['source'] ?? null );
	}

	/**
	 * Refuse authoring when the item or localization is LMS-owned or ambiguous.
	 *
	 * LMS projections are authoritatively edited in the LMS. This guard is
	 * intentionally unconditional: manager capability permits reading the
	 * projection, but never turns the Library REST surface into a second
	 * authoring path. The internal projection service writes its rows directly.
	 *
	 * @param array<string,mixed> $item        Source item row.
	 * @param mixed               $localization Existing localization row, if any.
	 * @return bool|WP_Error Whether Library authoring is allowed.
	 */
	private function assert_library_managed_localization( array $item, $localization = null ) {
		$localization = is_array( $localization ) ? $localization : array();
		$projection   = Free_Library_LMS_Projection_Classifier::classify( $item );
		if (
			in_array( $projection['kind'], array( 'owned', 'ambiguous' ), true )
			|| 'lms' === ( $localization['managed_by'] ?? '' )
		) {
			return new WP_Error( 'localization_managed_by_lms', __( 'This course-family localization is read-only in the Library. Edit it in the LMS.', 'free-library' ), array( 'status' => 409 ) );
		}
		return true;
	}

	/**
	 * Decide whether a write's text is a person's, exactly as a save does.
	 *
	 * Only a browser REST session is a person's; the MCP bridge, an
	 * application password and a run are always a model's, whatever session
	 * happens to be attached.
	 *
	 * @param string|null $channel Server-side write channel, or null for the scoped one.
	 * @return bool Whether the request is a person's browser session.
	 */
	private function request_is_person_write( ?string $channel = null ): bool {
		$channel = null === $channel ? ( self::$write_channel ?? 'rest' ) : $channel;
		return 'rest' === $channel && $this->request_is_person();
	}

	/**
	 * Decide whether the current REST request is a person's browser session.
	 *
	 * The shared review helper owns the rule. A copy the host already loaded is
	 * used when it loaded first; otherwise the pinned Library copy is loaded now.
	 * An absent or older copy answers false, so the write stays a model's.
	 *
	 * @return bool Whether a person is driving the request.
	 */
	private function request_is_person(): bool {
		if ( ! class_exists( 'IARF_Translation_Review_V1', false ) ) {
			require_once dirname( __DIR__ ) . '/review-v1/class-translation-review-v1.php';
		}
		if ( ! class_exists( 'IARF_Translation_Review_V1', false ) ) {
			return false;
		}
		// A host may preload an older copy without this method.
		// @phpstan-ignore-next-line function.alreadyNarrowedType
		if ( ! method_exists( 'IARF_Translation_Review_V1', 'is_person_request' ) ) {
			return false;
		}
		return true === IARF_Translation_Review_V1::is_person_request();
	}

	/**
	 * Build the hand-in and send-back record changes of one transition.
	 *
	 * Entering review records who handed the text in and clears an earlier
	 * send-back; leaving review clears the hand-in. A publication always
	 * clears a send-back, because the text now waits on the live version.
	 *
	 * @param array<string,mixed> $current       Current working localization row.
	 * @param string              $target_status Requested workflow state.
	 * @param array<string,mixed> $hand_in       Explicit hand-in facts, or an empty array.
	 * @param string|null         $return_note   Send-back note, or null when this is not one.
	 * @return array<string,mixed>|WP_Error Record column changes or a bounded refusal.
	 */
	private function transition_records( array $current, $target_status, array $hand_in, ?string $return_note ) {
		$changes = array();
		$now     = $this->contract_now();
		if ( 'in_review' === $target_status ) {
			$handed = $this->handed_in_record( $hand_in, $now );
			if ( is_wp_error( $handed ) ) {
				return $handed;
			}
			$changes['handed_in'] = $handed;
			$changes['returned']  = null;
		} elseif ( 'in_review' === (string) ( $current['workflow_status'] ?? '' ) ) {
			$changes['handed_in'] = null;
		}
		if ( 'published' === $target_status ) {
			$changes['returned'] = null;
		}
		if ( null === $return_note ) {
			return $changes;
		}
		$note   = sanitize_textarea_field( $return_note );
		$length = mb_strlen( $note, 'UTF-8' );
		if ( $length < 1 || $length > 2000 ) {
			return new WP_Error( 'review_invalid_request', __( 'A send-back note must be 1 to 2000 characters.', 'free-library' ), array( 'status' => 400, 'fields' => array( 'note' ) ) );
		}
		$actor  = get_current_user_id();
		$handed = $this->decoded_record( $current['handed_in'] ?? null );
		if ( $actor > 0 && is_array( $handed ) && (int) ( $handed['by'] ?? 0 ) === $actor ) {
			return new WP_Error( 'review_forbidden', __( 'The person who handed a translation in cannot send it back.', 'free-library' ), array( 'status' => 403 ) );
		}
		$returned = $this->encode_record(
			array(
				'by'   => $actor > 0 ? $actor : null,
				'via'  => $this->request_is_person() ? 'person' : 'agent',
				'at'   => $now,
				'note' => $note,
			)
		);
		if ( is_wp_error( $returned ) ) {
			return $returned;
		}
		$changes['returned'] = $returned;
		return $changes;
	}

	/**
	 * Build one hand-in record, derived or as the run layer stated it.
	 *
	 * @param array<string,mixed> $hand_in Explicit facts, or an empty array.
	 * @param string              $now     Contract time.
	 * @return string|WP_Error Encoded record or a bounded failure.
	 */
	private function handed_in_record( array $hand_in, string $now ) {
		if ( array() !== $hand_in ) {
			$by     = isset( $hand_in['by'] ) && (int) $hand_in['by'] > 0 ? (int) $hand_in['by'] : null;
			$via    = 'person' === ( $hand_in['via'] ?? null ) ? 'person' : 'agent';
			$worker = isset( $hand_in['worker'] ) && is_string( $hand_in['worker'] ) && '' !== trim( $hand_in['worker'] ) ? trim( $hand_in['worker'] ) : null;
		} else {
			$actor  = get_current_user_id();
			$by     = $actor > 0 ? $actor : null;
			$via    = $this->request_is_person() ? 'person' : 'agent';
			$worker = null;
		}
		$note = isset( $hand_in['note'] ) && is_string( $hand_in['note'] ) ? sanitize_textarea_field( $hand_in['note'] ) : '';
		if ( function_exists( 'mb_strlen' ) && function_exists( 'mb_substr' ) ) {
			$note = mb_strlen( $note, 'UTF-8' ) > 2000 ? mb_substr( $note, 0, 2000, 'UTF-8' ) : $note;
		}
		return $this->encode_record(
			array(
				'by'     => $by,
				'via'    => $via,
				'worker' => $worker,
				'at'     => $now,
				'note'   => $note,
			)
		);
	}

	/**
	 * Encode one review-contract record for a longtext column.
	 *
	 * @param array<string,mixed> $record Record.
	 * @return string|WP_Error Encoded record or a bounded failure.
	 */
	private function encode_record( array $record ) {
		$encoded = wp_json_encode( $record, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES );
		if ( ! is_string( $encoded ) ) {
			return $this->localization_save_failed();
		}
		return $encoded;
	}

	/**
	 * Decode one stored review-contract record.
	 *
	 * @param mixed $raw Stored JSON text.
	 * @return array<string,mixed>|null Decoded record, or null when absent or malformed.
	 */
	private function decoded_record( $raw ): ?array {
		if ( is_array( $raw ) ) {
			return $raw;
		}
		if ( ! is_string( $raw ) || '' === $raw ) {
			return null;
		}
		$decoded = json_decode( $raw, true );
		return is_array( $decoded ) ? $decoded : null;
	}

	/**
	 * Return the current time in the review contract's UTC shape.
	 *
	 * @return string Contract time.
	 */
	private function contract_now(): string {
		return gmdate( 'Y-m-d\TH:i:s\Z' );
	}

	/**
	 * Build the version row for a publication.
	 *
	 * @param array<string,mixed> $current      Current working localization row.
	 * @param string              $now          Publication time.
	 * @param string|null         $mode         Explicit mode, or null to decide it.
	 * @param int|null            $published_by Explicit publisher, or null for the current user.
	 * @param string              $worker       Worker label recorded with the version.
	 * @return array<string,mixed> Version row.
	 */
	private function publication_version( array $current, $now, ?string $mode = null, ?int $published_by = null, string $worker = '' ): array {
		$request_person = $this->request_is_person();
		$text_is_person = 'person' === ( $current['working_written_as'] ?? null );
		$mode           = null !== $mode ? $mode : ( ( $text_is_person || $request_person ) ? 'review' : 'model' );
		$publisher      = null !== $published_by && $published_by > 0 ? $published_by : get_current_user_id();
		$translator     = (int) ( $current['translator_id'] ?? 0 );
		return array(
			'item_id'       => (int) ( $current['item_id'] ?? 0 ),
			'language_code' => (string) ( $current['language_code'] ?? '' ),
			'title'         => (string) ( $current['title'] ?? '' ),
			'description'   => (string) ( $current['description'] ?? '' ),
			'unit_hashes'   => is_string( $current['working_unit_hashes'] ?? null ) ? $current['working_unit_hashes'] : null,
			'source_hash'   => (string) ( $current['source_hash'] ?? '' ),
			'mode'          => $mode,
			'written_by'    => ( 'review' === $mode && $text_is_person && $translator > 0 ) ? $translator : null,
			'accepted_by'   => 'review' === $mode && $publisher > 0 ? $publisher : null,
			'accepted_at'   => 'review' === $mode ? $now : null,
			'accepted_via'  => 'review' === $mode ? ( $request_person ? 'person' : 'agent' ) : null,
			'published_by'  => $publisher > 0 ? $publisher : null,
			'published_at'  => $now,
			'replaced_at'   => null,
			'machine_check' => null,
			'worker'        => '' !== $worker ? $worker : null,
		);
	}

	/**
	 * Close the live version of one localization.
	 *
	 * @param array<string,mixed> $current Current working localization row.
	 * @param string              $now     Closing time.
	 * @return true|WP_Error Whether the live version was closed or none was.
	 */
	private function close_live_version( array $current, $now ) {
		global $wpdb;
		$version_id = (int) ( $current['published_version_id'] ?? 0 );
		if ( $version_id < 1 ) {
			return true;
		}
		$table   = Free_Library_Database::instance()->get_table_name( 'item_localization_versions' );
		$updated = $wpdb->update(
			$table,
			array( 'replaced_at' => $now ),
			array( 'id' => $version_id )
		);
		if ( 1 !== $updated || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return $this->localization_save_failed();
		}
		return true;
	}

	/**
	 * Insert one publication version and return its identifier.
	 *
	 * @param array<string,mixed> $version Version row.
	 * @return int|WP_Error New version id or a bounded failure.
	 */
	private function insert_publication_version( array $version ) {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'item_localization_versions' );
		if ( 1 !== $wpdb->insert( $table, $version ) ) {
			return $this->localization_save_failed();
		}
		$version_id = (int) $wpdb->insert_id;
		if ( $version_id < 1 || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return $this->localization_save_failed();
		}
		return $version_id;
	}

	/**
	 * Begin an owned write transaction on the current connection.
	 *
	 * @return bool Whether the transaction started.
	 */
	private function begin_owned_write(): bool {
		global $wpdb;
		return false !== $wpdb->query( 'START TRANSACTION' );
	}

	/**
	 * Lock an item and its localization row in the writers' shared order.
	 *
	 * Every localization write inside a transaction locks the item row first,
	 * then the localization row, then version rows. One order means a
	 * concurrent publish and unpublish wait for each other instead of each
	 * holding a row the other needs. The row's revision is checked again under
	 * the lock, so a write admitted on a stale read answers a conflict.
	 *
	 * @param int    $item_id       Item identifier.
	 * @param string $language_code Normalized localization language tag.
	 * @param int    $expected      Expected localization content revision.
	 * @return array{0:array<string,mixed>,1:array<string,mixed>}|WP_Error Locked item and localization rows, or a bounded failure.
	 */
	private function lock_localization_write( int $item_id, string $language_code, int $expected ) {
		global $wpdb;
		$items = Free_Library_Database::instance()->get_table_name( 'items' );
		$table = Free_Library_Database::instance()->get_table_name( 'item_localizations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; its identifier is a typed placeholder.
		$locked_item = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$items} WHERE id = %d FOR UPDATE", $item_id ), ARRAY_A );
		if ( ! is_array( $locked_item ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return $this->localization_save_failed();
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Plugin-owned table name; item ID and language are typed placeholders.
		$locked = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE item_id = %d AND language_code = %s FOR UPDATE", $item_id, $language_code ), ARRAY_A );
		if ( ! is_array( $locked ) || ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return $this->localization_save_failed();
		}
		if ( (int) ( $locked['content_revision'] ?? 0 ) !== $expected ) {
			return new WP_Error(
				'localization_revision_conflict',
				__( 'The localization was changed by another editor.', 'free-library' ),
				array(
					'status'            => 409,
					'expected_revision' => (int) $locked['content_revision'],
				)
			);
		}
		return array( $locked_item, $locked );
	}

	/**
	 * Commit the owned write transaction.
	 *
	 * @return bool Whether the commit was acknowledged.
	 */
	private function commit_owned_write(): bool {
		global $wpdb;
		return false !== $wpdb->query( 'COMMIT AND NO CHAIN NO RELEASE' );
	}

	/**
	 * Roll back the owned write transaction.
	 */
	private function rollback_owned_write(): void {
		global $wpdb;
		$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
	}

	/**
	 * Report the changed fields of the live text that are a person's passages.
	 *
	 * A passage is a person's when the live text equals the latest review
	 * version's text for that field and its English is unchanged since: the
	 * current fingerprint equals the version's, or the version stored none.
	 *
	 * @param array<string,mixed> $item          Current item row.
	 * @param array<string,mixed> $existing      Current localization row.
	 * @param list<string>        $changed_fields Fields the write would change.
	 * @return list<string>|WP_Error Person's passage fields, or an unavailable read.
	 */
	private function person_passage_changes( array $item, array $existing, array $changed_fields ) {
		if ( array() === $changed_fields ) {
			return array();
		}
		$version = $this->latest_person_version( (int) ( $existing['item_id'] ?? 0 ), (string) ( $existing['language_code'] ?? '' ) );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( null === $version ) {
			return array();
		}
		$version_hashes = $this->decoded_unit_hashes( $version['unit_hashes'] ?? null );
		$current_hashes = $this->unit_hashes( $item );
		$fields          = array();
		foreach ( $changed_fields as $field ) {
			if ( ! in_array( $field, array( 'title', 'description' ), true ) ) {
				continue;
			}
			$live = (string) ( $existing[ 'published_' . $field ] ?? '' );
			if ( $live !== (string) ( $version[ $field ] ?? '' ) ) {
				continue;
			}
			if ( isset( $version_hashes[ $field ] ) && ( ! isset( $current_hashes[ $field ] ) || ! hash_equals( (string) $version_hashes[ $field ], $current_hashes[ $field ] ) ) ) {
				continue;
			}
			$fields[] = $field;
		}
		return $fields;
	}

	/**
	 * Name the fields of one item that are a person's passages.
	 *
	 * For a person's working text, every field with a current or missing
	 * stored fingerprint is theirs. For the live text, a field is theirs when
	 * its text is the latest review version's text for that field and the
	 * English is unchanged since: the current fingerprint equals the version's,
	 * or the version stored none.
	 *
	 * @param array<string,mixed> $item         Current item row.
	 * @param array<string,mixed> $localization Current localization row.
	 * @return list<string>|WP_Error Person's passage fields or an unavailable read.
	 */
	public function person_passage_fields( array $item, array $localization, bool $live_only = false ) {
		$current = $this->unit_hashes( $item );
		if ( ! $live_only && 'person' === ( $localization['working_written_as'] ?? null ) ) {
			$stored = $this->decoded_unit_hashes( $localization['working_unit_hashes'] ?? null );
			$fields = array();
			foreach ( array( 'title', 'description' ) as $field ) {
				if ( '' === trim( (string) ( $localization[ $field ] ?? '' ) ) ) {
					continue;
				}
				if ( ! isset( $stored[ $field ] ) ) {
					$fields[] = $field;
					continue;
				}
				if ( isset( $current[ $field ] ) && hash_equals( (string) $stored[ $field ], (string) $current[ $field ] ) ) {
					$fields[] = $field;
				}
			}
			return $fields;
		}
		if ( (int) ( $localization['published_revision'] ?? 0 ) < 1 ) {
			return array();
		}
		$version = $this->latest_person_version( (int) ( $localization['item_id'] ?? 0 ), (string) ( $localization['language_code'] ?? '' ) );
		if ( is_wp_error( $version ) ) {
			return $version;
		}
		if ( null === $version ) {
			return array();
		}
		$version_hashes = $this->decoded_unit_hashes( $version['unit_hashes'] ?? null );
		$fields         = array();
		foreach ( array( 'title', 'description' ) as $field ) {
			$live = (string) ( $localization[ 'published_' . $field ] ?? '' );
			if ( '' === trim( $live ) || $live !== (string) ( $version[ $field ] ?? '' ) ) {
				continue;
			}
			if ( isset( $version_hashes[ $field ] ) && ( ! isset( $current[ $field ] ) || ! hash_equals( (string) $version_hashes[ $field ], (string) $current[ $field ] ) ) ) {
				continue;
			}
			$fields[] = $field;
		}
		return $fields;
	}

	/**
	 * Read the latest published version a person wrote, accepted or confirmed.
	 *
	 * @param int    $item_id       Item identifier.
	 * @param string $language_code Localization language tag.
	 * @return array<string,mixed>|WP_Error|null Latest person's version, absence or an unavailable read.
	 */
	private function latest_person_version( $item_id, $language_code ) {
		global $wpdb;
		$table = Free_Library_Database::instance()->get_table_name( 'item_localization_versions' );
		$row   = $wpdb->get_row(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The versions table identifier is fixed by Free_Library_Database; item ID and language remain typed placeholders.
				"SELECT * FROM {$table} WHERE item_id = %d AND language_code = %s AND (mode = %s OR written_by IS NOT NULL OR accepted_by IS NOT NULL) ORDER BY id DESC LIMIT 1",
				(int) $item_id,
				(string) $language_code,
				'review'
			),
			ARRAY_A
		);
		if ( ! $this->database_diagnostic_is_clear( $wpdb ) ) {
			return new WP_Error( 'localization_save_failed', __( 'Could not save the localization.', 'free-library' ), array( 'status' => 500 ) );
		}
		return is_array( $row ) ? $row : null;
	}

	/**
	 * Decode one stored field fingerprint map.
	 *
	 * @param mixed $raw Stored JSON text.
	 * @return array<string,string> Field => fingerprint.
	 */
	private function decoded_unit_hashes( $raw ): array {
		if ( ! is_string( $raw ) || '' === $raw ) {
			return array();
		}
		$decoded = json_decode( $raw, true );
		if ( ! is_array( $decoded ) ) {
			return array();
		}
		$hashes = array();
		foreach ( $decoded as $field => $fingerprint ) {
			if ( is_string( $field ) && is_string( $fingerprint ) ) {
				$hashes[ $field ] = $fingerprint;
			}
		}
		return $hashes;
	}

	/**
	 * Return the caller's own text for each sent field, without sanitising it.
	 *
	 * @param array<string,mixed> $data Request data.
	 * @return array<string,string|null> Field => typed text, null when absent.
	 */
	private function sent_field_texts( array $data ): array {
		$texts = array();
		foreach ( array( 'title', 'description' ) as $field ) {
			$texts[ $field ] = array_key_exists( $field, $data ) && is_string( $data[ $field ] ) ? $data[ $field ] : null;
		}
		return $texts;
	}

	/**
	 * Build the refusal that names a person's passages.
	 *
	 * The shape is the review contract's: each passage carries its key, the
	 * reason, the caller's text exactly as sent (null where it sent none) and
	 * where the current passage sits.
	 *
	 * @param list<string>        $fields Fields concerned.
	 * @param array<string,mixed> $texts  Caller text by field, null when none.
	 * @return WP_Error Person's-version refusal.
	 */
	private function person_version_present_error( array $fields, array $texts = array() ) {
		$passages = array();
		foreach ( $fields as $field ) {
			$passages[] = array(
				'key'    => $field,
				'reason' => 'person_passage',
				'text'   => is_string( $texts[ $field ] ?? null ) ? $texts[ $field ] : null,
				'placed' => $field,
			);
		}
		return new WP_Error(
			'review_person_version_present',
			__( 'A person wrote this translation. An editor must confirm replacing it.', 'free-library' ),
			array(
				'status'   => 409,
				'passages' => $passages,
			)
		);
	}

	/**
	 * Check the existing localization migration and table readiness gates.
	 *
	 * @return bool Whether the localization schema is ready.
	 */
	public function schema_ready() {
		return free_library_localization_migration_ready()
			&& $this->table_exists( Free_Library_Database::instance()->get_table_name( 'item_localizations' ) );
	}

	/**
	 * Create the established error for a missing localization migration.
	 *
	 * @return WP_Error Migration-required response.
	 */
	public function migration_required_error() {
		return new WP_Error( 'free_library_migration_required', __( 'The Library localization migration has not been applied.', 'free-library' ), array( 'status' => 503 ) );
	}

	/**
	 * Check whether the named database table currently exists.
	 *
	 * @param string $table Database table name.
	 * @return bool Whether the table exists.
	 */
	private function table_exists( $table ) {
		global $wpdb;
		return $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) === $table;
	}

	/**
	 * Observe the current native diagnostic on the operation's exact connection.
	 *
	 * @param wpdb $database Existing operation connection.
	 * @phpstan-impure
	 * @return bool Whether the current diagnostic is exactly the empty string.
	 */
	private function database_diagnostic_is_clear( $database ): bool {
		return '' === $database->last_error;
	}

	/**
	 * Classify one guarded write: only a clean zero-row result is a lost race.
	 *
	 * A false result or a non-empty diagnostic is a database error and must
	 * answer as a save failure; zero rows with a clear diagnostic means the
	 * row moved under the caller's revision.
	 *
	 * @param mixed $updated          Database update result.
	 * @param bool  $diagnostic_clear Whether the connection reported no error.
	 * @return string ok, conflict or failed.
	 */
	private function guarded_write_outcome( $updated, bool $diagnostic_clear ): string {
		if ( is_int( $updated ) && $updated > 0 ) {
			return 'ok';
		}
		return ( 0 === $updated && $diagnostic_clear ) ? 'conflict' : 'failed';
	}

	/**
	 * Return the redacted error shared by required catalogue reads.
	 *
	 * @return WP_Error Generic unavailable response without database details.
	 */
	private function read_unavailable() {
		return new WP_Error( 'catalogue_unavailable', __( 'The catalogue is temporarily unavailable.', 'free-library' ), array( 'status' => 503 ) );
	}
}
