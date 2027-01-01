<?php
/**
 * Actual fallback renderer under synthetic anonymous query boundaries.
 *
 * @package Free_Library_Tests
 */

declare(strict_types=1);

// phpcs:disable WordPress.Files.FileName, Universal.Files.SeparateFunctionsFromOO.Mixed, Generic.Files.OneObjectStructurePerFile.MultipleFound -- The established dotted test entrypoint isolates WordPress function/class fakes in one CLI process.

define( 'ABSPATH', __DIR__ . '/' );

$GLOBALS['fallback_context']  = array(
	'page'     => 1,
	'filtered' => false,
);
$GLOBALS['fallback_result']   = array(
	'items'        => array(),
	'query_failed' => false,
);
$GLOBALS['fallback_decision'] = array(
	'indexable'    => true,
	'query_failed' => false,
);
$GLOBALS['fallback_toc']      = array( 'entries' => array() );
$GLOBALS['fallback_authors']  = array(
	'authors'      => array(),
	'query_failed' => false,
);
$GLOBALS['fallback_queries']  = array();
$GLOBALS['fallback_throw']    = false;
$GLOBALS['fallback_asserts']  = 0;

// Policy semantics are covered by the actual anonymous-discovery fixture.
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
	// phpcs:ignore WordPress.WP.AlternativeFunctions.strip_tags_strip_tags -- This is the isolated wp_strip_all_tags fake itself.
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
	return count( $parts ) > $words ? implode( ' ', array_slice( $parts, 0, $words ) ) . $more : $value;
}
/**
 * Build a deterministic fixture page link.
 *
 * @param string $key Fixture key.
 * @param int    $value Fixture value.
 * @param string $url Fixture url.
 * @return string Observed fixture result.
 */
function add_query_arg( $key, $value, $url ) {
	return $url . '?' . rawurlencode( $key ) . '=' . rawurlencode( (string) $value ); }
/**
 * Return a synthetic subpath catalogue.
 *
 * @return string Observed fixture result.
 */
function free_library_get_catalogue_url() {
	return 'https://library.invalid/subpath/library/'; }
/**
 * Return the canonical fixture item URL.
 *
 * @param array<string,mixed> $item Fixture item.
 * @return string Observed fixture result.
 */
function free_library_get_item_public_url( $item ) {
	return free_library_get_catalogue_url() . 'item/' . $item['slug']; }
/**
 * Return the public fixture author URL.
 *
 * @param string $slug Fixture slug.
 * @return string Observed fixture result.
 */
function free_library_get_author_permalink( $slug ) {
	return free_library_get_catalogue_url() . 'author/' . $slug; }
/**
 * Return the public fixture collection URL.
 *
 * @param string $slug Fixture slug.
 * @return string Observed fixture result.
 */
function free_library_get_collection_permalink( $slug ) {
	return free_library_get_catalogue_url() . 'collection/' . $slug; }
/**
 * Record the public query and provide controlled results.
 *
 * @param array<string,mixed> $args Fixture args.
 * @return array<string,mixed> Observed fixture result.
 * @throws RuntimeException When the controlled query is unavailable or unbounded.
 */
function free_library_get_public_catalogue_items_for_seo_result( $args ) {
	$GLOBALS['fallback_queries'][] = $args;
	if ( $GLOBALS['fallback_throw'] ) {
		throw new RuntimeException( 'Synthetic unavailable read.' ); }
	return $GLOBALS['fallback_result'];
}
/**
 * Record the exact entity presented to anonymous authority.
 *
 * @param array<string,mixed> $item Fixture item.
 * @return array<string,bool> Observed fixture result.
 */
function free_library_item_public_detail_indexability_result( $item ) {
	$GLOBALS['fallback_decided_item'] = $item;
	return $GLOBALS['fallback_decision'];
}
/**
 * Provide the controlled published tree.
 *
 * @param array<string,mixed> $item Fixture item.
 * @return array<string,mixed> Observed fixture result.
 */
function free_library_get_item_public_toc_state( $item ) {
	unset( $item );
	return $GLOBALS['fallback_toc']; }
/**
 * Enforce the bounded public author query.
 *
 * @param int $limit Fixture limit.
 * @return array<string,mixed> Observed fixture result.
 * @throws RuntimeException When the controlled query is unavailable or unbounded.
 */
function free_library_get_public_authors_for_seo_result( $limit ) {
	if ( 100 !== $limit ) {
		throw new RuntimeException( 'Unbounded author read.' ); }
	return $GLOBALS['fallback_authors'];
}
/**
 * Enforce the bounded public collection query.
 *
 * @param int $limit Fixture limit.
 * @return array<int,array<string,string>> Observed fixture result.
 * @throws RuntimeException When the controlled query is unavailable or unbounded.
 */
function free_library_get_public_collections_for_seo( $limit ) {
	if ( 100 !== $limit ) {
		throw new RuntimeException( 'Unbounded collection read.' ); }
	return array(
		array(
			'title'       => 'Public collection',
			'slug'        => 'public',
			'description' => 'Public summary',
		),
	);
}
// phpcs:disable Generic.Classes.DuplicateClassName -- These isolated CLI fakes never load the actual runtime classes.
/** Request context fake; no router dispatch is executed here. */
class Free_Library_Router {
	/**
	 * Supply the controlled request context.
	 *
	 * @return array<string,mixed> Observed fixture result.
	 */
	public static function catalogue_request_context() {
		return $GLOBALS['fallback_context']; }
}
/** Public configuration fake; no protected state is exposed. */
class Free_Library_Public_Presentation {
	/**
	 * Supply configured public copy without installation identity.
	 *
	 * @return array<string,string> Observed fixture result.
	 */
	public static function public_projection() {
		return array(
			'catalogue_name'    => 'Configured Library',
			'catalogue_summary' => 'Configured public summary',
		);
	}
	/**
	 * Supply configured public copy for a reader language.
	 *
	 * @param string $language Requested language.
	 * @return array<string,string> Observed fixture result.
	 */
	public static function public_projection_for_language( $language ) {
		return array(
			'catalogue_name'    => 'Configured Library',
			'catalogue_summary' => 'Configured public summary',
			'display_language'  => 'en' === $language ? 'en' : $language,
		);
	}
}

// phpcs:enable Generic.Classes.DuplicateClassName

require_once dirname( __DIR__ ) . '/free-library/includes/free-library-public-fallback.php';

/**
 * Stop the isolated fixture on an unmet invariant.
 *
 * @param bool   $condition Fixture condition.
 * @param string $message Fixture message.
 * @return void Observed fixture result.
 */
function fallback_assert( bool $condition, string $message ): void {
	if ( ! $condition ) {
		// phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- CLI assertion diagnostics, not WordPress file storage.
		fwrite( STDERR, 'FAIL: ' . $message . "\n" );
		exit( 1 ); }
	++$GLOBALS['fallback_asserts'];
}

$item                               = array(
	'id'                  => 7,
	'slug'                => 'public-item',
	'title'               => 'Canonical public title',
	'description'         => '<p>Public description</p>',
	'status'              => 'publish',
	'visibility'          => 'public',
	'access_level'        => 'public',
	'thumbnail_gdrive_id' => 'never-a-cover',
	'source_path'         => 'never-a-locator',
);
$entity                             = array(
	'type' => 'item',
	'data' => $item,
);
$GLOBALS['fallback_toc']['entries'] = array(
	array(
		'label'    => '1 < 2',
		'target'   => 'never-a-locator',
		'children' => array( array( 'label' => '</noscript><script>hostile</script>' ) ),
	),
);
$data                               = free_library_public_fallback_data( 'item', $entity );
fallback_assert( $item === $GLOBALS['fallback_decided_item'], 'The anonymous authority receives the complete canonical entity.' );
fallback_assert( 'Canonical public title' === $data['title'], 'Only canonical metadata enters the fallback.' );
$html = free_library_render_boot_placeholder( $data );
fallback_assert( 1 === substr_count( $html, '<noscript>' ) && 1 === substr_count( $html, '</noscript>' ), 'Untrusted text cannot close the native noscript boundary.' );
fallback_assert( false !== strpos( $html, '1 &lt; 2' ), 'Mathematical angle brackets survive as escaped text.' );
fallback_assert( false !== strpos( $html, '&lt;/noscript&gt;&lt;script&gt;hostile&lt;/script&gt;' ), 'Published labels are escaped plain text.' );
fallback_assert( false !== strpos( $html, '<details><summary>Table of contents</summary><ul>' ), 'The published TOC remains a native disclosure.' );
fallback_assert( false === strpos( $html, 'never-a-' ) && false === strpos( $html, '<img' ) && false === strpos( $html, '<button' ), 'No locator, provider cover or app controls are projected.' );
$status_open = '<div class="free-library-loading free-library-boot free-library-boot--catalogue"><span class="free-library-boot__label" role="status">Loading Library...</span><div class="free-library-boot__bar" aria-hidden="true">';
$noscript_at = strpos( $html, '<noscript>' );
fallback_assert( 0 === strpos( $html, '<style>' ) && false !== strpos( $html, $status_open ) && strpos( $html, $status_open ) < $noscript_at, 'JavaScript clients receive a styled skeleton whose only announced text is the loading status.' );
$skeleton = substr( $html, 0, $noscript_at );
fallback_assert( 1 === substr_count( $skeleton, 'Loading Library...' ) && false === strpos( $skeleton, 'Canonical public title' ) && 6 === substr_count( $skeleton, 'class="free-library-boot__card"' ), 'The skeleton repeats no projected text and draws the catalogue cards.' );
fallback_assert( false === strpos( $skeleton, '</style><style>' ) && false === strpos( substr( $skeleton, 7 ), '</style' . '>' . '<' . 'script' ), 'The inline skeleton CSS cannot close its own style element.' );
$item_html = free_library_render_boot_placeholder( $data, false, 'item' );
fallback_assert( false !== strpos( $item_html, 'free-library-boot--item' ) && false !== strpos( $item_html, 'free-library-boot__item-grid' ), 'An item route draws the item-page shape.' );
fallback_assert( false !== strpos( free_library_render_boot_placeholder( $data, true ), 'free-library-boot--compact' ), 'An embedded mount defaults to the compact shape.' );
fallback_assert( 'item' === free_library_boot_placeholder_shape( 'item' ) && 'catalogue' === free_library_boot_placeholder_shape( 'collections' ) && 'workspace' === free_library_boot_placeholder_shape( 'my-library' ) && 'page' === free_library_boot_placeholder_shape( 'manage' ), 'Each route maps to its shape.' );
fallback_assert( false !== strpos( free_library_render_boot_skeleton( 'unknown' ), 'free-library-boot--compact' ), 'An unknown shape falls back to the compact one.' );
$reader_html = free_library_render_boot_skeleton( free_library_boot_placeholder_shape( 'reader' ) );
fallback_assert( false !== strpos( $reader_html, 'free-library-boot--reader' ) && 1 === substr_count( $reader_html, 'role="status">Loading reader...</span>' ) && 0 === substr_count( $reader_html, 'class="free-library-boot__block"' ), 'A reader route shows its status and no shapes.' );
fallback_assert( '' === free_library_inline_packaged_style( 'missing.css' ) && '' === free_library_inline_packaged_style( '../../free-library.php' ), 'Only a packaged stylesheet is ever inlined.' );
$catalogue_css = substr( $html, 0, strpos( $html, '</style>' ) );
$item_css      = substr( $item_html, 0, strpos( $item_html, '</style>' ) );
fallback_assert( 1 === substr_count( substr( $html, 0, strpos( $html, '<noscript>' ) ), '<style>' ) && false !== strpos( $catalogue_css, '.free-library-boot__cards{' ) && false === strpos( $catalogue_css, '.free-library-boot__item-grid' ) && false === strpos( $catalogue_css, '.free-library-boot--reader' ), 'A catalogue mount prints the shared CSS and its own, not other shapes\'.' );
fallback_assert( false !== strpos( $item_css, '.free-library-boot__item-grid{' ) && false === strpos( $item_css, '.free-library-boot__cards' ) && false !== strpos( $item_css, '.free-library-boot-error{' ), 'An item mount prints its own layout and the shared failure notice.' );
fallback_assert( false !== strpos( $catalogue_css, ':nth-child(n + 4){display:none}' ) && false !== strpos( free_library_inline_packaged_style( 'free-library-reader-shell.css' ), 'calc(100dvh - var(--wp-admin--admin-bar--height,0px))' ), 'Minifying keeps the spaces an+b and calc() need.' );
fallback_assert( free_library_inline_packaged_style( array( 'free-library-boot.css', 'missing.css' ) ) === free_library_inline_packaged_style( 'free-library-boot.css' ), 'A shape without its own file prints the shared CSS alone.' );
$reader_guard = free_library_reader_shell_guard_script();
fallback_assert( false !== strpos( $reader_guard, "classList.remove('free-library-reader-active')" ) && false !== strpos( $reader_guard, "classList.remove('free-library-reader-host')" ) && false !== strpos( $reader_guard, "getElementById('free-library-app-root')" ), 'The reader guard withdraws exactly the two marks the server adds.' );
fallback_assert( false !== strpos( $reader_guard, 'host.shadowRoot' ) && false === stripos( $reader_guard, '</script' ) && false === strpos( $reader_guard, 'http' ), 'The reader guard leaves a started application alone and carries no address or closing tag of its own.' );
// The guard and the reader agree on every name they share.
$reader_shell_source = (string) file_get_contents( dirname( __DIR__ ) . '/src/components/reader/readerShell.ts' );
foreach ( array( 'free-library-reader-active', 'free-library-reader-host', 'free-library-app-root', 'free-library-reader-shell-styles' ) as $shared_name ) {
	fallback_assert( false !== strpos( $reader_guard, "'" . $shared_name . "'" ) && false !== strpos( $reader_shell_source, "= '" . $shared_name . "';" ), 'The reader guard and the reader share the name ' . $shared_name . '.' );
}
fallback_assert( 1 === preg_match( '/function release\(\) \{\s*var host = root\(\);\s*if \(readerRan\(\)\) \{\s*return;/', $reader_guard ), 'The reader guard never withdraws the marks from a reader that has run.' );
fallback_assert( 0 === strpos( free_library_inline_packaged_style( 'free-library-boot.css', 'a"b' ), '<style>' ) && 0 === strpos( free_library_inline_packaged_style( 'free-library-boot.css', 'boot-1' ), '<style id="boot-1">' ), 'An inline style takes only a plain id.' );

foreach ( array(
	array(
		'indexable'    => false,
		'query_failed' => false,
	),
	array(
		'indexable'    => true,
		'query_failed' => true,
	),
) as $decision ) {
	$GLOBALS['fallback_decision'] = $decision;
	$denied                       = free_library_render_boot_placeholder( free_library_public_fallback_data( 'item', $entity ) );
	fallback_assert( false === strpos( $denied, 'Canonical public title' ) && false === strpos( $denied, 'hostile' ), 'Denied or unavailable anonymous authority reveals neither metadata nor TOC.' );
}
$GLOBALS['fallback_decision'] = array(
	'indexable'    => true,
	'query_failed' => false,
);
foreach ( array(
	null,
	array(
		'type' => 'author',
		'data' => $item,
	),
	array(
		'type' => 'item',
		'data' => array(
			'id'    => 7,
			'title' => 'Sparse private title',
		),
	),
) as $invalid ) {
	$denied = free_library_public_fallback_data( 'item', $invalid );
	fallback_assert( 'Configured Library' === $denied['title'] && array() === $denied['toc'], 'Missing, sparse and non-item canonical entities remain neutral.' );
}
foreach ( array( 'author', 'collection', 'manage', 'reader' ) as $route ) {
	$neutral = free_library_public_fallback_data( $route, $entity );
	fallback_assert( array() === $neutral['entries'] && array() === $neutral['toc'] && 'Configured Library' === $neutral['title'], 'Actor-specific detail never becomes an anonymous fallback.' );
}

$GLOBALS['fallback_result']['items'] = array_fill( 0, 11, $item );
$GLOBALS['fallback_context']['page'] = 3;
$catalogue                           = free_library_public_fallback_data( 'catalogue', null );
fallback_assert( 10 === count( $catalogue['entries'] ), 'The eleventh row is only a pagination sentinel.' );
$shown  = free_library_render_public_fallback( $catalogue );
$hidden = free_library_render_public_fallback( array( 'intro_hidden' => true ) + $catalogue );
fallback_assert( false === $catalogue['intro_hidden'] && str_contains( $shown, '<h1>Configured Library</h1>' ) && str_contains( $shown, '<p>' . $catalogue['summary'] . '</p>' ), 'The catalogue has its heading and introduction.' );
fallback_assert( str_contains( $hidden, '<h1 class="screen-reader-text">Configured Library</h1>' ) && ! str_contains( $hidden, $catalogue['summary'] ) && str_contains( $hidden, '<li>' ), 'A hidden introduction leaves the heading to screen readers, and the works.' );
fallback_assert(
	array(
		'limit'                   => 11,
		'offset'                  => 20,
		'exclude_recommendations' => true,
		'top_level'               => true,
	) === end( $GLOBALS['fallback_queries'] ),
	'Catalogue uses the existing bounded public query.'
);
fallback_assert( str_ends_with( $catalogue['previous_url'], '?fl_page=2' ) && str_ends_with( $catalogue['next_url'], '?fl_page=4' ), 'Subpath pagination retains the current page.' );
fallback_assert( free_library_get_item_public_url( $item ) === $catalogue['entries'][0]['url'], 'Fallback links use the canonical public URL resolver.' );
$GLOBALS['fallback_context']['page'] = 2;
fallback_assert( free_library_get_catalogue_url() === free_library_public_fallback_data( 'catalogue', null )['previous_url'], 'Page two links directly to the canonical first page.' );
$GLOBALS['fallback_context']['filtered'] = true;
$before                                  = count( $GLOBALS['fallback_queries'] );
fallback_assert( array() === free_library_public_fallback_data( 'catalogue', null )['entries'] && count( $GLOBALS['fallback_queries'] ) === $before, 'Filtered routes do not expose an unrelated list.' );
$GLOBALS['fallback_context']['filtered']    = false;
$GLOBALS['fallback_result']['query_failed'] = true;
fallback_assert( array() === free_library_public_fallback_data( 'catalogue', null )['entries'], 'Query failure fails closed.' );
$GLOBALS['fallback_throw'] = true;
fallback_assert( array() === free_library_public_fallback_data( 'catalogue', null )['entries'], 'Optional fallback failure does not block React bootstrap.' );

$GLOBALS['fallback_authors']['authors'] = array(
	array(
		'name' => 'Public contributor',
		'slug' => 'contributor',
	),
);
fallback_assert( 'Public contributor' === free_library_public_fallback_data( 'authors', null )['entries'][0]['title'], 'Author index consumes its existing public-only helper.' );
$GLOBALS['fallback_authors']['query_failed'] = true;
fallback_assert( array() === free_library_public_fallback_data( 'authors', null )['entries'], 'Unavailable author authority stays empty.' );
fallback_assert( 'Public collection' === free_library_public_fallback_data( 'collections', null )['entries'][0]['title'], 'Collection index consumes its existing public-only helper.' );

$hostile = free_library_render_public_fallback(
	array(
		'title'   => '</noscript><script>bad</script>',
		'summary' => '<p>Plain summary</p>',
		'entries' => array(
			array(
				'title' => 'Safe text',
				'url'   => 'javascript:bad()',
			),
		),
	),
	true
);
fallback_assert( false === strpos( $hostile, '<script>' ) && false === strpos( $hostile, 'javascript:' ) && false === strpos( $hostile, '<a ' ), 'Hostile text and unsafe links cannot become active markup.' );
fallback_assert( false !== strpos( $hostile, '<h3>' ) && false !== strpos( $hostile, '<p>Plain summary</p>' ), 'Embeds retain a modest heading and plain summary.' );
fallback_assert( '' === free_library_public_fallback_text( array() ), 'Malformed text is omitted.' );
$person = free_library_public_fallback_data(
	'author',
	array(
		'type' => 'author',
		'data' => array(
			'id'   => 5,
			'name' => 'Public contributor',
			'bio'  => '<p>Kept it in C:\\\\tools, and didn\\\'t say why.</p>',
		),
	)
);
fallback_assert( false !== strpos( free_library_render_public_fallback( $person ), esc_html( 'Kept it in C:\\tools, and didn\'t say why.' ) ), 'A biography loses the slashes of its storage once, and none of its own.' );
fallback_assert( 'one two…' === free_library_public_fallback_text( 'one two three', 2 ), 'Descriptions remain bounded.' );

echo 'Public fallback presentation passed (' . (int) $GLOBALS['fallback_asserts'] . " assertions).\n";
