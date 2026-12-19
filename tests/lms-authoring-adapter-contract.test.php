<?php

declare(strict_types=1);

/**
 * Contract matrix for the passive LMS authoring adapter.
 *
 * Every case runs in a fresh PHP process. The host gateway and older LMS
 * host symbols are optional at runtime, so one process cannot represent both states.
 */

function lms_authoring_assert(bool $condition, string $message): void {
	if ($condition) {
		return;
	}
	fwrite(STDERR, "FAIL: {$message}\n");
	exit(1);
}

/** @return array<string,mixed> */
function lms_authoring_child(string $scenario): array {
	$process = proc_open(
		array(PHP_BINARY, __FILE__, '--child', $scenario),
		array(0 => array('pipe', 'r'), 1 => array('pipe', 'w'), 2 => array('pipe', 'w')),
		$pipes,
		null,
		null,
		array('bypass_shell' => true)
	);
	lms_authoring_assert(is_resource($process), "{$scenario}: child process should start");
	fclose($pipes[0]);
	$deadline = microtime(true) + 10.0;
	do {
		$status = proc_get_status($process);
		if (!$status['running']) {
			break;
		}
		if (microtime(true) >= $deadline) {
			proc_terminate($process);
			lms_authoring_assert(false, "{$scenario}: child exceeded the 10-second bound");
		}
		usleep(10000);
	} while (true);
	$stdout = stream_get_contents($pipes[1]);
	$stderr = stream_get_contents($pipes[2]);
	fclose($pipes[1]);
	fclose($pipes[2]);
	$exit_code = proc_close($process);
	// A status poll may already have reaped the child on PHP 8.2.
	if (-1 === $exit_code && is_int($status['exitcode']) && 0 <= $status['exitcode']) {
		$exit_code = $status['exitcode'];
	}
	lms_authoring_assert(0 === $exit_code, "{$scenario}: child failed: {$stdout}{$stderr}");
	lms_authoring_assert('' === $stderr, "{$scenario}: child wrote stderr: {$stderr}");
	$result = json_decode($stdout, true);
	lms_authoring_assert(is_array($result), "{$scenario}: child output must be JSON");
	lms_authoring_assert($scenario === ($result['scenario'] ?? ''), "{$scenario}: child scenario must round-trip");
	return $result;
}


if ( '--version-child' === ( $argv[1] ?? '' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
	$scenario                        = (string) ( $argv[2] ?? '' );
	$GLOBALS['version_case']         = $scenario;
	$GLOBALS['version_calls']        = array();
	$GLOBALS['version_legacy_calls'] = 0;
	/**
	 * Exercise or supply one isolated contract-fixture operation.
	 *
	 * @return mixed
	 * @throws RuntimeException When a synthetic contract fault is selected.
	 */
	function get_current_user_id() {
		throw new RuntimeException( 'explicit principal must not be reread' ); }
	/**
	 * Exercise or supply one isolated contract-fixture operation.
	 *
	 * @param mixed $key Synthetic fixture input.
	 * @param mixed $default Synthetic fixture input.
	 * @return mixed
	 * @throws RuntimeException When a synthetic contract fault is selected.
	 */
	function get_option( $key, $default = false ) { // phpcs:ignore Generic.CodeAnalysis.UnusedFunctionParameter.FoundAfterLastUsed, Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound -- The synthetic host signature deliberately accepts arguments whose values this fault double does not consume.
		++$GLOBALS['version_legacy_calls'];
		throw new RuntimeException( 'no option probe' ); }
	// phpcs:disable Generic.Classes.DuplicateClassName.Found, Universal.Files.SeparateFunctionsFromOO.Mixed -- Host variants run in separate PHP processes; these classes are never loaded together.
	/** Synthetic optional-host contract double for an isolated CLI fixture. */
	class Version_Probe_DB {
	// phpcs:enable Generic.Classes.DuplicateClassName.Found, Universal.Files.SeparateFunctionsFromOO.Mixed
		/**
		 * Exercise or supply one isolated contract-fixture operation.
		 *
		 * @param mixed $method Synthetic fixture input.
		 * @param mixed $args Synthetic fixture input.
		 * @return mixed
		 * @throws RuntimeException When a synthetic contract fault is selected.
		 */
		public function __call( $method, $args ) {
			++$GLOBALS['version_legacy_calls'];
			throw new RuntimeException( 'no table probe' ); }
	}
	$GLOBALS['wpdb'] = new Version_Probe_DB(); // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the standalone fixture process uses this synthetic state; no live WordPress runtime is loaded.
	// phpcs:disable Generic.Classes.DuplicateClassName.Found, Generic.Files.OneObjectStructurePerFile.MultipleFound -- Host variants run in separate PHP processes; these classes are never loaded together.
	/** Synthetic optional-host contract double for an isolated CLI fixture. */
	class IARF_LMS_Publication_Service {
	// phpcs:enable Generic.Classes.DuplicateClassName.Found, Generic.Files.OneObjectStructurePerFile.MultipleFound
		/**
		 * Exercise or supply one isolated contract-fixture operation.
		 *
		 * @param mixed $method Synthetic fixture input.
		 * @param mixed $args Synthetic fixture input.
		 * @return mixed
		 * @throws RuntimeException When a synthetic contract fault is selected.
		 */
		public function __call( $method, $args ) {
			++$GLOBALS['version_legacy_calls'];
			throw new RuntimeException( 'no legacy publication' ); }
	}
	// phpcs:disable Generic.Classes.DuplicateClassName.Found, Generic.Files.OneObjectStructurePerFile.MultipleFound -- Host variants run in separate PHP processes; these classes are never loaded together.
	/** Synthetic optional-host contract double for an isolated CLI fixture. */
	class IARF_LMS_Access_Policy {
	// phpcs:enable Generic.Classes.DuplicateClassName.Found, Generic.Files.OneObjectStructurePerFile.MultipleFound
		/**
		 * Exercise or supply one isolated contract-fixture operation.
		 *
		 * @param mixed $method Synthetic fixture input.
		 * @param mixed $args Synthetic fixture input.
		 * @return mixed
		 * @throws RuntimeException When a synthetic contract fault is selected.
		 */
		public static function __callStatic( $method, $args ) {
			++$GLOBALS['version_legacy_calls'];
			throw new RuntimeException( 'no legacy authority' ); }
	}
	$optional = '';
	if ( ! in_array( $scenario, array( 'absent', 'missing' ), true ) ) {
		$signature = '$course, $version, $user = null';
		if ( 'arity-short' === $scenario ) {
			$signature = '$course, $version';
		}
		if ( 'arity-long' === $scenario ) {
			$signature = '$course, $version, $user = null, $extra = null';
		}
		if ( 'arity-required' === $scenario ) {
			$signature = '$course, $version, $user';
		}
		if ( 'variadic' === $scenario ) {
			$signature = '$course, $version, ...$user';
		}
		$static     = 'nonstatic' === $scenario ? '' : 'static ';
		$visibility = 'private' === $scenario ? 'private' : 'public';
		$optional   = $visibility . ' ' . $static . 'function authorize_working_preview_media_read(' . $signature . ') {
			$GLOBALS["version_calls"][] = func_get_args();
			if ("throw" === $GLOBALS["version_case"]) throw new RuntimeException("raw gateway failure");
			$r = array("decision"=>"allow","reason"=>"preview_allowed","course_id"=>41,"library_version_id"=>88,"contract_version"=>1);
			if ("deny" === $GLOBALS["version_case"]) {$r["decision"]="deny"; $r["reason"]="preview_forbidden";}
			if ("unavailable" === $GLOBALS["version_case"]) {$r["decision"]="unavailable"; $r["reason"]="degraded";}
			if ("wrong-course" === $GLOBALS["version_case"]) $r["course_id"]=42;
			if ("wrong-version" === $GLOBALS["version_case"]) $r["library_version_id"]=89;
			if ("string-id" === $GLOBALS["version_case"]) $r["course_id"]="41";
			if ("string-contract" === $GLOBALS["version_case"]) $r["contract_version"]="1";
			if ("wrong-contract" === $GLOBALS["version_case"]) $r["contract_version"]=2;
			if ("extra-key" === $GLOBALS["version_case"]) $r["source"]="gateway";
			if ("wrong-allow" === $GLOBALS["version_case"]) $r["reason"]="manager_allowed";
			if ("malformed" === $GLOBALS["version_case"]) return null;
			return $r;
		}';
	}
	if ( 'absent' !== $scenario ) {
		eval( // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Only finite fixture-owned class definitions are evaluated to model optional capability signatures.
			'final class IARF_LMS_Library_Authoring_Gateway {
			const CONTRACT_VERSION=1;
			public static function contract_version(){return 1;}
			public static function readiness(){return array("contract_version"=>1,"ready"=>"unready" !== $GLOBALS["version_case"],"status"=>"unready" === $GLOBALS["version_case"] ? "degraded":"ready","reason"=>"unready" === $GLOBALS["version_case"] ? "readiness_failed":"ready","installed_db_version"=>"1","required_db_version"=>"1");}
			public static function preflight_media_upload($a,$b,$c,$d,$e,$f,$g,$h=null){return array();} public static function authorize_working_media_read($course,$version,$user=null){return array("decision"=>"allow","reason"=>$GLOBALS["version_normal_reason"] ?? "manager_allowed","course_id"=>41,"library_version_id"=>88,"contract_version"=>1);} public static function inspect_library_reference_deletion($a,$b=array()){return array();} public static function validate_recoverable_upload_claim($a){return array();} public static function authorize_library_operation($a,$b=null){return array();}
		' . $optional . '}'
		);
	}
	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-authoring-adapter.php';
	$result   = Free_Library_LMS_Authoring_Adapter::authorize_working_preview_media_read( 41, 88, 8 );
	$expected = in_array( $scenario, array( 'ready', 'deny', 'unavailable' ), true ) ? ( 'ready' === $scenario ? 'allow' : $scenario ) : 'unavailable';
	lms_authoring_assert( $expected === $result['decision'], "{$scenario}: optional exact-version decision" );
	lms_authoring_assert( ( in_array( $scenario, array( 'ready', 'deny', 'unavailable' ), true ) ? 'gateway' : 'none' ) === $result['source'], "{$scenario}: source records only valid gateway response" );
	lms_authoring_assert( 41 === $result['course_id'] && 88 === $result['library_version_id'] && 1 === $result['contract_version'], 'exact normalized identity' );
	lms_authoring_assert( 0 === $GLOBALS['version_legacy_calls'], 'optional failures never probe old providers or tables' );
	if ( 'ready' === $scenario ) {
		$GLOBALS['version_calls'] = array();
		$anonymous                 = Free_Library_LMS_Authoring_Adapter::authorize_working_preview_media_read( 41, 88, 0 );
		lms_authoring_assert( 'deny' === $anonymous['decision'] && 'invalid_request' === $anonymous['reason'], 'anonymous preview is refused locally' );
		lms_authoring_assert( array() === $GLOBALS['version_calls'], 'anonymous preview never reaches the gateway' );
	}
	if ( $GLOBALS['version_calls'] ) {
		lms_authoring_assert( array( array( 41, 88, 8 ) ) === $GLOBALS['version_calls'], 'exact explicit principal and one capability call' );
	}
	if ( in_array( $scenario, array( 'missing', 'arity-short', 'arity-long', 'arity-required', 'variadic', 'nonstatic', 'private' ), true ) ) {
		lms_authoring_assert( 'allow' === Free_Library_LMS_Authoring_Adapter::authorize_working_media_read( 41, 88, 8 )['decision'], 'optional capability never invalidates healthy required methods' );
		lms_authoring_assert( array() === $GLOBALS['version_calls'], 'incompatible capability was never invoked' );
	}
	if ( 'ready' === $scenario ) {
		$GLOBALS['version_normal_reason'] = 'preview_allowed';
		$normal                           = Free_Library_LMS_Authoring_Adapter::authorize_working_media_read( 41, 88, 8 );
		lms_authoring_assert( 'unavailable' === $normal['decision'] && 'none' === $normal['source'], 'preview allow reason is rejected by normal working normalizer' );
	}
	echo "PASS: {$scenario}\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The finite child receipt is plain CLI text, not HTML output.
	exit;
}

if ('--child' === ($argv[1] ?? '')) {
	$scenario = (string)($argv[2] ?? '');

	$media_role_scenarios = array();
	foreach ( array( 'main', 'dub', 'subtitle', 'transcript' ) as $media_role ) {
		foreach ( array( 'allow', 'source', 'revision' ) as $media_case ) {
			$media_role_scenarios[ "gateway-role-{$media_role}-{$media_case}" ] = array( $media_role, $media_case );
		}
	}
	$known = array(
		'gateway-ready', 'gateway-bad-readiness', 'gateway-unready', 'gateway-throw-readiness',
		'gateway-wrong-version', 'gateway-missing-method', 'gateway-wrong-arity', 'gateway-throw-operation',
		'gateway-media',
		'gateway-translated-media',
		'gateway-translated-deny-source',
		'gateway-translated-unavailable-source',
		'gateway-translated-role-allow-zero',
		'gateway-translated-role-deny',
		'gateway-unknown-role-allow-zero',
		'gateway-media-deny',
		'gateway-media-denied-invalid',
		'gateway-media-mismatch',
		'gateway-media-wrong-type',
		'gateway-nontranslated-source',
		'gateway-bad-media',
		'gateway-bad-working',
		'gateway-working-deny',
		'gateway-working-identity',
		'gateway-working-wrong-type',
		'gateway-bad-deletion',
		'gateway-deletion-extra', 'gateway-deletion-unsorted', 'gateway-deletion-bad-empty', 'gateway-deletion-wrong-type', 'gateway-deletion-all-empty-blocked', 'gateway-deletion-track-only', 'gateway-deletion-course-only', 'gateway-bad-item-deletion', 'gateway-bad-claim', 'gateway-claim-invalid', 'gateway-claim-mismatch', 'gateway-claim-wrong-type', 'gateway-bad-operation', 'gateway-operation-action', 'gateway-operation-mismatch', 'gateway-working-manager', 'gateway-working-translator',
		'gateway-deletion', 'gateway-deletion-allow', 'gateway-claim', 'gateway-operation', 'gateway-operation-deny',
		'gateway-deletion-empty', 'gateway-deletion-empty-unready',
		'gateway-deletion-item-only', 'gateway-deletion-version-only', 'gateway-deletion-mixed-assets',
		'gateway-identity', 'gateway-revision',
		'gateway-media-error-context', 'gateway-media-error-entity', 'gateway-media-error-not-found', 'gateway-media-error-role', 'gateway-media-error-role-positive', 'gateway-media-error-language', 'gateway-media-error-required', 'gateway-media-error-required-zero', 'gateway-media-error-conflict', 'gateway-media-error-conflict-zero', 'gateway-media-error-conflict-equal', 'gateway-media-error-required-extra', 'gateway-media-error-unknown', 'gateway-media-error-malformed',
		'legacy-media', 'legacy-media-denied-invalid', 'legacy-translated-media', 'legacy-working-manager', 'legacy-working-translator',
		'legacy-media-error-context', 'legacy-media-error-entity', 'legacy-media-error-not-found', 'legacy-media-error-role', 'legacy-media-error-language', 'legacy-media-error-required', 'legacy-media-error-conflict', 'legacy-media-error-required-negative', 'legacy-media-error-required-fraction', 'legacy-media-error-required-overflow', 'legacy-media-error-required-nonscalar', 'legacy-media-error-conflict-zero',
		'local-context-course', 'local-context-entity', 'local-context-timeline', 'local-context-negative', 'local-context-fraction', 'local-context-overflow', 'local-context-nonscalar', 'local-invalid-entity', 'local-invalid-role', 'local-invalid-language', 'local-missing-user',
		'legacy-deletion', 'legacy-claim', 'legacy-operation', 'legacy-denied', 'legacy-no-references',
		'legacy-missing-option', 'legacy-old-schema', 'legacy-pending', 'legacy-query-failure',
		'legacy-missing-context', 'legacy-bad-payload', 'legacy-missing-policy', 'legacy-missing-localization',
		'legacy-missing-db-installer', 'legacy-missing-wpdb', 'legacy-global-partial-schema',
		'neutral-absent',
		'neutral-class-present',
		'neutral-helper-present',
		'neutral-option-present',
		'neutral-table-present',
		'neutral-table-malformed',
		'neutral-db-failure',
		'legacy-invalid-media',
		'legacy-invalid-working',
		'legacy-invalid-claim',
		'legacy-invalid-operation',
	);
	if ( ! in_array( $scenario, $known, true ) && 1 !== preg_match( '/^gateway-role-(?:main|dub|subtitle|transcript)-(?:allow|source|revision)$/', $scenario ) ) {
		fwrite(STDERR, "Unknown LMS authoring adapter scenario.\n");
		exit(2);
	}

	define('ABSPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);
	$GLOBALS['lms_authoring_scenario'] = $scenario;
	$GLOBALS['lms_authoring'] = array(
		'gateway_calls'    => array(),
		'deletion_args'    => array(),
		'legacy_calls'     => array(),
		'marker_autoloads' => array(),
		'table_probes'     => array(),
		'option_reads'     => 0,
		'db_queries'       => 0,
	);

	function lms_authoring_call(string $name): void {
		$GLOBALS['lms_authoring']['legacy_calls'][] = $name;
		throw new RuntimeException( 'legacy LMS authority must not be invoked' );
	}
	final class LMS_Authoring_Test_WP_Error {
		private $code;
		private $data;
		public function __construct($code, $data = array()) { $this->code = $code; $this->data = $data; }
		public function get_error_code() { return $this->code; }
		public function get_error_data($code = '') { return $code === $this->code ? $this->data : null; }
		/**
		 * Record whether the neutral deletion probe tries to autoload a marker.
		 *
		 * @param string $class_name Marker class requested by PHP.
		 * @return void
		 */
		public static function observe_marker_autoload( $class_name ): void {
			if ( in_array( $class_name, array( 'IARF_LMS_DB_Installer', 'IARF_LMS_Access_Policy', 'IARF_LMS_Localization_Service', 'IARF_LMS_Publication_Service', 'IARF_LMS_Library_Gateway' ), true ) ) {
				$GLOBALS['lms_authoring']['marker_autoloads'][] = $class_name;
			}
		}
	}
	spl_autoload_register( array( 'LMS_Authoring_Test_WP_Error', 'observe_marker_autoload' ) );
	function is_wp_error($value): bool {
		return $value instanceof LMS_Authoring_Test_WP_Error;
	}
	function lms_authoring_media_error_code(string $scenario): string {
		$map = array(
			'context' => 'media_upload_context_required',
			'entity' => 'invalid_localization_entity',
			'not-found' => 'localization_entity_not_found',
			'role' => 'invalid_media_role',
			'language' => 'course_media_language_required',
			'required' => 'expected_revision_required',
			'conflict' => 'course_revision_conflict',
		);
		foreach ($map as $suffix => $code) {
			if (false !== strpos($scenario, 'media-error-' . $suffix)) {
				return $code;
			}
		}
		return 'unknown_media_error';
	}
	function lms_authoring_media_error_data(string $scenario, string $code): array {
		if ('course_revision_conflict' === $code) {
			$revision = false !== strpos($scenario, 'conflict-zero') ? 0 : ( false !== strpos($scenario, 'conflict-equal') ? 3 : 12 );
			return array('content_revision' => $revision, 'expected_revision' => 3, 'message' => 'must never be exposed');
		}
		if ('expected_revision_required' === $code && false === strpos($scenario, 'required-extra')) {
			$revision = 12;
			if (false !== strpos($scenario, 'required-negative')) $revision = -1;
			if (false !== strpos($scenario, 'required-fraction')) $revision = 1.5;
			if (false !== strpos($scenario, 'required-overflow')) $revision = '9223372036854775808';
			if (false !== strpos($scenario, 'required-nonscalar')) $revision = array(12);
			return array('content_revision' => $revision, 'message' => 'must never be exposed');
		}
		if (false !== strpos($scenario, 'required-extra')) {
			return array('current_revision' => 999, 'message' => 'must never be exposed');
		}
		return array('status' => 409, 'message' => 'must never be exposed');
	}

	/*
	 * A gateway is declared only in gateway cases. Its static methods expose
	 * counters and controlled malformed envelopes to prove fail-closed reads.
	 */
	if (0 === strpos($scenario, 'gateway-')) {
		$gateway_body = <<<'PHP'
final class IARF_LMS_Library_Authoring_Gateway {
	const CONTRACT_VERSION = 1;
	public static function contract_version() {
		return 'gateway-wrong-version' === $GLOBALS['lms_authoring_scenario'] ? 2 : 1;
	}
	public static function readiness() {
		$GLOBALS['lms_authoring']['gateway_calls'][] = 'readiness';
		if ('gateway-throw-readiness' === $GLOBALS['lms_authoring_scenario']) {
			throw new RuntimeException('readiness failure');
		}
		if ('gateway-bad-readiness' === $GLOBALS['lms_authoring_scenario']) {
			return array('ready' => true);
		}
		if (in_array($GLOBALS['lms_authoring_scenario'], array('gateway-unready', 'gateway-deletion-empty-unready'), true)) {
			return array('ready' => false, 'status' => 'migration_pending', 'reason' => 'migration_pending', 'installed_db_version' => '1', 'required_db_version' => '2', 'contract_version' => 1);
		}
		return array('ready' => true, 'status' => 'ready', 'reason' => 'ready', 'installed_db_version' => '1', 'required_db_version' => '1', 'contract_version' => 1);
	}
	public static function preflight_media_upload($course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null) {
		unset($user_id);
		$GLOBALS['lms_authoring']['gateway_calls'][] = 'media';
		if ('gateway-throw-operation' === $GLOBALS['lms_authoring_scenario']) {
			throw new RuntimeException('media failure');
		}
		if (false !== strpos($GLOBALS['lms_authoring_scenario'], 'gateway-media-error-')) {
			$code = lms_authoring_media_error_code($GLOBALS['lms_authoring_scenario']);
			if (in_array($GLOBALS['lms_authoring_scenario'], array('gateway-media-error-required-extra', 'gateway-media-error-unknown', 'gateway-media-error-malformed'), true)) {
				return new LMS_Authoring_Test_WP_Error(array('not' => 'a code'), array('content_revision' => 12));
			}
			$current_revision = 'gateway-media-error-conflict-equal' === $GLOBALS['lms_authoring_scenario'] ? 3 : ( in_array($GLOBALS['lms_authoring_scenario'], array('gateway-media-error-required-zero', 'gateway-media-error-conflict-zero'), true) ? 0 : ( in_array($code, array('expected_revision_required', 'course_revision_conflict'), true) || 'gateway-media-error-role-positive' === $GLOBALS['lms_authoring_scenario'] ? 12 : 0 ) );
			return array('decision' => 'deny', 'reason' => $code, 'source_version_id' => 0, 'current_revision' => $current_revision, 'contract_version' => 1, 'course_id' => (int)$course_id, 'entity_type' => (string)$entity_type, 'entity_id' => (int)$entity_id, 'role' => (string)$role, 'language_code' => (string)$language_code, 'timeline_group' => (string)$timeline_group, 'expected_revision' => (int)$expected_revision);
		}
		$response = array('decision' => 'allow', 'reason' => 'policy_allowed', 'source_version_id' => 'translated_document' === $role ? 77 : 0, 'current_revision' => (int)$expected_revision, 'contract_version' => 1, 'course_id' => (int)$course_id, 'entity_type' => (string)$entity_type, 'entity_id' => (int)$entity_id, 'role' => (string)$role, 'language_code' => (string)$language_code, 'timeline_group' => (string)$timeline_group, 'expected_revision' => (int)$expected_revision);
		if ( 0 === strpos( $GLOBALS['lms_authoring_scenario'], 'gateway-role-' ) ) {
			if ( false !== strpos( $GLOBALS['lms_authoring_scenario'], '-source' ) ) {
				$response['source_version_id'] = 77;
			}
			if ( false !== strpos( $GLOBALS['lms_authoring_scenario'], '-revision' ) ) {
				$response['current_revision'] = 4;
			}
		}
		if (in_array($GLOBALS['lms_authoring_scenario'], array('gateway-media-deny', 'gateway-media-denied-invalid'), true)) {
			$response['decision'] = 'deny';
			$response['reason'] = 'policy_denied';
			$response['source_version_id'] = 0;
			$response['current_revision'] = 0;
		}
		if ( 'gateway-translated-deny-source' === $GLOBALS['lms_authoring_scenario'] ) {
			$response['decision'] = 'deny';
			$response['reason'] = 'policy_denied';
			$response['source_version_id'] = 77;
			$response['current_revision'] = 0;
		}
		if ( 'gateway-translated-unavailable-source' === $GLOBALS['lms_authoring_scenario'] ) {
			$response['decision'] = 'unavailable';
			$response['reason'] = 'authorization_failed';
			$response['source_version_id'] = 77;
			$response['current_revision'] = 0;
		}
		if ('gateway-media-mismatch' === $GLOBALS['lms_authoring_scenario']) {
			$response['decision'] = 'deny';
			$response['reason'] = 'policy_allowed';
			$response['source_version_id'] = 0;
			$response['current_revision'] = 0;
		}
		if ('gateway-media-wrong-type' === $GLOBALS['lms_authoring_scenario']) {
			$response['source_version_id'] = '77';
		}
		if ( in_array( $GLOBALS['lms_authoring_scenario'], array( 'gateway-translated-role-allow-zero', 'gateway-unknown-role-allow-zero' ), true ) ) {
			$response['source_version_id'] = 0;
		}
		if ( 'gateway-translated-role-deny' === $GLOBALS['lms_authoring_scenario'] ) {
			$response['decision'] = 'deny';
			$response['reason'] = 'invalid_media_role';
			$response['source_version_id'] = 0;
			$response['current_revision'] = 0;
		}
		if ('gateway-nontranslated-source' === $GLOBALS['lms_authoring_scenario']) {
			$response['source_version_id'] = 77;
		}
		if ('gateway-bad-media' === $GLOBALS['lms_authoring_scenario']) {
			$response['unexpected'] = true;
		}
		if ('gateway-identity' === $GLOBALS['lms_authoring_scenario']) {
			$response['course_id'] = 999;
		}
		if ('gateway-revision' === $GLOBALS['lms_authoring_scenario']) {
			$response['current_revision'] = 4;
		}
		return $response;
	}
	public static function authorize_working_media_read($course_id, $library_version_id, $user_id = null) {
		$GLOBALS['lms_authoring']['gateway_calls'][] = 'working';
		if ('gateway-bad-working' === $GLOBALS['lms_authoring_scenario']) {
			return array('decision' => 'allow', 'reason' => 'translator_not_assigned', 'course_id' => (int)$course_id, 'library_version_id' => (int)$library_version_id, 'contract_version' => 1);
		}
		if ('gateway-working-deny' === $GLOBALS['lms_authoring_scenario']) {
			return array('decision' => 'deny', 'reason' => 'translator_not_assigned', 'course_id' => (int)$course_id, 'library_version_id' => (int)$library_version_id, 'contract_version' => 1);
		}
		if ('gateway-working-identity' === $GLOBALS['lms_authoring_scenario']) {
			$course_id = 999;
		}
		if ('gateway-working-wrong-type' === $GLOBALS['lms_authoring_scenario']) {
			return array('decision' => 'allow', 'reason' => 'manager_allowed', 'course_id' => '41', 'library_version_id' => (int)$library_version_id, 'contract_version' => 1);
		}
		return array('decision' => 'allow', 'reason' => 9 === (int)$user_id ? 'manager_allowed' : 'translator_assigned', 'course_id' => (int)$course_id, 'library_version_id' => (int)$library_version_id, 'contract_version' => 1);
	}
	public static function inspect_library_reference_deletion($library_version_ids, $library_item_ids = array()) {
		$GLOBALS['lms_authoring']['gateway_calls'][] = 'deletion';
		$GLOBALS['lms_authoring']['deletion_args'][] = array(array_values($library_version_ids), array_values($library_item_ids));
		$scenario = $GLOBALS['lms_authoring_scenario'];
		$blocked_scenarios = array('gateway-deletion', 'gateway-deletion-item-only', 'gateway-deletion-version-only', 'gateway-deletion-mixed-assets', 'gateway-deletion-all-empty-blocked', 'gateway-deletion-track-only', 'gateway-deletion-course-only', 'gateway-bad-item-deletion');
		$empty = array('library_version_ids' => array(), 'library_item_ids' => array(), 'working_media_source_ids' => array(), 'working_media_track_ids' => array(), 'published_revision_ids' => array(), 'published_course_ids' => array());
		if ('gateway-bad-deletion' === $scenario) {
			$empty['library_version_ids'] = array(999);
		} elseif ('gateway-bad-item-deletion' === $scenario) {
			$empty['library_item_ids'] = array(999);
		} elseif ('gateway-deletion-item-only' === $scenario) {
			$empty['library_item_ids'] = array_values(array_intersect(array(5, 6), $library_item_ids));
		} elseif ('gateway-deletion-version-only' === $scenario) {
			$empty['library_version_ids'] = array_values(array_intersect(array(11, 12), $library_version_ids));
		} elseif ('gateway-deletion-mixed-assets' === $scenario) {
			$empty['library_version_ids'] = array_values(array_intersect(array(11, 12), $library_version_ids));
			$empty['library_item_ids'] = array_values(array_intersect(array(5, 6), $library_item_ids));
		} elseif ('gateway-deletion-track-only' === $scenario) {
			$empty['working_media_track_ids'] = array(20);
		} elseif ('gateway-deletion-course-only' === $scenario) {
			$empty['published_course_ids'] = array(55);
		} elseif ('gateway-deletion-extra' === $scenario) {
			$empty['unexpected'] = true;
		} elseif ('gateway-deletion-unsorted' === $scenario) {
			$empty['working_media_source_ids'] = array(30, 30, 29);
		} elseif ('gateway-deletion-bad-empty' === $scenario) {
			$empty['working_media_source_ids'] = array(30);
		} elseif ('gateway-deletion-wrong-type' === $scenario) {
			$empty['working_media_source_ids'] = '30';
		} elseif ('gateway-deletion' === $scenario) {
			$empty['library_version_ids'] = array(11);
			$empty['working_media_source_ids'] = array(30);
			$empty['working_media_track_ids'] = array(20);
		}
		return array_merge(array('decision' => in_array($scenario, $blocked_scenarios, true) ? 'blocked' : 'allow', 'reason' => in_array($scenario, $blocked_scenarios, true) ? 'lms_reference_exists' : 'no_references', 'contract_version' => 1), $empty);
	}
	public static function validate_recoverable_upload_claim($claim) {
		$GLOBALS['lms_authoring']['gateway_calls'][] = 'claim';
		if ('gateway-bad-claim' === $GLOBALS['lms_authoring_scenario']) {
			$claim['entity_id'] = 999;
		}
		if ('gateway-claim-invalid' === $GLOBALS['lms_authoring_scenario']) {
			return array('decision' => 'invalid', 'reason' => 'claim_unlinked', 'contract_version' => 1, 'course_id' => (int)$claim['course_id'], 'entity_id' => (int)$claim['entity_id'], 'entity_type' => (string)$claim['entity_type']);
		}
		if ('gateway-claim-mismatch' === $GLOBALS['lms_authoring_scenario']) {
			$claim['course_id'] = 999;
		}
		if ('gateway-claim-wrong-type' === $GLOBALS['lms_authoring_scenario']) {
			return array('decision' => 'valid', 'reason' => 'claim_linked', 'contract_version' => 1, 'course_id' => (int)$claim['course_id'], 'entity_id' => '41', 'entity_type' => (string)$claim['entity_type']);
		}
		return array('decision' => 'valid', 'reason' => 'claim_linked', 'contract_version' => 1, 'course_id' => (int)$claim['course_id'], 'entity_id' => (int)$claim['entity_id'], 'entity_type' => (string)$claim['entity_type']);
	}
	public static function authorize_library_operation($action, $user_id = null) {
		unset($user_id);
		$GLOBALS['lms_authoring']['gateway_calls'][] = 'operation';
		if ('gateway-throw-operation' === $GLOBALS['lms_authoring_scenario']) {
			throw new RuntimeException('operation failure');
		}
		if ('gateway-bad-operation' === $GLOBALS['lms_authoring_scenario']) {
			return array('decision' => 'allow', 'reason' => 'policy_denied', 'action' => (string)$action, 'contract_version' => 1);
		}
		if ('gateway-operation-action' === $GLOBALS['lms_authoring_scenario']) {
			$action = 'lms_localization_publish';
		}
		if ('gateway-operation-mismatch' === $GLOBALS['lms_authoring_scenario']) {
			return array('decision' => 'deny', 'reason' => 'legacy_global_lms_authoring', 'action' => (string)$action, 'contract_version' => 1);
		}
		if ('gateway-operation-deny' === $GLOBALS['lms_authoring_scenario']) {
			return array('decision' => 'deny', 'reason' => 'policy_denied', 'action' => (string)$action, 'contract_version' => 1);
		}
		return array('decision' => 'allow', 'reason' => 'legacy_global_lms_authoring', 'action' => (string)$action, 'contract_version' => 1);
	}
}
PHP;
		if ('gateway-missing-method' === $scenario) {
			$gateway_body = str_replace('public static function authorize_library_operation($action, $user_id = null)', 'public static function missing_authorize_library_operation($action, $user_id = null)', $gateway_body);
		}
		if ('gateway-wrong-arity' === $scenario) {
			$gateway_body = str_replace('public static function preflight_media_upload($course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision, $user_id = null)', 'public static function preflight_media_upload($course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision)', $gateway_body);
		}
		eval($gateway_body);
	}

	if (0 !== strpos($scenario, 'gateway-') && 'legacy-missing-option' !== $scenario) {
		function get_option($name, $default = false) {
			$GLOBALS['lms_authoring']['option_reads']++;
			if (0 === strpos($GLOBALS['lms_authoring_scenario'], 'neutral-')) {
				return 'neutral-option-present' === $GLOBALS['lms_authoring_scenario'] && 'iarf_lms_db_version' === $name ? '1' : $default;
			}
			lms_authoring_call( 'get_option' );
		}
	}
	if (0 !== strpos($scenario, 'gateway-') && 'legacy-missing-db-installer' !== $scenario && (0 !== strpos($scenario, 'neutral-') || 'neutral-class-present' === $scenario)) {
		class IARF_LMS_DB_Installer {
			public static function db_version() {
				lms_authoring_call( 'db_version' );
			}
		}
	}
	if (0 !== strpos($scenario, 'gateway-') && 'legacy-missing-wpdb' !== $scenario) {
		class LMS_Authoring_Test_WPDB {
			public $prefix = 'wp_';
			public $last_error = '';
			public function prepare($query, ...$args) {
				return vsprintf(str_replace(array('%d', '%s'), array('%d', "'%s'"), $query), $args);
			}
			public function esc_like($text) {
				return addcslashes((string) $text, '_%\\');
			}
			private function unescape_like($text) {
				return str_replace(array('\\_', '\\%', '\\\\'), array('_', '%', '\\'), (string) $text);
			}
			public function get_var($query) {
				$GLOBALS['lms_authoring']['db_queries']++;
				if (0 !== strpos($GLOBALS['lms_authoring_scenario'], 'neutral-')) {
					lms_authoring_call( 'db_get_var' );
				}
				if ( false !== strpos( (string) $query, 'SHOW TABLES LIKE' ) && preg_match( "/'([^']+)'/", (string) $query, $match ) ) {
					$GLOBALS['lms_authoring']['table_probes'][] = $this->unescape_like( $match[1] );
				}
				if ('neutral-db-failure' === $GLOBALS['lms_authoring_scenario']) {
					$this->last_error = 'query failed';
					return null;
				}
				if ( 'neutral-table-malformed' === $GLOBALS['lms_authoring_scenario'] ) {
					return 'wp_unexpected_marker';
				}
				if ( false !== strpos( (string) $query, 'SHOW TABLES LIKE' ) ) {
					if ( 'neutral-absent' === $GLOBALS['lms_authoring_scenario'] ) {
						return null;
					}
					return preg_match( "/'([^']+)'/", (string) $query, $match ) ? $this->unescape_like( $match[1] ) : 'wp_unknown';
				}
				lms_authoring_call( 'db_get_var' );
			}
			public function get_row($query) {
				unset($query);
				$GLOBALS['lms_authoring']['db_queries']++;
				lms_authoring_call( 'db_get_row' );
			}
			public function get_results($query, $output = null) {
				unset($output);
				$GLOBALS['lms_authoring']['db_queries']++;
				lms_authoring_call( 'db_get_results' );
			}
		}
		$GLOBALS['wpdb'] = 'legacy-missing-wpdb' === $scenario ? null : new LMS_Authoring_Test_WPDB();
	}
	if (0 !== strpos($scenario, 'gateway-') && 0 !== strpos($scenario, 'neutral-') && 'legacy-missing-policy' !== $scenario) {
		class IARF_LMS_Access_Policy {
			public static function course($course_id) {
				unset($course_id);
				lms_authoring_call( 'course' );
			}
			public static function can_manage($course, $user_id) {
				unset($course, $user_id);
				lms_authoring_call( 'can_manage' );
			}
		}
	}
	if (0 !== strpos($scenario, 'gateway-') && 0 !== strpos($scenario, 'neutral-') && 'legacy-missing-localization' !== $scenario) {
		class IARF_LMS_Localization_Service {
			public function assert_media_upload_context($course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision) {
				unset($course_id, $entity_type, $entity_id, $role, $language_code, $timeline_group, $expected_revision);
				lms_authoring_call( 'context' );
			}
		}
	}
	if (0 !== strpos($scenario, 'gateway-') && (0 !== strpos($scenario, 'neutral-') || 'neutral-helper-present' === $scenario)) {
		function iarf_user_can_manage_lms_courses($user_id) {
			unset($user_id);
			lms_authoring_call( 'global_policy' );
		}
	}

	require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-lms-authoring-adapter.php';
	$result = array('scenario' => $scenario);

	$media_scenarios = array(
		'gateway-media',
		'gateway-translated-media',
		'gateway-translated-deny-source',
		'gateway-translated-unavailable-source',
		'gateway-translated-role-allow-zero',
		'gateway-translated-role-deny',
		'gateway-unknown-role-allow-zero',
		'gateway-media-deny',
		'gateway-media-denied-invalid',
		'gateway-media-mismatch',
		'gateway-media-wrong-type',
		'gateway-nontranslated-source',
		'gateway-bad-media',
		'gateway-identity',
		'gateway-revision',
		'legacy-media',
		'legacy-media-denied-invalid',
		'legacy-translated-media',
		'legacy-invalid-media',
		'legacy-missing-context',
		'legacy-missing-localization',
		'legacy-missing-policy',
	);
	if (
		in_array( $scenario, $media_scenarios, true ) ||
		isset( $media_role_scenarios[ $scenario ] ) ||
		0 === strpos( $scenario, 'gateway-media-error-' ) ||
		0 === strpos( $scenario, 'legacy-media-error-' ) ||
		0 === strpos( $scenario, 'local-' )
	) {
		$translated_media_scenarios = array(
			'legacy-translated-media',
			'gateway-translated-media',
			'gateway-translated-deny-source',
			'gateway-translated-unavailable-source',
			'gateway-translated-role-allow-zero',
			'gateway-translated-role-deny',
		);
		$media_args                 = array(
			41,
			'attachment',
			7,
			in_array( $scenario, $translated_media_scenarios, true ) ? 'translated_document' : ( 'gateway-unknown-role-allow-zero' === $scenario ? 'unknown' : ( $media_role_scenarios[ $scenario ][0] ?? 'main' ) ),
			'zh_hant_tw',
			'group-a',
			3,
			9,
		);

		if ('legacy-invalid-media' === $scenario || 'local-context-course' === $scenario) $media_args[0] = 0;
		if ('local-context-entity' === $scenario) $media_args[2] = 0;
		if ('local-context-timeline' === $scenario) $media_args[5] = '';
		if ('local-context-negative' === $scenario) $media_args[0] = -1;
		if ('local-context-fraction' === $scenario) $media_args[0] = 1.5;
		if ('local-context-overflow' === $scenario) $media_args[0] = '9223372036854775808';
		if ('local-context-nonscalar' === $scenario) $media_args[0] = array(41);
		if ('local-invalid-entity' === $scenario) $media_args[1] = 'unknown';
		if ('local-invalid-role' === $scenario) $media_args[3] = 'unknown';
		if (in_array($scenario, array('gateway-media-denied-invalid', 'legacy-media-denied-invalid'), true)) $media_args[3] = 'unknown';
		if ('local-invalid-language' === $scenario) $media_args[4] = '!';
		if ('local-missing-user' === $scenario) $media_args[7] = 0;
		$result['value'] = call_user_func_array(array('Free_Library_LMS_Authoring_Adapter', 'preflight_media_upload'), $media_args);
	} elseif (in_array($scenario, array('gateway-working-manager', 'gateway-working-translator', 'gateway-bad-working', 'gateway-working-deny', 'gateway-working-identity', 'gateway-working-wrong-type', 'legacy-working-manager', 'legacy-working-translator', 'legacy-invalid-working'), true)) {
		$result['value'] = Free_Library_LMS_Authoring_Adapter::authorize_working_media_read('legacy-invalid-working' === $scenario ? 0 : 41, 11, in_array($scenario, array('legacy-working-translator', 'gateway-working-translator'), true) ? 8 : 9);
	} elseif (in_array($scenario, array('gateway-deletion', 'gateway-deletion-allow', 'gateway-deletion-empty', 'gateway-deletion-empty-unready', 'gateway-deletion-item-only', 'gateway-deletion-version-only', 'gateway-deletion-mixed-assets', 'gateway-deletion-all-empty-blocked', 'gateway-deletion-track-only', 'gateway-deletion-course-only', 'gateway-bad-deletion', 'gateway-bad-item-deletion', 'gateway-deletion-extra', 'gateway-deletion-unsorted', 'gateway-deletion-bad-empty', 'gateway-deletion-wrong-type', 'legacy-deletion', 'legacy-no-references', 'legacy-bad-payload', 'neutral-absent', 'neutral-class-present', 'neutral-helper-present', 'neutral-option-present', 'neutral-table-present', 'neutral-table-malformed', 'neutral-db-failure'), true)) {
		$deletion_version_ids = in_array($scenario, array('legacy-no-references', 'gateway-deletion-empty', 'gateway-deletion-empty-unready'), true) ? array() : array(11, 11, 12);
		$deletion_item_ids = in_array($scenario, array('legacy-no-references', 'gateway-deletion-empty', 'gateway-deletion-empty-unready'), true) ? array() : array(5, 5);
		if ('gateway-deletion-item-only' === $scenario) $deletion_version_ids = array();
		if ('gateway-deletion-version-only' === $scenario) $deletion_item_ids = array();
		if (in_array($scenario, array('gateway-deletion-item-only', 'gateway-deletion-mixed-assets'), true)) $deletion_item_ids = array(6, 5, 6);
		if (in_array($scenario, array('gateway-deletion-version-only', 'gateway-deletion-mixed-assets'), true)) $deletion_version_ids = array(12, 11, 12);
		$result['value'] = Free_Library_LMS_Authoring_Adapter::inspect_library_reference_deletion(
			$deletion_version_ids,
			$deletion_item_ids
		);
	} elseif (in_array($scenario, array('gateway-claim', 'gateway-bad-claim', 'gateway-claim-invalid', 'gateway-claim-mismatch', 'gateway-claim-wrong-type', 'legacy-claim', 'legacy-invalid-claim'), true)) {
		$result['value'] = Free_Library_LMS_Authoring_Adapter::validate_recoverable_upload_claim(array(
			'course_id' => 41,
			'entity_id' => 'legacy-invalid-claim' === $scenario ? 0 : 41,
			'entity_type' => 'course',
		));
	} else {
		$result['value'] = Free_Library_LMS_Authoring_Adapter::authorize_library_operation(
			'legacy-invalid-operation' === $scenario ? 'not-an-operation' : 'lms_item_create',
			9
		);
	}
	$result['gateway_calls']    = $GLOBALS['lms_authoring']['gateway_calls'];
	$result['deletion_args']    = $GLOBALS['lms_authoring']['deletion_args'];
	$result['legacy_calls']     = $GLOBALS['lms_authoring']['legacy_calls'];
	$result['marker_autoloads'] = $GLOBALS['lms_authoring']['marker_autoloads'];
	$result['table_probes']     = $GLOBALS['lms_authoring']['table_probes'];
	$result['option_reads']     = $GLOBALS['lms_authoring']['option_reads'];
	$result['db_queries']       = $GLOBALS['lms_authoring']['db_queries'];
	echo json_encode($result, JSON_THROW_ON_ERROR);
	exit(0);
}

define('ABSPATH', dirname(__DIR__) . DIRECTORY_SEPARATOR);
require_once dirname(__DIR__) . '/free-library/includes/core/class-free-library-lms-authoring-adapter.php';

function lms_authoring_shape(array $value, array $keys): void {
	lms_authoring_assert(array_keys($value) === $keys, 'response keys must be exact: ' . implode(',', $keys));
}

$reflection = new ReflectionClass('Free_Library_LMS_Authoring_Adapter');
foreach (array('preflight_media_upload' => 8, 'authorize_working_media_read' => 3, 'inspect_library_reference_deletion' => 2, 'validate_recoverable_upload_claim' => 1, 'authorize_library_operation' => 2) as $method => $expected_arity) {
	lms_authoring_assert($reflection->getMethod($method)->getNumberOfParameters() === $expected_arity, "{$method} arity must remain {$expected_arity}");
}

$gateway = lms_authoring_child('gateway-media');
lms_authoring_shape($gateway['value'], array('decision', 'reason', 'source_version_id', 'current_revision', 'contract_version', 'course_id', 'entity_type', 'entity_id', 'role', 'language_code', 'timeline_group', 'expected_revision', 'source'));
lms_authoring_assert('allow' === $gateway['value']['decision'] && 'gateway' === $gateway['value']['source'] && 'zh-Hant-TW' === $gateway['value']['language_code'], 'healthy gateway media result and BCP47 normalization');
$admitted_media_roles = array( 'main', 'dub', 'subtitle', 'transcript' );
foreach ( $admitted_media_roles as $media_role ) {
	$allow = lms_authoring_child( "gateway-role-{$media_role}-allow" );
	lms_authoring_assert(
		'allow' === $allow['value']['decision'] &&
		'gateway' === $allow['value']['source'] &&
		$media_role === $allow['value']['role'] &&
		0 === $allow['value']['source_version_id'] &&
		3 === $allow['value']['current_revision'] &&
		3 === $allow['value']['expected_revision'],
		"{$media_role}: exact-revision allow requires zero source version"
	);
	foreach ( array( 'source', 'revision' ) as $invalid_case ) {
		$case = lms_authoring_child( "gateway-role-{$media_role}-{$invalid_case}" );
		lms_authoring_assert(
			'unavailable' === $case['value']['decision'] &&
			'authorization_failed' === $case['value']['reason'] &&
			'none' === $case['value']['source'] &&
			0 === $case['value']['source_version_id'] &&
			0 === $case['value']['current_revision'],
			"{$media_role}: {$invalid_case} allow claim fails closed"
		);
	}
}
$gateway_translated = lms_authoring_child( 'gateway-translated-media' );
lms_authoring_assert(
	'unavailable' === $gateway_translated['value']['decision'] &&
	'authorization_failed' === $gateway_translated['value']['reason'] &&
	'none' === $gateway_translated['value']['source'] &&
	'translated_document' === $gateway_translated['value']['role'] &&
	0 === $gateway_translated['value']['source_version_id'] &&
	0 === $gateway_translated['value']['current_revision'] &&
	41 === $gateway_translated['value']['course_id'] &&
	'attachment' === $gateway_translated['value']['entity_type'] &&
	7 === $gateway_translated['value']['entity_id'] &&
	'zh-Hant-TW' === $gateway_translated['value']['language_code'] &&
	'group-a' === $gateway_translated['value']['timeline_group'] &&
	3 === $gateway_translated['value']['expected_revision'],
	'gateway translated-media allow is rejected with no grant and retains request identity'
);
lms_authoring_assert(
	array( 'readiness', 'media' ) === $gateway_translated['gateway_calls'] &&
	array() === $gateway_translated['legacy_calls'] &&
	0 === (int) $gateway_translated['option_reads'] &&
	0 === (int) $gateway_translated['db_queries'],
	'gateway translated-media rejection does not fall back to legacy LMS'
);
$retired_role_zero = lms_authoring_child( 'gateway-translated-role-allow-zero' );
lms_authoring_assert(
	'unavailable' === $retired_role_zero['value']['decision'] &&
	'authorization_failed' === $retired_role_zero['value']['reason'] &&
	'none' === $retired_role_zero['value']['source'] &&
	'translated_document' === $retired_role_zero['value']['role'] &&
	0 === $retired_role_zero['value']['source_version_id'],
	'retired translated_document role is rejected even with zero source version'
);
$unknown_role_zero = lms_authoring_child( 'gateway-unknown-role-allow-zero' );
lms_authoring_assert(
	'unavailable' === $unknown_role_zero['value']['decision'] &&
	'authorization_failed' === $unknown_role_zero['value']['reason'] &&
	'none' === $unknown_role_zero['value']['source'] &&
	'unknown' === $unknown_role_zero['value']['role'] &&
	0 === $unknown_role_zero['value']['source_version_id'],
	'unknown role is rejected even with zero source version'
);
$retired_role_deny = lms_authoring_child( 'gateway-translated-role-deny' );
lms_authoring_assert(
	'deny' === $retired_role_deny['value']['decision'] &&
	'invalid_media_role' === $retired_role_deny['value']['reason'] &&
	'gateway' === $retired_role_deny['value']['source'] &&
	0 === $retired_role_deny['value']['source_version_id'] &&
	0 === $retired_role_deny['value']['current_revision'] &&
	41 === $retired_role_deny['value']['course_id'] &&
	'attachment' === $retired_role_deny['value']['entity_type'] &&
	7 === $retired_role_deny['value']['entity_id'] &&
	'translated_document' === $retired_role_deny['value']['role'] &&
	'zh-Hant-TW' === $retired_role_deny['value']['language_code'] &&
	'group-a' === $retired_role_deny['value']['timeline_group'] &&
	3 === $retired_role_deny['value']['expected_revision'] &&
	array( 'readiness', 'media' ) === $retired_role_deny['gateway_calls'] &&
	array() === $retired_role_deny['legacy_calls'],
	'gateway invalid_media_role denial preserves the translated request identity without a grant'
);
$gateway_translated_malformed = array( 'gateway-translated-deny-source', 'gateway-translated-unavailable-source' );
foreach ( $gateway_translated_malformed as $scenario ) {
	$case = lms_authoring_child( $scenario );
	lms_authoring_assert(
		'unavailable' === $case['value']['decision'] &&
		'authorization_failed' === $case['value']['reason'] &&
		'none' === $case['value']['source'] &&
		'translated_document' === $case['value']['role'] &&
		0 === $case['value']['source_version_id'],
		"{$scenario}: non-allow translated responses cannot carry a source version"
	);
}
$media_deny = lms_authoring_child('gateway-media-deny');
lms_authoring_assert('deny' === $media_deny['value']['decision'] && 'policy_denied' === $media_deny['value']['reason'] && 0 === $media_deny['value']['current_revision'], 'gateway media deny pair');
$gateway_denied_invalid = lms_authoring_child('gateway-media-denied-invalid');
lms_authoring_assert('deny' === $gateway_denied_invalid['value']['decision'] && 'policy_denied' === $gateway_denied_invalid['value']['reason'] && array('readiness', 'media') === $gateway_denied_invalid['gateway_calls'], 'present gateway remains authoritative before detailed context validation');
$legacy_denied_invalid = lms_authoring_child('legacy-media-denied-invalid');
lms_authoring_assert('unavailable' === $legacy_denied_invalid['value']['decision'] && 'authorization_failed' === $legacy_denied_invalid['value']['reason'] && 'none' === $legacy_denied_invalid['value']['source'], 'an absent gateway cannot use a legacy denial before detailed context validation');
	lms_authoring_assert( array() === $legacy_denied_invalid['legacy_calls'] && 0 === (int) $legacy_denied_invalid['option_reads'] && 0 === (int) $legacy_denied_invalid['db_queries'], 'throwing legacy methods and schema probes stay untouched when the gateway is absent' );
foreach (array('gateway-media-mismatch', 'gateway-media-wrong-type', 'gateway-nontranslated-source') as $scenario) {
	$case = lms_authoring_child($scenario);
	lms_authoring_assert('unavailable' === $case['value']['decision'] && 'none' === $case['value']['source'], "{$scenario}: media constraint must fail closed");
}

$gateway_media_errors = array(
	'gateway-media-error-context' => array('media_upload_context_required', 0),
	'gateway-media-error-entity' => array('invalid_localization_entity', 0),
	'gateway-media-error-not-found' => array('localization_entity_not_found', 0),
	'gateway-media-error-role' => array('invalid_media_role', 0),
	'gateway-media-error-language' => array('course_media_language_required', 0),
	'gateway-media-error-conflict' => array('course_revision_conflict', 12),
);
foreach ($gateway_media_errors as $scenario => $expected) {
	$case = lms_authoring_child($scenario);
	lms_authoring_assert('deny' === $case['value']['decision'] && $expected[0] === $case['value']['reason'] && $expected[1] === $case['value']['current_revision'] && 'gateway' === $case['value']['source'], "{$scenario}: finite gateway envelope mapping");
}
$required_extra = lms_authoring_child('gateway-media-error-required-extra');
lms_authoring_assert('unavailable' === $required_extra['value']['decision'] && 'none' === $required_extra['value']['source'], 'gateway WP_Error and arbitrary producer data are malformed');

foreach (array('gateway-media-error-required', 'gateway-media-error-required-zero', 'gateway-media-error-conflict-zero', 'gateway-media-error-conflict-equal', 'gateway-media-error-role-positive', 'gateway-media-error-unknown', 'gateway-media-error-malformed') as $scenario) {
	$case = lms_authoring_child($scenario);
	lms_authoring_assert('unavailable' === $case['value']['decision'] && 'none' === $case['value']['source'], "{$scenario}: malformed or unsafe producer envelope fails closed");
}

$absent_media_scenarios = array(
	'legacy-media',
	'legacy-media-denied-invalid',
	'legacy-translated-media',
	'legacy-invalid-media',
	'legacy-missing-context',
	'legacy-missing-localization',
	'legacy-missing-policy',
	'legacy-media-error-context',
	'legacy-media-error-entity',
	'legacy-media-error-not-found',
	'legacy-media-error-role',
	'legacy-media-error-language',
	'legacy-media-error-required',
	'legacy-media-error-conflict',
	'legacy-media-error-required-negative',
	'legacy-media-error-required-fraction',
	'legacy-media-error-required-overflow',
	'legacy-media-error-required-nonscalar',
	'legacy-media-error-conflict-zero',
	'local-context-course',
	'local-context-entity',
	'local-context-timeline',
	'local-context-negative',
	'local-context-fraction',
	'local-context-overflow',
	'local-context-nonscalar',
	'local-invalid-entity',
	'local-invalid-role',
	'local-invalid-language',
	'local-missing-user',
);
foreach ($absent_media_scenarios as $scenario) {
	$case = lms_authoring_child($scenario);
	lms_authoring_assert('unavailable' === $case['value']['decision'] && 'authorization_failed' === $case['value']['reason'] && 'none' === $case['value']['source'] && 0 === $case['value']['source_version_id'] && 0 === $case['value']['current_revision'], "{$scenario}: absent authoring gateway fails closed");
	lms_authoring_assert(array() === $case['legacy_calls'] && 0 === (int)$case['option_reads'] && 0 === (int)$case['db_queries'], "{$scenario}: old methods, schema readiness, and database reads are not used");
}

$translated = lms_authoring_child('legacy-translated-media');
lms_authoring_assert('unavailable' === $translated['value']['decision'] && 'authorization_failed' === $translated['value']['reason'] && 'none' === $translated['value']['source'], 'absent gateway does not authorize translated media through local LMS reads');

$working = lms_authoring_child('gateway-working-manager');
lms_authoring_assert('allow' === $working['value']['decision'] && 'manager_allowed' === $working['value']['reason'] && 'gateway' === $working['value']['source'], 'gateway working manager allow');
$working_translator = lms_authoring_child('gateway-working-translator');
lms_authoring_assert('allow' === $working_translator['value']['decision'] && 'translator_assigned' === $working_translator['value']['reason'], 'gateway working translator allow');
$working_deny = lms_authoring_child('gateway-working-deny');
lms_authoring_assert('deny' === $working_deny['value']['decision'] && 'translator_not_assigned' === $working_deny['value']['reason'], 'gateway working translator deny pair');
$working_identity = lms_authoring_child('gateway-working-identity');
lms_authoring_assert('unavailable' === $working_identity['value']['decision'] && 'none' === $working_identity['value']['source'], 'gateway working identity mismatch fails closed');
$working_type = lms_authoring_child('gateway-working-wrong-type');
lms_authoring_assert('unavailable' === $working_type['value']['decision'] && 'none' === $working_type['value']['source'], 'gateway working wrong type fails closed');
$working_bad = lms_authoring_child('gateway-bad-working');
lms_authoring_assert('unavailable' === $working_bad['value']['decision'] && 'none' === $working_bad['value']['source'], 'malformed working response fails closed');

$deletion = lms_authoring_child('gateway-deletion');
lms_authoring_assert('blocked' === $deletion['value']['decision'] && array(11) === $deletion['value']['library_version_ids'] && array(30) === $deletion['value']['working_media_source_ids'], 'gateway deletion references are bounded and normalized');
$deletion_allow = lms_authoring_child('gateway-deletion-allow');
lms_authoring_assert('allow' === $deletion_allow['value']['decision'] && 'no_references' === $deletion_allow['value']['reason'] && array() === $deletion_allow['value']['library_version_ids'], 'gateway deletion allow requires empty reference arrays');
foreach (array('gateway-deletion-empty', 'gateway-deletion-empty-unready') as $scenario) {
	$empty_deletion = lms_authoring_child($scenario);
	lms_authoring_assert('allow' === $empty_deletion['value']['decision'] && 'no_references_requested' === $empty_deletion['value']['reason'] && 'none' === $empty_deletion['value']['source'], "{$scenario}: an empty deletion inspection remains an authority-free no-op");
	lms_authoring_assert(array() === $empty_deletion['gateway_calls'] && array() === $empty_deletion['legacy_calls'] && 0 === (int)$empty_deletion['option_reads'] && 0 === (int)$empty_deletion['db_queries'], "{$scenario}: an empty deletion inspection must not discover or probe optional LMS authority");
}
$bad_deletion = lms_authoring_child('gateway-bad-deletion');
lms_authoring_assert('unavailable' === $bad_deletion['value']['decision'] && 'none' === $bad_deletion['value']['source'], 'deletion ids outside request fail closed');
foreach (array('gateway-deletion-extra', 'gateway-deletion-unsorted', 'gateway-deletion-bad-empty', 'gateway-deletion-wrong-type') as $scenario) {
	$case = lms_authoring_child($scenario);
	lms_authoring_assert('unavailable' === $case['value']['decision'] && 'none' === $case['value']['source'], "{$scenario}: deletion envelope constraint must fail closed");
}

$claim = lms_authoring_child('gateway-claim');
lms_authoring_assert('valid' === $claim['value']['decision'] && 'claim_linked' === $claim['value']['reason'] && 'gateway' === $claim['value']['source'], 'gateway claim allow');
$claim_invalid = lms_authoring_child('gateway-claim-invalid');
lms_authoring_assert('invalid' === $claim_invalid['value']['decision'] && 'claim_unlinked' === $claim_invalid['value']['reason'], 'gateway claim invalid pair');
foreach (array('gateway-bad-claim', 'gateway-claim-mismatch', 'gateway-claim-wrong-type') as $scenario) {
	$case = lms_authoring_child($scenario);
	lms_authoring_assert('unavailable' === $case['value']['decision'] && 'none' === $case['value']['source'], "{$scenario}: claim identity/envelope must fail closed");
}
$operation = lms_authoring_child('gateway-operation');
lms_authoring_assert('allow' === $operation['value']['decision'] && 'legacy_global_lms_authoring' === $operation['value']['reason'] && 'gateway' === $operation['value']['source'], 'gateway finite operation allow');
$operation_deny = lms_authoring_child('gateway-operation-deny');
lms_authoring_assert('deny' === $operation_deny['value']['decision'] && 'policy_denied' === $operation_deny['value']['reason'], 'gateway operation deny');
foreach (array('gateway-bad-operation', 'gateway-operation-action', 'gateway-operation-mismatch') as $scenario) {
	$case = lms_authoring_child($scenario);
	lms_authoring_assert('unavailable' === $case['value']['decision'] && 'none' === $case['value']['source'], "{$scenario}: operation envelope/action must fail closed");
}

	foreach (array('gateway-bad-readiness', 'gateway-unready', 'gateway-throw-readiness', 'gateway-wrong-version', 'gateway-missing-method', 'gateway-wrong-arity', 'gateway-throw-operation', 'gateway-bad-media', 'gateway-bad-working', 'gateway-bad-deletion', 'gateway-bad-claim', 'gateway-bad-operation') as $scenario) {
	$case = lms_authoring_child($scenario);
	lms_authoring_assert('none' === ($case['value']['source'] ?? null), "{$scenario}: gateway failure must have source=none");
	lms_authoring_assert(0 === (int)$case['option_reads'] && 0 === (int)$case['db_queries'] && array() === $case['legacy_calls'], "{$scenario}: gateway failure must not probe legacy authority");
}

$legacy_cases = array(
	'legacy-media'              => array( 'unavailable', 'authorization_failed' ),
	'legacy-working-manager'    => array( 'unavailable', 'authorization_failed' ),
	'legacy-working-translator' => array( 'unavailable', 'authorization_failed' ),
	'legacy-deletion'           => array( 'unavailable', 'reference_lookup_failed' ),
	'legacy-claim'              => array( 'unavailable', 'claim_lookup_failed' ),
	'legacy-operation'          => array( 'unavailable', 'authorization_failed' ),
	'legacy-denied'             => array( 'unavailable', 'authorization_failed' ),
);
foreach ($legacy_cases as $scenario => $expected) {
	$case = lms_authoring_child($scenario);
	lms_authoring_assert( in_array( $case['value']['decision'] ?? null, array( $expected[0] ), true ) && in_array( $case['value']['reason'] ?? null, array( $expected[1] ), true ) && 'none' === ( $case['value']['source'] ?? null ), "{$scenario}: complete legacy symbols cannot replace an absent gateway" );
	lms_authoring_assert( array() === $case['legacy_calls'], "{$scenario}: throwing legacy authority methods remain uncalled" );
	if ('legacy-deletion' !== $scenario) {
		lms_authoring_assert( 0 === (int) $case['option_reads'] && 0 === (int) $case['db_queries'], "{$scenario}: absent authoring authority does not run schema readiness or database queries" );
	} else {
		lms_authoring_assert( 0 === (int) $case['option_reads'] && 0 === (int) $case['db_queries'], 'legacy deletion marker refusal does not inspect Network schema or invoke legacy methods' );
	}
}
$legacy_empty = lms_authoring_child('legacy-no-references');
lms_authoring_assert('allow' === $legacy_empty['value']['decision'] && 'no_references_requested' === $legacy_empty['value']['reason'] && 'none' === $legacy_empty['value']['source'], 'an empty legacy deletion inspection remains an authority-free no-op');
lms_authoring_assert(array() === $legacy_empty['gateway_calls'] && array() === $legacy_empty['legacy_calls'] && 0 === (int)$legacy_empty['option_reads'] && 0 === (int)$legacy_empty['db_queries'], 'an empty legacy deletion inspection must not discover or probe optional LMS authority');
lms_authoring_assert(array() === $legacy_empty['marker_autoloads'], 'an empty deletion inspection must not autoload optional Network markers');

foreach (array('legacy-missing-option', 'legacy-old-schema', 'legacy-pending', 'legacy-query-failure', 'legacy-missing-context', 'legacy-bad-payload', 'legacy-missing-policy', 'legacy-missing-localization', 'legacy-missing-db-installer', 'legacy-missing-wpdb', 'legacy-global-partial-schema') as $scenario) {
	$case            = lms_authoring_child($scenario);
	$expected_reason = 'legacy-bad-payload' === $scenario ? 'reference_lookup_failed' : 'authorization_failed';
	lms_authoring_assert( 'unavailable' === ( $case['value']['decision'] ?? null ) && ( $case['value']['reason'] ?? null ) === $expected_reason && 'none' === ( $case['value']['source'] ?? null ), "{$scenario}: absent authoring authority fails closed" );
	lms_authoring_assert( array() === $case['legacy_calls'] && 0 === (int) $case['option_reads'] && 0 === (int) $case['db_queries'], "{$scenario}: old methods and schema probes remain unused" );
}
$neutral = lms_authoring_child('neutral-absent');
lms_authoring_assert('allow' === $neutral['value']['decision'] && 'no_references' === $neutral['value']['reason'] && 'none' === $neutral['value']['source'], 'a proven marker-free standalone install may allow deletion without references');
lms_authoring_assert(array() === $neutral['value']['working_media_source_ids'] && array() === $neutral['value']['published_revision_ids'], 'neutral deletion allow must expose no references');
lms_authoring_assert(4 === (int)$neutral['option_reads'] && 7 === (int)$neutral['db_queries'] && array() === $neutral['legacy_calls'], 'marker-free neutral allow must prove all option and table markers absent without invoking legacy authority');
lms_authoring_assert(
	array(
		'wp_iarf_lms_courses',
		'wp_iarf_lms_syllabus',
		'wp_iarf_lms_attachments',
		'wp_iarf_lms_course_languages',
		'wp_iarf_lms_media_tracks',
		'wp_iarf_lms_media_sources',
		'wp_iarf_lms_course_revisions',
	) === $neutral['table_probes'],
	'a neutral deletion allow must probe each of the seven reviewed Network tables'
);
lms_authoring_assert(array() === $neutral['marker_autoloads'], 'neutrality proof must not autoload Network provider classes');
foreach (array('neutral-class-present', 'neutral-helper-present', 'neutral-option-present', 'neutral-table-present', 'neutral-table-malformed', 'neutral-db-failure') as $scenario) {
	$case = lms_authoring_child($scenario);
	lms_authoring_assert('unavailable' === ($case['value']['decision'] ?? null) && 'none' === ($case['value']['source'] ?? null), "{$scenario}: uncertain legacy marker state must be unavailable");
	lms_authoring_assert(array() === $case['legacy_calls'] && array() === $case['marker_autoloads'], "{$scenario}: marker refusal does not invoke or autoload old Network methods");
	if ('neutral-class-present' === $scenario || 'neutral-helper-present' === $scenario) {
		lms_authoring_assert(0 === (int)$case['option_reads'] && 0 === (int)$case['db_queries'], 'a loaded installer marker stops neutrality classification before option or table probes');
	} elseif ('neutral-option-present' === $scenario) {
		lms_authoring_assert(1 === (int)$case['option_reads'] && 0 === (int)$case['db_queries'], 'a legacy option marker must stop neutral classification before table probes');
	} else {
		lms_authoring_assert(4 === (int)$case['option_reads'] && 1 === (int)$case['db_queries'], "{$scenario}: the first table marker or database failure must stop classification");
		lms_authoring_assert( array( 'wp_iarf_lms_courses' ) === $case['table_probes'], "{$scenario}: uncertainty at the first table marker stops the remaining probes" );
	}
}

foreach (array('gateway-identity', 'gateway-revision') as $scenario) {
	$case = lms_authoring_child($scenario);
	lms_authoring_assert('unavailable' === $case['value']['decision'] && 'none' === $case['value']['source'], "{$scenario}: media mismatch must fail closed");
}

foreach ( array(
	'legacy-invalid-media'     => array( 'unavailable', 'authorization_failed' ),
	'legacy-invalid-working'   => array( 'deny', 'invalid_request' ),
	'legacy-invalid-claim'     => array( 'invalid', 'invalid_claim' ),
	'legacy-invalid-operation' => array( 'deny', 'invalid_operation' ),
) as $scenario => $expected ) {
	$case = lms_authoring_child( $scenario );
	lms_authoring_assert( $expected[0] === ( $case['value']['decision'] ?? null ) && $expected[1] === ( $case['value']['reason'] ?? null ) && 'none' === ( $case['value']['source'] ?? null ), "{$scenario}: invalid request retains its finite fail-closed result" );
	lms_authoring_assert( array() === $case['legacy_calls'] && 0 === (int) $case['option_reads'] && 0 === (int) $case['db_queries'], "{$scenario}: invalid requests do not invoke legacy authority or schema readiness" );
}

$library_root = dirname(__DIR__) . '/free-library';
$legacy_global_helper_owners = array();
$php_files = new RecursiveIteratorIterator(new RecursiveDirectoryIterator($library_root, FilesystemIterator::SKIP_DOTS));
foreach ($php_files as $php_file) {
	if (!$php_file->isFile() || 'php' !== strtolower($php_file->getExtension())) continue;
	$contents = file_get_contents($php_file->getPathname());
	lms_authoring_assert(false !== $contents, 'Library PHP source must remain readable for the authoring caller ratchet');
	if (false !== strpos($contents, 'iarf_user_can_manage_lms_courses')) {
		$legacy_global_helper_owners[] = str_replace('\\', '/', substr($php_file->getPathname(), strlen($library_root) + 1));
	}
}
sort($legacy_global_helper_owners);
lms_authoring_assert(
	array('includes/core/class-free-library-lms-authoring-adapter.php') === $legacy_global_helper_owners,
	'the legacy global LMS authoring helper must remain owned exclusively by the compatibility adapter'
);

$migrated_callers = array(
	'free-library.php',
	'includes/rest-api/class-free-library-rest-items-controller.php',
	'includes/rest-api/class-free-library-rest-localizations-controller.php',
	'includes/rest-api/class-free-library-rest-uploads-controller.php',
	'includes/services/class-free-library-item-write-service.php',
	'includes/services/class-free-library-localization-service.php',
	'includes/services/class-free-library-media-service.php',
);
foreach ($migrated_callers as $caller) {
	$contents = file_get_contents($library_root . '/' . $caller);
	lms_authoring_assert(false !== $contents, "{$caller}: migrated caller source must remain readable");
	lms_authoring_assert(false === strpos($contents, 'iarf_user_can_manage_lms_courses'), "{$caller}: migrated caller must not reacquire the legacy global helper");
	lms_authoring_assert(false === strpos($contents, 'iarf_lms_'), "{$caller}: migrated caller must not reacquire mutable Network table ownership");
}

$deletion_arrays = array(
	'library_version_ids' => array(),
	'library_item_ids' => array(),
	'working_media_source_ids' => array(),
	'working_media_track_ids' => array(),
	'published_revision_ids' => array(),
	'published_course_ids' => array(),
);
$valid_blocked_deletions = array(
	'gateway-deletion-item-only' => array(array(), array(5, 6), array_merge($deletion_arrays, array('library_item_ids' => array(5, 6)))),
	'gateway-deletion-version-only' => array(array(11, 12), array(), array_merge($deletion_arrays, array('library_version_ids' => array(11, 12)))),
	'gateway-deletion-mixed-assets' => array(array(11, 12), array(5, 6), array_merge($deletion_arrays, array('library_version_ids' => array(11, 12), 'library_item_ids' => array(5, 6)))),
);
foreach ($valid_blocked_deletions as $scenario => $expected) {
	$case = lms_authoring_child($scenario);
	$value = $case['value'];
	lms_authoring_assert('blocked' === ($value['decision'] ?? null) && 'lms_reference_exists' === ($value['reason'] ?? null) && 'gateway' === ($value['source'] ?? null), "{$scenario}: a matched reference-only v1 blocker retains gateway authority");
	foreach ($expected[2] as $key => $ids) {
		$actual_ids = $value[$key] ?? null;
		lms_authoring_assert($ids === $actual_ids, "{$scenario}: {$key} must preserve the exact bounded identity list");
	}
	lms_authoring_assert(array(array($expected[0], $expected[1])) === $case['deletion_args'], "{$scenario}: request identities reach the producer sorted and deduplicated");
	lms_authoring_assert(!array_key_exists('provider_id', $value) && !array_key_exists('entity_id', $value), "{$scenario}: the adapter must not invent provider or entity IDs");
}

foreach (array('gateway-deletion-all-empty-blocked', 'gateway-deletion-track-only', 'gateway-deletion-course-only', 'gateway-bad-item-deletion') as $scenario) {
	$case = lms_authoring_child($scenario);
	lms_authoring_assert('unavailable' === ($case['value']['decision'] ?? null) && 'none' === ($case['value']['source'] ?? null), "{$scenario}: unsupported or unmatched blocker evidence must remain unavailable rather than allow");
}


foreach ( array( 'ready', 'deny', 'unavailable', 'unready', 'absent', 'missing', 'arity-short', 'arity-long', 'arity-required', 'variadic', 'nonstatic', 'private', 'throw', 'wrong-course', 'wrong-version', 'string-id', 'string-contract', 'wrong-contract', 'extra-key', 'wrong-allow', 'malformed' ) as $case ) {
	$output = array();
	$status = 0; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the standalone fixture process uses this synthetic state; no live WordPress runtime is loaded.
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --version-child ' . escapeshellarg( $case ), $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- The escaped fixed local PHP fixture is isolated because optional classes cannot be unloaded.
	lms_authoring_assert( 0 === $status && 'PASS: ' . $case === implode( "\n", $output ), "optional version capability child {$case}" ); // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Exact fixture assertion keeps actual and expected expressions together; neither operand mutates state.
}

echo "LMS authoring adapter contract tests passed.\n";
