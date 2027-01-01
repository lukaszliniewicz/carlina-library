<?php
/**
 * Free Library database access.
 *
 * @package FreeLibrary
 */

/**
 * Free Library database table, schema, and type lookup contracts.
 *
 * @phpstan-type ReadingWorkspaceSchemaStatus array{
 *     progress_table: bool,
 *     annotations_table: bool,
 *     tags_column: bool,
 *     sort_key_column: bool,
 *     item_location_index: bool,
 *     ready: bool
 * }
 * @phpstan-type VersionTocSchemaStatus array{
 *     table: bool,
 *     columns: bool,
 *     primary_key: bool,
 *     ready: bool,
 *     probe_failed: bool
 * }
 * @phpstan-type VersionTocAuthorsSchemaStatus array{
 *     table: bool,
 *     columns: bool,
 *     ready: bool,
 *     probe_failed: bool
 * }
 * @phpstan-type DatabaseMetadataRow array<array-key, mixed>|object
 */
class Free_Library_Database {

	/**
	 * The shared database service instance.
	 *
	 * @var self|null
	 */
	private static ?self $instance    = null;
	const SHARED_ACCESS_STAGING_INDEX = 'free_library_entity_user_unique_v2';

	/**
	 * Return the shared database service instance.
	 *
	 * @return self The shared instance.
	 */
	public static function instance(): self {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	/**
	 * Keep construction inert; database work starts in explicit methods.
	 */
	private function __construct() {
	}

	/**
	 * Resolve a known Free Library table key.
	 *
	 * @param mixed $name Table mapping key.
	 * @return string|null The mapped table name, or null for an unknown key.
	 */
	public function get_table_name( $name ): ?string {
		global $wpdb;
		$tables = array(
			'items'                     => $wpdb->prefix . 'free_library_items',
			'terms'                     => $wpdb->prefix . 'free_library_terms',
			'term_relationships'        => $wpdb->prefix . 'free_library_term_relationships',
			'authors'                   => $wpdb->prefix . 'free_library_authors',
			'comments'                  => $wpdb->prefix . 'free_library_comments',
			'collections'               => $wpdb->prefix . 'free_library_collections',
			'collection_relationships'  => $wpdb->prefix . 'free_library_collection_relationships',
			'item_author_relationships' => $wpdb->prefix . 'free_library_item_author_relationships',
			'item_versions'             => $wpdb->prefix . 'free_library_item_versions',
			'version_tocs'              => $wpdb->prefix . 'free_library_version_tocs',
			'version_toc_authors'       => $wpdb->prefix . 'free_library_version_toc_authors',
			'version_toc_entries'       => $wpdb->prefix . 'free_library_version_toc_entries',
			'version_toc_contributions' => $wpdb->prefix . 'free_library_version_toc_contributions',
			'origins'                   => $wpdb->prefix . 'free_library_origins',
			'derived_editions'          => $wpdb->prefix . 'free_library_derived_editions',
			'recording_parts'           => $wpdb->prefix . 'free_library_recording_parts',
			'item_localizations'        => $wpdb->prefix . 'free_library_item_localizations',
			'item_localization_versions' => $wpdb->prefix . 'free_library_item_localization_versions',
			'item_localization_suggestions' => $wpdb->prefix . 'free_library_item_localization_suggestions',
			'translation_runs'          => $wpdb->prefix . 'free_library_translation_runs',
			'translation_batches'       => $wpdb->prefix . 'free_library_translation_batches',
			'check_runs'         => $wpdb->prefix . 'free_library_check_runs',
			'check_works'        => $wpdb->prefix . 'free_library_check_works',
			'translation_run_units'     => $wpdb->prefix . 'free_library_translation_run_units',
			'youtube_caption_bindings'  => $wpdb->prefix . 'free_library_youtube_caption_bindings',
			'youtube_caption_sagas'     => $wpdb->prefix . 'free_library_youtube_caption_sagas',
			'lms_projection_revisions'  => $wpdb->prefix . 'free_library_lms_projection_revisions',
			'lms_subtitle_revisions'    => $wpdb->prefix . 'free_library_lms_subtitle_revisions',
			// The shared content-language registry keeps its compatibility name: the
			// host plugin reads the same table on organisation installations and
			// live data lives there. A neutral rename needs a coordinated dual-read
			// migration (LIB-R-215, LIB-R-263, LIB-R-606), not a default change.
			'content_languages'         => $wpdb->prefix . 'iarf_content_languages',
			'author_aliases'            => $wpdb->prefix . 'free_library_author_aliases',
			'author_identifiers'        => $wpdb->prefix . 'free_library_author_identifiers',
			'author_addresses'          => $wpdb->prefix . 'free_library_author_addresses',
			'author_lookups'            => $wpdb->prefix . 'free_library_author_lookups',
			'item_relations'            => $wpdb->prefix . 'free_library_item_relations',
			'shared_access'             => $wpdb->prefix . 'free_library_shared_access',
			'share_notifications'       => $wpdb->prefix . 'free_library_share_notifications',
			'reading_progress'          => $wpdb->prefix . 'free_library_reading_progress',
			'reading_annotations'       => $wpdb->prefix . 'free_library_reading_annotations',
			'app_connections'           => $wpdb->prefix . 'free_library_app_connections',
			'app_positions'             => $wpdb->prefix . 'free_library_app_positions',
			'document_fingerprints'     => $wpdb->prefix . 'free_library_document_fingerprints',
			'stored_files'              => $wpdb->prefix . 'free_library_stored_files',
			'stored_file_uses'          => $wpdb->prefix . 'free_library_stored_file_uses',
			'share_links'               => $wpdb->prefix . 'free_library_share_links',
			'invitations'               => $wpdb->prefix . 'free_library_invitations',
		);
		return isset( $tables[ $name ] ) ? $tables[ $name ] : null;
	}

	/**
	 * Create the mapped plugin tables and return shared-index readiness.
	 *
	 * @return bool Whether the shared-access uniqueness contract is ready.
	 */
	public function create_tables(): bool {
		global $wpdb;
		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}

		$charset_collate = $wpdb->get_charset_collate();

		$table_items = $this->get_table_name( 'items' );
		$sql_items   = "CREATE TABLE $table_items (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            parent_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            translation_group_id CHAR(36) DEFAULT NULL,
            language_code VARCHAR(35) DEFAULT 'en',
            content_revision BIGINT(20) UNSIGNED NOT NULL DEFAULT 1,
            title TEXT NOT NULL,
            slug VARCHAR(255) NOT NULL,
            description LONGTEXT,
            date_display VARCHAR(255),
            date_start DATETIME,
            date_end DATETIME,
            youtube_privacy VARCHAR(20) NOT NULL DEFAULT 'unlisted',
            author_id BIGINT(20) UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            date_created DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            date_modified DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            item_author TEXT,
            is_recommendation TINYINT(1) NOT NULL DEFAULT 0,
            is_unlisted TINYINT(1) NOT NULL DEFAULT 0,
            post_to_activity TINYINT(1) NOT NULL DEFAULT 0,
            tags TEXT,
            thumbnail_path TEXT,
            og_image_path TEXT,
            access_level VARCHAR(30) NOT NULL DEFAULT 'default',
            submission_reason TEXT,
            menu_order INT(11) NOT NULL DEFAULT 0,
            " . self::generic_item_columns_ddl() . "visibility VARCHAR(20) DEFAULT 'public',
            sharing_token VARCHAR(64) DEFAULT NULL,
            localization_source_hash CHAR(64) DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug),
            UNIQUE KEY sharing_token (sharing_token),
            KEY status (status),
            KEY parent_id (parent_id),
            KEY translation_group_id (translation_group_id),
            KEY date_start (date_start),
            KEY is_recommendation (is_recommendation),
            KEY is_unlisted (is_unlisted),
            KEY access_level (access_level),
            KEY catalogue_listing (status, parent_id, is_unlisted, date_created)
        ) $charset_collate;";
		dbDelta( $sql_items );

		$table_item_author_relationships = $this->get_table_name( 'item_author_relationships' );
		$sql_item_author_relationships   = "CREATE TABLE $table_item_author_relationships (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            author_id BIGINT(20) UNSIGNED NOT NULL,
            author_role VARCHAR(20) NOT NULL DEFAULT 'author',
            display_name VARCHAR(255) DEFAULT NULL,
            sort_order INT(11) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY item_author_role (item_id, author_id, author_role),
            KEY item_id (item_id),
            KEY author_id (author_id),
            KEY item_sort (item_id, sort_order, id)
        ) $charset_collate;";
		dbDelta( $sql_item_author_relationships );
		$this->ensure_author_role_index();

		$table_authors = $this->get_table_name( 'authors' );
		$sql_authors   = "CREATE TABLE $table_authors (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            name VARCHAR(255) NOT NULL,
            slug VARCHAR(255) NOT NULL,
            author_type VARCHAR(20) NOT NULL DEFAULT 'network',
            entity_type VARCHAR(20) NOT NULL DEFAULT 'person',
            is_structured TINYINT(1) NOT NULL DEFAULT 0,
            honorific_prefix VARCHAR(50),
            first_name VARCHAR(100),
            middle_name VARCHAR(100),
            last_name_prefix VARCHAR(50),
            last_name VARCHAR(100),
            honorific_suffix VARCHAR(50),
            date_of_birth VARCHAR(20),
            date_of_death VARCHAR(20),
            network_user_id BIGINT(20) UNSIGNED DEFAULT 0,
            bio LONGTEXT,
            override_bio TINYINT(1) NOT NULL DEFAULT 0,
            photo_path TEXT,
            og_photo_path TEXT,
            override_photo TINYINT(1) NOT NULL DEFAULT 0,
            certainty VARCHAR(20) NOT NULL DEFAULT 'printed',
            certainty_note TEXT NULL,
            borrowed LONGTEXT DEFAULT NULL,
            date_created DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            date_modified DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY (id),
            KEY name_index (name),
            KEY last_name_index (last_name),
            KEY network_user_id (network_user_id),
            UNIQUE KEY slug (slug)
        ) $charset_collate;";
		dbDelta( $sql_authors );

		$table_aliases = $this->get_table_name( 'author_aliases' );
		$sql_aliases   = "CREATE TABLE $table_aliases (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            author_id BIGINT(20) UNSIGNED NOT NULL,
            alias_name VARCHAR(255) NOT NULL,
            type VARCHAR(50) NOT NULL DEFAULT 'pseudonym',
            PRIMARY KEY (id),
            KEY author_id (author_id),
            KEY alias_name (alias_name)
        ) $charset_collate;";
		dbDelta( $sql_aliases );

		// A person's identifiers elsewhere, and the addresses of records that
		// were merged into another (ADR-0207).
		$table_identifiers = $this->get_table_name( 'author_identifiers' );
		$sql_identifiers   = "CREATE TABLE $table_identifiers (
            author_id BIGINT(20) UNSIGNED NOT NULL,
            scheme VARCHAR(20) NOT NULL,
            value VARCHAR(64) NOT NULL,
            date_created DATETIME NOT NULL,
            PRIMARY KEY (author_id,scheme),
            KEY scheme_value (scheme,value)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_identifiers );

		$table_addresses = $this->get_table_name( 'author_addresses' );
		$sql_addresses   = "CREATE TABLE $table_addresses (
            slug VARCHAR(255) NOT NULL,
            author_id BIGINT(20) UNSIGNED NOT NULL,
            date_created DATETIME NOT NULL,
            PRIMARY KEY (slug),
            KEY author_id (author_id)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_addresses );

		// What was taken from Wikimedia for a person, and what is still only suggested (ADR-0228).
		$table_author_lookups = $this->get_table_name( 'author_lookups' );
		$sql_author_lookups   = "CREATE TABLE $table_author_lookups (
            author_id BIGINT(20) UNSIGNED NOT NULL,
            state VARCHAR(20) NOT NULL DEFAULT 'waiting',
            found LONGTEXT DEFAULT NULL,
            looked_at DATETIME NOT NULL,
            try_again_at DATETIME DEFAULT NULL,
            PRIMARY KEY (author_id)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_author_lookups );

		$table_terms = $this->get_table_name( 'terms' );
		$sql_terms   = "CREATE TABLE $table_terms (
            term_id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            taxonomy VARCHAR(32) NOT NULL,
            name VARCHAR(200) NOT NULL,
            slug VARCHAR(200) NOT NULL,
            " . self::type_term_columns_ddl() . "description LONGTEXT,
            parent BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            media_type VARCHAR(20) NOT NULL DEFAULT 'document',
            allowed_formats TEXT,
            allowed_roles TEXT,
            is_subsidiary TINYINT(1) NOT NULL DEFAULT 0,
            show_in_catalogue TINYINT(1) NOT NULL DEFAULT 1,
            PRIMARY KEY (term_id),
            UNIQUE KEY taxonomy_slug (taxonomy, slug),
            KEY taxonomy (taxonomy)
        ) $charset_collate;";
		dbDelta( $sql_terms );

		$table_term_relationships = $this->get_table_name( 'term_relationships' );
		$sql_term_relationships   = "CREATE TABLE $table_term_relationships (
            item_id BIGINT(20) UNSIGNED NOT NULL,
            term_id BIGINT(20) UNSIGNED NOT NULL,
            PRIMARY KEY (item_id, term_id),
            KEY term_id (term_id)
        ) $charset_collate;";
		dbDelta( $sql_term_relationships );

		$table_comments = $this->get_table_name( 'comments' );
		$sql_comments   = "CREATE TABLE $table_comments (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            content TEXT NOT NULL,
            type VARCHAR(20) NOT NULL DEFAULT 'comment',
            rating TINYINT(1) UNSIGNED DEFAULT 0,
            parent_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            status VARCHAR(20) NOT NULL DEFAULT 'approved',
            date_created DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY (id),
            KEY item_id (item_id),
            KEY user_id (user_id),
            KEY parent_id (parent_id)
        ) $charset_collate;";
		dbDelta( $sql_comments );

		$table_collections = $this->get_table_name( 'collections' );
		$sql_collections   = "CREATE TABLE $table_collections (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            bp_group_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            parent_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            term_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            title TEXT NOT NULL,
            slug VARCHAR(255) NOT NULL,
            description LONGTEXT,
            display_mode VARCHAR(20) NOT NULL DEFAULT 'items',
            author_id BIGINT(20) UNSIGNED NOT NULL,
            visibility VARCHAR(20) DEFAULT 'public',
            sharing_token VARCHAR(64) DEFAULT NULL,
            date_created DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            date_modified DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY slug (slug),
            UNIQUE KEY sharing_token (sharing_token),
            KEY bp_group_id (bp_group_id),
            KEY term_id (term_id),
            KEY parent_id (parent_id)
        ) $charset_collate;";
		dbDelta( $sql_collections );

		$table_collection_relationships = $this->get_table_name( 'collection_relationships' );
		$sql_collection_relationships   = "CREATE TABLE $table_collection_relationships (
            collection_id BIGINT(20) UNSIGNED NOT NULL,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            PRIMARY KEY (collection_id, item_id),
            KEY item_id (item_id)
        ) $charset_collate;";
		dbDelta( $sql_collection_relationships );

		$table_shared_access = $this->get_table_name( 'shared_access' );
		$sql_shared_access   = "CREATE TABLE $table_shared_access (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            entity_type VARCHAR(20) NOT NULL,
            entity_id BIGINT(20) UNSIGNED NOT NULL,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            date_shared DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY (id),
            KEY entity (entity_type, entity_id),
            KEY user_id (user_id)
        ) $charset_collate;";
		dbDelta( $sql_shared_access );

		$table_share_notifications = $this->get_table_name( 'share_notifications' );
		$sql_share_notifications   = "CREATE TABLE $table_share_notifications (
            id BIGINT(20) UNSIGNED NOT NULL,
            sender_id BIGINT(20) UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            state VARCHAR(16) NOT NULL DEFAULT 'pending',
            attempts SMALLINT UNSIGNED NOT NULL DEFAULT 0,
            next_attempt_at DATETIME NOT NULL,
            lease_token VARCHAR(64) NULL,
            lease_until DATETIME NULL,
            email_status VARCHAR(16) NOT NULL DEFAULT 'pending',
            in_app_status VARCHAR(16) NOT NULL DEFAULT 'pending',
            push_status VARCHAR(16) NOT NULL DEFAULT 'pending',
            PRIMARY KEY (id),
            KEY due (state, next_attempt_at)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_share_notifications );

		$table_versions = $this->get_table_name( 'item_versions' );
		$sql_versions   = "CREATE TABLE $table_versions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            author_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            file_type VARCHAR(50) NOT NULL,
            source_type VARCHAR(20),
            source_value TEXT,
            is_encrypted TINYINT(1) NOT NULL DEFAULT 0,
            original_filename TEXT,
            language_code VARCHAR(35),
            variant_label VARCHAR(100),
            version_role VARCHAR(30) DEFAULT 'main',
            is_primary TINYINT(1) DEFAULT 0,
            timeline_group VARCHAR(64) NOT NULL DEFAULT 'original',
            source_version_id BIGINT(20) UNSIGNED DEFAULT NULL,
            source_metadata LONGTEXT,
            readiness_status VARCHAR(20) NOT NULL DEFAULT 'ready',
            playback_compatible TINYINT(1) NOT NULL DEFAULT 0,
            provider_managed TINYINT(1) NOT NULL DEFAULT 0,
            source_hash CHAR(64) DEFAULT NULL,
            date_created DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY (id),
            KEY item_id (item_id),
            KEY item_role_language (item_id, version_role, language_code),
            KEY item_timeline (item_id, timeline_group),
            KEY source_version_id (source_version_id),
            KEY author_id (author_id),
            KEY date_created (date_created),
            KEY staged_owner_created (item_id, author_id, date_created)
        ) $charset_collate;";
		dbDelta( $sql_versions );

		// One row per media version. Draft and published snapshots are kept
		// together so a review never races a later extraction into replacing
		// the approved navigation tree.
		$table_version_tocs = $this->get_table_name( 'version_tocs' );
		$sql_version_tocs   = "CREATE TABLE $table_version_tocs (
            version_id BIGINT(20) UNSIGNED NOT NULL,
            content_revision BIGINT(20) UNSIGNED NOT NULL DEFAULT 1,
            draft_json LONGTEXT,
            draft_source_kind VARCHAR(32),
            draft_source_fingerprint CHAR(64),
            draft_content_hash CHAR(64),
            draft_warnings_json LONGTEXT,
            draft_updated_by BIGINT(20) UNSIGNED,
            draft_updated_at DATETIME,
            published_json LONGTEXT,
            published_source_kind VARCHAR(32),
            published_source_fingerprint CHAR(64),
            published_content_hash CHAR(64),
            published_by BIGINT(20) UNSIGNED,
            published_at DATETIME,
            date_created DATETIME NOT NULL,
            date_modified DATETIME NOT NULL,
            PRIMARY KEY (version_id),
            KEY draft_updated_by (draft_updated_by),
            KEY published_by (published_by)
        ) $charset_collate;";
		dbDelta( $sql_version_tocs );

		// Normalized canonical TOC-author relations. The TOC JSON remains
		// the presentation/source structure; this table exists only so
		// author_id references are queryable without parsing JSON. Draft
		// and published states are kept as separate row sets so public
		// discovery can prefer the published snapshot.
		$table_version_toc_authors = $this->get_table_name( 'version_toc_authors' );
		$sql_version_toc_authors   = "CREATE TABLE $table_version_toc_authors (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            version_id BIGINT(20) UNSIGNED NOT NULL,
            toc_entry_id VARCHAR(64) NOT NULL,
            author_id BIGINT(20) UNSIGNED NOT NULL,
            author_role VARCHAR(32) NOT NULL DEFAULT 'author',
            entry_state VARCHAR(16) NOT NULL DEFAULT 'published',
            display_name VARCHAR(300) DEFAULT NULL,
            date_created DATETIME NOT NULL,
            date_modified DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY version_state_entry_author_role (version_id, entry_state, toc_entry_id, author_id, author_role),
            KEY version_state (version_id, entry_state),
            KEY author_state (author_id, entry_state)
        ) $charset_collate;";
		dbDelta( $sql_version_toc_authors );

		// One row for each published contents entry, to search by (ADR-0203). A
		// copy that can be made again; page_label holds what an entry may hold.
		$table_version_toc_entries = $this->get_table_name( 'version_toc_entries' );
		$sql_version_toc_entries   = "CREATE TABLE $table_version_toc_entries (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            version_id BIGINT(20) UNSIGNED NOT NULL,
            toc_entry_id VARCHAR(64) NOT NULL,
            position INT(10) UNSIGNED NOT NULL,
            label VARCHAR(500) NOT NULL,
            names TEXT NOT NULL,
            page INT(10) UNSIGNED DEFAULT NULL,
            page_label VARCHAR(100) DEFAULT NULL,
            content_hash CHAR(64) NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY version_entry (version_id, toc_entry_id),
            KEY version_position (version_id, position)
        ) $charset_collate;";
		dbDelta( $sql_version_toc_entries );

		// What an entry of one list is, and which entries are printings of one
		// work (ADR-0208). Said by editors, so it cannot be made again.
		$table_contributions = $this->get_table_name( 'version_toc_contributions' );
		$sql_contributions   = "CREATE TABLE $table_contributions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            version_id BIGINT(20) UNSIGNED NOT NULL,
            toc_entry_id VARCHAR(64) NOT NULL,
            genre VARCHAR(20) NOT NULL DEFAULT '',
            work_id BIGINT(20) UNSIGNED DEFAULT NULL,
            date_created DATETIME NOT NULL,
            date_modified DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY version_entry (version_id, toc_entry_id),
            KEY work_id (work_id)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_contributions );

		// Where a file or an item's details came from (ADR-0204). Written once;
		// a row has a version or an item, never both.
		$table_origins = $this->get_table_name( 'origins' );
		$sql_origins   = "CREATE TABLE $table_origins (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED DEFAULT NULL,
            version_id BIGINT(20) UNSIGNED DEFAULT NULL,
            route VARCHAR(20) NOT NULL,
            place VARCHAR(255) NOT NULL DEFAULT '',
            name VARCHAR(512) NOT NULL DEFAULT '',
            user_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            arrived_at DATETIME NOT NULL,
            size_bytes BIGINT(20) UNSIGNED DEFAULT NULL,
            content_hash VARCHAR(80) DEFAULT NULL,
            facts LONGTEXT,
            found_later TINYINT(1) NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            KEY item_id (item_id),
            KEY version_id (version_id)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_origins );

		// What a program made of a file, and how (ADR-0209). One row for each
		// version that is such an edition.
		$table_editions = $this->get_table_name( 'derived_editions' );
		$sql_editions   = "CREATE TABLE $table_editions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            version_id BIGINT(20) UNSIGNED NOT NULL,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            request_hash CHAR(64) NOT NULL,
            kind VARCHAR(20) NOT NULL,
            source_version_id BIGINT(20) UNSIGNED NOT NULL,
            source_format VARCHAR(20) NOT NULL DEFAULT '',
            source_hash VARCHAR(80) NOT NULL,
            content_hash VARCHAR(80) NOT NULL,
            size_bytes BIGINT(20) UNSIGNED NOT NULL,
            tool VARCHAR(100) NOT NULL,
            tool_version VARCHAR(50) NOT NULL DEFAULT '',
            model VARCHAR(200) NOT NULL DEFAULT '',
            voice VARCHAR(200) NOT NULL DEFAULT '',
            settings LONGTEXT,
            made_at DATETIME DEFAULT NULL,
            brought_at DATETIME NOT NULL,
            brought_by BIGINT(20) UNSIGNED NOT NULL,
            brought_through VARCHAR(10) NOT NULL,
            published_at DATETIME DEFAULT NULL,
            published_by BIGINT(20) UNSIGNED DEFAULT NULL,
            published_through VARCHAR(10) DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY version_id (version_id),
            UNIQUE KEY request_hash (request_hash),
            KEY item_content (item_id, content_hash)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_editions );

		// The files of a recording, in order (ADR-0238). One of them is the
		// version that the item shows; the others have the state `part`.
		$table_parts = $this->get_table_name( 'recording_parts' );
		$sql_parts   = "CREATE TABLE $table_parts (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            recording_id BIGINT(20) UNSIGNED NOT NULL,
            version_id BIGINT(20) UNSIGNED NOT NULL,
            position INT(10) UNSIGNED NOT NULL,
            duration DECIMAL(12,3) NOT NULL DEFAULT 0.000,
            title VARCHAR(300) NOT NULL DEFAULT '',
            chapters LONGTEXT,
            PRIMARY KEY (id),
            UNIQUE KEY version_id (version_id),
            KEY recording (recording_id, position)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_parts );

		$table_languages = $this->get_table_name( 'content_languages' );
		$sql_languages   = "CREATE TABLE $table_languages (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            language_code VARCHAR(35) NOT NULL,
            english_name VARCHAR(100) NOT NULL,
            native_name VARCHAR(100) NOT NULL,
            text_direction VARCHAR(3) NOT NULL DEFAULT 'ltr',
            enabled TINYINT(1) NOT NULL DEFAULT 1,
            sort_order INT(11) NOT NULL DEFAULT 0,
            is_default TINYINT(1) NOT NULL DEFAULT 0,
            youtube_code VARCHAR(10) NOT NULL DEFAULT '',
            date_created DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
            date_modified DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP ON UPDATE CURRENT_TIMESTAMP,
            PRIMARY KEY (id),
            UNIQUE KEY language_code (language_code),
            KEY enabled_sort (enabled, sort_order, language_code)
        ) $charset_collate;";
		dbDelta( $sql_languages );

		$table_localizations = $this->get_table_name( 'item_localizations' );
		$sql_localizations   = "CREATE TABLE $table_localizations (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            language_code VARCHAR(35) NOT NULL,
            title TEXT NOT NULL,
            description LONGTEXT,
            workflow_status VARCHAR(20) NOT NULL DEFAULT 'draft',
            source_hash CHAR(64) NOT NULL,
            is_stale TINYINT(1) NOT NULL DEFAULT 0,
            provenance VARCHAR(32) NOT NULL DEFAULT 'manual',
            managed_by VARCHAR(20) NOT NULL DEFAULT 'library',
            external_source_id VARCHAR(191) DEFAULT NULL,
            content_revision BIGINT(20) UNSIGNED NOT NULL DEFAULT 1,
            translator_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            reviewer_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            published_title TEXT,
            published_description LONGTEXT,
            published_source_hash CHAR(64) DEFAULT NULL,
            published_revision BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            published_at DATETIME DEFAULT NULL,
            working_written_as VARCHAR(6) DEFAULT NULL,
            working_unit_hashes TEXT DEFAULT NULL,
            published_mode VARCHAR(6) DEFAULT NULL,
            published_unit_hashes TEXT DEFAULT NULL,
            published_version_id BIGINT(20) UNSIGNED DEFAULT NULL,
            handed_in LONGTEXT DEFAULT NULL,
            returned LONGTEXT DEFAULT NULL,
            date_created DATETIME NOT NULL,
            date_modified DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY item_language (item_id, language_code),
            KEY workflow_status (workflow_status),
            KEY managed_source (managed_by, external_source_id),
            KEY language_state (language_code, published_mode)
        ) $charset_collate;";
		dbDelta( $sql_localizations );

		// Every publication is kept. Rows are append-only: a new publication
		// closes the live row through replaced_at and inserts its successor.
		$table_localization_versions = $this->get_table_name( 'item_localization_versions' );
		$sql_localization_versions   = "CREATE TABLE $table_localization_versions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            language_code VARCHAR(35) NOT NULL,
            title TEXT NOT NULL,
            description LONGTEXT,
            unit_hashes TEXT DEFAULT NULL,
            source_hash CHAR(64) NOT NULL,
            mode VARCHAR(10) NOT NULL,
            written_by BIGINT(20) UNSIGNED DEFAULT NULL,
            accepted_by BIGINT(20) UNSIGNED DEFAULT NULL,
            accepted_at DATETIME DEFAULT NULL,
            accepted_via VARCHAR(6) DEFAULT NULL,
            published_by BIGINT(20) UNSIGNED DEFAULT NULL,
            published_at DATETIME NOT NULL,
            replaced_at DATETIME DEFAULT NULL,
            machine_check LONGTEXT DEFAULT NULL,
            worker VARCHAR(80) DEFAULT NULL,
            PRIMARY KEY (id),
            KEY item (item_id, language_code, id)
        ) $charset_collate;";
		dbDelta( $sql_localization_versions );

		// Readers' suggestions on a published localization (review contract
		// section 7.6). A suggestion never changes a translation by itself;
		// an editor decides it through the review routes.
		$table_localization_suggestions = $this->get_table_name( 'item_localization_suggestions' );
		$sql_localization_suggestions   = "CREATE TABLE $table_localization_suggestions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            kind VARCHAR(32) NOT NULL,
            language_code VARCHAR(35) NOT NULL,
            passage_key VARCHAR(191) NOT NULL,
            fingerprint CHAR(64) NOT NULL,
            text LONGTEXT NOT NULL,
            text_hash CHAR(64) NOT NULL,
            note TEXT NOT NULL,
            state VARCHAR(10) NOT NULL DEFAULT 'open',
            base_text LONGTEXT DEFAULT NULL,
            suggested_by BIGINT(20) UNSIGNED NOT NULL,
            by_via VARCHAR(6) NOT NULL DEFAULT 'person',
            created_at DATETIME NOT NULL,
            decided_by BIGINT(20) UNSIGNED DEFAULT NULL,
            decided_via VARCHAR(6) DEFAULT NULL,
            decided_at DATETIME DEFAULT NULL,
            decided_note TEXT DEFAULT NULL,
            PRIMARY KEY (id),
            KEY queue (language_code, state, item_id),
            KEY item_language (item_id, language_code),
            KEY person_hour (suggested_by, created_at),
            KEY person_passage (suggested_by, item_id, language_code, passage_key, state, text_hash)
        ) $charset_collate;";
		dbDelta( $sql_localization_suggestions );

		$table_translation_runs = $this->get_table_name( 'translation_runs' );
		$sql_translation_runs   = "CREATE TABLE $table_translation_runs (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            run_key CHAR(36) NOT NULL,
            owner_user_id BIGINT(20) UNSIGNED NOT NULL,
            kind VARCHAR(64) NOT NULL,
            target_language VARCHAR(35) NOT NULL,
            options_json LONGTEXT NOT NULL,
            idempotency_key CHAR(64) NOT NULL,
            request_fingerprint CHAR(64) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'open',
            counts_json LONGTEXT NOT NULL,
            units_json LONGTEXT NOT NULL,
            protocol_hash CHAR(64) NOT NULL,
            checks_voided VARCHAR(20) DEFAULT NULL,
            checks_recorded TINYINT(1) NOT NULL DEFAULT 0,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY run_key (run_key),
            UNIQUE KEY owner_idempotency (owner_user_id, idempotency_key)
        ) $charset_collate;";
		dbDelta( $sql_translation_runs );

		$table_translation_batches = $this->get_table_name( 'translation_batches' );
		$sql_translation_batches   = "CREATE TABLE $table_translation_batches (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            run_id BIGINT(20) UNSIGNED NOT NULL,
            sequence INT(10) UNSIGNED NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            units_json LONGTEXT NOT NULL,
            lease_token_hash CHAR(64) DEFAULT NULL,
            lease_expires_at DATETIME DEFAULT NULL,
            attempt_count INT(10) UNSIGNED NOT NULL DEFAULT 0,
            submission_fingerprint CHAR(64) DEFAULT NULL,
            submitting_since DATETIME DEFAULT NULL,
            next_batch_id BIGINT(20) UNSIGNED DEFAULT NULL,
            next_lease_token_hash CHAR(64) DEFAULT NULL,
            reply_json LONGTEXT DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY run_sequence (run_id, sequence),
            KEY run_status (run_id, status)
        ) $charset_collate;";
		dbDelta( $sql_translation_batches );

		$this->create_source_check_tables( $charset_collate );
		$this->create_share_links_table( $charset_collate );
		$this->create_invitations_table( $charset_collate );

		// One row per unit of one item's field: the run's finest state. State
		// is pending, leased or problem until the unit ends, then the ending.
		$table_translation_run_units = $this->get_table_name( 'translation_run_units' );
		$sql_translation_run_units   = "CREATE TABLE $table_translation_run_units (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            run_id BIGINT(20) UNSIGNED NOT NULL,
            unit_id VARCHAR(191) NOT NULL,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            field_key VARCHAR(20) NOT NULL,
            status VARCHAR(20) NOT NULL DEFAULT 'pending',
            reason VARCHAR(48) DEFAULT NULL,
            problems INT(10) UNSIGNED NOT NULL DEFAULT 0,
            offered TINYINT(1) NOT NULL DEFAULT 0,
            batch_id BIGINT(20) UNSIGNED DEFAULT NULL,
            source_fingerprint CHAR(64) DEFAULT NULL,
            source_hash CHAR(64) DEFAULT NULL,
            expected_revision BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            handed_json LONGTEXT DEFAULT NULL,
            handed_at DATETIME DEFAULT NULL,
            unit_json LONGTEXT DEFAULT NULL,
            worker VARCHAR(80) DEFAULT NULL,
            probe TINYINT(1) NOT NULL DEFAULT 0,
            probe_of_json LONGTEXT DEFAULT NULL,
            checked_text VARCHAR(8) DEFAULT NULL,
            checked_version_id BIGINT(20) UNSIGNED DEFAULT NULL,
            current_fingerprint CHAR(64) DEFAULT NULL,
            written_fingerprint CHAR(64) DEFAULT NULL,
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY run_unit (run_id, unit_id),
            KEY run_item (run_id, item_id, id),
            KEY run_status (run_id, status),
            KEY batch (batch_id)
        ) $charset_collate;";
		dbDelta( $sql_translation_run_units );

		$table_bindings = $this->get_table_name( 'youtube_caption_bindings' );
		$sql_bindings   = "CREATE TABLE $table_bindings (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            youtube_video_version_id BIGINT(20) UNSIGNED NOT NULL,
            subtitle_version_id BIGINT(20) UNSIGNED NOT NULL,
            youtube_caption_id VARCHAR(255) DEFAULT NULL,
            source_hash CHAR(64) NOT NULL,
            sync_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            attempts INT(10) UNSIGNED NOT NULL DEFAULT 0,
            last_error TEXT,
            last_synced_at DATETIME DEFAULT NULL,
            date_created DATETIME NOT NULL,
            date_modified DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY video_subtitle (youtube_video_version_id, subtitle_version_id),
            KEY sync_status (sync_status),
            KEY item_status (item_id, sync_status),
            KEY subtitle_version_id (subtitle_version_id)
        ) $charset_collate;";
		dbDelta( $sql_bindings );

		// Revision-keyed provider saga. Candidate captions remain drafts and
		// are never written to the active binding table until LMS promotion
		// commits. Captured predecessor IDs are the only tracks post-commit
		// cleanup may remove.
		$table_caption_sagas = $this->get_table_name( 'youtube_caption_sagas' );
		$sql_caption_sagas   = "CREATE TABLE $table_caption_sagas (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            lms_course_id BIGINT(20) UNSIGNED NOT NULL,
            lms_revision_id BIGINT(20) UNSIGNED NOT NULL,
            requirement_key VARCHAR(100) NOT NULL,
            operation_type VARCHAR(20) NOT NULL DEFAULT 'upsert',
            item_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            youtube_video_version_id BIGINT(20) UNSIGNED NOT NULL,
            youtube_video_id VARCHAR(255) NOT NULL,
            subtitle_version_id BIGINT(20) UNSIGNED NOT NULL,
            timeline_group VARCHAR(64) NOT NULL DEFAULT 'original',
            language_code VARCHAR(35) NOT NULL,
            youtube_code VARCHAR(10) NOT NULL,
            source_hash CHAR(64) NOT NULL,
            candidate_name VARCHAR(150) NOT NULL,
            candidate_generation INT(10) UNSIGNED NOT NULL DEFAULT 1,
            candidate_caption_id VARCHAR(255) DEFAULT NULL,
            predecessor_binding_id BIGINT(20) UNSIGNED DEFAULT NULL,
            predecessor_subtitle_version_id BIGINT(20) UNSIGNED DEFAULT NULL,
            predecessor_caption_id VARCHAR(255) DEFAULT NULL,
            saga_status VARCHAR(20) NOT NULL DEFAULT 'pending',
            provider_status VARCHAR(20) NOT NULL DEFAULT '',
            attempts INT(10) UNSIGNED NOT NULL DEFAULT 0,
            last_error TEXT,
            date_created DATETIME NOT NULL,
            date_modified DATETIME NOT NULL,
            date_uploaded DATETIME DEFAULT NULL,
            date_activated DATETIME DEFAULT NULL,
            date_committed DATETIME DEFAULT NULL,
            date_finalized DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY course_revision_requirement (lms_course_id, lms_revision_id, requirement_key),
            KEY course_revision_status (lms_course_id, lms_revision_id, saga_status),
            KEY candidate_caption_id (candidate_caption_id(100)),
            KEY predecessor_caption_id (predecessor_caption_id(100))
        ) $charset_collate;";
		dbDelta( $sql_caption_sagas );

		// Revision-keyed, non-public staging area for LMS-owned Library
		// projections. The payload is applied to the live graph only by
		// Free_Library_LMS_Projection_Service inside the caller's transaction.
		$table_lms_projection_revisions = $this->get_table_name( 'lms_projection_revisions' );
		$sql_lms_projection_revisions   = "CREATE TABLE $table_lms_projection_revisions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            lms_course_id BIGINT(20) UNSIGNED NOT NULL,
            lms_revision_id BIGINT(20) UNSIGNED NOT NULL,
            expected_active_revision_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            root_item_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            projection_state VARCHAR(20) NOT NULL DEFAULT 'staged',
            payload LONGTEXT NOT NULL,
            checksum CHAR(64) NOT NULL,
            result_map LONGTEXT,
            error_code VARCHAR(100) NOT NULL DEFAULT '',
            error_message TEXT,
            date_created DATETIME NOT NULL,
            date_validated DATETIME NOT NULL,
            date_promoted DATETIME DEFAULT NULL,
            date_modified DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY course_revision (lms_course_id, lms_revision_id),
            KEY course_state (lms_course_id, projection_state, lms_revision_id),
            KEY state_modified (projection_state, date_modified)
        ) $charset_collate;";
		dbDelta( $sql_lms_projection_revisions );

		// Immutable receipts for the narrow same-process LMS source-subtitle
		// replacement boundary. The unique revision key turns safe retries
		// into replays and records the predecessor/successor lineage without
		// exposing local storage references through any public API.
		$table_lms_subtitle_revisions = $this->get_table_name( 'lms_subtitle_revisions' );
		$sql_lms_subtitle_revisions   = "CREATE TABLE $table_lms_subtitle_revisions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            predecessor_version_id BIGINT(20) UNSIGNED NOT NULL,
            successor_version_id BIGINT(20) UNSIGNED NOT NULL,
            expected_source_hash CHAR(64) NOT NULL,
            new_source_hash CHAR(64) NOT NULL,
            language_code VARCHAR(35) NOT NULL,
            timeline_group VARCHAR(64) NOT NULL,
            revision_key VARCHAR(191) NOT NULL,
            request_hash CHAR(64) NOT NULL,
            actor_user_id BIGINT(20) UNSIGNED NOT NULL,
            actor_context VARCHAR(500) NOT NULL,
            date_created DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY revision_key (revision_key),
            KEY predecessor_version_id (predecessor_version_id),
            KEY successor_version_id (successor_version_id),
            KEY item_created (item_id, date_created)
        ) $charset_collate;";
		dbDelta( $sql_lms_subtitle_revisions );

		$this->create_item_relations_table( $charset_collate );
		$this->create_reading_workspace_tables( $charset_collate );
		$this->create_app_connections_table( $charset_collate );
		$this->create_reading_sync_tables( $charset_collate );
		$this->create_stored_file_tables( $charset_collate );

		return $this->ensure_shared_access_unique_index();
	}

	/**
	 * Generic bibliographic and LMS columns owned by the canonical items table.
	 *
	 * @return string Column fragment for the items CREATE TABLE statement.
	 */
	private static function generic_item_columns_ddl(): string {
		return "publisher TEXT,\n"
			. "            container_title TEXT,\n"
			. "            identifier_1 VARCHAR(50),\n"
			. "            identifier_2 VARCHAR(50),\n"
			. "            part_detail_1 VARCHAR(50),\n"
			. "            part_detail_2 VARCHAR(50),\n"
			. "            extent VARCHAR(50),\n"
			. "            lms_mode TINYINT(1) DEFAULT 0,\n"
			. "            extra_data LONGTEXT,\n"
			. "            ";
	}

	/**
	 * Type-term columns shared with the retained legacy migration path.
	 *
	 * @return string Column fragment for the terms CREATE TABLE statement.
	 */
	private static function type_term_columns_ddl(): string {
		return "logical_archetype VARCHAR(50) DEFAULT 'singular',\n"
			. "            type_config LONGTEXT,\n"
			. "            ";
	}

	/**
	 * Create the retained item-relations table from the canonical owner.
	 *
	 * @param string $charset_collate WordPress database charset and collation suffix.
	 * @return void
	 */
	private function create_item_relations_table( string $charset_collate ): void {
		global $wpdb;
		$table_item_relations = $wpdb->prefix . 'free_library_item_relations';
		$relations_ddl        = "CREATE TABLE $table_item_relations (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            parent_item_id BIGINT(20) UNSIGNED NOT NULL,
            child_item_id BIGINT(20) UNSIGNED NOT NULL,
            relation_type VARCHAR(50) NOT NULL DEFAULT 'reference',
            relation_metadata LONGTEXT,
            menu_order INT(11) DEFAULT 0,
            PRIMARY KEY (id),
            KEY parent (parent_item_id),
            KEY child (child_item_id)
        ) $charset_collate;";
		dbDelta( $relations_ddl );
	}

	/**
	 * Creates the canonical reading workspace tables. Keep one definition in
	 * this service so its normal create path and explicit maintenance use
	 * identical table definitions.
	 *
	 * @param string $charset_collate WordPress database charset and collation suffix.
	 */
	private function create_reading_workspace_tables( string $charset_collate ): void {
		$table_reading_progress = $this->get_table_name( 'reading_progress' );
		$sql_reading_progress   = "CREATE TABLE $table_reading_progress (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            version_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            format VARCHAR(20) NOT NULL DEFAULT '',
            locator_json LONGTEXT,
            progress_percent DECIMAL(5,2) NOT NULL DEFAULT 0.00,
            last_read_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            created_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            updated_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY user_item_version (user_id, item_id, version_id),
            KEY user_id (user_id),
            KEY item_id (item_id),
            KEY version_id (version_id),
            KEY last_read_at (last_read_at)
        ) $charset_collate;";
		dbDelta( $sql_reading_progress );

		$table_reading_annotations = $this->get_table_name( 'reading_annotations' );
		$sql_reading_annotations   = "CREATE TABLE $table_reading_annotations (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            item_id BIGINT(20) UNSIGNED NOT NULL,
            version_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            format VARCHAR(20) NOT NULL DEFAULT '',
            annotation_type VARCHAR(20) NOT NULL DEFAULT 'bookmark',
            locator_json LONGTEXT,
            selected_text LONGTEXT,
            note LONGTEXT,
            color VARCHAR(20) DEFAULT '',
            citation_text LONGTEXT,
            tags LONGTEXT,
            visibility VARCHAR(20) NOT NULL DEFAULT 'private',
            sort_key VARCHAR(191) DEFAULT '',
            created_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            updated_at DATETIME DEFAULT '0000-00-00 00:00:00' NOT NULL,
            PRIMARY KEY (id),
            KEY user_item (user_id, item_id),
            KEY user_version (user_id, version_id),
            KEY annotation_type (annotation_type),
            KEY item_location (item_id, sort_key),
            KEY created_at (created_at)
        ) $charset_collate;";
		dbDelta( $sql_reading_annotations );
	}

	/**
	 * Passwords of connected reading apps (ADR-0192). Times are UTC.
	 *
	 * @param string $charset_collate WordPress database charset and collation suffix.
	 * @return void
	 */
	private function create_app_connections_table( string $charset_collate ): void {
		$table_app_connections = $this->get_table_name( 'app_connections' );
		$sql_app_connections   = "CREATE TABLE $table_app_connections (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            name VARCHAR(80) NOT NULL,
            secret_hash CHAR(64) NOT NULL,
            created_at DATETIME NOT NULL,
            last_used_at DATETIME DEFAULT NULL,
            last_used_for VARCHAR(20) DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY secret_hash (secret_hash),
            KEY user_id (user_id)
        ) $charset_collate;";
		dbDelta( $sql_app_connections );
	}

	/**
	 * The files the Library has stored and what names each one (ADR-0197), filled
	 * by looking. Times are UTC.
	 *
	 * @param string $charset_collate WordPress database charset and collation suffix.
	 * @return void
	 */
	private function create_stored_file_tables( string $charset_collate ): void {
		$table_files = $this->get_table_name( 'stored_files' );
		$sql_files   = "CREATE TABLE $table_files (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            storage VARCHAR(20) NOT NULL,
            file_key TEXT NOT NULL,
            key_hash CHAR(64) NOT NULL,
            is_folder TINYINT(1) NOT NULL DEFAULT 0,
            name VARCHAR(255) NOT NULL DEFAULT '',
            folder TEXT NOT NULL,
            size_bytes BIGINT(20) DEFAULT NULL,
            visibility VARCHAR(10) NOT NULL DEFAULT '',
            modified_at DATETIME DEFAULT NULL,
            state VARCHAR(10) NOT NULL DEFAULT 'present',
            standing VARCHAR(10) NOT NULL DEFAULT 'new',
            origin VARCHAR(10) NOT NULL DEFAULT '',
            is_aside TINYINT(1) NOT NULL DEFAULT 0,
            going_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            going_at DATETIME DEFAULT NULL,
            moving_to VARCHAR(20) NOT NULL DEFAULT '',
            moving_by BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            frozen TINYINT(1) NOT NULL DEFAULT 0,
            gone_at DATETIME DEFAULT NULL,
            reason VARCHAR(20) NOT NULL DEFAULT '',
            reason_table VARCHAR(64) NOT NULL DEFAULT '',
            seen_look BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            listed_look BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            first_seen_at DATETIME NOT NULL,
            checked_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY storage_key (storage, key_hash),
            KEY listed (is_folder, standing, state, size_bytes),
            KEY seen_look (seen_look),
            KEY state (state)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_files );

		$table_uses = $this->get_table_name( 'stored_file_uses' );
		$sql_uses   = "CREATE TABLE $table_uses (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            file_id BIGINT(20) UNSIGNED NOT NULL,
            owner_type VARCHAR(10) NOT NULL,
            owner_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            version_id BIGINT(20) UNSIGNED NOT NULL DEFAULT 0,
            role VARCHAR(20) NOT NULL,
            look BIGINT(20) UNSIGNED NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY file_use (file_id, owner_type, owner_id, version_id, role)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_uses );
	}

	/**
	 * Share links: what each one names, the hash of its token and its days. Times are UTC.
	 *
	 * @param string $charset_collate WordPress database charset and collation suffix.
	 * @return void
	 */
	private function create_share_links_table( string $charset_collate ): void {
		$table           = $this->get_table_name( 'share_links' );
		$sql_share_links = "CREATE TABLE $table (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            link_uuid CHAR(36) NOT NULL,
            object_type VARCHAR(16) NOT NULL,
            object_id BIGINT(20) UNSIGNED NOT NULL,
            token_hash CHAR(64) NOT NULL,
            name VARCHAR(120) NOT NULL DEFAULT '',
            created_by BIGINT(20) UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            ends_at DATETIME DEFAULT NULL,
            ended_at DATETIME DEFAULT NULL,
            ended_by BIGINT(20) UNSIGNED DEFAULT NULL,
            last_used_at DATETIME DEFAULT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY link_uuid (link_uuid),
            UNIQUE KEY token_hash (token_hash),
            KEY object_link (object_type, object_id),
            KEY maker (created_by, id)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_share_links );
	}

	/**
	 * Invitations: who each one is for, the hash of its token, its role and its days. Times are UTC.
	 *
	 * @param string $charset_collate WordPress database charset and collation suffix.
	 * @return void
	 */
	private function create_invitations_table( string $charset_collate ): void {
		$table           = $this->get_table_name( 'invitations' );
		$sql_invitations = "CREATE TABLE $table (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            token_hash CHAR(64) NOT NULL,
            name VARCHAR(100) NOT NULL,
            email VARCHAR(100) NOT NULL DEFAULT '',
            role VARCHAR(32) NOT NULL,
            reach LONGTEXT DEFAULT NULL,
            created_by BIGINT(20) UNSIGNED NOT NULL,
            created_at DATETIME NOT NULL,
            expires_at DATETIME NOT NULL,
            used_at DATETIME DEFAULT NULL,
            used_by BIGINT(20) UNSIGNED DEFAULT NULL,
            ended_at DATETIME DEFAULT NULL,
            ended_by BIGINT(20) UNSIGNED DEFAULT NULL,
            mail VARCHAR(8) NOT NULL DEFAULT 'none',
            tries SMALLINT(5) UNSIGNED NOT NULL DEFAULT 0,
            PRIMARY KEY (id),
            UNIQUE KEY token_hash (token_hash),
            KEY email (email),
            KEY maker (created_by, id)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_invitations );
	}

	/** Whether the table of invitations and its reach column are there, for the upgrade to ask. */
	public function invitations_table_exists(): bool {
		global $wpdb;
		$table = (string) $this->get_table_name( 'invitations' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One upgrade probe.
		if ( $table !== $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) ) {
			return false;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One upgrade probe.
		return ! empty( $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $table, 'reach' ) ) );
	}

	/** Whether the table of share links is there, for the upgrade to ask. */
	public function share_links_table_exists(): bool {
		global $wpdb;
		$table = (string) $this->get_table_name( 'share_links' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One upgrade probe.
		return $table === $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) );
	}

	/**
	 * The runs in which an agent checks what scans found, and their works. Times are UTC.
	 *
	 * @param string $charset_collate WordPress database charset and collation suffix.
	 * @return void
	 */
	private function create_source_check_tables( string $charset_collate ): void {
		$table_runs = $this->get_table_name( 'check_runs' );
		$sql_runs   = "CREATE TABLE $table_runs (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            run_key CHAR(36) NOT NULL,
            owner_user_id BIGINT(20) UNSIGNED NOT NULL,
            source_uuid CHAR(36) DEFAULT NULL,
            filter VARCHAR(16) NOT NULL,
            state VARCHAR(16) NOT NULL DEFAULT 'open',
            created_at DATETIME NOT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY run_key (run_key),
            KEY owner_state (owner_user_id, state)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_runs );

		$table_works = $this->get_table_name( 'check_works' );
		$sql_works   = "CREATE TABLE $table_works (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            run_id BIGINT(20) UNSIGNED NOT NULL,
            proposal_uuid CHAR(36) NOT NULL,
            state VARCHAR(16) NOT NULL DEFAULT 'waiting',
            token_hash CHAR(64) DEFAULT NULL,
            out_until DATETIME DEFAULT NULL,
            answer LONGTEXT DEFAULT NULL,
            updated_at DATETIME NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY run_proposal (run_id, proposal_uuid),
            KEY run_state (run_id, state, id),
            KEY proposal (proposal_uuid, id)
        ) ENGINE=InnoDB $charset_collate;";
		dbDelta( $sql_works );
	}

	/**
	 * Places sent by reading apps and the fingerprints that name the Library's
	 * documents to them (ADR-0193). Times are Unix seconds.
	 *
	 * @param string $charset_collate WordPress database charset and collation suffix.
	 * @return void
	 */
	private function create_reading_sync_tables( string $charset_collate ): void {
		$table_app_positions = $this->get_table_name( 'app_positions' );
		$sql_app_positions   = "CREATE TABLE $table_app_positions (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            user_id BIGINT(20) UNSIGNED NOT NULL,
            document CHAR(32) NOT NULL,
            progress VARCHAR(1000) NOT NULL,
            percentage DOUBLE NOT NULL,
            device VARCHAR(100) NOT NULL,
            device_id VARCHAR(100) NOT NULL,
            updated_at BIGINT(20) UNSIGNED NOT NULL,
            PRIMARY KEY (id),
            UNIQUE KEY user_document (user_id,document),
            KEY user_updated (user_id,updated_at)
        ) $charset_collate;";
		dbDelta( $sql_app_positions );

		$table_fingerprints = $this->get_table_name( 'document_fingerprints' );
		$sql_fingerprints   = "CREATE TABLE $table_fingerprints (
            version_id BIGINT(20) UNSIGNED NOT NULL,
            fingerprint CHAR(32) DEFAULT NULL,
            source_hash CHAR(64) NOT NULL,
            made_at BIGINT(20) UNSIGNED NOT NULL,
            PRIMARY KEY (version_id),
            KEY fingerprint (fingerprint)
        ) $charset_collate;";
		dbDelta( $sql_fingerprints );
	}

	/**
	 * Explicitly reconcile and verify reading-workspace schema. This is only
	 * for an authorized maintenance command; request handlers must use the
	 * read-only status method below.
	 *
	 * @return ReadingWorkspaceSchemaStatus Readiness of each required table, column, and index.
	 */
	public function ensure_reading_workspace_schema(): array {
		global $wpdb;

		if ( ! function_exists( 'dbDelta' ) ) {
			require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		}
		$this->create_reading_workspace_tables( $wpdb->get_charset_collate() );

		return $this->reading_workspace_schema_status();
	}

	/**
	 * Read-only status for the reading-progress/annotation workspace schema.
	 *
	 * @return ReadingWorkspaceSchemaStatus Readiness of each required table, column, and index.
	 */
	public function reading_workspace_schema_status(): array {
		global $wpdb;

		$progress_table            = $this->get_table_name( 'reading_progress' );
		$annotations_table         = $this->get_table_name( 'reading_annotations' );
		$progress_table_ready      = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $progress_table ) ) ) === $progress_table;
		$annotations_table_ready   = $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $annotations_table ) ) ) === $annotations_table;
		$tags_column_ready         = false;
		$sort_key_column_ready     = false;
		$item_location_index_ready = false;

		if ( $annotations_table_ready ) {
			$tags_column_ready         = ! empty( $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $annotations_table, 'tags' ) ) );
			$sort_key_column_ready     = ! empty( $wpdb->get_results( $wpdb->prepare( 'SHOW COLUMNS FROM %i LIKE %s', $annotations_table, 'sort_key' ) ) );
			$item_location_index_ready = $this->reading_workspace_item_location_index_is_valid(
				$wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $annotations_table, 'item_location' ) )
			);
		}

		return array(
			'progress_table'      => $progress_table_ready,
			'annotations_table'   => $annotations_table_ready,
			'tags_column'         => $tags_column_ready,
			'sort_key_column'     => $sort_key_column_ready,
			'item_location_index' => $item_location_index_ready,
			'ready'               => $progress_table_ready && $annotations_table_ready && $tags_column_ready && $sort_key_column_ready && $item_location_index_ready,
		);
	}

	/**
	 * Read-only status for the version-owned table-of-contents relation.
	 * Request reads must use this probe rather than create_tables()/dbDelta().
	 *
	 * @return VersionTocSchemaStatus Exact table, column, primary-key, and probe status.
	 */
	public function version_toc_schema_status(): array {
		$owner  = $GLOBALS['wpdb'] ?? null;
		$status = array(
			'table'        => false,
			'columns'      => false,
			'primary_key'  => false,
			'ready'        => false,
			'probe_failed' => true,
		);
		try {
			if ( ! $this->version_toc_schema_owner_is_current( $owner, false ) ) {
				return $status;
			}
			$owner->last_error = '';
			$table             = $this->get_table_name( 'version_tocs' );
			if ( ! is_string( $table ) || '' === trim( $table ) || ! $this->version_toc_schema_owner_is_current( $owner ) ) {
				return $status;
			}
			$escaped_table = method_exists( $owner, 'esc_like' ) ? $owner->esc_like( $table ) : $table;
			if ( ! $this->version_toc_schema_owner_is_current( $owner ) ) {
				return $status;
			}
			$query  = $owner->prepare( 'SHOW TABLES LIKE %s', $escaped_table );
			$tables = $this->read_version_toc_schema_rows( $owner, $query );
			if ( null === $tables || count( $tables ) > 1 ) {
				return $status;
			}
			if ( array() === $tables ) {
				$status['probe_failed'] = false;
				return $status;
			}
			$values = get_object_vars( $tables[0] );
			if ( 1 !== count( $values ) || reset( $values ) !== $table ) {
				return $status;
			}
			$status['table'] = true;
			$query           = $owner->prepare( 'SHOW COLUMNS FROM %i', $table );
			$columns         = $this->read_version_toc_schema_rows( $owner, $query );
			if ( null === $columns ) {
				return $status;
			}
			$required = array(
				'version_id',
				'content_revision',
				'draft_json',
				'draft_source_kind',
				'draft_source_fingerprint',
				'draft_content_hash',
				'draft_warnings_json',
				'draft_updated_by',
				'draft_updated_at',
				'published_json',
				'published_source_kind',
				'published_source_fingerprint',
				'published_content_hash',
				'published_by',
				'published_at',
				'date_created',
				'date_modified',
			);
			$present  = array();
			foreach ( $columns as $row ) {
				$name = get_object_vars( $row )['Field'] ?? null;
				if ( ! is_string( $name ) || '' === $name ) {
					return $status;
				}
				$present[ $name ] = true;
			}
			$status['columns'] = empty( array_diff( $required, array_keys( $present ) ) );
			$query             = $owner->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, 'PRIMARY' );
			$indexes           = $this->read_version_toc_schema_rows( $owner, $query );
			if ( null === $indexes ) {
				return $status;
			}
			foreach ( $indexes as $row ) {
				$values = get_object_vars( $row );
				$unique = $values['Non_unique'] ?? null;
				$column = $values['Column_name'] ?? null;
				if ( ! in_array( $unique, array( 0, 1, '0', '1' ), true ) || ! is_string( $column ) || '' === $column ) {
					return $status;
				}
			}
			if ( 1 === count( $indexes ) ) {
				$values                = get_object_vars( $indexes[0] );
				$status['primary_key'] = in_array( $values['Non_unique'], array( 0, '0' ), true ) && 'version_id' === $values['Column_name'];
			}
			$status['ready']        = $status['columns'] && $status['primary_key'];
			$status['probe_failed'] = false;
			return $status;
		} catch ( Throwable $error ) {
			return $status;
		}
	}

	/**
	 * Read-only status for the normalized TOC-author relation table.
	 * Request paths must use this probe rather than create_tables()/dbDelta().
	 *
	 * @return VersionTocAuthorsSchemaStatus Exact table, column, and probe status.
	 */
	public function version_toc_authors_schema_status(): array {
		$owner  = $GLOBALS['wpdb'] ?? null;
		$status = array(
			'table'        => false,
			'columns'      => false,
			'ready'        => false,
			'probe_failed' => true,
		);
		try {
			if ( ! $this->version_toc_schema_owner_is_current( $owner, false ) ) {
				return $status;
			}
			$owner->last_error = '';
			$table             = $this->get_table_name( 'version_toc_authors' );
			if ( ! is_string( $table ) || '' === trim( $table ) || ! $this->version_toc_schema_owner_is_current( $owner ) ) {
				return $status;
			}
			$escaped_table = method_exists( $owner, 'esc_like' ) ? $owner->esc_like( $table ) : $table;
			if ( ! $this->version_toc_schema_owner_is_current( $owner ) ) {
				return $status;
			}
			$query  = $owner->prepare( 'SHOW TABLES LIKE %s', $escaped_table );
			$tables = $this->read_version_toc_schema_rows( $owner, $query );
			if ( null === $tables || count( $tables ) > 1 ) {
				return $status;
			}
			if ( array() === $tables ) {
				$status['probe_failed'] = false;
				return $status;
			}
			$values = get_object_vars( $tables[0] );
			if ( 1 !== count( $values ) || reset( $values ) !== $table ) {
				return $status;
			}
			$status['table'] = true;
			$query           = $owner->prepare( 'SHOW COLUMNS FROM %i', $table );
			$columns         = $this->read_version_toc_schema_rows( $owner, $query );
			if ( null === $columns ) {
				return $status;
			}
			$required = array( 'id', 'version_id', 'toc_entry_id', 'author_id', 'author_role', 'entry_state', 'display_name', 'date_created', 'date_modified' );
			$present  = array();
			foreach ( $columns as $row ) {
				$name = get_object_vars( $row )['Field'] ?? null;
				if ( ! is_string( $name ) || '' === $name ) {
					return $status;
				}
				$present[ $name ] = true;
			}
			$status['columns']      = empty( array_diff( $required, array_keys( $present ) ) );
			$status['ready']        = $status['columns'];
			$status['probe_failed'] = false;
			return $status;
		} catch ( Throwable $error ) {
			return $status;
		}
	}

	/**
	 * Admit the original connection used only by the two TOC schema probes.
	 *
	 * @param mixed $owner Captured native connection.
	 * @param bool  $require_clean Whether the typed diagnostic must be empty.
	 * @return bool Whether this original connection remains current.
	 * @phpstan-impure
	 */
	private function version_toc_schema_owner_is_current( $owner, bool $require_clean = true ): bool {
		if ( ! is_object( $owner ) || ( $GLOBALS['wpdb'] ?? null ) !== $owner ) {
			return false;
		}
		$diagnostic = get_object_vars( $owner )['last_error'] ?? null;
		return is_string( $diagnostic ) && ( ! $require_clean || '' === $diagnostic );
	}

	/**
	 * Read native metadata for the two fixed TOC schema families.
	 *
	 * @param mixed $owner Captured schema connection.
	 * @param mixed $query Fixed prepared metadata statement.
	 * @return list<stdClass>|null Checked native rows or failed probe.
	 */
	private function read_version_toc_schema_rows( $owner, $query ): ?array {
		if ( ! is_string( $query ) || '' === trim( $query ) || ! $this->version_toc_schema_owner_is_current( $owner ) ) {
			return null;
		}
		$owner->last_error = '';
		// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- Fixed schema SQL is prepared above and admitted on this captured connection.
		$count = $owner->query( $query );
		if ( ! is_int( $count ) || $count < 0 || ! $this->version_toc_schema_owner_is_current( $owner ) ) {
			return null;
		}
		$rows = get_object_vars( $owner )['last_result'] ?? null;
		if ( ! is_array( $rows ) || ! array_is_list( $rows ) || count( $rows ) !== $count ) {
			return null;
		}
		foreach ( $rows as $row ) {
			if ( ! is_object( $row ) || stdClass::class !== get_class( $row ) ) {
				return null;
			}
		}
		return $rows;
	}

	/**
	 * Check the exact ordered item/location index returned by SHOW INDEX.
	 *
	 * @param mixed $rows Raw object or associative-array metadata rows.
	 * @return bool Whether the metadata proves the expected non-unique index.
	 */
	private function reading_workspace_item_location_index_is_valid( $rows ): bool {
		if ( ! is_array( $rows ) || 2 !== count( $rows ) ) {
			return false;
		}

		$columns = array();
		foreach ( $rows as $row ) {
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- SHOW INDEX returns the native Non_unique metadata name.
			$non_unique = is_object( $row ) ? $row->Non_unique : $row['Non_unique'];
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- SHOW INDEX returns the native Seq_in_index metadata name.
			$sequence = is_object( $row ) ? $row->Seq_in_index : $row['Seq_in_index'];
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- SHOW INDEX returns the native Column_name metadata name.
			$column = is_object( $row ) ? $row->Column_name : $row['Column_name'];
			if ( 1 !== (int) $non_unique || ! is_string( $column ) ) {
				return false;
			}
			$columns[ (int) $sequence ] = $column;
		}
		ksort( $columns );

		return array( 'item_id', 'sort_key' ) === array_values( $columns );
	}

	/**
	 * Make shared grants unique without losing the effective grant for any item
	 * or collection.  Legacy installations can contain duplicate rows, so the
	 * cleanup must happen before the unique key is added.
	 */
	public function ensure_shared_access_unique_index(): bool {
		global $wpdb;

		$table      = $this->get_table_name( 'shared_access' );
		$index_rows = $this->get_shared_access_index( $table, 'entity_user' );
		if ( null === $index_rows ) {
			return false;
		}
		if ( $this->shared_access_entity_user_index_is_valid( $index_rows ) ) {
			return true;
		}

		$staging_rows = $this->get_shared_access_index( $table, self::SHARED_ACCESS_STAGING_INDEX );
		if ( null === $staging_rows ) {
			return false;
		}
		if ( ! empty( $staging_rows ) && ! $this->shared_access_entity_user_index_is_valid( $staging_rows ) ) {
			return $this->shared_access_unique_index_failure( 'the reserved staging index name is occupied by an incompatible index' );
		}

		if ( ! $this->shared_access_entity_user_index_is_valid( $staging_rows ) ) {
			// Keep the most recent effective grant. ID is a deterministic
			// tie-breaker for historical equal/zero timestamps. Removing an
			// older duplicate never removes the entity/user grant itself.
			if (
				false === $wpdb->query(
					$wpdb->prepare(
						'DELETE obsolete FROM %i AS obsolete
                        INNER JOIN %i AS retained
                            ON obsolete.entity_type = retained.entity_type
                            AND obsolete.entity_id = retained.entity_id
                            AND obsolete.user_id = retained.user_id
                            AND (
                                obsolete.date_shared < retained.date_shared
                                OR ( obsolete.date_shared = retained.date_shared AND obsolete.id < retained.id )
                            )',
						$table,
						$table
					)
				)
			) {
				return $this->shared_access_unique_index_failure( 'could not reconcile duplicate shared-access grants' );
			}

			$add_result   = $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD UNIQUE KEY %i (entity_type, entity_id, user_id)', $table, self::SHARED_ACCESS_STAGING_INDEX ) );
			$staging_rows = $this->get_shared_access_index( $table, self::SHARED_ACCESS_STAGING_INDEX );
			if (
				null === $staging_rows
				|| ! $this->shared_access_entity_user_index_is_valid( $staging_rows )
			) {
				return $this->shared_access_unique_index_failure(
					false === $add_result
						? 'could not add the staged entity/user unique index'
						: 'staged entity/user unique index verification failed'
				);
			}
		}

		// The legacy same-named index remains present until the correct unique
		// index is verified. Promote with one DDL statement, so supported
		// atomic-DDL engines apply the drop/rename together. If this statement
		// fails, the staged unique index remains an enforcing, retryable state.
		if ( empty( $index_rows ) ) {
			$promote_result = $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i RENAME INDEX %i TO %i', $table, self::SHARED_ACCESS_STAGING_INDEX, 'entity_user' ) );
		} else {
			$promote_result = $wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX %i, RENAME INDEX %i TO %i', $table, 'entity_user', self::SHARED_ACCESS_STAGING_INDEX, 'entity_user' ) );
		}

		$verified_index = $this->get_shared_access_index( $table, 'entity_user' );
		if ( null !== $verified_index && $this->shared_access_entity_user_index_is_valid( $verified_index ) ) {
			return true;
		}

		$retained_staging = $this->get_shared_access_index( $table, self::SHARED_ACCESS_STAGING_INDEX );
		if ( null !== $retained_staging && $this->shared_access_entity_user_index_is_valid( $retained_staging ) ) {
			return $this->shared_access_unique_index_failure(
				false === $promote_result
					? 'could not promote the staged unique index; uniqueness remains enforced for retry'
					: 'canonical index verification failed; staged uniqueness remains enforced for retry'
			);
		}

		return $this->shared_access_unique_index_failure( 'entity/user unique index promotion could not be verified' );
	}

	/**
	 * Read metadata for one supported shared-access index.
	 *
	 * @param string|null $table      Raw mapped table name.
	 * @param string      $index_name One of the two supported index names.
	 * @return array<array-key, DatabaseMetadataRow>|null Index rows, or null when the metadata query failed.
	 */
	private function get_shared_access_index( ?string $table, string $index_name ): ?array {
		global $wpdb;

		if ( ! in_array( $index_name, array( 'entity_user', self::SHARED_ACCESS_STAGING_INDEX ), true ) ) {
			$this->shared_access_unique_index_failure( 'refused to inspect an unknown shared-access index' );
			return null;
		}

		$rows = $wpdb->get_results( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, $index_name ) );
		if ( null === $rows || ( empty( $rows ) && ! empty( $wpdb->last_error ) ) ) {
			$this->shared_access_unique_index_failure( 'could not inspect the ' . $index_name . ' index' );
			return null;
		}

		return $rows;
	}

	/**
	 * Compare the exact ordered columns and uniqueness of SHOW INDEX metadata.
	 *
	 * @param array<array-key, DatabaseMetadataRow> $rows SHOW INDEX metadata rows.
	 * @return bool Whether the exact full-column unique index is present.
	 */
	private function shared_access_entity_user_index_is_valid( array $rows ): bool {
		if ( 3 !== count( $rows ) ) {
			return false;
		}

		$columns = array();
		foreach ( $rows as $row ) {
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- SHOW INDEX returns the native Non_unique metadata name.
			$non_unique = is_object( $row ) ? $row->Non_unique : $row['Non_unique'];
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- SHOW INDEX returns the native Seq_in_index metadata name.
			$sequence = is_object( $row ) ? $row->Seq_in_index : $row['Seq_in_index'];
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- SHOW INDEX returns the native Column_name metadata name.
			$column = is_object( $row ) ? $row->Column_name : $row['Column_name'];
            // phpcs:ignore WordPress.NamingConventions.ValidVariableName.UsedPropertyNotSnakeCase -- SHOW INDEX returns the native Sub_part metadata name.
			$sub_part = is_object( $row ) ? ( $row->Sub_part ?? null ) : ( $row['Sub_part'] ?? null );
			if ( 0 !== (int) $non_unique || ( null !== $sub_part && '' !== $sub_part ) || ! is_string( $column ) ) {
				return false;
			}
			$columns[ (int) $sequence ] = $column;
		}
		ksort( $columns );

		return array( 'entity_type', 'entity_id', 'user_id' ) === array_values( $columns );
	}

	/**
	 * Record a failed shared-access index maintenance step.
	 *
	 * @param string $message Failure detail to log.
	 * @return false This helper always reports failure.
	 */
	private function shared_access_unique_index_failure( string $message ): false {
		global $wpdb;

		$database_error = ! empty( $wpdb->last_error ) ? ': ' . $wpdb->last_error : '';
		error_log( 'Free Library shared-access migration deferred; review or retry before the next upgrade: ' . $message . $database_error );
		return false;
	}

	/**
	 * Allow the same canonical author to hold more than one public role on an item.
	 * Kept public so dependency migrations can guarantee the contract under WP-CLI.
	 */
	public function ensure_author_role_index(): void {
		global $wpdb;
		$table = $this->get_table_name( 'item_author_relationships' );
		if ( $wpdb->get_var( $wpdb->prepare( 'SHOW TABLES LIKE %s', $wpdb->esc_like( $table ) ) ) !== $table ) {
			return;
		}

		$legacy = $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, 'item_author' ) );
		if ( $legacy ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i DROP INDEX %i', $table, 'item_author' ) );
		}

		$current = $wpdb->get_var( $wpdb->prepare( 'SHOW INDEX FROM %i WHERE Key_name = %s', $table, 'item_author_role' ) );
		if ( ! $current ) {
			$wpdb->query( $wpdb->prepare( 'ALTER TABLE %i ADD UNIQUE KEY %i (item_id, author_id, author_role)', $table, 'item_author_role' ) );
		}
	}

	/**
	 * Insert missing default taxonomy terms in their fixed seed order.
	 *
	 * @param string|null $only Slug of the one type to insert, for a library that is older than the type; null for all.
	 * @return bool False when one that is missing could not be written.
	 */
	public function insert_default_terms( ?string $only = null ): bool {
		global $wpdb;
		$written     = true;
		$table_terms = $this->get_table_name( 'terms' );

		$default_types = array(
			array(
				'name'       => 'Book',
				'media_type' => 'document',
				'formats'    => 'pdf,epub',
				'roles'      => 'Author,Editor',
			),
			array(
				'name'       => 'Article',
				'media_type' => 'document',
				'formats'    => 'pdf',
				'roles'      => 'Author',
			),
			array(
				'name'       => 'Video',
				'media_type' => 'video',
				'formats'    => 'mp4,mov,avi,mkv,webm',
				'roles'      => 'Creator,Contributor',
			),
			array(
				'name'       => 'Event recording',
				'media_type' => 'video',
				'formats'    => 'mp4,mov,avi,mkv,webm',
				'roles'      => 'Speaker,Organiser',
			),
			array(
				'name'       => 'Webinar',
				'media_type' => 'video',
				'formats'    => 'mp4,mov,avi,mkv,webm',
				'roles'      => 'Speaker,Organiser',
			),
			array(
				'name'       => 'Interview',
				'media_type' => 'video',
				'formats'    => 'mp4,mov,avi,mkv,webm',
				'roles'      => 'Interviewer,Interviewee',
			),
			array(
				'name'       => 'Documentary',
				'media_type' => 'video',
				'formats'    => 'mp4,mov,avi,mkv,webm',
				'roles'      => 'Director,Producer',
			),
			array(
				'name'       => 'Film',
				'media_type' => 'video',
				'formats'    => 'mp4,mov,avi,mkv,webm',
				'roles'      => 'Director,Producer',
			),
			array(
				'name'       => 'Podcast',
				'media_type' => 'video',
				'formats'    => 'mp3,wav,ogg',
				'roles'      => 'Host,Guest',
			),
			array(
				'name'       => 'Audiobook',
				'media_type' => 'audio',
				'formats'    => 'm4b,m4a,mp3,opus,ogg',
				'roles'      => 'Author,Narrator,Editor,Translator',
			),
			array(
				'name'       => 'Periodical',
				'media_type' => 'document',
				'formats'    => '',
				'roles'      => '',
			),
			array(
				'name'       => 'Periodical Issue',
				'media_type' => 'document',
				'formats'    => 'pdf',
				'roles'      => 'Editor,Contributor',
			),
			array(
				'name'       => 'Other',
				'media_type' => 'document',
				'formats'    => 'pdf',
				'roles'      => 'Author',
			),
			array(
				'name'       => 'Transcript',
				'media_type' => 'document',
				'formats'    => 'pdf,txt,docx',
				'roles'      => 'Author',
			),
			array(
				'name'       => 'Presentation Slides',
				'media_type' => 'document',
				'formats'    => 'pdf,ppt,pptx',
				'roles'      => 'Author',
			),
			array(
				'name'       => 'Course',
				'media_type' => 'document',
				'formats'    => '',
				'roles'      => 'Instructor,Assistant',
			),
			array(
				'name'          => 'Handout',
				'media_type'    => 'document',
				'formats'       => 'pdf',
				'roles'         => 'Author',
				'is_subsidiary' => true,
			),
			array(
				'name'          => 'Related Reading',
				'media_type'    => 'document',
				'formats'       => 'pdf',
				'roles'         => 'Author',
				'is_subsidiary' => true,
			),
			array(
				'name'          => 'Reader',
				'media_type'    => 'document',
				'formats'       => 'pdf',
				'roles'         => 'Author',
				'is_subsidiary' => true,
			),
			array(
				'name'          => 'Session',
				'media_type'    => 'document',
				'formats'       => '',
				'roles'         => 'Instructor',
				'is_subsidiary' => true,
			),
			array(
				'name'          => 'Sub-session',
				'media_type'    => 'document',
				'formats'       => '',
				'roles'         => 'Instructor',
				'is_subsidiary' => true,
			),
			array(
				'name'          => 'Lesson',
				'media_type'    => 'document',
				'formats'       => '',
				'roles'         => 'Instructor',
				'is_subsidiary' => true,
			),
			array(
				'name'          => 'Occurrence',
				'media_type'    => 'document',
				'formats'       => '',
				'roles'         => 'Speaker,Host',
				'is_subsidiary' => true,
			),
		);

		$taxonomies = array(
			'type'            => $default_types,
			'collection_type' => array_map(
				function ( $name ) {
					return array( 'name' => $name );
				},
				array( 'Event', 'Course' )
			),
		);

		foreach ( $taxonomies as $taxonomy_slug => $terms ) {
			foreach ( $terms as $term_data ) {
				$term_name = $term_data['name'];
				$slug      = sanitize_title( $term_name );
				if ( null !== $only && $only !== $slug ) {
					continue;
				}
				$exists = $wpdb->get_var(
					$wpdb->prepare(
						'SELECT term_id FROM %i WHERE taxonomy = %s AND slug = %s',
						$table_terms,
						$taxonomy_slug,
						$slug
					)
				);

				if ( ! $exists ) {
					$insert_data    = array(
						'taxonomy' => $taxonomy_slug,
						'name'     => $term_name,
						'slug'     => $slug,
					);
					$insert_formats = array( '%s', '%s', '%s' );

					if ( isset( $term_data['media_type'] ) ) {
						$insert_data['media_type'] = $term_data['media_type'];
						$insert_formats[]          = '%s';
					}
					if ( isset( $term_data['formats'] ) ) {
						$insert_data['allowed_formats'] = $term_data['formats'];
						$insert_formats[]               = '%s';
					}
					if ( isset( $term_data['roles'] ) ) {
						$insert_data['allowed_roles'] = $term_data['roles'];
						$insert_formats[]             = '%s';
					}
					if ( isset( $term_data['is_subsidiary'] ) ) {
						$insert_data['is_subsidiary'] = $term_data['is_subsidiary'];
						$insert_formats[]             = '%d';
						// Presence in the fixed seed data denotes a subsidiary
						// type; all such types stay out of the catalogue.
						$insert_data['show_in_catalogue'] = 0;
						$insert_formats[]                 = '%d';
					}

					$written = false !== $wpdb->insert( $table_terms, $insert_data, $insert_formats ) && $written;
				}
			}
		}
		return $written;
	}

	/**
	 * Return the raw ARRAY_A result for type terms.
	 *
	 * @return array<array-key, array<array-key, mixed>>|null Associative type rows, unchanged from wpdb.
	 */
	public function get_all_types(): ?array {
		global $wpdb;
		$table_terms = $this->get_table_name( 'terms' );

		$types = $wpdb->get_results(
			$wpdb->prepare(
				"SELECT t.term_id, t.name, t.slug, t.is_subsidiary, t.show_in_catalogue, t.parent, p.name as parent_name FROM %i t LEFT JOIN %i p ON t.parent = p.term_id WHERE t.taxonomy = 'type' ORDER BY t.name ASC",
				$table_terms,
				$table_terms
			),
			ARRAY_A
		);

		return $types;
	}
}
