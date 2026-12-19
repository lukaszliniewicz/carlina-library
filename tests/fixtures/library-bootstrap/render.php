<?php
/**
 * Actual loading/fallback renderer with synthetic anonymous query results.
 *
 * @package Free_Library_Tests
 */

// phpcs:disable WordPress.Files.FileName, Universal.Files.SeparateFunctionsFromOO.Mixed -- This isolated CLI fixture supplies WordPress fakes alongside synthetic data.

define( 'ABSPATH', __DIR__ . '/' );
$fixture_route = $argv[1] ?? 'catalogue';
$origin        = $argv[2] ?? 'http://127.0.0.1';
/**
 * Preserve a synthetic translated label.
 *
 * @param string $value Fixture value.
 * @param string $domain Fixture domain.
 * @return string Observed fixture result.
 */
function __( $value, $domain = '' ) {
	unset( $domain );
	return $value; }
/**
 * Escape synthetic plain text.
 *
 * @param mixed $value Fixture value.
 * @return string Observed fixture result.
 */
function esc_html( $value ) {
	return htmlspecialchars( (string) $value, ENT_QUOTES, 'UTF-8' ); }
/**
 * Translate and escape synthetic text.
 *
 * @param string $value Fixture value.
 * @param string $domain Fixture domain.
 * @return string Observed fixture result.
 */
function esc_html__( $value, $domain = '' ) {
	unset( $domain );
	return esc_html( $value ); }
/**
 * Reject unsafe URL schemes in the fixture.
 *
 * @param string $value Fixture value.
 * @return string Observed fixture result.
 */
function esc_url( $value ) {
	return preg_match( '~^(?:https?://|/)~', $value ) ? esc_html( $value ) : ''; }
/**
 * Provide plain fixture descriptions.
 *
 * @param string $value Fixture value.
 * @param bool   $breaks Fixture breaks.
 * @return string Observed fixture result.
 */
function wp_strip_all_tags( $value, $breaks = false ) {
	unset( $breaks );
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- Implement the isolated WordPress fake itself.
	return strip_tags( $value ); }
/**
 * Bound a plain fixture description.
 *
 * @param string $value Fixture value.
 * @param int    $words Fixture words.
 * @param string $more Fixture more.
 * @return string Observed fixture result.
 */
function wp_trim_words( $value, $words, $more ) {
	$parts = preg_split( '/\s+/', trim( $value ) );
	return count( $parts ) > $words ? implode( ' ', array_slice( $parts, 0, $words ) ) . $more : $value; }
/**
 * Build a deterministic fixture page link.
 *
 * @param string $key Fixture key.
 * @param int    $value Fixture value.
 * @param string $url Fixture url.
 * @return string Observed fixture result.
 */
function add_query_arg( $key, $value, $url ) {
	return $url . '?' . $key . '=' . $value; }
/**
 * Return a synthetic subpath catalogue.
 *
 * @return string Observed fixture result.
 */
function free_library_get_catalogue_url() {
	return $GLOBALS['origin'] . '/'; }
/**
 * Return the canonical fixture item URL.
 *
 * @param array<string,mixed> $item Fixture item.
 * @return string Observed fixture result.
 */
function free_library_get_item_public_url( $item ) {
	return $GLOBALS['origin'] . '/item/' . $item['slug']; }
/**
 * Supply the synthetic anonymous decision.
 *
 * @param array<string,mixed> $item Fixture item.
 * @return array<string,bool> Observed fixture result.
 */
function free_library_item_public_detail_indexability_result( $item ) {
	unset( $item );
	return array(
		'indexable'    => true,
		'query_failed' => false,
	); }
/**
 * Provide the controlled published tree.
 *
 * @param array<string,mixed> $item Fixture item.
 * @return array<string,mixed> Observed fixture result.
 */
function free_library_get_item_public_toc_state( $item ) {
	unset( $item );
	return array(
		'entries' => array(
			array(
				'label'    => 'Freedom of belief',
				'children' => array( array( 'label' => 'Communities and ideas' ) ),
			),
		),
	); }
/**
 * Provide controlled anonymous catalogue rows.
 *
 * @param array<string,mixed> $args Fixture args.
 * @return array<string,mixed> Observed fixture result.
 */
function free_library_get_public_catalogue_items_for_seo_result( $args ) {
	unset( $args );
	return array(
		'items'        => array_fill( 0, 11, $GLOBALS['item'] ),
		'query_failed' => false,
	); }
// phpcs:disable Generic.Classes.DuplicateClassName -- Separate CLI fixture process.
/** Controlled request context; no real router is loaded. */
class Free_Library_Router {
	/**
	 * Supply the controlled request context.
	 *
	 * @return array<string,mixed> Observed fixture result.
	 */
	public static function catalogue_request_context() {
		return array(
			'page'     => 1,
			'filtered' => false,
		); }
}
// phpcs:enable Generic.Classes.DuplicateClassName
$item = array(
	'id'                  => 9,
	'slug'                => 'fixture-book',
	'title'               => 'Collected essays on freedom of belief',
	'description'         => 'A synthetic public resource for checking the interactive Library bootstrap.',
	'status'              => 'publish',
	'item_author'         => 'Example Author',
	'authors_full'        => array(
		array(
			'id'           => 1,
			'display_name' => 'Example Author',
			'name'         => 'Example Author',
			'slug'         => 'example-author',
			'role'         => 'author',
		),
	),
	'media_type'          => 'document',
	'visibility'          => 'public',
	'access_level'        => 'public',
	'is_recommendation'   => false,
	'terms'               => array(
		'type' => array(
			array(
				'slug' => 'book',
				'name' => 'Book',
			),
		),
	),
	'permalink'           => $origin . '/item/fixture-book',
	'versions'            => array(),
	'assets'              => array(),
	'available_languages' => array(),
	'language_code'       => 'en',
	'capabilities'        => array(
		'read_content' => true,
		'edit'         => false,
		'delete'       => false,
		'share'        => false,
		'highlight'    => false,
	),
	'content_summary'     => array(
		'readable'     => true,
		'watchable'    => false,
		'downloadable' => true,
	),
	'date_display'        => '1908-05-03',
);
require_once dirname( __DIR__, 3 ) . '/free-library/includes/free-library-public-fallback.php';
// phpcs:ignore WordPress.WP.AlternativeFunctions.json_encode_json_encode, WordPress.Security.EscapeOutput.OutputNotEscaped -- Synthetic CLI JSON, consumed only by the loopback fixture server.
echo json_encode(
	array(
		'html' => free_library_render_boot_placeholder(
			free_library_public_fallback_data(
				$fixture_route,
				array(
					'type' => 'item',
					'data' => $item,
				)
			),
			false,
			free_library_boot_placeholder_shape( $fixture_route )
		),
		'item' => $item,
	),
	JSON_THROW_ON_ERROR
);
