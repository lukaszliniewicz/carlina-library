<?php
/** Pure read-contract regression: no database, account, provider, or network access. */
define( 'ABSPATH', __DIR__ );
class Free_Library_Policy_Service {}
class Free_Library_Creator_Presentation_Adapter {}
class Free_Library_Directory_Adapter {}
class Free_Library_Highlight_Service {}
function sanitize_key( $value ) { return preg_replace( '/[^a-z0-9_\-]/', '', strtolower( (string) $value ) ); }
function free_library_get_author_permalink( $slug ) { return '/authors/' . $slug; }
function free_library_is_editor_or_admin() { return ! empty( $GLOBALS['citation_editor'] ); }
require_once dirname( __DIR__ ) . '/free-library/includes/services/class-free-library-item-read-service.php';

$service = new Free_Library_Item_Read_Service();
$method = new ReflectionMethod( $service, 'format_author' );
$base = array( 'id' => 10, 'name' => 'Jane Doe', 'display_name' => '', 'slug' => 'jane-doe', 'author_type' => 'custom', 'author_role' => 'translator', 'network_user_id' => 987, 'photo_gdrive_id' => '' );
$count = 0;
function citation_assert( $condition, $message ) {
    global $count;
    ++$count;
    if ( ! $condition ) { throw new RuntimeException( $message ); }
}
foreach ( array( false, true ) as $editor ) {
    $GLOBALS['citation_editor'] = $editor;
    foreach ( array( 'author', 'translator', 'editor', 'translation_editor', 'corporate_author' ) as $role ) {
        $data = $method->invoke( $service, (object) array_merge( $base, array( 'author_role' => $role ) ) );
        citation_assert( $data['role'] === $role, 'The canonical relationship role must survive for every reader principal.' );
        citation_assert( $data['is_editor'] === ( 'editor' === $role ), 'Editor flag must reflect the relationship role.' );
        if ( ! $editor ) {
            citation_assert( ! isset( $data['network_user_id'] ), 'Public attribution must not disclose account IDs.' );
            citation_assert( ! isset( $data['author_role'] ), 'The legacy private relationship field stays out of public output.' );
        }
    }
}
$GLOBALS['citation_editor'] = false;
$legacy = $base;
unset( $legacy['author_role'] );
$legacy['role'] = 'translator';
citation_assert( 'translator' === $method->invoke( $service, $legacy )['role'], 'Existing role aliases remain supported.' );
echo "Reader citation attribution projection passed ({$count} assertions).\n";
