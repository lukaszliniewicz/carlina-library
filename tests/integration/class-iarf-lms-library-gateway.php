<?php
/**
 * Synthetic immutable LMS authority for one disposable native policy scope.
 *
 * @package FreeLibrary\Tests\Integration
 */

/**
 * Supply finite gateway responses to the real Library compatibility adapter.
 */
final class IARF_LMS_Library_Gateway {
	/**
	 * Gateway contract admitted by the real adapter.
	 *
	 * @var int
	 */
	public const CONTRACT_VERSION = 1;

	/**
	 * Finite synthetic state selected without persistent configuration.
	 *
	 * @var string
	 */
	public static string $state = 'ready';

	/**
	 * Expected current synthetic WordPress principal.
	 *
	 * @var int
	 */
	public static int $principal_id = 0;

	/**
	 * Recorded authorization inputs, including rejected fixture misuse.
	 *
	 * @var list<array<string,mixed>>
	 */
	public static array $calls = array();

	/**
	 * Count real readiness invocations across simulated request boundaries.
	 *
	 * @var int
	 */
	public static int $readiness_calls = 0;

	/**
	 * Return the native v1 contract marker.
	 *
	 * @return int Contract version.
	 */
	public static function contract_version(): int {
		return self::CONTRACT_VERSION;
	}

	/**
	 * Return standard readiness or throw at the requested provider boundary.
	 *
	 * @return array<string,mixed> Synthetic installed/required markers.
	 * @throws RuntimeException On the selected throw state or unsupported state.
	 */
	public static function readiness(): array {
		++self::$readiness_calls;
		if ( ! in_array( self::$state, array( 'ready', 'deny', 'unready', 'readiness_throw', 'authorization_throw', 'malformed_authorization' ), true ) ) {
			throw new RuntimeException( 'Unsupported synthetic LMS state.' );
		}
		if ( 'readiness_throw' === self::$state ) {
			throw new RuntimeException( 'Synthetic LMS readiness failure.' );
		}
		$ready = 'unready' !== self::$state;
		return array(
			'contract_version'     => self::CONTRACT_VERSION,
			'ready'                => $ready,
			'status'               => $ready ? 'ready' : 'schema_unready',
			'reason'               => $ready ? 'fixture_ready' : 'fixture_unready',
			'installed_db_version' => '1',
			'required_db_version'  => '1',
		);
	}

	/**
	 * Validate and record actual adapter authorization inputs.
	 *
	 * @param mixed $course_id Exact synthetic course identifier.
	 * @param mixed $action Overview or content operation.
	 * @param mixed $user_id Explicit current WordPress principal.
	 * @return array<string,mixed> Raw gateway decision for real adapter normalization.
	 * @throws RuntimeException On invalid fixture inputs or selected provider failure.
	 */
	public static function authorize_projection( $course_id, $action, $user_id = null ): array {
		$valid         = 901 === $course_id && in_array( $action, array( 'overview', 'content' ), true )
			&& is_int( $user_id ) && 0 <= $user_id && self::$principal_id === $user_id && get_current_user_id() === $user_id;
		self::$calls[] = array(
			'state'     => self::$state,
			'course_id' => $course_id,
			'action'    => $action,
			'user_id'   => $user_id,
			'valid'     => $valid,
		);
		if ( ! $valid ) {
			throw new RuntimeException( 'Synthetic LMS authorization lost its exact course, action or principal.' );
		}
		if ( 'authorization_throw' === self::$state ) {
			throw new RuntimeException( 'Synthetic LMS authorization failure.' );
		}
		$allowed = 'ready' === self::$state;
		return array(
			'contract_version'      => self::CONTRACT_VERSION,
			'decision'              => $allowed ? 'allow' : 'deny',
			'reason'                => $allowed ? 'fixture_allowed' : 'fixture_denied',
			'course_id'             => 'malformed_authorization' === self::$state ? 902 : $course_id,
			'published_revision_id' => 1,
		);
	}

	/**
	 * Supply only a synthetic public canonical URL; this performs no I/O.
	 *
	 * @param mixed $course_id Exact synthetic course identifier.
	 * @param mixed $user_id Public zero or current synthetic principal.
	 * @return array<string,mixed> Raw canonical result for the real adapter.
	 * @throws RuntimeException On unexpected canonical inputs.
	 */
	public static function canonical_url( $course_id, $user_id = 0 ): array {
		if ( 901 !== $course_id || ! in_array( $user_id, array( 0, self::$principal_id ), true ) ) {
			throw new RuntimeException( 'Synthetic LMS canonical inputs changed.' );
		}
		$allowed = 'ready' === self::$state;
		return array(
			'contract_version'      => self::CONTRACT_VERSION,
			'decision'              => $allowed ? 'allow' : 'deny',
			'reason'                => $allowed ? 'fixture_allowed' : 'fixture_denied',
			'course_id'             => $course_id,
			'published_revision_id' => 1,
			'url'                   => $allowed ? 'https://network.invalid/course/901/' : '',
		);
	}
}
