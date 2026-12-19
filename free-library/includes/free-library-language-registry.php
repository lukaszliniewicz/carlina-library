<?php
/**
 * Shared content-language registry reads and the retained display fallback.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

require_once __DIR__ . '/free-library-language-normalization.php';

/**
 * Return one request-local memo bucket shared by schema and registry probes.
 *
 * @param string $bucket Stable internal bucket name.
 * @return array<string,mixed> Mutable bucket by reference.
 */
function &free_library_request_memo_bucket( $bucket ) {
	static $buckets = array();
	if ( ! isset( $buckets[ $bucket ] ) || ! is_array( $buckets[ $bucket ] ) ) {
		$buckets[ $bucket ] = array();
	}
	return $buckets[ $bucket ];
}

/**
 * Forget the enabled-language registry memo for this request.
 *
 * @return void
 */
function free_library_language_registry_memo_reset() {
	$memo = &free_library_request_memo_bucket( 'language_registry' );
	$memo = array();
}

/**
 * Return the shared content-language registry table for one database port.
 *
 * The registry keeps its compatibility name (see the note on
 * Free_Library_Database::get_table_name()); deriving it from the supplied port
 * keeps these reads on the captured driver rather than the global connection.
 *
 * @param object $database WordPress-compatible database port.
 * @return string Prefixed table name.
 */
function free_library_shared_language_table_name( $database ) {
	return (string) $database->prefix . 'iarf_content_languages';
}

/**
 * Read enabled content-language labels, retaining the bundled display fallback.
 *
 * @return array<string,mixed>
 */
function free_library_get_languages() {
	global $wpdb;
	$has_driver = is_object( $wpdb ) && isset( $wpdb->prefix ) && is_string( $wpdb->prefix );
	if ( $has_driver ) {
		$memo = &free_library_request_memo_bucket( 'language_registry' );
		if (
			array_key_exists( 'driver', $memo )
			&& $memo['driver'] === $wpdb
			&& ( $memo['prefix'] ?? null ) === $wpdb->prefix
			&& array_key_exists( 'languages', $memo )
		) {
			return $memo['languages'];
		}
	}

	$languages = free_library_read_languages( $has_driver ? $wpdb : null );
	if ( $has_driver ) {
		$memo['driver']    = $wpdb;
		$memo['prefix']    = $wpdb->prefix;
		$memo['languages'] = $languages;
	}

	return $languages;
}

/**
 * Read the current enabled-language registry once per request.
 *
 * @param object|null $database Captured WordPress database driver, when present.
 * @return array<string,mixed>
 */
function free_library_read_languages( $database ) {
	$fallback = array(
		'en' => __( 'English', 'free-library' ),
		'es' => __( 'Spanish', 'free-library' ),
		'fr' => __( 'French', 'free-library' ),
		'de' => __( 'German', 'free-library' ),
		'it' => __( 'Italian', 'free-library' ),
		'pt' => __( 'Portuguese', 'free-library' ),
		'ru' => __( 'Russian', 'free-library' ),
		'zh' => __( 'Chinese', 'free-library' ),
		'ja' => __( 'Japanese', 'free-library' ),
		'ko' => __( 'Korean', 'free-library' ),
		'ar' => __( 'Arabic', 'free-library' ),
		'hi' => __( 'Hindi', 'free-library' ),
		'bn' => __( 'Bengali', 'free-library' ),
		'nl' => __( 'Dutch', 'free-library' ),
		'id' => __( 'Indonesian', 'free-library' ),
		'tr' => __( 'Turkish', 'free-library' ),
		'pl' => __( 'Polish', 'free-library' ),
		'hu' => __( 'Hungarian', 'free-library' ),
		'sv' => __( 'Swedish', 'free-library' ),
		'uk' => __( 'Ukrainian', 'free-library' ),
		'vi' => __( 'Vietnamese', 'free-library' ),
	);

	// The host plugin owns the shared registry when it is available.  Keep
	// the Library usable on standalone installs by falling back to the bundled
	// ISO list above.
	if ( ! is_object( $database ) ) {
		return $fallback;
	}

	$table  = free_library_shared_language_table_name( $database );
	$exists = $database->get_var( $database->prepare( 'SHOW TABLES LIKE %s', $database->esc_like( $table ) ) );
	if ( $exists !== $table ) {
		return $fallback;
	}

	$rows = $database->get_results(
		$database->prepare(
			'SELECT language_code, english_name, native_name FROM %i WHERE enabled = 1 ORDER BY sort_order ASC, language_code ASC',
			$table
		),
		ARRAY_A
	);
	if ( empty( $rows ) ) {
		return $fallback;
	}

	$languages = array();
	foreach ( $rows as $row ) {
		$code = free_library_normalize_language_code( $row['language_code'], 'und' );
		if ( 'und' === $code ) {
			continue;
		}
		$languages[ $code ] = ! empty( $row['native_name'] ) ? $row['native_name'] : $row['english_name'];
	}

	return ! empty( $languages ) ? $languages : $fallback;
}

/**
 * Get a display label using the supplied current registry or a fresh lookup.
 *
 * @param mixed $code      Raw code input.
 * @param mixed $languages Optional current registry map; other values preserve the direct lookup.
 * @return mixed
 */
function free_library_get_language_label( $code, $languages = null ) {
	$code = free_library_normalize_language_code( $code, 'und' );
	if ( ! is_array( $languages ) ) {
		$languages = free_library_get_languages();
	}
	if ( isset( $languages[ $code ] ) ) {
		return $languages[ $code ];
	}
	$base = strtolower( strtok( $code, '-' ) );
	return isset( $languages[ $base ] ) ? $languages[ $base ] : strtoupper( $code );
}

/**
 * YouTube's embed/caption APIs use a primary ISO language in places where the
 * Library retains the complete BCP 47 content tag.
 *
 * @param mixed $code Raw code input.
 * @return string
 */
function free_library_get_youtube_language_code( $code ) {
	$code = free_library_normalize_language_code( $code, 'und' );
	if ( 'und' === $code ) {
		return 'en';
	}
	return strtolower( strtok( $code, '-' ) );
}

/**
 * Read only persisted registry records, without substituting display defaults.
 *
 * These uncached reads must observe native diagnostics before another query can
 * replace them. An empty array is a healthy empty registry; false is unavailable.
 *
 * @return array<int, array<string, mixed>>|false Observed records or unavailable.
 */
function free_library_read_content_language_records(): array|false {
	$database = $GLOBALS['wpdb'] ?? null;
	if ( ! is_object( $database ) || ! isset( $database->prefix ) || ! is_string( $database->prefix ) ) {
		return false;
	}

	try {
		$table  = free_library_shared_language_table_name( $database );
		$exists = $database->get_var( $database->prepare( 'SHOW TABLES LIKE %s', $database->esc_like( $table ) ) );
		if ( '' !== ( get_object_vars( $database )['last_error'] ?? null ) || $exists !== $table ) {
			return false;
		}
		$rows = $database->get_results(
			$database->prepare( 'SELECT language_code, english_name, native_name, text_direction, enabled, sort_order, is_default, youtube_code FROM %i ORDER BY sort_order ASC, language_code ASC', $table ),
			ARRAY_A
		);
		if ( '' !== ( get_object_vars( $database )['last_error'] ?? null ) || ! is_array( $rows ) || ! array_is_list( $rows ) ) {
			return false;
		}
		$columns = array( 'language_code', 'english_name', 'native_name', 'text_direction', 'enabled', 'sort_order', 'is_default', 'youtube_code' );
		$records = array();
		foreach ( $rows as $row ) {
			if ( ! is_array( $row ) ) {
				return false;
			}
			$record = array();
			foreach ( $columns as $column ) {
				if ( ! array_key_exists( $column, $row ) || ( null !== $row[ $column ] && ! is_scalar( $row[ $column ] ) ) ) {
					return false;
				}
				$record[ $column ] = $row[ $column ];
			}
			$record['language_code'] = free_library_normalize_language_code( $record['language_code'], 'und' );
			$record['enabled']       = ! empty( $record['enabled'] );
			$record['is_default']    = ! empty( $record['is_default'] );
			$record['sort_order']    = (int) $record['sort_order'];
			$records[]               = $record;
		}
		return $records;
	} catch ( Throwable $error ) {
		return false;
	}
}

/**
 * Return registry records with the existing ordinary-read display fallback.
 *
 * @return array<int, array<string, mixed>> Registry or display-default records.
 */
function free_library_get_content_language_records(): array {
	$records = free_library_read_content_language_records();
	if ( false !== $records && ! empty( $records ) ) {
		return $records;
	}

	$records = array();
	$order   = 0;
	foreach ( free_library_get_languages() as $code => $label ) {
		$records[] = array(
			'language_code'  => $code,
			'english_name'   => $label,
			'native_name'    => $label,
			'text_direction' => in_array( $code, array( 'ar', 'he', 'fa', 'ur' ), true ) ? 'rtl' : 'ltr',
			'enabled'        => true,
			'sort_order'     => $order++,
			'is_default'     => 'en' === $code,
			'youtube_code'   => free_library_get_youtube_language_code( $code ),
		);
	}
	return $records;
}
