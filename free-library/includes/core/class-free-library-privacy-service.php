<?php
/**
 * WordPress personal-data export and erasure integration.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Ratings', false ) ) {
	require_once dirname( __DIR__ ) . '/services/class-free-library-ratings.php';
}

/**
 * WordPress core personal-data export and erasure callbacks for Free Library.
 *
 * This service deliberately only participates in WordPress' privacy request
 * lifecycle.  It does not expose a REST surface, perform capability checks,
 * or discover optional integrations; WordPress owns those concerns for a
 * personal-data request.
 */
class Free_Library_Privacy_Service {
	const PAGE_SIZE               = 100;
	const PROGRESS_PAGE_SIZE      = 1;
	const ANNOTATION_PAGE_SIZE    = 1;
	const SHARED_ACCESS_PAGE_SIZE = 100;
	const MAX_SHORT_TEXT          = 191;

	/**
	 * Request-local workspace schema probes shared by every export page.
	 *
	 * @var array<string,array{tags_column:bool}|WP_Error>
	 */
	private static $workspace_schema_cache = array();

	/**
	 * Drop the request-local schema memo (tests and long-lived workers).
	 *
	 * @return void
	 */
	public static function reset_request_memo(): void {
		self::$workspace_schema_cache = array();
	}

	/**
	 * Register the narrowly scoped core privacy callbacks.
	 *
	 * @return void
	 */
	public static function register_hooks() {
		add_filter( 'wp_privacy_personal_data_exporters', array( __CLASS__, 'register_exporters' ) );
		add_filter( 'wp_privacy_personal_data_erasers', array( __CLASS__, 'register_erasers' ) );
		add_action( 'deleted_user', array( __CLASS__, 'delete_reading_rows_for_deleted_user' ), 10, 2 );
	}

	/**
	 * Delete every stored reader contents-depth preference and verify none remain.
	 *
	 * @return bool Whether no stored rows remain after deletion.
	 */
	public static function retire_reader_depth_meta(): bool {
		global $wpdb;
		$meta_key = '_free_library_reader_contents_depth';
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off retirement counts exact persisted rows without a cache.
		$before = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE meta_key = %s', $wpdb->usermeta, $meta_key ) );
		delete_metadata( 'user', 0, $meta_key, '', true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-off retirement verifies the deletion directly without a cache.
		$after = (int) $wpdb->get_var( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE meta_key = %s', $wpdb->usermeta, $meta_key ) );
		error_log( 'Free Library contents-depth retirement: ' . wp_json_encode( array( 'before' => $before, 'after' => $after ) ) );
		return 0 === $after;
	}

	/**
	 * Add Free Library's personal-data exporters to the core registry.
	 *
	 * @param mixed $exporters Existing core/plugin exporters.
	 * @return array<string,array<string,mixed>>
	 */
	public static function register_exporters( $exporters ) {
		$exporters                                     = is_array( $exporters ) ? $exporters : array();
		$exporters['free-library-profile']             = array(
			'exporter_friendly_name' => __( 'Free Library profile and bookmarks', 'free-library' ),
			'callback'               => array( __CLASS__, 'export_profile' ),
		);
		$exporters['free-library-reading-progress']    = array(
			'exporter_friendly_name' => __( 'Free Library reading progress', 'free-library' ),
			'callback'               => array( __CLASS__, 'export_progress' ),
		);
		$exporters['free-library-reading-annotations'] = array(
			'exporter_friendly_name' => __( 'Free Library reading annotations', 'free-library' ),
			'callback'               => array( __CLASS__, 'export_annotations' ),
		);
		$exporters['free-library-shared-access']       = array(
			'exporter_friendly_name' => __( 'Free Library shared access grants', 'free-library' ),
			'callback'               => array( __CLASS__, 'export_shared_access' ),
		);
		$exporters['free-library-comments']            = array(
			'exporter_friendly_name' => __( 'Free Library comments and reviews', 'free-library' ),
			'callback'               => array( __CLASS__, 'export_comments' ),
		);
		$exporters['free-library-translation-suggestions'] = array(
			'exporter_friendly_name' => __( 'Free Library translation suggestions', 'free-library' ),
			'callback'               => array( __CLASS__, 'export_translation_suggestions' ),
		);
		$exporters['free-library-share-notifications'] = array(
			'exporter_friendly_name' => __( 'Free Library share notifications', 'free-library' ),
			'callback'               => array( __CLASS__, 'export_share_notifications' ),
		);

		$exporters['free-library-reading-apps']        = array(
			'exporter_friendly_name' => __( 'Free Library connected reading apps', 'free-library' ),
			'callback'               => array( __CLASS__, 'export_reading_apps' ),
		);
		$exporters['free-library-reading-positions']   = array(
			'exporter_friendly_name' => __( 'Free Library reading positions from reading apps', 'free-library' ),
			'callback'               => array( __CLASS__, 'export_app_positions' ),
		);

		$exporters['free-library-share-links']         = array(
			'exporter_friendly_name' => __( 'Free Library share links', 'free-library' ),
			'callback'               => array( __CLASS__, 'export_share_links' ),
		);
		$exporters['free-library-invitations']         = array(
			'exporter_friendly_name' => __( 'Free Library invitations', 'free-library' ),
			'callback'               => array( __CLASS__, 'export_invitations' ),
		);

		$exporters['free-library-ratings']             = array(
			'exporter_friendly_name' => __( 'Free Library ratings', 'free-library' ),
			'callback'               => array( __CLASS__, 'export_ratings' ),
		);

		return $exporters;
	}

	/**
	 * Add Free Library's personal-data erasers to the core registry.
	 *
	 * @param mixed $erasers Existing core/plugin erasers.
	 * @return array<string,array<string,mixed>>
	 */
	public static function register_erasers( $erasers ) {
		$erasers                                     = is_array( $erasers ) ? $erasers : array();
		$erasers['free-library-profile']             = array(
			'eraser_friendly_name' => __( 'Free Library profile and bookmarks', 'free-library' ),
			'callback'             => array( __CLASS__, 'erase_profile' ),
		);
		$erasers['free-library-reading-progress']    = array(
			'eraser_friendly_name' => __( 'Free Library reading progress', 'free-library' ),
			'callback'             => array( __CLASS__, 'erase_progress' ),
		);
		$erasers['free-library-reading-annotations'] = array(
			'eraser_friendly_name' => __( 'Free Library reading annotations', 'free-library' ),
			'callback'             => array( __CLASS__, 'erase_annotations' ),
		);
		$erasers['free-library-shared-access']       = array(
			'eraser_friendly_name' => __( 'Free Library shared access grants', 'free-library' ),
			'callback'             => array( __CLASS__, 'erase_shared_access' ),
		);
		$erasers['free-library-comments']            = array(
			'eraser_friendly_name' => __( 'Free Library comments and reviews', 'free-library' ),
			'callback'             => array( __CLASS__, 'erase_comments' ),
		);
		$erasers['free-library-translation-suggestions'] = array(
			'eraser_friendly_name' => __( 'Free Library translation suggestions', 'free-library' ),
			'callback'             => array( __CLASS__, 'erase_translation_suggestions' ),
		);
		$erasers['free-library-share-notifications'] = array(
			'eraser_friendly_name' => __( 'Free Library share notifications', 'free-library' ),
			'callback'             => array( __CLASS__, 'erase_share_notifications' ),
		);

		$erasers['free-library-reading-apps']        = array(
			'eraser_friendly_name' => __( 'Free Library connected reading apps', 'free-library' ),
			'callback'             => array( __CLASS__, 'erase_reading_apps' ),
		);
		$erasers['free-library-reading-positions']   = array(
			'eraser_friendly_name' => __( 'Free Library reading positions from reading apps', 'free-library' ),
			'callback'             => array( __CLASS__, 'erase_app_positions' ),
		);

		$erasers['free-library-share-links']         = array(
			'eraser_friendly_name' => __( 'Free Library share links', 'free-library' ),
			'callback'             => array( __CLASS__, 'erase_share_links' ),
		);
		$erasers['free-library-invitations']         = array(
			'eraser_friendly_name' => __( 'Free Library invitations', 'free-library' ),
			'callback'             => array( __CLASS__, 'erase_invitations' ),
		);
		$erasers['free-library-ratings']             = array(
			'eraser_friendly_name' => __( 'Free Library ratings', 'free-library' ),
			'callback'             => array( __CLASS__, 'erase_ratings' ),
		);
		return $erasers;
	}

	/**
	 * Export what a person has rated for themselves, in one part.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function export_ratings( $email_address, $page ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}
		$ratings = 1 === $page_result ? Free_Library_Ratings::of( $user_id ) : array();
		if ( array() === $ratings ) {
			return self::empty_export();
		}
		$encoded = wp_json_encode( $ratings );
		if ( ! is_string( $encoded ) ) {
			return self::privacy_error();
		}
		$field = array(
			'name'  => __( 'Stars by item ID', 'free-library' ),
			'value' => $encoded,
		);
		return array(
			'data' => array( self::export_item( 'free-library-ratings', __( 'Free Library ratings', 'free-library' ), 'ratings', array( $field ) ) ),
			'done' => true,
		);
	}

	/**
	 * Take away what a person has rated.
	 *
	 * @param mixed $email_address Request email.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function erase_ratings( $email_address ) {
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_eraser();
		}
		$removed = Free_Library_Ratings::erase( $user_id );
		if ( null === $removed ) {
			return self::privacy_error();
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Export profile visibility and bookmark metadata.  This exporter is
	 * intentionally complete on page one and empty on every later page.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function export_profile( $email_address, $page ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		if ( 1 !== $page_result ) {
			return self::empty_export();
		}

		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_export();
		}

		$data = array();
		$meta = self::read_allowlisted_meta( $user_id, array( '_free_library_profile_visibility', '_free_library_bookmarks' ) );
		if ( is_wp_error( $meta ) ) {
			return $meta;
		}
		$visibility = $meta['_free_library_profile_visibility'];
		if ( $visibility['exists'] ) {
			if ( ! is_string( $visibility['value'] ) || ! in_array( $visibility['value'], array( 'public', 'private' ), true ) ) {
				return self::privacy_error();
			}
			$data[] = self::export_item(
				'free-library-profile',
				__( 'Free Library profile and bookmarks', 'free-library' ),
				'profile-visibility',
				array(
					array(
						'name'  => __( 'Profile visibility', 'free-library' ),
						'value' => $visibility['value'],
					),
				)
			);
		}

		$photo = class_exists( 'Free_Library_Account_Photo', false ) ? Free_Library_Account_Photo::url( $user_id ) : null;
		if ( null !== $photo ) {
			$data[] = self::export_item(
				'free-library-profile',
				__( 'Free Library profile and bookmarks', 'free-library' ),
				'profile-photo',
				array(
					array(
						'name'  => __( 'Picture', 'free-library' ),
						'value' => $photo,
					),
				)
			);
		}

		$bookmarks = $meta['_free_library_bookmarks'];
		if ( $bookmarks['exists'] ) {
			$bookmark_ids = self::normalize_bookmarks( $bookmarks['value'] );
			if ( is_wp_error( $bookmark_ids ) ) {
				return $bookmark_ids;
			}
			$encoded = wp_json_encode( $bookmark_ids );
			if ( ! is_string( $encoded ) ) {
				return self::privacy_error();
			}
			$data[] = self::export_item(
				'free-library-profile',
				__( 'Free Library profile and bookmarks', 'free-library' ),
				'bookmarks',
				array(
					array(
						'name'  => __( 'Bookmarked item IDs', 'free-library' ),
						'value' => $encoded,
					),
				)
			);
		}

		return array(
			'data' => $data,
			'done' => true,
		);
	}

	/**
	 * Export one bounded, id-ordered page of reading progress.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function export_progress( $email_address, $page ) {
		return self::export_workspace_rows( $email_address, $page, 'reading_progress' );
	}

	/**
	 * Export one bounded, id-ordered page of reading annotations.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function export_annotations( $email_address, $page ) {
		return self::export_workspace_rows( $email_address, $page, 'reading_annotations' );
	}

	/**
	 * Export the reading apps a person has connected, never their password hashes.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function export_reading_apps( $email_address, $page ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_export();
		}
		$table = self::owned_table( 'app_connections' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$rows = self::query_rows(
			"SELECT id, name, created_at, last_used_at FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d",
			array( $user_id, self::PAGE_SIZE, ( $page_result - 1 ) * self::PAGE_SIZE ),
			self::PAGE_SIZE
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$data = array();
		foreach ( $rows as $row ) {
			$name      = self::bounded_string( $row['name'] ?? null, null, false );
			$created   = self::bounded_string( $row['created_at'] ?? null, 32, false );
			$last_used = self::bounded_string( $row['last_used_at'] ?? null, 32, true );
			foreach ( array( $name, $created, $last_used ) as $value ) {
				if ( is_wp_error( $value ) ) {
					return $value;
				}
			}
			if ( ! self::valid_positive_id( $row['id'] ?? null ) ) {
				return self::privacy_error();
			}
			$data[] = self::export_item(
				'free-library-reading-apps',
				__( 'Free Library connected reading apps', 'free-library' ),
				'reading-app-' . (int) $row['id'],
				array(
					array(
						'name'  => __( 'Name', 'free-library' ),
						'value' => $name,
					),
					array(
						'name'  => __( 'Created at', 'free-library' ),
						'value' => $created,
					),
					array(
						'name'  => __( 'Last used at', 'free-library' ),
						'value' => $last_used,
					),
				)
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Remove a person's reading app passwords, which stop working at once.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function erase_reading_apps( $email_address, $page ) {
		return self::erase_workspace_rows( $email_address, $page, 'app_connections' );
	}

	/**
	 * Export the reading positions a person's apps have sent.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function export_app_positions( $email_address, $page ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_export();
		}
		$table = self::owned_table( 'app_positions' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$rows = self::query_rows(
			"SELECT id, document, progress, percentage, device, device_id, updated_at FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d",
			array( $user_id, self::PAGE_SIZE, ( $page_result - 1 ) * self::PAGE_SIZE ),
			self::PAGE_SIZE
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$data = array();
		foreach ( $rows as $row ) {
			if ( ! self::valid_positive_id( $row['id'] ?? null ) ) {
				return self::privacy_error();
			}
			$fields = array();
			foreach ( array(
				'document'   => __( 'Document fingerprint', 'free-library' ),
				'progress'   => _x( 'Place', 'reading position', 'free-library' ),
				'percentage' => __( 'Share read', 'free-library' ),
				'device'     => __( 'Device', 'free-library' ),
				'device_id'  => __( 'Device ID', 'free-library' ),
				'updated_at' => __( 'Updated at', 'free-library' ),
			) as $column => $label ) {
				$value = (string) ( $row[ $column ] ?? '' );
				if ( 'updated_at' === $column ) {
					$value = gmdate( 'Y-m-d H:i:s', (int) $value );
				}
				$fields[] = array(
					'name'  => $label,
					'value' => $value,
				);
			}
			$data[] = self::export_item(
				'free-library-reading-positions',
				__( 'Free Library reading positions from reading apps', 'free-library' ),
				'reading-position-' . (int) $row['id'],
				$fields
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Remove the reading positions a person's apps have sent.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function erase_app_positions( $email_address, $page ) {
		return self::erase_workspace_rows( $email_address, $page, 'app_positions' );
	}

	/**
	 * Export direct shared-access grants received by the privacy principal.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function export_shared_access( $email_address, $page ) {
		return self::export_shared_access_rows( $email_address, $page );
	}

	/**
	 * Export the comments and reviews authored by the privacy principal.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function export_comments( $email_address, $page ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_export();
		}
		$table = self::owned_table( 'comments' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$offset = ( $page_result - 1 ) * self::PAGE_SIZE;
		$rows   = self::query_rows(
			"SELECT id, item_id, content, type, rating, parent_id, status, date_created FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d",
			array( $user_id, self::PAGE_SIZE, $offset ),
			self::PAGE_SIZE
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$data = array();
		foreach ( $rows as $row ) {
			$content = self::bounded_string( $row['content'] ?? null, null, false );
			$type    = self::bounded_string( $row['type'] ?? null, self::MAX_SHORT_TEXT, false );
			$status  = self::bounded_string( $row['status'] ?? null, self::MAX_SHORT_TEXT, false );
			$created = self::bounded_string( $row['date_created'] ?? null, 32, true );
			if ( ! self::valid_positive_id( $row['id'] ?? null ) || ! self::valid_positive_id( $row['item_id'] ?? null ) || ! self::valid_nonnegative_id( $row['parent_id'] ?? null ) ) {
				return self::privacy_error();
			}
			$rating = $row['rating'] ?? null;
			if ( null !== $rating && ( ! is_scalar( $rating ) || ! is_numeric( $rating ) || (float) $rating < 0 || (float) $rating > 127 ) ) {
				return self::privacy_error();
			}
			foreach ( array( $content, $type, $status, $created ) as $value ) {
				if ( is_wp_error( $value ) ) {
					return $value;
				}
			}
			$data[] = self::export_item(
				'free-library-comments',
				__( 'Free Library comments and reviews', 'free-library' ),
				'comment-' . (int) $row['id'],
				array(
					array(
						'name'  => __( 'Item ID', 'free-library' ),
						'value' => (string) (int) $row['item_id'],
					),
					array(
						'name'  => __( 'Type', 'free-library' ),
						'value' => $type,
					),
					array(
						'name'  => __( 'Rating', 'free-library' ),
						'value' => null === $rating ? '' : (string) $rating,
					),
					array(
						'name'  => __( 'Content', 'free-library' ),
						'value' => $content,
					),
					array(
						'name'  => __( 'Thread parent ID', 'free-library' ),
						'value' => (string) (int) $row['parent_id'],
					),
					array(
						'name'  => __( 'Status', 'free-library' ),
						'value' => $status,
					),
					array(
						'name'  => __( 'Created at', 'free-library' ),
						'value' => $created,
					),
				)
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Export the translation suggestions authored by the privacy principal.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function export_translation_suggestions( $email_address, $page ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_export();
		}
		$table = self::owned_table( 'item_localization_suggestions' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$offset = ( $page_result - 1 ) * self::PAGE_SIZE;
		$rows   = self::query_rows(
			"SELECT id, item_id, kind, language_code, text, note, state, created_at FROM {$table} WHERE suggested_by = %d ORDER BY id ASC LIMIT %d OFFSET %d",
			array( $user_id, self::PAGE_SIZE, $offset ),
			self::PAGE_SIZE
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$data = array();
		foreach ( $rows as $row ) {
			if ( ! self::valid_positive_id( $row['id'] ?? null ) || ! self::valid_positive_id( $row['item_id'] ?? null ) ) {
				return self::privacy_error();
			}
			$fields = array(
				'kind'          => self::bounded_string( $row['kind'] ?? null, self::MAX_SHORT_TEXT, false ),
				'language_code' => self::bounded_string( $row['language_code'] ?? null, self::MAX_SHORT_TEXT, false ),
				'text'          => self::bounded_string( $row['text'] ?? null, null, false ),
				'note'          => self::bounded_string( $row['note'] ?? null, null, true ),
				'state'         => self::bounded_string( $row['state'] ?? null, self::MAX_SHORT_TEXT, false ),
				'created_at'    => self::bounded_string( $row['created_at'] ?? null, 32, true ),
			);
			foreach ( $fields as $value ) {
				if ( is_wp_error( $value ) ) {
					return $value;
				}
			}
			$data[] = self::export_item(
				'free-library-translation-suggestions',
				__( 'Free Library translation suggestions', 'free-library' ),
				'suggestion-' . (int) $row['id'],
				array(
					array(
						'name'  => __( 'Item ID', 'free-library' ),
						'value' => (string) (int) $row['item_id'],
					),
					array(
						'name'  => __( 'Kind', 'free-library' ),
						'value' => $fields['kind'],
					),
					array(
						'name'  => __( 'Language', 'free-library' ),
						'value' => $fields['language_code'],
					),
					array(
						'name'  => __( 'Suggested text', 'free-library' ),
						'value' => $fields['text'],
					),
					array(
						'name'  => __( 'Note', 'free-library' ),
						'value' => $fields['note'],
					),
					array(
						'name'  => __( 'State', 'free-library' ),
						'value' => $fields['state'],
					),
					array(
						'name'  => __( 'Created at', 'free-library' ),
						'value' => $fields['created_at'],
					),
				)
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Export share notifications sent by or addressed to the privacy principal.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function export_share_notifications( $email_address, $page ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_export();
		}
		$outbox = self::owned_table( 'share_notifications' );
		$grants = self::owned_table( 'shared_access' );
		if ( is_wp_error( $outbox ) ) {
			return $outbox;
		}
		if ( is_wp_error( $grants ) ) {
			return $grants;
		}
		$offset = ( $page_result - 1 ) * self::PAGE_SIZE;
		$rows   = self::query_rows(
			"SELECT n.id, n.created_at, n.state, n.email_status, n.in_app_status, n.push_status, CASE WHEN g.user_id = %d THEN 'received' ELSE 'sent' END AS direction FROM {$outbox} n LEFT JOIN {$grants} g ON g.id = n.id WHERE n.sender_id = %d OR g.user_id = %d ORDER BY n.id ASC LIMIT %d OFFSET %d",
			array( $user_id, $user_id, $user_id, self::PAGE_SIZE, $offset ),
			self::PAGE_SIZE
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}

		$data = array();
		foreach ( $rows as $row ) {
			if ( ! self::valid_positive_id( $row['id'] ?? null ) || ! in_array( $row['direction'] ?? null, array( 'sent', 'received' ), true ) ) {
				return self::privacy_error();
			}
			$fields = array(
				'created_at'   => self::bounded_string( $row['created_at'] ?? null, 32, false ),
				'state'        => self::bounded_string( $row['state'] ?? null, self::MAX_SHORT_TEXT, false ),
				'email_status' => self::bounded_string( $row['email_status'] ?? null, self::MAX_SHORT_TEXT, false ),
				'in_app_status' => self::bounded_string( $row['in_app_status'] ?? null, self::MAX_SHORT_TEXT, false ),
				'push_status'  => self::bounded_string( $row['push_status'] ?? null, self::MAX_SHORT_TEXT, false ),
			);
			foreach ( $fields as $value ) {
				if ( is_wp_error( $value ) ) {
					return $value;
				}
			}
			$data[] = self::export_item(
				'free-library-share-notifications',
				__( 'Free Library share notifications', 'free-library' ),
				'share-notification-' . (int) $row['id'],
				array(
					array(
						'name'  => __( 'Direction', 'free-library' ),
						'value' => $row['direction'],
					),
					array(
						'name'  => __( 'Created at', 'free-library' ),
						'value' => $fields['created_at'],
					),
					array(
						'name'  => __( 'State', 'free-library' ),
						'value' => $fields['state'],
					),
					array(
						'name'  => __( 'Email status', 'free-library' ),
						'value' => $fields['email_status'],
					),
					array(
						'name'  => __( 'In-app status', 'free-library' ),
						'value' => $fields['in_app_status'],
					),
					array(
						'name'  => __( 'Push status', 'free-library' ),
						'value' => $fields['push_status'],
					),
				)
			);
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Export the share links a person made: name, what they are to and their dates.
	 * The hash of a token is not exported.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function export_share_links( $email_address, $page ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_export();
		}
		$table = self::owned_table( 'share_links' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$rows = self::query_rows(
			"SELECT id, name, object_type, object_id, created_at, ends_at, ended_at, last_used_at FROM {$table} WHERE created_by = %d ORDER BY id ASC LIMIT %d OFFSET %d",
			array( $user_id, self::PAGE_SIZE, ( $page_result - 1 ) * self::PAGE_SIZE ),
			self::PAGE_SIZE
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$labels = array(
			'name'         => __( 'Name', 'free-library' ),
			'object_type'  => __( 'Kind', 'free-library' ),
			'object_id'    => __( 'Number', 'free-library' ),
			'created_at'   => __( 'Created at', 'free-library' ),
			'ends_at'      => __( 'Ends at', 'free-library' ),
			'ended_at'     => __( 'Ended at', 'free-library' ),
			'last_used_at' => __( 'Last used at', 'free-library' ),
		);
		$data   = array();
		foreach ( $rows as $row ) {
			if ( ! self::valid_positive_id( $row['id'] ?? null ) ) {
				return self::privacy_error();
			}
			$fields = array();
			foreach ( $labels as $key => $label ) {
				$fields[] = array(
					'name'  => $label,
					'value' => (string) ( $row[ $key ] ?? '' ),
				);
			}
			$data[] = self::export_item( 'free-library-share-links', __( 'Free Library share links', 'free-library' ), 'share-link-' . (int) $row['id'], $fields );
		}
		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Export the invitations sent to an address, and those a person made or used.
	 * An address needs no account for this. The hash of a token is not exported.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function export_invitations( $email_address, $page ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}
		// Many invitations carry no address, so an empty one must match nothing.
		if ( ! is_string( $email_address ) || ! is_email( $email_address ) ) {
			return self::empty_export();
		}
		$table = self::owned_table( 'invitations' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$rows = self::query_rows(
			"SELECT id, name, email, role, created_at, expires_at, used_at, ended_at FROM {$table} WHERE email = %s OR created_by = %d OR used_by = %d ORDER BY id ASC LIMIT %d OFFSET %d",
			array( $email_address, $user_id, $user_id, self::PAGE_SIZE, ( $page_result - 1 ) * self::PAGE_SIZE ),
			self::PAGE_SIZE
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$labels = array(
			'name'       => __( 'Name', 'free-library' ),
			'email'      => __( 'Email', 'free-library' ),
			'role'       => __( 'Role', 'free-library' ),
			'created_at' => __( 'Created at', 'free-library' ),
			'expires_at' => __( 'Ends at', 'free-library' ),
			'used_at'    => __( 'Used at', 'free-library' ),
			'ended_at'   => __( 'Ended at', 'free-library' ),
		);
		$data   = array();
		foreach ( $rows as $row ) {
			if ( ! self::valid_positive_id( $row['id'] ?? null ) ) {
				return self::privacy_error();
			}
			$fields = array();
			foreach ( $labels as $key => $label ) {
				$fields[] = array(
					'name'  => $label,
					'value' => (string) ( $row[ $key ] ?? '' ),
				);
			}
			$data[] = self::export_item( 'free-library-invitations', __( 'Free Library invitations', 'free-library' ), 'invitation-' . (int) $row['id'], $fields );
		}
		return array(
			'data' => $data,
			'done' => count( $rows ) < self::PAGE_SIZE,
		);
	}

	/**
	 * Delete the invitations sent to an address, and those a person made or used.
	 *
	 * @param mixed $email_address Request email.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function erase_invitations( $email_address ) {
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) ) {
			return $user_id;
		}
		if ( ! is_string( $email_address ) || ! is_email( $email_address ) ) {
			return self::empty_eraser();
		}
		$table = self::owned_table( 'invitations' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$removed = self::query_write(
			"DELETE FROM {$table} WHERE email = %s OR created_by = %d OR used_by = %d ORDER BY id ASC LIMIT %d",
			array( $email_address, $user_id, $user_id, self::PAGE_SIZE ),
			self::PAGE_SIZE
		);
		if ( is_wp_error( $removed ) ) {
			return $removed;
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $removed < self::PAGE_SIZE,
		);
	}

	/**
	 * Delete the share links a person made and those to their bookmark list.
	 *
	 * @param mixed $email_address Request email.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function erase_share_links( $email_address ) {
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_eraser();
		}
		$table = self::owned_table( 'share_links' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		$removed = self::query_write(
			"DELETE FROM {$table} WHERE created_by = %d OR (object_type = 'list' AND object_id = %d) ORDER BY id ASC LIMIT %d",
			array( $user_id, $user_id, self::PAGE_SIZE ),
			self::PAGE_SIZE
		);
		if ( is_wp_error( $removed ) ) {
			return $removed;
		}
		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $removed < self::PAGE_SIZE,
		);
	}

	/**
	 * Anonymise the privacy principal's comments and reviews in bounded batches.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function erase_comments( $email_address, $page ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_eraser();
		}
		$changed = self::anonymize_comment_rows_batch( $user_id );
		if ( is_wp_error( $changed ) ) {
			return $changed;
		}
		return self::eraser_result( $changed, __( 'Comments and reviews were anonymised instead of deleted so other members\' threads stay intact.', 'free-library' ) );
	}

	/**
	 * Anonymise the privacy principal's translation suggestions in bounded batches.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function erase_translation_suggestions( $email_address, $page ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_eraser();
		}
		$changed = self::anonymize_suggestion_rows_batch( $user_id );
		if ( is_wp_error( $changed ) ) {
			return $changed;
		}
		return self::eraser_result( $changed, __( 'Translation suggestions were anonymised instead of deleted because they belong to an item\'s translation record.', 'free-library' ) );
	}

	/**
	 * Remove or anonymise the privacy principal's share notifications.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function erase_share_notifications( $email_address, $page ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_eraser();
		}
		$anonymised = self::anonymize_sent_share_notifications_batch( $user_id );
		if ( is_wp_error( $anonymised ) ) {
			return $anonymised;
		}
		$deleted = self::delete_received_share_notification_rows_batch( $user_id );
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		return self::eraser_result( max( $anonymised, $deleted ), __( 'Share notifications sent by the account were anonymised and notifications addressed to it were deleted.', 'free-library' ) );
	}

	/**
	 * Erase profile visibility, bookmarks, and the private sharing credential.
	 *
	 * @param mixed $email_address Request email.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function erase_profile( $email_address ) {
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_eraser();
		}

		$removed   = 0;
		$meta_keys = array( '_free_library_bookmarks', '_free_library_profile_visibility', '_free_library_profile_sharing_token' );
		$before    = self::read_allowlisted_meta( $user_id, $meta_keys, false );
		if ( is_wp_error( $before ) ) {
			return $before;
		}
		if ( ! function_exists( 'delete_user_meta' ) ) {
			return self::privacy_error();
		}
		foreach ( $meta_keys as $meta_key ) {
			if ( ! $before[ $meta_key ]['exists'] ) {
				continue;
			}
			try {
				$deleted = '_free_library_bookmarks' === $meta_key
					? Free_Library_Bookmark_Service::erase( $user_id )
					: delete_user_meta( $user_id, $meta_key );
			} catch ( Throwable $exception ) {
				return self::privacy_error();
			}
			if ( ! self::is_boolean_value( $deleted ) ) {
				return self::privacy_error();
			}
		}

		$after = self::read_allowlisted_meta( $user_id, $meta_keys, false );
		if ( is_wp_error( $after ) ) {
			return $after;
		}
		foreach ( $meta_keys as $meta_key ) {
			if ( $after[ $meta_key ]['exists'] ) {
				return self::privacy_error();
			}
			$removed += $before[ $meta_key ]['exists'] ? 1 : 0;
		}
		if ( class_exists( 'Free_Library_Account_Photo', false ) && null !== Free_Library_Account_Photo::url( $user_id ) ) {
			if ( ! Free_Library_Account_Photo::remove( $user_id ) ) {
				return self::privacy_error();
			}
			++$removed;
		}

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Erase one bounded reading-progress batch. WordPress calls this callback
	 * repeatedly while `done` is false.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function erase_progress( $email_address, $page ) {
		return self::erase_workspace_rows( $email_address, $page, 'reading_progress' );
	}

	/**
	 * Erase one bounded reading-annotation batch. WordPress calls this callback
	 * repeatedly while `done` is false.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function erase_annotations( $email_address, $page ) {
		return self::erase_workspace_rows( $email_address, $page, 'reading_annotations' );
	}

	/**
	 * Remove or anonymise a deleted account's personal rows.
	 *
	 * WordPress fires `deleted_user` for single-site and network deletion;
	 * the reassignment argument never applies to these private rows, which
	 * belong to the deleted account alone. Each table is processed in the
	 * same bounded, id-ordered batches the privacy erasers use. Comments and
	 * translation suggestions are anonymised because other members' threads
	 * and translation records reference them.
	 *
	 * @param mixed $user_id   Deleted account ID.
	 * @param mixed $reassign  Account receiving reassigned content, ignored here.
	 * @return void
	 */
	public static function delete_reading_rows_for_deleted_user( $user_id, $reassign = null ) {
		unset( $reassign );
		if ( ! is_int( $user_id ) && ! ( is_string( $user_id ) && preg_match( '/\A[1-9][0-9]*\z/', $user_id ) ) ) {
			return;
		}
		$user_id = (int) $user_id;
		if ( $user_id <= 0 ) {
			return;
		}
		if ( class_exists( 'Free_Library_Share_Links', false ) ) {
			Free_Library_Share_Links::delete_of_user( $user_id );
		}
		if ( class_exists( 'Free_Library_Invitations', false ) ) {
			Free_Library_Invitations::delete_of_user( $user_id );
		}
		foreach ( array( 'reading_progress', 'reading_annotations', 'app_connections', 'app_positions' ) as $workspace ) {
			while ( true ) {
				$removed = self::delete_workspace_rows_batch( $user_id, $workspace );
				if ( is_wp_error( $removed ) || $removed < self::PAGE_SIZE ) {
					break;
				}
			}
		}
		while ( true ) {
			$changed = self::anonymize_comment_rows_batch( $user_id );
			if ( is_wp_error( $changed ) || $changed < self::PAGE_SIZE ) {
				break;
			}
		}
		while ( true ) {
			$changed = self::anonymize_suggestion_rows_batch( $user_id );
			if ( is_wp_error( $changed ) || $changed < self::PAGE_SIZE ) {
				break;
			}
		}
		while ( true ) {
			$changed = self::anonymize_sent_share_notifications_batch( $user_id );
			if ( is_wp_error( $changed ) || $changed < self::PAGE_SIZE ) {
				break;
			}
		}
		while ( true ) {
			$deleted = self::delete_received_share_notification_rows_batch( $user_id );
			if ( is_wp_error( $deleted ) || $deleted < self::PAGE_SIZE ) {
				break;
			}
		}
		while ( true ) {
			$deleted = self::delete_shared_access_rows_batch( $user_id );
			if ( is_wp_error( $deleted ) || $deleted < self::PAGE_SIZE ) {
				break;
			}
		}
	}

	/**
	 * Erase direct shared-access grants received by the privacy principal.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	public static function erase_shared_access( $email_address, $page ) {
		return self::erase_shared_access_rows( $email_address, $page );
	}

	/**
	 * Capture the loaded compatibility provider without loading or invoking it.
	 *
	 * Current and older providers still pass through raw result validation.
	 *
	 * @phpstan-impure
	 * @param string $class_name Workspace schema provider to inspect.
	 * @return callable|null Loaded raw status probe, or unavailable.
	 * @phpstan-return (callable():mixed)|null
	 */
	private static function workspace_schema_provider( string $class_name ): ?callable {
		$probe = array( $class_name, 'schema_status' );
		return class_exists( $class_name, false ) && is_callable( $probe ) ? $probe : null;
	}

	/**
	 * Use the canonical read-only workspace status boundary. A missing tags
	 * column is the one supported legacy shape; uncertainty in the status
	 * probe, or a missing base table, remains a generic privacy failure.
	 *
	 * @param string $workspace Workspace logical table.
	 * @return array{tags_column:bool}|WP_Error
	 */
	private static function workspace_schema_status( $workspace ) {
		$cache_key = (string) $workspace;
		if ( ! array_key_exists( $cache_key, self::$workspace_schema_cache ) ) {
			self::$workspace_schema_cache[ $cache_key ] = self::workspace_schema_probe( $workspace );
		}
		return self::$workspace_schema_cache[ $cache_key ];
	}

	/**
	 * Run the canonical workspace status probe once per request.
	 *
	 * @param string $workspace Workspace logical table.
	 * @return array{tags_column:bool}|WP_Error
	 */
	private static function workspace_schema_probe( $workspace ) {
		global $wpdb;
		$provider = self::workspace_schema_provider( 'Free_Library_Reading_Workspace_Migration' );
		if ( null === $provider ) {
			return self::privacy_error();
		}
		try {
			$wpdb->last_error = '';
			$status           = $provider();
		} catch ( Throwable $exception ) {
			return self::privacy_error();
		}
		if ( ! is_array( $status ) || ! empty( $wpdb->last_error ) ) {
			return self::privacy_error();
		}
		$base_key = 'reading_progress' === $workspace ? 'progress_table' : 'annotations_table';
		if ( ! array_key_exists( $base_key, $status ) || ! is_bool( $status[ $base_key ] ) || ! $status[ $base_key ] ) {
			return self::privacy_error();
		}
		$tags_column = array_key_exists( 'tags_column', $status ) ? $status['tags_column'] : false;
		if ( ! is_bool( $tags_column ) ) {
			return self::privacy_error();
		}
		return array( 'tags_column' => $tags_column );
	}

	/**
	 * Export workspace rows without joining catalogue or provider data.
	 *
	 * @param mixed  $email_address Request email.
	 * @param mixed  $page Page number.
	 * @param string $workspace Workspace logical table.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function export_workspace_rows( $email_address, $page, $workspace ) {
		$page_size   = 'reading_annotations' === $workspace ? self::ANNOTATION_PAGE_SIZE : self::PROGRESS_PAGE_SIZE;
		$page_result = self::normalize_page( $page, $page_size );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}

		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_export();
		}

		$schema = self::workspace_schema_status( $workspace );
		if ( is_wp_error( $schema ) ) {
			return $schema;
		}
		$table = Free_Library_Database::instance()->get_table_name( $workspace );
		if ( ! self::is_non_empty_string_value( $table ) ) {
			return self::privacy_error();
		}
		$offset  = ( $page_result - 1 ) * $page_size;
		$columns = 'reading_progress' === $workspace
			? 'id, user_id, item_id, version_id, format, locator_json, progress_percent, last_read_at, created_at, updated_at'
			: 'id, user_id, item_id, version_id, format, annotation_type, locator_json, selected_text, note, color, citation_text, ' . ( $schema['tags_column'] ? 'tags, ' : '' ) . 'visibility, created_at, updated_at';

		global $wpdb;
		try {
			$wpdb->last_error = '';
			$rows             = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table and selected columns are fixed by this service; user, limit, and offset are typed placeholders.
					"SELECT {$columns} FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d",
					$user_id,
					$page_size,
					$offset
				),
				ARRAY_A
			);
		} catch ( Throwable $exception ) {
			return self::privacy_error();
		}

		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return self::privacy_error();
		}

		$data = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! self::valid_positive_id( $row['user_id'] ?? null ) || (int) $row['user_id'] !== $user_id ) {
				return self::privacy_error();
			}
			$item = 'reading_progress' === $workspace
				? self::format_progress_export_item( $row )
				: self::format_annotation_export_item( $row, ! empty( $schema['tags_column'] ) );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$data[] = $item;
		}

		$group_id    = 'reading_progress' === $workspace ? 'free-library-reading-progress' : 'free-library-reading-annotations';
		$group_label = 'reading_progress' === $workspace
			? __( 'Free Library reading progress', 'free-library' )
			: __( 'Free Library reading annotations', 'free-library' );
		foreach ( $data as $index => $item ) {
			$data[ $index ]['group_id']    = $group_id;
			$data[ $index ]['group_label'] = $group_label;
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < $page_size,
		);
	}

	/**
	 * Export direct shared-access rows without resolving the shared resource.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function export_shared_access_rows( $email_address, $page ) {
		$page_result = self::normalize_page( $page, self::SHARED_ACCESS_PAGE_SIZE );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}

		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_export();
		}

		$table = Free_Library_Database::instance()->get_table_name( 'shared_access' );
		if ( ! self::is_non_empty_string_value( $table ) ) {
			return self::privacy_error();
		}
		$offset = ( $page_result - 1 ) * self::SHARED_ACCESS_PAGE_SIZE;

		global $wpdb;
		try {
			$wpdb->last_error = '';
			$rows             = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The shared-access table and projection are fixed by this service; user, limit, and offset are typed placeholders.
					"SELECT id, entity_type, entity_id, user_id, date_shared FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d OFFSET %d",
					$user_id,
					self::SHARED_ACCESS_PAGE_SIZE,
					$offset
				),
				ARRAY_A
			);
		} catch ( Throwable $exception ) {
			return self::privacy_error();
		}

		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) || count( $rows ) > self::SHARED_ACCESS_PAGE_SIZE ) {
			return self::privacy_error();
		}

		$data = array();
		foreach ( $rows as $row ) {
			if (
				! is_array( $row )
				|| ! self::strict_positive_id( $row['id'] ?? null )
				|| ! self::strict_positive_id( $row['user_id'] ?? null )
				|| (string) $row['user_id'] !== (string) $user_id
				|| ! self::strict_positive_id( $row['entity_id'] ?? null )
				|| ! is_string( $row['entity_type'] ?? null )
				|| ! in_array( $row['entity_type'], array( 'item', 'collection' ), true )
			) {
				return self::privacy_error();
			}
			$item = self::format_shared_access_export_item( $row );
			if ( is_wp_error( $item ) ) {
				return $item;
			}
			$data[] = $item;
		}

		return array(
			'data' => $data,
			'done' => count( $rows ) < self::SHARED_ACCESS_PAGE_SIZE,
		);
	}

	/**
	 * Format one direct shared-access grant using only stored grant metadata.
	 *
	 * @param mixed $row Database row.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function format_shared_access_export_item( $row ) {
		$date_shared = self::bounded_shared_access_datetime( $row['date_shared'] ?? null );
		if ( is_wp_error( $date_shared ) ) {
			return $date_shared;
		}
		$group_id    = 'free-library-shared-access';
		$group_label = __( 'Free Library shared access grants', 'free-library' );
		$grant_id    = (string) $row['id'];
		$entity_type = (string) $row['entity_type'];
		$entity_id   = (string) $row['entity_id'];
		return array(
			'group_id'    => $group_id,
			'group_label' => $group_label,
			'item_id'     => 'shared-access-' . $grant_id,
			'data'        => array(
				array(
					'name'  => __( 'Grant ID', 'free-library' ),
					'value' => $grant_id,
				),
				array(
					'name'  => __( 'Entity type', 'free-library' ),
					'value' => $entity_type,
				),
				array(
					'name'  => __( 'Entity ID', 'free-library' ),
					'value' => $entity_id,
				),
				array(
					'name'  => __( 'Date shared', 'free-library' ),
					'value' => $date_shared,
				),
			),
		);
	}

	/**
	 * Erase workspace rows without OFFSET so concurrent rows cannot be skipped.
	 *
	 * @param mixed  $email_address Request email.
	 * @param mixed  $page Page number (validated but deliberately not used as an OFFSET).
	 * @param string $workspace Workspace logical table.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function erase_workspace_rows( $email_address, $page, $workspace ) {
		$page_result = self::normalize_page( $page );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}
		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_eraser();
		}

		$removed = self::delete_workspace_rows_batch( $user_id, $workspace );
		if ( is_wp_error( $removed ) ) {
			return $removed;
		}

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $removed < self::PAGE_SIZE,
		);
	}

	/**
	 * Delete one bounded, id-ordered batch of one user's workspace rows.
	 *
	 * @param int    $user_id   Owning user ID.
	 * @param string $workspace Workspace logical table.
	 * @return int|WP_Error Rows removed, or the generic privacy failure.
	 */
	private static function delete_workspace_rows_batch( $user_id, $workspace ) {
		$table = Free_Library_Database::instance()->get_table_name( $workspace );
		if ( ! self::is_non_empty_string_value( $table ) ) {
			return self::privacy_error();
		}

		global $wpdb;
		try {
			$wpdb->last_error = '';
			$removed          = $wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The table identifier is fixed by Free_Library_Database; user and bounded limit remain typed placeholders.
					"DELETE FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d",
					$user_id,
					self::PAGE_SIZE
				)
			);
		} catch ( Throwable $exception ) {
			return self::privacy_error();
		}

		if ( false === $removed || ! empty( $wpdb->last_error ) || ( ! is_int( $removed ) && ! is_numeric( $removed ) ) ) {
			return self::privacy_error();
		}
		$removed = (int) $removed;
		if ( $removed < 0 || $removed > self::PAGE_SIZE ) {
			return self::privacy_error();
		}
		return $removed;
	}

	/**
	 * Erase one ordered head batch of direct grants received by a user.
	 *
	 * @param mixed $email_address Request email.
	 * @param mixed $page Page number (validated but deliberately not used as an OFFSET).
	 * @return array<string,mixed>|WP_Error
	 */
	private static function erase_shared_access_rows( $email_address, $page ) {
		$page_result = self::normalize_page( $page, self::SHARED_ACCESS_PAGE_SIZE );
		if ( is_wp_error( $page_result ) ) {
			return $page_result;
		}

		$user_id = self::resolve_user_id( $email_address );
		if ( is_wp_error( $user_id ) || 0 === $user_id ) {
			return is_wp_error( $user_id ) ? $user_id : self::empty_eraser();
		}

		$table = Free_Library_Database::instance()->get_table_name( 'shared_access' );
		if ( ! self::is_non_empty_string_value( $table ) ) {
			return self::privacy_error();
		}

		global $wpdb;
		try {
			$wpdb->last_error = '';
			$removed          = $wpdb->query(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The shared-access table is fixed by Free_Library_Database; user and bounded limit remain typed placeholders.
					"DELETE FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d",
					$user_id,
					self::SHARED_ACCESS_PAGE_SIZE
				)
			);
		} catch ( Throwable $exception ) {
			return self::privacy_error();
		}

		if ( ! is_int( $removed ) || ! empty( $wpdb->last_error ) || $removed < 0 || $removed > self::SHARED_ACCESS_PAGE_SIZE ) {
			return self::privacy_error();
		}

		return array(
			'items_removed'  => $removed > 0,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => $removed < self::SHARED_ACCESS_PAGE_SIZE,
		);
	}

	/**
	 * Resolve one table identifier owned by Free_Library_Database.
	 *
	 * @param string $key Known table mapping key.
	 * @return string|WP_Error
	 */
	private static function owned_table( $key ) {
		$table = Free_Library_Database::instance()->get_table_name( $key );
		return self::is_non_empty_string_value( $table ) ? $table : self::privacy_error();
	}

	/**
	 * Run one fixed read with typed placeholders and admit only a clean result.
	 *
	 * @param string       $sql Fixed SQL.
	 * @param array<mixed> $args Bound values.
	 * @param int          $maximum Maximum admitted row count.
	 * @return array<int,array<string,mixed>>|WP_Error
	 */
	private static function query_rows( $sql, array $args, $maximum ) {
		global $wpdb;
		try {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Private callers supply fixed SQL and a finite literal-generated placeholder list; every value is bound.
			$prepared         = $wpdb->prepare( $sql, ...$args );
			if ( false === $prepared || '' === $prepared ) {
				return self::privacy_error();
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query was prepared and admitted immediately above.
			$rows = $wpdb->get_results( $prepared, ARRAY_A );
		} catch ( Throwable $exception ) {
			return self::privacy_error();
		}
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) || count( $rows ) > $maximum ) {
			return self::privacy_error();
		}
		return $rows;
	}

	/**
	 * Run one fixed write with typed placeholders and admit only a bounded count.
	 *
	 * @param string       $sql Fixed SQL.
	 * @param array<mixed> $args Bound values.
	 * @param int          $maximum Maximum admitted affected rows.
	 * @return int|WP_Error
	 */
	private static function query_write( $sql, array $args, $maximum ) {
		global $wpdb;
		try {
			$wpdb->last_error = '';
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Private callers supply fixed SQL and a finite literal-generated placeholder list; every value is bound.
			$prepared         = $wpdb->prepare( $sql, ...$args );
			if ( false === $prepared || '' === $prepared ) {
				return self::privacy_error();
			}
			// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- The query was prepared and admitted immediately above.
			$affected = $wpdb->query( $prepared );
		} catch ( Throwable $exception ) {
			return self::privacy_error();
		}
		if ( ! is_int( $affected ) || $affected < 0 || $affected > $maximum || ! empty( $wpdb->last_error ) ) {
			return self::privacy_error();
		}
		return $affected;
	}

	/**
	 * Build one bounded Core eraser response.
	 *
	 * @param int    $changed Rows removed or anonymised in this batch.
	 * @param string $message Optional explanation of deliberate anonymisation.
	 * @return array<string,mixed>
	 */
	private static function eraser_result( $changed, $message = '' ) {
		return array(
			'items_removed'  => $changed > 0,
			'items_retained' => false,
			'messages'       => $changed > 0 && '' !== $message ? array( $message ) : array(),
			'done'           => $changed < self::PAGE_SIZE,
		);
	}

	/**
	 * Anonymise one bounded batch of a user's comments while keeping threads.
	 *
	 * @param int $user_id Owning user ID.
	 * @return int|WP_Error
	 */
	private static function anonymize_comment_rows_batch( $user_id ) {
		$table = self::owned_table( 'comments' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		return self::query_write(
			"UPDATE {$table} SET user_id = 0, content = '', rating = 0, status = IF(status = 'pending', 'erased', 'removed') WHERE user_id = %d ORDER BY id ASC LIMIT %d",
			array( $user_id, self::PAGE_SIZE ),
			self::PAGE_SIZE
		);
	}

	/**
	 * Anonymise one bounded batch of a user's translation suggestions.
	 *
	 * @param int $user_id Owning user ID.
	 * @return int|WP_Error
	 */
	private static function anonymize_suggestion_rows_batch( $user_id ) {
		$table = self::owned_table( 'item_localization_suggestions' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		return self::query_write(
			"UPDATE {$table}
			SET suggested_by = 0, text = '', note = '', text_hash = %s,
				decided_by = CASE WHEN state = 'open' THEN NULL ELSE decided_by END,
				decided_via = CASE WHEN state = 'open' THEN NULL ELSE decided_via END,
				decided_at = CASE WHEN state = 'open' THEN %s ELSE decided_at END,
				decided_note = CASE WHEN state = 'open' THEN %s ELSE decided_note END,
				state = CASE WHEN state = 'open' THEN 'declined' ELSE state END
			WHERE suggested_by = %d ORDER BY id ASC LIMIT %d",
			array( hash( 'sha256', '' ), gmdate( 'Y-m-d H:i:s' ), __( 'Declined when its author erased their personal data.', 'free-library' ), $user_id, self::PAGE_SIZE ),
			self::PAGE_SIZE
		);
	}

	/**
	 * Anonymise one bounded batch of share notifications sent by a user.
	 *
	 * @param int $user_id Sending user ID.
	 * @return int|WP_Error
	 */
	private static function anonymize_sent_share_notifications_batch( $user_id ) {
		$outbox = self::owned_table( 'share_notifications' );
		if ( is_wp_error( $outbox ) ) {
			return $outbox;
		}
		return self::query_write(
			"UPDATE {$outbox} SET sender_id = 0 WHERE sender_id = %d ORDER BY id ASC LIMIT %d",
			array( $user_id, self::PAGE_SIZE ),
			self::PAGE_SIZE
		);
	}

	/**
	 * Delete one bounded batch of share notifications addressed to a user.
	 *
	 * The outbox row shares its ID with the access grant, so the join keeps the
	 * batch exact while deleting rows makes every repeat page advance.
	 *
	 * @param int $user_id Recipient user ID.
	 * @return int|WP_Error Number of outbox rows admitted for deletion.
	 */
	private static function delete_received_share_notification_rows_batch( $user_id ) {
		$grants = self::owned_table( 'shared_access' );
		if ( is_wp_error( $grants ) ) {
			return $grants;
		}
		$outbox = self::owned_table( 'share_notifications' );
		if ( is_wp_error( $outbox ) ) {
			return $outbox;
		}
		$rows = self::query_rows(
			"SELECT n.id FROM {$outbox} n INNER JOIN {$grants} g ON g.id = n.id WHERE g.user_id = %d ORDER BY n.id ASC LIMIT %d",
			array( $user_id, self::PAGE_SIZE ),
			self::PAGE_SIZE
		);
		if ( is_wp_error( $rows ) ) {
			return $rows;
		}
		$ids = array();
		foreach ( $rows as $row ) {
			if ( ! self::valid_positive_id( $row['id'] ?? null ) ) {
				return self::privacy_error();
			}
			$ids[] = (int) $row['id'];
		}
		if ( array() === $ids ) {
			return 0;
		}
		$placeholders = implode( ', ', array_fill( 0, count( $ids ), '%d' ) );
		$deleted      = self::query_write(
			"DELETE FROM {$outbox} WHERE id IN ({$placeholders})",
			$ids,
			count( $ids )
		);
		if ( is_wp_error( $deleted ) ) {
			return $deleted;
		}
		return count( $ids );
	}

	/**
	 * Delete one bounded batch of a user's received shared-access grants.
	 *
	 * @param int $user_id Recipient user ID.
	 * @return int|WP_Error
	 */
	private static function delete_shared_access_rows_batch( $user_id ) {
		$table = self::owned_table( 'shared_access' );
		if ( is_wp_error( $table ) ) {
			return $table;
		}
		return self::query_write(
			"DELETE FROM {$table} WHERE user_id = %d ORDER BY id ASC LIMIT %d",
			array( $user_id, self::PAGE_SIZE ),
			self::PAGE_SIZE
		);
	}

	/**
	 * Resolve a request email without probing any optional integration.
	 *
	 * @param mixed $email_address Request email.
	 * @return int|WP_Error
	 */
	private static function resolve_user_id( $email_address ) {
		if ( ! is_string( $email_address ) || '' === trim( $email_address ) ) {
			return 0;
		}
		if ( function_exists( 'is_email' ) && ! is_email( $email_address ) ) {
			return 0;
		}
		if ( ! function_exists( 'get_user_by' ) ) {
			return self::privacy_error();
		}
		try {
			$user = get_user_by( 'email', $email_address );
		} catch ( Throwable $exception ) {
			return self::privacy_error();
		}
		if ( ! $user ) {
			return 0;
		}
		$user_data = get_object_vars( $user );
		$user_id   = $user_data['ID'] ?? null;
		if ( ! is_scalar( $user_id ) || ! preg_match( '/^[1-9][0-9]{0,19}$/', (string) $user_id ) ) {
			return self::privacy_error();
		}
		$user_id = (int) $user_id;
		return $user_id > 0 ? $user_id : self::privacy_error();
	}

	/**
	 * Read allowlisted user metadata directly from the database. This avoids
	 * treating a cold-cache false from metadata_exists/get_user_meta as an
	 * absent value and makes the read failure observable through wpdb.
	 *
	 * @param int              $user_id User ID.
	 * @param array<int,mixed> $meta_keys Allowlisted keys.
	 * @param bool             $decode_values Decode non-secret values.
	 * @return array<string,array{exists:bool,value:mixed}>|WP_Error
	 */
	private static function read_allowlisted_meta( $user_id, array $meta_keys, $decode_values = true ) {
		$allowed_keys = array( '_free_library_bookmarks', '_free_library_profile_visibility', '_free_library_profile_sharing_token' );
		if ( empty( $meta_keys ) ) {
			return self::privacy_error();
		}
		$seen_keys = array();
		foreach ( $meta_keys as $meta_key ) {
			if ( ! is_string( $meta_key ) || ! in_array( $meta_key, $allowed_keys, true ) || isset( $seen_keys[ $meta_key ] ) ) {
				return self::privacy_error();
			}
			$seen_keys[ $meta_key ] = true;
		}

		global $wpdb;
		if ( ! isset( $wpdb->usermeta ) || ! self::is_non_empty_string_value( $wpdb->usermeta ) ) {
			return self::privacy_error();
		}
		$placeholders = implode( ', ', array_fill( 0, count( $meta_keys ), '%s' ) );
		$values       = array_merge( array( $user_id ), $meta_keys );
		try {
			$wpdb->last_error = '';
			$rows             = $wpdb->get_results(
				$wpdb->prepare(
					// phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- The usermeta table identifier and allowlisted key placeholders are fixed by this service; user ID remains typed.
					"SELECT meta_key, meta_value FROM {$wpdb->usermeta} WHERE user_id = %d AND meta_key IN ({$placeholders}) ORDER BY umeta_id ASC",
					...$values
				),
				ARRAY_A
			);
		} catch ( Throwable $exception ) {
			return self::privacy_error();
		}
		if ( ! is_array( $rows ) || ! empty( $wpdb->last_error ) ) {
			return self::privacy_error();
		}

		$result = array();
		foreach ( $meta_keys as $meta_key ) {
			$result[ $meta_key ] = array(
				'exists' => false,
				'value'  => null,
			);
		}
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) || ! isset( $row['meta_key'] ) || ! is_string( $row['meta_key'] ) || ! isset( $result[ $row['meta_key'] ] ) || $result[ $row['meta_key'] ]['exists'] || ! array_key_exists( 'meta_value', $row ) || ! is_string( $row['meta_value'] ) ) {
				return self::privacy_error();
			}
			$value = null;
			if ( '_free_library_profile_sharing_token' !== $row['meta_key'] && $decode_values ) {
				$value = self::decode_meta_value( $row['meta_value'] );
				if ( is_wp_error( $value ) ) {
					return $value;
				}
			}
			$result[ $row['meta_key'] ] = array(
				'exists' => true,
				'value'  => $value,
			);
		}

		return $result;
	}

	/**
	 * Decode WordPress' expected scalar/array metadata without instantiating
	 * stored classes. Plain strings remain plain strings.
	 *
	 * @param string $value Raw database value.
	 * @return mixed|WP_Error
	 */
	private static function decode_meta_value( $value ) {
		if ( ! preg_match( '/^(?:a|b|d|i|o|O|s|C):|^N;/', $value ) ) {
			return $value;
		}
		try {
			$decoded = self::decode_serialized_meta_value( $value );
		} catch ( Throwable $exception ) {
			return self::privacy_error();
		}
		if ( is_object( $decoded ) || ( ! is_array( $decoded ) && ! is_scalar( $decoded ) && null !== $decoded ) ) {
			return self::privacy_error();
		}
		return $decoded;
	}

	/**
	 * Decode metadata while preserving installation-defined error-handler exceptions.
	 *
	 * @param string $value Raw serialized database value.
	 * @return mixed
	 * @throws Throwable Malformed input or an installation error handler throwing on suppressed unserialize warnings.
	 */
	private static function decode_serialized_meta_value( string $value ) {
		$decoded = @unserialize( $value, array( 'allowed_classes' => false ) );
		if ( false === $decoded && 'b:0;' !== $value ) {
			throw new UnexpectedValueException( 'Malformed serialized metadata.' );
		}
		return $decoded;
	}

	/**
	 * Normalize valid bookmark IDs without resolving catalogue records.
	 *
	 * @param mixed $value Stored metadata value.
	 * @return array<int,int>|WP_Error
	 */
	private static function normalize_bookmarks( $value ) {
		if ( ! is_array( $value ) ) {
			return self::privacy_error();
		}
		$ids = array();
		foreach ( $value as $bookmark_id ) {
			if ( ! is_scalar( $bookmark_id ) || ! preg_match( '/^[1-9][0-9]{0,19}$/', (string) $bookmark_id ) ) {
				return self::privacy_error();
			}
			$bookmark_id = (int) $bookmark_id;
			if ( $bookmark_id <= 0 ) {
				return self::privacy_error();
			}
			$ids[] = $bookmark_id;
		}

		return $ids;
	}

	/**
	 * Format a validated progress row as a WordPress privacy item.
	 *
	 * @param mixed $row Database row.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function format_progress_export_item( $row ) {
		if ( ! is_array( $row ) || ! self::valid_positive_id( $row['id'] ?? null ) || ! self::valid_positive_id( $row['user_id'] ?? null ) || ! self::valid_positive_id( $row['item_id'] ?? null ) || ! self::valid_nonnegative_id( $row['version_id'] ?? null ) ) {
			return self::privacy_error();
		}
		$format       = self::bounded_string( $row['format'] ?? null, self::MAX_SHORT_TEXT, true );
		$locator      = self::bounded_json( $row['locator_json'] ?? null, null );
		$progress     = self::bounded_percentage( $row['progress_percent'] ?? null );
		$last_read_at = self::bounded_string( $row['last_read_at'] ?? null, 32, false );
		$created_at   = self::bounded_string( $row['created_at'] ?? null, 32, false );
		$updated_at   = self::bounded_string( $row['updated_at'] ?? null, 32, false );
		foreach ( array( $format, $locator, $progress, $last_read_at, $created_at, $updated_at ) as $value ) {
			if ( is_wp_error( $value ) ) {
				return $value;
			}
		}
		$group_id = 'free-library-reading-progress';
		return array(
			'group_id'    => $group_id,
			'group_label' => __( 'Free Library reading progress', 'free-library' ),
			'item_id'     => 'progress-' . (int) $row['id'],
			'data'        => array(
				array(
					'name'  => __( 'Item ID', 'free-library' ),
					'value' => (string) (int) $row['item_id'],
				),
				array(
					'name'  => __( 'Version ID', 'free-library' ),
					'value' => (string) (int) $row['version_id'],
				),
				array(
					'name'  => __( 'Format', 'free-library' ),
					'value' => $format,
				),
				array(
					'name'  => __( 'Locator JSON', 'free-library' ),
					'value' => $locator,
				),
				array(
					'name'  => __( 'Progress percent', 'free-library' ),
					'value' => $progress,
				),
				array(
					'name'  => __( 'Last read at', 'free-library' ),
					'value' => $last_read_at,
				),
				array(
					'name'  => __( 'Created at', 'free-library' ),
					'value' => $created_at,
				),
				array(
					'name'  => __( 'Updated at', 'free-library' ),
					'value' => $updated_at,
				),
			),
		);
	}

	/**
	 * Format a validated annotation row as a WordPress privacy item.
	 *
	 * @param mixed $row Database row.
	 * @param bool  $has_tags_column Whether the canonical schema exposes tags.
	 * @return array<string,mixed>|WP_Error
	 */
	private static function format_annotation_export_item( $row, $has_tags_column = true ) {
		if ( ! is_array( $row ) || ! self::valid_positive_id( $row['id'] ?? null ) || ! self::valid_positive_id( $row['user_id'] ?? null ) || ! self::valid_positive_id( $row['item_id'] ?? null ) || ! self::valid_nonnegative_id( $row['version_id'] ?? null ) ) {
			return self::privacy_error();
		}
		$fields = array(
			'format'          => self::bounded_string( $row['format'] ?? null, self::MAX_SHORT_TEXT, true ),
			'annotation_type' => self::bounded_string( $row['annotation_type'] ?? null, self::MAX_SHORT_TEXT, false ),
			'locator_json'    => self::bounded_json( $row['locator_json'] ?? null, null ),
			'selected_text'   => self::bounded_string( $row['selected_text'] ?? null, null, true ),
			'note'            => self::bounded_string( $row['note'] ?? null, null, true ),
			'color'           => self::bounded_string( $row['color'] ?? null, self::MAX_SHORT_TEXT, true ),
			'citation_text'   => self::bounded_string( $row['citation_text'] ?? null, null, true ),
			'tags'            => $has_tags_column ? self::bounded_string( $row['tags'] ?? null, null, true ) : '',
			'visibility'      => self::bounded_string( $row['visibility'] ?? null, self::MAX_SHORT_TEXT, false ),
			'created_at'      => self::bounded_string( $row['created_at'] ?? null, 32, false ),
			'updated_at'      => self::bounded_string( $row['updated_at'] ?? null, 32, false ),
		);
		foreach ( $fields as $value ) {
			if ( is_wp_error( $value ) ) {
				return $value;
			}
		}
		return array(
			'group_id'    => 'free-library-reading-annotations',
			'group_label' => __( 'Free Library reading annotations', 'free-library' ),
			'item_id'     => 'annotation-' . (int) $row['id'],
			'data'        => array(
				array(
					'name'  => __( 'Item ID', 'free-library' ),
					'value' => (string) (int) $row['item_id'],
				),
				array(
					'name'  => __( 'Version ID', 'free-library' ),
					'value' => (string) (int) $row['version_id'],
				),
				array(
					'name'  => __( 'Format', 'free-library' ),
					'value' => $fields['format'],
				),
				array(
					'name'  => __( 'Annotation type', 'free-library' ),
					'value' => $fields['annotation_type'],
				),
				array(
					'name'  => __( 'Locator JSON', 'free-library' ),
					'value' => $fields['locator_json'],
				),
				array(
					'name'  => __( 'Selected text', 'free-library' ),
					'value' => $fields['selected_text'],
				),
				array(
					'name'  => __( 'Note', 'free-library' ),
					'value' => $fields['note'],
				),
				array(
					'name'  => __( 'Color', 'free-library' ),
					'value' => $fields['color'],
				),
				array(
					'name'  => __( 'Citation text', 'free-library' ),
					'value' => $fields['citation_text'],
				),
				array(
					'name'  => __( 'Tags', 'free-library' ),
					'value' => $fields['tags'],
				),
				array(
					'name'  => __( 'Visibility', 'free-library' ),
					'value' => $fields['visibility'],
				),
				array(
					'name'  => __( 'Created at', 'free-library' ),
					'value' => $fields['created_at'],
				),
				array(
					'name'  => __( 'Updated at', 'free-library' ),
					'value' => $fields['updated_at'],
				),
			),
		);
	}

	/**
	 * Admit a positive page within the overflow-safe offset range.
	 *
	 * @param mixed $value     Page input.
	 * @param int   $page_size Page size used for overflow-safe offset bounds.
	 * @return int|WP_Error
	 */
	private static function normalize_page( $value, $page_size = self::PAGE_SIZE ) {
		if ( $page_size < 1 ) {
			return self::privacy_error();
		}
		if ( is_int( $value ) ) {
			$page = $value;
		} elseif ( is_string( $value ) && preg_match( '/\A[1-9][0-9]*\z/', $value ) ) {
			$maximum = (string) PHP_INT_MAX;
			if ( strlen( $value ) > strlen( $maximum ) || ( strlen( $value ) === strlen( $maximum ) && strcmp( $value, $maximum ) > 0 ) ) {
				return self::privacy_error();
			}
			$page = (int) $value;
		} else {
			return self::privacy_error();
		}
		if ( $page < 1 || ( $page - 1 ) > intdiv( PHP_INT_MAX, $page_size ) ) {
			return self::privacy_error();
		}
		return $page;
	}

	/**
	 * Check the stored positive-ID representation used by workspace rows.
	 *
	 * @param mixed $value Stored ID.
	 * @return bool
	 */
	private static function valid_positive_id( $value ) {
		return is_scalar( $value ) && preg_match( '/^[1-9][0-9]{0,19}$/', (string) $value ) && (int) $value > 0;
	}

	/**
	 * Validate a shared-access ID without accepting booleans, floats, prefixes,
	 * or values that overflow the PHP integer representation.
	 *
	 * @param mixed $value Stored ID.
	 * @return bool
	 */
	private static function strict_positive_id( $value ) {
		if ( ! is_int( $value ) && ! is_string( $value ) ) {
			return false;
		}
		$text = (string) $value;
		if ( ! preg_match( '/\A[1-9][0-9]{0,19}\z/', $text ) ) {
			return false;
		}
		$maximum = (string) PHP_INT_MAX;
		return strlen( $text ) < strlen( $maximum )
			|| ( strlen( $text ) === strlen( $maximum ) && strcmp( $text, $maximum ) <= 0 );
	}

	/**
	 * Check whether a scalar has the accepted nonnegative-ID spelling.
	 *
	 * @param mixed $value Stored ID.
	 * @return bool
	 */
	private static function valid_nonnegative_id( $value ) {
		return is_scalar( $value ) && preg_match( '/^(?:0|[1-9][0-9]{0,19})$/', (string) $value );
	}

	/**
	 * Validate a stored string and its optional byte limit.
	 *
	 * @param mixed    $value Stored scalar.
	 * @param int|null $limit Maximum byte length, or null for no length limit.
	 * @param bool     $nullable Whether null maps to an empty value.
	 * @return string|WP_Error
	 */
	private static function bounded_string( $value, $limit, $nullable ) {
		if ( null === $value && $nullable ) {
			return '';
		}
		if ( ! is_string( $value ) || ( null !== $limit && strlen( $value ) > $limit ) ) {
			return self::privacy_error();
		}
		return $value;
	}

	/**
	 * Validate stored JSON text without re-encoding it.
	 *
	 * @param mixed    $value Stored JSON string.
	 * @param int|null $max_length Maximum byte length, or null for no length limit.
	 * @return string|WP_Error
	 */
	private static function bounded_json( $value, $max_length = null ) {
		if ( null === $value || '' === $value ) {
			return '';
		}
		if ( ! is_string( $value ) || ( null !== $max_length && strlen( $value ) > $max_length ) ) {
			return self::privacy_error();
		}
		json_decode( $value, true );
		if ( JSON_ERROR_NONE !== json_last_error() ) {
			return self::privacy_error();
		}
		return $value;
	}

	/**
	 * Validate the shared-access DATETIME representation without normalizing it.
	 * The all-zero value is retained because it is the schema's legacy default.
	 *
	 * @param mixed $value Stored date.
	 * @return string|WP_Error
	 */
	private static function bounded_shared_access_datetime( $value ) {
		if ( ! is_string( $value ) || ! preg_match( '/\A[0-9]{4}-[0-9]{2}-[0-9]{2} [0-9]{2}:[0-9]{2}:[0-9]{2}\z/', $value ) ) {
			return self::privacy_error();
		}
		if ( '0000-00-00 00:00:00' === $value ) {
			return $value;
		}
		$month  = (int) substr( $value, 5, 2 );
		$day    = (int) substr( $value, 8, 2 );
		$year   = (int) substr( $value, 0, 4 );
		$hour   = (int) substr( $value, 11, 2 );
		$minute = (int) substr( $value, 14, 2 );
		$second = (int) substr( $value, 17, 2 );
		if ( ! checkdate( $month, $day, $year ) || $hour > 23 || $minute > 59 || $second > 59 ) {
			return self::privacy_error();
		}
		return $value;
	}

	/**
	 * Return the text of a validated finite percentage.
	 *
	 * @param mixed $value Stored percentage.
	 * @return string|WP_Error
	 */
	private static function bounded_percentage( $value ) {
		if ( ! is_scalar( $value ) || ! is_numeric( $value ) ) {
			return self::privacy_error();
		}
		$number = (float) $value;
		if ( ! is_finite( $number ) || $number < 0 || $number > 100 ) {
			return self::privacy_error();
		}
		return (string) $value;
	}

	/**
	 * Build one WordPress privacy export item from validated data pairs.
	 *
	 * @param string                                     $group_id Group ID.
	 * @param string                                     $group_label Group label.
	 * @param string                                     $item_id Item ID.
	 * @param array<int,array{name:string,value:string}> $data Data pairs.
	 * @return array<string,mixed>
	 */
	private static function export_item( $group_id, $group_label, $item_id, array $data ) {
		return array(
			'group_id'    => $group_id,
			'group_label' => $group_label,
			'item_id'     => $item_id,
			'data'        => $data,
		);
	}

	/**
	 * Return the completed empty privacy-export result.
	 *
	 * @return array<string,mixed>
	 */
	private static function empty_export() {
		return array(
			'data' => array(),
			'done' => true,
		);
	}

	/**
	 * Return the completed erasure result with no changes.
	 *
	 * @return array<string,mixed>
	 */
	private static function empty_eraser() {
		return array(
			'items_removed'  => false,
			'items_retained' => false,
			'messages'       => array(),
			'done'           => true,
		);
	}

	/**
	 * Keep all failure details server-side and generic for the privacy API.
	 *
	 * @return WP_Error
	 */
	private static function privacy_error() {
		return new WP_Error(
			'free_library_privacy_error',
			__( 'Free Library could not complete this privacy request.', 'free-library' ),
			array( 'status' => 500 )
		);
	}

	/**
	 * Keep runtime verification of WordPress' loosely typed metadata APIs
	 * explicit without making the callback contract depend on their stubs.
	 *
	 * @param mixed $value Value returned by a WordPress metadata API.
	 * @return bool
	 */
	private static function is_boolean_value( $value ) {
		return is_bool( $value );
	}

	/**
	 * Check whether a table identifier is a non-empty string.
	 *
	 * @param mixed $value Candidate table identifier.
	 * @return bool
	 */
	private static function is_non_empty_string_value( $value ) {
		return is_string( $value ) && '' !== $value;
	}
}
