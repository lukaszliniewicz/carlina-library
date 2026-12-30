<?php

declare( strict_types=1 );

/**
 * Disposable real-engine acceptance rehearsal for bounded file commands.
 *
 * Covers POST /free-library/v1/items/{id}/files/rename,
 * /files/replace-pdf and /files/rollback-pdf through the real
 * Free_Library_Item_File_Service (owned by the core agent) against a
 * disposable MySQL/MariaDB engine with real item/version rows.
 *
 * Critical regression: Free_Library_Version_TOC_Service::source_fingerprint
 * includes original_filename. A name-only rename must transactionally rebind
 * the stored fingerprints of an already-valid draft/publication without
 * reviving already-stale or corrupted TOCs. There is no global fingerprint
 * definition change, and replacement must not copy old page refs to new bytes.
 *
 * The fixture emits only bounded result fields; credentials, SQL diagnostics,
 * paths and provider data never enter the result. Synthetic provider I/O is
 * injected through disposable temp PDF bytes only; success is never invented
 * from a mocked service. If the core service has not landed yet, the fixture
 * reports status=blocked (exit 2) instead of passing.
 */

final class File_Command_Rehearsal_Failure extends RuntimeException {}

// Private scenarios are mounted under this directory; the runner selects the
// checkout on the host. Public fixtures stay beside this driver.
function filecmd_scenario_path( string $name ): string {
	static $dir = null;
	if ( null === $dir ) {
		$configured = getenv( 'FL_REHEARSAL_SCENARIO_DIR' );
		$dir        = is_string( $configured ) && '' !== $configured
			? rtrim( $configured, '/' )
			: __DIR__;
	}
	return $dir . '/' . $name;
}

$GLOBALS['filecmd_rehearsal_skipped'] = array();

$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'file-command-rehearsal.invalid';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
$_SERVER['SERVER_PROTOCOL'] = $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1';
if ( ! defined( 'WP_INSTALLING' ) ) define( 'WP_INSTALLING', true );
if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ): bool {
		$GLOBALS['filecmd_mail_calls'] = (int) ( $GLOBALS['filecmd_mail_calls'] ?? 0 ) + 1;
		return true;
	}
}

function filecmd_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new File_Command_Rehearsal_Failure( $message );
	}
}

/**
 * Record a family that cannot run here and say why.
 *
 * The result lists it under `skipped`, so it is never counted as passed.
 *
 * @param string $family Family identity.
 * @param string $reason Why it cannot run here.
 * @return true Always; the caller skips the family.
 */
function filecmd_rehearsal_skip_family( string $family, string $reason ): bool {
	$GLOBALS['filecmd_rehearsal_skipped'][ $family ] = array(
		'family' => $family,
		'reason' => $reason,
	);
	fwrite( STDERR, 'File command rehearsal skipped ' . $family . ': ' . $reason . PHP_EOL );
	return true;
}

function filecmd_error( $value ): array {
	if ( is_wp_error( $value ) ) {
		$data = $value->get_error_data();
		return array(
			'error_code' => (string) $value->get_error_code(),
			'status'     => is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0,
		);
	}
	return array( 'error_code' => 'unexpected_success', 'status' => 0 );
}

function filecmd_require_success( $value, string $message ): array {
	filecmd_assert( ! is_wp_error( $value ), $message . ': ' . ( is_wp_error( $value ) ? (string) $value->get_error_code() : 'unexpected error' ) );
	filecmd_assert( is_array( $value ) || is_object( $value ), $message . ': malformed result' );
	return (array) $value;
}

function filecmd_table( string $logical ): string {
	$table = Free_Library_Database::instance()->get_table_name( $logical );
	filecmd_assert( is_string( $table ) && '' !== $table, 'Missing Library table: ' . $logical );
	return $table;
}

function filecmd_row( string $table, int $id ): array {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
	filecmd_assert( is_array( $row ), 'Fixture row could not be read.' );
	filecmd_assert( '' === (string) $wpdb->last_error, 'Fixture row read failed.' );
	return $row;
}

function filecmd_count( string $sql ): int {
	global $wpdb;
	$value = $wpdb->get_var( $sql );
	filecmd_assert( '' === (string) $wpdb->last_error && is_numeric( $value ), 'Fixture count failed.' );
	return (int) $value;
}

function filecmd_item( string $slug, int $author_id, string $status = 'private', string $visibility = 'private' ): int {
	global $wpdb;
	$table = filecmd_table( 'items' );
	$timestamp = '2026-09-12 12:00:00';
	$fields = array(
		'parent_id'            => 0,
		'translation_group_id' => null,
		'language_code'        => 'en',
		'content_revision'     => 1,
		'title'                => 'File command fixture',
		'slug'                 => $slug,
		'description'          => 'File command fixture description',
		'date_display'         => '1983',
		'date_start'           => '1983-01-01 00:00:00',
		'date_end'             => '1983-12-31 00:00:00',
		'publisher'            => 'Fixture publisher',
		'container_title'      => 'Fixture journal',
		'identifier_1'         => 'FC-1',
		'identifier_2'         => 'FC-2',
		'part_detail_1'        => 'Part one',
		'part_detail_2'        => 'Part two',
		'extent'               => '10 pages',
		'author_id'            => $author_id,
		'status'               => $status,
		'date_created'         => $timestamp,
		'date_modified'        => $timestamp,
		'item_author'          => 'Fixture Author',
		'is_recommendation'    => 0,
		'is_unlisted'          => 0,
		'post_to_activity'     => 0,
		'tags'                 => 'filecmd,fixture',
		'access_level'         => 'default',
		'menu_order'           => 3,
		'lms_mode'             => 0,
		'extra_data'           => '{}',
		'visibility'           => $visibility,
	);
	filecmd_assert( 1 === (int) $wpdb->insert( $table, $fields ), 'Fixture item seed failed.' );
	$id = (int) $wpdb->insert_id;
	filecmd_assert( $id > 0, 'Fixture item did not receive an ID.' );
	filecmd_assert(
		filecmd_item_media_columns_absent( filecmd_row( $table, $id ) ),
		'Current item schema exposes retired media columns.'
	);
	return $id;
}
/**
 * Check a fetched item row for retired item media columns.
 *
 * @param array $item Full item row read from the database.
 * @return bool Whether none of the seven retired media columns are present.
 */
function filecmd_item_media_columns_absent( array $item ): bool {
	$retired_fields = array_fill_keys(
		array(
			'source_type',
			'source_value',
			'is_encrypted',
			'original_filename',
			'subtitle_source_type',
			'subtitle_source_value',
			'subtitle_language',
		),
		true
	);
	return array() === array_intersect_key( $item, $retired_fields );
}

/** Minimal synthetic bounded PDF bytes; deterministic per seed. */
function filecmd_pdf_bytes( string $seed ): string {
	$title = preg_replace( '/[^A-Za-z0-9_-]/', '-', $seed );
	$title = substr( (string) $title, 0, 32 );
	if ( '' === $title ) $title = 'fixture';
	return "%PDF-1.4\n1 0 obj<</Type/Catalog/Pages 2 0 R>>endobj\n"
		. "2 0 obj<</Type/Pages/Kids[3 0 R]/Count 1>>endobj\n"
		. "3 0 obj<</Type/Page/Parent 2 0 R/MediaBox[0 0 612 792]/Contents 4 0 R>>endobj\n"
		. "4 0 obj<</Length 44>>stream\nBT /F1 12 Tf 72 720 Td ({$title}) Tj ET\nendstream\nendobj\n"
		. "trailer<</Root 1 0 R>>\n%%EOF\n";
}

/** Synthetic bounded local-storage double: disposable temp bytes only. */
final class Filecmd_Synthetic_Local_Storage {
	/** @var array<string,string> */
	public $paths = array();

	public function get_path( $reference ) {
		$path = $this->paths[ (string) $reference ] ?? '';
		return ( '' !== $path && is_file( $path ) ) ? $path : '';
	}
}

/** Local storage double shared by this process (injected, never global state). */
function filecmd_local_storage(): Filecmd_Synthetic_Local_Storage {
	if ( ! ( $GLOBALS['filecmd_local'] ?? null ) instanceof Filecmd_Synthetic_Local_Storage ) {
		$GLOBALS['filecmd_local'] = new Filecmd_Synthetic_Local_Storage();
	}
	return $GLOBALS['filecmd_local'];
}

/** Write disposable synthetic bytes into temp storage; returns ref+bytes. */
function filecmd_write_storage_pdf( string $seed ): array {
	$bytes = filecmd_pdf_bytes( $seed );
	$ref = 'filecmd-synthetic-' . bin2hex( random_bytes( 6 ) ) . '.pdf';
	$path = tempnam( sys_get_temp_dir(), 'filecmd-' );
	filecmd_assert( is_string( $path ) && '' !== $path, 'Synthetic temp file could not be created.' );
	filecmd_assert( false !== file_put_contents( $path, $bytes, LOCK_EX ), 'Synthetic PDF could not be staged.' );
	filecmd_local_storage()->paths[ $ref ] = $path;
	return array( 'ref' => $ref, 'path' => $path, 'bytes' => $bytes, 'sha256' => hash( 'sha256', $bytes ) );
}

/** Register bytes received out-of-band (race children) under an existing ref. */
function filecmd_register_storage_bytes( string $ref, string $bytes ): string {
	$path = tempnam( sys_get_temp_dir(), 'filecmd-' );
	filecmd_assert( is_string( $path ) && '' !== $path, 'Synthetic temp file could not be created.' );
	filecmd_assert( false !== file_put_contents( $path, $bytes, LOCK_EX ), 'Synthetic PDF could not be staged.' );
	filecmd_local_storage()->paths[ $ref ] = $path;
	return $path;
}

function filecmd_cleanup_storage_ref( string $ref ): void {
	$storage = $GLOBALS['filecmd_local'] ?? null;
	$path = $storage instanceof Filecmd_Synthetic_Local_Storage ? ( $storage->paths[ $ref ] ?? '' ) : '';
	if ( '' !== $path && is_file( $path ) ) {
		@unlink( $path );
	}
	if ( $storage instanceof Filecmd_Synthetic_Local_Storage ) {
		unset( $storage->paths[ $ref ] );
	}
}

/** Provider-reference source_hash for a local_file locator (never a byte digest). */
function filecmd_provider_hash( string $source_type, string $source_value ): string {
	return hash( 'sha256', $source_type . ':' . $source_value );
}

function filecmd_version( int $item_id, int $author_id, string $filename, string $source_value, ?string $source_hash = null, array $overrides = array() ): int {
	global $wpdb;
	$table = filecmd_table( 'item_versions' );
	$source_type = (string) ( $overrides['source_type'] ?? 'local_file' );
	if ( null === $source_hash ) {
		$source_hash = filecmd_provider_hash( $source_type, $source_value );
	}
	$data = array_merge( array(
		'item_id'            => $item_id,
		'author_id'          => $author_id,
		'file_type'          => 'pdf',
		'source_type'        => 'local_file',
		'source_value'       => $source_value,
		'is_encrypted'       => 0,
		'original_filename'  => $filename,
		'language_code'      => 'en',
		'variant_label'      => '',
		'version_role'       => 'main',
		'is_primary'         => $item_id > 0 ? 1 : 0,
		'timeline_group'     => 'original',
		'source_version_id'  => null,
		'source_metadata'    => '{}',
		'readiness_status'   => 'ready',
		'playback_compatible' => 1,
		'provider_managed'   => 0,
		'source_hash'        => $source_hash,
		'date_created'       => '2026-09-12 12:00:00',
	), $overrides );
	filecmd_assert( 1 === (int) $wpdb->insert( $table, $data ), 'Fixture version seed failed.' );
	$id = (int) $wpdb->insert_id;
	filecmd_assert( $id > 0, 'Fixture version did not receive an ID.' );
	return $id;
}

function filecmd_toc_entries(): array {
	return array(
		array(
			'label'  => 'Chapter One',
			'target' => array( 'type' => 'pdf', 'page' => 3 ),
			'children' => array(),
		),
	);
}

/** Canonical TOC table: never guess the path, always ask the owning service. */
function filecmd_toc_table(): string {
	$toc = new Free_Library_Version_TOC_Service();
	filecmd_assert( method_exists( $toc, 'table_name' ), 'TOC service has no canonical table name.' );
	$table = $toc->table_name();
	filecmd_assert( is_string( $table ) && '' !== $table, 'TOC table name is empty.' );
	return $table;
}

/** Decode a version source_metadata JSON object into an array. */
function filecmd_version_meta( array $version_row ): array {
	$decoded = json_decode( (string) ( $version_row['source_metadata'] ?? '' ), true );
	return is_array( $decoded ) ? $decoded : array();
}

/**
 * Actual reader/document projection for one item through the real read
 * service: primary locator plus the retained version set. No assumptions
 * about internal readiness strings.
 */
function filecmd_projection( int $item_id, int $actor ): array {
	wp_set_current_user( $actor );
	$read = new Free_Library_Item_Read_Service();
	$item = $read->get_item( $item_id );
	filecmd_assert( ! is_wp_error( $item ), 'Projection read failed: ' . ( is_wp_error( $item ) ? (string) $item->get_error_code() : '' ) );
	filecmd_assert( is_array( $item ), 'Projection read is malformed.' );
	$versions = isset( $item['versions'] ) && is_array( $item['versions'] ) ? array_values( $item['versions'] ) : array();
	$ids = array();
	$primary_id = 0;
	foreach ( $versions as $version ) {
		$version = (array) $version;
		$id = (int) ( $version['id'] ?? 0 );
		if ( $id > 0 ) $ids[] = $id;
		if ( ! empty( $version['is_primary'] ) && 0 === $primary_id ) $primary_id = $id;
	}
	return array(
		'source_value' => (string) ( $item['source_value'] ?? '' ),
		'filename'     => (string) ( $item['source_media_filename'] ?? $item['original_filename'] ?? '' ),
		'version_ids'  => $ids,
		'primary_id'   => $primary_id,
	);
}
/** Publish a valid draft+published TOC for an attached ready PDF version. */
function filecmd_publish_toc( int $version_id, int $actor ): void {
	$toc = new Free_Library_Version_TOC_Service();
	$status = $toc->schema_status();
	filecmd_assert( ! empty( $status['ready'] ), 'TOC storage is not ready.' );
	$draft = $toc->replace_draft( $version_id, 0, 'manual', filecmd_toc_entries(), array(), $actor );
	filecmd_assert( ! is_wp_error( $draft ), 'TOC draft seed failed: ' . ( is_wp_error( $draft ) ? (string) $draft->get_error_code() : '' ) );
	$row = $toc->editor_state( $version_id );
	filecmd_assert( ! is_wp_error( $row ), 'TOC editor state could not be read.' );
	$published = $toc->publish( $version_id, (int) ( $row['content_revision'] ?? 1 ), $actor );
	filecmd_assert( ! is_wp_error( $published ), 'TOC publish seed failed: ' . ( is_wp_error( $published ) ? (string) $published->get_error_code() : '' ) );
}

/** Synthetic bounded Drive API double: disposable bytes only, call-counted. */
final class Filecmd_Synthetic_Drive_API {
	/** @var array<string,string> */
	public $objects = array();
	public $downloads = 0;
	public $details_calls = 0;

	public function is_authorized() {
		return true;
	}

	public function get_file_details( $id, $fields = '' ) {
		unset( $fields );
		$this->details_calls++;
		if ( ! isset( $this->objects[ (string) $id ] ) ) {
			return new WP_Error( 'drive_not_found', 'The synthetic Drive object does not exist.' );
		}
		return array(
			'id'       => (string) $id,
			'mimeType' => 'application/pdf',
			'size'     => strlen( $this->objects[ (string) $id ] ),
		);
	}

	public function download_file_to_path_bounded( $id, $path, $max ) {
		$this->downloads++;
		if ( ! isset( $this->objects[ (string) $id ] ) ) {
			return new WP_Error( 'drive_not_found', 'The synthetic Drive object does not exist.' );
		}
		$bytes = $this->objects[ (string) $id ];
		if ( strlen( $bytes ) > (int) $max ) {
			return new WP_Error( 'gdrive_bounded_download_limit', 'The synthetic Drive object exceeds the bound.' );
		}
		if ( false === file_put_contents( $path, $bytes, LOCK_EX ) ) {
			return new WP_Error( 'drive_write_failed', 'The synthetic Drive download could not be written.' );
		}
		// The real provider returns the exact downloaded byte count; the
		// service fails closed on any parity mismatch.
		return strlen( $bytes );
	}
}

/**
 * Load the core file service when present but not yet bootstrapped by the
 * plugin (core owns the bootstrap; the fixture only reads). Returns the
 * provenance: plugin, fixture, or absent.
 */
function filecmd_ensure_service(): string {
	if ( class_exists( 'Free_Library_Item_File_Service' ) ) {
		if ( isset( $GLOBALS['filecmd_service_bootstrap'] ) ) {
			return (string) $GLOBALS['filecmd_service_bootstrap'];
		}
		return 'plugin';
	}
	$candidate = '/fixtures/free-library/includes/services/class-free-library-item-file-service.php';
	if ( is_readable( $candidate ) ) {
		require_once $candidate;
	}
	if ( class_exists( 'Free_Library_Item_File_Service' ) ) {
		$GLOBALS['filecmd_service_bootstrap'] = 'fixture';
		return 'fixture';
	}
	$GLOBALS['filecmd_service_bootstrap'] = 'absent';
	return 'absent';
}

/** Resolve the core file service (exact class; no provisional names). */
function filecmd_service_methods(): array {
	$bootstrap = filecmd_ensure_service();
	if ( 'absent' === $bootstrap ) {
		return array( 'available' => false, 'methods' => array(), 'bootstrap' => 'absent' );
	}
	$methods = get_class_methods( 'Free_Library_Item_File_Service' );
	return array( 'available' => true, 'methods' => array_values( array_map( 'strval', (array) $methods ) ), 'bootstrap' => $bootstrap );
}

/**
 * Dispatch one file-command operation through the actual core service.
 *
 * Exact methods: execute_rename / execute_replace / execute_rollback with
 * ($item_id, $params, $actor_id). Never synthesize success: every path
 * either calls the real service method or throws a contract blocker.
 */
function filecmd_dispatch( string $operation, int $item_id, array $params, int $actor ) {
	filecmd_assert( 'absent' !== filecmd_ensure_service(), 'File command service is unavailable (core work has not landed).' );
	$map = array(
		'rename'   => 'execute_rename',
		'replace'  => 'execute_replace',
		'rollback' => 'execute_rollback',
	);
	filecmd_assert( isset( $map[ $operation ] ), 'Unknown file command operation.' );
	// Historical replacement fixtures explicitly retain predecessors indefinitely.
	// The lifecycle fixture below exercises the new omitted/default retention.
	if ( 'replace' === $operation && ! array_key_exists( 'retention_days', $params ) ) $params['retention_days'] = null;
	$method = $map[ $operation ];
	$drive = $GLOBALS['filecmd_drive'] ?? null;
	$local = $GLOBALS['filecmd_local'] ?? null;
	$svc = new Free_Library_Item_File_Service( $drive, $local );
	filecmd_assert( is_callable( array( $svc, $method ) ), 'File command contract mismatch: ' . $method . ' is not callable.' );
	return $svc->$method( $item_id, $params, $actor );
}

function filecmd_bootstrap(): array {
	if ( ! defined( 'ABSPATH' ) ) require_once '/var/www/html/wp-load.php';
	if ( ! get_option( 'siteurl', false ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		wp_install( 'Free Library File Command Rehearsal', 'filecmd_admin', 'filecmd-admin@example.invalid', true, '', 'fixture-admin-password' );
	}
	if ( ! class_exists( 'Free_Library_Database' ) ) require_once '/fixtures/free-library/free-library.php';
	// As long as WordPress is being installed it asks the database for an option every time, and the cases count and
	// break single questions. Books of one's own are switched off here, and have rehearsals of their own.
	add_filter( 'pre_option_free_library_own_works', static fn(): string => 'off' );
	global $wpdb;
	if ( '1' !== (string) getenv( 'FILECMD_REHEARSAL_WORKER' ) ) {
		$migration = Free_Library_Migration::run_result( Free_Library_Migration::SEED_MODE_PRESERVE_EXISTING );
		filecmd_assert( true === $migration, 'Library schema migration could not be completed.' );
		update_option( 'free_library_version', FREE_LIBRARY_VERSION );
		update_option( 'free_library_localization_migration_pending', 'no' );
	}
	filecmd_assert( function_exists( 'free_library_localization_migration_ready' ) && free_library_localization_migration_ready(), 'Localization readiness could not be established.' );
	// Load the core file service when present: core owns the plugin
	// bootstrap, so the fixture requires the service file read-only here
	// instead of changing any core wiring.
	filecmd_ensure_service();
	$admin = get_user_by( 'login', 'filecmd_admin' );
	if ( ! $admin ) {
		$admin_id = wp_insert_user( array( 'user_login' => 'filecmd_admin', 'user_pass' => 'fixture-admin-password', 'user_email' => 'filecmd-admin@example.invalid', 'role' => 'administrator' ) );
		filecmd_assert( ! is_wp_error( $admin_id ), 'Fixture admin could not be created.' );
		$admin = get_user_by( 'id', $admin_id );
	}
	$owner = get_user_by( 'login', 'filecmd_owner' );
	if ( ! $owner ) {
		$owner_id = wp_insert_user( array( 'user_login' => 'filecmd_owner', 'user_pass' => 'fixture-owner-password', 'user_email' => 'filecmd-owner@example.invalid', 'role' => 'subscriber', 'display_name' => 'File Owner' ) );
		filecmd_assert( ! is_wp_error( $owner_id ), 'Fixture owner could not be created.' );
		$owner = get_user_by( 'id', $owner_id );
	}
	$generic = get_user_by( 'login', 'filecmd_generic' );
	if ( ! $generic ) {
		$generic_id = wp_insert_user( array( 'user_login' => 'filecmd_generic', 'user_pass' => 'fixture-generic-password', 'user_email' => 'filecmd-generic@example.invalid', 'role' => 'subscriber', 'display_name' => 'Generic User' ) );
		filecmd_assert( ! is_wp_error( $generic_id ), 'Fixture generic user could not be created.' );
		$generic = get_user_by( 'id', $generic_id );
	}
	filecmd_assert( $admin && $owner && $generic, 'Fixture users are incomplete.' );
	wp_set_current_user( (int) $admin->ID );
	return array( 'admin' => (int) $admin->ID, 'owner' => (int) $owner->ID, 'generic' => (int) $generic->ID );
}

function filecmd_rename_cases( array $users ): array {
	global $wpdb;
	$item_id = filecmd_item( 'filecmd-rename-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$staged  = filecmd_write_storage_pdf( 'rename-original' );
	try {
		$version_id = filecmd_version( $item_id, $users['owner'], 'original.pdf', $staged['ref'] );
		$before = filecmd_row( filecmd_table( 'items' ), $item_id );
		$revision = (int) $before['content_revision'];
		$unicode_name = 'Rèsumé – באַוך №7.pdf';
		$renamed = filecmd_require_success(
			filecmd_dispatch( 'rename', $item_id, array(
				'version_id' => $version_id,
				'file_name' => $unicode_name,
				'expected_revision' => $revision,
				'idempotency_key' => 'rename-' . bin2hex( random_bytes( 8 ) ),
			), $users['owner'] ),
			'Unicode rename failed'
		);
		filecmd_assert( isset( $renamed['content_revision'] ) || isset( $renamed['version_id'] ), 'Rename returned no revision locator.' );
		$after_row = filecmd_row( filecmd_table( 'item_versions' ), $version_id );
		filecmd_assert( $unicode_name === (string) $after_row['original_filename'], 'Unicode filename was not preserved.' );
		filecmd_assert( 'pdf' === strtolower( pathinfo( (string) $after_row['original_filename'], PATHINFO_EXTENSION ) ), 'Rename changed the extension.' );
		$after_item = filecmd_row( filecmd_table( 'items' ), $item_id );
		filecmd_assert( (int) $after_item['content_revision'] === $revision + 1, 'Rename did not advance the item revision exactly once.' );
		filecmd_assert( filecmd_item_media_columns_absent( $after_item ), 'Rename reintroduced retired item media columns.' );

		$stale = filecmd_dispatch( 'rename', $item_id, array(
			'version_id' => $version_id,
			'file_name' => 'stale.pdf',
			'expected_revision' => $revision,
			'idempotency_key' => 'rename-' . bin2hex( random_bytes( 8 ) ),
		), $users['owner'] );
		$stale_error = filecmd_error( $stale );
		filecmd_assert( 409 === $stale_error['status'], 'Stale rename revision did not conflict.' );

		$bad_extension = filecmd_dispatch( 'rename', $item_id, array(
			'version_id' => $version_id,
			'file_name' => 'evil.exe',
			'expected_revision' => (int) $after_item['content_revision'],
			'idempotency_key' => 'rename-' . bin2hex( random_bytes( 8 ) ),
		), $users['owner'] );
		$bad_error = filecmd_error( $bad_extension );
		filecmd_assert( in_array( (int) $bad_error['status'], array( 400, 415 ), true ), 'Unsupported extension was not rejected.' );
		$unchanged = filecmd_row( filecmd_table( 'item_versions' ), $version_id );
		filecmd_assert( $unicode_name === (string) $unchanged['original_filename'], 'Rejected rename changed stored state.' );

		$denied = filecmd_dispatch( 'rename', $item_id, array(
			'version_id' => $version_id,
			'file_name' => 'denied.pdf',
			'expected_revision' => (int) $after_item['content_revision'],
			'idempotency_key' => 'rename-' . bin2hex( random_bytes( 8 ) ),
		), $users['generic'] );
		filecmd_assert( is_wp_error( $denied ) && 403 === (int) ( $denied->get_error_data()['status'] ?? 0 ), 'Non-owner rename was allowed.' );
	} finally {
		@unlink( $staged['path'] );
	}
	return array( 'unicode_rename' => 1, 'stale_conflict' => 1, 'extension_reject' => 1, 'permission_deny' => 1 );
}

/**
 * TOC fingerprint regression: valid TOCs survive a name-only rename, stale and
 * corrupted TOCs stay stale/failed, the global fingerprint still binds the
 * filename, and replacement never copies page refs to new bytes.
 */
function filecmd_toc_regression( array $users ): array {
	global $wpdb;
	$toc = new Free_Library_Version_TOC_Service();

	// Valid published + draft TOC remains valid across a name-only rename.
	$valid_item = filecmd_item( 'filecmd-toc-valid-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$valid_tmp = filecmd_write_storage_pdf( 'toc-valid' );
	try {
		$valid_version = filecmd_version( $valid_item, $users['owner'], 'toc-valid.pdf', $valid_tmp['ref'] );
		filecmd_publish_toc( $valid_version, $users['owner'] );
		$version_before = filecmd_row( filecmd_table( 'item_versions' ), $valid_version );
		$fingerprint_before = $toc->source_fingerprint( (object) $version_before );
		$item_before = filecmd_row( filecmd_table( 'items' ), $valid_item );
		$renamed = filecmd_require_success(
			filecmd_dispatch( 'rename', $valid_item, array(
				'version_id' => $valid_version,
				'file_name' => 'toc-renamed.pdf',
				'expected_revision' => (int) $item_before['content_revision'],
				'idempotency_key' => 'toc-rename-' . bin2hex( random_bytes( 8 ) ),
			), $users['owner'] ),
			'TOC rename failed'
		);
		unset( $renamed );
		$version_after = filecmd_row( filecmd_table( 'item_versions' ), $valid_version );
		$fingerprint_after = $toc->source_fingerprint( (object) $version_after );
		// No global fingerprint definition change: the filename remains bound.
		filecmd_assert( $fingerprint_before !== $fingerprint_after, 'source_fingerprint no longer binds original_filename.' );
		$editor = $toc->editor_state( $valid_version );
		filecmd_assert( ! is_wp_error( $editor ) && 'published' === ( $editor['state'] ?? '' ), 'Valid TOC did not remain published after rename.' );
		$published_entries = $toc->read_published_entries( $valid_version );
		filecmd_assert( is_array( $published_entries ) && 1 === count( $published_entries ) && 3 === (int) ( $published_entries[0]['target']['page'] ?? 0 ), 'Valid TOC entries were not preserved across rename.' );
		$toc_table = filecmd_toc_table();
		$toc_row = $wpdb->get_row( $wpdb->prepare( 'SELECT draft_source_fingerprint, published_source_fingerprint FROM ' . $toc_table . ' WHERE version_id = %d', $valid_version ), ARRAY_A );
		filecmd_assert( is_array( $toc_row ), 'TOC row could not be read after rename.' );
		filecmd_assert( hash_equals( (string) $toc_row['draft_source_fingerprint'], $fingerprint_after ), 'Valid draft fingerprint was not rebound transactionally.' );
		filecmd_assert( hash_equals( (string) $toc_row['published_source_fingerprint'], $fingerprint_after ), 'Valid published fingerprint was not rebound transactionally.' );
	} finally {
		@unlink( $valid_tmp['path'] );
	}

	// Already-stale TOC remains stale: rename must not revive it.
	$stale_item = filecmd_item( 'filecmd-toc-stale-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$stale_tmp = filecmd_write_storage_pdf( 'toc-stale' );
	try {
		$stale_version = filecmd_version( $stale_item, $users['owner'], 'toc-stale.pdf', $stale_tmp['ref'] );
		filecmd_publish_toc( $stale_version, $users['owner'] );
		// Make the stored TOC stale by rotating the underlying bytes identity.
		$rotated = filecmd_write_storage_pdf( 'toc-stale-rotated' );
		try {
			filecmd_assert( 1 === (int) $wpdb->update( filecmd_table( 'item_versions' ), array( 'source_hash' => filecmd_provider_hash( 'local_file', $rotated['ref'] ), 'source_value' => $rotated['ref'] ), array( 'id' => $stale_version ) ), 'Stale TOC fixture could not be rotated.' );
			filecmd_assert( null === $toc->read_published_entries( $stale_version ), 'Stale TOC fixture unexpectedly still reads as current.' );
			$stale_item_row = filecmd_row( filecmd_table( 'items' ), $stale_item );
			$renamed_stale = filecmd_require_success(
				filecmd_dispatch( 'rename', $stale_item, array(
					'version_id' => $stale_version,
					'file_name' => 'toc-stale-renamed.pdf',
					'expected_revision' => (int) $stale_item_row['content_revision'],
					'idempotency_key' => 'toc-stale-' . bin2hex( random_bytes( 8 ) ),
				), $users['owner'] ),
				'Stale TOC rename failed'
			);
			unset( $renamed_stale );
			filecmd_assert( null === $toc->read_published_entries( $stale_version ), 'Already-stale TOC was revived by rename.' );
			$public = $toc->public_state( $stale_version );
			filecmd_assert( is_array( $public ) && 'published' !== ( $public['state'] ?? '' ), 'Stale TOC became public after rename.' );
		} finally {
			@unlink( $rotated['path'] );
		}
	} finally {
		@unlink( $stale_tmp['path'] );
	}

	// Corrupted TOC remains failed-closed across rename.
	$corrupt_item = filecmd_item( 'filecmd-toc-corrupt-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$corrupt_tmp = filecmd_write_storage_pdf( 'toc-corrupt' );
	$corrupt_version = 0;
	$pristine_toc    = null;
	$toc_damaged     = false;
	try {
		$corrupt_version = filecmd_version( $corrupt_item, $users['owner'], 'toc-corrupt.pdf', $corrupt_tmp['ref'] );
		filecmd_publish_toc( $corrupt_version, $users['owner'] );
		$pristine_toc = $wpdb->get_row( $wpdb->prepare( 'SELECT draft_json, published_json FROM %i WHERE version_id = %d', filecmd_toc_table(), $corrupt_version ), ARRAY_A );
		filecmd_assert( is_array( $pristine_toc ) && '' === $wpdb->last_error, 'Corrupt TOC fixture could not read its published document.' );
		filecmd_assert( 1 === (int) $wpdb->update( filecmd_toc_table(), array( 'draft_json' => '{"broken"', 'published_json' => '{"broken"' ), array( 'version_id' => $corrupt_version ) ), 'Corrupt TOC fixture could not be damaged.' );
		$toc_damaged = true;
		$corrupt_item_row = filecmd_row( filecmd_table( 'items' ), $corrupt_item );
		$renamed_corrupt = filecmd_require_success(
			filecmd_dispatch( 'rename', $corrupt_item, array(
				'version_id' => $corrupt_version,
				'file_name' => 'toc-corrupt-renamed.pdf',
				'expected_revision' => (int) $corrupt_item_row['content_revision'],
				'idempotency_key' => 'toc-corrupt-' . bin2hex( random_bytes( 8 ) ),
			), $users['owner'] ),
			'Corrupt TOC rename failed'
		);
		unset( $renamed_corrupt );
		filecmd_assert( null === $toc->read_published_entries( $corrupt_version ), 'Corrupted TOC was revived by rename.' );
	} finally {
		@unlink( $corrupt_tmp['path'] );
		// The damage is this case's own fixture state. Later cases scan every
		// stored TOC (the author reference guard fails closed on any corrupt
		// document), so restore the published bytes the case started from.
		if ( $toc_damaged && is_array( $pristine_toc ) ) {
			filecmd_assert( 1 === (int) $wpdb->update( filecmd_toc_table(), $pristine_toc, array( 'version_id' => $corrupt_version ) ), 'Corrupt TOC fixture could not be restored.' );
			$restored_toc = $wpdb->get_row( $wpdb->prepare( 'SELECT draft_json, draft_content_hash, published_json, published_content_hash FROM %i WHERE version_id = %d', filecmd_toc_table(), $corrupt_version ), ARRAY_A );
			filecmd_assert( is_array( $restored_toc ) && '' === $wpdb->last_error && is_string( $restored_toc['published_json'] ) && is_string( $restored_toc['published_content_hash'] ), 'Restored TOC fixture could not be read.' );
			foreach ( array( 'draft', 'published' ) as $toc_state ) {
				if ( null === $restored_toc[ $toc_state . '_json' ] || '' === $restored_toc[ $toc_state . '_json' ] ) {
					continue;
				}
				filecmd_assert( is_array( $toc->verify_stored_entries( (string) $restored_toc[ $toc_state . '_json' ], (string) $restored_toc[ $toc_state . '_content_hash' ] ) ), 'Restored TOC fixture is not a verified canonical document.' );
			}
		}
	}

	return array( 'valid_rebound' => 1, 'stale_suppressed' => 1, 'corrupt_closed' => 1, 'fingerprint_bound' => 1 );
}

/**
 * Create a real connection with faults limited to one synthetic TOC row.
 *
 * @param string $mode Fault to inject.
 * @param string $table Canonical TOC table.
 * @param array  $before Exact seeded TOC row.
 * @return wpdb Owned fault connection.
 */
function filecmd_toc_readback_wpdb( string $mode, string $table, array $before ): wpdb {
	global $wpdb;
	if ( ! class_exists( 'Filecmd_TOC_Readback_WPDB' ) ) {
		// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- Fault subclass loads after the fixture bootstraps real wpdb.
		/** Real wpdb with one narrowly matched TOC fault per command. */
		class Filecmd_TOC_Readback_WPDB extends wpdb {
			// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
			/**
			 * Selected fault.
			 *
			 * @var string
			 */
			public string $fault_mode = '';
			/**
			 * Exact TOC table.
			 *
			 * @var string
			 */
			public string $toc_table = '';
			/**
			 * Seeded full TOC row.
			 *
			 * @var array
			 */
			public array $toc_before = array();
			/**
			 * Matched TOC updates.
			 *
			 * @var int
			 */
			public int $toc_updates = 0;
			/**
			 * Matched post-update reads.
			 *
			 * @var int
			 */
			public int $toc_readbacks = 0;
			/**
			 * Actual affected rows, absent for dropped writes.
			 *
			 * @var int|null
			 */
			public ?int $native_affected = null;
			/**
			 * Observed commits.
			 *
			 * @var int
			 */
			public int $commits = 0;
			/**
			 * Observed rollbacks.
			 *
			 * @var int
			 */
			public int $rollbacks = 0;

			/**
			 * Inject once; all other statements use the actual engine.
			 *
			 * @param string $query SQL issued by the real service.
			 * @return int|bool Actual or deliberately faulted query result.
			 */
			public function query( $query ) {
				$sql = trim( (string) $query );
				if ( 1 === preg_match( '/\ACOMMIT(?: AND NO CHAIN NO RELEASE)?\z/i', $sql ) ) {
					++$this->commits;
				} elseif ( 1 === preg_match( '/\AROLLBACK(?: AND NO CHAIN NO RELEASE)?\z/i', $sql ) ) {
					++$this->rollbacks;
				}
				$table = preg_quote( $this->toc_table, '/' );
				$id    = (int) ( $this->toc_before['version_id'] ?? 0 );
				if ( $id > 0 && 1 === preg_match( '/\AUPDATE `?' . $table . '`? SET .+ WHERE `?version_id`? = (?:' . $id . '|\'' . $id . '\')\z/is', $sql ) ) {
					++$this->toc_updates;
					filecmd_assert( 1 === $this->toc_updates, 'TOC fault unexpectedly matched multiple writes.' );
					if ( in_array( $this->fault_mode, array( 'drop_zero', 'drop_one' ), true ) ) {
						$this->flush();
						$this->last_query    = $query;
						$this->rows_affected = 'drop_one' === $this->fault_mode ? 1 : 0;
						return $this->rows_affected;
					}
					$result = parent::query( $query );
					filecmd_assert( 1 === $result && '' === $this->last_error, 'TOC native UPDATE did not affect exactly one seeded row.' );
					$this->native_affected = $result;
					if ( 'partial_published' === $this->fault_mode ) {
						$restore = $this->prepare( 'UPDATE %i SET published_source_fingerprint = %s WHERE version_id = %d', $this->toc_table, $this->toc_before['published_source_fingerprint'], $id );
						// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL was prepared directly above with an identifier and typed values.
						filecmd_assert( 1 === parent::query( $restore ) && '' === $this->last_error, 'Partial TOC fault could not restore the published fingerprint.' );
					} elseif ( 'untouched_field' === $this->fault_mode ) {
						$alter = $this->prepare( 'UPDATE %i SET draft_json = %s WHERE version_id = %d', $this->toc_table, $this->toc_before['draft_json'] . ' ', $id );
						// phpcs:ignore WordPress.DB.PreparedSQL.NotPrepared -- SQL was prepared directly above with an identifier and typed values.
						filecmd_assert( 1 === parent::query( $alter ) && '' === $this->last_error, 'Untouched-field TOC fault could not alter the seeded JSON.' );
					}
					if ( 'write_zero' === $this->fault_mode ) {
						$this->rows_affected = 0;
						return 0;
					}
					return $result;
				}
				if ( $id > 0 && $this->toc_updates > 0 && 1 === preg_match( '/\ASELECT \* FROM `?' . $table . '`? WHERE `?version_id`? = ' . $id . '(?: FOR UPDATE)?\z/i', $sql ) ) {
					++$this->toc_readbacks;
					if ( 'read_error' === $this->fault_mode && 1 === $this->toc_readbacks ) {
						$this->flush();
						$this->last_query = $query;
						$this->last_error = 'fixture TOC readback fault';
						return false;
					}
				}
				return parent::query( $query );
			}
		}
	}
	$faulty             = new Filecmd_TOC_Readback_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$faulty->fault_mode = $mode;
	$faulty->toc_table  = $table;
	$faulty->toc_before = $before;
	$faulty->set_prefix( $wpdb->prefix );
	return $faulty;
}

/**
 * Prove persisted full-row TOC state through the complete rename transaction.
 *
 * @param array $users Synthetic principals.
 * @return array Named pass facts and actual native affected-row measurements.
 */
function filecmd_toc_rebind_readback( array $users ): array {
	global $wpdb;
	$cases           = array(
		'drop_zero'         => false,
		'drop_one'          => false,
		'write_zero'        => true,
		'partial_published' => false,
		'untouched_field'   => false,
		'read_error'        => false,
	);
	$facts           = array();
	$items           = filecmd_table( 'items' );
	$versions        = filecmd_table( 'item_versions' );
	$table           = filecmd_toc_table();
	$toc             = new Free_Library_Version_TOC_Service();
	$drive           = $GLOBALS['filecmd_drive'];
	$provider_before = array( $drive->downloads, $drive->details_calls );
	foreach ( $cases as $mode => $succeeds ) {
		$item     = filecmd_item( 'filecmd-toc-readback-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
		$tmp      = filecmd_write_storage_pdf( 'toc-readback-' . $mode );
		$original = $wpdb;
		$faulty   = null;
		try {
			$version = filecmd_version( $item, $users['owner'], 'toc-before.pdf', $tmp['ref'] );
			filecmd_publish_toc( $version, $users['owner'] );
			$item_before    = filecmd_row( $items, $item );
			$version_before = filecmd_row( $versions, $version );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Exact disposable TOC preimage.
			$toc_before = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE version_id = %d', $table, $version ), ARRAY_A );
			filecmd_assert( is_array( $toc_before ) && '' === $wpdb->last_error, 'TOC readback preimage is unavailable.' );
			$old_fingerprint = $toc->source_fingerprint( $version_before );
			filecmd_assert( $old_fingerprint === $toc_before['draft_source_fingerprint'] && $old_fingerprint === $toc_before['published_source_fingerprint'], 'TOC readback fixture did not seed two current fingerprints.' );
			$new_name                              = 'toc-after.pdf';
			$expected_version                      = $version_before;
			$expected_version['original_filename'] = $new_name;
			$new_fingerprint                       = $toc->source_fingerprint( $expected_version );
			filecmd_assert( $new_fingerprint !== $old_fingerprint, 'TOC readback fixture did not change filename identity.' );
			$key    = 'toc-readback-' . bin2hex( random_bytes( 8 ) );
			$params = array(
				'version_id'        => $version,
				'file_name'         => $new_name,
				'expected_revision' => (int) $item_before['content_revision'],
				'idempotency_key'   => $key,
			);
			$faulty = filecmd_toc_readback_wpdb( $mode, $table, $toc_before );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Swap only the fixture-owned connection for this command.
			$GLOBALS['wpdb'] = $faulty;
			filecmd_assert( false === Free_Library_Transaction_State::is_active( $faulty ), 'TOC readback connection did not start idle.' );
			$result = filecmd_dispatch( 'rename', $item, $params, $users['owner'] );
			filecmd_assert( false === Free_Library_Transaction_State::is_active( $faulty ), 'TOC rename left its owned transaction active or unknown.' );
			filecmd_assert( 1 === $faulty->toc_updates && 1 === $faulty->toc_readbacks, 'TOC fault did not observe exactly one update and persisted readback.' );
			$expected_affected = in_array( $mode, array( 'drop_zero', 'drop_one' ), true ) ? null : 1;
			filecmd_assert( $expected_affected === $faulty->native_affected, 'TOC fault did not prove its expected native write: ' . $mode );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original fixture connection.
			$GLOBALS['wpdb'] = $original;
			$item_after      = filecmd_row( $items, $item );
			$version_after   = filecmd_row( $versions, $version );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independent committed TOC witness on the original connection.
			$toc_after = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE version_id = %d', $table, $version ), ARRAY_A );
			filecmd_assert( is_array( $toc_after ) && '' === $wpdb->last_error, 'TOC readback postimage is unavailable.' );
			if ( $succeeds ) {
				$receipt = filecmd_require_success( $result, 'Zero-after-real-write rename failed' );
				filecmd_assert( 1 === $faulty->commits && 0 === $faulty->rollbacks && 1 === $faulty->native_affected, 'Zero-after-real-write rename did not commit its proven native write.' );
				// A renamed file remembers its earlier fingerprint, so that course links to it keep working (ADR-0201).
				$metadata                            = json_decode( (string) $version_before['source_metadata'] );
				$metadata                            = $metadata instanceof stdClass ? $metadata : new stdClass();
				$metadata->former_fingerprints       = array(
					'now' => $new_fingerprint,
					'was' => array( $old_fingerprint ),
				);
				$expected_version['source_metadata'] = wp_json_encode( $metadata, JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE );
				filecmd_assert( $expected_version === $version_after, 'Successful rename changed unselected version fields.' );
				$expected_toc                                 = $toc_before;
				$expected_toc['draft_source_fingerprint']     = $new_fingerprint;
				$expected_toc['published_source_fingerprint'] = $new_fingerprint;
				filecmd_assert( $expected_toc === $toc_after, 'Successful rename did not preserve the full TOC row apart from selected fingerprints.' );
				$extra_before = json_decode( $item_before['extra_data'], true );
				$extra_after  = json_decode( $item_after['extra_data'], true );
				filecmd_assert( is_array( $extra_before ) && is_array( $extra_after ), 'Rename journal JSON is malformed.' );
				$journal_key = Free_Library_Item_File_Service::RECEIPTS_KEY;
				$journal     = $extra_after[ $journal_key ] ?? array();
				filecmd_assert( 1 === count( $journal ) && $key === $journal[0]['idempotency_key'] && 64 === strlen( $journal[0]['op_hash'] ), 'Rename did not persist exactly its keyed command journal entry.' );
				$stored_result = $receipt;
				unset( $stored_result['replay'] );
				filecmd_assert( $stored_result === $journal[0]['result'] && true === ( $receipt['toc_rebound']['rebound'] ?? null ) && array( 'draft', 'published' ) === $receipt['toc_rebound']['scopes'], 'Rename journal did not preserve the successful full TOC receipt.' );
				unset( $extra_after[ $journal_key ] );
				filecmd_assert( $extra_before === $extra_after, 'Rename changed unrelated item journal metadata.' );
				$expected_item                     = $item_before;
				$expected_item['content_revision'] = (string) ( (int) $item_before['content_revision'] + 1 );
				$expected_item['extra_data']       = $item_after['extra_data'];
				filecmd_assert( $expected_item === $item_after && (int) $item_after['content_revision'] === $receipt['content_revision'], 'Rename changed unselected item fields or failed to advance exactly one revision.' );
			} else {
				filecmd_assert( is_wp_error( $result ) && 'item_file_toc_rebind_failed' === $result->get_error_code() && 500 === ( $result->get_error_data()['status'] ?? null ), 'Faulted TOC rename did not return its bounded rebind error: ' . $mode );
				filecmd_assert( 0 === $faulty->commits && 1 === $faulty->rollbacks, 'Faulted TOC rename did not roll back without commit: ' . $mode );
				filecmd_assert( $item_before === $item_after && $version_before === $version_after && $toc_before === $toc_after, 'Faulted TOC rename changed persisted item, revision, journal, version or TOC state: ' . $mode );
			}
			$facts[ $mode ] = array(
				'passed'               => true,
				'native_affected_rows' => $faulty->native_affected,
			);
		} finally {
			if ( $faulty instanceof wpdb ) {
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cleanup the owned connection after assertions, never mask leaked transactions.
				$faulty->query( 'ROLLBACK' );
				$faulty->close();
			}
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the original fixture connection.
			$GLOBALS['wpdb'] = $original;
			filecmd_cleanup_storage_ref( $tmp['ref'] );
		}
	}
	$provider_calls = $drive->downloads - $provider_before[0] + $drive->details_calls - $provider_before[1];
	filecmd_assert( 0 === $provider_calls, 'TOC rebind invoked the synthetic provider.' );
	return array(
		'cases'                    => $facts,
		'synthetic_provider_calls' => $provider_calls,
	);
}

function filecmd_replace_and_rollback( array $users ): array {
	global $wpdb;
	$toc = new Free_Library_Version_TOC_Service();
	// Public so the real reader projection exposes locators (private items
	// correctly redact them); permissions are covered on separate items.
	$item_id = filecmd_item( 'filecmd-replace-' . bin2hex( random_bytes( 4 ) ), $users['owner'], 'publish', 'public' );
	// Published items need an editor-or-admin principal under existing
	// WordPress authority (a subscriber owner cannot edit published rows).
	// Staged-ownership denial is covered separately on a private owner item.
	$users['owner'] = $users['admin'];
	$old_tmp = filecmd_write_storage_pdf( 'replace-old' );
	$new_tmp = filecmd_write_storage_pdf( 'replace-new' );
	try {
		$old_version = filecmd_version( $item_id, $users['owner'], 'old.pdf', $old_tmp['ref'] );
		filecmd_publish_toc( $old_version, $users['owner'] );
		$old_before = filecmd_row( filecmd_table( 'item_versions' ), $old_version );
		$staged_id = filecmd_version( 0, $users['owner'], 'new.pdf', $new_tmp['ref'] );
		$item_before = filecmd_row( filecmd_table( 'items' ), $item_id );
		$revision = (int) $item_before['content_revision'];

		// Hash mismatch must fail before any binding moves.
		$hash_mismatch = filecmd_dispatch( 'replace', $item_id, array(
			'old_version_id' => $old_version,
			'staged_version_id' => $staged_id,
			'expected_revision' => $revision,
			'idempotency_key' => 'replace-hash-' . bin2hex( random_bytes( 8 ) ),
			'expected_sha256' => str_repeat( '0', 64 ),
		), $users['owner'] );
		$mismatch_error = filecmd_error( $hash_mismatch );
		filecmd_assert( in_array( (int) $mismatch_error['status'], array( 400, 409 ), true ), 'SHA mismatch did not fail closed: ' . (string) wp_json_encode( $mismatch_error ) );
		filecmd_assert( 0 === (int) filecmd_row( filecmd_table( 'item_versions' ), $staged_id )['item_id'], 'Hash mismatch consumed the staged file.' );

		$replace_key = 'replace-' . bin2hex( random_bytes( 8 ) );
		$replaced = filecmd_require_success(
			filecmd_dispatch( 'replace', $item_id, array(
				'old_version_id' => $old_version,
				'staged_version_id' => $staged_id,
				'expected_revision' => $revision,
				'idempotency_key' => $replace_key,
				'expected_sha256' => $new_tmp['sha256'],
				'file_name' => 'replaced.pdf',
			), $users['owner'] ),
			'PDF replacement failed'
		);
		$new_version_id = (int) ( $replaced['version_id'] ?? $replaced['new_version_id'] ?? $staged_id );
		filecmd_assert( $new_version_id > 0, 'Replacement returned no new version locator.' );
		$after_replace_item = filecmd_row( filecmd_table( 'items' ), $item_id );
		filecmd_assert( (int) $after_replace_item['content_revision'] === $revision + 1, 'Replacement did not advance exactly once.' );
		filecmd_assert( filecmd_item_media_columns_absent( $after_replace_item ), 'Replacement reintroduced retired item media columns.' );

		$new_row = filecmd_row( filecmd_table( 'item_versions' ), $new_version_id );
		filecmd_assert( $item_id === (int) $new_row['item_id'] && 'ready' === (string) $new_row['readiness_status'], 'Replacement is not an attached ready version.' );
		filecmd_assert( $new_tmp['ref'] === (string) $new_row['source_value'], 'Replacement locator is wrong.' );
		$new_meta = json_decode( (string) ( $new_row['source_metadata'] ?? '' ), true );
		filecmd_assert( is_array( $new_meta ) && $new_tmp['sha256'] === (string) ( $new_meta['pdf_replacement']['verified_sha256'] ?? '' ), 'Replacement verified digest is wrong.' );
		filecmd_assert( $old_version === (int) ( $new_row['source_version_id'] ?? 0 ), 'Replacement lineage is wrong.' );
		// Replacement must not copy old page refs to new bytes.
		filecmd_assert( null === $toc->read_published_entries( $new_version_id ), 'Replacement copied old page references to new bytes.' );
		$old_after = filecmd_row( filecmd_table( 'item_versions' ), $old_version );
		filecmd_assert( $old_before['source_hash'] === $old_after['source_hash'] && $old_before['source_value'] === $old_after['source_value'], 'Old replacement bytes were mutated.' );
		filecmd_assert( 'ready' !== (string) $old_after['readiness_status'] || 0 === (int) $old_after['is_primary'], 'Old version still presents as the primary ready copy.' );
		// Archive projection hidden by default but old reader bytes retained.
		filecmd_assert( is_array( $toc->read_published_entries( $old_version ) ), 'Old version TOC did not survive replacement.' );
		$projection_after_replace = filecmd_projection( $item_id, $users['owner'] );
		filecmd_assert( $new_version_id === $projection_after_replace['primary_id'], 'Replacement is not the projected primary version.' );
		filecmd_assert( $new_tmp['ref'] === $projection_after_replace['source_value'], 'Replacement did not become the projected download source.' );
		filecmd_assert( in_array( $old_version, $projection_after_replace['version_ids'], true ), 'Old version left the reader projection on replace.' );

		// Exact replay with the same key must be stable; reused key with new
		// params must conflict rather than execute twice.
		$replay = filecmd_require_success(
			filecmd_dispatch( 'replace', $item_id, array(
				'old_version_id' => $old_version,
				'staged_version_id' => $staged_id,
				'expected_revision' => $revision,
				'idempotency_key' => $replace_key,
				'expected_sha256' => $new_tmp['sha256'],
				'file_name' => 'replaced.pdf',
			), $users['owner'] ),
			'Exact replace replay failed'
		);
		filecmd_assert( (int) ( $replay['content_revision'] ?? $after_replace_item['content_revision'] ) === (int) $after_replace_item['content_revision'], 'Exact replay advanced state.' );
		$second_staged_tmp = filecmd_write_storage_pdf( 'replace-second' );
		try {
			$second_staged = filecmd_version( 0, $users['owner'], 'second.pdf', $second_staged_tmp['ref'] );
			$key_reuse = filecmd_dispatch( 'replace', $item_id, array(
				'old_version_id' => $old_version,
				'staged_version_id' => $second_staged,
				'expected_revision' => (int) $after_replace_item['content_revision'],
				'idempotency_key' => $replace_key,
				'expected_sha256' => $second_staged_tmp['sha256'],
			), $users['owner'] );
			$reuse_error = filecmd_error( $key_reuse );
			filecmd_assert( 409 === (int) $reuse_error['status'], 'Reused idempotency key did not conflict.' );
			filecmd_assert( 0 === (int) filecmd_row( filecmd_table( 'item_versions' ), $second_staged )['item_id'], 'Key conflict consumed the second staged file.' );
		} finally {
			@unlink( $second_staged_tmp['path'] );
		}

		// Rollback restores the old copy and preserves both rows/metadata.
		$rollback_key = 'rollback-' . bin2hex( random_bytes( 8 ) );
		$rolled_back = filecmd_require_success(
			filecmd_dispatch( 'rollback', $item_id, array(
				'replacement_version_id' => $new_version_id,
				'expected_revision' => (int) $after_replace_item['content_revision'],
				'idempotency_key' => $rollback_key,
			), $users['owner'] ),
			'PDF rollback failed'
		);
		unset( $rolled_back );
		$after_rollback_item = filecmd_row( filecmd_table( 'items' ), $item_id );
		filecmd_assert( (int) $after_rollback_item['content_revision'] === (int) $after_replace_item['content_revision'] + 1, 'Rollback did not advance exactly once.' );
		filecmd_assert( filecmd_item_media_columns_absent( $after_rollback_item ), 'Rollback reintroduced retired item media columns.' );
		$old_restored = filecmd_row( filecmd_table( 'item_versions' ), $old_version );
		$new_demoted = filecmd_row( filecmd_table( 'item_versions' ), $new_version_id );
		filecmd_assert( 'ready' === (string) $old_restored['readiness_status'] && 1 === (int) $old_restored['is_primary'], 'Rollback did not restore the old primary.' );
		filecmd_assert( 'old.pdf' === (string) $old_restored['original_filename'], 'Rollback mutated old metadata.' );
		filecmd_assert( $old_before['source_hash'] === $old_restored['source_hash'] && $old_before['source_value'] === $old_restored['source_value'], 'Rollback did not preserve the old provider reference.' );
		$new_restored_meta = json_decode( (string) ( $new_demoted['source_metadata'] ?? '' ), true );
		filecmd_assert( is_array( $new_restored_meta ) && $new_tmp['sha256'] === (string) ( $new_restored_meta['pdf_verified_receipt']['sha256'] ?? $new_restored_meta['pdf_replacement']['verified_sha256'] ?? '' ), 'Rollback did not preserve the new verified digest.' );
		filecmd_assert( null === $toc->read_published_entries( $new_version_id ), 'Rollback left page refs on the demoted copy.' );
		$replay_rollback = filecmd_require_success(
			filecmd_dispatch( 'rollback', $item_id, array(
				'replacement_version_id' => $new_version_id,
				'expected_revision' => (int) $after_replace_item['content_revision'],
				'idempotency_key' => $rollback_key,
			), $users['owner'] ),
			'Exact rollback replay failed'
		);
		filecmd_assert( (int) ( $replay_rollback['content_revision'] ?? $after_rollback_item['content_revision'] ) === (int) $after_rollback_item['content_revision'], 'Exact rollback replay advanced state.' );
		filecmd_assert( $old_before['source_hash'] === $old_restored['source_hash'], 'Rollback changed old byte identity.' );
		$projection_after_rollback = filecmd_projection( $item_id, $users['owner'] );
		filecmd_assert( $old_version === $projection_after_rollback['primary_id'], 'Rollback did not restore the projected primary version.' );
		filecmd_assert( $old_before['source_value'] === $projection_after_rollback['source_value'], 'Rollback did not restore the projected download source.' );
		filecmd_assert( ! in_array( $new_version_id, $projection_after_rollback['version_ids'], true ), 'Trashed replacement remained in the reader projection after rollback.' );
		filecmd_assert( 'trashed' === $new_demoted['readiness_status'], 'Rollback did not trash the displaced successor.' );
	} finally {
		@unlink( $old_tmp['path'] );
		@unlink( $new_tmp['path'] );
	}
	return array( 'replace' => 1, 'hash_guard' => 1, 'replay' => 1, 'key_conflict' => 1, 'rollback' => 1, 'byte_preservation' => 1 );
}

/**
 * Canonical file commands leave retired item media columns absent.
 *
 * @param array $users Synthetic WordPress users.
 * @return array Rehearsal measurements.
 */
function filecmd_canonical_only_commands( array $users ): array {
	global $wpdb;
	$actor = $users['admin'];
	$item  = filecmd_item( 'filecmd-canonical-only-' . bin2hex( random_bytes( 4 ) ), $actor, 'publish', 'public' );
	$old   = filecmd_write_storage_pdf( 'canonical-only-old' );
	$new   = filecmd_write_storage_pdf( 'canonical-only-new' );
	try {
		$old_id = filecmd_version( $item, $actor, 'canonical-old.pdf', $old['ref'] );
		$rename = filecmd_require_success(
			filecmd_dispatch(
				'rename',
				$item,
				array(
					'version_id'        => $old_id,
					'file_name'         => 'canonical-renamed.pdf',
					'expected_revision' => 1,
					'idempotency_key'   => 'canonical-rename-' . bin2hex( random_bytes( 8 ) ),
				),
				$actor
			),
			'Canonical rename failed'
		);
		unset( $rename );
		filecmd_assert(
			filecmd_item_media_columns_absent( filecmd_row( filecmd_table( 'items' ), $item ) ),
			'Rename reintroduced retired item media columns.'
		);
		$new_id  = filecmd_version( 0, $actor, 'canonical-new.pdf', $new['ref'] );
		$replace = filecmd_require_success(
			filecmd_dispatch(
				'replace',
				$item,
				array(
					'old_version_id'    => $old_id,
					'staged_version_id' => $new_id,
					'expected_revision' => 2,
					'idempotency_key'   => 'canonical-replace-' . bin2hex( random_bytes( 8 ) ),
					'expected_sha256'   => $new['sha256'],
				),
				$actor
			),
			'Canonical replacement failed'
		);
		unset( $replace );
		filecmd_assert(
			filecmd_item_media_columns_absent( filecmd_row( filecmd_table( 'items' ), $item ) ),
			'Replacement reintroduced retired item media columns.'
		);
		filecmd_assert( filecmd_projection( $item, $actor )['primary_id'] === $new_id, 'Replacement ignored the canonical primary version.' );
		$rollback = filecmd_require_success(
			filecmd_dispatch(
				'rollback',
				$item,
				array(
					'replacement_version_id' => $new_id,
					'expected_revision'      => 3,
					'idempotency_key'        => 'canonical-rollback-' . bin2hex( random_bytes( 8 ) ),
				),
				$actor
			),
			'Canonical rollback failed'
		);
		unset( $rollback );
		filecmd_assert(
			filecmd_item_media_columns_absent( filecmd_row( filecmd_table( 'items' ), $item ) ),
			'Rollback reintroduced retired item media columns.'
		);
		filecmd_assert( filecmd_projection( $item, $actor )['primary_id'] === $old_id, 'Rollback did not restore the canonical primary version.' );
	} finally {
		wp_delete_file( $old['path'] );
		wp_delete_file( $new['path'] );
	}

	$cover_item = filecmd_item( 'filecmd-nonprimary-cover-' . bin2hex( random_bytes( 4 ) ), $actor, 'publish', 'public' );
	$primary    = filecmd_write_storage_pdf( 'nonprimary-cover-primary' );
	$secondary  = filecmd_write_storage_pdf( 'nonprimary-cover-secondary' );
	$staged     = filecmd_write_storage_pdf( 'nonprimary-cover-staged' );
	try {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Set only disposable cover sentinels for this rehearsal.
		$cover_update = $wpdb->update(
			filecmd_table( 'items' ),
			array(
				'thumbnail_path' => 'covers/root-matching.jpg',
				'og_image_path'  => 'covers/root-matching-og.jpg',
			),
			array( 'id' => $cover_item )
		);
		filecmd_assert( 1 === (int) $cover_update, 'Nonprimary cover fixture could not be written.' );
		$primary_id   = filecmd_version( $cover_item, $actor, 'primary.pdf', $primary['ref'] );
		$secondary_id = filecmd_version( $cover_item, $actor, 'secondary.pdf', $secondary['ref'], null, array( 'is_primary' => 0 ) );
		$staged_id    = filecmd_version( 0, $actor, 'secondary-new.pdf', $staged['ref'] );
		$replaced     = filecmd_require_success(
			filecmd_dispatch(
				'replace',
				$cover_item,
				array(
					'old_version_id'    => $secondary_id,
					'staged_version_id' => $staged_id,
					'expected_revision' => 1,
					'idempotency_key'   => 'nonprimary-cover-replace-' . bin2hex( random_bytes( 8 ) ),
					'expected_sha256'   => $staged['sha256'],
				),
				$actor
			),
			'Nonprimary replacement failed'
		);
		filecmd_assert( false === ( $replaced['cover_cleared'] ?? true ), 'A nonprimary version cleared an unbound cover.' );
		$cover_after = filecmd_row( filecmd_table( 'items' ), $cover_item );
		filecmd_assert(
			'covers/root-matching.jpg' === (string) $cover_after['thumbnail_path']
			&& 'covers/root-matching-og.jpg' === (string) $cover_after['og_image_path'],
			'Nonprimary replacement changed the unbound cover paths.'
		);
		filecmd_assert(
			filecmd_item_media_columns_absent( $cover_after ),
			'Replacement reintroduced retired item media columns.'
		);
		filecmd_assert(
			1 === (int) filecmd_row( filecmd_table( 'item_versions' ), $primary_id )['is_primary']
			&& 0 === (int) filecmd_row( filecmd_table( 'item_versions' ), $secondary_id )['is_primary']
			&& 0 === (int) filecmd_row( filecmd_table( 'item_versions' ), $staged_id )['is_primary'],
			'Nonprimary replacement changed canonical primary flags.'
		);
	} finally {
		wp_delete_file( $primary['path'] );
		wp_delete_file( $secondary['path'] );
		wp_delete_file( $staged['path'] );
	}
	return array(
		'rename_absent_columns'      => 1,
		'replace_absent_columns'     => 1,
		'rollback_absent_columns'    => 1,
		'nonprimary_cover_preserved' => 1,
	);
}

/** Another subscriber's staged file cannot be claimed by a non-editor owner. */
function filecmd_staged_ownership_case( array $users ): array {
	$item_id = filecmd_item( 'filecmd-staged-owner-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$own_tmp = filecmd_write_storage_pdf( 'staged-own' );
	try {
		$old_version = filecmd_version( $item_id, $users['owner'], 'old.pdf', $own_tmp['ref'] );
		$own_staged = filecmd_version( 0, $users['owner'], 'own.pdf', $own_tmp['ref'] );
		$foreign_staged = filecmd_version( 0, $users['generic'], 'foreign.pdf', $own_tmp['ref'] );
		$before_item = filecmd_row( filecmd_table( 'items' ), $item_id );
		$denied = filecmd_dispatch( 'replace', $item_id, array(
			'old_version_id' => $old_version,
			'staged_version_id' => $foreign_staged,
			'expected_revision' => (int) $before_item['content_revision'],
			'idempotency_key' => 'staged-owner-' . bin2hex( random_bytes( 8 ) ),
			'expected_sha256' => $own_tmp['sha256'],
		), $users['owner'] );
		filecmd_assert( is_wp_error( $denied ) && 403 === (int) ( $denied->get_error_data()['status'] ?? 0 ), 'Foreign staged file was claimable.' );
		filecmd_assert( 0 === (int) filecmd_row( filecmd_table( 'item_versions' ), $foreign_staged )['item_id'], 'Denied claim attached the foreign staged file.' );
		filecmd_assert( 0 === (int) filecmd_row( filecmd_table( 'item_versions' ), $own_staged )['item_id'], 'Denied claim consumed the owner staged file.' );
		filecmd_assert( (int) filecmd_row( filecmd_table( 'items' ), $item_id )['content_revision'] === (int) $before_item['content_revision'], 'Denied claim advanced the revision.' );
	} finally {
		@unlink( $own_tmp['path'] );
	}
	return array( 'ownership_guard' => 1 );
}

function filecmd_unsupported_lms_private( array $users ): array {
	global $wpdb;
	// LMS-owned projection must fail closed.
	$lms_item = filecmd_item( 'filecmd-lms-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$lms_tmp = filecmd_write_storage_pdf( 'lms-owned' );
	try {
		$lms_version = filecmd_version( $lms_item, $users['owner'], 'lms.pdf', $lms_tmp['ref'] );
		filecmd_assert( 1 === (int) $wpdb->update( filecmd_table( 'items' ), array(
			'lms_mode'   => 1,
			'extra_data' => wp_json_encode( array( 'lms_course_id' => 901, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) ),
		), array( 'id' => $lms_item ) ), 'LMS ownership fixture could not be marked.' );
		$lms_row = filecmd_row( filecmd_table( 'items' ), $lms_item );
		$denied = filecmd_dispatch( 'rename', $lms_item, array(
			'version_id' => $lms_version,
			'file_name' => 'lms-renamed.pdf',
			'expected_revision' => (int) $lms_row['content_revision'],
			'idempotency_key' => 'lms-' . bin2hex( random_bytes( 8 ) ),
		), $users['owner'] );
		$denied_error = filecmd_error( $denied );
		filecmd_assert( in_array( (int) $denied_error['status'], array( 400, 403, 409 ), true ), 'LMS-owned rename was allowed.' );
	} finally {
		@unlink( $lms_tmp['path'] );
	}

	// Unsupported provider type and private import must not attach.
	$unsupported_item = filecmd_item( 'filecmd-unsupported-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$unsupported_tmp = filecmd_write_storage_pdf( 'unsupported-staged' );
	try {
		$old_version = filecmd_version( $unsupported_item, $users['owner'], 'old.pdf', $unsupported_tmp['ref'] );
		$provider_staged = filecmd_version( 0, $users['owner'], 'provider.pdf', 'provider-object-1', null, array(
			'source_type' => 'youtube',
			'provider_managed' => 1,
		) );
		$unsupported_row = filecmd_row( filecmd_table( 'items' ), $unsupported_item );
		$rejected = filecmd_dispatch( 'replace', $unsupported_item, array(
			'old_version_id' => $old_version,
			'staged_version_id' => $provider_staged,
			'expected_revision' => (int) $unsupported_row['content_revision'],
			'idempotency_key' => 'unsupported-' . bin2hex( random_bytes( 8 ) ),
			'expected_sha256' => $unsupported_tmp['sha256'],
		), $users['owner'] );
		$rejected_error = filecmd_error( $rejected );
		filecmd_assert( in_array( (int) $rejected_error['status'], array( 400, 403, 409, 415 ), true ), 'Unsupported provider staged file was accepted.' );
		filecmd_assert( 0 === (int) filecmd_row( filecmd_table( 'item_versions' ), $provider_staged )['item_id'], 'Rejected provider file was attached.' );
	} finally {
		@unlink( $unsupported_tmp['path'] );
	}
	return array( 'lms_closed' => 1, 'unsupported_closed' => 1 );
}

function filecmd_faulty_wpdb( string $mode ): wpdb {
	global $wpdb;
	if ( ! class_exists( 'Filecmd_Faulty_WPDB' ) ) {
		class Filecmd_Faulty_WPDB extends wpdb {
			public string $fault_mode = '';

			public function query( $query ) {
				$sql = ltrim( (string) $query );
				$head = strtoupper( substr( $sql, 0, 18 ) );
				$is_write = 0 === strpos( $head, 'UPDATE ' ) || 0 === strpos( $head, 'INSERT ' );
				if ( 'version_write' === $this->fault_mode && $is_write && false !== stripos( $sql, 'item_versions' ) ) {
					$this->last_error = 'fixture file command fault';
					return false;
				}
				if ( 'commit' === $this->fault_mode && 0 === strpos( $head, 'COMMIT' ) ) {
					$this->last_error = 'fixture commit fault';
					return false;
				}
				if ( 'start' === $this->fault_mode && 0 === strpos( $head, 'START TRANSACTION' ) ) {
					$this->last_error = 'fixture start fault';
					return false;
				}
				return parent::query( $query );
			}
		}
	}
	$faulty = new Filecmd_Faulty_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$faulty->set_prefix( $wpdb->prefix );
	$faulty->fault_mode = $mode;
	return $faulty;
}

/** Run one dispatch with a swapped faulty wpdb, always restoring the real one. */
function filecmd_with_faulty_wpdb( string $mode, callable $work ) {
	global $wpdb;
	$original = $wpdb;
	$GLOBALS['wpdb'] = filecmd_faulty_wpdb( $mode );
	try {
		return $work();
	} finally {
		$GLOBALS['wpdb'] = $original;
		// Never leak an open transaction into the next case.
		try {
			$original->query( 'ROLLBACK' );
		} catch ( Throwable $ignored ) {
			unset( $ignored );
		}
	}
}

/** Ensure a disposable 32-byte encryption key exists for encrypted stages. */
function filecmd_ensure_encryption_key(): void {
	$key = get_option( 'free_library_encryption_key', false );
	if ( ! is_string( $key ) || 32 !== strlen( $key ) ) {
		update_option( 'free_library_encryption_key', bin2hex( random_bytes( 16 ) ), false );
	}
	$check = get_option( 'free_library_encryption_key', false );
	filecmd_assert( is_string( $check ) && 32 === strlen( $check ), 'Disposable encryption key could not be established.' );
}

/**
 * Google staged replacement through the injected synthetic Drive API.
 * Plain and encrypted stages must both verify; an exact replay with the
 * ORIGINAL expected_revision must succeed without a second provider download.
 */
function filecmd_google_replace_cases( array $users ): array {
	$drive = $GLOBALS['filecmd_drive'] ?? null;
	filecmd_assert( $drive instanceof Filecmd_Synthetic_Drive_API, 'Synthetic Drive API is unavailable.' );
	filecmd_ensure_encryption_key();
	// Published projection items need the admin principal (see above).
	$users['owner'] = $users['admin'];
	$counts = array( 'plain' => 0, 'encrypted' => 0, 'replay_without_redownload' => 0 );

	foreach ( array( 'plain', 'encrypted' ) as $mode ) {
		$item_id = filecmd_item( 'filecmd-google-' . $mode . '-' . bin2hex( random_bytes( 4 ) ), $users['owner'], 'publish', 'public' );
		$old_tmp = filecmd_write_storage_pdf( 'google-old-' . $mode );
		$plain_bytes = filecmd_pdf_bytes( 'google-new-' . $mode );
		$plain_sha = hash( 'sha256', $plain_bytes );
		$object_id = 'drive-object-' . bin2hex( random_bytes( 6 ) );
		$is_encrypted = 'encrypted' === $mode ? 1 : 0;
		if ( $is_encrypted ) {
			$ciphertext = free_library_encrypt( $plain_bytes );
			filecmd_assert( ! is_wp_error( $ciphertext ) && is_string( $ciphertext ), 'Synthetic encryption failed.' );
			$drive->objects[ $object_id ] = $ciphertext;
		} else {
			$drive->objects[ $object_id ] = $plain_bytes;
		}
		try {
			$old_version = filecmd_version( $item_id, $users['owner'], 'google-old.pdf', $old_tmp['ref'] );
			$staged_id = filecmd_version( 0, $users['owner'], 'google-new.pdf', $object_id, filecmd_provider_hash( 'google_drive', $object_id ), array(
				'source_type'  => 'google_drive',
				'is_encrypted' => $is_encrypted,
			) );
			$before = filecmd_row( filecmd_table( 'items' ), $item_id );
			$revision = (int) $before['content_revision'];
			$downloads_before = $drive->downloads;
			$key = 'google-' . $mode . '-' . bin2hex( random_bytes( 8 ) );
			$payload = array(
				'old_version_id' => $old_version,
				'staged_version_id' => $staged_id,
				'expected_revision' => $revision,
				'idempotency_key' => $key,
				'expected_sha256' => $plain_sha,
			);
			$replaced = filecmd_require_success( filecmd_dispatch( 'replace', $item_id, $payload, $users['owner'] ), 'Google staged replacement failed (' . $mode . ')' );
			$new_id = (int) ( $replaced['new_version_id'] ?? 0 );
			filecmd_assert( $new_id === $staged_id, 'Google replacement did not attach the staged version.' );
			filecmd_assert( 1 === $drive->downloads - $downloads_before, 'Google replacement did not perform exactly one provider download.' );
			$new_row = filecmd_row( filecmd_table( 'item_versions' ), $new_id );
			$new_meta = filecmd_version_meta( $new_row );
			filecmd_assert( $plain_sha === (string) ( $new_meta['pdf_replacement']['verified_sha256'] ?? '' ), 'Google replacement verified digest is wrong (' . $mode . ').' );
			$projection = filecmd_projection( $item_id, $users['owner'] );
			filecmd_assert( $new_id === $projection['primary_id'], 'Google replacement is not the projected primary.' );
			filecmd_assert( in_array( $old_version, $projection['version_ids'], true ), 'Google replacement dropped the old version from the projection.' );

			// Exact replay with the ORIGINAL expected_revision: same receipt,
			// no second provider I/O. Never retry with the updated revision.
			$replay = filecmd_require_success( filecmd_dispatch( 'replace', $item_id, $payload, $users['owner'] ), 'Google exact replay failed (' . $mode . ')' );
			filecmd_assert( true === ( $replay['replay'] ?? false ), 'Google exact replay was not marked as a replay.' );
			filecmd_assert( 1 === $drive->downloads - $downloads_before, 'Google exact replay performed a second provider download.' );
			$counts[ $mode ] = 1;
			$counts['replay_without_redownload']++;
		} finally {
			unset( $drive->objects[ $object_id ] );
			@unlink( $old_tmp['path'] );
		}
	}
	return $counts;
}

function filecmd_transaction_rollback( array $users ): array {
	global $wpdb;
	$counts = array( 'sql_rollback' => 0, 'commit_refused' => 0, 'start_refused' => 0, 'nested_refused' => 0 );

	// Mid-transaction version-write fault must roll back everything.
	$item_id = filecmd_item( 'filecmd-txn-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$tmp = filecmd_write_storage_pdf( 'txn-old' );
	$new_tmp = filecmd_write_storage_pdf( 'txn-new' );
	try {
		$old_version = filecmd_version( $item_id, $users['owner'], 'txn-old.pdf', $tmp['ref'] );
		$staged_id = filecmd_version( 0, $users['owner'], 'txn-new.pdf', $new_tmp['ref'] );
		$before_item = filecmd_row( filecmd_table( 'items' ), $item_id );
		$before_old = filecmd_row( filecmd_table( 'item_versions' ), $old_version );
		$before_staged = filecmd_row( filecmd_table( 'item_versions' ), $staged_id );
		$result = filecmd_with_faulty_wpdb( 'version_write', static function () use ( $item_id, $old_version, $staged_id, $before_item, $new_tmp, $users ) {
			return filecmd_dispatch( 'replace', $item_id, array(
				'old_version_id' => $old_version,
				'staged_version_id' => $staged_id,
				'expected_revision' => (int) $before_item['content_revision'],
				'idempotency_key' => 'txn-' . bin2hex( random_bytes( 8 ) ),
				'expected_sha256' => $new_tmp['sha256'],
			), $users['owner'] );
		} );
		filecmd_assert( is_wp_error( $result ) && 500 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'Faulted replace did not return the bounded 500: ' . (string) wp_json_encode( filecmd_error( $result ) ) );
		filecmd_assert( filecmd_row( filecmd_table( 'items' ), $item_id ) === $before_item, 'Faulted replace committed item state.' );
		filecmd_assert( filecmd_row( filecmd_table( 'item_versions' ), $old_version ) === $before_old, 'Faulted replace changed the old version.' );
		filecmd_assert( filecmd_row( filecmd_table( 'item_versions' ), $staged_id ) === $before_staged, 'Faulted replace consumed the staged version.' );
		$counts['sql_rollback'] = 1;
	} finally {
		@unlink( $tmp['path'] );
		@unlink( $new_tmp['path'] );
	}

	// A failed COMMIT must never be reported as success.
	$commit_item = filecmd_item( 'filecmd-txn-commit-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$commit_old = filecmd_write_storage_pdf( 'txn-commit-old' );
	$commit_new = filecmd_write_storage_pdf( 'txn-commit-new' );
	try {
		$commit_old_id = filecmd_version( $commit_item, $users['owner'], 'txn-commit-old.pdf', $commit_old['ref'] );
		$commit_staged_id = filecmd_version( 0, $users['owner'], 'txn-commit-new.pdf', $commit_new['ref'] );
		$commit_before = filecmd_row( filecmd_table( 'items' ), $commit_item );
		$commit_result = filecmd_with_faulty_wpdb( 'commit', static function () use ( $commit_item, $commit_old_id, $commit_staged_id, $commit_before, $commit_new, $users ) {
			return filecmd_dispatch( 'replace', $commit_item, array(
				'old_version_id' => $commit_old_id,
				'staged_version_id' => $commit_staged_id,
				'expected_revision' => (int) $commit_before['content_revision'],
				'idempotency_key' => 'txn-commit-' . bin2hex( random_bytes( 8 ) ),
				'expected_sha256' => $commit_new['sha256'],
			), $users['owner'] );
		} );
		filecmd_assert( is_wp_error( $commit_result ), 'COMMIT failure was reported as success.' );
		filecmd_assert( (int) filecmd_row( filecmd_table( 'items' ), $commit_item )['content_revision'] === (int) $commit_before['content_revision'], 'COMMIT failure advanced the revision.' );
		$counts['commit_refused'] = 1;
	} finally {
		@unlink( $commit_old['path'] );
		@unlink( $commit_new['path'] );
	}

	// A failed START must never proceed into autocommitted partial writes.
	$start_item = filecmd_item( 'filecmd-txn-start-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$start_tmp = filecmd_write_storage_pdf( 'txn-start' );
	try {
		$start_version = filecmd_version( $start_item, $users['owner'], 'txn-start.pdf', $start_tmp['ref'] );
		$start_before_item = filecmd_row( filecmd_table( 'items' ), $start_item );
		$start_before_version = filecmd_row( filecmd_table( 'item_versions' ), $start_version );
		$start_result = filecmd_with_faulty_wpdb( 'start', static function () use ( $start_item, $start_version, $start_before_item, $users ) {
			return filecmd_dispatch( 'rename', $start_item, array(
				'version_id' => $start_version,
				'file_name' => 'txn-start-renamed.pdf',
				'expected_revision' => (int) $start_before_item['content_revision'],
				'idempotency_key' => 'txn-start-' . bin2hex( random_bytes( 8 ) ),
			), $users['owner'] );
		} );
		filecmd_assert( is_wp_error( $start_result ), 'START failure proceeded into the command.' );
		filecmd_assert( filecmd_row( filecmd_table( 'items' ), $start_item ) === $start_before_item, 'START failure changed item state.' );
		filecmd_assert( filecmd_row( filecmd_table( 'item_versions' ), $start_version ) === $start_before_version, 'START failure changed version state.' );
		$counts['start_refused'] = 1;
	} finally {
		@unlink( $start_tmp['path'] );
	}

	// An already-open caller transaction must be refused, never joined.
	$nested_item = filecmd_item( 'filecmd-txn-nested-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$nested_tmp = filecmd_write_storage_pdf( 'txn-nested' );
	try {
		$nested_version = filecmd_version( $nested_item, $users['owner'], 'txn-nested.pdf', $nested_tmp['ref'] );
		$nested_before_item = filecmd_row( filecmd_table( 'items' ), $nested_item );
		$nested_before_version = filecmd_row( filecmd_table( 'item_versions' ), $nested_version );
		filecmd_assert( false !== $wpdb->query( 'START TRANSACTION' ), 'Caller transaction could not start.' );
		try {
			$nested_result = filecmd_dispatch( 'rename', $nested_item, array(
				'version_id' => $nested_version,
				'file_name' => 'txn-nested-renamed.pdf',
				'expected_revision' => (int) $nested_before_item['content_revision'],
				'idempotency_key' => 'txn-nested-' . bin2hex( random_bytes( 8 ) ),
			), $users['owner'] );
			filecmd_assert( is_wp_error( $nested_result ), 'Open caller transaction was joined instead of refused.' );
		} finally {
			$wpdb->query( 'ROLLBACK' );
		}
		filecmd_assert( filecmd_row( filecmd_table( 'items' ), $nested_item ) === $nested_before_item, 'Nested refusal changed item state.' );
		filecmd_assert( filecmd_row( filecmd_table( 'item_versions' ), $nested_version ) === $nested_before_version, 'Nested refusal changed version state.' );
		$counts['nested_refused'] = 1;
	} finally {
		@unlink( $nested_tmp['path'] );
	}

	return $counts;
}

function filecmd_parallel_replace_race( string $label ): array {
	$directory = sys_get_temp_dir() . '/free-library-filecmd-' . bin2hex( random_bytes( 6 ) );
	filecmd_assert( mkdir( $directory, 0700, true ), $label . ' barrier could not be created.' );
	$processes = array();
	$exit_codes = array();
	try {
		$environment = getenv();
		filecmd_assert( is_array( $environment ), $label . ' worker environment could not be read.' );
		for ( $index = 0; $index < 2; $index++ ) {
			$child_environment = $environment;
			$child_environment['FILECMD_REHEARSAL_CHILD_MODE'] = 'file_replace_race';
			$child_environment['FILECMD_REHEARSAL_CHILD_INDEX'] = (string) $index;
			$child_environment['FILECMD_REHEARSAL_WORKER'] = '1';
			$child_environment['FILECMD_REHEARSAL_BARRIER'] = $directory;
			$descriptors = array(
				0 => array( 'file', '/dev/null', 'r' ),
				1 => array( 'file', $directory . '/stdout-' . $index, 'w' ),
				2 => array( 'file', $directory . '/stderr-' . $index, 'w' ),
			);
			$process = proc_open( array( PHP_BINARY, __FILE__ ), $descriptors, $pipes, __DIR__, $child_environment, array( 'bypass_shell' => true ) );
			filecmd_assert( is_resource( $process ), $label . ' worker could not start.' );
			$processes[ $index ] = $process;
		}
		$deadline = microtime( true ) + 30.0;
		while ( microtime( true ) < $deadline ) {
			foreach ( $processes as $index => $process ) {
				if ( isset( $exit_codes[ $index ] ) ) continue;
				$status = proc_get_status( $process );
				if ( ! $status['running'] ) $exit_codes[ $index ] = (int) $status['exitcode'];
			}
			if ( file_exists( $directory . '/ready-0' ) && file_exists( $directory . '/ready-1' ) ) break;
			if ( count( $exit_codes ) === count( $processes ) ) break;
			usleep( 10000 );
		}
		if ( ! file_exists( $directory . '/ready-0' ) || ! file_exists( $directory . '/ready-1' ) ) {
			throw new File_Command_Rehearsal_Failure( $label . ' workers did not reach the barrier.' );
		}
		file_put_contents( $directory . '/go', '1', LOCK_EX );
		$running = array_keys( $processes );
		while ( $running && microtime( true ) < $deadline ) {
			foreach ( $running as $position => $index ) {
				$status = proc_get_status( $processes[ $index ] );
				if ( ! $status['running'] ) {
					$exit_codes[ $index ] = (int) $status['exitcode'];
					unset( $running[ $position ] );
				}
			}
			$running = array_values( $running );
			if ( $running ) usleep( 10000 );
		}
		if ( $running ) {
			foreach ( $running as $index ) proc_terminate( $processes[ $index ], 15 );
			throw new File_Command_Rehearsal_Failure( $label . ' worker timed out.' );
		}
		$results = array();
		for ( $index = 0; $index < 2; $index++ ) {
			$close_status = proc_close( $processes[ $index ] );
			$status = $exit_codes[ $index ] ?? $close_status;
			$raw = file_get_contents( $directory . '/stdout-' . $index );
			filecmd_assert( is_string( $raw ) && '' !== trim( $raw ), $label . ' worker ' . $index . ' returned no result.' );
			$lines = preg_split( '/\R/', trim( $raw ) );
			$decoded = json_decode( (string) end( $lines ), true );
			filecmd_assert( is_array( $decoded ) && 0 === (int) $status, $label . ' worker ' . $index . ' returned a failed result.' );
			$results[] = $decoded;
		}
		return $results;
	} finally {
		foreach ( $processes as $process ) {
			if ( ! is_resource( $process ) ) continue;
			$status = proc_get_status( $process );
			if ( $status['running'] ) @proc_terminate( $process, 15 );
		}
		foreach ( $processes as $process ) if ( is_resource( $process ) ) @proc_close( $process );
		foreach ( glob( $directory . '/*' ) ?: array() as $file ) @unlink( $file );
		@rmdir( $directory );
	}
}

function filecmd_concurrent_guard( array $users ): array {
	$item_id = filecmd_item( 'filecmd-race-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$old_tmp = filecmd_write_storage_pdf( 'race-old' );
	$first_tmp = filecmd_write_storage_pdf( 'race-first' );
	$second_tmp = filecmd_write_storage_pdf( 'race-second' );
	$paths = array( $old_tmp['path'], $first_tmp['path'], $second_tmp['path'] );
	try {
		$old_version = filecmd_version( $item_id, $users['owner'], 'race-old.pdf', $old_tmp['ref'] );
		$first_staged = filecmd_version( 0, $users['owner'], 'race-first.pdf', $first_tmp['ref'] );
		$second_staged = filecmd_version( 0, $users['owner'], 'race-second.pdf', $second_tmp['ref'] );
		$item_row = filecmd_row( filecmd_table( 'items' ), $item_id );
		$revision = (int) $item_row['content_revision'];
		putenv( 'FILECMD_RACE_ITEM_ID=' . $item_id );
		putenv( 'FILECMD_RACE_ACTOR_ID=' . $users['owner'] );
		putenv( 'FILECMD_RACE_REVISION=' . $revision );
		putenv( 'FILECMD_RACE_OLD_ID=' . $old_version );
		putenv( 'FILECMD_RACE_FIRST_ID=' . $first_staged );
		putenv( 'FILECMD_RACE_SECOND_ID=' . $second_staged );
		putenv( 'FILECMD_RACE_HASH_FIRST=' . $first_tmp['sha256'] );
		putenv( 'FILECMD_RACE_HASH_SECOND=' . $second_tmp['sha256'] );
		putenv( 'FILECMD_RACE_REF_FIRST=' . $first_tmp['ref'] );
		putenv( 'FILECMD_RACE_REF_SECOND=' . $second_tmp['ref'] );
		putenv( 'FILECMD_RACE_BYTES_FIRST=' . base64_encode( $first_tmp['bytes'] ) );
		putenv( 'FILECMD_RACE_BYTES_SECOND=' . base64_encode( $second_tmp['bytes'] ) );
		try {
			$results = filecmd_parallel_replace_race( 'file replace race' );
		} finally {
			foreach ( array( 'FILECMD_RACE_ITEM_ID', 'FILECMD_RACE_ACTOR_ID', 'FILECMD_RACE_REVISION', 'FILECMD_RACE_OLD_ID', 'FILECMD_RACE_FIRST_ID', 'FILECMD_RACE_SECOND_ID', 'FILECMD_RACE_HASH_FIRST', 'FILECMD_RACE_HASH_SECOND', 'FILECMD_RACE_REF_FIRST', 'FILECMD_RACE_REF_SECOND', 'FILECMD_RACE_BYTES_FIRST', 'FILECMD_RACE_BYTES_SECOND' ) as $key ) {
				putenv( $key );
			}
		}
		$wins = array_values( array_filter( $results, static fn( $value ): bool => isset( $value['content_revision'] ) || isset( $value['version_id'] ) || isset( $value['new_version_id'] ) ) );
		$conflicts = array_values( array_filter( $results, static fn( $value ): bool => 409 === (int) ( $value['status'] ?? 0 ) ) );
		filecmd_assert( 1 === count( $wins ) && 1 === count( $conflicts ), 'Replace race did not produce one winner and one 409 conflict.' );
		$final = filecmd_row( filecmd_table( 'items' ), $item_id );
		filecmd_assert( $revision + 1 === (int) $final['content_revision'], 'Replace race final revision is not exactly one advance.' );
		return array( 'wins' => 1, 'conflicts' => 1 );
	} finally {
		foreach ( $paths as $path ) @unlink( $path );
	}
}

function filecmd_child_main(): array {
	$mode = (string) getenv( 'FILECMD_REHEARSAL_CHILD_MODE' );
	$index = (int) getenv( 'FILECMD_REHEARSAL_CHILD_INDEX' );
	$barrier = (string) getenv( 'FILECMD_REHEARSAL_BARRIER' );
	if ( 'author_alias_append' === $mode ) {
		if ( ! defined( 'ABSPATH' ) ) {
			require_once '/var/www/html/wp-load.php';
		}
		require_once __DIR__ . '/author-alias-persistence-rehearsal.php';
		return filecmd_author_alias_child_main();
	}
	filecmd_assert( 'file_replace_race' === $mode, 'Unknown rehearsal child mode.' );
	filecmd_assert( 1 === preg_match( '/\A\/tmp\/free-library-filecmd-[a-f0-9]+\z/', $barrier ), 'Invalid rehearsal child barrier.' );
	$users = filecmd_bootstrap();
	filecmd_assert( false !== file_put_contents( $barrier . '/ready-' . $index, '1', LOCK_EX ), 'Rehearsal child could not publish readiness.' );
	$deadline = microtime( true ) + 30.0;
	while ( ! file_exists( $barrier . '/go' ) && microtime( true ) < $deadline ) usleep( 10000 );
	filecmd_assert( file_exists( $barrier . '/go' ), 'Rehearsal child did not receive the release barrier.' );
	$item_id = (int) getenv( 'FILECMD_RACE_ITEM_ID' );
	$actor_id = (int) getenv( 'FILECMD_RACE_ACTOR_ID' );
	$revision = (int) getenv( 'FILECMD_RACE_REVISION' );
	$old_id = (int) getenv( 'FILECMD_RACE_OLD_ID' );
	$staged_id = 0 === $index ? (int) getenv( 'FILECMD_RACE_FIRST_ID' ) : (int) getenv( 'FILECMD_RACE_SECOND_ID' );
	$hash = 0 === $index ? (string) getenv( 'FILECMD_RACE_HASH_FIRST' ) : (string) getenv( 'FILECMD_RACE_HASH_SECOND' );
	filecmd_assert( $item_id > 0 && $actor_id > 0 && $revision > 0 && $old_id > 0 && $staged_id > 0 && 64 === strlen( $hash ), 'Race child inputs are incomplete.' );
	// Each child container has its own filesystem: reconstruct this child's
	// staged bytes from the bounded out-of-band payload under the shared ref.
	$ref = 0 === $index ? (string) getenv( 'FILECMD_RACE_REF_FIRST' ) : (string) getenv( 'FILECMD_RACE_REF_SECOND' );
	$raw_bytes = 0 === $index ? (string) getenv( 'FILECMD_RACE_BYTES_FIRST' ) : (string) getenv( 'FILECMD_RACE_BYTES_SECOND' );
	$decoded_bytes = base64_decode( $raw_bytes, true );
	filecmd_assert( '' !== $ref && is_string( $decoded_bytes ) && '' !== $decoded_bytes, 'Race child bytes are incomplete.' );
	filecmd_assert( hash_equals( $hash, hash( 'sha256', $decoded_bytes ) ), 'Race child bytes do not match the staged digest.' );
	filecmd_register_storage_bytes( $ref, $decoded_bytes );
	$result = filecmd_dispatch( 'replace', $item_id, array(
		'old_version_id' => $old_id,
		'staged_version_id' => $staged_id,
		'expected_revision' => $revision,
		'idempotency_key' => 'race-' . $index . '-' . bin2hex( random_bytes( 6 ) ),
		'expected_sha256' => $hash,
	), $actor_id );
	return is_wp_error( $result ) ? filecmd_error( $result ) : (array) $result;
}

/** Real DB and managed local bytes: reversible trash, default replacement, explicit purge. */
function filecmd_trash_lifecycle( array $users ): array {
	global $wpdb;
	$actor = $users['admin'];
	wp_set_current_user( $actor );
	$items = filecmd_table( 'items' );
	$versions = filecmd_table( 'item_versions' );
	$item = filecmd_item( 'filecmd-trash-' . bin2hex( random_bytes( 4 ) ), $actor, 'publish', 'public' );
	// WordPress mount is intentionally read-only; use disposable container temp storage.
	$upload_root = sys_get_temp_dir() . '/filecmd-managed-' . bin2hex( random_bytes( 6 ) );
	$upload_filter = static function( $upload ) use ( $upload_root ) {
		$upload['basedir'] = $upload_root;
		$upload['path'] = $upload_root;
		return $upload;
	};
	add_filter( 'upload_dir', $upload_filter );
	$storage = new Free_Library_Local_Storage();
	$ref = 'free-library/filecmd-trash-' . bin2hex( random_bytes( 6 ) ) . '.pdf';
	$path = $storage->get_writable_path( $ref );
	filecmd_assert( is_string( $path ) && false !== file_put_contents( $path, filecmd_pdf_bytes( 'trash' ) ), 'Managed trash fixture could not be written.' );
	$version = filecmd_version( $item, $actor, 'trash.pdf', $ref, null, array( 'provider_managed' => 1 ) );
	filecmd_publish_toc( $version, $actor );
	$toc_table = filecmd_toc_table();
	$toc_before = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$toc_table} WHERE version_id = %d", $version ), ARRAY_A );
	$svc = new Free_Library_Item_File_Service();
	$params = array( 'version_id' => $version, 'expected_revision' => 1, 'idempotency_key' => 'trash-default-' . bin2hex( random_bytes( 8 ) ) );
	$historical_copy = array();
	try {
		$projection_before_trash = filecmd_projection( $item, $actor );
		filecmd_assert( $projection_before_trash['primary_id'] === $version && $projection_before_trash['source_value'] === $ref, 'Canonical primary projection was not ready before trash.' );
		filecmd_require_success( $svc->preview_trash( $item, $params, $actor ), 'Trash preview failed' );
		filecmd_assert( 'ready' === filecmd_row( $versions, $version )['readiness_status'], 'Preview changed readiness.' );
		filecmd_require_success( $svc->execute_trash( $item, $params, $actor ), 'Trash failed' );
		$trashed = filecmd_row( $versions, $version );
		$marker = filecmd_version_meta( $trashed )['file_trash_v1'] ?? array();
		filecmd_assert( 'trashed' === $trashed['readiness_status'] && is_file( $path ), 'Trash removed bytes or left file ready.' );
		$marker_keys = array_keys( $marker );
		sort( $marker_keys );
		$schema_2_keys = array( 'schema_version', 'trashed_at', 'trashed_by', 'purge_after', 'retention_days', 'previous_is_primary' );
		sort( $schema_2_keys );
		filecmd_assert( 2 === ( $marker['schema_version'] ?? 0 ) && $schema_2_keys === $marker_keys && 30 === ( $marker['retention_days'] ?? null ) && 30 * DAY_IN_SECONDS === strtotime( $marker['purge_after'] . ' UTC' ) - strtotime( $marker['trashed_at'] . ' UTC' ), 'Default retention uses the exact schema-2 marker.' );
		filecmd_assert(
			filecmd_item_media_columns_absent( filecmd_row( $items, $item ) ),
			'Trash reintroduced retired item media columns.'
		);
		$projection_after_trash = filecmd_projection( $item, $actor );
		filecmd_assert( 0 === $projection_after_trash['primary_id'] && '' === $projection_after_trash['source_value'] && ! in_array( $version, $projection_after_trash['version_ids'], true ), 'Trashed canonical source remained in reader projection.' );
		$replay = filecmd_require_success( $svc->execute_trash( $item, $params, $actor ), 'Trash replay failed' );
		filecmd_assert( ! empty( $replay['replay'] ) && 2 === (int) filecmd_row( $items, $item )['content_revision'], 'Trash replay advanced revision.' );
		$list = filecmd_require_success( $svc->list_trash( $item, $actor ), 'Trash listing failed' );
		filecmd_assert( 2 === (int) ( $list['content_revision'] ?? 0 ), 'Trash listing omitted current revision.' );
		$purge = array( 'version_id' => $version, 'expected_revision' => 2, 'idempotency_key' => 'purge-early-' . bin2hex( random_bytes( 8 ) ) );
		filecmd_assert( 'item_file_retention_not_expired' === filecmd_error( $svc->execute_purge( $item, $purge, $actor ) )['error_code'], 'Early purge was allowed.' );
		$restore = array( 'version_id' => $version, 'expected_revision' => 2, 'idempotency_key' => 'restore-' . bin2hex( random_bytes( 8 ) ) );
		filecmd_require_success( $svc->execute_restore( $item, $restore, $actor ), 'Restore failed' );
		$restored_projection = filecmd_projection( $item, $actor );
		filecmd_assert( 'ready' === filecmd_row( $versions, $version )['readiness_status'] && $restored_projection['primary_id'] === $version && in_array( $version, $restored_projection['version_ids'], true ) && $restored_projection['source_value'] === $ref, 'Restore did not reestablish the canonical primary projection.' );
		filecmd_assert(
			filecmd_item_media_columns_absent( filecmd_row( $items, $item ) ),
			'Restore reintroduced retired item media columns.'
		);
		filecmd_assert( $toc_before === $wpdb->get_results( $wpdb->prepare( "SELECT * FROM {$toc_table} WHERE version_id = %d", $version ), ARRAY_A ), 'Trash/restore changed the saved TOC.' );

		// A valid historical schema-1 marker can restore the canonical version,
		// while its retained legacy flag does not alter the retired item schema.
		$historical_copy       = filecmd_write_storage_pdf( 'historical-trash' );
		$historical_item       = filecmd_item( 'filecmd-historical-trash-' . bin2hex( random_bytes( 4 ) ), $actor, 'publish', 'public' );
		$historical_version    = filecmd_version( $historical_item, $actor, 'historical.pdf', $historical_copy['ref'], null, array( 'provider_managed' => 1 ) );
		$historical_trashed_at = gmdate( 'Y-m-d H:i:s' );
		$historical_marker     = array(
			'schema_version'         => 1,
			'trashed_at'             => $historical_trashed_at,
			'trashed_by'             => $actor,
			'purge_after'            => gmdate( 'Y-m-d H:i:s', strtotime( $historical_trashed_at . ' UTC' ) + 30 * DAY_IN_SECONDS ),
			'retention_days'         => 30,
			'previous_is_primary'    => true,
			'previous_legacy_source' => true,
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Seed this exact disposable historical trash fixture.
		$historical_marker_update = $wpdb->update(
			$versions,
			array(
				'is_primary'       => 0,
				'readiness_status' => 'trashed',
				'source_metadata'  => wp_json_encode( array( 'file_trash_v1' => $historical_marker ) ),
			),
			array( 'id' => $historical_version )
		);
		filecmd_assert( 1 === (int) $historical_marker_update, 'Historical trash marker fixture could not be written.' );
		$historical_restore = $svc->execute_restore(
			$historical_item,
			array(
				'version_id'        => $historical_version,
				'expected_revision' => 1,
				'idempotency_key'   => 'historical-restore-' . bin2hex( random_bytes( 8 ) ),
			),
			$actor
		);
		filecmd_require_success( $historical_restore, 'Historical schema-1 restore failed' );
		filecmd_assert( 'ready' === filecmd_row( $versions, $historical_version )['readiness_status'] && 1 === (int) filecmd_row( $versions, $historical_version )['is_primary'], 'Historical schema-1 marker did not restore canonical primary state.' );
		filecmd_assert(
			filecmd_item_media_columns_absent( filecmd_row( $items, $historical_item ) ),
			'Historical schema-1 restore reintroduced retired item media columns.'
		);
		filecmd_assert( filecmd_projection( $historical_item, $actor )['primary_id'] === $historical_version, 'Historical schema-1 restore did not project the canonical primary.' );

		// Trashing a shared non-primary version preserves canonical sibling state.
		$shared = filecmd_version( $item, $actor, 'shared.pdf', $ref, null, array( 'is_primary' => 0, 'provider_managed' => 1 ) );
		filecmd_require_success( $svc->execute_trash( $item, array( 'version_id' => $shared, 'expected_revision' => 3, 'idempotency_key' => 'trash-shared-' . bin2hex( random_bytes( 8 ) ) ), $actor ), 'Shared attachment trash failed' );
		filecmd_assert(
			filecmd_item_media_columns_absent( filecmd_row( $items, $item ) )
			&& 1 === (int) filecmd_row( $versions, $version )['is_primary'],
			'Shared attachment trash changed schema or canonical primary state.'
		);
		// A separate, non-lineage canonical version shares the physical bytes.
		// Purge must preserve the canonical alias and the item's physical schema.
		$alias_item    = filecmd_item( 'filecmd-purge-alias-' . bin2hex( random_bytes( 4 ) ), $actor, 'publish', 'public' );
		$alias         = filecmd_version( $alias_item, $actor, 'alias.pdf', $ref );
		$alias_before  = filecmd_row( $versions, $alias );
		$shared_before = filecmd_row( $versions, $shared );
		$bytes_before  = hash_file( 'sha256', $path );
		filecmd_require_success( $svc->execute_trash( $item, array( 'version_id' => $version, 'expected_revision' => 4, 'idempotency_key' => 'trash-again-' . bin2hex( random_bytes( 8 ) ) ), $actor ), 'Second trash failed' );
		// Age only this disposable record with a structurally valid 30-day marker.
		$meta = filecmd_version_meta( filecmd_row( $versions, $version ) );
		$meta['file_trash_v1']['trashed_at'] = gmdate( 'Y-m-d H:i:s', time() - 31 * DAY_IN_SECONDS );
		$meta['file_trash_v1']['purge_after'] = gmdate( 'Y-m-d H:i:s', time() - DAY_IN_SECONDS );
		$wpdb->update( $versions, array( 'source_metadata' => wp_json_encode( $meta ) ), array( 'id' => $version ) );
		$purge['expected_revision'] = 5;
		$purge['idempotency_key'] = 'purge-expired-' . bin2hex( random_bytes( 8 ) );
		$retry_schedule_before      = wp_next_scheduled( 'free_library_finalize_media_deletions' );
		$result = filecmd_require_success( $svc->execute_purge( $item, $purge, $actor ), 'Expired purge failed' );
		filecmd_assert( true === ( $result['pending_cleanup'] ?? null ) && 'library_media_cleanup_pending' === ( $result['cleanup_code'] ?? null ), 'Managed purge did not report retained physical cleanup.' );
		$tombstone = filecmd_row( $versions, $version );
		filecmd_assert( 0 === (int) $tombstone['item_id'] && 'pending_delete' === $tombstone['readiness_status'] && 1 === (int) $tombstone['provider_managed'] && $ref === $tombstone['source_value'], 'Managed purge lost the exact durable cleanup intent.' );
		filecmd_assert( 'reference_write_coordination_required' === ( filecmd_version_meta( $tombstone )['delete_pending']['last_error'] ?? null ), 'Managed cleanup omitted its finite coordination deferral.' );
		filecmd_assert( filecmd_row( $versions, $alias ) === $alias_before && filecmd_row( $versions, $shared ) === $shared_before && is_file( $path ) && hash_equals( $bytes_before, hash_file( 'sha256', $path ) ), 'Managed purge changed shared canonical state or bytes.' );
		filecmd_assert(
			filecmd_item_media_columns_absent( filecmd_row( $items, $item ) ),
			'Managed purge reintroduced retired item media columns.'
		);
		filecmd_assert( is_file( $historical_copy['path'] ) && hash_equals( $historical_copy['sha256'], hash_file( 'sha256', $historical_copy['path'] ) ), 'Unrelated purge changed the recovered historical version bytes.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uncached native readback of the exact disposable TOC is the acceptance witness.
		$toc_after_purge = $wpdb->get_results( $wpdb->prepare( 'SELECT * FROM %i WHERE version_id = %d', $toc_table, $version ), ARRAY_A );
		filecmd_assert( $toc_before === $toc_after_purge, 'Deferred purge removed recoverable TOC state.' );
		$replay = filecmd_require_success( $svc->execute_purge( $item, $purge, $actor ), 'Purge replay failed during physical deferral' );
		filecmd_assert( true === ( $replay['pending_cleanup'] ?? null ) && filecmd_row( $versions, $version ) === $tombstone, 'Purge replay lost pending cleanup or rewrote its tombstone.' );
		$retry = ( new Free_Library_Media_Service() )->finalize_pending_deletions( array( $version ) );
		filecmd_assert( is_wp_error( $retry ) && false === ( $retry->get_error_data()['retryable'] ?? null ) && filecmd_row( $versions, $version ) === $tombstone, 'Repeated coordination deferral scheduled another retry or rewrote its checkpoint.' );
		filecmd_assert( wp_next_scheduled( 'free_library_finalize_media_deletions' ) === $retry_schedule_before, 'Deliberate cleanup deferral changed the automatic retry schedule.' );
	} finally {
		if ( $historical_copy ) {
			filecmd_cleanup_storage_ref( $historical_copy['ref'] );
		}
		if ( is_file( $path ) ) unlink( $path );
		remove_filter( 'upload_dir', $upload_filter );
	}

	// Omitted retention on replacement now trashes the predecessor; rollback restores it.
	$item = filecmd_item( 'filecmd-default-replace-' . bin2hex( random_bytes( 4 ) ), $actor );
	$old = filecmd_write_storage_pdf( 'default-old' );
	$new = filecmd_write_storage_pdf( 'default-new' );
	try {
		$old_id = filecmd_version( $item, $actor, 'old.pdf', $old['ref'] );
		$new_id = filecmd_version( 0, $actor, 'new.pdf', $new['ref'] );
		$svc = new Free_Library_Item_File_Service( null, filecmd_local_storage() );
		filecmd_require_success( $svc->execute_replace( $item, array( 'old_version_id' => $old_id, 'staged_version_id' => $new_id, 'expected_revision' => 1, 'idempotency_key' => 'replace-default-' . bin2hex( random_bytes( 8 ) ), 'expected_sha256' => $new['sha256'] ), $actor ), 'Default replacement failed' );
		filecmd_assert( 'trashed' === filecmd_row( $versions, $old_id )['readiness_status'] && is_file( $old['path'] ), 'Default replacement did not preserve trashed predecessor bytes.' );
		filecmd_require_success( $svc->execute_rollback( $item, array( 'replacement_version_id' => $new_id, 'expected_revision' => 2, 'idempotency_key' => 'rollback-default-' . bin2hex( random_bytes( 8 ) ) ), $actor ), 'Default replacement rollback failed' );
		filecmd_assert( 'ready' === filecmd_row( $versions, $old_id )['readiness_status'] && 'trashed' === filecmd_row( $versions, $new_id )['readiness_status'], 'Default rollback readiness is incorrect.' );
	} finally {
		filecmd_cleanup_storage_ref( $old['ref'] );
		filecmd_cleanup_storage_ref( $new['ref'] );
	}
	return array(
		'preview_inert'            => 1,
		'default_30_days'          => 1,
		'trash_restore'            => 1,
		'toc_preservation'         => 1,
		'replay'                   => 1,
		'early_purge_denied'       => 1,
		'shared_source_preserved'  => 1,
		'managed_purge_deferred'   => 1,
		'deferral_replay_inert'    => 1,
		'default_replace_rollback' => 1,
	);
}

function filecmd_main(): array {
	global $wpdb;
	$requested_scope = getenv( 'FL_FILECMD_REHEARSAL_SCOPE' );
	$scope           = is_string( $requested_scope ) && '' !== $requested_scope ? $requested_scope : 'all';
	$allowed_scopes  = array(
		'all',
		'bibliography-save',
		'digest-read',
		'required-rest-reads',
		'item-policy-reads',
		'item-lms-policy',
		'item-read-sql',
		'download-read-sql',
		'item-order',
		'quick-filter-options',
		'network-recommend-search',
		'author-alias-persistence',
		'cover-recovery',
		'image-converters',
		'image-readers',
		'storage-reconciliation',
		'toc-rebind',
	);
	filecmd_assert( in_array( $scope, $allowed_scopes, true ), 'Unknown file command rehearsal scope.' );
	$users = filecmd_bootstrap();
	// The catalogue write watch (a `query` filter) advances the public cache
	// generation at a process's first catalogue write and then at most once
	// every five seconds. This rehearsal is one long-lived process whose cases
	// compare exact cache-option images and count cache-completion attempts, so
	// a watch advance landed wherever the five-second throttle happened to
	// lapse: in a fixture's own seeding or cleanup, or inside a command's
	// transaction, where a case's cache filter then failed the command. Detach
	// it so each case measures only its command's own cache effects; the watch
	// itself is covered by tests/public-read-cache.test.php.
	remove_filter( 'query', 'free_library_public_content_write_watch' );
	filecmd_assert( false === has_filter( 'query', 'free_library_public_content_write_watch' ), 'The catalogue write watch is still attached to the rehearsal process.' );
	if ( in_array( $scope, array( 'cover-recovery', 'image-converters', 'image-readers' ), true ) ) {
		require_once '/fixtures/class-free-library-historical-image-marker-fixture.php';
		Free_Library_Historical_Image_Marker_Fixture::install( array( 'items', 'authors' ) );
	}
	$service            = filecmd_service_methods();
	$independent_scopes = array( 'item-order', 'quick-filter-options', 'network-recommend-search', 'bibliography-save', 'digest-read', 'required-rest-reads', 'item-policy-reads', 'item-lms-policy', 'item-read-sql', 'download-read-sql', 'author-alias-persistence' );
	if ( ! in_array( $scope, $independent_scopes, true ) ) {
		filecmd_assert( true === $service['available'], 'File command service is unavailable (core work has not landed).' );
	}
	$GLOBALS['filecmd_drive'] = new Filecmd_Synthetic_Drive_API();
	if ( 'item-order' === $scope ) {
		require_once __DIR__ . '/item-order-rehearsal.php';
		$measurements = array( 'item_order' => filecmd_item_order_cases( $users ) );
	} elseif ( 'bibliography-save' === $scope ) {
		require_once '/fixtures/file-command-bibliography-rehearsal.php';
		$measurements = array( 'bibliography_save' => filecmd_bibliography_save_cases( $users ) );
	} elseif ( 'digest-read' === $scope ) {
		require_once __DIR__ . '/digest-read-rehearsal.php';
		$measurements = array( 'digest_read' => filecmd_digest_read_cases( $users ) );
	} elseif ( 'item-lms-policy' === $scope ) {
		require_once __DIR__ . '/item-lms-metadata-rehearsal.php';
		$measurements = array( 'item_lms_policy' => filecmd_item_lms_metadata_cases( $users ) );
	} elseif ( 'item-policy-reads' === $scope ) {
		require_once __DIR__ . '/required-rest-read-rehearsal.php';
		$measurements = array( 'item_policy_reads' => filecmd_item_metadata_policy_availability_cases( $users ) );
	} elseif ( 'required-rest-reads' === $scope ) {
		require_once __DIR__ . '/digest-read-rehearsal.php';
		require_once __DIR__ . '/required-rest-read-rehearsal.php';
		require_once __DIR__ . '/taxonomy-parent-rehearsal.php';
		require_once __DIR__ . '/type-configuration-rehearsal.php';
		$measurements = array(
			'digest_read'         => filecmd_digest_read_cases( $users ),
			'item_lookup'         => filecmd_item_lookup_read_cases( $users ),
			'author_list_read'    => filecmd_author_list_read_cases( $users ),
			'anonymous_authors'   => filecmd_anonymous_author_list_read_cases( $users ),
			'author_profile_read' => filecmd_author_profile_read_cases( $users ),
			'author_credit_sync'  => filecmd_author_credit_sync_cases( $users ),
			'collection_index'    => filecmd_collection_index_read_cases( $users ),
			'public_taxonomy'     => filecmd_public_taxonomy_read_cases( $users ),
			'scalar_taxonomy'     => filecmd_taxonomy_scalar_read_cases( $users ),
			'taxonomy_write'      => filecmd_taxonomy_write_cases( $users ),
			'taxonomy_parent'     => filecmd_taxonomy_parent_cases( $users ),
			'type_configuration'  => filecmd_type_configuration_cases( $users ),
			'descriptor_read'     => filecmd_descriptor_read_cases( $users ),
			'upload_staging'      => filecmd_upload_staging_persistence_cases( $users ),
		);
	} elseif ( 'author-alias-persistence' === $scope ) {
		require_once __DIR__ . '/author-alias-persistence-rehearsal.php';
		$measurements = array( 'author_alias_persistence' => filecmd_author_alias_persistence_cases( $users ) );
	} elseif ( 'quick-filter-options' === $scope ) {
		require_once '/fixtures/quick-filter-options-rehearsal.php';
		$measurements = array( 'quick_filter_options' => filecmd_quick_filter_option_cases( $users ) );
	} elseif ( 'network-recommend-search' === $scope ) {
		filecmd_assert( is_file( filecmd_scenario_path( 'network-recommend-search-contract-rehearsal.php' ) ), 'Network recommendation search scenario is unavailable.' );
		require_once filecmd_scenario_path( 'network-recommend-search-contract-rehearsal.php' );
		$measurements = array( 'network_recommend_search' => filecmd_network_recommend_search_cases( $users ) );
	} elseif ( 'download-read-sql' === $scope ) {
		require_once '/fixtures/required-rest-read-rehearsal.php';
		require_once '/fixtures/item-read-sql-rehearsal.php';
		$measurements = array( 'download_read_sql' => filecmd_download_read_sql_cases( $users ) );
	} elseif ( 'item-read-sql' === $scope ) {
		require_once '/fixtures/required-rest-read-rehearsal.php';
		require_once '/fixtures/item-read-sql-rehearsal.php';
		$measurements = array(
			'download_read_sql' => filecmd_download_read_sql_cases( $users ),
			'upload_read_sql'   => filecmd_upload_read_sql_cases( $users ),
			'item_read_sql'     => filecmd_item_read_sql_cases( $users ),
		);
	} elseif ( 'storage-reconciliation' === $scope ) {
		require_once __DIR__ . '/file-command-visibility-storage-rehearsal.php';
		$measurements = array( 'visibility_storage' => filecmd_visibility_storage_cases( $users ) );
	} elseif ( 'toc-rebind' === $scope ) {
		$measurements = array(
			'toc_regression'      => filecmd_toc_regression( $users ),
			'toc_rebind_readback' => filecmd_toc_rebind_readback( $users ),
		);
	} elseif ( 'cover-recovery' === $scope ) {
		require_once __DIR__ . '/file-command-cover-recovery-rehearsal.php';
		require_once __DIR__ . '/file-command-image-reference-rehearsal.php';
		$measurements = array(
			'cover_recovery'   => filecmd_cover_recovery_cases( $users ),
			'image_references' => filecmd_image_reference_cases( $users ),
		);
	} elseif ( 'image-readers' === $scope ) {
		require_once __DIR__ . '/file-command-image-readers-rehearsal.php';
		$measurements = array( 'image_readers' => filecmd_image_readers_cases( $users ) );
	} elseif ( 'image-converters' === $scope ) {
		require_once __DIR__ . '/file-command-cover-recovery-rehearsal.php';
		require_once __DIR__ . '/file-command-image-reference-rehearsal.php';
		require_once __DIR__ . '/file-command-storage-migration-rehearsal.php';
		require_once __DIR__ . '/file-command-cover-backfill-rehearsal.php';
		filecmd_assert( 1 === preg_match( '/\Afl_filecmd_[a-f0-9]{8}\z/', (string) DB_NAME ) && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Image converter setup requires its idle disposable database.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching -- Guard the actual selected disposable database before DDL.
		$selected_database = $wpdb->get_var( 'SELECT DATABASE()' );
		filecmd_assert( DB_NAME === $selected_database && '' === $wpdb->last_error, 'Image converter setup selected an unexpected database.' );
		filecmd_cover_recovery_columns( true );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery,WordPress.DB.DirectDatabaseQuery.NoCaching,WordPress.DB.DirectDatabaseQuery.SchemaChange -- Fixed three-column contraction in the owned disposable database.
		$contracted = $wpdb->query(
			$wpdb->prepare(
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.SchemaChange -- Fixed three-column contraction in the owned disposable database.
				'ALTER TABLE %i DROP COLUMN thumbnail_id, DROP COLUMN thumbnail_gdrive_id, DROP COLUMN og_thumbnail_id',
				filecmd_table( 'items' )
			)
		);
		filecmd_assert( false !== $contracted && '' === $wpdb->last_error, 'Image converter setup could not contract its item markers.' );
		$measurements = array(
			'image_references'  => filecmd_image_reference_cases( $users ),
			'storage_migration' => filecmd_storage_migration_cases( $users ),
			'cover_backfill'    => filecmd_cover_backfill_cases( $users ),
		);
	} else {
		require_once __DIR__ . '/item-order-rehearsal.php';
		require_once '/fixtures/file-command-bibliography-rehearsal.php';
		require_once __DIR__ . '/digest-read-rehearsal.php';
		require_once __DIR__ . '/required-rest-read-rehearsal.php';
		require_once __DIR__ . '/taxonomy-parent-rehearsal.php';
		require_once __DIR__ . '/type-configuration-rehearsal.php';
		require_once __DIR__ . '/file-command-visibility-storage-rehearsal.php';
		require_once __DIR__ . '/author-alias-persistence-rehearsal.php';
		$measurements = array(
			'author_alias_persistence' => filecmd_author_alias_persistence_cases( $users ),
			'rename'                   => filecmd_rename_cases( $users ),
			'toc_regression'           => filecmd_toc_regression( $users ),
			'toc_rebind_readback'      => filecmd_toc_rebind_readback( $users ),
			'replace_rollback'         => filecmd_replace_and_rollback( $users ),
			'canonical_only'           => filecmd_canonical_only_commands( $users ),
			'trash_lifecycle'          => filecmd_trash_lifecycle( $users ),
			'staged_ownership'         => filecmd_staged_ownership_case( $users ),
			'google_staged'            => filecmd_google_replace_cases( $users ),
			'unsupported_lms'          => filecmd_unsupported_lms_private( $users ),
			'transaction_safety'       => filecmd_transaction_rollback( $users ),
			'concurrent_guard'         => filecmd_concurrent_guard( $users ),
			'bibliography_save'        => filecmd_bibliography_save_cases( $users ),
			'digest_read'              => filecmd_digest_read_cases( $users ),
			'item_lookup'              => filecmd_item_lookup_read_cases( $users ),
			'author_list_read'         => filecmd_author_list_read_cases( $users ),
			'anonymous_authors'        => filecmd_anonymous_author_list_read_cases( $users ),
			'author_profile_read'      => filecmd_author_profile_read_cases( $users ),
			'author_credit_sync'       => filecmd_author_credit_sync_cases( $users ),
			'collection_index'         => filecmd_collection_index_read_cases( $users ),
			'visibility_storage'       => filecmd_visibility_storage_cases( $users ),
			'public_taxonomy'          => filecmd_public_taxonomy_read_cases( $users ),
			'scalar_taxonomy'          => filecmd_taxonomy_scalar_read_cases( $users ),
			'taxonomy_write'           => filecmd_taxonomy_write_cases( $users ),
			'taxonomy_parent'          => filecmd_taxonomy_parent_cases( $users ),
			'type_configuration'       => filecmd_type_configuration_cases( $users ),
			'descriptor_read'          => filecmd_descriptor_read_cases( $users ),
			'upload_staging'           => filecmd_upload_staging_persistence_cases( $users ),
			'item_order'               => filecmd_item_order_cases( $users ),
		);
		$network_recommend_search = filecmd_scenario_path( 'network-recommend-search-contract-rehearsal.php' );
		if ( is_file( $network_recommend_search ) ) {
			require_once $network_recommend_search;
			$measurements['network_recommend_search'] = filecmd_network_recommend_search_cases( $users );
		} else {
			filecmd_rehearsal_skip_family( 'network-recommend-search', 'private scenario is unavailable' );
		}
	}
	return array(
		'status'          => 'passed',
		'engine'          => (string) ( getenv( 'FL_FILECMD_DB_ENGINE' ) ?: 'unknown' ),
		'scope'             => $scope,
		'wordpress'       => (string) $GLOBALS['wp_version'],
		'plugin_version'  => defined( 'FREE_LIBRARY_VERSION' ) ? FREE_LIBRARY_VERSION : 'unknown',
		'source_revision' => (string) ( getenv( 'FL_FILECMD_SOURCE_REVISION' ) ?: 'unknown' ),
		'source_dirty'    => '1' === (string) getenv( 'FL_FILECMD_SOURCE_DIRTY' ),
		'service_methods' => $service['methods'],
		'service_bootstrap' => $service['bootstrap'],
		'measurements'    => $measurements,
		'skipped'         => array_values( $GLOBALS['filecmd_rehearsal_skipped'] ?? array() ),
	);
}

// A private fixture can reuse this bootstrap and SQL helpers without running
// unrelated fault matrices. It still uses the runner's owned disposable site.
if ( defined( 'FREE_LIBRARY_FILECMD_REHEARSAL_LIBRARY_ONLY' ) && true === FREE_LIBRARY_FILECMD_REHEARSAL_LIBRARY_ONLY ) {
	return;
}

if ( '' !== (string) getenv( 'FILECMD_REHEARSAL_CHILD_MODE' ) ) {
	try {
		$result = filecmd_child_main();
		echo (string) json_encode( $result, JSON_UNESCAPED_SLASHES ) . PHP_EOL;
		exit( 0 );
	} catch ( Throwable $error ) {
		fwrite( STDERR, 'File command rehearsal child failed.' . PHP_EOL );
		echo '{"status":"failed","error_code":"filecmd_rehearsal_child_failed"}' . PHP_EOL;
		exit( 1 );
	}
}

try {
	$result = filecmd_main();
	echo (string) wp_json_encode( $result, JSON_UNESCAPED_SLASHES ) . PHP_EOL;
} catch ( File_Command_Rehearsal_Failure $error ) {
	$message = $error->getMessage();
	$blocked = str_contains( $message, 'has not landed' ) || str_contains( $message, 'contract mismatch' ) || str_contains( $message, 'unavailable' );
	// A failure thrown from a cleanup `finally` chains the assertion that
	// started the unwind; report it, or the cleanup message hides the cause.
	for ( $cause = $error->getPrevious(); null !== $cause; $cause = $cause->getPrevious() ) {
		$message .= ' Caused by: ' . ( $cause instanceof File_Command_Rehearsal_Failure ? $cause->getMessage() : sprintf( '%s at %s:%d', get_class( $cause ), basename( $cause->getFile() ), $cause->getLine() ) );
	}
	fwrite( STDERR, 'File command rehearsal ' . ( $blocked ? 'blocked' : 'failed' ) . ': ' . $message . PHP_EOL );
	echo (string) json_encode( array(
		'status' => $blocked ? 'blocked' : 'failed',
		'engine' => (string) ( getenv( 'FL_FILECMD_DB_ENGINE' ) ?: 'unknown' ),
		'error_code' => $blocked ? 'filecmd_contract_blocked' : 'filecmd_rehearsal_failed',
		'service_methods' => filecmd_service_methods()['methods'] ?? array(),
	), JSON_UNESCAPED_SLASHES ) . PHP_EOL;
	exit( $blocked ? 2 : 1 );
} catch ( Throwable $error ) {
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- The standalone rehearsal reports only bounded source diagnostics to STDERR.
	fwrite( STDERR, sprintf( 'File command rehearsal failed (%s at %s:%d).', get_class( $error ), basename( $error->getFile() ), $error->getLine() ) . PHP_EOL );
	echo (string) json_encode( array(
		'status' => 'failed',
		'engine' => (string) ( getenv( 'FL_FILECMD_DB_ENGINE' ) ?: 'unknown' ),
		'error_code' => 'filecmd_rehearsal_failed',
	), JSON_UNESCAPED_SLASHES ) . PHP_EOL;
	exit( 1 );
}
