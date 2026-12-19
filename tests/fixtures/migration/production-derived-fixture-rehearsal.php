<?php
/**
 * Synthetic source database for the production-derived fixture sanitizer.
 *
 * Every value in this file is deliberately fake. The fixture exists to prove
 * that the offline sanitizer removes or replaces representative private data;
 * it is not a sample of any deployed installation.
 */

if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI ) {
	throw new RuntimeException( 'This fixture must run through WP-CLI in disposable WordPress.' );
}

require_once '/fixtures/class-free-library-historical-image-marker-fixture.php';

final class Free_Library_Production_Derived_Fixture_Rehearsal {
	private const PRIVATE_DOMAIN = 'private-source.example.test';
	private const PRIVATE_PHRASE = 'SYNTHETIC-PRIVATE-SOURCE-DO-NOT-RETAIN';
	private const PRIVATE_SECRET = 'synthetic-oauth-secret-must-disappear';

	/**
	 * Run the requested synthetic fixture phase.
	 *
	 * @param array<int,string> $arguments WP-CLI positional arguments.
	 * @return void
	 * @throws InvalidArgumentException When the requested phase is not supported.
	 */
	public static function run( array $arguments ): void {
		$phase = getenv( 'FL_FIXTURE_SEED_PHASE' ) ?: ( $arguments[0] ?? '' );
		if ( ! in_array( $phase, array( 'setup', 'assert-source' ), true ) ) {
			throw new InvalidArgumentException( 'Expected setup or assert-source.' );
		}

		Free_Library_Historical_Image_Marker_Fixture::assert_disposable_database();

		if ( 'setup' === $phase ) {
			self::setup();
			self::assert_source();
			WP_CLI::success( 'Synthetic sensitive source fixture prepared.' );
			return;
		}
		self::assert_source();
		WP_CLI::success( 'Synthetic sensitive source fixture verified.' );
	}

	private static function setup(): void {
		Free_Library_Historical_Image_Marker_Fixture::install( array( 'items', 'authors' ) );

		global $wpdb;
		$db = Free_Library_Database::instance();
		add_filter( 'pre_wp_mail', static function() { return false; } );

		$admin = get_user_by( 'id', 1 );
		self::require( $admin instanceof WP_User, 'Synthetic administrator is missing.' );
		$result = wp_update_user(
			array(
				'ID'           => 1,
				'user_email'   => 'ada@' . self::PRIVATE_DOMAIN,
				'user_url'     => 'https://' . self::PRIVATE_DOMAIN . '/people/ada',
				'display_name' => 'Ada Private Researcher',
				'first_name'   => 'Ada',
				'last_name'    => 'Private',
				'description'  => self::PRIVATE_PHRASE . ' user biography',
			)
		);
		self::require( ! is_wp_error( $result ), 'Could not prepare the synthetic private user.' );
		update_user_meta( 1, 'private_phone', '+48 555 010 999' );
		update_user_meta(
			1,
			'free_library_research_profile',
			array(
				'institution' => self::PRIVATE_PHRASE,
				'homepage'    => 'https://' . self::PRIVATE_DOMAIN . '/research',
			)
		);

		$post_id = wp_insert_post(
			array(
				'post_title'   => self::PRIVATE_PHRASE . ' WordPress post',
				'post_content' => 'Confidential synthetic post at ' . self::PRIVATE_DOMAIN,
				'post_status'  => 'private',
			),
			true
		);
		self::require( ! is_wp_error( $post_id ), 'Could not prepare synthetic WordPress content.' );
		add_post_meta( $post_id, 'private_source_path', '/srv/private/research/source.pdf' );
		self::require(
			false !== $wpdb->insert(
				$wpdb->comments,
				array(
					'comment_post_ID'      => $post_id,
					'comment_author'       => 'Private Colleague',
					'comment_author_email' => 'colleague@' . self::PRIVATE_DOMAIN,
					'comment_author_url'   => 'https://' . self::PRIVATE_DOMAIN . '/people/colleague',
					'comment_content'      => self::PRIVATE_PHRASE . ' WordPress comment',
					'comment_approved'     => '1',
				)
			),
			'Could not prepare the synthetic WordPress comment.'
		);

		$authors = $db->get_table_name( 'authors' );
		self::require_table( $authors );
		self::require(
			false !== $wpdb->insert(
				$authors,
				array(
					'name'            => 'Dr Private Author',
					'slug'            => 'private-author',
					'author_type'     => 'network',
					'entity_type'     => 'person',
					'first_name'      => 'Private',
					'last_name'       => 'Author',
					'bio'             => self::PRIVATE_PHRASE . ' author biography',
					'photo_gdrive_id' => '1privateGoogleDrivePhotoId',
					'photo_path'      => '/srv/private/author/photo.jpg',
					'date_created'    => '2024-05-01 12:00:00',
					'date_modified'   => '2024-06-01 12:00:00',
				)
			),
			'Could not prepare the synthetic Library author.'
		);
		$author_id = (int) $wpdb->insert_id;

		$items = $db->get_table_name( 'items' );
		self::require_table( $items );
		$item = array(
			'title'               => self::PRIVATE_PHRASE . ' catalogue title',
			'slug'                => 'private-catalogue-item',
			'description'         => 'Private notes stored at ' . self::PRIVATE_DOMAIN,
			'publisher'           => 'Private Press',
			'thumbnail_gdrive_id' => '1privateGoogleDriveCoverId',
			'author_id'           => $author_id,
			'status'              => 'publish',
			'date_created'        => '2024-05-02 12:00:00',
			'date_modified'       => '2024-06-02 12:00:00',
			'identifier_1'        => '978-0-00-PRIVATE-1',
			'thumbnail_path'      => '/srv/private/library/cover.jpg',
			'visibility'          => 'private',
			'sharing_token'       => 'private-sharing-token-1234567890',
		);
		if ( self::column_exists( $items, 'extra_data' ) ) {
			$item['extra_data'] = wp_json_encode(
				array(
					'cover_derivatives' => array(
						'source_path' => '/srv/private/library/cover-original.jpg',
						'source_hash' => hash( 'sha256', 'private-cover' ),
					),
					'private_note' => self::PRIVATE_PHRASE,
				)
			);
		}
		self::require( false !== $wpdb->insert( $items, $item ), 'Could not prepare the synthetic Library item.' );
		$item_id = (int) $wpdb->insert_id;
		update_user_meta( 1, '_free_library_bookmarks', array( $item_id ) );
		update_user_meta( 1, '_free_library_profile_visibility', 'private' );
		update_user_meta( 1, '_free_library_profile_sharing_token', 'private-profile-sharing-token' );

		$versions = $db->get_table_name( 'item_versions' );
		self::require_table( $versions );
		self::require(
			false !== $wpdb->insert(
				$versions,
				array(
					'item_id'           => $item_id,
					'author_id'         => $author_id,
					'file_type'         => 'pdf',
					'source_type'       => 'google_drive',
					'source_value'      => '1privateGoogleDriveDocumentId',
					'original_filename' => 'private-research-document.pdf',
					'language_code'     => 'en',
					'version_role'      => 'main',
					'is_primary'        => 1,
					'date_created'      => '2024-05-02 12:00:00',
				)
			),
			'Could not prepare the synthetic Library version.'
		);
		$version_id = (int) $wpdb->insert_id;

		$comments = $db->get_table_name( 'comments' );
		self::require_table( $comments );
		self::require(
			false !== $wpdb->insert(
				$comments,
				array(
					'item_id'      => $item_id,
					'user_id'      => 1,
					'content'      => self::PRIVATE_PHRASE . ' Library comment',
					'type'         => 'comment',
					'status'       => 'approved',
					'date_created' => '2024-05-03 12:00:00',
				)
			),
			'Could not prepare the synthetic Library comment.'
		);

		$annotations = $db->get_table_name( 'reading_annotations' );
		self::require_table( $annotations );
		self::require(
			false !== $wpdb->insert(
				$annotations,
				array(
					'user_id'         => 1,
					'item_id'         => $item_id,
					'version_id'      => $version_id,
					'format'          => 'pdf',
					'annotation_type' => 'highlight',
					'locator_json'    => wp_json_encode( array( 'page' => 17, 'private_locator' => self::PRIVATE_PHRASE ) ),
					'selected_text'   => self::PRIVATE_PHRASE . ' highlighted quotation',
					'note'            => 'Private research note at ' . self::PRIVATE_DOMAIN,
					'color'           => 'yellow',
					'visibility'      => 'private',
					'sort_key'        => 'pdf:00000017',
					'created_at'      => '2024-05-04 12:00:00',
					'updated_at'      => '2024-05-04 12:00:00',
				)
			),
			'Could not prepare the synthetic reading annotation.'
		);

		$private_table = $wpdb->prefix . 'private_plugin_payload';
		self::assert_identifier( $private_table );
		self::require(
			false !== $wpdb->query( "CREATE TABLE `{$private_table}` (id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT, private_value TEXT NOT NULL, PRIMARY KEY (id)) ENGINE=InnoDB" ),
			'Could not prepare the unrelated synthetic plugin table.'
		);
		self::require(
			false !== $wpdb->insert( $private_table, array( 'private_value' => self::PRIVATE_PHRASE . ' unrelated plugin data' ) ),
			'Could not seed the unrelated synthetic plugin table.'
		);

		update_option( 'free_library_encryption_key', self::PRIVATE_SECRET, false );
		update_option( 'free_library_google_drive_refresh_token', 'private-refresh-token', false );
		update_option( 'free_library_external_media_cleanup_queue', array( 'private-drive-id' => array( 'queued_at' => time() ) ), false );
		update_option( 'free_library_google_refresh_lock_drive', 'private-lock-owner', false );
		update_option( 'unrelated_private_plugin_option', self::PRIVATE_PHRASE, false );
	}

	private static function assert_source(): void {
		global $wpdb;
		$db = Free_Library_Database::instance();
		self::require( self::PRIVATE_SECRET === get_option( 'free_library_encryption_key' ), 'Synthetic source secret is missing.' );
		self::require( self::table_exists( $wpdb->prefix . 'private_plugin_payload' ), 'Synthetic unrelated plugin table is missing.' );
		self::require( 1 === (int) $wpdb->get_var( $wpdb->prepare( "SELECT COUNT(*) FROM `{$db->get_table_name( 'items' )}` WHERE title LIKE %s", '%' . $wpdb->esc_like( self::PRIVATE_PHRASE ) . '%' ) ), 'Synthetic private catalogue row is missing.' );
		self::require( 1 === (int) $wpdb->get_var( "SELECT COUNT(*) FROM `{$wpdb->users}` WHERE user_email LIKE '%@" . self::PRIVATE_DOMAIN . "'" ), 'Synthetic private user is missing.' );
	}

	private static function require_table( string $table ): void {
		self::require( self::table_exists( $table ), "Required fixture table is missing: {$table}." );
	}

	private static function table_exists( string $table ): bool {
		global $wpdb;
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	private static function column_exists( string $table, string $column ): bool {
		global $wpdb;
		return (bool) $wpdb->get_var( $wpdb->prepare( "SHOW COLUMNS FROM `{$table}` LIKE %s", $wpdb->esc_like( $column ) ) );
	}

	private static function assert_identifier( string $identifier ): void {
		if ( ! preg_match( '/^[A-Za-z0-9_]+$/', $identifier ) ) {
			throw new RuntimeException( 'Synthetic fixture generated an unsafe identifier.' );
		}
	}

	private static function require( bool $condition, string $message ): void {
		if ( ! $condition ) {
			throw new RuntimeException( $message );
		}
	}
}

Free_Library_Production_Derived_Fixture_Rehearsal::run( array_slice( $argv ?? array(), 1 ) );
