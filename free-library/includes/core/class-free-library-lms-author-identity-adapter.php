<?php
/**
 * Optional LMS contributor-identity authority adapter.
 *
 * @package FreeLibrary
 */

if ( ! defined( 'ABSPATH' ) ) {
	exit;
}

/**
 * Adapter for the explicit LMS author-identity authority.
 *
 * Author records remain a Library concern. This adapter only consumes the
 * versioned host decision for a supplied actor and course context; it never
 * resolves users, creates authors, grants LMS access, or falls back to a
 * legacy capability check.
 */
final class Free_Library_LMS_Author_Identity_Adapter {
	private const GATEWAY_CLASS    = 'IARF_LMS_Library_Author_Identity_Gateway';
	private const CONTRACT_VERSION = 1;

	/**
	 * Return the exact authority decision envelope for an explicit actor.
	 *
	 * @param mixed $course_id Existing course ID, or zero for a new course.
	 * @param mixed $actor_id Explicit WordPress principal.
	 * @return array{contract_version:int,decision:string,course_id:int,actor_id:int}
	 */
	public static function authorize( $course_id, $actor_id ) {
		$course_id = self::integer_value( $course_id );
		$actor_id  = self::integer_value( $actor_id );

		if ( null === $course_id || null === $actor_id ) {
			return self::result( 'unavailable', null === $course_id ? 0 : $course_id, null === $actor_id ? 0 : $actor_id );
		}

		if ( $course_id < 0 || $actor_id < 1 ) {
			return self::result( 'deny', $course_id, $actor_id );
		}

		if ( ! self::gateway_available() ) {
			return self::result( 'unavailable', $course_id, $actor_id );
		}

		try {
			$version = call_user_func( array( self::GATEWAY_CLASS, 'contract_version' ) );
			if ( ! is_int( $version ) || self::CONTRACT_VERSION !== $version ) {
				return self::result( 'unavailable', $course_id, $actor_id );
			}

			$readiness = call_user_func( array( self::GATEWAY_CLASS, 'readiness' ) );
			if ( ! self::valid_readiness( $readiness ) || true !== $readiness['ready'] ) {
				return self::result( 'unavailable', $course_id, $actor_id );
			}

			$decision = call_user_func( array( self::GATEWAY_CLASS, 'authorize' ), $course_id, $actor_id );
			return self::normalize_decision( $decision, $course_id, $actor_id );
		} catch ( Throwable $error ) {
			return self::result( 'unavailable', $course_id, $actor_id );
		}
	}

	/**
	 * Determine whether the versioned gateway exposes the required methods.
	 *
	 * @return bool
	 */
	private static function gateway_available(): bool {
		return class_exists( self::GATEWAY_CLASS )
			&& is_callable( array( self::GATEWAY_CLASS, 'contract_version' ) )
			&& is_callable( array( self::GATEWAY_CLASS, 'readiness' ) )
			&& is_callable( array( self::GATEWAY_CLASS, 'authorize' ) );
	}

	/**
	 * Validate the exact readiness envelope before using its ready flag.
	 *
	 * @param mixed $readiness Gateway readiness value.
	 * @return bool
	 */
	private static function valid_readiness( $readiness ): bool {
		if ( ! is_array( $readiness ) || array( 'contract_version', 'ready' ) !== array_keys( $readiness ) ) {
			return false;
		}
		return is_int( $readiness['contract_version'] )
			&& self::CONTRACT_VERSION === $readiness['contract_version']
			&& is_bool( $readiness['ready'] );
	}

	/**
	 * Validate and normalize the exact gateway decision envelope.
	 *
	 * @param mixed $decision Gateway decision value.
	 * @param int   $course_id Requested course context.
	 * @param int   $actor_id Requested actor.
	 * @return array{contract_version:int,decision:string,course_id:int,actor_id:int}
	 */
	private static function normalize_decision( $decision, int $course_id, int $actor_id ): array {
		if ( ! is_array( $decision ) || array( 'contract_version', 'decision', 'course_id', 'actor_id' ) !== array_keys( $decision ) ) {
			return self::result( 'unavailable', $course_id, $actor_id );
		}
		if ( ! is_int( $decision['contract_version'] ) || self::CONTRACT_VERSION !== $decision['contract_version'] ) {
			return self::result( 'unavailable', $course_id, $actor_id );
		}
		if ( ! is_string( $decision['decision'] ) || ! in_array( $decision['decision'], array( 'allow', 'deny', 'unavailable' ), true ) ) {
			return self::result( 'unavailable', $course_id, $actor_id );
		}
		if ( ! is_int( $decision['course_id'] ) || $decision['course_id'] !== $course_id ) {
			return self::result( 'unavailable', $course_id, $actor_id );
		}
		if ( ! is_int( $decision['actor_id'] ) || $decision['actor_id'] !== $actor_id ) {
			return self::result( 'unavailable', $course_id, $actor_id );
		}
		return array(
			'contract_version' => self::CONTRACT_VERSION,
			'decision'         => $decision['decision'],
			'course_id'        => $course_id,
			'actor_id'         => $actor_id,
		);
	}

	/**
	 * Build the exact fail-closed or gateway decision envelope.
	 *
	 * @param string $decision Decision enum.
	 * @param int    $course_id Course context.
	 * @param int    $actor_id Explicit actor.
	 * @return array{contract_version:int,decision:string,course_id:int,actor_id:int}
	 */
	private static function result( string $decision, int $course_id, int $actor_id ): array {
		return array(
			'contract_version' => self::CONTRACT_VERSION,
			'decision'         => $decision,
			'course_id'        => (int) $course_id,
			'actor_id'         => (int) $actor_id,
		);
	}

	/**
	 * Accept integers or trimmed decimal strings with an optional minus sign.
	 *
	 * @param mixed $value Candidate integer value.
	 * @return int|null
	 */
	private static function integer_value( $value ): ?int {
		if ( is_int( $value ) ) {
			return $value;
		}
		if ( is_string( $value ) && 1 === preg_match( '/^-?[0-9]+$/D', trim( $value ) ) ) {
			return (int) $value;
		}
		return null;
	}
}
