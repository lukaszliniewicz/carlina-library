<?php

declare(strict_types=1);

/**
 * Focused Free Library enforcement checks for the LMS authority boundary.
 * Gateway/absence variants use child processes because optional PHP classes
 * cannot be unloaded between scenarios.
 */

function lms_boundary_assert( bool $condition, string $message ): void {
    if ( $condition ) return;
    fwrite( STDERR, "FAIL: {$message}\n" );
    exit( 1 );
}

$gateway_failure_cases = array(
	'gateway-version-throw'          => array(
		'throw_at'             => 'contract_version',
		'null_field'           => '',
		'authorization_reason' => 'gateway_readiness_error',
		'canonical_reason'     => 'gateway_readiness_error',
		'readiness_calls'      => 0,
	),
	'gateway-readiness-throw'        => array(
		'throw_at'             => 'readiness',
		'null_field'           => '',
		'authorization_reason' => 'gateway_readiness_error',
		'canonical_reason'     => 'gateway_readiness_error',
		'readiness_calls'      => 1,
	),
	'gateway-authorization-throw'    => array(
		'throw_at'             => 'authorization',
		'null_field'           => '',
		'authorization_reason' => 'gateway_authorization_error',
		'canonical_reason'     => 'published_public',
		'readiness_calls'      => 1,
	),
	'gateway-canonical-throw'        => array(
		'throw_at'             => 'canonical',
		'null_field'           => '',
		'authorization_reason' => 'published_public',
		'canonical_reason'     => 'gateway_canonical_error',
		'readiness_calls'      => 1,
	),
	'gateway-readiness-nonarray'     => array(
		'throw_at'             => '',
		'null_field'           => 'readiness',
		'authorization_reason' => 'gateway_contract_version_mismatch',
		'canonical_reason'     => 'gateway_contract_version_mismatch',
		'readiness_calls'      => 1,
	),
	'gateway-authorization-nonarray' => array(
		'throw_at'             => '',
		'null_field'           => 'authorization',
		'authorization_reason' => 'gateway_authorization_malformed',
		'canonical_reason'     => 'published_public',
		'readiness_calls'      => 1,
	),
	'gateway-canonical-nonarray'     => array(
		'throw_at'             => '',
		'null_field'           => 'canonical',
		'authorization_reason' => 'published_public',
		'canonical_reason'     => 'gateway_authorization_malformed',
		'readiness_calls'      => 1,
	),
);


if ( '--version-child' === ( $argv[1] ?? '' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
	$scenario                        = (string) ( $argv[2] ?? '' );
	$GLOBALS['version_case']         = $scenario;
	$GLOBALS['version_calls']        = array();
	$GLOBALS['version_legacy_calls'] = 0;
	// phpcs:disable Universal.Files.SeparateFunctionsFromOO.Mixed -- Standalone contract fixtures define the synthetic host functions and classes together.
	/** Synthetic optional-host contract double for an isolated CLI fixture. */
	class Version_Probe_DB {
	// phpcs:enable Universal.Files.SeparateFunctionsFromOO.Mixed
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
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- This standalone fixture supplies several cooperating host doubles in one isolated process.
	/** Synthetic optional-host contract double for an isolated CLI fixture. */
	class IARF_LMS_Publication_Service {
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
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
	// phpcs:disable Generic.Files.OneObjectStructurePerFile.MultipleFound -- This standalone fixture supplies several cooperating host doubles in one isolated process.
	/** Synthetic optional-host contract double for an isolated CLI fixture. */
	class IARF_LMS_Access_Policy {
	// phpcs:enable Generic.Files.OneObjectStructurePerFile.MultipleFound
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
		$optional   = $visibility . ' ' . $static . 'function authorize_published_media_read(' . $signature . ') {
			$GLOBALS["version_calls"][] = func_get_args();
			if ("throw" === $GLOBALS["version_case"]) throw new RuntimeException("raw gateway failure");
			$r = array("decision"=>"allow","reason"=>"published_content_allowed","course_id"=>41,"library_version_id"=>88,"contract_version"=>1);
			if ("deny" === $GLOBALS["version_case"]) {$r["decision"]="deny"; $r["reason"]="policy_denied";}
			if ("unavailable" === $GLOBALS["version_case"]) {$r["decision"]="unavailable"; $r["reason"]="degraded";}
			if ("wrong-course" === $GLOBALS["version_case"]) $r["course_id"]=42;
			if ("wrong-version" === $GLOBALS["version_case"]) $r["library_version_id"]=89;
			if ("string-id" === $GLOBALS["version_case"]) $r["course_id"]="41";
			if ("string-contract" === $GLOBALS["version_case"]) $r["contract_version"]="1";
			if ("wrong-contract" === $GLOBALS["version_case"]) $r["contract_version"]=2;
			if ("extra-key" === $GLOBALS["version_case"]) $r["source"]="gateway";
			if ("wrong-allow" === $GLOBALS["version_case"]) $r["reason"]="translator_assigned";
			if ("malformed" === $GLOBALS["version_case"]) return null;
			return $r;
		}';
	}
	if ( 'absent' !== $scenario ) {
		eval( // phpcs:ignore Squiz.PHP.Eval.Discouraged -- Only finite fixture-owned class definitions are evaluated to model optional capability signatures.
			'final class IARF_LMS_Library_Gateway {
			const CONTRACT_VERSION=1;
			public static function contract_version(){return 1;}
			public static function readiness(){return array("contract_version"=>1,"ready"=>"unready" !== $GLOBALS["version_case"],"status"=>"unready" === $GLOBALS["version_case"] ? "degraded":"ready","reason"=>"unready" === $GLOBALS["version_case"] ? "readiness_failed":"ready","installed_db_version"=>"1","required_db_version"=>"1");}
			public static function authorize_projection($course,$action,$user=null){return array("decision"=>"allow","reason"=>"policy_allowed","course_id"=>41,"published_revision_id"=>1);} public static function canonical_url($course,$user=0){return array();}
		' . $optional . '}'
		);
	}
	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-adapter.php';
	$result   = Free_Library_LMS_Adapter::authorize_published_media_read( 41, 88, 0 );
	$expected = in_array( $scenario, array( 'ready', 'deny', 'unavailable' ), true ) ? ( 'ready' === $scenario ? 'allow' : $scenario ) : 'unavailable';
	lms_boundary_assert( $expected === $result['decision'], "{$scenario}: optional exact-version decision" );
	lms_boundary_assert( ( in_array( $scenario, array( 'ready', 'deny', 'unavailable' ), true ) ? 'gateway' : 'none' ) === $result['source'], "{$scenario}: source records only valid gateway response" );
	lms_boundary_assert( 41 === $result['course_id'] && 88 === $result['library_version_id'] && 1 === $result['contract_version'], 'exact normalized identity' );
	lms_boundary_assert( 0 === $GLOBALS['version_legacy_calls'], 'optional failures never probe old providers or tables' );
	if ( $GLOBALS['version_calls'] ) {
		lms_boundary_assert( array( array( 41, 88, 0 ) ) === $GLOBALS['version_calls'], 'exact explicit principal and one capability call' );
	}
	if ( in_array( $scenario, array( 'missing', 'arity-short', 'arity-long', 'arity-required', 'variadic', 'nonstatic', 'private' ), true ) ) {
		lms_boundary_assert( 'allow' === Free_Library_LMS_Adapter::authorize_projection( 41, 'content', 0 )['decision'], 'optional capability never invalidates healthy required methods' );
		lms_boundary_assert( array() === $GLOBALS['version_calls'], 'incompatible capability was never invoked' );
	}
	echo "PASS: {$scenario}\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The finite child receipt is plain CLI text, not HTML output.
	exit;
}

if ( '--projection-policy-child' === ( $argv[1] ?? '' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
	$sync_mode_shape                                = (string) ( $argv[2] ?? '' );
	$GLOBALS['lms_boundary']                        = array(
		'gateway_authorization_calls' => 0,
		'gateway_readiness_calls'     => 0,
	);
	$GLOBALS['lms_boundary_user_id']                = 0;
	$GLOBALS['lms_boundary_logged_in']              = false;
	$GLOBALS['lms_boundary_capabilities']           = array();
	$GLOBALS['lms_boundary_current_user_can_calls'] = 0;

	eval( // phpcs:ignore Squiz.PHP.Eval.Discouraged -- The isolated child fixture installs a literal gateway double that can explicitly allow.
		<<<'PHP'
		final class IARF_LMS_Library_Gateway {
			const CONTRACT_VERSION = 1;
			public static function contract_version(): int { return 1; }
			public static function readiness(): array {
				++$GLOBALS['lms_boundary']['gateway_readiness_calls'];
				return array( 'contract_version' => 1, 'ready' => true, 'status' => 'ready', 'reason' => 'ready', 'installed_db_version' => '1', 'required_db_version' => '1' );
			}
			public static function authorize_projection( $course_id, $action, $user_id = null ): array {
				unset( $action, $user_id );
				++$GLOBALS['lms_boundary']['gateway_authorization_calls'];
				return array( 'decision' => 'allow', 'reason' => 'published_public', 'course_id' => (int) $course_id, 'published_revision_id' => 9 );
			}
			public static function canonical_url( $course_id, $user_id = 0 ): array {
				unset( $user_id );
				return array( 'decision' => 'allow', 'reason' => 'published_public', 'course_id' => (int) $course_id, 'published_revision_id' => 9, 'url' => 'https://network.invalid/courses/example/' );
			}
		}
	PHP
	);

	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-policy-service.php';
	$extra = match ( $sync_mode_shape ) {
		'absent' => '{"lms_course_id":41}',
		'null'   => '{"lms_course_id":41,"lms_sync_mode":null}',
		'empty'  => '{"lms_course_id":41,"lms_sync_mode":""}',
		default => '',
	};
	$item           = (object) array(
		'id'            => 991,
		'author_id'     => 7,
		'status'        => 'publish',
		'visibility'    => 'private',
		'access_level'  => 'default',
		'sharing_token' => 'fixture-matching-share-token',
		'lms_mode'      => 1,
		'extra_data'    => $extra,
	);
	$classification = Free_Library_LMS_Projection_Classifier::classify( $item );
	lms_boundary_assert( 'ambiguous' === $classification['kind'] && 'missing_lms_sync_mode' === $classification['reason'], "{$sync_mode_shape}: explicit classifier state" );
	$gateway_probe = Free_Library_LMS_Adapter::authorize_projection( 41, 'overview', 0 );
	lms_boundary_assert( 'allow' === $gateway_probe['decision'] && 1 === $GLOBALS['lms_boundary']['gateway_authorization_calls'], 'The fixture gateway must be capable of an allow.' );
	$GLOBALS['lms_boundary']['gateway_authorization_calls'] = 0;

	$GLOBALS['lms_boundary_user_id']      = 108;
	$GLOBALS['lms_boundary_logged_in']    = true;
	$GLOBALS['lms_boundary_capabilities'] = array(
		'edit_others_posts' => true,
		'manage_options'    => true,
	);

	$admin_decision = Free_Library_Policy_Service::decide_item_metadata_view( $item, '' );
	lms_boundary_assert( false === $admin_decision['allowed'] && 'ambiguous' === $admin_decision['factors']['projection_kind'], "{$sync_mode_shape}: administrator cannot grant ordinary access" );
	lms_boundary_assert( 0 === $GLOBALS['lms_boundary_current_user_can_calls'] && 0 === $GLOBALS['lms_boundary']['gateway_authorization_calls'], "{$sync_mode_shape}: admin denial precedes host and LMS authority" );

	$GLOBALS['lms_boundary_user_id']      = 0;
	$GLOBALS['lms_boundary_logged_in']    = false;
	$GLOBALS['lms_boundary_capabilities'] = array();

	$token_decision = Free_Library_Policy_Service::decide_item_metadata_view( $item, 'fixture-matching-share-token' );
	lms_boundary_assert( false === $token_decision['allowed'] && 'ambiguous' === $token_decision['factors']['projection_kind'], "{$sync_mode_shape}: matching token cannot grant ordinary access" );
	lms_boundary_assert( 0 === $GLOBALS['lms_boundary_current_user_can_calls'] && 0 === $GLOBALS['lms_boundary']['gateway_authorization_calls'], "{$sync_mode_shape}: token denial does not reach host or LMS authority" );
	echo "PASS: missing-sync-policy-{$sync_mode_shape}\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The exact receipt is plain CLI output from this fixture.
	exit( 0 );
}

if ( '--child' === ( $argv[1] ?? '' ) ) {
	define( 'ABSPATH', __DIR__ . '/' );
	$scenario                                = (string) ( $argv[2] ?? '' );
	$gateway_state                           = array(
		'readiness'     => array(
			'contract_version'     => 1,
			'ready'                => true,
			'status'               => 'ready',
			'reason'               => 'ready',
			'installed_db_version' => '1',
			'required_db_version'  => '1',
		),
		'authorization' => array(
			'decision'              => 'allow',
			'reason'                => 'published_public',
			'course_id'             => 41,
			'published_revision_id' => 9,
		),
		'canonical'     => array(
			'decision'              => 'allow',
			'reason'                => 'published_public',
			'course_id'             => 41,
			'published_revision_id' => 9,
			'url'                   => 'https://network.invalid/courses/example/',
		),
	);
	$GLOBALS['lms_boundary']                 = array(
		'gateway'                 => $gateway_state,
		'legacy_calls'            => 0,
		'gateway_readiness_calls' => 0,
		'throw_at'                => '',
		'authorization_calls'     => array(),
		'canonical_calls'         => array(),
	);
	$GLOBALS['lms_boundary_principal_reads'] = 0;
	$GLOBALS['lms_boundary_user_id']         = 61;
	$fault                                   = $gateway_failure_cases[ $scenario ] ?? null;
	if ( null !== $fault ) {
		$GLOBALS['lms_boundary']['throw_at'] = $fault['throw_at'];
		if ( '' !== $fault['null_field'] ) {
			$GLOBALS['lms_boundary']['gateway'][ $fault['null_field'] ] = null;
		}
	}

	if ( 'gateway-ready' === $scenario || 'gateway-denied' === $scenario || 'gateway-unready' === $scenario || 'gateway-malformed' === $scenario || 'gateway-readiness-malformed' === $scenario || 'gateway-archived' === $scenario || null !== $fault ) {
		final class IARF_LMS_Library_Gateway {
			const CONTRACT_VERSION = 1;
			public static function contract_version(): int {
				if ( 'contract_version' === $GLOBALS['lms_boundary']['throw_at'] ) {
					throw new RuntimeException( 'synthetic gateway version failure' );
				}
				return 1;
			}
			public static function readiness() {
				++$GLOBALS['lms_boundary']['gateway_readiness_calls'];
				if ( 'readiness' === $GLOBALS['lms_boundary']['throw_at'] ) {
					throw new RuntimeException( 'synthetic gateway readiness failure' );
				}
				return $GLOBALS['lms_boundary']['gateway']['readiness'];
			}
			public static function authorize_projection( $course_id, $action, $user_id = null ) {
				$GLOBALS['lms_boundary']['authorization_calls'][] = array( $course_id, $action, $user_id );
				if ( 'authorization' === $GLOBALS['lms_boundary']['throw_at'] ) {
					throw new RuntimeException( 'synthetic gateway authorization failure' );
				}
				$response = $GLOBALS['lms_boundary']['gateway']['authorization'];
				if ( is_array( $response ) ) {
					$response['course_id'] = (int) $course_id;
				}
				return $response;
			}
			public static function canonical_url( $course_id, $user_id = 0 ) {
				$GLOBALS['lms_boundary']['canonical_calls'][] = array( $course_id, $user_id );
				if ( 'canonical' === $GLOBALS['lms_boundary']['throw_at'] ) {
					throw new RuntimeException( 'synthetic gateway canonical failure' );
				}
				$response = $GLOBALS['lms_boundary']['gateway']['canonical'];
				if ( is_array( $response ) ) {
					$response['course_id'] = (int) $course_id;
				}
				return $response;
			}
		}
		if ( 'gateway-unready' === $scenario ) {
			$GLOBALS['lms_boundary']['gateway']['readiness']['ready']  = false;
			$GLOBALS['lms_boundary']['gateway']['readiness']['status'] = 'migration_pending';
			$GLOBALS['lms_boundary']['gateway']['readiness']['reason'] = 'migration_pending';
		}
		if ( 'gateway-denied' === $scenario ) {
			$GLOBALS['lms_boundary']['gateway']['authorization']['decision'] = 'deny';
			$GLOBALS['lms_boundary']['gateway']['authorization']['reason']   = 'policy_denied';
		}
		if ( 'gateway-malformed' === $scenario ) {
			$GLOBALS['lms_boundary']['gateway']['authorization'] = array(
				'decision'  => 'allow',
				'course_id' => 41,
			);
			$GLOBALS['lms_boundary']['gateway']['canonical']     = array(
				'decision'  => 'allow',
				'course_id' => 41,
			);
		}
		if ( 'gateway-readiness-malformed' === $scenario ) {
			unset( $GLOBALS['lms_boundary']['gateway']['readiness']['installed_db_version'] );
		}
		if ( 'gateway-archived' === $scenario ) {
			$GLOBALS['lms_boundary']['gateway']['authorization'] = array(
				'decision'              => 'deny',
				'reason'                => 'archived',
				'course_id'             => 41,
				'published_revision_id' => 9,
			);
		}
	} elseif ( 'gateway-incompatible' === $scenario ) {
		final class IARF_LMS_Library_Gateway {
			const CONTRACT_VERSION = 2;
			public static function contract_version(): int {
				return 2; }
			public static function readiness(): array {
				return array(); }
		}
	} elseif ( 'gateway-partial' === $scenario ) {
		final class IARF_LMS_Library_Gateway {
			const CONTRACT_VERSION = 1;
			public static function contract_version(): int {
				return 1; }
			public static function readiness(): array {
				return array(); }
			public static function authorize_projection( $course_id, $action, $user_id = null ): array {
				unset( $course_id, $action, $user_id );
				return array(); }
		}
	} elseif ( 'absent-legacy-contract' === $scenario ) {
		final class IARF_LMS_Publication_Service {
			public function get_published_snapshot( $course_id ) {
				unset( $course_id );
				++$GLOBALS['lms_boundary']['legacy_calls'];
				throw new RuntimeException( 'legacy LMS authority must not be invoked' );
			}
		}
		final class IARF_LMS_Access_Policy {
			/**
			 * Fail if a removed legacy authorization method is invoked.
			 *
			 * @param mixed $course Course passed to the obsolete policy.
			 * @param mixed $user_id User passed to the obsolete policy.
			 * @return void
			 * @throws RuntimeException Always, to fail the test on use.
			 */
			public static function can_view_overview( $course, $user_id ) {
				unset( $course, $user_id );
				++$GLOBALS['lms_boundary']['legacy_calls'];
				throw new RuntimeException( 'legacy LMS authority must not be invoked' );
			}
			/**
			 * Fail if a removed legacy authorization method is invoked.
			 *
			 * @param mixed $course Course passed to the obsolete policy.
			 * @param mixed $user_id User passed to the obsolete policy.
			 * @param mixed $is_enrolled Enrollment status passed to the obsolete policy.
			 * @return void
			 * @throws RuntimeException Always, to fail the test on use.
			 */
			public static function can_view_content( $course, $user_id, $is_enrolled = null ) {
				unset( $course, $user_id, $is_enrolled );
				++$GLOBALS['lms_boundary']['legacy_calls'];
				throw new RuntimeException( 'legacy LMS authority must not be invoked' );
			}
		}
		final class IARF_Course_Service {
			/**
			 * Fail if a removed legacy course reader is invoked.
			 *
			 * @param mixed $course_id Course identifier.
			 * @param mixed $user_id User identifier.
			 * @return void
			 * @throws RuntimeException Always, to fail the test on use.
			 */
			public function get_course( $course_id, $user_id = 0 ) {
				unset( $course_id, $user_id );
				++$GLOBALS['lms_boundary']['legacy_calls'];
				throw new RuntimeException( 'legacy LMS authority must not be invoked' );
			}
		}
		final class IARF_LMS_Permalink_Service {
			/**
			 * Fail if a removed legacy URL resolver is invoked.
			 *
			 * @param mixed $course Course passed to the obsolete resolver.
			 * @return void
			 * @throws RuntimeException Always, to fail the test on use.
			 */
			public static function course_url( $course ) {
				unset( $course );
				++$GLOBALS['lms_boundary']['legacy_calls'];
				throw new RuntimeException( 'legacy LMS authority must not be invoked' );
			}
		}
	}

	// A present gateway, even an unhealthy one, must prevent the compatibility
	// provider pair from becoming an implicit authority fallback.
	if ( 0 === strpos( $scenario, 'gateway-' ) ) {
		final class IARF_LMS_Publication_Service {
			public function get_published_snapshot( $course_id ) {
				unset( $course_id );
				++$GLOBALS['lms_boundary']['legacy_calls'];
				throw new RuntimeException( 'legacy LMS authority must not be invoked' );
			}
		}
		final class IARF_LMS_Access_Policy {
			/**
			 * Fail if a removed legacy authorization method is invoked.
			 *
			 * @param mixed $course Course passed to the obsolete policy.
			 * @param mixed $user_id User passed to the obsolete policy.
			 * @return void
			 * @throws RuntimeException Always, to fail the test on use.
			 */
			public static function can_view_overview( $course, $user_id ) {
				unset( $course, $user_id );
				++$GLOBALS['lms_boundary']['legacy_calls'];
				throw new RuntimeException( 'legacy LMS authority must not be invoked' );
			}
			/**
			 * Fail if a removed legacy authorization method is invoked.
			 *
			 * @param mixed $course Course passed to the obsolete policy.
			 * @param mixed $user_id User passed to the obsolete policy.
			 * @param mixed $is_enrolled Enrollment status passed to the obsolete policy.
			 * @return void
			 * @throws RuntimeException Always, to fail the test on use.
			 */
			public static function can_view_content( $course, $user_id, $is_enrolled = null ) {
				unset( $course, $user_id, $is_enrolled );
				++$GLOBALS['lms_boundary']['legacy_calls'];
				throw new RuntimeException( 'legacy LMS authority must not be invoked' );
			}
		}
		final class IARF_Course_Service {
			/**
			 * Fail if a removed legacy course reader is invoked.
			 *
			 * @param mixed $course_id Course identifier.
			 * @param mixed $user_id User identifier.
			 * @return void
			 * @throws RuntimeException Always, to fail the test on use.
			 */
			public function get_course( $course_id, $user_id = 0 ) {
				unset( $course_id, $user_id );
				++$GLOBALS['lms_boundary']['legacy_calls'];
				throw new RuntimeException( 'legacy LMS authority must not be invoked' );
			}
		}
		final class IARF_LMS_Permalink_Service {
			/**
			 * Fail if a removed legacy URL resolver is invoked.
			 *
			 * @param mixed $course Course passed to the obsolete resolver.
			 * @return void
			 * @throws RuntimeException Always, to fail the test on use.
			 */
			public static function course_url( $course ) {
				unset( $course );
				++$GLOBALS['lms_boundary']['legacy_calls'];
				throw new RuntimeException( 'legacy LMS authority must not be invoked' );
			}
		}
	}

	require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-adapter.php';
	$invalid_input   = 'absent-invalid-input' === $scenario;
	$authorization   = Free_Library_LMS_Adapter::authorize_projection( $invalid_input ? 0 : 41, 'overview', 0 );
	$canonical       = Free_Library_LMS_Adapter::canonical_url( $invalid_input ? 0 : 41, 0 );
	$cache_signature = Free_Library_LMS_Adapter::cache_signature();

	if ( 'gateway-ready' === $scenario ) {
		lms_boundary_assert( 'allow' === $authorization['decision'] && 'gateway' === $authorization['source'], 'ready gateway authorizes a published projection' );
		lms_boundary_assert( 'https://network.invalid/courses/example/' === $canonical['url'], 'ready gateway supplies the canonical URL' );
		lms_boundary_assert( 1 === $GLOBALS['lms_boundary']['gateway_readiness_calls'], 'adapter caches gateway readiness for the request' );
		lms_boundary_assert( 0 === $GLOBALS['lms_boundary_principal_reads'], 'explicit anonymous principals never reread the current user' );
		$explicit_authorization = Free_Library_LMS_Adapter::authorize_projection( 41, 'content', 17 );
		$explicit_canonical     = Free_Library_LMS_Adapter::canonical_url( 41, 23 );
		$implicit_authorization = Free_Library_LMS_Adapter::authorize_projection( 41, 'overview' );
		$default_canonical      = Free_Library_LMS_Adapter::canonical_url( 41 );
		lms_boundary_assert( 'allow' === $explicit_authorization['decision'] && 'allow' === $explicit_canonical['decision'] && 'allow' === $implicit_authorization['decision'] && 'allow' === $default_canonical['decision'], 'principal forwarding preserves successful authority' );
		lms_boundary_assert( array( array( 41, 'overview', 0 ), array( 41, 'content', 17 ), array( 41, 'overview', 61 ) ) === $GLOBALS['lms_boundary']['authorization_calls'], 'projection authority receives exact course, action and principal' );
		lms_boundary_assert( array( array( 41, 0 ), array( 41, 23 ), array( 41, 0 ) ) === $GLOBALS['lms_boundary']['canonical_calls'], 'canonical authority receives explicit principals and keeps its anonymous default' );
		lms_boundary_assert( 1 === $GLOBALS['lms_boundary_principal_reads'] && 1 === $GLOBALS['lms_boundary']['gateway_readiness_calls'], 'only the omitted projection principal reads the current user, with request-stable readiness' );
	} elseif ( null !== $fault ) {
		$authorization_allows = 'published_public' === $fault['authorization_reason'];
		$canonical_allows     = 'published_public' === $fault['canonical_reason'];
		lms_boundary_assert( ( $authorization_allows ? 'allow' : 'unavailable' ) === $authorization['decision'] && $fault['authorization_reason'] === $authorization['reason'], $scenario . ' preserves the exact authorization result' );
		lms_boundary_assert( ( $canonical_allows ? 'allow' : 'unavailable' ) === $canonical['decision'] && $fault['canonical_reason'] === $canonical['reason'], $scenario . ' preserves the independent canonical result' );
		lms_boundary_assert( ( $canonical_allows ? 'https://network.invalid/courses/example/' : '' ) === $canonical['url'], $scenario . ' never substitutes a local canonical URL' );
		lms_boundary_assert( $fault['readiness_calls'] === $GLOBALS['lms_boundary']['gateway_readiness_calls'] && 0 === $GLOBALS['lms_boundary_principal_reads'], $scenario . ' caches readiness without rereading an explicit principal' );
	} elseif ( 'gateway-denied' === $scenario ) {
		lms_boundary_assert( 'deny' === $authorization['decision'] && 'policy_denied' === $authorization['reason'], 'gateway deny decisions pass through without Library policy fallback' );
	} elseif ( 'gateway-archived' === $scenario ) {
		lms_boundary_assert( 'deny' === $authorization['decision'] && 'archived' === $authorization['reason'], 'archived decision passes through without becoming a local fallback' );
	} elseif ( 'absent-legacy-contract' === $scenario || 'absent-no-legacy-contract' === $scenario ) {
		lms_boundary_assert( 'unavailable' === $authorization['decision'] && 'gateway_absent' === $authorization['reason'] && 'none' === $authorization['source'], $scenario . ' does not grant authority from a legacy contract' );
		lms_boundary_assert( 'unavailable' === $canonical['decision'] && 'gateway_absent' === $canonical['reason'] && '' === $canonical['url'] && 'none' === $canonical['source'], $scenario . ' does not invent a canonical URL' );
		lms_boundary_assert( 'absent:1:unavailable' === $cache_signature, $scenario . ' keeps the absent authority cache signature' );
	} elseif ( 'absent-invalid-input' === $scenario ) {
		lms_boundary_assert( 'invalid_course_id' === $authorization['reason'] && 'invalid_course_id' === $canonical['reason'], 'invalid input retains its finite reason before gateway absence' );
	} else {
		lms_boundary_assert( 'unavailable' === $authorization['decision'], $scenario . ' fails closed for authorization' );
		lms_boundary_assert( '' === $canonical['url'], $scenario . ' never invents a canonical URL' );
	}
	lms_boundary_assert( 0 === $GLOBALS['lms_boundary']['legacy_calls'], $scenario . ' never invokes a legacy provider' );
	echo "PASS: {$scenario}\n";
	exit( 0 );
}

define( 'ABSPATH', __DIR__ . '/' );
define( 'MINUTE_IN_SECONDS', 60 );
define( 'ARRAY_A', 'ARRAY_A' );

final class WP_Error {
    private $code;
    private $data;
    public function __construct( $code, $message = '', $data = array() ) { unset( $message ); $this->code = $code; $this->data = $data; }
    public function get_error_code() { return $this->code; }
    public function get_error_data() { return $this->data; }
}
function __( $text, $domain = null ) { unset( $domain ); return $text; }
/**
 * Return the explicit synthetic principal for this isolated fixture.
 *
 * @return int
 * @throws RuntimeException When a separate adapter fixture forbids a principal reread.
 */
function get_current_user_id() {
	if ( isset( $GLOBALS['version_case'] ) ) {
		throw new RuntimeException( 'explicit principal must not be reread' );
	}
	if ( isset( $GLOBALS['lms_boundary_principal_reads'] ) ) {
		++$GLOBALS['lms_boundary_principal_reads'];
	}
	return (int) ( $GLOBALS['lms_boundary_user_id'] ?? 0 );
}
/**
 * Report the fixture capability while counting any authorization probe.
 *
 * @param string $capability Capability checked by the test fixture.
 * @return bool
 */
function current_user_can( $capability ) {
	if ( isset( $GLOBALS['lms_boundary_current_user_can_calls'] ) ) {
		++$GLOBALS['lms_boundary_current_user_can_calls'];
	}
	return ! empty( $GLOBALS['lms_boundary_capabilities'][ (string) $capability ] );
}
/**
 * Report the fixture authentication state.
 *
 * @return bool
 */
function is_user_logged_in() {
	return ! empty( $GLOBALS['lms_boundary_logged_in'] );
}
/**
 * Exercise or supply one isolated contract-fixture operation.
 *
 * @param mixed $name Synthetic fixture input.
 * @param mixed $default Synthetic fixture input.
 * @return mixed
 * @throws RuntimeException When a synthetic contract fault is selected.
 */
function get_option( $name, $default = false ) { // phpcs:ignore Universal.NamingConventions.NoReservedKeywordParameterNames.defaultFound -- The optional-host double preserves the existing get_option parameter signature.
	if ( isset( $GLOBALS['version_case'] ) ) {
		++$GLOBALS['version_legacy_calls'];
		throw new RuntimeException( 'no option probe' );
	} return 'free_library_page_id' === $name ? 7 : $default; }
function get_permalink( $id ) { return 7 === (int) $id ? 'https://library.invalid/library/' : ''; }
function trailingslashit( $value ) { return rtrim( (string) $value, '/' ) . '/'; }
function user_trailingslashit( $value ) { return trailingslashit( $value ); }
function apply_filters( $hook, $value ) { unset( $hook ); return $value; }
function is_admin() { return false; }
function add_action( $hook, $callback, $priority = 10, $accepted_args = 1 ) { unset( $hook, $callback, $priority, $accepted_args ); }

final class LMS_Boundary_Discovery_DB {
    public $calls = 0;
    public $last_query = '';
	/**
	 * Render the finite SQL placeholders consumed by this isolated database double.
	 *
	 * @param string $query SQL template.
	 * @param mixed  ...$args Bound identifiers and values.
	 * @return string Rendered query for fixture dispatch.
	 */
	public function prepare( $query, ...$args ) {
		if ( 1 === count( $args ) && is_array( $args[0] ) ) {
			$args = $args[0];
		}
		$index = 0;
		return (string) preg_replace_callback(
			'/%[ids]/',
			static function ( $parts ) use ( $args, &$index ) {
				$value = $args[ $index++ ] ?? null;
				if ( '%i' === $parts[0] ) {
					return '`' . str_replace( '`', '``', (string) $value ) . '`';
				}
				return '%d' === $parts[0] ? (string) (int) $value : "'" . addslashes( (string) $value ) . "'";
			},
			$query
		);
	}
    public function get_results( $query, $format = null ) {
        unset( $format );
        $this->calls++;
        $this->last_query = (string) $query;
        return array(
            array( 'id' => 31, 'lms_mode' => 1, 'extra_data' => array( 'lms_course_id' => 12, 'lms_sync_mode' => 'linked' ) ),
            array( 'id' => 32, 'lms_mode' => 1, 'extra_data' => array( 'lms_course_id' => 12, 'lms_sync_mode' => 'owned' ) ),
            array( 'id' => 33, 'lms_mode' => 1, 'extra_data' => array( 'lms_course_id' => 12, 'lms_sync_mode' => 'foreign' ) ),
            array( 'id' => 34, 'lms_mode' => 1, 'extra_data' => array( 'lms_course_id' => 12, 'lms_sync_mode' => ' Linked ' ) ),
        );
    }
}
final class Free_Library_Database {
    private static $instance;
    public static function instance() {
        if ( ! self::$instance ) self::$instance = new self();
        return self::$instance;
    }
    public function get_table_name( $name ) { return 'wp_free_library_' . $name; }
}
$GLOBALS['wpdb'] = new LMS_Boundary_Discovery_DB();

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-helpers.php';

$matrix = array(
	array(
		'item'      => null,
		'kind'      => 'standalone',
		'course_id' => 0,
		'reason'    => 'no_item_marker',
	),
	array(
		'item'      => true,
		'kind'      => 'standalone',
		'course_id' => 0,
		'reason'    => 'no_item_marker',
	),
	array(
		'item'      => 7,
		'kind'      => 'standalone',
		'course_id' => 0,
		'reason'    => 'no_item_marker',
	),
	array(
		'item'      => 'raw',
		'kind'      => 'standalone',
		'course_id' => 0,
		'reason'    => 'no_item_marker',
	),
	array(
		'item'      => array(),
		'kind'      => 'standalone',
		'course_id' => 0,
		'reason'    => 'no_item_marker',
	),
	array(
		'item'      => array(
			'lms_mode'   => 1,
			'extra_data' => array(),
		),
		'kind'      => 'standalone',
		'course_id' => 0,
		'reason'    => 'legacy_structural_lms_mode',
	),
	array(
		'item'      => array(
			'lms_mode'   => 1,
			'extra_data' => '{unrelated-malformed',
		),
		'kind'      => 'standalone',
		'course_id' => 0,
		'reason'    => 'legacy_structural_lms_mode',
	),
	array(
		'item'      => array(
			'lms_mode'   => 1,
			'extra_data' => array(
				'lms_course_id' => 12,
				'lms_sync_mode' => 'linked',
			),
		),
		'kind'      => 'linked',
		'course_id' => 12,
		'reason'    => 'explicit_linked',
	),
	array(
		'item'      => array(
			'lms_mode'   => 1,
			'extra_data' => array(
				'lms_sync_mode' => 'linked',
			),
		),
		'kind'      => 'ambiguous',
		'course_id' => 0,
		'reason'    => 'missing_lms_course_id',
	),
	array(
		'item'      => array(
			'lms_mode'   => 1,
			'extra_data' => array(
				'lms_course_id' => 12,
				'lms_sync_mode' => 'owned',
			),
		),
		'kind'      => 'owned',
		'course_id' => 12,
		'reason'    => 'explicit_owned',
	),
	array(
		'item'      => array(
			'lms_mode'   => 1,
			'extra_data' => array(
				'lms_course_id' => 12,
			),
		),
		'kind'      => 'ambiguous',
		'course_id' => 12,
		'reason'    => 'missing_lms_sync_mode',
	),
	array(
		'item'      => array(
			'lms_mode'   => 1,
			'extra_data' => array(
				'lms_course_id' => 12,
				'lms_sync_mode' => null,
			),
		),
		'kind'      => 'ambiguous',
		'course_id' => 12,
		'reason'    => 'missing_lms_sync_mode',
	),
	array(
		'item'      => array(
			'lms_mode'   => 1,
			'extra_data' => array(
				'lms_course_id' => 12,
				'lms_sync_mode' => '',
			),
		),
		'kind'      => 'ambiguous',
		'course_id' => 12,
		'reason'    => 'missing_lms_sync_mode',
	),
	array(
		'item'      => array(
			'lms_mode'   => 1,
			'extra_data' => '{"lms_course_id":',
		),
		'kind'      => 'ambiguous',
		'course_id' => 0,
		'reason'    => 'invalid_lms_extra_data',
	),
	array(
		'item'      => array(
			'lms_mode'   => 1,
			'extra_data' => array(
				'lms_course_id' => 0,
				'lms_sync_mode' => 'owned',
			),
		),
		'kind'      => 'ambiguous',
		'course_id' => 0,
		'reason'    => 'missing_lms_course_id',
	),
	array(
		'item'      => array(
			'extra_data' => array(
				'lms_course_id' => 12,
				'lms_sync_mode' => 'owned',
			),
		),
		'kind'      => 'ambiguous',
		'course_id' => 12,
		'reason'    => 'lms_mode_missing',
	),
	array(
		'item'      => array(
			'lms_mode'   => 'bad',
			'extra_data' => array(
				'lms_course_id' => 12,
				'lms_sync_mode' => 'owned',
			),
		),
		'kind'      => 'ambiguous',
		'course_id' => 0,
		'reason'    => 'invalid_lms_mode',
	),
);
foreach ( $matrix as $case ) {
    $projection = Free_Library_LMS_Projection_Classifier::classify( $case['item'] );
    lms_boundary_assert( $case['kind'] === $projection['kind'] && $case['course_id'] === $projection['course_id'] && $case['reason'] === $projection['reason'], 'classifier matrix returns stable ownership kind, course ID, and reason' );
}

$discovery_sql = free_library_library_owned_discovery_sql( 'i_public' );
lms_boundary_assert(
    false !== strpos( $discovery_sql, 'i_public.id IN (31,34)' )
    && false === strpos( $discovery_sql, '32' )
    && false === strpos( $discovery_sql, '33' )
    && false !== strpos( $discovery_sql, "NOT LIKE '%lms_course_id%'" ),
    'aggregate discovery admits exact and normalized classifier-confirmed linked IDs over a fail-closed standalone base'
);
// One bounded marker scan feeds the classifier, which normalizes case and
// marker whitespace (the assertion above admits the normalized linked IDs);
// owned IDs never enter the scan's predicate (LIB-R-138, LIB-R-211).
$marker_scan = (string) preg_replace( '/\s+/', ' ', $GLOBALS['wpdb']->last_query );
lms_boundary_assert(
    0 === strpos( $marker_scan, 'SELECT id, lms_mode, extra_data FROM ' )
    && false !== strpos( $marker_scan, "LIKE '%lms_sync_mode%'" )
    && 1 === preg_match( '/LIMIT 10001$/', $marker_scan )
    && false === strpos( $marker_scan, ' IN (3' ),
    'linked candidates come from one bounded marker scan without scanning owned IDs into the predicate'
);
$second_alias_sql = free_library_library_owned_discovery_sql( 'i_secondary' );
lms_boundary_assert( false !== strpos( $second_alias_sql, 'i_secondary.id IN (31,34)' ) && 1 === $GLOBALS['wpdb']->calls, 'aggregate discovery reuses one request-local linked scan across aliases' );

$standalone = (object) array(
    'id' => 19, 'slug' => 'standalone-resource', 'lms_mode' => 0,
    'visibility' => 'public', 'access_level' => 'public', 'status' => 'publish',
);
lms_boundary_assert( free_library_can_user_access_item( $standalone, 'view' ), 'standalone item retains ordinary Library access' );
lms_boundary_assert( 'https://library.invalid/library/item/standalone-resource/' === free_library_get_item_public_url( $standalone ), 'standalone item retains its local canonical URL' );

$legacy_container = (object) array(
    'id' => 191, 'slug' => 'ordinary-container', 'lms_mode' => 1, 'extra_data' => array(),
    'visibility' => 'public', 'access_level' => 'public', 'status' => 'publish', 'is_unlisted' => 0,
);
lms_boundary_assert( true === free_library_assert_item_library_writable( $legacy_container ), 'legacy structural lms_mode without an LMS marker remains Library-writable' );
lms_boundary_assert( free_library_item_allows_public_activity( $legacy_container ), 'legacy structural container retains ordinary activity behavior' );

$GLOBALS['lms_boundary_gateway_autoloads'] = 0;
spl_autoload_register( static function( $class ) {
    if ( 'IARF_LMS_Library_Gateway' === $class ) {
        $GLOBALS['lms_boundary_gateway_autoloads']++;
    }
} );
$linked = (object) array(
    'id' => 20, 'slug' => 'linked-resource', 'lms_mode' => 1,
    'extra_data' => array( 'lms_course_id' => 12, 'lms_sync_mode' => 'linked' ),
    'visibility' => 'public', 'access_level' => 'public', 'status' => 'publish', 'is_unlisted' => 0,
);
lms_boundary_assert( free_library_can_user_access_item( $linked, 'view' ), 'explicit linked item uses ordinary Library policy without LMS gateway availability' );
lms_boundary_assert( 'https://library.invalid/library/item/linked-resource/' === free_library_get_item_public_url( $linked ), 'linked item retains its local canonical URL' );
lms_boundary_assert( free_library_item_allows_public_activity( $linked ), 'explicit linked item retains ordinary public activity behavior' );
lms_boundary_assert( 0 === $GLOBALS['lms_boundary_gateway_autoloads'], 'explicit linked access never attempts to load or call the LMS gateway' );

$owned = (object) array(
    'id' => 21, 'slug' => 'owned-course', 'lms_mode' => 1,
    'extra_data' => array( 'lms_course_id' => 12, 'lms_sync_mode' => 'owned', 'lms_entity_type' => 'course', 'lms_revision_id' => 91, 'extension_key' => 'preserved' ),
    'visibility' => 'public', 'access_level' => 'public', 'status' => 'publish', 'is_unlisted' => 0,
);
lms_boundary_assert( ! free_library_can_user_access_item( $owned, 'view' ), 'owned item cannot fall through when no LMS authority is available' );
lms_boundary_assert( '' === free_library_get_item_public_url( $owned ), 'owned item never falls back to its local URL when LMS canonical resolution is unavailable' );
lms_boundary_assert( ! free_library_item_allows_public_activity( $owned ), 'owned item never produces Library-owned public activity' );
$owned_marker = free_library_get_lms_projection_marker( $owned );
lms_boundary_assert( 91 === $owned_marker['lms_revision_id'] && 'preserved' === $owned_marker['extension_key'], 'validated marker helper preserves compatibility extension fields' );

require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-localization-service.php';
$localization_guard = new ReflectionMethod( Free_Library_Localization_Service::class, 'assert_library_managed_localization' );
$localization_service = new Free_Library_Localization_Service();
lms_boundary_assert( true === $localization_guard->invoke( $localization_service, (array) $linked ), 'linked item retains Library-managed localization writes' );
$owned_localization = $localization_guard->invoke( $localization_service, (array) $owned );
lms_boundary_assert( $owned_localization instanceof WP_Error && 'localization_managed_by_lms' === $owned_localization->get_error_code(), 'owned localization remains LMS-managed' );

$ambiguous = (object) array( 'id' => 22, 'lms_mode' => 1, 'extra_data' => array( 'lms_course_id' => 12, 'lms_sync_mode' => 'foreign' ) );
$write = free_library_assert_item_library_writable( $ambiguous );
lms_boundary_assert( $write instanceof WP_Error && 'library_item_lms_marker_reconciliation_required' === $write->get_error_code(), 'ambiguous ownership markers are blocked by a reconciliation-specific write error' );

foreach ( array_merge( array( 'gateway-ready', 'gateway-denied', 'gateway-unready', 'gateway-malformed', 'gateway-readiness-malformed', 'gateway-incompatible', 'gateway-partial', 'gateway-archived', 'absent-legacy-contract', 'absent-no-legacy-contract', 'absent-invalid-input' ), array_keys( $gateway_failure_cases ) ) as $scenario ) {
    $command = escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --child ' . escapeshellarg( $scenario );
    $output = array();
    $status = 0;
    exec( $command, $output, $status );
    lms_boundary_assert( 0 === $status && 'PASS: ' . $scenario === implode( "\n", $output ), 'adapter child scenario: ' . $scenario );
}


foreach ( array( 'ready', 'deny', 'unavailable', 'unready', 'absent', 'missing', 'arity-short', 'arity-long', 'arity-required', 'variadic', 'nonstatic', 'private', 'throw', 'wrong-course', 'wrong-version', 'string-id', 'string-contract', 'wrong-contract', 'extra-key', 'wrong-allow', 'malformed' ) as $case ) {
	$output = array();
	$status = 0; // phpcs:ignore WordPress.WP.GlobalVariablesOverride.Prohibited -- Only the standalone fixture process uses this synthetic state; no live WordPress runtime is loaded.
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --version-child ' . escapeshellarg( $case ), $output, $status ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- The escaped fixed local PHP fixture is isolated because optional classes cannot be unloaded.
	lms_boundary_assert( 0 === $status && 'PASS: ' . $case === implode( "\n", $output ), "optional version capability child {$case}" ); // phpcs:ignore WordPress.PHP.YodaConditions.NotYoda -- Exact fixture assertion keeps actual and expected expressions together; neither operand mutates state.
}


foreach ( array( 'absent', 'null', 'empty' ) as $sync_mode_shape ) {
	$output            = array();
	$process_exit_code = 0;
	exec( escapeshellarg( PHP_BINARY ) . ' ' . escapeshellarg( __FILE__ ) . ' --projection-policy-child ' . escapeshellarg( $sync_mode_shape ), $output, $process_exit_code ); // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.system_calls_exec -- The escaped local fixture process supplies an exact current-gateway allow.
	lms_boundary_assert( 0 === $process_exit_code && array( 'PASS: missing-sync-policy-' . $sync_mode_shape ) === $output, 'missing sync mode policy proof: ' . $sync_mode_shape );
}

fwrite( STDOUT, "PASS: LMS authority boundary regression checks\n" );
