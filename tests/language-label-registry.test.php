<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase, WordPress.Files.FileName.InvalidClassFileName -- Preserve the requested dotted contract-test filename with its synthetic driver.
/**
 * Verify current language-registry reads and supplied label-map behavior.
 *
 * @package Free_Library
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
}
if ( ! defined( 'ARRAY_A' ) ) {
	define( 'ARRAY_A', 'ARRAY_A' );
}

$GLOBALS['language_label_registry_translations'] = array();

/* phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- These exact WordPress functions are the only global stubs needed to load the actual helper module. */
/* phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- Keep this standalone test's minimal stubs, finite driver, and assertions self-contained. */
/**
 * Ignore hook registrations while loading the real helper module.
 *
 * @param mixed ...$arguments Registered hook arguments.
 * @return void
 */
function add_action( ...$arguments ) {
	unset( $arguments );
}

/**
 * Return deterministic translated labels and record the requested domain.
 *
 * @param string $text Text to translate.
 * @param string $domain Text domain.
 * @return string Controlled translated label.
 */
function __( $text, $domain ) {
	$GLOBALS['language_label_registry_translations'][] = array( $text, $domain );
	return $domain . ':' . $text;
}

/**
 * Return controlled text for fixture-only assertion diagnostics.
 *
 * @param string $text Diagnostic text.
 * @return string The supplied diagnostic text.
 */
function esc_html( $text ) {
	return $text;
}
/* phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound */

/** Finite recording driver for the actual language-registry helper. */
final class Free_Library_Language_Label_Registry_Test_Database {
	/**
	 * Synthetic WordPress table prefix.
	 *
	 * @var string
	 */
	public $prefix;

	/**
	 * Last-error diagnostic from the queued registry read.
	 *
	 * @var string
	 */
	public $last_error;

	/**
	 * Queued responses and recorded database observations.
	 *
	 * @var array<string,mixed>
	 */
	public $state;

	/**
	 * Queue responses and configure access witnessing.
	 *
	 * @param array<int,mixed> $table_responses Table-presence results.
	 * @param array<int,mixed> $result_responses Registry row results.
	 * @param string           $last_error Last-error diagnostic.
	 * @param bool             $throw_on_access Throw on database access.
	 */
	public function __construct( $table_responses = array(), $result_responses = array(), $last_error = '', $throw_on_access = false ) {
		$this->prefix     = 'wp_fixture_';
		$this->last_error = $last_error;
		$this->state      = array(
			'calls'            => array(),
			'prepared'         => array(),
			'queries'          => array(),
			'formats'          => array(),
			'table_responses'  => $table_responses,
			'result_responses' => $result_responses,
			'throw_on_access'  => $throw_on_access,
		);
	}

	/** Record access and fail when calls are forbidden.
	 *
	 * @param string $method Database method.
	 * @return void
	 * @throws RuntimeException When access is forbidden.
	 */
	private function record_access( $method ) {
		$this->state['calls'][] = $method;
		if ( $this->state['throw_on_access'] ) {
			throw new RuntimeException( 'Unexpected database access.' );
		}
	}

	/** Record the template and return an opaque key.
	 *
	 * @param string $template Template.
	 * @param mixed  ...$arguments Values.
	 * @return string Opaque key.
	 */
	public function prepare( $template, ...$arguments ) {
		$this->record_access( 'prepare' );
		$key                       = 'language_registry_query_' . count( $this->state['prepared'] );
		$this->state['prepared'][] = array(
			'template' => $template,
			'args'     => array_values( $arguments ),
			'key'      => $key,
		);
		return $key;
	}

	/**
	 * Escape LIKE wildcards exactly as WordPress does.
	 *
	 * @param string $text Literal text.
	 * @return string Escaped text.
	 */
	public function esc_like( $text ) {
		return addcslashes( (string) $text, '_%\\' );
	}

	/** Return the queued table-presence result.
	 *
	 * @param string $query Prepared key.
	 * @return mixed Queued response or null.
	 */
	public function get_var( $query ) {
		$this->record_access( 'get_var' );
		$this->state['queries'][] = $query;
		return empty( $this->state['table_responses'] ) ? null : array_shift( $this->state['table_responses'] );
	}

	/** Return the queued registry result.
	 *
	 * @param string $query Prepared key.
	 * @param mixed  $output Requested format.
	 * @return mixed Queued rows or null.
	 */
	public function get_results( $query, $output = null ) {
		$this->record_access( 'get_results' );
		$this->state['queries'][] = $query;
		$this->state['formats'][] = $output;
		return empty( $this->state['result_responses'] ) ? null : array_shift( $this->state['result_responses'] );
	}
}

/** Assert strict equality.
 *
 * @param mixed  $expected Expected value.
 * @param mixed  $actual Actual value.
 * @param string $message Failure context.
 * @return void
 * @throws RuntimeException When values differ.
 */
function language_label_registry_assert_same( $expected, $actual, $message ) {
	if ( $expected !== $actual ) {
		throw new RuntimeException( esc_html( $message ) );
	}
}

/** Assert the bundled fallback label.
 *
 * @param string $message Failure context.
 * @return void
 */
function language_label_registry_assert_bundled_fallback( $message ) {
	$languages = free_library_get_languages();
	language_label_registry_assert_same( 'free-library:English', $languages['en'] ?? null, $message );
}

/** Return expected prepared query records.
 *
 * @return array<int,array<string,mixed>> Expected records.
 */
function language_label_registry_expected_prepared_records() {
	$table = 'wp_fixture_iarf_content_languages';
	return array(
		array(
			'template' => 'SHOW TABLES LIKE %s',
			'args'     => array( addcslashes( $table, '_%\\' ) ),
			'key'      => 'language_registry_query_0',
		),
		array(
			'template' => 'SELECT language_code, english_name, native_name FROM %i WHERE enabled = 1 ORDER BY sort_order ASC, language_code ASC',
			'args'     => array( $table ),
			'key'      => 'language_registry_query_1',
		),
	);
}

/** Bind the disposable driver.
 *
 * @param Free_Library_Language_Label_Registry_Test_Database $database Driver.
 * @return void
 */
function language_label_registry_bind_database( $database ) {
	$GLOBALS['wpdb'] = $database; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Bind only the disposable driver used by this fixture.
}

/** Build a synthetic registry row.
 *
 * @param string $code Language code.
 * @param string $english English label.
 * @param string $native Native label.
 * @return array<string,string> Registry row.
 */
function language_label_registry_row( $code, $english, $native ) {
	return array(
		'language_code' => $code,
		'english_name'  => $english,
		'native_name'   => $native,
	);
}

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';

unset( $GLOBALS['wpdb'] );
$bundled = free_library_get_languages();
language_label_registry_assert_same( 'free-library:English', $bundled['en'] ?? null, 'No database driver must retain the bundled English label.' );
require_once dirname( __DIR__ ) . '/free-library/includes/equivalents-v1/class-public-equivalents-v1.php';
foreach ( IARF_Public_Equivalents_V1::PREFIX_LANGUAGES as $prefix_language ) {
	language_label_registry_assert_same( true, isset( $bundled[ $prefix_language ] ), "The bundled fallback must cover the prefix language {$prefix_language}." );
}
$translation_domains = array_values( array_unique( array_column( $GLOBALS['language_label_registry_translations'], 1 ) ) );
language_label_registry_assert_same( array( 'free-library' ), $translation_domains, 'Bundled labels must use the free-library text domain.' );

$registry_rows = array(
	language_label_registry_row( 'pt-br', 'Brazilian Portuguese', 'Português' ),
	language_label_registry_row( 'fr', 'French', 'Français' ),
	language_label_registry_row( 'en', 'English registry label', '' ),
	language_label_registry_row( 'und', 'Undefined', 'Undefined' ),
	language_label_registry_row( 'bad#', 'Invalid', 'Invalid' ),
);
$database      = new Free_Library_Language_Label_Registry_Test_Database(
	array( 'wp_fixture_iarf_content_languages' ),
	array( $registry_rows )
);
language_label_registry_bind_database( $database );
$languages = free_library_get_languages();
language_label_registry_assert_same(
	array(
		'pt-BR' => 'Português',
		'fr'    => 'Français',
		'en'    => 'English registry label',
	),
	$languages,
	'Registry reads must prefer native names, use English when native_name is empty, and skip und/invalid codes.'
);
language_label_registry_assert_same(
	array( 'prepare', 'get_var', 'prepare', 'get_results' ),
	$database->state['calls'],
	'A present registry must perform one presence probe followed by one rows read.'
);
language_label_registry_assert_same( language_label_registry_expected_prepared_records(), $database->state['prepared'], 'The helper must prepare the expected registry lookup.' );
language_label_registry_assert_same( array( 'language_registry_query_0', 'language_registry_query_1' ), $database->state['queries'], 'Reads must consume only prepared opaque keys.' );
language_label_registry_assert_same( array( ARRAY_A ), $database->state['formats'], 'Registry rows must use WordPress array format.' );
language_label_registry_assert_same( 'Português', free_library_get_language_label( 'PT_br', $languages ), 'Regional exact matches must use the native registry label.' );
language_label_registry_assert_same( 'Français', free_library_get_language_label( 'fr-CA', $languages ), 'Regional codes must fall back to the base registry label.' );
language_label_registry_assert_same( 'ZZ-ZZ', free_library_get_language_label( 'zz-zz', $languages ), 'Unknown codes must retain the uppercase display fallback.' );
language_label_registry_assert_same( 'UND', free_library_get_language_label( 'und', $languages ), 'The undefined code must retain its uppercase display fallback.' );
language_label_registry_assert_same( 'UND', free_library_get_language_label( 'invalid code', $languages ), 'Invalid codes must normalize to the undefined display fallback.' );

$no_call_database = new Free_Library_Language_Label_Registry_Test_Database( array(), array(), '', true );
language_label_registry_bind_database( $no_call_database );
$provided = array(
	'pt-BR' => 'Supplied native label',
	'fr'    => 'Supplied French label',
	'de'    => null,
	'es'    => null,
	'it'    => 17,
);
language_label_registry_assert_same( 'Supplied native label', free_library_get_language_label( 'pt-br', $provided ), 'A supplied map must win on an exact normalized key.' );
language_label_registry_assert_same( 'Supplied French label', free_library_get_language_label( 'fr-CA', $provided ), 'A supplied map must retain base-code fallback.' );
language_label_registry_assert_same( 'DE', free_library_get_language_label( 'de', $provided ), 'A null exact map value must use the uppercase fallback.' );
language_label_registry_assert_same( 'ES-MX', free_library_get_language_label( 'es-MX', $provided ), 'A null base map value must use the uppercase regional fallback.' );
language_label_registry_assert_same( 'ZZ-ZZ', free_library_get_language_label( 'zz-zz', $provided ), 'An unknown supplied-map key must use the uppercase fallback.' );
language_label_registry_assert_same( 17, free_library_get_language_label( 'it', $provided ), 'Supplied map values must not be coerced.' );
language_label_registry_assert_same( 'FR', free_library_get_language_label( 'fr', array() ), 'An explicitly empty map must not trigger the registry lookup.' );
language_label_registry_assert_same( array(), $no_call_database->state['calls'], 'Every supplied array map must avoid all database access.' );

$direct_database = new Free_Library_Language_Label_Registry_Test_Database(
	array( 'wp_fixture_iarf_content_languages', 'wp_fixture_iarf_content_languages' ),
	array(
		array( language_label_registry_row( 'pt-BR', 'Portuguese', 'Português v1' ) ),
		array( language_label_registry_row( 'pt-BR', 'Portuguese', 'Português v2' ) ),
	)
);
language_label_registry_bind_database( $direct_database );
language_label_registry_assert_same( 'Português v1', free_library_get_language_label( 'pt-br', 'not-a-map' ), 'A non-array optional value must preserve the fresh registry lookup.' );
language_label_registry_assert_same( 'Português v1', free_library_get_language_label( 'pt-br' ), 'A successive direct call reuses the request-local registry until reset.' );
language_label_registry_assert_same(
	array( 'prepare', 'get_var', 'prepare', 'get_results' ),
	$direct_database->state['calls'],
	'Successive direct lookups share one request-local registry query set.'
);
free_library_language_registry_memo_reset();
language_label_registry_assert_same( 'Português v2', free_library_get_language_label( 'pt-br' ), 'After a registry reset a fresh lookup reads the current registry value.' );
language_label_registry_assert_same(
	array( 'prepare', 'get_var', 'prepare', 'get_results', 'prepare', 'get_var', 'prepare', 'get_results' ),
	$direct_database->state['calls'],
	'Reset lookup re-reads the current registry once.'
);

$fallback_cases = array(
	array(
		new Free_Library_Language_Label_Registry_Test_Database( array( null ) ),
		array( 'prepare', 'get_var' ),
	),
	array(
		new Free_Library_Language_Label_Registry_Test_Database( array( 'wp_fixture_iarf_content_languages' ), array( null ), 'Synthetic read failure' ),
		array( 'prepare', 'get_var', 'prepare', 'get_results' ),
	),
	array(
		new Free_Library_Language_Label_Registry_Test_Database( array( 'wp_fixture_iarf_content_languages' ), array( array() ) ),
		array( 'prepare', 'get_var', 'prepare', 'get_results' ),
	),
	array(
		new Free_Library_Language_Label_Registry_Test_Database(
			array( 'wp_fixture_iarf_content_languages' ),
			array(
				array(
					language_label_registry_row( 'und', 'Undefined', 'Undefined' ),
					language_label_registry_row( 'bad#', 'Invalid', 'Invalid' ),
				),
			)
		),
		array( 'prepare', 'get_var', 'prepare', 'get_results' ),
	),
);
foreach ( $fallback_cases as $case ) {
	language_label_registry_bind_database( $case[0] );
	language_label_registry_assert_bundled_fallback( 'Fallback paths must return the bundled English label.' );
	language_label_registry_assert_same( $case[1], $case[0]->state['calls'], 'Fallback paths must preserve their finite lookup sequence.' );
}
