<?php // phpcs:ignore WordPress.Files.FileName.InvalidClassFileName -- The isolated CLI fixture supplies the required host class names.
/**
 * Exercise the projection error normalizer with isolated optional provider hosts.
 *
 * @package FreeLibrary\Tests
 */

// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed,Generic.Files.OneObjectStructurePerFile.MultipleFound -- Each isolated CLI process supplies the named WordPress/provider host required by its finite variant.

/** Minimal error value for a provider-free projection probe. */
class WP_Error {
	/**
	 * Store the exact synthetic error fields.
	 *
	 * @param int|string $code Error identity.
	 * @param string     $message Error message.
	 * @param mixed      $data Error metadata.
	 */
	public function __construct( private int|string $code = '', private string $message = '', private mixed $data = null ) {}

	/**
	 * Return the supplied identity.
	 *
	 * @return int|string Error identity.
	 */
	public function get_error_code(): int|string {
		return $this->code;
	}

	/**
	 * Return the supplied message.
	 *
	 * @return string Error message.
	 */
	public function get_error_message(): string {
		return $this->message;
	}

	/**
	 * Return the supplied metadata.
	 *
	 * @return mixed Error metadata.
	 */
	public function get_error_data(): mixed {
		return $this->data;
	}
}

/**
 * Recognize the controlled error values.
 *
 * @param mixed $value Observed result.
 * @return bool Whether the result is an error.
 */
function is_wp_error( mixed $value ): bool {
	return $value instanceof WP_Error;
}

/**
 * Fail with a finite assertion label without exposing exception details.
 *
 * @param bool   $condition Required invariant.
 * @param string $label Fixed assertion label.
 * @return void
 * @throws RuntimeException If an assertion fails.
 */
function caption_classifier_assert( bool $condition, string $label ): void {
	if ( ! $condition ) {
		throw new RuntimeException( $label ); // phpcs:ignore WordPress.Security.EscapeOutput.ExceptionNotEscaped -- Fixed assertion labels stay inside this CLI fixture's catch; exception details are never rendered.
	}
}

$variant = $argv[1] ?? 'real';
if ( ! in_array( $variant, array( 'real', 'absent', 'missing', 'magic', 'synthetic' ), true ) ) {
	exit( 1 );
}
define( 'ABSPATH', __DIR__ . '/' );
$GLOBALS['caption_classifier_calls']  = 0;
$GLOBALS['caption_classifier_result'] = null;

if ( 'real' === $variant ) {
	require_once dirname( __DIR__ ) . '/free-library/includes/class-free-library-youtube-api.php';
} elseif ( 'missing' === $variant ) {
	/** Present partial host with no classifier. */
	class Free_Library_YouTube_API {}
} elseif ( 'magic' === $variant ) {
	/** Magic methods must not replace the explicit classifier capability. */
	class Free_Library_YouTube_API {
 // phpcs:ignore Generic.Classes.DuplicateClassName.Found -- Mutually exclusive partial-host variants run in separate PHP processes.
		/**
		 * Record an unexpected fallback into magic dispatch.
		 *
		 * @param string                 $method Requested method.
		 * @param array<array-key,mixed> $arguments Supplied arguments.
		 * @return null No classifier result.
		 */
		public static function __callStatic( string $method, array $arguments ): mixed {
			unset( $method, $arguments );
			++$GLOBALS['caption_classifier_calls'];
			return null;
		}
	}
} elseif ( 'synthetic' === $variant ) {
	/** Present host with a deliberately untrusted classifier result. */
	class Free_Library_YouTube_API {
 // phpcs:ignore Generic.Classes.DuplicateClassName.Found -- Mutually exclusive partial-host variants run in separate PHP processes.
		/**
		 * Return or throw the current fixed synthetic outcome.
		 *
		 * @param int    $status HTTP status.
		 * @param string $reason Provider reason.
		 * @return mixed Raw host result.
		 * @throws Throwable When the supplied outcome is a failure.
		 */
		public static function classify_youtube_provider_failure( int $status, string $reason ): mixed {
			unset( $status, $reason );
			++$GLOBALS['caption_classifier_calls'];
			$result = $GLOBALS['caption_classifier_result'];
			if ( $result instanceof Throwable ) {
				throw $result;
			}
			return $result;
		}
	}
}

$warnings = 0;
set_error_handler( // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_set_error_handler -- Count native failures without logging private paths or exception details in this isolated CLI host.
	static function ( int $severity ) use ( &$warnings ): bool {
		if ( 0 !== ( error_reporting() & $severity ) ) { // phpcs:ignore WordPress.PHP.DevelopmentFunctions.prevent_path_disclosure_error_reporting,WordPress.PHP.DiscouragedPHPFunctions.runtime_configuration_error_reporting -- Respect intentional native suppression and fail on all other warnings.
			++$warnings;
		}
		return true;
	}
);
$passed = false;
try {
	require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-lms-projection-service.php';
	$service   = new Free_Library_LMS_Projection_Service();
	$normalize = new ReflectionMethod( $service, 'normalize_caption_provider_error' );
	$raw       = new WP_Error( 'quotaExceeded', 'Raw quota failure.', array( 'status' => 403 ) );
	$observe   = static fn( WP_Error $error ): mixed => $normalize->invoke( $service, $error );

	$structured = new WP_Error(
		'youtube_quota_exceeded',
		'Structured failure.',
		array(
			'provider'  => 'youtube',
			'reason'    => 'quotaExceeded',
			'retryable' => true,
		)
	);
	$retained   = $observe( $structured );
	caption_classifier_assert( is_wp_error( $retained ) && $retained->get_error_code() === $structured->get_error_code() && $retained->get_error_message() === $structured->get_error_message() && $retained->get_error_data() === $structured->get_error_data(), 'structured metadata retention' );
	caption_classifier_assert( 0 === $GLOBALS['caption_classifier_calls'], 'structured error skips classifier' );

	if ( 'real' === $variant ) {
		$daily = $observe( $raw );
		caption_classifier_assert( is_wp_error( $daily ) && 'youtube_quota_exceeded' === $daily->get_error_code() && true === $daily->get_error_data()['retryable'] && 'daily' === $daily->get_error_data()['quota_kind'], 'real daily classifier' );
		$rate = $observe( new WP_Error( 'rateLimitExceeded', 'Raw rate failure.' ) );
		caption_classifier_assert( is_wp_error( $rate ) && 'youtube_rate_limited' === $rate->get_error_code() && 'rate' === $rate->get_error_data()['quota_kind'], 'real rate classifier' );
	} elseif ( 'synthetic' === $variant ) {
		foreach ( array(
			null,
			array(),
			'invalid',
			array( 'code' => 'partial' ),
			array(
				'code'    => null,
				'message' => 'Missing identity.',
				'data'    => array(),
			),
			new RuntimeException( 'Synthetic classifier refusal.' ),
		) as $outcome ) {
			$GLOBALS['caption_classifier_result'] = $outcome;
			$before                               = $GLOBALS['caption_classifier_calls'];
			caption_classifier_assert( $raw === $observe( $raw ) && $before + 1 === $GLOBALS['caption_classifier_calls'], 'unhealthy classifier retains original error' );
		}
		$GLOBALS['caption_classifier_result'] = array(
			'code'    => 'classified',
			'message' => 'Classified failure.',
			'data'    => array( 'retryable' => false ),
		);
		$admitted                             = $observe( $raw );
		caption_classifier_assert( is_wp_error( $admitted ) && 'classified' === $admitted->get_error_code() && 'Classified failure.' === $admitted->get_error_message() && array( 'retryable' => false ) === $admitted->get_error_data(), 'exact classifier envelope admitted' );
	} else {
		caption_classifier_assert( $raw === $observe( $raw ) && 0 === $GLOBALS['caption_classifier_calls'], 'unavailable classifier retains original without magic dispatch' );
		$uncoerced_status = new WP_Error( 'quotaExceeded', 'Raw quota failure.', array( 'status' => new stdClass() ) );
		caption_classifier_assert( $uncoerced_status === $observe( $uncoerced_status ), 'unavailable classifier skips raw status coercion' );
	}
	caption_classifier_assert( 0 === $warnings, 'no unsuppressed warning' );
	$passed = true;
} catch ( Throwable $failure ) {
	unset( $failure );
} finally {
	restore_error_handler();
}
// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- This CLI result contains only a fixed status and allowlisted host variant.
fwrite( STDOUT, ( $passed ? 'PASS' : 'FAIL' ) . ' caption provider classification: ' . $variant . "\n" );
exit( $passed ? 0 : 1 );
