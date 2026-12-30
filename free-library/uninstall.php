<?php
/**
 * Free Library uninstall routine.
 *
 * A library is irreplaceable content, so data is retained by default. An owner
 * who wants a complete removal opts in first, for example with
 * `wp option update free_library_remove_data_on_uninstall 1` or the matching
 * setting in the Free Library settings screen. Only then are the plugin's
 * tables, options, user metadata, cron events and stored media removed.
 * Without the opt-in this routine clears transient caches and nothing else.
 *
 * The shared `iarf_content_languages` table is deliberately retained: its
 * `iarf_` name belongs to the legacy integration namespace and another plugin may
 * still use it.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'WP_UNINSTALL_PLUGIN' ) ) {
	exit;
}

/**
 * Whether the site owner explicitly asked for data removal on uninstall.
 *
 * @return bool
 */
function free_library_uninstall_opted_in(): bool {
	$value = is_multisite() && function_exists( 'get_site_option' )
		? get_site_option( 'free_library_remove_data_on_uninstall', false )
		: get_option( 'free_library_remove_data_on_uninstall', false );
	return in_array( $value, array( true, 1, '1', 'yes', 'true' ), true );
}

/**
 * Remove the plugin's transient caches for the current site and network.
 *
 * @return void
 */
function free_library_uninstall_clear_caches(): void {
	global $wpdb;
	if ( ! isset( $wpdb->options ) || ! is_string( $wpdb->options ) || '' === $wpdb->options ) {
		return;
	}
	$prefixes = array( 'free_library_', 'fl_gdrive_' );
	foreach ( $prefixes as $prefix ) {
		foreach ( array( '_transient_', '_transient_timeout_' ) as $transient_prefix ) {
			$pattern = $wpdb->esc_like( $transient_prefix . $prefix ) . '%';
			// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cache cleanup has no request cache to use.
			$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $pattern ) );
		}
	}
	if ( is_multisite() && isset( $wpdb->sitemeta ) && is_string( $wpdb->sitemeta ) && '' !== $wpdb->sitemeta ) {
		foreach ( $prefixes as $prefix ) {
			foreach ( array( '_site_transient_', '_site_transient_timeout_' ) as $transient_prefix ) {
				$pattern = $wpdb->esc_like( $transient_prefix . $prefix ) . '%';
				// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cache cleanup has no request cache to use.
				$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->sitemeta, $pattern ) );
			}
		}
	}
}

/**
 * Delete one option family by prefix in bounded prepared batches.
 *
 * @param string $prefix Option-name prefix.
 * @return void
 */
function free_library_uninstall_delete_option_family( string $prefix ): void {
	global $wpdb;
	if ( '' === $prefix || ! isset( $wpdb->options ) || ! is_string( $wpdb->options ) || '' === $wpdb->options ) {
		return;
	}
	$pattern = $wpdb->esc_like( $prefix ) . '%';
	for ( $batch = 0; $batch < 100; $batch++ ) {
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall removal has no request cache to use.
		$deleted = $wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s LIMIT %d', $wpdb->options, $pattern, 500 ) );
		if ( ! is_int( $deleted ) || $deleted < 500 ) {
			return;
		}
	}
}

/**
 * Remove every option owned by the plugin for the current site.
 *
 * @return void
 */
function free_library_uninstall_delete_options(): void {
	global $wpdb;
	if ( ! isset( $wpdb->options ) || ! is_string( $wpdb->options ) || '' === $wpdb->options ) {
		return;
	}
	// The version TOC navigation cache writes one derived option per version
	// fingerprint; remove that family explicitly and in bounded batches.
	free_library_uninstall_delete_option_family( 'free_library_navigation_' );
	$pattern = $wpdb->esc_like( 'free_library_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall removal has no request cache to use.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $pattern ) );
	// Temporary Drive metadata shares the short fl_gdrive_ prefix and is
	// plugin-owned cache state, so an explicit removal clears it too.
	$pattern = $wpdb->esc_like( 'fl_gdrive_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall removal has no request cache to use.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE option_name LIKE %s', $wpdb->options, $pattern ) );
}

/**
 * Remove every network option owned by the plugin.
 *
 * @return void
 */
function free_library_uninstall_delete_site_options(): void {
	global $wpdb;
	if ( ! is_multisite() || ! isset( $wpdb->sitemeta ) || ! is_string( $wpdb->sitemeta ) || '' === $wpdb->sitemeta ) {
		return;
	}
	$pattern = $wpdb->esc_like( 'free_library_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall removal has no request cache to use.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s', $wpdb->sitemeta, $pattern ) );
}

/**
 * Drop the plugin's own tables for the current site.
 *
 * Discovery is prefix-bound rather than a hand list so a table added by a
 * later release cannot survive an explicit removal. Shared `iarf_` tables are
 * outside the pattern and are never dropped.
 *
 * @return void
 */
function free_library_uninstall_drop_tables(): void {
	global $wpdb;
	$prefix = isset( $wpdb->prefix ) && is_string( $wpdb->prefix ) ? $wpdb->prefix : '';
	if ( '' === $prefix ) {
		return;
	}
	$pattern = $wpdb->esc_like( $prefix . 'free_library_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall discovery has no request cache to use.
	$tables = $wpdb->get_col( $wpdb->prepare( 'SHOW TABLES LIKE %s', $pattern ) );
	if ( ! is_array( $tables ) ) {
		return;
	}
	foreach ( $tables as $table ) {
		if ( ! is_string( $table ) || 0 !== strpos( $table, $prefix . 'free_library_' ) ) {
			continue;
		}
		// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange -- Explicit owner-requested uninstall removal.
		$wpdb->query( $wpdb->prepare( 'DROP TABLE IF EXISTS %i', $table ) );
	}
}

/**
 * Remove the plugin's user metadata. Usermeta is shared by the network.
 *
 * @return void
 */
function free_library_uninstall_delete_user_meta(): void {
	global $wpdb;
	if ( ! isset( $wpdb->usermeta ) || ! is_string( $wpdb->usermeta ) || '' === $wpdb->usermeta ) {
		return;
	}
	$pattern = $wpdb->esc_like( '_free_library_' ) . '%';
	// phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall removal has no request cache to use.
	$wpdb->query( $wpdb->prepare( 'DELETE FROM %i WHERE meta_key LIKE %s OR meta_key = %s', $wpdb->usermeta, $pattern, 'notification_free_library_sharing' ) );
}

/**
 * Unschedule every cron event owned by the plugin.
 *
 * @return void
 */
function free_library_uninstall_clear_cron(): void {
	if ( ! function_exists( '_get_cron_array' ) || ! function_exists( 'wp_unschedule_hook' ) ) {
		return;
	}
	$hooks = array();
	foreach ( _get_cron_array() as $events ) {
		foreach ( array_keys( $events ) as $hook ) {
			if ( 0 === strpos( (string) $hook, 'free_library_' ) ) {
				$hooks[ $hook ] = true;
			}
		}
	}
	foreach ( array_keys( $hooks ) as $hook ) {
		// Whatever the arguments: a timed scan carries its source.
		wp_unschedule_hook( $hook );
	}
}

/**
 * Resolve the configured protected media root without loading plugin code.
 *
 * @return string
 */
function free_library_uninstall_protected_root(): string {
	if ( defined( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR' ) ) {
		$configured = (string) FREE_LIBRARY_PRIVATE_MEDIA_DIR;
	} else {
		$environment = getenv( 'FREE_LIBRARY_PRIVATE_MEDIA_DIR' );
		$configured  = false === $environment ? '' : (string) $environment;
	}
	$default = dirname( rtrim( wp_normalize_path( ABSPATH ), '/\\' ) ) . '/free-library-private';
	$root    = function_exists( 'apply_filters' ) ? apply_filters( 'free_library_private_media_root', $configured ? $configured : $default ) : ( $configured ? $configured : $default );
	return wp_normalize_path( rtrim( (string) $root, '/\\' ) );
}

/**
 * Delete one plugin-owned directory tree after refusing dangerous roots.
 *
 * @param string $path Directory path.
 * @return bool Whether the directory is proven absent afterwards.
 */
function free_library_uninstall_remove_directory( string $path ): bool {
	if ( '' === $path || ! is_dir( $path ) ) {
		return false;
	}
	$real = realpath( $path );
	if ( false === $real || ! is_dir( $real ) ) {
		return false;
	}
	$real     = wp_normalize_path( $real );
	$trimmed  = rtrim( $real, '/' );
	$abspath  = realpath( ABSPATH );
	$uploads  = function_exists( 'wp_upload_dir' ) ? wp_upload_dir( null, false ) : false;
	if ( '' === $trimmed || '/' === $trimmed || preg_match( '#(?:^|/)\.{1,2}(?:/|$)#', $trimmed ) ) {
		return false;
	}
	if ( false !== $abspath ) {
		$abspath = trailingslashit( wp_normalize_path( (string) $abspath ) );
		if ( trailingslashit( $trimmed ) === $abspath || 0 === strpos( $abspath, trailingslashit( $trimmed ) ) ) {
			return false;
		}
	}
	if ( ! empty( $uploads['basedir'] ) ) {
		$basedir = rtrim( wp_normalize_path( (string) $uploads['basedir'] ), '/' );
		if ( $trimmed === $basedir || 0 === strpos( $basedir, trailingslashit( $trimmed ) ) ) {
			return false;
		}
	}
	foreach ( array( 'WP_CONTENT_DIR', 'WP_PLUGIN_DIR' ) as $protected_constant ) {
		if ( ! defined( $protected_constant ) ) {
			continue;
		}
		$protected = realpath( (string) constant( $protected_constant ) );
		if ( false === $protected ) {
			continue;
		}
		$protected = trailingslashit( wp_normalize_path( $protected ) );
		if ( trailingslashit( $trimmed ) === $protected || 0 === strpos( $protected, trailingslashit( $trimmed ) ) ) {
			return false;
		}
	}

	try {
		$iterator = new RecursiveIteratorIterator(
			new RecursiveDirectoryIterator( $trimmed, FilesystemIterator::SKIP_DOTS ),
			RecursiveIteratorIterator::CHILD_FIRST
		);
		foreach ( $iterator as $entry ) {
			$entry_path = $entry->getPathname();
			if ( $entry->isLink() || $entry->isFile() ) {
				if ( ! unlink( $entry_path ) ) {
					return false;
				}
				continue;
			}
			if ( $entry->isDir() && ! rmdir( $entry_path ) ) {
				return false;
			}
		}
	} catch ( Throwable $error ) {
		return false;
	}
	return rmdir( $trimmed ) && ! file_exists( $trimmed );
}

/**
 * Remove stored public and protected media for this site and the shared root.
 *
 * @return void
 */
function free_library_uninstall_remove_media(): void {
	$uploads = wp_upload_dir( null, false );
	if ( ! empty( $uploads['basedir'] ) ) {
		foreach ( array( 'free-library', 'free-library-people' ) as $folder ) {
			free_library_uninstall_remove_directory( trailingslashit( wp_normalize_path( (string) $uploads['basedir'] ) ) . $folder );
		}
	}
}

/**
 * Remove one site's Free Library storage and configuration.
 *
 * @return void
 */
function free_library_uninstall_site(): void {
	free_library_uninstall_clear_caches();
	free_library_uninstall_delete_options();
	free_library_uninstall_drop_tables();
	free_library_uninstall_remove_media();
	// Each site of a network has its own events.
	free_library_uninstall_clear_cron();
}

// Removal needs a readable explicit opt-in. When the option API is unavailable
// the opt-in cannot be proven, so retain every durable value and clear only the
// transient caches.
if ( ! function_exists( 'get_option' ) || ! free_library_uninstall_opted_in() ) {
	free_library_uninstall_clear_caches();
	return;
}

if ( is_multisite() && function_exists( 'get_sites' ) && function_exists( 'switch_to_blog' ) ) {
	$free_library_site_ids = get_sites(
		array(
			'fields' => 'ids',
			'number' => 0,
		)
	);
	foreach ( (array) $free_library_site_ids as $free_library_site_id ) {
		switch_to_blog( (int) $free_library_site_id );
		free_library_uninstall_site();
		restore_current_blog();
	}
	free_library_uninstall_delete_site_options();
} else {
	free_library_uninstall_site();
}

free_library_uninstall_delete_user_meta();
free_library_uninstall_remove_directory( free_library_uninstall_protected_root() );
