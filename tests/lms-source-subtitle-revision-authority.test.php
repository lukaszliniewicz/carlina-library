<?php // phpcs:ignore WordPress.Files.FileName.NotHyphenatedLowercase -- The fixture filename is fixed by its task contract.
/**
 * Contract fixture for the optional prepared source-subtitle authority method.
 *
 * Each gateway shape runs in a child process so absent and malformed optional
 * methods are represented by real PHP class declarations.
 */
declare(strict_types=1);

/**
 * Assert one finite source-subtitle authority fixture expectation.
 *
 * @param bool   $condition Whether the expectation passed.
 * @param string $message Failure message shown to the local operator.
 */
function source_subtitle_authority_assert( bool $condition, string $message ): void {
	if ( $condition ) {
		return;
	}
	fwrite( STDERR, "FAIL: {$message}\n" ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- Standalone CLI fixture reports local assertion failures.
	exit( 1 );
}

/** Run one isolated gateway capability shape and return its JSON result.
 *
 * @param string $variant Gateway method shape to declare in the child.
 * @param string $scenario Finite response scenario.
 * @param int    $ambient Ambient WordPress principal before the call.
 * @return array<string,mixed> Child result.
 */
function source_subtitle_authority_child( string $variant, string $scenario, int $ambient = 8 ): array {
	// phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_proc_open -- The optional gateway method shapes require a fresh isolated PHP process.
	$process = proc_open(
		array( PHP_BINARY, __FILE__, '--child', $variant, $scenario, (string) $ambient ),
		array(
			0 => array( 'pipe', 'r' ),
			1 => array( 'pipe', 'w' ),
			2 => array( 'pipe', 'w' ),
		),
		$pipes,
		null,
		null,
		array( 'bypass_shell' => true )
	);
	source_subtitle_authority_assert( is_resource( $process ), "{$variant}/{$scenario}: child process starts" );
	fclose( $pipes[0] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local child-process pipe.
	$deadline = microtime( true ) + 10.0;
	do {
		$status = proc_get_status( $process );
		if ( ! $status['running'] ) {
			break;
		}
		if ( microtime( true ) >= $deadline ) {
			proc_terminate( $process );
			source_subtitle_authority_assert( false, "{$variant}/{$scenario}: child exceeded the 10-second bound" );
		}
		usleep( 10000 );
	} while ( true );
	$stdout = stream_get_contents( $pipes[1] );
	$stderr = stream_get_contents( $pipes[2] );
	fclose( $pipes[1] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local child-process pipe.
	fclose( $pipes[2] ); // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- Close the local child-process pipe.
	$exit_code = proc_close( $process );
	if ( -1 === $exit_code && is_int( $status['exitcode'] ) && 0 <= $status['exitcode'] ) {
		$exit_code = $status['exitcode'];
	}
	source_subtitle_authority_assert( 0 === $exit_code, "{$variant}/{$scenario}: child failed: {$stdout}{$stderr}" );
	source_subtitle_authority_assert( '' === $stderr, "{$variant}/{$scenario}: child wrote stderr: {$stderr}" );
	$result = json_decode( $stdout, true );
	source_subtitle_authority_assert( is_array( $result ), "{$variant}/{$scenario}: child output is JSON" );
	source_subtitle_authority_assert( ( $result['scenario'] ?? '' ) === $scenario, "{$variant}/{$scenario}: child scenario round-trips" );
	return $result;
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
	$variant                              = (string) ( $argv[2] ?? 'normal' );
	$GLOBALS['source_subtitle_authority'] = array(
		'scenario'      => (string) ( $argv[3] ?? '' ),
		'ambient_user'  => (int) ( $argv[4] ?? 8 ),
		'gateway_calls' => array(),
		'legacy_calls'  => 0,
		'readiness'     => 'ready',
	);

	/** Return the synthetic current principal for this child. */
	function get_current_user_id(): int {
		return $GLOBALS['source_subtitle_authority']['ambient_user'];
	}

	/** Supply one exact source identity with optional malformed test variants. */
	function source_subtitle_authority_identity(): array {
		$identity = array(
			'course_id'                 => 41,
			'track_id'                  => 53,
			'media_source_id'           => 89,
			'library_item_id'           => 0,
			'predecessor_version_id'    => 444,
			'expected_source_hash'      => str_repeat( 'a', 64 ),
			'source_language_code'      => 'en',
			'target_language_code'      => 'de',
			'timeline_group'            => 'main',
			'expected_content_revision' => 12,
			'entity_type'               => 'course',
			'entity_id'                 => 41,
		);
		$scenario = $GLOBALS['source_subtitle_authority']['scenario'];
		if ( 'allow-item-positive' === $scenario ) {
			$identity['library_item_id'] = 101;
		}
		if ( str_starts_with( $scenario, 'identity:' ) ) {
			$parts = explode( ':', $scenario );
			$field = $parts[1] ?? '';
			$kind  = $parts[2] ?? '';
			if ( 'extra' === $field ) {
				$identity['provider_ref'] = 'must-not-cross-the-boundary';
			} elseif ( 'missing' === $field ) {
				unset( $identity['timeline_group'] );
			} elseif ( array_key_exists( $field, $identity ) ) {
				if ( 'string' === $kind ) {
					$identity[ $field ] = (string) $identity[ $field ];
				} elseif ( 'zero' === $kind ) {
					$identity[ $field ] = 0;
				} elseif ( 'negative' === $kind ) {
					$identity[ $field ] = -1;
				} elseif ( 'bad-hash' === $kind ) {
					$identity[ $field ] = strtoupper( str_repeat( 'a', 64 ) );
				} elseif ( 'bad-language' === $kind ) {
					$identity[ $field ] = 'EN';
				} elseif ( 'bad-timeline' === $kind ) {
					$identity[ $field ] = 'Main';
				} elseif ( 'bad-entity' === $kind ) {
					$identity[ $field ] = 'workshop';
				} elseif ( 'course-mismatch' === $kind ) {
					$identity[ $field ] = 42;
				}
			}
		}
		return $identity;
	}

	/**
	 * Build the exact or malformed gateway response selected by the scenario.
	 *
	 * @throws RuntimeException When the throw scenario is selected.
	 */
	function source_subtitle_authority_gateway_response(): mixed {
		$scenario = $GLOBALS['source_subtitle_authority']['scenario'];
		if ( str_starts_with( $scenario, 'deny:' ) ) {
			return array(
				'decision'             => 'deny',
				'reason'               => substr( $scenario, strlen( 'deny:' ) ),
				'prepared_revision_id' => 77,
				'identity'             => null,
				'contract_version'     => 1,
			);
		}
		if ( str_starts_with( $scenario, 'unavailable:' ) ) {
			return array(
				'decision'             => 'unavailable',
				'reason'               => substr( $scenario, strlen( 'unavailable:' ) ),
				'prepared_revision_id' => 77,
				'identity'             => null,
				'contract_version'     => 1,
			);
		}
		if ( 'throw' === $scenario ) {
			throw new RuntimeException( 'synthetic gateway exception' );
		}
		if ( 'malformed-null' === $scenario ) {
			return null;
		}
		if ( 'nonallow-identity' === $scenario ) {
			return array(
				'decision'             => 'deny',
				'reason'               => 'policy_denied',
				'prepared_revision_id' => 77,
				'identity'             => source_subtitle_authority_identity(),
				'contract_version'     => 1,
			);
		}
		$response = array(
			'decision'             => 'allow',
			'reason'               => 'prepared_source_authorized',
			'prepared_revision_id' => 77,
			'identity'             => source_subtitle_authority_identity(),
			'contract_version'     => 1,
		);
		if ( 'wrong-version' === $scenario ) {
			$response['contract_version'] = 2;
		} elseif ( 'extra-top' === $scenario ) {
			$response['provider_ref'] = 'must-not-cross-the-boundary';
		} elseif ( 'missing-top' === $scenario ) {
			unset( $response['identity'] );
		} elseif ( 'wrong-revision' === $scenario ) {
			$response['prepared_revision_id'] = 78;
		} elseif ( 'after-drift' === $scenario ) {
			$GLOBALS['source_subtitle_authority']['ambient_user'] = 99;
		}
		return $response;
	}

	$source_method = '';
	if ( 'missing-method' !== $variant ) {
		$signature  = '$prepared_revision_id, $revision_key, $user_id = null';
		$visibility = 'public';
		$static     = 'static ';
		if ( 'wrong-arity' === $variant ) {
			$signature = '$prepared_revision_id, $revision_key';
		} elseif ( 'required-third' === $variant ) {
			$signature = '$prepared_revision_id, $revision_key, $user_id';
		} elseif ( 'private' === $variant ) {
			$visibility = 'private';
		} elseif ( 'nonstatic' === $variant ) {
			$static = '';
		}
		$source_method = "{$visibility} {$static}function authorize_source_subtitle_revision({$signature}) {\n"
			. "\t\t\t\$GLOBALS['source_subtitle_authority']['gateway_calls'][] = func_get_args();\n"
			. "\t\t\treturn source_subtitle_authority_gateway_response();\n"
			. "\t\t}";
	}
	// phpcs:disable Generic.Classes.DuplicateClassName.Found, Universal.Files.SeparateFunctionsFromOO.Mixed -- Optional gateway declarations are isolated child-process contract variants.
	// phpcs:ignore Squiz.PHP.Eval.Discouraged -- Only finite fixture-owned gateway declarations are evaluated to model absent and malformed optional methods.
	eval(
		'final class IARF_LMS_Library_Authoring_Gateway { '
		. 'const CONTRACT_VERSION = 1; '
		. 'public static function contract_version() { return 1; } '
		. 'public static function readiness() { '
		. 'if ( "unhealthy" === $GLOBALS["source_subtitle_authority"]["scenario"] ) return array("ready"=>false,"status"=>"schema_unready","reason"=>"schema_missing","installed_db_version"=>"1","required_db_version"=>"1","contract_version"=>1); '
		. 'return array("ready"=>true,"status"=>"ready","reason"=>"ready","installed_db_version"=>"1","required_db_version"=>"1","contract_version"=>1); } '
		. 'public static function preflight_media_upload($a,$b,$c,$d,$e,$f,$g,$h=null) { return array(); } '
		. 'public static function authorize_working_media_read($a,$b,$c=null) { return array(); } '
		. 'public static function inspect_library_reference_deletion($a,$b=array()) { return array(); } '
		. 'public static function validate_recoverable_upload_claim($a) { return array(); } '
		. 'public static function authorize_library_operation($action,$user_id=null) { $GLOBALS["source_subtitle_authority"]["legacy_calls"]++; return array("decision"=>"allow","reason"=>"legacy_global_lms_authoring","action"=>$action,"contract_version"=>1); } '
		. $source_method
		. '}'
	);
	// phpcs:enable Generic.Classes.DuplicateClassName.Found, Universal.Files.SeparateFunctionsFromOO.Mixed

	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-authoring-adapter.php';
	if ( 'ordinary-operation' === $GLOBALS['source_subtitle_authority']['scenario'] ) {
		$value = Free_Library_LMS_Authoring_Adapter::authorize_library_operation( 'lms_item_create', 8 );
	} else {
		$value = Free_Library_LMS_Authoring_Adapter::authorize_source_subtitle_revision( 77, 'source-revision-key-0001', 8 );
	}
	echo json_encode( // phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode -- Standalone fixture serializes a local CLI result without booting WordPress.
		array(
			'scenario'      => $GLOBALS['source_subtitle_authority']['scenario'],
			'value'         => $value,
			'gateway_calls' => $GLOBALS['source_subtitle_authority']['gateway_calls'],
			'legacy_calls'  => $GLOBALS['source_subtitle_authority']['legacy_calls'],
		),
		JSON_THROW_ON_ERROR
	);
	exit( 0 );
}

/** Assert that a response has exactly the requested key set.
 *
 * @param array<int|string,mixed> $value Response under test.
 * @param array<int,string>       $keys Expected response keys.
 * @param string                  $message Failure message.
 */
function source_subtitle_authority_shape( array $value, array $keys, string $message ): void {
	$actual = array_keys( $value );
	sort( $actual );
	sort( $keys );
	source_subtitle_authority_assert( $actual === $keys, $message );
}

/** Run a child case and assert its normalized Library response envelope.
 *
 * @param string $scenario Gateway response scenario.
 * @param string $variant Gateway optional method shape.
 * @param int    $ambient Ambient WordPress principal.
 * @return array<string,mixed> Child result.
 */
function source_subtitle_authority_result( string $scenario, string $variant = 'normal', int $ambient = 8 ): array {
	$result = source_subtitle_authority_child( $variant, $scenario, $ambient );
	$value  = $result['value'] ?? null;
	source_subtitle_authority_assert( is_array( $value ), "{$scenario}: normalized value is an array" );
	source_subtitle_authority_shape(
		$value,
		array( 'decision', 'reason', 'prepared_revision_id', 'identity', 'contract_version', 'source' ),
		"{$scenario}: Library response has the exact six-key shape"
	);
	source_subtitle_authority_assert( 77 === $value['prepared_revision_id'] && 1 === $value['contract_version'], "{$scenario}: exact prepared ID and contract version" );
	source_subtitle_authority_assert( 0 === $result['legacy_calls'], "{$scenario}: no legacy authorization calls" );
	return $result;
}

$identity_keys     = array(
	'course_id',
	'track_id',
	'media_source_id',
	'library_item_id',
	'predecessor_version_id',
	'expected_source_hash',
	'source_language_code',
	'target_language_code',
	'timeline_group',
	'expected_content_revision',
	'entity_type',
	'entity_id',
);
$expected_identity = array(
	'course_id'                 => 41,
	'track_id'                  => 53,
	'media_source_id'           => 89,
	'library_item_id'           => 0,
	'predecessor_version_id'    => 444,
	'expected_source_hash'      => str_repeat( 'a', 64 ),
	'source_language_code'      => 'en',
	'target_language_code'      => 'de',
	'timeline_group'            => 'main',
	'expected_content_revision' => 12,
	'entity_type'               => 'course',
	'entity_id'                 => 41,
);

foreach ( array(
	'allow-item-zero'     => 0,
	'allow-item-positive' => 101,
) as $scenario => $item_id ) {
	$result = source_subtitle_authority_result( $scenario );
	$value  = $result['value'];
	source_subtitle_authority_assert( 'allow' === $value['decision'] && 'prepared_source_authorized' === $value['reason'], "{$scenario}: exact allow pair" );
	source_subtitle_authority_assert( 'gateway' === $value['source'], "{$scenario}: authority source is gateway" );
	$expected_identity['library_item_id'] = $item_id;
	source_subtitle_authority_assert( $expected_identity === $value['identity'], "{$scenario}: exact twelve-field normalized identity" );
	source_subtitle_authority_assert( array( array( 77, 'source-revision-key-0001', 8 ) ) === $result['gateway_calls'], "{$scenario}: exact explicit principal is forwarded unchanged" );
}

foreach ( array( 'invalid_request', 'actor_mismatch', 'revision_not_found', 'revision_not_prepared', 'context_changed', 'policy_denied' ) as $reason ) {
	$result = source_subtitle_authority_result( 'deny:' . $reason );
	source_subtitle_authority_assert( 'deny' === $result['value']['decision'] && $reason === $result['value']['reason'], "deny/{$reason}: accepted exact reason pair" );
	source_subtitle_authority_assert( null === $result['value']['identity'] && 'gateway' === $result['value']['source'], "deny/{$reason}: null identity and gateway source" );
}
foreach ( array( 'incompatible', 'schema_unready', 'migration_pending', 'degraded', 'source_revision_lookup_failed', 'authorization_failed', 'source_revision_unavailable' ) as $reason ) {
	$result = source_subtitle_authority_result( 'unavailable:' . $reason );
	source_subtitle_authority_assert( 'unavailable' === $result['value']['decision'] && $reason === $result['value']['reason'], "unavailable/{$reason}: accepted exact reason pair" );
	source_subtitle_authority_assert( null === $result['value']['identity'] && 'gateway' === $result['value']['source'], "unavailable/{$reason}: null identity and gateway source" );
}

foreach ( array( 'identity:extra', 'identity:missing' ) as $scenario ) {
	$result = source_subtitle_authority_result( $scenario );
	source_subtitle_authority_assert( 'unavailable' === $result['value']['decision'] && 'authorization_failed' === $result['value']['reason'] && null === $result['value']['identity'], "{$scenario}: malformed identity fails closed" );
}
foreach ( array( 'course_id', 'track_id', 'media_source_id', 'predecessor_version_id', 'expected_content_revision', 'entity_id' ) as $field ) {
	foreach ( array( 'string', 'zero', 'negative' ) as $kind ) {
		$scenario = "identity:{$field}:{$kind}";
		$result   = source_subtitle_authority_result( $scenario );
		source_subtitle_authority_assert( 'unavailable' === $result['value']['decision'] && 'authorization_failed' === $result['value']['reason'], "{$scenario}: positive native integer is required" );
	}
}
foreach ( array( 'identity:library_item_id:string', 'identity:library_item_id:negative', 'identity:expected_source_hash:bad-hash', 'identity:source_language_code:bad-language', 'identity:target_language_code:bad-language', 'identity:timeline_group:bad-timeline', 'identity:entity_type:bad-entity', 'identity:entity_id:course-mismatch' ) as $scenario ) {
	$result = source_subtitle_authority_result( $scenario );
	source_subtitle_authority_assert( 'unavailable' === $result['value']['decision'] && 'authorization_failed' === $result['value']['reason'], "{$scenario}: invalid identity fails closed" );
}

foreach ( array( 'wrong-version', 'extra-top', 'missing-top', 'wrong-revision', 'malformed-null', 'nonallow-identity' ) as $scenario ) {
	$result = source_subtitle_authority_result( $scenario );
	source_subtitle_authority_assert( 'unavailable' === $result['value']['decision'] && 'authorization_failed' === $result['value']['reason'], "{$scenario}: malformed top-level response fails closed" );
	source_subtitle_authority_assert( null === $result['value']['identity'] && 'none' === $result['value']['source'], "{$scenario}: invalid gateway payload is not reported as authority" );
}

foreach ( array( 'missing-method', 'wrong-arity', 'required-third', 'private', 'nonstatic' ) as $variant ) {
	$result = source_subtitle_authority_result( 'allow-item-zero', $variant );
	source_subtitle_authority_assert( 'unavailable' === $result['value']['decision'] && 'source_revision_unavailable' === $result['value']['reason'] && 'none' === $result['value']['source'], "{$variant}: missing or broken optional method is unavailable" );
	source_subtitle_authority_assert( array() === $result['gateway_calls'], "{$variant}: malformed capability is never invoked" );
}
$result = source_subtitle_authority_result( 'unhealthy' );
source_subtitle_authority_assert( 'unavailable' === $result['value']['decision'] && 'schema_unready' === $result['value']['reason'] && 'none' === $result['value']['source'], 'unhealthy gateway fails closed before optional method call' );
source_subtitle_authority_assert( array() === $result['gateway_calls'], 'unhealthy gateway optional method is never invoked' );
$result = source_subtitle_authority_result( 'throw' );
source_subtitle_authority_assert( 'unavailable' === $result['value']['decision'] && 'source_revision_unavailable' === $result['value']['reason'] && null === $result['value']['identity'], 'throwing gateway fails closed' );
$result = source_subtitle_authority_result( 'pre-drift', 'normal', 9 );
source_subtitle_authority_assert( 'deny' === $result['value']['decision'] && 'invalid_request' === $result['value']['reason'] && array() === $result['gateway_calls'], 'principal drift before gateway call denies without authority' );
$result = source_subtitle_authority_result( 'after-drift' );
source_subtitle_authority_assert( 'unavailable' === $result['value']['decision'] && 'authorization_failed' === $result['value']['reason'] && 'none' === $result['value']['source'], 'principal drift during gateway callback cannot return allow' );
$result = source_subtitle_authority_child( 'missing-method', 'ordinary-operation' );
source_subtitle_authority_shape( $result['value'], array( 'decision', 'reason', 'action', 'contract_version', 'source' ), 'existing v1 operation retains its response contract' );
source_subtitle_authority_assert( 'allow' === $result['value']['decision'] && 'legacy_global_lms_authoring' === $result['value']['reason'] && 'gateway' === $result['value']['source'], 'older gateway remains valid for existing v1 operations without the optional method' );
source_subtitle_authority_assert( 1 === $result['legacy_calls'], 'existing operation is independently invoked through the healthy gateway' );

echo "Prepared source-subtitle Library authority fixture passed.\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Plain CLI acceptance result.
