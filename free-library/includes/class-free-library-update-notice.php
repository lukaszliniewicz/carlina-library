<?php
/**
 * Tells WordPress about new versions, which are published on GitHub.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Answers WordPress when it looks for updates.
 *
 * The header `Update URI` in free-library.php keeps WordPress.org out of it and
 * makes WordPress ask this filter instead, twice a day like for every plugin.
 * What it does with the answer is WordPress's: the notice in the list of
 * plugins, the button and the automatic updates that an administrator may
 * switch on.
 */
final class Free_Library_Update_Notice {

	/** Where the releases are. The header `Update URI` says the same. */
	private const REPOSITORY = 'https://github.com/lukaszliniewicz/carlina-library';

	/** The newest release, as data. */
	private const NEWEST = 'https://api.github.com/repos/lukaszliniewicz/carlina-library/releases/latest';

	/** The plugin among the files of a release. */
	private const PACKAGE = 'free-library.zip';

	/** Add the hooks. */
	public static function register_hooks(): void {
		add_filter( 'update_plugins_github.com', array( self::class, 'answer' ), 10, 3 );
	}

	/**
	 * The newest release, for this plugin and no other from GitHub.
	 *
	 * @param mixed $update      What is known so far: false, or the answer of another callback.
	 * @param mixed $plugin_data The plugin's header.
	 * @param mixed $plugin_file The plugin's file, below the folder of plugins.
	 * @return mixed `version`, `url` and `package`, or what was known so far.
	 */
	public static function answer( $update, $plugin_data, $plugin_file ) {
		if ( plugin_basename( FREE_LIBRARY_PLUGIN_DIR . 'free-library.php' ) !== $plugin_file || ! self::is_wanted() ) {
			return $update;
		}
		$version = self::newest();
		if ( null === $version ) {
			return $update;
		}
		return array(
			'version' => $version,
			'url'     => self::REPOSITORY . "/releases/tag/v{$version}",
			'package' => self::REPOSITORY . "/releases/download/v{$version}/" . self::PACKAGE,
		);
	}

	/** Whether this site looks for new versions itself. A site whose host installs them does not. */
	private static function is_wanted(): bool {
		$context = Free_Library_Installation_Context::get_current();
		/**
		 * Filters whether the Library asks GitHub for its newest release.
		 *
		 * @param bool $wanted True, except where a host looks after the plugin.
		 */
		return (bool) apply_filters( 'free_library_update_check', Free_Library_Installation_Context::COMPATIBILITY_PROFILE_IARF !== $context['compatibility_profile'] );
	}

	/** The version of the newest release that holds the plugin, or null when there is no clear answer. */
	private static function newest(): ?string {
		$response = wp_safe_remote_get(
			self::NEWEST,
			array(
				'timeout'             => 5,
				'redirection'         => 0,
				'limit_response_size' => 512 * KB_IN_BYTES,
				// WordPress would send the site's address.
				'user-agent'          => 'Carlina-Library/' . FREE_LIBRARY_VERSION,
				'headers'             => array( 'Accept' => 'application/vnd.github+json' ),
			)
		);
		if ( 200 !== wp_remote_retrieve_response_code( $response ) ) {
			return null;
		}
		$release = json_decode( wp_remote_retrieve_body( $response ), true );
		if ( ! is_array( $release ) || ! is_string( $release['tag_name'] ?? null ) || 1 !== preg_match( '/^v([0-9]+\.[0-9]+\.[0-9]+)$/D', $release['tag_name'], $tag ) ) {
			return null;
		}
		$files = is_array( $release['assets'] ?? null ) ? array_column( $release['assets'], 'name' ) : array();
		return in_array( self::PACKAGE, $files, true ) ? $tag[1] : null;
	}
}
