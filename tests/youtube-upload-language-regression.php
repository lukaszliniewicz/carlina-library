<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- This standalone fixture declares named WordPress and provider doubles.
/**
 * Regression coverage for canonical YouTube upload-language projection.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	define( 'ABSPATH', dirname( __DIR__ ) . DIRECTORY_SEPARATOR );
}

$GLOBALS['youtube_upload_language_ready']          = true;
$GLOBALS['youtube_upload_language_provider_calls'] = array();

/**
 * Escape assertion text for a runtime exception.
 *
 * @param string $text Assertion text.
 * @return string Escaped text.
 */
function esc_html( $text ) {
	return htmlspecialchars( $text, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8' );
}

/**
 * Assert one upload-language fixture condition.
 *
 * @param mixed  $condition Condition to check.
 * @param string $message   Failure description.
 * @return void
 * @throws RuntimeException When the assertion fails.
 */
function youtube_upload_language_assert( $condition, $message ) {
	if ( ! $condition ) {
		throw new RuntimeException( esc_html( $message ) );
	}
}

/**
 * Test-only WordPress error result consumed by the controller.
 */
final class WP_Error /* phpcs:ignore Universal.Files.SeparateFunctionsFromOO.Mixed -- This fixture declares WordPress function and class doubles together. */ {
	/**
	 * Error identifier.
	 *
	 * @var string
	 */
	private $code;
	/**
	 * Error message.
	 *
	 * @var string
	 */
	private $message;
	/**
	 * Error data.
	 *
	 * @var array<string, mixed>
	 */
	private $data;

	/**
	 * Build a controlled WordPress error result.
	 *
	 * @param string               $code    Error identifier.
	 * @param string               $message Error message.
	 * @param array<string, mixed> $data    Error data.
	 */
	public function __construct( $code, $message, $data = array() ) {
		$this->code    = $code;
		$this->message = $message;
		$this->data    = $data;
	}

	/**
	 * Return the WordPress error identifier.
	 *
	 * @return string Error identifier.
	 */
	public function get_error_code() {
		return $this->code;
	}

	/**
	 * Return the WordPress error message.
	 *
	 * @return string Error message.
	 */
	public function get_error_message() {
		return $this->message;
	}

	/**
	 * Return the WordPress error data.
	 *
	 * @return array<string, mixed> Error data.
	 */
	public function get_error_data() {
		return $this->data;
	}
}

/**
 * Test-only WordPress response result consumed by the controller.
 */
final class WP_REST_Response /* phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound -- This fixture needs a named WordPress REST response double. */ {
	/**
	 * REST response body.
	 *
	 * @var array<string, mixed>
	 */
	private $data;
	/**
	 * HTTP response status.
	 *
	 * @var int
	 */
	private $status;

	/**
	 * Build a controlled REST response.
	 *
	 * @param array<string, mixed> $data   Response body.
	 * @param int                  $status HTTP status.
	 */
	public function __construct( $data, $status ) {
		$this->data   = $data;
		$this->status = $status;
	}

	/**
	 * Return the REST response body.
	 *
	 * @return array<string, mixed> Response body.
	 */
	public function get_data() {
		return $this->data;
	}

	/**
	 * Return the HTTP response status.
	 *
	 * @return int HTTP status.
	 */
	public function get_status() {
		return $this->status;
	}
}

/**
 * Test-only REST API singleton supplying the controller namespace.
 */
final class Free_Library_REST_API /* phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound -- This fixture needs a controlled REST API singleton. */ {
	/**
	 * Controlled REST API singleton.
	 *
	 * @var self|null
	 */
	private static $instance;

	/**
	 * Return the controlled REST API singleton.
	 *
	 * @return self Controlled REST API singleton.
	 */
	public static function instance() {
		if ( ! self::$instance instanceof self ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Return the REST namespace.
	 *
	 * @return string REST namespace.
	 */
	public function get_namespace() {
		return 'free-library/v1';
	}
}

/**
 * Test-only request exposing the two accessors used by the controller.
 */
final class YouTube_Upload_Language_Request /* phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound -- This fixture needs a named WordPress request double. */ {
	/**
	 * Controlled request parameters.
	 *
	 * @var array<string, mixed>
	 */
	private $params;

	/**
	 * Build a request with controlled parameters.
	 *
	 * @param array<string, mixed> $params Request parameters.
	 */
	public function __construct( $params ) {
		$this->params = $params;
	}

	/**
	 * Read one request parameter.
	 *
	 * @param string $key Parameter name.
	 * @return mixed Parameter value, or null when absent.
	 */
	public function get_param( $key ) {
		return isset( $this->params[ $key ] ) ? $this->params[ $key ] : null;
	}

	/**
	 * Return the controlled request parameters.
	 *
	 * @return array<string, mixed> Request parameters.
	 */
	public function get_params() {
		return $this->params;
	}
}

/**
 * Test-only provider capturing the call made by the real upload controller.
 */
final class Free_Library_YouTube_API /* phpcs:ignore Generic.Files.OneObjectStructurePerFile.MultipleFound -- This fixture needs a named provider double to capture upload arguments. */ {
	/**
	 * Controlled provider singleton.
	 *
	 * @var self|null
	 */
	private static $instance;

	/**
	 * Return the controlled provider singleton.
	 *
	 * @return self Controlled provider singleton.
	 */
	public static function instance() {
		if ( ! self::$instance instanceof self ) {
			self::$instance = new self();
		}

		return self::$instance;
	}

	/**
	 * Capture the controller's upload request and return a fixed URL.
	 *
	 * @param string      $title          Upload title.
	 * @param string      $description    Plain upload description.
	 * @param string      $privacy_status Upload privacy.
	 * @param string      $origin_url     Request origin.
	 * @param string|null $lang_code      Projected ISO language.
	 * @return string Fixed synthetic upload URL.
	 */
	public function get_resumable_upload_url( $title, $description, $privacy_status, $origin_url, $lang_code = null ) {
		$GLOBALS['youtube_upload_language_provider_calls'][] = array( $title, $description, $privacy_status, $origin_url, $lang_code );
		return 'https://upload.library.invalid/session/fixed';
	}
}

/**
 * Match WordPress error detection for the isolated controller fixture.
 *
 * @param mixed $value Candidate result.
 * @return bool Whether the value is a WordPress error.
 */
function is_wp_error( $value ) {
	return $value instanceof WP_Error;
}

/**
 * Controlled editor check avoids the capacity database path for this fixture.
 *
 * @return bool Whether the test principal is an editor.
 */
function free_library_is_editor_or_admin() {
	return true;
}

/**
 * Controlled media-schema readiness for the real controller's existing gate.
 *
 * @return bool Whether media schema is ready in this fixture.
 */
function free_library_localization_migration_ready() {
	return $GLOBALS['youtube_upload_language_ready'];
}

/**
 * Match the request unslashing needed by the controlled string vectors.
 *
 * @param mixed $value Request value.
 * @return mixed Unslashed request value.
 */
function wp_unslash( $value ) {
	return is_string( $value ) ? stripslashes( $value ) : $value;
}

/**
 * Match text sanitization for the fixture's controlled plain strings.
 *
 * @param mixed $value Request value.
 * @return string Sanitized request text.
 */
function sanitize_text_field( $value ) {
	return is_string( $value ) ? trim( $value ) : '';
}

/**
 * Supply the fixed site origin consumed by the upload controller.
 *
 * @return string Synthetic site URL.
 */
function home_url() {
	return 'https://library.invalid:8443/site/';
}

/**
 * Decode HTML entities for the fixture's plain description.
 *
 * @param string $text       Text to decode.
 * @param int    $quote_style Quote style.
 * @return string Decoded text.
 */
function wp_specialchars_decode( $text, $quote_style = ENT_NOQUOTES ) {
	return htmlspecialchars_decode( $text, $quote_style );
}

/**
 * Return the fixed translated migration message used by the schema gate.
 *
 * @param string $text   Message text.
 * @param string $domain Translation domain.
 * @return string Message text.
 */
function __( $text, $domain ) {
	unset( $domain );
	return $text;
}

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-language-normalization.php';
require_once dirname( __DIR__ ) . '/free-library/includes/rest-api/class-free-library-rest-uploads-controller.php';

$controller  = new Free_Library_REST_Uploads_Controller();
$base_params = array(
	'title'          => 'Fixture upload title',
	'description'    => 'Fixture plain description',
	'privacy_status' => 'unlisted',
);

$GLOBALS['youtube_upload_language_ready']          = false;
$GLOBALS['youtube_upload_language_provider_calls'] = array();
$not_ready = $controller->get_youtube_upload_url( new YouTube_Upload_Language_Request( $base_params ) );
youtube_upload_language_assert( is_wp_error( $not_ready ), 'A failed existing media-schema gate must remain a WP_Error.' );
youtube_upload_language_assert( 'free_library_migration_required' === $not_ready->get_error_code(), 'The existing migration-required error code must remain intact.' );
youtube_upload_language_assert( 503 === $not_ready->get_error_data()['status'], 'The existing media-schema gate must keep its 503 status.' );
youtube_upload_language_assert( array() === $GLOBALS['youtube_upload_language_provider_calls'], 'The provider must not be called when media schema is unavailable.' );
$GLOBALS['youtube_upload_language_ready'] = true;

$language_vectors = array(
	'english'                                      => 'en',
	'french'                                       => 'fr',
	'german'                                       => 'de',
	'spanish'                                      => 'es',
	'italian'                                      => 'it',
	'portuguese'                                   => 'pt',
	'russian'                                      => 'ru',
	'chinese'                                      => 'zh',
	'japanese'                                     => 'ja',
	'korean'                                       => 'ko',
	'arabic'                                       => 'ar',
	'hindi'                                        => 'hi',
	'bengali'                                      => 'bn',
	'dutch'                                        => 'nl',
	'swedish'                                      => 'sv',
	'norwegian'                                    => 'no',
	'danish'                                       => 'da',
	'finnish'                                      => 'fi',
	'greek'                                        => 'el',
	'hebrew'                                       => 'he',
	'polish'                                       => 'pl',
	'turkish'                                      => 'tr',
	'thai'                                         => 'th',
	'vietnamese'                                   => 'vi',
	'  EnGliSh  '                                  => 'en',
	'  fReNcH '                                    => 'fr',
	'en'                                           => 'en',
	'zz'                                           => 'zz',
	'ge'                                           => 'de',
	'du'                                           => 'nl',
	'en-US'                                        => 'en',
	'ZH_hant_tw'                                   => 'zh',
	'pt_BR'                                        => 'pt',
	'sr-Latn'                                      => 'sr',
	'es-419'                                       => 'es',
	'French,en-US'                                 => 'fr',
	'unknown,en'                                   => null,
	'undefined'                                    => null,
	'und'                                          => null,
	'__absent__'                                   => null,
	''                                             => null,
	'   '                                          => null,
	'--'                                           => null,
	'a language'                                   => null,
	'eng'                                          => null,
	'abcdefgh-12345678-12345678-12345678-12345678' => null,
	'nonsense'                                     => null,
);

foreach ( $language_vectors as $language => $expected_language_code ) {
	$params = $base_params;
	if ( '__absent__' !== $language ) {
		$params['language'] = $language;
	}
	$GLOBALS['youtube_upload_language_provider_calls'] = array();
	$response = $controller->get_youtube_upload_url( new YouTube_Upload_Language_Request( $params ) );

	youtube_upload_language_assert( $response instanceof WP_REST_Response, 'Each language vector must retain the REST response type.' );
	youtube_upload_language_assert( 200 === $response->get_status(), 'Each language vector must retain the HTTP 200 status.' );
	youtube_upload_language_assert( array( 'upload_url' => 'https://upload.library.invalid/session/fixed' ) === $response->get_data(), 'Each language vector must retain the fixed upload response.' );
	youtube_upload_language_assert( 1 === count( $GLOBALS['youtube_upload_language_provider_calls'] ), 'Each vector must make exactly one provider request.' );
	youtube_upload_language_assert(
		array( 'Fixture upload title', 'Fixture plain description', 'unlisted', 'https://library.invalid:8443', $expected_language_code ) === $GLOBALS['youtube_upload_language_provider_calls'][0],
		'Only the language projection may vary in the captured provider arguments.'
	);
}

echo "YouTube upload language regression passed.\n";
