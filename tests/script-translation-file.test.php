<?php
/**
 * Regression for serving the React translation catalogue as a versioned file.
 *
 * @package FreeLibrary
 */

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );
define( 'FREE_LIBRARY_VERSION', '9.9.9' );
define( 'FREE_LIBRARY_PLUGIN_URL', 'https://example.test/wp-content/plugins/free-library/' );

$work_dir = sys_get_temp_dir() . '/free-library-script-translation-' . getmypid() . '/';
mkdir( $work_dir . 'languages', 0777, true );
define( 'FREE_LIBRARY_PLUGIN_DIR', $work_dir );

if ( ! class_exists( '_WP_Dependency' ) ) {
	// phpcs:ignore PEAR.NamingConventions.ValidClassName.StartWithCapital, Generic.Classes.OpeningBraceSameLine.ContentAfterBrace
	class _WP_Dependency {
		/**
		 * Script dependencies.
		 *
		 * @var array<int,string>
		 */
		public $deps = array();

		/**
		 * Source.
		 *
		 * @var string
		 */
		public $src = '';

		/**
		 * Version.
		 *
		 * @var string
		 */
		public $ver = '';

		/**
		 * Footer flag.
		 *
		 * @var bool
		 */
		public $footer = false;
	}
}

$GLOBALS['stl_locale']    = 'de_DE_formal';
$GLOBALS['stl_registered'] = array();
$GLOBALS['stl_filters']   = array();

/**
 * Selected locale stub.
 *
 * @return string Locale.
 */
function iarf_locale_selected_v1(): string {
	return (string) $GLOBALS['stl_locale'];
}

/**
 * Script registry stub.
 *
 * @param string $handle Handle.
 * @param string $list   Registry list.
 * @return bool Whether registered.
 */
function wp_script_is( string $handle, string $list = 'enqueued' ): bool {
	unset( $list );
	return isset( $GLOBALS['stl_registered'][ $handle ] );
}

/**
 * Script dependency stub.
 *
 * @return object Registry with a query method.
 */
function wp_scripts(): object {
	return new class() {
		/**
		 * Return the registered dependency.
		 *
		 * @param string $handle Handle.
		 * @param string $list   List.
		 * @return mixed Dependency.
		 */
		public function query( string $handle, string $list ) {
			unset( $list );
			return $GLOBALS['stl_registered'][ $handle ] ?? false;
		}
	};
}

/**
 * Register stub.
 *
 * @param string            $handle Handle.
 * @param string            $src    Source.
 * @param array<int,string> $deps   Dependencies.
 * @param string            $ver    Version.
 * @param bool              $footer Footer.
 * @return bool True.
 */
function wp_register_script( string $handle, string $src, array $deps = array(), string $ver = '', bool $footer = false ): bool {
	$dependency                         = new _WP_Dependency();
	$dependency->deps                   = $deps;
	$dependency->src                    = $src;
	$dependency->ver                    = $ver;
	$dependency->footer                 = $footer;
	$GLOBALS['stl_registered'][ $handle ] = $dependency;
	return true;
}

/**
 * Filter stub.
 *
 * @param string   $hook     Hook.
 * @param callable $callback Callback.
 * @return bool True.
 */
function add_filter( string $hook, $callback ): bool {
	$GLOBALS['stl_filters'][ $hook ][] = $callback;
	return true;
}

/**
 * Action stub.
 *
 * @param string   $hook     Hook.
 * @param callable $callback Callback.
 * @return bool True.
 */
function add_action( string $hook, $callback ): bool {
	return add_filter( $hook, $callback );
}

require dirname( __DIR__ ) . '/free-library/includes/class-free-library-localisation.php';

/**
 * Stop the run with a failure message.
 *
 * @param bool   $condition Expectation.
 * @param string $message   Failure text.
 * @return void
 */
function stl_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 );
	}
}

// Without a catalogue file core's inline delivery stands.
wp_register_script( 'free-library-react', 'https://example.test/app.js' );
free_library_serve_script_translations_as_file_v1( 'free-library-react' );
stl_assert( ! isset( $GLOBALS['stl_registered']['free-library-react-i18n'] ), 'A locale without a file must not register one.' );
stl_assert( array() === free_library_script_translation_files_v1(), 'A locale without a file must not be marked as served.' );
stl_assert( empty( $GLOBALS['stl_filters']['pre_load_script_translations'] ), 'A locale without a file must keep core inline delivery.' );

// With a file it becomes a dependency whose version carries the plugin version and a content hash.
$file = $work_dir . 'languages/free-library-de_DE_formal-free-library-react.js';
file_put_contents( $file, 'wp.i18n.setLocaleData({});' );
$hash = substr( md5_file( $file ), 0, 8 );
free_library_serve_script_translations_as_file_v1( 'free-library-react' );
$registered = $GLOBALS['stl_registered']['free-library-react-i18n'] ?? null;
stl_assert( $registered instanceof _WP_Dependency, 'A locale with a file must register the file script.' );
stl_assert( array( 'wp-i18n' ) === $registered->deps, 'The file must wait for wp-i18n.' );
stl_assert( 'https://example.test/wp-content/plugins/free-library/languages/free-library-de_DE_formal-free-library-react.js' === $registered->src, 'The file address must point into the plugin languages folder.' );
stl_assert( '9.9.9.' . $hash === $registered->ver, 'The file version must be the plugin version plus the content hash.' );
stl_assert( true === $registered->footer, 'The file must load in the footer with the app.' );
stl_assert( in_array( 'free-library-react-i18n', $GLOBALS['stl_registered']['free-library-react']->deps, true ), 'The app must depend on its catalogue file.' );
stl_assert( array( 'free-library-react' => true ) === free_library_script_translation_files_v1(), 'The handle must be recorded as served.' );
stl_assert( array( 'free_library_skip_inline_translations_v1' ) === $GLOBALS['stl_filters']['pre_load_script_translations'], 'The inline delivery filter must be added once.' );

// Calling it again must not duplicate the dependency.
free_library_serve_script_translations_as_file_v1( 'free-library-react' );
stl_assert( 1 === count( array_keys( $GLOBALS['stl_registered']['free-library-react']->deps, 'free-library-react-i18n', true ) ), 'The dependency must not be added twice.' );

// The filter stops core inlining only for the served handle and domain.
stl_assert( false === free_library_skip_inline_translations_v1( null, 'x.json', 'free-library-react', 'free-library' ), 'Core must be told there is nothing to inline for the served handle.' );
stl_assert( null === free_library_skip_inline_translations_v1( null, 'x.json', 'other-handle', 'free-library' ), 'Other handles must be left to core.' );
stl_assert( 'kept' === free_library_skip_inline_translations_v1( 'kept', 'x.json', 'free-library-react', 'other-domain' ), 'Other domains must be left to core.' );

unlink( $file );
rmdir( $work_dir . 'languages' );
rmdir( $work_dir );
echo "Script translation file regression passed.\n";
