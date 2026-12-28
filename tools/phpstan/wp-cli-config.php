<?php
/**
 * Analysis-only symbols of WP-CLI's tool for wp-config.php; never load at runtime.
 *
 * Signatures follow wp-config-transformer 1.4 and WP-CLI 2.12.0. Scan without executing.
 *
 * @package FreeLibrary
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO, Generic.Files.OneObjectStructurePerFile

namespace WP_CLI\Utils {
	/**
	 * Find the wp-config.php of the site.
	 *
	 * @return string|false
	 */
	function locate_wp_config() {
		return false;
	}
}

namespace {
	/** Reads and changes constants in wp-config.php. */
	class WPConfigTransformer {
		/**
		 * Open the file.
		 *
		 * @param string $wp_config_path Path of the file.
		 * @throws Exception When the file cannot be written.
		 */
		public function __construct( $wp_config_path ) {
			unset( $wp_config_path );
		}

		/**
		 * Whether the file defines something.
		 *
		 * @param string $type Kind: constant or variable.
		 * @param string $name Its name.
		 * @return bool
		 * @throws Exception When the file is empty.
		 */
		public function exists( $type, $name ) {
			unset( $type, $name );
			return false;
		}

		/**
		 * Change or add a definition.
		 *
		 * @param string              $type    Kind: constant or variable.
		 * @param string              $name    Its name.
		 * @param string              $value   Its value.
		 * @param array<string,mixed> $options How to write it.
		 * @return bool Whether the file was changed.
		 * @throws Exception When there is no place for it.
		 */
		public function update( $type, $name, $value, array $options = array() ) {
			unset( $type, $name, $value, $options );
			return true;
		}
	}
}
