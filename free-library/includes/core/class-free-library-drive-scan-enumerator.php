<?php
/**
 * Lists a folder of Google Drive into the scan store (ADR-0229).
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

if ( ! class_exists( 'Free_Library_Folder_Scan_Enumerator', false ) ) {
	require_once __DIR__ . '/class-free-library-folder-scan-enumerator.php';
}

/** Drive gives one folder at a time, a thousand files in an answer. */
final class Free_Library_Drive_Scan_Enumerator extends Free_Library_Folder_Scan_Enumerator {
	/** Name of what an observation of this kind of server rests on. */
	protected function observation_kind(): string {
		return 'drive-md5-v1';
	}
}
