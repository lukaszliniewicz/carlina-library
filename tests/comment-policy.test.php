<?php
/**
 * The comments setting's rule, as a table of setting, who and action.
 *
 * Run with: php tests/comment-policy.test.php
 */

define( 'ABSPATH', __DIR__ . '/' );

final class WP_Error {
	public function __construct( public string $code ) {}
}

$GLOBALS['comment_policy_setting'] = null;
function get_option( $name, $default = false ) {
	return 'free_library_comments' === $name && null !== $GLOBALS['comment_policy_setting'] ? $GLOBALS['comment_policy_setting'] : $default;
}
function __( $text, $domain = null ) {
	return $text;
}

require_once dirname( __DIR__ ) . '/free-library/includes/core/class-free-library-comment-policy.php';

// Setting, editor, stored status (null for a new comment), expected status or error.
$table = array(
	array( null, false, null, 'approved' ),
	array( 'nonsense', false, null, 'approved' ),
	array( 'open', false, null, 'approved' ),
	array( 'open', false, 'approved', 'approved' ),
	array( 'open', false, 'pending', 'pending' ),
	array( 'open', false, 'pending_again', 'pending_again' ),
	array( 'approval', false, null, 'pending' ),
	array( 'approval', true, null, 'approved' ),
	array( 'approval', false, 'approved', 'pending_again' ),
	array( 'approval', false, 'pending', 'pending' ),
	array( 'approval', false, 'pending_again', 'pending_again' ),
	array( 'approval', true, 'approved', 'approved' ),
	array( 'approval', true, 'pending', 'pending' ),
	array( 'off', false, null, 'comments_off' ),
	array( 'off', true, null, 'comments_off' ),
	array( 'off', false, 'approved', 'comments_off' ),
	array( 'off', true, 'approved', 'comments_off' ),
);

foreach ( $table as $index => list( $setting, $editor, $status, $expected ) ) {
	$GLOBALS['comment_policy_setting'] = $setting;
	$answer                            = null === $status
		? Free_Library_Comment_Policy::new_status( $editor )
		: Free_Library_Comment_Policy::changed_status( $status, $editor );
	$answer                            = $answer instanceof WP_Error ? $answer->code : $answer;
	if ( $expected !== $answer ) {
		fwrite( STDERR, "FAIL: row {$index} expected {$expected}, got {$answer}\n" );
		exit( 1 );
	}
}

echo 'Comment policy tests passed (' . count( $table ) . " rows).\n";
