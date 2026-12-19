<?php

declare(strict_types=1);

define( 'ABSPATH', __DIR__ . DIRECTORY_SEPARATOR );

final class IARF_LMS_Library_Author_Identity_Gateway {
	public static $version = 1;
	public static $readiness = array( 'contract_version' => 1, 'ready' => true );
	public static $decision = 'allow';
	public static $throw = false;
	public static $calls = array();

	public static function contract_version() {
		return self::$version;
	}

	public static function readiness() {
		if ( self::$throw ) throw new RuntimeException( 'readiness failed' );
		return self::$readiness;
	}

	public static function authorize( $course_id, $actor_id ) {
		self::$calls[] = array( $course_id, $actor_id );
		if ( self::$throw ) throw new RuntimeException( 'authorization failed' );
		return array(
			'contract_version' => 1,
			'decision' => self::$decision,
			'course_id' => $course_id,
			'actor_id' => $actor_id,
		);
	}
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-lms-author-identity-adapter.php';

function lms_author_adapter_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		fwrite( STDERR, "LMS author identity adapter test failed: {$message}\n" );
		exit( 1 );
	}
}

$allow = Free_Library_LMS_Author_Identity_Adapter::authorize( 0, 7 );
lms_author_adapter_assert(
	$allow === array( 'contract_version' => 1, 'decision' => 'allow', 'course_id' => 0, 'actor_id' => 7 ),
	'new-course authority did not preserve the exact allow envelope'
);
lms_author_adapter_assert( IARF_LMS_Library_Author_Identity_Gateway::$calls === array( array( 0, 7 ) ), 'adapter did not pass the explicit actor and course to Network' );

IARF_LMS_Library_Author_Identity_Gateway::$decision = 'deny';
$deny = Free_Library_LMS_Author_Identity_Adapter::authorize( 41, 7 );
lms_author_adapter_assert( $deny['decision'] === 'deny' && $deny['course_id'] === 41 && $deny['actor_id'] === 7, 'course-scoped denial was not preserved' );

$invalid_actor = Free_Library_LMS_Author_Identity_Adapter::authorize( 0, 0 );
lms_author_adapter_assert( $invalid_actor['decision'] === 'deny' && count( IARF_LMS_Library_Author_Identity_Gateway::$calls ) === 2, 'invalid actors must deny before gateway dispatch' );

IARF_LMS_Library_Author_Identity_Gateway::$readiness = array( 'contract_version' => 1, 'ready' => true, 'unexpected' => true );
$malformed_readiness = Free_Library_LMS_Author_Identity_Adapter::authorize( 0, 7 );
lms_author_adapter_assert( $malformed_readiness['decision'] === 'unavailable', 'malformed readiness must fail closed' );

IARF_LMS_Library_Author_Identity_Gateway::$readiness = array( 'contract_version' => 1, 'ready' => true );
IARF_LMS_Library_Author_Identity_Gateway::$decision = 'unexpected';
$malformed_decision = Free_Library_LMS_Author_Identity_Adapter::authorize( 0, 7 );
lms_author_adapter_assert( $malformed_decision['decision'] === 'unavailable', 'malformed decisions must fail closed' );

IARF_LMS_Library_Author_Identity_Gateway::$throw = true;
$throwing_gateway = Free_Library_LMS_Author_Identity_Adapter::authorize( 0, 7 );
lms_author_adapter_assert( $throwing_gateway['decision'] === 'unavailable', 'throwing authority must fail closed' );

$decimal_id = Free_Library_LMS_Author_Identity_Adapter::authorize( 1.5, 7 );
lms_author_adapter_assert( $decimal_id['decision'] === 'unavailable' && $decimal_id['course_id'] === 0, 'non-integer course IDs must not be truncated into authority' );

echo "LMS author identity adapter test passed.\n";
