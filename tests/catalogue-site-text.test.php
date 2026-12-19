<?php
// phpcs:ignoreFile WordPress.Files.FileName.NotHyphenatedLowercase -- Standalone contract fixture path is fixed by the PHP contract runner.
/**
 * The catalogue heading and summary as a declared site text group.
 *
 * @package FreeLibrary
 */

declare( strict_types=1 );

define( 'ABSPATH', __DIR__ . '/' );
define( 'ARRAY_A', 'ARRAY_A' );

$GLOBALS['cst_option_row']    = null;
$GLOBALS['cst_filters']       = array();
$GLOBALS['cst_hooks']         = array();
$GLOBALS['cst_site_text']     = null;
$GLOBALS['cst_locale']        = 'en_US';
$GLOBALS['cst_assertions']    = 0;

class WP_Error {
	private $code;
	private $message;

	public function __construct( $code = '', $message = '' ) {
		$this->code    = $code;
		$this->message = $message;
	}

	public function get_error_code() {
		return $this->code;
	}

	public function get_error_message() {
		return $this->message;
	}
}

function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

function __( $message, $domain = null ) {
	unset( $domain );
	return $message;
}

function maybe_serialize( $value ) {
	return is_array( $value ) ? serialize( $value ) : $value;
}

function maybe_unserialize( $value ) {
	$result = @unserialize( (string) $value );
	return false === $result && 'b:0;' !== $value ? $value : $result;
}

function apply_filters( $hook, $value, ...$args ) {
	$GLOBALS['cst_filters'][] = array( $hook, $value, $args );
	if ( 'iarf_site_text' === $hook && is_callable( $GLOBALS['cst_site_text'] ) ) {
		return ( $GLOBALS['cst_site_text'] )( $value, $args[0] ?? '', $args[1] ?? '', $args[2] ?? '' );
	}
	return $value;
}

function add_filter( $hook, $callback, $priority = 10, $accepted_args = 1 ) {
	$GLOBALS['cst_hooks'][] = array( $hook, $callback, $priority, $accepted_args );
	return true;
}

function get_option( $name, $default = false ) {
	if ( 'free_library_public_content_languages' === $name ) {
		return array( 'de', 'pl' );
	}
	return $default;
}

function free_library_localization_feature_enabled() {
	return true;
}

function free_library_get_languages() {
	return array(
		'en' => 'English',
		'de' => 'Deutsch',
		'pl' => 'Polski',
	);
}

function free_library_normalize_language_code( $input, $fallback = 'en' ) {
	$value = trim( str_replace( '_', '-', (string) $input ) );
	return '' === $value ? $fallback : $value;
}

function determine_locale() {
	return $GLOBALS['cst_locale'];
}

/**
 * Request-scoped router fake: only the published content language is read.
 */
class Free_Library_Router {
	private static $instance = null;
	public $content_language = null;

	public static function instance() {
		if ( null === self::$instance ) {
			self::$instance = new self();
		}
		return self::$instance;
	}

	public function content_language() {
		return $this->content_language;
	}
}

/**
 * Options-row fake for the exact public presentation read.
 */
class Catalogue_Site_Text_WPDB {
	public $options    = 'wp_options';
	public $prefix     = 'wp_';
	public $last_error = '';

	public function prepare( $query, ...$args ) {
		return array(
			'query' => $query,
			'args'  => $args,
		);
	}

	public function get_row( $prepared, $output = null ) {
		unset( $prepared, $output );
		if ( null === $GLOBALS['cst_option_row'] ) {
			return null;
		}
		return array( 'option_value' => $GLOBALS['cst_option_row'] );
	}
}

global $wpdb;
$wpdb = new Catalogue_Site_Text_WPDB();

require_once dirname( __DIR__ ) . '/free-library/includes/equivalents-v1/class-public-equivalents-v1.php';
require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-public-equivalents.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-public-presentation.php';
require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-catalogue-site-text.php';

/**
 * Stop the fixture on an unmet invariant.
 *
 * @param bool   $condition Fixture condition.
 * @param string $message Failure context.
 * @return void
 */
function cst_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
	++$GLOBALS['cst_assertions'];
}

/**
 * Store one canonical presentation row.
 *
 * @param string $name Catalogue name.
 * @param string $summary Catalogue summary.
 * @return void
 */
function cst_store( string $name = 'My Catalogue', string $summary = 'A plain-text catalogue summary.' ): void {
	$GLOBALS['cst_option_row'] = serialize(
		array(
			'schema_version'    => 1,
			'revision'          => 1,
			'catalogue_name'    => $name,
			'catalogue_summary' => $summary,
		)
	);
}

/**
 * Reset request-local state.
 *
 * @return void
 */
function cst_reset(): void {
	$GLOBALS['cst_filters']                    = array();
	$GLOBALS['cst_site_text']                 = null;
	$GLOBALS['cst_locale']                    = 'en_US';
	Free_Library_Router::instance()->content_language = null;
	Free_Library_Public_Equivalents::reset_launch_set();
}

cst_store();

// The declared group is pull-only, labelled and shaped as the plugin expects.
cst_reset();
Free_Library_Catalogue_Site_Text::register_hooks();
cst_assert(
	array( array( 'iarf_site_text_groups', array( Free_Library_Catalogue_Site_Text::class, 'declare_group' ), 10, 1 ) ) === $GLOBALS['cst_hooks'],
	'the group declaration registers on the site text group filter'
);
$groups = Free_Library_Catalogue_Site_Text::declare_group( null );
cst_assert(
	array(
		'label'   => 'Library catalogue heading',
		'strings' => array( Free_Library_Catalogue_Site_Text::class, 'declared_strings' ),
		'display' => array(),
	) === ( $groups['library.catalogue'] ?? null ),
	'the group has the documented key, label, strings callable and empty display list'
);
cst_assert( array( 'library.catalogue' ) === array_keys( $groups ), 'the declaration adds exactly one group' );
$declared = Free_Library_Catalogue_Site_Text::declared_strings();
cst_assert(
	array(
		array( 'value' => 'My Catalogue', 'format' => 'plain' ),
		array( 'value' => 'A plain-text catalogue summary.', 'format' => 'plain' ),
	) === $declared,
	'the declared strings are the stored name and summary as plain text'
);

// Language: a prefixed listing decides; otherwise the account locale, if launched.
cst_reset();
Free_Library_Router::instance()->content_language = 'pl';
$GLOBALS['cst_locale']                           = 'de_DE';
cst_assert( 'pl' === Free_Library_Catalogue_Site_Text::request_language(), 'the prefixed listing language wins over the account language' );

cst_reset();
$GLOBALS['cst_locale'] = 'pl_PL';
cst_assert( 'pl' === Free_Library_Catalogue_Site_Text::request_language(), 'an un-prefixed request uses its launched account language' );

cst_reset();
$GLOBALS['cst_locale'] = 'en_US';
cst_assert( '' === Free_Library_Catalogue_Site_Text::request_language(), 'English resolves no localisation' );

cst_reset();
$GLOBALS['cst_locale'] = 'fr_FR';
cst_assert( '' === Free_Library_Catalogue_Site_Text::request_language(), 'an unlaunched account language resolves no localisation' );

// A hit returns the translated values and their language.
cst_reset();
$GLOBALS['cst_site_text'] = static function ( $value, $group, $format ) {
	if ( 'library.catalogue' !== $group || 'plain' !== $format ) {
		return $value;
	}
	$translated = array(
		'My Catalogue'                  => 'Mein Katalog',
		'A plain-text catalogue summary.' => 'Eine Zusammenfassung.',
	);
	return $translated[ $value ] ?? $value;
};
$hit = Free_Library_Public_Presentation::public_projection_for_language( 'de' );
cst_assert(
	array(
		'catalogue_name'    => 'Mein Katalog',
		'catalogue_summary' => 'Eine Zusammenfassung.',
		'display_language'  => 'de',
		'name_language'     => 'de',
		'summary_language'  => 'de',
	) === $hit,
	'a filter hit returns the translated values and their language'
);
cst_assert(
	array(
		array( 'iarf_site_text', 'My Catalogue', array( 'library.catalogue', 'plain', 'de' ) ),
		array( 'iarf_site_text', 'A plain-text catalogue summary.', array( 'library.catalogue', 'plain', 'de' ) ),
	) === array_slice( $GLOBALS['cst_filters'], -2 ),
	'each stored value is offered to the filter with the group, format and language'
);

// A miss keeps the stored values and reports English; the editor source never changes.
cst_reset();
$GLOBALS['cst_site_text'] = static function ( $value ) {
	return $value;
};
$miss = Free_Library_Public_Presentation::public_projection_for_language( 'de' );
cst_assert(
	array(
		'catalogue_name'    => 'My Catalogue',
		'catalogue_summary' => 'A plain-text catalogue summary.',
		'display_language'  => 'en',
		'name_language'     => 'en',
		'summary_language'  => 'en',
	) === $miss,
	'a filter miss keeps the stored values and reports English'
);
cst_assert(
	array(
		'catalogue_name'    => 'My Catalogue',
		'catalogue_summary' => 'A plain-text catalogue summary.',
	) === Free_Library_Public_Presentation::public_projection(),
	'the editing source projection stays exactly the stored values'
);

// Unusable and unchanged answers never replace the stored text.
cst_reset();
$GLOBALS['cst_site_text'] = static function ( $value ) {
	return 'My Catalogue' === $value ? 'Mein Katalog' : '   ';
};
$partial = Free_Library_Public_Presentation::public_projection_for_language( 'de' );
cst_assert( 'Mein Katalog' === $partial['catalogue_name'], 'a usable answer replaces only its own value' );
cst_assert( 'A plain-text catalogue summary.' === $partial['catalogue_summary'], 'an unusable answer keeps the stored value' );
cst_assert( 'de' === $partial['display_language'], 'one replaced value is enough to report the reader language' );
cst_assert( 'de' === $partial['name_language'] && 'en' === $partial['summary_language'], 'each field reports its own language so an untranslated neighbour is not mistagged' );

// Without a language, the values are never offered to the filter.
cst_reset();
$GLOBALS['cst_site_text'] = static function ( $value ) {
	return 'never';
};
$english = Free_Library_Public_Presentation::public_projection_for_language( '' );
cst_assert( 'My Catalogue' === $english['catalogue_name'] && 'en' === $english['display_language'], 'no language keeps the stored copy and reports English' );
cst_assert( array() === $GLOBALS['cst_filters'], 'no language never calls the site text filter' );

echo 'Catalogue site text passed (' . (int) $GLOBALS['cst_assertions'] . " assertions).\n";
