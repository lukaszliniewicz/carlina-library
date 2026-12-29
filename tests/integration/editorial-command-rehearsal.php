<?php

declare( strict_types=1 );

/**
 * Disposable real-engine acceptance rehearsal for ADR-0061.
 *
 * The fixture runs against the current checkout mounted read-only into a
 * pinned WordPress image. It deliberately emits only bounded result fields;
 * database credentials, SQL diagnostics, paths, and provider data never enter
 * the result.
 */

final class Editorial_Command_Rehearsal_Failure extends RuntimeException {}

// Private scenarios are mounted under this directory; the runner selects the
// checkout on the host. Public fixtures stay beside this driver.
$rehearsal_scenario_dir = getenv( 'FL_REHEARSAL_SCENARIO_DIR' );
$rehearsal_scenario_dir = is_string( $rehearsal_scenario_dir ) && '' !== $rehearsal_scenario_dir
	? rtrim( $rehearsal_scenario_dir, '/' )
	: __DIR__;

// The CLI fixture has no HTTP server, but WordPress installation helpers use
// these request fields to derive a deterministic disposable site URL.
$_SERVER['HTTP_HOST'] = $_SERVER['HTTP_HOST'] ?? 'editorial-command-rehearsal.invalid';
$_SERVER['REQUEST_URI'] = $_SERVER['REQUEST_URI'] ?? '/';
$_SERVER['SERVER_PROTOCOL'] = $_SERVER['SERVER_PROTOCOL'] ?? 'HTTP/1.1';
if ( ! defined( 'WP_INSTALLING' ) ) define( 'WP_INSTALLING', true );
// Keep the disposable CLI install from trying to invoke a host sendmail.
// WordPress defines its pluggable implementation only when this function is absent.
if ( ! function_exists( 'wp_mail' ) ) {
	function wp_mail( $to, $subject, $message, $headers = '', $attachments = array() ): bool {
		$GLOBALS['editorial_rehearsal_mail_attempts'] = (int) ( $GLOBALS['editorial_rehearsal_mail_attempts'] ?? 0 ) + 1;
		return true;
	}
}

function editorial_rehearsal_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		throw new Editorial_Command_Rehearsal_Failure( $message );
	}
}

function editorial_rehearsal_error( $value ): array {
	if ( is_wp_error( $value ) ) {
		$data = $value->get_error_data();
		return array(
			'error_code' => (string) $value->get_error_code(),
			'status'     => is_array( $data ) ? (int) ( $data['status'] ?? 0 ) : 0,
		);
	}
	return array( 'error_code' => 'unexpected_success', 'status' => 0 );
}

function editorial_rehearsal_require_success( $value, string $message ): array {
	editorial_rehearsal_assert( ! is_wp_error( $value ), $message . ': ' . ( is_wp_error( $value ) ? (string) $value->get_error_code() : 'unexpected error' ) );
	editorial_rehearsal_assert( is_array( $value ), $message . ': malformed result' );
	return $value;
}

function editorial_rehearsal_table( string $logical ): string {
	$table = Free_Library_Database::instance()->get_table_name( $logical );
	editorial_rehearsal_assert( is_string( $table ) && '' !== $table, 'Missing Library table: ' . $logical );
	return $table;
}

function editorial_rehearsal_row( string $table, int $id ): array {
	global $wpdb;
	$row = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$table} WHERE id = %d", $id ), ARRAY_A );
	editorial_rehearsal_assert( is_array( $row ), 'Fixture row could not be read.' );
	editorial_rehearsal_assert( '' === (string) $wpdb->last_error, 'Fixture row read failed.' );
	return $row;
}

function editorial_rehearsal_count( string $sql ): int {
	global $wpdb;
	$value = $wpdb->get_var( $sql );
	editorial_rehearsal_assert( '' === (string) $wpdb->last_error && is_numeric( $value ), 'Fixture count failed.' );
	return (int) $value;
}

function editorial_rehearsal_item( string $slug, int $author_id, string $status = 'private', string $visibility = 'private' ): int {
	global $wpdb;
	$table = editorial_rehearsal_table( 'items' );
	$timestamp = '2026-09-12 12:00:00';
	$fields = array(
		'parent_id'           => 0,
		'translation_group_id' => null,
		'language_code'       => 'en',
		'content_revision'    => 1,
		'title'               => 'Legacy title',
		'slug'                => $slug,
		'description'         => 'Legacy description',
		'date_display'        => '1983',
		'date_start'          => '1983-01-01 00:00:00',
		'date_end'            => '1983-12-31 00:00:00',
		'publisher'           => 'Legacy publisher',
		'container_title'     => 'Legacy journal',
		'identifier_1'        => 'ID-1',
		'identifier_2'        => 'ID-2',
		'part_detail_1'       => 'Part one',
		'part_detail_2'       => 'Part two',
		'extent'              => '100 pages',
		'author_id'           => $author_id,
		'status'              => $status,
		'date_created'        => $timestamp,
		'date_modified'       => $timestamp,
		'item_author'         => 'Legacy Author',
		'is_recommendation'   => 0,
		'is_unlisted'         => 0,
		'post_to_activity'    => 0,
		'tags'                => 'legacy,fixture',
		'access_level'        => 'default',
		'menu_order'          => 7,
		'lms_mode'            => 0,
		'extra_data'          => '{}',
		'visibility'          => $visibility,
	);
	editorial_rehearsal_assert( 1 === (int) $wpdb->insert( $table, $fields ), 'Fixture item seed failed.' );
	$id = (int) $wpdb->insert_id;
	editorial_rehearsal_assert( $id > 0, 'Fixture item did not receive an ID.' );
	return $id;
}

function editorial_rehearsal_author( string $name, string $slug, string $type = 'network', int $network_user_id = 0 ): int {
	global $wpdb;
	$table = editorial_rehearsal_table( 'authors' );
	$timestamp = '2026-09-12 12:00:00';
	$data = array(
		'name'           => $name,
		'slug'           => $slug,
		'author_type'    => $type,
		'entity_type'    => 'person',
		'is_structured'  => 0,
		'network_user_id' => $network_user_id,
		'date_created'   => $timestamp,
		'date_modified'  => $timestamp,
	);
	editorial_rehearsal_assert( 1 === (int) $wpdb->insert( $table, $data ), 'Fixture author seed failed.' );
	$id = (int) $wpdb->insert_id;
	editorial_rehearsal_assert( $id > 0, 'Fixture author did not receive an ID.' );
	return $id;
}

function editorial_rehearsal_term( string $name, string $slug, string $taxonomy = 'content_category' ): int {
	global $wpdb;
	$table = editorial_rehearsal_table( 'terms' );
	editorial_rehearsal_assert( 1 === (int) $wpdb->insert( $table, array( 'taxonomy' => $taxonomy, 'name' => $name, 'slug' => $slug ) ), 'Fixture term seed failed.' );
	return (int) $wpdb->insert_id;
}

function editorial_rehearsal_item_type( int $item_id, string $slug = 'book', bool $show_in_catalogue = true, bool $is_subsidiary = false ): int {
	global $wpdb;
	$terms_table = editorial_rehearsal_table( 'terms' );
	$term = $wpdb->get_row( $wpdb->prepare( "SELECT * FROM {$terms_table} WHERE taxonomy = 'type' AND slug = %s LIMIT 1", $slug ), ARRAY_A );
	editorial_rehearsal_assert( '' === (string) $wpdb->last_error, 'Fixture type lookup failed.' );
	if ( ! is_array( $term ) ) {
		editorial_rehearsal_assert( 1 === (int) $wpdb->insert( $terms_table, array(
			'taxonomy'         => 'type',
			'name'             => ucfirst( str_replace( '-', ' ', $slug ) ),
			'slug'             => $slug,
			'media_type'       => 'document',
			'allowed_formats'  => 'pdf,epub',
			'allowed_roles'    => 'Author',
			'is_subsidiary'    => $is_subsidiary ? 1 : 0,
			'show_in_catalogue' => $show_in_catalogue ? 1 : 0,
		) ), 'Fixture type seed failed.' );
		$term_id = (int) $wpdb->insert_id;
	} else {
		$term_id = (int) $term['term_id'];
		if ( (int) $term['show_in_catalogue'] !== ( $show_in_catalogue ? 1 : 0 ) || (int) $term['is_subsidiary'] !== ( $is_subsidiary ? 1 : 0 ) ) {
			editorial_rehearsal_assert( 1 === (int) $wpdb->update( $terms_table, array(
				'show_in_catalogue' => $show_in_catalogue ? 1 : 0,
				'is_subsidiary'    => $is_subsidiary ? 1 : 0,
			), array( 'term_id' => $term_id ) ), 'Fixture type flags could not be set.' );
		}
	}
	$relationships = editorial_rehearsal_table( 'term_relationships' );
	editorial_rehearsal_assert( 1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$relationships} (item_id,term_id) VALUES (%d,%d)", $item_id, $term_id ) ), 'Fixture type relation seed failed.' );
	return $term_id;
}

function editorial_rehearsal_collection( string $slug, int $author_id, int $bp_group_id = 0 ): int {
	global $wpdb;
	$table = editorial_rehearsal_table( 'collections' );
	editorial_rehearsal_assert( 1 === (int) $wpdb->insert( $table, array(
		'bp_group_id' => $bp_group_id,
		'title'       => 'Fixture collection ' . $slug,
		'slug'        => $slug,
		'author_id'   => $author_id,
		'visibility'  => 'private',
		'date_created' => '2026-09-12 12:00:00',
		'date_modified' => '2026-09-12 12:00:00',
	) ), 'Fixture collection seed failed.' );
	return (int) $wpdb->insert_id;
}

function editorial_rehearsal_seed_localization( int $item_id, bool $stale = false ): int {
	global $wpdb;
	$item = (object) editorial_rehearsal_row( editorial_rehearsal_table( 'items' ), $item_id );
	$hash = ( new Free_Library_Localization_Service() )->get_source_hash( $item );
	$table = editorial_rehearsal_table( 'item_localizations' );
	editorial_rehearsal_assert( 1 === (int) $wpdb->insert( $table, array(
		'item_id'             => $item_id,
		'language_code'       => 'pl',
		'title'               => 'Polish title',
		'description'         => 'Polish description',
		'workflow_status'     => 'draft',
		'source_hash'         => $hash,
		'is_stale'            => $stale ? 1 : 0,
		'provenance'          => 'manual',
		'managed_by'          => 'library',
		'content_revision'    => 1,
		'date_created'        => '2026-09-12 12:00:00',
		'date_modified'       => '2026-09-12 12:00:00',
	) ), 'Fixture localization seed failed.' );
	return (int) $wpdb->insert_id;
}

function editorial_rehearsal_relations( int $item_id ): array {
	global $wpdb;
	$db = Free_Library_Database::instance();
	$authors = $wpdb->get_results( $wpdb->prepare( 'SELECT author_id,author_role,display_name,sort_order FROM ' . $db->get_table_name( 'item_author_relationships' ) . ' WHERE item_id = %d ORDER BY sort_order,id', $item_id ), ARRAY_A );
	$terms = $wpdb->get_col( $wpdb->prepare( 'SELECT term_id FROM ' . $db->get_table_name( 'term_relationships' ) . ' WHERE item_id = %d ORDER BY term_id', $item_id ) );
	$collections = $wpdb->get_col( $wpdb->prepare( 'SELECT collection_id FROM ' . $db->get_table_name( 'collection_relationships' ) . ' WHERE item_id = %d ORDER BY collection_id', $item_id ) );
	editorial_rehearsal_assert( '' === (string) $wpdb->last_error, 'Fixture relation snapshot failed.' );
	return array(
		'authors'      => array_map( static fn( $row ): array => array(
			'author_id' => (int) $row['author_id'],
			'role' => (string) $row['author_role'],
			'display_name' => $row['display_name'],
			'sort_order' => (int) $row['sort_order'],
		), (array) $authors ),
		'taxonomies'   => array_map( 'intval', (array) $terms ),
		'collections'  => array_map( 'intval', (array) $collections ),
	);
}

function editorial_rehearsal_relation_call( Free_Library_Item_Command_Service $service, int $item_id, array $data, int $actor ): array {
	$result = $service->update_relations( $item_id, $data, $actor );
	return is_wp_error( $result ) ? editorial_rehearsal_error( $result ) : editorial_rehearsal_require_success( $result, 'Relation command failed' );
}

function editorial_rehearsal_prepare_child_db(): wpdb {
	global $wpdb;
	$child = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$child->set_prefix( $wpdb->prefix );
	return $child;
}

function editorial_rehearsal_reset_highlight_caches(): void {
	if ( class_exists( 'Free_Library_Highlight_Service' ) ) {
		Free_Library_Highlight_Service::reset_request_cache();
	}
	if ( function_exists( 'wp_cache_delete' ) ) {
		foreach ( array( 'free_library_highlights', 'alloptions', 'notoptions' ) as $cache_key ) {
			wp_cache_delete( $cache_key, 'options' );
		}
	}
}

function editorial_rehearsal_highlight_state(): array {
	editorial_rehearsal_reset_highlight_caches();
	$state = Free_Library_Highlight_Service::read_state();
	editorial_rehearsal_assert( is_array( $state ), 'Highlight registry state could not be read.' );
	return $state;
}

function editorial_rehearsal_highlight_autoload(): string {
	global $wpdb;
	$value = $wpdb->get_var( $wpdb->prepare( "SELECT autoload FROM {$wpdb->options} WHERE option_name = %s", Free_Library_Highlight_Service::OPTION_NAME ) );
	editorial_rehearsal_assert( '' === (string) $wpdb->last_error, 'Highlight option autoload lookup failed.' );
	return strtolower( (string) $value );
}

/** @param callable(wpdb,int):mixed $worker */
function editorial_rehearsal_parallel( string $label, callable $worker ): array {
	unset( $worker );
	return editorial_rehearsal_parallel_processes( $label );
}

/**
 * The official WordPress image ships PHP CLI without pcntl. Keep the race
 * deterministic there by using two direct PHP children and a filesystem
 * barrier inside the same disposable fixture container.
 */
function editorial_rehearsal_parallel_processes( string $label ): array {
	$mode = 'item revision race' === $label
		? 'revision_race'
		: ( 'author ensure race' === $label
			? 'author_ensure'
			: ( 'highlight add race' === $label ? 'highlight_add_race' : ( 'highlight settings/remove race' === $label ? 'highlight_settings_remove' : '' ) ) );
	editorial_rehearsal_assert( '' !== $mode, $label . ' has no bounded process worker.' );
	$directory = sys_get_temp_dir() . '/free-library-editorial-' . bin2hex( random_bytes( 6 ) );
	editorial_rehearsal_assert( mkdir( $directory, 0700, true ), $label . ' barrier could not be created.' );
	$processes = array();
	$exit_codes = array();
	try {
		$environment = getenv();
		editorial_rehearsal_assert( is_array( $environment ), $label . ' worker environment could not be read.' );
		for ( $index = 0; $index < 2; $index++ ) {
			$child_environment = $environment;
			$child_environment['EDITORIAL_REHEARSAL_CHILD_MODE'] = $mode;
			$child_environment['EDITORIAL_REHEARSAL_CHILD_INDEX'] = (string) $index;
			$child_environment['EDITORIAL_REHEARSAL_WORKER'] = '1';
			$child_environment['EDITORIAL_REHEARSAL_BARRIER'] = $directory;
			$descriptors = array(
				0 => array( 'file', '/dev/null', 'r' ),
				1 => array( 'file', $directory . '/stdout-' . $index, 'w' ),
				2 => array( 'file', $directory . '/stderr-' . $index, 'w' ),
			);
			$process = proc_open( array( PHP_BINARY, __FILE__ ), $descriptors, $pipes, __DIR__, $child_environment, array( 'bypass_shell' => true ) );
			editorial_rehearsal_assert( is_resource( $process ), $label . ' worker could not start.' );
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
			$states = array();
			foreach ( $processes as $index => $process ) $states[] = isset( $exit_codes[ $index ] ) ? 'exit' . $exit_codes[ $index ] : 'running';
			throw new Editorial_Command_Rehearsal_Failure( $label . ' workers did not reach the barrier (states=' . implode( ',', $states ) . ').' );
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
			throw new Editorial_Command_Rehearsal_Failure( $label . ' worker timed out.' );
		}
		$results = array();
		for ( $index = 0; $index < 2; $index++ ) {
			$close_status = proc_close( $processes[ $index ] );
			$status = $exit_codes[ $index ] ?? $close_status;
			$raw = file_get_contents( $directory . '/stdout-' . $index );
			editorial_rehearsal_assert( is_string( $raw ) && '' !== trim( $raw ), $label . ' worker ' . $index . ' returned no result.' );
			$lines = preg_split( '/\R/', trim( $raw ) );
			$decoded = json_decode( (string) end( $lines ), true );
			$valid_result = is_array( $decoded ) && (
				'revision_race' === $mode
					? ( isset( $decoded['changed'] ) || isset( $decoded['error_code'] ) )
					: ( 'author_ensure' === $mode
						? ( array_key_exists( 'created', $decoded ) || isset( $decoded['error_code'] ) )
						: ( 'highlight_add_race' === $mode
							? ( array_key_exists( 'is_highlighted', $decoded ) || isset( $decoded['error_code'] ) )
							: ( array_key_exists( 'settings', $decoded ) || array_key_exists( 'is_highlighted', $decoded ) || isset( $decoded['error_code'] ) ) ) )
			);
			editorial_rehearsal_assert( $valid_result && 0 === (int) $status, $label . ' worker ' . $index . ' returned a failed result.' );
			$results[] = $decoded;
		}
		return $results;
	} finally {
		$term_deadline = microtime( true ) + 2.0;
		foreach ( $processes as $process ) {
			if ( ! is_resource( $process ) ) continue;
			$status = proc_get_status( $process );
			if ( $status['running'] ) @proc_terminate( $process, 15 );
		}
		$still_running = true;
		while ( $still_running && microtime( true ) < $term_deadline ) {
			$still_running = false;
			foreach ( $processes as $process ) {
				if ( ! is_resource( $process ) ) continue;
				$status = proc_get_status( $process );
				if ( $status['running'] ) $still_running = true;
			}
			if ( $still_running ) usleep( 10000 );
		}
		if ( $still_running ) foreach ( $processes as $process ) if ( is_resource( $process ) ) @proc_terminate( $process, 9 );
		foreach ( $processes as $process ) if ( is_resource( $process ) ) @proc_close( $process );
		foreach ( glob( $directory . '/*' ) ?: array() as $file ) @unlink( $file );
		@rmdir( $directory );
	}
}

/**
 * Initialize the disposable WordPress fixture and its fixed principals.
 *
 * @return array<string,int> Synthetic WordPress user identities.
 */
function editorial_rehearsal_bootstrap(): array {
	$source_only_delivery_scope = in_array( (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ), array( 'author-identity-ownership', 'bootstrap-caption-reads', 'source-subtitle-revisions', 'youtube-storage', 'read-only-media-storage', 'translation-download-identity', 'translation-retirement', 'youtube-conversion-cli', 'network-publication-inverse-retention', 'network-canonical-delivery', 'network-media-adoption-authority', 'network-historical-owner-publication', 'network-cross-reference-authority', 'network-owned-marker-maintenance', 'network-owned-marker-cli', 'network-owned-alias-maintenance', 'network-shared-root-publication' ), true );
	if ( $source_only_delivery_scope ) {
		// Keep automatic core shutdown work outside this source-only protocol.
		// Scheduled-event storage remains enabled and is still in the census.
		if ( ! defined( 'DISABLE_WP_CRON' ) ) {
			define( 'DISABLE_WP_CRON', true );
		}
		editorial_rehearsal_assert( true === DISABLE_WP_CRON, 'Source-only delivery requires disabled automatic core Cron.' );
	}
	if ( ! defined( 'ABSPATH' ) ) {
		require_once '/var/www/html/wp-load.php';
	}
	if ( ! get_option( 'siteurl', false ) ) {
		require_once ABSPATH . 'wp-admin/includes/upgrade.php';
		wp_install( 'Free Library Editorial Rehearsal', 'editorial_admin', 'editorial-admin@example.invalid', true, '', 'fixture-admin-password' );
	}
	if ( $source_only_delivery_scope ) {
		// Core init ran before the first fixture installation. Initialize its
		// lazy defaults now so a later child boot cannot write widget options
		// inside a publication/conversion operation's exact-state census.
		$widgets = $GLOBALS['wp_widget_factory']->widgets ?? null;
		editorial_rehearsal_assert( is_array( $widgets ), 'Source-only delivery requires a core widget registry.' );
		if ( array() === $widgets ) {
			// Core skips registration until is_blog_installed() becomes true.
			wp_widgets_init();
			$widgets = $GLOBALS['wp_widget_factory']->widgets;
		}
		editorial_rehearsal_assert( count( $widgets ) > 0 && count( $widgets ) <= 64, 'Source-only delivery requires a bounded core widget registry.' );
		foreach ( $widgets as $widget ) {
			editorial_rehearsal_assert( $widget instanceof WP_Widget, 'Publication inverse core widget identity changed.' );
			$widget->get_settings();
		}
	}
	if ( ! class_exists( 'Free_Library_Database' ) ) {
		require_once '/fixtures/free-library/free-library.php';
	}
	global $wpdb;
	if ( '1' !== (string) getenv( 'EDITORIAL_REHEARSAL_WORKER' ) ) {
		$migration = Free_Library_Migration::run_result( Free_Library_Migration::SEED_MODE_PRESERVE_EXISTING );
		editorial_rehearsal_assert( true === $migration, 'Library schema migration could not be completed.' );
		// The plugin is mounted and loaded directly in this fixture rather than
		// activated through wp-admin. Reproduce the activation's verified lifecycle
		// markers after the real schema migration so command gates exercise their
		// normal ready path.
		update_option( 'free_library_version', FREE_LIBRARY_VERSION );
		update_option( 'free_library_localization_migration_pending', 'no' );
	}
	editorial_rehearsal_assert( free_library_localization_migration_ready(), 'Library localization migration readiness could not be established.' );
	$admin = get_user_by( 'login', 'editorial_admin' );
	if ( ! $admin ) {
		$admin_id = wp_insert_user( array( 'user_login' => 'editorial_admin', 'user_pass' => 'fixture-admin-password', 'user_email' => 'editorial-admin@example.invalid', 'role' => 'administrator' ) );
		editorial_rehearsal_assert( ! is_wp_error( $admin_id ), 'Fixture admin could not be created.' );
		$admin = get_user_by( 'id', $admin_id );
	}
	$owner = get_user_by( 'login', 'editorial_owner' );
	if ( ! $owner ) {
		$owner_id = wp_insert_user( array( 'user_login' => 'editorial_owner', 'user_pass' => 'fixture-owner-password', 'user_email' => 'editorial-owner@example.invalid', 'role' => 'subscriber', 'display_name' => 'Ordinary Owner' ) );
		editorial_rehearsal_assert( ! is_wp_error( $owner_id ), 'Fixture owner could not be created.' );
		$owner = get_user_by( 'id', $owner_id );
	}
	$generic = get_user_by( 'login', 'editorial_generic' );
	if ( ! $generic ) {
		$generic_id = wp_insert_user( array( 'user_login' => 'editorial_generic', 'user_pass' => 'fixture-generic-password', 'user_email' => 'editorial-generic@example.invalid', 'role' => 'subscriber', 'display_name' => 'Generic Network User' ) );
		editorial_rehearsal_assert( ! is_wp_error( $generic_id ), 'Fixture generic user could not be created.' );
		$generic = get_user_by( 'id', $generic_id );
	}
	$conflict = get_user_by( 'login', 'editorial_conflict' );
	if ( ! $conflict ) {
		$conflict_id = wp_insert_user( array( 'user_login' => 'editorial_conflict', 'user_pass' => 'fixture-conflict-password', 'user_email' => 'editorial-conflict@example.invalid', 'role' => 'subscriber', 'display_name' => 'Conflicting User' ) );
		editorial_rehearsal_assert( ! is_wp_error( $conflict_id ), 'Fixture conflict user could not be created.' );
		$conflict = get_user_by( 'id', $conflict_id );
	}
	$race = get_user_by( 'login', 'editorial_race' );
	if ( ! $race ) {
		$race_id = wp_insert_user( array( 'user_login' => 'editorial_race', 'user_pass' => 'fixture-race-password', 'user_email' => 'editorial-race@example.invalid', 'role' => 'subscriber', 'display_name' => 'Concurrent User' ) );
		editorial_rehearsal_assert( ! is_wp_error( $race_id ), 'Fixture race user could not be created.' );
		$race = get_user_by( 'id', $race_id );
	}
	editorial_rehearsal_assert( $admin && $owner && $generic && $conflict && $race, 'Fixture users are incomplete.' );
	wp_set_current_user( (int) $admin->ID );
	return array( 'admin' => (int) $admin->ID, 'owner' => (int) $owner->ID, 'generic' => (int) $generic->ID, 'conflict' => (int) $conflict->ID, 'race' => (int) $race->ID );
}

function editorial_rehearsal_metadata_and_transactions( array $users, Free_Library_Item_Command_Service $service ): array {
	global $wpdb;
	$item_id = editorial_rehearsal_item( 'editorial-preserve-' . bin2hex( random_bytes( 4 ) ), $users['admin'] );
	editorial_rehearsal_seed_localization( $item_id );
	$items = editorial_rehearsal_table( 'items' );
	$before = editorial_rehearsal_row( $items, $item_id );
	$patched = editorial_rehearsal_require_success( $service->patch_item( $item_id, array( 'expected_revision' => 1, 'title' => 'New editorial title' ), $users['admin'] ), 'Metadata title patch failed' );
	editorial_rehearsal_assert( true === $patched['changed'] && 2 === (int) $patched['content_revision'], 'Metadata title patch did not advance exactly once.' );
	$after = editorial_rehearsal_row( $items, $item_id );
	foreach ( $before as $field => $value ) {
		if ( in_array( $field, array( 'title', 'content_revision', 'date_modified', 'localization_source_hash' ), true ) ) continue;
		editorial_rehearsal_assert( (string) $after[ $field ] === (string) $value, 'Metadata patch changed unrelated column: ' . $field );
	}
	// The stored English source hash describes the patched text (92da0bf3).
	editorial_rehearsal_assert( ( new Free_Library_Localization_Service() )->get_source_hash( $after ) === $after['localization_source_hash'], 'Metadata patch left a stale English source hash.' );
	$old_date_start = $after['date_start'];
	$omitted_date = editorial_rehearsal_require_success( $service->patch_item( $item_id, array( 'expected_revision' => 2, 'description' => 'Updated description' ), $users['admin'] ), 'Metadata omitted-date patch failed' );
	editorial_rehearsal_assert( 3 === (int) $omitted_date['content_revision'], 'Omitted date did not advance the description patch.' );
	$after_omitted = editorial_rehearsal_row( $items, $item_id );
	editorial_rehearsal_assert( $old_date_start === $after_omitted['date_start'] && '1983-12-31 00:00:00' === $after_omitted['date_end'], 'Omitted date changed legacy date fields.' );
	$cleared = editorial_rehearsal_require_success( $service->patch_item( $item_id, array( 'expected_revision' => 3, 'date_display' => '' ), $users['admin'] ), 'Metadata date clear failed' );
	editorial_rehearsal_assert( 4 === (int) $cleared['content_revision'], 'Explicit date clear did not advance exactly once.' );
	$after_clear = editorial_rehearsal_row( $items, $item_id );
	editorial_rehearsal_assert( '' === (string) $after_clear['date_display'] && null === $after_clear['date_start'] && '1983-12-31 00:00:00' === $after_clear['date_end'], 'Explicit date clear had the wrong bounded effect.' );
	$noop = editorial_rehearsal_require_success( $service->patch_item( $item_id, array( 'expected_revision' => 4, 'title' => 'New editorial title' ), $users['admin'] ), 'Metadata no-op failed' );
	editorial_rehearsal_assert( false === $noop['changed'] && 4 === (int) $noop['content_revision'], 'Metadata no-op changed the revision.' );
	$localization = editorial_rehearsal_row( editorial_rehearsal_table( 'item_localizations' ), editorial_rehearsal_count( 'SELECT MAX(id) FROM ' . editorial_rehearsal_table( 'item_localizations' ) ) );
	editorial_rehearsal_assert( 1 === (int) $localization['is_stale'], 'Title/description patch did not stale the localization.' );

	$nested_item = editorial_rehearsal_item( 'editorial-nested-' . bin2hex( random_bytes( 4 ) ), $users['admin'] );
	$nested_before = editorial_rehearsal_row( $items, $nested_item );
	editorial_rehearsal_assert( 0 === (int) $wpdb->query( 'START TRANSACTION' ), 'Caller transaction could not start.' );
	editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $wpdb ), 'Active transaction probe returned idle.' );
	$wpdb->update( $items, array( 'publisher' => 'Caller-only uncommitted value' ), array( 'id' => $nested_item ) );
	$nested = $service->patch_item( $nested_item, array( 'expected_revision' => 1, 'title' => 'Must not commit caller transaction' ), $users['admin'] );
	editorial_rehearsal_assert( is_wp_error( $nested ) && 'item_command_nested_transaction' === $nested->get_error_code(), 'Nested caller transaction was not refused.' );
	editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $wpdb ), 'Nested refusal committed the caller transaction.' );
	$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
	editorial_rehearsal_assert( editorial_rehearsal_row( $items, $nested_item )['publisher'] === $nested_before['publisher'], 'Caller rollback did not restore its fixture write.' );

	$chain_item = editorial_rehearsal_item( 'editorial-chain-' . bin2hex( random_bytes( 4 ) ), $users['admin'] );
	editorial_rehearsal_assert( false !== $wpdb->query( "SET SESSION completion_type = 'CHAIN'" ), 'Could not set CHAIN completion mode.' );
	$chain = editorial_rehearsal_require_success( $service->patch_item( $chain_item, array( 'expected_revision' => 1, 'title' => 'Chain completion probe' ), $users['admin'] ), 'CHAIN completion patch failed' );
	editorial_rehearsal_assert( true === $chain['changed'] && false === Free_Library_Transaction_State::is_active( $wpdb ), 'Explicit NO CHAIN commit left an active transaction.' );
	$wpdb->query( "SET SESSION completion_type = 'NO_CHAIN'" );
	return array( 'item_patch' => 1, 'transaction_probe' => 1, 'completion_mode' => 'CHAIN' );
}

/**
 * Exercise explicit nullable end-date metadata through the real services/wpdb.
 *
 * @param array<string,int>                 $users Fixed fixture principals.
 * @param Free_Library_Item_Command_Service $service Actual metadata command service.
 * @return array<string,int|bool> Verified endpoint case counts and boundaries.
 */
function editorial_rehearsal_end_date( array $users, Free_Library_Item_Command_Service $service ): array {
	global $wpdb;
	$previous_user = get_current_user_id();
	wp_set_current_user( $users['admin'] );
	$items  = editorial_rehearsal_table( 'items' );
	$writer = new Free_Library_Item_Write_Service();
	$cases  = 0;
	try {
		$item_id   = editorial_rehearsal_item( 'editorial-end-date-' . bin2hex( random_bytes( 4 ) ), $users['admin'] );
		$before    = editorial_rehearsal_row( $items, $item_id );
		$day       = editorial_rehearsal_require_success(
			$service->patch_item(
				$item_id,
				array(
					'expected_revision' => 1,
					'date_end'          => '2024-02-29',
				),
				$users['admin']
			),
			'Canonical day endpoint PATCH failed'
		);
		$after_day = editorial_rehearsal_row( $items, $item_id );
		editorial_rehearsal_assert(
			true === $day['changed']
				&& 2 === (int) $day['content_revision']
				&& '2024-02-29 00:00:00' === $after_day['date_end'],
			'A day endpoint did not persist as canonical midnight.'
		);
		editorial_rehearsal_assert(
			$before['date_display'] === $after_day['date_display']
				&& $before['date_start'] === $after_day['date_start']
				&& $before['publisher'] === $after_day['publisher'],
			'Endpoint PATCH changed display date, derived sort date, or publisher.'
		);
		++$cases;

		$full_time       = editorial_rehearsal_require_success(
			$service->patch_item(
				$item_id,
				array(
					'expected_revision' => 2,
					'date_end'          => '2025-03-04T12:13:14',
				),
				$users['admin']
			),
			'Full-time endpoint PATCH failed'
		);
		$after_full_time = editorial_rehearsal_row( $items, $item_id );
		editorial_rehearsal_assert(
			true === $full_time['changed']
				&& 3 === (int) $full_time['content_revision']
				&& '2025-03-04 12:13:14' === $after_full_time['date_end'],
			'A full-time endpoint did not retain its exact wall-clock value.'
		);
		++$cases;

		$noop = editorial_rehearsal_require_success(
			$service->patch_item(
				$item_id,
				array(
					'expected_revision' => 3,
					'date_end'          => '2025-03-04 12:13:14',
				),
				$users['admin']
			),
			'Normalized full-time endpoint no-op failed'
		);
		editorial_rehearsal_assert( false === $noop['changed'] && 3 === (int) $noop['content_revision'], 'An equivalent normalized endpoint changed the revision.' );
		++$cases;

		$stale_preimage = editorial_rehearsal_row( $items, $item_id );
		$stale          = $service->patch_item(
			$item_id,
			array(
				'expected_revision' => 2,
				'date_end'          => '2026-07-08',
			),
			$users['admin']
		);
		$stale_after    = editorial_rehearsal_row( $items, $item_id );
		editorial_rehearsal_assert(
			is_wp_error( $stale )
				&& 'item_revision_conflict' === $stale->get_error_code()
				&& 409 === (int) ( $stale->get_error_data()['status'] ?? 0 ),
			'A stale endpoint PATCH did not retain the revision conflict.'
		);
		editorial_rehearsal_assert( $stale_preimage === $stale_after, 'A stale endpoint PATCH changed the item preimage.' );
		++$cases;

		$clear       = editorial_rehearsal_require_success(
			$service->patch_item(
				$item_id,
				array(
					'expected_revision' => 3,
					'date_end'          => '',
				),
				$users['admin']
			),
			'Endpoint clear PATCH failed'
		);
		$after_clear = editorial_rehearsal_row( $items, $item_id );
		editorial_rehearsal_assert(
			true === $clear['changed']
				&& 4 === (int) $clear['content_revision']
				&& null === $after_clear['date_end'],
			'Empty endpoint PATCH did not persist SQL NULL.'
		);
		$clear_noop = editorial_rehearsal_require_success(
			$service->patch_item(
				$item_id,
				array(
					'expected_revision' => 4,
					'date_end'          => '',
				),
				$users['admin']
			),
			'Clearing an already-null endpoint failed'
		);
		editorial_rehearsal_assert( false === $clear_noop['changed'] && 4 === (int) $clear_noop['content_revision'], 'Clearing an already-null endpoint changed the revision.' );
		$cases += 2;

		$created_day = $writer->create_item(
			array(
				'title'      => 'End date create day ' . bin2hex( random_bytes( 3 ) ),
				'visibility' => 'private',
				'status'     => 'draft',
				'date_end'   => '2031-01-02',
			)
		);
		editorial_rehearsal_assert(
			is_int( $created_day )
				&& '2031-01-02 00:00:00' === editorial_rehearsal_row( $items, $created_day )['date_end'],
			'Full-save create did not normalize an explicit endpoint day.'
		);
		++$cases;

		$created_omitted = $writer->create_item(
			array(
				'title'      => 'End date create omitted ' . bin2hex( random_bytes( 3 ) ),
				'visibility' => 'private',
				'status'     => 'draft',
			)
		);
		editorial_rehearsal_assert(
			is_int( $created_omitted )
				&& null === editorial_rehearsal_row( $items, $created_omitted )['date_end'],
			'Full-save create omission did not retain the nullable schema default.'
		);
		++$cases;

		$created_null = $writer->create_item(
			array(
				'title'      => 'End date create null ' . bin2hex( random_bytes( 3 ) ),
				'visibility' => 'private',
				'status'     => 'draft',
				'date_end'   => null,
			)
		);
		editorial_rehearsal_assert(
			is_int( $created_null )
				&& null === editorial_rehearsal_row( $items, $created_null )['date_end'],
			'Full-save create null did not behave as omission.'
		);
		++$cases;

		$preserved_id   = $created_day;
		$omitted_update = $writer->update_item(
			$preserved_id,
			array(
				'title'             => 'End date full save omitted',
				'visibility'        => 'private',
				'status'            => 'draft',
				'expected_revision' => 1,
			)
		);
		editorial_rehearsal_assert(
			$preserved_id === $omitted_update
				&& '2031-01-02 00:00:00' === editorial_rehearsal_row( $items, $preserved_id )['date_end'],
			'Full-save update omission changed the existing endpoint.'
		);
		$null_update = $writer->update_item(
			$preserved_id,
			array(
				'title'             => 'End date full save null',
				'visibility'        => 'private',
				'status'            => 'draft',
				'expected_revision' => 2,
				'date_end'          => null,
			)
		);
		editorial_rehearsal_assert(
			$preserved_id === $null_update
				&& '2031-01-02 00:00:00' === editorial_rehearsal_row( $items, $preserved_id )['date_end'],
			'Full-save update null changed the existing endpoint.'
		);
		$clear_update = $writer->update_item(
			$preserved_id,
			array(
				'title'             => 'End date full save clear',
				'visibility'        => 'private',
				'status'            => 'draft',
				'expected_revision' => 3,
				'date_end'          => '',
			)
		);
		editorial_rehearsal_assert(
			$preserved_id === $clear_update
				&& null === editorial_rehearsal_row( $items, $preserved_id )['date_end'],
			'Full-save update empty string did not clear the nullable endpoint.'
		);
		$cases += 3;

		return array(
			'cases'                                 => $cases,
			'actual_wpdb'                           => true,
			'full_save_omission_and_null_preserved' => true,
			'empty_string_persisted_null'           => true,
		);
	} finally {
		wp_set_current_user( $previous_user );
	}
}

/**
 * Prove canonical link policy and retired raw form inputs on actual storage.
 *
 * @param array<string,int> $users Disposable principals.
 * @return array Bounded measurements without token values.
 */
function editorial_rehearsal_item_token_inputs( array $users ): array {
	global $wpdb;
	$previous_user = get_current_user_id();
	wp_set_current_user( $users['admin'] );
	try {
		$writer = new Free_Library_Item_Write_Service();
		$items  = editorial_rehearsal_table( 'items' );
		$linked = $writer->create_item(
			array(
				'title'      => 'Canonical native private link',
				'status'     => 'private',
				'visibility' => 'private',
			)
		);
		editorial_rehearsal_assert( is_int( $linked ) && $linked > 0, 'Canonical private creation did not return its identity.' );
		editorial_rehearsal_assert( null === editorial_rehearsal_row( $items, $linked )['sharing_token'], 'Canonical private creation issued a link that nobody asked for.' );
		// Works from before links had a name and an end may still have such a link, and it goes on working.
		editorial_rehearsal_assert( 1 === $wpdb->update( $items, array( 'sharing_token' => str_repeat( 'earlier-', 4 ) ), array( 'id' => $linked ) ), 'The earlier link could not be put in place.' );
		$linked_before = editorial_rehearsal_row( $items, $linked );

		$refusals = 0;
		foreach ( array( '', null, $linked_before['sharing_token'] ) as $raw_token ) {
			foreach ( array( 'create', 'update' ) as $operation ) {
				$payload = array(
					'title'         => 'Retired native token input',
					'visibility'    => 'private',
					'sharing_token' => $raw_token,
				);
				$result  = 'create' === $operation ? $writer->create_item( $payload ) : $writer->update_item( $linked, $payload );
				editorial_rehearsal_assert(
					is_wp_error( $result )
					&& 'item_sharing_token_input_retired' === $result->get_error_code()
					&& array(
						'status'     => 410,
						'field_path' => 'sharing_token',
					) === $result->get_error_data(),
					'Raw native token input did not return its retired-input response.'
				);
				editorial_rehearsal_assert( editorial_rehearsal_row( $items, $linked ) === $linked_before, 'Retired native token input changed the existing complete item row.' );
				++$refusals;
			}
		}

		editorial_rehearsal_assert( $linked === $writer->update_item( $linked, array( 'title' => 'Canonical native metadata edit' ) ), 'Canonical native metadata edit failed.' );
		$edited = editorial_rehearsal_row( $items, $linked );
		editorial_rehearsal_assert( $linked_before['sharing_token'] === $edited['sharing_token'] && 'Canonical native metadata edit' === $edited['title'], 'An ordinary native edit replaced its existing link.' );
		editorial_rehearsal_assert( $linked === $writer->update_item( $linked, array( 'title' => 'Canonical native server hardening' ), null, false ), 'Explicit native server hardening failed.' );
		editorial_rehearsal_assert( null === editorial_rehearsal_row( $items, $linked )['sharing_token'], 'Explicit native server hardening did not persist NULL.' );
		editorial_rehearsal_assert( $linked === $writer->update_item( $linked, array( 'title' => 'Canonical native revoked edit' ) ) && null === editorial_rehearsal_row( $items, $linked )['sharing_token'], 'An ordinary native edit recreated a revoked link.' );

		$unshared = $writer->create_item(
			array(
				'title'      => 'Canonical native no-link creation',
				'status'     => 'private',
				'visibility' => 'private',
			),
			null,
			false
		);
		editorial_rehearsal_assert( is_int( $unshared ) && $unshared > 0 && null === editorial_rehearsal_row( $items, $unshared )['sharing_token'], 'Server-disabled native private creation unexpectedly issued a link.' );
		$stale = $writer->update_item(
			$linked,
			array(
				'title'             => 'Canonical native stale edit',
				'expected_revision' => 0,
			)
		);
		editorial_rehearsal_assert( is_wp_error( $stale ) && 'item_revision_conflict' === $stale->get_error_code() && 409 === ( $stale->get_error_data()['status'] ?? null ), 'A stale canonical save did not retain its existing revision conflict.' );
		return array(
			'raw_input_refusals'      => $refusals,
			'no_default_link'         => true,
			'ordinary_link_preserved' => true,
			'server_no_link_policy'   => true,
			'revoked_link_preserved'  => true,
			'stale_revision_conflict' => true,
		);
	} finally {
		wp_set_current_user( $previous_user );
	}
}

function editorial_rehearsal_localization_fault( array $users, Free_Library_Item_Command_Service $service ): int {
	global $wpdb;
	if ( ! class_exists( 'Editorial_Command_Rehearsal_Faulty_WPDB' ) ) {
		class Editorial_Command_Rehearsal_Faulty_WPDB extends wpdb {
			public bool $fail_localization_update = false;

			public function query( $query ) {
				if ( $this->fail_localization_update && false !== stripos( (string) $query, 'item_localizations' ) && false !== stripos( (string) $query, 'UPDATE' ) ) {
					$this->last_error = 'fixture localization fault';
					return false;
				}
				return parent::query( $query );
			}
		}
	}
	$item_id = editorial_rehearsal_item( 'editorial-localization-fault-' . bin2hex( random_bytes( 4 ) ), $users['admin'] );
	editorial_rehearsal_seed_localization( $item_id );
	$before_item = editorial_rehearsal_row( editorial_rehearsal_table( 'items' ), $item_id );
	$before_loc = editorial_rehearsal_row( editorial_rehearsal_table( 'item_localizations' ), editorial_rehearsal_count( 'SELECT MAX(id) FROM ' . editorial_rehearsal_table( 'item_localizations' ) ) );
	$original = $wpdb;
	$faulty = new Editorial_Command_Rehearsal_Faulty_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$faulty->set_prefix( $original->prefix );
	$faulty->fail_localization_update = true;
	$GLOBALS['wpdb'] = $faulty;
	try {
		$result = $service->patch_item( $item_id, array( 'expected_revision' => 1, 'title' => 'Should roll back' ), $users['admin'] );
		editorial_rehearsal_assert( is_wp_error( $result ) && 'localization_stale_write_failed' === $result->get_error_code(), 'Localization fault returned the wrong bounded error.' );
	} finally {
		$GLOBALS['wpdb'] = $original;
	}
	editorial_rehearsal_assert( editorial_rehearsal_row( editorial_rehearsal_table( 'items' ), $item_id ) === $before_item, 'Localization failure committed item data.' );
	editorial_rehearsal_assert( editorial_rehearsal_row( editorial_rehearsal_table( 'item_localizations' ), (int) $before_loc['id'] ) === $before_loc, 'Localization failure changed localization data.' );
	return 1;
}

/** Exercise the full-form relationship owners on real independent connections. */
function editorial_rehearsal_legacy_relationships( array $users ): array {
	global $wpdb;
	if ( ! class_exists( 'Editorial_Relationship_Rehearsal_Faulty_WPDB' ) ) {
		class Editorial_Relationship_Rehearsal_Faulty_WPDB extends wpdb {
			public string $fault_table = '';
			public int $fail_on_insert = 0;
			public int $relation_inserts = 0;

			public function query( $query ) {
				if ( '' !== $this->fault_table && false !== stripos( (string) $query, 'INSERT INTO' ) && false !== strpos( (string) $query, $this->fault_table ) ) {
					$this->relation_inserts++;
					if ( $this->fail_on_insert === $this->relation_inserts ) {
						$this->last_error = 'fixture private relationship insertion fault';
						return false;
					}
				}
				return parent::query( $query );
			}
		}
	}

	$original = $wpdb;
	$previous_user = get_current_user_id();
	wp_set_current_user( $users['admin'] );
	$tables = array(
		'taxonomies' => editorial_rehearsal_table( 'term_relationships' ),
		'authors' => editorial_rehearsal_table( 'item_author_relationships' ),
		'collections' => editorial_rehearsal_table( 'collection_relationships' ),
	);
	$columns = array( 'taxonomies' => 'term_id', 'authors' => 'author_id', 'collections' => 'collection_id' );
	$items = editorial_rehearsal_table( 'items' );
	$old = array();
	$new = array();
	$suffix = bin2hex( random_bytes( 4 ) );
	$old['taxonomies'] = editorial_rehearsal_term( 'Old maintenance category', 'maintenance-old-category-' . $suffix );
	$new['taxonomies'] = array(
		editorial_rehearsal_term( 'New maintenance category one', 'maintenance-new-category-one-' . $suffix ),
		editorial_rehearsal_term( 'New maintenance category two', 'maintenance-new-category-two-' . $suffix ),
	);
	$old['authors'] = editorial_rehearsal_author( 'Old maintenance author', 'maintenance-old-author-' . $suffix, 'custom' );
	$new['authors'] = array(
		editorial_rehearsal_author( 'New maintenance author one', 'maintenance-new-author-one-' . $suffix, 'custom' ),
		editorial_rehearsal_author( 'New maintenance author two', 'maintenance-new-author-two-' . $suffix, 'custom' ),
	);
	$old['collections'] = editorial_rehearsal_collection( 'maintenance-old-collection-' . $suffix, $users['admin'] );
	$new['collections'] = array(
		editorial_rehearsal_collection( 'maintenance-new-collection-one-' . $suffix, $users['admin'] ),
		editorial_rehearsal_collection( 'maintenance-new-collection-two-' . $suffix, $users['admin'] ),
	);
	$snapshot = static function ( wpdb $connection, int $id ) use ( $tables ): array {
		$state = array();
		foreach ( $tables as $family => $table ) {
			$rows = $connection->get_results( $connection->prepare( "SELECT * FROM {$table} WHERE item_id = %d", $id ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $rows ) && '' === $connection->last_error, 'Relationship snapshot failed.' );
			$state[ $family ] = $rows;
		}
		return $state;
	};
	$payload = static function ( string $family, array $ids ): array {
		if ( 'taxonomies' === $family ) return array( 'taxonomies' => array( 'content_category' => $ids ) );
		if ( 'authors' === $family ) return array( 'authors' => array_map( static fn( int $id ): array => array( 'author_id' => $id ), $ids ) );
		return array( 'collections' => $ids );
	};
	$invoke = static function ( Free_Library_Item_Write_Service $writer, string $family, int $id, array $data ) {
		$method = new ReflectionMethod( $writer, array( 'taxonomies' => 'save_taxonomies', 'authors' => 'handle_authors', 'collections' => 'handle_collections' )[ $family ] );
		if ( 'taxonomies' === $family ) return $method->invoke( $writer, $id, $data['taxonomies'] );
		if ( 'authors' === $family ) return $method->invoke( $writer, $id, $data );
		return $method->invoke( $writer, $id, $data['collections'], $data );
	};
	$counts = array( 'owned_partial_insert_rollback' => 0, 'full_save_error_propagation' => 0, 'joined_failure_retains_owner' => 0, 'joined_success_retains_owner' => 0, 'owned_commit' => 0 );
	try {
		foreach ( $tables as $family => $table ) {
			foreach ( array_keys( $counts ) as $case ) {
				$id = editorial_rehearsal_item( 'maintenance-' . $family . '-' . $case . '-' . $suffix, $users['admin'] );
				foreach ( $tables as $seed_family => $seed_table ) {
					$seed = array( 'item_id' => $id, $columns[ $seed_family ] => $old[ $seed_family ] );
					if ( 'authors' === $seed_family ) $seed['author_role'] = 'author';
					editorial_rehearsal_assert( 1 === $original->insert( $seed_table, $seed ), 'Old relationship seed failed.' );
				}
				editorial_rehearsal_assert( false !== $original->update( $items, array( 'item_author' => 'Old maintenance author' ), array( 'id' => $id ) ), 'Author projection seed failed.' );
				$before = $snapshot( $original, $id );
				$faulty = new Editorial_Relationship_Rehearsal_Faulty_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
				$faulty->set_prefix( $original->prefix );
				$faulty->fault_table = $table;
				$is_failure = in_array( $case, array( 'owned_partial_insert_rollback', 'full_save_error_propagation', 'joined_failure_retains_owner' ), true );
				$faulty->fail_on_insert = $is_failure ? 2 : 0;
				$is_joined = in_array( $case, array( 'joined_failure_retains_owner', 'joined_success_retains_owner' ), true );
				$GLOBALS['wpdb'] = $faulty;
				try {
					if ( $is_joined ) {
						editorial_rehearsal_assert( false !== $faulty->query( 'START TRANSACTION' ), 'Caller transaction could not start.' );
						editorial_rehearsal_assert( false !== $faulty->update( $items, array( 'tags' => 'caller-owned-marker' ), array( 'id' => $id ) ), 'Caller marker could not be written.' );
					}
					$writer = new Free_Library_Item_Write_Service();
					$data = $payload( $family, $new[ $family ] );
					$result = 'full_save_error_propagation' === $case
						? $writer->update_item( $id, array_merge( array( 'title' => 'Maintenance failure must be observable', 'expected_revision' => 1 ), $data ) )
						: $invoke( $writer, $family, $id, $data );
					if ( $is_failure ) {
						editorial_rehearsal_assert( 2 === $faulty->relation_inserts, 'Fault did not follow an actual successful relationship insert.' );
						editorial_rehearsal_assert( is_wp_error( $result ) && 500 === (int) ( $result->get_error_data()['status'] ?? 0 ), 'Required relationship failure did not propagate a bounded 500.' );
						editorial_rehearsal_assert( false === strpos( (string) wp_json_encode( array( $result->get_error_message(), $result->get_error_data() ) ), 'fixture private' ), 'Relationship error exposed a private DB diagnostic.' );
						editorial_rehearsal_assert( $before === $snapshot( $faulty, $id ), 'Partial relationship replacement was not rolled back.' );
						editorial_rehearsal_assert( 'Old maintenance author' === $faulty->get_var( $faulty->prepare( "SELECT item_author FROM {$items} WHERE id = %d", $id ) ), 'Failure changed the author display projection.' );
						if ( 'full_save_error_propagation' === $case && 'authors' === $family ) {
							$author_save_error = $result->get_error_data();
							editorial_rehearsal_assert( ( $author_save_error['item_id'] ?? null ) === $id && 'partial_or_unverified' === ( $author_save_error['save_state'] ?? null ) && 'authors' === ( $author_save_error['failed_step'] ?? null ) && ! array_key_exists( 'save_committed', $author_save_error ), 'Late author failure requires review of the exact item without claiming a full-save commit.' );
							$partial_item = $faulty->get_row( $faulty->prepare( 'SELECT title, content_revision FROM %i WHERE id = %d', $items, $id ) );
							editorial_rehearsal_assert( is_object( $partial_item ) && 'Maintenance failure must be observable' === $partial_item->title && 2 === (int) $partial_item->content_revision, 'No-cover author failure preserves the earlier primary title/revision write.' );
						}
					} else {
						editorial_rehearsal_assert( true === $result, 'Successful relationship replacement failed.' );
						$actual = array_map( 'intval', $faulty->get_col( $faulty->prepare( "SELECT {$columns[$family]} FROM {$table} WHERE item_id = %d ORDER BY {$columns[$family]}", $id ) ) );
						editorial_rehearsal_assert( $new[ $family ] === $actual, 'Success did not retain the complete new relationship set.' );
					}
					if ( $is_joined ) {
						editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $faulty ), 'Nested relationship write ended its caller transaction.' );
						editorial_rehearsal_assert( 'caller-owned-marker' === $faulty->get_var( $faulty->prepare( "SELECT tags FROM {$items} WHERE id = %d", $id ) ), 'Nested relationship failure erased prior caller work.' );
						editorial_rehearsal_assert( $before === $snapshot( $original, $id ), 'Nested write committed caller relationships.' );
						editorial_rehearsal_assert( false !== $faulty->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'Caller rollback failed.' );
					}
				} finally {
					if ( true === Free_Library_Transaction_State::is_active( $faulty ) ) $faulty->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
					$GLOBALS['wpdb'] = $original;
				}
				if ( 'owned_commit' === $case ) {
					$actual = array_map( 'intval', $original->get_col( $original->prepare( "SELECT {$columns[$family]} FROM {$table} WHERE item_id = %d ORDER BY {$columns[$family]}", $id ) ) );
					editorial_rehearsal_assert( $new[ $family ] === $actual, 'Owned transaction did not commit to the independent connection.' );
				} else {
					editorial_rehearsal_assert( $before === $snapshot( $original, $id ), 'Failure or caller rollback did not preserve the original relationships.' );
				}
				$counts[ $case ]++;
			}
		}
	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
	}
	return $counts;
}

function editorial_rehearsal_revision_race( array $users, Free_Library_Item_Command_Service $service ): array {
	$item_id = editorial_rehearsal_item( 'editorial-race-' . bin2hex( random_bytes( 4 ) ), $users['admin'] );
	$previous_item = getenv( 'EDITORIAL_REHEARSAL_RACE_ITEM_ID' );
	$previous_actor = getenv( 'EDITORIAL_REHEARSAL_RACE_ACTOR_ID' );
	putenv( 'EDITORIAL_REHEARSAL_RACE_ITEM_ID=' . $item_id );
	putenv( 'EDITORIAL_REHEARSAL_RACE_ACTOR_ID=' . $users['admin'] );
	try {
		$results = editorial_rehearsal_parallel( 'item revision race', static function ( wpdb $db, int $index ) use ( $item_id, $users ): array {
		unset( $db );
		return ( new Free_Library_Item_Command_Service() )->patch_item( $item_id, array( 'expected_revision' => 1, 'title' => 'Race edit ' . $index ), $users['admin'] );
		} );
	} finally {
		putenv( false === $previous_item ? 'EDITORIAL_REHEARSAL_RACE_ITEM_ID' : 'EDITORIAL_REHEARSAL_RACE_ITEM_ID=' . $previous_item );
		putenv( false === $previous_actor ? 'EDITORIAL_REHEARSAL_RACE_ACTOR_ID' : 'EDITORIAL_REHEARSAL_RACE_ACTOR_ID=' . $previous_actor );
	}
	$wins = array_values( array_filter( $results, static fn( $value ): bool => isset( $value['changed'] ) && true === $value['changed'] ) );
	$conflicts = array_values( array_filter( $results, static fn( $value ): bool => 'item_revision_conflict' === ( $value['error_code'] ?? null ) && 409 === (int) ( $value['status'] ?? 0 ) ) );
	editorial_rehearsal_assert( 1 === count( $wins ) && 1 === count( $conflicts ), 'Revision race did not produce one winner and one 409 conflict.' );
	$row = editorial_rehearsal_row( editorial_rehearsal_table( 'items' ), $item_id );
	editorial_rehearsal_assert( 2 === (int) $row['content_revision'] && in_array( $row['title'], array( 'Race edit 0', 'Race edit 1' ), true ), 'Revision race final row is not one accepted edit at revision two.' );
	return array( 'wins' => 1, 'conflicts' => 1 );
}

function editorial_rehearsal_relations_and_permissions( array $users, Free_Library_Item_Command_Service $service ): array {
	$item_id = editorial_rehearsal_item( 'editorial-relations-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$author_a = editorial_rehearsal_author( 'Relation Author A', 'relation-author-a-' . bin2hex( random_bytes( 3 ) ) );
	$author_b = editorial_rehearsal_author( 'Relation Author B', 'relation-author-b-' . bin2hex( random_bytes( 3 ) ) );
	$author_c = editorial_rehearsal_author( 'Relation Author C', 'relation-author-c-' . bin2hex( random_bytes( 3 ) ) );
	$term_a = editorial_rehearsal_term( 'Category A', 'relation-category-a-' . bin2hex( random_bytes( 3 ) ) );
	$term_b = editorial_rehearsal_term( 'Category B', 'relation-category-b-' . bin2hex( random_bytes( 3 ) ) );
	$term_c = editorial_rehearsal_term( 'Category C', 'relation-category-c-' . bin2hex( random_bytes( 3 ) ) );
	$invalid_term = editorial_rehearsal_term( 'Type fixture', 'relation-type-' . bin2hex( random_bytes( 3 ) ), 'type' );
	$collection_a = editorial_rehearsal_collection( 'relation-collection-a-' . bin2hex( random_bytes( 3 ) ), $users['admin'] );
	$collection_b = editorial_rehearsal_collection( 'relation-collection-b-' . bin2hex( random_bytes( 3 ) ), $users['admin'] );
	$collection_c = editorial_rehearsal_collection( 'relation-collection-c-' . bin2hex( random_bytes( 3 ) ), $users['admin'] );
	$denied_collection = editorial_rehearsal_collection( 'relation-collection-denied-' . bin2hex( random_bytes( 3 ) ), $users['admin'] );
	global $wpdb;
	$db = Free_Library_Database::instance();
	$wpdb->insert( $db->get_table_name( 'item_author_relationships' ), array( 'item_id' => $item_id, 'author_id' => $author_a, 'author_role' => 'author', 'sort_order' => 0 ) );
	$wpdb->insert( $db->get_table_name( 'term_relationships' ), array( 'item_id' => $item_id, 'term_id' => $term_a ) );
	$wpdb->insert( $db->get_table_name( 'collection_relationships' ), array( 'item_id' => $item_id, 'collection_id' => $collection_a ) );
	$start = editorial_rehearsal_relations( $item_id );
	$rev = 1;
	$author_replace = editorial_rehearsal_relation_call( $service, $item_id, array( 'expected_revision' => $rev, 'family' => 'authors', 'mode' => 'replace', 'values' => array( array( 'author_id' => $author_a, 'role' => 'author' ), array( 'author_id' => $author_b, 'role' => 'editor' ) ) ), $users['admin'] );
	$rev++;
	editorial_rehearsal_assert( true === $author_replace['changed'], 'Author replace did not change relations.' );
	$after_author = editorial_rehearsal_relations( $item_id );
	editorial_rehearsal_assert( $start['taxonomies'] === $after_author['taxonomies'] && $start['collections'] === $after_author['collections'], 'Author replace changed another relation family.' );
	$author_add_noop = editorial_rehearsal_relation_call( $service, $item_id, array( 'expected_revision' => $rev, 'family' => 'authors', 'mode' => 'add', 'values' => array( array( 'author_id' => $author_b, 'role' => 'editor' ) ) ), $users['admin'] );
	editorial_rehearsal_assert( false === $author_add_noop['changed'] && $rev === (int) $author_add_noop['content_revision'], 'Repeated author add was not a no-op.' );
	$author_remove = editorial_rehearsal_relation_call( $service, $item_id, array( 'expected_revision' => $rev, 'family' => 'authors', 'mode' => 'remove', 'values' => array( array( 'author_id' => $author_b, 'role' => 'editor' ) ) ), $users['admin'] );
	$rev++;
	editorial_rehearsal_assert( true === $author_remove['changed'], 'Author remove did not change relations.' );
	$taxonomy_replace = editorial_rehearsal_relation_call( $service, $item_id, array( 'expected_revision' => $rev, 'family' => 'taxonomies', 'mode' => 'replace', 'taxonomy' => 'content_category', 'values' => array( $term_a, $term_b ) ), $users['admin'] );
	$rev++;
	editorial_rehearsal_assert( true === $taxonomy_replace['changed'], 'Category replace did not change relations.' );
	$before_tax_add = editorial_rehearsal_relations( $item_id );
	$taxonomy_add = editorial_rehearsal_relation_call( $service, $item_id, array( 'expected_revision' => $rev, 'family' => 'taxonomies', 'mode' => 'add', 'taxonomy' => 'content_category', 'values' => array( $term_c ) ), $users['admin'] );
	$rev++;
	editorial_rehearsal_assert( true === $taxonomy_add['changed'] && $before_tax_add['authors'] === editorial_rehearsal_relations( $item_id )['authors'], 'Category add changed authors.' );
	$taxonomy_remove = editorial_rehearsal_relation_call( $service, $item_id, array( 'expected_revision' => $rev, 'family' => 'taxonomies', 'mode' => 'remove', 'taxonomy' => 'content_category', 'values' => array( $term_b ) ), $users['admin'] );
	$rev++;
	editorial_rehearsal_assert( true === $taxonomy_remove['changed'], 'Category remove did not change relations.' );
	$collections_replace = editorial_rehearsal_relation_call( $service, $item_id, array( 'expected_revision' => $rev, 'family' => 'collections', 'mode' => 'replace', 'values' => array( $collection_a, $collection_b ) ), $users['admin'] );
	$rev++;
	editorial_rehearsal_assert( true === $collections_replace['changed'], 'Collection replace did not change relations.' );
	$collections_add = editorial_rehearsal_relation_call( $service, $item_id, array( 'expected_revision' => $rev, 'family' => 'collections', 'mode' => 'add', 'values' => array( $collection_c ) ), $users['admin'] );
	$rev++;
	editorial_rehearsal_assert( true === $collections_add['changed'], 'Collection add did not change relations.' );
	$collections_remove = editorial_rehearsal_relation_call( $service, $item_id, array( 'expected_revision' => $rev, 'family' => 'collections', 'mode' => 'remove', 'values' => array( $collection_b ) ), $users['admin'] );
	$rev++;
	editorial_rehearsal_assert( true === $collections_remove['changed'], 'Collection remove did not change relations.' );
	$collection_noop = editorial_rehearsal_relation_call( $service, $item_id, array( 'expected_revision' => $rev, 'family' => 'collections', 'mode' => 'remove', 'values' => array( $collection_b ) ), $users['admin'] );
	editorial_rehearsal_assert( false === $collection_noop['changed'] && $rev === (int) $collection_noop['content_revision'], 'Repeated collection remove was not a no-op.' );
	$before_denied = editorial_rehearsal_relations( $item_id );
	$denied = $service->update_relations( $item_id, array( 'expected_revision' => $rev, 'family' => 'collections', 'mode' => 'add', 'values' => array( $denied_collection ) ), $users['owner'] );
	editorial_rehearsal_assert( is_wp_error( $denied ) && 403 === (int) ( $denied->get_error_data()['status'] ?? 0 ), 'Denied collection relationship was allowed.' );
	editorial_rehearsal_assert( $before_denied === editorial_rehearsal_relations( $item_id ) && $rev === (int) editorial_rehearsal_row( editorial_rehearsal_table( 'items' ), $item_id )['content_revision'], 'Denied collection changed state.' );
	$before_invalid = editorial_rehearsal_relations( $item_id );
	$invalid = $service->update_relations( $item_id, array( 'expected_revision' => $rev, 'family' => 'taxonomies', 'mode' => 'add', 'taxonomy' => 'content_category', 'values' => array( $invalid_term ) ), $users['admin'] );
	editorial_rehearsal_assert( is_wp_error( $invalid ) && 'item_command_invalid_taxonomy' === $invalid->get_error_code(), 'Invalid canonical taxonomy target was allowed.' );
	editorial_rehearsal_assert( $before_invalid === editorial_rehearsal_relations( $item_id ) && $rev === (int) editorial_rehearsal_row( editorial_rehearsal_table( 'items' ), $item_id )['content_revision'], 'Invalid taxonomy target changed state.' );
	$owner_item = editorial_rehearsal_item( 'editorial-owner-' . bin2hex( random_bytes( 4 ) ), $users['owner'], 'draft', 'private' );
	$owner_patch = $service->patch_item( $owner_item, array( 'expected_revision' => 1, 'title' => 'Owner edit' ), $users['owner'] );
	editorial_rehearsal_assert( ! is_wp_error( $owner_patch ) && true === $owner_patch['changed'], 'Ordinary private owner could not edit its item.' );
	$ordinary_denial = $service->patch_item( $owner_item, array( 'expected_revision' => 2, 'title' => 'Should be denied' ), $users['generic'] );
	editorial_rehearsal_assert( is_wp_error( $ordinary_denial ) && 'rest_forbidden' === $ordinary_denial->get_error_code(), 'Ordinary non-owner received edit authority.' );
	return array( 'authors' => 3, 'taxonomies' => 3, 'collections' => 3, 'denied_rollback' => 1, 'permission_boundary' => 1 );
}

function editorial_rehearsal_author_identity( array $users ): array {
	global $wpdb;
	$service = new Free_Library_Network_Author_Service();
	$namesake = editorial_rehearsal_author( 'Concurrent User', 'custom-namesake-' . bin2hex( random_bytes( 3 ) ), 'custom', 0 );
	$previous_user = getenv( 'EDITORIAL_REHEARSAL_AUTHOR_USER_ID' );
	putenv( 'EDITORIAL_REHEARSAL_AUTHOR_USER_ID=' . $users['race'] );
	try {
		$concurrent = editorial_rehearsal_parallel( 'author ensure race', static function ( wpdb $db, int $index ) use ( $users, $service ): array {
		unset( $db, $index );
		return $service->ensure( $users['race'] );
		} );
	} finally {
		putenv( false === $previous_user ? 'EDITORIAL_REHEARSAL_AUTHOR_USER_ID' : 'EDITORIAL_REHEARSAL_AUTHOR_USER_ID=' . $previous_user );
	}
	$created = array_values( array_filter( $concurrent, static fn( $value ): bool => isset( $value['created'] ) && true === $value['created'] ) );
	$replayed = array_values( array_filter( $concurrent, static fn( $value ): bool => isset( $value['created'] ) && false === $value['created'] ) );
	editorial_rehearsal_assert( 1 === count( $created ) && 1 === count( $replayed ), 'Author ensure race did not produce exactly one create and one replay.' );
	$created_author = $created[0]['author'] ?? null;
	$replayed_author = $replayed[0]['author'] ?? null;
	$created_id = (int) ( is_array( $created_author ) ? ( $created_author['id'] ?? 0 ) : ( $created_author->id ?? 0 ) );
	$replayed_id = (int) ( is_array( $replayed_author ) ? ( $replayed_author['id'] ?? 0 ) : ( $replayed_author->id ?? 0 ) );
	editorial_rehearsal_assert( $created_id > 0 && $created_id === $replayed_id, 'Author ensure race returned different canonical IDs.' );
	editorial_rehearsal_assert( 1 === editorial_rehearsal_count( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . editorial_rehearsal_table( 'authors' ) . ' WHERE network_user_id = %d', $users['race'] ) ), 'Author ensure race created duplicate mappings.' );
	editorial_rehearsal_assert( isset( $created[0]['warnings'][0]['candidates'] ) && (int) $created[0]['warnings'][0]['candidates'][0]['id'] === $namesake, 'Namesake custom author warning was not retained.' );

	$conflict_author = editorial_rehearsal_author( 'Conflicting User', 'custom-conflict-' . bin2hex( random_bytes( 3 ) ), 'custom', $users['conflict'] );
	$conflict = $service->ensure( $users['conflict'] );
	editorial_rehearsal_assert( is_wp_error( $conflict ) && 'rest_network_author_identity_conflict' === $conflict->get_error_code() && 409 === (int) ( $conflict->get_error_data()['status'] ?? 0 ), 'Custom author carrying a user ID was silently retyped.' );
	editorial_rehearsal_assert( $conflict_author > 0, 'Conflict fixture did not persist.' );

	$generic_service = new Free_Library_Author_Service();
	$generic_saved = $generic_service->save_author_details( array( 'name' => 'Generic Network User', 'type' => 'network', 'network_user_id' => $users['generic'] ) );
	editorial_rehearsal_assert( is_array( $generic_saved ), 'Generic network author save failed.' );
	$generic_ensure = $service->ensure( $users['generic'] );
	editorial_rehearsal_assert( is_array( $generic_ensure ) && false === $generic_ensure['created'] && (int) $generic_saved['id'] === (int) $generic_ensure['author']->id, 'Generic network save duplicated through ensure.' );

	$rollback_user = wp_insert_user( array( 'user_login' => 'editorial_rollback', 'user_pass' => 'fixture-rollback-password', 'user_email' => 'editorial-rollback@example.invalid', 'role' => 'subscriber', 'display_name' => 'Rollback Network User' ) );
	editorial_rehearsal_assert( ! is_wp_error( $rollback_user ) && (int) $rollback_user > 0, 'Rollback identity user could not be created.' );
	editorial_rehearsal_assert( 0 === (int) $wpdb->query( 'START TRANSACTION' ), 'Generic caller transaction could not start.' );
	$generic_in_transaction = $generic_service->save_author_details( array( 'name' => 'Rollback Network User', 'type' => 'network', 'network_user_id' => (int) $rollback_user ) );
	editorial_rehearsal_assert( is_array( $generic_in_transaction ), 'Generic caller-owned network save failed.' );
	editorial_rehearsal_assert( 1 === editorial_rehearsal_count( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . editorial_rehearsal_table( 'authors' ) . ' WHERE network_user_id = %d', (int) $rollback_user ) ), 'Generic caller-owned write did not persist in its open transaction.' );
	$wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
	editorial_rehearsal_assert( 0 === editorial_rehearsal_count( $wpdb->prepare( 'SELECT COUNT(*) FROM ' . editorial_rehearsal_table( 'authors' ) . ' WHERE network_user_id = %d', (int) $rollback_user ) ), 'Caller rollback did not remove generic primary mapping.' );
	$after_rollback = $service->ensure( (int) $rollback_user );
	editorial_rehearsal_assert( is_array( $after_rollback ) && true === $after_rollback['created'], 'Ensure could not recreate rolled-back generic identity.' );
	return array( 'race_created' => 1, 'race_replayed' => 1, 'namesake_warning' => 1, 'generic_replay' => 1, 'generic_rollback_recovery' => 1 );
}

function editorial_rehearsal_highlight_fixtures( array $users ): array {
	global $wpdb;
	$eligible_a = editorial_rehearsal_item( 'highlight-eligible-a-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
	$eligible_b = editorial_rehearsal_item( 'highlight-eligible-b-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
	editorial_rehearsal_item_type( $eligible_a );
	editorial_rehearsal_item_type( $eligible_b );

	$private = editorial_rehearsal_item( 'highlight-private-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'private' );
	$draft = editorial_rehearsal_item( 'highlight-draft-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'draft', 'public' );
	$unlisted = editorial_rehearsal_item( 'highlight-unlisted-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
	$child = editorial_rehearsal_item( 'highlight-child-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
	$hidden_type = editorial_rehearsal_item( 'highlight-hidden-type-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
	$owned = editorial_rehearsal_item( 'highlight-owned-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
	$ambiguous = editorial_rehearsal_item( 'highlight-ambiguous-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
	editorial_rehearsal_item_type( $private );
	editorial_rehearsal_item_type( $draft );
	editorial_rehearsal_item_type( $unlisted );
	editorial_rehearsal_item_type( $child );
	editorial_rehearsal_item_type( $owned );
	editorial_rehearsal_item_type( $ambiguous );
	$hidden_slug = 'highlight-hidden-' . bin2hex( random_bytes( 3 ) );
	editorial_rehearsal_item_type( $hidden_type, $hidden_slug, false, false );
	editorial_rehearsal_assert( 1 === (int) $wpdb->update( editorial_rehearsal_table( 'items' ), array( 'is_unlisted' => 1 ), array( 'id' => $unlisted ) ), 'Unlisted highlight fixture could not be marked.' );
	editorial_rehearsal_assert( 1 === (int) $wpdb->update( editorial_rehearsal_table( 'items' ), array( 'parent_id' => $eligible_a ), array( 'id' => $child ) ), 'Child highlight fixture could not be related.' );
	editorial_rehearsal_assert( 1 === (int) $wpdb->update( editorial_rehearsal_table( 'items' ), array(
		'lms_mode'   => 1,
		'extra_data' => wp_json_encode( array( 'lms_course_id' => 901, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course' ) ),
	), array( 'id' => $owned ) ), 'Owned LMS highlight fixture could not be marked.' );
	editorial_rehearsal_assert( 1 === (int) $wpdb->update( editorial_rehearsal_table( 'items' ), array(
		'lms_mode'   => 1,
		'extra_data' => wp_json_encode( array( 'lms_course_id' => 902, 'lms_sync_mode' => 'unexpected', 'lms_entity_type' => 'course' ) ),
	), array( 'id' => $ambiguous ) ), 'Ambiguous LMS highlight fixture could not be marked.' );

	$all_ids = array( $eligible_a, $eligible_b, $private, $draft, $unlisted, $child, $hidden_type, $owned, $ambiguous );
	$rows = array();
	foreach ( $all_ids as $id ) {
		$rows[ $id ] = editorial_rehearsal_row( editorial_rehearsal_table( 'items' ), $id );
	}
	return array(
		'eligible' => array( $eligible_a, $eligible_b ),
		'ineligible' => array( $private, $draft, $unlisted, $child, $hidden_type ),
		'owned' => $owned,
		'ambiguous' => $ambiguous,
		'rows' => $rows,
	);
}

function editorial_rehearsal_highlights( array $users ): array {
	global $wpdb;
	$fixtures = editorial_rehearsal_highlight_fixtures( $users );
	$eligible = $fixtures['eligible'];
	$service = new Free_Library_Highlight_Service();
	$option = Free_Library_Highlight_Service::OPTION_NAME;

	delete_option( $option );
	editorial_rehearsal_reset_highlight_caches();
	$default = Free_Library_Highlight_Service::resolve_highlights( 'view', 0 );
	editorial_rehearsal_assert( is_array( $default ) && false === $default['settings']['enabled'] && array() === $default['items'], 'Fresh highlight registry did not resolve to disabled and empty.' );
	editorial_rehearsal_assert( null === $wpdb->get_var( $wpdb->prepare( "SELECT option_id FROM {$wpdb->options} WHERE option_name = %s", $option ) ), 'Fresh highlight registry unexpectedly persisted an option.' );

	$added = $service->set_item_highlighted( $eligible[0], array( 'highlighted' => true ), $users['admin'] );
	editorial_rehearsal_assert( ! is_wp_error( $added ) && true === $added['is_highlighted'], 'Initial highlight add failed.' );
	$after_add = editorial_rehearsal_highlight_state();
	$repeat_add = $service->set_item_highlighted( $eligible[0], array( 'highlighted' => true ), $users['admin'] );
	editorial_rehearsal_assert( ! is_wp_error( $repeat_add ) && true === $repeat_add['is_highlighted'] && $after_add === editorial_rehearsal_highlight_state(), 'Repeated highlight add was not idempotent.' );
	$removed = $service->set_item_highlighted( $eligible[0], array( 'highlighted' => false ), $users['admin'] );
	editorial_rehearsal_assert( ! is_wp_error( $removed ) && false === $removed['is_highlighted'], 'Initial highlight remove failed.' );
	$after_remove = editorial_rehearsal_highlight_state();
	$repeat_remove = $service->set_item_highlighted( $eligible[0], array( 'highlighted' => false ), $users['admin'] );
	editorial_rehearsal_assert( ! is_wp_error( $repeat_remove ) && false === $repeat_remove['is_highlighted'] && $after_remove === editorial_rehearsal_highlight_state(), 'Repeated highlight remove was not idempotent.' );

	$previous_item_0 = getenv( 'EDITORIAL_REHEARSAL_HIGHLIGHT_ITEM_0' );
	$previous_item_1 = getenv( 'EDITORIAL_REHEARSAL_HIGHLIGHT_ITEM_1' );
	putenv( 'EDITORIAL_REHEARSAL_HIGHLIGHT_ITEM_0=' . $eligible[0] );
	putenv( 'EDITORIAL_REHEARSAL_HIGHLIGHT_ITEM_1=' . $eligible[1] );
	try {
		$add_race = editorial_rehearsal_parallel( 'highlight add race', static function ( wpdb $db, int $index ) use ( $eligible, $users ): array {
			unset( $db, $index, $eligible, $users );
			return array();
		} );
	} finally {
		putenv( false === $previous_item_0 ? 'EDITORIAL_REHEARSAL_HIGHLIGHT_ITEM_0' : 'EDITORIAL_REHEARSAL_HIGHLIGHT_ITEM_0=' . $previous_item_0 );
		putenv( false === $previous_item_1 ? 'EDITORIAL_REHEARSAL_HIGHLIGHT_ITEM_1' : 'EDITORIAL_REHEARSAL_HIGHLIGHT_ITEM_1=' . $previous_item_1 );
	}
	// The highlight registry lock does not wait (GET_LOCK with a zero timeout
	// since bb669186): an overlapping editor gets 409 highlight_lock_conflict
	// and is told to retry. At most one worker per race may meet it, and its
	// retry must then succeed; the registry checks below are unchanged.
	$highlight_conflicts = 0;
	$settle_highlight    = static function ( array $result, callable $retry ) use ( &$highlight_conflicts ): array {
		if ( 'highlight_lock_conflict' !== ( $result['error_code'] ?? null ) ) {
			return $result;
		}
		editorial_rehearsal_assert( 409 === (int) ( $result['status'] ?? 0 ) && 0 === $highlight_conflicts, 'A highlight race met more than one lock conflict or a non-409 conflict.' );
		++$highlight_conflicts;
		$retried = $retry();
		return is_wp_error( $retried ) ? editorial_rehearsal_error( $retried ) : $retried;
	};
	foreach ( $add_race as $index => $result ) {
		$result = $settle_highlight( $result, static fn() => Free_Library_Highlight_Service::set_item_highlighted( $eligible[ $index ], array( 'highlighted' => true ), $users['admin'] ) );
		editorial_rehearsal_assert( ! isset( $result['error_code'] ) && true === ( $result['is_highlighted'] ?? false ), 'Concurrent highlight add did not succeed.' );
	}
	$state_after_race = editorial_rehearsal_highlight_state();
	$sorted_ids = $state_after_race['ids'];
	sort( $sorted_ids );
	editorial_rehearsal_assert( $sorted_ids === $eligible, 'Concurrent highlight adds lost a registry member.' );
	$autoload = editorial_rehearsal_highlight_autoload();
	editorial_rehearsal_assert( in_array( $autoload, array( '0', 'false', 'off', 'no' ), true ), 'Highlight option is autoloaded or has an unexpected autoload marker.' );

	$settings = $service->update_settings( array( 'enabled' => true, 'limit' => 1 ), $users['admin'] );
	editorial_rehearsal_assert( ! is_wp_error( $settings ) && true === $settings['settings']['enabled'] && 1 === $settings['settings']['limit'], 'Highlight settings could not be enabled with a bounded limit.' );
	$state_before_public = editorial_rehearsal_highlight_state();
	$public = Free_Library_Highlight_Service::resolve_highlights( 'view', $users['admin'] );
	$public_ids = array_map( static fn( $item ): int => (int) ( $item['id'] ?? 0 ), $public['items'] );
	$newest = (int) end( $state_before_public['ids'] );
	editorial_rehearsal_assert( true === $public['settings']['enabled'] && 1 === count( $public_ids ) && $newest === $public_ids[0], 'Public highlights did not return the newest eligible selection within the limit.' );

	$previous_remove = getenv( 'EDITORIAL_REHEARSAL_HIGHLIGHT_REMOVE_ITEM_ID' );
	putenv( 'EDITORIAL_REHEARSAL_HIGHLIGHT_REMOVE_ITEM_ID=' . $eligible[0] );
	try {
		$settings_remove_race = editorial_rehearsal_parallel( 'highlight settings/remove race', static function ( wpdb $db, int $index ) use ( $eligible, $users ): array {
			unset( $db, $index, $eligible, $users );
			return array();
		} );
	} finally {
		putenv( false === $previous_remove ? 'EDITORIAL_REHEARSAL_HIGHLIGHT_REMOVE_ITEM_ID' : 'EDITORIAL_REHEARSAL_HIGHLIGHT_REMOVE_ITEM_ID=' . $previous_remove );
	}
	$highlight_conflicts     = 0;
	$settings_remove_race[0] = $settle_highlight( $settings_remove_race[0], static fn() => Free_Library_Highlight_Service::update_settings( array( 'mode' => 'cards' ), $users['admin'] ) );
	$settings_remove_race[1] = $settle_highlight( $settings_remove_race[1], static fn() => Free_Library_Highlight_Service::set_item_highlighted( $eligible[0], array( 'highlighted' => false ), $users['admin'] ) );
	editorial_rehearsal_assert( isset( $settings_remove_race[0]['settings'] ) && isset( $settings_remove_race[1]['is_highlighted'] ) && false === $settings_remove_race[1]['is_highlighted'], 'Concurrent settings/remove commands did not both complete.' );
	$state_after_settings_remove = editorial_rehearsal_highlight_state();
	editorial_rehearsal_assert( array( $eligible[1] ) === $state_after_settings_remove['ids'] && true === $state_after_settings_remove['enabled'] && 'cards' === $state_after_settings_remove['mode'] && 1 === $state_after_settings_remove['limit'], 'Concurrent settings and remove commands lost one of their changes.' );

	foreach ( $fixtures['ineligible'] as $id ) {
		$rejected = $service->set_item_highlighted( $id, array( 'highlighted' => true ), $users['admin'] );
		editorial_rehearsal_assert( is_wp_error( $rejected ) && 400 === (int) ( $rejected->get_error_data()['status'] ?? 0 ), 'Ineligible highlight fixture was accepted: ' . $id );
	}
	foreach ( array( $fixtures['owned'], $fixtures['ambiguous'] ) as $id ) {
		$rejected = $service->set_item_highlighted( $id, array( 'highlighted' => true ), $users['admin'] );
		editorial_rehearsal_assert( is_wp_error( $rejected ) && in_array( (int) ( $rejected->get_error_data()['status'] ?? 0 ), array( 400, 409 ), true ), 'LMS-owned or ambiguous highlight fixture was accepted: ' . $id );
	}
	$member_settings = $service->update_settings( array( 'enabled' => false ), $users['owner'] );
	$member_add = $service->set_item_highlighted( $eligible[0], array( 'highlighted' => true ), $users['owner'] );
	editorial_rehearsal_assert( is_wp_error( $member_settings ) && 403 === (int) ( $member_settings->get_error_data()['status'] ?? 0 ) && is_wp_error( $member_add ) && 403 === (int) ( $member_add->get_error_data()['status'] ?? 0 ), 'Ordinary members received highlight write authority.' );

	$selected = array_merge( array( $eligible[1] ), $fixtures['ineligible'], array( $fixtures['owned'], $fixtures['ambiguous'] ) );
	$manual_state = array( 'enabled' => true, 'mode' => 'carousel', 'limit' => 24, 'ids' => $selected );
	editorial_rehearsal_assert( false !== update_option( $option, $manual_state ), 'Stale highlight selection fixture could not be stored.' );
	editorial_rehearsal_reset_highlight_caches();
	$edit = Free_Library_Highlight_Service::resolve_highlights( 'edit', $users['admin'] );
	$edit_ids = array_map( static fn( $item ): int => (int) ( $item['id'] ?? 0 ), $edit['items'] );
	editorial_rehearsal_assert( in_array( $fixtures['owned'], $edit_ids, true ) && in_array( $fixtures['ambiguous'], $edit_ids, true ), 'Editor projection did not retain stale LMS selections for review.' );
	$public_stale = Free_Library_Highlight_Service::resolve_highlights( 'view', $users['admin'] );
	$public_stale_ids = array_map( static fn( $item ): int => (int) ( $item['id'] ?? 0 ), $public_stale['items'] );
	editorial_rehearsal_assert( array( $eligible[1] ) === $public_stale_ids, 'Public highlights exposed ineligible, hidden, or LMS-owned selections.' );

	foreach ( $fixtures['rows'] as $id => $before_row ) {
		editorial_rehearsal_assert( $before_row === editorial_rehearsal_row( editorial_rehearsal_table( 'items' ), (int) $id ), 'Highlight action changed raw item or catalogue sort fields: ' . $id );
	}
	return array( 'default_disabled' => 1, 'race_adds' => 2, 'settings_remove_race' => 1, 'idempotent' => 2, 'refusal_cases' => 7, 'public_projection' => 1, 'member_denial' => 1 );
}

function editorial_rehearsal_catalogue_facets( array $users ): array {
	global $wpdb;
	$read_service = new Free_Library_Item_Read_Service();
	$previous_user = get_current_user_id();
	$option_state = array();
	$assertions = 0;
	$check = static function ( bool $condition, string $message ) use ( &$assertions ): void {
		$assertions++;
		editorial_rehearsal_assert( $condition, $message );
	};
	$canonicalize = static function ( array $facets ): array {
		$normalized = array();
		foreach ( array( 'type', 'content_category', 'language' ) as $family ) {
			$normalized[ $family ] = array();
			foreach ( (array) ( $facets[ $family ] ?? array() ) as $choice ) {
				$normalized[ $family ][] = array(
					'value' => (string) ( $choice['value'] ?? '' ),
					'count' => (int) ( $choice['count'] ?? 0 ),
				);
			}
			usort( $normalized[ $family ], static function ( array $left, array $right ): int {
				return strcmp( $left['value'], $right['value'] );
			} );
		}
		return $normalized;
	};
	$attach_term = static function ( int $item_id, int $term_id ) use ( $wpdb ): void {
		$relationships = editorial_rehearsal_table( 'term_relationships' );
		editorial_rehearsal_assert(
			1 === (int) $wpdb->query( $wpdb->prepare( "INSERT IGNORE INTO {$relationships} (item_id,term_id) VALUES (%d,%d)", $item_id, $term_id ) ),
			'Facet term relation seed failed.'
		);
	};
	$seed_localization = static function ( int $item_id, string $language ) use ( $wpdb ): void {
		$item = (object) editorial_rehearsal_row( editorial_rehearsal_table( 'items' ), $item_id );
		$hash = ( new Free_Library_Localization_Service() )->get_source_hash( $item );
		$localizations = editorial_rehearsal_table( 'item_localizations' );
		editorial_rehearsal_assert(
			1 === (int) $wpdb->insert( $localizations, array(
				'item_id'              => $item_id,
				'language_code'        => $language,
				'title'               => 'Published facet title',
				'description'         => 'Published facet description',
				'workflow_status'      => 'published',
				'source_hash'          => $hash,
				'is_stale'             => 0,
				'provenance'           => 'manual',
				'managed_by'           => 'library',
				'content_revision'     => 1,
				'published_title'      => 'Published facet title',
				'published_description' => 'Published facet description',
				'published_source_hash' => $hash,
				'published_revision'   => 1,
				'published_at'         => '2026-09-12 12:00:00',
				'date_created'         => '2026-09-12 12:00:00',
				'date_modified'        => '2026-09-12 12:00:00',
			) ),
			'Facet localization seed failed.'
		);
	};
	$seed_version = static function ( int $item_id, string $language, string $readiness = 'ready' ) use ( $wpdb ): void {
		$versions = editorial_rehearsal_table( 'item_versions' );
		editorial_rehearsal_assert(
			1 === (int) $wpdb->insert( $versions, array(
				'item_id'             => $item_id,
				'file_type'           => 'pdf',
				'source_type'         => 'local_file',
				'source_value'        => 'facet-version-' . bin2hex( random_bytes( 3 ) ),
				'is_encrypted'        => 0,
				'original_filename'   => 'facet.pdf',
				'language_code'       => $language,
				'variant_label'       => '',
				'version_role'        => 'main',
				'is_primary'          => 1,
				'timeline_group'      => 'original',
				'source_version_id'   => null,
				'source_metadata'     => '{}',
				'readiness_status'    => $readiness,
				'playback_compatible' => 1,
				'provider_managed'    => 0,
			) ),
			'Facet version seed failed.'
		);
	};
	$previous_options = array( 'free_library_localization_enabled', 'free_library_variant_player_enabled' );
	foreach ( $previous_options as $option_name ) {
		$option_exists = $wpdb->get_var( $wpdb->prepare( "SELECT option_name FROM {$wpdb->options} WHERE option_name = %s", $option_name ) );
		editorial_rehearsal_assert( '' === (string) $wpdb->last_error, 'Facet option state lookup failed.' );
		$option_state[ $option_name ] = array(
			'exists' => $option_name === (string) $option_exists,
			'value'  => get_option( $option_name, false ),
		);
		update_option( $option_name, true );
	}

	try {
		$book_slug = 'facet-book-' . bin2hex( random_bytes( 3 ) );
		$video_slug = 'facet-video-' . bin2hex( random_bytes( 3 ) );
		$history_slug = 'facet-history-' . bin2hex( random_bytes( 3 ) );
		$science_slug = 'facet-science-' . bin2hex( random_bytes( 3 ) );
		$book_term = editorial_rehearsal_term( 'Facet Book', $book_slug, 'type' );
		$video_term = editorial_rehearsal_term( 'Facet Video', $video_slug, 'type' );
		$history_term = editorial_rehearsal_term( 'Facet History', $history_slug );
		$science_term = editorial_rehearsal_term( 'Facet Science', $science_slug );
		$seed_item = static function ( string $slug, int $author_id, string $status, string $visibility, string $language, int $type_term, int $category_term, bool $recommendation ) use ( $wpdb, $attach_term ): int {
			$item_id = editorial_rehearsal_item( $slug, $author_id, $status, $visibility );
			editorial_rehearsal_assert(
				1 === (int) $wpdb->update( editorial_rehearsal_table( 'items' ), array(
					'language_code'     => $language,
					'title'             => 'Facet marker ' . $slug,
					'description'       => 'Facet marker description',
					'is_recommendation' => $recommendation ? 1 : 0,
					'tags'              => 'facet-marker',
				), array( 'id' => $item_id ) ),
				'Facet item update failed.'
			);
			$attach_term( $item_id, $type_term );
			$attach_term( $item_id, $category_term );
			return $item_id;
		};

		$items = array(
			'public_en' => $seed_item( 'facet-public-en-' . bin2hex( random_bytes( 3 ) ), $users['admin'], 'publish', 'public', 'en', $book_term, $history_term, false ),
			'public_de_recommendation' => $seed_item( 'facet-public-de-rec-' . bin2hex( random_bytes( 3 ) ), $users['admin'], 'publish', 'public', 'de', $video_term, $science_term, true ),
			'private_en_recommendation' => $seed_item( 'facet-private-en-rec-' . bin2hex( random_bytes( 3 ) ), $users['owner'], 'publish', 'private', 'en', $book_term, $science_term, true ),
			'draft_de' => $seed_item( 'facet-draft-de-' . bin2hex( random_bytes( 3 ) ), $users['owner'], 'draft', 'private', 'de', $video_term, $history_term, false ),
			'public_alias' => $seed_item( 'facet-public-alias-' . bin2hex( random_bytes( 3 ) ), $users['admin'], 'publish', 'public', 'english', $book_term, $history_term, false ),
			'public_en_second' => $seed_item( 'facet-public-en-second-' . bin2hex( random_bytes( 3 ) ), $users['admin'], 'publish', 'public', 'EN', $video_term, $science_term, false ),
		);
		$seed_localization( $items['public_en'], 'pl' );
		$seed_localization( $items['public_de_recommendation'], 'en' );
		$seed_localization( $items['private_en_recommendation'], 'de' );
		$seed_localization( $items['draft_de'], 'en' );
		$seed_localization( $items['public_en_second'], 'en' );
		$seed_version( $items['public_en'], 'de' );
		$seed_version( $items['public_de_recommendation'], 'en' );
		$seed_version( $items['public_de_recommendation'], 'en' );
		$seed_version( $items['private_en_recommendation'], 'de' );
		$seed_version( $items['draft_de'], 'pl' );
		$seed_version( $items['public_en_second'], 'en' );
		$seed_version( $items['public_en_second'], 'en' );
		$include = array_values( array_map( 'intval', $items ) );
		$cases = array(
			'base' => array(),
			'search' => array( 'search_terms' => array( 'Facet marker' ) ),
			'recommendation' => array( 'is_recommendation' => true ),
			'selected_type' => array( 'type' => $book_slug ),
			'selected_category' => array( 'content_category' => $science_slug ),
			'selected_language' => array( 'available_in' => 'de' ),
			'combined' => array(
				'search_terms'    => array( 'Facet marker' ),
				'is_recommendation' => false,
				'type'            => $book_slug,
				'content_category' => $history_slug,
				'available_in'    => 'en',
			),
			'draft' => array( 'status' => 'draft' ),
		);
		$actors = array( 'anonymous' => 0, 'owner' => (int) $users['owner'], 'admin' => (int) $users['admin'] );
		foreach ( $actors as $actor_name => $actor_id ) {
			wp_set_current_user( $actor_id );
			foreach ( $cases as $case_name => $case_params ) {
				$params = array_merge( $case_params, array( 'include' => $include ) );
				$facets = $read_service->get_facets( $params );
				$check( is_array( $facets ) && array( 'type', 'content_category', 'language', 'author' ) === array_keys( $facets ), "{$actor_name}/{$case_name} returned malformed facets." );
				$first_page = $read_service->get_facets( array_merge( $params, array( 'per_page' => 1, 'page' => 1 ) ) );
				$late_page = $read_service->get_facets( array_merge( $params, array( 'per_page' => 100, 'page' => 99 ) ) );
				$check( is_array( $first_page ) && is_array( $late_page ) && $canonicalize( $first_page ) === $canonicalize( $late_page ), "{$actor_name}/{$case_name} facet counts changed with pagination." );
				foreach ( array( 'type', 'content_category', 'language' ) as $family ) {
					$seen_values = array();
					foreach ( (array) $facets[ $family ] as $choice ) {
						$value = (string) ( $choice['value'] ?? '' );
						$count = (int) ( $choice['count'] ?? 0 );
						$check( '' !== $value && $count > 0 && ! in_array( $value, $seen_values, true ), "{$actor_name}/{$case_name}/{$family} contains an invalid or duplicate choice." );
						$seen_values[] = $value;
						$selected_params = $params;
						if ( 'type' === $family ) {
							$selected_params['type'] = $value;
						} elseif ( 'content_category' === $family ) {
							$selected_params['content_category'] = $value;
						} else {
							unset( $selected_params['language'] );
							$selected_params['available_in'] = $value;
						}
						$selected_params['per_page'] = 100;
						$selected_params['page'] = 1;
						$selected_params['count_total'] = true;
						$list = $read_service->get_items( $selected_params );
						$check( is_array( $list ) && $count === (int) ( $list['total'] ?? -1 ), "{$actor_name}/{$case_name}/{$family}/{$value} disagrees with the canonical list total." );
						if ( 'language' === $family ) {
							$check( free_library_normalize_language_code( $value, 'und' ) === $value, "{$actor_name}/{$case_name} exposed a non-normalized language choice." );
						}
					}
				}
			}
		}

		wp_set_current_user( $users['admin'] );
		$baseline = $read_service->get_facets( array( 'include' => $include ) );
		$expected_baseline = array(
			'type' => array(
				array( 'value' => $book_slug, 'count' => 3 ),
				array( 'value' => $video_slug, 'count' => 2 ),
			),
			'content_category' => array(
				array( 'value' => $history_slug, 'count' => 2 ),
				array( 'value' => $science_slug, 'count' => 3 ),
			),
			'language' => array(
				array( 'value' => 'de', 'count' => 3 ),
				array( 'value' => 'en', 'count' => 4 ),
			),
		);
		$check( is_array( $baseline ) && $canonicalize( $baseline ) === $expected_baseline, 'Independent admin facet counts did not match the isolated fixture: ' . wp_json_encode( array( 'actual' => is_array( $baseline ) ? $canonicalize( $baseline ) : null, 'expected' => $expected_baseline ) ) );
		$baseline_languages = array_map( static fn( array $choice ): string => (string) $choice['value'], is_array( $baseline ) ? ( $baseline['language'] ?? array() ) : array() );
		$check( ! in_array( 'pl', $baseline_languages, true ), 'Catalogue text translation alone became resource-language availability.' );
		$check( ! in_array( 'english', $baseline_languages, true ), 'Unsupported stored language alias became a zero-result facet choice.' );
		return array( 'assertions' => $assertions );
	} finally {
		wp_set_current_user( $previous_user );
		foreach ( $option_state as $option_name => $state ) {
			if ( $state['exists'] ) {
				update_option( $option_name, $state['value'] );
			} else {
				delete_option( $option_name );
			}
		}
	}
}

function editorial_rehearsal_child_main(): array {
	$mode = (string) getenv( 'EDITORIAL_REHEARSAL_CHILD_MODE' );
	$index = (int) getenv( 'EDITORIAL_REHEARSAL_CHILD_INDEX' );
	$barrier = (string) getenv( 'EDITORIAL_REHEARSAL_BARRIER' );
	editorial_rehearsal_assert( in_array( $mode, array( 'revision_race', 'author_ensure', 'highlight_add_race', 'highlight_settings_remove' ), true ), 'Unknown rehearsal child mode.' );
	editorial_rehearsal_assert( 1 === preg_match( '/\A\/tmp\/free-library-editorial-[a-f0-9]+\z/', $barrier ), 'Invalid rehearsal child barrier.' );
	$users = editorial_rehearsal_bootstrap();
	if ( in_array( $mode, array( 'highlight_add_race', 'highlight_settings_remove' ), true ) ) {
		$primed_state = Free_Library_Highlight_Service::read_state();
		editorial_rehearsal_assert( is_array( $primed_state ), 'Highlight child could not prime the request option cache.' );
	}
	editorial_rehearsal_assert( false !== file_put_contents( $barrier . '/ready-' . $index, '1', LOCK_EX ), 'Rehearsal child could not publish readiness.' );
	$deadline = microtime( true ) + 30.0;
	while ( ! file_exists( $barrier . '/go' ) && microtime( true ) < $deadline ) usleep( 10000 );
	editorial_rehearsal_assert( file_exists( $barrier . '/go' ), 'Rehearsal child did not receive the release barrier.' );
	if ( 'revision_race' === $mode ) {
		$item_id = (int) getenv( 'EDITORIAL_REHEARSAL_RACE_ITEM_ID' );
		$actor_id = (int) getenv( 'EDITORIAL_REHEARSAL_RACE_ACTOR_ID' );
		editorial_rehearsal_assert( $item_id > 0 && $actor_id > 0, 'Revision race child inputs are incomplete.' );
		$result = ( new Free_Library_Item_Command_Service() )->patch_item( $item_id, array( 'expected_revision' => 1, 'title' => 'Race edit ' . $index ), $actor_id );
		return is_wp_error( $result ) ? editorial_rehearsal_error( $result ) : $result;
	}
	if ( 'highlight_add_race' === $mode ) {
		$item_id = (int) getenv( 'EDITORIAL_REHEARSAL_HIGHLIGHT_ITEM_' . $index );
		editorial_rehearsal_assert( $item_id > 0, 'Highlight add race child item is incomplete.' );
		$highlight = Free_Library_Highlight_Service::set_item_highlighted( $item_id, array( 'highlighted' => true ), $users['admin'] );
		return is_wp_error( $highlight ) ? editorial_rehearsal_error( $highlight ) : $highlight;
	}
	if ( 'highlight_settings_remove' === $mode ) {
		$remove_id = (int) getenv( 'EDITORIAL_REHEARSAL_HIGHLIGHT_REMOVE_ITEM_ID' );
		editorial_rehearsal_assert( $remove_id > 0, 'Highlight settings/remove child item is incomplete.' );
		if ( 0 === $index ) {
			$settings = Free_Library_Highlight_Service::update_settings( array( 'mode' => 'cards' ), $users['admin'] );
			return is_wp_error( $settings ) ? editorial_rehearsal_error( $settings ) : $settings;
		}
		$highlight = Free_Library_Highlight_Service::set_item_highlighted( $remove_id, array( 'highlighted' => false ), $users['admin'] );
		return is_wp_error( $highlight ) ? editorial_rehearsal_error( $highlight ) : $highlight;
	}
	$user_id = (int) getenv( 'EDITORIAL_REHEARSAL_AUTHOR_USER_ID' );
	editorial_rehearsal_assert( $user_id > 0, 'Author ensure child input is incomplete.' );
	$result = ( new Free_Library_Network_Author_Service() )->ensure( $user_id );
	return is_wp_error( $result ) ? editorial_rehearsal_error( $result ) : $result;
}

/** Retained canonical snapshots must survive destructive author operations. */
function editorial_rehearsal_toc_author_guard( array $users ): array {
	global $wpdb;
	$previous_user = get_current_user_id();
	wp_set_current_user( $users['admin'] );
	$authors = editorial_rehearsal_table( 'authors' );
	$versions = editorial_rehearsal_table( 'item_versions' );
	$tocs = editorial_rehearsal_table( 'version_tocs' );
	$index = editorial_rehearsal_table( 'version_toc_authors' );
	$suffix = bin2hex( random_bytes( 4 ) );
	$primary = editorial_rehearsal_author( 'TOC retained primary', 'toc-primary-' . $suffix, 'custom' );
	$draft_author = editorial_rehearsal_author( 'TOC retained draft', 'toc-draft-' . $suffix, 'custom' );
	$published_author = editorial_rehearsal_author( 'TOC retained publication', 'toc-publication-' . $suffix, 'custom' );
	$free_author = editorial_rehearsal_author( 'TOC unreferenced', 'toc-unreferenced-' . $suffix, 'custom' );
	$item = editorial_rehearsal_item( 'toc-guard-' . $suffix, $users['admin'] );
	editorial_rehearsal_assert( 1 === (int) $wpdb->insert( $versions, array(
		'item_id' => $item, 'file_type' => 'pdf', 'source_type' => 'local_file', 'source_value' => 'toc-guard.pdf',
		'is_encrypted' => 0, 'original_filename' => 'toc-guard.pdf', 'language_code' => 'en',
		'variant_label' => '', 'version_role' => 'main', 'is_primary' => 1, 'timeline_group' => 'original',
		'source_version_id' => null, 'source_metadata' => '{}', 'readiness_status' => 'ready',
		'playback_compatible' => 1, 'provider_managed' => 0,
	) ), 'TOC guard version seed failed.' );
	$version = (int) $wpdb->insert_id;
	$entries = static fn( int $author ): array => array( array(
		'id' => 'toc_0123456789abcdef01234567', 'label' => 'Part', 'contributors' => array(),
		'target' => array( 'type' => 'pdf', 'page' => 1 ), 'children' => array( array(
			'id' => 'toc_abcdef0123456789abcdef01', 'label' => 'Chapter',
			'contributors' => array( array( 'name' => 'Canonical contributor', 'role' => 'author', 'author_id' => $author ) ),
			'target' => array( 'type' => 'pdf', 'page' => 2 ), 'children' => array(),
		) ),
	) );
	$service = new Free_Library_Version_TOC_Service();
	$state = editorial_rehearsal_require_success( $service->replace_draft( $version, 0, 'manual', $entries( $published_author ), array(), $users['admin'] ), 'TOC publication draft seed' );
	$published = editorial_rehearsal_require_success( $service->publish( $version, (int) $state['content_revision'], $users['admin'] ), 'TOC publication seed' );
	editorial_rehearsal_require_success( $service->replace_draft( $version, (int) $published['content_revision'], 'manual', $entries( $draft_author ), array(), $users['admin'] ), 'Distinct TOC draft seed' );
	editorial_rehearsal_assert( false !== $wpdb->delete( $index, array( 'version_id' => $version ), array( '%d' ) ), 'TOC index omission seed failed.' );
	$before = $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE version_id = %d', $tocs, $version ), ARRAY_A );
	editorial_rehearsal_assert( is_array( $before ) && '' === $wpdb->last_error, 'TOC canonical preimage failed.' );
	$controller = new Free_Library_REST_Authors_Controller();
	$merge = static function ( array $source_ids ) use ( $controller, $primary ) {
		$request = new WP_REST_Request( 'POST' );
		$request->set_param( 'primary_id', $primary );
		$request->set_param( 'merge_ids', $source_ids );
		return $controller->merge_authors( $request );
	};
	$delete = static function ( int $author ) use ( $controller, $wpdb, $authors ) {
		$request = new WP_REST_Request( 'DELETE' );
		$request->set_url_params( array( 'slug' => $wpdb->get_var( $wpdb->prepare( 'SELECT slug FROM %i WHERE id = %d', $authors, $author ) ) ) );
		return $controller->delete_author( $request );
	};
	$cases = 0;
	try {
		foreach ( array( $draft_author, $published_author ) as $author ) {
			editorial_rehearsal_assert( array( 'error_code' => 'author_merge_toc_references', 'status' => 409 ) === editorial_rehearsal_error( $merge( array( $author ) ) ), 'Unindexed nested TOC credit allowed merge.' );
			editorial_rehearsal_assert( array( 'error_code' => 'rest_author_has_items', 'status' => 400 ) === editorial_rehearsal_error( $delete( $author ) ), 'Unindexed nested TOC credit allowed deletion.' );
			$cases += 2;
		}
		editorial_rehearsal_assert( 409 === editorial_rehearsal_error( $merge( array( $free_author, $published_author ) ) )['status'], 'Complete merge set failed to retain its referenced member.' );
		$cases++;
		editorial_rehearsal_assert( 1 === (int) $wpdb->update( $versions, array( 'source_value' => 'toc-guard-stale.pdf' ), array( 'id' => $version ) ), 'TOC stale source seed failed.' );
		editorial_rehearsal_assert( null === $service->read_published_entries( $version ), 'Stale TOC remained public.' );
		editorial_rehearsal_assert( 409 === editorial_rehearsal_error( $merge( array( $published_author ) ) )['status'], 'Stale retained publication allowed merge.' );
		$cases++;
		foreach ( array( 'malformed' => '{', 'wrong_hash' => $before['draft_json'], 'noncanonical' => " " . $before['draft_json'] ) as $fault => $json ) {
			$hash = 'wrong_hash' === $fault ? str_repeat( '0', 64 ) : hash( 'sha256', $json );
			editorial_rehearsal_assert( 1 === (int) $wpdb->update( $tocs, array( 'draft_json' => $json, 'draft_content_hash' => $hash ), array( 'version_id' => $version ) ), 'TOC corrupt snapshot seed failed.' );
			editorial_rehearsal_assert( 500 === editorial_rehearsal_error( $merge( array( $free_author ) ) )['status'] && 500 === editorial_rehearsal_error( $delete( $free_author ) )['status'], 'Unverifiable retained snapshot allowed destructive work.' );
			$cases += 2;
		}
		$wpdb->update( $tocs, array( 'draft_json' => $before['draft_json'], 'draft_content_hash' => $before['draft_content_hash'] ), array( 'version_id' => $version ) );
		editorial_rehearsal_assert( 1 === (int) $wpdb->insert( $tocs, array_merge( $before, array( 'version_id' => 0 ) ) ), 'TOC zero-identity corruption seed failed.' );
		try {
			editorial_rehearsal_assert( 500 === editorial_rehearsal_error( $merge( array( $free_author ) ) )['status'] && 500 === editorial_rehearsal_error( $delete( $free_author ) )['status'], 'A retained zero-identity snapshot was omitted from negative proof.' );
			$cases += 2;
		} finally {
			editorial_rehearsal_assert( 1 === (int) $wpdb->delete( $tocs, array( 'version_id' => 0 ), array( '%d' ) ), 'TOC corrupt-identity cleanup failed.' );
		}
		$hidden_index = $index . '_guard_hidden';
		editorial_rehearsal_assert( false !== $wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $index, $hidden_index ) ), 'TOC index absence seed failed.' );
		try {
			editorial_rehearsal_assert( 500 === editorial_rehearsal_error( $merge( array( $free_author ) ) )['status'] && 500 === editorial_rehearsal_error( $delete( $free_author ) )['status'], 'Absent TOC index became proof of no references.' );
			$cases += 2;
		} finally {
			editorial_rehearsal_assert( false !== $wpdb->query( $wpdb->prepare( 'RENAME TABLE %i TO %i', $hidden_index, $index ) ), 'TOC index restore failed.' );
		}
		editorial_rehearsal_assert( false !== $wpdb->query( 'START TRANSACTION' ), 'TOC caller transaction seed failed.' );
		editorial_rehearsal_assert( 500 === editorial_rehearsal_error( $merge( array( $free_author ) ) )['status'] && 500 === editorial_rehearsal_error( $delete( $free_author ) )['status'], 'Destructive author operation accepted caller transaction.' );
		editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $wpdb ), 'Destructive author refusal ended caller transaction.' );
		editorial_rehearsal_assert( false !== $wpdb->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ), 'TOC caller transaction cleanup failed.' );
		$cases += 2;
		editorial_rehearsal_assert( $before === $wpdb->get_row( $wpdb->prepare( 'SELECT * FROM %i WHERE version_id = %d', $tocs, $version ), ARRAY_A ), 'Author refusals changed canonical TOC bytes or metadata.' );
		foreach ( array( $draft_author, $published_author, $free_author ) as $author ) editorial_rehearsal_assert( 1 === editorial_rehearsal_count( $wpdb->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $authors, $author ) ), 'A refused author mutation lost its canonical author.' );
		$previous_completion = $wpdb->get_var( 'SELECT @@session.completion_type' );
		editorial_rehearsal_assert( false !== $wpdb->query( 'SET SESSION completion_type = 1' ), 'Chained completion fixture setup failed.' );
		try {
			editorial_rehearsal_assert( $merge( array( $free_author ) ) instanceof WP_REST_Response, 'Unreferenced author merge failed.' );
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Owned merge left a chained transaction.' );
			$delete_author = editorial_rehearsal_author( 'TOC deletable', 'toc-deletable-' . $suffix, 'custom' );
			editorial_rehearsal_assert( $delete( $delete_author ) instanceof WP_REST_Response, 'Unreferenced author deletion failed.' );
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $wpdb ), 'Owned deletion left a chained transaction.' );
			$cases += 2;
		} finally {
			$wpdb->query( $wpdb->prepare( 'SET SESSION completion_type = %d', (int) $previous_completion ) );
		}
	} finally {
		wp_set_current_user( $previous_user );
	}
	return array( 'cases' => $cases, 'retained_draft_and_published' => true, 'caller_transaction_preserved' => true, 'canonical_bytes_unchanged_on_refusal' => true );
}

/** Prove the primary full-form persistence boundary with actual wpdb validation. */
function editorial_rehearsal_primary_persistence( array $users ): array {
	global $wpdb;
	$items = editorial_rehearsal_table( 'items' );
	$writer = new Free_Library_Item_Write_Service();
	$previous_user = get_current_user_id();
	$previous_errors = $wpdb->suppress_errors( true );
	wp_set_current_user( $users['admin'] );
	try {
		$seed = editorial_rehearsal_item( 'primary-persistence-' . bin2hex( random_bytes( 4 ) ), $users['admin'] );
		$before = editorial_rehearsal_row( $items, $seed );
		$relations_before = editorial_rehearsal_relations( $seed );
		$count_before = editorial_rehearsal_count( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $items ) );
		$cache_before = get_option( 'free_library_public_cache_version', null );
		// TEXT rejects this value in process_fields(), before an INSERT query.
		// Native wpdb clears insert_id first; retained IDs are a fault-injection
		// case in the pure PHP fixture, not native WordPress behavior.
		// Punctuation keeps the full-form slug short, isolating the title failure.
		$title = str_repeat( '!', 70000 );
		$wpdb->insert_id = $seed;
		$queries_before = $wpdb->num_queries;
		$raw = $wpdb->insert( $items, array( 'title' => $title, 'slug' => 'raw-primary-validation' ) );
		editorial_rehearsal_assert( false === $raw && '' !== $wpdb->last_error, 'Actual wpdb did not reject the oversized TEXT value.' );
		editorial_rehearsal_assert( $queries_before === $wpdb->num_queries && 0 === $wpdb->insert_id, 'Native early wpdb validation did not clear the prior insert ID.' );
		$failed = $writer->create_item( array( 'title' => $title, 'visibility' => 'private', 'status' => 'draft' ) );
		editorial_rehearsal_assert( array( 'error_code' => 'item_save_failed', 'status' => 500 ) === editorial_rehearsal_error( $failed ), 'Native failed create did not return the explicit primary persistence error.' );
		// Failure containment may write the cache option after the item INSERT.
		// Its later native insert ID is not an item identity or recovery receipt.
		editorial_rehearsal_assert(
			array(
				'status'           => 500,
				'recovery_item_id' => null,
				'save_state'       => 'partial_or_unverified',
				'failed_step'      => 'save',
			) === $failed->get_error_data(),
			'Failed create inferred an identity or changed its finite recovery result.'
		);
		editorial_rehearsal_assert( $count_before === editorial_rehearsal_count( $wpdb->prepare( 'SELECT COUNT(*) FROM %i', $items ) ), 'Failed create added an item.' );
		editorial_rehearsal_assert( $before === editorial_rehearsal_row( $items, $seed ) && $relations_before === editorial_rehearsal_relations( $seed ), 'Failed create changed the previously inserted item.' );
		$cache_after = get_option( 'free_library_public_cache_version', null );
		editorial_rehearsal_assert(
			is_string( $cache_after ) && '' !== $cache_after && $cache_before !== $cache_after
			&& wp_cache_get( 'last_changed', free_library_public_cache_group() ) === $cache_after,
			'Unacknowledged primary create did not invalidate the public cache.'
		);
		$success_title = 'Primary persistence ' . bin2hex( random_bytes( 4 ) );
		$created = $writer->create_item( array( 'title' => $success_title, 'visibility' => 'private', 'status' => 'draft' ) );
		editorial_rehearsal_assert( is_int( $created ) && $created > 0 && $created !== $seed, 'Successful create did not return its fresh ID.' );
		$created_row = editorial_rehearsal_row( $items, $created );
		editorial_rehearsal_assert( $success_title === $created_row['title'] && $users['admin'] === (int) $created_row['author_id'], 'Successful create did not retain its title and WordPress owner.' );
		$second = $writer->create_item( array( 'title' => $success_title, 'visibility' => 'private', 'status' => 'draft' ) );
		editorial_rehearsal_assert( is_int( $second ) && $second > 0 && $second !== $created, 'Slug collision prevented a valid second create.' );
		editorial_rehearsal_assert( $created_row['slug'] . '-2' === editorial_rehearsal_row( $items, $second )['slug'], 'Existing slug suffix behavior changed.' );
		$updated = $writer->update_item( $created, array( 'title' => 'Primary persisted update', 'visibility' => 'private', 'status' => 'draft', 'expected_revision' => 1 ) );
		editorial_rehearsal_assert( $created === $updated && 2 === (int) editorial_rehearsal_row( $items, $created )['content_revision'], 'Successful revisioned update did not persist.' );
		$stale = $writer->update_item( $created, array( 'title' => 'Stale primary update', 'expected_revision' => 1 ) );
		editorial_rehearsal_assert( 'item_revision_conflict' === editorial_rehearsal_error( $stale )['error_code'] && 409 === editorial_rehearsal_error( $stale )['status'], 'Primary repair changed stale revision refusal.' );
		return array(
			'cases'                                    => 5,
			'actual_wpdb_early_validation'             => true,
			'native_driver_clears_insert_id'           => true,
			'failed_create_has_no_guessed_identity'    => true,
			'failure_cache_invalidated'                => true,
			'existing_item_unchanged_on_failed_create' => true,
		);
	} finally {
		$wpdb->suppress_errors( $previous_errors );
		wp_set_current_user( $previous_user );
	}
}

/** Dispatch real REST requests to prove item IDs cannot grant catalogue access. */
function editorial_rehearsal_catalogue_write_permissions( array $users ): array {
	$previous_user = get_current_user_id();
	$owned = editorial_rehearsal_item( 'catalogue-permission-' . bin2hex( random_bytes( 4 ) ), $users['owner'] );
	$controller = new Free_Library_REST_Items_Controller();
	$namespace = Free_Library_REST_API::instance()->get_namespace();
	$server = rest_get_server();
	$routes = $server->get_routes();
	$paths         = array( '/items/bulk-update', '/items/reorder', '/items/settings/quick-filters', '/quick-filters' );
	$cases = 0;
	try {
		wp_set_current_user( $users['owner'] );
		$single = new WP_REST_Request( 'PUT', '/' . $namespace . '/items/' . $owned );
		$single->set_url_params( array( 'id' => $owned ) );
		editorial_rehearsal_assert( true === $controller->write_item_permissions_check( $single ), 'Fixture owner could not edit their own private item.' );
		foreach ( $paths as $path ) {
			$route = '/' . $namespace . $path;
			editorial_rehearsal_assert( isset( $routes[ $route ] ), 'Catalogue permission fixture route is not registered.' );
			foreach ( array( array(), array( 'id' => $owned ) ) as $params ) {
				$request = new WP_REST_Request( 'POST', $route );
				$request->set_query_params( $params );
				$response = $server->dispatch( $request );
				editorial_rehearsal_assert( 403 === $response->get_status(), 'Editable item ID bypassed a catalogue-wide REST permission.' );
				$cases++;
			}
			wp_set_current_user( $users['admin'] );
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_query_params( array( 'id' => $owned ) );
			// Empty payloads reach input validation or the finite retired-route response.
			$expected_status = in_array( $path, array( '/items/bulk-update', '/items/settings/quick-filters' ), true ) ? 410 : 400;
			editorial_rehearsal_assert( $expected_status === $server->dispatch( $request )->get_status(), 'Approved administrator lost catalogue write access.' );
			$cases++;
			wp_set_current_user( $users['owner'] );
		}
		return array( 'cases' => $cases, 'actual_rest_dispatch' => true, 'item_owner_denied' => true, 'administrator_retained' => true );
	} finally {
		wp_set_current_user( $previous_user );
	}
}

/** Prove retired payloads cannot mutate any catalogue row or relation family. */
function editorial_rehearsal_bulk_retirement( array $users ): array {
	global $wpdb;
	$previous_user = get_current_user_id();
	wp_set_current_user( $users['admin'] );
	try {
		editorial_rehearsal_item( 'retired-bulk-' . bin2hex( random_bytes( 4 ) ), $users['admin'] );
		$tables = array(
			'items' => 'id',
			'term_relationships' => 'item_id, term_id',
			'item_author_relationships' => 'id',
			'collection_relationships' => 'collection_id, item_id',
		);
		$snapshot = static function () use ( $wpdb, $tables ): array {
			$state = array();
			foreach ( $tables as $logical => $order ) {
				$table = editorial_rehearsal_table( $logical );
				$rows = $wpdb->get_results( $wpdb->prepare( "SELECT * FROM %i ORDER BY $order", $table ), ARRAY_A );
				editorial_rehearsal_assert( is_array( $rows ) && '' === $wpdb->last_error, 'Retired workflow snapshot failed.' );
				$state[ $logical ] = $rows;
			}
			return $state;
		};
		$before = $snapshot();
		$cache_before = get_option( 'free_library_public_cache_version', null );
		$server = rest_get_server();
		$route = '/' . Free_Library_REST_API::instance()->get_namespace() . '/items/bulk-update';
		$bodies = array( '', "-----TITLE-----\nLegacy title----\n-----Categories-----\nFixture----\n-----TAGS-----obsolete----\n", '{"text":"obsolete"}', str_repeat( 'x', 100000 ) );
		foreach ( $bodies as $body ) {
			$request = new WP_REST_Request( 'POST', $route );
			$request->set_body( $body );
			$request->set_query_params( array( 'id' => 1 ) );
			$response = $server->dispatch( $request );
			$data = $response->get_data();
			editorial_rehearsal_assert( 410 === $response->get_status() && 'item_bulk_workflow_retired' === ( $data['code'] ?? '' ), 'Retired REST body did not return its finite response.' );
			editorial_rehearsal_assert( $before === $snapshot() && $cache_before === get_option( 'free_library_public_cache_version', null ), 'Retired REST body changed catalogue state or cache version.' );
		}
		editorial_rehearsal_assert( ! method_exists( Free_Library_Item_Write_Service::class, 'bulk_update_items' ), 'Retired parser remains directly callable.' );
		return array( 'cases' => count( $bodies ), 'all_catalogue_rows_and_relations_unchanged' => true, 'cache_version_unchanged' => true, 'writer_removed' => true );
	} finally {
		wp_set_current_user( $previous_user );
	}
}

/** Prove the owned discovery group and directed edge form one finite family. */
function editorial_rehearsal_translation_group( array $users ): array {
	global $wpdb;
	if ( ! class_exists( 'Editorial_Translation_Group_Faulty_WPDB', false ) ) {
		class Editorial_Translation_Group_Faulty_WPDB extends wpdb {
			public string $items_table = '';
			public string $edges_table = '';
			public string $fault = '';
			public function query( $query ) {
				$sql = (string) $query;
				if ( ( 'group' === $this->fault && 1 === preg_match( '/^UPDATE\b/i', ltrim( $sql ) ) && false !== strpos( $sql, $this->items_table ) && false !== strpos( $sql, 'translation_group_id' ) )
					|| ( 'edge' === $this->fault && 1 === preg_match( '/^INSERT\b/i', ltrim( $sql ) ) && false !== strpos( $sql, $this->edges_table ) ) ) {
					$this->last_error = 'fixture private translation fault';
					return false;
				}
				return parent::query( $query );
			}
		}
	}
	$original = $wpdb;
	$previous_user = get_current_user_id();
	$items = editorial_rehearsal_table( 'items' );
	$edges = editorial_rehearsal_table( 'item_relations' );
	$writer = new Free_Library_Item_Write_Service();
	$method = new ReflectionMethod( $writer, 'handle_translation_group' );
	$snapshot = static function ( wpdb $connection, int $id, bool $current = false ) use ( $items, $edges ): array {
		$lock = $current ? ' FOR UPDATE' : '';
		$item = $connection->get_row( $connection->prepare( 'SELECT * FROM %i WHERE id = %d' . $lock, $items, $id ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $item ) && '' === $connection->last_error, 'Translation item snapshot failed.' );
		$relations = $connection->get_results( $connection->prepare( 'SELECT * FROM %i WHERE parent_item_id = %d ORDER BY id' . $lock, $edges, $id ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $relations ) && '' === $connection->last_error, 'Translation edge snapshot failed.' );
		return array( 'item' => $item, 'relations' => $relations );
	};
	$cases = 0;
	try {
		foreach ( array( 'grouped', 'ungrouped', 'preserved_group', 'unowned_source', 'nullable_source', 'group_failure', 'edge_failure', 'joined_failure', 'joined_success', 'full_form_failure', 'revoked_source' ) as $case ) {
			wp_set_current_user( $users['owner'] );
			$suffix = bin2hex( random_bytes( 4 ) );
			$source = editorial_rehearsal_item( 'translation-source-' . $suffix, 'unowned_source' === $case ? 0 : $users['admin'], 'publish', 'public' );
			$owned = editorial_rehearsal_item( 'translation-owned-' . $suffix, $users['owner'] );
			$source_group = in_array( $case, array( 'ungrouped', 'preserved_group' ), true ) ? null : wp_generate_uuid4();
			$owned_group = 'ungrouped' === $case ? null : wp_generate_uuid4();
			editorial_rehearsal_assert( false !== $original->update( $items, array( 'translation_group_id' => $source_group ), array( 'id' => $source ) ), 'Translation source group seed failed.' );
			editorial_rehearsal_assert( false !== $original->update( $items, array( 'translation_group_id' => $owned_group ), array( 'id' => $owned ) ), 'Translation owned group seed failed.' );
			editorial_rehearsal_assert( 1 === $original->insert( $edges, array( 'parent_item_id' => $owned, 'child_item_id' => $source, 'relation_type' => 'nullable_source' === $case ? 'edition_of' : 'reference', 'menu_order' => 'nullable_source' === $case ? null : 0 ) ), 'Retained untyped edge seed failed.' );
			if ( 'nullable_source' === $case ) editorial_rehearsal_assert( 1 === $original->update( $items, array( 'visibility' => null, 'extra_data' => null ), array( 'id' => $source ) ), 'Nullable source seed failed.' );
			$before = $snapshot( $original, $owned );
			$source_before = $snapshot( $original, $source );
			editorial_rehearsal_assert( ! free_library_user_can_edit_item( (object) $source_before['item'] ), 'Ordinary translation owner unexpectedly edits the source.' );
			editorial_rehearsal_assert( true === ( Free_Library_Policy_Service::decide_item_metadata_view( (object) $source_before['item'] )['allowed'] ?? false ), 'Public source metadata is unreadable.' );
			if ( 'revoked_source' === $case ) {
				editorial_rehearsal_assert( true === $writer->validate_item_payload( array( 'title' => 'Source prevalidation', 'translation_of' => $source ), $owned ), 'Translation source prevalidation failed.' );
				editorial_rehearsal_assert( 1 === $original->update( $items, array( 'visibility' => 'private' ), array( 'id' => $source ) ), 'Source revocation seed failed.' );
				$source_before = $snapshot( $original, $source );
			}
			$connection = new Editorial_Translation_Group_Faulty_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$connection->set_prefix( $original->prefix );
			$connection->suppress_errors( true );
			$connection->items_table = $items;
			$connection->edges_table = $edges;
			$connection->fault = 'group_failure' === $case ? 'group' : ( in_array( $case, array( 'edge_failure', 'joined_failure', 'full_form_failure' ), true ) ? 'edge' : '' );
			$GLOBALS['wpdb'] = $connection;
			$joined = in_array( $case, array( 'joined_failure', 'joined_success' ), true );
			try {
				if ( $joined ) {
					editorial_rehearsal_assert( false !== $connection->query( 'START TRANSACTION' ), 'Translation caller transaction seed failed.' );
					editorial_rehearsal_assert( 1 === $connection->update( $items, array( 'publisher' => 'Caller prior work' ), array( 'id' => $owned ) ), 'Translation caller prior work seed failed.' );
				}
				$cache_before = get_option( 'free_library_public_cache_version', null );
				$result = 'full_form_failure' === $case
					? $writer->update_item( $owned, array( 'title' => 'Earlier translation metadata', 'visibility' => 'private', 'expected_revision' => 1, 'translation_of' => $source ) )
					: $method->invoke( $writer, $owned, $source );
				$failure = in_array( $case, array( 'group_failure', 'edge_failure', 'joined_failure', 'full_form_failure', 'revoked_source' ), true );
				editorial_rehearsal_assert( $failure ? is_wp_error( $result ) : true === $result, 'Translation family returned the wrong success/failure outcome.' );
				$after = $snapshot( $connection, $owned );
				if ( $failure ) {
					editorial_rehearsal_assert( $before['item']['translation_group_id'] === $after['item']['translation_group_id'] && $before['relations'] === $after['relations'], 'Translation failure lost the prior group or relations.' );
					editorial_rehearsal_assert( false === strpos( $result->get_error_message(), 'fixture private' ), 'Translation failure exposed SQL: ' . $case );
					if ( 'full_form_failure' === $case ) {
						$cache_after = get_option( 'free_library_public_cache_version', null );
						editorial_rehearsal_assert(
							is_string( $cache_after ) && '' !== $cache_after && $cache_before !== $cache_after
							&& wp_cache_get( 'last_changed', free_library_public_cache_group() ) === $cache_after,
							'Partial full-form translation failure did not invalidate the public cache.'
						);
						$error_data = $result->get_error_data();
						editorial_rehearsal_assert(
							is_array( $error_data ) && ( $error_data['recovery_item_id'] ?? null ) === $owned
							&& 'partial_or_unverified' === ( $error_data['save_state'] ?? null )
							&& 'save' === ( $error_data['failed_step'] ?? null )
							&& ! array_key_exists( 'cache_invalidation', $error_data ),
							'Partial full-form translation failure lost its exact recovery identity or verified cache effect.'
						);
					} else {
						editorial_rehearsal_assert( get_option( 'free_library_public_cache_version', null ) === $cache_before, 'Finite translation-family failure invalidated the public cache: ' . $case );
					}
					if ( 'revoked_source' === $case ) editorial_rehearsal_assert( 403 === editorial_rehearsal_error( $result )['status'], 'Revoked source was not refused at the operation boundary.' );
					if ( 'full_form_failure' === $case ) editorial_rehearsal_assert( 'Earlier translation metadata' === $after['item']['title'], 'Full-form boundary evidence unexpectedly became whole-form rollback.' );
				} else {
					$expected_group = null !== $source_group ? $source_group : $owned_group;
					editorial_rehearsal_assert( is_string( $after['item']['translation_group_id'] ) && '' !== $after['item']['translation_group_id'] && ( null === $expected_group || $expected_group === $after['item']['translation_group_id'] ), 'Translation group was not copied/preserved/minted.' );
					editorial_rehearsal_assert( 2 === count( $after['relations'] ) && $before['relations'][0] === $after['relations'][0] && 'translation_of' === $after['relations'][1]['relation_type'] && $source === (int) $after['relations'][1]['child_item_id'], 'Translation edge was not persisted with prior edges retained.' );
					editorial_rehearsal_assert( $before['item']['content_revision'] === $after['item']['content_revision'], 'Finite translation family unexpectedly bumped item revision.' );
					if ( 'grouped' === $case || 'ungrouped' === $case ) {
						editorial_rehearsal_assert( true === $method->invoke( $writer, $owned, $source ) && $after === $snapshot( $connection, $owned ), 'Repeated translation edit churned group identity or duplicated edges.' );
						$cases++;
					}
				}
				editorial_rehearsal_assert( $source_before === $snapshot( $connection, $source ), 'Translation family mutated the source record.' );
				editorial_rehearsal_assert( $joined === Free_Library_Transaction_State::is_active( $connection ), 'Translation family changed caller transaction ownership.' );
				if ( $joined ) {
					editorial_rehearsal_assert( 'Caller prior work' === $after['item']['publisher'] && $before === $snapshot( $original, $owned ), 'Translation savepoint lost prior work or committed caller transaction.' );
					editorial_rehearsal_assert( false !== $connection->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && $before === $snapshot( $original, $owned ), 'Caller rollback did not restore translation preimage.' );
				}
				$cases++;
			} finally {
				if ( true === Free_Library_Transaction_State::is_active( $connection ) ) $connection->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				$connection->close();
				$GLOBALS['wpdb'] = $original;
			}
		}
		// A prior consistent read must not hide another session's committed edge
		// or cause an old owned discovery group to be restored by the savepoint.
		foreach ( array( 'stale_edge', 'stale_owned_group' ) as $case ) {
			wp_set_current_user( $users['owner'] );
			$suffix = bin2hex( random_bytes( 4 ) );
			$source = editorial_rehearsal_item( 'translation-current-source-' . $suffix, $users['admin'], 'publish', 'public' );
			$owned = editorial_rehearsal_item( 'translation-current-owned-' . $suffix, $users['owner'] );
			$source_group = 'stale_edge' === $case ? wp_generate_uuid4() : null;
			$old_group = wp_generate_uuid4();
			$current_group = wp_generate_uuid4();
			editorial_rehearsal_assert( false !== $original->update( $items, array( 'translation_group_id' => $source_group ), array( 'id' => $source ) ), 'Current-read source seed failed.' );
			editorial_rehearsal_assert( 1 === $original->update( $items, array( 'translation_group_id' => $old_group ), array( 'id' => $owned ) ), 'Current-read owned seed failed.' );
			$source_before = $snapshot( $original, $source );
			$connection = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$connection->set_prefix( $original->prefix );
			$GLOBALS['wpdb'] = $connection;
			try {
				editorial_rehearsal_assert( false !== $connection->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) && false !== $connection->query( 'START TRANSACTION' ), 'Current-read caller transaction seed failed.' );
				$old = $snapshot( $connection, $owned );
				editorial_rehearsal_assert( 1 === $original->update( $items, array( 'translation_group_id' => $current_group ), array( 'id' => $owned ) ), 'Concurrent discovery group seed failed.' );
				$edge_metadata = '{"source_scope":"unknown","scope_note":"retain exact committed metadata"}';
				editorial_rehearsal_assert( 1 === $original->insert( $edges, array( 'parent_item_id' => $owned, 'child_item_id' => $source, 'relation_type' => 'translation_of', 'relation_metadata' => $edge_metadata, 'menu_order' => -2 ) ), 'Concurrent directed edge seed failed.' );
				$committed = $snapshot( $original, $owned );
				editorial_rehearsal_assert( $old === $snapshot( $connection, $owned ), 'Fixture did not establish a stale caller snapshot.' );
				editorial_rehearsal_assert( true === $method->invoke( $writer, $owned, $source ), 'Translation current-state operation failed.' );
				$after = $snapshot( $connection, $owned, true );
				editorial_rehearsal_assert( $committed['relations'] === $after['relations'] && 1 === count( $after['relations'] ), 'Stale caller snapshot duplicated or rewrote the committed directed edge.' );
				editorial_rehearsal_assert( ( null === $source_group ? $current_group : $source_group ) === $after['item']['translation_group_id'], 'Stale caller snapshot restored an obsolete discovery group.' );
				editorial_rehearsal_assert( $source_before === $snapshot( $connection, $source, true ) && true === Free_Library_Transaction_State::is_active( $connection ), 'Current-state operation changed source or transaction ownership.' );
				editorial_rehearsal_assert( $committed === $snapshot( $original, $owned ), 'Current-state operation committed its caller transaction.' );
				editorial_rehearsal_assert( false !== $connection->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && $committed === $snapshot( $original, $owned ), 'Caller rollback lost independently committed translation state.' );
				$cases++;
			} finally {
				if ( true === Free_Library_Transaction_State::is_active( $connection ) ) $connection->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				$connection->close();
				$GLOBALS['wpdb'] = $original;
			}
		}
	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
	}
	return array( 'cases' => $cases, 'group_and_edge_atomic' => true, 'source_unchanged' => true, 'source_edit_not_required' => true, 'caller_transaction_retained' => true, 'stable_repeat' => true, 'stale_snapshot_current_reads' => 2, 'full_form_atomicity' => false );
}

/**
 * Install the controlled activity provider for one isolated native scope.
 *
 * @throws RuntimeException When the controlled provider is configured to throw.
 */
function editorial_rehearsal_install_activity_provider(): void {
	editorial_rehearsal_assert( ! function_exists( 'bp_activity_delete' ) && ! function_exists( 'buddypress' ), 'Activity fixture requires a neutral initial host.' );
	/**
	 * Return the fixture's controlled activity host.
	 *
	 * @return object Synthetic host object.
	 */
	function buddypress() {
		return $GLOBALS['editorial_activity_host'];
	}
	/**
	 * Simulate controlled activity deletion against the fixture table.
	 *
	 * @param array $criteria Activity component and item identifiers.
	 * @return bool|WP_Error|null Provider-style result for the configured case.
	 * @throws RuntimeException When the controlled provider is configured to throw.
	 */
	function bp_activity_delete( $criteria ) {
		global $wpdb;
		$state = &$GLOBALS['editorial_activity_provider'];

		$state['calls'][] = $criteria;
		if ( isset( $state['observe'] ) ) {
			( $state['observe'] )();
			++$state['observed'];
		}
		$mode = ! empty( $state['first_only'] ) && 1 < count( $state['calls'] ) ? 'removed' : $state['mode'];
		if ( 'throw' === $mode ) {
			throw new RuntimeException( 'private activity provider detail' );
		}
		if ( 'wp_error' === $mode ) {
			return new WP_Error( 'private_provider_failure', 'private activity provider detail' );
		}
		if ( 'null' === $mode ) {
			return null;
		}
		if ( 'retained_true' === $mode ) {
			return true;
		}
		if ( 'retained_false' === $mode ) {
			return false;
		}
		// The controlled native fixture intentionally writes only its disposable table.
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required to simulate the real provider's fixture-table mutation.
		$deleted = $wpdb->delete( $state['table'], $criteria, array( '%s', '%d' ) );
		if ( false === $deleted ) {
			return false;
		}
		if ( 'recreated' === $mode ) {
			// The controlled native fixture intentionally writes only its disposable table.
			editorial_rehearsal_assert(
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Required to simulate the real provider's recreated fixture row.
				1 === $wpdb->insert(
					$state['table'],
					array(
						'component' => $criteria['component'],
						'item_id'   => $criteria['item_id'],
						'type'      => 'new_library_item',
						'action'    => 'Recreated private title',
					)
				),
				'Activity hook simulation failed.'
			);
		}
		return 'false_removed' === $mode ? false : true;
	}
	// The rehearsal needs this local wpdb subclass to observe current fixture reads and inject narrow DB faults.
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- This integration harness intentionally combines native fixtures and a scoped wpdb double.
	/**
	 * Observe activity fixture queries and inject narrow proof-read faults.
	 */
	class Editorial_Activity_Cleanup_WPDB extends wpdb {
		/**
		 * Activity table queried by the current fixture.
		 *
		 * @var string
		 */
		public string $activity_table = '';
		/**
		 * Fault mode injected into fixture reads.
		 *
		 * @var string
		 */
		public string $fault = '';
		/**
		 * Number of activity proof reads observed.
		 *
		 * @var int
		 */
		public int $proof_reads = 0;
		/**
		 * Fail the full-form metadata read after primary persistence.
		 *
		 * @var bool
		 */
		public bool $fail_save_metadata = false;
		/**
		 * Fail only the fresh failure-finalization item read.
		 *
		 * @var bool
		 */
		public bool $fail_remaining_state = false;
		/**
		 * Acknowledged create identity captured before the injected read fault.
		 *
		 * @var int
		 */
		public int $saved_item_id = 0;
		/**
		 * Number of injected post-primary metadata faults.
		 *
		 * @var int
		 */
		public int $metadata_faults = 0;
		/**
		 * Number of fresh failure-finalization item reads.
		 *
		 * @var int
		 */
		public int $remaining_state_reads = 0;
		/**
		 * Exact items table admitted for primary-response fault injection.
		 *
		 * @var string
		 */
		public string $items_table = '';
		/**
		 * Selected primary response loss after a real write, or no applied write.
		 *
		 * @var string
		 */
		public string $primary_fault = '';
		/**
		 * Number of primary responses faulted by this fixture.
		 *
		 * @var int
		 */
		public int $primary_injections = 0;
		/**
		 * Insert identity visible when the writer invokes the real native insert.
		 *
		 * @var int
		 */
		public int $insert_id_before = -1;

		/**
		 * Apply a real primary update before losing its response when selected.
		 *
		 * @param string            $table Exact table being updated.
		 * @param array             $data Native update fields.
		 * @param array             $where Native update predicate.
		 * @param array|string|null $format Native field formats.
		 * @param array|string|null $where_format Native predicate formats.
		 * @return int|false Parent result or selected false acknowledgment.
		 * @throws RuntimeException Selected response loss after an applied write.
		 */
		public function update( $table, $data, $where, $format = null, $where_format = null ) {
			if ( '' === $this->primary_fault || $table !== $this->items_table || ! isset( $data['title'], $data['content_revision'] ) ) {
				return parent::update( $table, $data, $where, $format, $where_format );
			}
			++$this->primary_injections;
			if ( 'false_unapplied' === $this->primary_fault ) {
				$this->last_error = '';
				return false;
			}
			editorial_rehearsal_assert( 1 === parent::update( $table, $data, $where, $format, $where_format ), 'Native response-loss update did not apply.' );
			if ( 'throw_applied' === $this->primary_fault ) {
				throw new RuntimeException( 'private primary response detail' );
			}
			return false;
		}

		/**
		 * Apply a real create before losing its response, retaining fixture-only proof.
		 *
		 * @param string            $table Exact table being inserted into.
		 * @param array             $data Native create fields.
		 * @param array|string|null $format Native field formats.
		 * @return int|false Parent result or selected false acknowledgment.
		 * @throws RuntimeException Selected response loss after an applied write.
		 */
		public function insert( $table, $data, $format = null ) {
			if ( '' === $this->primary_fault || $table !== $this->items_table ) {
				return parent::insert( $table, $data, $format );
			}
			++$this->primary_injections;
			$this->insert_id_before = (int) $this->insert_id;
			editorial_rehearsal_assert( 1 === parent::insert( $table, $data, $format ), 'Native response-loss create did not apply.' );
			$this->saved_item_id = (int) $this->insert_id;
			if ( 'throw_applied' === $this->primary_fault ) {
				throw new RuntimeException( 'private primary response detail' );
			}
			return false;
		}
		/**
		 * Execute a fixture query, applying configured proof-read faults.
		 *
		 * @param string $query SQL query issued by the fixture.
		 * @return int|bool Query result from this fixture or its parent database driver.
		 */
		public function query( $query ) {
			if ( $this->fail_save_metadata && str_starts_with( ltrim( (string) $query ), 'SELECT title, item_author FROM ' ) ) {
				++$this->metadata_faults;
				if ( 0 === $this->saved_item_id ) {
					$this->saved_item_id = (int) $this->insert_id;
				}
				$this->last_error = 'private save metadata detail';
				return false;
			}
			if ( str_starts_with( ltrim( (string) $query ), 'SELECT id, status, visibility, access_level, is_unlisted, lms_mode, extra_data FROM ' ) ) {
				++$this->remaining_state_reads;
				if ( $this->fail_remaining_state ) {
					$this->last_error = '';
					return false;
				}
			}
			if ( 1 === preg_match( '/^SELECT id FROM /', ltrim( (string) $query ) ) && false !== strpos( (string) $query, $this->activity_table ) ) {
				++$this->proof_reads;
				if ( ( 'pre_fail' === $this->fault && 1 === $this->proof_reads ) || ( 'post_fail' === $this->fault && 2 === $this->proof_reads ) ) {
					$this->last_error = '';
					return false;
				}
				if ( 'pre_empty_error' === $this->fault && 1 === $this->proof_reads ) {
					$this->last_error = 'private activity query detail';
					return 0;
				}
			}
			return parent::query( $query );
		}
	}
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
}

/**
 * Run real wpdb persistence with a deliberately controllable activity provider.
 *
 * @param array $users Disposable WordPress principals.
 * @return array Fixture observations for controlled activity cleanup.
 */
function editorial_rehearsal_activity_cleanup( array $users ): array {
	global $wpdb;
	editorial_rehearsal_install_activity_provider();
	$original = $wpdb;
	$previous_user = get_current_user_id();
	$table = $original->prefix . 'editorial_activity_host_fixture';
	$items = editorial_rehearsal_table( 'items' );
	editorial_rehearsal_assert( false !== $original->query( $original->prepare( 'CREATE TABLE %i (id bigint NOT NULL AUTO_INCREMENT PRIMARY KEY, component varchar(75) NOT NULL, item_id bigint NOT NULL, type varchar(75) NOT NULL DEFAULT "new_library_item", user_id bigint NOT NULL DEFAULT 0, secondary_item_id bigint DEFAULT NULL, hide_sitewide tinyint NOT NULL DEFAULT 0, is_spam tinyint NOT NULL DEFAULT 0, action text NOT NULL, KEY component (component), KEY item_id (item_id)) ENGINE=InnoDB', $table ) ), 'Activity fixture table creation failed.' );
	$snapshot = static function ( wpdb $db ) use ( $table ): array {
		$rows = $db->get_results( $db->prepare( 'SELECT * FROM %i ORDER BY id', $table ), ARRAY_A );
		editorial_rehearsal_assert( is_array( $rows ) && '' === $db->last_error, 'Activity fixture snapshot failed.' );
		return $rows;
	};
	$cases = 0;
	try {
		foreach ( array( 'removed', 'already_absent', 'retained_true', 'retained_false', 'false_removed', 'recreated', 'throw', 'wp_error', 'null', 'pre_fail', 'pre_empty_error', 'post_fail', 'bad_host', 'missing_table', 'eligible' ) as $case ) {
			editorial_rehearsal_assert( false !== $original->query( $original->prepare( 'DELETE FROM %i', $table ) ), 'Activity fixture reset failed.' );
			wp_set_current_user( $users['owner'] );
			$id = editorial_rehearsal_item( 'activity-' . bin2hex( random_bytes( 4 ) ), $users['owner'], 'publish', 'public' );
			$foreign = array( array( 'component' => 'another_component', 'item_id' => $id, 'action' => 'Foreign activity' ), array( 'component' => FREE_LIBRARY_PREFIX, 'item_id' => $id + 100000, 'action' => 'Another Library item' ) );
			foreach ( $foreign as $row ) editorial_rehearsal_assert( 1 === $original->insert( $table, $row ), 'Foreign activity seed failed.' );
			$foreign_before = $snapshot( $original );
			if ( 'already_absent' !== $case ) {
				foreach ( array( array(), array( 'hide_sitewide' => 1, 'secondary_item_id' => 17 ), array( 'is_spam' => 1, 'type' => 'another_type', 'user_id' => 999 ) ) as $extra ) {
					editorial_rehearsal_assert( 1 === $original->insert( $table, array_merge( array( 'component' => FREE_LIBRARY_PREFIX, 'item_id' => $id, 'action' => 'Previously public private title' ), $extra ) ), 'Target activity seed failed.' );
				}
			}
			$before = $snapshot( $original );
			$GLOBALS['editorial_activity_host'] = (object) array( 'activity' => (object) array( 'table_name' => 'missing_table' === $case ? $table . '_missing' : $table ) );
			if ( 'bad_host' === $case ) $GLOBALS['editorial_activity_host'] = (object) array();
			$GLOBALS['editorial_activity_provider'] = array( 'mode' => $case, 'table' => $table, 'calls' => array() );
			$db = new Editorial_Activity_Cleanup_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$db->set_prefix( $original->prefix );
			$db->activity_table = $table;
			$db->fault = $case;
			$GLOBALS['wpdb'] = $db;
			try {
				$cache_before = get_option( 'free_library_public_cache_version', null );
				$eligible = 'eligible' === $case;
				$result = ( new Free_Library_Item_Write_Service() )->update_item( $id, array( 'title' => 'Persisted activity edit', 'visibility' => $eligible ? 'public' : 'private', 'status' => $eligible ? 'publish' : 'private', 'expected_revision' => 1 ) );
				$success = in_array( $case, array( 'removed', 'already_absent', 'false_removed', 'eligible' ), true );
				editorial_rehearsal_assert( $success ? $id === $result : is_wp_error( $result ), 'Activity cleanup returned the wrong save outcome.' );
				if ( ! $success ) {
					editorial_rehearsal_assert( 'item_activity_cleanup_failed' === $result->get_error_code() && 500 === editorial_rehearsal_error( $result )['status'] && $id === $result->get_error_data()['item_id'], 'Activity failure did not identify the partial saved item.' );
					editorial_rehearsal_assert( false === strpos( $result->get_error_message(), 'private activity' ) && false === strpos( $result->get_error_message(), 'private provider' ), 'Activity failure leaked provider diagnostics.' );
				}
				$stored = editorial_rehearsal_row( $items, $id );
				editorial_rehearsal_assert( 'Persisted activity edit' === $stored['title'] && ( $eligible ? 'public' : 'private' ) === $stored['visibility'], 'Activity result unexpectedly rewound earlier metadata.' );
				editorial_rehearsal_assert( $cache_before !== get_option( 'free_library_public_cache_version', null ), 'Persisted activity edit did not invalidate public caches.' );
				$after = $snapshot( $original );
				if ( 'recreated' === $case ) {
					editorial_rehearsal_assert( 3 === count( $after ) && array_slice( $after, 0, 2 ) === $foreign_before && 'Recreated private title' === $after[2]['action'], 'Recreated activity was not retained as an explicit failure.' );
				} else {
					$removed = in_array( $case, array( 'removed', 'already_absent', 'false_removed', 'post_fail' ), true );
					editorial_rehearsal_assert( ( $removed ? $foreign_before : $before ) === $after, 'Activity cleanup broadened scope or lost expected retained rows.' );
				}
				foreach ( $GLOBALS['editorial_activity_provider']['calls'] as $criteria ) editorial_rehearsal_assert( array( 'component' => FREE_LIBRARY_PREFIX, 'item_id' => $id ) === $criteria, 'Activity provider criteria changed scope.' );
				if ( in_array( $case, array( 'already_absent', 'eligible', 'pre_fail', 'pre_empty_error', 'bad_host', 'missing_table' ), true ) ) editorial_rehearsal_assert( array() === $GLOBALS['editorial_activity_provider']['calls'], 'Activity provider was called without a required existence proof.' );
				$cases++;
			} finally {
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}
		// The caller's old consistent snapshot must not prove false absence.
		editorial_rehearsal_assert( false !== $original->query( $original->prepare( 'DELETE FROM %i', $table ) ), 'Activity stale-snapshot reset failed.' );
		$id = editorial_rehearsal_item( 'activity-current-' . bin2hex( random_bytes( 4 ) ), $users['owner'], 'publish', 'public' );
		$GLOBALS['editorial_activity_host'] = (object) array( 'activity' => (object) array( 'table_name' => $table ) );
		$GLOBALS['editorial_activity_provider'] = array( 'mode' => 'removed', 'table' => $table, 'calls' => array() );
		$db = new Editorial_Activity_Cleanup_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$db->set_prefix( $original->prefix );
		$db->activity_table = $table;
		$GLOBALS['wpdb'] = $db;
		try {
			editorial_rehearsal_assert( false !== $db->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) && false !== $db->query( 'START TRANSACTION' ), 'Activity caller transaction seed failed.' );
			editorial_rehearsal_assert( array() === $snapshot( $db ), 'Activity stale snapshot was not initially empty.' );
			editorial_rehearsal_assert( 1 === $original->insert( $table, array( 'component' => FREE_LIBRARY_PREFIX, 'item_id' => $id, 'action' => 'Independently committed activity' ) ), 'Concurrent activity seed failed.' );
			$committed = $snapshot( $original );
			editorial_rehearsal_assert( 1 === count( $committed ) && array() === $snapshot( $db ), 'Activity fixture did not establish a stale consistent snapshot.' );
			editorial_rehearsal_assert( true === Free_Library_Item_Activity_Adapter::remove_ineligible_item_activity( array( 'component' => FREE_LIBRARY_PREFIX, 'item_id' => $id ) ), 'Activity current-read cleanup failed.' );
			editorial_rehearsal_assert( 1 === count( $GLOBALS['editorial_activity_provider']['calls'] ) && 2 === $db->proof_reads, 'Activity stale snapshot skipped required provider removal.' );
			editorial_rehearsal_assert( true === Free_Library_Transaction_State::is_active( $db ) && $committed === $snapshot( $original ), 'Activity cleanup took ownership of its caller transaction.' );
			editorial_rehearsal_assert( false !== $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && $committed === $snapshot( $original ), 'Caller rollback lost independently committed activity.' );
			$cases++;
		} finally {
			if ( true === Free_Library_Transaction_State::is_active( $db ) ) $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}
		// Couple the early post-primary failure with real committed/rolled-back
		// item state. Provider behavior remains a controlled local fixture.
		$early_cases = editorial_rehearsal_failed_save_activity( $users, $table, $snapshot );
		$cases      += $early_cases;

	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
		$original->query( $original->prepare( 'DROP TABLE %i', $table ) );
	}
	return array(
		'cases'                          => $cases,
		'early_failed_save_cases'        => $early_cases,
		'real_wpdb'                      => true,
		'provider'                       => 'controlled_stub',
		'all_matching_types_hidden_spam' => true,
		'earlier_metadata_retained'      => true,
		'cache_invalidated_on_failure'   => true,
		'stale_snapshot_current_read'    => true,
		'caller_transaction_retained'    => true,
		'whole_form_atomic'              => false,
	);
}

/**
 * Prove required early-failure finalization against one isolated native database.
 *
 * @param array    $users Disposable WordPress principals.
 * @param string   $table Exact controlled activity table.
 * @param callable $snapshot Read-only activity census on the requested connection.
 * @return int Number of representative early-failure cases.
 */
function editorial_rehearsal_failed_save_activity( array $users, string $table, callable $snapshot ): int {
	global $wpdb;
	$original = $wpdb;
	$items    = editorial_rehearsal_table( 'items' );
	$root     = '/tmp/free-library-failed-save-' . bin2hex( random_bytes( 6 ) );
	editorial_rehearsal_assert( wp_mkdir_p( $root . '/free-library/temp' ), 'Early-failure staged root could not be created.' );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_chmod -- Restrict only this newly created disposable source root.
	editorial_rehearsal_assert( chmod( $root, 0700 ), 'Early-failure staged root protection failed.' );
	$stage = 'temp/u' . $users['owner'] . '-abcdefghijkl-early.png';
	$path  = $root . '/free-library/' . $stage;
	// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_put_contents, WordPress.PHP.DiscouragedPHPFunctions.obfuscation_base64_decode -- Decode only the fixed synthetic one-pixel PNG, retained until fixture-owned cleanup.
	editorial_rehearsal_assert( 68 === file_put_contents( $path, base64_decode( 'iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+aP5kAAAAASUVORK5CYII=' ), LOCK_EX ), 'Early-failure staged source could not be written.' );
	$uploads = static function ( array $value ) use ( $root ): array {
		$value['basedir'] = $root;
		$value['baseurl'] = 'https://editorial-command-rehearsal.invalid/failed-save';
		$value['path']    = $root;
		$value['url']     = $value['baseurl'];
		$value['subdir']  = '';
		$value['error']   = false;
		return $value;
	};
	add_filter( 'upload_dir', $uploads, 100 );
	$cases = 0;
	try {
		foreach ( array( 'private', 'public', 'remove_failure', 'cache_throw', 'state_read_failure', 'borrowed', 'staged_update', 'staged_create' ) as $case ) {
			wp_set_current_user( $users['owner'] );
			editorial_rehearsal_assert( false !== $original->query( $original->prepare( 'DELETE FROM %i', $table ) ), 'Early-failure activity reset failed.' );
			$create = 'staged_create' === $case;
			$id     = $create ? 0 : editorial_rehearsal_item( 'activity-early-' . bin2hex( random_bytes( 4 ) ), $users['owner'], 'publish', 'public' );
			$before = $create ? null : editorial_rehearsal_row( $items, $id );
			if ( ! $create ) {
				editorial_rehearsal_assert(
					1 === $original->insert(
						$table,
						array(
							'component' => FREE_LIBRARY_PREFIX,
							'item_id'   => $id,
							'action'    => 'Previously public early-failure title',
						)
					),
					'Early-failure activity seed failed.'
				);
			}
			$activity_before                        = $snapshot( $original );
			$GLOBALS['editorial_activity_host']     = (object) array( 'activity' => (object) array( 'table_name' => $table ) );
			$GLOBALS['editorial_activity_provider'] = array(
				'mode'  => 'remove_failure' === $case ? 'retained_true' : 'removed',
				'table' => $table,
				'calls' => array(),
			);
			$db                                     = new Editorial_Activity_Cleanup_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$db->set_prefix( $original->prefix );
			$db->activity_table       = $table;
			$db->saved_item_id        = $id;
			$db->fail_save_metadata   = true;
			$db->fail_remaining_state = 'state_read_failure' === $case;
			$cache_attempts           = 0;
			$cache_fault              = static function ( $value ) use ( &$cache_attempts, $case, $db ) {
				++$cache_attempts;
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Early-failure cache ran before proved closure.' );
				if ( 'cache_throw' === $case ) {
					throw new RuntimeException( 'private cache detail' );
				}
				return $value;
			};
			$cache_before             = get_option( 'free_library_public_cache_version', null );
			add_filter( 'pre_update_option_free_library_public_cache_version', $cache_fault, 100 );
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- This isolated fault connection is restored in the fixture's finally block.
			$GLOBALS['wpdb'] = $db;
			try {
				if ( 'borrowed' === $case ) {
					editorial_rehearsal_assert( false !== $db->query( 'START TRANSACTION' ), 'Early-failure caller transaction could not start.' );
				}
				$payload = array(
					'title'      => 'Early failed save',
					'status'     => 'staged_update' === $case ? 'private' : 'publish',
					'visibility' => in_array( $case, array( 'public', 'staged_update' ), true ) ? 'public' : 'private',
				);
				if ( in_array( $case, array( 'staged_update', 'staged_create' ), true ) ) {
					$payload['thumbnail_path'] = $stage;
				}
				if ( ! $create ) {
					$payload['expected_revision'] = 1;
				} else {
					$payload['type_slug'] = 'book';
					// The owner is an ordinary member: since LIB-R-314 a published
					// create by one must be private and unlisted, or it is refused
					// before the insert this case needs.
					$payload['is_unlisted'] = 1;
				}
				$writer = new Free_Library_Item_Write_Service();
				$result = $create ? $writer->create_item( $payload ) : $writer->update_item( $id, $payload );
				$id     = $db->saved_item_id;
				editorial_rehearsal_assert( 1 === $db->metadata_faults && $id > 0 && is_wp_error( $result ) && 'item_save_failed' === $result->get_error_code() && 500 === $result->get_error_data()['status'], $case . ': early family failure or acknowledged identity changed (faults ' . $db->metadata_faults . ', item ' . ( $id > 0 ? 'saved' : 'none' ) . ', result ' . ( is_wp_error( $result ) ? $result->get_error_code() : 'success' ) . ').' );
				$retry = in_array( $case, array( 'staged_update', 'staged_create' ), true );
				editorial_rehearsal_assert( $retry ? array( 'status' => 500 ) === $result->get_error_data() : ( 'partial_or_unverified' === $result->get_error_data()['save_state'] && $id === $result->get_error_data()['recovery_item_id'] && 'save' === $result->get_error_data()['failed_step'] ), $case . ': root recovery or proved rollback retry behavior changed.' );
				editorial_rehearsal_assert( false === strpos( $result->get_error_message(), 'private' ), $case . ': early failure leaked private diagnostics.' );
				$unverified_activity = in_array( $case, array( 'remove_failure', 'state_read_failure', 'borrowed' ), true );
				$unverified_cache    = in_array( $case, array( 'cache_throw', 'borrowed' ), true );
				editorial_rehearsal_assert( $unverified_activity ? 'unverified' === ( $result->get_error_data()['activity_cleanup'] ?? null ) : ! isset( $result->get_error_data()['activity_cleanup'] ), $case . ': activity certainty did not match remaining state.' );
				editorial_rehearsal_assert( $unverified_cache ? 'unverified' === ( $result->get_error_data()['cache_invalidation'] ?? null ) : ! isset( $result->get_error_data()['cache_invalidation'] ), $case . ': cache certainty did not match remaining state.' );
				editorial_rehearsal_assert( ( 'borrowed' === $case ? 0 : 1 ) === $cache_attempts && ( 'borrowed' === $case ? 0 : 1 ) === $db->remaining_state_reads, $case . ': early finalizers skipped or repeated.' );
				$remove = in_array( $case, array( 'private', 'remove_failure', 'cache_throw' ), true );
				editorial_rehearsal_assert( ( $remove ? 1 : 0 ) === count( $GLOBALS['editorial_activity_provider']['calls'] ), $case . ': activity ran from failed request values or uncommitted state.' );
				$after_activity = $snapshot( $original );
				editorial_rehearsal_assert( ( in_array( $case, array( 'private', 'cache_throw' ), true ) ? array() : $activity_before ) === $after_activity, $case . ': committed activity state changed incorrectly.' );
				$after = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $id ), ARRAY_A );
				editorial_rehearsal_assert( '' === $original->last_error, $case . ': independent item read failed.' );
				if ( in_array( $case, array( 'borrowed', 'staged_update', 'staged_create' ), true ) ) {
					editorial_rehearsal_assert( $before === $after, $case . ': earlier primary row escaped its transaction.' );
				} else {
					editorial_rehearsal_assert( 'Early failed save' === $after['title'] && ( 'public' === $case ? 'public' : 'private' ) === $after['visibility'] && 2 === (int) $after['content_revision'], $case . ': committed primary metadata was lost.' );
				}
				editorial_rehearsal_assert( ( 'borrowed' === $case ) === Free_Library_Transaction_State::is_active( $db ), $case . ': failed save changed transaction ownership.' );
				editorial_rehearsal_assert( $unverified_cache ? get_option( 'free_library_public_cache_version', null ) === $cache_before : get_option( 'free_library_public_cache_version', null ) !== $cache_before, $case . ': cache version disagreed with the finalizer result.' );
				if ( 'borrowed' === $case ) {
					editorial_rehearsal_assert( false !== $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && editorial_rehearsal_row( $items, $id ) === $before, 'Caller rollback lost its exact earlier item.' );
				}
				editorial_rehearsal_assert( file_exists( $path ), $case . ': early metadata fault consumed a staged retry source.' );
				++$cases;
			} finally {
				remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_fault, 100 );
				if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
					$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
				}
				$db->close();
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the fixture's exact original database connection.
				$GLOBALS['wpdb'] = $original;
			}
		}
		$cases += editorial_rehearsal_primary_save_recovery( $users, $table, $snapshot, $stage, $path );
	} finally {
		remove_filter( 'upload_dir', $uploads, 100 );
		// phpcs:ignore WordPress.WP.AlternativeFunctions.unlink_unlink -- Remove only the exact synthetic source created by this native fixture.
		unlink( $path );
		foreach ( array( $root . '/free-library/temp', $root . '/free-library', $root ) as $directory ) {
			// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_rmdir -- Remove only this fixture's now-empty directories.
			rmdir( $directory );
		}
	}
	return $cases;
}

/**
 * Verify finite recovery when native primary-write responses are uncertain.
 *
 * @param array    $users Disposable WordPress principals.
 * @param string   $table Exact controlled activity table.
 * @param callable $snapshot Read-only activity census.
 * @param string   $stage Caller-owned synthetic staged reference.
 * @param string   $path Caller-owned staged source path.
 * @return int Number of native primary-response cases.
 */
function editorial_rehearsal_primary_save_recovery( array $users, string $table, callable $snapshot, string $stage, string $path ): int {
	global $wpdb;
	$original = $wpdb;
	$items    = editorial_rehearsal_table( 'items' );
	$cases    = 0;
	foreach ( array( 'update_false', 'update_throw', 'update_unapplied', 'create_false', 'create_throw', 'staged_create_false', 'borrowed_update_false' ) as $case ) {
		wp_set_current_user( $users['owner'] );
		editorial_rehearsal_assert( false !== $original->query( $original->prepare( 'DELETE FROM %i', $table ) ), 'Primary recovery activity reset failed.' );
		$create   = str_contains( $case, 'create' );
		$staged   = 'staged_create_false' === $case;
		$borrowed = 'borrowed_update_false' === $case;
		$id       = $create ? 0 : editorial_rehearsal_item( 'primary-recovery-' . bin2hex( random_bytes( 4 ) ), $users['owner'], 'publish', 'public' );
		$before   = $create ? null : editorial_rehearsal_row( $items, $id );
		if ( ! $create ) {
			editorial_rehearsal_assert(
				1 === $original->insert(
					$table,
					array(
						'component' => FREE_LIBRARY_PREFIX,
						'item_id'   => $id,
						'action'    => 'Public activity before uncertain primary write',
					)
				),
				'Primary recovery activity seed failed.'
			);
		}
		$activity_before                        = $snapshot( $original );
		$GLOBALS['editorial_activity_host']     = (object) array( 'activity' => (object) array( 'table_name' => $table ) );
		$GLOBALS['editorial_activity_provider'] = array(
			'mode'  => 'removed',
			'table' => $table,
			'calls' => array(),
		);
		$db                                     = new Editorial_Activity_Cleanup_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
		$db->set_prefix( $original->prefix );
		$db->activity_table = $table;
		$db->items_table    = $items;
		$db->saved_item_id  = $id;
		$db->insert_id      = 987654;
		$db->primary_fault  = str_contains( $case, 'throw' ) ? 'throw_applied' : ( 'update_unapplied' === $case ? 'false_unapplied' : 'false_applied' );
		$cache_attempts     = 0;
		$cache_fault        = static function ( $value ) use ( &$cache_attempts, $db ) {
			++$cache_attempts;
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ), 'Primary recovery cache preceded owned closure.' );
			return $value;
		};
		add_filter( 'pre_update_option_free_library_public_cache_version', $cache_fault, 100 );
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Exercise only this isolated native fault session, restored in finally.
		$GLOBALS['wpdb'] = $db;
		try {
			if ( $borrowed ) {
				editorial_rehearsal_assert( false !== $db->query( 'START TRANSACTION' ), 'Primary recovery caller transaction could not start.' );
			}
			$title   = 'Uncertain native primary ' . bin2hex( random_bytes( 4 ) );
			$payload = array(
				'title'      => $title,
				'visibility' => 'private',
				'status'     => 'publish',
			);
			if ( $staged ) {
				$payload['thumbnail_path'] = $stage;
			}
			if ( $create ) {
				$payload['type_slug'] = 'book';
				// An ordinary member's published create must be private and
				// unlisted (LIB-R-314), or it is refused before the faulted write.
				$payload['is_unlisted'] = 1;
			} else {
				$payload['expected_revision'] = 1;
			}
			$writer = new Free_Library_Item_Write_Service();
			$result = $create ? $writer->create_item( $payload ) : $writer->update_item( $id, $payload );
			$id     = $db->saved_item_id;
			editorial_rehearsal_assert( 1 === $db->primary_injections && $id > 0 && is_wp_error( $result ) && 'item_save_failed' === $result->get_error_code(), $case . ': lost primary response did not remain a finite failure.' );
			$expected = $staged ? array( 'status' => 500 ) : array(
				'status'           => 500,
				'recovery_item_id' => $create ? null : $id,
				'save_state'       => 'partial_or_unverified',
				'failed_step'      => 'save',
			);
			if ( $borrowed ) {
				$expected['activity_cleanup']   = 'unverified';
				$expected['cache_invalidation'] = 'unverified';
			}
			$actual = $result->get_error_data();
			ksort( $expected );
			ksort( $actual );
			editorial_rehearsal_assert( $expected === $actual, $case . ': root recovery guessed a create ID or lost original failure data.' );
			if ( $create ) {
				editorial_rehearsal_assert( 0 === $db->insert_id_before, $case . ': stale insert identity reached primary create.' );
			}
			$after = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $items, $id ), ARRAY_A );
			editorial_rehearsal_assert( '' === $original->last_error && ( $staged || $borrowed || 'update_unapplied' === $case ? $before === $after : ( $title === $after['title'] && 'private' === $after['visibility'] ) ), $case . ': independent native persistence or rollback state changed.' );
			$remove = ! $create && ! $borrowed && 'update_unapplied' !== $case;
			editorial_rehearsal_assert( ( $remove ? 1 : 0 ) === count( $GLOBALS['editorial_activity_provider']['calls'] ) && ( $remove ? array() : $activity_before ) === $snapshot( $original ), $case . ': primary uncertainty used the wrong activity authority.' );
			editorial_rehearsal_assert( ( $borrowed ? 0 : 1 ) === $cache_attempts && ( $borrowed || $create ? 0 : 1 ) === $db->remaining_state_reads, $case . ': primary failure repeated effects or guessed item state.' );
				editorial_rehearsal_assert( Free_Library_Transaction_State::is_active( $db ) === $borrowed && file_exists( $path ), $case . ': recovery took transaction ownership or consumed the staged retry.' );
			if ( $borrowed ) {
				editorial_rehearsal_assert( false !== $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && editorial_rehearsal_row( $items, $id ) === $before, 'Primary recovery caller rollback lost its preimage.' );
			}
			++$cases;
		} finally {
			remove_filter( 'pre_update_option_free_library_public_cache_version', $cache_fault, 100 );
			if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			$db->close();
			// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the exact connection that owns the native fixture.
			$GLOBALS['wpdb'] = $original;
		}
	}
	return $cases;
}
/**
 * Verify committed comment-subtree cleanup with a controlled optional provider.
 *
 * @param array $users Disposable WordPress principals.
 * @return array Native observations; no installed BuddyPress claim.
 */
function editorial_rehearsal_deleted_comment_activity( array $users ): array {
	global $wpdb;
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$table         = $original->prefix . 'editorial_comment_activity_fixture';
	$comments      = editorial_rehearsal_table( 'comments' );
	$cases         = 0;
	wp_set_current_user( $users['admin'] );
	editorial_rehearsal_assert( ! function_exists( 'bp_activity_delete' ), 'Comment activity fixture requires an initially neutral host.' );
	editorial_rehearsal_assert(
		false !== $original->query( $original->prepare( 'CREATE TABLE %i (id bigint NOT NULL AUTO_INCREMENT PRIMARY KEY, component varchar(75) NOT NULL, item_id bigint NOT NULL DEFAULT 0, secondary_item_id bigint NOT NULL, action text NOT NULL, KEY comment_identity (component, secondary_item_id)) ENGINE=InnoDB', $table ) ),
		'Comment activity fixture creation failed.'
	);
	$observer = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$observer->set_prefix( $original->prefix );
	try {
		foreach ( array( 'neutral', 'removed', 'retained_true', 'throw', 'false_removed', 'bad_host', 'pre_fail', 'post_fail' ) as $case ) {
			if ( 'removed' === $case ) {
				editorial_rehearsal_install_activity_provider();
			}
			editorial_rehearsal_assert( false !== $original->query( $original->prepare( 'DELETE FROM %i', $table ) ), 'Comment activity fixture reset failed.' );
			$item = editorial_rehearsal_item( 'comment-delete-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$ids  = array();
			foreach (
				array(
					'root'    => null,
					'child'   => 'root',
					'sibling' => 'root',
					'leaf'    => 'child',
				) as $name => $parent
			) {
				editorial_rehearsal_assert(
					1 === $original->insert(
						$comments,
						array(
							'item_id'      => $item,
							'user_id'      => $users['admin'],
							'content'      => 'Synthetic comment',
							'parent_id'    => null === $parent ? 0 : $ids[ $parent ],
							'status'       => 'approved',
							'date_created' => '2026-10-05 10:00:00',
						)
					),
					'Comment activity subtree seed failed.'
				);
				$ids[ $name ] = (int) $original->insert_id;
			}
			$seeded_ids  = array( $ids['leaf'], $ids['child'], $ids['sibling'], $ids['root'] );
			$foreign     = array(
				array(
					'component'         => 'other_component',
					'item_id'           => $item,
					'secondary_item_id' => $ids['root'],
					'action'            => 'Foreign component',
				),
				array(
					'component'         => FREE_LIBRARY_PREFIX,
					'item_id'           => $ids['root'],
					'secondary_item_id' => 0,
					'action'            => 'Same numeric item identity',
				),
			);
			if ( 'neutral' !== $case ) {
				foreach ( $seeded_ids as $id ) {
					editorial_rehearsal_assert(
						1 === $original->insert(
							$table,
							array(
								'component'         => FREE_LIBRARY_PREFIX,
								'item_id'           => $item,
								'secondary_item_id' => $id,
								'action'            => 'Synthetic activity',
							)
						),
						'Comment activity seed failed.'
					);
				}
			}
			foreach ( $foreign as $row ) {
				editorial_rehearsal_assert( 1 === $original->insert( $table, $row ), 'Foreign comment activity seed failed.' );
			}
			if ( 'neutral' !== $case ) {
				$GLOBALS['editorial_activity_host']     = 'bad_host' === $case ? (object) array() : (object) array( 'activity' => (object) array( 'table_name' => $table ) );
				$GLOBALS['editorial_activity_provider'] = array(
					'mode'       => in_array( $case, array( 'retained_true', 'throw', 'false_removed' ), true ) ? $case : 'removed',
					'table'      => $table,
					'calls'      => array(),
					'first_only' => true,
					'observed'   => 0,
					'observe'    => static function () use ( $observer, $comments, $ids, $original ): void {
						editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $original ), 'Comment activity ran inside the deletion transaction.' );
						$placeholder = $observer->get_row( $observer->prepare( 'SELECT content, user_id, rating, status FROM %i WHERE id = %d', $comments, $ids['root'] ), ARRAY_A );
						editorial_rehearsal_assert( is_array( $placeholder ) && '' === $placeholder['content'] && '0' === (string) $placeholder['user_id'] && '0' === (string) $placeholder['rating'] && 'removed' === $placeholder['status'] && '' === $observer->last_error, 'Comment activity ran before independently visible soft removal.' );
					},
				);
			}
			$db = $original;
			if ( in_array( $case, array( 'pre_fail', 'post_fail' ), true ) ) {
				$db = new Editorial_Activity_Cleanup_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
				$db->set_prefix( $original->prefix );
				$db->activity_table = $table;
				$db->fault          = $case;
				// The native fixture swaps in a local database double only for proof-read faults.
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Required to route this fixture operation through its isolated wpdb double.
				$GLOBALS['wpdb'] = $db;
			}
			try {
				$request = new WP_REST_Request( 'DELETE' );
				$request->set_param( 'id', $ids['root'] );
				$result     = ( new Free_Library_REST_Comments_Controller() )->delete_comment( $request );
				$failed     = in_array( $case, array( 'retained_true', 'throw', 'bad_host', 'pre_fail', 'post_fail' ), true );
				$failed_ids = array( $ids['root'] );
				if ( $failed ) {
					editorial_rehearsal_assert(
						is_wp_error( $result ) && 'comment_activity_cleanup_failed' === $result->get_error_code() && array(
							'status'               => 500,
							'comment_id'           => $ids['root'],
							'comments_deleted'     => true,
							'activity_comment_ids' => $failed_ids,
						) === $result->get_error_data(),
						'Comment activity failure lost exact committed and failed identities.'
					);
					editorial_rehearsal_assert( false === strpos( $result->get_error_message(), 'private' ), 'Comment activity leaked a provider diagnostic.' );
				} else {
					editorial_rehearsal_assert( $result instanceof WP_REST_Response && 200 === $result->get_status() && (int) $result->get_data()['id'] === $ids['root'], 'Healthy comment deletion lost its existing response.' );
				}
				foreach ( $seeded_ids as $id ) {
					editorial_rehearsal_assert( '1' === $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $comments, $id ) ) && '' === $observer->last_error, 'Comment soft removal lost a retained row.' );
				}
				$root_activity_retained = in_array( $case, array( 'bad_host', 'retained_true', 'throw', 'pre_fail' ), true );
				editorial_rehearsal_assert( ( $root_activity_retained ? '1' : '0' ) === $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE component = %s AND secondary_item_id = %d', $table, FREE_LIBRARY_PREFIX, $ids['root'] ) ) && '' === $observer->last_error, 'Comment activity changed the wrong root row.' );
				$reply_activity = 'neutral' === $case ? '0' : '1';
				foreach ( array( $ids['leaf'], $ids['child'], $ids['sibling'] ) as $id ) {
					editorial_rehearsal_assert( $reply_activity === $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE component = %s AND secondary_item_id = %d', $table, FREE_LIBRARY_PREFIX, $id ) ) && '' === $observer->last_error, 'Comment activity touched a retained reply.' );
				}
				foreach ( $foreign as $row ) {
					editorial_rehearsal_assert( '1' === $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE component = %s AND item_id = %d AND secondary_item_id = %d AND action = %s', $table, $row['component'], $row['item_id'], $row['secondary_item_id'], $row['action'] ) ), 'Comment cleanup broadened to a foreign component or item identity.' );
				}
				if ( 'neutral' !== $case ) {
					$expected_ids   = in_array( $case, array( 'bad_host', 'pre_fail' ), true ) ? array() : array( $ids['root'] );
					$expected_calls = array_map(
						static function ( int $id ): array {
							return array(
								'component'         => FREE_LIBRARY_PREFIX,
								'secondary_item_id' => $id,
							);
						},
						$expected_ids
					);
					editorial_rehearsal_assert( $expected_calls === $GLOBALS['editorial_activity_provider']['calls'] && count( $expected_calls ) === $GLOBALS['editorial_activity_provider']['observed'], 'Comment activity did not continue in exact descendant-first order.' );
				}
				editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $db ) && false === $db->suppress_errors, 'Comment cleanup changed transaction or diagnostic state.' );
				++$cases;
			} finally {
				// Restore the original connection after the isolated fault-injection run.
				// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the fixture's original wpdb connection.
				$GLOBALS['wpdb'] = $original;
				if ( $db !== $original ) {
					$db->close();
				}
			}
		}
	} finally {
		// Restore the original connection after all native fixture cases.
		// phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restores the fixture's original wpdb connection.
		$GLOBALS['wpdb'] = $original;
		$observer->close();
		wp_set_current_user( $previous_user );
		editorial_rehearsal_assert( false !== $original->query( $original->prepare( 'DROP TABLE %i', $table ) ), 'Comment activity fixture removal failed.' );
	}
	return array(
		'cases'                                   => $cases,
		'committed_deletion_visible'              => true,
		'later_activity_continues'                => true,
		'comment_identity_scope_preserved'        => true,
		'installed_buddypress'                    => false,
		'transaction_reply_coordination_covered' => false,
	);
}

/**
 * Prove committed item deletion, bounded activity failures and follow-up dispatch.
 *
 * @param array $users Disposable WordPress principals.
 * @return array Finite native evidence; the activity host is a controlled stub.
 */
function editorial_rehearsal_deleted_item_activity( array $users ): array {
	global $wpdb;
	$original      = $wpdb;
	$previous_user = get_current_user_id();
	$table         = $original->prefix . 'editorial_activity_host_fixture';
	$items         = editorial_rehearsal_table( 'items' );
	$versions      = editorial_rehearsal_table( 'item_versions' );
	$cases         = 0;
	wp_set_current_user( $users['admin'] );
	editorial_rehearsal_assert( ! function_exists( 'bp_activity_delete' ), 'Deleted activity fixture requires a neutral initial host.' );
	editorial_rehearsal_assert(
		false !== $original->query(
			$original->prepare(
				'CREATE TABLE %i (id bigint NOT NULL AUTO_INCREMENT PRIMARY KEY, component varchar(75) NOT NULL, item_id bigint NOT NULL, action text NOT NULL, KEY component (component), KEY item_id (item_id)) ENGINE=InnoDB',
				$table
			)
		),
		'Deleted activity table creation failed.'
	);
	$observer = new wpdb( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
	$observer->set_prefix( $original->prefix );
	try {
		foreach ( array( 'neutral', 'removed', 'child', 'retained_true', 'throw', 'false_removed', 'bad_host', 'full_form_child' ) as $case ) {
			if ( 'removed' === $case ) {
				editorial_rehearsal_install_activity_provider();
			}
			editorial_rehearsal_assert(
				false !== $original->query( $original->prepare( 'DELETE FROM %i', $table ) ),
				'Deleted activity reset failed.'
			);
			$root  = editorial_rehearsal_item( 'activity-delete-root-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$child = editorial_rehearsal_item( 'activity-delete-child-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$leaf  = editorial_rehearsal_item( 'activity-delete-leaf-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			foreach (
				array(
					$root  => 0,
					$child => $root,
					$leaf  => $child,
				) as $id => $parent
			) {
				editorial_rehearsal_item_type( $id );
				editorial_rehearsal_assert(
					false !== $original->update(
						$items,
						array(
							'parent_id'      => $parent,
							'thumbnail_path' => '',
							'og_image_path'  => '',
						),
						array( 'id' => $id )
					),
					'Deleted activity hierarchy setup failed.'
				);
			}
			editorial_rehearsal_assert(
				1 === $original->insert(
					$versions,
					array(
						'item_id'             => $leaf,
						'author_id'           => $users['admin'],
						'file_type'           => 'video',
						'source_type'         => 'youtube',
						'source_value'        => 'AbCdEfGhI_1',
						'language_code'       => 'en',
						'version_role'        => 'main',
						'timeline_group'      => 'original',
						'readiness_status'    => 'ready',
						'is_primary'          => 1,
						'provider_managed'    => 0,
						'playback_compatible' => 1,
						'date_created'        => '2026-10-05 12:00:00',
					)
				),
				'Deleted activity media seed failed.'
			);
			$version = (int) $original->insert_id;
			foreach ( array( $root, $child, $leaf ) as $id ) {
				editorial_rehearsal_assert(
					1 === $original->insert(
						$table,
						array(
							'component' => FREE_LIBRARY_PREFIX,
							'item_id'   => $id,
							'action'    => 'Synthetic activity',
						)
					),
					'Deleted activity seed failed.'
				);
			}
			$foreign = array(
				array(
					'component' => 'another_component',
					'item_id'   => $leaf,
					'action'    => 'Foreign activity',
				),
				array(
					'component' => FREE_LIBRARY_PREFIX,
					'item_id'   => $root + 100000,
					'action'    => 'Other item activity',
				),
			);
			foreach ( $foreign as $row ) {
				editorial_rehearsal_assert( 1 === $original->insert( $table, $row ), 'Foreign activity seed failed.' );
			}
			$deleted_ids  = 'child' === $case ? array( $leaf ) : ( 'full_form_child' === $case ? array( $leaf, $child ) : array( $leaf, $child, $root ) );
			$target       = 'child' === $case ? $leaf : ( 'full_form_child' === $case ? $child : $root );
			$cache_before = get_option( 'free_library_public_cache_version', null );

			$GLOBALS['editorial_activity_host'] = 'bad_host' === $case ? (object) array() : (object) array( 'activity' => (object) array( 'table_name' => $table ) );

			// This temporary global installs the provider state for the current fixture case.
			// phpcs:ignore Generic.Formatting.MultipleStatementAlignment.NotSameWarning -- Global fixture-state assignment does not align with local variables.
			$GLOBALS['editorial_activity_provider'] = array(
				'mode'       => 'full_form_child' === $case ? 'retained_true' : $case,
				'table'      => $table,
				'calls'      => array(),
				'first_only' => in_array( $case, array( 'retained_true', 'throw', 'full_form_child' ), true ),
				'observed'   => 0,
				'observe'    => static function () use ( $observer, $items, $versions, $deleted_ids, $version, $cache_before ): void {
					foreach ( $deleted_ids as $id ) {
						editorial_rehearsal_assert(
							'0' === $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $items, $id ) ) && '' === $observer->last_error,
							'Activity provider ran before catalogue commit.'
						);
					}
					$pending = editorial_rehearsal_row( $versions, $version );
					editorial_rehearsal_assert(
						0 === (int) $pending['item_id'] && 'pending_delete' === $pending['readiness_status'] && false === Free_Library_Transaction_State::is_active( $GLOBALS['wpdb'] ),
						'Activity provider ran before durable media staging or after a new transaction.'
					);
					editorial_rehearsal_assert(
						get_option( 'free_library_public_cache_version', null ) !== $cache_before,
						'Activity provider ran before cache invalidation.'
					);
				},
			);
			$GLOBALS['editorial_deleted_activity_finalizations'] = array();
			$writer = new class() extends Free_Library_Item_Write_Service {
				/** Construct the fixture writer with a controlled media finalizer. */
				public function __construct() {
					parent::__construct();
					$this->media_service = new class() extends Free_Library_Media_Service {
						/**
						 * Record detached cleanup dispatch and return a deferred fixture failure.
						 *
						 * @param array $version_ids Media versions pending physical cleanup.
						 * @return WP_Error Simulated deferred media cleanup result.
						 */
						public function finalize_pending_deletions( $version_ids = array() ) {
							$GLOBALS['editorial_deleted_activity_finalizations'][] = array(
								'ids'            => $version_ids,
								'provider_calls' => count( $GLOBALS['editorial_activity_provider']['calls'] ),
								'idle'           => false === Free_Library_Transaction_State::is_active( $GLOBALS['wpdb'] ),
							);
							return new WP_Error( 'library_media_cleanup_pending', 'Synthetic deferred media cleanup.', array( 'status' => 503 ) );
						}
					};
				}
			};
			$result = 'full_form_child' === $case
				? $writer->update_item(
					$root,
					array(
						'title'    => 'Saved parent before child cleanup',
						'children' => array(
							array(
								'id'     => $child,
								'delete' => '1',
							),
						),
					)
				)
				: $writer->delete_item( $target, 'child' === $case );
			$failed = in_array( $case, array( 'retained_true', 'throw', 'bad_host', 'full_form_child' ), true );
			editorial_rehearsal_assert( $failed ? is_wp_error( $result ) : true === $result, 'Deleted activity returned the wrong completion result.' );
			if ( $failed ) {
				$failed_ids = 'bad_host' === $case ? $deleted_ids : array( $leaf );
				editorial_rehearsal_assert(
					'item_activity_cleanup_failed' === $result->get_error_code() && array(
						'status'            => 500,
						'item_id'           => $target,
						'catalogue_deleted' => true,
						'activity_item_ids' => $failed_ids,
					) === $result->get_error_data(),
					'Deleted activity failure lost its exact committed/failed identities.'
				);
				editorial_rehearsal_assert( false === strpos( $result->get_error_message(), 'private' ), 'Deleted activity failure exposed provider diagnostics.' );
			}
			foreach ( array( $root, $child, $leaf ) as $id ) {
				$count = $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d', $items, $id ) );
				editorial_rehearsal_assert( ( in_array( $id, $deleted_ids, true ) ? '0' : '1' ) === $count && '' === $observer->last_error, 'Deleted activity outcome lost committed catalogue identity.' );
			}
			if ( 'full_form_child' === $case ) {
				editorial_rehearsal_assert( 'Saved parent before child cleanup' === editorial_rehearsal_row( $items, $root )['title'], 'Child cleanup failure rewound an earlier parent save.' );
			}
			editorial_rehearsal_assert( get_option( 'free_library_public_cache_version', null ) !== $cache_before, 'Committed root or child deletion skipped cache invalidation.' );
			$calls          = $GLOBALS['editorial_activity_provider']['calls'];
			$expected_calls = in_array( $case, array( 'neutral', 'bad_host' ), true )
				? array()
				: array_map(
					static fn( int $id ): array => array(
						'component' => FREE_LIBRARY_PREFIX,
						'item_id'   => $id,
					),
					$deleted_ids
				);
			editorial_rehearsal_assert( $expected_calls === $calls && count( $expected_calls ) === $GLOBALS['editorial_activity_provider']['observed'], 'Deleted activity skipped later descendants or broadened provider criteria.' );
			if ( 'full_form_child' !== $case ) {
				editorial_rehearsal_assert(
					array(
						array(
							'ids'            => array( $version ),
							'provider_calls' => count( $expected_calls ),
							'idle'           => true,
						),
					) === $GLOBALS['editorial_deleted_activity_finalizations'],
					'Activity failure prevented detached media finalization dispatch.'
				);
			}
			foreach ( array( $root, $child, $leaf ) as $id ) {
				$count = $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE component = %s AND item_id = %d', $table, FREE_LIBRARY_PREFIX, $id ) );

				$removed = in_array( $id, $deleted_ids, true ) && ! in_array( $case, array( 'neutral', 'bad_host' ), true ) && ! ( $failed && $id === $leaf );
				editorial_rehearsal_assert( ( $removed ? '0' : '1' ) === $count && '' === $observer->last_error, 'Deleted activity did not preserve exact failed or surviving rows.' );
			}
			foreach ( $foreign as $row ) {
				editorial_rehearsal_assert( '1' === $observer->get_var( $observer->prepare( 'SELECT COUNT(*) FROM %i WHERE component = %s AND item_id = %d AND action = %s', $table, $row['component'], $row['item_id'], $row['action'] ) ), 'Deleted activity modified a foreign activity row.' );
			}
			editorial_rehearsal_assert( false === Free_Library_Transaction_State::is_active( $original ), 'Deleted activity left a transaction open.' );
			++$cases;
		}
	} finally {
		$observer->close();
		wp_set_current_user( $previous_user );
		$original->query( $original->prepare( 'DROP TABLE %i', $table ) );
	}
	return array(
		'cases'                                      => $cases,
		'real_wpdb'                                  => true,
		'provider'                                   => 'controlled_stub',
		'catalogue_commit_retained'                  => true,
		'root_and_child_cache_invalidated'           => true,
		'later_activity_and_media_dispatch_continue' => true,
		'physical_media_cleanup_deferred'            => true,
		'whole_form_atomic'                          => false,
	);
}

function editorial_rehearsal_media_persistence( array $users ): array {
	global $wpdb;
	class Editorial_Media_Persistence_WPDB extends wpdb {
		public string $versions_table = '';
		public string $fault = '';
		public function query( $query ) {
			$is_media = false !== strpos( (string) $query, $this->versions_table );
			// Inject this family's media-persistence reads, not the independent canonical preimage/selection guard.
			$is_read  = $is_media
				&& 0 === strpos( ltrim( (string) $query ), 'SELECT' )
				&& false === strpos( (string) $query, 'ORDER BY is_primary DESC' );
			$is_write = $is_media && 1 === preg_match( '/^(UPDATE|INSERT)/', ltrim( (string) $query ) );
			if ( $is_read && 'read_false' === $this->fault ) { $this->last_error = ''; return false; }
			if ( $is_read && 'read_error' === $this->fault ) { $this->last_error = 'private fixture detail'; return 0; }
			if ( $is_write && 'write_false' === $this->fault ) { $this->last_error = ''; return false; }
			if ( $is_write && 'write_zero' === $this->fault ) { $this->last_error = ''; return 0; }
			if ( $is_write && 'write_throw' === $this->fault ) throw new RuntimeException( 'private fixture detail' );
			if ( $is_write && 'write_error' === $this->fault ) { $result = parent::query( $query ); $this->last_error = 'private fixture detail'; return $result; }
			if ( $is_write && 'write_string' === $this->fault ) { $result = parent::query( $query ); return (string) $result; }
			if ( $is_write && 'subtitle_retirement' === $this->fault && false !== strpos( (string) $query, "SET readiness_status = 'quarantined'" ) ) { $this->last_error = ''; return false; }
			return parent::query( $query );
		}
	}
	$original = $wpdb;
	$previous_user = get_current_user_id();
	$table = editorial_rehearsal_table( 'item_versions' );
	$items = editorial_rehearsal_table( 'items' );
	$service = new Free_Library_Media_Service( false );
	$seed = static function ( int $item, int $author, array $extra = array() ) use ( $original, $table ): int {
		$data = array_merge( array( 'item_id' => $item, 'author_id' => $author, 'file_type' => 'url', 'source_type' => 'url', 'source_value' => 'https://example.invalid/media', 'language_code' => 'en', 'variant_label' => '', 'version_role' => 'main', 'timeline_group' => 'original', 'readiness_status' => 'ready', 'source_hash' => hash( 'sha256', 'url:https://example.invalid/media' ), 'date_created' => '2026-10-02 12:00:00' ), $extra );
		editorial_rehearsal_assert( 1 === $original->insert( $table, $data ), 'Media seed failed.' );
		return (int) $original->insert_id;
	};
	$cases         = 0;
	$http_attempts = 0;
	$deny_http     = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'editorial_media_http_forbidden', 'Native media persistence requires no provider HTTP.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
	try {
		wp_set_current_user( $users['admin'] );
		$language_case_results  = array();
		$version_role_results   = array();
		$readiness_case_results = array();
			// Reject malformed records before a direct media query or an ordinary item mutation.
			$shape_item    = editorial_rehearsal_item( 'media-shape-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$shape_version = $seed( $shape_item, $users['admin'] );
			$shape_writer  = new Free_Library_Item_Write_Service();
		foreach ( array(
			array( 'opaque root', 'versions' ),
			array( array( (object) array( 'id' => $shape_version ) ), 'versions.0' ),
			array(
				array(
					array(
						'id'            => $shape_version,
						'variant_label' => 'Must not be written',
					),
					'opaque later record',
				),
				'versions.1',
			),
		) as list( $shape_input, $shape_path ) ) {
			$item_before    = editorial_rehearsal_row( $items, $shape_item );
			$version_before = editorial_rehearsal_row( $table, $shape_version );
			$cache_before   = get_option( 'free_library_public_cache_version', '' );
			$queries_before = $original->num_queries;
			$direct_result  = $service->save_versions( $shape_item, $shape_input );
			editorial_rehearsal_assert( $queries_before === $original->num_queries, 'Malformed direct media records reached a native database or storage-lock query.' );
			$write_result = $shape_writer->update_item(
				$shape_item,
				array(
					'title'    => 'Must not be written',
					'versions' => $shape_input,
				)
			);
			foreach ( array( $direct_result, $write_result ) as $shape_result ) {
				editorial_rehearsal_assert(
					is_wp_error( $shape_result ) && 'rest_invalid_versions' === $shape_result->get_error_code()
					&& array(
						'status'     => 400,
						'field_path' => $shape_path,
					) === $shape_result->get_error_data()
					&& 'Provide media versions as an array of records.' === $shape_result->get_error_message(),
					'Native malformed media admission did not return its exact finite error.'
				);
			}
			editorial_rehearsal_assert(
				editorial_rehearsal_row( $items, $shape_item ) === $item_before
				&& editorial_rehearsal_row( $table, $shape_version ) === $version_before
				&& get_option( 'free_library_public_cache_version', '' ) === $cache_before,
				'Malformed records changed native item/media rows or invalidated the public cache.'
			);
			++$cases;
		}

		foreach ( array( 'ok', 'read_false', 'read_error', 'write_false', 'write_zero', 'write_throw', 'write_error', 'write_string' ) as $mode ) {
			$id = editorial_rehearsal_item( 'media-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$version = $seed( $id, $users['admin'] );
			$db = new Editorial_Media_Persistence_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST );
			$db->set_prefix( $original->prefix ); $db->versions_table = $table; $db->fault = $mode;
			$db->suppress_errors( false ); $GLOBALS['wpdb'] = $db;
			try {
				$cache = 'media-fixture-preimage-' . bin2hex( random_bytes( 4 ) );
				update_option( 'free_library_public_cache_version', $cache, false );
				$writer = new Free_Library_Item_Write_Service();
				ob_start();
				try { $result = $writer->update_item( $id, array( 'title' => 'Metadata preceding media failure', 'versions' => array( array( 'id' => $version, 'variant_label' => 'Changed label' ) ) ) ); }
				finally { $printed = ob_get_clean(); }
				editorial_rehearsal_assert( '' === $printed && false === $db->suppress_errors, 'Media DB suppression leaked or was not restored.' );
				if ( 'ok' === $mode ) {
					editorial_rehearsal_assert( $id === $result && 'Changed label' === editorial_rehearsal_row( $table, $version )['variant_label'], 'Native media update did not persist.' );
					// Repeating the exact update exercises native affected-row zero.
					editorial_rehearsal_assert( true === $service->save_versions( $id, array( array( 'id' => $version, 'variant_label' => 'Changed label' ) ) ), 'Unchanged native media update failed.' );
				} else {
					editorial_rehearsal_assert( 'media_version_save_failed' === editorial_rehearsal_error( $result )['error_code'], 'Media fault did not propagate.' );
					editorial_rehearsal_assert( 'Metadata preceding media failure' === editorial_rehearsal_row( $items, $id )['title'] && (string) get_option( 'free_library_public_cache_version', '' ) !== $cache, 'Media partial save lost cache invalidation or prior metadata.' );
					editorial_rehearsal_assert( false === strpos( $result->get_error_message(), 'private fixture detail' ), 'Media error exposed SQL detail.' );
				}
				$cases++;
			} finally { $db->close(); $GLOBALS['wpdb'] = $original; }
		}
		$id = editorial_rehearsal_item( 'media-branches-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$url = array( 'source_type' => 'url', 'source_value' => 'https://example.invalid/branch', 'variant_label' => 'URL' );
		$youtube = array( 'source_type' => 'youtube', 'source_value' => 'fixture12345', 'variant_label' => 'Video' );
		editorial_rehearsal_assert( true === $service->save_versions( $id, array( $url, $youtube ) ) && true === $service->save_versions( $id, array( $url, $youtube ) ), 'Native URL/YouTube insert or dedup update failed.' );
		editorial_rehearsal_assert( 2 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $id ) ), 'URL/YouTube dedup duplicated rows.' ); $cases++;
		foreach ( array( 'main', 'dub', 'subtitle', 'transcript', 'translated_document' ) as $role ) {
			$item    = editorial_rehearsal_item( 'media-role-' . $role . '-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$source  = 'https://example.invalid/role-' . $role;
			$extra   = 'subtitle' === $role
				? array(
					'file_type'         => 'text/vtt',
					'source_type'       => 'local_file',
					'source_value'      => 'protected-local://role-' . $role . '.vtt',
					'original_filename' => 'role-' . $role . '.vtt',
					'source_hash'       => str_repeat( 'b', 64 ),
				)
				: array(
					'file_type'    => 'url',
					'source_type'  => 'url',
					'source_value' => $source,
				);
			$version = $seed( $item, $users['admin'], $extra );
			editorial_rehearsal_assert(
				true === $service->save_versions(
					$item,
					array(
						array(
							'id'           => $version,
							'version_role' => $role,
						),
					)
				),
				'Canonical version role update failed: ' . $role . '.'
			);
			$persisted = editorial_rehearsal_row( $table, $version );
			editorial_rehearsal_assert(
				$version === (int) $persisted['id']
				&& $item === (int) $persisted['item_id']
				&& $users['admin'] === (int) $persisted['author_id']
				&& $extra['source_type'] === $persisted['source_type']
				&& $extra['source_value'] === $persisted['source_value']
				&& 'ready' === $persisted['readiness_status']
				&& $role === $persisted['version_role'],
				'Canonical role persisted without changing identity, source, or readiness: ' . $role . '.'
			);
			$version_role_results[ $role ] = array(
				'id'           => $version,
				'version_role' => $role,
			);
			++$cases;
		}
		$item         = editorial_rehearsal_item( 'media-role-refused-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$version      = $seed( $item, $users['admin'] );
		$before       = editorial_rehearsal_row( $table, $version );
		$count_before = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $item ) );
		$error        = editorial_rehearsal_error(
			$service->save_versions(
				$item,
				array(
					array(
						'id'           => $version,
						'version_role' => 'translation',
					),
				)
			)
		);
		editorial_rehearsal_assert(
			'rest_invalid_version_role' === $error['error_code']
			&& 400 === $error['status']
			&& editorial_rehearsal_row( $table, $version ) === $before
			&& editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $item ) ) === $count_before,
			'Legacy translation role is refused without a persisted change.'
		);
		$version_role_results['translation_refused'] = array(
			'id'         => $version,
			'error_code' => $error['error_code'],
		);
		++$cases;
		foreach ( array( 'draft', 'superseded' ) as $readiness ) {
			$history = $seed( $id, $users['admin'], array( 'readiness_status' => $readiness ) );
			editorial_rehearsal_assert(
				true === $service->save_versions(
					$id,
					array(
						array(
							'id'               => $history,
							'readiness_status' => 'ready',
						),
					)
				),
				'Native retained ' . $readiness . ' update failed.'
			);
			$persisted = editorial_rehearsal_row( $table, $history );
			editorial_rehearsal_assert(
				$readiness === $persisted['readiness_status']
				&& $history === (int) $persisted['id']
				&& $id === (int) $persisted['item_id']
				&& $users['admin'] === (int) $persisted['author_id']
				&& 'url' === $persisted['source_type']
				&& 'https://example.invalid/media' === $persisted['source_value'],
				'Ordinary save retains exact server-managed ' . $readiness . ' state and row identity.'
			);
			$readiness_case_results[ 'same_item_' . $readiness ] = array(
				'id'               => $history,
				'readiness_status' => $persisted['readiness_status'],
			);
			++$cases;
		}
		$source_item = editorial_rehearsal_item( 'media-source-' . bin2hex( random_bytes( 4 ) ), $users['owner'], 'publish', 'public' );
		$source = $seed( $source_item, $users['owner'], array( 'source_metadata' => null, 'provider_managed' => 1 ) );
		$before = editorial_rehearsal_row( $table, $source );
		editorial_rehearsal_assert( true === $service->save_versions( $id, array( array( 'id' => $source ) ) ) && true === $service->save_versions( $id, array( array( 'id' => $source, 'variant_label' => 'Linked' ) ) ), 'Foreign reference insert/update failed.' );
		editorial_rehearsal_assert( $before === editorial_rehearsal_row( $table, $source ) && 1 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND source_version_id = %d AND provider_managed = 0 AND source_metadata IS NULL', $table, $id, $source ) ), 'Reference stole ownership, null metadata, or duplicated source.' ); $cases++;
		foreach ( array( 'draft', 'superseded' ) as $readiness ) {
			$source_item   = editorial_rehearsal_item( 'media-source-' . $readiness . '-' . bin2hex( random_bytes( 4 ) ), $users['owner'], 'publish', 'public' );
			$source        = $seed( $source_item, $users['owner'], array( 'readiness_status' => $readiness ) );
			$source_before = editorial_rehearsal_row( $table, $source );
			editorial_rehearsal_assert(
				true === $service->save_versions( $id, array( array( 'id' => $source ) ) ),
				'Native ' . $readiness . ' source reference insert failed.'
			);
			$reference_identity = $original->get_row(
				$original->prepare( 'SELECT id FROM %i WHERE item_id = %d AND source_version_id = %d AND version_role = %s AND language_code = %s AND timeline_group = %s ORDER BY id ASC LIMIT 2', $table, $id, $source, 'main', 'en', 'original' ),
				ARRAY_A
			);
			editorial_rehearsal_assert( is_array( $reference_identity ) && isset( $reference_identity['id'] ), 'Native ' . $readiness . ' reference could not be independently identified.' );
			$reference_id = (int) $reference_identity['id'];
			$reference    = editorial_rehearsal_row( $table, $reference_id );
			editorial_rehearsal_assert(
				$readiness === $reference['readiness_status']
				&& $reference_id === (int) $reference['id']
				&& $id === (int) $reference['item_id']
				&& $users['admin'] === (int) $reference['author_id']
				&& $source === (int) $reference['source_version_id']
				&& 'url' === $reference['source_type']
				&& 'https://example.invalid/media' === $reference['source_value']
				&& 0 === (int) $reference['provider_managed']
				&& editorial_rehearsal_row( $table, $source ) === $source_before
				&& (int) editorial_rehearsal_row( $items, $source_item )['author_id'] === $users['owner'],
				'Native ' . $readiness . ' reference preserves source state, ownership, and exact policy subjects.'
			);
			$original_date = $reference['date_created'];
			editorial_rehearsal_assert(
				true === $service->save_versions(
					$id,
					array(
						array(
							'id'            => $source,
							'variant_label' => 'Updated ' . $readiness,
						),
					)
				),
				'Native ' . $readiness . ' existing reference update failed.'
			);
			$reference = editorial_rehearsal_row( $table, $reference_id );
			editorial_rehearsal_assert(
				$readiness === $reference['readiness_status']
				&& 'Updated ' . $readiness === $reference['variant_label']
				&& $original_date === $reference['date_created']
				&& 1 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND source_version_id = %d', $table, $id, $source ) )
				&& editorial_rehearsal_row( $table, $source ) === $source_before,
				'Native ' . $readiness . ' reference update retains one row and source state.'
			);
			$readiness_case_results[ 'cross_item_' . $readiness ] = array(
				'source_id'        => $source,
				'reference_id'     => $reference_id,
				'readiness_status' => $readiness,
				'operations'       => array( 'insert', 'update' ),
			);
			$cases += 2;
		}
		editorial_rehearsal_assert( 1 === (int) $original->update( $table, array( 'version_role' => 'translation' ), array( 'id' => $source ) ), 'Malformed source-role test setup failed.' );
		$reference_count = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND source_version_id = %d', $table, $id, $source ) );
		$error           = editorial_rehearsal_error( $service->save_versions( $id, array( array( 'id' => $source ) ) ) );
		editorial_rehearsal_assert(
			'media_reference_source_changed' === $error['error_code']
			&& 409 === $error['status']
			&& editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND source_version_id = %d', $table, $id, $source ) ) === $reference_count
			&& 'translation' === editorial_rehearsal_row( $table, $source )['version_role'],
			'Invalid current source role refuses a foreign reference without mutation.'
		);
		editorial_rehearsal_assert( 1 === (int) $original->update( $table, array( 'version_role' => 'main' ), array( 'id' => $source ) ), 'Canonical source role restore failed.' );
		++$cases;
		wp_set_current_user( $users['owner'] );
		editorial_rehearsal_assert( 'rest_forbidden_version_reference' === editorial_rehearsal_error( $service->save_versions( $id, array( array( 'id' => $source ) ) ) )['error_code'], 'Ordinary owner gained foreign claim authority.' ); $cases++;
		$staged = $seed( 0, $users['owner'] );
		editorial_rehearsal_assert( true === $service->save_versions( $id, array( array( 'id' => $staged ) ) ) && $id === (int) editorial_rehearsal_row( $table, $staged )['item_id'], 'Native staged own claim failed.' ); $cases++;
		editorial_rehearsal_assert( 'media_version_not_found' === editorial_rehearsal_error( $service->save_versions( $id, array( array( 'id' => 999999999 ) ) ) )['error_code'] && 'media_version_not_found' === editorial_rehearsal_error( $service->assert_private_version_claims_safe( $id, array( array( 'id' => 999999999 ) ) ) )['error_code'], 'Missing positive version was skipped.' ); $cases++;
		wp_set_current_user( $users['admin'] );
		$subtitle = array( 'file_type' => 'text/vtt', 'source_type' => 'local_file', 'source_value' => 'protected-local://fixture.vtt', 'original_filename' => 'fixture.vtt', 'source_hash' => str_repeat( 'a', 64 ), 'version_role' => 'subtitle' );
		$older = $seed( $id, $users['admin'], $subtitle ); $kept = $seed( $id, $users['admin'], $subtitle );
		editorial_rehearsal_assert( true === $service->save_versions( $id, array( array( 'id' => $kept, 'version_role' => 'subtitle' ) ) ) && 'quarantined' === editorial_rehearsal_row( $table, $older )['readiness_status'], 'Canonical-ready subtitle DB retirement failed.' ); $cases++;
		$another = $seed( $id, $users['admin'], $subtitle );
		$db = new Editorial_Media_Persistence_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ); $db->set_prefix( $original->prefix ); $db->versions_table = $table; $db->fault = 'subtitle_retirement'; $GLOBALS['wpdb'] = $db;
		try { editorial_rehearsal_assert( 'media_version_save_failed' === editorial_rehearsal_error( $service->save_versions( $id, array( array( 'id' => $another, 'version_role' => 'subtitle' ) ) ) )['error_code'], 'Canonical retirement false reported success.' ); $cases++; }
		finally { $db->close(); $GLOBALS['wpdb'] = $original; }
		// Establish a stale empty RR snapshot, then commit the candidate elsewhere.
		$tx_item = editorial_rehearsal_item( 'media-current-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$db = new Editorial_Media_Persistence_WPDB( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ); $db->set_prefix( $original->prefix ); $db->versions_table = $table; $GLOBALS['wpdb'] = $db;
		try {
			editorial_rehearsal_assert( false !== $db->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' ) && false !== $db->query( 'START TRANSACTION' ), 'Media caller transaction failed.' );
			editorial_rehearsal_assert( 0 === (int) $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $tx_item ) ), 'Media snapshot was not initially empty.' );
			$committed = $seed( $tx_item, $users['admin'] );
			editorial_rehearsal_assert( 0 === (int) $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $tx_item ) ), 'Media stale snapshot was not established.' );
			editorial_rehearsal_assert( true === $service->save_versions( $tx_item, array( array( 'id' => $committed, 'variant_label' => 'Caller pending label' ) ) ) && true === Free_Library_Transaction_State::is_active( $db ), 'Current media proof failed or took caller transaction ownership.' );
			editorial_rehearsal_assert( '' === $original->get_row( $original->prepare( 'SELECT variant_label FROM %i WHERE id = %d', $table, $committed ), ARRAY_A )['variant_label'], 'Media repair unexpectedly committed caller changes.' );
			editorial_rehearsal_assert( false !== $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ) && '' === $original->get_row( $original->prepare( 'SELECT variant_label FROM %i WHERE id = %d', $table, $committed ), ARRAY_A )['variant_label'], 'Caller rollback lost independent version commit.' ); $cases++;
		} finally { if ( true === Free_Library_Transaction_State::is_active( $db ) ) $db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' ); $db->close(); $GLOBALS['wpdb'] = $original; }
		$language_cases = array(
			array(
				'name'     => 'same_item_null_omitted',
				'stored'   => null,
				'payload'  => array(),
				'expected' => null,
			),
			array(
				'name'     => 'same_item_null_canonical_null',
				'stored'   => null,
				'payload'  => array( 'language_code' => null ),
				'expected' => null,
			),
			array(
				'name'     => 'same_item_de_omitted',
				'stored'   => 'de',
				'payload'  => array(),
				'expected' => 'de',
			),
			array(
				'name'     => 'same_item_en_canonical_null',
				'stored'   => 'en',
				'payload'  => array( 'language_code' => null ),
				'expected' => null,
			),
			array(
				'name'     => 'same_item_explicit_DE',
				'stored'   => null,
				'payload'  => array( 'language_code' => 'DE' ),
				'expected' => 'de',
			),
		);
		foreach ( $language_cases as $case ) {
			$item = editorial_rehearsal_item( 'media-language-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			editorial_rehearsal_assert( 1 === (int) $original->update( $items, array( 'language_code' => 'fr' ), array( 'id' => $item ) ), 'Language case item did not receive its target language.' );
			$version = $seed(
				$item,
				$users['admin'],
				array(
					'file_type'     => 'url',
					'language_code' => $case['stored'],
				)
			);
			editorial_rehearsal_assert( true === $service->save_versions( $item, array( array_merge( array( 'id' => $version ), $case['payload'] ) ) ), 'Native same-item language save failed: ' . $case['name'] . '.' );
			$persisted = editorial_rehearsal_row( $table, $version );
			editorial_rehearsal_assert(
				$version === (int) $persisted['id']
				&& $item === (int) $persisted['item_id']
				&& $users['admin'] === (int) $persisted['author_id']
				&& 'url' === $persisted['file_type']
				&& 'url' === $persisted['source_type']
				&& 'https://example.invalid/media' === $persisted['source_value']
				&& 'main' === $persisted['version_role']
				&& 'ready' === $persisted['readiness_status']
				&& $case['expected'] === $persisted['language_code'],
				'Native same-item language case changed identity/source/readiness or stored the wrong language: ' . $case['name'] . '.'
			);
			$language_case_results[ $case['name'] ] = array(
				'id'            => $version,
				'language_code' => $case['expected'],
			);
			++$cases;
		}
		foreach (
			array(
				array(
					'name'    => 'same_item_legacy_DE',
					'stored'  => 'en',
					'payload' => array( 'language' => 'DE' ),
				),
				array(
					'name'    => 'same_item_canonical_null_legacy_DE',
					'stored'  => 'en',
					'payload' => array(
						'language_code' => null,
						'language'      => 'DE',
					),
				),
			) as $case
		) {
			$item         = editorial_rehearsal_item( 'media-language-refused-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$version      = $seed(
				$item,
				$users['admin'],
				array(
					'file_type'     => 'url',
					'language_code' => $case['stored'],
				)
			);
			$before       = editorial_rehearsal_row( $table, $version );
			$count_before = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $item ) );
			$error        = editorial_rehearsal_error( $service->save_versions( $item, array( array_merge( array( 'id' => $version ), $case['payload'] ) ) ) );
			editorial_rehearsal_assert(
				'rest_legacy_version_language_input' === $error['error_code']
				&& 400 === $error['status']
				&& editorial_rehearsal_row( $table, $version ) === $before
				&& editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $item ) ) === $count_before,
				'Native retired version-language input is refused without writes: ' . $case['name'] . '.'
			);
			$language_case_results[ $case['name'] ] = array(
				'id'         => $version,
				'error_code' => $error['error_code'],
			);
			++$cases;
		}
		$item = editorial_rehearsal_item( 'media-language-staged-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		editorial_rehearsal_assert( 1 === (int) $original->update( $items, array( 'language_code' => 'fr' ), array( 'id' => $item ) ), 'Staged language control item did not receive its target language.' );
		$staged = $seed(
			0,
			$users['admin'],
			array(
				'file_type'     => 'url',
				'language_code' => null,
			)
		);
		editorial_rehearsal_assert( true === $service->save_versions( $item, array( array( 'id' => $staged ) ) ), 'Native staged NULL-language claim failed.' );
		$persisted = editorial_rehearsal_row( $table, $staged );
		editorial_rehearsal_assert(
			$staged === (int) $persisted['id']
			&& $item === (int) $persisted['item_id']
			&& $users['admin'] === (int) $persisted['author_id']
			&& 'url' === $persisted['source_type']
			&& 'https://example.invalid/media' === $persisted['source_value']
			&& 'main' === $persisted['version_role']
			&& 'ready' === $persisted['readiness_status']
			&& 'fr' === $persisted['language_code'],
			'Native staged NULL-language claim did not use the target-language fallback.'
		);
		$language_case_results['staged_null_omitted'] = array(
			'id'            => $staged,
			'language_code' => 'fr',
		);
		++$cases;
		$item = editorial_rehearsal_item( 'media-language-new-url-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		editorial_rehearsal_assert( 1 === (int) $original->update( $items, array( 'language_code' => 'fr' ), array( 'id' => $item ) ), 'New URL language control item did not receive its target language.' );
		$new_source = 'https://example.invalid/language-null-new';
		editorial_rehearsal_assert(
			true === $service->save_versions(
				$item,
				array(
					array(
						'source_type'   => 'url',
						'source_value'  => $new_source,
						'language_code' => null,
					),
				)
			),
			'Native new URL NULL-language save failed.'
		);
		$created = $original->get_row(
			$original->prepare( 'SELECT id FROM %i WHERE item_id = %d AND source_type = %s AND source_value = %s AND version_role = %s LIMIT 2', $table, $item, 'url', $new_source, 'main' ),
			ARRAY_A
		);
		editorial_rehearsal_assert( is_array( $created ) && isset( $created['id'] ) && (int) $created['id'] > 0, 'Native new URL version could not be independently identified.' );
		$new_version = (int) $created['id'];
		$persisted   = editorial_rehearsal_row( $table, $new_version );
		editorial_rehearsal_assert(
			$item === (int) $persisted['item_id']
			&& $users['admin'] === (int) $persisted['author_id']
			&& 'url' === $persisted['file_type']
			&& 'url' === $persisted['source_type']
			&& $new_source === $persisted['source_value']
			&& 'main' === $persisted['version_role']
			&& 'ready' === $persisted['readiness_status']
			&& 'fr' === $persisted['language_code']
			&& 1 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d AND source_type = %s AND source_value = %s AND version_role = %s', $table, $item, 'url', $new_source, 'main' ) ),
			'Native new URL NULL-language input did not store one target-language row.'
		);
		$language_case_results['new_url_canonical_null'] = array(
			'id'            => $new_version,
			'language_code' => 'fr',
		);
		++$cases;
		$references          = editorial_rehearsal_cross_item_references( $users, $seed );
		$subtitle_references = editorial_rehearsal_subtitle_reference_completion( $users );
	} finally {
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
	}
	editorial_rehearsal_assert( 0 === $http_attempts, 'Native media persistence attempted WordPress HTTP.' );
	return array(
		'reference_coordination'       => $references,
		'subtitle_references'          => $subtitle_references,
		'language_cases'               => $language_case_results,
		'version_role_cases'           => $version_role_results,
		'readiness_cases'              => $readiness_case_results,
		'cases'                        => $cases,
		'real_wpdb'                    => true,
		'provider_io'                  => false,
		'http_attempts'                => $http_attempts,
		'earlier_metadata_retained'    => true,
		'cache_invalidated_on_failure' => true,
		'stale_snapshot_current_read'  => true,
		'caller_transaction_retained'  => true,
		'whole_form_atomic'            => false,
	);
}

/**
 * Verify ordinary saves use canonical media without retired item media columns.
 *
 * @param array $users Disposable fixture principals.
 * @return array Measured cases and evidence limits.
 * @throws RuntimeException When a fixture invariant fails.
 */
function editorial_rehearsal_canonical_only_save( array $users ): array {
	global $wpdb;
	$original                  = $wpdb;
	$previous_user             = get_current_user_id();
	$items                     = editorial_rehearsal_table( 'items' );
	$versions                  = editorial_rehearsal_table( 'item_versions' );
	$writer                    = new Free_Library_Item_Write_Service();
	$item_media_columns_absent = static function ( array $row ): bool {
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
		return array() === array_intersect_key( $row, $retired_fields );
	};
	$read_versions             = static function ( int $item_id ) use ( $original, $versions ): array {
		$sql = $original->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id ASC', $versions, $item_id );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read exact synthetic versions around the native item save.
		$rows = $original->get_results( $sql, ARRAY_A );
		editorial_rehearsal_assert( '' === (string) $original->last_error && is_array( $rows ), 'Canonical version snapshot failed.' );
		return $rows;
	};
	$seed_item                 = static function ( string $slug ) use ( $users, $items, $item_media_columns_absent ): int {
		$item_id = editorial_rehearsal_item( $slug, $users['admin'], 'draft', 'private' );
		$row     = editorial_rehearsal_row( $items, $item_id );
		editorial_rehearsal_assert( $item_media_columns_absent( $row ), 'New item row exposes retired item media columns.' );
		return $item_id;
	};
	$seed_version              = static function ( int $item_id, string $role ) use ( $users, $original, $versions ): int {
		$is_caption   = 'subtitle' === $role;
		$source_type  = $is_caption ? 'local_file' : 'url';
		$source_value = $is_caption
			? 'protected-local://fixture/canonical-caption-' . $item_id . '.vtt'
			: 'https://example.invalid/canonical-main-' . $item_id . '.pdf';
		$data         = array(
			'item_id'             => $item_id,
			'author_id'           => $users['admin'],
			'file_type'           => $is_caption ? 'text/vtt' : 'url',
			'source_type'         => $source_type,
			'source_value'        => $source_value,
			'is_encrypted'        => 0,
			'original_filename'   => $is_caption ? 'canonical-caption-' . $item_id . '.vtt' : 'canonical-main-' . $item_id . '.pdf',
			'language_code'       => $is_caption ? 'fr' : 'en',
			'variant_label'       => $is_caption ? 'Canonical caption fixture' : 'Canonical main fixture',
			'version_role'        => $role,
			'is_primary'          => 1,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'source_metadata'     => '{}',
			'readiness_status'    => 'ready',
			'playback_compatible' => 0,
			'provider_managed'    => 0,
			'source_hash'         => hash( 'sha256', $source_type . ':' . $source_value ),
			'date_created'        => '2026-10-11 12:00:00',
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Insert synthetic canonical media without provider or filesystem I/O.
		editorial_rehearsal_assert( 1 === $original->insert( $versions, $data ), 'Synthetic canonical version seed failed.' );
		return (int) $original->insert_id;
	};
	$save_title                = static function ( int $item_id, string $title, array $extra = array() ) use ( $writer, $items ): array {
		$before = editorial_rehearsal_row( $items, $item_id );
		$data   = array_merge(
			array(
				'title'             => $title,
				'visibility'        => 'private',
				'status'            => 'draft',
				'expected_revision' => (int) $before['content_revision'],
			),
			$extra
		);
		$result = $writer->update_item( $item_id, $data );
		return array( $result, $before, editorial_rehearsal_row( $items, $item_id ) );
	};

	editorial_rehearsal_assert( $original instanceof wpdb, 'Canonical-only save requires the real WordPress database connection.' );
	try {
		wp_set_current_user( $users['admin'] );

		$without_media   = $seed_item( 'canonical-only-no-media-' . bin2hex( random_bytes( 4 ) ) );
		$versions_before = $read_versions( $without_media );
		$before          = editorial_rehearsal_row( $items, $without_media );
		editorial_rehearsal_assert( array() === $versions_before, 'The no-canonical-media case unexpectedly has a version.' );
		list( $result, $write_before, $after ) = $save_title( $without_media, 'Canonical metadata update without media' );
		editorial_rehearsal_assert(
			$without_media === $result
			&& $before === $write_before
			&& 'Canonical metadata update without media' === $after['title']
			&& (int) $before['content_revision'] + 1 === (int) $after['content_revision']
			&& $item_media_columns_absent( $after )
			&& $versions_before === $read_versions( $without_media ),
			'Metadata save changed the retired item schema or created media without canonical media.'
		);

		$with_media      = $seed_item( 'canonical-only-with-media-' . bin2hex( random_bytes( 4 ) ) );
		$main_id         = $seed_version( $with_media, 'main' );
		$caption_id      = $seed_version( $with_media, 'subtitle' );
		$before          = editorial_rehearsal_row( $items, $with_media );
		$versions_before = $read_versions( $with_media );
		$main_tuple      = array(
			'version_role' => $versions_before[0]['version_role'] ?? null,
			'source_type'  => $versions_before[0]['source_type'] ?? null,
			'source_value' => $versions_before[0]['source_value'] ?? null,
		);
		$caption_tuple   = array(
			'version_role' => $versions_before[1]['version_role'] ?? null,
			'source_type'  => $versions_before[1]['source_type'] ?? null,
			'source_value' => $versions_before[1]['source_value'] ?? null,
		);
		editorial_rehearsal_assert(
			2 === count( $versions_before )
			&& $main_id === (int) $versions_before[0]['id']
			&& $caption_id === (int) $versions_before[1]['id']
			&& array(
				'version_role' => 'main',
				'source_type'  => 'url',
				'source_value' => 'https://example.invalid/canonical-main-' . $with_media . '.pdf',
			) === $main_tuple
			&& array(
				'version_role' => 'subtitle',
				'source_type'  => 'local_file',
				'source_value' => 'protected-local://fixture/canonical-caption-' . $with_media . '.vtt',
			) === $caption_tuple,
			'Canonical main/caption source tuples or version identities were not seeded exactly.'
		);
		list( $result, $write_before, $after ) = $save_title( $with_media, 'Canonical metadata update with media' );
		editorial_rehearsal_assert(
			$with_media === $result
			&& $before === $write_before
			&& 'Canonical metadata update with media' === $after['title']
			&& (int) $before['content_revision'] + 1 === (int) $after['content_revision']
			&& $item_media_columns_absent( $after )
			&& $versions_before === $read_versions( $with_media ),
			'Metadata save reintroduced retired item media columns or changed canonical versions.'
		);

		$incoming_item                         = $seed_item( 'canonical-only-incoming-values-' . bin2hex( random_bytes( 4 ) ) );
		$before                                = editorial_rehearsal_row( $items, $incoming_item );
		$versions_before                       = $read_versions( $incoming_item );
		$replacement                           = array(
			'source_type'           => 'replacement_fixture',
			'source_value'          => 'fixture://replacement/' . $incoming_item . '/main.pdf',
			'is_encrypted'          => 0,
			'original_filename'     => 'replacement-' . $incoming_item . '.pdf',
			'subtitle_source_type'  => 'replacement_fixture',
			'subtitle_source_value' => 'fixture://replacement/' . $incoming_item . '/captions.vtt',
			'subtitle_language'     => 'de',
		);
		list( $result, $write_before, $after ) = $save_title( $incoming_item, 'Retired item media input refused', $replacement );
		editorial_rehearsal_assert(
			array(
				'error_code' => 'rest_legacy_media_input',
				'status'     => 400,
			) === editorial_rehearsal_error( $result )
			&& 'source_type' === $result->get_error_data()['field_path']
			&& $before === $write_before
			&& $before === $after
			&& $item_media_columns_absent( $after )
			&& array() === $versions_before
			&& $versions_before === $read_versions( $incoming_item ),
			'Retired item media input did not refuse before metadata, revision or canonical media changes.'
		);

		$canonical_source = 'https://example.invalid/canonical-only-create-' . bin2hex( random_bytes( 4 ) ) . '.pdf';
		$created          = $writer->create_item(
			array(
				'title'      => 'Canonical-only create',
				'visibility' => 'private',
				'status'     => 'draft',
				'versions'   => array(
					array(
						'source_type'   => 'url',
						'source_value'  => $canonical_source,
						'language_code' => 'en',
						'version_role'  => 'main',
						'is_primary'    => 1,
					),
				),
			)
		);
		editorial_rehearsal_assert( is_int( $created ) && $created > 0, 'Canonical media create did not return a new item ID.' );
		$created_row      = editorial_rehearsal_row( $items, $created );
		$created_versions = $read_versions( $created );
		editorial_rehearsal_assert(
			'Canonical-only create' === $created_row['title']
			&& $users['admin'] === (int) $created_row['author_id']
			&& 1 === (int) $created_row['content_revision']
			&& $item_media_columns_absent( $created_row )
			&& 1 === count( $created_versions )
			&& 'url' === $created_versions[0]['source_type']
			&& $canonical_source === $created_versions[0]['source_value']
			&& 'main' === $created_versions[0]['version_role'],
			'Canonical create did not retain its version without retired item media columns.'
		);
	} finally {
		wp_set_current_user( $previous_user );
	}

	return array(
		'cases'                                    => 4,
		'real_wpdb'                                => true,
		'provider_io'                              => false,
		'filesystem_io'                            => false,
		'retired_item_media_absent'                => true,
		'canonical_media_unchanged'                => true,
		'retired_item_media_input_refused'         => true,
		'canonical_create_without_retired_columns' => true,
	);
}

/**
 * Native canonical media selection, admission and transaction ownership.
 *
 * @param array $users Disposable fixture principals.
 * @return array Measured cases and evidence limits.
 * @throws RuntimeException When a fixture invariant fails.
 */
function editorial_rehearsal_youtube_projection( array $users ): array {
	global $wpdb;
	$original                  = $wpdb;
	$previous_user             = get_current_user_id();
	$table                     = editorial_rehearsal_table( 'item_versions' );
	$items                     = editorial_rehearsal_table( 'items' );
	$bindings                  = editorial_rehearsal_table( 'youtube_caption_bindings' );
	$service                   = new Free_Library_Media_Service( false );
	$connect                   = static function () use ( $original, $table, $items ) {
		$db = new class( DB_USER, DB_PASSWORD, DB_NAME, DB_HOST ) extends wpdb {
			/**
			 * Fixed versions table.
			 *
			 * @var string
			 */
			public string $versions_table = '';
			/**
			 * Fixed catalogue table.
			 *
			 * @var string
			 */
			public string $items_table = '';
			/**
			 * Active fixture fault.
			 *
			 * @var string
			 */
			public string $fault = '';
			/**
			 * Observed transaction controls.
			 *
			 * @var array
			 */
			public array $transaction_commands = array();
			/**
			 * Unexpected item alias-write results.
			 *
			 * @var array
			 */
			public array $alias_write_results = array();
			/**
			 * Canonical candidate reads in this save attempt.
			 *
			 * @var int
			 */
			public int $candidate_reads = 0;
			/**
			 * Actual canonical query rows, or NULL for an injected failed read.
			 *
			 * @var array
			 */
			public array $candidate_rows = array();
			/**
			 * Whether each observed canonical query retained row locks.
			 *
			 * @var array
			 */
			public array $candidate_locking = array();
			/**
			 * Catalogue/media DML census.
			 *
			 * @var int
			 */
			public int $item_media_writes = 0;
			/**
			 * Primary writes never supply the retired alias key.
			 *
			 * @var bool
			 */
			public bool $primary_alias_safe = true;
			/**
			 * Observe item writes without supplying retired alias fields.
			 *
			 * @param string $table Fixed table.
			 * @param array  $data Write fields.
			 * @param array  $where Fixed predicate.
			 * @param mixed  $format Existing wpdb formats.
			 * @param mixed  $where_format Existing wpdb predicate formats.
			 * @return mixed Actual write result.
			 * @phpstan-impure
			 */
			public function update( $table, $data, $where, $format = null, $where_format = null ) {
				if ( $table === $this->items_table ) {
					$this->primary_alias_safe = $this->primary_alias_safe && ! array_key_exists( 'youtube_id', $data );
				}
				$result = parent::update( $table, $data, $where, $format, $where_format );
				if ( $table === $this->items_table && array_key_exists( 'youtube_id', $data ) ) {
					$this->alias_write_results[] = $result;
				}
				return $result;
			}
			/**
			 * Observe DML and transaction controls on the real connection.
			 *
			 * @param mixed $query Existing wpdb SQL input.
			 * @return mixed Actual or fault-injected query result.
			 * @phpstan-impure
			 */
			public function query( $query ) {
				$sql = ltrim( (string) $query );
				if ( preg_match( '/^(START TRANSACTION|COMMIT|ROLLBACK)/', $sql ) ) {
					$this->transaction_commands[] = $sql;
				}
				if ( 'probe_unknown' === $this->fault && 0 === strpos( $sql, 'SAVEPOINT free_library_command_guard_' ) ) {
					$this->last_error = '';
					return false; }
				$candidate = ! str_contains( $sql, 'CAST(source_value AS BINARY)' ) && 0 === strpos( $sql, 'SELECT' ) && false !== strpos( $sql, $this->versions_table ) && false !== strpos( $sql, 'ORDER BY is_primary DESC' );
				if ( $candidate ) {
					++$this->candidate_reads;
					$this->candidate_locking[] = str_contains( $sql, 'FOR UPDATE' );
				}
				if ( preg_match( '/^(INSERT|UPDATE|DELETE|REPLACE)\b/i', $sql ) && ( str_contains( $sql, $this->items_table ) || str_contains( $sql, $this->versions_table ) ) ) {
					++$this->item_media_writes;
				}
				$post_metadata_candidate_fault = $candidate && 2 === $this->candidate_reads && in_array( $this->fault, array( 'read_false', 'read_error' ), true );
				$preimage_candidate_fault      = $candidate && 1 === $this->candidate_reads && in_array( $this->fault, array( 'preimage_read_false', 'preimage_read_error' ), true );
				if (
					( $post_metadata_candidate_fault && 'read_false' === $this->fault )
					|| ( $preimage_candidate_fault && 'preimage_read_false' === $this->fault )
				) {
					$this->candidate_rows[] = null;
					$this->last_error       = '';
					return false; }
				if (
					( $post_metadata_candidate_fault && 'read_error' === $this->fault )
					|| ( $preimage_candidate_fault && 'preimage_read_error' === $this->fault )
				) {
					$this->candidate_rows[] = null;
					$this->last_error       = 'private fixture detail';
					return 0; }
				$result = parent::query( $query );
				if ( $candidate ) {
					// Copy observed rows without another query or changes to wpdb result/diagnostic cells.
					$this->candidate_rows[] = false === $result || '' !== $this->last_error ? null : array_map( 'get_object_vars', $this->last_result );
				}
				return $result;
			}
		};
		$db->set_prefix( $original->prefix );
		$db->versions_table = $table;
		$db->items_table    = $items;
		return $db;
	};
	$scheduled_subtitle_events = static function ( int $item_id ): int {
		$hook  = 'free_library_sync_youtube_subtitles_action';
		$args  = array( $item_id, 0 );
		$count = 0;
		if ( function_exists( 'as_get_scheduled_actions' ) ) {
			$actions = as_get_scheduled_actions(
				array(
					'hook'     => $hook,
					'args'     => $args,
					'group'    => 'free-library',
					'status'   => 'pending',
					'per_page' => 20,
				)
			);
			if ( ! is_array( $actions ) ) {
				return -1;
			}
			$count += count( $actions );
		} elseif ( function_exists( 'as_next_scheduled_action' ) ) {
			$count += false === as_next_scheduled_action( $hook, $args, 'free-library' ) ? 0 : 1;
		} elseif ( function_exists( 'as_schedule_single_action' ) ) {
			// An Action Scheduler writer without a read API cannot prove this fixture's queue postcondition.
			return -1;
		}
		foreach ( _get_cron_array() as $events ) {
			if ( ! isset( $events[ $hook ] ) ) {
				continue;
			}
			foreach ( $events[ $hook ] as $event ) {
				if ( $event['args'] === $args ) {
					++$count;
				}
			}
		}
		return $count;
	};
	$run_writer_update         = static function ( int $item_id, array $payload, string $fault = '' ) use ( $connect, $original ): array {
		$db        = $connect();
		$db->fault = $fault;
		$db->suppress_errors( false );
		$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind the selected disposable observer around one real writer call.
		try {
			$result = ( new Free_Library_Item_Write_Service() )->update_item( $item_id, $payload );
			editorial_rehearsal_assert( $db->primary_alias_safe && array() === $db->alias_write_results, 'Ordinary item save supplied a retired alias key.' );
			return array(
				'result'              => $result,
				'candidate_reads'     => $db->candidate_reads,
				'item_media_writes'   => $db->item_media_writes,
				'alias_write_results' => $db->alias_write_results,
				'candidate_rows'      => $db->candidate_rows,
				'candidate_locking'   => $db->candidate_locking,
				'primary_alias_safe'  => $db->primary_alias_safe,
				'suppress_errors'     => $db->suppress_errors,
			);
		} finally {
			$db->close();
			$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the bootstrap connection after the isolated writer call.
		}
	};
	$assert_candidates         = static function ( array $rows, array $expected, string $context ): void {
		$identities = array_map(
			static function ( $read ) {
				if ( null === $read || array() === $read ) {
					return $read;
				}
				editorial_rehearsal_assert( 1 === count( $read ), 'Canonical observer returned more than one selected row.' );
				return array( (int) $read[0]['id'], $read[0]['source_value'] );
			},
			$rows
		);
		editorial_rehearsal_assert( $expected === $identities, $context );
	};
	$seed                      = static function ( int $item, array $extra = array() ) use ( $original, $table, $users ): int {
		$data = array_merge(
			array(
				'item_id'          => $item,
				'author_id'        => $users['admin'],
				'file_type'        => 'youtube',
				'source_type'      => 'youtube',
				'source_value'     => 'fixture12345',
				'language_code'    => 'en',
				'version_role'     => 'main',
				'timeline_group'   => 'original',
				'readiness_status' => 'ready',
				'is_primary'       => 0,
				'provider_managed' => 0,
				'source_hash'      => hash( 'sha256', 'youtube:fixture12345' ),
				'date_created'     => '2026-10-02 12:00:00',
			),
			$extra
		);
		editorial_rehearsal_assert( 1 === $original->insert( $table, $data ), 'YouTube seed failed.' );
		return (int) $original->insert_id;
	};
	$cases                     = 0;
	$http_attempts             = 0;
	$deny_http                 = static function () use ( &$http_attempts ) {
		++$http_attempts;
		return new WP_Error( 'fixture_http_forbidden', 'Provider I/O is unavailable in this fixture.' );
	};
	add_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
	try {
		wp_set_current_user( $users['admin'] );
		editorial_rehearsal_assert( 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i', $bindings ) ), 'Provider-free projection fixture requires no caption bindings.' );
		foreach ( array( 'ok', 'read_false', 'read_error' ) as $mode ) {
			$id         = editorial_rehearsal_item( 'youtube-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$version_id = $seed( $id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Capture the exact synthetic media preimage independently of the writer connection.
			$version_preimage = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id', $table, $id ), ARRAY_A );
			$db               = $connect();
			$db->fault        = $mode;
			$db->suppress_errors( false );
			$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Observe one real writer call on its disposable connection.
			try {
				$cache = 'youtube-preimage-' . bin2hex( random_bytes( 4 ) );
				update_option( 'free_library_public_cache_version', $cache, false );
				ob_start();
				try {
					$result = ( new Free_Library_Item_Write_Service() )->update_item( $id, array( 'title' => 'Metadata preceding projection' ) );
				} finally {
					$printed = ob_get_clean();
				}
				editorial_rehearsal_assert( '' === $printed && false === $db->suppress_errors && $db->primary_alias_safe && array() === $db->alias_write_results && 2 === $db->candidate_reads && array( false, true ) === $db->candidate_locking, 'Canonical suppression, read count, locking, or alias omission failed.' );
				$assert_candidates( $db->candidate_rows, array( array( $version_id, 'fixture12345' ), 'ok' === $mode ? array( $version_id, 'fixture12345' ) : null ), 'Canonical observer lost the preimage or post-write read result.' );
				$row = editorial_rehearsal_row( $items, $id );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare every canonical column after metadata-only success or partial failure.
				$version_after = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id', $table, $id ), ARRAY_A );
				editorial_rehearsal_assert( $version_preimage === $version_after && 0 === $scheduled_subtitle_events( $id ), 'Metadata-only save changed canonical rows or queued subtitle work.' );
				if ( 'ok' === $mode ) {
					editorial_rehearsal_assert( $id === $result, 'Native canonical metadata save failed.' );
					$repeated_result = ( new Free_Library_Item_Write_Service() )->update_item( $id, array( 'title' => 'Metadata preceding projection' ) );
					// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Repeated metadata saves must preserve every canonical version column too.
					$version_repeated = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id', $table, $id ), ARRAY_A );
					editorial_rehearsal_assert( $id === $repeated_result && $db->primary_alias_safe && array() === $db->alias_write_results && 4 === $db->candidate_reads && array( false, true, false, true ) === $db->candidate_locking && $version_preimage === $version_repeated && 0 === $scheduled_subtitle_events( $id ), 'Repeated canonical metadata save changed versions, wrote an alias, or queued subtitle work.' );
					$assert_candidates( $db->candidate_rows, array_fill( 0, 4, array( $version_id, 'fixture12345' ) ), 'Repeated metadata save selected a different canonical identity.' );
				} else {
					editorial_rehearsal_assert(
						array(
							'error_code' => 'media_compatibility_save_failed',
							'status'     => 500,
						) === editorial_rehearsal_error( $result ),
						'Canonical read fault reported success.'
					);
					editorial_rehearsal_assert( 'Metadata preceding projection' === $row['title'], 'Canonical read fault lost expected partial metadata state.' );
					$actual_cache = (string) get_option( 'free_library_public_cache_version', '' );
					editorial_rehearsal_assert( $cache !== $actual_cache && false === strpos( $result->get_error_message(), 'private fixture detail' ), 'Canonical read failure cache or redaction failed.' );
				}
				++$cases;
			} finally {
				$db->close();
				$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the independent bootstrap connection after the observed writer call.
			}
		}
		foreach ( array( 'preimage_read_false', 'preimage_read_error' ) as $mode ) {
			$id = editorial_rehearsal_item( 'youtube-preimage-fault-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
			$seed( $id );
			$item_preimage = editorial_rehearsal_row( $items, $id );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Capture every version column before injecting a first-read failure.
			$version_preimage = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id', $table, $id ), ARRAY_A );
			$cache            = 'youtube-preimage-fault-' . bin2hex( random_bytes( 4 ) );
			update_option( 'free_library_public_cache_version', $cache, false );
			$scheduled_before = $scheduled_subtitle_events( $id );
			$db               = $connect();
			$db->fault        = $mode;
			$db->suppress_errors( false );
			$GLOBALS['wpdb'] = $db; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Use the selected disposable observer while injecting the preimage read fault.
			try {
				ob_start();
				try {
					$result = ( new Free_Library_Item_Write_Service() )->update_item( $id, array( 'title' => 'Must not persist preimage failure' ) );
				} finally {
					$printed = ob_get_clean();
				}
				editorial_rehearsal_assert(
					array(
						'error_code' => 'media_compatibility_save_failed',
						'status'     => 500,
					) === editorial_rehearsal_error( $result )
					&& '' === $printed
					&& false === $db->suppress_errors
					&& 1 === $db->candidate_reads
					&& 0 === $db->item_media_writes
					&& array() === $db->alias_write_results
					&& $db->primary_alias_safe
					&& false === strpos( $result->get_error_message(), 'private fixture detail' ),
					'Canonical preimage fault was not finite, redacted, and write-free.'
				);
				$assert_candidates( $db->candidate_rows, array( null ), 'Failed canonical preimage recorded invented result rows.' );
				editorial_rehearsal_assert( array( false ) === $db->candidate_locking, 'Canonical preimage unexpectedly acquired row locks.' );
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Independently compare the complete committed media preimage after refusal.
				$version_after   = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id', $table, $id ), ARRAY_A );
				$item_after      = editorial_rehearsal_row( $items, $id );
				$actual_cache    = get_option( 'free_library_public_cache_version', '' );
				$scheduled_after = $scheduled_subtitle_events( $id );
				editorial_rehearsal_assert(
					$item_preimage === $item_after
					&& $version_preimage === $version_after
					&& $cache === $actual_cache
					&& 0 === $scheduled_before
					&& $scheduled_before === $scheduled_after,
					'Canonical preimage fault changed item/media rows, cache, or subtitle schedule.'
				);
				++$cases;
			} finally {
				$db->close();
				$GLOBALS['wpdb'] = $original; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Restore the bootstrap connection after the preimage fault case.
			}
		}
		// Preserve the established ready/main-or-dub, primary, then ID ordering.
		$id      = editorial_rehearsal_item( 'youtube-order-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$foreign = editorial_rehearsal_item( 'youtube-foreign-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$seed(
			$foreign,
			array(
				'is_primary'   => 1,
				'source_value' => 'foreign1234',
			)
		);
		$seed( $id, array( 'source_value' => 'earliest123' ) );
		$primary = $seed(
			$id,
			array(
				'version_role' => 'dub',
				'is_primary'   => 1,
				'source_value' => 'primary1234',
			)
		);
		$seed(
			$id,
			array(
				'is_primary'   => 1,
				'source_value' => 'later123456',
			)
		);
		foreach ( array( array( 'readiness_status' => 'quarantined' ), array( 'version_role' => 'translation' ), array( 'source_type' => 'url' ), array( 'source_value' => 'null' ) ) as $excluded ) {
			$seed( $id, array_merge( array( 'is_primary' => 2 ), $excluded ) );
		}
		$writer          = new Free_Library_Item_Write_Service();
		$ordering_result = $run_writer_update( $id, array( 'title' => 'Ordered canonical source' ) );
		editorial_rehearsal_assert( $id === $ordering_result['result'] && 2 === $ordering_result['candidate_reads'], 'Native canonical ordering/filter save failed.' );
		$assert_candidates( $ordering_result['candidate_rows'], array_fill( 0, 2, array( $primary, 'primary1234' ) ), 'Canonical ordering selected a later, excluded, or foreign version.' );
		++$cases;
		$absent        = editorial_rehearsal_item( 'youtube-absent-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$absent_result = $run_writer_update( $absent, array( 'title' => 'Clean absence' ) );
		editorial_rehearsal_assert( $absent === $absent_result['result'] && 2 === $absent_result['candidate_reads'] && 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $absent ) ) && 0 === $scheduled_subtitle_events( $absent ), 'Canonical no-video metadata save created a version or queued work.' );
		$assert_candidates( $absent_result['candidate_rows'], array( array(), array() ), 'Canonical no-video save invented a selected source.' );
		++$cases;
		// Promoting the later dub changes canonical selection from A to B.
		$selection_change = editorial_rehearsal_item( 'youtube-selector-change-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$source_a         = 'sourceA1234';
		$source_b         = 'sourceB1234';
		$source_a_id      = $seed(
			$selection_change,
			array(
				'source_value' => $source_a,
				'source_hash'  => hash( 'sha256', 'youtube:' . $source_a ),
			)
		);
		$source_b_id      = $seed(
			$selection_change,
			array(
				'source_value' => $source_b,
				'version_role' => 'dub',
				'source_hash'  => hash( 'sha256', 'youtube:' . $source_b ),
			)
		);
		editorial_rehearsal_assert( $source_a_id < $source_b_id, 'Selector-change seed did not preserve earlier main A and later dub B.' );
		$selection_result = $run_writer_update(
			$selection_change,
			array(
				'versions' => array(
					array(
						'id'            => $source_b_id,
						'is_primary'    => 1,
						'version_role'  => 'dub',
						'language_code' => 'en',
					),
				),
			)
		);
		$selection_saved  = $selection_result['result'];
		$main_version     = editorial_rehearsal_row( $table, $source_a_id );
		$dub_version      = editorial_rehearsal_row( $table, $source_b_id );
		editorial_rehearsal_assert(
			$selection_change === $selection_saved
			&& 2 === $selection_result['candidate_reads']
			&& 'main' === $main_version['version_role']
			&& 'dub' === $dub_version['version_role']
			&& 1 === (int) $dub_version['is_primary']
			&& 1 === $scheduled_subtitle_events( $selection_change ),
			'Canonical main-to-dub selector change did not queue one subtitle event.'
		);
		++$cases;
		$assert_candidates( $selection_result['candidate_rows'], array( array( $source_a_id, $source_a ), array( $source_b_id, $source_b ) ), 'Canonical selector did not change from main A to dub B.' );
		// An unchanged canonical source must not schedule subtitle work.
		$unchanged_item = editorial_rehearsal_item( 'youtube-unchanged-source-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$unchanged_a_id = $seed(
			$unchanged_item,
			array(
				'source_value' => $source_a,
				'source_hash'  => hash( 'sha256', 'youtube:' . $source_a ),
			)
		);
		$unchanged_b_id = $seed(
			$unchanged_item,
			array(
				'source_value' => $source_b,
				'version_role' => 'dub',
				'source_hash'  => hash( 'sha256', 'youtube:' . $source_b ),
			)
		);
		editorial_rehearsal_assert( $unchanged_a_id < $unchanged_b_id, 'Metadata-only seed did not preserve earlier A and later B.' );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Capture every canonical media column before a canonical metadata save.
		$unchanged_media_preimage = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id', $table, $unchanged_item ), ARRAY_A );
		$unchanged_result         = $run_writer_update( $unchanged_item, array( 'title' => 'Canonical source unchanged' ) );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare the exact canonical rows across a canonical metadata save.
		$unchanged_media_after = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id', $table, $unchanged_item ), ARRAY_A );
		$unchanged_saved       = $unchanged_result['result'];
		$unchanged_a_version   = editorial_rehearsal_row( $table, $unchanged_a_id );
		$unchanged_b_version   = editorial_rehearsal_row( $table, $unchanged_b_id );
		editorial_rehearsal_assert(
			$unchanged_item === $unchanged_saved
			&& 2 === $unchanged_result['candidate_reads']
			&& $source_a === $unchanged_a_version['source_value']
			&& $source_b === $unchanged_b_version['source_value']
			&& $unchanged_media_preimage === $unchanged_media_after
			&& 0 === $scheduled_subtitle_events( $unchanged_item ),
			'Unchanged canonical metadata save queued work or changed canonical media during the save.'
		);
		++$cases;
		$assert_candidates( $unchanged_result['candidate_rows'], array_fill( 0, 2, array( $unchanged_a_id, $source_a ) ), 'Metadata-only save changed its selected canonical source.' );
		// Explicit YouTube-version resaves retain their established refresh trigger.
		$explicit_resave = editorial_rehearsal_item( 'youtube-explicit-resave-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$explicit_video  = 'explicit12345';
		$explicit_id     = $seed(
			$explicit_resave,
			array(
				'source_value' => $explicit_video,
				'is_primary'   => 1,
				'source_hash'  => hash( 'sha256', 'youtube:' . $explicit_video ),
			)
		);
		$explicit_result = $run_writer_update(
			$explicit_resave,
			array(
				'versions' => array(
					array(
						'id'            => $explicit_id,
						'source_type'   => 'youtube',
						'source_value'  => $explicit_video,
						'language_code' => 'en',
						'version_role'  => 'main',
						'is_primary'    => 1,
					),
				),
			)
		);
		$explicit_saved  = $explicit_result['result'];
		$explicit_events = $scheduled_subtitle_events( $explicit_resave );
		editorial_rehearsal_assert( $explicit_resave === $explicit_saved && 2 === $explicit_result['candidate_reads'] && 1 === $explicit_events, 'Unchanged explicit YouTube-version resave lost its subtitle refresh trigger.' );
		$assert_candidates( $explicit_result['candidate_rows'], array_fill( 0, 2, array( $explicit_id, $explicit_video ) ), 'Explicit same-source resave changed its canonical selection.' );
		++$cases;
		// Subtitle-role writes still schedule refresh while a canonical video is present.
		$subtitle_item     = editorial_rehearsal_item( 'youtube-subtitle-role-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$subtitle_video    = 'subtitleVideo123';
		$subtitle_video_id = $seed(
			$subtitle_item,
			array(
				'source_value' => $subtitle_video,
				'is_primary'   => 1,
				'source_hash'  => hash( 'sha256', 'youtube:' . $subtitle_video ),
			)
		);
		$subtitle_data     = array(
			'item_id'             => $subtitle_item,
			'author_id'           => $users['admin'],
			'file_type'           => 'text/vtt',
			'source_type'         => 'local_file',
			'source_value'        => 'protected-local://subtitle-scheduling-fixture.vtt',
			'is_encrypted'        => 0,
			'original_filename'   => 'subtitle-scheduling-fixture.vtt',
			'language_code'       => 'en',
			'variant_label'       => '',
			'version_role'        => 'subtitle',
			'is_primary'          => 1,
			'timeline_group'      => 'original',
			'source_version_id'   => null,
			'source_metadata'     => '{}',
			'readiness_status'    => 'ready',
			'playback_compatible' => 1,
			'provider_managed'    => 0,
			'source_hash'         => hash( 'sha256', 'synthetic subtitle scheduling fixture' ),
			'date_created'        => '2026-10-02 12:00:00',
		);
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Insert only the synthetic saved subtitle row that the real writer will update.
		editorial_rehearsal_assert( 1 === $original->insert( $table, $subtitle_data ), 'Subtitle-role scheduling seed failed.' );
		$subtitle_id     = (int) $original->insert_id;
		$subtitle_result = $run_writer_update(
			$subtitle_item,
			array(
				'versions' => array(
					array(
						'id'            => $subtitle_id,
						'version_role'  => 'subtitle',
						'language_code' => 'en',
						'is_primary'    => 1,
					),
				),
			)
		);
		$subtitle_saved  = $subtitle_result['result'];
		$subtitle_events = $scheduled_subtitle_events( $subtitle_item );
		editorial_rehearsal_assert( $subtitle_item === $subtitle_saved && 2 === $subtitle_result['candidate_reads'] && 1 === $subtitle_events, 'Subtitle-role update lost its refresh trigger while a canonical video existed.' );
		$assert_candidates( $subtitle_result['candidate_rows'], array_fill( 0, 2, array( $subtitle_video_id, $subtitle_video ) ), 'Subtitle-role update changed its canonical video selection.' );
		++$cases;
		// Deleting the last video leaves no canonical version and no refresh event.
		$delete_last   = editorial_rehearsal_item( 'youtube-delete-last-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$delete_video  = 'deleteLast123';
		$delete_id     = $seed(
			$delete_last,
			array(
				'source_value' => $delete_video,
				'is_primary'   => 1,
				'source_hash'  => hash( 'sha256', 'youtube:' . $delete_video ),
			)
		);
		$delete_result = $run_writer_update( $delete_last, array( 'delete_versions' => array( $delete_id ) ) );
		$delete_saved  = $delete_result['result'];
		$delete_count  = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $delete_last ) );
		$delete_events = $scheduled_subtitle_events( $delete_last );
		editorial_rehearsal_assert(
			$delete_last === $delete_saved
			&& 2 === $delete_result['candidate_reads']
			&& 0 === $delete_count
			&& 0 === $delete_events,
			'Deleting the final video queued subtitle work or retained or recreated a canonical version.'
		);
		++$cases;
		$assert_candidates( $delete_result['candidate_rows'], array( array( $delete_id, $delete_video ), array() ), 'Final video deletion retained a canonical selection.' );
		// Retired aliases refuse before catalogue/media writes; canonical IDs retain deletion authority.
		$detach             = editorial_rehearsal_item( 'youtube-explicit-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$removed            = array(
			$seed( $detach, array( 'source_value' => 'detach12345' ) ),
			$seed(
				$detach,
				array(
					'source_value'     => 'detach12345',
					'provider_managed' => 1,
				)
			),
		);
		$retained           = array(
			$seed( $foreign, array( 'source_value' => 'detach12345' ) ),
			$seed(
				$detach,
				array(
					'source_value' => 'detach12345',
					'version_role' => 'dub',
					'is_primary'   => 1,
				)
			),
			$seed(
				$detach,
				array(
					'source_value' => 'detach12345',
					'source_type'  => 'url',
				)
			),
		);
		$alias_preimage     = editorial_rehearsal_row( $items, $detach );
		$alias_versions     = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id', $table, $detach ), ARRAY_A );
		$alias_item_count   = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i', $items ) );
		$retained_preimages = array();
		foreach ( $retained as $version ) {
			$retained_preimages[ $version ] = editorial_rehearsal_row( $table, $version );
		}
		foreach ( array( 'youtube_id', 'item_youtube_id' ) as $alias ) {
			foreach ( array( null, '', 'replacement' ) as $value ) {
				foreach ( array( 'create', 'update' ) as $operation ) {
					$db              = $connect();
					$GLOBALS['wpdb'] = $db;
					try {
						$payload = array(
							'title' => 'Refused alias metadata',
							$alias  => $value,
						);
						$result  = 'create' === $operation ? $writer->create_item( $payload ) : $writer->update_item( $detach, $payload );
						editorial_rehearsal_assert(
							array(
								'error_code' => 'rest_legacy_media_input',
								'status'     => 400,
							) === editorial_rehearsal_error( $result ) && 0 === $db->item_media_writes,
							'Service alias admission reached persistent media or item writes.'
						);
						editorial_rehearsal_assert( $alias === $result->get_error_data()['field_path'], 'Service alias admission lost its finite field address.' );
						++$cases;
					} finally {
						$db->close();
						$GLOBALS['wpdb'] = $original;
					}
				}
			}
		}
		$server    = rest_get_server();
		$namespace = Free_Library_REST_API::instance()->get_namespace();
		foreach ( array( 'youtube_id', 'item_youtube_id' ) as $alias ) {
			foreach ( array( null, '' ) as $value ) {
				foreach ( array( 'create', 'update' ) as $operation ) {
					$db              = $connect();
					$GLOBALS['wpdb'] = $db;
					try {
						$route   = '/' . $namespace . '/items' . ( 'update' === $operation ? '/' . $detach : '' );
						$request = new WP_REST_Request( 'POST', $route );
						$request->set_body_params(
							array(
								'title' => 'REST alias refused',
								$alias  => $value,
							)
						);
						$response = $server->dispatch( $request );
						$data     = $response->get_data();
						editorial_rehearsal_assert( 400 === $response->get_status() && 'rest_legacy_media_input' === $data['code'] && 0 === $db->item_media_writes, 'Registered REST alias admission did not refuse before writes.' );
						++$cases;
					} finally {
						$db->close();
						$GLOBALS['wpdb'] = $original;
					}
				}
			}
		}
		foreach ( array( 'structure', 'auxiliary', 'related_materials', 'children' ) as $group ) {
			$db              = $connect();
			$GLOBALS['wpdb'] = $db;
			try {
				$payload = array(
					'title'    => 'Must not persist root',
					'versions' => array(
						array(
							'source_type'  => 'youtube',
							'source_value' => 'newvalue123',
							'version_role' => 'main',
						),
					),
					$group     => array(
						array( 'title' => 'Must not create earlier sibling' ),
						array(
							'title'     => 'Rejected child',
							'auxiliary' => array( array( 'youtube_id' => null ) ),
						),
					),
				);
				$result  = $writer->update_item( $detach, $payload );
				editorial_rehearsal_assert(
					array(
						'error_code' => 'rest_legacy_media_input',
						'status'     => 400,
					) === editorial_rehearsal_error( $result ) && 0 === $db->item_media_writes,
					'Nested alias followed root or earlier sibling mutation.'
				);
				++$cases;
			} finally {
				$db->close();
				$GLOBALS['wpdb'] = $original;
			}
		}
		$db              = $connect();
		$GLOBALS['wpdb'] = $db;
		try {
			$structure = new Free_Library_Structure_Service();
			$result    = $structure->update_structure( $detach, array( 'children' => array( array( 'title' => 'Must not create earlier sibling' ), array( 'item_youtube_id' => null ) ) ), array( 'write_service' => $writer ) );
			editorial_rehearsal_assert(
				array(
					'error_code' => 'rest_legacy_media_input',
					'status'     => 400,
				) === editorial_rehearsal_error( $result ) && 0 === $db->item_media_writes,
				'Direct structure alias admission followed an earlier sibling write.'
			);
			++$cases;
		} finally {
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}
		$after_item     = editorial_rehearsal_row( $items, $detach );
		$after_versions = $original->get_results( $original->prepare( 'SELECT * FROM %i WHERE item_id = %d ORDER BY id', $table, $detach ), ARRAY_A );
		$after_count    = editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i', $items ) );
		editorial_rehearsal_assert( $alias_preimage === $after_item && $alias_versions === $after_versions && $alias_item_count === $after_count, 'Refused alias changed persisted item/version preimages or created siblings.' );
		$detach_result = $run_writer_update(
			$detach,
			array(
				'delete_versions' => $removed,
				'title'           => 'Exact canonical detachment',
			)
		);
		editorial_rehearsal_assert( $detach === $detach_result['result'] && 2 === $detach_result['candidate_reads'], 'Native explicit deletion failed.' );
		foreach ( $removed as $version ) {
			editorial_rehearsal_assert( 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE id = %d AND item_id = %d', $table, $version, $detach ) ), 'Explicit selected attachment survived.' );
		}
		foreach ( $retained as $version ) {
			editorial_rehearsal_assert( editorial_rehearsal_row( $table, $version ) === $retained_preimages[ $version ], 'Explicit deletion affected an exact survivor or foreign-row preimage.' );
		}
		$assert_candidates( $detach_result['candidate_rows'], array_fill( 0, 2, array( $retained[1], 'detach12345' ) ), 'Exact per-item deletion lost the selected surviving dub.' );
		++$cases;
		// A service-owned deletion must not start/commit over a caller transaction.
		$tx_item         = editorial_rehearsal_item( 'youtube-guard-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$guarded         = $seed( $tx_item );
		$db              = $connect();
		$GLOBALS['wpdb'] = $db;
		try {
			$db->query( 'START TRANSACTION' );
			$db->transaction_commands = array();
			$db->update( $items, array( 'title' => 'Caller pending metadata' ), array( 'id' => $tx_item ) );
			editorial_rehearsal_assert( 'library_media_delete_transaction_failed' === editorial_rehearsal_error( $service->delete_versions( array( $guarded ), $tx_item ) )['error_code'] && array() === $db->transaction_commands && true === Free_Library_Transaction_State::is_active( $db ), 'Owned deletion took the caller transaction.' );
			editorial_rehearsal_assert( true === $service->delete_versions( array(), $tx_item ) && array() === $db->transaction_commands, 'Empty deletion touched the caller transaction.' );
			++$cases;
			$staged = $service->delete_versions( array( $guarded ), $tx_item, true );
			editorial_rehearsal_assert( is_array( $staged ) && array( $guarded ) === $staged && true === Free_Library_Transaction_State::is_active( $db ) && array() === $db->transaction_commands, 'Deferred deletion changed caller ownership.' );
			editorial_rehearsal_assert( $tx_item === (int) $original->get_var( $original->prepare( 'SELECT item_id FROM %i WHERE id = %d', $table, $guarded ) ), 'Deferred deletion committed.' );
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			$restored_item_id = (int) editorial_rehearsal_row( $table, $guarded )['item_id'];
			editorial_rehearsal_assert( 'Legacy title' === editorial_rehearsal_row( $items, $tx_item )['title'] && $tx_item === $restored_item_id, 'Caller rollback did not restore deferred state.' );
			++$cases;
			$db->transaction_commands = array();
			$db->fault                = 'probe_unknown';
			editorial_rehearsal_assert( 'library_media_delete_transaction_failed' === editorial_rehearsal_error( $service->delete_versions( array( $guarded ), $tx_item ) )['error_code'] && array() === $db->transaction_commands, 'Unknown transaction state started deletion.' );
			++$cases;
		} finally {
			$db->fault = '';
			if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}
		// The locking canonical read must see a candidate beyond a stale RR snapshot.
		$current         = editorial_rehearsal_item( 'youtube-current-' . bin2hex( random_bytes( 4 ) ), $users['admin'], 'publish', 'public' );
		$db              = $connect();
		$GLOBALS['wpdb'] = $db;
		try {
			$db->query( 'SET TRANSACTION ISOLATION LEVEL REPEATABLE READ' );
			$db->query( 'START TRANSACTION' );
			editorial_rehearsal_assert( 0 === (int) $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $current ) ), 'Initial snapshot was not empty.' );
			$current_version = $seed( $current );
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The independent connection sees its committed version beyond the caller's old snapshot.
			$current_preimage = $original->get_row( $original->prepare( 'SELECT * FROM %i WHERE id = %d', $table, $current_version ), ARRAY_A );
			editorial_rehearsal_assert( is_array( $current_preimage ) && '' === $original->last_error && $current_version === (int) $current_preimage['id'], 'Independent canonical candidate preimage was not proved.' );
			editorial_rehearsal_assert( 0 === (int) $db->get_var( $db->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $current ) ), 'Stale snapshot was not established.' );
			editorial_rehearsal_assert( $current === $writer->update_item( $current, array( 'title' => 'Caller pending projection' ) ) && true === Free_Library_Transaction_State::is_active( $db ) && 2 === $db->candidate_reads && array( false, true ) === $db->candidate_locking && $db->primary_alias_safe && array() === $db->alias_write_results, 'Current canonical save failed, wrote an alias, or committed caller changes.' );
			$assert_candidates( $db->candidate_rows, array( array(), array( $current_version, 'fixture12345' ) ), 'Locking canonical read did not see the independently committed candidate beyond the stale preimage.' );
			editorial_rehearsal_assert( 'Legacy title' === $original->get_var( $original->prepare( 'SELECT title FROM %i WHERE id = %d', $items, $current ) ) && '' === $original->last_error, 'Canonical save unexpectedly committed caller metadata.' );
			$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			editorial_rehearsal_assert( 'Legacy title' === editorial_rehearsal_row( $items, $current )['title'] && editorial_rehearsal_row( $table, $current_version ) === $current_preimage && 1 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i WHERE item_id = %d', $table, $current ) ), 'Caller rollback lost an independent candidate commit.' );
			++$cases;
		} finally {
			if ( true === Free_Library_Transaction_State::is_active( $db ) ) {
				$db->query( 'ROLLBACK AND NO CHAIN NO RELEASE' );
			}
			$db->close();
			$GLOBALS['wpdb'] = $original;
		}
		editorial_rehearsal_assert( 0 === editorial_rehearsal_count( $original->prepare( 'SELECT COUNT(*) FROM %i', $bindings ) ), 'Fixture introduced provider caption state.' );
	} finally {
		$GLOBALS['wpdb'] = $original;
		wp_set_current_user( $previous_user );
		remove_filter( 'pre_http_request', $deny_http, PHP_INT_MAX );
	}
	editorial_rehearsal_assert( 0 === $http_attempts, 'Provider-free media admission attempted WordPress HTTP.' );
	return array(
		'cases'                         => $cases,
		'real_wpdb'                     => true,
		'provider_io'                   => false,
		'http_attempts'                 => $http_attempts,
		'earlier_metadata_retained'     => true,
		'cache_invalidated_on_failure'  => true,
		'stale_snapshot_current_read'   => true,
		'caller_transaction_retained'   => true,
		'whole_form_atomic'             => false,
		'ordinary_alias_bridge_retired' => true,
	);
}

/**
 * Record a race family that cannot run in this scope and say why.
 *
 * The result lists it under `skipped`, so the summary never counts it as
 * passed; the family adds no cases.
 *
 * @param string $family Family identity.
 * @param string $reason Why it cannot run here.
 * @return true Always; the caller skips the family.
 */
function editorial_rehearsal_skip_family( string $family, string $reason ): bool {
	$GLOBALS['editorial_rehearsal_skipped'][ $family ] = array(
		'family' => $family,
		'reason' => $reason,
	);
	fwrite( STDERR, 'Editorial rehearsal skipped ' . $family . ': ' . $reason . PHP_EOL );
	return true;
}

/**
 * Run the all-scope families in order, naming each as it starts and passes, so
 * a run stopped by the runner's time limit shows where it stalled. The lines go
 * to stdout, the result's own stream: Compose relays stderr separately, so a
 * last stderr line could land after the result, which must be the last line.
 *
 * @param array<string,callable():mixed> $families Families keyed by measurement name.
 * @return array<string,mixed> Measurements keyed by the same names.
 */
function editorial_rehearsal_run_families( array $families ): array {
	$measurements = array();
	foreach ( $families as $name => $family ) {
		$started = microtime( true );
		fwrite( STDOUT, 'Editorial rehearsal family ' . $name . ' started.' . PHP_EOL );
		$measurements[ $name ] = $family();
		fwrite( STDOUT, sprintf( 'Editorial rehearsal family %s passed in %.1f s.', $name, microtime( true ) - $started ) . PHP_EOL );
	}
	return $measurements;
}

function editorial_rehearsal_main(): array {
	global $wpdb;
	global $rehearsal_scenario_dir;

	if ( 'bibliographic-storage' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
		require_once '/var/www/html/wp-load.php';
		require_once __DIR__ . '/bibliographic-storage-rehearsal.php';
		editorial_rehearsal_bibliographic_storage_preflight();
	}
	if ( 'youtube-storage' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
		require_once '/var/www/html/wp-load.php';
		editorial_rehearsal_youtube_storage_preflight();
	}
	$users = editorial_rehearsal_bootstrap();
	if ( 'youtube-storage' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
		remove_filter( 'pre_option_permalink_structure', 'editorial_rehearsal_youtube_storage_install_permalinks', PHP_INT_MAX );
	}
	// The catalogue write watch (a `query` filter) advances the public cache
	// generation at a process's first catalogue write and then at most once
	// every five seconds. This rehearsal is one long-lived process whose cases
	// compare exact cache-option images and count cache-completion attempts, so
	// a watch advance would land wherever the throttle happened to lapse: in a
	// fixture's own seeding or cleanup, or inside a command's transaction.
	// Detach it so each case measures only its command's own cache effects;
	// child processes keep it, and tests/public-read-cache.test.php covers it.
	remove_filter( 'query', 'free_library_public_content_write_watch' );
	editorial_rehearsal_assert( false === has_filter( 'query', 'free_library_public_content_write_watch' ), 'The catalogue write watch is still attached to the rehearsal process.' );
	if ( 'bibliographic-storage' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
		remove_filter( 'pre_option_permalink_structure', 'editorial_rehearsal_bibliographic_storage_install_permalinks', PHP_INT_MAX );
	}
	require_once __DIR__ . '/class-editorial-stale-marker-db.php';
	require_once __DIR__ . '/class-editorial-parent-date-db.php';
	require_once __DIR__ . '/class-editorial-hierarchy-reference-db.php';
	require_once __DIR__ . '/class-editorial-canonical-subtitle-db.php';
	require_once __DIR__ . '/subtitle-reference-completion-rehearsal.php';
	$service = new Free_Library_Item_Command_Service();
	$scope = (string) ( getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ?: 'all' );
	editorial_rehearsal_assert( in_array( $scope, array( 'all', 'author-identity-ownership', 'bootstrap-caption-reads', 'ineligible-activity', 'media-persistence', 'subtitle-reference-completion', 'published-caption-coordination', 'youtube-projection', 'youtube-reconciliation', 'public-cache-completion', 'localization-save-admission', 'youtube-storage', 'youtube-conversion-plan', 'youtube-conversion-apply-core', 'youtube-conversion-cli', 'read-only-media-storage', 'translation-download-identity', 'translation-retirement', 'item-deletion-transactions', 'item-sharing-admission', 'share-notifications', 'attachment-cover-compensation', 'common-cover-tuple', 'canonical-image-persistence', 'localization-stale-writes', 'parent-date-completion', 'metadata-end-date', 'hierarchy-reference-completion', 'canonical-subtitle-completion', 'canonical-subtitle-retirement', 'source-subtitle-revisions', 'deleted-item-activity', 'deleted-comment-activity', 'comment-mutation-ownership', 'save-completion-tranche', 'writer-diagnostic-observation', 'canonical-media-save-retirement', 'canonical-author-photo', 'bibliographic-storage', 'version-toc-transactions', 'network-reference-deletion', 'network-reference-snapshot', 'network-retained-reconciliation', 'network-import-atomic', 'network-contributor-classification', 'network-publication-withdrawal', 'network-media-transaction-admission', 'network-publication-transaction-admission', 'network-publication-persistence', 'network-publication-inverse-retention', 'network-canonical-delivery', 'network-media-adoption-authority', 'network-historical-owner-publication', 'network-cross-reference-authority', 'network-owned-marker-maintenance', 'network-owned-marker-cli', 'network-owned-alias-maintenance', 'network-shared-root-publication', 'language-registry-save' ), true ), 'Unsupported editorial rehearsal scope.' );
	if ( 'canonical-author-photo' === $scope ) {
		require_once '/fixtures/class-free-library-historical-image-marker-fixture.php';
		Free_Library_Historical_Image_Marker_Fixture::install( array( 'authors' ) );
	} elseif ( in_array( $scope, array( 'canonical-image-persistence', 'common-cover-tuple' ), true ) ) {
		require_once '/fixtures/class-free-library-historical-image-marker-fixture.php';
		Free_Library_Historical_Image_Marker_Fixture::install( array( 'items' ) );
	}
	// These historical protocols deliberately exercise the former physical alias.
	// Fresh storage is proved by youtube-storage and the packaged installation matrix.
	$historical_youtube_scopes = array(
		'all',
		'youtube-reconciliation',
		'youtube-conversion-plan',
		'youtube-conversion-apply-core',
		'youtube-conversion-cli',
		'network-reference-deletion',
		'network-import-atomic',
		'network-contributor-classification',
		'network-canonical-delivery',
		'network-media-adoption-authority',
		'network-publication-persistence',
		'network-shared-root-publication',
		'network-historical-owner-publication',
		'network-owned-marker-maintenance',
		'network-owned-marker-cli',
		'network-owned-alias-maintenance',
		'network-media-transaction-admission',
		'network-publication-inverse-retention',
	);
	if ( in_array( $scope, $historical_youtube_scopes, true ) ) {
		editorial_rehearsal_youtube_storage_install_historical_column();
	}
	if ( in_array( $scope, array( 'youtube-projection', 'canonical-media-save-retirement', 'item-deletion-transactions', 'save-completion-tranche' ), true ) ) {
		editorial_youtube_storage_schema( $wpdb, false );
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh-schema admission requires uncached native column evidence.
		$legacy_language_count = $wpdb->query( $wpdb->prepare( "SHOW COLUMNS FROM %i WHERE Field = 'book_language'", editorial_rehearsal_table( 'items' ) ) );
		editorial_rehearsal_assert( 0 === $legacy_language_count && '' === $wpdb->last_error && array() === $wpdb->last_result, 'Canonical media/deletion scope unexpectedly contains historical item language storage.' );
	}
	switch ( $scope ) {
		case 'author-identity-ownership':
			require_once __DIR__ . '/author-identity-ownership-rehearsal.php';
			$measurements = array(
				'author_identity'            => editorial_rehearsal_author_identity( $users ),
				'author_identity_ownership'  => editorial_rehearsal_author_identity_ownership( $users ),
				'author_rest_native_results' => editorial_rehearsal_author_rest_native_results( $users ),
			);
			break;
		case 'bootstrap-caption-reads':
			require_once __DIR__ . '/bootstrap-caption-read-rehearsal.php';
			$measurements = array( 'bootstrap_caption_reads' => \FreeLibraryBootstrapCaptionRehearsal\run() );
			break;
		case 'version-toc-transactions':
			require_once __DIR__ . '/version-toc-transaction-rehearsal.php';
			$measurements = array( 'version_toc_transactions' => editorial_rehearsal_version_toc_transactions( $users ) );
			break;
		case 'localization-save-admission':
			require_once __DIR__ . '/localization-save-admission-rehearsal.php';
			$measurements = array( 'localization_save_admission' => editorial_rehearsal_localization_save_admission( $users ) );
			break;
		case 'public-cache-completion':
			require_once __DIR__ . '/public-cache-completion-rehearsal.php';
			$measurements = array( 'public_cache_completion' => editorial_rehearsal_public_cache_concurrency() );
			break;
		case 'youtube-storage':
			$measurements = array( 'youtube_storage' => editorial_rehearsal_youtube_storage( $users ) );
			break;
		case 'canonical-author-photo':
			$measurements = array( 'canonical_author_photo' => editorial_rehearsal_canonical_author_photo( $users ) );
			break;
		case 'bibliographic-storage':
			$measurements = array(
				'bibliographic_storage' => editorial_rehearsal_bibliographic_storage( $users ),
				'item_language_storage' => editorial_rehearsal_item_language_storage( $users ),
			);
			break;
		case 'language-registry-save':
			require_once $rehearsal_scenario_dir . '/language-registry-save-rehearsal.php';
			$measurements = array( 'language_registry_save' => editorial_rehearsal_language_registry_save( $users ) );
			break;
		case 'canonical-media-save-retirement':
			$measurements = array(
				'media_persistence'              => editorial_rehearsal_media_persistence( $users ),
				'canonical_only_save'            => editorial_rehearsal_canonical_only_save( $users ),
				'youtube_projection'             => editorial_rehearsal_youtube_projection( $users ),
				'hierarchy_reference_completion' => editorial_rehearsal_hierarchy_references( $users ),
			);
			break;
		case 'save-completion-tranche':
			$measurements = array(
				'item_deletion_transactions'     => editorial_rehearsal_item_deletion_transactions( $users ),
				'primary_item_persistence'       => editorial_rehearsal_primary_persistence( $users ),
				'translation_group_integrity'    => editorial_rehearsal_translation_group( $users ),
				'localization_stale_writes'      => editorial_rehearsal_stale_marker_writes( $users ),
				'parent_date_completion'         => editorial_rehearsal_parent_dates( $users ),
				'hierarchy_reference_completion' => editorial_rehearsal_hierarchy_references( $users ),
				'media_persistence'              => editorial_rehearsal_media_persistence( $users ),
				'canonical_only_save'            => editorial_rehearsal_canonical_only_save( $users ),
				'youtube_projection'             => editorial_rehearsal_youtube_projection( $users ),
			);
			break;
		case 'writer-diagnostic-observation':
			$measurements = array(
				'primary_item_persistence'       => editorial_rehearsal_primary_persistence( $users ),
				'parent_date_completion'         => editorial_rehearsal_parent_dates( $users ),
				'hierarchy_reference_completion' => editorial_rehearsal_hierarchy_references( $users ),
			);
			break;
		case 'comment-mutation-ownership':
			$measurements = array(
				'comment_mutation_ownership' => editorial_rehearsal_comment_ownership( $users ),
				'deleted_comment_activity'   => editorial_rehearsal_deleted_comment_activity( $users ),
			);
			break;
		case 'deleted-comment-activity':
			$measurements = array( 'deleted_comment_activity' => editorial_rehearsal_deleted_comment_activity( $users ) );
			break;
		case 'deleted-item-activity':
			$measurements = array( 'deleted_item_activity' => editorial_rehearsal_deleted_item_activity( $users ) );
			break;
		case 'source-subtitle-revisions':
			$measurements = array( 'source_subtitle_revisions' => editorial_rehearsal_network_reference_deletion( $users, false, true ) );
			break;
		case 'canonical-subtitle-retirement':
			$measurements = array(
				'canonical_subtitle_completion' => editorial_rehearsal_canonical_subtitles( $users ),
				'network_subtitle_retirement'   => editorial_rehearsal_network_reference_deletion( $users, true ),
			);
			break;
		case 'canonical-subtitle-completion':
			$measurements = array( 'canonical_subtitle_completion' => editorial_rehearsal_canonical_subtitles( $users ) );
			break;
		case 'hierarchy-reference-completion':
			$measurements = array( 'hierarchy_reference_completion' => editorial_rehearsal_hierarchy_references( $users ) );
			break;
		case 'parent-date-completion':
			$measurements = array( 'parent_date_completion' => editorial_rehearsal_parent_dates( $users ) );
			break;
		case 'metadata-end-date':
			$measurements = array(
				'transaction_and_metadata' => editorial_rehearsal_metadata_and_transactions( $users, $service ),
				'metadata_end_date'        => editorial_rehearsal_end_date( $users, $service ),
			);
			break;
		case 'localization-stale-writes':
			$measurements = array( 'localization_stale_writes' => editorial_rehearsal_stale_marker_writes( $users ) );
			break;
		case 'canonical-image-persistence':
			$measurements = array(
				'item_pdf_cover_identity' => editorial_rehearsal_item_pdf_cover_identity( $users ),
				'periodical_persistence' => editorial_rehearsal_periodical_canonical_persistence( $users ),
			);
			break;
		case 'common-cover-tuple':
			$measurements = array( 'common_cover_tuple' => editorial_rehearsal_common_cover_tuple( $users ) );
			break;
		case 'attachment-cover-compensation':
			$measurements = array( 'attachment_cover_compensation' => editorial_rehearsal_item_deletion_transactions( $users, true ) );
			break;
		case 'network-owned-alias-maintenance':
		case 'network-owned-marker-cli':
			require_once $rehearsal_scenario_dir . '/network-owned-marker-cli-rehearsal.php';
			// Reuse the service fault matrix and its exact synthetic bindings.
		case 'network-owned-marker-maintenance':
			require_once $rehearsal_scenario_dir . '/network-owned-marker-maintenance-rehearsal.php';
			$measurements = array( 'network_owned_marker_maintenance' => editorial_rehearsal_network_owned_marker_maintenance( $users ) );
			break;
		case 'network-cross-reference-authority':
			$measurements = array( 'network_cross_reference_authority' => editorial_rehearsal_network_cross_reference_authority( $users ) );
			break;
		case 'network-historical-owner-publication':
			$measurements = array( 'network_historical_owner_publication' => editorial_rehearsal_network_historical_owner_publication( $users ) );
			break;
		case 'network-shared-root-publication':
			$measurements = array( 'network_shared_root_publication' => editorial_rehearsal_network_shared_root_publication( $users ) );
			break;
		case 'network-media-adoption-authority':
			$measurements = array( 'network_media_adoption_authority' => editorial_rehearsal_network_media_adoption_authority( $users ) );
			break;
		case 'network-canonical-delivery':
			$measurements = array( 'network_canonical_delivery' => editorial_rehearsal_network_canonical_delivery( $users ) );
			break;
		case 'network-publication-inverse-retention':
			$measurements = array( 'network_publication_inverse_retention' => editorial_rehearsal_network_publication_inverse_retention( $users ) );
			break;
		case 'network-publication-persistence':
			$measurements = array( 'network_publication_persistence' => editorial_rehearsal_network_publication_persistence( $users ) );
			break;
		case 'network-publication-transaction-admission':
			$measurements = array(
				'network_publication_transaction_admission' => editorial_rehearsal_network_media_transaction_admission( $users, 'publication' ),
			);
			break;
		case 'network-media-transaction-admission':
			$measurements = array(
				'network_media_transaction_admission'  => editorial_rehearsal_network_media_transaction_admission( $users ),
				'network_media_transaction_completion' => editorial_rehearsal_network_media_transaction_completion( $users ),
			);
			break;
		case 'network-publication-withdrawal':
			$measurements = array( 'network_publication_withdrawal' => editorial_rehearsal_network_publication_withdrawal( $users ) );
			break;
		case 'network-import-atomic':
			$measurements = array( 'network_import_atomic' => editorial_rehearsal_network_import_atomic( $users ) );
			break;
		case 'network-contributor-classification':
			$measurements = array( 'network_contributor_classification' => editorial_rehearsal_network_import_atomic( $users, true ) );
			break;
		case 'network-retained-reconciliation':
			$measurements = array( 'network_retained_reconciliation' => editorial_rehearsal_network_retained_reconciliation( $users ) );
			break;
		case 'network-reference-snapshot':
			$measurements = array( 'network_reference_snapshot' => editorial_rehearsal_network_reference_snapshot( $users ) );
			break;
		case 'network-reference-deletion':
			$measurements = array( 'network_reference_deletion' => editorial_rehearsal_network_reference_deletion( $users ) );
			break;
		case 'share-notifications':
			$measurements = array( 'share_notifications' => editorial_rehearsal_share_notifications( $users ) );
			break;
		case 'item-sharing-admission':
			$measurements = array( 'item_sharing_admission' => editorial_rehearsal_item_sharing_admission( $users ) );
			break;
		case 'item-deletion-transactions':
			$media_sql    = editorial_rehearsal_media_sql_cases( $users );
			$measurements = array(
				'item_deletion_transactions' => editorial_rehearsal_item_deletion_transactions( $users ),
				'media_sql'                  => $media_sql,
			);
			break;
		case 'read-only-media-storage':
			$measurements = array( 'read_only_media_storage' => editorial_rehearsal_read_only_media_storage( $users ) );
			break;
		case 'translation-download-identity':
			$measurements = array( 'translation_download_identity' => editorial_rehearsal_translation_download_identity( $users ) );
			break;
		case 'translation-retirement':
			$measurements = array( 'translation_retirement' => editorial_rehearsal_translation_retirement( $users ) );
			break;
		case 'youtube-conversion-cli':
			$measurements = array( 'youtube_conversion_cli' => editorial_rehearsal_youtube_conversion_cli( $users ) );
			break;
		case 'youtube-conversion-apply-core':
			$measurements = array( 'youtube_conversion_apply_core' => editorial_rehearsal_youtube_conversion_apply_core( $users ) );
			break;
		case 'youtube-conversion-plan':
			$measurements = array( 'youtube_conversion_plan' => editorial_rehearsal_youtube_conversion_plan( $users ) );
			break;
		case 'youtube-reconciliation':
			$measurements = array( 'youtube_reconciliation' => editorial_rehearsal_youtube_reconciliation( $users ) );
			break;
		case 'youtube-projection':
			$measurements = array( 'youtube_projection' => editorial_rehearsal_youtube_projection( $users ) );
			break;
		case 'published-caption-coordination':
			require_once __DIR__ . '/class-editorial-caption-coordination-db.php';
			// The plugin loads it only where there are courses.
			require_once FREE_LIBRARY_PLUGIN_DIR . 'includes/services/class-free-library-lms-projection-service.php';
			$measurements = array( 'published_caption_coordination' => editorial_rehearsal_published_caption_coordination( $users ) );
			break;
		case 'subtitle-reference-completion':
			$measurements = array( 'subtitle_reference_completion' => editorial_rehearsal_subtitle_reference_completion( $users ) );
			break;
		case 'media-persistence':
			$measurements = array( 'media_persistence' => editorial_rehearsal_media_persistence( $users ) );
			break;
		case 'ineligible-activity':
			$measurements = array( 'ineligible_activity_cleanup' => editorial_rehearsal_activity_cleanup( $users ) );
			break;
		default:
			require_once __DIR__ . '/author-identity-ownership-rehearsal.php';
			// This all-item maintenance census precedes unrelated dirty fixture rows.
			// Each family is named as it starts and passes, so a run that stalls shows where.
			$measurements = editorial_rehearsal_run_families( array(
				'youtube_reconciliation'         => static fn() => editorial_rehearsal_youtube_reconciliation( $users ),
				'youtube_conversion_plan'        => static fn() => editorial_rehearsal_youtube_conversion_plan( $users ),
				'transaction_and_metadata'       => static fn() => editorial_rehearsal_metadata_and_transactions( $users, $service ),
				'metadata_end_date'              => static fn() => editorial_rehearsal_end_date( $users, $service ),
				'canonical_token_inputs'         => static fn() => editorial_rehearsal_item_token_inputs( $users ),
				'primary_item_persistence'       => static fn() => editorial_rehearsal_primary_persistence( $users ),
				'catalogue_write_permissions'    => static fn() => editorial_rehearsal_catalogue_write_permissions( $users ),
				'legacy_bulk_retirement'         => static fn() => editorial_rehearsal_bulk_retirement( $users ),
				'translation_group_integrity'    => static fn() => editorial_rehearsal_translation_group( $users ),
				'legacy_relationship_integrity'  => static fn() => editorial_rehearsal_legacy_relationships( $users ),
				'localization_atomic_rollback'   => static fn() => editorial_rehearsal_localization_fault( $users, $service ),
				'localization_stale_writes'      => static fn() => editorial_rehearsal_stale_marker_writes( $users ),
				'parent_date_completion'         => static fn() => editorial_rehearsal_parent_dates( $users ),
				'hierarchy_reference_completion' => static fn() => editorial_rehearsal_hierarchy_references( $users ),
				'canonical_subtitle_completion'  => static fn() => editorial_rehearsal_canonical_subtitles( $users ),
				'revision_race' => static fn() => editorial_rehearsal_revision_race( $users, $service ),
				'relations_and_permissions' => static fn() => editorial_rehearsal_relations_and_permissions( $users, $service ),
				'author_identity' => static fn() => editorial_rehearsal_author_identity( $users ),
				'author_identity_ownership'      => static fn() => editorial_rehearsal_author_identity_ownership( $users ),
				'toc_author_guard' => static fn() => editorial_rehearsal_toc_author_guard( $users ),
				'toc_author_races' => static fn() => editorial_rehearsal_toc_author_races( $users ),
				'highlights' => static fn() => editorial_rehearsal_highlights( $users ),
				'catalogue_facets' => static fn() => editorial_rehearsal_catalogue_facets( $users ),
				'media_persistence' => static fn() => editorial_rehearsal_media_persistence( $users ),
				'ineligible_activity_cleanup' => static fn() => editorial_rehearsal_activity_cleanup( $users ),
				'youtube_projection' => static fn() => editorial_rehearsal_youtube_projection( $users ),
				// Item deletion needs a host without BuddyPress or the LMS
				// gateway, which the cases above declare in this process; it runs
				// in its own scope (FL_EDITORIAL_COMMAND_REHEARSAL_SCOPE=item-deletion-transactions).
			) );
	}
	return array(
		'status'          => 'passed',
		'engine'          => (string) ( getenv( 'FL_EDITORIAL_DB_ENGINE' ) ?: 'unknown' ),
		'scope'           => $scope,
		'wordpress'       => (string) $GLOBALS['wp_version'],
		'plugin_version'  => defined( 'FREE_LIBRARY_VERSION' ) ? FREE_LIBRARY_VERSION : 'unknown',
		'source_revision' => (string) ( getenv( 'FL_EDITORIAL_SOURCE_REVISION' ) ?: 'unknown' ),
		'source_dirty'    => '1' === (string) getenv( 'FL_EDITORIAL_SOURCE_DIRTY' ),
		'source_mount'    => array( 'read_only' => true, 'runtime_user' => 'root', 'web_uid_claim' => false ),
		'skipped'         => array_values( $GLOBALS['editorial_rehearsal_skipped'] ?? array() ),
		'measurements'    => $measurements,
	);
}

if ( 'canonical-image-persistence' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once __DIR__ . '/item-pdf-cover-identity-rehearsal.php';
	require_once __DIR__ . '/periodical-canonical-persistence-rehearsal.php';
}
if ( 'canonical-author-photo' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once __DIR__ . '/canonical-author-photo-rehearsal.php';
}
require_once __DIR__ . '/toc-author-guard-races.php';
require_once __DIR__ . '/youtube-storage-retirement-rehearsal.php';
require_once __DIR__ . '/youtube-reconciliation-rehearsal.php';
require_once __DIR__ . '/youtube-conversion-plan-rehearsal.php';
require_once __DIR__ . '/youtube-conversion-apply-core-rehearsal.php';
if ( 'read-only-media-storage' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once __DIR__ . '/read-only-media-storage-rehearsal.php';
}
if ( 'translation-download-identity' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once '/fixtures/translation-download-identity-rehearsal.php';
}
if ( 'translation-retirement' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once '/fixtures/translation-retirement-rehearsal.php';
}
if ( 'youtube-conversion-cli' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once __DIR__ . '/youtube-conversion-cli-rehearsal.php';
}
if ( 'share-notifications' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once __DIR__ . '/share-notification-rehearsal.php';
}
if ( 'item-sharing-admission' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once __DIR__ . '/item-sharing-transaction-rehearsal.php';
}
require_once __DIR__ . '/historical-translation-table-fixture.php';
require_once __DIR__ . '/item-deletion-transaction-rehearsal.php';
require_once __DIR__ . '/published-caption-coordination-rehearsal.php';
require_once __DIR__ . '/class-editorial-comment-ownership-db.php';
require_once __DIR__ . '/class-editorial-common-cover-db.php';
if ( 'network-cross-reference-authority' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once $rehearsal_scenario_dir . '/network-cross-reference-authority-rehearsal.php';
}
if ( 'network-historical-owner-publication' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once $rehearsal_scenario_dir . '/network-historical-owner-publication-rehearsal.php';
}
if ( 'network-shared-root-publication' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once $rehearsal_scenario_dir . '/network-shared-root-publication-rehearsal.php';
}
if ( 'network-media-adoption-authority' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once $rehearsal_scenario_dir . '/network-media-adoption-authority-rehearsal.php';
}
if ( 'network-canonical-delivery' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once $rehearsal_scenario_dir . '/network-canonical-delivery-rehearsal.php';
}
if ( 'network-publication-inverse-retention' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once $rehearsal_scenario_dir . '/network-publication-inverse-retention-rehearsal.php';
}
if ( 'network-publication-persistence' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once $rehearsal_scenario_dir . '/network-publication-persistence-rehearsal.php';
}
if ( 'network-publication-transaction-admission' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once $rehearsal_scenario_dir . '/network-media-transaction-admission-rehearsal.php';
}
if ( 'network-media-transaction-admission' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once $rehearsal_scenario_dir . '/network-media-transaction-admission-rehearsal.php';
	require_once $rehearsal_scenario_dir . '/network-media-transaction-completion-rehearsal.php';
}
if ( 'network-publication-withdrawal' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once $rehearsal_scenario_dir . '/network-publication-withdrawal-rehearsal.php';
}
if ( in_array( (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ), array( 'network-reference-deletion', 'canonical-subtitle-retirement', 'source-subtitle-revisions' ), true ) ) {
	require_once '/fixtures/canonical-subtitle-reference-retirement-rehearsal.php';
	require_once $rehearsal_scenario_dir . '/network-reference-deletion-rehearsal.php';
	require_once $rehearsal_scenario_dir . '/network-working-media-reference-rehearsal.php';
	require_once $rehearsal_scenario_dir . '/network-syllabus-reference-rehearsal.php';
	require_once $rehearsal_scenario_dir . '/network-subtitle-finalization-rehearsal.php';
	if ( 'source-subtitle-revisions' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
		require_once '/fixtures/prepared-source-subtitle-authority-rehearsal.php';
	}
	require_once $rehearsal_scenario_dir . '/network-publication-reference-rehearsal.php';
}
if ( 'network-reference-snapshot' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once $rehearsal_scenario_dir . '/network-reference-snapshot-rehearsal.php';
}

if ( 'network-retained-reconciliation' === (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ) ) {
	require_once $rehearsal_scenario_dir . '/network-retained-reconciliation-rehearsal.php';
}

if ( in_array( (string) getenv( 'FL_EDITORIAL_REHEARSAL_SCOPE' ), array( 'network-import-atomic', 'network-contributor-classification' ), true ) ) {
	require_once $rehearsal_scenario_dir . '/network-import-atomic-rehearsal.php';
}

if ( '' !== (string) getenv( 'EDITORIAL_REHEARSAL_CHILD_MODE' ) ) {
	try {
		$mode = (string) getenv( 'EDITORIAL_REHEARSAL_CHILD_MODE' );
		if ( 'network_contributor_enrollment_race' === $mode ) {
			$result = editorial_rehearsal_network_contributor_enrollment_worker();
		} elseif ( 'network_import_credit_race' === $mode ) {
			$result = editorial_rehearsal_network_import_credit_race_child();
		} elseif ( 'network_import_type_race' === $mode ) {
			$result = editorial_rehearsal_network_import_type_race_child();
		} elseif ( 'network_import_deletion_race' === $mode ) {
			$result = editorial_rehearsal_network_import_race_child();
		} elseif ( 'comment_mutation_race' === $mode ) {
			$result = editorial_comment_ownership_child();
		} elseif ( 'network_publication_inverse_race' === $mode ) {
			$result = editorial_rehearsal_network_publication_inverse_child();
		} elseif ( 'projection_stage_inverse_race' === $mode ) {
			$result = editorial_projection_stage_inverse_child();
		} elseif ( 'youtube_conversion_item_save_race' === $mode ) {
			$result = editorial_youtube_conversion_item_save_race_child();
		} elseif ( 'item_media_deletion_race' === $mode ) {
			$result = editorial_rehearsal_item_media_race_child();
		} else {
			$result = 'toc_author_guard_race' === $mode ? editorial_rehearsal_toc_author_race_child() : editorial_rehearsal_child_main();
		}
		echo (string) json_encode( $result, JSON_UNESCAPED_SLASHES ) . PHP_EOL;
		exit( 0 );
	} catch ( Throwable $error ) {
		fwrite( STDERR, 'Editorial rehearsal child failed.' . PHP_EOL );
		$stage          = $GLOBALS['editorial_rehearsal_conversion_save_stage'] ?? $GLOBALS['editorial_rehearsal_import_credit_race_stage'] ?? $GLOBALS['editorial_rehearsal_item_media_race_stage'] ?? $GLOBALS['editorial_rehearsal_toc_author_race_stage'] ?? '';
		$allowed_stages = array( 'setup', 'waiting', 'locking', 'lock_wait', 'operation', 'transaction_end' );
		if ( 'item_media_deletion_race' === (string) getenv( 'EDITORIAL_REHEARSAL_CHILD_MODE' ) && 'lms_subtitle_revision' === (string) getenv( 'EDITORIAL_REHEARSAL_ITEM_MEDIA_FAMILY' ) ) {
			$finite = editorial_rehearsal_item_media_subtitle_failure_diagnostic( $GLOBALS['editorial_rehearsal_lms_subtitle_failure'] ?? null );
			if ( array() !== $finite ) {
				$failure = array(
					'status'               => 'failed',
					'error_code'           => 'editorial_rehearsal_child_failed',
					'error_stage'          => in_array( $stage, $allowed_stages, true ) ? $stage : 'unavailable',
					'lock_observation'     => in_array( $GLOBALS['editorial_rehearsal_lock_observation'] ?? '', array( 'timeout', 'metadata_error', 'proved' ), true ) ? $GLOBALS['editorial_rehearsal_lock_observation'] : 'unavailable',
					'lms_subtitle_failure' => $finite,
				);
				// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Closed validated native CLI JSON envelope; HTML escaping would corrupt this private protocol.
				echo (string) json_encode( $failure, JSON_UNESCAPED_SLASHES ) . PHP_EOL;
				exit( 1 );
			}
		}
		$conversion_failure = array();
		if ( in_array( (string) getenv( 'EDITORIAL_REHEARSAL_CHILD_MODE' ), array( 'youtube_conversion_item_save_race', 'projection_stage_inverse_race', 'network_publication_inverse_race' ), true ) ) {
			$failure_trace      = $error->getTrace();
			$failure_frame      = $error instanceof Editorial_Command_Rehearsal_Failure ? ( $failure_trace[0] ?? array() ) : array();
			$failure_file       = basename( $failure_frame['file'] ?? $error->getFile() );
			$conversion_failure = array(
				'failure_source' => 'youtube-conversion-apply-core-rehearsal.php' === $failure_file ? 'conversion_fixture' : ( 'editorial-command-rehearsal.php' === $failure_file ? 'editorial_fixture' : 'runtime' ),
				'failure_line'   => $failure_frame['line'] ?? $error->getLine(),
			);
		}
		$failure = array_merge(
			array(
				'status'           => 'failed',
				'error_code'       => 'editorial_rehearsal_child_failed',
				'error_stage'      => in_array( $stage, $allowed_stages, true ) ? $stage : 'unavailable',
				'lock_observation' => in_array( $GLOBALS['editorial_rehearsal_lock_observation'] ?? '', array( 'timeout', 'metadata_error', 'proved' ), true ) ? $GLOBALS['editorial_rehearsal_lock_observation'] : 'unavailable',
			),
			$conversion_failure
		);
		// phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped,WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Closed native CLI envelope must remain valid JSON; WordPress may not have bootstrapped on failure.
		echo (string) json_encode( $failure, JSON_UNESCAPED_SLASHES ) . PHP_EOL;
		exit( 1 );
	}
}

try {
	$result = editorial_rehearsal_main();
	echo (string) wp_json_encode( $result, JSON_UNESCAPED_SLASHES ) . PHP_EOL;
} catch ( Throwable $error ) {
	fwrite( STDERR, 'Editorial rehearsal failed: ' . $error->getMessage() . PHP_EOL );
	$failure = array(
		'status' => 'failed',
		'engine' => (string) ( getenv( 'FL_EDITORIAL_DB_ENGINE' ) ?: 'unknown' ),
		'error_code' => 'editorial_rehearsal_failed',
	);
	$diagnostic = $GLOBALS['editorial_rehearsal_import_credit_race_diagnostic'] ?? null;
	if ( is_array( $diagnostic ) && 'import_first_merge' === ( $diagnostic['case'] ?? null ) ) {
		$finite = array( 'case' => 'import_first_merge' );
		foreach ( array( 'source_profile_absent', 'import_committed', 'merge_committed', 'snapshot_retained' ) as $field ) {
			if ( ! is_bool( $diagnostic[ $field ] ?? null ) ) {
				$finite = array();
				break;
			}
			$finite[ $field ] = $diagnostic[ $field ];
		}
		foreach ( array( 'network_source_refs', 'network_target_refs' ) as $field ) {
			if ( ! is_int( $diagnostic[ $field ] ?? null ) || $diagnostic[ $field ] < 0 || $diagnostic[ $field ] > 8 ) {
				$finite = array();
				break;
			}
			$finite[ $field ] = $diagnostic[ $field ];
		}
		if ( 7 === count( $finite ) ) {
			$failure['credit_merge_diagnostic'] = $finite;
		}
	}
	echo (string) json_encode( $failure, JSON_UNESCAPED_SLASHES ) . PHP_EOL;
	exit( 1 );
}
